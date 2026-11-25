<template>
	<view class="study-detail-page">
		<!-- 顶部导航 -->
		<!-- #ifdef APP-PLUS -->
		<!-- App 端 <video> 是原生组件、层级高于 webview：普通 nav-bar 会被播放器盖住
		     （滚动、播放器滚到顶部时视频压住标题栏）→ 改用 cover-view 版标题栏（原生层之上）；
		     原生播放器全屏时隐藏，避免压在播放器上 -->
		<nav-bar-cover title="圆康开班课" :hidden="isFullscreen" @click-left="back" />
		<!-- #endif -->
		<!-- #ifndef APP-PLUS -->
		<nav-bar title="圆康开班课" title-color="#000" background="#ffffff" @click-left="back" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>
		<!-- #endif -->

		<scroll-view scroll-y class="detail-scroll">
			<view class="detail-content">
				<!-- 视频播放器 -->
				<view class="video-wrapper">
					<video v-if="course.videoUrl" id="courseVideo" ref="courseVideo" class="course-video"
						:src="course.videoUrl" :poster="posterUrl" :initial-time="initialTime" :advanced="advanced"
						controls enable-progress-gesture @timeupdate="onTimeUpdate" @play="onPlay" @pause="onPause"
						@ended="onEnded" @fullscreenchange="onFullscreenChange" @waiting="onWaiting"
						@error="handleVideoError"></video>
				</view>

				<!-- 课程信息 -->
				<view class="course-section">
					<view class="course-name">{{ course.name }}</view>
					<view class="course-progress">
						<text class="progress-label">学习进度</text>
						<view class="progress-bar">
							<view class="progress-fill" :style="{ width: progressPercent + '%' }"></view>
						</view>
						<text class="progress-text">{{ progressPercent }}%</text>
					</view>
				</view>

				<!-- 课程简介 -->
				<view class="intro-section">
					<view class="section-title">课程简介</view>
					<!-- mp-html 的入参属性是 content（字符串 HTML），不是 nodes -->
					<mp-html :content="course.intro" class="intro-content"></mp-html>
				</view>
			</view>
		</scroll-view>

		<!-- 「已完成开班课学习，是否进入考试」引导弹窗（统一二次确认组件，禁止 uni.showModal） -->
		<confirm-popup ref="confirm" />
	</view>
</template>

<script>
// 说明：分销员培训（开班课）已迁移到开班课接口（界面保持不变）
// - 列表：GET /api/course/class/list
// - 详情：GET /api/course/detail（新契约：无 video_url，封面为 { path, url } 对象）
// - 取址：GET /api/course/play/info?video_id=
// - 上报：POST /api/course/progress/report（position + duration_delta + event）
// 迁移方案见 doc/分销员培训（开班课）接口迁移方案.md
import { openClassDetail, openClassPlayInfo, openClassProgressReport, getUserInfo } from "@/api";
// App 端原生层标题栏（video 是原生组件，普通 nav-bar 会被播放器盖住）
import NavBarCover from '@/components/base-layout/nav-bar-cover.vue';
// 统一二次确认弹窗（与列表页同一组件，保证两处按钮一致）
import ConfirmPopup from '@/components/course/confirm-popup.vue';
// 「培训完成」引导弹窗的跨页去重（弹过之后列表页不再重复弹）
import { markExamTipShown } from '@/utils/openClass.js';
// 完课口径（与后端三通道一致）：剩余 ≤ min(5秒, 时长×5%) 即「到达片尾」；课程板块共用同一判定
import { isVideoFinished, clampDelta } from '@/utils/courseProgress.js';
import { getRequest, postRequest } from '@/utils/net'
// 视频本地缓存（与课程板块共用同一份索引/目录，键只认 video_id）
import {
	getCachedIndex, localPlayUrl, cachedFileExists, clearCached,
	pickCacheSource, downloadVideo
} from '@/utils/videoCache.js';

const STORAGE_KEY_PREFIX = 'course_progress_';
// 拖动提示去重窗口（同一次拖动/连续纠正里只弹一次）
const SEEK_TIP_MS = 2000;
// 拖动纠正：暂停态 seek 之后等多久再恢复播放（App 端 seek 还没生效就 play，会把回跳顶掉）
const RESTORE_SETTLE_MS = 500;
// 拖动纠正（播放中不停播的快路径）：seek 期间原生缓冲没被停掉，校验窗口取小值即可
const RESTORE_FAST_SETTLE_MS = 400;
// 拖动纠正：最大纠正次数（超过则不再折腾，但必须保证播放器处于可播放状态）
const RESTORE_MAX_TRIES = 3;
// 恢复播放的重试间隔与次数（play() 可能被原生状态吞掉，表现为「回跳成功但一直暂停」）
const RESUME_RETRY_MS = 400;
const RESUME_MAX_TRIES = 3;
// 位置可信度校验（防拖动/防快进/防刷学习进度）—— 令牌桶：
// 只有「真实播放时间」才能产出「可推进额度」（1 秒真实播放产出 POS_MAX_RATE 秒额度），
// 位置每前进一次就消耗等量额度，桶最多存 POS_BUDGET_MAX 秒。
// ⇒ 拖动本身没有任何真实播放时间做支撑，最多只能推进「桶里剩余额度 + 容差」；
//   暂停期间不产出额度，所以「暂停 → 拖到后面 → 播放」也会在首次 timeupdate 被拦下。
const POS_MAX_RATE = 1.2;    // 额度产出倍率（真实播放 1 倍速 + 20% 余量）
const POS_BUDGET_MAX = 2;    // 额度桶上限（秒）：长时间暂停/后台不会「攒」出额度
const POS_SLACK_S = 0.4;     // 抖动容差（秒）

export default {
	components: {
		NavBarCover,
		ConfirmPopup
	},
	data() {
		return {
			course: {
				id: 1,
				name: '',
				cover: '',
				videoUrl: '',
				intro: '',
				duration: 0,
				learnedDuration: 0,
				learningStatus: 0
			},
			uid: 0,
			isApp: false,          // APP 端：seek/play 行为与 H5 不同（见 startRestore）
			// App 端开启「精确 seek」：否则 seek 会跳到最近关键帧，导致位置不准/看起来没跳回去
			advanced: [{ key: 'enable-accurate-seek', value: 1, type: 'player' }],
			videoContext: null,    // 按需创建（getVideoContext），换源后重建
			isPlaying: false,      // 播放状态（「恢复播放」是否已生效的校验依据）
			restorePlay: false,    // 纠正到位后是否需要继续播放
			restoreTries: 0,       // 本次拖动的已纠正次数
			restoreTimer: null,    // 纠正静默窗口定时器
			resumeTimer: null,     // 恢复播放重试定时器
			seekTipShown: false,   // 拖动提示是否已在去重窗口内弹过
			seekTipTimer: null,
			videoId: 0,            // 当前课时（开班课通常单视频）
			nextVideo: null,       // 下一集
			currentTime: 0,
			watchedTime: 0,
			isFullscreen: false,
			syncTimer: null,
			hasSeeked: false,
			isSeeking: false,
			courseCompleted: false,
			videoEnded: false,         // 视频是否已自然播放结束（「视频已停」时机判定用）
			pendingFinish: false,      // 「课程学习完成」待发（视频已停时才弹）
			finishToastShown: false,   // 完成提示是否已弹过（避免响应晚到导致重复弹）
			pendingTraining: false,    // 「培训已完成」待发（同上，优先于 pendingFinish）
			trainingTipShown: false,   // 「培训完成 → 进入考试」引导弹窗是否已弹过（本页只弹一次）
			grantedPoints: 0,          // 本次完课获得的积分（points_granted，用于弹窗文案）
			distStatus: 0,             // 分销入驻状态（列表页带入；≥4=已通过考试 → 不再引导进入考试）
			lastSavedWatchedTime: 0,
			reportedWatchedTime: 0, // 上次上报时的「已采纳位置」基准（上报的观看增量不得超过位置推进量）
			watchAccum: 0,         // 待上报的真实观看秒数（防倍速：按墙钟累计，与倍速无关）
			tickAt: null,          // 计时锚点（时间戳 ms），null = 未计时
			playedAccum: 0,        // 本课时累计「真实播放秒数」（只增不减；暂停/切后台不计）
			posBudget: 0,          // 位置推进额度（秒，令牌桶）：只有真实播放才能产出
			budgetAt: 0,           // 上次产出额度时的 playedAccum 快照
			courseCover: '',        // 课程封面（课时没有封面时的兜底）
			videoCovers: {},        // 课时封面表：{ [videoId]: coverUrl }（播放器封面优先取它）
			initialTime: 0,
			// ===== 本地缓存（App 端，见 utils/videoCache.js）=====
			playingFromCache: false, // 当前播放源是否为本地缓存文件
			onlineUrl: '',           // 当前课时的在线地址（缓存失效时回落用）
			cacheSource: null,       // 当前课时的可缓存 MP4 源（null = 不缓存）
			cacheRequested: false,   // 本课时是否已触发过缓存下载
			trialLimit: 0,           // 试看上限（秒，>0 表示试看中 → 不缓存）
		}
	},
	computed: {
		// 视频时长由接口字段确定，不从视频元数据获取
		// 进度条**按真实播放进度**（不做「到达片尾即跳满」的短路，避免「100% 但视频还在播」）；
		// 播完 / 重进已完成课程 / 达标且未播放时，watchedTime 会被补满到 duration
		progressPercent() {
			let duration = this.course.duration || 0;
			if (!duration) return 0;
			let p = Math.floor((this.watchedTime / duration) * 100);
			return p > 100 ? 100 : p;
		},
		// 缓存键：记录谁(_uid)的什么课程(_courseId)进度
		storageKey() {
			return STORAGE_KEY_PREFIX + this.uid + '_' + this.course.id;
		},
		// 播放器封面：优先「当前课时」自己的封面（详情 chapters[].videos[].cover_image），
		// 缺省回落课程封面 —— 课时封面与课程封面可能是两张不同的图，
		// 播放器应显示"当前这个视频"的封面（videoId 变化时封面自动跟着变）
		posterUrl() {
			return this.videoCovers[this.videoId] || this.courseCover || '';
		}
	},
	onLoad(options) {
		if (options.id) {
			this.course.id = parseInt(options.id) || 1;
		}
		// 列表页带入的分销入驻状态（1签署/2待培训/3待考试/4考试通过/5已注册）
		this.distStatus = parseInt(options && options.status) || 0;
		// #ifdef APP-PLUS
		this.isApp = true;
		// #endif
		this.getUid();
		this.getCourseDetail();
	},
	// 说明：不在 onReady 里创建 videoContext —— 视频元素是 v-if（拿到 play_url 后才渲染），
	// 此时可能尚未挂载，App 端用未绑定的上下文调 seek/pause 会静默失效；统一走 getVideoContext()
	onShow() {
		// 课程详情已加载时刷新进度（从缓存恢复）
		if (this.course.duration > 0) {
			this.loadProgress();
		}
	},
	onHide() {
		// 页面隐藏时保存（切换tab、跳转其他页面等）
		this.saveProgress(true);
		this.clearSyncTimer();
		// 停止观看计时：切后台/切 tab 期间不计入真实观看时长（回到前台由 timeupdate 兜底起表）
		this.tickAt = null;
		this.hasSeeked = false;
	},
	onUnload() {
		// 页面销毁时保存进度（返回、关闭页面等）
		this.saveProgress(true);
		this.clearSyncTimer();
		this.tickAt = null;
		clearTimeout(this.restoreTimer);
		clearTimeout(this.seekTipTimer);
		clearTimeout(this.resumeTimer);
		// 恢复竖屏，防止在全屏状态下退出
		// #ifdef APP-PLUS
		if (this.isFullscreen) {
			plus.screen.lockOrientation('portrait');
		}
		// #endif
	},
	methods: {
		back() {
			// 培训引导弹窗展示中：屏蔽返回，强制用户先点「去考试」
			// （App 端标题栏用的是 cover-view，原生层级在弹窗遮罩之上，遮罩盖不住它，只能在此拦截）
			if (this.trainingTipShown && this.$refs.confirm && this.$refs.confirm.visible) return;
			// 离开前先落盘/上报；这中间任何异常都不能挡住返回（否则表现为「点返回没反应」）
			try {
				this.saveProgress(true);
				// 培训已完成（学完最后一节）：改弹窗引导进入考试 —— 等用户选完再决定是否返回
				// （「去考试」= 直接进考试页），不能先 navigateBack 再弹
				if (this.pendingTraining && this.showTrainingTip(true)) return;
				// 其余待发提示（课程学习完成）仍是 toast
				this.flushPendingToast();
			} catch (err) {
				console.error('返回前保存进度失败', err);
			}
			uni.navigateBack();
		},

		// 是否已通过考试（入驻状态 ≥4：4=考试通过待注册、5=已注册；由列表页带入）
		isExamDone() {
			return this.distStatus >= 4;
		},

		// ===== 播放器上下文 / 拖动拦截 =====
		// 视频上下文：video 元素是 v-if（拿到 play_url 才渲染），onReady 时可能还没挂载 →
		// 按需创建；换源后置空重建，避免 App 端拿到未绑定的上下文（seek/play/pause 静默失效）
		getVideoContext() {
			if (!this.videoContext) {
				this.videoContext = uni.createVideoContext('courseVideo', this);
			}
			return this.videoContext;
		},
		// 「未观看的部分不能跳过」提示（去重：同一次拖动/连续纠正里只弹一次）
		showSeekTip() {
			if (this.seekTipShown) return;
			this.seekTipShown = true;
			uni.showToast({ title: '未观看的部分不能跳过', icon: 'none' });
			clearTimeout(this.seekTipTimer);
			this.seekTipTimer = setTimeout(() => {
				this.seekTipShown = false;
			}, SEEK_TIP_MS);
		},
		// 把播放位置拉回已观看位置。
		// App 端真机结论（决定了这里的写法）：
		//  ① 位置是否真的回去只能靠 timeupdate 校验（暂停期间可能不触发）→
		//     后续 timeupdate 仍越界就再纠正一次；超过 RESTORE_MAX_TRIES 次则放弃纠正，
		//     但一定要把播放器恢复成可播放状态（绝不能留在暂停态，否则整页不可用）；
		//  ② 首选「不停播」快路径：pause() 会把原生的缓冲/解码一起停掉，
		//     恢复播放后要重新缓冲，真机表现为「进度条显示在播放，画面却卡住 1~3 秒」；
		//     播放中 seek 则缓冲不中断（回跳点是刚播过的位置，基本都还在缓冲区内），几乎瞬时生效；
		//  ③ 只有快路径没纠正确（窗口过后 timeupdate 仍越界）才退回稳妥路径：
		//     先 pause() 再 seek()（暂停态 seek 最准），等 RESTORE_SETTLE_MS 后恢复播放，
		//     并校验 isPlaying 重试（resumePlay，play() 可能被原生状态吞掉）。
		// allowFast=false：播放器实际已停（如 ended）时不要走快路径，直接走稳妥路径
		startRestore(playAfter = true, allowFast = true) {
			if (this.restoreTries >= RESTORE_MAX_TRIES) {
				this.restoreTries = 0;
				this.isSeeking = false;
				if (playAfter) this.resumePlay();
				return;
			}
			this.restoreTries += 1;
			this.restorePlay = playAfter;
			this.isSeeking = true;
			const video = this.getVideoContext();
			const fast = allowFast && this.restoreTries === 1 && this.isPlaying;
			const target = Math.floor(this.watchedTime); // 参数取整（App 端要求整数）
			if (!fast) video.pause(); // 暂停状态下 seek 才准确
			video.seek(target);
			clearTimeout(this.restoreTimer);
			this.restoreTimer = setTimeout(() => {
				this.isSeeking = false;
				// 快路径下播放没被打断就不用再 play()（多余的 play 也会顿一下）
				if (this.restorePlay && !this.isPlaying) this.resumePlay();
			}, fast ? RESTORE_FAST_SETTLE_MS : RESTORE_SETTLE_MS);
		},
		// 恢复播放：play() 可能被原生状态吞掉 → 校验 isPlaying 并重试
		resumePlay() {
			let n = 0;
			const tryPlay = () => {
				if (this.isPlaying || n >= RESUME_MAX_TRIES) return;
				n += 1;
				this.getVideoContext().play();
				clearTimeout(this.resumeTimer);
				this.resumeTimer = setTimeout(tryPlay, RESUME_RETRY_MS);
			};
			tryPlay();
		},
		// 获取当前用户 uid（用于本地缓存隔离，记录"谁"）
		getUid() {
			let userInfo = uni.getStorageSync('vuex_user');
			if (userInfo && (userInfo.id || userInfo.uid)) {
				this.uid = userInfo.id || userInfo.uid;
				return;
			}
			// 本地无 uid 时请求一次用户信息
			getRequest(getUserInfo).then(res => {
				if (res.data.code == 0) {
					let info = res.data.data.info || {};
					this.uid = info.id || info.uid || 0;
					uni.setStorageSync('vuex_user', info);
					// 同步 IM 访问权限（im_status：0 关闭 / 1 开启）
					this.$store.commit('setImStatus', info.im_status);
				}
			});
		},
		// 课程详情（新契约：封面为对象、无 video_url；播放地址改由 play/info 获取）
		getCourseDetail() {
			getRequest(openClassDetail, { id: this.course.id }).then(res => {
				if (res.data.code != 0) {
					uni.showToast({ title: res.data.msg || '课程加载失败', icon: 'none' });
					return;
				}
				let d = res.data.data || {};
				let cover = d.cover_image || {};
				this.course = {
					id: d.id,
					name: d.title || '',
					cover: cover.url || d.cover_image_url || '',
					videoUrl: '',
					intro: d.intro || '',
					duration: d.duration || 0,
					learnedDuration: 0,
					learningStatus: parseInt(d.learning_status) || 0
				};
				// 接口标记本课程已完成（learning_status=2）
				if (this.course.learningStatus === 2) {
					this.courseCompleted = true;
				}
				// 播放器封面数据：课程封面兜底 + 各课时封面表（播放器优先用「当前课时」的封面）
				this.courseCover = cover.url || d.cover_image_url || '';
				this.videoCovers = this.buildVideoCovers(d);
				// 默认课时：正在学习的课时 → 否则第一章第一个视频
				this.videoId = this.getDefaultVideoId(d);
				this.applyCacheThenLoad();
			});
		},
		// 各课时封面表：{ [videoId]: coverUrl }（详情 chapters[].videos[].cover_image）
		buildVideoCovers(d) {
			let map = {};
			let chapters = (d && d.chapters) || [];
			for (let i = 0; i < chapters.length; i++) {
				let videos = chapters[i].videos || [];
				for (let j = 0; j < videos.length; j++) {
					let v = videos[j];
					let c = v.cover_image || {};
					if (v.id && c.url) map[v.id] = c.url;
				}
			}
			return map;
		},
		// 默认课时 id（current_video → 首个可用课时）
		// ⚠️ 必须校验 current_video.video_id 仍存在于 chapters[].videos[]：
		// 后台「更换视频」若为「删旧课时 + 新建」，video_id 会变化，但 user_video_progress
		// 残留的旧 id 仍会被详情接口推导进 current_video（推导未关联已删课时）→
		// 直接拿它调 play/info 会返回 40103「视频不存在」，页面黑屏无法播放。
		// 校验不通过即视为失效，回落第一个可用课时。
		getDefaultVideoId(d) {
			let chapters = (d && d.chapters) || [];
			let validIds = [];
			let firstId = 0;
			for (let i = 0; i < chapters.length; i++) {
				let videos = chapters[i].videos || [];
				for (let j = 0; j < videos.length; j++) {
					let id = videos[j] && videos[j].id;
					if (!id) continue;
					validIds.push(String(id));
					if (!firstId) firstId = id;
				}
			}
			let cvId = d && d.current_video && d.current_video.video_id;
			if (cvId && validIds.indexOf(String(cvId)) > -1) {
				return cvId;
			}
			return firstId;
		},
		// 先取播放地址，再决定播放源（本地缓存优先）
		applyCacheThenLoad() {
			if (!this.videoId) {
				// 无课时：仅展示课程信息
				this.loadProgress();
				this.fillCompletedProgress();
				return;
			}
			getRequest(openClassPlayInfo, { video_id: this.videoId }).then(res => {
				if (res.data.code != 0) {
					// 40101/40102/40104 等：无权限，直接提示
					uni.showToast({ title: res.data.msg || '暂无播放权限', icon: 'none' });
					return;
				}
				let info = res.data.data || {};
				let remoteUrl = info.play_url || '';
				this.videoId = info.video_id || this.videoId;
				this.nextVideo = (info.next_video && info.next_video.id) ? info.next_video : null;
				// 视频时长（秒）作为进度分母，course.duration 兜底
				if (info.duration) this.course.duration = info.duration;
				let playUrl = remoteUrl;
				let fromCache = false;
				let cached = null;
				// 试看上限（>0 = 试看中，未解锁不缓存）
				this.trialLimit = parseInt(info.trial_limit) || 0;
				// 播放源：App 端同 video_id 命中本地缓存 → 直接播本地文件（省流量）
				// 缓存源解析：非 MP4（如 HLS 的 m3u8）返回 null → 本次不缓存，行为与未加缓存时一致
				this.onlineUrl = remoteUrl;
				this.cacheSource = pickCacheSource(info);
				this.cacheRequested = false;
				// #ifdef APP-PLUS
				cached = getCachedIndex(this.videoId);
				if (cached && cached.path) {
					const localUrl = localPlayUrl(cached.path);
					if (localUrl) {
						playUrl = localUrl;
						fromCache = true;
					} else {
						// 路径转换失败：清掉无效索引，走在线
						clearCached(this.videoId);
						cached = null;
					}
				}
				// #endif
				this.playingFromCache = fromCache;
				this.course.videoUrl = playUrl;
				// 索引命中本地文件：异步校验文件真实存在，缺失则清索引并回落在线
				if (fromCache) this.verifyCacheFile(this.videoId, cached.path);
				// 换源：置空上下文，下一次使用时重新绑定到已挂载的 video 元素
				// （避免 App 端沿用旧/未绑定的上下文，导致 seek/pause 静默失效）
				this.videoContext = null;
				// 断点位置：接口 resume_position（秒）
				let resume = parseInt(info.resume_position) || 0;
				this.watchedTime = resume;
				this.currentTime = resume;
				this.lastSavedWatchedTime = resume;
				// 观看计时/累计复位（课时从零开始）
				this.watchAccum = 0;
				this.tickAt = null;
				this.initialTime = resume > 0 ? Math.floor(resume) : 0;
				this.hasSeeked = false;
				// 缓存与接口已学时长同步
				this.loadProgress();
				// 已完成课程：进度补满（避免「已完成却显示 96%」）
				this.fillCompletedProgress();
				// 上报基准复位：以本次进入时的已采纳位置为起点（观看增量只在此基础上累加）
				this.reportedWatchedTime = this.watchedTime;
				// 已完成课程：从 0 开始播放（重新学习；否则一进来就停在结尾）
				if (this.courseCompleted) {
					this.currentTime = 0;
					this.initialTime = 0;
					this.hasSeeked = false;
				}
				// 位置推进额度复位（每次进入/换课时）
				this.playedAccum = 0;
				this.budgetAt = 0;
				this.posBudget = 0;
			});
		},

		// ===== 本地缓存（App 端，实现见 utils/videoCache.js）=====
		// 索引命中后校验文件是否真的在（可能被用户/系统清理）：
		// 不在 → 清无效索引；若仍在播这个课时 → 回落在线播放
		verifyCacheFile(videoId, path) {
			cachedFileExists(path).then(ok => {
				if (ok) return;
				clearCached(videoId);
				if (this.videoId !== videoId) return; // 已切课时：只清索引
				this.playingFromCache = false;
				if (this.onlineUrl) this.reloadSrc(this.onlineUrl, this.currentTime);
			});
		},
		// 换播放源并保持当前位置（先置空让 <video> 重建，再赋新地址）：
		// 本地缓存失效回落在线时使用
		reloadSrc(url, keep) {
			if (!url) return;
			this.course.videoUrl = '';
			this.videoContext = null;
			this.$nextTick(() => {
				this.initialTime = Math.max(0, Math.floor(keep || 0));
				this.hasSeeked = false;
				this.course.videoUrl = url;
			});
		},
		// 后台静默缓存当前课时（App 端）：
		// - 真正开始播放后才触发（避免「点开就退」也下载整段视频）
		// - 试看课时不缓存（未解锁不落盘）；播放本地文件时无需再下；非 MP4 源不缓存
		maybeCache() {
			// #ifdef APP-PLUS
			if (this.playingFromCache || this.cacheRequested) return;
			if (this.trialLimit > 0) return;
			const source = this.cacheSource;
			if (!source || !source.url) return;
			this.cacheRequested = true;
			downloadVideo(this.videoId, source.url, source.quality).catch(() => { });
			// #endif
		},
		// 加载本地缓存进度（与接口断点位置同步）
		loadProgress() {
			let local = uni.getStorageSync(this.storageKey);
			if (local) {
				try {
					let data = JSON.parse(local);
					// 取缓存与接口位置的最大值，避免任一侧回退
					this.watchedTime = Math.max(data.watchedTime || 0, this.watchedTime || 0);
					this.currentTime = data.currentTime || this.watchedTime;
					if (data.completed) {
						this.courseCompleted = true;
					}
					// 同步上次保存的已观看时长
					this.lastSavedWatchedTime = this.watchedTime;
				} catch (e) {
					this.lastSavedWatchedTime = this.watchedTime;
				}
			} else {
				this.saveCache();
			}
			// 设置视频初始播放位置（initial-time 在 src 变化时生效）
			this.initialTime = Math.floor(this.currentTime);
			this.hasSeeked = false;
		},
		// 保存缓存到本地（记录：谁、什么课程、进度多少）
		saveCache() {
			let data = {
				uid: this.uid,
				courseId: this.course.id,
				currentTime: this.currentTime,
				watchedTime: this.watchedTime,
				completed: this.courseCompleted,
				updateTime: Date.now()
			};
			uni.setStorageSync(this.storageKey, JSON.stringify(data));
			// 记录上次保存的已观看时长，用于暂停时判断是否需要保存
			this.lastSavedWatchedTime = this.watchedTime;
		},
		// 保存缓存 + 同步接口（sync=true 时调用同步学习进度接口）
		saveProgress(sync = false) {
			// 课程已完成不再同步缓存和接口
			if (this.courseCompleted) return;
			// 用户未观看不保存，避免刷新时写入空进度
			if (this.watchedTime <= 0) return;
			this.saveCache();
			if (sync) {
				this.syncProgressToServer('exit');
			}
		},
		// 完成课程学习
		// - atEnd=false：播放位置到达片尾（服务端通道③）→ 本地即时置完成态，并**立即补报一次真实 position**
		//   （event=heartbeat、is_finish=0，is_finish=0 不影响通道②③），由服务端判定并回传 completed/learning_status；
		// - atEnd=true ：视频自然结束（服务端通道①）→ 上报 event=finish & is_finish=1。
		// 只做「状态」：完成态 +（播完时）进度补满 + 上报 + 停心跳；
		// 「事件提示」不在此弹，由 flushPendingToast 在视频已停时统一给出。
		finishCourse(atEnd = false) {
			let duration = this.course.duration || this.watchedTime;
			if (atEnd) {
				// 自然播完：进度补满（此后进度条 100% 与「不再播放」一致）
				this.watchedTime = duration;
				this.currentTime = duration;
			}
			if (this.courseCompleted) {
				// 已在片尾通道完成过：仅按需补一次「自然结束」上报
				if (atEnd) {
					this.saveCache();
					this.syncProgressToServer('finish', 1);
				}
				return;
			}
			// 先上报（此刻 courseCompleted 仍为 false，避免被「已完成不再同步」拦掉）
			if (atEnd) {
				this.syncProgressToServer('finish', 1);
			} else {
				// 到达片尾：立刻补报当前真实位置，不等 5 秒心跳
				this.syncProgressToServer('heartbeat');
			}
			this.courseCompleted = true;
			this.pendingFinish = true;
			// 置完成态后再写缓存，避免缓存里 completed=false
			this.saveCache();
			// 完成后停止定时同步
			this.clearSyncTimer();
		},
		// 已完成课程：把进度补满（仅在「未计时（未播放中）」时调用，
		// 避免出现「进度 100% 但视频还在播」）
		fillCompletedProgress() {
			if (!this.courseCompleted || this.tickAt) return;
			let duration = this.course.duration || 0;
			if (duration <= 0 || this.watchedTime >= duration) return;
			this.watchedTime = duration;
			this.saveCache();
		},
		// 「视频已停」判定：自然播放结束，或暂停在片尾线之后；
		// 正在播放时返回 false（引导弹窗不盖在播放中的视频上，与原有设计一致）
		isStoppedAtEnd() {
			if (this.isPlaying) return false;
			if (this.videoEnded) return true;
			let duration = this.course.duration || 0;
			return duration > 0 && isVideoFinished(this.watchedTime, duration);
		},
		// 培训引导的补发时机：上报响应晚于「视频已停」时（见 syncProgressToServer）立即补弹，
		// 避免「看完开班课不弹、点返回才弹」
		flushTrainingTipIfStopped() {
			if (!this.pendingTraining || this.trainingTipShown) return;
			if (!this.isStoppedAtEnd()) return;
			this.showTrainingTip();
		},
		// 统一发射待发提示：只在「视频已停」的时刻调用（播放结束 / 返回）
		// （培训完成的引导已改为弹窗，见 showTrainingTip；这里只剩「课程学习完成」toast）
		flushPendingToast() {
			if (this.pendingFinish) {
				this.pendingFinish = false;
				this.finishToastShown = true;
				uni.showToast({ title: '课程学习完成', icon: 'none' });
			}
		},
		/**
		 * 「培训完成 → 进入考试」引导弹窗（仅本页弹一次）
		 * 按钮与列表页一致：稍后再考 / 去考试
		 * @param {boolean} afterBack 本次是否由「返回」触发：稍后再考时继续执行返回动作
		 * @returns {boolean} 是否已弹出（false = 无待发培训提示/已弹过，调用方按原逻辑继续）
		 */
		showTrainingTip(afterBack = false) {
			if (this.trainingTipShown) return false;
			// 已通过考试（列表页带入的入驻状态 ≥4）：此时学的是新上的课程，
			// 只需提示「课程学习完成」（pendingFinish 走 toast），不再引导进入考试
			if (this.isExamDone()) {
				this.pendingTraining = false;
				return false;
			}
			if (!this.pendingTraining) return false;
			this.trainingTipShown = true;
			// 与「课程学习完成」只出一处提示：培训引导信息量更大，吃掉完成提示
			this.pendingTraining = false;
			this.pendingFinish = false;
			this.finishToastShown = true;
			// 打标：返回列表页时不再重复弹同一引导（见 utils/openClass.js）
			markExamTipShown();
			// 若「课程学习完成」toast 已先弹出（响应晚于 ended 的补发场景），用引导弹窗取代它
			uni.hideToast();
			const points = parseInt(this.grantedPoints) || 0;
			this.$refs.confirm.open({
				title: '温馨提示',
				content: points > 0
					? `您已完成开班课的学习，获得${points}积分`
					: '您已完成开班课的学习',
				// 只保留「去考试」+ 点屏幕不消失：强制用户先去考试
				showCancel: false,
				maskClick: false,
				confirmText: '去考试'
			}).then(ok => {
				if (ok) {
					uni.navigateTo({ url: '/pages/my/distributor/exam' });
					return;
				}
				// 兜底（弹窗被外部关闭）：若本次是「返回」触发的弹窗，继续完成返回
				if (afterBack) uni.navigateBack();
			});
			return true;
		},
		// 心跳：缓存 + 上报（event=heartbeat）；暂停/退出/结束由各自分支补报
		heartbeat() {
			if (this.courseCompleted || this.watchedTime <= 0) return;
			this.saveCache();
			this.syncProgressToServer('heartbeat');
		},
		// ===== 真实观看时长计时（防倍速：按墙钟秒数累计，与播放倍速无关）=====
		// tickAt 有值即「正在计时」（播放中）；暂停/缓冲/切后台由各事件停表
		startWatchTick() {
			this.tickAt = Date.now();
		},
		// 结算本次增量（秒）：已按服务端限幅 ≤60，未上报的余数滚入下次不丢。
		// ⚠️ 增量不得超过「已采纳位置」的推进量：列表/详情的进度 = 服务端 `watched_duration / duration`，
		// 而 `watched_duration` 正是 `duration_delta` 的累加值。App 端拖动用的是原生进度条
		// （页面收不到任何 slider 事件），拖动那几秒、回跳纠正的暂停/seek 窗口都会被墙钟算成
		// 「观看」→ 拖得越多进度越大。位置没推进（拖动/缓冲/回跳/切后台）就不该产生观看秒数，
		// 因此这里按位置推进量封顶（不足 1 秒的余数留在 watchAccum，等位置真的推进后再上报）。
		settleWatchTick() {
			if (this.tickAt) {
				let sec = (Date.now() - this.tickAt) / 1000;
				this.watchAccum += sec;
				this.playedAccum += sec; // 位置推进额度只认「真实播放秒数」
				this.tickAt = Date.now();
			}
			let delta = clampDelta(this.watchAccum);
			let allow = this.watchedTime - this.reportedWatchedTime;
			if (allow < 0) allow = 0;
			if (delta > allow) delta = Math.floor(allow);
			this.watchAccum -= delta;
			return delta;
		},
		// 停表（累计值保留，等待下一次上报结算）
		stopWatchTick() {
			if (this.tickAt) {
				let sec = (Date.now() - this.tickAt) / 1000;
				this.watchAccum += sec;
				this.playedAccum += sec; // 同上：暂停/切后台期间不产出额度
				this.tickAt = null;
			}
		},
		// 丢弃当前计时段（这段秒数不计入观看时长，也不产出位置额度）：
		// 用于「已识别为拖动跳变」的窗口——用户并没有真的看这段内容
		discardWatchTick() {
			this.tickAt = null;
		},
		// 当前累计真实播放秒数（含正在计时的这一段）
		playedSeconds() {
			return this.playedAccum + (this.tickAt ? (Date.now() - this.tickAt) / 1000 : 0);
		},
		// 结算并返回当前「位置推进额度」（令牌桶，单位秒）：
		// 真实播放期间按 POS_MAX_RATE 产出，上限 POS_BUDGET_MAX；
		// 暂停/切后台（tickAt 为空）不产出额度。
		posBudgetNow() {
			let played = this.playedSeconds();
			let sec = played - this.budgetAt;
			if (sec > 0) {
				this.budgetAt = played;
				this.posBudget = Math.min(this.posBudget + sec * POS_MAX_RATE, POS_BUDGET_MAX);
			}
			return this.posBudget;
		},
		// 同步学习进度到服务端
		// event: heartbeat 心跳 / pause 暂停 / exit 退出 / seek 拖拽 / finish 自然结束
		syncProgressToServer(event = 'heartbeat', isFinish = 0) {
			if (!this.videoId || !this.course.id) return;
			// 课程已完成不再同步（完成上报除外）
			if (this.courseCompleted && event !== 'finish') return;
			let delta = event === 'heartbeat' || event === 'exit' || event === 'pause' || event === 'finish'
				? this.settleWatchTick()
				: 0;
			let position = isFinish === 1
				? Math.floor(this.course.duration || this.watchedTime)
				: Math.floor(this.watchedTime);
			// 本次上报的位置即下一次「观看增量封顶」的基准（见 settleWatchTick）
			this.reportedWatchedTime = this.watchedTime;
			let params = {
				video_id: this.videoId,
				course_id: this.course.id,
				position: position,
				duration_delta: delta,
				event: event
			};
			if (isFinish === 1) params.is_finish = 1;
			postRequest(openClassProgressReport, params).then(res => {
				if (res.data.code == 0 && res.data.data) {
					let d = res.data.data;
					// 完课积分（未发放为 0、幂等不重复）→ 培训完成弹窗里展示「获得 X 积分」
					let points = parseInt(d.points_granted) || 0;
					if (points > 0) this.grantedPoints = points;
					// 区分「课时（视频）完成」与「课程完成」（接口 §3.2）：
					// 视频级 video_completed / video_status=2；课程级 course_completed / learning_status=2。
					// 开班课为单视频：只有整门课完成才提示「课程学习完成」，课时级完成不弹提示。
					let courseDone = !!(d.course_completed || d.learning_status === 2);
					if (courseDone) {
						this.courseCompleted = true;
						// 非播放中（暂停/已退出）时补满进度；播放中保持真实进度
						this.fillCompletedProgress();
						// 只记「待发提示」：此刻视频可能还在播，等播放结束/返回时再弹（见 flushPendingToast）
						if (!this.finishToastShown) {
							this.pendingFinish = true;
						}
					}
					// 培训完成联动（后端自动推进分销入驻步骤）
					if (d.training_done) {
						this.pendingTraining = true;
						// 注意：培训完成通常随「自然结束」上报（is_finish=1）的响应才回来，
						// 而 onEnded 中的引导判定是同步执行的、早于本响应 → 若此刻视频已停，
						// 这里立即补发引导弹窗，避免要等用户点「返回」才弹（见 flushTrainingTipIfStopped）
						this.flushTrainingTipIfStopped();
					}
				}
			}).catch(err => {
				console.error('同步学习进度失败', err);
			});
		},
		// 启动定时同步（每 5 秒缓存 + 上报心跳）
		startSyncTimer() {
			this.clearSyncTimer();
			this.syncTimer = setInterval(() => {
				this.heartbeat();
			}, 5000);
		},
		clearSyncTimer() {
			if (this.syncTimer) {
				clearInterval(this.syncTimer);
				this.syncTimer = null;
			}
		},
		// 用户点击播放
		onPlay() {
			this.isPlaying = true;
			// 重新播放（含已完成课程从头重播）：清除「已结束」标记
			this.videoEnded = false;
			// 播放开始 → 后台静默缓存本课时（试看/非 MP4/已缓存 会自动跳过，见 maybeCache）
			this.maybeCache();
			// 课程已完成：从头重新播放，不启动进度同步
			if (this.courseCompleted) {
				// 已完成时 currentTime 在结尾，重置为 0 并 seek 到开头
				if (this.currentTime > 0) {
					this.isSeeking = true;
					this.getVideoContext().seek(0);
					this.currentTime = 0;
					this.hasSeeked = true;
					setTimeout(() => {
						this.isSeeking = false;
					}, 500);
				}
				return;
			}
			// 启动观看计时（防倍速：按墙钟秒数累计）
			if (!this.tickAt) this.startWatchTick();
			// 兜底：如果 initial-time 未生效（如 onShow 回到页面时 src 未变），手动 seek 到上次位置
			if (!this.hasSeeked && this.currentTime > 0) {
				this.isSeeking = true;
				this.getVideoContext().seek(this.currentTime);
				this.hasSeeked = true;
				// seek 是异步的，延迟恢复以跳过 seek 过程中的 timeupdate
				setTimeout(() => {
					this.isSeeking = false;
				}, 500);
			}
			// 启动定时同步
			if (!this.syncTimer) {
				this.startSyncTimer();
			}
		},
		// 播放进度更新
		onTimeUpdate(e) {
			// 缓冲结束恢复播放不一定再触发 play 事件，这里兜底起表（否则这段观看时长会漏计）；
			// 回跳纠正期间（isSeeking）不起表：拖动/seek 那一段不是观看
			if (!this.courseCompleted && !this.tickAt && !this.isSeeking) this.startWatchTick();
			if (this.isSeeking) return;
			let time = (e && e.detail && e.detail.currentTime) || 0;
			// 位置可信度校验（防拖动/防快进/防刷学习进度）：
			// 位置只能推进「额度桶里剩的额度 + 容差」（额度只由真实播放时间产出，见 posBudgetNow）。
			// 拖动没有真实播放时间支撑 → 判定为拖动：提示 + 回跳，并且**不采纳**这个位置
			// （watchedTime / currentTime 都不动、额度也不消耗），
			// 所以拖出来的位置既不会写进学习进度、也不会被上报给服务端；
			// 即使回跳失败、原生播放器继续在拖动后的位置播放，上报的 position 也停在被拖动前的值。
			let advance = time - this.watchedTime;
			if (!this.courseCompleted && advance > this.posBudgetNow() + POS_SLACK_S) {
				// 这一段（从上次计时锚点到识别出拖动）整体丢弃：App 端拖的是原生进度条，
				// 页面没有 slider 事件、只能在这里识别，不能把它当成观看时长上报
				this.discardWatchTick();
				this.showSeekTip();
				this.startRestore(true);
				return;
			}
			// 位置可信：消耗额度（只看前进量；后退不返还，避免「先退回再往前拖」攒额度）
			if (advance > 0) this.posBudget = Math.max(0, this.posBudget - advance);
			// 重置拖动纠正计数；watchedTime（= 上报的 position）只在这里增长
			this.restoreTries = 0;
			this.currentTime = time;
			if (time > this.watchedTime) {
				this.watchedTime = time;
			}
			// 到达片尾判定（与服务端通道③一致：剩余 ≤ min(5秒, 时长×5%)）：
			// 本地即时置完成态并补报一次真实 position，不再等 ended；
			// 防快进已保证此处是自然播放到达，片尾几秒内退出/息屏也不会漏记。
			if (!this.courseCompleted && isVideoFinished(this.watchedTime, this.course.duration)) {
				this.finishCourse();
			}
		},
		// 用户暂停：仅当进度有变化时才更新缓存和补报（event=pause，不再误报为 exit）
		onPause() {
			this.isPlaying = false;
			// 先停表：暂停期间不计入真实观看时长（累计值保留，由下面的上报结算）
			this.stopWatchTick();
			// 暂停在片尾线之后（未触发 ended）：培训引导在此补弹，避免必须点「返回」才提示；
			// 仅在已达片尾时生效，普通中途暂停不受影响（见 isStoppedAtEnd）
			this.flushTrainingTipIfStopped();
			// 拖动纠正引起的暂停（isSeeking）不是用户暂停：不写缓存、不上报，
			// 避免「拖一下进度条」顺带触发一次进度上报
			if (this.isSeeking) return;
			// 当前进度与上次保存的一致（误差小于 1 秒），不更新缓存也不同步接口
			if (Math.abs(this.watchedTime - this.lastSavedWatchedTime) < 1) return;
			// 课程已完成不再同步（完成上报除外）
			if (this.courseCompleted || this.watchedTime <= 0) return;
			this.saveCache();
			this.syncProgressToServer('pause');
			// 暂停不算「视频已停」的提示时机（用户可能只是离开一下），不 flushPendingToast
		},
		// 视频播放结束：上报「自然结束」（is_finish=1），并在视频已停时给出提示
		onEnded() {
			// 视频已停（自然结束）：置停播放态并打标，供「视频已停」时机判定使用
			this.isPlaying = false;
			this.videoEnded = true;
			this.stopWatchTick();
			let duration = this.course.duration || this.currentTime || this.watchedTime;
			// 拖动到结尾但未观看足够（未达片尾线）→ 回退到已观看位置
			if (!this.courseCompleted && duration > 0 && !isVideoFinished(this.watchedTime, duration)) {
				this.showSeekTip();
				this.startRestore(true, false); // ended 时播放器已停，直接走稳妥路径
				return;
			}
			// 自然结束：进度补满 + 上报 event=finish & is_finish=1（服务端通道①，幂等）
			this.finishCourse(true);
			// 视频已停：完成/培训提示在此统一给出，避免「视频还在播就提示完成」
			// 培训完成（学完最后一节）→ 弹窗引导进入考试；否则走「课程学习完成」toast
			if (!this.showTrainingTip()) this.flushPendingToast();
		},
		// 全屏切换
		onFullscreenChange(e) {
			this.isFullscreen = e.detail.fullScreen;
			// #ifdef APP-PLUS
			if (this.isFullscreen) {
				// 进入全屏，切换为横屏
				plus.screen.lockOrientation('landscape');
			} else {
				// 退出全屏，恢复竖屏
				plus.screen.lockOrientation('portrait');
			}
			// #endif
		},
		// 视频缓冲等待
		onWaiting() {
			// 可在此添加加载提示
		},
		// 播放错误
		handleVideoError(e) {
			// 未拿到有效视频地址时不提示（避免空 src 初始化误报）
			if (!this.course.videoUrl) return;
			// 本地缓存文件损坏/被清：清索引并回落在线播放（否则用户会卡在「播放失败」）
			if (this.playingFromCache) {
				clearCached(this.videoId);
				this.playingFromCache = false;
				if (this.onlineUrl) {
					this.reloadSrc(this.onlineUrl, this.currentTime);
					return;
				}
			}
			uni.showToast({ title: '视频播放失败', icon: 'none' });
		}
	}
}
</script>

<style lang="less" scoped>
page {
	background: #f5f5f5;
}

.study-detail-page {
	min-height: 100vh;
	display: flex;
	flex-direction: column;


	.detail-scroll {
		flex: 1;
	}

	.detail-content {
		padding-bottom: 40rpx;
	}

	.video-wrapper {
		width: 100%;
		background: #000;

		.course-video {
			width: 100%;
			height: 422rpx;
			display: block;
		}
	}

	.course-section {
		background: #ffffff;
		padding: 30rpx;
		margin-bottom: 20rpx;

		.course-name {
			font-size: 34rpx;
			font-weight: 600;
			color: #333333;
			line-height: 48rpx;
			word-break: break-all;
			margin-bottom: 24rpx;
		}

		.course-progress {
			display: flex;
			align-items: center;

			.progress-label {
				font-size: 26rpx;
				color: #666666;
				margin-right: 16rpx;
				flex-shrink: 0;
			}

			.progress-bar {
				flex: 1;
				height: 10rpx;
				background: #eeeeee;
				border-radius: 5rpx;
				overflow: hidden;

				.progress-fill {
					height: 100%;
					background: linear-gradient(90deg, #ff8345 0%, #ff5500 100%);
					border-radius: 5rpx;
					transition: width 0.3s ease;
				}
			}

			.progress-text {
				font-size: 26rpx;
				color: #ff5500;
				margin-left: 16rpx;
				flex-shrink: 0;
				min-width: 60rpx;
				text-align: right;
			}
		}
	}

	.intro-section {
		background: #ffffff;
		padding: 30rpx;

		.section-title {
			font-size: 32rpx;
			font-weight: 600;
			color: #333333;
			margin-bottom: 20rpx;
		}

		.intro-content {
			font-size: 28rpx;
			color: #666666;
			line-height: 48rpx;

			:deep(p) {
				margin-bottom: 16rpx;
			}

			:deep(ul) {
				padding-left: 32rpx;
				margin-bottom: 16rpx;
			}

			:deep(li) {
				margin-bottom: 8rpx;
			}
		}
	}
}
</style>
