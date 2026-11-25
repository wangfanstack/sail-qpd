<?php

namespace app\admin\service\mall;

use app\admin\model\mall\MallArea;
use app\admin\model\mall\MallExpress;
use app\admin\model\mall\MallExpressInfo;
use app\admin\model\mall\MallGoodsSku;
use app\admin\model\mall\MallGoodsStore;
use app\admin\model\mall\MallOrder;
use app\admin\model\mall\MallOrderGoods;
use app\admin\model\mall\MallShipOrder;
use app\admin\model\pay\PayPayment;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;
use app\common\exceptions\AppException;
use app\admin\model\mall\MallShip;
use app\admin\model\mall\MallShipInfo;
use app\admin\model\pay\PayRecord;
use app\admin\model\Region;
use app\common\model\course\CourseOrder;
use app\common\service\KdniaoService;
use app\common\utils\Excel;
use support\Log;
use think\facade\Db;
use think\helper\Str;

class OrderService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new MallOrder();
        $this->model->relationSearch = true;
    }

    /**
     * 重写获取列表
     * @param $data
     * @return \app\common\service\CHttpResponse
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function getList($data)
    {
        $tab = $data['tab'] ?? 0;
        $excludeFields = [];
        //排除status字段，需要手动拼接
        $excludeFields[] = 'status';
        // 搜索条件字段白名单兜底：只允许列表声明的可搜索字段参与过滤，
        // 避免通过 filter/op 注入任意列或运算符（礼包筛选项 is_gift/need_shipping/paid_stage 一并纳入）
        $data = $this->sanitizeListFilters($data);
        list($page, $limit, $where) = $this->model->buildTableParames($data, $excludeFields);
        $table_name = Str::snake($this->model->getName());
        //筛选标签（下标 = tab 序号，**不是**订单 status 值）：{"0": "全部", "1": "待付款", "2": "待审核", "3": "待发货", "4": "部分发货", "5": "待收货", "6": "已收货", "7": "已取消", "8": "已删除"}
        //注：订单真实 status 枚举见 MallOrder 模型（0未付款 1已付款待审核 2已付款待发货 3已发货 4已收货 5已完成）。
        //    「部分发货」并非存储状态值，而是 tab4 的派生口径（status=3 且仍有未发商品）；发货后无论部分/全部，
        //    status 均置为 3。按钮显隐请以行级 has_unshipped 为准。
        $unshippedFilter = '';   // ''=不按发货进度筛选 / 'has'=行级仍有未发 / 'none'=行级已发完
        switch ($tab) {
            case 1:
                $where[] = [$table_name.'.status', '=', 0];
                $where[] = [$table_name.'.status_cx', '=', 0];
                break;
            case 2:
                $where[] = [$table_name.'.status', '=', 1];
                $where[] = [$table_name.'.status_cx', '=', 0];
                break;
            case 3:
                $where[] = [$table_name.'.status', '=', 2];
                $where[] = [$table_name.'.status_cx', '=', 0];
                $where[] = [$table_name.'.status_re', '=', 0];
                break;
            case 4:
                $where[] = [$table_name.'.status', '=', 3];
                $where[] = [$table_name.'.status_cx', '=', 0];
                $where[] = [$table_name.'.status_re', '=', 0];
                $where[] = [$table_name.'.ship_quantity', '>', 0];
                // 行级仍有未发商品 → 部分发货。
                // 礼包/组合订单的订单级 quantity 只统计「礼包份数」，而 ship_quantity 按子行件数累加后被
                // LEAST(..., quantity) 截断、很快触顶，故不能再按 whereColumn('quantity','>','ship_quantity') 判定，
                // 否则「仍有未发子项」的礼包订单不会出现在「部分发货」tab。详见 buildShippableRemainingExistsSql()
                $unshippedFilter = 'has';
                break;
            case 5:
                $where[] = [$table_name.'.status', '=', 3];
                $where[] = [$table_name.'.status_cx', '=', 0];
                $where[] = [$table_name.'.status_re', '=', 0];
                // 行级已发完 → 待收货（与 tab4 互斥且互补，同样改用行级口径）
                $unshippedFilter = 'none';
                break;
            case 6:
                $where[] = [$table_name.'.status', 'in', [4,5]]; //4已收货，5已完成
                $where[] = [$table_name.'.status_re', '=', 0];
                $where[] = [$table_name.'.status_cx', '=', 0];
                break;
            case 7:
                $where[] = [$table_name.'.status_cx', '>', 0];
                break;
            case 8:
                $where[] = [$table_name.'.del_time', '>', 0];
                break;
            default:
                //{"0": "待付款", "1": "待审核", "2": "待发货", "3": "已发货", "4": "已收货", "5": "退款中", "6": "已退款", "7": "退款失败", "8": "已取消", "9": "已完成", "10": "审核失败"}
                $filter = json_decode($data['filter'] ?? '', true);
                $status = $filter['status'] ?? '';
                switch ($status) {
                    case 0:     //待付款
                        $where[] = [$table_name.'.status', '=', 0];
                        $where[] = [$table_name.'.status_cx', '=', 0];
                        break;
                    case 1:     //待审核
                        $where[] = [$table_name.'.status', '=', 1];
                        $where[] = [$table_name.'.status_re', '=', 0];
                        $where[] = [$table_name.'.status_cx', '=', 0];
                        break;
                    case 2:     //待发货
                        $where[] = [$table_name.'.status', '=', 2];
                        $where[] = [$table_name.'.status_re', '=', 0];
                        $where[] = [$table_name.'.status_cx', '=', 0];
                        break;
                    case 3:    //已发货
                        $where[] = [$table_name.'.status', '=', 3];
                        $where[] = [$table_name.'.status_re', '=', 0];
                        $where[] = [$table_name.'.status_cx', '=', 0];
                        break;
                    case 4:     //已收货
                        $where[] = [$table_name.'.status', '=', 4];
                        $where[] = [$table_name.'.status_re', '=', 0];
                        $where[] = [$table_name.'.status_cx', '=', 0];
                        break;
                    case 5:     //退款中
                        $where[] = [$table_name.'.status_re', '=', 1];
                        $where[] = [$table_name.'.status_cx', '=', 0];
                        break;
                    case 6:     //退款成功
                        $where[] = [$table_name.'.status_re', '=', 2];
                        $where[] = [$table_name.'.status_cx', '=', 0];
                        break;
                    case 7:     //拒绝退款
                        $where[] = [$table_name.'.status_re', '=', 3];
                        $where[] = [$table_name.'.status_cx', '=', 0];
                        break;
                    case 8:     //已取消
                        $where[] = [$table_name.'.status_cx', '>', 0];
                        break;
                    case 9:     //已完成
                        $where[] = [$table_name.'.status', 'in', 5]; //5已完成
                        $where[] = [$table_name.'.status_re', '=', 0];
                        $where[] = [$table_name.'.status_cx', '=', 0];
                        break;
                    case 10:     //已完成
                        $where[] = [$table_name.'.status', 'in', 0]; //5已完成
                        $where[] = [$table_name.'.status_re', '=', 0];
                        $where[] = [$table_name.'.status_cx', '=', 0];
                        break;
                    default:
                        $where[] = [$table_name.'.status', 'in', [0, 1, 2, 3, 4, 5]];
                        break;
                }
                break;
        }
        $areaArr = (new MallArea())->column('area_name','area_code');
        if($areaArr){
            $areaArr['shop'] = '商城';
        }
        $statusArr = arrConfig()->getParam('order_status');
        $usedArr = arrConfig()->getParam('order_used_status');
        $goodsTypeArr = arrConfig()->getParam('goods_type');
        $listModel = $this->model->withJoin(['user','storeInfo'])->where($where)->order(['create_time'=>'desc']);
        if($unshippedFilter != ''){
            // 行级口径筛选「是否仍有未发商品」：tab4=仍有(部分发货)、tab5=已发完(待收货)，二者互斥且互补
            $existsSql = 'EXISTS (' . $this->buildShippableRemainingExistsSql($table_name) . ')';
            $listModel = $listModel->whereRaw(($unshippedFilter === 'none' ? 'NOT ' : '') . $existsSql);
        }
        $result = $listModel->paginate($limit)
            ->each(function ($item) use ($statusArr, $usedArr, $goodsTypeArr, $areaArr){
                /** @var MallOrder $item */
                $item['de_money'] = $item['de_coupon']+$item['de_points']+$item['de_reduce'];
                //$item['shop_name'] = $shopArr[$item['shop_id']] ?? '';
                $item['ship_remaining'] = sub(sub($item['quantity'] , $item['ship_quantity'],0) , $item['refund_quantity'],0);
                // 展示态映射（已完成 5→9；取消/退款态优先）
                $item['status'] = $this->mapOrderDisplayStatus($item);
                $item['status_name'] = $statusArr[$item['status']] ?? '';
                $item['used_name'] = $usedArr[$item['used']] ?? '';
                // 礼包独立标识优先展示（is_gift=1 显示「礼包」，配置已收敛 {0,1}）
                $item['goods_type_name'] = (int)($item['is_gift'] ?? 0) === 1
                    ? '礼包'
                    : ($goodsTypeArr[$item['goods_type']] ?? '');
                $item['area_code_name'] = $areaArr[$item['area_code']] ?? '';
                $item['pay_time'] = formatTime($item['pay_time']);
            });

        // 批量补充「是否仍有未发货商品（商品行级口径）」——「立即发货」按钮以此为准，
        // 避免礼包/组合订单因「订单级 ship_remaining 提前归零」而误隐藏按钮（详见 buildHasUnshippedMap 说明）
        $orderIds = [];
        $isGiftMap = [];
        foreach ($result as $it) {
            $oid = (int)($it['id'] ?? 0);
            if ($oid > 0) {
                $orderIds[] = $oid;
                $isGiftMap[$oid] = (int)($it['is_gift'] ?? 0);
            }
        }
        $hasUnshippedMap = $this->buildHasUnshippedMap($orderIds, $isGiftMap);
        foreach ($result as $it) {
            $oid = (int)($it['id'] ?? 0);
            $it['has_unshipped'] = (int)($hasUnshippedMap[$oid] ?? 0);
        }
        return res()->success($result);
    }

    /**
     * 列表搜索条件字段白名单（与 order.js 中声明 search 的列保持一致）。
     * 键为前端提交的 filter 字段名（relationSearch=true 时单段名会自动补表名前缀，此处按原始名校验）。
     */
    private const LIST_FILTER_FIELDS = [
        'id', 'username', 'uid', 'user.mobile', 'user.email',
        'goods_type', 'is_gift', 'need_shipping', 'paid_stage',
        'order_sn', 'status', 'used', 'quantity', 'total', 'finish', 'postage',
        'pay_time', 'create_time', 'area_code',
    ];

    /**
     * 列表搜索条件运算符白名单（与 SearchBuild::buildTableParames 支持的一致）
     */
    private const LIST_FILTER_OPS = ['=', '>', '>=', '<', '<=', '%*%', '*%', '%*', 'range', 'in'];

    /**
     * 过滤列表搜索条件：剔除未声明的字段与非法运算符，防止任意字段/运算符注入。
     * 空条件不提交（前端已保证），此处仅做服务端兜底。
     *
     * @param array $data 原始请求参数（含 filter/op 两个 JSON 字符串）
     * @return array 净化后的参数
     */
    private function sanitizeListFilters(array $data): array
    {
        $filters = json_decode($data['filter'] ?? '', true);
        if (!is_array($filters) || empty($filters)) {
            return $data;
        }
        $ops = json_decode($data['op'] ?? '', true);
        $ops = is_array($ops) ? $ops : [];

        $validFilters = [];
        $validOps = [];
        foreach ($filters as $field => $val) {
            if (!in_array($field, self::LIST_FILTER_FIELDS, true)) {
                continue;
            }
            // 只处理标量值，拒绝数组/对象等结构化注入
            if (is_array($val) || is_object($val)) {
                continue;
            }
            $op = $ops[$field] ?? '%*%';
            if (!in_array((string)$op, self::LIST_FILTER_OPS, true)) {
                $op = '%*%';
            }
            $validFilters[$field] = $val;
            $validOps[$field] = $op;
        }
        $data['filter'] = json_encode($validFilters, JSON_UNESCAPED_UNICODE);
        $data['op'] = json_encode($validOps, JSON_UNESCAPED_UNICODE);
        return $data;
    }

    /**
     * 生成「订单是否仍有需物流发货且未发完的商品行」的 EXISTS 子查询 SQL（供列表 tab4/tab5 筛选使用）。
     *
     * 为什么不用 whereColumn('quantity','>','ship_quantity')：
     *   订单级 quantity 对礼包/组合订单只统计「礼包份数」，而 ship_quantity 是按子行件数累加后被
     *   LEAST(ship_quantity + totalQuantity, quantity) 截断的，很快触顶 → 订单级口径判定为「已发完」，
     *   导致仍有未发子项的礼包订单既不出现在「部分发货」tab、又被错误归入「待收货」tab。
     * need_ship 口径与 buildHasUnshippedMap() / getGoodsList() 完全一致：
     *   礼包订单=仅普通子项(combo_id>0 且非虚拟)；普通订单=仅主商品(combo_id=0 且非虚拟)。
     *
     * @param string $orderTable 订单表名（列表主表，用于关联 og.order_id 与读取 is_gift）
     * @return string EXISTS 子查询本体（不含 EXISTS 关键字，便于调用方拼接 NOT）
     */
    private function buildShippableRemainingExistsSql(string $orderTable): string
    {
        $goodsTable = Str::snake((new MallOrderGoods())->getName());
        $giftFlag   = "IFNULL(`{$orderTable}`.is_gift, 0)";
        return "SELECT 1 FROM `{$goodsTable}` og"
            . " WHERE og.order_id = `{$orderTable}`.id"
            . " AND og.del_time IS NULL"
            . " AND og.is_virtual = 0"
            . " AND (({$giftFlag} = 1 AND og.combo_id > 0) OR ({$giftFlag} <> 1 AND og.combo_id = 0))"
            . " AND (og.quantity - og.ship_quantity - og.refund_quantity) > 0";
    }

    /**
     * 批量计算订单「是否仍有未发货商品（需物流）」——以**商品行级**为准。
     *
     * 为什么不用订单级 ship_remaining（mall_order.quantity - ship_quantity - refund_quantity）：
     *   礼包/组合订单的 mall_order.quantity 只统计「礼包份数」，而发货时订单级 ship_quantity 是按子行件数
     *   累加的（见 shipGoods 的 LEAST(ship_quantity + totalQuantity, quantity)），很快就会触顶 →
     *   订单级 ship_remaining 提前归零 → 「立即发货」按钮被隐藏，但商品明细里仍有未发完的子项。
     *   故按钮显隐一律以「是否存在 need_ship 且行级 remaining > 0 的商品行」为准。
     * need_ship 口径与 getGoodsList 保持一致：礼包订单=仅普通子项(combo_id>0 且非虚拟)可发；
     * 普通订单=仅主商品(combo_id=0 且非虚拟)可发。
     *
     * @param array $orderIds  订单ID列表
     * @param array $isGiftMap 订单ID => 是否礼包订单(0/1)
     * @return array 订单ID => 1仍有未发 / 0已发完（或无需物流发货的商品）
     */
    private function buildHasUnshippedMap(array $orderIds, array $isGiftMap): array
    {
        $map = [];
        foreach ($orderIds as $oid) {
            $map[(int)$oid] = 0;
        }
        $ids = array_values(array_filter(array_map('intval', $orderIds)));
        if (empty($ids)) {
            return $map;
        }
        $rows = (new MallOrderGoods())->whereIn('order_id', $ids)
            ->whereNull('del_time')
            ->field('order_id,combo_id,is_virtual,quantity,ship_quantity,refund_quantity')
            ->select()->toArray();
        foreach ($rows as $r) {
            $oid = (int)($r['order_id'] ?? 0);
            if ($oid <= 0) {
                continue;
            }
            $isGift  = (int)($isGiftMap[$oid] ?? 0) === 1;
            $isMain  = (int)($r['combo_id'] ?? 0) === 0;
            $virtual = (int)($r['is_virtual'] ?? 0) === 1;
            $needShip = $isGift ? (!$isMain && !$virtual) : ($isMain && !$virtual);
            if (!$needShip) {
                continue;
            }
            // 行级剩余 = 总数 - 已发 - 已退（与 getGoodsList 的 remaining 同口径）
            $remaining = (int)($r['quantity'] ?? 0)
                - (int)($r['ship_quantity'] ?? 0)
                - (int)($r['refund_quantity'] ?? 0);
            if ($remaining > 0) {
                $map[$oid] = 1;
            }
        }
        return $map;
    }

    /**
     * 后台订单展示态映射（与用户端 buildOrderStatus、列表页口径保持一致）
     *
     * 业务状态 5（已完成）在 order_status 配置里对应的是「退款中」，必须映射为展示态 9（已完成）；
     * 取消 / 退款态优先级更高。
     *
     * @param array|\ArrayAccess $order 订单数据（需含 status / status_cx / status_re）
     * @return int
     */
    private function mapOrderDisplayStatus($order): int
    {
        $status = (int)($order['status'] ?? 0);
        if ($status === 5) {
            $status = 9; // 已完成
        }
        if ((int)($order['status_cx'] ?? 0) > 0) {
            return 8; // 已取消
        }
        $statusRe = (int)($order['status_re'] ?? 0);
        if ($statusRe === 1) {
            return 5; // 退款中
        }
        if ($statusRe === 2) {
            return 6; // 已退款
        }
        if ($statusRe === 3) {
            return 7; // 拒绝退款
        }
        return $status;
    }

    /**
     * 获取订单详情（覆盖 CurdService 的通用实现，返回数组供模板使用）
     * @param $id
     * @return array{info:mixed,express:mixed,company:mixed}
     * @throws \app\common\exceptions\AppException
     */
    public function getInfo($id)
    {
        $info = [];
        $company = [];
        $ex_list = [];
        try {
            $table_name = Str::snake($this->model->getName());
            $info = $this->model->withJoin(['user'])->where([$table_name.'.id'=>$id])->find();
            if (empty($info)) {
                throw new AppException('数据不存在');
            }
            $info['mobile'] = $info['user']['mobile'] ?? '';
            $statusArr = arrConfig()->getParam('order_status');
            $paymentArr = (new PayPayment())->where(['area_code'=>'shop'])->column('title','coin_id');
            // 展示态映射：业务状态 5（已完成）→ 展示态 9；取消/退款态优先（与列表、用户端口径一致）
            $info['status'] = $this->mapOrderDisplayStatus($info);
            $p_where = [
                ['from_table', '=', 'mall_order'],
                ['from_id', '=', $info['merge_order_no']]
            ];
            $p_info = (new PayRecord())->where($p_where)->order(['create_time'=>'desc'])->find();
            $p_info = !empty($p_info) ? $p_info->toArray() : [];
            $info['payment'] = $p_info['payment'] ?? 0;
            $info['status_name'] = $statusArr[$info['status']];
            $info['payment_name'] = $paymentArr[$info['payment']] ?? '';
            $info['de_money'] = $info['de_coupon'] + $info['de_points'] + $info['de_reduce'];
            $shippingAreaCode = $info['shipping_area'];
            $info['shipping_area_code'] = $shippingAreaCode;
            $info['shipping_area'] = (new Region())->getAreaNameStr($shippingAreaCode);
            //检测商品发货数量是否完成
            //剩下未发货数量 = 总数量 - 已发货总数量 - 已退款总数量
            $info['ship_remaining'] = sub(sub($info['quantity'] , $info['ship_quantity'],0) , $info['refund_quantity'],0);
            // 「立即发货」按钮显隐改用「商品行级是否仍有未发」：订单级 ship_remaining 对礼包/组合订单会提前归零，
            // 导致按钮被误隐藏、而明细里仍有未发完的商品（详见 buildHasUnshippedMap 说明）
            $oid = (int)($info['id'] ?? 0);
            $info['has_unshipped'] = (int)($this->buildHasUnshippedMap(
                [$oid],
                [$oid => (int)($info['is_gift'] ?? 0)]
            )[$oid] ?? 0);
            // 虚拟商品兑换码汇总（随详情附带，前台「查看兑换码」弹窗免二次请求）
            $info['virtual_codes'] = \app\common\service\mall\VirtualCodeService::listByOrderId((int)$id);
            // 自提发货记录（后台详情展示提货人/手机号/件数/时间）
            $info['pickup_records'] = $this->listSelfPickupRecords((int)$id);

            //物流信息
            $ex_list = [];
            if(in_array($info['status'], [3,4])){
                $ex_model = new MallExpressInfo();
                $e_where = [
                    ['o.order_sn', '=', $info['order_sn']]
                ];
                $ex_list = $ex_model->getExpressList($e_where)->each(function ($item){
                    /** @var MallExpressInfo $item */
                    if ($item['info']) {
                        // 倒序处理
                        $express_info = json_decode($item['info'], true);
                        $express_info['Traces'] = array_reverse($express_info['Traces']);
                        $item['express_info'] = $express_info;
                    }
                });
                // 物流记录附商品明细（与自提记录展示一致）：按 ship_id 批量补，避免 N+1
                $expressShipIds = [];
                foreach ($ex_list as $exRow) {
                    $shipId = (int)($exRow['ship_id'] ?? 0);
                    if ($shipId > 0) {
                        $expressShipIds[] = $shipId;
                    }
                }
                $expressItemsMap = $this->mapShipItemDetails($expressShipIds);
                foreach ($ex_list as $exRow) {
                    $exRow['items'] = $expressItemsMap[(int)($exRow['ship_id'] ?? 0)] ?? [];
                }
            }
            //快递公司信息

            if(in_array($info['status'], [2,3])){
                $ExpressModel = new MallExpress();
                $company = $ExpressModel->field('id,name,code')->select()->toArray();
            }

        } catch (\Exception $ex){
            Log::error('操作异常：'.$ex->getMessage());
            //return res()->fail('操作异常');
        }
        return ['info'=>$info, 'express'=>$ex_list,'company' => $company];
    }

    /**
     * 订单一键同步（幂等）：补全历史礼包订单子明细 + 补发虚拟子项兑换码（改造计划 §7.2 / §11.8）
     * - 子明细：礼包订单（is_gift，含历史 goods_type∈{2,3}）若尚无 combo_id>0 子行，
     *   按 mall_goods_combo（gift_id 或父行商品ID）展开写入子行（数量=子项数量×父行数量，金额不计入订单）；
     *   已有子行则跳过（幂等）。
     * - 兑换码：对 is_virtual=1 的行调用 VirtualCodeService::generateForOrder（内部幂等，已生成不重复）。
     * @param int|array $orderIds 订单ID（int=单订单；array=批量）
     * @return CHttpResponse
     */
    public function syncOrderGift($orderIds)
    {
        $ids = is_array($orderIds) ? array_map('intval', $orderIds) : [(int)$orderIds];
        $ids = array_values(array_filter($ids, function ($v) { return $v > 0; }));
        if (empty($ids)) {
            return res()->fail('参数有误');
        }
        $backfilledOrders = 0;
        $backfilledLines = 0;
        $issuedCodes = 0;
        $skipped = 0;
        $ogModel = new \app\common\model\mall\MallOrderGoods();
        $goodsComboModel = new \app\common\model\mall\MallGoodsCombo();
        foreach ($ids as $orderId) {
            $order = $this->model->where('id', $orderId)->whereNull('del_time')->find();
            if (empty($order) || !\app\common\service\mall\GiftOrderHelper::isGiftOrder($order)) {
                $skipped++;
                continue;
            }
            $rows = $ogModel->where('order_id', $orderId)->whereNull('del_time')->select();
            $rows = $rows ? $rows->toArray() : [];
            if (empty($rows)) {
                $skipped++;
                continue;
            }
            // 父行（礼包壳）
            $parent = null;
            foreach ($rows as $r) {
                if ((int)($r['combo_id'] ?? 0) === 0) {
                    $parent = $r;
                    break;
                }
            }
            if (empty($parent)) {
                $skipped++;
                continue;
            }
            $giftId = (int)($order['gift_id'] ?? 0) > 0 ? (int)$order['gift_id'] : (int)$parent['goods_id'];
            $hasChild = false;
            foreach ($rows as $r) {
                if ((int)($r['combo_id'] ?? 0) > 0) {
                    $hasChild = true;
                    break;
                }
            }
            // 1) 补全子明细（幂等：已有子行跳过）
            if (!$hasChild) {
                $comboRows = $goodsComboModel->where('combo_id', $giftId)->whereNull('del_time')->select();
                $comboRows = $comboRows ? $comboRows->toArray() : [];
                foreach ($comboRows as $c) {
                    $cg = \app\common\model\mall\MallGoods::where('id', (int)$c['goods_id'])->whereNull('del_time')->find();
                    $ogModel->insertAuto([
                        'order_id' => $orderId,
                        'goods_id' => (int)$c['goods_id'],
                        'goods_name' => $cg ? (string)$cg['name'] : (string)$parent['goods_name'],
                        'goods_image' => $cg ? (string)($cg['image'] ?? '') : (string)$parent['goods_image'],
                        'sku_id' => (int)($c['sku_id'] ?? 0), // 绑定规格（多规格子商品）
                        'quantity' => (int)mul($c['quantity'] ?? 1, $parent['quantity'], 0),
                        'price' => 0,
                        'market_price' => 0,
                        'cost_price' => 0,
                        'total' => 0,
                        'finish' => 0,
                        'pv' => 0,
                        'pv_value' => 0,
                        'combo_id' => $giftId,
                        'is_virtual' => ($cg && (int)$cg['type'] === 1) ? 1 : 0,
                        'create_time' => msectime(),
                    ]);
                    $backfilledLines++;
                }
                if (!empty($comboRows)) {
                    $backfilledOrders++;
                }
            } else {
                // 已有子行时同步不重复插入，但需修正「快照缺失」：
                // is_virtual 列后加、默认 0，历史子行会漏标，导致虚拟子项被当成可发货商品渲染出选择框
                $fixedVirtual = 0;
                foreach ($rows as $r) {
                    if ((int)($r['combo_id'] ?? 0) <= 0 || (int)($r['is_virtual'] ?? 0) === 1) {
                        continue;
                    }
                    $cg = \app\common\model\mall\MallGoods::where('id', (int)$r['goods_id'])
                        ->whereNull('del_time')->find();
                    if ($cg && (int)$cg['type'] === 1) {
                        $ogModel->where('id', (int)$r['id'])->update(['is_virtual' => 1]);
                        $fixedVirtual++;
                    }
                }
                $backfilledLines += $fixedVirtual;
            }
            if($order['status'] >= 2){
                // 2) 补发兑换码（幂等）
                $vRows = $ogModel->where('order_id', $orderId)
                    ->where('is_virtual', 1)
                    ->whereNull('del_time')
                    ->field('id,goods_id,goods_name,quantity')
                    ->select();
                $vRows = $vRows ? $vRows->toArray() : [];
                if (!empty($vRows)) {
                    $payload = array_map(function ($r) {
                        return [
                            'order_goods_id' => (int)$r['id'],
                            'goods_id' => (int)$r['goods_id'],
                            'goods_name' => (string)$r['goods_name'],
                            'quantity' => (int)$r['quantity'],
                        ];
                    }, $vRows);
                    $issuedCodes += \app\common\service\mall\VirtualCodeService::generateForOrder(
                        (int)$orderId,
                        (string)($order['order_sn'] ?? ''),
                        $payload
                    );
                }
            }
        }
        return res()->success([
            'backfilled_orders' => $backfilledOrders,
            'backfilled_lines' => $backfilledLines,
            'issued_codes' => $issuedCodes,
            'skipped' => $skipped,
        ], '同步完成');
    }

    public function orderCancel($admin, $id)
    {
        $info = $this->model->find($id);
        if (empty($info)) {
            return res()->fail('数据不存在');
        }
        if($info['status'] != 0 && $info['status_cx'] != 0){
            return res()->fail('当前订单状态不允许取消');
        }
        // 礼包已付订金订单（status=0 但订金已付）：需先退款，禁止直接取消
        if (\app\common\service\mall\GiftOrderHelper::isGiftOrder($info) && (int)($info['paid_stage'] ?? 0) === 1) {
            return res()->fail('该订单已支付订金，请先在订单详情处理退款后再取消');
        }
        $uid = $info['uid'];
        $username = $info['username'];
        //订单商品明细【用于加回库存】
        $g_model = new MallGoodsSku();
        $o_g_model = new MallOrderGoods();
        $g_s_model = new MallGoodsStore();
        $goods_list = $o_g_model->where(['order_id'=>$id])->field('id,goods_id,sku_id,quantity,ship_quantity,refund_quantity')->select();

        $pay_Model = new PayRecord();
        $p_where = [
            ['from_table', '=', 'mall_order'],
            ['from_id', '=', $info['order_sn']],
            ['status', 'in', [0, 1]]
        ];
        $payList = $pay_Model->where($p_where)->select();
        $payList = !empty($payList) ? $payList->toArray() : [];
        Db::startTrans();
        try {
            $data = [
                'status_cx'=>2,
                'cancel_time'=>msectime()
            ];
            $re = $info->save($data);
            if(!$re){
                throw new AppException('订单取消异常');
            }
            if(!empty($payList)) {
                $data = [
                    'about' => '管理员已取消订单',
                    'status' => 3
                ];
                $re = $pay_Model->where($p_where)->save($data);
                if(!$re) {
                    throw new AppException('取消订单更新支付记录失败');
                }
            }
            //增加回商品库存
            foreach ($goods_list as $key=>$value){
                $from_id = $value['id'];
                $goods_id = $value['goods_id'];
                $sku_id = $value['sku_id'];
                $num = $value['quantity'] - $value['ship_quantity'] - $value['refund_quantity'];
                if($num <= 0) continue;

                $sku_info = $g_model->where(['id'=>$sku_id, 'goods_id'=>$goods_id])->find();
                if(!empty($sku_info)){//只有SKU数据存在才变动库存【有可能已被删】
                    $sku_data = [];
                    $sku_data['store'] = Db::raw('`store`+'.$num);
                    $sku_data['sale'] = Db::raw('`sale`-'.$num);
                    $re = $sku_info->save($sku_data);
                    if(!$re){
                        throw new AppException('库存变动更新异常');
                    }
                    $balance = $g_model->where(['id'=>$sku_id, 'goods_id'=>$goods_id])->value('store');
                    $data = [
                        'goods_id'    => $goods_id,
                        'sku_id'      => $sku_id,
                        'type'        => 0,
                        'amount'      => $num,
                        'balance'     => $balance,
                        'about'       => '管理员取消订单',
                        'from_id'     => $from_id,
                        'from_uid'    => $uid,
                        'from_name'   => $username,
                        'admin_id'    => $admin['id'],
                        'admin_name'  => $admin['name'],
                        'create_time' => msectime(),
                    ];
                    $re = $g_s_model->insertAuto($data);
                    if(!$re){
                        throw new AppException('添加库存变动记录异常');
                    }
                }
            }
            Db::commit();
        } catch (\Exception $exception) {
            Db::rollback();
            setErrLog($exception->getMessage());
            return res()->fail('订单取消失败');
        }
        return res()->success(null, '订单取消成功');
    }

    /**
     * 订单商品明细
     * @param $id
     * @return \app\common\service\CHttpResponse
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function getGoodsList($id)
    {
        // 提前取出订单状态，注入到商品行中供前端判断发货数量是否可编辑
        $order_info = $this->model->where('id', $id)->field('id,status,status_cx,is_gift')->find();
        $order_status = $order_info ? intval($order_info['status']) : 0;
        $order_status_cx = $order_info ? intval($order_info['status_cx']) : 0;

        // 礼包子明细与虚拟子项兑换码（改造计划 §5.7：礼包订单展示父行+N子行，虚拟子行可查看兑换码）
        $codeMap = \app\common\service\mall\VirtualCodeService::mapByOrderGoodsIds((int)$id);
        // 行级自提件数（发货表 ship_type=1 聚合，商品表/明细表不落字段）
        $selfPickupMap = $this->mapSelfPickupQuantity((int)$id);

        $g_model = new MallOrderGoods();
        $result = $g_model->withJoin(['orderInfo'])->where(['order_id'=>$id])->order(['create_time'=>'desc'])->select();
        $goods_list = !empty($result) ? $result->toArray() : [];
        $isGiftOrder = !empty($order_info) && \app\common\service\mall\GiftOrderHelper::isGiftOrder($order_info);
        // 虚拟判定兜底：mall_order_goods.is_virtual 是后加的快照字段（默认 0），
        // 历史订单行 / 未同步的行恒为 0，会让虚拟子项被误判成「需发货」而渲染出选择框。
        // 这里一次性取商品表 type（0普通/1虚拟）做二次校正，取「快照或商品表任一为虚拟」即判虚拟，宁可不发货也不误发。
        $goodsIds = [];
        foreach ($goods_list as $row) {
            $gid = (int)($row['goods_id'] ?? 0);
            if ($gid > 0) {
                $goodsIds[$gid] = $gid;
            }
        }
        $goodsTypeMap = [];
        if (!empty($goodsIds)) {
            $typeRows = \app\common\model\mall\MallGoods::whereIn('id', array_values($goodsIds))
                ->whereNull('del_time')->column('type', 'id');
            foreach (($typeRows ?: []) as $gid => $gtype) {
                $goodsTypeMap[(int)$gid] = (int)$gtype;
            }
        }
        if($goods_list){
            foreach ($goods_list as $key => $item) {
                // 注入订单状态与取消标记
                $item['status'] = $order_status;
                $item['status_cx'] = $order_status_cx;
                $item['goods_image'] = getFilesAttr($item['goods_image']);
                $item['is_virtual'] = ((int)($item['is_virtual'] ?? 0) === 1
                    || (int)($goodsTypeMap[(int)($item['goods_id'] ?? 0)] ?? 0) === 1) ? 1 : 0;

                // 虚拟子行：支付完成后已生成兑换码即视为虚拟发货完成（免物流），已发数量 = 购买数量
                if ($item['is_virtual'] === 1) {
                    $ogCode = $codeMap[(int)$item['id']] ?? null;
                    $codeStatus = (int)($ogCode['status'] ?? -1);
                    $item['code'] = $ogCode['code'] ?? '';
                    $item['code_status'] = $codeStatus;
                    $item['code_status_name'] = $codeStatus === 0 ? '有效'
                        : ($codeStatus === 1 ? '已使用' : ($codeStatus === 2 ? '已作废' : '未生成'));
                    if ($ogCode !== null) {
                        $item['ship_quantity'] = $item['quantity'];
                    }
                }

                // 剩余未发数量 = 总数量 - 已发数量 - 已退数量（基于最新 ship_quantity 计算）
                $item['remaining'] = sub(sub($item['quantity'], $item['ship_quantity'], 0), $item['refund_quantity'], 0);

                // 自提信息（由发货记录推导）：self_pickup_quantity=自提件数，
                // is_self_pickup=是否含自提，self_pickup_all=是否全部自提
                $selfPickupQty = (int)($selfPickupMap[(int)$item['id']] ?? 0);
                $item['self_pickup_quantity'] = $selfPickupQty;
                $item['is_self_pickup'] = $selfPickupQty > 0 ? 1 : 0;
                $item['self_pickup_all'] = ($selfPickupQty > 0 && $selfPickupQty >= (int)$item['ship_quantity']) ? 1 : 0;

                $isMain = (int)($item['combo_id'] ?? 0) === 0;
                if ($isGiftOrder) {
                    // 礼包订单：主商品（父行/礼包壳）无需发货、独立展示；子项仅普通商品需发货，虚拟子项凭兑换码交付
                    if ($isMain) {
                        $item['row_type'] = 'gift_main';
                        $item['row_type_name'] = '礼包主商品';
                        $item['is_gift_main'] = 1;
                        $item['need_ship'] = 0;
                        $item['ship_remaining'] = 0; // 主商品不参与发货数量统计
                    } else {
                        $item['row_type'] = 'child';
                        $item['row_type_name'] = $item['is_virtual'] === 1 ? '礼包虚拟子项' : '礼包子项';
                        $item['is_gift_main'] = 0;
                        $item['need_ship'] = $item['is_virtual'] === 1 ? 0 : 1; // 仅普通子商品需发货
                        $item['ship_remaining'] = $item['need_ship'] ? $item['remaining'] : 0;
                    }
                } else {
                    // 普通订单：保持原展示逻辑（combo_id=0 视为主商品，ship_remaining 不统计），不受礼包改造影响
                    // 修正：主商品为虚拟商品时同样不可发货（原实现无条件 need_ship=1，会给虚拟商品渲染出选择框）
                    $item['row_type'] = $isMain ? 'main' : 'child';
                    $item['row_type_name'] = $isMain ? ($item['is_virtual'] === 1 ? '虚拟商品' : '商品') : '礼包子项';
                    $item['is_gift_main'] = 0;
                    $item['need_ship'] = ($isMain && $item['is_virtual'] !== 1) ? 1 : 0;
                    $item['ship_remaining'] = $item['need_ship'] ? $item['remaining'] : 0;
                }

                $goods_list[$key] = $item;
            }
            // 礼包订单：主商品(壳，combo_id=0)置顶、子项紧随其后，形成嵌套层级视觉；普通订单保持原始顺序
            if ($isGiftOrder && count($goods_list) > 1) {
                $mains = [];
                $children = [];
                foreach ($goods_list as $it) {
                    if ((int)($it['combo_id'] ?? 0) === 0) {
                        $mains[] = $it;
                    } else {
                        $children[] = $it;
                    }
                }
                $goods_list = array_merge($mains, $children);
            }
        }
        return res()->success($goods_list);
    }

    public function syncExpress($id)
    {
        $config = sysConfig('logistic');
        $logistic_type = $config['logistic_type'] ?? 0;//0=免费、1=收费
        $logistic_free_num = $config['logistic_free_num'] ?? 5;
        $logistic_url = $config['logistic_url'] ?? '';
        $EBusinessID = $config['EBusinessID'];
        $appKey = $config['appKey'];
        if($logistic_type != 1){
            $is_set = false;
            for($i=1; $i<=$logistic_free_num; $i++){
                if(!empty($config['EBusinessID'.$i]) && !empty($config['appKey'.$i])){
                    $is_set = true;
                    break;
                }
            }
            if (!$is_set) {
                return res()->fail('未配置物流查询接口商户信息');
            }
        }else{
            if(empty($EBusinessID) || empty($appKey)) {
                return res()->fail('未配置物流查询接口商户信息');
            }
        }

        $o_info = $this->model->find($id);
        if (empty($o_info)) {
            return res()->fail('订单数据不存在');
        }
        if ($o_info['status'] != 3) {
            return res()->fail('只有发货中的订单状态才允许同步物流信息');
        }
        $order_sn = $o_info['order_sn'];

        $ex_model = new MallExpressInfo();
        $e_where = [
            ['o.order_sn', '=', $order_sn]
        ];
        $ex_list = $ex_model->getExpressList($e_where);
        if(!$ex_list){
            return res()->fail('当前订单没有发货的物流信息');
        }

        $ex_list = $ex_list->toArray();
        $num = count($ex_list);
        $n_count = 0;
        foreach ($ex_list as $info) {
            $tail_number = '';
            if ($info['express_number'] == 'SF') {
                $tail_number = substr((string)($info['shipping_tel'] ?? ''), -4);//顺丰需要用户手机号后4位
            }

            $result = [];
            $Success = false;
            $Reason = '';
            $State = 0;
            $k_data = [
                'appKey' => $appKey,
                'EBusinessID' => $EBusinessID,
                'logistic_url' => $logistic_url,//接口地址
                'orderCode' => $order_sn,//订单编号
                'shipperCode' => $info['express_number'],//快递公司编码
                'logisticCode' => $info['courier_number'],//快递单号
                'customerName' => $tail_number,//顺丰=>用户手机号后4位
            ];
            if ($logistic_type == 1) {
                $result = (new KdniaoService())->getTracesInfo($k_data);
                $Success = $result['Success'] ?? '';
                $Reason = $result['Reason'] ?? '';
                $State = $result['State'] ?? '';
            } else {
                for ($index = 1; $index <= $logistic_free_num; $index++) {
                    // 动态获取快递鸟账号
                    $EBusinessID = $config["EBusinessID{$index}"];
                    $appKey = $config["appKey{$index}"];
                    // 如果快递鸟账号没有填写 则查找下一个
                    if (empty($appKey) && empty($EBusinessID)) {
                        setErrLog('请设置快递鸟免费账号' . $index . '的信息');
                        continue;
                    }
                    //拿新的免费账号数据
                    $k_data['appKey'] = $appKey;
                    $k_data['EBusinessID'] = $EBusinessID;

                    $result = (new KdniaoService())->getTracesInfo($k_data);
                    $Success = $result['Success'] ?? '';
                    $Reason = $result['Reason'] ?? '';
                    $State = $result['State'] ?? '';
                    // 如果错误信息中不包含上限和超过 就算是正常的账号
                    if ($Success == true || strpos($Reason, '上限') === false || strpos($Reason, '超过') === false) {
                        break;
                    }
                }
            }

            if(!empty($result)) {
                $data = [];
                $data['time'] = formatTime(time());
                $data['about'] = $Success === true ? '' : $Reason;
                if ($Success === true && $State !== 0) {
                    $data['status'] = $State;
                    $data['info'] = json_encode($result);
                }
                $re = $ex_model->where(['id' => $info['id']])->save($data);
                if (!$re) {
                    $n_count++;
                }
            }else{
                $n_count++;
            }
        }

        if($n_count == 0){
            return res()->success(null, '订单物流信息同步成功');
        }elseif($n_count < $num){
            return res()->fail('当前订单物流信息共'.$num.'条，同步失败'.$n_count.'条');
        }else{
            return res()->fail('当前订单物流信息同步失败');
        }
    }

    /**
     * Notes: 批量发货（Excel 上传，支持部分发货后分批上传）
     *
     * 行级处理矩阵（与前端结果区「总计/成功/失败/跳过」一一对应）：
     *   跳过：整行未填写（发货数量<=0 且 快递公司空 且 快递单号空）→ 视为本次未发运；
     *         或该明细行级剩余已为 0（已发货完成，重复上传同一文件时自动跳过）。
     *   失败：部分填写（数量>0 缺公司/单号、或填了公司/单号但数量<=0）、订单不存在/已取消/非待发货、
     *         明细与订单不符、虚拟商品、数量超过行级剩余、快递公司未录入、写库异常等。
     *   成功：写发货记录/明细/物流信息并累加发货数量。
     * 同一份导出文件可反复上传：已成功的行在下次上传时命中「已发货完成」而跳过。
     *
     * @param \Webman\Http\UploadFile|\Webman\Http\File\UploadFile|null $file 上传的 excel 文件
     * @return \app\common\service\CHttpResponse
     */
    public function BatchShipPost($file)
    {
        try {
            if($file){
                $name = $file->getUploadName();//上传文件名
                // 获取临时文件路径
                $tmp_name = $file->getPathname();
                $last_name = strrchr($name, '.');
                $last_name = strtolower(substr($last_name, 1));
                if (!($last_name == 'xlsx' || $last_name == 'xls' || $last_name == 'csv')) {
                    return res()->fail('请选择正确的excel文件');
                }
                $title = ['订单号', '订单明细ID', '发货数量', '快递公司', '快递单号'];
                $result = Excel::fromExcel($tmp_name, $last_name, $title);
                $code = $result->getCode();
                $data = $result->getData();
                if ($code != 0 || empty($data)) {
                    return $result;
                }
                //Log::error('返回结果1：'.$code);
                //Log::error('返回结果：',$data);

                $order_sn = [];
                $express_name = [];
                $express_number = [];
                $express_detailed_id = [];
                $express_quantity = [];
                foreach ($data as $v) {
                    // 统一 trim：导出 CSV 时为防科学计数会给订单号追加制表符，回填上传后会带上；
                    // 快递公司/单号也常有首尾空格，这里一并清理，避免匹配失败。
                    $order_sn[] = trim((string)($v['订单号'] ?? ''));
                    $express_detailed_id[] = trim((string)($v['订单明细ID'] ?? ''));
                    $express_name[] = trim((string)($v['快递公司'] ?? ''));
                    $express_number[] = trim((string)($v['快递单号'] ?? ''));
                    $express_quantity[] = (int)($v['发货数量'] ?? 0);
                }
                $num = count($order_sn);
                $err_msg = '';
                // 结构化失败明细（供前端结果表格展示：订单号 + 失败原因），与 $err_msg 并行记录以保持兼容
                $structuredErrors = [];
                $recordError = function (string $sn, string $reason) use (&$structuredErrors) {
                    $structuredErrors[] = ['order_sn' => $sn, 'reason' => $reason];
                };
                // 跳过明细（未发运行 / 已发货完成行）：不算失败，供前端「跳过」统计与明细展示
                $skippedRows = [];
                $recordSkip = function (string $sn, string $reason) use (&$skippedRows) {
                    $skippedRows[] = ['order_sn' => $sn, 'reason' => $reason];
                };
                if (count($express_name) != $num || count($express_number) != $num) {
                    return res()->fail('订单号、快递公司或快递单号的数据量必须一致');
                }
                $skipped = 0;
                $clsFailed = 0;   // 行级分类阶段的失败数（与发货阶段的 $enum 相加得到总失败数）
                $post_list = [];
                $MallOrderModel = $this->model;
                // 仅拦截「虚拟商品」明细：虚拟商品凭兑换码交付，无需物流；
                // 礼包子项(combo_id>0)属于实物，必须允许发货（旧实现把 combo_id>0 一并拦截，导致礼包订单必然失败）。
                // 虚拟判定采用双来源：快照 is_virtual=1 或 商品表 mall_goods.type=1 任一命中即视为虚拟
                //（与 getGoodsList() 口径一致，避免历史行 is_virtual 未回填时把实物误判为虚拟）。
                $invalidOgIds = [];
                $batchOgIds = array_values(array_unique(array_filter(array_map('intval', $express_detailed_id))));
                if (!empty($batchOgIds)) {
                    $ogRows = (new MallOrderGoods())->whereIn('id', $batchOgIds)
                        ->field('id,goods_id,is_virtual')
                        ->select()->toArray();
                    // 商品表 type 二次校正（历史行 is_virtual 可能为默认 0）
                    $goodsIds = [];
                    foreach ($ogRows as $r) {
                        $gid = (int)($r['goods_id'] ?? 0);
                        if ($gid > 0) {
                            $goodsIds[$gid] = $gid;
                        }
                    }
                    $virtualTypeMap = [];
                    if (!empty($goodsIds)) {
                        $typeRows = \app\common\model\mall\MallGoods::whereIn('id', array_values($goodsIds))
                            ->whereNull('del_time')->column('type', 'id');
                        foreach (($typeRows ?: []) as $gid => $gtype) {
                            $virtualTypeMap[(int)$gid] = (int)$gtype;
                        }
                    }
                    foreach ($ogRows as $r) {
                        $isVirtual = (int)($r['is_virtual'] ?? 0) === 1
                            || (int)($virtualTypeMap[(int)($r['goods_id'] ?? 0)] ?? 0) === 1;
                        if ($isVirtual) {
                            $invalidOgIds[] = (int)$r['id'];
                        }
                    }
                }
                // 行级分类：可发货行进入 $post_list；未发运行跳过；异常行逐条记失败（不再中断整批，
                // 这样「填对的行能发出去，填错的行逐条报错」，符合分批发货的实际使用方式）
                for ($i = 0; $i < $num; $i++) {
                    // ① 未填写快递信息（快递公司与快递单号均为空）→ 视为本次未发运，跳过。
                    //    注意：导出文件里的「发货数量」是预填的待发数量，故不能用数量判断是否发运；
                    //    快递信息才是「本次是否发运」的可靠信号，未发运的行保持原样即可。
                    if ($express_name[$i] === '' && $express_number[$i] === '') {
                        $skipped++;
                        $recordSkip((string)$order_sn[$i], '未填写快递信息（视为本次未发运）');
                        continue;
                    }
                    // ② 已填快递信息但缺发货数量 → 失败
                    if ($express_quantity[$i] <= 0) {
                        $clsFailed++;
                        $err_msg .= "<br>订单号:{$order_sn[$i]}未成功发货 失败原因:请填写发货数量";
                        $recordError((string)$order_sn[$i], '请填写发货数量');
                        continue;
                    }
                    // ③ 快递信息不完整 → 失败
                    if ($express_name[$i] === '') {
                        $clsFailed++;
                        $err_msg .= "<br>订单号:{$order_sn[$i]}未成功发货 失败原因:请填写快递公司";
                        $recordError((string)$order_sn[$i], '请填写快递公司');
                        continue;
                    }
                    if ($express_number[$i] === '') {
                        $clsFailed++;
                        $err_msg .= "<br>订单号:{$order_sn[$i]}未成功发货 失败原因:请填写快递单号";
                        $recordError((string)$order_sn[$i], '请填写快递单号');
                        continue;
                    }
                    // ④ 关键字段缺失 → 失败（含行号，便于在 Excel 中定位）
                    if (empty($order_sn[$i])) {
                        $clsFailed++;
                        $err_msg .= "<br>第" . ($i + 2) . "行未成功发货 失败原因:订单号为空";
                        $recordError('', '订单号为空（第' . ($i + 2) . '行）');
                        continue;
                    }
                    if (empty($express_detailed_id[$i])) {
                        $clsFailed++;
                        $err_msg .= "<br>订单号:{$order_sn[$i]}未成功发货 失败原因:订单明细ID为空";
                        $recordError((string)$order_sn[$i], '订单明细ID为空');
                        continue;
                    }
                    //获取订单信息
                    $order_info = $MallOrderModel->where('order_sn',$order_sn[$i])->find();   //查看当前订单号对应订单是否存在
                    if (empty($order_info) || empty($order_info->toArray())) {
                        $clsFailed++;
                        $err_msg .= "<br>订单号:{$order_sn[$i]}未成功发货 失败原因:订单号不存在";
                        $recordError((string)$order_sn[$i], '订单号不存在');
                        continue;
                    }
                    if ($order_info['status_cx'] > 0) {
                        $clsFailed++;
                        $err_msg .= "<br>订单号:{$order_sn[$i]}未成功发货 失败原因:订单已被取消";
                        $recordError((string)$order_sn[$i], '订单已被取消');
                        continue;
                    }
                    //订单状态（0未付款 1已付款待审核 2已付款待发货 3已发货 4已收货）
                    // 可继续发货状态：待发货(2) 与 已发货(3，即部分发货需补发)。
                    // 不再用订单级剩余（quantity-ship_quantity-refund_quantity）判定：
                    //   礼包订单的 mall_order.quantity 只统计礼包份数，子项件数累加后订单级剩余会归零/为负，
                    //   旧写法会让「仍有未发子项」的礼包订单被误判为「不在待发货状态」。
                    // 实际可发数量由下方逐行「检验发货数量」按明细行级剩余校验，不会超额发货。
                    if (!in_array((int)$order_info['status'], [2, 3], true)) {
                        $clsFailed++;
                        $err_msg .= "<br>订单号:{$order_sn[$i]}未成功发货 失败原因:该订单不在待发货状态";
                        $recordError((string)$order_sn[$i], '该订单不在待发货状态');
                        continue;
                    }
                    // 仅虚拟商品不支持发货（凭兑换码交付）；礼包子项属于实物，正常放行
                    if (in_array((int)$express_detailed_id[$i], $invalidOgIds, true)) {
                        $clsFailed++;
                        $err_msg .= "<br>订单号:{$order_sn[$i]}未成功发货 失败原因:该明细为虚拟商品，凭兑换码交付，无需发货";
                        $recordError((string)$order_sn[$i], '该明细为虚拟商品，凭兑换码交付，无需发货');
                        continue;
                    }
                    $post_list[] = [
                        'id'                => $order_info['id'],
                        'order_sn'          => $order_sn[$i],
                        'express_name'      => $express_name[$i],
                        'express_number'    => $express_number[$i],
                        'express_detail_id' => $express_detailed_id[$i], //订单明细id
                        'quantity'          => $express_quantity[$i],    //发货数量为文档中的数量
                    ];
                }
                $error = '';
                $enum = 0;
                $snum = 0;
                $MallOrderGoodsModel = new MallOrderGoods();
                $MallShipOrderModel = new MallShipOrder();
                $MallShipModel = new MallShip();
                $MallShipInfoModel = new MallShipInfo();
                $MallExpressModel = new MallExpress();
                $MallExpressInfoModel = new MallExpressInfo();
                foreach ($post_list as $item) {
                    //获取商品订单和明细 根据明细id
                    $orderGoodsId = $item['express_detail_id'];
                    $orderGoods = $MallOrderGoodsModel->where('id',$orderGoodsId)->find();
                    //检验明细id和订单id
                    if(empty($orderGoods) || empty($orderGoods->toArray())){
                        $enum++;
                        $error .= ' > 订单商品明细查询失败 订单号：' . $item['order_sn'];
                        $err_msg .= $enum . ' 订单商品明细查询失败 订单号： ' . $item['order_sn'] . '<br>';
                        $recordError((string)$item['order_sn'], '订单商品明细查询失败');
                        continue;
                    }
                    if ($orderGoods['order_id'] != $item['id']) {
                        $enum++;
                        $error .= ' > 订单商品明细与订单号不符：' . $item['order_sn'];
                        $err_msg .= $enum . ' 订单商品明细与订单号不符，订单号： ' . $item['order_sn'] . '<br>';
                        $recordError((string)$item['order_sn'], '订单商品明细与订单号不符');
                        continue;
                    }
                    //检验发货数量（行级剩余 = 总数 - 已发 - 已退，与导出口径一致）
                    $shengyu = (int)$orderGoods['quantity'] - (int)$orderGoods['ship_quantity'] - (int)$orderGoods['refund_quantity'];
                    // ④ 已发货完成（行级剩余为 0）→ 跳过而非失败：同一文件分批上传 / 重复上传时自动忽略已成功的行
                    if ($shengyu <= 0) {
                        $skipped++;
                        $recordSkip((string)$item['order_sn'], '该明细已发货完成，无需重复上传');
                        continue;
                    }
                    if ($item['quantity'] > $shengyu) {
                        $enum++;
                        $error .= ' > 订单商品数量错误 订单号：' . $item['order_sn'];
                        $err_msg .= $enum . ' 订单商品数量错误 订单号： ' . $item['order_sn'] . '<br>';
                        $recordError((string)$item['order_sn'], '订单商品数量错误（可发数量不足）');
                        continue;
                    }
                    #物流单不存在 发货明细不存在
                    #物流单存在 发货明细不存在
                    #物流单存在 发货明细存在
                    $ship_id = $MallShipOrderModel->getOrderShipList($item['id'], $item['express_number']);
                    Db::startTrans();
                    try {
                        if ($ship_id) {
                            //累加发货数量
                            $re = $MallShipModel->where('id', $ship_id)->inc('quantity', $item['quantity'])->update();
                            if (!$re) {
                                $enum++;
                                $error .= ' > 更新发货记录数量失败 订单号： ' . $item['order_sn'];
                                $err_msg .= $enum . ' 更新发货记录数量失败 订单号： ' . $item['order_sn'] . '<br>';
                                $recordError((string)$item['order_sn'], '更新发货记录数量失败');
                                Db::rollback();
                                //throw new AppException('取消订单操作失败');
                                continue;
                            }
                            $si_where = ['ship_id' => $ship_id, 'order_goods_id' => $orderGoodsId];
                            $re_count = $MallShipInfoModel->where($si_where)->count();
                            if ($re_count > 0) {
                                //累加发货明细数量
                                $re = $MallShipInfoModel->where($si_where)->inc('quantity', $item['quantity'])->update();
                                if (!$re) {
                                    $enum++;
                                    $error .= ' > 更新发货明细数量失败 订单号： ' . $item['order_sn'];
                                    $err_msg .= $enum . ' 更新发货记录数量失败 订单号： ' . $item['order_sn'] . '<br>';
                                    $recordError((string)$item['order_sn'], '更新发货明细数量失败');
                                    Db::rollback();
                                    continue;
                                }
                            } else {
                                //写入发货明细
                                $si_data = [];
                                $si_data['ship_id']                = $ship_id;
                                $si_data['order_goods_id']         = $orderGoodsId;
                                $si_data['quantity']               = $item['quantity'];
                                $re = $MallShipInfoModel->insertGetId($si_data);
                                if (!$re) {
                                    $enum++;
                                    $error .= ' > 写入发货明细失败 订单号： ' . $item['order_sn'];
                                    $err_msg .= $enum . ' 写入发货明细失败 订单号： ' . $item['order_sn'] . '<br>';
                                    $recordError((string)$item['order_sn'], '写入发货明细失败');
                                    Db::rollback();
                                    continue;
                                }
                            }
                        } else {
                            //新增发货数据
                            $ship_data = [];
                            $ship_data['express_name'] = $item['express_name'];
                            $ship_data['express_number'] = $item['express_number'];
                            $ship_data['quantity'] = $item['quantity'];
                            $ship_data['ship_time'] = msectime();
                            $ship_data['create_time'] = msectime();
                            $ship_id = $MallShipModel->insertGetId($ship_data);
                            if (empty($ship_id)) {
                                $enum++;
                                $error .= ' > 写入发货记录失败 订单号： ' . $item['order_sn'];
                                $err_msg .= $enum . ' 写入发货记录失败 订单号： ' . $item['order_sn'] . '<br>';
                                $recordError((string)$item['order_sn'], '写入发货记录失败');
                                Db::rollback();
                                continue;
                            }
                            //写入发货与订单关联记录
                            $so_data = [];
                            $so_data['ship_id']                = $ship_id;
                            $so_data['order_id']               = $item['id'];
                            $re = $MallShipOrderModel->insertGetId($so_data);
                            if (!$re) {
                                $enum++;
                                $error .= ' > 写入发货与订单关联记录失败 订单号： ' . $item['order_sn'];
                                $err_msg .= $enum . ' 写入发货与订单关联记录失败 订单号： ' . $item['order_sn'] . '<br>';
                                $recordError((string)$item['order_sn'], '写入发货与订单关联记录失败');
                                Db::rollback();
                                continue;
                            }
                            //写入发货明细
                            $si_data = [];
                            $si_data['ship_id']                = $ship_id;
                            $si_data['order_goods_id']         = $orderGoodsId;
                            $si_data['quantity']               = $item['quantity'];
                            $res = $MallShipInfoModel->insert($si_data);
                            if (!$res) {
                                $enum++;
                                $error .= ' > 写入发货明细失败 订单号： ' . $item['order_sn'];
                                $err_msg .= $enum . ' 写入发货明细失败 订单号： ' . $item['order_sn'] . '<br>';
                                $recordError((string)$item['order_sn'], '写入发货明细失败');
                                Db::rollback();
                                continue;
                            }
                        }

                        # 快递单物流信息
                        $express_code = $MallExpressModel->where('name', $item['express_name'])->value('code');
                        if (empty($express_code)) {
                            $enum++;
                            $error .= ' > 物流公司名称有误，请与系统中快递公司名称一致 订单号： ' . $item['order_sn'] . '，物流公司名称：' . $item['express_name'];
                            $err_msg .= $enum . '  快递公司--' . $item['express_name'] . '--信息系统未录入 订单号： ' . $item['order_sn'] . '<br>';
                            $recordError((string)$item['order_sn'], '快递公司「' . $item['express_name'] . '」系统未录入');
                            Db::rollback();
                            continue;
                        } else {
                            //添加物流信息
                            $e_count = $MallExpressInfoModel->where(['ship_id' => $ship_id])->count();
                            if (!$e_count) {
                                $ei_data = [];
                                $ei_data['type'] = 0;  //类型【0商品订单、1股权兑换】
                                $ei_data['ship_id'] = $ship_id;
                                $ei_data['express_name'] = $item['express_name'];
                                $ei_data['express_number'] = $express_code;
                                $ei_data['courier_number'] = $item['express_number'];
                                $ei_data['status'] = 0;
                                $ei_data['create_time'] = msectime();
                                $ret = $MallExpressInfoModel->insertGetId($ei_data);
                                if (!$ret) {
                                    $enum++;
                                    $error .= ' > 添加物流信息失败 订单号： ' . $item['order_sn'] . '，物流公司名称：' . $item['express_name'];
                                    $err_msg .= $enum . '  添加物流信息失败 订单号： ' . $item['order_sn'] . '，物流公司名称：' . $item['express_name'] . '<br>';
                                    $recordError((string)$item['order_sn'], '添加物流信息失败');
                                    Db::rollback();
                                    continue;
                                }
                            }
                        }

                        //累加订单发货数量
                        $re = $MallOrderModel->where('id',$orderGoods['order_id'])->inc('ship_quantity', $item['quantity'])->update();
                        if (!$re) {
                            $enum++;
                            $error .= ' > 更新订单发货数量错误 订单号：' . $item['order_sn'];
                            $err_msg .= $enum . ' 更新订单发货数量错误 订单号： ' . $item['order_sn'] . '<br>';
                            $recordError((string)$item['order_sn'], '更新订单发货数量错误');
                            Db::rollback();
                            continue;
                        }

                        //更新订单发货时间订单状态
                        //订单状态（0未付款 1已付款待审核 2已付款待发货 3已发货 4已收货）
                        $order_data = ['status' => 3, 'ship_time' => msectime(), 'update_time' => msectime()];
                        $res = $MallOrderModel->where('id', $orderGoods['order_id'])->save($order_data);
                        if (!$res) {
                            $enum++;
                            $error .= ' > 订单更新数据失败 订单号： ' . $item['order_sn'];
                            $err_msg .= $enum . ' 订单更新数据失败 订单号： ' . $item['order_sn'] . '<br>';
                            $recordError((string)$item['order_sn'], '订单更新数据失败');
                            Db::rollback();
                            continue;
                        }
                        //更新明细发货数量
                        $re = $MallOrderGoodsModel->where('id', $orderGoodsId)->inc('ship_quantity', $item['quantity'])->update();
                        if (!$re) {
                            $enum++;
                            $error .= ' > 订单明细更新数据失败 订单号： ' . $item['order_sn'];
                            $err_msg .= $enum . ' 订单明细更新数据失败 订单号： ' . $item['order_sn'] . '<br>';
                            $recordError((string)$item['order_sn'], '订单明细更新数据失败');
                            Db::rollback();
                            continue;
                        }
                        Db::commit();
                        $snum++;
                    } catch (\Exception $ex) {
                        $enum++;
                        setErrLog($error, $ex);
                        Db::rollback();
                        $err_msg .= $enum . '  数据处理异常 订单号： ' . $item['order_sn'] . '<br>';
                        $recordError((string)$item['order_sn'], '数据处理异常：' . $ex->getMessage());
                    }
                }
                $failedTotal = $clsFailed + $enum;   // 分类阶段失败 + 发货阶段失败
                $resultData = [
                    'total'        => $num,
                    'success'      => $snum,
                    'failed'       => $failedTotal,
                    'skipped'      => $skipped,
                    'errors'       => $structuredErrors,
                    'skipped_rows' => $skippedRows,
                ];
                $skipText = $skipped > 0 ? "，跳过（未发运/已发货完成）：{$skipped}条" : '';
                if ($failedTotal > 0) {
                    $err_msg = '问题数据共' . $failedTotal . '条<br>原因如下:' . $err_msg;
                    if ($snum > 0) {
                        return res()->fail("批量发货部分成功!<BR>本次共{$num}条数据。<BR>成功发货{$snum}条，失败：{$failedTotal}条{$skipText}。<BR>" . $err_msg, null, $resultData);
                    } else {
                        return res()->fail("批量发货失败!<BR>本次共{$num}条数据。<BR>成功发货{$snum}条，失败：{$failedTotal}条{$skipText}。<BR>" . $err_msg, null, $resultData);
                    }
                }
                if ($snum === 0) {
                    // 全部被跳过（未发运或已发货完成）：不算失败，提示用户当前无需上传
                    return res()->success($resultData, "未检测到已发运数据：本次共{$num}条数据，全部被跳过（未发运或已发货完成）。");
                }
                $msg = "批量发货成功!<BR>本次共{$num}条数据。<BR>成功发货{$snum}条{$skipText}。";

                return res()->success($resultData, $msg);
            }
            return res()->fail('请选择要上传的文件');
        } catch (\Exception $e) {
            Log::error($e->getMessage());
            return res()->fail('上传异常');
        }
    }

    /**
     * Notes: 发货
     * @param $formData
     * @return \app\common\service\CHttpResponse
     */
    public function shipGoods($formData)
    {
        try {
            $order_id = $formData['order_id'];
            //获取订单信息
            $order_info = $this->model->where('id',$order_id)->find();   //查看当前订单号对应订单是否存在
            $order_info = $order_info ? $order_info->toArray() : [];
            if (empty($order_info)) {
                return res()->fail('订单数据不存在');
            }
            if ($order_info['status'] == 0) {
                return res()->fail('订单未付款');
            }
            if ($order_info['status_cx'] > 0) {
                return res()->fail('订单已被取消,无法发货');
            }
            // 礼包订单标识：决定「可发货明细行」的口径（必须与前端 getGoodsList()/order.js 一致）
            $isGiftOrder = \app\common\service\mall\GiftOrderHelper::isGiftOrder($order_info);
            $OrderGoodsModel = new MallOrderGoods();
            // 剩余可发数量按「可发货明细行」聚合，而非订单级 quantity。
            // 原因：礼包订单下单时只把父行数量累加进 mall_order.quantity，combo 子行数量并未计入；
            // 若沿用订单级口径，发出第一个子行后就可能出现 ship_quantity > quantity，
            // 使剩余数量变成负数，后续子行被误判为「订单已全部发货」而拦截（典型表现：点了发货却没有任何记录）。
            $shippableWhere = [
                ['order_id', '=', $order_id],
                ['is_virtual', '=', 0],
            ];
            $shippableWhere[] = $isGiftOrder ? ['combo_id', '>', 0] : ['combo_id', '=', 0];
            $remaining = 0;
            $shippableRows = $OrderGoodsModel->where($shippableWhere)
                ->field('id,quantity,ship_quantity,refund_quantity')->select();
            if (count($shippableRows) <= 0) {
                // 礼包订单还没补全子明细时最容易踩到：没有任何可发货行，前端却提示发货成功
                return res()->fail($isGiftOrder
                    ? '该礼包订单没有可发货的实物子项，请先点击「一键同步（子明细/兑换码）」补全后再发货'
                    : '该订单没有可发货的商品明细');
            }
            foreach ($shippableRows as $srow) {
                $remaining += (int)sub(sub($srow['quantity'], $srow['ship_quantity'], 0), $srow['refund_quantity'], 0);
            }
            if ($remaining <= 0) {
                return res()->fail('订单已全部发货，请勿重复操作');
            }
            $og_ids = explode(',', (string)($formData['goods_ids'] ?? ''));
            $goods_ship = explode(',', (string)($formData['goods_ship'] ?? ''));
            if (count($og_ids) != count($goods_ship) || count($goods_ship) <= 0) {
                return res()->fail('发货商品数量与商品不匹配');
            }
            $where = [];
            $where[] = ['id','in',$og_ids];
            $where[] = ['order_id','=',$order_id];
            // 指定id字段的值作为索引 返回所有数据
            $og_list = $OrderGoodsModel->where($where)->column('*','id');
            if(empty($og_list)){
                return res()->fail('订单商品数据不存在');
            }
            // 可发货行口径必须与前端「勾选框渲染规则」保持一致：
            //   礼包订单(is_gift) → 主行(combo_id=0)只是礼包壳不参与发货，仅「非虚拟子行」(combo_id>0 && is_virtual=0)发货
            //   普通订单         → 仅主行(combo_id=0)发货；虚拟行凭兑换码交付
            // 旧实现无条件拒绝 combo_id>0，与前端「只允许勾选子行」完全相反，礼包订单必然发货失败。
            foreach ($og_ids as $item) {
                $row = $og_list[$item] ?? [];
                if ((int)($row['is_virtual'] ?? 0) === 1) {
                    return res()->fail('虚拟商品凭兑换码交付，无需发货');
                }
                $isChild = (int)($row['combo_id'] ?? 0) > 0;
                if ($isGiftOrder && !$isChild) {
                    return res()->fail('礼包主商品无需单独发货，请勾选需要发货的礼包子项');
                }
                if (!$isGiftOrder && $isChild) {
                    return res()->fail('礼包子项不支持单独发货，请对主商品行发货');
                }
            }
            //数据检验
            foreach ($og_ids as $key => $item) {
                if (!isset($og_list[$item])) {
                    return res()->fail('发货订单商品不存在');
                }
                $quantity = $goods_ship[$key];
                $good = $og_list[$item];
                $shengyu = sub(sub($good['quantity'] , $good['ship_quantity'],0) , $good['refund_quantity'],0);;
                if ($quantity > $shengyu) {
                    return res()->fail('发货商品数量不匹配');
                }
            }
            $express_code = $formData['express_code'];
            $express_number = $formData['express_number'];
            try {
                $this->executeShip((int)$order_id, $og_ids, array_map('intval', $goods_ship), (string)$express_code, (string)$express_number);
            } catch (AppException $ex) {
                // 回传真实原因，便于定位「提示成功但无记录」类问题
                return res()->fail($ex->getMessage());
            } catch (\Exception $ex) {
                Log::error($ex->getMessage());
                return res()->fail('操作异常：' . $ex->getMessage());
            }
            return res()->success(null, '发货成功');
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 单订单发货核心实现（事务内写发货记录/明细/物流信息并累加发货数量）。
     * shipGoods（单订单发货）与 batchShipByOrders（按订单批量发货）共用，保证发货口径唯一。
     *
     * @param int    $orderId       订单ID
     * @param array  $ogIds         待发货明细行ID（与 $goodsShip 一一对应且顺序一致）
     * @param array  $goodsShip     各行发货数量
     * @param string $expressCode   快递公司编码
     * @param string $expressNumber 快递单号
     * @throws AppException 任一环节失败即抛出，由调用方回传原因
     */
    private function executeShip(int $orderId, array $ogIds, array $goodsShip, string $expressCode, string $expressNumber): void
    {
        $now_time = msectime();
        $totalQuantity = array_sum(array_map('intval', $goodsShip));
        if ($totalQuantity <= 0) {
            throw new AppException('发货数量必须大于0');
        }
        $OrderGoodsModel = new MallOrderGoods();
        $MallShipOrderModel = new MallShipOrder();
        $MallShipModel = new MallShip();
        $MallShipInfoModel = new MallShipInfo();
        $MallExpressModel = new MallExpress();
        $MallExpressInfoModel = new MallExpressInfo();
        $express_name = $MallExpressModel->where(['code' => $expressCode])->value('name');
        if (empty($express_name)) {
            throw new AppException('物流公司信息有误');
        }
        Db::startTrans();
        try {
            //编辑订单表
            $update_data = [];
            $update_data['status'] = 3;
            $update_data['ship_time'] = $now_time;
            $order_where = [];
            $order_where[] = ['id', '=', $orderId];
            $order_where[] = ['status', '>', 0];
            $order_where[] = ['status_cx', '=', 0];
            // 订单级已发数量做上限保护：礼包订单的 quantity 只统计礼包份数（子行数量未计入），
            // 直接累加子行件数会让 ship_quantity > quantity，导致列表 tab（部分发货/待收货）
            // 的 whereColumn 判断把订单「吞掉」。真正的发货进度以明细行 ship_quantity 为准。
            $update_data['ship_quantity'] = Db::raw('LEAST(`ship_quantity`+' . $totalQuantity . ', `quantity`)');
            $re = $this->model->where($order_where)->save($update_data);
            if (!$re) {
                throw new AppException('修改订单失败');
            }
            $ship_data = [];
            $ship_data['express_name'] = $express_name;
            $ship_data['express_number'] = $expressNumber;
            $ship_data['quantity'] = $totalQuantity;
            $ship_data['ship_time'] = $now_time;
            $ship_data['create_time'] = $now_time; // 批量发货有写、单条发货漏写，补齐保证发货记录可追溯
            //写入发货记录
            $ship_id = $MallShipModel->insertGetId($ship_data);
            if (!$ship_id) {
                throw new AppException('写入发货记录失败');
            }
            $so_data = [];
            $so_data['ship_id']                = $ship_id;
            $so_data['order_id']               = $orderId;
            $ret = $MallShipOrderModel->insert($so_data);
            //写入发货与订单关联记录
            if (!$ret) {
                throw new AppException('写入发货与订单关联记录失败');
            }
            //使用提交发货的商品数量
            foreach ($goodsShip as $key => $item) {
                $og_id = $ogIds[$key] ?? 0;
                $result = $OrderGoodsModel->where('id', $og_id)->inc('ship_quantity', $item)->update();
                if (!$result) {
                    throw new AppException('更新订单商品发货数量失败');
                }
                //写入发货明细
                $si_data = [];
                $si_data['ship_id']                = $ship_id;
                $si_data['order_goods_id']         = $og_id;
                $si_data['quantity']               = $item;
                $res = $MallShipInfoModel->insert($si_data);
                if (!$res) {
                    throw new AppException('写入发货明细失败');
                }
            }
            //添加物流信息
            $ei_data = [];
            $ei_data['type'] = 0;  //类型【0商品订单、1股权兑换】
            $ei_data['ship_id'] = $ship_id;
            $ei_data['express_name'] = $express_name;
            $ei_data['express_number'] = $expressCode;
            $ei_data['courier_number'] = $expressNumber;
            $ei_data['status'] = 0;
            $ei_data['create_time'] = $now_time;
            $res = $MallExpressInfoModel->insertGetId($ei_data);
            if (!$res) {
                throw new AppException('添加物流信息失败');
            }
            Db::commit();
        } catch (\Exception $ex) {
            Db::rollback();
            setErrLog('发货事务异常', $ex);
            throw $ex instanceof AppException ? $ex : new AppException('操作异常：' . $ex->getMessage());
        }
    }

    /**
     * 自提发货（支持多商品行批量提交；无需物流信息）
     *
     * 入参：
     *  - items: [{order_goods_id, quantity}, ...]（推荐，多行；同一行重复出现会合并数量）
     *  - 兼容 v4 单行参数：order_goods_id + quantity
     *  - pickup_name / pickup_tel：整批共用的提货人信息
     *
     * 规则：
     *  - 仅实物可发货行（与 getGoodsList/shipGoods 的 need_ship 口径一致）；
     *  - 每行数量 1..该行剩余；整批原子（任一行失败全部回滚）；
     *  - 整单所有需发货行发完：无快递发货记录（纯自提）→ 订单置已完成(5)；
     *    存在快递发货记录（混合单）→ 保持已发货(3)，等用户确认收货。
     *
     * @param array $formData order_id / items / pickup_name / pickup_tel
     * @return \app\common\service\CHttpResponse
     */
    public function selfPickupShip(array $formData)
    {
        try {
            $orderId    = (int)($formData['order_id'] ?? 0);
            $pickupName = trim((string)($formData['pickup_name'] ?? ''));
            $pickupTel  = trim((string)($formData['pickup_tel'] ?? ''));

            if ($orderId <= 0) {
                return res()->fail('参数有误');
            }
            // 提货人姓名 / 手机号均为选填；填写了手机号才校验格式
            if (mb_strlen($pickupName) > 32) {
                return res()->fail('提货人姓名过长（最多 32 个字符）');
            }
            if ($pickupTel !== '' && !preg_match('/^1[3-9]\d{9}$/', $pickupTel)) {
                return res()->fail('提货人手机号格式不正确');
            }

            // 多行入参解析（含旧单行参数兼容）
            $items = $this->parseSelfPickupItems($formData);
            if (empty($items)) {
                return res()->fail('请勾选需要提货的商品');
            }

            $order = $this->model->where('id', $orderId)->whereNull('del_time')->find();
            if (empty($order)) {
                return res()->fail('订单数据不存在');
            }
            $orderArr = $order->toArray();
            if ((int)$orderArr['status'] === 0) {
                return res()->fail('订单未付款');
            }
            if ((int)$orderArr['status_cx'] > 0) {
                return res()->fail('订单已被取消,无法发货');
            }
            if ((int)($orderArr['status_re'] ?? 0) > 0) {
                return res()->fail('订单退款中/已退款,无法发货');
            }
            if (!in_array((int)$orderArr['status'], [2, 3], true)) {
                return res()->fail('当前订单状态不允许发货');
            }

            $isGiftOrder = \app\common\service\mall\GiftOrderHelper::isGiftOrder($orderArr);

            // 一次性取回本次涉及的行，逐行校验（任一行不通过则整批拒绝）
            $rows = (new MallOrderGoods())->whereIn('id', array_keys($items))
                ->where('order_id', $orderId)->whereNull('del_time')
                ->column('*', 'id');
            foreach ($items as $ogId => $qty) {
                $rowArr = $rows[$ogId] ?? null;
                if (empty($rowArr)) {
                    return res()->fail('订单商品数据不存在');
                }
                $goodsName = (string)($rowArr['goods_name'] ?? '');
                if ((int)($rowArr['is_virtual'] ?? 0) === 1) {
                    return res()->fail('虚拟商品凭权益码交付，无需发货');
                }
                $isMain = (int)($rowArr['combo_id'] ?? 0) === 0;
                if ($isGiftOrder && $isMain) {
                    return res()->fail('礼包主商品无需单独发货，请选择需要提货的礼包子项');
                }
                if (!$isGiftOrder && !$isMain) {
                    return res()->fail('礼包子项不支持单独发货');
                }
                $remaining = (int)$rowArr['quantity'] - (int)$rowArr['ship_quantity'] - (int)$rowArr['refund_quantity'];
                if ($remaining <= 0) {
                    return res()->fail('商品「' . $goodsName . '」已全部发货，请勿重复操作');
                }
                if ($qty > $remaining) {
                    return res()->fail('商品「' . $goodsName . '」提货数量不能大于剩余可发数量');
                }
            }

            $result = $this->executeSelfPickupShip($orderId, $items, $pickupName, $pickupTel);
            return res()->success($result, '自提发货成功');
        } catch (AppException $ex) {
            return res()->fail($ex->getMessage());
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常：' . $ex->getMessage());
        }
    }

    /**
     * 解析自提发货明细：items（JSON 字符串 / 数组）+ 旧单行参数兼容，同一行合并数量
     *
     * @param array $formData
     * @return array order_goods_id => quantity
     */
    private function parseSelfPickupItems(array $formData): array
    {
        $raw = $formData['items'] ?? [];
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }

        $items = [];
        if (is_array($raw)) {
            foreach ($raw as $it) {
                if (!is_array($it)) {
                    continue;
                }
                $ogId = (int)($it['order_goods_id'] ?? $it['id'] ?? 0);
                $qty  = (int)($it['quantity'] ?? 0);
                if ($ogId <= 0 || $qty <= 0) {
                    continue;
                }
                $items[$ogId] = ($items[$ogId] ?? 0) + $qty; // 同一行重复提交时合并
            }
        }

        // 兼容 v4 单行参数
        if (empty($items)) {
            $ogId = (int)($formData['order_goods_id'] ?? 0);
            $qty  = (int)($formData['quantity'] ?? 0);
            if ($ogId > 0 && $qty > 0) {
                $items[$ogId] = $qty;
            }
        }

        return $items;
    }

    /**
     * 自提发货核心实现（事务内写「1 条发货记录 + N 条发货明细」并累加各行发货数量）
     *
     * 与 executeShip() 的差异：不校验物流公司、不写 mall_express_info，改为记录提货人信息；
     * 整批一次提交只生成 1 条 mall_ship 记录，明细按商品行拆分到 mall_ship_info。
     *
     * @param int    $orderId
     * @param array  $items      order_goods_id => quantity
     * @param string $pickupName 提货人姓名
     * @param string $pickupTel  提货人手机号
     * @return array{ship_id:int,quantity:int,status:int}
     * @throws AppException
     */
    private function executeSelfPickupShip(int $orderId, array $items, string $pickupName, string $pickupTel): array
    {
        $now = msectime();
        $total = array_sum($items);
        if ($total <= 0) {
            throw new AppException('提货数量必须大于0');
        }

        $MallShipModel      = new MallShip();
        $MallShipOrderModel = new MallShipOrder();
        $MallShipInfoModel  = new MallShipInfo();
        $OrderGoodsModel    = new MallOrderGoods();

        Db::startTrans();
        try {
            // 1) 发货记录（整批 1 条，数量为各行合计）
            $shipId = $MallShipModel->insertGetId([
                'ship_type'      => 1,
                'express_name'   => '自提',
                'express_number' => '',
                'pickup_name'    => $pickupName,
                'pickup_tel'     => $pickupTel,
                'quantity'       => $total,
                'ship_time'      => $now,
                'create_time'    => $now,
            ]);
            if (!$shipId) {
                throw new AppException('写入发货记录失败');
            }
            if (!$MallShipOrderModel->insert(['ship_id' => $shipId, 'order_id' => $orderId])) {
                throw new AppException('写入发货与订单关联记录失败');
            }

            // 2) 逐行写发货明细 + 条件更新已发数量（防止并发超发）
            foreach ($items as $ogId => $qty) {
                if (!$MallShipInfoModel->insert(['ship_id' => $shipId, 'order_goods_id' => $ogId, 'quantity' => $qty])) {
                    throw new AppException('写入发货明细失败');
                }
                $affected = $OrderGoodsModel->where('id', $ogId)
                    ->whereRaw('(`quantity` - `ship_quantity` - `refund_quantity`) >= ' . $qty)
                    ->inc('ship_quantity', $qty)->update();
                if (!$affected) {
                    throw new AppException('更新订单商品发货数量失败（剩余数量不足）');
                }
            }

            // 3) 订单：发货数量上限保护 + 发货时间 + 状态判定
            $status = $this->resolveStatusAfterSelfPickup($orderId);
            $update = [
                'ship_time'     => $now,
                'ship_quantity' => Db::raw('LEAST(`ship_quantity`+' . $total . ', `quantity`)'),
                'status'        => $status,
            ];
            if ($status === 5) {
                $update['rec_time'] = $now; // 纯自提单：整单发完即完成，同时记录签收时间
            }
            $res = $this->model->where(['id' => $orderId, 'status_cx' => 0, 'status_re' => 0])->save($update);
            if (!$res) {
                throw new AppException('修改订单失败');
            }

            Db::commit();

            // 4) 纯自提单已完成：回填奖金锁定起算时间（与用户确认收货同口径）
            //    事务已提交，此处失败不得影响发货结果，故单独兜底
            if ($status === 5) {
                try {
                    (new \app\queue\redis\bonus\CheckBonus())->onOrderSigned($orderId, (int)$now);
                } catch (\Throwable $bonusEx) {
                    setErrLog('自提完成回填奖金锁定时间失败 order_id:' . $orderId, $bonusEx);
                }
            }

            return [
                'ship_id'     => (int)$shipId,
                'quantity'    => (int)$total,
                'status'      => $status,
                'status_name' => $status === 5 ? '已完成' : '已发货',
            ];
        } catch (\Exception $ex) {
            Db::rollback();
            setErrLog('自提发货事务异常', $ex);
            throw $ex instanceof AppException ? $ex : new AppException('操作异常：' . $ex->getMessage());
        }
    }

    /**
     * 自提发货后的订单状态判定
     *
     * 返回：3=已发货（仍有未发 / 混合单待用户确认收货）；5=已完成（纯自提单整单发完）
     *
     * @param int $orderId
     * @return int
     */
    private function resolveStatusAfterSelfPickup(int $orderId): int
    {
        $order = $this->model->where('id', $orderId)->field('id,is_gift,goods_type')->find();
        if (empty($order)) {
            return 3;
        }
        $isGiftOrder = \app\common\service\mall\GiftOrderHelper::isGiftOrder($order->toArray());

        $rows = (new MallOrderGoods())->where('order_id', $orderId)->whereNull('del_time')
            ->field('combo_id,is_virtual,quantity,ship_quantity,refund_quantity')
            ->select()->toArray();
        $remaining = 0;
        foreach ($rows as $r) {
            $isMain  = (int)($r['combo_id'] ?? 0) === 0;
            $virtual = (int)($r['is_virtual'] ?? 0) === 1;
            $needShip = $isGiftOrder ? (!$isMain && !$virtual) : ($isMain && !$virtual);
            if (!$needShip) {
                continue;
            }
            $remaining += (int)$r['quantity'] - (int)$r['ship_quantity'] - (int)$r['refund_quantity'];
        }
        if ($remaining > 0) {
            return 3;
        }

        // 整单已发完：存在快递发货记录则为混合单，保持「已发货」等用户确认收货
        $hasExpress = (new MallShip())->alias('s')
            ->join(['mall_ship_order' => 'so'], 'so.ship_id = s.id', 'inner')
            ->where('so.order_id', $orderId)
            ->where('s.ship_type', 0)
            ->whereNull('s.del_time')
            ->count();
        return (int)$hasExpress > 0 ? 3 : 5;
    }

    /**
     * 订单各行自提件数映射（order_goods_id => 自提件数）
     *
     * @param int $orderId
     * @return array
     */
    private function mapSelfPickupQuantity(int $orderId): array
    {
        $rows = (new MallShipInfo())->alias('si')
            ->join(['mall_ship' => 's'], 's.id = si.ship_id', 'inner')
            ->join(['mall_ship_order' => 'so'], 'so.ship_id = s.id', 'inner')
            ->where('so.order_id', $orderId)
            ->where('s.ship_type', 1)
            ->whereNull('s.del_time')
            ->group('si.order_goods_id')
            ->field('si.order_goods_id, SUM(si.quantity) AS qty')
            ->select()->toArray();
        $map = [];
        foreach ($rows as $r) {
            $map[(int)$r['order_goods_id']] = (int)$r['qty'];
        }
        return $map;
    }

    /**
     * 订单自提记录（后台详情展示，含提货人信息）
     *
     * @param int $orderId
     * @return array
     */
    private function listSelfPickupRecords(int $orderId): array
    {
        $rows = (new MallShip())->alias('s')
            ->join(['mall_ship_order' => 'so'], 'so.ship_id = s.id', 'inner')
            ->where('so.order_id', $orderId)
            ->where('s.ship_type', 1)
            ->whereNull('s.del_time')
            ->field('s.id,s.pickup_name,s.pickup_tel,s.quantity,s.ship_time')
            ->order('s.id', 'desc')
            ->select()->toArray();
        if (empty($rows)) {
            return [];
        }

        $itemsMap = $this->mapShipItemDetails(array_column($rows, 'id'));

        foreach ($rows as &$r) {
            $r['ship_time_str'] = (int)$r['ship_time'] > 0
                ? date('Y-m-d H:i:s', (int)substr((string)$r['ship_time'], 0, 10))
                : '';
            $r['items'] = $itemsMap[(int)$r['id']] ?? [];
        }
        unset($r);
        return $rows;
    }

    /**
     * 发货单商品明细映射（ship_id => [{goods_name, key_name, quantity}]）
     *
     * 供「自提记录」与「物流信息」共用，保证两处展示口径一致：
     *  - 一次批量查询 mall_ship_info，避免逐条 N+1；
     *  - LEFT JOIN 订单明细快照：明细被删除/历史数据缺失时仍保留发货记录，
     *    名称由前端回退展示（商品已删除）。
     *
     * @param array $shipIds 发货单ID列表
     * @return array
     */
    private function mapShipItemDetails(array $shipIds): array
    {
        $shipIds = array_values(array_filter(array_map('intval', $shipIds)));
        if (empty($shipIds)) {
            return [];
        }
        $rows = (new MallShipInfo())->alias('si')
            ->join(['mall_order_goods' => 'og'], 'og.id = si.order_goods_id', 'left')
            ->whereIn('si.ship_id', $shipIds)
            ->field('si.ship_id,si.order_goods_id,si.quantity,og.goods_name,og.key_name')
            ->order(['si.ship_id' => 'desc', 'si.order_goods_id' => 'asc'])
            ->select()->toArray();

        $map = [];
        foreach ($rows as $r) {
            $map[(int)$r['ship_id']][] = [
                'order_goods_id' => (int)$r['order_goods_id'],
                'goods_name'     => (string)($r['goods_name'] ?? ''),
                'key_name'       => (string)($r['key_name'] ?? ''),
                'quantity'       => (int)$r['quantity'],
            ];
        }
        return $map;
    }

    /**
     * 按订单批量发货：对勾选的多个订单，按「可发货商品行」的全额剩余数量一次性发货。
     * 每单独立事务，互不影响；返回逐单结果，便于前端展示成功/失败原因。
     *
     * 入参 items: [{order_id:int, express_code:string, express_number:string}, ...]
     *
     * @param array $items 发货项列表
     * @return \app\common\service\CHttpResponse
     */
    public function batchShipByOrders(array $items)
    {
        // 归一化：按 order_id 去重（同一订单只处理一次，取最后一次传入的快递信息）
        $normalized = [];
        foreach ($items as $it) {
            if (!is_array($it)) {
                continue;
            }
            $oid = (int)($it['order_id'] ?? 0);
            if ($oid <= 0) {
                continue;
            }
            $normalized[$oid] = [
                'order_id'       => $oid,
                'express_code'   => trim((string)($it['express_code'] ?? '')),
                'express_number' => trim((string)($it['express_number'] ?? '')),
            ];
        }
        if (empty($normalized)) {
            return res()->fail('请至少选择一个订单');
        }
        $orderIds = array_keys($normalized);

        // 预取订单与可发货明细行，避免循环内 N+1 查询
        $orders = $this->model->whereIn('id', $orderIds)->whereNull('del_time')->column('*', 'id');
        $ogRows = (new MallOrderGoods())->whereIn('order_id', $orderIds)->whereNull('del_time')
            ->field('id,order_id,combo_id,is_virtual,quantity,ship_quantity,refund_quantity')
            ->select()->toArray();
        $ogByOrder = [];
        foreach ($ogRows as $r) {
            $ogByOrder[(int)$r['order_id']][] = $r;
        }
        // 快递编码 => 名称（一次查询，全量复用）
        $expressNameMap = (new MallExpress())->column('name', 'code');

        $results = [];
        $success = 0;
        $failed = 0;
        foreach ($normalized as $oid => $item) {
            $order = $orders[$oid] ?? null;
            $orderSn = (string)($order['order_sn'] ?? $oid);
            try {
                if (empty($order)) {
                    throw new AppException('订单不存在');
                }
                if ((int)($order['status_cx'] ?? 0) > 0) {
                    throw new AppException('订单已被取消');
                }
                if ((int)($order['status'] ?? 0) === 0) {
                    throw new AppException('订单未付款');
                }
                if (!in_array((int)($order['status'] ?? 0), [2, 3], true)) {
                    throw new AppException('该订单不在待发货/部分发货状态');
                }
                if ($item['express_code'] === '') {
                    throw new AppException('请选择快递公司');
                }
                if ($item['express_number'] === '') {
                    throw new AppException('请填写快递单号');
                }
                if (empty($expressNameMap[$item['express_code']])) {
                    throw new AppException('物流公司不存在');
                }
                // 可发货行口径与 getGoodsList()/shipGoods() 完全一致：
                //   礼包订单 → 仅非虚拟子行(combo_id>0)；普通订单 → 仅非虚拟主行(combo_id=0)
                $isGiftOrder = \app\common\service\mall\GiftOrderHelper::isGiftOrder($order);
                $ogIds = [];
                $goodsShip = [];
                foreach (($ogByOrder[$oid] ?? []) as $r) {
                    $isChild = (int)$r['combo_id'] > 0;
                    $needShip = $isGiftOrder ? $isChild : !$isChild;
                    if (!$needShip || (int)$r['is_virtual'] === 1) {
                        continue;
                    }
                    $remain = (int)$r['quantity'] - (int)$r['ship_quantity'] - (int)$r['refund_quantity'];
                    if ($remain <= 0) {
                        continue;
                    }
                    $ogIds[] = (int)$r['id'];
                    $goodsShip[] = $remain;
                }
                if (empty($ogIds)) {
                    throw new AppException($isGiftOrder
                        ? '无可发货的实物子项（可先一键同步补全子明细）'
                        : '无可发货的商品明细');
                }
                $this->executeShip($oid, $ogIds, $goodsShip, $item['express_code'], $item['express_number']);
                $success++;
                $results[] = [
                    'order_id' => $oid,
                    'order_sn' => $orderSn,
                    'ok'       => true,
                    'msg'      => '发货成功',
                    'quantity' => array_sum($goodsShip),
                ];
            } catch (\Exception $ex) {
                $failed++;
                $results[] = [
                    'order_id' => $oid,
                    'order_sn' => $orderSn,
                    'ok'       => false,
                    'msg'      => $ex->getMessage(),
                ];
            }
        }
        $total = count($normalized);
        $data = ['total' => $total, 'success' => $success, 'failed' => $failed, 'results' => $results];
        if ($failed > 0) {
            $msg = $success > 0
                ? "批量发货完成：成功{$success}个，失败{$failed}个"
                : "批量发货失败：共{$total}个订单均未发货成功";
            return res()->fail($msg, null, $data);
        }
        return res()->success($data, "批量发货成功，共{$total}个订单");
    }

    public function getMallArea()
    {
        $MallAreaModel = new MallArea();
        $areaList = $MallAreaModel->field('id,area_code,area_name')->select();
        if($areaList){
            $areaList = $areaList->toArray();
            $shop_area = [
                'id' => -1,
                'area_code' => 'shop',
                'area_name' => '商城',
            ];
            // 在数组前面插入元素
            array_unshift($areaList, $shop_area);
        }
        return res()->success($areaList);
    }

    /**
     * 快递公司下拉数据源（批量发货页使用）
     * @return array [{id, code, name}, ...]
     */
    public function getExpressOptions(): array
    {
        $list = (new MallExpress())->whereNull('del_time')
            ->field('id,code,name')
            ->order('id', 'asc')
            ->select();
        return $list ? $list->toArray() : [];
    }

    /**
     * 导出发货明细（批量发货「步骤1」使用）
     *
     * 列顺序与上传模板保持一致，导出的 CSV 可直接填写后回传上传：
     *   1 订单号 / 2 订单明细ID / 3 发货数量(=待发数量) / 4 快递公司(待填) / 5 快递单号(待填)
     *   6 店铺 / 7 商品名称 / 8 商品规格 / 9 收件人 / 10 收件人电话 / 11 收件人地址
     *
     * 重要：前端 layui `table.exportFile(title, data)` 按「title 数组下标 ↔ 对象键插入顺序」
     * 一一对应取值，且 Excel::fromExcel 按「列序号」读取，故：
     *   - 本方法返回数组的键顺序 = 前端 title 数组顺序，且不可随意调整；
     *   - 前 5 列顺序必须与上传模板表头完全一致。
     *
     * @param array $orderIds 订单ID范围（空=全部待发货订单）
     * @return array
     */
    public function getExportShipJsonList(array $orderIds = []): array
    {
        $OrderGoodsModel = new MallOrderGoods();
        $list = $OrderGoodsModel->selectOrderExcelList($orderIds);
        $return_list = [];
        if ($list) {
            $RegionModel = new Region();
            foreach ($list as $key => $item) {
                $address = $RegionModel->getAreaNameStr($item['shipping_area']);
                $address = $address . $item['shipping_address'] . $item['shipping_house'];
                $return_list[$key] = [
                    'order_sn'       => $item['order_sn'],
                    'og_id'          => $item['og_id'],
                    'wait_quantity'  => $item['og_wait_quantity'],
                    'express_name'   => '',
                    'express_number' => '',
                    'shop_name'      => $item['shop_name'] ?? '',
                    'goods_name'     => $item['goods_name'],
                    'key_name'       => $item['key_name'],
                    'shipping_name'  => $item['shipping_name'],
                    'shipping_tel'   => $item['shipping_tel'],
                    'address'        => $address,
                ];
            }
        }
        return $return_list;
    }

    /**
     * 操作使用
     * @param $order_id
     * @return \app\common\service\CHttpResponse
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function useOrder($order_id)
    {
        //获取订单信息
        $order_info = $this->model->where('id',$order_id)->find();   //查看当前订单号对应订单是否存在
        if(!$order_info){
            return res()->fail( '订单不存在'); //操作异常
        }
        if($order_info->used !== 0 || $order_info->status < 2 || !\app\common\service\mall\GiftOrderHelper::isGiftOrder($order_info)){
            return res()->fail( '该订单不符合该操作'); //操作异常
        }
        $order_info->used = 1;
        $order_info->used_time = msectime();
        $res = $order_info->save();
        if(!$res){
            return res()->fail( '操作使用失败'); //操作异常
        }
        return res()->success([], '操作使用成功');
    }

    /**
     * 解析支付记录（「支付记录 → 查看订单」页共用）
     *
     * 参数优先级：支付记录ID（新，支付记录列表按钮按 id 传参） > 业务单号 from_id（兼容旧链接）。
     * 返回值附加 order_type_name，供页面头部展示"订单类型"。
     *
     * @param int $payRecordId
     * @param string $fromId
     * @return array 支付记录（未找到返回空数组）
     */
    public function resolvePayRecord(int $payRecordId, string $fromId): array
    {
        $model = new PayRecord();
        if ($payRecordId > 0) {
            $record = $model->where('id', $payRecordId)->find();
        } elseif ($fromId !== '') {
            $record = $model->where('from_id', $fromId)->order('id', 'desc')->find();
        } else {
            return [];
        }
        if (empty($record)) {
            return [];
        }
        $record = $record->toArray();
        $record['order_type_name'] = $this->payRecordOrderTypeName($record);
        return $record;
    }

    /**
     * 支付记录对应的业务订单列表
     *
     * 按支付记录的来源表分派：商城 mall_order（含合单）、课程 course_order。
     *
     * @param array $payRecord resolvePayRecord() 的结果
     * @param string $fallbackFromId 未解析到支付记录时的回退业务单号（兼容历史链接）
     * @return \app\common\service\CHttpResponse
     */
    public function getPayOrdersList(array $payRecord, string $fallbackFromId = '')
    {
        $fromTable = (string)($payRecord['from_table'] ?? '');
        $fromId = (string)($payRecord['from_id'] ?? $fallbackFromId);

        if ($fromTable === 'course_order') {
            return $this->getCoursePayOrders($fromId);
        }
        return $this->getMallPayOrders($fromId);
    }

    /**
     * 支付记录业务类型文案（商城订单 / 课程订单）
     */
    private function payRecordOrderTypeName(array $payRecord): string
    {
        if (empty($payRecord['from_table'])) {
            return '';
        }
        return $payRecord['from_table'] === 'course_order' ? '课程订单' : '商城订单';
    }

    //支付信息对应订单列表（商城 mall_order）
    private function getMallPayOrders(string $fromId)
    {
        $areaArr = (new MallArea())->column('area_name','area_code');
        if($areaArr){
            $areaArr['shop'] = '商城';
        }
        $statusArr = arrConfig()->getParam('order_status');

        $listModel = $this->model->withJoin(['user','storeInfo'])->order(['create_time'=>'asc']);
        // 业务单号可能是合单号或其子订单号（支付记录 from_id 两种形态都可能存在），两种都要命中
        if ($fromId !== '') {
            $listModel->where(function ($query) use ($fromId) {
                $query->where('order_sn', $fromId)->whereOr('merge_order_no', $fromId);
            });
        }

        $result = $listModel->paginate(10)
            ->each(function ($item) use ($statusArr,$areaArr){
                /** @var MallOrder $item */
                $item['store_name'] = '';
                $item['order_type'] = 'shop';
                $item['order_type_name'] = '商城订单';
                $item['de_money'] = $item['de_coupon']+$item['de_points']+$item['de_reduce'];
                $item['ship_remaining'] = sub(sub($item['quantity'] , $item['ship_quantity'],0) , $item['refund_quantity'],0);
                // 展示态映射（已完成 5→9；取消/退款态优先）
                $item['status'] = $this->mapOrderDisplayStatus($item);
                $item['status_name'] = $statusArr[$item['status']] ?? '';
            });
        return res()->success($result);
    }

    /**
     * 「查看订单」列表（课程 course_order）
     *
     * 课程订单无合单、无物流/退款：一个支付记录对应一张课程订单（from_id = course_order.order_sn）。
     */
    private function getCoursePayOrders(string $orderSn)
    {
        $statusMap = CourseOrder::STATUS_MAP;
        // 关联字段裁剪：仅取展示所需的用户信息，避免 users 敏感列进入结果集
        $list = (new CourseOrder())
            ->withJoin(['user' => ['id', 'username', 'mobile', 'email']], 'LEFT')
            ->where('course_order.order_sn', $orderSn)
            ->whereNull('course_order.del_time')
            ->order('course_order.create_time', 'desc')
            ->paginate(10);
        if ($list && method_exists($list, 'items')) {
            foreach ($list->items() as $item) {
                $item['order_type'] = 'course';
                $item['order_type_name'] = '课程订单';
                $item['status_name'] = $statusMap[(int)$item['status']] ?? '';
            }
        }
        return res()->success($list);
    }

    /**
     * Notes: 后台修改收货地址（未发货前可修改）
     * @param $id
     * @param $data
     * @return \app\common\service\CHttpResponse
     */
    public function editAddress($id, $data)
    {
        try {
            if (empty($id)) {
                return res()->fail('无效操作');
            }
            if (empty($data['shipping_name']) || empty($data['shipping_tel'])
                || empty($data['shipping_area']) || empty($data['shipping_address'])) {
                return res()->fail('收货人、电话、地区、详细地址均不能为空');
            }
            if (!preg_match('/^1[3-9]\d{9}$/', $data['shipping_tel'])) {
                return res()->fail('请输入正确的收货人手机号');
            }

            $where = ['id' => $id];
            // 若后台启用了店铺数据隔离，需在此追加 shop_id 条件，避免越权修改其他店铺订单
            // $where['shop_id'] = $this->adminShopId;
            $o_info = $this->model->where($where)->find();
            if (empty($o_info)) {
                return res()->fail('订单不存在或无权限');
            }
            // 未发货前：取消态/退款态或已发货(status>=3)不允许修改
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
                'update_time'      => time(),
            ];
            $re = $this->model->where($where)->save($save);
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