<template>
	<!-- 页面一：课程首页（设计稿 781_1577；方案第 5 章） -->
	<view class="course-index">
		<!-- 状态栏占位（沉浸式）：固定在最上层，滚动时内容不会从状态栏下穿过 -->
		<view class="status-bar-hold" :style="{ height: statusBarHeight + 'px' }"></view>

		<mescroll-body :down="downOption" :up="upOption" :bottom="120" @up="upCallback" @init="mescrollInit">
			<!-- 全局 navigationStyle: custom（无原生导航栏）→ 顶部自行让出系统状态栏高度，
			     否则 APP 端搜索框会压在状态栏上（与 pages/home/home.vue 同一处理方式） -->
			<view class="page-inner" :style="{ 'padding-top': statusBarHeight + 'px' }">
				<!-- 搜索 -->
				<view class="search-box">
					<image class="search-icon" src="/static/course/icon_search.svg" mode="aspectFit" />
					<input class="search-input" v-model="keyword" type="text" placeholder="请输入搜索内容"
						placeholder-class="ph" confirm-type="search" @confirm="onSearch" />
					<view class="search-btn" @click="onSearch"><text>搜索</text></view>
				</view>

				<!-- Banner 轮播 -->
				<swiper v-if="swiperList.length" class="banner-swiper" :indicator-dots="swiperList.length > 1"
					indicator-color="rgba(255,255,255,0.5)" indicator-active-color="#ffffff"
					:circular="swiperList.length > 1" :autoplay="swiperList.length > 1" :interval="3000"
					:duration="300">
					<swiper-item v-for="(item, index) in swiperList" :key="index" @click="onBanner(item)">
						<image class="banner-img" :src="bannerUrl(item)" mode="aspectFill" />
					</swiper-item>
				</swiper>
				<view v-else class="banner-swiper banner-placeholder"></view>

				<!-- 金刚区（5 项） -->
				<view class="kongo-wrap">
					<view v-for="(item, index) in kongoList" :key="index" class="kongo-item" hover-class="kongo-hover"
						@click="onKongo(item)">
						<view class="kongo-icon" :style="{ backgroundColor: item.bg }">
							<image class="kongo-img" :src="item.icon" mode="aspectFit" />
						</view>
						<text class="kongo-label">{{ item.label }}</text>
					</view>
				</view>

				<!-- 他们也在看 -->
				<view v-if="peerAvatars.length" class="peers-card" @click="goLearners">
					<image class="peers-img" src="/static/course/tamen.svg" mode="aspectFill"></image>
					<view class="peers-right">
						<view class="avatar-stack">
							<image v-for="(u, i) in peerAvatars" :key="i" class="avatar"
								:class="{ 'is-first': i === 0 }" :src="avatarUrl(u)" mode="aspectFill" />
							<!-- 学习人数：与头像同尺寸的粉色圆徽标，叠在头像圈末尾 -->
							<view class="avatar avatar-count">{{ peerCountText }}</view>
						</view>
					</view>
				</view>

				<!-- 最新课程 -->
				<view class="section-head">
					<text class="section-title">最新课程</text>
					<view class="section-more" @click="goList('最新课程')">
						<text>更多</text>
						<view class="more-arrow"></view>
					</view>
				</view>

				<view class="course-grid">
					<!-- 瀑布流：标题换行即撑开卡片高度，左右两列不做行对齐 -->
					<course-waterfall :list="courseList">
						<template v-slot:card="{ item }">
							<course-card :item="item" mode="grid" @click="goDetail(item)" />
						</template>
					</course-waterfall>
				</view>
			</view>
		</mescroll-body>

		<tabbar currentPage="/pages/course/index" />
		<update-panel />
	</view>
</template>

<script>
import { courseBanner, courseLearnPeers, courseList } from '@/api'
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
			statusBarHeight: uni.getSystemInfoSync().statusBarHeight,
			keyword: '',
			swiperList: [],
			peers: {
				list: [],
				total: 0
			},
			courseList: [],
			kongoList: [{
				label: '全部课程',
				icon: '/static/course/jg_all.svg',
				bg: '#E4F0FA',
				url: '/pages/course/list?title=全部课程'
			}, {
				label: '我的课程',
				icon: '/static/course/jg_my.svg',
				bg: '#FFEFEA',
				url: '/pages/course/my',
				needLogin: true
			}, {
				label: '我的收藏',
				icon: '/static/course/jg_collect.svg',
				bg: '#FFEED4',
				url: '/pages/course/collect',
				needLogin: true
			}, {
				label: '学习榜',
				icon: '/static/course/jg_rank.svg',
				bg: '#D3FFEA',
				url: '/pages/course/rank'
			}, {
				label: '浏览记录',
				icon: '/static/course/jg_history.svg',
				bg: '#EFE8FF',
				url: '/pages/course/history',
				needLogin: true
			}],
			downOption: {
				use: false // 已确认：课程首页不做下拉刷新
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
		// 卡片只展示最近 5 个在学用户（§3.4 已支持分页：按 limit=5 拉取，这里再兜底截断一次）
		peerAvatars() {
			return (this.peers.list || [])
		},
		peerCountText() {
			const total = parseInt(this.peers.total) || 0
			return total >= 100 ? '99+人' : `${total}人`
		}
	},
	onLoad() {
		this.getBanner()
		this.getPeers()
	},
	// mescroll-body 依赖页面级 onReachBottom 触发上拉加载
	onReachBottom() {
		if (this.mescroll) this.mescroll.onReachBottom()
	},
	onShow() {
		// 从详情/列表返回时刷新首屏数据（不做下拉刷新）
		if (this.mescroll) {
			this.courseList = []
			this.mescroll.resetUpScroll()
		}
		this.getPeers()
	},
	methods: {
		mescrollInit(mescroll) {
			this.mescroll = mescroll
		},
		upCallback(page) {
			const params = {
				page: page.num,
				limit: page.size,
				sort: 'latest' // 默认最新
			}
			getRequest(courseList, params).then(res => {
				let arr = []
				if (res.data.code === 0) {
					arr = (res.data.data && res.data.data.list) || []
				} else {
					uni.showToast({ title: res.data.msg, icon: 'none' })
				}
				if (page.num === 1) this.courseList = []
				this.courseList = this.courseList.concat(arr)
				setTimeout(() => {
					this.mescroll.endSuccess(arr.length)
				}, 50)
			}).catch(() => {
				setTimeout(() => {
					this.mescroll.endSuccess(0)
				}, 50)
			})
		},
		getBanner() {
			getRequest(courseBanner).then(res => {
				if (res.data.code === 0) {
					this.swiperList = (res.data.data && res.data.data.list) || []
				}
			})
		},
		getPeers() {
			// §3.4 接口已支持分页：首页卡片只要最近 5 条（total 仍为全站学习人数，用于「99+人」）
			getRequest(courseLearnPeers, { page: 1, limit: 8 }).then(res => {
				if (res.data.code === 0) {
					const data = res.data.data || {}
					this.peers = {
						list: data.list || [],
						total: data.total || 0
					}
				}
			})
		},
		bannerUrl(item) {
			const img = item.image || {}
			return img.url || ''
		},
		avatarUrl(u) {
			const avatar = u.avatar || {}
			return avatar.url || '/static/my/head.png'
		},
		onBanner(item) {
			const type = item.link_type
			const value = item.link_value
			if (type === 'course') {
				uni.navigateTo({ url: `/pages/course/detail?id=${value}` })
			} else if (type === 'category') {
				uni.navigateTo({ url: `/pages/course/list?category_id=${value}` })
			} else if (type === 'url' && value) {
				uni.navigateTo({ url: `/pages/aboutUs/aboutUs?url=${encodeURIComponent(value)}` })
			}
		},
		onKongo(item) {
			if (item.needLogin && !uni.getStorageSync('token')) {
				uni.navigateTo({ url: '/pages/login/login' })
				return
			}
			uni.navigateTo({ url: item.url })
		},
		onSearch() {
			const kw = (this.keyword || '').trim()
			if (!kw) {
				uni.showToast({ title: '请输入课程名称', icon: 'none' })
				return
			}
			uni.navigateTo({ url: `/pages/course/list?keyword=${encodeURIComponent(kw)}` })
		},
		goList(title) {
			uni.navigateTo({ url: `/pages/course/list?title=${encodeURIComponent(title)}&sort=latest` })
		},
		goLearners() {
			uni.navigateTo({ url: '/pages/course/learners' })
		},
		goDetail(item) {
			uni.navigateTo({ url: `/pages/course/detail?id=${item.id}` })
		}
	}
}
</script>

<style lang="less" scoped>

.course-index {
	min-height: 100vh;
	background: #f5f5f5;
}

/* 状态栏占位（沉浸式）：与页面同色，滚动时内容从它下面穿过 */
.status-bar-hold {
	position: fixed;
	top: 0;
	left: 0;
	right: 0;
	z-index: 10;
	background: #f5f5f5;
}

.page-inner {
	padding: 0 30rpx 40rpx;
}

/* 搜索 */
.search-box {
	margin-top: 20rpx;
	height: 75rpx;
	background: #ffffff;
	border-radius: 140rpx;
	display: flex;
	align-items: center;
	padding: 0 24rpx;
	box-sizing: border-box;

	.search-icon {
		width: 28rpx;
		height: 28rpx;
		margin-right: 14rpx;
		flex-shrink: 0;
	}

	.search-input {
		flex: 1;
		height: 100%;
		font-size: 24rpx;
		color: #333333;
	}

	.ph {
		color: #999999;
		font-size: 24rpx;
	}

	.search-btn {
		flex-shrink: 0;
		padding-left: 16rpx;

		text {
			font-size: 24rpx;
			color: #454545;
		}
	}
}

/* Banner */
.banner-swiper {
	margin-top: 18rpx;
	width: 100%;
	height: 344rpx; // 404×202
	border-radius: 14rpx;
	overflow: hidden;

	.banner-img {
		width: 100%;
		height: 100%;
		display: block;
	}
}

.banner-placeholder {
	background: #e6e6e6;
}

/* 金刚区 */
.kongo-wrap {
	margin-top: 34rpx;
	display: flex;
	align-items: flex-start;
	justify-content: space-between;

	.kongo-item {
		flex: 1;
		display: flex;
		flex-direction: column;
		align-items: center;

		.kongo-icon {
			width: 116rpx; // 68px
			height: 116rpx;
			border-radius: 50%;
			display: flex;
			align-items: center;
			justify-content: center;

			.kongo-img {
				width: 66rpx;
				height: 66rpx;
			}
		}

		.kongo-label {
			margin-top: 12rpx;
			font-size: 24rpx;
			color: #333333;
			letter-spacing: 0.5rpx;
		}
	}

	.kongo-hover {
		opacity: 0.85;
		transform: scale(0.96);
	}
}

/* 他们也在看 */
.peers-card {
	margin-top: 34rpx;
	height: 136rpx; // 404×80
	background-image: url("/static/course/tmyzk.svg");
	background-size: 100% 100%; // 铺满整块（素材 1212×240 与区块 404×80 同比例 5.05）
	background-repeat: no-repeat;
	background-position: center;
	border-radius: 14rpx;
	display: flex;
	align-items: center;
	justify-content: space-between;
	padding: 0 26rpx;
	box-sizing: border-box;

	.peers-img {
		width: 284rpx;
		height: 82rpx;
	}

	.peers-right {
		display: flex;
		align-items: center;

		.avatar-stack {
			display: flex;
			align-items: center;

			.avatar {
				width: 68rpx; // 40px
				height: 68rpx;
				border-radius: 50%;
				border: 3rpx solid #ffffff;
				margin-left: -40rpx;

				&.is-first {
					margin-left: 0;
				}
			}

			/* 学习人数徽标：粉色圆底 + 红字，尺寸/白边/重叠量与 .avatar 一致，叠在头像圈末尾。
			   注意：uni-app 编译后 <image> 为带 position:relative 的 uni-image（定位元素），
			   普通 view 是非定位元素会被其盖住 → 必须给徽标显式定位 + z-index 才能叠在最上层 */
			.avatar-count {
				position: relative;
				z-index: 2;
				box-sizing: border-box;
				background: #ffe3e3;
				color: #f91313;
				font-size: 20rpx;
				line-height: 24rpx;
				text-align: center;
				display: flex;
				align-items: center;
				justify-content: center;
			}
		}
	}
}

/* 最新课程 */
.section-head {
	margin-top: 40rpx;
	display: flex;
	align-items: center;
	justify-content: space-between;

	.section-title {
		font-size: 34rpx; // 20px
		font-weight: 600;
		color: #000000;
	}

	.section-more {
		display: flex;
		align-items: center;

		text {
			font-size: 24rpx;
			color: #999999;
		}

		.more-arrow {
			margin-left: 8rpx;
			width: 14rpx;
			height: 14rpx;
			border-right: 3rpx solid #999999;
			border-top: 3rpx solid #999999;
			transform: rotate(45deg);
		}
	}
}

.course-grid {
	margin-top: 26rpx;
}
</style>
