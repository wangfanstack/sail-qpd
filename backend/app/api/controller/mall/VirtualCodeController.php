<?php

namespace app\api\controller\mall;

use app\api\controller\BaseController;
use app\common\service\mall\VirtualCodeService;

/**
 * 虚拟商品兑换码（用户端）
 */
class VirtualCodeController extends BaseController
{
    /**
     * Notes: 兑换码核销
     * POST /api/mall/virtual-code/redeem
     * 参数：code 兑换码（必填）、action 核销动作标识（可选，预留）
     */
    public function redeem()
    {
        $data = $this->request->postMore([
            ['code', ''],
            ['action', ''],
        ]);
        $result = VirtualCodeService::redeem((string)$data['code'], (int)($this->userId ?? 0));
        if (!$result['ok']) {
            $this->result(res()->fail($result['msg']));
        }
        $this->result(res()->success($result['data'], $result['msg']));
    }

    /**
     * Notes: 我的兑换码列表（订单维度汇总，供「我的卡券」页）
     * GET /api/mall/virtual-code/list
     * 参数：order_id 可选（传则只取该订单），不传则取当前用户全部兑换码
     */
    public function list()
    {
        list($order_id, $page, $limit) = $this->request->getMore([
            ['order_id', 0],
            ['page', 1],
            ['limit', 10],
        ], true);
        $uid = (int)($this->userId ?? 0);
        $model = new \app\api\model\mall\MallOrderVirtualCode();
        $where = [];
        if ((int)$order_id > 0) {
            $where[] = ['c.order_id', '=', (int)$order_id];
        }
        try {
            $list = $model->alias('c')
                ->join(['mall_order' => 'o'], 'c.order_id = o.id and o.del_time is null', 'left')
                ->where('o.uid', $uid)
                ->where($where)
                ->field('c.*')
                ->order('c.id', 'desc')
                ->page((int)$page, (int)$limit)
                ->select();
            $list = $list ? $list->toArray() : [];
            foreach ($list as $k => $item) {
                $list[$k]['status_name'] = (int)$item['status'] === VirtualCodeService::STATUS_USED
                    ? '已使用' : ((int)$item['status'] === VirtualCodeService::STATUS_VOIDED ? '已作废' : '未使用');
            }
            $this->result(res()->success($list, '获取成功'));
        } catch (\Exception $ex) {
            $this->result(res()->fail('操作异常'));
        }
    }
}
