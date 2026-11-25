<template>
  <view class="im-index">
    <!-- 顶部导航 -->
    <view class="nav" :style="{ paddingTop: statusBarHeight + 'px' }">
      <view class="nav-bar">
        <text class="nav-title">商信</text>
        <view class="nav-actions">
          <!-- <image src="/static/im/ss.png" class="nav-add" @click="goSearch"/> -->
          <image src="/static/im/ijia.png" class="nav-add" @click="showPlus = true"/>
        </view>
      </view>
    </view>

    <!-- 双 Tab -->
    <view class="tabs">
      <view class="tab" :class="{ active: tab === 0 }" @click="tab = 0">
        消息
        <text v-if="totalUnread" class="tab-badge">{{ totalUnread > 99 ? '99+' : totalUnread }}</text>
      </view>
      <view class="tab" :class="{ active: tab === 1 }" @click="tab = 1">
        通讯录
        <text v-if="applyCount" class="tab-badge">{{ applyCount > 99 ? '99+' : applyCount }}</text>
      </view>
    </view>

    <scroll-view scroll-y class="list" :scroll-with-animation="true">
      <!-- 消息 -->
      <view v-if="tab === 0" class="conv-card">
        <view v-if="!visibleConversations.length" class="empty">暂无会话</view>
        <conv-item
          v-for="c in visibleConversations"
          :key="c.conv_id"
          :conv="c"
          @click="openConv(c)"
          @delete="onDeleteConv(c)"
        />
      </view>

      <!-- 通讯录 -->
      <block v-else>
      <view class="cell-group">
        <view class="cell" @click="goApply">
          <view class="cell-ico apply">朋友</view>
          <text class="cell-label">新的朋友</text>
          <text v-if="applyCount" class="cell-badge">{{ applyCount > 99 ? '99+' : applyCount }}</text>
        </view>
        <view class="cell" @click="goGroups">
          <view class="cell-ico groups">群</view>
          <text class="cell-label">群聊</text>
        </view>
      </view>

      <view v-if="groupedFriends.length" class="contacts">
          <view v-for="g in groupedFriends" :key="g.letter">
            <view class="letter">{{ g.letter }}</view>
            <friend-item
              v-for="f in g.list"
              :key="f.friend_id"
              :friend="f"
              @click="openFriend(f)"
            />
          </view>
        </view>

        <view v-if="!groupedFriends.length" class="empty">暂无联系人</view>
      </block>
    </scroll-view>

    <!-- ＋ 菜单（微信式 popover，定位在加号下方） -->
    <view v-if="showPlus" class="plus-mask" @click="showPlus = false">
      <view class="plus-menu" :style="{ top: (statusBarHeight + 50) + 'px' }" @click.stop>
        <view class="plus-arrow"></view>
        <view
          v-for="a in plusActions"
          :key="a.key"
          class="plus-item"
          @click="onPlus(a)"
        >{{ a.text }}</view>
      </view>
    </view>
    <tabbar currentPage="/pages/im/index" />
    <update-panel />

    <im-confirm
      :visible="confirmCfg.show"
      :title="confirmCfg.title"
      :content="confirmCfg.content"
      :ok-color="confirmCfg.okColor"
      @confirm="onImConfirm"
      @cancel="closeConfirm"
    />
  </view>
</template>

<script>
import { mapState, mapGetters } from 'vuex';
import { CONV_GROUP } from '@/utils/im/constant';
import { toastApiError } from '@/utils/im/error';
import { getActiveGroups } from '@/utils/im/call/signaling';
import * as group from '@/utils/im/group';
import { parseGroupId } from '@/utils/im/qr';
import convItem from '@/components/im/conv-item.vue';
import friendItem from '@/components/im/friend-item.vue';
import imConfirm from '@/components/im/im-confirm.vue';
import { checkPrivacy } from '@/utils/utils'

export default {
  components: { convItem, friendItem, imConfirm },
  data() {
    return {
      statusBarHeight: 20,
      tab: 0,
      showPlus: false,
      activeGroupsTimer: null, // 进行中群通话轮询定时器
      plusActions: [
        { key: 'scan', text: '扫一扫' },
        { key: 'createGroup', text: '发起群聊' },
        { key: 'addFriend', text: '添加朋友' },
        { key: 'settings', text: '设置' },
      ],
      confirmCfg: { show: false, title: '', content: '', okColor: '', onConfirm: null },
      joinTarget: null, // 扫码加群目标群：{ groupId, name }
    };
  },
  computed: {
    ...mapState('im', ['conversations', 'friends', 'groups']),
    ...mapGetters('im', ['totalUnread', 'groupedFriends', 'visibleConversations']),
    applyCount() {
      return (this.$store.state.im.pending || []).length;
    },
  },
  onLoad() {
    try {
      this.statusBarHeight = uni.getSystemInfoSync().statusBarHeight || 20;
    } catch (e) {}
  },
  onShow() {
    // 无 IM 访问权限时禁止进入商信（防止越权直达），回到首页
    if (!this.$store.getters.imEnabled) {
      uni.switchTab({ url: '/pages/home/home' });
      return;
    }
    this.refresh();
    this._startActiveGroupsPoll();
  },
  onHide() {
    this._stopActiveGroupsPoll();
  },
  onUnload() {
    this._stopActiveGroupsPoll();
  },
  methods: {
    async refresh() {
      await Promise.allSettled([
        this.$store.dispatch('im/fetchConversations'),
        this.$store.dispatch('im/fetchFriends'),
        this.$store.dispatch('im/fetchGroups'),
        this.$store.dispatch('im/fetchPending'),
      ]);
      this.fetchActiveGroups();
      // 预取群成员：群会话预览发言人（「昵称: 内容」）依赖群成员缓存，首次打开列表时
      // 群成员未加载会显示裸 user_id；后台拉回后响应式补正为昵称，无需进入会话
      this.$store.dispatch('im/prefetchGroupMembers').catch(() => {});
    },
    // 拉取「我所在群组中正在进行通话的群」，写入 call store 供会话列表「进行中通话」预览
    fetchActiveGroups() {
      getActiveGroups().then((list) => {
        this.$store.commit('call/SET_ACTIVE_GROUPS', list);
      }).catch(() => {});
    },
    _startActiveGroupsPoll() {
      this._stopActiveGroupsPoll();
      // 每 6s 刷新一次进行中群通话（实时性兜底；会话列表无需逐条请求）
      this.activeGroupsTimer = setInterval(() => this.fetchActiveGroups(), 6000);
    },
    _stopActiveGroupsPoll() {
      if (this.activeGroupsTimer) { clearInterval(this.activeGroupsTimer); this.activeGroupsTimer = null; }
    },
    openConv(c) {
      // 群聊发送需使用“真实群 id”（grp_xxx），而非服务端会话 id（conv_xxx）。
      // 优先用会话对象上的真实 id；缺失时按群名称在已加载群列表中匹配；再缺失才回退会话 id。
      let url = `/pages/im/chat?convId=${c.conv_id}&convType=${c.conv_type}`;
      if (c.conv_type === CONV_GROUP) {
        let gid = c.target_id || '';
        if (!gid) {
          const g = this.groups.find((x) => x.name === c.title);
          gid = g ? g.group_id : c.conv_id;
        }
        url += `&groupId=${gid}`;
      }
      uni.navigateTo({ url });
    },
    openGroup(g) {
      // 通讯录点击群组默认进入会话详情；chat 页面会按 groupId 查找/创建会话
      const title = encodeURIComponent(g.name || '');
      uni.navigateTo({
        url: `/pages/im/chat?convType=${CONV_GROUP}&groupId=${g.group_id}&title=${title}`,
      });
    },
    openFriend(f) {
      uni.navigateTo({ url: `/pages/im/friend-info?friendId=${f.friend_id}` });
    },
    openConfirm(title, content, okColor, onConfirm) {
      this.confirmCfg = { show: true, title, content, okColor, onConfirm };
    },
    closeConfirm() {
      this.confirmCfg.show = false;
    },
    // 代理：避免 @confirm 绑定到 null 触发 Vue 警告
    onImConfirm() {
      const fn = this.confirmCfg.onConfirm;
      if (typeof fn === 'function') fn();
    },
    onDeleteConv(c) {
      this.openConfirm('删除会话', '删除后将同步移除云端会话，无法恢复，确认删除？', '#FF5500', async () => {
        this.closeConfirm();
        try {
          await this.$store.dispatch('im/deleteConversation', c.conv_id);
        } catch (e) {
          toastApiError(e, '删除失败，请重试');
        }
      });
    },
    goApply() {
      uni.navigateTo({ url: '/pages/im/friend-apply' });
    },
    goGroups() {
      uni.navigateTo({ url: '/pages/im/group-list' });
    },
    goSearch() {
      uni.navigateTo({ url: '/pages/im/search' });
    },
    onPlus(a) {
      this.showPlus = false;
      if (a.key === 'scan') {
        this.scanGroup();
      } else if (a.key === 'createGroup') {
        uni.navigateTo({ url: '/pages/im/create-group' });
      } else if (a.key === 'addFriend') {
        uni.navigateTo({ url: '/pages/im/add-friend' });
      } else if (a.key === 'settings') {
        uni.navigateTo({ url: '/pages/im/settings' });
      }
    },
    /* ---------- 扫一扫加群 ---------- */
    // 扫码 -> 解析群ID -> 拉取群资料确认 -> 调用 group/join 申请加群
    async scanGroup() {
      // 相机属于敏感权限，需要先确认隐私同意
      const agree = await checkPrivacy();
      if (!agree) return;
      uni.scanCode({
        success: (res) => {
          const gid = parseGroupId(res && res.result);
          if (!gid) {
            this.openConfirm('提示', '无法识别的二维码，请扫描群二维码', '', () => this.closeConfirm());
            return;
          }
          this.confirmJoinGroup(gid);
        },
        fail: () => {
          uni.showToast({ title: '当前环境不支持扫码', icon: 'none' });
        },
      });
    },
    async confirmJoinGroup(gid) {
      uni.showLoading({ title: '请稍候' });
      try {
        const g = await group.fetchGroupInfo(gid);
        uni.hideLoading();
        if (!g || !g.group_id) throw new Error('group not found');
        this.joinTarget = { groupId: gid, name: g.name || '' };
        this.openConfirm('加入群聊', `是否加入「${this.joinTarget.name || gid}」？`, '', () => {
          this.closeConfirm();
          this.doJoin(gid);
        });
      } catch (err) {
        uni.hideLoading();
        toastApiError(err, '该群不存在或已解散');
      }
    },
    doJoin(gid) {
      uni.showLoading({ title: '请稍候' });
      group
        .join(gid)
        .then((res) => {
          uni.hideLoading();
          // 接口返回 JoinGroupResult：{ joined, need_approval, request_status, member_count }
          // 以服务端结果为准判断入群分支（不再依赖群资料 join_mode 猜测）
          this.$store.dispatch('im/fetchGroups');
          this.$store.dispatch('im/fetchConversations');
          const needApproval =
            !!(res && res.need_approval) || (res && res.request_status === 'pending');
          if (!(res && res.joined) && needApproval) {
            // 需审批：后端已生成入群申请
            uni.showToast({ title: '申请已发送，等待群主通过', icon: 'none' });
          } else {
            // 直接加入成功：进入会话
            uni.showToast({ title: '已加入群聊', icon: 'success' });
            const name = this.joinTarget ? this.joinTarget.name : '';
            setTimeout(() => {
              uni.navigateTo({
                url: `/pages/im/chat?convType=${CONV_GROUP}&groupId=${gid}&title=${encodeURIComponent(name)}`,
              });
            }, 900);
          }
        })
        .catch((err) => {
          uni.hideLoading();
          if (err && err.code === 50009) {
            // 已是群成员：直接进入会话
            this.openConfirm('提示', '你已在该群聊中', '', () => {
              this.closeConfirm();
              uni.navigateTo({ url: `/pages/im/chat?convType=${CONV_GROUP}&groupId=${gid}` });
            });
          } else if (err && err.code === 50016) {
            // 已有待审批的入群申请
            this.openConfirm('提示', '你已有待审批的入群申请，请等待群主通过', '', () => this.closeConfirm());
          } else {
            toastApiError(err, '加群失败，请重试');
          }
        });
    },
  },
};
</script>

<style scoped>
.im-index {
  display: flex;
  flex-direction: column;
  height: 100vh;
  background: #f5f5f5;
}
/* 顶部导航 - 与商城首页滚动后同色系浅绿 */
.nav {
  background: #B5E0AD;
  box-shadow: 0 4rpx 16rpx rgba(0, 0, 0, 0.06);
}
.nav-bar {
  height: 88rpx;
  display: flex;
  align-items: center;
  justify-content: flex-end;
  padding: 0 28rpx;
  position: relative;
}
.nav-title {
  position: absolute;
  left: 50%;
  top: 50%;
  transform: translate(-50%, -50%);
  font-size: 36rpx;
  font-weight: 700;
  color: #333;
}
.nav-actions {
  display: flex;
  align-items: center;
}

.nav-add {
  width: 46rpx;
  height: 46rpx;
  padding-left: 16rpx;
}
/* 双 Tab */
.tabs {
  display: flex;
  background: #fff;
  box-shadow: 0 4rpx 16rpx rgba(0, 0, 0, 0.04);
  padding-bottom: 10rpx;
}
.tab {
  flex: 1;
  text-align: center;
  font-size: 30rpx;
  color: #666666;
  padding: 24rpx 0;
  position: relative;
}
.tab.active {
  color: #FF5500;
  font-weight: 600;
}
.tab.active::after {
  content: '';
  position: absolute;
  left: 50%;
  bottom: 0;
  transform: translateX(-50%);
  width: 56rpx;
  height: 6rpx;
  border-radius: 3rpx;
  background: linear-gradient(90deg, #FF7A33, #FF5500);
  margin-bottom: 4rpx;
}
.tab-badge {
  position: absolute;
  top: 12rpx;
  left: 57%;
  min-width: 30rpx;
  height: 30rpx;
  background: #FA5151;
  color: #fff;
  font-size: 20rpx;
  border-radius: 15rpx;
  line-height: 30rpx;
  text-align: center;
  box-shadow: 0 0 0 2rpx #fff;
}
/* 列表 */
.list {
  flex: 1;
  overflow: hidden;
  /* 底部预留 tabBar 高度，避免通讯录列表被遮挡 */
  padding-bottom: 124rpx;
  box-sizing: border-box;
}
/* 卡片容器 */
.conv-card,
.cell-group,
.contacts {
  overflow: hidden;
}
.conv-card {
  margin: 2rpx 0;
}
.cell-group {
  margin: 2rpx 0;
}
.contacts {
  margin: 0 2rpx 0rpx;
}
.cell {
  display: flex;
  align-items: center;
  padding: 28rpx 30rpx;
  background: #fff;
  position: relative;
}
.cell::after {
  content: '';
  position: absolute;
  left: 134rpx;
  right: 0;
  bottom: 0;
  height: 1rpx;
  background: #f5f5f5;
  transform: scaleY(0.5);
}
.cell-ico {
  width: 80rpx;
  height: 80rpx;
  border-radius: 16rpx;
  color: #fff;
  font-size: 26rpx;
  display: flex;
  align-items: center;
  justify-content: center;
  margin-right: 24rpx;
}
.cell-ico.apply {
  background: linear-gradient(135deg, #FF7A33, #FF5500);
}
.cell-ico.groups {
  background: linear-gradient(135deg, #4fd18a, #07C160);
}
.cell-label {
  flex: 1;
  font-size: 32rpx;
  color: #333333;
  font-weight: 500;
}
.cell-badge {
  min-width: 30rpx;
  height: 30rpx;
  padding: 0 8rpx;
  background: #FA5151;
  color: #fff;
  font-size: 20rpx;
  border-radius: 15rpx;
  line-height: 30rpx;
  text-align: center;
}
.letter {
  padding: 10rpx 30rpx;
  font-size: 24rpx;
  color: #999999;
  background: #f5f5f5;
}
.empty {
  text-align: center;
  color: #999999;
  font-size: 28rpx;
  padding: 160rpx 0;
}
/* ＋ 菜单 */
.plus-mask {
  position: fixed;
  left: 0;
  top: 0;
  right: 0;
  bottom: 0;
  z-index: 999;
}
.plus-menu {
  position: fixed;
  right: 16rpx;
  min-width: 220rpx;
  background: #4c4c4c;
  border-radius: 12rpx;
  padding: 8rpx 0;
  box-shadow: 0 6rpx 24rpx rgba(0, 0, 0, 0.25);
}
.plus-arrow {
  position: absolute;
  top: -12rpx;
  right: 44rpx;
  width: 0;
  height: 0;
  border-left: 12rpx solid transparent;
  border-right: 12rpx solid transparent;
  border-bottom: 12rpx solid #4c4c4c;
}
.plus-item {
  padding: 22rpx 36rpx;
  color: #fff;
  font-size: 30rpx;
  text-align: center;
  border-bottom: 1rpx solid rgba(255, 255, 255, 0.12);
}
.plus-item:last-child {
  border-bottom: none;
}
</style>
