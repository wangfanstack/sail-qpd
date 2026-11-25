<?php

namespace app\common\service\course;

use app\common\model\course\CourseVideo;
use app\common\service\AliyunOssService;
use app\common\service\AliyunVodService;
use support\Log;

/**
 * 课程视频封面（VOD 首帧截帧）服务
 *
 * 链路：
 *   1. 转码完成后（或后台手动触发）调 submitSnapshot()：向 VOD 提交截图作业（首帧，默认 0ms，可配置）；
 *   2. VOD 截图完成推送 SnapshotComplete 事件 → CourseVodCallbackService 委托 handleSnapshotCallback()：
 *      解析截图地址 → 下载 → 转存自有 OSS → 回写 course_video.cover_image（可选同步回写 VOD 媒资封面）；
 *   3. 回调丢失时由 ensureCover() 兜底（ListSnapshots 取最近一次截图转存；没有则重新提交作业）。
 *
 * 关键设计：
 *   - 「已有封面不覆盖」：人工设置或已生成的首帧封面不会被后续回调/VOD 默认中间帧覆盖（除 force 重截）；
 *   - 「防重复提交」：生成中且距上次提交不足 90s 的作业不再重复提交；
 *   - 截图地址仅来自 VOD 回调 / VOD OpenAPI 返回值，不接受用户输入，无 SSRF 风险面。
 */
class CourseCoverService
{
    /** 转存目录（bucket 内，位于 aliyun_bucket_path 之下） */
    private const COVER_DIR = 'course_cover';

    /** 生成中防重复提交窗口（毫秒） */
    private const SUBMIT_DEDUP_MS = 90000;

    /** 截图下载大小上限（字节，防异常大文件） */
    private const DOWNLOAD_MAX_BYTES = 10 * 1024 * 1024;

    // ===================== 对外开放 =====================

    /**
     * 提交首帧截图作业（幂等）
     *
     * @param CourseVideo $video 视频记录（需含 vod_video_id）
     * @param array       $opt   force（强制重截/覆盖已有封面）/ offset_ms（截图时刻，毫秒）
     * @return array{ok:bool,skipped?:bool,job_id?:string,msg?:string}
     */
    public function submitSnapshot(CourseVideo $video, array $opt = []): array
    {
        $vodVideoId = (string)$video['vod_video_id'];
        if ($vodVideoId === '') {
            return ['ok' => false, 'msg' => '该视频无 VOD 视频ID，无法截取封面'];
        }
        $force = !empty($opt['force']);

        // 幂等 1：已有封面且非强制 → 不提交（避免覆盖人工/首帧封面）
        if (!$force && (string)$video['cover_image'] !== '') {
            return ['ok' => true, 'skipped' => true, 'msg' => '已有封面，跳过截帧'];
        }
        // 幂等 2：生成中且近期已提交 → 不重复提交（防连点/重复同步触发多作业）
        if (!$force
            && (int)$video['cover_snapshot_status'] === CourseVideo::COVER_SNAPSHOT_DOING
            && msectime() - (int)$video['cover_snapshot_time'] < self::SUBMIT_DEDUP_MS) {
            return ['ok' => true, 'skipped' => true, 'msg' => '封面生成中，请稍后刷新'];
        }

        $extra = [];
        if (isset($opt['offset_ms']) && $opt['offset_ms'] !== '' && $opt['offset_ms'] !== null) {
            $extra['offset_ms'] = (int)$opt['offset_ms'];
        }

        try {
            $res = (new AliyunVodService())->submitSnapshotJob($vodVideoId, $extra);
        } catch (\Throwable $e) {
            $this->markStatus($video, CourseVideo::COVER_SNAPSHOT_FAIL);
            Log::warning('[course-cover] 提交截图作业失败 video=' . $video['id'] . ' vod=' . $vodVideoId . '：' . $e->getMessage());
            return ['ok' => false, 'msg' => '提交截图作业失败：' . mb_substr($e->getMessage(), 0, 120)];
        }

        $this->markStatus($video, CourseVideo::COVER_SNAPSHOT_DOING);
        Log::info('[course-cover] 已提交首帧截图作业 video=' . $video['id'] . ' vod=' . $vodVideoId
            . ' job=' . ($res['job_id'] ?? ''));

        return ['ok' => true, 'job_id' => (string)($res['job_id'] ?? '')];
    }

    /**
     * 兜底：确保视频有封面（同步/手动同步链路调用）
     *
     * 顺序：已有封面 → 跳过；已有可拉取的截图 → 转存落库；否则提交截图作业。
     *
     * @return array{ok:bool,skipped?:bool,stored?:bool,submitted?:bool,msg?:string}
     */
    public function ensureCover(CourseVideo $video): array
    {
        if ((string)$video['cover_image'] !== '') {
            return ['ok' => true, 'skipped' => true, 'msg' => '已有封面'];
        }
        $vodVideoId = (string)$video['vod_video_id'];
        if ($vodVideoId === '') {
            return ['ok' => false, 'msg' => '无 VOD 视频ID'];
        }

        // 先看 VOD 是否已有「我们提交的」普通截图（回调丢失场景）
        $url = $this->fetchLatestSnapshotUrl($vodVideoId);
        if ($url !== '') {
            $stored = $this->storeCover($video, $url);
            return $stored
                ? ['ok' => true, 'stored' => true, 'msg' => '已从 VOD 截图转存封面']
                : ['ok' => false, 'msg' => '截图转存失败，请稍后重试'];
        }

        $res = $this->submitSnapshot($video);
        if (!empty($res['ok'])) {
            $res['submitted'] = empty($res['skipped']);
        }
        return $res;
    }

    /**
     * 处理 VOD SnapshotComplete 回调
     */
    public function handleSnapshotCallback(CourseVideo $video, array $payload): void
    {
        if ((string)($payload['Status'] ?? 'success') !== 'success') {
            $reason = trim((string)($payload['ErrorCode'] ?? '') . ' ' . (string)($payload['ErrorMessage'] ?? ''));
            $this->markStatus($video, CourseVideo::COVER_SNAPSHOT_FAIL);
            Log::warning('[course-cover] 截图作业失败 video=' . $video['id'] . ' vod=' . $video['vod_video_id'] . '：' . $reason);
            return;
        }

        $url = $this->resolveSnapshotUrlFromCallback($payload);
        if ($url === '') {
            // 回调未携带可直接使用的地址（字段缺失/相对规则）→ 走 OpenAPI 兜底
            $url = $this->fetchLatestSnapshotUrl((string)$video['vod_video_id']);
        }
        if ($url === '') {
            $this->markStatus($video, CourseVideo::COVER_SNAPSHOT_FAIL);
            Log::warning('[course-cover] 截图回调未解析到可用地址 video=' . $video['id'] . ' vod=' . $video['vod_video_id']);
            return;
        }

        $this->storeCover($video, $url);
    }

    /**
     * 从 SnapshotComplete 回调 payload 解析截图地址
     *
     * 官方结构（HTTP 回调 Body）：
     *   - 顶层 CoverUrl：封面截图（CoverSnapshot）完成时直接给出；
     *   - SnapshotInfos[]：含 SnapshotFormat / SnapshotRegular（地址规则，占位 {SnapshotCount} 需替换为 5 位补零序号）。
     *   注意：不存在 SnapshotUrl 字段。
     */
    public function resolveSnapshotUrlFromCallback(array $payload): string
    {
        $coverUrl = trim((string)($payload['CoverUrl'] ?? ''));
        if ($coverUrl !== '' && $this->isHttpUrl($coverUrl)) {
            return $coverUrl;
        }

        $infos = is_array($payload['SnapshotInfos'] ?? null) ? $payload['SnapshotInfos'] : [];
        $rule = '';
        foreach ($infos as $info) {
            if (!is_array($info)) {
                continue;
            }
            if ((string)($info['Status'] ?? 'success') !== 'success') {
                continue;
            }
            $candidate = trim((string)($info['SnapshotRegular'] ?? ''));
            if ($candidate === '') {
                $candidate = trim((string)($info['SnapshotFormat'] ?? ''));
            }
            if ($candidate !== '') {
                $rule = $candidate;
            }
        }
        if ($rule === '') {
            return '';
        }
        // 我们的截图作业固定 Count=1 → 规则中的序列号取第 1 张（5 位补零）
        $url = str_replace('{SnapshotCount}', '00001', $rule);

        return $this->isHttpUrl($url) ? $url : '';
    }

    /**
     * 拉取 VOD 最近一次成功的「普通截图」地址（手工/接口提交的截图）
     */
    public function fetchLatestSnapshotUrl(string $vodVideoId): string
    {
        if ($vodVideoId === '') {
            return '';
        }
        try {
            $res = (new AliyunVodService())->listSnapshots($vodVideoId, 'NormalSnapshot', 3600);
        } catch (\Throwable $e) {
            Log::warning('[course-cover] 拉取截图列表失败 vod=' . $vodVideoId . '：' . $e->getMessage());
            return '';
        }
        foreach (($res['list'] ?? []) as $item) {
            $url = (string)($item['url'] ?? '');
            if ($url !== '') {
                return $url;
            }
        }
        return '';
    }

    /**
     * 下载截图 → 转存自有 OSS（或按配置直存 VOD URL）→ 落库 + 可选回写 VOD 媒资封面
     *
     * @param bool $force 覆盖已有封面（手动重截场景）
     */
    public function storeCover(CourseVideo $video, string $sourceUrl, bool $force = false): bool
    {
        if (!$force && (string)$video['cover_image'] !== '') {
            // 已有封面（人工/首帧）→ 静默忽略，避免被 VOD 默认中间帧/迟到回调覆盖
            return true;
        }

        try {
            $content = $this->download($sourceUrl);
        } catch (\Throwable $e) {
            $this->markStatus($video, CourseVideo::COVER_SNAPSHOT_FAIL);
            Log::warning('[course-cover] 截图下载失败 video=' . $video['id'] . '：' . $e->getMessage());
            return false;
        }

        $storeMode = (string)config('vod.snapshot_store', 'oss');
        $relative = $sourceUrl; // vod_url 模式：完整 URL 直存
        if ($storeMode !== 'vod_url') {
            try {
                $oss = new AliyunOssService();
                $object = $oss->buildObject(self::COVER_DIR, (string)$video['vod_video_id'] . '_' . msectime() . '.jpg');
                $relative = $oss->putObject($object, $content, 'image/jpeg');
            } catch (\Throwable $e) {
                $this->markStatus($video, CourseVideo::COVER_SNAPSHOT_FAIL);
                Log::warning('[course-cover] 截图转存 OSS 失败 video=' . $video['id'] . '：' . $e->getMessage());
                return false;
            }
        }

        $video->save([
            'cover_image'           => $relative,
            'cover_snapshot_status' => CourseVideo::COVER_SNAPSHOT_DONE,
            'cover_snapshot_time'   => msectime(),
            'update_time'           => msectime(),
        ]);

        // 可选：回写 VOD 媒资封面（便于控制台查看与 GetVideoInfo 回读兜底）
        if (filter_var(config('vod.snapshot_sync_vod_cover', true), FILTER_VALIDATE_BOOL)) {
            try {
                (new AliyunVodService())->updateVideoInfo((string)$video['vod_video_id'], [
                    'cover_url' => ossFullUrl($relative),
                ]);
            } catch (\Throwable $e) {
                // 回写失败不影响本地封面（已落库），仅记日志
                Log::warning('[course-cover] 回写 VOD 媒资封面失败 video=' . $video['id'] . '：' . $e->getMessage());
            }
        }

        Log::info('[course-cover] 首帧封面已生成 video=' . $video['id'] . ' vod=' . $video['vod_video_id']
            . ' cover=' . mb_substr($relative, 0, 150));
        return true;
    }

    // ===================== 私有 =====================

    private function markStatus(CourseVideo $video, int $status): void
    {
        $video->save([
            'cover_snapshot_status' => $status,
            'cover_snapshot_time'   => msectime(),
            'update_time'           => msectime(),
        ]);
    }

    /**
     * 下载截图（来源仅限 VOD 回调/OpenAPI 返回值，不接受用户输入）
     *
     * @throws \RuntimeException
     */
    private function download(string $url): string
    {
        if (!$this->isHttpUrl($url)) {
            throw new \RuntimeException('截图地址非法：' . mb_substr($url, 0, 120));
        }
        // 纵深防御（fail-closed）：地址来源虽为 VOD 回调/OpenAPI，但回调鉴权可被配置关闭，
        // 收口后即使被诱导也拿不到内网地址。放行规则见 assertDownloadHostAllowed()
        $this->assertDownloadHostAllowed($url);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $resp = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $size = (int)curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
        curl_close($ch);

        if ($resp === false) {
            throw new \RuntimeException('请求失败：' . $err . '(#' . $errno . ')');
        }
        if ($status !== 200) {
            throw new \RuntimeException('HTTP ' . $status);
        }
        if ($resp === '') {
            throw new \RuntimeException('响应内容为空');
        }
        if (strlen($resp) > self::DOWNLOAD_MAX_BYTES || $size > self::DOWNLOAD_MAX_BYTES) {
            throw new \RuntimeException('截图文件超过大小上限');
        }
        return $resp;
    }

    /**
     * 截图下载域名校验（fail-closed，防 SSRF），任一规则命中即放行：
     *   1. 阿里云官方域名：*.aliyuncs.com / *.aliyun.com / *.aliyundoc.com（VOD/OSS 默认截图域名）；
     *   2. 项目自有 OSS 源站 / CDN 域名（sysConfig oss 配置，截图已落自有 OSS 或走 CDN 回源的场景）；
     *   3. 显式白名单 config('vod.download_allow_hosts')：
     *      支持精确域名（vod.example.com）或通配后缀（*.example.com），
     *      来源 env VOD_DOWNLOAD_ALLOW_HOSTS（逗号分隔），也容忍直接填写完整 URL。
     *
     * 说明：VOD 使用「自有 CDN 域名」时截图 URL 形如 http://vod.example.com/...，
     * 必须登记白名单（或 *.主域名），否则截图转存会失败。
     *
     * @throws \RuntimeException
     */
    private function assertDownloadHostAllowed(string $url): void
    {
        $host = strtolower((string)parse_url($url, PHP_URL_HOST));
        if ($host === '') {
            throw new \RuntimeException('截图地址缺少域名：' . mb_substr($url, 0, 120));
        }

        // 1. 阿里云官方域名
        foreach (['.aliyuncs.com', '.aliyun.com', '.aliyundoc.com'] as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return;
            }
        }

        // 2. 项目自有 OSS 源站 / CDN 域名
        foreach ([ossCdnHost(), ossOriginHost()] as $own) {
            $own = trim((string)$own);
            if ($own === '') {
                continue;
            }
            $probe = strpos($own, '//') === false ? ('https://' . $own) : $own;
            $ownHost = strtolower((string)parse_url($probe, PHP_URL_HOST));
            if ($ownHost !== '' && $host === $ownHost) {
                return;
            }
        }

        // 3. 显式白名单（精确匹配 / *.主域名 通配后缀）
        foreach ((array)config('vod.download_allow_hosts', []) as $allow) {
            $allow = strtolower(trim((string)$allow));
            if ($allow === '') {
                continue;
            }
            // 容忍填写完整 URL（http://vod.example.com/x → vod.example.com）
            if (strpos($allow, '//') !== false) {
                $allow = strtolower((string)parse_url($allow, PHP_URL_HOST));
            } elseif (str_contains($allow, '/')) {
                $allow = explode('/', $allow)[0];
            }
            if ($allow === '') {
                continue;
            }
            if (str_starts_with($allow, '*.')) {
                $suffix = substr($allow, 1); // ".example.com"
                if (str_ends_with($host, $suffix) || $host === substr($suffix, 1)) {
                    return;
                }
            } elseif ($host === $allow) {
                return;
            }
        }

        throw new \RuntimeException('截图地址域名不在白名单：' . mb_substr($url, 0, 120)
            . '（如为 VOD 自有 CDN 域名，请在 .env 配置 VOD_DOWNLOAD_ALLOW_HOSTS=该域名或 *.主域名 后重启生效）');
    }

    private function isHttpUrl(string $url): bool
    {
        return (bool)preg_match('#^https?://#i', $url);
    }
}
