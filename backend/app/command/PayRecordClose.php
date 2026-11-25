<?php

namespace app\command;

use app\common\service\pay\PayBusiness;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * 关闭超时未支付的支付记录（兜底清理）
 *
 * 用法：
 *   php webman pay:record-close                 # 默认按商城订单倒计时 sysConfig(shop.cancel_time) 关闭
 *   php webman pay:record-close --minutes=1440  # 自定义超时分钟数
 *
 * 也可通过 system_settlement（code=pay_record_close）定时触发（见 sql/add_pay_record_close_task.sql）。
 *
 * 口径：
 * - 非凭据类支付方式（线上支付等）：创建时间超过阈值的「待支付(0)」记录置为「交易关闭(6)」；
 * - 凭据类线下支付（对公转账 103、银行卡汇款 104、微信扫码 106、支付宝扫码 107）**不自动过期**：
 *   用户可能先转账、稍后再回 App 上传凭据，仅在用户切换支付方式或支付金额变化时失效
 *   （见 PayRecordService::cancelStalePendingRecords / PayService::sendOrderPay）。
 */
class PayRecordClose extends Command
{
    protected static $defaultName = 'pay:record-close';
    protected static $defaultDescription = '关闭超时未支付的支付记录（兜底清理，不含凭据类线下支付）';

    protected function configure()
    {
        $this->addOption('minutes', null, InputOption::VALUE_OPTIONAL, '超时分钟数（默认取商城订单倒计时 sysConfig(shop.cancel_time)）', '');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $minutes = (int)$input->getOption('minutes');
        $minutes = $minutes > 0 ? $minutes : PayBusiness::pendingRecordExpireMinutes();
        $closed = PayBusiness::closeExpiredPayments($minutes);
        $output->writeln(sprintf('支付记录超时关闭完成（%d 分钟，不含凭据类线下支付），影响行数：%d', $minutes, $closed));
        return self::SUCCESS;
    }
}
