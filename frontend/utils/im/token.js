// IM 双 Token 获取 / 刷新 / 持久化（localStorage）
// 来源：调商城「登录IM」接口 GET /api/im/silent-login
//   - 鉴权头 Authorization = 商城登录态（裸 token）
//   - 可选头 paltform / Accept
//   - 返回 data.{access_token,refresh_token,expires_in,token_type}
//   - user_id 不在此返回，而是嵌在 access_token 的 JWT payload 中
//
// 为什么 token 不落本地库：
// 1. token 是"设备当前登录态"，不属于任何账号的历史数据 —— 本地库按 uid 隔离且多账号并存，
//    退出登录不清库，token 若混在库里就会跟着一起被保留，语义完全错位。
// 2. storage 是同步 API，clearToken() 返回即已清干净；SQLite 是异步的，
//    退出→登录的竞态下极易读到上一账号的旧 token（历史 Bug 根因）。
import { API } from '../../api/im';
import { postRequest, setAccessTokenProvider } from './net'; // IM 服务器请求（refreshToken 复用）
import * as mallNet from '../../utils/net'; // 运行时惰性加载，避免与 store 形成循环依赖

// 平台标识：文档要求 paltform 头，值未明确，按端推导（如需特定值在此调整）
function getPlatform() {
  let platform = 'app';
  try {
    const p = uni.getSystemInfoSync().platform;
    if (p === 'ios') platform = 'ios';
    else if (p === 'android') platform = 'android';
  } catch (e) {}
  //#ifdef H5
  platform = 'h5';
  //#endif
  //#ifdef MP
  platform = 'mp';
  //#endif
  return platform;
}

const SK_ACCESS = 'im_access_token';
const SK_REFRESH = 'im_refresh_token';
const SK_EXPIRE = 'im_expire_at';

// 内存缓存，避免频繁同步读 storage
let _access = '';
let _refresh = '';
let _expireAt = 0;

function getAccessToken() {
  if (_access && Date.now() < _expireAt) return _access;
  return '';
}

function isExpired() {
  return !_access || Date.now() >= _expireAt;
}

// 从 storage 载入到内存（同步）。保留 async 签名是为了兼容既有 await 调用方。
function loadFromStorage() {
  try {
    _access = uni.getStorageSync(SK_ACCESS) || '';
    _refresh = uni.getStorageSync(SK_REFRESH) || '';
    _expireAt = Number(uni.getStorageSync(SK_EXPIRE) || 0);
  } catch (e) {
    _access = ''; _refresh = ''; _expireAt = 0;
  }
}

function saveToStorage(access, refresh, expiresIn) {
  _access = access;
  _refresh = refresh || '';
  _expireAt = Date.now() + (Number(expiresIn) || 7 * 24 * 3600) * 1000;
  try {
    uni.setStorageSync(SK_ACCESS, _access);
    uni.setStorageSync(SK_REFRESH, _refresh);
    uni.setStorageSync(SK_EXPIRE, String(_expireAt));
  } catch (e) {
    console.error('[IM] token 持久化失败', e);
  }
}

// 注入商城后端下发的 im_token（免换来路）
async function setImToken(imToken) {
  saveToStorage(imToken, '', 7 * 24 * 3600);
}

// 主动换取双 Token：GET 商城「登录IM」/api/im/silent-login
// 走商城 base（非 IM 服务器），商城 net 会自动带上商城登录态 authorization 头
async function fetchToken() {
  const res = await mallNet.getRequest(API.USER_TOKEN, null, {
    paltform: getPlatform(),
    Accept: 'json',
  });
  const body = res && res.data;
  if (!body || body.code !== 0) throw new Error((body && body.msg) || 'IM Token 获取失败');
  // 兼容两种响应结构：
  // 1) 商城包装：{ code, data: { access_token, ... }, msg }
  // 2) IM 服务端的商户无感登录为扁平结构：{ code, access_token, ... }（无 data 包裹）
  const payload = body.data && body.data.access_token ? body.data : body;
  if (!payload || !payload.access_token) throw new Error('IM Token 获取失败');
  saveToStorage(payload.access_token, payload.refresh_token, payload.expires_in);
  return payload.access_token;
}

// 刷新 Token
async function refreshToken() {
  if (!_refresh) {
    // 无 refresh 则重新换取
    return await fetchToken();
  }
  const data = await postRequest(API.USER_REFRESH_TOKEN, { refresh_token: _refresh });
  if (!data || !data.access_token) throw new Error('IM Token 刷新失败');
  saveToStorage(data.access_token, data.refresh_token || _refresh, data.expires_in);
  return data.access_token;
}

// 对外统一入口：确保有可用 access_token
async function ensureToken() {
  // token 改存 storage 后，clearToken() 是同步生效的（内存 + storage 一并清空），
  // 因此不再需要历史上的 _forceRefresh 竞态防护标记：
  // 退出登录后这里 load 到的必定是空值，会直接走 fetchToken() 换新 token。
  loadFromStorage();
  if (!isExpired()) return _access;
  try {
    if (_refresh) return await refreshToken();
    return await fetchToken();
  } catch (e) {
    // refresh 失败则尝试重新换取
    return await fetchToken();
  }
}

// 退出登录 / 切换账号：只清 token（内存 + storage），不动任何本地业务数据。
// 本地库与媒体文件按 uid 隔离并长期保留，重新登录时按 uid 取回，对齐微信行为。
function clearToken() {
  _access = '';
  _refresh = '';
  _expireAt = 0;
  try {
    uni.removeStorageSync(SK_ACCESS);
    uni.removeStorageSync(SK_REFRESH);
    uni.removeStorageSync(SK_EXPIRE);
  } catch (e) {
    console.error('[IM] token 清理失败', e);
  }
}

// 注册 token 提供者，打破 token<->net 的循环依赖（net 不再在模块顶层引用 token）。
// ESM 下此处为顶层调用：setAccessTokenProvider 是 net 模块的函数声明（hoisted），
// 即便两者互相 import 也能在模块实例化阶段取到，不会出现 TDZ。
setAccessTokenProvider(getAccessToken);

export {
  getAccessToken,
  ensureToken,
  setImToken,
  refreshToken,
  clearToken,
  loadFromStorage
};

export default {
  getAccessToken,
  ensureToken,
  setImToken,
  refreshToken,
  clearToken,
  loadFromStorage
};