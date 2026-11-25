<template>
  <view v-if="showBall" class="float-ball" hover-class="fb-hover" @tap="onTap">
    <text class="fb-icon">{{ ballText }}</text>
    <text v-if="isConnected" class="fb-dur">{{ durationText }}</text>
  </view>
</template>

<script>
import { mapState, mapGetters } from 'vuex';
import getCallManager from '@/utils/im/call/manager';
import { CALL_STATE } from '@/utils/im/call/constant';

export default {
  name: 'call-float-ball',
  computed: {
    ...mapState('call', ['active', 'minimized', 'pageOpened', 'status', 'callType']),
    ...mapGetters('call', ['durationText', 'isConnected']),
    showBall() {
      // 本端通话进行中（含未接通的呼叫/来电）且通话页未真正打开时显示入口。
      // 覆盖：最小化返回、手势返回、以及后台收到来电（navigateTo 失败→pageOpened 仍为 false）。
      return this.active && !this.pageOpened;
    },
    ballText() {
      const type = this.callType === 'video' ? '视频' : '语音';
      if (this.status === CALL_STATE.RINGING) return '接听' + type;
      if (this.status === CALL_STATE.CALLING) return '取消' + type;
      if (this.status === CALL_STATE.CONNECTING) return '接通中';
      return type + '通话';
    },
  },
  methods: {
    onTap() {
      // 恢复通话页（manager 会重新 navigateTo 到 call 页面），未接通也可恢复
      getCallManager().resumeCall();
    },
  },
};
</script>

<style scoped>
.float-ball {
  position: fixed;
  top: 12px;
  left: 12px;
  z-index: 9999;
  display: flex;
  align-items: center;
  padding: 4px 10px;
  background: #07c160;
  color: #fff;
  border-radius: 14px;
  font-size: 12px;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.2);
}
.fb-hover { opacity: 0.85; }
.fb-icon { font-weight: 600; }
.fb-dur { margin-left: 6px; opacity: 0.9; }
</style>
