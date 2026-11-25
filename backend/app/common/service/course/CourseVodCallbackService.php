<?php

namespace app\common\service\course;

use app\common\model\course\Course;
use app\common\model\course\CourseVideo;
use support\Log;
use support\Request;
use support\Response;

/**
 * 阿里云视频点播（VOD）事件回调处理
 *
 * 负责：
 *  - 校验阿里云回调签名（ROA/ACS 算法，回调鉴权开启时）
 *  - 分发转码完成 / 上传完成 / 截图完成 / AI 审核完成 事件
 *  - 将结果回写到 course_video（play_url / duration / definitions / cover_image / 转码状态 / 审核状态）
 *
 * 说明：VOD 仅以 HTTP 状态码判断回调是否成功（200 即视为成功），
 * 因此无论事件是否需落库，只要处理无误均返回 200 + {"Status":"OK"}。
 */
class CourseVodCallbackService
{
    /** 清晰度 Definition -> 中文标签（对齐阿里云 VOD 转码模板） */
    private const DEFINITION_LABEL = [
        'OD'  => '原画',
        'LD'  => '流畅',
        'SD'  => '标清',
        'HD'  => '高清',
        'FHD' => '超清',
        '2K'  => '2K',
        '4K'  => '4K',
    ];

    public function handle(Request $request): Response
    {
        if ($this->needVerify() && !$this->verify($request)) {
            Log::warning('VOD 回调签名校验失败', [
                'ip'         => $request->getRealIp(),
                'authorization' => substr((string)$request->header('Authorization', ''), 0, 32),
            ]);
            return response('signature verify failed', 403);
        }

        // 读取原始请求体：统一使用 Webman 原生 rawBody()。
        // 说明：getContent() 是项目自定义 Request（app\common\basic\Request）的别名方法，
        // 本方法签名声明的是 support\Request（无该方法），静态分析会报 Undefined method；
        // 两者实现等价（getContent() 内部即 return rawBody()），故不再做冗余兜底。
        $raw = (string)$request->rawBody();
        $payload = json_decode($raw, true);
        if (!is_array($payload) || empty($payload)) {
            // 兼容 form 表单（application/x-www-form-urlencoded）回调
            $payload = $request->post();
        }

        if (empty($payload) || empty($payload['VideoId'])) {
            Log::warning('VOD 回调缺少 VideoId', ['raw' => mb_substr($raw, 0, 512)]);
            return response(json_encode(['Status' => 'OK']), 200, ['Content-Type' => 'application/json']);
        }

        $event = (string)($payload['Event'] ?? '');
        try {
            switch ($event) {
                case 'TranscodeComplete':
                    $this->onTranscodeComplete($payload);
                    break;
                case 'FileUploadComplete':
                case 'UploadComplete':
                    $this->onUploadComplete($payload);
                    break;
                case 'SnapshotComplete':
                case 'MediaSnapshotComplete': // 兼容历史拼写（阿里云实际事件名为 SnapshotComplete）
                    $this->onSnapshotComplete($payload);
                    break;
                case 'AIMediaAuditComplete':
                    $this->onAuditComplete($payload);
                    break;
                default:
                    Log::info('VOD 回调未处理的事件类型：' . $event, ['videoId' => $payload['VideoId']]);
            }
        } catch (\Throwable $e) {
            // 处理异常不应导致 VOD 反复重试失败，记录后仍以 200 响应
            Log::error('VOD 回调事件处理异常：' . $e->getMessage(), ['event' => $event]);
        }

        return response(json_encode(['Status' => 'OK']), 200, ['Content-Type' => 'application/json']);
    }

    // ===================== 事件处理 =====================

    /**
     * 转码完成（或失败）
     */
    private function onTranscodeComplete(array $payload): void
    {
        $video = $this->findByVodId((string)$payload['VideoId']);
        if (empty($video)) {
            return;
        }
        $status = (string)($payload['Status'] ?? 'success');
        if ($status !== 'success') {
            $video->save(['transcode_status' => CourseVideo::TRANSCODE_FAIL, 'update_time' => msectime()]);
            return;
        }

        // 防御性归一化：异常/兼容形态下这两个字段可能不是数组，
        // 直接 foreach / 下标访问会抛异常导致整次事件被丢弃，统一兜底为空数组
        $mediaBasic  = is_array($payload['MediaBasicInfo'] ?? null) ? $payload['MediaBasicInfo'] : [];
        $streamInfos = is_array($payload['StreamInfos'] ?? null) ? $payload['StreamInfos'] : [];
        $duration = $this->parseDuration($mediaBasic['Duration'] ?? ($streamInfos[0]['Duration'] ?? 0));
        $definitions = [];
        $playUrl = '';
        foreach ($streamInfos as $s) {
            $definition = (string)($s['Definition'] ?? '');
            $fileUrl = (string)($s['FileUrl'] ?? '');
            $format = strtolower((string)($s['Format'] ?? ''));
            $definitions[] = [
                'definition' => $definition,
                'label'      => self::DEFINITION_LABEL[$definition] ?? $definition,
                'file_url'   => $fileUrl,
                'width'      => (int)($s['Width'] ?? 0),
                'height'     => (int)($s['Height'] ?? 0),
                'bitrate'    => (int)($s['Bitrate'] ?? 0),
                'format'     => $format,
            ];
            // 优先选 HLS（m3u8）作为播放地址，自适应清晰度；否则取首个可播地址
            if ($format === 'm3u8' && $fileUrl !== '' && $playUrl === '') {
                $playUrl = $fileUrl;
            } elseif ($playUrl === '' && $fileUrl !== '') {
                $playUrl = $fileUrl;
            }
        }

        // 封面：默认不写 VOD 平台封面（平台默认取截图中帧，且开启 URL 鉴权时直链会 403），
        // 改由 CourseCoverService 生成首帧封面（见下方 maybeSubmitCoverSnapshot）；
        // 仅当自动截帧总开关关闭（回滚场景）时保留旧行为，写入平台封面，保证功能可一键退回。
        $save = [
            'transcode_status' => CourseVideo::TRANSCODE_DONE,
            'duration'         => $duration,
            'play_url'         => $playUrl,
            'definitions'      => empty($definitions) ? '' : json_encode($definitions, JSON_UNESCAPED_UNICODE),
            'update_time'      => msectime(),
        ];
        if (!filter_var(config('vod.auto_snapshot', true), FILTER_VALIDATE_BOOL)) {
            $cover = (string)($mediaBasic['CoverURL'] ?? '');
            if ($cover === '' && !empty($payload['Snapshots'][0])) {
                $cover = (string)$payload['Snapshots'][0];
            }
            if ($cover !== '') {
                $save['cover_image'] = $cover;
            }
        }
        $video->save($save);

        // 视频时长回写后同步课程总时长（课程列表/详情的 duration 依赖该冗余字段）；
        // 同步失败不能影响回调返回 200，否则 VOD 会持续重试回调。
        try {
            Course::syncDuration((int)$video['course_id']);
        } catch (\Throwable $e) {
            Log::warning('[course] 课程总时长同步失败 course=' . $video['course_id'] . '：' . $e->getMessage());
        }

        // 首帧封面：转码完成后自动提交截图作业（失败只记日志，不影响转码落库与回调返回 200）
        $this->maybeSubmitCoverSnapshot($video);
    }

    /**
     * 转码完成后提交首帧封面截图作业（配置开关 + 幂等由 CourseCoverService 保证）
     */
    private function maybeSubmitCoverSnapshot(CourseVideo $video): void
    {
        if (!filter_var(config('vod.auto_snapshot', true), FILTER_VALIDATE_BOOL)) {
            return;
        }
        try {
            (new CourseCoverService())->submitSnapshot($video);
        } catch (\Throwable $e) {
            Log::warning('[course-cover] 转码完成后提交截图作业异常 video=' . $video['id'] . '：' . $e->getMessage());
        }
    }

    /**
     * 上传完成：标记为「转码中」，等待转码完成回调回写播放地址
     */
    private function onUploadComplete(array $payload): void
    {
        $video = $this->findByVodId((string)$payload['VideoId']);
        if (empty($video)) {
            return;
        }
        if ((int)$video['transcode_status'] === CourseVideo::TRANSCODE_NONE) {
            $video->save(['transcode_status' => CourseVideo::TRANSCODE_DOING, 'update_time' => msectime()]);
        }
    }

    /**
     * 截图完成（SnapshotComplete）：解析截图地址 → 下载转存自有 OSS → 回写封面
     *
     * 字段说明（官方）：顶层 CoverUrl 为封面截图地址；SnapshotInfos[].SnapshotRegular/SnapshotFormat
     * 为地址规则（占位 {SnapshotCount}，5 位补零），不存在 SnapshotUrl 字段。
     * 解析/转存/防覆盖均由 CourseCoverService 统一处理。
     */
    private function onSnapshotComplete(array $payload): void
    {
        $video = $this->findByVodId((string)$payload['VideoId']);
        if (empty($video)) {
            return;
        }
        (new CourseCoverService())->handleSnapshotCallback($video, $payload);
    }

    /**
     * AI 审核完成：结果建议映射为审核状态
     */
    private function onAuditComplete(array $payload): void
    {
        $video = $this->findByVodId((string)$payload['VideoId']);
        if (empty($video)) {
            return;
        }
        if ((string)($payload['Status'] ?? '') !== 'success') {
            $video->save(['audit_status' => CourseVideo::AUDIT_REJECT, 'update_time' => msectime()]);
            return;
        }
        $suggestion = strtolower((string)($payload['Data']['Suggestion'] ?? 'pass'));
        $auditStatus = $suggestion === 'block' ? CourseVideo::AUDIT_REJECT
            : ($suggestion === 'review' ? CourseVideo::AUDIT_PENDING : CourseVideo::AUDIT_PASS);
        $video->save(['audit_status' => $auditStatus, 'update_time' => msectime()]);
    }

    // ===================== 工具 =====================

    private function findByVodId(string $vodVideoId): ?CourseVideo
    {
        if ($vodVideoId === '') {
            return null;
        }
        return (new CourseVideo())->where('vod_video_id', $vodVideoId)
            ->whereNull('del_time')
            ->find();
    }

    private function parseDuration($value): int
    {
        if (empty($value)) {
            return 0;
        }
        return (int)round((float)$value);
    }

    private function needVerify(): bool
    {
        return (bool)config('vod.callback_verify', false);
    }

    /**
     * 阿里云回调签名校验（ROA/ACS 算法）
     * 参考：Authorization: ACS <AccessKeyId>:<Signature>
     * Signature = Base64( HMAC-SHA1( AccessKeySecret, StringToSign ) )
     */
    private function verify(Request $request): bool
    {
        $auth = (string)$request->header('Authorization', '');
        if ($auth === '' || !preg_match('/^ACS\s+([^:]+):(.+)$/i', $auth, $m)) {
            return false;
        }
        $ak = $m[1];
        $sig = $m[2];

        $oss = sysConfig('oss');
        $config = config('vod');
        $expectedAk = $config['access_key_id'] ?? '';
        $secret = $config['access_key_secret'] ?? '';
        if (($expectedAk === '' || $secret === '') && !empty($oss)) {
            $expectedAk = $expectedAk ?: ($oss['aliyun_accessKeyId'] ?? '');
            $secret = $secret ?: ($oss['aliyun_accessKeySecret'] ?? '');
        }
        if ($secret === '' || $ak !== $expectedAk) {
            return false;
        }

        $calc = base64_encode(hash_hmac('sha1', $this->buildStringToSign($request), $secret, true));
        return hash_equals($calc, $sig);
    }

    private function buildStringToSign(Request $request): string
    {
        $method = strtoupper($request->method());
        $accept = (string)$request->header('Accept', '');
        $contentMd5 = (string)$request->header('Content-MD5', '');
        $contentType = (string)$request->header('Content-Type', '');
        $date = (string)$request->header('Date', '');

        // 规范头：所有 x-acs- 前缀头，按头名（小写）升序拼接为 key:value\n
        $acs = [];
        foreach ($request->header() as $k => $v) {
            $lk = strtolower((string)$k);
            if (str_starts_with($lk, 'x-acs-')) {
                $acs[$lk] = is_array($v) ? implode(',', $v) : (string)$v;
            }
        }
        ksort($acs);
        $canonicalHeaders = '';
        foreach ($acs as $k => $v) {
            $canonicalHeaders .= $k . ':' . trim($v) . "\n";
        }

        // 规范资源：path + 客户端原始 query 串。
        // 注意：不能用 $request->get()（已 URL 解码）再 http_build_query() 重编码——重编码规则
        //（空格→+、冒号→%3A 等）与客户端签名时使用的原始串不一致，含特殊字符参数会 SignatureDoesNotMatch（403）；
        // queryString() 为 Webman 原生方法，直接返回 URI 中的原始 query，与签名口径严格一致。
        $path = $request->path();
        $queryString = (string)$request->queryString();
        $canonicalResource = $queryString !== '' ? $path . '?' . $queryString : $path;

        return $method . "\n"
            . $accept . "\n"
            . $contentMd5 . "\n"
            . $contentType . "\n"
            . $date . "\n"
            . $canonicalHeaders
            . $canonicalResource;
    }
}
