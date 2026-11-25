<?php

namespace app\api\service\mall;

use app\api\model\mall\MallCategory;
use app\api\model\mall\MallCategoryHome;
use app\api\model\mall\MallGoods;
use app\api\model\mall\MallGoodsCombo;
use app\api\model\mall\MallGoodsCollect;
use app\api\model\mall\MallGoodsComment;
use app\api\model\mall\MallGoodsHistory;
use app\api\model\mall\MallGoodsSku;
use app\api\model\mall\MallGoodsSpecValue;
use app\api\model\mall\MallOrder;
use app\common\service\CHttpResponse;
use support\Log;
use think\facade\Db;


class GoodsService
{
    /**
     * Notes: 商品列表
     * @param $uid
     * @param $keywords
     * @param $category_id
     * @param $category_type
     * @param $sort_type
     * @param $sort
     * @param $brand_id
     * @param $shop_id
     * @param $dis_site
     * @param $is_like
     * @param $page
     * @param $limit
     * @return CHttpResponse
     */
    public function goodsList($uid,$keywords,$category_id,$category_type,$sort_type,$sort,$brand_id,$gift,$type,$shop_id,$dis_site,$is_like,$page, $limit){
        try {
            $where = [];
            $where[] = ['g.status', '=', 1];//上架状态【0=下架、1=上架】
            if(!empty($shop_id)){
                $where[] = ['g.shop_id', '=', $shop_id];
            }
            if(!empty($brand_id)){
                $where[] = ['g.brand_id', '=', $brand_id];
            }
            // 礼包过滤（决策8）：gift=1 查询礼包（is_gift=1），替代旧 type=2
            if ((int)$gift === 1) {
                $where[] = ['g.is_gift', '=', 1];
            } else {
                // 商品类型：仅当显式传入时才作为过滤条件（空值表示不过滤）
                if ($type !== '' && $type !== null) {
                    if ((string)$type === '2') {
                        // 旧入参兼容映射：type=2（礼包合集）→ gift=1（决策8）
                        $where[] = ['g.is_gift', '=', 1];
                    } else {
                        $where[] = ['g.type', '=', (int)$type];
                        // 普通类型查询排除礼包，礼包与普通商品分开展示（决策3）
                        $where[] = ['g.is_gift', '=', 0];
                    }
                } else {
                    // 普通列表默认排除礼包（is_gift=1），保证礼包与普通商品分开展示（决策3）
                    $where[] = ['g.is_gift', '=', 0];
                }
            }
            // 确保keywords参数被正确处理，使用trim防止空格问题
            $trimmedKeywords = trim($keywords ?? '');
            if (!empty($trimmedKeywords)) {
                // 记录keywords条件已添加
                // 使用数组形式的条件，这样在模型中更容易处理
                $where[] = ['g.name', 'like', '%' . $trimmedKeywords . '%'];
            }
            //分类类型，//0分类、1首页分类
            if ($category_id) {
                $MallCategoryModel = new MallCategory();
                if ($category_type == 0){
                    $categoryArr = $MallCategoryModel->getAllCategoryById($category_id);
                    if (!empty($categoryArr)) {
                        $where[] = ['cg.category_id', 'in', $categoryArr];
                    } else {
                        $where[] = ['cg.category_id', '=', $category_id];
                    }
                }else{
                    $MallCategoryHomeModel = new MallCategoryHome();
                    $res = $MallCategoryHomeModel->getCategoryInfo($category_id);
                    if($res){
                        //0分类、1商品
                        if ($res['b_type']){
                            $where[] = ['g.id', '=', $res['bind_id']];
                        }else{
                            $category_id = $res['bind_id'];
                            $categoryArr = $MallCategoryModel->getAllCategoryById($category_id);
                            if (!empty($categoryArr)) {
                                $where[] = ['cg.category_id', 'in', $categoryArr];
                            } else {
                                $where[] = ['cg.category_id', '=', $category_id];
                            }
                        }
                    }
                }
            }
            //0综合排序 1销量 2价格 3最新 4pv
            switch ($sort_type) {
                case 1 :
                    $order = ['sale' => $sort, 'g.create_time' => $sort];
                    break;
                case 2:
                    $order = ['price' => $sort, 'g.create_time' => $sort];
                    break;
                case 3:
                    $order = ['g.create_time' => $sort];
                    break;
                case 4:
                    $order = ['pv' => $sort, 'g.create_time' => $sort];
                    break;
                default:
                    $order = ['g.sort' => $sort, 'g.create_time' => $sort];
            }
            $orderRaw = '';
            if ($is_like == 1 && !empty($uid)) {
                $MallGoodsHistoryModel = new MallGoodsHistory();
                $categoryArr = $MallGoodsHistoryModel->getCategoryIdArr($uid);
                // 过滤掉空值并重置索引，避免 IN (null) / FIELD(...,null) 拼接异常
                $categoryArr = array_values(array_filter($categoryArr, function ($v) {
                    return $v !== null && $v !== '';
                }));
                if ($categoryArr) {
                    $where[] = ['cg.category_id', 'in', $categoryArr];
                    $arrString = implode(',', $categoryArr);
                    $orderRaw = 'FIELD(cg.category_id,' . $arrString . ')';
                }
            }
            //{"1": "首页", "2": "新品区", "3": "精选区", "4": "热销区", "5": "福利区", "6": "积分区"}
            $whereRaw = '';
            if (!empty($dis_site)) {
                $dis_site_arr = explode(',', $dis_site);
                // 过滤空值并确保值为整数
                $dis_site_arr = array_filter(array_map('intval', $dis_site_arr));
                if (!empty($dis_site_arr)) {
                    $dis_site_str = implode(',', $dis_site_arr);
                    $whereRaw = 'JSON_CONTAINS(g.dis_site,JSON_ARRAY('.$dis_site_str.'))';
                }
            }
            $goodsModel = new MallGoods();
            $list = $goodsModel->getGoodsList($where, $page, $limit, $order,$orderRaw,$whereRaw);
            if (!empty($list)) {
                foreach ($list as $key => $item) {
                    $list[$key]['price'] = formatMoney($item['price']);
                    $list[$key]['market_price'] = formatMoney($item['market_price'] ?? 0);
                    $list[$key]['pv'] = formatMoney($item['pv'] ?? 0);
                    $isGift = (int)($item['is_gift'] ?? 0) === 1;
                    $isVirtual = (int)($item['type'] ?? 0) === 1;
                    $list[$key]['is_gift'] = $isGift ? 1 : 0;      // 礼包标识
                    $list[$key]['is_virtual'] = $isVirtual ? 1 : 0; // 虚拟商品标识(type=1)
                    // 是否允许加入购物车：仅普通且非礼包(type=0 && is_gift=0)允许
                    $list[$key]['add_cart'] = ((int)($item['type'] ?? 0) === 0 && !$isGift);
                }
            }
            return res()->success($list,'获取成功');
        } catch (\Exception $ex){
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * Notes: 商品详情
     * @param $uid
     * @param $goods_id
     * @return CHttpResponse
     */
    public function goodsInfo($uid,$goods_id){
        try {
            $goodsModel = new MallGoods();
            $data = $goodsModel->getGoodsInfo($goods_id);
            if(empty($data)){
                return res()->fail('商品不存在或已下架');
            }
            $data['sale'] = ($data['vir_sale'] ?? 0) + ($data['sale'] ?? 0);
            $data['price'] = formatMoney($data['price']);
            $data['market_price'] = formatMoney($data['market_price'] ?? 0);
            $data['pv'] = formatMoney($data['pv'] ?? 0);
            // 礼包/虚拟独立标识（礼包独立化：is_gift 取代历史 type∈{2,3}）
            $isGift = (int)($data['is_gift'] ?? 0) === 1;
            $isVirtual = (int)($data['type'] ?? 0) === 1;
            $data['is_gift'] = $isGift ? 1 : 0;
            $data['is_virtual'] = $isVirtual ? 1 : 0;
            // 是否允许加入购物车：仅普通且非礼包(type=0 && is_gift=0)允许（决策5：礼包不可加车）
            $data['add_cart'] = ((int)($data['type'] ?? 0) === 0 && !$isGift);
            // 下单是否需要收货地址：普通商品=1；虚拟商品=0；礼包按子项构成（含普通子项=1）
            if ($isGift) {
                $comboList = (new MallGoodsCombo())->getComboDetailList((int)$goods_id);
                $data['combo_list'] = $comboList;
                $hasNormal = false;
                foreach ($comboList as $combo) {
                    if ((int)($combo['goods_type'] ?? 0) === 0) {
                        $hasNormal = true;
                        break;
                    }
                }
                $data['need_shipping'] = $hasNormal ? 1 : (empty($comboList) ? 1 : 0);
            } else {
                $data['combo_list'] = [];
                $data['need_shipping'] = $isVirtual ? 0 : 1;
            }
            //查询商品评论数据
            $MallGoodsCommentModel = new MallGoodsComment();
            $goods_comment = $MallGoodsCommentModel->getGoodsCommentOne($goods_id);  //获取商品单条评论信息
            $data['goods_comment'] = $goods_comment;
            $comment_total = $MallGoodsCommentModel->getGoodsCommentTotal($goods_id);   //获取商品评价总数
            $data['comment_count'] = $comment_total['count'] ?? 0; //获取商品评价总数量
            $data['comment_score'] = floatval(number_format($comment_total['avg_score'] ?? 0, 2)); //获取商品评分
            //查询商品是否被收藏
            $data['is_collect'] = (new MallGoodsCollect())->checkGoodsCollect($uid, $goods_id);
            //规格数据处理
            $MallGoodsSkuModel = new MallGoodsSku();
            $MallGoodsSpecValueModel = new MallGoodsSpecValue();
            $items_id = $MallGoodsSkuModel->getSpecValueIdArr($goods_id);
            $items_ids = explode('_', $items_id);
            if($items_ids){
                $items_ids = array_unique($items_ids);//去重
            }
            $specItemArr = $MallGoodsSpecValueModel->getSpecifications($items_ids);   //获取商品模型规格选项
            $difference = $MallGoodsSkuModel->getDifference($goods_id);//所有的规格可能情况都在这个数组里
            $specifications = [];//这里是要被渲染字段
            foreach ($specItemArr as $val) {
                $specifications[$val['spec_id']]['name'] = $val['name'];
                $specifications[$val['spec_id']]['item'][]['name'] = $val['item'];
                $specifications[$val['spec_id']]['item_id'][] = $val['id'];
            }
            if($difference){
                foreach ($difference as $key => $item) {
                    $difference[$key]['price'] = formatMoney($item['price']);
                    $difference[$key]['market_price'] = formatMoney($item['market_price']);
                    $difference[$key]['pv'] = formatMoney($item['pv']);
                }
            }
            $suk_list = [
                'difference' => $difference,
                'specifications' => array_values($specifications),
            ];
            $data['suk_list'] = $suk_list;
            //添加用户访问商品次数
            if ($uid > 0) {
                $MallGoodsHistoryModel = new MallGoodsHistory();
                $record = $MallGoodsHistoryModel->getGoodsHistoryByUid($uid, $goods_id);   //查询用户是否存在访问记录
                //否则新增一条记录
                if (empty($record)) {
                    $result = $MallGoodsHistoryModel->addHistoryRecord($uid, $goods_id);
                }else {
                    $history = [];
                    $history['times'] = Db::raw('times+1');
                    $history['update_time'] = msectime();
                    $history_where = ['uid' => $uid, 'goods_id' => $goods_id];
                    $result = $MallGoodsHistoryModel->where($history_where)->whereNull('del_time')->save($history);
                }
                if (!$result) {
                    Log::error('GoodsService->goodsInfo：添加用户访问商品历史记录失败');
                }
                // 礼包商品需要判断是否能购买（判定改读 is_gift）
                if($isGift){
                    // 查询用户是否有待支付的礼包订单（独立标识 + 历史垫片）
                    $orderModel = new MallOrder();
                    $giftCount = $orderModel
                        ->where('uid', $uid)
                        ->where(function ($query) {
                            $query->where('is_gift', 1)->whereOr('goods_type', 'in', [2, 3]);
                        })
                        ->whereIn('status', [0, 1])
                        ->where('status_cx', 0)
                        ->where('status_re', 0)
                        ->whereNull('del_time')
                        ->count();
                    $data['canbuy'] = $giftCount > 0 ? false : true;
                }
            }
            return res()->success($data,'获取成功');
        } catch (\Exception $ex){
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }
}