<template>
	<view class="tranList">
		<nav-bar title="转账记录" title-color="#000" background="#ffffff" @click-left="back" fixed>
			<template v-slot:left>
				<view class="back">
					<image src="/static/components/base-layout/back_black.png" class="leftImg" />
				</view>
			</template>
		</nav-bar>
		<view style="height: 1px; width: 100%; background: #eee;"></view>
		<view class="tab ag-ct" v-if="coin_list.length > 1">
			<view class="item ag-ct" :class="{ 'sel-in': tabIndex == index }" v-for="(item, index) in coin_list"
				:key="index" @click="change(index, item.coin_id)">
				<view class="txt">{{ item.coin_name }}</view>
			</view>
		</view>
		<view class="content">
			<mescroll-uni :fixed="false" :down="downOption" :up="upOption" @up="upCallback" @init="mescrollInit">
				<view class="box">
					<view v-for="(item, index) in items" :key="index" class="list">
						<view class="list-box">
							<view class="up">
								<view>转账至 {{ item.to_username }}</view>
								<view class="mon mainColor uni-bold">{{ parseFloat(item.finish) }}</view>
							</view>
							<view class="down" v-if="item.fee > 0">
								<view class="left">手续费</view>
								<view class="right">{{ parseFloat(item.fee) }}</view>
							</view>
							<view class="down down-a">
								<view class="time left">{{ item.create_time }}</view>
								<!-- <view class="status right">{{'已完成'}}</view> -->
							</view>
						</view>
					</view>
				</view>
			</mescroll-uni>
		</view>
	</view>
</template>

<script>import { getRequest } from '@/utils/net'


import {
	transferList,
	accountConfig
} from "../../api/";
export default {
	data() {
		return {
			items: [],
			Top: (uni.getSystemInfoSync().statusBarHeight + 45) * 2,
			loadMoreText: "加载中...",
			showLoadMore: false,
			max: 0,
			mescroll: null,
			downOption: {
				use: false, // 是否启用下拉刷新; 默认true
			},
			style: {
				content_top: (uni.getSystemInfoSync().statusBarHeight + 45) + 'px'
			},
			// 上拉加载的常用配置
			upOption: {
				use: true, // 是否启用上拉加载; 默认true
				auto: true, // 是否在初始化完毕之后自动执行上拉加载的回调; 默认true
				page: {
					num: 0, // 当前页码,默认0,回调之前会加1,即callback(page)会从1开始
					size: 30 // 每页数据的数量,默认10
				},
				noMoreSize: 1, // 配置列表的总数量要大于等于5条才显示'-- END --'的提示
				empty: {
					use: true,
					icon: "",
					tip: "暂无数据~"
				}
			},
			imgUrlList: [], //存放股权证书(正本和副本)
			coin_id: 1,

			coin_list: [],
			tabIndex: 0,
		}
	},
	onLoad(option) {
		if (option.coin_id) {
			this.coin_id = option.coin_id;
		}
		this.getStatus();
	},
	onShow: function () {

	},

	methods: {
		change(value, id) {
			this.coin_id = id;
			this.tabIndex = value;
			if (this.mescroll) {
				this.items = []; //清空
				this.mescroll.resetUpScroll();
			}
		},

		// 获取配置
		getStatus() {
			getRequest(accountConfig, {
				type: 2,
				coin_id: 0
			}).then(res => {
				if (res.data.code == 0 && res.data.data.transfer && res.data.data.transfer.list && res.data.data.transfer.list.length > 0) {
					let tab_list = res.data.data.transfer.list || [];
					this.coin_list = tab_list;

					//设置上一个页面传过来的币种
					const index = tab_list.findIndex(item => item.coin_id == this.coin_id);
					if (index !== -1) {
						this.tabIndex = index;
					} else {
						// 处理未找到的情况
						this.tabIndex = 0;
					}
				}
			})
		},
		mescrollInit(mescroll) {
			this.mescroll = mescroll;
		},
		back() {
			uni.navigateBack({
				delta: 1 // 明确指定返回上一页
			});
		},
		/**
		 * 格式化钱包地址
		 * @param {string} value 目标地址
		 * @returns {String<*>}
		 * */
		getNewString(value) {
			let str = String(value)
			str = str.length > 8 ? str.substring(0, 4) + "..." + str.substr(-4) : str
			return str
		},
		upCallback(page) {
			this.reData(page)
		},
		reData(page) {
			getRequest(transferList, {
				page: page.num,
				limit: page.size,
				coin_id: this.coin_id
			}).then(res => {
				if (res.data.code == 0) {
					let arr = res.data.data || []

					// if(this.coin_id == 9){ arr=res.data.items.filter((item)=>{return item.type==9;}) }
					if (page.num === 1) this.items = [];
					this.items = this.items.concat(arr);
					setTimeout(() => {
						this.$nextTick(() => {
							this.mescroll.endSuccess(arr.length)
						})
					}, 500)
				} else {
					uni.showToast({
						title: res.data.msg,
						icon: 'none',
					})
				}

			})
		},
	}
}
</script>

<style lang="less" scoped>
.left {
	margin: 0 auto;
	margin-left: 0;
}

.right {
	margin: 0 auto;
	margin-right: 0;
}

.tranList {
	height: 100%;
	overflow-y: hidden;
	display: flex;
	flex-direction: column;
}

.content {
	overflow-y: auto;
	flex: 5;
}

.exchangelist {
	width: 100%;
}

.exchange_type {
	display: flex;
	align-items: center;
	overflow: auto;
	width: 100%;

	.scroll-view_H {
		// background-color: #fff;
		padding: 20rpx;
		width: auto;

		.exchange_tab {
			width: max-content;
			width: -webkit-max-content; // 兼容
			width: -moz-max-content; // 兼容
			height: 40rpx;
			line-height: 40rpx;
			padding: 10rpx 30rpx;
			border-radius: 40rpx;
			background: #fff;
			text-align: center;
			margin-right: 18rpx;
			display: inline-block;
			vertical-align: -webkit-baseline-middle;
			color: #333333;
		}

		.tit_hover {
			// border:1rpx solid #ff6251;
			color: #fff;
			background-color: #C85BD7;
		}
	}

}

.left {
	margin: 0 auto;
	margin-left: 0;
}

.right {
	margin: 0 auto;
	margin-right: 0;
}

.box {
	margin: 0 0 0 0;

	.list {
		background-color: #fff;
		padding: 0 20rpx;

		.list-box {
			border-bottom: 1px solid #f0f0f0;
			padding: 0 10rpx;

			.up {
				padding-top: 20rpx;
				display: flex;
				justify-content: space-between;

				.mon {
					font-size: 32rpx;
				}
			}

			.down {
				color: #8f9498;
				position: relative;
				display: flex;

				.time {
					font-size: 28rpx;
				}

				.status {
					color: red;
				}
			}
		}

		.order {
			display: flex;
			padding: 30rpx 0;

			.left-content {
				width: 50%;
				margin: 0 auto;
				text-align: left;
				color: #808080;
			}

			.right-content {
				width: 50%;
				margin: 0 auto;
				text-align: right;
				color: #3c84f0;

				.icon {
					display: inline-block;
					margin-left: 15rpx;
					width: 17rpx;
					height: 32rpx;
					transform: translateY(5rpx);
				}

				image {
					width: 100%;
					height: 100%;
				}
			}
		}

		.btn-ground {
			display: flex;
			justify-content: space-round;

			.see-txt {
				width: 50%;
				margin: 20rpx 0 20rpx 0;
				text-align: center;
			}

			.line-txt {
				color: #eaeaea;
			}

			.down-txt {
				width: 50%;
				margin: 20rpx 0 20rpx 0;
				text-align: center;
				color: #25a2f2;
			}
		}
	}
}

.tab {
	box-sizing: border-box;
	margin: 40rpx auto;
	border-radius: 50rpx;
	justify-content: center;

	.item {
		background-color: #ffffff;
		border: 1px solid #7F170F;

		width: 200rpx;
		height: 78rpx;
		line-height: 78rpx;
		text-align: center;
		justify-content: center;

		.txt {
			color: #333;
			font-size: 30rpx;
			position: relative;
			z-index: 8;
			line-height: 80rpx;
		}

	}

	.item:first-child {
		border-radius: 50rpx 0 0 50rpx !important;
	}

	.item:last-child {
		border-radius: 0 50rpx 50rpx 0 !important;
	}

	.sel-in {
		background-color: #7F170F;

		.txt {
			color: #fff;
			font-weight: bold;
		}
	}
}
</style>
