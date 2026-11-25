import { JsonToArray } from "./utils";

var currentType = "";

export function pay(
  provider,
  orderInfo,
  successCallback,
  failCallback,
  completeCallback
) {
  if (!failCallback) {
    failCallback = err => {
      console.error("公用支付方法错误:" + JSON.stringify(err));
      uni.showToast({ title: "支付失败", icon: "none" });
    };
  }

  uni.requestPayment({
    provider: provider,
    orderInfo: orderInfo,
    success: successCallback,
    fail: failCallback,
    complete: completeCallback
  });
}

// 支付宝官方支付（APP / H5 统一入口）
// payData 约定来自 /pay/submit 响应：
//   - APP 端：后端已在 pay_data.order_string 签好完整的 orderInfo 字符串，直接透传给 uni.requestPayment
//   - H5 端：无需走 SDK，由调用方直接 window.location.href 跳转后端返回的 h5_url
// 兼容历史：若传入的仍是拆好的 params 对象则保留旧拼串逻辑（理论上后端已不直接这样返回）
export function alipay(payData, successCallback, failCallback, completeCallback) {
  const orderString =
    (payData && payData.pay_data && payData.pay_data.order_string) || null;

  if (orderString) {
    // 后端已签好完整的 orderInfo 字符串，直接使用
    pay("alipay", orderString, successCallback, failCallback, completeCallback);
    return;
  }

  // 兜底：若后端只返回拆好的 params 对象（旧格式），按字段拼回 orderInfo 字符串
  const orderInfo =
    (payData && payData.pay_data && payData.pay_data.params) || payData || {};
  let oi = {};
  oi.alipay_sdk = orderInfo.alipay_sdk;
  oi.app_id = orderInfo.app_id;
  let bc = orderInfo.biz_content ? JSON.parse(orderInfo.biz_content) : {};
  bc.subject = decodeURI((bc.subject || "").replace(/\u/g, "%u"));
  oi.biz_content = encodeURIComponent(JSON.stringify(bc));
  oi.charset = orderInfo.charset;
  oi.format = orderInfo.format;
  oi.method = "alipay.trade.app.pay";
  oi.notify_url = encodeURIComponent(orderInfo.notify_url || "");
  oi.sign_type = orderInfo.sign_type;
  oi.timestamp = encodeURIComponent(orderInfo.timestamp || "").replace("%20", "+");
  oi.version = orderInfo.version;
  oi.sign = encodeURIComponent(orderInfo.sign || "");

  pay("alipay", formatParams(oi), successCallback, failCallback, completeCallback);
}

// 微信官方支付（APP / H5 统一入口）
// payData 约定来自 /pay/submit 响应：
//   - APP 端：后端在 pay_data 内给出微信支付参数对象（partnerId / prepayId / nonceStr / timeStamp / sign 等）
//             直接作为 uni.requestPayment 的 orderInfo 对象；若后端给的是 JSON 字符串则自动解析
//   - H5 端：由调用方直接跳转后端返回的 h5_url
export function wxpay(payData, successCallback, failCallback, completeCallback) {
  let orderInfo;
  if (typeof payData === "string") {
    orderInfo = JSON.parse(payData);
  } else {
    // 优先用后端签好的微信参数对象，其次兼容旧 order_string，再兜底整包
    orderInfo =
      (payData && payData.pay_data && payData.pay_data.orderInfo) ||
      (payData && payData.pay_data && payData.pay_data.order_string) ||
      payData ||
      {};
  }
  pay("wxpay", orderInfo, successCallback, failCallback, completeCallback);
}

function formatParams(object) {
  let arr = JsonToArray(object),
    str = "";
  arr.forEach((v, i) => {
    if (i > 0) {
      str += "&";
    }
    let value = v.value;
    str += v.key + "=" + value;
  });
  return str;
}

function getProvider() {
  uni.getProvider({
    service: "payment",
    success: function(res) {
    }
  });
}

// #ifdef APP-PLUS
/**
 * 汇付收银台拉起（仅当 /pay/submit 返回 pay_type === 'huifuCashier' 时调用）
 * 拉起汇付「微信小程序收银台」：
 *   ① 主力：微信 OpenSDK（plus.share → launchMiniProgram，需 APP 已在微信开放平台关联该小程序）
 *   ② 兜底：微信 URL Scheme（plus.runtime.openURL(pay_data.scheme_code)）
 *
 * @param {Object} payData   /pay/submit 响应的 data（用 pay_data.gh_id / path / scheme_code 与 pre_order_id）
 * @param {Object} handlers  { onLaunch(type), onError(reason) }
 *        onLaunch type: 'sdk' | 'scheme'
 */
export function openHuifuCashier(payData, handlers) {
  handlers = handlers || {};
  const pd = (payData && payData.pay_data) || {};
  const schemeCode = pd.scheme_code || (payData && payData.pay_url) || '';
  const preOrderId = payData && payData.pre_order_id;

  console.log('[huifuCashier] scheme_code=' + schemeCode + ' gh_id=' + pd.gh_id +
    ' path=' + pd.path + ' pre_order_id=' + preOrderId);

  const ok = (type) => {
    if (typeof handlers.onLaunch === 'function') handlers.onLaunch(type);
  };
  const fail = (reason) => {
    console.warn('[huifuCashier] 拉起失败: ' + reason);
    if (typeof handlers.onError === 'function') handlers.onError(reason);
  };

  // 兜底：微信 URL Scheme（weixin:// 只能由原生层打开）
  // ⚠️ plus.runtime.openURL 返回 void（不是 boolean），失败只能靠 errorCB 感知：
  //    调用即按"已发起"处理，失败回调里再报错
  const launchByScheme = () => {
    if (!schemeCode) return fail('缺少 scheme_code 且小程序调起参数不完整');
    try {
      plus.runtime.openURL(schemeCode, (e) => {
        console.warn('[huifuCashier] openURL 失败: ' + (e && e.message));
        fail('scheme 拉起失败' + (e && e.message ? ('（' + e.message + '）') : ''));
      });
      ok('scheme');
    } catch (e) {
      console.warn('[huifuCashier] openURL 异常: ' + (e && e.message));
      fail('scheme 拉起异常' + (e && e.message ? ('（' + e.message + '）') : ''));
    }
  };

  // 主力：微信 OpenSDK 直达小程序收银台页（path 需拼预下单号与来源标识）
  const launchByOpenSDK = () => {
    if (!(pd.gh_id && pd.path && preOrderId)) return launchByScheme();
    if (!plus.share || !plus.share.getServices) return launchByScheme();
    const sep = String(pd.path).indexOf('?') > -1 ? '&' : '?';
    plus.share.getServices(
      (services) => {
        const weixin = (services || []).find((s) => s.id === 'weixin');
        if (!weixin) return launchByScheme();
        weixin.launchMiniProgram(
          { id: pd.gh_id, path: `${pd.path}${sep}p=${preOrderId}&s=app`, type: 0 }, // type 0=正式版
          () => ok('sdk'),
          (e) => {
            console.warn('[huifuCashier] launchMiniProgram 失败: ' + (e && e.message));
            launchByScheme();
          }
        );
      },
      () => launchByScheme()
    );
  };

  return launchByOpenSDK();
}
// #endif

// #ifndef APP-PLUS
// 非 APP 端（H5 不调用本函数；小程序端 weixin:// scheme 只能由原生层打开）→ 直接走失败分支
export function openHuifuCashier(payData, handlers) {
  if (handlers && typeof handlers.onError === 'function') handlers.onError('当前平台不支持');
}
// #endif
