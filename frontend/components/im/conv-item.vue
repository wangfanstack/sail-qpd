<template>
	<view class="conv-item-wrap">
		<view class="conv-item" :style="{ transform: 'translateX(' + offset + 'px)' }"
			@touchstart="onTouchStart" @touchmove="onTouchMove" @touchend="onTouchEnd" @tap="onTap">
			<view class="avatar-box">
				<image v-if="conv.avatar" class="avatar" :src="conv.avatar" mode="aspectFill"></image>
				<view v-else class="avatar avatar-fallback">{{ firstChar }}</view>
				<view v-if="conv.unread_count > 0" class="badge">{{ conv.unread_count > 99 ? '99+' : conv.unread_count }}</view>
			</view>
			<view class="conv-body">
				<view class="line1">
					<view class="title-wrap">
						<image v-if="isGroup" class="group-ico" src="/static/im/qun.png" mode="aspectFit"></image>
						<text class="title">{{ conv.title || '未命名会话' }}</text>
					</view>
					<text class="time">{{ timeText }}</text>
				</view>
				<view class="line2">
					<text v-if="conv.at_me" class="at-me-prefix">[有人@我]</text>
					<text v-if="activeCall" class="preview active-call">{{ activeCallText }}</text>
					<text v-else class="preview">{{ previewText }}</text>
					<text v-if="conv.is_mute" class="mute">🔕</text>
				</view>
			</view>
		</view>
		<view class="delete-btn" @tap="onDelete">删除</view>
	</view>
</template>

<script>
import { CONV_GROUP } from '@/utils/im/constant';
export default {
	emits: [
		'click',
		'delete',
	],

	name: 'conv-item',
	props: {
		conv: { type: Object, default() { return {}; } }
	},
	data() {
		return {
			offset: 0,
			startX: 0,
			startOffset: 0,
			deleteWidth: 80
		};
	},
	computed: {
		isGroup() {
			return this.conv.conv_type === CONV_GROUP;
		},
		firstChar() {
			const t = this.conv.title || '#';
			return t.substring(0, 1).toUpperCase();
		},
		timeText() {
			return this.formatTime(this.conv.last_msg_time);
		},
		// 进行中通话（来自 call store 的 activeGroups 映射，key=conv_id）；存在即代表该会话正在通话中
		activeCall() {
			const map = this.$store.state.call.activeGroups;
			return (map && map[this.conv.conv_id]) || null;
		},
		previewText() {
			return (this.conv.last_msg_preview || '').replace(/[\r\n]+/g, ' ');
		},
		activeCallText() {
			const a = this.activeCall;
			if (!a) return '';
			const t = a.call_type === 2 ? '视频' : '语音';
			const n = (typeof a.member_count === 'number' && a.member_count > 0) ? a.member_count
					: (Array.isArray(a.members) ? a.members.length : 1);
			return `${n}人正在${t}通话`;
		}
	},
	methods: {
		formatTime(ts) {
			if (!ts) return '';
			const d = new Date(Number(ts));
			const now = new Date();
			const pad = (n) => (n < 10 ? '0' + n : '' + n);
			if (d.toDateString() === now.toDateString()) return pad(d.getHours()) + ':' + pad(d.getMinutes());
			const yesterday = new Date(now.getTime() - 86400000);
			if (d.toDateString() === yesterday.toDateString()) return '昨天';
			if (d.getFullYear() === now.getFullYear()) return (d.getMonth() + 1) + '月' + d.getDate() + '日';
			return d.getFullYear() + '/' + (d.getMonth() + 1) + '/' + d.getDate();
		},
		onTouchStart(e) {
			this.startX = e.touches[0].clientX;
			this.startOffset = this.offset;
		},
		onTouchMove(e) {
			const dx = e.touches[0].clientX - this.startX;
			let next = this.startOffset + dx;
			if (next > 0) next = 0;
			if (next < -this.deleteWidth) next = -this.deleteWidth;
			this.offset = next;
		},
		onTouchEnd() {
			this.offset = this.offset < -this.deleteWidth / 2 ? -this.deleteWidth : 0;
		},
		onTap() {
			if (this.offset !== 0) { this.offset = 0; return; }
			this.$emit('click', this.conv);
		},
		onDelete() {
			this.offset = 0;
			this.$emit('delete', this.conv);
		}
	}
};
</script>

<style scoped>
.conv-item-wrap {
	position: relative;
	overflow: hidden;
	background: #fff;
}
.conv-item {
	display: flex;
	flex-direction: row;
	align-items: center;
	padding: 22rpx 30rpx;
	background: #fff;
	transition: transform 0.2s ease;
	position: relative;
	z-index: 2;
}
/* 分割线与通讯录一致：不延伸到左侧头像，仅保留右侧 */
.conv-item::after {
	content: '';
	position: absolute;
	left: 150rpx;
	right: 0;
	bottom: 0;
	height: 1rpx;
	background: #f5f5f5;
	transform: scaleY(0.5);
}
.avatar-box {
	position: relative;
	width: 96rpx;
	height: 96rpx;
	margin-right: 24rpx;
}
.avatar {
	width: 96rpx;
	height: 96rpx;
	border-radius: 16rpx;
}
.avatar-fallback {
	display: flex;
	align-items: center;
	justify-content: center;
	background: linear-gradient(135deg, #90efa3, #60c665);
	color: #fff;
	font-size: 40rpx;
	font-weight: 600;
}
.badge {
	position: absolute;
	top: -8rpx;
	right: -8rpx;
	min-width: 32rpx;
	height: 32rpx;
	border-radius: 16rpx;
	background: #FA5151;
	color: #fff;
	font-size: 20rpx;
	line-height: 32rpx;
	text-align: center;
}
/* 会话列表 [有人@我] 前缀：红色提醒，紧跟预览文字（不另起间距） */
.at-me-prefix {
	color: #FA5151;
	font-weight: 600;
	white-space: nowrap;
	flex: none;
	margin-right: 6rpx;
}
.conv-body {
	flex: 1;
	overflow: hidden;
}
.line1 {
	display: flex;
	flex-direction: row;
	justify-content: space-between;
	align-items: center;
}
.title {
	font-size: 32rpx;
	color: #333;
	font-weight: 500;
	flex: 1;
	min-width: 0;
	overflow: hidden;
	white-space: nowrap;
	text-overflow: ellipsis;
}
/* 群聊标题前置图标容器：限制总宽，标题溢出时省略号仍生效 */
.title-wrap {
	display: flex;
	flex-direction: row;
	align-items: center;
	min-width: 0;
	max-width: 440rpx;
	overflow: hidden;
}
.group-ico {
	width: 40rpx;
	height: 40rpx;
	margin-right: 8rpx;
	flex: none;
}
.time {
	font-size: 24rpx;
	color: #999;
}
.line2 {
	display: flex;
	flex-direction: row;
	align-items: center;
}
.preview {
	flex: 1;
	min-width: 0;
	font-size: 26rpx;
	color: #999;
	overflow: hidden;
	white-space: nowrap;
	word-break: break-all;
	text-overflow: ellipsis;
}
/* 进行中通话预览：微信绿，与横幅呼应 */
.active-call { color: #07c160; }
.mute {
	font-size: 22rpx;
	margin-left: 10rpx;
}
.delete-btn {
	position: absolute;
	top: 2rpx;
	bottom: 2rpx;
	right: 0;
	width: 160rpx;
	z-index: 1;
	display: flex;
	align-items: center;
	justify-content: center;
	background: #FA5151;
	color: #fff;
	font-size: 28rpx;
}
</style>
