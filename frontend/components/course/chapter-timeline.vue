<template>
	<!--
		课程章节 / 课时时间线（详情页「章节」Tab，方案 §7.4）
		- 总行（对照最新设计稿）：**有章节** → 只显示「N个章节」，总进度放在各章节自己那里；
		                        **无章节（平铺课时）** → 「N个章节」后**直接跟总进度条** + `1/12`
		- 章节进度条放在**章节名称下方**（固定宽 bar + `1/3`），名称行右侧只留展开箭头
		- 课时行：左侧时间线圆点（同章节内相邻课时连线、最后一个课时不画线）
		          中间：标题（当前播放为主色）+「需用时:xx」
		          右侧：试看标识 / 已完成（绿）/ 已学xx（灰）/ 锁（未解锁）
		- 章节默认**只展开第 1 个**（用户手动操作后不再重置；正在学习的章节首次渲染也展开，避免续播课时被折叠）
		- 分割线：总行下方、章节头下方（展开时）、**章节之间**（上一章最后一个课时 ↔ 下一章节头）各一条；**课时行之间不加**
		- 数据来源：详情接口 §2.3 chapters[].videos[]（learned / learned_duration / **trial_seconds / is_trial**）+ 课程级 permission（purchased / redeemed）+ 详情页计算的 fullAccess
		- **试看判定（按文档要求）**：**按视频级字段** —— `videos[].trial_seconds > 0`（该视频独立试看）或 `videos[].is_trial === 1`（后端按有效试看秒数派生，含课程级兜底）→ 显示「试看」、且不在试看范围才算锁；
		  章节级 `chapters[].is_trial` 为废弃字段（恒 0）不参与判定
		- **锁判定**：`fullAccess`（整课可看＝已购/已兑换/免费）为假 **且** 该课时不在试看范围 → 🔒；
		  注意 `permission.access` 含「试看范围内」，不能当作整课已解锁（组件已不接收 access；播放器 gate 用 `playable`）
	-->
	<view class="chapter-timeline">
		<!-- 总行：有章节 → 只有「N个章节」；无章节（平铺课时）→ 文本后面直接跟总进度 -->
		<view v-if="chapters.length" class="total-row">
			<!-- <text class="total-chapters">{{ totalLabel }}</text> -->
			<view v-if="!hasChapters && videoCount" class="total-progress">
				<view class="progress-bar total">
					<view class="progress-fill" :style="{ width: totalPercent + '%' }"></view>
				</view>
				<text class="progress-count">{{ learnedCount }}/{{ videoCount }}</text>
			</view>
		</view>

		<view v-for="(chapter, ci) in chapters" :key="chapterKey(chapter, ci)" class="chapter-block">
			<!-- 章节节点：名称行（+箭头）→ 进度行 -->
			<view v-if="hasChapters" class="chapter-head" :class="{ 'is-collapsed': isCollapsed(chapter, ci) }"
				@click="toggle(chapter, ci)">
				<view class="chapter-title-row">
					<text class="chapter-name">{{ chapterIndex(ci) }}.{{ chapter.title }}</text>
					<text class="arrow" :class="{ 'is-open': !isCollapsed(chapter, ci) }"></text>
				</view>
				<view class="chapter-progress-row">
					<view class="progress-bar chapter">
						<view class="progress-fill" :style="{ width: chapterPercent(chapter) + '%' }"></view>
					</view>
					<text class="progress-count">{{ chapterLearned(chapter) }}/{{ videoCountOf(chapter) }}</text>
				</view>
			</view>

			<!-- 课时列表 -->
			<view v-if="!isCollapsed(chapter, ci)" class="video-list">
				<view v-for="(video, vi) in chapter.videos || []" :key="video.id" class="video-row"
					@click="onTap(video, chapter)">
					<view class="timeline">
						<!-- 章节下只有 1 个课时时不画时间线（保留占位宽度，与其他章节的标题对齐） -->
						<template v-if="videoCountOf(chapter) > 1">
							<view class="dot" :class="dotClass(video)"></view>
							<!-- 只连接同一章节内相邻的两个课时；本课时是该章节最后一个时不再向外出线 -->
							<view v-if="vi < videoCountOf(chapter) - 1" class="line" :class="lineClass(video)"></view>
						</template>
					</view>

					<view class="video-body">
						<view class="video-main">
							<text class="video-title" :class="{ 'is-current': isCurrent(video) }">{{ video.title
							}}</text>
							<text class="video-sub">需用时:{{ formatDuration(video.duration) }}</text>
						</view>

						<view class="video-right">
							<text v-if="isTrial(video)" class="state-trial">试看</text>
							<text v-if="video.learned" class="state-done">已完成</text>
							<text v-else-if="video.learned_duration > 0" class="state-learning">已学{{
								formatDuration(video.learned_duration)
							}}</text>
							<!-- 未解锁：设计导出的锁图标 -->
							<image v-else-if="isLocked(video)" class="lock-icon" src="/static/course/icon_lock.svg"
								mode="aspectFit" />
						</view>
					</view>
				</view>
			</view>
		</view>

		<view v-if="!chapters || !chapters.length" class="empty">暂无课时</view>
	</view>
</template>

<script>
export default {
	emits: [
		'lock',
		'play',
	],

	name: 'CourseChapterTimeline',
	props: {
		// 详情接口 chapters[]
		chapters: {
			type: Array,
			default: () => []
		},
		// 当前正在播放的视频 id（高亮）
		currentVideoId: {
			type: [Number, String],
			default: 0
		},
		// 课程级权限态（详情 permission）：试看兜底用 trial_mode / trial_value
		permission: {
			type: Object,
			default: () => ({})
		},
		// 整课可看（已购/已兑换/免费）——锁标识用它判断；
		// 注意与 access 区分：`permission.access` 含「试看范围内」，不能当作整课已解锁
		fullAccess: {
			type: Boolean,
			default: false
		}
	},
	data() {
		return {
			collapsed: {},
			// 用户是否手动展开/收起过：操作过之后，数据刷新不再重置用户的展开状态
			touched: false
		}
	},
	watch: {
		chapters: {
			immediate: true,
			handler(list) {
				if (!list || !list.length) return
				const next = Object.assign({}, this.collapsed)
				list.forEach((ch, idx) => {
					const key = this.chapterKey(ch, idx)
					if (this.touched) {
						// 用户已操作过：只给「新出现的章节」设默认收起，保留用户选择
						if (next[key] === undefined) next[key] = true
						return
					}
					// 首次渲染：默认只展开第 1 个章节 + 正在学习（续播）的章节
					next[key] = !(idx === 0 || this.isCurrentChapter(ch))
				})
				this.collapsed = next
			}
		},
		// 当前播放课时变化（含弹窗「继续学习」切到别的章节）：把它所在章节自动展开，
		// 否则高亮/选中落在收起的章节里看不见。
		// 只做「展开」，不收起其它章节、也不置 touched —— 用户其它章节的手动状态保持不变。
		currentVideoId(val) {
			if (!val) return
			const list = this.chapters || []
			for (let i = 0; i < list.length; i++) {
				const ch = list[i]
				const hit = (ch.videos || []).some(v => String(v.id) === String(val))
				if (!hit) continue
				const key = this.chapterKey(ch, i)
				if (this.collapsed[key]) this.collapsed[key] = false;
				return
			}
		}
	},
	computed: {
		hasChapters() {
			// 无章节：chapters 为空，或仅一条且无标题（后端平铺课时的兜底形态）
			if (!this.chapters.length) return false
			if (this.chapters.length === 1 && !this.chapters[0].title) return false
			return true
		},
		videoCount() {
			return this.chapters.reduce((sum, c) => sum + ((c.videos || []).length), 0)
		},
		learnedCount() {
			return this.chapters.reduce((sum, c) => {
				return sum + (c.videos || []).filter(v => v.learned).length
			}, 0)
		},
		// 总行文案：有章节 → 章节数；无章节（平铺） → 课时数
		totalLabel() {
			return this.hasChapters ? `${this.chapters.length}个章节` : `${this.videoCount}个章节`
		},
		totalPercent() {
			if (!this.videoCount) return 0
			return Math.round((this.learnedCount / this.videoCount) * 100)
		}
	},
	methods: {
		// 章节唯一键（无 id 时用下标兜底，保证折叠状态可跟踪）
		chapterKey(chapter, idx) {
			const id = chapter && chapter.id
			return id !== undefined && id !== null && id !== '' ? 'c' + id : 'i' + idx
		},
		chapterIndex(ci) {
			return ci + 1
		},
		isCollapsed(chapter, idx) {
			return !!this.collapsed[this.chapterKey(chapter, idx)]
		},
		toggle(chapter, idx) {
			this.touched = true
			const key = this.chapterKey(chapter, idx)
			this.collapsed[key] = !this.collapsed[key];
		},
		// 当前正在学习的课时是否在本章节（用于首次渲染展开续播章节）
		isCurrentChapter(chapter) {
			if (!this.currentVideoId) return false
			return (chapter.videos || []).some(v => String(v.id) === String(this.currentVideoId))
		},
		videoCountOf(chapter) {
			return (chapter.videos || []).length
		},
		chapterLearned(chapter) {
			return (chapter.videos || []).filter(v => v.learned).length
		},
		chapterPercent(chapter) {
			const total = this.videoCountOf(chapter)
			if (!total) return 0
			return Math.round((this.chapterLearned(chapter) / total) * 100)
		},
		isCurrent(video) {
			return String(video.id) === String(this.currentVideoId)
		},
		// 试看判定：**按视频级字段**（接口 §2.3 chapters[].videos[]）
		// - `trial_seconds > 0` → 该视频独立试看前 N 秒（覆盖课程级配置）
		// - `is_trial = 1` → 该视频处于试看范围（后端按「有效试看秒数」派生，已含课程级 trial_mode='second' + trial_value 兜底）
		// 说明：章节级 `chapters[].is_trial` 为废弃字段（恒 0），不参与判定；课程级兜底也无需前端计算（已体现在 `is_trial` 上）
		isTrial(video) {
			if (!video) return false
			// 已购买/已兑换：不受试看限制（后端此时返回 is_trial=0、trial_limit=0）
			const p = this.permission || {}
			if (p.purchased || p.redeemed) return false
			if ((parseInt(video.trial_seconds) || 0) > 0) return true
			return parseInt(video.is_trial) === 1
		},
		// 未解锁：整课未解锁（未购/未兑换/非免费）且该课时不在试看范围
		isLocked(video) {
			if (this.fullAccess) return false
			return !this.isTrial(video)
		},
		dotClass(video) {
			if (video.learned) return 'is-done'
			if (this.isCurrent(video)) return 'is-current'
			return 'is-todo'
		},
		lineClass(video) {
			return video.learned ? 'is-done' : 'is-todo'
		},
		onTap(video, chapter) {
			// 未购买且非试看 → 加锁提示
			if (this.isLocked(video)) {
				this.$emit('lock', video)
				return
			}
			this.$emit('play', video, chapter)
		},
		formatDuration(sec) {
			const s = parseInt(sec) || 0
			if (s <= 0) return '0分0秒'
			const h = Math.floor(s / 3600)
			const m = Math.floor((s % 3600) / 60)
			const ss = s % 60
			if (h > 0) return `${h}小时${m}分${ss}秒`
			return `${m}分${ss}秒`
		}
	}
}
</script>

<style lang="less" scoped>

.chapter-timeline {
	width: 100%;

	/* 总行：有章节 → 仅「N个章节」；无章节（平铺） → 文本后紧跟总进度条 */
	.total-row {
		display: flex;
		align-items: center;
		padding: 8rpx 0 20rpx;
		// border-bottom: 1rpx solid #f2f2f2;

		.total-chapters {
			flex-shrink: 0;
			font-size: 31rpx; // 18px
			font-weight: 500;
			color: #000000;
		}

		.total-progress {
			display: flex;
			align-items: center;
			margin-left: 26rpx;
		}
	}

	.progress-bar {
		flex-shrink: 0;
		height: 14rpx; // 8px
		border-radius: 24rpx;
		background: #e6e6e6;
		overflow: hidden;

		/* 总行（无章节）进度条 —— 比章节内更短 */
		&.total {
			width: 200rpx; // 100px
		}

		/* 章节内进度条 */
		&.chapter {
			width: 300rpx; // 150px
		}

		.progress-fill {
			height: 100%;
			border-radius: 24rpx;
			background: @mainColor;
			transition: width 0.2s;
		}
	}

	.progress-count {
		margin-left: 16rpx;
		flex-shrink: 0;
		font-size: 26rpx; // 15px
		color: #999999;
	}

	.chapter-block {
		margin-bottom: 0;
	}

	/* 章节之间分割线：非首个章节的「章节头」上方一条（即上一章最后一个课时与其之间） */
	.chapter-block+.chapter-block .chapter-head {
		border-top: 1rpx solid #f2f2f2;
	}

	/* 章节头：名称行 + 进度行（进度在名称下方） */
	.chapter-head {
		padding: 20rpx 0 18rpx;
		border-bottom: 1rpx solid #f2f2f2;

		/* 收起时下方不再分割（避免与下一章节头上方的那条线形成双线） */
		&.is-collapsed {
			border-bottom: none;
		}

		.chapter-title-row {
			display: flex;
			align-items: center;
			justify-content: space-between;

			.chapter-name {
				flex: 1;
				font-size: 31rpx; // 18px
				font-weight: 500;
				color: #282828;
				margin-right: 16rpx;
				overflow: hidden;
				text-overflow: ellipsis;
				white-space: nowrap;
			}

			.arrow {
				width: 16rpx;
				height: 16rpx;
				flex-shrink: 0;
				/* 右侧留边：盒子旋转 45° 后外接框变大（16rpx → 约 22.6rpx），加上 translateY
				   在旋转坐标系里的偏移，可视右尖端比盒子再多出约 6rpx，看起来会贴住卡片右边；
				   留 10rpx 后可视右边距 ≈ 32rpx，与设计稿一致（设计稿 19px @440 宽 ≈ 32rpx） */
				margin-right: 10rpx;
				border-right: 3rpx solid #999999;
				border-bottom: 3rpx solid #999999;
				transform: rotate(45deg) translateY(-4rpx);
				transition: transform 0.2s;

				&.is-open {
					transform: rotate(-135deg) translateY(-4rpx);
				}
			}
		}

		.chapter-progress-row {
			margin-top: 18rpx;
			display: flex;
			align-items: center;
		}
	}

	.video-list {
		padding-bottom: 10rpx;
	}

	/* 课时行之间不加分割线（只用时间线连线区分） */
	.video-row {
		display: flex;
		align-items: stretch;
	}

	/* 时间线：圆点 + 连接线（线用绝对定位延伸到下一课时圆点，保证连续且末点不出线） */
	.timeline {
		position: relative;
		width: 42rpx;
		flex-shrink: 0;

		.dot {
			position: relative;
			z-index: 1;
			margin: 28rpx auto 0;
			width: 16rpx;
			height: 16rpx;
			border-radius: 50%;
			background: #d9d9d9;

			&.is-done {
				background: #f9a51d;
			}

			&.is-current {
				background: @mainColor;
			}
		}

		.line {
			position: absolute;
			left: 50%;
			transform: translateX(-50%);
			top: 46rpx; // 圆点底（28 + 16）+ 间隙
			bottom: -28rpx; // 延伸到下一课时圆点顶部（下一行圆点 margin-top = 28rpx）
			width: 2rpx;
			background: #e6e6e6;

			&.is-done {
				background: #f9a51d;
			}
		}
	}

	.video-body {
		flex: 1;
		min-width: 0;
		display: flex;
		align-items: flex-start;
		justify-content: space-between;
		padding: 16rpx 0 24rpx;
	}

	.video-main {
		flex: 1;
		min-width: 0;
		padding-right: 16rpx;
		display: flex;
		flex-direction: column;

		.video-title {
			font-size: 30rpx; // 18px
			line-height: 40rpx;
			color: #1e1e1e;
			overflow: hidden;
			text-overflow: ellipsis;
			white-space: nowrap;

			&.is-current {
				color: @mainColor;
			}
		}

		.video-sub {
			margin-top: 8rpx;
			font-size: 24rpx; // 14px
			color: #999999;
		}
	}

	/* 右侧：试看 / 已完成 / 已学xx / 锁 */
	.video-right {
		display: flex;
		flex-direction: column;
		align-items: flex-end;
		flex-shrink: 0;
		min-width: 110rpx;

		.state-trial {
			font-size: 24rpx;
			color: @mainColor;
		}

		/* 未解锁锁图标（设计导出素材 static/course/icon_lock.svg，自带 #CCCCCC 填充） */
		.lock-icon {
			width: 30rpx;
			height: 30rpx;
		}

		.state-done {
			font-size: 24rpx;
			color: #00cb69;
		}

		.state-learning {
			font-size: 24rpx;
			color: #999999;
		}

		.state-trial+.state-done {
			margin-top: 8rpx;
		}
	}

	.empty {
		padding: 80rpx 0;
		text-align: center;
		font-size: 26rpx;
		color: #999999;
	}
}
</style>
