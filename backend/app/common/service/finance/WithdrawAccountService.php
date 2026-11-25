<?php
/**
 * 收款信息编排（开户 / 入驻 / 换卡 / 审核状态 / 失败重提）
 *
 * 对用户完全静默（方案 §6.7）：对外只讲「收款信息」，
 * 不出现汇付/开户/入驻/流水号；金额与卡号一律掩码。
 *
 * 落库：user_huifu（一人一户）+ user_bank（一人一卡，pay_type=6）
 */

namespace app\common\service\finance;

use app\common\service\CryptoService;
use app\common\service\huifu\HuifuAccountService;
use app\common\service\huifu\HuifuPayoutResult;
use support\Log;
use think\facade\Db;

class WithdrawAccountService
{
    private HuifuAccountService $account;

    public function __construct()
    {
        $this->account = new HuifuAccountService();
    }

    // ============================================================
    //  状态查询（前端开户页/提现页共用）
    // ============================================================
    public function status(int $uid): array
    {
        $hf = $this->hfRow($uid);
        $bank = $this->bankRow($uid);

        $status = $hf ? (int)$hf['status'] : 0;
        $text = match ($status) {
            0 => '未开通',
            1 => '资料提交中',
            2 => '资料提交中',
            3 => '资料核对中',
            4 => '可提现',
            5 => '资料需重新提交',
            default => '暂不可用',
        };

        return [
            'status'       => $status,
            'status_text'  => $text,
            'can_bind'     => in_array($status, [0, 5], true),
            'can_withdraw' => $status === 4 && $bank && (int)$bank['audit_status'] === 2,
            'has_card'     => (bool)$bank,
            'card_mask'    => $bank ? $this->maskCard((string)$bank['pay_card']) : '',
            'bank_name'    => $bank['pay_bank'] ?? '',
            'audit_status' => $bank ? (int)$bank['audit_status'] : 0,
            'audit_text'   => $bank ? $this->auditText((int)$bank['audit_status']) : '',
            'reject_reason' => $status === 5 ? '资料未通过，请核对后重新提交' : '',
        ];
    }

    // ============================================================
    //  提交开户 + 入驻
    // ============================================================
    public function bind(int $uid, array $in): array
    {
        $err = $this->validate($in, true);
        if ($err !== '') {
            return ['ok' => false, 'msg' => $err];
        }

        // 频控：同 uid 1 小时 ≤ 3 次
        $submitKey = 'huifu:bind:' . $uid;
        $cnt = (int)(\support\Redis::get($submitKey) ?? 0);
        if ($cnt >= 3) {
            return ['ok' => false, 'msg' => '提交过于频繁，请稍后再试'];
        }

        $user = Db::table('users')->where('id', $uid)->find();
        if (!$user) {
            return ['ok' => false, 'msg' => '用户不存在'];
        }

        // 与既有实名信息一致性（老数据可能已加密）
        $existName = (string)($user['true_name'] ?? '');
        if ($existName !== '' && $existName !== (string)$in['true_name']) {
            return ['ok' => false, 'msg' => '与账户实名信息不一致，请联系客服'];
        }
        $existCert = $this->decryptMaybe((string)($user['card_no'] ?? ''));
        if ($existCert !== '' && strtoupper($existCert) !== strtoupper((string)$in['cert_no'])) {
            return ['ok' => false, 'msg' => '与账户实名信息不一致，请联系客服'];
        }

        $certHash = hash('sha256', strtoupper((string)$in['cert_no']));
        $dup = Db::table('user_huifu')->where('cert_no_hash', $certHash)
            ->where('uid', '<>', $uid)->whereNull('del_time')->find();
        if ($dup) {
            return ['ok' => false, 'msg' => '该证件已绑定其他账号，请联系客服'];
        }

        $hf = $this->hfRow($uid);
        if ($hf && (int)$hf['status'] === 4) {
            return ['ok' => false, 'msg' => '收款信息已完善，无需重复提交'];
        }

        // ---- 1) 落库（开户中） ----
        $agreeVersion = (string)(sysConfig('basics', 'privacy_version') ?: 'v1');
        $save = [
            'uid'                => $uid,
            'name_enc'           => CryptoService::encrypt((string)$in['true_name']),
            'cert_no_enc'        => CryptoService::encrypt(strtoupper((string)$in['cert_no'])),
            'cert_no_hash'       => $certHash,
            'cert_no_mask'       => CryptoService::maskIdCard((string)$in['cert_no']),
            'cert_validity_type' => (int)$in['cert_validity_type'],
            'cert_begin_date'    => (string)$in['cert_begin_date'],
            'cert_end_date'      => (int)$in['cert_validity_type'] === 0 ? (string)($in['cert_end_date'] ?? '') : '',
            'mobile_no'          => (string)$in['mobile_no'],
            'status'             => 1,
            'reject_reason'      => '',
            'agree_version'      => $agreeVersion,
            'agree_time'         => msectime(),
            'agree_source'       => 'register',
            'update_time'        => msectime(),
        ];

        if ($hf) {
            Db::table('user_huifu')->where('id', $hf['id'])->update($save);
            $hfId = (int)$hf['id'];
        } else {
            $save['create_time'] = msectime();
            $hfId = (int)Db::table('user_huifu')->insertGetId($save);
        }
        \support\Redis::incr($submitKey);
        \support\Redis::expire($submitKey, 3600);

        // ---- 2) 个人开户 ----
        $indv = $this->account->indv([
            'uid'                => $uid,
            'name'               => (string)$in['true_name'],
            'cert_no'            => (string)$in['cert_no'],
            'cert_validity_type' => (int)$in['cert_validity_type'],
            'cert_begin_date'    => (string)$in['cert_begin_date'],
            'cert_end_date'      => (string)($in['cert_end_date'] ?? ''),
            'mobile_no'          => (string)$in['mobile_no'],
        ]);

        // 超时/网络异常属于「结果未知」：汇付可能已受理，不能判失败（否则用户重提会重复开户）
        if ($indv->isUncertain()) {
            Db::table('user_huifu')->where('id', $hfId)->update([
                'status'        => 1,
                'reject_reason' => mb_substr('开户提交超时：' . $indv->msg(), 0, 250),
                'update_time'   => msectime(),
            ]);
            return ['ok' => false, 'msg' => '提交超时，请稍后重试'];
        }
        if (!$indv->isOk() || (string)($indv->data()['huifu_id'] ?? '') === '') {
            $this->markFailed($hfId, '开户失败：' . $indv->msg());
            return ['ok' => false, 'msg' => '资料未通过，请核对后重新提交'];
        }

        $huifuId = (string)$indv->data()['huifu_id'];
        Db::table('user_huifu')->where('id', $hfId)->update([
            'huifu_id'    => $huifuId,
            'status'      => 2,
            'update_time' => msectime(),
        ]);

        setErrLog('测试config：');
        setErrLog(json_encode($this->cashConfig()));
        // ---- 3) 业务入驻 ----
        $open = $this->account->busiOpen([
            'uid'            => $uid,
            'huifu_id'       => $huifuId,
            'upper_huifu_id' => (string)$this->hfConfig()['huifuId'],
            'card_info'      => $this->cardInfo($in, (string)$in['true_name'], (string)$in['cert_no'], $uid),
            'cash_config'    => $this->cashConfig(),
        ]);

        // 超时/网络异常：汇付侧可能已经受理，判失败会让状态与实际不符（用户重提还可能重复入驻）。
        // 保持 status=2（待入驻），由 retry() 重新提交，后续可用 apply/query 或人工核对收敛。
        if ($open->isUncertain()) {
            Db::table('user_huifu')->where('id', $hfId)->update([
                'status'        => 2,
                'reject_reason' => mb_substr('入驻提交超时：' . $open->msg(), 0, 250),
                'update_time'   => msectime(),
            ]);
            return ['ok' => false, 'msg' => '提交超时，请稍后重试（请勿重复提交）'];
        }
        if (!$open->isOk()) {
            $this->markFailed($hfId, '入驻失败：' . $open->msg());
            return ['ok' => false, 'msg' => '资料未通过，请核对后重新提交'];
        }

        $openData = $open->data();
        $applyNo  = (string)($openData['apply_no'] ?? '');
        $tokenNo  = (string)($openData['token_no'] ?? '');
        // 入驻结果在 resp_business 里：[{"code":"S","type":"1"}]，code=S 表示业务已成功。
        // 实测（2026-11-05）响应**不返回 apply_no**，直接给 token_no —— 说明是「当场通过」，
        // 不是「审核中」。原实现无条件置 3 + 存空 apply_no，导致状态永远停在审核中且无法查询。
        $bizCode = $this->bizCode($openData['resp_business'] ?? '');

        if ($bizCode === 'S') {
            // 入驻成功：状态直接可用，卡审核通过
            Db::table('user_huifu')->where('id', $hfId)->update([
                'status'      => 4,
                'apply_no'    => '',
                'update_time' => msectime(),
            ]);
            $hfStatus = 4;
        } else {
            // 审核中（有 apply_no 才能查询）或未知：保持 3，等待 apply/query 或异步结果
            Db::table('user_huifu')->where('id', $hfId)->update([
                'status'      => 3,
                'apply_no'    => $applyNo,
                'update_time' => msectime(),
            ]);
            $hfStatus = 3;
        }
        if ($hfStatus === 3 && $applyNo === '') {
            Log::warning('入驻受理但无 apply_no，无法查询审核结果', [
                'uid' => $uid, 'huifu_id' => $huifuId, 'resp_business' => (string)($openData['resp_business'] ?? ''),
            ]);
        }

        // ---- 4) 结算卡落库（一人一卡） ----
        // 卡记录失败不能把「已受理」变成 500：用户会以为没提交而重提，导致重复入驻。
        // 缺失时由 changeCard 的无卡补录分支兜底（见下）。
        try {
            $bankId = $this->upsertBank($uid, $huifuId, $in, $tokenNo, $tokenNo !== '' ? 2 : 1);
        } catch (\Throwable $e) {
            $bankId = 0;
            Log::error('结算卡落库失败（入驻已受理，待补录）', [
                'uid' => $uid, 'error' => $e->getMessage(),
            ]);
        }

        return [
            'ok'   => true,
            'msg'  => $hfStatus === 4 ? '收款信息已完善' : '资料已提交，审核中',
            'data' => [
                'status'      => $hfStatus,
                'status_text' => $hfStatus === 4 ? '已可用' : '资料核对中',
                'bank_id'     => $bankId,
            ],
        ];
    }

    // ============================================================
    //  审核状态查询
    // ============================================================
    public function audit(int $uid, bool $refresh = false): array
    {
        $hf = $this->hfRow($uid);
        if (!$hf) {
            return $this->status($uid);
        }

        if ($refresh && (int)$hf['status'] === 3 && (string)$hf['huifu_id'] !== '') {
            // 无 apply_no 说明是「同步受理成功但状态未推进」的历史数据（入驻响应 code=S 时不返回
            // apply_no）：卡序列号已生成即代表结算卡已生效，直接收敛为可用，不再依赖汇付查询
            if ((string)$hf['apply_no'] === '') {
                $bank = $this->bankRow($uid);
                if ($bank && (string)$bank['token_no'] !== '') {
                    Db::table('user_huifu')->where('id', $hf['id'])->update([
                        'status'      => 4,
                        'update_time' => msectime(),
                    ]);
                    Db::table('user_bank')->where('id', $bank['id'])->update([
                        'audit_status' => 2,
                        'update_time'  => msectime(),
                    ]);
                }
                return $this->status($uid);
            }

            // 限流：10 秒一次
            $key = 'huifu:audit:' . $uid;
            if (!\support\Redis::setnx($key, '1')) {
                return $this->status($uid);
            }
            \support\Redis::expire($key, 10);

            $res = $this->account->applyQuery((string)$hf['huifu_id'], (string)$hf['apply_no'], $uid);
            if ($res->isOk()) {
                $this->applyAuditResult((int)$hf['id'], $uid, $res->data());
            } else {
                Log::warning('收款信息审核查询失败', ['uid' => $uid, 'msg' => $res->msg()]);
            }
        }

        return $this->status($uid);
    }

    // ============================================================
    //  换卡（原地覆盖，绝不新增/软删记录）
    // ============================================================
    public function changeCard(int $uid, array $in): array
    {
        $err = $this->validate($in, false);
        if ($err !== '') {
            return ['ok' => false, 'msg' => $err];
        }

        $hf = $this->hfRow($uid);
        if (!$hf || (int)$hf['status'] !== 4 || (string)$hf['huifu_id'] === '') {
            return ['ok' => false, 'msg' => '请先完善收款信息'];
        }
        $bank = $this->bankRow($uid);
        // 卡记录缺失（入驻受理时落库失败等历史异常）→ 允许补录，否则用户永远无法提现
        $isNewCard = !$bank;

        if ($bank && (int)$bank['audit_status'] === 1) {
            return ['ok' => false, 'msg' => '银行卡核对中，请稍后再试'];
        }
        if ($bank && (string)$bank['pay_card'] === (string)$in['bank_card']) {
            return ['ok' => false, 'msg' => '新卡与原卡一致'];
        }

        // 在途单：含 2（已转账待取现）与 7（待人工），否则在途资金可能落到旧卡
        $inflight = Db::table('finance_withdraw')
            ->where('uid', $uid)->where('channel', 'huifu')
            ->whereIn('remit_status', [0, 1, 2, 4, 7])
            ->whereNull('del_time')->count();
        if ($inflight > 0) {
            return ['ok' => false, 'msg' => '有提现正在处理中，请完成后再更换'];
        }

        // 换卡次数：≤2 次/日（补录不计次）
        $today = date('Ymd');
        $times = $bank ? (int)$bank['change_times'] : 0;
        if ($bank && (string)$bank['card_change_date'] !== $today) {
            $times = 0;
        }
        if (!$isNewCard && $times >= 2) {
            return ['ok' => false, 'msg' => '今日更换次数已达上限，请明日再试'];
        }

        $certNo = (string)$hf['cert_no_enc'] !== '' ? CryptoService::decrypt((string)$hf['cert_no_enc']) : '';
        $name = (string)$hf['name_enc'] !== '' ? CryptoService::decrypt((string)$hf['name_enc']) : '';

        $res = $this->account->busiModify((string)$hf['huifu_id'], $this->cardInfo($in, $name, $certNo, $uid), [], $uid);
        if (!$res->isOk()) {
            return ['ok' => false, 'msg' => '更换失败，请核对卡信息'];
        }

        $modifyData = $res->data();
        $tokenNo = (string)($modifyData['token_no'] ?? '');
        // 与入驻同口径：业务结果在 resp_business（code=S），不能只看 token_no。
        // 仅更新结算卡信息时可能返回 S 但不带卡序列号，此时也应视为生效。
        $bizCode = $this->bizCode($modifyData['resp_business'] ?? '');
        $auditStatus = ($tokenNo !== '' || $bizCode === 'S') ? 2 : 1;
        if ($tokenNo === '' && $bizCode === 'S') {
            // 卡记录会缺 token_no，取现时没有可用的卡序列号 → 必须告警人工补
            Log::warning('换卡成功但未返回卡序列号，取现可能失败', [
                'uid' => $uid, 'huifu_id' => (string)$hf['huifu_id'],
            ]);
        }

        if ($isNewCard) {
            // 补录：直接插入（不含换卡计数）
            $bankId = $this->upsertBank($uid, (string)$hf['huifu_id'], $in, $tokenNo, $auditStatus);
        } else {
            Db::table('user_bank')->where('id', $bank['id'])->update([
                'pay_card'         => (string)$in['bank_card'],
                'card_no_enc'      => CryptoService::encrypt((string)$in['bank_card']),
                'pay_bank'         => (string)$in['bank_name'],
                'prov_id'          => (string)$in['prov_id'],
                'area_id'          => (string)$in['area_id'],
                'token_no'         => $tokenNo,
                'audit_status'     => $auditStatus,
                'audit_msg'        => '',
                'change_times'     => $times + 1,
                'card_change_date' => $today,
                'update_time'      => msectime(),
            ]);
            $bankId = (int)$bank['id'];
        }

        return [
            'ok'   => true,
            'msg'  => $auditStatus === 2 ? ($isNewCard ? '收款信息已完善' : '银行卡已更换') : '银行卡已提交，核对中',
            'data' => [
                'bank_id'      => $bankId,
                'audit_status' => $auditStatus,
                'card_mask'    => $this->maskCard((string)$in['bank_card']),
            ],
        ];
    }

    // ============================================================
    //  失败重提（不重新开户）
    // ============================================================
    public function retry(int $uid, array $in): array
    {
        $hf = $this->hfRow($uid);
        // 5 = 失败；2 = 入驻未完成（提交超时等）——两者都允许重新提交
        if (!$hf || !in_array((int)$hf['status'], [2, 5], true)) {
            return ['ok' => false, 'msg' => '当前状态无需重新提交'];
        }
        if ((string)$hf['huifu_id'] === '') {
            // 开户就没成功：整条重来
            return $this->bind($uid, $in);
        }

        $err = $this->validate($in, false);
        if ($err !== '') {
            return ['ok' => false, 'msg' => $err];
        }

        $name = (string)$hf['name_enc'] !== '' ? CryptoService::decrypt((string)$hf['name_enc']) : '';
        $certNo = (string)$hf['cert_no_enc'] !== '' ? CryptoService::decrypt((string)$hf['cert_no_enc']) : '';

        $open = $this->account->busiOpen([
            'uid'            => $uid,
            'huifu_id'       => (string)$hf['huifu_id'],
            'upper_huifu_id' => (string)$this->hfConfig()['huifuId'],
            'card_info'      => $this->cardInfo($in, $name, $certNo, $uid),
            'cash_config'    => $this->cashConfig(),
        ]);
        // 超时/网络异常：结果未知，保持「入驻未完成」等用户重试，不判失败
        if ($open->isUncertain()) {
            Db::table('user_huifu')->where('id', $hf['id'])->update([
                'status'        => 2,
                'reject_reason' => mb_substr('重新入驻超时：' . $open->msg(), 0, 250),
                'update_time'   => msectime(),
            ]);
            return ['ok' => false, 'msg' => '提交超时，请稍后重试（请勿重复提交）'];
        }
        if (!$open->isOk()) {
            $this->markFailed((int)$hf['id'], '重新入驻失败：' . $open->msg());
            return ['ok' => false, 'msg' => '提交失败，请稍后再试'];
        }

        $data    = $open->data();
        $tokenNo = (string)($data['token_no'] ?? '');
        $applyNo = (string)($data['apply_no'] ?? '');
        // 与 bind() 同口径：resp_business.code=S 表示入驻已当场成功（此时不返回 apply_no）。
        // 若仍置 3，audit() 因 apply_no 为空永远不会查询，状态会永久停在「审核中」。
        $bizCode = $this->bizCode($data['resp_business'] ?? '');
        $status  = $bizCode === 'S' ? 4 : 3;

        Db::table('user_huifu')->where('id', $hf['id'])->update([
            'status'        => $status,
            'apply_no'      => $status === 4 ? '' : $applyNo,
            'reject_reason' => '',
            'update_time'   => msectime(),
        ]);
        $bankId = $this->upsertBank($uid, (string)$hf['huifu_id'], $in, $tokenNo, $tokenNo !== '' ? 2 : 1);

        return [
            'ok'   => true,
            'msg'  => $status === 4 ? '收款信息已完善' : '资料已提交，审核中',
            'data' => [
                'status'      => $status,
                'status_text' => $status === 4 ? '已可用' : '资料核对中',
                'bank_id'     => $bankId,
            ],
        ];
    }

    // ============================================================
    //  内部
    // ============================================================
    private function applyAuditResult(int $hfId, int $uid, array $data): void
    {
        // apply_status 文案口径：通过 / 拒绝 / 审核中
        $statusText = (string)($data['apply_status'] ?? '');
        $passed = str_contains($statusText, '通过') || str_contains($statusText, '成功');
        $rejected = str_contains($statusText, '拒绝') || str_contains($statusText, '失败');

        if ($passed) {
            Db::table('user_huifu')->where('id', $hfId)->update(['status' => 4, 'update_time' => msectime()]);
            Db::table('user_bank')->where('uid', $uid)->where('pay_type', 6)
                ->whereNull('del_time')->update(['audit_status' => 2, 'update_time' => msectime()]);
            return;
        }
        if ($rejected) {
            $this->markFailed($hfId, (string)($data['resp_desc'] ?? '审核未通过'));
        }
    }

    private function markFailed(int $hfId, string $reason): void
    {
        Db::table('user_huifu')->where('id', $hfId)->update([
            'status'        => 5,
            'reject_reason' => mb_substr($reason, 0, 250),
            'update_time'   => msectime(),
        ]);
    }

    /**
     * 解析 resp_business 业务结果码
     *
     * 汇付部分接口把「业务是否成功」放在 resp_business（JSON 字符串数组里），
     * 例如入驻成功返回 `[{"code":"S","type":"1"}]`；此时 resp_code=00000000 只代表请求成功。
     */
    private function bizCode($raw): string
    {
        if (!is_string($raw) || $raw === '') {
            return '';
        }
        $arr = json_decode($raw, true);
        if (!is_array($arr)) {
            return '';
        }
        foreach ($arr as $item) {
            if (is_array($item) && isset($item['code'])) {
                return strtoupper((string)$item['code']);
            }
        }
        return '';
    }

    private function upsertBank(int $uid, string $huifuId, array $in, string $tokenNo, int $auditStatus): int
    {
        $bank = $this->bankRow($uid);
        $save = [
            'pay_type'     => 6,
            'huifu_id'     => $huifuId,
            'pay_card'     => (string)$in['bank_card'],
            'card_no_enc'  => CryptoService::encrypt((string)$in['bank_card']),
            'pay_bank'     => (string)$in['bank_name'],
            'prov_id'      => (string)$in['prov_id'],
            'area_id'      => (string)$in['area_id'],
            'token_no'     => $tokenNo,
            'audit_status' => $auditStatus,
            'update_time'  => msectime(),
        ];
        if ($bank) {
            Db::table('user_bank')->where('id', $bank['id'])->update($save);
            return (int)$bank['id'];
        }
        $save['uid'] = $uid;
        // user_bank 的 username / mobile 是历史就有且 NOT NULL（username 无默认值），
        // 插入不带给 1364；true_name 存持卡人姓名（收款人）
        $user = Db::table('users')->where('id', $uid)->field('username,mobile,true_name')->find();
        $save['username']  = (string)($user['username'] ?? '');
        $save['mobile']    = (string)($user['mobile'] ?? '');
        $save['true_name'] = (string)($in['true_name'] ?? ($user['true_name'] ?? ''));
        $save['create_time'] = msectime();
        return (int)Db::table('user_bank')->insertGetId($save);
    }

    private function cardInfo(array $in, string $name, string $certNo, int $uid): array
    {
        $hf = $this->hfRow($uid);
        $card = [
            'card_type'          => '1',
            'card_name'          => $name,
            'card_no'            => (string)$in['bank_card'],
            'prov_id'            => (string)$in['prov_id'],
            'area_id'            => (string)$in['area_id'],
            'cert_type'          => '00',
            'cert_no'            => $certNo,
            // 官方示例中该字段是字符串（"0"/"1"），整数会让网关解析后类型不一致
            'cert_validity_type' => (string)(int)($hf['cert_validity_type'] ?? 1),
            'cert_begin_date'    => (string)($hf['cert_begin_date'] ?? ''),
            'default_cash_flag'  => '1',
        ];
        if ((int)$card['cert_validity_type'] === 0 && !empty($hf['cert_end_date'])) {
            $card['cert_end_date'] = (string)$hf['cert_end_date'];
        }
        return $card;
    }

    /**
     * 取现配置（官方 cash_config 子字段：cash_type / fix_amt / fee_rate 等）
     *
     * 注意 fix_amt（固定手续费）不是 fixed_amt；min_amt/max_amt 属于 settle_config_list，
     * 不在 cash_config 内——限额由本地配置 huifu_singleLimit 校验。
     */
    private function cashConfig(): array
    {
        return $this->buildCashConfig($this->hfConfig());
    }

    /**
     * 由配置数组组装入驻报文的 cash_config（纯函数，无副作用，便于单测）
     *
     * 规则（已确认 2026-11-05）：
     *   - 取现规则读汇付侧「统一设置」且手续费为 0，入驻**不需要**上送 cash_config（参数表为 N）；
     *     关闭时返回 []，busiOpen 里 jsonString([]) 得到空串，发送前被 filterEmptyParams 剔除。
     *   - 传了反而会因商户维度「费率底价类型(feeType)」未配置报 00000003，所以默认关闭。
     *   - 仅当将来需要按商户单独配置取现手续费时，才把 huifu_cashConfigEnable 置 1。
     *
     * @param array $cfg hfConfig() 的返回值（键不带 huifu_ 前缀）
     * @return array 空数组=不入参；否则返回包含单条配置的数组
     */
    public function buildCashConfig(array $cfg): array
    {
        if ((int)($cfg['cashConfigEnable'] ?? 0) !== 1) {
            return [];
        }

        // 注意用「空串判断」而非 ??：配置项存在但被清空时，?? 不会回退默认值，
        // 会向汇付发送 cash_type="" 而被判参数非法
        $cashType = (string)($cfg['cashType'] ?? '');
        $item = [
            'cash_type' => $cashType !== '' ? $cashType : 'T1',
            // fix_amt 与 fee_rate 至少填一项。fee_rate 单位是 %：
            // 汇付要求不低于「渠道商/上级商户费率底价 0.00+AMT*0.0002」（即 0.02%），
            // 填 0.00 会报 00000003「DM取现费率不能低于费率底价」，故固定 0.02。
            // out_fee_flag=1 外扣，该费率由平台承担，不影响用户到账金额。
            'fix_amt'   => '0.00',
            'fee_rate'  => '0.02',
            // 1=外扣（手续费由承担方出，用户到账=finish）；2=内扣（默认，从提现金额里扣）
            // 必须显式传 1，否则默认内扣会让用户到账少于前端承诺金额（D-08）
            'out_fee_flag' => '1',
        ];
        if (!empty($cfg['huifuId'])) {
            // 手续费外扣时必填：承担方 ID = 平台商户号
            $item['out_fee_huifu_id'] = (string)$cfg['huifuId'];
        }
        return [$item];
    }

    private function validate(array $in, bool $needIdentity): string
    {
        if ($needIdentity) {
            $name = trim((string)($in['true_name'] ?? ''));
            if (!preg_match('/^[\x{4e00}-\x{9fa5}·]{2,20}$/u', $name)) {
                return '请填写正确的中文姓名';
            }
            $cert = strtoupper(trim((string)($in['cert_no'] ?? '')));
            if (!$this->checkCertNo($cert)) {
                return '身份证号格式不正确';
            }
            $type = (int)($in['cert_validity_type'] ?? -1);
            if (!in_array($type, [0, 1], true)) {
                return '请选择证件有效期类型';
            }
            if (!preg_match('/^\d{8}$/', (string)($in['cert_begin_date'] ?? ''))) {
                return '请填写证件有效期开始日';
            }
            if ($type === 0) {
                $end = (string)($in['cert_end_date'] ?? '');
                if (!preg_match('/^\d{8}$/', $end) || $end <= date('Ymd')) {
                    return '证件有效期已过期，请更新后再提交';
                }
            }
            if (!preg_match('/^1[3-9]\d{9}$/', (string)($in['mobile_no'] ?? ''))) {
                return '请填写正确的手机号';
            }
        }

        $card = (string)($in['bank_card'] ?? '');
        if (!preg_match('/^\d{12,19}$/', $card) || !$this->luhn($card)) {
            return '请填写正确的借记卡卡号';
        }
        $bankName = trim((string)($in['bank_name'] ?? ''));
        if (mb_strlen($bankName) < 2 || mb_strlen($bankName) > 30) {
            return '请填写开户银行';
        }
        $prov = (string)($in['prov_id'] ?? '');
        $area = (string)($in['area_id'] ?? '');
        if (!preg_match('/^\d{6}$/', $prov) || !preg_match('/^\d{6}$/', $area)) {
            return '请选择开户行所在省市';
        }

        return $this->regionError($prov, $area);
    }

    /**
     * 省市编码合法性校验（数据源：region 表，area_code 为 GB/T 2260 六位码）
     *
     * 层级规则（与 RegionService 一致）：
     *   省   XX0000
     *   市   XXXX00
     *   区县 XXXXXX
     *
     * 汇付 prov_id/area_id 用的就是国标六位码（示例 310000/310100），可直接复用，
     * 无需单独维护地区码字典；但必须过滤 status=1——已撤销区划（region.status=0）
     * 传给汇付会被判为无效地区。
     */
    private function regionError(string $prov, string $area): string
    {
        $provExists = Db::table('region')
            ->where('area_code', $prov)
            ->where('area_code', 'like', '%0000')
            ->where('status', 1)
            ->whereNull('del_time')
            ->count();
        if (!$provExists) {
            return '请选择开户行所在省';
        }

        if (substr($area, 0, 2) !== substr($prov, 0, 2)) {
            return '开户行省市不匹配，请重新选择';
        }

        $areaExists = Db::table('region')
            ->where('area_code', $area)
            ->where('area_code', 'not like', '%0000')
            ->where('status', 1)
            ->whereNull('del_time')
            ->count();
        if (!$areaExists) {
            return '开户行所在市不正确，请重新选择';
        }

        return '';
    }

    private function checkCertNo(string $cert): bool
    {
        if (!preg_match('/^\d{17}[\dX]$/', $cert)) {
            return false;
        }
        $weights = [7, 9, 10, 5, 8, 4, 2, 1, 6, 3, 7, 9, 10, 5, 8, 4, 2];
        $codes = ['1', '0', 'X', '9', '8', '7', '6', '5', '4', '3', '2'];
        $sum = 0;
        for ($i = 0; $i < 17; $i++) {
            $sum += (int)$cert[$i] * $weights[$i];
        }
        if ($codes[$sum % 11] !== $cert[17]) {
            return false;
        }
        // 年龄 ≥ 18
        $birth = substr($cert, 6, 8);
        $age = (int)date('Y') - (int)substr($birth, 0, 4);
        return $age >= 18;
    }

    private function luhn(string $card): bool
    {
        $sum = 0;
        $alt = false;
        for ($i = strlen($card) - 1; $i >= 0; $i--) {
            $n = (int)$card[$i];
            if ($alt) {
                $n *= 2;
                if ($n > 9) {
                    $n -= 9;
                }
            }
            $sum += $n;
            $alt = !$alt;
        }
        return $sum % 10 === 0;
    }

    private function maskCard(string $card): string
    {
        return $card === '' ? '' : '**** **** **** ' . substr($card, -4);
    }

    private function auditText(int $status): string
    {
        return match ($status) {
            0 => '待提交',
            1 => '核对中',
            2 => '',
            3 => '未通过',
            default => '',
        };
    }

    private function decryptMaybe(string $value): string
    {
        if ($value === '') {
            return '';
        }
        try {
            return CryptoService::isEncrypted($value) ? CryptoService::decrypt($value) : $value;
        } catch (\Throwable $e) {
            return '';
        }
    }

    private function hfRow(int $uid): ?array
    {
        $row = Db::table('user_huifu')->where('uid', $uid)->whereNull('del_time')->find();
        return $row ? (array)$row : null;
    }

    private function bankRow(int $uid): ?array
    {
        $row = Db::table('user_bank')->where('uid', $uid)->where('pay_type', 6)
            ->whereNull('del_time')->find();
        return $row ? (array)$row : null;
    }

    private function hfConfig(): array
    {
        $raw = sysConfig('huifu') ?: [];
        $out = [];
        foreach ($raw as $k => $v) {
            $out[str_replace('huifu_', '', (string)$k)] = $v;
        }
        return $out;
    }
}
