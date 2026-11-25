<template>
	<!-- 页面三：课程详情（设计稿 792_1892 / 792_1561 / 792_1653；方案第 7 章） -->
	<view class="course-detail">
		<!-- #ifdef APP-PLUS -->
		<!-- App 端 <video> 是原生组件、层级高于 webview：普通 nav-bar 会被播放器盖住
		     （页面上滑、播放器滚到顶部时视频压住标题栏）→ 改用 cover-view 版标题栏（原生层之上）；
		     原生播放器全屏时隐藏，避免压在播放器上 -->
		<nav-bar-cover title="课程详情" :hidden="playerFullscreen" @click-left="onBack" />
		<!-- #endif -->
		<!-- #ifndef APP-PLUS -->
		<nav-bar title="课程详情" title-color="#000" background="#ffffff" @click-left="onBack" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>
		<!-- #endif -->

		<!-- 播放器 -->
		<video-player ref="player" :course-id="courseId" :poster="coverUrl" @no-permission="onNoPermission"
			@trial-end="onTrialEnd" @video-complete="onVideoComplete" @complete="onComplete"
			@training-done="onTrainingDone" @play-error="onPlayError" @lesson-change="onLessonChange"
			@lesson-end="onLessonEnd" @fullscreen-change="onPlayerFullscreen" />

		<!-- 信息卡 -->
		<view class="info-card">
			<view class="course-title">{{ detail.title }}</view>
			<view class="stats-row">
				<view class="stat">
					<stat-icon type="eye" :size="26" />
					<text>{{ detail.view_count || 0 }}</text>
				</view>
				<view class="stat">
					<stat-icon type="heart" :size="26" />
					<text>{{ detail.favorite_count || 0 }}</text>
				</view>
				<view class="stat">
					<stat-icon type="comment" :size="26" />
					<text>{{ detail.comment_count || 0 }}</text>
				</view>
			</view>
			<view class="divider"></view>
			<view class="price-row">
				<view class="price-wrap">
					<block v-if="isFree">
						<text class="price-text">限时免费</text>
					</block>
					<block v-else>
						<text class="symbol">￥</text>
						<text class="integer">{{ formatPriceInt(detail.price) }}</text>
						<text class="decimal">{{ formatPriceDec(detail.price) }}</text>
					</block>
				</view>
				<text class="duration">总时长 {{ durationText }}</text>
			</view>
		</view>

		<!-- Tab 卡 -->
		<view class="tab-card">
			<view class="tab-head" :style="{ top: barH + 'px' }">
				<view class="tab-item" :class="{ 'is-active': tab === 'intro' }" @click="switchTab('intro')">
					<text>简介</text>
					<view v-if="tab === 'intro'" class="tab-line"></view>
				</view>
				<view class="tab-item" :class="{ 'is-active': tab === 'chapter' }" @click="switchTab('chapter')">
					<text>课时({{ lessonTotal }})</text>
					<view v-if="tab === 'chapter'" class="tab-line"></view>
				</view>
				<view class="tab-item" :class="{ 'is-active': tab === 'comment' }" @click="switchTab('comment')">
					<text>评论({{ commentCount }})</text>
					<view v-if="tab === 'comment'" class="tab-line"></view>
				</view>
			</view>

			<view class="tab-body">
				<!-- 简介 -->
				<block v-if="tab === 'intro'">
					<!-- mp-html 的入参属性是 content（字符串 HTML）；nodes 是组件内部解析后的数据，不是 prop -->
					<mp-html v-if="detail.intro" class="intro-html" :content="detail.intro"></mp-html>
					<view v-else class="empty">暂无简介</view>
				</block>

				<!-- 章节 -->
				<block v-else-if="tab === 'chapter'">
					<chapter-timeline :chapters="detail.chapters || []" :current-video-id="currentVideoId"
						:full-access="fullAccess" :permission="detail.permission || {}" @play="onPlayVideo"
						@lock="onLockVideo" />
				</block>

				<!-- 评论 -->
				<block v-else>
					<!-- <view class="comment-count">{{ commentTotal }}条评论</view> -->
					<view v-for="(item, index) in comments" :key="item.id || index" class="comment-item">
						<image class="c-avatar" :src="avatarUrl(item)" mode="aspectFill" />
						<view class="c-main">
							<view class="c-head">
								<text class="c-name">{{ item.nickname }}</text>
								<star-rate :value="item.score" :size="24" :gap="4" :readonly="true" />
							</view>
							<view class="c-content">{{ item.content }}</view>
							<!-- 评论图片（九宫格缩略图，点击预览） -->
							<view v-if="item.images && item.images.length" class="c-imgs">
								<image v-for="(img, ii) in item.images" :key="ii" class="c-img" :src="imgUrl(img)"
									mode="aspectFill" @click="previewCommentImages(item.images, ii)" />
							</view>
							<view class="c-foot">
								<text class="c-time">{{ formatTime(item.create_time) }}</text>
								<text v-if="isMine(item)" class="c-del" @click="onDeleteComment(item)">删除</text>
							</view>
						</view>
					</view>
					<view v-if="!comments.length" class="empty">暂无评论</view>
					<view v-else-if="commentHasMore" class="load-more" @click="loadMoreComments">加载更多</view>
					<view v-else class="load-more is-end">没有更多了</view>
				</block>
			</view>
		</view>

		<view class="page-bottom-space"></view>

		<!-- 底部操作栏 -->
		<view class="bottom-bar">
			<view class="bar-left">
				<view class="bar-icon" @click="openComment">
					<stat-icon type="comment-dark" :size="56" />
					<!-- <text>评论</text> -->
				</view>
				<view class="bar-icon" @click="toggleFavorite">
					<stat-icon :type="isFavorite ? 'heart-fill' : 'heart-dark'" :size="56" />
					<!-- <text>收藏</text> -->
				</view>
			</view>
			<view class="main-btn" hover-class="btn-hover" @click="onMainAction">
				<text>{{ buttonText }}</text>
			</view>
		</view>

		<!-- 评论弹窗 -->
		<comment-popup :show="commentPopup" :submitting="submitting" @submit="submitComment"
			@close="commentPopup = false" />

		<!-- 统一确认弹窗 -->
		<confirm-popup ref="confirm" />
	</view>
</template>

<script>
import { courseCommentAdd, courseCommentDelete, courseCommentList, courseDetail, courseFavoriteAdd, courseFavoriteCancel, courseOrderCreate } from '@/api'
import VideoPlayer from '@/components/course/video-player.vue'
import ChapterTimeline from '@/components/course/chapter-timeline.vue'
import CommentPopup from '@/components/course/comment-popup.vue'
import ConfirmPopup from '@/components/course/confirm-popup.vue'
import StarRate from '@/components/course/star-rate.vue'
import StatIcon from '@/components/course/stat-icon.vue'
import NavBarCover from '@/components/base-layout/nav-bar-cover.vue'
import { getRequest, postRequest } from '@/utils/net'

// 「是否继续学习下一节」弹窗的延迟：给 ended 后的原生播放器/页面一点稳定时间
const LESSON_END_DELAY = 300

export default {
	components: {
		VideoPlayer,
		ChapterTimeline,
		CommentPopup,
		ConfirmPopup,
		StarRate,
		StatIcon,
		NavBarCover
	},
	data() {
		return {
			barH: uni.getSystemInfoSync().statusBarHeight + 44,
			playerFullscreen: false, // 原生播放器是否全屏（App 端据此隐藏 cover-view 标题栏）
			doneVideoIds: [], // 本次会话「已知学完」的课时 id（详情接口未即时刷新时的定位兜底）
			playerStarted: false, // 播放器是否已开始播过（已开始后高亮跟播放器走，不被详情刷新挪动）
			courseDoneShown: false, // 「恭喜完成」弹窗本轮是否已弹过（每开启一轮重新学习会重置）
			relearning: false, // 本轮是否「重新学习」（本轮开始播放时课程已完成；见 beginRoundIfNeeded）
			roundEndedVideoIds: [], // 本轮「已自然播完」的课时 id（复习轮里据此判断是否完整看完一轮）
			courseCompleteReceived: false, // 是否已收到播放器的课程完成上报（收到后兜底让位，只走 complete）
			courseDoneTimer: null,
			pendingLessonEnd: null, // 全屏期间挂起的「是否继续学习下一节」载荷，退出全屏后补弹
			lessonEndTimer: null,
			courseId: 0,
			detail: {},
			currentVideoId: 0,
			tab: 'intro', // 默认选中「简介」
			comments: [],
			commentPage: 1,
			commentTotal: 0,
			commentHasMore: false,
			commentLoading: false,
			commentPopup: false,
			submitting: false,
			buying: false
		}
	},
	computed: {
		// 播放器封面：优先用「当前课时」自己的封面（详情接口 chapters[].videos[].cover_image），
		// 该课时没有封面时才回落到课程封面 —— 课时封面与课程封面可能是两张不同的图，
		// 播放器应显示"当前这个视频"的封面。currentVideoId 在播放前就指向「将要播放的课时」
		// （getDetail → resolveLearnTarget / 点课时 / 继续学习），切换课时后封面随之更新
		coverUrl() {
			const video = this.currentVideoId ? this.findVideo(this.currentVideoId) : null
			const videoCover = (video && video.cover_image) || {}
			if (videoCover.url) return videoCover.url
			const cover = this.detail.cover_image || {}
			return cover.url || ''
		},
		isFree() {
			return this.detail.is_free == 1 || this.detail.type === 'free'
		},
		// 说明：不再使用 `permission.access` 做播放拦截（其口径含「试看范围内」，付费未购时为 false，
		// 会把可试看课时误拦）——是否可播统一由 `play/info` 判定（40101 → 购买引导）。
		// 整课可看（已购/已兑换/免费）——章节时间线的锁标识用它判断
		fullAccess() {
			const p = this.detail.permission || {}
			return !!(p.purchased || p.redeemed || this.detail.is_free == 1 || this.detail.type === 'free')
		},
		// 课时总数（Tab 标签「课时(N)」）：接口 lesson_count 优先，兜底按章节内课时数统计
		lessonTotal() {
			const n = parseInt(this.detail.lesson_count) || 0
			if (n > 0) return n
			return (this.detail.chapters || []).reduce((sum, c) => sum + ((c.videos || []).length), 0)
		},
		// 评论数（Tab 标签「评论(N)」）：详情 comments.count 优先，其次已加载列表的 total
		commentCount() {
			const n = parseInt((this.detail.comments || {}).count) || 0
			return n > 0 ? n : (this.commentTotal || 0)
		},
		isFavorite() {
			return !!this.detail.is_favorite
		},
		button() {
			return (this.detail.permission && this.detail.permission.button) || {}
		},
		// 是不是「整门课都学完了」：后端口径（learning_status=2）优先，
		// 本地「已知学完」集合兜底（刚播完、接口还没刷新时也能立刻切文案）
		learnedAll() {
			const all = this.flatVideos()
			return all.length > 0 && all.every(v => this.isLessonDone(v))
		},
		courseFinished() {
			return parseInt(this.detail.learning_status) === 2 || this.learnedAll
		},
		// 是否「学过」（有任何学习痕迹）：断点位置 / 课程进度 / 任一课时的学习痕迹，任一成立即算。
		// ⚠️ 不能只判 current_video 是否存在：后端在「无学习中记录」时也会返回首个未完成课时（position=0），
		// 那样会把「一次都没看过」的课程误判成「学过」→ 按钮错显「继续学习」。
		hasProgress() {
			const cv = this.detail.current_video
			if (cv && (parseInt(cv.position) || 0) > 0) return true
			if ((parseInt(this.detail.progress) || 0) > 0) return true
			return this.flatVideos().some(v => v.learned || (parseInt(v.learned_duration) || 0) > 0 || (parseInt(v.progress) || 0) > 0)
		},
		buttonText() {
			// 已确认口径：学习类按钮的三段文案由**前端按学习进度**决定（不再取后端 permission.button.text）：
			//   未学习过 → 开始学习；学过未完成 → 继续学习；已学完 → 重新学习。
			// 与「开班课」列表页（pages/my/distributor/study.vue）的三段口径保持一致。
			// 已完成必然有学习权益，所以先判完成态。
			if (this.courseFinished) return '重新学习'
			// hasProgress 是 computed（值），不是方法
			if (this.button.type === 'learn') return this.hasProgress ? '继续学习' : '开始学习'
			// 购买 / 已下架 / 请先成为分销员：文案与价格仍由后端下发
			return this.button.text || '购买课程'
		},
		durationText() {
			const s = parseInt(this.detail.duration) || 0
			if (s <= 0) return '0小时0分0秒'
			const h = Math.floor(s / 3600)
			const m = Math.floor((s % 3600) / 60)
			const ss = s % 60
			return `${h}小时${m}分${ss}秒`
		}
	},
	onLoad(options) {
		this.courseId = parseInt((options && options.id) || 0)
		if (!this.courseId) {
			uni.showToast({ title: '课程不存在', icon: 'none' })
			return
		}
		this.getDetail()
		this.getComments(1)
	},
	onReachBottom() {
		if (this.tab === 'comment' && this.commentHasMore && !this.commentLoading) {
			this.loadMoreComments()
		}
	},
	onUnload() {
		// 离开页面：清掉弹窗相关的定时器（避免页面销毁后再弹窗）
		clearTimeout(this.courseDoneTimer)
		clearTimeout(this.lessonEndTimer)
	},
	methods: {
		// ===== 详情 =====
		getDetail() {
			getRequest(courseDetail, { id: this.courseId }).then(res => {
				if (res.data.code !== 0) {
					uni.showToast({ title: res.data.msg || '课程不存在', icon: 'none' })
					return
				}
				this.detail = res.data.data || {}
				// 学习定位（见 resolveLearnTarget）：详情刷新后把高亮与「预设课时」同步到目标课时。
				// 注意：① 播放器已开始播放时 setDefaultVideo 内部会忽略（避免把在播课时的上报归属改掉）；
				//       ② 已开始播放后**不再挪高亮**——高亮跟「播放器里实际加载的课时」（lesson-change）走，
				//          否则刚播完第 1 节、详情一刷新就把高亮挪到第 2 节，看起来像「第 2 节已完成」
				const target = this.resolveLearnTarget()
				if (!this.playerStarted) this.currentVideoId = target ? target.id : 0
				if (target && this.$refs.player) {
					this.$refs.player.setDefaultVideo(target.id)
				}
			})
		},
		// 该课时是否已学完：接口 chapters[].videos[].learned 为准，本地「已知学完」集合兜底
		// （课时刚播完、详情还没刷新时，后端 learned 可能还停在旧值）
		isLessonDone(video) {
			if (!video) return false
			if (video.learned) return true
			return this.doneVideoIds.indexOf(String(video.id)) > -1
		},
		// 按章节/课时顺序取第一个课时
		firstVideo() {
			const chapters = this.detail.chapters || []
			for (let i = 0; i < chapters.length; i++) {
				const videos = chapters[i].videos || []
				if (videos.length) return videos[0]
			}
			return null
		},
		// 扁平化课时顺序（章节 → 课时），用于「下一节」推导
		flatVideos() {
			const all = []
			const chapters = this.detail.chapters || []
			for (let i = 0; i < chapters.length; i++) {
				const videos = chapters[i].videos || []
				for (let j = 0; j < videos.length; j++) all.push(videos[j])
			}
			return all
		},
		// 本地推导「下一节」：不依赖后端 play/info 的 next_video
		// （接口偶发不返回时会导致「播完不弹继续学习」）
		nextVideoAfter(videoId) {
			const all = this.flatVideos()
			const idx = all.findIndex(v => String(v.id) === String(videoId))
			if (idx < 0 || idx + 1 >= all.length) return null
			return all[idx + 1]
		},
		// 按章节/课时顺序取第一个未学完的课时（方案 §7.8「或上次未完成课时」）
		firstUnlearnedVideo() {
			const chapters = this.detail.chapters || []
			for (let i = 0; i < chapters.length; i++) {
				const videos = chapters[i].videos || []
				for (let j = 0; j < videos.length; j++) {
					if (!this.isLessonDone(videos[j])) return videos[j]
				}
			}
			return null
		},
		// 统一「学习定位」（方案 §7.2 / §7.8，接口 §2.3）：
		// ① current_video 指向的课时**尚未学完** → 续播它（断点位置由 play/info 的 resume_position 决定）
		// ② 否则取第一个未学完的课时（后端 current_video 仍指向刚学完课时时的兜底）
		// ③ 全部学完 → 从第 1 个课时重播（已确认口径）
		resolveLearnTarget() {
			const cv = this.detail.current_video || null
			if (cv && cv.video_id) {
				const hit = this.findVideo(cv.video_id)
				if (hit && !this.isLessonDone(hit)) return hit
			}
			return this.firstUnlearnedVideo() || this.firstVideo()
		},
		findVideo(videoId) {
			const chapters = this.detail.chapters || []
			for (let i = 0; i < chapters.length; i++) {
				const videos = chapters[i].videos || []
				for (let j = 0; j < videos.length; j++) {
					if (String(videos[j].id) === String(videoId)) return videos[j]
				}
			}
			return null
		},
		switchTab(tab) {
			this.tab = tab
		},

		// ===== 播放与学习 =====
		// 开始播放某课时前的「轮次」判定：若此刻课程已完成（learning_status=2 或本地已知全部学完），
		// 说明用户进入了「重新学习」轮次 → 重置「恭喜完成」的已弹标记，
		// 让「再学完一整轮」还能重新提示（否则同一次进入页面里只提示一次，第二轮学完不再提示）。
		// 同时置 relearning：重新学习轮次里课程本来就是完成态，后端**每次上报**都会回传「课程已完成」标记，
		// 不能据此直接弹「恭喜完成」（否则刚点开课时就弹）→ onComplete 会要求
		// 「本轮已把整门课都播完」（roundAllEnded，由 lesson-end 记录）才弹。
		beginRoundIfNeeded() {
			if (!this.courseFinished) return
			this.relearning = true
			this.courseDoneShown = false
			// 清掉上一节播完时挂起的「恭喜完成」兜底定时器：
			// 否则用户点「重新学习」后 1.2 秒内又会被上一轮的兜底弹一次
			clearTimeout(this.courseDoneTimer)
		},
		// 开启新一轮（进入页面后的第一次播放 / 点「重新学习」）：
		// 清空「本轮已播完」记录与「已收到课程完成上报」标记
		startNewRound() {
			this.roundEndedVideoIds = []
			this.courseCompleteReceived = false
		},
		// 本轮是否已把整门课都播完（复习轮里弹「恭喜完成」的前提，见 onComplete）
		roundAllEnded() {
			const all = this.flatVideos()
			if (!all.length) return false
			return all.every(v => this.roundEndedVideoIds.indexOf(String(v.id)) > -1)
		},
		onPlayVideo(video) {
			this.beginRoundIfNeeded()
			this.currentVideoId = video.id
			// 已学完的课时：显式从 0 开始播（不依赖后端 resume_position 是否恰好落在片尾，
			// 「继续学习/再学一遍」进来都应该是重头看）
			const seekTo = this.isLessonDone(video) ? 0 : undefined
			this.$refs.player.playVideo(video.id, seekTo)
		},
		onLessonChange(info) {
			// 本次进入页面的第一节课 = 新一轮起点：清空「本轮已播完」记录
			if (!this.playerStarted) this.startNewRound()
			// 播放器真正加载了某课时（后续高亮以它为准）
			this.playerStarted = true
			// 从封面「播放」按钮 / 播放器内部切课时（不经过 onPlayVideo）也要做轮次判定
			this.beginRoundIfNeeded()
			this.currentVideoId = info.videoId
			// 播放真正开始（含封面「播放」按钮、弹窗续播、「重新学习」）→ 自动切到「章节」Tab：
			// 默认 Tab 已改为「简介」，若播放时仍停在简介，用户看不到当前课时高亮与章节进度上下文
			this.tab = 'chapter'
		},
		// 原生播放器全屏切换：App 端全屏时隐藏 cover-view 标题栏
		onPlayerFullscreen(fullscreen) {
			this.playerFullscreen = !!fullscreen
			// 退出全屏后，补弹全屏期间挂起的「是否继续学习下一节」
			if (!this.playerFullscreen && this.pendingLessonEnd) {
				const payload = this.pendingLessonEnd
				this.pendingLessonEnd = null
				this.onLessonEnd(payload)
			}
		},
		// 40101（未购买且无试看权限）→ 购买引导；登录态由 utils/net.js 全局拦截，这里不处理
		onNoPermission(msg) {
			this.showBuyGuide(msg || '该视频需购买课程后学习')
		},
		onTrialEnd() {
			this.showBuyGuide('试看结束，购买课程可解锁全部内容')
		},
		onLockVideo(video) {
			this.showBuyGuide('该视频需购买课程后学习')
		},
		onPlayError(msg) {
			uni.showToast({ title: msg || '视频加载失败，请重试', icon: 'none' })
		},
		// 课时（视频）完成：记下「已知学完」的课时（学习定位兜底），并刷新详情
		// （课时状态：章节打勾 / 已学时长 / 进度 / 按钮态），不弹提示
		onVideoComplete(data) {
			const id = String((data && data.videoId) || this.currentVideoId || '')
			if (id && this.doneVideoIds.indexOf(id) === -1) this.doneVideoIds.push(id)
			this.getDetail()
		},
		// 课时播完（自然结束）：有下一节 → 询问是否继续学习下一节（方案 §7.9）
		// 下一节以**本地课时顺序**为准（play/info 的 next_video 仅作兜底），避免后端偶发不返回导致不弹
		onLessonEnd(payload) {
			// 记下「本轮已自然播完的课时」（复习轮判断是否完整看完一轮的依据，见 roundAllEnded）：
			// 必须在这里（同步、在播放器 flushPendingEvents 之前）记录，
			// 否则同一时刻发出的 complete 会读到旧集合，导致复习轮该弹的时候不弹
			const endedId = payload && payload.videoId ? String(payload.videoId) : ''
			if (endedId && this.roundEndedVideoIds.indexOf(endedId) === -1) {
				this.roundEndedVideoIds.push(endedId)
			}
			// App 全屏播放中先挂起：原生全屏层在 webview 之上，弹窗会被盖住（用户看不到，
			// 却可能点到弹窗按钮误触发「继续学习」）→ 等退出全屏再弹
			if (this.playerFullscreen) {
				this.pendingLessonEnd = payload
				return
			}
			// 稍等一拍再弹：给 ended 后的原生播放器/页面一点稳定时间，避免部分机型上弹不出来
			clearTimeout(this.lessonEndTimer)
			this.lessonEndTimer = setTimeout(() => this.showLessonEndDialog(payload), LESSON_END_DELAY)
		},
		showLessonEndDialog(payload) {
			const videoId = payload && payload.videoId
			const fromLocal = this.nextVideoAfter(videoId)
			const fromApi = this.findVideo(payload && payload.nextVideo && payload.nextVideo.id)
			const next = fromLocal || fromApi
			if (!next) {
				// 最后一节：先给后端 complete（带积分）一点时间，超时则用本地判断兜底弹「恭喜完成」
				clearTimeout(this.courseDoneTimer)
				this.courseDoneTimer = setTimeout(() => this.showCourseDoneIfAllDone(videoId), 1200)
				return
			}
			this.$refs.confirm.open({
				title: '温馨提示',
				content: '本视频已学完，是否继续学习下一节？',
				confirmText: '继续学习',
				cancelText: '稍后再说'
			}).then(ok => {
				if (!ok) return
				this.onPlayVideo(next)
			})
		},
		// 本地兜底弹「恭喜完成」：只在「后端完成标记迟迟没回来」时兜底
		// endedVideoId：刚刚自然播完的那个课时（它的完成响应可能还没回来，先按已完成算）
		showCourseDoneIfAllDone(endedVideoId) {
			if (this.courseDoneShown) return
			// ① complete 已接手（收到过后端课程完成上报）：本条兜底让位，避免两条路径各弹一次
			if (this.courseCompleteReceived) return
			const all = this.flatVideos()
			if (!all.length) return
			// ② 完成口径与 onComplete 对齐：
			//    首次完课（非复习轮）沿用「全部课时已学完」；复习轮只认「本轮完整看完一轮」
			const learnedAll = all.every(v => String(v.id) === String(endedVideoId) || this.isLessonDone(v))
			if (!(this.roundAllEnded() || (!this.relearning && learnedAll))) return
			this.openCourseDonePopup(0)
		},
		// 「恭喜完成」弹窗（points 由后端响应给出；本地兜底时为 0）
		openCourseDonePopup(points) {
			if (this.courseDoneShown) return
			this.courseDoneShown = true
			clearTimeout(this.courseDoneTimer)
			this.$refs.confirm.open({
				title: '温馨提示',
				content: points > 0 ? `恭喜！您已完成本课程学习，获得 ${points} 积分` : '恭喜！您已完成本课程学习',
				confirmText: '重新学习',
				cancelText: '返回'
			}).then(ok => {
				if (ok) {
					// 「重新学习」= 从第 1 个课时重播（并开启新一轮：清空本轮已播完记录）
					this.startNewRound()
					const first = this.firstVideo()
					if (first) this.onPlayVideo(first)
					return
				}
				// 「返回」= 退出本页
				this.$back()
			})
		},
		// 课程完成（全部课时完成且有有效权益）：弹「恭喜完成」（含积分）+ 刷新详情
		// （原为积分 toast，改为与 §7.9 一致的弹窗；不再重复 toast 避免叠层）
		onComplete(data) {
			// 后端课程完成标记已到手：兜底（showCourseDoneIfAllDone）从此让位，避免两条路径各弹一次
			this.courseCompleteReceived = true
			const points = parseInt(data && data.points_granted) || 0
			// 复习轮次（本轮开始前课程已完成）：课程本来就是完成态，后端在**每次上报**
			// （开始播/暂停/心跳）都会回传「课程已完成」标记 —— 若无条件弹窗会出现
			// 「刚点开课时、还没怎么看，就弹恭喜完成」。
			// 因此复习轮要求「本轮已把整门课都播完」（roundAllEnded，由 lesson-end 记录）；
			// 首次完课不受此限（后端判定完课即全部课时已完成）
			if (!this.relearning || this.roundAllEnded()) {
				this.openCourseDonePopup(points)
			}
			// 刷新详情（进度/按钮态）
			this.getDetail()
		},
		onTrainingDone() {
			// uni.showToast({ title: '培训已完成，可进入资格考试', icon: 'none' })
		},
		// 返回前先把播放器里待发的完成/培训提示发出来（此刻视频已停），再退出页面
		// 异常不能挡住返回（否则表现为「点返回没反应」）
		onBack() {
			try {
				if (this.$refs.player) this.$refs.player.flushPendingEvents()
			} catch (err) {
				console.error('返回前处理播放器事件失败', err)
			}
			this.$back()
		},
		showBuyGuide(content) {
			this.$refs.confirm.open({
				title: '温馨提示',
				content: content,
				confirmText: '立即购买',
				cancelText: '取消'
			}).then(ok => {
				if (ok) this.onBuy()
			})
		},

		// ===== 收藏 =====
		toggleFavorite() {
			if (!uni.getStorageSync('token')) {
				uni.navigateTo({ url: '/pages/login/login' })
				return
			}
			const api = this.isFavorite ? courseFavoriteCancel : courseFavoriteAdd
			postRequest(api, { course_id: this.courseId }).then(res => {
				if (res.data.code !== 0) {
					uni.showToast({ title: res.data.msg, icon: 'none' })
					return
				}
				const data = res.data.data || {}
				this.detail['is_favorite'] = data.is_favorite;
				this.detail['favorite_count'] = data.favorite_count;
				uni.showToast({ title: this.isFavorite ? '收藏成功' : '已取消收藏', icon: 'none' })
			})
		},

		// ===== 主操作按钮 =====
		onMainAction() {
			const type = this.button.type
			if (type === 'buy') {
				this.onBuy()
				return
			}
			if (type === 'not_sale') {
				uni.showToast({ title: '课程已下架', icon: 'none' })
				return
			}
			if (type === 'open_class') {
				uni.showToast({ title: '请先成为分销员', icon: 'none' })
				return
			}
			// learn：去学习/继续学习 → 按统一学习定位取课时（current_video 未学完 → 第一个未学完 → 第一个）
			const video = this.resolveLearnTarget()
			this.tab = 'chapter'
			if (video) {
				this.onPlayVideo(video)
			} else {
				uni.showToast({ title: '暂无可学习的课时', icon: 'none' })
			}
		},
		onBuy() {
			if (this.buying) return
			if (!uni.getStorageSync('token')) {
				uni.navigateTo({ url: '/pages/login/login' })
				return
			}
			this.buying = true
			postRequest(courseOrderCreate, { course_id: this.courseId }).then(res => {
				this.buying = false
				if (res.data.code !== 0) {
					// 40201：已购买 → 直接去学习（同一学习定位规则）
					if (res.data.code === 40201) {
						this.getDetail()
						const video = this.resolveLearnTarget()
						if (video) this.onPlayVideo(video)
					}
					uni.showToast({ title: res.data.msg, icon: 'none' })
					return
				}
				const data = res.data.data || {}
				// 跳收银台（area_code=course，收银台按 payment_type 取支付方式）
				uni.navigateTo({
					url: `/pages/payment/payment?order_sn=${data.order_sn}&price=${data.amount}&area_code=course&expire_time=${data.expire_at || ''}`
				})
			}).catch(() => {
				this.buying = false
			})
		},

		// ===== 评论 =====
		// 底部「评论」按钮：从底部弹出评论弹窗（需登录）
		openComment() {
			if (!uni.getStorageSync('token')) {
				uni.navigateTo({ url: '/pages/login/login' })
				return
			}
			this.commentPopup = true
		},
		getComments(page) {
			this.commentLoading = true
			getRequest(courseCommentList, {
				course_id: this.courseId,
				page: page,
				limit: 10
			}).then(res => {
				this.commentLoading = false
				if (res.data.code !== 0) return
				const data = res.data.data || {}
				const arr = data.list || []
				if (page === 1) this.comments = []
				this.comments = this.comments.concat(arr)
				this.commentPage = page
				this.commentTotal = parseInt(data.total) || this.comments.length
				this.commentHasMore = this.comments.length < this.commentTotal
			}).catch(() => {
				this.commentLoading = false
			})
		},
		loadMoreComments() {
			this.getComments(this.commentPage + 1)
		},
		submitComment(payload) {
			if (!uni.getStorageSync('token')) {
				uni.navigateTo({ url: '/pages/login/login' })
				return
			}
			this.submitting = true
			postRequest(courseCommentAdd, {
				course_id: this.courseId,
				score: payload.score,
				content: payload.content,
				// 评论图片（path 数组，≤3 张，非必填）
				images: payload.images || []
			}).then(res => {
				this.submitting = false
				if (res.data.code !== 0) {
					// 40501 未学习不可评 / 40502 超长 / 40504 评分非法 / 40505 敏感词
					uni.showToast({ title: res.data.msg, icon: 'none' })
					return
				}
				const tip = (res.data.data && res.data.data.tip) || '评论提交成功，审核通过后展示'
				uni.showToast({ title: tip, icon: 'none' })
				this.commentPopup = false
			}).catch(() => {
				this.submitting = false
			})
		},
		onDeleteComment(item) {
			this.$refs.confirm.open({
				title: '温馨提示',
				content: '确定删除这条评论吗？'
			}).then(ok => {
				if (!ok) return
				postRequest(courseCommentDelete, { comment_id: item.id }).then(res => {
					if (res.data.code !== 0) {
						uni.showToast({ title: res.data.msg, icon: 'none' })
						return
					}
					uni.showToast({ title: '已删除', icon: 'none' })
					this.getComments(1)
					this.getDetail()
				})
			})
		},
		isMine(item) {
			const user = uni.getStorageSync('vuex_user') || {}
			const uid = user.id || user.uid
			return !!uid && String(item.uid) === String(uid)
		},
		avatarUrl(item) {
			const avatar = item.avatar || {}
			return avatar.url || '/static/my/head.png'
		},
		// 评论图片：接口返回 { path, url }，统一取 url（缺省回退 path）
		imgUrl(img) {
			if (!img) return ''
			return img.url || img.path || ''
		},
		// 点击评论图片 → 原生预览（九宫格内左右滑动）
		previewCommentImages(images, index) {
			const urls = (images || []).map(it => this.imgUrl(it)).filter(u => !!u)
			if (!urls.length) return
			uni.previewImage({
				urls: urls,
				current: index > urls.length - 1 ? 0 : index
			})
		},
		formatTime(ms) {
			const t = parseInt(ms) || 0
			if (!t) return ''
			const d = new Date(t)
			const pad = n => (n < 10 ? '0' + n : n)
			return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`
		},
		formatPriceInt(price) {
			let str = String(price === null || price === undefined ? '0' : price)
			let idx = str.indexOf('.')
			return idx >= 0 ? str.substring(0, idx) + '.' : str
		},
		formatPriceDec(price) {
			let str = String(price === null || price === undefined ? '0' : price)
			let idx = str.indexOf('.')
			return idx >= 0 ? str.substring(idx + 1) : ''
		}
	}
}
</script>

<style lang="less" scoped>

.course-detail {
	min-height: 100vh;
	background: #f5f5f5;
}

.info-card {
	background: #ffffff;
	padding: 26rpx 30rpx 24rpx;

	.course-title {
		font-size: 34rpx; // 20px
		font-weight: 500;
		color: #282828;
		line-height: 48rpx;
		word-break: break-all;
	}

	.stats-row {
		margin-top: 16rpx;
		display: flex;
		align-items: center;

		.stat {
			display: flex;
			align-items: center;
			margin-right: 34rpx;

			text {
				margin-left: 8rpx;
				font-size: 24rpx;
				color: #999999;
			}
		}
	}

	.divider {
		height: 1rpx;
		background: #f7f7f7;
		margin: 20rpx 0;
	}

	.price-row {
		display: flex;
		align-items: flex-end;
		justify-content: space-between;

		.price-wrap {
			display: flex;
			align-items: flex-end;
			color: @mainColor;
			line-height: 1;

			.symbol {
				font-size: 24rpx;
			}

			.integer {
				font-size: 41rpx; // 24px
				font-weight: 500;
			}

			.decimal {
				font-size: 24rpx;
			}

			.price-text {
				font-size: 38rpx;
				color: @mainColor;
			}
		}

		.duration {
			font-size: 27rpx; // 16px
			color: #999999;
		}
	}
}

.tab-card {
	margin-top: 18rpx;
	background: #ffffff;
	min-height: 700rpx;

	.tab-head {
		position: sticky;
		z-index: 20;
		background: #ffffff;
		height: 92rpx;
		display: flex;
		align-items: center;
		justify-content: space-around;
		border-bottom: 1rpx solid #f7f7f7;

		.tab-item {
			position: relative;
			height: 100%;
			display: flex;
			align-items: center;

			text {
				font-size: 31rpx; // 18px
				font-weight: 300;
				color: #666666;
			}

			&.is-active {
				text {
					font-weight: 500;
					color: #282828;
				}
			}

			.tab-line {
				position: absolute;
				left: 50%;
				bottom: 10rpx;
				transform: translateX(-50%);
				width: 40rpx;
				height: 6rpx;
				border-radius: 4rpx;
				background: @mainColor;
			}
		}
	}

	.tab-body {
		padding: 26rpx 30rpx 40rpx;
	}
}

.intro-html {
	font-size: 28rpx;
	color: #666666;
	line-height: 46rpx;
}

.empty {
	padding: 80rpx 0;
	text-align: center;
	font-size: 26rpx;
	color: #999999;
}

/* 评论 */
.comment-count {
	font-size: 28rpx;
	color: #333333;
	margin-bottom: 20rpx;
}

.comment-item {
	display: flex;
	padding: 22rpx 0;
	border-bottom: 1rpx solid #f7f7f7;

	.c-avatar {
		width: 68rpx;
		height: 68rpx;
		border-radius: 50%;
		flex-shrink: 0;
		background: #f5f5f5;
	}

	.c-main {
		flex: 1;
		margin-left: 20rpx;
		min-width: 0;
	}

	.c-head {
		display: flex;
		align-items: center;

		.c-name {
			font-size: 26rpx;
			color: #333333;
			margin-right: 16rpx;
		}
	}

	.c-content {
		margin-top: 10rpx;
		font-size: 28rpx;
		color: #333333;
		line-height: 44rpx;
		word-break: break-all;
	}

	/* 评论图片：九宫格缩略图（点击预览） */
	.c-imgs {
		margin-top: 14rpx;
		display: flex;
		flex-wrap: wrap;

		.c-img {
			width: 160rpx;
			height: 160rpx;
			margin: 0 12rpx 12rpx 0;
			border-radius: 10rpx;
			background: #f5f5f5;
		}
	}

	.c-foot {
		margin-top: 10rpx;
		display: flex;
		align-items: center;
		justify-content: space-between;

		.c-time {
			font-size: 22rpx;
			color: #999999;
		}

		.c-del {
			font-size: 24rpx;
			color: #999999;
		}
	}
}

.load-more {
	padding: 30rpx 0;
	text-align: center;
	font-size: 26rpx;
	color: @mainColor;

	&.is-end {
		color: #999999;
	}
}

.page-bottom-space {
	height: 140rpx;
}

/* 底部操作栏 */
.bottom-bar {
	position: fixed;
	left: 0;
	right: 0;
	bottom: 0;
	height: 104rpx;
	padding-bottom: constant(safe-area-inset-bottom);
	padding-bottom: env(safe-area-inset-bottom);
	background: #fffcfc;
	border-top: 1rpx solid #eeeeee;
	display: flex;
	align-items: center;
	justify-content: space-between;
	padding-left: 40rpx;
	padding-right: 40rpx;
	box-sizing: content-box;
	z-index: 30;

	.bar-left {
		display: flex;
		align-items: center;

		.bar-icon {
			display: flex;
			flex-direction: column;
			align-items: center;
			margin-right: 46rpx;

			text {
				margin-top: 4rpx;
				font-size: 27rpx;
				color: #666666;
			}
		}
	}

	.main-btn {
		width: 205rpx; // 120px
		height: 72rpx; // 48px
		border-radius: 51rpx; // 30px
		background: @mainColor;
		display: flex;
		align-items: center;
		justify-content: center;

		text {
			color: #ffffff;
			font-size: 27rpx;
			font-weight: 500;
		}
	}

	.btn-hover {
		opacity: 0.88;
	}
}
</style>
