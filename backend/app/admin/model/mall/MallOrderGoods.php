<?php

namespace app\admin\model\mall;

class MallOrderGoods extends \app\common\model\mall\MallOrderGoods
{
    public function orderInfo()
    {
        return $this->hasOne(MallOrder::class, 'id', 'order_id')
            ->field('id,uid,username,order_sn,status,status_cx,status_re')
            ->bind(['uid', 'username','order_sn','status','status_cx','status_re']);
    }

    /**
     * 待发货明细（供「导出发货明细」使用）
     *
     * 可发货行口径必须与 getGoodsList() / shipGoods() / BatchShipPost 完全一致：
     *   礼包订单(is_gift=1) → 仅「非虚拟子项」(combo_id>0 && is_virtual=0)
     *   普通订单           → 仅「非虚拟主商品」(combo_id=0 && is_virtual=0)
     * 旧实现固定 combo_id=0，会把礼包「壳行」导出、却漏掉真正要发的礼包子项，
     * 导致导出明细与上传后可发货的行对不上（礼包订单必然发货失败）。
     *
     * 剩余可发数量 = quantity - ship_quantity - refund_quantity（旧实现漏减 refund_quantity）。
     *
     * @param array $orderIds 订单ID范围（空=全部待发货订单）
     * @return array
     */
    public function selectOrderExcelList(array $orderIds = []): array
    {
        $where = [];
        $where[] = ['o.status', 'in', [2,3]];
        $where[] = ['o.status_cx', '=', 0];
        $where[] = ['o.status_re', '=', 0];
        $where[] = ['og.is_virtual', '=', 0];
        if (!empty($orderIds)) {
            $where[] = ['o.id', 'in', array_map('intval', $orderIds)];
        }
        $order = ['o.create_time' => 'desc','o.order_sn' => 'DESC'];
        $field = 'og.id as og_id,og.goods_name,og.quantity as og_quantity, og.ship_quantity as og_ship_quantity, '
            . '(og.quantity-og.ship_quantity-og.refund_quantity) as og_wait_quantity, '
            . 'og.key, og.key_name, og.price';
        $field .= ',o.*,u.username,u.mobile,u.email,ss.express_name,ss.express_number, s.name as shop_name';
        $list  = $this->alias('og')
            ->where($where)
            ->whereRaw('o.del_time is null')
            // 行级剩余 > 0（扣除已退款数量）
            ->whereRaw('(og.quantity - og.ship_quantity - og.refund_quantity) > 0')
            // 礼包取子项、普通取主商品（与发货校验同口径）
            ->whereRaw('((IFNULL(o.is_gift,0) = 1 AND og.combo_id > 0) OR (IFNULL(o.is_gift,0) <> 1 AND og.combo_id = 0))')
            // 虚拟商品二次排除（历史行 is_virtual 可能未回填）：与上传校验的双来源判定保持一致，
            // 保证「导出即上传范围内可发的行」，导出明细不会出现上传必被拒的虚拟行
            ->whereRaw('IFNULL(g.type, 0) <> 1')
            ->join(['mall_order' => 'o'], 'o.id = og.order_id')
            ->join(['mall_goods' => 'g'], 'g.id = og.goods_id', 'left')
            ->join(['users' => 'u'], 'o.uid=u.id')
            ->join(['shop'=>'s'],'o.shop_id=s.id and s.del_time is null','left')
            ->join(['mall_ship_order' => 'so'], 'so.order_id = og.id','left')
            ->join(['mall_ship' => 'ss'],'ss.id = so.ship_id','left');
        $list = $list->order($order)
            ->group('og.id')
            ->field($field)
            ->select();
        return empty($list) ? [] : $list->toArray();
    }

}