<template>
	<!--
		顶部下拉筛选面板（课程列表「综合排序 / 课程类型」共用，方案 §6.2 / §6.3）
		- 形态：遮罩 rgba(0,0,0,0.70) + 白色面板自筛选栏下方展开，底部左右圆角 20px
		- 素材：设计稿 796_3302（排序，垂直列表 + 勾选）/ 796_3123（类型，三列胶囊）
		- 容器自「筛选栏下方」(top: 导航栏底 + offset) 起，**不覆盖导航栏与筛选栏**：
		  面板展开时仍可点「返回」、点「排序 / 课程类型」互相切换；点遮罩关闭
	-->
	<view v-if="visible" class="filter-panel" :style="{ top: topPx + 'px' }">
		<view class="panel-mask" @click="onClose"></view>
		<view class="panel-body">
			<scroll-view scroll-y class="panel-scroll" :style="{ maxHeight: maxHeight + 'rpx' }">
				<!-- 三列胶囊：课程类型 -->
				<view v-if="layout === 'grid'" class="panel-grid">
					<view v-for="(item, idx) in options" :key="idx" class="grid-item"
						:class="{ 'is-active': isActive(item) }" @click="onSelect(item)">
						<text class="grid-text">{{ item.label }}</text>
					</view>
				</view>
				<!-- 垂直列表：排序（布局保持原样） -->
				<view v-else>
					<view v-for="(item, idx) in options" :key="idx" class="panel-item" @click="onSelect(item)">
						<text class="item-text" :class="{ 'is-active': isActive(item) }">{{ item.label }}</text>
						<stat-icon v-if="isActive(item)" type="check" :size="30" color="#FF5500" />
					</view>
				</view>
			</scroll-view>
		</view>
	</view>
</template>

<script>
import StatIcon from './stat-icon.vue'

export default {
	emits: [
		'close',
		'select',
	],

	name: 'CourseFilterPanel',
	components: {
		StatIcon
	},
	props: {
		visible: {
			type: Boolean,
			default: false
		},
		// 选项：[{ label, value }]
		options: {
			type: Array,
			default: () => []
		},
		// 当前选中值
		value: {
			type: [String, Number],
			default: ''
		},
		// 相对导航栏底部的额外下移（px）：用于让面板从筛选栏下方展开
		offset: {
			type: [String, Number],
			default: 0
		},
		maxHeight: {
			type: [String, Number],
			default: 900
		},
		// 面板形态：'list' 垂直列表（排序）/ 'grid' 三列胶囊（课程类型）
		layout: {
			type: String,
			default: 'list'
		}
	},
	data() {
		return {
			// 系统度量统一用 px：状态栏高度（px）+ nav-bar 高度 44px
			barH: uni.getSystemInfoSync().statusBarHeight + 44
		}
	},
	computed: {
		topPx() {
			return this.barH + (parseFloat(this.offset) || 0)
		}
	},
	methods: {
		isActive(item) {
			return String(item.value) === String(this.value)
		},
		onSelect(item) {
			this.$emit('select', item)
		},
		onClose() {
			this.$emit('close')
		}
	}
}
</script>

<style lang="less" scoped>

.filter-panel {
	position: fixed;
	left: 0;
	right: 0;
	bottom: 0;
	z-index: 1000;
}

.panel-mask {
	position: absolute;
	left: 0;
	right: 0;
	top: 0;
	bottom: 0;
	background: rgba(0, 0, 0, 0.70);
}

.panel-body {
	position: relative;
	background: #ffffff;
	border-radius: 0 0 34rpx 34rpx; // 底部左右圆角 20px
	overflow: hidden;
}

.panel-scroll {
	width: 100%;
}

.panel-item {
	height: 80rpx;
	padding: 0 60rpx; // left 35px
	display: flex;
	align-items: center;
	justify-content: space-between;

	.item-text {
		font-size: 27rpx; // 16px
		line-height: 38rpx;
		color: #333333;

		&.is-active {
			color: @mainColor;
		}
	}

	:deep(.stat-icon) {
		flex-shrink: 0;
	}
}

/* 三列胶囊（课程类型面板）：选中项主色描边 + 主色文字 */
.panel-grid {
	display: flex;
	flex-wrap: wrap;
	padding: 30rpx 30rpx 6rpx;
}

.grid-item {
	width: 32%;
	margin: 0 2% 24rpx 0; // 3 列：32% × 3 + 2% × 2（末列无右距）= 100%
	height: 72rpx;
	display: flex;
	align-items: center;
	justify-content: center;
	box-sizing: border-box;
	padding: 0 10rpx;
	border: 1rpx solid #e6e6e6;
	border-radius: 12rpx;
	background: #ffffff;

	&:nth-child(3n) {
		margin-right: 0;
	}

	.grid-text {
		display: block;
		width: 100%;
		text-align: center;
		font-size: 26rpx;
		line-height: 36rpx;
		color: #333333;
		overflow: hidden;
		white-space: nowrap;
		text-overflow: ellipsis;
	}

	&.is-active {
		border-color: @mainColor;

		.grid-text {
			color: @mainColor;
		}
	}
}
</style>
