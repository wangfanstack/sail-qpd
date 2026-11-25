<?php

/**
 * 阿里云视频点播（VOD）配置
 *
 * 课程视频的播放地址、时长、清晰度、封面、审核状态，
 * 均通过 VOD 的事件回调（转码完成 / 截图完成 / AI 审核完成）自动回写至 course_video。
 *
 * 在 VOD 控制台「回调设置」中填写回调 URL（见 app/api/route/course.php 的 /api/course/vod/callback），
 * 并建议开启「回调鉴权」以启用下方签名校验。
 */
return [
    /**
     * 是否校验 VOD 回调签名（阿里云回调鉴权）。
     * - true：必须携带合法 Authorization 头，否则拒绝（403）。
     * - false：跳过签名校验（仅测试/内网环境使用）。
     * 生产环境开启回调鉴权后建议置为 true。
     */
    'callback_verify' => true,

    /**
     * 回调签名使用的 AccessKey（留空则自动读取 sysConfig('oss') 的 aliyun_accessKeyId/Secret）。
     * 必须与 VOD 控制台「回调鉴权」处配置的 AccessKeyId/Secret 一致。
     */
    'access_key_id'     => env('ACCESS_KEY_ID', ''),
    'access_key_secret' => env('ACCESS_KEY_SECRET', ''),

    /**
     * VOD 服务端 API 接入点（批量同步时调用 GetVideoInfo / GetPlayInfo 使用）。
     * 默认上海接入点；如资源在其他地域，改为对应 vod.<region>.aliyuncs.com。
     */
    'endpoint' => 'vod.cn-shenzhen.aliyuncs.com',

    /**
     * 转码模板组 ID（VOD 控制台「配置管理 → 媒体处理配置 → 转码模板组」）。
     * 留空则使用 VOD 默认模板组；多清晰度（definitions）依赖该模板组配置。
     * 对齐技术设计约定项 vod_transcode_template。
     */
    'transcode_template_group_id' => '',

    /**
     * 上传视频归属的 VOD 分类 ID（便于测试时与正式媒资分开）。
     *
     * 直接在各环境的 .env 中配置 VOD_UPLOAD_CATE_ID 即可：
     *   - 测试服 .env：VOD_UPLOAD_CATE_ID = 19878
     *   - 生产服 .env：VOD_UPLOAD_CATE_ID = 19877
     *
     * 分类 ID 在 VOD 控制台「媒资库 → 分类管理」创建。
     * 留空 '' 表示不指定分类（归入 VOD 默认「根分类」）。
     */
    'upload_cate_id' => env('VOD_UPLOAD_CATE_ID', ''),

    /**
     * 播放地址服务端短缓存（秒）
     *
     * VOD 下发的播放地址带签名（Expires / auth_key），会过期：
     * - 长期存库复用 → 用户拿到失效地址，无法播放；
     * - 每次播放实时拉取 → 地址频繁变化，CDN 缓存键随签名变化而 miss，回源成本上升。
     * 折中方案：按 videoId 缓存播放地址，TTL 内复用同一地址（保证 CDN 命中），
     * 到期后重新向 VOD 获取（保证地址不过期）。
     * 取值建议：小于下方 auth_expire（如鉴权 2 小时，则此处设 3600）。
     */
    'play_url_ttl' => 3600,

    /**
     * VOD 侧 URL 鉴权有效期（秒）：与 VOD 控制台「域名 → 访问控制 → URL 鉴权」设置保持一致。
     * 仅用于计算「提前刷新」阈值，避免下发临界过期的地址（阈值 = auth_expire / 2）。
     */
    'auth_expire' => 7200,

    // ===================== 封面首帧截帧（课程视频） =====================

    /**
     * 是否在转码完成后自动提交首帧截图作业（总开关，false 可一键回滚本功能）。
     * 关闭后：新视频不再自动生成封面，存量的手动「VOD同步」「重截首帧」仍可用。
     */
    'auto_snapshot' => filter_var(env('VOD_AUTO_SNAPSHOT', 'true'), FILTER_VALIDATE_BOOL),

    /**
     * 截图时刻（毫秒，默认 0=首帧）。
     * 若片头为黑帧/台标，可调整为 500 / 1000 等；也可通过后台「重截首帧」按条覆盖。
     */
    'snapshot_offset_ms' => (int)env('VOD_SNAPSHOT_OFFSET_MS', 0),

    /**
     * 截图模板 ID（可选，VOD 控制台「配置管理 → 媒体处理配置 → 截图模板」或 AddVodTemplate 创建）。
     * 建议模板配置：普通截图 / 起始时间点 00:00:00 / 数量 1。
     * 配置后 SubmitSnapshotJob 将只传模板（时间点由模板决定，snapshot_offset_ms 不再生效）；留空则按时间点直传。
     */
    'snapshot_template_id' => env('VOD_SNAPSHOT_TEMPLATE_ID', ''),

    /**
     * 截图落库方式：
     *   oss     = 下载截图转存到自有 OSS（推荐：cover_image 存相对路径，走 CDN 展示，不受 VOD URL 鉴权影响）；
     *   vod_url = 直接把 VOD 截图完整 URL 存入 cover_image（仅建议未开启 URL 鉴权的环境/联调使用）。
     */
    'snapshot_store' => env('VOD_SNAPSHOT_STORE', 'oss'),

    /**
     * 首帧封面生成后是否回写 VOD 媒资封面（UpdateVideoInfo.CoverURL）。
     * 开启后 VOD 控制台可见首帧封面，且 GetVideoInfo 可作为兜底回读源；回写失败不影响本地封面。
     */
    'snapshot_sync_vod_cover' => filter_var(env('VOD_SNAPSHOT_SYNC_VOD_COVER', 'true'), FILTER_VALIDATE_BOOL),

    /**
     * 截图下载域名白名单（CourseCoverService 转存封面时校验，防 SSRF，fail-closed）。
     *
     * 默认已自动放行：
     *   - 阿里云官方域名（*.aliyuncs.com / *.aliyun.com / *.aliyundoc.com）；
     *   - 项目自有 OSS 源站 / CDN 域名（sysConfig oss 配置）。
     *
     * 若 VOD 使用「自有 CDN 域名」（如 http://vod.example.com/...），必须在此登记，否则截图转存会失败。
     * 支持两种写法（逗号分隔，也容忍直接粘贴完整 URL）：
     *   - 精确域名：vod.example.com
     *   - 通配后缀：*.example.com（匹配主域名及其全部子域，推荐）
     *
     * .env 示例：VOD_DOWNLOAD_ALLOW_HOSTS = *.perfectwell.net
     */
    'download_allow_hosts' => array_values(array_filter(array_map('trim', explode(',', (string)env('VOD_DOWNLOAD_ALLOW_HOSTS', ''))))),

    // 提示：VOD 控制台「回调设置」需勾选「视频截图完成（SnapshotComplete）」事件，
    //       否则封面落库只能依赖「VOD同步」的 ListSnapshots 兜底（功能可用，但实时性下降）。
];
