<template>
  <view class="call-page">
    <view class="status-bar" :style="{ height: statusBarHeight + 'px' }"></view>

    <!-- 语音通话：最小化按钮固定左上角，不侵入状态栏，不遮挡头像 -->
    <view
      v-if="!isVideo && isConnected"
      class="minimize-fixed"
      :style="{ top: (statusBarHeight + 16) + 'px' }"
      hover-class="btn-hover"
      @tap="minimize"
    >
      <image class="minimize-icon" src="/static/im/zxh.png" mode="aspectFit" />
    </view>

    <!-- 群聊：被叫来电屏（微信式单列纵向：邀请者大头像 + 邀请语 + "还有N人" + 横向小头像） -->
    <view v-if="isGroup && isRinging" class="group-incoming">
      <view v-if="inviterInfo" class="incoming-inviter">
        <view class="incoming-avatar-wrap">
          <image
            v-if="inviterInfo.avatar"
            class="incoming-avatar"
            :src="inviterInfo.avatar"
            mode="aspectFill"
          ></image>
          <view v-else class="incoming-avatar incoming-avatar-char">{{ inviterInfo.char }}</view>
        </view>
        <text class="incoming-name">{{ inviterInfo.name || inviterInfo.userId }}</text>
        <text class="inviting-text">邀请你多人通话…</text>
      </view>
      <view v-if="otherInvitees.length" class="incoming-others">
        <text class="incoming-others-title">还有{{ otherInvitees.length }}人参与通话</text>
        <view class="incoming-others-row">
          <view
            v-for="t in otherInvitees"
            :key="t.userId"
            class="incoming-others-item"
          >
            <view class="incoming-others-avatar">
              <image
                v-if="t.avatar"
                class="grid-avatar"
                :src="t.avatar"
                mode="aspectFill"
              ></image>
              <view v-else class="grid-avatar grid-avatar-char incoming-others-char">{{ t.char }}</view>
            </view>
            <text class="incoming-others-name">{{ t.name }}</text>
          </view>
        </view>
      </view>
    </view>

    <!-- 群聊：主叫等待 / 已接通 用宫格头像布局 -->
    <view v-if="isGroup && !isRinging && (isCalling || isConnected)" class="group-grid" :class="gridClass">
      <view v-if="isConnected" class="group-timer">
        <text>{{ durationText }}</text>
      </view>
      <view class="grid-body" :style="gridBodyStyle">
        <view
          v-for="t in gridMembers"
          :key="t.userId"
          class="grid-tile"
          :class="{ speaking: t.speaking, left: t.status === 'left' }"
          :style="gridTileStyle"
        >
          <view class="grid-avatar-wrap" :style="{ width: gridLayout.avatarSize + 'rpx', height: gridLayout.avatarSize + 'rpx' }">
            <image
              v-if="t.avatar"
              class="grid-avatar"
              :src="t.avatar"
              mode="aspectFill"
              :style="{ width: gridLayout.avatarSize + 'rpx', height: gridLayout.avatarSize + 'rpx' }"
            ></image>
            <view
              v-else
              class="grid-avatar grid-avatar-char"
              :style="avatarCharStyle"
            >{{ t.char }}</view>
            <view class="grid-status-dot" :class="'st-' + t.status"></view>
          </view>
          <text class="grid-name">{{ t.isSelf ? '我' : (t.name || t.userId) }}</text>
          <text v-if="t.speaking" class="grid-speaking">说话中</text>
          <text v-else-if="t.status === 'waiting'" class="grid-status-text">等待接听</text>
          <text v-else-if="t.status === 'left'" class="grid-status-text">已离开</text>
        </view>
      </view>
    </view>

    <!-- 视频背景层（仅视频通话） -->
    <view v-if="isVideo" class="video-layer">
      <view v-for="uid in remoteUsers" :key="uid" class="remote-box">
        <!-- #ifndef H5 -->
        <view :ref="'rv_' + uid" class="remote-video"></view>
        <!-- #endif -->
        <!-- #ifdef H5 -->
        <view v-if="remoteVideo[uid]" :ref="'rv_' + uid" class="remote-video"></view>
        <!-- #endif -->
      </view>
      <!-- #ifndef H5 -->
      <view v-if="cameraOn" ref="localView" class="local-window"></view>
      <!-- #endif -->
      <!-- #ifdef H5 -->
      <video v-if="cameraOn" ref="localVideo" class="local-window" muted autoplay playsinline></video>
      <!-- #endif -->
      <view v-if="!cameraOn && !hasRemoteVideo && !isGroup" class="video-fallback">
        <image v-if="peerAvatar" class="avatar avatar-lg" :src="peerAvatar" mode="aspectFill"></image>
        <view v-else class="avatar avatar-lg">{{ firstChar }}</view>
      </view>
      <view class="video-vignette"></view>
      <!-- 视频：昵称 / 邀请语 / 计时（仅单聊显示；群聊计时已上移至顶部） -->
      <view v-if="!isGroup" class="video-info">
        <text class="peer-name">{{ peerName || '对方' }}</text>
        <text class="sub-text">{{ subText }}</text>
      </view>
    </view>

    <!-- 语音背景：深色径向渐变 + 大头像虚化氛围 -->
    <view v-if="!isVideo" class="voice-bg">
      <view class="bg-avatar">{{ firstChar }}</view>
    </view>

    <!-- 语音：大头像 + 头像下方信息（仅单聊显示；群聊改用微信式布局） -->
    <view v-if="!isVideo && !isGroup" class="voice-avatar-wrap">
      <view class="avatar-ring" :class="{ pulse: isRinging || isCalling }">
        <image v-if="peerAvatar" class="avatar avatar-lg" :src="peerAvatar" mode="aspectFill"></image>
        <view v-else class="avatar avatar-lg">{{ firstChar }}</view>
      </view>
      <view class="call-info">
        <text class="peer-name">{{ peerName || '对方' }}</text>
        <text class="sub-text">{{ subText }}</text>
      </view>
    </view>

    <!-- 结束态居中提示 -->
    <view v-if="isEnded" class="ended-mask">
      <text class="ended-text">{{ endReasonText }}</text>
    </view>

    <!-- 底部操作区 -->
    <view v-if="!isEnded" class="bottom-area">
      <!-- 语音通话接通后：挂断居中（偏大），静音/免提放两边 -->
      <block v-if="isConnected && !isVideo">
        <view class="call-actions">
          <view class="action ctrl" @tap="toggleMute">
            <view class="action-circle" :class="{ off: micMuted }">
              <image
                class="action-icon"
                :src="micMuted ? '/static/im/jy.png' : '/static/im/mkf.png'"
                mode="aspectFit"
              />
            </view>
            <text class="action-label">{{ micMuted ? '已静音' : '静音' }}</text>
          </view>
          <view class="action ctrl hangup-ctrl" @tap="onEnd">
            <view class="hangup-btn-big" hover-class="btn-hover">
              <image class="hangup-icon" :src="callIcons.hangup" mode="aspectFit" />
            </view>
            <text class="action-label">挂断</text>
          </view>
          <view class="action ctrl" @tap="toggleSpeaker">
            <view class="action-circle" :class="{ off: !speakerOn }">
              <image
                class="action-icon"
                :src="speakerOn ? '/static/im/mt.png' : '/static/im/tt.png'"
                mode="aspectFit"
              />
            </view>
            <text class="action-label">{{ speakerOn ? '免提中' : '免提' }}</text>
          </view>
        </view>
      </block>

      <!-- 视频通话接通后：保持原控制条 + 挂断 -->
      <block v-else-if="isConnected">
        <view class="ctrl-row">
          <view class="ctrl" @tap="toggleMute">
            <view class="ctrl-circle" :class="{ off: micMuted }"><text>{{ micMuted ? '静音中' : '静音' }}</text><image :src="micMuted? 'static/im/jy.png' : 'static/im/mkf.png'" mode="aspectFit" /></view>
            <text class="ctrl-label">{{ micMuted ? '已静音' : '静音' }}</text>
          </view>
          <view class="ctrl" @tap="toggleSpeaker">
            <view class="ctrl-circle" :class="{ off: !speakerOn }"><text>{{ speakerOn ? '免提' : '听筒' }}</text><image :src="speakerOn? 'static/im/mt.png' : 'static/im/tt.png'" mode="aspectFit" /></view>
            <text class="ctrl-label">{{ speakerOn ? '免提中' : '免提' }}</text>
          </view>
          <view class="ctrl" @tap="toggleCamera">
            <view class="ctrl-circle" :class="{ off: !cameraOn }"><text>{{ cameraOn ? '摄像' : '关闭' }}</text></view>
            <text class="ctrl-label">{{ cameraOn ? '摄像头' : '已关闭' }}</text>
          </view>
          <view class="ctrl" @tap="switchCamera">
            <view class="ctrl-circle"><text>翻转</text></view>
            <text class="ctrl-label">翻转</text>
          </view>
          <view class="ctrl" @tap="minimize">
            <view class="ctrl-circle"><text>收起</text></view>
            <text class="ctrl-label">最小化</text>
          </view>
        </view>
        <view class="hangup-btn" hover-class="btn-hover" @tap="onEnd"><image class="btn-icon" :src="callIcons.hangup" mode="aspectFit" /></view>
      </block>

      <!-- 来电：接听 / 拒绝 -->
      <view v-else-if="isRinging" class="ring-row">
        <view class="ring-group">
          <view class="ring-btn reject" hover-class="btn-hover" @tap="onEnd"><image class="btn-icon" :src="callIcons.hangup" mode="aspectFit" /></view>
          <text class="ring-label">拒绝</text>
        </view>
        <view class="ring-group">
          <view class="ring-btn accept" hover-class="btn-hover" @tap="onAccept"><image class="btn-icon" :src="callIcons.accept" mode="aspectFit" /></view>
          <text class="ring-label">接听</text>
        </view>
      </view>

      <!-- 主叫等待 / 正在接通：挂断 -->
      <view v-else class="hangup-wrap">
        <view class="hangup-btn-big" hover-class="btn-hover" @tap="onEnd">
          <image class="hangup-icon" :src="callIcons.hangup" mode="aspectFit" />
        </view>
      </view>
    </view>
  </view>
</template>

<script>
import { mapState, mapGetters } from 'vuex';
import getCallManager from '@/utils/im/call/manager';
import getRtc from '@/utils/im/call/rtc';
import messageBiz from '@/utils/im/message';
import { CALL_STATE, CALL_ROLE, CALL_END_REASON } from '@/utils/im/call/constant';

export default {
  data() {
    return {
      statusBarHeight: 20,
      // 屏幕信息，用于群聊宫格自适应计算（rpx 比例在 mounted/onLoad 初始化）
      screenInfo: { width: 375, height: 667, rpxRatio: 2 },
      // 语音通话操作按钮图标
      callIcons: {
        muteOff: '/static/im/mt.png', // 静音：未静音状态（麦克风）
        muteOn: '/static/im/jy.png', // 静音：已静音（麦克风+斜线）
        speakerOff: '/static/im/mkf.png', // 免提：未开启（听筒）
        speakerOn: '/static/im/tt.png', // 免提：已开启（扬声器）
        hangup: '/static/im/call-no.png', // 挂断
        accept: '/static/im/call-yes.png', // 接听
      },
    };
  },
  computed: {
    ...mapState('call', [
      'status', 'callType', 'peerName', 'peerId', 'micMuted', 'speakerOn',
      'cameraOn', 'endReason', 'members', 'remoteVideo', 'remoteAudio', 'speaking', 'convType', 'role',
    ]),
    ...mapGetters('call', ['isRinging', 'isConnected', 'isCalling', 'isEnded', 'isVideo', 'isGroup', 'durationText']),
    firstChar() {
      const n = this.peerName || this.peerId || '#';
      return String(n).substring(0, 1).toUpperCase();
    },
    // 单聊对方真实头像（语音大头像 / 视频 fallback 用）
    peerAvatar() {
      if (this.isGroup || !this.peerId) return '';
      const mgr = this.mgr();
      const profile = mgr.resolveProfile(this.peerId);
      return profile.avatar || '';
    },
    remoteUsers() {
      if (this.isGroup) return (this.members || []).map((m) => m.userId);
      return this.peerId ? [this.peerId] : [];
    },
    hasRemoteVideo() {
      if (!this.isVideo) return false;
      return Object.keys(this.remoteVideo || {}).some((k) => this.remoteVideo[k]);
    },
    subText() {
      if (this.isEnded) return '';
      if (this.isRinging) return '邀请你' + (this.isVideo ? '视频' : '语音') + '通话';
      if (this.isCalling) return '正在等待对方接听…';
      if (this.status === CALL_STATE.CONNECTING) return '正在接通…';
      if (this.isConnected) return this.durationText;
      return '';
    },
    // 群聊顶部成员条：每人头像 + 各自接通状态 + 说话高亮
    memberTiles() {
      if (!this.isGroup) return [];
      const mgr = this.mgr();
      const myId = messageBiz.myId();
      const list = (this.members || []).slice();
      // 保证本端用户始终在首位
      if (!list.some((m) => m.userId === myId)) {
        list.unshift({ userId: myId, name: '我', state: 'connected' });
      }
      return list.map((m) => {
        const profile = mgr.resolveProfile(m.userId);
        const isSelf = m.userId === myId;
        let status = 'waiting';
        if (isSelf) status = 'connected';
        else if (m.state === 'connected' || this.remoteAudio[m.userId]) status = 'connected';
        else if (m.state === 'leaved' || m.state === 'reject') status = 'left';
        const speaking = !!this.speaking[m.userId] && status === 'connected';
        const char = String(profile.name || m.userId || '#').substring(0, 1).toUpperCase();
        return {
          userId: m.userId,
          isSelf,
          avatar: profile.avatar || '',
          name: profile.name,
          char,
          status,
          speaking,
        };
      });
    },
    // 群聊响铃态：邀请人（主叫）信息
    inviterInfo() {
      if (!this.isGroup) return null;
      const mgr = this.mgr();
      const uid = this.$store.state.call.inviter || '';
      if (!uid) return null;
      const profile = mgr.resolveProfile(uid);
      const char = String(profile.name || uid || '#').substring(0, 1).toUpperCase();
      return { userId: uid, avatar: profile.avatar || '', name: profile.name || '', char };
    },
    // 群聊响铃态：除邀请人外的其他参与者（包含自己）。
    // 必须用 stripUidPrefix 比较：服务端 members.userId 与 inviter/myId 可能一个带 user_ 前缀一个不带。
    otherInvitees() {
      if (!this.isGroup) return [];
      const mgr = this.mgr();
      const inviterId = messageBiz.stripUidPrefix(this.$store.state.call.inviter || '');
      const myId = messageBiz.stripUidPrefix(messageBiz.myId() || '');
      return (this.members || [])
        .filter((m) => {
          const pid = messageBiz.stripUidPrefix(m.userId);
          if (!pid || pid === inviterId) return false;
          // 自己始终显示（哪怕 state=invited/connected）
          if (pid === myId) return true;
          // 其他受邀者：仅显示仍在通话流程中（被叫响铃时基本都 invited）
          const s = m.state;
          return !s || s === 'invited' || s === 'ringing' || s === 'accepted' || s === 'connected' || s === 'joined';
        })
        .map((m) => {
          const profile = mgr.resolveProfile(m.userId);
          const isSelf = messageBiz.stripUidPrefix(m.userId) === myId;
          const displayName = isSelf ? '我' : (profile.name || messageBiz.stripUidPrefix(m.userId) || '');
          const char = String(displayName || '#').substring(0, 1).toUpperCase();
          return { userId: m.userId, avatar: profile.avatar || '', name: displayName, char };
        });
    },
    // 群聊宫格成员（含自己）：用于接通后 / 主叫等待中
    gridMembers() {
      if (!this.isGroup) return [];
      const mgr = this.mgr();
      const myId = messageBiz.myId();
      const list = (this.members || []).slice();
      // 保证本端用户在宫格里
      if (!list.some((m) => messageBiz.stripUidPrefix(m.userId) === messageBiz.stripUidPrefix(myId))) {
        list.unshift({ userId: myId, name: '我', state: 'connected' });
      }
      // 归一化 remoteAudio / speaking 的 key（TRTC 回调 userId 可能带 user_ 前缀，与 members 不一致）
      const remoteAudioMap = {};
      Object.keys(this.remoteAudio || {}).forEach((k) => {
        remoteAudioMap[messageBiz.stripUidPrefix(k)] = this.remoteAudio[k];
      });
      const speakingMap = {};
      Object.keys(this.speaking || {}).forEach((k) => {
        speakingMap[messageBiz.stripUidPrefix(k)] = this.speaking[k];
      });
      return list.map((m) => {
        const profile = mgr.resolveProfile(m.userId);
        const isSelf = messageBiz.stripUidPrefix(m.userId) === messageBiz.stripUidPrefix(myId);
        const uidNorm = messageBiz.stripUidPrefix(m.userId);
        let status = 'waiting';
        if (isSelf) status = 'connected';
        else if (m.state === 'connected' || m.state === 'joined' || m.state === 'accepted' || remoteAudioMap[uidNorm]) status = 'connected';
        else if (m.state === 'leaved' || m.state === 'reject' || m.state === 'left' || m.state === 'timeout') status = 'left';
        const speaking = !!speakingMap[uidNorm] && status === 'connected';
        const displayName = isSelf ? '我' : (profile.name || uidNorm || '');
        const char = String(displayName || '#').substring(0, 1).toUpperCase();
        return {
          userId: m.userId, isSelf, avatar: profile.avatar || '', name: displayName, char, status, speaking,
        };
      }).filter((t) => t.status !== 'left');
    },
    // 群聊宫格类名：按人数选择布局
    gridClass() {
      const n = this.gridMembers.length;
      if (n <= 1) return 'grid-1';
      if (n === 2) return 'grid-2';
      if (n === 3) return 'grid-3';
      if (n === 4) return 'grid-4';
      return 'grid-many';
    },
    // 群聊宫格自适应布局：根据屏幕高度和人数计算头像大小、列数、tile 尺寸，避免撑出底部操作区
    gridLayout() {
      const n = this.gridMembers.length || 1;
      const { height, rpxRatio } = this.screenInfo;
      const screenH = Math.floor(height * rpxRatio);
      const statusBarH = Math.floor(this.statusBarHeight * rpxRatio);
      // 顶部预留、计时/邀请提示高度、底部操作区预留
      const topReserve = 80;
      const timerH = this.isConnected ? 60 : 0;
      const hintH = this.isRinging ? 90 : 0;
      // 底部操作区高度：响铃态只有接听/拒绝约 320rpx；主叫等待/已接通约 480~540rpx
      const bottomReserve = this.isRinging ? 320 : (this.isConnected ? 540 : 360);
      const availableH = Math.max(200, screenH - statusBarH - topReserve - timerH - hintH - bottomReserve);
      // 列数：人少用大图，人多用多列
      let cols = 2;
      if (n === 1) cols = 1;
      else if (n === 2) cols = 2;
      else if (n <= 6) cols = 3;
      else cols = 4;
      // 行数
      const rows = Math.ceil(n / cols);
      // 每个 tile 最大高度
      const maxTileH = Math.floor(availableH / rows);
      // 文字区域高度
      const textH = 70;
      // 容器可用宽：.group-grid 有左右 padding 各 30rpx（合计 60），需从 750 中扣除，
      // 否则按 750/cols 算出的 tile 宽度会超出容器导致换行（如 2 人时被挤成上下两排）
      const GRID_PAD = 60;
      const containerW = 750 - GRID_PAD;
      // 头像尺寸
      const avatarByH = Math.max(60, maxTileH - textH);
      // 列宽限制：相邻头像间距 24rpx，tile 内边距各 12rpx
      const colWidth = Math.floor(containerW / cols) - 48;
      // 头像封顶：避免人少时头像过大（仅作上限，保持与人数多时一致的密度感）
      const AVATAR_MAX = 160;
      const avatarSize = Math.min(avatarByH, colWidth, AVATAR_MAX);
      // tile 高度取内容高度和最大高度的较小值
      const tileSize = Math.min(maxTileH, avatarSize + textH);
      return { cols, rows, avatarSize, tileSize, availableH, containerW };
    },
    gridBodyStyle() {
      return {
        display: 'flex',
        flexDirection: 'row',
        flexWrap: 'wrap',
        alignContent: 'center',
        justifyContent: 'center',
        width: '100%',
        maxHeight: this.gridLayout.availableH + 'rpx',
        margin: '-12rpx',
      };
    },
    gridTileStyle() {
      const { avatarSize, tileSize, cols, containerW } = this.gridLayout;
      return {
        width: Math.floor(containerW / cols - 48) + 'rpx',
        height: tileSize + 'rpx',
        minHeight: (avatarSize + 70) + 'rpx',
        margin: '12rpx',
      };
    },
    avatarCharStyle() {
      const s = this.gridLayout.avatarSize;
      return {
        width: s + 'rpx',
        height: s + 'rpx',
        lineHeight: s + 'rpx',
        fontSize: Math.floor(s * 0.4) + 'rpx',
      };
    },
    endBtnText() {
      return this.isCalling ? '取消' : '挂断';
    },
    // 统一按主叫/被叫视角生成结束原因文案
    endReasonText() {
      const r = this.endReason;
      const I = CALL_ROLE.CALLEE; // 被叫视角（自己）
      const isCallee = this.role === I;
      // 主叫（我打给别人）视角文案
      const callerMap = {
        finish: '通话结束', cancel: '已取消', reject: '对方已拒绝',
        busy: '对方忙线中', hangup: '通话结束',
        leave: '通话结束', error: '通话异常', timeout: '对方未接听',
      };
      // 被叫（别人打给我）视角文案
      const calleeMap = {
        finish: '通话结束', cancel: '对方已取消', reject: '已拒绝',
        busy: '对方忙线中', hangup: '通话结束',
        leave: '通话结束', error: '通话异常', timeout: '未接听电话',
      };
      const map = isCallee ? calleeMap : callerMap;
      return map[r] || '通话结束';
    },
  },
  methods: {
    mgr() { return getCallManager(); },
    _notifyRing() {
      // #ifndef H5
      if (uni.vibrateLong) { try { uni.vibrateLong(); } catch (e) {} }
      // #endif
    },
    rtc() { return getRtc(); },
    toggleMute() { this.mgr().toggleMute(); },
    toggleSpeaker() { this.mgr().toggleSpeaker(); },
    switchCamera() { this.mgr().switchCamera(); },
    minimize() { this.mgr().minimize(); },
    toggleCamera() {
      const next = !this.cameraOn;
      if (next) this._startLocalView();
      else {
        const rtc = this.rtc();
        if (rtc && rtc.stopLocalPreview) rtc.stopLocalPreview();
      }
      this.$store.commit('call/SET', { cameraOn: next });
    },
    onEnd() {
      const m = this.mgr();
      if (this.isRinging) m.reject();
      else if (this.isCalling) m.cancel();
      else m.hangup();
    },
    onAccept() {
      this.mgr().accept();
    },
    _startLocalView() {
      const rtc = this.rtc();
      if (!rtc) return;
      // #ifndef H5
      if (this.$refs.localView) rtc.startLocalPreview(this.$refs.localView);
      // #endif
      // #ifdef H5
      if (this.$refs.localVideo) rtc.attachLocalView(this.$refs.localVideo);
      // #endif
    },
    attachVideo() {
      const rtc = this.rtc();
      if (!rtc || !this.isVideo) return;
      if (this.cameraOn) this._startLocalView();
      (this.remoteUsers || []).forEach((uid) => {
        if (!this.remoteVideo[uid]) return;
        let el = this.$refs['rv_' + uid];
        el = Array.isArray(el) ? el[0] : el;
        if (!el) return;
        // #ifndef H5
        rtc.startRemoteView(uid, el);
        // #endif
        // #ifdef H5
        rtc.attachRemoteView(uid, el);
        // #endif
      });
    },
  },
  watch: {
    isRinging(v) { if (v) this._notifyRing(); },
    isConnected(v) { if (v && this.isVideo) this.$nextTick(() => this.attachVideo()); },
    remoteVideo: {
      deep: true,
      handler() { if (this.isVideo && this.isConnected) this.$nextTick(() => this.attachVideo()); },
    },
    isEnded(v) {
      if (v) setTimeout(() => {
        uni.navigateBack({
          delta: 1,
          // 兜底：页面栈无页面可返回（如通知点击冷启动直接进入通话页、群通话结束后
          // 首页栈被清空）时，回落到商信会话列表，避免残留「只有对端+挂断」的空通话界面。
          fail: () => {
            uni.reLaunch({ url: '/pages/im/index', fail: () => {} });
          },
        });
      }, 1200);
    },
  },
  onLoad() {
    // #ifdef APP-PLUS
    if (typeof plus !== 'undefined' && plus.navigator) {
      try { this.statusBarHeight = plus.navigator.getStatusbarHeight(); } catch (e) {}
    }
    // #endif
    try {
      const sys = uni.getSystemInfoSync();
      this.screenInfo = {
        width: sys.windowWidth,
        height: sys.windowHeight,
        rpxRatio: 750 / sys.windowWidth,
      };
    } catch (e) {}
  },
  mounted() {
    if (this.isVideo && this.isConnected) this.$nextTick(() => this.attachVideo());
  },
  onBackPress(options) {
    if (options && options.from === 'navigateBack') return false;
    this.mgr().minimize();
    return true;
  },
  onShow() {
    // 页面重新回到前台可见时，只要通话仍进行且页面未结束，就恢复 pageOpened=true，
    // 隐藏悬浮球。修复：App 切后台（按 Home/锁屏/来电打断）会触发 onHide 把
    // pageOpened 置 false，若不恢复，悬浮球会「无缘无故」盖在仍然打开的通话页上。
    if (this.mgr().state.active && !this.isEnded) {
      this.$store.commit('call/SET', { minimized: false, pageOpened: true });
    }
  },
  onHide() {
    // 页面不可见（切后台/被覆盖）时，通话仍进行则置 pageOpened=false，
    // 悬浮球作为重新进入通话的入口。注意：不置 minimized=true——
    // 那是用户主动最小化（minimize()）的语义，切后台不算主动最小化。
    if (this.mgr().state.active && !this.isEnded) {
      this.$store.commit('call/SET', { pageOpened: false });
    }
  },
  onUnload() {
    if (this.mgr().state.active && !this.isEnded) {
      this.$store.commit('call/SET', { pageOpened: false });
    }
  },
};
</script>

<style scoped>
.call-page {
  position: relative;
  width: 100%;
  height: 100vh;
  background-color: #0b0d11;
  background: radial-gradient(circle at 50% 28%, #2a3b33 0%, #1a1f28 45%, #0b0d11 100%);
  display: flex;
  flex-direction: column;
  align-items: center;
  color: #fff;
}
.status-bar { width: 100%; }

/* —— 单聊顶部通话计时 —— */
.call-timer-top {
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  z-index: 7;
  display: flex;
  justify-content: center;
  padding-top: 16rpx;
  font-size: 34rpx;
  color: rgba(255, 255, 255, 0.92);
  font-weight: 600;
  letter-spacing: 2rpx;
}

/* 接通状态圆点：实心绿=已接通；空心橙环闪烁=等待接通；灰=已离开 */
.st-connected {
  background: #07c160;
  border: 3rpx solid #0b0d11;
  box-shadow: 0 0 8rpx rgba(7, 193, 96, 0.55);
}
.st-waiting {
  background: transparent;
  border: 3rpx solid #f0a020;
  animation: dot-pulse 1.4s ease-in-out infinite;
}
.st-left {
  background: #5a5f69;
  border: 3rpx solid #0b0d11;
  opacity: 0.7;
}
@keyframes dot-pulse {
  0%, 100% { box-shadow: 0 0 0 0 rgba(240, 160, 32, 0.55); }
  50% { box-shadow: 0 0 0 6rpx rgba(240, 160, 32, 0); }
}

/* —— 视频层 —— */
.video-layer { position: absolute; top: 0; left: 0; right: 0; bottom: 0; z-index: 1; }
.remote-box { position: absolute; top: 0; left: 0; right: 0; bottom: 0; }
.remote-video { width: 100%; height: 100%; background: #000; }
.local-window {
  position: absolute;
  top: 120rpx;
  right: 30rpx;
  width: 180rpx;
  height: 250rpx;
  border-radius: 16rpx;
  background: #000;
  z-index: 5;
  overflow: hidden;
  box-shadow: 0 6rpx 20rpx rgba(0, 0, 0, 0.4);
}
.video-fallback {
  position: absolute;
  top: 0; left: 0; right: 0; bottom: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  background: radial-gradient(circle at 50% 28%, #2a3b33 0%, #1a1f28 45%, #0b0d11 100%);
}
.video-vignette {
  position: absolute;
  top: 0; left: 0; right: 0; bottom: 0;
  pointer-events: none;
  background: linear-gradient(180deg, rgba(0,0,0,0.45) 0%, rgba(0,0,0,0) 25%, rgba(0,0,0,0) 60%, rgba(0,0,0,0.55) 100%);
}

/* —— 语音背景氛围 —— */
.voice-bg {
  position: absolute;
  top: 0; left: 0; right: 0; bottom: 0;
  z-index: 0;
  display: flex;
  align-items: flex-start;
  justify-content: center;
  overflow: hidden;
}
.bg-avatar {
  position: absolute;
  top: 12%;
  width: 460rpx;
  height: 460rpx;
  border-radius: 50%;
  background: linear-gradient(135deg, rgba(52,208,88,0.55), rgba(7,193,96,0.35));
  color: transparent;
  display: flex;
  align-items: center;
  justify-content: center;
  filter: blur(80rpx);
  opacity: 0.65;
}

/* —— 头像 —— */
.voice-avatar-wrap {
  position: absolute;
  top: 18%;
  left: 0; right: 0;
  z-index: 2;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
}
.avatar {
  background: linear-gradient(135deg, #34d058, #07c160);
  color: #fff;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  overflow: hidden;
}
.avatar image { width: 100%; height: 100%; display: block; border-radius: 50%; }
.avatar-lg { width: 240rpx; height: 240rpx; font-size: 110rpx; }
.avatar-ring { position: relative; display: flex; align-items: center; justify-content: center; }
.avatar-ring.pulse::after {
  content: '';
  position: absolute;
  width: 240rpx; height: 240rpx;
  border-radius: 50%;
  border: 2rpx solid rgba(7, 193, 96, 0.6);
  animation: ring-pulse 1.8s ease-out infinite;
}
@keyframes ring-pulse {
  0% { transform: scale(1); opacity: 0.8; }
  100% { transform: scale(1.55); opacity: 0; }
}

/* —— 头像下方信息（昵称 / 邀请语 / 计时） —— */
.call-info {
  display: flex;
  flex-direction: column;
  align-items: center;
  margin-top: 44rpx;
  z-index: 5;
}
.video-info {
  position: absolute;
  left: 0; right: 0;
  top: 56%;
  z-index: 6;
  display: flex;
  flex-direction: column;
  align-items: center;
}
.peer-name { font-size: 46rpx; font-weight: 600; letter-spacing: 1rpx; text-shadow: 0 2rpx 8rpx rgba(0,0,0,0.45); }
.sub-text { font-size: 28rpx; color: #c7cad2; margin-top: 14rpx; text-shadow: 0 2rpx 8rpx rgba(0,0,0,0.45); }

/* —— 结束态 —— */
.ended-mask {
  position: absolute;
  top: 0; left: 0; right: 0; bottom: 0;
  z-index: 8;
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(0, 0, 0, 0.35);
}
.ended-text { font-size: 36rpx; color: #fff; font-weight: 500; }

/* —— 底部操作 —— */
.bottom-area {
  position: absolute;
  bottom: 0;
  left: 0; right: 0;
  z-index: 5;
  display: flex;
  flex-direction: column;
  align-items: center;
  padding-bottom: 90rpx;
}

/* 语音通话：最小化按钮（固定左上角，不侵入状态栏、不遮挡头像） */
.minimize-fixed {
  position: fixed;
  left: 30rpx;
  width: 56rpx;
  height: 56rpx;
  border-radius: 14rpx;
  background: rgba(255, 255, 255, 0.12);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 10;
}
.minimize-fixed .minimize-icon {
  color: #fff;
  font-size: 30rpx;
  line-height: 1;
}

/* 语音通话：底部一字排 — 静音 / 挂断(居中偏大) / 免提 */
.call-actions {
  display: flex;
  flex-direction: row;
  align-items: flex-end;
  justify-content: center;
  width: 100%;
}
.call-actions .action { margin: 0 0; }
.call-actions .hangup-ctrl { margin-bottom: 0; }
.action-circle {
  width: 120rpx;
  height: 120rpx;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.16);
  display: flex;
  align-items: center;
  justify-content: center;
}
.action-circle.off { background: #ffffff; }
.action-icon { width: 60rpx; height: 60rpx; }
.action-label { font-size: 22rpx; color: #c7cad2; margin-top: 16rpx; text-align: center; }

.hangup-btn-big {
  width: 150rpx;
  height: 150rpx;
  border-radius: 50%;
  background: #fa5151;
  display: flex;
  align-items: center;
  justify-content: center;
  margin: 0 50rpx;
  box-shadow: 0 8rpx 24rpx rgba(250, 81, 81, 0.4);
}
.hangup-icon { width: 80rpx; height: 80rpx; }
.btn-icon { width: 80rpx; height: 80rpx; }

.ctrl-row {
  display: flex;
  flex-direction: row;
  flex-wrap: wrap;
  justify-content: center;
  margin-bottom: 40rpx;
}
.ctrl {
  display: flex;
  flex-direction: column;
  align-items: center;
  margin: 0 24rpx 30rpx;
}
.ctrl-circle {
  width: 116rpx;
  height: 116rpx;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.16);
  color: #fff;
  font-size: 24rpx;
  display: flex;
  align-items: center;
  justify-content: center;
  text-align: center;
}
.ctrl-circle.off { background: #fa5151; }
.ctrl-label { font-size: 22rpx; color: #c7cad2; margin-top: 12rpx; }

.hangup-wrap { display: flex; align-items: center; justify-content: center; }
.hangup-btn {
  width: 150rpx;
  height: 150rpx;
  border-radius: 50%;
  background: #fa5151;
  display: flex;
  align-items: center;
  justify-content: center;
}
.hangup-btn text { color: #fff; font-size: 32rpx; font-weight: 600; }

.ring-row { display: flex; flex-direction: row; justify-content: center; }
.ring-group { display: flex; flex-direction: column; align-items: center; margin: 0 50rpx; }
.ring-btn {
  width: 150rpx;
  height: 150rpx;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
}
.ring-btn text { color: #fff; font-size: 30rpx; font-weight: 600; }
.ring-btn.reject { background: #fa5151; }
.ring-btn.accept { background: #07c160; }
.ring-label { font-size: 24rpx; color: #c7cad2; margin-top: 14rpx; }
.btn-hover { opacity: 0.85; }

/* —— 群聊被叫来电屏：微信式纵向布局 —— */
.group-incoming {
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  bottom: 0;
  z-index: 4;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 30rpx;
  padding-top: 200rpx;
  padding-bottom: 360rpx;
  pointer-events: none;
  box-sizing: border-box;
}
.incoming-inviter {
  display: flex;
  flex-direction: column;
  align-items: center;
  margin-bottom: 60rpx;
}
.incoming-avatar-wrap {
  width: 200rpx;
  height: 200rpx;
  border-radius: 50%;
  overflow: hidden;
  background: linear-gradient(135deg, #34d058, #07c160);
  display: flex;
  align-items: center;
  justify-content: center;
  box-sizing: border-box;
  margin-bottom: 24rpx;
  box-shadow: 0 8rpx 24rpx rgba(0, 0, 0, 0.4);
}
.incoming-avatar {
  width: 200rpx;
  height: 200rpx;
  display: block;
  border-radius: 50%;
}
.incoming-avatar-char {
  color: #fff;
  font-size: 96rpx;
  font-weight: 700;
  text-align: center;
}
.incoming-name {
  font-size: 38rpx;
  font-weight: 600;
  color: #fff;
  text-shadow: 0 2rpx 8rpx rgba(0, 0, 0, 0.45);
  margin-bottom: 12rpx;
}
.inviting-text {
  font-size: 26rpx;
  color: rgba(255, 255, 255, 0.7);
}
.incoming-others {
  display: flex;
  flex-direction: column;
  align-items: center;
  width: 100%;
}
.incoming-others-title {
  font-size: 24rpx;
  color: rgba(255, 255, 255, 0.55);
  margin-bottom: 24rpx;
}
.incoming-others-row {
  display: flex;
  flex-direction: row;
  flex-wrap: wrap;
  justify-content: center;
  align-items: flex-start;
  max-width: 560rpx;
}
.incoming-others-item {
  display: flex;
  flex-direction: column;
  align-items: center;
  width: 120rpx;
  margin: 0 12rpx 16rpx;
}
.incoming-others-avatar {
  width: 72rpx;
  height: 72rpx;
  border-radius: 50%;
  overflow: hidden;
  background: linear-gradient(135deg, #34d058, #07c160);
  display: flex;
  align-items: center;
  justify-content: center;
  box-sizing: border-box;
  margin-bottom: 8rpx;
}
.incoming-others-avatar .grid-avatar { width: 72rpx; height: 72rpx; border-radius: 50%; }
.incoming-others-char {
  width: 72rpx;
  height: 72rpx;
  line-height: 72rpx;
  font-size: 30rpx;
  color: #fff;
  font-weight: 700;
  text-align: center;
  border-radius: 50%;
}
.incoming-others-name {
  font-size: 22rpx;
  color: rgba(255, 255, 255, 0.85);
  max-width: 120rpx;
  text-align: center;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

/* —— 群聊宫格：主叫等待 / 已接通 —— */
.group-grid {
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  bottom: 0;
  z-index: 4;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 30rpx;
  padding-top: 120rpx;
  padding-bottom: 420rpx;
  pointer-events: none;
  box-sizing: border-box;
}
.group-timer {
  margin-bottom: 24rpx;
  font-size: 34rpx;
  color: rgba(255, 255, 255, 0.92);
  font-weight: 600;
  letter-spacing: 2rpx;
  text-align: center;
  flex-shrink: 0;
}
.invite-hint {
  display: flex;
  flex-direction: column;
  align-items: center;
  margin-bottom: 24rpx;
  flex-shrink: 0;
}
.invite-hint-name {
  font-size: 34rpx;
  font-weight: 600;
  color: #fff;
  text-shadow: 0 2rpx 8rpx rgba(0,0,0,0.45);
}
.invite-hint-sub {
  margin-top: 8rpx;
  font-size: 24rpx;
  color: rgba(255, 255, 255, 0.7);
}
.grid-body {
  display: flex;
  flex-wrap: wrap;
  align-content: center;
  justify-content: center;
  width: 100%;
  overflow: hidden;
}
.grid-tile {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: flex-start;
  transition: transform 0.18s ease;
  flex: 0 0 auto;
  box-sizing: border-box;
}
.grid-avatar-wrap {
  position: relative;
  border-radius: 50%;
  transition: transform 0.18s ease;
  overflow: hidden;
  flex-shrink: 0;
  background: linear-gradient(135deg, #34d058, #07c160);
  box-sizing: border-box;
  border: 2rpx solid rgba(255, 255, 255, 0.25);
}
.grid-avatar {
  border-radius: 50%;
  background: transparent;
}
.grid-avatar image { width: 100%; height: 100%; display: block; border-radius: 50%; }
.grid-avatar-char {
  border-radius: 50%;
  color: #fff;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
  text-align: center;
}
.grid-name {
  margin-top: 12rpx;
  font-size: 24rpx;
  color: rgba(255, 255, 255, 0.92);
  width: 100%;
  min-height: 34rpx;
  line-height: 34rpx;
  text-align: center;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  padding: 0 8rpx;
  box-sizing: border-box;
}
.grid-speaking {
  margin-top: 6rpx;
  font-size: 20rpx;
  color: #07c160;
  font-weight: 600;
  line-height: 1.2;
}
.grid-status-text {
  margin-top: 6rpx;
  font-size: 20rpx;
  color: rgba(255, 255, 255, 0.55);
  line-height: 1.2;
}
/* 接通状态圆点 */
.grid-status-dot {
  position: absolute;
  right: 2rpx;
  bottom: 2rpx;
  width: 24rpx;
  height: 24rpx;
  border-radius: 50%;
  box-sizing: border-box;
  border: 3rpx solid #0b0d11;
}
.grid-status-dot.st-connected {
  background: #07c160;
  box-shadow: 0 0 10rpx rgba(7, 193, 96, 0.55);
}
.grid-status-dot.st-waiting {
  background: transparent;
  border-color: #f0a020;
  animation: dot-pulse 1.4s ease-in-out infinite;
}
.grid-status-dot.st-left {
  background: #5a5f69;
  opacity: 0.7;
}
/* 说话高亮 */
.grid-tile.speaking .grid-avatar-wrap {
  transform: scale(1.06);
  border-color: #fff;
  box-shadow: 0 0 0 5rpx rgba(7, 193, 96, 0.9), 0 0 24rpx 6rpx rgba(7, 193, 96, 0.55);
}
.grid-tile.left .grid-avatar-wrap { opacity: 0.4; filter: grayscale(0.7); }
.grid-tile.left .grid-status-dot { display: none; }
</style>
