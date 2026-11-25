<template>
  <view class="page">
    <nav-bar title="新的朋友" background="#fff" @click-left="goBack" fixed>
      <template #left>
        <image src="/static/components/base-layout/back_black.png" class="leftImg" />
      </template>
    </nav-bar>

    <scroll-view scroll-y class="body">
      <view v-if="!list.length" class="tip">暂无好友申请</view>
      <view v-for="a in list" :key="a.id" class="apply card">
        <view class="avatar-box">
          <image v-if="info(a).avatar" class="avatar" :src="info(a).avatar" mode="aspectFill" />
          <view v-else class="avatar avatar-fallback">{{ (info(a).name || '友').charAt(0).toUpperCase() }}</view>
        </view>
        <view class="info">
          <text class="name">{{ info(a).name }}</text>
          <text class="msg">{{ info(a).msg }}</text>
        </view>
        <view class="ops">
          <button class="op reject" @click="handle(a, 'reject')">拒绝</button>
          <button class="op accept" @click="handle(a, 'accept')">接受</button>
        </view>
      </view>
    </scroll-view>
  </view>
</template>

<script>
import * as friend from '@/utils/im/friend';
import { toastApiError } from '@/utils/im/error';
import messageJs from '@/utils/im/message';
import { CONV_SINGLE } from '@/utils/im/constant';

export default {
  data() {
    return {
      statusBarHeight: 20,
      list: [],
    };
  },
  onLoad() {
    try {
      this.statusBarHeight = uni.getSystemInfoSync().statusBarHeight || 20;
    } catch (e) {}
  },
  onShow() {
    this.load();
  },
  methods: {
    goBack() {
      uni.navigateBack();
    },
    async load() {
      try {
        // 通过 store 统一拉取：既填充本页 list，又同步 pendingApplyCount 角标，避免重复请求同一接口
        await this.$store.dispatch('im/fetchPending');
        this.list = this.$store.state.im.pending || [];
      } catch (e) {
        this.list = [];
      }
    },
    async handle(a, action) {
      const id = a.request_id;
      try {
        if (action === 'accept') {
          const pid = messageJs.stripUidPrefix(a.from_user_id || a.user_id || '');
          const name = a.from_nickname || a.nickname || '';
          const avatar = a.from_avatar_url || a.avatar || '';
          // 先调服务端同意接口：accept 事务内完成双向好友落库 + 预建单聊会话 + 双端推送 friend_accepted（含 conversation_id）。
          // 接口失败会抛异常走到 catch，不会注入会话/跳转。
          await friend.accept(id);
          // 成功后本地同步注入该会话（含 1 条未读），随后凭返回的会话 id 直接跳转到会话界面。
          const convId = await this.$store.dispatch('im/onFriendAccepted', {
            payload: { user_id: pid, nickname: name, avatar_url: avatar },
            content: `你和 ${name || pid} 已成为好友`,
          });
          uni.showToast({ title: '已添加', icon: 'none' });
          this.load();
          const cid = convId || pid;
          setTimeout(() => {
            uni.navigateTo({
              url:
                '/pages/im/chat?convId=' +
                encodeURIComponent(cid) +
                '&convType=' +
                CONV_SINGLE +
                '&targetId=' +
                encodeURIComponent(pid) +
                '&title=' +
                encodeURIComponent(name) +
                '&avatar=' +
                encodeURIComponent(avatar),
            });
          }, 400);
        } else {
          await friend.reject(id);
          uni.showToast({ title: '已拒绝', icon: 'none' });
          this.load();
        }
      } catch (e) {
        toastApiError(e, '操作失败');
      }
    },
    info(a) {
      return {
        avatar: a.from_avatar_url || a.avatar || '',
        name: a.from_nickname || a.nickname || a.name || '用户',
        msg: a.apply_msg || a.reason || a.message || '请求添加你为好友',
      };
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
.apply {
  background: #fff;
  margin: 2rpx 0;
  display: flex;
  align-items: center;
  padding: 24rpx;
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
.info {
  flex: 1;
  min-width: 0;
  display: flex;
  flex-direction: column;
}
.name {
  font-size: 30rpx;
  color: #333333;
}
.msg {
  font-size: 24rpx;
  color: #999999;
  margin-top: 6rpx;
  line-height: 34rpx;
  word-break: break-all;
  overflow: hidden;
  text-overflow: ellipsis;
  display: -webkit-box;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  line-clamp: 2;
}
.ops {
  display: flex;
}
.op {
  font-size: 26rpx;
  padding: 0 24rpx;
  height: 56rpx;
  line-height: 56rpx;
  border-radius: 20rpx;
  margin-left: 16rpx;
}
.op.accept {
  background: #FF5500;
  color: #fff;
}
.op.reject {
  background: #f0f0f0;
  color: #999999;
}
</style>
