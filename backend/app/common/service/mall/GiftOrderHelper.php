<?php

namespace app\common\service\mall;

use app\common\model\mall\MallOrder;

/**
 * 礼包订单判定集中工具（改造计划 §5.5）
 * 收敛历史上散落的 goods_type∈{2,3} 判断：优先读订单独立标识 is_gift / need_shipping，
 * 历史订单（字段为默认值/不存在）回退按旧 goods_type 规则推断，杜绝漏判。
 */
class GiftOrderHelper
{
    /**
     * 是否礼包订单
     * 优先 order.is_gift；历史订单回退 goods_type∈{2,3}
     * @param array| MallOrder $order 订单数组或模型
     * @return bool
     */
    public static function isGiftOrder($order): bool
    {
        if (empty($order)) {
            return false;
        }
        if (is_object($order)) {
            $order = $order->toArray();
        }
        // 新字段优先
        if (array_key_exists('is_gift', $order) && (int)$order['is_gift'] === 1) {
            return true;
        }
        // 新字段明确为 0 且订单为新语义订单（goods_type 已收敛 0/1），直接非礼包
        if (array_key_exists('is_gift', $order)
            && (int)$order['is_gift'] === 0
            && isset($order['goods_type'])
            && in_array((int)$order['goods_type'], [0, 1], true)) {
            return false;
        }
        // 历史订单垫片：goods_type∈{2,3}
        return in_array((int)($order['goods_type'] ?? 0), [2, 3], true);
    }

    /**
     * 该订单是否需要物流/收货地址
     * 优先 order.need_shipping；历史订单按旧规则推断：
     * 商品礼包(2)含实物需物流；算力礼包(3)纯虚拟免物流；普通订单需物流
     * @param array| MallOrder $order
     * @return bool
     */
    public static function needShipping($order): bool
    {
        if (empty($order)) {
            return false;
        }
        if (is_object($order)) {
            $order = $order->toArray();
        }
        if (isset($order['need_shipping'])) {
            return (int)$order['need_shipping'] === 1;
        }
        // 历史订单推断
        $goodsType = (int)($order['goods_type'] ?? 0);
        return $goodsType !== 3;
    }

    /**
     * 是否虚拟商品（type=1 新语义；历史 2/3 礼包不算虚拟）
     * @param array $goods 商品数组
     * @return bool
     */
    public static function isVirtualGoods(array $goods): bool
    {
        return (int)($goods['type'] ?? 0) === 1;
    }

    /**
     * 是否需要立即生成兑换码的订单商品行
     * @param array $orderGoodsRow mall_order_goods 行
     * @return bool
     */
    public static function isVirtualOrderGoodsRow(array $orderGoodsRow): bool
    {
        // 新订单行有 is_virtual 快照
        if (array_key_exists('is_virtual', $orderGoodsRow)) {
            return (int)$orderGoodsRow['is_virtual'] === 1;
        }
        // 历史行回退：算力礼包订单整体按虚拟处理
        return (int)($orderGoodsRow['goods_type'] ?? 0) === 3;
    }
}
