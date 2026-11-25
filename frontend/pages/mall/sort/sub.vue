<template>
	<view class="sub-page">
		<!--搜索栏-->
		<view v-if="showSearch" class="search">
			<view class="white-bar" :style="{height: white_h}"></view>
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
					<view class="h-item line-1" v-for="(item, index) in sArr" :key="index">
						<text @click="checkKey(item)">{{ item }}</text>
					</view>
				</view>
			</view>
		</view>
		<view class="head-pick-panel">
			<!--搜索-->
			<view class="white-bar" :style="{height: white_h}"></view>
			<view class="search-box flex-row ag-ct">
        <view class="b-icon ag-ct jt-ct" @click="$back">
          <image src="/static/components/base-layout/back_black.png" class="leftImg" />
        </view>
				<view class="s-input flex-1 flex-row ag-ct" @click="show_search(true)">
					<view class="s-icon cover-img" style="background-image: url(/static/home/search.png)"></view>
					<view class="lh-1 ellipsis-one-line" style="color: #333;">{{ keyword || pageTitle }}</view>
				</view>
				<view class="bar-icon show-style-icon right-icon"
					style="background-image: url(/static/icon/shopcar-a.png);" @click="jumpCart">
					<view v-if="cartNum>0" class="car-num">{{ cartNum }}</view>
				</view>
			</view>

			<!--排序【0综合排序 1销量 2价格 3最新发布时间】-->
			<view class="pick-bar flex-row sp-bw">
				<view class="p-item flex-row ag-ct" :class="{'p-in':pickIndex==0}" @click="pick(0)">
					<text>综合</text>
				</view>
				<view class="p-item flex-row ag-ct" :class="{'p-in':pickIndex==1}" @click="pick(1)">
					<text>销量</text>
					<view class="p-box" v-if="pickIndex==1">
						<text  class="yticon up-up " :class="udSale?'up_img_on':'up_img_cl'"></text>
						<text  class="yticon up-down " :class="udSale?'down_img_on':'down_img_cl'"></text>
					</view>

				</view>
				<view class="p-item flex-row ag-ct" :class="{'p-in':pickIndex==2}" @click="pick(2)">
					<text>价格</text>
					<!-- <view v-if="pickIndex==2" class="up-down" :class="{'up-state':udPrice}"></view> -->
					<view class="p-box" v-if="pickIndex==2">
						<text  class="yticon up-up " :class="udPrice?'up_img_on':'up_img_cl'"></text>
						<text  class="yticon up-down " :class="udPrice?'down_img_on':'down_img_cl'"></text>
					</view>
				</view>
				<view class="p-item flex-row ag-ct" :class="{'p-in':pickIndex==3}" @click="pick(3)">
				<text>PV</text>
				<view class="p-box" v-if="pickIndex==3">
					<text  class="yticon up-up " :class="udPv?'up_img_on':'up_img_cl'"></text>
					<text  class="yticon up-down " :class="udPv?'down_img_on':'down_img_cl'"></text>
				</view>
			</view>

			</view>

		</view>
		<!---->
    <view style="flex: 5; overflow-y: auto;">
      <mescroll-uni :fixed="false" :up="upOption" :down="downOption" @init="mescrollInit" @up="upCallback">
        <view class="goods-box">
          <view class="goodslist">
            <template v-for="(item, i) in goods" :key="i">
            	<view v-if="i%2==0" class="goodsitem">
              <view class="selectedLIst" @click="jumpDetail(item.id)">
                <view class="selectedItemImg">
                  <image style="width: 100%; height: 100%; border-radius: 16rpx 16rpx 0 0;"
                    mode="aspectFill" :src="$goodsImgMt(item.image)" />
                </view>
                <view class="infobox">
                  <view class="title">{{item.name}}</view>
                  <view class="tags-row">
                    <view class="pv-tag-main" v-if="parseFloat(item.pv) > 0">PV {{item.pv}}</view>
                    <view class="sold-tag" v-if="item.sale > 0">已售：{{item.sale}}</view>
                  </view>
                  <view class="money">
                    <view class="current-price">
                      <text class="symbol">￥</text>
                      <text class="integer">{{formatPriceInt(item.price)}}</text>
                      <text class="decimal">{{formatPriceDec(item.price)}}</text>
                      <text class="original-price" v-if="parseFloat(item.market_price) > parseFloat(item.price)">￥{{item.market_price}}</text>
                    </view>
                    <view class="cart-icon" @click.stop="addCart(item)">
                      <image src="/static/home/design/mr8okn9c-nrt3j53.svg" mode="aspectFit" />
                    </view>
                  </view>
                </view>
              </view>
            </view>
            </template>
          </view>
          <view class="goodslist">
            <template v-for="(item, i) in goods" :key="i">
            	<view v-if="i%2!=0" class="goodsitem">
              <view class="selectedLIst" @click="jumpDetail(item.id)">
                <view class="selectedItemImg">
                  <image style="width: 100%; height: 100%; border-radius: 16rpx 16rpx 0 0;"
                    mode="aspectFill" :src="$goodsImgMt(item.image)" />
                </view>
                <view class="infobox">
                  <view class="title">{{item.name}}</view>
                  <view class="tags-row">
                    <view class="pv-tag-main" v-if="parseFloat(item.pv) > 0">PV {{item.pv}}</view>
                    <view class="sold-tag" v-if="item.sale > 0">已售：{{item.sale}}</view>
                  </view>
                  <view class="money">
                    <view class="current-price">
                      <text class="symbol">￥</text>
                      <text class="integer">{{formatPriceInt(item.price)}}</text>
                      <text class="decimal">{{formatPriceDec(item.price)}}</text>
                      <text class="original-price" v-if="parseFloat(item.market_price) > parseFloat(item.price)">￥{{item.market_price}}</text>
                    </view>
                    <view class="cart-icon" @click.stop="addCart(item)">
                      <image src="/static/home/design/mr8okn9c-nrt3j53.svg" mode="aspectFit" />
                    </view>
                  </view>
                </view>
              </view>
            </view>
            </template>
          </view>
        </view>
      </mescroll-uni>
    </view>
	</view>
</template>

<script>
	import {
		mallGoodsList,
		mallCartAdd,
		mallGoodsInfo
	} from "../../../api";
	import {
		postRequest,
		getRequest
	} from "../../../utils/net";
	import mallController from "../../../controller/mallController";
import { decimals } from '@/utils/restrictor'

	export default {
		data() {
			return {
				list: [ //排序
					{
						tit: "综合",
						up: false,
						orderByVal: '-1'
					},
					{
						tit: "新品",
						up: false,
						orderByVal: '3'
					},

					{
						tit: "销量",
						up: false,
						orderByVal: '2'
					},
					{
						tit: "价格",
						up: false,
						orderByVal: '1'
					}
				],
				barH: uni.getSystemInfoSync().statusBarHeight + 'px',
				sTop: 157,
				downOption: {
					use: false,
				},
				upOption: {
					textLoading: "加载中...",
					use: true,
					auto: true,
					page: {
						num: 0,
						size: 10,
					},
					noMoreSize: 1,
					empty: {
						use: true,
						icon: "",
						tip: "暂无数据~", // 提示
					}
				},
				pickIndex: 0,
				udAll: false,
				udSale: false,
				udPrice: false,
				is_hot: 0, //
				is_new: 0, //
				is_like: 0, //
				udPv: false,
				columnOn: false,
				goods: [],
				keyword: '',
				canPost: true,
				c_id: '',
				white_h: uni.getSystemInfoSync().statusBarHeight + 'px',
				sArr: [], //搜索历史关键词
				searchKey: '', // 搜索关键词
				lectorList: [], //搜索结果导师列表
				courseList: [], //搜索结果课程列表
				showSearch: false,


				cartNum: 0,
				shop_id: null, //店铺id
				dis_site: null, //展示位置：4=精选爆款 2=新品上市
				type: 0, //商品类型：0普通商品 1虚拟商品
				gift: 0, //是否礼包：1=礼包
				pageTitle: '', //页面标题（精选爆款/新品上市/甄选礼包）
			}
		},
		onLoad(e) {
			this.keyword = '';
			this.c_id = '';
			if (e.kw) {
				this.keyword = e.kw;
			}
			if (e.id) {
				this.c_id = e.id;
			}
			if (e.shop_id) {
				this.shop_id = e.shop_id
			}
			if (e.dis_site) {
				this.dis_site = e.dis_site;
			}
			if (e.gift) {
				this.gift = Number(e.gift);
			}
			if (e.type) {
				const t = Number(e.type);
				//兼容旧入参：type=2 等价于 gift=1
				if (t === 2) {
					this.gift = 1;
					this.type = 0;
				} else {
					this.type = t;
				}
			}
			if (e.title) {
				this.pageTitle = e.title;
			}
			if (e.pickIndex) {
				this.pickIndex = e.pickIndex
				this.pick(e.pickIndex)
				// if(this.pickIndex == 1){
				// 	//热门
				// 	this.is_hot = 1
				// }
				// if(this.pickIndex == 3){
				// 	//新品
				// 	this.is_new =1
				// }

			} else {
				if (this.mescroll) {
					this.goods = [];
					this.mescroll.resetUpScroll();
				}
			}


		},
		onShow() {
			if (uni.getStorageSync("search_history")) {
				this.sArr = JSON.parse(uni.getStorageSync("search_history"))
			}
			if (uni.getStorageSync("token")) {
				this.getCartNum();
			}
		},
		mounted() {
			this.setTop()
		},
		methods: {
			shit(price) {
				price = parseFloat(decimals(price));
				price = price.toString();
				price = price.split(".")
				return price
			},
			// 格式化价格-整数部分
			formatPriceInt(price) {
				let str = String(price || '0');
				let idx = str.indexOf('.');
				return idx >= 0 ? str.substring(0, idx) + '.' : str;
			},
			// 格式化价格-小数部分
			formatPriceDec(price) {
				let str = String(price || '0');
				let idx = str.indexOf('.');
				return idx >= 0 ? str.substring(idx + 1) : '';
			},
			// 加入购物车
			addCart(item) {
				if (!uni.getStorageSync('token')) {
					uni.navigateTo({ url: '/pages/login/login' })
					return;
				}
				if (!item.add_cart) {
					uni.showToast({ title: '该商品暂不支持加入购物车', icon: 'none' })
					return;
				}
				uni.showLoading({ title: '加载中' })
				getRequest(mallGoodsInfo, { id: item.id }).then(res => {
					uni.hideLoading()
					if (res.data.code != 0) {
						uni.showToast({ title: res.data.msg || '获取商品信息失败', icon: 'none' })
						return;
					}
					let g_data = res.data.data || {};
					let specData = g_data.suk_list || { difference: [{ key: null, id: '' }] };
					let diff = specData.difference || [];
					if (!diff.length) {
						uni.showToast({ title: '商品规格信息异常', icon: 'none' })
						return;
					}
					if (diff[0].key) {
						uni.showToast({ title: '该商品有多种规格，请前往详情页选择', icon: 'none' })
						setTimeout(() => {
							uni.navigateTo({ url: '/pages/mall/productDetails?id=' + item.id })
						}, 1000)
						return;
					}
					let params = {
						goods_id: item.id,
						num: 1,
						sku_id: diff[0].id
					}
					postRequest(mallCartAdd, params).then(r => {
						if (r.data.code == 0) {
							uni.showToast({ title: '已加入购物车', icon: 'none' })
							this.getCartNum();
						} else {
							uni.showToast({ title: r.data.msg, icon: 'none' })
						}
					})
				}).catch(() => {
					uni.hideLoading()
				})
			},
			async getCartNum() {
				const num = await mallController.getCartNum()
				if (num) {
					this.cartNum = num
				}
			},
			jumpCart() {
				// 购物车改成二级页面后不能再 switchTab（它已不在 tabBar 列表里），用 navigateTo 压栈，页面内自带返回
				uni.navigateTo({
					url: '/pages/mall/shopCar/shopCar'
				})
			},
			jumpDetail(id, isCart) {
				uni.navigateTo({
					url: '/pages/mall/productDetails?id=' + id + (isCart ? '&type=cart' : '')
				})
			},

			show_search(b) {
				this.showSearch = b;
			},

			setTop() {
				let view = uni.createSelectorQuery().in(this).select(".head-pick-panel");
				view.boundingClientRect(data => {
					this.sTop = data.height;
				}).exec();
			},
			pick(n) {
				if (this.canPost) {
					this.canPost = false;
					setTimeout(() => {
						this.canPost = true;
					}, 300)
					// this.is_hot = 0;
					// this.is_new =0;

					if (this.pickIndex == n) {

						if (n == 0) { //综合
							this.udAll = !this.udAll;
						}
						if (n == 1) { //销量
							this.udSale = !this.udSale;
						}
						if (n == 2) { //价格
							this.udPrice = !this.udPrice;
						}
						if (n == 3) { //PV
						this.udPv = !this.udPv;
					}
					} else {

						this.pickIndex = n;
						this.udAll = false;
						this.udSale = false;
						this.udPrice = false;
						this.udPv = false
				}

					if (this.mescroll) {
						this.goods = [];
						this.mescroll.resetUpScroll();
					}
				}
			},
			mescrollInit(mescroll) {
				this.mescroll = mescroll;
			},
			upCallback(page) {
			let params = {
				page: page.num,
				limit: page.size,
				keywords: this.c_id ? '' : this.keyword, //有分类id的，keywords传空
				category_id: this.c_id,
				shop_id: this.shop_id, //店铺id
			};
			// 礼包查询用 gift=1，普通商品查询用 type
			if (this.gift) {
				params.gift = this.gift;
			} else {
				params.type = this.type;
			}
			// 精选爆款(dis_site=4) / 新品上市(dis_site=2)：仅普通类型时按展示位过滤
			if (this.dis_site && !this.gift) {
				params.dis_site = this.dis_site;
			}
			// 排序：sort_type 0综合 1销量 2价格 3最新 4pv
			if (this.pickIndex == 1) {
				params.sort_type = 1;
				params.sort = this.udSale ? 'asc' : 'desc';
			} else if (this.pickIndex == 2) {
				params.sort_type = 2;
				params.sort = this.udPrice ? 'asc' : 'desc';
			} else if (this.pickIndex == 3) {
				params.sort_type = 4;
				params.sort = this.udPv ? 'asc' : 'desc';
			}

				getRequest(mallGoodsList, params).then(res => {
					if (res.data.code == 0) {
						let arr =  res.data.data||[];
						if (Object.keys(arr).length < 1) {
							arr = []
						}
						if (page.num === 1) {
							this.goods = []
						}
						this.goods = this.goods.concat(arr);
						setTimeout(() => {
							this.mescroll.endSuccess(arr.length)
						}, 50)
					} else {
						setTimeout(() => {
							this.mescroll.endSuccess(0)
						}, 50)
						uni.showToast({
							title: res.data.msg,
							icon: "none"
						});
					}
				})
			},
			// 点击历史关键词
			checkKey(key) {
				this.searchKey = key;
				this.keyword = key;
				this.show_search(false);
				if (this.mescroll) {
					this.goods = [];
					this.mescroll.resetUpScroll();
				}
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
					this.keyword = this.searchKey + '';
					this.show_search(false);
					if (this.mescroll) {
						this.goods = [];
						this.mescroll.resetUpScroll();
					}
				} else {
					this.searchKey = '';
				}
			},
		}
	}
</script>

<style lang="less" scoped>
	@import "./sub";

	.sort {
		justify-content: space-around;
		background: #fff;
		padding: 0rpx 0 20rpx;
		height: 50rpx;
		width: 100%;
		z-index: 90;

		.navItem {
			.txt {
				font-size: 24rpx;
				color: #787878
			}

			.icon3 {
				width: 18rpx;
				margin-left: 10rpx;
				height: 14rpx;
			}
		}
	}

	.p-itemCo {
		color: #DD2625;
	}

	.sub-page {
		height: 100%;
		background-color: #f5f5f5;
    display: flex;
    flex-direction: column;
    overflow-y: hidden;
	}

	.ovh {
		overflow: hidden;
	}

	.ag-bl {
		align-items: baseline;
	}

	.agblBox {
		width: 100%;
		display: flex;
		justify-content: space-between;

		.saleBox {
			color: #DD2625;
			border: 1px solid #DD2625;
			display: inline-block;
			border-radius: 30px;
			font-size: 12px;
			padding: 0px 5px;
			height: 22px;
			-webkit-transform: scale(0.9);
			transform: scale(0.9);
		}
	}

	.fl-wp {
		flex-wrap: wrap;
	}

	.go-btn {
		padding: 0 30rpx;
		height: 56rpx;
		line-height: 56rpx;
		color: #f90d00;
		border-radius: 56rpx;
		border: 2rpx solid #f90d00;
	}

	.tag {
		position: relative;
		left: 0;
		top: -2rpx;
		display: inline-block;
		margin-right: 10rpx;
		transform: scale(.95);
		font-weight: normal;

		font-size: 18rpx;
		color: #FF4C4C;
		border: 1px solid #FF4C4C;
		border-radius: 60rpx;
		margin-bottom: 10rpx;
		line-height: 1;
		padding: 8rpx 20rpx;
	}

	.name-pd {
		margin-bottom: 20rpx;
		padding-top: 10rpx;
	}

	.price-h {
		height: 60rpx;
	}

	.price-star {
		padding-top: 10rpx;
		color: #cb010c;
		font-weight: bolder;
		font-size: 32rpx;
		line-height: 1.2;

		.img {
			width: 22rpx;
			height: 22rpx;
			margin-right: 6rpx;
			position: relative;
			top: 2rpx;
		}
	}


	.c-pd {
		padding-top: 20rpx;
	}

	.search {
		position: absolute;
		z-index: 9999;
		width: 100%;
		height: 100%;
		background-color: #fff;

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
        margin: 0 16rpx 0 20rpx;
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
      padding: 20rpx 0 20rpx 10rpx;
      background: #fff;
      border-bottom: 2rpx solid rgba(0, 0, 0, 0.1);

			.b-icon {
				width: 60rpx;
				height: 60rpx;
			}
		}
	}

	.old-price {
		margin-left: 6rpx;
		font-size: 24rpx;
		color: #C1C1C1;
		text-decoration-line: line-through;
		transform-origin: left center;
	}

	.tag-b-gap {
		margin-bottom: 30rpx;
	}

	.shop-head-gap {
		margin-bottom: 34rpx;
	}

	.dre-coin {
		font-size: 22rpx;
		border-radius: 6rpx;
		border: 1px solid #F19C3A;
		padding: 0 4rpx;
		display: inline-block;
		color: #F19C3A;
		line-height: 1.4;
	}

	.right-icon {
		margin-right: 10rpx;
		background-size: 42rpx 44rpx !important;
	}

	// 商品列表（与首页样式一致）
	.goods-box {
		display: flex;
		justify-content: space-between;
		width: 100%;
		padding: 24rpx 12rpx 0;
		box-sizing: border-box;

		.goodslist {
			align-items: flex-start;
			flex: 1;
			padding: 0 12rpx;

			.goodsitem {
				background: #ffffff;
				width: 100%;
				margin-bottom: 24rpx;
				border-radius: 27rpx;
				overflow: hidden;
				box-shadow: 0 2rpx 20rpx 0 #eeeeee;
			}

			.selectedLIst {
				overflow: hidden;

				.infobox {
					padding: 0 20rpx 20rpx;
				}

				.selectedItemImg {
					width: 100%;
					height: 334rpx;
					background-repeat: no-repeat;
					background-size: 100% 100%;
					margin: 0 auto;
				}

				.title {
				color: #000000;
				font-size: 28rpx;
				padding: 17rpx 0 12rpx;
				line-height: 40rpx;
				word-break: break-all;
			}

				.tags-row {
					display: flex;
					align-items: center;
					margin-bottom: 12rpx;

					.sold-tag {
						border: 1rpx solid #f9a51d;
						border-radius: 7rpx;
						color: #f9a51d;
						font-size: 20rpx;
						padding: 2rpx 10rpx;
						line-height: 31rpx;
					}

					.pv-tag-main {
						border: 1rpx solid #f9a51d;
						border-radius: 7rpx;
						color: #f9a51d;
						font-size: 20rpx;
						padding: 2rpx 10rpx;
						line-height: 31rpx;
						margin-right: 12rpx;
					}
				}

				.money {
					padding: 0;
					display: flex;
					justify-content: space-between;
					align-items: center;

					.current-price {
						color: #ff5500;

						.symbol {
							font-size: 20rpx;
							font-weight: 700;
						}

						.integer {
							font-size: 34rpx;
							font-weight: 700;
						}

						.decimal {
							font-size: 24rpx;
							font-weight: 700;
						}

						.original-price {
							font-size: 20rpx;
							color: #999999;
							text-decoration: line-through;
							margin-left: 12rpx;
						}
					}

					.cart-icon {
						width: 44rpx;
						height: 44rpx;
						border-radius: 50%;
						background: #ff5500;
						display: flex;
						align-items: center;
						justify-content: center;

						image {
							width: 22rpx;
							height: 20rpx;
						}
					}
				}
			}
		}
	}
</style>
