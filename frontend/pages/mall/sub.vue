<template>
  <view class="sub-page">
    <nav-bar :title="title" title-color="#000" background="#fff" @click-left="$back" fixed>
      <template v-slot:left>
        <view class="back">
          <image src="/static/components/base-layout/back_black.png" class="leftImg" />
        </view>
      </template>
    </nav-bar>
    <view style="height: 1rpx; background-color: #f0f0f0; width: 100%;"></view>

    <!---->
    <mescroll-uni :top="barH+'px'" :up="upOption" :down="downOption" @init="mescrollInit" @up="upCallback">
      <view style="width: 100%;height: 36rpx;"></view>
      <view class="flex-row goods-box-list">
        <template>
          <view class="flow-col u-p-l-10 flex-column ag-ct">
            <!--左列-->
            <template v-for="(item, i) in goods" :key="i">
            	<view v-if="i%2==0" class="goods-box-item flex-column">
              <view class="goods-shadow" @click="jumpDetail(item.id)">
                <image class="goods-img" :src="$goodsImgMt(item.image)" mode="aspectFill"></image>
                <view class="goods-info flex-column sp-bw">
                  <view class="goods-name u-clamp-2">{{ item.name }}</view>
                  <view v-if="item.subtitle" class="u-clamp-2 sub-title">{{ item.subtitle }}</view>
                  <view v-if="item.tag" class="flex-row flex-wrap">
                    <view v-for="(tag, n) in item.tag.split(',')" :key="n" class="goods-tag">{{ tag }}</view>
                  </view>
                  <view>
                    <view class="ag-bl agblBox">
                      <view class="flex-row ag-bl ovh flex-1">
                        <view v-if="item.price>=10000" class="price">
                          <text class="mini-tx">¥</text>
                          <text class="price-int">{{ $limitNum(item.price) }}</text>
                        </view>
                        <view v-else class="price">
                          <text class="mini-tx">¥</text>
                          <text class="price-int">{{ shit(item.price)[0] }}</text>
                          <text v-if="shit(item.price)[1]"
                                class="mini-tx">.{{ shit(item.price)[1] }}</text>
                        </view>
                        <view v-if="item.market_price>parseFloat(item.price)" class="old-price"
                              :style="'transform: scale('+(item.market_price.length>5?1-0.05*(item.market_price.length-5):1)+');'">
                          ¥{{ parseFloat(item.market_price) }}
                        </view>
                      </view>
                      <view class="pro-sale">销量:{{item.sale}}
                      </view>
                    </view>
                  </view>
                </view>
              </view>
            </view>
            </template>
          </view>
          <view class="flow-col u-p-r-10 flex-column ag-ct">
            <!--右列-->
            <template v-for="(item, i) in goods" :key="i">
            	<view v-if="i%2!=0" class="goods-box-item flex-column">
              <view class="goods-shadow" @click="jumpDetail(item.id)">
                <image class="goods-img" :src="$goodsImgMt(item.image)" mode="aspectFill"></image>
                <view class="goods-info flex-column sp-bw">
                  <!---->
                  <view class="goods-name u-clamp-2">{{ item.name }}</view>
                  <view v-if="item.subtitle" class="u-clamp-2 sub-title">{{ item.subtitle }}</view>
                  <view v-if="item.tag" class="flex-row flex-wrap">
                    <view v-for="(tag, n) in item.tag.split(',')" :key="n" class="goods-tag">{{ tag }}</view>
                  </view>
                  <view>
                    <view class="ag-bl agblBox">
                      <view class="flex-row ag-bl ovh flex-1">
                        <view v-if="item.price>=10000" class="price">
                          <text class="mini-tx tx-bold">¥</text>
                          <text class="price-int tx-bold">{{ $limitNum(item.price) }}</text>
                        </view>
                        <view v-else class="price">
                          <text class="mini-tx tx-bold">¥</text>
                          <text class="price-int tx-bold">{{ shit(item.price)[0] }}</text>
                          <text v-if="shit(item.price)[1]"
                                class="mini-tx tx-bold">.{{ shit(item.price)[1] }}</text>
                        </view>
                        <view v-if="item.market_price>parseFloat(item.price)" class="old-price"
                              :style="'transform: scale('+(item.market_price.length>5?1-0.05*(item.market_price.length-5):1)+');'">
                          ¥{{ parseFloat(item.market_price) }}
                        </view>
                      </view>
                      <view class="pro-sale">销量:{{item.sale}}
                      </view>
                    </view>
                  </view>
                </view>
              </view>
            </view>
            </template>
          </view>
          <view v-if="goods.length>0" style="height: 16rpx;"></view>
        </template>
      </view>
    </mescroll-uni>
  </view>
</template>

<script>import { getRequest } from '@/utils/net'
import { decimals } from '@/utils/restrictor'


import {
  mallGoodsList
} from "../../api";
export default {
  data() {
    return {
      title:"",
      type:"",//商品类型0普通、1签到、2专区
      category_type:"",//分类类型0商品分类，1首页分类
      category_id: "",//分类ID
      sTop:0,//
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
          tip: "暂无数据~", // 提示
        }
      },

      goods: [],


    }
  },
  onLoad(e) {
    this.title = e.title || '商品列表';
    this.type = e.type || '';
    this.category_type = e.category_type || '';
    this.category_id = e.category_id || '';
    if (this.mescroll) {
      this.goods = [];
      this.mescroll.resetUpScroll();
    }
  },
  onShow() {

  },
  mounted() {
  },
  methods: {
    shit(price) {
      price = parseFloat(decimals(price));
      price = price.toString();
      price = price.split(".")
      return price
    },
    jumpDetail(id, isCart){ uni.navigateTo({url:'/pages/mall/productDetails?id='+id+(isCart?'&type=cart':'')}) },
    mescrollInit(mescroll) {
      this.mescroll = mescroll;
    },
    upCallback(page) {
      let params = {
        page: page.num,
        limit: page.size,
        type:this.type,
        category_type:this.category_type,
        category_id:this.category_id,
      };

      getRequest(mallGoodsList, params).then(res => {
        if (res.data.code == 0) {
          let arr = res.data.data|| [];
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

.sub-page{
  min-height: 100%;
  background-color: #ffffff;
}
.ovh{
  overflow: hidden;
}
.ag-bl{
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





.flow-col{
  width: 50%;
  box-sizing: border-box;
}
.f-pl{
  padding-left: 18rpx;
}
.f-pr{
  padding-right: 18rpx;
}


.old-price{
  margin-left: 6rpx;
  font-size: 24rpx;
  color: #C1C1C1;
  text-decoration-line: line-through;
  transform-origin: left center;
}



.goods-cell, .goods-box{
  .goods-name{
    margin-bottom: 4rpx;
    line-height: 1.2;
    color: #000;
  }
  .sale{
    margin: 8rpx 0;
    height: 26rpx;
    line-height: 26rpx;
    font-size: 24rpx;
    color: #ACACAC;
    //color: #B3B8BC;
  }
  .tag-bar{
    height: 50rpx;
  }

  .mini-tx{
    font-size: 24rpx;
  }
  .price{
    //color: #F82B60;
    color: #FF4C4C;
  }
  .price-int{
    font-size: 30rpx;
  }
}


</style>
