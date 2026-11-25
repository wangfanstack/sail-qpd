<?php

namespace app\admin\controller\mall;

use app\admin\controller\BaseController;
use app\admin\service\mall\OrderService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class OrderController extends BaseController
{
    use CurdController;

    #[Inject]
    protected OrderService $service;

    public function index()
    {
        $orderTab = arrConfig()->getParam('order_tab');
        $this->assign('tabArr', $orderTab);
        // 列表页「批量发货（已选）」弹窗所需的快递公司下拉数据源
        $this->assign('company', $this->service->getExpressOptions());
        if ($this->request->isAjax()) {
            $list = $this->service->getList($this->request->get());
            $this->result($list);
        }
        return $this->fetch();
    }

    /**
     * 订单一键同步（幂等）：补全历史礼包订单子明细 + 补发虚拟子项兑换码
     * POST /admin/mall/order/sync_virtual  参数：order_id（单ID或逗号分隔多ID）
     */
    public function sync_virtual()
    {
        $this->checkPostRequest();
        $raw = $this->request->post('order_id', '');
        $ids = is_array($raw) ? $raw : explode(',', (string)$raw);
        $this->result($this->service->syncOrderGift($ids));
    }

    public function info()
    {
        $info = $this->service->getInfo($this->request->get('id'));//订单信息
        $this->assign('info', $info['info']);//订单基本信息
        $this->assign('express', $info['express']);//订单物流信息
        $this->assign('company', $info['company']);//物流公司
        if ($this->request->isAjax()) {
            $list = $this->service->getGoodsList($this->request->get('id'));//订单商品列表
            $this->result($list);
        }
        return $this->fetch();
    }

    public function cancel()
    {
        $admin = $this->admin;
        $id = $this->request->input('id');
        $this->checkPostRequest();
        $result = $this->service->orderCancel($admin, $id);
        $this->result($result);
    }

    public function sync_express()
    {
        $id = $this->request->input('id');
        $this->checkPostRequest();
        $result = $this->service->syncExpress($id);
        $this->result($result);
    }

    /**
     * 解析订单ID范围参数（支持逗号分隔字符串 / 数组）
     * @param mixed $raw
     * @return array 去重后的正整数ID列表
     */
    private function parseOrderIds($raw): array
    {
        if (is_array($raw)) {
            $ids = $raw;
        } else {
            $ids = explode(',', (string)$raw);
        }
        $ids = array_map('intval', $ids);
        $ids = array_values(array_unique(array_filter($ids, function ($v) {
            return $v > 0;
        })));
        return $ids;
    }

    /**
     * Notes: 上传已发货商品明细（无参独立页面：可刷新/收藏/隔天再传，无需在订单列表勾选订单）
     * POST 上传：excelFile
     * @return mixed
     */
    public function batch_ship()
    {
        if($this->request->isPost()){
            $file = $this->request->file('excelFile');
            $this->result($this->service->BatchShipPost($file));
        }
        return $this->fetch();
    }

    /**
     * 按勾选订单批量发货
     * POST /admin/mall/order/batch-ship-orders
     * 参数 items: JSON 数组 [{order_id, express_code, express_number}, ...]
     */
    public function batch_ship_orders()
    {
        $this->checkPostRequest();
        $raw = $this->request->post('items', '');
        if (is_string($raw)) {
            $items = json_decode($raw, true);
        } else {
            $items = $raw;
        }
        if (!is_array($items)) {
            $items = [];
        }
        $this->result($this->service->batchShipByOrders($items));
    }

    /**
     * Notes: 发货
     */
    public function ship_goods()
    {
        if ($this->request->isAjax()) {
            $data = $this->request->post();
            // 必须回传 Service 的失败结果：早期实现丢弃返回值直接 success()，
            // 导致任何校验失败/事务回滚都被前端当成「发货成功」
            $this->result($this->service->shipGoods($data));
        }
        return $this->fetch();
    }

    /**
     * Notes: 自提发货（支持多商品行批量提交；无需物流信息）
     * POST /admin/mall/order/self-pickup-ship
     * 参数：order_id、items[{order_goods_id,quantity}]、pickup_name、pickup_tel
     *       （兼容单行旧参数 order_goods_id + quantity）
     */
    public function self_pickup_ship()
    {
        $this->checkPostRequest();
        $this->result($this->service->selfPickupShip($this->request->post()));
    }

    /**
     * Notes: 修改收货地址（未发货前）
     */
    public function editAddress()
    {
        if ($this->request->isAjax()) {
            $data = $this->request->post();
            $result = $this->service->editAddress($data['id'] ?? 0, $data);
            $this->result($result);
        }
        $this->error('非法请求');
    }

    public function used_order()
    {
        $order_id  = $this->request->input('id');
        $result = $this->service->useOrder($order_id);
        $this->result($result);
    }
    public function getMallArea()
    {
        $list = $this->service->getMallArea();
        $this->result($list);
    }

    /**
     * 导出发货明细（批量发货「步骤1」）
     * POST 参数：order_ids（逗号分隔，空=全部待发货订单）
     */
    public function exportShipOrderList()
    {
        if ($this->request->isAjax()) {
            $orderIds = $this->parseOrderIds($this->request->post('order_ids', $this->request->get('order_ids', '')));
            $this->result($this->service->getExportShipJsonList($orderIds));
        }
        return $this->fetch();
    }

    public function pay_orders()
    {
        $get = $this->request->get();
        $id = (int)($get['id'] ?? 0);                // 支付记录ID（新参数，优先）
        $from_id = (string)($get['from_id'] ?? '');  // 业务单号（兼容旧链接）

        // 支付记录解析：列表按 from_table 分派（商城 mall_order / 课程 course_order），页面头部展示单号与类型
        $payRecord = $this->service->resolvePayRecord($id, $from_id);

        if ($this->request->isAjax()) {
            $list = $this->service->getPayOrdersList($payRecord, $from_id);
            $this->result($list);
        }
        $this->assign('from_id', $payRecord['from_id'] ?? $from_id);
        $this->assign('order_type', (($payRecord['from_table'] ?? '') === 'course_order') ? 'course' : 'shop');
        $this->assign('order_type_name', $payRecord['order_type_name'] ?? '');
        return $this->fetch();
    }
}