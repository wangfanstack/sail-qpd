<template>
	<view class="msg-row-wrap">
		<!-- 撤回 / 系统提示 / 通话信令：居中 -->
		<view v-if="isRecalled || isSystem || isCall" class="sys-tip">
			<view class="sys-tip-inner">
				<text class="sys-tip-text">{{ tipText }}</text>
				<text v-if="canReEdit" class="recall-edit-btn" @tap.stop="onRecallEdit">编辑</text>
			</view>
		</view>

		<!-- 普通消息 -->
		<view v-else class="msg-row" :class="{ self: self }">
			<view class="avatar-box">
				<image v-if="(msg.avatar || avatar) && !avatarFailed" class="avatar" :src="msg.avatar || avatar"
					mode="aspectFill" @error="avatarFailed = true" @longpress="onAvatarLongPress"></image>
				<view v-else class="avatar avatar-fallback" @longpress="onAvatarLongPress">{{ firstChar }}</view>
			</view>
			<view class="msg-main">
				<text v-if="showName && !self" class="sender">{{ senderName }}</text>
				<view class="bubble-line" :class="{ self: self }">
					<view class="bubble-col">
						<view v-if="atMe && !self" class="at-me-tip" @tap="$emit('at-me')">有人@我</view>
						<view class="bubble"
							:class="[self ? 'bubble-self' : 'bubble-other', { plain: isImage || isVideo }]"
							@touchstart="onLPStart" @touchmove="onLPMove" @touchend="onLPEnd" @touchcancel="onLPEnd"
							@tap="onTap">
							<!-- 长按/点击热区 = 气泡整体（含 padding），对齐微信：按到气泡任意位置即可，
							     不要求精确命中文字或媒体内容。
							     此前绑在内容层 .bubble-inner 上，导致按到气泡内边距、媒体周围留白时无反应。
							     至于「按到同行空白也弹菜单」，真正根因是气泡被父级 stretch 到 .msg-main 的
							     75% 宽，已由 .bubble 的 align-self 解决，与热区层级无关。 -->
							<view class="bubble-inner">
								<!-- 文本 / emoji -->
								<text v-if="isText || isEmoji" class="text" :class="{ big: isEmoji }" :selectable="false">{{
									displayText }}</text>
								<!-- 图片：本地缺失自动回退远端 url 显示（随后补缓存回本地），仅在真正不可用时才显示占位 -->
								<view v-else-if="isImage" class="img-box" :style="imgBoxStyle">
									<image v-if="!mediaUnavailable" class="img" :class="{ dim: sending }" :key="msgKey"
										:src="imgUrl" mode="widthFix" @error="onMediaError('image')"></image>
									<view v-else class="ph-box">
										<text class="ph-ico">!</text>
										<text class="ph-tip">图片不可用</text>
									</view>
									<!-- 上传/下载进度：媒体之上覆盖半透明遮罩 + 居中圆环（对齐微信） -->
									<view v-if="showRing" class="ring-mask">
										<view class="ring" :style="ringStyle"><view class="ring-hole"></view></view>
									</view>
									<!-- 待下载：蜂窝网大图未自动缓存，提示可点击 -->
									<view v-else-if="mediaPending" class="dl-badge tapable">
										<view class="dl-arrow"></view>
									</view>
									<!-- 下载失败：可点击重试 -->
									<view v-else-if="mediaFailed" class="dl-badge retry"><text
											class="dl-badge-txt">↻</text></view>
								</view>
								<!-- 视频 -->
								<!-- 尺寸由 videoBoxStyle 按 content.width/height 预先算定（对齐微信：等比缩放 + 双端约束），
								     封面用 aspectFill 填满容器。加载前后容器尺寸恒定，不再跳变。 -->
								<view v-else-if="isVideo" class="video-box" :style="videoBoxStyle">
									<image v-if="videoCover" class="video-cover" :key="videoCover" :src="videoCover"
										mode="aspectFill" @error="onMediaError('video')"></image>
									<!-- 播放按钮：三角用 CSS 画（见 .play-tri 注释），不用 Unicode 字符 ▶ -->
									<view v-if="!showRing" class="play-icon"><view class="play-tri"></view></view>
									<text v-if="videoDurationText" class="video-dur">{{ videoDurationText }}</text>
									<!-- 上传/下载进度：覆盖式圆环（对齐微信） -->
									<view v-if="showRing" class="ring-mask">
										<view class="ring" :style="ringStyle"><view class="ring-hole"></view></view>
									</view>
									<!-- 未下载 / 本地已清理：统一显示「箭头 + 体积」，点击下载 -->
									<view v-else-if="mediaPending" class="dl-badge tapable wide">
										<view class="dl-arrow"></view>
										<text class="dl-badge-txt">{{ fileSize || '点击下载' }}</text>
									</view>
									<view v-else-if="mediaFailed" class="dl-badge retry"><text
											class="dl-badge-txt">↻</text></view>
								</view>
								<!-- 语音 -->
								<view v-else-if="isVoice">
									<view v-if="mediaUnavailable" class="ph-box inline">
										<text class="ph-ico">!</text>
										<text class="ph-tip">语音不可用</text>
									</view>
									<view v-else class="voice-wrap">
										<voice-player :url="voiceUrl" :duration="voiceDur" :self="self"></voice-player>
										<view v-if="mediaDownloading" class="voice-dl">
											<view class="dl-spin small"></view>
										</view>
									</view>
								</view>
								<!-- 文件 -->
								<view v-else-if="isFile">
									<view v-if="mediaUnavailable" class="file-card unavailable">
										<view class="file-ico">!</view>
										<view class="file-info">
											<text class="file-name">{{ fileName }}</text>
											<text class="file-size">文件不可用</text>
										</view>
									</view>
									<view v-else class="file-card" :class="{ tapable: mediaPending || mediaFailed }">
										<view class="file-ico">{{ fileExt }}</view>
										<view class="file-info">
											<text class="file-name">{{ fileName }}</text>
											<text class="file-size">{{ fileStatusText }}</text>
										</view>
										<!-- 上传/下载进度：卡片右侧圆环（对齐微信） -->
										<view v-if="showRing" class="file-ring">
											<view class="ring sm" :style="ringStyle"><view class="ring-hole"></view></view>
										</view>
									</view>
								</view>
								<!-- 兜底 -->
								<text v-else :key="'fallback-' + (msg && msg.client_msg_id)"
									class="text">[该消息类型暂不支持显示]</text>
							</view>
						</view>
						<!-- 引用：置于正文下方，独立灰色块（微信式）；长内容最多缩略2行，点开看完整。
						     被引用消息未加载（分页未到）时仍占位显示，点击后由会话页翻历史页定位 -->
						<view v-if="quote" class="quote" @tap.stop="$emit('quote-tap', quote, msg)">
							<view v-if="quote.missing" class="quote-text quote-missing">引用了一条消息</view>
							<view v-else class="quote-text">{{ quote.sender ? quote.sender + '：' : '' }}{{
								displayQuoteSnippet }}</view>
						</view>
					</view>
					<!-- 状态：发送中/失败 -->
					<view v-if="self" class="status">
						<view v-if="msg.status === 0 && !isMedia" class="loading"></view>
						<text v-else-if="msg.status === 2" class="fail" @tap="$emit('retry', msg)">!</text>
					</view>
				</view>
			</view>
		</view>
	</view>
</template>

<script>
import voicePlayer from './voice-player.vue';
import { MSG_TYPE, MSG_STATUS, CONV_TYPE } from '../../utils/im/constant';
import dl from '../../utils/im/download';
import messageBiz from '../../utils/im/message';
import previewBiz from '../../utils/im/preview';
import callRecord from '../../utils/im/call-record';

export default {
	name: 'msg-bubble',
	// 必须显式声明自定义事件：Vue3 中未声明的事件名会被当作「原生事件监听器」经
	// attribute fallthrough 绑到组件根元素上。msg-bubble 的根元素是 .msg-row-wrap（占满整行），
	// 于是父组件的 @longpress 会变成整行的原生长按（约 350ms 触发），
	// 导致「按到气泡外的同行空白、甚至按住滑动」都会弹出消息菜单。
	emits: [
		'longpress',
		'at-me',
		'recall-edit',
		'quote-tap',
		'preview-image',
		'tap-video',
		'tap-file',
		'retry',
		'avatar',
		'avatar-longpress',
	],
	components: { voicePlayer },
	props: {
		msg: { type: Object, default() { return {}; } },
		self: { type: Boolean, default: false },
		avatar: { type: String, default: '' },
		showName: { type: Boolean, default: false },
		// 群成员列表（含 user_id / nickname），用于把 content 中的 @user_id 渲染为 @昵称
		members: { type: Array, default() { return []; } }
	},
	data() {
		return {
			// 引用消息 API 回填：msg_id → 归一化消息。store 缓存未命中时按 ID 调单条消息接口回填，
			// 回填成功用 quoteApiDone++ 触发 quote computed 重算（读此字段建立依赖）
			quoteApiResolved: {},
			quoteApiDone: 0,
			// 媒体下载状态机（取代原先的 4 个 xxxExpired 标记）：
			//   downloading 下载中 / pending 待下载（蜂窝网大文件）/ failed 失败可重试 / ''(就绪)
			// 说明：原「已过期」语义是"本地文件没了且远端 url 也没有"，正常业务下几乎不可能出现，
			// 却用了最吓人的文案；真正高频的"下载中/待下载"反而无任何反馈。故重构为下述状态。
			mediaState: '',
			dlProgress: 0,
			// 本地缓存文件是否丢失：丢失时渲染回退到远端 url
			imgLocalMissing: false,
			videoLocalMissing: false,
			voiceLocalMissing: false,
			fileLocalMissing: false,
			// 自实现长按检测：按住不动才触发，滑动即取消，避免惯性滚动手势误触长按
			_lpTimer: null,
			_lpStart: null,
			_lpFired: false,
			// 头像加载失败时回退到首字兜底，避免破图撑乱该行布局
			avatarFailed: false,
		};
	},
	computed: {
		// 是否为支持本地文件缓存的 App（5+）环境；H5 / 小程序无 plus.io，不做本地缓存，统一使用远端 url
		noCache() { return !dl.hasPlus(); },
		content() {
			const c = this.msg.content_json || {};
			// 非 App 环境无本地文件缓存：以远端 url 为准，忽略服务端回传的 App 本地路径（如 _doc/im_media/...），
			// 否则会因本地文件不存在而被误判为"已过期"。发送中的消息仍在用本地临时路径预览，故保留。
			if (this.noCache && this.msg.status !== MSG_STATUS.SENDING) {
				return Object.assign({}, c, { local_path: '', thumbnail_local: '', cover_local: '' });
			}
			return c;
		},
		// 统一把 msg_type 归一为数值：服务端部分字段/接口会下发字符串类型（如 "3"），
		// 若直接做严格 === 比较会全部失配，被误判为“不支持的消息”。
		mtype() {
			const raw = this.msg && this.msg.msg_type;
			const t = Number(raw);
			return (t >= 1 && t <= 20) ? t : MSG_TYPE.TEXT;
		},
		// 会话类型归一：1=单聊(C2C) / 2=群聊(GROUP)，供双视角通话文案区分单聊/群聊矩阵
		convType() {
			const t = Number(this.msg && this.msg.conv_type);
			return t === CONV_TYPE.GROUP ? 2 : 1;
		},
		isText() { return this.mtype === MSG_TYPE.TEXT; },
		isImage() { return this.mtype === MSG_TYPE.IMAGE; },
		isVoice() { return this.mtype === MSG_TYPE.VOICE; },
		isVideo() {
			return this.mtype === MSG_TYPE.VIDEO
				|| this.mtype === MSG_TYPE.SHORT_VIDEO
				|| (this.mtype === MSG_TYPE.FILE && !!(this.content.cover || this.content.thumb || this.content.is_video));
		},
		isEmoji() { return this.mtype === MSG_TYPE.EMOJI; },
		isFile() { return this.mtype === MSG_TYPE.FILE; },
		isSystem() { return this.mtype === MSG_TYPE.SYSTEM; },
		// 通话结束服务端补发的通话记录（msg_type=6 SYSTEM，content.sub_type='call_record'）：
		// 按设计文档 §4.3 走既有消息管道入库，需单独识别渲染，避免被当成普通系统消息显示「系统消息」。
		isCallRecord() {
			return this.isSystem && this.content && this.content.sub_type === 'call_record';
		},
		// 视频/语音通话为信令消息，无需气泡，居中提示即可，避免显示“不支持的消息”
		isCall() { return this.mtype === MSG_TYPE.VIDEO_CALL || this.mtype === MSG_TYPE.VOICE_CALL; },
		// 昵称解析器（好友备注 > 群成员昵称），供通话文案带对方昵称，与列表/通知栏同源
		resolveName() {
			const root = (this.$store && this.$store.state) || {};
			const im = root.im || root;
			const friends = im.friends || [];
			const members = this.members || [];
			return (uid) => {
				const key = messageBiz.stripUidPrefix(uid);
				if (!key) return '';
				const f = friends.find((x) => messageBiz.stripUidPrefix(x.friend_id) === key);
				if (f) return f.remark || f.nickname || f.name || '';
				const mb = members.find((x) => messageBiz.stripUidPrefix(x.user_id) === key);
				if (mb) return mb.nickname || '';
				return '';
			};
		},
		isRecalled() { return this.msg.status === MSG_STATUS.RECALLED; },
		// 仅自己撤回的文字消息可在提示后直接「编辑」（图片/文件等同微信不可重编辑）
		canReEdit() { return this.isRecalled && this.self && this.mtype === MSG_TYPE.TEXT; },
		contentText() { return this.content.text || ''; },
		// 展示用文本：把 content 中的 @user_id（@all）还原为 @昵称（@所有人）。
		// 服务端按 @([\w][\w.-]*) 解析 @，content 里存的是 user_id；此处仅做展示转换，不改原数据。
		displayText() {
			const txt = this.contentText;
			if (!txt) return txt;
			if (this.mtype !== MSG_TYPE.TEXT && this.mtype !== MSG_TYPE.EMOJI) return txt;
			return this.renderAtName(txt);
		},
		// 引用块预览文案：同样把 @user_id 渲染为 @昵称
		displayQuoteSnippet() {
			const s = this.quote && this.quote.snippet;
			return s ? this.renderAtName(s) : '';
		},
		// 媒体地址归一（resolveMediaUrl 是 methods 工具方法，见下方 methods）：
		// - OSS 远端地址（https://...）原样返回，<image> 可直接加载；
		// - 本地绝对路径（/storage/emulated/0/...）需转成 file:// URL，否则 App 端 <image> 无法识别
		//   （uni.previewImage 会自动转换故预览能看，但 <image> 组件不会，这正是旧消息气泡空白的根因）；
		// - 已带 http/file/blob 协议的原样返回。
		// 本地文件存在优先用本地；本地缺失时回退远端 url，避免"破损图→已过期"闪烁
		imgUrl() {
			const c = this.content;
			if (c.local_path && !this.imgLocalMissing) return this.resolveMediaUrl(c.local_path);
			return this.resolveMediaUrl(c.url || c.thumb || '');
		},
		// <image> 稳定 key：用消息唯一 id，避免 src 变化触发节点重建导致空白
		msgKey() {
			return this.msg.client_msg_id || this.msg.msg_id || ('m' + (this.msg.create_time || '') + (this.msg.from_user_id || ''));
		},
		videoCover() {
			const c = this.content;
			const localCover = c.thumbnail_local || c.cover_local;
			if (localCover && !this.videoLocalMissing) return this.resolveMediaUrl(localCover);
			return this.resolveMediaUrl(c.thumbnail || c.cover || c.thumb || '');
		},
		// 图片容器：微信式统一宽度，高度由 <image mode="widthFix"> 按图片真实比例自动计算。
		// 首次渲染即真实比例、天然靠左，无需任何宽高比猜测/校正（彻底解决历史图片首次加载错位）。
		imgBoxStyle() {
			return { width: '220rpx' };
		},
		// 视频容器尺寸：对齐微信 —— 按视频原始宽高比等比缩放，最长边 400rpx（≈ 屏宽 53%，
		// 对应微信约 200pt），最短边不低于 240rpx（防止超宽/超高比例视频退化成一条线）。
		// 关键：用消息自带的 width/height 在「渲染前」算定尺寸，完全不依赖封面图加载，
		// 因此加载前后容器尺寸恒定，不会像原实现（widthFix 按封面比例撑高、无封面时又固定
		// 300rpx 占位）那样出现高度跳变、破坏 scroll 锚点。
		videoBoxStyle() {
			const c = this.content;
			let w = Number(c.width) || 0;
			let h = Number(c.height) || 0;
			if (!(w > 0) || !(h > 0)) { w = 4; h = 3; } // 老消息/服务端未下发尺寸：按 4:3 兜底
			const LONG = 400; // rpx，最长边
			const SHORT_MIN = 240; // rpx，最短边下限
			const ratio = w / h;
			let bw;
			let bh;
			if (ratio >= 1) {
				// 横屏（含正方形）：以宽为最长边
				bw = LONG;
				bh = LONG / ratio;
				if (bh < SHORT_MIN) { bh = SHORT_MIN; bw = SHORT_MIN * ratio; }
			} else {
				// 竖屏：以高为最长边
				bh = LONG;
				bw = LONG * ratio;
				if (bw < SHORT_MIN) { bw = SHORT_MIN; bh = SHORT_MIN / ratio; }
			}
			return { width: Math.round(bw) + 'rpx', height: Math.round(bh) + 'rpx' };
		},
		voiceUrl() {
			const c = this.content;
			if (c.local_path && !this.voiceLocalMissing) return this.resolveMediaUrl(c.local_path);
			return this.resolveMediaUrl(c.url || '');
		},
		voiceDur() { return this.content.duration || 0; },
		// 是否正在发送中（用于显示上传占位 + 进度）
		sending() { return this.self && this.msg.status === MSG_STATUS.SENDING; },
		// 上传进度（0-100），非发送中或无进度时为 0
		progress() { return Number(this.msg.progress) || 0; },
		// 是否展示进度环：上传中（发送态）或下载中。图片/视频/文件的进度呈现统一走它（对齐微信）
		showRing() { return this.sending || this.mediaDownloading; },
		// 进度环百分比：发送中取上传进度，其余取下载进度
		ringPercent() { return this.sending ? this.progress : this.dlProgress; },
		// 圆环填充样式：conic-gradient 自 12 点方向顺时针填充。
		// 兼容性：iOS 12.1+ / Android Chrome 69+ 均支持（App 端 webview 满足）。
		ringStyle() {
			const p = Math.max(0, Math.min(100, Number(this.ringPercent) || 0));
			return { background: 'conic-gradient(#ffffff 0% ' + p + '%, rgba(255,255,255,0.28) ' + p + '% 100%)' };
		},
		// 媒体类消息（图片/视频/文件）：发送中使用气泡内遮罩显示进度，而非右侧小转圈
		isMedia() { return this.isImage || this.isVideo || this.isFile; },
		// 视频时长角标：duration 多为秒（chooseMedia 返回），个别来源为毫秒，做归一；格式 m:ss（微信式）
		videoDurationText() {
			const d = Number(this.content.duration) || 0;
			if (!d) return '';
			const s = d > 1000 ? Math.round(d / 1000) : Math.round(d);
			if (s <= 0) return '';
			const m = Math.floor(s / 60);
			const ss = String(s % 60).padStart(2, '0');
			return (m > 0 ? m + ':' : '0:') + ss;
		},
		fileName() { return this.content.name || '文件'; },
		fileSize() {
			const s = this.content.size || 0;
			if (!s) return '';
			if (s < 1024) return s + 'B';
			if (s < 1024 * 1024) return (s / 1024).toFixed(1) + 'KB';
			return (s / 1024 / 1024).toFixed(1) + 'MB';
		},
		fileExt() {
			const m = /\.([A-Za-z0-9]+)$/.exec(this.fileName);
			return m ? m[1].toUpperCase() : 'FILE';
		},
		// ---------- 媒体下载状态（供模板区分展示）----------
		mediaDownloading() { return this.mediaState === 'downloading'; },
		mediaPending() { return this.mediaState === 'pending'; },
		mediaFailed() { return this.mediaState === 'failed'; },
		// 本条消息的本地缓存文件是否已失效（按媒体类型取对应的 missing 标志）。
		// 修正原实现只探测 imgLocalMissing 的问题：该标志仅在 isImage 分支被赋值，
		// 语音/文件即使本地文件丢失也永远判不到，导致不会自动重下。
		mediaLocalMissing() {
			if (this.isImage) return this.imgLocalMissing;
			if (this.isVoice) return this.voiceLocalMissing;
			if (this.isFile) return this.fileLocalMissing;
			return false;
		},
		// 真正不可用：既没有可用的远端地址、本地也没有文件。
		// 仅在服务端未回传 url 的异常数据下出现，此时不诱导用户"重新下载"（下载不了）。
		mediaUnavailable() {
			if (this.sending) return false;
			return !this.content.url && !this.content.local_path;
		},
		// 文件卡片副标题：按状态给出确切说明，替代原先一律显示体积或"已过期"
		fileStatusText() {
			if (this.sending) return '发送中…';
			if (this.mediaDownloading) return `下载中 ${this.dlProgress}%`;
			if (this.mediaFailed) return '点击重新下载';
			if (this.mediaPending) return this.fileSize ? `点击下载 ${this.fileSize}` : '点击下载';
			return this.fileSize;
		},
		// 引用数据来源（兼容两种形态）：
		// 1) 自包含引用：媒体消息服务端随 content 下发 content.quote（含 sender/snippet/id），
		//    或本端乐观文本消息的 content.quote（发送瞬间已带）。
		// 2) 仅回传 ref_msg_id：文本消息 content 为纯文本、引用摘要不随推送下发（见接口文档），
		//    此时从本会话缓存按 ref_msg_id 找回原消息，拼出 sender + snippet 预览。
		quote() {
			const q = this.content.quote;
			// 自包含引用：sender 可能来自服务端或乐观发送（可能是裸 user_id），统一归一化为备注/昵称
			if (q && (q.snippet != null || q.sender != null)) {
				return Object.assign({}, q, { sender: this.normalizeSender(q.sender) });
			}
			const refId = (this.msg && this.msg.ref_msg_id) || (this.content && this.content.ref_msg_id);
			if (refId && this.$store) {
				const list = this.$store.getters['im/messagesOf'](this.msg.conv_id) || [];
				const orig = list.find((m) => (m.msg_id && m.msg_id === refId) || (m.client_msg_id === refId));
				if (orig) {
					let snippet = previewBiz.previewOfMsg(orig);
					// 去掉引用消息自身可能带有的「引用」前缀，避免嵌套“引用：引用：…”
					if (snippet && snippet.indexOf('「引用」') === 0) snippet = snippet.slice(4);
					const sender = this.normalizeSender(
						messageBiz.isSelfMsg(orig.from_user_id) ? '我' : (orig.from_nickname || orig.from_user_id)
					);
					return { id: refId, sender, snippet };
				}
				// store 缓存未命中：查 API 回填缓存（GET /message/{msg_id}，跨会话/未分页到均可解析）
				const apiMsg = this.quoteApiResolved[refId];
				if (apiMsg) {
					let snippet = previewBiz.previewOfMsg(apiMsg);
					// 去掉引用消息自身可能带有的「引用」前缀，避免嵌套“引用：引用：…”
					if (snippet && snippet.indexOf('「引用」') === 0) snippet = snippet.slice(4);
					const sender = this.normalizeSender(
						messageBiz.isSelfMsg(apiMsg.from_user_id) ? '我' : (apiMsg.from_nickname || apiMsg.from_user_id)
					);
					return { id: refId, sender, snippet };
				}
				// 尚未回填：先渲染引用块占位（微信式），同时按 ID 调单条消息接口回填，成功后自动重算为正常引用
				this.resolveQuoteByApi(refId);
				return { id: refId, sender: '', snippet: '', missing: true };
			}
			return null;
		},
		// @ 群成员列表：服务端以独立字段 at_users 下发（见接口文档群消息发送示例）
		atUsers() {
			const a = (this.msg && this.msg.at_users) || (this.content && this.content.at_users);
			return Array.isArray(a) ? a : [];
		},
		// 是否 @ 了我（或 @ 所有人）：用于气泡/会话列表提醒
		atMe() {
			const list = this.atUsers;
			if (!list.length) return false;
			if (list.indexOf('all') !== -1) return true;
			const me = messageBiz.myId();
			if (!me) return false;
			const mePid = messageBiz.stripUidPrefix(me);
			return list.some((u) => messageBiz.stripUidPrefix(u) === mePid);
		},
		sysText() {
			// 系统消息 content 为 JSON（见文档 4.5）：{ notify_type, user_id, user_name, tip, ... }
			const c = this.content || {};
			// 服务端已生成文案的 sub_type（如 group_call_start「X 发起了群通话」）直接渲染，避免退回「系统消息」
			if (c.text) return c.text;
			const name = c.user_name || c.user_id || '成员';
			const map = {
				member_join: name + ' 加入了群聊',
				member_leave: name + ' 退出了群聊',
				group_create: '群聊已创建',
				group_dismiss: '群聊已解散',
				group_rename: '群名称已更新',
				friend_add: '你已添加 ' + name + ' 为好友',
				friend_del: '你已删除好友 ' + name,
				friend_accept: '对方已通过你的好友申请',
			};
			return map[c.notify_type] || c.tip || '系统消息';
		},
		tipText() {
			if (this.isRecalled) return (this.self ? '你' : (this.msg.from_nickname || '对方')) + ' 撤回了一条消息';
			if (this.isCallRecord) return this.callRecordText;
			if (this.isSystem) return this.sysText;
			if (this.isCall) return this.callText;
			return this.contentText || '系统消息';
		},
		// 群聊昵称：缺失/为空时回退到 from_user_id，并屏蔽 'undefined' 字符串与空值，避免展示 “undefined”
		senderName() {
			const rawNick = this.msg && this.msg.from_nickname;
			const rawUid = this.msg && this.msg.from_user_id;
			const n = rawNick || rawUid;
			const isBad = n === null || n === undefined || String(n) === 'undefined' || String(n) === '';
			return (!isBad && String(n) !== 'undefined') ? String(n) : '';
		},
		callText() {
			// 按文档 §5.5 信令方向约束 + §6.5 textMatrix 做主叫/被叫双视角渲染：
			// 对比 content.inviter 与本地 im_user_id，生成「已取消/对方已取消/未接来电/通话时长」等，
			// content.text 仅作服务端兜底。
			const meUid = messageBiz.myId();
			const txt = callRecord.renderCallContent(this.content, meUid, this.convType, { resolveName: this.resolveName });
			if (txt) return txt;
			return this.mtype === MSG_TYPE.VIDEO_CALL ? '[视频通话]' : '[语音通话]';
		},
		// 通话记录文本：服务端已按双视角文案矩阵生成 text，但客户端应优先按视角重新生成，
		// content.text 仅作兜底（避免服务端视角与本地角色不符时显示反了）。
		callRecordText() {
			const meUid = messageBiz.myId();
			const txt = callRecord.renderCallContent(this.content, meUid, this.convType, { resolveName: this.resolveName });
			if (txt) return txt;
			return this.content && this.content.call_type === 2 ? '[视频通话]' : '[语音通话]';
		},
		firstChar() {
			const n = this.senderName || '#';
			return String(n).substring(0, 1).toUpperCase();
		}
	},
	methods: {
		// 头像长按：群聊非自己消息时上抛（由会话页发起 @该用户）；自己消息长按无意义，忽略
		onAvatarLongPress() {
			if (this.self || !this.msg) return;
			this.$emit('avatar-longpress', this.msg);
		},
		// 撤回后「编辑」：把本条被撤回消息整体抛给会话页还原到输入框（含 @/@引用）
		onRecallEdit() {
			this.$emit('recall-edit', this.msg);
		},
		// 媒体地址归一（App 端 <image> 组件支持：https/ 远端、_doc/ 相对、file:/// 绝对、base64）。
		// uni-app App 端 <image> 不认 cdvfile:// 前缀，故本地路径统一规整为 _doc/... 相对路径：
		// - OSS 远端地址（https://...）原样返回，<image> 可直接加载；
		// - _doc/... / doc/... 原样返回（官方支持的本地相对路径）；
		// - cdvfile://localhost/_doc/... 反解回 _doc/...（旧缓存写入的错误格式兜底修正）；
		// - 旧缓存残留的 /storage/emulated/0/.../doc/... 绝对路径也转回 _doc/... 相对形式。
		resolveMediaUrl(u) {
			if (!u || typeof u !== 'string') return '';
			u = u.trim();
			// https / blob / data 原样返回
			if (/^(https?:|blob:|data:)/i.test(u)) return u;
			// file:///storage/... 绝对路径：提取 doc 段转回 _doc/...（<image> 对 file:// 私有沙箱路径支持不稳定，统一走 _doc/ 更稳）
			if (/^file:\/\//i.test(u)) {
				const m = u.match(/\/doc\/(.+)$/i);
				return m ? '_doc/' + m[1] : u;
			}
			// cdvfile://localhost/_doc/... 反解回 _doc/...
			if (/^cdvfile:\/\/localhost\/_?doc\//i.test(u)) {
				return '_doc/' + u.replace(/^cdvfile:\/\/localhost\/_?doc\//i, '');
			}
			// _doc/... 或 doc/... 原样保留（uni-app App <image> 官方支持）
			if (/^_?doc\//i.test(u)) return u;
			// /storage/.../doc/... 绝对路径转回 _doc/...
			const i = u.indexOf('/doc/');
			if (i !== -1) return '_doc/' + u.slice(i + 5);
			return u;
		},
		// 引用发言人归一化：本人→「我」；优先群成员昵称映射（user_id 可能是裸 id 或带 user_ 前缀）；
		// 映射不到时原样返回（已是昵称则直接显示，是裸 uid 则按原值兜底，不再拼 user_ 前缀）
		normalizeSender(raw) {
			if (!raw) return '';
			const s = String(raw).trim();
			if (!s || s === 'undefined' || s === 'null') return '';
			if (messageBiz.isSelfMsg(s)) return '我';
			const pid = messageBiz.stripUidPrefix(s);
			const mem = (this.members || []).find((mm) => mm && mm.nickname && messageBiz.stripUidPrefix(mm.user_id) === pid);
			if (mem) return mem.nickname;
			return s;
		},
		// 被引用消息未加载时，按 ID 调单条消息接口（GET /message/{msg_id}）回填引用内容。
		// 组件可能被列表复用，加 msg_id 幂等防抖：同一条消息只请求一次。
		// 用 $set 新增 key 以触发响应式 → quote computed 重算为正常引用。
		resolveQuoteByApi(refId) {
			if (!refId || this.quoteApiResolved[refId] !== undefined) return;
			this.quoteApiResolved[refId] = null;  // 标记请求中，防重复
			messageBiz.fetchMessage(refId).then((m) => {
				this.quoteApiResolved[refId] = m || false;
			});
		},
		// 把文本中的 @user_id / @all 渲染为 @昵称 / @所有人（仅展示用，不改原始数据）
		renderAtName(txt) {
			if (!txt || !this.members || !this.members.length) return txt;
			const map = {};
			this.members.forEach((m) => { if (m.user_id) map[m.user_id] = m.nickname || m.user_id; });
			return String(txt).replace(/@([\w][\w.-]*)/g, (full, id) => {
				if (/^all$/i.test(id)) return '@所有人';
				const nick = map[id];
				return nick ? '@' + nick : full;
			});
		},
		// 历史/已渲染但尚无本地缓存的媒体，进入可视区时惰性下载并写回 local_path
		lazyCache() {
			// 无本地缓存环境无需预下载
			if (this.noCache) return;
			// 是否真正拉取由 maybeAutoCache 的网络策略决定（WiFi 自动 / 非 WiFi 不预拉大文件），
			// 故这里对所有媒体类型统一放开。视频原先把「字段是否存在」当作「文件是否就绪」，
			// 清理缓存后 local_path/thumbnail_local 字段仍在 → 判定无需缓存 → 视频永不自动下载。
			const need = this.isImage || this.isVoice || this.isFile || this.isVideo;
			// 走 maybeAutoCache：滚入可视区的惰性预拉同样遵循网络策略（蜂窝网下不预拉大视频/文件主文件）
			if (need && this.$store) this.$store.dispatch('im/maybeAutoCache', this.msg).catch(() => { });
		},
		// 刷新媒体状态：校验本地文件是否仍在，并归纳出 downloading / pending / failed / 就绪。
		// 本地文件丢失时不再报"已过期"，而是回退远端 url 展示并静默重新缓存。
		async refreshMediaState() {
			// H5 等无本地缓存的平台：媒体一律直接用远端地址，无下载态可言
			if (this.noCache) { this.mediaState = ''; return; }
			if (!(this.isImage || this.isVideo || this.isVoice || this.isFile)) return;

			const url = this.content.url;
			const lp = this.content.local_path;

			// 校验本地文件：无论「从未缓存」还是「缓存过但已被清理/LRU 淘汰」，
			// 统一交给 lazyCache 走网络策略决定是否预拉（大文件/视频在蜂窝网下不预拉、
			// WiFi 下自动拉；图片/语音始终缓存）。写回 local_path 后由 watch 再次进入本方法。
			let localOk = false;
			if (lp) {
				localOk = await dl.fileExists(lp);
				if (!localOk) this.lazyCache();
			} else {
				this.lazyCache();
			}
			if (this.isImage) this.imgLocalMissing = !!lp && !localOk;
			else if (this.isVideo) this.videoLocalMissing = !!lp && !localOk;
			else if (this.isVoice) this.voiceLocalMissing = !!lp && !localOk;
			else if (this.isFile) this.fileLocalMissing = !!lp && !localOk;

			// 视频封面单独校验：封面丢了但主文件在，仍可播放，只影响预览图
			if (this.isVideo) {
				const cover = this.content.thumbnail_local || this.content.cover_local;
				if (cover && !(await dl.fileExists(cover))) this.lazyCache();
			}

			// 本地已就绪，无需任何下载态提示
			if (localOk) { this.mediaState = ''; this.dlProgress = 0; return; }

			// 图片/语音体积小：本地文件失效时主动补缓存回本地
			//（用户此时已能通过远端回退正常看/听，这里只是把本地缓存补回来）。
			// 文件/视频不走此分支：它们必须先落本地才能打开/播放，且体积大，
			// 一律交由用户点击时下载，避免进入会话就批量拉流量。
			if ((this.isImage || this.isVoice) && this.mediaLocalMissing) {
				await this.startDownload();
				return;
			}

			if (dl.isDownloading(url)) {
				this.mediaState = 'downloading';
				// 下载是模块级 in-flight：中途退出会话再进来时下载仍在继续，
				// 用进度快照恢复，避免进度环从 0 重新开始。
				this.dlProgress = dl.getDownloadProgress(url);
				return;
			}
			if (dl.isFailed(url)) { this.mediaState = 'failed'; return; }
			if (this.isVideo) {
				// 视频：未下载 与 本地已被清理 统一显示「↓ 大小」，与首次下载形式保持一致
				//（走到这里必然未就绪：就绪时上方已 return）。点击即下载。
				this.mediaState = 'pending';
				return;
			}
			if (this.isFile) {
				// 文件：本地已被清理 → 「点击重新下载」；从未缓存则按策略提示「点击下载」
				if (lp && !localOk) { this.mediaState = 'failed'; return; }
				this.mediaState = (await dl.isPending(url)) ? 'pending' : '';
				return;
			}
			this.mediaState = '';
		},
		onMediaError() {
			// 加载失败：H5 无本地缓存机制，重试也无意义，保持原样交给浏览器处理
			if (this.noCache) return;
			// App 端：OSS 直连可能被 Referer 防盗链拒绝（而 uni.previewImage 能看）。
			// 直接触发下载到本地并写回 local_path，改用本地文件显示，彻底绕开直连限制。
			// 用防抖避免 src 切换瞬间重复报错陷入循环；仅图片/视频封面重试。
			if (this._mediaErrTimer) clearTimeout(this._mediaErrTimer);
			this._mediaErrTimer = setTimeout(() => { this.startDownload(); }, 300);
		},
		// 主动下载（点击待下载/重试角标触发）：带确定性进度，完成后回写 local_path
		async startDownload() {
			if (this.noCache) return;
			const url = this.content.url;
			if (!url) return;
			dl.clearFailed(url); // 清除失败标记，允许本次重新下载
			this.mediaState = 'downloading';
			this.dlProgress = 0;
			try {
				await dl.cacheMedia(url, this.content.size, {
					force: true,
					onProgress: (p) => { this.dlProgress = Number(p) || 0; },
				});
				// 写回 local_path，触发 watch 重新校验并切回就绪态
				if (this.$store) await this.$store.dispatch('im/applyLocalPath', this.msg);
			} catch (e) {
			}
			await this.refreshMediaState();
		},
		// —— 自实现长按检测（替代内置 @longpress，滑动不误触）——
		onLPStart(e) {
			const t = e && e.touches && e.touches[0];
			if (!t) return;
			this._lpFired = false;
			this._lpStart = { x: t.clientX, y: t.clientY };
			// 命中判定：事件绑在气泡本身（.bubble，含 padding），由原生保证只有按在气泡可视区域内才
			// 触发，无需再做任何尺寸判定（历史两版用 createSelectorQuery 取矩形、e.target.closest
			// 判定，在真机上都拿不到数据而失效，反而让同行空白也弹菜单）。
			// 关键：按下瞬间捕获本条消息引用。长按判定有 500ms 延迟，期间若列表更新
			//（翻页加载 SET_MESSAGES / 新消息推送触发重渲染），APP 端 scroll-view 原生组件池
			// 会复用本组件实例渲染其它消息，此时 this.msg 已错位。必须用按下时捕获的引用 emit，
			// 否则长按引用/撤回/转发会作用到错误的消息上（翻几页后再点引用最常见）。
			const lpMsg = this.msg;
			if (this._lpTimer) clearTimeout(this._lpTimer);
			// 500ms 且未移动才判定为长按，比系统 350ms 略长，手感更稳
			this._lpTimer = setTimeout(() => {
				this._lpTimer = null;
				this._lpFired = true;
				const p = this._lpStart;
				this.$emit('longpress', lpMsg, p ? { x: p.x, y: p.y } : undefined);
			}, 500);
		},
		onLPMove(e) {
			if (!this._lpStart) return;
			const t = e.touches && e.touches[0];
			if (!t) return;
			const dx = Math.abs(t.clientX - this._lpStart.x);
			const dy = Math.abs(t.clientY - this._lpStart.y);
			// 手指移动超过阈值（滑动/滚动）即取消长按计时，并停止后续判定直到下次按下
			if (dx > 10 || dy > 10) {
				if (this._lpTimer) { clearTimeout(this._lpTimer); this._lpTimer = null; }
				this._lpStart = null;
			}
		},
		onLPEnd() {
			if (this._lpTimer) { clearTimeout(this._lpTimer); this._lpTimer = null; }
			this._lpStart = null;
		},
		onTap() {
			// 长按触发后抬起会伴随一次 tap，此处吞掉，避免误点开图片/视频
			if (this._lpFired) { this._lpFired = false; return; }
			// 文件不可用（无远端 url 且无本地文件）：下载不了，直接忽略点击，不给假动作
			if (this.mediaUnavailable) return;
			// 下载中：忽略点击，避免重复发起
			if (this.mediaDownloading) return;
			// 待下载 / 下载失败：点击即发起下载或重试
			if (this.mediaPending || this.mediaFailed) return this.startDownload();

			if (this.isImage) {
				this.$emit('preview-image', this.imgUrl);
			} else if (this.isVideo) {
				this.$emit('tap-video', this.msg);
			} else if (this.isFile) {
				this.$emit('tap-file', this.msg);
			}
			// 语音：播放由 voice-player 内部处理
		},
		// 会话页「主动下载未缓存媒体」的进度回调：把进度投到本气泡的下载态与进度环上。
		// chat.vue 通过 uni.$emit 广播，只有 client_msg_id 匹配的气泡响应。
		// 用广播而非全屏遮罩，是为了让下载在后台进行、不阻塞用户操作与退出。
		onMediaProgress(e) {
			if (!e || !this.msg || e.clientMsgId !== this.msg.client_msg_id) return;
			if (e.done) {
				// 结束：交回 refreshMediaState 重新判定（成功切就绪态，失败显示可重试）
				this.dlProgress = 0;
				this.refreshMediaState();
				return;
			}
			this.mediaState = 'downloading';
			this.dlProgress = Number(e.pct) || 0;
		}
	},
	mounted() {
		this.lazyCache();
		this.refreshMediaState();
		uni.$on('im-cache-cleared', this.refreshMediaState);
		// 主动下载进度广播（见 onMediaProgress 注释）
		uni.$on('im-media-progress', this.onMediaProgress);
	},
	beforeUnmount() {
		if (this._lpTimer) clearTimeout(this._lpTimer);
		uni.$off('im-cache-cleared', this.refreshMediaState);
		uni.$off('im-media-progress', this.onMediaProgress);
	},
	watch: {
		// 后台自动缓存 / 主动下载写回 content_json.local_path 后重新校验，
		// 否则气泡会一直停留在下载态，必须手动点击才刷新
		'content.local_path'(v, o) { if (v !== o) this.refreshMediaState(); },
		'content.thumbnail_local'() { this.refreshMediaState(); },
		'content.cover_local'() { this.refreshMediaState(); },
	},
};
</script>

<style scoped>
.msg-row-wrap {
	padding: 12rpx 24rpx;
}

.sys-tip {
	display: flex;
	justify-content: center;
	margin: 10rpx 0;
}

.sys-tip-inner {
	display: inline-flex;
	align-items: center;
	font-size: 24rpx;
	color: #999;
	background: rgba(0, 0, 0, 0.05);
	padding: 6rpx 20rpx;
	border-radius: 8rpx;
}

.sys-tip-text {
	color: #999;
}

.recall-edit-btn {
	margin-left: 12rpx;
	color: #576b95;
	font-size: 24rpx;
}

.recall-edit-btn:active {
	opacity: 0.6;
}

.msg-row {
	display: flex;
	flex-direction: row;
	align-items: flex-start;
}

.msg-row.self {
	flex-direction: row-reverse;
}

.avatar-box {
	width: 80rpx;
	height: 80rpx;
}

.avatar {
	width: 80rpx;
	height: 80rpx;
	border-radius: 12rpx;
}

.avatar-fallback {
	display: flex;
	align-items: center;
	justify-content: center;
	background: linear-gradient(135deg, #90efa3, #60c665);
	color: #fff;
	font-size: 34rpx;
	font-weight: 600;
	width: 80rpx;
	height: 80rpx;
	border-radius: 12rpx;
}

.msg-main {
	max-width: 75%;
	margin: 0 16rpx;
	display: flex;
	flex-direction: column;
}

.sender {
	font-size: 24rpx;
	color: #999;
	margin-bottom: 8rpx;
}

.bubble-line {
	display: flex;
	flex-direction: row;
	align-items: center;
}

.bubble-line.self {
	flex-direction: row-reverse;
}

.bubble-col {
	display: flex;
	flex-direction: column;
	min-width: 0;
	/* 关键：align-items:flex-start 让 .bubble 不在水平方向被 stretch，
	   气泡宽度严格由内容决定（文本/图片/视频都贴合自身尺寸），
	   彻底解决图片气泡比图片宽、把图片向右顶的问题（与微信一致）。
	   self 消息靠右仍由 .bubble-line.self 的 row-reverse 把 bubble-col 推到右侧实现。 */
	align-items: flex-start;
}

/* self 消息：气泡与引用块整体靠右对齐（微信式）。
   当引用内容长于正文时，bubble-col 宽度由引用块决定，
   必须让子元素右对齐，气泡右缘才能与引用块右缘对齐（整体靠右），
   否则气泡仍在左、引用块向右伸出，视觉上"引用靠左、整体偏左"。 */
.bubble-line.self .bubble-col {
	align-items: flex-end;
}

/* 图片/视频气泡在 self 时同样右对齐，避免 align-self:flex-start 把图片顶到左缘 */
.bubble-line.self .bubble.plain {
	align-self: flex-end;
}

.bubble {
	position: relative;
	padding: 20rpx 24rpx;
	border-radius: 16rpx;
	word-break: break-all;
	/* 显式 align-self 让气泡宽度严格贴合内容，不再依赖父级 .bubble-col 的 align-items 传递。
	   历史问题：.msg-main → .bubble-line → .bubble-col 这条链上任一环没拦住 stretch，
	   气泡就会被撑到 .msg-main 的 max-width(75%)，于是「长按气泡外的同行空白也会弹菜单」。 */
	align-self: flex-start;
	/* 禁用系统长按选择/复制（系统 callout 菜单），避免与自定义长按菜单冲突 */
	-webkit-user-select: none;
	user-select: none;
	-webkit-touch-callout: none;
}

.bubble-line.self .bubble {
	align-self: flex-end;
}

/* 图片/视频气泡：宽度严格贴合媒体本身，依赖下方 .bubble-col 的 align-items:flex-start
   在水平方向不 stretch（彻底避开 fit-content 在 App webview 上的兼容问题）。
   align-self:flex-start + max-width:100% 双重保险，确保 bubble 不被父级拉伸。 */
.bubble.plain {
	padding: 4rpx;
	background: transparent !important;
	align-self: flex-start;
	max-width: 100%;
}

.bubble-other {
	background: #fff;
}

.bubble-self {
	background: #7BCD20;
}

.text {
	font-size: 30rpx;
	color: #333;
	line-height: 42rpx;
	-webkit-user-select: none;
	user-select: none;
	-webkit-touch-callout: none;
}

.bubble-self .text {
	color: #fff;
}

.text.big {
	font-size: 60rpx;
}

.quote {
	margin-top: 6rpx;
	background: #e9e9ec;
	border-radius: 8rpx;
	padding: 8rpx 8rpx;
	/* 微信式：引用块宽度贴合气泡（stretch 到 bubble-col 宽度），内容长则换行，
	   不按内容自然宽度把布局向左撑开。self 消息气泡靠右时，引用块随之整体靠右，
	   长引用不会造成"气泡在右、引用块却向左伸出"的错位。 */
	align-self: stretch;
}

.quote-text {
	font-size: 24rpx;
	color: #8a8a8a;
	line-height: 34rpx;
	/* 微信式缩略：最多显示2行，超出省略，点开看完整内容 */
	display: -webkit-box;
	-webkit-box-orient: vertical;
	-webkit-line-clamp: 2;
	line-clamp: 2;
	overflow: hidden;
	text-overflow: ellipsis;
	word-break: break-all;
}

/* 被引用消息未加载时的占位文案：弱化显示，点击可定位 */
.quote-missing {
	color: #a8a8a8;
	font-style: normal;
}

.at-me-tip {
	align-self: flex-start;
	background: #ffecec;
	color: #fa5151;
	font-size: 22rpx;
	padding: 4rpx 12rpx;
	border-radius: 8rpx;
	margin-bottom: 6rpx;
}

.file-card {
	position: relative;
	display: flex;
	flex-direction: row;
	align-items: center;
	min-width: 320rpx;
	max-width: 420rpx;
}

.file-ico {
	width: 84rpx;
	height: 84rpx;
	border-radius: 12rpx;
	background: rgba(0, 0, 0, 0.06);
	color: #FF5500;
	font-size: 24rpx;
	font-weight: 700;
	display: flex;
	align-items: center;
	justify-content: center;
	margin-right: 18rpx;
	flex-shrink: 0;
	word-break: break-all;
	padding: 4rpx;
}

.bubble-self .file-ico {
	background: rgba(255, 255, 255, 0.2);
	color: #fff;
}

.file-info {
	flex: 1;
	min-width: 0;
	display: flex;
	flex-direction: column;
}

.file-name {
	font-size: 28rpx;
	color: #333;
	line-height: 36rpx;
	overflow: hidden;
	white-space: nowrap;
	text-overflow: ellipsis;
}

.bubble-self .file-name {
	color: #fff;
}

.file-size {
	font-size: 22rpx;
	color: #999;
	margin-top: 6rpx;
}

.bubble-self .file-size {
	color: rgba(255, 255, 255, 0.7);
}

/* 定位上下文：供下载状态角标（.dl-badge）绝对定位到右下角 */
/* 固定尺寸缩略图容器：与微信一致，先占好坑再填内容。
   容器宽高在加载前即确定，图片用 aspectFill 裁剪填满，加载前后容器尺寸恒定，
   布局零变化 → scroll 锚点始终有效，进入会话不会因图片加载而跳屏。 */
/* 图片/视频容器：尺寸由 inline style（imgBoxStyle / videoBoxStyle）显式给出，
   采用微信式「等比缩放 + 双端约束」，图片以 aspectFit 完整显示，比例不失真。
   不用 CSS aspect-ratio（App 端部分 webview 不支持会塌缩为 0 导致空白）。 */
/* 图片/视频容器：固定宽度由 inline style（imgBoxStyle / videoBoxStyle）给出，
   高度由 <image mode="widthFix"> 按图片真实比例自动计算，首次渲染即正确。
   关键：不给 .img / .video-cover 设置 height，否则会覆盖 widthFix 组件内部计算的高度导致图片不显示/塌陷。 */
.img-box {
	position: relative;
	display: block;
	border-radius: 12rpx;
	overflow: hidden;
	background: transparent;
}

.img {
	width: 100%;
	display: block;
}

.video-box {
	position: relative;
	border-radius: 12rpx;
	overflow: hidden;
	background: #000;
}

/* 容器尺寸已由 videoBoxStyle 固定（含无封面时的尺寸），封面 aspectFill 填满即可，
   不再需要按图片比例撑高，也不会出现加载前后高度跳变 */
.video-cover {
	width: 100%;
	height: 100%;
	display: block;
}

.play-icon {
	position: absolute;
	left: 50%;
	top: 50%;
	transform: translate(-50%, -50%);
	width: 72rpx;
	height: 72rpx;
	border-radius: 50%;
	background: rgba(0, 0, 0, 0.5);
	display: flex;
	align-items: center;
	justify-content: center;
}

/* 三角用 CSS border 画，而非 Unicode 字符 ▶（U+25B6）：
   该字符带 Emoji_Presentation 属性，iOS 会由 Apple Color Emoji 字体接管渲染，
   变成带投影的彩色立体三角，color/font-size 均失效，与 Android 的纯文本字形不一致。
   CSS 三角由三边 border 构成（左上/左下为透明，右边实心），双端渲染完全一致。 */
.play-tri {
	width: 0;
	height: 0;
	margin-left: 4rpx; /* 视觉居中补偿：三角形重心比几何中心偏左 */
	border-top: 14rpx solid transparent;
	border-bottom: 14rpx solid transparent;
	border-left: 24rpx solid #ffffff;
}

.status {
	margin: 0 12rpx;
	display: flex;
	align-items: center;
}

.loading {
	width: 28rpx;
	height: 28rpx;
	border: 3rpx solid #ccc;
	border-top-color: #FF5500;
	border-radius: 50%;
	animation: spin 0.8s linear infinite;
}

.fail {
	width: 32rpx;
	height: 32rpx;
	border-radius: 50%;
	background: #FA5151;
	color: #fff;
	font-size: 24rpx;
	text-align: center;
	line-height: 32rpx;
}

@keyframes spin {
	to {
		transform: rotate(360deg);
	}
}

/* 媒体不可用占位：仅在既无远端地址也无本地文件时出现（异常数据），
   不提供"重新下载"入口，因为确实无从下载 */
.ph-box {
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: center;
	min-width: 220rpx;
	min-height: 180rpx;
	padding: 20rpx;
	background: #f2f2f2;
	border-radius: 12rpx;
	color: #999;
}

.ph-box.inline {
	flex-direction: row;
	min-width: 320rpx;
	min-height: 84rpx;
	padding: 0 24rpx;
}

.ph-ico {
	width: 44rpx;
	height: 44rpx;
	border-radius: 50%;
	background: #c8c8c8;
	color: #fff;
	font-size: 30rpx;
	text-align: center;
	line-height: 44rpx;
	margin-bottom: 12rpx;
}

.ph-box.inline .ph-ico {
	margin-bottom: 0;
	margin-right: 16rpx;
}

.ph-tip {
	font-size: 26rpx;
	color: #999;
}

/* 下载状态角标：右下角轻量提示，不遮挡媒体内容本身 */
.dl-badge {
	position: absolute;
	right: 12rpx;
	bottom: 12rpx;
	min-width: 48rpx;
	height: 48rpx;
	padding: 0 12rpx;
	border-radius: 24rpx;
	background: rgba(0, 0, 0, 0.55);
	display: flex;
	align-items: center;
	justify-content: center;
}

.dl-badge.wide {
	min-width: 140rpx;
}

.dl-badge.tapable {
	background: rgba(0, 0, 0, 0.65);
}

.dl-badge.retry {
	background: rgba(250, 81, 81, 0.85);
}

.dl-badge-txt {
	color: #fff;
	font-size: 24rpx;
}

/* 下载箭头图标（替代 ↓ 字符）：内联 SVG，圆角线条，比 CSS 拼三角更精细 */
.dl-arrow {
	width: 26rpx;
	height: 26rpx;
	flex-shrink: 0;
	background: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23fff' stroke-width='2.4' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M12 3.5v13'/%3E%3Cpath d='M5.5 11l6.5 6.5 6.5-6.5'/%3E%3C/svg%3E") no-repeat center / contain;
}

/* 箭头与体积文字之间留间距 */
.dl-arrow + .dl-badge-txt {
	margin-left: 8rpx;
}

.dl-spin {
	width: 28rpx;
	height: 28rpx;
	border: 3rpx solid rgba(255, 255, 255, 0.35);
	border-top-color: #fff;
	border-radius: 50%;
	animation: spin 0.8s linear infinite;
}

.dl-spin.small {
	width: 22rpx;
	height: 22rpx;
	border-width: 2rpx;
}

/* 语音下载中：在气泡尾部附加小转圈，不打断原有播放条布局 */
.voice-wrap {
	position: relative;
	display: flex;
	align-items: center;
}

.voice-dl {
	margin-left: 12rpx;
}

.file-card.tapable {
	opacity: 0.9;
}

.file-card.unavailable {
	opacity: 0.6;
}

/* ---------- 上传/下载进度：微信式圆形进度环 ---------- */
/* 图片/视频：覆盖在媒体之上（半透明遮罩 + 居中圆环）；文件：卡片右侧独立圆环。
   仅作视觉呈现，不拦截事件，下载在后台进行、不阻塞用户操作与退出。 */
.ring-mask {
	position: absolute;
	left: 0;
	top: 0;
	right: 0;
	bottom: 0;
	background: rgba(0, 0, 0, 0.3);
	display: flex;
	align-items: center;
	justify-content: center;
	border-radius: inherit;
}

.ring {
	width: 64rpx;
	height: 64rpx;
	border-radius: 50%;
	display: flex;
	align-items: center;
	justify-content: center;
	flex-shrink: 0;
}

.ring.sm {
	width: 44rpx;
	height: 44rpx;
}

/* 内圈：遮出圆环（背景与遮罩同色系，形成中空效果） */
.ring-hole {
	width: 46rpx;
	height: 46rpx;
	border-radius: 50%;
	background: rgba(0, 0, 0, 0.35);
}

.ring.sm .ring-hole {
	width: 30rpx;
	height: 30rpx;
}

.file-ring {
	display: flex;
	align-items: center;
	justify-content: center;
	margin-left: 12rpx;
	flex-shrink: 0;
}
</style>
