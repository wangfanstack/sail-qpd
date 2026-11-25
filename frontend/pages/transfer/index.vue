<template>
	<view>
		<nav-bar :fixed="true" :title="(coin_list.length < 2 && coin_name ? coin_name : '') + '转账'" background="#fff"
			title-color="#333" @click-left="back">
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
			<template v-slot:right>
				<text style="color: #000;" @tap="goed">转账记录</text>
			</template>
		</nav-bar>
		<!--升级中（0元已签 + 已购礼包未转正）资金操作引导弹窗：不可关闭，只能去学习/去考试（详见 doc/0元分销员接口文档.md §3.11）-->
		<upgrade-block-popup ref="upgradeBlock" type="transfer" />
		<view class="tab ag-ct" v-if="coin_list.length > 1">
			<view class="item ag-ct" :class="{ 'sel-in': tabIndex == index }" v-for="(item, index) in coin_list"
				:key="index" @click="change(index, item.coin_id)">
				<view class="txt">{{ item.coin_name }}</view>
			</view>
		</view>
		<view class="exchange">
			<view style="height: 30rpx;"></view>
			<view class="e_form">
				<view class="exchange_form">
					<view class="form_list">
						<view class="list_left">
							转 给
						</view>
						<view class="list_right">
							<input placeholder="请输入对方UID/手机号/邮箱号" v-model="username">
						</view>
					</view>
					<view class="form_list">
						<view class="list_left">
							转账金额
						</view>
						<view class="list_right">
							<input type="number" @blur="focusUp" @input="oninput"
								:placeholder="trans_bei > 0 ? '请输入' + parseFloat(trans_bei) + '的倍数' : '请输入转账金额'"
								v-model="amount">
						</view>
					</view>
					<view class="form_list" v-if="(trans_fee_min != 0 || trans_fee != 0) && amount > 0">
						<view class="list_left">
							手续费
						</view>
						<view class="title_c ">
							{{ payFee == '' || parseFloat(payFee) < 0 ? parseFloat(trans_fee_min) : parseFloat(payFee)
								<= parseFloat(trans_fee_min) ? parseFloat(trans_fee_min) : parseFloat(payFee) }} </view>
						</view>
						<view class="form_list">
							<view class="list_left">
								需支付
							</view>
							<view class="title_c u-price-color">
								{{ needPay ? parseFloat(needPay) : '' }}
							</view>
						</view>
						<view class="dcr" v-if="trans_min > 0 || trans_max > 0">
							<text v-if="trans_min > 0" class="u-p-r-40">转账最小值：{{ parseFloat(trans_min) }}</text>
							<text v-if="trans_max > 0">转账最大值：{{ parseFloat(trans_max) }}</text>
						</view>
						<view class="form_list topFot" v-if="coin_id != 13">
							<view class="u-price-color">
								余额：
							</view>
							<view class="title_c u-price-color">
								{{ balance != 0 && balance ? parseFloat(balance) : "0.00" }}
							</view>
						</view>
						<view class="form_list topFot" v-else>
							<view class="list_left u-price-color" style="width: 4.5em !important;">
								可用余额
							</view>
							<view class="title_c u-price-color">
								{{ balance != 0 && balance ? parseFloat(balance) : "0" }}
							</view>
						</view>
					</view>
					<view class="form_b">
						<button class="btn defaultBtn" @click="fix" hover-class="uni-list-cell-hover">立即转账</button>
					</view>
				</view>

				<popup :show="keyboard.show" position="bottom" :custom="true">
					<number-keyboard @on-model="onModel" @on-cancel="onCancel" @on-confirm="balancePay"
						ref="keyboard" />
				</popup>
			</view>
		</view>
</template>

<script>import { getRequest, postRequest } from '@/utils/net'
import { checkPrivacy } from '@/utils/utils'
import { decimals, getEventValue } from '@/utils/restrictor'
// 升级中资金操作引导弹窗（转账）
import UpgradeBlockPopup from '@/components/distributor/upgrade-block-popup.vue'


import {
	transferSend,
	transferPage,
	finAccount, accountConfig,
} from "../../api/";
export default {
	components: {
		UpgradeBlockPopup
	},
	data() {
		return {
			amount: "", //转账金额
			balance: "0.000", //余额
			places: 2, //小数位
			d_amount: "0.00",
			payFee: "0.00", //需支付手续费
			needPay: "0.000", //需支付
			username: '', //用户名

			coin_id: 1,// 账户ID
			status: '',// 状态【0关、1开】
			trans_fee: '0',// 转账手续费率
			trans_fee_min: '0.00',// 转账最低手续费
			trans_min: '',// 转账最低金额
			trans_bei: '',// 转账金额倍数
			trans_max: '',// 最高转账金额
			space: '',// 转账时间间隔【小时】
			coin_name: '',// 账户名称
			is_open: '',// 是否允许在转账时间范围【0否、1是】
			msg: '',// 提示语

			coin_list: [],
			tabIndex: 0,

			keyboard: {
				show: undefined,
				pwd: ""
			},
		}
	},
	watch: {},
	onLoad(option) {
		if (option.coin_id) {
			//如果不是通过扫码进来的,而是从币种页面点击进来 有指定的币种类型
			this.coin_id = option.coin_id;
		}
		if (option.username) {
			this.username = option.username;
		}
	},
	onShow() {
		this.getAccount();
		this.getStatus();

		//通过getCurrentPages拿到上一页来源标记（推荐，不用传参）
		const pages = getCurrentPages()
		const prevPage = pages[pages.length - 2]
		// 判断上一页是不是记录页
		if (prevPage && prevPage.route === 'pages/transfer/list') {
			this.username = "";
			this.amount = "";
		}

		// 升级中（0元已签 + 已购礼包未转正）：弹「去学习/去考试」引导（不可关闭）
		// 首次进入由组件 mounted 校验；这里负责从学习/考试页返回后的复检（未完成则再次弹出）
		if (this.$refs.upgradeBlock) this.$refs.upgradeBlock.check();
	},
	methods: {
		//扫一扫
		async goscan() {
			//#ifdef APP-PLUS
			//敏感权限，需要先判断隐私同意
			const agree = await checkPrivacy();
			if (agree) {
				uni.scanCode({
					success: (res) => {
						this.username = res.result;
					}
				})
			}
			//#endif
		},
		back() {
			uni.navigateBack()
		},
		goed() {
			uni.navigateTo({
				url: "list?coin_id=" + this.coin_id
			})
		},
		onModel(val) {
			this.keyboard.pwd = val;
		},
		getAccount() {
			// 币种id值（留空查所有币种，多个id用逗号隔开）【当前1红包，2积分】
			getRequest(finAccount, {
				coin_id: this.coin_id
			}).then(res => {
				if (res.data.code == 0) {
					let data = res.data.data[0];
					this.balance = parseFloat(data.amount) || '0.00';
					this.places = data.places || 2;
				}
			})
		},
		change(value, id) {
			this.coin_id = id;
			this.username = '';
			this.amount = '';
			this.fee = 0;
			this.needPay = '0.000';
			this.tabIndex = value;
			this.getAccount();
			this.setTranConfig();
		},
		// 获取配置
		getStatus() {
			getRequest(accountConfig, {
				type: 2,
				coin_id: 0
			}).then(res => {
				if (res.data.code == 0 && res.data.data.transfer && res.data.data.transfer.list && res.data.data.transfer.list.length > 0) {
					let tab_list = [];
					res.data.data.transfer.list.map((item, i) => {
						if (item.status == 1) {
							tab_list.push(item)
						}
					});
					this.coin_list = tab_list;

					//设置上一个页面传过来的币种
					const index = tab_list.findIndex(item => item.coin_id == this.coin_id);
					if (index !== -1) {
						this.tabIndex = index;
					} else {
						// 处理未找到的情况
						this.tabIndex = 0;
						this.coin_id = this.coin_list[this.tabIndex] && this.coin_list[this.tabIndex].coin_id ? this.coin_list[this.tabIndex].coin_id : '';
						this.getAccount();
					}

					this.setTranConfig();
				}
			})
		},
		setTranConfig() {
			let cfg = this.coin_list[this.tabIndex] || [];
			this.status = cfg.status;// 状态【0关、1开】
			this.trans_fee = parseFloat(cfg.trans_fee);// 转账手续费率
			this.trans_fee_min = parseFloat(cfg.trans_fee_min);// 转账最低手续费
			this.trans_min = parseFloat(cfg.trans_min);// 转账最低金额
			this.trans_bei = parseFloat(cfg.trans_bei);// 转账金额倍数
			this.trans_max = parseFloat(cfg.trans_max);// 最高转账金额
			this.space = cfg.space;// 转账时间间隔【小时】
			this.coin_name = cfg.coin_name;// 账户名称
			this.is_open = cfg.is_open;// 是否允许在转账时间范围【0否、1是】
			this.msg = cfg.msg;// 提示语
		},
		fix() {
			if (!this.status || this.status == 0) {
				uni.showToast({
					title: this.$t("功能未开放"),
					icon: "none"
				});
				return;
			}
			if (this.username == "" || this.username == null || this.username == undefined) {
				uni.showToast({
					title: "请输入UID或手机号",
					icon: "none"
				});
				return;
			}
			if (this.amount == "" || this.amount == null || this.amount == undefined) {
				uni.showToast({
					title: "请输入转账金额",
					icon: "none"
				});
				return;
			}
			if (parseFloat(this.amount) < parseFloat(this.trans_min) && parseFloat(this.trans_min) > 0) {
				uni.showToast({
					title: "转账金额不能小于" + this.trans_min,
					icon: "none"
				});
				return;
			}
			if (parseFloat(this.amount) > parseFloat(this.trans_max) && parseFloat(this.trans_max) > 0) {
				uni.showToast({
					title: "转账金额不能大于" + this.trans_max,
					icon: "none"
				});
				return;
			}
			if (parseFloat(this.amount) <= parseFloat(this.payFee) && parseFloat(this.payFee) > 0) {
				uni.showToast({
					title: "转账金额不能小于或等于手续费",
					icon: "none"
				});
				return;
			}
			let beiAmount = this.trans_bei,
				beiAmounts = beiAmount * 1000,
				amount = this.amount * 1000;
			if ((amount % beiAmounts).toFixed(2) != 0 && beiAmount > 0) {
				uni.showToast({
					title: "请输入" + parseFloat(beiAmount) + "的整倍数",
					icon: "none"
				});
				return;
			}
			if (parseFloat(this.amount) > parseFloat(this.balance)) {
				uni.showToast({
					title: "余额不足",
					icon: "none"
				});
				return;
			}
			if (parseFloat(this.balance) < parseFloat(this.needPay)) {
				uni.showToast({
					title: "余额不足",
					icon: "none"
				});
				return;
			}

			this.sure();
		},
		sure() {
			let password_status = uni.getStorageSync("safe_password_status"); // 0未设置 1已设置。交易密码
			if (password_status == 0) {
				uni.navigateTo({
					url: "/pages/safe/setPayPwd"
				});
			} else {
				this.keyboard.show = true;
			}
		},
		oninput(e) {
			// 值必须同步取出：Vue3 下 $nextTick 里读 e.target.value 恒为 undefined，
			// 会让 .replace 抛异常、后续手续费/应付金额整段不计算（用户感知：输入后不自动计算）
			const val = getEventValue(e)
			this.$nextTick(() => {
				this.amount = decimals(String(val).replace(/[^\d.]/gi, ''), this.places, 'inp') //非数字和小数点
				this.payFee = decimals((parseFloat(this.amount) * parseFloat(this.trans_fee)), this.places);
				if (parseFloat(this.payFee) < parseFloat(this.trans_fee_min) && parseFloat(this.trans_fee_min) !==
					0) { //	如果手续费小于最低手续费，取最低手续费
					this.payFee = this.trans_fee_min;
				}
				this.needPay = decimals((parseFloat(this.amount) + parseFloat(this.payFee)), this.places);
				if (this.needPay <= 0) {
					this.needPay = 0;
				}
			})
		},
		focusUp() {
			if (this.amount < 0) {
				var val = this.amount;
				val = val.replace(/-/g, ''); //除掉负号
				this.amount = parseFloat(val);
			}
		},
		onCancel() {
			this.keyboard.show = false;
			this.keyboard.pwd = "";
		},
		balancePay() {
			const param = {
				safe_pwd: this.keyboard.pwd,
				amount: this.amount,
				username: this.username,
				coin_id: this.coin_id
			}
			postRequest(transferSend, param).then(res => {
				if (res.data.code == 0) {
					uni.showToast({
						title: "转账成功",
						icon: "success"
					});
					setTimeout(() => {
						uni.navigateTo({
							url: "list?coin_id=" + this.coin_id
						})
					}, 500);
					this.keyboard.show = false;
					this.payFee = 0;
					this.trans_fee_min = 0
					this.trans_fee = "1"; //手续费率
					this.username = ""; //用户uid或手机号
					this.trans_min = 0; //转账最小金额
					this.trans_max = 0; //转账最大金额
					this.trans_bei = 0; //倍数
					this.needPay = 0;
					this.amount = 0;
				} else {
					uni.showToast({
						title: res.data.msg,
						icon: "none"
					})
				}
				this.keyboard.show = false
				this.$refs.keyboard.payKeyboredClear();
				this.keyboard.pwd = "";
			})
		},
	}
}
</script>

<style lang="less" scoped>
.left {
	margin: 0 auto;
	margin-left: 0;
}

.right {
	margin: 0 auto;
	margin-right: 0;
}


.exchange {
	width: 100%;

	.exchange_type {
		display: flex;
		align-items: center;
		overflow: auto;

		.scroll-view_H {
			// background-color: #fff;
			padding: 20rpx;
			width: auto;

			.exchange_tab {
				width: max-content;
				height: 40rpx;
				line-height: 40rpx;
				padding: 10rpx 30rpx;
				border-radius: 40rpx;
				background: #fff;
				text-align: center;
				margin-right: 18rpx;
				display: inline-block;
				vertical-align: -webkit-baseline-middle;
				color: #333333;
			}

			.tit_hover {
				// border:1rpx solid #ff6251;
				color: #fff;
				background-color: #C85BD7;
			}
		}

	}

	.dw {
		flex: 1;
		text-align: right;

		image {
			width: 40rpx;
			height: 40rpx;
		}
	}

	.topFot {
		border-bottom: none !important;
		padding-top: 0px !important;
	}

	.colc3 {
		color: #c3c3c3
	}

	.pd {
		padding-top: 0px !important;
	}

	.e_form {
		background-color: #ffffff;
		padding-bottom: 80rpx;
		width: 92%;
		margin: 0rpx auto;
		border-radius: 20rpx;
	}

	.exchange_form {
		width: 90%;
		margin: auto;

		.dcr {
			color: #999;
			padding: 14rpx 0 0 0;
		}

		.form_list {
			border-bottom: 1px solid #ebebeb;
			position: relative;
			height: 90rpx;
			display: flex;
			align-items: center;
			padding-top: 30rpx;

			.list_left {
				width: 6em;
			}

			.title_c {
				font-size: 30rpx;
			}

			.nummax {
				left: 140rpx;
			}

			.list_right {
				display: flex;
				flex: 1;

				input {
					/*width: 460rpx;*/
					width: 100%;
				}

				.uni-input-placeholder {
					font-size: 30rpx;
				}

				.list_img {
					width: 18rpx;
					height: 32rpx;

					image {
						width: 100%;
						height: 100%;
					}
				}
			}
		}
	}

	.paytit {
		width: 90%;

		image {
			width: 20px;
			height: 20px;
		}
	}

	.paycont {
		width: 90%;
		margin-top: 50rpx;

		.pay {
			padding: 30rpx 0;
		}

		.radio {
			.no {
				width: 19px;
				height: 19px;
				border-radius: 50%;
				border: 2px solid #E2E2E2;
			}

			.yes {
				width: 22px;
				height: 22px;
				border-radius: 50%;
				text-align: center;
				line-height: 15px;
				background: #3967f6;
				position: relative;
			}

			.yes:after {
				content: "";
				position: absolute;
				top: 7px;
				left: 5.5px;
				width: 9px;
				height: 4px;
				display: inline-block;
				border-color: #fff;
				border-style: solid;
				border-width: 0 0 2px 2px;
				transform: rotate(-43deg);
			}
		}
	}

	.form_b {
		// width: 85%;
		// margin: auto;
		margin-top: 40rpx;

		.btn {
			margin: auto;
			width: 568rpx;
			height: 84rpx;
			line-height: 84rpx;
			font-size: 30rpx;
			border-radius: 50rpx;
		}
	}

	.b_title {
		.title {
			color: #ff6251;
			font-size: 32rpx;
			text-align: left;
			line-height: 68rpx;
		}

		.conten {
			line-height: 68rpx;
		}

		padding-left: 30rpx;
		padding-bottom: 20rpx;
		width: 90%;
		margin: auto;
		background-color: #ffffff;
		border-radius: 18rpx;
		margin-top: 36rpx;
	}
}

.tab {
	box-sizing: border-box;
	margin: 40rpx auto 16rpx;
	border-radius: 50rpx;
	justify-content: center;

	.item {
		background-color: #ffffff;
		border: 1px solid #7F170F;

		width: 200rpx;
		height: 78rpx;
		line-height: 78rpx;
		text-align: center;
		justify-content: center;

		.txt {
			color: #333;
			font-size: 30rpx;
			position: relative;
			z-index: 8;
			line-height: 80rpx;
		}

	}

	.item:first-child {
		border-radius: 50rpx 0 0 50rpx !important;
	}

	.item:last-child {
		border-radius: 0 50rpx 50rpx 0 !important;
	}

	.sel-in {
		background-color: #7F170F;

		.txt {
			color: #fff;
			font-weight: bold;
		}
	}
}
</style>
