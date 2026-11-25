<?php

/**
 * OSS / CDN 资源访问配置
 *
 * 资源对外访问域名（图片/视频/附件 URL）优先级：
 *   1. 后台「系统配置 → oss」中的 aliyun_cdn_host（数据库配置，推荐，改完即生效）
 *   2. 本文件 cdn_host（.env 兜底，便于测试/生产隔离而不动数据库）
 *   3. 未配置时自动回退 OSS 源站域名（sysConfig oss.aliyun_bucket_host），行为与改造前一致
 *
 * 示例（.env）：
 *   OSS_CDN_HOST = https://cdn.example.com
 *
 * 注意：
 *   - 仅「读取/展示 URL」走 CDN；上传（STS 直传/PUT）仍走 OSS 源站，不受此配置影响。
 *   - 若 OSS 桶为私有读，请配合 CDN 侧「回源鉴权 / 私有 Bucket 授权」或保留 OSS 签名参数透传，
 *     详见 docs 说明与 CDN 控制台配置。
 */
return [
    'cdn_host' => env('OSS_CDN_HOST', ''),
];
