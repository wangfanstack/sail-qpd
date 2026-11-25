<template>
	<!--
		课程板块通用小图标
		- 优先使用设计稿导出素材（15×15 / 23×23 SVG，已按设计色值放入 static/course）
		- 设计稿未导出的（播放/锁/勾选）用 CSS 绘制兜底，后续有素材时只替换 imgMap 或本组件内部实现
		type: eye（浏览量/学习人数）| heart（收藏-描边，统计用）| heart-fill（收藏-实心红心，已收藏态）
		      heart-dark（收藏-深灰，详情底栏未收藏）| comment（评论）| comment-dark（评论-深灰，详情底栏）
		      play（播放）| lock（锁）| check（勾选）
	-->
	<view class="stat-icon" :class="'icon-' + type" :style="boxStyle">
		<image v-if="imgSrc" class="icon-img" :src="imgSrc" mode="aspectFit" />
		<view v-else class="inner"></view>
	</view>
</template>

<script>
// 设计稿素材映射（颜色随素材固定，如需换色在 static/course 下派生新文件）
const IMG_MAP = {
	eye: '/static/course/icon_eye.svg',
	heart: '/static/course/icon_heart.svg',
	'heart-fill': '/static/course/icon_heart_fill.svg',
	'heart-dark': '/static/course/icon_heart_dark.svg',
	comment: '/static/course/icon_comment.svg',
	'comment-dark': '/static/course/icon_comment_dark.svg'
}

export default {
	name: 'CourseStatIcon',
	props: {
		type: {
			type: String,
			default: 'eye'
		},
		// 尺寸（rpx）
		size: {
			type: [Number, String],
			default: 26
		},
		// 仅 CSS 绘制的图标（play/lock/check）使用该颜色
		color: {
			type: String,
			default: '#999999'
		}
	},
	computed: {
		imgSrc() {
			return IMG_MAP[this.type] || ''
		},
		boxStyle() {
			const s = parseFloat(this.size) || 26
			return {
				width: s + 'rpx',
				height: (this.imgSrc ? s : s * 0.85) + 'rpx',
				'--icon-color': this.color
			}
		}
	}
}
</script>

<style lang="less" scoped>
.stat-icon {
	position: relative;
	display: inline-flex;
	align-items: center;
	justify-content: center;
	flex-shrink: 0;

	.icon-img {
		width: 100%;
		height: 100%;
		display: block;
	}

	.inner {
		position: relative;
	}
}

/* ============ 以下为设计稿未导出、由 CSS 绘制的图标 ============ */

/* 播放：圆形底 + 三角 */
.icon-play {
	.inner {
		width: 100%;
		height: 100%;
		border-radius: 50%;
		background: rgba(255, 255, 255, 0.92);
		box-shadow: 0 6rpx 20rpx rgba(0, 0, 0, 0.25);

		&::after {
			content: '';
			position: absolute;
			left: 52%;
			top: 50%;
			transform: translate(-50%, -50%);
			width: 0;
			height: 0;
			border-top: 16rpx solid transparent;
			border-bottom: 16rpx solid transparent;
			border-left: 24rpx solid var(--icon-color);
		}
	}
}

/* 锁：锁体 + 锁梁 */
.icon-lock {
	.inner {
		width: 80%;
		height: 60%;
		border: 2rpx solid var(--icon-color);
		border-radius: 4rpx;
		margin-top: 20%;

		&::before {
			content: '';
			position: absolute;
			left: 50%;
			top: -42%;
			transform: translateX(-50%);
			width: 56%;
			height: 46%;
			border: 2rpx solid var(--icon-color);
			border-bottom: none;
			border-radius: 50% 50% 0 0;
		}

		&::after {
			content: '';
			position: absolute;
			left: 50%;
			top: 30%;
			transform: translateX(-50%);
			width: 8rpx;
			height: 8rpx;
			border-radius: 50%;
			background: var(--icon-color);
		}
	}
}

/* 勾选：旋转 L 形 */
.icon-check {
	.inner {
		width: 60%;
		height: 34%;
		border-left: 4rpx solid var(--icon-color);
		border-bottom: 4rpx solid var(--icon-color);
		transform: rotate(-45deg) translateY(-2rpx);
	}
}
</style>
