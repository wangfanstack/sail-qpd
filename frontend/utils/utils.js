export function showToast(text) {
  uni.showToast({
    title: text,
    icon: "none",
    duration: 1000
  });
}

export function back() {
  uni.navigateBack();
}

export function JsonToArray(object) {
  let arr = [];
  Object.keys(object).forEach((value, index) => {
    let item = {};
    item.key = value;
    item.value = object[item.key];
    arr.push(item);
  });
  return arr;
}

/**
 * 获取当前页面的原生 Webview（仅 App 端有效，其它端返回 null）。
 * Vue3 已移除 this.$mp（旧写法 this.$mp.page.$getAppWebview() 取不到窗口：
 * 直接写会抛 TypeError，带判空则静默跳过）——统一从 getCurrentPages() 取页面实例，
 * 再依次兜底 vm.$scope、plus.webview.currentWebview()。
 * 用法：getCurrentWebview(this)
 */
export function getCurrentWebview(vm) {
  // #ifdef APP-PLUS
  try {
    const pages = typeof getCurrentPages === 'function' ? getCurrentPages() : null;
    const page = pages && pages[pages.length - 1];
    if (page && typeof page.$getAppWebview === 'function') {
      const wv = page.$getAppWebview();
      if (wv) return wv;
    }
  } catch (e) { }
  try {
    if (vm && vm.$scope && typeof vm.$scope.$getAppWebview === 'function') {
      const wv = vm.$scope.$getAppWebview();
      if (wv) return wv;
    }
  } catch (e) { }
  try {
    if (typeof plus !== 'undefined' && plus.webview) {
      return plus.webview.currentWebview();
    }
  } catch (e) { }
  // #endif
  return null;
}

/**
 * 取到页面内 web-view 组件对应的原生子 Webview 后回调（仅 App 端有效）。
 * web-view 是原生组件：v-if 或接口异步拿到 url 后才会创建子窗，
 * 所以 onReady / 设置 url 时都可能还取不到 —— 这里轮询等待（默认 30 × 100ms ≈ 3s）。
 * 用法：withWebviewChild(this, (child) => { child.setStyle({ top: 40 }) })
 */
export function withWebviewChild(vm, callback, retry = 30, interval = 100) {
  // #ifdef APP-PLUS
  const tryOnce = () => {
    try {
      const parent = getCurrentWebview(vm);
      const children = parent && parent.children ? parent.children() : null;
      const child = children && children[0];
      if (child) {
        callback(child);
        return true;
      }
    } catch (e) { }
    return false;
  };
  if (tryOnce()) return;
  const left = typeof retry === 'number' ? retry : 30;
  if (left > 0) {
    setTimeout(() => withWebviewChild(vm, callback, left - 1, interval), interval);
  }
  // #endif
}

//隐私政策同意检查
export async function checkPrivacy() {
    return new Promise((resolve, reject) => {
        // #ifdef APP-PLUS
        // iOS 平台不支持 plus.runtime.showPrivacyDialog（DCloud 官方说明），
        // 项目也未在 iOS 配置系统级隐私弹窗；若调用它会静默失败、回调永不触发，
        // 导致 Promise 永不 resolve，进而使 uni.chooseImage/uni.scanCode 等卡死。
        // 用运行时判断平台（不依赖条件编译宏，模拟器/真机/wgt 热更新均一致）：
        // iOS 直接放行，由系统在真正使用相册/相机时弹系统授权框。
        if (plus.os.name === 'iOS') {
            resolve(true);
        } else if (!plus.runtime.isAgreePrivacy()) {
            let options = {
                success: function(response) {
                    if (response.code == 1) {
                        // 用户同意
                        //如果项目中使用了 map、push、Statistic，或者设置loadNativePlugins为false时
                        //用户选择同意后需要执行plus.runtime.restart重启应用才能生效！
                        //不需要执行返回
                        resolve(true);
                    } else {
                        // 用户未同意隐私政策
                        resolve(false);
                    }
                },
                fail: function(response) {
                    uni.showToast({
                        title: '获取权限失败，请重试',
                        icon: 'none'
                    });
                }
            };
            // 弹出隐私政策协议框
            plus.runtime.showPrivacyDialog(options);
        } else {
            // 已经同意过隐私政策
            resolve(true);
        }
        // #endif
        //不是app环境直接返回true
        // #ifndef APP-PLUS
        resolve(true);
        // #endif
    });
}