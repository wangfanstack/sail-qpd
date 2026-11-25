<template>
  <view>
  <view class="top">
    <nav-bar title="我的会员" title-color="#000" background="#ffffff" @click-left="back" fixed>
      <template v-slot:left>
        <view class="back">
          <image src="/static/components/base-layout/back_black.png" class="leftImg" />
        </view>
      </template>
    </nav-bar>
    <view class="ag-ct query-cell">
      <view class="type-box ">
        <input type="text"  placeholder="请输入UID或者手机号" v-model="keyword" maxlength="30" />
      </view>
      <view class="btn-query defaultBtn" @click="goQuery">
        查询
      </view>
    </view>
  </view>
  <view class="team">
    <view class="cBox" style="overflow-y: auto;">
      <mescroll-uni :fixed="false" :down="downOption" :up="upOption" @up="upCallback" @init="mescrollInit">
        <view class="u-p-l-20 u-p-r-20">
          <view v-for="(item, index) in list" :key="index"
                class="list u-flex u-col-top u-row-between u-p-l-15 u-p-r-20 u-p-t-30 u-p-b-20">
            <image class="u-radius-100" :src="item.head_img&&item.head_img.url?item.head_img.url:'/static/my/head.png'"
                   mode="aspectFill" style="width: 100rpx; height: 100rpx;"></image>


            <view class="u-p-l-20 u-flex-2">
              <view class="u-flex">
                <view class="u-clamp-1 u-font-30 u-333-color uni-bold u-m-r-15" style="word-break: break-all;">
                  {{item.nick_name||item.username||''}}
                </view>
                <view class="level" v-if="item.level_v>0">
                  {{item.level_name}}
                </view>
              </view>

              <view class="u-font-26 u-999-color u-flex">
                {{item.mobile||item.email}}
                <view class="u-flex u-m-l-10">
                  <!-- 用户等级-->
                  <!--									<image v-if="item.level>0" :src="'/static/my/level/'+item.level+'.png'"
                                      mode="heightFix" class="level_img"></image>-->
                  <!--                  <view class="level" v-if="item.level>0">
                                      {{'V'+item.level}}
                                    </view>-->
                </view>
              </view>

            </view>
            <view class="u-flex u-p-l-20">
              <view class="u-flex-1">
                <view class="u-font-32 u-333-color uni-bold u-text-right" style="line-height: 1.55;">
                  {{item.sign_times|| 0}}/{{item.max_sign_times|| 0}}
                </view>
                <view class="u-999-color u-text-right">签到次数</view>
              </view>
            </view>
          </view>
        </view>
      </mescroll-uni>
    </view>
  </view>
  </view>
</template>

<script>import { getRequest } from '@/utils/net'


import {
  storeMembers
} from "@/api";
export default {
  data() {
    return {
      mescroll: null,
      downOption: {
        use: false,
      },
      // 上拉加载的常用配置
      upOption: {
        use: true,
        auto: true,
        page: {
          num: 0,
          size: 10
        },
        noMoreSize: 10,
        empty: {
          use: true,
          icon: "",
          tip: "暂无数据~"
        }
      },
      list: [],
      keyword: "",
    }
  },
  onShow() {
    if (this.mescroll) {
      this.list = []; //清空
      this.mescroll.resetUpScroll();
    }
  },
  methods: {
    mescrollInit(mescroll) {
      this.mescroll = mescroll;
    },
    back() {
      uni.navigateBack();
    },
    //上拉加载
    upCallback(page) {
      let params = {
        page: page.num,
        limit: page.size,
        keyword: this.keyword,
      };
      getRequest(storeMembers, params).then(res => {
        if (res.data.code == 0) {
          let arr = res.data.data || [];
          if (page.num === 1) this.list = [];
          this.list = this.list.concat(arr);

          setTimeout(() => {
            this.$nextTick(() => {
              this.mescroll.endSuccess(arr.length)
            })
          }, 500)
        } else {
          this.$nextTick(() => {
            this.mescroll.endErr();
          });
          uni.showToast({
            title: res.data.msg,
            icon: "none"
          });
        }
      }).catch((e) => {
        this.$nextTick(() => {
          this.mescroll.endErr();
        });
      })
    },
    goQuery(){
      this.mescroll.resetUpScroll();
    }
  }
}
</script>

<style lang="less" scoped>
page {
}
.top{
  position: fixed;
  z-index: 998;

  .query-cell {
    min-width: 500px;
    background-color: #f5f5f5;
    padding: 20rpx 20rpx 0rpx;
    justify-content: flex-start;
    font-size: 26rpx;

    .type-box {
      width: 450rpx;
      height: 66rpx;
      background-color: #FFFFFF;
      text-align: center;
      align-items: center;
      display: flex;
      justify-content: space-between;
      border-radius: 10rpx;
      padding: 0 10rpx;
    }

    .btn-query {
      border-radius: 10rpx;
      width: 80rpx;
      text-align: center;
      height: 55rpx;
      font-size: 27rpx;
      line-height: 55rpx;
      margin-left: 20rpx;
    }
  }
}
.team {
  height: 100%;
  overflow-y: hidden;
  display: flex;
  flex-direction: column;
  padding-top: 100px;

  .topH {
    //background: url(/static/my/account/accbg.png) no-repeat bottom center;
    background-size: cover;
    margin: 20rpx;
    border-radius: 16rpx;
    padding-top: 20rpx;
    padding-bottom: 10rpx;

    &-box {
      background: #4F4B49;
      color: #ffffff;

      .label-flex {
        display: flex;
      }

      .label-l {
        font-size: 36rpx;
        font-weight: bold;
        word-break: break-all;
        line-height: 50rpx;
      }

      .label-r {
        font-size: 24rpx;
        color: #a8a8a8;
        font-weight: normal;
        padding-left: 8rpx;
      }

      .label-l-l {
        font-size: 36rpx;
        font-weight: bold;
        word-break: break-all;
        line-height: 58rpx;
      }
      .label-g-l {
        font-size: 28rpx;
        color: #a8a8a8;
        margin-right: 20rpx;
        padding-left: 10rpx;
        line-height: 58rpx;
      }

    }
  }


  .u-ccc-line {
    border-bottom: 1px solid #ccc;
  }

  .cBox {
    flex: 1;
    background-color: #FFFFFF;
    margin: 0 20rpx 20rpx 20rpx;
    .list {
      border-bottom: 1px solid #e5e5e5;
      position: relative;

      .no-img {
        position: absolute;
        right: 20rpx;
        top: 40rpx;
        display: flex;

        image {
          width: 90rpx;
          height: 90rpx;
          display: block;
        }
      }

      .level_img {
        width: 24rpx;
        height: 24rpx;
      }
      .level {
        background: #fd7762;
        border-radius: 50rpx;
        padding: 0 16rpx;
        color: #ffffff;
        font-size: 24rpx;
        font-style: italic;
        line-height: 1.6;
      }
      .label-r {
        font-size: 22rpx;
        color: #999;
        font-weight: normal;
        padding-left: 8rpx;
      }
    }
  }

  .u-lh-1 {
    line-height: 1.3;
  }
}
</style>
