<template>
  <view class="container">
    <nav-bar title="售后记录" @click-left="$back">
      <template v-slot:left>
        <image src="/static/components/base-layout/back_black.png" class="leftImg" />
      </template>
    </nav-bar>

    <view class="status-tabs">
      <view class="tab-item" :class="{ active: activeTab === 0 }" @click="switchTab(0)">
        全部
      </view>
      <view class="tab-item" :class="{ active: activeTab === 1 }" @click="switchTab(1)">
        待处理
      </view>
      <view class="tab-item" :class="{ active: activeTab === 2 }" @click="switchTab(2)">
        处理中
      </view>
      <view class="tab-item" :class="{ active: activeTab === 3 }" @click="switchTab(3)">
        已完成
      </view>
    </view>

    <view class="content">
      <mescroll-uni :fixed="false" :down="downOption" :up="upOption" @up="upCallback" @init="mescrollInit">
        <view class="after-sale-list">
          <view class="after-sale-item" v-for="(item, index) in afterSaleList" :key="index" @click="goDetail(item.id)">
            <view class="item-header">
              <view class="order-sn">订单编号：{{ item.order_sn }}</view>
              <view class="status" :class="getStatusClass(item.status)">
                {{ item.status_name }}
              </view>
            </view>

            <view class="item-content">
              <view class="goods-info" v-for="(goods, goodsIndex) in item.goods_list" :key="goodsIndex">
                <view class="goods-img"
                  :style="{ backgroundImage: 'url(' + (goods.goods_image && goods.goods_image.url ? goods.goods_image.url : '') + ')' }">
                </view>
                <view class="goods-details">
                  <view class="goods-name">{{ goods.goods_name }}</view>
                  <view class="goods-spec">{{ goods.sku_name }}</view>
                  <view class="price-quantity">
                    <view class="goods-price">¥{{ parseFloat(goods.price) }}</view>
                    <view class="goods-quantity">x {{ goods.quantity }}</view>
                  </view>
                </view>
              </view>

              <view class="after-sale-info">
                <view class="info-item">
                  <view class="info-label">售后类型：</view>
                  <view class="info-value">{{ item.type_name }}</view>
                </view>
                <view class="info-item">
                  <view class="info-label">申请时间：</view>
                  <view class="info-value">{{ item.create_time }}</view>
                </view>
                <view class="info-item">
                  <view class="info-label">退款金额：</view>
                  <view class="info-value amount">¥{{ parseFloat(item.return_amount) }}</view>
                </view>
              </view>
            </view>

            <view class="item-footer" v-if="item.status === 1">
              <view class="action-btn" @click.stop="fillLogistics(item.id)">
                填写物流
              </view>
            </view>
          </view>
        </view>
      </mescroll-uni>
    </view>
  </view>
</template>

<script>
import { returnList } from "../../api/";
import { getRequest } from '@/utils/net'

export default {
  data() {
    return {
      activeTab: 0,
      afterSaleList: [],
      mescroll: null, //mescroll实例对象
      downOption: {
        use: false, // 禁用下拉刷新
      },
      upOption: {
        use: true, // 启用上拉加载
        auto: true, // 初始化后自动加载
        page: {
          num: 0, // 当前页码,默认0,回调之前会加1
          size: 10 // 每页数据的数量
        },
        noMoreSize: 1, // 如果列表已无数据,设置列表的总数量要大于半页才显示无更多数据
        empty: {
          tip: '暂无售后记录', // 空数据提示
        }
      }
    };
  },
  onShow() {
    this.refreshList();
  },
  onBackPress(options) {
    if (options.from === 'navigateBack') return false;
    uni.reLaunch({
      url: '/pages/my/my'
    });
    return true;
  },
  methods: {
    mescrollInit(mescroll) {
      this.mescroll = mescroll;
    },
    upCallback(mescroll) {
      this.loadAfterSaleList(mescroll.num, mescroll.size).then(res => {
        if (mescroll.num == 1) {
          this.afterSaleList = [];
        }

        this.afterSaleList = this.afterSaleList.concat(res.data);

        this.$nextTick(() => {
          mescroll.endSuccess(res.data.length, res.data.length < mescroll.size);
        });
      }).catch(err => {
        mescroll.endErr();
      });
    },
    loadAfterSaleList(pageNum, pageSize) {
      return new Promise((resolve, reject) => {
        let statusType = null;
        if (this.activeTab === 1) {
          statusType = 1;
        } else if (this.activeTab === 2) {
          statusType = 2;
        } else if (this.activeTab === 3) {
          statusType = 3;
        }

        getRequest(returnList, {
          page: pageNum,
          limit: pageSize,
          status_type: statusType
        }).then(res => {
          if (res.data.code === 0) {
            const data = res.data.data;
            const list = data.data;

            resolve({
              data: list,
              total: data.total
            });
          } else {
            reject(new Error(res.data.msg || "获取数据失败"));
          }
        }).catch(err => {
          reject(err);
        });
      });
    },
    refreshList() {
      if (this.mescroll) {
        this.afterSaleList = [];
        this.mescroll.resetUpScroll();
      }
    },
    switchTab(tab) {
      this.activeTab = tab;
      this.refreshList();
    },
    getStatusClass(status) {
      // 0-待处理，1-待退货，2-待退款，3-退款中，4-已完成，5-已拒绝，6-已取消
      switch (status) {
        case 0:
          return 'status-processing'; // 待处理-黄色
        case 1:
          return 'status-agreed'; // 待退货-蓝色
        case 2:
          return 'status-agreed'; // 待退款-蓝色
        case 3:
          return 'status-processing'; // 退款中-黄色
        case 4:
          return 'status-success'; // 已完成-绿色
        case 5:
          return 'status-rejected'; // 已拒绝-红色
        case 6:
          return 'status-rejected'; // 已取消-红色
        default:
          return '';
      }
    },
    goDetail(id) {
      uni.navigateTo({
        url: `/pages/postsale/detail?id=${id}&tabIndex=${this.activeTab}`
      });
    },
    fillLogistics(id) {
      uni.navigateTo({
        url: `/pages/postsale/logistics?id=${id}`
      });
    },
  }
};
</script>

<style lang="less">
.container {
  display: flex;
  flex-direction: column;
  height: 100vh;
  background-color: #f5f5f5;
}

.status-tabs {
  background-color: #fff;
  display: flex;
  justify-content: space-around;
  align-items: center;
  border-bottom: 1px solid #f5f5f5;
  flex-shrink: 0;

  .tab-item {
    flex: 1;
    text-align: center;
    padding: 20rpx 0;
    font-size: 26rpx;
    color: #666;
    position: relative;

    &.active {
      color: #FA4734;
      font-weight: 500;
    }
  }
}

.content {
  flex: 1;
  overflow-y: auto;
  padding-top: 0;
}

.after-sale-list {
  padding: 20rpx 0;

  .after-sale-item {
    background-color: #fff;
    border-radius: 12rpx;
    padding: 40rpx;
    margin-bottom: 20rpx;

    .item-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 20rpx;
      padding-bottom: 20rpx;
      border-bottom: 2rpx solid #f0f0f0;

      .order-sn {
        font-size: 26rpx;
        color: #333;
      }

      .status {
        font-size: 24rpx;
        padding: 4rpx 12rpx;
        border-radius: 12rpx;

        &.status-processing {
          background-color: #fff3cd;
          color: #856404;
        }

        &.status-agreed {
          background-color: #d1ecf1;
          color: #0c5460;
        }

        &.status-success {
          background-color: #d4edda;
          color: #155724;
        }

        &.status-rejected {
          background-color: #f8d7da;
          color: #721c24;
        }
      }
    }

    .item-content {
      .goods-info {
        display: flex;
        align-items: center;
        margin-bottom: 20rpx;

        &:last-child {
          margin-bottom: 0;
        }

        .goods-img {
          width: 120rpx;
          height: 120rpx;
          background-size: cover;
          background-position: center;
          border-radius: 8rpx;
          margin-right: 16rpx;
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

      .after-sale-info {
        .info-item {
          display: flex;
          justify-content: space-between;
          align-items: center;
          margin-bottom: 12rpx;

          &:last-child {
            margin-bottom: 0;
          }

          .info-label {
            font-size: 24rpx;
            color: #666;
          }

          .info-value {
            font-size: 24rpx;
            color: #333;

            &.amount {
              color: #FA4734;
              font-weight: 500;
            }
          }
        }
      }
    }

    .item-footer {
      margin-top: 20rpx;
      padding-top: 20rpx;
      border-top: 2rpx solid #f0f0f0;
      display: flex;
      justify-content: flex-end;

      .action-btn {
        padding: 10rpx 30rpx;
        border: 2rpx solid #FA4734;
        border-radius: 20rpx;
        font-size: 24rpx;
        color: #FA4734;
      }
    }
  }

  .empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 100rpx 0;

    .empty-img {
      width: 200rpx;
      height: 200rpx;
      margin-bottom: 20rpx;
    }

    .empty-text {
      font-size: 28rpx;
      color: #999;
    }
  }
}
</style>