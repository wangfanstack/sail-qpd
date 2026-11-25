<template>
  <view v-if="showBanner" class="grp-banner" hover-class="gb-hover" @tap="onJoin">
    <text class="gb-dot"></text>
    <text class="gb-text">{{ bannerText }}</text>
  </view>
</template>

<script>
import { mapState } from 'vuex';
import store from '@/store';
import getCallManager from '@/utils/im/call/manager';
import signaling from '@/utils/im/call/signaling';
import { CALL_TYPE, CONV_TYPE } from '@/utils/im/call/constant';

export default {
  name: 'call-group-banner',
  props: {
    convId: { type: String, default: '' },
    convType: { type: Number, default: 1 },
  },
  data() {
    return { activeCall: null, _prevActive: false, _unsub: null, _pollTimer: null };
  },
  computed: {
    ...mapState('call', { callActive: 'active', callConvId: 'convId', callType: 'callType', callStatus: 'status' }),
    // 本端正在进行（未必接通）且就在当前会话的通话 → 「恢复通话」入口
    localActive() {
      return !!(this.callActive && this.callConvId === this.convId && this.callStatus !== 'ended');
    },
    // 服务端返回的他人进行中通话（非本端）→ 「加入通话」入口。
    // 关键闸：本端若有任何进行中的通话（callActive），一律不视为他人通话——
    // 否则冷启动/进入会话时本端来电会被误判为「他人通话」而走 joinActive → 提示加入失败。
    // 本端通话的入口由悬浮球统一承担。
    remoteActive() {
      if (this.callActive) return false;
      return !!(this.activeCall && this.activeCall.call_id && this.activeCall.status !== 'ended');
    },
    // 通话类型文案：call_type 1=语音 2=视频（与契约一致）
    callTypeText() {
      const t = this.activeCall && this.activeCall.call_type;
      return t === CALL_TYPE.VIDEO ? '视频' : '语音';
    },
    // 参与人数：优先 member_count；缺失时退化为 members 长度
    memberCount() {
      const a = this.activeCall;
      if (!a) return 0;
      if (typeof a.member_count === 'number' && a.member_count > 0) return a.member_count;
      if (Array.isArray(a.members)) return a.members.length;
      return 1;
    },
    // 微信式文案：群聊「N人正在语音/视频通话」；单聊「正在语音/视频通话」。本端通话由悬浮球承担，此处只展示他人通话
    bannerText() {
      if (this.convType === CONV_TYPE.GROUP) {
        return `${this.memberCount}人正在${this.callTypeText}通话`;
      }
      return `正在${this.callTypeText}通话`;
    },
    showBanner() {
      // 本端进行中的通话由悬浮球提供入口，横幅只展示「他人进行中的通话」用于加入，
      // 避免与悬浮球重复（重贴）显示。
      return this.remoteActive;
    },
  },
  watch: {
    // 切换会话立即重新对账，避免上一会话的 activeCall 串到当前会话
    convId() { this.refresh(); },
    // 仅他人通话（远程）展示时才轮询人数；本端通话无需轮询（状态已在本地 store）
    remoteActive(v) { v ? this._startPoll() : this._stopPoll(); },
  },
  methods: {
    // 查询该会话是否已有进行中的通话（进会话/回到前台/切会话/通话结束对账时调用）
    async refresh() {
      try {
        const res = await signaling.getActive(this.convId);
        // 仅当服务端确实返回了进行中的通话（带 call_id）才展示横幅；空响应/异常一律清空，
        // 防止“真值但无通话”的脏数据导致横幅一直显示“通话中”。
        this.activeCall = (res && res.call_id) ? res : null;
      } catch (e) {
        this.activeCall = null;
      }
      // 被叫冷启动/未收到 invite（推送过期、WS 未补发）时：进入会话对账发现「打给我的单聊来电」
      // 但本端无通话状态 → 重建本地被叫状态，让悬浮球显示「接听语音」入口（而非仅靠横幅点错接口）。
      if (!this.callActive && this.activeCall && this.activeCall.conv_type === CONV_TYPE.SINGLE && this.activeCall.status !== 'ended') {
        getCallManager().restoreIncoming(this.activeCall, this.convId);
      }
    },
    onJoin() {
      // 本端进行中的通话（含未接通）→ 恢复通话页
      if (this.localActive) {
        getCallManager().resumeCall();
        return;
      }
      // 单聊进行中通话且本端无状态 → 这是打给我的来电，用 accept 接听（而非 join，否则「加入失败」）
      if (this.activeCall && this.activeCall.conv_type === CONV_TYPE.SINGLE) {
        getCallManager().acceptActive(this.convId);
        return;
      }
      // 群聊他人进行中通话 → 中途加入
      getCallManager().joinActive(this.convId);
    },
    _startPoll() {
      if (this._pollTimer) return;
      this._pollTimer = setInterval(() => { this.refresh(); }, 6000);
    },
    // 供聊天页 onHide 调用，避免后台空轮询
    stopPoll() { this._stopPoll(); },
    _stopPoll() {
      if (this._pollTimer) { clearInterval(this._pollTimer); this._pollTimer = null; }
    },
  },
  mounted() {
    this.refresh();
    this._prevActive = store.state.call.active;
    // 订阅通话状态机：通话结束（active 由 true→false）时重新对账，
    // 确保横幅在通话真正结束后消失。mounted 只跑一次，若不重查会一直显示“通话中”。
    // 仅在 active 跳变时刷新，避免通话中的每秒计时 mutation 触发频繁网络请求。
    this._unsub = store.subscribe((m, s) => {
      if (!m.type || m.type.indexOf('call/') !== 0) return;
      const nowActive = s.call.active;
      if (this._prevActive && !nowActive) this.refresh();
      this._prevActive = nowActive;
    });
    if (this.remoteActive) this._startPoll();
  },
  beforeUnmount() {
    this._stopPoll();
    if (this._unsub) { this._unsub(); this._unsub = null; }
  },
};
</script>

<style scoped>
.grp-banner {
  display: flex;
  flex-direction: row;
  align-items: center;
  justify-content: center;
  background: #07c160;
  padding: 14rpx 0;
}
.gb-hover { opacity: 0.9; }
.gb-dot {
  width: 16rpx;
  height: 16rpx;
  border-radius: 50%;
  background: #fff;
  margin-right: 12rpx;
}
.gb-text {
  font-size: 26rpx;
  color: #fff;
}
</style>
