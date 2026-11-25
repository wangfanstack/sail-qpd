<template>
	<!-- 页面九：学习榜（设计稿 800_1203；方案第 13 章。按学习人数（去重）取 TOP10，无分页） -->
	<view class="course-rank">
		<nav-bar title="学习榜" title-color="#000" background="#ffffff" @click-left="$back" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>

		<mescroll-uni :top="barH + 'px'" :down="downOption" :up="upOption" @init="mescrollInit" @up="upCallback">
			<view class="list-inner">
				<course-card
					v-for="(item, index) in list"
					:key="item.id || index"
					:item="item"
					mode="list"
					:show-rank="true"
					@click="goDetail(item)"
				/>
			</view>
		</mescroll-uni>
	</view>
</template>

<script>
	import { courseRanking } from '@/api'
	import CourseCard from '@/components/course/course-card.vue'
import { getRequest } from '@/utils/net'

	export default {
		components: {
			CourseCard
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
						tip: '暂无数据~'
					}
				},
				mescroll: null
			}
		},
		methods: {
			mescrollInit(mescroll) {
				this.mescroll = mescroll
			},
			upCallback(page) {
				// 接口无分页：仅首屏请求一次（limit=10 → TOP10）
				if (page.num > 1) {
					setTimeout(() => {
						this.mescroll.endSuccess(this.list.length, false)
					}, 50)
					return
				}
				getRequest(courseRanking, { limit: 10 }).then(res => {
					let arr = []
					if (res.data.code === 0) {
						arr = (res.data.data && res.data.data.list) || []
					} else {
						uni.showToast({ title: res.data.msg, icon: 'none' })
					}
					// 卡片统一用 id 跳详情
					arr = arr.map(it => {
						if (!it.id && it.course_id) it.id = it.course_id
						return it
					})
					this.list = arr
					setTimeout(() => {
						this.mescroll.endSuccess(arr.length, false)
					}, 50)
				}).catch(() => {
					setTimeout(() => {
						this.mescroll.endSuccess(0, false)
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
	.course-rank {
		min-height: 100vh;
		background: #f5f5f5;
	}

	.list-inner {
		padding: 24rpx 30rpx 60rpx;
	}
</style>
