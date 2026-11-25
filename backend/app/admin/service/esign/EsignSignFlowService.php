<?php

namespace app\admin\service\esign;

use app\api\service\distributor\DistributorSignService;
use app\common\model\esign\EsignNotifyLog;
use app\common\model\esign\EsignSignFlow;
use app\common\model\user\UserDistributor;
use app\common\service\AliyunOssService;
use app\common\service\CHttpResponse;
use app\common\service\CryptoService;
use app\common\service\distributor\AgreementGateService;
use app\common\service\esign\EsignClient;
use app\common\service\esign\EsignService;
use app\admin\model\system\SystemAdminLog;
use support\Log;
use think\facade\Db;

/**
 * 电子签署后台服务
 *
 * 依据：docs/分销协议e签宝接入方案-v3.2.md §17
 *
 * 安全约定：
 *  - 列表 / 详情**默认脱敏**，且**默认过滤 `env=prod`**；
 *  - 身份证号明文与已签文件**仅通过专用接口**返回，且每次查看写审计日志（§14.3-3）；
 *  - 明文查看接口须在 `system_menus` 单独登记权限码。
 */
class EsignSignFlowService
{
    /** 签名 URL 有效期（秒） */
    private const FILE_URL_TTL = 300;

    // ===================== 签署记录 =====================

    /**
     * 签署记录列表
     *
     * @param array $params page / limit / filter / op（前端搜索表单提交的 JSON 字符串）/
     *                     env（URL 显式指定，取值 `sandbox` | `prod` | `all`；留空时取**当前实例环境**）
     */
    public function getFlowList(array $params): CHttpResponse
    {
        try {
            $page = max(1, (int)($params['page'] ?? 1));
            $limit = min(100, max(1, (int)($params['limit'] ?? 10)));

            $query = (new EsignSignFlow())->alias('f')
                ->join('users u', 'u.id = f.uid', 'left')
                ->field('f.id,f.uid,f.biz_type,f.env,f.sign_flow_id,f.template_version,'
                    . 'f.signer_account,f.signer_account_type,f.signer_name,f.status,f.short_url,'
                    . 'f.file_object,f.finish_time,f.create_time,u.username,u.nick_name,u.mobile,u.email')
                ->whereNull('f.del_time');

            $filters = json_decode((string)($params['filter'] ?? '{}'), true) ?: [];
            $ops = json_decode((string)($params['op'] ?? '{}'), true) ?: [];

            // 环境过滤：统一取值（并把 env 从 filters/ops 中剥离），保证**只产生一个条件**
            $env = self::resolveEnv((string)($params['env'] ?? ''), $filters, $ops);
            // `all` = 不施加环境条件（跨环境排查用，非枚举值）
            if ($env !== 'all') {
                $query->where('f.env', $env);
            }

            $this->buildSearchCondition($query, 'f', $filters, $ops);

            $total = $query->count();
            $list = $query->order('f.id', 'desc')->page($page, $limit)->select()->toArray();

            foreach ($list as &$item) {
                $item['biz_type_text'] = EsignSignFlow::bizName((int)$item['biz_type']);
                $item['status_text'] = EsignSignFlow::statusName((int)$item['status']);
                $item['signer_account_type_text'] = match ((int)$item['signer_account_type']) {
                    1 => '手机号',
                    2 => '邮箱',
                    default => '未知',
                };
                // 签署账号脱敏（不返回原值，避免运营侧批量导出账号）
                $item['signer_account'] = $this->maskAccount((string)$item['signer_account']);
                // 文件仅返回「是否已归档」，下载走 /admin/esign/flow/file（带权限与审计）
                $item['has_file'] = (string)$item['file_object'] !== '' ? 1 : 0;
                unset($item['file_object'], $item['short_url']);
                $item['finish_time_text'] = (int)$item['finish_time'] > 0 ? date('Y-m-d H:i:s', (int)$item['finish_time']) : '';
            }
            unset($item);

            return res()->success([
                'current_page' => $page,
                'last_page'    => (int)ceil($total / $limit),
                'per_page'     => $limit,
                'total'        => $total,
                'data'         => $list,
            ], '查询成功');
        } catch (\Throwable $e) {
            Log::error('获取签署记录列表失败: ' . $e->getMessage());
            return res()->fail($this->dbFailMessage($e));
        }
    }

    /**
     * 签署详情（含回调流水）
     */
    public function getFlowDetail(int $id): CHttpResponse
    {
        try {
            $flow = (new EsignSignFlow())->where('id', $id)->whereNull('del_time')->find();
            if (empty($flow)) {
                return res()->fail('签署记录不存在');
            }
            $flowArr = $flow->toArray();

            $logs = (new EsignNotifyLog())->where('sign_flow_id', (string)$flowArr['sign_flow_id'])
                ->order('id', 'asc')
                ->limit(100)
                ->select()
                ->toArray();
            foreach ($logs as &$log) {
                $log['verify_ok_text'] = (int)$log['verify_ok'] === 1 ? '通过' : '未通过';
                // create_time 经 TimestampModel::getCreateTimeAttr 在 toArray() 时已格式化为 Y-m-d H:i:s 字符串，
                // 直接透出即可；再除 1000 会得到 1970 年。
                $log['create_time_text'] = (string)($log['create_time'] ?? '');
            }
            unset($log);

            // 用户信息（脱敏；身份证号仅返回是否留存，明文走专用接口）
            $user = (new \app\common\model\Users())->where('id', (int)$flowArr['uid'])
                ->field('id,username,nick_name,mobile,email,true_name,card_no,level_v,is_distributor,is_zero_distributor')
                ->find();
            $userArr = $user ? $user->toArray() : [];
            $cardMasked = '';
            if (!empty($userArr['card_no'])) {
                $cardMasked = CryptoService::maskIdCard((string)$userArr['card_no']);
            }
            unset($userArr['card_no']);
            $userArr['mobile'] = $this->maskAccount((string)($userArr['mobile'] ?? ''));
            $userArr['email'] = $this->maskAccount((string)($userArr['email'] ?? ''));
            $userArr['card_no_masked'] = $cardMasked;
            $userArr['has_card_no'] = $cardMasked !== '';

            // 入驻与门禁状态
            $distributor = (new UserDistributor())->where('uid', (int)$flowArr['uid'])
                ->whereNull('del_time')
                ->field('status,zero_signed,sign_time,resign_status,resign_time,agreement_exempt')
                ->find();
            $distributorArr = $distributor ? $distributor->toArray() : [];
            if (!empty($distributorArr)) {
                $distributorArr['status_text'] = UserDistributor::STATUS_MAP[(int)$distributorArr['status']] ?? '';
                $distributorArr['agreement_valid'] = AgreementGateService::hasValidAgreement((int)$flowArr['uid']);
            }

            $flowArr['biz_type_text'] = EsignSignFlow::bizName((int)$flowArr['biz_type']);
            $flowArr['status_text'] = EsignSignFlow::statusName((int)$flowArr['status']);
            $flowArr['finish_time_text'] = (int)$flowArr['finish_time'] > 0
                ? date('Y-m-d H:i:s', (int)$flowArr['finish_time']) : '';
            $flowArr['has_file'] = (string)$flowArr['file_object'] !== '';
            unset($flowArr['file_object'], $flowArr['short_url']);

            return res()->success([
                'flow'        => $flowArr,
                'user'        => $userArr,
                'distributor' => $distributorArr,
                'notify_logs' => $logs,
            ], '查询成功');
        } catch (\Throwable $e) {
            Log::error('获取签署详情失败: ' . $e->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 重新发起（对失败 / 过期 / 撤销的记录，为用户新建一条签署流程）
     *
     * 说明：e签宝流程创建后不可复用，故「重发」= 为该用户按原 biz_type 重新走一次发起。
     * 具体发起仍由客户端接口驱动（需要用户补填身份信息时以库中留存值为准时，前端应引导用户操作）。
     */
    public function reissue(int $id): CHttpResponse
    {
        try {
            $flow = (new EsignSignFlow())->where('id', $id)->whereNull('del_time')->find();
            if (empty($flow)) {
                return res()->fail('签署记录不存在');
            }
            if (!in_array((int)$flow['status'], [
                EsignSignFlow::STATUS_EXPIRED,
                EsignSignFlow::STATUS_FAILED,
                EsignSignFlow::STATUS_REVOKED,
                EsignSignFlow::STATUS_CREATING,
            ], true)) {
                return res()->fail('仅失败 / 过期 / 已撤销 / 创建中的记录可重新发起');
            }

            // 将旧流程标记为已撤销，避免「进行中流程复用」命中它
            (new EsignSignFlow())->where('id', $id)->save([
                'status'      => EsignSignFlow::STATUS_REVOKED,
                'update_time' => msectime(),
            ]);

            return res()->success(null, '已置为可重新发起，请引导用户在小程序/App 内重新发起签署');
        } catch (\Throwable $e) {
            Log::error('重新发起签署失败: ' . $e->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 主动对账
     */
    public function reconcile(int $id): CHttpResponse
    {
        try {
            $flow = (new EsignSignFlow())->where('id', $id)->whereNull('del_time')->find();
            if (empty($flow)) {
                return res()->fail('签署记录不存在');
            }
            (new DistributorSignService())->reconcileFlow($flow, true);
            $fresh = (new EsignSignFlow())->where('id', $id)->find();
            return res()->success([
                'status'      => (int)$fresh['status'],
                'status_text' => EsignSignFlow::statusName((int)$fresh['status']),
            ], '对账完成');
        } catch (\Throwable $e) {
            Log::error('签署对账失败: ' . $e->getMessage());
            return res()->fail('对账失败：' . $e->getMessage());
        }
    }

    // ===================== 敏感查看（审计） =====================

    /**
     * 查看已签文件（独立权限码 + 强制审计）
     */
    public function viewFile(int $id, int $adminId, string $adminName, string $ip): CHttpResponse
    {
        try {
            $flow = (new EsignSignFlow())->where('id', $id)->whereNull('del_time')->find();
            if (empty($flow)) {
                return res()->fail('签署记录不存在');
            }
            $object = (string)$flow['file_object'];
            if ($object === '') {
                return res()->fail('协议文件生成中或未归档');
            }
            $url = (new AliyunOssService())->signedGetUrl($object, self::FILE_URL_TTL);

            $this->audit('esign_flow_file', $adminId, $adminName, $ip, [
                'flow_id' => $id,
                'uid'     => (int)$flow['uid'],
            ]);

            return res()->success([
                'file_url'   => $url,
                'expires_in' => self::FILE_URL_TTL,
            ], '获取成功');
        } catch (\Throwable $e) {
            Log::error('查看已签文件失败: ' . $e->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 查看身份证号明文（**独立权限码 + 强制审计**，见 §14.3-3）
     */
    public function viewIdCard(string $keyword, int $adminId, string $adminName, string $ip): CHttpResponse
    {
        try {
            $keyword = trim($keyword);
            if ($keyword === '') {
                return res()->fail('请输入用户 ID 或手机号');
            }

            $query = (new \app\common\model\Users())
                ->field('id,username,nick_name,mobile,card_no');
            if (ctype_digit($keyword) && strlen($keyword) <= 8) {
                $query->where('id', (int)$keyword);
            } else {
                $query->where('mobile', $keyword);
            }
            $user = $query->find();
            if (empty($user) || (string)$user['card_no'] === '') {
                return res()->fail('未找到留存记录');
            }

            try {
                $plain = CryptoService::decrypt((string)$user['card_no']);
            } catch (\Throwable $e) {
                return res()->fail('该记录非本系统加密格式，请走迁移脚本处理');
            }

            $this->audit('esign_flow_idcard', $adminId, $adminName, $ip, [
                'target_uid' => (int)$user['id'],
            ]);

            return res()->success([
                'uid'      => (int)$user['id'],
                'true_name' => (string)($user['nick_name'] ?? ''),
                'card_no'  => $plain,
            ], '获取成功');
        } catch (\Throwable $e) {
            Log::error('查看身份证号失败: ' . $e->getMessage());
            return res()->fail('操作异常');
        }
    }

    // ===================== 重签管理 =====================

    /**
     * 重签进度列表
     */
    public function getResignList(array $params): CHttpResponse
    {
        try {
            $page = max(1, (int)($params['page'] ?? 1));
            $limit = min(100, max(1, (int)($params['limit'] ?? 10)));

            $query = (new UserDistributor())->alias('ud')
                ->join('users u', 'u.id = ud.uid', 'left')
                ->field('ud.uid,ud.status,ud.zero_signed,ud.sign_time,ud.resign_status,ud.resign_time,'
                    . 'ud.agreement_exempt,u.username,u.nick_name,u.mobile,u.email,u.level_v,u.is_distributor')
                ->whereNull('ud.del_time');

            $filters = json_decode((string)($params['filter'] ?? '{}'), true) ?: [];
            $ops = json_decode((string)($params['op'] ?? '{}'), true) ?: [];
            $this->buildSearchCondition($query, 'ud', $filters, $ops);

            $total = $query->count();
            $list = $query->order('ud.resign_status', 'desc')->order('ud.uid', 'desc')
                ->page($page, $limit)->select()->toArray();

            foreach ($list as &$item) {
                $item['resign_status_text'] = match ((int)$item['resign_status']) {
                    1 => '待重签',
                    2 => '已重签',
                    default => '不涉及',
                };
                $item['mobile'] = $this->maskAccount((string)($item['mobile'] ?? ''));
                $item['resign_time_text'] = (int)$item['resign_time'] > 0
                    ? date('Y-m-d H:i:s', (int)$item['resign_time']) : '';
            }
            unset($item);

            return res()->success([
                'current_page' => $page,
                'last_page'    => (int)ceil($total / $limit),
                'per_page'     => $limit,
                'total'        => $total,
                'data'         => $list,
            ], '查询成功');
        } catch (\Throwable $e) {
            Log::error('获取重签列表失败: ' . $e->getMessage());
            return res()->fail($this->dbFailMessage($e));
        }
    }

    /**
     * 重签进度看板
     */
    public function getResignStats(): CHttpResponse
    {
        try {
            $base = fn() => (new UserDistributor())->whereNull('del_time');
            $total = (int)$base()->where('resign_status', '>', 0)->count();
            $pending = (int)$base()->where('resign_status', 1)->count();
            $done = (int)$base()->where('resign_status', 2)->count();
            $exempt = (int)$base()->where('agreement_exempt', 1)->count();

            return res()->success([
                'total'        => $total,
                'pending'      => $pending,
                'done'         => $done,
                'exempt'       => $exempt,
                'progress_pct' => $total > 0 ? round($done / $total * 100, 2) : 0,
            ], '查询成功');
        } catch (\Throwable $e) {
            Log::error('获取重签看板失败: ' . $e->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 批量标记待重签（**三重排除口径**，见 §10.3）
     *
     * ① 有真实签署留痕（`document_read_log.type=4`）
     * ② 排除 D11 两类人群（由 ① 天然满足）
     * ③ **排除已通过 e签宝签署的新用户**（不存在 env=prod 且 status=2 的 esign_sign_flow）
     * 另配 `ESIGN_CUTOVER_TIME` 时间兜底；冲突时以 ③ 为准。
     *
     * @param bool $dryRun true=仅预览命中数与样本，不写入
     */
    public function markResign(bool $dryRun, int $limit = 5000, array $uids = []): CHttpResponse
    {
        try {
            // 用闭包工厂构造查询，避免同一 Query 实例被多次执行导致的累积/复用问题
            $buildQuery = function () use ($uids) {
                $query = Db::name('user_distributor')->alias('ud')
                    ->whereNull('ud.del_time')
                    ->where('ud.resign_status', 0)
                    ->where('ud.sign_time', '>', 0)
                    ->where(function ($q) {
                        $q->where('ud.status', '>=', UserDistributor::STATUS_WAIT_TRAINING)
                            ->whereOr('ud.zero_signed', 1);
                    })
                    // ① 确有签署留痕（同时天然排除 D11 两类人群）
                    ->whereRaw('EXISTS (SELECT 1 FROM `document_read_log` d '
                        . 'WHERE d.uid = ud.uid AND d.document_type = 4 AND d.del_time IS NULL)')
                    // ③ 排除已通过 e签宝签署的新用户（防上线后跑脚本误标）
                    ->whereRaw('NOT EXISTS (SELECT 1 FROM `esign_sign_flow` f '
                        . 'WHERE f.uid = ud.uid AND f.env = ? AND f.status = ? AND f.del_time IS NULL)',
                        [EsignClient::env(), EsignSignFlow::STATUS_FINISHED]);

                // 指定 uid（可选，用于小范围补标）
                if (!empty($uids)) {
                    $query->whereIn('ud.uid', array_map('intval', $uids));
                }
                return $query;
            };

            // cutover 时间兜底
            $cutover = EsignClient::cutoverTime();

            $total = (int)$buildQuery()
                ->when($cutover > 0, function ($q) use ($cutover) {
                    $q->where('ud.sign_time', '<', $cutover);
                })
                ->count();

            if ($dryRun) {
                $sample = $buildQuery()
                    ->when($cutover > 0, function ($q) use ($cutover) {
                        $q->where('ud.sign_time', '<', $cutover);
                    })
                    ->field('ud.uid,ud.status,ud.zero_signed,ud.sign_time')
                    ->order('ud.sign_time', 'asc')
                    ->limit(20)
                    ->select()
                    ->toArray();
                return res()->success([
                    'dry_run'      => true,
                    'matched'      => $total,
                    'cutover_time' => $cutover,
                    'sample'       => $sample,
                ], '预览完成（未写入）');
            }

            if ($total === 0) {
                return res()->success(['matched' => 0, 'updated' => 0], '无待标记用户');
            }

            $rows = $buildQuery()
                ->when($cutover > 0, function ($q) use ($cutover) {
                    $q->where('ud.sign_time', '<', $cutover);
                })
                ->field('ud.uid')
                ->order('ud.sign_time', 'asc')
                ->limit($limit)
                ->select()
                ->toArray();
            $uidList = array_map(static fn($r) => (int)$r['uid'], $rows);
            if (empty($uidList)) {
                return res()->success(['matched' => $total, 'updated' => 0], '无可写入数据');
            }

            $updated = 0;
            foreach (array_chunk($uidList, 500) as $chunk) {
                $updated += (int)Db::name('user_distributor')
                    ->whereIn('uid', $chunk)
                    ->where('resign_status', 0)
                    ->update(['resign_status' => 1, 'update_time' => msectime()]);
            }

            // 标记后门禁立即收严：清理受影响用户的门禁缓存
            foreach ($uidList as $uid) {
                AgreementGateService::invalidate($uid);
            }

            setErrLog('批量标记待重签完成：命中=' . $total . ' 写入=' . $updated);
            return res()->success(['matched' => $total, 'updated' => $updated], '标记完成');
        } catch (\Throwable $e) {
            Log::error('批量标记重签失败: ' . $e->getMessage());
            return res()->fail('操作异常：' . $e->getMessage());
        }
    }

    /**
     * 取消重签标记（连同门禁缓存失效，避免误拦）
     */
    public function cancelResign(array $uids): CHttpResponse
    {
        try {
            $uids = array_values(array_filter(array_map('intval', $uids)));
            if (empty($uids)) {
                return res()->fail('请选择要取消标记的用户');
            }
            $updated = (int)Db::name('user_distributor')
                ->whereIn('uid', $uids)
                ->where('resign_status', 1)
                ->update(['resign_status' => 0, 'update_time' => msectime()]);

            foreach ($uids as $uid) {
                AgreementGateService::invalidate($uid);
            }
            return res()->success(['updated' => $updated], '已取消标记');
        } catch (\Throwable $e) {
            Log::error('取消重签标记失败: ' . $e->getMessage());
            return res()->fail('操作异常');
        }
    }

    // ===================== 协议豁免（D11 / D14） =====================

    /**
     * 豁免名单列表
     */
    public function getExemptList(array $params): CHttpResponse
    {
        try {
            $page = max(1, (int)($params['page'] ?? 1));
            $limit = min(100, max(1, (int)($params['limit'] ?? 10)));

            $query = (new UserDistributor())->alias('ud')
                ->join('users u', 'u.id = ud.uid', 'left')
                ->field('ud.uid,ud.status,ud.zero_signed,ud.resign_status,ud.agreement_exempt,'
                    . 'u.username,u.nick_name,u.mobile,u.email')
                ->whereNull('ud.del_time')
                ->where('ud.agreement_exempt', 1);

            $filters = json_decode((string)($params['filter'] ?? '{}'), true) ?: [];
            $ops = json_decode((string)($params['op'] ?? '{}'), true) ?: [];
            $this->buildSearchCondition($query, 'ud', $filters, $ops);

            $total = $query->count();
            $list = $query->order('ud.uid', 'desc')->page($page, $limit)->select()->toArray();
            foreach ($list as &$item) {
                $item['mobile'] = $this->maskAccount((string)($item['mobile'] ?? ''));
            }
            unset($item);

            return res()->success([
                'current_page' => $page,
                'last_page'    => (int)ceil($total / $limit),
                'per_page'     => $limit,
                'total'        => $total,
                'data'         => $list,
            ], '查询成功');
        } catch (\Throwable $e) {
            Log::error('获取豁免名单失败: ' . $e->getMessage());
            return res()->fail($this->dbFailMessage($e));
        }
    }

    /**
     * 设置 / 取消豁免（写审计 + 清门禁缓存）
     *
     * @param string $user 用户标识：用户ID（纯数字）或 用户编号（users.username）
     */
    public function setExempt(string $user, bool $exempt, int $adminId, string $adminName, string $ip): CHttpResponse
    {
        try {
            $input = trim($user);
            $uid = $this->resolveExemptUid($input);
            if ($uid <= 0) {
                return res()->fail($input === ''
                    ? '请输入用户ID 或 用户编号'
                    : '未找到该用户，请核对用户ID / 用户编号');
            }
            $record = (new UserDistributor())->where('uid', $uid)->whereNull('del_time')->find();
            if (empty($record)) {
                return res()->fail('该用户无分销入驻记录');
            }
            $record->save([
                'agreement_exempt' => $exempt ? 1 : 0,
                'update_time'      => msectime(),
            ]);
            AgreementGateService::invalidate($uid);

            $this->audit('esign_exempt_set', $adminId, $adminName, $ip, [
                'input'      => $input,
                'target_uid' => $uid,
                'exempt'     => $exempt ? 1 : 0,
            ]);

            return res()->success(null, $exempt ? '已设为豁免' : '已取消豁免');
        } catch (\Throwable $e) {
            Log::error('设置协议豁免失败: ' . $e->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 解析豁免目标用户：支持「用户ID」与「用户编号（users.username）」
     *
     * 解析顺序：纯数字优先按 UID（存在即命中）→ 用户编号精确匹配 → 手机号/邮箱精确匹配。
     * 纯数字优先 UID 是为了避免与"纯数字用户编号"产生歧义。
     *
     * @param string $input
     * @return int 用户ID；解析失败返回 0
     */
    private function resolveExemptUid(string $input): int
    {
        if ($input === '') {
            return 0;
        }
        // ① 纯数字：优先按 UID 解析
        if (ctype_digit($input)) {
            $uid = (int)Db::name('users')->where('id', (int)$input)->whereNull('del_time')->value('id');
            if ($uid > 0) {
                return $uid;
            }
        }
        // ② 用户编号（users.username）
        $uid = (int)Db::name('users')->where('username', $input)->whereNull('del_time')->value('id');
        if ($uid > 0) {
            return $uid;
        }
        // ③ 兼容手机号 / 邮箱
        return (int)Db::name('users')->whereNull('del_time')
            ->where(function ($query) use ($input) {
                $query->where('mobile', $input)->whereOr('email', $input);
            })->value('id');
    }

    // ===================== 用户查询（供设置豁免时确认） =====================

    /**
     * 按关键字查询用户（用户ID / 用户名 / 昵称 / 手机号 / 邮箱）
     *
     * 用于「设置协议豁免」时确认目标用户；返回记录且标识是否已有入驻记录
     * （`setExempt` 要求存在 `user_distributor` 记录）。
     *
     * ⚠️ 仅返回必要字段，**不返回 `card_no` 等敏感列**（§14.3-8 查询裁剪）。
     */
    public function searchUser(string $keyword): CHttpResponse
    {
        try {
            $keyword = trim($keyword);
            if ($keyword === '') {
                return res()->fail('请输入用户ID / 用户名 / 昵称 / 手机号');
            }

            $query = (new \app\common\model\Users())
                ->field('id,username,nick_name,mobile,email,level_v,is_distributor,is_zero_distributor');
            if (ctype_digit($keyword) && strlen($keyword) <= 8) {
                $query->where('id', (int)$keyword);
            } else {
                $query->where(function ($q) use ($keyword) {
                    $q->whereLike('username', "%{$keyword}%")
                        ->whereLike('nick_name', "%{$keyword}%", 'OR')
                        ->whereLike('mobile', "%{$keyword}%", 'OR')
                        ->whereLike('email', "%{$keyword}%", 'OR');
                });
            }
            $user = $query->find();
            if (empty($user)) {
                return res()->fail('未找到用户');
            }
            $userArr = $user->toArray();

            $hasRecord = (new UserDistributor())->where('uid', (int)$userArr['id'])
                ->whereNull('del_time')
                ->value('id') > 0;

            return res()->success([
                'id'                  => (int)$userArr['id'],
                'username'            => (string)($userArr['username'] ?? ''),
                'nick_name'           => (string)($userArr['nick_name'] ?? ''),
                'mobile'              => $this->maskAccount((string)($userArr['mobile'] ?? '')),
                'email'               => $this->maskAccount((string)($userArr['email'] ?? '')),
                'level_v'             => (int)($userArr['level_v'] ?? 0),
                'is_distributor'      => (int)($userArr['is_distributor'] ?? 0),
                'is_zero_distributor' => (int)($userArr['is_zero_distributor'] ?? 0),
                'has_record'          => $hasRecord ? 1 : 0,
            ], '查询成功');
        } catch (\Throwable $e) {
            Log::error('查询用户失败: ' . $e->getMessage());
            return res()->fail('操作异常');
        }
    }

    // ===================== 模板 =====================

    /**
     * 刷新模板缓存（运营改模板后必点）
     */
    public function refreshTemplate(): CHttpResponse
    {
        try {
            $result = (new EsignService())->refreshTemplateCache();
            return $result['ok']
                ? res()->success($result, '模板缓存已刷新，自检通过')
                : res()->fail($result['message']);
        } catch (\Throwable $e) {
            Log::error('刷新模板缓存失败: ' . $e->getMessage());
            return res()->fail('刷新失败：' . $e->getMessage());
        }
    }

    // ===================== 内部工具 =====================

    /**
     * 解析列表的「环境」过滤值，并把 `env` 从搜索条件中**剥离**
     *
     * 三者只产生**一个** where 条件，优先级：URL 参数 `env` > 搜索表单 `filter.env` > 当前实例环境。
     *
     * @param string $envParam URL 参数 `env`（可空）
     * @param array  $filters  搜索条件（**按引用**：含 env 时会被剥离）
     * @param array  $ops      搜索运算符（**按引用**：含 env 时会被剥离）
     * @return string 生效的 env 值；`all` 表示**不施加**环境条件
     *
     * ⚠️ 改动前必读（两个坑均为联调实测复现）：
     *
     * ① **默认值不能硬编码 `'prod'`** —— `ESIGN_ENV=sandbox` 的实例（测试环境）只可能产生
     *    沙箱数据，硬编码 prod 会让列表**恒为空**，而运营看到的是「库里明明有记录」，
     *    排查方向会被彻底带偏。默认应取**当前实例环境**。
     *
     * ② **必须剥离 `filter.env`** —— 前端「环境」列是 `search:'select'`，选中值经 `filter`
     *    提交（**不是** URL 参数）。若不剥离，会先按默认值加 `env=prod`、再由
     *    `buildSearchCondition()` 加 `env=sandbox`，同一字段被 AND 两次 → 恒为 0，
     *    表现为「在界面上选『沙箱』也查不到」（实测：库里 9 条沙箱记录，选中沙箱返回 0）。
     *
     * 真实数据验证：`php webman esign:flow-diag`（调用本服务真实方法打印各入参命中数）。
     */
    public static function resolveEnv(string $envParam, array &$filters, array &$ops): string
    {
        $envFilter = isset($filters['env']) ? strtolower(trim((string)$filters['env'])) : '';
        if ($envFilter !== '') {
            unset($filters['env'], $ops['env']);
        }

        $env = strtolower(trim($envParam));
        if ($env === '') {
            $env = $envFilter;
        }
        if ($env === '') {
            $env = EsignClient::env();
        }
        return $env;
    }

    /**
     * 把「库结构缺失」类 SQL 报错翻译成可执行的提示
     *
     * 本模块依赖三份迁移：`sql/feature_esign.sql`（esign_* 表与新增列）、
     * `sql/add_zero_distributor_fields_20260924_100000.sql`（0 元分销员字段
     * `user_distributor.zero_signed` / `users.is_zero_distributor`）、
     * `sql/feature_esign_admin_menus.sql`（后台权限码）。
     *
     * 环境漏执行时，把 PDO 原文直接抛给运营没有意义（且页面只显示「操作异常」无从排查），
     * 这里改为给出明确的执行指引；其余异常仍回落为通用文案。
     */
    private function dbFailMessage(\Throwable $e): string
    {
        $msg = (string)$e->getMessage();
        if (stripos($msg, 'Unknown column') !== false || stripos($msg, "doesn't exist") !== false) {
            return '数据库结构不完整（缺少本功能所需字段或表），请先执行 sql/feature_esign.sql '
                . '与 sql/add_zero_distributor_fields_20260924_100000.sql 后重试';
        }
        return '操作异常';
    }

    /**
     * 按 `common.table.render` 提交的 filter/op 构建查询条件
     *
     * 前端搜索表单提交的是 `filter`（字段→值 JSON）与 `op`（字段→运算符 JSON），
     * 与 `app/admin/traits/SearchBuild.php` 的口径保持一致（默认 `%*%` 模糊）。
     *
     * 支持字段：
     *  - `users` 表（别名 u）：`username` / `nick_name` / `mobile`（手机与邮箱同框匹配）；
     *  - 主表（别名 `$alias`）：`id` / `uid`（等值）、`sign_flow_id`（模糊）、
     *    `biz_type` / `status` / `resign_status` / `agreement_exempt` / `zero_signed` /
     *    `signer_account_type`（等值）、`signer_name`（模糊）、
     *    `create_time`（毫秒区间）、`finish_time` / `sign_time` / `resign_time`（秒区间）。
     *
     * ⚠️ `env` 一般**到不了这里**：`getFlowList()` 已把 `env` 从 filters/ops 中剥离，
     *    与默认环境一起统一处理（否则同一字段会被 AND 两次 → 恒空）。
     *    此处的 `env` 分支仅作为其它调用方的兜底。
     *
     * @param mixed  $query   think\db\Query
     * @param string $alias   主表别名
     * @param array  $filters
     * @param array  $ops
     */
    private function buildSearchCondition($query, string $alias, array $filters, array $ops): void
    {
        foreach ($filters as $key => $val) {
            if ($val === '' || $val === null || $val === []) {
                continue;
            }
            $op = strtolower(trim((string)($ops[$key] ?? '%*%')));

            // ---- 关联 users 表字段 ----
            if (in_array($key, ['username', 'nick_name', 'mobile', 'email', 'true_name'], true)) {
                if ($key === 'mobile') {
                    // 手机 / 邮箱同框匹配（与白名单列表口径一致）
                    $query->where(function ($q) use ($val, $op) {
                        if ($op === '=') {
                            $q->where('u.mobile', $val)->whereOr('u.email', $val);
                        } else {
                            $q->whereLike('u.mobile', "%{$val}%")->whereOr('u.email', "%{$val}%");
                        }
                    });
                } elseif ($op === '=') {
                    $query->where("u.{$key}", $val);
                } else {
                    $query->whereLike("u.{$key}", "%{$val}%");
                }
                continue;
            }

            // ---- 主表字段 ----
            switch ($key) {
                case 'id':
                case 'uid':
                case 'biz_type':
                case 'status':
                case 'resign_status':
                case 'agreement_exempt':
                case 'zero_signed':
                case 'signer_account_type':
                    $query->where("{$alias}.{$key}", (int)$val);
                    break;
                case 'env':
                    $query->where("{$alias}.env", (string)$val);
                    break;
                case 'sign_flow_id':
                case 'signer_name':
                case 'template_version':
                    $query->whereLike("{$alias}.{$key}", "%{$val}%");
                    break;
                case 'create_time':
                case 'update_time':
                    // 框架时间戳为毫秒（bigint(13)）
                    $this->applyRangeCondition($query, "{$alias}.{$key}", (string)$val, true);
                    break;
                case 'finish_time':
                case 'sign_time':
                case 'resign_time':
                    // 业务时间为秒（int）
                    $this->applyRangeCondition($query, "{$alias}.{$key}", (string)$val, false);
                    break;
            }
        }
    }

    /**
     * 时间区间条件（值格式 "开始 - 结束"）
     *
     * @param mixed  $query
     * @param string $field 带别名的字段
     * @param string $val   filter 值
     * @param bool   $isMs  字段是否为毫秒时间戳
     */
    private function applyRangeCondition($query, string $field, string $val, bool $isMs): void
    {
        $parts = explode(' - ', $val);
        if (count($parts) !== 2) {
            return;
        }
        $beginText = trim($parts[0]);
        $endText = trim($parts[1]);
        if ($beginText === '' || $endText === '') {
            return;
        }
        $begin = strtotime($beginText);
        $end = strtotime($endText);
        if ($begin === false || $end === false) {
            return;
        }
        // 结束时间仅传日期时补足当天 23:59:59，避免漏查结束日当天
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $endText)) {
            $end += 86399;
        }
        $query->whereBetween($field, [
            $isMs ? $begin * 1000 : $begin,
            $isMs ? $end * 1000 : $end,
        ]);
    }

    /**
     * 账号脱敏：保留前 3 + 后 4（邮箱保留首字符与域名）
     */
    private function maskAccount(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (str_contains($value, '@')) {
            [$name, $domain] = explode('@', $value, 2);
            $head = mb_substr($name, 0, 1);
            return $head . str_repeat('*', max(1, mb_strlen($name) - 1)) . '@' . $domain;
        }
        $len = strlen($value);
        if ($len <= 7) {
            return str_repeat('*', $len);
        }
        return substr($value, 0, 3) . str_repeat('*', $len - 7) . substr($value, -4);
    }

    /**
     * 写审计日志（复用后台既有 `system_admin_log`，`/admin/audit/list` 可查）
     */
    private function audit(string $action, int $adminId, string $adminName, string $ip, array $extra = []): void
    {
        try {
            (new SystemAdminLog())->save([
                'admin_id'    => $adminId,
                'admin_name'  => $adminName,
                'url'         => 'admin/esign/' . $action,
                'method'      => 'get',
                'ip'          => $ip,
                'content'     => (string)json_encode($extra, JSON_UNESCAPED_UNICODE),
                'useragent'   => '',
                'create_time' => time(),
            ]);
        } catch (\Throwable $e) {
            // 审计写入失败不影响主流程，但必须留痕告警
            setErrLog('写入电子签署审计日志失败 action=' . $action, $e);
        }
    }
}
