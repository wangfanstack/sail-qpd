<?php


namespace app\api\service\mall\goods;

use app\api\model\mall\MallGoodsCollect;

class GoodsCollectService
{
    protected $model;
    public function __construct()
    {
        $this->model = new MallGoodsCollect();
    }

    //收藏/取消收藏
    public function goodsCollect($uid, $goods_id)
    {
        //判断是否有
        $has = $this->model->getGoodsCollect($uid, $goods_id);
        $data['uid'] = $uid;
        $data['goods_id'] = $goods_id;
        if($has){ //取消
            $has->delete(true);
            return res()->success($data, '取消收藏成功');
        }else{
            $data['create_time'] = msectime();
            $this->model->insert($data);
            return res()->success($data, '收藏成功');
        }
    }

    public function getGoodsCollectList($uid, $page, $limit)
    {
        try {
            $gcModel = new MallGoodsCollect();
            $list = $gcModel->getGoodsCollectList($uid, $page, $limit);
            if (!empty($list)) {
                foreach ($list as $key => &$item) {
                    $item['sale'] = $item['vir_sale'] + $item['sale'];
                    unset($item['vir_sale']);
                    $item['price'] = formatMoney($item['price']);
                    $item['market_price'] = formatMoney($item['market_price']);
                    $item['pv'] = formatMoney($item['pv'] ?? 0);
                    $item['store'] = floatval($item['store']);
                    $item['image'] = getFilesAttr($item['image']);
                    // 是否允许加入购物车：仅普通商品(type=0)允许，其他类型返回 false
                    $item['add_cart'] = ((int)($item['type'] ?? 0) === 0);
                }
            }
            return res()->success($list);
        } catch (\Exception $ex) {
            setErrLog('查询收藏列表', $ex);
            return res()->fail('查询异常');
        }
    }
}