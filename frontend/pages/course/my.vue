<template>
	<!-- 页面七：我的课程（设计稿 785_1734；方案第 11 章，已拍板 A7=B：4 个 Tab） -->
	<view class="course-my">
		<nav-bar title="我的课程" title-color="#000" background="#ffffff" @click-left="$back" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>

		<view class="tab-bar" :style="{ top: barH + 'px' }">
			<view v-for="(item, index) in tabs" :key="index" class="tab-item"
				:class="{ 'is-active': tabIndex === index }" @click="onTabChange(index)">
				<text>{{ item.label }}</text>
				<!-- <view v-if="item.count > 0" class="tab-count">{{ item.count > 99 ? '99+' : item.count }}</view> -->
				<view v-if="tabIndex === index" class="tab-line"></view>
			</view>
		</view>

		<mescroll-uni :top="(barH + tabBarH) + 'px'" :down="downOption" :up="upOption" @init="mescrollInit"
			@up="upCallback">
			<view class="list-inner">
				<!-- 对照设计稿 785_1734：封面正方形；不显示封面状态角标；不显示浏览/收藏/评论；
				     右下角只显示学习状态（已学 x/y 或 试看） -->
				<course-card v-for="(item, index) in list" :key="item.course_id || index" :item="item" mode="list"
					:show-stats="false" :show-learn-status="true" @click="goDetail(item)" />
			</view>
		</mescroll-uni>
	</view>
</template>

<script>
import { courseLearnOverview } from '@/api'
import CourseCard from '@/components/course/course-card.vue'
import { getRequest } from '@/utils/net'

export default {
	components: {
		CourseCard
	},
	data() {
		return {
			barH: uni.getSystemInfoSync().statusBarHeight + 44,
			tabs: [{
				label: '全部',
				status: '',
				count: 0
			}, {
				label: '待学习',
				status: 0,
				count: 0
			}, {
				label: '学习中',
				status: 1,
				count: 0
			}, {
				label: '已完成',
				status: 2,
				count: 0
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
					tip: '还没有相关课程~'
				}
			},
			mescroll: null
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
		if (this.mescroll) this.resetAndReload()
	},
	methods: {
		mescrollInit(mescroll) {
			this.mescroll = mescroll
		},
		upCallback(page) {
			const params = {
				page: page.num,
				limit: page.size
			}
			const status = this.tabs[this.tabIndex].status
			if (status !== '') params.status = status

			getRequest(courseLearnOverview, params).then(res => {
				let arr = []
				if (res.data.code === 0) {
					const data = res.data.data || {}
					arr = data.list || []
					this.applyStats(data.stats || {})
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
		// Tab 角标数量来自 stats（已拍板 B12：不做大区块，仅用角标）
		applyStats(stats) {
			const map = {
				0: stats.pending_count,
				1: stats.learning_count,
				2: stats.finished_count
			}
			this.tabs.forEach((t, i) => {
				if (i === 0) {
					t.count = (parseInt(stats.pending_count) || 0) + (parseInt(stats.learning_count) || 0) + (parseInt(stats.finished_count) || 0)
				} else {
					t.count = parseInt(map[t.status]) || 0
				}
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
		goDetail(item) {
			uni.navigateTo({ url: `/pages/course/detail?id=${item.course_id}` })
		}
	}
}
</script>

<style lang="less" scoped>

.course-my {
	min-height: 100vh;
	background: #f5f5f5;
}

.tab-bar {
	position: fixed;
	left: 0;
	right: 0;
	height: 78rpx; // 与 computed 的 tabBarH 保持一致（列表页偏移用它换算）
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

		.tab-count {
			margin-left: 6rpx;
			min-width: 32rpx;
			height: 32rpx;
			padding: 0 8rpx;
			border-radius: 16rpx;
			background: #ffefea;
			color: @mainColor;
			font-size: 20rpx;
			line-height: 32rpx;
			text-align: center;
			box-sizing: border-box;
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
</style>
