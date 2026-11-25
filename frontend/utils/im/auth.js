// IM 鉴权失效（Token 过期 / 无效）的统一处理：
// 清理商城与 IM 登录态，并跳转登录页要求用户重新登录。
//
// 错误码定义见《前端对接消息发送模块说明报告》§7.1：
//   20000 未授权 / 20001 Token 已过期 / 20002 Token 无效 / 20003 未提供 Token → 跳转登录
import * as token from './token';
import * as storeMod from '../../store';

let _redirecting = false;

// 触发跳转登录的 IM 错误码
const UNAUTHORIZED_CODES = [20000, 20001, 20002, 20003];

function isTokenUnauthorized(code) {
    return UNAUTHORIZED_CODES.indexOf(Number(code)) !== -1;
}

function redirectToLogin(reason) {
    if (_redirecting) return;
    _redirecting = true;
    try {
        // 清理 IM Token（本地库 + 内存）
        token.clearToken();
        // 清理商城登录态（token / vuex_user / vuex_uid 等）并断开 IM，同时隐藏商信导航
        const store = (storeMod && storeMod.default) ? storeMod.default : storeMod;
        if (store && typeof store.commit === 'function') {
            store.commit('logout');
        }
    } catch (e) {
        console.error('[im/auth] 清理登录态失败', e);
    }
    //uni.showToast({ title: reason || '登录已失效，请重新登录', icon: 'none' });
    uni.reLaunch({ url: '/pages/login/login' });
    // 防抖：避免同一时刻多次请求同时触发重复跳转
    setTimeout(() => {
        _redirecting = false;
    }, 1500);
}

export {
  isTokenUnauthorized,
  redirectToLogin
};

export default {
  isTokenUnauthorized,
  redirectToLogin
};