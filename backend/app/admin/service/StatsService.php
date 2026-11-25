<?php

namespace app\admin\service;

use app\common\model\Users;
use app\common\model\mall\MallOrder;
use app\common\model\mall\MallOrderGoods;
use app\common\model\pay\PayRecord;
use app\common\model\finance\FinanceEarnings;
use app\common\model\user\UserAccount;
use app\common\model\finance\FinanceWithdraw;
use think\facade\Db;

/**
 * 管理后台综合统计仪表板服务
 * 统一聚合会员 / 订单收款 / 收款渠道 / 奖项支出 / 余额提现 五大模块指标
 */
class StatsService
{
    /**
     * 时间区间（毫秒时间戳），null 表示不限制
     * @var array|null
     */
    protected $range = null;

    /**
     * 构造并设定时间范围
     * @param int|null $start 起始毫秒时间戳
     * @param int|null $end   结束毫秒时间戳
     */
    public function __construct($start = null, $end = null)
    {
        if ($start !== null || $end !== null) {
            $this->range = [
                'start' => (int)$start,
                'end'   => (int)$end,
            ];
        }
    }

    /**
     * 给查询附加时间区间条件
     * @param \think\db\Query $query
     * @param string          $field 时间字段名
     */
    protected function applyTime($query, $field)
    {
        if (!$this->range) {
            return;
        }
        if ($this->range['start'] > 0) {
            $query->where($field, '>=', $this->range['start']);
        }
        if ($this->range['end'] > 0) {
            $query->where($field, '<=', $this->range['end']);
        }
    }

    /**
     * 未软删除条件（del_time 为 0 或 null 视为有效）
     */
    protected function applyActive($query, $field = 'del_time')
    {
        $query->where(function ($q) use ($field) {
            $q->where($field, '=', 0)->whereOr($field, 'null');
        });
        return $query;
    }

    /**
     * 汇总仪表板所有模块数据
     * @return array
     */
    public function dashboard()
    {
        return [
            'member'   => $this->memberStats(),
            'order'    => $this->orderStats(),
            'channel'  => $this->channelStats(),
            'bonus'    => $this->bonusStats(),
            'balance'  => $this->balanceStats(),
            'range'    => $this->range,
        ];
    }

    /* ===================== 会员统计 ===================== */

    public function memberStats()
    {
        // 会员总数（status=1 且未删除）
        $base = (new Users())->where('status', '=', 1);
        $this->applyActive($base);
        $total = (int)$base->count();

        // 按身份统计（每次使用独立模型实例，避免条件累积污染）
        $regCount   = (int)(new Users())->where('status', 1)->where('level_v', '=', 0)->count();
        $agentCount = (int)(new Users())->where('status', 1)->where('level_v', '=', 1)->count();
        $bossCount  = (int)(new Users())->where('status', 1)->where('level_v', '>=', 2)->count();

        // 本期新增（注册时间在范围内）
        $newQuery = (new Users())->where('status', 1);
        $this->applyActive($newQuery);
        $this->applyTime($newQuery, 'create_time');
        $newAdd = (int)$newQuery->count();

        return [
            'total'     => $total,
            'register'  => $regCount,
            'agent'     => $agentCount,
            'boss'      => $bossCount,
            'new_add'   => $newAdd,
        ];
    }

    /* ===================== 订单与收款统计 ===================== */

    public function orderStats()
    {
        // 已支付且未取消的订单（每次 new 独立实例，避免闭包复用污染）
        $paid = function () {
            $q = (new MallOrder())->where('status', '>=', 1)
                ->where('status_cx', '=', 0);
            $this->applyActive($q);
            $this->applyTime($q, 'create_time');
            return $q;
        };

        // 商品礼包：is_gift=1（新独立标识，含历史 goods_type∈{2,3} 垫片）
        $gift = $paid()->where(function ($q) {
                $q->where('is_gift', '=', 1)->whereOr('goods_type', 'in', [2, 3]);
            })
            ->field('count(id) as cnt, sum(finish) as amount')
            ->find();
        // 普通/虚拟商品：非礼包且 goods_type∈{0,1}（虚拟商品须计入普通口径，避免销售额漏统）
        $normal = $paid()->where('is_gift', '=', 0)
            ->where('goods_type', 'in', [0, 1])
            ->field('count(id) as cnt, sum(finish) as amount')
            ->find();
        // 算力礼包 goods_type = 3（历史口径；新语义已并入礼包壳 is_gift=1，不再产生新数据）
        $calcPower = $paid()->where('goods_type', '=', \app\common\model\mall\MallActivityGoods::GOODS_TYPE_CALC_POWER)
            ->field('count(id) as cnt, sum(finish) as amount')
            ->find();

        return [
            'gift' => [
                'count'   => $gift ? (int)$gift['cnt'] : 0,
                'amount'  => $gift ? (float)$gift['amount'] : 0.0,
            ],
            'normal' => [
                'count'   => $normal ? (int)$normal['cnt'] : 0,
                'amount'  => $normal ? (float)$normal['amount'] : 0.0,
            ],
            'calc_power' => [
                'count'   => $calcPower ? (int)$calcPower['cnt'] : 0,
                'amount'  => $calcPower ? (float)$calcPower['amount'] : 0.0,
            ],
        ];
    }

    /* ===================== 收款渠道统计 ===================== */

    public function channelStats()
    {
        $payModel = new PayRecord();
        $query = $payModel->where('status', '=', 2); // 已支付
        $this->applyActive($query);
        $this->applyTime($query, 'create_time');

        $rows = $query->field('payment, sum(finish) as amount')
            ->group('payment')
            ->select()
            ->toArray();

        $map = [
            100 => 'wechat',   // 微信支付
            101 => 'alipay',   // 支付宝
            106 => 'scan',     // 微信扫码
            107 => 'scan',     // 支付宝扫码
        ];

        $data = [
            'wechat' => 0.0,
            'alipay' => 0.0,
            'scan'   => 0.0,
            'three'  => 0.0,
        ];
        $total = 0.0;
        foreach ($rows as $row) {
            $amount = (float)$row['amount'];
            $key = $map[$row['payment']] ?? 'three';
            $data[$key] += $amount;
            $total += $amount;
        }

        return [
            'total'   => $total,
            'wechat'  => $data['wechat'],
            'alipay'  => $data['alipay'],
            'scan'    => $data['scan'],
            'three'   => $data['three'],
        ];
    }

    /* ===================== 奖项支出统计 ===================== */

    public function bonusStats()
    {
        $earnModel = new FinanceEarnings();
        $query = $earnModel->where('active', '=', 1); // 已入账
        $this->applyActive($query);
        $this->applyTime($query, 'create_time');

        $rows = $query->field('class, sum(finish) as amount')
            ->group('class')
            ->select()
            ->toArray();

        $map = [
            1 => 'promote', // 推广奖
            2 => 'increment', // 增量奖
            3 => 'boss', // 老板奖
            7 => 'help', // 帮扶奖
        ];

        $data = [
            'promote'   => 0.0,
            'increment' => 0.0,
            'boss'      => 0.0,
            'help'      => 0.0,
        ];
        $total = 0.0;
        foreach ($rows as $row) {
            $amount = (float)$row['amount'];
            $key = $map[$row['class']] ?? null;
            if ($key) {
                $data[$key] += $amount;
            }
            $total += $amount;
        }

        // 奖项拨比 = 奖项总支出 / 总订单商品对应PV值（全量累计口径，不随统计时间区间变化）
        $ratioBonusQuery = (new FinanceEarnings())->where('active', '=', 1);
        $this->applyActive($ratioBonusQuery);
        $ratioBonusTotal = (float)$ratioBonusQuery->sum('finish');

        // 分母：已支付且未取消、未退款的订单（与 orderStats 一致）全部订单商品 PV 之和（pv×数量），不限制时间
        $ratioPvQuery = (new MallOrderGoods())->alias('og')
            ->join('mall_order o', 'o.id = og.order_id')
            ->where('o.status', '>=', 1)
            ->where('o.status_cx', '=', 0)
            ->where('o.status_re', '=', 0)
            ->where(function ($q) {
                $q->where('o.del_time', '=', 0)->whereOr('o.del_time', 'null');
            });
        $ratioPvTotal = (float)$ratioPvQuery->sum('og.pv_value');
        $ratio = $ratioPvTotal > 0 ? round($ratioBonusTotal / $ratioPvTotal * 100, 2) : 0.0;

        return [
            'total'       => $total,
            'promote'     => $data['promote'],
            'increment'   => $data['increment'],
            'boss'        => $data['boss'],
            'help'        => $data['help'],
            'ratio'       => $ratio, // 百分比
        ];
    }

    /* ===================== 余额与提现统计 ===================== */

    public function balanceStats()
    {
        // 用户总余额（启用账户可用余额之和，user_account 无软删除字段）
        $accModel = new UserAccount();
        $accQuery = $accModel->where('status', '=', 1)->where('coin_id', '=', 1);
        $totalBalance = (float)$accQuery->sum('amount');

        // 已提现金额 + 手续费（审核成功 active=1，finance_withdraw 无软删除字段）
        $wdModel = new FinanceWithdraw();
        $wdQuery = $wdModel->where('active', '=', 1);
        $this->applyTime($wdQuery, 'pass_time');
        $wd = $wdQuery->field('sum(amount) as amount, sum(fee) as fee')
            ->find();

        $withdrawn = $wd ? (float)$wd['amount'] : 0.0;
        $feeTotal  = $wd ? (float)$wd['fee'] : 0.0;

        // 剩余可用余额 = 账户总余额（提现已扣减账户）
        $available = $totalBalance;

        return [
            'total_balance' => $totalBalance,
            'withdrawn'     => $withdrawn,
            'fee_total'     => $feeTotal,
            'available'     => $available,
        ];
    }
}
