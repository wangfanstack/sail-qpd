<?php

namespace app\common\model\finance;

use app\common\model\BaseModel;

/**
 * finance_bonus_refund 退款奖金回滚台账
 * @property integer $id
 * @property integer $order_id 订单id
 * @property integer $return_id 退货申请id(唯一防重)
 * @property float $refund_pv 退款商品PV
 * @property float $order_total_pv 订单总PV
 * @property float $ratio 回滚比例
 * @property float $total_rollback 扣回总额
 * @property integer $admin_id 操作管理员id
 * @property string $admin_name 操作管理员名
 * @property integer $create_time 创建时间(毫秒)
 */
class FinanceBonusRefund extends BaseModel
{
    protected $table = 'finance_bonus_refund';

    /**
     * 禁用软删除。
     *
     * 本表是退款回滚审计台账（return_id 唯一防重），业务上不执行删除，无需软删除；
     * 显式关闭还可避免查询依赖 del_time 列是否存在（该列历史上缺失，已由
     * sql/patch_finance_bonus_refund_del_time_20261016.sql 补齐以对齐库结构约定）。
     *
     * @var bool
     */
    protected $deleteTime = false;
}
