<template>
	<!--
		课程播放器（方案 §3.1 / 3.4 / 3.5 / 7.2）
		- 取址：GET /api/course/play/info?video_id=  （未播放前只显示课程封面 poster）
		- 上报：POST /api/course/progress/report（heartbeat / seek / pause / exit / finish）
		- 能力：倍速 0.75~3、清晰度切换（本期仅 1 档，入口自动隐藏）、断点续播、试看截断、全屏横屏
		- 演示意义：所有上报都带 duration_delta（本次真实观看增量，≤10 秒）
	-->
	<view class="video-player" :style="{ height: height + 'rpx' }">
		<!-- 未开始：课程封面 + 播放按钮 -->
		<view v-if="!started" class="poster-wrap" @click="startPlay">
			<image v-if="poster" class="poster" :src="poster" mode="aspectFill" />
			<view class="play-btn">
				<view class="triangle"></view>
			</view>
			<view v-if="isTrial" class="trial-tip">试看 {{ Math.floor(trialLimit / 60) }} 分钟</view>
		</view>

		<!-- 已开始但地址未就绪（换源瞬间）：先黑底占位。
		     不能让 <video> 带着空 src 挂载/存在——原生播放器会立刻抛一次 error，
		     表现为「首次点播放先提示播放失败，随后又能正常播放」（handleVideoError 的 !src 判断拦不住，error 是异步派发的） -->
		<view v-else-if="!src" class="video-hold"></view>

		<!-- 播放中 -->
		<video v-else id="courseVideo" ref="courseVideo" class="video" :src="src" :poster="poster" :controls="isApp"
			:show-center-play-btn="isApp" :show-fullscreen-btn="isApp" :show-play-btn="isApp"
			:enable-progress-gesture="isApp" object-fit="contain" @play="onPlay" @pause="onPause"
			@timeupdate="onTimeUpdate" @loadedmetadata="onLoadedMetadata" @ended="onEnded" @waiting="onWaiting"
			@error="handleVideoError" @fullscreenchange="onFullscreenChange"></video>

		<!-- #ifndef APP-PLUS -->
		<!-- 自绘控制条：H5 / 小程序（video 同层渲染，可正常覆盖） -->
		<view v-if="started" class="controls" :class="{ 'is-hidden': !controlsVisible }" @click="onStageTap">
			<!-- 中央播放/暂停 -->
			<view class="center-btn" @click.stop="togglePlay">
				<view v-if="!isPlaying" class="triangle"></view>
				<view v-else class="pause-bars">
					<view class="bar"></view>
					<view class="bar"></view>
				</view>
			</view>

			<!-- 右上角：倍速 / 清晰度 -->
			<view class="top-right" @click.stop="showControls(false)">
				<view class="pill" @click.stop="toggleRatePanel">倍速 {{ rateText }}</view>
				<view v-if="definitions.length > 1" class="pill" @click.stop="toggleDefPanel">{{ currentDefName }}
				</view>
			</view>

			<view v-if="showRatePanel" class="panel rate-panel" @click.stop>
				<view v-for="r in rateOptions" :key="r" class="panel-item" :class="{ 'is-active': rate === r }"
					@click="setRate(r)">{{ r }}x</view>
			</view>
			<view v-if="showDefPanel" class="panel def-panel" @click.stop>
				<view v-for="(d, i) in definitions" :key="i" class="panel-item"
					:class="{ 'is-active': currentDefIdx === i }" @click="switchDefinition(i)">{{ d.name }}</view>
			</view>

			<!-- 底部进度条 -->
			<view class="bottom-bar" @click.stop="showControls(false)">
				<text class="time">{{ positionText }}</text>
				<slider class="slider" :value="sliderValue" :min="0" :max="sliderMax" block-size="12"
					activeColor="#FF5500" backgroundColor="rgba(255,255,255,0.4)" @changing="onSliderChanging"
					@change="onSliderChange" />
				<text class="time">{{ durationText }}</text>
				<view class="fullscreen-btn" @click.stop="toggleFullscreen">
					<view class="fs-corner" :class="{ 'is-fullscreen': isFullscreen }"></view>
				</view>
			</view>

			<view v-if="loading" class="loading">加载中…</view>
			<view v-if="isTrial" class="trial-flag">试看中</view>
		</view>

		<!-- 控制条已隐藏时的点击层：点击视频区域唤出控制条（对齐原生：第一次点击只唤出、不触发播放控制） -->
		<view v-if="started && !controlsVisible" class="tap-layer" @click="showControls()"></view>
		<!-- #endif -->

		<!-- #ifdef APP-PLUS -->
		<!-- App 端：<video> 是原生组件、层级高于 webview，自绘控制条会被盖住 →
		     播放/暂停、进度、时间、全屏由原生 controls 提供（见 :controls / :show-play-btn 等绑定）。
		     「倍速」本期在 App 端隐藏（不渲染浮层）：原生控件显隐事件 controlstoggle 仅微信小程序支持，
		     cover-view 浮层无法与进度条同步显隐；如需在 App 提供，走 subNVue 自绘控制条。 -->
		<!-- #endif -->
	</view>
</template>

<script>
import { coursePlayInfo, courseProgressReport } from '@/api'
// 完课口径（与「开班课」一致，对齐接口 §3.2 通道③）：剩余 ≤ min(5秒, 时长×5%) 即到达片尾
import { isVideoFinished, clampDelta } from '@/utils/courseProgress.js'
import { getRequest, postRequest } from '@/utils/net'
// 视频本地缓存（与「开班课」共用同一份索引/目录，键只认 video_id）
import {
	getCachedIndex, localPlayUrl, cachedFileExists, clearCached,
	pickCacheSource, downloadVideo
} from '@/utils/videoCache.js'

const RATE_OPTIONS = [0.75, 1, 1.5, 2]
const RATE_KEY = 'course_play_rate'
// 控制条自动隐藏延时（对齐原生播放器：播放中 3 秒无操作即隐藏）
const CONTROLS_HIDE_DELAY = 3000
// 换源后自动播放的重试间隔与次数：play() 会被原生状态静默吞掉
// （上一节刚 ended / 换源那一瞬间，表现为「切到下一课时但不自动播放」）
const PLAY_RETRY_MS = 400
const PLAY_RETRY_MAX = 5

export default {
	emits: [
		'complete',
		'error',
		'fullscreen-change',
		'lesson-change',
		'lesson-end',
		'no-permission',
		'play-error',
		'progress',
		'training-done',
		'trial-end',
		'video-complete',
	],

	name: 'CourseVideoPlayer',
	props: {
		// 课程 ID（上报必填）
		courseId: {
			type: [Number, String],
			default: 0
		},
		// 课程封面（未播放时展示）
		poster: {
			type: String,
			default: ''
		},
		// 播放器高度（rpx）。默认 422rpx：在整屏宽（750rpx）下正好是 16:9
		// （750 × 9 / 16 = 421.875）。
		// 注意：这里用固定 rpx 高度 + width:100%，只有播放器宽度等于整屏宽时才是 16:9；
		// 若容器加了左右内边距、或宽度被压窄，比例会失真，此时应传入对应高度。
		height: {
			type: [Number, String],
			default: 422
		}
	},
	data() {
		return {
			started: false,
			isApp: false,            // APP 端：video 为原生组件，改用原生 controls（见 created）
			loading: false,
			videoId: 0,
			videoTitle: '',
			src: '',
			duration: 0,
			position: 0,
			isPlaying: false,
			definitions: [],
			currentDefIdx: 0,
			isTrial: false,
			trialLimit: 0,
			nextVideo: null,
			rate: 1,
			rateOptions: RATE_OPTIONS,
			showRatePanel: false,
			showDefPanel: false,
			videoCtx: null,
			pendingSeek: 0,
			hasSeeked: false,
			watchAccum: 0,           // 待上报的真实观看秒数（防倍速：按墙钟累计）
			tickAt: null,            // 计时锚点（时间戳 ms），null = 未计时
			heartbeatTimer: null,
			playTimer: null,         // 换源后自动播放的重试定时器
			pendingVideoId: 0,       // 待发事件（完成/培训）对应的课时 id（响应到达时的课时，避免归错）
			overEndHandled: false,   // 本次课时是否已按「位置超出接口时长」收尾（防重复触发）
			finished: false,
			isFullscreen: false,
			sliderPreview: -1,
			controlsVisible: true,   // 控制条（进度条 / 播放暂停 / 倍速等）是否可见
			hideTimer: null,
			pendingVideoDone: false, // 课时（视频）完成待发：只更新课时状态，不弹提示
			pendingComplete: false,  // 课程完成待发（视频已停时才通知父页）
			pendingTraining: false,  // 培训达标待发（同上，后发以便展示）
			pendingData: null,       // 待发事件的响应数据（积分等）
			// ===== 本地缓存（App 端，见 utils/videoCache.js）=====
			playingFromCache: false, // 当前播放源是否为本地缓存文件
			onlineUrl: '',           // 当前课时的在线地址（缓存失效时回落用）
			cacheSource: null,       // 当前课时的可缓存 MP4 源（null = 不缓存）
			cacheRequested: false    // 本课时是否已触发过缓存下载（onPlay 会多次触发）
		}
	},
	computed: {
		sliderMax() {
			return this.duration > 0 ? this.duration : 1
		},
		sliderValue() {
			return this.sliderPreview >= 0 ? this.sliderPreview : this.position
		},
		rateText() {
			return this.rate + 'x'
		},
		currentDefName() {
			const d = this.definitions[this.currentDefIdx]
			return d ? d.name : ''
		},
		positionText() {
			return this.formatTime(this.sliderPreview >= 0 ? this.sliderPreview : this.position)
		},
		durationText() {
			return this.formatTime(this.duration)
		}
	},
	watch: {
		// src 变化会重建 <video> 节点（模板里 video 仅在 src 有值时渲染，空 src 走黑底占位）→
		// 重建后丢弃旧的 videoContext，否则播放指令会发到已销毁的节点上
		src() {
			this.videoCtx = null
		}
	},
	created() {
		const saved = uni.getStorageSync(RATE_KEY)
		if (saved) this.rate = parseFloat(saved) || 1
		// #ifdef APP-PLUS
		// App 端 <video> 是原生组件、层级高于 webview，自绘控制条会被视频盖住 →
		// 改用原生 controls（播放/暂停、进度、时间、全屏）；「倍速」入口本期在 App 端隐藏
		this.isApp = true
		// #endif
	},
	beforeUnmount() {
		this.clearHideTimer()
		clearTimeout(this.playTimer)
		this.destroy()
	},
	methods: {
		// ===== 对外方法 =====
		// 预设默认课时（详情加载完成后调用，用户点「播放」时再取址）。
		// 已开始播放后不再覆盖：videoId 决定上报归属，详情刷新（current_video 变化）时若覆盖，
		// 会把「当前还在播的课时」的进度报到别的课时上。
		setDefaultVideo(videoId) {
			if (!videoId || this.started) return
			this.videoId = videoId
		},
		// 播放指定课时（父组件在点击课时 / 点「继续学习」时调用）
		// 注意：这里**不能**先改 this.videoId —— 取址是异步的（约 200~500ms），
		// 这个窗口里若发生 pause/heartbeat/exit 上报，会把「上一课时已播到尾的位置」
		// 记到新课时名下，后端就会把下一个课时标成「已完成」。
		// this.videoId 只在 applyPlayInfo（真正切源成功）时更新。
		playVideo(videoId, seekTo) {
			if (!videoId) return
			this.loadInfo(videoId, seekTo)
		},
		// 设置倍速（外部调用）
		setPlaybackRate(r) {
			this.setRate(r)
		},

		destroy() {
			this.stopHeartbeat()
			this.clearHideTimer()
			// 先停表，让累计的真实观看秒数随 exit 上报结算
			this.stopWatchTick()
			this.report('exit')
			this.isPlaying = false
		},

		// ===== 取址与播放 =====
		// 注意：不要用课程级 `permission.access` 在此做拦截——它在「付费未购」时为 false，
		// 会把**可试看**的课时也拦下来（试看课时应当照常取址播放，播到 trial_limit 秒再引导购买）。
		// 权限统一由后端 `play/info` 判定：40101（无试看权限）才弹购买引导。
		startPlay() {
			if (!this.videoId) return
			this.loadInfo(this.videoId)
		},
		loadInfo(videoId, seekTo) {
			// 登录态统一由 utils/net.js 全局拦截（code=10000 → toLogin 跳登录页），这里不再重复处理登录业务
			this.loading = true
			getRequest(coursePlayInfo, { video_id: videoId }).then(res => {
				this.loading = false
				const data = (res.data && res.data.data) || {}
				const code = res.data && res.data.code
				const msg = (res.data && res.data.msg) || ''
				if (code !== 0) {
					// 40101：未购买且无试看权限（后端不返回 play_url）→ 引导购买
					if (code === 40101) {
						this.$emit('no-permission', msg)
					} else {
						this.$emit('error', msg || '视频加载失败')
					}
					return
				}
				this.applyPlayInfo(data, seekTo)
			}).catch(() => {
				this.loading = false
				this.$emit('error', '视频加载失败，请重试')
			})
		},
		applyPlayInfo(data, seekTo) {
			this.started = true
			this.finished = false
			this.overEndHandled = false // 新课时：重置「超出时长收尾」标记
			// 新课时尚未开播：播放状态先归零（否则 autoPlay 会误以为自己还在播而不重试）
			this.isPlaying = false
			this.videoId = data.video_id
			this.videoTitle = data.title || ''
			this.duration = parseInt(data.duration) || 0
			this.definitions = data.definition_list || []
			this.currentDefIdx = 0
			// 试看判定以「有效试看秒数」为准（trial_limit），不依赖派生/废弃字段 is_trial
			this.trialLimit = parseInt(data.trial_limit) || 0
			this.isTrial = this.trialLimit > 0
			this.nextVideo = data.next_video && data.next_video.id ? data.next_video : null
			// 断点续播：resume_position 取自 user_video_progress.position（未学为 0）
			const resume = parseInt(data.resume_position) || 0
			// 该课时「已学完」：续播位置已达片尾完成线 → 从 0 重新播放。
			// 否则一进去就停在结尾（还会立刻触发 ended、重复上报完成），也不符合"学完再进来从头看"的预期。
			const learned = resume > 0 && isVideoFinished(resume, this.duration)
			const seek = seekTo !== undefined && seekTo !== null ? parseInt(seekTo) : (learned ? 0 : resume)
			this.pendingSeek = seek > 0 ? seek : 0
			this.hasSeeked = false
			this.position = this.pendingSeek
			// 观看计时复位（新课时从零开始）
			this.watchAccum = 0
			this.tickAt = null
			this.sliderPreview = -1
			// 播放源：App 端同 video_id 命中本地缓存 → 直接播本地文件（省流量）
			// 缓存源解析：非 MP4（如 HLS 的 m3u8）返回 null → 本次不缓存，行为与未加缓存时完全一致
			let playUrl = data.play_url || ''
			let fromCache = false
			let cached = null
			this.onlineUrl = playUrl
			this.cacheSource = pickCacheSource(data)
			this.cacheRequested = false
			// #ifdef APP-PLUS
			cached = getCachedIndex(this.videoId)
			if (cached && cached.path) {
				const localUrl = localPlayUrl(cached.path)
				if (localUrl) {
					playUrl = localUrl
					fromCache = true
				} else {
					// 路径转换失败：清掉无效索引，走在线
					clearCached(this.videoId)
					cached = null
				}
			}
			// #endif
			this.playingFromCache = fromCache
			// 换课时：控制条复位为可见（上一课时可能已自动隐藏）
			this.showControls(false)
			// 换源：先清空再赋值，确保 <video> 重新加载
			this.src = ''
			this.$nextTick(() => {
				this.src = playUrl
				this.$nextTick(() => {
					// 换源后自动播放必须重试（见 autoPlay）
					this.autoPlay()
				})
			})
			this.$emit('lesson-change', { videoId: this.videoId, title: this.videoTitle })
			// 索引命中本地文件：异步校验文件真实存在，缺失则清索引并回落在线
			if (fromCache) this.verifyCacheFile(this.videoId, cached.path)
		},

		// ===== 本地缓存（App 端，实现见 utils/videoCache.js）=====
		// 索引命中后校验文件是否真的在（文件可能被用户/系统清理）：
		// 不在 → 清掉无效索引；若仍在播这个课时，则回落在线播放
		verifyCacheFile(videoId, path) {
			cachedFileExists(path).then(ok => {
				if (ok) return
				clearCached(videoId)
				if (this.videoId !== videoId) return // 已切到别的课时：只清索引
				this.playingFromCache = false
				if (this.onlineUrl) this.reloadSrc(this.onlineUrl, this.position)
			})
		},
		// 换播放源并保持当前位置（清空再赋值，确保 <video> 重新加载）：
		// 清晰度切换 / 本地缓存回落在线共用
		reloadSrc(url, keep) {
			if (!url) return
			this.src = ''
			this.$nextTick(() => {
				this.src = url
				this.pendingSeek = Math.max(0, Math.floor(keep || 0))
				this.hasSeeked = true
				this.$nextTick(() => {
					this.autoPlay()
				})
			})
		},
		// 后台静默缓存当前课时（App 端）：
		// - 真正开始播放后才触发（避免「点开就退」也下载整段视频）
		// - 试看课时不缓存（未解锁不落盘）；播放本地文件时无需再下；非 MP4 源缓存源为 null → 不下
		maybeCache() {
			// #ifdef APP-PLUS
			if (this.playingFromCache || this.cacheRequested) return
			if (this.isTrial) return
			const source = this.cacheSource
			if (!source || !source.url) return
			this.cacheRequested = true
			downloadVideo(this.videoId, source.url, source.quality).catch(() => { })
			// #endif
		},
		getContext() {
			if (!this.videoCtx) {
				this.videoCtx = uni.createVideoContext('courseVideo', this)
			}
			return this.videoCtx
		},
		// 换源后自动播放：原生 <video> 在「上一节刚 ended / 换源那一瞬间」会静默吞掉 play()，
		// 表现为「切到了下一课时但没有自动播放」→ 以 isPlaying 为准重试（同开班课页面的 resumePlay）。
		// 同一时间只跑一条重试链（换源处与 loadedmetadata 都会调本方法）。
		autoPlay() {
			if (this.playTimer) return
			let n = 0
			const tryPlay = () => {
				if (this.isPlaying || n >= PLAY_RETRY_MAX) {
					clearTimeout(this.playTimer)
					this.playTimer = null
					return
				}
				n += 1
				this.getContext().play()
				clearTimeout(this.playTimer)
				this.playTimer = setTimeout(tryPlay, PLAY_RETRY_MS)
			}
			tryPlay()
		},
		togglePlay() {
			if (!this.src) {
				this.startPlay()
				return
			}
			if (this.isPlaying) {
				this.getContext().pause()
			} else {
				this.getContext().play()
			}
		},

		// ===== 控制条显隐（对齐原生播放器交互）=====
		// 规则：播放中 3 秒无操作自动隐藏；暂停 / 播放结束常驻；
		//       点击视频区域切换显隐；拖动进度条、展开倍速/清晰度面板期间不隐藏
		showControls(autoHide = true) {
			this.controlsVisible = true
			this.clearHideTimer()
			if (autoHide && this.isPlaying) this.scheduleHide()
		},
		scheduleHide() {
			this.clearHideTimer()
			this.hideTimer = setTimeout(() => {
				// 暂停中 / 面板未收起 / 正在拖动进度条 → 不隐藏
				if (!this.isPlaying || this.showRatePanel || this.showDefPanel || this.sliderPreview >= 0) return
				this.controlsVisible = false
			}, CONTROLS_HIDE_DELAY)
		},
		clearHideTimer() {
			if (this.hideTimer) {
				clearTimeout(this.hideTimer)
				this.hideTimer = null
			}
		},
		// 点击视频区域：已隐藏 → 唤出；已显示 → 播放中才收起（暂停时常驻，与原生一致）
		onStageTap() {
			if (!this.controlsVisible) {
				this.showControls()
				return
			}
			if (this.isPlaying) {
				this.controlsVisible = false
				this.clearHideTimer()
			} else {
				this.showControls(false)
			}
		},
		toggleRatePanel() {
			this.showRatePanel = !this.showRatePanel
			if (this.showRatePanel) {
				this.showControls(false)
			} else {
				this.showControls()
			}
		},
		toggleDefPanel() {
			this.showDefPanel = !this.showDefPanel
			if (this.showDefPanel) {
				this.showControls(false)
			} else {
				this.showControls()
			}
		},

		// ===== 播放事件 =====
		onPlay() {
			this.isPlaying = true
			// 播放开始 → 后台静默缓存本课时（试看/非 MP4/已缓存 会自动跳过，见 maybeCache）
			this.maybeCache()
			if (!this.hasSeeked && this.pendingSeek > 0) {
				this.getContext().seek(this.pendingSeek)
				this.hasSeeked = true
			}
			this.hasSeeked = true
			this.startHeartbeat()
			// 启动观看计时（防倍速：按墙钟秒数累计）
			if (!this.tickAt) this.startWatchTick()
			// 播放中：显示控制条并开始 3 秒自动隐藏计时
			this.showControls()
		},
		onPause() {
			this.isPlaying = false
			this.stopHeartbeat()
			// 先停表（暂停期间不计入真实观看时长），累计值由下面的 pause 上报结算
			this.stopWatchTick()
			this.report('pause')
			// 暂停：控制条常驻（不自动隐藏），与原生一致
			this.showControls(false)
		},
		onWaiting() {
			this.loading = true
			// 缓冲不计入观看时长；恢复播放后由 timeupdate 兜底起表
			this.stopWatchTick()
			// 缓冲时唤出控制条，否则「加载中」提示会被一起隐藏
			this.showControls()
			setTimeout(() => { this.loading = false }, 800)
		},
		// 方法名避开 onError：<video> 的 error 事件 + 同名方法在部分端会触发
		// 「Invalid handler for event "error": got undefined」告警（与「开班课」页面的 handleVideoError 对齐）
		handleVideoError() {
			this.loading = false
			if (!this.src) return
			this.stopWatchTick()
			// 出错后不再重试自动播放（否则会反复触发 error/pause 抖动）
			clearTimeout(this.playTimer)
			this.playTimer = null
			// 出错时常驻控制条，便于用户重试
			this.showControls(false)
			// 本地缓存文件损坏/被清：清索引并回落在线播放（否则用户会卡在「播放失败」）
			if (this.playingFromCache) {
				clearCached(this.videoId)
				this.playingFromCache = false
				if (this.onlineUrl) {
					this.reloadSrc(this.onlineUrl, this.position)
					return
				}
			}
			// 对外事件名也避开 error（用 play-error），避免与平台/框架的 error 事件语义冲突
			this.$emit('play-error', '视频播放失败')
		},
		onLoadedMetadata(e) {
			if (e && e.detail && e.detail.duration) {
				// 兜底：以接口 duration 为准，元数据仅作参考
				if (!this.duration) this.duration = Math.floor(e.detail.duration)
			}
			if (this.pendingSeek > 0) {
				this.getContext().seek(this.pendingSeek)
				this.hasSeeked = true
			}
			// 新源元数据就绪 = 最理想的播放时机（src 只在用户发起播放后才赋值，这里补一次不会误播）
			this.autoPlay()
		},
		onTimeUpdate(e) {
			const t = (e && e.detail && e.detail.currentTime) || 0
			// 位置跳变（拖动原生进度条 / 手势快进）视为「用户操作」→ 唤出控制条与 App 倍速浮层并重新计时
			if (this.position > 0 && Math.abs(t - this.position) > 2) this.showControls()
			this.position = t
			// 缓冲结束恢复播放不一定再触发 play 事件，这里兜底起表
			if (!this.tickAt && this.isPlaying) this.startWatchTick()
			if (this.sliderPreview >= 0) return

			// 试看截断：播放到试看上限即暂停并引导购买
			if (this.isTrial && this.trialLimit > 0 && t >= this.trialLimit) {
				this.getContext().pause()
				this.report('pause')
				this.$emit('trial-end')
				return
			}
			// 到达片尾判定（服务端通道③：剩余 ≤ min(5秒, 时长×5%)）：
			// 本地只做标记，并**立即补报一次真实 position**（event=heartbeat、is_finish=0），
			// 由服务端判定完课；`is_finish` 仅表示「自然结束」，只在 onEnded 上报。
			// 试看课时不做本地判定（试看不触发完课）。
			if (!this.isTrial && !this.finished && isVideoFinished(t, this.duration)) {
				this.finished = true
				this.report('heartbeat')
			}
			// 超时保护：部分机型/源（如 HLS 播放列表）播完本节不会触发 ended，而是**接着播下一段内容**，
			// 表现为「没有弹窗就自动播了下一个」。位置明显超出接口时长（> 2 秒）即视为本节已结束：
			// 停播 + 走与自然播完相同的收尾（上报 finish、通知父页弹「是否继续学习下一节」）。
			if (this.duration > 0 && t > this.duration + 2) {
				this.onLessonOverrun()
			}
		},
		// 位置超出接口时长（见 onTimeUpdate）→ 等价自然播完处理，只触发一次
		onLessonOverrun() {
			if (this.overEndHandled) return
			this.overEndHandled = true
			this.isPlaying = false
			// 先把播放停掉（pause 可能被原生吞掉，再 stop 卸载源，避免继续播下一段内容）
			this.getContext().pause()
			this.getContext().stop && this.getContext().stop()
			this.stopHeartbeat()
			this.stopWatchTick()
			this.finished = true
			this.report('finish', { isFinish: 1 }) // 与自然播完同口径（服务端幂等）
			this.showControls(false)
			this.$emit('lesson-end', this.lessonEndPayload())
			this.flushPendingEvents()
		},
		onEnded() {
			this.isPlaying = false
			this.stopHeartbeat()
			this.stopWatchTick()
			// 自然结束：上报 event=finish & is_finish=1（服务端通道①，服务端幂等）
			this.finished = true
			this.report('finish', { isFinish: 1 })
			// 播放结束：控制条常驻（便于重播 / 继续下一节）
			this.showControls(false)
			// 本节已学完（§7.9 通道：event=finish）→ 先问「是否继续学习下一节」
			// （无下一节时父页不弹，等 report 响应判定课程完成后弹「恭喜完成」）
			this.$emit('lesson-end', this.lessonEndPayload())
			// 视频已停：完成/培训提示在此统一发给父页，避免「视频还在播就提示完成」
			this.flushPendingEvents()
		},
		// 课时结束的对外载荷（父页据此弹「本视频已学完，是否继续学习下一节？」）
		lessonEndPayload() {
			const next = this.nextVideo
			return {
				videoId: this.videoId,
				title: this.videoTitle,
				nextVideo: next && next.id ? { id: next.id, title: next.title || '' } : null
			}
		},
		onSliderChanging(e) {
			this.sliderPreview = e.detail.value
			// 拖动期间停表：拖进度条的时间不计入真实观看时长
			this.stopWatchTick()
			// 拖动进度条期间控制条常驻，避免拖到一半被隐藏
			this.showControls(false)
		},
		onSliderChange(e) {
			const target = e.detail.value
			// 先结算拖动前的真实观看秒数，再上报 seek（累计值随 seek 上报，不丢）
			const delta = this.settleWatchTick()
			this.sliderPreview = -1
			this.position = target
			this.getContext().seek(target)
			this.hasSeeked = true
			// 拖回未达片尾线的位置 → 允许重新触发完成判定（同一口径）
			if (this.finished && !isVideoFinished(target, this.duration)) {
				this.finished = false
			}
			this.report('seek', { delta, position: target })
			// 拖动结束：重新开始自动隐藏计时
			this.showControls()
		},
		setRate(r) {
			this.rate = r
			this.showRatePanel = false
			uni.setStorageSync(RATE_KEY, r)
			this.getContext().playbackRate(r)
			this.showControls()
		},
		switchDefinition(idx) {
			if (idx === this.currentDefIdx) {
				this.showDefPanel = false
				this.showControls()
				return
			}
			const def = this.definitions[idx]
			if (!def || !def.url) return
			const keep = this.position
			this.currentDefIdx = idx
			this.showDefPanel = false
			this.showControls()
			// 本地缓存只有一份文件（单一清晰度）：切到其它清晰度即走在线播放
			// （App 端本无清晰度入口，这里只是安全处理：不让 local src 覆盖用户选择）
			this.playingFromCache = false
			this.reloadSrc(def.url, keep)
		},

		// ===== 全屏 =====
		toggleFullscreen() {
			const ctx = this.getContext()
			if (!this.isFullscreen) {
				ctx.requestFullScreen && ctx.requestFullScreen()
			} else {
				ctx.exitFullScreen && ctx.exitFullScreen()
			}
			// 全屏切换后短暂保留控制条（后续由 fullscreenchange 重新计时）
			this.showControls(false)
		},
		onFullscreenChange(e) {
			this.isFullscreen = !!(e && e.detail && e.detail.fullScreen)
			// 通知父页：App 端父页据此隐藏 cover-view 标题栏（全屏播放时不该压住播放器）
			this.$emit('fullscreen-change', this.isFullscreen)
			this.showControls()
			// #ifdef APP-PLUS
			if (this.isFullscreen) {
				plus.screen.lockOrientation('landscape')
			} else {
				plus.screen.lockOrientation('portrait')
			}
			// #endif
		},

		// ===== 进度上报 =====
		startHeartbeat() {
			this.stopHeartbeat()
			this.heartbeatTimer = setInterval(() => {
				this.report('heartbeat')
			}, 5000)
		},
		stopHeartbeat() {
			if (this.heartbeatTimer) {
				clearInterval(this.heartbeatTimer)
				this.heartbeatTimer = null
			}
		},
		// ===== 真实观看时长计时（防倍速：按墙钟秒数累计，与播放倍速无关）=====
		// tickAt 有值即「正在计时」（播放中）
		startWatchTick() {
			this.tickAt = Date.now()
		},
		// 结算本次增量（秒）：已按服务端限幅 ≤60，未上报的余数滚入下次不丢
		settleWatchTick() {
			if (this.tickAt) {
				this.watchAccum += (Date.now() - this.tickAt) / 1000
				this.tickAt = Date.now()
			}
			const delta = clampDelta(this.watchAccum)
			this.watchAccum -= delta
			return delta
		},
		// 停表（累计值保留，等待下一次上报结算）
		stopWatchTick() {
			if (this.tickAt) {
				this.watchAccum += (Date.now() - this.tickAt) / 1000
				this.tickAt = null
			}
		},
		report(event, opts = {}) {
			if (!this.videoId || !this.courseId) return
			// 心跳/暂停/退出/结束均携带本次真实观看秒数；seek 由调用方传入（先结算再上报）
			const needDelta = event === 'heartbeat' || event === 'pause' || event === 'exit' || event === 'finish'
			const delta = opts.delta !== undefined ? opts.delta : (needDelta ? this.settleWatchTick() : 0)
			const params = {
				video_id: this.videoId,
				course_id: this.courseId,
				position: Math.floor(opts.position !== undefined ? opts.position : this.position),
				duration_delta: delta,
				event: event
			}
			if (opts.isFinish) params.is_finish = 1
			postRequest(courseProgressReport, params).then(res => {
				const data = (res.data && res.data.data) || {}
				if (res.data.code !== 0) return
				this.$emit('progress', data)
				// 区分「课时（视频）完成」与「课程完成」（接口 §3.2）：
				// - video_completed / video_status=2：该课时已完成 → 只更新课时状态（打勾、进度、按钮态），不弹提示；
				// - course_completed / learning_status=2：整门课已完成 → 才提示「课程完成 + 获得积分」。
				// 提示统一**延后**到「视频已停」再通知父页（onEnded / 离开播放页），
				// 避免「视频还在播就提示已完成」（与「开班课」同一规则）
				// completed 兜底：含义为「本次触发该视频的完课判定」，后端未下发新字段时保证课时状态仍能刷新
				// （若同时课程级完成，下面的分支以 courseDone 优先，不会重复触发）
				const videoDone = !!(data.video_completed || data.video_status === 2 || data.completed)
				const courseDone = !!(data.course_completed || data.learning_status === 2)
				if (videoDone || courseDone || data.training_done) {
					this.pendingData = data
					// 记下「这条响应属于哪个课时」：提示可能延后到用户已切到下一课时才发
					this.pendingVideoId = params.video_id
				}
				if (courseDone) {
					this.pendingComplete = true
				} else if (videoDone) {
					this.pendingVideoDone = true
				}
				if (data.training_done) this.pendingTraining = true
				// 视频已停（片尾/暂停）→ 响应一到就发提示，不等用户离开页面
				// （否则「课程完成的恭喜弹窗 / 积分提示」要等到返回才出现）
				if (!this.isPlaying) this.flushPendingEvents()
			}).catch(() => { })
		},
		// 统一发射待发的完成/培训事件：只在「视频已停」时调用（播放结束 / 离开播放页）
		// 顺序：video-complete（课时打勾/刷新）→ complete（课程完成：积分提示 + 刷新详情）
		//       → training-done（提示更可操作，覆盖展示）
		// 载荷统一带上 videoId：父页用它记录「已知学完的课时」（学习定位兜底）
		flushPendingEvents() {
			// videoId 取「响应所属的课时」，不是当前正在播的课时：
			// 用户可能在提示发出前就切了下一节，用当前课时会把课时状态记错（已完成跑到第二条上）
			const data = Object.assign({ videoId: this.pendingVideoId || this.videoId }, this.pendingData || {})
			if (this.pendingVideoDone) {
				this.pendingVideoDone = false
				this.$emit('video-complete', data)
			}
			if (this.pendingComplete) {
				this.pendingComplete = false
				this.$emit('complete', data)
			}
			if (this.pendingTraining) {
				this.pendingTraining = false
				this.$emit('training-done', data)
			}
			this.pendingData = null
			this.pendingVideoId = 0
		},
		formatTime(sec) {
			const s = Math.max(0, Math.floor(sec || 0))
			const m = Math.floor(s / 60)
			const ss = s % 60
			return `${m < 10 ? '0' + m : m}:${ss < 10 ? '0' + ss : ss}`
		}
	}
}
</script>

<style lang="less" scoped>

.video-player {
	position: relative;
	width: 100%;
	background: #000000;
	overflow: hidden;
}

.poster-wrap {
	position: relative;
	width: 100%;
	height: 100%;

	.poster {
		width: 100%;
		height: 100%;
		display: block;
	}

	.play-btn {
		position: absolute;
		left: 50%;
		top: 50%;
		transform: translate(-50%, -50%);
		width: 120rpx;
		height: 120rpx;
		border-radius: 50%;
		background: rgba(255, 255, 255, 0.92);
		display: flex;
		align-items: center;
		justify-content: center;
		box-shadow: 0 6rpx 24rpx rgba(0, 0, 0, 0.25);

		.triangle {
			margin-left: 10rpx;
			width: 0;
			height: 0;
			border-top: 26rpx solid transparent;
			border-bottom: 26rpx solid transparent;
			border-left: 40rpx solid @mainColor;
		}
	}

	.trial-tip {
		position: absolute;
		left: 20rpx;
		bottom: 20rpx;
		padding: 4rpx 16rpx;
		border-radius: 8rpx;
		background: rgba(0, 0, 0, 0.5);
		color: #ffffff;
		font-size: 24rpx;
	}
}

/* 换源瞬间的黑底占位（此时 <video> 还没挂载，避免空 src 触发 error） */
.video-hold {
	width: 100%;
	height: 100%;
	background: #000000;
}

.video {
	width: 100%;
	height: 100%;
}

/* 控制条隐藏时的点击层（覆盖视频区，仅用于唤出控制条；层级高于控制条，避免点到已隐藏的控件） */
.tap-layer {
	position: absolute;
	left: 0;
	right: 0;
	top: 0;
	bottom: 0;
	z-index: 3;
}

.controls {
	position: absolute;
	left: 0;
	right: 0;
	top: 0;
	bottom: 0;
	z-index: 2;
	display: flex;
	flex-direction: column;
	justify-content: center;
	align-items: center;
	transition: opacity 0.25s ease;

	/* 播放中自动隐藏（隐藏后由 .tap-layer 负责唤出） */
	&.is-hidden {
		opacity: 0;
	}

	.center-btn {
		width: 110rpx;
		height: 110rpx;
		border-radius: 50%;
		background: rgba(0, 0, 0, 0.35);
		display: flex;
		align-items: center;
		justify-content: center;

		.triangle {
			margin-left: 8rpx;
			width: 0;
			height: 0;
			border-top: 22rpx solid transparent;
			border-bottom: 22rpx solid transparent;
			border-left: 34rpx solid #ffffff;
		}

		.pause-bars {
			display: flex;
			align-items: center;

			.bar {
				width: 10rpx;
				height: 40rpx;
				background: #ffffff;
				border-radius: 4rpx;
				margin: 0 6rpx;
			}
		}
	}

	.top-right {
		position: absolute;
		right: 16rpx;
		top: 16rpx;
		display: flex;
		align-items: center;

		.pill {
			margin-left: 12rpx;
			padding: 4rpx 16rpx;
			border-radius: 24rpx;
			background: rgba(0, 0, 0, 0.45);
			color: #ffffff;
			font-size: 24rpx;
			line-height: 36rpx;
		}
	}

	.panel {
		position: absolute;
		right: 16rpx;
		top: 70rpx;
		min-width: 140rpx;
		padding: 8rpx 0;
		border-radius: 12rpx;
		background: rgba(0, 0, 0, 0.75);

		/* 倍速 5 档：收紧行高与内边距，避免面板一直铺到底部条（否则底部档位被压住点不中） */
		.panel-item {
			padding: 6rpx 24rpx;
			text-align: center;
			color: #ffffff;
			font-size: 24rpx;
			line-height: 34rpx;

			&.is-active {
				color: @mainColor;
			}
		}
	}

	.bottom-bar {
		position: absolute;
		left: 24rpx;
		right: 24rpx;
		bottom: 12rpx;
		display: flex;
		align-items: center;

		.time {
			color: #ffffff;
			font-size: 22rpx;
			flex-shrink: 0;
		}

		.slider {
			flex: 1;
			margin: 0 16rpx;
		}

		.fullscreen-btn {
			width: 40rpx;
			height: 40rpx;
			margin-left: 20rpx;
			display: flex;
			align-items: center;
			justify-content: center;
			flex-shrink: 0;

			/* 常规全屏图标：左上 / 右下 两个斜对角箭头（L 形角用伪元素画） */
			.fs-corner {
				position: relative;
				width: 28rpx;
				height: 28rpx;

				&::before,
				&::after {
					content: '';
					position: absolute;
					width: 13rpx;
					height: 13rpx;
					box-sizing: border-box;
				}

				/* 左上角：上边 + 左边（指向左上，展开） */
				&::before {
					left: 0;
					top: 0;
					border-top: 3rpx solid #ffffff;
					border-left: 3rpx solid #ffffff;
				}

				/* 右下角：下边 + 右边（指向右下，展开） */
				&::after {
					right: 0;
					bottom: 0;
					border-bottom: 3rpx solid #ffffff;
					border-right: 3rpx solid #ffffff;
				}

				/* 全屏中：两个箭头反向朝内，表示「退出全屏」 */
				&.is-fullscreen {
					&::before {
						border-top: none;
						border-left: none;
						border-right: 3rpx solid #ffffff;
						border-bottom: 3rpx solid #ffffff;
					}

					&::after {
						border-bottom: none;
						border-right: none;
						border-top: 3rpx solid #ffffff;
						border-left: 3rpx solid #ffffff;
					}
				}
			}
		}
	}

	.loading {
		position: absolute;
		left: 50%;
		top: 50%;
		transform: translate(-50%, -50%);
		color: #ffffff;
		font-size: 26rpx;
	}

	.trial-flag {
		position: absolute;
		left: 20rpx;
		top: 20rpx;
		padding: 2rpx 14rpx;
		border-radius: 8rpx;
		background: rgba(255, 85, 0, 0.85);
		color: #ffffff;
		font-size: 22rpx;
	}
}
</style>
