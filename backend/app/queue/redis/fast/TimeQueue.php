<?php

namespace app\queue\redis\fast;

use Webman\RedisQueue\Consumer;

/**
 * +---------------------------
 * | Class TimeQueue
 * | 定时结算队列
 * +---------------------------
 * Created by PhpStorm.
 * User: mykee
 * Date: 2024/6/28
 * Time: 09:14
 * +---------------------------
 */
class TimeQueue implements Consumer
{
    // 要消费的队列名
    public $queue = 'time-queue';

    // 连接名，对应 plugin/webman/redis-queue/redis.php 里的连接`
    public $connection = 'default';

    // 执行消费
    public function consume($data)
    {
        // $data数据无需反序列化
        if(isset($data['code'])){
            switch ($data['code']){
                case 'day':
                    //周期周六0点奖金结算
                    $week = date('w');
                    if($week != 6 && !config('app.debug')){
                        setErrLog('周六老板奖帮扶奖结算未开始:'.date('Y-m-d H:i:s'));
                        return;
                    }
                    setErrLog('周六老板奖帮扶奖结算开始:'.date('Y-m-d H:i:s'));
                    (new DayWage())->startWage();
                    break;
                case 'bonuslock':
                    setErrLog('普通商品三类奖金签收满7天自动入账开始:'.date('Y-m-d H:i:s'));
                    //普通商品三类奖金签收满7天自动入账
                    (new \app\queue\redis\bonus\CheckBonus())->creditUnlockedBonuses();
                    break;
                case 'logistics':
                    var_export('更新物流开始:'.time());
                    //此处调用更新物流逻辑
                case 'week':
                    //周日市场轮换周期开始
                    $week = date('w');
                    if($week != 0 && !config('app.debug')){
                        setErrLog('周日市场轮换周期未开始:'.date('Y-m-d H:i:s'));
                        return;
                    }
                    setErrLog('周日市场轮换周期开始:'.time());
                    (new WeekExecute())->startRotate();
                    break;
                case 'course_order_close':
                    setErrLog('课程订单超时关闭开始:'.date('Y-m-d H:i:s'));
                    (new \app\api\service\course\CourseOrderService())->closeExpired();
                    break;
                case 'pay_record_close':
                    // 待支付支付记录兜底关闭：仅处理非凭据类支付方式（线上支付等），超时时长取商城订单倒计时
                    // （sysConfig(shop.cancel_time)）；凭据类线下支付（103/104/106/107）不自动过期，
                    // 仅在用户切换支付方式或支付金额变化时失效（见 PayRecordService::cancelStalePendingRecords）
                    $closed = \app\common\service\pay\PayBusiness::closeExpiredPayments();
                    setErrLog('支付记录超时关闭完成:影响行数=' . $closed);
                    break; 
                case 'pay_query_sync':
                    // 支付主动查单兜底：异步通知未到达/超时时，主动调用支付平台查单接口确认结果并幂等落地。
                    // 记录级重试由 Redis 退避表控制（见 PayQuerySyncService），本任务只负责按轮扫描。
                    $stat = (new \app\common\service\pay\PayQuerySyncService())->syncPendingRecords();
                    setErrLog('支付主动查单兜底完成:' . json_encode($stat, JSON_UNESCAPED_UNICODE));
                    break;
                case 'huifu_withdraw_poll':
                    // 汇付提现兜底：查单收敛（1/2/4）+ 0 态补投；处理中/待重发不在此自动重发
                    $hfStat = (new \app\common\service\finance\HuifuWithdrawService())->poll();
                    setErrLog('汇付提现查单完成:' . json_encode($hfStat, JSON_UNESCAPED_UNICODE));
                    break;
                case 'esign_reconcile':
                    // e签宝签署状态对账兜底：回调丢失时压缩状态滞留窗口（方案 v3.2 §16.1）。
                    // 扫描 status in (0,1) 且超 5 分钟未更新者，主动查 detail 修正，
                    // 已结束则补触发 markSigned 与归档投递。
                    $esignStat = (new \app\common\service\esign\EsignReconcileService())->run();
                    setErrLog('e签宝签署对账完成:' . json_encode($esignStat, JSON_UNESCAPED_UNICODE));
                    break;
            }
        }
    }
}
