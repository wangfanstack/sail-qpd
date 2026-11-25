<?php
/**
 * 汇付提现日终对账（方案 §9.1 四段口径）
 *
 * 用法：
 *   php webman huifu:reconcile                       # 对账昨天
 *   php webman huifu:reconcile --date=20261105       # 指定日期
 *   php webman huifu:reconcile --date=20261105 --dry-run   # 只算不写台账
 *   php webman huifu:reconcile --bill=/tmp/bill.csv  # 额外做①段（汇付明细比对）
 *
 * 四段：
 *   ① 汇付明细 ↔ finance_withdraw（需 --bill，按 req_seq_id / order_sn 匹配）
 *   ② finance_withdraw ↔ finance_water_cash（每单必须有且仅有 1 条 withdrawOut，退回必须有 withdrawCancel）
 *   ③ 回冲交易（huifu_trade_log.biz_type=refund）笔数与取现失败单比对（只统计，不写台账）
 *   ④ 状态-账务一致性（3 必须有退回；0/1/2/4/8 不得有退回；5 必须 active=1）
 *
 * 差异写 huifu_reconcile_diff：uk_day_req(bill_date,diff_type,req_seq_id) 幂等，
 * 重复出现只累加 occur_times，不新增行。
 *
 * 退出码：0 无差异；1 有差异（便于 cron 告警）。
 */

namespace app\command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use think\facade\Db;
use support\Log;

class HuifuReconcile extends Command
{
    protected static $defaultName = 'huifu:reconcile';
    protected static $defaultDescription = '汇付提现日终对账（四段），差异写入 huifu_reconcile_diff';

    /** 差异类型 */
    public const DIFF_SINGLE    = 1; // 单边账
    public const DIFF_AMOUNT    = 2; // 金额不符
    public const DIFF_LOCAL     = 3; // 本地账不平
    public const DIFF_REFUND    = 4; // 回冲异常

    /** ①段参与比对的本地状态（0/1/8 尚未在汇付产生有效交易） */
    private const MATCH_STATUS = [2, 3, 4, 5, 6, 7];

    private int $diffCount = 0;
    private bool $dryRun = false;
    private string $billDate = '';

    protected function configure(): void
    {
        $this->addOption('date', null, InputOption::VALUE_OPTIONAL, '对账日 yyyyMMdd，默认昨天', '');
        $this->addOption('bill', null, InputOption::VALUE_OPTIONAL, '汇付明细文件（CSV，需含 req_seq_id/amount 列）', '');
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, '只计算不写台账');
        $this->addOption('debug', null, InputOption::VALUE_NONE, '打印每单的流水聚合明细');
        $this->addOption('limit', null, InputOption::VALUE_OPTIONAL, '单轮最多处理单数', '5000');
        $this->addOption('ignore-prefix', null, InputOption::VALUE_OPTIONAL, '①段忽略的流水前缀（逗号分隔，默认 T_ 收款流水）', 'T_');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->dryRun = (bool)$input->getOption('dry-run');
        $date = (string)$input->getOption('date');
        $this->billDate = $date !== '' ? $date : date('Ymd', strtotime('-1 day'));
        if (!preg_match('/^\d{8}$/', $this->billDate)) {
            $output->writeln('<error>--date 必须是 yyyyMMdd</error>');
            return self::FAILURE;
        }
        $limit = max(1, (int)$input->getOption('limit'));

        $from = strtotime(substr($this->billDate, 0, 4) . '-' . substr($this->billDate, 4, 2) . '-' . substr($this->billDate, 6, 2) . ' 00:00:00') * 1000;
        $to = $from + 86400000;

        $output->writeln('===== 汇付提现对账 =====');
        $output->writeln('对账日 : ' . $this->billDate);
        $output->writeln('区间   : ' . date('Y-m-d H:i:s', (int)($from / 1000)) . ' ~ ' . date('Y-m-d H:i:s', (int)(($to - 1) / 1000)));
        $output->writeln('模式   : ' . ($this->dryRun ? 'DRY-RUN（不写台账）' : '写台账'));

        // ---- 取当日汇付单 ----
        $rows = Db::table('finance_withdraw')
            ->where('channel', 'huifu')
            ->where('post_time', '>=', $from)
            ->where('post_time', '<', $to)
            ->field('id,uid,order_sn,amount,finish,active,remit_status,pay_req_seq_id,pay_hf_seq_id,cash_req_seq_id,cash_hf_seq_id,retry_times,remit_msg')
            ->limit($limit)
            ->select()->toArray();

        $output->writeln('本地单量: ' . count($rows));
        if ($rows === []) {
            $output->writeln('<comment>当日无汇付提现单，结束</comment>');
            return self::SUCCESS;
        }

        $ids = array_map(static fn($r) => (string)$r['id'], $rows);
        $water = $this->waterAgg($ids);
        $output->writeln('流水聚合: ' . count($water) . ' 单有出账/退回记录');

        // ---- ② + ④ ----
        $output->writeln('');
        $output->writeln('----- ② 本地账（提现单 ↔ 资金流水）-----');
        $output->writeln('----- ④ 状态-账务一致性 -----');
        $debug = (bool)$input->getOption('debug');
        foreach ($rows as $r) {
            $agg = $water[$r['id']] ?? $water[(string)$r['id']] ?? null;
            if ($debug) {
                $output->writeln(sprintf('  #%s status=%s agg=%s', $r['id'], $r['remit_status'], $agg === null ? 'NULL' : json_encode($agg)));
            }
            $this->checkLocal($r, $agg ?? ['out_cnt' => 0, 'out_sum' => 0.0, 'cancel_cnt' => 0, 'cancel_sum' => 0.0]);
        }

        // ---- ③ 回冲统计 ----
        $this->reportRefund($from, $to, $rows, $output);

        // ---- ① 汇付明细 ----
        $bill = (string)$input->getOption('bill');
        if ($bill !== '') {
            $ignorePrefixes = array_values(array_filter(array_map('trim',
                explode(',', (string)$input->getOption('ignore-prefix'))), static fn($v) => $v !== ''));
            $this->checkBill($bill, $rows, $output, $ignorePrefixes);
        } else {
            $output->writeln('');
            $output->writeln('<comment>① 段跳过：未提供 --bill（汇付明细文件）。②③④ 段已覆盖本地账与状态一致性。</comment>');
        }

        // ---- 汇总 ----
        $output->writeln('');
        $output->writeln(sprintf('===== 完成：发现差异 %d 条%s =====', $this->diffCount, $this->dryRun ? '（未写台账）' : ''));
        if ($this->diffCount > 0) {
            $output->writeln('查看台账：SELECT * FROM huifu_reconcile_diff WHERE bill_date=' . $this->billDate . ' ORDER BY id;');
            Log::warning('汇付对账发现差异', ['bill_date' => $this->billDate, 'count' => $this->diffCount]);
            return self::FAILURE;
        }
        return self::SUCCESS;
    }

    /** 资金流水聚合：from_id(=提现单id) => 出账/退回 笔数与金额 */
    private function waterAgg(array $ids): array
    {
        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $list = Db::table('finance_water_cash')
                ->whereIn('from_id', $chunk)
                ->whereIn('type_code', ['withdrawOut', 'withdrawCancel'])
                ->where('class', 0)
                ->field('from_id,type_code,amount')
                ->select()->toArray();
            foreach ($list as $w) {
                $id = (string)$w['from_id'];
                if (!isset($out[$id])) {
                    $out[$id] = ['out_cnt' => 0, 'out_sum' => 0.0, 'cancel_cnt' => 0, 'cancel_sum' => 0.0];
                }
                if ($w['type_code'] === 'withdrawOut') {
                    $out[$id]['out_cnt']++;
                    $out[$id]['out_sum'] += (float)$w['amount'];
                } else {
                    $out[$id]['cancel_cnt']++;
                    $out[$id]['cancel_sum'] += (float)$w['amount'];
                }
            }
        }
        return $out;
    }

    /** ②段 + ④段 */
    private function checkLocal(array $r, array $w): void
    {
        $seq = (string)($r['pay_req_seq_id'] ?: ($r['cash_req_seq_id'] ?: $r['order_sn']));
        foreach ($this->localDiffs($r, $w) as [$type, $amountDiff, $remark]) {
            $this->record($type, $r, $seq, (float)$amountDiff, $remark);
        }
    }

    /**
     * ②段 + ④段的判定（纯函数，无副作用，便于单测）
     *
     * @return array<int, array{0:int,1:float,2:string}> [[diff_type, amount_diff, remark], ...]
     */
    public function localDiffs(array $r, array $w): array
    {
        $out = [];
        $amount    = (float)($r['amount'] ?? 0);
        $status    = (int)($r['remit_status'] ?? 0);
        $active    = (int)($r['active'] ?? 0);
        $outCnt    = (int)($w['out_cnt'] ?? 0);
        $outSum    = (float)($w['out_sum'] ?? 0);
        $cancelCnt = (int)($w['cancel_cnt'] ?? 0);
        $cancelSum = (float)($w['cancel_sum'] ?? 0);

        // ② 出账流水：每单恰好 1 条，且金额 = -amount（提现扣的是 amount，不含手续费）
        if ($outCnt === 0) {
            $out[] = [self::DIFF_LOCAL, 0, '缺少出账流水 withdrawOut'];
        } elseif ($outCnt > 1) {
            $out[] = [self::DIFF_LOCAL, 0, '出账流水重复：' . $outCnt . ' 条'];
        } else {
            $diff = round($outSum + $amount, 4);
            if (abs($diff) > 0.0001) {
                $out[] = [self::DIFF_AMOUNT, $diff, '出账金额不符（流水=' . $outSum . '，单据 amount=' . $amount . '）'];
            }
        }
        if ($cancelCnt > 1) {
            $out[] = [self::DIFF_LOCAL, 0, '退回流水重复：' . $cancelCnt . ' 条'];
        }

        // ④ 状态-账务一致性
        if ($status === 3) {
            if ($cancelCnt !== 1) {
                $out[] = [self::DIFF_LOCAL, 0, '状态=3 失败已退回，但退回流水 ' . $cancelCnt . ' 条（应为 1）'];
            }
            if ($active !== 2) {
                $out[] = [self::DIFF_LOCAL, 0, '状态=3 但 active=' . $active . '（应为 2）'];
            }
            return $out;
        }
        // 1/2/4/6/8 都还在「钱已扣、未确认到账」阶段，不得出现退回流水（否则等于未打款却退钱）
        if (in_array($status, [0, 1, 2, 4, 6, 8], true) && $cancelCnt > 0) {
            $out[] = [self::DIFF_LOCAL, $cancelSum, '状态=' . $status . ' 不该有退回流水（未打款却退钱）'];
        }
        // 5 已到账：active 必须为 1（出账流水条数由 ② 段覆盖，此处不再重复报）
        if ($status === 5 && $active !== 1) {
            $out[] = [self::DIFF_LOCAL, 0, '状态=5 已到账 但 active=' . $active . '（应为 1）'];
        }
        return $out;
    }

    /** ③段：回冲交易统计（只报告，不写台账，避免格式未定时误报） */
    private function reportRefund(int $from, int $to, array $rows, OutputInterface $output): void
    {
        $refundOk = (int)Db::table('huifu_trade_log')
            ->where('biz_type', 'refund')
            ->where('status', 1)
            ->where('create_time', '>=', $from)
            ->where('create_time', '<', $to)
            ->count();
        $cashFailed = 0;
        foreach ($rows as $r) {
            if ((int)$r['remit_status'] === 6) {
                $cashFailed++;
            }
        }
        $output->writeln('');
        $output->writeln('----- ③ 回冲交易（参考）-----');
        $output->writeln(sprintf('回冲成功笔数=%d，当日待回冲单(状态6)=%d', $refundOk, $cashFailed));
        if ($refundOk !== $cashFailed) {
            $output->writeln('<comment>注意：两者不等可能正常（回冲与失败跨日），仅作参考；如持续不等请核对 huifu_trade_log。</comment>');
        }
    }

    /**
     * ①段：汇付明细 ↔ 本地
     *
     * CSV 要求：首行为表头，至少包含 req_seq_id 与 amount 两列；
     * 可选 status（成功/失败）。无 req_seq_id 列时跳过并提示。
     */
    private function checkBill(string $file, array $rows, OutputInterface $output, array $ignorePrefixes = []): void
    {
        $output->writeln('');
        $output->writeln('----- ① 汇付明细比对 -----');
        if (!is_file($file)) {
            $output->writeln('<error>明细文件不存在：' . $file . '</error>');
            return;
        }
        $fh = fopen($file, 'r');
        if ($fh === false) {
            $output->writeln('<error>无法打开明细文件</error>');
            return;
        }
        $header = fgetcsv($fh);
        if (!is_array($header)) {
            fclose($fh);
            $output->writeln('<error>明细文件为空</error>');
            return;
        }
        $header = array_map(static fn($v) => strtolower(trim((string)$v)), $header);
        $colSeq = array_search('req_seq_id', $header, true);
        $colAmt = array_search('amount', $header, true);
        if ($colSeq === false || $colAmt === false) {
            fclose($fh);
            $output->writeln('<comment>明细缺少 req_seq_id / amount 列，跳过①段（②③④ 已完成）</comment>');
            return;
        }

        // 本地索引：流水 => 单据
        $local = [];
        foreach ($rows as $r) {
            if (!in_array((int)$r['remit_status'], self::MATCH_STATUS, true)) {
                continue;
            }
            foreach (['pay_req_seq_id', 'cash_req_seq_id', 'order_sn'] as $k) {
                $v = (string)($r[$k] ?? '');
                if ($v !== '') {
                    $local[$v] = $r;
                }
            }
        }

        $hit = [];
        $billCount = 0;
        while (($line = fgetcsv($fh)) !== false) {
            if ($line === [null] || $line === []) {
                continue;
            }
            $billCount++;
            $seq = trim((string)($line[$colSeq] ?? ''));
            $amt = (float)($line[$colAmt] ?? 0);
            if ($seq === '') {
                continue;
            }
            if (!isset($local[$seq])) {
                // 汇付有本地无：收款流水（T_ 前缀等，可用 --ignore-prefix 扩展）混入时跳过，
                // 其余一律登记待人工核对 —— 这是资损最该被抓到的方向，不能静默丢弃
                $ignored = false;
                foreach ($ignorePrefixes as $pfx) {
                    if ($pfx !== '' && str_starts_with($seq, $pfx)) {
                        $ignored = true;
                        break;
                    }
                }
                if (!$ignored) {
                    $this->record(self::DIFF_SINGLE, [
                        'id' => 0, 'order_sn' => '', 'remit_status' => '',
                        'pay_hf_seq_id' => '', 'cash_hf_seq_id' => '',
                    ], $seq, $amt, '汇付明细有该笔交易、本地无记录');
                }
                continue;
            }
            $hit[$seq] = true;
            $r = $local[$seq];
            $diff = round($amt - (float)$r['finish'], 2);
            if (abs($diff) >= 0.01) {
                $this->record(self::DIFF_AMOUNT, $r, $seq, $diff, '汇付明细金额=' . $amt . '，本地 finish=' . $r['finish']);
            }
        }
        fclose($fh);

        // 本地有汇付无：按「单据」判重
        // 一单会压入多个流水键（pay_req_seq_id / cash_req_seq_id / order_sn），
        // 明细命中其中任意一个即视为已匹配，否则每单都会误报 1~2 条单边账。
        $hitIds = [];
        foreach (array_keys($hit) as $hitSeq) {
            if (isset($local[$hitSeq])) {
                $hitIds[(int)$local[$hitSeq]['id']] = true;
            }
        }
        $reported = [];
        foreach ($local as $seq => $r) {
            $id = (int)$r['id'];
            if (isset($hitIds[$id]) || isset($reported[$id])) {
                continue;
            }
            $reported[$id] = true;
            // 尚未回填 hf 流水的在途单：明细里通常也还没有该笔，跳过避免噪音
            if ((string)($r['cash_req_seq_id'] ?? '') !== '' && (string)($r['cash_hf_seq_id'] ?? '') === '') {
                continue;
            }
            $this->record(self::DIFF_SINGLE, $r, (string)$r['order_sn'], 0, '汇付明细中未找到该笔交易');
        }
        $output->writeln(sprintf('明细行数=%d，匹配本地=%d', $billCount, count($hit)));
    }

    /**
     * 记录一条差异（幂等：同 (bill_date,diff_type,req_seq_id) 只累加 occur_times）
     */
    private function record(int $type, array $r, string $seq, float $amountDiff, string $remark): void
    {
        $this->diffCount++;
        $seq = mb_substr($seq !== '' ? $seq : ('W' . $r['id']), 0, 64);
        $labels = [1 => '单边账', 2 => '金额不符', 3 => '本地账不平', 4 => '回冲异常'];
        printf("  [%s] id=%d order=%s status=%s %s\n", $labels[$type] ?? $type, $r['id'], $r['order_sn'], $r['remit_status'], $remark);

        if ($this->dryRun) {
            return;
        }
        $now = msectime();
        try {
            Db::execute(
                'INSERT INTO `huifu_reconcile_diff`
                 (`bill_date`,`diff_type`,`local_id`,`req_seq_id`,`hf_seq_id`,`amount_diff`,`status`,`handler`,`remark`,`close_time`,`create_time`,`update_time`,`occur_times`)
                 VALUES (?,?,?,?,?,?,0,\'\',?,NULL,?,?,1)
                 ON DUPLICATE KEY UPDATE `occur_times`=`occur_times`+1,`update_time`=VALUES(`update_time`),
                   `remark`=VALUES(`remark`),`amount_diff`=VALUES(`amount_diff`)',
                [
                    $this->billDate,
                    $type,
                    (int)$r['id'],
                    $seq,
                    (string)($r['pay_hf_seq_id'] ?: ($r['cash_hf_seq_id'] ?: '')),
                    number_format($amountDiff, 2, '.', ''),
                    mb_substr($remark, 0, 250),
                    $now,
                    $now,
                ]
            );
        } catch (\Throwable $e) {
            Log::error('对账差异写入失败', ['error' => $e->getMessage(), 'order' => $r['order_sn'] ?? '']);
        }
    }
}
