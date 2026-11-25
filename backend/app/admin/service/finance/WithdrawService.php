<?php

namespace app\admin\service\finance;

use app\admin\model\finance\FinanceWithdraw;
use app\admin\model\system\SystemCoin;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;
use app\common\exceptions\AppException;
use app\common\service\CHttpResponse;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\facade\Db;
use Webman\RedisQueue\Redis;


class WithdrawService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new FinanceWithdraw();
        $this->model->relationSearch = true;
    }

    /**
     * 定制列表
     * @param $data
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getList($data)
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        // 手机/邮箱合并搜索：单个搜索框同时模糊匹配 user.mobile 与 user.email
        $mobileKw = null;
        foreach ($where as $k => $cond) {
            if (is_array($cond) && count($cond) === 3 && in_array($cond[0], ['user.mobile', 'mobile'], true) && strtoupper((string)($cond[1] ?? '')) === 'LIKE') {
                $mobileKw = trim((string)($cond[2] ?? ''), '%');
                unset($where[$k]);
            }
        }
        $listModel = $this->model->withJoin(['user'])->order($this->model->sort)->where($where);
        // 汇付通道筛选：渠道 / 汇付状态（后台「待重发」入口即 remit_status=8）
        $channel = trim((string)request()->get('channel', ''));
        if ($channel !== '') {
            $listModel = $listModel->where('channel', $channel);
        }
        $remitStatus = request()->get('remit_status', '');
        if ($remitStatus !== '' && $remitStatus !== null) {
            $listModel = $listModel->where('remit_status', (int)$remitStatus);
        }
        if ($mobileKw !== null) {
            $kw = $mobileKw;
            $listModel = $listModel->where(function ($q) use ($kw) {
                $q->where('user.mobile', 'LIKE', "%{$kw}%")->whereOr('user.email', 'LIKE', "%{$kw}%");
            });
        }
        if ($this->isPage === true) {
            $WithdrawType = arrConfig()->getParam('withdraw_type');
            $WithdrawStatus = arrConfig()->getParam('withdraw_status');
            $coinArr = (new SystemCoin())->column('name_cn,places','id');
            $result = $listModel->paginate($limit)->each(function ($item) use ($WithdrawType, $WithdrawStatus, $coinArr) {
                if (isset($WithdrawType[$item['type']])) {
                    $item['type_name'] = $WithdrawType[$item['type']];
                }
                if (isset($WithdrawStatus[$item['active']])) {
                    $item['active_name'] = $WithdrawStatus[$item['active']];
                }
                // 通道与汇付状态：后台可看到完整语义（含「待重发/待人工」），
                // 前端状态列据此覆盖 active_name，避免在途单显示成「待审核」
                $isHuifu = (string)($item['channel'] ?? 'manual') === 'huifu';
                $item['channel_text'] = $isHuifu ? '自动打款' : '人工打款';
                $item['remit_text'] = $isHuifu ? $this->remitText((int)($item['remit_status'] ?? 0)) : '';
                if (isset($coinArr[$item['coin_type']]['name_cn'])) {
                    $item['amount'] = number_format($item['amount'] ?? 0, ($coinArr[$item['coin_type']]['places'] ?? 2), '.', '');
                    $item['money'] = number_format($item['money'] ?? 0, ($coinArr[$item['coin_type']]['places'] ?? 2), '.', '');
                    $item['fee'] = number_format($item['fee'] ?? 0, ($coinArr[$item['coin_type']]['places'] ?? 2), '.', '');
                    $item['rate'] = number_format($item['rate'] ?? 0, ($coinArr[$item['coin_type']]['places'] ?? 2), '.', '');
                    $item['finish'] = number_format($item['finish'] ?? 0, ($coinArr[$item['coin_type']]['places'] ?? 2), '.', '');
                    $item['coin_name'] = $coinArr[$item['coin_type']]['name_cn'];
                }
                $item['post_time'] = formatTime($item['post_time']);
            });
        } else {
            $result = $listModel->select();
        }
        // 手机号统一来自 users 主表（冗余副本已删除）；并剥离 user 关联中的密码等敏感字段
        return res()->success($this->stripUserSensitive($result));
    }

    public function save($admin, $data)
    {
        // 审核结果必须明确（1审核通过 2审核失败）：缺少或非法时直接拒绝，
        // 避免后续 $data['active'] 访问未定义键抛 Undefined array key
        if (!isset($data['active']) || !in_array((int)$data['active'], [1, 2], true)) {
            return res()->fail('请选择审核结果（审核通过/审核失败）');
        }
        $ids = explode(',', (string)($data['id'] ?? ''));//支持批量审核
        unset($data['id']);

        // 汇付通道：只有「从未发起支付」的安全单（超出自动审核限额转人工的）才允许审核。
        // 放行已发起支付的单会导致「审核失败退款」与汇付已打款叠加 → 双退（方案 §7.6）。
        // 安全单判定：remit_status=0 且 pay_req_seq_id 为空（汇付侧没有任何交易）。
        $hfRows = $this->model->whereIn('id', $ids)->where('channel', 'huifu')
            ->field('id,remit_status,pay_req_seq_id')->select()->toArray();
        $hfSafe = [];
        $hfBlocked = 0;
        foreach ($hfRows as $hfRow) {
            if ((int)$hfRow['remit_status'] === 0 && (string)($hfRow['pay_req_seq_id'] ?? '') === '') {
                $hfSafe[] = (string)$hfRow['id'];
            } else {
                $hfBlocked++;
            }
        }
        if ($hfSafe === [] && $hfBlocked > 0) {
            return res()->fail('汇付通道提现单已发起打款，由系统自动处理，请在详情中使用查单/重发');
        }
        if ($hfRows !== []) {
            // 先剔除非安全汇付单，再把安全单并回待处理列表
            $ids = array_values(array_diff($ids, array_map(static fn($r) => (string)$r['id'], $hfRows)));
            $ids = array_merge($ids, $hfSafe);
        }
        $hfSafeMap = array_flip($hfSafe);

        $needQueue = [];
        Db::startTrans();
        try {
            foreach ($ids as $item) {
                $info = $this->model->find($item);
                if (empty($info)) {
                    throw new AppException('数据不存在('.$item.')');
                }
                if ($info['active'] != 0) {
                    throw new AppException('只有未审核过的记录才允许操作('.$item.')');
                }

                //更新审核状态信息
                $data['assessor'] = $admin['name'];
                $data['pass_time'] = msectime();
                $res = $info->save($data);
                if (!$res) {
                    throw new AppException('保存审核状态信息失败');
                }
                //用户审核失败退回入账
                if ((int)$data['active'] === 2 && $info['amount'] > 0) {
                    account($info['uid'])->typeCode('withdrawCancel')->coinId($info['coin_type'])->fromId($item)->about('提现审核失败退回入账')->send($info['amount']);
                    // 汇付安全单：同步打款状态，否则对账 ④ 段会报「状态=0 却有退回流水」，
                    // 用户侧状态文案也会停在「处理中」（userStatusText 只看 remit_status）
                    if (isset($hfSafeMap[$item])) {
                        Db::table('finance_withdraw')->where('id', $item)->update([
                            'remit_status'   => 3,
                            'audit_required' => 0,
                            'remit_msg'      => mb_substr('人工审核拒绝：' . (string)($data['about'] ?? ''), 0, 250),
                            'end_time'       => msectime(),
                        ]);
                    }
                }
                // 汇付安全单审核通过：清掉待审核标记 + 事务提交后投递，进入自动打款链路
                if ((int)$data['active'] === 1 && isset($hfSafeMap[$item])) {
                    $note = trim((string)($data['about'] ?? ''));
                    Db::table('finance_withdraw')->where('id', $item)->update([
                        'audit_required' => 0,
                        'remit_msg'      => '人工审核通过' . ($note === '' ? '' : ('：' . mb_substr($note, 0, 200))),
                    ]);
                    $needQueue[] = (int)$item;
                }
            }
            Db::commit();
        } catch (\Exception $exception) {
            Db::rollback();
            setErrLog($exception);
            return res()->fail('保存失败');
        }

        foreach ($needQueue as $qid) {
            try {
                Redis::send('huifu_withdraw-queue', ['v' => 1, 'id' => $qid], 0);
            } catch (\Throwable $e) {
                // 投递失败不影响审核结果：定时任务会扫描 remit_status=0 的单补投
                setErrLog('审核通过后队列投递失败，等待定时任务补投', $e);
            }
        }

        return res()->success(null, '保存成功');
    }

    public function withdrawDelete($admin, $id)
    {
        $info = $this->model->find($id);
        if (empty($info)) {
            return res()->fail('数据不存在');
        }
        // 汇付在途单 active 恒为 0，删除即全额退回余额 → 与汇付打款叠加造成双退
        if ((string)($info['channel'] ?? 'manual') === 'huifu') {
            return res()->fail('汇付通道提现单不可删除，请在详情中查单或走人工完结');
        }
        if ($info['active'] != 0) {
            return res()->fail('只能删除未审核状态下的提现记录');
        }
        Db::startTrans();
        try {
            $data['assessor'] = $admin['name'];
            $data['del_time'] = msectime();
            $res = $info->save($data);
            if (!$res) {
                throw new AppException('删除提现信息失败');
            }
            //用户审核失败退回入账
            if($info['active'] == 0 && $info['amount'] > 0){
                account($info['uid'])->typeCode('withdrawCancel')->coinId($info['coin_type'])->fromId($id)->about('提现审核失败被删除后退回入账')->send($info['amount']);
            }
            Db::commit();
        } catch (\Exception $exception) {
            Db::rollback();
            setErrLog($exception);
            return res()->fail('删除失败');
        }
        return res()->success(null, '删除成功');
    }

    public function getInfo($id)
    {
        $info = $this->model->withJoin(['user'])->find($id);
        if (empty($info)) {
            return res()->fail('数据不存在');
        }
        // 剥离 user 关联中的密码等敏感字段，仅保留 mobile/email
        if (isset($info['user'])) {
            $info['user'] = [
                'mobile' => $info['user']['mobile'] ?? '',
                'email'  => $info['user']['email'] ?? '',
            ];
        }
        $coinArr = (new SystemCoin())->column('name_cn,places','id');
        if (isset($coinArr[$info['coin_type']]['name_cn'])) {
            $info['coin_type_name'] =$coinArr[$info['coin_type']]['name_cn'];
        }
        // 通道与自动打款状态：详情页要能直接看到流水号与失败原因，否则运维只能翻库
        $isHuifu = (string)($info['channel'] ?? 'manual') === 'huifu';
        $info['channel_text']    = $isHuifu ? '自动打款' : '人工打款';
        $info['remit_text']      = $isHuifu ? $this->remitText((int)($info['remit_status'] ?? 0)) : '';
        $info['last_retry_text'] = !empty($info['last_retry_time'])
            ? date('Y-m-d H:i:s', (int)($info['last_retry_time'] / 1000)) : '';
        // 是否可人工审核：汇付单仅「从未发起支付」的转人工单（超自动审核限额）可审核，
        // 其余已进入自动打款流程，放行会与「审核失败退款」叠加造成双退
        $canAudit = (int)($info['active'] ?? 0) === 0;
        if ($isHuifu) {
            $canAudit = $canAudit
                && (int)($info['remit_status'] ?? 0) === 0
                && (string)($info['pay_req_seq_id'] ?? '') === '';
        }
        $info['can_audit'] = $canAudit;
        return res()->success(compact('info'));
    }

    /**
     * 获取待批量转账导出数据（银行批量转账模板）
     * 规则：
     *  1. 仅选取选中 ID 中 active IN (0,1) 的记录（0未处理、1审核成功待打款）
     *  2. 字段完整性校验：bank_user/bank_card/bank_name 非空且 finish>0，否则整体拒绝导出
     *  3. 固定字段：收款行联行号留空、附言/用途固定「奖金」
     * @param array $ids 选中的提现记录 ID
     * @return array|false 成功返回 ['list'=>导出数据, 'filtered'=>被状态过滤掉的条数]；字段不完整返回 false
     */
    public function getBatchTransferData(array $ids)
    {
        // 选中总数（用于计算被状态过滤的条数）
        $selectedCount = count($ids);

        $rows = $this->model
            ->whereIn('id', $ids)
            ->whereIn('active', [0, 1])
            // 只导出人工通道：汇付单导出后会被当成线下打款，与自动打款叠加造成重复出款
            ->where('channel', 'manual')
            ->field(['id', 'username', 'bank_user', 'bank_card', 'bank_name', 'finish'])
            ->orderRaw('FIELD(id, ' . implode(',', $ids) . ')')
            ->select()
            ->toArray();

        $filtered = $selectedCount - count($rows);

        // 字段完整性校验（银行批量转账容错低，任意一条不完整则整体拒绝）
        foreach ($rows as $row) {
            if (empty($row['bank_user']) || empty($row['bank_card']) || empty($row['bank_name']) || !is_numeric($row['finish']) || $row['finish'] <= 0) {
                return false;
            }
        }

        $list = [];
        foreach ($rows as $row) {
            $list[] = [
                'bank_user' => $row['bank_user'],
                'bank_card' => (string)$row['bank_card'],
                'bank_name' => $row['bank_name'],
                'bank_link' => '',          // 收款行联行号：统一留空
                'finish'    => $row['finish'],
                'remark'    => $row['username'].'_津贴',      // 附言/用途：固定填写
                //'username'  => $row['username'],
            ];
        }

        return ['list' => $list, 'filtered' => $filtered];
    }

    // ============================================================
    //  汇付通道运维（查单 / 重发 / 人工完结）
    // ============================================================

    public function syncHuifu($id)
    {
        $info = $this->model->find($id);
        if (empty($info)) {
            return res()->fail('数据不存在');
        }
        if ((string)($info['channel'] ?? 'manual') !== 'huifu') {
            return res()->fail('仅汇付通道单据支持查单');
        }
        $r = (new \app\common\service\finance\HuifuWithdrawService())->syncOne((int)$id);
        return $r['ok'] ? res()->success(null, $r['msg']) : res()->fail($r['msg']);
    }

    public function resendHuifu($admin, $id)
    {
        $info = $this->model->find($id);
        if (empty($info)) {
            return res()->fail('数据不存在');
        }
        if ((string)($info['channel'] ?? 'manual') !== 'huifu') {
            return res()->fail('仅汇付通道单据支持重发');
        }
        $r = (new \app\common\service\finance\HuifuWithdrawService())
            ->resend((int)$id, (string)($admin['name'] ?? ''));
        return $r['ok'] ? res()->success(null, $r['msg']) : res()->fail($r['msg']);
    }

    public function finishHuifu($admin, $data)
    {
        $id = (int)($data['id'] ?? 0);
        if ($id <= 0) {
            return res()->fail('参数错误');
        }
        $info = $this->model->find($id);
        if (empty($info)) {
            return res()->fail('数据不存在');
        }
        if ((string)($info['channel'] ?? 'manual') !== 'huifu') {
            return res()->fail('仅汇付通道单据支持人工完结');
        }
        $result = (string)($data['result'] ?? '');
        $remark = trim((string)($data['remark'] ?? ''));
        if (!in_array($result, ['paid', 'failed'], true)) {
            return res()->fail('请选择完结结果（已到账/未打款）');
        }
        if ($remark === '') {
            return res()->fail('请填写备注');
        }
        $r = (new \app\common\service\finance\HuifuWithdrawService())
            ->finishManual($id, $result, $remark, (string)($admin['name'] ?? ''));
        return $r['ok'] ? res()->success(null, $r['msg']) : res()->fail($r['msg']);
    }

    /** 汇付状态文案（后台可见完整语义） */
    private function remitText(int $status): string
    {
        return match ($status) {
            0 => '待打款',
            1 => '转账中',
            2 => '待取现',
            3 => '转账失败(已退回)',
            4 => '取现中',
            5 => '已到账',
            6 => '取现失败(待回冲)',
            7 => '待人工',
            8 => '待重发',
            default => '未知状态',
        };
    }

    /** 自动打款开关状态（止血开关） */
    public function pauseStatus()
    {
        $paused = (bool)\support\Redis::get(\app\queue\redis\fast\HuifuWithdraw::PAUSE_KEY);
        return res()->success(['paused' => $paused]);
    }

    /**
     * 暂停 / 恢复自动打款
     *
     * 消费端读到该键会直接丢弃新消息（不影响已投递的在途单查单），
     * 用于资金异常时的第一分钟止血；7 天自动过期，避免忘记恢复。
     */
    public function setPause($admin, bool $paused)
    {
        $key = \app\queue\redis\fast\HuifuWithdraw::PAUSE_KEY;
        if ($paused) {
            \support\Redis::set($key, (string)msectime());
            \support\Redis::expire($key, 86400 * 7);
        } else {
            \support\Redis::del($key);
        }
        setErrLog('汇付自动打款' . ($paused ? '已暂停' : '已恢复') . '，操作人：' . ($admin['name'] ?? '-'));
        return res()->success(['paused' => $paused], $paused ? '已暂停自动打款' : '已恢复自动打款');
    }
}