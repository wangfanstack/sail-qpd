<template>
	<view class="result-page">
		<!-- 顶部导航 -->
		<nav-bar title="考试结果" title-color="#000" background="#ffffff" @click-left="onBack" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>

		<scroll-view scroll-y class="result-scroll">
			<view class="result-content">
				<!-- ========== 考试通过：邀请卡片（Figma 设计） ========== -->
				<template v-if="result.is_pass">
					<view class="pass-card">
						<!-- 通过图标 -->
						<view class="pass-avatar">
							<image src="/static/my/distributor/pass.png" mode="aspectFill" class="pass-avatar-img" />
						</view>
						<!-- 分数 -->
						<view class="pass-score-row">
							<text class="pass-score">{{ result.score }}</text>
							<text class="pass-score-unit">分</text>
						</view>
						<!-- 恭喜文案 -->
						<view class="pass-msg">{{ passMsg }}</view>
						<!-- 满分说明 -->
						<view class="pass-info">本试卷满分 {{ result.total_score || 100 }} 分，{{ result.pass_score }} 分及以上为合格。
						</view>
						<!-- 分割线 -->
						<view class="pass-divider"></view>
						<!-- 二维码 + 邀请信息 -->
						<view class="pass-invite">
							<view class="pass-qr-box">
								<image v-if="codeImg" :src="codeImg" class="pass-qr-img" mode="aspectFill" />
							</view>
							<view class="pass-invite-info">
								<view class="invite-line">码上邀请好友加入圆康！</view>
								<view class="invite-line">邀请码：{{ code }}</view>
								<view class="invite-line">
									<image :src="headImg" class="invite-avatar" />圆康-{{ nickName }}
								</view>
							</view>
						</view>
					</view>

					<!-- 底部按钮 -->
					<view class="pass-actions">
						<view class="action-btn action-back" @click="onBack">返回</view>
						<view class="action-btn action-save" @click="saveCardImage">保存图片</view>
					</view>
				</template>

				<!-- ========== 考试未通过：保持原样 ========== -->
				<template v-else>
					<!-- 成绩概览 -->
					<view class="score-card">
						<view class="score-detail">
							<view class="score-num fail">
								{{ result.score }}
								<text class="score-unit">分</text>
							</view>
							<view class="score-msg">很遗憾，考试不合格！</view>
							<view class="score-info">
								<text>本次考试满分{{ result.total_score || 100 }}分，{{ result.pass_score }} 分及以上为合格。</text>
							</view>
							<!-- 未通过显示重新考试 -->
							<view class="retry-btn" @click="retryExam">重新考试</view>
						</view>
					</view>

					<!-- 错题列表（仅未通过时显示） -->
					<view v-if="wrongQuestions.length" class="wrong-section">
						<view class="wrong-section-title">
							<text class="wrong-title-text">错题回顾（{{ wrongQuestions.length }}题）</text>
						</view>
						<view class="wrong-list">
							<view v-for="(wq, index) in wrongQuestions" :key="index" class="wrong-card">
								<view class="wrong-card-header">
									<view class="wrong-num">{{ index + 1 }}</view>
									<view class="wrong-title">{{ wq.title }}</view>
								</view>
								<view class="wrong-options">
									<view v-for="(optText, optKey) in wq.options" :key="optKey" class="wrong-opt"
										:class="{
											'opt-wrong': optKey === wq.user_answer && !wq.is_right,
											'opt-right': optKey === wq.correct_answer
										}">
										<text class="opt-key">{{ optKey }}</text>
										<text class="opt-text">{{ optText }}</text>
										<text class="opt-icon" v-if="optKey === wq.user_answer && !wq.is_right">×</text>
										<text class="opt-icon" v-else-if="optKey === wq.correct_answer">✓</text>
									</view>
								</view>
							</view>
						</view>
					</view>
				</template>
			</view>
		</scroll-view>

		<!-- 二维码生成画布（隐藏） -->
		<view class="ecode">
			<canvas canvas-id="qrcode" style="width: 150px; margin: 0 auto;" />
		</view>

		<!-- 卡片图片绘制 -->
		<canvasdrawer :painting="painting" @getImage="eventGetImage" />
	</view>
</template>

<script>
import {
	getUserInfo,
	dnsLink
} from "@/api";
import uQRCode from "@/utils/uqrcode.js"; // 生成二维码
import { getRequest } from '@/utils/net'
import { checkPrivacy } from '@/utils/utils'

export default {
	data() {
		return {
			result: {
				is_pass: false,
				score: 0,
				pass_score: 60,
				correct_count: 0,
				total_questions: 0,
				detail: {},
				questions: [],
				msg: ''
			},
			// 邀请卡片数据（参考 share 分享页）
			code: '', // 邀请码
			codeImg: '', // 二维码图片
			nickName: '', // 昵称
			headImg: '', // 头像
			shareLink: '', // H5 注册链接
			painting: {}, // 保存图片绘制描述
			saving: false // 是否正在保存
		}
	},
	computed: {
		// 通过文案：0元分销员按「考前身份快照」显示差异化文案（见 exam.vue captureIdentitySnapshot）
		passMsg() {
			return this.result.is_zero_distributor == 1
				? '太棒啦！恭喜您解锁了更多分销员权益，现在就开始您的展业之旅吧！'
				: '太棒啦！恭喜您成为圆康正式分销员，现在就开始您的展业之旅吧！';
		},
		// 错题列表：将题目与答题明细合并
		wrongQuestions() {
			let detail = this.result.detail || {};
			let questions = this.result.questions || [];
			let list = [];
			// 遍历答题明细，筛选答错的题目
			for (let qid in detail) {
				let d = detail[qid];
				if (!d.is_right) {
					// 从原始题目中找到对应的选项
					let q = questions.find(item => item.id == qid);
					if (q) {
						list.push({
							id: qid,
							title: d.question_title || q.title,
							question_type: d.question_type,
							options: q.options,
							user_answer: d.user_answer,
							correct_answer: d.correct_answer,
							is_right: d.is_right
						});
					} else {
						// 没有找到原始题目，仅显示题目和答案
						list.push({
							id: qid,
							title: d.question_title,
							question_type: d.question_type,
							options: {},
							user_answer: d.user_answer,
							correct_answer: d.correct_answer,
							is_right: d.is_right
						});
					}
				}
			}
			return list;
		}
	},
	onLoad() {
		// 从缓存读取考试结果
		let data = uni.getStorageSync('examResult');
		if (data) {
			this.result = data;
			// 清除缓存
			uni.removeStorageSync('examResult');
			// 考试通过时加载邀请卡片数据
			if (this.result.is_pass) {
				this.initShareData();
			}
		} else {
			uni.showToast({ title: '暂无考试结果', icon: 'none' });
			setTimeout(() => {
				this.onBack();
			}, 1500);
		}
	},
	methods: {
		onBack() {
			// 返回我的页面（tab页需用switchTab）
			uni.switchTab({ url: '/pages/my/my' });
		},
		retryExam() {
			// 重新考试，跳转到考试页
			uni.redirectTo({ url: '/pages/my/distributor/exam' });
		},
		// 获取邀请码、昵称、头像并生成二维码（参考 share 分享页）
		initShareData() {
			getRequest(getUserInfo).then((res) => {
				if (res.data.code == 0) {
					let info = res.data.data.info || {};
					this.code = info.orange_key || '';
					this.nickName = info.nick_name || info.username || '';
					this.headImg = (info.head_img && info.head_img.url) ? info.head_img.url : '/static/image/head.png';
					// 获取 H5 注册链接生成二维码
					getRequest(dnsLink).then((r) => {
						if (r.data.code == 0) {
							this.shareLink = (r.data.data.h5_register || '') + '?code=' + this.code;
							this.creactuQRCode(this.shareLink);
						}
					});
				}
			});
		},
		// 生成二维码
		creactuQRCode(text) {
			uQRCode.make({
				canvasId: 'qrcode',
				componentInstance: this,
				text: text,
				size: 150,
				margin: 0,
				backgroundColor: '#ffffff',
				foregroundColor: '#000000',
				fileType: 'jpg',
				errorCorrectLevel: uQRCode.errorCorrectLevel.H,
				success: res => {
					this.codeImg = res;
				}
			});
		},
		// H5 下将图片转为 base64，避免 canvas 跨域污染；失败返回原 url
		getImageBase64(url) {
			// #ifdef H5
			return new Promise((resolve) => {
				const img = new Image();
				img.crossOrigin = 'anonymous';
				img.onload = () => {
					try {
						const canvas = document.createElement('canvas');
						canvas.width = img.naturalWidth || img.width;
						canvas.height = img.naturalHeight || img.height;
						const ctx = canvas.getContext('2d');
						ctx.drawImage(img, 0, 0);
						resolve(canvas.toDataURL('image/png'));
					} catch (e) {
						resolve(url);
					}
				};
				img.onerror = () => resolve(url);
				img.src = url;
			});
			// #endif
			// #ifndef H5
			return url;
			// #endif
		},
		// 保存内部白色卡片区域为图片
		async saveCardImage() {
			// 敏感权限，需要先判断隐私同意
			const agree = await checkPrivacy();
			if (!agree) return;
			if (this.saving) return;
			if (!this.codeImg) {
				uni.showToast({ title: '邀请码生成中，请稍后再试', icon: 'none' });
				return;
			}
			this.saving = true;
			uni.showLoading({ title: '', mask: true });
			// H5 下预先把头像转 base64，避免跨域
			const headUrl = await this.getImageBase64(this.headImg);
			this.painting = this.buildPainting(headUrl);
		},
		// 构建卡片绘制描述（坐标与页面 .pass-card 布局保持一致，rpx 数值直接作为 canvas px）
		buildPainting(headUrl) {
			// 卡片尺寸（H 随「恭喜文案」折行为两行（行高 54）同步增高 54，保持底部留白一致）
			const W = 700;
			const H = 1284;
			const score = this.result.score || 0;
			const total = this.result.total_score || 100;
			const passScore = this.result.pass_score || 60;
			const passIcon = '/static/my/distributor/pass.png';
			// 分数拆分为"整数 + 小数点 + 小数"三段（无小数时只有整数，**不能画出空的小数点**），
			// 数字组与右侧「分」作为一个整体水平居中，与页面 .pass-score-row 的 flex 居中一致
			const scoreStr = String(score);
			const dotIdx = scoreStr.indexOf('.');
			const intStr = dotIdx > -1 ? scoreStr.substring(0, dotIdx) : scoreStr;
			const decStr = dotIdx > -1 ? scoreStr.substring(dotIdx + 1) : '';
			const digitW = 160 * 0.56; // 单个数字估算宽度
			const dotW = 160 * 0.20;   // 小数点估算宽度
			const decGap = 12;         // 小数点与两侧数字的间距
			const unitW = 40;          // 「分」估算宽度（fontSize 40 单字）
			const unitGap = 12;        // 「分」与数字的间距（对应页面 margin-left: 12rpx）
			// 数字组宽度（有小数时才包含小数点与小数部分）
			const numW = intStr.length * digitW
				+ (decStr ? (decGap * 2 + dotW + decStr.length * digitW) : 0);
			// 整组（数字 + 分）居中后的左起点
			const groupLeft = (W - (numW + unitGap + unitW)) / 2;
			const intCenter = Math.round(groupLeft + (intStr.length * digitW) / 2);
			const dotCenter = Math.round(groupLeft + intStr.length * digitW + decGap + dotW / 2);
			const decCenter = Math.round(groupLeft + intStr.length * digitW + decGap * 2 + dotW
				+ (decStr.length * digitW) / 2);
			const unitLeft = Math.round(groupLeft + numW + unitGap);
			return {
				width: W,
				height: H,
				clear: true,
				views: [
					// 白色卡片背景
					{
						type: 'rect',
						background: '#ffffff',
						top: 0,
						left: 0,
						width: W,
						height: H,
						borderRadius: 14
					},
					// 通过图标（顶部，对应页面 pass.png）
					{
						type: 'image',
						url: passIcon,
						top: 20,
						left: (W - 500) / 2,
						width: 500,
						height: 500
					},
					// 分数-整数部分（加粗增强，与界面显示粗细一致）
					{
						type: 'text',
						content: intStr,
						fontSize: 160,
						color: '#33CC82',
						textAlign: 'center',
						bolder: true,
						boldWidth: 1,
						boldTimes: 4,
						top: 520,
						left: intCenter
					},
					// 分数-小数点（仅在有小数时绘制，整数分不画空小数点；不参与加粗重绘，避免重影）
					{
						type: 'text',
						content: decStr ? '.' : '',
						fontSize: 160,
						color: '#33CC82',
						textAlign: 'center',
						bolder: false,
						top: 520,
						left: dotCenter
					},
					// 分数-小数部分（加粗增强，与界面显示粗细一致）
					{
						type: 'text',
						content: decStr,
						fontSize: 160,
						color: '#33CC82',
						textAlign: 'center',
						bolder: true,
						boldWidth: 1,
						boldTimes: 4,
						top: 520,
						left: decCenter
					},
					// 分（底部与分数底部对齐，上移；紧贴数字右侧，位置随数字组宽度动态计算）
					{
						type: 'text',
						content: '分',
						fontSize: 40,
						color: '#33CC82',
						textAlign: 'left',
						bolder: true,
						boldWidth: 0.8,
						boldTimes: 2,
						top: 520 + 160 - 40 - 14,
						left: unitLeft
					},
					// 恭喜文案（两行：文案较长，按可用宽度自动折行；行高 54 与页面 .pass-msg 对齐；
					// 适度加粗，避免重影。首行 top 与原来的单行位置一致（与页面一样只向下生长），
					// 其后的「满分说明」等视图统一下移 54（新增一行的行高），画布高度同步 +54）
					{
						type: 'text',
						content: this.passMsg,
						fontSize: 32,
						color: '#454545',
						textAlign: 'center',
						bolder: true,
						boldWidth: 0.7,
						boldTimes: 1,
						top: 750,
						lineHeight: 54,
						width: 600,
						breakWord: true,
						MaxLineNumber: 2,
						left: W / 2
					},
					// 满分说明（继续上移，缩小与上一行间距）
					{
						type: 'text',
						content: '本试卷满分 ' + total + ' 分，' + passScore + ' 分及以上为合格。',
						fontSize: 24,
						color: '#999999',
						textAlign: 'center',
						top: 862,
						left: W / 2
					},
					// 分割线
					{
						type: 'rect',
						background: '#F5F5F5',
						top: 972,
						left: 60,
						width: W - 120,
						height: 2
					},
					// 二维码（整体水平居中，对应页面 justify-content: center）
					{
						type: 'image',
						url: this.codeImg,
						top: 1032,
						left: 130,
						width: 140,
						height: 140
					},
					// 邀请信息（与二维码左缘对齐，整体居中）
					{
						type: 'text',
						content: '码上邀请好友加入圆康！',
						fontSize: 24,
						color: '#000000',
						top: 1036,
						left: 310
					},
					{
						type: 'text',
						content: '邀请码：' + this.code,
						fontSize: 24,
						color: '#000000',
						top: 1080,
						left: 310
					},
					// 第三行头像（与页面一致）
					{
						type: 'image',
						url: headUrl,
						top: 1124 + (24 - 40) / 2,
						left: 310,
						width: 40,
						height: 40,
						borderRadius: 20
					},
					{
						type: 'text',
						content: '圆康-' + this.nickName,
						fontSize: 24,
						color: '#000000',
						top: 1124,
						left: 360
					}
				]
			};
		},
		// canvasdrawer 绘制完成回调
		eventGetImage(event) {
			const { tempFilePath, errMsg } = event;
			if (errMsg === 'canvasdrawer:ok') {
				this.painting = {};
			}
			if (!this.saving) return;
			this.saving = false;
			uni.hideLoading();
			if (errMsg === 'canvasdrawer:ok') {
				// #ifdef H5
				const link = document.createElement('a');
				link.download = 'exam_card.png';
				link.href = tempFilePath;
				link.click();
				uni.showToast({ title: '保存图片成功', icon: 'success', duration: 2000 });
				// #endif
				// #ifndef H5
				uni.saveImageToPhotosAlbum({
					filePath: tempFilePath,
					success: () => {
						uni.showToast({ title: '保存图片成功', icon: 'success', duration: 2000 });
					},
					fail: () => {
						uni.showToast({ title: '保存图片失败', icon: 'none' });
					}
				});
				// #endif
			} else {
				uni.showToast({ title: '生成图片失败', icon: 'none' });
			}
		}
	}
}
</script>

<style lang="less" scoped>
page {
	background: #f5f5f5;
}

.result-page {
	min-height: 100vh;
	display: flex;
	flex-direction: column;

	.ecode {
		position: absolute;
		left: -100%;
	}

	.result-scroll {
		flex: 1;
	}

	.result-content {
		padding: 30rpx 30rpx 60rpx;
	}

	// ========== 考试通过：邀请卡片 ==========
	.pass-card {
		background: #ffffff;
		border-radius: 14rpx;
		padding: 20rpx 30rpx 50rpx;
		box-shadow: 0 4rpx 12rpx 0 rgba(26, 25, 26, 0.04);

		//通过图标
		.pass-avatar {
			width: 500rpx;
			height: 500rpx;
			margin: 0 auto;
			overflow: hidden;

			.pass-avatar-img {
				width: 100%;
				height: 100%;
			}
		}

		// 分数
		.pass-score-row {
			display: flex;
			align-items: flex-end;
			justify-content: center;
			//margin-top: 60rpx;

			.pass-score {
				font-size: 160rpx;
				font-weight: 700;
				color: #33cc82;
				line-height: 1.2;
			}

			.pass-score-unit {
				font-size: 40rpx;
				font-weight: 500;
				color: #33cc82;
				margin: 0 0 20rpx 12rpx;
			}
		}

		// 恭喜文案（较长时折行，行高与海报 canvas 的 lineHeight 对齐）
		.pass-msg {
			text-align: center;
			font-size: 32rpx;
			font-weight: 500;
			color: #454545;
			line-height: 54rpx;
			margin-top: 50rpx;
		}

		// 满分说明
		.pass-info {
			text-align: center;
			font-size: 24rpx;
			color: #999999;
			//margin-top: 20rpx;
		}

		// 分割线
		.pass-divider {
			height: 2rpx;
			background: #f5f5f5;
			margin: 50rpx 60rpx 0;
		}

		// 二维码 + 邀请信息
		.pass-invite {
			display: flex;
			align-items: flex-start;
			justify-content: center;
			margin-top: 60rpx;
			padding: 0 0 40rpx 40rpx;

			.pass-qr-box {
				width: 140rpx;
				height: 140rpx;
				flex-shrink: 0;
				border-radius: 8rpx;
				overflow: hidden;

				.pass-qr-img {
					width: 100%;
					height: 100%;
				}
			}

			.pass-invite-info {
				//flex: 1;
				margin-left: 40rpx;
				padding-top: 4rpx;

				.invite-line {
					display: flex;
					align-items: center;
					font-size: 24rpx;
					color: #000000;
					line-height: 44rpx;

					.invite-avatar {
						width: 40rpx;
						height: 40rpx;
						border-radius: 50%;
						overflow: hidden;
						flex-shrink: 0;
						margin-right: 10rpx;
					}
				}
			}
		}
	}

	// 底部按钮
	.pass-actions {
		display: flex;
		justify-content: space-between;
		margin-top: 80rpx;

		.action-btn {
			width: 300rpx;
			height: 96rpx;
			line-height: 96rpx;
			text-align: center;
			border-radius: 48rpx;
			font-size: 34rpx;
			font-weight: 500;
		}

		.action-back {
			background-image: linear-gradient(90deg, #ff8345 0%, #ff5500 100%);
			color: #ffffff;
		}

		.action-save {
			background: #ffffff;
			border: 1rpx solid #d9d9d9;
			color: #999999;
			box-sizing: border-box;
		}
	}

	// ========== 考试未通过：成绩卡片（保持原样） ==========
	.score-card {
		background: #ffffff;
		border-radius: 16rpx;
		padding: 40rpx 30rpx;
		margin-bottom: 30rpx;
		text-align: center;
		box-shadow: 0 4rpx 12rpx 0 rgba(26, 25, 26, 0.04);

		.score-detail {
			margin-bottom: 20rpx;

			.score-num {
				font-size: 160rpx;
				font-weight: 700;
				line-height: 1.2;

				.score-unit {
					font-size: 40rpx;
					font-weight: 500;
					margin-left: -40rpx;
				}

				&.fail {
					color: #ff5500;
				}
			}

			.score-msg {
				font-size: 40rpx;
				color: #000;
				line-height: 40rpx;
				padding-top: 40rpx;
			}

			.score-info {
				display: flex;
				flex-direction: column;
				gap: 8rpx;
				font-size: 28rpx;
				color: #999999;
				margin-top: 12rpx;
			}

			.retry-btn {
				width: 80%;
				line-height: 80rpx;
				text-align: center;
				border-radius: 40rpx;
				font-size: 30rpx;
				font-weight: 500;
				margin: 40rpx auto 0;
				background-image: linear-gradient(90deg, #ff8345 0%, #ff5500 100%);
				color: #ffffff;
			}
		}
	}

	// ========== 考试未通过：错题区域（保持原样） ==========
	.wrong-section {
		margin-top: 40rpx;
		background: #ffffff;
		border-radius: 16rpx;
		padding: 24rpx;
		box-shadow: 0 2rpx 10rpx rgba(0, 0, 0, 0.03);

		.wrong-section-title {
			margin-bottom: 16rpx;

			.wrong-title-text {
				font-size: 28rpx;
				font-weight: 500;
				color: #666666;
			}
		}

		.wrong-list {
			display: flex;
			flex-direction: column;
		}

		.wrong-card {
			padding: 20rpx 0;
			border-bottom: 1rpx solid #f0f0f0;

			&:last-child {
				border-bottom: none;
			}

			.wrong-card-header {
				display: flex;
				align-items: flex-start;
				gap: 12rpx;
				margin-bottom: 12rpx;

				.wrong-num {
					flex-shrink: 0;
					width: 36rpx;
					height: 36rpx;
					line-height: 36rpx;
					text-align: center;
					border-radius: 50%;
					background: #f5f5f5;
					color: #999999;
					font-size: 20rpx;
					font-weight: 500;
				}

				.wrong-title {
					flex: 1;
					font-size: 26rpx;
					color: #555555;
					line-height: 40rpx;
					word-break: break-all;
				}
			}

			.wrong-options {
				padding-left: 48rpx;

				.wrong-opt {
					display: flex;
					align-items: center;
					padding: 6rpx 0;
					font-size: 24rpx;
					line-height: 34rpx;
					color: #999999;

					.opt-key {
						width: 32rpx;
						flex-shrink: 0;
						color: #bbbbbb;
					}

					.opt-text {
						flex: 1;
						word-break: break-all;
					}

					.opt-icon {
						flex-shrink: 0;
						margin-left: 12rpx;
						font-size: 24rpx;
						font-weight: 700;
					}

					&.opt-wrong {
						color: #ff5500;

						.opt-icon {
							color: #ff5500;
						}
					}

					&.opt-right {
						color: #33cc82;

						.opt-icon {
							color: #33cc82;
						}
					}
				}
			}
		}
	}
}
</style>
