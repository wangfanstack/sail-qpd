// IM 专属 HTTP 请求封装：Bearer 鉴权 + 统一 {code,message,data} 解析
// 复用商城 net.js 的 header 风格（x-device / lang / app），但鉴权头改为 Authorization: Bearer <imToken>
import { HTTP } from '../../api/im';
import * as auth from './auth';

// IM access_token 由 token.js 在初始化完成后注册（避免 token<->net 循环依赖导致未定义引用）
let _accessTokenProvider = () => '';
function setAccessTokenProvider(fn) {
  if (typeof fn === 'function') _accessTokenProvider = fn;
}

function getHeaders() {
  const headers = {
    'x-device': uni.getStorageSync('device') || '',
    lang: uni.getStorageSync('lang') || 'zh-CN',
    app: 'uniapp',
  };
  const token = _accessTokenProvider();
  if (token) headers['Authorization'] = 'Bearer ' + token;
  return headers;
}

function buildUrl(path) {
  // IM_BASE 已归一化为网关根地址，API 路径自身带 /api 前缀，直接拼接
  return HTTP + path;
}

// 统一响应解析：code === 0 视为成功
// IM Token 鉴权失效（见《前端对接消息发送模块说明报告》§7.1）：
// 20000 未授权 / 20001 Token 已过期 / 20002 Token 无效 / 20003 未提供 Token → 跳转登录
function handleUnauthorized(body) {
  if (!body || typeof body.code === 'undefined') return;
  if (auth.isTokenUnauthorized(body.code)) {
    // auth.redirectToLogin(body.message || '登录已失效，请重新登录');
  }
}

function parse(res) {
  if (!res) throw new Error('IM 请求无响应');
  const body = res.data || res;
  if (typeof body === 'string') {
    try {
      const obj = JSON.parse(body);
      if (obj.code !== 0) {
        handleUnauthorized(obj);
        const err = new Error(obj.message || 'IM 请求失败');
        err.code = obj.code;
        throw err;
      }
      return obj.data;
    } catch (e) {
      throw new Error('IM 响应解析失败');
    }
  }
  if (body.code !== 0) {
    handleUnauthorized(body);
    const err = new Error(body.message || 'IM 请求失败');
    err.code = body.code;
    throw err;
  }
  return body.data;
}

function request(method, path, data, options) {
  const opts = options || {};
  // options.headers 可覆盖/补充默认头（如用商城登录态而非 IM token 鉴权）
  const headers = Object.assign(getHeaders(), opts.headers || {});
  return new Promise((resolve, reject) => {
    uni.request({
      url: buildUrl(path),
      method,
      data,
      header: headers,
      timeout: 15000,
      success: (res) => {
        try {
          resolve(parse(res));
        } catch (e) {
          reject(e);
        }
      },
      fail: (err) => reject(err),
    });
  });
}

function postRequest(path, data, options) {
  return request('POST', path, data, options);
}

function getRequest(path, data, options) {
  return request('GET', path, data, options);
}

function deleteRequest(path, data, options) {
  return request('DELETE', path, data, options);
}

function putRequest(path, data, options) {
  return request('PUT', path, data, options);
}

export {
  postRequest,
  getRequest,
  deleteRequest,
  putRequest,
  buildUrl,
  setAccessTokenProvider
};

export default {
  postRequest,
  getRequest,
  deleteRequest,
  putRequest,
  buildUrl,
  setAccessTokenProvider
};