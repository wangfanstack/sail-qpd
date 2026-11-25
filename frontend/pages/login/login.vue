<template>
  <view class="loginBox">
    <nav-bar :fixed="true" title=" "  title-color="#000" background="transparent" @click-left="back">
      <template v-slot:left>
        <image src="/static/login/back.png" class="leftImg" />
      </template>
    </nav-bar>
    <view class="login-container">
      <!-- logo -->
      <image class="logo" src="/static/login/logo.png" mode="aspectFit" />
      <!-- 登录标题 -->
      <view class="title">登录</view>
      <!-- 用户/手机号 -->
      <view class="input-row">
        <image class="input-icon" src="/static/login/user.svg" mode="aspectFit" />
        <input class="input-field" type="text" placeholder="手机号/邮箱号" v-model="account" maxlength="30" />
      </view>
      <view class="input-line"></view>
      <!-- 密码 -->
      <view class="input-row">
        <image class="input-icon" src="/static/login/password.svg" mode="aspectFit" />
        <input class="input-field" type="password" placeholder="请输入密码" v-model="password" maxlength="16" />
      </view>
      <view class="input-line"></view>
      <!-- 协议 -->
      <view class="agree-row">
        <view class="checkbox" :class="{checked: agreeOff}" @click="clickAgree"></view>
        <view class="agree-text">
          <text>我已阅读并同意</text>
          <text class="link" @click="goTreaty(2)">《用户使用协议》</text>
          <text class="link" @click="goTreaty(3)">《隐私政策》</text>
        </view>
      </view>
      <!-- 登录按钮 -->
      <view class="login-btn" :class="{disabled: otherAccount || !account || !password || !agreeOff}" @click="onLoginClick">登 录</view>
      <!-- 底部链接 -->
      <view class="bottom-row">
        <text class="forget-link" @click="forgetpwd">忘记密码？</text>
        <view class="register-link">
          <text>还没有账号？</text>
          <text class="register-text" @click="gores">去注册</text>
        </view>
      </view>
    </view>
    <update-panel />
  </view>
</template>

<script>
import {
  userOpenLogin,
  userLogin,
  getUserInfo
} from "../../api/";
import {setItem} from "../../utils/storageHelper";
import { getRequest, postRequest } from '@/utils/net'
export default {
  data() {
    return {
      account: "", //手机号
      password: "", //密码
      is_ab: false, //防止重复点击
      type:'',
      otherAccount:false,
      agreeOff: false, //是否同意协议
    };
  },
  computed: {
    isAppMount() {
      return this.$store.state.isAppMount;
    },
  },
  onShow() {
    uni.setStorage({
      key: "register_code",
      data: ""
    });
  },
  onLoad(option){
    if (option.type){
      this.type = option.type;
    }
    uni.setStorage({
      key: "otherAccount",  //是否三方账号登录
      data: false
    });

  },
  onReady() {
    //#ifdef MP || APP-PLUS
    plus.navigator.closeSplashscreen();
    //#endif
  },
  onBackPress(options){
    if (options.from === 'navigateBack') return false;
    this.back();
    return true;
  },
  methods: {
    otherAccountFun(){
      this.otherAccount= !this.otherAccount
      this.account = "";
      this.password = "";
    },
    //点击协议
    clickAgree() {
      this.agreeOff = !this.agreeOff
    },
    //去用户协议页面
    goTreaty(id) {
      uni.navigateTo({
        url: "/pages/aboutUs/protocol?type="+id
      });
    },
    back() {
      this.account = "";
      this.password = "";

      let page = getCurrentPages();
      let beforePage = page[page.length - 2];
      if (!beforePage || this.type == 'logout'){ //没有上一页/被强制退出时
        uni.switchTab({
          url: '/pages/home/home'
        });
        return;
      }
      uni.navigateBack();
    },
    //去注册
    gores() {
      uni.navigateTo({
        url: "register"
      });
      this.account = "";
      this.password = "";
      this.is_ab = false;
    },
    //去忘记密码页面
    forgetpwd() {
      uni.navigateTo({
        url: "/pages/safe/forgetPwd",
      })
    },
    //点击登录按钮
    onLoginClick() {
      if (this.otherAccount || !this.account || !this.password || !this.agreeOff) {
        return;
      }
      this.doCheck();
    },
    doCheck() {
      if (this.account == "") {
        uni.showToast({
          title: '请输入账号',
          icon: "none"
        });
        return;
      }
      if (this.password === "") {
        uni.showToast({
          title: '请输入登录密码',
          icon: "none"
        });
        return;
      }
      if (this.agreeOff == false) {
        uni.showToast({
          title: '请先阅读并同意用户服务协议',
          icon: "none"
        });
        return;
      }
      this.doLogin()
    },
    //登录
    doLogin() {
      uni.showLoading({
        mask:true
      })
      setTimeout(()=>{
        uni.hideLoading()
      },6000)
      let param = {
        username: this.account,
        password: this.password,
      }
      if (this.otherAccount){
        param.platform_sync = '100004'
      }
      postRequest(this.otherAccount?userOpenLogin:userLogin, param).then(res => {
        if (res.data.code === 0) {
          setItem('token', res.data.data.token)
          setItem('otherAccount', this.otherAccount) //是否三方账号登录
          setItem('mobile', res.data.data.mobile)
          setItem('email', res.data.data.email)
          // 同步 IM 访问权限（im_status 已随登录接口返回：res.data.data.im_status）
          this.$store.commit('setImStatus', res.data.data.im_status)
          // 登录成功初始化 IM（initIM 内部有幂等守卫）
          this.$store.dispatch('im/initIM').catch(() => {});
          uni.showToast({
            title: '登录成功',
            icon: "success"
          });

          this.account = "";
          this.password = "";
          this.otherAccount = false;
          setTimeout(()=>{
            this.getSafePassword();
          },300)

          //异地登录/退出登录  重新登录后跳转首页
          let page = getCurrentPages();
          let beforePage = page[page.length - 2];
          if (this.type == 'logout'||!beforePage){
              uni.switchTab({
                url: '/pages/home/home'
              });
            return;
          }

          let tab = [
            'pages/home/home',
          ];
          if (!beforePage.route||~tab.indexOf(beforePage.route)) {
            setTimeout(() => {
              uni.navigateBack();
            }, 500)
          }else {
            setTimeout(() => {
              uni.navigateBack({
                success: () => {
                  //reFresh()上一页面的刷新方法
                  /*if(beforePage.$vm.reFresh()){
                    beforePage.$vm.reFresh();
                  }*/
                }
              })
            }, 500)
          }
        } else {
          uni.showToast({
            title: res.data.msg,
            icon: "none"
          });
        }
        uni.hideLoading()
      });
    },
    //获取是否是第一次设置交易密码
    getSafePassword(){
      getRequest( getUserInfo ).then(res => {
        if (res.data.code===0) {
          setItem('safe_password_status', res.data.data.info.safe_password_status)//0未设置
          setItem('vuex_uid', res.data.data.info.id)
          setItem('vuex_user', res.data.data.info)
        }
      });
    },
  },

};

</script>

<style lang="less">
page {
  background-color: #ffffff;
  height: 100vh;
  overflow: hidden;
}
.loginBox {
  height: 100vh;
  overflow: hidden;
  background: url("/static/login/login-top-bg.png") no-repeat;
  background-size: 100% 100%;
  display: flex;
  flex-direction: column;

  .leftImg {
    width: 48rpx;
    height: 48rpx;
  }

  // 内容容器：整体上移，压缩 padding 确保一屏内显示
  .login-container {
    padding: 100rpx 34rpx 40rpx;
    display: flex;
    flex-direction: column;
    align-items: stretch;

    // logo 132×184px 居中
    .logo {
      width: 225rpx;
      height: 314rpx;
      margin: 0 auto;
      display: block;
    }

    // "登录"标题 20px #000 600
    .title {
      margin-top: 70rpx; // 41px
      margin-left: 24rpx; // 14px
      font-size: 34rpx; // 20px
      font-weight: 600;
      color: #000000;
      line-height: 37rpx;
    }

    // 输入行：图标 + 输入框
    .input-row {
      display: flex;
      align-items: center;
      margin-top: 84rpx; // 49px
      padding-left: 20rpx; // 12px
      padding-right: 20rpx;

      .input-icon {
        width: 55rpx; // 32px
        height: 55rpx;
        margin-right: 20rpx;
        flex-shrink: 0;
      }

      .input-field {
        flex: 1;
        font-size: 32rpx; // 16px
        color: #000000;
        font-weight: 500;
      }
    }

    // 分割线 #eeeeee 380×1px
    .input-line {
      margin-top: 22rpx; // 13px
      margin-left: 12rpx; // 7px
      width: 648rpx; // 380px
      height: 2rpx; // 1px
      background: #eeeeee;
    }

    // 协议行：复选框 + 文字
    .agree-row {
      display: flex;
      align-items: center;
      margin-top: 84rpx; // 42px
      padding-left: 25rpx; // 15px
      padding-right: 25rpx;

      .checkbox {
        width: 29rpx; // 17px
        height: 29rpx;
        border: 2rpx solid #51dba5;
        border-radius: 4rpx;
        margin-right: 16rpx;
        flex-shrink: 0;
        background: #ffffff;
        position: relative;

        &.checked {
          background: #51dba5;

          &::after {
            content: "";
            position: absolute;
            top: 6rpx;
            left: 10rpx;
            width: 8rpx;
            height: 14rpx;
            border: solid #ffffff;
            border-width: 0 2rpx 2rpx 0;
            transform: rotate(45deg);
          }
        }
      }

      .agree-text {
        font-size: 24rpx; // 14px
        color: #999999;
        line-height: 37rpx;

        .link {
          color: #36cd85;
        }
      }
    }

    // 登录按钮 渐变绿色 400×56px
    .login-btn {
      margin-top: 48rpx; // 28px
      width: 682rpx; // 400px
      height: 95rpx; // 56px
      align-self: center;
      border-radius: 17rpx; // 10px
      background-image: linear-gradient(90deg, #55ddaa 0%, #33cc82 100%);
      box-shadow: 0 7rpx 7rpx 0 rgba(51, 204, 127, 0.25); // 0px 4px 4px 0px #33cc7f40
      color: #ffffff;
      font-size: 34rpx; // 20px
      font-weight: 500;
      line-height: 95rpx;
      text-align: center;

      &.disabled {
        opacity: 0.5;
      }
    }

    // 底部链接：忘记密码 / 去注册
    .bottom-row {
      margin-top: 48rpx; // 28px
      padding: 0 12rpx;
      display: flex;
      justify-content: space-between;
      align-items: center;
      font-size: 27rpx; // 16px

      .forget-link {
        color: #999999;
      }

      .register-link {
        color: #999999;

        .register-text {
          color: #ff5500;
        }
      }
    }
  }
}
</style>
