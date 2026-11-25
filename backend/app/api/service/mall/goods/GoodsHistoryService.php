<?php

namespace app\api\service\mall\goods;


use app\api\model\mall\MallGoodsHistory;
use app\api\model\Users;
use support\Log;

class GoodsHistoryService
{
    public function getGoodsHistoryList($uid, $page, $limit)
    {
        try {
            $userModel = new Users();
            $users = $userModel->find($uid);
            if (empty($users)) {
                return res()->fail('用户不存在');
            }
            $goodsHistory = new MallGoodsHistory();
            $list = $goodsHistory->getGoodsHistoryList($uid, $page, $limit);
            if (!empty($list)) {
                foreach ($list as $key => $item) {
                    $item['sale'] = $item['vir_sale'] + $item['sale'];
                    $item['price'] = formatMoney($item['price']);
                    $item['cost_price'] = formatMoney($item['cost_price']);
                    $item['market_price'] = formatMoney($item['market_price'] ?? 0);
                    $item['pv'] = formatMoney($item['pv'] ?? 0);
                    $item['store'] = floatval($item['store']);
                    $list[$key]['image'] = getFilesAttr($item['image']);
                    // 是否允许加入购物车：仅普通商品(type=0)允许，其他类型返回 false
                    $list[$key]['add_cart'] = ((int)($item['type'] ?? 0) === 0);
                }
            }
            return res()->success($list);
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }
}