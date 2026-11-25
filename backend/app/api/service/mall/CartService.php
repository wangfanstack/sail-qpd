<?php

namespace app\api\service\mall;

use app\api\model\mall\MallCart;
use app\api\model\mall\MallGoods;
use app\api\model\Users;
use support\Log;
use think\facade\Db;

class CartService
{
    public function list($uid){
        try {
            $cartModel = new MallCart();
            $list = $cartModel->getShopCartList($uid);
            foreach ($list as $key => $item) {
                $item['image'] = getFilesAttr($item['image']);
                $list[$key] = $item;
            }
            return res()->success($list,'ok');
        } catch (\Exception $ex){
            Log::error($ex);
            return res()->fail('操作异常');
        }
    }

    public function add($uid, $data)
    {
        try {
            $goods_id = $data['goods_id'];
            $sku_id = $data['sku_id'];
            $num = $data['num'];
            $userModel = new Users();
            $cartModel = new MallCart();
            $goodsModel = new MallGoods();
            $u_info = $userModel->where(['id'=>$uid])->find();
            if (empty($u_info)) {
                return res()->fail('用户不存在');
            }
            $goods_info = $goodsModel->getGoodsInfoBySpec($goods_id,$sku_id);
            if (empty($goods_info)) {
                return res()->fail('商品信息不存在');
            }
            if($goods_info['status'] == 0){
                return res()->fail('商品已下架');
            }
            // 礼包不支持加入购物车（决策5）：新标识 is_gift=1 或历史 type∈{2,3}；礼包分期需走立即下单（confirm → add）
            if ((int)($goods_info['is_gift'] ?? 0) === 1
                || in_array((int)($goods_info['type'] ?? 0), [2, 3], true)) {
                return res()->fail('礼包商品暂不支持加入购物车，请单独购买');
            }
            //查询是否存在对应购物车数据
            $cart_id = '';
            $cart_info = $cartModel->where(['uid'=>$uid,'goods_id'=>$goods_id,'sku_id'=>$sku_id])->find();
            if ($cart_info) {
                $cart_id = $cart_info['id'];
                $cart_num = $cart_info['num'];
                if (($cart_num + $num) <= 0) {
                    return res()->fail('操作购物车失败');
                }
                //验证库存
                if($goods_info['gs_store'] != -1 && ($cart_num + $num) > $goods_info['gs_store']){
                    return res()->fail('商品库存不足');
                }
            }else{
                if($num <= 0){
                    return res()->fail('操作购物车失败');
                }
            }
            if (empty($cart_id)) {
                $data = [];
                $data['uid'] = $uid;
                $data['shop_id'] = $goods_info['shop_id'];
                $data['goods_id'] = $goods_id;
                $data['sku_id'] = $sku_id;
                $data['num'] = $num;
                $data['create_time'] = msectime();
                $re = $cartModel->insert($data);
            } else {
                $where = [];
                $where[] = ['id','=',$cart_id];
                $where[] = ['uid','=',$uid];
                $where[] = ['num','>',0];

                $data = [];
                $data['num'] = Db::raw('`num`+'. $num);
                $data['update_time'] = msectime();
                $re = $cartModel::where($where)->save($data);
            }
            if (!$re) {
                return res()->fail('操作购物车失败');
            }
            return res()->success([],'操作成功');
        }catch (\Exception $ex) {
            Log::error($ex);
            return res()->fail('操作异常');
        }
    }

    public function delete($uid, $data)
    {
        try {
            $ids = explode(',', (string)($data['id'] ?? ''));
            if ($ids) {
                $where = [
                    ['id', 'in', $ids],
                    ['uid', '=', $uid]
                ];
                $cartModel = new MallCart();
                $re = $cartModel->where($where)->save(['del_time'=>0]);
                if(!$re){
                    return res()->fail('操作异常');
                }
            }
            return res()->success([],'操作成功');
        }catch (\Exception $ex) {
            return res()->fail('操作异常');
        }
    }
}