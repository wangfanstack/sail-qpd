<template>
  <!-- 圆圆数字人形象：多图层 + CSS 动效（挥手 / 眨眼 / 说话 / 点头）
       图层为什么这么切：只有设计稿里的人像图，没有分层源文件，因此
       1) 挥手 = 五张「整幅人像」帧（以手腕为轴把手+小臂左右偏转，且把原手掌从底图抹掉后叠加，
          手掌抬起处留下的是真实背景）交替显示，帧常驻 DOM 用 opacity 切换，零闪烁；
          帧序列「中 → 偏左 → 最左 → 偏左 → 中 → 偏右 → 最右 → 偏右」，一轮约 1.2s，停一拍再继续。
       2) 头部 = 独立图层（底图里的头已抹掉），挥手时只让头轻微晃动，身体保持不动；
       3) 眨眼 = 眼部补丁；说话 = 嘴部补丁纵向缩放 —— 两个补丁都嵌在头部图层内，跟着头一起动。
       坐标全部按原图 160×186 的百分比标注，随容器等比缩放。 -->
  <view class="ai-avatar" :class="['is-' + state, { 'is-waving': waving, 'is-nodding': nodding }]"
    :style="{ width: size + 'rpx', height: height + 'rpx' }">
    <view class="av-inner" :class="{ 'av-breath': breath }">
      <view class="av-body">
        <image v-for="(src, i) in frames" :key="src" class="av-layer av-base" :class="{ 'av-hide': frame !== i }"
          :src="src" mode="scaleToFill" />
        <!-- 头部图层：band(36,8) 106×92；眨眼/说话补丁嵌在层内一起动 -->
        <view class="av-layer av-head" :class="{ 'av-head-sway': waving }" :style="{ animationDuration: wavePeriod }">
          <image class="av-head-img" src="/static/ai/avatar-head.png" mode="scaleToFill" />
          <!-- 眼部补丁：band(58,44) 62×26 → 相对头部图层 (22,36) 62×26 -->
          <image class="av-patch av-eyes" :class="{ 'av-on': blinking }" src="/static/ai/avatar-eyes.png"
            mode="scaleToFill" />
          <!-- 嘴部补丁：band(74,69) 28×18 → 相对头部图层 (38,61) 28×18 -->
          <image class="av-patch av-mouth" :class="{ 'av-talking': talking }" src="/static/ai/avatar-mouth.png"
            mode="scaleToFill" />
        </view>
      </view>
    </view>
  </view>
</template>

<script>
// 原图尺寸（与坐标百分比、补丁位置强相关，改动需同步 static/ai 下的切图）
const SRC_W = 160;
const SRC_H = 186;
// 挥手摆动序列：索引对应 frames 数组（0 中 / 1 偏左 / 2 最左 / 3 偏右 / 4 最右）
// 中→左→中→右 一个来回算一轮，一轮走完停一拍再继续，观感接近参考形象的「一直轻轻挥手」
const WAVE_SEQ = [0, 1, 2, 1, 0, 3, 4, 3];
const WAVE_STEP = 150; // 每一步时长（ms）
const WAVE_REST = 900; // 一轮结束后的停顿（ms）
// 头部摆动动画周期 = 挥手一轮 + 停顿，保证两者同步起止
// （ai-head-sway 关键帧里的 57% 即「挥手那一轮」的占比，改这里记得同步关键帧）
const WAVE_PERIOD = WAVE_SEQ.length * WAVE_STEP + WAVE_REST;

export default {
  name: 'ai-avatar',
  props: {
    // 宽（rpx），高度按原图比例自适应
    size: { type: Number, default: 320 },
    // idle 待机 / think 思考 / speak 说话 / listen 聆听
    state: { type: String, default: 'idle' },
    // 是否自动做待机小动作（眨眼、持续挥手）
    auto: { type: Boolean, default: true },
    // 是否开启「待机呼吸」上下浮动（会话页小头像建议关闭，避免看起来在跳动）
    breath: { type: Boolean, default: true },
    // 待机时是否持续挥手（小尺寸场景可关掉，只保留对话触发的挥手）
    idleWave: { type: Boolean, default: true }
  },
  data() {
    return {
      // 人像帧：0 中位 / 1 偏左 / 2 最左 / 3 偏右 / 4 最右
      frames: [
        '/static/ai/avatar.png',
        '/static/ai/avatar-wave-l2.png',
        '/static/ai/avatar-wave-l.png',
        '/static/ai/avatar-wave-r2.png',
        '/static/ai/avatar-wave-r.png'
      ],
      frame: 0, // 当前人像帧
      blinking: false, // 是否正在眨眼
      talking: false, // 是否正在说话（嘴部缩放）
      waving: false, // 是否正在挥手（头部轻微晃动 + 状态类）
      nodding: false, // 是否正在点头
      wavePeriod: WAVE_PERIOD + 'ms',
      _blinkTimer: null,
      _blinkOffTimer: null,
      _waveSeqTimer: null,
      _waveRestTimer: null,
      _nodTimer: null,
      _waveLoopOn: false // 待机持续挥手开关
    };
  },
  computed: {
    height() {
      return Math.round((this.size * SRC_H) / SRC_W);
    }
  },
  watch: {
    state(val) {
      // 状态切换时的表现：说话自动开合嘴；只有待机才持续挥手，思考/说话/聆听时停下
      this.talking = val === 'speak';
      if (val === 'idle') this.startWaveLoop();
      else this.stopWaveLoop(true);
    }
  },
  mounted() {
    if (this.auto) this.scheduleBlink();
    if (this.state === 'idle') this.startWaveLoop();
  },
  beforeUnmount() {
    this.stopWaveLoop(false);
    clearTimeout(this._blinkTimer);
    clearTimeout(this._blinkOffTimer);
    clearTimeout(this._nodTimer);
    this._blinkTimer = this._blinkOffTimer = this._nodTimer = null;
  },
  methods: {
    /* ------------------ 眨眼 ------------------ */
    scheduleBlink() {
      if (!this.auto) return;
      // 随机间隔，避免机械感；说话/聆听时眨眼更频繁一点，更「活」
      const min = this.state === 'idle' ? 2400 : 1800;
      const gap = min + Math.random() * 2600;
      clearTimeout(this._blinkTimer);
      this._blinkTimer = setTimeout(() => {
        this.blink();
        this.scheduleBlink();
      }, gap);
    },
    // 单次眨眼：闭合 → 睁开（130ms 视觉上就是一次眨眼）
    blink() {
      this.blinking = true;
      clearTimeout(this._blinkOffTimer);
      this._blinkOffTimer = setTimeout(() => { this.blinking = false; }, 130);
    },

    /* ------------------ 挥手 ------------------ */
    // 待机持续挥手：一轮来回 + 一拍停顿，然后自动继续（idleWave 关闭时不启用）
    startWaveLoop() {
      if (!this.auto || !this.idleWave || this._waveLoopOn) return;
      this._waveLoopOn = true;
      this.runWaveCycle();
    },
    stopWaveLoop(reset) {
      this._waveLoopOn = false;
      clearTimeout(this._waveSeqTimer);
      clearTimeout(this._waveRestTimer);
      this._waveSeqTimer = this._waveRestTimer = null;
      if (reset) {
        this.waving = false;
        this.frame = 0;
      }
    },
    // 走完一轮 WAVE_SEQ 后停顿一拍，若仍在待机则继续下一轮
    runWaveCycle() {
      if (!this._waveLoopOn) return;
      this.waving = true;
      let i = 0;
      const step = () => {
        if (!this._waveLoopOn) return;
        if (i >= WAVE_SEQ.length) {
          this.frame = 0;
          this.waving = false;
          this._waveSeqTimer = null;
          this._waveRestTimer = setTimeout(() => { this.runWaveCycle(); }, WAVE_REST);
          return;
        }
        this.frame = WAVE_SEQ[i++];
        this._waveSeqTimer = setTimeout(step, WAVE_STEP);
      };
      step();
    },
    // 对话里主动打一次招呼：暂停待机循环 → 完整走一轮 → 回到待机循环
    playWave() {
      const resume = this._waveLoopOn;
      this.stopWaveLoop(true);
      this.waving = true;
      let i = 0;
      const step = () => {
        if (i >= WAVE_SEQ.length) {
          this.frame = 0;
          this.waving = false;
          this._waveSeqTimer = null;
          if (resume) this.startWaveLoop();
          return;
        }
        this.frame = WAVE_SEQ[i++];
        this._waveSeqTimer = setTimeout(step, WAVE_STEP);
      };
      step();
    },

    /* ------------------ 点头 ------------------ */
    playNod() {
      this.nodding = false;
      // 先复位再触发，保证连续调用也能看到动画
      this.$nextTick(() => {
        this.nodding = true;
        clearTimeout(this._nodTimer);
        this._nodTimer = setTimeout(() => { this.nodding = false; }, 720);
      });
    },

    /* ------------------ 说话 ------------------ */
    setTalking(on) {
      this.talking = !!on;
    }
  }
};
</script>

<style lang="less" scoped>
.ai-avatar {
  position: relative;

  .av-inner {
    width: 100%;
    height: 100%;
  }

  // 待机呼吸：轻微上下浮动 + 极小幅缩放，避免「贴图感」。
  // 会话页顶部的小头像会关掉它（呼吸在小尺寸下会被看成「上下跳动」）
  .av-breath {
    animation: ai-breathe 3.6s ease-in-out infinite;
  }

  .av-body {
    position: relative;
    width: 100%;
    height: 100%;
  }

  .av-layer {
    position: absolute;
    display: block;
  }

  // 五张人像帧：常驻 DOM，用透明度切换（避免 src 切换带来的解码闪烁）。
  // 尺寸全部用百分比显式给死（scaleToFill），不依赖 image 的异步尺寸计算，
  // 避免首帧尺寸未算完时图层闪到别处。
  .av-base {
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    opacity: 1;
  }

  .av-hide {
    opacity: 0;
  }

  // 头部图层（band 36,8 / 106×92）：绕颈根轻微晃动。
  // 身体不跟着动 —— 只有这一层做摆动，避免整身晃动看起来「飘」。
  .av-head {
    left: 22.5%;
    top: 4.3%;
    width: 66.25%;
    height: 49.46%;
    transform-origin: 49% 100%; // 颈根（band 88,100）

    .av-head-img {
      width: 100%;
      height: 100%;
      display: block;
    }
  }

  // 挥手期间头部轻微晃动（周期内的前段摆动、后段停顿，与挥手节奏同步）。
  // 周期由 JS 的 WAVE_PERIOD 通过内联 animation-duration 给出，这里只留同等默认值。
  .av-head-sway {
    animation: ai-head-sway 2100ms ease-in-out infinite;
  }

  .av-patch {
    position: absolute;
    display: block;
  }

  // 眼部补丁（相对头部图层 22,36 / 62×26）
  .av-eyes {
    left: 20.75%;
    top: 39.13%;
    width: 58.49%;
    height: 28.26%;
    opacity: 0;
  }

  .av-on {
    opacity: 1;
  }

  // 嘴部补丁（相对头部图层 38,61 / 28×18）：以唇部为中心纵向开合
  .av-mouth {
    left: 35.85%;
    top: 66.3%;
    width: 26.42%;
    height: 19.57%;
    transform-origin: 50% 40%;
  }

  .av-talking {
    animation: ai-talk 0.24s linear infinite;
  }

  // 说话时头部轻微跟着动（说话那阵子「头不该是死的」），幅度比挥手小、节奏稍快
  &.is-speak .av-head {
    animation: ai-speak-head 1.1s ease-in-out infinite;
  }

  // 状态：思考时轻微低头、聆听时略前倾、说话时轻微起伏（都是很小的幅度）
  &.is-think .av-body {
    animation: ai-think 2.6s ease-in-out infinite;
  }

  &.is-listen .av-body {
    animation: ai-listen 2.2s ease-in-out infinite;
  }

  &.is-nodding .av-head {
    animation: ai-nod 0.72s ease-in-out;
  }

  &.is-speak .av-body {
    animation: ai-speak-bob 1.8s ease-in-out infinite;
  }
}

@keyframes ai-breathe {

  0%,
  100% {
    transform: translateY(0) scale(1);
  }

  50% {
    transform: translateY(-10rpx) scale(1.012);
  }
}

@keyframes ai-talk {
  0% {
    transform: scale(1, 1);
  }

  45% {
    transform: scale(1.12, 1.65);
  }

  100% {
    transform: scale(1, 1);
  }
}

// 说话时的头部微动：小幅度上下点头 + 轻微左右摆
@keyframes ai-speak-head {

  0%,
  100% {
    transform: rotate(0deg) translateY(0);
  }

  30% {
    transform: rotate(1.2deg) translateY(2rpx);
  }

  60% {
    transform: rotate(-1deg) translateY(3rpx);
  }

  80% {
    transform: rotate(0.4deg) translateY(1rpx);
  }
}

// 头部轻微晃动：前 57% 完成一个来回（约 1.2s），其余时间保持中位（对应挥手后的停顿）
@keyframes ai-head-sway {
  0% {
    transform: rotate(0deg);
  }

  14% {
    transform: rotate(-1.2deg);
  }

  43% {
    transform: rotate(1.2deg);
  }

  57% {
    transform: rotate(0deg);
  }

  100% {
    transform: rotate(0deg);
  }
}

@keyframes ai-nod {

  0%,
  100% {
    transform: rotate(0deg) translateY(0);
  }

  45% {
    transform: rotate(2.2deg) translateY(6rpx);
  }

  75% {
    transform: rotate(0.8deg) translateY(2rpx);
  }
}

@keyframes ai-think {

  0%,
  100% {
    transform: rotate(0deg) translateY(0);
  }

  50% {
    transform: rotate(-1.6deg) translateY(4rpx);
  }
}

@keyframes ai-listen {

  0%,
  100% {
    transform: translateY(0) rotate(0deg);
  }

  50% {
    transform: translateY(-6rpx) rotate(1.4deg);
  }
}

@keyframes ai-speak-bob {

  0%,
  100% {
    transform: translateY(0) rotate(0deg);
  }

  50% {
    transform: translateY(6rpx) rotate(0.6deg);
  }
}
</style>
