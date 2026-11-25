<?php

namespace app\api\model\mall;

use app\api\model\File;
use app\api\model\Shop;
use support\Log;
use think\model\relation\HasMany;
use think\model\relation\HasOne;

class MallGoods extends \app\common\model\mall\MallGoods
{
    /**
     * Notes:拼接图片路径
     * @param $val
     * @return mixed
     */
    public function getImageAttr($val)
    {
        return getFilesAttr($val);
    }

    /**
     * Notes:分享图片路径
     * @param $val
     * @return array
     */
    public function getShareImageAttr($val)
    {
        return getFilesAttr($val);
    }

    /**
     * Notes:SKU图片路径
     * @param $val
     * @return array
     */
    public function getSkuImageAttr($val)
    {
        return getFilesAttr($val);
    }

    /**
     * Notes:关联商品详情获取副标题和Tag
     * @return HasOne
     */
    public function goodsDesc(): HasOne
    {
        return $this->hasOne(MallGoodsDescription::class, 'goods_id')
            ->whereNull('del_time')
            ->bind(['subtitle', 'tag', 'retitle', 're_subtitle', 'details']);
    }

    /**
     * Notes:关联商品文件
     * @return HasMany
     */
    public function goodsFile(): HasMany
    {
        return $this->HasMany(File::class, 'from_id', 'id')
            ->whereNull('del_time')
            ->where('from_area', '=', 'gds')//关联区域【gds=商品、adv=广告资讯、hd=头像、cts=凭证】【配置：file_area】
            ->field('from_id,url,type,title,sort')
            ->order('type desc,sort asc');
    }

    /**
     * Notes:关联商品所属于店铺
     * @return HasOne
     */
    public function shop(): HasOne
    {
        return $this->hasOne(Shop::class, 'id', 'shop_id')
            ->whereNull('del_time')
            ->field('id,name,logo,image');
    }

    public function mallGoodsDescription()
    {
        return $this->hasOne(MallGoodsDescription::class, 'goods_id');
    }

    public function mallGoodsSku($id)
    {
        return $this->hasOne(MallGoodsSku::class, 'goods_id')->where(['id'=>$id]);
    }

    /**
     * Notes:检查分类下是否有商品
     * @param $category_ids
     * @return int
     */
    public function checkCategoryGoods($category_ids):int
    {
        try {
            $where = [];
            if (!empty($category_ids)) {
                $where[] = ['cg.category_id', 'in', $category_ids];
            }
            $where[] = ['g.status', '=', 1];
            $where[] = ['g.type', '=', 0];
            return $this->alias('g')
                ->join('mall_category_goods cg','cg.goods_id=g.id  ','left')
                ->field('g.id,g.name,g.image')
                ->where($where)
                ->count();
        } catch (\Exception $ex) {
            return 0;
        }
    }

    public function getGoodsInfoBySpec($goods_id, $sku_id)
    {
        try {
            /** @var MallGoods $info */
            $info = $this->alias('g')
                ->field('g.*,gs.store as gs_store,gs.price,gs.image,gs.market_price,gs.cost_price,gs.key,gs.key_name,gs.weight,gs.bulk,
                gs.pv')
                ->join('shop s', 's.id=g.shop_id and s.del_time is null', 'left')
                ->join('mall_goods_sku gs', 'gs.id='.$sku_id.' and gs.del_time is null', 'left')
                ->where(['g.id'=>$goods_id])->find();
            return $info ? $info->toArray() : [];
        } catch (\Exception $ex) {
            Log::error($ex);
            return [];
        }
    }

    /**
     * Notes: 获取商品列表
     * @param $where
     * @param $page
     * @param $limit
     * @param $order
     * @param $orderRaw
     * @param $whereRaw
     * @return array
     */
    public function getGoodsList($where, $page, $limit, $order,$orderRaw,$whereRaw) {
        try {
            $field = 'g.id,g.name,cg.category_id,g.image,g.postage_type,g.vir_sale,g.brand_id,g.type,g.is_gift,min(gs.price) as price,min(gs.market_price) as market_price,gs.image as sku_image,SUM(gs.store) as store,SUM(gs.sale) + g.vir_sale as sale,
			max(gs.pv) as pv,gd.subtitle,gd.tag,gd.retitle,gd.re_subtitle,s.name as shop_name,b.name as brand_name';
            $list  = $this->alias('g')
                ->join('mall_goods_sku gs','gs.goods_id = g.id and gs.del_time is null','left')
                ->join('mall_goods_description gd','gd.goods_id = g.id and gd.del_time is null','left')
                ->join('mall_category_goods cg','cg.goods_id = g.id and cg.del_time is null','left')
                ->join(['shop' => 's'],'g.shop_id = s.id and s.del_time is null','left')
                ->join(['mall_brand' => 'b'],'g.brand_id = b.id and b.del_time is null','left')
                ->where($where)
                ->field($field)
                ->group('g.id');
            if(!empty($whereRaw)){
                $list = $list->whereRaw($whereRaw);
            }
            if($orderRaw){
                $list = $list->orderRaw($orderRaw);
            }else{
                $list = $list->order($order);
            }
            $list = $list->page($page, $limit)
                ->select();
            return $list->toArray();
        }catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
    }

    /**
     * Notes: 获取商品详情
     * @param $id
     * @return array
     */
    public function getGoodsInfo($id): array
    {
        try {
            $where   = [];
            $where[] = ['g.id', '=', $id];
            $field = [];
            $field[] = 'g.id, g.shop_id, g.name, g.type_id, g.postage_type, g.vir_sale, g.status,
			            g.image, g.share_image,g.type,g.is_gift';
            $field[] = 'min(gs.price) as price, min(gs.market_price) as market_price, SUM(gs.sale) as sale, SUM(gs.store) as store, gs.pv,g.id as goods_id';
            $field[] = 'gs.image as sku_image';

            $info = $this->with(['goodsFile','shop','goodsDesc'])
                ->alias('g')
                ->join('mall_goods_sku gs','gs.goods_id = g.id and gs.del_time is null','left')
                ->where($where)
                ->field($field)
                ->find();
            return $info->toArray();
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
    }
}
