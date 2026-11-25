<template>
  <view class="container">
    <!-- 顶部状态栏 -->
    <nav-bar title="门店服务" @click-left="$back" fixed>
      <template v-slot:left>
        <image src="/static/components/base-layout/back_black.png" class="leftImg" />
      </template>
    </nav-bar>

    <!-- 门店信息头部 -->
    <view class="store-header">
      <view class="store-info">
        <text class="store-name">{{ info.store_name }}</text>
        <text class="store-address">{{ info.address }}</text>
      </view>
    </view>

    <!-- 核心数据块 -->
    <view class="core-stats-card">
      <view class="stats-grid">
        <!-- 会员总数 -->
        <view class="stat-item highlight">
          <view class="stat-icon member-icon">
            <image style="width: 74rpx;height: 74rpx" src="/static/store/stroehyrs.png"></image>
          </view>
          <view class="stat-content">
            <text class="stat-value">{{ info.totalMembers }}</text>
            <text class="stat-label">会员总数</text>
          </view>
          <view class="stat-icon member-icon">
            <image style="width: 74rpx;height: 74rpx" src="/static/store/storeqd.png"></image>
          </view>
          <view class="stat-content">
            <text class="stat-value">{{ info.todaySigned }}</text>
            <text class="stat-label">今日签到</text>
          </view>
        </view>

        <!-- 签到名额 -->
        <view class="stat-item">
          <view class="stat-icon quota-icon">
            <image style="width: 74rpx;height: 74rpx" src="/static/store/qdme.png"></image>
          </view>
          <view class="stat-content">
            <text class="stat-value">{{ info.currentMemberSign }}/{{ info.totalMemberSign }}</text>
            <text class="stat-label">签到名额</text>
            <view class="mini-progress">
              <view class="mini-progress-bar">
                <view class="mini-progress-fill" :style="{ width: signProgress + '%' }"></view>
              </view>
              <text class="mini-progress-text">{{ signProgress }}%</text>
            </view>
          </view>
        </view>

      </view>
    </view>

    <!-- 功能工具栏 -->
    <view class="toolbar-section">
      <view class="section-header">
        <text class="section-title">快捷操作</text>
      </view>

      <view class="tool-grid">
        <!-- 我的会员 -->
        <view class="tool-item" @click="navigateToMembers">
          <view class="tool-icon-wrapper">
            <image style="width: 96rpx;height: 96rpx" src="/static/store/hygl.png"></image>
          </view>
          <text class="tool-label">我的会员</text>
        </view>

        <!-- 会员订单 -->
        <view class="tool-item" @click="navigateToOrders">
          <view class="tool-icon-wrapper">
            <image style="width: 96rpx;height: 96rpx" src="/static/store/ddgl.png"></image>
          </view>
          <text class="tool-label">会员订单</text>
        </view>

        <!-- 签到核销 -->
        <view class="tool-item" @click="quickSign">
          <view class="tool-icon-wrapper">
            <image style="width: 96rpx;height: 96rpx" src="/static/store/smhx.png"></image>
          </view>
          <text class="tool-label">签到核销</text>
        </view>

        <!-- 核销记录 -->
        <view class="tool-item" @click="navigateToVerifyRecords">
          <view class="tool-icon-wrapper">
            <image style="width: 96rpx;height: 96rpx" src="/static/store/hxjl.png"></image>
          </view>
          <text class="tool-label">签到记录</text>
        </view>
      </view>
    </view>
  </view>
</template>

<script>
import {storeInfo,check} from "../../api/";
import { getRequest, postRequest } from '@/utils/net'
import { checkPrivacy } from '@/utils/utils'
export default {
  data() {
    return {
      info: {
        name: "",
        address: "",
        totalMembers: 0,
        currentMemberSign: 0,
        totalMemberSign: 0,
        todaySigned: 0
      },
      code:"",
    }
  },
  computed: {
    // 计算签到进度百分比
    signProgress() {
      const progress = (this.info.currentMemberSign/ this.info.totalMemberSign) * 100
      return Math.min(progress, 100).toFixed(1)
    }
  },
  onLoad() {
  },
  onUnload() {
  },
  onPullDownRefresh() {
    setTimeout(() => {
      uni.stopPullDownRefresh()
    }, 1000)
  },
  onShow(){
    this.getInfo();
  },
  methods: {
    //获取门店信息
    getInfo() {
      getRequest(storeInfo).then(res => {
        if (res.data.code == 0) {
          if(res.data.data && res.data.data.info){
            this.info = res.data.data.info;
            this.info.totalMembers = res.data.data.totalMembers;
            this.info.currentMemberSign = res.data.data.currentMemberSign;
            this.info.todaySigned = res.data.data.todaySigned;
            this.info.totalMemberSign = res.data.data.totalMemberSign;
          }
        } else {
          uni.showToast({
            title: res.data.msg,
            icon: "none"
          });
        }
      })
    },

    // 导航到我的会员
    navigateToMembers() {
      uni.navigateTo({
        url: '/pages/store/members'
      })
    },

    // 导航到会员订单
    navigateToOrders() {
      uni.navigateTo({
        url: '/pages/store/mOrder'
      })
    },

    // 导航到核销记录
    navigateToVerifyRecords() {
      uni.navigateTo({
        url: '/pages/store/checkList'
      })
    },

    // 快速扫码签到
    async quickSign() {
      //#ifdef APP-PLUS
      //敏感权限，需要先判断隐私同意
      const agree =  await checkPrivacy();
      if (agree) {
        uni.scanCode({
						success: (res) => {
							this.code = res.result;
              //执行签到
              this.sign();
						}
				})
      }
      //#endif
      //#ifdef H5
      uni.showToast({
        title: '请使用APP进行扫码签到',
        icon: "none"
      });
      //#endif
    },
    sign(){
      const params = {
        qrcode: this.code,
      }
      postRequest(check,params).then(res => {
        if (res.data.code === 0) {
          uni.showToast({
            title: '签到成功',
            icon: "success"
          });
          uni.setStorageSync("signCode","");
        } else {
          uni.showToast({
            title: res.data.msg,
            icon: "none"
          });
        }
      })
    }
  }
}
</script>

<style scoped>
.container {
  min-height: 100vh;
  background: #f5f7fa;
}


/* 门店信息头部 */
.store-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  padding: 30rpx 20rpx 40rpx;
}

.store-info {
  flex: 1;
}

.store-name {
  display: block;
  font-size: 42rpx;
  font-weight: bold;
  color: #1a1a1a;
  margin-bottom: 12rpx;
}

.store-address {
  font-size: 26rpx;
  color: #666;
}


/* 核心数据卡片 */
.core-stats-card {
  background: #ffffff;
  border-radius: 20rpx;
  padding: 40rpx 30rpx;
  margin-bottom: 30rpx;
  margin-left: 20rpx;
  margin-right: 20rpx;
  box-shadow: 0 2rpx 12rpx rgba(0, 0, 0, 0.04);
  border: 1rpx solid #f0f0f0;
}


.stats-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 30rpx;
  margin-bottom: 40rpx;
}

.stat-item {
  display: flex;
  align-items: center;
  padding: 30rpx;
  background: #f0e7bd;
  border-radius: 16rpx;
  border: 1rpx solid #f0f0f0;
  transition: all 0.3s;
}

.stat-item.highlight {
  background: linear-gradient(135deg, #067a6d 0%, #067a6d 100%);
  border-color: #067a6d;
}

.stat-icon {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 100rpx;
  height: 100rpx;
  border-radius: 16rpx;
  margin-right: 20rpx;
  font-size: 36rpx;

  .img{
    width: 74rpx;
    height: 74rpx;
  }
}

.member-icon {
  background: #e6f7ff;
  color: #067a6d;
}

.quota-icon {
  background: #f6ffed;
  color: #52c41a;
}


.stat-content {
  flex: 1;
}

.stat-value {
  display: block;
  font-size: 40rpx;
  font-weight: bold;
  color: #1a1a1a;
  margin-bottom: 8rpx;
}

.stat-item.highlight .stat-value {
  color: #ffffff;
}

.stat-label {
  display: block;
  font-size: 24rpx;
  color: #666;
  margin-bottom: 8rpx;
}

.stat-item.highlight .stat-label {
  color: rgba(255, 255, 255, 0.9);
}


.mini-progress {
  display: flex;
  align-items: center;
  gap: 12rpx;
}

.mini-progress-bar {
  flex: 1;
  height: 6rpx;
  background: #f0f0f0;
  border-radius: 3rpx;
  overflow: hidden;
}

.mini-progress-fill {
  height: 100%;
  background: #067a6d;
  border-radius: 3rpx;
  transition: width 0.5s ease;
}

.mini-progress-text {
  font-size: 24rpx;
  color: #067a6d;
  font-weight: 500;
}


/* 进度条部分 */
.progress-section {
  background: #fafbfc;
  border-radius: 16rpx;
  padding: 30rpx;
  border: 1rpx solid #f0f0f0;
}


/* 工具栏部分 */
.toolbar-section {
  background: #ffffff;
  border-radius: 20rpx;
  padding: 40rpx 30rpx;
  margin-bottom: 30rpx;
  margin-left: 20rpx;
  margin-right: 20rpx;
  box-shadow: 0 2rpx 12rpx rgba(0, 0, 0, 0.04);
  border: 1rpx solid #f0f0f0;
}

.section-header {
  margin-bottom: 40rpx;
}

.section-title {
  display: block;
  font-size: 32rpx;
  font-weight: 600;
  color: #1a1a1a;
  margin-bottom: 8rpx;
}


.tool-grid {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 30rpx;
}

.tool-item {
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 30rpx 20rpx;
  border-radius: 16rpx;
  background: #fafbfc;
  border: 1rpx solid #f0f0f0;
  transition: all 0.3s;
}

.tool-item:active {
  background: #f0f7ff;
  border-color: #067a6d;
  transform: scale(0.95);
}

.tool-icon-wrapper {
  width: 120rpx;
  height: 120rpx;
  background: #ffffff;
  border: 2rpx solid #e6f7ff;
  border-radius: 20rpx;
  display: flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 20rpx;
  .img{
    width: 96rpx;
    height: 96rpx;
  }
}

.tool-icon {
  font-size: 100rpx;
}

.tool-label {
  font-size: 26rpx;
  color: #333;
  font-weight: 500;
}


/* 响应式调整 */
@media (max-width: 750px) {
  .stats-grid {
    grid-template-columns: 1fr;
    gap: 20rpx;
  }

  .tool-grid {
    grid-template-columns: repeat(2, 1fr);
  }

  .today-stats-grid {
    grid-template-columns: 1fr;
  }

  .quick-actions {
    flex-direction: column;
  }
}
</style>