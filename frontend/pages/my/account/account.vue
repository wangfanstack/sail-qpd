<template>
	<view class="account">
		<nav-bar :title="accountName" title-color="#000" background="#ffffff" @click-left="back" fixed>
			<template v-slot:left>
				<view class="back">
					<image src="/static/components/base-layout/back_black.png" class="leftImg" />
				</view>
			</template>
		</nav-bar>
		<view class="topH">
			<view class="u-p-t-35 u-p-b-10 amount u-text-center">
				<view class="u-flex u-col-center u-row-center">
					<view class="u-font-60 uni-bold whiteColor u-line-height-14">{{ parseFloat(balance) || 0 }}</view>
					<view v-if="parseFloat(d_amount)>0" class="u-666-color u-font-32">（冻结：{{ d_amount || 0 }}）</view>
				</view>
				<view style="color: #f0eae6">可用余额</view>
			</view>

			<view class="u-flex u-row-center u-p-l-20 u-p-r-20 u-p-t-20">
				<!--				<view v-if="rchStatus==1"
					@click="go('/pages/recharge/recharge?coin_id='+coin_id)" class="btnLine">
					充 值
				</view>-->
				<view v-if="withStatus == 1" @click="go('/pages/withdrawal/index?coin_id='+coin_id)" class="btnLine">
					提 现
				</view>
				<view v-if="transStatus == 1" @click="go('/pages/transfer/index?coin_id='+coin_id)"
					class="btnLine">
					转 账
				</view>
			</view>
		</view>

		<view class="ag-ct query-cell bg-white">
			<view class="type-box" @click="showTypePopup">
				<view class="type">
					{{type_list[typeListIndex].id=='' && typeTopIndex==0?'全部流水' :
					type_list[typeListIndex].id=='' && typeTopIndex==1?'全部支出' :
					type_list[typeListIndex].id=='' && typeTopIndex==2?'全部收入' :
					type_list[typeListIndex].name}}
				</view>
				<view class="down">
					<image src="/static/my/back.png" mode=""></image>
				</view>
			</view>
			<view class=" time-box">
				<picker mode="date" :value="startDate" @change="startDateChange" @cancel="cancelStart">
					<view class="uni-input">{{startDate||'请选择时间'}}</view>
				</picker>
			</view>
			<view class="to-time">
				至
			</view>
			<view class=" time-box">
				<picker mode="date" :value="endDate" @change="endDateChange" @cancel="cancelEnd">
					<view class="uni-input">{{endDate||'请选择时间'}}</view>
				</picker>
			</view>
			<view class="btn-query defaultBtn" @click="goQuery">
				查询
			</view>
		</view>
		<view style="height: 1rpx; background-color: #dcdcdc; width: 100%;"></view>

		<view class="cBox bg-white" style="overflow-y: auto;">
			<mescroll-uni :fixed="false" :down="downOption" :up="upOption" @up="upCallback" @init="mescrollInit">
				<view class="u-p-l-20 u-p-r-20">
					<view v-for="(item, index) in items" :key="index"
						class="list u-flex u-row-between u-p-l-15 u-p-r-20 u-p-t-10 u-p-b-10">
						<view class="">
							<view class="u-font-30 u-333-color">{{item.about_text?item.about_text:item.type_name}}
							</view>
							<view class="u-font-24 u-999-color">
								{{item.create_time||''}}
							</view>
						</view>
						<view class="text-fz u-price-color" :style="item.amount<0?'color:#38BA1E':'color:#FD4A4C'">
							{{item.amount>0?'+':''}}{{parseFloat(item.amount)||0}}
						</view>
					</view>
				</view>
			</mescroll-uni>
		</view>
		<uni-popup ref="task" type="bottom" :mask-click="true">
			<view class="type-popup">
				<view class="top-title">
					选择筛选项
				</view>
				<view v-if="coin_id!=8" class="type-cell">
					<view class="title">
						收支类型
					</view>
					<view class="cell">
						<view class="name" :class="typeTopIndex == typeIndex ? 'selecttype':''"
							v-for="(typeItem,typeIndex) in typeofTop" :key="typeIndex" @click="selectTop(typeIndex)">
							{{typeItem.name}}
						</view>
					</view>
				</view>
				<view class="type-cell">
					<view class="title">
						流水类型
					</view>
					<scroll-view scroll-y="true" class="scroll-Y">
						<view class="cell scroll-box">
							<view class="name" :class="typeListIndex == ListIndex ? 'selecttype':''" v-for="(ListItem,ListIndex) in type_list" :key="ListIndex" @click="selectList(ListItem.id,ListIndex)">
								{{ListItem.name}}
							</view>
						</view>
					</scroll-view>
				</view>
				<view v-if="coin_id==8" style="height: 200rpx;"></view>
				<view class="type-btn">
					<view class="cancel cancelBtn" @click="cancel">
						取消
					</view>
					<view class="sure defaultBtn" @click="sure">
						确定
					</view>
				</view>
			</view>
		</uni-popup>
	</view>
</template>

<script>import { getRequest } from '@/utils/net'


	import {
	finAccount,
	finList,
	finTypeList,
	accountConfig
} from '../../../api/';


export default {
	components: {
	},

		data() {
			return {
				rchStatus: 0, //充值开关
				withStatus: 0, //提现开关
				transStatus: 0, //转账开关

				mescroll: null, //mescroll实例对象
				downOption: {
					use: false, // 是否启用下拉刷新; 默认true
				},
				upOption: {
					textLoading: "加载中...",
					use: true, // 是否启用上拉加载; 默认true
					auto: true, // 是否在初始化完毕之后自动执行上拉加载的回调; 默认true
					page: {
						num: 0, // 当前页码,默认0,回调之前会加1,即callback(page)会从1开始
						size: 30 // 每页数据的数量
					},
					noMoreSize: 1, //如果列表已无数据,可设置列表的总数量要大于半页才显示无更多数据;避免列表数据过少(比如只有一条数据),显示无更多数据会不好看; 默认5
					empty: {
						tip: "暂无数据~", // 提示
						icon: "",
						use: true,
					}
				},
				coin_id: '',
				items: [],
				accountName: '', //账户名
				balance: '', //余额
				d_amount: '', //冻结

				startDate: '', //getDate('start')
				endDate: '', //getDate('end')
				type_id: '', //
				typeofTop: [{
					name: '全部'
				}, {
					name: '支出'
				}, {
					name: '收入'
				}],
				type_list: [{
					name: '全部流水',
					id: ''
				}],
				typeTopIndex: 0, //
				typeListIndex: 0, //
			}
		},

		onLoad(e) {
			if (e.coin_id) {
				this.coin_id = e.coin_id
			}
		},
		onHide() {
			this.$refs.task.close();
		},
		onShow() {
			this.getAccount();
			this.getFinTypeList();
			if (this.mescroll) {
				this.items = []; //清空
				this.mescroll.resetUpScroll();
			}
      if (this.coin_id) {
        this.getStatus(); //获取按钮开关状态
      }
		},

		methods: {
			goQuery() {
				if (this.mescroll) {
					this.items = []; //清空
					this.mescroll.resetUpScroll();
				}
			},

			getFinTypeList() {
				uni.showLoading()
				getRequest(finTypeList, {
					coin_id: this.coin_id,
					type: this.typeTopIndex, // 收支类型【0=全部，1=支出，2=收入】查询流水类型字段时使用
				}).then(res => {
					if (res.data.code == 0) {
						let arr = {};
						arr = res.data.data || {};

						arr = Object.assign({
							0: {
								name: '全部',
								id: ''
							}
						}, arr)

						this.type_list = arr;
					}
					uni.hideLoading()
				})
			},
			getAccount() {
				// 币种id值（留空查所有币种，多个id用逗号隔开）【当前1红包，2积分】
				getRequest(finAccount, {
					coin_id: this.coin_id
				}).then(res => {
					if (res.data.code == 0) {
						let data = res.data.data[0];
						this.accountName = data.name_cn;
						this.balance = data.amount;
						this.d_amount = data.d_amount || 0;
					}
				})
			},

			// 获取按钮开关状态
			getStatus() {
				getRequest(accountConfig, {
					type: 0,
					coin_id: this.coin_id
				}).then(res => {
					if (res.data.code == 0) {
						this.rchStatus = res.data.data.recharge.status;
						this.transStatus = res.data.data.transfer.status;
						this.withStatus = res.data.data.withdraw.status;
					}
				})
			},

			mescrollInit(mescroll) {
				this.mescroll = mescroll;
			},

			upCallback(page) {
				const param = {
					page: page.num,
					limit: page.size,
					coin_id: this.coin_id,
					start_date: this.startDate,
					end_date: this.endDate,
					type_id: this.type_id,
					type: this.typeTopIndex,
				}
				// 流水
				getRequest(finList, param).then(res => {
					if (res.data.code == 0) {
						let arr = res.data.data || [];
						if (page.num === 1) this.items = [];
						this.items = this.items.concat(arr);
						setTimeout(() => {
							this.$nextTick(() => {
								this.mescroll.endSuccess(arr.length)
							})
						}, 50);
					} else {
						setTimeout(() => {
							this.mescroll.endErr();
						}, 50);
						uni.showToast({
							title: res.data.msg,
							icon: 'none'
						})
					}
					// this.typeTopIndex = 0
					// this.typeListIndex = 0
					// this.type_id = ''
				})
			},
			go(e) {
				uni.navigateTo({
					url: e,
					fail(e) {
					}
				})
			},
			startDateChange: function(e) {
				this.startDate = e.detail.value
			},
			endDateChange: function(e) {
				this.endDate = e.detail.value
			},
			cancelStart() {
				this.startDate = ''
			},
			cancelEnd() {
				this.endDate = ''
			},
			showTypePopup() {
				this.$refs.task.open();
			},
			cancel() {
				this.typeTopIndex = 0
				this.typeListIndex = 0
				this.type_id = ''
				this.$refs.task.close();
			},

			sure() {
				this.$refs.task.close();
			},

			selectTop(index) {
				this.typeTopIndex = index
				this.typeListIndex = 0
				this.type_id = ''
				this.getFinTypeList();
			},
			selectList(id, index) {
				this.typeListIndex = index
				this.type_id = id
			},
			back() {
				uni.switchTab({
					url: "/pages/my/my"
				})
			}
		}
	}
</script>

<style lang="less">
	.account {
		height: 100%;
		overflow-y: hidden;
		display: flex;
		flex-direction: column;

		.topH {
			//background: url(/static/my/account/accbg.png) no-repeat bottom center;
      background-color: #47C6AF;
			background-size: cover;
			margin: 20rpx;
			border-radius: 16rpx;
			min-height: 280rpx;
			display: flex;
			flex-direction: column;
			align-items: center;
			justify-content: center;
		}

		.amount {
			color: #7F7F7F;
		}

		.btnLine {
			padding: 4rpx 20rpx;
			min-width: 140rpx;
			margin-left: 30rpx;
			margin-right: 30rpx;
			border-radius: 50rpx;
			text-align: center;
			margin-bottom: 16rpx;
      color: #FFFFFF;
			border: 1px solid #ffffff;
		}

		.btnGray {
			padding: 4rpx 20rpx;
			min-width: 140rpx;
			margin-right: 30rpx;
			border-radius: 50rpx;
			text-align: center;
			margin-bottom: 16rpx;
		}

		.u-ccc-line {
			border-bottom: 1px solid #dcdcdc;
		}

		.cBox {
			flex: 1;
		}

		.list {
			border-bottom: 1px solid #e5e5e5;

			.text-fz {
				font-size: 30rpx;
				font-weight: bold;
			}
		}
	}

	.query-cell {
		padding: 20rpx;
		justify-content: space-around;
		font-size: 26rpx;

		.type-box {
			width: 170rpx;
			height: 60rpx;
			background-color: #e9e9e9;
			text-align: center;
			align-items: center;
			display: flex;
			justify-content: space-between;
			border-radius: 10rpx;
			padding: 0 10rpx;

			.type {
				white-space: nowrap;
				overflow: hidden;
				line-height: 60rpx;
				font-size: 25rpx;
			}

			.down {
				image {
					width: 25rpx;
					height: 25rpx;
					-webkit-transform: rotate(90deg);
				}
			}
		}

		.time-box {
			background-color: #e9e9e9;
			border-radius: 10rpx;
			width: 170rpx;
			height: 60rpx;
			text-align: center;
			line-height: 60rpx;
			align-items: center;
			font-size: 25rpx;

			.uni-input {
				line-height: 34rpx;
				font-size: 26rpx;
			}
		}

		.to-time {}

		.btn-query {
			border-radius: 10rpx;
			width: 80rpx;
			text-align: center;
			height: 55rpx;
			font-size: 27rpx;
			line-height: 55rpx;
		}
	}

	.type-popup {
		border-radius: 30rpx 30rpx 0 0;
		background-color: #fff;
		min-height: 500rpx;
		padding: 30rpx;

		.top-title {
			font-weight: bold;
			padding: 0 0 20rpx;
		}

		.type-cell {
			.title {
				color: #7A7A7A;
				font-size: 26rpx;
				padding-bottom: 20rpx;
			}

			.scroll-box {
				max-height: 600rpx;
			}

			.cell {
				display: flex;
				flex-wrap: wrap;
				box-sizing: border-box;
				justify-content: flex-start;

				.name {
					width: 31%;
					border-radius: 10rpx;
					text-align: center;
					padding: 14rpx 10rpx;
					background-color: #F2F2F2;
					margin: 0 1% 20rpx;
					color: #333333;
					font-size: 26rpx;
					border: 1rpx solid #F2F2F2;
					word-break: break-all;
					box-sizing: border-box;
					position: relative;
					display: flex;
					justify-content: center;
					align-items: center;
				}

				.selecttype {
					background-color: #ffd3d3;
					color: #F44747;
					border: 1rpx solid #F44747;
				}
			}
		}

		.type-btn {
			display: flex;
			justify-content: center;
			padding-top: 30rpx;

			// position: absolute;
			//     width: 90%;
			// 	margin: 0 auto;
			.cancel {
				border-radius: 10rpx;
				padding: 15rpx 70rpx;
				margin-right: 25rpx;
			}

			.sure {
				border-radius: 10rpx;
				padding: 15rpx 70rpx;
				margin-left: 25rpx;
			}
		}
	}
</style>
