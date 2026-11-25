<template>
  <view class="container">
    <nav-bar title="售后详情" @click-left="$back" fixed>
      <template v-slot:left>
        <image src="/static/components/base-layout/back_black.png" class="leftImg" />
      </template>
    </nav-bar>

    <view class="content">
      <!-- 售后状态 -->
      <view class="status-section">
        <view class="top">
          <image class="img-l" :src="getStatusIcon(afterSaleInfo.status)" />
          <view class="txt-r">
            {{ afterSaleInfo.status_name }}
          </view>
        </view>
        <view class="status-desc" v-if="afterSaleInfo.status === 1">
          商家已同意退货，请尽快填写物流信息
        </view>
        <view class="status-desc" v-else-if="afterSaleInfo.status === 0">
          等待商家审核，请耐心等待
        </view>
        <!-- <view class="status-desc " v-else-if="afterSaleInfo.status === 5">
          原因：{{ afterSaleInfo.about || '' }}
        </view> -->
      </view>

      <!-- 订单信息 -->
      <view class="info-section">
        <view class="section-title">订单信息</view>
        <view class="info-item">
          <view class="info-label">订单编号：</view>
          <view class="info-value">{{ afterSaleInfo.order_sn }}</view>
        </view>
        <view class="info-item">
          <view class="info-label">申请时间：</view>
          <view class="info-value">{{ afterSaleInfo.create_time }}</view>
        </view>
      </view>

      <!-- 商品信息 -->
      <view class="goods-section">
        <view class="section-title">商品信息</view>
        <view class="goods-item" v-for="(goods, index) in afterSaleInfo.return_goods" :key="index">
          <view class="goods-img"
            :style="{ backgroundImage: 'url(' + (goods.goods_image && goods.goods_image.url ? goods.goods_image.url : '') + ')' }">
          </view>
          <view class="goods-details">
            <view class="goods-name">{{ goods.goods_name || '商品信息' }}</view>
            <view class="goods-spec">{{ goods.sku_attr || '' }}</view>
            <view class="price-quantity">
              <view class="goods-price">¥{{ parseFloat(goods.unit_price || 0) }}</view>
              <view class="goods-quantity">x {{ goods.return_quantity || 0 }}</view>
            </view>
          </view>
        </view>
      </view>

      <!-- 售后信息 -->
      <view class="after-sale-section">
        <view class="section-title">售后信息</view>
        <view class="info-item">
          <view class="info-label">售后类型：</view>
          <view class="info-value">{{ afterSaleInfo.type_name }}</view>
        </view>
        <view class="info-item">
          <view class="info-label">退款原因：</view>
          <view class="info-value">{{ afterSaleInfo.return_reason }}</view>
        </view>
        <view class="info-item">
          <view class="info-label">退款金额：</view>
          <view class="info-value amount">¥{{ parseFloat(afterSaleInfo.return_amount) }}</view>
        </view>
        <view class="info-item" v-if="afterSaleInfo.return_desc">
          <view class="info-label">退款说明：</view>
          <view class="info-value">{{ afterSaleInfo.return_desc }}</view>
        </view>
        <view class="info-item" v-if="afterSaleInfo.return_images && afterSaleInfo.return_images.length > 0">
          <view class="info-label">上传凭证：</view>
          <view class="proof-images">
            <view class="proof-item" v-for="(img, index) in afterSaleInfo.return_images" :key="index"
              @click="previewImage(index)">
              <image :src="img.url" class="proof-image"></image>
            </view>
          </view>
        </view>
        <view class="info-item" v-if="afterSaleInfo.about">
          <view class="info-label">审核说明：</view>
          <view class="info-value amount">{{ afterSaleInfo.about }}</view>
        </view>
      </view>

      <!-- 退货地址 -->
      <view class="return-address-section" v-if="afterSaleInfo.return_address">
        <view class="section-title">退货地址</view>
        <view class="info-item">
          <view class="info-label">收货人：</view>
          <view class="info-value">{{ afterSaleInfo.return_address.name }}</view>
        </view>
        <view class="info-item">
          <view class="info-label">联系电话：</view>
          <view class="info-value">{{ afterSaleInfo.return_address.phone }}</view>
        </view>
        <view class="info-item">
          <view class="info-label">退货地址：</view>
          <view class="info-value">
            {{ afterSaleInfo.return_address.province }}{{ afterSaleInfo.return_address.city }}{{
              afterSaleInfo.return_address.district }}{{ afterSaleInfo.return_address.address }}
          </view>
        </view>
      </view>

      <!-- 物流信息 -->
      <view class="logistics-section" v-if="afterSaleInfo.return_express">
        <view class="section-title">物流信息</view>
        <view class="info-item">
          <view class="info-label">物流公司：</view>
          <view class="info-value">{{ afterSaleInfo.return_express.express_company }}</view>
        </view>
        <view class="info-item">
          <view class="info-label">物流单号：</view>
          <view class="info-value">{{ afterSaleInfo.return_express.express_no }}</view>
        </view>
        <view class="info-item">
          <view class="info-label">提交时间：</view>
          <view class="info-value">{{ afterSaleInfo.return_express.create_time }}</view>
        </view>
      </view>

      <!-- 操作按钮 -->
      <view class="foot" v-if="shouldShowFillLogistics">
        <view class="btns1 secondaryBtn" @click="fillLogistics">
          填写物流信息
        </view>
      </view>
    </view>
  </view>
</template>

<script>
import { returnInfo } from "../../api/";
import { getRequest } from '@/utils/net'

export default {
  data() {
    return {
      afterSaleId: 0,
      afterSaleInfo: {
        id: 0,
        order_sn: "",
        type: 0,
        type_text: "",
        status: 0,
        status_text: "",
        create_time: "",
        refund_amount: "0.00",
        refund_reason: "",
        refund_description: "",
        proof_images: [],
        return_goods: [],
        return_express: null,
        return_address: null,
        about: ""
      }
    };
  },
  computed: {
    shouldShowFillLogistics() {
      // 状态1-待退货时才显示填写物流按钮
      return this.afterSaleInfo.status === 1;
    }
  },
  onLoad(e) {
    this.afterSaleId = e.id;
  },
  onShow() {
    if (this.afterSaleId) {
      this.getAfterSaleDetail();
    }
  },
  methods: {
    getAfterSaleDetail() {
      uni.showLoading({
        title: '加载中...'
      });

      getRequest(returnInfo, {
        return_id: this.afterSaleId
      }).then(res => {
        uni.hideLoading();
        if (res.data.code === 0) {
          const data = res.data.data;
          this.afterSaleInfo = {
            id: data.id,
            order_sn: data.order_sn,
            type: data.return_type,
            type_name: data.type_name,
            status: data.status,
            status_name: data.status_name,
            create_time: data.create_time,
            return_amount: data.return_amount,
            return_reason: data.return_reason,
            return_desc: data.return_desc,
            return_images: data.return_images,
            return_goods: data.return_goods || [],
            return_express: data.return_express,
            return_address: data.return_address || null,
            about: data.about || ''
          };
        } else {
          uni.showToast({
            title: res.data.msg || "获取详情失败",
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

    getStatusIcon(status) {
      // 0-待处理，1-待退货，2-待退款，3-退款中，4-已完成，5-已拒绝，6-已取消
      switch (status) {
        case 0:
          return '/static/icon/wait.png'; // 待处理
        case 1:
          return '/static/icon/wait.png'; // 待退货
        case 2:
          return '/static/icon/wait.png'; // 待退款
        case 3:
          return '/static/icon/wait.png'; // 退款中
        case 4:
          return '/static/icon/success.png'; // 已完成
        case 5:
          return '/static/icon/fail.png'; // 已拒绝
        case 6:
          return '/static/icon/fail.png'; // 已取消
        default:
          return '/static/icon/wait.png';
      }
    },
    previewImage(index) {
      if (this.afterSaleInfo.return_images && this.afterSaleInfo.return_images.length > 0) {
        const urls = this.afterSaleInfo.return_images.map(img => img.url);
        uni.previewImage({
          urls: urls,
          current: index
        });
      }
    },
    fillLogistics() {
      uni.navigateTo({
        url: `/pages/postsale/logistics?id=${this.afterSaleId}`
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
  padding-top: 0;
  padding-bottom: 150rpx;
}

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
    margin-top: 20rpx;
    margin-bottom: 10rpx;
  }
}

.info-section,
.goods-section,
.after-sale-section,
.logistics-section,
.return-address-section {
  background-color: #fff;
  border-radius: 12rpx;
  padding: 20rpx;
  margin-bottom: 20rpx;

  .section-title {
    font-size: 28rpx;
    font-weight: 500;
    color: #333;
    margin-bottom: 20rpx;
    padding-bottom: 12rpx;
    border-bottom: 2rpx solid #f0f0f0;
  }

  .info-item {
    display: flex;
    margin-bottom: 16rpx;

    &:last-child {
      margin-bottom: 0;
    }

    .info-label {
      width: 120rpx;
      font-size: 24rpx;
      color: #666;
      flex-shrink: 0;
    }

    .info-value {
      flex: 1;
      font-size: 24rpx;
      color: #333;
      word-break: break-all;

      &.amount {
        color: #FA4734;
        font-weight: 500;
      }

      &.agreed {
        color: #155724;
      }

      &.rejected {
        color: #721c24;
      }
    }
  }
}

.goods-section {
  .goods-item {
    display: flex;
    align-items: center;
    padding: 16rpx 0;
    border-bottom: 2rpx solid #f0f0f0;

    &:first-child {
      padding-top: 0;
    }

    &:last-child {
      padding-bottom: 0;
      border-bottom: none;
    }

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

.after-sale-section {
  .proof-images {
    display: flex;
    flex-wrap: wrap;

    .proof-item {
      width: 120rpx;
      height: 120rpx;
      margin-right: 16rpx;
      margin-bottom: 16rpx;

      .proof-image {
        width: 100%;
        height: 100%;
        border-radius: 8rpx;
      }
    }
  }
}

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
  justify-content: flex-end;
  align-items: center;
  border-top: 2rpx solid #f1f1f1;

  .btns1 {
    width: 7.5em;
    margin: 20rpx 30rpx;
    padding: 4rpx 10rpx;
    text-align: center;
    border-radius: 80rpx;
    background: #067a6d;
    border: 1px solid #067a6d;
    color: #ffffff;
  }
}
</style>