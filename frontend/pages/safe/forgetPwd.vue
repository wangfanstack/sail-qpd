<template>
	<view class="forgetPwdBox">
		<nav-bar :title="$t('忘记密码')" @click-left="$back">
      <template v-slot:left>
        <image src="/static/components/base-layout/back_black.png" class="leftImg" />
      </template>
		</nav-bar>
		<view class="input-wrapper">
			<view class="uni-inline-item cell-row">
        <view class="uni-inline-item flex-1">
          <view class="input-title" >{{$t('账户')}}</view>
          <view class="flex-1">
            <input v-model="account" class="forget-input" type="text" placeholder="请输入手机号码/邮箱号" :disabled="Disabled"/>
          </view>
        </view>
      </view>
      <view class="uni-inline-item cell-row ">
        <view class="uni-inline-item">
          <view class="input-title" >{{$t('验证码')}}</view>
          <view>
            <input v-model="code" class="forget-input"  type="text" placeholder="请输入验证码" />
          </view>
        </view>
        <view class="uni-inline-item">
          <!-- <view v-if="code.length>0" class="close iconfont iconclosecircle" @tap="clearInput(2)"></view> -->
          <view class="uni-center code-btn secondaryBtn" @tap="sendCode">{{count&&count>0?(count+times):msg}}</view>
        </view>
      </view>
      <view class="uni-inline-item cell-row" >
        <view class="uni-inline-item flex-1">
          <view class="input-title" >{{$t('新密码')}}</view>
          <view class="flex-1">
            <input v-model="pwd" class="forget-input"  password :placeholder="$t('请输入新密码')"/>
          </view>
        </view>
      </view>
      <view class="uni-inline-item cell-row">
        <view class="uni-inline-item flex-1">
          <view class="input-title" >{{$t('确认密码')}}</view>
          <view class="flex-1">
            <input v-model="pwd1" class="forget-input"  password :placeholder="$t('请确认密码')"/>
          </view>
        </view>
      </view>
    <view class="foot flex-column ag-ct jt-ct">
      <view class="safe-btnAll disBtn" v-if=" !account || !code || !pwd1 || !pwd">{{$t('确认')}}</view>
      <view class="safe-btnAll defaultBtn" v-else @click="nextStep" hover-class="uni-list-cell-hover">
        <text class="ag-ct jt-ct">{{$t('确认')}}</text>
      </view>
    </view>
    </view>
		<view v-if="can_change" @tap="doEmail" class="email">{{phone_email?$t('通过邮箱找回'):$t('通过手机号找回')}}</view>
  </view>
</template>

<script>import { getRequest, postRequest } from '@/utils/net'


	import {
	userPwdForget,
	sendSms,
	sendEmail
} from '../../api/';
	export default {
		data() {
			return {
				account: '', // 账户
				code: '', // 验证码
				msg: '', // 验证码按钮文本
				nationCode: '86', // 国际区号
				dis: false,
				count: '',
				times: '',
				nowLang: uni.getStorageSync('lang'),
				action: '',
				pwd: '',
				pwd1: '',
				phone_email: false, //默认邮箱找回
				Disabled: false,
        can_change: false,//是否显示切换
        mobile: '',
        email: ''   
			}
		},
		onLoad(e) {
			if (e.action == 1) {
				this.action = e.action;
        this.mobile = uni.getStorageSync("mobile") ? uni.getStorageSync("mobile") : '';
        this.email = uni.getStorageSync("email") ? uni.getStorageSync("email") : '';
        
        if(this.mobile){
          this.phone_email = true
        }
        //两者都有邮箱优先显示，可以切换为手机号找回
        if(this.mobile && this.email){
          this.can_change = true
          this.phone_email = false
        }
				this.panduan()
			}
			// this.getTypes();
		},
		onShow() {
			// this.$setNavBarColor();
			this.msg = this.$t('获取验证码');
		},
		computed: {
			inputLayout() {
				let className = this.nowLang === 'en-us' ? 'flex-column flex-1' : 'uni-inline-item';
				return className;
			}
		},
		methods: {
      //登录状态判断账户
      panduan() {  
        if(this.phone_email){
          this.account = this.mobile
          if(this.account){
            this.$nextTick(()=>{
              this.Disabled = true
            })
          }
        }else{
          this.account = this.email
          if(this.account){
            this.$nextTick(()=>{
              this.Disabled = true
            })
          }
        }
      },
      // 通过邮箱找回
      doEmail() {
        this.phone_email = !this.phone_email
        this.account = '';
        if(this.action==1){
          this.panduan()
        }
        this.sms = '';
        this.pwd = '';
        this.pwd1 = '';
        this.code = '';
        this.count = null;
        this.dis = false;
        this.Disabled = false
        this.msg = '获取验证码';
        clearInterval(this.times)
      },
      // 下一步
      nextStep() {
        let pre = /^(?![0-9]+$)(?![a-zA-Z]+$)[0-9A-Za-z]{8,20}$/;
        if (!pre.test(this.pwd)) {
          uni.showToast({
            title: '请输入8-20位数字+字母组合',
            icon: 'none'
          })
        }else if (this.pwd !== this.pwd1) {
          uni.showToast({
            title: '两次密码不一致',
            icon: 'none'
          })
        } else {
          // 下一步
          let param = {
            account: this.account,
            code: this.code,
            new_password: this.pwd,
            new_password_confirm: this.pwd1
          };
          
          // postRequest(this.phone_email?userPwdForget:userPwdForgetEmail, this.phone_email?param:param2).then((res) => {
          postRequest(userPwdForget, param).then((res) => {
            if (res.data.code === 0) {
              const token = uni.getStorageSync("token");
              uni.showToast({
                title: '修改成功',
                icon: 'success'
              })
              if(token){
                this.$store.commit("logout", "");
                setTimeout(() => {
                  uni.redirectTo({
                    url:'/pages/login/login?type=logout'
                  })
                }, 1000)
              }else {
                setTimeout(() => {
                  uni.navigateBack();
                },1000)
              }
            } else {
              uni.showToast({
                title: res.data.msg,
                icon: 'none'
              })
            }
          })

        }
      },
      // 点击获取验证码
      sendCode() {
        if(this.dis){
          return;
        }
        let message = '请输入手机号码/邮箱号'
        if (!this.account) {
          uni.showToast({
            title: message,
            icon: 'none'
          });
          return;
        }
        this.getMsgCode();
      },
      // 获取验证码
      getMsgCode() {
        this.msg = '发送中';
        let param = {};
        param.mobile= this.account;
        
        getRequest(sendSms, param).then((res) => {
          // getRequest(sendSms, param).then((res) => {
          if (res.data.code === 0) {
            this.count = 60;
            this.msg = '重新获取';
            this.times = 's';
            this.dis = true;
            const timer = setInterval(() => {
              if (this.count > 0 && this.count <= this.count) {
                this.count = this.count - 1;
              } else if(this.count <= 0){
                this.count = null;
                this.times = null;
                this.dis = false;
                clearInterval(timer)
              }
            }, 1000);
          } else {
            this.msg = '获取验证码';
            uni.showToast({
              title: res.data.msg,
              icon: 'none'
            })
          }
        })
      },
      // 清除按钮
      clearInput(n) {
        if (n === 1) {
          this.account = '';
        }
        if (n === 2) {
          this.code = '';
        }
      },
    }
	}
</script>

<style lang="less">
	@import "./safe.less";
</style>
