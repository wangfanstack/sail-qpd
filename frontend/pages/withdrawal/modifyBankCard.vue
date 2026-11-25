<template>
	<view class="setPwd allbg" style="height: 100%;">
		<nav-bar :title="title" title-color="#000" background="#fff" @click-left="back">
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>
		<view class="input-wrapper" v-if="type == 1||type ==2">
			<view class="uni-inline-item cell-row" :style="{'border-bottom': '1px solid #e0e0e0'}">
				<view class="uni-inline-item flex-1">
					<view class="input-title uni-inline-item alltxt">账户名</view>
					<input v-model="ture_name" class="forget-input" :placeholder="'请输入账户名'" />
				</view>
			</view>
			<view class="uni-inline-item cell-row" :style="{'border-bottom': '1px solid #e0e0e0'}">
				<view class="uni-inline-item flex-1">
					<view class="input-title uni-inline-item alltxt">账户号</view>
					<input v-model="pay_card" class="forget-input" :placeholder="'请输入账户号'" />
				</view>
			</view>

		</view>
		<view class="input-wrapper" v-if="type == 3">
			<view class="uni-inline-item cell-row" :style="{'border-bottom': '1px solid #e0e0e0'}">
				<view class="uni-inline-item flex-1">
					<view class="input-title uni-inline-item alltxt">开户人姓名</view>
					<input v-model="ture_name" class="forget-input" :placeholder="'请输入开户人姓名'" />
				</view>
			</view>
			<view class="uni-inline-item cell-row" :style="{'border-bottom': '1px solid #e0e0e0'}">
				<view class="uni-inline-item flex-1">
					<view class="input-title uni-inline-item alltxt">开户行名称</view>
					<input v-model="pay_bank" class="forget-input" :placeholder="'请输入开户行名称'" />
				</view>
			</view>
			<view class="uni-inline-item cell-row">
				<view class="uni-inline-item flex-1">
					<view class="input-title uni-inline-item alltxt">银行卡号</view>
					<input v-model="pay_card" class="forget-input" :placeholder="'请输入银行卡号'" />
				</view>
			</view>
		</view>
		<view class="input-wrapper" v-if="type == 5">
			<view class="uni-inline-item cell-row" :style="{'border-bottom': '1px solid #e0e0e0'}">
				<view class="uni-inline-item flex-1">
					<view class="input-title uni-inline-item alltxt">收款人姓名</view>
					<input v-model="deBao" class="forget-input" :placeholder="'请输入收款人姓名'" />
				</view>
			</view>
			<view class="uni-inline-item cell-row">
				<view class="uni-inline-item flex-1">
					<view class="input-title uni-inline-item alltxt">杉德宝账号</view>
					<input v-model="deBaoAccount" class="forget-input" :placeholder="'请输入杉德宝账号'" />
				</view>
			</view>
		</view>
		<view class="foot ag-ct sp-ar" v-if="type == 3">
			<view class="btnAll disBtn uni-center" @tap="changeNickName(0)">删除</view>
			<view v-if="!pay_bank || !pay_card || !ture_name" class="btnAll disBtn uni-center">修改</view>
			<view v-else class="btnAll uni-center defaultBtn" @tap="changeNickName"><text class="ag-ct jt-ct">修改</text>
			</view>
		</view>
		<view class="foot  ag-ct sp-ar" v-else-if="type == 1||type ==2">
			<view class="btnAll disBtn uni-center" @tap="changeNickName(0)">删除</view>
			<view v-if="!pay_card || !ture_name" class="btnAll disBtn uni-center">修改</view>
			<view v-else class="btnAll uni-center defaultBtn" @tap="changeNickName"><text class="ag-ct jt-ct">修改</text>
			</view>
		</view>
		<view class="foot ag-ct sp-ar" v-else>
			<view class="btnAll disBtn uni-center" @tap="changeNickName(0)">删除</view>
			<view v-if="!deBao || !deBaoAccount" class="btnAll disBtn uni-center">修改</view>
			<view v-else class="btnAll uni-center defaultBtn" @tap="changeNickName"><text class="ag-ct jt-ct">修改</text>
			</view>
		</view>
		<!--输入安全密码弹窗-->
		<popup :show="keyboard.show" position="bottom" :custom="true">
			<number-keyboard @on-model="onModel" @on-cancel="onCancel" @on-confirm="dowith" ref="keyboard" />
		</popup>
	</view>
</template>

<script>import { getRequest, postRequest } from '@/utils/net'


	import {
		userBankEdit,
		userBankInfo,
		userBankDelete
	} from '../../api/';
	export default {
		data() {
			return {
				isDelete: false,
				ids: '',
				tabindex: 0,
				list: [],
				types: 3,
				title: '银行卡',
				type: 3,
				nickNamePopup: false, //修改昵称
				ture_name: '', //收款人
				pay_bank: '', //银行名称
				pay_card: '', //银行账户
				deBao: '', //杉德宝收款人
				deBaoAccount: '', //杉德宝账号
				wallet: '', //钱包地址
				wallet_type: 0, //主网类型ID
				keyboard: {
					show: undefined,
					pwd: ""
				}, // 密码键盘
			}
		},
		onLoad(e) {
			this.type = e.action
			// 银行卡(快速到账)：不允许在此页修改/删除，统一走换卡
			if (this.type == 6) {
				uni.redirectTo({
					url: '/pages/withdrawal/changeCard'
				});
				return;
			}
			if (this.type == 1) {
				this.title = '微信'
			}
			if (this.type == 2) {
				this.title = '支付宝'
			}
			if (this.type == 3) {
				this.title = '银行卡'
			}
			if (this.type == 5) {
				this.title = '杉德宝'
			}

			this.ids = e.id
			this.userBankInfoFun(e.id);
		},
		methods: {
			userBankInfoFun(id) {
				let param = {
					id: id
				}
				getRequest(userBankInfo, param).then((res) => {
					if (res.data.code === 0) {
						let newList = res.data.data
						this.tabindex = newList.wallet_type
						this.wallet = newList.address
						this.ture_name = newList.true_name
						this.pay_bank = newList.pay_bank
						this.pay_card = newList.pay_card
						this.deBao = newList.true_name
						this.deBaoAccount = newList.pay_card

					} else {
						uni.showToast({
							title: res.data.msg,
							icon: 'none'
						})
					}
				})
			},
			blpayWithdrawTypeFun() {
				postRequest(blpayWithdrawType).then((res) => {
					if (res.data.code === 0) {
						this.list = res.data.data
					} else {
						uni.showToast({
							title: res.data.msg,
							icon: 'none'
						})
					}
				})
			},
			tab(id) {
				this.tabindex = id;
				this.wallet_type = id
			},
			// 密码键盘输入
			onModel(val) {
				this.keyboard.pwd = val;
			},
			// 密码键盘取消
			onCancel() {
				this.keyboard.show = false;
				this.keyboard.pwd = '';
				this.$refs.keyboard.payKeyboredClear();
			},
			//保存
			dowith() {
				if (this.isDelete) {
					let param = {
						id: this.ids,
						safe_pwd: this.keyboard.pwd,
					}
					postRequest(userBankDelete, param).then((res) => {
						if (res.data.code === 0) {
							uni.showToast({
								title: '删除成功',
								icon: "none"
							});
							setTimeout(() => {
								uni.navigateBack()
							}, 500)
						} else {
							uni.showToast({
								title: res.data.msg,
								icon: 'none'
							})
						}
						this.keyboard.show = false;
						this.keyboard.pwd = "";
						this.$refs.keyboard.payKeyboredClear();
					})
				} else {
					//银行卡
					let param = {
						id: this.ids,
						pay_type: this.type, //要添加类型【1微信，2支付宝，3银行卡，4区块链，5杉德宝】//
						true_name: this.ture_name,
						pay_bank: this.type == 3 ? this.pay_bank : this.type == 1 ? '微信' : '支付宝',
						pay_card: this.pay_card,
						safe_pwd: this.keyboard.pwd,
					}

					//杉德宝
					let param1 = {
						id: this.ids,
						pay_type: this.type,
						true_name: this.deBao,
						pay_card: this.deBaoAccount,
						pay_bank: '杉德宝',
						safe_pwd: this.keyboard.pwd,
					}

					postRequest(userBankEdit, this.type == 5 ? param1 : param).then(res => {
						if (res.data.code === 0) {
							uni.showToast({
								title: "保存成功"
							})
							setTimeout(() => {
								uni.navigateBack()
							}, 500)
						} else {
							uni.showToast({
								title: res.data.msg,
								icon: 'none'
							});
						}
						this.keyboard.show = false;
						this.keyboard.pwd = "";
						this.$refs.keyboard.payKeyboredClear();
					});
				}
				this.keyboard.show = false;
				this.keyboard.pwd = "";
				this.$refs.keyboard.payKeyboredClear();
			},
			changeNickName(e) {


				let password_status = uni.getStorageSync("safe_password_status"); //safe_password_status  0未设置 1已设置。安全密码
				if (password_status == 0) {
					uni.navigateTo({
						url: "/pages/safe/setPayPwd",
					})
				} else {
					this.keyboard.show = true;
					if (e == 0) {
						this.isDelete = true
					}
				}
			},
			back() {
				uni.navigateBack()
			},
		}
	}
</script>

<style scoped lang="less">
	///deep/ .uni-input-input {
	//  color: #fff;
	//}
	.setPwd {
		background-color: #f6f6f6;

		.nickNameBody {
			height: 100%;
			text-align: center;
			width: 520rpx;
			padding: 0 34rpx;
			background-color: #fff;
			border-radius: 10rpx;

			.nickNameBodyTxt {
				padding: 30rpx 0;
				font-size: 36rpx;
				color: #000;
			}

			.nickNameBodyI {
				margin: 0 0 5% 0;
				padding: 20rpx 0;
				border-bottom: 2rpx solid #e6e6e6;

				.dxcode {
					width: 210rpx;
					height: 62rpx;
					border: 1rpx solid #E6B043;
					border-radius: 32rpx;
					color: #E6B043;
				}

				.nickNameBodyIInp {
					color: #000;
				}

				.uni-input-input {
					color: #000 !important;
				}
			}

			.nickNameBodyB {
				width: 100%;
				display: flex;
				align-items: center;
				justify-content: center;
				margin-top: 40rpx;

				.nickNameBodyBBtn {
					width: 40%;
					font-size: 30rpx;
				}
			}
		}
	}

	.btnAll {
		margin-top: 40rpx;
		width: 300rpx;
		height: 90rpx;
		border-radius: 52rpx;
		font-weight: 500;
		display: flex;
		justify-content: center;
		align-items: center;
	}

	.btn2 {
		background: #EFEFEF;
		color: #AAAAAA;
	}

	.input-wrapper {
		background: #fff;
		margin: 30rpx 0 70rpx 0;
		padding: 0 34rpx;
		box-sizing: border-box;

		.close {
			margin-right: 20rpx;
			width: 32rpx;
			height: 32rpx;
			line-height: 32rpx;
		}

		.eye {
			width: 32rpx;
			height: 32rpx;
			line-height: 32rpx;
		}

		.input-title {
			margin-right: 26rpx;
			width: 168rpx;
			white-space: nowrap;
			color: #000;
		}

		.right {
			flex: 1;
			display: flex;
			justify-content: flex-end;

			.inp {
				text-align: right;
				width: 100%;
			}

			.tab {
				flex-wrap: wrap;

				.item {
					margin-right: 30rpx;

					.img {
						width: 38rpx;
						height: 38rpx;
						margin-right: 8rpx;
					}

					.txt {
						font-size: 26rpx;
						font-weight: 500;
					}
				}

				.item:last-child {
					margin-right: 0;
				}
			}
		}

		.forget-input {
			font-size: 28rpx;
			flex: 1;

		}

		.cell-row {
			position: relative;
			padding: 30rpx 0rpx 30rpx 10rpx;
			display: flex;
			justify-content: space-between;
			//margin-right: 34rpx;
		}

	}
</style>