<template>
  <view class="container">
    <nav-bar title="填写物流信息" @click-left="$back" fixed>
      <template v-slot:left>
        <image src="/static/components/base-layout/back_black.png" class="leftImg" />
      </template>
    </nav-bar>
    
    <view class="content">
      <!-- 状态提示 -->
      <view class="status-section">
        <view class="top">
          <image class="img-l" src="/static/icon/wait.png" />
          <view class="txt-r">等待填写物流</view>
        </view>
        <view class="status-desc">
          商家已同意退货，请填写退货物流信息
        </view>
      </view>
      
      <!-- 物流信息表单 -->
      <view class="form-section">
        <view class="section-title">物流信息</view>
        
        <view class="info-item">
          <view class="info-label">物流公司</view>
          <view class="info-control">
            <picker 
              :range="logisticsCompanies" 
              :value="selectedCompanyIndex" 
              @change="handleCompanyChange"
              class="picker"
            >
              <view class="picker-content">
                <text :class="{'placeholder': selectedCompanyIndex === 0}">{{selectedCompany}}</text>
                <image class="arrow-img" src="/static/icon/arrow-right.png" />
              </view>
            </picker>
          </view>
        </view>
        
        <view class="info-item">
          <view class="info-label">物流单号</view>
          <view class="info-control">
            <input 
              v-model="trackingNumber" 
              placeholder="请输入物流单号" 
              class="input"
            />
          </view>
        </view>
      </view>
      
      <!-- 温馨提示 -->
      <view class="tips-section">
        <view class="section-title">温馨提示</view>
        <view class="tips-content">
          <view class="tips-item">1. 请确保填写的物流信息准确无误</view>
          <view class="tips-item">2. 填写完成后，商家将根据物流信息确认收货</view>
          <view class="tips-item">3. 如有疑问，请联系客服</view>
        </view>
      </view>
    </view>
    
    <!-- 底部提交按钮 -->
    <view class="foot">
      <view class="btns1 secondaryBtn" @click="submitLogistics">提交物流信息</view>
    </view>
  </view>
</template>

<script>
  import { expressSubmit } from "../../api/";
import { postRequest } from '@/utils/net'
  
  export default {
    data() {
      return {
        afterSaleId: 0,
        selectedCompanyIndex: 0,
        trackingNumber: "",
        logisticsCompanies: [
          "请选择物流公司",
          "顺丰速运",
          "中通快递",
          "申通快递",
          "圆通快递",
          "韵达快递",
          "百世快递",
          "京东物流",
          "邮政快递",
          "EMS",
          "德邦快递",
          "跨越速运",
          "其他"
        ]
      };
    },
    computed: {
      selectedCompany() {
        return this.logisticsCompanies[this.selectedCompanyIndex];
      }
    },
    onLoad(e) {
      this.afterSaleId = e.id;
    },
    methods: {
      handleCompanyChange(e) {
        this.selectedCompanyIndex = e.detail.value;
      },
      submitLogistics() {
        // 验证表单
        if (this.selectedCompanyIndex === 0) {
          uni.showToast({
            title: "请选择物流公司",
            icon: "none"
          });
          return;
        }
        
        if (!this.trackingNumber.trim()) {
          uni.showToast({
            title: "请输入物流单号",
            icon: "none"
          });
          return;
        }
        
        // 提交物流信息
        uni.showLoading({
          title: "提交中...",
          mask: true
        });
        
        const params = {
          return_id: this.afterSaleId,
          express_company: this.selectedCompany,
          express_no: this.trackingNumber
        };
        
        postRequest(expressSubmit, params).then(res => {
          uni.hideLoading();
          if (res.data.code === 0) {
            uni.showToast({
              title: "物流信息提交成功",
              icon: "success"
            });
            
            setTimeout(() => {
              uni.navigateBack();
            }, 1500);
          } else {
            uni.showToast({
              title: res.data.msg || "提交失败",
              icon: "none"
            });
          }
        }).catch(err => {
          uni.hideLoading();
          uni.showToast({
            title: "网络错误，请重试",
            icon: "none"
          });
        });
      }
    }
  };
</script>

<style lang="less">
  .container {
    min-height: 100vh;
    background-color: #f5f5f5;
  }
  
  .content {
    padding: 20rpx;
    padding-bottom: 150rpx;
  }
  
  // 状态区域
  .status-section {
    padding: 30rpx 0;
    text-align: center;
    
    .top {
      display: flex;
      justify-content: center;
      align-items: center;
      
      .img-l {
        width: 44rpx;
        height: 44rpx;
      }
      
      .txt-r {
        margin: 0 0 0 20rpx;
        color: #FA4734;
        font-size: 40rpx;
        font-weight: 700;
        line-height: 2;
      }
    }
    
    .status-desc {
      font-size: 24rpx;
      color: #666;
      text-align: center;
      padding: 0 40rpx;
      margin-top: 10rpx;
    }
  }
  
  // 表单区域
  .form-section {
    background-color: #fff;
    border-radius: 12rpx;
    padding: 30rpx;
    margin-bottom: 24rpx;
    box-shadow: 0 2rpx 10rpx rgba(0, 0, 0, 0.05);
    
    .section-title {
      font-size: 30rpx;
      font-weight: 600;
      color: #333;
      margin-bottom: 28rpx;
      padding-bottom: 16rpx;
      border-bottom: 2rpx solid #f0f0f0;
    }
    
    .info-item {
      display: flex;
      align-items: center;
      margin-bottom: 28rpx;
      
      &:last-child {
        margin-bottom: 0;
      }
      
      .info-label {
        width: 140rpx;
        font-size: 28rpx;
        color: #666;
        flex-shrink: 0;
      }
      
      .info-control {
        flex: 1;
        position: relative;
        
        .picker-content {
          display: flex;
          align-items: center;
          justify-content: flex-end;
          font-size: 28rpx;
          color: #333;
          padding: 16rpx 0;
          
          .placeholder {
            color: #999;
          }
          
          .arrow-img {
            width: 28rpx;
            height: 28rpx;
            margin-left: 12rpx;
            flex-shrink: 0;
          }
        }
        
        .input {
          width: 100%;
          font-size: 28rpx;
          color: #333;
          text-align: right;
        }
      }
    }
  }
  
  // 提示区域
  .tips-section {
    background-color: #fff;
    border-radius: 12rpx;
    padding: 30rpx;
    box-shadow: 0 2rpx 10rpx rgba(0, 0, 0, 0.05);
    
    .section-title {
      font-size: 30rpx;
      font-weight: 600;
      color: #333;
      margin-bottom: 20rpx;
      padding-bottom: 16rpx;
      border-bottom: 2rpx solid #f0f0f0;
    }
    
    .tips-content {
      .tips-item {
        font-size: 26rpx;
        color: #666;
        margin-bottom: 16rpx;
        line-height: 1.5;
        
        &:last-child {
          margin-bottom: 0;
        }
      }
    }
  }
  
  // 底部按钮
  .foot {
    padding-bottom: 20rpx;
    padding-bottom: constant(safe-area-inset-bottom);
    padding-bottom: env(safe-area-inset-bottom);
    background-color: #fff;
    position: fixed;
    bottom: 0;
    left: 0;
    right: 0;
    z-index: 9;
    display: flex;
    justify-content: center;
    align-items: center;
    border-top: 2rpx solid #f1f1f1;

    .btns1 {
      width: 90%;
      margin: 20rpx 30rpx;
      padding: 16rpx 0;
      text-align: center;
      border-radius: 80rpx;
      background: #067a6d;
      border: 1px solid #067a6d;
      color: #ffffff;
      font-size: 32rpx;
      font-weight: 500;
    }
  }
</style>