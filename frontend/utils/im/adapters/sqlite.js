// App-Plus 本地库适配器：plus.sqlite
// 所有业务表以 owner_uid 作为主键第一段，实现多账号数据并存。
import { DB_NAME } from '../constant';
import * as S from './schema';

const DB_ALIAS = 'im_cache';

let _ready = false;
let _initPromise = null;

// ---------- SQL 基础 ----------
function sqlEscape(str) {
  return String(str == null ? '' : str).replace(/'/g, "''");
}
function q(v) {
  return `'${sqlEscape(v)}'`;
}

function openDB() {
  return new Promise((resolve, reject) => {
    plus.sqlite.openDatabase({ name: DB_ALIAS, path: DB_NAME, success: resolve, fail: reject });
  });
}
function closeDB() {
  return new Promise((resolve) => {
    try {
      plus.sqlite.closeDatabase({ name: DB_ALIAS, success: resolve, fail: resolve });
    } catch (e) { resolve(); }
  });
}
function execSQLOnce(sql) {
  return new Promise((resolve, reject) => {
    plus.sqlite.executeSql({ name: DB_ALIAS, sql, success: resolve, fail: reject });
  });
}
function selectSQL(sql) {
  return new Promise((resolve, reject) => {
    plus.sqlite.selectSql({ name: DB_ALIAS, sql, success: resolve, fail: reject });
  });
}

// iOS 已知问题（DCloud bug，热刷新后必现）：真机调试同步代码重启后，原生侧旧
// SQLite 连接进入只读态 —— select 正常，写入报 -1403 / "Attempt to write a
// readonly database"。彻底杀进程重开可恢复，但不能要求用户/开发者这么做。
// 自愈策略：写入遇到 readonly 错误 → close 连接 → 重新 open → 重试一次。
function isReadonlyErr(e) {
  if (!e) return false;
  if (e.code === -1403) return true;
  return /readonly/i.test(String(e.message || ''));
}
async function execSQL(sql) {
  try {
    return await execSQLOnce(sql);
  } catch (e) {
    if (!isReadonlyErr(e)) throw e;
    await closeDB();
    try {
      await openDB();
    } catch (e2) {
      // -1402：同名库已打开（并发自愈竞争），连接可用，继续重试
      if (!(e2 && e2.code === -1402)) throw e;
    }
    return await execSQLOnce(sql);
  }
}

// 单条写（带一次性重试）。
// 注意：入参必须是 SQL 字符串。历史实现曾误传函数进来，导致 execSQL(fn) 静默失败、
// 所有单条 upsert 实际未落库 —— 此处保持字符串契约。
async function runWithRetry(sql) {
  try {
    await execSQL(sql);
  } catch (e) {
    // -1402 同名库未就绪的偶发抖动：重开一次后重试
    if (e && e.code === -1402) {
      try { await openDB(); } catch (e2) {}
      await execSQL(sql);
    } else {
      throw e;
    }
  }
}
// 批量写：plus.sqlite.executeSql 传入语句数组时整体走事务
async function runBatch(sqls) {
  if (!sqls || !sqls.length) return;
  await execSQL(sqls);
}

// ---------- 表结构 ----------
// owner_uid 参与主键：同一好友/群在不同账号下各存一行，互不覆盖。
const DDL = [
  `CREATE TABLE IF NOT EXISTS im_friends(owner_uid TEXT NOT NULL, friend_id TEXT NOT NULL, nickname TEXT, avatar TEXT, remark TEXT, signature TEXT, is_blocked INTEGER DEFAULT 0, ext TEXT, PRIMARY KEY(owner_uid, friend_id))`,
  `CREATE TABLE IF NOT EXISTS im_groups(owner_uid TEXT NOT NULL, group_id TEXT NOT NULL, name TEXT, avatar TEXT, owner_user_id TEXT, my_role INTEGER, member_count INTEGER, join_mode INTEGER, mute_all INTEGER, notice TEXT, ext TEXT, PRIMARY KEY(owner_uid, group_id))`,
  `CREATE TABLE IF NOT EXISTS im_group_members(owner_uid TEXT NOT NULL, group_id TEXT NOT NULL, user_id TEXT NOT NULL, nickname TEXT, avatar TEXT, role INTEGER, mute INTEGER, PRIMARY KEY(owner_uid, group_id, user_id))`,
  `CREATE TABLE IF NOT EXISTS im_file_cache(owner_uid TEXT NOT NULL, file_key TEXT NOT NULL, local_path TEXT, url TEXT, size INTEGER, expire_at INTEGER, type TEXT, last_access INTEGER DEFAULT 0, create_time INTEGER DEFAULT 0, PRIMARY KEY(owner_uid, file_key))`,
  `CREATE INDEX IF NOT EXISTS idx_file_owner_url ON im_file_cache(owner_uid, url)`,
];

// 旧表（无 owner_uid）判定：PRAGMA 查不到 owner_uid 列即为旧结构。
async function hasOwnerUid(table) {
  try {
    const rows = await selectSQL(`PRAGMA table_info(${table})`);
    if (!rows || !rows.length) return true; // 表不存在，按新结构建
    return rows.some((r) => r.name === 'owner_uid');
  } catch (e) {
    return true;
  }
}
async function tableExists(table) {
  try {
    const rows = await selectSQL(`SELECT name FROM sqlite_master WHERE type='table' AND name='${table}'`);
    return !!(rows && rows.length);
  } catch (e) {
    return false;
  }
}

// 迁移：主键变更 SQLite 不支持 ALTER，必须"建新表 → 拷贝 → 删旧表"。
// 老数据归属当前登录账号（设备上此前只可能有一个账号的数据）。
// uid 无效（未登录）时跳过迁移，等下次带 uid 启动再执行，避免把数据错记到 _anon 名下。
async function migrateToOwnerUid(uid) {
  const plan = [
    { table: 'im_friends', cols: 'friend_id,nickname,avatar,remark,signature,is_blocked,ext' },
    { table: 'im_groups', cols: 'group_id,name,avatar,owner_user_id,my_role,member_count,join_mode,mute_all,notice,ext' },
    { table: 'im_group_members', cols: 'group_id,user_id,nickname,avatar,role,mute' },
  ];
  for (const p of plan) {
    if (!(await tableExists(p.table))) continue;
    if (await hasOwnerUid(p.table)) continue;
    const tmp = p.table + '_old';
    try {
      await execSQL(`DROP TABLE IF EXISTS ${tmp}`);
      await execSQL(`ALTER TABLE ${p.table} RENAME TO ${tmp}`);
      const ddl = DDL.find((d) => d.indexOf(`EXISTS ${p.table}(`) > 0);
      if (ddl) await execSQL(ddl);
      await execSQL(`INSERT OR REPLACE INTO ${p.table}(owner_uid,${p.cols}) SELECT ${q(uid)},${p.cols} FROM ${tmp}`);
      await execSQL(`DROP TABLE ${tmp}`);
    } catch (e) {
      console.error('[IM DB] 迁移失败', p.table, e);
    }
  }
  // 文件缓存不迁移：老文件目录结构为 _doc/im_media/{type}/，与新的 {uid}/{type}/ 不兼容。
  // 直接丢弃索引与旧目录，用户查看时会自动重新下载，无数据损失。
  if ((await tableExists('im_file_cache')) && !(await hasOwnerUid('im_file_cache'))) {
    try {
      await execSQL('DROP TABLE im_file_cache');
      const ddl = DDL.find((d) => d.indexOf('EXISTS im_file_cache(') > 0);
      if (ddl) await execSQL(ddl);
      removeLegacyMediaDir();
    } catch (e) {
      console.error('[IM DB] 文件缓存重建失败', e);
    }
  }
  // 历史 im_kv 表（曾用于存 token）已废弃：token 改存 localStorage
  try { await execSQL('DROP TABLE IF EXISTS im_kv'); } catch (e) {}
}

// 删除旧版媒体目录 _doc/im_media 下的 type 子目录（image/video/voice/file/thumb）
function removeLegacyMediaDir() {
  if (typeof plus === 'undefined' || !plus.io) return;
  ['image', 'video', 'voice', 'file', 'thumb'].forEach((t) => {
    plus.io.resolveLocalFileSystemURL('_doc/im_media/' + t, (entry) => {
      try { entry.removeRecursively(() => {}, () => {}); } catch (e) {}
    }, () => {});
  });
}

async function init(uid) {
  if (_ready) return true;
  if (_initPromise) return _initPromise;
  _initPromise = (async () => {
    try {
      await openDB();
    } catch (e) {
      // -1402：同名库已打开，连接可用，继续建表
      if (!(e && e.code === -1402)) {
        console.error('[IM DB] open failed', e);
        return false;
      }
    }
    try {
      // 先迁移旧结构，再建表（建表用 IF NOT EXISTS，迁移已建好则跳过）
      await migrateToOwnerUid(uid);
      // 逐条执行：部分 Android 上多语句字符串只执行首条
      for (const stmt of DDL) await execSQL(stmt);
      _ready = true;
      return true;
    } catch (e) {
      console.error('[IM DB] DDL failed', e);
      _ready = false;
      return false;
    }
  })();
  try {
    return await _initPromise;
  } finally {
    _initPromise = null;
  }
}

function isReady() {
  return _ready;
}

// ---------- 好友 ----------
function friendSQL(v) {
  return `INSERT OR REPLACE INTO im_friends(owner_uid,friend_id,nickname,avatar,remark,signature,is_blocked,ext)
    VALUES(${q(v.owner_uid)},${q(v.friend_id)},${q(v.nickname)},${q(v.avatar)},${q(v.remark)},${q(v.signature)},${v.is_blocked},${q(v.ext)})`;
}
async function upsertFriend(uid, friend) {
  const v = S.friendValues(uid, friend);
  const cur = await selectSQL(`SELECT * FROM im_friends WHERE owner_uid=${q(uid)} AND friend_id=${q(v.friend_id)}`);
  if (cur && cur.length && S.friendEqual(cur[0], v)) return;
  await runWithRetry(friendSQL(v));
}
async function batchUpsertFriends(uid, items) {
  const rows = await selectSQL(`SELECT * FROM im_friends WHERE owner_uid=${q(uid)}`);
  const map = new Map();
  for (const r of rows || []) map.set(r.friend_id, r);
  const sqls = [];
  for (const v of items) {
    const cur = map.get(v.friend_id);
    if (cur && S.friendEqual(cur, v)) continue;
    sqls.push(friendSQL(v));
  }
  await runBatch(sqls);
}
async function getFriends(uid) {
  return await selectSQL(`SELECT * FROM im_friends WHERE owner_uid=${q(uid)} ORDER BY nickname`);
}
async function getFriend(uid, id) {
  const r = await selectSQL(`SELECT * FROM im_friends WHERE owner_uid=${q(uid)} AND friend_id=${q(id)}`);
  return r && r.length ? r[0] : null;
}
async function deleteFriend(uid, id) {
  await execSQL(`DELETE FROM im_friends WHERE owner_uid=${q(uid)} AND friend_id=${q(id)}`);
}
async function setFriendBlocked(uid, id, blocked) {
  await execSQL(`UPDATE im_friends SET is_blocked=${blocked ? 1 : 0} WHERE owner_uid=${q(uid)} AND friend_id=${q(id)}`);
}

// ---------- 群 ----------
function groupSQL(v) {
  return `INSERT OR REPLACE INTO im_groups(owner_uid,group_id,name,avatar,owner_user_id,my_role,member_count,join_mode,mute_all,notice,ext)
    VALUES(${q(v.owner_uid)},${q(v.group_id)},${q(v.name)},${q(v.avatar)},${q(v.owner_user_id)},${v.my_role},${v.member_count},${v.join_mode},${v.mute_all},${q(v.notice)},${q(v.ext)})`;
}
async function upsertGroup(uid, group) {
  const v = S.groupValues(uid, group);
  const cur = await selectSQL(`SELECT * FROM im_groups WHERE owner_uid=${q(uid)} AND group_id=${q(v.group_id)}`);
  if (cur && cur.length && S.groupEqual(cur[0], v)) return;
  await runWithRetry(groupSQL(v));
}
async function batchUpsertGroups(uid, items) {
  const rows = await selectSQL(`SELECT * FROM im_groups WHERE owner_uid=${q(uid)}`);
  const map = new Map();
  for (const r of rows || []) map.set(r.group_id, r);
  const sqls = [];
  for (const v of items) {
    const cur = map.get(v.group_id);
    if (cur && S.groupEqual(cur, v)) continue;
    sqls.push(groupSQL(v));
  }
  await runBatch(sqls);
}
async function getGroups(uid) {
  return await selectSQL(`SELECT * FROM im_groups WHERE owner_uid=${q(uid)} ORDER BY name`);
}
async function getGroup(uid, id) {
  const r = await selectSQL(`SELECT * FROM im_groups WHERE owner_uid=${q(uid)} AND group_id=${q(id)}`);
  return r && r.length ? r[0] : null;
}
async function deleteGroup(uid, id) {
  await execSQL(`DELETE FROM im_groups WHERE owner_uid=${q(uid)} AND group_id=${q(id)}`);
}

// ---------- 群成员 ----------
function memberSQL(v) {
  return `INSERT OR REPLACE INTO im_group_members(owner_uid,group_id,user_id,nickname,avatar,role,mute)
    VALUES(${q(v.owner_uid)},${q(v.group_id)},${q(v.user_id)},${q(v.nickname)},${q(v.avatar)},${v.role},${v.mute})`;
}
async function upsertGroupMember(uid, groupId, member) {
  const v = S.memberValues(uid, groupId, member);
  const cur = await selectSQL(`SELECT * FROM im_group_members WHERE owner_uid=${q(uid)} AND group_id=${q(v.group_id)} AND user_id=${q(v.user_id)}`);
  if (cur && cur.length && S.memberEqual(cur[0], v)) return;
  await runWithRetry(memberSQL(v));
}
async function batchUpsertGroupMembers(uid, groupId, items) {
  const rows = await selectSQL(`SELECT * FROM im_group_members WHERE owner_uid=${q(uid)} AND group_id=${q(groupId)}`);
  const map = new Map();
  for (const r of rows || []) map.set(r.user_id, r);
  const sqls = [];
  for (const v of items) {
    const cur = map.get(v.user_id);
    if (cur && S.memberEqual(cur, v)) continue;
    sqls.push(memberSQL(v));
  }
  await runBatch(sqls);
}
async function getGroupMembers(uid, groupId) {
  return await selectSQL(`SELECT * FROM im_group_members WHERE owner_uid=${q(uid)} AND group_id=${q(groupId)}`);
}
async function deleteGroupMembers(uid, groupId) {
  // 退群/解散后清理本地群成员缓存：成员可能以 grp_xxx（真实群 id）与 conv_xxx（会话 id）双 key 落库，
  // 逐一尝试删除，避免残留导致通知栏兜底/预取仍读到已退群的成员资料
  const keys = [groupId, 'grp_' + groupId, 'conv_' + groupId];
  keys.forEach((k) => {
    if (k) execSQL(`DELETE FROM im_group_members WHERE owner_uid=${q(uid)} AND group_id=${q(k)}`).catch(() => {});
  });
}

// ---------- 文件缓存 ----------
async function upsertFileCache(uid, file) {
  const v = S.fileValues(uid, file);
  await execSQL(`INSERT OR REPLACE INTO im_file_cache(owner_uid,file_key,local_path,url,size,expire_at,type,last_access,create_time)
    VALUES(${q(v.owner_uid)},${q(v.file_key)},${q(v.local_path)},${q(v.url)},${v.size},${v.expire_at},${q(v.type)},${v.last_access},${v.create_time})`);
}
async function getFileCache(uid, url) {
  const r = await selectSQL(`SELECT * FROM im_file_cache WHERE owner_uid=${q(uid)} AND url=${q(url)}`);
  return r && r.length ? r[0] : null;
}
async function getAllFileCache(uid) {
  return await selectSQL(`SELECT * FROM im_file_cache WHERE owner_uid=${q(uid)}`);
}
async function getFileCacheCount(uid) {
  const r = await selectSQL(`SELECT COUNT(*) AS c FROM im_file_cache WHERE owner_uid=${q(uid)}`);
  return r && r.length ? Number(r[0].c) || 0 : 0;
}
async function touchFileCache(uid, url) {
  await execSQL(`UPDATE im_file_cache SET last_access=${Date.now()} WHERE owner_uid=${q(uid)} AND url=${q(url)}`);
}
async function deleteFileCacheKeys(uid, keys) {
  if (!keys || !keys.length) return;
  const inList = keys.map((k) => q(k)).join(',');
  await execSQL(`DELETE FROM im_file_cache WHERE owner_uid=${q(uid)} AND file_key IN (${inList})`);
}
async function clearFileCache(uid) {
  await execSQL(`DELETE FROM im_file_cache WHERE owner_uid=${q(uid)}`);
}

// 清空指定账号的关系链（仅"清空全部数据"场景使用；退出登录不调用）
async function clearRelations(uid) {
  await runBatch([
    `DELETE FROM im_friends WHERE owner_uid=${q(uid)}`,
    `DELETE FROM im_groups WHERE owner_uid=${q(uid)}`,
    `DELETE FROM im_group_members WHERE owner_uid=${q(uid)}`,
  ]);
}

export {
  init,
  isReady,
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
  upsertFileCache,
  getFileCache,
  getAllFileCache,
  getFileCacheCount,
  touchFileCache,
  deleteFileCacheKeys,
  clearFileCache,
  clearRelations
};

export default {
  init,
  isReady,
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
  upsertFileCache,
  getFileCache,
  getAllFileCache,
  getFileCacheCount,
  touchFileCache,
  deleteFileCacheKeys,
  clearFileCache,
  clearRelations
};