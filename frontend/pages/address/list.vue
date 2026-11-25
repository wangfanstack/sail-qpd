<template>
	<view class="container">
		<nav-bar title="地址列表" @click-left="$back">
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>
		<mescroll-uni :type="mescrollType" :top="style.top+'px'" :down="downOption" :up="upOption" :bottom="style.bottom+'px'">
			<view style="padding-top: 20rpx">
				<view class="address-item" @click="goPage(item.id)" v-for="(item, index) in items" :key="index">
					<view class="address-item_info">
						<view class="address-item_info-mobile">
							<text>{{item.shipping_name}}</text>
							<text>{{item.shipping_tel}}</text>
							<text class="address-item_info-default defaultBtn" v-if="item.is_default == 1">默认</text>
						</view>
						<view class="address-item_info-address">
							{{item.area_name}}{{item.shipping_address}}{{item.shipping_house}}
						</view>
					</view>

					<view class="address-item_update flex-right">
						<image src="/static/img/address_list_update.png"></image>
					</view>
				</view>
				<view style="height: 200rpx;"></view>
			</view>
			<view class="bottom-gap"></view>
		</mescroll-uni>
		<view @click="goAdd('./add')" class="address-add-btn defaultBtn">添加新地址</view>
	</view>
</template>

<script>
	import addressController from "../../controller/addressController.js"
	export default {
		data() {
			return {
				items: [],
				// 上拉加载的常用配置
				mescroll: null, //mescroll实例对象
				mescrollType: 'rpx',
				downOption: {
					use: false // 是否启用下拉刷新; 默认true
				},
				upOption: {
					use: false // 是否启用上拉加载; 默认true
				},
				style: {
					top: uni.getSystemInfoSync().statusBarHeight + 44, //uni.getSystemInfoSync().statusBarHeight
					bottom: 48
				}
			}
		},
		onShow() {
			this.getAddressList()
		},
		methods: {
			async getAddressList() {
				const res = await addressController.getAddressList()
				if (res) {
					this.items = res
				}
			},
			goAdd(url) {
				uni.navigateTo({
					url: url
				})
			},
			goPage(v) {
				v = JSON.stringify(v)
				uni.navigateTo({
					url: './update?id=' + v
				})
			}
		}
	}
</script>

<style scoped lang="less">

	.bottom-gap {
		height: 0;
		height: constant(safe-area-inset-bottom);
		height: env(safe-area-inset-bottom);
	}

	.leftBack {
		width: 20rpx;
		height: 30rpx;
	}

	.container {
		position: fixed;
		top: 0;
		bottom: 0;
		left: 0;
		right: 0;
		background: #F3F5F6;
	}

	.address-add-btn {
		position: fixed;
		height: 96rpx;
		line-height: 96rpx;
		text-align: center;
		bottom: 0;
		bottom: constant(safe-area-inset-bottom);
		bottom: env(safe-area-inset-bottom);
		left: 0;
		right: 0;
		z-index: 999;
	}

	.address-item {
		display: flex;
		width: 92%;
		margin: 0 auto 10px;
		padding: 0 20rpx 0 32rpx;
		padding-top: 0;
		min-height: 148rpx;
		background: #FFFFFF;
		border-radius: 10px;
		box-sizing: border-box;

		.address-item_info {
			margin: 32rpx 0;

			.address-item_info-mobile {
				text {
					font-size: 30rpx;
					font-weight: 400;
				}
			}

			.address-item_info-default {
				margin-left: 18rpx;
				border-radius: 8px;
				padding: 0 24rpx;
				font-size: 20rpx !important;
				display: inline-block;
				transform: translateY(-5rpx);
			}

			.address-item_info-mobile text:first-child {
				margin-right: 12rpx;
			}

			.address-item_info-address {
				font-size: 26rpx;
        color: #999999;
			}
		}

		.address-item_update {
			align-items: center;
			display: flex;

			image {
				width: 32rpx;
				height: 32rpx;
			}
		}
	}
</style>
