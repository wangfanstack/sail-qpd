<template>
	<view v-if="visible" class="confirm-mask" @tap="onCancel">
		<view class="confirm-panel" @tap.stop>
			<view v-if="title" class="confirm-title">{{ title }}</view>
			<view v-if="content" class="confirm-content">{{ content }}</view>
			<view class="confirm-btns">
				<view class="confirm-btn cancel" @tap="onCancel">{{ cancelText }}</view>
				<view class="confirm-btn ok" :style="okStyle" @tap="onOk">{{ okText }}</view>
			</view>
		</view>
	</view>
</template>

<script>
export default {
	emits: [
		'cancel',
		'confirm',
	],

	name: 'im-confirm',
	props: {
		visible: { type: Boolean, default: false },
		title: { type: String, default: '' },
		content: { type: String, default: '' },
		okText: { type: String, default: '确定' },
		cancelText: { type: String, default: '取消' },
		okColor: { type: String, default: '' },
	},
	computed: {
		// okColor 作为“确定”按钮的背景色（用于危险操作染红），文字色由 .confirm-btn.ok 固定为白色，
		// 避免把 okColor 误当成文字色导致“橙底红字”看不清。
		okStyle() {
			const c = this.okColor;
			return c ? { background: c, boxShadow: 'none' } : {};
		}
	},
	methods: {
		onOk() {
			this.$emit('confirm');
		},
		onCancel() {
			this.$emit('cancel');
		}
	}
};
</script>

<style lang="less" scoped>
@import url('../../styles/theme.less');

.confirm-mask {
	position: fixed;
	left: 0;
	top: 0;
	right: 0;
	bottom: 0;
	z-index: 1000;
	background: rgba(0, 0, 0, 0.45);
	display: flex;
	align-items: center;
	justify-content: center;
	padding: 0 80rpx;
	animation: fadeIn 0.2s ease;
}
@keyframes fadeIn {
	from { opacity: 0; }
	to { opacity: 1; }
}
.confirm-panel {
	width: 100%;
	max-width: 560rpx;
	background: @whiteColor;
	border-radius: 28rpx;
	padding: 40rpx 32rpx 32rpx;
	box-shadow: 0 12rpx 40rpx rgba(0, 0, 0, 0.15);
	animation: scaleIn 0.2s ease;
}
@keyframes scaleIn {
	from { transform: scale(0.92); opacity: 0; }
	to { transform: scale(1); opacity: 1; }
}
.confirm-title {
	text-align: center;
	font-size: 34rpx;
	font-weight: 600;
	color: @mainFont;
	margin-bottom: 20rpx;
}
.confirm-content {
	text-align: center;
	font-size: 30rpx;
	color: #666;
	line-height: 1.5;
	margin-bottom: 36rpx;
}
.confirm-btns {
	display: flex;
	flex-direction: row;
	border-top: 1rpx solid #f2f2f2;
	padding-top: 24rpx;
}
.confirm-btn {
	flex: 1;
	height: 76rpx;
	display: flex;
	align-items: center;
	justify-content: center;
	font-size: 32rpx;
	border-radius: 16rpx;
}
.confirm-btn.cancel {
	color: #666;
	background: #f5f5f5;
	margin-right: 20rpx;
}
.confirm-btn.ok {
	color: @whiteColor;
	background: linear-gradient(135deg, #FF7A33, @mainColor);
	font-weight: 500;
	box-shadow: 0 6rpx 18rpx rgba(255, 85, 0, 0.22);
}
</style>
