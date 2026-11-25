<?php

namespace app\api\service\distributor;

use app\common\lock\DistributorSignLock;
use app\common\model\distributor\DistributorUnlockWhitelist;
use app\common\model\esign\EsignSignFlow;
use app\common\model\user\UserDistributor;
use app\common\model\Users;
use app\common\service\AliyunOssService;
use app\common\service\CHttpResponse;
use app\common\service\CryptoService;
use app\common\service\esign\EsignClient;
use app\common\service\esign\EsignService;
use support\Log;
use Webman\RedisQueue\Redis;

/**
 * 分销协议电子签署 —— 业务编排
 *
 * 依据：docs/分销协议e签宝接入方案-v3.2.md §7、§10.4、§13、§14、§15
 *
 * 职责：
 *  - 发起/复用签署流程（去阻塞：链接未就绪返回 status=0，由前端退避重试）
 *  - 签署状态查询（含 refresh=1 主动对账）
 *  - 已签文件短期签名 URL 换取（**限本人**）
 *  - 归档（供队列消费者调用）
 *  - 对账（供定时任务与状态查询共用）
 *
 * 状态落地（业务表写入）统一交由 `DistributorService::markSigned()`，
 * 本类只负责流程编排与 esign_sign_flow 维护。
 */
class DistributorSignService
{
    /** 归档队列名（消费者 app/queue/redis/fast/EsignFileArchive.php） */
    public const ARCHIVE_QUEUE = 'esign-archive-queue';

    /** 签名 URL 有效期（秒） */
    private const FILE_URL_TTL = 300;

    /** 主动对账节流间隔（秒） */
    private const RECONCILE_THROTTLE = 30;

    private UserDistributor $distributorModel;
    private Users $userModel;
    private EsignSignFlow $flowModel;
    private EsignService $esignService;

    public function __construct()
    {
        $this->distributorModel = new UserDistributor();
        $this->userModel = new Users();
        $this->flowModel = new EsignSignFlow();
        $this->esignService = new EsignService();
    }

    // ===================== 发起签署 =====================

    /**
     * 创建 / 获取签署链接
     *
     * @param int    $uid
     * @param string $psnName    真实姓名
     * @param string $cardNo     身份证号（明文，仅本次请求使用）
     * @param string $clientType app / h5（决定回跳地址）
     */
    public function createSignFlow(int $uid, string $psnName, string $cardNo, string $clientType): CHttpResponse
    {
        // 0 元免签：后台协议豁免 / 白名单跳过签署 → 不再发起 e签宝流程（也不校验实名与沙箱守卫）。
        // 真实已签（zero_signed=1）仍走原分流，保留「已购礼包未落位」的补偿逻辑。
        $signRow = $this->distributorModel->where('uid', $uid)->whereNull('del_time')
            ->field('status,zero_signed,agreement_exempt')->find();
        if ($signRow
            && (int)$signRow['status'] === UserDistributor::STATUS_WAIT_SIGN
            && (int)($signRow['zero_signed'] ?? 0) === 0
            && UserDistributor::isZeroSignSatisfiedByRecord(
                $signRow->toArray(),
                DistributorUnlockWhitelist::getSkipSteps($uid)
            )) {
            return res()->success('已签署承诺书');
        }

        $psnName = trim($psnName);
        $cardNo = strtoupper(trim($cardNo));

        if (!$this->isValidName($psnName)) {
            return res()->fail('请填写真实姓名');
        }
        if (!$this->isValidIdCard($cardNo)) {
            return res()->fail('请填写正确的身份证号');
        }
        if (!in_array($clientType, ['app', 'h5'], true)) {
            $clientType = 'h5';
        }

        // 沙箱守卫（§11.2）：非 prod 环境**仅允许白名单测试账号**发起，防误伤真实用户。
        // ⚠️ 原为注释状态（联调临时放开），已恢复启用 ——
        //    与 markSigned / persistIdentity 使用**同一判据** `shouldWriteBusiness()`，
        //    避免出现「能发起但不落库」或「不能发起却能落库」的不一致。
        if (!EsignClient::shouldWriteBusiness($uid)) {
            return res()->fail('当前环境未开放签署'
                . '（沙箱仅对 ESIGN_SANDBOX_TEST_UIDS 中的测试账号开放；'
                . '如需放行全部用户，在测试实例上设置 ESIGN_SANDBOX_ALLOW_ALL=true）');
        }

        try {
            return DistributorSignLock::business('sign_' . $uid, function () use ($uid, $psnName, $cardNo, $clientType) {
                return $this->doCreateSignFlow($uid, $psnName, $cardNo, $clientType);
            });
        } catch (\app\common\exceptions\LockException $e) {
            return res()->fail($e->getMessage());
        } catch (\Throwable $e) {
            setErrLog('发起签署失败 uid=' . $uid, $e);
            return res()->fail('签署流程创建失败，请稍后重试');
        }
    }

    /**
     * 加锁后的创建逻辑
     */
    private function doCreateSignFlow(int $uid, string $psnName, string $cardNo, string $clientType): CHttpResponse
    {
        $record = $this->distributorModel->where('uid', $uid)->find();
        if (empty($record)) {
            return res()->fail('尚未购买分销礼包');
        }

        // ---- 分流：固定优先级，不得依赖 status 推断是否重签（§10.4）----
        $resignStatus = (int)($record['resign_status'] ?? 0);
        $status = (int)$record['status'];
        $zeroSigned = (int)($record['zero_signed'] ?? 0);

        if ($resignStatus === 2) {
            return res()->success('已重新签署分销协议'); // 幂等
        }

        if ($resignStatus === 1) {
            // 重签：无论 status 为何值（含 0 元 status=1）均走此分支
            $signType = EsignSignFlow::BIZ_RESIGN;
        } elseif ($status === UserDistributor::STATUS_WAIT_SIGN && $zeroSigned === 0) {
            $signType = EsignSignFlow::BIZ_FIRST;
        } elseif ($status === UserDistributor::STATUS_WAIT_SIGN && $zeroSigned === 1) {
            // 0 元已签未标记重签 → 幂等返回。
            // 但需先处理「已购礼包 + 落位未推进」异常态：否则用户会永久卡在 status=1
            //（该态下 create 不会新建流程，签署链路无法触达落位兜底）。
            $this->compensateZeroFall($uid, $record);
            return res()->success('已签署承诺书');
        } elseif ($status >= UserDistributor::STATUS_WAIT_TRAINING) {
            return res()->success('已签署分销协议'); // 含 D11 两类人群
        } else {
            return res()->fail('当前状态不可签署分销协议');
        }

        // ---- 进行中流程复用（必须同时限定 biz_type 与 env，否则重签会复用首次流程）----
        $env = EsignClient::env();
        $flow = $this->flowModel->where('uid', $uid)
            ->where('biz_type', $signType)
            ->where('env', $env)
            ->whereIn('status', EsignSignFlow::STATUS_IN_PROGRESS)
            ->order('id', 'desc')
            ->find();

        if (!empty($flow)) {
            $account = (string)$flow['signer_account'];
            return $this->respondWithSignUrl($flow, $account, $signType);
        }

        // ---- 组装签署账号（D9）----
        $userRow = $this->userModel->where('id', $uid)
            ->field('id,mobile,mobile_area,email,true_name,card_no')
            ->find();
        if (empty($userRow)) {
            return res()->fail('用户不存在');
        }
        // ⚠️ `find()` 返回的是**模型对象**（think\Model），不是数组。
        //    下游 `resolveSignerAccount()` / `persistIdentity()` 声明的是 `array $user`，
        //    直接传模型会抛：
        //      TypeError: Argument #1 ($user) must be of type array, app\common\model\Users given
        //    故必须在此**显式转数组**（模型虽支持 ArrayAccess，但不能满足 array 的类型声明）。
        $user = $userRow->toArray();
        try {
            $account = $this->resolveSignerAccount($user);
        } catch (\RuntimeException $e) {
            return res()->fail($e->getMessage());
        }

        // ---- 身份信息落库（D8：发起时即落库，加密存储）----
        // 沙箱守卫（§11.2）：**非白名单 uid** 在沙箱不写 users.true_name/card_no，
        // 与 markSigned 保持一致，防污染真实用户身份数据。
        // 白名单测试账号放行，以便沙箱验证「身份落库 → 后续签署沿用」的完整链路。
        if (EsignClient::shouldWriteBusiness($uid)) {
            try {
                $this->persistIdentity($uid, $psnName, $cardNo, $user);
            } catch (\Throwable $e) {
                setErrLog('身份证号加密落库失败 uid=' . $uid, $e);
                return res()->fail('身份证号加密失败，请稍后重试');
            }
        }

        // ---- 创建 e签宝流程 ----
        $title = ($signType === EsignSignFlow::BIZ_RESIGN ? '二级分销合作协议（重签） - ' : '二级分销合作协议 - ') . $psnName;
        try {
            $signFlowId = $this->esignService->createSignFlow([
                'signer_account'      => $account['account'],
                'signer_account_type' => $account['type'],
                'signer_name'         => $psnName,
                'card_no'             => $cardNo,
                'title'               => $title,
                'redirect_url'        => $this->buildRedirectUrl($clientType),
                'with_notice'         => true,
            ]);
        } catch (\Throwable $e) {
            setErrLog('创建 e签宝签署流程失败 uid=' . $uid . ' msg=' . $e->getMessage());
            return res()->fail('签署流程创建失败，请稍后重试');
        }

        $flow = new EsignSignFlow();
        $flow->save([
            'uid'                 => $uid,
            'biz_type'            => $signType,
            'env'                 => $env,
            'sign_flow_id'        => $signFlowId,
            'template_id'         => EsignClient::templateId(),
            'template_version'    => EsignClient::templateVersion(),
            'signer_account'      => $account['account'],
            'signer_account_type' => $account['type'],
            'signer_name'         => $psnName,
            'status'              => EsignSignFlow::STATUS_CREATING,
            'short_url'           => '',
            'file_object'         => '',
            'last_check_time'     => 0,
            'finish_time'         => 0,
        ]);

        return $this->respondWithSignUrl($flow, $account['account'], $signType);
    }

    /**
     * 尝试取签署链接并组装响应（**不做任何 sleep 等待**）
     */
    private function respondWithSignUrl(EsignSignFlow $flow, string $account, int $signType): CHttpResponse
    {
        $signFlowId = (string)$flow['sign_flow_id'];
        $url = ['sign_url' => '', 'short_url' => ''];

        try {
            $url = $this->esignService->getSignUrl($signFlowId, $account);
        } catch (\Throwable $e) {
            // 链接未就绪/接口抖动：返回 status=0，由前端退避重试本接口
            Log::info('[esign] 取签署链接异常（转 status=0）signFlowId=' . $signFlowId . ' msg=' . $e->getMessage());
        }

        if (!empty($url['sign_url'])) {
            $this->flowModel->where('id', (int)$flow['id'])->save([
                'status'      => EsignSignFlow::STATUS_SIGNING,
                'short_url'   => (string)($url['short_url'] ?? ''),
                'update_time' => msectime(),
            ]);
            return res()->success([
                'sign_flow_id' => $signFlowId,
                'sign_url'     => $url['sign_url'],
                'short_url'    => (string)($url['short_url'] ?? ''),
                'status'       => EsignSignFlow::STATUS_SIGNING,
                'sign_type'    => $signType,
            ], '获取成功');
        }

        return res()->success([
            'sign_flow_id' => $signFlowId,
            'sign_url'     => '',
            'short_url'    => '',
            'status'       => EsignSignFlow::STATUS_CREATING,
            'sign_type'    => $signType,
        ], '签署页准备中');
    }

    // ===================== 状态查询 =====================

    /**
     * 查询签署状态
     *
     * @param bool $refresh 传 true 时：本地进行中且距上次对账 > 30s，则主动调 e签宝核对
     */
    public function getSignStatus(int $uid, bool $refresh = false): CHttpResponse
    {
        try {
            $record = $this->distributorModel->where('uid', $uid)->find();
            $recordArr = $record ? $record->toArray() : [];
            $resignStatus = (int)($recordArr['resign_status'] ?? 0);
            $status = (int)($recordArr['status'] ?? 0);
            $zeroSigned = (int)($recordArr['zero_signed'] ?? 0);

            // sign_type：与 §10.4 分流优先级保持一致
            if ($resignStatus === 1) {
                $signType = EsignSignFlow::BIZ_RESIGN;
            } elseif ($status === UserDistributor::STATUS_WAIT_SIGN && $zeroSigned === 0) {
                $signType = EsignSignFlow::BIZ_FIRST;
            } else {
                $signType = 0;
            }

            $flow = $this->flowModel->where('uid', $uid)
                ->where('env', EsignClient::env())
                ->order('id', 'desc')
                ->find();

            if ($refresh && !empty($flow) && in_array((int)$flow['status'], EsignSignFlow::STATUS_IN_PROGRESS, true)) {
                try {
                    $this->reconcileFlow($flow, false);
                    $flow = $this->flowModel->where('id', (int)$flow['id'])->find();
                } catch (\Throwable $e) {
                    // 主动对账失败不影响本地状态返回（不阻塞、不报错）
                    Log::info('[esign] 主动对账失败（返回本地状态）signFlowId=' . (string)$flow['sign_flow_id']);
                }
            }

            $flowStatus = empty($flow) ? -1 : (int)$flow['status'];
            $signed = $zeroSigned === 1 || $status >= UserDistributor::STATUS_WAIT_TRAINING;

            return res()->success([
                'sign_status' => $flowStatus < 0 ? ($signed ? EsignSignFlow::STATUS_FINISHED : EsignSignFlow::STATUS_CREATING) : $flowStatus,
                'signed'      => $signed,
                'resigned'    => $resignStatus === 2,
                'sign_type'   => $signType,
                'sign_time'   => (int)($recordArr['sign_time'] ?? 0),
                // 本接口不下发任何文件地址，取文件请调 /sign/file
                'has_file'    => !empty($flow) && (string)$flow['file_object'] !== '',
                'can_retry'   => !empty($flow) && in_array($flowStatus, [EsignSignFlow::STATUS_EXPIRED, EsignSignFlow::STATUS_FAILED, EsignSignFlow::STATUS_REVOKED], true),
            ], '查询成功');
        } catch (\Throwable $e) {
            setErrLog('查询签署状态失败 uid=' . $uid, $e);
            return res()->fail('操作异常');
        }
    }

    // ===================== 已签文件 =====================

    /**
     * 获取已签协议文件的短期签名 URL（**限本人**）
     *
     * 越权或不存在时返回**完全相同**的提示，防枚举；不返回 objectKey。
     */
    public function getSignedFile(int $uid, string $signFlowId = '', int $bizType = 0): CHttpResponse
    {
        try {
            $query = $this->flowModel->where('uid', $uid)
                ->where('env', EsignClient::env())
                ->where('status', EsignSignFlow::STATUS_FINISHED);
            if ($signFlowId !== '') {
                $query->where('sign_flow_id', $signFlowId);
            }
            if ($bizType > 0) {
                $query->where('biz_type', $bizType);
            }
            $flow = $query->order('id', 'desc')->find();

            if (empty($flow)) {
                return res()->fail('暂无已签署的协议');
            }
            $object = (string)$flow['file_object'];
            if ($object === '') {
                return res()->fail('协议文件生成中，请稍后重试');
            }

            $url = (new AliyunOssService())->signedGetUrl($object, self::FILE_URL_TTL);
            return res()->success([
                'sign_flow_id'      => (string)$flow['sign_flow_id'],
                'biz_type'          => (int)$flow['biz_type'],
                'signed_time'       => (int)$flow['finish_time'],
                'agreement_version' => (string)$flow['template_version'],
                'file_url'          => $url,
                'expires_in'        => self::FILE_URL_TTL,
            ], '获取成功');
        } catch (\Throwable $e) {
            setErrLog('获取已签协议文件失败 uid=' . $uid, $e);
            return res()->fail('操作异常');
        }
    }

    // ===================== 对账与归档 =====================

    /**
     * 对账：主动查询 e签宝修正本地状态；已结束则补触发 `markSigned` 与归档投递
     *
     * @param bool $force true=忽略节流强制查询（定时任务使用）
     * @return bool 是否实际发起了查询
     */
    public function reconcileFlow(EsignSignFlow $flow, bool $force = true): bool
    {
        $now = time();
        // 无论结果如何都要更新 last_check_time，否则同批记录被反复扫描（§16.1）
        if (!$force && $now - (int)$flow['last_check_time'] < self::RECONCILE_THROTTLE) {
            return false;
        }

        $detail = $this->esignService->queryDetail((string)$flow['sign_flow_id']);
        $status = (int)$detail['status'];

        $update = [
            'status'          => $status,
            'last_check_time' => $now,
        ];
        if ($status === EsignSignFlow::STATUS_FINISHED && (int)$flow['finish_time'] === 0) {
            $update['finish_time'] = (int)$detail['finish_time'] > 0 ? (int)$detail['finish_time'] : $now;
        }
        $this->flowModel->where('id', (int)$flow['id'])->save($update);

        if ($status === EsignSignFlow::STATUS_FINISHED) {
            $this->handleFlowFinished((int)$flow['id']);
        }
        return true;
    }

    /**
     * 流程结束的统一处理：业务落地（markSigned） + 归档投递
     *
     * 回调链路与对账链路共用，保证「回调丢失」时也能补齐业务状态。
     */
    public function handleFlowFinished(int $flowId): void
    {
        $flow = $this->flowModel->find($flowId);
        if (empty($flow)) {
            return;
        }
        if ((int)$flow['status'] !== EsignSignFlow::STATUS_FINISHED) {
            return;
        }

        // 业务落地（markSigned 内部幂等；重签不触碰状态机）
        // ⚠️ 失败必须向上抛（不得吞掉）：若此处失败而流程已 status=2，自动对账只扫 (0,1)
        // 不会兜底，业务落地将永久丢失。向上抛后由回调方转 500 触发 e签宝重试（主通道），
        // 对账 / 后台手动对账路径由各自调用方的 try/catch 兜底并告警。
        $result = null;
        try {
            $result = (new DistributorService())->markSigned(
                (int)$flow['uid'],
                (string)$flow['sign_flow_id'],
                (int)$flow['biz_type'],
                (string)$flow['signer_name']
            );
        } catch (\Throwable $e) {
            throw new \RuntimeException('签署完成业务落地异常 signFlowId=' . (string)$flow['sign_flow_id'], 0, $e);
        }
        if ($result === null || $result->isFail()) {
            throw new \RuntimeException('签署完成业务落地失败 signFlowId=' . (string)$flow['sign_flow_id']
                . ' msg=' . ($result !== null ? $result->getMsg() : 'null'));
        }

        $this->enqueueArchive($flowId);
    }

    /**
     * 投递归档任务
     *
     * ⚠️ 不使用 `QueueService::send()`——其内部会经过 `TaskService::checkSettleStatus()`
     * 业务结算闸门，新队列 code 未登记会被拦截；此处直接用 redis-queue。
     */
    public function enqueueArchive(int $flowId): void
    {
        try {
            Redis::send(self::ARCHIVE_QUEUE, ['flow_id' => $flowId]);
        } catch (\Throwable $e) {
            setErrLog('投递签署文件归档任务失败 flowId=' . $flowId, $e);
        }
    }

    /**
     * 归档：下载已签文件并转存 OSS 私有前缀，回写 `file_object`
     *
     * 由队列消费者 `EsignFileArchive` 调用；抛异常交由 redis-queue 重试。
     *
     * @throws \RuntimeException
     */
    public function archiveSignedFile(int $flowId): void
    {
        $flow = $this->flowModel->find($flowId);
        if (empty($flow)) {
            return;
        }
        if ((string)$flow['file_object'] !== '') {
            return; // 已归档（幂等）
        }
        if ((int)$flow['status'] !== EsignSignFlow::STATUS_FINISHED) {
            return; // 未结束，不归档
        }

        $downloadUrl = $this->esignService->getFileDownloadUrl((string)$flow['sign_flow_id']);
        if ($downloadUrl === '') {
            throw new \RuntimeException('未获取到已签文件下载地址');
        }
        $content = $this->esignService->downloadFile($downloadUrl);

        $oss = new AliyunOssService();
        $env = (string)$flow['env'];
        $object = $oss->buildObject(
            'esign/' . $env . '/' . date('Y') . '/' . date('m'),
            (string)$flow['sign_flow_id'] . '.pdf'
        );
        // 私有读前缀：禁止走 publicUrl()；对外一律用 signedGetUrl()
        $oss->putObject($object, $content, 'application/pdf');

        $this->flowModel->where('id', $flowId)->save([
            'file_object' => $object,
            'update_time' => msectime(),
        ]);
    }

    // ===================== 内部工具 =====================

    /**
     * 0 元落位异常态补偿（与 `DistributorService::markSigned()` 的兜底同源）
     *
     * 触发条件：`zero_signed=1` 且 `status` 仍为「待签署」，但用户已不处于
     * 0 元未升级态（即已购礼包而落位未推进状态）。此时若不补偿，
     * 用户会永久卡在 status=1 且无法通过签署链路触达兜底。
     */
    private function compensateZeroFall(int $uid, $record): void
    {
        if ((int)($record['zero_signed'] ?? 0) !== 1) {
            return;
        }
        if ((int)$record['status'] !== UserDistributor::STATUS_WAIT_SIGN) {
            return;
        }
        $user = $this->userModel->where('id', $uid)->field('level_v,is_zero_distributor,username')->find();
        if (empty($user)) {
            return;
        }
        $isZeroUnupgraded = (int)($user['is_zero_distributor'] ?? 0) === 1 && (int)($user['level_v'] ?? 0) === 0;
        if ($isZeroUnupgraded) {
            return; // 正常 0 元未购礼包态，非异常
        }
        setErrLog('签署入口检测到0元落位异常态，触发落位补偿_uid:' . $uid);
        \app\common\service\distributor\ZeroDistributorService::settleAfterFall(
            $uid,
            (string)($user['username'] ?? '')
        );
    }

    /**
     * 选取签署人账号（D9）
     *
     * 优先大陆手机号；不可用时回退邮箱（注册为手机号/邮箱二选一，
     * 故「两者皆无」为**防御性分支**，理论不可达）。
     *
     * @return array{account:string,type:int} type: 1=手机号 2=邮箱
     * @throws \RuntimeException 两者皆不可用
     */
    private function resolveSignerAccount(array $user): array
    {
        $mobile = trim((string)($user['mobile'] ?? ''));
        $area = trim((string)($user['mobile_area'] ?? ''));
        $areaIsCn = in_array($area, ['', '+86', '86', '0086'], true);
        if ($mobile !== '' && $areaIsCn && preg_match('/^1[3-9]\d{9}$/', $mobile)) {
            return ['account' => $mobile, 'type' => 1];
        }

        $email = trim((string)($user['email'] ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['account' => $email, 'type' => 2];
        }

        // 防御性分支（理论不可达，见 §13.3）：不产生「空账号」脏流程
        throw new \RuntimeException('请先绑定手机号或邮箱后再签署');
    }

    /**
     * 身份信息落库（D8）
     *
     * - `true_name`：明文；与库中不一致时以本次为准更新（重签更正场景）
     * - `card_no`  ：AES-256-GCM 密文；与库中不一致时以本次为准更新
     * - 加密失败**直接抛错，禁止降级为明文**
     *
     * @throws \RuntimeException 加密失败或用户不存在
     */
    private function persistIdentity(int $uid, string $psnName, string $cardNo, array $user): void
    {
        $update = [];

        // 姓名
        $curName = trim((string)($user['true_name'] ?? ''));
        if ($curName !== $psnName) {
            $update['true_name'] = $psnName;
            if ($curName !== '') {
                setErrLog('用户实名姓名与提交值不一致，按本次提交更新 uid=' . $uid);
            }
        }

        // 身份证号（加密）
        $curCard = (string)($user['card_no'] ?? '');
        if ($curCard === '') {
            $update['card_no'] = CryptoService::encrypt($cardNo);
        } else {
            try {
                $curPlain = CryptoService::decrypt($curCard);
            } catch (\Throwable $e) {
                // 历史明文或密钥不匹配：以本次提交为准重新加密写入
                $curPlain = '';
            }
            if ($curPlain !== $cardNo) {
                $update['card_no'] = CryptoService::encrypt($cardNo);
                if ($curPlain !== '') {
                    setErrLog('用户身份证号与库中不一致，按本次提交更新（加密写入） uid=' . $uid);
                }
            }
        }

        if (!empty($update)) {
            $this->userModel->where('id', $uid)->save($update);
        }
    }

    /**
     * 姓名格式：2~20 位，中文 / `·` / 字母
     */
    private function isValidName(string $name): bool
    {
        if ($name === '') {
            return false;
        }
        $len = mb_strlen($name);
        if ($len < 2 || $len > 20) {
            return false;
        }
        return (bool)preg_match('/^[\x{4e00}-\x{9fa5}·a-zA-Z]+$/u', $name);
    }

    /**
     * 身份证号格式：18 位，前 17 位数字，末位数字或 X（已统一转大写）
     *
     * 校验位（GB 11643-1999）仅作**日志告警**，不做拒绝——避免个别历史/特殊号码
     * 被误拦（验收口径见 §27-15：格式合法即通过）。
     */
    private function isValidIdCard(string $cardNo): bool
    {
        if (!preg_match('/^\d{17}[\dX]$/', $cardNo)) {
            return false;
        }
        if (!$this->checkIdCardChecksum($cardNo)) {
            Log::warning('[esign] 身份证号校验位不匹配（放行）');
        }
        return true;
    }

    /**
     * GB 11643-1999 校验位
     */
    private function checkIdCardChecksum(string $cardNo): bool
    {
        $weights = [7, 9, 10, 5, 8, 4, 2, 1, 6, 3, 7, 9, 10, 5, 8, 4, 2];
        $codes = ['1', '0', 'X', '9', '8', '7', '6', '5', '4', '3', '2'];
        $sum = 0;
        for ($i = 0; $i < 17; $i++) {
            $sum += (int)$cardNo[$i] * $weights[$i];
        }
        return $codes[$sum % 11] === $cardNo[17];
    }

    /**
     * 按端生成回跳地址
     */
    private function buildRedirectUrl(string $clientType): string
    {
        $base = (string)config('esign.redirect_url', '');
        if ($base === '') {
            return '';
        }
        $sep = str_contains($base, '?') ? '&' : '?';
        return $base . $sep . 'client_type=' . urlencode($clientType);
    }
}
