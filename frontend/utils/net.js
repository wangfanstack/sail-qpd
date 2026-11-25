import Api from "../api/";
import store from "../store/";
import md5 from 'crypto-js/md5';
let base = Api.base;
let bases = Api.bases;
let XDevice;
const request = (url, params, method, showLoading, extraHeaders, silent) => {
  let header; // 局部化，避免并发请求共享同一模块级变量（extraHeaders 合并互相污染的隐患）
  const Token = uni.getStorageSync("token");
  if (!params) {
    params = {};
  }
  if (showLoading) {
    uni.showLoading({
      mask: true
    });
    setTimeout(() => {
      uni.hideLoading();
    }, 60000)
  }
  //网络状态监听
  networkState();

  const XDevice = uni.getStorageSync("XDevice");
  // params = Object.assign({ accessToken: Token }, params);
  // params.lang = uni.getStorageSync("lang");
  //#ifdef H5
  header = {
    "Content-Type": url && url.split('#')[1] && url.split('#')[1] == 'JSON' ? "application/json" : "application/x-www-form-urlencoded",
    authorization: Token,
    lang: uni.getStorageSync("lang"),
    app: 2
  };
  //#endif
  //#ifdef APP-PLUS
  header = {
    "Content-Type": url && url.split('#')[1] && url.split('#')[1] == 'JSON' ? "application/json" : "application/x-www-form-urlencoded",
    authorization: Token,
    "x-device": XDevice,
    lang: uni.getStorageSync("lang"),
    app: 0
  };
  //#endif
  //#ifdef MP
  header = {
    "Content-Type": url && url.split('#')[1] && url.split('#')[1] == 'JSON' ? "application/json" : "application/x-www-form-urlencoded",
    authorization: Token,
    "x-device": XDevice,
    lang: uni.getStorageSync("lang"),
    app: 1
  };
  //#endif

  // 允许调用方补充/覆盖请求头（如 IM 静默登录需要的 paltform / Accept）
  if (extraHeaders) {
    Object.assign(header, extraHeaders);
  }

  /**
   * 统一处理密码集合
   * */
  /*  let pwdList = [
      // 登录密码
      'userpass',
      'old_password',
      'new_password',
      'new_password_confirm',
      'password',
      'password_confirm',

      //交易密码
      // 'oldPwd',
      // 'newPwd',
    ]
    for (let key in params){
      if(pwdList.includes(key)){
        params[key] = params[key].trim()?md5(params[key]).toString().substring(8, 24):''
      }
    }*/


  return uni
    .request({
      url: `${base}${url}`,
      data: params,
      method: method,
      header: header
    })
    .then(res => {
      if (showLoading) {
        setTimeout(() => {
          uni.hideLoading();
        }, 100)
      }
      const response = res;
      if (response) {
        if (response.statusCode != 200) {
          // silent：由调用页面自行展示错误态（如可选择降级的接口），避免全局 toast 干扰
          if (!silent) {
            uni.showToast({
              title: "服务异常" + response.statusCode,
              icon: "none"
            });
          }
          return;
        }
        return new Promise(async function (resolve, reject) {
          if (response.data.code == 10000) {
            // uni.showToast({
            //   title: response.data.msg,
            //   icon: "none"
            // });
            return toLogin();
          } else {
            resolve(response);
            return response;
          }
        });
      }
    });
};

// 跳转登陆
const toLogin = (msg) => {
  setTimeout(() => {
    store.commit("logout");
    uni.reLaunch({
      url: "/pages/login/login?type=logout"
    });
  }, 500)

};

//网络检查
// 性能修复：原实现每次请求都调用 getSystemInfo + 重复注册 onNetworkStatusChange，
// 监听器随请求次数无限累积（断网时会触发 N 次 toast / N 次 setStorage）。
// 现改为：网络状态变化监听仅在模块加载时注册一次；每次请求仅做一次轻量的 getNetworkType 离线提示。
let netListenerInited = false;
const initNetworkListener = () => {
  if (netListenerInited) return;
  netListenerInited = true;
  let platform = '';
  try { platform = (uni.getSystemInfoSync() || {}).platform || ''; } catch (e) { }
  // 监听网络状态变化（全局仅注册一次）
  uni.onNetworkStatusChange(res => {
    // isConnected	Boolean	当前是否有网络连接	字节跳动小程序不支持
    // networkType	String	网络类型
    if (!res.isConnected) {
      uni.hideLoading();
      uni.hideToast();
      uni.showToast({
        title: '网络连接不可用，请检查网络后重试',
        icon: "none",
        duration: 3000
      });
      uni.setStorageSync('CommonNetConnected', false);
    }

    if (platform == 'ios' && res.isConnected) {
      if (!uni.getStorageSync('CommonNetConnected')) {
        uni.setStorageSync('CommonNetConnected', true);
        setTimeout(() => {
          // plus.runtime.restart();
          // 网络恢复后回到商城首页（原 /pages/mall/index 页面不存在，reLaunch 会报
          // "page is not found"；商城首页实际是原生 tab 页 pages/home/home）
          uni.reLaunch({
            url: "/pages/home/home"
          });
        }, 600);
      } else {
        uni.setStorageSync('CommonNetConnected', true);
      }
    }
  });
};

const networkState = () => {
  initNetworkListener();
  uni.getNetworkType({
    success: Net => {
      if (Net.networkType == 'none') {
        uni.hideLoading();
        uni.hideToast();
        uni.showToast({
          title: '网络连接不可用，请检查网络后重试',
          icon: "none",
          duration: 3000
        });
      }
    },
    fail: err => {
    }
  });
}

//#ifdef H5
XDevice = navigator.userAgent.substring(0, 60);
//#endif

//#ifdef MP || APP-PLUS
// plus.device.getInfo({
//   success: function(e) {
//     XDevice = JSON.stringify(e);
//   },
//   fail: function(e) {
//   }
// });
//#endif

export const postRequest = (url, params, showLoading, extraHeaders) => {
  return request(url, params, "POST", showLoading, extraHeaders);
};
export const getRequest = (url, params, extraHeaders) => {
  return request(url, params, "GET", false, extraHeaders);
};
/**
 * 静默 GET：非 200 不弹全局「服务异常xxx」toast，由页面自行降级/展示错误态。
 * 用于「接口未就绪也要能正常打开页面」的场景（如收款信息状态、提现详情）。
 * 注意：返回结构与 getRequest 一致；非 200 时 resolve(undefined)，页面需判空。
 */
export const getRequestSilent = (url, params, extraHeaders) => {
  return request(url, params, "GET", false, extraHeaders, true);
};

