// H5 本地库适配器：IndexedDB
//
// 为什么不用 localStorage：
// 1. 容量 5MB 全域硬顶，后续消息落库必然溢出；IndexedDB 按磁盘配额，通常数百 MB 起。
// 2. localStorage 同步阻塞主线程，且旧实现是"整表 JSON 覆写"，收一条消息要序列化整张表 —— 写放大致命。
// 3. 无索引，翻历史要全表 filter；IndexedDB 支持复合索引 + 游标范围查询。
//
// 主键设计与 SQLite 端严格对齐：owner_uid 作为 keyPath 第一段，实现多账号并存。
// 注意：H5 不缓存媒体文件（直接走远程地址），故不建 file_cache store。
import * as S from './schema';

const IDB_NAME = 'im_cache';
const IDB_VERSION = 1;

const ST = {
  FRIENDS: 'friends',
  GROUPS: 'groups',
  MEMBERS: 'group_members',
  MESSAGES: 'messages',
};

let _dbp = null;
let _ready = false;

function supported() {
  return typeof indexedDB !== 'undefined' && !!indexedDB;
}

function upgrade(db) {
  if (!db.objectStoreNames.contains(ST.FRIENDS)) {
    db.createObjectStore(ST.FRIENDS, { keyPath: ['owner_uid', 'friend_id'] });
  }
  if (!db.objectStoreNames.contains(ST.GROUPS)) {
    db.createObjectStore(ST.GROUPS, { keyPath: ['owner_uid', 'group_id'] });
  }
  if (!db.objectStoreNames.contains(ST.MEMBERS)) {
    db.createObjectStore(ST.MEMBERS, { keyPath: ['owner_uid', 'group_id', 'user_id'] });
  }
  // 消息表预埋：后续消息落库直接可用，避免再升版本。
  // by_conv_seq 支撑"某会话按序翻页"，游标 prev 方向取最近 N 条为 O(log n)。
  if (!db.objectStoreNames.contains(ST.MESSAGES)) {
    const msg = db.createObjectStore(ST.MESSAGES, { keyPath: ['owner_uid', 'msg_id'] });
    msg.createIndex('by_conv_seq', ['owner_uid', 'conv_id', 'seq']);
    msg.createIndex('by_conv_time', ['owner_uid', 'conv_id', 'create_time']);
  }
}

function open() {
  if (_dbp) return _dbp;
  _dbp = new Promise((resolve, reject) => {
    let req;
    try {
      req = indexedDB.open(IDB_NAME, IDB_VERSION);
    } catch (e) {
      reject(e); return;
    }
    req.onupgradeneeded = (e) => {
      try { upgrade(e.target.result); } catch (err) { console.error('[IM IDB] upgrade failed', err); }
    };
    req.onsuccess = () => resolve(req.result);
    req.onerror = () => reject(req.error);
    req.onblocked = () => reject(new Error('IndexedDB blocked'));
  });
  return _dbp;
}

function reqp(r) {
  return new Promise((res, rej) => {
    r.onsuccess = () => res(r.result);
    r.onerror = () => rej(r.error);
  });
}

async function store(name, mode) {
  const db = await open();
  return db.transaction(name, mode).objectStore(name);
}

// 前缀范围：取某 uid（可再限定 group_id 等前缀段）下的全部行。
// 上界用空数组 []，因为在 IndexedDB 的键排序中数组大于任何字符串/数字，可作为该前缀的哨兵上界。
function prefixRange(prefix) {
  return IDBKeyRange.bound(prefix, prefix.concat([[]]));
}

async function getAllByPrefix(name, prefix) {
  const s = await store(name, 'readonly');
  return (await reqp(s.getAll(prefixRange(prefix)))) || [];
}

// 批量写：单事务内多次 put，语义等价 SQLite 的 runBatch（要么全成功要么整体 abort）
async function batchPut(name, rows) {
  if (!rows || !rows.length) return;
  const db = await open();
  return new Promise((res, rej) => {
    const t = db.transaction(name, 'readwrite');
    const s = t.objectStore(name);
    rows.forEach((r) => s.put(r));
    t.oncomplete = () => res();
    t.onerror = () => rej(t.error);
    t.onabort = () => rej(t.error);
  });
}

async function delByKey(name, key) {
  const s = await store(name, 'readwrite');
  return reqp(s.delete(key));
}
async function clearByPrefix(name, prefix) {
  const db = await open();
  return new Promise((res, rej) => {
    const t = db.transaction(name, 'readwrite');
    const s = t.objectStore(name);
    const r = s.openCursor(prefixRange(prefix));
    r.onsuccess = () => {
      const c = r.result;
      if (c) { c.delete(); c.continue(); }
    };
    t.oncomplete = () => res();
    t.onerror = () => rej(t.error);
    t.onabort = () => rej(t.error);
  });
}

// 老数据迁移：localStorage 的 im_table_* 全量 JSON → IndexedDB，迁移后删除老 key。
// 数据量小（仅关系链），一次性同步读出即可。uid 无效时跳过，避免错记归属。
async function migrateFromStorage(uid) {
  const FLAG = 'im_idb_migrated';
  try {
    if (uni.getStorageSync(FLAG)) return;
  } catch (e) { return; }
  try {
    const friends = uni.getStorageSync('im_table_im_friends') || [];
    if (friends.length) {
      await batchPut(ST.FRIENDS, friends.map((f) => S.friendValues(uid, f)));
    }
    const groups = uni.getStorageSync('im_table_im_groups') || [];
    if (groups.length) {
      await batchPut(ST.GROUPS, groups.map((g) => S.groupValues(uid, g)));
    }
    // 群成员历史上按 group_id 分键存储
    const info = uni.getStorageInfoSync();
    const keys = (info && info.keys) || [];
    for (const k of keys) {
      const p = 'im_table_im_group_members_';
      if (k.indexOf(p) !== 0) continue;
      const gid = k.slice(p.length);
      const arr = uni.getStorageSync(k) || [];
      if (arr.length) await batchPut(ST.MEMBERS, arr.map((m) => S.memberValues(uid, gid, m)));
      uni.removeStorageSync(k);
    }
    ['im_table_im_friends', 'im_table_im_groups', 'im_table_im_file_cache'].forEach((k) => {
      try { uni.removeStorageSync(k); } catch (e) {}
    });
    // 废弃的 token KV（已改存独立 localStorage key）
    ['im_kv_im_access_token', 'im_kv_im_refresh_token', 'im_kv_im_expire_at'].forEach((k) => {
      try { uni.removeStorageSync(k); } catch (e) {}
    });
    uni.setStorageSync(FLAG, '1');
  } catch (e) {
    console.error('[IM IDB] 迁移失败', e);
  }
}

// 申请持久化存储，降低浏览器在磁盘紧张时静默清库的概率。
// 注意 Safari 仍可能在长期不访问后清理 —— H5 端本就定位为弱缓存，清了会回源重拉。
function requestPersist() {
  try {
    if (navigator && navigator.storage && navigator.storage.persist) {
      navigator.storage.persist().catch(() => {});
    }
  } catch (e) {}
}

async function init(uid) {
  if (_ready) return true;
  if (!supported()) {
    console.warn('[IM IDB] 当前环境不支持 IndexedDB，本地缓存不可用');
    return false;
  }
  try {
    await open();
    _ready = true;
    requestPersist();
    if (uid) await migrateFromStorage(uid);
    return true;
  } catch (e) {
    console.error('[IM IDB] 初始化失败', e);
    _ready = false;
    return false;
  }
}

function isReady() {
  return _ready;
}

// ---------- 好友 ----------
async function upsertFriend(uid, friend) {
  const v = S.friendValues(uid, friend);
  const s = await store(ST.FRIENDS, 'readonly');
  const cur = await reqp(s.get([v.owner_uid, v.friend_id]));
  if (cur && S.friendEqual(cur, v)) return;
  await batchPut(ST.FRIENDS, [v]);
}
async function batchUpsertFriends(uid, items) {
  const rows = await getAllByPrefix(ST.FRIENDS, [uid]);
  const map = new Map(rows.map((r) => [r.friend_id, r]));
  const changed = items.filter((v) => {
    const cur = map.get(v.friend_id);
    return !(cur && S.friendEqual(cur, v));
  });
  await batchPut(ST.FRIENDS, changed);
}
async function getFriends(uid) {
  const rows = await getAllByPrefix(ST.FRIENDS, [uid]);
  return rows.sort((a, b) => String(a.nickname || '').localeCompare(String(b.nickname || '')));
}
async function getFriend(uid, id) {
  const s = await store(ST.FRIENDS, 'readonly');
  return (await reqp(s.get([S.s(uid), S.s(id)]))) || null;
}
async function deleteFriend(uid, id) {
  await delByKey(ST.FRIENDS, [S.s(uid), S.s(id)]);
}
async function setFriendBlocked(uid, id, blocked) {
  const cur = await getFriend(uid, id);
  if (!cur) return;
  cur.is_blocked = blocked ? 1 : 0;
  await batchPut(ST.FRIENDS, [cur]);
}

// ---------- 群 ----------
async function upsertGroup(uid, group) {
  const v = S.groupValues(uid, group);
  const s = await store(ST.GROUPS, 'readonly');
  const cur = await reqp(s.get([v.owner_uid, v.group_id]));
  if (cur && S.groupEqual(cur, v)) return;
  await batchPut(ST.GROUPS, [v]);
}
async function batchUpsertGroups(uid, items) {
  const rows = await getAllByPrefix(ST.GROUPS, [uid]);
  const map = new Map(rows.map((r) => [r.group_id, r]));
  const changed = items.filter((v) => {
    const cur = map.get(v.group_id);
    return !(cur && S.groupEqual(cur, v));
  });
  await batchPut(ST.GROUPS, changed);
}
async function getGroups(uid) {
  const rows = await getAllByPrefix(ST.GROUPS, [uid]);
  return rows.sort((a, b) => String(a.name || '').localeCompare(String(b.name || '')));
}
async function getGroup(uid, id) {
  const s = await store(ST.GROUPS, 'readonly');
  return (await reqp(s.get([S.s(uid), S.s(id)]))) || null;
}
async function deleteGroup(uid, id) {
  await delByKey(ST.GROUPS, [S.s(uid), S.s(id)]);
}

// ---------- 群成员 ----------
async function upsertGroupMember(uid, groupId, member) {
  const v = S.memberValues(uid, groupId, member);
  const s = await store(ST.MEMBERS, 'readonly');
  const cur = await reqp(s.get([v.owner_uid, v.group_id, v.user_id]));
  if (cur && S.memberEqual(cur, v)) return;
  await batchPut(ST.MEMBERS, [v]);
}
async function batchUpsertGroupMembers(uid, groupId, items) {
  const rows = await getAllByPrefix(ST.MEMBERS, [S.s(uid), S.s(groupId)]);
  const map = new Map(rows.map((r) => [r.user_id, r]));
  const changed = items.filter((v) => {
    const cur = map.get(v.user_id);
    return !(cur && S.memberEqual(cur, v));
  });
  await batchPut(ST.MEMBERS, changed);
}
async function getGroupMembers(uid, groupId) {
  return await getAllByPrefix(ST.MEMBERS, [S.s(uid), S.s(groupId)]);
}
async function deleteGroupMembers(uid, groupId) {
  // 退群/解散后清理本地群成员缓存（成员可能以 grp_xxx / conv_xxx 双 key 落库）
  const keys = [groupId, 'grp_' + groupId, 'conv_' + groupId];
  for (const k of keys) {
    if (k) await clearByPrefix(ST.MEMBERS, [S.s(uid), S.s(k)]).catch(() => {});
  }
}

// ---------- 清空关系链 ----------
async function clearRelations(uid) {
  await clearByPrefix(ST.FRIENDS, [S.s(uid)]);
  await clearByPrefix(ST.GROUPS, [S.s(uid)]);
  await clearByPrefix(ST.MEMBERS, [S.s(uid)]);
}

export {
  init,
  isReady,
  supported,
  upsertFriend,
  batchUpsertFriends,
  getFriends,
  getFriend,
  deleteFriend,
  setFriendBlocked,
  upsertGroup,
  batchUpsertGroups,
  getGroups,
  getGroup,
  deleteGroup,
  upsertGroupMember,
  batchUpsertGroupMembers,
  getGroupMembers,
  deleteGroupMembers,
  clearRelations
};

export default {
  init,
  isReady,
  supported,
  upsertFriend,
  batchUpsertFriends,
  getFriends,
  getFriend,
  deleteFriend,
  setFriendBlocked,
  upsertGroup,
  batchUpsertGroups,
  getGroups,
  getGroup,
  deleteGroup,
  upsertGroupMember,
  batchUpsertGroupMembers,
  getGroupMembers,
  deleteGroupMembers,
  clearRelations
};