<template>
	<view title="提现">
		<nav-bar :fixed="true" :title="(coin_name || '') + '提现'" background="#fff" title-color="#333" @click-left="$back">
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
			<template v-slot:right>
				<text style="color: #000;" @tap="gopatch('list?coin_type=' + coin_type)">提现记录</text>
			</template>
		</nav-bar>
		<view class="tixian">

			<view class="top-cell">
				<view class="title-text">
					提现方式
				</view>
				<view class="pay-list">
					<view class="pay-cell" v-for="(payitem, payind) in pay_type_list" :key="payind"
						:class="payitem.id == pindex ? 'pay-sel-cell' : ''" @click="selectType(payitem.id)">
						<view class="payimg cover-img" :style="{ 'background-image': 'url(' + getpayimg(payitem.id) + ')' }">

						</view>
						<view class="payname u-p-t-10" :class="payitem.id == pindex ? 'pay-sel-payname' : ''">
							{{ payitem.name }}
						</view>
					</view>
				</view>
			</view>

			<view class="top-cell">
				<view class="title-text">
					账户选择
				</view>
				<view class="pay-select" @click="go()">
					<view class="left">
						<view class="imgbox">
							<image :src="getpayimg(pindex)" mode=""></image>
						</view>
						<!-- 银行卡(快速到账)：由收款信息状态驱动，四种形态 -->
						<view class="info" v-if="isQuick && acctMode !== 'legacy'">
							<view class="info-a">{{ acctTitle }}</view>
							<view class="info-b">{{ acctDesc }}</view>
						</view>
						<!-- 其它方式：沿用现状 -->
						<view class="info" v-else-if="!showTip && items[payIndex]">
							<view class="info-a">
								{{ items[payIndex].pay_type_name }}
							</view>
							<view class="info-b" v-if="isCardType(items[payIndex].pay_type)">
								{{ items[payIndex].pay_card }}({{ items[payIndex].pay_bank }})
							</view>
							<view class="info-b" v-else>
								{{ items[payIndex].pay_card }}
							</view>
						</view>
						<view class="goadd" v-else>
							请添加提现账户
						</view>
					</view>
					<!-- 核对中不可点：不显示箭头，避免"看起来能进" -->
					<view class="right" v-if="!isQuick || acctMode === 'legacy' || acctClickable">
						<image src="../../static/my/back.png" mode=""></image>
					</view>
				</view>
			</view>
			<view class="top-cell">
				<view class="title-text">
					提现数量
				</view>
				<input class="w-input flex-1" type="number" v-model="amount" placeholder="请输入提现金额" @input="flnum" />
				<view class="sp-bw ag-ct cell" v-if="fee > 0">
					<view class="left">
						手续费
					</view>
					<view class="right">
						￥ {{ fee }}
					</view>
				</view>
				<view class="sp-bw ag-ct cell" v-if="get > 0">
					<view class="left">
						预计获得
					</view>
					<view class="right">
						<text>￥</text>{{ get }}
					</view>
				</view>
				<view class="sp-bw ag-ct cell" v-if="isQuick && get > 0">
					<view class="left">
						到账时间
					</view>
					<view class="right">
						<text class="gray-tip">预计 1 个工作日内</text>
					</view>
				</view>
			</view>
			<view class="u-p-30 u-price-color">
				可用余额： {{ parseFloat(balance) }}
			</view>
			<view class="w-btn tx-ct" :class="btnDisabled ? 'disBtn' : 'defaultBtn'" @click="doWith">
				立即提现
			</view>
			<view class="smBox">
				<view class="sm" style="color: #000;">提现说明：</view>
				<template>
					<view class="sm" v-if="info.with_min > 0 || info.with_max > 0 || info.with_fee > 0 || info.with_fee_min > 0">
						1.
						<text v-if="info.with_min > 0">最低 {{ parseFloat(info.with_min) }} 起提，</text>
						<text v-if="info.with_max > 0">单笔最高可提 {{ parseFloat(info.with_max) }}，</text>
						<text v-if="info.with_fee > 0">手续费为 {{ parseFloat(info.with_fee * 100) }}%，</text>
						<text v-if="info.with_fee_min > 0">单笔提现最低手续费为 {{ parseFloat(info.with_fee_min) }}；</text>
					</view>
					<view v-if="info.msg" class="sm">2.{{ info.msg }}；</view>
				</template>
			</view>

			<!--输入安全密码弹窗-->
			<popup :show="keyboard.show" position="bottom" :custom="true">
				<number-keyboard @on-model="onModel" @on-cancel="onCancel" @on-confirm="dowith" ref="keyboard" />
			</popup>
			<gg-popup ref="task" type="bottom" :maskClick="true">

				<view class="popup-box">
					<view class="txt">
						请选择提现账户
						<!-- 快速到账：单卡约束，弹层内不提供「添加」 -->
						<text v-if="!isQuick" @click="goadd()">添加</text>
					</view>
					<view class="center_b">
						<scroll-view :scroll-y="true" class="uni-center center-box">
							<view v-for="(item, index) in items" :key="index" class="uni-list-item center_b-item "
								@click="doSelect(item, index)" :style="{ 'color': payIndex == index ? '#7F170F' : '#333', }">
								{{ item.pay_card }}{{ item.pay_type == 3 ? '（' + item.pay_bank + '）' : '' }}
							</view>
						</scroll-view>
					</view>
					<view class="bottom-gap"></view>
				</view>

			</gg-popup>

			<!--升级中（0元已签 + 已购礼包未转正）资金操作引导弹窗：不可关闭，只能去学习/去考试（详见 doc/0元分销员接口文档.md §3.11）-->
			<upgrade-block-popup ref="upgradeBlock" type="withdraw" />
		</view>
	</view>
</template>

<script>
import {
	accountConfig,
	withAdd,
	userBankList,
	finAccount,
	userBankType,
	wdAccountAudit
	} from "../../api";
import permision from "../../components/wa-permission/permission";
import ggPopup from "@/components/u-popup/uni-popup.vue";
// 升级中/学习考试门禁弹窗（提现）
import UpgradeBlockPopup from '@/components/distributor/upgrade-block-popup.vue'
import { withdrawToken } from '@/utils/uuid'
import { getRequest, getRequestSilent, postRequest } from '@/utils/net'
import { decimals, getEventValue } from '@/utils/restrictor'
export default {
	name: "index",
	components: {
		ggPopup,
		UpgradeBlockPopup
	},
	data() {
		return {
			coin_type: '',
			coin_name: '',
			showTip: false, //是否显示去添加提现方式
			is_with: 1, // 是否可提现 1可提
			withMsg: '', // 提现提示
			amount: null, //提现数量
			pindex: null, //
			fee: 0, // 手续费
			get: 0, //预计获得
			balance: 0, //余额
			items: [{
				pay_type: '',
				pay_type_name: '',
				pay_card: ''
			}], //
			info: {
				balance: '0.00',
				refund: '0.00'
			}, // 提现页面信息
			keyboard: {
				show: undefined,
				pwd: ""
			}, // 密码键盘
			payIndex: 0,
			array: [],
			type: "", //0银行卡1微信2支付宝
			name: "", //姓名
			acount: "", //账号
			bankName: "", //银行名称
			skcode: "", //收款码
			title: "", //标题
			checked: 0, //默认
			pay_type_list: [],
			pay_array: [],
			account: null, // 收款信息状态（/withdraw/account/status）
			clientToken: withdrawToken(), // 防重复提交（同一笔复用，成功后重置）
			submitting: false, // 提交锁：键盘连点只生效一次
		}
	},
	onLoad(e) {
		// this.coin_type = e.coin_id;

	},
	onShow() {
		this.getpayindex();
		this.getFinAccount()
		// 升级中（0元已签 + 已购礼包未转正）：弹「去学习/去考试」引导（不可关闭）
		// 首次进入由组件 mounted 校验；这里负责从学习/考试页返回后的复检（未完成则再次弹出）
		if (this.$refs.upgradeBlock) this.$refs.upgradeBlock.check();
	},
	onHide() {
		this.$refs.task.close();
	},
	computed: {
		// 当前是否为「银行卡(快速到账)」
		isQuick() {
			return Number(this.pindex) === 6;
		},
		/**
		 * 收款信息形态（仅「银行卡(快速到账)」使用；字段来自后端扁平结构）
		 * empty 未完善 / checking 资料核对中 / cardchecking 银行卡核对中 /
		 * ready 已生效 / rejected 未通过 / legacy 旧逻辑（接口不可用）
		 */
		acctMode() {
			if (!this.isQuick) return 'legacy';
			const a = this.account;
			if (!a || a.status === undefined || a.status === null || a.status === '') return 'legacy';
			const s = Number(a.status);
			if (s === 0) return 'empty';
			if (s === 5) return 'rejected';
			if (s === 4) return this.canWithdrawNow(a) ? 'ready' : 'cardchecking';
			return 'checking'; // 1/2 资料提交中、3 资料核对中
		},
		acctTitle() {
			const a = this.account || {};
			if (this.acctMode === 'ready') return a.bank_name || '收款银行卡';
			if (this.acctMode === 'checking') return '资料核对中';
			if (this.acctMode === 'cardchecking') return '银行卡核对中';
			if (this.acctMode === 'rejected') return '资料未通过';
			if (this.acctMode === 'empty') return '完善收款信息';
			return '请添加提现账户';
		},
		acctDesc() {
			const a = this.account || {};
			if (this.acctMode === 'ready') return a.card_mask || '';
			if (this.acctMode === 'checking' || this.acctMode === 'cardchecking') return '预计 1 个工作日内完成';
			if (this.acctMode === 'rejected') return a.reject_reason || '资料未通过，请核对后重新提交';
			if (this.acctMode === 'empty') return '填写后即可快速到账';
			return '';
		},
		// 账户区是否可点击：核对中（资料/银行卡）不可点，只提示
		acctClickable() {
			return ['empty', 'ready', 'rejected'].indexOf(this.acctMode) > -1;
		},
		// 提现按钮置灰：快速到账且尚未生效（点击仍给提示，不静默）
		btnDisabled() {
			return this.isQuick && ['empty', 'checking', 'cardchecking', 'rejected'].indexOf(this.acctMode) > -1;
		},
	},
	methods: {
		selectType(index) {
			if (this.pindex == index) return;
			this.pindex = index
			// 切换提现方式必须清空金额/手续费，避免上一方式的金额被跨方式提交
			this.amount = ''
			this.fee = 0
			this.get = 0
			this.getWay()
		},
		// 银行卡类方式（3 普通银行卡 / 6 快速到账）展示口径一致
		isCardType(type) {
			return [3, 6].indexOf(Number(type)) > -1
		},
		// 进入页面拉一次收款信息状态（refresh=1 让后端顺带查一次审核，后端 10s 限流；全站无轮询）
		getAccountStatus() {
			getRequestSilent(wdAccountAudit, { refresh: 1 }).then(res => {
				if (res && res.data && res.data.code == 0) {
					this.account = res.data.data || null
				}
			}).catch(() => { })
		},
		// 后端 can_withdraw 是 bool，兼容 0/1 与字符串
		canWithdrawNow(a) {
			const cw = (a || {}).can_withdraw;
			return cw === true || cw === '1' || Number(cw) === 1;
		},
		openpaylist() {
			this.$refs.task.open();
		},
		doSelect(item, index) {
			this.payIndex = index
			this.bank_id = item.id
			this.$refs.task.close();
		},
		switchChange(e) {
			if (getEventValue(e)) return this.checked = 1;
			this.checked = 0
		},
		//取整
		flnum(e) {
			// 事件对象里的值必须在 handler 内同步取出：$nextTick 里再读 e.target.value
			// 在 Vue3 下恒为 undefined，会导致 doall 走 else 分支把金额清空
			const val = getEventValue(e);
			this.$nextTick(() => {
				if (this.items) {
					this.doall(val);
				}
			});
		},
		doall(num) {
			if (num) {
				// this.amount = (e.target.value).replace(/\D/g,''); //取整
				this.amount = decimals(String(num).replace(/[^\d.]/gi, ""), 2, "inp"); //非数字和小数点
				let _amount = this.amount;
				if (!_amount) {
					_amount = 0;
				}
				this.fee = parseFloat(decimals(_amount * this.info.with_fee));
				if (this.info.with_fee_min != 0 && this.fee < this.info.with_fee_min) {
					this.fee = parseFloat(this.info.with_fee_min);
				}

				this.get = (parseFloat(decimals(this.amount - this.fee) * parseFloat(this.info.rate))).toFixed(
					2);

				if (this.get <= 0) {
					this.get = 0;
				}
			} else {
				this.amount = "";
				this.fee = 0;
				this.get = 0;
			}
		},

		// 输入密码支付
		dowith() {
			if (this.submitting) return;
			const bankId = this.currentBankId();
			if (!bankId) {
				uni.showToast({
					title: "请添加提现账户",
					icon: "none"
				});
				return;
			}
			this.submitting = true;
			let params = {
				amount: this.amount,
				coin_id: 1, //币种：1 福包（提现方式由 bank_id 决定）
				bank_id: bankId,
				safe_pwd: this.keyboard.pwd,
				client_token: this.clientToken //防重复提交：同一笔复用同一 token
			};
			postRequest(withAdd, params, true).then(res => {
				uni.hideLoading();
				this.submitting = false;
				this.keyboard.show = false;
				this.keyboard.pwd = "";
				if (this.$refs.keyboard) this.$refs.keyboard.payKeyboredClear();
				if (res && res.data && res.data.code == 0) {
					this.amount = '';
					this.fee = 0;
					this.get = 0
					// 提交成功即重置 token，下一笔用新 token
					this.clientToken = withdrawToken();
					// 统一回列表（无详情页、无轮询）：最新状态由列表 onShow 重新拉取
					uni.showToast({
						title: res.data.msg || '提现申请已受理',
						icon: "none"
					});
					setTimeout(() => {
						uni.redirectTo({
							url: './list?coin_type=' + this.coin_type
						})
					}, 300);
				} else {
					uni.showToast({
						title: (res && res.data && res.data.msg) || '操作失败，请稍后重试',
						icon: "none"
					});
				}
			}).catch(() => {
				uni.hideLoading();
				this.submitting = false;
				this.keyboard.show = false;
				this.keyboard.pwd = "";
				if (this.$refs.keyboard) this.$refs.keyboard.payKeyboredClear();
				uni.showToast({
					title: '网络异常，请稍后重试',
					icon: "none"
				});
			});
		},
		// 当前选中的提现账户 id（后端状态接口不返回 bank_id，一律取账户列表）
		currentBankId() {
			const item = this.items[this.payIndex];
			return (item && item.id) || '';
		},
		// 密码键盘输入
		onModel(val) {
			this.keyboard.pwd = val;
		},
		// 密码键盘取消
		onCancel() {
			this.keyboard.show = false;
			this.keyboard.pwd = '';
			this.$refs.keyboard.payKeyboredClear();
		},
		// 立即提现
		doWith() {
			if (this.submitting) return;
			// 门禁：学习/考试未通过 → 弹不可关闭引导并中止；通过后才进入提现流程
			const gate = this.$refs.upgradeBlock;
			if (!gate) {
				this.doWithNext();
				return;
			}
			gate.verify().then(pass => {
				if (!pass) return;
				this.doWithNext();
			});
		},
		doWithNext() {
			// 快速到账：收款信息未就绪时本地拦截，不发请求
			if (this.isQuick && this.acctMode !== 'legacy' && this.acctMode !== 'ready') {
				if (this.acctMode === 'empty') {
					uni.showToast({ title: "请先完善收款信息", icon: "none" });
					setTimeout(() => { uni.navigateTo({ url: '/pages/withdrawal/accountBind' }) }, 300);
				} else if (this.acctMode === 'rejected') {
					uni.showToast({ title: "资料未通过，请重新填写", icon: "none" });
					setTimeout(() => { uni.navigateTo({ url: '/pages/withdrawal/accountBind?retry=1' }) }, 300);
				} else if (this.acctMode === 'cardchecking') {
					uni.showToast({ title: "银行卡核对中，请稍后再试", icon: "none" });
				} else {
					uni.showToast({ title: "资料核对中，请耐心等待", icon: "none" });
				}
				return;
			}
			if (this.items.length == 0 && !this.currentBankId()) {
				uni.showToast({
					title: "请添加提现账户",
					icon: "none"
				});
				return;
			}
			if (!this.amount || parseFloat(this.amount) == 0 || parseFloat(this.get) <= 0) {
				this.amount = '';
				uni.showToast({
					title: "请输入正确的提现金额",
					icon: "none"
				});
				return;
			}


			if (this.info.is_with == 0) {
				uni.showToast({
					title: this.info.with_msg,
					icon: "none"
				});
				return;
			}
			if (parseFloat(this.amount) < parseFloat(this.info.with_min)) {
				uni.showToast({
					title: "最小提现金额" + this.info.with_min,
					icon: "none"
				});
				return;
			}
			if (parseFloat(this.amount) > parseFloat(this.info.with_max)) {
				uni.showToast({
					title: "最大提现金额" + this.info.with_max,
					icon: "none"
				});
				return;
			}

			let beiAmount = this.info.with_bei,
				beiAmounts = beiAmount * 1000,
				amount = this.amount * 1000;
			if ((amount % beiAmounts).toFixed(2) != 0 && beiAmount > 0) {
				uni.showToast({
					title: "请输入" + parseFloat(beiAmount) + "的整倍数",
					icon: "none"
				});
				return;
			}

			if (parseFloat(this.amount) > parseFloat(this.balance)) {
				uni.showToast({
					title: "余额不足",
					icon: "none"
				});
				return;
			}

			let password_status = uni.getStorageSync("safe_password_status"); //safe_password_status  0未设置 1已设置。安全密码
			if (password_status == 0) {
				uni.navigateTo({
					url: "/pages/safe/setPayPwd",
				})
			} else {

				this.keyboard.show = true;
			}


		},
		getFinAccount() {

			let params = {
				coin_id: 1, //（留空查所有币种，多个id用逗号隔开）【当前1福包，2积分】

			};
			getRequest(finAccount, params).then(res => {
				if (res.data.code == 0) {
					this.balance = res.data.data[0].amount;
					this.coin_name = res.data.data[0].name_cn;
				} else {
					uni.showToast({
						title: res.data.msg,
						icon: "none"
					});
				}
			})
		},
		// 获取提现方式列表
		getWay() {
			let params = {
				pay_type: this.pindex,
				page: 1,
				limit: 99
			};
			getRequest(userBankList, params).then(res => {
				if (res && res.data && res.data.code == 0) {
					const list = res.data.data || [];
					this.showTip = !(list.length > 0);
					this.items = list;
					this.payIndex = 0;
					// 快速到账：同时拉收款信息状态，决定账户区形态
					if (this.isQuick) this.getAccountStatus();
				} else {
					uni.showToast({
						title: (res && res.data && res.data.msg) || '加载失败，请稍后重试',
						icon: "none"
					});
				}
			})
		},
		// 获取提现页面信息
		getpayindex() {
			getRequest(userBankType).then(res => {
				if (res.data.code == 0) {
					let _array = []
					for (let key in res.data.data) {
						_array.push({
							name: res.data.data[key],
							id: key
						})

					}
					this.pay_type_list = _array
					// 保持用户已选方式：从换卡页/详情页返回时不被重置回第一个
					const stayed = _array.some(it => it.id == this.pindex)
					if (!stayed && _array.length) this.pindex = _array[0].id;
					this.getData()
				} else {

					uni.showToast({
						title: res.data.msg,
						icon: "none"
					});
				}
			})
		},
		// 获取提现页面信息
		getData(tag) {
			let params = {
				type: 4, //提现方式(3银行卡 5杉德宝)
				coin_id: 1, //
			};
			getRequest(accountConfig, params).then(res => {
				if (res.data.code == 0) {
					this.is_with = res.data.data.status;
					this.info = res.data.data.withdraw.list[0]
					// let _array = []
					// for(let key in  res.data.data.ways) {
					// 	if(res.data.data.ways[key].status == 1){
					// 		 _array.push({name:res.data.data.ways[key].name,id:key})
					// 	}
					// 	}

					// this.pay_array = _array
					// this.pindex = Object.keys(res.data.data.ways)[0]
					this.getWay()
				} else {

					uni.showToast({
						title: res.data.msg,
						icon: "none"
					});
				}
			})
		},
		getpayimg(index) {
			const type = Number(index)
			if (type === 1) return '/static/icon/wx.png'
			if (type === 2) return '/static/icon/zfb.png'
			if (type === 3) return '/static/icon/icon-3.png'
			// 6 银行卡(快速到账)：设计资源未就绪前复用 icon-3，出图后替换为 icon-6.png
			if (type === 6) return '/static/icon/icon-3.png'
			return '/static/icon/icon-5.png'
		},

		gopatch(url) {
			uni.navigateTo({
				url: url
			})
		},
		goadd() {
			// 快速到账：结算卡一人一张，由收款信息流程创建/更换，绝不进「添加银行卡」
			if (this.isQuick) {
				uni.navigateTo({
					url: '/pages/withdrawal/accountBind'
				})
				return
			}
			uni.navigateTo({
				url: '/pages/withdrawal/bind?action=' + this.pindex
			})
		},
		go() {
			// 快速到账：单卡不弹「选择账户」层，按收款信息形态分流
			if (this.isQuick && this.acctMode !== 'legacy') {
				if (this.acctMode === 'ready') {
					uni.navigateTo({ url: '/pages/withdrawal/changeCard' })
				} else if (this.acctMode === 'empty') {
					uni.navigateTo({ url: '/pages/withdrawal/accountBind' })
				} else if (this.acctMode === 'rejected') {
					// 未通过：直接重新填写（原因已在卡片上展示）
					uni.navigateTo({ url: '/pages/withdrawal/accountBind?retry=1' })
				} else if (this.acctMode === 'cardchecking') {
					uni.showToast({ title: '银行卡核对中，请稍后再试', icon: 'none' })
				} else {
					// 核对中不允许进入，只提示
					uni.showToast({ title: '资料核对中，请耐心等待', icon: 'none' })
				}
				return
			}
			if (this.items.length < 1) {
				uni.navigateTo({
					url: '/pages/withdrawal/bind?action=' + this.pindex
				})
			} else {
				this.openpaylist()
			}
		}
	}
}
</script>

<style scoped lang="less">
.tixian {
	padding-top: 10rpx;

	.top-cell {
		background-color: #fff;
		padding: 0 30rpx 30rpx 30rpx;

		.title-text {
			font-weight: bold;
			padding: 25rpx 0;
		}

		.pay-list {
			display: flex;
			flex-wrap: wrap;
			row-gap: 20rpx;

			.pay-cell {
				border: 1rpx solid #CCCCCC;
				padding: 8rpx 20rpx;
				margin-right: 25rpx;
				border-radius: 10rpx;
			}

			.pay-sel-cell {
				border: 1rpx solid #067a6d;
				color: #067a6d;
			}

			.payimg {
				width: 90rpx;
				height: 90rpx;
				background-size: 100% 100%;
				background-repeat: no-repeat;
			}

			.payname {
				font-size: 22rpx;
				color: #999;
				text-align: center;
				line-height: 20rpx;
				padding-bottom: 10rpx;
			}

			.pay-sel-payname {

				color: #067a6d;
			}
		}

		.pay-select {
			display: flex;
			justify-content: space-between;
			align-items: center;

			.left {
				display: flex;
				align-items: center;

				.imgbox {
					padding: 10rpx;
					border-radius: 50%;
					background-color: #ECECEC;
					width: 70rpx;
					height: 70rpx;

					image {
						width: 70rpx;
						height: 70rpx;
					}
				}

				.info {
					padding-left: 30rpx;

					.info-a {
						font-weight: bold;
					}

					.info-b {
						color: #999;
					}
				}

				.goadd {
					padding-left: 30rpx;

				}
			}

			.right {
				image {
					width: 30rpx;
					height: 30rpx;
				}
			}
		}
	}

	.w-input {
		color: #333 !important;
		font-size: 34rpx;
		line-height: 1;
		letter-spacing: 1px;
		border-bottom: 1rpx solid #ccc;
	}

	.cell {
		padding-top: 20rpx;

		.right {
			text {
				color: #999999;
				padding-left: 20rpx;
			}
		}

		.gray-tip {
			color: #999999;
		}
	}


	.w-btn {
		margin: auto;
		width: 568rpx;
		height: 80rpx;
		line-height: 80rpx;
		font-size: 30rpx;
		border-radius: 50rpx;
	}

	.rec {
		text-align: center;
		color: #279CFF;
		font-size: 28rpx;
		padding-top: 30rpx;
		text-decoration: underline
	}
}

.smBox {
	padding: 30rpx 30rpx 60rpx;

	.sm {
		color: #8f908f;
		margin-top: 10rpx;
		box-sizing: border-box;
	}
}

.popup-box {

	background: #fff;

	.txt {
		text-align: center;
		border-bottom: 1rpx solid #e9e9e9;
		padding: 10rpx 0;

		text {
			padding: 0 20rpx;
			position: absolute;
			right: 0;
			color: #7F170F;
		}
	}

	.bottom-gap {
		height: 0;
		height: constant(safe-area-inset-bottom);
		height: env(safe-area-inset-bottom);
	}

	.right {
		position: absolute;
		right: 30rpx;
		color: #7F170F;
	}

	.left {
		position: absolute;
		left: 30rpx;
		color: #333;
	}

	.jt-ct {
		height: 36px;
		line-height: 36px;
	}

	.center_b {
		width: 100%;
		padding-top: 10px;
		display: flex;

		.center_b-item {
			margin: 40rpx 0;
			font-size: 30rpx;
		}
	}

	.center-box {
		flex: 1;
		text-align: center;
		height: 375upx;
	}
}
</style>