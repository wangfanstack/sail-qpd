<template>
	<base-layout title="我的包裹" :showLeft="true" @click-left="back">
		<view class="box" v-for="(itm, ind) in list" :key="ind" @click="go(itm, ind)">
			<view class="top">
				<view class="left">
					<view class="minbox">
						<image class="img" src="/static/img/bgimg.png" />
					</view>
					<view class="tit">包裹{{ parseFloat(ind) + 1 }}（{{ itm.quantity }}件商品）</view>
					<text class="txt" v-if="itm.status == 3">{{ itm.express_name == "自提" ? "已自提" : "已签收" }}</text>
				</view>

				<view class="right">
					<view class="txt">查看详情</view>
					<text class="arrow-a"></text>
				</view>
			</view>
			<view class="bottom">
				<view class="txt">快递：{{ itm.express_name || "无" }}</view>
				<view class="txt">最新进度：{{ itm.info != null && itm.info.Traces[0].AcceptStation ?
					itm.info.Traces[0].AcceptStation : "无"}}</view>
			</view>
			<!--			<view class="b_box" v-if="itm.status != 3">-->
			<!--				<view class="btn" @click.stop="submit(itm)">确认收货</view>-->
			<!--			</view>-->
		</view>

		<view class="popbg" v-if="popShow">
			<view class="tipPop">
				<view class="tit">温馨提示</view>
				<view class="txt">是否确认收货</view>
				<view class="btnBox">
					<view class="btn" @click="operates(0)">取消</view>
					<view class="bline"></view>
					<view class="btn" style="color: #007AFF;" @click="operates(1)">确认</view>
				</view>
			</view>
		</view>
	</base-layout>
</template>

<script>import { getRequest, postRequest } from '@/utils/net'


import {
	mallExpressList,
	orderConfirm,
} from "../../api/";

export default {
	data() {
		return {
			list: [],
			popShow: false,
			id: "",
			ship_status: 0,
			order_id: "",
		}
	},

	onLoad(e) {
		this.order_sn = e.order_sn;
		this.order_id = e.order_id;
		this.type = e.type;
		this.ship_status = e.ship_status;
	},

	onShow() {
		this.getInfo();
	},

	methods: {
		getInfo() {
			const param = {
				order_sn: this.order_sn,
				type: this.type,
			}
			getRequest(mallExpressList, param).then(({ data: { code, data, msg } }) => {
				if (code == 0) {
					this.list = data.express;
				} else {
					uni.showToast({
						title: msg,
						icon: "none",
					})
				}
			})
		},

		submit(e) {
			this.popShow = true;
			this.id = e.id;
		},

		operates(type) {
			if (type == 0) return this.popShow = false;

			const param = {
				order_id: this.order_id,
				id: this.id,
				ship_status: this.ship_status,
			};
			postRequest(orderConfirm, param).then(({ data: { code, msg } }) => {
				if (code === 0) {
					uni.showToast({ title: "收货成功" })
					this.popShow = false;
					// setTimeout(() => {
					// 	uni.redirectTo({
					// 		url: "/pages/order/order?type=4"
					// 	})
					// }, 500)
					this.getInfo();
				} else {
					uni.showToast({
						title: msg,
						icon: "none",
					});
				}
			});
		},

		go(e, ind) {
			uni.navigateTo({
				url: "/pages/logistics/details?order_sn=" + this.order_sn + "&type=0" + "&ind=" + ind,
			})
		},

		back() {
			uni.navigateBack();
		},
	}
}
</script>

<style lang="less">
.box {
	margin: 30rpx 0 0 0;
	background-color: #fff;

	.top {
		padding: 20rpx 20rpx;
		display: flex;
		justify-content: space-between;
		align-items: center;
		border-bottom: 2rpx solid #f1f1f1;

		.left {
			display: flex;
			align-items: center;

			.minbox {
				width: 48rpx;
				height: 48rpx;

				.img {
					width: 48rpx;
					height: 48rpx;
				}
			}

			.tit {
				margin: 0 0 0 10rpx;
				font-size: 26rpx;
			}

			.txt {
				padding: 0 14rpx;
				border: 2rpx solid #F3512F;
				border-radius: 8rpx;
				color: #F3512F;
				font-size: 24rpx;
				transform: scale(.9);
			}
		}

		.right {
			display: flex;
			align-items: center;

			.txt {
				color: #999999;
				font-size: 24rpx;
			}
		}
	}

	.bottom {
		padding: 20rpx 20rpx;

		.txt {
			font-size: 26rpx;
			overflow: hidden;
			text-overflow: ellipsis;
			white-space: nowrap;
		}
	}

	.b_box {
		padding: 20rpx 20rpx;
		border-top: 2rpx solid #f1f1f1;
		display: flex;
		justify-content: flex-end;

		.btn {
			width: 6em;
			margin: 0 0 0 20rpx;
			border: 2rpx solid #EB2626;
			color: #EB2626;
			border-radius: 6rpx;
			text-align: center;
		}
	}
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
