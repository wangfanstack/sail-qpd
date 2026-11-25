<template>
  <view class="container">
    <nav-bar title="申请售后" @click-left="$back" fixed>
      <template v-slot:left>
        <image src="/static/components/base-layout/back_black.png" class="leftImg" />
      </template>
    </nav-bar>
    
    <view class="content">
      <!-- 订单信息 -->
      <view class="order-info">
        <view class="order-item">
          <view class="order-label">订单编号：</view>
          <view class="order-value">{{orderInfo.order_sn}}</view>
        </view>
        <view class="order-item">
          <view class="order-label">下单时间：</view>
          <view class="order-value">{{orderInfo.create_time}}</view>
        </view>
      </view>
      
      <!-- 商品信息 -->
      <view class="goods-info">
        <view class="goods-item" v-for="(item, index) in orderInfo.order_goods" :key="index">
          <view class="goods-img" :style="{backgroundImage: 'url('+(item.goods_image && item.goods_image.url ? item.goods_image.url : '')+')'}"></view>
          <view class="goods-details">
            <view class="goods-name">{{item.goods_name}}</view>
            <view class="goods-spec">{{item.key_name}}</view>
            <view class="price-quantity">
              <view class="goods-price">¥{{parseFloat(item.price)}}</view>
              <view class="goods-quantity">x {{item.quantity}}</view>
            </view>
          </view>
        </view>
      </view>
      
      <!-- 售后类型 -->
      <view class="after-sale-type">
        <view class="section-title">售后类型</view>
        <view class="type-list">
          <view 
            class="type-item" 
            :class="{ active: afterSaleType === item.value }"
            @click="afterSaleType = item.value"
            v-for="(item, index) in returnTypes" 
            :key="index"
          >
            <view class="type-name">{{item.label}}</view>
          </view>
        </view>
      </view>
      
      <!-- 退款原因 -->
      <view class="refund-reason">
        <view class="section-title">退款原因</view>
        <view class="reason-list">
          <view 
            class="reason-item" 
            :class="{ active: refundReason === item.value }"
            @click="selectRefundReason(item.value)"
            v-for="(item, index) in reasonOptions" 
            :key="index"
          >
            <view class="radio-box" :class="{ active: refundReason === item.value }">
              <view class="radio-inner" v-if="refundReason === item.value"></view>
            </view>
            <view class="reason-text">{{item.label}}</view>
          </view>
        </view>
      </view>
      
      <!-- 退款金额 -->
      <view class="refund-amount">
        <view class="section-title">退款金额</view>
        <view class="amount-input">
          <text class="amount-symbol">¥</text>
          <input 
            type="number" 
            v-model="refundAmount"
            :placeholder="` 请输入退款金额(最多可退¥${parseFloat(orderInfo.finish)})`"
            class="amount-input-box"
            disabled="true"
          />
        </view>
      </view>
      
      <!-- 退款说明 -->
      <view class="refund-description">
        <view class="section-title">退款说明</view>
        <textarea 
          v-model="refundDescription" 
          placeholder="请详细描述退款原因" 
          class="description-input"
          maxlength="200"
        ></textarea>
        <view class="description-count">{{refundDescription.length}}/200</view>
      </view>
      
      <!-- 上传凭证 -->
      <view class="upload-proof">
        <view class="section-title">上传凭证</view>
        <new-upload-image @upload="handleUpload" />
      </view>
      
      <!-- 提交按钮 -->
      <view class="submit-btn secondaryBtn" @click="submitAfterSale">提交申请</view>
    </view>
  </view>
</template>

<script>
  import { returnApplyPage, returnApply } from "../../api/";
  import newUploadImage from "../../components/upload-pic/new-upload-image.vue";
import { getRequest, postRequest } from '@/utils/net'
  export default {
    components: {
      newUploadImage
    },
    data() {
      return {
        orderId: 0,
        orderInfo: {
          order_sn: "",
          create_time: "",
          status: 0,
          order_goods: [],
          finish: "0.00"
        },
        afterSaleType: 1, // 1: 仅退款, 2: 退货退款
        refundReason: "",
        refundAmount: "",
        refundDescription: "",
        proofImages: [], // 完整路径，用于前端显示
        returnImages: [], // 后端存储路径，用于提交
        returnTypes: [],
        reasonOptions: []
      };
    },
    onLoad(e) {
      this.orderId = e.id;
      this.getApplyPageData();
    },
    methods: {
      getApplyPageData() {
        uni.showLoading({
          title: '加载中...'
        });
        
        getRequest(returnApplyPage, {
          order_id: this.orderId
        }).then(res => {
          uni.hideLoading();
          if (res.data.code === 0) {
            const data = res.data.data;
            this.orderInfo = {
              order_sn: data.order_info.order_sn || "",
              create_time: data.order_info.create_time || "",
              finish: data.order_info.finish || "0.00",
              order_goods: data.order_goods || [],
              status: data.order_info.status || 0
            };
            
            // 设置退货方式选项
            this.returnTypes = data.return_types || [];
            
            // 设置退货原因选项
            this.reasonOptions = (data.return_reasons || []).map(reason => ({
              label: reason,
              value: reason
            }));
            
            // 设置默认退款金额（订单金额）
            this.refundAmount = data.order_info.finish || "0.00";
          } else {
            uni.showToast({
              title: res.data.msg || "获取数据失败",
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
      },
      selectAfterSaleType(type) {
        this.afterSaleType = type;
      },
      selectRefundReason(reason) {
        this.refundReason = reason;
      },
      // 处理图片上传
      handleUpload(images, returnImages) {
        this.proofImages = images;
        this.returnImages = returnImages;
      },
      submitAfterSale() {
        // 验证表单
        if (!this.refundReason) {
          uni.showToast({
            title: "请选择退款原因",
            icon: "none"
          });
          return;
        }
        
        // 提交售后申请
        uni.showLoading({
          title: "提交中..."
        });
        
        const params = {
          order_id: this.orderId,
          return_type: this.afterSaleType,
          return_reason: this.refundReason,
          return_desc: this.refundDescription,
          return_images: this.returnImages,
          goods_list: JSON.stringify(this.orderInfo.order_goods.map(goods => ({
            order_goods_id: goods.id,
            num: goods.quantity
          })))
        };
        
        postRequest(returnApply, params).then(res => {
          uni.hideLoading();
          if (res.data.code === 0) {
            uni.showToast({
              title: "提交成功",
              icon: "success"
            });
            
            setTimeout(() => {
              uni.redirectTo({
                url: '/pages/postsale/list'
              });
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
  }
  
  .order-info {
    background-color: #fff;
    border-radius: 12rpx;
    padding: 16rpx;
    margin-bottom: 16rpx;
    
    .order-item {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 8rpx;
      
      &:last-child {
        margin-bottom: 0;
      }
      
      .order-label {
        font-size: 24rpx;
        color: #666;
      }
      
      .order-value {
        font-size: 24rpx;
        color: #333;
        font-weight: 500;
      }
    }
  }
  
  .goods-info {
    background-color: #fff;
    border-radius: 12rpx;
    padding: 20rpx;
    margin-bottom: 20rpx;
    
    .goods-item {
      display: flex;
      align-items: center;
      
      .goods-img {
        width: 140rpx;
        height: 140rpx;
        background-size: cover;
        background-position: center;
        border-radius: 8rpx;
        margin-right: 20rpx;
      }
      
      .goods-details {
        flex: 1;
        
        .goods-name {
          font-size: 28rpx;
          color: #333;
          margin-bottom: 8rpx;
          overflow: hidden;
          text-overflow: ellipsis;
          display: -webkit-box;
          -webkit-box-orient: vertical;
          -webkit-line-clamp: 2;
        }
        
        .goods-spec {
          font-size: 24rpx;
          color: #999;
          margin-bottom: 8rpx;
        }
        
        .price-quantity {
          display: flex;
          justify-content: space-between;
          align-items: center;
          
          .goods-price {
            font-size: 26rpx;
            color: #FA4734;
            font-weight: 500;
          }
          
          .goods-quantity {
            font-size: 24rpx;
            color: #666;
          }
        }
      }
    }
  }
  
  .after-sale-type {
    background-color: #fff;
    border-radius: 12rpx;
    padding: 20rpx;
    margin-bottom: 20rpx;
    
    .section-title {
      font-size: 28rpx;
      color: #333;
      font-weight: 500;
      margin-bottom: 20rpx;
    }

    .type-list {
      display: flex;

      .type-item {
        width: 300rpx;
        border: 2rpx solid #e0e0e0;
        border-radius: 8rpx;
        padding: 16rpx;
        margin: 0 10rpx 16rpx;
        text-align: center;

        &.active {
          border-color: #FA4734;
          background-color: rgba(250, 71, 52, 0.05);
        }

        .type-name {
          font-size: 26rpx;
          color: #333;
          font-weight: 500;
        }
      }
    }
  }
  
  .refund-reason {
    background-color: #fff;
    border-radius: 12rpx;
    padding: 20rpx;
    margin-bottom: 20rpx;
    
    .section-title {
      font-size: 28rpx;
      color: #333;
      font-weight: 500;
      margin-bottom: 20rpx;
    }
    
    .reason-list {
      display: flex;
      flex-wrap: wrap;
      
      .reason-item {
        display: flex;
        align-items: center;
        width: 50%;
        padding: 16rpx 0;
        
        &.active {
          .reason-text {
            color: #FA4734;
          }
        }
        
        .radio-box {
          width: 32rpx;
          height: 32rpx;
          border: 2rpx solid #ddd;
          border-radius: 50%;
          margin-right: 16rpx;
          display: flex;
          align-items: center;
          justify-content: center;
          
          &.active {
            border-color: #FA4734;
          }
          
          .radio-inner {
            width: 20rpx;
            height: 20rpx;
            background-color: #FA4734;
            border-radius: 50%;
          }
        }
        
        .reason-text {
          font-size: 24rpx;
          color: #333;
          flex: 1;
        }
      }
    }
  }
  
  .refund-amount {
    background-color: #fff;
    border-radius: 12rpx;
    padding: 20rpx;
    margin-bottom: 20rpx;
    
    .section-title {
      font-size: 28rpx;
      color: #333;
      font-weight: 500;
      margin-bottom: 20rpx;
    }
    
    .amount-input {
      display: flex;
      align-items: center;
      margin-bottom: 12rpx;
      
      .amount-symbol {
        font-size: 32rpx;
        color: #333;
        font-weight: 500;
        margin-right: 8rpx;
      }
      
      .amount-input-box {
        flex: 1;
        font-size: 32rpx;
        color: #333;
        font-weight: 500;
        border: none;
        outline: none;
        background-color: transparent;
        cursor: default;
      }
      
      .amount-input-box[readonly] {
        background-color: transparent;
        cursor: default;
      }
    }
    
    .amount-tip {
      font-size: 22rpx;
      color: #999;
    }
  }
  
  .refund-description {
    background-color: #fff;
    border-radius: 12rpx;
    padding: 20rpx;
    margin-bottom: 20rpx;
    
    .section-title {
      font-size: 28rpx;
      color: #333;
      font-weight: 500;
      margin-bottom: 20rpx;
    }
    
    .description-input {
      width: 95%;
      height: 160rpx;
      border: 2rpx solid #e0e0e0;
      border-radius: 8rpx;
      padding: 16rpx;
      font-size: 26rpx;
      color: #333;
      resize: none;
      outline: none;
      margin-bottom: 12rpx;
    }
    
    .description-count {
      font-size: 22rpx;
      color: #999;
      text-align: right;
    }
  }
  
  .upload-proof {
    background-color: #fff;
    border-radius: 12rpx;
    padding: 20rpx;
    margin-bottom: 40rpx;
    
    .section-title {
      font-size: 28rpx;
      color: #333;
      font-weight: 500;
      margin-bottom: 20rpx;
    }
  }
  
  .submit-btn {
    width: 100%;
    height: 88rpx;
    color: #fff;
    font-size: 32rpx;
    font-weight: 500;
    border-radius: 44rpx;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 40rpx;
  }
</style>