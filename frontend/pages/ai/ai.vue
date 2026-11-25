<template>
  <view class="ai-wrap">
    <!-- #ifndef H5 -->
    <!-- App / 小程序：用 web-view 打开 H5 地址。
         v-if：拿到地址才渲染 —— 这样“内核过旧”提示弹窗不会被原生层盖住（web-view 是原生组件、层级最高） -->
    <web-view v-if="ai_url" :src="ai_url" :webview-styles="webviewStyles"></web-view>
    <!-- #endif -->
    <!-- #ifdef H5 -->
    <!-- H5：AI 走新标签页打开，本页只做过渡提示。
         这样原标签页不会留下一个白/黑空白页（拿到地址后会立刻退回来源页）。 -->
    <view class="ai-loading">
      <view class="ai-loading-spinner"></view>
      <text class="ai-loading-text">正在打开圆圆AI…</text>
    </view>
    <!-- #endif -->
    <!-- #ifdef APP-PLUS -->
    <!-- 标题栏（非悬浮）：web-view 是原生组件、层级最高，若让它铺满全屏，任何悬浮按钮都会压住 H5 内容。
         这里反过来做 —— 用 setStyle 把 web-view 的顶部让到标题栏之下（见 applyWebviewStyle），
         于是标题栏可以用普通 view 渲染，既不遮挡 H5 内容，也不需要 cover-view 悬浮层。 -->
    <view class="ai-nav" :style="{ paddingTop: statusBarHeight + 'px' }">
      <view class="ai-nav-bar">
        <view class="ai-nav-back" @click="back">
          <image class="ai-nav-back-icon" src="/static/components/base-layout/back_white.png"></image>
        </view>
        <text class="ai-nav-title">圆圆AI</text>
      </view>
    </view>
    <!-- 内核过旧提示：自定义弹窗（不使用 uni.showModal），用户可选择取消不跳转 -->
    <view v-if="showOldCoreTips" class="ai-mask">
      <view class="ai-dialog">
        <view class="ai-dialog-title">温馨提示</view>
        <view class="ai-dialog-text">当前设备浏览器内核版本较低，应用内可能无法正常显示AI助手，建议使用系统浏览器打开。</view>
        <view class="ai-dialog-btns">
          <view class="ai-dialog-btn" @click="onCancelOpen">取消</view>
          <view class="ai-dialog-btn primary" @click="onConfirmOpen">浏览器打开</view>
        </view>
      </view>
    </view>
    <!-- #endif -->
  </view>
</template>

<script>
/**
 * 圆圆AI
 * 流程（借鉴 pages/kf/kf53.vue）：进入页面 → 请求接口拿到 H5 地址 → 用 web-view 打开。
 * 接口：GET /yyuan/entry（见 api/index.js 的 aiEntry）
 *   - 请求头：Authorization（utils/net 自动带上）、paltform（注意拼写）、Accept: json
 *   - 响应：data.embed_url 即 AI 助手 H5 地址
 */
import { aiEntry } from "../../api/";
import { getRequest } from '@/utils/net'
// Vue3 已移除 this.$mp，取页面原生 Webview 必须走 getCurrentPages()（见 getCurrentWebview）
import { getCurrentWebview } from '@/utils/utils'

// 当前 WebView 内核是否过旧：第三方 AI 页面用了 ES2022 私有字段（#x=1）、??= 等语法，
// 需要 Chromium 85+；内核过低会直接抛 SyntaxError（Unexpected token '='）并白屏。
// 版本按 UA 里的 Chrome 版本号判断（iOS 用系统版本号兜底）。
function isWebviewTooOld() {
  try {
    const ua = plus.navigator.getUserAgent() || '';
    const m = ua.match(/Chrome\/(\d+)/);
    if (m) return parseInt(m[1], 10) < 85;
    const s = ua.match(/OS (\d+)_/); // iOS WKWebView：私有字段需 iOS 15+
    if (s) return parseInt(s[1], 10) < 15;
  } catch (e) { }
  return false;
}

// 底部安全区高度（系统导航栏/手势区），用于让 web-view 底部避开它
function getSafeAreaBottom() {
  try {
    const sys = uni.getSystemInfoSync();
    // HBuilderX 3.4+ 直接提供 safeAreaInsets
    if (sys.safeAreaInsets && typeof sys.safeAreaInsets.bottom === 'number') {
      return sys.safeAreaInsets.bottom;
    }
    // 兜底：用 screenHeight - safeArea.bottom 推算
    if (sys.safeArea && typeof sys.safeArea.bottom === 'number' && sys.screenHeight) {
      return Math.max(0, sys.screenHeight - sys.safeArea.bottom);
    }
  } catch (e) { }
  return 0;
}

// 标题栏内容区高度（px）：必须与样式里 .ai-nav-bar 的高度保持一致，
// web-view 的顶部偏移 = 状态栏高度 + 该值（见 applyWebviewStyle），两处要同步改。
const AI_NAV_HEIGHT = 44;

// 主题色：页面底色、父 webview 底色用（状态栏样式不在这里设，见 pages.json）。
// 注意：必须与样式里的 @ai-bg 保持一致，改色时两处同步改。
const AI_BG = "#13252f";

// tabBar 页面路径白名单（与 pages.json 的 tabBar.list 保持一致）：
// 返回时只有这些页面能用 switchTab 切回
const TAB_PAGES = [
  "pages/home/home",
  "pages/course/index",
  "pages/im/index",
  "pages/my/my"
];

// 平台标识：接口要求携带 paltform 头（拼写与接口文档一致），值按端推导
function getPlatform() {
  let platform = 'app';
  try {
    const p = uni.getSystemInfoSync().platform;
    if (p === 'ios') platform = 'ios';
    else if (p === 'android') platform = 'android';
  } catch (e) { }
  // #ifdef H5
  platform = 'h5';
  // #endif
  // #ifdef MP
  platform = 'mp';
  // #endif
  return platform;
}

export default {
  data() {
    return {
      ai_url: "",
      aiRequested: false, // 是否已发起过取址请求（避免 onShow 重复请求）
      showOldCoreTips: false, // 内核过旧提示弹窗（自定义，允许取消）
      pendingUrl: "", // 内核过旧时暂存的 H5 地址，用户确认后再用系统浏览器打开
      statusBarHeight: 0,
      fromPage: "", // 进来前所在页面的路径（tabBar 页），返回时切回它
      webviewStyles: {
        progress: {
          color: '#F9A51D'
        }
      }
    }
  },

  onLoad() {
    // 记录“进来前在哪个 tab”：本页由 tabBar 的“圆康AI”用 navigateTo 打开，
    // 所以页面栈里上一页就是来源 tab 页，返回时切回它
    const pages = getCurrentPages();
    const prev = pages.length > 1 ? pages[pages.length - 2] : null;
    this.fromPage = (prev && prev.route) ? prev.route : "";
  },

  onShow() {
    const sys = uni.getSystemInfoSync();
    // 状态栏高度：既用于标题栏的 padding-top，也参与 web-view 的顶部偏移计算
    this.statusBarHeight = sys.statusBarHeight || 0;
    // 状态栏的背景色/前景色交给 pages.json 配置：
    // navigationBarBackgroundColor + navigationBarTextStyle（禁用原生导航栏后依然生效），
    // 不再用 plus.navigator 在界面里设置
    // 取址逻辑内部带防重（aiRequested），这里直接调用即可
    this.getAIUrl();
  },

  onReady() {
    // #ifdef APP-PLUS
    // 承载 H5 的是原生 web-view，它由 v-if="ai_url" 控制（接口回来才创建），
    // 这里只做一次兜底尝试；真正的定位在拿到地址后触发（见 applyWebviewStyle）。
    this.applyWebviewStyle();
    // #endif
  },

  methods: {
    // 让承载 H5 的原生 web-view 顶部避开状态栏、底部避开系统安全区。
    // 关键：web-view 由 v-if="ai_url" 渲染 —— 接口回来后才创建原生子窗；
    // 若只在 onReady 里取一次（那时子窗还不存在），setStyle 会被静默跳过，
    // web-view 就保持全屏铺满：H5 顶部被状态栏压住、底部被系统导航栏遮住。
    // 因此这里轮询等待子窗就绪（最多约 3s），就绪后设置一次即结束。
    // 注意：Vue3 已移除 this.$mp（旧写法 this.$mp.page 恒为 undefined → 静默跳过定位 →
    // web-view 全屏铺满盖住自定义标题栏），必须改用 getCurrentPages() 取页面实例。
    applyWebviewStyle(retry) {
      // #ifdef APP-PLUS
      const left = typeof retry === "number" ? retry : 30;
      try {
        const current = getCurrentWebview(this);
        const child = (current && current.children) ? current.children()[0] : null;
        if (child) {
          const sys = uni.getSystemInfoSync();
          child.setStyle({
            // 顶部让出「状态栏 + 标题栏」，标题栏才不会被原生 web-view 盖住
            top: (sys.statusBarHeight || 0) + AI_NAV_HEIGHT,
            bottom: getSafeAreaBottom(),
          });
          return;
        }
      } catch (e) { }
      if (left > 0) {
        setTimeout(() => this.applyWebviewStyle(left - 1), 100);
      }
      // #endif
    },

    getAIUrl() {
      if (this.aiRequested) return;
      this.aiRequested = true;
      // GET /yyuan/entry：Authorization 由 utils/net 自动附加；
      // paltform / Accept 按接口文档要求补充
      getRequest(aiEntry, null, {
        paltform: getPlatform(),
        Accept: 'json',
      }).then(res => {
        if (res.data.code == 0) {
          const d = res.data.data || {};
          const url = d.embed_url || ""; // H5 地址在 data.embed_url
          if (!url) {
            this.aiRequested = false;
            uni.showToast({ title: "AI 地址为空", icon: "none" });
            return;
          }
          // #ifdef APP-PLUS
          // 内核过旧兜底：第三方页面用了 ES2022 语法，旧内核在 web-view 里会直接白屏。
          // 这里不直接跳转，改为弹自定义弹窗让用户决定（可取消）；此时不渲染 web-view，
          // 所以弹窗不会被原生层盖住。
          // if (isWebviewTooOld()) {
          //   this.pendingUrl = url;
          //   this.showOldCoreTips = true;
          //   return;
          // }
          // #endif
          // #ifdef H5
          // H5 环境：web-view 在 H5 是用 iframe 实现的（地址栏不变、无法分享/正常回退），
          // 且外链站点可能限制被 iframe 嵌套，所以这里用新标签页打开：
          //  1) 保留当前应用页面 —— 用户切回原标签页时看到的还是 App，而不是一个空白页；
          //  2) 打开成功后自动退回来源页 —— 原标签页也不会停在过渡提示上；
          //  3) 被浏览器弹窗拦截（返回 null）时兜底整页跳转，用 replace 避免“后退”再回到本过渡页。
          const newWin = window.open(url, '_blank');
          if (newWin) {
            setTimeout(() => this.back(), 500);
          } else {
            window.location.replace(url);
          }
          return;
          // #endif
          // #ifndef H5
          // App / 小程序：交给模板里的 web-view 打开。
          // 注意：web-view 是原生组件，上避状态栏、下避系统安全区只能靠原生 setStyle，
          // 而它的原生子窗要等组件渲染后才创建，所以传完地址立即开始轮询等待（见 applyWebviewStyle）。
          this.ai_url = url;
          this.$nextTick(() => this.applyWebviewStyle());
          // #endif
        } else {
          this.aiRequested = false;
          uni.showToast({ title: res.data.msg || "获取AI地址失败", icon: "none" });
        }
      }).catch(() => {
        this.aiRequested = false;
        uni.showToast({ title: "获取AI地址失败", icon: "none" });
      });
    },

    // 内核过旧弹窗：确认 → 用系统浏览器打开，并关闭本页（避免从浏览器返回时停在空白页）
    onConfirmOpen() {
      const url = this.pendingUrl;
      this.showOldCoreTips = false;
      try {
        if (url) plus.runtime.openURL(url);
      } catch (e) { }
      setTimeout(() => uni.navigateBack(), 300);
    },
    // 内核过旧弹窗：取消 → 不跳转，返回上一页（本页此时无内容可看）
    onCancelOpen() {
      this.showOldCoreTips = false;
      uni.navigateBack();
    },

    // 返回：回到“进来前所在的那个 tab”（tabBar 页用 switchTab 切回）
    back() {
      const from = this.fromPage;
      if (from && TAB_PAGES.indexOf(from) > -1) {
        uni.switchTab({
          url: "/" + from,
          fail: () => {
            // 兜底：切回失败时回首页
            uni.reLaunch({ url: "/pages/home/home" });
          }
        });
        return;
      }
      // 不是从 tab 页进来的（例如从详情页进入）：退回上一页，栈底则回首页
      const pages = getCurrentPages();
      if (pages.length > 1) {
        uni.navigateBack();
      } else {
        uni.reLaunch({ url: "/pages/home/home" });
      }
    },
  }
};
</script>

<style lang="less" scoped>
/* 与 H5 顶部同色的深墨绿：状态栏 / 标题栏 / 页面底色统一使用，
   底部安全区让开后露出的也是同色，整体没有白色断层 */
@ai-bg: #091723;

.ai-wrap {
  width: 100%;
  height: 100vh;
  position: relative;
  overflow: hidden;
  background-color: @ai-bg;
}

web-view {
  width: 100%;
  height: 100%;
}

/* H5 过渡提示：新标签页打开期间显示，避免用户看到一个空白页 */
.ai-loading {
  position: absolute;
  left: 0;
  top: 0;
  right: 0;
  bottom: 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
}

.ai-loading-spinner {
  width: 56rpx;
  height: 56rpx;
  border: 4rpx solid rgba(255, 255, 255, 0.18);
  border-top-color: #F9A51D;
  border-radius: 50%;
  animation: ai-spin 0.8s linear infinite;
}

.ai-loading-text {
  margin-top: 28rpx;
  font-size: 28rpx;
  color: rgba(255, 255, 255, 0.75);
}

@keyframes ai-spin {
  to {
    transform: rotate(360deg);
  }
}

/* 标题栏：padding-top 由 JS 按状态栏高度设置，内容区固定 44px。
   用 fixed 定位有两个原因：
   1) web-view 在 DOM 里是块级占位（height:100%），会把标题栏挤出屏幕；
   2) 原生 web-view 子窗的顶部已被 setStyle 让到标题栏之下，此处只是把这块空位补上，
      并不会像原来的悬浮按钮那样压住 H5 内容。 */
.ai-nav {
  position: fixed;
  left: 0;
  right: 0;
  top: 0;
  z-index: 10;
  background-color: @ai-bg;
}

.ai-nav-bar {
  position: relative;
  height: 44px;
  /* 必须与 JS 里的 AI_NAV_HEIGHT 保持一致 */
  display: flex;
  align-items: center;
  justify-content: center;
}

/* 返回按钮：44x44 点击热区，保证可点性（图标本身 20px） */
.ai-nav-back {
  position: absolute;
  left: 0;
  top: 0;
  width: 44px;
  height: 44px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.ai-nav-back-icon {
  width: 20px;
  height: 20px;
}

.ai-nav-title {
  font-size: 17px;
  font-weight: 600;
  color: #ffffff;
  line-height: 1;
}

/* 内核过旧提示弹窗：自定义弹窗（替代 uni.showModal），支持取消不跳转 */
.ai-mask {
  position: fixed;
  left: 0;
  top: 0;
  right: 0;
  bottom: 0;
  padding: 0 60rpx;
  box-sizing: border-box;
  background: rgba(0, 0, 0, 0.45);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 10000;

  .ai-dialog {
    width: 100%;
    padding: 48rpx 40rpx 24rpx;
    box-sizing: border-box;
    background: #ffffff;
    border-radius: 24rpx;
    text-align: center;

    .ai-dialog-title {
      font-size: 32rpx;
      font-weight: 600;
      color: #333333;
      line-height: 1;
    }

    .ai-dialog-text {
      margin-top: 28rpx;
      font-size: 28rpx;
      color: #666666;
      line-height: 42rpx;
      text-align: left;
    }

    .ai-dialog-btns {
      margin-top: 40rpx;
      display: flex;
      align-items: center;

      .ai-dialog-btn {
        flex: 1;
        height: 80rpx;
        line-height: 80rpx;
        border-radius: 40rpx;
        font-size: 30rpx;
        color: #666666;
        background: #f5f5f5;

        &.primary {
          margin-left: 24rpx;
          color: #ffffff;
          background: #FF5500;
        }
      }
    }
  }
}
</style>
