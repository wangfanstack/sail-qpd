<template>
  <view class="kefu-wrap">
    <web-view :src="kf_url" :webview-styles="webviewStyles"></web-view>
    <!--#ifdef APP-PLUS -->
    <cover-view class="back-btn" :style="{top: statusBarHeight + 'px'}" @click="back">
      <cover-image src="/static/components/base-layout/back_black.png" class="back-icon" @click="back"></cover-image>
    </cover-view>
    <!--#endif -->
    <!--#ifdef H5 -->
    <view class="bottom-mask"></view>
    <!--#endif -->
  </view>
</template>

<script>
import { dnsLink } from "../../api/";
import { getRequest } from '@/utils/net'
import { withWebviewChild } from '@/utils/utils'

var wv;

export default {
  data() {
    return {
      kf_url: "",
      statusBarHeight: 0,
      webviewStyles: {
        progress: {
          color: '#F9A51D'
        }
      }
    }
  },

  onShow() {
    this.statusBarHeight = uni.getSystemInfoSync().statusBarHeight + 7;
    this.getKFUrl();
  },

  onReady() {
    // #ifdef APP-PLUS
    // 注意：Vue3 已移除 this.$mp（旧写法 this.$mp.page.$getAppWebview() 会直接抛异常），
    // 必须用 getCurrentPages() 取页面实例，否则 setStyle 不生效、web-view 全屏铺满，
    // H5 自带的头部就会顶进状态栏。取窗与子窗等待统一走 utils（见 withWebviewChild）。
    this.applyWebviewStyle();
    // #endif
  },

  methods: {
    // 让承载 H5 的原生 web-view 顶部避开状态栏。
    // web-view 是原生组件，子窗要等组件渲染后才创建，而 kf_url 又是接口异步返回的，
    // 所以固定延时 500ms 不可靠（接口慢时子窗还没建出来，setStyle 会被静默跳过），
    // 改为轮询等待子窗就绪（最多约 3s），就绪后设置一次即结束。
    applyWebviewStyle() {
      // #ifdef APP-PLUS
      withWebviewChild(this, (child) => {
        wv = child;
        try {
          child.setStyle({
            top: uni.getSystemInfoSync().statusBarHeight,
            bottom: -22,
          });
        } catch (e) { }
        this.injectCSS();
      });
      // #endif
    },

    getKFUrl() {
      let vuex_user = uni.getStorageSync('vuex_user');
      getRequest(dnsLink).then(res => {
        if (res.data.code == 0) {
          this.kf_url = res.data.data.kf53_url + "?u_cust_id=" + vuex_user.username + "&u_cust_name=" + vuex_user.mobile + "&hide_footer=1&hide_copyright=1";
          // #ifdef APP-PLUS
          // 拿到地址后 web-view 才渲染，这里补一次定位（子窗此刻才刚创建）
          this.$nextTick(() => this.applyWebviewStyle());
          // #endif
        } else {
          uni.showToast({
            title: res.data.msg,
            icon: "none"
          })
        }
      })
    },

    injectCSS() {
      if (!wv || this._cssInjected) return; // 只注入一次，避免重复插入 style 标签
      this._cssInjected = true;
      wv.evalJS(
        "var style = document.createElement('style'); style.innerHTML = '.footer,.copyright,[class*=footer],[class*=copyright],[class*=foot],[class*=copy],.bottom-bar,[class*=bottom-bar],[class*=kf-footer],[class*=kf-copyright],[class*=kf_footer],[class*=kf_copyright]{visibility:hidden!important;opacity:0!important;color:transparent!important}'; document.head.appendChild(style);"
      );
      wv.evalJS(
        "function hideByText(text) { var els = document.querySelectorAll('span,a,div,p'); els.forEach(function(el) { if (el.textContent && el.textContent.trim() === text) { el.style.visibility = 'hidden!important'; el.style.opacity = '0!important'; el.style.color = 'transparent!important'; } }); } hideByText('53KF 提供软件支持'); hideByText('客服软件由53快服提供'); hideByText('关于该账号');"
      );
    },

    back() {
      uni.navigateBack();
    },
  }
};
</script>

<style lang="less" scoped>
.kefu-wrap {
  width: 100%;
  height: 100vh;
  position: relative;
  overflow: hidden;
}

web-view {
  width: 100%;
  height: 100%;
}

.back-btn {
  position: fixed;
  top: 0;
  left: 20rpx;
  width: 60rpx;
  height: 60rpx;
  background-color: rgba(255, 255, 255, 0.95);
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 9999;
  box-shadow: 0 4rpx 12rpx rgba(0, 0, 0, 0.15);
}

.back-icon {
  width: 32rpx;
  height: 32rpx;
}

.bottom-mask {
  position: fixed;
  bottom: 0;
  left: 0;
  right: 0;
  height: 60rpx;
  background-color: #fff;
  z-index: 9999;
  pointer-events: none;
}
</style>