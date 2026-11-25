
import store from "../store/";
import env from '@/config/env'

// 本次会话（进程生命周期）内用户是否已选择「暂不更新」。
// 只存内存、不落 storage，语义正好匹配需求：
//   · App 被杀 / 冷启动 → JS 上下文重建 → 自动复位 false → 下次进入会重新提示
//   · 退后台再回前台（上下文仍在） → 仍为 true → 本次会话不再提示
let sessionSkipped = false;

export function checkUpdate() {
  return new Promise(async function (resolve, reject) {
    plus.runtime.getProperty(plus.runtime.appid, function (wgtinfo) {
      if (!wgtinfo || !wgtinfo.version) {
        wgtinfo = { version: plus.runtime.version };
      }

      // 检测升级
      return uni
        .request({
          url: env.updateUrl + `?v=` + Date.parse(new Date()),
          data: {}
        }).then(res => {
          if (res) {
            if (res.statusCode != 200) {
              resolve(false);
              return;
            }

            let platform = uni.getStorageSync("platform");
            if (!platform) {
              // 兜底：用系统平台判断
              platform = (plus.os.name || '').toLowerCase().indexOf('ios') >= 0 ? 'ios' : 'android';
            }
            let updateInfo = res.data[platform];
            if (!updateInfo) {
              resolve(false);
              return;
            }
            let app_contents = updateInfo.app_contents;
            let app_version = updateInfo.app_version.split(".");
            let app_version_s = updateInfo.app_version;
            let app_url = updateInfo.app_url;
            let wgt_contents = updateInfo.wgt_contents;
            let wgt_version = updateInfo.wgt_version.split(".");
            let wgt_version_s = updateInfo.wgt_version;
            let wgt_url = updateInfo.wgt_url;

            //默认设置非ios原生更新和资源包更新url
            let update_info = {
              update_url: wgt_url,
              update_ios_app: false,
              version: wgt_version_s,
              contents: wgt_contents
            }


            //本地原生版本 / 本地资源(wgt)版本
            let old_app_version = plus.runtime.version.split(".");
            let old_wgt_version = wgtinfo.version.split(".");

            //版本号比较：a > b 返回 true（按数字比较，避免两位数误判）
            function versionGt(a, b) {
              const len = Math.max(a.length, b.length);
              for (let i = 0; i < len; i++) {
                const x = parseInt(a[i] || 0, 10);
                const y = parseInt(b[i] || 0, 10);
                if (x > y) return true;
                if (x < y) return false;
              }
              return false;
            }


            //规则1：原生整包更新。
            // 需同时满足：服务端整包版本 > 本地原生版本，且 > 本地资源(wgt)版本。
            // 目的：避免“已通过资源包(wgt)升到最新”的用户，又被要求重复下载整包。
            // 只有整包版本比当前资源包还新时，才提示整包更新。
            const app_update = versionGt(app_version, old_app_version) &&
                               versionGt(app_version, old_wgt_version);

            //规则2：资源包更新 —— 服务端 wgt 版本高于本地资源版本
            const wgt_update = versionGt(wgt_version, old_wgt_version);

            if (app_update) {
              //设置ios原生更新
              if (platform == "ios") {
                update_info.update_ios_app = true;
              }
              //设置更新地址为原生更新地址
              update_info.update_url = app_url;
              update_info.version = app_version_s;
              update_info.contents = app_contents;
              store.commit("update_info", update_info);
              resolve(true);
            } else {
              store.commit("update_info", update_info);
              resolve(wgt_update);
            }
          }
        });
    });
  });

}
export function showUpdateModal() {
  store.commit("update_alert", true);
}

// 启动 / 回前台自动检查（App.vue onShow 专用）
// 与 checkUpdate 的区别：受「暂不更新」抑制，且自己负责弹窗。
export function checkUpdateOnShow() {
  // 本次会话已选择「暂不更新」：不再提示，也不发请求
  if (sessionSkipped) {
    return Promise.resolve(false);
  }
  // 正在下载中：不能让 onShow 把进度态打回「立即更新」
  // （update_alert mutation 在置 true 时会把 update_progress_show 置 false）
  if (store.state.update_progress_show) {
    return Promise.resolve(false);
  }
  return checkUpdate().then(shouldUpdate => {
    if (shouldUpdate === true) {
      showUpdateModal();
    }
    return shouldUpdate;
  });
}

// 弹窗「暂不更新」：关闭弹窗，并在本次会话内不再自动提示
export function skipUpdate() {
  sessionSkipped = true;
  store.commit("update_progress_percent_clear");
  store.commit("update_alert", false);
}

export function update() {
  const platform = uni.getStorageSync("platform");
  let url = store.state.update_info.update_url;
  // return;
  //如果是苹果系统，且是升级版本（整包更新），则跳转下载链接
  if (store.state.update_info.update_ios_app) {
    plus.runtime.openURL(url);
  } else {
    download(url);
  }
}

function download(url) {
  // return;
  const downloadTask = uni.downloadFile({
    url: url,
    success: downloadResult => {
      if (downloadResult.statusCode === 200) {
        plus.runtime.install(
          downloadResult.tempFilePath, {
          force: true
        },
          function (info) {
            plus.runtime.restart();
            setTimeout(() => {
              store.commit("update_alert", false);
              store.commit("update_progress_percent_clear");
            }, 500);
          },
          function (e) {
            uni.showToast({
              title: "Update error",
              icon: "none"
            });
          }
        );
      }
    }
  });
  store.commit("update_progress", true);
  downloadTask.onProgressUpdate(res => {
    //process = Math.round(res.progress / 10) * 10;
    store.commit("update_progress_percent", res.progress);
  });
}
