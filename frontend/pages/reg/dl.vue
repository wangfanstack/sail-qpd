<template>
  <view class="layout-box">
    <!-- <view class="logo"><image src="/static/img/logo2.png" mode=""></image></view> -->
    <view class="head" v-if="isWeixin">
      <text class="txt">请点击右上角在浏览器中打开</text>
    </view>
    <image src="@/static/reg/phone.png" class="rbox" mode="widthFix" />
    <view class="ag-ct" v-if="!isWeixin">
      <!--				<view class="btn"  style="background-color: #f26a3a;" @click="download_iso">-->
      <!--					<a style="text-decoration: none;background-color:  #f26a3a;" >-->
      <!--					   苹果app下载-->
      <!--					</a>-->
      <!--				</view>-->
      <view class="btn" @click="download_androidapp">
        <a style="text-decoration: none;">
          安卓app下载
        </a>
      </view>
    </view>
  </view>
</template>

<script>import { getRequest } from '@/utils/net'


import {
  dnsLink
} from "@/api";

export default {
  data() {
    return {
      Ptop: uni.getSystemInfoSync().statusBarHeight,
      url_android: "",
      url_iso: "",
      isWeixin: false,
      showType: 0,
    }
  },
  created() {
    // 在首次渲染前判断微信环境，created 比 onLoad 更早执行
    var ua = navigator.userAgent.toLowerCase();
    this.isWeixin = /micromessenger/i.test(ua);
    if (!this.isWeixin) {
      this.getUrl();
    }
  },
  onLoad(e) {
   
  },

  methods: {
    getUrl() {
      getRequest(dnsLink).then(res => {
        /*download_android 安卓下载地址
          download_iso ios下载地址
          h5_register h5注册地址*/
        if (res.data.code == 0) {
          if (res.data.data.download_android) {
            this.url_android = res.data.data.download_android;
          }
          if (res.data.data.download_ios) {
            this.url_iso = res.data.data.download_ios;
          }
        } else {
          uni.showToast({
            title: res.data.msg,
            icon: "none"
          });
        }
      })
    },
    download_isoapp() {
      if (!this.url_iso) {
        uni.showToast({title: '没有下载地址，请检查', icon: 'none'})
        return
      }
      location.href = this.url_iso
    },
    download_androidapp() {
      if (!this.url_android) {
        uni.showToast({title: '没有下载地址，请检查', icon: 'none'})
        return
      }
      location.href = this.url_android
    },

  }
}
</script>

<style lang="less">
page{
  background-image: none;
}

.layout-box {
  height: 100%;
  min-height: 1440rpx;
  //background-color: #3cb86b;
  background-image: url("@/static/reg/bg.png");

  .head {
    width: 300rpx;
    height: 65px;
    background-image: url("@/static/reg/pop.png");
    background-repeat: no-repeat;
    background-size: 100% 100%;
    position: fixed;
    top: 20rpx;
    right: 20rpx;
    z-index: 999;
    display: flex;
    justify-content: center;
    align-items: center;

    .txt {
      width: 7em;
      margin: 8rpx 0 0 0;
      color: #2c8158;
      font-size: 30rpx;
      line-height: 1.5;
    }
  }

}

.logo {
  padding-left: 50rpx;
  padding-top: 20rpx;

  image {
    height: 66rpx;
    width: 199rpx;
  }
}

.title {
  .titleL {
    padding-top: 150rpx;
    padding-bottom: 20rpx;
    font-size: 48rpx;
    font-weight: 700;
    color: #fff;
  }

  .titleS {
    font-size: 24rpx;
    color: #FFFFFF;
    margin-top: 20rpx;
  }
}

.rbox {
  margin: 0 auto 80rpx;
  width: 100%;
}

.btn {
  width: 66%;
  height: 46px;
  text-align: center;
  border-radius: 100rpx;
  font-size: 32rpx;
  padding: 2px;
  box-sizing: border-box;
  margin: 0 auto 0;
   background: #ffffff;
    color: #186b3e;
    border: 1px solid #249659;
    //box-shadow: 1px 5px 6px #34a760;

  a {
    display: block;
    box-sizing: border-box;
    border-radius: 100rpx;
     border: 1px solid #FFFFFF;
    line-height: 38px;
  }
}

</style>
