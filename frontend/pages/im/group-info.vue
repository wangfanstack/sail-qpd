<template>
  <view class="page">
    <nav-bar :title="navTitle" background="#fff" @click-left="goBack" fixed>
      <template #left>
        <image src="/static/components/base-layout/back_black.png" class="leftImg" />
      </template>
    </nav-bar>

    <scroll-view scroll-y class="body">
      <!-- 1. 群成员（置顶，默认收起，每行 5 个，邀请按钮固定占最后一格） -->
      <view class="card members">
        <view class="m-item" v-for="m in visibleMembers" :key="m.user_id" @click="onMember(m)">
          <view class="m-avatar-wrap">
            <image v-if="m.avatar" class="m-avatar" :src="m.avatar" mode="aspectFill" />
            <view v-else class="m-avatar m-avatar-fallback">{{ memberInitial(m) }}</view>
            <text v-if="m.role === GROUP_ROLE.OWNER" class="m-tag">群主</text>
            <text v-else-if="m.role === GROUP_ROLE.ADMIN" class="m-tag admin">管理</text>
          </view>
          <text class="m-name">{{ m.nickname }}</text>
        </view>

        <view class="m-item add" @click="openInvite">
          <view class="m-avatar add-ico">＋</view>
          <text class="m-name">邀请</text>
        </view>

        <view class="m-item add" @click="openRemove" v-if="removeVisible">
          <view class="m-avatar rm-ico">－</view>
          <text class="m-name">移除</text>
        </view>

        <!-- 更多群成员（卡片内底部，带向下箭头）；仅在达上限且可管理，或有隐藏成员时出现 -->
        <view class="m-more" v-if="moreRow" @click="collapsed = !collapsed">
          <text class="m-more-label">{{ collapsed ? '更多群成员' : '收起' }}</text>
          <text class="m-more-arrow">{{ collapsed ? '▾' : '▴' }}</text>
        </view>
      </view>

      <!-- 2. 群名称 / 群头像 / 群公告 合并卡片（各自独立行） -->
      <view class="card group-card">
         <view class="cell" @click="changeAvatar">
          <text class="c-label">群聊头像</text>
          <view class="c-right">
            <image v-if="group.avatar" class="c-avatar" :src="group.avatar" mode="aspectFill" />
            <view v-else class="c-avatar c-avatar-fallback">{{ groupInitial }}</view>
            <text class="arrow-a"></text>
          </view>
        </view>
        <view class="cell" @click="editName">
          <text class="c-label">群聊名称</text>
          <view class="c-right">
            <text class="c-value ellipsis">{{ group.name || '群聊' }}</text>
            <text class="arrow-a"></text>
          </view>
        </view>
        <view class="cell" @click="showGroupQr">
          <text class="c-label">群二维码</text>
          <view class="c-right">
            <image class="c-qr-ico" src="/static/im/qr_icon.svg" mode="aspectFit" />
            <text class="arrow-a"></text>
          </view>
        </view>
        <view class="cell" @click="editNotice">
          <text class="c-label">群公告</text>
          <view class="c-right">
            <text class="c-value ellipsis">{{ group.notice || (canManage ? '点击设置' : '未设置') }}</text>
            <text class="arrow-a"></text>
          </view>
        </view>
        <view class="cell" @click="editGroupNick">
          <text class="c-label">我在群里的昵称</text>
          <view class="c-right">
            <text class="c-value ellipsis">{{ myGroupNickname || '未设置' }}</text>
            <text class="arrow-a"></text>
          </view>
        </view>
      </view>

      <!-- 群设置 -->
      <view class="card cells">
        <view class="cell">
          <text class="c-label">全员禁言</text>
          <switch
            class="c-switch"
            :checked="group.mute_all === 1"
            :disabled="!canManage"
            color="#FF5500"
            @change="toggleMute"
          />
        </view>
        <view class="cell" @click="transferOwner">
          <text class="c-label">转让群主</text>
          <text class="arrow-a"></text>
        </view>
         <view class="cell" @click="clearChat">
          <text class="c-label">清空聊天记录</text>
          <text class="arrow-a"></text>
        </view>
      </view>


      <!-- 操作 -->
      <view class="card cells">
        <view class="cell danger" @click="leaveGroup">退出群聊</view>
        <view class="cell danger" @click="dismissGroup" v-if="isOwner">解散群聊</view>
      </view>
      <!-- 底部留白：避免滚动到底直接贴底 -->
      <view class="card-cells-space"></view>
    </scroll-view>

    <!-- 文本输入弹窗（修改群名称 / 群公告 / 转让群主） -->
    <im-prompt
      :visible="prompt.visible"
      :title="prompt.title"
      :placeholder="prompt.placeholder"
      :defaultValue="prompt.defaultValue"
      @confirm="onPromptConfirm"
      @cancel="prompt.visible = false"
    />

    <!-- 二次确认弹窗（退出 / 解散） -->
    <im-confirm
      :visible="confirm.visible"
      :title="confirm.title"
      :content="confirm.content"
      @confirm="onConfirmOk"
      @cancel="confirm.visible = false"
    />

    <!-- 群二维码弹窗 -->
    <view v-if="qr.visible" class="qr-mask" @tap="closeQr">
      <view class="qr-panel" @tap.stop>
        <view class="qr-head">
          <image v-if="group.avatar" class="qr-avatar" :src="group.avatar" mode="aspectFill" />
          <view v-else class="qr-avatar qr-avatar-fallback">{{ groupInitial }}</view>
          <text class="qr-name ellipsis">{{ group.name || '群聊' }}</text>
        </view>
        <view class="qr-code-box">
          <canvas canvas-id="groupQrCanvas" class="qr-canvas" style="width: 220px; height: 220px;" />
          <image v-if="qr.img" class="qr-img" :src="qr.img" mode="aspectFit" />
        </view>
        <text class="qr-tip">扫一扫二维码，加入群聊</text>
        <view class="qr-save" @tap="saveQrCode">保存二维码</view>
        <view class="qr-close" @tap="closeQr">关闭</view>
      </view>
    </view>

    <!-- 转让群主：从成员列表选择（带头像、可滚动，底部上滑面板） -->
    <view v-if="transfer.visible" class="transfer-mask" @tap="transfer.visible = false">
      <view class="transfer-panel" @tap.stop>
        <view class="transfer-head">
          <text class="transfer-title">选择新群主</text>
          <text class="transfer-close" @tap="transfer.visible = false">✕</text>
        </view>
        <scroll-view scroll-y class="transfer-list">
          <view
            v-for="m in transferCandidates"
            :key="m.user_id"
            class="transfer-item"
            @tap="onTransferSelect(m)"
          >
            <image v-if="m.avatar" class="m-avatar" :src="m.avatar" mode="aspectFill" />
            <view v-else class="m-avatar m-avatar-fallback">{{ memberInitial(m) }}</view>
            <text class="transfer-name">{{ m.nickname || m.user_id }}</text>
            <text class="transfer-arrow">›</text>
          </view>
        </scroll-view>
        <view class="transfer-cancel" @tap="transfer.visible = false">取消</view>
      </view>
    </view>

    <!-- 移除群成员：从成员列表选择（复用转让面板样式） -->
    <view v-if="removePanel.visible" class="transfer-mask" @tap="removePanel.visible = false">
      <view class="transfer-panel" @tap.stop>
        <view class="transfer-head">
          <text class="transfer-title">选择要移除的成员</text>
          <text class="transfer-close" @tap="removePanel.visible = false">✕</text>
        </view>
        <scroll-view scroll-y class="transfer-list">
          <view
            v-for="m in removeCandidates"
            :key="m.user_id"
            class="transfer-item"
            @tap="onRemoveSelect(m)"
          >
            <image v-if="m.avatar" class="m-avatar" :src="m.avatar" mode="aspectFill" />
            <view v-else class="m-avatar m-avatar-fallback">{{ memberInitial(m) }}</view>
            <text class="transfer-name">{{ m.nickname || m.user_id }}</text>
            <text class="transfer-arrow remove-arrow">－</text>
          </view>
        </scroll-view>
        <view class="transfer-cancel" @tap="removePanel.visible = false">取消</view>
      </view>
    </view>
  </view>
</template>

<script>
import { mapGetters } from 'vuex';
import { GROUP_ROLE, CONV_GROUP } from '@/utils/im/constant';
import { toastApiError } from '@/utils/im/error';
import * as group from '@/utils/im/group';
import db from '@/utils/im/db';
import { uploadMedia } from '@/utils/im/upload';
import { myId, stripUidPrefix } from '@/utils/im/message';
import displayNameJs from '@/utils/im/display-name';
import uQRCode from '@/utils/uqrcode.js';
import { groupQrText, saveBase64Image } from '@/utils/im/qr';
import imPrompt from '@/components/im/im-prompt.vue';
import imConfirm from '@/components/im/im-confirm.vue';

const MAX_COLLAPSED = 19; // 收起时最多显示的成员数（每行 5 个，邀请按钮固定另占最后一格）

export default {
  components: { imPrompt, imConfirm },
  data() {
    return {
      GROUP_ROLE,
      groupId: '',
      group: {},
      members: [],
      myRole: -1,
      collapsed: true, // 成员默认收起
      prompt: { visible: false, title: '', placeholder: '', defaultValue: '', type: '' },
      confirm: { visible: false, title: '', content: '', action: null },
      transfer: { visible: false },
      removePanel: { visible: false },
      qr: { visible: false, img: '' },
      myGroupNickname: '', // 我在群里的昵称（群名片）
      rawMembers: [], // 原始成员列表（未套展示名），供归一化与增删改后重算复用
    };
  },
  computed: {
    // 注：原代码误用 conversationOf（store 无此 getter，仅 conversationById），
    // 导致改名/换头像/退群/解散后调用必抛异常并触发 catch 的"操作失败"误提示。此处修正。
    ...mapGetters('im', ['conversationById']),
    isOwner() {
      return this.myRole === GROUP_ROLE.OWNER;
    },
    canManage() {
      return this.isOwner || this.myRole === GROUP_ROLE.ADMIN;
    },
    // 人数以「已拉取到的成员列表长度」为准：成员列表是本页刚拉的最新快照，
    // 而 group.member_count 来自群详情接口，增员/减员后可能滞后。仅在成员列表尚未
    // 加载出来时才回退到 member_count，避免各页面人数不一致。
    memberCount() {
      return this.members.length || this.group.member_count || 0;
    },
    navTitle() {
      return `群聊信息(${this.memberCount})`;
    },
    groupInitial() {
      return '群';
    },
    // 收起时仅显示前 MAX_COLLAPSED 个成员（邀请按钮固定占最后一格），展开时显示全部
    visibleMembers() {
      return this.collapsed ? this.members.slice(0, MAX_COLLAPSED) : this.members;
    },
    // 移除按钮：管理员/群主可见（点击弹出成员选择面板，不再依赖展开状态）
    removeVisible() {
      return this.canManage;
    },
    // 更多开关：有隐藏成员，或已达上限且管理员（可展开显示"移除"）时出现
    moreRow() {
      return (
        this.members.length > MAX_COLLAPSED ||
        (this.members.length >= MAX_COLLAPSED && this.canManage)
      );
    },
    // 转让群主候选成员：除群主外的所有成员（替代原"手输用户ID"的糟糕交互）。
    // 直接返回成员对象，供选择面板渲染头像+昵称；成员较多时面板内可滚动，便于选择。
    transferCandidates() {
      return this.members.filter((m) => m.user_id && m.role !== GROUP_ROLE.OWNER);
    },
    // 可移除的成员：除群主和自己以外的成员
    removeCandidates() {
      const me = stripUidPrefix(myId());
      return this.members.filter(
        (m) => m.user_id && m.role !== GROUP_ROLE.OWNER && stripUidPrefix(m.user_id) !== me
      );
    },
  },
  onLoad(opt) {
    this.groupId = (opt && opt.groupId) || '';
  },
  // 用 onShow 而非 onLoad 加载：从「邀请好友」页返回时会再次触发 onShow，
  // 从而拉到最新成员列表，修复邀请成功返回后人数不刷新的问题。
  onShow() {
    if (!this.groupId) return;
    this.load();
  },
  methods: {
    goBack() {
      const pages = getCurrentPages();
      if (pages.length > 1) uni.navigateBack();
      else uni.switchTab({ url: '/pages/im/index' });
    },
    toast(msg) {
      uni.showToast({ title: msg, icon: 'none' });
    },
    memberInitial(m) {
      const n = (m && (m.nickname || m.user_id)) || '';
      return n ? n.charAt(0) : '?';
    },
    // 把当前成员列表同步到 store：mutation 内会一并回写该群的 member_count，
    // 使通讯录群列表、会话标题等其他页面的人数与此处保持一致。
    syncMembers() {
      this.$store.commit('im/SET_GROUP_MEMBERS', {
        groupId: this.groupId,
        members: this.members,
      });
    },
    // 把最新成员列表回写本地库（关系链缓存闭环）：在「成员变更点」就地落库，
    // 使聊天页进群首屏本地预热即最新，无需在聊天页 onShow 再发一次网络拉取。
    // 以真实群 id(groupId) 与会话 id(convId) 双 key 缓存，兼容 grp_xxx / conv_xxx。
    async persistMembers() {
      const convId = `group_${this.groupId}`;
      // 批量落库（仅变更才写，事务原子执行）；以真实群 id 与会话 id 双 key 缓存
      try { await db.batchUpsertGroupMembers(this.groupId, this.members || []); } catch (e) {}
      if (convId !== this.groupId) {
        try { await db.batchUpsertGroupMembers(convId, this.members || []); } catch (e) {}
      }
    },
    async load() {
      try {
        const res = await group.fetchGroupInfo(this.groupId);
        this.group = res || {};
        // 群资料拉取成功后回写本地库（关系链缓存闭环）：使群资料页离线可看基本资料，
        // 下次 refreshGroups 本地预热即最新。
        if (res && res.group_id) {
          try { await db.upsertGroup(res); } catch (e) {}
        }
        const list = await group.fetchGroupMembers(this.groupId);
        // 原始成员列表（未套展示名），供「群内展示名归一化」与增删改后重算复用
        this.rawMembers = list || [];
        // 先查出我在本群的群名片（群昵称），写入 myGroupNickname 并同步到 store，
        // 供群聊气泡等其它页面按「好友备注 > 群备注 > 昵称」归一化展示。
        await this.resolveSelfCard();
        // 群成员昵称按「好友备注 > 群备注(群名片) > 昵称」归一化
        this.normalizeMembers();
        this.resolveMyRole();
        this.syncMembers();
        this.persistMembers();
      } catch (e) {
        this.toast('获取群资料失败，请稍后重试');
      }
    },
    // 群内展示名归一化：好友备注 > 群备注(群名片) > 昵称。结果写回 this.members。
    // 复用全局统一的 displayNameWith（与会话预览/通知栏同一套规则）。
    normalizeMembers() {
      const remarkMap = displayNameJs.buildRemarkMap(this.$store.state.im.friends);
      const groupCardMap = {};
      const me = stripUidPrefix(myId());
      const self = (this.rawMembers || []).find((m) => stripUidPrefix(m.user_id) === me);
      if (self) groupCardMap[stripUidPrefix(self.user_id)] = this.myGroupNickname;
      this.members = (this.rawMembers || [])
        .map((m) => Object.assign({}, m, {
          nickname: displayNameJs.displayNameWith(remarkMap, m.user_id, m.nickname, m.user_id, groupCardMap),
        }))
        .sort((a, b) => b.role - a.role);
    },
    // 查询我在本群的群名片（群昵称）；写入 myGroupNickname 并同步到 store，失败不影响其余展示。
    // 注意：服务端 GET 在「未设置群名片」时回退为个人昵称，无法用空串区分是否已设置；
    // 故将返回值与成员列表中的个人昵称比较：相同视为「未设置」（显示「未设置」），不同则为已设置的群名片。
    async resolveSelfCard() {
      const me = stripUidPrefix(myId());
      const self = (this.rawMembers || []).find((m) => stripUidPrefix(m.user_id) === me);
      if (!self) return;
      try {
        const card = await group.fetchMemberCard(this.groupId, self.user_id);
        const personal = self.nickname || '';
        this.myGroupNickname = card && card !== personal ? card : '';
        this.$store.commit('im/SET_MY_GROUP_CARD', {
          groupId: this.groupId,
          nickname: this.myGroupNickname,
        });
      } catch (e) {}
    },
    // 群详情接口（Group schema）不返回 my_role，只有 owner_id；
    // 原实现直接读 group.my_role，恒为 0/-1，导致群主也没有管理权限。
    // 修正：优先从成员列表中找到自己取 role；找不到时用 owner_user_id 与本人 uid 比对兜底。
    resolveMyRole() {
      const me = stripUidPrefix(myId());
      const self = this.members.find((m) => stripUidPrefix(m.user_id) === me);
      if (self) {
        this.myRole = Number(self.role) || GROUP_ROLE.MEMBER;
      } else if (me && stripUidPrefix(this.group.owner_user_id) === me) {
        this.myRole = GROUP_ROLE.OWNER;
      } else {
        this.myRole = GROUP_ROLE.MEMBER;
      }
    },
    onMember(m) {
      // 展开态下管理员点成员：弹二次确认后再移除（原实现直接移除，易误触）
      if (this.canManage && !this.collapsed) {
        this.confirmRemove(m);
      }
    },
    confirmRemove(m) {
      if (m.role === GROUP_ROLE.OWNER) {
        this.toast('不能移除群主');
        return;
      }
      this.openConfirm('移除成员', `确定将 ${m.nickname || m.user_id} 移出群聊吗？`, () => this.doRemove(m));
    },
    doRemove(m) {
      uni.showLoading({ title: '请稍候' });
      group
        .removeMember(this.groupId, m.user_id)
        .then(() => {
          uni.hideLoading();
          this.toast('已移除');
          this.members = this.members.filter((x) => x.user_id !== m.user_id);
          this.rawMembers = this.rawMembers.filter((x) => x.user_id !== m.user_id);
          // 同步最新人数到 store，避免通讯录/会话标题仍显示移除前的人数
          this.syncMembers();
          this.persistMembers();
        })
        .catch((err) => {
          uni.hideLoading();
          toastApiError(err, '操作失败');
        });
    },
    openInvite() {
      uni.navigateTo({ url: `/pages/im/group-select?groupId=${this.groupId}` });
    },
    // 原实现仅展开成员列表（collapsed=false），成员未达上限时界面无任何变化，
    // 用户点击"移除"毫无反馈。改为弹出成员选择面板，选中后二次确认再移除。
    openRemove() {
      if (!this.canManage) return this.toast('无权限');
      if (!this.removeCandidates.length) return this.toast('暂无可移除的成员');
      this.removePanel.visible = true;
    },
    onRemoveSelect(m) {
      this.removePanel.visible = false;
      this.confirmRemove(m);
    },
    /* ---------- 文本输入弹窗 ---------- */
    openPrompt(type, { title, placeholder, defaultValue }) {
      this.prompt = { visible: true, title, placeholder, defaultValue: defaultValue || '', type };
    },
    onPromptConfirm(val) {
      const type = this.prompt.type;
      this.prompt.visible = false;
      if (type === 'name') this.doEditName(val);
      else if (type === 'notice') this.doEditNotice(val);
      else if (type === 'groupNick') this.doEditGroupNick(val);
    },
    editName() {
      if (!this.canManage) return this.toast('无权限');
      this.openPrompt('name', {
        title: '修改群名称',
        placeholder: '请输入群名称',
        defaultValue: this.group.name || '',
      });
    },
    doEditName(val) {
      const name = (val || '').trim();
      if (!name) return this.toast('名称不能为空');
      uni.showLoading({ title: '请稍候' });
      group
        .updateGroup(this.groupId, { name })
        .then(() => {
          uni.hideLoading();
          this.group.name = name;
          this.toast('已修改');
          this.refreshConv();
        })
        .catch((err) => {
          uni.hideLoading();
          toastApiError(err, '修改失败');
        });
    },
    editNotice() {
      if (!this.canManage) return this.toast('无权限');
      this.openPrompt('notice', {
        title: '修改群公告',
        placeholder: '请输入群公告',
        defaultValue: this.group.notice || '',
      });
    },
    doEditNotice(val) {
      const notice = (val || '').trim();
      uni.showLoading({ title: '请稍候' });
      group
        .updateGroup(this.groupId, { notice })
        .then(() => {
          uni.hideLoading();
          this.group.notice = notice;
          this.toast('已修改');
        })
        .catch((err) => {
          uni.hideLoading();
          toastApiError(err, '修改失败');
        });
    },
    /* ---------- 我在群里的昵称（群名片） ---------- */
    editGroupNick() {
      this.openPrompt('groupNick', {
        title: '我在群里的昵称',
        placeholder: '请输入群昵称（≤30字）',
        defaultValue: this.myGroupNickname || '',
      });
    },
    doEditGroupNick(val) {
      const nick = (val || '').trim();
      if (nick.length > 30) return this.toast('昵称不能超过30字');
      uni.showLoading({ title: '请稍候' });
      group
        .setMemberCard(this.groupId, nick)
        .then(() => {
          uni.hideLoading();
          this.myGroupNickname = nick;
          this.$store.commit('im/SET_MY_GROUP_CARD', { groupId: this.groupId, nickname: nick });
          this.normalizeMembers();
          // 群名片变更后立即重算会话列表预览/通知栏发言人（全局解析器已含群备注层）
          this.$store.dispatch('im/refreshConvPreviews').catch(() => {});
          this.toast('已修改');
        })
        .catch((err) => {
          uni.hideLoading();
          toastApiError(err, '修改失败');
        });
    },
    transferOwner() {
      if (!this.isOwner) return this.toast('无权限');
      if (!this.transferCandidates.length) return this.toast('暂无可转让的成员');
      // 从成员列表选择新群主，替代原"手输用户ID"
      this.transfer.visible = true;
    },
    onTransferSelect(m) {
      this.transfer.visible = false;
      this.doTransfer(m.user_id);
    },
    doTransfer(targetUserId) {
      const target = (targetUserId || '').trim();
      if (!target) return this.toast('请选择成员');
      uni.showLoading({ title: '请稍候' });
      group
        .transfer(this.groupId, target)
        .then(() => {
          uni.hideLoading();
          this.toast('已转让');
          // 重新拉取群资料，更新成员角色 / 我的权限等，并同步会话列表
          return this.load().then(() => this.refreshConv());
        })
        .catch((err) => {
          uni.hideLoading();
          toastApiError(err, '操作失败');
        });
    },
    /* ---------- 群二维码 ---------- */
    showGroupQr() {
      this.qr.visible = true;
      this.qr.img = '';
      this.$nextTick(() => this.genGroupQr());
    },
    closeQr() {
      this.qr.visible = false;
      this.qr.img = '';
    },
    genGroupQr() {
      const text = groupQrText(this.groupId);
      if (!text) return;
      uQRCode.make({
        canvasId: 'groupQrCanvas',
        componentInstance: this,
        text,
        size: 220,
        margin: 10,
        backgroundColor: '#ffffff',
        foregroundColor: '#000000',
        fileType: 'png',
        errorCorrectLevel: uQRCode.errorCorrectLevel.H,
        success: (res) => {
          this.qr.img = res;
        },
      });
    },
    saveQrCode() {
      if (!this.qr.img) return this.toast('二维码尚未生成');
      saveBase64Image(this.qr.img, `群二维码_${this.group.name || this.groupId}.png`)
        .then(() => {
          this.toast('已保存');
        })
        .catch(() => {
          this.toast('保存失败，请重试');
        });
    },
    /* ---------- 群头像 ---------- */
    changeAvatar() {
      if (!this.canManage) return this.toast('无权限');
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
    // 上传群头像（走 IM 自有 OSS 凭证区域，与聊天媒体上传一致）并更新群资料
    uploadAvatar(tempFilePath) {
      uni.showLoading({ title: '请稍候' });
      uploadMedia(tempFilePath)
        .then((r) => {
          return group.updateGroup(this.groupId, { avatar: r.url }).then(() => r.url);
        })
        .then((url) => {
          this.group.avatar = url;
          this.toast('已修改');
          this.refreshConv();
        })
        .catch((err) => {
          toastApiError(err, '修改失败');
        })
        .finally(() => uni.hideLoading());
    },
    /* ---------- 全员禁言 ---------- */
    toggleMute(e) {
      if (!this.canManage) return this.toast('无权限');
      const mute = e.detail.value ? 1 : 0;
      uni.showLoading({ title: '请稍候' });
      group
        .muteAll(this.groupId, mute)
        .then(() => {
          uni.hideLoading();
          this.group.mute_all = mute;
          this.toast(mute ? '已开启全员禁言' : '已关闭全员禁言');
        })
        .catch((err) => {
          uni.hideLoading();
          toastApiError(err, '操作失败');
        });
    },
    /* ---------- 二次确认弹窗 ---------- */
    openConfirm(title, content, action) {
      this.confirm = { visible: true, title, content, action };
    },
    onConfirmOk() {
      const action = this.confirm.action;
      this.confirm.visible = false;
      if (action) action();
    },
    clearChat() {
      this.openConfirm('清空聊天记录', '将删除本群的全部聊天记录（不可恢复）', this.doClearChat);
    },
    doClearChat() {
      uni.showLoading({ title: '请稍候' });
      this.$store
        .dispatch('im/clearMessages', { convId: `group_${this.groupId}`, convType: CONV_GROUP })
        .then(() => {
          uni.hideLoading();
          this.toast('已清空聊天记录');
        })
        .catch((err) => {
          uni.hideLoading();
          toastApiError(err, '清空失败，请重试');
        });
    },
    leaveGroup() {
      this.openConfirm('提示', '确定退出该群聊吗？', this.doLeave);
    },
    doLeave() {
      uni.showLoading({ title: '请稍候' });
      group
        .leave(this.groupId)
        .then(() => {
          uni.hideLoading();
          this.toast('已退出');
          this.cleanupGroup();
          setTimeout(() => uni.switchTab({ url: '/pages/im/index' }), 600);
        })
        .catch((err) => {
          uni.hideLoading();
          toastApiError(err, '操作失败');
        });
    },
    dismissGroup() {
      if (!this.isOwner) return this.toast('无权限');
      this.openConfirm('提示', '解散后群聊将无法恢复，确定解散吗？', this.doDismiss);
    },
    doDismiss() {
      uni.showLoading({ title: '请稍候' });
      group
        .dismiss(this.groupId)
        .then(() => {
          uni.hideLoading();
          this.toast('已解散');
          this.cleanupGroup();
          setTimeout(() => uni.switchTab({ url: '/pages/im/index' }), 600);
        })
        .catch((err) => {
          uni.hideLoading();
          toastApiError(err, '操作失败');
        });
    },
    // 退群/解散后的数据闭环：移除会话（内存）、刷新群列表（store.groups 网络覆盖）、
    // 清理本地库群资料与群成员缓存（grp_xxx 双 key），避免通讯录/通知栏兜底读到已退群的残留数据
    cleanupGroup() {
      this.removeConv();
      this.$store.dispatch('im/refreshGroups').catch(() => {});
      this.$store.dispatch('im/fetchConversations').catch(() => {});
      try { db.deleteGroupLocal(this.groupId); } catch (e) {}
      try { db.deleteGroupMembersLocal(this.groupId); } catch (e) {}
    },
    refreshConv() {
      const conv = this.conversationById(`group_${this.groupId}`);
      if (conv) {
        conv.title = this.group.name;
        conv.avatar = this.group.avatar;
      }
    },
    removeConv() {
      const conv = this.conversationById(`group_${this.groupId}`);
      if (conv) {
        this.$store.commit('im/REMOVE_CONVERSATION', conv.conv_id);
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
.body {
  flex: 1;
  overflow: hidden;
}
.card {
  margin: 20rpx 0;
  background: #fff;
  border-radius: 0;
}
/* 底部留白：滚动到底时不贴底 */
.card-cells-space {
  height: 60rpx;
}
/* 群成员 */
.members {
  display: flex;
  flex-wrap: wrap;
  padding: 24rpx 12rpx 8rpx;
}
.m-item {
  width: 20%;
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 12rpx 0;
}
.m-avatar-wrap {
  position: relative;
  width: 100rpx;
  height: 100rpx;
}
.m-avatar {
  width: 100rpx;
  height: 100rpx;
  border-radius: 14rpx;
  background: #eee;
}
.m-avatar-fallback {
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 40rpx;
  color: #fff;
  background: linear-gradient(135deg, #4fd18a, #07C160);
}
.m-tag {
  position: absolute;
  top: -10rpx;
  right: -10rpx;
  font-size: 18rpx;
  color: #fff;
  background: #ff7d00;
  border-radius: 8rpx;
  padding: 0 8rpx;
  line-height: 30rpx;
  transform: scale(0.9);
}
.m-tag.admin {
  background: #576b95;
}
.add-ico,
.rm-ico {
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 56rpx;
  color: #999;
  border: 2rpx dashed #ccc;
  background: #fafafa;
}
.rm-ico {
  color: #ff5500;
  border-color: #ff5500;
}
.m-name {
  font-size: 22rpx;
  color: #666;
  margin-top: 10rpx;
  max-width: 110rpx;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
/* 更多群成员（卡片内底部） */
.m-more {
  width: 100%;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 16rpx 0 12rpx;
}
.m-more-label {
  font-size: 28rpx;
  color: #576b95;
}
.m-more-arrow {
  font-size: 28rpx;
  color: #576b95;
  margin-left: 8rpx;
}
/* 通用单元格 */
.cell {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 20rpx 30rpx;
  border-bottom: 1rpx solid #f5f5f5;
}
.cell:last-child {
  border-bottom: none;
}
.c-label {
  font-size: 30rpx;
  color: #333;
}
.c-right {
  display: flex;
  align-items: center;
  max-width: 70%;
}
.c-value {
  font-size: 30rpx;
  color: #666;
  margin-right: 10rpx;
  max-width: 360rpx;
}
.c-avatar {
  width: 60rpx;
  height: 60rpx;
  border-radius: 14rpx;
  background: #eee;
  margin-right: 10rpx;
}
.c-avatar-fallback {
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 34rpx;
  color: #fff;
  background: linear-gradient(135deg, #4fd18a, #07C160);
}
.c-qr-ico {
  width: 40rpx;
  height: 40rpx;
  margin-right: 10rpx;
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
.c-switch {
  transform: scale(0.85);
}
.danger {
  justify-content: center;
  color: #ff5500;
  font-size: 30rpx;
  font-weight: 500;
}
.ellipsis {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
/* 选择头像面板 */
.overlay {
  position: fixed;
  left: 0;
  top: 0;
  right: 0;
  bottom: 0;
  z-index: 999;
  background: rgba(0, 0, 0, 0.4);
  display: flex;
  align-items: flex-end;
}
.sheet {
  width: 100%;
  background: #fff;
  border-radius: 24rpx 24rpx 0 0;
  padding: 20rpx 0 calc(20rpx + env(safe-area-inset-bottom));
  animation: slideUp 0.25s ease;
}
@keyframes slideUp {
  from {
    transform: translateY(100%);
  }
  to {
    transform: translateY(0);
  }
}
.sheet-title {
  text-align: center;
  font-size: 28rpx;
  color: #999;
  padding: 16rpx 0 8rpx;
}
.avatar-grid {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  padding: 16rpx 0;
}
.avatar-opt {
  width: 120rpx;
  height: 120rpx;
  border-radius: 16rpx;
  margin: 12rpx;
  border: 4rpx solid transparent;
  background: #eee;
}
.avatar-opt.active {
  border-color: #ff5500;
}
.sheet-btns {
  display: flex;
  padding: 16rpx 30rpx 0;
}
.sb {
  flex: 1;
  height: 84rpx;
  line-height: 84rpx;
  text-align: center;
  border-radius: 16rpx;
  font-size: 32rpx;
  margin: 0 10rpx;
}
.sb.cancel {
  background: #f5f5f5;
  color: #666;
}
.sb.ok {
  background: #ff5500;
  color: #fff;
}
/* 转让群主选择面板（底部上滑，带头像、可滚动） */
.transfer-mask {
  position: fixed;
  left: 0;
  top: 0;
  right: 0;
  bottom: 0;
  z-index: 999;
  background: rgba(0, 0, 0, 0.4);
  display: flex;
  flex-direction: column;
  justify-content: flex-end;
}
.transfer-panel {
  background: rgba(255, 255, 255, 0.96);
  backdrop-filter: blur(20rpx);
  border-radius: 24rpx 24rpx 0 0;
  padding: 8rpx 0 calc(16rpx + env(safe-area-inset-bottom));
  max-height: 72vh;
  display: flex;
  flex-direction: column;
  animation: slideUp 0.25s ease;
}
@keyframes slideUp {
  from { transform: translateY(100%); }
  to { transform: translateY(0); }
}
.transfer-head {
  position: relative;
  text-align: center;
  padding: 24rpx 0 12rpx;
}
.transfer-title {
  font-size: 30rpx;
  font-weight: 600;
  color: #333;
}
.transfer-close {
  position: absolute;
  right: 20rpx;
  top: 50%;
  transform: translateY(-50%);
  font-size: 34rpx;
  color: #999;
  padding: 8rpx 12rpx;
}
.transfer-list {
  flex: 1;
  max-height: 56vh;
}
.transfer-item {
  display: flex;
  flex-direction: row;
  align-items: center;
  padding: 18rpx 28rpx;
}
.transfer-item:active {
  background: rgba(0, 0, 0, 0.04);
}
.transfer-name {
  flex: 1;
  margin-left: 20rpx;
  font-size: 30rpx;
  color: #333;
}
.transfer-arrow {
  font-size: 40rpx;
  color: #ccc;
}
.remove-arrow {
  color: #ff5500;
}
.transfer-cancel {
  margin-top: 16rpx;
  height: 100rpx;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 32rpx;
  color: #333;
  background: #fff;
  border-top: 12rpx solid #f5f5f5;
}
/* 群二维码弹窗 */
.qr-mask {
  position: fixed;
  left: 0;
  top: 0;
  right: 0;
  bottom: 0;
  z-index: 999;
  background: rgba(0, 0, 0, 0.5);
  display: flex;
  align-items: center;
  justify-content: center;
  animation: fadeIn 0.2s ease;
}
.qr-panel {
  width: 560rpx;
  background: #fff;
  border-radius: 24rpx;
  padding: 40rpx 40rpx 28rpx;
  display: flex;
  flex-direction: column;
  align-items: center;
  animation: scaleIn 0.2s ease;
}
@keyframes fadeIn {
  from { opacity: 0; }
  to { opacity: 1; }
}
@keyframes scaleIn {
  from { transform: scale(0.92); opacity: 0; }
  to { transform: scale(1); opacity: 1; }
}
.qr-head {
  display: flex;
  align-items: center;
  max-width: 100%;
}
.qr-avatar {
  width: 72rpx;
  height: 72rpx;
  border-radius: 16rpx;
  background: #eee;
  flex-shrink: 0;
}
.qr-avatar-fallback {
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 36rpx;
  color: #fff;
  background: linear-gradient(135deg, #4fd18a, #07C160);
}
.qr-name {
  font-size: 32rpx;
  font-weight: 600;
  color: #333;
  margin-left: 16rpx;
  max-width: 380rpx;
}
.qr-code-box {
  position: relative;
  width: 220px;
  height: 220px;
  margin: 28rpx auto 0;
}
.qr-canvas {
  position: absolute;
  left: 0;
  top: 0;
  width: 220px;
  height: 220px;
}
.qr-img {
  position: absolute;
  left: 0;
  top: 0;
  width: 220px;
  height: 220px;
}
.qr-tip {
  font-size: 26rpx;
  color: #999;
  margin-top: 20rpx;
}
.qr-save {
  width: 100%;
  height: 84rpx;
  line-height: 84rpx;
  text-align: center;
  font-size: 32rpx;
  color: #fff;
  background: linear-gradient(135deg, #FF7A33, #FF5500);
  border-radius: 16rpx;
  margin-top: 32rpx;
}
.qr-close {
  padding: 20rpx 40rpx;
  font-size: 28rpx;
  color: #999;
}
</style>
