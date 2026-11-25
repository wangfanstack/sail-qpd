<template>
	<view class="myinfo">
		<nav-bar title="设置" title-color="#000" background="#fff" @click-left="back" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>

		<view class="person">
			<view class="my_logo ">
				<view class="sp-bw ag-ct line" style="border-bottom: 1px solid #ffffff" @click="modifyAvatarz">
					<view class="left">我的头像</view>
					<view class="headImgBox sp-bw ag-ct">
						<view class="headImg" :style="{ backgroundImage: 'url(' + headImg + ')' }">
						</view>
						<text style="position: absolute;right: -48rpx;top:28rpx;" class="arrow-a rightarrow"></text>
					</view>
				</view>
			</view>
			<view class="my_logo cont">
				<view class="sp-bw ag-ct line" style="padding-top: 20rpx;">
					<view class="left">UID</view>
					<view class="ag-ct">
						<text style="color:#a1a1a1;position: relative;right: 44rpx;">{{ uid ? uid : '' }}</text>
						<view class="headImgBox ag-ct"></view>
					</view>
				</view>
				<view class="sp-bw ag-ct line" style="padding-top: 20rpx" @click="bindPhone">
					<view class="left">
						手机号
					</view>
					<view class="ag-ct">
						<text style="color:#a1a1a1;position: relative;right: 0rpx;"
							:style="username ? 'padding-right:15rpx' : ''">{{ username || '未绑定' }}</text>
						<text v-if="!username" class="arrow-a"></text>
					</view>
				</view>
				<view v-if="email" class="sp-bw ag-ct line" style="padding-top: 20rpx">
					<view class="left">
						邮箱号
					</view>
					<view class="ag-ct">
						<text style="color:#a1a1a1;position: relative;right: 44rpx;">{{ email }}</text>
						<view class="headImgBox ag-ct"></view>
					</view>
				</view>
				<view class="sp-bw ag-ct line" style="padding-top: 20rpx;" @click="changeNickName">
					<view class="left">昵称</view>
					<view class="ag-ct">
						<text style="color:#a1a1a1;position: relative;right: 0rpx;">{{ name ? name : '' }}</text>
						<text class="arrow-a"></text>
					</view>
				</view>


				<view class="sp-bw ag-ct line" style="padding-top: 20rpx;  border-bottom: 1px solid #ffffff">
					<view class="sp-bw ag-ct" style="width: 100%;" @click="goBindyqr">
						<view class="left">我的邀请人</view>
						<view class="ag-ct">
							<text style="color:#a1a1a1;position: relative;right: 0rpx;"
								:style="yqr ? 'padding-right:15rpx' : ''">{{ yqr ? yqr : '未绑定' }}</text>
							<text v-if="!yqr" class="arrow-a"></text>

						</view>
					</view>
				</view>
			</view>
			<view class="my_logo cont">
				<view class="sp-bw ag-ct line" @click="goSafe">
					<view class="left">账号与安全</view>
					<text class="arrow-a"></text>
				</view>
				<view class="sp-bw ag-ct line" style="padding-top: 20rpx;" @click="goAddress">
					<view class="left">收货地址</view>
					<text class="arrow-a"></text>
				</view>
				<view class="sp-bw ag-ct line" style="padding-top: 20rpx;" @click="goWithdrawal">
					<view class="left">提现信息</view>
					<text class="arrow-a"></text>
				</view>
			</view>

			<!-- 清除视频缓存（只清缓存，不影响学习进度） -->
			<view class="my_logo cont">
				<view class="sp-bw ag-ct line" style="border-bottom: 1px solid #ffffff" @click="clearVideoCache">
					<view class="left">清除视频缓存</view>
					<view class="ag-ct">
						<text style="color:#a1a1a1;position: relative;right: 0rpx;">{{ cacheText }}</text>
						<text class="arrow-a"></text>
					</view>
				</view>
			</view>

			<view class="my_logo cont">
				<view class="sp-bw ag-ct line" style="border-bottom: 1px solid #ffffff" @click="gogy">
					<view class="left">关于我们</view>
					<text class="arrow-a"></text>
				</view>
			</view>
			<view style="padding-bottom: 60rpx">
				<button class="btn" type="primary" hover-class="uni-list-cell-hover" @click="logoutTip">退出登录</button>
			</view>
		</view>
		<!-- 绑定手机号弹窗 -->
		<uni-popup ref="bindMobilePopup" :type="'center'" :mask="true" :mask-click="true">
			<view class="bind-mobile-popup">
				<view class="bind-mobile-title">绑定手机号</view>
				<view class="bind-mobile-desc">绑定后可用于登录与安全验证</view>
				<view class="bind-mobile-field">
					<input :placeholder="'请输入手机号'" type="number" class="bind-mobile-input" v-model="bindMobile"
						maxlength="11" />
				</view>
				<view class="bind-mobile-field bind-mobile-field-code">
					<input :placeholder="'请输入验证码'" type="number" class="bind-mobile-input" v-model="bindCode"
						maxlength="6" />
					<view class="bind-mobile-code-btn" :class="{ 'is-disabled': dis }" @click="sendBindCode">
						{{ count && count > 0 ? (count + times) : msg }}
					</view>
				</view>
				<view class="bind-mobile-actions">
					<view class="bind-mobile-btn bind-mobile-btn-cancel" @click="cancelBind">取消</view>
					<view class="bind-mobile-btn bind-mobile-btn-confirm" @click="confirmBind">确定</view>
				</view>
			</view>
		</uni-popup>
		<!-- 修改昵称弹窗 -->
		<uni-popup ref="nickNamePopup" :type="'center'" :mask="true" :mask-click="true">
			<view class="tipPup" style="border-radius: 10rpx;">
				<view class="tipPup-top-nl">修改昵称</view>
				<view class="tipPup-center">
					<view class="tipPup-input ag-ct u-text-center u-m-l-40 u-m-r-40 u-p-b-20 u-p-t-10">
						<input :placeholder="'请输入昵称'" class="flex-1" v-model="nickName" maxlength="8" />
					</view>
				</view>
				<view class="tipPup-btn">
					<view class="tipPup-btn tipPup-cancel" @click="cancel">取消</view>
					<view class="tipPup-btn tipPup-confirm" @click="confirm">确定</view>
				</view>
			</view>
		</uni-popup>
		<!-- 绑定邀请人弹窗 -->
		<uni-popup ref="yqrPopup" :type="'center'" :mask="true" :mask-click="true">
			<view class="tipPup" style="border-radius: 10rpx;">
				<view class="tipPup-top-nl">绑定邀请人</view>
				<view class="tipPup-center">
					<view class="tipPup-input ag-ct u-text-center u-m-l-40 u-m-r-40 u-p-b-20 u-p-t-10">
						<input :placeholder="'请输入好友的邀请码'" class="flex-1" v-model="yqrCode" maxlength="8" />
						<!--#ifdef APP-PLUS-->
						<view class="qr-icon" @click="scan"></view>
						<!--#endif-->
					</view>
				</view>
				<view class="tipPup-btn">
					<view class="tipPup-btn tipPup-cancel" @click="cancel2">取消</view>
					<view class="tipPup-btn tipPup-confirm" @click="confirm2">确定</view>
				</view>
			</view>
		</uni-popup>

		<!--退出登录弹窗-->
		<!-- #ifdef APP-PLUS -->
		<!-- 清除视频缓存二次确认（统一二次确认组件，禁止 uni.showModal） -->
		<confirm-popup ref="confirmCache" />
		<!-- #endif -->
		<uni-popup ref="logoutPopup" :type="'center'" :mask="true" :mask-click="true">
			<view class="tipPup" style="border-radius: 10rpx;">
				<view class="tipPup-top-nl">温馨提示</view>
				<view class="tipPup-center u-text-center">
					<view>是否确认退出登录?</view>
				</view>
				<view class="tipPup-btn">
					<view class="tipPup-btn tipPup-cancel" @tap="cancel3">取消</view>
					<view class="tipPup-btn tipPup-confirm" @tap="throttle(Logout, 1000)">确认</view>
				</view>
			</view>
		</uni-popup>
	</view>
</template>

<script>
import {
	userbindInvitationCode,
	userOut,
	userEdit,
	getUserInfo,
	sendSms
} from "../../api/";

import throttle from "../../utils/throttle";
import { setItem } from "../../utils/storageHelper";
// 清除视频缓存（App 端；统一二次确认组件，禁止 uni.showModal）
import ConfirmPopup from "../../components/course/confirm-popup.vue";
import { getCacheSummary, clearAllCache } from "../../utils/videoCache.js";
import { getRequest, postRequest } from '@/utils/net'
import { checkPrivacy, showToast } from '@/utils/utils'
import { uploadFile } from '@/utils/uploadFile'

export default {
	components: {
		ConfirmPopup
	},
	data() {
		return {
			nickName: '', //昵称
			cacheCount: 0, // 已缓存视频数（App）
			cacheSize: 0, // 缓存占用（字节）
			Top: (uni.getSystemInfoSync().statusBarHeight * 2 + 20) + "rpx",
			rightarrow: null,
			user_logo: "",
			username: "",
			yqr: "", //邀请人
			name: "", //昵称
			uid: "", //唯一编号
			service_name: "", //所属服务中心
			grade_id: "", //会员等级ID
			re_num: "", //推荐人数
			email: "",
			yqrCode: "", //绑定邀请人的邀请码
			bindMobile: "", //绑定手机号
			bindCode: "", //绑定手机验证码
			count: 0, //倒计时秒数
			times: "", //倒计时单位
			msg: "获取验证码", //验证码按钮文案
			dis: false, //倒计时中禁用
			disClick: false,
		}
	},

	computed: {
		headImg() {
			return this.user_logo && this.user_logo.url ? this.user_logo.url : '/static/my/head.png'
		},
		// 缓存占用文案（末行右侧展示）
		cacheText() {
			if (!this.cacheCount) return '暂无缓存';
			const size = this.formatCacheSize(this.cacheSize);
			return size ? size : (this.cacheCount + ' 个视频');
		}
	},

	onShow() {
		this.refreshCacheSummary();
		if (uni.getStorageSync("invite_code")) {
			this.yqrCode = uni.getStorageSync("invite_code");
			uni.setStorage({
				key: "invite_code",
				data: ''
			});
		}
		this.getInfo();
	},

	methods: {
		throttle,
		// ===== 视频缓存（App 端，见 utils/videoCache.js）=====
		// 刷新缓存占用（进入设置页时调用；H5 无本地缓存，恒为 0）
		refreshCacheSummary() {
			// #ifdef APP-PLUS
			getCacheSummary().then(res => {
				this.cacheCount = (res && res.count) || 0;
				this.cacheSize = (res && res.size) || 0;
			}).catch(() => { });
			// #endif
		},
		// 字节 → 可读文案
		formatCacheSize(bytes) {
			const b = Number(bytes) || 0;
			if (b <= 0) return '';
			if (b < 1024 * 1024) return (b / 1024).toFixed(1) + ' KB';
			return (b / 1024 / 1024).toFixed(1) + ' MB';
		},
		// 清除全部视频缓存（二次确认；只清缓存，不影响学习进度）
		clearVideoCache() {
			this.$refs.confirmCache.open({
				title: '温馨提示',
				content: this.cacheCount ? `确定清除全部视频缓存吗？（占用 ${this.cacheText}）` : '确定清除全部视频缓存吗？',
				cancelText: '取消',
				confirmText: '确定'
			}).then(ok => {
				if (!ok) return;
				const n = clearAllCache();
				this.cacheCount = 0;
				this.cacheSize = 0;
				uni.showToast({ title: n > 0 ? '已清除' : '暂无缓存', icon: 'none' });
				// 目录删除是异步的，稍后再刷一次占用
				setTimeout(() => this.refreshCacheSummary(), 500);
			});
		},
		//绑定手机号
		bindPhone() {
			if (!this.username) {
				this.bindMobile = "";
				this.bindCode = "";
				this.$refs.bindMobilePopup.open();
			}
		},
		//取消绑定手机号
		cancelBind() {
			this.$refs.bindMobilePopup.close();
			this.bindMobile = "";
			this.bindCode = "";
		},
		//发送手机验证码
		sendBindCode() {
			if (this.dis) {
				return;
			}
			if (!this.bindMobile) {
				uni.showToast({
					title: "请输入手机号",
					icon: "none"
				});
				return;
			}
			if (!/^1\d{10}$/.test(this.bindMobile)) {
				uni.showToast({
					title: "请输入正确的手机号",
					icon: "none"
				});
				return;
			}
			this.msg = "发送中";
			const param = {
				mobile: this.bindMobile
			};
			getRequest(sendSms, param).then(res => {
				this.msg = "获取验证码";
				if (res.data.code === 0) {
					this.count = 60;
					this.msg = "重新获取";
					this.times = "s";
					this.dis = true;
					const timer = setInterval(() => {
						if (this.count > 0) {
							this.count = this.count - 1;
						} else if (this.count <= 0) {
							this.count = 0;
							this.times = "";
							this.dis = false;
							this.msg = "获取验证码";
							clearInterval(timer);
						}
					}, 1000);
				} else {
					uni.showToast({
						title: res.data.msg,
						icon: "none"
					});
				}
			});
		},
		//确认绑定手机号
		confirmBind() {
			if (this.disClick) return;
			if (!this.bindMobile) {
				uni.showToast({
					title: "请输入手机号",
					icon: "none"
				});
				return;
			}
			if (!/^1\d{10}$/.test(this.bindMobile)) {
				uni.showToast({
					title: "请输入正确的手机号",
					icon: "none"
				});
				return;
			}
			if (!this.bindCode) {
				uni.showToast({
					title: "请输入验证码",
					icon: "none"
				});
				return;
			}
			this.disClick = true;
			postRequest(userEdit, {
				mobile: this.bindMobile,
				code: this.bindCode
			}, true).then(res => {
				this.disClick = false;
				if (res.data.code === 0) {
					uni.showToast({
						title: "绑定成功",
						icon: "success"
					});
					// 与登录保持一致，写入缓存
					setItem('mobile', this.bindMobile);
					this.$refs.bindMobilePopup.close();
					this.bindMobile = "";
					this.bindCode = "";
					this.getInfo();
				} else {
					uni.showToast({
						title: res.data.msg,
						icon: "none"
					});
				}
			});
		},
		//取消
		cancel3() {
			this.$refs.logoutPopup.close();
			setTimeout(() => {
				this.disClick = false;
			}, 500)
		},

		Logout() {
			if (this.disClick) return;
			this.disClick = true;
			this.cancel3();
			uni.reLaunch({
				url: "/pages/login/login"
			});
			getRequest(userOut).then(res => { });
			this.$store.commit("logout", "");
		},

		//邀请码扫一扫
		async scan() {
			//敏感权限，需要先判断隐私同意
			const agree = await checkPrivacy();
			if (agree) {
				uni.scanCode({
					success: (res) => {
						this.yqrCode = res.result.split('?code=')[1] || '';
					}
				})
			}
		},

		//点击绑定邀请人出现弹窗
		goBindyqr() {
			if (!this.yqr) {
				this.$refs.yqrPopup.open();
			}
		},

		//取消
		cancel2() {
			this.$refs.yqrPopup.close();
			this.yqrCode = "";
		},

		//确定
		confirm2() {
			if (!this.yqrCode) {
				uni.showToast({
					title: "请输入邀请码",
					icon: "none"
				});
				return
			}
			if (!this.dis) {
				this.dis = true;
				const token = uni.getStorageSync("token");
				const param = {
					accessToken: token,
					re_code: this.yqrCode
				};
				postRequest(userbindInvitationCode, param, true).then(res => {
					if (res.data.code === 0) {
						uni.showToast({
							title: "绑定成功"
						});
						this.$refs.yqrPopup.close();
						this.getInfo();
						this.yqrCode = "";
						this.dis = false;
					} else {
						this.dis = false;
						uni.showToast({
							title: res.data.msg,
							icon: "none"
						});
					}
				});
			}
		},

		//得到会员的基本信息
		getInfo() {
			getRequest(getUserInfo).then(res => {
				if (res.data.code === 0) {
					this.email = res.data.data.info.email;
					this.username = res.data.data.info.mobile;
					this.user_logo = res.data.data.info.head_img;
					this.yqr = res.data.data.info.referral_name;
					this.name = res.data.data.info.nick_name;
					this.uid = res.data.data.info.username;
					this.user_agent = res.data.data.info.user_agent;
					uni.setStorageSync('vuex_user', res.data.data.info)
					// 同步 IM 访问权限（im_status：0 关闭 / 1 开启）
					this.$store.commit('setImStatus', res.data.data.info.im_status)
				} else {
					uni.showToast({
						title: res.data.msg,
						icon: "none"
					});
				}
			});
		},


		//退出登录提示
		logoutTip() {
			this.$refs.logoutPopup.open();
		},

		//修改昵称弹窗
		changeNickName() {
			this.nickName = this.name
			this.$refs.nickNamePopup.open();
		},

		editnickname(val) {
			this.$refs.nickNamePopup.close();
			this.nickName = "";
		},

		//确认修改昵称
		confirm() {
			if (this.nickName == '' || !this.nickName) {
				uni.showToast({
					title: '昵称不能为空',
					icon: "none"
				});
				return;
			}
			postRequest(userEdit, {
				nick_name: this.nickName,
			}, true).then(res => {
				if (res.data.code == 0) {
					uni.showToast({
						title: '修改成功',
						icon: "success"
					});
					this.$refs.nickNamePopup.close();
					this.getInfo();
				} else {
					uni.showToast({
						title: res.data.msg,
						icon: "none"
					});
				}
			})
		},

		cancel() {
			this.$refs.nickNamePopup.close();
			this.nickName = "";
		},

		//去账户中心
		goSafe() {
			uni.navigateTo({
				url: "/pages/safe/safeCenter"
			})
		},

		//去收货地址
		goAddress() {
			uni.navigateTo({
				url: "../address/list"
			})
		},

		//提现
		goWithdrawal() {
			uni.navigateTo({
				url: "/pages/withdrawal/withdrawal"
			})
		},
		//去邀请信息
		goInvInfo() {
			uni.navigateTo({
				url: "myInvinfo/index"
			})
		},


		gogy() {
			uni.navigateTo({
				url: "/pages/aboutUs/aboutUs"
			})
		},

		//返回
		back() {
			uni.navigateBack({})
		},


		modifyAvatarz() {
			const photograph = "拍照";
			const photoalbum = "相册";
			let photoList = [photograph, photoalbum];
			//#ifdef H5
			photoList = [photoalbum];
			//#endif
			uni.showActionSheet({
				itemList: photoList,
				success: res => {
					switch (res.tapIndex) {
						case 0:
							this.gochooseImage("camera");
							break;
						case 1:
							this.gochooseImage("album");
							break;
					}
				},
				fail: function (res) {
				}
			});
		},


		async gochooseImage(sourceType) {
			//敏感权限，需要先判断隐私同意
			const agree = await checkPrivacy();
			if (agree) {
				uni.chooseImage({
					count: 1, //默认9
					sizeType: ["original"], //可以指定是原图还是压缩图，默认二者都有
					sourceType: [sourceType], //从相册选择
					success: (res) => {
						const path = res.tempFilePaths[0];
						uni.navigateTo({
							url: "../tool/crop?path=" + path,
							success: (nav) => {
								// 监听裁剪组件回传的裁剪结果（事件通道）
								if (nav && nav.eventChannel && nav.eventChannel.on) {
									nav.eventChannel.on('cropped', ({ tempFilePath }) => {
										this.onAvatarCropped(tempFilePath);
									});
								}
							}
						});
					}
				});
			}
		},
		// 商城头像：裁剪结果回调 → 走商城 OSS 上传（hd 区域）→ 更新个人头像
		onAvatarCropped(tempFilePath) {
			if (!tempFilePath) return;
			uni.showLoading({ title: '上传中', mask: true });
			uploadFile(tempFilePath, 'hd', 0,
				(allpath, path) => {
					// 先取个人信息（用作 userEdit 的 username），再更新头像
					getRequest(getUserInfo).then((res) => {
						if (res.data && res.data.code === 0) {
							const username = res.data.data.info.nick_name;
							postRequest(userEdit, { username, head_img: path }).then((r) => {
								uni.hideLoading();
								if (r.data && r.data.code === 0) {
									showToast('上传成功');
									this.user_logo = { url: allpath };
								} else {
									uni.showToast({ title: '修改失败', icon: 'none' });
								}
							}).catch(() => {
								uni.hideLoading();
								uni.showToast({ title: '修改失败', icon: 'none' });
							});
						} else {
							uni.hideLoading();
						}
					}).catch(() => {
						uni.hideLoading();
						uni.showToast({ title: '获取信息失败', icon: 'none' });
					});
				},
				() => {
					uni.hideLoading();
					uni.showToast({ title: '上传失败', icon: 'none' });
				}
			);
		},


	}
}
</script>

<style lang="less">

.qr-icon {
	margin: 10rpx 0 10rpx 10rpx;
	padding: 10rpx 20rpx;
	width: 40rpx;
	height: 40rpx;
	background-image: url("@/static/scan/ercode1.png");
	background-size: 40rpx 40rpx;
	background-repeat: no-repeat;
	background-position: center;
}

.code-btn {
	width: 7em;
	height: 56rpx;
	line-height: 56rpx;
	font-size: 26rpx;
	border-radius: 50rpx;
	margin-left: 20rpx;
}

// 绑定手机号弹窗
.bind-mobile-popup {
	width: 620rpx;
	background: #fff;
	border-radius: 24rpx;
	padding: 48rpx 48rpx 40rpx;
	box-sizing: border-box;
	box-shadow: 0 20rpx 60rpx rgba(0, 0, 0, 0.08);

	.bind-mobile-title {
		font-size: 36rpx;
		font-weight: 600;
		color: #1f1f1f;
		text-align: center;
		line-height: 1.2;
	}

	.bind-mobile-desc {
		font-size: 24rpx;
		color: #999;
		text-align: center;
		margin-top: 12rpx;
		margin-bottom: 40rpx;
	}

	.bind-mobile-field {
		display: flex;
		align-items: center;
		height: 88rpx;
		padding: 0 24rpx;
		background: #f5f6f8;
		border-radius: 16rpx;
		margin-bottom: 24rpx;
		box-sizing: border-box;
	}

	.bind-mobile-field-code {
		padding-right: 12rpx;
	}

	.bind-mobile-input {
		flex: 1;
		height: 88rpx;
		font-size: 30rpx;
		color: #1f1f1f;
		background: transparent;
	}

	.bind-mobile-code-btn {
		flex-shrink: 0;
		height: 64rpx;
		line-height: 64rpx;
		padding: 0 24rpx;
		font-size: 26rpx;
		color: @mainColor;
		background: #fff;
		border: 1px solid @mainColor;
		border-radius: 32rpx;
		box-sizing: border-box;
		white-space: nowrap;

		&.is-disabled {
			color: #c0c4cc;
			border-color: #e4e4e7;
		}
	}

	.bind-mobile-actions {
		display: flex;
		justify-content: space-between;
		margin-top: 48rpx;
	}

	.bind-mobile-btn {
		flex: 1;
		height: 84rpx;
		line-height: 84rpx;
		text-align: center;
		font-size: 30rpx;
		border-radius: 42rpx;
		box-sizing: border-box;
	}

	.bind-mobile-btn-cancel {
		margin-right: 20rpx;
		background: #f5f6f8;
		color: #666;
	}

	.bind-mobile-btn-confirm {
		background: @mainColor;
		color: #fff;
		font-weight: 500;
	}
}

.myinfo {
	width: 100%;
	height: 100%;
	box-sizing: border-box;
	overflow-y: auto;

	// 弹窗遮罩需盖住自定义导航栏 nav-bar(fixed，z-index:998)：
	// uni-popup 默认 z-index:99，遮罩会压不住导航栏，这里整体提到 1000
	.uni-popup {
		z-index: 1000 !important;
	}

	.person {
		.serachBox {
			width: 100%;
			background: linear-gradient(to left, #ea3e0f, #fab80b);
			display: flex;
			padding-bottom: 24rpx;
			padding-left: 12rpx;
			padding-right: 12rpx;
			box-sizing: border-box;
			align-items: center;
			justify-content: center;

			.search {
				height: 60rpx;
				width: 520rpx;
				display: flex;
				align-items: center;
				justify-content: center;
				margin: 0 20rpx;
				color: #fff;
			}

			.icon2 {
				width: 60rpx;
				height: 60rpx;
			}
		}

		.my_logo {
			background: #fff;
			box-sizing: border-box;
			padding: 20rpx 0rpx 0rpx 30rpx;
			margin: 30rpx 0;

			.line {
				border-bottom: 1px solid #dfdfdf;
				padding-bottom: 20rpx;
				padding-right: 20rpx;

				.headImgBox {
					width: 80rpx;
					height: 80rpx;
					border-radius: 50%;
					right: 50rpx;
					position: relative;

					.headImg {
						width: 100%;
						height: 100%;
						border-radius: 50%;
						position: absolute;
						left: 0;
						top: 0;
						background-size: cover;
						background-position: 50%;
						background-repeat: no-repeat;
					}

					.rightarrow {
						// width: 12rpx;
						// height: 24rpx;
						margin-left: 30rpx
					}
				}
			}

		}

		.cont {
			.headImgBox {
				width: 12rpx !important;
				height: 24rpx !important;
				border-radius: 50%;
				margin-right: -40rpx !important;

				.rightarrow {
					width: 12rpx;
					height: 24rpx;
					margin-left: 0rpx !important;
				}
			}

			.num {
				color: #a1a1a1;
			}
		}

		.btn {
			font-size: 32rpx;
			color: @whiteColor;
			background: @mainColor;
			border-radius: 50rpx;
			margin-top: 100rpx;
			width: 80%;
		}
	}
}
</style>