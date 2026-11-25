<?php
/**
 * 支付主动查单兜底（异步通知未到达/超时时确认支付结果）
 *
 * 用法：
 *   php webman pay:query-sync
 *
 * 也可通过 system_settlement（code=pay_query_sync）定时触发（见 sql/add_pay_query_sync_task.sql），
 * 或由客户端查单接口 /api/pay/status 按支付码单独触发（见 PayQuerySyncService::syncByPaycode）。
 *
 * 口径：
 * - 仅处理「待支付(0)」且通道需兜底的支付记录（config/pay.php → query_sync.channels，默认 alipayPay）；
 * - 凭据类线下支付（103/104/106/107）不参与：识别码由系统生成，用户线下付款后上传凭据人工审核；
 * - 单条记录按退避表重试（Redis 记录次数与下次可查时间），最多 max_attempts 次；
 * - 落地幂等：与异步通知共用业务锁串行化，锁内二次校验状态，重复调用直接跳过。
 */

namespace app\command;

use app\common\service\pay\PayQuerySyncService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class PayQuerySync extends Command
{
    protected static $defaultName = 'pay:query-sync';
    protected static $defaultDescription = '支付主动查单兜底（确认异步通知未到达的支付结果并幂等入账）';

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $stat = (new PayQuerySyncService())->syncPendingRecords();
        $output->writeln('支付主动查单兜底完成：' . json_encode($stat, JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
