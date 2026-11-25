<template>
	<view>
		<nav-bar :fixed="true" :title="coin_name + '充值'" background="#fff" title-color="#333" @click-left="back">
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
			<template v-slot:right>
				<text style="color: #000;" @tap="go('/pages/recharge/list?coin_id='+coin_id)">明细</text>
			</template>
		</nav-bar>
		<view class="box">
			<view class="head">
        <view class="tit u-flex">
          <text class="u-font-32">{{coin_name||''}}：</text>
          <text class="uni-bold">{{balance}}</text>
        </view>
			</view>
			<view class="body">
				<view class="m_box">
					<view class="tit_one">选择充值金额</view>
					<view class="m_box_one u-grid u-grid-cols-3">
						<view class="part"
							:style="recharge == itm.recharge?'background-color: #FFF5F0; border: 2rpx solid #FA6D5D;color: #FF2020;':''"
							v-for="(itm,index) in money" @click="choose(1, itm)" :key="index">
							<view class="img"
								:style="`background-image: url(${recharge == itm.recharge?'/static/recharge/choose.png':''})`"
								v-if="recharge == itm.recharge" />
							<view class="tit">{{itm.recharge}}元</view>
<!--							<view class="txt" v-if="itm.give">送{{itm.give}}{{coin_name}}</view>-->
						</view>
					</view>

					<view class="inpbox">
						<view class="tit">其它金额</view>
						<view class="box ag-ct">
							<view class="int">¥</view>
							<input type="number" class="input" v-model="num" @input="flNum">
						</view>
					</view>
					<view class="btn defaultBtn" @click="submit">立即充值</view>
					<view class="m_box_thr">
						<rich-text :nodes="contxt" style="padding: 5px !important;text-align: left !important; color: #666666;">
						</rich-text>
					</view>
				</view>
			</view>
		</view>
    <view style="height: 40rpx;"></view>
	</view>
</template>

<script>import { getRequest, postRequest } from '@/utils/net'
import { getHtml, getEventValue } from '@/utils/restrictor'


	import {
		rchpage,
		articleText,
		finAccount,
		rchsend
	} from '../../api';

	export default {
		data() {
			return {
				balance: 0,
				money: [],
				recharge: 0,
				contxt: "",
				timeMer: 0,
				order_sn: '', //订单号
				num: '', //充值其它金额
				coin_id: 1, //账户类型
				coin_name: '',
        places:'',
			}
		},
		onLoad(e) {
      if (e.coin_id){
        this.coin_id = e.coin_id
      }
			this.getData();
			this.getAccount();
			this.getInfo();
		},
		onShow() {

		},
		onHide() {},
		onUnload() {},
		onBackPress(options) {
			if (options.from === 'navigateBack') return false;
			this.back();
			return true;
		},
		methods: {
      getAccount() {
        // 币种id值（留空查所有币种，多个id用逗号隔开）
        getRequest(finAccount, {
          coin_id: this.coin_id
        }).then(res => {
          if (res.data.code == 0) {
            let data = res.data.data[0];
            this.balance = parseFloat(data.amount)||'0.00';
            this.coin_name = data.name_cn;
            this.places = data.places||2;
          }
        })
      },

			getData() {
				getRequest(rchpage, {
					coin_id: this.coin_id
				}).then(({
					data: {
						code,
						data,
						msg
					}
				}) => {
					if (code == 0) {
						this.money = data;
					} else {
						uni.showToast({
							title: msg,
							icon: "none",
						})
					}
				})
			},
			getInfo() {
				getRequest(articleText, { type: 5 }).then(({
					data: {
						code,
						data,
						msg
					}
				}) => {
					if (code == 0) {
						this.contxt = getHtml(data.content);
					}
				})
			},

			choose(type, itm) {
				if (type == 1) this.recharge = itm.recharge; // 选择金额
				if (this.recharge) {
					this.num = '';
				}
			},

			submit() {
				if (!this.recharge && !this.num) return uni.showToast({
					title: "请选择充值金额",
					icon: "none",
				})
				if (this.num <= 0 && !this.recharge) return uni.showToast({
					title: "充值金额需大于0",
					icon: "none",
				})

				const param = {
					amount: this.recharge ? this.recharge : this.num,
					// coin_id: this.payType,//充值方式
					coin_id: this.coin_id,
				}
				postRequest(rchsend, param, true).then(({
					data: {
						code,
						data,
						msg
					}
				}) => {
					if (code == 0) {
						let datas = data
						this.order_sn = data.order_sn
						uni.setStorageSync('coin_id', this.coin_id)
						uni.redirectTo({
							url: "/pages/payment/payment?order_sn=" + datas.order_sn +
                  '&identifier='+datas.identifier
                  +'&price=' + (this.recharge ? this.recharge : this.num)
                  + '&area_code=recharge'
						})
					} else {
						uni.showToast({
							title: msg,
							icon: "none",
						})
					}
				})
			},

			sure() {
				uni.navigateTo({
					url: "/pages/recharge/list"
				})
			},

			go(e) {
				uni.navigateTo({
					url: e,
				})
			},

			back() {
				uni.redirectTo({
					url: "/pages/my/account/account?type=0&coin_id=" + this.coin_id
				})
			},
			//取整
			flNum(e) {
				// 同步取值：Vue3 下 e.target.value 恒为 undefined，会让这个 if 直接不成立、输入无效
				const val = getEventValue(e);
				if (val) {
					this.$nextTick(() => {
						this.num = String(val).replace(/\D/g, '');
						if (this.num) {
							this.recharge = 0;
						}
					})
				}
			},
		},
	}
</script>

<style lang="less">
	page {
		background-color: #fff;
	}

	.inpbox {
		margin-top: 10rpx;
		margin-bottom: 20rpx;
		border-bottom: 1px solid #f1f1f1;
    padding: 0 14rpx;

		.tit {
			font-size: 28rpx;
      margin-bottom: 10rpx;
      margin-top: 20rpx;
		}

		.int {
			font-size: 36rpx;
			margin-right: 20rpx;
		}
    .input{
      font-weight: bold;
      font-size: 36rpx;
      height: 80rpx;
      line-height: 80rpx;
    }
	}

	.box {
		.head {
			height: 240rpx;
			padding: 0 40rpx;
			background-image: url(/static/recharge/bg.png);
			background-repeat: no-repeat;
			background-size: 100% 100%;
			color: #fff;

			.tit {
				padding: 40rpx 0 20rpx;
				font-size: 40rpx;
			}
		}

		.body {
			margin: -100rpx 0 0 0;
			padding: 0 30rpx;

			.m_box {
				padding: 0 30rpx;
				background-color: #fff;
				border: 2rpx solid #f1f1f1;
				border-radius: 20rpx;

				.tit_one {
					padding: 20rpx 0;
					font-size: 30rpx;
				}

				.m_box_one {

					.part {
						width: 90%;
						margin: 0 auto 20rpx;
						border: 2rpx solid #f1f1f1;
						border-radius: 10rpx;
						position: relative;
						min-height: 150rpx;
						display: flex;
						align-items: center;
						justify-content: center;
						flex-direction: column;

						.img {
							width: 36rpx;
							height: 36rpx;
							background-repeat: no-repeat;
							background-size: 100% 100%;
							border-radius: 50%;
							position: absolute;
							top: 10rpx;
							right: 10rpx;
						}

						.tit {
							font-size: 34rpx;
							line-height: 1.4;
						}

						.txt {
							color: #FF2020;
							line-height: 1.4;
						}
					}
				}


				.btn {
					margin: 80rpx auto 0;
					width: 568rpx;
					height: 84rpx;
					line-height: 84rpx;
					font-size: 30rpx;
					text-align: center;
					border-radius: 50rpx;
				}

				.m_box_thr {}
			}
		}
	}
</style>
