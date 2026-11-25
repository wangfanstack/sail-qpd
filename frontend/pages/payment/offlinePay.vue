<template>
	<view>
		<nav-bar title="收银台" title-color="#000" background="#fff" @click-left="$back" fixed>
			<template v-slot:left>
				<view class="back">
					<image src="/static/components/base-layout/back_black.png" class="leftImg" />
				</view>
			</template>
		</nav-bar>
		<view>
			<view class="top u-text-center u-font-30 u-p-t-35 u-p-b-20">
				<view class="u-font-52 uni-bold u-price-color u-flex u-col-bottom u-row-center">
					<text class="u-font-30 u-m-r-10 u-p-b-15">¥</text>
					{{ amount||'' }}
				</view>
			</view>
			<view class="u-p-l-45 u-p-r-45">
        <view v-if="isBankAccount" class="u-p-t-20 u-p-b-20 u-font-30 uni-bold">请将款项汇入以下账户</view>
        <view v-else-if="qrcode" class="u-flex u-p-t-20 u-p-b-20 u-font-30 uni-bold">
          请扫描下方二维码进行付款
          <view @click="saveImage(qrcode)" class="account-copy u-m-l-40">保存二维码</view>
        </view>
				<view class="">
          <view v-if="isBankAccount">
            <view class="account-item">
              <view class="u-font-30"><text class="u-999-color">开户名称：</text>{{payinfo.bankPayee||'' }}</view>
              <view @click="copy(payinfo.bankPayee)" class="account-copy">复制</view>
            </view>
            <view class="account-item">
              <view class="u-font-30"><text class="u-999-color">开户银行：</text>{{payinfo.bankName||''}}</view>
              <view @click="copy(payinfo.bankName)" class="account-copy">复制</view>
            </view>
            <view class="account-item">
              <view class="u-font-30"><text class="u-999-color">银行账号：</text>{{payinfo.bankCardNumber||''}}</view>
              <view @click="copy(payinfo.bankCardNumber)" class="account-copy">复制</view>
            </view>
          </view>
          <view v-else-if="qrcode" class="account-item">
            <image :src="qrcode" mode="aspectFit"/>
          </view>
					<view class="account-item" v-if="payinfo.identifier">
						<view class="u-font-30"><text class="u-999-color">识别码：</text>{{payinfo.identifier||''}}</view>
						<view @click="copy(payinfo.identifier)" class="account-copy">复制</view>
					</view>

					<view class="u-text-center">
						<view class="u-flex u-row-center">
							<view class="skImg u-flex-col u-row-center u-col-center" v-if="!voucher"
								@click="modifyAvatarz">
								<view class="add u-m-t-20"></view>
								<text class="u-font-30 u-c1-color u-p-t-20">上传支付凭证</text>
							</view>
							<view class="skImg" v-else>
								<image class="img" mode="aspectFit" :src="voucher" @click="ylImg"></image>
								<image class="close" src="/static/image/delete.png" @click="clearImg"></image>
							</view>
						</view>
					</view>
				</view>
				<view class="u-p-t-60 u-p-b-40">
					         <view class="u-font-32">温馨提示：</view>
					<view class="">
						<rich-text :nodes="contxt"
							style="padding: 5px !important;text-align: left !important;display: block; ">
						</rich-text>
					</view>
				</view>
				<view @click="throttle(payOnclick,1000)" class="pay-btn defaultBtn">已完成支付</view>
				
			</view>
		</view>
	</view>
</template>
<script>
	import {
		articleText,
		payBankInfo,
		pay
	} from "../../api";
	import throttle from "../../utils/throttle";
import { getRequest, postRequest } from '@/utils/net'
import { checkPrivacy } from '@/utils/utils'
import { uploadFile } from '@/utils/uploadFile'

	export default {
		name: "home",
		data() {
			return {
				bank_name: '', //开户银行
				bank_user: '', //开户名称
				bank_card: '', //银行卡号
				identifier: '', //标识码
				payinfo:{
					bankCardNumber:'',//
					bankCode:"",//
					bankName:"",//
					bankPayee:"",//
					identifier:"",//
				},//
				amount: 0, //	金额
				contxt: '', //	说明
				voucher: '', //打款凭证
				voucherPath: '', //上传的打款凭证路径
				order_sn: '', //购车订单编号
				payment_type: 'shop', //支付类型 shop=商城、recharge=充值、course=课程订单
        pay_coin_id:'',//支付方式
        qrcode: '',
				coin_id: '',
			}
		},
		computed: {
			// 对公转账(103) / 银行卡汇款(104)：展示收款账户信息；扫码(106/107)：展示二维码
			isBankAccount() {
				const id = Number(this.pay_coin_id);
				return id === 103 || id === 104;
			}
		},
		onShow() {},
		onLoad(options) {
      if(options.payinfo){
        this.payinfo = JSON.parse(options.payinfo) || '';
      }
      if(options.qrcode){
        this.qrcode = options.qrcode;
      }
			this.amount = options.amount || '';
			this.order_sn = options.order_sn || '';
			this.payment_type = options.payment_type || 'shop';
      this.pay_coin_id = options.pay_coin_id || '';
 			this.coin_id = uni.getStorageSync("coin_id");
			this.getInfo();
		},
		methods: {
			throttle,
			payOnclick() {
				if (!this.voucher) {
					uni.showToast({
						title: '请上传汇款凭证',
						icon: "none"
					});
					return
				}

				this.orderPay();

			},
			//上传凭证
			orderPay() {
				let params = {
					type: this.pay_coin_id, //支付类型 104打款
					order_sn: this.order_sn,
					identifier: this.payinfo.identifier, //识别码
					voucher: this.voucherPath, //凭证
					payment_type: this.payment_type, //支付类型 shop=商城、recharge=充值
				}
				postRequest(pay, params).then(res => {
					if (res.data.code == 0) {
						uni.showToast({
							title: '提交成功',
							icon: "success"
						});
						setTimeout(() => {
							// 按业务类型回对应订单列表（与收银台成功后的跳转口径一致，见 payment.vue:successGoUrl）
							if (this.payment_type == 'recharge') {
								// 充值 → 充值记录
								uni.reLaunch({
									url: "/pages/recharge/list?coin_id=" + this.coin_id
								});
							} else if (this.payment_type == 'course') {
								// 课程订单 → 课程订单列表（默认「全部」tab）
								uni.reLaunch({
									url: "/pages/course/order"
								});
							} else {
								// 商城订单 → 商城订单列表（type=0 为「全部」tab）
								uni.reLaunch({
									url: "/pages/order/order?type=0"
								})
							}
						}, 700)
					} else {
						uni.showToast({
							title: res.data.msg,
							icon: "none"
						});
					}
				})
			},
      async saveImage(url) {
        //敏感权限，需要先判断隐私同意
        const agree =  await checkPrivacy();
        if (agree) {
          uni.saveImageToPhotosAlbum({
            filePath: url, // 图片路径，可以是网络图片或者本地路径
            success: function () {
              uni.showToast({title: '保存成功'});
            },
            fail: function () {
              uni.showToast({title: '保存失败', icon: 'none'});
            }
          });
        }
      },
			copy(mgs) {
				uni.setClipboardData({
					data: mgs,
					success: function() {
						uni.showToast({
							title: "复制成功"
						});
					},
					fail: function() {
						uni.showToast({
							title: "复制失败",
							icon: "none"
						});
					}
				});
			},
			getInfo() {
				const param = {
					id: 8,
				}
				getRequest(articleText, param).then(res => {
					if (res.data.code == 0 && res.data.data && res.data.data.details&& res.data.data.details.content) {
						this.contxt = res.data.data.details.content;
					}
				})
			},
			modifyAvatarz() {
				let that = this;
				const photograph = "拍照";
				const photoalbum = "相册";
				let photoList = [photograph, photoalbum];
				//#ifdef H5
				photoList = [photoalbum];
				//#endif
				uni.showActionSheet({
					itemList: photoList,
					success: res => {
						switch (res.tapIndex) {
							case 0:
								that.upImg("camera");
								break;
							case 1:
								that.upImg("album");
								break;
						}
					},
					fail: function(res) {
					}
				});
			},
			//上传
			async upImg(sourceType) {
        //敏感权限，需要先判断隐私同意
        const agree =  await checkPrivacy();
        if (agree) {
          let that = this;
          uni.chooseImage({
            count: 1, //默认9
            sizeType: ['compressed'], //可以指定是原图还是压缩图，默认二者都有
            sourceType: [sourceType], //从相册选择
            success: function (res) {
              uni.showLoading();
              let filePath = res.tempFilePaths[0];
              that.upfile(filePath)
            },
            fail: function (err) {
            }
          });
        }
			},
			//获取数据
			upfile(filePath) {
				uploadFile(filePath, 'cts', 0,
					(allpath, path) => {
						this.voucher = allpath;
						this.voucherPath = path;
						uni.hideLoading();
					})
			},
			//预览图片
			ylImg() {
				uni.previewImage({
					urls: [this.voucher]
				});
			},
			//清除图片
			clearImg() {
				this.voucher = "";
			},
		}
	}
</script>

<style lang="less">
	page {
		background: #fff;
	}

	.top {
		background: #f5f5f5;
	}

	.account-item {
		display: flex;
		align-items: center;
		border-bottom: 1px solid #f4f4f4;
		padding: 20rpx 0 20rpx 20rpx;
		justify-content: space-between;
	}

	.account-copy {
		font-size: 26rpx;
		border-radius: 8rpx;
		border: 1px solid #ddd;
		padding: 0 20rpx;
		line-height: 42rpx;
		color: #8a8a8a;
	}

	.skImg {
		width: 90%;
		height: 300rpx;
		background: #efefef;
		margin-top: 50rpx;
		position: relative;
		border-radius: 30rpx;

		.add {
			width: 150rpx;
			height: 150rpx;
			background-image: url("/static/image/add.png");
			background-repeat: no-repeat;
			background-size: cover;
		}

		.img {
			width: 100%;
			height: 100%;
			background-color: #e2e2e2;
			border-radius: 30rpx;
		}

		.close {
			position: absolute;
			width: 45rpx;
			height: 45rpx;
			right: -10rpx;
			top: -10rpx;
			background-color: #fff;
			border-radius: 50%;
		}
	}

	.pay-btn {
		width: 100%;
		height: 96rpx;
		line-height: 96rpx;
		box-sizing: border-box;
		border-radius: 100rpx;
		text-align: center;
		font-size: 36rpx;
		margin-bottom: 70rpx;
	}

	.u-c1-color {
		color: #c1c1c1;
	}
</style>