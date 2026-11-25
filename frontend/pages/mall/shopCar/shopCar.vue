<template>
	<view class="shopCar">
		<view class="topBox ag-ct sp-bw" :style="{ 'padding-top': top }">
			<!-- 购物车已从底部导航移出、改为二级页面 → 这里补返回按钮 -->
			<view class="s-back" @tap="goBack">
				<image src="/static/components/base-layout/back_black.png" mode="aspectFit"></image>
			</view>
			<view class="tit">购物车</view>
			<view class="txt" @tap="edit">{{ rightTxt }}</view>
		</view>
		<view class="shop" :style="{ 'padding-top': top2 }">

			<view class="" v-if="cardata.length < 1" style="font-size: 24rpx;text-align: center;margin-top: 200rpx">
				<view class=""
					style="background-image: url(/static/icon/no_goods.png);width: 360rpx;height: 360rpx;background-size: 100% 100%;background-repeat: no-repeat;margin: 0 auto;">

				</view>
				<view style="color: rgb(192, 196, 204);">购物车为空~</view>
			</view>
			<view class="typeBox">
				<view class="box ag-ct" v-for="(item, index) in cardata" :key="index"
					:style="{ 'opacity': item.store == 0 && !del ? '0.4' : '1', 'border-top': index > 0 ? '1px solid #EEEEEE' : 'none' }">
					<view v-if="item.store != 0 || del" class="rbox" @click.stop="childCli(index)">
						<image class="radio" :src="item.is_checked ? '/static/mall/cxz.png' : '/static/mall/cwxz.png'">
						</image>
					</view>
					<view v-else class="rbox">
						<image class="radio" src="/static/mall/cwxz.png" />
					</view>
					<view class="left ag-ct">
						<view class="img cover-img" :style="{ backgroundImage: 'url(' + $goodsImgMt(item.image) + ')' }"
							@click="goDetail(item)">
						</view>
					</view>
					<view class="titBox">
						<view>
							<view class="ag-ct">
								<view class="tx uni-product-title">{{ item.name }}</view>
							</view>
							<view class="">
								<view class="ag-ct flex-1" style="flex-wrap: wrap" v-if="item.key_name">
									<view class="stit">{{ item.key_name }}</view>
								</view>
								<view class="ag-ct flex-1" style="flex-wrap: wrap" v-if="item.pv > 0">
									<view class="pv">PV {{ item.pv }}</view>
								</view>
								<!--									<view v-if="item.store>0||item.store==-1" style="font-size: 24rpx;margin-bottom: 6rpx;color: #999999;">库存:{{item.store==-1?'货源充足':item.store}}</view>-->
								<!--									<view v-else style="color: red;font-size: 24rpx;margin-bottom: 6rpx">库存不足</view>-->
							</view>
						</view>
						<view class="ag-ct sp-bw">
							<view class="jq">¥{{ parseFloat(item.price) }}</view>
							<view class="number" v-if="!del">
								<view class="number-sub">
									<view :style="item.store == 0 || item.num <= 1 ? 'color:#ccc' : ''"
										@tap.stop="sub(index, item.goods_id, item.sku_id, item.num)" class="icon">-</view>
								</view>
								<view class="input">
									<input type="number" :disabled="item.num <= 0" :value="item.num"
										@blur="inpUpdate(index, item.goods_id, item.sku_id, $event)"
										@confirm="inpUpdate(index, item.goods_id, item.sku_id, $event)" />
								</view>
								<view class="number-add">
									<view @tap.stop="add(index, item.goods_id, item.sku_id)" class="icon">+
									</view>
								</view>
							</view>
							<view style="margin-right: 20rpx" v-else>x {{ item.num }}</view>
						</view>
					</view>
				</view>
			</view>
			<view style="width: 100%; height: 100rpx;"></view>
		</view>

		<view class="ag-ct sp-bw foot">
			<view class="ag-ct" @click="allCli()">
				<image class="radio" :src="all ? '/static/mall/cxz.png' : '/static/mall/cwxz.png'"></image>
				<view style="margin-left: 14rpx;font-size: 26rpx;">全选</view>
			</view>
			<view class="flex-row ag-ct">
				<view class="ag-ct" style="align-items: baseline;">
					<view class="sum">合计：</view>
					<view style="color: #FD4A4C;font-weight: bolder;font-size: 26rpx">¥</view>
					<view style="color: #FD4A4C;font-weight: bolder;font-size: 28rpx">{{ sum }}</view>
				</view>
				<view>
					<view class="pay" v-if="!del && car_ids.length > 0" @click="pay">
						结算
					</view>
					<view class="pay" v-if="del && car_ids.length > 0" @click="remove">
						删除
					</view>

					<view class="pay" v-if="car_ids.length <= 0" style="background: #b9b9b9">
						{{ del ? '删除' : '结算' }}
					</view>
				</view>
			</view>
		</view>
		<tabbar currentPage="/pages/mall/shopCar/shopCar" />
	</view>
</template>

<script>
import {
	mallCart,
	mallCartDelete,
	mallCartAdd
} from "../../../api"
import {
	mapMutations
} from "vuex";
import mallController from "../../../controller/mallController";
import { getRequest, postRequest } from '@/utils/net'
import { decimals, getEventValue } from '@/utils/restrictor'

export default {
	name: "shopCar",
	data() {
		return {
			top: uni.getSystemInfoSync().statusBarHeight + 'px',
			top2: uni.getSystemInfoSync().statusBarHeight + uni.upx2px(120) + "px",
			all: 0, //是否全选
			del: false, //是否显示删除
			rightTxt: "编辑",
			sum: 0, //总计
			car_ids: [], //存放结算/删除的id
			numOff: false, //改变数量开关
			idString: "", //多个id，逗号隔开
			cardata: [], //数据
		}
	},
	onShow() {
		if (uni.getStorageSync("token")) {
			this.getData();
		}
	},
	methods: {
		// 返回：购物车现在是二级页面（不再属于底部导航），有上一页就回退，没有则回到商城首页
		goBack() {
			const pages = getCurrentPages();
			if (pages.length > 1) {
				uni.navigateBack();
			} else {
				uni.switchTab({
					url: '/pages/home/home'
				});
			}
		},
		...mapMutations([
			'setGoodsInfo'
		]),
		//点击编辑
		edit() {
			this.del = !this.del;
			if (this.del) {
				this.car_ids = [];
				this.rightTxt = "完成";
				this.cardata.map((item, index) => {
					item.is_checked = false;
				})

				this.getAll();
				this.getSum();
			} else {
				this.getCarId();
				this.getSum();
				this.rightTxt = "编辑";
			}
		},

		//点击全选
		allCli() {
			this.all = !this.all;
			if (this.all) {
				this.cardata.map((item, index) => {
					item.is_checked = true;
				})

			} else {
				this.cardata.map((item, index) => {
					if (item.store != 0 || this.del) {
						item.is_checked = false
					}
				})

			}
			this.getSum();
			this.getCarId();
		},
		//点击单选
		childCli(index) {
			this.cardata[index].is_checked = !this.cardata[index].is_checked;
			this.getAll();
			this.getSum();
			this.getCarId();
		},
		//商品数量减
		sub(index, id, sku_id, oldnumber) {
			if (this.numOff || oldnumber <= 1 || this.cardata[index].store == 1 || this.cardata[index].store == 0) {
				return;
			}
			if (this.cardata[index].store != -1 && (this.cardata[index].num > parseInt(this.cardata[index].store))) {
				this.cardata[index].num = this.cardata[index].store;
			}
			let num = 0;

			num = num - 1;

			this.numOff = true;
			let param = {
				goods_id: id,
				num: num,
				sku_id: sku_id
			}
			postRequest(mallCartAdd, param, false).then(res => {
				setTimeout(() => {
					this.numOff = false;
				}, 6000)
				if (res.data.code === 0) {
					if (this.cardata[index].num > 1) {
						this.cardata[index].num -= 1;
					} else {
						return;
					}
					this.numOff = false;
					this.getSum();
				} else {
					this.numOff = false;
					uni.showToast({
						title: res.data.msg,
						icon: "none"
					});
				}
			});
		},
		//商品数量加
		add(index, id, sku_id) {
			// 选择数量超过库存
			if (this.cardata[index].store != -1 && (this.cardata[index].num >= this.cardata[index].store)) {
				return;
			}
			if (this.numOff) {
				return;
			}
			let num = 0;
			num = num + 1;

			this.numOff = true;


			let param = {
				goods_id: id,
				num: num,
				sku_id: sku_id
			}
			postRequest(mallCartAdd, param, false).then(res => {
				setTimeout(() => {
					this.numOff = false;
				}, 6000)
				if (res.data.code === 0) {
					if (this.cardata[index].num) {
						this.cardata[index].num += 1;
					} else {
						return
					}
					this.numOff = false;
					this.getSum();
				} else {
					this.numOff = false;
					uni.showToast({
						title: res.data.msg,
						icon: "none"
					});
				}
			});
		},
		//输入框输入数量
		inpUpdate(index, id, sku_id, event) {
			// 同步取值：Vue3 下 event.target.value 恒为 undefined → parseInt 得到 NaN，数量校验与更新全部失效
			const evVal = getEventValue(event)
			if (evVal == 0 || (evVal < 0 && evVal * -1 >= this.cardata[index].num)) { //操作购物车失败，还原回初始值
				let a = this.cardata[index].num;
				this.cardata[index].num = 0;
				this.$nextTick(() => {
					this.cardata[index].num = a;
				})
				return;
			}
			let val = parseInt(evVal);
			// 选择数量超过库存
			if (this.cardata[index].store != -1 && (val >= this.cardata[index].store)) {
				val = this.cardata[index].store;
			}
			if (this.numOff) {
				return;
			}
			let num = 0;
			if (parseInt(val) == parseInt(this.cardata[index].num)) {
				this.cardata[index].num = 0;
				this.$nextTick(() => {
					this.cardata[index].num = val;
				})
				return;
			}

			if (val < 0) {
				num = val
			} else {
				num = parseInt(val) - parseInt(this.cardata[index].num)
			}
			this.numOff = true;
			let param = {
				goods_id: id,
				num: num,
				sku_id: sku_id
			}

			postRequest(mallCartAdd, param, false).then(res => {
				setTimeout(() => {
					this.numOff = false;
				}, 6000)
				if (res.data.code == 0) {
					if (this.cardata[index].num) {
						this.cardata[index].num = val > 0 ? val : this.cardata[index].num +
							num;
					} else {
						return
					}
					this.numOff = false;
					this.getSum();
				} else if (res.data.code == 7014) { //操作购物车失败，还原回初始值
					uni.showToast({
						title: res.data.msg,
						icon: "none"
					});
					let a = this.cardata[index].num;
					this.cardata[index].num = 0;
					this.$nextTick(() => {
						this.cardata[index].num = a;
					})
				} else {
					this.numOff = false;
					uni.showToast({
						title: res.data.msg,
						icon: "none"
					});
				}
			});
		},
		//结算
		async pay() {
			let param = {
				cart_id: this.idString,
				type: 0,
			}
			uni.setStorageSync('orderParams', JSON.stringify(param)); //订单页面刷新数据用
			const res = await mallController.orderconfirm(param)
			if (res) {
				this.setGoodsInfo(res)
				setTimeout(() => {
					uni.navigateTo({
						url: "/pages/mall/order?cart_id=" + this.idString
					})
				}, 300)
			} else {
				if (uni.getStorageSync("token")) {
					setTimeout(() => {
						this.getData();
					}, 500)
				}
			}
		},
		//删除商品
		remove(id) {
			let that = this;
			uni.showModal({
				title: '温馨提示',
				content: '是否确定删除？',
				cancelText: "再想想",
				confirmText: "确定",
				confirmColor: "#fc371f",
				success(res) {
					if (res.confirm) {
						let param = {
							id: that.idString,
						}
						postRequest(mallCartDelete, param, true).then(res => {
							if (res.data.code === 0) {
								uni.showToast({
									title: "删除成功"
								});
								setTimeout(() => {
									that.getData();
								}, 500)
							} else {
								uni.showToast({
									title: res.data.msg,
									icon: "none"
								});
							}
						});
					} else if (res.cancel) {
					}
				}
			})
		},
		//算出总计
		getSum() {
			let sum = 0;

			this.cardata.map((a, index) => {
				if (!a.price) {
					a.price = 0
				}
				if (a.is_checked || this.del) {
					if (a.store != -1 && (a.num > parseInt(a.store))) {
						sum += parseFloat(a.price) * parseInt(a.store)
					} else {
						sum += parseFloat(a.price) * parseInt(a.num)
					}
				}
			})

			this.sum = parseFloat(decimals(sum));
		},

		//是否全选
		getAll() {


			//总全选
			let isAll = false
			if (this.cardata.length > 0) {
				isAll = this.cardata.every((item) => {
					return item.is_checked
				})
			}

			this.all = isAll
		},
		//存放商品id
		getCarId() {
			this.car_ids = []
			this.cardata.map((item, dex) => {
				if (item.is_checked && (item.store != 0 || this.del)) {
					this.car_ids.push(item.id)
				}

			})
			this.idString = this.car_ids.join();
		},
		getData() {
			getRequest(mallCart).then(res => {
				if (res.data.code === 0) {
					uni.hideLoading();
					let arr = res.data.data
					if (arr) {
						this.cardata = arr;
					} else {
						this.cardata = []
					}
					this.car_ids = [];
					this.idString = "";
					this.all = false;
					this.del = false;
					this.rightTxt = "编辑";
					this.cardata.map((item, dex) => {
						item.is_checked = false;
						// if (item.store != 0) {
						//   item.is_checked = false;
						// } else {
						//   item.is_checked = true;
						// }
					})
					this.getSum();
				} else {
					uni.showToast({
						title: res.data.msg,
						icon: "none"
					});
				}
			});
		},
		//去商品详情
		goDetail(item) {
			uni.navigateTo({
				url: "/pages/mall/productDetails?id=" + item.goods_id
			})
		},
		//去店铺
		goShop(id) {
			uni.navigateTo({
				url: "/pages/shop/shop?id=" + id
			})
		}
	}
}
</script>

<style scoped lang="less">
page {
	// background-color: #F8F9FD
}

.shopCar {
	.s-back {
		margin: 0 8rpx;
		width: 54rpx;
		height: 46rpx;
		display: flex;
		align-items: center;
		justify-content: center;
		background-size: 42rpx 42rpx;
		background-repeat: no-repeat;
		background-position: center;

		image {
			width: 40rpx;
			height: 40rpx;
		}
	}

	.topBox {
		position: fixed;
		width: 100%;
		z-index: 99;
		background: #fff;
		border-bottom: 1px solid #E6E6E6;
		height: 44px;
		box-sizing: content-box;
		;

		.tit {
			font-size: 34rpx;
			font-weight: bolder;
			color: #323232;
			margin-left: 40rpx;
		}

		.txt {
			margin-right: 40rpx
		}
	}

	/*padding-top: 30rpx;*/
	.rbox {
		display: flex;
		align-items: center;
		padding-right: 20rpx;
	}

	.radio {
		width: 42rpx;
		height: 40rpx;
		min-width: 20px;
		min-height: 20px;
	}

	.top {
		// height: 320rpx;
		// height: 140rpx;
		background-repeat: no-repeat;
		background-size: cover;
		position: fixed;
		width: 100%;
		z-index: 99;
	}

	.topBG2 {
		width: 100%;
		height: 480rpx;
		background-size: 100%;
		background-repeat: no-repeat;
	}

	.shop {
		padding-bottom: 220rpx;

		.typeBox {
			margin: 0 auto 20rpx;
			padding-top: 10rpx;
			width: 94%;

			// .shopBox {
			//   background: #fff;
			//   margin-bottom: 26rpx;
			//   border-radius: 40rpx;
			//   overflow: hidden;
			//   box-shadow: 0 2rpx 20rpx 0 #f3f3f3;
			//   padding: 30rpx 30rpx 0;
			//   box-sizing: border-box;

			.shopimg {
				width: 34rpx;
				height: 32rpx;
				margin-right: 10rpx
			}

			.shopname {
				color: #363636;
				font-size: 34rpx;
				font-weight: bolder;
				max-width: 440rpx;
				line-height: 1
			}

			.own {
				font-size: 24rpx;
				background: #FA4734;
				border-radius: 4rpx;
				color: #fff;
				line-height: 1.3;
				padding: 0 6rpx;
				margin-left: 10rpx
			}

			.shopr {
				width: 28rpx;
				height: 28rpx;
				margin-left: 4rpx
			}

			.box {
				padding: 30rpx 0 30rpx 30rpx;
				background: #fff;
				margin-bottom: 26rpx;
				border-radius: 40rpx;
				overflow: hidden;
				box-shadow: 0 2rpx 20rpx 0 #f3f3f3;
				// padding: 30rpx 30rpx 0;
				box-sizing: border-box;

				.left {
					.img {
						width: 174rpx;
						height: 174rpx;
						margin-left: 0rpx;
						margin-right: 30rpx;
						border-radius: 20rpx;
					}
				}

				.titBox {
					min-height: 174rpx;
					display: flex;
					flex-direction: column;
					justify-content: space-between;
					flex: 1;

					.stit {
						font-size: 22rpx;
						line-height: 1;
						background: #F7F6FB;
						overflow: hidden;
						text-overflow: ellipsis;
						white-space: nowrap;
						padding: 8rpx 20rpx;
						border-radius: 50rpx;
						display: inline-block;
						max-width: 360rpx;
						margin-bottom: 6rpx;
						color: #999999 !important;
					}

					.pv {
						color: #f9a51d;
						font-size: 10px;
						margin-top: 4px;
						margin-left: 8px;
						line-height: 1;
						border: 1px solid #f9a51d;
						border-radius: 3px;
						padding: 2px 5px;
						align-self: flex-start;
					}

					.tx {
						font-size: 30rpx;
						margin-bottom: 10rpx;
						line-height: 1.5;
					}

					.uni-product-title {
						width: 98%
					}

					.jq {
						color: #FD4A4C;
						font-weight: bolder;
					}

					.number {
						display: flex;
						justify-content: center;
						align-items: center;
						border-radius: 10rpx;
						overflow: hidden;

						.input {
							width: 60rpx;
							height: 46rpx;
							display: flex;
							justify-content: center;
							align-items: center;
							text-align: center;
							background: #EFF5F5;
							margin: 0 6rpx;

							input {
								width: 60rpx;
								height: 46rpx;
								display: flex;
								justify-content: center;
								align-items: center;
								text-align: center;
								font-size: 26rpx;
							}
						}

						// .sub{ border-right: 1px solid #cecece;}
						// .add{ border-left: 1px solid #cecece;}
						.number-sub,
						.number-add {
							width: 60rpx;
							height: 46rpx;

							.icon {
								font-size: 28rpx;
								display: flex;
								justify-content: center;
								align-items: center;
								font-weight: bold;
								background: #fff;
								border-color: #fff !important;
								position: relative;
								top: -0rpx;
								line-height: 46rpx;
							}
						}
					}
				}
			}

		}
	}

	.foot {
		position: fixed;
		bottom: 120rpx;
		left: 0;
		width: 100%;
		height: 116rpx;
		background: #fff;
		z-index: 99;
		box-sizing: border-box;
		padding-left: 40rpx;
		padding-right: 30rpx;
		border-top: 1px solid #F4F4F4;
		padding-bottom: 20rpx;

		.sum {
			font-size: 24rpx;
		}

		.pay {
			margin-left: 40rpx;
			width: 160rpx;
			height: 64rpx;
			border-radius: 50rpx;
			color: #fff;
			text-align: center;
			background: @mainColor;
			font-size: 24rpx;
			line-height: 64rpx;
		}
	}
}
</style>
