<template>
	<view v-if="visible" class="prompt-mask" @tap="onCancel">
		<view class="prompt-panel" @tap.stop>
			<view v-if="title" class="prompt-title">{{ title }}</view>
			<input
				class="prompt-input"
				v-model="inputValue"
				:placeholder="placeholder"
				:focus="visible"
				confirm-type="done"
				@confirm="onOk"
			/>
			<view class="prompt-btns">
				<view class="prompt-btn cancel" @tap="onCancel">{{ cancelText }}</view>
				<view class="prompt-btn ok" @tap="onOk">{{ okText }}</view>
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

	name: 'im-prompt',
	props: {
		visible: { type: Boolean, default: false },
		title: { type: String, default: '' },
		placeholder: { type: String, default: '' },
		defaultValue: { type: String, default: '' },
		okText: { type: String, default: '确定' },
		cancelText: { type: String, default: '取消' },
	},
	data() {
		return {
			inputValue: '',
		};
	},
	watch: {
		visible(v) {
			if (v) this.inputValue = this.defaultValue || '';
		}
	},
	methods: {
		onOk() {
			this.$emit('confirm', this.inputValue);
		},
		onCancel() {
			this.$emit('cancel');
		}
	}
};
</script>

<style lang="less" scoped>
@import url('../../styles/theme.less');

.prompt-mask {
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
.prompt-panel {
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
.prompt-title {
	text-align: center;
	font-size: 34rpx;
	font-weight: 600;
	color: @mainFont;
	margin-bottom: 28rpx;
}
.prompt-input {
	width: 100%;
	height: 84rpx;
	background: #f7f7f7;
	border-radius: 16rpx;
	padding: 0 24rpx;
	font-size: 30rpx;
	color: @mainFont;
	margin-bottom: 36rpx;
	box-sizing: border-box;
}
.prompt-btns {
	display: flex;
	flex-direction: row;
}
.prompt-btn {
	flex: 1;
	height: 76rpx;
	display: flex;
	align-items: center;
	justify-content: center;
	font-size: 32rpx;
	border-radius: 16rpx;
}
.prompt-btn.cancel {
	color: #666;
	background: #f5f5f5;
	margin-right: 20rpx;
}
.prompt-btn.ok {
	color: @whiteColor;
	background: linear-gradient(135deg, #FF7A33, @mainColor);
	font-weight: 500;
	box-shadow: 0 6rpx 18rpx rgba(255, 85, 0, 0.22);
}
</style>
