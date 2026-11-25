<?php

namespace app\api\model\pay;


class PayRecord extends \app\common\model\pay\PayRecord
{
    /**
     * 获取订单支付记录
     * @param $order_id
     * @param $merge_order_sn
     * @param $order_sn
     * @param $from_table
     * @param bool $onlyPaid true 仅已支付(status in [1,2])；false 返回全部状态记录（按 create_time 倒序）
     * @return array
     */
    public function getOrderPayment($order_id,$merge_order_sn, $order_sn, $from_table='mall_order', bool $onlyPaid = true): array
    {
        try {
            $where = [];
            $where[] = ['from_table', '=', $from_table];
            if ($onlyPaid) {
                $where[] = ['status', 'in', [1, 2, 3, 4, 5]];
            }
            $list = $this->where(function ($query) use ($order_id,$merge_order_sn, $order_sn) {
                $query->where('from_id',$order_id)->whereOr('from_id',$order_sn)->whereOr('from_id',$merge_order_sn);
            })->where($where)
                ->order('create_time desc')
                ->select();
            return $list ? $list->toArray() : [];
        } catch (\Exception $ex) {
            setErrLog('订单支付方式', $ex);
            return [];
        }
    }

    /**
     * 获取订单已支付记录
     * @param $fromId
     * @param $from_table
     * @return array
     */
    public function getOrderPayList($fromId, $from_table = null): array
    {
        try {
            $model = $this->where('from_id', $fromId)->where('status', 1);
            if ($from_table) {
                $model->where('from_table', $from_table);
            }
            $result = $model->field('payment,amount,finish,status')->select();
            return $result ? $result->toArray() : [];
        } catch (\Exception $ex) {
            setErrLog('获取订单已支付记录', $ex);
            return [];
        }
    }

    /**
     * 获取订单最新支付记录
     * @param $order_id
     * @param $merge_order_sn
     * @param $order_sn
     * @param $from_table
     * @return array
     */
    public function orderNewPayRecord($order_id,$merge_order_sn, $order_sn, $from_table='mall_order'): array
    {
        try {
            $where = [];
            $where[] = ['from_table', '=', $from_table];
            $where[] = ['status', 'in', [1,2,3,4,5]];//支付状态【0待支付、1待审核、2已支付、3取消支付、4已退款、5审核失败】
            $info = $this->where(function ($query) use ($order_id,$merge_order_sn, $order_sn) {
                $query->where('from_id',$order_id)->whereOr('from_id',$order_sn)->whereOr('from_id',$merge_order_sn);
            })->where($where)
                ->order('create_time desc')
                ->find();
            return $info ? $info->toArray() : [];
        } catch (\Exception $ex) {
            setErrLog('获取订单最新支付记录', $ex);
            return [];
        }
    }

    /**
     * 获取支付记录状态
     * @param $uid 用户id
     * @param $paycode 支付单号
     */
    public function getPayRecordStatus($uid, $paycode) {
        try {
            $status = $this->where('paycode', $paycode)->value('status');
            $overallStatus = 'unpaid'; // 默认未支付
            $isPay = !empty($status) ? intval($status) === 2 : false;
            if ($isPay) {
                $overallStatus = 'paid'; // 已支付
            }
            return $overallStatus;
        } catch (\Exception $ex) {
            setErrLog('获取支付记录状态', $ex);
            return '';
        }
    }
}