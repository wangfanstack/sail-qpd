<template>
	<view class="setPwd" style="height: 100%;">
		<nav-bar :title="$t('修改登录密码')" @click-left="back">
      <template v-slot:left>
        <image src="/static/components/base-layout/back_black.png" class="leftImg" />
      </template>
		</nav-bar>
		<view class="input-wrapper">
			<view class="uni-inline-item cell-row">
				<view class="uni-inline-item flex-1">
					<view class="input-title uni-inline-item">{{$t('旧密码')}}</view>
					<input v-model="oldPwd" class="forget-input" password :placeholder="$t('请输入旧密码')" maxlength="20" />
				</view>
			</view>
			<view class="uni-inline-item cell-row">
				<view class="uni-inline-item flex-1">
					<view class="input-title uni-inline-item">{{$t('新密码')}}</view>
					<input v-model="newPwd" class="forget-input" password :placeholder="$t('请输入新密码')" maxlength="20" />
				</view>
			</view>
			<view class="uni-inline-item cell-row">
				<view class="uni-inline-item flex-1">
					<view class="input-title uni-inline-item">{{$t('确认密码')}}</view>
					<input v-model="newPwd1" class="forget-input" password :placeholder="$t('请确认登录密码')"
						maxlength="20" />
				</view>
			</view>
			<view class="foot flex-column ag-ct jt-ct">
				<view v-if=" !newPwd || !newPwd1 || !oldPwd" class="safe-btnAll disBtn">{{$t('确认')}}</view>
				<view v-else-if=" !newPwd||!newPwd1" class="safe-btnAll disBtn">{{$t('确认')}}</view>
				<view v-else class="safe-btnAll defaultBtn" @tap="sure"><text class="ag-ct jt-ct">{{$t('确认')}}</text></view>
			</view>
			<view class="forget-link" @tap="forgetPwd">{{$t('忘记密码')}}？</view>
		</view>
	</view>
</template>

<script>import { postRequest } from '@/utils/net'


	import {
		userPwdEdit,
	} from '../../api/';
	export default {
		data() {
			return {
				oldPwd: '',
				newPwd: '',
				newPwd1: '',
			}
		},
		methods: {
			//忘记密码
			forgetPwd() {
				uni.navigateTo({
					url: 'forgetPwd?action=1'
				})
			},
			back() {
				uni.navigateBack()
			},
			// 确定
			sure() {
				let pre = /^(?![0-9]+$)(?![a-zA-Z]+$)[0-9A-Za-z]{8,20}$/;
				if (this.newPwd !== this.newPwd1) {
					uni.showToast({
						title: this.$t('两次密码不一致'),
						icon: 'none'
					})
				} else if (!pre.test(this.newPwd)) {
					uni.showToast({
						title: this.$t('请输入8-20位数字+字母组合的密码'),
						icon: 'none'
					})
				} else {
					let param = {
            old_password: this.oldPwd,
            new_password: this.newPwd,
            new_password_confirm: this.newPwd1
					};
					postRequest(userPwdEdit, param).then((res) => {
						if (res.data.code === 0) {
							this.$store.commit("logout", "");
							uni.showToast({
								title: this.$t('修改成功'),
								icon: 'success'
							})
							setTimeout(() => {
								uni.redirectTo({
									url: '/pages/login/login'
								})
							}, 1000)

						} else {
							uni.showToast({
								title: res.data.msg,
								icon: 'none'
							})
						}
					})

				}
			},
		}
	}
</script>

<style lang="less">
	@import "./safe.less";
</style>
