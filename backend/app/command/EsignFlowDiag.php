<?php
/**
 * 「电子签记录」后台列表为空的自助诊断（只读，不写任何表）
 *
 * 用法：
 *   php webman esign:flow-diag
 *
 * 用途：
 *   后台 `/admin/esign/flow` 返回 `total=0` 时，**先跑本命令区分三种原因**：
 *     ① 库里确实没有数据；
 *     ② 有数据，但被「环境维度」过滤掉了（沙箱记录 vs 生产默认过滤）；
 *     ③ 有数据，但搜索条件与默认条件**互相冲突**（同一字段被 AND 两次 → 恒空）。
 *
 * 为什么单独做成命令：`esign_sign_flow.env` 让「你看到几条」同时取决于
 * **当前实例环境**、**URL 参数**、**搜索表单条件**三者，靠肉眼读 SQL 排查成本高。
 * 本命令直接调用后台**真实的列表服务方法**（`EsignSignFlowService::getFlowList`），
 * 因此输出即运营实际会看到的结果，而不是另写一份可能不一致的查询。
 *
 * ⚠️ 只读：不写入 / 不更新任何表，也不调用 e签宝接口。
 */

namespace app\command;

use app\admin\service\esign\EsignSignFlowService;
use app\common\service\esign\EsignClient;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use think\facade\Db;

class EsignFlowDiag extends Command
{
    protected static $defaultName = 'esign:flow-diag';
    protected static $defaultDescription = '诊断「电子签记录」后台列表为空的原因（只读）';

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('<info>电子签记录列表诊断</info>（只读，不写任何表）');
        $output->writeln('当前实例环境 ESIGN_ENV：<info>' . EsignClient::env() . '</info>');
        $output->writeln('');

        // ---- [1/3] 数据分布 ----
        $output->writeln('<comment>[1/3] esign_sign_flow 数据分布</comment>');
        try {
            $rows = Db::name('esign_sign_flow')
                ->field('env, COUNT(*) AS total, SUM(CASE WHEN del_time IS NULL THEN 1 ELSE 0 END) AS alive')
                ->group('env')
                ->select()
                ->toArray();
        } catch (\Throwable $e) {
            $output->writeln('  <error>查询失败：' . $e->getMessage() . '</error>');
            $output->writeln('  若提示表不存在，请先执行 sql/feature_esign.sql。');
            return self::FAILURE;
        }

        if (empty($rows)) {
            $output->writeln('  表为空 —— 尚无任何签署记录。');
            $output->writeln('  这不是列表 bug：先确认签署流程是否真的创建过（`php webman esign:sign-demo`）。');
            return self::SUCCESS;
        }

        foreach ($rows as $r) {
            $output->writeln(sprintf('  env=<info>%-9s</info> 全部=%-5d 未删除(del_time IS NULL)=%d',
                '[' . (string)$r['env'] . ']', (int)$r['total'], (int)$r['alive']));
        }
        $output->writeln('');

        // ---- [2/3] 各类入参下真实服务返回的 total ----
        // 全部调用后台真实服务方法，避免"另写查询"与线上口径不一致
        $service = new EsignSignFlowService();
        $cases = [
            '默认（后台打开页面时实际发出的参数）' => [],
            // 前端「环境」列是 search:'select'，选中后经 filter 提交（**不是 URL 参数**）
            '搜索表单选「环境=沙箱」'              => ['filter' => '{"env":"sandbox"}', 'op' => '{"env":"="}'],
            '搜索表单选「环境=生产」'              => ['filter' => '{"env":"prod"}', 'op' => '{"env":"="}'],
            'URL 参数 env=sandbox'                 => ['env' => 'sandbox'],
            'URL 参数 env=prod'                    => ['env' => 'prod'],
            'URL 参数 env=all（不施加 env 条件）'   => ['env' => 'all'],
        ];

        $output->writeln('<comment>[2/3] 列表服务在各入参下的命中数（调用真实服务方法）</comment>');
        $totals = [];
        foreach ($cases as $name => $extra) {
            $params = array_merge(['page' => 1, 'limit' => 15, 'filter' => '{}', 'op' => '{}'], $extra);
            $resp = $service->getFlowList($params);
            if (!$resp->isSuccess()) {
                $output->writeln(sprintf('  %-38s <error>查询失败：%s</error>', $name, $resp->getMsg()));
                continue;
            }
            $data = $resp->getData();
            $total = (int)($data['total'] ?? 0);
            $totals[$name] = $total;
            $output->writeln(sprintf('  %-38s total=%s', $name,
                $total > 0 ? '<info>' . $total . '</info>' : '<error>0</error>'));
        }
        $output->writeln('');

        // ---- [3/3] 结论 ----
        $output->writeln('<comment>[3/3] 结论</comment>');
        $defaultTotal = $totals['默认（后台打开页面时实际发出的参数）'] ?? 0;
        if ($defaultTotal > 0) {
            $output->writeln('  <info>默认入参即可查到 ' . $defaultTotal . ' 条 —— 列表本身正常。</info>');
            $output->writeln('  若后台页面仍显示空，请检查：① 是否有登录态/权限；② 浏览器实际请求的 URL 参数。');
            return self::SUCCESS;
        }

        $output->writeln('  <error>默认入参命中 0 条。</error>');
        if (($totals['搜索表单选「环境=沙箱」'] ?? 0) === 0) {
            $output->writeln('  ⚠️ 连「搜索表单选环境=沙箱」也是 0 —— 说明环境条件被**重复 AND**，');
            $output->writeln('     即默认环境过滤与搜索条件冲突（两者同时生效时必然为空）。');
        }
        if (($totals['URL 参数 env=sandbox'] ?? 0) > 0) {
            $output->writeln('  → 数据在**沙箱**环境维度下：用 <info>?env=sandbox</info> 可直接查看。');
        }
        if (($totals['URL 参数 env=prod'] ?? 0) === 0) {
            $output->writeln('  → 该库**没有任何生产记录**，故按生产过滤时为空属正常。');
        }
        $output->writeln('');
        $output->writeln('  说明：列表的 env 来源优先级为「URL 参数 env > 搜索表单 filter.env > 当前实例环境」；');
        $output->writeln('       传 <info>env=all</info> 可查看全部环境（不施加 env 条件）。');

        return self::SUCCESS;
    }
}
