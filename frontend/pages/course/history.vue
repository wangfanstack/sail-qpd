<template>
	<!-- 页面八：浏览记录（设计稿 1385_1406；方案第 12 章。字段/形态与首页「最新课程」一致：双列卡片） -->
	<view class="course-history">
		<nav-bar title="浏览记录" title-color="#000" background="#ffffff" @click-left="$back" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>

		<mescroll-uni :top="barH + 'px'" :down="downOption" :up="upOption" @init="mescrollInit" @up="upCallback">
			<view class="grid-inner">
				<!-- 双列瀑布流（标题换行撑开卡片，两列不做行对齐） -->
				<view class="course-grid">
					<course-waterfall :list="list">
						<template v-slot:card="{ item }">
							<course-card :item="item" mode="grid" @click="goDetail(item)" />
						</template>
					</course-waterfall>
				</view>
			</view>
		</mescroll-uni>
	</view>
</template>

<script>
	import { courseBrowseList } from '@/api'
	import CourseCard from '@/components/course/course-card.vue'
	import CourseWaterfall from '@/components/course/course-waterfall.vue'
import { getRequest } from '@/utils/net'

	export default {
		components: {
			CourseCard,
			CourseWaterfall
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
						tip: '暂无浏览记录~'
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
		methods: {
			mescrollInit(mescroll) {
				this.mescroll = mescroll
			},
			upCallback(page) {
				getRequest(courseBrowseList, {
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
					// 接口返回 course_id，卡片统一用 id：此处做字段兼容
					arr = arr.map(it => {
						if (!it.id && it.course_id) it.id = it.course_id
						return it
					})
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
			goDetail(item) {
				uni.navigateTo({ url: `/pages/course/detail?id=${item.id || item.course_id}` })
			}
		}
	}
</script>

<style lang="less" scoped>
	.course-history {
		min-height: 100vh;
		background: #f5f5f5;
	}

	.grid-inner {
		padding: 24rpx 30rpx 60rpx;
	}

	/* 双列瀑布流由 course-waterfall 组件承担 */
	.course-grid {
		width: 100%;
	}
</style>
