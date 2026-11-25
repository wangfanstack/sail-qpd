<?php


namespace app\api\service;

use app\api\model\mall\MallOrder;
use app\api\model\mall\MallOrderGoods;
use app\api\model\mall\MallShipOrder;
use app\api\model\pay\PayPayment;
use app\api\model\pay\PayRecord;
use app\api\model\Region;
use app\api\model\Stores;
use app\api\model\user\UserSignQualification;
use app\api\model\user\UserSignRecords;
use app\api\model\Users;
use app\common\service\CHttpResponse;

class StoresService
{
    /**
     * 门店模型
     * 显式声明属性：PHP 8.2+ 对未声明属性赋值会触发 Deprecated，
     * error_reporting=E_ALL 时会被转成 ErrorException 导致接口 500。
     * @var Stores
     */
    protected $model;

    public function __construct()
    {
        $this->model = new Stores();
    }

    public function getList(){
        $where[] = ['active', '=', 1];
        $list = $this->model->where($where)->column('store_name,id');
        $result['list'] = $list;
        return res()->success($result);
    }

    public function addStore($uid, $data)
    {
        $user_model = new Users();
        $u_info = $user_model->find($uid);
        if (!$u_info) {
            return res()->fail('登录用户信息有误');
        }
        $usModel = new Stores();
        $info = $usModel->where('uid', $uid)->find();
        if ($info) {
            if ($info['active'] >= 0) {
                return res()->fail('您已提交申请，请勿重复提交');
            }
        }
        $data['uid'] = $uid;
        $data['username'] = $u_info['username'];
        if ($info) { //重新申请
            $data['active'] = 0;
            $re = $this->model->where('uid', $uid)->save($data);
        } else {
            $re = $this->model->insertAuto($data);
        }
        if (!$re) {
            return res()->fail('申请门店失败');
        }
        return res()->success(null, '申请门店成功');
    }

    public function getInfo(int $uid){
        $where = [
            ['uid', '=', $uid],
        ];
        $activeArr = arrConfig()->getParam('store_active');
        $info = $this->model->where($where)->field('id,store_name,contact_name,contact_mobile,address,sign_quota,active')->find();
        $result = [
            'totalMembers' => 0, //会员数
            'todaySigned' => 0, //今日签到数
            'currentMemberSign' => 0, //当前已用名额
            'totalMemberSign' => 0, //总签到名额
            'info' => null
        ];
        if($info) {
            $info['active_name'] = $activeArr[$info['active']];
            $result['info'] = $info;
            $result['totalMembers'] = (new Users())->where('store_id', $info['id'])->count();
            $result['todaySigned'] = (new UserSignRecords())->where('store_id', $info['id'])->where('sign_date',date('Y-m-d'))->count();
            $result['currentMemberSign'] = (new UserSignQualification())->getStoreSignNum($info['id']);
            $result['totalMemberSign'] = $info['sign_quota'];
        }
        return res()->success($result);
    }

    public function getMembers($uid, $args)
    {
        $keyword = $args['keyword'];
        $page = $args['page'];
        $limit = $args['limit'];
        $store_id = $this->model->where('uid', $uid)->value('id');
        $uModel = new Users();
        $where = [
            ['u.store_id', '=', $store_id],
        ];
        if(!empty($keyword)){
            $where[] = ['u.username|u.mobile', '=', $keyword];
        }
        $list = $uModel->alias('u')->join(['user_sign_qualification'=>'us'], 'us.uid = u.id','left')
            ->field('u.username,u.mobile,u.head_img,u.nick_name,u.level,u.level_v,us.start_date,us.end_date,IFNULL(`us`.`sign_times`, 0) as sign_times')
            ->where($where)->order('uid asc')
            ->page($page, $limit)->select();
        foreach ($list as &$item){
            $level = max($item['level'], $item['level_v']);
            $userLevel = arrConfig()->getParam('user_level');
            $item['level_name'] = $userLevel[$level];
            $item['mobile'] = hideStr($item['mobile'] ?? '');
            if($item['start_date']) {
                $start = new \DateTime($item['start_date']);
                $end = new \DateTime($item['end_date']);
                $interval = $start->diff($end);
                $item['max_sign_times'] = $interval->days + 1;
            }else{
                $item['max_sign_times'] = 0;
            }
        }
        return res()->success($list);
    }

    //查询门店会员订单

    /**
     * @param $uid /当前登录用户
     * @param $keyword /会员编号|手机号
     * @param int $status /状态（-1所有，0未使用，1已使用）
     * @param int $page
     * @param int $limit
     * @return CHttpResponse
     */
    public function orderList($uid, $keyword, int $status = -1, int $page = 1, int $limit = 20){
        try {
            if (!in_array($status, [-1, 0, 1])) {
                return res()->fail('参数有误');
            }
            $store_id = $this->model->where('uid', $uid)->value('id');
            $OrderModel = new MallOrder();
            $order = 'o.create_time desc';
            $order_list = $OrderModel->getOrderLists($store_id, $keyword, $status, $page, $limit,$order);
            if (!empty($order_list)) {
                $cancel_time = sysConfig('shop', 'cancel_time');
                $MallOrderGoodsModel = new MallOrderGoods();
                $MallShipOrderModel = new MallShipOrder();
                $PayRecordModel = new PayRecord();
                $statusArr = arrConfig()->getParam('order_status');
                $usedArr = arrConfig()->getParam('order_used_status');
                foreach ($order_list as $key => $item) {
                    $item['status_name'] = $statusArr[$item['status']] ?? '';
                    $item['used_name'] = $usedArr[$item['used']] ?? '';
                    $item['used_time'] = formatTime($item['used_time']);
                    if ($item['is_comment'] == 1) {
                        $item['status_name'] = '已完成';
                    }
                    $item['ship_status'] = 0;
                    if ($item['status'] == 2) {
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
                    }
                    $orderGoods = $MallOrderGoodsModel->getOrderGoodsList($item['id']);
                    $pv_v = 0;
                    if (!empty($orderGoods)) {
                        foreach ($orderGoods as $orderGood) {
                            $pv_v = add($pv_v,$orderGood['pv_value']);
                        }
                    }
                    $item['pv_v'] = $pv_v;
                    $item['orderGoods'] = $orderGoods;
                    $create_time = strtotime($item['create_time']);
                    $item['expire_time'] = $create_time * 1000 + ($cancel_time * 60000);
                    //查询付款信息
                    //查询最新一条支付记录
                    $new_pay_info = $PayRecordModel->orderNewPayRecord($item['id'],$item['merge_order_no'], $item['order_sn']);
                    $item['pay_status'] = $new_pay_info['status'] ?? 0;
                    $item['pay_time'] = formatTime($item['pay_time']);
                    $item['mobile'] = hideStr($item['mobile'] ?? '');
                    $order_list[$key] = $item;
                }
            }
            return res()->success($order_list,'获取成功');
        } catch (\Exception $ex){
            setErrLog('查询门店会员订单',$ex);
            return res()->fail('操作异常');
        }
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
            //获取门店id
            $store_id = (new Stores())->where('uid', $uid)->value('id');
            $MallOrderModel = new MallOrder();
            $info = $MallOrderModel->getOrderInfo2($store_id, $order_id);
            if (empty($info)) {
                return res()->fail('订单不存在');
            }
            $statusArr = arrConfig()->getParam('order_status');
            $usedArr = arrConfig()->getParam('order_used_status');

            $info['status_name'] = $statusArr[$info['status']] ?? '';
            $info['used_name'] = $usedArr[$info['used']] ?? '';
            $info['used_time'] = formatTime($info['used_time']);
            if ($info['status_cx'] > 0) {
                $info['status_name'] = '已取消';
            }
            if ($info['status_re'] == 1) {
                $info['status_name'] = '退款中';
            }elseif ($info['status_re'] == 2) {
                $info['status_name'] = '已退款';
            }elseif ($info['status_re'] ==  3) {
                $info['status_name'] = '退款失败';
            }
            if ($info['is_comment'] == 1) {
                $info['status_name'] = '已完成';
            }
            // 支付记录：一次查询该订单全部支付记录（任意状态，倒序），供 payment_name 拼接与 pay_info 多支付记录展示
            $paymentTypeModel = new PayPayment();
            $paymentType = $paymentTypeModel->getPaymentType('',['sort' => 'asc'], 0);
            $PayRecordModel = new PayRecord();
            $payList = $PayRecordModel->getOrderPayment($info['id'],$info['merge_order_no'], $info['order_sn'], 'mall_order');

            $info['payment_name'] = '';
            $info['is_more'] = 0;   //是否组合支付
            $paidCount = 0;
            $payInfoList = [];
            foreach ($payList as $it) {
                // 每条支付记录补充支付方式名称
                $it['payment_name'] = $paymentType[$it['payment']] ?? '';
                // 支付状态【0待支付、1待审核、2已支付、3取消支付、4已退款、5审核失败】：非待支付才解码 payment_info
                if ((int)$it['status'] !== 0 && !empty($it['payment_info'])) {
                    $paymentInfo = json_decode($it['payment_info'], true);
                    if (is_array($paymentInfo)) {
                        if (isset($paymentInfo['voucher'])) {
                            $paymentInfo['voucher'] = getFilesAttr($paymentInfo['voucher']);
                        }
                        $it['payment_info'] = $paymentInfo;
                    }
                }
                // 已支付记录参与支付方式拼接
                if (in_array((int)$it['status'], [1, 2], true)) {
                    if ($paidCount > 0) {
                        $info['is_more'] = 1;
                        $info['payment_name'] .= ' + ';
                    }
                    $info['payment_name'] .= $it['payment_name'];
                    $paidCount++;
                }
                $payInfoList[] = $it;
            }
            $info['pay_info'] = $payInfoList;

            $cancelTime = sysConfig('shop', 'cancel_time');
            $create_time = strtotime($info['create_time']);
            $info['system_cancel_time'] = $cancelTime;
            $info['re_create_time'] = $create_time;
            $info['re_now_time'] = msectime();
            $info['re_cancel_time'] = $create_time * 1000 + $cancelTime * 60000;

            $info['cancel_time'] = formatTime($info['cancel_time']);
            $info['pay_time'] = formatTime($info['pay_time']);
            $info['ship_time'] = formatTime($info['ship_time']);
            $info['rec_time'] = formatTime($info['rec_time']);
            $RegionModel = new Region();
            $info['shipping_area'] = $RegionModel->getAreaNameStr($info['shipping_area']);
            $info['ship_status'] = 0;
            if ($info['status'] == 2) {
                $MallShipOrderModel = new MallShipOrder();
                $express = $MallShipOrderModel->getExpressInfo($order_id);
                $express_num = count($express);      //获取快递数量
                $express_quantity = array_sum(array_column($express,'quantity'));    //获取已发货快递的商品数量
                if ($express_num > 1) {
                    $info['ship_status'] = 1;
                } else {
                    if ($info['quantity'] == $express_quantity) {               //单独发一个快递时，判断发货数量是否等于购买数量
                        $info['ship_status'] = 0;                               //多包裹状态标识
                    } else {
                        $info['ship_status'] = 1;
                    }
                }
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

            $info['order_goods'] = $orderGoods;
            return res()->success($info,'获取成功');
        }catch (\Exception $ex) {
            setErrLog('门店会员订单明细', $ex);
            return res()->fail('操作异常');
        }
    }

    public function useOrder($uid, $order_id)
    {
        //获取门店id
        $store_id = (new Stores())->where('uid', $uid)->value('id');
        $MallOrderModel = new MallOrder();
        //获取订单信息
        $where = [
            ['id', '=', $order_id],
            ['store_id', '=', $store_id]
        ];
        $order_info = $MallOrderModel->where($where)->find();   //查看当前订单号对应订单是否存在
        if(!$order_info){
            setErrLog($MallOrderModel->getLastSql());
            return res()->fail( '订单不存在'); //操作异常
        }
        if($order_info->used !== 0 || $order_info->status < 2 || !\app\common\service\mall\GiftOrderHelper::isGiftOrder($order_info)){
            setErrLog('不符合条件操作_'.$uid.'_'.$order_id);
            return res()->fail( '操作失败'); //操作
        }
        $order_info->used = 1;
        $order_info->used_time = msectime();
        $res = $order_info->save();
        if(!$res){
            return res()->fail( '操作使用失败'); //操作异常
        }
        return res()->success([], '操作使用成功');
    }

    //获取签到记录
    public function getSignRecords($uid, $keyword, $page, $limit)
    {
        //签到记录
        $store_id = $this->model->where('uid', $uid)->value('id');
        $rModel = new UserSignRecords();
        $where[] = ['us.store_id','=',$store_id];
        if($keyword){
            $where[] = ['u.username|u.mobile','=',$keyword];
        }
        $list = $rModel->alias('us')->join(['users'=>'u'], 'us.uid = u.id')->where($where)
            ->field('us.id,us.uid,u.username,u.nick_name,u.head_img,u.mobile,us.sign_date,us.sign_time')->page($page, $limit)->order('us.id desc')->select();
        foreach ($list as &$item){
            $item['sign_time'] = substr((string)($item['sign_time'] ?? ''), 11);
            $item['mobile'] = hideStr($item['mobile'] ?? '');
        }
        return res()->success($list);
    }
}