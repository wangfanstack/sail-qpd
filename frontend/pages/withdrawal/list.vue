<template>
	<view class="onlist flex-column">
		<nav-bar title="提现记录" @click-left="back" title-color="#000" background="#ffffff" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>

		<view class="list">
			<mescroll-uni :fixed="false" :up="upOption" :down="downOption" @init="mescrollInit" @up="upCallback">
				<view style="height: 24rpx"></view>
				<view class="item" v-for="(item, index) in list" :key="index">
					<!-- <view class="time">{{ item.create_time }}</view> -->
					<view class="box">
						<view class="col ag-ct sp-bw bo-bm" style="padding: 10rpx 0;border-bottom: 1rpx solid #ccc;">
							<view class="bold">
								{{ bankTypeName(item.type) }}：{{ dostr(item.bank_card) }}
							</view>
							<!-- 用户侧四态：处理中 / 已到账 / 已退回 / 等待审核（旧人工单） -->
							<view class="status" :style="{ color: st(item).color }">{{ st(item).text }}</view>
						</view>
						<view class="col ag-ct sp-bw">
							<view class="txt">申请提现时间</view>
							<view class="num">{{ item.post_time }} </view>
						</view>
						<view class="col ag-ct sp-bw">
							<view class="txt">提现金额</view>
							<view class="num col-a">￥{{ parseFloat(item.amount) }}</view>
						</view>
						<view class="col ag-ct sp-bw" v-if="item.fee > 0">
							<view class="txt">手续费</view>
							<view class="num">￥{{ parseFloat(item.fee) }} </view>
						</view>
						<view class="col ag-ct sp-bw">
							<view class="txt">{{ st(item).key === 'arrived' ? '实际到账' : '预计获得' }}</view>
							<view class="num col-b">￥{{ parseFloat(item.finish) }} </view>
						</view>
						<view class="col ag-ct sp-bw" v-if="st(item).key === 'returned' && (item.remit_msg || item.about)">
							<view class="num resion">退回原因：{{ item.remit_msg || item.about }}</view>
						</view>
					</view>

				</view>
			</mescroll-uni>
		</view>
	</view>
</template>

<script>import { getRequest } from '@/utils/net'
	import { withdrawStatus, payTypeName } from '@/utils/withdrawStatus'

	import {
		withList
	} from "../../api/";
	export default {
		name: "index",
		data() {
			return {
				type: 0,
				list: [], //数据
				mescroll: null, //mescroll实例对象
				downOption: {
					use: false // 是否启用下拉刷新; 默认true
				},
				upOption: {
					textLoading: "加载中...",
					textNoMore: " 到底啦～ ",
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
						tip: "暂无数据~" // 提示
					}
				},
				first: false, //是否首次刷新
				coin_type: null,
			};
		},
		onLoad(e) {
			this.coin_type = e.coin_type
			this.first = true;
			if (this.mescroll) {
				this.list = []; //清空
				this.mescroll.resetUpScroll();
			}
		},
		onShow() {
			if (!this.first) {
				this.reData({
					num: 1,
					size: (parseInt(this.list.length / this.upOption.page.size) + (this.list.length % this.upOption
						.page.size == 0 ? 0 : 1)) * this.upOption.page.size
				});
			}
			this.first = false;
		},
		methods: {
			switchs(e) {
				this.type = e
				if (this.mescroll) {
					this.list = []; //清空
					this.mescroll.resetUpScroll();
				}
			},
			//初始化
			mescrollInit(mescroll) {
				this.mescroll = mescroll;
			},
			upCallback(page) {
				this.reData(page, 1);
			},
			reData(page, type) {
				let params = {
					page: page.num,
					limit: page.size,
				};
				getRequest(withList, params).then((res) => {
					if (res.data.code == 0) {
						let arr = res.data.data || [];
						//判断对象是否为空es6语法
						if (Object.keys(arr).length < 1) {
							arr = [];
						}
						if (page.num === 1) this.list = [];
						//将获取到的新数据赋值 链接到原来数组上
						this.list = this.list.concat(arr);
						if (type == 1) {
							setTimeout(() => {
								this.$nextTick(() => {
									this.mescroll.endSuccess(arr.length);
								});
							}, 500);
						}
					} else {
						this.$nextTick(() => {
							this.mescroll.endErr();
						});
						uni.showToast({
							title: res.data.msg,
							icon: "none"
						});
					}
				});
			},
			// 状态展示统一走 utils/withdrawStatus，禁止各页自写三元表达式
			st(item) {
				return withdrawStatus(item);
			},
			bankTypeName(type) {
				return payTypeName(type);
			},
			dostr(str) {
				str = String(str || '');
				// 后端已下发掩码（含 *）时原样展示，避免二次打码变成 ********8888
				if (str.indexOf('*') > -1) return str;
				if (str.length > 12) {
					str = str.substr(0, 4) + "****" + str.substr(-4);
				}
				return str;
			},
			back() {
				uni.navigateBack();
			}
		}
	};
</script>

<style scoped lang="less">
	.onlist {
		height: 100vh;

		.switch {
			display: flex;
			background-color: #fff;
			align-items: center;
			justify-content: space-evenly;
			border-top: 2rpx solid #eee;

			.fund,
			.certificate {
				border-bottom: solid 7rpx #fff;
				font-size: 33rpx;
				font-weight: 400;
				color: #333333;
				padding: 10rpx 0;
			}

			.check {
				font-size: 33rpx;
				font-weight: 500;
				color: #7F170F;
				border-bottom: solid 7rpx #7F170F;
				border-radius: 3rpx;
			}

		}

		.list {
			height: 20%;
			flex: 1;
			box-sizing: border-box;
			padding: 0rpx 20rpx;

			.item {
				.time {
					color: #222222;
					text-align: center;
				}

				.box {
					background: #fff;
					box-sizing: border-box;
					padding: 20rpx 30rpx;
					margin-bottom: 20rpx;
					border-radius: 20rpx;
				}



				.col {
					view {
						font-size: 26rpx;
						color: #222222;
						padding-top: 8rpx;
					}

					.bold {
						font-size: 30rpx;
						font-weight: bold;
					}

					.status {
						font-weight: 400;
						font-size: 26rpx;
					}

					.resion {
						color: #7F170F;
						font-weight: 500;
					}

					.num {
						color: #999;
						font-size: 26rpx;

						text {
							font-size: 26rpx;
							color: #999;
							padding-left: 10rpx;
						}
					}

					.col-a {
						color: #FD4A4C;
					}

					.col-b {
						color: #FD4A4C;
						font-size: 30rpx;

					}
				}
			}
		}
	}
</style>
