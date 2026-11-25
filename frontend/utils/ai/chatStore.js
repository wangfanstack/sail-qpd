/**
 * 圆圆AI 聊天记录本地持久化（按账号隔离）
 *
 * 存储形式（与 IM 本地库 utils/im/ 同一套适配器思路）：
 * - H5：IndexedDB（utils/im/adapters/idb.js 同款：按磁盘配额、异步不阻塞主线程，
 *       避免 localStorage 5MB 硬顶 + 整表 JSON 覆写的写放大问题）
 * - App：plus.sqlite（utils/im/adapters/sqlite.js 同款：原生持久化，杀进程后仍在）
 * - 其它端：uni.setStorageSync 兜底（本工程当前只发 H5 / App）
 *
 * 结构：KV 式整存整取 —— 每个账号一条记录 { uid, messages: [...] }。
 * 聊天记录单账号体量小（上限 200 条），不像 IM 消息表需要逐条索引，整存整取最简单可靠。
 *
 * key = vuex_uid（login.vue 写入的用户 id），未登录记为 anon ——
 * 账号之间互不可见，登出 / 换号后各读各的，避免会话信息错乱。
 */

const IDB_NAME = 'ai_cache';
const IDB_VERSION = 1;
const IDB_STORE = 'chat_history';

const DB_ALIAS = 'ai_cache';
const DB_PATH = '_doc/ai_cache.db'; // App 端库文件（与 IM 的 im_cache.db 分开，互不影响）

// ---------- 平台判定（惰性 + 记忆化，同 utils/im/db.js：模块加载时 plus 可能未就绪） ----------
let _isApp = null;
function isApp() {
  if (_isApp === null) {
    _isApp = typeof plus !== 'undefined' && !!(plus && plus.sqlite);
  }
  return _isApp;
}

// ---------- IndexedDB（H5） ----------
let _idbp = null;

function idbOpen() {
  if (_idbp) return _idbp;
  _idbp = new Promise((resolve, reject) => {
    let req;
    try {
      req = indexedDB.open(IDB_NAME, IDB_VERSION);
    } catch (e) {
      reject(e);
      return;
    }
    req.onupgradeneeded = (e) => {
      const db = e.target.result;
      if (!db.objectStoreNames.contains(IDB_STORE)) {
        db.createObjectStore(IDB_STORE, { keyPath: 'uid' });
      }
    };
    req.onsuccess = () => resolve(req.result);
    req.onerror = () => reject(req.error);
  });
  return _idbp;
}

function idbReq(r) {
  return new Promise((resolve, reject) => {
    r.onsuccess = () => resolve(r.result);
    r.onerror = () => reject(r.error);
  });
}

async function idbGet(uid) {
  const db = await idbOpen();
  const row = await idbReq(db.transaction(IDB_STORE).objectStore(IDB_STORE).get(uid));
  return (row && row.messages) || [];
}

function idbPut(uid, list) {
  return idbOpen().then(
    (db) =>
      new Promise((resolve, reject) => {
        const tx = db.transaction(IDB_STORE, 'readwrite');
        tx.objectStore(IDB_STORE).put({ uid, messages: list });
        tx.oncomplete = () => resolve();
        tx.onerror = () => reject(tx.error);
        tx.onabort = () => reject(tx.error);
      })
  );
}

// ---------- SQLite（App） ----------
let _sqOpenPromise = null;

function sqOpen() {
  if (_sqOpenPromise) return _sqOpenPromise;
  _sqOpenPromise = new Promise((resolve, reject) => {
    plus.sqlite.openDatabase({ name: DB_ALIAS, path: DB_PATH, success: resolve, fail: reject });
  });
  return _sqOpenPromise;
}

function sqExec(sql) {
  return sqOpen().then(
    () =>
      new Promise((resolve, reject) => {
        plus.sqlite.executeSql({ name: DB_ALIAS, sql, success: resolve, fail: reject });
      })
  );
}

function sqSelect(sql) {
  return sqOpen().then(
    () =>
      new Promise((resolve, reject) => {
        plus.sqlite.selectSql({ name: DB_ALIAS, sql, success: resolve, fail: reject });
      })
  );
}

function q(v) {
  return `'${String(v == null ? '' : v).replace(/'/g, "''")}'`;
}

async function sqEnsure() {
  await sqExec('CREATE TABLE IF NOT EXISTS chat_history(uid TEXT PRIMARY KEY, data TEXT NOT NULL)');
}

async function sqGet(uid) {
  try {
    await sqEnsure();
    const rows = await sqSelect(`SELECT data FROM chat_history WHERE uid = ${q(uid)}`);
    if (!rows || !rows.length) return [];
    return JSON.parse(rows[0].data) || [];
  } catch (e) {
    return [];
  }
}

async function sqPut(uid, list) {
  try {
    await sqEnsure();
    await sqExec(`INSERT OR REPLACE INTO chat_history(uid, data) VALUES(${q(uid)}, ${q(JSON.stringify(list))})`);
  } catch (e) { }
}

// ---------- 当前账号 ----------
function currentUid() {
  let id = '';
  try {
    id = uni.getStorageSync('vuex_uid');
  } catch (e) { }
  return id !== '' && id != null ? String(id) : 'anon';
}

// 行动按钮转纯对象：页面 state 里的 actions 是 Vue 响应式 Proxy（Vue3），
// 直接引用会让 IndexedDB / SQLite 的序列化克隆报 DataCloneError，必须逐字段重建
function plainActions(actions) {
  return (Array.isArray(actions) ? actions : [])
    .filter((a) => a && a.url)
    .map((a) => ({ label: a.label || '', url: a.url, tab: !!a.tab }));
}

// ---------- 入库前清洗 ----------
// 1) 语音消息的临时文件路径（src）跨会话失效，不持久化（保留 voice/duration 供展示）；
// 2) 流式输出标记（streaming）与缓存原文（full）不入库；
// 3) 重建纯对象（剥离响应式 Proxy）。
// 不设条数上限：界面侧用分页（visibleCount）控制渲染量，存储保留全量历史。
function sanitize(list) {
  return (list || [])
    .filter((m) => m && (m.text || m.voice))
    .map((m) => ({
      role: m.role,
      text: m.text || '',
      voice: !!m.voice,
      duration: m.duration || 0,
      actions: plainActions(m.actions),
      time: m.time || Date.now()
    }));
}

export default {
  /**
   * 读当前账号的聊天记录（Promise<messages[]>，时间正序）
   * 任何异常都降级为空数组，不影响页面进入会话。
   */
  async load() {
    const uid = currentUid();
    try {
      const list = isApp() ? await sqGet(uid) : await idbGet(uid);
      return Array.isArray(list) ? list : [];
    } catch (e) {
      return [];
    }
  },

  /**
   * 覆盖保存当前账号的聊天记录（页面在消息变化后调用；异步写，失败静默）
   */
  async save(list) {
    const uid = currentUid();
    const data = sanitize(list);
    try {
      if (isApp()) await sqPut(uid, data);
      else await idbPut(uid, data);
    } catch (e) { }
  },

  /**
   * 清空当前账号的聊天记录（预留给「清空会话」功能；账号切换靠 key 隔离）
   */
  async clear() {
    const uid = currentUid();
    try {
      if (isApp()) {
        await sqEnsure();
        await sqExec(`DELETE FROM chat_history WHERE uid = ${q(uid)}`);
      } else {
        await idbPut(uid, []);
      }
    } catch (e) { }
  }
};
