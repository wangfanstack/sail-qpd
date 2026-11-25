<template>
  <view class="page">
    <nav-bar title="邀请好友" background="#fff" @click-left="goBack" fixed>
      <template #left>
        <image src="/static/components/base-layout/back_black.png" class="leftImg" />
      </template>
    </nav-bar>

    <view class="hint">选择好友邀请进群（{{ selCount }}）</view>

    <scroll-view scroll-y class="body">
      <view v-if="!friends.length" class="tip">暂无好友</view>
      <view
        v-for="f in friends"
        :key="f.friend_id"
        class="pick-item"
        @click="toggle(f)"
      >
        <view class="check" :class="{ checked: isSel(f) }">
          <text v-if="isSel(f)" class="tick">✓</text>
        </view>
        <view class="avatar-box">
          <image v-if="f.avatar" class="avatar" :src="f.avatar" mode="aspectFill" />
          <view v-else class="avatar avatar-fallback">{{ (f.remark || f.nickname || '友').charAt(0).toUpperCase() }}</view>
        </view>
        <text class="name">{{ f.remark || f.nickname }}</text>
      </view>
    </scroll-view>

    <view class="footer">
      <button class="done" :disabled="selCount === 0" @click="onInvite">完成（{{ selCount }}）</button>
    </view>
  </view>
</template>

<script>
import * as friend from '@/utils/im/friend';
import * as group from '@/utils/im/group';
import { toastApiError } from '@/utils/im/error';

export default {
  data() {
    return {
      groupId: '',
      friends: [],
      selected: [],
    };
  },
  computed: {
    selCount() {
      return this.selected.length;
    },
  },
  onLoad(opt) {
    this.groupId = (opt && opt.groupId) || '';
    this.load();
  },
  methods: {
    goBack() {
      uni.navigateBack();
    },
    async load() {
      uni.showLoading({ title: '加载中' });
      try {
        const list = await friend.fetchFriends();
        let memberIds = [];
        try {
          const members = await group.fetchGroupMembers(this.groupId);
          memberIds = (members || []).map((m) => m.user_id);
        } catch (e) {}
        this.friends = (list || []).filter((f) => memberIds.indexOf(f.friend_id) < 0);
      } catch (e) {
        this.friends = [];
      } finally {
        uni.hideLoading();
      }
    },
    isSel(f) {
      return this.selected.some((s) => s.friend_id === f.friend_id);
    },
    toggle(f) {
      const i = this.selected.findIndex((s) => s.friend_id === f.friend_id);
      if (i >= 0) this.selected.splice(i, 1);
      else this.selected.push(f);
    },
    async onInvite() {
      if (!this.selCount) return;
      const userIds = this.selected.map((s) => s.friend_id);
      uni.showLoading({ title: '邀请中' });
      try {
        await group.invite(this.groupId, userIds);
        uni.hideLoading();
        uni.showToast({ title: '已发送邀请', icon: 'success' });
        setTimeout(() => uni.navigateBack(), 600);
      } catch (e) {
        uni.hideLoading();
        toastApiError(e, '邀请失败');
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
.hint {
  padding: 16rpx 30rpx;
  font-size: 26rpx;
  color: #999999;
  background: #f5f5f5;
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
.pick-item {
  display: flex;
  align-items: center;
  padding: 20rpx 30rpx;
  background: #fff;
  position: relative;
}
/* 分割线与通讯录一致：不延伸到左侧头像，仅保留右侧 */
.pick-item::after {
  content: '';
  position: absolute;
  left: 206rpx;
  right: 0;
  bottom: 0;
  height: 1rpx;
  background: #f5f5f5;
  transform: scaleY(0.5);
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
.avatar-box {
  position: relative;
  width: 88rpx;
  height: 88rpx;
  margin-right: 24rpx;
}
.avatar {
  width: 88rpx;
  height: 88rpx;
  border-radius: 14rpx;
}
.avatar-fallback {
  display: flex;
  align-items: center;
  justify-content: center;
  background: linear-gradient(135deg, #90efa3, #60c665);
  color: #fff;
  font-size: 36rpx;
  font-weight: 600;
}
.name {
  font-size: 30rpx;
  color: #333;
}
.footer {
  padding: 16rpx 30rpx;
  background: #fff;
}
.done {
  background: #FF5500;
  color: #fff;
  font-size: 32rpx;
  border-radius: 20rpx;
}
.done[disabled] {
  background: #ffd9c2;
}
</style>
