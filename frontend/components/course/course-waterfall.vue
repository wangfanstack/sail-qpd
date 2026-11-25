<template>
	<!--
		课程卡片瀑布流容器（双列独立，不做行对齐）
		- 「封面在上、文字在下」的 grid 卡片高度会随标题行数变化 → 用两列独立布局实现瀑布流
		- 分配策略：**左列优先**（左列数量始终 ≥ 右列，第一张必在左、奇数时多的一张也在左）
		              + 在此前提下估算卡片高度、优先放入较矮的一列
		- 页面通过 `card` 作用域插槽自行渲染 course-card（便于各页带自己的额外插槽）
		用法：
		<course-waterfall :list="list">
			<template v-slot:card="{ item }">
				<course-card :item="item" mode="grid" @click="goDetail(item)" />
			</template>
		</course-waterfall>
	-->
	<view class="course-waterfall">
		<view class="wf-col">
			<view v-for="(item, index) in columns.left" :key="keyOf(item, index)" class="wf-item">
				<slot name="card" :item="item" :index="index"></slot>
			</view>
		</view>
		<view class="wf-col">
			<view v-for="(item, index) in columns.right" :key="keyOf(item, index)" class="wf-item">
				<slot name="card" :item="item" :index="index"></slot>
			</view>
		</view>
	</view>
</template>

<script>
	// 卡片固定部分高度（rpx）：封面 334 + 信息区内边距 36 + 标签行 30 + 行间距 16 + 底部行 44
	const CARD_BASE_HEIGHT = 460
	// 标题行高（与 course-card 的 .title line-height 一致）
	const TITLE_LINE_HEIGHT = 40
	// 标题单行可容纳字数（16px，信息区可用宽度 334-32rpx），超过即换行
	const CHARS_PER_LINE = 9

	export default {
		name: 'CourseWaterfall',
		props: {
			// 课程列表（详情字段口径同接口文档 §2.2）
			list: {
				type: Array,
				default: () => []
			}
		},
		computed: {
			// 分配规则（**左列优先** + 高度均衡）：
			// 1) 左列数量始终 ≥ 右列 → 第一张一定在左侧；总数为奇数时，多出来的一张也在左侧；
			// 2) 在满足 1) 的前提下，优先放入当前较矮的一列，避免两列高度差过大。
			columns() {
				const left = []
				const right = []
				let leftH = 0
				let rightH = 0
				this.list.forEach(item => {
					const h = this.estimateHeight(item)
					// 放入右列会让右列数量超过左列时，只能放左列
					const canRight = left.length > right.length
					if (!canRight || leftH <= rightH) {
						left.push(item)
						leftH += h
					} else {
						right.push(item)
						rightH += h
					}
				})
				return { left, right }
			}
		},
		methods: {
			keyOf(item, index) {
				const id = item && (item.id || item.course_id)
				return id || 'i' + index
			},
			// 估算卡片高度：标题最多 2 行（超过会被 CSS 截断，不再增高）
			estimateHeight(item) {
				const len = String((item && item.title) || '').length
				const lines = len > CHARS_PER_LINE ? 2 : 1
				return CARD_BASE_HEIGHT + lines * TITLE_LINE_HEIGHT
			}
		}
	}
</script>

<style lang="less" scoped>
	.course-waterfall {
		display: flex;
		align-items: flex-start;
		justify-content: space-between;

		.wf-col {
			width: 334rpx;
			flex-shrink: 0;
		}

		.wf-item {
			width: 334rpx;
			margin-bottom: 26rpx;
		}
	}
</style>
