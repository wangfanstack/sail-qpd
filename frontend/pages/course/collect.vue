<template>
	<!-- 页面四：我的收藏（设计稿 794_2267 / 792_2015；方案第 8 章） -->
	<view class="course-collect">
		<nav-bar title="我的收藏" title-color="#000" background="#ffffff" @click-left="$back" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
			<template v-slot:right>
				<view class="clear-btn" @click="onClear">
					<!-- <view class="clear-icon"></view> -->
					<text>清空</text>
				</view>
			</template>
		</nav-bar>

		<mescroll-uni :top="barH + 'px'" :down="downOption" :up="upOption" @init="mescrollInit" @up="upCallback">
			<view class="list-inner">
				<!-- 对照设计稿：**双列瀑布流网格卡片**（方形封面）+ 价格右侧实心心形；不显示浏览/收藏/评论 -->
				<view class="course-grid">
					<course-waterfall :list="list">
						<template v-slot:card="{ item }">
							<course-card :item="item" mode="grid" :show-stats="false" @click="goDetail(item)">
								<template v-slot:bottom-extra>
									<!-- 点击心形直接取消收藏（与课程详情底栏一致，不做气泡二次确认） -->
									<view class="heart-btn" @click.stop="cancelCollect(item)">
										<stat-icon type="heart-fill" :size="46" />
									</view>
								</template>
							</course-card>
						</template>
					</course-waterfall>
				</view>
			</view>
		</mescroll-uni>

		<confirm-popup ref="confirm" />
	</view>
</template>

<script>
import { courseFavoriteCancel, courseFavoriteClear, courseFavoriteList } from '@/api'
import CourseCard from '@/components/course/course-card.vue'
import CourseWaterfall from '@/components/course/course-waterfall.vue'
import ConfirmPopup from '@/components/course/confirm-popup.vue'
import StatIcon from '@/components/course/stat-icon.vue'
import { getRequest, postRequest } from '@/utils/net'

export default {
	components: {
		CourseCard,
		CourseWaterfall,
		ConfirmPopup,
		StatIcon
	},
	data() {
		return {
			barH: uni.getSystemInfoSync().statusBarHeight + 44,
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
					tip: '还没有收藏的课程~'
				}
			},
			mescroll: null
		}
	},
	onLoad() {
		if (!uni.getStorageSync('token')) {
			uni.navigateTo({ url: '/pages/login/login' })
		}
	},
	onShow() {
		// 从详情返回时刷新（可能已在详情页取消收藏）
		if (this.mescroll) this.resetAndReload()
	},
	methods: {
		mescrollInit(mescroll) {
			this.mescroll = mescroll
		},
		upCallback(page) {
			getRequest(courseFavoriteList, {
				page: page.num,
				limit: page.size
			}).then(res => {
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
		resetAndReload() {
			this.list = []
			this.mescroll.resetUpScroll()
		},
		// 点击心形**直接取消收藏**（与课程详情底栏一致：无气泡、无二次确认）
		cancelCollect(item) {
			postRequest(courseFavoriteCancel, { course_id: item.id }).then(res => {
				if (res.data.code !== 0) {
					uni.showToast({ title: res.data.msg, icon: 'none' })
					return
				}
				// 本地移除，保持分页位置
				this.list = this.list.filter(it => String(it.id) !== String(item.id))
				uni.showToast({ title: '已取消收藏', icon: 'none' })
			})
		},
		onClear() {
			if (!this.list.length) {
				uni.showToast({ title: '暂无收藏', icon: 'none' })
				return
			}
			this.$refs.confirm.open({
				title: '温馨提示',
				content: '确定清空我的收藏吗？'
			}).then(ok => {
				if (!ok) return
				postRequest(courseFavoriteClear, {}).then(res => {
					if (res.data.code !== 0) {
						uni.showToast({ title: res.data.msg, icon: 'none' })
						return
					}
					const cleared = (res.data.data && res.data.data.cleared) || 0
					uni.showToast({ title: `已清空 ${cleared} 个收藏`, icon: 'none' })
					this.resetAndReload()
				})
			})
		},
		goDetail(item) {
			uni.navigateTo({ url: `/pages/course/detail?id=${item.id}` })
		}
	}
}
</script>

<style lang="less" scoped>

.course-collect {
	min-height: 100vh;
	background: #f5f5f5;
}

.clear-btn {
	display: flex;
	align-items: center;
	padding: 0 10rpx;

	/* CSS 绘制垃圾桶（设计稿：图标 + 「清空」） */
	.clear-icon {
		position: relative;
		width: 24rpx;
		height: 26rpx;
		margin-right: 10rpx;
		border: 2rpx solid #999999;
		border-top: none;
		border-radius: 0 0 4rpx 4rpx;

		&::before {
			content: '';
			position: absolute;
			left: -6rpx;
			top: -10rpx;
			width: 32rpx;
			height: 2rpx;
			background: #999999;
		}

		&::after {
			content: '';
			position: absolute;
			left: 50%;
			top: -20rpx;
			transform: translateX(-50%);
			width: 12rpx;
			height: 8rpx;
			border: 2rpx solid #999999;
			border-bottom: none;
			border-radius: 4rpx 4rpx 0 0;
		}
	}

	text {
		font-size: 30rpx; // 18px
		color: #999999;
	}
}

.list-inner {
	padding: 24rpx 30rpx 60rpx;
}

/* 双列瀑布流由 course-waterfall 组件承担（与课程首页「最新课程」一致） */
.course-grid {
	width: 100%;
}

/* 价格右侧的实心红心：点击**直接取消收藏**（与课程详情底栏一致，无气泡二次确认） */
.heart-btn {
	display: flex;
	align-items: center;
	justify-content: center;
	padding: 4rpx 0 0 12rpx;
}
</style>
