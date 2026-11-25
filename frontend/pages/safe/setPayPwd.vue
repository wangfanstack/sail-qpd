<template>
	<view class="setPayPwd" style="height: 100%;">
		<nav-bar :title="type?$t('修改安全密码'):$t('设置安全密码')" @click-left="back">
      <template v-slot:left>
        <image src="/static/components/base-layout/back_black.png" class="leftImg" />
      </template>
		</nav-bar>
		<view class="input-wrapper">
			<view v-if="type" class="uni-inline-item cell-row">
				<view :class="inputLayout">
					<view class="input-title uni-inline-item">{{$t('旧密码')}}</view>
					<input v-model="oldPwd" class="forget-input" :style="oldPwd?'-webkit-text-security:disc':''"
						type="number" :placeholder="$t('请输入旧密码')" maxlength="6" />
				</view>
			</view>
			<view class="uni-inline-item cell-row">
				<view :class="inputLayout">
					<view class="input-title uni-inline-item">{{$t('新密码')}}</view>
					<input v-model="newPwd" class="forget-input" :style="newPwd?'-webkit-text-security:disc':''"
						type="number" :placeholder="type?$t('请输入新密码'):$t('设置安全密码')" maxlength="6" />
				</view>
			</view>
			<view class="uni-inline-item cell-row">
				<view :class="inputLayout">
					<view class="input-title uni-inline-item">{{$t('确认密码')}}</view>
					<input v-model="newPwd1" class="forget-input" :style="newPwd1?'-webkit-text-security:disc':''"
						type="number" :placeholder="$t('请确认密码')" maxlength="6" />
				</view>
			</view>
			<view class="foot flex-column ag-ct jt-ct">
				<view v-if="type&&( !newPwd || !newPwd1 || !oldPwd)" class="safe-btnAll disBtn">{{$t('确定')}}</view>
				<view v-else-if=" !newPwd||!newPwd1" class="safe-btnAll disBtn">{{$t('确定')}}</view>
				<view v-else class="safe-btnAll defaultBtn" @tap="throttle(sure,1000)"><text class="ag-ct jt-ct">{{$t('确定')}}</text></view>
			</view>
			<view class="forget-link" v-if="type" @tap="forgetPwd">{{$t('忘记密码')}}？</view>
		</view>
	</view>
</template>

<script>
	import throttle from "../../utils/throttle";
import { getRequest, postRequest } from '@/utils/net'
	import {
    userSafepwdSet,
		getUserInfo
	} from '../../api/';
	export default {
		data() {
			return {
				type: false,
				oldPwd: '',
				newPwd: '',
				newPwd1: '',
				eye2: true,
				eye3: true,
				canBack: true,
				nowLang: uni.getStorageSync('lang'),
				showLeft: true,
				jump: '', //未设置安全密码,点击广告传来跳转模块
				hold: false
			}
		},
		computed: {
			inputLayout() {
				let className = 'uni-inline-item flex-1';
				return className;
			},
			eye2Status() {
				let className = this.eye2 ? 'iconyanjing_bi' : 'iconyanjing';
				return className;
			},
			eye3Status() {
				let className = this.eye3 ? 'iconyanjing_bi' : 'iconyanjing';
				return className;
			}
		},
		onReady() {
			//#ifdef MP || APP-PLUS
			plus.navigator.closeSplashscreen();
			//#endif
		},
		onLoad(e) {
			if (e) {
				this.type = e.type;
				this.showLeft = e.type;
			}
			if (e.jump) {
				this.jump = e.jump;
			}
		},
		onShow() {
			this.hold = false;
			if (!this.type) {
				this.getUserInfo();
			}
		},
		methods: {
      throttle,
			//忘记密码
			forgetPwd() {
				uni.navigateTo({
					url: 'forgerPayPwd?action=1'
				})
			},
			back() {
				if (this.canBack) {
					this.$back();
				}
			},
			//获取用户信息
			getUserInfo() {
				getRequest(getUserInfo).then(res => {
					if (res.data.code == 0) {
						uni.setStorage({
							key: "setPayPwd",
							data: res.data.data.safe_password_status
						});
						if (res.data.data.safe_password_status) {
							setTimeout(() => {
								uni.reLaunch({
									url: "/pages/home/home"
								});
							})
						}
					} else {
						uni.showToast({
							title: res.data.msg,
							icon: "none"
						});
					}
				})
			},
			// 确定
      sure() {
        if(this.hold)return;
        let pre = /^\d{6}/;
        if(!pre.test(this.newPwd)){
          uni.showToast({
            title: '请输入六位纯数字',
            icon: 'none'
          })
        }else if (this.newPwd !== this.newPwd1) {
          uni.showToast({
            title: '两次密码不一致',
            icon: 'none'
          })
        } else {
          this.hold = true
          // 确定
          let param = {
            newPwd: this.newPwd
          };
          let param2 = {
            oldPwd: this.oldPwd,
            newPwd: this.newPwd,
          };
          postRequest(userSafepwdSet, this.type?param2:param,true).then((res) => {
            if (res.data.code === 0) {
              this.canBack = false;
              uni.showToast({
                title: this.type?'修改成功':'设置成功',
                icon: 'success'
              })
              uni.setStorage({
                key: "safe_password_status",
                data: 1
              });

              setTimeout(() => {
                uni.navigateBack();
              }, 1000)
              //
            } else {
              this.hold = false
              uni.showToast({
                title: res.data.msg,
                icon: 'none'
              })
            }
          })

        }
      },
			// 清除按钮
			clearInput(n) {
				if (n === 1) {
					this.oldPwd = '';
				}
				if (n === 2) {
					this.newPwd = '';
				}
				if (n === 3) {
					this.newPwd1 = '';
				}
			},
			// 小眼睛
			eyeToggle(num) {
				if (num === 1) {
					this.eye1 = !this.eye1;
				}
				if (num === 2) {
					this.eye2 = !this.eye2;
				}
				if (num === 3) {
					this.eye3 = !this.eye3;
				}
			},
		}
	}
</script>

<style lang="less">
	@import "./safe.less";
</style>
