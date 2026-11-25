<?php

namespace app\api\controller\mall;

use app\api\controller\BaseController;
use app\api\service\mall\GoodsService;
use app\common\service\ApiTokenService;
use DI\Attribute\Inject;

class GoodsController extends BaseController
{
    #[Inject]
    protected GoodsService $service;

    /**
     * Notes:商品列表
     */
    public function goodsList()
    {
        list($keywords,$category_id,$category_type,$sort_type,$sort,$brand_id,$gift,$type,$shop_id,$dis_site,$is_like,$page, $limit) = $this->request->getMore([
            ['keywords', ''],//搜索名称
            ['category_id', 0],//分类
            ['category_type', 0],//分类类型(1首页分类）
            ['sort_type', 0],// 排序 0综合排序 1销量 2价格 3最新 4pv
            ['sort', 'asc'],// asc升序 desc降序
            ['brand_id', 0],// 品牌ID
            ['gift', 0],// 礼包过滤【1=仅查礼包(is_gift=1)，替代旧 type=2；决策8】
            ['type', ''],// 商品类型(0普通商品，1虚拟商品)，空值表示不过滤；旧值2兼容映射为 gift=1
            ['shop_id', 0],//
            ['dis_site', ''],//展示位置，多个用英文逗号隔开,展示位置【精品、热销等，多位置json保存，配置值dis_site_type】
            ['is_like', 0],//猜你喜欢
            ['page', 1],
            ['limit', 10]
        ], true);
        $uid = $this->userId ?? 0;
        $result = $this->service->goodsList($uid,$keywords,$category_id,$category_type,$sort_type,$sort,$brand_id, $gift, $type,$shop_id,$dis_site,$is_like,$page, $limit);
        $this->result($result);
    }

    /**
     * Notes: 商品详情
     */
    public function goodsInfo()
    {
        list($id) = $this->request->getMore([
            ['id', 0]
        ], true);
        $uid = 0;
        $service = new ApiTokenService();
        $token = $service->getRequestToken($this->request);
        if ($token) {
            $user = $service->parseToken($token);
            if ($user) {
                $uid = $user['id'];
                // token续期
                $service->renewalToken($token);
            }
        }
        $result = $this->service->goodsInfo($uid,$id);
        $this->result($result);
    }

}
