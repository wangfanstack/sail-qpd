<template>
	<view class="member-reg-page">
		<!-- 项目统一导航栏（带返回，同设置页） -->
		<nav-bar title="会员动态" title-color="#000" background="#fff" @click-left="back" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>

		<!-- 会员总数头部（绿色渐变） -->
		<view class="member-header">
			<view class="total-box">
				<view class="digit-box" v-for="(d, i) in totalDigits" :key="i">
					<view class="digit-strip" :class="{ 'md-animate': animate }"
						:style="{ transform: 'translateY(-' + (d * 10) + '%)' }">
						<text class="digit-item" v-for="n in 10" :key="n">{{ n - 1 }}</text>
					</view>
				</view>
			</view>
			<view class="total-label">
				<view class="line left"></view>
				<text>会员总数</text>
				<view class="line right"></view>
			</view>
		</view>

		<!-- 最新注册会员标题 -->
		<view class="panel-title">最新{{ count }}位注册会员</view>

		<!-- 会员列表（仅此区域滚动） -->
		<view class="member-panel">
			<member-dynamic mode="list" :limit="20" :refresh-key="refreshKey" @loaded="onLoaded"></member-dynamic>
			<view class="list-end">到底啦～</view>
		</view>
	</view>
</template>

<script>
export default {
	name: "memberReg",
	data() {
		return {
			total: 0, // 会员总数
			count: 0, // 已加载的注册会员条数
			refreshKey: 0, // 轮询刷新计数，每 5s +1 触发子组件重新请求
			// 翻牌动画开关 = “动画窗”：平时恒为 false（任何数字变化都静态落位），
			// 仅每 5s 轮询发出后的 1.5s 窗口内临时为 true，让本次轮询回包的变化滚动。
			// 进入瞬间、补拉、重叠请求都在窗外 → 入口永远不可能翻牌
			animate: false,
			dataShown: false, // 首个真实数据是否已渲染（未渲染前不开启任何动画窗）
			animateTimer: null, // 关闭动画窗的定时器
			timer: null // 5s 轮询定时器
		};
	},
	computed: {
		// 会员总数按位拆分，每位数字单独放在背景框中（对照设计图翻牌样式）
		totalDigits() {
			return String(this.total || 0).split("");
		}
	},
	onShow() {
		this.startTimer();
	},
	onHide() {
		this.stopTimer();
	},
	onUnload() {
		this.stopTimer();
		this.closeAnimateWindow();
	},
	methods: {
		back() {
			uni.navigateBack();
		},
		// 每 5 秒请求一次接口，更新界面数据；并开启本次轮询的“动画窗”
		startTimer() {
			this.stopTimer();
			this.timer = setInterval(() => {
				this.refreshKey++;
				this.openAnimateWindow();
			}, 5000);
		},
		stopTimer() {
			if (this.timer) {
				clearInterval(this.timer);
				this.timer = null;
			}
		},
		// 开启动画窗：先摘下过渡（若翻牌条曾半途被打断，此处无动画瞬间回正自愈），
		// 再开启过渡并设 1.5s 后自动关闭；动画仅在本次轮询回包落位期间有效
		openAnimateWindow() {
			if (!this.dataShown) return;
			this.animate = false;
			this.$nextTick(() => {
				this.animate = true;
				this.closeAnimateWindow();
				this.animateTimer = setTimeout(() => {
					this.animate = false;
					this.animateTimer = null;
				}, 1500);
			});
		},
		closeAnimateWindow() {
			if (this.animateTimer) {
				clearTimeout(this.animateTimer);
				this.animateTimer = null;
			}
		},
		// 子组件数据加载完成
		onLoaded({
			list,
			total
		}) {
			const nextTotal = total || 0;
			// 只有真正拿到数据（有列表或总数非 0）才算“首帧”
			const hasData = !!((list && list.length) || nextTotal > 0);
			this.total = nextTotal;
			this.count = (list && list.length) || 0;

			// 首个真实数据：仅标记“已展示”并保证静态（animate 恒为 false），
			// 数字直接落位，任何情况下入口都不翻牌
			if (!this.dataShown) {
				if (hasData) {
					this.dataShown = true;
				}
				this.animate = false;
				return;
			}

			// 数据已展示过：是否翻牌只由 animate 窗口决定——
			// 窗外（动画窗未开）：animate=false，本次变化静态落位；
			// 窗内（正值 5s 轮询回包）：animate=true，数字变化自然滚动。
			// 这里不主动改 animate，保持窗口语义纯净
		}
	}
};
</script>

<style lang="less">
page {
	background: #f5f5f5;
}

.member-reg-page {
	display: flex;
	flex-direction: column;
	height: 100vh;
	overflow: hidden;
	background: #f5f5f5;
}

// 与设置页一致的返回图标
.leftImg {
	width: 48rpx;
	height: 48rpx;
	padding: 0 0 2rpx;
}

// 会员总数头部
.member-header {
	flex-shrink: 0;
	background: linear-gradient(308deg, #34CD83 0%, #54dca9 100%);
	padding: 70rpx 0 0;
	display: flex;
	flex-direction: column;
	align-items: center;

	// 数字翻牌背景框（对照设计图：上半浅绿、下半深绿、带投影）
	.total-box {
		display: flex;
		justify-content: center;
	}

	.digit-box {
		width: 76rpx;
		height: 92rpx;
		margin: 0 7rpx;
		border-radius: 8rpx;
		background: linear-gradient(180deg, #D2F8EA 0%, #D8FFF0 50%, #70EBB1 50%, #D4FFEB 100%);
		box-shadow: 4rpx 8rpx 6rpx rgba(15, 114, 67, 0.23);
		overflow: hidden;
		text-align: center;

		// 0~9 竖向排列，translateY 切换显示的数字，配合 transition 形成翻牌滚动动画
		// strip 高度固定为 10 个 item 高度，translateY 用百分比（-10% × d），
		// 百分比相对元素自身高度，永远等于一个 item 高度，避开 rpx→px 换算的子像素误差
		.digit-strip {
			display: flex;
			flex-direction: column;
			width: 100%;
			height: 920rpx; // 10 × 92rpx，必须与 .digit-box 高度保持 10 倍
			// 不要加 will-change:transform：iOS WKWebView 会给每个 strip 单独建合成层，
			// 叠加外层 overflow:hidden + 渐变背景后，偶发整条 strip 不绘制（数字框只剩背景）

			// 首个真实数据渲染后才启用翻牌动画（数据未到前保持静态）
			&.md-animate {
				transition: transform 0.6s cubic-bezier(0.22, 1, 0.36, 1);
			}
		}

		.digit-item {
			// flex:1 让 10 个 item 在 920rpx 的 strip 中均分，每个 92rpx，恰好等于一个卡片高度
			flex: 1;
			// 用 flex 居中数字，比 line-height 更稳定，不受字体度量影响
			display: flex;
			align-items: center;
			justify-content: center;
			font-size: 64rpx;
			font-weight: 700;
			color: #ff5500;
			line-height: 1;
		}
	}

	.total-label {
		margin: 40rpx 0 30rpx 0;
		display: flex;
		align-items: center;

		text {
			font-size: 32rpx;
			color: #dafff1;
			margin: 0 24rpx;
		}

		.line {
			width: 170rpx;
			height: 4rpx;

			&.left {
				background: linear-gradient(90deg, #3bd08b 0%, #6af1ba 100%);
			}

			&.right {
				background: linear-gradient(90deg, #6af1ba 0%, #3bd08b 100%);
			}
		}
	}
}

// 最新注册会员标题
.panel-title {
	flex-shrink: 0;
	padding: 36rpx 26rpx 20rpx;
	font-size: 32rpx;
	font-weight: 500;
	color: #333333;
}

// 会员列表面板（仅此区域滚动）
.member-panel {
	flex: 1;
	min-height: 0; // flex 子元素允许内部滚动的关键
	overflow-y: auto;
	-webkit-overflow-scrolling: touch; // iOS 惯性滚动
	background: #ffffff;

	// 隐藏滚动条（含 iOS）
	&::-webkit-scrollbar {
		display: none;
		width: 0;
		height: 0;
	}

	scrollbar-width: none; // Firefox
	-ms-overflow-style: none; // 旧 Edge
}

.list-end {
	padding: 20rpx 0 20rpx;
	text-align: center;
	background: #f5f5f5;
	color: #999999;
}
</style>
