<?php

namespace app\api\model\mall;

use support\Log;

class MallGoodsHistory extends \app\common\model\mall\MallGoodsHistory
{
    /**
     * Notes: 获取用户的浏览商品类型
     * @param int $uid 用户ID
     * @param int $limit 限制数量
     * @return array 分类ID数组
     */
    public function getCategoryIdArr(int $uid, int $limit = 10): array
    {
        try {
            // 仅获取当前用户($uid)的浏览历史分类，用于“猜你喜欢”个性化
            $list = $this->alias('h')
                ->join('mall_category_goods cg', 'cg.goods_id = h.goods_id and cg.del_time is null', 'left')
                ->where('h.uid', $uid)
                ->field([
                    'max(h.create_time) as max_create_time',
                    'cg.category_id'
                ])
                ->group('cg.category_id')
                ->order('max_create_time desc')
                ->limit($limit)
                ->select();
            $list = $list->column('category_id');
            Log::info('getCategoryIdArr result: ' . json_encode($list));
            return $list;
        } catch (\Exception $ex) {
            Log::error('getCategoryIdArr error: ' . $ex->getMessage() . ', uid: ' . $uid);
            return [];
        }
    }

    /**
     * 获取用户访问商品记录
     * @param int $uid 用户ID
     * @param int $goods_id 商品ID
     * @return array
     */
    public function getGoodsHistoryByUid(int $uid, int $goods_id): array
    {
        try {
            $where = [
                ['uid', '=', $uid],
                ['goods_id', '=', $goods_id]
            ];
            $info = $this->where($where)->find();
            return $info ? $info->toArray() : [];
        } catch (\Exception $ex) {
            Log::error('getGoodsHistoryByUid error: ' . $ex->getMessage() . ', uid: ' . $uid . ', goods_id: ' . $goods_id);
            return [];
        }
    }

    /**
     * 新增用户访问商品记录
     * @param int $uid 用户ID
     * @param int $goods_id 商品ID
     * @return bool
     */
    public function addHistoryRecord(int $uid, int $goods_id): bool
    {
        try {
            $data = [
                'uid' => $uid,
                'goods_id' => $goods_id,
                'times' => 1,
                'create_time' => msectime(),
            ];
            $re = $this->insertGetId($data);
            return $re > 0;
        } catch (\Exception $ex) {
            Log::error('addHistoryRecord error: ' . $ex->getMessage() . ', uid: ' . $uid . ', goods_id: ' . $goods_id);
            return false;
        }
    }

    /**
     * 获取我的足迹列表
     * @param int $uid 用户ID
     * @param int $page 页码
     * @param int $limit 每页数量
     * @param string $order 排序规则（默认：先按访问次数倒序，再按添加记录时间倒序）
     * @return array
     */
    public static function getGoodsHistoryList(int $uid, int $page, int $limit, string $order = 'h.times desc, h.create_time desc'): array
    {
        try {
            $where = [
                ['h.uid', '=', $uid],
                ['g.status', '=', 1],
                ['g.del_time', '=', null]
            ];
            $field = 'h.id, h.uid, h.goods_id,  h.times, h.create_time';
            $field .= ',g.name, g.image, g.vir_sale, g.postage_type, g.type';
            $field .= ',min(s.price) as price, min(s.cost_price) as cost_price, min(s.market_price) as market_price, min(s.pv) as pv, sum(s.sale) as sale,CASE WHEN sum(s.store) < -1 THEN -1 ELSE sum(s.store) END as store';
            $offset = ($page - 1) * $limit;

            $list = self::alias('h')
                ->join(['mall_goods' => 'g'], 'g.id = h.goods_id ','left')
                ->join(['mall_goods_sku' => 's'], 's.goods_id = g.id ','left')
                ->where($where)
                ->field($field)
                ->order($order)
                ->limit($offset, $limit)
                ->group('h.goods_id')
                ->select();
            return $list->toArray();
        } catch (\Exception $ex) {
            Log::error('getGoodsHistoryList error: ' . $ex->getMessage() . ', uid: ' . $uid . ', page: ' . $page . ', limit: ' . $limit);
            return [];
        }
    }

}
