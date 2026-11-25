<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/8/2
 * Time: 11:59
 */

namespace app\common\service\pay;

use app\common\model\pay\PayRecord;
use think\Collection;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\db\Query;
use think\Model;

class PayRecordService
{
    protected $model;

    public function __construct()
    {
        $this->model = new PayRecord();
    }

    /**
     * 添加支付记录
     * @param $module /模块类型
     * @param $from /来源id
     * @param $payment /支付方式
     * @param $payAmount /实际支付金额
     * @param $amount /支付金额
     * @param $rate /汇率
     * @param string|null $paycode /关键码
     * @param array|null $payment_info /payment_info(json)
     * @param int $isMerge 是否为合并订单支付【0否、1是】
     * @param array $orderInfo /合并订单时为组合订单信息
     * @return bool
     */
    public function addRecord($module, $from, $payment, $payAmount, $amount, $rate, string $paycode = null, array $payment_info = null, $isMerge = 0, array $orderInfo = [], string $channel = null)
    {
        $config = config('pay.area_table');
        $data = [
            'from_table' => $config[$module] ?? '',
            'from_id' => $from,
            'payment' => $payment,
            'finish' => $payAmount,
            'amount' => $amount,
            'rate' => $rate,
            'is_merge' => $isMerge,
            'payment_info' => '{}', // 不能使用 json_encode([]), 会导致后续插入新值失败。后续直接写流水号等信息
        ];
        if ($orderInfo) {
            $data['order_info'] = json_encode($orderInfo);
        }
        if ($payment_info) {
            $data['payment_info'] = json_encode($payment_info);
        }
        if ($paycode) {
            $data['paycode'] = $paycode;
            $data['status'] = 0;
        } else {
            // 内部支付（余额/积分等）创建即支付成功，记录实际支付时间
            $data['status'] = 2;
            $data['pay_time'] = msectime();
        }
        $data['channel'] = $channel;

        return $this->model->save($data);
    }

    /**
     * 是否已经支付
     * @param string $fromId
     * @param string|null $fromTable
     * @return bool
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function checkIsPay(string $fromId, string $fromTable = null): bool
    {
        $res = $this->getOrderPayFinishInfo($fromId, $fromTable);
        if (empty($res)) {
            return false;
        }
        return $res['pay_amount'] == $res['finish'];
    }

    /**
     * 是否退款处理中
     * @param string $fromId
     * @param string|null $fromTable
     * @return bool
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function checkIsRefundIng(string $fromId, string $fromTable = null)
    {
        $model = $this->model->where('from_id', $fromId);
        if ($fromTable) {
            $model->where('from_table', $fromTable);
        }
        $model->where('status', PayBusiness::TRADE_REFREDING);
        $info = $model->field('id')->find();
        return $info ? true : false;
    }

    /**
     * 是否存在进行中（待支付/交易中）的支付记录
     * 用于防止同一订单同一阶段被重复发起支付
     * @param string $fromId
     * @param string|null $fromTable
     * @return bool
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    /*public function checkIsPaying(string $fromId, string $fromTable = null): bool
    {
        $model = $this->model->where('from_id', $fromId);
        if ($fromTable) {
            $model->where('from_table', $fromTable);
        }
        $model->whereIn('status', [PayBusiness::TRADE_ING, PayBusiness::TRADE_AUDITS]);
        $info = $model->field('id')->find();
        return $info ? true : false;
    }*/

    /**
     * 是否退款完成
     * @param string $fromId
     * @param string|null $fromTable
     * @return bool
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function checkIsRefund(string $fromId, string $fromTable = null)
    {
        $model = $this->model->where('from_id', $fromId);
        if ($fromTable) {
            $model->where('from_table', $fromTable);
        }
        $record = $model->where('status', PayBusiness::TRADE_REFREDING)->find();
        if (empty($record) || $record->isEmpty()) {
            return false;
        }
        $refundService = new PayRefundService();
        $info = $refundService->getRefundAmountInfoById($record->id);
        return (bool)$info['amount_total'] == $info['amount_refund_total'];
    }

    /**
     * 获取订单支付金额信息
     * @param string $fromId
     * @param string|null $from_table
     * @return array [pay_amount,finish] 订单金额，已支付金额
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getOrderPayFinishInfo(string $fromId, string $from_table = null): array
    {
        $model = $this->model->where('from_id', $fromId);
        if ($from_table) {
            $model->where('from_table', $from_table);
        }
        $model->where('status', PayBusiness::TRADE_SUCCESS);

        // 子查询：从 $this->model 重新构建独立 Query 做 SUM
        $subModel = $this->model->where('from_id', $fromId);
        if ($from_table) {
            $subModel->where('from_table', $from_table);
        }
        $subModel->where('status', PayBusiness::TRADE_SUCCESS);

        $subQuery = $subModel->field('sum(amount) as amount')->buildSql();
        $field = "order_info->'$.pay_amount' as pay_amount,{$subQuery} as finish";
        $info = $model->field($field)->find();
        if (empty($info)) {
            return [];
        }
        $result = [
            'finish' => floatval($info['finish']),
            'pay_amount' => floatval(trim((string)($info['pay_amount'] ?? ''), '"')),
        ];
        return $result;
    }

    /**
     * 获取订单已支付记录
     * @param string $fromId
     * @param string|null $from_table
     * @return PayRecord[]|array|Collection|Query[]|\think\model\Collection
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getOrderPayList(string $fromId, string $from_table = null)
    {
        $model = $this->model->where('from_id', $fromId);
        if ($from_table) {
            $model->where('from_table', $from_table);
        }
        $result = $model->where('status', PayBusiness::TRADE_SUCCESS)
            ->field('id,from_id,from_table,payment,amount,finish,paycode,status,channel')
            ->order('create_time', 'asc')
            ->select();
        return $result;
    }

    /**
     * 获取支付记录信息（根据识别码）
     * @param string $paycode
     * @param string $fromId
     * @param string|null $from_table
     * @return array|mixed|Model
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getInfoByPaycode(string $paycode, string $fromId, string $from_table = null)
    {
        $model = $this->model->where('from_id', $fromId);
        if ($from_table) {
            $model->where('from_table', $from_table);
        }
        return $model->where('paycode', $paycode)->find();
    }

    /**
     * 查询指定订单 + 支付方式下「待支付」的支付记录（线下渠道幂等复用）
     *
     * 线下支付（对公转账 103 / 银行卡汇款 104 / 微信扫码 106 / 支付宝扫码 107）在用户完成付款前
     * 可能被重复发起（用户反复点支付、客户端重试、页面重进），此时应复用同一条待支付记录与同一个识别码，
     * 而不是每次新建记录——否则识别码每次都变（用户已填进转账备注的码失效），订单详情还会出现
     * 多条"未支付"的扫码记录。
     *
     * @param string $fromId 业务单号（商品订单可能是子订单号或合单号）
     * @param int $payment 支付方式（币种 id）
     * @param string $fromTable 业务订单表（mall_order / course_order），不设默认值：
     *                          漏传会静默按 mall_order 查询，导致课程侧复用/清理无声失效
     * @return array 支付记录（无则空数组）
     */
    public function getPendingRecord(string $fromId, int $payment, string $fromTable): array
    {
        $record = $this->model->where('from_table', $fromTable)
            ->where('from_id', $fromId)
            ->where('payment', $payment)
            ->where('status', PayBusiness::TRADE_ING)
            ->where('paycode', '<>', '')
            ->order('id', 'desc')
            ->find();
        return !empty($record) ? $record->toArray() : [];
    }

    /**
     * 作废该订单下「非本次支付方式」的待支付记录（换支付方式后旧识别码失效）
     *
     * 保证任一时刻至多一条有效待支付记录：本次请求涉及的支付方式（$keepPayments）逐腿保留
     * （组合支付/礼包分期的多腿不会互相作废），其余历史待支付记录（用户已放弃的扫码/汇款渠道）
     * 统一置为「取消支付」并留下说明。
     *
     * @param string $fromId 业务单号
     * @param array $keepPayments 本次请求涉及的支付方式（币种 id）
     * @param string $fromTable 业务订单表（mall_order / course_order），不设默认值：
     *                          漏传会静默按 mall_order 查询，导致课程侧复用/清理无声失效
     * @return int 作废条数
     * @throws DbException
     */
    public function cancelStalePendingRecords(string $fromId, array $keepPayments, string $fromTable): int
    {
        $keepPayments = array_values(array_unique(array_map('intval', $keepPayments)));
        $query = $this->model->where('from_table', $fromTable)
            ->where('from_id', $fromId)
            ->where('status', PayBusiness::TRADE_ING);
        if (!empty($keepPayments)) {
            $query->whereNotIn('payment', $keepPayments);
        }
        return $query->update([
            'status'      => PayBusiness::TRADE_CANCEL,
            'about'       => '已切换支付方式，请使用最新识别码',
            'update_time' => msectime(),
        ]);
    }

}