<template>
	<!-- 跑马灯模式（首页会员动态）：头像、昵称、时间单行显示，从右往左自动滚动 -->
	<view v-if="mode === 'scroll'" class="md-scroll">
		<view class="md-marquee" @touchstart="paused = true" @touchend="onTouchEnd" @touchcancel="onTouchEnd">
			<view class="md-track" :class="{ 'md-paused': paused, 'md-run': list.length > 0 }">
				<view class="md-item" v-for="(item, index) in marqueeItems" :key="index">
					<image class="md-avatar" :src="item.avatar || '/static/my/head.png'" mode="aspectFill"></image>
					<text class="md-name">{{ item.name }}</text>
					<text class="md-time">--{{ item.timeText }}</text>
				</view>
			</view>
		</view>
	</view>
	<!-- 纵向列表模式（会员动态页） -->
	<view v-else class="md-list">
		<view class="md-list-item" v-for="(item, index) in list" :key="index">
			<image class="md-avatar" :src="item.avatar || '/static/my/head.png'" mode="aspectFill"></image>
			<text class="md-name">{{ item.name }}</text>
			<text class="md-time">{{ item.timeText }}</text>
		</view>
		<view class="md-empty" v-if="list.length === 0">暂无数据</view>
	</view>
</template>

<script>import { getRequest } from '@/utils/net'


import {
	userLatest
} from "../../api";
export default {
	emits: [
		'loaded',
	],

	name: "member-dynamic",
	props: {
		// scroll：首页横向滚动；list：会员动态页纵向列表
		mode: {
			type: String,
			default: "list"
		},
		// 最多展示条数
		limit: {
			type: Number,
			default: 10
		},
		// 父级轮询刷新：该值变化即重新请求接口
		refreshKey: {
			type: Number,
			default: 0
		}
	},
	watch: {
		refreshKey() {
			this.getList();
		}
	},
	data() {
		return {
			list: [],
			total: 0,
			paused: false, // 触摸时暂停跑马灯
			// 注意：字段不能用 _ 前缀——Vue2 不代理 _/$ 开头字段到实例上，this.xxx 会是 undefined。
			// 同时刻意不做“请求中跳过”的防重入：冷启动瞬间首个请求可能挂起
			//（如 code==10000 的 Promise 永不 resolve），若期间跳过所有新触发，
			// 组件会永久停止拉取（首页跑马灯一直空白）。改为允许重叠发起、
			// 用序号只应用“最后一次发起”的结果，天然自愈。
			requestSeq: 0, // 请求序号
			hasData: false, // 是否已成功拿到过数据（用于控制冷启动补拉）
			recheckTimers: []
		};
	},
	computed: {
		// 跑马灯无缝滚动：把 10 条数据复制一份拼接，第一组滚出后第二组接上
		marqueeItems() {
			return this.list.concat(this.list);
		}
	},
	mounted() {
		this.getList();
		// 冷启动兜底：挂载瞬间的首帧请求若失败/挂起（网络、登录态未就绪），
		// 延迟到 2s / 6s 各补拉一次；拿到数据后自动停止（hasData 判定）
		this.scheduleRecheck(2000);
		this.scheduleRecheck(6000);
	},
	beforeUnmount() {
		this.recheckTimers.forEach(t => clearTimeout(t));
		this.recheckTimers = [];
	},
	methods: {
		getList() {
			const seq = ++this.requestSeq;
			const onDone = (ok, list, total) => {
				// 只应用“最后一次发起”的请求结果，慢网下旧的慢响应不覆盖新数据
				if (seq !== this.requestSeq) return;
				if (ok) {
					this.hasData = true;
					this.list = list;
					this.total = total;
				}
				// 请求失败/异常时不清空已有数据，父级沿用旧值，避免会员数被错误清零
				this.$emit("loaded", {
					list: this.list,
					total: this.total
				});
			};
			getRequest(userLatest).then(({
				data: {
					code,
					data
				}
			}) => {
				if (code == 0 && data) {
					const items = (data.list || []).slice(0, this.limit).map(item => ({
						name: item.nick_name || item.username || "",
						avatar: item.head_img || "",
						timeText: this.formatRegTime(item.create_time)
					}));
					onDone(true, items, data.total || 0);
				} else {
					onDone(false);
				}
			}).catch(() => {
				onDone(false);
			});
		},
		// 定时补拉：数据未到手时执行 getList（可与仍挂起的旧请求并发，天然无死锁）
		scheduleRecheck(delay) {
			const timer = setTimeout(() => {
				if (this.hasData) return;
				this.getList();
			}, delay);
			this.recheckTimers.push(timer);
		},
		// 注册时间格式化：
		// <1小时 → X分钟前；1小时~1天 → X小时前；1~7天 → X天前；
		// 7天~1个月(30天) → X周前；1个月~1年 → X个月前；≥1年 → X年前
		formatRegTime(str) {
			if (!str) return "";
			let t = new Date(String(str).replace(/-/g, "/")).getTime();
			if (isNaN(t)) return "";
			let diff = Date.now() - t;
			if (diff < 0) diff = 0;
			const MIN = 60 * 1000;
			const HOUR = 60 * MIN;
			const DAY = 24 * HOUR;
			const WEEK = 7 * DAY;
			const MONTH = 30 * DAY;
			const YEAR = 365 * DAY;
			if (diff < MIN) return "刚刚注册";
			if (diff < HOUR) return Math.floor(diff / MIN) + "分钟前注册";
			if (diff < DAY) return Math.floor(diff / HOUR) + "小时前注册";
			if (diff < WEEK) return Math.floor(diff / DAY) + "天前注册";
			if (diff < MONTH) return Math.floor(diff / WEEK) + "周前注册";
			if (diff < YEAR) return Math.floor(diff / MONTH) + "个月前注册";
			return Math.floor(diff / YEAR) + "年前注册";
		},
		onTouchEnd() {
			// 触摸结束后短暂延迟再恢复跑马灯，避免刚抬手时动画立刻跳
			setTimeout(() => {
				this.paused = false;
			}, 200);
		}
	}
};
</script>

<style lang="less">
// 横向跑马灯模式（首页）：从右往左自动无缝滚动
.md-scroll {
	width: 100%;
}

.md-marquee {
	width: 100%;
	overflow: hidden;
	white-space: nowrap;
}

.md-track {
	display: inline-flex;
	flex-direction: row;
	align-items: center;
	white-space: nowrap;
	// 注意：不要用 will-change:transform，也不要用 translate3d 做位移。
	// iOS WKWebView 会据此把元素提前提升为独立合成层，叠加外层 overflow:hidden 后
	// 可能整片不绘制（同类坑见 pages/members/memberReg.vue 的翻牌数字）。
	// 动画由 .md-run 按需挂载：只有拿到数据（list 非空）后才启用。

	// 复制一份（20 条）→ 平移 -50% 时刚好完成一轮无缝循环
	&.md-run {
		animation: md-marquee 36s linear infinite;
	}

	&.md-paused {
		animation-play-state: paused;
	}
}

@keyframes md-marquee {
	from {
		transform: translateX(0);
	}

	to {
		transform: translateX(-50%);
	}
}

.md-item {
	display: inline-flex;
	flex-direction: row;
	align-items: center;
	// 每个条目间距完全一致（不做 :last-child 特殊处理！）
	// 若最后一项去掉右留白，两段复制数据的“接缝”处间距为 0，
	// 与正常条目间 40rpx 不一致，滚到接缝时节律突变，看起来就像卡顿一下
	padding: 12rpx 40rpx 12rpx 0;
	white-space: nowrap;
	flex-shrink: 0;

	.md-avatar {
		width: 50rpx;
		height: 50rpx;
		border-radius: 50%;
		background: #f5f5f5;
		flex-shrink: 0;
	}

	.md-name {
		margin-left: 10rpx;
		font-size: 28rpx;
		color: #333333;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
		max-width: 240rpx;
	}

	.md-time {
		margin-left: 16rpx;
		font-size: 24rpx;
		color: #999999;
		white-space: nowrap;
		flex-shrink: 0;
	}
}

// 纵向列表模式
.md-list {
	width: 100%;
	background: #ffffff;
}

.md-list-item {
	display: flex;
	align-items: center;
	height: 110rpx;
	padding: 0 28rpx;
	border-bottom: 1rpx solid #f5f5f5;

	&:last-child {
		border-bottom: none;
	}

	.md-avatar {
		width: 80rpx;
		height: 80rpx;
		border-radius: 50%;
		background: #f5f5f5;
		flex-shrink: 0;
	}

	.md-name {
		flex: 1;
		margin-left: 24rpx;
		font-size: 32rpx;
		color: #333333;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}

	.md-time {
		margin-left: 12rpx;
		font-size: 28rpx;
		color: #999999;
		flex-shrink: 0;
	}
}

.md-empty {
	padding: 60rpx 0;
	text-align: center;
	font-size: 26rpx;
	color: #999999;
}
</style>
