<template>
	<view class="voice" :class="{ self: self }" @tap="toggle">
		<view class="bars" :class="{ playing: playing }">
			<view v-for="(b, i) in bars" :key="i" class="bar" :style="{ height: b + 'rpx' }"></view>
		</view>
		<text class="dur">{{ duration || 0 }}''</text>
	</view>
</template>

<script>
import voiceAudio from '../../utils/im/voiceAudio';

export default {
	emits: [
		'play',
	],

	name: 'voice-player',
	props: {
		url: { type: String, default: '' },
		duration: { type: [Number, String], default: 0 },
		self: { type: Boolean, default: false }
	},
	data() {
		return {
			bars: [12, 20, 28, 18, 26, 14, 22],
			// 音频实例由 voiceAudio 单例持有，本组件只保存渲染所需的状态快照
			state: { url: '', playing: false }
		};
	},
	computed: {
		// 仅当「全局正在播放的就是本条语音」时才显示播放动画
		playing() { return !!(this.state.playing && this.state.url === this.url); }
	},
	created() {
		this.state = voiceAudio.getState();
		// 只订阅与本条语音相关的状态变化，避免整屏气泡无谓重渲染
		this._unsub = voiceAudio.subscribe((s) => {
			if (s.url === this.url || this.state.url === this.url) this.state = s;
		});
	},
	beforeUnmount() {
		if (this._unsub) { this._unsub(); this._unsub = null; }
	},
	methods: {
		toggle() {
			if (!this.url) return;
			const wasPlaying = this.playing;
			voiceAudio.toggle(this.url);
			if (!wasPlaying) this.$emit('play');
		}
	}
};
</script>

<style scoped>
.voice {
	display: flex;
	flex-direction: row;
	align-items: center;
	min-width: 120rpx;
}
.voice.self {
	flex-direction: row-reverse;
}
.bars {
	display: flex;
	flex-direction: row;
	align-items: center;
	height: 40rpx;
}
.bar {
	width: 6rpx;
	margin: 0 3rpx;
	border-radius: 4rpx;
	background: #576B95;
}
.self .bar {
	background: #fff;
}
.bars.playing .bar {
	animation: pulse 0.8s infinite ease-in-out;
}
.dur {
	margin: 0 16rpx;
	font-size: 24rpx;
	color: #666;
}
.self .dur {
	color: #fff;
}
@keyframes pulse {
	0%, 100% { transform: scaleY(0.6); }
	50% { transform: scaleY(1.2); }
}
</style>
