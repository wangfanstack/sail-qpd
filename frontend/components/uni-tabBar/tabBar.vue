<template>
  <view class="tabBar-wrap">
    <!-- 左侧：圆康AI 入口（独立圆形按钮 + 下方文字，整体略高于右侧胶囊） -->
    <view class="ai-entry" @click="goAI">
      <view class="ai-icon-wrap">
        <!-- 圆圆形象头像（由设计稿人像裁切 + 浅色圆底，见 static/ai/ai-tab.png） -->
        <image class="ai-icon" src="/static/ai/ai-tab.png" mode="aspectFit" />
      </view>
      <text class="ai-text" :class="{ selected: currentPage === '/pages/ai/index' }">圆圆AI</text>
    </view>
    <!-- 右侧：胶囊式主导航（商城 / 学苑 / 商信 / 我的；购物车已移到商城首页右上角） -->
    <view class="tab-capsule">
      <view v-for="(item, index) in visibleTabs" :key="item.pagePath" class="tabbar_item jt-ct" @click="navTo(item)">
        <view class="ag-ct jt-ct icon-wrap" :class="{ 'icon-wrap--selected': item.pagePath === currentPage }">
          <image v-if="item.pagePath == currentPage" :src="item.selectedIconPath" />
          <image v-else :src="item.iconPath" />
          <view v-if="item.pagePath === '/pages/im/index' && bottomBadge > 0" class="im-badge">{{ bottomBadge > 99 ?
            '99+' : bottomBadge }}</view>
        </view>
        <view class="nav-tx" :class="{ selected: item.pagePath == currentPage }">{{ item.text }}</view>
      </view>
    </view>
  </view>
</template>

<script>
import { getUserInfo } from '../../api/';
import imToken from '../../utils/im/token';

export default {
  props: {
    currentPage: {
      type: String,
      default: "index"
    }
  },
  data() {
    return {
      tabBar: [
        {
          pagePath: "/pages/home/home",
          iconPath: "/static/tabbar/icon1.png",
          selectedIconPath: "/static/tabbar/icon1_selected.png",
          text: "商城"
        },
        {
          pagePath: "/pages/course/index",
          iconPath: "/static/tabbar/kecheng.svg",
          selectedIconPath: "/static/tabbar/kecheng_selected.svg",
          text: "学苑"
        },
        {
          pagePath: "/pages/im/index",
          iconPath: "/static/tabbar/icon5.svg",
          selectedIconPath: "/static/tabbar/icon5_selected.svg",
          text: "商信"
        },
        {
          pagePath: "/pages/my/my",
          iconPath: "/static/tabbar/icon4.svg",
          selectedIconPath: "/static/tabbar/icon4_selected.svg",
          text: "我的"
        }
      ]
    };
  },
  created() {
    // 隐藏原生 tabBar（导航由本组件自绘悬浮胶囊实现）。
    // 组件也会用在非原生 tab 页（如 pages/mall/shopCar/shopCar），那些页没有原生栏可藏，
    // uni 会回调 fail（"not TabBar page"）—— 静默忽略，避免未捕获的 Promise 报错。
    uni.hideTabBar({ fail: () => { } });
  },
  computed: {
    // 是否具备 IM（商信）访问权限：仅当登录用户 im_status === 1 时显示导航
    imEnabled() {
      try {
        return this.$store.getters.imEnabled;
      } catch (e) {
        return false;
      }
    },
    // 底部导航列表：无 IM 权限时移除商信，仅保留其余 4 个导航
    visibleTabs() {
      return this.imEnabled
        ? this.tabBar
        : this.tabBar.filter((t) => t.pagePath !== '/pages/im/index');
    },
    totalUnread() {
      try {
        return this.$store.getters['im/totalUnread'] || 0;
      } catch (e) {
        return 0;
      }
    },
    bottomBadge() {
      try {
        return this.$store.getters['im/bottomBadge'] || 0;
      } catch (e) {
        return 0;
      }
    }
  },
  methods: {
    // 圆圆AI：跳到 AI 首页（pages/ai/index.vue，自研 AI 助手页；
    // 旧版 H5 全屏页 pages/ai/ai.vue 仍保留，可按需改回）
    goAI() {
      const pages = getCurrentPages();
      const cur = pages.length ? pages[pages.length - 1].route : "";
      if (cur === "pages/ai/index") return; // 已在本页，避免重复切换
      // AI 页已注册为 tabBar 页：用 switchTab 进入，复用已缓存的页面实例，
      // 不会像 navigateTo 那样每次新建页面（APP 上会整屏重新渲染/闪一下）。
      // 登录态校验交由 AI 页自身处理（未登录时页内跳登录，登录后 navigateBack 回到 AI）。
      uni.switchTab({ url: "/pages/ai/index" });
    },
    login() {
      uni.navigateTo({
        url: "/pages/login/login"
      });
    },
    navTo(item) {
      if (!item.pagePath) return uni.showToast({
        title: "功能开发中",
        icon: "none",
      })
      // 我的：未登录拦截
      if (item.pagePath == "/pages/my/my") {
        const token = uni.getStorageSync("token");
        if (!token || token === "") {
          this.login();
          return;
        }
      }
      // 商信 IM：必须已登录（商城 token + IM token）方可进入，否则跳转登录
      if (item.pagePath === "/pages/im/index") {
        if (!this.imEnabled) return; // 无 IM 权限，禁止进入
        if (!uni.getStorageSync("token")) {
          this.login();
          return;
        }
        // 确保 IM token 就绪（无/过期则用商城登录态换取；失败说明会话已失效，需重新登录）
        imToken.ensureToken()
          .then(() => {
            if (item.pagePath !== this.currentPage) {
              uni.switchTab({ url: item.pagePath });
            } else if (this.$parent && typeof this.$parent.toTop === 'function') {
              this.$parent.toTop();
            }
          })
          .catch(() => {
            this.login();
          });
        return;
      }
      if (item.pagePath !== this.currentPage) {
        uni.switchTab({
          url: item.pagePath
        });
      } else if (this.$parent && typeof this.$parent.toTop === 'function') {
        this.$parent.toTop();
      }
    },
  }
};
</script>

<style lang="less" scoped>
@import "../../styles/util.less";

// 底部导航：悬浮胶囊式（左「圆康AI」入口 + 右胶囊导航）
.tabBar-wrap {
  position: fixed;
  left: 0;
  right: 0;
  bottom: 0;
  z-index: 999;
  display: flex;
  align-items: flex-end;
  // padding: 0 24rpx 16rpx;
  padding-bottom: calc(16rpx + constant(safe-area-inset-bottom));
  padding-bottom: calc(16rpx + env(safe-area-inset-bottom));
  box-sizing: border-box;
  // 容器本身不拦截点击（只有两个子块可点），避免遮挡页面内容
  pointer-events: none;

  // 底部渐变遮罩（下实上虚）：
  // tabBar 是“悬浮胶囊”，胶囊之间的缝隙与圆角边缘会让滚到底部的页面内容直接透出来，显得杂乱。
  // 这里加一层“底部实色 → 顶部透明”的渐变，让内容滚到这一带时自然淡出，而不是硬穿过去。
  // 纯装饰层：不拦截点击（继承容器的 pointer-events: none），且位于两个胶囊块之下。
  &::before {
    content: "";
    position: absolute;
    left: 0;
    right: 0;
    bottom: 0;
    // 底部约一半高度保持纯色（盖住胶囊与安全区），其余向上渐隐，形成过渡带
    height: 140rpx;
    background: linear-gradient(to top,
        #ffffff 0%,
        #ffffff 50%,
        rgba(255, 255, 255, 0) 100%);
    pointer-events: none;
    z-index: 0;
  }

  // 左侧 AI 入口：与右侧胶囊同款造型（左边贴边、右边半圆），图标允许向上高出容器
  .ai-entry {
    pointer-events: auto;
    position: relative;
    z-index: 2;
    flex-shrink: 0;
    width: 140rpx;
    height: 120rpx;
    background: #ffffff;
    border-radius: 0 60rpx 60rpx 0; // 左边贴边、右边半圆
    display: flex;
    align-items: flex-end;
    justify-content: center;
    padding-bottom: 20rpx;
    box-sizing: border-box;
    margin-right: 22rpx; // 与右侧胶囊之间的间隙
    box-shadow: 0 8rpx 24rpx rgba(0, 0, 0, 0.10);

    // 图标用绝对定位向上凸出容器；容器不设 overflow:hidden，允许高出外边
    .ai-icon-wrap {
      position: absolute;
      left: 50%;
      top: -22rpx;
      transform: translateX(-50%);
      width: 88rpx;
      height: 88rpx;
      display: flex;
      align-items: center;
      justify-content: center;

      .ai-icon {
        width: 88rpx;
        height: 88rpx;
      }
    }

    .ai-text {
      font-size: 24rpx;
      line-height: 1;
      color: #333333;

      // 处于 AI 页（选中态）时文字用主色，与右侧胶囊导航的选中样式一致
      &.selected {
        color: @mainColor;
        font-weight: 600;
      }
    }
  }

  // 右侧胶囊导航
  .tab-capsule {
    pointer-events: auto;
    // 必须盖在渐变遮罩（::before，z-index: 0）之上，否则胶囊里的图标/文字会被渐变冲淡
    position: relative;
    z-index: 2;
    flex: 1;
    min-width: 0;
    height: 120rpx;
    padding: 0 10rpx;
    box-sizing: border-box;
    background: #ffffff;
    border-radius: 60rpx 0 0 60rpx;
    display: flex;
    flex-direction: row;
    align-items: center;
    box-shadow: 0 8rpx 24rpx rgba(0, 0, 0, 0.10);

    .tabbar_item {
      flex: 1;
      display: flex;
      flex-direction: column;
      justify-content: center;
      align-items: center;

      image {
        width: 52rpx;
        height: 52rpx;
      }

      .icon-wrap {
        position: relative;
      }

      .im-badge {
        position: absolute;
        top: -10rpx;
        right: -18rpx;
        min-width: 30rpx;
        height: 30rpx;
        border-radius: 50%;
        background: #fa5151;
        color: #fff;
        font-size: 20rpx;
        line-height: 30rpx;
        text-align: center;
        box-shadow: 0 0 0 2rpx #fff;
      }

      .nav-tx {
        margin-top: 8rpx;
        font-size: 24rpx;
        line-height: 1;
        color: #666666;

        &.selected {
          color: @mainColor;
          font-weight: 600;
        }
      }
    }
  }
}
</style>
