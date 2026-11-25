// 清理能力：媒体缓存清理 + 清空聊天记录 + 自动回收（LRU 容量回收）
//
// 消息不落本地库（纯拉取、服务端为真源），因此"清空聊天记录"清的是内存会话与媒体缓存。
//
// 账号隔离：所有清理仅作用于当前登录账号（owner_uid），
// 不会影响设备上其他账号已缓存的文件 —— 这是本地数据按 uid 隔离后的必然要求。
//
// 已移除的能力：
// - clearExpiredFiles（按天数过期清理）：容量回收由 LRU 负责，按时间过期会误删高频使用的老文件，
//   与微信"只在超配额时淘汰最久未访问"的策略冲突，且给用户"文件会突然失效"的错误预期。
// - 自动回收的 UI 开关：LRU 保留为内部机制，由 download.js 在写入后静默触发，无需用户干预。
import * as db from './db';
import { MAX_CACHE_MB, CACHE_LRU_WATERMARK } from './constant';

// 清理当前账号的媒体缓存（文件 + 索引）
async function clearFileCache() {
  await db.clearFileCache();
}
async function getCacheSizeMB() {
  return await db.getCacheSizeMB();
}
async function getFileCacheCount() {
  return await db.getFileCacheCount();
}
// 按类型统计占用（供设置页展示各类占用）
async function getFileCacheStatsByType() {
  return await db.getFileCacheStatsByType();
}

// 容量回收：总占用超过配额时按 LRU 淘汰至水位以下（初始化/前台切换时安静执行）
async function enforceCacheQuota() {
  const mb = await db.getCacheSizeMB();
  if (mb <= MAX_CACHE_MB) return 0;
  const target = MAX_CACHE_MB * CACHE_LRU_WATERMARK * 1024 * 1024;
  return db.evictLRU(target);
}

// 清空全部聊天记录：清媒体缓存 + 会话/消息内存态。
// 按产品确认保留关系链（好友/群/群成员），故不调用 db.clearRelations。
// 内存态由调用方 dispatch('clearAllConversations') 处理，此处只负责本地存储部分。
async function clearChatHistory() {
  await db.clearChatData();
}

// 当前端是否支持媒体文件缓存：H5 不缓存媒体（直接用远程地址），设置页应隐藏相关入口
function fileCacheEnabled() {
  return db.fileCacheEnabled();
}

export {
  clearFileCache,
  clearChatHistory,
  getCacheSizeMB,
  getFileCacheCount,
  getFileCacheStatsByType,
  enforceCacheQuota,
  fileCacheEnabled,
  MAX_CACHE_MB
};

export default {
  clearFileCache,
  clearChatHistory,
  getCacheSizeMB,
  getFileCacheCount,
  getFileCacheStatsByType,
  enforceCacheQuota,
  fileCacheEnabled,
  MAX_CACHE_MB
};