// 本地库门面层：对外提供统一 API，屏蔽平台差异
//
//   App-Plus  → adapters/sqlite.js  （plus.sqlite）
//   H5/其他   → adapters/idb.js     （IndexedDB）
//
// 两端表结构与 diff 规则严格对齐（见 adapters/schema.js），业务侧无需感知底层。
//
// 账号隔离：所有表以 owner_uid 为主键第一段，多账号数据并存。
//   - 退出登录只清 token，本地数据原样保留；
//   - 重新登录按 uid 取回自己的数据，互不干扰（对齐微信）。
// uid 由 uid.js 统一提供，调用方无需传参；需跨账号操作时可显式传入。
//
// 媒体文件缓存仅 App 端有：H5 直接使用远程地址，相关接口在 H5 返回空值/0。
import * as S from './adapters/schema';
import { getActiveUid } from './uid';

import * as sqlite from './adapters/sqlite';
import * as idb from './adapters/idb';

// 惰性判定：模块加载时机早于 plus 就绪，此时求值会永远为 false，故首次调用时判定并记忆化。
let _isApp = null;
function isApp() {
  if (_isApp === null) {
    _isApp = typeof plus !== 'undefined' && !!(plus && plus.sqlite);
  }
  return _isApp;
}

// 当前生效的适配器；未就绪时返回 null，所有读写走降级（读返回空、写静默跳过）
function A() {
  if (isApp()) return sqlite.isReady() ? sqlite : null;
  return idb.isReady() ? idb : null;
}

function U(uid) {
  return uid || getActiveUid();
}

// ---------- 初始化 ----------
// 必须在 setActiveUid() 之后调用：迁移逻辑需要知道老数据归属哪个账号。
async function initDB(uid) {
  const owner = U(uid);
  try {
    if (isApp()) return await sqlite.init(owner);
    return await idb.init(owner);
  } catch (e) {
    console.error('[IM DB] 初始化失败', e);
    return false;
  }
}

// ---------- 好友 ----------
async function upsertFriend(friend, uid) {
  if (!friend || !friend.friend_id) return; // 拒绝无效记录入库
  const a = A();
  if (!a) return;
  await a.upsertFriend(U(uid), friend);
}
async function batchUpsertFriends(list, uid) {
  const a = A();
  if (!a) return;
  const owner = U(uid);
  const items = (list || []).filter((f) => f && f.friend_id).map((f) => S.friendValues(owner, f));
  if (!items.length) return;
  await a.batchUpsertFriends(owner, items);
}
async function getFriends(uid) {
  const a = A();
  if (!a) return [];
  const rows = await a.getFriends(U(uid));
  return (rows || []).filter((f) => f && f.friend_id);
}
async function getFriend(id, uid) {
  const a = A();
  if (!a) return null;
  return await a.getFriend(U(uid), id);
}
async function deleteFriendLocal(id, uid) {
  const a = A();
  if (!a) return;
  await a.deleteFriend(U(uid), id);
}
async function setFriendBlocked(id, blocked, uid) {
  const a = A();
  if (!a) return;
  await a.setFriendBlocked(U(uid), id, blocked);
}

// ---------- 群 ----------
async function upsertGroup(group, uid) {
  if (!group || !group.group_id) return;
  const a = A();
  if (!a) return;
  await a.upsertGroup(U(uid), group);
}
async function batchUpsertGroups(list, uid) {
  const a = A();
  if (!a) return;
  const owner = U(uid);
  const items = (list || []).filter((g) => g && g.group_id).map((g) => S.groupValues(owner, g));
  if (!items.length) return;
  await a.batchUpsertGroups(owner, items);
}
async function getGroups(uid) {
  const a = A();
  if (!a) return [];
  return (await a.getGroups(U(uid))) || [];
}
async function getGroup(id, uid) {
  const a = A();
  if (!a) return null;
  return await a.getGroup(U(uid), id);
}
async function deleteGroupLocal(id, uid) {
  const a = A();
  if (!a) return;
  await a.deleteGroup(U(uid), id);
}

// ---------- 群成员 ----------
async function upsertGroupMember(groupId, member, uid) {
  if (!groupId || !member || !member.user_id) return;
  const a = A();
  if (!a) return;
  await a.upsertGroupMember(U(uid), groupId, member);
}
async function batchUpsertGroupMembers(groupId, list, uid) {
  const a = A();
  if (!a || !groupId) return;
  const owner = U(uid);
  const items = (list || []).filter((m) => m && m.user_id).map((m) => S.memberValues(owner, groupId, m));
  if (!items.length) return;
  await a.batchUpsertGroupMembers(owner, groupId, items);
}
async function getGroupMembers(groupId, uid) {
  const a = A();
  if (!a) return [];
  return (await a.getGroupMembers(U(uid), groupId)) || [];
}
async function deleteGroupMembersLocal(groupId, uid) {
  const a = A();
  if (!a) return;
  await a.deleteGroupMembers(U(uid), groupId);
}

// ---------- 文件缓存（仅 App）----------
// H5 不缓存媒体文件，直接使用远程地址，故以下接口在 H5 全部为 no-op / 空值。
function fileCacheEnabled() {
  return isApp() && sqlite.isReady();
}
async function upsertFileCache(file, uid) {
  if (!fileCacheEnabled() || !file || !file.file_key) return;
  await sqlite.upsertFileCache(U(uid), file);
}
async function getFileCache(url, uid) {
  if (!fileCacheEnabled() || !url) return null;
  return await sqlite.getFileCache(U(uid), url);
}
async function getAllFileCache(uid) {
  if (!fileCacheEnabled()) return [];
  return (await sqlite.getAllFileCache(U(uid))) || [];
}
async function getCacheSizeMB(uid) {
  const files = await getAllFileCache(uid);
  return files.reduce((s, f) => s + (Number(f.size) || 0), 0) / (1024 * 1024);
}
async function getFileCacheCount(uid) {
  if (!fileCacheEnabled()) return 0;
  return await sqlite.getFileCacheCount(U(uid));
}
async function touchFileCache(url, uid) {
  if (!fileCacheEnabled() || !url) return;
  await sqlite.touchFileCache(U(uid), url);
}
async function getFileCacheStatsByType(uid) {
  const files = await getAllFileCache(uid);
  const stats = {};
  files.forEach((f) => {
    const t = f.type || 'file';
    if (!stats[t]) stats[t] = { count: 0, bytes: 0 };
    stats[t].count += 1;
    stats[t].bytes += Number(f.size) || 0;
  });
  return stats;
}
async function deleteFileCacheByUrl(url, uid) {
  if (!fileCacheEnabled() || !url) return;
  const owner = U(uid);
  const f = await sqlite.getFileCache(owner, url);
  if (f && f.local_path) removeLocalFile(f.local_path);
  if (f) await sqlite.deleteFileCacheKeys(owner, [f.file_key]);
}
// LRU 回收：占用超过 targetBytes 时按最近访问时间升序淘汰至阈值以下，返回淘汰数量。
// 仅统计与淘汰当前账号的文件，不影响其他账号已缓存的内容。
async function evictLRU(targetBytes, uid) {
  if (!fileCacheEnabled()) return 0;
  const owner = U(uid);
  const files = await getAllFileCache(owner);
  let total = files.reduce((s, f) => s + (Number(f.size) || 0), 0);
  if (total <= targetBytes) return 0;
  const sorted = files.slice().sort((a, b) => (Number(a.last_access) || 0) - (Number(b.last_access) || 0));
  const keys = [];
  for (const f of sorted) {
    if (total <= targetBytes) break;
    removeLocalFile(f.local_path);
    total -= Number(f.size) || 0;
    keys.push(f.file_key);
  }
  if (keys.length) await sqlite.deleteFileCacheKeys(owner, keys);
  return keys.length;
}
// 清理当前账号的媒体缓存（文件 + 索引）。其他账号的缓存不受影响。
async function clearFileCache(uid) {
  if (!fileCacheEnabled()) return;
  const owner = U(uid);
  const files = await getAllFileCache(owner);
  files.forEach((f) => removeLocalFile(f.local_path));
  await sqlite.clearFileCache(owner);
}

function removeLocalFile(path) {
  if (!path) return;
  if (typeof plus !== 'undefined' && plus.io) {
    plus.io.resolveLocalFileSystemURL(path, (entry) => entry.remove(() => {}, () => {}), () => {});
  } else {
    try { uni.removeSavedFile({ filePath: path }); } catch (e) {}
  }
}

// ---------- 清空账号数据 ----------
// 仅供设置页「清空全部聊天记录」调用；退出登录不再清理任何本地数据。
// 注意：按产品确认，此操作保留关系链（好友/群/群成员），只清消息与媒体缓存。
async function clearChatData(uid) {
  const owner = U(uid);
  await clearFileCache(owner);
  // 消息表落库后在此追加清理；当前消息仅存在内存中，由 store 的 RESET 处理。
}

// 清空指定账号的关系链。目前无 UI 入口，保留给「彻底重置本账号数据」等场景。
async function clearRelations(uid) {
  const a = A();
  if (!a) return;
  await a.clearRelations(U(uid));
}

export {
  initDB,
  isApp,
  fileCacheEnabled,
  upsertFriend,
  batchUpsertFriends,
  getFriends,
  getFriend,
  deleteFriendLocal,
  setFriendBlocked,
  upsertGroup,
  batchUpsertGroups,
  getGroups,
  getGroup,
  deleteGroupLocal,
  upsertGroupMember,
  batchUpsertGroupMembers,
  getGroupMembers,
  deleteGroupMembersLocal,
  upsertFileCache,
  getFileCache,
  getAllFileCache,
  getCacheSizeMB,
  getFileCacheCount,
  touchFileCache,
  getFileCacheStatsByType,
  deleteFileCacheByUrl,
  evictLRU,
  clearFileCache,
  clearChatData,
  clearRelations
};

export default {
  initDB,
  isApp,
  fileCacheEnabled,
  upsertFriend,
  batchUpsertFriends,
  getFriends,
  getFriend,
  deleteFriendLocal,
  setFriendBlocked,
  upsertGroup,
  batchUpsertGroups,
  getGroups,
  getGroup,
  deleteGroupLocal,
  upsertGroupMember,
  batchUpsertGroupMembers,
  getGroupMembers,
  deleteGroupMembersLocal,
  upsertFileCache,
  getFileCache,
  getAllFileCache,
  getCacheSizeMB,
  getFileCacheCount,
  touchFileCache,
  getFileCacheStatsByType,
  deleteFileCacheByUrl,
  evictLRU,
  clearFileCache,
  clearChatData,
  clearRelations
};