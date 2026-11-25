<template>
  <view class="page">
    <nav-bar title="转发到" background="#fff" @click-left="goBack" fixed>
      <template #left>
        <image src="/static/components/base-layout/back_black.png" class="leftImg" />
      </template>
    </nav-bar>

    <scroll-view scroll-y class="body">
      <view v-if="!convs.length" class="tip">暂无可转发的会话</view>
      <view v-for="c in convs" :key="c.conv_id" class="row" @click="toggle(c)">
        <view class="check" :class="{ checked: isSel(c) }">
          <text v-if="isSel(c)" class="tick">✓</text>
        </view>
        <image v-if="c.avatar" class="avatar" :src="c.avatar" mode="aspectFill" />
        <view v-else class="avatar avatar-fallback">{{ (c.title || '友').substring(0, 1) }}</view>
        <view class="info">
          <text class="name">{{ c.title }}</text>
        </view>
      </view>
    </scroll-view>

    <view class="footer">
      <button class="send" :disabled="selCount === 0" @click="onConfirm">发送（{{ selCount }}）</button>
    </view>
  </view>
</template>

<script>
import { mapState } from 'vuex';

export default {
  data() {
    return {
      statusBarHeight: 20,
      msg: null,
      convs: [],
      selected: [],
    };
  },
  computed: {
    ...mapState('im', ['conversations']),
    selCount() {
      return this.selected.length;
    },
  },
  onLoad() {
    try {
      this.statusBarHeight = uni.getSystemInfoSync().statusBarHeight || 20;
    } catch (e) { }
    this.convs = this.conversations || [];
    const ch = this.getOpenerEventChannel && this.getOpenerEventChannel();
    if (ch && ch.on) {
      ch.on('forwardMsg', (m) => {
        this.msg = m;
      });
    }
  },
  onShow() {
    this.$store.dispatch('im/fetchConversations').then(() => {
      this.convs = this.$store.state.im.conversations || [];
    });
  },
  methods: {
    goBack() {
      uni.navigateBack();
    },
    isSel(c) {
      return this.selected.some((s) => s.conv_id === c.conv_id);
    },
    toggle(c) {
      const i = this.selected.findIndex((s) => s.conv_id === c.conv_id);
      if (i >= 0) this.selected.splice(i, 1);
      else this.selected.push(c);
    },
    async onConfirm() {
      if (!this.msg || !this.selCount) return;
      // 群聊转发需使用真实群 id（grp_xxx）作为发送目标，而非服务端会话 id（conv_xxx）。
      // 若 target_id 缺失，传 undefined 让 forwardMessage 内部按 convType 推导，避免把会话 id 错当作用户 id/群 id。
      const targets = this.selected.map((c) => ({ convId: c.conv_id, convType: c.conv_type, sendId: c.target_id || undefined }));
      uni.showLoading({ title: '转发中' });
      try {
        await this.$store.dispatch('im/forwardMessage', { targets, original: this.msg });
        uni.hideLoading();
        uni.showToast({ title: '已转发', icon: 'success' });
        setTimeout(() => uni.navigateBack(), 600);
      } catch (e) {
        uni.hideLoading();
        uni.showToast({ title: '转发失败', icon: 'none' });
      }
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

.row {
  display: flex;
  align-items: center;
  padding: 22rpx 30rpx;
  background: #fff;
  border-bottom: 1rpx solid #f5f5f5;
}

.check {
  width: 40rpx;
  height: 40rpx;
  border-radius: 50%;
  border: 2rpx solid #ccc;
  margin-right: 24rpx;
  display: flex;
  align-items: center;
  justify-content: center;
}

.check.checked {
  background: #FF5500;
  border-color: #FF5500;
}

.tick {
  color: #fff;
  font-size: 26rpx;
}

.avatar {
  width: 84rpx;
  height: 84rpx;
  border-radius: 12rpx;
  background: #eee;
  margin-right: 20rpx;
}

.avatar-fallback {
  display: flex;
  align-items: center;
  justify-content: center;
  background: linear-gradient(135deg, #90efa3, #60c665);
  color: #fff;
  font-size: 34rpx;
  font-weight: 600;
}

.info {
  flex: 1;
  display: flex;
  flex-direction: column;
  overflow: hidden;
}

.name {
  font-size: 30rpx;
  color: #333333;
}

.preview {
  font-size: 24rpx;
  color: #999999;
  margin-top: 6rpx;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.footer {
  padding: 16rpx 30rpx;
  background: #fff;
}

.send {
  background: #FF5500;
  color: #fff;
  font-size: 32rpx;
  border-radius: 20rpx;
}

.send[disabled] {
  background: #ddd;
  color: #fff;
}
</style>
