<template>
	<view class="cc-page">
		<nav-bar title="更换银行卡" title-color="#000" background="#fff" @click-left="back" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>

		<view class="cc-card">
			<view class="cc-group-title">当前银行卡</view>
			<view class="cc-cur">
				<view class="cc-cur-bank">{{ curBankName }}</view>
				<view class="cc-cur-no">{{ curCardText }}</view>
			</view>
		</view>

		<view class="cc-card">
			<view class="cc-group-title">新银行卡</view>

			<view class="cc-row">
				<view class="cc-label">银行卡号<text class="cc-req">*</text></view>
				<input class="cc-input" :value="bankCard" maxlength="19" placeholder="请输入银行卡号" placeholder-class="cc-ph"
					@input="onCardInput" />
			</view>

			<view class="cc-row">
				<view class="cc-label">开户银行<text class="cc-req">*</text></view>
				<input class="cc-input" v-model="bankName" maxlength="30" placeholder="如：招商银行"
					placeholder-class="cc-ph" />
			</view>

			<view class="cc-row" @click="openRegion">
				<view class="cc-label">开户地区<text class="cc-req">*</text></view>
				<view class="cc-input cc-picker-val" :class="{ 'cc-empty': !area.area_id }">
					{{ area.area_id ? area.prov_name + ' ' + area.area_name : '请选择开户行所在地区' }}
				</view>
				<image class="cc-arrow" src="../../static/course/caret_down.svg" mode=""></image>
			</view>
		</view>

		<view class="cc-notes">
			<view class="cc-note">· 更换后立即生效，原卡不再使用</view>
			<view class="cc-note">· 有提现正在处理时不可更换</view>
			<view class="cc-note">· 每天最多更换 2 次</view>
		</view>

		<view class="cc-foot">
			<view class="cc-btn" :class="{ 'cc-btn-dis': !canSubmit || submitting }" @click="onSubmit">确认更换</view>
		</view>

		<!-- 二次确认 -->
		<popup :show="confirmShow" position="center" :custom="true">
			<view class="cc-confirm">
				<view class="cc-confirm-title">确认更换银行卡？</view>
				<view class="cc-confirm-desc">更换后提现将打入新卡，请确认卡号与开户信息无误。</view>
				<view class="cc-confirm-btns">
					<view class="cc-confirm-cancel" @click="confirmShow = false">取消</view>
					<view class="cc-confirm-ok" @click="onConfirmOk">确认更换</view>
				</view>
			</view>
		</popup>

		<!-- 交易密码键盘 -->
		<popup :show="keyboard.show" position="bottom" :custom="true">
			<number-keyboard @on-model="onModel" @on-cancel="onCancel" @on-confirm="doSubmit" ref="keyboard" />
		</popup>

		<region-picker ref="regionPicker" :prov-id="area.prov_id" :area-id="area.area_id" :prov-name="area.prov_name"
			:area-name="area.area_name" @confirm="onRegionConfirm" />

		<!-- 学习/考试门禁：未解锁时弹不可关闭引导，中止换卡 -->
		<upgrade-block-popup ref="upgradeBlock" type="withdraw" />
	</view>
</template>

<script>
import { getRequestSilent, postRequest } from '@/utils/net'
import { wdAccountStatus, wdChangeCard } from '@/api'
import RegionPicker from '@/components/region-picker/region-picker.vue'
import UpgradeBlockPopup from '@/components/distributor/upgrade-block-popup.vue'

export default {
	name: 'withdrawChangeCard',
	components: { RegionPicker, UpgradeBlockPopup },
	data() {
		return {
			info: null,
			bankCard: '',
			bankName: '',
			area: { prov_id: '', prov_name: '', area_id: '', area_name: '' },
			confirmShow: false,
			keyboard: { show: false, pwd: '' },
			submitting: false
		}
	},
	computed: {
		// 后端状态接口是扁平结构：bank_name / card_mask / audit_status / can_withdraw
		curBankName() {
			return (this.info && this.info.bank_name) || '银行卡';
		},
		curCardText() {
			return (this.info && this.info.card_mask) || '-';
		},
		canSubmit() {
			return !!(this.bankCard && this.bankName && this.area.area_id);
		}
	},
	onLoad() {
		this.fetchStatus();
	},
	methods: {
		back() {
			uni.navigateBack();
		},
		fetchStatus() {
			getRequestSilent(wdAccountStatus, { refresh: 0 }).then(res => {
				if (res && res.data && res.data.code == 0) {
					this.info = res.data.data || {};
					const s = Number(this.info.status);
					const cw = this.info.can_withdraw;
					const canWithdraw = cw === true || cw === '1' || Number(cw) === 1;
					// 未生效不允许换卡，直接返回上一页（无状态页）
					if (s !== 4 || !canWithdraw) {
						uni.showToast({
							title: s === 4 ? '银行卡核对中，请稍后再试' : '收款信息未生效，暂不可更换',
							icon: 'none'
						});
						setTimeout(() => { uni.navigateBack(); }, 600);
					}
				}
			}).catch(() => { });
		},
		onCardInput(e) {
			this.bankCard = String((e && e.detail && e.detail.value) || '').replace(/\D/g, '');
		},
		openRegion() {
			this.$refs.regionPicker.open();
		},
		onRegionConfirm(v) {
			this.area = v;
		},
		validLuhn(card) {
			if (!/^\d{12,19}$/.test(card)) return false;
			let sum = 0;
			let alt = false;
			for (let i = card.length - 1; i >= 0; i--) {
				let n = parseInt(card.charAt(i), 10);
				if (alt) {
					n *= 2;
					if (n > 9) n -= 9;
				}
				sum += n;
				alt = !alt;
			}
			return sum % 10 === 0;
		},
		onSubmit() {
			if (this.submitting) return;
			if (!this.validLuhn(this.bankCard)) {
				uni.showToast({ title: '银行卡号有误，请核对后重试', icon: 'none' });
				return;
			}
			const bankName = this.bankName.trim();
			if (bankName.length < 2 || bankName.length > 30) {
				uni.showToast({ title: '请输入开户银行', icon: 'none' });
				return;
			}
			if (!this.area.prov_id || !this.area.area_id) {
				uni.showToast({ title: '请选择开户地区', icon: 'none' });
				return;
			}
			// 同卡校验交给后端：状态接口只下发掩码（后四位），本地比对会误杀同尾号的其它卡
			// 门禁：学习/考试未通过则弹引导并中止
			this.$refs.upgradeBlock.verify().then(pass => {
				if (!pass) return;
				this.confirmShow = true;
			});
		},
		onConfirmOk() {
			this.confirmShow = false;
			const status = uni.getStorageSync('safe_password_status');
			if (status == 0) {
				uni.navigateTo({ url: '/pages/safe/setPayPwd' });
				return;
			}
			this.keyboard.pwd = '';
			this.keyboard.show = true;
		},
		onModel(val) {
			this.keyboard.pwd = val;
		},
		onCancel() {
			this.closeKeyboard();
		},
		closeKeyboard() {
			this.keyboard.show = false;
			this.keyboard.pwd = '';
			if (this.$refs.keyboard) this.$refs.keyboard.payKeyboredClear();
		},
		doSubmit() {
			if (this.submitting) return;
			if (!this.keyboard.pwd || this.keyboard.pwd.length < 6) {
				uni.showToast({ title: '请输入交易密码', icon: 'none' });
				return;
			}
			this.submitting = true;
			uni.showLoading({ title: '提交中…', mask: true });
			const params = {
				bank_card: this.bankCard,
				bank_name: this.bankName.trim(),
				prov_id: this.area.prov_id,
				area_id: this.area.area_id,
				safe_pwd: this.keyboard.pwd
			};
			postRequest(wdChangeCard, params).then(res => {
				uni.hideLoading();
				this.submitting = false;
				this.closeKeyboard();
				if (res && res.data && res.data.code == 0) {
					// 无状态页：提示后直接返回提现页（如需二次核对，账户区会显示「银行卡核对中」）
					uni.showToast({ title: res.data.msg || '银行卡已更换', icon: 'none' });
					setTimeout(() => { uni.navigateBack(); }, 700);
				} else {
					uni.showToast({ title: (res.data && res.data.msg) || '操作失败，请稍后重试', icon: 'none' });
				}
			}).catch(() => {
				uni.hideLoading();
				this.submitting = false;
				this.closeKeyboard();
				uni.showToast({ title: '网络异常，请稍后重试', icon: 'none' });
			});
		}
	}
}
</script>

<style scoped lang="less">
.cc-page {
	min-height: 100vh;
	background: #f5f5f5;
	padding-bottom: 60rpx;
}

.cc-card {
	background: #fff;
	margin-top: 20rpx;
	padding: 0 30rpx;
}

.cc-group-title {
	padding: 26rpx 0 10rpx;
	font-size: 28rpx;
	font-weight: bold;
	color: #333;
}

.cc-cur {
	padding: 10rpx 0 30rpx;
}

.cc-cur-bank {
	font-size: 32rpx;
	font-weight: bold;
	color: #333;
}

.cc-cur-no {
	padding-top: 10rpx;
	font-size: 28rpx;
	color: #666;
	letter-spacing: 1rpx;
}

.cc-cur-area {
	padding-top: 8rpx;
	font-size: 24rpx;
	color: #999;
}

.cc-row {
	display: flex;
	align-items: center;
	min-height: 96rpx;
	border-bottom: 1rpx solid #f0f0f0;

	&:last-child {
		border-bottom: none;
	}
}

.cc-label {
	width: 190rpx;
	font-size: 28rpx;
	color: #333;
	flex-shrink: 0;
}

.cc-req {
	color: #ff0000;
	padding-left: 4rpx;
}

.cc-input {
	flex: 1;
	font-size: 28rpx;
	color: #333;
	text-align: right;
}

.cc-picker-val {
	color: #333;
}

.cc-empty {
	color: #bbb;
}

.cc-arrow {
	width: 30rpx;
	height: 30rpx;
	margin-left: 10rpx;
}

.cc-ph {
	color: #bbb;
	font-size: 28rpx;
}

.cc-notes {
	padding: 26rpx 30rpx 0;
}

.cc-note {
	font-size: 24rpx;
	color: #999;
	line-height: 1.9;
}

.cc-foot {
	padding: 50rpx 30rpx 0;
}

.cc-btn {
	height: 88rpx;
	line-height: 88rpx;
	text-align: center;
	border-radius: 44rpx;
	font-size: 30rpx;
	color: #fff;
	background: #FF5500;
}

.cc-btn-dis {
	background: #ccc;
}

.cc-confirm {
	width: 560rpx;
	background: #fff;
	border-radius: 20rpx;
	padding: 48rpx 40rpx 0;
	box-sizing: border-box;
}

.cc-confirm-title {
	text-align: center;
	font-size: 32rpx;
	font-weight: bold;
	color: #333;
}

.cc-confirm-desc {
	padding: 24rpx 0 40rpx;
	font-size: 28rpx;
	color: #666;
	line-height: 1.7;
	text-align: center;
}

.cc-confirm-btns {
	display: flex;
	border-top: 1rpx solid #f0f0f0;
}

.cc-confirm-cancel {
	flex: 1;
	height: 96rpx;
	line-height: 96rpx;
	text-align: center;
	font-size: 30rpx;
	color: #666;
	border-right: 1rpx solid #f0f0f0;
}

.cc-confirm-ok {
	flex: 1;
	height: 96rpx;
	line-height: 96rpx;
	text-align: center;
	font-size: 30rpx;
	color: #FF5500;
}
</style>
