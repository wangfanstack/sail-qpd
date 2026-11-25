<template>
	<view class="box">
		<nav-bar title="评价" background="#fff" @click-left="back" @click-right="submit" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
			<template v-slot:right>
				<text class="u-font-30 mainColor">提交</text>
			</template>
		</nav-bar>

		<view style="padding: 0 20rpx;">
			<view class="itm" v-for="(itm, ind) in list" :key="ind">

				<view class="part-s">
					<view class="img cover-img" :style="{backgroundImage: 'url('+itm.goods_image.url+')'}"></view>

					<view class="minbox">
						<view class="left">
							<view class="txt-t">{{itm.goods_name}}</view>

							<view class="txt-c" v-if="itm.key_name!='基础模型:基础值'&&itm.key_name!='基础模型,基础值'&&itm.key_name!='基础规格:基础值'&&itm.key_name!='基础规格,基础值'">{{itm.key_name}}</view>
<!--							<text class="txt-cm" v-if="itm.pv&&itm.pv>0">PV:{{parseFloat(itm.pv)}}</text>-->
						</view>

						<view class="right">
							<view class="txt-t">¥{{parseFloat(itm.price)}}</view>
							<!-- <view class="txt-c">¥10.00</view> -->
							<view class="txt-b">x{{itm.quantity}}</view>
						</view>
					</view>
				</view>

				<view class="part-t">
					<view class="tit">商品评价</view>
					<view class="minbox">
						<image class="img" v-for="(itms, inds) in 5" :key="inds" :src="star.length>0&&star[ind].num>=itms?'/static/img/star_comment.png':'/static/img/star_comment_gray.png'" @click="choose(itms, ind)"/>
					</view>
				</view>

				<view class="part-fo">
					<image class="img" src="/static/img/address_list_update.png" />
					<textarea class="inp" placeholder="写上您的评论吧～" @input="inp($event, ind)" maxlength="200" auto-height/>
				</view>

				<view class="part-fi">
					<view class="minbox-l"  @click="handle(ind)">
						<!-- <image class="imgs" src="/static/img/camera1.png" />
						<view class="txt">添加照片</view> -->
						<new-upload-image @upload="upload" />
					</view>
					<!-- <view class="minbox">
						<image class="imgs" src="/static/img/video1.png" />
						<view class="txt">添加视频</view>
					</view> -->
				</view>
			</view>
		</view>

		<view style="height: 60rpx;"></view>
	</view>
</template>

<script>
    import {goodsCommentAdd, goodsCommentPage,} from "../../api/";
    import NewUploadImage from "../../components/upload-pic/new-upload-image.vue";
import { getRequest, postRequest } from '@/utils/net'

    export default {
		components: {
			NewUploadImage
		},

		data() {
			return {
				list: [],
				order_id: 0,
				shopName: "",
				cl: false,
				goods_id: [],
				star: [],
				score: [],
				comment_type: [],
				image: [],
				comment: [],
				commentS: [],
				imgList: [],//图片id
				imgL: [],
				imgInd: 0,
			}
		},

		onLoad(e){
			this.order_id = e.order_id;
			this.shopName = e.shopName;
			this.getInfo()
		},

		onShow() {
			// if(uni.getStorageSync('star')) this.star = uni.getStorageSync('star')
			// if(uni.getStorageSync('commentS')) this.commentS = uni.getStorageSync('commentS')
		},

		methods: {
			getInfo() {
				const param = {
					order_id: this.order_id,
				};
				getRequest(goodsCommentPage, param).then(({data:{code, data, msg}}) => {
					if (code == 0) {
						this.list = data;
						this.star = [];
						this.commentS = [];
						this.imgL = [];
						this.list.map((itm, ind) => {
							this.goods_id.push(itm.goods_id)
							this.star.push({id: ind, num: 5})
							this.commentS.push({id: ind, rn: ""})
							this.imgL.push({id: ind, img: []})
						})
					} else {
						uni.showToast({
							title: msg,
							icon: "none",
						})
					}
				})
			},

			choose(itm, ind) {
				this.star[ind].num = itm;
				uni.setStorageSync('star', this.star);
			},

			inp(e, index){
				this.commentS[index].rn = e.detail.value;
				uni.setStorageSync('commentS', this.commentS);
			},

			submit(){
				this.score = [];
				this.star.map((itm, ind) => {
					this.score.push(itm.num)
				})

				this.comment = [];
				this.commentS.map((itm, ind) => {
					this.comment.push(itm.rn)
				})

				this.image = [];
				this.imgL.map((itm, ind) => {
					this.image.push(itm.img.toString())
				})

				const param = {
					order_id: this.order_id,
					goods_id: JSON.stringify(this.goods_id),
					score: JSON.stringify(this.score),
					comment: JSON.stringify(this.comment),
					image: JSON.stringify(this.image),
					is_anony: 0,
				}
				postRequest(goodsCommentAdd, param).then(({data:{code, data, msg}}) => {
					if(code == 0){
						uni.showToast({title: "评价成功"});
						setTimeout(() => {
							uni.redirectTo({
								url: "/pages/order/order",
							})
						}, 500)
					}else{
						uni.showToast({
							title: msg,
							icon: "none",
						})
					}
				})
			},

			handle(index){
				this.imgInd = index;
			},

			//图片
			upload(arr, image_id){
				this.imgList = arr.join();
				this.image_id = image_id.substring(0, image_id.lastIndexOf(','));
				this.imgL[this.imgInd].img = image_id.substring(0, image_id.lastIndexOf(','));
			},

			back() {
				uni.navigateBack()
			},
		},
	}
</script>

<style lang="less">
	.box {

		.itm {
			margin: 30rpx 0 0 0;
			padding: 30rpx;
			background-color: #fff;
			border-radius: 20rpx;

			.part-o {
				padding: 16rpx 0;
				display: flex;
				align-items: center;

				.img-l {
					width: 32rpx;
					height: 28rpx;
				}

				.txt {
					margin: 0 20rpx;
					color: #333;
				}

				.img-r {
					width: 30rpx;
					height: 30rpx;
				}
			}

			.part-s {
				padding: 0 0 30rpx;
				display: flex;
				align-items: stretch;
				border-bottom: 2rpx solid #f1f1f1;

				.img {
					width: 156rpx;
					height: 156rpx;
					border-radius: 10rpx;
				}

				.minbox {
					margin: 0 0 0 20rpx;
					flex: 1;
					display: flex;
					justify-content: space-between;
					align-items: flex-start;

					.left {
						.txt-t {
							color: #333;
							font-weight: 700;
						}

						.txt-c {
							color: #9E9E9E;
							font-size: 24rpx;
						}

						.txt-b {
							margin: 0 0 0 -12rpx;
							padding: 0 10rpx;
							border: 2rpx solid #FA4734;
							color: #FA4734;
							font-size: 24rpx;
							transform: scale(.8);
						}
					}

					.right {
						.txt-t {
							text-align: right;
							color: #333;
						}

						.txt-c {
							text-align: right;
							text-decoration: line-through;
							color: #999;
						}

						.txt-b {
							text-align: right;
							color: #999;
						}
					}
				}
			}

			.part-t {
				padding: 20rpx 0;
				border-bottom: 2rpx solid #f1f1f1;
				display: flex;
				align-items: center;

				.tit {
					color: #333;
					font-weight: 400;
				}

				.minbox {
					margin: 0 0 0 20rpx;
          display: flex;
          align-items: center;

					.img {
						width: 50rpx;
						height: 50rpx;
						margin: 0 18rpx 0 0;
            display: block;
					}
				}
			}

			.part-fo {
				margin: 20rpx 0 0;
				display: flex;
				align-items: flex-start;

				.img {
					width: 36rpx;
					height: 36rpx;
          display: block;
          margin-right: 5rpx;
				}

				.inp {
					width: 100%;
					min-height: 200rpx;
					font-size: 28rpx;
				}
			}

			.part-fi {
				margin: 20rpx 0 0;
				display: flex;
				flex-wrap: wrap;
				align-items: center;

				.minbox {
					margin: 0 20rpx 0 0;
					padding: 34rpx 56rpx;
					background-color: #F7F7F7;
					border-radius: 20rpx;
					text-align: center;

					.imgs {
						width: 82rpx;
						height: 82rpx;
					}

					.txt {
						color: #999;
						font-size: 24rpx;
					}
				}

				.minbox-l{
					margin: 0 20rpx 0 0;
				}
			}
		}
	}
</style>
