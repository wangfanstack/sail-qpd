// IM 当前账号 uid 统一入口（本地数据按 uid 隔离的唯一事实来源）
//
// 背景：本地库（SQLite / IndexedDB）与媒体文件目录均以 owner_uid 做账号隔离，
// 支持多账号数据并存 —— 退出登录只清 token，不清数据；重新登录按 uid 取回自己的数据。
//
// uid 来源：storage 的 im_user_id，由 utils/im/user.js 的 fetchMe(/api/user/info) 写入。
// 与商城 vuex_uid 解耦（IM 链路一律不读 vuex_uid），与 message.js / store/im.js 的 myId() 同源。
//
// 为什么要加一层内存缓存：
// db 层每次读写都要取 uid，若每次都走 uni.getStorageSync 会有同步 IO 开销（APP 端尤甚）；
// 且退出登录时 storage 可能先被清，而收尾流程仍需知道"刚才是谁"，内存缓存可保证时序稳定。

// 归一化 uid：服务端下发存在 "user_138" 与裸 "138" 两种写法，
// 作为主键的一部分必须统一，否则同一账号会因前缀差异产生两份数据。
// 注：与 message.js 的同名函数逻辑一致，此处内联而不 require，
// 是为了避免 db 层 → uid.js → message.js → db 层的循环依赖。
function stripUidPrefix(id) {
  return String(id == null ? '' : id).replace(/^user_/, '');
}

// 未登录 / uid 解析失败时的兜底归属。
// 必须给一个非空值：owner_uid 是主键的一部分，写空串会让不同账号的数据挤在同一主键空间里串号。
const ANON_UID = '_anon';

let _cached = '';

// 读取当前账号 uid（归一化为不带 user_ 前缀的字符串）
// 优先内存缓存；未命中则回源 storage 并写入缓存。
function getActiveUid() {
  if (_cached) return _cached;
  let v = '';
  try { v = uni.getStorageSync('im_user_id'); } catch (e) { v = ''; }
  const id = stripUidPrefix(v);
  if (id) _cached = id;
  return _cached || ANON_UID;
}

// 显式设置当前账号 uid：initIM 拿到用户信息后第一时间调用，
// 确保后续所有 db 操作都落在正确的 owner_uid 下（早于任何建表/读写）。
function setActiveUid(uid) {
  const id = stripUidPrefix(uid);
  _cached = id || '';
  return _cached || ANON_UID;
}

// 清除内存缓存：destroyIM 时调用。注意只清缓存，不动本地数据。
function clearActiveUid() {
  _cached = '';
}

// 是否为有效登录态 uid（非匿名兜底）
// 迁移、清理等"必须明确知道数据归属谁"的操作，uid 无效时应跳过而非写入 _anon。
function hasValidUid() {
  return getActiveUid() !== ANON_UID;
}

export {
  ANON_UID,
  getActiveUid,
  setActiveUid,
  clearActiveUid,
  hasValidUid
};

export default {
  ANON_UID,
  getActiveUid,
  setActiveUid,
  clearActiveUid,
  hasValidUid
};