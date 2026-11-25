<template>
  <!-- 圆圆数字人形象（动图版）：直接播放整段人物动画，与 ai-avatar.vue（多图层合成）二选一使用。
       两套组件都保留，便于对比效果 —— 页面用 avatarMode 开关切换（见 pages/ai/index.vue）。 -->
  <view class="ai-avatar-gif" :class="{ 'gif-breath': breath }" :style="{ width: size + 'rpx', height: size + 'rpx' }">
    <image class="gif-img" src="/static/ai/avatar-anim.gif" mode="aspectFit" />
  </view>
</template>

<script>
/**
 * 动图形象组件
 *
 * ⚠️ 素材说明：static/ai/avatar-anim.gif 是 151 帧动图（240×240，每帧 100ms，无限循环），
 *    已用 scripts/key-avatar-bg.sh 逐帧抠掉浅绿底（GIF 只支持 1 位透明，边缘按 45% 阈值二值化）。
 *    换素材时如自带底色，先抠再用同名文件覆盖：
 *      bash scripts/key-avatar-bg.sh <源图> static/ai/avatar-anim.gif
 *
 * 接口与 ai-avatar.vue 保持一致（props / 方法同名），这样页面里两套组件可以直接对调，
 * 动图自身循环播放，因此这里的动作方法都是空实现。
 */
export default {
  name: 'ai-avatar-gif',
  props: {
    // 边长（rpx）：动图是正方形稿
    size: { type: Number, default: 240 },
    // idle / think / speak / listen（动图版不区分姿态，仅用于接口对齐）
    state: { type: String, default: 'idle' },
    // 与 ai-avatar.vue 同义：是否自动播放待机动作（动图常驻循环，此处仅作接口对齐）
    auto: { type: Boolean, default: true },
    // 是否开启轻微呼吸浮动（会话页小头像建议关闭，避免看起来在跳动）
    breath: { type: Boolean, default: true },
    // 与 ai-avatar.vue 同义（动图版无需单独触发）
    idleWave: { type: Boolean, default: true }
  },
  methods: {
    playWave() { },
    playNod() { },
    setTalking() { },
    blink() { }
  }
};
</script>

<style lang="less" scoped>
.ai-avatar-gif {
  position: relative;

  .gif-img {
    width: 100%;
    height: 100%;
    display: block;
  }

  // 轻微上下浮动，和图层版观感一致（默认高 0.8rpx 的呼吸）
  &.gif-breath {
    animation: gif-breathe 3.6s ease-in-out infinite;
  }
}

@keyframes gif-breathe {

  0%,
  100% {
    transform: translateY(0) scale(1);
  }

  50% {
    transform: translateY(-10rpx) scale(1.012);
  }
}
</style>
