<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/8/12
 * Time: 16:08
 */

namespace app\common\service\mall;

use app\common\model\mall\MallOrder;

class MallOrderService
{
    protected $model;

    public function __construct()
    {
        $this->model = new MallOrder();
    }

    /**
     * 订单号可能是「子订单号 order_sn」或「合单号 merge_order_no」，二者需 OR 匹配。
     *
     * 必须用闭包把 OR 包起来：裸链式写法
     *   ->where('order_sn', $sn)->whereOr('merge_order_no', $sn)->where('uid', $uid)
     * 生成的 SQL 为 `order_sn=? OR merge_order_no=? AND uid=? AND del_time IS NULL`，
     * 因 AND 优先级高于 OR，uid 与软删除条件只会作用于 merge_order_no 分支，导致：
     *   1) 越权——他人 order_sn 可被任意 uid 查到（且不受 del_time 软删除约束）；
     *   2) 传合单号时若 uid 与订单归属不一致，直接返回空集 → 前端误报「订单不存在」。
     * 闭包分组后为 `(order_sn=? OR merge_order_no=?) AND uid=? AND del_time IS NULL`。
     *
     * @param \think\db\BaseQuery|\think\Model $model
     * @param string $orderSn
     * @return mixed 查询对象（保持链式调用，不声明具体类型以免静态分析误判 select() 返回类型）
     */
    private function scopeOrderSn($model, string $orderSn)
    {
        return $model->where(function ($query) use ($orderSn) {
            $query->where('order_sn', $orderSn)->whereOr('merge_order_no', $orderSn);
        });
    }

    public function getOrderAmount(string $orderSn, int $uid = null)
    {
        $model = $this->scopeOrderSn($this->model, $orderSn);
        if ($uid) {
            $model = $model->where('uid', $uid);
        }
        return $model->sum('finish');
    }

    public function getOrderList(string $orderSn, int $uid = null)
    {
        $model = $this->scopeOrderSn($this->model, $orderSn);
        if ($uid) {
            $model = $model->where('uid', $uid);
        }
        return $model->select();
    }

    public function getOrderInfo(string $orderSn, int $uid = null)
    {
        $model = $this->scopeOrderSn($this->model, $orderSn);
        if ($uid) {
            $model = $model->where('uid', $uid);
        }
        return $model->find();
    }
}