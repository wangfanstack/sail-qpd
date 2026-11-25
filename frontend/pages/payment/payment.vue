<template>
	<base-layout title="收银台" class="pay" :showLeft="true" @click-left="back">
		<view class="pay-wrap" @touchstart="onSwipeStart" @touchmove="onSwipeMove" @touchend="onSwipeEnd"
			@touchcancel="onSwipeEnd">
			<view class="tx-ct pay-price-title">支付金额</view>
			<view class="pay-price jt-ct ag-ct"><text class="unit-tx">¥</text>{{ parseFloat(money) }}</view>
			<view class="title">选择支付方式</view>
			<view class="pay-item" v-for="item in zu_pay_list" :key="item.coin_id">
				<view class="coupon-item" @click="selectMain(item)">
					<view class="desc" :class="!item.is_us ? 'ddd' : ''">
						<image class="typeimg" :class="!item.is_us ? 'opc' : ''" :src="item.logo ? item.logo : ''" />
						{{ item.title }}
						<text v-if="item.coin_id < 100">（可用余额：{{ item.balance ? parseFloat(item.balance) : '0'
						}}）</text>
					</view>
					<view class="radio">
						<view class="yes" v-if="pay_coin_zu == item.coin_id"></view>
						<view class="no" v-else></view>
					</view>
				</view>
				<!-- 组合支付：副支付在已选中的主支付下方就地展开 -->
				<view class="combo-panel" v-if="combo_open && pay_coin_zu == item.coin_id">
					<view class="combo-head">
						<text>组合支付</text>
						<text class="combo-money">还需支付 ¥{{ parseFloat(residue) }}</text>
					</view>
					<view class="combo-item" v-for="c in ci_pay_list" :key="c.coin_id" @click="selectCombo(c)">
						<view class="desc" :class="!c.is_us ? 'ddd' : ''">
							<image class="typeimg" :class="!c.is_us ? 'opc' : ''" :src="c.logo ? c.logo : ''" />
							{{ c.title }}
							<text v-if="c.coin_id < 100">（可用余额：{{ c.balance ? parseFloat(c.balance) : '0' }}）</text>
						</view>
						<view class="radio">
							<view class="yes" v-if="pay_coin_fu == c.coin_id"></view>
							<view class="no" v-else></view>
						</view>
					</view>
				</view>
			</view>
			<button class="add-btn" @click="gopay" :style="canSubmit ? '' : 'background:#ccc'">确认支付</button>
			<view style="height: 110rpx"></view>
		</view>
		<popup :show="keyboard.show" position="bottom" :custom="true">
			<number-keyboard @on-model="onModel" @on-cancel="onCancel" @on-confirm="balancePay" ref="keyboard" />
		</popup>
		<!-- 支付结果弹窗：覆盖"拉起中 / 确认中 / 成功 / 未查到 / 失败"五态 -->
		<pay-result-popup ref="payResult" @retry="onResultRetry" @view-order="onResultViewOrder"
			@close="onResultClose" />
	</base-layout>
</template>

<script>
import {
	paysubmit,
	payPayment,
	payStatus,
} from "../../api/";
import { wxpay, alipay, openHuifuCashier } from "../../utils/pay.js"; //微信/支付宝官方 SDK 支付、汇付收银台拉起
import { getRequest, postRequest } from '@/utils/net'

// 支付方式分组（前端唯一映射，已移除杉德/代付）
// coin_id < 100  : 平台账户余额（可独立支付，也可作为组合支付主支付）
// 100 / 101      : 微信官方 / 支付宝官方（线上，可作为组合支付副支付）
// 103 / 104 / 106 / 107 : 线下·对公转账 / 银行卡汇款 / 微信扫码 / 支付宝扫码（仅独立全额支付，需上传凭据）
const isBalance = (id) => Number(id) < 100;                    // 平台账户余额
const isOnline = (id) => Number(id) === 100 || Number(id) === 101; // 线上官方支付
const OFFLINE_PAY_IDS = [103, 104, 106, 107];                  // 线下支付（走 offlinePay 上传凭据）
const isOffline = (id) => OFFLINE_PAY_IDS.includes(Number(id));
const ONLINE_NAME = { 100: '微信', 101: '支付宝' };

export default {
	data() {
		return {
			money: "0.00", //支付金额（以接口 finish 为准）
			residue: 0, //组合支付剩余金额
			combo_open: false, //组合支付副支付面板是否展开（展开在已选中的主支付下方）
			deduction: [], //已支付/已抵扣记录（不展示，仅供 hasPrepaidMain/prepaidAmount 计算本次应付）
			zu_pay_list: [], //主支付方式列表
			ci_pay_list: [], //组合支付副支付方式列表
			payment_type: null,
			pay_coin_zu: '', //主支付方式
			pay_coin_fu: '', //副支付方式
			qrcode: '', //线下扫码收款图
			// iOS 自绘侧滑返回（原生侧滑已由 pages.json 的 popGesture:none 禁用）
			isIOS: false,
			swipeTrack: null,
			keyboard: {
				show: false,
				pwd: ""
			},
			pay: {
				payment_id: "", //订单号（收银台入参 order_sn）
				paycode: '', //线上/线下支付的唯一标识，用于支付结果查询
				channel: '' //本次支付通道：'huifuCashier' 汇付收银台 / '' 其它（按 /pay/submit 返回的 pay_type 动态分发）
			},
			// 礼包分期（尾款限制在线支付方式复用）
			isGiftOrder: false,
			paidStage: 0,
			forbidOnlineIds: [],
			// 支付结果确认
			hasInitiatedPayment: false, //是否已发起支付
			isChecking: false, //是否正在确认支付结果
			checkTimer: null, //确认定时器
			checkCount: 0, //已确认次数
			maxCheckCount: 3, //最大确认次数（收银台通道放宽，见 relaxCheckForCashier）
			checkInterval: 1500, //重试间隔 ms（收银台通道放宽，见 relaxCheckForCashier）
			checkAborted: false, //页面已销毁，停止确认
			// 支付结果弹窗（仅 huifuCashier 通道）
			resultDismissed: false, //用户主动关闭过结果弹窗 → 退回"Toast + 回订单列表"旧行为
			lastPayData: null, //本次调起参数（拉起失败时供「重试」复用）
			jumpTimer: null, //成功弹窗的延时跳转定时器
			h5VisibleHandler: null, //H5 可见性监听（回到收银台时触发结果确认）
		};
	},
	computed: {
		// 主支付腿是否已支付（组合支付主支付已付）
		hasPrepaidMain() {
			return this.deduction.some(d => d.is_pay == 1 || d.is_pay === true);
		},
		// 已支付的主支付金额
		prepaidAmount() {
			const d = this.deduction[0];
			return d ? parseFloat(d.amount) || 0 : 0;
		},
		// 是否可提交：已选主支付，且（无需组合 或 已选副支付）
		canSubmit() {
			return !!this.pay_coin_zu && (!this.combo_open || !!this.pay_coin_fu);
		}
	},
	onLoad(option) {
		if (option.order_sn) {
			this.pay.payment_id = option.order_sn;
		}
		if (option.price) {
			this.money = parseFloat(option.price);
		}
		if (option.area_code) {
			this.payment_type = option.area_code;
		}
		// iOS 侧滑返回（原生侧滑不触发 onBackPress）：
		// 1) pages.json 已配 app-plus.popGesture:none 禁用原生侧滑，这里再运行时兜底一次；
		// 2) 侧滑手势改由页面内自绘边缘手势（onSwipeStart/Move/End）接管，统一回订单列表。
		// #ifdef APP-PLUS
		try {
			this.isIOS = String((uni.getSystemInfoSync() || {}).platform).toLowerCase() === 'ios';
		} catch (e) {
			this.isIOS = false;
		}
		if (this.isIOS && typeof plus !== 'undefined' && plus.webview) {
			try {
				plus.webview.currentWebview().setStyle({
					popGesture: 'none'
				});
			} catch (e) {
				// 兜底失败不影响页面内自绘的边缘手势
			}
		}
		// #endif
		// #ifdef H5
		// H5 去微信支付后返回，不保证触发 onShow（浏览器 Tab 可见性变化），
		// 这里补一个可见性监听，确保回到收银台能弹「正在确认支付结果」并轮询
		this.h5VisibleHandler = () => {
			if (document.visibilityState === 'visible') {
				this.checkPayResultOnReturn();
			}
		};
		document.addEventListener('visibilitychange', this.h5VisibleHandler);
		// #endif
		this.getPayList();
	},
	onShow() {
		// 从外部支付（微信 SDK / 汇付收银台 / H5 收银台）返回时，自动确认支付结果
		this.checkPayResultOnReturn();
	},
	onUnload() {
		this.checkAborted = true; //页面销毁后不再推进支付结果确认
		this.clearCheckTimer();
		this.clearJumpTimer();
		// #ifdef H5
		if (this.h5VisibleHandler) {
			document.removeEventListener('visibilitychange', this.h5VisibleHandler);
			this.h5VisibleHandler = null;
		}
		// #endif
	},
	// 注意：不可声明为 async，否则无法阻止默认返回
	onBackPress() {
		// 结果弹窗打开时：先关弹窗（已支付则直接回订单列表），避免"刚返回就被弹走"
		if (this.isResultOpen()) {
			if (this.$refs.payResult.getStatus() === 'success') {
				this.goOrderList();
			} else {
				this.$refs.payResult.close();
				this.resultDismissed = true;
			}
			return true;
		}
		// 收银台不返回上一页：无论来源（安卓物理键/系统手势、H5 浏览器返回）一律回订单列表
		this.back();
		return true;
	},
	methods: {
		// 平台币传 -1 表示"用账户余额全额支付（上限为剩余应付）"；线上支付传 null 表示"支付剩余全部"
		payAmountOf(coinId) {
			return isBalance(coinId) ? -1 : null;
		},
		canSelect(item) {
			return item.is_us == 1 && !this.forbidOnlineIds.includes(Number(item.coin_id));
		},
		// 被禁原因提示（正常情况下列表已隐藏该项，此处为兜底）
		disabledReason(item) {
			const id = Number(item.coin_id);
			if (this.forbidOnlineIds.includes(id)) {
				const name = ONLINE_NAME[id] || item.title || '';
				return `订金已使用${name}支付，尾款不可重复使用${name}`;
			}
			return '该支付方式暂不可用，请选择其它方式';
		},
		// 获取支付方式列表（含礼包分期状态）
		getPayList() {
			const param = {
				payment_type: this.payment_type, //支付类型 shop=商城、course=课程
				order_sn: this.pay.payment_id,
				params: '',
				payment: '', //支付方式【组合支付试算使用】
				app: 0,
			}
			getRequest(payPayment, param).then(res => {
				if (res.data.code == 0) {
					const data = res.data.data || {};
					// 本次应付金额：礼包=订金/尾款，普通订单=订单实付，以后端 finish 为准
					if (data.finish !== undefined && data.finish !== null) {
						this.money = parseFloat(data.finish) || 0;
					}
					this.zu_pay_list = (data.payment || []).filter(item => item.is_us == 1);

					// 礼包尾款：订金支付记录（deduction 中 is_pay=true）里用过的在线支付方式不可重复使用
					this.isGiftOrder = Number(data.is_gift) === 1;
					this.paidStage = Number(data.paid_stage) || 0;
					this.forbidOnlineIds = (this.isGiftOrder && this.paidStage === 1)
						? (data.deduction || [])
							.filter(item => item.is_pay)
							.map(item => Number(item.coin_id))
							.filter(id => isOnline(id))
						: [];
					if (this.forbidOnlineIds.length) {
						this.zu_pay_list = this.zu_pay_list
							.filter(item => !this.forbidOnlineIds.includes(Number(item.coin_id)));
					}

					// 组合支付主支付已付（礼包尾款除外：其 deduction 为已付订金，不影响本次选方式）
					const deduction = data.deduction || [];
					const mainPrepaid = deduction.length > 0 && deduction[0].is_pay
						&& !(this.isGiftOrder && this.paidStage === 1);
					if (mainPrepaid) {
						this.pay_coin_zu = Number(deduction[0].coin_id);
						this.getComboData(this.pay_coin_zu);
					} else if (!this.pay_coin_zu) {
						// 默认选中列表第一个可用支付方式（已选中的保持不变，避免刷新时重置用户选择）
						const first = this.zu_pay_list.find(item => this.canSelect(item));
						if (first) this.selectMain(first);
					}
				} else if (res.data.code == 8082) {
					//状态8082表示订单已经支付
					uni.showToast({
						title: "支付成功"
					});
					this.successGoUrl();
				} else {
					uni.showToast({
						title: res.data.msg,
						icon: "none"
					});
				}
			});
		},
		// 本次"还需支付"金额
		// 普通订单 / 礼包订金：直接用后端 residue（按本次应付统一扣减已付记录与余额抵扣，口径正确）
		// 礼包尾款：后端 residue 的算法是"尾款 − 已付订金"——PayService::getPayment 以 $finish(尾款) 起算后，
		//          又把已付记录（订金）减了一遍（PayService.php:118）；同时因存在支付记录，
		//          余额抵扣计算（同文件 123-127 行）被整体跳过。结果：residue 可能为负数或数值偏小，
		//          导致前端判定"不需要组合"而面板不展开、金额也不对。
		//          故礼包尾款按"尾款 − 主支付(余额)实际可抵扣法币金额"自算，
		//          口径与提交端 PaymentService::convertPaymentAmount（amount=-1 时取余额全额、上限为剩余应付）一致。
		// 注：提交金额始终由后端按订单/阶段计算，本方法只影响前台展示与线下应付金额展示。
		resolveResidue(data, mainItem) {
			const payAmount = parseFloat(this.money) || 0;
			if (!(this.isGiftOrder && this.paidStage === 1)) {
				return parseFloat(data.residue) || 0;
			}
			const rate = Number(mainItem && mainItem.rate) || 1;
			const balance = Number(mainItem && mainItem.balance) || 0;
			const deducted = Math.min(balance * rate, payAmount);
			return Math.max(Number((payAmount - deducted).toFixed(2)), 0);
		},
		// 组合支付试算（主支付为平台账户余额时调用）
		getComboData(coin_id) {
			const token = uni.getStorageSync("token");
			if (!token || token === "") {
				this.login();
				return;
			}
			const param = {
				accessToken: token,
				payment_type: this.payment_type,
				order_sn: this.pay.payment_id,
				params: '',
				// 三元组 [支付方式, 实际支付金额, 支付金额]，金额传 null 表示该方式全额支付
				payment: [JSON.stringify([coin_id, null, null])],
			}
			getRequest(payPayment, param).then(res => {
				if (res.data.code == 0) {
					const data = res.data.data || {};
					const list = data.payment || [];
					// 本次主支付项：组合副支付必须取"主支付币种自身配置的组合币种"
					// （后端 checkPay 会校验副支付币种是否在主币种的 t_coin_id 内，否则报 8085）
					const mainItem = list.find(item => Number(item.coin_id) === Number(coin_id)) || list[0] || {};
					this.residue = this.resolveResidue(data, mainItem);
					// 副支付按后端返回的组合币种显示（不再限定线上）；礼包尾款仍排除订金已用过的在线方式
					this.ci_pay_list = (mainItem.group || []).filter(item =>
						!this.forbidOnlineIds.includes(Number(item.coin_id)));

					const needCombo = parseFloat(this.residue) > 0;
					// 需要组合且有可用的副支付方式 → 在已选中的主支付下方展开面板
					this.combo_open = needCombo && this.ci_pay_list.length > 0;
					if (needCombo && !this.combo_open && this.forbidOnlineIds.length
						&& this.isGiftOrder && this.paidStage === 1) {
						// 礼包尾款：可用副支付方式被"订金已用在线支付"过滤完，提示换其它方式
						this.pay_coin_zu = '';
						this.pay_coin_fu = '';
						uni.showToast({
							title: '订金已使用的在线支付方式不可重复使用，尾款请更换其它支付方式',
							icon: "none"
						});
					}

					// 已支付记录：组合支付"主支付腿已付"时用于计算本次应付；
					// 礼包尾款时 deduction 是"已付订金"，与本次应付无关，必须排除（否则会用订金金额当本次主支付金额）
					this.deduction = (this.isGiftOrder && this.paidStage === 1)
						? []
						: (data.deduction || []);
				} else {
					uni.showToast({
						title: res.data.msg,
						icon: "none"
					});
				}
			});
		},
		// 选择主支付方式
		selectMain(item) {
			if (!this.canSelect(item)) {
				uni.showToast({
					title: this.disabledReason(item),
					icon: "none"
				});
				return;
			}
			const coinId = Number(item.coin_id);
			// 重复点击已选中的主支付：保持组合面板与副支付选择不变
			if (this.pay_coin_zu === coinId) return;

			this.pay_coin_zu = coinId;
			this.pay_coin_fu = '';
			this.combo_open = false;
			this.qrcode = item.qrcode || '';

			// 仅平台账户余额需要试算组合支付；微信/支付宝/线下均为独立全额支付
			if (isBalance(coinId)) {
				this.getComboData(coinId);
			}
		},
		// 选择组合支付副支付方式
		selectCombo(item) {
			if (!this.canSelect(item)) {
				uni.showToast({
					title: this.disabledReason(item),
					icon: "none"
				});
				return;
			}
			this.pay_coin_fu = Number(item.coin_id);
			// 副支付也可能是线下扫码（106/107）：二维码取该支付方式的收款码
			this.qrcode = item.qrcode || '';
		},
		// 返回：收银台统一回订单列表（不返回提交订单前的页面）
		back() {
			this.clearCheckTimer();
			this.goOrderList();
		},
		// 订单列表：课程订单与商城订单区分（与支付成功后回跳同一份口径）
		goOrderList(delay = 0) {
			const url = this.payment_type == 'course'
				? "/pages/course/order"
				: "/pages/order/order?type=0"; // type=0 为「全部」tab（-1 不是合法下标会导致空白页）
			if (delay > 0) {
				// 延时跳转（成功弹窗停留 1.5s）：保存定时器，避免用户先点「查看订单」后二次 reLaunch
				this.clearJumpTimer();
				this.jumpTimer = setTimeout(() => {
					this.jumpTimer = null;
					uni.reLaunch({ url });
				}, delay);
				return;
			}
			this.clearJumpTimer();
			uni.reLaunch({ url });
		},
		clearJumpTimer() {
			if (this.jumpTimer) {
				clearTimeout(this.jumpTimer);
				this.jumpTimer = null;
			}
		},
		login() {
			uni.navigateTo({
				url: '../login/login'
			})
		},
		//支付成功后跳转（保留 1s 让支付成功提示可见）
		successGoUrl() {
			this.goOrderList(1000);
		},
		// ===== iOS 自绘边缘侧滑返回（原生侧滑已禁用，见 onLoad / pages.json）=====
		// 仅 App-iOS 需要：安卓的系统侧滑等价物理返回键，由 onBackPress 拦截
		onSwipeStart(e) {
			if (!this.isIOS) return;
			if (this.isResultOpen()) return; //结果弹窗打开时不做侧滑返回，避免弹窗未处理完就离开页面
			const t = e.touches && e.touches[0];
			if (!t) return;
			this.swipeTrack = {
				startX: t.clientX,
				startY: t.clientY,
				fromEdge: t.clientX <= 30, // 起手于屏幕左边缘
				pulled: false
			};
		},
		onSwipeMove(e) {
			const track = this.swipeTrack;
			if (!this.isIOS || !track || !track.fromEdge) return;
			const t = e.touches && e.touches[0];
			if (!t) return;
			const dx = t.clientX - track.startX;
			const dy = Math.abs(t.clientY - track.startY);
			// 水平右滑超过阈值且明显以横向为主，才算"侧滑返回"
			if (dx > 60 && dx > dy * 1.5) track.pulled = true;
		},
		onSwipeEnd() {
			if (!this.isIOS) return;
			const track = this.swipeTrack;
			this.swipeTrack = null;
			if (track && track.fromEdge && track.pulled) {
				this.back();
			}
		},
		gopay() {
			if (!this.pay_coin_zu) {
				uni.showToast({
					title: '请选择支付方式',
					icon: "none"
				});
				return
			}
			if (this.combo_open && !this.pay_coin_fu) {
				uni.showToast({
					title: '请选择组合支付方式',
					icon: "none"
				});
				return
			}
			const token = uni.getStorageSync("token");
			if (!token || token === "") {
				this.login();
				return;
			}
			// 兜底：礼包尾款禁止复用订金已用过的在线支付方式
			const payId = Number(this.pay_coin_fu || this.pay_coin_zu);
			if (this.forbidOnlineIds.includes(payId)) {
				uni.showToast({
					title: this.disabledReason({ coin_id: payId }),
					icon: "none"
				});
				return;
			}
			// 线上支付全额，或组合支付主支付已付（只需付副支付）：直接提交，无需交易密码
			if ((!this.pay_coin_fu && Number(this.pay_coin_zu) > 99)
				|| (Number(this.pay_coin_fu) > 99 && this.hasPrepaidMain)) {
				this.balancePay()
			} else {
				let password_status = uni.getStorageSync(
					"safe_password_status"); //safe_password_status  0未设置 1已设置。安全密码
				if (password_status == 0) {
					uni.navigateTo({
						url: "/pages/safe/setPayPwd",
					})
				} else {
					this.keyboard.show = true
				}
			}
		},
		onModel(val) {
			this.keyboard.pwd = val;
		},
		onCancel() {
			this.keyboard.show = false
			if (this.$refs.keyboard) this.$refs.keyboard.payKeyboredClear();
			this.keyboard.pwd = "";
		},
		balancePay() {
			const token = uni.getStorageSync("token");
			if (!token || token === "") {
				this.login();
				return;
			}
			this.resultDismissed = false; //新的一次支付：结果弹窗重新生效
			// 三元组 [支付方式, 实际支付金额, 支付金额]
			// 主支付：平台币传 -1（余额全额，上限剩余应付）；主支付已付时传已付金额；线上传 null（支付剩余全部）
			const zuAmount = this.hasPrepaidMain ? this.prepaidAmount : this.payAmountOf(this.pay_coin_zu);
			let param = {
				accessToken: token,
				order_sn: this.pay.payment_id,
				payment: [JSON.stringify([Number(this.pay_coin_zu), null, zuAmount])],
				safe_pwd: this.keyboard.pwd,
				frontUrl: '',
				payment_type: this.payment_type,
			}
			//如果是组合支付
			if (this.pay_coin_fu) {
				param.payment[1] = JSON.stringify([Number(this.pay_coin_fu), null, this.payAmountOf(this.pay_coin_fu)])
			}
			postRequest(paysubmit, param, true).then(res => {
				if (res.data.code == 0 || res.data.code == 1) {
					uni.hideLoading();
					const payData = res.data.data || {};
					this.pay.paycode = payData.paycode || '';
					const payId = Number(this.pay_coin_fu || this.pay_coin_zu);
					if (isOnline(payId)) {
						// 仅线上支付需要"返回后自动确认结果"：设置已发起标志
						// （线下支付是上传凭据流程，无需轮询；余额支付已即时成功）
						this.hasInitiatedPayment = true;
						// 支付通道由后端决定（后台 pay_wechat_channel：huifu 原生 ⇄ huifuCashier 收银台），
						// 前端只看 pay_type：'huifuCashier' → 拉起汇付微信小程序收银台；其它 → 原有 SDK/跳转逻辑
						this.pay.channel = payData.pay_type || '';
						if (this.pay.channel === 'huifuCashier') {
							// 汇付收银台通道：APP / H5 都用「支付结果弹窗」承载反馈
							// 支付结果由 queryPayStatus(paycode) 确认
							const schemeCode = (payData.pay_data && payData.pay_data.scheme_code) || payData.pay_url || '';
							this.relaxCheckForCashier();
							this.lastPayData = payData;
							this.closeKeyboard();
							// #ifdef H5
							// H5：直接打开 scheme_code（微信 URL Scheme）；回来后由 visibilitychange → checkPayResultOnReturn 弹「确认中」
							if (schemeCode) {
								window.location.href = schemeCode;
							} else {
								this.hasInitiatedPayment = false;
								this.showResult('failed', '支付链接缺失');
							}
							// #endif
							// #ifndef H5
							// APP：拉起中先给反馈（H5 是整页跳转，弹了也看不到）
							this.showResult('launching');
							// APP：plus.runtime.openURL(scheme_code)，失败由 plus.share（微信 OpenSDK）兜底
							openHuifuCashier(payData, {
								// onLaunch 无需处理：弹窗已显示"请在微信内完成支付"
								onError: (reason) => {
									this.hasInitiatedPayment = false;
									// 联调期把具体原因带到弹窗，便于现场定位
									console.error('汇付收银台拉起失败：', reason);
									this.showResult('failed', reason);
								}
							});
							// #endif
						} else {
							// #ifdef H5
							const h5Url = payData.url || payData.pay_url || payData.h5_url;
							if (h5Url) {
								window.location.href = h5Url;
							} else {
								uni.showToast({ title: '支付链接缺失', icon: 'none' });
							}
							// #endif
							// #ifndef H5
							if (payId == 100) {
								// 微信官方(100) / 汇付聚合(huifu) 原生调起：SDK 参数由后端签好，直接透传
								wxpay(
									payData,
									() => {
										// 微信支付成功，确认支付结果
										this.queryPayStatus(this.pay.paycode);
									},
									(err) => {
										this.hasInitiatedPayment = false; //用户在 SDK 内取消/失败：不再触发结果确认弹窗
										uni.showToast({ title: '微信支付取消或失败', icon: 'none' });
										console.error('微信支付失败', err);
									}
								);
							} else {
								alipay(
									payData,
									() => {
										// 支付宝支付成功，确认支付结果
										this.queryPayStatus(this.pay.paycode);
									},
									(err) => {
										this.hasInitiatedPayment = false; //用户在 SDK 内取消/失败：不再触发结果确认弹窗
										uni.showToast({ title: '支付宝支付取消或失败', icon: 'none' });
										console.error('支付宝支付失败', err);
									}
								);
							}
							// #endif
						}
					} else if (isOffline(payId)) { // 线下支付（103 对公转账 / 104 银行卡汇款 / 106 微信扫码 / 107 支付宝扫码）
						// 线下为组合支付的副支付腿时，线下应付金额为"还需支付"；独立线下支付则为订单本次应付
						const offlineAmount = this.pay_coin_fu ? this.residue : this.money;
						uni.navigateTo({
							url: "/pages/payment/offlinePay?amount=" + offlineAmount + '&order_sn=' +
								this.pay.payment_id + '&payment_type=' + this.payment_type + '&qrcode=' + this.qrcode +
								'&pay_coin_id=' + payId + '&payinfo=' + JSON.stringify(payData)
						})
					} else {
						// 平台账户余额支付成功
						uni.showToast({
							title: "支付成功"
						});
						this.successGoUrl();
						return
					}
				} else if (res.data.code == 8082) {
					// 订单已支付：按成功处理（后端错误码表：订单已完成支付）
					uni.showToast({ title: '该订单已支付', icon: 'none' });
					this.successGoUrl();
				} else if (res.data.code == 8090) {
					// 客户端金额与服务端不一致：重新拉取金额，让用户重新确认
					uni.showToast({ title: '金额已变化，请重新支付', icon: 'none' });
					this.getPayList();
				} else {
					uni.showToast({
						title: res.data.msg,
						icon: "none"
					});
				}
				this.keyboard.show = false
				if (this.$refs.keyboard) this.$refs.keyboard.payKeyboredClear();
				this.keyboard.pwd = "";
			});
		},
		// 确认支付结果：/pay/status 以 paycode 查询，最多查 maxCheckCount 次
		// reset=true 为本次支付流程的首次确认；重试时传 false
		queryPayStatus(paycode, reset = true) {
			if (!paycode) return;
			if (reset) {
				if (this.isChecking) return; // 已在确认中，避免重复发起
				this.isChecking = true;
				this.checkCount = 0;
				this.checkAborted = false;
			}
			if (this.checkAborted) return;
			// 单次查询 3 秒超时，避免请求悬挂导致无法重试
			const timeoutPromise = new Promise((_, reject) => {
				setTimeout(() => {
					reject(new Error('查询超时'));
				}, 3000);
			});
			Promise.race([
				getRequest(payStatus, { paycode }),
				timeoutPromise
			]).then(res => {
				this.checkCount++;
				if (res.data.code == 0 && res.data.data && res.data.data.overall_status === 'paid') {
					this.isChecking = false;
					this.hasInitiatedPayment = false;
					if (this.isCashierChannel() && !this.resultDismissed) {
						// 汇付收银台通道：结果弹窗「支付成功」（1.5s 后自动回订单列表，也可点「查看订单」）
						this.closeKeyboard();
						this.showResult('success');
						this.goOrderList(1500);
					} else {
						// 其它通道：保持原有 Toast + 回订单列表
						uni.showToast({ title: '支付成功', icon: 'success' });
						this.successGoUrl();
					}
					return;
				}
				this.retryPayStatus(paycode);
			}).catch(() => {
				this.checkCount++;
				this.retryPayStatus(paycode);
			});
		},
		// 汇付收银台通道：需用户在微信内操作（选方式→输密码），耗时明显长于原生支付，放宽确认节奏
		relaxCheckForCashier() {
			this.maxCheckCount = 6;
			this.checkInterval = 2000;
		},
		// 支付结果未确认：按 checkInterval 重试，超过最大次数则提示后回订单列表
		retryPayStatus(paycode) {
			if (this.checkAborted) return;
			if (this.checkCount < this.maxCheckCount) {
				this.checkTimer = setTimeout(() => {
					this.queryPayStatus(paycode, false);
				}, this.checkInterval);
				return;
			}
			this.isChecking = false;
			this.hasInitiatedPayment = false;
			if (this.isCashierChannel() && !this.resultDismissed) {
				// 汇付收银台通道：结果弹窗「暂未查到」（不自动跳转，用户可选「重新查询」或「查看订单」）
				this.showResult('pending');
				return;
			}
			// 其它通道：保持原有 Toast + 回订单列表
			uni.showToast({
				title: '支付结果确认中，请稍后在订单列表查看',
				icon: 'none'
			});
			this.successGoUrl();
		},
		clearCheckTimer() {
			if (this.checkTimer) {
				clearTimeout(this.checkTimer);
				this.checkTimer = null;
			}
			this.isChecking = false;
		},
		// ===== 支付结果弹窗（仅汇付收银台通道 pay_type === 'huifuCashier'，APP / H5 均生效）=====
		isCashierChannel() {
			return this.pay.channel === 'huifuCashier';
		},
		// 从外部支付返回：确认结果（onShow 与 H5 可见性监听共用）
		checkPayResultOnReturn() {
			if (!this.hasInitiatedPayment || this.isChecking) return;
			if (this.isCashierChannel()) {
				this.closeKeyboard(); //先收掉支付密码键盘，避免与结果弹窗同时出现
				this.showResult('confirming');
			}
			this.queryPayStatus(this.pay.paycode);
		},
		// 统一入口：'launching' 拉起中 / 'confirming' 确认中 / 'success' 成功 / 'pending' 未查到 / 'failed' 拉起失败
		showResult(status, reason) {
			const pop = this.$refs.payResult;
			if (!pop || this.resultDismissed || !this.isCashierChannel()) return;
			if (status === 'launching') pop.showLaunching();
			else if (status === 'confirming') pop.showConfirming();
			else if (status === 'success') pop.showSuccess(this.money);
			else if (status === 'pending') pop.showPending(this.money);
			else if (status === 'failed') pop.showFailed(reason);
		},
		isResultOpen() {
			return !!(this.$refs.payResult && this.$refs.payResult.isOpen());
		},
		// 弹窗「重新查询」/「重试」
		onResultRetry() {
			const pop = this.$refs.payResult;
			const status = pop ? pop.getStatus() : '';
			if (status === 'failed') {
				// #ifdef H5
				// H5：调起参数只能整页跳转、不可复用 → 关弹窗，让用户重新点「确认支付」拿新的 scheme
				pop.close();
				this.pay.channel = '';
				uni.showToast({ title: '请重新发起支付', icon: 'none' });
				return;
				// #endif
				// #ifndef H5
				// APP：用本次调起参数重新拉起（不重新提交订单，避免生成新的预下单）
				if (!this.lastPayData) {
					pop.close();
					return;
				}
				this.hasInitiatedPayment = true;
				this.showResult('launching');
				openHuifuCashier(this.lastPayData, {
					onError: (reason) => {
						this.hasInitiatedPayment = false;
						this.showResult('failed', reason);
					}
				});
				return;
				// #endif
			}
			// pending → 再跑一轮结果确认（6 次 / 2s）
			this.hasInitiatedPayment = true;
			this.showResult('confirming');
			this.queryPayStatus(this.pay.paycode);
		},
		onResultViewOrder() {
			this.$refs.payResult.close();
			this.goOrderList();
		},
		// 用户主动关闭弹窗（点遮罩 / 取消）→ 此后退回"Toast + 回订单列表"旧行为，轮询继续
		onResultClose() {
			this.resultDismissed = true;
		},
		closeKeyboard() {
			this.keyboard.show = false;
			if (this.$refs.keyboard) this.$refs.keyboard.payKeyboredClear();
			this.keyboard.pwd = '';
		}
	}
};
</script>

<style lang="less">
.ddd {
	color: #ddd !important;
}

.opc {
	opacity: 0.3
}

.pay-price-title {
	width: 100%;
	padding-top: 70rpx;
}

.pay-price {
	margin-bottom: 70rpx;
	color: #FD4A4C;
	font-size: 60rpx;
	line-height: 1.8;
	font-weight: bolder;
	transform: scale(1.1);

	.unit-tx {
		margin-right: 6rpx;
		font-size: 30rpx;
	}
}

.pay-cel {
	padding: 10rpx 0;
	width: 90%;
	margin: 0 auto;
	align-items: center;

	.left {
		image {
			width: 30rpx;
			height: 30rpx;
			position: relative;
			top: 5rpx;
			padding: 0 10rpx;
		}
	}

	.right {
		.right-a {
			// background-color: #eee;
			padding: 8rpx 10rpx;
			text-align: right;

			input {
				font-size: 35rpx;
			}
		}
	}
}

.pay-wrap {
	background-color: #fff !important;
	width: 100%;
	height: 100%;
	overflow: hidden;

	.title {
		font-size: 30rpx;
		width: 90%;
		margin: 0 auto;


		padding: 20rpx 0;
	}

	.pay-item {
		width: 90%;
		margin: 0 auto;

		// 主支付条目：外层已限定宽度，此处占满
		.coupon-item {
			width: 100%;
			margin: 0;
		}

		// 组合支付面板：展开在已选中的主支付下方（缩进 + 浅底 + 左侧红条）
		.combo-panel {
			padding: 6rpx 24rpx 4rpx;
			margin: 0 0 12rpx;
			background: #FAFAFA;
			border-radius: 12rpx;
			border-left: 4rpx solid #FC371F;
			box-sizing: border-box;

			.combo-head {
				display: flex;
				align-items: center;
				justify-content: space-between;
				padding: 14rpx 0;
				border-bottom: 1rpx dashed #eee;
				font-size: 24rpx;
				color: #999;

				.combo-money {
					font-size: 26rpx;
					font-weight: bold;
					color: #FA381F;
				}
			}

			.combo-item {
				display: flex;
				align-items: center;
				justify-content: space-between;
				padding: 16rpx 0;
				border-bottom: 1rpx solid #f5f5f5;

				&:last-child {
					border-bottom: none;
				}

				.desc {
					display: flex;
					align-items: center;
					font-size: 26rpx;

					.typeimg {
						width: 44rpx;
						height: 44rpx;
						min-width: 44rpx;
						margin-right: 16rpx;
					}
				}

				.radio {
					margin-left: 20rpx;

					.no {
						width: 18px;
						height: 18px;
						border-radius: 50%;
						border: 2px solid #e2e2e2;
					}

					.yes {
						width: 18px;
						height: 18px;
						border-radius: 50%;
						background: #FC371F;
						position: relative;
					}

					.yes:after {
						content: "";
						position: absolute;
						top: 5px;
						left: 4px;
						width: 8px;
						height: 4px;
						display: inline-block;
						border-color: #fff;
						border-style: solid;
						border-width: 0 0 2px 2px;
						transform: rotate(-43deg);
					}
				}
			}
		}
	}

	.coupon-item {
		display: flex;
		justify-content: space-between;
		align-items: center;
		width: 90%;
		padding: 22rpx 0;
		margin: 0 auto;
		background: #fff;
		//border-bottom: 1px solid #f2f2f2;

		.desc {
			font-size: 28rpx;
			display: flex;
			align-items: center;

			text {
				font-size: 25rpx;

			}

			.typeimg {
				width: 54rpx;
				height: 54rpx;
				margin-right: 16rpx;
				min-width: 54rpx;
			}

			.ruleimg {
				width: 30rpx;
				height: 30rpx;

				padding: 0 20rpx 0 0;
			}

			.dj {
				color: #666;
				margin-left: 58rpx;
				display: inline-block;
				font-size: 12px;
				word-break: break-all;
				transform: scale(0.9);
			}
		}

		.radio {
			margin-left: 20rpx;

			.no {
				width: 20px;
				height: 20px;
				border-radius: 50%;
				border: 2px solid #e2e2e2;
			}

			.yes {
				width: 20px;
				height: 20px;
				border-radius: 50%;
				text-align: center;
				line-height: 15px;
				background: #FC371F;
				position: relative;
			}

			.yes:after {
				content: "";
				position: absolute;
				top: 6px;
				left: 5px;
				width: 8px;
				height: 4px;
				display: inline-block;
				border-color: #fff;
				border-style: solid;
				border-width: 0 0 2px 2px;
				transform: rotate(-43deg);
			}
		}
	}

	.add-btn {
		position: fixed;
		left: 0;
		right: 0;
		bottom: 30rpx;
		z-index: 95;
		display: flex;
		align-items: center;
		justify-content: center;

		margin: 40rpx auto 0;
		width: 568rpx;
		height: 80rpx;
		line-height: 80rpx;
		font-size: 30rpx;
		color: #fff;
		text-align: center;
		border-radius: 50rpx;
		background-image: linear-gradient(to right, #FF5500, #FF5500);
	}
}
</style>