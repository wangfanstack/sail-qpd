<?php

namespace app\command;

use app\queue\redis\fast\DayWage;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * 还原提前结算的周期奖金（帮扶佣金/老板佣金），恢复至结算前状态
 *
 * 用法：
 *   php webman daywage:rollback --dry-run            # 仅预览最近一次结算批次
 *   php webman daywage:rollback                      # 实际还原最近一次结算批次
 *   php webman daywage:rollback --start=1730000000000 --end=1730000600000   # 按时间窗还原
 *
 * 注意：时间窗参数为毫秒时间戳，也可传 "Y-m-d H:i:s" 日期时间字符串自动转换。
 */
class DayWageRollback extends Command
{
    protected static $defaultName = 'daywage:rollback';
    protected static $defaultDescription = '还原提前结算的周期奖金（帮扶佣金/老板佣金），恢复至结算前状态';

    protected function configure()
    {
        $this->addOption('start', 's', InputOption::VALUE_OPTIONAL, '结算发生窗口起点（毫秒时间戳或 Y-m-d H:i:s），缺省取最近一次结算批次', '0');
        $this->addOption('end', 'e', InputOption::VALUE_OPTIONAL, '结算发生窗口终点（毫秒时间戳或 Y-m-d H:i:s）', '0');
        $this->addOption('dry-run', 'd', InputOption::VALUE_NONE, '仅预览定位结果，不执行任何变更');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $start = $this->parseTime($input->getOption('start'));
        $end = $this->parseTime($input->getOption('end'));
        $dryRun = (bool)$input->getOption('dry-run');

        $output->writeln('周期结算还原开始...' . ($dryRun ? '（dry-run 预览模式，不落库）' : ''));

        // 3. 派生结算：帮扶佣金 + 老板佣金
        $result = (new DayWage())->rollbackWage($start, $end, $dryRun);

        $output->writeln('');
        $output->writeln('窗口: ' . (isset($result['window']) ? implode(' ~ ', $result['window']) : '-'));
        $output->writeln('来源记录: ' . ($result['source_count'] ?? 0) . ' 条（ids: ' . json_encode($result['source_ids'] ?? []) . '）');
        $output->writeln('派生奖金: ' . ($result['derived_count'] ?? 0) . ' 条（ids: ' . json_encode($result['derived_ids'] ?? []) . '）');
        if (!$dryRun && ($result['code'] ?? 0) == 1) {
            $output->writeln('回扣余额合计: ' . ($result['rollback_bonus_total'] ?? 0));
            $output->writeln('回补积分合计: ' . ($result['deduct_credit_total'] ?? 0));
        }
        $output->writeln('结果: ' . ($result['msg'] ?? json_encode($result)));

        return (($result['code'] ?? 0) == 1) ? self::SUCCESS : self::FAILURE;
    }

    /**
     * 时间参数解析：纯数字按毫秒时间戳，否则尝试 "Y-m-d H:i:s" 字符串转毫秒时间戳
     * @param string $val
     * @return int
     */
    private function parseTime(string $val): int
    {
        $val = trim($val);
        if ($val === '') {
            return 0;
        }
        if (ctype_digit($val)) {
            return (int)$val;
        }
        $ts = strtotime($val);
        return $ts === false ? 0 : $ts * 1000;
    }
}
