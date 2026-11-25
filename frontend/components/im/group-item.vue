<template>
	<view class="group-item" @tap="$emit('click', group)">
		<view class="avatar-box">
			<image v-if="group.avatar" class="avatar" :src="group.avatar" mode="aspectFill"></image>
			<view v-else class="avatar avatar-fallback">群</view>
		</view>
		<view class="body">
			<text class="name">{{ group.name || '未命名群聊' }}</text>
			<text class="count">{{ group.member_count || 0 }} 人</text>
		</view>
		<slot name="right"></slot>
	</view>
</template>

<script>
export default {
	emits: [
		'click',
	],

	name: 'group-item',
	props: {
		group: { type: Object, default() { return {}; } }
	}
};
</script>

<style scoped>
.group-item {
	display: flex;
	flex-direction: row;
	align-items: center;
	padding: 20rpx 30rpx;
	background: #fff;
	position: relative;
}
.group-item::after {
	content: '';
	position: absolute;
	left: 142rpx;
	right: 0;
	bottom: 0;
	height: 1rpx;
	background: #f5f5f5;
	transform: scaleY(0.5);
}
.avatar-box {
	width: 88rpx;
	height: 88rpx;
	margin-right: 24rpx;
}
.avatar {
	width: 88rpx;
	height: 88rpx;
	border-radius: 14rpx;
}
.avatar-fallback {
	display: flex;
	align-items: center;
	justify-content: center;
	background: linear-gradient(135deg, #4fd18a, #07C160);
	color: #fff;
	font-size: 34rpx;
	font-weight: 600;
}
.body {
	flex: 1;
	display: flex;
	flex-direction: column;
}
.name {
	font-size: 32rpx;
	color: #333333;
	font-weight: 500;
}
.count {
	margin-top: 6rpx;
	font-size: 24rpx;
	color: #999;
}
</style>
