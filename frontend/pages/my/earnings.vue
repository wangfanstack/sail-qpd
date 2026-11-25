<template>
  <view class="Revenue flex-column">
    <!-- 顶部导航 -->
		<nav-bar title="我的佣金" title-color="#000" background="#ffffff" @click-left="back" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>
    <view class="topH">
      <view class="top-content">
        <view class="top-col">
          <view class="num-group">
            <view class="num-value">{{ parseFloat(income) || 0 }}</view>
          </view>
          <view class="stat-item">
            <text class="stat-name">佣金</text>
          </view>
        </view>
        <view class="top-col">
          <view class="num-group">
            <view class="num-value">{{ parseFloat(wait_income) || 0 }}</view>
          </view>
          <view class="stat-item">
            <text class="stat-name">待入账</text>
          </view>
        </view>
      </view>
    </view>
    <view class="list">
      <view class="list-title" >
        收益列表
      </view>
      <view style="height: 100%; overflow-y: auto;">
        <mescroll-uni :up="upOption" :down="downOption" @init="mescrollInit" @up="upCallback" :fixed="false">
          <view class="item ag-ct sp-bw" v-for="(item,index) in list" :key="index">
            <view class="item-left">
              <view class="left-a">
                {{ item.about || '' }}
              </view>
              <view class="left-b">
                {{ item.create_time || '' }}
              </view>
            </view>
            <view class="item-right">
              {{ item.finish > 0 ? '+' : '' }}{{parseFloat(item.finish ) }}
            </view>
          </view>
        </mescroll-uni>
      </view>
    </view>
  </view>
</template>

<script>import { getRequest } from '@/utils/net'


import {
  financeEarningsList,userTotal
} from "../../api/";

export default {
  name: "index",
  data() {
    return {
      TOP: uni.getSystemInfoSync().statusBarHeight + 48 + 100,
      list: [], //数据
      tabindex: 0, //
      income:0,//
      wait_income: 0,//待入账
      bonus_limit: 0,//出局额度
      has_bonus_limit: 0,//已拿出局收益
      mescroll: null, //mescroll实例对象
      downOption: {
        use: false, // 是否启用下拉刷新; 默认true
      },
      upOption: {
        textLoading: this.$t("加载中..."),
        textNoMore: this.$t(' 到底啦～ '),
        use: true, // 是否启用上拉加载; 默认true
        auto: true, // 是否在初始化完毕之后自动执行上拉加载的回调; 默认true
        page: {
          num: 0, // 当前页码,默认0,回调之前会加1,即callback(page)会从1开始
          size: 20, // 每页数据的数量
        },
        noMoreSize: 1, //如果列表已无数据,可设置列表的总数量要大于半页才显示无更多数据;避免列表数据过少(比如只有一条数据),显示无更多数据会不好看; 默认5
        empty: {
          use: true,
          icon: "",
          tip: "暂无数据~", // 提示
        }
      },
    }
  },
  onLoad(e) {

  },
  onShow() {
    this.getUserTotal();
    if (this.mescroll) {
      this.list = []; //清空
      this.mescroll.resetUpScroll();
    }
  },
  methods: {
    back() {
				uni.navigateBack();
		},
    getUserTotal(){
      getRequest(userTotal).then(res => {
        if (res.data.code == 0) {
          let data = res.data.data;
          this.income =parseFloat(data.income);
          this.wait_income = parseFloat(data.wait_income) || 0;
          this.bonus_limit = parseFloat(data.bonus_limit);
          this.has_bonus_limit = parseFloat(data.has_bonus_limit);
        }
      })
    },
    //初始化
    mescrollInit(mescroll) {
      this.mescroll = mescroll;
    },
    upCallback(page) {
      let params = {
        page: page.num,
        limit: page.size,
        coin_id:1,
        class:'',
        ex_type:''
      };
      getRequest(financeEarningsList, params).then(res => {
        if (res.data.code == 0) {
          let arr = res.data.data;
          if (arr == null) {
            this.list = [];
            setTimeout(() => {
              this.$nextTick(() => {
                this.mescroll.endSuccess(0)
              })
            }, 500)
          } else {
            //判断对象是否为空es6语法
            if (Object.keys(arr).length < 1) {
              arr = []
            }
            if (page.num === 1) this.list = [];
            this.list = this.list.concat(arr);
            setTimeout(() => {
              this.$nextTick(() => {
                this.mescroll.endSuccess(arr.length)
              })
            }, 500)
          }
        } else {
          this.$nextTick(() => {
            this.mescroll.endErr();
          });
          uni.showToast({
            title: res.data.msg,
            icon: "none"
          });
        }
      })
    },
    //返回
    back() {
      uni.navigateBack({})
    }
  }
}
</script>

<style scoped lang="less">
.Revenue {
  width: 100%;
  height: 100%;
  background: #f5f5f5;

  .topH {
    position: relative;
    padding: 60rpx 180rpx 50rpx;
    background-image: linear-gradient(105.03deg, #59d19f 0.81%, #58cbb4 99.19%);
    overflow: hidden;

    .top-content {
      position: relative;
      z-index: 1;
      display: flex;
      justify-content: space-between;
      align-items: stretch;

      .top-col {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;

        .num-group {
          display: flex;
          flex-direction: column;
          align-items: center;
        }

        .num-value {
          font-size: 56rpx;
          font-weight: 600;
          color: #ffffff;
          line-height: 1.2;
        }

        .num-sub {
          line-height: 44rpx;

          .sub-bracket {
            font-size: 28rpx;
            color: #1c7c5d;
          }

          .sub-name {
            font-size: 24rpx;
            color: #1c7c5d;
          }

          .sub-value {
            font-size: 32rpx;
            font-weight: 600;
            color: #1c7c5d;
          }

          .sub-space {
            font-size: 28rpx;
            color: #1c7c5d;
          }
        }

        .stat-item {
          margin-top: 30rpx;
          .stat-name {
            font-size: 28rpx;
            color: #dff9f2;
          }
        }
      }
    }
  }

  .list {
    flex: 5;
    width: 100%;
    background-color: #fff;
    min-height: 75%;
    height: 100%;
    overflow: hidden;
    .list-title {
      border-bottom: 1px solid #f1f1f1;
      padding-left: 30rpx;
      padding-top: 20rpx;
      font-size: 30rpx;
      font-weight: bold;
    }
    .item {
      border-bottom: 1rpx solid #EEEEEE;
      padding: 15rpx 30rpx;
      margin: 0 10rpx;

      .item-left {
        .left-a {
          font-weight: bold;
          font-size: 30rpx;
        }

        .left-b {
          font-size: 26rpx;
          color: #999999;
        }
      }

      .item-right {
        color: #FF520D;
        font-size: 30rpx;
        font-weight: bold;
      }
    }
  }
}
</style>
