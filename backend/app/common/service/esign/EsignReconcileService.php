<?php

namespace app\common\service\esign;

use app\api\service\distributor\DistributorSignService;
use app\common\model\esign\EsignSignFlow;

/**
 * 签署状态对账兜底任务
 *
 * 依据：docs/分销协议e签宝接入方案-v3.2.md §16.1
 *
 * 调度方式：在 `system_settlement` 登记 `type=1`、`code='esign_reconcile'` 任务，
 * 由 `process\Task` → `TaskService::addCrontab()` 注册后，到点通过 `time-queue`
 * 分发到 `TimeQueue::consume()` 的 `case 'esign_reconcile'`。
 *
 * ⚠️ 本类**不是** `app/command` CLI 脚本（那样依赖外部 crontab 且后台无法开关）。
 */
class EsignReconcileService
{
    /** 视为「卡住」的阈值（秒），与调度频率一致 */
    private const STALE_SECONDS = 300;

    /** 单次处理上限 */
    private const BATCH_LIMIT = 200;

    /**
     * 扫描并修正卡在中途的签署流程
     *
     * 扫描条件：`status IN (0,1)` AND `env = 当前环境` AND `last_check_time < now - 300`
     *
     * @return array{scanned:int,ok:int,fail:int}
     */
    public function run(int $limit = self::BATCH_LIMIT): array
    {
        $env = EsignClient::env();
        $deadline = time() - self::STALE_SECONDS;
        $limit = max(1, min($limit, self::BATCH_LIMIT));

        $rows = (new EsignSignFlow())
            ->whereIn('status', EsignSignFlow::STATUS_IN_PROGRESS)
            ->where('env', $env)
            ->where('last_check_time', '<', $deadline)
            ->whereNull('del_time')
            ->order('last_check_time', 'asc')
            ->limit($limit)
            ->select();

        $result = ['scanned' => 0, 'ok' => 0, 'fail' => 0, 'archive' => 0];
        $signService = new DistributorSignService();

        foreach ($rows as $row) {
            $result['scanned']++;
            try {
                // force=true：忽略 30s 节流（本任务本身已是 5 分钟级）
                $signService->reconcileFlow($row, true);
                $result['ok']++;
            } catch (\Throwable $e) {
                $result['fail']++;
                // last_check_time 已在 reconcileFlow 内按「无论结果如何都更新」处理；
                // 若查询本身抛错（未能写入），此处补写以免同批记录被反复扫描
                try {
                    (new EsignSignFlow())->where('id', (int)$row['id'])->save([
                        'last_check_time' => time(),
                        'update_time'     => msectime(),
                    ]);
                } catch (\Throwable $inner) {
                    // 忽略：下轮重试
                }
                setErrLog('签署对账失败 signFlowId=' . (string)$row['sign_flow_id'], $e);
            }
        }

        // 失败率超阈值告警（可用性保障 §16.2）
        if ($result['scanned'] >= 10 && $result['fail'] / $result['scanned'] > 0.5) {
            setErrLog('签署对账失败率过高：' . json_encode($result, JSON_UNESCAPED_UNICODE));
        }

        // ② 补投归档：扫描「已完成但 file_object 为空」
        //
        // 为什么必须在这里兜底：归档走 redis-queue，**重试耗尽后任务被静默丢弃**。
        // 一旦外部原因（最典型是出站 IP 白名单未登记导致 403）使归档持续失败，
        // 用户侧只会看到永久「协议文件生成中，请稍后重试」，且**永远不会自愈**
        //（本条扫描即自愈路径：外部原因修好后，下一轮自动补投）。
        $result['archive'] = $this->retryArchive($env, $deadline, $limit);

        return $result;
    }

    /**
     * 补投「已完成但未归档」流程的归档任务
     *
     * 用 `last_check_time` 作节流（与主扫描共用字段）：仅在超过 STALE_SECONDS 未处理时才重投，
     * 避免每轮都对同一批失败记录重投造成队列堆积。
     *
     * @return int 本轮补投条数
     */
    private function retryArchive(string $env, int $deadline, int $limit): int
    {
        try {
            $rows = (new EsignSignFlow())
                ->where('status', EsignSignFlow::STATUS_FINISHED)
                ->where('env', $env)
                ->where('file_object', '')
                ->where('last_check_time', '<', $deadline)
                ->whereNull('del_time')
                ->order('last_check_time', 'asc')
                ->limit($limit)
                ->select();
        } catch (\Throwable $e) {
            setErrLog('扫描待补归档流程失败', $e);
            return 0;
        }

        if (empty($rows)) {
            return 0;
        }

        $sent = 0;
        $service = new DistributorSignService();
        foreach ($rows as $row) {
            // 先更新节流时间（无论投递是否成功），避免失败时每轮重投
            try {
                (new EsignSignFlow())->where('id', (int)$row['id'])->save([
                    'last_check_time' => time(),
                    'update_time'     => msectime(),
                ]);
            } catch (\Throwable $e) {
                // 忽略：仍尝试投递
            }
            try {
                $service->enqueueArchive((int)$row['id']);
                $sent++;
            } catch (\Throwable $e) {
                setErrLog('补投归档任务失败 flowId=' . (int)$row['id'], $e);
            }
        }

        if ($sent > 0) {
            setErrLog('补投签署文件归档任务 ' . $sent . ' 条（原归档任务曾失败或被丢弃）');
        }
        return $sent;
    }
}
