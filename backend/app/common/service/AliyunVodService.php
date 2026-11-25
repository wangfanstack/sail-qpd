<?php

namespace app\common\service;

use support\Log;

/**
 * 阿里云视频点播（VOD）服务端调用封装
 *
 * 仅依赖 PHP 原生 curl，无需额外 VOD SDK。
 * 使用 VOD 公有云 RPC 协议（Action + 签名版本 1.0，HMAC-SHA1）。
 * AK/SK 取自 sysConfig('oss')（与 STS / 上传一致）。
 *
 * 文档：https://help.aliyun.com/zh/vod/developer-reference/api-vod-2017-03-21-overview
 */
class AliyunVodService
{
    /** 清晰度 Definition -> 中文标签（对齐 VOD 转码模板） */
    private const DEFINITION_LABEL = [
        'OD'  => '原画',
        'LD'  => '流畅',
        'SD'  => '标清',
        'HD'  => '高清',
        'FHD' => '超清',
        '2K'  => '2K',
        '4K'  => '4K',
    ];

    private string $accessKeyId;
    private string $accessKeySecret;
    private string $endpoint;

    /**
     * @param string|null $endpoint VOD API 接入点，默认 vod.cn-shanghai.aliyuncs.com
     * @throws \RuntimeException 未配置 AccessKey 时抛出
     */
    public function __construct(?string $endpoint = null)
    {
        $oss = sysConfig('oss');
        $this->accessKeyId = (string)($oss['aliyun_accessKeyId'] ?? '');
        $this->accessKeySecret = (string)($oss['aliyun_accessKeySecret'] ?? '');
        if ($this->accessKeyId === '' || $this->accessKeySecret === '') {
            throw new \RuntimeException('阿里云 AccessKey 未配置（sysConfig oss.aliyun_accessKeyId/Secret）');
        }
        $this->endpoint = $endpoint ?: (string)config('vod.endpoint', 'vod.cn-shanghai.aliyuncs.com');
    }

    /**
     * 获取视频基本信息（状态 / 时长 / 封面 / 转码状态 / 审核状态）
     */
    public function getVideoInfo(string $videoId): array
    {
        $resp = $this->rpc('GetVideoInfo', ['VideoId' => $videoId]);
        $video = $resp['Video'] ?? [];
        return [
            'video_id'         => (string)($video['VideoId'] ?? $videoId),
            'title'            => (string)($video['Title'] ?? ''),
            'duration'         => isset($video['Duration']) ? (int)round((float)$video['Duration']) : 0,
            'cover'            => (string)($video['CoverURL'] ?? ''),
            'status'           => (string)($video['Status'] ?? ''),
            'transcode_status' => $this->mapTranscode($video['TranscodeStatus'] ?? '', $video['Status'] ?? ''),
        ];
    }

    /**
     * 获取播放信息（各清晰度播放地址），返回 play_url（优先 HLS）与 definitions
     */
    public function getPlayInfo(string $videoId): array
    {
        $resp = $this->rpc('GetPlayInfo', ['VideoId' => $videoId]);
        $list = $resp['PlayInfoList']['PlayInfo'] ?? [];
        $definitions = [];
        $playUrl = '';
        foreach ($list as $item) {
            $definition = (string)($item['Definition'] ?? '');
            $fileUrl = (string)($item['PlayURL'] ?? '');
            $format = strtolower((string)($item['Format'] ?? ''));
            $definitions[] = [
                'definition' => $definition,
                'label'      => self::DEFINITION_LABEL[$definition] ?? $definition,
                'file_url'   => $fileUrl,
                'width'      => (int)($item['Width'] ?? 0),
                'height'     => (int)($item['Height'] ?? 0),
                'bitrate'    => (int)($item['Bitrate'] ?? 0),
                'format'     => $format,
            ];
            if ($format === 'm3u8' && $fileUrl !== '' && $playUrl === '') {
                $playUrl = $fileUrl;
            } elseif ($playUrl === '' && $fileUrl !== '') {
                $playUrl = $fileUrl;
            }
        }
        return ['play_url' => $playUrl, 'definitions' => $definitions];
    }

    /**
     * 搜索 VOD 媒资列表（供后台"从 VOD 选片"）
     * @param string $keyword 关键词（标题 / VideoId 模糊匹配）
     * @param array  $extra   page/size/status
     * @return array{total:int,list:array}
     * @throws \RuntimeException
     */
    public function searchMedia(string $keyword = '', array $extra = []): array
    {
        $pageNo   = max(1, (int)($extra['page'] ?? 1));
        $pageSize = min(50, max(1, (int)($extra['size'] ?? 10)));

        $params = [
            'SearchType' => 'video',
            'PageNo'     => $pageNo,
            'PageSize'   => $pageSize,
            // 必须显式声明返回字段：不传 Fields 时 SearchMedia 只返回 MediaId/MediaType/CreationTime
            // 与 Video{VideoId}，拿不到标题、时长、封面、状态（实测确认）
            'Fields'     => 'VideoId,Title,Status,Duration,CoverURL,CreationTime,TranscodeStatus,Description',
        ];
        // 检索条件必须走「媒资搜索协议」的 Match 参数（类 SQL 语法，非 JSON）。
        // 实测：SearchMedia 没有 Keyword / Status 这类顶层过滤参数，直接传会被静默忽略（Total 不变）。
        //   - Title 仅支持模糊匹配 → Title='关键词'（单引号；不带引号会报 ErrorMatchSyntax）
        //   - VideoId 支持模糊匹配 → 可让「粘贴 VOD 视频ID」也能命中
        //   - Status 支持多值查询 → Status in ('Normal')
        //   - 多个条件用 and 连接，or 需整体括起来
        $conditions = [];
        if ($keyword !== '') {
            $kw = $this->escapeMatchValue($keyword);
            if ($kw !== '') {
                $conditions[] = "(Title='{$kw}' or VideoId='{$kw}')";
            }
        }
        if (!empty($extra['status'])) {
            $st = $this->escapeMatchValue((string)$extra['status']);
            if ($st !== '') {
                $conditions[] = "Status in ('{$st}')";
            }
        }
        if (!empty($conditions)) {
            $params['Match'] = implode(' and ', $conditions);
        }

        $resp = $this->rpc('SearchMedia', $params);
        $rows = $resp['MediaList'] ?? [];
        if (!is_array($rows)) {
            $rows = [];
        }

        $list = [];
        foreach ($rows as $item) {
            if (!is_array($item)) {
                continue;
            }
            // SearchMedia 各版本字段层级不一致，统一按「Video 子对象 → 顶层 → MediaBasicInfo」顺序兼容取值：
            //   当前版本：MediaId 在顶层，明细在 Video 子对象内（VideoId/Title/Duration/CoverURL/Status…）
            //   旧版本：明细在顶层 或 MediaBasicInfo 内
            $video = is_array($item['Video'] ?? null) ? $item['Video'] : [];
            $basic = is_array($item['MediaBasicInfo'] ?? null) ? $item['MediaBasicInfo'] : [];
            $videoId = (string)($video['VideoId']
                ?? $item['MediaId']
                ?? $item['VideoId']
                ?? $basic['MediaId']
                ?? '');
            if ($videoId === '') {
                continue;
            }
            $duration = $video['Duration'] ?? $item['Duration'] ?? $basic['Duration'] ?? 0;
            $status   = (string)($video['Status'] ?? $item['Status'] ?? $basic['Status'] ?? '');
            $list[] = [
                'video_id'         => $videoId,
                'title'            => (string)($video['Title'] ?? $item['Title'] ?? $basic['Title'] ?? ''),
                'duration'         => (int)round((float)$duration),
                'cover'            => (string)($video['CoverURL'] ?? $item['CoverURL'] ?? $basic['CoverURL'] ?? ''),
                'status'           => $status,
                'creation_time'    => (string)($video['CreationTime'] ?? $item['CreationTime'] ?? $basic['CreationTime'] ?? ''),
                'transcode_status' => $this->mapTranscode(
                    (string)($video['TranscodeStatus'] ?? $item['TranscodeStatus'] ?? ''),
                    $status
                ),
            ];
        }

        // total 取接口返回的匹配总数（用于分页），接口未返回时退化为本页条数
        return ['total' => (int)($resp['Total'] ?? count($list)), 'list' => $list];
    }

    /**
     * 媒资搜索协议 Match 取值清洗
     *
     * 协议要求：字符串值以单引号包裹、符号必须为英文半角；模糊匹配值最长 60 字符。
     * 若值里含单引号/反斜杠/括号会破坏语法（接口返回 ErrorMatchSyntax 导致整个搜索报错），
     * 这里直接剔除这些字符并把常见全角符号转成半角；宁可略微改变检索词，也不能让接口 500。
     */
    private function escapeMatchValue(string $value): string
    {
        $value = str_replace(['\\', "'", '"', "\r", "\n", "\t"], '', $value);
        $value = str_replace(['（', '）', '，', '、', '；'], ['(', ')', ',', ',', ';'], $value);
        $value = trim($value);
        return mb_substr($value, 0, 60);
    }

    // ===================== 上传凭证（后台上传入口依赖） =====================

    /**
     * 创建 VOD 上传凭证（供前端直传 VOD，服务端不下发文件）
     *
     * 流程：后台签发凭证 → 前端用上传 SDK 直传 VOD → VOD 回调
     * （FileUploadComplete / TranscodeComplete / AIMediaAuditComplete）回写 course_video 状态。
     *
     * @param string $title 视频标题
     * @param string $fileName 原始文件名（需带扩展名，如 lesson01.mp4）
     * @param array  $extra 可选：template_group_id / cover_url / description / user_data / cate_id
     * @return array{video_id:string,upload_address:string,upload_auth:string,request_id:string}
     * @throws \RuntimeException
     */
    public function createUploadVideo(string $title, string $fileName, array $extra = []): array
    {
        $params = [
            'Title'    => $title,
            'FileName' => $fileName,
        ];
        $templateGroupId = (string)($extra['template_group_id'] ?? config('vod.transcode_template_group_id', ''));
        if ($templateGroupId !== '') {
            $params['TemplateGroupId'] = $templateGroupId;
        }
        // 上传归属分类：extra.cate_id 优先，否则按环境从配置取（测试/生产隔离）
        $cateId = (string)($extra['cate_id'] ?? $this->resolveUploadCateId());
        if ($cateId !== '') {
            $params['CateId'] = $cateId;
        }
        if (!empty($extra['cover_url'])) {
            $params['CoverURL'] = (string)$extra['cover_url'];
        }
        if (!empty($extra['description'])) {
            $params['Description'] = (string)$extra['description'];
        }
        if (!empty($extra['user_data'])) {
            $params['UserData'] = json_encode($extra['user_data'], JSON_UNESCAPED_UNICODE);
        }

        $data = $this->rpc('CreateUploadVideo', $params);

        return [
            'video_id'       => (string)($data['VideoId'] ?? ''),
            'upload_address' => (string)($data['UploadAddress'] ?? ''),
            'upload_auth'    => (string)($data['UploadAuth'] ?? ''),
            'request_id'     => (string)($data['RequestId'] ?? ''),
        ];
    }

    /**
     * 解析上传视频归属的 VOD 分类 ID（测试/生产隔离）
     *
     * 机制：各环境 .env 配置 VOD_UPLOAD_CATE_ID（测试服/生产服分别填各自分类），
     *       经 config/vod.php 的 upload_cate_id 透传；空串表示不指定分类（归 VOD 默认根分类）。
     *
     * @return string 分类 ID，空串表示不指定分类
     */
    private function resolveUploadCateId(): string
    {
        // 直接通过 .env 的 VOD_UPLOAD_CATE_ID 配置（测试服 / 生产服各自填写对应分类）
        return (string)config('vod.upload_cate_id', '');
    }

    /**
     * 刷新上传凭证（上传地址/凭证过期时调用，VideoId 不变）
     *
     * @return array{video_id:string,upload_address:string,upload_auth:string,request_id:string}
     */
    public function refreshUploadVideo(string $videoId): array
    {
        $data = $this->rpc('RefreshUploadVideo', ['VideoId' => $videoId]);

        return [
            'video_id'       => $videoId,
            'upload_address' => (string)($data['UploadAddress'] ?? ''),
            'upload_auth'    => (string)($data['UploadAuth'] ?? ''),
            'request_id'     => (string)($data['RequestId'] ?? ''),
        ];
    }

    // ===================== 封面截帧（首帧截图） =====================

    /**
     * 提交截图作业（异步），用于「视频上传后自动截取首帧作为封面」
     *
     * 说明：
     *  - 传 SnapshotTemplateId 时，除 Action/VideoId 外的参数会被忽略（时间点由模板决定，建议模板配 00:00:00 / 1 张）；
     *  - 未传模板则按 SpecifiedOffsetTime（毫秒）+ Count=1 直接截指定时刻（默认 0 = 首帧）；
     *  - 作业完成后 VOD 会推送 SnapshotComplete 事件（需在控制台勾选），也可用 listSnapshots 轮询。
     *
     * @param string $videoId VOD 视频ID
     * @param array  $extra   offset_ms（截图时刻，毫秒）/ snapshot_template_id / width / height
     * @return array{job_id:string,request_id:string}
     * @throws \RuntimeException
     */
    public function submitSnapshotJob(string $videoId, array $extra = []): array
    {
        if ($videoId === '') {
            throw new \RuntimeException('截图失败：VideoId 为空');
        }
        $params = ['VideoId' => $videoId];

        $templateId = (string)($extra['snapshot_template_id'] ?? config('vod.snapshot_template_id', ''));
        if ($templateId !== '') {
            // 传模板：其余截图参数均被忽略（模板内定义时间点与规格）
            $params['SnapshotTemplateId'] = $templateId;
        } else {
            $offset = $extra['offset_ms'] ?? config('vod.snapshot_offset_ms', 0);
            $params['SpecifiedOffsetTime'] = max(0, (int)$offset);
            $params['Count'] = 1;
            if (!empty($extra['width'])) {
                $params['Width'] = (string)(int)$extra['width'];
            }
            if (!empty($extra['height'])) {
                $params['Height'] = (string)(int)$extra['height'];
            }
        }

        $data = $this->rpc('SubmitSnapshotJob', $params);

        return [
            'job_id'     => (string)($data['SnapshotJob']['JobId'] ?? ''),
            'request_id' => (string)($data['RequestId'] ?? ''),
        ];
    }

    /**
     * 查询视频最新一次成功截图的地址列表（用于回调丢失/手动同步兜底）
     *
     * 注意：ListSnapshots 仅返回「最近一次成功」的截图；若开启了 VOD URL 鉴权，
     * 返回的 Url 会按 AuthTimeout 带上签名（最小 3600 秒，OSS 地址最长 30 天）。
     *
     * @param string $videoId     VOD 视频ID
     * @param string $snapshotType CoverSnapshot（平台封面截图，默认）/ NormalSnapshot（手工/接口提交的普通截图）
     * @param int    $authTimeout  截图地址有效期（秒），开启 URL 鉴权时生效
     * @return array{job_id:string,regular:string,total:int,list:array<int,array{index:int,url:string}>}
     * @throws \RuntimeException
     */
    public function listSnapshots(string $videoId, string $snapshotType = 'NormalSnapshot', int $authTimeout = 3600): array
    {
        if ($videoId === '') {
            throw new \RuntimeException('查询截图失败：VideoId 为空');
        }
        $params = ['VideoId' => $videoId];
        if ($snapshotType !== '') {
            $params['SnapshotType'] = $snapshotType;
        }
        if ($authTimeout > 0) {
            $params['AuthTimeout'] = (string)max(3600, $authTimeout);
        }

        $resp = $this->rpc('ListSnapshots', $params);
        $media = is_array($resp['MediaSnapshot'] ?? null) ? $resp['MediaSnapshot'] : [];
        $rows = $media['Snapshots']['Snapshot'] ?? [];
        if (!is_array($rows)) {
            $rows = [];
        }

        $list = [];
        foreach ($rows as $item) {
            if (!is_array($item)) {
                continue;
            }
            $url = (string)($item['Url'] ?? '');
            if ($url === '') {
                continue;
            }
            $list[] = [
                'index' => (int)($item['Index'] ?? 0),
                'url'   => $url,
            ];
        }

        return [
            'job_id'  => (string)($media['JobId'] ?? ''),
            'regular' => (string)($media['Regular'] ?? ''),
            'total'   => (int)($media['Total'] ?? count($list)),
            'list'    => $list,
        ];
    }

    /**
     * 修改音/视频信息（本项目用于把首帧截图回写为 VOD 媒资封面 CoverURL）
     *
     * @param string $videoId VOD 视频ID
     * @param array  $fields  cover_url（完整可访问 URL，必填项之一）/ title / description
     * @return array{request_id:string}
     * @throws \RuntimeException
     */
    public function updateVideoInfo(string $videoId, array $fields): array
    {
        if ($videoId === '') {
            throw new \RuntimeException('修改媒资失败：VideoId 为空');
        }
        $params = ['VideoId' => $videoId];
        if (!empty($fields['cover_url'])) {
            $params['CoverURL'] = (string)$fields['cover_url'];
        }
        if (isset($fields['title']) && $fields['title'] !== '') {
            $params['Title'] = (string)$fields['title'];
        }
        if (isset($fields['description']) && $fields['description'] !== '') {
            $params['Description'] = (string)$fields['description'];
        }
        if (count($params) <= 1) {
            throw new \RuntimeException('修改媒资失败：无可更新字段');
        }

        $data = $this->rpc('UpdateVideoInfo', $params);

        return ['request_id' => (string)($data['RequestId'] ?? '')];
    }

    // ===================== 私有：RPC 调用与签名 =====================

    /**
     * 发起 VOD RPC 请求并返回解析后的数组
     * @throws \RuntimeException
     */
    private function rpc(string $action, array $params): array
    {
        $apiParams = array_merge([
            'Action'          => $action,
            'Version'         => '2017-03-21',
            'Format'          => 'JSON',
            'AccessKeyId'     => $this->accessKeyId,
            'SignatureMethod' => 'HMAC-SHA1',
            'SignatureVersion' => '1.0',
            'SignatureNonce'  => uniqid('', true) . mt_rand(100000, 999999),
            'Timestamp'       => gmdate('Y-m-d\TH:i:s\Z'),
        ], $params);

        ksort($apiParams);
        $canonical = '';
        foreach ($apiParams as $k => $v) {
            $canonical .= '&' . $this->percentEncode((string)$k) . '=' . $this->percentEncode((string)$v);
        }
        $canonical = substr($canonical, 1);

        $stringToSign = 'GET&' . $this->percentEncode('/') . '&' . $this->percentEncode($canonical);
        $signature = base64_encode(hash_hmac('sha1', $stringToSign, $this->accessKeySecret . '&', true));
        $apiParams['Signature'] = $signature;

        // 请求串必须与签名使用同一套编码：http_build_query 会把 ~ 编成 %7E 等，
        // 与 percentEncode 不一致时会返回 SignatureDoesNotMatch
        $query = '';
        foreach ($apiParams as $k => $v) {
            $query .= '&' . $this->percentEncode((string)$k) . '=' . $this->percentEncode((string)$v);
        }
        $url = 'https://' . $this->endpoint . '/?' . substr($query, 1);
        $raw = $this->httpGet($url);
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new \RuntimeException('VOD 响应解析失败：' . mb_substr($raw, 0, 200));
        }
        if (!empty($data['Code'])) {
            throw new \RuntimeException('VOD[' . $data['Code'] . '] ' . ($data['Message'] ?? ''));
        }
        return $data;
    }

    private function httpGet(string $url, int $timeout = 10): string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            // 请求携带 AccessKeyId 且返回值决定入库的播放地址，必须校验服务端证书；
            // 若环境缺少 CA，请显式配置 CURLOPT_CAINFO 指向 ca-bundle.crt，而不是关闭校验
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ]);
        $resp = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        curl_close($ch);
        if ($resp === false) {
            throw new \RuntimeException('VOD 请求失败：' . $err . '(#' . $errno . ')');
        }
        return (string)$resp;
    }

    /**
     * 阿里云 percentEncode：除 A-Za-z0-9-_.~ 外全部编码，空格转 %20，~ 不编码
     */
    private function percentEncode(string $str): string
    {
        $res = urlencode($str);
        $res = str_replace('+', '%20', $res);
        $res = str_replace('*', '%2A', $res);
        $res = str_replace('%7E', '~', $res);
        return $res;
    }

    private function mapTranscode(string $transcodeStatus, string $status): int
    {
        return match ($transcodeStatus) {
            'Transcoded'   => 2,
            'Transcoding'  => 1,
            'TranscodeFail' => 3,
            'NoTranscoded' => 0,
            default        => match ($status) {
                'Normal'   => 2,
                'Abnormal' => 3,
                'Processing', 'Uploading' => 1,
                default    => 0,
            },
        };
    }
}
