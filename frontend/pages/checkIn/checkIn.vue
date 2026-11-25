<template>
  <view style="height: 100%">
    <nav-bar title="签到" @click-left="$back" fixed>
      <template v-slot:left>
        <image src="/static/components/base-layout/back_black.png" class="leftImg" />
      </template>
    </nav-bar>

    <!-- 签到卡片 -->
    <view class="sign-card">
      <!-- 签到进度 -->
      <view class="progress-section">
        <view class="progress-header">
          <text class="progress-title">签到进度</text>
          <text class="progress-value">{{ signData.currentDays }}/{{ signData.totalDays }}</text>
        </view>
        <view class="progress-bar">
          <view
              class="progress-fill"
              :style="{ width: progressPercentage + '%' }"
          ></view>
        </view>
      </view>

      <!-- 累计收入 -->
      <view class="income-section">
        <view class="income-item">
          <text class="income-label">累计收入</text>
          <text class="income-value">{{ signData.totalIncome }}</text>
        </view>
      </view>

      <!-- 签到按钮 -->
      <view class="sign-btn-section" v-if="signData.status > -1">
        <button
            class="sign-btn"
            :class="{ signed: signData.status ==0 ? false : true }"
            @click="showSignCode"
            :disabled="signData.status ==0 ? false : true"
        >
          <text class="btn-text">{{ signData.status==1 ? '今日已签到' : signData.status==2 ? '已全部完成' : '立即签到' }}</text>
        </button>
      </view>
      <view class="sign-btn-section" v-else>
        <button
            class="sign-btn"
            :class="{ signed: false }"
            @click="toGoods"
            :disabled="signData.signNum > 0 ? false : true"
        >
          <text class="btn-text">获取签到资格</text>
        </button>
      </view>
    </view>

    <!-- 签到记录 -->
    <view class="record-section">
      <view class="section-header">
        <text class="section-title">签到记录</text>
      </view>
      <mescroll-uni :fixed="false" :down="downOption" :up="upOption" @up="upCallback" @init="mescrollInit">
        <view class="record-list">
          <view
              class="record-item"
              v-for="(record, index) in signRecords"
              :key="index"
          >
            <view class="record-left">
              <text class="record-date">{{ record.signDate }}</text>
              <text class="record-time">{{ record.signTime }}</text>
            </view>
            <view class="record-right">
              <text class="record-income">+{{ record.income }}</text>
              <text class="record-status success" >签到成功</text>
            </view>
          </view>
        </view>
      </mescroll-uni>
    </view>

    <!-- 签到码弹窗 -->
    <view class="modal" v-if="showCodeModal">
      <view class="modal-content">
        <view class="modal-header">
          <text class="modal-title">我的签到码</text>
          <text class="modal-close" @click="closeSignCode">×</text>
        </view>
        <view class="code-content">
          <view class="qrcode">
            <!-- 这里可以放二维码 -->
            <canvas canvas-id="qrcode" style="width: 150px;margin: 0 auto;" />
          </view>
          <text class="code-text">有效期至：{{ signCodeTime }}</text>
          <text class="code-tip">出示此码给工作人员扫描完成签到</text>
        </view>
      </view>
    </view>
  </view>
</template>

<script>
import {checkInPage,checkInList,checkCode} from "@/api";
import uQRCode from "../../utils/uqrcode.js"; //完美解决生成超长字符的二维码
import { getRequest } from '@/utils/net'
export default {
  data() {
    return {
      mescroll: null,
      downOption: {
        use: false, // 是否启用下拉刷新; 默认true
      },
      // 上拉加载的常用配置
      upOption: {
        use: true, // 是否启用上拉加载; 默认true
        auto: true, // 是否在初始化完毕之后自动执行上拉加载的回调; 默认true
        page: {
          num: 0, // 当前页码,默认0,回调之前会加1,即callback(page)会从1开始
          size: 10 // 每页数据的数量,默认10
        },
        noMoreSize: 5, // 配置列表的总数量要大于等于5条才显示'-- END --'的提示
        empty: {
          use: true,
          icon: "",
          tip: "暂无数据~"
        }
      },
      signCodeTime: '',//签到码过期时间
      signData: {
        currentDays: 0,
        totalDays: 0,
        totalIncome: 0,
        status: -1,
        signNum: 0,
      },
      signRecords: [],
      showCodeModal: false
    }
  },
  computed: {
    // 计算进度百分比
    progressPercentage() {
      return (this.signData.currentDays / this.signData.totalDays) * 100
    }
  },
  onShow() {
    this.checkInPage();
    if (this.mescroll) {
      this.signRecords = []; //清空
      this.mescroll.resetUpScroll();
    }
  },
  methods: {
    checkInPage() {
      getRequest(checkInPage).then(res => {
        if (res.data.code == 0 && res.data.data) {
          this.signData = res.data.data
        } else {
          this.Toastshow(res.data.msg)
        }
      });
    },
    mescrollInit(mescroll) {
      this.mescroll = mescroll;
    },
    //加载更多
    upCallback(page) {
      const param = {
        page: page.num,
        limit: page.size
      };
      getRequest(checkInList, param).then(res => {
        if (res.data.code == 0) {
          let arr = [];
          if (res.data.data && res.data.data.length > 0) arr = res.data.data;
          if (page.num == 1) this.signRecords = [];
          this.signRecords = this.signRecords.concat(arr);
          setTimeout(() => {
            this.$nextTick(() => {
              this.mescroll.endSuccess(arr.length)
            })
          }, 500)
        } else {
          this.Toastshow(res.data.msg)
        }
      });
    },
    // 显示签到码
    showSignCode() {
      getRequest(checkCode).then(res => {
        if (res.data.code == 0) {
          this.signCodeTime = res.data.data.expire_time;
          this.creactuQRCode(res.data.data.qrcode);
          this.showCodeModal = true
        } else {
          this.Toastshow(res.data.msg)
        }
      });
    },
    // 关闭签到码弹窗
    closeSignCode() {
      this.showCodeModal = false
    },
    // 生成二维码（完美解决生成超长字符的二维码）
    creactuQRCode(code) {
      uQRCode.make({
        canvasId: 'qrcode',
        componentInstance: this,
        text: code,
        size: 150,
        margin: 0,
        backgroundColor: '#ffffff',
        foregroundColor: '#000000',
        fileType: 'jpg',
        errorCorrectLevel: uQRCode.errorCorrectLevel.H,
        success: res => {
          this.codeImg = res;
        }
      })
    },
    // 签到商品页面
    toGoods() {
      uni.navigateTo({
        url: '/pages/checkIn/checkGoods'
      })
    }
  }
}
</script>

<style scoped>
.container {
  min-height: 100vh;
  background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
  padding: 20rpx;
}

.status-bar {
  height: var(--status-bar-height);
}

.page-header {
  padding: 40rpx 0 20rpx;
  text-align: center;
}

.page-title {
  display: block;
  font-size: 48rpx;
  font-weight: bold;
  color: #fff;
  margin-bottom: 12rpx;
}

.page-subtitle {
  font-size: 28rpx;
  color: rgba(255, 255, 255, 0.8);
}

.sign-card {
  background: #fff;
  border-radius: 24rpx;
  padding: 40rpx;
  margin: 20rpx;
  box-shadow: 0 10rpx 30rpx rgba(0, 0, 0, 0.1);
}

/* 进度部分 */
.progress-section {
  margin-bottom: 40rpx;
}

.progress-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 20rpx;
}

.progress-title {
  font-size: 32rpx;
  font-weight: 600;
  color: #333;
}

.progress-value {
  font-size: 28rpx;
  color: #067a6d;
}

.progress-bar {
  height: 16rpx;
  background: #f0f0f0;
  border-radius: 8rpx;
  overflow: hidden;
  margin-bottom: 16rpx;
}

.progress-fill {
  height: 100%;
  background: linear-gradient(90deg, #067a6d 0%, #12aa97 100%);
  border-radius: 8rpx;
  transition: width 0.5s ease;
}



.progress-desc text {
  font-size: 24rpx;
  color: #999;
}

/* 收入部分 */
.income-section {
  display: flex;
  justify-content: space-around;
  background: #f5bc5a;
  border-radius: 16rpx;
  padding: 30rpx;
  margin: 30rpx 0;
}

.income-item {
  text-align: center;
  flex: 1;
}


.income-label {
  display: block;
  font-size: 28rpx;
  color: #ffffff;
  margin-bottom: 12rpx;
}

.income-value {
  display: block;
  font-size: 52rpx;
  font-weight: bold;
  color: #fb0000;
}

/* 按钮部分 */
.sign-btn-section {
  display: flex;
  gap: 20rpx;
}


.sign-btn {
  margin: 0 0 0 20rpx;
  border-radius: 60rpx;
  text-align: center;
  background: #067a6d;
  color: #ffffff;

}

.sign-btn.signed {
  background: #ccc;
  color: #999;
}

.code-btn {
  background: #f0f0f0;
  color: #666;
  border: 2rpx solid #e0e0e0;
}

.btn-text {
  font-size: 32rpx;
  font-weight: 600;
}

.btn-desc {
  font-size: 24rpx;
  margin-top: 4rpx;
  opacity: 0.9;
}

/* 记录部分 */
.record-section {
  background: #fff;
  border-radius: 24rpx;
  padding: 40rpx;
  margin: 20rpx;
}

.section-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 30rpx;
}

.section-title {
  font-size: 36rpx;
  font-weight: 600;
  color: #333;
}

.section-more {
  font-size: 28rpx;
  color: #666;
}

.record-list {
  max-height: 700rpx;
  overflow-y: auto;
}

.record-item {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 16rpx 0;
  border-bottom: 1rpx solid #f0f0f0;
}

.record-item:last-child {
  border-bottom: none;
}

.record-left {
  flex: 1;
}

.record-date {
  display: block;
  font-size: 30rpx;
  color: #333;
  margin-bottom: 8rpx;
}

.record-time {
  font-size: 24rpx;
  color: #999;
}

.record-right {
  text-align: right;
}

.record-income {
  display: block;
  font-size: 32rpx;
  font-weight: 600;
  color: #ff6b6b;
  margin-bottom: 8rpx;
}

.record-status {
  font-size: 24rpx;
  padding: 4rpx 12rpx;
  border-radius: 12rpx;
}

.record-status.success {
  background: #e8f5e8;
  color: #4caf50;
}

/* 空状态 */
.empty-state {
  text-align: center;
  padding: 80rpx 0;
}

.empty-image {
  width: 200rpx;
  height: 200rpx;
  margin-bottom: 30rpx;
}

.empty-text {
  display: block;
  font-size: 32rpx;
  color: #999;
  margin-bottom: 16rpx;
}

.empty-desc {
  font-size: 26rpx;
  color: #ccc;
}

/* 弹窗 */
.modal {
  position: fixed;
  top: 0;
  left: 0;
  right: 0;
  bottom: 0;
  background: rgba(0, 0, 0, 0.5);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 1000;
}

.modal-content {
  background: #fff;
  border-radius: 24rpx;
  width: 600rpx;
  max-width: 90vw;
  overflow: hidden;
}

.modal-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 40rpx 40rpx 0;
  border-bottom: 1rpx solid #f0f0f0;
}

.modal-title {
  font-size: 36rpx;
  font-weight: 600;
  color: #333;
}

.modal-close {
  font-size: 48rpx;
  color: #999;
}

.code-content {
  padding: 40rpx;
  text-align: center;
}

.qrcode {
  width: 300rpx;
  height: 300rpx;
  background: #f8f9fa;
  border-radius: 16rpx;
  display: flex;
  align-items: center;
  justify-content: center;
  margin: 0 auto 30rpx;
}

.qrcode-text {
  color: #999;
  font-size: 24rpx;
}

.code-text {
  display: block;
  font-size: 30rpx;
  font-weight: 600;
  color: #333;
  margin-bottom: 16rpx;
}

.code-tip {
  font-size: 26rpx;
  color: #999;
}

/* 响应式调整 */
@media (max-width: 750px) {
  .sign-btn-section {
    flex-direction: column;
  }

  .income-section {
    flex-direction: column;
    gap: 20rpx;
  }

  .income-divider {
    width: 100%;
    height: 2rpx;
  }
}
</style>