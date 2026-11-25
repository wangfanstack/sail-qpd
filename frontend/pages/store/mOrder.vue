<template>
  <view style="height: 100%">
    <view class="order-wrap">
      <nav-bar title="会员订单" @click-left="$back">
        <template v-slot:left>
          <image src="/static/components/base-layout/back_black.png" class="leftImg" />
        </template>
      </nav-bar>
      <view class="header">
        <view :class=" curIndex==itm.id?'u-red-color':''" v-for="(itm,index) in tabs" :key="index" @click="tab(itm)">{{itm.tit}}</view>
      </view>
      <view class="ag-ct query-cell">
        <view class="type-box ">
          <input type="text" style="width: 234px" placeholder="请输入UID或者手机号" v-model="keyword" maxlength="30" />
        </view>
        <view class="btn-query defaultBtn" @click="goQuery">
          查询
        </view>
      </view>
      <view class="box">
        <swiper class="body" :current="curIndex" @change="swiperChange" :duration="show?'300':'0'">
          <swiper-item v-for="(itm, ind) in tabs" :key="ind">
            <mescroll-item class="mesItem" v-if="curIndex == itm.id" :i="ind" :index="curIndex" :Dates="Dates" :keyword="keyword" :searchNum="searchNum"></mescroll-item>
          </swiper-item>
        </swiper>
      </view>
    </view>
    <uni-popup ref="task" type="center" :mask-click="true">
      <view class="tipPup">
        <view class="tipPup-top-nl">温馨提示</view>
        <view class="tipPup-center u-text-center">
          <view>是否确认使用?</view>
        </view>
        <view class="tipPup-btn">
          <view class="tipPup-btn tipPup-cancel" @tap="closePop">取消</view>
          <view class="tipPup-btn tipPup-confirm" @tap="operate()">确认</view>
        </view>
      </view>
    </uni-popup>
  </view>

</template>

<script>
import {
  storeOrderUse,

} from "../../api";
import MescrollItem from "./mescroll.vue";
import { postRequest } from '@/utils/net'

export default {
  components: {
    MescrollItem
  },

  data() {
    return {
      //订单状态（-1全部，0未付款 1已付款待审核 2已付款待发货 3已发货 4已收货）
      tabs: [
        {tit: "全部", id: 0},
        {tit: "待使用", id: 1},
        {tit: "已使用", id: 2},
      ],
      curIndex: 0,
      show: false,
      popShow: false,
      info: {},
      opType: 0,
      Dates:'',
      keyword: "",
      searchNum: 0,
    }
  },
  onShow(){
    setTimeout(()=>{
      this.Dates = ""+Date.parse(new Date())+"";
    },1)
  },
  onLoad(e) {
    this.curIndex = parseInt(e.type || 0);

    // 接收子页面的传值
    uni.$on("globleEvent", (e) => {
      if (e.popShow) {
        this.info = e.info;
        this.showPop();
      }
    })
  },

  // onHide(){
  // 	uni.$off('globleEvent'); //停止子页面传值监听
  // },

  onUnload(){
    uni.$off('globleEvent'); //停止子页面传值监听
  },

  onBackPress(options){
    if (options.from === 'navigateBack') return false;
    this.back();
    return true;
  },

  methods: {

    showPop() {
      this.$refs.task.open();
    },
    closePop() {
      this.$refs.task.close();
    },

    // 轮播菜单
    swiperChange(e) {
      this.curIndex = e.detail.current;
      this.show = true;
    },

    // 切换菜单
    tab(e) {
      this.curIndex = e.id;
      this.show = false;
    },

    operate() {
      postRequest(storeOrderUse, {order_id: this.info.id}).then(({data: {code, data, msg}}) => {
        if (code === 0) {
          uni.showToast({
            title: "使用成功",
          })
          this.closePop();

          setTimeout(() => {
            uni.redirectTo({
              url: "/pages/store/mOrder?type="+this.curIndex
            })
          }, 500)

        } else {
          uni.showToast({
            title: msg,
            icon: "none",
          });
        }
      });
    },
    goQuery(){
      this.searchNum++;
    }
  }
}
</script>

<style lang="less">
.order-wrap{
  display: flex;
  flex-direction: column;
  height: 100%;
  overflow-y: hidden;
}
.box{
  height: 100%;
  overflow-y: auto;
  flex: 5;
}
.header{
  padding: 20rpx 0;
  background-color: #fff;
  display: flex;
  justify-content: space-around;
  align-items: center;
  border-bottom: 1px solid #f5f5f5;
}
.body{
  height: 100%;
}
.popbg{
  background-color: rgba(0, 0, 0, .4);
  position: fixed;
  top: 0;
  bottom: 0;
  left: 0;
  right: 0;
  z-index: 999;
  .tipPop{
    width: 70%;
    background-color: #fff;
    border-radius: 20rpx;
    position: fixed;
    top: 40%;
    left: 15%;
    .tit{
      padding: 20rpx 0;
      text-align: center;
      font-size: 36rpx;
      font-weight: 700;
    }
    .txt{
      padding: 20rpx 0;
      border-bottom: 2rpx solid #f1f1f1;
      text-align: center;
    }
    .btnBox{
      padding: 20rpx 0;
      display: flex;
      justify-content: space-between;
      align-items: center;
      .btn{
        width: 50%;
        text-align: center;
      }
      .bline{
        height: 40rpx;
        border-left: 2rpx solid #f1f1f1;
      }
    }
  }
}
.query-cell {
  padding: 20rpx 20rpx 0rpx;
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
</style>
