<template>
	<view class="chat-input-wrapper" :style="keyboardStyle">
		<!-- 表情/更多面板展开时的「点击空白收起」遮罩。
		     z-index 低于输入栏(100)与面板本身，故点击输入栏/面板不受影响，
		     点击上方聊天区域即收起面板（对齐微信）。 -->
		<view v-if="panel" class="panel-mask" @tap="closePanel"></view>
		<!-- 输入栏（正常/emoji 模式共用一份，避免原两段重复模板）。
		     输入栏容器已固定定位，emoji 模式叠加 emoji-mask 下挂表情面板。 -->
		<view class="chat-input" :class="{ 'emoji-mask': panel === 'emoji' }">
			<!-- 引用条（微信式：最多缩略2行，超出省略） -->
			<view v-if="quote" class="quote-bar">
				<view class="quote-txt">{{ quote.sender ? quote.sender + '：' : '' }}{{ quote.snippet }}</view>
				<text class="quote-close" @tap="$emit('clear-quote')">✕</text>
			</view>

			<view class="input-bar">
				<!-- 语音/键盘切换 -->
				<view class="icon-btn" @tap="toggleVoice">
					 <image :src="voiceMode?'/static/im/jianpan.png':'/static/im/yuyin.png'" class="icon"/>
				</view>

		<!-- 文本输入（多行，支持换行；发送走“发送”按钮，回车即换行，与微信换行一致）。
		     App 端：scroll-view 限制最大高度并负责滚动，内部 textarea auto-height 随内容增高。
		     H5/小程序：view 包裹，textarea 高度由 JS 计算（原逻辑）。
		     外层 padding 提供上下空间，textarea 透明、高度恰好填满内容区，配合 input-bar 的
		     align-items:center 实现整体垂直居中。 -->
		<!-- #ifdef APP-PLUS -->
		<scroll-view v-if="!voiceMode" class="input-text-wrap app-input-wrap" scroll-y :style="wrapStyle">
			<textarea ref="textInput" class="text-input" v-model="text"
				auto-height
				:focus="textInputFocused" :style="appInputStyle" :adjust-position="false" :maxlength="-1"
				placeholder="发送消息" placeholder-class="input-placeholder"
				:selection-start="selCtrlStart" :selection-end="selCtrlEnd"
				@focus="onFocus" @blur="onBlur" @input="onTextInput"
				@keyboardheightchange="onKeyboardHeightChange" @linechange="onLineChange"
				@tap="onInputTap" @touchstart="onInputTouchStart" @longpress="onInputLongpress" />
			<!-- 隐藏镜像：与输入框同宽、同字体/行高，用于实测内容高度 -->
			<view class="input-mirror" :style="mirrorStyle">{{ mirrorText }}</view>
		</scroll-view>
		<!-- #endif -->
		<!-- #ifndef APP-PLUS -->
		<view v-if="!voiceMode" class="input-text-wrap">
			<textarea ref="textInput" class="text-input" v-model="text"
				rows="1"
				:focus="textInputFocused" :style="inputStyle" :adjust-position="false" :maxlength="-1"
				placeholder="发送消息" placeholder-class="input-placeholder"
				@focus="onFocus" @blur="onBlur"
				@keyboardheightchange="onKeyboardHeightChange" @linechange="onLineChange" />
			<!-- 隐藏镜像：与输入框同宽、同字体/行高，用于实测内容高度 -->
			<view class="input-mirror" :style="mirrorStyle">{{ mirrorText }}</view>
		</view>
		<!-- #endif -->
				<!-- 按住说话（仿微信：上滑取消发送） -->
				<view v-else class="voice-btn" :class="{ recording: recording }"
					@touchstart="startRecord" @touchmove="onVoiceMove" @touchend="stopRecord" @touchcancel="cancelRecord">
					<text>{{ recording ? (cancelMode ? '松开 取消' : '松开 发送') : '按住 说话' }}</text>
				</view>

				<!-- emoji：打开面板时图标变为键盘，再次点击收回面板并调起键盘（与语音/键盘切换一致） -->
				<view class="icon-btn" @tap="toggleEmoji">
					<image :src="emojiIcon" class="icon"/>
				</view>
				<!-- 发送 / 更多（ref 供 _guardNoFocus 绑定“按下不夺焦点”；touchstart 提前记发送
				     窗口，供 onBlur 保活，避免发送时键盘收-弹） -->
				<view v-if="text.trim()" ref="sendBtn" class="send-btn"
					@touchstart="onSendTouchStart" @tap="sendText">发送</view>
				<view v-else class="icon-btn" @tap="togglePlus">
					<image src="/static/im/jia.png" class="icon"/>
				</view>
			</view>

			<!-- 更多操作 -->
			<view v-if="panel === 'plus'" class="plus-panel">
			<view class="plus-item" @tap="chooseAlbum">
				<image src="/static/im/xc.png" class="plus-ico"/>
				<text class="plus-label">相册</text>
			</view>
			<view class="plus-item" @tap="takePhoto">
					<image src="/static/im/xj.png" class="plus-ico"/>
					<text class="plus-label">拍摄</text>
				</view>
				<view class="plus-item" @tap="chooseFile">
					<image src="/static/im/wj.png" class="plus-ico"/>
					<text class="plus-label">文件</text>
				</view>
				<view class="plus-item" @tap="onCall(1)">
					<image src="/static/im/call.png" class="plus-ico"/>
					<text class="plus-label">语音通话</text>
				</view>
				<!-- <view class="plus-item" @tap="onCall(2)">
					<image src="/static/im/video.png" class="plus-ico"/>
					<text class="plus-label">视频通话</text>
				</view> -->
			</view>

			<!-- emoji 面板 -->
			<emoji-panel v-if="panel === 'emoji'" @select="onEmoji" @delete="onEmojiDelete"></emoji-panel>
			<!-- @ 群成员选择面板：输入框输入 '@' 自动弹出（仅群聊） -->
			<view v-if="showAtPanel && isGroup" class="at-panel">
				<view class="at-panel-head">
					<text class="at-title">选择提醒的人</text>
					<text class="at-close" @tap="closeAt">✕</text>
				</view>
				<scroll-view scroll-y class="at-list">
					<view class="at-item at-all" @tap="pickAt({ user_id: 'all', nickname: '所有人' })">
						<text class="at-name">@所有人</text>
					</view>
					<view v-for="m in filteredMembers" :key="m.user_id" class="at-item" @tap="pickAt(m)">
						<image v-if="m.avatar" class="at-avatar" :src="m.avatar" mode="aspectFill"></image>
						<view v-else class="at-avatar at-avatar-fallback">{{ (m.nickname || '?').substring(0, 1) }}</view>
						<text class="at-name">{{ m.nickname }}</text>
					</view>
					<view v-if="!filteredMembers.length" class="at-empty">无匹配成员</view>
				</scroll-view>
			</view>
		</view>

		<!-- 录音中提示（仿微信：上滑取消发送），pointer-events:none 不拦截触摸，
		     保证按住说话期间的滑动取消仍由 voice-btn 接收 -->
		<view v-if="recording" class="rec-mask">
			<view class="rec-box" :class="{ cancel: cancelMode }">
				<image src="/static/im/mc.png" class="rec-mic"/>
				<text class="rec-tip">{{ cancelMode ? '松开取消' : '上滑取消' }}</text>
				<text class="rec-dur">{{ recordDuration }}″</text>
			</view>
		</view>

		<!-- 输入框长按菜单（仿微信）：复用消息长按菜单组件（带箭头、视口定位、点遮罩关闭），
		     仅 Android App 端渲染（iOS/H5 用系统菜单对齐微信）。
		     锚点=输入框顶部长按点水平位置，强制显示在输入框上方（prefer-top），
		     避免键盘升降导致窗口高度变化时菜单上下跳动。 -->
		<!-- 条件收紧为仅 Android：该菜单是 Android 专属实现（iOS 走系统菜单），此前 iOS 也会
		     挂载组件（visible 恒 false 不渲染，但没必要）。用运行期 v-if 判断（不依赖
		     APP-ANDROID 宏，避免平台宏不被识别时 Android 端菜单被整体裁掉）。 -->
		<!-- #ifdef APP-PLUS -->
		<im-context-menu
			v-if="isAndroidApp"
			:visible="showSelMenu"
			:x="selMenuX"
			:y="selMenuY"
			:actions="selMenuItems"
			:prefer-top="true"
			:lower-mask="true"
			:safe-top="navBarSafeTop"
			@select="onSelMenuSelect"
		@close="onMenuMaskClose"
		@mask-touch="onMaskTouch"
		/>
		<!-- #endif -->
	</view>
</template>

<script>
import emojiPanel from './emoji-panel.vue';
import imContextMenu from './im-context-menu.vue';
import { pickFileApp } from '../../utils/im/filePicker';
import permission from '@/common/permission';
import { checkPrivacy } from '@/utils/utils'

// 转义正则特殊字符（用于把 @昵称 还原为正则做 @昵称→@user_id 替换）
function escapeReg(s) {
	return String(s).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

// ===== 调试日志已清理 =====
// 原为 _cim('[CIM] ...)（键盘/自定义菜单调试）。现统一收敛到空函数静默；
// 排查问题时把下面的注释打开即可恢复全部 [CIM] 日志，无需改动各调用点。
function _cim() {
	// 调试输出已关闭（保留函数与调用点，便于按需开启）
}

export default {
	emits: [
		'blur',
		'call',
		'cancel-sending-file',
		'clear-quote',
		'create-sending-file',
		'focus',
		'height-change',
		'keyboard-height-change',
		'panel-open',
		'send-file',
		'send-image',
		'send-text',
		'send-video',
		'send-voice',
		'update-file-progress',
	],

	name: 'chat-input',
	components: { emojiPanel, 'im-context-menu': imContextMenu },
	props: {
		quote: { type: Object, default: null },
		// 是否群聊（仅群聊支持 @ 群成员）
		isGroup: { type: Boolean, default: false },
		// 群成员列表（含 user_id / nickname / avatar），用于 @ 选择面板
		members: { type: Array, default() { return []; } },
	},
		data() {
			return {
				text: '',
				voiceMode: false,
				panel: '', // '' | 'emoji' | 'plus'
				recording: false,
				recorder: null,
				recordStart: 0,
				cancelMode: false, // 录音时手指上滑进入“取消发送”态
				recordDuration: 0, // 录音计时（秒）
			keyboardHeight: 0, // 键盘高度（px），用于把输入栏顶到键盘之上，避免遮挡（仅 iOS 需要，Android 由系统 adjustResize 处理）
			// 是否需要手动定位输入栏（fixed + paddingBottom:keyboardHeight）：
			// iOS（pages.json adjustNothing，视口不收缩）与 H5（浏览器键盘 overlay）都需要手动
			// 抬高；Android（adjustResize）系统自动把输入栏顶到键盘顶部，再叠加手动 padding 会
			// “双重抬高”（输入栏与键盘间留白），故 Android 走流式布局。
			isIOS: (() => {
				// #ifdef H5
				return true;
				// #endif
				return (uni.getSystemInfoSync().platform || '') === 'ios';
			})(),
			manualPad: (() => {
				// #ifdef H5
				return true;
				// #endif
				return (uni.getSystemInfoSync().platform || '') === 'ios';
			})(),
			inputWidthPx: 0,   // 输入框内容宽度（px），由选择器实测，用于镜像同宽
			inputHeightPx: 0,  // 计算出的输入框高度（px）= 行数×原生行高，文字恰好填满垂直居中
			lineHpx: 0,       // 原生 textarea 的行高（px），由 linechange 的 lineHeight 实测，初始 CSS 行高
			startY: undefined,
			recTimer: null,
			kbdHandler: null,
			nativeKbdH: undefined, // iOS 原生键盘通知提供的原始键盘高度（含候选栏、含安全区）；undefined=尚未收到
			safeBottom: 0, // iOS 底部安全区高度（Home 条，deviceBottom）：原生 keyboardFrame.height 含安全区，需减去避免输入栏顶偏留白
			kbdShowHandler: null, // iOS 原生键盘显示监听（plus.globalEvent）
			kbdHideHandler: null, // iOS 原生键盘隐藏监听（plus.globalEvent）
			lastTextChangeAt: 0, // 最近一次文本变化时间戳：用于判断镜像测量是否已跟上
			lastMeasureAt: 0,    // 最近一次镜像测量成功时间戳：镜像新鲜时忽略 linechange 的覆盖
			focusReMeasureTimer: null, // 聚焦后延迟重测宽高的定时器
			focusReMeasure2: null, // 聚焦后键盘动画结束的二次重测定时器
			focusTs: 0, // 最近一次聚焦时间戳（供宽度突变保护判断）
			textInputFocused: false, // textarea 的 focus 属性：控制 APP 端真正失焦（原生 blur 不可靠）
			// @ 群成员选择面板状态（输入 '@' 自动弹出）
			showAtPanel: false,
			atAnchor: -1,   // 文本中最近 '@' 的位置，用于插入与过滤
			atQuery: '',    // '@' 之后、空格之前的筛选词
			// 自定义长按菜单（仿微信，仅 Android App 端）
		selStart: -1,   // 选区跟踪（菜单逻辑用，不绑到 textarea）
		selEnd: -1,
		selCtrlStart: -1, // 选区控制：绑到 :selection-start，用后重置为 -1 避免与原生选区打架
		selCtrlEnd: -1,
			showSelMenu: false,     // 菜单显隐
			selMenuX: 0,            // 菜单定位：长按点视口坐标（px）
			selMenuY: 0,
			clipboardText: '',      // 剪贴板内容缓存（判断"粘贴"是否显示）
			gestureEpoch: 0, // 手势代币：floating/长按接管选区时自增，迟到的 tap 塌缩回调据此放弃写入
			lastMenuCloseAt: 0, // 菜单主动关闭时间：此后 400ms 内忽略 Chromium 补发的 floating（点空白后键盘又弹回）
		};
	},
	computed: {
		// 导航栏底部像素（statusBar + 44）：im-context-menu 遮罩的 safeTop 偏移，
		// 使遮罩不覆盖导航栏区域，保证导航栏返回按钮可点击
		navBarSafeTop() {
			try {
				const sys = uni.getSystemInfoSync();
				return (sys.statusBarHeight || 20) + 44;
			} catch (e) { return 64; }
		},
		// 输入栏容器样式：APP 端 adjustResize 下系统收缩视口、输入栏（fixed bottom:0）被放到
		// 键盘顶部，再叠加手动 padding 会“双重抬高”（输入栏与键盘间留白），故不手动 padding。
		// 仅 H5 浏览器键盘 overlay 不收缩视口，需手动 paddingBottom 跟随键盘高度。
		// 键盘弹起瞬间的系统层黑缝由全局窗口背景色（浅灰）覆盖。
		keyboardStyle() {
		  if (this.manualPad) {
		    return this.keyboardHeight ? { paddingBottom: this.keyboardHeight + 'px' } : {};
		  }
		  return {};
		},
		// 文本框高度：实测值优先，未测量前回落到 CSS 单行基线。
		// 未达最大高度时禁用内部滚动（避免空/单行时还能上下滑动）；
		// 内容超过最大高度后恢复 auto，允许滚动查看更多行。
		inputStyle() {
			if (!this.inputHeightPx) return {};
			return {
				height: this.inputHeightPx + 'px',
				// H5/小程序：主动设置左右 padding，覆盖浏览器/小程序默认非对称内边距
				padding: '0 12rpx',
			};
		},
		// App 端（iOS/Android 原生 textarea）使用 scroll-view + auto-height 方案：
		// 外层 scroll-view 限制最大高度并负责滚动；textarea 自身随内容无限增高，
		// 短内容时高度由 min-height 保证单行，整体在 input-bar 中垂直居中。
		wrapStyle() {
			const maxPx = uni.upx2px(200) - uni.upx2px(40);
			const platform = uni.getSystemInfoSync().platform;
			const isAndroid = platform === 'android';
			// Android 原生 textarea padding 在部分机型不生效，左右留白由外层 wrap 承担；
			// 关闭滚动条后左右对称 12rpx，与 H5 一致。
			return {
				maxHeight: maxPx + 'px',
				padding: isAndroid ? '20rpx 12rpx' : '20rpx 0',
			};
		},
		appInputStyle() {
			const lineH = this.lineHpx || uni.upx2px(40);
			const platform = uni.getSystemInfoSync().platform;
			const isAndroid = platform === 'android';
			// iOS：textarea 自身左右 padding 12rpx，覆盖默认 contentInset，实现左右对称留白；
			// Android：原生 padding 可能不生效，由外层 wrap 承担，自身 padding 为 0。
			const hPad = isAndroid ? 0 : uni.upx2px(12);
			return {
				minHeight: lineH + 'px',
				padding: `0 ${hPad}px`,
			};
		},
		// 镜像宽度需与文本框一致才能正确模拟换行；padding 也必须与 textarea 对齐，
		// 否则文字区宽度不同、换行行为不同，会误判行数。
		mirrorStyle() {
			const platform = uni.getSystemInfoSync().platform;
			const isAndroid = platform === 'android';
			// 与 textarea 文字区 padding 保持一致（iOS 12rpx，Android 0，H5/小程序由 inputStyle 控制）
			const pad = isAndroid ? 0 : uni.upx2px(12);
			const style = { width: (this.inputWidthPx || 0) + 'px' };
			// #ifdef APP-PLUS
			style.padding = `0 ${pad}px`;
			// #endif
			return style;
		},
		// emoji 图标状态：打开 emoji 面板时显示键盘图标，否则显示表情图标
		emojiIcon() {
			return this.panel === 'emoji' ? '/static/im/jianpan.png' : '/static/im/emoji.png';
		},
		// @ 面板候选成员：按 '@' 之后输入的筛选词过滤（昵称或 user_id 均可，不区分大小写）
		filteredMembers() {
			const q = (this.atQuery || '').trim().toLowerCase();
			if (!q) return this.members || [];
			return (this.members || []).filter((m) =>
				(m.nickname || '').toLowerCase().indexOf(q) !== -1 ||
				(m.user_id || '').toLowerCase().indexOf(q) !== -1);
		},
		// 镜像文本：行尾换行符在 white-space:pre-wrap 下不渲染末行高度，导致“回车换行”时
		// 高度不随第二行增加、要等再输入一个字符才变两行（光标/贴顶异常的根因）；
		// 末尾补一个空格强制空末行撑出高度，与 textarea 真实行数一致（空格不参与实际文本）。
		mirrorText() {
			const t = this.text || ' ';
			return t.endsWith('\n') ? t + ' ' : t;
		},
		// 是否 Android（自定义菜单仅 Android App 端启用；iOS/H5 用系统菜单对齐微信）
		isAndroidApp() {
			// #ifdef APP-PLUS
			return (uni.getSystemInfoSync().platform || '') === 'android';
			// #endif
			// #ifndef APP-PLUS
			return false;
			// #endif
		},
		// 当前选区文本（无选区返回空串）
		selectedText() {
			if (this.selStart < 0 || this.selEnd <= this.selStart) return '';
			return (this.text || '').slice(this.selStart, this.selEnd);
		},
		// 菜单项动态规则（仿微信）：
		// 全选永远排第一（有文字且未全选时）；其后为剪切、复制（有选区时）、粘贴（剪贴板有内容时）
		// 全选（选区=全文）不再显示全选：剪切、复制、粘贴
		// 无选区有文字：全选、粘贴
		// 无文字：仅粘贴
		selMenuItems() {
			const items = [];
			const hasSel = !!this.selectedText;
			const hasText = !!(this.text && this.text.length);
			const hasClip = !!(this.clipboardText && this.clipboardText.length);
			const isAllSelected = hasSel && this.selStart === 0 && this.selEnd === (this.text || '').length;
			if (hasText && !isAllSelected) items.push({ key: 'selectAll', label: '全选' });
			if (hasSel) {
				items.push({ key: 'cut', label: '剪切' });
				items.push({ key: 'copy', label: '复制' });
			}
			if (hasClip) items.push({ key: 'paste', label: '粘贴' });
			return items;
		},
	},
	watch: {
		// 菜单可见性翻转日志：定位“消失又出现”闪屏的精确时刻与调用方
		showSelMenu(v) {
			// #ifdef APP-PLUS
			if (this.isAndroidApp) _cim('[CIM] showSelMenu -> ' + v + ', sel=' + this.selStart + '-' + this.selEnd
				+ ' | ' + (function(){ try { return new Error().stack.split('\n').slice(2, 3).map(s => s.trim().slice(0, 70)).join(' | '); } catch (e) { return ''; } })());
			// #endif
		},
		// 文本变化：重新实测高度（换行即增高，清空回单行）。
		// 双 nextTick：等镜像随新文本重渲染后再测量，避免 App 端量到旧内容高度（“输3行只显2行”）
		text() {
			if (this.voiceMode) return;
			this.lastTextChangeAt = Date.now();
			// 正在输入（非剪切/粘贴的主动改写）时关闭自定义菜单
			this.closeSelMenu();
			this.$nextTick(() => {
				this.$nextTick(() => this.onTextChange());
			});
		},
		// 从语音切回文字输入时 textarea 重新挂载，需重新测量宽高
		voiceMode(v) {
			if (!v) this.$nextTick(() => this.measureWidth());
		},
		// 引用条出现/消失会改变输入栏总高度
		quote() { this.$nextTick(() => { this.measureInputHeight(); this.scheduleInputRectSync(); }); },
		// 表情/更多面板展开/收起会改变输入栏占位高度；
		// 展开时额外通知会话页滚到底，保证最新消息可见（即便当时在浏览历史，对齐微信）。
		panel(v) {
			this.$nextTick(() => {
				this.measureInputHeight();
				this.scheduleInputRectSync();
				if (v) this.$emit('panel-open');
			});
		},
	},
	mounted() {
		// 监听键盘高度：弹起时把输入栏整体抬到键盘之上，避免“弹窗关闭后再点输入框被键盘遮挡”。
		// 这里仅作 Android 的兼容兜底（部分旧运行时 uni.onKeyboardHeightChange 仍会回调），
		// 主要数据源是 textarea 的 @keyboardheightchange 事件（onKeyboardHeightChange），两者写同一
		// 个 keyboardHeight、幂等，不会冲突。
		if (uni.onKeyboardHeightChange) {
			this.kbdHandler = (res) => { this.onKeyboardHeightChange(res); };
			uni.onKeyboardHeightChange(this.kbdHandler);
		}
		// #ifdef APP-PLUS
		// iOS：底部安全区高度（iPhone 底部 Home 条）。原生 keyboardFrame.height 与 uni 的
		// keyboardheightchange 都从屏幕底算起、包含安全区，而输入栏 fixed bottom:0 也在屏幕底，
		// 直接用作 padding 会在输入栏与键盘间多出安全区高度的空隙，须在统一处理时减去。
		if (uni.getSystemInfoSync().platform === 'ios') {
			try {
				const si = plus.navigator.getSafeAreaInsets && plus.navigator.getSafeAreaInsets();
				this.safeBottom = (si && si.deviceBottom) || 0;
			} catch (e) {}
		}
		// iOS：用 plus.globalEvent 原生键盘通知获取系统原始 keyboardFrame（比 uni 封装的
		// keyboardheightchange 更精确：含候选栏、不含尺寸误差）。事件不存在/未触发时由 uni 事件兜底。
		if (uni.getSystemInfoSync().platform === 'ios' && plus.globalEvent) {
			this.kbdShowHandler = (e) => {
				const f = e && e.keyboardFrame;
				const h = f && f.height;
				if (h) {
					this.nativeKbdH = h;
					this.onKeyboardHeightChange({ height: h, native: true });
				}
			};
			this.kbdHideHandler = () => {
				this.nativeKbdH = 0;
				this.onKeyboardHeightChange({ height: 0, native: true });
			};
			plus.globalEvent.addEventListener('UIKeyboardWillShow', this.kbdShowHandler);
			plus.globalEvent.addEventListener('UIKeyboardWillHide', this.kbdHideHandler);
		}
		// #endif
			// 初次渲染后测量宽度与高度，确保空态即为单行
		this.$nextTick(() => {
			this.measureWidth();
			this.measureInputHeight();
		});
		// #ifdef APP-PLUS
	// Android：注册原生输入菜单事件——点光标圆点时系统浮动菜单被拦截，原生回发
	// "floating"，前端弹自定义菜单（对齐微信"点圆点弹菜单"）。页面重挂载覆盖注册。
	if ((uni.getSystemInfoSync().platform || '') === 'android') {
		try {
			const ka = uni.requireNativePlugin('KeepAlivePlugin');
			if (ka && ka.onInputMenu) {
				ka.onInputMenu((type) => { this.onNativeInputMenu(type); });
			}
		} catch (e) {}
	}
	// #endif
},
	updated() {
		// 发送按钮在 WebView 内是 DOM：按下瞬间 Chromium 会抢走 textarea 焦点 → 原生 blur →
		// 键盘收起，随后 sendText 的 focus() 又把它顶起（“收起又弹起/弹多次”）。在 capture
		// 阶段阻止 touchstart/touchend 默认行为即可阻止焦点转移，uni @tap 仍照常触发。
		// 按钮 v-if(text.trim()) 会反复重建，故每次 updated 都做一次幂等绑定。
		// #ifdef APP-PLUS
		if (this.isAndroidApp) this._guardNoFocus(this.$refs.sendBtn);
		// #endif
	},
	beforeUnmount() {
		if (this.kbdHandler && uni.offKeyboardHeightChange) uni.offKeyboardHeightChange(this.kbdHandler);
			// #ifdef APP-PLUS
			if (this.kbdShowHandler && plus.globalEvent) {
				plus.globalEvent.removeEventListener('UIKeyboardWillShow', this.kbdShowHandler);
				plus.globalEvent.removeEventListener('UIKeyboardWillHide', this.kbdHideHandler);
			}
			// #endif
			clearTimeout(this.focusReMeasureTimer);
			clearTimeout(this.focusReMeasure2);
			clearTimeout(this._resumeSelTimer);
			clearTimeout(this._kbdDismissTimer);
			clearTimeout(this._dblCollapseTimer);
			clearInterval(this._dblCollapseFighter); this._dblCollapseFighter = null;
			clearTimeout(this._tapFocusTimer);
			clearTimeout(this._maskClearTimer);
			clearTimeout(this._kbdZeroTimer);
			// 发送期间可能开着键盘保活（setMenuOpen/守卫）：销毁前必须解除，避免 hook 泄漏到其它页面
			clearTimeout(this._sendGuardTimer);
			this._sendGuardTimer = null;
			this._releaseSendKeep();
			this._setNoImeMode(false);
			this.clearRecTimer();
		},
		// uniapp 组件的页面生命周期：跟随 chat.vue 的 onShow/onHide 触发。
		//  - show：聊天页从后台/被覆盖回到前台（uniapp 默认缓存页面，再次进入走 onShow 而非 onLoad，
		//    本组件不重新挂载）→ 强制清零 keyboardHeight，覆盖 onKeyboardHeightChange 在页面隐藏期间
		//    未触发（键盘无变化）导致 paddingBottom 残留把输入栏顶上去的 bug。
		//  - hide：聊天页隐藏时也清零，配合 onBlur 形成多重保险。
		pageLifetimes: {
			show() {
				this.keyboardHeight = 0;
				this.textInputFocused = false;
				this.$emit('keyboard-height-change', 0);
				// 回前台 / 进入新会话：清理上会话残留（noIme/焦点/选区/键盘），
				// 避免上会话 noIme 状态泄漏到新会话导致自动弹键盘。
				// #ifdef APP-PLUS
				if (this.isAndroidApp) {
					this.showSelMenu = false;
					this.selStart = -1;
					this.selEnd = -1;
					this.selCtrlStart = -1;
					this.selCtrlEnd = -1;
					this._setNoImeMode(false);
					try { uni.hideKeyboard(); } catch (e) {}
					// 立即 DOM blur 压掉上次残留焦点（不再等 500ms —— 防止新会话自动弹键盘）
					this._jsRun("(function(){var ta=document.querySelector('textarea');if(!ta)return;ta.blur();})()");
				}
				// #endif
			},
			hide() {
				this.keyboardHeight = 0;
				this.textInputFocused = false;
				this.showSelMenu = false;
				if (this._kbdDismissTimer) { clearTimeout(this._kbdDismissTimer); this._kbdDismissTimer = null; }
				if (this._dblCollapseTimer) { clearTimeout(this._dblCollapseTimer); this._dblCollapseTimer = null; }
				if (this._dblCollapseFighter) { clearInterval(this._dblCollapseFighter); this._dblCollapseFighter = null; }
				clearTimeout(this._tapFocusTimer);
				this._kbdWasOpen = undefined;
				// #ifdef APP-PLUS
				if (this.isAndroidApp) {
					const ka = this.nativeKa();
					if (ka && ka.setMenuOpen) try { ka.setMenuOpen(false); } catch (e) {}
					if (ka && ka.setMenuGuard) try { ka.setMenuGuard(false); } catch (e) {}
					this._setNoImeMode(false);
					// 离页兜底：收起键盘 + DOM 失焦，避免残留焦点/IME 导致下次进入会话自动弹键盘
					uni.hideKeyboard();
					this._jsRun("(function(){var ta=document.querySelector('textarea');if(!ta)return;ta.blur();})()");
				}
				// #endif
				this.$emit('keyboard-height-change', 0);
			},
		},
		methods: {
		// 键盘由系统自动顶起（adjust-position 默认 true），与键盘动画同步，避免手动
		// padding 在键盘收起时“先留空、后骤降”的卡顿。emoji / plus 面板为 fixed 定位，
		// 打开前先收起键盘，确保面板落在键盘之上、不被遮挡。
		onFocus(e) {
			this.panel = '';
			this.textInputFocused = true;
			// 清除选区控制变量 — 原生接管选区
			this.selCtrlStart = -1;
			this.selCtrlEnd = -1;
			// 关键：同步光标位置 — 用户可能通过点击/拖手柄移动了光标（不触发 @input），
			// onFocus 事件的 detail.cursor 能拿到 Chromium 当前真实光标位置
			try {
				const d = (e && e.detail) || {};
				if (typeof d.cursor === 'number') {
					this.selStart = d.cursor;
					this.selEnd = d.cursor;
					_cim('[CIM] focus sync cursor=' + d.cursor);
				} else {
					_cim('[CIM] focus no cursor, detail keys=' + Object.keys(d));
				}
			} catch (err) { _cim('[CIM] focus cursor err: ' + err); }
			// 用户主动聚焦时清零，让后续 onKeyboardHeightChange 回调用真实高度重新计算。
			// iOS 不清零：其键盘高度由 plus.globalEvent 原生通知提供，且过渡期 focus 会被
			// 重复触发，清零会让父组件消息区在 0 与真实高度间反复跳动（视觉抖动）。
			if (this.isAndroidApp) this.keyboardHeight = 0;
			this.$emit('focus');
			this.focusTs = Date.now(); // 记录聚焦时间，供 measureWidth 的“宽度突变保护”判断
			// 不再重置为单行基线：App 切后台再回来会重新触发 focus，若强制设回单行会导致
			// 多行文本被压缩成一行。改为保留当前 inputHeightPx，并通过 measureWidth 链式重测
			// 高度；若当前高度为 0 再回落到单行基线。
			if (!this.inputHeightPx) this.inputHeightPx = this.lineHpx || uni.upx2px(40);
			// 聚焦时布局已稳定，重新实测宽度，修正挂载初期量到的错误宽度
			this.$nextTick(() => this.measureWidth());
			// 聚焦后键盘弹起（adjustResize 改变可视区域）会使宽/高量测不稳（小米9 聚焦后文字不居中、
			// 高度异常）；延迟到键盘动画结束后再重测两次宽度（会链式重测高度）。
			clearTimeout(this.focusReMeasureTimer);
			this.focusReMeasureTimer = setTimeout(() => {
				if (!this.voiceMode) this.measureWidth();
			}, 250);
			clearTimeout(this.focusReMeasure2);
			this.focusReMeasure2 = setTimeout(() => {
				if (!this.voiceMode) this.measureWidth();
			}, 600);
			// 键盘弹起改变可视区域 → 输入框矩形变化，同步给原生长按拦截
			this.scheduleInputRectSync();
			// 注：文字垂直居中已改用 margin-top 方案（CSS），不依赖原生 EditText 的 padding，
			// 无需再触发原生重排，这里不再做高度抖动。
		},
		onBlur() {
			// #ifdef APP-PLUS
			if (this.isAndroidApp) {
				let ae = '';
				try {
					// app-plus 逻辑层运行在独立 v8 上下文，无 document（渲染层才有时可用）
					if (typeof document !== 'undefined' && document.activeElement) {
						const d = document.activeElement;
						ae = d.tagName + (d.id ? '#' + d.id : '');
					} else {
						ae = 'no-doc';
					}
				} catch (e) { ae = 'n/a'; }
				_cim('[CIM] blur, menu=' + this.showSelMenu
					+ ', lp=' + (Date.now() - (this._lastLongpressAt || 0))
					+ ', act=' + (Date.now() - (this._menuActionAt || 0))
					+ ', activeElement=' + ae);
			}
			// #endif
			// iOS 策略：@blur 大多是**过渡噪声**（键盘弹起/收起动画、焦点重建、双击选词），
			// 不能据此清零状态——置 textInputFocused=false 会经 :focus 受控属性真的把键盘
			// 收起，紧接着 Chromium 又聚焦 → 键盘“收起又弹起”抖动。故状态只由两个确定信号
			// 驱动：①父组件/用户显式调用 blur()；②键盘高度确认归零（see onKeyboardHeightChange）。
			// 例外：以下两类 blur 在 iOS 上是**真失焦**（系统会真收键盘），必须立即 refocus
			// 把键盘保持住，只保持状态不操作 DOM 会让键盘收掉：
			//   ① 点“发送”按钮抢焦（_sendingAt）——发送后要继续打字，键盘不能收；
			//   ② 输入中由原生重排/删字引发的失焦（键盘在 + 刚改过文本）。
			if (!this.isAndroidApp) {
				// 仅当此刻键盘确实在（或输入框处于聚焦态）才保活——否则（收起态点发送）refocus
				// 会把本不该弹的键盘顶起来。
				const _iosKbdUp = this.keyboardHeight > 0 || this.textInputFocused;
				const _iosHold = _iosKbdUp && ((this._sendingAt && Date.now() - this._sendingAt < 800)
					|| (this.keyboardHeight > 0 && this.lastTextChangeAt && Date.now() - this.lastTextChangeAt < 600));
				if (_iosHold) {
					_cim('[CIM] ios blur while typing/sending → refocus to hold kbd'
						+ ' (sendAge=' + (this._sendingAt ? Date.now() - this._sendingAt : -1)
						+ ', textAge=' + (this.lastTextChangeAt ? Date.now() - this.lastTextChangeAt : -1) + ')');
					// #ifdef APP-PLUS
					try { this._jsRun("(function(){var ta=document.querySelector('textarea');if(ta&&document.activeElement!==ta){ta.focus();}return '';})()"); } catch (e) {}
					// #endif
					return;
				}
				_cim('[CIM] ios blur event ignored (state driven by explicit blur()/kbd h=0)');
				return;
			}
			// 关菜单（点空白）后的清理窗口：期间的 blur/hide 是关菜单的噪声，一律忽略——
			// 若按保护窗口 refocus，会真实弹起键盘再被收起 → 键盘反复收弹抖动。
			if (this._maskClearUntil && Date.now() < this._maskClearUntil) {
				_cim('[CIM] blur ignored during mask-close window');
				return;
			}
			// 显式收键盘（父组件/用户点消息区调用 blur()）之后紧接着的 blur：必须正常收尾，
			// 不能被下面的保护窗口 refocus 又把键盘弹回来（否则“点空白收键盘”收不掉/抖动）。
			if (this._explicitBlurAt && Date.now() - this._explicitBlurAt < 800) {
				_cim('[CIM] blur right after explicit blur() → normal close (no keepalive)');
				this.textInputFocused = false;
				this.keyboardHeight = 0;
				if (this.isAndroidApp) this.closeSelMenu();
				this.$emit('blur');
				this.$emit('keyboard-height-change', 0);
				return;
			}
			// 长按/菜单操作保护窗口：blur 已在 Chromium 原生层发生，IME 关闭动画已启动。
			// 同步 refocus 让 Chromium 走 blur→focus 快速振荡（IME 可能来不及完整关闭）。
			// 直接调原生 ref 的 focus()，绕过 this.focus() 的 :focus toggle（会再造新 blur）。
			// 仅当菜单由“键盘已开”状态弹出（_kbdWasOpen）才保活 refocus；键盘收起时长按/
			// 菜单操作触发的 blur 放行，避免把键盘重新顶出来（对齐微信）。注意 _kbdWasOpen
			// 是长按按下瞬间快照——收起态长按后键盘已弹起（focused/kbdH>0）也应保活，否则
			// 菜单操作中途的 blur 会把键盘收掉、操作中断。
			// _pendingMenuShow/_menuWaitKbd：收起态长按菜单正在“等键盘弹起再显示”阶段，
			// 此时 focused/kbdH 可能尚未反映键盘已被选区链路拉起，若按纯收起态放行，过渡期
			// 的一次 Chromium blur 会把菜单流程杀成 close → 菜单“消失又出现”。该阶段 blur
			// 是选区拉键盘的副产物，须保活不关。
			if ((this._kbdWasOpen !== false || this.textInputFocused || this.keyboardHeight > 0
				|| this._pendingMenuShow || this._menuWaitKbd)
				&& (this.showSelMenu
				|| (this._lastLongpressAt && Date.now() - this._lastLongpressAt < 800)
				|| (this._menuActionAt && Date.now() - this._menuActionAt < 800)
				// 输入中（刚改过文本，例如删字减行引发的原生重排 blur）与发送瞬间（点“发送”
				// 按钮抢焦产生的 blur）都属过渡性失焦，保活 refocus，避免键盘被收/收后再弹。
				// 注：这是兜底——点“发送”按钮的主修复是在按下瞬间开启的原生焦点守卫
				//（setMenuGuard，见 onSendTouchStart），从源头不让焦点离开 IME editor。
				|| (this.keyboardHeight > 0
					&& this.lastTextChangeAt && Date.now() - this.lastTextChangeAt < 600)
				|| (this._sendingAt && Date.now() - this._sendingAt < 800)
				// 点击输入框后的键盘弹起过渡期：Chromium 会先 blur 再 focus（焦点重建），
				// 这不是“用户收起键盘”，须保活，否则状态被清零 → 键盘收了又弹、抖动多次
				//（Android/iOS 均如此，日志实测）。
				|| (this._tapAt && Date.now() - this._tapAt < 600))) {
				_cim('[CIM] blur → PROTECTED keepalive, sendAge=' + (this._sendingAt ? Date.now() - this._sendingAt : -1)
					+ ', textAge=' + (this.lastTextChangeAt ? Date.now() - this.lastTextChangeAt : -1));
				// 点击输入框后的“焦点重建过渡”：Chromium 会先 blur 再 focus（IME 弹起动画期间）。
				// 此时只保持状态不清零、**不做任何 DOM 操作**——若再 refocus 会与其聚焦流程
				// 互相打架，导致键盘收起/弹起抖动多次。键盘若真没弹起，由 _tapFocusTimer 兜底。
				if (this._tapAt && Date.now() - this._tapAt < 600) {
					// 点击输入框后的“焦点重建过渡”：只保持状态不清零、不 refocus——
					// refocus 会与 Chromium 的聚焦流程互相打架，导致键盘收起/弹起抖动。
					// （iOS 已在上方 onBlur 入口直接忽略 @blur，不会走到这里。）
					_cim('[CIM] blur during tap transition → keep state, no refocus');
					return;
				}
				// 用户正在点菜单遮罩空白（关菜单/收键盘）：blur 是关菜单的前奏，绝不 refocus，
				// 否则键盘会被弹起、随后又被 onMenuMaskClose 收起 → “收菜单时键盘弹一下”。
				if (this._maskTouchAt && Date.now() - this._maskTouchAt < 500) {
					_cim('[CIM] blur during mask touch → no refocus (menu closing)');
					return;
				}
				// #ifdef APP-PLUS
				// 直接操作渲染层 DOM 聚焦：uni 的 $refs.textInput.focus() 在 app-vue 下无效果
				//（实测点击发送后保活分支执行了，键盘虽被 hide-hook 保住，WebView 却仍失焦）。
				try { this._jsRun("(function(){var ta=document.querySelector('textarea');if(ta){ta.focus();}return '';})()"); } catch(e) {}
				// #endif
				return;
			}
			_cim('[CIM] blur → NOT protected → set textInputFocused=false / kbdH=0');
			// 键盘收起（用户切走/收起键盘/退回会话列表）→ 立刻清零 paddingBottom，
			// 避免 chat 页被缓存后下一次 onShow 时残留 paddingBottom 把输入栏顶上去。
			this.textInputFocused = false;
			this.keyboardHeight = 0;
			if (this.isAndroidApp) this.closeSelMenu(); // 自定义菜单为 Android 专属，iOS 无需其收尾
			this.$emit('blur'); // 通知父组件同步聚焦状态（用于“滚动消息区释放焦点”判断）
			this.$emit('keyboard-height-change', 0);
		},
		// 对外暴露：收起键盘并释放输入框焦点（父组件在用户滚动/触摸消息区时调用，
		// 避免焦点残留导致键盘不收起、再次聚焦时最新消息无法滚出）。
		// 用 textarea 的 focus 属性置 false 真正失焦：APP 端原生 blur() 不可靠，光标可能残留。
		blur() {
			_cim('[CIM] blur() called | ' + (function(){ try { return new Error().stack.split('\n').slice(2, 4).map(s => s.trim().slice(0, 60)).join(' | '); } catch (e) { return ''; } })());
			// 标记“用户/父组件显式收键盘”：紧随其后的 onBlur 必须走正常收尾，不能被保护窗口
			// refocus 又把键盘弹回来（例如点消息区收键盘时，若 600ms 内刚点过输入框，
			// tap-transition 的 iOS refocus 会把键盘弹回 → 表现为“点空白收不掉/抖动”）。
			this._explicitBlurAt = Date.now();
			// 用户/父组件主动收键盘：解除发送期间的键盘保活（setMenuOpen/守卫），避免被
			// 保活窗口阻碍收键盘
			clearTimeout(this._sendGuardTimer);
			this._sendGuardTimer = null;
			this._releaseSendKeep();
			this.textInputFocused = false;
			if (this.$refs.textInput && this.$refs.textInput.blur) this.$refs.textInput.blur();
			// #ifdef APP-PLUS
			// iOS：uni 的 blur() 常不真正 blur WebView 内的 textarea（DOM 仍聚焦）→
			// uni.hideKeyboard() 隐藏键盘后，系统会立刻因输入框仍聚焦而自动弹回，
			// 表现为“点空白收键盘后又自动弹起/抖动”。这里补一次渲染层 DOM blur 真正释放焦点。
			if (!this.isAndroidApp) {
				try { this._jsRun("(function(){var ta=document.querySelector('textarea');if(ta&&document.activeElement===ta){ta.blur();}return '';})()"); } catch (e) {}
			}
			// #endif
			uni.hideKeyboard();
			// 部分平台 hideKeyboard/原生 blur 不触发 onBlur 或键盘高度归零事件，
			// 主动归零并通知父组件，避免 msg-area 残留键盘高度的底部留白（键盘收起后消息不顶起）。
			this.keyboardHeight = 0;
			this.$emit('blur');
			this.$emit('keyboard-height-change', 0);
		},
		// focus(force)：受控 :focus 已为 true 时直接赋值不会触发原生聚焦（属性未变化），
		// 键盘被系统意外收起/状态陈旧时需 force：先 false 再 nextTick true 强制跳变，
		// 原生才会重新拉起键盘（普通调用场景键盘已开，不走跳变，无闪烁）。
		focus(force) {
			// force 防抖：force 跳变 = 完整的 blur+refocus（IME 重启动画）。多次连发时
			// 每次跳变又触发新的 kbd=0 → 再 force，形成"收起↔弹起"三连震荡（实测 100ms
			// 内重启 3 次，比单次收放更糟）。300ms 内只放行第一次。
			// 但菜单期间禁用防抖：Chromium blur 收 IME 是原生副作用，必须立即 force 拉回，
			// 防抖反而让键盘多闪 300ms。
			if (force && !this.showSelMenu) {
				const now = Date.now();
				if (now - (this._lastForceFocusAt || 0) < 300) {
					// #ifdef APP-PLUS
					if (this.isAndroidApp) _cim('[CIM] focus(force) debounced');
					// #endif
					return;
				}
				this._lastForceFocusAt = now;
			}
			// #ifdef APP-PLUS
			if (force && this.isAndroidApp) _cim('[CIM] focus(force)');
			// #endif
			if (force) {
				// force = 强制重建 IME 会话：收起态点击输入被 touchstart 预装的 noIme 吞掉
				// Chromium 的 startInput 后，DOM 虽已聚焦但键盘弹不起、打字无反应。必须
				// blur→refocus 跳变，让 Chromium 在 noIme 已撤销后重新 startInput 拉起键盘。
				this.textInputFocused = false;
				this.$nextTick(() => {
					this.textInputFocused = true;
					if (this.$refs.textInput && this.$refs.textInput.focus) this.$refs.textInput.focus();
				});
				return;
			}
			// 【关键】键盘已在且受控状态为聚焦时，不再重复调用原生 focus()：uni 上对已聚焦
			// 的 textarea 再次 focus 会触发 IME 重启（键盘“收起→再弹起”）。发送消息后走
			// sendText→focus() 保活，重复调用反而把键盘重启，这正是 Android/iOS 发送后
			// 键盘收弹的根因。仅当确实失焦或键盘已收起（kbdH=0）时才聚焦拉起。
			if (this.textInputFocused && this.keyboardHeight > 0) return;
			this.textInputFocused = true;
			if (this.$refs.textInput && this.$refs.textInput.focus) this.$refs.textInput.focus();
		},
		// textarea 的 @keyboardheightchange 事件（App 端 Android/iOS 均可靠触发，替代不可靠的
		// 全局 uni.onKeyboardHeightChange——后者在 iOS 不生效、部分 Android 设备不回调，导致
		// keyboardHeight 恒为 0、paddingBottom 不生效，输入框被键盘遮挡）。
		// 收到事件即把输入栏顶到键盘之上；收起（height=0）时归零。
		// 兼容两种事件结构：textarea 事件为 { detail: { height } }，全局监听回调为 { height }。
		// iOS（adjustNothing，视口不收缩）与 H5 键盘不顶起 WebView，输入栏（fixed bottom:0）
		// 被键盘盖住，需手动 paddingBottom 跟随键盘高度；Android（adjustResize）系统收缩视口、
		// 输入栏自动被放到键盘顶部，再叠加手动 padding 就是“双重抬高”，故 Android 不 padding。
		// 键盘弹起瞬间的系统层黑缝由全局窗口背景色覆盖。
		onKeyboardHeightChange(e) {
			const d = (e && e.detail) || e || {};
			let h = d.height || 0;
			// #ifdef APP-PLUS
			if (this.isAndroidApp) _cim('[CIM] kbd h=' + h + ', menu=' + this.showSelMenu);
			// #endif
			// 键盘高度变化 = 视口变化 = 输入框矩形变化，同步给原生长按拦截（延迟到布局稳定）
			this.scheduleInputRectSync();
			// iOS：已由 plus.globalEvent 原生键盘通知提供原始键盘高度，忽略 uni 事件的覆盖
			//（uni 返回值同样含安全区，且原生更精确）。
			// #ifdef APP-PLUS
			if (this.isIOS && !d.native && this.nativeKbdH !== undefined) {
				return;
			}
			// 键盘高度（原生/uni 均从屏幕底算起）包含底部安全区高度，而输入栏 bottom:0 也在
			// 屏幕底，不减会把输入栏顶到键盘上方多出安全区高度的空隙。
			if (this.isIOS && h > 0 && this.safeBottom) {
				h = Math.max(0, h - this.safeBottom);
			}
			// #endif
			if (h === 0) {
				// 发送保活期间（setMenuOpen 的 IME hide 拦截中）Chromium 会因点击发送按钮误发
				// h=0，但键盘实际被拦下并未收起。此时必须忽略，保持 keyboardHeight 旧值：
				// 否则状态不一致会让后续双击被判定成“收起态”，键盘来回弹起收起两次。
				if (this._sendKeepUntil && Date.now() < this._sendKeepUntil) {
					_cim('[CIM] ignore kbd h=0 during send keep');
					return;
				}
				// 键盘收起事件。菜单期间 Chromium 选区/操作会误发 h=0（键盘实际被 IME 保活
				// 没收起）——若直接置 keyboardHeight=0，消息区会“先落下又起来”。统一走 dismiss
				// 判定：250ms 内恢复(h>0)则取消；菜单操作进行中(_inMenuOp)也不处理；
				// 确认真收起才关菜单并把 keyboardHeight 归零。
				this._kbdRevived = false;
				if (this.showSelMenu) {
					if (this._kbdDismissTimer) clearTimeout(this._kbdDismissTimer);
					this._kbdDismissTimer = setTimeout(() => {
						this._kbdDismissTimer = null;
						// 菜单操作进行中（点了复制/粘贴等）不因键盘短暂 h=0 自动关菜单/解除保活，
						// 否则操作被中断、键盘失去保活后“收→弹”闪。
						const _inMenuOp = this._menuActionAt && Date.now() - this._menuActionAt < 1000;
						if (this.showSelMenu && !this._kbdRevived && !_inMenuOp) {
							_cim('[CIM] kbd truly dismissed → close menu');
							this.closeSelMenu();
							this.textInputFocused = false;
							// 收起态：清掉遗留选区（对齐微信：收起后无选区、无可见光标）
							this.selStart = -1;
							this.selEnd = -1;
							this.selCtrlStart = -1;
							this.selCtrlEnd = -1;
							this.keyboardHeight = 0;
							this.$emit('keyboard-height-change', 0);
						}
					}, 250);
					return; // 不在此更新 keyboardHeight，让 IME 保活期间保持旧值
				}
				// 通用去抖：键盘弹起/收起动画期间 Chromium 会短时误报 h=0（紧接着又报 h>0），
				// 直接置零会让父组件重排消息区（视觉抖动），且状态清零后 onBlur/tap 判定错乱。
				// 延迟 150ms 确认：期间若恢复 h>0 则取消，不改变 keyboardHeight。
				clearTimeout(this._kbdZeroTimer);
				this._kbdZeroTimer = setTimeout(() => {
					this._kbdZeroTimer = null;
					if (this.keyboardHeight !== 0) {
						this.keyboardHeight = 0;
						// iOS：键盘确实收起 → 同步失焦状态并通知父组件（iOS 忽略 @blur，
						// 失焦以“键盘高度归零”为准，保证父组件 inputFocused 不残留）
						if (!this.isAndroidApp) {
							this.textInputFocused = false;
							this.$emit('blur');
						}
						this.$emit('keyboard-height-change', 0);
					}
				}, 150);
				return;
			}
			// 键盘恢复（IME 保活成功/重新弹起）：标记已恢复，取消“用户收键盘”关菜单判断
			this._kbdRevived = true;
			this._tapHadKbd = true; // 本次点击期间键盘确实弹起过（供 _tapFocusTimer 判定是否需兜底）
			clearTimeout(this._kbdZeroTimer); this._kbdZeroTimer = null; // 键盘恢复：取消失效的归零确认
			if (this._pendingMenuShow && !this.showSelMenu) {
				// 收起态长按：键盘已弹起，尽量“键盘升起结束马上出菜单”——等待 120ms（键盘动画
				// 余量）即取最新锚点显示；动画未尽的余量位移由菜单的 left/top transition 平滑，
				// 不再等满 260ms（那会带来明显迟滞）。
				this._pendingMenuShow = false;
				if (this._menuWaitTimer) { clearTimeout(this._menuWaitTimer); this._menuWaitTimer = null; }
				clearTimeout(this._menuFollowTimer);
				this._menuFollowTimer = setTimeout(() => this._repositionMenu(true), 120);
			} else if (this.showSelMenu) {
				// 菜单跟随：键盘弹起动画稳定后把已开菜单重定位到新的输入框顶部
				clearTimeout(this._menuFollowTimer);
				this._menuFollowTimer = setTimeout(() => this._repositionMenu(), 260);
			}
			// 上报实际键盘高度：iOS/H5（manualPad）用于输入栏手动 padding 与父组件 msg-area
			// 底部留白；Android（adjustResize）父组件用其压缩 pageHeight，使消息停在输入栏上方。
			if (this._kbdDismissTimer) { clearTimeout(this._kbdDismissTimer); this._kbdDismissTimer = null; }
			if (h !== this.keyboardHeight) {
				this.keyboardHeight = h;
				this.$emit('keyboard-height-change', h);
			}
		},
		// 实测文本框内容宽度（用于让镜像同宽）。textarea 是原生组件，ref 拿不到其 DOM，
		// 故用 createSelectorQuery 选取（H5/App 通用），测得后再测高度。
		// 每次输入都会重新测宽：H5 挂载初期可能量到错误（过窄）宽度，镜像过窄会把
		// 单行文本误判成两行，导致输入框偏高且删字不回缩。
		measureWidth() {
			if (this.voiceMode) return;
			uni.createSelectorQuery().in(this).select('.text-input').boundingClientRect((r) => {
				const w = r && r.width;
				if (!w) return; // 布局未就绪：本次不链式测高，避免与 measureHeight 互相调用空转
				// 宽度突变保护：聚焦/键盘弹起瞬间布局抖动可能量到异常窄的宽度，
				// 镜像同窄会把单行文本折成两行，导致输入框偏高、文字贴顶（小米9 现象）。
				// 聚焦后 1.5s 内若测得宽度显著小于上次（<60%），忽略本次测量，保留正常宽度。
				const reject = !!(this.inputWidthPx && w < this.inputWidthPx * 0.6 && this.focusTs && Date.now() - this.focusTs < 1500);
				if (reject) return;
				if (w !== this.inputWidthPx) this.inputWidthPx = w;
				// 等镜像按新宽度重渲染后再测高度，否则量到的是旧宽度下的高度
				this.$nextTick(() => this.measureHeight());
			}).exec();
		},
		// 实测高度：全端统一用隐藏镜像（.input-mirror）实测内容高度（即 APP 方式）。
		// 镜像与文本框同字体/行高/内边距，宽度由 :style 同步为实测宽度，换行行为一致；
		// 结果即真实内容高度，随输入增高、删字回缩，不受原生 textarea 的 scrollHeight/
		// rows/滚动条/ref 取值等干扰，H5 与 App 行为一致。
		measureHeight() {
			if (this.voiceMode) return;
			if (!this.inputWidthPx) { this.measureWidth(); return; }
			// 空态直接回落单行（高度 = 原生行高，文字/占位符恰好填满），
			// 避免镜像/换行规则误差把输入栏撑高
			if (!this.text) {
				this.inputHeightPx = this.lineHpx || uni.upx2px(40);
				this.measureInputHeight();
				return;
			}
			uni.createSelectorQuery().in(this).select('.input-mirror').boundingClientRect((r) => {
				if (!r) { this.measureInputHeight(); return; }
				this.lastMeasureAt = Date.now(); // 镜像已按当前文本量出高度，后续 linechange 不再覆盖
				const lineH = uni.upx2px(40);            // CSS 行高（镜像测量用，用于推算行数）
				const nativeLineH = this.lineHpx || lineH; // 原生行高（linechange 实测，初始 CSS 行高）
				const maxPx = uni.upx2px(200) - uni.upx2px(40); // 总高上限 200rpx - wrap 上下 padding 40rpx
				// 非聚焦/含换行符：按“行数×原生行高”精确计算——textarea 高度 = 文字行高×行数，
				// 文字恰好填满内容区（EditText 文字顶部对齐 = 填满），垂直空间由外层 view padding 提供。
				let h = r.height || 0;
				if (!h) { this.measureInputHeight(); return; }
				// 容差 +2px：镜像的 CSS 渲染与原生 textarea 有微小字体/宽度差异，一行文字在
				// 镜像里可能被量成略高于一行（接近两行）——提高两行判定阈值，避免“满一行未折行
				// 就提前换出空行”的误判。
				let lines = Math.max(1, Math.round((h + 2) / lineH));
				// 聚焦窗口期单行保护：聚焦/键盘弹起瞬间布局抖动，镜像可能把“无换行符”的短文本
				// 误测成两行高度（镜像偏高 → 输入框偏高、单行文字贴顶，小米9 现象）。
				// 仅当当前内容实际只有一行时才保护；多行文本重新 focus 不应被压回单行。
				const justFocused = this.focusTs && Date.now() - this.focusTs < 1500;
				if (justFocused && this.text && lines <= 1 && !this.text.includes('\n')) {
					this.inputHeightPx = nativeLineH;
					this.measureInputHeight();
					return;
				}
				h = lines * nativeLineH;
				if (h < nativeLineH) h = nativeLineH;
				if (maxPx && h > maxPx) h = maxPx;
				this.inputHeightPx = h;
				this.measureInputHeight();
				}).exec();
			},
				// 测量输入栏（含引用条）的可见高度，同步给父组件做 msg-area 的底部留白，
				// 避免 fixed 定位后消息列表被输入栏遮挡。
				measureInputHeight() {
				this.$nextTick(() => {
				const q = uni.createSelectorQuery().in(this);
				q.select('.chat-input').boundingClientRect((r) => {
					if (r && r.height) this.$emit('height-change', r.height);
				});
				q.exec();
				});
				},
				toggleVoice() { this.voiceMode = !this.voiceMode; this.panel = ''; },
		toggleEmoji() {
			if (this.panel === 'emoji') {
				// 收起表情面板并调起键盘，图标同步切回表情
				this.panel = '';
				this.voiceMode = false;
				this.$nextTick(() => { this.focus(); });
			} else {
				this.blur();
				this.panel = 'emoji';
				this.voiceMode = false;
			}
		},
		togglePlus() {
			this.blur();
			this.panel = this.panel === 'plus' ? '' : 'plus';
			this.voiceMode = false;
		},
		// 发送按钮按下即记录“发送窗口”（早于可能的 blur 与 @tap）：点发送按钮若有 blur 产生，
		// onBlur 可据此保活（Android），避免键盘被收后又要 focus() 拉起（收→弹）。
		onSendTouchStart() {
			this._sendingAt = Date.now();
			_cim('[CIM] send touchstart -> keep IME (setMenuOpen true)');
			// 点“发送”按钮（WebView 内的非编辑元素）会让系统收起软键盘，失焦发生在**按下
			// 瞬间**（实测 tap 前 ~90ms），发送后再补救来不及；焦点守卫（setMenuGuard）在
			// app-vue 下也找不到原生 IME editor 而失效（blur 照旧）。
			// 这里复用“菜单期间键盘不闪”的机制：setMenuOpen(true) 安装 IME hide 拦截
			//（hideSoftInput 被拦）+ 焦点守卫 → 键盘不被收起。700ms 后自动解除。
			const ka = this.nativeKa();
			if (ka) {
				if (ka.setMenuOpen) try { ka.setMenuOpen(true); } catch (e) {}
				if (ka.setMenuGuard) try { ka.setMenuGuard(true); } catch (e) {}
			}
			// 保活有效期：期间 Chromium 因按钮点击误发的 kbd h=0 一律忽略（键盘实际被拦未收起），
			// 否则 keyboardHeight 被清零 → 状态不一致 → 后续双击被判成“收起态”而键盘来回弹。
			// 仅 Android：iOS 无 hide-hook，键盘若真收起必须如实更新状态。
			if (this.isAndroidApp) this._sendKeepUntil = Date.now() + 700;
			clearTimeout(this._sendGuardTimer);
			this._sendGuardTimer = setTimeout(() => {
				this._sendGuardTimer = null;
				this._releaseSendKeep();
			}, 700);
		},
		// 解除发送期间的键盘保活（setMenuOpen/焦点守卫）：用户主动收键盘或保活窗口到期时调用。
		// 顺序与 forceCleanup 一致：先 setMenuOpen(false) 置 sMenuKeepActive=false，再解守卫。
		_releaseSendKeep() {
			this._sendKeepUntil = 0;
			// #ifdef APP-PLUS
			const ka = this.nativeKa();
			if (ka) {
				if (ka.setMenuOpen) try { ka.setMenuOpen(false); } catch (e) {}
				if (ka.setMenuGuard) try { ka.setMenuGuard(false); } catch (e) {}
			}
			// #endif
		},
		// 让 WebView DOM 按钮“按下不夺焦点”（幂等）：复用 im-context-menu 已验证的手法——
		// capture 阶段 preventDefault touchstart/touchend，阻断焦点转移与鼠标事件合成；
		// uni 的 @tap 基于 touchend 判定，仍正常触发。
		_guardNoFocus(refObj) {
			// #ifdef APP-PLUS
			const el = refObj && (refObj.$el || refObj);
			if (el && el.addEventListener && !el.__noFocusGuard) {
				el.__noFocusGuard = true;
				el.addEventListener('touchstart', (e) => e.preventDefault(), true);
				el.addEventListener('touchend', (e) => e.preventDefault(), true);
				el.addEventListener('mousedown', (e) => e.preventDefault(), true);
			}
			// #endif
		},
		sendText() {
			const closedPanel = this.panel;
			const t = this.text.trim();
			if (!t) return;
			// 发送窗口：点“发送”按钮（WebView DOM）时 Chromium 可能抢走 textarea 焦点产生
			// 一次 blur。记录时间戳，供 onBlur 在这段时间内保活（不置失焦），避免键盘
			// “收起→再弹起”（配合发送按钮的 _guardNoFocus 按下不夺焦点为双保险）。
			this._sendingAt = Date.now();
			// 输入框展示 @昵称，但服务端按 @user_id 解析（WS 正则 @([\w][\w.-]*) 只匹配 ASCII），
			// 故发送前把 @昵称/@所有人 还原为 @user_id/@all 的 wire 内容，并据此反查 @ 列表。
			let wire = t;
			if (this.isGroup && this.members && this.members.length) {
				const nickMap = {};
				this.members.forEach((mi) => { if (mi.nickname && !nickMap[mi.nickname]) nickMap[mi.nickname] = mi.user_id; });
				// 长昵称优先替换，避免短昵称前缀被提前命中
				Object.keys(nickMap).sort((a, b) => b.length - a.length).forEach((nick) => {
					const re = new RegExp('@' + escapeReg(nick) + '(?=\\s|$|[，。！？,.!?])', 'g');
					wire = wire.replace(re, '@' + nickMap[nick]);
				});
				wire = wire.replace(/@所有人/g, '@all').replace(/@all/gi, '@all');
			}
			// 从 wire 内容按服务端正则反查 @ 列表（@user_id / @all）
			let atUsers = [];
			if (this.isGroup) {
				const atRe = /@([\w][\w.-]*)/g;
				let mm;
				const set = new Set();
				while ((mm = atRe.exec(wire)) !== null) {
					const token = mm[1];
					if (/^all$/i.test(token)) set.add('all'); // @all / @All / @ALL → 全体成员
					else set.add(token); // 其余视为 user_id
				}
				atUsers = Array.from(set);
			}
			this.$emit('send-text', { text: wire, atUsers });
			this.text = '';
			this.closeAt();
			// 发送后收起 emoji / plus 面板
			this.panel = '';
			// 文本置空后 watch(text) 会重新实测高度，自动回落到单行
			if (closedPanel) {
				// 表情/更多面板：发送后确保键盘不弹出，避免“弹窗收起后又顶起键盘”的延迟感
				this.blur();
			} else {
				// 文本模式：保持键盘常驻（类微信）。注意【不能】无条件 focus()——键盘仍在时
				// 重复 focus 会重启 IME（键盘收起-再弹起）。仅当确实失焦/键盘已收起时才拉起。
				this.$nextTick(() => {
					if (this.voiceMode || this.showSelMenu) return;
					if (this.textInputFocused && this.keyboardHeight > 0) {
						// 键盘已被保活（未收起），但 WebView 里的 textarea 已因点击按钮失焦：
						// 必须【直接操作渲染层 DOM】重新聚焦，否则打字进不去。uni 的
						// $refs.textInput.focus() 在 app-vue 下无效果（实测发送后仍打不了字）。
						try { this._jsRun("(function(){var ta=document.querySelector('textarea');if(ta){ta.focus();}return '';})()"); } catch (e) {}
						return;
					}
					this.focus();
				});
			}
		},
		// 撤回后重新编辑：把原文（展示态 @昵称/@所有人）填回输入框并聚焦。
		// _restoring 期间屏蔽 '@' 检测，避免恢复带 @ 文本时误弹出成员选择面板。
		restoreText(t) {
			this.voiceMode = false;
			this.panel = '';
			this._restoring = true;
			this.text = t || '';
			this.closeAt();
			this.$nextTick(() => {
				this.measureHeight();
				this._restoring = false;
				// App/小程序 textarea 稍延迟聚焦更稳，避免偶发不弹键盘
				setTimeout(() => { this.focus(); }, 50);
			});
		},
		// 文本变化：每次先重测宽度（镜像同宽）再测高度 + 检测 '@' 触发。
		// 输入 '@' 自动弹出成员选择，微信式。
		onTextChange() {
			if (!this.voiceMode) this.measureWidth();
			this.detectAt();
		},
		// 原生 textarea 行数变化：用原生上报的渲染高度兜底设置输入框高度，
		// 保证在 App 端删除多行文字时输入框能可靠回缩（mirror 测量偶有滞后），
		// 从而让语音/表情/发送等按钮始终随输入框垂直居中。
		onLineChange(e) {
			// #ifdef H5
			// H5 高度统一由镜像测量驱动，linechange 上报的高度会覆盖正确值，故忽略
			return;
			// #endif
			// 行数变化 = 输入框高度变化 = 矩形变化，同步给原生长按拦截
			this.scheduleInputRectSync();
			// 仅当镜像测量尚未跟上本次文本变化时，用原生上报高度兜底（防删字不回缩）；
			// 若镜像已按新文本量出高度则忽略原生值，避免其覆盖正确结果（如“输3行只显2行”）。
			if (this.lastMeasureAt >= this.lastTextChangeAt) return;
			const d = (e && e.detail) || e || {};
			const h = d.height || 0;
			if (!h || this.voiceMode) return;
			// 记录原生行高（linechange 实测），供 height = 行数×原生行高精确填满文字
			if (d.lineHeight && d.lineHeight > 0) this.lineHpx = d.lineHeight;
			// 原生 lineCount 是最准的行数：height = lineCount × 原生行高（避免镜像
			// 的字体/宽度差异导致“一行文字误判两行、提前换出空行”）
			if (d.lineCount && d.lineCount > 0 && this.lineHpx) {
				const maxPx = uni.upx2px(200) - uni.upx2px(40);
				let lh = d.lineCount * this.lineHpx;
				if (maxPx && lh > maxPx) lh = maxPx;
				this.inputHeightPx = lh;
				this.measureInputHeight();
				return;
			}
			// 原生上报的渲染高度即内容行高（padding 0）；textarea 高度 = 内容高，
			// 文字恰好填满，垂直空间由外层 view 的 padding 提供。
			// 内容高上限 = 总高上限 200rpx - wrap 上下 padding 40rpx
			const maxPx = uni.upx2px(200) - uni.upx2px(40);
			let height = h;
			if (maxPx && height > maxPx) height = maxPx;
			this.inputHeightPx = height;
			this.measureInputHeight();
		},
		// 检测文本中的 '@'：若光标前存在未闭合（未遇空格）的 '@'，弹出成员面板并按其后文字过滤
		detectAt() {
			if (this._restoring) return; // 撤回回填期间不触发 @ 面板
			if (!this.isGroup || !this.members || !this.members.length) return;
			const val = this.text;
			const lastAt = val.lastIndexOf('@');
			if (lastAt === -1) { this.closeAt(); return; }
			const after = val.slice(lastAt + 1);
			// '@' 之后遇到空格/换行视为已完成 @（不再弹出），避免正常文本中的 @ 误触
			if (/\s/.test(after)) { this.closeAt(); return; }
			this.atAnchor = lastAt;
			this.atQuery = after;
			this.showAtPanel = true;
		},
		closeAt() {
			this.showAtPanel = false;
			this.atAnchor = -1;
			this.atQuery = '';
		},
		// ===== 自定义长按菜单（仿微信，仅 Android App 端）=====
		// 输入事件：跟踪光标位置（官方 textarea 无 @selectionchange，用 input 的 cursor 近似）。
		// 输入即选区塌陷为光标（微信行为：编辑后菜单回退到"全选/粘贴"态）。
		onTextInput(e) {
			const d = (e && e.detail) || {};
			if (typeof d.cursor === 'number') {
				this.selStart = d.cursor;
				this.selEnd = d.cursor;
			}
		},
		// 按下输入框瞬间快照键盘状态：Chromium 会在按下（touch down）时抢焦拉起键盘，
		// 到长按判定（~350ms）时 textInputFocused 可能已被置真而失真——必须用按下瞬间判断。
		// 注意：这里【不再预装 noIme】。实测 touchstart 预装把 Chromium 的
		// startInputOrWindowGainedFocus（WebView 建立 IME/InputConnection 输入通道的关键）
		// 拦掉后，键盘虽能弹但提交的文本进不了 textarea（“打了字不显示”），且重建会话
		// 不可靠。故点击输入的弹键盘必须放行原生链路；收起态长按的键盘改由
		// onInputLongpress → openSelMenu 的收起态分支再处理。
		onInputTouchStart() {
			if (!this.isAndroidApp) return; // Android 专属：这些快照只服务自定义菜单流程
			// 纯按键盘高度判（不能加 !textInputFocused：光标/选区存在但键盘已收起时
			// textInputFocused 仍为 true，长按不该因此被当成“键盘开”）
			this._kbdClosedAtTouch = this.keyboardHeight === 0;
			if (this._kbdClosedAtTouch) {
				this._noImeAtTouch = true;
			}
		},
		// 长按输入框：菜单弹在输入框上方（微信行为：菜单总在输入框上方，不遮内容、
		// 不随键盘升降跳动），水平位置跟随长按点（clamp 在输入框范围内）。
		// 微信行为：长按不动键盘不收起、焦点保持；菜单项依当前选区/剪贴板状态动态显示。
		onInputLongpress(e) {
			if (!this.isAndroidApp || this.voiceMode) return;
			// #ifdef APP-PLUS
			_cim('[CIM] longpress');
			// #endif
			if (this.showSelMenu) return;
			this._lastLongpressAt = Date.now(); // 供 onInputTap 保护窗口判断
			// 键盘状态快照：以“按下瞬间”为准（键盘收起时长按：菜单期间不保活、不拉键盘，
			// 并压掉 Chromium 抢焦造成的键盘闪动；键盘开着时保持原逻辑）
			this._kbBeforeLongpress = this.keyboardHeight;
			this._kbdWasOpen = !(this._kbdClosedAtTouch || (this.keyboardHeight === 0 && !this.textInputFocused));
			_cim('[CIM] longpress: kbdClosedAtTouch=' + this._kbdClosedAtTouch
				+ ', kbdH=' + this.keyboardHeight + ', focused=' + this.textInputFocused
				+ ', kbdWasOpen=' + this._kbdWasOpen);
			// 长按点坐标（多来源兜底）
			let x = 0;
			const t = (e && e.touches && e.touches[0]) || (e && e.changedTouches && e.changedTouches[0]);
			if (t && typeof t.clientX === 'number') x = t.clientX;
			else if (e && typeof e.clientX === 'number') x = e.clientX;
			// 长按：无选区→弹全选/粘贴，有选区→弹剪切/复制/全选/粘贴
			this._openMenuWithSel(this.selStart, this.selEnd, false, x);
		},
		// 原生通知：
		// 1) "floating"：用户点击了光标圆点/选区手柄，或双击选词/拖手柄（系统浮动菜单
		//    被拦截，原生经 onWindowStartingActionMode(TYPE_FLOATING)/invalidate 回发）。
		// 2) "longpress"：原生 300ms 截胡长按后回发（uni @longpress 可能被 touchcancel
		//    吞掉，此为兜底）。
		onNativeInputMenu(data) {
			if (!this.isAndroidApp || this.voiceMode) return;
			// 原生回发格式："floating" 或 "floating|5,10"（带选区）或 "longpress"
			let type = data, selStart = -1, selEnd = -1;
			if (typeof data === 'string' && data.indexOf('|') > -1) {
				const [t, sel] = data.split('|');
				type = t;
				const [s, e] = sel.split(',').map(Number);
				selStart = s; selEnd = e;
			}
			if (type !== 'floating' && type !== 'longpress') return;
			_cim('[CIM] native ' + type + ' sel=' + selStart + '-' + selEnd);
			// 选区被原生接管：自增手势代币，使先前 tap 发起的塌缩定位回调（_jsRun 常超时
			// 300ms 才返回）失效，避免其把本次 floating/长按选区覆盖成点击点或 -1
			this.gestureEpoch++;
			// 菜单开着（拖选区手柄/选区变化 → Chromium invalidate 回发的 floating）：
			// 只同步选区刷新菜单项，不重复弹菜单（手柄抬手后刷新，对齐微信）
			if (this.showSelMenu) {
				if (type === 'floating' && selStart >= 0 && selEnd > selStart
					&& selEnd <= (this.text || '').length) {
					// 全选刚执行（点击“全选”瞬间正逢菜单点击的 blur/键盘收起过渡，Chromium 会
					// 把 DOM 选区还原成旧选区并回发陈旧 floating，如 3-5 覆盖 0-len）→ 全选态被
					// 冲掉、菜单又冒出“全选”。全选后 600ms 内仅接受“全文”范围的刷新，其余忽略。
					if (this._selAllTs && Date.now() - this._selAllTs < 600
						&& !(selStart === 0 && selEnd === (this.text || '').length)) {
						_cim('[CIM] refresh ignored (right after selectAll) sel=' + selStart + '-' + selEnd);
						return;
					}
					this.selStart = selStart;
					this.selEnd = selEnd;
					this._preMenuSel = { start: selStart, end: selEnd };
					_cim('[CIM] menu-open refresh sel=' + selStart + '-' + selEnd
						+ ', items=' + this.selMenuItems.map(i => i.key).join(','));
				}
				return;
			}
			if (type === 'longpress') {
				this._lastLongpressAt = Date.now();
				this._kbBeforeLongpress = this.keyboardHeight;
				this._kbdWasOpen = !(this._kbdClosedAtTouch || (this.keyboardHeight === 0 && !this.textInputFocused));
				this._openMenuWithSel(selStart, selEnd, false, 0);
				return;
			}
			// === floating 路径 ===
			const now = Date.now();
			// 菜单刚被主动关闭（点空白 onMenuMaskClose / 复制等操作完成）后 400ms 内，
			// Chromium 会补发一次带当前选区（含全选 0-N）的 floating。此时菜单已关、键盘
			// 已开始收起，若放行会被当成"收起态长按/手柄"重走 openSelMenu 的拉键盘流程
			//（点空白后键盘又弹回）。此窗口内一律忽略，无论带不带选区。
			if (type === 'floating' && this.lastMenuCloseAt && now - this.lastMenuCloseAt < 400) {
				_cim('[CIM] floating within 400ms after menu close, ignore');
				return;
			}
			// 防抖仅拦截“无选区”的重复 floating（防菜单乱弹）；带真实选区的 floating 是选区
			// 稳定后的更新（双击/拖动手柄），放行以免菜单停留在“无选区（全选/粘贴）”态缺剪切复制
			const _hasSel = selStart >= 0 && selEnd > selStart;
			if (!_hasSel && this._lastFloatingAt && now - this._lastFloatingAt < 400) return;
			this._lastFloatingAt = now;
			// 双击输入框（键盘收起/开启一致）：Chromium 选词后回发 floating。
			// 与长按统一——不再把“收起态双击”塌陷为光标，一律按真实选区弹菜单。
			this._dblStartClosed = false;
			this._lastLongpressAt = now;
			this._kbBeforeLongpress = this.keyboardHeight;
			this._openMenuWithSel(selStart, selEnd, true, 0);
		},
		// 以原生传来的选区为准打开菜单。
		// selStart/selEnd: 原生读的 WebView textarea 真实选区（-1 表示读取失败→回退跟踪值）
		// isFloating=true：floating 事件，折叠态需区分点正文（不弹）vs 点圆点（弹全选/粘贴）
		// isFloating=false：长按，无选区→弹全选/粘贴，有选区→弹剪切/复制/全选/粘贴
		_openMenuWithSel(selStart, selEnd, isFloating, x) {
			const len = (this.text || '').length;
			let s = selStart, e = selEnd;
			// 选区无效：原生没读到选区（如长按刚 fired、DOM 选区尚未生成）。【不要】把上次
			// 菜单遗留的 this.selStart/End 当作本次选区回退——那会造成“实际无选区却弹含
			// 剪切/复制的全菜单”（短按/无选区长按错弹）。只回退到光标位置（无选区 → 菜单为
			// 全选/粘贴），真实选词随后由带选区的 floating 刷新补上剪切/复制。
			if (s < 0 || e < 0 || s > len || e > len) {
				const _c = (typeof this.selStart === 'number' && this.selStart >= 0 && this.selStart <= len) ? this.selStart : len;
				s = _c; e = _c;
			}
			s = Math.max(0, Math.min(s | 0, len));
			e = Math.max(s, Math.min(e | 0, len));
			_cim('[CIM] menu sel=' + s + '-' + e + (isFloating ? ' floating' : ''));
			if (isFloating && s === e) {
				// 单击输入框/文字定位光标后，Chromium 常迟到（数百 ms ~ 1s+）补发一条“光标”
				// floating（无选区 collapsed）。放行会被误当“点光标圆点”弹全选/粘贴菜单——
				// 实测点击后约 1s 到，原 250ms 内查 body tap 的窗口根本等不到。点正文/输入框
				// 必触发 textarea tap（_lastBodyTapAt 更新）；点选区手柄/光标圆点不触发。
				// 故 tap 后 1200ms 内的 collapsed floating 一律视为单击定位，不弹菜单。
				if (this._lastBodyTapAt && Date.now() - this._lastBodyTapAt < 1200) {
					_cim('[CIM] floating collapsed within 1200ms of tap, no menu');
					if (this._floatingTimer) { clearTimeout(this._floatingTimer); this._floatingTimer = null; }
					return;
				}
				// 折叠态：等 200ms 看是否有正文 tap（点正文不弹菜单）
				if (this._floatingTimer) clearTimeout(this._floatingTimer);
				const expectAt = Date.now();
				this._floatingTimer = setTimeout(() => {
					this._floatingTimer = null;
					if (this.showSelMenu) return;
					if (this._lastBodyTapAt && this._lastBodyTapAt >= expectAt - 250) {
						_cim('[CIM] floating collapsed → body tap, no menu');
						return;
					}
					// 点光标圆点：弹 全选/粘贴，光标位置为 s
					this.selStart = s; this.selEnd = s;
					this._preMenuSel = { start: s, end: s };
					this._positionAndOpen(x);
				}, 200);
				return;
			}
			if (this._floatingTimer) { clearTimeout(this._floatingTimer); this._floatingTimer = null; }
			this.selStart = s;
			this.selEnd = e;
			this._preMenuSel = { start: s, end: e };
			this._positionAndOpen(x);
		},
		_positionAndOpen(x) {
			uni.createSelectorQuery().in(this).select('.app-input-wrap').boundingClientRect((r) => {
				if (!r) { this.openSelMenu(); return; }
				this.selMenuX = Math.max(r.left, Math.min(x || (r.left + r.width / 2), r.right));
				this.selMenuY = r.top;
				this.openSelMenu();
			}).exec();
		},
		// 键盘升降引起输入框(菜单锚点)移动后，把已打开的菜单重定位到新的输入框顶部
		_repositionMenu(thenShow) {
			if (!this.showSelMenu && !thenShow) return;
			_cim('[CIM] reposition menu');
			uni.createSelectorQuery().in(this).select('.app-input-wrap').boundingClientRect((r) => {
				if (!r || (!this.showSelMenu && !thenShow)) return;
				const keepX = this.selMenuX;
				this.selMenuX = Math.max(r.left, Math.min(keepX || (r.left + r.width / 2), r.right));
				this.selMenuY = r.top;
				if (thenShow && !this.showSelMenu) {
					// 键盘已弹起、锚点已刷新：此刻按最新选区（floating 已回发）显示菜单一次
					// 必须同步清 wait-kbd 状态：否则 pending 残留 true → 下次长按 open 的
					// _showIfReady/complete 被 pending 卡死 → 菜单再长按不出（点输入框软关
					// 菜单不走 closeSelMenu，不会清 pending）。
					this._menuWaitKbd = false;
					this._pendingMenuShow = false;
					const items = this.selMenuItems;
					if (items && items.length) {
						this.showSelMenu = true;
						this._scheduleMenuSelSync(); // 后台回前台等场景 floating 未回发时轮询补齐
					}
					else this.closeSelMenu();
				}
				_cim('[CIM] reposition done y=' + r.top);
			}).exec();
		},
		// 菜单显示后 floating 若未及时回发选区（如后台回前台长按），轮询渲染层真实选区刷新
		// JS 跟踪 → selMenuItems 补上 剪切/复制；选区无变化或菜单已关即停。
		_scheduleMenuSelSync() {
			if (!this.showSelMenu) return;
			clearTimeout(this._menuSelSyncTimer);
			let tries = 0;
			const tick = () => {
				if (!this.showSelMenu || tries++ >= 6) return;
				this._domSelGet().then((r) => {
					if (!this.showSelMenu) return;
					if (r && r.end > r.start && (r.start !== this.selStart || r.end !== this.selEnd)) {
						this.selStart = r.start;
						this.selEnd = r.end;
						this._preMenuSel = { start: r.start, end: r.end };
					}
					this._menuSelSyncTimer = setTimeout(tick, 150);
				}).catch(() => { this._menuSelSyncTimer = setTimeout(tick, 150); });
			};
			tick();
		},
		// 触摸菜单遮罩空白（点空白关菜单的第一步）：记录时刻，供 onBlur 在窗口内不 refocus。
		// 点空白时 Chromium 先 blur 再触发 @tap→onMenuMaskClose；若 onBlur 走保护分支 refocus，
		// 会把键盘重新弹起、随后又被关菜单收起 → 用户看到“收菜单时键盘弹一下”。
		onMaskTouch() {
			this._maskTouchAt = Date.now();
			_cim('[CIM] mask touch -> suppress refocus in onBlur');
		},
		// 点遮罩/外部关闭菜单（微信行为：点屏幕空白 = 失焦+收键盘+关菜单）
		onMenuMaskClose() {
			_cim('[CIM] onMenuMaskClose: menu=' + this.showSelMenu + ', kbdWasOpen=' + this._kbdWasOpen);
			this.closeSelMenu();
			this.selStart = -1;
			this.selEnd = -1;
			this.selCtrlStart = -1;
			this.selCtrlEnd = -1;
			// 标记：mask 关闭后 DOM textarea 可能残留选区（blur 不清 selection），
			// 下次点击输入框时需塌到点击处，避免残留全选高亮
			this._maskClosedSel = true;
			// 失焦 + 收键盘
			this.textInputFocused = false;
			this.keyboardHeight = 0;
			// 清理窗口：这段时间内 onBlur 一律忽略（不做 refocus、不改状态）——关菜单过程本身
			// 会引发 Chromium 的 blur/hide 噪声，若按保护窗口 refocus 会真实弹起键盘，与随后的
			// 收起互相打架 → 键盘反复收弹（实测点空白关菜单后抖动）。
			this._maskClearUntil = Date.now() + 400;
			// #ifdef APP-PLUS
			if (this.isAndroidApp) {
				uni.hideKeyboard();
				// 清残留 DOM 选区：**不能 focus**——实测 noIme/焦点守卫在 app-vue 下无效（找不到
				// 原生 IME editor），focus 会真实弹起键盘、随后又被 blur 收起，造成抖动。
				// 这里只塌缩选区、不触碰焦点：DOM 的 setSelectionRange 会更新当前选区，下次聚焦
				// 自然显示光标而非旧高亮（另有 _maskClosedSel 在下次点击时兜底）。
				clearTimeout(this._maskClearTimer);
				this._maskClearTimer = setTimeout(() => {
					this._maskClearTimer = null;
					this._jsRun("(function(){var ta=document.querySelector('textarea');if(!ta)return '';try{ta.setSelectionRange(0,0);}catch(e){}return '';})()");
				}, 60);
			}
			// #endif
			this.$emit('blur');
			this.$emit('keyboard-height-change', 0);
		},
		// KeepAlivePlugin 原生能力（Android）：requireNativePlugin 结果缓存
		nativeKa() {
			// #ifdef APP-PLUS
			if (this.isAndroidApp) {
				if (this._ka === undefined) {
					try { this._ka = uni.requireNativePlugin('KeepAlivePlugin') || null; }
					catch (e) { this._ka = null; }
				}
				return this._ka;
			}
			// #endif
			return null;
		},
		// 自定义菜单显示期间开启/关闭原生焦点保护：菜单是 WebView DOM，点击时 WebView
		// 会在 touch-down 抢走原生输入框焦点 → 键盘收起闪动（preventDefault 管不到原生层）。
		// 开启后原生同步夺回焦点，键盘不动。
		setMenuGuard(on) {
			// #ifdef APP-PLUS
			const ka = this.nativeKa();
			if (ka && ka.setMenuGuard) {
				try { ka.setMenuGuard(on); } catch (e) {}
			}
			// #endif
		},
		// noIme 模式（键盘收起态手势启用）：原生 setNoIme 拦截 IME show，此后 DOM focus +
		// setSelectionRange 可渲染选区/光标高亮而不弹键盘（对齐微信收起态全选/光标态）。
		// 旧基座无 setNoIme 时 _noImeActive=false，收口态操作回退"仅同步状态不高亮"。
		_setNoImeMode(on) {
			this._noImeActive = !!on;
			_cim('[CIM] setNoImeMode on=' + on + ', noImeActive=' + this._noImeActive);
			// #ifdef APP-PLUS
			if (this.isAndroidApp) {
				const ka = this.nativeKa();
				if (ka && ka.setNoIme) {
					_cim('[CIM] setNoImeMode -> ka.setNoIme(' + on + ')');
					try { ka.setNoIme(on); } catch (e) { _cim('[CIM] setNoIme err ' + e); }
				} else {
					this._noImeActive = false; // 无此能力：保持收起态不高亮（不拉键盘优先）
				}
			} else {
				this._noImeActive = false;
			}
			// #endif
		},
		// 原生长按拦截的输入框矩形同步（键盘闪动根治方案）：
		// 长按 HTML 输入框时 Chromium 会在 ~400ms 启动文本选区 → blur + 收 IME → 闪动。
		// 原生按住输入区 300ms 无滑动即对 WebView 派发合成 CANCEL，Chromium 选区链路
		// 根本不启动。原生只在该矩形内拦截，故每次布局变化（键盘/换行/引用条）都要同步。
		// 延迟 200ms：等 adjustResize 视口变化与布局动画稳定后再量。
		scheduleInputRectSync() {
			// #ifdef APP-PLUS
			if (!this.isAndroidApp) return;
			clearTimeout(this._rectSyncTimer);
			this._rectSyncTimer = setTimeout(() => this.syncInputRect(), 200);
			// #endif
		},
		syncInputRect() {
			// #ifdef APP-PLUS
			if (!this.isAndroidApp || this.voiceMode) return;
			const ka = this.nativeKa();
			if (!ka || !ka.setInputRect) return;
			uni.createSelectorQuery().in(this).select('.text-input').boundingClientRect((r) => {
				if (!ka.setInputRect) return;
				try {
					if (!r || !r.width || !r.height) ka.setInputRect(0, 0, 0, 0);
					else ka.setInputRect(r.left, r.top, r.width, r.height);
				} catch (e) {}
			}).exec();
			// #endif
		},
		openSelMenu() {
			// 防双触发：原生长按截胡回发的 "longpress" 事件(~300ms)与 uni @longpress(350ms)
			// 会先后到达，400ms 内只认第一次，避免重复 Clipboard 读与菜单位置跳动
			const now = Date.now();
			if (this._lastMenuOpenAt && now - this._lastMenuOpenAt < 400) return;
			this._lastMenuOpenAt = now;
			// 菜单已显示：同一次手势的多源触发（原生长按 300ms 回发、uni @longpress 350ms、
			// floating 选区稳定 ~600ms）陆续到达时，选区刷新已走 992 分支，无需重走
			// openSelMenu/wait-kbd——重复会重置 wait timer/保活，可能把刚显示的菜单打闪。
			if (this.showSelMenu) return;
			// 新一轮菜单弹出：取消上一轮菜单操作的延迟解除（避免误关新菜单的键盘保活）
			if (this._releaseKbdTimer) { clearTimeout(this._releaseKbdTimer); this._releaseKbdTimer = null; }
			// 记录开菜单时键盘/焦点状态（长按路径已在触发处按“按下瞬间”快照；floating/兜底
			// 路径在这里按当前焦点兜底）：菜单操作（复制/剪切/粘贴/全选）与 blur 保护只在
			// “键盘原本就开着”时才允许 focus 保活；键盘收起时绝不主动拉键盘（对齐微信：
			// 键盘只能由用户手动点输入框拉起，避免收起键盘后点菜单操作把键盘顶出来）
			if (this._kbdWasOpen === undefined) this._kbdWasOpen = this.textInputFocused;
		_cim('[CIM] openSelMenu: kbdWasOpen=' + this._kbdWasOpen + ', focused=' + this.textInputFocused + ', isAndroid=' + this.isAndroidApp
			+ ', sel=' + this.selStart + '-' + this.selEnd
			+ ', items=' + this.selMenuItems.map(i => i.key).join(',') + ', hasSel=' + !!this.selectedText + ', len=' + (this.text || '').length);
			// 原生长按拦截的输入框矩形同步（键盘闪动根治方案）
			this.scheduleInputRectSync();
			// 原生 IME 保活 / 焦点守卫：仅“键盘原本开着”才安装（菜单期间保持键盘不闪）。
			// 键盘收起时长按弹菜单：不装保活，并把 Chromium 按下瞬间抢焦可能拉起的键盘
			// 立刻压回去，避免“键盘闪动”
			// #ifdef APP-PLUS
			if (this.isAndroidApp) {
				if (this._kbdWasOpen) {
					// 键盘开态：菜单期间 IME 保活 + 焦点守卫（键盘不闪）
					const ka = this.nativeKa();
					if (ka && ka.setMenuOpen) try { ka.setMenuOpen(true); } catch (e) {}
					this.setMenuGuard(true);
					this._setNoImeMode(false);
				} else {
					// 键盘收起态长按：统一放行（不设 noIme——noIme 会拦掉随后点输入框的
					// startInput，导致“菜单开着时点击输入后打字不显示”）。原生已 allow
					// selection → Chromium 选区会把键盘弹起。菜单延迟到键盘弹起、选区浮定
					// 后再按选区显示（统一为键盘开态体验：菜单只出现一次且位置正确）。
					_cim('[CIM] openSelMenu kbdClosed: unified, wait kbd then menu');
					const ka = this.nativeKa();
					if (ka && ka.setMenuOpen) try { ka.setMenuOpen(true); } catch (e) {}
					this._setNoImeMode(false);
					if (!this.textInputFocused) {
						// 选区/键盘需要焦点。注意：fired 时立即 focus 会打断 Chromium 正在进行的
						// 长按选区手势（焦点转移导致选区取消、光标也不出）→ 收起态长按选不到词。
						// 须延迟到长按选区手势基本结束（~300ms）再 focus 兜底，只负责拉键盘。
						setTimeout(() => { this.focus(); }, 300);
					}
					if (this.keyboardHeight === 0) {
						// 键盘还没弹起：菜单等 h>0（键盘稳定）后再显示，期间选区浮动可更新选区
						this._menuWaitKbd = true;
						this._pendingMenuShow = true;
						clearTimeout(this._menuWaitTimer);
						this._menuWaitTimer = setTimeout(() => {
							this._menuWaitTimer = null;
							// 兜底：选区链路没把键盘弹起来（如空输入无选区），900ms 后照常弹
							// 菜单（空文字+剪贴板有内容 → 粘贴项），避免长按无反应
							if (this._pendingMenuShow && !this.showSelMenu) {
								this._pendingMenuShow = false;
								this._menuWaitKbd = false;
								const items = this.selMenuItems;
								if (items && items.length) this.showSelMenu = true;
								else this.closeSelMenu();
							}
						}, 900);
					} else {
						// keyboardHeight>0：键盘已在弹起动画中，输入栏锚点尚未稳定。若此时直接
						// 显示，会使用 floating 查询到的位移前 y → 菜单首帧在错误位置（被键盘
						// 遮/输入栏下方）。为“键盘升起结束马上出菜单”，等待 120ms（动画余量）即
						// reposition 显示；动画未尽的余量位移由菜单 left/top transition 平滑。
						this._menuWaitKbd = false;
						this._pendingMenuShow = true;
						clearTimeout(this._menuFollowTimer);
						this._menuFollowTimer = setTimeout(() => this._repositionMenu(true), 120);
					}
				}
			}
			// #endif
			// 菜单显示不阻塞在剪贴板读取上：Android 上读剪贴板可能被系统延迟或弹
			// “xx 正在读取剪贴板”提示数秒才回调，若菜单等 complete 才显示会造成
			// “长按选词菜单出不来/明显偏慢”。故先按当前选区与剪贴板缓存立即显示，
			// 读取结果回来后再刷新粘贴项（菜单已开时组件自动补出该按钮）。
			// 收起态（kbdWasOpen=false）的菜单【一律】由 wait-kbd/reposition 拿稳定锚点后显示：
			// complete/_showIfReady 若绕道直显会用旧锚点 → 随后 reposition 移正 → 视觉“消失又
			// 出现”。键盘开态不受影响（锚点稳定，可即时直显）。
			const _showIfReady = () => {
				if (this._kbdWasOpen === false || this._pendingMenuShow || this.showSelMenu) return;
				if (!this.selMenuItems.length) return; // 暂无可用项：等剪贴板结果回来再定
				this._menuWaitKbd = false;
				this.showSelMenu = true;
				this._scheduleMenuSelSync(); // 菜单项按真实选区补齐（剪切/复制）
			};
			_showIfReady();
			uni.getClipboardData({
				success: (res) => { this.clipboardText = (res && res.data) || ''; },
				fail: () => { this.clipboardText = ' '; }, // 读取失败：保守显示粘贴项，点击时再试
				complete: () => {
					// 剪贴板结果返回（可能很慢）：菜单若仍未显示则补一次；仍无任何可用项
					//（空输入且剪贴板空）则不弹菜单并释放保活（对齐微信）
					if (this.showSelMenu) return;
					if (this._kbdWasOpen === false) return; // 收起态：由 wait-kbd/reposition 显示，绝不直显
					if (this._pendingMenuShow) return; // 收起态 wait-kbd：由 reposition(thenShow) 显示
					if (this.selMenuItems.length) {
						this._menuWaitKbd = false;
						this.showSelMenu = true;
						this._scheduleMenuSelSync();
					} else {
						this._pendingMenuShow = false;
						this.closeSelMenu();
					}
				}
			});
		},
		closeSelMenu(delayRelease = 0) {
			// 是否确实存在需要释放的菜单/保活状态（须在任何字段被重置前判断）。watch(text) 每次
			// 文本变化都会调用本方法，若无条件执行 setMenuOpen(false)/setMenuGuard(false)/
			// setNoIme(false)，键盘态正常打字/发送时就会反复卸载 IME hook、遍历 TextView 切
			// IME 状态，是键盘抖动/收弹的可疑来源。无状态时直接跳过原生释放（纯空操作）。
			const _hadState = this.showSelMenu || this._pendingMenuShow || this._menuWaitKbd
				|| this._kbdWasOpen !== undefined || this._noImeActive;
			_cim('[CIM] closeSelMenu: kbdWasOpen=' + this._kbdWasOpen + ', showSelMenu=' + this.showSelMenu
				+ ' | src=' + (function(){ try { return new Error().stack.split('\n').slice(2, 4).map(s => s.trim().slice(0, 70)).join(' | '); } catch (e) { return ''; } })());
			// 关闭后 400ms 内忽略迟到的 Chromium floating：关菜单瞬间 Chromium 常补发
			// 一次 invalidate/floating（常带当前选区 0-N），会立刻把菜单又弹回来（闪烁）甚至
			// 被当成"收起态长按"重拉键盘，需重置防抖时间戳（无选区防抖拦不住带选区的补发）
			this._lastFloatingAt = Date.now();
			this.lastMenuCloseAt = Date.now();
			this.showSelMenu = false;
			this._pendingMenuShow = false;
			this._menuWaitKbd = false;
			if (this._menuWaitTimer) { clearTimeout(this._menuWaitTimer); this._menuWaitTimer = null; }
			if (this._floatingTimer) { clearTimeout(this._floatingTimer); this._floatingTimer = null; }
			if (this._menuFollowTimer) { clearTimeout(this._menuFollowTimer); this._menuFollowTimer = null; }
			if (this._selAllTimer) { clearTimeout(this._selAllTimer); this._selAllTimer = null; }
			this._selAllTs = 0;
			// 卸载原生 IME 保活。菜单操作（复制/剪切/粘贴）完成后 Chromium 常补发一次
			// hide（选区收尾），若此刻立即解除保活 → 键盘收起，随后 focus 又拉回 →
			// “收→弹”闪。故操作路径传 delayRelease(如 300ms) 延迟解除躲过那次 hide；
			// 点遮罩/外部关菜单走默认 0 立即解除（键盘本就要收）。
			clearTimeout(this._releaseKbdTimer);
			this._releaseKbdTimer = null;
			const _release = () => {
				this._releaseKbdTimer = null;
				// #ifdef APP-PLUS
				if (this.isAndroidApp) {
					const ka = this.nativeKa();
					if (ka && ka.setMenuOpen) try { ka.setMenuOpen(false); } catch (e) {}
				}
				// #endif
				this.setMenuGuard(false);
				this._setNoImeMode(false);
			};
			if (!_hadState) {
				// 无菜单/保活状态：原生侧本来就没装 hook，跳过释放调用（避免正常输入时反复
				// 触碰原生 IME）。
			} else if (delayRelease > 0) this._releaseKbdTimer = setTimeout(_release, delayRelease);
			else _release();
			this._noImeAtTouch = false;
			// 取消未触发的键盘恢复，清空快照；长按保护窗口保留至自然过期
			//（关菜单瞬间的补发 blur 仍需忽略，否则键盘/视口抖一下）
			this._kbRestoreTimer && clearTimeout(this._kbRestoreTimer);
			this._kbRestoreTimer = null;
			this._kbBeforeLongpress = 0;
			// 清理 blur 前缓存的选区与键盘状态快照（下次菜单重新判定）
			this._preMenuSel = null;
			this._kbdWasOpen = undefined;
			clearTimeout(this._noImeKbdTimer);
			this._noImeKbdTimer = null;
		},
		// 离开会话/销毁前的「硬清理」：同步、确定地卸载所有原生全局状态
		// （setMenuOpen/setMenuGuard/setNoIme 的静态标志 sMenuKeepActive/sNoIme）——避免
		// 菜单期间的 state 泄漏到其它页面，导致「进新会话自动弹键盘」「返回后 IME 残留」。
		// pageLifetimes.hide/beforeDestroy 里的 DOM blur 是 evalJS 异步，navigateBack 销毁页面
		// 后可能不执行；此处先同步卸载原生 hook + 收键盘 + DOM blur 再导航，杜绝残留。
		forceCleanup() {
			this.showSelMenu = false;
			if (this._floatingTimer) { clearTimeout(this._floatingTimer); this._floatingTimer = null; }
			if (this._dblCollapseTimer) { clearTimeout(this._dblCollapseTimer); this._dblCollapseTimer = null; }
			if (this._dblCollapseFighter) { clearInterval(this._dblCollapseFighter); this._dblCollapseFighter = null; }
			if (this._tapFocusTimer) { clearTimeout(this._tapFocusTimer); this._tapFocusTimer = null; }
			if (this._kbdDismissTimer) { clearTimeout(this._kbdDismissTimer); this._kbdDismissTimer = null; }
			if (this._noImeKbdTimer) { clearTimeout(this._noImeKbdTimer); this._noImeKbdTimer = null; }
			this._kbdWasOpen = undefined;
			this._noImeActive = false;
			this._preMenuSel = null;
			this.selStart = -1;
			this.selEnd = -1;
			this.selCtrlStart = -1;
			this.selCtrlEnd = -1;
			this.textInputFocused = false;
			this.keyboardHeight = 0;
			// #ifdef APP-PLUS
			if (this.isAndroidApp) {
				try {
					const ka = this.nativeKa();
					// 顺序关键：先 setMenuOpen(false) 把 sMenuKeepActive 置 false，
					// 再 setNoIme(false) 时其 else 分支的 !sMenuKeepActive 才成立 → removeImeHideBlocker
					// 真正卸载 IME binder hook（否则 hook 残留会让下个页面 IME 异常）。
					if (ka && ka.setMenuOpen) try { ka.setMenuOpen(false); } catch (e) {}
					if (ka && ka.setMenuGuard) try { ka.setMenuGuard(false); } catch (e) {}
					if (ka && ka.setNoIme) try { ka.setNoIme(false); } catch (e) {}
				} catch (e) {}
				// 同步 DOM blur（不依赖异步 evalJS 在页面销毁后才执行）
				this._jsRun("(function(){var ta=document.querySelector('textarea');if(!ta)return;ta.blur();})()");
			}
			// iOS：无自定义菜单/原生 hook，但页面清理时同样要收键盘，否则侧滑返回后键盘
			// 可能残留（此前 hideKeyboard 只在 Android 分支内）。uni.hideKeyboard 双端可用。
			try { uni.hideKeyboard(); } catch (e) {}
			// #endif
			this.$emit('keyboard-height-change', 0);
		},
		// 点击输入框（非长按）：菜单开着则取消菜单+定位光标（微信行为）。
		// 保护窗口：长按结束时系统可能补发一次 tap，需忽略。
		onInputTap(e) {
			// 记录本次点击时刻与“点击时键盘是否已在”——【双端通用】：
			//  (a) onBlur：点击后的键盘弹起过渡期会有一次 Chromium blur（焦点重建），不应被当成
			//      “用户收起键盘” → 否则 textInputFocused/kbdH 被清零，键盘收了又弹，抖动多次。
			//      iOS 也依赖该窗口（iOS 无自定义菜单，但同样有这次过渡 blur）。
			//  (b) _tapFocusTimer（Android）：仅当“点击后键盘从未弹起”时才 force refocus 兜底。
			this._tapAt = Date.now();
			this._tapHadKbd = this.keyboardHeight > 0;
			// 打印点击来源（含 iOS，便于与“自动弹键盘”区分；Android 的详细 gap 日志在下文）
			_cim('[CIM] tap user', this.isAndroidApp ? '(android)' : '(ios)',
				'kbdH=' + this.keyboardHeight, 'menu=' + this.showSelMenu);
			// iOS 门控：以下整套逻辑（自定义菜单软关、noIme、光标塌缩、force refocus 兜底）
			// 均为 Android 专属；iOS 的聚焦/光标由原生负责。
			if (!this.isAndroidApp) return;
			// 清除选区控制变量 — 用户点击后由原生接管选区
			this.selCtrlStart = -1;
			this.selCtrlEnd = -1;
			this._lastBodyTapAt = Date.now();
			// 双击手势判定：第二次 tap 且双击起点键盘处于收起（键盘收起时双击=定位光标，
			// 键盘开着=允许选词——见 floating 分支）
			const nowTap = Date.now();
			const prevTap = this._lastInputTapAt;
			const prevKbdClosed = this._lastInputTapKbdClosed;
			if (prevTap && nowTap - prevTap < 400 && prevKbdClosed) {
				this._dblStartClosed = true;
				this._dblAt = nowTap;
				// 双击：撤销单击的“键盘拉起”兜底（force refocus 会打断 Chromium 双击选词），
				// 选区/键盘交给 Chromium 自己的双击链路；并抑制接下来 700ms 的 force 拉键盘
				if (this._tapFocusTimer) { clearTimeout(this._tapFocusTimer); this._tapFocusTimer = null; }
				this._dblKbdGuardUntil = Date.now() + 700;
			} else if (this._dblAt && nowTap - this._dblAt > 1500) {
				this._dblStartClosed = false; // 双击窗口过期
			} else if (!prevTap || nowTap - prevTap >= 400) {
				this._dblStartClosed = false;
			}
			this._lastInputTapAt = nowTap;
			this._lastInputTapKbdClosed = this.keyboardHeight === 0;
			_cim('[CIM] tap: gap=' + (prevTap ? nowTap - prevTap : -1) + ', prevKbdClosed=' + prevKbdClosed
				+ ', dblStartClosed=' + this._dblStartClosed + ', dblAt=' + (this._dblAt || 0) + ', kbdH=' + this.keyboardHeight);
			// 键盘收起发起的双击：与长按统一——允许 Chromium 选词（不塌陷光标），选区会带起
			// 键盘，随后由原生 floating 回发走“弹菜单”流程（双击/长按行为一致）。
			//（原“收起态双击=定位光标”的塌陷 fighter 已移除）
			// 记录点击坐标（双击/关菜单精确定位光标用）
			const tp = (e && e.changedTouches && e.changedTouches[0]) || (e && e.touches && e.touches[0]);
			if (tp && typeof tp.clientX === 'number') this._lastTapPt = { x: tp.clientX, y: tp.clientY };
			else if (e && typeof e.clientX === 'number') this._lastTapPt = { x: e.clientX, y: e.clientY };
			else if (e && e.detail && typeof e.detail.x === 'number') this._lastTapPt = { x: e.detail.x, y: e.detail.y };
			// 同步光标位置
			let caret = -1;
			try {
				const d = (e && e.detail) || {};
				if (typeof d.cursor === 'number') {
					caret = d.cursor;
					this.selStart = caret;
					this.selEnd = caret;
					_cim('[CIM] tap cursor=' + caret);
				}
			} catch (err) {}
			// 菜单开着 → 关菜单 + 光标落到点击处（对齐微信：点输入框=取消菜单并定位焦点）。
			// 全选/选区态下 DOM 选区与光标可能未及时塌陷，须用点击坐标(caretRangeFromPoint)
			// 精确定位，不能依赖 detail.cursor/DOM 读取（否则光标落到末尾/起点而非点击处）
			if (this.showSelMenu && !this._dblStartClosed && Date.now() - (this._lastLongpressAt || 0) > 400) {
				// 软关菜单：只隐藏 UI，不移除 IME blocker，保持焦点。
				// 用户点输入框=要编辑，退出 noIme 恢复键盘可弹
				// 同时清 wait-kbd 状态与待执行 reposition（等效 closeSelMenu 的部分清理），
				// 否则 _pendingMenuShow 残留会让下一次长按的菜单显示被卡死
				this.showSelMenu = false;
				this._pendingMenuShow = false;
				this._menuWaitKbd = false;
				if (this._menuFollowTimer) { clearTimeout(this._menuFollowTimer); this._menuFollowTimer = null; }
				if (this._menuWaitTimer) { clearTimeout(this._menuWaitTimer); this._menuWaitTimer = null; }
				// 屏蔽随后迟到的 floating（菜单残留选区补发）：若不重置时间戳，Chromium 会
				// 在点击后补发带旧选区的 floating 把菜单又弹回来（点输入框偶发又出菜单）
				this._lastFloatingAt = Date.now();
				this.lastMenuCloseAt = Date.now();
				this._setNoImeMode(false);
				// 手势代币：塌缩定位的 _jsRun 是异步的（本 WebView 回调常 300ms 超时才返回），
				// 若期间发生新的 floating/长按（如紧接着双击选词），选区已由原生接管，迟到的
				// doSet 会把选词选区覆盖成点击点/-1 → 菜单缺剪切复制。代币变化则放弃写入。
				const _ep = this.gestureEpoch;
				const _tSoft = Date.now();
				this._collapseAtTap(caret, _ep);
				// 延迟移除 IME blocker，等焦点稳定；若期间新一轮菜单已打开（_lastMenuOpenAt
				// 晚于本次软关，如双击选词 floating 紧随而至），跳过移除避免拆掉新菜单保活
				setTimeout(() => {
					if (!this.showSelMenu && !(this._lastMenuOpenAt > _tSoft)) {
						const ka = this.nativeKa();
						if (ka && ka.setMenuOpen) try { ka.setMenuOpen(false); } catch (e) {}
						if (ka && ka.setMenuGuard) try { ka.setMenuGuard(false); } catch (e) {}
					}
				}, 300);
			}
			// 兜底：mask 清理若未完成（_maskClosedSel 仍置位），点击输入框时把残留 DOM 选区
			// 塌到点击处（单击/双击首击均走这里；长按走 onInputLongpress 清理）
			if (this._maskClosedSel && !this._dblStartClosed
				&& !this.voiceMode && Date.now() - (this._lastLongpressAt || 0) > 400) {
				this._maskClosedSel = false;
				_cim('[CIM] tap: clear stale selection');
				this._collapseDoubleTapSel(caret >= 0 ? caret : -1, this.gestureEpoch);
			}
			// 键盘收起时点输入框（含刚关掉自定义菜单）→ 聚焦并拉键盘定位光标（对齐微信：
			// 键盘只能由“用户手动点输入框”拉起；长按刚结束的合成 tap 需避开保护窗口）。
			// 原生在按下瞬间已聚焦弹键盘，这里只做延迟兜底：避免与原生聚焦重复触发导致
			// 键盘跳动两次
			if (!this.voiceMode && Date.now() - (this._lastLongpressAt || 0) > 400) {
				// 收起态按下预装的 noIme 需先撤销，否则 setShowSoftInputOnFocus(false)
				// 会拦住本应弹出的键盘（点击输入框弹不出键盘）
				if (this._noImeAtTouch) {
					this._noImeAtTouch = false;
					this._setNoImeMode(false);
				}
				clearTimeout(this._tapFocusTimer);
				this._tapFocusTimer = setTimeout(() => {
					if (this.showSelMenu || this.voiceMode) return;
					if (this._dblStartClosed || (this._dblKbdGuardUntil && Date.now() < this._dblKbdGuardUntil)) return;
					// 仅当“点击后键盘从未弹起”才兜底 force：若本次点击期间键盘已弹起过（哪怕
					// 随后被一次过渡 blur 清零），再 force 跳变会与 IME 弹起动画打架 → 键盘
					// 收起/弹起抖动多次。
					if (this.keyboardHeight === 0 && !this._tapHadKbd) {
						// noIme 吞掉了 Chromium 的 startInput：DOM 有焦点但 IME 会话未建立、
						// 键盘没弹。强制 blur→refocus 跳变重建 IME 会话拉键盘（不能只等
						// Chromium 重发——它认为已聚焦不会重发）。
						_cim('[CIM] tap: kbd still closed, force refocus to rebuild IME');
						this.focus(true);
					}
				}, 250);
			}
		},
		// 菜单选择分发（im-context-menu 的 select：action = {key,label}）
		async onSelMenuSelect(a) {
			this._menuActionAt = Date.now(); // 菜单操作保护窗口（忽略点击菜单导致的补发 blur）
			const key = a && a.key;
			if (!key) return;
			// cut/copy/paste 前先读渲染层 textarea 的真实选区刷新 JS 跟踪：收起态长按选词
			// 时原生 floating 回发可能迟到/未同步，直接点菜单项会拿到旧光标位置 → 操作无效
			if (key !== 'selectAll') {
				try {
					const dom = await this._domSelGet();
					if (dom && dom.start >= 0 && dom.end > dom.start) {
						this.selStart = dom.start;
						this.selEnd = dom.end;
						this._preMenuSel = { start: dom.start, end: dom.end };
					}
				} catch (e) {}
			}
			// selectAll 在菜单仍开着时完成选区设置；cut/copy/paste 内部关菜单，
			// 且操作前都会 _withDomSel 取渲染层真实选区（手柄拖改选也能操作对）。
			if (key === 'selectAll') {
				this.menuSelectAll();
			} else if (key === 'cut') {
				this.menuCut();
			} else if (key === 'copy') {
				this.menuCopy();
			} else if (key === 'paste') {
				this.menuPaste();
			}
		},
		// 全选：设 selection-start/end 覆盖全部文本（原生蓝色高亮），菜单切为 剪切/复制/粘贴。
		// 在渲染层用 evalJS 直接操作 textarea DOM — 绕过 uni-app selection-start/end prop 层
		// 的局限（prop 只在持有焦点时生效、blur 后设了白设、focus 事件 detail 也没 cursor）。
		// 方法名必须够短且独特，避免 webpack minifier 把名字混淆后与调用方不一致
		_jsRun(code, timeout = 300) {
			return new Promise((resolve) => {
				try {
					// #ifdef APP-PLUS
					// 关键：uni-app vue 组件里 plus.webview.currentWebview() 返回的是逻辑层 WebView，
					// 里面没有 textarea！必须拿到渲染层的 WebView。
					// 子组件里 this.$scope 没有 $getAppWebview，从 getCurrentPages() 拿页面实例。
					let pageWv = null;
					const pages = (typeof getCurrentPages !== 'undefined') ? getCurrentPages() : [];
					const lastPage = pages.length > 0 ? pages[pages.length - 1] : null;
					if (lastPage && typeof lastPage.$getAppWebview === 'function') {
						pageWv = lastPage.$getAppWebview();
					}
					_cim('[CIM] _jsRun: pageWv=' + (pageWv ? 'ok' : 'null') + ' code=' + code.slice(0, 60));
					if (!pageWv) { resolve(null); return; }
					let resolved = false;
					const timer = setTimeout(() => {
						if (!resolved) {
							resolved = true;
							_cim('[CIM] _jsRun TIMEOUT after ' + timeout + 'ms');
							resolve(null);
						}
					}, timeout);
					pageWv.evalJS(code, (r) => {
						if (!resolved) {
							resolved = true;
							clearTimeout(timer);
							_cim('[CIM] _jsRun cb: ' + r);
							resolve(r);
						}
					});
					// #endif
					// #ifndef APP-PLUS
					resolve(null);
					// #endif
				} catch(e) { _cim('[CIM] _jsRun err: ' + e); resolve(null); }
			});
		},
		async _domSelSet(start, end) {
			_cim('[CIM] _domSelSet(' + start + ',' + end + ') start');
			await this._jsRun(`(function(){var ta=document.querySelector('textarea');if(!ta)return 'no-ta';ta.focus();ta.setSelectionRange(${start},${end});return 'ok';})()`);
			_cim('[CIM] _domSelSet done');
		},
		async _domSelGet() {
			_cim('[CIM] _domSelGet start');
			const r = await this._jsRun(`(function(){var ta=document.querySelector('textarea');if(!ta)return null;return ta.selectionStart+','+ta.selectionEnd;})()`);
			_cim('[CIM] _domSelGet → ' + r);
			if (r && r.indexOf(',') > -1) {
				const [s, e] = r.split(',').map(Number);
				return { start: s, end: e };
			}
			return null;
		},
		menuSelectAll() {
			const len = (this.text || '').length;
			if (!len) return;
			this._menuActionAt = Date.now();
			_cim('[CIM] selectAll, len=' + len);
			if (this._kbRestoreTimer) { clearTimeout(this._kbRestoreTimer); this._kbRestoreTimer = null; }
			// 同步更新 Vue 数据 → 触发 selMenuItems computed 切换为 剪切/复制/粘贴
			this.selStart = 0;
			this.selEnd = len;
			// 全选保护窗：点击“全选”瞬间正逢菜单点击触发的 blur/键盘收起过渡（kbd h 短暂
			// 归 0），Chromium 会把刚设置的 DOM 全选还原成旧选区并回发陈旧 floating（如
			// 3-5 覆盖 0-len）→ 全选态被冲掉、菜单又冒“全选”。600ms 内 refresh 忽略非全文
			// 选区（见 onNativeInputMenu）；并把 DOM 全选延迟到键盘稳定后重设一次兜底。
			this._selAllTs = Date.now();
			// 对齐微信：键盘开着时全选 → 聚焦显示高亮（blur 走保活 refocus 不关菜单）；
			// 键盘收起时全选 → 不聚焦不拉键盘（_restoreFocusAndSel 见 _kbdWasOpen 门控自动
			// 跳过聚焦），仅同步选区状态，菜单切为 剪切/复制/粘贴。
			// 注：收起态高亮渲染需原生 focus-without-IME，WebView 下暂不可得（见说明）
			this._restoreFocusAndSel(0, len);
			// 重建菜单位置（全选后切为剪切/复制/粘贴）；等布局稳定后显示
			this.$nextTick(() => {
				uni.createSelectorQuery().in(this).select('.app-input-wrap').boundingClientRect((r) => {
					if (r) {
						this.selMenuX = r.left + r.width / 2;
						this.selMenuY = r.top;
					}
					this.showSelMenu = true;
				}).exec();
			});
			// 键盘稳定（blur/收键盘过渡结束）后重设一次 DOM 全选，确保高亮/后续剪切作用于全文
			clearTimeout(this._selAllTimer);
			this._selAllTimer = setTimeout(() => {
				this._selAllTimer = null;
				this._selAllTs = 0; // 保护窗结束，放开真实 floating 刷新
				if (this.showSelMenu && (this.selStart !== 0 || this.selEnd !== len)) {
					this.selStart = 0;
					this.selEnd = len;
				}
				if (this.showSelMenu) this._restoreFocusAndSel(0, len);
			}, 400);
		},
		// 菜单操作前取选区：直接用 Vue selStart/selEnd（原生 floating 已同步真实选区）
		// cb(s, e)
		_withDomSel(cb) {
			const fb = this._fallbackSel();
			cb(fb[0], fb[1]);
		},
		_fallbackSel() {
			const len = (this.text || '').length;
			let s = this.selStart, e = this.selEnd;
			if (s < 0 && this._preMenuSel) { s = this._preMenuSel.start; e = this._preMenuSel.end; }
			if (s < 0 || s > len) s = len;
			if (e < s || e > len) e = s;
			return [s, e];
		},
		// 复制：有选区复制选区，无选区复制全部；复制后选区塌陷为光标 + 提示"已复制"（对齐微信）
		menuCopy() {
			this._withDomSel((s0, e0) => {
				const val = this.text || '';
				let s = s0, e = e0;
				if (!(e > s)) { s = 0; e = val.length; } // 无选区复制全部
				const t = val.slice(s, e);
				if (!t) return;
				_cim('[CIM] copy: ' + s + '-' + e);
				this.showSelMenu = false;
				// 乐观即时：菜单关、选区塌为光标、提示同步出现（不等待 setClipboardData 异步）
				this._collapseSelToCaret(e);
				this.closeSelMenu(300); // 延迟解除 IME 保活：键盘保持弹，不“收→弹”闪
				// showToast:false 关掉 uni 默认“内容已复制”（App 端注意参数是 showToast 不是
				// toast），提示统一由下方自定义“已复制”
				uni.setClipboardData({
					data: t,
					showToast: false,
					success: () => { this.clipboardText = t; },
					fail: () => {}
				});
				uni.showToast({ title: '已复制', icon: 'none' });
			});
		},
		// 剪切：复制选区 + 删除选区文本，光标落在剪切点
		menuCut() {
			this._withDomSel((s0, e0) => {
				const val = this.text || '';
				const s = s0, e = e0;
				if (!(e > s)) { _cim('[CIM] cut no selection, abort'); return; }
				const selText = val.slice(s, e);
				_cim('[CIM] cut: ' + s + '-' + e);
				this.showSelMenu = false;
				// 乐观即时：先删字上屏 + 关菜单 + 提示同步出现，再异步写系统剪贴板（失败回滚）
				const next = val.slice(0, s) + val.slice(e);
				const prev = val;
				this.text = next;
				this.selStart = s; this.selEnd = s;
				_cim('[CIM] cut done, caret=' + s + ', len=' + next.length);
				this.$nextTick(() => this._restoreFocusAndSel(s, s));
				this.closeSelMenu(300); // 延迟解除 IME 保活：键盘保持弹，不“收→弹”闪
				// showToast:false 关掉 uni 默认“内容已复制”（参数名是 showToast 而非 toast）
				uni.setClipboardData({
					data: selText,
					showToast: false,
					success: () => { this.clipboardText = selText; },
					fail: () => {
						this.text = prev; // 剪贴板写入失败：回滚已删除的文字
						uni.showToast({ title: '剪切失败', icon: 'none' });
					}
				});
				uni.showToast({ title: '已剪切', icon: 'none' });
			});
		},
		// 粘贴：在光标/选区处插入剪贴板内容，光标落在粘贴内容末尾
		menuPaste() {
			this._menuActionAt = Date.now();
			this._withDomSel((s0, e0) => {
				const val = this.text || '';
				const s = s0, e = e0;
				_cim('[CIM] paste at: ' + s + '-' + e);
				this.showSelMenu = false;
				uni.getClipboardData({
					success: (res) => {
						const clip = (res && res.data) || '';
						if (!clip) {
							uni.showToast({ title: '剪贴板为空', icon: 'none' });
							return;
						}
						const next = val.slice(0, s) + clip + val.slice(e);
						const caret = s + clip.length;
						this.text = next;
						this.selStart = caret;
						this.selEnd = caret;
						_cim('[CIM] paste done, caret=' + caret + ', len=' + next.length);
						// 粘贴后恢复焦点 + 光标在粘贴内容末尾
						this._restoreFocusAndSel(caret, caret);
				this.closeSelMenu(300); // 延迟解除 IME 保活：键盘保持弹，不“收→弹”闪
					},
					fail: () => uni.showToast({ title: '读取剪贴板失败', icon: 'none' })
				});
			});
		},
		// 恢复输入框焦点 + DOM 层面设置光标/选区（evalJS fire-and-forget）
		// 关键：selCtrlStart/End 绑到 textarea 的 :selection-start/end，
		// 但只在需要时设值，随后重置为 -1，避免与原生选区（用户 tap/拖拽）打架。
		_restoreFocusAndSel(start, end) {
			_cim('[CIM] restoreFocusAndSel: kbdWasOpen=' + this._kbdWasOpen + ', focused=' + this.textInputFocused + ', kbdH=' + this.keyboardHeight + ', noIme=' + this._noImeActive + ', start=' + start + ', end=' + end);
			// 长按快照 _kbdWasOpen=false 只代表"按下瞬间键盘收起"——收起态长按后 Chromium 已把
			// 键盘弹起/聚焦时（实时 focused/kbdH>0）必须走开态 DOM 操作（focus+setSelectionRange），
			// 否则 DOM 选区不设置 → 全选不高亮、复制/剪切取不到真实选区、粘贴不上屏。
			// 仅当键盘真收起且未聚焦才走"仅同步状态"分支（不拉键盘优先）。
			if (this._kbdWasOpen === false && !this.textInputFocused && this.keyboardHeight === 0) {
				this.selStart = start;
				this.selEnd = end;
				if (this._noImeActive && this.isAndroidApp) {
					this.selCtrlStart = -1;
					this.selCtrlEnd = -1;
					this._jsRun(`(function(){var ta=document.querySelector('textarea');if(!ta)return;if(ta!==document.activeElement){ta.focus();}ta.setSelectionRange(${start},${end});})()`);
				}
				return;
			}
			// 键盘开态：设 DOM 选区。不主动调 uni refs.focus()——textarea 已聚焦时再次调用会
			// 触发 IME 重启（键盘收起又弹起 = 菜单操作闪烁）。由下方 evalJS 的 DOM 层守卫：
			// 仅真正失焦才 focus 拉回，已聚焦则零操作、键盘保持不动。
			// 设置控制变量 → Vue nextTick 将其应用到 textarea
			this.selCtrlStart = start;
			this.selCtrlEnd = end;
			// #ifdef APP-PLUS
			// evalJS 回调不工作，但代码确实执行 — fire-and-forget 设置 DOM 选区。
			// 已聚焦则不再 focus（避免重复聚焦触发键盘重启跳动）。仅 Android：iOS 无自定义
			// 菜单路径，不应在此触碰 DOM 焦点/选区（避免干预 iOS 原生光标）。
			if (this.isAndroidApp) {
				this._jsRun(`(function(){var ta=document.querySelector('textarea');if(!ta)return;if(ta!==document.activeElement){ta.focus();}ta.setSelectionRange(${start},${end});})()`);
			}
			// #endif
			// 下一帧重置控制变量为 -1，让 textarea 的 :selection-start/end 不再干预
			this.$nextTick(() => {
				this.selCtrlStart = -1;
				this.selCtrlEnd = -1;
			});
		},
		// 把选区塌陷为光标并保持焦点（对齐微信：复制后 / 点输入框时回到光标态，不留高亮）。
		// hint 有值直接用它；为 -1 则从 DOM 读当前光标位置（tap 后原生已把选区塌到点击处）。
		_collapseSelToCaret(hint) {
			const apply = (c) => {
				if (typeof c !== 'number' || c < 0) { this.selStart = -1; this.selEnd = -1; return; }
				this.selStart = c;
				this.selEnd = c;
				this._restoreFocusAndSel(c, c);
			};
			if (typeof hint === 'number' && hint >= 0) { apply(hint); return; }
			this._domSelGet().then((r) => {
				// 异步读取期间菜单可能被重新打开（新一轮长按），此时不再改选区
				if (!this.showSelMenu) apply(r ? r.end : -1);
			});
		},
		// 双击输入框定位光标（对齐微信：不选词、不弹菜单）：把 Chromium 选词产生的选区
		// 塌陷到双击点的精确光标（caretRangeFromPoint）；取不到坐标/失败则塌到选区起点。
		// epoch：同上，回调迟到期间选区被新 floating/长按接管则放弃写入。
		_collapseDoubleTapSel(start, epoch) {
			if (!this.isAndroidApp) return; // Android 专属（菜单/mask 路径）；iOS 由原生定位光标
			const len = (this.text || '').length;
			const fb = Math.max(0, Math.min(start | 0, len));
			const pt = this._lastTapPt;
			const ptOk = pt && typeof pt.x === 'number' && typeof pt.y === 'number';
			_cim('[CIM] collapseDblTap start=' + start + ', fb=' + fb + ', ptOk=' + ptOk + ', noIme=' + this._noImeActive);
			// 双击落点定位：优先 caretRangeFromPoint(双击点)（精确到手指位置）；取不到
			//（双击在行末/末尾空白，无字符处不返回 Range）回退到 DOM 已选词末尾——
			// 双击行末文字即全文末尾，光标顶到底；已聚焦则不再 focus（避免重复聚焦致键盘跳动）
			const code = `(function(){var ta=document.querySelector('textarea');if(!ta)return -1;var c=-1;${ptOk ? `try{var r=document.caretRangeFromPoint(${pt.x},${pt.y});c=(r&&typeof r.startOffset==='number')?r.startOffset:-1;}catch(err){c=-1;}` : ''}if(c<0)c=(ta.selectionEnd!=null&&ta.selectionEnd>0)?ta.selectionEnd:${fb};if(ta!==document.activeElement){ta.focus();}ta.setSelectionRange(c,c);return ''+c;})()`;
			this._jsRun(code).then((r) => {
				if (epoch !== undefined && epoch !== this.gestureEpoch) return;
				let c = parseInt(r, 10);
				if (!(c >= 0)) c = fb;
				this.selStart = c;
				this.selEnd = c;
			});
		},
		// 点输入框关菜单：光标交由 Chromium 点击自行定位。【DOM 探针实证】caretRangeFromPoint
		// 在本 WebView 的坐标换算不可靠（点击 x=60~246 恒返回 offset 3），此前用其二次
		// setSelectionRange 会把 Chromium 已放对的光标（probe preSel 随点击位置正确变化）覆盖
		// 成固定值 → “光标不在点击处”。故这里不再写 DOM，仅确保焦点；detail.cursor（原生
		// 报告的点击光标，可信）有值则同步 JS 跟踪。epoch：回调迟到期间选区被新 floating/
		// 长按接管则放弃，避免覆盖选词选区。
		_collapseAtTap(caretHint, epoch) {
			if (epoch !== undefined && epoch !== this.gestureEpoch) return;
			if (typeof caretHint === 'number' && caretHint >= 0) {
				this.selStart = caretHint;
				this.selEnd = caretHint;
				this._restoreFocusAndSel(caretHint, caretHint);
			}
			// #ifdef APP-PLUS
			if (this.isAndroidApp) {
				// 仅保底聚焦（点击通常已聚焦），不碰选区/光标
				this._jsRun(`(function(){var ta=document.querySelector('textarea');if(ta&&ta!==document.activeElement){ta.focus();}return '';})()`);
			}
			// #endif
		},
		// 选中成员：插入“@昵称 ”（@所有人则“@所有人 ”）。输入框展示昵称更友好；
		// 发送时再在 sendText 里把 @昵称 还原为 @user_id（服务端按正则 @([\w][\w.-]*) 解析，只认 user_id）。
		pickAt(m) {
			const member = m || {};
			const token = member.user_id === 'all' ? '所有人' : (member.nickname || member.user_id || '');
			if (!token) return;
			const val = this.text;
			const anchor = this.atAnchor;
			let next;
			if (anchor < 0) {
				next = val + '@' + token + ' ';
			} else {
				let end = val.indexOf(' ', anchor + 1);
				if (end === -1) end = val.length;
				next = val.slice(0, anchor) + '@' + token + ' ' + val.slice(end);
			}
			this.text = next;
			this.closeAt();
			this.$nextTick(() => { this.focus(); });
			},
			// 供父组件（长按群聊头像）调用：在输入框末尾插入“@昵称 ”并聚焦，直接发起 @该成员。
			// 群聊才可用；成员缺失时兜底仅插入文本（发送时 sendText 会把 @昵称 还原为 @user_id）。
			insertAtMember(member) {
			if (!this.isGroup) return;
			const m = member || {};
			const token = m.user_id === 'all' ? '所有人' : (m.nickname || m.user_id || '');
			if (!token) return;
			this.atAnchor = -1; // 光标锚点重置，插到文本框末尾
			this.pickAt({ user_id: m.user_id, nickname: token });
			},
			onEmoji(e) { this.text += e; },
		onEmojiDelete() {
			// 按 Unicode 码点分割，避免把 emoji（surrogate pair / variation selector）切成半个导致显示成"？"
			const arr = Array.from(this.text);
			if (!arr.length) return;
			arr.pop();
			this.text = arr.join('');
		},
		// 相册：像微信一样直接进入系统相册，图片与视频可一次混选。
		// 用 uni.chooseMedia（mediaType 同时含 image/video）是唯一能在「一次相册选择里混选图文」的方式；
		// 原生 plus.gallery.pick 只能单选一种类型，无法满足图文混选。
		async chooseAlbum() {
			this.panel = '';
			// 敏感权限，需要先判断隐私同意（否则 App 端只会弹权限说明、不会弹系统授权）
			const agree = await checkPrivacy();
			if (!agree) return;
		// App 端：读取媒体必须显式申请权限才能弹系统授权框（仅 manifest 声明不够）。
		// 按系统版本自适应：Android 13+ 申请 READ_MEDIA_IMAGES/VIDEO；11/12 申请 READ_EXTERNAL_STORAGE
		// （系统无 READ_MEDIA_*，旧权限即覆盖图片/视频）。混选图片+视频时两个都申请一遍。
		// 走工程统一的 permission.requestAndroid（配合 colorful-uni-perm 会先弹「权限说明」再弹系统授权）。
	// #ifdef APP-PLUS
	// 权限被系统「永久拒绝」的拦截与「去设置」引导已由插件全局处理；此处仅需确保不回退文件选择器。
	const denied = await this._requestPlusPermissions(permission.mediaReadPermissions());
	if (denied === 'deniedAlways') return;
	// #endif
		if (uni.chooseMedia) {
				uni.chooseMedia({
					count: 9,
					mediaType: ['image', 'video'],
					sourceType: ['album'],
					maxDuration: 60,
					success: (res) => {
					(res.tempFiles || []).forEach((f) => {
						if (f.fileType === 'video') {
							this.$emit('send-video', {
								path: f.tempFilePath,
								duration: f.duration || 0,
								size: f.size || 0,
								width: f.width || 0,
								height: f.height || 0,
								cover: f.thumbTempFilePath || ''
							});
						} else {
							this.$emit('send-image', { path: f.tempFilePath, width: f.width || 0, height: f.height || 0 });
						}
					});
					},
					// 仅记录非取消类失败，避免用户主动取消时刷屏
					fail: (e) => { if (e && e.errMsg && e.errMsg.indexOf('cancel') === -1) console.error('chooseAlbum fail', e); }
				});
				return;
			}
			// 低版本兼容：退化为仅选图片
			uni.chooseImage({
				count: 9,
				sourceType: ['album'],
				success: (res) => {
					(res.tempFiles || []).forEach((f) => {
						this.$emit('send-image', { path: f.tempFilePath, width: f.width || 0, height: f.height || 0 });
					});
					// 兼容极老版本（无 tempFiles，仅有 tempFilePaths）
					if (!res.tempFiles || !res.tempFiles.length) {
						(res.tempFilePaths || []).forEach((p) => this.$emit('send-image', { path: p, width: 0, height: 0 }));
					}
				},
				fail: (e) => console.error('chooseAlbum fail', e)
			});
		},
		async takePhoto() {
			this.panel = '';
			// 敏感权限，需要先判断隐私同意（否则 App 端只会弹权限说明、不会弹系统授权）
			const agree = await checkPrivacy();
			if (!agree) return;
			// CAMERA / RECORD_AUDIO 由 uni.chooseMedia（camera 源）内部按需自动申请，
			// 无需此处手动申请。
		const 			done = (f) => {
				if (!f) return;
				if (f.fileType === 'video') {
					this.$emit('send-video', {
						path: f.tempFilePath,
						duration: f.duration || 0,
						size: f.size || 0,
						width: f.width || 0,
						height: f.height || 0,
						cover: f.thumbTempFilePath || ''
					});
				} else {
					this.$emit('send-image', { path: f.tempFilePath, width: f.width || 0, height: f.height || 0 });
				}
			};
			// App 下用相机同时支持拍照与录像（uni.chooseMedia 的 camera 源）
			if (uni.chooseMedia) {
				uni.chooseMedia({
					count: 1,
					mediaType: ['image', 'video'],
					sourceType: ['camera'],
					maxDuration: 60,
					camera: 'back',
					success: (res) => {
						const f = (res.tempFiles && res.tempFiles[0]) || {};
						done({
							tempFilePath: f.tempFilePath,
							fileType: f.fileType,
							thumbTempFilePath: f.thumbTempFilePath,
							duration: f.duration,
							size: f.size
						});
					},
					fail: (e) => console.error('takePhoto fail', e)
				});
			} else {
				uni.chooseImage({
					count: 1,
					sourceType: ['camera'],
					success: (res) => {
						(res.tempFilePaths || []).forEach((p) => this.$emit('send-image', { path: p, width: 0, height: 0 }));
					},
					fail: (e) => console.error('takePhoto fail', e)
				});
			}
		},
		chooseFile() {
			this.panel = '';
			// 预生成 client_msg_id：选文件即创建“发送中”气泡，复制进度回填到该气泡；
			// 复制完成后发送复用同一 id（store 按 client_msg_id upsert），保证“复制+上传”进度同一气泡。
			const cid = 'cm' + Date.now() + Math.random().toString(36).slice(2, 8);
			let bubbleCreated = false;
			const ensureBubble = (name, size) => {
				if (bubbleCreated) return;
				bubbleCreated = true;
				this.$emit('create-sending-file', { cid, name: name || '', size: size || 0 });
			};
			// 复制进度：首次进度即创建气泡（用户已选文件），之后仅回填百分比
			const onProgress = (p) => {
				if (p && typeof p.pct === 'number') {
					if (!bubbleCreated) ensureBubble('', 0);
					this.$emit('update-file-progress', { cid, pct: p.pct });
				}
			};
			const finish = (f, errMsg) => {
				if (!f) {
					// 取消/失败：若气泡已创建（复制中出错）则撤回；用户直接取消则尚未创建，无需处理
					if (bubbleCreated) this.$emit('cancel-sending-file', { cid });
					if (errMsg) uni.showToast({ title: errMsg, icon: 'none' });
					return;
				}
				ensureBubble(f.name, f.size);
				this.$emit('send-file', { cid, path: f.path, name: f.name, size: f.size });
			};
			// App 端 uni.chooseFile 未实现（调用无反应），改用原生文件选择器并复制到私有目录
			// #ifdef APP-PLUS
			if (typeof plus !== 'undefined' && plus.io) {
				pickFileApp((f, errMsg) => finish(f, errMsg), onProgress);
				return;
			}
			// #endif
			// H5 / 微信小程序
			if (uni.chooseFile) {
				uni.chooseFile({
					count: 1,
					type: 'all',
					success: (res) => {
						const f = (res.tempFiles && res.tempFiles[0])
							|| (res.tempFilePaths && { path: res.tempFilePaths[0] });
						finish(f);
					},
					fail: (e) => {
						if (e && e.errMsg && e.errMsg.indexOf('cancel') === -1) console.error('chooseFile fail', e);
						else finish(null);
					}
				});
			} else if (uni.chooseMessageFile) {
				uni.chooseMessageFile({
					count: 1,
					type: 'file',
					success: (res) => finish(res.tempFiles && res.tempFiles[0]),
					fail: (e) => console.error('chooseMessageFile fail', e)
				});
			} else {
				uni.showToast({ title: '当前环境不支持选择文件', icon: 'none' });
			}
		},
		ensureRecorder() {
			if (this.recorder) return this.recorder;
			const rm = uni.getRecorderManager();
			rm.onStop((res) => {
				this.recording = false;
				this.clearRecTimer();
				const dur = Math.round((Date.now() - this.recordStart) / 1000);
				// 用户取消（上滑/异常）或录音过短：不发送
				if (this._canceled || this.cancelMode) return;
				if (dur < 1) {
					uni.showToast({ title: '说话时间太短', icon: 'none' });
					return;
				}
				this.$emit('send-voice', { path: res.tempFilePath, duration: dur });
			});
			rm.onError((e) => {
				this.recording = false;
				this.clearRecTimer();
				console.error('recorder error', e);
				// 多为麦克风权限被拒：系统授权框由 createRequestPermissionListener 统一弹出
				uni.showToast({ title: '录音失败，请允许麦克风权限后重试', icon: 'none' });
			});
			this.recorder = rm;
			return rm;
		},
		startRecord(e) {
			this._canceled = false;
			this.startY = e && e.touches && e.touches[0] ? e.touches[0].clientY : undefined;
			this.recordStart = Date.now();
			this.recording = true;
			this.cancelMode = false;
			this.recordDuration = 0;
			this.recTimer = setInterval(() => {
				this.recordDuration = Math.round((Date.now() - this.recordStart) / 1000);
			}, 200);
			const rm = this.ensureRecorder();
			rm.start({ format: 'mp3', duration: 60000 });
		},
		// 录音中手指滑动：相对按下点上移超过阈值即进入“取消发送”态（松开取消），仿微信
		onVoiceMove(e) {
			if (!this.recording) return;
			const t = (e.touches && e.touches[0]) || (e.changedTouches && e.changedTouches[0]);
			if (!t || this.startY === undefined) return;
			this.cancelMode = (t.clientY - this.startY) < -60;
		},
		stopRecord() {
			if (!this.recording) return;
			this.ensureRecorder().stop();
		},
		cancelRecord() {
			this._canceled = true;
			this.cancelMode = true;
			if (this.recording) this.ensureRecorder().stop();
		},
		clearRecTimer() {
			if (this.recTimer) { clearInterval(this.recTimer); this.recTimer = null; }
		},
		onCall(type) {
			// 复用外部 chat.vue 的统一入口（单聊直接拨打 / 群聊先选成员）
			this.panel = '';
			this.$emit('call', type);
		},
		closePanel() { this.panel = ''; },
		// 主动请求一组 Android 权限，走工程统一的 permission.requestAndroid（与通话一致），
		// 配合 App.vue 启动时注册的 colorful-uni-perm 监听，会先弹「权限说明」再弹系统授权弹窗。
		// 之所以要主动请求：Android 13+ 的 READ_MEDIA_IMAGES / READ_MEDIA_VIDEO 等新权限
		// 必须在运行时显式申请，仅在 manifest 声明不会触发系统授权弹窗。
		// 单个权限一次申请；是否被允许都 resolve，让调用方继续走流程（用户拒绝时 uni-app 的
		// chooseMedia / chooseImage 内部还会再触发一次自己的申请兜底）。
		// 权限被系统「永久拒绝」的拦截与「去设置」引导，已在插件内全局统一处理（见 colorful-uni-perm）。
		async _requestPlusPermissions(perms) {
			if (!perms || !perms.length) return false;
			// 仅 Android 原生端需要；H5 由浏览器自行弹窗授权，iOS 由系统在真正使用时会弹。
			// #ifndef H5
			for (let i = 0; i < perms.length; i++) {
				try {
					const r = await permission.requestAndroid(perms[i]);
					// requestAndroid resolve 的值：1=已授权，-1=被永久拒绝（deniedAlways），0=本次拒绝
					if (r === -1) return 'deniedAlways';
				} catch (e) { console.warn('requestAndroid', perms[i], e); }
			}
			// #endif
			return false;
		},
	}
};
</script>

<style scoped>
.chat-input-wrapper {
	position: fixed;
	left: 0;
	right: 0;
	bottom: 0;
	z-index: 100;
	width: 100%;
	box-sizing: border-box;
	/* 容器背景覆盖 padding 区域：键盘弹起时 padding 区域（屏幕底部键盘区域）显示浅灰，无黑缝 */
	background: #f7f7f7;
}
/* 面板展开时的「点击空白收起」遮罩。
   z-index 90 刻意低于输入栏与面板（均为 100 且在同一个 stacking context 内），
   因此点击输入栏/面板不受影响，点到上方聊天区域则收起面板。 */
.panel-mask {
	position: fixed;
	left: 0;
	top: 0;
	right: 0;
	bottom: 0;
	z-index: 90;
}
.chat-input {
	background: #f7f7f7;
	border-top: 1rpx solid #e5e5e5;
	position: relative;
	/* 高于自定义菜单遮罩(lowerMask 时降到 z-index:90)，使输入框区域点击穿透到 textarea，
	   实现"点输入框取消菜单+定位光标"；同时低于菜单弹出层(z-index:1001)，不妨碍菜单显示。 */
	z-index: 100;
}
/* @ 群成员选择面板：输入 '@' 自动弹出，浮于输入栏上方 */
.at-panel {
	position: absolute;
	bottom: 100%;
	left: 0;
	right: 0;
	background: #fff;
	border-top: 1rpx solid #e5e5e5;
	box-shadow: 0 -4rpx 16rpx rgba(0,0,0,0.08);
	max-height: 600rpx;
	display: flex;
	flex-direction: column;
	z-index: 20;
}
.at-panel-head {
	display: flex;
	flex-direction: row;
	align-items: center;
	justify-content: space-between;
	padding: 16rpx 24rpx;
	border-bottom: 1rpx solid #f0f0f0;
}
.at-title { font-size: 26rpx; color: #666; }
.at-close { font-size: 28rpx; color: #999; padding: 0 10rpx; }
.at-list {
	flex: 1;
	overflow-y: auto;
	padding: 8rpx 0;
}
.at-item {
	display: flex;
	flex-direction: row;
	align-items: center;
	padding: 18rpx 24rpx;
}
.at-item:active { background: #f5f5f5; }
.at-all .at-name { color: #fa5151; font-weight: 600; }
.at-avatar {
	width: 64rpx;
	height: 64rpx;
	border-radius: 10rpx;
	margin-right: 18rpx;
}
.at-avatar-fallback {
	display: flex;
	align-items: center;
	justify-content: center;
	background: linear-gradient(135deg, #90efa3, #60c665);
	color: #fff;
	font-size: 28rpx;
}
.at-name { font-size: 28rpx; color: #333; }
.at-empty { text-align: center; color: #999; font-size: 26rpx; padding: 30rpx; }
.quote-bar {
	display: flex;
	flex-direction: row;
	align-items: center;
	justify-content: space-between;
	background: #ececec;
	padding: 12rpx 24rpx;
}
.quote-txt {
	font-size: 24rpx;
	color: #666;
	flex: 1;
	min-width: 0;
	/* 微信式缩略：最多2行，超出省略 */
	display: -webkit-box;
	-webkit-box-orient: vertical;
	-webkit-line-clamp: 2;
	line-clamp: 2;
	overflow: hidden;
	text-overflow: ellipsis;
	word-break: break-all;
}
.quote-close { font-size: 26rpx; color: #999; padding: 0 10rpx; }
.input-bar {
	display: flex;
	flex-direction: row;
	align-items: center;
	padding: 14rpx 20rpx;
}
.icon-btn {
	width: 72rpx;
	height: 72rpx;
	display: flex;
	align-items: center;
	justify-content: center;
}
.icon {
	width: 60rpx;
	height: 60rpx;
 }
/* H5/小程序：view 包裹，JS 计算高度 */
/* #ifndef APP-PLUS */
.input-text-wrap {
	flex: 1;
	min-width: 0;
	display: flex;
	align-items: center;
	/* 视觉输入框：白底圆角 + 上下 20rpx 空间由本 WebView view 承担，左右留白由
	   textarea 自身的 padding 控制（避免浏览器/小程序默认非对称内边距导致左右不一致）。
	   左右 12rpx margin 让白框与两侧按钮保持间距。 */
	background: #fff;
	border-radius: 12rpx;
	padding: 20rpx 0;
	margin: 0 12rpx;
}
/* #endif */
/* App 端：scroll-view 限制最大高度并负责滚动；textarea auto-height 随内容增高 */
/* #ifdef APP-PLUS */
.input-text-wrap.app-input-wrap {
	flex: 1;
	min-width: 0;
	display: flex;
	align-items: flex-start;
	background: #fff;
	border-radius: 12rpx;
	padding: 20rpx;
	margin: 0 12rpx;
	/* scroll-view 自身即为滚动容器；这里不设置固定高度，高度随 textarea 内容增长到 max-height */
}
/* #endif */
.text-input {
	flex: 1;
	min-width: 0;
	background: transparent;
	font-size: 30rpx;
	line-height: 40rpx;
	padding: 0;
	margin: 0;
	box-sizing: border-box;
}
/* H5/小程序：高度由 JS 精确控制；左右 padding 12rpx 统一留白 */
/* #ifndef APP-PLUS */
.text-input {
	height: 40rpx;
	min-height: 40rpx;
	max-height: 160rpx;
	padding: 0 12rpx;
}
/* #endif */
/* App 端：auto-height 模式，最小高度保证单行，宽度显式 100% 避免 flex:1 在
   scroll-view 内部分机型（iOS）不生效导致文字左右被截 */
/* #ifdef APP-PLUS */
.text-input {
	width: 100%;
	min-height: 40rpx;
	/* auto-height 会覆盖 height；max-height 由外层 scroll-view 控制 */
}
/* #endif */
/* placeholder 行高与正文一致，避免原生渲染偏上（贴顶） */
.input-placeholder {
	color: #999;
	line-height: 40rpx;
}
/* 隐藏镜像：与文本框完全一致的字体/行高/内边距/盒模型，仅用于实测内容高度。
   宽度由 :style 动态设为文本框实测宽度，故换行行为一致；white-space:pre-wrap 保证 \n 成行 */
.input-mirror {
	position: fixed;
	left: -9999px;
	top: 0;
	visibility: hidden;
	/* 与 textarea 内容区完全一致：无左右 padding（textarea padding:0），
	   否则镜像文字区比 textarea 窄 40rpx，一行文字会提前折行误判成两行（空行） */
	padding: 0;
	font-size: 30rpx;
	line-height: 40rpx;
	box-sizing: border-box;
	white-space: pre-wrap;
	word-break: break-all;
}
.voice-btn {
	flex: 1;
	height: 72rpx;
	background: #fff;
	border-radius: 12rpx;
	margin: 0 12rpx;
	display: flex;
	align-items: center;
	justify-content: center;
	font-size: 30rpx;
	color: #333;
}
.voice-btn.recording { background: #e0e0e0; }
.send-btn {
	min-width: 100rpx;
	height: 64rpx;
	align-self: center;
	background: #FF5500;
	color: #fff;
	border-radius: 12rpx;
	font-size: 28rpx;
	display: flex;
	align-items: center;
	justify-content: center;
	padding: 0 20rpx;
}
.plus-panel {
	display: flex;
	flex-direction: row;
	flex-wrap: wrap;
	padding: 30rpx 20rpx calc(30rpx + env(safe-area-inset-bottom));
	background: #f7f7f7;
	height: 300rpx;
}
.plus-item {
	width: 25%;
	display: flex;
	flex-direction: column;
	align-items: center;
	margin-bottom: 20rpx;
}
.plus-ico {
	width: 110rpx;
	height: 110rpx;
	background: #fff;
	display: flex;
	align-items: center;
	justify-content: center;
	font-size: 50rpx;
}
.plus-label { font-size: 24rpx; color: #666; margin-top: 12rpx; }
.plus-ico-call {
	background: #FF5500;
	color: #fff;
	font-size: 28rpx;
}

/* emoji 模式：表情面板下挂在输入栏之上（输入栏容器已固定定位） */
.emoji-mask {
	display: flex;
	flex-direction: column;
	background: #f7f7f7;
}

/* 录音中提示（仿微信：上滑取消发送） */
.rec-mask {
	position: fixed;
	left: 0;
	right: 0;
	top: 0;
	bottom: 0;
	display: flex;
	align-items: center;
	justify-content: center;
	z-index: 500;
	/* 不拦截触摸事件，保证按住说话期间的滑动取消仍由 voice-btn 接收 */
	pointer-events: none;
}
.rec-box {
	width: 300rpx;
	background: rgb(149, 236, 105);
	border-radius: 24rpx;
	padding: 40rpx 30rpx;
	display: flex;
	flex-direction: column;
	align-items: center;
	color: #333;
}
.rec-box.cancel {
	background: rgb(253, 107, 107);
}
.rec-mic {
	width: 100rpx;
	height: 100rpx;
}
.rec-tip {
	font-size: 26rpx;
	margin-top: 20rpx;
	text-align: center;
}
.rec-dur {
	font-size: 24rpx;
	margin-top: 10rpx;
	opacity: 0.8;
}
</style>
