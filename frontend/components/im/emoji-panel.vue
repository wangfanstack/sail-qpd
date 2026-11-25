<template>
	<view class="emoji-panel">
		<scroll-view class="emoji-scroll" scroll-y>
			<view v-for="grp in groups" :key="grp.key" class="emoji-group">
				<view class="group-name">{{ grp.name }}</view>
				<view class="emoji-grid">
					<view v-for="(e, i) in grp.list" :key="grp.key + i" class="emoji-cell" @tap.stop="select(e)">
						<text class="emoji-char">{{ e }}</text>
					</view>
				</view>
			</view>
		</scroll-view>
		<view class="emoji-footer">
			<view class="del-btn" @tap.stop.prevent="handleDelete">⌫</view>
		</view>
	</view>
</template>

<script>
import emoji from '../../utils/im/emoji';

export default {
	emits: [
		'delete',
		'select',
	],

	name: 'emoji-panel',
	data() {
		return {
			groups: emoji.EMOJI_GROUPS
		};
	},
	methods: {
		select(e) {
			this.$emit('select', e);
		},
		handleDelete() {
			this.$emit('delete');
		}
	}
};
</script>

<style scoped>
.emoji-panel {
	height: 600rpx;
	background: #f7f7f7;
}
.emoji-scroll {
	height: 500rpx;
	padding: 10rpx 0;
}
.group-name {
	font-size: 24rpx;
	color: #999;
	padding: 16rpx 20rpx 8rpx;
}
.emoji-grid {
	display: flex;
	flex-direction: row;
	flex-wrap: wrap;
	padding: 0 20rpx;
	gap: 0;
}
.emoji-cell {
	width: calc(100% / 8);
	height: 80rpx;
	display: flex;
	align-items: center;
	justify-content: center;
	box-sizing: border-box;
}
.emoji-char {
	font-size: 44rpx;
}
.emoji-footer {
	height: 100rpx;
	display: flex;
	flex-direction: row;
	justify-content: flex-end;
	padding: 10rpx 30rpx calc(10rpx + env(safe-area-inset-bottom));
}
.del-btn {
	width: 96rpx;
	height: 64rpx;
	display: flex;
	align-items: center;
	justify-content: center;
	background: #fff;
	border-radius: 12rpx;
	font-size: 34rpx;
	color: #333;
}
</style>
