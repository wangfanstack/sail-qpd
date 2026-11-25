<?php

namespace app\api\model\mall;

use app\api\model\Shop;
use support\Log;
use think\model\relation\HasOne;

class MallOrder extends \app\common\model\mall\MallOrder
{
    /**
     * Notes:关联商品详情获取副标题和Tag
     * @return HasOne
     */
    public function shop(): HasOne
    {
        return $this->hasOne(Shop::class, 'id', 'shop_id')
            ->field('id,name,logo,image');
    }
    /**
     * 订单列表
     * @param $shop_id
     * @param $uid [用户ID]
     * @param $status [订单状态（-1全部，0未付款 1已付款待审核 2已付款待发货 3已发货 4已收货）]
     * @param $page [页码]
     * @param $limit [分页大小]
     * @param string $order
     * @return array
     */
    public function getOrderList($shop_id, $uid, $status, $page, $limit, string $order = 'o.create_time desc'): array
    {
        try {
            $where = [];
            $where[] = ['o.uid','=',$uid];
            /*if($shop_id){
                $where[] = ['o.shop_id','=',$shop_id];
            }*/
            if ($status != -1) {
                if($status == 0){
                    $where[] = ['o.status', 'in', [0,1]];
                }else{
                    $where[] = ['o.status', '=', $status];
                }
                $where[] = ['o.status_cx', '=', 0];
                $where[] = ['o.status_re', '=', 0];
            }
            $rawWhere = '';
            if ($status == 3) {
                $rawWhere .= ' gc.order_id is NULL';
            }
            $field = 'o.id,o.username,o.uid,o.order_sn,o.identifier,o.merge_order_no,o.area_code,o.goods_type,o.is_gift,o.gift_id,o.need_shipping,o.shipping_name,o.shipping_address,o.shipping_house,o.shipping_tel,o.shipping_area,o.shop_id,o.quantity,o.ship_quantity,
                        o.total,o.refund_quantity,o.postage_type,o.postage,o.status,o.status_re,o.status_cx,o.create_time,o.finish,o.remarks,o.pay_time,o.ship_time,o.rec_time,o.used,o.used_time,
                        o.deposit_amount,o.balance_amount,o.paid_stage';
            $field .= ',CASE WHEN ISNULL(gc.id) THEN 0 ELSE 1 END as is_comment,p.payment';
            $model = $this->with(['shop'])
                ->alias('o')
                ->join(['mall_goods_comment' => 'gc'], 'o.id=gc.order_id and gc.del_time is null', 'left')
                ->join(['pay_record' => 'p'], '(p.from_id = o.order_sn|o.merge_order_no|o.id) and p.status = 1 and p.del_time is null', 'left')
                ->where($where);
            if($status == 3){
                $model = $model->whereRaw($rawWhere);
            }
            $list = $model->field($field)
                ->order($order)
                ->page($page, $limit)
                ->group('o.id')
                ->select();
            return $list ? $list->toArray() : [];
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
    }

    /**
     * 门店订单列表(新)
     * @param $store_id /门店id
     * @param $keyword /关键字手机号/编号
     * @param $status [订单状态（-1全部，0未付款 1已付款待审核 2已付款待发货 3已发货 4已收货）]
     * @param $page [页码]
     * @param $limit [分页大小]
     * @param string $order
     * @return array
     */
    public function getOrderLists($store_id, $keyword, $status, $page, $limit, string $order = 'o.create_time desc'): array
    {
        try {
            $where = [
                ['o.goods_type','=', 2],
                ['o.store_id','=',$store_id],
                ['o.status', '>=', 2],
            ];
            if($keyword){
                $where[] = ['u.username|u.mobile','=',$keyword];
            }
            if ($status != -1) {
                $where[] = ['o.used', '=', $status];
            }
            $field = 'o.id,o.username,o.uid,o.order_sn,o.identifier,o.merge_order_no,o.area_code,o.shipping_name,
                o.shipping_address,o.shipping_house,o.shipping_tel,o.shipping_area,o.shop_id,o.quantity,o.ship_quantity,
                o.total,o.refund_quantity,o.postage_type,o.postage,o.status,o.status_re,o.status_cx,o.create_time,
                o.finish,o.remarks,o.used,o.used_time,o.pay_time,o.ship_time,o.rec_time,u.mobile,u.head_img,
                o.deposit_amount,o.balance_amount,o.paid_stage';
            $field .= ',CASE WHEN ISNULL(gc.id) THEN 0 ELSE 1 END as is_comment,p.payment';
            $model = $this->with(['shop'])
                ->alias('o')
                ->join(['users'=>'u'], 'o.uid=u.id')
                ->join(['mall_goods_comment' => 'gc'], 'o.id=gc.order_id and gc.del_time is null', 'left')
                ->join(['pay_record' => 'p'], '(p.from_id = o.order_sn|o.merge_order_no|o.id) and p.status = 1 and p.del_time is null', 'left')
                ->where($where);
            $list = $model->field($field)
                ->order($order)
                ->page($page, $limit)
                ->group('o.id')
                ->select();
            return $list ? $list->toArray() : [];
        } catch (\Exception $ex) {
            setErrLog('getOrderLists', $ex);
            return [];
        }
    }

    /**
     * 获取订单详情
     * @param $uid
     * @param $order_id
     * @return array
     */
    public function getOrderInfo($uid, $order_id): array
    {
        try {
            $where = [];
            $where[] = ['o.id', '=', $order_id];
            $where[] = ['o.uid', '=', $uid];

            $info = $this->with(['shop'])
                ->alias('o')
                // is_comment：订单是否已评价。mall_order 表无此字段，需左连评论表计算，
                // 与 getOrderList 保持同一口径，否则详情永远读不到已评价状态（列表显示"已完成"、详情显示"已收货"）
                ->join(['mall_goods_comment' => 'gc'], 'o.id=gc.order_id and gc.del_time is null', 'left')
                ->where($where)
                ->field('o.*,CASE WHEN ISNULL(gc.id) THEN 0 ELSE 1 END as is_comment')
                ->find();
            return $info ? $info->toArray() : [];
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
    }

    /**
     * 获取订单详情
     * @param $store_id /门店id
     * @param $order_id
     * @return array
     */
    public function getOrderInfo2($store_id, $order_id): array
    {
        try {
            $where = [];
            $where[] = ['o.id', '=', $order_id];
            $where[] = ['o.store_id', '=', $store_id];

            $info = $this->with(['shop'])
                ->alias('o')
                ->join(['mall_goods_comment' => 'gc'], 'o.id=gc.order_id and gc.del_time is null', 'left')
                //->join(['pay_record' => 'pr'], '(pr.from_id = o.order_sn|o.id|o.merge_order_no) and pr.status <> 3', 'left')
                ->where($where)
                ->field('o.*,CASE WHEN ISNULL(gc.id) THEN 0 ELSE 1 END as is_comment')
                ->find();
            return $info ? $info->toArray() : [];
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
    }

    /**
     * 统计商城订单某个状态下的数量
     * @param $uid
     * @param int $status
     * @return int
     * @deprecated 单次只能统计一个状态，循环调用会产生多次 COUNT 查询；
     *             统计订单各状态数量请改用 getStatisticsOrderStatus()（单次聚合查询）。
     */
    public function getStatisticsOrderByStatus($uid, int $status = 0)
    {
        try {
            $where = [];
            $where[] = ['o.uid', '=', $uid];
            if($status == 0){
                $where[] = ['o.status', 'in', [0,1]];
            }else{
                $where[] = ['o.status', '=', $status];
            }
            $where[] = ['o.status_cx', '=', 0];
            $where[] = ['o.status_re', '=', 0];
            $model = $this->alias('o')
                //->join(['mall_goods_comment' => 'c'], 'c.order_id = o.id and c.del_time is null', 'left')
                ->where($where);
            /*if ($status == 4) {
                $whereRaw = 'c.order_id is NULL';
                $model->whereRaw($whereRaw);
            }*/
            $count = $model->count('o.id');
            return max($count, 0);
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return 0;
        }
    }

    /**
     * Notes: 一次性统计订单各状态数量（含进行中售后数量）
     *
     * 原实现按状态循环调用 getStatisticsOrderByStatus() 共 4 次 COUNT 查询，
     * 这里改用条件聚合（SUM + CASE WHEN）合并为 1 次查询；
     * 进行中售后数量来自 mall_return_apply，以标量子查询嵌入同一条 SQL，
     * 避免再单独查询一次。
     *
     * 统计口径与 getStatisticsOrderByStatus() 保持一致：
     * 仅统计未取消(status_cx=0)、无退款(status_re=0)的订单，未付款包含 status in (0,1)。
     *
     * 注：fieldRaw() 不支持参数绑定，uid 已在方法签名强转为 int，直接拼接不存在注入风险；
     *     订单表的软删条件由模型自动追加，售后表为独立子查询需自行带上 del_time IS NULL。
     *
     * @param int $uid
     * @return array wait_pay/wait_send/wait_take/wait_comment/wait_refund
     *               wait_refund 为进行中售后数量：mall_return_apply.status in (0待处理 1待退货 2待退款 3退款中)
     */
    public function getStatisticsOrderStatus(int $uid): array
    {
        $result = [
            'wait_pay'     => 0,
            'wait_send'    => 0,
            'wait_take'    => 0,
            'wait_comment' => 0,
            'wait_refund'  => 0,
        ];
        try {
            // 进行中售后数量：mall_return_apply.status in (0待处理 1待退货 2待退款 3退款中)
            $refundSubQuery = 'IFNULL((SELECT COUNT(*) FROM mall_return_apply ra'
                . ' WHERE ra.uid = ' . $uid . ' AND ra.status IN (0,1,2,3) AND ra.del_time IS NULL), 0)';

            $row = $this->alias('o')
                ->where([
                    ['o.uid', '=', $uid],
                    ['o.status_cx', '=', 0],
                    ['o.status_re', '=', 0],
                ])
                ->fieldRaw(
                    'IFNULL(SUM(CASE WHEN o.status IN (0,1) THEN 1 ELSE 0 END), 0) AS wait_pay,'
                    . 'IFNULL(SUM(CASE WHEN o.status = 2 THEN 1 ELSE 0 END), 0) AS wait_send,'
                    . 'IFNULL(SUM(CASE WHEN o.status = 3 THEN 1 ELSE 0 END), 0) AS wait_take,'
                    . 'IFNULL(SUM(CASE WHEN o.status = 4 THEN 1 ELSE 0 END), 0) AS wait_comment,'
                    . $refundSubQuery . ' AS wait_refund'
                )
                ->find();

            if (empty($row)) {
                return $result;
            }
            $data = $row->toArray();
            foreach (array_keys($result) as $key) {
                $result[$key] = (int)($data[$key] ?? 0);
            }
            return $result;
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return $result;
        }
    }

    /**
     * Notes:查询支付订单状态
     * @param $uid
     * @param $order_sn
     * @return int|mixed
     */
    public function getOrderPayStatus($uid, $order_sn){
        try {
            $where = [
                ['uid', '=', $uid],
                ['order_sn', '=', $order_sn],
            ];
            $res = $this->where($where)->value('pay_time');
            return empty($res) ? 0 : $res;
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return -1;
        }
    }

    /**
     * 根据用户id和订单号获取一条订单数据
     * @param $uid
     * @param $order_sn
     * @return array
     */
    public function getOrderInfoByOrderSn($uid, $order_sn): array{
        try {
            $where = [
                ['uid','=',$uid],
                ['order_sn','=',$order_sn]
            ];
            $info = $this->where($where)->find();
            return $info ? $info->toArray() : [];
        }catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
    }

    /**
     * 获取可取消订单详情
     * @param $uid
     * @param $order_id
     * @return array
     */
    public function getOneCancelOrderInfo($uid,$order_id): array
    {
        try {
            $where = [];
            $where[] = ['id', '=', $order_id];
            $where[] = ['uid', '=', $uid];
            $where[] = ['status', 'in', [0, 1]];
            $where[] = ['status_cx', '=', 0];
            $info = $this->where($where)->find();
            return $info ? $info->toArray() : [];
        }catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
    }

    /**
     * 取消订单
     * @param $uid
     * @param $order_id
     * @param int $status_cx
     * @return bool
     */
    public function editStatusCx($uid, $order_id,$status_cx=1): bool
    {
        try {
            $where = [];
            $where[] = ['id', '=', $order_id];
            $where[] = ['uid', '=', $uid];
            $where[] = ['status', '=', 0];
            $where[] = ['status_cx', '=', 0];

            $data = [];
            //'取消状态（0未取消 1用户取消 2后台取消 3超时取消 4未成团取消）',
            $data['status_cx'] = $status_cx;
            $data['cancel_time'] = msectime();
            $data['update_time'] = msectime();
            return self::where($where)->whereNull('del_time')->save($data);
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return false;
        }
    }

    /**
     * 更新订单状态（评论完成后置为已完成 status=5）
     * @param $uid
     * @param $order_id
     * @param $status
     * @return bool
     */
    public function updateOrderStatus($uid, $order_id, $status): bool
    {
        try {
            $where = [];
            $where[] = ['id', '=', $order_id];
            $where[] = ['uid', '=', $uid];
            $where[] = ['status_cx', '=', 0];
            $where[] = ['status_re', '=', 0];
            // 允许 4（已收货）与 5（已完成）：自提单可能已直接置 5，评价时保持幂等
            $where[] = ['status', 'in', [4, 5]];

            $data = [];
            $data['status'] = $status;
            $data['update_time'] = msectime();
            return self::where($where)->whereNull('del_time')->save($data);
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return false;
        }
    }


}