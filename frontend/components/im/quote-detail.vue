<template>
	<view v-if="visible" class="qd-full">
		<!-- 顶部导航：关闭 + 标题（预留状态栏高度，APP端不被状态栏遮挡） -->
		<view class="qd-nav" :style="{ height: navHeight, paddingTop: statusBarHeight + 'px' }">
			<view class="qd-nav-btn" @tap="close"><text class="qd-close-x">✕</text></view>
			<text class="qd-nav-title">引用详情</text>
			<view class="qd-nav-btn"></view>
		</view>
		<!-- 内容区 -->
		<scroll-view scroll-y class="qd-body">
			<view class="qd-sender">{{ senderName }}</view>
			<view class="qd-content">
				<!-- 撤回 -->
				<text v-if="isRecalled" class="qd-text muted">[该消息已被撤回]</text>
				<!-- 文本 / emoji -->
				<text v-else-if="isText || isEmoji" class="qd-text" :class="{ big: isEmoji }">{{ displayText }}</text>
				<!-- 语音：可直接播放 -->
				<view v-else-if="isVoice" class="qd-voice">
					<voice-player v-if="voiceUrl" :url="voiceUrl" :duration="voiceDur" :self="false" />
					<text v-else class="qd-text muted">[语音]</text>
				</view>
				<!-- 图片：点击全屏预览 -->
				<view v-else-if="isImage" class="qd-media" @tap="$emit('preview-image', msg)">
					<image v-if="imgUrl" class="qd-img" :src="imgUrl" mode="widthFix"></image>
					<text v-else class="qd-text muted">[图片]</text>
				</view>
				<!-- 视频：点击播放 -->
				<view v-else-if="isVideo" class="qd-media" @tap="$emit('tap-video', msg)">
					<image v-if="videoCover" class="qd-video" :src="videoCover" mode="widthFix"></image>
					<view v-else class="qd-video-ph"></view>
					<!-- 三角用 CSS 画（见 .qd-play-tri 注释），不用 Unicode 字符 ▶ -->
					<view class="qd-play"><view class="qd-play-tri"></view></view>
				</view>
				<!-- 文件：点击打开 -->
				<view v-else-if="isFile" class="qd-file" @tap="$emit('tap-file', msg)">
					<view class="qd-file-ico">{{ fileExt }}</view>
					<view class="qd-file-info">
						<text class="qd-file-name">{{ fileName }}</text>
						<text class="qd-file-size">{{ fileSizeText }}</text>
					</view>
					<text class="qd-file-open">打开</text>
				</view>
				<!-- 系统 / 兜底 -->
				<text v-else class="qd-text muted">{{ fallbackText }}</text>
			</view>
		</scroll-view>
		<!-- 底部操作：定位到聊天位置（微信式） -->
		<view class="qd-footer">
			<view class="qd-locate-btn" @tap="locate">
				<text class="qd-locate-text">定位到聊天位置</text>
			</view>
		</view>
	</view>
</template>

<script>
import voicePlayer from './voice-player.vue';
import { MSG_TYPE, MSG_STATUS } from '../../utils/im/constant';

export default {
	emits: [
		'close',
		'locate',
		'preview-image',
		'tap-file',
		'tap-video',
	],

	name: 'quote-detail',
	components: { voicePlayer },
	props: {
		visible: { type: Boolean, default: false },
		// 被引用的原消息（由会话列表归一化后传入：content_json 为对象、msg_type 为数值）
		msg: { type: Object, default: () => ({}) },
		// 群成员列表（含 user_id/nickname），用于把文本中的 @user_id 渲染为 @昵称
		members: { type: Array, default: () => [] }
	},
	data() {
		return {
			// 状态栏高度（px）：全屏弹层顶部需预留，避免导航被 APP 状态栏遮挡
			statusBarHeight: 20,
			// 导航总高度：状态栏 + 44px 内容行（88rpx）
			navHeight: '64px',
		};
	},
	created() {
		try {
			this.statusBarHeight = uni.getSystemInfoSync().statusBarHeight || 20;
		} catch (e) {}
		this.navHeight = (this.statusBarHeight + 44) + 'px';
	},
	computed: {
		m() { return this.msg || {}; },
		content() { return this.m.content_json || {}; },
		// 统一归一为数值，对齐 msg-bubble 的判定口径
		mtype() {
			const t = Number(this.m.msg_type);
			return (t >= 1 && t <= 20) ? t : MSG_TYPE.TEXT;
		},
		isText() { return this.mtype === MSG_TYPE.TEXT; },
		isEmoji() { return this.mtype === MSG_TYPE.EMOJI; },
		isVoice() { return this.mtype === MSG_TYPE.VOICE; },
		isImage() { return this.mtype === MSG_TYPE.IMAGE; },
		isVideo() {
			// 兼容旧数据：早期视频复用 FILE 类型（带 cover/thumb/is_video 标记）
			return this.mtype === MSG_TYPE.VIDEO
				|| this.mtype === MSG_TYPE.SHORT_VIDEO
				|| (this.mtype === MSG_TYPE.FILE && !!(this.content.cover || this.content.thumb || this.content.is_video));
		},
		isFile() { return this.mtype === MSG_TYPE.FILE; },
		isRecalled() { return this.m.status === MSG_STATUS.RECALLED; },
		// 发送者：群聊优先昵称（已由会话列表补全），单聊缺失时回退 user_id，自己显示“我”
		senderName() {
			const nick = this.m.from_nickname;
			if (nick) return nick;
			if (this.m.is_self === 1) return '我';
			const uid = this.m.from_user_id;
			if (!uid) return '对方';
			return String(uid).replace(/^user_/, '');
		},
		// 展示文本：把 @user_id / @all 渲染为 @昵称 / @所有人
		displayText() {
			const txt = this.content.text || '';
			return this.renderAtName(txt);
		},
		voiceUrl() {
			const c = this.content;
			return this.resolveMediaUrl(c.local_path || c.url || '');
		},
		voiceDur() { return this.content.duration || 0; },
		imgUrl() {
			const c = this.content;
			return this.resolveMediaUrl(c.local_path || c.url || c.thumb || '');
		},
		videoCover() {
			const c = this.content;
			return this.resolveMediaUrl(c.thumbnail_local || c.cover_local || c.thumbnail || c.cover || c.thumb || '');
		},
		fileName() { return this.content.name || '文件'; },
		fileExt() {
			const m = /\.([A-Za-z0-9]+)$/.exec(this.fileName);
			return m ? m[1].toUpperCase() : 'FILE';
		},
		fileSizeText() {
			const s = this.content.size || 0;
			if (!s) return '';
			if (s < 1024) return s + 'B';
			if (s < 1024 * 1024) return (s / 1024).toFixed(1) + 'KB';
			return (s / 1024 / 1024).toFixed(1) + 'MB';
		},
		// 系统消息 / 其它类型兜底文案
		fallbackText() {
			const c = this.content;
			if (this.mtype === MSG_TYPE.SYSTEM) return c.text || c.tip || '系统消息';
			return c.text || '[消息]';
		}
	},
	methods: {
		// 媒体地址归一（与 msg-bubble 保持一致）：_doc/ 相对路径 / file:// / cdvfile:// 统一处理
		resolveMediaUrl(u) {
			if (!u || typeof u !== 'string') return '';
			u = u.trim();
			if (/^(https?:|blob:|data:)/i.test(u)) return u;
			if (/^file:\/\//i.test(u)) {
				const m = u.match(/\/doc\/(.+)$/i);
				return m ? '_doc/' + m[1] : u;
			}
			if (/^cdvfile:\/\/localhost\/_?doc\//i.test(u)) {
				return '_doc/' + u.replace(/^cdvfile:\/\/localhost\/_?doc\//i, '');
			}
			if (/^_?doc\//i.test(u)) return u;
			const i = u.indexOf('/doc/');
			if (i !== -1) return '_doc/' + u.slice(i + 5);
			return u;
		},
		// 文本中的 @user_id / @all 渲染为 @昵称 / @所有人
		renderAtName(txt) {
			if (!txt || !this.members || !this.members.length) return txt;
			const map = {};
			this.members.forEach((mm) => { if (mm.user_id) map[mm.user_id] = mm.nickname || mm.user_id; });
			return String(txt).replace(/@([\w][\w.-]*)/g, (full, id) => {
				if (/^all$/i.test(id)) return '@所有人';
				const nick = map[id];
				return nick ? '@' + nick : full;
			});
		},
		close() {
			this.$emit('close');
		},
		// 定位到被引用消息在聊天记录中的位置（由父页面处理滚动）
		locate() {
			this.$emit('locate', this.m);
		}
	}
};
</script>

<style scoped>
/* 全屏详情（微信式）：顶部导航 + 滚动内容 + 底部主按钮 */
.qd-full {
	position: fixed;
	left: 0;
	top: 0;
	right: 0;
	bottom: 0;
	z-index: 1100;
	background: #fff;
	display: flex;
	flex-direction: column;
}
.qd-nav {
	display: flex;
	flex-direction: row;
	align-items: center;
	justify-content: space-between;
	/* 高度由 inline style 控制（状态栏 + 44px 内容行），box-sizing 确保 paddingTop 计入总高 */
	box-sizing: border-box;
	padding: 0 24rpx;
	border-bottom: 1rpx solid #f0f0f0;
}
.qd-nav-btn {
	width: 64rpx;
	height: 64rpx;
	flex: 0 0 auto;
	display: flex;
	align-items: center;
	justify-content: center;
}
.qd-close-x {
	font-size: 34rpx;
	color: #333;
}
.qd-nav-title {
	font-size: 32rpx;
	font-weight: 600;
	color: #333;
}
.qd-body {
	flex: 1;
	overflow: hidden;
}
.qd-sender {
	padding: 28rpx 32rpx 16rpx;
	font-size: 30rpx;
	font-weight: 600;
	color: #333;
}
.qd-content {
	padding: 0 32rpx 40rpx;
}
.qd-text {
	display: block;
	font-size: 32rpx;
	line-height: 48rpx;
	color: #333;
	word-break: break-all;
	-webkit-user-select: text;
	user-select: text;
}
.qd-text.big {
	font-size: 64rpx;
}
.qd-text.muted {
	color: #999;
}
.qd-voice {
	display: flex;
	align-items: center;
	min-height: 60rpx;
}
.qd-media {
	position: relative;
	display: flex;
	align-items: center;
	justify-content: flex-start;
	overflow: hidden;
}
.qd-img,
.qd-video {
	width: 100%;
	border-radius: 12rpx;
	background: #f5f5f5;
}
.qd-video-ph {
	width: 100%;
	height: 420rpx;
	border-radius: 12rpx;
	background: #e9e9ec;
}
.qd-play {
	position: absolute;
	left: 50%;
	top: 50%;
	transform: translate(-50%, -50%);
	width: 96rpx;
	height: 96rpx;
	display: flex;
	align-items: center;
	justify-content: center;
	background: rgba(0, 0, 0, 0.45);
	border-radius: 50%;
}
/* 同 msg-bubble 的 .play-tri：CSS 三角，避免 iOS 把 ▶ 渲染成彩色 emoji 字形 */
.qd-play-tri {
	width: 0;
	height: 0;
	margin-left: 6rpx;
	border-top: 18rpx solid transparent;
	border-bottom: 18rpx solid transparent;
	border-left: 30rpx solid #ffffff;
}
.qd-file {
	display: flex;
	flex-direction: row;
	align-items: center;
	background: #f7f7f7;
	border-radius: 12rpx;
	padding: 24rpx;
}
.qd-file-ico {
	width: 76rpx;
	height: 76rpx;
	flex: 0 0 auto;
	display: flex;
	align-items: center;
	justify-content: center;
	background: #576b95;
	color: #fff;
	font-size: 26rpx;
	font-weight: 600;
	border-radius: 10rpx;
	margin-right: 20rpx;
}
.qd-file-info {
	flex: 1;
	min-width: 0;
	display: flex;
	flex-direction: column;
}
.qd-file-name {
	font-size: 30rpx;
	color: #333;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}
.qd-file-size {
	margin-top: 8rpx;
	font-size: 24rpx;
	color: #999;
}
.qd-file-open {
	flex: 0 0 auto;
	font-size: 28rpx;
	color: #576b95;
	margin-left: 20rpx;
}
/* 底部定位按钮（微信式：通栏主按钮） */
.qd-footer {
	padding: 16rpx 32rpx calc(16rpx + env(safe-area-inset-bottom));
	background: #fff;
	border-top: 1rpx solid #f0f0f0;
}
.qd-locate-btn {
	height: 88rpx;
	display: flex;
	align-items: center;
	justify-content: center;
	background: #07c160;
	border-radius: 44rpx;
}
.qd-locate-text {
	font-size: 32rpx;
	color: #fff;
	font-weight: 500;
}
</style>
