<template>
	<!-- 页面二：全部课程列表（设计稿 907_1185 / 排序面板 796_3302 / 类型面板 796_3123；方案第 6 章） -->
	<view class="course-list-page">
		<nav-bar :title="pageTitle" title-color="#000" background="#ffffff" @click-left="$back" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>

		<!-- 筛选栏（设计稿：筛选在上、搜索在下；下拉指示为实心三角，取设计稿导出的 SVG） -->
		<view class="filter-bar" :style="{ top: filterTop + 'px' }">
			<view class="filter-item" :class="{ 'is-active': showSort || sort !== 'latest' }" @click="openSort">
				<text>{{ sortLabel }}</text>
				<image class="caret" :src="sortCaret" mode="aspectFit" />
			</view>
			<view class="filter-item" :class="{ 'is-active': showCategory || categoryId > 0 }" @click="openCategory">
				<text>{{ categoryLabel }}</text>
				<image class="caret" :src="categoryCaret" mode="aspectFit" />
			</view>
		</view>

		<!-- 搜索 -->
		<view class="search-box" :style="{ top: searchTop + 'px' }">
			<image class="search-icon" src="/static/course/icon_search.svg" mode="aspectFit" />
			<input class="search-input" v-model="keyword" type="text" placeholder="请输入搜索内容" placeholder-class="ph"
				confirm-type="search" @confirm="onSearch" />
			<view class="search-clear" v-if="keyword" @click="clearKeyword"></view>
			<view class="search-btn" @click="onSearch"><text>搜索</text></view>
		</view>

		<mescroll-uni :top="scrollTop + 'px'" :down="downOption" :up="upOption" @init="mescrollInit" @up="upCallback">
			<view class="list-inner">
				<!-- 与课程首页「最新课程」一致的**双列瀑布流**（标题换行撑开卡片，两列不做行对齐） -->
				<view class="course-grid">
					<course-waterfall :list="list">
						<template v-slot:card="{ item }">
							<course-card :item="item" mode="grid" @click="goDetail(item)" />
						</template>
					</course-waterfall>
				</view>
			</view>
		</mescroll-uni>

		<!-- 排序面板（自筛选栏下方展开，筛选栏保持可见） -->
		<filter-panel :visible="showSort" :options="sortOptions" :value="sort" :offset="filterBarH" @select="onSelectSort"
			@close="showSort = false" />

		<!-- 类型面板（三列胶囊，见设计稿 796_3123） -->
		<filter-panel :visible="showCategory" :options="categoryOptions" :value="categoryId" :offset="filterBarH"
			layout="grid" @select="onSelectCategory" @close="showCategory = false" />
	</view>
</template>

<script>
import { courseCategoryList, courseList } from '@/api'
import CourseCard from '@/components/course/course-card.vue'
import CourseWaterfall from '@/components/course/course-waterfall.vue'
import FilterPanel from '@/components/course/filter-panel.vue'
import { getRequest } from '@/utils/net'

export default {
	components: {
		CourseCard,
		CourseWaterfall,
		FilterPanel
	},
	data() {
		return {
			barH: uni.getSystemInfoSync().statusBarHeight + 44,
			pageTitle: '全部课程',
			keyword: '',
			sort: 'latest',
			sortLabel: '最新',
			categoryId: 0,
			categoryLabel: '课程类型',
			showSort: false,
			showCategory: false,
			sortOptions: [{
				label: '最新',
				value: 'latest'
			}, {
				label: '学习人数',
				value: 'learning'
			}, {
				label: '点击量',
				value: 'click'
			}, {
				label: '评论数',
				value: 'comment'
			}, {
				label: '收藏数',
				value: 'favorite'
			}],
			categoryOptions: [{
				label: '全部',
				value: 0,
				name: ''
			}],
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
					tip: '暂无相关课程~'
				}
			},
			mescroll: null
		}
	},
	computed: {
		/*
		 * 单位约定（重要）：
		 * - 系统度量（状态栏高度、nav-bar 高度 44px）本身就是 px → 必须用 px，不能用 rpx，
		 *   否则在非 375pt 宽机型（Plus/Max、折叠屏、iPad）或横屏下会与导航栏底部错位；
		 * - 设计稿尺寸用 rpx → 与 px 混用时统一经 uni.upx2px() 换算，避免手算常量在异形屏漂移；
		 * - 固定区顺序（设计稿）：nav(状态栏+44px) → 筛选栏 → 搜索 → 列表
		 */
		filterBarH() {
			return uni.upx2px(88) // 筛选栏高度 88rpx
		},
		rowGap() {
			return uni.upx2px(30) // 固定区间距 30rpx（≈15px）
		},
		searchH() {
			return uni.upx2px(75) // 搜索框高度 75rpx
		},
		filterTop() {
			return this.barH
		},
		searchTop() {
			return this.barH + this.filterBarH + this.rowGap
		},
		scrollTop() {
			return this.searchTop + this.searchH + this.rowGap
		},
		// 下拉三角（设计稿导出素材：收起 #333 / 展开与选中 #FF5500）
		sortCaret() {
			return this.caretSrc(this.showSort, this.sort !== 'latest')
		},
		categoryCaret() {
			return this.caretSrc(this.showCategory, this.categoryId > 0)
		}
	},
	onLoad(options) {
		options = options || {}
		// URL 参数中的中文需显式解码：跳转方用 encodeURIComponent 编码（如首页「更多」的 title、
		// 搜索关键词），而 App 端 onLoad 的 options 不会自动解码 → 头部标题会显示 %E6%9C%80…
		// 编码串（H5 端框架多已解码）。只对含 '%' 的值解码：中文解码后不含 '%'，
		// 据此保证幂等、不致二次解码，并兜住非法序列。
		const dec = (v) => {
			if (!v || typeof v !== 'string' || v.indexOf('%') < 0) return v || ''
			try {
				return decodeURIComponent(v)
			} catch (e) {
				return v
			}
		}
		if (options.title) this.pageTitle = dec(options.title)
		if (options.keyword) {
			this.keyword = dec(options.keyword)
			this.pageTitle = `搜索：${this.keyword}`
		}
		if (options.sort) {
			this.sort = options.sort
			const hit = this.sortOptions.find(o => o.value === options.sort)
			if (hit) this.sortLabel = hit.label
		}
		if (options.category_id) {
			this.categoryId = parseInt(options.category_id) || 0
		}
		this.getCategoryList()
	},
	methods: {
		mescrollInit(mescroll) {
			this.mescroll = mescroll
		},
		// 三角素材选择：展开中 → 主色正三角；已选中但收起 → 主色倒三角；未选中 → 灰色倒三角
		caretSrc(open, active) {
			if (open) return '/static/course/caret_up_active.svg'
			return active ? '/static/course/caret_down_active.svg' : '/static/course/caret_down.svg'
		},
		upCallback(page) {
			const params = {
				page: page.num,
				limit: page.size,
				sort: this.sort
			}
			if (this.categoryId > 0) params.category_id = this.categoryId
			if (this.keyword) params.keyword = this.keyword

			getRequest(courseList, params).then(res => {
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
		getCategoryList() {
			getRequest(courseCategoryList).then(res => {
				if (res.data.code !== 0) return
				const arr = (res.data.data && res.data.data.list) || []
				const options = [{
					label: '全部',
					value: 0,
					name: ''
				}]
				arr.forEach(c => {
					options.push({
						label: c.name,
						value: c.id,
						name: c.name
					})
				})
				this.categoryOptions = options
				if (this.categoryId > 0) {
					const hit = options.find(o => String(o.value) === String(this.categoryId))
					if (hit) this.categoryLabel = hit.name
				}
			})
		},
		// 两个面板互斥，且再次点击当前项收起：
		// 面板容器自筛选栏下方起、不覆盖导航栏与筛选栏 → 展开时任一点击筛选栏即可切换/收起
		openSort() {
			const next = !this.showSort
			this.showCategory = false
			this.showSort = next
		},
		openCategory() {
			const next = !this.showCategory
			this.showSort = false
			this.showCategory = next
		},
		onSelectSort(item) {
			this.showSort = false
			if (this.sort === item.value) return
			this.sort = item.value
			this.sortLabel = item.label
			this.resetAndReload()
		},
		onSelectCategory(item) {
			this.showCategory = false
			if (String(this.categoryId) === String(item.value)) return
			this.categoryId = item.value
			this.categoryLabel = item.value > 0 ? item.label : '课程类型'
			this.resetAndReload()
		},
		onSearch() {
			const kw = (this.keyword || '').trim()
			if (!kw) {
				uni.showToast({ title: '请输入课程名称', icon: 'none' })
				return
			}
			this.keyword = kw
			this.pageTitle = `搜索：${kw}`
			this.resetAndReload()
		},
		clearKeyword() {
			this.keyword = ''
			this.pageTitle = '全部课程'
			this.resetAndReload()
		},
		resetAndReload() {
			this.list = []
			this.mescroll.resetUpScroll()
		},
		goDetail(item) {
			uni.navigateTo({ url: `/pages/course/detail?id=${item.id}` })
		}
	}
}
</script>

<style lang="less" scoped>

.course-list-page {
	min-height: 100vh;
	background: #f5f5f5;
}

.search-box {
	position: fixed;
	left: 30rpx;
	right: 30rpx;
	height: 75rpx;
	background: #ffffff;
	border-radius: 140rpx;
	display: flex;
	align-items: center;
	padding: 0 24rpx;
	box-sizing: border-box;
	z-index: 10;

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

	.search-clear {
		width: 32rpx;
		height: 32rpx;
		position: relative;
		flex-shrink: 0;

		&::before,
		&::after {
			content: '';
			position: absolute;
			left: 50%;
			top: 50%;
			width: 24rpx;
			height: 2rpx;
			background: #cccccc;
		}

		&::before {
			transform: translate(-50%, -50%) rotate(45deg);
		}

		&::after {
			transform: translate(-50%, -50%) rotate(-45deg);
		}
	}

	.search-btn {
		flex-shrink: 0;
		padding-left: 12rpx;

		text {
			font-size: 24rpx;
			color: #454545;
		}
	}
}

.filter-bar {
	position: fixed;
	left: 0;
	right: 0;
	background: #ffffff;
	display: flex;
	align-items: center;
	z-index: 10;
	border-bottom: 1rpx solid #f0f0f0;

	.filter-item {
		flex: 1;
		height: 88rpx;
		display: flex;
		align-items: center;
		justify-content: center;

		text {
			font-size: 28rpx;
			color: #333333;
		}

		// 下拉三角：设计稿导出素材（8×8px → 约 14rpx）
		.caret {
			margin-left: 10rpx;
			width: 14rpx;
			height: 14rpx;
			flex-shrink: 0;
		}

		&.is-active {
			text {
				color: @mainColor;
			}
		}
	}
}

.list-inner {
	padding: 24rpx 30rpx 60rpx;
}

/* 双列瀑布流由 course-waterfall 组件承担（列宽 334rpx，列间距约 22rpx） */
.course-grid {
	width: 100%;
}
</style>
