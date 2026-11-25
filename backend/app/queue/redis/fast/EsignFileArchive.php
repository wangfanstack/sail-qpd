<?php

namespace app\queue\redis\fast;

use app\api\service\distributor\DistributorSignService;
use Webman\RedisQueue\Consumer;

/**
 * 已签协议文件归档队列消费者
 *
 * 依据：docs/分销协议e签宝接入方案-v3.2.md §15.1
 *
 * 职责：调 `file-download-url` → 下载 PDF → 转存**私有前缀**
 *       `esign/{env}/{yyyy}/{MM}/{sign_flow_id}.pdf` → 回写 `file_object`（objectKey）。
 *
 * 约束：**禁止调用 `AliyunOssService::publicUrl()`**（该前缀为私有读，对外一律用签名 URL）。
 * 重试：依赖 redis-queue 配置（`max_attempts=5` / `retry_seconds=5`），
 *       故本消费者在失败时**直接抛异常**以触发重试。
 */
class EsignFileArchive implements Consumer
{
    /** 要消费的队列名（与 DistributorSignService::ARCHIVE_QUEUE 严格一致） */
    public $queue = 'esign-archive-queue';

    /** 连接名，对应 config/plugin/webman/redis-queue/redis.php */
    public $connection = 'default';

    /**
     * @param array $data ['flow_id' => int]
     */
    public function consume($data)
    {
        $flowId = (int)($data['flow_id'] ?? 0);
        if ($flowId <= 0) {
            return;
        }
        try {
            // 抛异常交由 redis-queue 按 max_attempts / retry_seconds 退避重试
            (new DistributorSignService())->archiveSignedFile($flowId);
        } catch (\Throwable $e) {
            // ⚠️ **必须留痕**：redis-queue 重试耗尽后会**静默丢弃**任务，
            //    若此处不记日志，用户侧只会看到永久「协议文件生成中，请稍后重试」，
            //    运维侧毫无线索（实测踩坑：出站 IP 白名单未登记导致归档 403，
            //    静默失败多日无人发现）。
            //    恢复方式：修好后执行 `php webman esign:flow --archive-pending` 补归档。
            setErrLog('签署文件归档失败 flowId=' . $flowId . '（将按队列策略重试；'
                . '耗尽后需 --archive-pending 补归档）', $e);
            throw $e;
        }
    }
}
