<template>
  <view class="fi">
    <nav-bar   background="#fff" @click-left="back" fixed>
      <template v-slot:left>
        <view class="back" @click="back"><image src="/static/components/base-layout/back_black.png" class="leftImg" /></view>
      </template>
    </nav-bar>

    <scroll-view scroll-y class="scroll">
      <!-- 头部：好友资料（微信风格） -->
      <view class="profile">
        <image
          v-if="friend.avatar"
          class="avatar"
          :src="friend.avatar"
          mode="aspectFill"
          @click="previewAvatar"
          @error="onAvatarError"
        />
        <view v-else class="avatar avatar-fallback">{{ firstChar }}</view>
        <view class="info">
          <view class="title-row" :class="{ editable: friend.remark }" @click.stop="friend.remark && setRemark()">
            <text class="title">{{ friend.remark || friend.nickname || friend.user_id }}</text>
            <image v-if="friend.remark" src="/static/img/address_list_update.png" class="edit-icon" />
          </view>
          <view v-if="friend.remark" class="nickname">昵称：{{ friend.nickname || friend.user_id }}</view>
          <view class="uid">UID：{{ accountText }}</view>
        </view>
      </view>

      <!-- 操作项 -->
      <view class="ops">
        <!-- 备注名：仅在未设置时展示（已设置后由头部备注行承载） -->
        <view v-if="!friend.remark" class="op" @click="setRemark">
          <view class="op-label">备注名</view>
          <text class="arrow-a"></text>
        </view>
        <view class="op" @click="onToggleBlock">
          <view class="op-label">加入黑名单</view>
          <view class="switch" :class="{ on: blocked }">
            <view class="switch-dot" />
          </view>
        </view>
        <view class="op" @click="clearChat">
          <view class="op-label">清空聊天记录</view>
          <text class="arrow-a"></text>
        </view>
         <view class="op" @click="confirmDelete">
          <view class="op-label-del">删除好友</view>
          <text class="arrow-a"></text>
        </view>
      </view>

      <view class="tip" v-if="blockedBy">对方已把你加入黑名单，消息可能无法送达</view>

      <!-- 底部操作（群信息同款 cell 形式） -->
      <view class="cells">
        <view class="cell center primary" @click="toChat">
          <image class="cell-icon" src="/static/im/finfo-msg.png" />
          <text>发送消息</text>
        </view>
        <view class="cell center primary" @click="callVoice">
          <image class="cell-icon" src="/static/im/finfo-yyth.png" />
          <text>语音通话</text>
        </view>
      </view>
    </scroll-view>

    <im-confirm
      :visible="confirm.visible"
      :title="confirm.title"
      :content="confirm.content"
      :ok-color="confirm.okColor"
      @confirm="onConfirmOk"
      @cancel="closeConfirm"
    />

    <im-prompt
      :visible="prompt.visible"
      :title="prompt.title"
      :placeholder="prompt.placeholder"
      :default-value="prompt.defaultValue"
      @confirm="onImPrompt"
      @cancel="closePrompt"
    />
  </view>
</template>

<script>
import { mapState } from 'vuex';
import db from '@/utils/im/db';
import friend from '@/utils/im/friend';
import { CONV_SINGLE } from '@/utils/im/constant';
import getCallManager from '@/utils/im/call/manager';
import { CALL_TYPE } from '@/utils/im/call/constant';
import imConfirm from '@/components/im/im-confirm.vue';
import imPrompt from '@/components/im/im-prompt.vue';

export default {
  components: { imConfirm, imPrompt },
  data() {
    return {
      friendId: '',
      friend: {},
      blocked: false,
      blockedBy: false,
      navH: 64,
      confirm: { visible: false, title: '', content: '', okColor: '', onOk: null },
      prompt: { visible: false, title: '', placeholder: '', defaultValue: '', onConfirm: null },
    };
  },
  computed: {
    ...mapState('im', ['token', 'chatToken']),
    displayName() {
      if (this.friend) return this.friend.remark || this.friend.nickname || this.friend.user_id || '好友';
      return '好友';
    },
    firstChar() {
      return (this.displayName || '#').substring(0, 1).toUpperCase();
    },
    accountText() {
      // 好友 UID 对应好友原始资料里的 account 字段（与通讯录列表一致）。
      // ext 在本地库以 JSON 字符串存储，防御式解析，确保取得到 account。
      let ext = this.friend.ext;
      if (typeof ext === 'string') {
        try { ext = JSON.parse(ext); } catch (e) { ext = {}; }
      }
      ext = ext || {};
      return ext.account || this.friend.account || this.friend.user_id || '';
    },
  },
  onLoad(opts) {
    this.friendId = (opts && opts.friendId) || '';
    // 同步导航栏高度，避免标题被状态栏/导航栏遮挡
    // #ifndef H5
    const info = uni.getSystemInfoSync();
    this.navH = (info.statusBarHeight || 20) + 44;
    // #endif
    this.load();
  },
  methods: {
    async load() {
      const local = (await db.getFriend(this.friendId)) || {};
      // 本地库 ext 以 JSON 字符串形式存储，读取后需解析为对象，否则取不到 ext.account 等字段
      if (local.friend_id && typeof local.ext === 'string') {
        try { local.ext = JSON.parse(local.ext); } catch (e) { local.ext = {}; }
      }
      this.friend = local.friend_id ? local : { friend_id: this.friendId };
      // 拉黑状态以 friend/check 为准（文档：供好友详情页展示黑名单状态）
      try {
        const r = await friend.checkFriend(this.friendId);
        const data = (r && (r.data || r)) || {};
        this.blocked = !!data.is_blocked;
        this.blockedBy = !!data.is_blocked_by;
      } catch (e) {}
    },
    back() {
      uni.navigateBack();
    },
    goBack() {
      uni.navigateBack();
    },
    openConfirm(title, content, okColor, onOk) {
      this.confirm = { visible: true, title, content, okColor: okColor || '#FF5500', onOk };
    },
    closeConfirm() {
      this.confirm.visible = false;
    },
    onConfirmOk() {
      const cb = this.confirm.onOk;
      this.confirm.visible = false;
      if (cb) cb();
    },
    toast(title) {
      uni.showToast({ title, icon: 'none' });
    },
    onAvatarError() {
      // 头像加载失败时清除，回退到首字母占位
      this.friend = Object.assign({}, this.friend, { avatar: '' });
    },
    previewAvatar() {
      if (!this.friend.avatar) return;
      uni.previewImage({ urls: [this.friend.avatar], current: this.friend.avatar });
    },
    // 备注编辑弹窗（沿用 im-prompt 组件，非 uni.showModal）
    openPrompt(title, placeholder, defaultValue, onConfirm) {
      this.prompt = { visible: true, title, placeholder, defaultValue, onConfirm };
    },
    closePrompt() {
      this.prompt.visible = false;
    },
    // 必须把 im-prompt 传出的输入值透传给回调，否则回调收到 undefined，
    // 会被当成「留空」而误清除备注
    onImPrompt(value) {
      const fn = this.prompt.onConfirm;
      if (typeof fn === 'function') fn(value);
    },
    setRemark() {
      this.openPrompt('设置备注', '备注名（留空清除）', this.friend.remark || '', async (value) => {
        this.closePrompt();
        try {
          uni.showLoading({ title: '请稍候' });
          // 以服务端为准：接口成功后再更新本地，避免失败时本地显示与服务端不一致。
          // 返回值是被截断/清洗后的最终备注（空串表示清除备注，展示自动回退原昵称）。
          const remark = await friend.setRemark(this.friendId, value);
          this.friend = Object.assign({}, this.friend, { remark });
          // 同步 store：好友列表、会话标题、群成员、@提及等处会随之更新为新备注
          this.$store.commit('im/UPSERT_FRIEND', { friend_id: this.friendId, remark });
          this.$store.commit('im/ENSURE_CONV_DISPLAY');
          await this.$store.dispatch('im/refreshFriends');
          this.toast(remark ? '已保存' : '已清除备注');
        } catch (e) {
          this.toast((e && e.message) || '设置备注失败');
        } finally {
          uni.hideLoading();
        }
      });
    },
    // 黑名单开关：已拉黑则直接移出；未拉黑则二次确认后加入
    onToggleBlock() {
      if (this.blocked) {
        this.doUnblock();
      } else {
        this.doBlock();
      }
    },
    doBlock() {
      this.openConfirm(
        '加入黑名单',
        '拉黑后对方将无法给你发消息',
        '#FF5500',
        async () => {
          this.closeConfirm();
          try {
            uni.showLoading({ title: '请稍候' });
            await friend.block(this.friendId);
            this.blocked = true;
            uni.hideLoading();
            this.toast('已加入黑名单');
          } catch (e) {
            uni.hideLoading();
            this.toast((e && e.message) || '操作失败');
          }
        }
      );
    },
    doUnblock() {
      uni.showLoading({ title: '请稍候' });
      friend
        .unblock(this.friendId)
        .then(() => {
          this.blocked = false;
          uni.hideLoading();
          this.toast('已移出黑名单');
        })
        .catch((e) => {
          uni.hideLoading();
          this.toast((e && e.message) || '操作失败');
        });
    },
    clearChat() {
      this.openConfirm(
        '清空聊天记录',
        '将删除与该好友的全部聊天记录（不可恢复）',
        '#FF5500',
        async () => {
          this.closeConfirm();
          uni.showLoading({ title: '请稍候' });
          try {
            await this.$store.dispatch('im/clearMessages', {
              convId: this.friend.friend_id,
              convType: CONV_SINGLE,
            });
            this.$store.commit('im/SET_CONV_UNREAD', { convId: this.friend.friend_id, unread: 0 });
            uni.hideLoading();
            this.toast('已清空');
          } catch (e) {
            uni.hideLoading();
            this.toast((e && e.message) || '操作失败');
          }
        }
      );
    },
    confirmDelete() {
      this.openConfirm(
        '删除好友',
        '删除后将从好友列表移除，且聊天记录保留',
        '#FF5500',
        async () => {
          this.closeConfirm();
          this.doDelete();
        }
      );
    },
    doDelete() {
      uni.showLoading({ title: '请稍候' });
      friend
        .deleteFriend(this.friendId)
        .then(() => {
          this.$store.commit('im/REMOVE_FRIEND', this.friendId);
          uni.hideLoading();
          this.toast('已删除');
          setTimeout(() => uni.navigateBack(), 600);
        })
        .catch((e) => {
          uni.hideLoading();
          this.toast((e && e.message) || '删除失败');
        });
    },
    toChat() {
      // 跳会话页时把标题(备注/昵称)与头像带过去，否则 chat 页拿不到 conv 会显示空标题
      uni.navigateTo({
        url:
          '/pages/im/chat?targetId=' +
          encodeURIComponent(this.friend.friend_id) +
          '&convType=' +
          CONV_SINGLE +
          '&title=' +
          encodeURIComponent(this.displayName) +
          '&avatar=' +
          encodeURIComponent(this.friend.avatar || ''),
      });
    },
    callVoice() {
      getCallManager().startCall({
        convType: CONV_SINGLE,
        callType: CALL_TYPE.VOICE,
        convId: this.friend.friend_id,
        targetId: this.friend.friend_id,
        peerId: this.friend.friend_id,
        peerName: this.displayName,
      });
    },
  },
};
</script>

<style lang="less" scoped>
.fi {
  min-height: 100vh;
  background: #ededed;
}
.scroll {
  box-sizing: border-box;
  min-height: 100vh;
  padding-bottom: 40rpx;
}

/* 头部（白色整块） */
.profile {
  display: flex;
  align-items: flex-start;
  padding: 0 40rpx 30rpx;
  background: #fff;
}
.avatar {
  width: 140rpx;
  height: 140rpx;
  border-radius: 12rpx;
  background: #f0f0f0;
  flex: none;
}
.avatar-fallback {
  display: flex;
  align-items: center;
  justify-content: center;
  background: linear-gradient(135deg, #90efa3, #60c665);
  color: #fff;
  font-size: 56rpx;
  font-weight: 600;
}
.info {
  flex: 1;
  min-width: 0;
  margin-left: 24rpx;
}
.title-row {
  display: flex;
  align-items: center;
  min-width: 0;
}
.title {
  font-size: 34rpx;
  font-weight: 600;
  color: #111;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.edit-icon {
  width: 28rpx;
  height: 28rpx;
  margin-left: 12rpx;
  flex: none;
  opacity: 0.5;
}
.nickname {
  font-size: 28rpx;
  color: #333;
  margin-top: 12rpx;
}
.uid {
  font-size: 24rpx;
  color: #999;
  margin-top: 8rpx;
}

/* 操作项（白色整块，组间用灰色背景分隔） */
.ops {
  margin-top: 20rpx;
  background: #fff;
}
.op {
  display: flex;
  align-items: center;
  min-height: 96rpx;
  padding: 0 30rpx;
  position: relative;
}
.op::after {
  content: '';
  position: absolute;
  left: 30rpx;
  right: 0;
  bottom: 0;
  height: 1rpx;
  background: #f5f5f5;
  transform: scaleY(0.5);
}
.op:last-child::after {
  display: none;
}
.op-label {
  flex: 1;
  font-size: 30rpx;
  color: #111;
}
.op-label-del {
  flex: 1;
  font-size: 30rpx;
  color: #f75454;
}
/* 箭头（与「我的工具」一致） */
.arrow-a {
  margin-left: 12rpx;
}
.arrow-a:before {
  content: '';
  float: left;
  position: relative;
  width: 0;
  height: 0;
  border-top: 7px solid transparent;
  border-bottom: 7px solid transparent;
  border-left: 7px solid white;
  z-index: 1;
}
.arrow-a:after {
  content: '';
  float: left;
  position: relative;
  left: -5px;
  top: 0;
  width: 0;
  height: 0;
  border-top: 7px solid transparent;
  border-bottom: 7px solid transparent;
  border-left: 7px solid #999;
}

/* 黑名单开关（同群信息「全员禁用」） */
.switch {
  width: 82rpx;
  height: 44rpx;
  border-radius: 22rpx;
  background: #e5e5e5;
  position: relative;
  transition: background 0.2s;
  flex: none;
}
.switch.on {
  background: #07c160;
}
.switch-dot {
  position: absolute;
  top: 4rpx;
  left: 4rpx;
  width: 36rpx;
  height: 36rpx;
  border-radius: 50%;
  background: #fff;
  transition: left 0.2s;
  box-shadow: 0 1rpx 3rpx rgba(0, 0, 0, 0.2);
}
.switch.on .switch-dot {
  left: 42rpx;
}

.tip {
  font-size: 24rpx;
  color: #999;
  text-align: center;
  padding: 20rpx;
}

/* 底部操作（与群信息一致的 cell 形式） */
.cells {
  margin-top: 20rpx;
  background: #fff;
}
.cell {
  display: flex;
  align-items: center;
  min-height: 96rpx;
  position: relative;
}
.cell.center {
  justify-content: center;
  font-size: 32rpx;
  color: #111;
}
.cell.center::after {
  content: '';
  position: absolute;
  left: 0;
  right: 0;
  bottom: 0;
  height: 1rpx;
  background: #f5f5f5;
  transform: scaleY(0.5);
}
.cell.center:last-child::after {
  display: none;
}
.cell.center.primary {
  color: #5d6293;
  font-weight: 500;
}
/* 底部操作按钮图标：文字前的小图标，与文字水平居中排列 */
.cell-icon {
  width: 50rpx;
  height: 50rpx;
  margin-right: 24rpx;
}
</style>
