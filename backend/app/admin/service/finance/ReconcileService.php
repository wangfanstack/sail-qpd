<?php
/**
 * 对账差异台账（huifu_reconcile_diff）后台服务
 *
 * 数据来源：php webman huifu:reconcile（日终四段对账）
 * 职责：列表查询（含提现单上下文）、关闭差异（人工核账后置 2）
 */

namespace app\admin\service\finance;

use app\admin\service\BaseService;
use think\facade\Db;

class ReconcileService extends BaseService
{
    /** 差异类型 */
    public const DIFF_TYPES = [
        1 => '单边账',
        2 => '金额不符',
        3 => '本地账不平',
        4 => '回冲异常',
    ];

    /** 处理状态 */
    public const STATUS = [
        0 => '待处理',
        1 => '处理中',
        2 => '已关闭',
    ];

    /**
     * 列表
     *
     * @param array $data page/limit/bill_date/status/diff_type/local_id
     * @return \app\common\service\CHttpResponse
     */
    public function getList($data)
    {
        $limit = (int)($data['limit'] ?? 20);
        $limit = $limit > 0 && $limit <= 200 ? $limit : 20;

        $query = Db::table('huifu_reconcile_diff');

        // 兼容 layui 表格约定的 where[...] 与直接传参两种形式
        // （项目 buildTableParames 解析的是 $data['where']，直接读顶层键会永远为空）
        $filter = array_merge((array)($data['where'] ?? []), $data);

        $billDate = trim((string)($filter['bill_date'] ?? ''));
        if ($billDate !== '') {
            $query = $query->where('bill_date', $billDate);
        }
        $status = $filter['status'] ?? '';
        if ($status !== '' && $status !== null) {
            $query = $query->where('status', (int)$status);
        }
        $diffType = $filter['diff_type'] ?? '';
        if ($diffType !== '' && $diffType !== null) {
            $query = $query->where('diff_type', (int)$diffType);
        }
        $localId = trim((string)($filter['local_id'] ?? ''));
        if ($localId !== '') {
            $query = $query->where('local_id', (int)$localId);
        }

        $result = $query->order('id', 'desc')->paginate($limit);

        // 补充提现单上下文（订单号/用户/金额/通道状态），避免运维再翻库
        $ids = [];
        foreach ($result as $row) {
            $ids[] = (int)$row['local_id'];
        }
        $orders = [];
        if ($ids !== []) {
            $list = Db::table('finance_withdraw')
                ->whereIn('id', array_unique($ids))
                ->field('id,order_sn,uid,username,amount,finish,remit_status,channel')
                ->select()->toArray();
            foreach ($list as $o) {
                $orders[(int)$o['id']] = $o;
            }
        }

        return res()->success($result->each(function ($item) use ($orders) {
            $item = (array)$item;
            $oid = (int)($item['local_id'] ?? 0);
            $o = $orders[$oid] ?? null;
            $item['diff_type_text'] = self::DIFF_TYPES[(int)$item['diff_type']] ?? ('类型' . $item['diff_type']);
            $item['status_text'] = self::STATUS[(int)$item['status']] ?? ('状态' . $item['status']);
            $item['order_sn'] = $o['order_sn'] ?? '';
            $item['order_uid'] = $o['uid'] ?? 0;
            $item['order_username'] = $o['username'] ?? '';
            $item['order_finish'] = $o['finish'] ?? '';
            $item['order_remit_status'] = $o['remit_status'] ?? '';
            $item['amount_diff'] = number_format((float)($item['amount_diff'] ?? 0), 2, '.', '');
            $item['close_time_text'] = !empty($item['close_time']) ? date('Y-m-d H:i:s', (int)($item['close_time'] / 1000)) : '';
            $item['create_time_text'] = !empty($item['create_time']) ? date('Y-m-d H:i:s', (int)($item['create_time'] / 1000)) : '';
            return $item;
        }));
    }

    /**
     * 关闭差异（人工核账后）
     *
     * @param array $admin 当前管理员
     * @param array $data id / remark
     * @return \app\common\service\CHttpResponse
     */
    public function close($admin, $data)
    {
        $id = (int)($data['id'] ?? 0);
        $remark = trim((string)($data['remark'] ?? ''));
        if ($id <= 0) {
            return res()->fail('参数错误');
        }
        if ($remark === '') {
            return res()->fail('请填写处理说明');
        }

        $row = Db::table('huifu_reconcile_diff')->where('id', $id)->find();
        if (empty($row)) {
            return res()->fail('记录不存在');
        }
        if ((int)$row['status'] === 2) {
            return res()->fail('该差异已关闭');
        }

        Db::table('huifu_reconcile_diff')->where('id', $id)->where('status', '<>', 2)->update([
            'status'     => 2,
            'handler'    => mb_substr((string)($admin['name'] ?? ($admin['username'] ?? '')), 0, 36),
            'remark'     => mb_substr($remark, 0, 250),
            'close_time' => msectime(),
            'update_time' => msectime(),
        ]);

        return res()->success(null, '已关闭');
    }
}
