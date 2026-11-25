<template>
	<!-- 页面五：课程订单（设计稿 1223_1460；方案第 9 章）
	     Tab 已拍板 A6=A：全部 / 待付款 / 已付款（已取消、已关闭只出现在「全部」） -->
	<!-- 触摸事件用捕获阶段监听，避免内部 mescroll 滚动容器阻止冒泡导致 iOS 侧滑手势失效 -->
	<view class="course-order" @touchstart.capture="onSwipeBackStart" @touchend.capture="onSwipeBackEnd"
		@touchcancel.capture="onSwipeBackCancel">
		<!-- 返回统一回「我的」（无论从「我的-课程中心」进来，还是支付成功后 reLaunch 进来） -->
		<nav-bar title="课程订单" title-color="#000" background="#ffffff" @click-left="backToMy" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>

		<view class="tab-bar" :style="{ top: barH + 'px' }">
			<view v-for="(item, index) in tabs" :key="index" class="tab-item"
				:class="{ 'is-active': tabIndex === index }" @click="onTabChange(index)">
				<text>{{ item.label }}</text>
				<view v-if="tabIndex === index" class="tab-line"></view>
			</view>
		</view>

		<mescroll-uni :top="(barH + tabBarH) + 'px'" :down="downOption" :up="upOption" @init="mescrollInit"
			@up="upCallback">
			<view class="list-inner">
				<view v-for="(item, index) in list" :key="item.order_sn || index" class="order-card"
					@click="goDetail(item)">
					<view class="order-head">
						<text class="order-sn">订单编号：{{ item.order_sn }}</text>
						<!-- 展示态文案：线下支付审核态（审核中/审核失败/待上传凭据）由 display_status 表达 -->
						<text class="order-status" :class="statusThemeClass(item)">{{ displayStatusText(item) }}</text>
					</view>

					<view v-for="(course, ci) in courseList(item)" :key="ci" class="course-row">
						<image class="c-cover" :src="coverUrl(course)" mode="aspectFill" />
						<view class="c-info">
							<text class="c-title">{{ course.title }}</text>
							<view class="c-tags">
								<view v-if="parseInt(course.lesson_count) > 0" class="tag">{{ course.lesson_count }}课时
								</view>
								<text v-if="course.category_name" class="tag">{{ course.category_name }}</text>
							</view>
						</view>
						<view class="c-right">
							<!-- <text class="c-num">×1</text> -->
							<text class="c-price">￥{{ course.price }}</text>
						</view>
					</view>

					<view class="order-total">
						<text class="total-text">共{{ courseList(item).length }}份 合计：<text class="total-price">￥{{
							item.amount
								}}</text></text>
					</view>

					<!-- 按钮由 utils/courseOrderStatus 统一推导（与详情页同一套规则）：
					     待支付/待上传凭据 → 取消 + 去支付；审核失败 → 取消 + 重新支付；审核中 → 无；已取消/已关闭 → 删除 -->
					<view class="order-btns" v-if="showButtons(item)">
						<view v-if="isCancellable(item)" class="btn btn-line" @click.stop="onCancel(item)">取消订单</view>
						<view v-if="isPayable(item)" class="btn btn-main" @click.stop="onPay(item)">{{
							payBtnText(item) }}</view>
						<view v-if="isDeletable(item)" class="btn btn-line" @click.stop="onDelete(item)">
							删除订单</view>
					</view>
				</view>
			</view>
		</mescroll-uni>

		<confirm-popup ref="confirm" />
	</view>
</template>

<script>
import { courseOrderCancel, courseOrderDelete, courseOrderList } from '@/api'
import ConfirmPopup from '@/components/course/confirm-popup.vue'
import { getRequest, postRequest } from '@/utils/net'
// 展示态与按钮规则的单一来源（与详情页共用，见接口文档 §4.2.1）
import {
	displayStatusText,
	statusThemeClass,
	isCancellable,
	isPayable,
	isDeletable,
	payBtnText,
	orderActions
} from '@/utils/courseOrderStatus'

export default {
	components: {
		ConfirmPopup
	},
	data() {
		return {
			barH: uni.getSystemInfoSync().statusBarHeight + 44,
			tabs: [{
				label: '全部',
				status: ''
			}, {
				label: '待付款',
				status: 0
			}, {
				label: '已付款',
				status: 1
			}],
			tabIndex: 0,
			list: [],
			downOption: {
				use: false
			},
			upOption: {
				textLoading: '加载中...',
				use: true,
				auto: true,
				page: {
					num: 0,
					size: 10
				},
				noMoreSize: 1,
				empty: {
					use: true,
					icon: '',
					tip: '暂无课程订单~'
				}
			},
			mescroll: null,
			// iOS 侧滑返回手势：本页原生 popGesture 已关闭（pages.json），用触摸事件复刻（见 onSwipeBack*）
			_swipeFromEdge: false,
			_swipeStartX: 0,
			_swipeStartY: 0
		}
	},
	computed: {
		// 单位约定：系统度量（状态栏/nav 44px）用 px；设计尺寸用 rpx，混用时经 uni.upx2px 换算
		tabBarH() {
			return uni.upx2px(78) // Tab 行高度 78rpx
		}
	},
	onLoad() {
		if (!uni.getStorageSync('token')) {
			uni.navigateTo({ url: '/pages/login/login' })
		}
	},
	onShow() {
		// 从收银台/详情返回时刷新
		if (this.mescroll) this.resetAndReload()
	},
	// Android 返回键、以及安卓系统的手势返回（本质就是返回键事件）都会走这里；
	// iOS 的侧滑是原生手势、不走 onBackPress，见下方的触摸复刻。
	// 返回 true = 页面自己消化了，阻止默认退栈。
	onBackPress() {
		this.backToMy()
		return true
	},
	methods: {
		// ===== 返回：统一回「我的」=====
		// 本页两个入口：①「我的-课程中心」navigateTo 进来；② 支付成功后收银台 reLaunch 进来
		// （栈里没有上一页，直接 navigateBack 会退无可退）。
		// 统一用 switchTab 回 tabBar 的「我的」，顺带把本页从栈里清掉；
		// 按钮返回 / 安卓返回键与手势 / iOS 侧滑三条路径行为完全一致。
		backToMy() {
			uni.switchTab({ url: '/pages/my/my' })
		},
		// ===== iOS 侧滑返回手势（pages.json 里本页 app-plus.popGesture = none）=====
		// iOS 原生侧滑由系统直接退栈、不触发 onBackPress，无法改跳到「我的」→ 关掉原生手势，
		// 用触摸事件复刻（左边缘起手 + 右滑位移足够），行为与返回键一致。
		// 安卓侧滑本质是返回键事件，已由 onBackPress 处理，这里不重复处理，避免退两层。
		isIOSSwipeBack() {
			// #ifdef APP-PLUS
			return plus.os.name === 'iOS'
			// #endif
			// #ifndef APP-PLUS
			return false
			// #endif
		},
		onSwipeBackStart(e) {
			this._swipeFromEdge = false
			if (!this.isIOSSwipeBack()) return
			const t = (e.touches && e.touches[0]) || (e.changedTouches && e.changedTouches[0])
			if (!t) return
			// 只认屏幕左边缘起手，避免与列表点击/横向滑动冲突（与 iOS 原生手势热区一致）
			if (t.clientX > 24) return
			this._swipeFromEdge = true
			this._swipeStartX = t.clientX
			this._swipeStartY = t.clientY
		},
		onSwipeBackCancel() {
			this._swipeFromEdge = false
		},
		onSwipeBackEnd(e) {
			const fromEdge = this._swipeFromEdge
			this._swipeFromEdge = false
			if (!fromEdge) return
			const t = (e.changedTouches && e.changedTouches[0]) || (e.touches && e.touches[0])
			if (!t) return
			const dx = t.clientX - this._swipeStartX
			const dy = Math.abs(t.clientY - this._swipeStartY)
			// 右滑位移足够大、且基本为横向移动，才算侧滑返回
			if (dx < 80 || dy > 60) return
			this.backToMy()
		},
		mescrollInit(mescroll) {
			this.mescroll = mescroll
		},
		upCallback(page) {
			const params = {
				page: page.num,
				limit: page.size,
				kind: 'all'
			}
			const status = this.tabs[this.tabIndex].status
			if (status !== '') params.status = status

			getRequest(courseOrderList, params).then(res => {
				let arr = []
				if (res.data.code === 0) {
					arr = (res.data.data && res.data.data.list) || []
				} else {
					uni.showToast({ title: res.data.msg, icon: 'none' })
				}
				if (page.num === 1) this.list = []
				this.list = this.list.concat(arr)
				setTimeout(() => {
					this.mescroll.endSuccess(arr.length)
				}, 50)
			}).catch(() => {
				setTimeout(() => {
					this.mescroll.endSuccess(0)
				}, 50)
			})
		},
		onTabChange(index) {
			if (this.tabIndex === index) return
			this.tabIndex = index
			this.resetAndReload()
		},
		resetAndReload() {
			this.list = []
			this.mescroll.resetUpScroll()
		},
		// 购买订单 course 为对象；兑换记录 course 为数组（统一按数组渲染）
		courseList(item) {
			if (!item.course) return []
			return Array.isArray(item.course) ? item.course : [item.course]
		},
		coverUrl(course) {
			const cover = course.cover_image || {}
			return cover.url || ''
		},
		showButtons(item) {
			return orderActions(item).length > 0
		},
		// ===== 展示态与按钮（统一走 utils/courseOrderStatus，列表/详情同一口径）=====
		displayStatusText,
		statusThemeClass,
		isCancellable,
		isPayable,
		isDeletable,
		payBtnText,
		onCancel(item) {
			this.$refs.confirm.open({
				title: '温馨提示',
				content: '确定取消该订单吗？'
			}).then(ok => {
				if (!ok) return
				postRequest(courseOrderCancel, { order_sn: item.order_sn }).then(res => {
					if (res.data.code !== 0) {
						uni.showToast({ title: res.data.msg, icon: 'none' })
						return
					}
					uni.showToast({ title: '已取消', icon: 'none' })
					this.resetAndReload()
				})
			})
		},
		onDelete(item) {
			this.$refs.confirm.open({
				title: '温馨提示',
				content: '确定删除该订单吗？'
			}).then(ok => {
				if (!ok) return
				postRequest(courseOrderDelete, { order_sn: item.order_sn }).then(res => {
					if (res.data.code !== 0) {
						// 40205：订单不可删除
						uni.showToast({ title: res.data.msg, icon: 'none' })
						return
					}
					uni.showToast({ title: '已删除', icon: 'none' })
					this.resetAndReload()
				})
			})
		},
		onPay(item) {
			uni.navigateTo({
				url: `/pages/payment/payment?order_sn=${item.order_sn}&price=${item.amount}&area_code=course`
			})
		},
		goDetail(item) {
			uni.navigateTo({ url: `/pages/course/orderDetail?order_sn=${item.order_sn}` })
		}
	}
}
</script>

<style lang="less" scoped>

.course-order {
	min-height: 100vh;
	background: #f5f5f5;
}

.tab-bar {
	position: fixed;
	left: 0;
	right: 0;
	height: 78rpx;
	background: #ffffff;
	display: flex;
	align-items: center;
	z-index: 20;

	.tab-item {
		position: relative;
		flex: 1;
		height: 100%;
		display: flex;
		align-items: center;
		justify-content: center;

		text {
			font-size: 28rpx;
			color: #666666;
		}

		&.is-active {
			text {
				font-size: 30rpx;
				font-weight: 500;
				color: #000000;
			}
		}

		.tab-line {
			position: absolute;
			left: 50%;
			bottom: 6rpx;
			transform: translateX(-50%);
			width: 40rpx;
			height: 6rpx;
			border-radius: 4rpx;
			background: @mainColor;
		}
	}
}

.list-inner {
	padding: 24rpx 0 60rpx;
}

.order-card {
	background: #ffffff;
	// border-radius: 14rpx;
	padding: 30rpx;
	margin-bottom: 30rpx;

	.order-head {
		display: flex;
		align-items: center;
		justify-content: space-between;
		padding-bottom: 20rpx;

		.order-sn {
			font-size: 28rpx;
			color: #666666;
		}

		.order-status {
			font-size: 28rpx;
			color: @mainColor;

			/* 展示态配色：待支付/已支付沿用主色；已取消/已关闭灰；线下审核态单独上色 */
			&.is-cancel {
				color: #999999;
			}

			&.is-auditing {
				color: #fa8c16;
			}

			&.is-fail {
				color: #f5222d;
			}

			&.is-upload {
				color: #1989fa;
			}
		}

	}

	.course-row {
		display: flex;
		align-items: flex-start;
		padding: 16rpx 0;

		.c-cover {
			width: 171rpx; // 100px
			height: 171rpx;
			border-radius: 14rpx;
			flex-shrink: 0;
			background: #f5f5f5;
		}

		.c-info {
			flex: 1;
			margin-left: 22rpx;
			min-width: 0;

			.c-title {
				font-size: 28rpx;
				font-weight: 500;
				color: #333333;
				// line-height: 40rpx;
				display: -webkit-box;
				-webkit-line-clamp: 2;
				-webkit-box-orient: vertical;
				overflow: hidden;
			}

			.c-tags {
				margin-top: 10rpx;
				display: flex;
				align-items: center;

				.tag {
					padding: 2rpx 10rpx;
					background: #f8f7f7;
					border-radius: 7rpx;
					font-size: 24rpx;
					color: #666666;
					margin-right: 10rpx;
				}
			}
		}

		.c-right {
			display: flex;
			flex-direction: column;
			align-items: flex-end;
			flex-shrink: 0;
			margin-left: 12rpx;

			.c-num {
				font-size: 24rpx;
				color: #999999;
			}

			.c-price {
				// margin-top: 10rpx;
				font-size: 28rpx;
				// color: @mainColor;
			}
		}
	}

	.order-total {
		display: flex;
		justify-content: flex-end;
		padding: 16rpx 0;
		border-top: 1rpx solid #f7f7f7;

		.total-text {
			font-size: 26rpx;
			color: #666666;

			.total-price {
				font-size: 30rpx;
				color: #000000;
			}
		}
	}

	.order-btns {
		display: flex;
		justify-content: flex-end;
		// margin-top: 16rpx;
		padding-top: 24rpx;
		border-top: 1rpx solid #eeeeee;

		.btn {
			margin-left: 20rpx;
			min-width: 160rpx;
			height: 64rpx;
			padding: 0 26rpx;
			border-radius: 32rpx;
			display: flex;
			align-items: center;
			justify-content: center;
			font-size: 28rpx;
			box-sizing: border-box;
		}

		.btn-line {
			border: 1rpx solid #cccccc;
			color: #333333;
		}

		.btn-main {
			background: @mainColor;
			color: #ffffff;
		}
	}
}
</style>
