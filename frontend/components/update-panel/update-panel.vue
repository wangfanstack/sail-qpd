<template>
  <view class="update-panel">
    <updatepopup :show="alert_show" :custom="true" height="60%" :showClose="false">
      <!-- <updatepopup :show="true" :custom="true" height="60%" :showClose="false"> -->
      <view class="panel">
        <!-- <image src="/static/update/bg.png" style="width:100%;height:200px"/> -->
        <view class="img" :style="{ 'background-image': bg }" />
        <view v-if="!progress_show">
          <view class="box">
            <text class="hd-tx dp-block tx-ct">全新{{ info.version }}版本上线啦!</text>
            <!--            <text class="dp-block fz14 tx-ct">检查到新版本，请点击下方按钮更新。</text>-->
          </view>
          <view class="btn-wrap">
            <view class="btnn" @click="update">立即更新</view>
            <view class="btn-skip" @click="skip">暂不更新</view>
          </view>
        </view>
        <view v-else-if="progress_show" class="progress flex-column ag-ct">
          <progress class="mg-10" :percent="progress_percent" active stroke-width="8" activeColor="#FF5500"
            backgroundColor="#ddd" active-mode="forwards" />
          <text class="fz14">版本正在努力更新中</text>
        </view>
      </view>
    </updatepopup>
  </view>
</template>

<script>
import store from "../../store/";
import updatepopup from "../../components/uni-popup/update-popup"
import { update as updateApi, skipUpdate } from '@/utils/update'
export default {
  components: {
    updatepopup
  },
  data() {
    return {
      bg: "url(/static/update/modal.png)",
      model_show: this.$store.state.update_model_show
    };
  },
  computed: {
    alert_show() {
      // 这里获取store中的products的值
      return this.$store.state.update_alert_show;
    },
    progress_show() {
      // 这里获取store中的products的值
      return this.$store.state.update_progress_show;
    },
    progress_percent() {
      return this.$store.state.update_progress_percent;
    },
    info() {
      // 这里获取store中的products的值
      return this.$store.state.update_info;
    },
    platform() {
      return this.$store.state.platform;
    }
  },
  mounted() { },
  methods: {
    update() {
      updateApi();
    },
    // 暂不更新：关闭弹窗，本次会话内不再自动提示（重启或手动检查可再次提示）
    skip() {
      skipUpdate();
    }
  }
};
</script>

<style lang="less" scoped>
.update-panel {
  .panel {
    width: 560rpx;
    //height: 32vh;
    border-radius: 20rpx;
    overflow: hidden;
    flex-direction: column;

    /*background: #fff;*/
    .img {
      width: 560rpx;
      height: 340rpx;
      transform: translateY(1px);
      background-repeat: no-repeat !important;
      background-size: 100% 100% !important;
      background-position: bottom !important;
      border: none !important;
    }

    .box {
      background: #fff;
      padding: 34rpx 0rpx 24rpx;
      width: 560rpx;

      .hd-tx {
        color: @mainColor;
        font-size: 32rpx;
        font-weight: bold;
      }
    }

    .fz14 {
      font-size: 28rpx;
    }

    .btn-wrap {
      background: #fff;
      padding: 40rpx 24rpx;
    }

    .btnn {
      height: 80rpx;
      line-height: 80rpx;
      text-align: center;
      font-size: 30rpx;
      background: #7ebb2c;
      color: #FFFFFF;
      border-radius: 40rpx;
    }

    .btn-skip {
      height: 76rpx;
      line-height: 76rpx;
      text-align: center;
      font-size: 28rpx;
      color: #999;
    }

    .progress {
      background: #fff;
      padding: 20rpx;
    }
  }
}
</style>
