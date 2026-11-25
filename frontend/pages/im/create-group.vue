<template>
  <view class="page">
    <nav-bar title="发起群聊" background="#fff" @click-left="goBack" fixed>
      <template #left>
        <image src="/static/components/base-layout/back_black.png" class="leftImg" />
      </template>
    </nav-bar>
    <!-- 群资料设置 -->
    <view class="profile">
      <view class="field">
        <text class="label">群头像</text>
        <view class="avatar-box" @click="pickAvatar">
          <image v-if="avatar" class="g-avatar" :src="avatar" mode="aspectFill" />
          <view v-else class="g-avatar placeholder-ico">
            <text class="cam">＋</text>
          </view>
          <text class="avatar-tip">选填</text>
        </view>
      </view>
      <view class="field">
        <text class="label">群名称</text>
        <input class="name-input" v-model="groupName" placeholder="请输入群聊名称" maxlength="30" />
      </view>
    </view>

    <view class="hint">
      选择好友组建群聊（{{ selCount }}）
      <text v-if="selCount > 0 && selCount < 2" class="hint-min">群成员需大于 2 人，仅选 1 人将直接发起单聊</text>
    </view>

    <scroll-view scroll-y class="body">
      <view v-if="!friends.length" class="tip">暂无好友，先去添加吧</view>
      <view v-for="f in friends" :key="f.friend_id" class="pick-item" @click="toggle(f)">
        <view class="check" :class="{ checked: isSel(f) }">
          <text v-if="isSel(f)" class="tick">✓</text>
        </view>
        <image v-if="f.avatar" class="avatar" :src="f.avatar" mode="aspectFill" />
        <view v-else class="avatar avatar-fallback">{{ (f.remark || f.nickname || '友').charAt(0).toUpperCase() }}</view>
        <text class="name">{{ f.remark || f.nickname }}</text>
      </view>
    </scroll-view>

    <view class="footer">
      <button class="done" :disabled="btnDisabled" @click="onCreate">
        {{ selCount === 1 ? '发起聊天' : '完成（' + selCount + '）' }}
      </button>
    </view>
  </view>
</template>

<script>
import * as friend from '@/utils/im/friend';
import * as group from '@/utils/im/group';
import { uploadMedia } from '@/utils/im/upload';
import { CONV_SINGLE, CONV_GROUP } from '@/utils/im/constant';


export default {
  data() {
    return {
      statusBarHeight: 20,
      friends: [],
      selected: [],
      groupName: '',
      avatar: '',
      uploading: false,
    };
  },
  computed: {
    selCount() {
      return this.selected.length;
    },
    // 建群至少 3 人（选择 2 人及以上）；仅选 1 人时无需群名称，直接发起单聊
    btnDisabled() {
      if (!this.selCount) return true;
      if (this.selCount === 1) return false;
      return !this.groupName.trim();
    },
  },
  onLoad() {
    try {
      this.statusBarHeight = uni.getSystemInfoSync().statusBarHeight || 20;
    } catch (e) { }
    this.load();
  },
  methods: {
    goBack() {
      uni.navigateBack();
    },
    async load() {
      try {
        this.friends = await friend.fetchFriends();
      } catch (e) {
        this.friends = [];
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
    pickAvatar() {
      uni.chooseImage({
        count: 1,
        sizeType: ['compressed'],
        success: (res) => {
          const filePath = res.tempFilePaths && res.tempFilePaths[0];
          if (!filePath) return;
          // 复用商城裁剪组件：先裁剪再上传，与商城头像上传方式一致
          uni.navigateTo({
            url: `/pages/tool/crop?path=${encodeURIComponent(filePath)}`,
            success: (nav) => {
              nav.eventChannel.on('cropped', ({ tempFilePath }) => {
                this.uploadAvatar(tempFilePath);
              });
            },
          });
        },
      });
    },
    // 上传群头像（走 IM 自有 OSS 凭证区域，与聊天媒体上传一致）
    uploadAvatar(tempFilePath) {
      this.uploading = true;
      uni.showLoading({ title: '上传中' });
      uploadMedia(tempFilePath)
        .then((r) => {
          this.avatar = r.url;
        })
        .catch(() => {
          uni.showToast({ title: '头像上传失败', icon: 'none' });
        })
        .finally(() => {
          this.uploading = false;
          uni.hideLoading();
        });
    },
    async onCreate() {
      if (!this.selCount) return;
      // 群成员必须大于 2 人：仅选 1 人时不建群，直接跳转到与该好友的单聊会话
      if (this.selCount === 1) {
        const f = this.selected[0];
        if (!f) return;
        const id = f.user_id || f.friend_id;
        uni.navigateTo({
          url:
            '/pages/im/chat?convId=' +
            id +
            '&convType=' +
            CONV_SINGLE +
            '&targetId=' +
            id +
            '&title=' +
            encodeURIComponent(f.remark || f.nickname || '') +
            '&avatar=' +
            encodeURIComponent(f.avatar || ''),
        });
        return;
      }
      const name = this.groupName.trim();
      if (!name) {
        uni.showToast({ title: '请输入群聊名称', icon: 'none' });
        return;
      }
      if (this.uploading) {
        uni.showToast({ title: '头像上传中，请稍候', icon: 'none' });
        return;
      }
      const members = this.selected.map((s) => s.friend_id);
      uni.showLoading({ title: '创建中' });
      try {
        const res = await group.createGroup(name, members, this.avatar);
        uni.hideLoading();
        const gid = res && (res.group_id || res.id);
        const title = res && (res.group_name || res.name);
        if (gid) {
          uni.redirectTo({ url: `/pages/im/chat?convType=${CONV_GROUP}&groupId=${gid}&title=${encodeURIComponent(title || '')}` });
        } else {
          uni.navigateBack();
        }
      } catch (e) {
        uni.hideLoading();
        toastApiError(e, '创建失败');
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

.profile {
  background: #fff;
  padding: 8rpx 30rpx;
}

.field {
  display: flex;
  flex-direction: row;
  align-items: center;
  padding: 16rpx 0;
  border-bottom: 1rpx solid #f5f5f5;
}

.label {
  width: 150rpx;
  flex-shrink: 0;
  font-size: 30rpx;
  color: #333333;
}

.avatar-box {
  flex: 1;
  display: flex;
  flex-direction: row;
  align-items: center;
}

.g-avatar {
  width: 100rpx;
  height: 100rpx;
  border-radius: 16rpx;
  background: #f0f0f0;
}

.placeholder-ico {
  display: flex;
  align-items: center;
  justify-content: center;
  border: 2rpx dashed #ccc;
  background: #fafafa;
  box-sizing: border-box;
}

.cam {
  font-size: 56rpx;
  color: #999999;
  line-height: 1;
}

.avatar-tip {
  font-size: 22rpx;
  color: #999999;
  margin-left: 16rpx;
}

.name-input {
  flex: 1;
  height: 84rpx;
  border-radius: 16rpx;
  font-size: 30rpx;
  color: #333333;
}

.hint {
  padding: 16rpx 30rpx;
  font-size: 26rpx;
  color: #999999;
  background: #f5f5f5;
}

.hint-min {
  color: #ff5500;
  margin-left: 12rpx;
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
  left: 194rpx;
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

.avatar {
  width: 80rpx;
  height: 80rpx;
  border-radius: 12rpx;
  margin-right: 20rpx;
  background: #eee;
}

.avatar-fallback {
  display: flex;
  align-items: center;
  justify-content: center;
  color: #fff;
  font-size: 36rpx;
  background: linear-gradient(135deg, #90efa3, #60c665);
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
