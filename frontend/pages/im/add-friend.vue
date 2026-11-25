<template>
  <view class="page">
    <nav-bar title="添加朋友" background="#fff" @click-left="goBack" fixed>
      <template #left>
        <image src="/static/components/base-layout/back_black.png" class="leftImg" />
      </template>
    </nav-bar>
    <view class="search-row">
      <input
        class="search-input"
        v-model="keyword"
        placeholder="UID/手机号/邮箱号"
        confirm-type="search"
        @confirm="doSearch"
      />
      <text class="search-btn" @click="doSearch">搜索</text>
    </view>

    <scroll-view scroll-y class="body">
      <view v-if="loading" class="tip">搜索中…</view>
      <view v-else-if="results === null" class="tip">输入UID/手机号/邮箱号进行搜索</view>
      <view v-else-if="!results.length" class="tip">未找到用户</view>
      <view v-else>
        <view
          v-for="u in results"
          :key="u.user_id || u.friend_id"
          class="result card"
        >
          <image v-if="u.avatar_url" class="avatar" :src="u.avatar_url" mode="aspectFill" />
          <view v-else class="avatar avatar-fallback">{{ (u.nickname || '友').charAt(0).toUpperCase() }}</view>
          <view class="info">
            <text class="name">{{ u.nickname }}</text>
            <!-- <text class="sign">{{ u.signature || '这个人很懒，什么都没写' }}</text> -->
          </view>
          <button v-if="!u.is_friend" class="act-btn" @click="apply(u)">添加</button>
          <button v-else class="act-btn ghost" @click="toChat(u)">发消息</button>
        </view>
      </view>
    </scroll-view>

    <im-prompt
      :visible="promptCfg.show"
      :title="promptCfg.title"
      :placeholder="promptCfg.placeholder"
      :default-value="promptCfg.defaultValue"
      @confirm="onImPrompt"
      @cancel="closePrompt"
    />
  </view>
</template>

<script>
import * as friend from '@/utils/im/friend';
import { CONV_SINGLE } from '@/utils/im/constant';
import imPrompt from '@/components/im/im-prompt.vue';

export default {
  components: { imPrompt },
  data() {
    return {
      statusBarHeight: 20,
      keyword: '',
      loading: false,
      results: null,
      promptCfg: { show: false, title: '', placeholder: '', defaultValue: '', onConfirm: null },
    };
  },
  onLoad() {
    try {
      this.statusBarHeight = uni.getSystemInfoSync().statusBarHeight || 20;
    } catch (e) {}
  },
  methods: {
    goBack() {
      uni.navigateBack();
    },
    async doSearch() {
      const kw = (this.keyword || '').trim();
      if (!kw) return;
      this.loading = true;
      this.results = null;
      try {
        const raw = await friend.searchUser(kw);
        // 按接口返回原样展示全部好友结果；兼容接口以 {list:[...]} 包裹的情况
        this.results = Array.isArray(raw)
          ? raw
          : raw && Array.isArray(raw.list)
          ? raw.list
          : [];
      } catch (e) {
        this.results = [];
      }
      this.loading = false;
    },
    openPrompt(title, placeholder, defaultValue, onConfirm) {
      this.promptCfg = { show: true, title, placeholder, defaultValue, onConfirm };
    },
    closePrompt() {
      this.promptCfg.show = false;
    },
    // 代理：避免 @confirm 绑定到 null 触发 Vue 警告
    // 必须透传 im-prompt 的输入值，否则回调收到 undefined，附言会被丢失
    onImPrompt(value) {
      const fn = this.promptCfg.onConfirm;
      if (typeof fn === 'function') fn(value);
    },
    apply(u) {
      this.openPrompt('好友申请', '附言', '', async (value) => {
        this.closePrompt();
        try {
          await friend.sendRequest(u.user_id || u.friend_id, value || '');
          uni.showToast({ title: '已发送申请', icon: 'success' });
        } catch (e) {
          uni.showToast({ title: '发送失败', icon: 'none' });
        }
      });
    },
    toChat(u) {
      const id = u.user_id || u.friend_id;
      uni.navigateTo({
        url:
          '/pages/im/chat?convId=' +
          id +
          '&convType=' +
          CONV_SINGLE +
          '&targetId=' +
          id +
          '&title=' +
          encodeURIComponent(u.nickname) +
          '&avatar=' +
          encodeURIComponent(u.avatar || ''),
      });
    },
  },
};
</script>

<style scoped>
.page {
  display: flex;
  flex-direction: column;
  height: 100vh;
  background: #f5f5f5;
}
.nav {
  background: #ededed;
}
.nav-bar {
  height: 88rpx;
  display: flex;
  align-items: center;
  padding: 0 20rpx;
}
.back {
  font-size: 56rpx;
  width: 70rpx;
  color: #1a1a1a;
}
.title {
  flex: 1;
  text-align: center;
  font-size: 34rpx;
  font-weight: 600;
  color: #1a1a1a;
}
.placeholder {
  width: 70rpx;
}
.search-row {
  display: flex;
  align-items: center;
  padding: 14rpx 24rpx 20rpx;
  background: #fff;
}
.search-input {
  flex: 1;
  height: 72rpx;
  background: #f5f5f5;
  border-radius: 12rpx;
  padding: 0 24rpx;
  font-size: 28rpx;
}
.search-btn {
  margin-left: 20rpx;
  color: #FF5500;
  font-size: 30rpx;
}
.body {
  flex: 1;
  overflow: hidden;
}
.tip {
  text-align: center;
  color: #999999;
  font-size: 28rpx;
  padding: 120rpx 0;
}
.card {
  background: #fff;
  display: flex;
  align-items: center;
  padding: 28rpx 24rpx;
  position: relative;
}
/* 分割线与通讯录一致：不延伸到左侧头像，仅保留右侧 */
.card::after {
  content: '';
  position: absolute;
  left: 144rpx;
  right: 0;
  bottom: 0;
  height: 1rpx;
  background: #f5f5f5;
  transform: scaleY(0.5);
}
.avatar {
  width: 96rpx;
  height: 96rpx;
  border-radius: 14rpx;
  background: #eee;
}
.avatar-fallback {
  display: flex;
  align-items: center;
  justify-content: center;
  color: #fff;
  font-size: 40rpx;
  background: linear-gradient(135deg, #90efa3, #60c665);
}
.info {
  flex: 1;
  margin-left: 24rpx;
  display: flex;
  flex-direction: column;
}
.name {
  font-size: 32rpx;
  color: #333333;
  font-weight: 500;
}
.sign {
  font-size: 24rpx;
  color: #999999;
  margin-top: 8rpx;
}
.act-btn {
  background: #FF5500;
  color: #fff;
  font-size: 28rpx;
  padding: 0 36rpx;
  height: 64rpx;
  line-height: 64rpx;
  border-radius: 20rpx;
  margin: 0;
}
.act-btn.ghost {
  background: #fff;
  color: #FF5500;
  border: 1rpx solid #FF5500;
}
</style>
