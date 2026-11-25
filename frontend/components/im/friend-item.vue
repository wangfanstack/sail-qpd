<template>
	<view class="friend-item" @tap="$emit('click', friend)">
		<view class="avatar-box">
			<image v-if="friend.avatar" class="avatar" :src="friend.avatar" mode="aspectFill"></image>
			<view v-else class="avatar avatar-fallback">{{ firstChar }}</view>
			<view v-if="online" class="online-dot"></view>
		</view>
		<view class="body">
			<text class="name">{{ displayName }}</text>
			<text v-if="friend.signature" class="sign">{{ friend.signature }}</text>
		</view>
		<slot name="right"></slot>
	</view>
</template>

<script>
export default {
	emits: [
		'click',
	],

	name: 'friend-item',
	props: {
		friend: { type: Object, default() { return {}; } },
		online: { type: Boolean, default: false }
	},
	computed: {
		displayName() {
			return this.friend.remark || this.friend.nickname || '未命名';
		},
		firstChar() {
			return (this.displayName || '#').substring(0, 1).toUpperCase();
		}
	}
};
</script>

<style scoped>
.friend-item {
	display: flex;
	flex-direction: row;
	align-items: center;
	padding: 20rpx 30rpx;
	background: #fff;
	position: relative;
}
.friend-item::after {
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
	position: relative;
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
	background: linear-gradient(135deg, #90efa3, #60c665);
	color: #fff;
	font-size: 36rpx;
	font-weight: 600;
}
.online-dot {
	position: absolute;
	right: -4rpx;
	bottom: -4rpx;
	width: 22rpx;
	height: 22rpx;
	border-radius: 50%;
	background: #07C160;
	border: 3rpx solid #fff;
}
.body {
	flex: 1;
	display: flex;
	flex-direction: column;
	overflow: hidden;
}
.name {
	font-size: 32rpx;
	color: #333333;
	font-weight: 500;
}
.sign {
	margin-top: 6rpx;
	font-size: 24rpx;
	color: #999;
	overflow: hidden;
	white-space: nowrap;
	text-overflow: ellipsis;
}
</style>
