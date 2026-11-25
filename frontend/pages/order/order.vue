<template>
	<view style="height: 100%">
		<view class="order-wrap">
			<nav-bar title="我的订单" @click-left="back">
				<template v-slot:left>
					<image src="/static/components/base-layout/back_black.png" class="leftImg" />
				</template>
			</nav-bar>
			<view class="header">
				<view :class="curIndex == itm.id ? 'u-red-color' : ''" v-for="(itm, index) in tabs" :key="index"
					@click="tab(itm)">
					{{ itm.tit }}</view>
			</view>
			<view class="box">
				<swiper class="body" :current="curIndex" @change="swiperChange" :duration="show ? '300' : '0'">
					<swiper-item v-for="(itm, ind) in tabs" :key="ind">
						<mescroll-item class="mesItem" v-if="curIndex == itm.id" :i="ind" :index="curIndex"
							:Dates="Dates"></mescroll-item>
					</swiper-item>
				</swiper>
			</view>
		</view>
		<uni-popup ref="task" type="center" :mask-click="true">
			<view class="tipPup">
				<view class="tipPup-top-nl">温馨提示</view>
				<view class="tipPup-center u-text-center">
					<view>{{ opType == 1 ? "是否取消订单" : opType == 2 ? "是否删除订单" : '是否确认收货' }}?</view>
				</view>
				<view class="tipPup-btn">
					<view class="tipPup-btn tipPup-cancel" @tap="operates(0)">取消</view>
					<view class="tipPup-btn tipPup-confirm" @tap="operates(1)">确认</view>
				</view>
			</view>
		</uni-popup>
	</view>

</template>

<script>
import {
	orderCancel,
	orderDel,
	orderConfirm,

} from "../../api";
import MescrollItem from "./mescroll.vue";
import { postRequest } from '@/utils/net'

export default {
	components: {
		MescrollItem
	},

	data() {
		return {
			//订单状态（-1全部，0未付款 1已付款待审核 2已付款待发货 3已发货 4已收货）
			tabs: [
				{ tit: "全部", id: 0 },
				{ tit: "待付款", id: 1 },
				{ tit: "待发货", id: 2 },
				{ tit: "待收货", id: 3 },
				{ tit: "待评价", id: 4 },
			],
			curIndex: 0,
			show: false,
			popShow: false,
			info: {},
			opType: 0,
			Dates: '',
		}
	},
	onShow() {
		setTimeout(() => {
			this.Dates = "" + Date.parse(new Date()) + "";
		}, 1)
	},
	onLoad(e) {
		this.curIndex = parseInt(e.type || 0);

		// 接收子页面的传值
		uni.$on("globleEvent", (e) => {
			if (e.popShow) {
				this.info = e.info;
				this.opType = e.opType;
				this.showPop();
			}
		})
	},

	// onHide(){
	// 	uni.$off('globleEvent'); //停止子页面传值监听
	// },

	onUnload() {
		uni.$off('globleEvent'); //停止子页面传值监听
	},

	onBackPress(options) {
		if (options.from === 'navigateBack') return false;
		this.back();
		return true;
	},

	methods: {
		showPop() {
			this.$refs.task.open();
		},
		closePop() {
			this.$refs.task.close();
		},
		back() {
			uni.reLaunch({
				url: "/pages/my/my"
			})
		},

		// 轮播菜单
		swiperChange(e) {
			this.curIndex = e.detail.current;
			this.show = true;
		},

		// 切换菜单
		tab(e) {
			this.curIndex = e.id;
			this.show = false;
		},

		operates(e) {
			if (e == 0) return this.closePop();
			if (this.opType == 1) return this.orderOpe(orderCancel);
			if (this.opType == 2) return this.orderOpe(orderDel);
			if (this.opType == 3) return this.orderOpe(orderConfirm);
		},

		orderOpe(api) {
			let param = {
				order_id: this.info.id,
			};
			/*this.opType == 3，确认收货接口传ship_status，删除订单接口不用此参数，传了报错*/
			if (this.opType == 3) {
				param.ship_status = this.info.ship_status;
			}

			postRequest(api, param).then(({ data: { code, data, msg } }) => {
				if (code === 0) {
					uni.showToast({
						title: this.opType == 1 ? msg :
							this.opType == 2 ? "删除成功" :
								this.opType == 3 ? "收货成功" :
									"",
						icon: msg.length > 7 ? "none" : "success"
					})
					this.closePop();
					setTimeout(() => {
						uni.redirectTo({
							url: this.opType == 3 ? "/pages/order/order?type=4" : "/pages/order/order"
						})
					}, 1500)
				} else {
					uni.showToast({
						title: msg,
						icon: "none",
					});
				}
			});
		},
	}
}
</script>

<style lang="less">
.order-wrap {
	display: flex;
	flex-direction: column;
	height: 100%;
	overflow-y: hidden;
}

.box {
	height: 100%;
	overflow-y: auto;
	flex: 5;
}

.header {
	padding: 20rpx 0;
	background-color: #fff;
	display: flex;
	justify-content: space-around;
	align-items: center;
	border-bottom: 1px solid #f5f5f5;
}

.body {
	height: 100%;
}

.popbg {
	background-color: rgba(0, 0, 0, .4);
	position: fixed;
	top: 0;
	bottom: 0;
	left: 0;
	right: 0;
	z-index: 999;

	.tipPop {
		width: 70%;
		background-color: #fff;
		border-radius: 20rpx;
		position: fixed;
		top: 40%;
		left: 15%;

		.tit {
			padding: 20rpx 0;
			text-align: center;
			font-size: 36rpx;
			font-weight: 700;
		}

		.txt {
			padding: 20rpx 0;
			border-bottom: 2rpx solid #f1f1f1;
			text-align: center;
		}

		.btnBox {
			padding: 20rpx 0;
			display: flex;
			justify-content: space-between;
			align-items: center;

			.btn {
				width: 50%;
				text-align: center;
			}

			.bline {
				height: 40rpx;
				border-left: 2rpx solid #f1f1f1;
			}
		}
	}
}
</style>
