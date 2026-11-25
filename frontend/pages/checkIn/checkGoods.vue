<template>
  <view style="height: 100%">
    <nav-bar title="获取签到资格" @click-left="$back" fixed>
      <template v-slot:left>
        <image src="/static/components/base-layout/back_black.png" class="leftImg" />
      </template>
    </nav-bar>
    <mescroll-uni :fixed="false" @up="upCallback" @down="downCallback" @init="mescrollInit">
      <view class="bodys">
        <view class="tip">请购买以下任意一款商品获取签到资格</view>
        <view class="boxs" v-for="(itm, inds) in list" :key="inds">
          <view class="box-c" @click="go('/pages/mall/productDetails?id=' + itm.id)">
            <view class="top">
              <view class="top-l cover-img" :style="{backgroundImage: 'url('+$goodsImgMt(itm.image)+')'}">
              </view>
              <view class="top-r">
                <view class="txt-t">{{itm.name || ''}}</view>
                <view class="sub-title">{{itm.subtitle || ''}}</view>
                <view class="money">
                  ¥{{parseFloat(itm.price)}}
                  <text class="txt-c" v-if="parseFloat(itm.market_price) > parseFloat(itm.price)">
                  ¥{{parseFloat(itm.market_price)}}
                  </text>
                </view>
              </view>
            </view>
          </view>
        </view>
      </view>
    </mescroll-uni>
  </view>
</template>

<script>
import {mallGoodsList} from "../../api/";
import MescrollMixin from "@/uni_modules/mescroll-uni/components/mescroll-uni/mescroll-mixins.js";
import { getRequest } from '@/utils/net'
export default {
    mixins: [MescrollMixin], // 使用mixin
		data() {
			return {
				list: [],
			}
		},
		created() {

		},
		methods: {

			upCallback(page) {
				const param = {
          page: page.num,
          limit: page.size,
          type: 1,
          sort: 'asc'
				};
				getRequest(mallGoodsList, param).then(({
					data: {
						code,
						data,
						msg
					}
				}) => {
					if (code === 0) {
						let arr = data||[];
						if (page.num === 1) this.list = [];
						this.list = this.list.concat(arr);
						setTimeout(() => {
							this.$nextTick(() => {
								this.mescroll.endSuccess(arr.length)
							})
						}, 100)
					} else {
            setTimeout(() => {
              this.mescroll.endSuccess(0)
            }, 100)
						uni.showToast({
							title: msg,
							icon: "none",
						});
					}
				});
			},
			go(e) {
				uni.navigateTo({
					url: e,
				})
			},
		}
	}
</script>

<style lang="less">

	.bodys {
		padding: 0 20rpx;
    .tip{
      padding-top: 20rpx;
      color: red;
      text-align: center;
    }
		.boxs {
			margin: 20rpx 0 0 0;
			background-color: #fff;
			border-radius: 20rpx;

			.box-c {
				padding: 0 20rpx 6rpx;

				.top {
					padding-top: 14rpx;
					display: flex;
					align-items: stretch;

					.top-l {
						width: 200rpx;
						height: 200rpx;
						background-repeat: no-repeat;
						border-radius: 10rpx;
						position: relative;

					}

					.top-r {
						margin: 0 0 0 20rpx;
						display: flex;
            flex-direction: column;
						justify-content: space-between;
						//align-items: stretch;

            .txt-t {
              color: #2b2b2b;
              font-size: 28rpx;
              display: -webkit-box;
              -webkit-line-clamp: 2;
              -webkit-box-orient: vertical;
              overflow: hidden;
              text-overflow: ellipsis;
              padding: 10rpx 10rpx 0;
              line-height: 38rpx;
              min-height: 60rpx;
            }
            .sub-title {
              display: -webkit-box;
              -webkit-line-clamp: 1;
              -webkit-box-orient: vertical;
              overflow: hidden;
              text-overflow: ellipsis;
              padding: 10rpx 10rpx 0;
              line-height: 1.2;
              min-height: 40rpx;
              color: #999999;
              font-size: 13px;
            }
            .money{
              padding: 10rpx 10rpx;
              color: #fc371f;
              font-size: 30rpx;
              font-weight: bold;
            }

            .txt-c {
              padding-left: 10rpx;
              text-align: right;
              text-decoration: line-through;
              color: #999;
              font-size: 26rpx;
            }
					}
				}
			}
		}
	}
</style>
