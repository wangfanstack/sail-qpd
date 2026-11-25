<template>
	<base-layout title="消息中心" background="#fff" :showLeft="true" @click-left="back" @click-right="allRead">
		<template #right>
			<view>全部已读</view>
		</template>
		<view class="found_wrap">
			<mescroll-uni :down="downOption" :up="upOption" @up="upCallback" @init="mescrollInit" :top="Top">
				<view class="list-cell flex-row ag-ct" v-for="(item, index) in items" :key="index"
					@click="godetails(item)">
					<view class="cell-img">
						<image class="cimg" :src="item.title_img.url ? item.title_img.url : '/static/icon/message.png'"
							mode=""></image>
						<view v-if="item.is_read == 0" class="red-dot"></view>
					</view>
					<view class="cell-info">
						<view class="cell-title">
							{{ item.title }}
						</view>
						<view class="cell-time">
							{{ item.create_time }}
						</view>
					</view>
				</view>
			</mescroll-uni>
		</view>
	</base-layout>
</template>

<script>import { getRequest, postRequest } from '@/utils/net'


import {
	articleList,
	setReaded
} from "../../api/";
export default {
	data() {
		return {
			Top: uni.getSystemInfoSync().statusBarHeight + 45 + 'px',
			items: [],
			loadMoreText: "加载中...",
			showLoadMore: false,
			max: 0,
			mescroll: null,
			downOption: {
				use: false, // 是否启用下拉刷新; 默认true
			},
			// 上拉加载的常用配置
			upOption: {
				use: true, // 是否启用上拉加载; 默认true
				auto: true, // 是否在初始化完毕之后自动执行上拉加载的回调; 默认true
				page: {
					num: 0, // 当前页码,默认0,回调之前会加1,即callback(page)会从1开始
					size: 10 // 每页数据的数量,默认10
				},
				noMoreSize: 1, // 配置列表的总数量要大于等于5条才显示'-- END --'的提示
				empty: {
					use: true,
					icon: "",
					tip: "暂无数据~"
				}
			},
			id: 0,
			num: 0, //未读数
			page_type: null, //从哪个页面过了  1是从我的页面
		}
	},
	onLoad(e) {
		if (e.num > 0) {
			this.num = e.num;
		}
	},
	onShow() {
		if (this.mescroll) {
			this.list = []; //清空
			this.mescroll.resetUpScroll();
		}
	},

	methods: {
		//全部已读
		allRead() {
			if (this.num > 0) { //未读数大于0才调起全部已读接口
				postRequest(setReaded).then(res => {
					if (res.data.code == 0) {
						if (this.mescroll) {
							this.items = []; //清空
							this.mescroll.resetUpScroll();
						}
					} else {
						uni.showToast({
							title: res.data.msg,
							icon: "none"
						});
					}
				})
			}
		},

		mescrollInit(mescroll) {
			this.mescroll = mescroll;
		},
		godetails(item) {
			uni.navigateTo({
				url: '/pages/message/details?type_id=' + item.id,
			});
		},
		//加载更多
		upCallback(page) {
			const param = {
				page: page.num,
				limit: page.size,
				lang: "zh-cn",
				type_id: 9
			};
			getRequest(articleList, param).then(res => {
				if (res.data.code == 0) {
					let arr = [];
					if (res.data.data.list.length > 0) arr = res.data.data.list;
					if (page.num == 1) this.items = [];
					this.items = this.items.concat(arr);
					setTimeout(() => {
						this.$nextTick(() => {
							this.mescroll.endSuccess(arr.length)
						})
					}, 500)
				} else {
					this.Toastshow(res.data.msg)
				}
			});
		},

		getLocalTime(now) {
			if (now) {
				now = new Date(now);
				const year = now.getFullYear();
				const month = now.getMonth() + 1 > 9 ? now.getMonth() + 1 : "0" + (now.getMonth() + 1);
				const date = now.getDate() > 9 ? now.getDate() : "0" + now.getDate();
				const hour = now.getHours() == 0 ? "00" : now.getHours() > 9 ? now.getHours() : "0" + now.getHours();
				const minute = now.getMinutes() == 0 ? "00" : now.getMinutes() > 9 ? now.getMinutes() : "0" + now
					.getMinutes();
				const second = now.getSeconds() == 0 ? "00" : now.getSeconds() > 9 ? now.getSeconds() : "0" + now
					.getSeconds();
				return year + "." + month + "." + date + " " + hour + ":" + minute + ":" + second;
			}
		},
		back() {
			uni.navigateBack({})


		},
		NowData(now) {
			now = new Date(now * 1000);
			const year = now.getFullYear();
			const month = now.getMonth() + 1;
			const day = now.getDate();
			const time = year + "-" + month + "-" + day; //组合时间

			const dates = new Date(); //创建时间对象
			const years = dates.getFullYear(); //获取年
			const months = dates.getMonth() + 1; //获取月
			const days = dates.getDate(); //获取当日
			const times = years + "-" + months + "-" + days; //组合时间
			return time == times;
		}
	},
}
</script>

<style lang="less">
.found_wrap {
	padding: 40rpx 30rpx;

	.list-cell {

		display: flex;
		justify-content: space-between;
		margin-bottom: 18rpx;
		width: 100%;
		margin: 0 auto;
		border-bottom: 1px solid #efefef;
		padding: 10px 0;
		background-color: #ffffff;
	}

	.cell-img {
		padding-left: 20rpx;
		width: 144rpx;
		height: 144rpx;
		position: relative;

		.red-dot::after {
			content: '';
			display: block;
			position: absolute;
			right: 0;
			top: 0;
			width: 20rpx;
			height: 20rpx;
			border-radius: 50%;
			border: 1px solid #fff;
			background: #eb4555;
		}
	}

	.cimg {
		width: 144rpx;
		height: 144rpx;
		border-radius: 10rpx;
	}

	.cell-info {
		padding: 0 20rpx;
		position: relative;
		height: 144rpx;
		flex: 1;
	}

	.cell-title {
		display: -webkit-box;
		-webkit-line-clamp: 2;
		-webkit-box-orient: vertical;
		overflow: hidden;
		text-overflow: ellipsis;
		padding: 10rpx 0 0;
		line-height: 1.2;
		color: #333333;
		font-size: 16px;

	}

	.cell-time {
		position: absolute;
		bottom: 0;
		color: #999999;
	}
}
</style>
