<template>
	<!-- 星级评分：评论列表展示 + 评论弹窗打分复用（接口 score 为 1~5 整数） -->
	<view class="star-rate" :class="{ 'is-readonly': readonly }">
		<view v-for="(n, i) in 5" :key="i" class="star-item" :style="{ marginRight: gap + 'rpx' }" @click.stop="onTap(n)">
			<text class="star-glyph" :class="{ 'is-on': n <= value }" :style="{ fontSize: size + 'rpx' }">{{ n <= value ? '★' : '☆' }}</text>
		</view>
	</view>
</template>

<script>
	export default {
	emits: [
		'change',
		'input',
	],

		name: 'CourseStarRate',
		props: {
			value: {
				type: [Number, String],
				default: 0
			},
			size: {
				type: [Number, String],
				default: 26
			},
			gap: {
				type: [Number, String],
				default: 8
			},
			readonly: {
				type: Boolean,
				default: true
			}
		},

		methods: {
			onTap(n) {
				if (this.readonly) return
				this.$emit('input', n)
				this.$emit('change', n)
			}
		}
	}
</script>

<style lang="less" scoped>
	.star-rate {
		display: flex;
		align-items: center;
		flex-direction: row;

		.star-item {
			display: flex;
			align-items: center;
			justify-content: center;
		}

		.star-glyph {
			display: block;
			line-height: 1;
			color: #d9d9d9;

			&.is-on {
				color: #ff9500;
			}
		}
	}
</style>
