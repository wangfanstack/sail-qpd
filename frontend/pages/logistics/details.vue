<template>
	<base-layout title="物流详情" :showLeft="true" @click-left="back">

		<view class="minbox">
			<view class="txt">订单编号：{{ order_sn }}</view>
			<view v-if="express.express_name != '自提'">
				<view class="txt">
					物流状态：
					{{
						express.status == 0 ? "暂无物流信息" :
							express.status == 1 ? "已发货" :
								express.status == 2 ? "在途中" :
									express.status == 3 ? "已签收" :
										express.status == 4 ? "问题件" :
											express.status
					}}
				</view>
				<view class="txt" @click="copy(express.courier_number)">
					{{ express.express_name }}：{{ express.courier_number }}
					<image class="img" src="/static/image/copy1.png" mode=""></image>
				</view>
			</view>
			<view v-else>
				<view class="txt">
					状态：已自提
				</view>
				<view class="txt" v-if="express.express_number != ''">
					提货人：{{ express.express_number }}
				</view>
				<view class="txt">
					自提时间：{{ express.time }}
				</view>
			</view>
		</view>

		<view class="header">
			<view class="box" v-for="(itm, index) in goods_list" :key="index">
				<view class="left"
					:style="{ backgroundImage: 'url(' + ((itm.goods_image.url) || '/static/img/start0.png') + ')' }">
					<view class="txt">共{{ itm.ship_quantities }}件商品</view>
				</view>

				<view style="margin: 0 0 0 20rpx;width: 70%;">
					<view style="font-weight: 700;">{{ itm.goods_name }}</view>
					<view style="color: #9E9E9E;font-size: 24rpx;"
						v-if="itm.key_name != '基础模型:基础值' && itm.key_name != '基础模型,基础值' && itm.key_name != '基础规格:基础值' && itm.key_name != '基础规格,基础值'">
						{{ itm.key_name }}</view>
				</view>
			</view>
		</view>

		<view class="body" :style="infos.length < 7 || infos == 1 ? 'height: 75%' : ''"
			v-if="express.express_name != '自提'">
			<view class="tit">
				<view>物流跟踪</view>
				<view style="color: #3e86e1;" @click="submit" v-if="express.status != 3">更新物流信息</view>
			</view>

			<view class="box">
				<view class="" v-if="infos.length == 0">暂无物流信息</view>

				<view class="itm" :style="{ borderLeft: ind == 0 ? '4rpx solid #1677FF' : '' }"
					v-for="(itm, ind) in infos" :key="ind">
					<view class="part" style="left: -22rpx;" v-if="ind == 0">
						<view class="left" style="width: 2.5em;">
							<image class="img" src="/static/img/gou.png" />
						</view>
						<view class="right" style="">
							<view class="tit" style="padding: 0;color: #1677FF;font-size: 34rpx;">
								{{ itm.AcceptStation || "暂无物流信息" }}</view>
							<view class="txt">{{ itm.AcceptTime }}</view>
						</view>
					</view>

					<view class="part" v-if="ind != 0">
						<view class="left" style="top: -40rpx;left: -10rpx;">
							<view class="dot"></view>
						</view>
						<view class="right" style="">
							<view class="tit" style="padding: 0;">{{ itm.AcceptStation }}</view>
							<view class="txt">{{ itm.AcceptTime }}</view>
						</view>
					</view>
				</view>
			</view>
		</view>
	</base-layout>
</template>

<script>
import { mallExpressList, expressSync, } from "../../api/";
import { getRequest, postRequest } from '@/utils/net'

export default {
	data() {
		return {
			express: [],
			goods_list: {},
			order_sn: "",
			type: "",
			infos: [],
			ind: 0,
			quantity: 0,
		}
	},

	onLoad(e) {
		this.order_sn = e.order_sn;
		this.type = e.type;
		this.ind = e.ind || 0;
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
					this.goods_list = data.express[this.ind].goods_list;
					this.express = data.express[this.ind];
					data.express[this.ind].info != null && data.express[this.ind].info != "" ? this.infos = this.express.info.Traces : 1;
				} else {
					uni.showToast({
						title: msg,
						icon: "none",
					})
				}
			})
		},

		submit() {
			return uni.showToast({
				title: this.$t("暂未开放"),
				icon: "none"
			})
			const param = {
				order_sn: this.order_sn,
				id: this.express.id,
			}
			postRequest(expressSync, param).then(({ data: { code, data, msg } }) => {
				if (code == 0) {
					uni.showToast({ title: "更新成功" });
					setTimeout(() => {
						this.getInfo();
					}, 500)
				} else {
					uni.showToast({
						title: msg,
						icon: "none",
					})
				}
			})
		},

		copy(e) {
			uni.setClipboardData({
				data: e,
				success: function () {
					uni.showToast({ title: '复制成功', icon: "none", });
				},
				fail: function () {
					uni.showToast({
						title: '复制失败',
						icon: "none",
					});
				}
			});
		},

		back() {
			uni.navigateBack();
		},
	}
}
</script>

<style lang="less">
.header {
	margin: 20rpx 0 0 0;
	padding: 0 30rpx 30rpx;
	background-color: #fff;

	// .tit{
	// 	padding: 10rpx 0;
	// 	font-size: 24rpx;
	// }
	.box {
		padding: 20rpx 0;
		display: flex;
		align-items: stretch;

		.left {
			width: 160rpx;
			height: 160rpx;
			background-repeat: no-repeat;
			background-size: 100% 100%;
			border-radius: 20rpx;
			position: relative;

			.txt {
				background-color: rgba(55, 55, 55, 0.4);
				border-bottom-left-radius: 20rpx;
				border-bottom-right-radius: 20rpx;
				text-align: center;
				color: #fff;
				font-size: 24rpx;
				position: absolute;
				bottom: 0;
				left: 0;
				right: 0;
			}
		}
	}
}

.minbox {
	margin: 20rpx 0 0 0;
	padding: 20rpx 20rpx;
	flex: 1;
	display: flex;
	flex-direction: column;
	// justify-content: space-between;
	background-color: #fff;

	.txt {
		display: flex;
		align-items: center;
		color: #333;
		font-size: 26rpx;

		.img {
			width: 24rpx;
			height: 24rpx;
			margin-left: 8rpx;
			filter: brightness(0) opacity(0.5); // 灰色 #999
		}
	}
}

.body {
	// height: 100%;
	margin: 20rpx 0 0 0;
	padding: 0 30rpx;
	background-color: #fff;

	.tit {
		padding: 20rpx 0;
		display: flex;
		justify-content: space-between;
		align-items: center;
		color: #333;
	}

	.box {
		margin: 30rpx 0 0 0;
		padding: 0 0 0 30rpx;

		.itm {
			border-left: 4rpx solid #E5E5E5;
			display: flex;
			align-items: flex-start;

			// position: relative;
			.part {
				padding: 20rpx 0;
				position: relative;
				top: -22rpx;
				left: -10rpx;
				z-index: 9;
				display: flex;
				align-items: flex-start;

				.left {
					width: 2em;

					.img {
						width: 40rpx;
						height: 40rpx;
						border-radius: 50%;
					}

					.dot {
						width: 16rpx;
						height: 16rpx;
						background-color: #E5E5E5;
						border-radius: 50%;
					}
				}

				.right {
					width: 22em;

					// margin: 0 0 0 20rpx;
					.tit {
						color: #333;
						line-height: 1;
					}

					.txt {
						color: #999;
						font-size: 24rpx;
						line-height: 3;
					}
				}
			}
		}
	}
}
</style>
