<template>
  <view class="regBox">
    <nav-bar title="注册" title-color="#000" background="#fff" @click-left="back" fixed>
      <template v-slot:left>
        <image src="/static/components/base-layout/back_black.png" class="leftImg"/>
      </template>
    </nav-bar>
    <view class="reg-card">
      <!-- 手机号 -->
      <view class="input-row">
        <image class="input-icon" src="/static/login/reg-user.svg" mode="aspectFit" />
        <input class="input-field" placeholder="请输入手机号/邮箱号" v-model="account" maxlength="20" />
        <view class="clear-btn" v-if="account" @click="account = ''">
          <image class="clear-icon" src="/static/login/reg-clear.svg" mode="aspectFit" />
        </view>
      </view>
      <view class="input-line"></view>

      <!-- 图形验证码 -->
      <view class="input-row">
        <image class="input-icon" src="/static/login/reg-imgcode.svg" mode="aspectFit" />
        <input class="input-field" placeholder="请输入图形验证码" type="text" v-model="txcode" maxlength="16" />
        <view @tap="getImgCode()" class="img-code">
          <canvas style="border: #eee solid 1px;" :style="{width:width+'px',height:height+'px'}" canvas-id="imgcanvas" @error="canvasIdErrorCallback"></canvas>
        </view>
      </view>
      <view class="input-line"></view>

      <!-- 验证码 -->
      <view class="input-row">
        <image class="input-icon" src="/static/login/reg-code.svg" mode="aspectFit" />
        <input class="input-field" placeholder="请输入验证码" type="text" v-model="sms" maxlength="16" />
        <view class="send-btn" @tap="verImgCode">
          <text>{{ count && count > 0 ? (count + times) : '发送验证码' }}</text>
        </view>
      </view>
      <view class="input-line"></view>


      <!-- 密码 -->
      <view class="input-row">
        <image class="input-icon" src="/static/login/reg-lock.svg" mode="aspectFit" />
        <input class="input-field" placeholder="请输入密码" type="password" v-model="pwd" maxlength="20" />
      </view>
      <view class="input-line"></view>

      <!-- 确认密码 -->
      <view class="input-row">
        <image class="input-icon" src="/static/login/reg-lock2.svg" mode="aspectFit" />
        <input class="input-field" placeholder="请确认密码" type="password" v-model="pwd2" maxlength="20" />
      </view>
      <view class="input-line"></view>

      <!-- 邀请码 -->
      <view class="input-row">
        <image class="input-icon" src="/static/login/reg-invite.svg" mode="aspectFit" />
        <input class="input-field" placeholder="邀请码（选填）" :disabled="codeDis" type="text" v-model="code" maxlength="20" />
        <!--#ifdef APP-PLUS-->
        <view class="scan-btn" @click="goScan"></view>
        <!--#endif-->
      </view>
      <view class="input-line"></view>

      <!-- 协议 -->
      <view class="agree-row">
        <view class="checkbox" :class="{checked: agreeOff}" @click="clickAgree"></view>
        <view class="agree-text">
          <text>我已接受并阅读</text>
          <text class="link" @click="goTreaty(2)">《用户使用协议》</text>
          <text class="link" @click="goTreaty(3)">《隐私政策》</text>
        </view>
      </view>

      <!-- 注册按钮 -->
      <view class="reg-btn" :class="{disabled: !store_id||!txcode||!account||!sms||!pwd||!pwd2||!agreeOff}" @click="onRegClick">注册</view>

      <!-- 底部链接 -->
      <view class="bottom-row">
        <text>已有账号?点击</text>
        <text class="login-link" @click="goLogin">登录>></text>
      </view>
    </view>

    <!-- 选择门店弹层 -->
    <view class="popup" v-if="popup">
      <view class="popup-box">
        <view class="popup-title">
          <text>{{ $t('请选择门店') }}</text>
          <view class="popup-cancel" @click="cancel">{{ $t('取消') }}</view>
        </view>
        <view class="popup-list">
          <scroll-view :scroll-y="true" class="popup-scroll">
            <view v-for="(item, index) in storeArray" :key="index" class="popup-item"
                  @click="doSelectStore(item.id,item.store_name)" :style="{
              'color':store_id==item.id?'#067a6d':'#333',}">{{ item.store_name }}
            </view>
          </scroll-view>
        </view>
        <view class="bottom-gap"></view>
      </view>
    </view>
  </view>
</template>

<script>import { getRequest, postRequest } from '@/utils/net'
import { checkPrivacy } from '@/utils/utils'


import {
  getCode, sendSms, mobileReg, actionCode, emailReg, storeList
} from "../../api/";

export default {
  data() {
    return {
      account: "",//账户
      sms: "",//短信验证码
      pwd: "",//密码
      pwd2: "",//确认密码
      code: "",//邀请码
      txcode: "",//图形验证码
      msg: '发送验证码',
      count: '',//时间
      times: '',//秒
      dis: false,//防止发送短信按钮重复点击
      agreeOff: false,//协议
      codeDis: false,//是否是扫码过来的(带邀请码)
      imgUrl: '',
      uuid: '', // 设备识别码
      curImgCode: '',
      width: 76,
      height: 36,
      isPhoneOrEmail: true,
      store_name: "",//门店名称
      store_id: "",//门店ID
      storeArray: [],//门店列表
      popup: false,
    };
  },
  computed: {
    isAppMount() {
      return this.$store.state.isAppMount;
    },
  },
  onLoad(e) {
    setTimeout(() => {
      if (e.code) {
        this.code = e.code;
        this.codeDis = true;
      }
    })
  },
  onShow() {
    this.code = uni.getStorageSync("register_code");
    //#ifdef MP || APP-PLUS
    this.uuid = plus.device.uuid;
    //#endif
    if (!this.uuid) {
      this.getLongRandom();
    } else {
      this.getImgCode();
    }
    this.getStore();
  },
  methods: {
    // 随机数
    getLongRandom() {
      this.longRandom = '';
      for (var i = 0; i < 30; i++) {
        if (Math.round(Math.random() * 2) === 0) {
          this.longRandom += String.fromCharCode(Math.round(Math.random() * 25 + 65));
        } else if (Math.round(Math.random() * 2) === 1) {
          this.longRandom += String.fromCharCode(Math.round(Math.random() * 25 + 97));
        } else {
          this.longRandom += String.fromCharCode(Math.round(Math.random() * 9 + 48));
        }
      }
      this.getNewImgCode();
    },
    getNewImgCode() {
      this.getImgCode();
    },
    getImgCode() {
      const param = {
        uuid: this.uuid ? this.uuid : this.longRandom
      };
      getRequest(getCode, param).then((res) => {
        if (res.data.code == 0) {
          this.curImgCode = res.data.data.code;
          setTimeout(() => {
            this.init(this.curImgCode);
          }, 50)
        } else {
          uni.showToast({
            title: res.data.msg,
            icon: "none"
          })
        }
      });
    },
    canvasIdErrorCallback: function (e) {
      console.error(e.detail.errMsg)
    },
    init(curImgCode) {
      var context = uni.createCanvasContext('imgcanvas', this),
          w = this.width,
          h = this.height;
      context.setFillStyle("white");
      context.setLineWidth(5);
      context.fillRect(0, 0, w, h);
      let pool = curImgCode.split("");
      let str = '';
      for (var i = 0; i < pool.length; i++) {
        var c = pool[i];
        var deg = this.rn(-30, 30);
        context.setFontSize(20);
        context.setTextBaseline("top");
        context.setFillStyle(this.rc(80, 150));
        context.save();
        context.translate(18 * i + 15, parseInt(h / 1.8));
        context.rotate(deg * Math.PI / 180);
        context.fillText(c, -15 + 5, -15);
        context.restore();
        str += c;
      }
      uni.setStorage({
        key: 'imgcode',
        data: str,
      });
      for (var i = 0; i < 40; i++) {
        context.beginPath();
        context.arc(this.rn(0, w), this.rn(0, h), 1, 0, 2 * Math.PI);
        context.closePath();
        context.setFillStyle(this.rc(150, 200));
        context.fill();
      }
      context.draw();
    },
    rc(min, max) {
      var r = this.rn(min, max);
      var g = this.rn(min, max);
      var b = this.rn(min, max);
      return "rgb(" + r + "," + g + "," + b + ")";
    },
    rn(max, min) {
      return parseInt(Math.random() * (max - min)) + min;
    },
    clickAgree() {
      this.agreeOff = !this.agreeOff
    },
    back() {
      uni.navigateBack()
      uni.removeStorageSync('code');
    },
    async goScan() {
      const agree = await checkPrivacy();
      if (agree) {
        uni.scanCode({
          success: (res) => {
            this.code = res.result.split('?code=')[1] || '';
          }
        })
      }
    },
    goTreaty(id) {
      uni.navigateTo({
        url: "/pages/aboutUs/protocol?type="+id
      });
    },
    goLogin() {
      uni.navigateTo({
        url: "/pages/login/login"
      });
    },
    sendCode() {
      if (this.dis) {
        return;
      }
      if (!this.account) {
        uni.showToast({
          title: '请输入手机号/邮箱号',
          icon: 'none'
        });
      } else {
        this.getMsgCode();
      }
    },
    getMsgCode() {
      this.msg = '发送中';
      let param = {
        mobile: this.account,
      };
      getRequest(sendSms, param).then((res) => {
        this.msg = '发送验证码';
        if (res.data.code === 0) {
          this.count = 60;
          this.msg = '重新获取';
          this.times = 's';
          this.dis = true;
          const timer = setInterval(() => {
            if (this.count > 0 && this.count <= this.count) {
              this.count = this.count - 1;
            } else if (this.count <= 0) {
              this.count = null;
              this.times = null;
              this.dis = false;
              clearInterval(timer)
            }
          }, 1000);
        } else {
          this.msg = '发送验证码';
          uni.showToast({
            title: res.data.msg,
            icon: 'none'
          })
        }
      })
    },
    verImgCode() {
      if (!this.txcode) {
        uni.showToast({
          title: '请输入图形验证码',
          icon: 'none'
        });
        return;
      }
      const param = {
        uuid: this.uuid ? this.uuid : this.longRandom,
        code: this.txcode
      };
      getRequest(actionCode, param).then((res) => {
        if (res.data.data.state === true) {
          this.sendCode();
        } else {
          uni.showToast({
            title: res.data.msg,
            icon: "none"
          })
          this.txcode = '';
          setTimeout(() => {
            this.getImgCode();
          }, 500)
        }
      });
    },
    doSelectStore(id, name) {
      this.store_name = name;
      this.store_id = id;
      this.cancel();
    },
    cancel() {
      this.popup = false
    },
    getStore() {
      getRequest(storeList).then((res) => {
        if (res.data.code == 0) {
          this.storeArray = res.data.data.list;
          // 自动选择第一个门店
          if (this.storeArray.length > 0 && !this.store_id) {
            this.store_id = this.storeArray[0].id;
            this.store_name = this.storeArray[0].store_name;
          }
        } else {
          uni.showToast({
            title: res.data.msg,
            icon: "none"
          })
        }
      });
    },
    //点击注册按钮
    onRegClick() {
      if (!this.store_id||!this.txcode||!this.account||!this.sms||!this.pwd||!this.pwd2||!this.agreeOff) {
        return;
      }
      this.doRes();
    },
    doRes() {
      let pre = /^(?![0-9]+$)(?![a-zA-Z]+$)[0-9A-Za-z]{8,20}$/;
      if (!pre.test(this.pwd)) {
        uni.showToast({
          title: this.$t('请输入8-20位数字+字母组合'),
          icon: "none"
        });
        return;
      }
      if (this.pwd !== this.pwd2) {
        uni.showToast({
          title: this.$t('登录密码不一致！'),
          icon: "none"
        });
        return;
      }
      if (this.agreeOff == false) {
        uni.showToast({
          title: this.$t('请先阅读并同意《注册协议》和《隐私政策》'),
          icon: "none"
        });
        return;
      }
      let param = {
        store_id: this.store_id,
        mobile: this.account,
        password: this.pwd,
        password_confirm: this.pwd2,
        mobile_area: 86,
        protocol_confirm: 1,
        mobile_code: this.sms,
        re_code: this.code,
      }
      let param2 = {
        store_id: this.store_id,
        email: this.account,
        password: this.pwd,
        password_confirm: this.pwd2,
        protocol_confirm: 1,
        email_code: this.sms,
        re_code: this.code,
      }
      postRequest(this.isPhoneOrEmail ? mobileReg : emailReg, this.isPhoneOrEmail ? param : param2, true).then(res => {
        if (res.data.code === 0) {
          uni.showToast({
            title: '注册成功',
            icon: "success"
          });
          setTimeout(() => {
            uni.navigateBack();
          }, 500);
          this.store_id = "";
          this.store_name = "";
          this.account = "";
          this.pwd = "";
          this.pwd2 = "";
          this.sms = "";
          this.code = "";
          this.txcode = "";
          this.codeDis = false;
          this.count = null;
          this.times = null;
          this.dis = false;
          this.msg = '发送验证码';
        } else {
          uni.showToast({
            title: res.data.msg,
            icon: "none"
          });
        }
      });
    },
  }
};
</script>

<style lang="less">
page {
  background-color: #f5f5f5;
}
.regBox {
  min-height: 100%;
  display: flex;
  flex-direction: column;

  .leftImg {
    width: 48rpx;
    height: 48rpx;
  }

  // 内容卡片：白色背景 圆角8px
  .reg-card {
    margin: 22rpx 22rpx 0 22rpx; // 13px 12px 0 28px
    background: #ffffff;
    border-radius: 14rpx; // 8px
    padding: 73rpx 34rpx 120rpx 34rpx; // 底部往下延伸

    // 输入行：图标 + 输入框 + 右侧可选元素
    // 设计图上间距~32px(55rpx) 下间距~20px(34rpx)，上间距大于下间距
    .input-row {
      display: flex;
      align-items: center;
      padding: 55rpx 17rpx 34rpx; // 上55rpx 下34rpx

      &:first-child {
        padding-top: 0; // 第一行上方由卡片padding处理
      }

      .input-icon {
        width: 55rpx; // 32px
        height: 55rpx;
        margin-right: 23rpx; // 约13px (设计图text left 67 - icon 32 - padding 22 = 13)
        flex-shrink: 0;
      }

      .input-field {
        flex: 1;
        font-size: 32rpx; // 16px
        color: #000000;
        font-weight: 500;
      }

      // 清除按钮：圆形 #d9d9d9 背景
      .clear-btn {
        width: 36rpx;
        height: 36rpx;
        border-radius: 50%;
        background: #d9d9d9;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        margin-left: 10rpx;

        .clear-icon {
          width: 19rpx; // 11px
          height: 19rpx;
        }
      }

      // 发送验证码按钮 #ff5500
      .send-btn {
        flex-shrink: 0;
        margin-left: 16rpx;
        padding: 0 20rpx;
        height: 51rpx; // 30px
        line-height: 51rpx;
        border-radius: 26rpx; // 20px ~ 圆角
        background: #ff5500;
        color: #ffffff;
        font-size: 24rpx; // 14px
        text-align: center;
      }

      // 图形验证码图片区域
      .img-code {
        flex-shrink: 0;
        margin-left: 16rpx;
        width: 152rpx; // 89px
        height: 72rpx; // 42px
        display: flex;
        align-items: center;
        justify-content: center;
      }

      // 扫一扫按钮
      .scan-btn {
        width: 40rpx;
        height: 40rpx;
        background: url(/static/login/scan.png) no-repeat 50%;
        background-size: cover;
        flex-shrink: 0;
        margin-left: 16rpx;
      }
    }

    // 分割线 #eeeeee - 间距已在input-row padding中处理
    .input-line {
      width: 100%;
      height: 2rpx; // 1px
      background: #eeeeee;
    }

    // 协议行 - 设计图距离最后一条分割线99px
    .agree-row {
      display: flex;
      align-items: center;
      margin-top: 90rpx;
      padding-left: 26rpx;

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

        .link {
          color: #36cd85;
        }
      }
    }

    // 注册按钮 渐变绿色
    .reg-btn {
      margin-top: 34rpx;
      width: 100%;
      height: 95rpx; // 56px
      border-radius: 17rpx; // 10px
      background-image: linear-gradient(90deg, #55ddaa 0%, #33cc82 100%);
      box-shadow: 0 7rpx 7rpx 0 rgba(51, 204, 127, 0.25);
      color: #ffffff;
      font-size: 34rpx; // 20px
      font-weight: 500;
      line-height: 95rpx;
      text-align: center;

      &.disabled {
        opacity: 0.5;
      }
    }

    // 底部链接
    .bottom-row {
      margin-top: 40rpx;
      text-align: center;
      font-size: 27rpx; // 16px
      color: #999999;

      .login-link {
        color: #ff5500;
      }
    }
  }

  // 门店选择弹窗
  .popup {
    position: fixed;
    bottom: 0;
    right: 0;
    height: 100%;
    width: 100%;
    background: rgba(0, 0, 0, .6);
    z-index: 9999;

    .popup-box {
      position: absolute;
      bottom: 0;
      width: 100%;
      height: 40%;
      background: #fff;
      z-index: 9999;

      .popup-title {
        position: relative;
        height: 72rpx;
        line-height: 72rpx;
        text-align: center;
        font-size: 32rpx;
      }

      .popup-cancel {
        position: absolute;
        right: 30rpx;
        color: #067a6d;
        font-size: 28rpx;
      }

      .popup-list {
        width: 100%;
        padding-top: 20rpx;

        .popup-scroll {
          height: 400rpx;

          .popup-item {
            margin: 20rpx 0;
            font-size: 32rpx;
            text-align: center;
          }
        }
      }
    }

    .bottom-gap {
      height: 0;
      height: constant(safe-area-inset-bottom);
      height: env(safe-area-inset-bottom);
    }
  }
}
</style>
