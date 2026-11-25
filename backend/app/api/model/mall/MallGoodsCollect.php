<?php


namespace app\api\model\mall;

class MallGoodsCollect extends \app\common\model\mall\MallGoodsCollect
{
    public function getGoodsCollect($uid, $goods_id)
    {
        return $this->where('uid', $uid)->where('goods_id', $goods_id)->find();
    }

    /**
     * 商品是否被收藏
     * @param $uid
     * @param $goods_id
     * @return bool
     */
    public function checkGoodsCollect($uid, $goods_id)
    {
        return $this->where('uid', $uid)->where('goods_id', $goods_id)->count() > 0;
    }

    /**
     * 获取我的足迹列表
     * @param $uid
     * @param $page
     * @param $limit
     * @param string $order //先按访问次数倒序排序,再按添加记录时间倒序排序
     * @return array
     */
    public function getGoodsCollectList($uid, $page, $limit, string $order = 'c.create_time desc'):array
    {
        $error = '函数 GoodsCollect > getGoodsCollectList > ';
        try {
            $where = [];
            $where[] = ['c.uid', '=', $uid];
            $where[] = ['g.status', '=', 1];
            $field = 'c.uid, c.goods_id,  c.create_time';
            $field .= ',g.name, g.image, g.vir_sale, g.postage_type, g.type';
            $field .= ',min(s.price) as price, min(s.market_price) as market_price, min(s.pv) as pv, sum(s.sale) as sale,CASE WHEN sum(s.store) < -1 THEN -1 ELSE sum(s.store) END as store';
            $off = ($page - 1) * $limit;

            $list = self::alias('c')
                ->join(['mall_goods' => 'g'], 'g.id = c.goods_id ','left')
                ->join(['mall_goods_sku' => 's'], 's.goods_id = g.id ','left')
                ->where($where)
                ->field($field)
                ->order($order)
                ->limit($off, $limit)
                ->group('c.goods_id')
                ->select();
            return $list->toArray();
        } catch (\Exception $ex) {
            setErrLog($error, $ex);
            return [];
        }
    }
}