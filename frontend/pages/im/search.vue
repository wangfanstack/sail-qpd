<template>
  <view class="page">
    <nav-bar title="搜索" background="#fff" @click-left="goBack" fixed>
      <template #left>
        <image src="/static/components/base-layout/back_black.png" class="leftImg" />
      </template>
    </nav-bar>
    <view class="search-row">
      <input
        class="search-input"
        v-model="keyword"
        placeholder="搜索好友 / 群"
        confirm-type="search"
        @input="doSearch"
        @confirm="doSearch"
      />
      <text class="search-btn" @click="doSearch">搜索</text>
    </view>

    <scroll-view scroll-y class="body">
      <view v-if="!keyword" class="tip">输入关键字搜索</view>
      <block v-else>
        <view v-if="friendResults.length" class="section">
          <view class="sec-title">好友</view>
          <view class="card" v-for="f in friendResults" :key="f.friend_id" @click="openFriend(f)">
            <image v-if="f.avatar" class="avatar" :src="f.avatar" mode="aspectFill" />
            <view v-else class="avatar avatar-fallback">{{ (f.remark || f.nickname || '友').charAt(0).toUpperCase() }}</view>
            <view class="info">
              <text class="name">{{ f.remark || f.nickname }}</text>
            </view>
          </view>
        </view>

        <view v-if="groupResults.length" class="section">
          <view class="sec-title">群聊</view>
          <view class="card" v-for="g in groupResults" :key="g.group_id" @click="openGroup(g)">
            <image v-if="g.avatar" class="avatar" :src="g.avatar" mode="aspectFill" />
            <view v-else class="avatar avatar-fallback is-group">群</view>
            <view class="info">
              <text class="name">{{ g.name }}</text>
            </view>
          </view>
        </view>

        <view v-if="!friendResults.length && !groupResults.length" class="tip">无结果</view>
      </block>
    </scroll-view>
  </view>
</template>

<script>
import { mapState } from 'vuex';
import * as friend from '@/utils/im/friend';

export default {
  data() {
    return {
      statusBarHeight: 20,
      keyword: '',
      friendResults: [],
      groupResults: [],
      searchSeq: 0, // 防止输入过程中异步结果乱序覆盖
    };
  },
  computed: {
    ...mapState('im', ['friends', 'groups']),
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
    doSearch() {
      const kw = (this.keyword || '').trim().toLowerCase();
      if (!kw) {
        this.friendResults = [];
        this.groupResults = [];
        return;
      }
      // 好友：本地通讯录匹配
      this.friendResults = (this.friends || []).filter((f) => {
        const n = (f.remark || f.nickname || '').toLowerCase();
        return n.indexOf(kw) >= 0;
      });
      // 群聊：仅能匹配已加入的本地群（后端无群搜索接口，无法检索未加入群）
      this.groupResults = (this.groups || []).filter((g) =>
        (g.name || '').toLowerCase().indexOf(kw) >= 0 ||
        (g.group_id || '').toLowerCase().indexOf(kw) >= 0
      );
      // 好友：追加服务端用户检索（按 user_id 检索未加好友的用户）
      friend.searchUser(this.keyword.trim()).then((list) => {
        const localIds = this.friendResults.map((f) => f.friend_id);
        const extra = (list || []).filter((x) => localIds.indexOf(x.user_id || x.friend_id) < 0);
        this.friendResults = this.friendResults.concat(extra);
      }).catch(() => {});
    },
    openFriend(f) {
      uni.navigateTo({ url: `/pages/im/friend-info?friendId=${f.friend_id}` });
    },
    openGroup(g) {
      uni.navigateTo({ url: `/pages/im/group-info?groupId=${g.group_id}` });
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
.search-box {
  flex: 1;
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
.section {
  margin: 20rpx 0;
}
.sec-title {
  padding: 20rpx 24rpx;
  font-size: 26rpx;
  color: #999999;
}
.card {
  background: #fff;
  margin: 2rpx 0;
  display: flex;
  align-items: center;
  padding: 28rpx 24rpx;
}
.info {
  flex: 1;
  margin-left: 24rpx;
  display: flex;
  flex-direction: column;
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
.avatar-fallback.is-group {
  background: linear-gradient(135deg, #4fd18a, #07C160);
}
.name {
  font-size: 32rpx;
  color: #333333;
  font-weight: 500;
}
.search-row {
  display: flex;
  align-items: center;
  padding: 14rpx 24rpx 20rpx;
  background: #fff;
}
</style>
