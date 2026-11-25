<template>
  <!-- 根节点即全屏遮罩：点遮罩=关菜单（失焦收键盘）。
       lowerMask(输入框长按菜单)时整体 z-index 降到输入栏之下，输入栏区域点击穿透到原生
       textarea（自然定位光标，即"点输入框=取消菜单+定位光标"）；菜单本体定位在输入栏
       上方、与输入栏不重叠，仍完整可见；其余区域仍由遮罩接管（点空白=关菜单收键盘）。
       消息长按菜单不传 lowerMask，保持 z-index:1000 全屏置顶。
       safeTop>0 时遮罩 top 偏移该距离（不覆盖导航栏区域），保证导航栏返回/标题等仍可点击。 -->
  <view v-if="visible" class="ctx-mask" :class="{ 'ctx-mask--low': lowerMask }" :style="maskStyle" @tap="close">
    <view
      class="ctx-menu"
      :class="placement"
      :style="menuStyle"
      @tap.stop
    >
      <view
        v-for="(a, i) in actions"
        :key="a.key || i"
        class="ctx-item"
        :style="{ color: a.color || '#fff' }"
        @tap="onSelect(a)"
      >{{ a.label }}</view>

      <!-- 指向消息的小三角箭头 -->
      <view class="ctx-arrow" :class="placement" :style="arrowStyle"></view>
    </view>
  </view>
</template>

<script>
export default {
	emits: [
		'close',
		'mask-touch',
		'select',
	],

  name: 'im-context-menu',
  props: {
    visible: { type: Boolean, default: false },
    // 长按点的视口坐标（px）
    x: { type: Number, default: 0 },
    y: { type: Number, default: 0 },
    actions: { type: Array, default() { return []; } },
    // 强制菜单显示在锚点上方（输入框菜单场景：锚点=输入框顶部，键盘升降时窗口
    // 高度变化会让"下方空间充足"的判断翻转，导致菜单在输入框上下跳动）
    preferTop: { type: Boolean, default: false },
    // 输入框长按菜单专用：整组件 z-index 降到输入栏之下（.chat-input z-index:100），
    // 使输入栏区域点击穿透到原生 textarea（点输入框=取消菜单+定位光标）；
    // 菜单定位在输入栏上方不与输入栏重叠，不受影响。
    // 消息长按菜单不传该值（默认 false），遮罩保持全屏置顶，点输入框仍按"关菜单"处理。
    lowerMask: { type: Boolean, default: false },
    // 顶部安全距离（px）：遮罩 top 偏移此值，不覆盖导航栏区域。
    // 设为 statusBarHeight + 导航栏高度(44) 可让导航栏返回按钮仍可点击。
    // 默认 0（遮罩覆盖全屏）。输入框长按菜单建议传此值避免「返回键不响应」。
    safeTop: { type: Number, default: 0 }
  },
  data() {
    return {
      placement: 'bottom', // bottom: 菜单在点击点下方，箭头朝上；top: 反之
      menuStyle: '',
      arrowStyle: '',
      maskStyle: ''
    };
  },
  watch: {
    visible(v) {
      if (v) this.$nextTick(() => { this.bindFocusGuard(); this.layout(); this.updateMaskStyle(); });
    },
    // 键盘升降/布局变化使父组件重定位锚点（:x/:y 变化）时，重新布局菜单跟随
    x() { if (this.visible) this.$nextTick(() => this.layout()); },
    y() { if (this.visible) this.$nextTick(() => this.layout()); },
    safeTop() { this.updateMaskStyle(); }
  },
  methods: {
    // App 端：点击菜单/遮罩禁止转移 WebView 焦点。触屏上浏览器在 touchstart 的默认
    // 行为里就会转移焦点（并合成鼠标事件），mousedown 只是随后被合成的——只挡 mousedown
    // 无效（实测点菜单项仍 blur 收键盘）。capture 阶段对 touchstart/touchend 都
    // preventDefault：阻断焦点转移与鼠标事件合成；uni 的 @tap 基于 touchend 判定，
    // 仍正常触发（微信原生菜单同样不抢输入焦点）。
    bindFocusGuard() {
      // #ifdef APP-PLUS
      const el = this.$el;
      if (el && el.addEventListener && !el.__focusGuard) {
        el.__focusGuard = true;
        el.addEventListener('touchstart', (e) => {
          // 触摸遮罩空白（非菜单本体）= 用户要关菜单/收键盘：通知父组件，让输入框的 onBlur
          // 在这段窗口内不要 refocus（否则会把键盘重新弹起，随后关菜单又收起 → “弹一下”）。
          // 点菜单项（.ctx-menu 内）不算，仍需保留焦点保护。
          try {
            const menu = el.querySelector && el.querySelector('.ctx-menu');
            if (!(menu && e.target && menu.contains(e.target))) this.$emit('mask-touch');
          } catch (err) { this.$emit('mask-touch'); }
          e.preventDefault();
        }, true);
        el.addEventListener('touchend', (e) => e.preventDefault(), true);
        el.addEventListener('mousedown', (e) => e.preventDefault(), true);
      }
      // #endif
    },
    // safeTop 写入 mask 的 inline top 偏移；>0 时遮罩不覆盖导航栏区域
    updateMaskStyle() {
      this.maskStyle = this.safeTop > 0 ? `top:${this.safeTop}px;` : '';
    },
    layout(retry = 0) {
      const sys = uni.getSystemInfoSync();
      const W = sys.windowWidth;
      const H = sys.windowHeight;
      // 先以“下方”估算，测量实际尺寸后再校正
      const query = uni.createSelectorQuery().in(this);
      query.select('.ctx-menu').boundingClientRect((rect) => {
        // 某些平台在元素刚插入 DOM、样式未计算完成时，首次测量会返回 null / 宽高为 0，
        // 此时若直接定位会让菜单停留在 (0,0) 或偏到手指一侧，导致“太靠左/太靠右、信息看不全”。
        // 下一帧重试，最多 3 次，确保拿到真实尺寸后再定位。
        if (!rect || !rect.width || !rect.height) {
          if (retry < 3) setTimeout(() => this.layout(retry + 1), 16);
          return;
        }
        const w = rect.width;
        const h = rect.height;
        const gap = 12;       // 气泡与点击点的间隙
        const arrow = 12;     // 箭头高度

        // 对齐微信：菜单默认弹在锚点上方（长按消息 / 长按输入框的菜单都浮于锚点上方），
        // 仅当上方放不下（锚点贴近屏顶）才翻到下方。
        // preferTop 强制上方（输入框菜单：锚点=输入框顶部，键盘升降会扰动“下方空间
        // 充足”的判断，故不依赖空间判断直接置顶）。
        let place = 'top';
        if (!this.preferTop && this.y - gap - arrow - h < 8) place = 'bottom';
        this.placement = place;

        const top = place === 'bottom'
          ? this.y + gap + arrow
          : this.y - gap - arrow - h;

        // 水平居中于手指长按点，并约束在视口内（避免太靠左 / 太靠右、弹窗信息看不全）
        let left = this.x - w / 2;
        left = Math.max(8, Math.min(left, W - w - 8));

        this.menuStyle = `left:${left}px;top:${top}px;`;

        // 箭头水平位置：指向手指长按点（相对气泡左缘），并约束在气泡范围内
        let ax = this.x - left - arrow / 2;
        ax = Math.max(arrow, Math.min(ax, w - arrow * 2));
        this.arrowStyle = `left:${ax}px;`;
      }).exec();
    },
    onSelect(a) {
      this.$emit('select', a);
    },
    close() {
      this.$emit('close');
    }
  }
};
</script>

<style scoped>
.ctx-mask {
  position: fixed;
  left: 0;
  top: 0;
  right: 0;
  bottom: 0;
  z-index: 1000;
  background: transparent;
}
/* lowerMask：整组件降到输入栏之下（z-index:90 < .chat-input 的 100），输入栏区域点击
   穿透到 textarea，实现"点输入框取消菜单+定位光标"；菜单本体在输入栏上方不与输入栏重叠，
   不受影响；非输入栏区域遮罩仍为最上层（失焦收键盘）。 */
.ctx-mask--low {
  z-index: 90;
}
.ctx-menu {
  position: fixed;
  z-index: 1001;
  display: flex;
  flex-direction: row;
  align-items: center;
  max-width: 86vw;
  padding: 6rpx 8rpx;
  background: rgba(0, 0, 0, 0.82);
  border-radius: 12rpx;
  box-shadow: 0 4rpx 24rpx rgba(0, 0, 0, 0.3);
  /* 键盘弹起动画中的跟随 reposition 用平滑位移替代瞬跳，避免菜单“跳一下/闪烁” */
  transition: left 0.18s ease, top 0.18s ease;
  animation: ctxPop 0.12s ease;
}
@keyframes ctxPop {
  from { opacity: 0; transform: scale(0.92); }
  to { opacity: 1; transform: scale(1); }
}
.ctx-item {
  flex: 0 0 auto;
  padding: 18rpx 26rpx;
  font-size: 28rpx;
  line-height: 1;
  color: #fff;
  white-space: nowrap;
}
/* 分隔线只画在相邻菜单项之间（用后一项的左框），最后一项后不再有 |。
   不用 .ctx-item:last-child：菜单内箭头(.ctx-arrow)排在项之后，:last-child 恒不命中。 */
.ctx-item + .ctx-item {
  border-left: 1rpx solid rgba(255, 255, 255, 0.12);
}
/* 箭头：小三角，指向被长按的消息 */
.ctx-arrow {
  position: absolute;
  width: 0;
  height: 0;
  border-left: 12rpx solid transparent;
  border-right: 12rpx solid transparent;
}
.ctx-arrow.bottom {
  top: -12rpx;
  border-bottom: 12rpx solid rgba(0, 0, 0, 0.82);
}
.ctx-arrow.top {
  bottom: -12rpx;
  border-top: 12rpx solid rgba(0, 0, 0, 0.82);
}
</style>
