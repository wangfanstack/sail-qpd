<template>
	<view class="ab-page">
		<nav-bar title="完善收款信息" title-color="#000" background="#fff" @click-left="back" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>

		<view class="ab-tip">为保障提现资金安全，请填写与银行卡一致的实名信息</view>

		<view class="ab-card">
			<view class="ab-group-title">实名信息</view>

			<view class="ab-row">
				<view class="ab-label">姓名<text class="ab-req">*</text></view>
				<input class="ab-input" v-model="trueName" maxlength="20" placeholder="请输入真实姓名"
					placeholder-class="ab-ph" />
			</view>

			<view class="ab-row">
				<view class="ab-label">身份证号<text class="ab-req">*</text></view>
				<input class="ab-input" :value="certNo" maxlength="18" placeholder="请输入身份证号" placeholder-class="ab-ph"
					@input="onCertInput" />
			</view>

			<view class="ab-row ab-row-block">
				<view class="ab-label">证件有效期<text class="ab-req">*</text></view>
				<view class="ab-term" v-if="!longTerm">
					<picker mode="date" :value="beginDate" start="1950-01-01" :end="today" @change="onBeginChange">
						<view class="ab-date" :class="{ 'ab-date-empty': !beginDate }">{{ beginDate || '开始日期' }}</view>
					</picker>
					<text class="ab-sep">至</text>
					<picker mode="date" :value="endDate" :start="beginDate || today" end="2099-12-31"
						@change="onEndChange">
						<view class="ab-date" :class="{ 'ab-date-empty': !endDate }">{{ endDate || '截止日期' }}</view>
					</picker>
				</view>
				<view class="ab-long" @click="toggleLongTerm">
					<view class="ab-check" :class="{ 'ab-check-on': longTerm }">
						<text v-if="longTerm" class="ab-check-icon">✓</text>
					</view>
					<text class="ab-long-text">长期</text>
				</view>
			</view>

			<view class="ab-row">
				<view class="ab-label">手机号<text class="ab-req">*</text></view>
				<input class="ab-input" v-model="mobile" type="number" maxlength="11" placeholder="请输入手机号"
					placeholder-class="ab-ph" />
			</view>
		</view>

		<view class="ab-card">
			<view class="ab-group-title">收款银行卡</view>

			<view class="ab-row">
				<view class="ab-label">银行卡号<text class="ab-req">*</text></view>
				<input class="ab-input" :value="bankCard" maxlength="27" placeholder="请输入银行卡号" placeholder-class="ab-ph"
					@input="onCardInput" />
			</view>

			<view class="ab-row">
				<view class="ab-label">开户银行<text class="ab-req">*</text></view>
				<input class="ab-input" v-model="bankName" maxlength="30" placeholder="如：招商银行"
					placeholder-class="ab-ph" />
			</view>

			<view class="ab-row" @click="openRegion">
				<view class="ab-label">开户地区<text class="ab-req">*</text></view>
				<view class="ab-input ab-picker-val" :class="{ 'ab-date-empty': !area.area_id }">
					{{ area.area_id ? area.prov_name + ' ' + area.area_name : '请选择开户行所在地区' }}
				</view>
				<image class="ab-arrow" src="../../static/course/caret_down.svg" mode=""></image>
			</view>
		</view>

		<view class="ab-foot">
			<view class="ab-btn" :class="{ 'ab-btn-dis': !canSubmit || submitting }" @click="onSubmit">
				{{ submitting ? '提交中…' : '提 交' }}
			</view>
			<view class="ab-foot-tip">提交后预计 1 个工作日内完成核对</view>
		</view>

		<!-- 交易密码键盘 -->
		<popup :show="keyboard.show" position="bottom" :custom="true">
			<number-keyboard @on-model="onModel" @on-cancel="onCancel" @on-confirm="doSubmit" ref="keyboard" />
		</popup>

		<region-picker ref="regionPicker" :prov-id="area.prov_id" :area-id="area.area_id" :prov-name="area.prov_name"
			:area-name="area.area_name" @confirm="onRegionConfirm" />

		<!-- 学习/考试门禁：未解锁时弹不可关闭引导，中止开户流程 -->
		<upgrade-block-popup ref="upgradeBlock" type="withdraw" />
	</view>
</template>

<script>
import { postRequest } from '@/utils/net'
import { wdAccountBind, wdAccountRetry } from '@/api'
import RegionPicker from '@/components/region-picker/region-picker.vue'
import UpgradeBlockPopup from '@/components/distributor/upgrade-block-popup.vue'

export default {
	name: 'withdrawAccountBind',
	components: { RegionPicker, UpgradeBlockPopup },
	data() {
		const now = new Date()
		const pad = n => (n < 10 ? '0' + n : '' + n)
		return {
			retryMode: false,
			trueName: '',
			certNo: '',
			longTerm: false,
			beginDate: '',
			endDate: '',
			mobile: '',
			bankCard: '',
			bankName: '',
			area: { prov_id: '', prov_name: '', area_id: '', area_name: '' },
			keyboard: { show: false, pwd: '' },
			submitting: false,
			today: now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate())
		}
	},
	computed: {
		canSubmit() {
			// 开始日无条件必填（后端 validate 不区分是否长期有效）
			return !!(this.trueName && this.certNo && this.mobile && this.bankCard && this.bankName &&
				this.area.area_id && (this.beginDate || this.longTerm) && (this.longTerm || this.endDate))
		}
	},
	onLoad(e) {
		// retry=1：上一轮资料未通过，重新提交（不重新开户）
		this.retryMode = String((e && e.retry) || '') === '1'
		this.mobile = uni.getStorageSync('mobile') || ''
	},
	onUnload() {
		// 敏感信息不留在内存
		this.certNo = ''
		this.bankCard = ''
	},
	methods: {
		back() {
			uni.navigateBack()
		},
		// 身份证只允许数字与 X
		onCertInput(e) {
			const v = String((e && e.detail && e.detail.value) || '').replace(/[^\dXx]/g, '');
			this.certNo = v.toUpperCase();
		},
		// 卡号只允许数字
		onCardInput(e) {
			const v = String((e && e.detail && e.detail.value) || '').replace(/\D/g, '');
			this.bankCard = v;
		},
		onBeginChange(e) {
			this.beginDate = e.detail.value;
			if (this.endDate && this.endDate < this.beginDate) this.endDate = '';
		},
		onEndChange(e) {
			this.endDate = e.detail.value;
		},
		toggleLongTerm() {
			this.longTerm = !this.longTerm;
			if (this.longTerm) this.endDate = '';
		},
		openRegion() {
			this.$refs.regionPicker.open();
		},
		onRegionConfirm(v) {
			this.area = v;
		},

		// —— 校验 ——
		validName(name) {
			return /^[\u4e00-\u9fa5·]{2,20}$/.test(name);
		},
		validIdCard(id) {
			if (!/^\d{17}[\dX]$/.test(id)) return false;
			const weight = [7, 9, 10, 5, 8, 4, 2, 1, 6, 3, 7, 9, 10, 5, 8, 4, 2];
			const codes = ['1', '0', 'X', '9', '8', '7', '6', '5', '4', '3', '2'];
			let sum = 0;
			for (let i = 0; i < 17; i++) sum += parseInt(id.charAt(i), 10) * weight[i];
			if (codes[sum % 11] !== id.charAt(17)) return false;
			const y = parseInt(id.substr(6, 4), 10);
			const m = parseInt(id.substr(10, 2), 10);
			const d = parseInt(id.substr(12, 2), 10);
			const birth = new Date(y, m - 1, d);
			if (isNaN(birth.getTime())) return false;
			const now = new Date();
			let age = now.getFullYear() - birth.getFullYear();
			const md = (now.getMonth() + 1 - m) * 100 + (now.getDate() - d);
			if (md < 0) age -= 1;
			return age >= 18 && age <= 120;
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
		validate() {
			const name = this.trueName.trim();
			if (!this.validName(name)) return '请输入正确的姓名';
			if (!this.validIdCard(this.certNo)) return '身份证号格式不正确';
			// 后端 validate() 无条件要求开始日（长期有效也一样）
			if (!this.beginDate) return '请选择证件有效期开始日';
			if (!this.longTerm) {
				if (!this.endDate) return '请选择证件有效期截止日';
				if (this.endDate <= this.today) return '证件已过期，请核对';
			}
			if (!/^1[3-9]\d{9}$/.test(this.mobile)) return '请输入正确的手机号';
			if (!this.validLuhn(this.bankCard)) return '银行卡号有误，请核对后重试';
			const bankName = this.bankName.trim();
			if (bankName.length < 2 || bankName.length > 30) return '请输入开户银行';
			if (!this.area.prov_id || !this.area.area_id) return '请选择开户地区';
			return '';
		},

		onSubmit() {
			if (this.submitting) return;
			const err = this.validate();
			if (err) {
				uni.showToast({ title: err, icon: 'none' });
				return;
			}
			// 门禁：学习/考试未通过则弹引导并中止（与提现页同一份判定）
			this.$refs.upgradeBlock.verify().then(pass => {
				if (!pass) return;
				const status = uni.getStorageSync('safe_password_status');
				if (status == 0) {
					uni.navigateTo({ url: '/pages/safe/setPayPwd' });
					return;
				}
				this.keyboard.pwd = '';
				this.keyboard.show = true;
			});
		},
		onModel(val) {
			this.keyboard.pwd = val;
		},
		onCancel() {
			this.keyboard.show = false;
			this.keyboard.pwd = '';
			if (this.$refs.keyboard) this.$refs.keyboard.payKeyboredClear();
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
				true_name: this.trueName.trim(),
				cert_no: this.certNo,
				cert_validity_type: this.longTerm ? 1 : 0,
				cert_begin_date: (this.beginDate || '').replace(/-/g, ''),
				mobile_no: this.mobile,
				bank_card: this.bankCard,
				bank_name: this.bankName.trim(),
				prov_id: this.area.prov_id,
				area_id: this.area.area_id,
				safe_pwd: this.keyboard.pwd
			};
			if (!this.longTerm) params.cert_end_date = (this.endDate || '').replace(/-/g, '');
			const url = this.retryMode ? wdAccountRetry : wdAccountBind;
			postRequest(url, params).then(res => {
				uni.hideLoading();
				this.submitting = false;
				this.closeKeyboard();
				if (res && res.data && res.data.code == 0) {
					// 无状态页：提示后回提现页，账户区自然变成「资料核对中」
					uni.showToast({ title: res.data.msg || '资料已提交，正在核对', icon: 'none' });
					setTimeout(() => { uni.navigateBack(); }, 700);
				} else {
					uni.showToast({ title: (res && res.data && res.data.msg) || '操作失败，请稍后重试', icon: 'none' });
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
.ab-page {
	min-height: 100vh;
	background: #f5f5f5;
	padding-bottom: 60rpx;
}

.ab-tip {
	padding: 24rpx 30rpx;
	font-size: 24rpx;
	color: #999;
	line-height: 1.6;
}

.ab-card {
	background: #fff;
	padding: 0 30rpx;
	margin-bottom: 20rpx;

	.ab-group-title {
		padding: 26rpx 0 10rpx;
		font-size: 30rpx;
		font-weight: bold;
		color: #333;
	}
}

.ab-row {
	display: flex;
	align-items: center;
	min-height: 96rpx;
	border-bottom: 1rpx solid #f0f0f0;

	&:last-child {
		border-bottom: none;
	}
}

.ab-row-block {
	flex-wrap: wrap;
	padding: 20rpx 0;
}

.ab-label {
	width: 180rpx;
	font-size: 28rpx;
	color: #333;
	flex-shrink: 0;
}

.ab-req {
	color: #ff0000;
	padding-left: 4rpx;
}

.ab-input {
	flex: 1;
	font-size: 28rpx;
	color: #333;
	text-align: right;
}

.ab-picker-val {
	color: #333;
}

.ab-arrow {
	width: 30rpx;
	height: 30rpx;
	margin-left: 10rpx;
}

.ab-ph {
	color: #bbb;
	font-size: 28rpx;
}

.ab-term {
	display: flex;
	align-items: center;
	padding-top: 16rpx;
}

.ab-date {
	padding: 10rpx 10rpx;
	background: #f6f6f6;
	border-radius: 8rpx;
	font-size: 26rpx;
	color: #333;
}

.ab-date-empty {
	color: #bbb;
}

.ab-sep {
	padding: 0 10rpx;
	font-size: 26rpx;
	color: #999;
}

.ab-long {
	display: flex;
	align-items: center;
	padding-top: 18rpx;
	padding-left: 10rpx;
}

.ab-check {
	width: 32rpx;
	height: 32rpx;
	border: 1rpx solid #ccc;
	border-radius: 6rpx;
	margin-right: 12rpx;
	display: flex;
	align-items: center;
	justify-content: center;
}

.ab-check-on {
	background: #FF5500;
	border-color: #FF5500;
}

.ab-check-icon {
	color: #fff;
	font-size: 22rpx;
	line-height: 1;
}

.ab-long-text {
	font-size: 26rpx;
	color: #666;
}

.ab-foot {
	padding: 40rpx 30rpx 0;
}

.ab-btn {
	height: 88rpx;
	line-height: 88rpx;
	text-align: center;
	border-radius: 44rpx;
	font-size: 30rpx;
	color: #fff;
	background: #FF5500;
}

.ab-btn-dis {
	background: #ccc;
}

.ab-foot-tip {
	padding-top: 20rpx;
	text-align: center;
	font-size: 24rpx;
	color: #999;
}
</style>
