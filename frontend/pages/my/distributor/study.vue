<template>
	<view class="study-page">
		<nav-bar title="圆康开班课" title-color="#000" background="#ffffff" @click-left="back" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>

		<mescroll-uni :top="barH + 'px'" :up="upOption" :down="downOption" @init="mescrollInit" @up="upCallback">
			<view class="course-list-inner">
				<view v-for="(course, index) in courseList" :key="index" class="course-card"
					:class="{ locked: course.locked }" @click="onStudy(course)">
					<image class="course-cover" :src="course.image" mode="aspectFill"></image>

					<view v-if="course.locked" class="lock-mask">
						<view class="lock-icon"></view>
						<view class="lock-tip">完成上一课程后解锁</view>
					</view>

					<view class="course-info">
						<view class="course-desc">{{ course.desc }}</view>

						<view class="progress-circle" :class="course.statusClass">
							<view class="progress-num">{{ course.progress }}%</view>
							<view class="progress-label">{{ course.statusText }}</view>
						</view>

						<view class="course-btn" :class="course.statusClass">
							<text>{{ course.btnText }}</text>
						</view>
					</view>
				</view>
			</view>
		</mescroll-uni>

		<!-- 「已完成开班课学习，可以进入考试」引导弹窗（统一二次确认组件，禁止 uni.showModal） -->
		<confirm-popup ref="confirm" />
	</view>
</template>

<script>
// 分销员培训（开班课）列表：已迁移到 /api/course/class/list（界面保持不变）
import { openClassList, distributorStatus } from "@/api";
// 统一二次确认弹窗（与详情页同一组件，保证两处按钮一致）
import ConfirmPopup from '@/components/course/confirm-popup.vue';
// 「培训完成」引导弹窗的跨页去重（详情页弹过则列表页不再重复弹）
import { consumeExamTipShown } from '@/utils/openClass.js';
import { getRequest } from '@/utils/net'

export default {
	components: {
		ConfirmPopup
	},
	data() {
		return {
			barH: uni.getSystemInfoSync().statusBarHeight + 44,
			courseList: [],
			// 分销入驻状态（1签署/2待培训/3待考试/4考试通过/5已注册）：
			// 首屏用「我的」带入的值，进入/回到本页时再由 onShow 拉取最新值
			distStatus: 0,
			// 入驻状态请求：列表请求回来时等它，避免状态未就绪就判断「培训是否已完成」
			distStatusTask: Promise.resolve(),
			examTipShown: false, // 引导弹窗本次进入是否已弹过
			downOption: {
				use: false,
			},
			upOption: {
				textLoading: "加载中...",
				use: true,
				auto: true,
				page: {
					num: 0,
					size: 10,
				},
				noMoreSize: 1,
				empty: {
					use: true,
					icon: "",
					tip: "暂无数据~",
				}
			}
		}
	},
	onLoad(options) {
		// 「我的」任务卡跳过来时带的分销入驻状态：仅作首屏初始值，
		// onShow 会再拉一次最新状态（带入值可能在学完课程后已过期）
		this.distStatus = parseInt(options && options.status) || 0;
	},
	onShow() {
		// 每次进入/回到本页都重新拉入驻状态：从详情页学完最后一节返回本页时，
		// 带入/上次的状态（如 2=待培训）已过期，不刷新就无法提示「去考试」
		this.distStatusTask = this.fetchDistStatus();
		if (this.mescroll) {
			this.courseList = [];
			this.mescroll.resetUpScroll();
		}
	},
	methods: {
		back() {
			uni.navigateBack();
		},
		mapStatus(learningStatus) {
			switch (parseInt(learningStatus)) {
				case 2:
					return { statusClass: 'done', statusText: '已完成', btnText: '重新学习' };
				case 1:
					return { statusClass: 'doing', statusText: '进行中', btnText: '继续学习' };
				default:
					return { statusClass: 'todo', statusText: '未开始', btnText: '开始学习' };
			}
		},
		mescrollInit(mescroll) {
			this.mescroll = mescroll;
		},
		upCallback(page) {
			let params = {
				page: page.num,
				limit: page.size,
			};
			getRequest(openClassList, params).then(res => {
				if (res.data.code == 0) {
					let data = res.data.data || {};
					let arr = data.list || [];
					if (page.num === 1) {
						this.courseList = []
					}
					this.courseList = this.courseList.concat(arr.map(item => {
						let st = this.mapStatus(item.learning_status);
						let cover = item.cover_image || {};
						return {
							id: item.id,
							image: cover.url || item.cover_image_url || '',
							desc: item.title,
							progress: item.progress || 0,
							statusText: st.statusText,
							statusClass: st.statusClass,
							btnText: st.btnText,
							learning_status: item.learning_status
						};
					}));
					this.markLockState();
					// 培训已完成（全部开班课学完 / 入驻状态=3 待考试）→ 弹窗引导进入考试
					// 等入驻状态就绪后再判断（onShow 已发起最新状态请求，见 distStatusTask）
					if (page.num === 1) {
						this.distStatusTask.then(() => {
							if (this.isTrainingFinished(data)) this.showExamTip();
						});
					}
					setTimeout(() => {
						this.mescroll.endSuccess(arr.length)
					}, 50)
				} else {
					setTimeout(() => {
						this.mescroll.endSuccess(0)
					}, 50)
					uni.showToast({
						title: res.data.msg,
						icon: "none"
					});
					// 40102 非分销员 / 40104 分销员被回收 → 返回上一页
					if (res.data.code == 40102 || res.data.code == 40104) {
						setTimeout(() => {
							uni.navigateBack();
						}, 800);
					}
				}
			})
		},
		onStudy(course) {
			if (course.locked) {
				uni.showToast({
					title: '请先完成上一门课程',
					icon: 'none'
				});
				return;
			}
			uni.navigateTo({
				// 带上入驻状态：学习页据此判断是否需要弹「进入考试」引导
				// （已通过考试的用户看新上的课程时只提示「课程学习完成」）
				url: `/pages/my/distributor/studyDetail?id=${course.id}&status=${this.distStatus}`
			});
		},
		// 拉取分销入驻状态（失败静默：不影响课程列表展示，状态按 0 处理）
		fetchDistStatus() {
			return getRequest(distributorStatus).then(res => {
				if (res && res.data && res.data.code == 0) {
					this.distStatus = parseInt(res.data.data && res.data.data.status) || 0;
				}
			}).catch(() => { });
		},
		// 培训是否已完成：入驻状态 3（待考试）并且列表接口标记 training_finished。
		// 状态 3 表示尚未通过考试 → 需要引导；已通过考试（≥4）不在此列，不弹引导
		isTrainingFinished(data) {
			return this.distStatus === 3 && !!(data && data.training_finished);
		},
		// 「已完成开班课的学习，可以进入考试」弹窗（与详情页引导弹窗保持一致：只保留「去考试」）
		showExamTip() {
			if (this.examTipShown) return;
			// 刚在详情页学完最后一节已弹过 → 本次不重复弹（见 utils/openClass.js）
			if (consumeExamTipShown()) return;
			this.examTipShown = true;
			this.$refs.confirm.open({
				title: '温馨提示',
				content: '您已完成开班课的学习，是否进入考试',
				// 点屏幕不消失：遮罩点击关闭已禁用，只能通过按钮关闭
				maskClick: false,
				cancelText: '稍后再说',
				confirmText: '去考试'
			}).then(ok => {
				if (ok) {
					uni.navigateTo({ url: '/pages/my/distributor/exam' });
				}
			});
		},
		// 顺序解锁：仅当上一课程已完成(learning_status=2)时，下一课程才解锁
		markLockState() {
			let prevCompleted = true;
			this.courseList.forEach((course, idx) => {
				if (idx === 0) {
					course.locked = false;
				} else {
					course.locked = !prevCompleted;
				}
				prevCompleted = course.learning_status === 2;
			});
		}
	}
}
</script>

<style lang="less" scoped>
page {
	background: #f5f5f5;
}

.study-page {
	min-height: 100%;
	background-color: #f5f5f5;
}

.course-list-inner {
	padding: 36rpx 30rpx 60rpx;
}

.course-card {
	display: flex;
	align-items: stretch;
	background: #ffffff;
	border-radius: 16rpx;
	padding: 24rpx;
	margin-bottom: 30rpx;
	overflow: hidden;
	box-shadow: 0 6rpx 18rpx 0 rgba(26, 25, 26, 0.04);

	.course-cover {
		width: 200rpx;
		height: 200rpx;
		border-radius: 16rpx;
		flex-shrink: 0;
	}

	&.locked {
		position: relative;

		.course-cover {
			filter: grayscale(1);
			opacity: 0.6;
		}

		.course-info {
			opacity: 0.6;
		}
	}

	.lock-mask {
		position: absolute;
		top: 0;
		left: 0;
		right: 0;
		bottom: 0;
		border-radius: 16rpx;
		background: rgba(0, 0, 0, 0.35);
		display: flex;
		flex-direction: column;
		align-items: center;
		justify-content: center;
		z-index: 2;

		.lock-icon {
			position: relative;
			width: 44rpx;
			height: 34rpx;
			border: 6rpx solid #ffffff;
			border-radius: 8rpx;
			background: transparent;

			&::before {
				content: '';
				position: absolute;
				top: -26rpx;
				left: 50%;
				transform: translateX(-50%);
				width: 30rpx;
				height: 26rpx;
				border: 6rpx solid #ffffff;
				border-bottom: none;
				border-radius: 16rpx 16rpx 0 0;
			}

			&::after {
				content: '';
				position: absolute;
				top: 10rpx;
				left: 50%;
				transform: translateX(-50%);
				width: 8rpx;
				height: 8rpx;
				border-radius: 50%;
				background: #ffffff;
			}
		}

		.lock-tip {
			margin-top: 12rpx;
			font-size: 22rpx;
			color: #ffffff;
			text-align: center;
			padding: 0 12rpx;
		}
	}

	.course-info {
		position: relative;
		flex: 1;
		margin-left: 24rpx;
		display: flex;
		flex-direction: column;
		justify-content: space-between;
		min-height: 200rpx;

		.course-desc {
			font-size: 30rpx;
			color: #454545;
			line-height: 44rpx;
			word-break: break-all;
			padding-right: 130rpx;
			display: -webkit-box;
			-webkit-line-clamp: 3;
			-webkit-box-orient: vertical;
			overflow: hidden;
			text-overflow: ellipsis;
		}

		.progress-circle {
			position: absolute;
			top: 40rpx;
			right: 0;
			width: 110rpx;
			height: 110rpx;
			border-radius: 50%;
			border: 4rpx solid #d9d9d9;
			background: #ffffff;
			display: flex;
			flex-direction: column;
			align-items: center;
			justify-content: center;

			.progress-num {
				font-size: 32rpx;
				font-weight: 500;
				line-height: 1;
			}

			.progress-label {
				font-size: 22rpx;
				margin-top: 4rpx;
			}

			&.done {
				border-color: #62b140;

				.progress-num {
					color: #62b140;
				}

				.progress-label {
					color: #62b140;
				}
			}

			&.doing {
				border-color: #ff5500;

				.progress-num {
					color: #ff5500;
				}

				.progress-label {
					color: #ff5500;
				}
			}

			&.todo {
				border-color: #d9d9d9;

				.progress-num {
					color: #d9d9d9;
				}

				.progress-label {
					color: #d9d9d9;
				}
			}
		}

		.course-btn {
			align-self: flex-start;
			display: flex;
			align-items: center;
			justify-content: center;
			width: 150rpx;
			height: 50rpx;
			border-radius: 12rpx;
			border: 2rpx solid #d9d9d9;
			font-size: 24rpx;

			text {
				color: #999999;
			}

			&.done {
				border-color: #62b140;

				text {
					color: #62b140;
				}
			}

			&.doing {
				border-color: #ff5500;

				text {
					color: #ff5500;
				}
			}

			&.todo {
				border-color: #4ea5ec;

				text {
					color: #4ea5ec;
				}
			}
		}
	}
}
</style>
