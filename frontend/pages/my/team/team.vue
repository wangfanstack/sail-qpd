<template>
	<view class="team-page">
		<!-- 顶部导航 -->
		<nav-bar title="分销中心" title-color="#000" background="#ffffff" @click-left="back" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>

		<!-- 顶部信息卡（佣金 + 好友/团队） -->
		<view class="top-card">
			<view class="top-bg-deco"></view>
			<view class="top-content">
				<!-- 左列：金额+待入账 / 佣金 -->
				<view class="top-col" @click="goEarnings">
					<view class="num-group">
						<view class="num-value">{{ $formatNumberMath(teamData.income) || 0 }}</view>
						<view class="num-sub" v-if="parseFloat(teamData.wait_income) > 0">
							<text class="sub-bracket">(</text>
							<text class="sub-name">待入账：</text>
							<text class="sub-value">{{ $formatNumberMath(teamData.wait_income) }}</text>
							<text class="sub-space"> </text>
							<text class="sub-bracket">)</text>
						</view>
					</view>
					<view class="stat-item">
						<image class="stat-icon" src="/static/my/distributor/mreffje3-b0hk4kz.svg" mode="aspectFit">
						</image>
						<text class="stat-name">佣金</text>
					</view>
				</view>
				<!-- 右列：1/24 / 好友/团队 -->
				<view class="top-col">
					<view class="num-group">
						<view class="team-num">{{ teamData.re_num || 0 }}/{{ teamData.re_team_num || 0 }}</view>
						<view class="num-sub-placeholder" v-if="parseFloat(teamData.wait_income) > 0"></view>
					</view>
					<view class="stat-item" @click="goTeam">
						<image class="stat-icon" src="/static/my/distributor/mreffje3-44mg3kv.svg" mode="aspectFit">
						</image>
						<text class="stat-name">好友/团队</text>
					</view>
				</view>
			</view>
		</view>

		<!-- 快捷入口 -->
		<view class="action-row">
			<view class="action-card" @click="goShare">
				<view class="action-icon action-icon-poster">
					<image src="/static/my/distributor/mreffje3-0ycy2e9.svg" mode="aspectFit"></image>
				</view>
				<text class="action-name">推广海报</text>
			</view>
			<!-- 0元未购礼包用户不展示（0元阶段 status 恒为 1，不可观看开班课 / 不可考试） -->
			<view class="action-card" @click="goStudy" v-if="showStudyEntry">
				<view class="action-icon action-icon-study">
					<image src="/static/my/distributor/mreffje4-avmkgh1.svg" mode="aspectFit"></image>
				</view>
				<text class="action-name">圆康开班课</text>
			</view>
			<view class="action-card" @click="goProtocol">
				<view class="action-icon action-icon-protocol">
					<image src="/static/my/distributor/mreffje3-vl4t0ck.svg" mode="aspectFit"></image>
				</view>
				<text class="action-name">我的协议</text>
			</view>
		</view>

		<!-- 我的推广列表 -->
		<view class="list-card">
			<view class="list-header">
				<text class="list-title">我的推广</text>
				<view class="list-sub-row">
					<view class="sub-left" @click="showHelp">
						<text class="sub-amount">好友</text>
						<image class="help-icon" src="/static/my/distributor/wenhao.png" mode="aspectFit">
						</image>
					</view>
					<text class="sub-amount">市场业绩PV</text>
				</view>
			</view>

			<mescroll-uni :fixed="false" :down="downOption" :up="upOption" @up="upCallback" @init="mescrollInit">
				<view class="friend-list">
					<view v-for="(item, index) in list" :key="index" class="friend-item">
						<image class="friend-avatar"
							:src="item.head_img && item.head_img.url ? item.head_img.url : '/static/my/head.png'"
							mode="aspectFill"></image>
						<view class="friend-info">
							<view class="friend-name-row">
								<text class="friend-name">{{ item.nick_name || item.mobile || item.email || '' }}</text>
								<!-- 市场标签：1/2 轮换市场显示数字，3 本周增量区显示「增」，4 为 0元专属市场不显示 -->
								<view class="mark-tag" v-if="item.mark_area == 1 || item.mark_area == 2">{{
									item.mark_area }}
								</view>
								<view class="mark-tag-3" v-if="item.mark_area == 3">增</view>
								<!-- 等级标签：直接展示接口返回的 levelName，为空则不显示 -->
								<view class="level-tag" v-if="item.level > 0">{{ item.levelName || '' }}</view>
							</view>
							<text class="friend-uid">UID:{{ item.username || '' }}</text>
						</view>
						<text class="friend-amount">{{ item.total || '0.00' }}</text>
						<view class="friend-divider"></view>
					</view>
				</view>
			</mescroll-uni>
		</view>

		<!-- 好友/团队 说明弹窗 -->
		<uni-popup ref="helpPopup" type="center" :mask-click="true">
			<view class="help-popup">
				<view class="help-title">提示</view>
				<!-- <view class="help-line"><text class="help-mark">贡</text>：即本周贡献区</view> -->
				<view class="help-line"><text class="help-mark-3">增</text>：即本周增量区</view>
				<view class="help-line"><text class="help-tip-bold">温馨提示</text>：市场轮换时间为每周日的0点（即每周六23:59:59之后）</view>
				<view class="help-btn" @click="closeHelp">我知道了</view>
			</view>
		</uni-popup>

		<!-- 重签提醒弹窗（need_resign=true 时进入本页自动弹出一次；
		     注意：仅「分销中心」页弹，「我的」页不弹 —— 前端方案 §8.1） -->
		<uni-popup ref="resignPopup" type="center" :mask-click="false">
			<view class="resign-pop">
				<view class="resign-close" @click="closeResignPopup">
					<text class="resign-close-x">×</text>
				</view>
				<view class="resign-icon">!</view>
				<view class="resign-title">分销协议已更新，请重新签署</view>
				<view class="resign-title">以继续使用分销权益</view>
				<view class="resign-btn-main" @click="goResign">去重签</view>
				<view class="resign-btn-sub" @click="closeResignPopup">暂不</view>
			</view>
		</uni-popup>

		<!-- 分销协议 e签宝签署弹窗（重签直接进「签署信息」步骤） -->
		<esign-sign-popup ref="signPopup" :prefill-name="signerName" :account="signerAccount" @signed="onSignDone" />
	</view>
</template>


<script>import { getRequest } from '@/utils/net'


import {
	userTotal,
	userDirect,
	distributorStatus,
	getUserInfo
} from "@/api";
// e签宝两步签署弹窗（重签变体）与相关工具
import EsignSignPopup from '@/components/esign/sign-popup.vue'
import { resolveSignerAccount, resolveSignerName } from '@/utils/esign'
export default {
	components: {
		'esign-sign-popup': EsignSignPopup
	},
	data() {
		return {
			mescroll: null,
			downOption: { use: false },
			upOption: {
				use: true,
				auto: true,
				page: { num: 0, size: 10 },
				noMoreSize: 1,
				empty: { use: true, icon: "", tip: "暂无数据~" }
			},
			// 是否 0元分销员（首屏先用本地缓存兜底，/distributor/status 返回后以接口为准）
			isZeroDistributor: false,
			// 分销员入驻状态（0元阶段恒为 1；>=2 表示已购礼包）
			distributorStatus: 0,
			// 分销员入驻信息（含 true_name / need_resign / resign_status）
			distributorInfo: null,
			// 用户信息（取手机号 / 邮箱作为签署账号）
			userInfo: {},
			// 重签提醒弹窗：同一次页面会话内只弹一次
			resignReminded: false,
			list: [],
			teamData: {
				income: 0,
				wait_income: 0,
				re_num: 0,
				re_team_num: 0,
			},
		}
	},
	computed: {
		// 签署姓名（预填）：来源 /distributor/status 的 true_name
		signerName() {
			return resolveSignerName(this.distributorInfo);
		},
		// 签署账号（只读展示，手机号优先、其次邮箱）
		signerAccount() {
			return resolveSignerAccount(this.userInfo);
		},
		// 是否需要重签（/distributor/status 的 need_resign）
		needResign() {
			return !!(this.distributorInfo && this.distributorInfo.need_resign);
		},
		// 圆康开班课入口：非 0元 用户恒显示（与现状一致）；
		// 0元用户需已购礼包（status>=2）才显示，未购礼包期间不可观看开班课
		showStudyEntry() {
			return !this.isZeroDistributor || this.distributorStatus >= 2;
		},
	},
	onShow() {
		// 首屏兜底：本地缓存中的 0元身份（进入本页必经「我的」页，签署后缓存已刷新）
		const cached = uni.getStorageSync('vuex_user') || {};
		this.isZeroDistributor = Number(cached.is_zero_distributor) === 1;
		this.fetchDistStatus();
		this.fetchUserInfo();
		this.getData();
		if (this.mescroll) {
			this.list = [];
			this.mescroll.resetUpScroll();
		}
		// 从系统浏览器签署返回 App：主动对账一次
		this.$nextTick(() => {
			if (this.$refs.signPopup) this.$refs.signPopup.onPageShow();
		});
	},
	methods: {
		mescrollInit(mescroll) {
			this.mescroll = mescroll;
		},
		back() {
			uni.navigateBack();
		},
		getData() {
			getRequest(userTotal).then(res => {
				if (res.data.code == 0) {
					this.teamData = res.data.data;
				}
			})
		},
		// 取用户信息（仅用于签署账号只读展示：手机号优先、其次邮箱）
		fetchUserInfo() {
			getRequest(getUserInfo).then(res => {
				if (res && res.data && res.data.code == 0) {
					this.userInfo = (res.data.data && res.data.data.info) || {};
				}
			}).catch(() => { });
		},
		// 拉取分销员入驻状态与 0元身份（以接口为准，纠正缓存初值）
		// 同时携带 true_name（签署姓名预填）与 need_resign（重签提醒）
		fetchDistStatus() {
			return getRequest(distributorStatus).then(res => {
				if (res && res.data && res.data.code == 0) {
					const data = res.data.data || {};
					this.distributorInfo = data;
					this.distributorStatus = parseInt(data.status) || 0;
					this.isZeroDistributor = Number(data.is_zero_distributor) === 1;
					this.maybeShowResignRemind();
				}
			}).catch(() => { });
		},
		// ========== 重签提醒弹窗（need_resign=true 自动弹一次，本会话只弹一次） ==========
		maybeShowResignRemind() {
			if (this.resignReminded || !this.needResign) return;
			this.resignReminded = true;
			this.$nextTick(() => {
				if (this.$refs.resignPopup) this.$refs.resignPopup.open();
			});
		},
		closeResignPopup() {
			if (this.$refs.resignPopup) this.$refs.resignPopup.close();
		},
		// 点「去重签」→ 关闭提示 → 直接进「签署信息」步骤（重签变体）
		goResign() {
			this.closeResignPopup();
			this.$nextTick(() => {
				if (this.$refs.signPopup) this.$refs.signPopup.open({ signType: 2 });
			});
		},
		// 重签完成：刷新入驻状态 → need_resign 变 false → 不再弹提醒
		onSignDone() {
			this.resignReminded = true;
			this.fetchDistStatus();
		},
		upCallback(page) {
			let params = {
				page: page.num,
				limit: page.size,
			};
			getRequest(userDirect, params).then(res => {
				if (res.data.code == 0) {
					let arr = res.data.data.list || [];
					if (page.num === 1) this.list = [];
					this.list = this.list.concat(arr);
					setTimeout(() => {
						this.$nextTick(() => {
							this.mescroll.endSuccess(arr.length)
						})
					}, 500)
				} else {
					this.$nextTick(() => {
						this.mescroll.endErr();
					});
					uni.showToast({ title: res.data.msg, icon: "none" });
				}
			}).catch(() => {
				this.$nextTick(() => {
					this.mescroll.endErr();
				});
			})
		},
		goShare() {
			uni.navigateTo({ url: '/pages/share/share' })
		},
		goStudy() {
			// uni.showToast({ title: "功能暂未开放", icon: "none" })
			uni.navigateTo({ url: '/pages/my/distributor/study' })
		},
		goProtocol() {
			// uni.showToast({ title: "功能暂未开放", icon: "none" })
			uni.navigateTo({ url: '/pages/my/distributor/agreement' })
		},
		goEarnings() {
			uni.navigateTo({ url: '/pages/my/earnings' })
		},
		goTeam() {
			// 留空，可后续扩展团队详情
		},
		showHelp() {
			this.$refs.helpPopup.open();
		},
		closeHelp() {
			this.$refs.helpPopup.close();
		},
	}
}
</script>

<style lang="less" scoped>
page {
	background: #f5f5f5;
}

.team-page {
	min-height: 100vh;
	display: flex;
	flex-direction: column;

	// 顶部信息卡（佣金 + 好友/团队）
	.top-card {
		position: relative;
		padding: 76rpx 126rpx 46rpx 154rpx;
		background-image: linear-gradient(105.03deg, #59d19f 0.81%, #58cbb4 99.19%);
		overflow: hidden;

		.top-bg-deco {
			position: absolute;
			top: 0;
			left: 0;
			right: 0;
			bottom: 0;
			background-image: url('/static/my/distributor/mreffje3-183ot18.svg');
			background-position: center;
			background-size: cover;
			background-repeat: no-repeat;
			opacity: 0.3;
		}

		// 两列容器
		.top-content {
			position: relative;
			z-index: 1;
			display: flex;
			justify-content: space-between;
			align-items: stretch;

			.top-col {
				display: flex;
				flex-direction: column;
				align-items: center;
				justify-content: center;

				.num-group {
					display: flex;
					flex-direction: column;
					align-items: center;
				}

				.num-value,
				.team-num {
					font-size: 56rpx;
					font-weight: 600;
					color: #ffffff;
					line-height: 1.2;
				}

				.num-sub {
					line-height: 44rpx;

					.sub-bracket {
						font-size: 28rpx;
						color: #1c7c5d;
					}

					.sub-name {
						font-size: 24rpx;
						color: #1c7c5d;
					}

					.sub-value {
						font-size: 32rpx;
						font-weight: 600;
						color: #1c7c5d;
					}

					.sub-space {
						font-size: 28rpx;
						color: #1c7c5d;
					}
				}

				// 占位（与待入账等高，保持行对齐）
				.num-sub-placeholder {
					height: 44rpx;
				}

				.stat-item {
					display: flex;
					align-items: center;
					margin-top: 30rpx;

					.stat-icon {
						width: 40rpx;
						height: 46rpx;
						margin-right: 12rpx;
					}

					.stat-name {
						font-size: 28rpx;
						color: #dff9f2;
					}
				}
			}
		}
	}

	// 快捷入口
	.action-row {
		display: flex;
		justify-content: space-between;
		padding: 32rpx 30rpx 0;

		.action-card {
			display: flex;
			flex-direction: column;
			align-items: center;
			flex: 1;
			margin: 0 8rpx;
			border-radius: 16rpx;
			background: #ffffff;
			padding: 24rpx 0 22rpx;

			&:first-child {
				margin-left: 0;
			}

			&:last-child {
				margin-right: 0;
			}

			.action-icon {
				border-radius: 50%;
				display: flex;
				align-items: center;
				justify-content: center;
				width: 80rpx;
				height: 80rpx;
				padding-top: 8rpx;

				image {
					width: 60rpx;
					height: 60rpx;
				}
			}

			.action-icon-poster {
				background: #d6f4db;
			}

			.action-icon-study {
				background: #ffe2ef;
			}

			.action-icon-protocol {
				background: #ffefe7;
			}

			.action-name {
				margin-top: 20rpx;
				font-size: 28rpx;
				color: #333333;
			}
		}
	}

	// 推广列表
	.list-card {
		flex: 1;
		margin-top: 32rpx;
		background: #ffffff;
		padding: 42rpx 30rpx;
		display: flex;
		flex-direction: column;
		min-height: 0;

		.list-header {
			margin-bottom: 24rpx;

			.list-title {
				font-size: 36rpx;
				font-weight: 500;
				color: #000000;
				padding-left: 10rpx;
			}

			.list-sub-row {
				display: flex;
				justify-content: space-between;
				align-items: center;
				margin-top: 20rpx;
				padding: 0 34rpx 0;
				background: #f4f4f4;
				border-radius: 10rpx;
				min-height: 80rpx;

				.sub-item {
					display: flex;
					flex-direction: column;
					align-items: center;

					.sub-name {
						font-size: 32rpx;
						font-weight: 600;
						color: #ff5500;
					}

					.sub-active-line {
						margin-top: 6rpx;
						width: 40rpx;
						height: 4rpx;
						border-radius: 7rpx;
						background: #ff5500;
					}
				}

				.sub-amount {
					font-size: 32rpx;
					color: #333;
				}

				.sub-left {
					display: flex;
					align-items: center;
				}

				.help-icon {
					width: 30rpx;
					height: 30rpx;
					margin-left: 8rpx;
				}
			}
		}

		.friend-list {
			flex: 1;
			overflow-y: auto;

			.friend-item {
				position: relative;
				display: flex;
				align-items: center;
				padding: 30rpx 0;

				.friend-avatar {
					width: 96rpx;
					height: 96rpx;
					border-radius: 50%;
					flex-shrink: 0;
				}

				.friend-info {
					margin-left: 20rpx;
					display: flex;
					flex-direction: column;
					flex: 1;
					min-width: 0;

					.friend-name-row {
						display: flex;
						align-items: center;
					}

					.friend-name {
						font-size: 32rpx;
						color: #000000;
						line-height: 1.4;
						overflow: hidden;
						text-overflow: ellipsis;
						white-space: nowrap;
					}

					.level-tag {
						margin-left: 6rpx;
						padding: 6rpx 14rpx;
						border-radius: 17rpx;
						font-size: 20rpx;
						color: #ffffff;
						line-height: 24rpx;
						background-image: linear-gradient(270deg, #ff8345 0%, #f9a51d 100%);
						flex-shrink: 0;
					}

					.mark-tag {
						margin-left: 10rpx;
						padding: 6rpx 12rpx;
						border-radius: 50%;
						font-size: 20rpx;
						color: #ffffff;
						line-height: 24rpx;
						background-image: linear-gradient(270deg, #adb0af 0%, #adb0af 100%);
						flex-shrink: 0;
					}

					.mark-tag-3 {
						margin-left: 10rpx;
						padding: 6rpx 8rpx;
						border-radius: 50%;
						font-size: 20rpx;
						color: #ffffff;
						line-height: 24rpx;
						background-image: linear-gradient(270deg, #5aceaa 0%, #5aceaa 100%);
						flex-shrink: 0;
					}

					.friend-uid {
						font-size: 24rpx;
						color: #999999;
						line-height: 1.4;
						margin-top: 4rpx;
					}
				}

				.friend-amount {
					font-size: 32rpx;
					font-weight: 600;
					color: #ff5500;
					flex-shrink: 0;
				}

				.friend-divider {
					position: absolute;
					left: 0;
					right: 0;
					bottom: 0;
					height: 2rpx;
					background: #eeeeee;
				}
			}
		}
	}
}
</style>

<!-- 弹窗内容为 uni-popup 的 slot，scoped 样式不生效，故弹窗样式放非 scoped 块 -->
<style lang="less">
.help-popup {
	width: 560rpx;
	background: #ffffff;
	border-radius: 20rpx;
	padding: 48rpx 40rpx 40rpx;
	display: flex;
	flex-direction: column;
	align-items: center;

	.help-title {
		font-size: 32rpx;
		font-weight: 600;
		color: #000000;
		margin-bottom: 10rpx;
	}

	.help-line {
		width: 100%;
		font-size: 28rpx;
		color: #333333;
		line-height: 1.8;
		text-align: left;
		padding-top: 20rpx;
	}

	.help-btn {
		margin-top: 40rpx;
		width: 100%;
		height: 80rpx;
		line-height: 80rpx;
		text-align: center;
		border-radius: 40rpx;
		background-image: linear-gradient(105.03deg, #59d19f 0.81%, #58cbb4 99.19%);
		color: #ffffff;
		font-size: 30rpx;
	}

	.help-mark {
		display: inline-block;
		padding: 6rpx 8rpx;
		border-radius: 50%;
		font-size: 20rpx;
		color: #ffffff;
		line-height: 24rpx;
		background-image: linear-gradient(270deg, #adb0af 0%, #adb0af 100%);
	}

	.help-mark-3 {
		display: inline-block;
		padding: 6rpx 8rpx;
		border-radius: 50%;
		font-size: 20rpx;
		color: #ffffff;
		line-height: 24rpx;
		background-image: linear-gradient(270deg, #5aceaa 0%, #5aceaa 100%);
	}

	.help-tip-bold {
		font-weight: bold;
	}
}

// 重签提醒弹窗（前端方案 §8.1）
.resign-pop {
	position: relative;
	width: 560rpx;
	background: #ffffff;
	border-radius: 20rpx;
	padding: 48rpx 40rpx 40rpx;
	display: flex;
	flex-direction: column;
	align-items: center;

	.resign-close {
		position: absolute;
		top: 20rpx;
		right: 24rpx;
		width: 48rpx;
		height: 48rpx;
		display: flex;
		align-items: center;
		justify-content: center;

		.resign-close-x {
			font-size: 40rpx;
			color: #cccccc;
			line-height: 1;
		}
	}

	.resign-icon {
		width: 90rpx;
		height: 90rpx;
		border-radius: 50%;
		background: #fff7f0;
		color: #ff5500;
		font-size: 52rpx;
		font-weight: 600;
		line-height: 90rpx;
		text-align: center;
		margin-bottom: 24rpx;
	}

	.resign-title {
		font-size: 32rpx;
		color: #333333;
		line-height: 48rpx;
		text-align: center;
	}

	.resign-btn-main {
		margin-top: 40rpx;
		width: 100%;
		height: 88rpx;
		line-height: 88rpx;
		text-align: center;
		border-radius: 44rpx;
		font-size: 32rpx;
		font-weight: 500;
		color: #ffffff;
		background-image: linear-gradient(90deg, #ff8345 0%, #ff5500 100%);
	}

	.resign-btn-sub {
		margin-top: 16rpx;
		width: 100%;
		height: 80rpx;
		line-height: 80rpx;
		text-align: center;
		font-size: 28rpx;
		color: #999999;
	}
}
</style>
