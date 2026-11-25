<template>
	<view class="exam-page">
		<!-- 顶部导航 + 倒计时 -->
		<nav-bar background="#ffffff" @click-left="onBack" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
			<view class="countdown" :class="{ urgent: remainSeconds <= 60 }">
				考试剩余：{{ countdownText }}
			</view>
		</nav-bar>

		<!-- 加载中 -->
		<view v-if="loading" class="loading-tip">加载中...</view>

		<!-- 考试内容 -->
		<scroll-view v-else scroll-y class="exam-scroll">
			<view class="exam-content">
				<!-- 考试须知 -->
				<view class="notice-section">
					<view class="notice-title">考试须知</view>
					<view class="notice-text">
						<text>1、本试卷满分 {{ totalScore }} 分，{{ config.pass_score }} 分及以上为合格；</text>
						<text>2、试题全部出自财商学习培训，答题依据培训标准答案作答。</text>
					</view>
				</view>

				<!-- 题目分组 -->
				<view v-for="(section, sIndex) in sections" :key="sIndex" class="section-block">
					<view class="section-title">
						{{ section.title }}（共 {{ section.questions.length }} 题，每题 {{ section.perScore }} 分，共
						{{ section.totalScore }} 分）
					</view>
					<view v-for="(q, qIndex) in section.questions" :key="q.id" class="question-card">
						<!-- 题号 + 题干 -->
						<view class="question-header">
							<view class="q-num-badge">{{ padZero(qIndex + 1) }}</view>
							<view class="q-text">{{ q.title }}</view>
						</view>
						<!-- 选项列表 -->
						<view class="options-list">
							<view v-for="(optText, optKey) in q.options" :key="optKey" class="option-row"
								@click="selectOption(q, optKey)">
								<view class="option-text">{{ optKey }}. {{ optText }}</view>
								<view class="option-circle" :class="{ selected: userAnswers[q.id] === optKey }">
									<view v-if="userAnswers[q.id] === optKey" class="checkmark"></view>
								</view>
							</view>
						</view>
					</view>
				</view>

				<!-- 提交按钮（跟随滚动，在页面最底部） -->
				<view class="submit-area">
					<view class="submit-btn" :class="{ disabled: !allAnswered }" @click="onSubmit">
						提交答案
					</view>
				</view>
			</view>
		</scroll-view>

		<!-- 退出考试确认弹窗 -->
		<view v-if="showBackModal" class="modal-mask" @click="cancelBack">
			<view class="modal-dialog" @click.stop>
				<view class="modal-title">提示</view>
				<view class="modal-content">您的考试还未完成，现在离开本次考试将作废。确定退出吗？</view>
				<view class="modal-actions">
					<view class="modal-btn cancel-btn" @click="cancelBack">继续考试</view>
					<view class="modal-btn confirm-btn" @click="confirmBack">确定退出</view>
				</view>
			</view>
		</view>

		<!-- 提交答案确认弹窗 -->
		<view v-if="showSubmitModal" class="modal-mask" @click="cancelSubmit">
			<view class="modal-dialog" @click.stop>
				<view class="modal-title">提示</view>
				<view class="modal-content">确定要提交答案吗？</view>
				<view class="modal-actions">
					<view class="modal-btn cancel-btn" @click="cancelSubmit">取消</view>
					<view class="modal-btn confirm-btn" @click="confirmSubmit">确定提交</view>
				</view>
			</view>
		</view>
	</view>
</template>

<script>import { getRequest, postRequest } from '@/utils/net'


import {
	distributorExamConfig,
	distributorExamQuestions,
	distributorExamSubmit,
	distributorExamResult,
	getUserInfo
} from "@/api";

export default {
	data() {
		return {
			loading: true,
			config: {
				pass_score: 60,
				choice_count: 0,
				judge_count: 0,
				choice_score: 0,
				judge_score: 0,
				total_score: 100,
				exam_duration: 1800
			},
			questions: [],
			userAnswers: {},
			// 倒计时
			remainSeconds: 0,
			timer: null,
			submitting: false,
			showBackModal: false,
			showSubmitModal: false,
			allAnswered: false,
			answeredCount: 0,
			// 考前身份快照：注册完成后 is_zero_distributor 会被清零，
			// 结果页文案需按「考前身份」判定，故进入本页时先记录
			isZeroDistributorSnapshot: false
		}
	},
	computed: {
		// 倒计时显示文本
		countdownText() {
			let s = this.remainSeconds;
			let m = Math.floor(s / 60);
			let sec = s % 60;
			return (m < 10 ? '0' : '') + m + '分' + (sec < 10 ? '0' : '') + sec + '秒';
		},
		// 满分 = 选择题总分 + 判断题总分
		totalScore() {
			return parseFloat(this.config.total_score) || 0;
		},
		// 按题型分组
		sections() {
			let choiceList = this.questions.filter(q => q.question_type === 1);
			let judgeList = this.questions.filter(q => q.question_type === 2);
			// 从config接口获取每题分值
			let choicePer = parseFloat(this.config.choice_score) || 0;
			let judgePer = parseFloat(this.config.judge_score) || 0;
			let choiceTotal = choiceList.length ? (choiceList.length * choicePer) : 0;
			let judgeTotal = judgeList.length ? (judgeList.length * judgePer) : 0;
			let result = [];
			if (choiceList.length) {
				result.push({
					title: '一、单项选择题',
					questions: choiceList,
					perScore: choicePer,
					totalScore: choiceTotal
				});
			}
			if (judgeList.length) {
				result.push({
					title: choiceList.length ? '二、判断题' : '一、判断题',
					questions: judgeList,
					perScore: judgePer,
					totalScore: judgeTotal
				});
			}
			return result;
		}
	},
	onLoad() {
		this.captureIdentitySnapshot();
		this.init();
	},
	onUnload() {
		this.clearTimer();
	},
	methods: {
		padZero(n) {
			return n < 10 ? '0' + n : '' + n;
		},
		// 考前身份快照（0元分销员专属文案的判定依据）
		// 说明：考试通过即完成入驻注册，is_zero_distributor 会被清零，
		// 因此必须在进入本页时（尚未提交）记录身份，不能等提交后再查。
		captureIdentitySnapshot() {
			const cached = uni.getStorageSync('vuex_user') || {};
			const v = cached.is_zero_distributor;
			if (v !== undefined && v !== null && v !== '') {
				this.isZeroDistributorSnapshot = Number(v) === 1;
				return;
			}
			// 缓存缺失时补取一次（失败静默，按非 0元 处理）
			getRequest(getUserInfo).then(res => {
				if (res.data.code == 0 && res.data.data && res.data.data.info) {
					this.isZeroDistributorSnapshot = Number(res.data.data.info.is_zero_distributor) === 1;
				}
			}).catch(() => { });
		},
		init() {
			this.loading = true;
			// 并行获取配置和题目
			Promise.all([
				getRequest(distributorExamConfig),
				getRequest(distributorExamQuestions)
			]).then(([configRes, questionsRes]) => {
				this.loading = false;
				// 解析配置
				if (configRes.data.code == 0 && configRes.data.data) {
					this.config = configRes.data.data;
				}
				// 解析题目
				if (questionsRes.data.code == 0 && questionsRes.data.data) {
					let list = questionsRes.data.data.questions || [];
					// 统一处理 options 格式：JSON字符串→对象，数组→对象
					list.forEach(q => {
						if (typeof q.options === 'string') {
							try { q.options = JSON.parse(q.options); } catch (e) { q.options = {}; }
						}
						if (Array.isArray(q.options)) {
							let obj = {};
							q.options.forEach((val, idx) => {
								obj[String.fromCharCode(65 + idx)] = val;
							});
							q.options = obj;
						}
					});
					this.questions = list;
					// 预初始化 userAnswers，确保 Vue 2 能追踪每个题目的属性变更
					let initAnswers = {};
					list.forEach(q => {
						initAnswers[q.id] = '';
					});
					this.userAnswers = initAnswers;
					// 开始倒计时
					this.remainSeconds = questionsRes.data.data.duration || this.config.exam_duration || 1800;
					this.startTimer();
				} else {
					uni.showToast({ title: questionsRes.data.msg || '获取题目失败', icon: 'none' });
				}
			}).catch(() => {
				this.loading = false;
				uni.showToast({ title: '加载失败，请重试', icon: 'none' });
			});
		},
		startTimer() {
			this.clearTimer();
			this.timer = setInterval(() => {
				this.remainSeconds--;
				if (this.remainSeconds <= 0) {
					this.clearTimer();
					// 时间到，自动提交
					uni.showToast({ title: '考试时间已到，自动提交', icon: 'none' });
					this.doSubmit(true);
				}
			}, 1000);
		},
		clearTimer() {
			if (this.timer) {
				clearInterval(this.timer);
				this.timer = null;
			}
		},
		selectOption(question, key) {
			// 转为字符串存储，避免数字 0 被当作 falsy
			this.userAnswers[question.id] = String(key);
			this.checkAllAnswered();
		},
		checkAllAnswered() {
			let count = 0;
			if (this.questions.length === 0) {
				this.allAnswered = false;
				this.answeredCount = 0;
				return;
			}
			for (let i = 0; i < this.questions.length; i++) {
				let ans = this.userAnswers[this.questions[i].id];
				if (ans !== '' && ans !== undefined && ans !== null) {
					count++;
				}
			}
			this.answeredCount = count;
			this.allAnswered = (count === this.questions.length);
		},
		onBack() {
			this.showBackModal = true;
		},
		confirmBack() {
			this.showBackModal = false;
			this.clearTimer();
			uni.switchTab({ url: '/pages/my/my' });
		},
		cancelBack() {
			this.showBackModal = false;
		},
		onSubmit() {
			if (!this.allAnswered) {
				uni.showToast({ title: '请完成所有题目后再提交', icon: 'none' });
				return;
			}
			if (this.submitting) return;
			this.showSubmitModal = true;
		},
		confirmSubmit() {
			this.showSubmitModal = false;
			this.doSubmit(false);
		},
		// 考试通过成为分销员后，重新拉取用户信息并刷新 IM 权限；
		// 若获得 IM 访问权限（im_status === 1）则主动初始化 IM，
		// 避免仅依赖 App 前后台生命周期导致 IM 不初始化、商信入口不显示。
		syncImPermission() {
			getRequest(getUserInfo).then(res => {
				if (res.data.code == 0) {
					const info = res.data.data.info || {};
					// 同步到本地缓存，保证下次冷启动也能读到最新 im_status
					uni.setStorageSync('vuex_user', info);
					this.$store.commit('setImStatus', info.im_status);
					if (Number(info.im_status) === 1) {
						this.$store.dispatch('im/initIM').catch(() => {});
					}
				}
			}).catch(() => {});
		},
		cancelSubmit() {
			this.showSubmitModal = false;
		},
		doSubmit(isAuto) {
			this.submitting = true;
			// 组装答题数据
			let answers = this.questions.map(q => ({
				question_id: q.id,
				answer: this.userAnswers[q.id]
			}));
			postRequest(distributorExamSubmit, { answers }, true).then(res => {
				this.submitting = false;
				this.clearTimer();
				if (res.data.code == 0) {
					let data = res.data.data;
					// data 为字符串表示通过，为对象表示未通过
					if (typeof data === 'string') {
						// 考试通过，已成为分销员
						// 重新拉取用户信息：刷新 IM 访问权限（im_status），
						// 若获得权限则主动初始化 IM（不依赖 App 前后台生命周期）
						this.syncImPermission();
						// 通过时接口不返回分数，需调结果接口获取
						getRequest(distributorExamResult).then(r => {
							let score = 100;
							if (r.data.code == 0 && r.data.data) {
								score = r.data.data.last_score || 100;
							}
							uni.setStorageSync('examResult', {
								is_pass: true,
								is_zero_distributor: this.isZeroDistributorSnapshot ? 1 : 0,
								score: score,
								pass_score: this.config.pass_score,
								total_score: this.totalScore,
								detail: {},
								questions: this.questions,
								msg: data
							});
							uni.redirectTo({ url: '/pages/my/distributor/examResult' });
						}).catch(() => {
							uni.setStorageSync('examResult', {
								is_pass: true,
								is_zero_distributor: this.isZeroDistributorSnapshot ? 1 : 0,
								score: 100,
								pass_score: this.config.pass_score,
								total_score: this.totalScore,
								detail: {},
								questions: this.questions,
								msg: data
							});
							uni.redirectTo({ url: '/pages/my/distributor/examResult' });
						});
					} else {
						// 考试未通过
						uni.setStorageSync('examResult', {
							is_pass: false,
							is_zero_distributor: this.isZeroDistributorSnapshot ? 1 : 0,
							score: data.score,
							pass_score: data.pass_score,
							total_score: this.totalScore,
							correct_count: data.correct_count,
							total_questions: data.total_questions,
							detail: data.detail || {},
							questions: this.questions,
							msg: res.data.msg
						});
						// 跳转到结果页
						uni.redirectTo({ url: '/pages/my/distributor/examResult' });
					}
				} else {
					uni.showToast({ title: res.data.msg || '提交失败', icon: 'none' });
					if (!isAuto) {
						// 非自动提交失败时恢复计时
						this.startTimer();
					}
				}
			}).catch(() => {
				this.submitting = false;
				uni.showToast({ title: '提交失败，请重试', icon: 'none' });
				if (!isAuto) {
					this.startTimer();
				}
			});
		}
	}
}
</script>

<style lang="less" scoped>
page {
	background: #f5f5f5;
}

.exam-page {
	min-height: 100vh;
	display: flex;
	flex-direction: column;

	.countdown {
		width: 100%;
		text-align: center;
		font-size: 32rpx;
		font-weight: 500;
		line-height: 44px;
		color: #e36e6e;

		&.urgent {
			color: #ff0000;
		}
	}

	.loading-tip {
		flex: 1;
		display: flex;
		align-items: center;
		justify-content: center;
		color: #999999;
		font-size: 28rpx;
	}

	.exam-scroll {
		flex: 1;
	}

	.exam-content {
		padding: 0 30rpx 40rpx;
	}

	// 考试须知
	.notice-section {
		padding: 20rpx 0 10rpx;

		.notice-title {
			font-size: 32rpx;
			font-weight: 500;
			color: #666666;
			margin-bottom: 10rpx;
		}

		.notice-text {
			font-size: 24rpx;
			color: #999999;
			line-height: 40rpx;

			text {
				display: block;
			}
		}
	}

	// 题目分组标题
	.section-title {
		font-size: 30rpx;
		font-weight: 500;
		color: #333333;
		margin: 24rpx 0 16rpx;
	}

	// 题目卡片
	.question-card {
		position: relative;
		background: #ffffff;
		border-radius: 16rpx;
		padding: 30rpx 24rpx 20rpx;
		margin-bottom: 24rpx;
		box-shadow: 0 4rpx 12rpx 0 rgba(26, 25, 26, 0.04);
	}

	.question-header {
		display: flex;
		align-items: flex-start;
		margin-bottom: 20rpx;

		.q-num-badge {
			flex-shrink: 0;
			width: 48rpx;
			height: 42rpx;
			line-height: 42rpx;
			text-align: center;
			border-radius: 8rpx;
			background: #33cc82;
			color: #ffffff;
			font-size: 24rpx;
			margin-right: 16rpx;
		}

		.q-text {
			flex: 1;
			font-size: 30rpx;
			font-weight: 500;
			color: #333333;
			line-height: 42rpx;
			word-break: break-all;
		}
	}

	// 选项列表
	.options-list {
		.option-row {
			display: flex;
			align-items: center;
			justify-content: space-between;
			padding: 20rpx 20rpx;
			background: #f5f5f5;
			border-radius: 12rpx;
			margin-bottom: 12rpx;

			.option-text {
				flex: 1;
				font-size: 28rpx;
				color: #454545;
				line-height: 40rpx;
			}

			.option-circle {
				flex-shrink: 0;
				width: 32rpx;
				height: 32rpx;
				border-radius: 50%;
				border: 2rpx solid #999999;
				background: #ffffff;
				display: flex;
				align-items: center;
				justify-content: center;
				margin-left: 20rpx;

				&.selected {
					border-color: #33cc82;
					background: #33cc82;
				}

				// CSS绘制勾选标记
				.checkmark {
					width: 12rpx;
					height: 6rpx;
					border-left: 3rpx solid #ffffff;
					border-bottom: 3rpx solid #ffffff;
					transform: rotate(-45deg) translate(1rpx, -1rpx);
				}
			}
		}
	}

	// 提交按钮区域
	.submit-area {
		padding: 40rpx 60rpx 60rpx;

		.submit-btn {
			height: 88rpx;
			line-height: 88rpx;
			text-align: center;
			border-radius: 45rpx;
			background-image: linear-gradient(90deg, #ff8345 0%, #ff5500 100%);
			color: #ffffff;
			font-size: 32rpx;
			font-weight: 500;

			&.disabled {
				background: #cccccc;
				pointer-events: none;
			}
		}
	}

	// 退出考试确认弹窗
	.modal-mask {
		position: fixed;
		top: 0;
		left: 0;
		right: 0;
		bottom: 0;
		background: rgba(0, 0, 0, 0.5);
		z-index: 999;
		display: flex;
		align-items: center;
		justify-content: center;
	}

	.modal-dialog {
		width: 600rpx;
		background: #ffffff;
		border-radius: 24rpx;
		overflow: hidden;

		.modal-title {
			text-align: center;
			font-size: 32rpx;
			font-weight: 600;
			color: #333333;
			padding: 40rpx 0 20rpx;
		}

		.modal-content {
			text-align: center;
			font-size: 28rpx;
			color: #666666;
			line-height: 42rpx;
			padding: 0 40rpx 40rpx;
		}

		.modal-actions {
			display: flex;
			border-top: 2rpx solid #eeeeee;
		}

		.modal-btn {
			flex: 1;
			text-align: center;
			padding: 28rpx 0;
			font-size: 30rpx;

			&.cancel-btn {
				color: #999999;
				border-right: 2rpx solid #eeeeee;
			}

			&.confirm-btn {
				color: #FF5500;
				font-weight: 500;
			}
		}
	}
}
</style>
