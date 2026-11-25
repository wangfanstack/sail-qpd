<?php

namespace app\common\model\user;

use app\common\model\BaseModel;
use app\common\model\distributor\DistributorUnlockWhitelist;
use app\common\model\esign\EsignSignFlow;
use app\common\model\Users;
use app\common\service\distributor\AgreementGateService;
use app\common\service\esign\EsignClient;
use support\Log;
use think\facade\Db;

/**
 * user_distributor 分销员申请记录表
 * @property integer $id (主键)
 * @property integer $uid 用户ID
 * @property integer $status 分销员申请状态【0=未开始、1=已购买礼包待签署、2=已签署待培训、3=已培训待考试、4=考试通过待注册、5=已注册分销员】
 * @property integer $sign_time 签署分销承诺书时间
 * @property integer $training_time 完成培训学习时间
 * @property integer $exam_record_id 考试记录ID
 * @property integer $exam_pass_time 考试通过时间
 * @property integer $register_time 注册为分销员时间
 * @property integer $resign_status 重签状态【0=不涉及、1=待重签、2=已重签】（D3，v3.2 新增）
 * @property integer $resign_time 重签完成时间（v3.2 新增）
 * @property integer $agreement_exempt 协议门禁豁免【0=否、1=是】（D11 两类人群，v3.2 新增）
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 */
class UserDistributor extends BaseModel
{
    /** 未开始 */
    const STATUS_NONE = 0;
    /** 已购买礼包待签署承诺书 */
    const STATUS_WAIT_SIGN = 1;
    /** 已签署待培训 */
    const STATUS_WAIT_TRAINING = 2;
    /** 已培训待考试 */
    const STATUS_WAIT_EXAM = 3;
    /** 考试通过待注册 */
    const STATUS_WAIT_REGISTER = 4;
    /** 已注册分销员 */
    const STATUS_REGISTERED = 5;

    /**
     * `document_read_log.document_type` = 4：分销协议/承诺书的签署（阅读）留痕
     *
     * 用途：既是 D3「存量重签」的判定依据（`markResign` 三重排除口径之一），
     * 也是 D11-(b)「后台手动设置的分销员」的豁免依据 —— 两者都以
     * 「**不存在** type=4 留痕」作为「从未签过任何协议」的标志。
     */
    const SIGN_TRACE_DOCUMENT_TYPE = 4;

    /** 状态映射 */
    const STATUS_MAP = [
        self::STATUS_NONE            => '未开始',
        self::STATUS_WAIT_SIGN       => '已购买礼包待签署',
        self::STATUS_WAIT_TRAINING   => '已签署待培训',
        self::STATUS_WAIT_EXAM       => '已培训待考试',
        self::STATUS_WAIT_REGISTER   => '考试通过待注册',
        self::STATUS_REGISTERED      => '已注册分销员',
    ];

    protected $connection = 'mysql';
    protected $table = 'user_distributor';
    protected $pk = 'id';

    /**
     * 创建分销员申请记录（礼包支付成功后调用）
     * @param int $uid
     * @return bool
     */
    public static function createApply(int $uid): bool
    {
        try {
            $model = new self();
            $exists = $model->where('uid', $uid)->find();
            if ($exists) {
                return true;
            }
            $now = time();
            $model->insert([
                'uid' => $uid,
                'status' => self::STATUS_WAIT_SIGN,
                'sign_time' => 0,
                'training_time' => 0,
                'exam_record_id' => 0,
                'exam_pass_time' => 0,
                'register_time' => 0,
                'create_time' => $now,
                'update_time' => $now,
            ]);
            return true;
        } catch (\Exception $e) {
            Log::error('创建分销员申请记录失败: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * 0 元分销员入驻记录预创建（幂等，绑定有效邀请人成功时由 RegisterService 调用）
     * - 无记录：创建一条 status=1（待签署）记录，承载 0 元协议签署（zero_signed）
     *   与购礼包后的状态流转（1→2 待培训）；
     * - 已有记录且 status=0（「未开始」历史脏数据）：修正为 status=1；
     * - 其他情况不做任何写入。
     * @param int $uid
     * @return bool
     */
    public static function ensureZeroApply(int $uid): bool
    {
        if ($uid <= 0) {
            return false;
        }
        try {
            $model = new self();
            $exists = $model->where('uid', $uid)->whereNull('del_time')->find();
            if ($exists) {
                if ((int)$exists['status'] === self::STATUS_NONE) {
                    $exists->save([
                        'status' => self::STATUS_WAIT_SIGN,
                        'update_time' => time(),
                    ]);
                }
                return true;
            }
            return self::createApply($uid);
        } catch (\Exception $e) {
            Log::error('创建0元分销员入驻记录失败: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * 确保「已注册分销员」申请记录存在（幂等，**仅补建缺失行，不改动既有行**）
     *
     * 用途：供「人工设为分销员」的三条入口复用：
     *   · `DistributorAdminService::setDistributor()`  后台「分销员管理」页
     *   · `UsersService::edit()`                       后台「用户管理」页设等级
     *   · 上级「1&2 市场布局」自动升老板（`DistributorOnboardingService::upgradeReferrerToBoss()`）
     *
     * ⚠️ **为什么要统一收口**：前两条「后台设置分销员」入口历史上行为不一致 ——
     *    `setDistributor()` 会建记录，而 `edit()` / 自动升老板只写
     *    `users.is_distributor` / `level_v`，**不建记录**。后果：
     *      ① `AgreementGateService::compute()` 查不到记录 → 直接判「协议无效」→
     *         `isEligibleInviter()`（邀请资格）与 `isEligible()`（开班课准入）**双双被收回**
     *         （compute() 对「无记录」没有任何兜底）；
     *      ② `api/UsersService` 返回的 `distributor_status` 显示为「未开始」，
     *         一个 `level_v=2` 的老板在前端被显示成「未开始入驻」。
     *    实测（2026-10 联调）：99 名分销员中 **16 人无记录**（16.2%），其名下共 36 个直推下级。
     *
     * ⚠️ **不要用 `createApply()` 代替本方法**：它写 `status=1`（已购待签署），
     *    会把「已注册分销员/老板」错标为「待签署」。本方法写 `status=5`，
     *    与 `setDistributor()` 的既有口径保持一致。
     *
     * 字段口径（沿用 `setDistributor()` 的「一键注册」语义）：
     *   · `status=5`、`zero_signed=0`、`exam_record_id=0`；
     *   · 各里程碑时间戳 = 当前时间（**非**真实逐级完成，仅供后台列表与流程展示）；
     *   · `create_time` / `update_time` 用**秒** —— 本表特例：列类型是 `bigint(13)`
     *     （名义毫秒）但全表实际存秒（`createApply` / `setDistributor` 均写 `time()`）。
     *     写毫秒会让本行在后台按 `create_time DESC` 排序时排到「2286 年」之外。
     *   · `agreement_exempt`：**一律置 1**（口径 B，2026-10-12 产品确认）——
     *     人工设为分销员即视为持有有效协议、免签署，不再按 `type=4` 留痕区分。
     *     ⚠️ 必须在此处就赋值：D11-(b) 是一次性回填脚本，新记录不会再被它覆盖，
     *        否则新建记录 `agreement_exempt=0` 且无签署记录 → 仍会被门禁拦住。
     *
     * @param int $uid 用户 ID
     * @return bool 是否已确保存在；非法 uid 或异常时返回 false
     *              （**不抛异常**：补记录是「设级」的附带动作，不应连带让设级失败）
     */
    public static function ensureRegistered(int $uid): bool
    {
        if ($uid <= 0) {
            return false;
        }
        try {
            $model = new self();
            $hasSignTrace = self::hasSignTrace($uid);
            $existing = $model->where('uid', $uid)->find();

            if ($existing) {
                // 已有记录：**不推进流程状态**（若统一提升为 status=5，会把 0 元分销员的
                // status=1「待签署」直接跳级，绕过协议签署流程），但**补齐 D11-(b) 豁免标记**。
                //
                // ⚠️ 这条分支不是可选项：后台「分销员管理」的「设为分销员」按钮是**行内操作**，
                //    只出现在已有记录的行上（列表源自 user_distributor），
                //    因此该按钮 **100% 走这条分支**，永远不会走到下面的「补建」分支。
                //    历史实现在此不写 agreement_exempt，导致「设了分销员却没进协议豁免」，
                //    用户仍被门禁拦住（2026-10-12 联调实测）。
                self::ensureSignExempt($uid, $existing, $hasSignTrace);
                return true;
            }

            $now = time();
            $model->insert([
                'uid'              => $uid,
                'status'           => self::STATUS_REGISTERED,
                'zero_signed'      => 0,
                'sign_time'        => $now,
                'training_time'    => $now,
                'exam_record_id'   => 0,
                'exam_pass_time'   => $now,
                'register_time'    => $now,
                // 口径 B（2026-10-12 产品确认）：人工设为分销员 = 视为持有有效协议，
                // 一律免签署 —— 不再按 type=4 留痕区分（留痕仅用于审计日志）。
                'agreement_exempt' => 1,
                'create_time'      => $now,
                'update_time'      => $now,
            ]);
            return true;
        } catch (\Throwable $e) {
            // 静默失败可观测（工程约定）：留痕供巡检补正
            setErrLog('补建分销员申请记录失败 uid:' . $uid, $e);
            return false;
        }
    }

    /**
     * 是否存在「分销协议签署」留痕（`document_read_log.type=4`）
     *
     * 这是 D3（存量重签）与 D11-(b)（后台手动设置者免签署）共用的判定依据：
     * 「**不存在** type=4 留痕」= 从未签过任何协议。
     */
    private static function hasSignTrace(int $uid): bool
    {
        return (int)Db::name('document_read_log')
            ->where('uid', $uid)
            ->where('document_type', self::SIGN_TRACE_DOCUMENT_TYPE)
            ->whereNull('del_time')
            ->count() > 0;
    }

    /**
     * 补齐协议豁免（人工设为分销员即视为有效协议），并清门禁缓存
     *
     * ⚠️ **口径 B（2026-10-12 产品确认，与 D11-(b) 原始口径不同）**：
     *    不按 `type=4` 留痕区分 —— 人工「设为分销员」**一律**置 `agreement_exempt = 1`。
     *    原始 D11-(b) 只豁免「从未签过协议者」，已签署过旧协议者应走 D3 重签；
     *    本口径对应「上线不要求已签署过的重签」这一产品决定。
     *
     *    **后果需知晓**：门禁对这批人失去约束力（`compute()` 第 ① 步即放行），
     *    e签宝签署链路对他们形同虚设。日后若要收回，需把 `agreement_exempt` 改回 0，
     *    并按 D3 走 `markResign` 重签流程。
     *
     * 幂等：已豁免时不做任何写入。
     *
     * @param mixed $record       已有记录（模型实例，须含 agreement_exempt）
     * @param bool  $hasSignTrace 是否已有签署留痕 —— **仅写入审计日志**，不参与判定
     */
    private static function ensureSignExempt(int $uid, $record, bool $hasSignTrace): void
    {
        if ((int)($record['agreement_exempt'] ?? 0) === 1) {
            return;
        }

        // 关闭自动时间戳写入（同 setDistributor）：本表 update_time 惯例是「秒」，
        // 自动时间戳会写 13 位毫秒
        $record->isAutoWriteTimestamp(false)->save([
            'agreement_exempt' => 1,
            'update_time'      => time(),
        ]);

        // ⚠️ 豁免变更**必须**清门禁缓存，否则最长 300 秒内仍按旧值（无效）继续拦截，
        //    表现为「后台明明设了，用户还是进不去」
        AgreementGateService::invalidate($uid);

        setErrLog('设为分销员时补齐协议豁免 uid:' . $uid
            . '（type=4 留痕：' . ($hasSignTrace ? '有' : '无') . '）');
    }

    /**
     * 0 元「签署已完成」判定（按已加载的记录，避免额外查询）
     *
     * 判据（三选一）：
     *   ① 真实签署：`zero_signed = 1`；
     *   ② 后台协议豁免：`agreement_exempt = 1`；
     *   ③ 后台白名单跳过签署：`skip_steps & SKIP_STEP_SIGN`。
     * 任一成立即视为已签署，**用户端不得再要求签署协议**。
     *
     * @param array|object $record    user_distributor 记录（须含 zero_signed / agreement_exempt）
     * @param int          $skipSteps 白名单跳过步骤位掩码（0 = 无）
     * @return bool
     */
    public static function isZeroSignSatisfiedByRecord($record, int $skipSteps = 0): bool
    {
        if (empty($record)) {
            return false;
        }
        if ((int)($record['zero_signed'] ?? 0) === 1) {
            return true;
        }
        if ((int)($record['agreement_exempt'] ?? 0) === 1) {
            return true;
        }
        return ($skipSteps & DistributorUnlockWhitelist::SKIP_STEP_SIGN) === DistributorUnlockWhitelist::SKIP_STEP_SIGN;
    }

    /**
     * 邀请人资格判定（单一来源，供注册/绑定与后台邀请人查询共用，C4 已确认）
     *
     * 满足其一即具备邀请资格：
     *   ① 正式分销员/老板：level_v >= 1 且 is_distributor = 1（原口径）；
     *   ② 0 元分销员（含升级中）：is_zero_distributor = 1 且「签署已完成」——
     *      真实签署（zero_signed=1）/ 后台协议豁免（agreement_exempt=1）/
     *      白名单跳过签署（skip_steps bit1）任一成立。
     *
     * @param mixed $candidate 邀请码候选用户（模型或数组，需含 id/level_v/is_distributor/is_zero_distributor）
     * @return bool
     */
    public static function isEligibleInviter($candidate): bool
    {
        if (empty($candidate)) {
            return false;
        }
        $uid = (int)($candidate['id'] ?? 0);
        if ($uid <= 0) {
            return false;
        }

        $pass = false;
        if ((int)($candidate['level_v'] ?? 0) >= 1 && (int)($candidate['is_distributor'] ?? 0) === 1) {
            $pass = true;
        } elseif ((int)($candidate['is_zero_distributor'] ?? 0) === 1) {
            // 0 元分销员：真实签署 / 后台协议豁免 / 白名单跳过签署，均视为已签署（与用户端免签口径一致）
            $zeroRow = (new self())->where('uid', $uid)
                ->whereNull('del_time')
                ->field('zero_signed,agreement_exempt')->find();
            $pass = !empty($zeroRow) && self::isZeroSignSatisfiedByRecord(
                $zeroRow->toArray(),
                DistributorUnlockWhitelist::getSkipSteps($uid)
            );
        }
        if (!$pass) {
            return false;
        }

        // D14 协议有效性门禁（v3.2 §10.5）：待重签 / 无有效电子签署记录者不得作为邀请人。
        // 收口于此，可同时覆盖「注册带邀请码（RegisterService::invCode）」、
        // 「绑定邀请人（POST /api/user/bind）」与「后台邀请人查询」三处调用。
        //
        // ⚠️ **邀请资格刻意保持严格**：只认 e签宝新协议 + 豁免，**不含存量 sign_time**
        //    （与开班课准入分开，见 hasSignedAgreement() 的对照表）。
        return AgreementGateService::hasValidAgreement($uid);
    }

    /**
     * 「已签署分销协议」判定 —— **开班课准入专用**，与邀请资格口径**刻意分开**
     *
     * ---------------------------------------------------------------------------
     * ⚠️ 与 `AgreementGateService::hasValidAgreement()` 的区别（**不要再合并**）：
     *
     *   | 用途 | 判定方法 | 覆盖存量协议 |
     *   |---|---|---|
     *   | 邀请资格 `isEligibleInviter()` | `hasValidAgreement()`（D14 门禁） | ❌ 只认 e签宝 + 豁免 |
     *   | 开班课准入 `isEligible()` | **本方法** | ✅ 含存量承诺书 |
     *
     *   分开的原因（2026-10 产品确认）：开班课是**已付费权益** —— 买了礼包又签了
     *   承诺书的存量用户必须能学；而邀请资格是**对外拉人**的安全边界，保持严格
     *   （待重签者不得邀请），避免「放宽学习权限」顺带放开拉人。
     *
     * ---------------------------------------------------------------------------
     * 判定顺序（短路，**顺序不可调换**）：
     *   ① 无 `user_distributor` 记录                      → 未签（无签署主体）
     *   ② `agreement_exempt = 1`                          → 已签（后台设级豁免）
     *   ③ `resign_status = 1`（待重签）                    → **未签**（必须先于 ④⑤）
     *   ④ `sign_time > 0`                                 → 已签（存量承诺书 / 0 元签署）
     *   ⑤ 存在 `env=当前环境` 且 `status=2` 的 e签宝记录   → 已签（新协议）
     *   ⑥ 其它                                            → 未签
     *
     *   🔴 **为什么必须有 ④**：e签宝是本轮新上线能力，`esign_sign_flow` 在生产上
     *   **没有历史数据**。只认 ⑤ 会让所有「买了礼包、也签了承诺书（`sign_time > 0`）」
     *   的存量用户升级后**全部失去开班课** —— 表现为「我明明买了也签了，怎么不能看」。
     *   （与 `markResign` 那次「只认新凭证、不给旧数据留通道」是同一类问题。）
     *
     *   顺序同时兼顾性能：`sign_time > 0` 在 ④ 先判，最常见的存量用户
     *   **只需 1 条 `user_distributor` 查询**即可返回，不会白跑一次 `esign_sign_flow`。
     *
     * @param int $uid
     * @return bool 是否可视为「已签署分销协议」
     */
    public static function hasSignedAgreement(int $uid): bool
    {
        if ($uid <= 0) {
            return false;
        }

        $record = (new self())->where('uid', $uid)
            ->whereNull('del_time')
            ->field('agreement_exempt,resign_status,sign_time')
            ->find();

        // ⑤ 仅在 ①②③④ 均未定论时才查 e签宝（省一次查询）
        $esignFinished = false;
        if ($record
            && (int)($record['agreement_exempt'] ?? 0) !== 1
            && (int)($record['resign_status'] ?? 0) !== 1
            && (int)($record['sign_time'] ?? 0) <= 0
        ) {
            $esignFinished = EsignSignFlow::hasFinished($uid, EsignClient::env());
        }

        return self::decideSignedAgreement(
            $record ? $record->toArray() : null,
            $esignFinished
        );
    }

    /**
     * 「已签署分销协议」的**纯判定**（无 IO）
     *
     * 抽成纯函数是为了让判定逻辑**可被行为断言覆盖**：仅做字符串匹配的断言
     * 发现不了「顺序写反」或「漏掉存量标记」这类错误（`resolveEnv()` 已用过同一手法）。
     *
     * @param array|null $record        user_distributor 行（需含 agreement_exempt / resign_status / sign_time）
     * @param bool       $esignFinished 是否已有当前环境的 e签宝完成记录
     * @return bool
     */
    public static function decideSignedAgreement($record, bool $esignFinished): bool
    {
        // ① 无签署主体
        if (empty($record)) {
            return false;
        }
        // ② 豁免（后台设级人群，口径 B 一律豁免）
        if ((int)($record['agreement_exempt'] ?? 0) === 1) {
            return true;
        }
        // ③ 待重签：必须重签，**不能再靠存量 sign_time 蒙混过关**
        if ((int)($record['resign_status'] ?? 0) === 1) {
            return false;
        }
        // ④ 存量承诺书 / 0 元签署（markSigned 对两条分支都会写 sign_time）
        if ((int)($record['sign_time'] ?? 0) > 0) {
            return true;
        }
        // ⑤ e签宝新协议
        return $esignFinished;
    }

    /**
     * 是否满足分销员条件（开班课准入）——统一判定入口
     *
     * 前置排除（0 元分销员未升级态，2026-09 产品确认）：
     *   ➓ users.is_zero_distributor = 1 且 users.level_v = 0（已绑定邀请人但未购礼包）
     *       → 不通过。0 元阶段绑定时会预创建 status=1 记录承载协议签署，若无非本排除
     *         分支，条件① 会直接放行（误开放开班课与培训），故排除必须前置于①。
     *         购礼包落位后 level_v>=1，本分支不再命中，开班课权限随级别自然恢复（N1 已确认）。
     *
     * 判断顺序：
     *   ① 已成功购买礼包：本人 user_distributor 记录存在且 status > 0
     *      （礼包支付成功时由 createApply 写入，status 从 1「已购待签署」起）；
     *   ② 后台已设置分销员级别：`users.level_v > 0`
     *      （后台设为分销员=1 / 老板=2 时同步写 is_distributor=1、level=level_v）；
     *      ①② 为「或」，满足任一即通过身份判定；
     *   ③ **已签署分销协议**：走 `hasSignedAgreement()`（**开班课专用口径**，
     *      覆盖存量承诺书 `sign_time > 0` + e签宝新协议 + 豁免；待重签者拦截）。
     *      与邀请资格用的 D14 门禁**刻意分开**，详见该方法注释。
     *
     * 条件边界（命中任一即不通过）：
     *   - uid <= 0（未登录/游客）；
     *   - 0 元未升级态（is_zero_distributor=1 且 level_v=0，见前置排除）；
     *   - 申请记录 status = 0（「未开始」历史脏数据）→ 不算已购礼包（按 status>0 判定，而非"记录是否存在"）；
     *   - 申请记录或用户已软删（del_time 非空）；
     *   - user_distributor 与 users 两条均不满足。
     *
     * 处理方式：本方法只返回布尔值，不做任何写入；调用方按各自业务返回拒绝提示
     * （如「请先成为分销员」+ 业务错误码），用户的学习进度/权益数据保持不动。
     * 数据说明：礼包退款当前无回写链路，记录不会因退款删除（沿用现状，如需"退款即收回"需另在退款流程补状态位）。
     */
    public static function isEligible(int $uid): bool
    {
        if ($uid <= 0) {
            return false;
        }

        // ➓ 前置排除：0 元分销员未升级态（绑定即预创建记录，必须先于 ① 排除）
        $user = (new Users())->where('id', $uid)
            ->whereNull('del_time')
            ->field('level_v,is_zero_distributor')
            ->find();
        if (empty($user)) {
            return false;
        }
        $levelV = (int)($user['level_v'] ?? 0);
        $isZero = (int)($user['is_zero_distributor'] ?? 0);
        if ($isZero === 1 && $levelV === 0) {
            return false;
        }

        // ① 已成功购买礼包（status>0，排除「未开始」的 0）
        // ② 后台已设置分销员级别（users.level_v > 0，沿用上方查询结果）
        $applied = (new self())->where('uid', $uid)
            ->where('status', '>', self::STATUS_NONE)
            ->whereNull('del_time')
            ->value('id');
        if (empty($applied) && $levelV <= 0) {
            return false;
        }

        // ③「已签署分销协议」——**开班课专用口径**（不是 D14 门禁）：
        //    覆盖「存量承诺书（sign_time > 0）+ e签宝新协议 + 豁免」，待重签者仍拦截。
        //    收口于此，可同时覆盖开班课列表（CourseClassService::isDistributor）、
        //    课程详情 / 播放 / 进度上报 / 按钮态（CourseService::benefitOrDistributor）全部入口。
        //
        // ⚠️ 不要改回 `AgreementGateService::hasValidAgreement()`：那个只认 e签宝记录，
        //    会让所有存量「买包 + 签承诺书」的用户在升级后失去开班课
        //    （详见 hasSignedAgreement() 上方的对照表与 🔴 说明）。
        return self::hasSignedAgreement($uid);
    }
}