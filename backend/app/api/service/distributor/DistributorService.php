<?php

namespace app\api\service\distributor;

use app\api\service\exam\ExamService;
use app\common\model\course\Course;
use app\common\model\course\UserCourseBenefit;
use app\common\model\course\UserCourseProgress;
use app\common\model\distributor\DistributorUnlockWhitelist;
use app\common\model\document\DocumentReadLog;
use app\common\model\esign\EsignSignFlow;
use app\common\model\exam\ExamRecord;
use app\common\model\user\UserDistributor;
use app\common\model\Users;
use app\common\service\ApiTokenService;
use app\common\service\CHttpResponse;
use app\common\service\distributor\AgreementGateService;
use app\common\service\distributor\DistributorOnboardingService;
use app\common\service\distributor\FundsGateService;
use app\common\service\distributor\ZeroDistributorService;
use app\common\service\esign\EsignClient;
use support\Log;

class DistributorService
{
    /** 跳过第1步：签署分销承诺书 */
    const SKIP_STEP_SIGN = DistributorUnlockWhitelist::SKIP_STEP_SIGN;
    /** 跳过第2步：完成分销培训学习 */
    const SKIP_STEP_TRAINING = DistributorUnlockWhitelist::SKIP_STEP_TRAINING;
    /** 跳过第3步：通过分销资格考试 */
    const SKIP_STEP_EXAM = DistributorUnlockWhitelist::SKIP_STEP_EXAM;

    private UserDistributor $distributorModel;
    private DocumentReadLog $documentModel;
    private Users $userModel;
    private ExamService $examService;

    public function __construct()
    {
        $this->distributorModel = new UserDistributor();
        $this->documentModel = new DocumentReadLog();
        $this->userModel = new Users();
        $this->examService = new ExamService();
    }

    /**
     * 获取用户分销员入驻进度与状态
     * 若用户在“解锁分销员白名单”中，会自动应用其被允许跳过的入驻步骤
     */
    public function getStatus(int $uid): CHttpResponse
    {
        try {
            $recordBefore = $this->distributorModel->where('uid', $uid)->find();
            $hadRecord = !empty($recordBefore);

            // 应用白名单跳过配置（仅向前推进，已完成的步骤不会被回退）
            $this->applyUnlockWhitelistSkips($uid);
            $unlockInfo = $this->getUnlockWhitelistInfo($uid);
            $isWhitelist = !empty($unlockInfo);
            $skipSteps = $isWhitelist ? (int)$unlockInfo['skip_steps'] : 0;

            // 电子签署字段（v3.2 §7.5）：姓名用于弹窗预填；身份证号**仅回传是否已留存，不回传原值**。
            // 查询必须 field() 显式列字段（禁止 SELECT * 带出敏感列，§14.3-8）。
            $signUserInfo = $this->userModel->where('id', $uid)->field('id,true_name,card_no')->find();
            $emptyUserInfo = $signUserInfo ? $signUserInfo->toArray() : [];

            // 资金操作准入（2026-10-16，方案 D5）：提前计算一次，供两个返回分支共用（单一判据来源）；
            // 升级中（0 元已签、已购礼包落位未注册）不允许提现与转账
            $fundsBlockReasons = FundsGateService::operationBlockReasons((int)$uid);

            $record = $this->distributorModel->where('uid', $uid)->find();
            if (empty($record)) {
                return res()->success([
                    'status' => UserDistributor::STATUS_NONE,
                    'status_name' => UserDistributor::STATUS_MAP[UserDistributor::STATUS_NONE],
                    'is_distributor' => 0,
                    'is_zero_distributor' => 0,
                    'zero_signed' => 0,
                    'is_whitelist' => $isWhitelist,
                    'skip_steps' => $skipSteps,
                    'skip_steps_text' => $isWhitelist ? DistributorUnlockWhitelist::decodeSteps($skipSteps) : [],
                    'steps' => [
                        'sign' => ['done' => false, 'time' => 0],
                        'training' => ['done' => false, 'time' => 0],
                        'exam' => ['done' => false, 'time' => 0, 'record_id' => 0, 'score' => 0, 'is_pass' => false],
                    ],
                    'next_step' => 'buy_gift',
                    'can_quick_register' => false,
                    'can_sign' => false,
                    'can_training' => false,
                    'can_exam' => false,
                    'can_promote' => false,
                    'can_withdraw' => $fundsBlockReasons['withdraw'] === '',
                    'withdraw_block_reason' => $fundsBlockReasons['withdraw'],
                    'can_transfer' => $fundsBlockReasons['transfer'] === '',
                    'transfer_block_reason' => $fundsBlockReasons['transfer'],
                    // ===== 电子签署（v3.2 §7.5）=====
                    'true_name' => (string)($emptyUserInfo['true_name'] ?? ''),
                    'has_card_no' => (string)($emptyUserInfo['card_no'] ?? '') !== '',
                    'sign_path' => 'none',
                    'need_resign' => false,
                    'resign_status' => 0,
                ], '查询成功');
            }

            // 自动开通兜底：仅对已购买礼包（记录原本已存在）的白名单用户生效，
            // 避免未购买礼包即被注册为分销员；处理「管理员中途加入白名单」等边界。
            // 0 元分销员（is_zero_distributor=1，含升级中）在绑定时即预创建记录，
            // hadRecord 判定会误认为「已购礼包」，必须显式排除——防绕过礼包/正常流程
            // 直接注册（方案 R8 + v8.0 点3 全期拦截）。
            $gateUser = $this->userModel->where('id', $uid)
                ->field('is_zero_distributor')->find();
            $isZeroDistributorGate = (int)($gateUser['is_zero_distributor'] ?? 0) === 1;
            if ($hadRecord && $isWhitelist && !$isZeroDistributorGate) {
                $cur = $this->distributorModel->where('uid', $uid)->find();
                if ($cur && (int)$cur['status'] < UserDistributor::STATUS_REGISTERED) {
                    $this->reconcileAndRegister($uid);
                }
            }

            $record = $this->distributorModel->where('uid', $uid)->find();
            $record = $record->toArray();
            $user = $this->userModel->where('id', $uid)
                ->field('is_distributor,is_zero_distributor,level_v,true_name,card_no')->find();
            $isDistributor = (int)($user['is_distributor'] ?? 0);
            $isZero = (int)($user['is_zero_distributor'] ?? 0);
            $levelV = (int)($user['level_v'] ?? 0);
            // 0 元分销员未升级态（已绑定邀请人、未购礼包）：签署协议后即可进分销中心推广（不进入培训流程）
            $isZeroUnupgraded = ($isZero === 1 && $levelV === 0);

            // 已签署判定（真实签署 / 后台协议豁免 / 白名单跳过签署）：任一成立即不再要求签署
            $signSatisfied = UserDistributor::isZeroSignSatisfiedByRecord($record, $skipSteps);

            // 已签署但 status 仍停在「待签署」：幂等推进到「待培训」（**仅跳过签署步骤**，
            // 不触碰培训/考试/注册，保持防绕过语义）。
            // 0 元未购礼包（level_v=0）不推进 status，仅放开推广入口（见下方 can_promote）。
            if ($signSatisfied && !$isZeroUnupgraded
                && (int)$record['status'] === UserDistributor::STATUS_WAIT_SIGN) {
                $this->applySignExemption($uid);
                $updated = $this->distributorModel->where('uid', $uid)->find();
                if (!empty($updated)) {
                    $record = $updated->toArray();
                }
            }

            $bestRecord = (new ExamRecord())
                ->where('uid', $uid)
                ->where('status', 1)
                ->order('score', 'desc')
                ->find();
            $bestRecord = $bestRecord ? $bestRecord->toArray() : null;

            $nextStep = 'completed';
            $canSign = false;
            $canTraining = false;
            $canExam = false;
            switch ((int)$record['status']) {
                case UserDistributor::STATUS_NONE:
                case UserDistributor::STATUS_WAIT_SIGN:
                    if ($isZeroUnupgraded) {
                        // 0 元分销员：签署协议后进入推广态（status 保持 1，不推进培训）
                        $nextStep = $signSatisfied ? 'promote' : 'sign';
                        $canSign = !$signSatisfied;
                    } else {
                        $nextStep = 'sign';
                        $canSign = true;
                    }
                    break;
                case UserDistributor::STATUS_WAIT_TRAINING:
                    $nextStep = 'training';
                    $canTraining = true;
                    break;
                case UserDistributor::STATUS_WAIT_EXAM:
                    $nextStep = 'exam';
                    $canExam = true;
                    break;
                case UserDistributor::STATUS_WAIT_REGISTER:
                    $nextStep = 'register';
                    break;
                case UserDistributor::STATUS_REGISTERED:
                    $nextStep = 'completed';
                    break;
            }

            // 白名单用户不再依赖「一键成为分销员」按钮：完成未被跳过步骤后由系统自动注册，
            // 因此此处不再设置 quick_register 分支
            $canQuickRegister = false;

            return res()->success([
                'status' => (int)$record['status'],
                // 0 元未升级态（未购礼包）状态文案按 0 元语义覆盖，避免与「已购买礼包待签署」混淆
                'status_name' => $isZeroUnupgraded
                    ? ($signSatisfied ? '0元已签署(待购礼包)' : '0元待签署')
                    : (UserDistributor::STATUS_MAP[(int)$record['status']] ?? ''),
                'is_distributor' => (int)$isDistributor,
                'is_zero_distributor' => $isZero,
                // 对外统一输出「已签署」态：后台豁免 / 白名单跳过签署同样返回 1（2026-10-28 确认）
                'zero_signed' => $signSatisfied ? 1 : 0,
                'is_whitelist' => $isWhitelist,
                'skip_steps' => $skipSteps,
                'skip_steps_text' => $isWhitelist ? DistributorUnlockWhitelist::decodeSteps($skipSteps) : [],
                'steps' => [
                    'sign' => [
                        // 0 元分销员签署后 status 保持 1，签署完成度以 zero_signed 为准
                        'done' => (int)$record['status'] >= UserDistributor::STATUS_WAIT_TRAINING
                            || ($isZeroUnupgraded && $signSatisfied),
                        'time' => (int)$record['sign_time'],
                    ],
                    'training' => [
                        'done' => (int)$record['status'] >= UserDistributor::STATUS_WAIT_EXAM,
                        'time' => (int)$record['training_time'],
                    ],
                    'exam' => [
                        'done' => (int)$record['status'] >= UserDistributor::STATUS_WAIT_REGISTER,
                        'time' => (int)$record['exam_pass_time'],
                        'record_id' => (int)$record['exam_record_id'],
                        'score' => $bestRecord ? floatval($bestRecord['score']) : 0,
                        'is_pass' => $bestRecord ? $bestRecord['is_pass'] == 1 : false,
                    ],
                ],
                'next_step' => $nextStep,
                'can_quick_register' => $canQuickRegister,
                'can_sign' => $canSign,
                'can_training' => $canTraining,
                'can_exam' => $canExam,
                // 0 元分销员专属：已签协议即可进分销中心推广（前端据此开放推广/邀请入口）
                'can_promote' => ($isZeroUnupgraded && $signSatisfied),
                // 资金操作准入：升级中（0 元已签、已购礼包落位未成为正式分销员）不允许提现与转账
                'can_withdraw' => $fundsBlockReasons['withdraw'] === '',
                'withdraw_block_reason' => $fundsBlockReasons['withdraw'],
                'can_transfer' => $fundsBlockReasons['transfer'] === '',
                'transfer_block_reason' => $fundsBlockReasons['transfer'],

                // ===== 电子签署（v3.2 §7.5）=====
                // 姓名用于弹窗预填；身份证号**只回传是否已留存，不回传原值**（隐私约束）
                'true_name'     => (string)($user['true_name'] ?? ($emptyUserInfo['true_name'] ?? '')),
                'has_card_no'   => (string)($user['card_no'] ?? ($emptyUserInfo['card_no'] ?? '')) !== '',
                // D13 双路径：先签后购 / 先购后签，前端据此切换引导文案
                'sign_path'     => $this->resolveSignPath($isZeroUnupgraded, $signSatisfied ? 1 : 0, (int)$record['status']),
                // 重签引导（D3）
                'need_resign'   => (int)($record['resign_status'] ?? 0) === 1,
                'resign_status' => (int)($record['resign_status'] ?? 0),
            ], '查询成功');
        } catch (\Exception $e) {
            Log::error('获取分销员状态失败: ' . $e->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 已签署但 status 仍停在「待签署」时，幂等推进到「待培训」
     *
     * 触发场景：后台协议豁免 / 白名单跳过签署 / 已真实签署（落位后 status 未推进）。
     * **仅跳过签署这一步**，不触碰培训/考试/注册，不绕过购礼包与后续流程。
     * status 已非「待签署」时直接返回，重复调用无副作用。
     *
     * @param int $uid
     * @return void
     */
    private function applySignExemption(int $uid): void
    {
        $record = $this->distributorModel->where('uid', $uid)->whereNull('del_time')->find();
        if (empty($record) || (int)$record['status'] !== UserDistributor::STATUS_WAIT_SIGN) {
            return;
        }
        $data = [
            'status'      => UserDistributor::STATUS_WAIT_TRAINING,
            'update_time' => msectime(),
        ];
        if ((int)($record['sign_time'] ?? 0) <= 0) {
            $data['sign_time'] = time();
        }
        $saved = $record->save($data);
        if ($saved === false) {
            // 静默失败可观测：留痕供巡检补正（不阻断主流程）
            Log::warning('分销免签状态推进失败（待补正）uid=' . $uid);
        }
    }

    /**
     * 判断用户是否在解锁分销员白名单中
     */
    public function isUnlockWhitelist(int $uid): bool
    {
        return DistributorUnlockWhitelist::isWhitelist($uid);
    }

    /**
     * 获取用户的解锁白名单记录（不存在返回 null）
     */
    public function getUnlockWhitelistInfo(int $uid): ?array
    {
        return DistributorUnlockWhitelist::getByUid($uid);
    }

    /**
     * 是否 0 元分销员未购礼包态（`is_zero_distributor=1` 且 `level_v=0`）
     *
     * 该状态下不得进入培训/考试/注册/白名单跳步推进（防绕过礼包，方案 R8 加固）：
     * 0 元阶段绑定时会预创建 status=1 记录，若白名单跳步（或异常数据）将其 status
     * 推至 2/3/4，则 completeTraining → submitExam → doRegister 链路可在未购礼包的
     * 情况下直达正式分销员。本判定作为各推进入口的公共防线（内部收口）。
     * 购礼包落位后 level_v>=1，本判定自动为 false，正式流程恢复不受影响。
     *
     * @param int $uid
     * @return bool
     */
    private function isZeroUnupgraded(int $uid): bool
    {
        if ($uid <= 0) {
            return false;
        }
        $user = $this->userModel->where('id', $uid)
            ->field('level_v,is_zero_distributor')->find();
        if (empty($user)) {
            return false;
        }
        return (int)($user['is_zero_distributor'] ?? 0) === 1
            && (int)($user['level_v'] ?? 0) === 0;
    }

    /**
     * 签署路径（D13 双路径）—— 供前端切换引导文案
     *
     *  - `pre_purchase` ：先签后购（0 元分销员，已绑定邀请人但未购礼包，尚未签署）
     *  - `post_purchase`：先购后签（已购买礼包待签署，尚未签署）
     *  - `none`         ：不涉及（已签署 / 无记录 / 其他状态）
     */
    private function resolveSignPath(bool $isZeroUnupgraded, int $zeroSigned, int $status): string
    {
        if ($zeroSigned === 1) {
            return 'none';
        }
        if ($isZeroUnupgraded) {
            return 'pre_purchase';
        }
        if ($status === UserDistributor::STATUS_WAIT_SIGN) {
            return 'post_purchase';
        }
        return 'none';
    }

    /**
     * 是否 0 元分销员身份持有中（`is_zero_distributor=1`，**不论 level_v**）
     *
     * 白名单链路（跳步/自动开通/自动注册）的**全期拦截判据**（v8.0 点3 扩展）：
     * 0 元身份持有期间（未购礼包态 + 升级中态）不参与白名单跳步与自动开通，
     * 确保"0 元分销员须完成 购礼包 → 培训 → 考试 → 注册 正常流程"；
     * A 路径购礼包付清同步清零（ShopBusiness::settleZeroIdentityOnGiftPaid）、
     * B 路径注册完成（doRegister）清零后，本判定自动失效。
     *
     * 与 isZeroUnupgraded 的分工：流程推进链路（培训/考试/注册/doRegister 兜底）
     * 仍使用后者（仅拦截未购礼包者），保证 B 升级中（level_v>=1）可正常培训/考试/注册。
     *
     * @param int $uid
     * @return bool
     */
    private function isZeroDistributor(int $uid): bool
    {
        if ($uid <= 0) {
            return false;
        }
        $user = $this->userModel->where('id', $uid)
            ->field('is_zero_distributor')->find();
        if (empty($user)) {
            return false;
        }
        return (int)($user['is_zero_distributor'] ?? 0) === 1;
    }

    /**
     * 根据白名单配置，将用户已获准跳过的入驻步骤“落地”到申请记录中（仅向前、按步骤顺序推进）
     * - 白名单用户无需先购买分销礼包即可创建申请记录
     * - 仅当停留在该步骤边界时，才会把“被跳过”的步骤标记为已完成并推进入驻状态
     *   （例如仅跳过第3步时，用户仍需依次完成第1、2步，到达考试步骤后无需考试即可注册）
     * @param int $uid
     */
    private function applyUnlockWhitelistSkips(int $uid): void
    {
        $unlockInfo = $this->getUnlockWhitelistInfo($uid);
        if (empty($unlockInfo)) {
            return;
        }
        $skip = (int)$unlockInfo['skip_steps'];
        if ($skip <= 0) {
            return;
        }
        // 0 元分销员（is_zero_distributor=1，含升级中）：不参与白名单跳步推进
        //（防绕过礼包/正常流程直达「待注册」，方案 R8 + v8.0 点3 全期拦截；
        //  A 路径购礼包付清同步清零、B 路径注册完成清零后自动恢复可跳步）
        if ($this->isZeroDistributor($uid)) {
            return;
        }

        $record = $this->distributorModel->where('uid', $uid)->find();
        $now = time();
        if (empty($record)) {
            // 白名单用户：无需购买分销礼包，直接初始化一条申请记录
            $this->distributorModel->insert([
                'uid' => $uid,
                'status' => UserDistributor::STATUS_WAIT_SIGN,
                'sign_time' => 0,
                'training_time' => 0,
                'exam_record_id' => 0,
                'exam_pass_time' => 0,
                'register_time' => 0,
                'create_time' => $now,
                'update_time' => $now,
            ]);
            $record = $this->distributorModel->where('uid', $uid)->find();
        }

        // 按顺序逐步推进：只有当前停留在该步骤边界，且该步骤被配置为跳过时才推进
        $status = (int)$record['status'];
        $update = ['update_time' => $now];
        if ($status == UserDistributor::STATUS_WAIT_SIGN) {
            if ($skip & self::SKIP_STEP_SIGN) {
                $status = UserDistributor::STATUS_WAIT_TRAINING;
                if ((int)$record['sign_time'] <= 0) {
                    $update['sign_time'] = $now;
                }
            } else {
                $record->save($update);
                return;
            }
        }
        if ($status == UserDistributor::STATUS_WAIT_TRAINING) {
            if ($skip & self::SKIP_STEP_TRAINING) {
                $status = UserDistributor::STATUS_WAIT_EXAM;
                if ((int)$record['training_time'] <= 0) {
                    $update['training_time'] = $now;
                }
            } else {
                $record->save($update);
                return;
            }
        }
        if ($status == UserDistributor::STATUS_WAIT_EXAM) {
            if ($skip & self::SKIP_STEP_EXAM) {
                $status = UserDistributor::STATUS_WAIT_REGISTER;
                if ((int)$record['exam_pass_time'] <= 0) {
                    $update['exam_pass_time'] = $now;
                }
            } else {
                $record->save($update);
                return;
            }
        }

        $update['status'] = $status;
        $record->save($update);
    }

    /**
     * 一键成为正式分销员（仅限解锁白名单用户）
     * 通过跳过配置到达“待注册”状态后，无需签署/学习/考试即可直接注册
     */
    public function quickRegister(int $uid): CHttpResponse
    {
        try {
            if (!$this->isUnlockWhitelist($uid)) {
                return res()->fail('您不在解锁分销员白名单中，无法一键成为分销员');
            }
            // 先落地白名单跳过配置，确保入驻状态已推进到应达节点
            $this->applyUnlockWhitelistSkips($uid);
            $record = $this->distributorModel->where('uid', $uid)->find();
            if (empty($record)) {
                return res()->fail('尚未初始化入驻流程');
            }
            if ((int)$record['status'] < UserDistributor::STATUS_WAIT_REGISTER) {
                return res()->fail('请先完成未跳过的入驻步骤');
            }
            if ((int)$record['status'] >= UserDistributor::STATUS_REGISTERED) {
                return res()->success('已成为分销员');
            }
            return $this->doRegister($uid);
        } catch (\Exception $e) {
            Log::error('一键成为分销员失败: ' . $e->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 统一收口：应用白名单跳过配置后，若入驻状态已到达“待注册”且尚未注册，则自动注册为分销员
     * 用于“完成最后一个未被跳过步骤 / 购买礼包成功（全部跳过）”等自然完成点的无感开通
     * （doRegister 内部幂等：已注册直接返回成功）
     */
    private function reconcileAndRegister(int $uid): void
    {
        $this->applyUnlockWhitelistSkips($uid);
        $record = $this->distributorModel->where('uid', $uid)->find();
        if (empty($record)) {
            return;
        }
        // 0 元分销员（is_zero_distributor=1，含升级中）：不得自动注册
        //（R8 加固兜底 + v8.0 点3 全期拦截，防异常状态/白名单路径直达注册）
        if ($this->isZeroDistributor($uid)) {
            return;
        }
        $status = (int)$record['status'];
        if ($status >= UserDistributor::STATUS_WAIT_REGISTER && $status < UserDistributor::STATUS_REGISTERED) {
            $this->doRegister($uid);
        }
    }

    /**
     * 礼包支付成功后的白名单自动开通入口（由 ShopBusiness::success 调用）
     * 1) 确保 user_distributor 申请记录存在；2) 应用跳过配置并自动注册（全部跳过则直接成为分销员）
     */
    public function onGiftPackPurchased(int $uid): CHttpResponse
    {
        try {
            UserDistributor::createApply($uid);
            $this->reconcileAndRegister($uid);
            return res()->success('ok');
        } catch (\Exception $e) {
            Log::error('礼包购买后白名单自动开通失败: ' . $e->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 后台新增/编辑白名单后的即时开通兜底：
     * 仅对已购买礼包（user_distributor 记录已存在）的用户生效，未购买则不做任何操作，避免未购即注册
     */
    public function tryAutoRegister(int $uid): void
    {
        $record = $this->distributorModel->where('uid', $uid)->find();
        if (empty($record)) {
            return;
        }
        $this->reconcileAndRegister($uid);
    }

    /**
     * 协议有效性门禁（D14）—— 单一入口
     *
     * 判定顺序（豁免 → 待重签 → 已完成签署记录 → 其它）与缓存策略详见
     * `AgreementGateService`；本方法为 DistributorService 侧的统一出口，
     * 供后台 / 其它业务读取，业务内部拦截点收口在 `UserDistributor`。
     */
    public function hasValidAgreement(int $uid): bool
    {
        return AgreementGateService::hasValidAgreement($uid);
    }

    /**
     * 签署完成后的统一落地（回调 / 对账 / 兼容入口共用，**幂等**）
     *
     * 依据：docs/分销协议e签宝接入方案-v3.2.md §13.4
     *
     * 四条硬约束：
     *  1. **`bizType` 优先级必须高于 `status`**：先判 `bizType===2` 再做首次签署幂等判断。
     *     顺序颠倒会让 0 元用户（`status` 恒为 1）的重签请求走进首次分支被幂等吞掉（死循环根因）。
     *  2. **沙箱守卫**：`env !== prod` 时整体跳过业务写入。
     *  3. **重签不覆盖首次留痕**：`writeReadLog()` 在重签时不覆盖已有 `ext`。
     *  4. **落位兜底保护**：正式分支推进 `status` 前须检查「0 元已签 + 已购礼包 + 未落位」异常态。
     *
     * @param int    $uid
     * @param string $signFlowId   签署流程 ID（用于留痕；旧接口可为空）
     * @param int    $bizType      1=首次签署 2=重签
     * @param string $verifiedName e签宝核验回来的实名姓名（不一致时校正 true_name）
     * @return CHttpResponse
     */
    public function markSigned(
        int $uid,
        string $signFlowId = '',
        int $bizType = EsignSignFlow::BIZ_FIRST,
        string $verifiedName = ''
    ): CHttpResponse {
        try {
            // 约束 2：沙箱守卫——**非白名单 uid 在沙箱不写业务表**（仅 esign_sign_flow 由调用方落库）。
            // 白名单测试账号放行，以便在沙箱验证完整链路（含状态推进 / zero_signed / 重签标记）；
            // 非白名单一律跳过，防污染真实用户数据。见 EsignClient::shouldWriteBusiness()。
            if (!EsignClient::shouldWriteBusiness($uid)) {
                return res()->success('签署成功');
            }

            $record = $this->distributorModel->where('uid', $uid)->find();
            if (empty($record)) {
                return res()->fail('尚未购买分销礼包');
            }

            // 约束 1：bizType 判定必须先于 status
            if ($bizType === EsignSignFlow::BIZ_RESIGN) {
                return $this->markResigned($record, $uid, $signFlowId, $verifiedName);
            }

            // ===== 分支 B：首次签署 =====
            if ((int)$record['status'] >= UserDistributor::STATUS_WAIT_TRAINING) {
                return res()->success('已签署承诺书'); // 幂等
            }

            // 0 元分销员未升级态（C4 已确认）：签署仅置 zero_signed=1，status 保持 1
            //（不推进「待培训」，防误开放开班课/培训）；购礼包落位后按条件兑现级别与状态流转。
            $signUser = $this->userModel->where('id', $uid)
                ->field('level_v,is_zero_distributor')->find();
            $isZeroSign = (int)($signUser['is_zero_distributor'] ?? 0) === 1
                && (int)($signUser['level_v'] ?? 0) === 0;
            // `?? 0` 兜底：zero_signed 由 0 元分销员迁移新增，缺列时模型属性为 null，
            // 显式兜底可保证「列缺失」被当作「未签署」而非依赖 (int)null 的隐式转换
            if ($isZeroSign && (int)($record['zero_signed'] ?? 0) === 1) {
                return res()->success('已签署承诺书'); // 幂等
            }

            $this->writeReadLog($uid, $signFlowId, false);

            // 首次签署同样回写 e签宝核验回来的实名姓名（二道防线：用户可能在签署页当场更正，§14/R-06）
            self::syncVerifiedName($uid, $verifiedName);

            if ($isZeroSign) {
                // 0 元阶段签署：仅标记签署（status 保持 1），等待购礼包落位后转「待培训」
                $record->save([
                    'zero_signed' => 1,
                    // sign_time 列为 int 秒级；update_time 列为 bigint(13) 毫秒
                    'sign_time'   => time(),
                    'update_time' => msectime(),
                ]);
                AgreementGateService::invalidate($uid);
                return res()->success('签署成功');
            }

            // 约束 4：落位兜底保护（必须在推进 status 之前判定）
            if ($this->compensateZeroFallIfNeeded($uid, $record)) {
                return res()->success('已签署承诺书');
            }

            $record->save([
                'status'      => UserDistributor::STATUS_WAIT_TRAINING,
                'sign_time'   => time(),
                'update_time' => msectime(),
            ]);

            AgreementGateService::invalidate($uid);

            // 白名单用户：若后续已无未跳过步骤，自动完成注册（无需用户二次确认）
            $this->reconcileAndRegister($uid);

            return res()->success('签署成功');
        } catch (\Exception $e) {
            Log::error('签署落地失败: ' . $e->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 分支 A：重签（`bizType=2`）—— 纯留痕，**不触碰状态机**
     *
     * ⚠️ 不推进 `status`、不改 `is_distributor` / `level_v` / `zero_signed`、
     *    不调 `reconcileAndRegister()`、不发任何奖励（D3：只做签署动作）。
     */
    private function markResigned($record, int $uid, string $signFlowId, string $verifiedName): CHttpResponse
    {
        if ((int)($record['resign_status'] ?? 0) === 2) {
            return res()->success('已重新签署分销协议'); // 幂等
        }

        $record->save([
            'resign_status' => 2,
            'resign_time'   => time(),      // int 秒级
            'update_time'   => msectime(),  // bigint(13) 毫秒
        ]);

        // 留痕：仅刷新 update_time，**不覆盖首次签署的 ext**（约束 3）
        $this->writeReadLog($uid, $signFlowId, true);

        // 重签完成 → 门禁恢复
        AgreementGateService::invalidate($uid);
        self::syncVerifiedName($uid, $verifiedName);

        return res()->success('重新签署成功');
    }

    /**
     * 约束 4：0 元落位兜底保护
     *
     * 异常态判据：`zero_signed=1` 且 `status` 仍为「待签署」，但用户**已不处于 0 元未升级态**
     * （即已购礼包、落位逻辑未完成状态推进）。此时**禁止**直接置 `status=待培训` ——
     * 那会让落位逻辑的 `status === STATUS_WAIT_SIGN` 前置条件失效，导致
     * `settleAfterFall()` 内承担的**级别兑现**（1/2 市场布局 → `level_v=2` + `user_upgrade`）
     * 永久丢失。正确做法是触发落位补偿。
     *
     * @return bool true=命中异常态并已触发补偿（调用方应直接返回，不再推进状态）
     */
    private function compensateZeroFallIfNeeded(int $uid, $record): bool
    {
        if ((int)($record['zero_signed'] ?? 0) !== 1) {
            return false;
        }
        if ((int)$record['status'] !== UserDistributor::STATUS_WAIT_SIGN) {
            return false;
        }
        // 仍处 0 元未升级态（未购礼包）→ 属正常 0 元分支，不是落位异常
        if ($this->isZeroUnupgraded($uid)) {
            return false;
        }

        setErrLog('签署链路检测到0元落位异常态，触发落位补偿_uid:' . $uid);
        $userName = (string)($this->userModel->where('id', $uid)->value('username') ?? '');
        ZeroDistributorService::settleAfterFall($uid, $userName);
        return true;
    }

    /**
     * 写入「分销承诺书已读」留痕（存在则更新，否则新增）
     *
     * @param string $signFlowId 签署流程 ID，写入 `ext` 便于追溯
     * @param bool   $isResign   true=重签：**不覆盖**既有 `ext`（保留首次签署流程 ID）
     */
    private function writeReadLog(int $uid, string $signFlowId = '', bool $isResign = false): void
    {
        $now = msectime();
        $exists = $this->documentModel
            ->where('uid', $uid)
            ->where('document_type', DocumentReadLog::TYPE_DISTRIBUTION_COMMITMENT)
            ->find();

        if ($exists) {
            $update = ['update_time' => $now];
            if (!$isResign && $signFlowId !== '' && (string)($exists['ext'] ?? '') === '') {
                $update['ext'] = $signFlowId;
            }
            $exists->save($update);
            return;
        }

        $this->documentModel->insert([
            'uid'           => $uid,
            'document_type' => DocumentReadLog::TYPE_DISTRIBUTION_COMMITMENT,
            'status'        => 1,
            'ext'           => $signFlowId,
            'create_time'   => $now,
            'update_time'   => $now,
        ]);
    }

    /**
     * 以 e签宝核验回来的实名姓名校正 `users.true_name`（不一致时校正并记日志）
     *
     * 发起时已按 D8 落库用户填写值，此处为**二道防线**：用户可能在签署页当场「验证信息」更正。
     */
    public static function syncVerifiedName(int $uid, string $verifiedName): void
    {
        $verifiedName = trim($verifiedName);
        if ($uid <= 0 || $verifiedName === '') {
            return;
        }
        try {
            $user = (new Users())->where('id', $uid)->field('id,true_name')->find();
            if (empty($user)) {
                return;
            }
            $current = (string)($user['true_name'] ?? '');
            if ($current === $verifiedName) {
                return;
            }
            (new Users())->where('id', $uid)->save(['true_name' => $verifiedName]);
            if ($current !== '') {
                // 仅记 uid，不记录姓名内容之外的信息；姓名本身非高敏（不记身份证号）
                setErrLog('用户实名姓名与库中不一致，已按核验值校正 uid=' . $uid);
            }
        } catch (\Throwable $e) {
            setErrLog('校正用户实名姓名失败 uid=' . $uid, $e);
        }
    }

    /**
     * 签署分销承诺书（旧入口，过渡期保留）
     *
     * @deprecated 逻辑已抽取为 `markSigned()`；对外接口 `POST /api/distributor/sign`
     *             过渡期返回引导错误，不再经由本方法。保留仅为内部兼容与后台补偿。
     */
    public function signCommitment(int $uid): CHttpResponse
    {
        return $this->markSigned($uid, '', EsignSignFlow::BIZ_FIRST);
    }

    /**
     * 开班课培训完成度：仅统计「启用中的开班课（OPEN_CLASS）」
     *
     * 口径（2026-09-18 产品确认，替代原决策②「全部启用课程完成」）：
     *   培训完成 = 学完全部启用中的开班课；普通课程（FREE/PAID/MEMBER_ONLY）
     *   完课不计入、也不阻塞本判定。
     * 本方法为该口径的唯一判定实现（single source of truth），供
     *   - CourseService::completeTrainingIfAll()（完课上报自动触发 2→3）
     *   - DistributorService::completeTraining()（手动/兜底入口同口径校验）
     * 复用，避免多处实现漂移（与 isEligible 统一开班课准入判定的做法一致）。
     * user_course_progress 唯一键 (uid, course_id)：每门课至多一条进度，count 即课程数。
     *
     * @param int $uid
     * @return array{total:int,done:int,finished:bool} total=启用中开班课数；done=已完课数；
     *         finished=存在开班课且已全部完课（无启用中开班课时为 false，兜底策略由调用方决定）
     */
    public function openClassTrainingProgress(int $uid): array
    {
        $total = (int)(new Course())->where('type', Course::TYPE_OPEN_CLASS)
            ->where('status', Course::STATUS_ENABLED)
            ->whereNull('del_time')->count();
        $done = 0;
        if ($total > 0 && $uid > 0) {
            $done = (int)(new UserCourseProgress())->alias('p')
                ->join(['course' => 'c'], 'c.id = p.course_id')
                ->where('p.uid', $uid)
                ->where('p.status', UserCourseProgress::STATUS_COMPLETED)
                ->whereNull('p.del_time')
                ->where('c.type', Course::TYPE_OPEN_CLASS)
                ->where('c.status', Course::STATUS_ENABLED)
                ->whereNull('c.del_time')
                ->count();
        }
        return [
            'total'    => $total,
            'done'     => $done,
            'finished' => $total > 0 && $done >= $total,
        ];
    }

    /**
     * 完成分销培训学习
     */
    public function completeTraining(int $uid): CHttpResponse
    {
        try {
            $record = $this->distributorModel->where('uid', $uid)->find();
            if (empty($record)) {
                return res()->fail('尚未购买分销礼包');
            }
            // 0 元分销员未购礼包：不得推进培训（防白名单跳步/异常状态绕过，R8 加固）
            if ($this->isZeroUnupgraded($uid)) {
                return res()->fail('请先购买分销礼包');
            }
            if ((int)$record['status'] < UserDistributor::STATUS_WAIT_TRAINING) {
                return res()->fail('请先签署分销承诺书');
            }
            if ((int)$record['status'] >= UserDistributor::STATUS_WAIT_EXAM) {
                return res()->success('已完成培训');
            }

            // 口径（2026-09-18）：需学完「全部启用中的开班课」才可进入待考试；
            // 手动/兜底入口（POST /api/distributor/training）与自动触发走同一判定，避免绕开学习要求。
            // 无启用中的开班课时不拦截，保留旧接口兜底能力。
            $progress = $this->openClassTrainingProgress($uid);
            if ($progress['total'] > 0 && !$progress['finished']) {
                return res()->fail('请先学完全部开班课（进度 ' . $progress['done'] . '/' . $progress['total'] . '）后再完成培训');
            }

            $record->save([
                'status' => UserDistributor::STATUS_WAIT_EXAM,
                'training_time' => time(),
                'update_time' => time(),
            ]);

            // 学习课程送积分（活动 type=3 / 触发链路 learn_settle）：培训完成（2→3）后立即触发发放。
            // 发分整体被 try/catch 隔离（失败写失败台账，后台可重发），绝不影响培训状态落库；
            // 若调用方（完课上报 reportProgress）处于事务中，发分会并入该事务，保持一致回滚。
            try {
                (new \app\common\service\mall\MallActivityPointService())->grantByLearnSettle($uid);
            } catch (\Throwable $e) {
                setErrLog('学习课程送积分触发失败 uid=' . $uid, $e);
            }

            // 白名单用户：若已无未跳过步骤，自动完成注册（无需用户二次确认）
            $this->reconcileAndRegister($uid);

            return res()->success('培训完成');
        } catch (\Exception $e) {
            Log::error('完成培训失败: ' . $e->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 提交分销资格考试
     */
    public function submitExam(int $uid, array $answers): CHttpResponse
    {
        try {
            $record = $this->distributorModel->where('uid', $uid)->find();
            if (empty($record)) {
                return res()->fail('尚未购买分销礼包');
            }
            // 0 元分销员未购礼包：不得参加考试（R8 加固，切断 3→4→注册链路）
            if ($this->isZeroUnupgraded($uid)) {
                return res()->fail('请先购买分销礼包');
            }
            if ((int)$record['status'] < UserDistributor::STATUS_WAIT_EXAM) {
                return res()->fail('请先完成培训学习');
            }

            $examResult = $this->examService->submitExam($uid, $answers);
            if ($examResult->isFail()) {
                return $examResult;
            }

            $examData = $examResult->getData();
            $recordId = $examData['record_id'] ?? 0;

            if (!empty($examData['is_pass'])) {
                $now = time();
                $record->save([
                    'status' => UserDistributor::STATUS_WAIT_REGISTER,
                    'exam_record_id' => (int)$recordId,
                    'exam_pass_time' => $now,
                    'update_time' => $now,
                ]);

                return $this->doRegister($uid);
            }

            return $examResult;
        } catch (\Exception $e) {
            Log::error('提交考试失败: ' . $e->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 注册成为分销员（考试通过后自动调用，也可显式调用）
     */
    public function register(int $uid): CHttpResponse
    {
        try {
            $record = $this->distributorModel->where('uid', $uid)->find();
            if (empty($record)) {
                return res()->fail('尚未购买分销礼包');
            }
            // 0 元分销员未购礼包：不得注册（R8 加固，显式注册入口拦截）
            if ($this->isZeroUnupgraded($uid)) {
                return res()->fail('请先购买分销礼包');
            }
            if ((int)$record['status'] < UserDistributor::STATUS_WAIT_REGISTER) {
                return res()->fail('请先通过分销资格考试');
            }
            return $this->doRegister($uid);
        } catch (\Exception $e) {
            Log::error('注册分销员失败: ' . $e->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 执行注册为分销员
     */
    private function doRegister(int $uid): CHttpResponse
    {
        // 0 元分销员未购礼包：任何路径（含白名单/异常状态数据）均不得注册——
        // 最终执行点兜底，防止 status 被推高后直达注册（方案 R8 加固）
        if ($this->isZeroUnupgraded($uid)) {
            return res()->fail('请先购买分销礼包');
        }
        $record = $this->distributorModel->where('uid', $uid)->find();
        if (empty($record) || (int)$record['status'] < UserDistributor::STATUS_WAIT_REGISTER) {
            return res()->fail('尚未完成全部步骤');
        }
        if ((int)$record['status'] >= UserDistributor::STATUS_REGISTERED) {
            return res()->success('已成为分销员');
        }

        $now = time();
        $record->save([
            'status' => UserDistributor::STATUS_REGISTERED,
            'register_time' => $now,
            'update_time' => $now,
        ]);

        // 注册完成：清零 0 元身份标记（避免身份叠加歧义，方案 §3.11/R4）
        $this->userModel->where('id', $uid)->save([
            'is_distributor' => 1,
            'im_status' => 1,
            'is_zero_distributor' => 0,
        ]);

        // 开班课联动：成为正式分销员后，开通所有开班课（含在分销礼包内）的学习权益
        $this->grantOpenClassBenefits($uid);

        // 开启 IM 并强制退出登录，要求用户重新登录以生效 IM 配置
        //(new ApiTokenService())->exitByFreezeUid($uid);

        return res()->success('已成为分销员');
    }

    /**
     * 开通开班课（OPEN_CLASS）学习权益（决策③：成为分销员/购买礼包时，开班课含在礼包中）
     * 来源统一记为 distributor，唯一键 uid+course_id 保证幂等。
     * @param int $uid
     */
    public function grantOpenClassBenefits(int $uid): void
    {
        // 实现已迁至 DistributorOnboardingService（单一实现，供「正式注册完成」与
        // 「后台手动设为分销员」共用），此处仅保留入口以兼容既有调用方。
        (new DistributorOnboardingService())->grantOpenClassBenefits($uid);
    }

    /**
     * 回收开班课学习权益（决策④：分销员状态被回收时调用，标记 distributor 来源权益为失效）
     * 观看权限同时由“是否分销员”状态校验兜底拦截。
     * @param int $uid
     */
    public function recycleOpenClassBenefits(int $uid): void
    {
        try {
            (new UserCourseBenefit())->where('uid', $uid)
                ->where('source', UserCourseBenefit::SOURCE_DISTRIBUTOR)
                ->where('status', UserCourseBenefit::STATUS_VALID)
                ->whereNull('del_time')
                ->save(['status' => UserCourseBenefit::STATUS_INVALID, 'update_time' => msectime()]);
        } catch (\Throwable $e) {
            setErrLog('回收开班课权益失败 uid=' . $uid, $e);
        }
    }

    /**
     * 获取考试配置
     */
    public function getExamConfig(): CHttpResponse
    {
        return $this->examService->getConfig();
    }

    /**
     * 获取考试题目
     */
    public function getExamQuestions(): CHttpResponse
    {
        return $this->examService->getQuestions();
    }

    /**
     * 获取用户考试结果
     */
    public function getExamResult(int $uid): CHttpResponse
    {
        return $this->examService->getPassStatus($uid);
    }
}
