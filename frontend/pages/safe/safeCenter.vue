<template>
  <view class="safeCenter">
    <nav-bar :title="$t('账号与安全')" @click-left="back" fixed>
      <template v-slot:left>
        <image src="/static/components/base-layout/back_black.png" class="leftImg" />
      </template>
    </nav-bar>
    <view class="u-m-t-25">
      <navigator :url="accountType ? '/pages/safe/forgetPwd?action=1':'setPwd'">
        <view class="sp-bw ag-ct u-light-bg u-p-30">
          {{$t('修改登录密码')}}
          <text class="arrow-a"></text>
        </view>
      </navigator>
      <navigator url="/pages/safe/setPayPwd?type=true" v-if="show">
        <view class="sp-bw ag-ct u-light-bg u-p-30 u-m-t-5">
          {{$t('修改安全密码')}}
          <text class="arrow-a"></text>
        </view>
      </navigator>
      <navigator url="/pages/safe/setPayPwd" v-else>
        <view class="sp-bw ag-ct u-light-bg u-p-30 u-m-t-5">
          <view class="left">
            {{$t('设置安全密码')}}
          </view>
          <text class="arrow-a"></text>
        </view>
      </navigator>
      <navigator @click="signOut(0)">
        <view class="sp-bw ag-ct u-light-bg u-p-30 u-m-t-5">
          {{$t('注销账号')}}{{isSignOut ? '（审核中）' : ''}}
          <text class="arrow-a"></text>
        </view>
      </navigator>
    </view>
    <!--注销账号弹窗-->
		<uni-popup ref="signOutPopup" :type="'center'" :mask="true" :mask-click="true">
			<view class="tipPup" style="border-radius: 10rpx;">
				<view class="tipPup-top-nl">温馨提示</view>
				<view class="tipPup-center">
					<view>您正在申请注销账号，申请通过后，您在本产品的所有数据（包括使用记录、个人设置等）将被永久删除，是否确认?</view>
				</view>
				<view class="tipPup-btn">
					<view class="tipPup-btn tipPup-cancel" @tap="cancelSignOut">取消</view>
					<view class="tipPup-btn tipPup-confirm" @tap="signOut(1)">确认</view>
				</view>
			</view>
		</uni-popup>
  </view>
</template>

<script>import { getRequest } from '@/utils/net'


	import {
    getUserInfo
	} from "../../api/";
	export default {
		data() {
			return {
				Top: (uni.getSystemInfoSync().statusBarHeight * 2 + 20) + "rpx",
			rightarrow: '',
			show: true,
			accountType: false,
        isSignOut: false,
			}
		},
		onLoad() {
			this.accountType = uni.getStorageSync("accountType");
		},
		onShow() {
      this.getSafePassword();
		},
		methods: {
      //注销账号
      signOut(type){
        this.isSignOut = uni.getStorageSync('isSignOut');
        if(this.isSignOut || type == 1){
          this.isSignOut = true;
          uni.setStorageSync('isSignOut', true);
          this.$refs.signOutPopup.close();
          uni.showToast({
            title: "请耐心等待平台审核，审核通过后您的账号将永久注销。",
            icon: "none"
          })
        }else{
          this.$refs.signOutPopup.open();
        }
      },
      //取消注销
      cancelSignOut(){
        this.$refs.signOutPopup.close();
      },
      //获取是否是第一次设置交易密码
      getSafePassword(){
        getRequest(getUserInfo).then(res => {
          if (res.data.code===0) {
            this.show = res.data.data.info.safe_password_status; //0未设置
            uni.setStorage({
              key: "safe_password_status",
              data: res.data.data.info.safe_password_status //0未设置
            });
          }
        });
      },

			//返回
			back() {
				uni.navigateBack({})
			},
		}
	}
</script>

<style lang="less">

</style>
