<template>
	<view class="person">
		<nav-bar title="提现信息" title-color="#000" background="#fff" @click-left="back" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>
		<view class="list">
			<mescroll-uni :down="downOption" :fixed="false" :up="upOption" @init="mescrollInit" @up="upCallback">
				<view class="my_logo" v-for="(item,index) in list" :key="index">
					<view class="sp-bw ag-ct line" @click="goBankCard(item.id,item.pay_type)">
						<view class="left ag-ct">
							<image :src="getpayimg(item.pay_type)" class="left-image" />
							{{item.pay_type==3?'银行卡':item.pay_type==6?'银行卡(快速到账)':item.pay_type==1?'微信':item.pay_type==2?'支付宝':item.pay_type==5?'杉德宝':''}}
						</view>
						<view class="ag-ct">
              <text class="truncated-text" v-if="item.pay_type==3||item.pay_type==6">
                {{ item.pay_card }}({{item.pay_bank}})
              </text>
              <text class="truncated-text"  v-else>{{ item.pay_card }}</text>
							<view class="ag-ct">
								<text class="arrow-a"></text>
							</view>
						</view>

					</view>
				</view>
			</mescroll-uni>
			<view style="height:100rpx;"></view>
		</view>
		<view class="add-withdrawal" @click="popup = true">
			<view class="add-withdrawal-img">+</view>
			<view class="whiteColor">添加提现信息</view>
		</view>
		<!-- 选择地区弹层 -->
		<view class="popup" v-if="popup">
			<view class="popup-box">
				<view class="ag-ct jt-ct">
					<view class="left" @click="cancel">
						{{$t('取消')}}
					</view>
					<text>{{$t('选择添加提现信息')}}</text>
					<view class="right" @click="updateArea">
						{{$t('确认')}}
					</view>
				</view>
				<view class="center_b">
				<scroll-view :scroll-y="true" class="uni-center center-box">
					<view v-for="(item, index) in array" :key="index" class="uni-list-item center_b-item"
						:class="{'center_b-item-active': CountyIndex==item.id}"
						@click="doSelectCounty(item.id)">{{ item.name }}</view>
				</scroll-view>
			</view>
				<view class="bottom-gap"></view>
			</view>
		</view>
	</view>
</template>

<script>import { getRequest } from '@/utils/net'


	import {
		userBankList,
		userBankType
	} from "../../api/";
	export default {
		data() {
			return {
				first: true,
				list: [],
				popup: false, // 地区弹层开关
				array: ['钱包', '银行卡', '杉德宝'],
				typeIndex: 0,
				pay_card: '', //银行卡
				CountyIndex: null,
				mescroll: null, //mescroll实例对象
				downOption: {
					use: false // 是否启用下拉刷新; 默认true
				},
				upOption: {
					textLoading: this.$t("加载中..."),
					textNoMore: this.$t("到底啦～"),
					use: true, // 是否启用上拉加载; 默认true
					auto: true, // 是否在初始化完毕之后自动执行上拉加载的回调; 默认true
					page: {
						num: 0, // 当前页码,默认0,回调之前会加1,即callback(page)会从1开始
						size: 20 // 每页数据的数量
					},
					noMoreSize: 1, //如果列表已无数据,可设置列表的总数量要大于半页才显示无更多数据;避免列表数据过少(比如只有一条数据),显示无更多数据会不好看; 默认5
					empty: {
						use: true,
						icon: "",
						tip: this.$t("暂无数据~") // 提示
					}
				}
			}
		},
		onLoad() {
			this.first = true;

		},
		onShow() {
			this.getData()
			if (!this.first) {
				this.upCallback({
					num: 1,
					size: (parseInt(this.list.length / this.upOption.page.size) + (this.list.length % this.upOption
						.page.size == 0 ? 0 : 1)) * this.upOption.page.size
				});
			}
			this.first = false;
			if (this.mescroll) {
				this.list = []; //清空
				this.mescroll.resetUpScroll();
			}
		},
		methods: {
			getpayimg(index) {
				if (index == 1) {
					return '/static/icon/wx.png'
				} else if (index == 2) {
					return '/static/icon/zfb.png'
				} else if (index == 3) {
					return '/static/icon/icon-3.png'
				} {
					return '/static/icon/icon-5.png'
				}
			},
			mescrollInit(mescroll) {
				this.mescroll = mescroll;
			},
			upCallback(page) {
				let params = {
					pay_type: '',
					page: page.num,
					limit: page.size,
				};
				getRequest(userBankList, params, true).then((res) => {
					if (res.data.code == 0) {
						let arr = res.data.data;
						if (arr == null) {
							arr = [];
						}
						//判断对象是否为空es6语法
						if (Object.keys(arr).length < 1) {
							arr = [];
						}
						if (page.num === 1) this.list = [];
						this.list = this.list.concat(arr);
						setTimeout(() => {
							this.$nextTick(() => {
								this.mescroll.endSuccess(arr.length);
							});
						}, 500);
					} else {
						uni.showToast({
							title: res.data.msg,
							icon: "none"
						});
					}
				});
			},
			updateArea() {
				if (this.CountyIndex) {
					// 银行卡(快速到账)：只能由收款信息流程创建，不进普通绑卡表单
					if (String(this.CountyIndex) === '6') {
						uni.navigateTo({
							url: '/pages/withdrawal/accountBind'
						})
					} else {
						uni.navigateTo({
							url: '/pages/withdrawal/bind?action=' + this.CountyIndex
						})
					}
				}
				this.cancel()

			},
			cancel() {
				this.popup = false
			},
			doSelectCounty(v) {
				this.CountyIndex = v
			},
			// 获取提现页面信息
			getData(tag) {

				getRequest(userBankType).then(res => {
					if (res.data.code == 0) {
						let _array = []
						for (let key in res.data.data) {
							_array.push({
								name: res.data.data[key],
								id: key
							})
						}

						this.array = _array
						this.CountyIndex = this.array[0].id

					} else {

						uni.showToast({
							title: res.data.msg,
							icon: "none"
						});
					}
				})
			},

			goBankCard(id, pay_type) {
				// 快速到账：单卡只允许「更换」，不提供修改/删除
				if (String(pay_type) === '6') {
					uni.navigateTo({
						url: "/pages/withdrawal/changeCard"
					})
					return
				}
				uni.navigateTo({
					url: "/pages/withdrawal/modifyBankCard?action=" + pay_type + '&id=' + id
				})
			},
			//返回
			back() {
				uni.navigateBack()
			},
		}
	}
</script>

<style lang="less" scoped>

	.person {
		background: #f6f6f6;
		width: 100%;
		height: 100%;

		.add-withdrawal {
			height: 100rpx;
			width: 100%;
			position: fixed;
			bottom: 0;
			right: 0;
			background: @mainColor;
			display: flex;
			justify-content: center;
			align-items: center;

			.add-withdrawal-img {
				border: 1rpx solid #fff;
				border-radius: 50%;
				width: 40rpx;
				height: 40rpx;
				display: flex;
				justify-content: center;
				align-items: center;
				margin-right: 10rpx;
				color: #fff;
			}

		}

		.popup {
			position: fixed;
			bottom: 0;
			right: 0;
			height: 100%;
			width: 100%;
			background: rgba(0, 0, 0, .6);
			z-index: 9999;

			.popup-box {
				position: absolute;
				bottom: 0;
				width: 100%;
				/*height: 40%;*/
				background: #fff;
				z-index: 9999;
			}

			.bottom-gap {
				height: 0;
				height: constant(safe-area-inset-bottom);
				height: env(safe-area-inset-bottom);
			}

			.right {
				position: absolute;
				right: 30rpx;
				color: @mainColor;
			}

			.left {
				position: absolute;
				left: 30rpx;
				color: #333;
			}

			.jt-ct {
				height: 36px;
				line-height: 36px;
			}

			.center_b {
				width: 100%;
				padding-top: 10px;
				display: flex;

				.center_b-item {
					margin: 40rpx 0;
					font-size: 30rpx;
					color: #333;

					&.center_b-item-active {
						color: @mainColor;
					}
				}
			}

			.center-box {
				flex: 1;
				text-align: center;
				height: 375upx;
			}
		}

		.list {
			flex: 1;
			box-sizing: border-box;
			margin: 30rpx 0 50rpx;
		}

		.my_logo {
			background: #fff;
			border-bottom: 1px solid #f6f6f6;

			.line {
				padding: 30rpx;

				.left-image {
					width: 60rpx;
					height: 60rpx;
					margin-right: 20rpx;
				}

				.ag-ct {
					.icon {
						width: 32rpx;
						height: 100%;
						display: flex;

						image {
							width: 100%;
							height: 32rpx;
						}
					}

          .truncated-text {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 250px; /* 根据需求调整 */
          }
				}

				.left {
					color: #000;
				}

				.headImgBox {
					width: 80rpx;
					height: 80rpx;
					border-radius: 50%;
					right: 50rpx;
					position: relative;

					.headImg {
						width: 100%;
						height: 100%;
						border-radius: 50%;
						position: absolute;
						left: 0;
						top: 0;
						background-size: cover;
						background-position: 50%;
						background-repeat: no-repeat;
					}
				}
			}
		}
	}
</style>