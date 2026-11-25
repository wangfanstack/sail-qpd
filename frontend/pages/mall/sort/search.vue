<template>
	<view class="search">
		<view class="white-bar" :style="{height: white_h}"></view>
		<!--搜索栏-->
		<view class="t-nav flex-row ag-ct">
			<view class="b-icon ag-ct jt-ct" @click="$back">
        <image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</view>
			<view class="search-box flex-1 flex-row ag-ct">
        <image class="nav-icon" src="/static/home/searchb.png"></image>
				<input class="search-input flex-1" v-model="searchKey" type="text" focus placeholder="搜索商品"
					@input="changeSearch" @confirm="search">
			</view>
			<view class="search-btn" @click="search">搜索</view>
		</view>
		<!--历史搜索-->
		<view>
			<view class="history-box sp-bw ag-ct">
				<view class="h-title tx-bold">历史搜索</view>
				<view v-if="sArr.length>0" class="c-btn" @click="clearHistory">清空</view>
			</view>
			<view class="h-item-box flex-row">
				<view class="h-item line-1" v-for="(item, index) in sArr" :key="index" @click="checkKey(item)">
					<text>{{ item }}</text>
				</view>
			</view>
		</view>

	</view>
</template>

<script>
	export default {
		data() {
			return {
				white_h: uni.getSystemInfoSync().statusBarHeight + 'px',
				sArr: [], //搜索历史关键词
				searchKey: '', // 搜索关键词
				lectorList: [], //搜索结果导师列表
				courseList: [], //搜索结果课程列表
			}
		},
		onShow() {
			if (uni.getStorageSync("search_history")) {
				this.sArr = JSON.parse(uni.getStorageSync("search_history"))
			}
		},
		methods: {
			// 点击历史关键词
			checkKey(key) {
				this.searchKey = key;
				uni.redirectTo({
					url: './sub?kw=' + this.searchKey
				})
			},
			// 清除输入
			cancelInput() {
				this.searchKey = '';
			},
			// 输入处理
			changeSearch(e) {
				if (e.detail.value.trim() === '') {

				}
			},
			// 清除历史搜索
			clearHistory() {
				this.sArr = [];
				uni.removeStorageSync("search_history");
			},
			// 搜索
			search() {
				let str = this.searchKey.trim();
				if (str != '') {
					let keyIndex = this.sArr.indexOf(str);
					if (keyIndex < 0) {
						if (this.sArr.length > 9) {
							this.sArr.pop();
						}
						this.sArr.unshift(str);
					} else {
						let oldKye = this.sArr.splice(keyIndex, 1);
						this.sArr.unshift(oldKye[0]);
					}
					uni.setStorageSync("search_history", JSON.stringify(this.sArr));
					uni.redirectTo({
						url: './sub?kw=' + this.searchKey
					})
				} else {
					this.searchKey = '';
				}
			},
		}
	}
</script>

<style lang="less">
	page {
		background-color: #fff;
	}

	.search {
		.line-1 {
			overflow: hidden;
			text-overflow: ellipsis;
			display: -webkit-box;
			-webkit-line-clamp: 1;
			-webkit-box-orient: vertical;
		}

		.h-title {
			font-size: 30rpx;
		}

		.c-btn {
			padding: 4rpx 10rpx;
			color: grey;
		}

		.history-box {
			padding: 40rpx 20rpx 20rpx;
		}

		.h-item-box {
			padding: 0 20rpx;
			flex-wrap: wrap;

			.h-item {
				margin-right: 26rpx;
				margin-bottom: 26rpx;
				padding: 0 40rpx;
				line-height: 50rpx;
				color: #333;
				background-color: #f4f4f4;
				border-radius: 50rpx;
			}
		}

		.white-bar {
			background-color: #fff;
		}

		.search-btn {
			padding: 0 18rpx;
		}

		.search-box {
			margin: 0 10rpx 0 0;
			padding: 0 10rpx;
			height: 34px;
			border-radius: 50px;
			background: #f5f5f5;

			.nav-icon {
        margin: 0 16rpx 0 20rpx ;
        width: 40rpx;
        height: 40rpx;
        display: block;
        opacity: 0.6;
			}

			.cancel-icon {
				margin-left: 5px;
				padding: 5px;
				width: 25px;
				height: 25px;

				image {
					width: 100%;
					height: 100%;
				}
			}
		}

		.search-input {
			height: 30px;
			line-height: 30px;
			font-size: 28rpx;
		}

		.t-nav {
			position: relative;
			background-color: #fff;
      padding: 20rpx 16rpx 20rpx 10rpx;
			.b-icon {
				width: 60rpx;
				height: 60rpx;
			}
		}
	}
</style>
