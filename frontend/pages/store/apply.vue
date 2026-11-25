<template>
  <view class="activate-page">
    <uni-nav-bar title="申请门店" left-icon="back" @click-left="back"></uni-nav-bar>
    <view class="main-panel">
      <view class="line-bar sp-bw ag-ct">
        <view class="title">门店名称</view>
        <input class="r-tx" type="text" maxlength="50" placeholder="请输入门店名称" placeholder-class="r-tx"
               v-model="serviceName">
      </view>
      <view class="line-bar sp-bw ag-ct">
        <view class="title">联系人</view>
        <input class="r-tx" type="text" maxlength="21" placeholder="请输入联系人姓名" placeholder-class="r-tx"
               v-model="uName">
      </view>
      <view class="line-bar sp-bw ag-ct">
        <view class="title">联系电话</view>
        <input class="r-tx" type="number" placeholder="请输入联系电话" placeholder-class="r-tx" v-model="uTel">
      </view>
      <view class="addr-bar sp-bw">
        <view class="addr-title lh-1">联系地址:</view>
        <textarea class="addr-area" placeholder="请输入详细地址" placeholder-class="gray-word" cols="30" rows="2"
                  v-model="addr"></textarea>
      </view>
      <view v-if="storeData&&storeData.active ==-2">
        <view class="do-btn tx-ct" @tap="doAdd" >重新申请</view>
        <view class="u-price-color u-font-32 u-p-t-50">审核未通过：{{storeData.about || ''}}</view>
      </view>
      <view class="do-btn-disabled tx-ct" v-else-if="storeData&&storeData.active_name">{{storeData.active_name}}</view>
      <view class="do-btn tx-ct" @tap="doAdd"  v-else>立即申请</view>
    </view>
  </view>
</template>

<script>
import {storeAdd, storeInfo} from "../../api";
import { getRequest, postRequest } from '@/utils/net'

export default {
  data() {
    return {
      serviceName: '',
      uName: '',
      uTel: '',
      addr: '',
      storeData:{},
    }
  },
  onShow() {
    this.getStoreInfo();
  },
  methods: {
    // 获取门店信息
    getStoreInfo() {
      getRequest(storeInfo).then(res => {
        if (res.data.code == 0) {
          if(res.data.data!=null){
            this.storeData = res.data.data.info;
            if(this.storeData){
              this.serviceName = this.storeData.store_name;
              this.uName = this.storeData.contact_name;
              this.uTel = this.storeData.contact_mobile;
              this.addr = this.storeData.address;
              this.level = this.storeData.level;
            }
          }
        } else {
          uni.showToast({
            title: res.data.msg,
            icon: "none"
          });
        }
      })
    },
    //提交申请代理
    doAdd() {
      if (this.serviceName == '') {
        uni.showToast({title: '请输入门店名称', icon: 'none'});
        return;
      }
      if (this.uName == '') {
        uni.showToast({title: '请输入联系人', icon: 'none'});
        return;
      }
      if (this.uTel == '') {
        uni.showToast({title: '请输入联系电话', icon: 'none'});
        return;
      }
      let re = /^1\d{10}$/;
      if (!re.test(this.uTel)) {
        uni.showToast({title: '手机号格式不正确', icon: 'none'});
        return;
      }
      if (this.addr == '') {
        uni.showToast({title: '请输入详细地址', icon: 'none'});
        return;
      }

      let param = {
        store_name: this.serviceName,
        contact_name: this.uName,
        contact_mobile: this.uTel,
        address: this.addr,
      }
      postRequest(storeAdd, param, true).then(res => {
        uni.hideLoading();
        if (res.data.code == 0) {
          uni.showToast({
            title: "申请成功，请耐心等待审核"
          });
          this.getStoreInfo();
        } else {
          uni.showToast({
            title: res.data.msg,
            icon: "none",
          });
        }

      })
    },
    //返回
    back() {
      uni.navigateBack({})
    },
  }
}
</script>

<style lang="less" scoped>

.activate-page {
  .leftImg {
    width: 40rpx;
    height: 40rpx;
  }

  .main-panel {
    margin: 30rpx auto;
    padding: 0 32rpx 60rpx;
    width: 690rpx;
    box-sizing: border-box;
    border-radius: 14rpx;
    background: #fff;

    .line-bar {
      padding: 46rpx 4rpx 10rpx;
      border-bottom: 1px solid #ddd;
    }

    .title {
      flex-shrink: 0;
      font-size: 30rpx;
      line-height: 1;
    }


    .r-tx {
      font-size: 30rpx;
      text-align: right
    }

    .gray-word {
      font-size: 30rpx;
      color: #c3c3c3;
      text-align: right;
    }


    .do-btn {
      margin: 30rpx auto 0;
      width: 566rpx;
      height: 80rpx;
      line-height: 80rpx;
      font-size: 32rpx;
      color: @whiteColor;
      background: @mainColor;
      border-radius: 80rpx;

    }

    .do-btn-disabled {
      margin: 30rpx auto 0;
      width: 566rpx;
      height: 80rpx;
      line-height: 80rpx;
      font-size: 32rpx;
      color: @whiteColor;
      background: #989a9c;
      border-radius: 80rpx;

    }


    .addr-bar {
      overflow: hidden;
      padding-top: 50rpx;
      height: 180rpx;
      box-sizing: border-box;
    }

    .addr-area {
      height: 130rpx;
      text-align: right;
    }

    .addr-title {
      width: 6em;
      font-size: 30rpx;
      line-height: normal;
    }
  }
}
</style>
