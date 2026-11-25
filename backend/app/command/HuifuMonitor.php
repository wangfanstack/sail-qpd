<?php
/**
 * 汇付提现监控（方案 §9.4 指标与值班动作）
 *
 * 用法：
 *   php webman huifu:monitor                 # 人读摘要，有告警退出码 1
 *   php webman huifu:monitor --json          # 机器可读，便于接外部监控
 *   php webman huifu:monitor --max-manual=0  # 调整阈值（0 表示不允许积压）
 *
 * 检查项：
 *   ① 7 待人工 / 8 待重发 积压数（默认 >5 告警）
 *   ② 0 待打款 停留超时（默认 >10min，说明队列没消费或投递失败）
 *   ③ 中间态 1/2/4 停留超时（默认 >120min，方案 §9.1「未知态收敛」）
 *   ④ 对账差异未关闭（status<>2 且 bill_date < 今天）
 *
 * 退出码：0 正常；1 有告警（可直接接 cron 告警）。
 */

namespace app\command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use think\facade\Db;
use support\Log;

class HuifuMonitor extends Command
{
    protected static $defaultName = 'huifu:monitor';
    protected static $defaultDescription = '汇付提现监控：积压/停留超时/对账差异，超阈值退出码 1';

    /** remit_status 文案（与后台 remitText 保持一致） */
    private const LABELS = [
        0 => '待打款',
        1 => '转账中',
        2 => '待取现',
        3 => '失败已退回',
        4 => '取现中',
        5 => '已到账',
        6 => '失败待回冲',
        7 => '待人工',
        8 => '待重发',
    ];

    protected function configure(): void
    {
        $this->addOption('json', null, InputOption::VALUE_NONE, '以 JSON 输出');
        $this->addOption('max-manual', null, InputOption::VALUE_OPTIONAL, '7/8 积压告警阈值', '5');
        $this->addOption('max-pending-min', null, InputOption::VALUE_OPTIONAL, '0 待打款停留分钟阈值', '10');
        $this->addOption('max-stale-min', null, InputOption::VALUE_OPTIONAL, '1/2/4 中间态停留分钟阈值', '120');
        $this->addOption('max-diff', null, InputOption::VALUE_OPTIONAL, '对账未关闭告警阈值', '0');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $json = (bool)$input->getOption('json');
        $maxManual = max(0, (int)$input->getOption('max-manual'));
        $maxPendingMin = max(1, (int)$input->getOption('max-pending-min'));
        $maxStaleMin = max(1, (int)$input->getOption('max-stale-min'));
        $maxDiff = max(0, (int)$input->getOption('max-diff'));

        $now = msectime();
        $alerts = [];

        // ---- ① 各状态计数 ----
        $counts = [];
        $rows = Db::table('finance_withdraw')
            ->where('channel', 'huifu')
            ->field('remit_status, COUNT(*) AS c')
            ->group('remit_status')
            ->select()->toArray();
        foreach ($rows as $r) {
            $counts[(int)$r['remit_status']] = (int)$r['c'];
        }
        foreach (array_keys(self::LABELS) as $s) {
            $counts[$s] = $counts[$s] ?? 0;
        }

        $manual = $counts[7] + $counts[8];
        if ($manual > $maxManual) {
            $alerts[] = sprintf('待人工/待重发积压 %d 条（阈值 %d）', $manual, $maxManual);
        }

        // ---- ② 0 待打款停留 ----
        $pendingOld = $this->oldest('remit_status', [0], $now);
        if ($pendingOld !== null && $pendingOld['minutes'] > $maxPendingMin) {
            $alerts[] = sprintf(
                '待打款停留 %d 分钟（阈值 %d）：id=%d，疑似队列未消费或投递失败',
                $pendingOld['minutes'], $maxPendingMin, $pendingOld['id']
            );
        }

        // ---- ③ 中间态 1/2/4 停留 ----
        $staleOld = $this->oldest('remit_status', [1, 2, 4], $now);
        if ($staleOld !== null && $staleOld['minutes'] > $maxStaleMin) {
            $alerts[] = sprintf(
                '中间态停留 %d 分钟（阈值 %d）：id=%d 状态=%s，需查单或转人工',
                $staleOld['minutes'], $maxStaleMin, $staleOld['id'], self::LABELS[$staleOld['status']] ?? $staleOld['status']
            );
        }

        // ---- ④ 对账差异未关闭 ----
        $today = date('Ymd');
        $diffOpen = (int)Db::table('huifu_reconcile_diff')
            ->where('status', '<>', 2)
            ->where('bill_date', '<', $today)
            ->count();
        if ($diffOpen > $maxDiff) {
            $alerts[] = sprintf('对账差异未关闭 %d 条（阈值 %d），见后台「对账差异」', $diffOpen, $maxDiff);
        }

        // ---- 输出 ----
        $summary = [];
        foreach (self::LABELS as $s => $label) {
            $summary[$label] = $counts[$s];
        }
        $payload = [
            'time'         => date('Y-m-d H:i:s'),
            'counts'       => $summary,
            'oldest'       => [
                'pending' => $pendingOld,
                'stale'   => $staleOld,
            ],
            'reconcile_open' => $diffOpen,
            'alerts'       => $alerts,
            'ok'           => $alerts === [],
        ];

        if ($json) {
            $output->writeln(json_encode($payload, JSON_UNESCAPED_UNICODE));
        } else {
            $parts = [];
            foreach (self::LABELS as $s => $label) {
                if ($counts[$s] > 0) {
                    $parts[] = $label . '=' . $counts[$s];
                }
            }
            $output->writeln('===== 汇付提现监控 ' . $payload['time'] . ' =====');
            $output->writeln('在途：' . ($parts === [] ? '无' : implode(' | ', $parts)));
            if ($pendingOld !== null) {
                $output->writeln(sprintf('最久待打款：id=%d 停留 %d 分钟', $pendingOld['id'], $pendingOld['minutes']));
            }
            if ($staleOld !== null) {
                $output->writeln(sprintf('最久中间态：id=%d 状态=%s 停留 %d 分钟',
                    $staleOld['id'], self::LABELS[$staleOld['status']] ?? $staleOld['status'], $staleOld['minutes']));
            }
            $output->writeln('对账未关闭：' . $diffOpen . ' 条');
            if ($alerts === []) {
                $output->writeln('<info>状态正常</info>');
            } else {
                foreach ($alerts as $a) {
                    $output->writeln('<error>[ALERT] ' . $a . '</error>');
                }
            }
        }

        if ($alerts !== []) {
            Log::error('汇付提现监控告警', $payload);
            return self::FAILURE;
        }
        return self::SUCCESS;
    }

    /**
     * 找出指定状态下停留最久的一单
     *
     * 停留时长以 update_time 为基准（transit 每次迁移都会写），
     * 老数据没有该值时回退 post_time。
     *
     * @return array{id:int,status:int,minutes:int}|null
     */
    private function oldest(string $field, array $statuses, int $now): ?array
    {
        // 交给 SQL 取「最早更新」的一条，避免把全量记录读进内存（历史数据会持续增长）
        $row = Db::table('finance_withdraw')
            ->where('channel', 'huifu')
            ->whereIn($field, $statuses)
            ->field('id,remit_status,update_time,post_time')
            ->orderRaw('COALESCE(NULLIF(update_time,0), post_time) ASC')
            ->find();
        if (empty($row)) {
            return null;
        }
        $ts = (int)($row['update_time'] ?? 0);
        if ($ts <= 0) {
            $ts = (int)($row['post_time'] ?? 0);   // 老数据没有 update_time 时回退
        }
        if ($ts <= 0) {
            return null;
        }
        return [
            'id'      => (int)$row['id'],
            'status'  => (int)$row['remit_status'],
            'minutes' => (int)floor(($now - $ts) / 60000),
        ];
    }
}
