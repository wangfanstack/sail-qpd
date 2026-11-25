<template>
  <view class="sub-page">
    <nav-bar title="我的收藏" title-color="#000" background="#fff" @click-left="$back" fixed>
      <template v-slot:left>
        <view class="back">
          <image src="/static/components/base-layout/back_black.png" class="leftImg" />
        </view>
      </template>
    </nav-bar>
    <view style="height: 1rpx; background-color: #f0f0f0; width: 100%;"></view>

    <mescroll-uni :top="barH+'px'" :up="upOption" :down="downOption" @init="mescrollInit" @up="upCallback">
      <view style="width: 100%;height: 24rpx;"></view>
      <view class="goods-box">
        <view class="goodslist">
          <template v-for="(item, i) in goods" :key="i">
          	<view v-if="i%2==0" class="goodsitem">
            <view class="selectedLIst" @click="jumpDetail(item.goods_id)">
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
            <view class="selectedLIst" @click="jumpDetail(item.goods_id)">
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
</template>

<script>
import {
  goodsCollectList,
  mallCartAdd,
  mallGoodsInfo
} from "../../api";
import {
  postRequest,
  getRequest
} from "../../utils/net";
import mallController from "../../controller/mallController";
export default {
  data() {
    return {
      barH: uni.getSystemInfoSync().statusBarHeight + 44,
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
          tip: "暂无数据~",
        }
      },
      goods: [],
    }
  },
  onLoad(e) {
    if (this.mescroll) {
      this.goods = [];
      this.mescroll.resetUpScroll();
    }
  },
  methods: {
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
    jumpDetail(id, isCart){ uni.navigateTo({url:'/pages/mall/productDetails?id='+id+(isCart?'&type=cart':'')}) },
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
      getRequest(mallGoodsInfo, { id: item.goods_id }).then(res => {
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
            uni.navigateTo({ url: '/pages/mall/productDetails?id=' + item.goods_id })
          }, 1000)
          return;
        }
        let params = {
          goods_id: item.goods_id,
          num: 1,
          sku_id: diff[0].id
        }
        postRequest(mallCartAdd, params).then(r => {
          if (r.data.code == 0) {
            uni.showToast({ title: '已加入购物车', icon: 'none' })
          } else {
            uni.showToast({ title: r.data.msg, icon: 'none' })
          }
        })
      }).catch(() => {
        uni.hideLoading()
      })
    },
    mescrollInit(mescroll) {
      this.mescroll = mescroll;
    },
    upCallback(page) {
      let params = {
        page: page.num,
        limit: page.size,
      };
      getRequest(goodsCollectList, params).then(res => {
        if (res.data.code == 0) {
          let arr = res.data.data || [];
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
  }
}
</script>

<style lang="less" scoped>
.sub-page {
  min-height: 100%;
  background-color: #f5f5f5;
}

.goods-box {
  display: flex;
  justify-content: space-between;
  width: 100%;
  padding: 0 12rpx;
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
        line-height: 1;

        .current-price {
          color: #ff5500;
          display: flex;
          align-items: flex-end;
          line-height: 1;

          .symbol {
            font-size: 20rpx;
            font-weight: 700;
          }

          .integer {
            font-size: 34rpx;
            font-weight: 700;
          }

          .decimal {
            font-size: 20rpx;
            font-weight: 700;
          }

          .original-price {
            font-size: 20rpx;
            color: #999999;
            text-decoration: line-through;
            margin-left: 12rpx;
            line-height: 1;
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
