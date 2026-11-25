<?php

namespace app\api\service\mall\goods;


use app\api\model\mall\MallGoods;
use app\api\model\mall\MallGoodsComment;
use app\api\model\mall\MallGoodsCommentImage;
use app\api\model\mall\MallOrder;
use app\api\model\mall\MallOrderGoods;
use app\common\exceptions\AppException;
use support\Log;
use think\facade\Db;

class CommentService
{
    /**
     * 商品评价模型
     * 显式声明属性：PHP 8.2+ 对未声明属性赋值会触发 Deprecated，
     * error_reporting=E_ALL 时会被转成 ErrorException 导致接口 500。
     * @var MallGoodsComment
     */
    protected $model;

    public function __construct()
    {
        $this->model = new MallGoodsComment();
    }

    public function list( $get)
    {
        $goods_id = $get['goods_id'];
        $type = $get['type'];
        $page = $get['page'];
        $limit = $get['limit'];
        if(!$goods_id){
            return res()->fail('商品不存在');
        }
        return res()->success($this->model->list($type, $goods_id,$page, $limit));
    }

    public function page($uid, $order_id)
    {
        $MallOrderModel = new MallOrder();
        $info = $MallOrderModel->getOrderInfo($uid, $order_id);
        if (empty($info)) {
            return res()->fail('订单不存在');
        }
        $mallOrderGoods = new MallOrderGoods();
        $list = $mallOrderGoods->getCommentPage($uid,$order_id);
        foreach ($list as $v) {
            if (!empty($v['c_id'])) {
                return res()->fail('订单已评论');
            }
        }
        return res()->success($list);
    }

    public function add($uid, $get)
    {
        $order_id = $get['order_id'];
        $goods_id = $get['goods_id'];
        $score    = $get['score'];
        $comment  = $get['comment'];
        $image    = $get['image'];
        $is_anony = $get['is_anony'];
        $goods_id = json_decode(str_replace("&quot;", '"', $goods_id), true);
        $score    = json_decode(str_replace("&quot;", '"', $score), true);
        $comment  = json_decode(str_replace("&quot;", '"', $comment), true) ?: [];
        $image    = json_decode(str_replace("&quot;", '"', $image), true) ?: [];

        if(empty($uid) || empty($order_id)){
            return res()->fail('参数有误');
        }
        $mallGoods = new MallGoods();
        $MallOrderModel = new MallOrder();
        $info = $MallOrderModel->getOrderInfo($uid, $order_id);
        if (empty($info)) {
            return res()->fail('订单不存在');
        }
        // 自提发货可将订单直接置为已完成（status=5）；未评价时仍应允许评价，
        // 否则自提单会永久无法评价（is_comment 由 getOrderInfo() 左连评论表计算）。
        // 但退款完成（ShopBusiness::refund 同样置 status=5）与已取消订单不得评价，
        // 必须用 status_re / status_cx 兜底，避免把退款单误放开。
        $isClosed = (int)($info['status_re'] ?? 0) > 0 || (int)($info['status_cx'] ?? 0) > 0;
        if ((int)$info['status'] === 5
            && ((int)($info['is_comment'] ?? 0) === 1 || $isClosed)) {
            return res()->fail('订单已完成');
        }
        $mallGoodsCommentImage = new MallGoodsCommentImage();
        $error_msg = '评论异常';
        try {
            // &$error_msg：闭包内按引用写回，保持「异常原因透出到接口」的原行为
            Db::transaction(function () use ($goods_id, $score, $comment, $is_anony, $image, $mallGoods, $mallGoodsCommentImage, $MallOrderModel, $uid, $order_id, &$error_msg) {
                foreach ($goods_id as $key => $val) {
                    if (!isset($score[$key]) && !isset($comment[$key])) {
                        continue;
                    }
                    $good_info = $mallGoods->getGoodsInfo($val);
                    if (empty($good_info) || empty($good_info['id'])) {
                        $error_msg = '商品不存在无法评论';
                        throw new AppException('商品不存在无法评论');
                    }
                    $comment_id =  $this->model->addComment($uid, $order_id, $val, $score[$key], $comment[$key], $is_anony);
                    if ($comment_id == -1 || !$comment_id) {
                        throw new AppException('评论失败');
                    }
                    if (isset($image[$key]) && !empty($image[$key])) {
                        $image_arr = explode(',', $image[$key]);
                        foreach ($image_arr as $v) {
                            $re = $mallGoodsCommentImage->addCommentImage($comment_id, $order_id, $val, $v);
                            if ($re == -1 || !$re) {
                                throw new AppException('评论失败');
                            }
                        }
                    }
                }
                //更新订单状态为已完成
                $MallOrderModel->updateOrderStatus($uid, $order_id, 5);
            });
        } catch (\Throwable $ex) {
            Log::error($ex->getMessage());
            return res()->fail($error_msg);
        }
        return res()->success('评论成功');
    }
}