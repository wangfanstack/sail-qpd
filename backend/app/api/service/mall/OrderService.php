<?php

namespace app\api\service\mall;

use app\api\model\mall\MallCart;
use app\api\model\mall\MallGoods;
use app\api\model\mall\MallGoodsCombo;
use app\api\model\mall\MallGoodsSku;
use app\api\model\mall\MallOrder;
use app\api\model\mall\MallOrderGoods;
use app\api\model\mall\MallShipOrder;
use app\api\model\pay\PayPayment;
use app\api\model\pay\PayRecord;
use app\api\model\Region;
use app\api\model\Stores;
use app\api\model\user\UserAddress;
use app\api\model\user\UserRelation;
use app\api\model\Users;
use app\common\exceptions\AppException;
use app\common\service\CHttpResponse;
use app\common\service\mall\GiftOrderHelper;
use app\common\service\mall\VirtualCodeService;
use support\Log;
use think\facade\Db;

class OrderService
{
    /**
     * 扫码支付（微信扫码，杉德/Jainpay WEIXIN_NATIVE）
     * 该支付方式无法通过接口原路退回，取消订单时需转为人工退款工单。
     */
    const PAYMENT_SCAN_WECHAT = 106;

    /**
     * 订单展示态虚拟状态值（对应 order_status 配置的 5~9）
     * 订单表 status 仅存业务流转状态（0未付款 1待审核 2待发货 3已发货 4已收货 5已完成），
     * 退款/取消/完成等展示态由 buildOrderStatus() 统一映射，列表与详情共用同一套口径。
     */
    const ORDER_STATUS_REFUNDING   = 5; // 退款中
    const ORDER_STATUS_REFUNDED    = 6; // 退款成功
    const ORDER_STATUS_REFUND_FAIL = 7; // 拒绝退款
    const ORDER_STATUS_CANCELED    = 8; // 已取消
    const ORDER_STATUS_FINISHED    = 9; // 已完成
    const ORDER_STATUS_AUDIT_FAIL  = 10; // 审核失败（仅扫码支付审核不通过）

    protected $model;

    public function __construct()
    {
        $this->model = new MallOrder();
    }

    public function confirm($uid, $data)
    {
        try {
            $goods_id = $data['goods_id'];
            $sku_id = $data['sku_id'];
            $num = $data['num'];
            $type = $data['type'];
            $cart_ids = $data['cart_id'];
            $address_id = $data['address_id'];
            $total = 0;         //总金额
            $finish = 0;        //实付金额
            $goods_list = [];   //商品信息
            $quantity = 0;      //总数量
            $postage_type = 0;  //邮费方式
            $postage = 0;       //邮费
            $pv_value = 0;

            $userAddressModel = new UserAddress();
            $mallCartModel = new MallCart();
            $userCartModel = new Users();
            $regionModel = new Region();

            $u_info = $userCartModel->where(['id'=>$uid])->find();
            if (empty($u_info)) {
                return res()->fail('用户不存在');
            }

            //获取默认地址
            $address_where = [
                ['uid','=',$uid]
            ];
            if ($address_id != '') {
                $address_where[] = ['id','=',$address_id];
            } else {
                $address_where[] = ['is_default','=',1];
            }
            $addr_info = $userAddressModel->where($address_where)->find();
            $shipping_area = '';
            $new_addr_info = [];
            if ($addr_info) {
                $shipping_area = $addr_info['shipping_area'];
                $areaName = $regionModel->getAreaNameStr($shipping_area);
                $new_addr_info['id'] = $addr_info['id'];
                $new_addr_info['shipping_name'] = $addr_info['shipping_name'];
                $new_addr_info['shipping_tel'] = $addr_info['shipping_tel'];
                $new_addr_info['area_name'] = $areaName . $addr_info['shipping_address'];
            }
            //立即下单
            if ($type == 1) {
                $result = self::handelOrderConfirmPage($shipping_area, $goods_id, $sku_id, $num);
                if ($result['code'] != 0) {
                    return $result;
                }
                $re_data = $result['data'];
                $total = add($total, $re_data['total']);
                $finish = add($finish, $re_data['finish']);
                $postage = add($postage, $re_data['postage']);
                $quantity = add($quantity, $re_data['quantity'], 0);
                $pv_value = add($pv_value, $re_data['pv'], 2);
                $goods_list[] = $re_data['goods'];
            } else {
                $cart_ids = explode(',', $cart_ids);
                foreach ($cart_ids as $k => $cart_id) {
                    //遍历每个购物车存储的商品信息
                    $cart_info = $mallCartModel->where(['id'=>$cart_id])->find();
                    if (empty($cart_info)) {
                        Log::error('购物车信息不存在'.$cart_id);
                        continue;
                    }
                    if ($cart_info['uid'] != $u_info['id']) {
                        Log::error('购物车对应的用户不是当前用户 购物车存储uid:' . $cart_info['uid'] . '当前用户id:' . $u_info['id']);
                        continue;
                    }
                    $goods_id = $cart_info['goods_id'];
                    $sku_id = $cart_info['sku_id'];
                    $num = $cart_info['num'];
                    $result = self::handelOrderConfirmPage($shipping_area, $goods_id, $sku_id, $num);
                    if ($result['code'] != 0) {
                        return res()->fail($result['msg']);
                    }
                    //计算购车总和
                    $re_data = $result['data'];
                    $total = add($total, $re_data['total']);
                    $finish = add($finish, $re_data['finish']);
                    $postage = add($postage, $re_data['postage'], 2);
                    $quantity = add($quantity, $re_data['quantity'], 0);
                    $pv_value = add($pv_value, $re_data['pv'], 2);
                    $goods_list[] = $re_data['goods'];
                }
            }

            # 格式化金额
            if ($finish <= 0) {
                $finish = 0;
            }
            array_multisort($goods_list);
            // 礼包展开子项 + 是否需要收货地址判定（need_shipping：含普通商品=1，纯虚拟=0）
            $hasNormal = false;
            $expandedGoodsList = [];
            foreach ($goods_list as $goodsItem) {
                $itemType = (int)($goodsItem['type'] ?? 0);
                $itemIsGift = (int)($goodsItem['is_gift'] ?? 0) === 1
                    || in_array((int)($goodsItem['goods_type'] ?? 0), [2, 3], true);
                $goodsItem['combo_id'] = 0;
                $goodsItem['is_virtual'] = $itemType === 1 ? 1 : 0;
                $expandedGoodsList[] = $goodsItem;
                if ($itemIsGift) {
                    $comboRows = (new MallGoodsCombo())->getComboDetailList((int)$goodsItem['id']);
                    if (empty($comboRows)) {
                        // 无组合配置的历史单商品礼包：按含实物处理
                        $hasNormal = true;
                    }
                    foreach ($comboRows as $row) {
                        if ((int)($row['goods_type'] ?? 0) === 0) {
                            $hasNormal = true;
                        }
                        $expandedGoodsList[] = [
                            'id' => (int)$row['goods_id'],
                            'sku_id' => (int)($row['sku_id'] ?? 0), // 绑定规格（多规格子商品）
                            'name' => $row['goods_name'] ?? '',
                            'brand_id' => 0,
                            'image' => $row['image'],
                            'price' => $row['price'],
                            'market_price' => $row['price'],
                            'cost_price' => $row['price'],
                            'goods_type' => (int)($row['goods_type'] ?? 0),
                            'key' => null,
                            'key_name' => null,
                            'weight' => '0.00',
                            'bulk' => '0.00',
                            'num' => mul($row['quantity'] ?? 1, $goodsItem['num'], 0),
                            'pv' => 0,
                            'type' => (int)($row['goods_type'] ?? 0),
                            'postage_type' => $goodsItem['postage_type'],
                            'combo_id' => (int)$goodsItem['id'],
                            'is_virtual' => (int)($row['goods_type'] ?? 0) === 1 ? 1 : 0,
                        ];
                    }
                } elseif ($itemType === 0) {
                    $hasNormal = true;
                }
            }
            $goods_list = $expandedGoodsList;
            $needShipping = $hasNormal ? 1 : 0;
            $data = [];
            $data['goods_list'] = $goods_list;
            $data['quantity'] = $quantity;  //总数量
            $data['total'] = $total;    //订单总金额
            $data['finish'] = $finish;  //实付金额【订单总金额+邮费】
            $data['postage_type'] = $postage_type;
            $data['postage'] = $postage;
            $data['pv_value'] = $pv_value;
            $data['addrs_info'] = $new_addr_info;
            $data['need_shipping'] = $needShipping;
            // 礼包订单：确认页计算并返回订金金额，前端确认页展示，提交订单时原样传回
            // （判定改读 is_gift，历史 goods_type∈{2,3} 走垫片）
            $isGift = 0;
            foreach ($goods_list as $goodsItem) {
                if ((int)($goodsItem['is_gift'] ?? 0) === 1
                    || in_array((int)($goodsItem['goods_type'] ?? 0), [2, 3], true)) {
                    $isGift = 1;
                    break;
                }
            }
            $depositAmount = 0;
            $balanceAmount = 0;
            if ($isGift) {
                $depositInfo = (new \app\common\service\GiftPackService())->calcDeposit((float)$finish);
                $depositAmount = $depositInfo['deposit'];
                $balanceAmount = $depositInfo['balance'];
            }
            $data['is_gift'] = $isGift;
            $data['deposit_amount'] = $depositAmount;
            $data['balance_amount'] = $balanceAmount;
            return res()->success($data);
        } catch (\Exception $ex) {
            setErrLog('操作异常', $ex);
            return res()->fail('操作异常');
        }
    }

    /**
     * 处理订单确认页面数据
     * @param $shipping_area
     * @param $goods_id
     * @param $sku_id
     * @param $quantity
     * @return array
     */
    public static function handelOrderConfirmPage($shipping_area, $goods_id, $sku_id, $quantity): array
    {
        $return = [
            'code' => -1,
            'data' => [],
            'msg' => '',
        ];
        try {
            $mallGoodsModel = new MallGoods();
            $goodsInfo = $mallGoodsModel->getGoodsInfoBySpec($goods_id, $sku_id);
            if (empty($goodsInfo)) {
                $return['msg'] = '商品不存在';
                return $return;
            }
            $shop_id = $goodsInfo['shop_id'];
            $pv = 0;        //pv值
            $postage = 0;   //邮费
            $store = $goodsInfo['gs_store'];
            if ($store != -1 && $quantity > $store) {
                $return['msg'] = '商品库存不足';
                return $return;
            }

            # 商品 & 专区价格 & 折扣 & 抵扣
            $price = $goodsInfo['price'];
            $temp = [
                'id' => $goods_id,
                'sku_id' => $sku_id,
                'name' => $goodsInfo['name'],
                'brand_id' => $goodsInfo['brand_id'],
                'image' => $goodsInfo['image'],
                'price' => $price,
                'market_price' => $goodsInfo['market_price'],
                'cost_price' => $goodsInfo['cost_price'],
                'goods_type' => $goodsInfo['type'],
                'is_gift' => (int)($goodsInfo['is_gift'] ?? 0), // 礼包独立标识（历史 type∈{2,3} 经迁移后 is_gift=1）
                'key' => $goodsInfo['key'],
                'key_name' => $goodsInfo['key_name'],
                'weight' => $goodsInfo['weight'],
                'bulk' => $goodsInfo['bulk'],
                'num' => $quantity,
                'pv' => $goodsInfo['pv'],
                'type' => $goodsInfo['type'],
                'postage_type' => $goodsInfo['postage_type'],
            ];
            $goods_list = $temp;
            $total = mul($price, $quantity);  //总金额
            $finish = add($total, $postage); //实付金额【商品总金额+邮费+工本费】
            $pv = add($pv, mul($goodsInfo['pv'], $quantity, 4), 2); //pv值
            $data = [
                'postage' => $postage,
                'total' => $total,
                'finish' => $finish,
                'pv' => $pv,                                   //商品pv值
                'goods' => $goods_list,                   //商品信息
                'shop_id' => $shop_id,                          //店铺id
                'postage_type' => $goodsInfo['postage_type'], //邮费方式
                'quantity' => $quantity,
            ];
            $return['code'] = 0;
            $return['data'] = $data;
            return $return;
        } catch (\Exception $ex) {
            Log::error($ex);
            $return['msg'] = '操作异常';
            return $return;
        }
    }

    /**
     * Notes: 商品列表
     * @param $shop_id
     * @param $uid
     * @param $status [订单状态（-1全部，0未付款 1已付款待审核 2已付款待发货 3已发货 4已收货）]
     * @param $page
     * @param $limit
     * @return CHttpResponse
     */
    public function orderList($shop_id,$uid,$status,$page, $limit){
        try {
            if (!in_array($status, [-1, 0, 1, 2, 3,4])) {
                return res()->fail('参数有误');
            }
            $OrderModel = new MallOrder();
            $order = 'o.create_time desc';
            $order_list = $OrderModel->getOrderList($shop_id, $uid, $status, $page, $limit,$order);
            if (!empty($order_list)) {
                $cancel_time = sysConfig('shop', 'cancel_time');
                $MallOrderGoodsModel = new MallOrderGoods();
                $MallShipOrderModel = new MallShipOrder();
                $PayRecordModel = new PayRecord();
                $statusArr = arrConfig()->getParam('order_status');
                $usedArr = arrConfig()->getParam('order_used_status');
                foreach ($order_list as $key => $item) {
                    $item['used_name'] = $usedArr[$item['used']] ?? '';
                    $item['used_time'] = formatTime($item['used_time']);
                    // 礼包分期标记：已付订金但未付尾款，前端需提示"待付尾款"（判定收敛至 isGiftOrder 垫片）
                    $item['need_balance_pay'] = (GiftOrderHelper::isGiftOrder($item)
                        && (int)($item['paid_stage'] ?? 0) === 1) ? 1 : 0;
                    /*if ($item['is_comment'] == 1) {
                        $item['status_name'] = '已完成';
                    }*/
                    $item['ship_status'] = 0;
                    $item['ship_all_done'] = 0;
                    if ($item['status'] >= 2) {
                        $express = $MallShipOrderModel->getExpressInfo($item['id']);
                        $express_num = count($express);      //获取快递数量
                        $express_quantity = array_sum(array_column($express,'quantity'));    //获取已发货快递的商品数量
                        if ($express_num > 1) {
                            $item['ship_status'] = 1;
                        } else {
                            if ($item['quantity'] == $express_quantity) {               //单独发一个快递时，判断发货数量是否等于购买数量
                                $item['ship_status'] = 0;                               //多包裹状态标识
                            } else {
                                $item['ship_status'] = 1;
                            }
                        }
                        // 是否全部发货完毕：已发货+已退款 >= 总数量
                        $item['ship_all_done'] = (($item['ship_quantity'] + $item['refund_quantity']) >= $item['quantity']) ? 1 : 0;
                        $item['express_list'] = $express;
                    }
                    // 最新支付记录状态（用于扫码支付审核失败展示态判定）
                    $new_pay_info = $PayRecordModel->orderNewPayRecord($item['id'],$item['merge_order_no'], $item['order_sn']);
                    $item['pay_status'] = $new_pay_info['status'] ?? 0;
                    // 展示状态与文案统一由 buildOrderStatus 计算，与订单详情保持完全一致
                    list($showStatus, $showStatusName) = self::buildOrderStatus($item, $statusArr, (int)$item['pay_status']);
                    $item['status'] = $showStatus;
                    $item['status_name'] = $showStatusName;
                    $orderGoods = $MallOrderGoodsModel->getOrderGoodsList($item['id']);
                    $pv_v = 0;
                    if (!empty($orderGoods)) {
                        foreach ($orderGoods as $orderGood) {
                            $pv_v = add($pv_v,$orderGood['pv_value']);
                        }
                    }
                    $item['pv_v'] = $pv_v;
                    // 子行附加：虚拟子行兑换码（code/code_status）
                    $orderGoods = self::attachOrderGoodsExtras($item, $orderGoods);
                    $item['orderGoods'] = $orderGoods;
                    $create_time = strtotime($item['create_time']);
                    // 礼包已付订金订单（status=0 但订金已付）：取消倒计时禁用，避免被误取消
                    if (GiftOrderHelper::isGiftOrder($item) && (int)($item['paid_stage'] ?? 0) === 1) {
                        $item['expire_time'] = 0;
                    } else {
                        $item['expire_time'] = $create_time * 1000 + ($cancel_time * 60000);
                    }
                    // 订单级兑换码汇总（关联 mall_order_virtual_code，供详情页与「我的卡券」页渲染）
                    $item['virtual_codes'] = VirtualCodeService::listByOrderId((int)$item['id']);
                    $order_list[$key] = $item;
                }
            }
            return res()->success($order_list,'获取成功');
        } catch (\Exception $ex){
            setErrLog('操作异常orderList', $ex);
            return res()->fail('操作异常');
        }
    }

    /**
     * 订单子明细附加展示字段（列表/详情共用）：
     * 虚拟子行（is_virtual=1）附带兑换码 code / code_status（0有效 1已使用 2已作废，-1未生成）。
     *
     * 注：子行图片沿用 `mall_order_goods.goods_image`（子商品自身主图，{path,url} 对象）；
     * 礼包主图即父行（礼包壳）的 `goods_image`，无需在子行冗余。
     *
     * @param array $item 订单行（需含 id）
     * @param array $orderGoods 订单商品行列表（mall_order_goods，含 combo_id/is_virtual）
     * @return array
     */
    private static function attachOrderGoodsExtras(array $item, array $orderGoods): array
    {
        if (empty($orderGoods)) {
            return $orderGoods;
        }
        // 兑换码映射（order_goods_id => code/status），订单维度一次查询
        $codeMap = VirtualCodeService::mapByOrderGoodsIds((int)$item['id']);
        foreach ($orderGoods as $k => $row) {
            // 虚拟子行附兑换码
            if ((int)($row['is_virtual'] ?? 0) === 1) {
                $ogId = (int)($row['id'] ?? 0);
                $row['code'] = $codeMap[$ogId]['code'] ?? '';
                $row['code_status'] = $codeMap[$ogId]['status'] ?? -1; // -1=未生成
            }
            $orderGoods[$k] = $row;
        }
        return $orderGoods;
    }

    /**
     * Notes: 统一计算订单的展示状态（虚拟 status 值 + status_name 文案）
     *
     * 订单列表(orderList)与订单详情(getOrderInfo)必须共用本方法，避免两处逻辑漂移导致
     * status 数值或 status_name 文案不一致（曾出现列表"退款成功" vs 详情"已退款"）。
     *
     * status 返回展示态虚拟值（5退款中 6退款成功 7拒绝退款 8已取消 9已完成 10审核失败），与 order_status
     * 配置一一对应；业务原始状态请用 status_cx / status_re 判断。
     *
     * 优先级：已取消/退款态（status_cx、status_re） > 已完成（status=5、is_comment） > 礼包待付尾款
     *
     * @param array|\ArrayAccess $order 订单数据（需含 status/status_cx/status_re/is_comment/goods_type/paid_stage）
     * @param array $statusArr order_status 配置映射
     * @return array [展示态 status, status_name]
     */
    private static function buildOrderStatus($order, array $statusArr, int $payStatus = 0): array
    {
        $status = (int)($order['status'] ?? 0);
        // 业务流转终态 5（已完成）映射为展示态 9
        if ($status === 5) {
            $status = self::ORDER_STATUS_FINISHED;
        }
        $statusCx = (int)($order['status_cx'] ?? 0);
        if ($statusCx > 0) {
            $status = self::ORDER_STATUS_CANCELED;
        }
        $statusRe = (int)($order['status_re'] ?? 0);
        if ($statusRe === 1) {
            $status = self::ORDER_STATUS_REFUNDING;
        } elseif ($statusRe === 2) {
            $status = self::ORDER_STATUS_REFUNDED;
        } elseif ($statusRe === 3) {
            $status = self::ORDER_STATUS_REFUND_FAIL;
        }

        // 文案统一取 order_status 配置，保证后台可维护
        $statusName = $statusArr[$status] ?? '';
        if ((int)($order['is_comment'] ?? 0) === 1) {
            $statusName = $statusArr[self::ORDER_STATUS_FINISHED] ?? '已完成';
        }
        // 礼包仅付订金（status 仍为未付款）：展示"待付尾款"，区别于普通未付款（已退款、已取消订单不覆盖）
        if ($order['status'] == 0 && GiftOrderHelper::isGiftOrder($order)
            && (int)($order['paid_stage'] ?? 0) === 1
            && $statusRe === 0 && $statusCx == 0) {
            $statusName = '待付尾款';
        }

        // 未取消、未退款状态下，扫码支付审核失败（pay_record.status=5）：展示态 10（审核失败），优先于普通未付款
        if ($statusCx == 0 && $statusRe == 0 && (int)$payStatus === 5) {
            $status = self::ORDER_STATUS_AUDIT_FAIL;
            $statusName = '审核失败';
        }

        return [$status, $statusName];
    }

    /**
     * Notes: 订单详情信息
     * @param $uid
     * @param $order_id
     * @return CHttpResponse
     */
    public static function getOrderInfo($uid, $order_id)
    {
        try {
            if(empty($uid) || empty($order_id)){
                return res()->fail('参数有误');
            }
            $MallOrderModel = new MallOrder();
            $info = $MallOrderModel->getOrderInfo($uid, $order_id);
            if (empty($info)) {
                return res()->fail('订单不存在');
            }
            $statusArr = arrConfig()->getParam('order_status');
            $usedArr = arrConfig()->getParam('order_used_status');

            // 业务流转原始状态（0未付款 1待审核 2待发货 3已发货 4已收货 5已完成）
            // 后续物流查询等需按业务流转状态判断，不能用展示态虚拟值（如已取消订单虚拟值为 8，会误判为 >=2）
            $rawStatus = (int)$info['status'];
            // 支付记录模型（用于取最新支付记录状态，判定扫码支付审核失败展示态）
            $PayRecordModel = new PayRecord();
            $latestPayInfo = $PayRecordModel->orderNewPayRecord($info['id'], $info['merge_order_no'], $info['order_sn']);
            $latestPayStatus = (int)($latestPayInfo['status'] ?? 0);
            // 展示状态与文案统一由 buildOrderStatus 计算，与订单列表保持完全一致
            // 注意：status 为展示态虚拟值（5退款中 6退款成功 7拒绝退款 8已取消 9已完成 10审核失败），
            // 不再是订单表原始 status，判断业务流转状态请使用 status_cx / status_re
            list($showStatus, $showStatusName) = self::buildOrderStatus($info, $statusArr, $latestPayStatus);
            $info['status'] = $showStatus;
            $info['status_name'] = $showStatusName;
            $info['used_name'] = $usedArr[$info['used']] ?? '';
            $info['used_time'] = formatTime($info['used_time']);
            // 支付记录：一次查询该订单全部支付记录（任意状态，倒序），供 payment_name 拼接与 pay_info 多支付记录展示
            $paymentTypeModel = new PayPayment();
            $paymentType = $paymentTypeModel->getPaymentType('',['sort' => 'asc'], 0);
            $payList = $PayRecordModel->getOrderPayment($info['id'],$info['merge_order_no'], $info['order_sn'], 'mall_order');

            $payStatusArr = arrConfig()->getParam('pay_status');
            $info['payment_name'] = '';
            $info['is_more'] = 0;   //是否组合支付
            $paidCount = 0;
            $payInfoList = [];
            $lastPaymentName = ''; //记录最后一笔支付类型
            foreach ($payList as $key=>$it) {
                $paymentName = $paymentType[$it['payment']] ?? '';
                if($key == 0){ //支付记录是倒序，取第一条记录的支付类型
                    $lastPaymentName = $paymentName; 
                }
                // 每条支付记录补充支付方式名称
                $it['payment_name'] = $paymentName;
                // 支付状态【0待支付、1待审核、2已支付、3取消支付、4已退款、5审核失败】：非待支付才解码 payment_info
                if ((int)$it['status'] !== 0 && !empty($it['payment_info'])) {
                    $paymentInfo = json_decode($it['payment_info'], true);
                    if (is_array($paymentInfo)) {
                        if (isset($paymentInfo['bankVoucher'])) {
                            $paymentInfo['bankVoucher'] = getFilesAttr($paymentInfo['bankVoucher'])['url'];
                        }
                        $it['payment_info'] = $paymentInfo;
                    }
                }
                $it['status_name'] = $payStatusArr[$it['status']];
                // 已支付记录参与支付方式拼接
                if (in_array((int)$it['status'], [1, 2, 4], true)) {
                    if ($paidCount > 0) {
                        $info['is_more'] = 1;
                        $info['payment_name'] = ' + ' . $info['payment_name'];
                    }
                    $info['payment_name'] = $paymentName . $info['payment_name'];
                    $paidCount++;
                }
                $payInfoList[] = $it;
            }
            if($paidCount > 1 && $showStatus == 8){ //如果已取消，则拼接最后一条支付记录的支付方式
                $info['payment_name'] .= ' + ' . $lastPaymentName;
            }
            $info['pay_info'] = $payInfoList;

            //门店信息
            $info['store_name'] = '';
            $info['store_address'] = '';
            $store_id = $info['store_id'];
            $stInfo = (new Stores())->where('id', $store_id)->find();
            if($stInfo){
                $info['store_name'] = $stInfo['store_name'];
                $info['store_address'] = $stInfo['address'];
            }

            $cancelTime = sysConfig('shop', 'cancel_time');
            $create_time = strtotime($info['create_time']);
            // 礼包已付订金订单（status=0 但订金已付）：取消倒计时禁用，避免被误取消（判定收敛至垫片）
            $isGiftDepositPaid = GiftOrderHelper::isGiftOrder($info)
                && (int)($info['paid_stage'] ?? 0) === 1;
            $info['system_cancel_time'] = $isGiftDepositPaid ? 0 : $cancelTime;
            $info['re_create_time'] = $create_time;
            $info['re_now_time'] = msectime();
            $info['re_cancel_time'] = $isGiftDepositPaid ? 0 : ($create_time * 1000 + $cancelTime * 60000);

            $info['cancel_time'] = formatTime($info['cancel_time']);
            $info['pay_time'] = formatTime($info['pay_time']);
            $info['ship_time'] = formatTime($info['ship_time']);
            $info['rec_time'] = formatTime($info['rec_time']);
            $RegionModel = new Region();
            $info['shipping_area'] = $RegionModel->getAreaNameStr($info['shipping_area']);
            $info['ship_status'] = 0;
            $info['ship_all_done'] = 0;
            // 用业务流转原始状态判断（status 此时已是展示态虚拟值，不能用于判断是否需要查物流）
            if ($rawStatus >= 2) {
                $MallShipOrderModel = new MallShipOrder();
                $express = $MallShipOrderModel->getExpressInfo($order_id);
                // 自提记录复用同一物流结构（不新增接口字段），前端按 express_name='自提' 展示。
                // 注意：think-orm 的模型实例会复用内部 Query，第二次查询必须用新实例，避免条件/别名叠加。
                $pickups = (new MallShipOrder())->getSelfPickupList($order_id);
                // 包裹数只统计快递：同一行可多次自提，计入会导致纯自提单被误判为「多包裹」
                $express_num = count($express);
                // 发货总量需含自提，供「单包裹是否已发完」判断
                $express_quantity = array_sum(array_column($express, 'quantity'))
                    + array_sum(array_column($pickups, 'quantity'));
                $express = array_merge($express, $pickups);
                if ($express_num > 1) {
                    $info['ship_status'] = 1;
                } else {
                    if ($info['quantity'] == $express_quantity) {               //单独发一个快递时，判断发货数量是否等于购买数量
                        $info['ship_status'] = 0;                               //多包裹状态标识
                    } else {
                        $info['ship_status'] = 1;
                    }
                }
                // 是否全部发货完毕：已发货+已退款 >= 总数量
                $info['ship_all_done'] = (($info['ship_quantity'] + $info['refund_quantity']) >= $info['quantity']) ? 1 : 0;
                $info['express_list'] = $express;
            }
            $info['pv_v'] = 0;
            $info['s_stock'] = 0;
            $MallOrderGoodsModel = new MallOrderGoods();
            $orderGoods = $MallOrderGoodsModel->getOrderGoodsList($order_id);
            if (!empty($orderGoods)) {
                foreach ($orderGoods as $it) {
                    $info['pv_v'] += $it['pv_value'];
                }
            }
            // 子行附加：虚拟子行兑换码（code/code_status）
            $orderGoods = self::attachOrderGoodsExtras($info, $orderGoods);
            // 订单级兑换码汇总（关联 mall_order_virtual_code，供详情页与「我的卡券」页渲染）
            $info['virtual_codes'] = VirtualCodeService::listByOrderId((int)$order_id);

            $info['order_goods'] = $orderGoods;
            return res()->success($info,'获取成功');
        }catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    public function addCartOrder($uid, $data)
    {
        try {
            $address_id = $data['address_id'];
            $cart_ids = explode(',', (string)($data['cart_id'] ?? ''));
            $remarks = $data['remarks'];
            $store_id = $data['store_id'];

            $userModel = new Users();
            $userAddressModel = new UserAddress();
            $regionModel = new Region();
            $cartModel = new MallCart();
            $orderModel = new MallOrder();
            $orderGoodsModel = new MallOrderGoods();
            $goodsModel = new MallGoods();
            $goodsSkuModel = new MallGoodsSku();

            $u_info = $userModel->where([['id','=',$uid]])->find();
            if (empty($u_info)) {
                return res()->fail('用户不存在');
            }

            $ua_info = $userAddressModel->where([['uid','=',$uid],['id','=',$address_id]])->find();
            if (empty($ua_info)) {
                return res()->fail('收货地址不存在');
            }
            $merge_order_no = createOrderSn();
            $identifier = randomString(8, 2);
            $username = $u_info['username'];
            $shipping_area = substr((string)($ua_info['shipping_area'] ?? ''), (strlen((string)($ua_info['shipping_area'] ?? '')) - 6));//收货人地区
            $area_code_str = $regionModel->getAreaName($shipping_area);
            if (empty($area_code_str)) {
                return res()->fail('收货地址不存在');
            }

            $total = 0; //商品总金额
            $finish = 0; //商品总实付
            $postage = 0; //商品总邮费
            $quantity = 0; //商品总数量
            $pv_value = 0; //商品总pv
            $shopId = 0;

            $goodsList = []; // 商品信息 按店铺分组
            $orderList = []; // 订单信息 按店铺分组

            foreach ($cart_ids as $k => $cart_id) {
                //遍历每个购物车存储的商品信息
                $cart_info = $cartModel->where(['id'=>$cart_id])->find();
                if (empty($cart_info)) {
                    Log::error('购物车信息不存在 id:' . $cart_id);
                    continue;
                }
                if ($cart_info['uid'] != $u_info['id']) {
                    Log::error('购物车对应的用户不是当前用户 购物车存储uid:' . $cart_info['uid'] . '当前用户id:' . $u_info['id']);
                    continue;
                }
                $goods_id = $cart_info['goods_id'];
                $sku_id = $cart_info['sku_id'];
                $num = $cart_info['num'];
                $result = self::handelOrderConfirmPage($shipping_area, $goods_id, $sku_id, $num);
                if ($result['code'] != 0) {
                    return $result;
                }
                //计算购车总和
                $re_data = $result['data'];
                $total = add($total, $re_data['total']);
                $finish = add($finish, $re_data['finish']);
                $postage = add($postage, $re_data['postage'], 2);
                $quantity = add($quantity, $re_data['quantity'], 0);
                $pv_value = add($pv_value, $re_data['pv'], 2);
                $shopId = $re_data['shop_id'];
                // 礼包不支持购物车下单（决策5）：新标识 is_gift=1 或历史 type∈{2,3}；礼包分期需走立即下单（confirm → add）
                if ((int)($re_data['goods']['is_gift'] ?? 0) === 1
                    || in_array((int)($re_data['goods']['goods_type'] ?? 0), [2, 3], true)) {
                    return res()->fail('礼包商品暂不支持购物车下单，请单独购买');
                }
                $goodsList[] = $re_data['goods'];
            }

            $orderNum = count($goodsList);
            if (empty($orderNum)){
                return res()->fail('操作异常');
            }

            // 处理订单 & 明细
            $order_quantity = 0;
            $order_finish = 0;
            $order_total = 0;
            $postage = 0;
            $postage_type = 0;
            $orderGoods = [];
            foreach ($goodsList as $goodsInfo) {
                $pv = $goodsInfo['pv'];
                $quantity = $goodsInfo['num'];
                // 商品总价
                $goodsTotal = mul($goodsInfo['price'], $quantity);
                $orderGoodfinish = $goodsTotal;

                $orderGood = [
                    'goods_id' => $goodsInfo['id'],
                    'goods_name' => $goodsInfo['name'],
                    'goods_image' => $goodsInfo['image']['path'],
                    'brand_id' => $goodsInfo['brand_id'],
                    'sku_id' => $goodsInfo['sku_id'],
                    'key' => $goodsInfo['key'],
                    'key_name' => $goodsInfo['key_name'],
                    'weight' => $goodsInfo['weight'],
                    'bulk' => $goodsInfo['bulk'],
                    'quantity' => $quantity,
                    'price' => $goodsInfo['price'],
                    'market_price' => $goodsInfo['market_price'],
                    'cost_price' => $goodsInfo['cost_price'],
                    'total' => $goodsTotal,
                    'finish' => $orderGoodfinish,
                    'pv' => $pv,
                    'pv_value' => mul($quantity, $pv, 2),
                    'create_time' => msectime(),
                ];
                // 累计订单商品数量
                $order_quantity = add($order_quantity, $quantity);
                // 累计订单商品总金额
                $order_total = add($order_total, $goodsTotal);
                // 累计订单总实付金额
                $order_finish = add($order_finish, $orderGoodfinish);
                $orderGoods[] = $orderGood;
            }
            $order = [
                'uid' => $uid,
                'username' => $username,
                'order_sn' => createOrderSn(),
                'identifier' => $identifier,
                'shop_id' => $shopId,
                'merge_order_no' => $merge_order_no,
                'shipping_name' => $ua_info['shipping_name'],
                'shipping_tel' => $ua_info['shipping_tel'],
                'shipping_area' => $ua_info['shipping_area'],
                'shipping_address' => $ua_info['shipping_address'],
                'shipping_house' => $ua_info['shipping_house'],
                'quantity' => $order_quantity,
                'total' => $order_total,
                'store_id' => $store_id,
                'postage_type' => $postage_type, // 邮费方式 TODO
                'postage' => $postage, // 邮费 TODO
                'finish' => sub($order_finish, 0, 2), // 实付金额
                'remarks' => $remarks,
                'create_time' => msectime()
            ];
            $orderList[] = $order;
            try {
                Db::transaction(function () use ($orderModel, $order, $orderGoods, $orderGoodsModel, $goodsModel, $goodsSkuModel, $cartModel, $cart_ids, $uid) {
                    $orderId = $orderModel->insertGetId($order);
                    if (!$orderId) {
                        throw new AppException('生成订单数据时失败');
                    }

                    foreach ($orderGoods as $goods) {
                        $goods['order_id'] = $orderId;
                        $res = $orderGoodsModel->insert($goods);
                        if (!$res) {
                            throw new AppException('生成订单商品或订单商品明细数据时失败');
                        }
                        //减库存加销量
                        $sale = $goods['quantity'];
                        $re = $goodsModel->where(['id'=>$goods['goods_id']])->save(['sale'=>Db::raw('sale+'.$sale)]);
                        if (!$re) {
                            throw new AppException('减库存加销量失败');
                        }
                        $re = $goodsSkuModel->where(['id'=>$goods['sku_id']])->save(['sale'=>Db::raw('sale+'.$sale),'store'=>Db::raw('store-'.$sale)]);
                        if (!$re) {
                            throw new AppException('sku减库存加销量失败');
                        }
                    }
                    //删除购物车数据
                    $re = $cartModel->where([['id', 'in', $cart_ids],['uid', '=', $uid]])->save(['del_time'=>time()]);
                    if (!$re) {
                        throw new AppException('删除购物车数据失败');
                    }
                });
            } catch (\Throwable $exd) {
                Log::error('操作异常' . $exd);
                return res()->fail('操作异常');
            }
            $result = ['order_sn' => $merge_order_no, 'identifier' => $identifier,'finish' => $finish, 'amount' => $total];
            return res()->success($result, 'ok');
        } catch (\Exception $ex) {
            Log::error('操作异常' . $ex);
            return res()->fail('操作异常');
        }
    }

    public function addOrder($uid, $data)
    {
        try {
            $address_id = $data['address_id'];
            $goods_id = $data['goods_id'];
            $sku_id = $data['sku_id'];
            $num = $data['num'];
            $remarks = $data['remarks'] ?? '';
            $store_id = $data['store_id'] ?? 0;

            $userModel = new Users();
            $userAddressModel = new UserAddress();
            $regionModel = new Region();
            $orderModel = new MallOrder();
            $orderGoodsModel = new MallOrderGoods();
            $goodsModel = new MallGoods();
            $goodsSkuModel = new MallGoodsSku();
            $goodsComboModel = new MallGoodsCombo();

            $u_info = $userModel->where([['id','=',$uid]])->find();
            if (empty($u_info)) {
                return res()->fail('用户不存在');
            }

            // 地址条件化（need_shipping）：先尝试取地址；纯虚拟/全虚拟礼包订单可免地址
            $address_id = $data['address_id'] ?? 0;
            $ua_info = null;
            if (!empty($address_id)) {
                $ua_info = $userAddressModel->where([['uid','=',$uid],['id','=',$address_id]])->find();
                if (empty($ua_info)) {
                    return res()->fail('收货地址不存在');
                }
            }
            $merge_order_no = createOrderSn();
            $identifier = randomString(8, 2);
            $username = $u_info['username'];
            $shipping_area = $ua_info ? substr((string)($ua_info['shipping_area'] ?? ''), (strlen((string)($ua_info['shipping_area'] ?? '')) - 6)) : '';//收货人地区

            $total = 0; //商品总金额
            $finish = 0; //商品总实付
            $orderList = []; // 订单信息 按店铺分组
            $result = self::handelOrderConfirmPage($shipping_area, $goods_id, $sku_id, $num);
            if ($result['code'] != 0) {
                return $result;
            }
            //计算购车总和
            $re_data = $result['data'];
            $total = add($total, $re_data['total']);
            $finish = add($finish, $re_data['finish']);
            $shopId = $re_data['shop_id'];
            $goodsInfo = $re_data['goods'];
            // 礼包判定（is_gift 驱动，历史 goods_type∈{2,3} 走垫片）
            $isGift = (int)($goodsInfo['is_gift'] ?? 0) === 1
                || in_array((int)($goodsInfo['goods_type'] ?? 0), [2, 3], true);
            if($isGift || $goodsInfo['type'] == 2){ //礼包/套餐商品，判断用户是否有权限购买
                //判断用户是否绑定推荐人
                $referral_id = (new UserRelation())->where([['uid','=',$uid]])->value('referral_id');
                if(empty($referral_id)){
                    return res()->fail('您当前购买的商品为特殊商品，需要先绑定您的邀请人才可以进行购买。', 1001);
                }
            }

            // 展开礼包子项并判定是否需要收货地址（need_shipping：含普通子项=1，纯虚拟=0）
            $comboDetail = [];
            if ($isGift) {
                $comboDetail = $goodsComboModel->getComboDetailList((int)$goods_id);
                if (empty($comboDetail)) {
                    // 无组合配置的历史单商品礼包：按含实物处理
                    $needShipping = true;
                } else {
                    $needShipping = false;
                    foreach ($comboDetail as $row) {
                        if ((int)($row['goods_type'] ?? 0) === 0) {
                            $needShipping = true;
                            break;
                        }
                    }
                }
            } else {
                $needShipping = (int)($goodsInfo['type'] ?? 0) !== 1; // 普通商品需物流；虚拟商品免
            }
            // 需要物流时才要求收货地址与地区
            if ($needShipping) {
                if (empty($ua_info)) {
                    return res()->fail('请选择收货地址');
                }
                $area_code_str = $regionModel->getAreaName($shipping_area);
                if (empty($area_code_str)) {
                    return res()->fail('收货地址不存在');
                }
            }

            $orderNum = count($goodsInfo);
            if (empty($orderNum)){
                return res()->fail('操作异常');
            }

            // 处理订单 & 明细
            $order_quantity = 0;
            $order_finish = 0;
            $order_total = 0;
            $postage = 0;
            $postage_type = 0;
            $pv = $goodsInfo['pv'];
            $quantity = $goodsInfo['num'];
            $goods_type = $goodsInfo['goods_type'];
            // 礼包(2)/算力礼包(3)下单限制：同一用户同一时间仅允许存在一单待付款礼包订单。
            // 覆盖两种待支付形态：未付款(status=0, paid_stage=0) 与 已付订金待尾款(status=0, paid_stage=1)；
            // 须取消当前待支付订单或完成支付后才能重新下单。
            if ($isGift) {
                $pendingGift = $orderModel
                    ->where('uid', $uid)
                    ->where(function ($query) {
                        $query->where('is_gift', 1)->whereOr('goods_type', 'in', [2, 3]);
                    })
                    ->where('status', 0)
                    ->where('status_cx', 0)
                    ->where('status_re', 0)
                    ->whereNull('del_time')
                    ->find();
                if ($pendingGift) {
                    return res()->fail('您有礼包订单待支付，请完成支付或取消后再下单');
                }
            }
            // 商品总价
            $goodsTotal = mul($goodsInfo['price'], $quantity);
            $orderGoodfinish = $goodsTotal;
            $orderGood = [
                'goods_id' => $goodsInfo['id'],
                'goods_name' => $goodsInfo['name'],
                'combo_id' => 0, // 父行（礼包壳/普通商品）combo_id=0
                'is_virtual' => (int)($goodsInfo['type'] ?? 0) === 1 ? 1 : 0,
                'goods_image' => $goodsInfo['image']['path'],
                'brand_id' => $goodsInfo['brand_id'],
                'sku_id' => $goodsInfo['sku_id'],
                'key' => $goodsInfo['key'],
                'key_name' => $goodsInfo['key_name'],
                'weight' => $goodsInfo['weight'],
                'bulk' => $goodsInfo['bulk'],
                'quantity' => $quantity,
                'price' => $goodsInfo['price'],
                'market_price' => $goodsInfo['market_price'],
                'cost_price' => $goodsInfo['cost_price'],
                'total' => $goodsTotal,
                'finish' => $orderGoodfinish,
                'pv' => $pv,
                'pv_value' => mul($quantity, $pv, 2),
                'create_time' => msectime(),
            ];
            // 累计订单商品数量
            $order_quantity = add($order_quantity, $quantity);
            // 累计订单商品总金额
            $order_total = add($order_total, $goodsTotal);
            // 累计订单总实付金额
            $order_finish = add($order_finish, $order_total);
            $order = [
                'uid' => $uid,
                'username' => $username,
                'order_sn' => createOrderSn(),
                'identifier' => $identifier,
                'shop_id' => $shopId,
                'merge_order_no' => $merge_order_no,
                'shipping_name' => $ua_info['shipping_name'] ?? '',
                'shipping_tel' => $ua_info['shipping_tel'] ?? '',
                'shipping_area' => $ua_info['shipping_area'] ?? '',
                'shipping_address' => $ua_info['shipping_address'] ?? '',
                'shipping_house' => $ua_info['shipping_house'] ?? '',
                'goods_type' => (int)($goodsInfo['type'] ?? 0), // 新订单只写 0/1（0普通/1虚拟），历史 2/3 只读
                'is_gift' => $isGift ? 1 : 0,          // 礼包独立标识
                'gift_id' => $isGift ? (int)$goods_id : 0, // 所购礼包ID
                'need_shipping' => $needShipping ? 1 : 0, // 是否需要收货地址/物流
                'store_id' => $store_id,
                'quantity' => $order_quantity,
                'total' => $order_total,
                'postage_type' => $postage_type, // 邮费方式 TODO
                'postage' => $postage, // 邮费 TODO
                'finish' => sub($order_finish, 0, 2), // 实付金额
                'remarks' => $remarks,
                'create_time' => msectime()
            ];
            // 礼包：分两笔支付，订金由确认页(confirm)计算并展示，提交订单时直接写入前端传回的订金金额（is_gift 驱动）
            $depositAmount = (float)($data['deposit_amount'] ?? 0);
            if ($isGift) {
                $orderFinish = (float)$order['finish'];
                // 容差比较：拒绝非法小数（如 0.001）与超总额订金
                if ($depositAmount < 0.01 || (float)sub($depositAmount, $orderFinish) > 0) {
                    return res()->fail('订金金额不合法');
                }
                $order['deposit_amount'] = $depositAmount;
                $order['balance_amount'] = (float)sub($orderFinish, $depositAmount, 2);
            } else {
                $order['deposit_amount'] = 0.00;
                $order['balance_amount'] = 0.00;
            }
            $order['paid_stage'] = 0;
            $orderList[] = $order;
            // 礼包：父行 + N 子行（子行用于对账/发货判定与兑换码关联，金额以父行/订单为准不重复计入）
            $orderGoodsRows = [$orderGood];
            if ($isGift && !empty($comboDetail)) {
                foreach ($comboDetail as $row) {
                    $childType = (int)($row['goods_type'] ?? 0);
                    $orderGoodsRows[] = [
                        'goods_id' => (int)$row['goods_id'],
                        'goods_name' => $row['goods_name'] ?? '',
                        'goods_image' => $row['image']['path'] ?? '',
                        'brand_id' => 0,
                        'sku_id' => (int)($row['sku_id'] ?? 0), // 绑定规格（多规格子商品）
                        'key' => null,
                        'key_name' => null,
                        'weight' => '0.00',
                        'bulk' => '0.00',
                        'quantity' => (int)mul($row['quantity'] ?? 1, $quantity, 0),
                        'price' => $row['price'],
                        'market_price' => $row['price'],
                        'cost_price' => 0,
                        'total' => 0,
                        'finish' => 0,
                        'pv' => 0,
                        'pv_value' => 0,
                        'combo_id' => (int)$goods_id,
                        'is_virtual' => $childType === 1 ? 1 : 0,
                        'create_time' => msectime(),
                    ];
                }
            }
            try {
                Db::transaction(function () use ($orderModel, $order, $orderGoodsRows, $orderGoodsModel, $goodsModel, $orderGood, $goodsSkuModel) {
                    $orderId = $orderModel->insertGetId($order);
                    if (!$orderId) {
                        throw new AppException('生成订单数据时失败');
                    }
                    foreach ($orderGoodsRows as $row) {
                        $row['order_id'] = $orderId;
                        $res = $orderGoodsModel->insert($row);
                        if (!$res) {
                            throw new AppException('生成订单商品或订单商品明细数据时失败');
                        }
                    }
                    //减库存加销量
                    $sale = $orderGood['quantity'];
                    $re = $goodsModel->where(['id'=>$orderGood['goods_id']])->save(['sale'=>Db::raw('sale+'.$sale)]);
                    if (!$re) {
                        throw new AppException('减库存加销量失败');
                    }
                    $re = $goodsSkuModel->where(['id'=>$orderGood['sku_id']])->save(['sale'=>Db::raw('sale+'.$sale),'store'=>Db::raw('store-'.$sale)]);
                    if (!$re) {
                        throw new AppException('sku减库存加销量失败');
                    }
                });
            } catch (\Throwable $exd) {
                Log::error('操作异常' . $exd);
                return res()->fail('操作异常');
            }
            $result = ['order_sn' => $merge_order_no,'identifier'=>$identifier, 'finish' => $finish, 'amount' => $total];
            $result['is_gift'] = $isGift ? 1 : 0;
            $result['gift_id'] = $order['gift_id'];
            $result['need_shipping'] = $order['need_shipping'];
            $result['deposit_amount'] = $order['deposit_amount'];
            $result['balance_amount'] = $order['balance_amount'];
            return res()->success($result, 'ok');
        } catch (\Exception $ex) {
            Log::error('操作异常' . $ex);
            return res()->fail('操作异常');
        }
    }

    /**
     * Notes:统计商城订单各个状态下的数量
     * 一次性统计【待付款、待发货、待收货、待评价、待退货(售后)】，由模型层单次聚合查询完成，
     * 不再按状态循环 COUNT（原实现为 4 次独立查询）。
     *
     * @param $uid
     * @return CHttpResponse
     *         wait_pay 待付款、wait_send 待发货、wait_take 待收货、wait_comment 待评价、
     *         wait_refund 进行中售后（售后申请表 mall_return_apply 中 status in (0,1,2,3) 的数量，
     *                    即待处理/待退货/待退款/退款中）
     */
    public static function getStatisticsOrderStatus($uid)
    {
        try {
            $MallOrderModel = new MallOrder();
            //0未付款 1已付款待审核 2已付款待发货 3已发货 4已收货
            //单次聚合查询完成全部统计（含售后待退货数量），替代原先按状态循环的 4 次 COUNT
            $data = $MallOrderModel->getStatisticsOrderStatus((int)$uid);
            return res()->success($data,'获取成功');
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * Notes:查询支付订单状态
     * @param $uid
     * @param $order_sn
     * @return CHttpResponse
     */
    public static function getOrderPayStatus($uid, $order_sn)
    {
        try {
            if(empty($uid) || empty($order_sn)){
                return res()->fail('无效操作');
            }
            $MallOrderModel = new MallOrder();
            $pay_time = $MallOrderModel->getOrderPayStatus($uid, $order_sn);
            $data = ['order_pay_status' => $pay_time > 0];
            return res()->success($data,'获取成功');
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * Notes: 用户取消订单
     * @param $uid
     * @param $order_id
     * @return CHttpResponse
     */
    public function orderCancel($uid,$order_id)
    {
        try {
            if(empty($uid) || empty($order_id)){
                return res()->fail('无效操作');
            }
            //查询订单是否存在
            $where = [
                ['uid', '=', $uid],
                ['id', '=', $order_id],
                ['status', 'in', [0, 1]],
                ['status_cx', '=', 0],
                ['status_re', 'in', [0, 3]]
            ];
            $o_info = $this->model->where($where)->find();
            if(empty($o_info)){
                return res()->fail('订单不存在');
            }
            // 礼包已付订金订单（status=0 但订金已付）：取消订单即原路退回订金（退款统一通过取消订单接口处理）
            if (GiftOrderHelper::isGiftOrder($o_info) && (int)($o_info['paid_stage'] ?? 0) === 1) {
                return $this->cancelGiftDepositOrder($o_info);
            }
            // 已付清礼包订单（paid_stage=2）：文档 2.1 规定礼包不支持售后，文档 4.2.3 商品礼包付清→待发货、算力礼包付清→已完成。
            // 礼包付清后不支持用户自助取消/退款，避免与"不支持售后"规则冲突，需联系平台客服处理。
            if (GiftOrderHelper::isGiftOrder($o_info) && (int)($o_info['paid_stage'] ?? 0) === 2) {
                return res()->fail('礼包订单已付清生效，不支持自助取消或退款，如需处理请联系平台客服');
            }

            $pay_Model = new PayRecord();
            $p_where = [
                ['from_table', '=', 'mall_order'],
                ['from_id', '=', $o_info['order_sn']],
                ['status', 'in', [0, 1]]
            ];
            $payList = $pay_Model->where($p_where)->select();
            $payList = !empty($payList) ? $payList->toArray() : [];

            $MallOrderGoodsModel = new MallOrderGoods();
            $MallGoodsSkuModel = new MallGoodsSku();
            try {
                Db::transaction(function () use ($o_info, $payList, $pay_Model, $p_where, $MallOrderGoodsModel, $order_id, $MallGoodsSkuModel) {
                    //修改订单状态
                    $data = [
                        'status_cx' => 1,
                        'cancel_time' => msectime()
                    ];
                    $re = $o_info->save($data);
                    if(!$re) {
                        throw new AppException('取消订单操作失败');
                    }
                    if(!empty($payList)) {
                        $data = [
                            'about' => '用户已取消订单',
                            'status' => 3
                        ];
                        $re = $pay_Model->where($p_where)->save($data);
                        if(!$re) {
                            throw new AppException('取消订单更新支付记录失败');
                        }
                    }
                    //退回所扣的库存
                    //获取订单下的商品列表
                    $goodsList = $MallOrderGoodsModel->getOrderGoodsList($order_id);
                    if (!empty($goodsList)) {
                        foreach ($goodsList as $good) {
                            //退回商品所扣的库存
                            $re = $MallGoodsSkuModel->changeStore($good['sku_id'], $good['quantity'], 1);
                            if (!$re) {
                                throw new AppException('取消订单更新商品库存失败');
                            }
                        }
                    }
                });
            } catch (\Throwable $exception) {
                setErrLog('取消订单操作异常', $exception);
                return res()->fail('取消订单失败，请联系售后');
            }

            return res()->success(null,'订单取消成功');
        }catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * Notes: 取消礼包已付订金订单：原路退回订金（退款统一通过取消订单接口处理）
     * 前置校验由 orderCancel 的查询条件（uid/status in [0,1]/status_cx=0/status_re=0）与
     * 礼包分支（goods_type in [2,3] 且 paid_stage=1）完成，此处仅做售后申请拦截与退款
     * 扫码支付（payment=106）无法原路退回，转为自动生成「仅退款」工单，由后台人工打款
     * @param $o_info 订单模型对象
     * @return CHttpResponse
     */
    private function cancelGiftDepositOrder($o_info)
    {
        try {
            // 存在进行中的售后申请则走售后流程（0待处理/1待退货/2待退款/3退款中 均为进行中）
            $hasApply = (new \app\common\model\mall\MallReturnApply())
                ->where(['order_id' => $o_info['id'], 'status' => [0, 1, 2, 3]])
                ->find();
            if ($hasApply) {
                return res()->fail('订单存在售后申请，请通过售后流程处理');
            }
            // 扫码支付：无法原路退回，生成人工退款工单
            if ($this->isScanPayOrder($o_info)) {
                return $this->createManualRefundApply($o_info);
            }
            // 原路退回订金（余额/外部支付自动路由；成功后回调 ShopBusiness::refund 已复位订单状态）
            $payService = new \app\common\service\pay\PayService();
            $refundResult = $payService->refund($o_info['merge_order_no'] ?: $o_info['order_sn'], 1);
            // 注意：PayService::refund 在业务锁被占用时返回的是 success('订单有交易进行中')，
            // 需显式拦截，避免"假退款"（钱未退却标记已退款）
            if ($refundResult->isFail()
                || str_contains((string)$refundResult->getMsg(), '进行中')
                || str_contains((string)$refundResult->getMsg(), '处理中')) {
                setErrLog('取消订单原路退回订金失败 order_id:' . $o_info['id'] . ' msg:' . $refundResult->getMsg());
                return res()->fail($refundResult->getMsg() ?: '退款处理失败，请稍后重试');
            }
            // 退订金最终态对齐文档 4.3 / 六：订单保持 status=0、paid_stage=1（订金已付）不变，
            // 仅置 status_cx=1（用户取消）。注意 PayService::refund 内部 ShopBusiness::refund
            // 会把订单误置为 status=5、paid_stage=0，此处显式覆盖回"用户取消"语义，
            // 避免"已取消但显示已完成"的状态漂移。订金 pay_record 已由退款流程置为已退款(4)。
            try {
                $this->model->where('id', $o_info['id'])->update([
                    'status'      => 0,
                    'paid_stage'  => 1,
                    'status_cx'   => 1,
                    'status_re'   => 0,
                    'cancel_time' => msectime(),
                ]);
            } catch (\Exception $ex) {
                // 退款已受理，标记失败不影响退款结果，仅记录日志避免误报"操作异常"
                setErrLog('取消订单退订金成功但标记取消态失败 order_id:' . $o_info['id'], $ex);
            }
            // 记录操作日志
            Log::info(sprintf('取消订单原路退回订金成功 uid:%s order_id:%s order_sn:%s 订金:%s',
                $o_info['uid'], $o_info['id'], $o_info['order_sn'], $o_info['deposit_amount']));
            return res()->success(null, '订单已取消，订金将原路退回');
        } catch (\Exception $ex) {
            setErrLog('取消订单原路退回订金异常 order_id:' . $o_info['id'], $ex);
            return res()->fail('操作异常');
        }
    }

    /**
     * Notes: 判断订单是否为扫码支付（payment=106，无法通过接口原路退回）
     * 组合支付场景下只要含任意一条扫码支付记录即判定为是，避免部分资金无法原路退回。
     * @param $o_info 订单模型对象
     * @return bool
     */
    private function isScanPayOrder($o_info): bool
    {
        try {
            $payRecordService = new \app\common\service\pay\PayRecordService();
            // 取号规则与原路退款保持一致：优先合并订单号，为空回退订单号
            $payList = $payRecordService->getOrderPayList($o_info['merge_order_no'] ?: $o_info['order_sn']);
            if (empty($payList) || $payList->isEmpty()) {
                return false;
            }
            foreach ($payList as $record) {
                if ((int)$record['payment'] === self::PAYMENT_SCAN_WECHAT) {
                    return true;
                }
            }
        } catch (\Exception $ex) {
            setErrLog('判断扫码支付失败 order_id:' . $o_info['id'], $ex);
        }
        return false;
    }

    /**
     * Notes: 扫码支付订单取消：自动创建「仅退款」人工退款工单
     * 全程不调用任何支付接口，仅落售后工单与订单退款中标记，由后台审核后人工打款。
     * @param $o_info 订单模型对象
     * @return CHttpResponse
     */
    private function createManualRefundApply($o_info)
    {
        $depositAmount = $o_info['deposit_amount'] ?: 0;
        try {
            $applyId = 0;
            Db::transaction(function () use ($o_info, $depositAmount, &$applyId) {
                $now = msectime();
                $applyData = [
                    'uid'              => $o_info['uid'],
                    'username'         => $o_info['username'] ?: '',
                    'order_id'         => $o_info['id'],
                    'order_sn'         => $o_info['order_sn'],
                    'shop_id'          => (int)($o_info['shop_id'] ?? 0),
                    'return_type'      => 1, // 仅退款（扫码支付无需退货物流）
                    'return_amount'    => $depositAmount,
                    'return_reason'    => '用户取消订单-扫码支付需人工退款',
                    'return_desc'      => sprintf(
                        '用户取消礼包订单自动生成：支付方式为扫码支付，无法原路退回，需人工打款；订金金额：%s 元',
                        $depositAmount
                    ),
                    'is_manual_refund' => 1,
                    'status'           => 0, // 待处理，等后台审核
                    'create_time'      => $now,
                    'update_time'      => $now,
                ];
                $applyId = (new \app\common\model\mall\MallReturnApply())->insertGetId($applyData);
                if (!$applyId) {
                    throw new AppException('创建退款申请失败');
                }

                // 写入售后商品明细，使工单与订单商品关联（后台详情/退款/奖金回滚均依赖该表）
                // 字段口径与用户主动申请售后保持一致（app\api\service\mall\ReturnService::create）
                $orderGoodsList = (new MallOrderGoods())->getOrderGoodsList($o_info['id']);
                if (empty($orderGoodsList)) {
                    throw new AppException('订单商品不存在，无法生成退款工单');
                }
                foreach ($orderGoodsList as $orderGoods) {
                    // 商品图片在模型中可能是数组（含 path），入库为 varchar 需取路径
                    $goodsImage = $orderGoods['goods_image'] ?? '';
                    if (is_array($goodsImage)) {
                        $goodsImage = $goodsImage['path'] ?? '';
                    }
                    $returnQuantity = (int)($orderGoods['quantity'] ?? 0);
                    $returnGoodsData = [
                        'return_id'       => $applyId,
                        'order_goods_id'  => $orderGoods['id'],
                        'goods_id'        => $orderGoods['goods_id'] ?? 0,
                        'goods_name'      => $orderGoods['goods_name'] ?? '',
                        'goods_image'     => $goodsImage,
                        'goods_sku_id'    => (int)($orderGoods['sku_id'] ?? 0),
                        // 优先展示中文规格名，缺失时回退规格键名
                        'sku_attr'        => $orderGoods['key_name'] ?: ($orderGoods['key'] ?? ''),
                        'return_quantity' => $returnQuantity,
                        'unit_price'      => $orderGoods['price'] ?? 0,
                        // 实付单价 × 数量；注意工单退款金额(return_amount)为礼包订金，可能小于此处商品金额
                        'total_price'     => ($orderGoods['finish'] ?? 0) * $returnQuantity,
                        'create_time'     => $now,
                        'update_time'     => $now,
                    ];
                    $res = (new \app\common\model\mall\MallReturnGoods())->insert($returnGoodsData);
                    if (!$res) {
                        throw new AppException('创建退款商品记录失败');
                    }
                }

                // 订单置为退款中：orderCancel 前置要求 status_re=0，标记后可防止用户重复发起取消
                $this->model->where('id', $o_info['id'])->update(['status_re' => 1, 'update_time' => $now]);
            });
            Log::info(sprintf('扫码支付取消订单已生成人工退款工单 uid:%s order_id:%s return_apply_id:%s 订金:%s',
                $o_info['uid'], $o_info['id'], $applyId, $depositAmount));
            return res()->success(null, '订单取消申请已提交，请等待平台处理退款');
        } catch (\Throwable $ex) {
            setErrLog('扫码支付取消订单生成退款工单异常 order_id:' . $o_info['id'], $ex);
            return res()->fail('操作异常');
        }
    }

    /**
     * Notes: 用户确认收货
     * @param $uid
     * @param $order_id
     * @return CHttpResponse
     */
    public function orderTake($uid, $order_id)
    {
        try {
            if(empty($uid) || empty($order_id)){
                return res()->fail('无效操作');
            }
            //查询订单是否存在
            $where = [
                ['uid', '=', $uid],
                ['id', '=', $order_id],
                ['status', '=', 3],
                ['status_cx', '=', 0],
                ['status_re', '=', 0]
            ];
            $o_info = $this->model->where($where)->find();
            if(empty($o_info)){
                return res()->fail('订单不存在');
            }

            // 校验是否全部发货完毕（已发货+已退款 < 总数量则拦截）
            $shipped = $o_info['ship_quantity'] + $o_info['refund_quantity'];
            if ($shipped < $o_info['quantity']) {
                return res()->fail('订单尚有包裹未发货，暂不能确认收货');
            }

            $data = [
                'status' => 4,
                'rec_time' => msectime()
            ];
            $re = $o_info->save($data);
            if(!$re) {
                return res()->fail('订单确认收货失败');
            }

            // 普通商品签收后回填奖金入账锁定日期（商品礼包与算力礼包奖金为即时入账，无需处理）
            // 礼包订单（is_gift，含历史 2/3）与虚拟商品（type=1）奖金即时入账，无需回填锁定日期
            if (!(GiftOrderHelper::isGiftOrder($o_info) || (int)($o_info['goods_type'] ?? 0) === 1)) {
                (new \app\queue\redis\bonus\CheckBonus())->onOrderSigned($order_id, (int)$o_info['rec_time']);
            }

            return res()->success(null,'操作成功');
        }catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * Notes: 删除订单
     * @param $uid
     * @param $order_id
     * @return CHttpResponse
     */
    public function orderDelete($uid, $order_id)
    {
        try {
            if(empty($uid) || empty($order_id)){
                return res()->fail('无效操作');
            }
            //查询订单是否存在
            $where = [
                ['uid', '=', $uid],
                ['id', '=', $order_id],
                ['status_cx', '>', 0]
            ];
            $o_info = $this->model->where($where)->find();
            if(empty($o_info)){
                return res()->fail('订单不存在');
            }

            $data = [
                'del_time' => msectime()
            ];
            $re = $o_info->save($data);
            if(!$re) {
                return res()->fail('订单删除失败');
            }

            return res()->success(null,'操作成功');
        }catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * Notes: 修改收货地址（未发货前可修改）
     * @param $uid
     * @param $data
     * @return CHttpResponse
     */
    public function editAddress($uid, $data)
    {
        try {
            if (empty($uid) || empty($data['order_id'])) {
                return res()->fail('无效操作');
            }
            // 校验收货信息必填
            if (empty($data['shipping_name']) || empty($data['shipping_tel'])
                || empty($data['shipping_area']) || empty($data['shipping_address'])) {
                return res()->fail('收货人、电话、地区、详细地址均不能为空');
            }
            if (!preg_match('/^1[3-9]\d{9}$/', $data['shipping_tel'])) {
                return res()->fail('请输入正确的收货人手机号');
            }

            // 查询订单（校验归属人、未发货前）
            $where = [
                ['uid', '=', $uid],
                ['id', '=', $data['order_id']],
            ];
            $o_info = $this->model->where($where)->find();
            if (empty($o_info)) {
                return res()->fail('订单不存在');
            }
            // 未发货前：取消态/退款态不允许，已发货(status>=3)不允许
            if ($o_info['status_cx'] > 0 || $o_info['status_re'] > 0 || $o_info['status'] >= 3) {
                return res()->fail('订单已发货或已取消/退款，无法修改收货地址');
            }

            // 校验地区编码合法性
            $regionModel = new Region();
            $areaInfo = $regionModel->where(['area_code' => $data['shipping_area']])->find();
            if (empty($areaInfo)) {
                return res()->fail('收货地区有误');
            }

            $save = [
                'shipping_name'   => $data['shipping_name'],
                'shipping_tel'    => $data['shipping_tel'],
                'shipping_area'   => $data['shipping_area'],
                'shipping_address'=> $data['shipping_address'],
                'shipping_house'  => $data['shipping_house'] ?? '',
                'update_time'     => msectime(),
            ];
            $re = $o_info->save($save);
            if (!$re) {
                return res()->fail('修改收货地址失败');
            }
            return res()->success(null, '修改成功');
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }
}