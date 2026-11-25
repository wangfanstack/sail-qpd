<template>
	<!--
		课程卡片（双形态，全站复用）
		- mode="grid"：首页「最新课程」/ 浏览记录 / **我的收藏** —— 双列 196×325（设计稿 781_1577 / 1385_1406 / 794_2267）
		- mode="list"：我的课程 / 学习榜 —— 左图右文 440×140，**封面 100×100 正方形**（设计稿 785_1734 / 800_1203）
		  · `show-stats`（默认 true）控制底部「浏览/收藏/评论」；我的课程传 false 并开 `show-learn-status`（右下角「已学 x/y」/「试看」）
		  · 底部右侧插槽 `bottom-extra`：我的收藏用于放「取消收藏」实心心形（替代统计区，且不显示统计）
		字段口径：接口文档 §2.2；图片为 { path, url } 对象，统一取 .url
	-->
	<view class="course-card" :class="[mode === 'grid' ? 'card-grid' : 'card-list']" @click="$emit('click', item)">
		<!-- 名次（学习榜）：1~3 名用设计稿奖牌图标，4 名及以后用数字徽标 -->
		<image v-if="showRank && rankIcon" class="rank-icon" :src="rankIcon" mode="aspectFit" />
		<view v-else-if="showRank" class="rank-badge">
			<text>{{ item.rank < 10 ? '0' + item.rank : item.rank }}</text>
		</view>

		<!-- 封面 -->
		<view class="cover-wrap">
			<image class="cover" :src="coverUrl" mode="aspectFill" />
			<!-- 封面角标：仅当页面显式开启 show-trial / show-progress 时渲染（我的课程已按新稿去掉，状态改到右下角） -->
			<view v-if="showTrial && isTrial" class="trial-flag">试看</view>
			<view v-if="showProgress && showStudyProgress" class="study-flag">已学{{ learnedLessons }}/{{ lessonCount }}
			</view>
			<!-- 右侧操作插槽（收藏页心形图标） -->
			<view v-if="$slots.extra" class="cover-extra" @click.stop>
				<slot name="extra" :item="item"></slot>
			</view>
		</view>

		<!-- 信息区 -->
		<view class="info-wrap">
			<view class="title">{{ item.title }}</view>

			<view class="tags-row">
				<view v-if="lessonCount > 0" class="tag">{{ lessonCount }}课时</view>
				<text v-if="item.category_name" class="tag">{{ item.category_name }}</text>
			</view>

			<view class="bottom-row">
				<view class="price-wrap">
					<block v-if="isFree">
						<text class="price-text">限时免费</text>
					</block>
					<block v-else>
						<text class="symbol">￥</text>
						<text class="integer">{{ formatPriceInt(item.price) }}</text>
						<text class="decimal">{{ formatPriceDec(item.price) }}</text>
					</block>
				</view>

				<!-- 我的课程（对照设计稿 785_1734）：右下角只显示学习状态「已学 x/y」/「试看」 -->
				<text v-if="showLearnStatus && learnStatusText" class="learn-status">{{ learnStatusText }}</text>

				<!-- 其它列表：grid 仅浏览数；list 浏览/收藏/评论 三项 -->
				<view v-else-if="showStats" class="stats-wrap">
					<view class="stat-item">
						<stat-icon type="eye" :size="26" />
						<text>{{ viewText }}</text>
					</view>
					<block v-if="mode === 'list'">
						<view class="stat-item">
							<stat-icon type="heart" :size="26" />
							<text>{{ item.favorite_count || 0 }}</text>
						</view>
						<view class="stat-item">
							<stat-icon type="comment" :size="26" />
							<text>{{ item.comment_count || 0 }}</text>
						</view>
					</block>
				</view>

				<!-- 底部右侧自定义插槽（我的收藏：价格右侧的实心心形 + 取消收藏气泡） -->
				<view v-else-if="$slots['bottom-extra']" class="bottom-extra" @click.stop>
					<slot name="bottom-extra" :item="item"></slot>
				</view>
			</view>
		</view>
	</view>
</template>

<script>
import StatIcon from './stat-icon.vue'

export default {
	emits: [
		'click',
	],

	name: 'CourseCard',
	components: {
		StatIcon
	},
	props: {
		item: {
			type: Object,
			default: () => ({})
		},
		// grid（双列）| list（左图右文）
		mode: {
			type: String,
			default: 'grid'
		},
		// 是否展示名次徽标（学习榜）
		showRank: {
			type: Boolean,
			default: false
		},
		// 是否展示「试看」标识
		showTrial: {
			type: Boolean,
			default: false
		},
		// 是否展示「已学 N/M」徽标
		showProgress: {
			type: Boolean,
			default: false
		},
		// 是否展示底部统计（浏览 / 收藏 / 评论）
		showStats: {
			type: Boolean,
			default: true
		},
		// 是否在右下角展示学习状态（已学 x/y / 试看）——我的课程用
		showLearnStatus: {
			type: Boolean,
			default: false
		}
	},
	computed: {
		coverUrl() {
			const cover = this.item.cover_image || {}
			return cover.url || this.item.cover_image_url || ''
		},
		// 学习榜前三名的奖牌图标（设计导出素材 static/course/1st|2nd|3rd.svg，图内已含名次数字）
		rankIcon() {
			const names = { 1: '1st', 2: '2nd', 3: '3rd' }
			const name = names[parseInt(this.item.rank)]
			return name ? '/static/course/' + name + '.svg' : ''
		},
		// 课时总数（接口 §1.4/§2.2：lesson_count = 该课程未删除 course_video 数，一个视频即一个课时）
		lessonCount() {
			return parseInt(this.item.lesson_count) || 0
		},
		isFree() {
			return this.item.is_free == 1 || this.item.type === 'free'
		},
		isTrial() {
			// 我的课程：source=trial 表示仅试看获得；我的收藏：未购买且有进度
			return this.item.source === 'trial'
		},
		// 已学课时数（我的课程/收藏列表：learned_lessons）
		learnedLessons() {
			return parseInt(this.item.learned_lessons) || 0
		},
		showStudyProgress() {
			return this.lessonCount > 0
		},
		// 我的课程右下角状态文案：试看（source=trial）优先，其次「已学 x/y」
		learnStatusText() {
			if (this.item.source === 'trial') return '试看'
			if (this.lessonCount > 0) return `已学 ${this.learnedLessons}/${this.lessonCount}`
			return ''
		},
		viewText() {
			const n = parseInt(this.item.view_count) || 0
			if (n > 9999) {
				return (n / 10000).toFixed(1) + 'w'
			}
			return String(n)
		}
	},
	methods: {
		formatPriceInt(price) {
			let str = String(price === null || price === undefined ? '0' : price)
			let idx = str.indexOf('.')
			return idx >= 0 ? str.substring(0, idx) + '.' : str
		},
		formatPriceDec(price) {
			let str = String(price === null || price === undefined ? '0' : price)
			let idx = str.indexOf('.')
			return idx >= 0 ? str.substring(idx + 1) : ''
		}
	}
}
</script>

<style lang="less" scoped>

.course-card {
	position: relative;
	background: #ffffff;
	border-radius: 14rpx;
	overflow: hidden;

	.cover-wrap {
		position: relative;
		overflow: hidden;
		background: #f5f5f5;

		.cover {
			display: block;
			width: 100%;
			height: 100%;
		}

		.trial-flag {
			position: absolute;
			left: 12rpx;
			top: 12rpx;
			padding: 0 12rpx;
			height: 36rpx;
			line-height: 36rpx;
			border-radius: 8rpx;
			background: rgba(255, 85, 0, 0.9);
			color: #ffffff;
			font-size: 20rpx;
		}

		.study-flag {
			position: absolute;
			left: 12rpx;
			bottom: 12rpx;
			padding: 0 12rpx;
			height: 36rpx;
			line-height: 36rpx;
			border-radius: 8rpx;
			background: #4ea5ec;
			color: #ffffff;
			font-size: 20rpx;
			letter-spacing: 1rpx;
		}

		.cover-extra {
			position: absolute;
			right: 0;
			bottom: 0;
		}
	}

	.info-wrap {
		display: flex;
		flex-direction: column;
		justify-content: space-between;
	}

	.title {
		color: #000;
		font-size: 28rpx;
		line-height: 40rpx;
		word-break: break-all;
		display: -webkit-box;
		-webkit-line-clamp: 2;
		-webkit-box-orient: vertical;
		overflow: hidden;
		text-overflow: ellipsis;
	}

	.tags-row {
		display: flex;
		align-items: center;
		flex-wrap: nowrap;
		overflow: hidden;

		.tag {
			flex-shrink: 0;
			padding: 2rpx 10rpx;
			background: #f8f7f7;
			border-radius: 7rpx;
			font-size: 24rpx;
			color: #666666;
			margin-right: 10rpx;
		}
	}

	.bottom-row {
		display: flex;
		align-items: flex-end;
		justify-content: space-between;

		.price-wrap {
			display: flex;
			align-items: flex-end;
			color: @mainColor;
			line-height: 1;

			.symbol {
				font-size: 20rpx;
			}

			.integer {
				font-size: 34rpx;
				font-weight: 500;
			}

			.decimal {
				font-size: 20rpx;
			}

			.price-text {
				font-size: 32rpx;
				color: @mainColor;
			}
		}

		/* 右下角自定义插槽（我的收藏心形） */
		.bottom-extra {
			display: flex;
			align-items: center;
			flex-shrink: 0;
		}

		/* 我的课程右下角：已学 x/y / 试看（与价格同色） */
		.learn-status {
			flex-shrink: 0;
			font-size: 28rpx;
			color: @mainColor;
		}

		.stats-wrap {
			display: flex;
			align-items: center;

			.stat-item {
				display: flex;
				align-items: center;
				margin-left: 16rpx;
				font-size: 20rpx;
				color: #999999;

				/* stat-icon 组件根节点在父作用域内，用 margin 控制间距 */
				:deep(.stat-icon) {
					margin-right: 6rpx;
				}
			}
		}
	}

	/* 名次徽标（学习榜 4 名及以后） */
	.rank-badge {
		position: absolute;
		left: 0;
		top: 0;
		z-index: 2;
		min-width: 56rpx;
		height: 58rpx;
		padding: 0 8rpx;
		border-radius: 0 0 20rpx 0;
		background: #999999;
		color: #ffffff;
		font-size: 32rpx;
		display: flex;
		align-items: center;
		justify-content: center;
	}

	/* 名次奖牌图标（学习榜 1~3 名）：设计导出素材 56×52 → 96×89rpx（750rpx / 440 设计宽 ≈ 1.7） */
	.rank-icon {
		position: absolute;
		left: 0;
		top: 0;
		z-index: 2;
		width: 96rpx;
		height: 89rpx;
	}
}

/* 双列形态：封面 1:1（334rpx）；信息区**高度由内容撑开**（标题换行即撑开，配合瀑布流两列独立、不做行对齐） */
.card-grid {
	width: 334rpx;
	// box-shadow: 0 4rpx 16rpx rgba(0, 0, 0, 0.04);

	.cover-wrap {
		width: 334rpx;
		height: 334rpx;
	}

	.info-wrap {
		padding: 16rpx 16rpx 20rpx;

		.tags-row {
			margin-top: 12rpx;
		}

		.bottom-row {
			margin-top: 16rpx;
		}
	}
}

/* 左图右文形态：440×140 → 750×239rpx（设计稿 785_1734 / 800_1203：封面 100×100 正方形，left/top 20） */
.card-list {
	width: 100%;
	display: flex;
	flex-direction: row;
	padding: 34rpx; // 20px
	box-sizing: border-box;
	// box-shadow: 0 4rpx 16rpx rgba(0, 0, 0, 0.04);
	margin-bottom: 34rpx; // 卡片间距 20px
	border-radius: 0;

	.cover-wrap {
		width: 171rpx; // 100px —— 正方形封面
		height: 171rpx;
		border-radius: 14rpx;
		flex-shrink: 0;
	}

	.info-wrap {
		flex: 1;
		margin-left: 24rpx;
		height: 171rpx;
		min-width: 0;
	}

	.title {
		font-size: 28rpx;
		line-height: 40rpx;
	}
}
</style>
