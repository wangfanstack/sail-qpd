<template>
	<!-- 页面十：他们也在学（设计稿 833_2179；方案第 14 章。接口 §3.4 已支持分页 → 上划加载更多） -->
	<view class="course-learners">
		<nav-bar :title="title" title-color="#000" background="#ffffff" @click-left="$back" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>

		<mescroll-uni :top="barH + 'px'" :down="downOption" :up="upOption" @init="mescrollInit" @up="upCallback">
			<view class="page-inner">
				<view class="header">
					<text class="h-title">Ta们也在学</text>
					<text class="h-sub">正在加入学习最新的50人</text>
				</view>

				<view v-for="(item, index) in list" :key="item.uid || index" class="user-card">
					<image class="u-avatar" :src="avatarUrl(item)" mode="aspectFill" />
					<view class="u-main">
						<text class="u-name">{{ item.nickname }}</text>
						<text v-if="item.course_title" class="u-course">{{ item.course_title }}</text>
					</view>
					<text class="u-time">{{ item.time_text }}</text>
				</view>
			</view>
		</mescroll-uni>
	</view>
</template>

<script>
import { courseLearnPeers } from '@/api'
import { getRequest } from '@/utils/net'

export default {
	data() {
		return {
			barH: uni.getSystemInfoSync().statusBarHeight + 44,
			list: [],
			total: 0, // 全站学习人数（去重总数，不受分页限制；标题 (N人) 用它）
			downOption: {
				use: false // 与课程模块其它列表一致：不做下拉刷新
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
					tip: '暂无数据~'
				}
			},
			mescroll: null
		}
	},
	computed: {
		title() {
			return `Ta们也在学(${parseInt(this.total) || 0}人)`
		}
	},
	methods: {
		mescrollInit(mescroll) {
			this.mescroll = mescroll
		},
		// 分页查询（§3.4：page 从 1 开始、limit 默认 10，当前默认取最新50条；total 为全站学习人数，与分页无关）
		upCallback(page) {
			getRequest(courseLearnPeers, {
				page: 1,
				limit: 50
			}).then(res => {
				let arr = []
				if (res.data.code === 0) {
					const data = res.data.data || {}
					arr = data.list || []
					// total 只有接口给出时才更新（避免后续分页未返回 total 时把标题重置为 0 人）
					const total = parseInt(data.total)
					if (!isNaN(total) && total > 0) this.total = total
				} else {
					uni.showToast({ title: res.data.msg, icon: 'none' })
				}
				if (page.num === 1) this.list = []
				this.list = this.list.concat(arr)
				setTimeout(() => {
					this.mescroll.endSuccess(arr.length, false)
				}, 50)
			}).catch(() => {
				setTimeout(() => {
					this.mescroll.endSuccess(0)
				}, 50)
			})
		},
		avatarUrl(item) {
			const avatar = item.avatar || {}
			return avatar.url || '/static/my/head.png'
		}
	}
}
</script>

<style lang="less" scoped>
.course-learners {
	min-height: 100vh;
	background: #f5f5f5;
}

.page-inner {
	padding: 20rpx 30rpx 60rpx;
}

.header {
	display: flex;
	flex-direction: column;
	padding: 20rpx 8rpx 30rpx;

	.h-title {
		font-size: 51rpx; // 30px
		font-weight: 500;
		color: #333333;
	}

	.h-sub {
		margin-top: 12rpx;
		font-size: 27rpx; // 16px
		color: #999999;
	}
}

.user-card {
	height: 133rpx; // 78px
	background: #ffffff;
	border-radius: 14rpx;
	display: flex;
	align-items: center;
	padding: 0 26rpx;
	box-sizing: border-box;
	margin-bottom: 34rpx;

	.u-avatar {
		width: 82rpx; // 48px
		height: 82rpx;
		border-radius: 50%;
		flex-shrink: 0;
		background: #f5f5f5;
	}

	.u-main {
		flex: 1;
		margin-left: 24rpx;
		display: flex;
		flex-direction: column;
		min-width: 0;

		.u-name {
			font-size: 34rpx; // 20px
			color: #333333;
		}

		.u-course {
			margin-top: 6rpx;
			font-size: 24rpx;
			color: #999999;
			overflow: hidden;
			text-overflow: ellipsis;
			white-space: nowrap;
		}
	}

	.u-time {
		font-size: 24rpx;
		color: #999999;
		flex-shrink: 0;
	}
}
</style>
