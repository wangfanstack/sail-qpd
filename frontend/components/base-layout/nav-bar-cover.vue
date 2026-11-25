<template>
	<!--
		APP 原生层标题栏（cover-view）—— 仅用于「页面里有 video 等原生组件」的页面。
		原因：非 H5 端 video 是原生组件，层级恒定高于 webview。播放器跟着页面滚动到顶部时，
		普通 view 写的 nav-bar 会被播放器盖住（上滑时视频压住标题栏）。cover-view 渲染在原生层之上，
		可以稳定压住播放器，因此这里用 cover-view 复刻一份与 uni-nav-bar 外观一致的标题栏。
		注意（官方限制）：cover-view 嵌套时内部不能直接写文本，文本必须再包一层 cover-view。
		用法：APP 端用本组件、其它端继续用 nav-bar，两边用条件编译二选一；
		传入 title、:hidden="播放器是否全屏"，监听 click-left。详见 pages/course/detail.vue。
	-->
	<view class="nav-bar-cover">
		<cover-view v-if="!hidden" class="nav-bar-cover__bar"
			:style="{ height: barH + 'px', backgroundColor: background }">
			<!-- 状态栏占位 -->
			<cover-view class="nav-bar-cover__status" :style="{ height: statusBarHeight + 'px' }"></cover-view>
			<!-- 标题行（与 uni-nav-bar 一致：44px 高，标题居中，返回图标 24px 在左 10px） -->
			<cover-view class="nav-bar-cover__header" :style="{ height: HEADER_H + 'px' }">
				<cover-view class="nav-bar-cover__title" :style="{ height: HEADER_H + 'px' }">
					<!-- 文本必须包在 cover-view 里（官方限制）；字号/颜色/居中写在这一层，
					     不依赖原生层的样式继承 -->
					<cover-view class="nav-bar-cover__title-text"
						:style="{ color: titleColor, lineHeight: HEADER_H + 'px' }">{{ title }}</cover-view>
				</cover-view>
				<!-- 返回：热区铺满标题行左侧 44×44（图标仍居中在 22,22，与 uni-nav-bar 的位置一致）。
				     两个要点（App 端点击才生效）：
				     ① 背景不透明——与标题栏同色，避免透明原生层收不到点击；
				     ② cover-view 与内层 cover-image 都要挂 click——内层图片会吞掉点击（同 pages/kf/kf53.vue 的写法）。 -->
				<cover-view v-if="showLeft" class="nav-bar-cover__left"
					:style="{ width: HEADER_H + 'px', height: HEADER_H + 'px', backgroundColor: background }"
					@click="onClickLeft">
					<cover-image class="nav-bar-cover__back" src="/static/components/base-layout/back_black.png"
						@click="onClickLeft" />
				</cover-view>
			</cover-view>
		</cover-view>

		<!-- 占位：原生层是固定定位不占位，这里补一块等高的占位，保证内容起始位置与普通 nav-bar 一致 -->
		<view class="nav-bar-cover__holder" :style="{ height: barH + 'px' }"></view>
	</view>
</template>

<script>
// 标题行高度：与 uni-nav-bar 的 44px 对齐（返回按钮热区也用它：左侧 44×44）
const HEADER_H = 44

export default {
	emits: [
		'click-left',
	],

	name: 'NavBarCover',
	props: {
		title: {
			type: String,
			default: ''
		},
		titleColor: {
			type: String,
			default: '#000000'
		},
		background: {
			type: String,
			default: '#ffffff'
		},
		showLeft: {
			type: Boolean,
			default: true
		},
		// 原生播放器全屏时隐藏（App-vue 全屏播放时 cover-view 不可用，且此时也不该压住播放器）
		hidden: {
			type: Boolean,
			default: false
		}
	},
	data() {
		return {
			HEADER_H,
			statusBarHeight: uni.getSystemInfoSync().statusBarHeight || 0
		}
	},
	computed: {
		barH() {
			return this.statusBarHeight + HEADER_H
		}
	},
	methods: {
		onClickLeft() {
			this.$emit('click-left')
		}
	}
}
</script>

<style lang="less">
/* 不使用 scoped：cover-view 为原生层渲染，样式按普通类选择器下发最稳 */
.nav-bar-cover__bar {
	position: fixed;
	top: 0;
	left: 0;
	width: 100%;
	z-index: 9999;
	background-color: #ffffff;
}

.nav-bar-cover__header {
	position: relative;
	width: 100%;
}

.nav-bar-cover__title {
	width: 100%;
	/* 垂直居中（flex 居中 + 文本自身行高，双保险） */
	display: flex;
	align-items: center;
	justify-content: center;
}

.nav-bar-cover__title-text {
	width: 100%;
	text-align: center;
	font-size: 34rpx;
}

.nav-bar-cover__left {
	position: absolute;
	left: 0;
	top: 0;
	display: flex;
	align-items: center;
	justify-content: center;
	z-index: 2;
}

.nav-bar-cover__back {
	width: 48rpx;
	height: 48rpx;
}
</style>
