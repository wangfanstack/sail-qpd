<template>
	<!--
		升级中资金操作引导弹窗（提现 / 转账）
		- 触发：0元已签 + 已购礼包 + 未转正（升级中），/distributor/status 的 can_withdraw / can_transfer 为 false
		- 不可关闭：无「稍后再说」/无关闭按钮，点遮罩不关闭，仅「去学习」或「去考试」单个按钮
		- 退出：点页面左上角返回（nav-bar 层级高于弹窗遮罩，不受影响）
	-->
	<uni-popup ref="popup" type="center" :mask="true" :mask-click="false">
		<view class="ubp-pop">
			<view class="ubp-title">温馨提示</view>
			<view class="ubp-desc">{{ descText }}</view>
			<view class="ubp-btn" @click="goStep">{{ stepText }}</view>
		</view>
	</uni-popup>
</template>

<script>
import { getRequest } from '@/utils/net'
import { distributorStatus } from '@/api'

export default {
	name: 'upgrade-block-popup',
	props: {
		// withdraw=提现页 / transfer=转账页
		type: {
			type: String,
			default: 'withdraw'
		}
	},
	data() {
		return {
			step: 'training', // training=去学习 / exam=去考试
			status: 0 // 入驻状态（1签署/2待培训/3待考试/4考试通过/5已注册）
		}
	},
	computed: {
		isWithdraw() {
			return this.type === 'withdraw'
		},
		// 业务词：提现 / 转账
		actionText() {
			return this.isWithdraw ? '提现' : '转账'
		},
		stepText() {
			return this.step === 'exam' ? '去考试' : '去学习'
		},
		// 正文（前端自持文案，不使用后端 block_reason）
		descText() {
			if (this.step === 'exam') {
				return '您已完成开班课学习，需通过「合规考试」后，才能解锁' + this.actionText + '权益'
			}
			return '您已购买甄选礼包，需完成「开班课」学习及「合规考试」后，才能解锁' + this.actionText + '权益'
		}
	},
	mounted() {
		// 首次进入页面由组件自身校验（页面 onShow 早于子组件挂载，此时 ref 还不存在）
		this.check()
	},
	methods: {
		/**
		 * 校验 can_withdraw / can_transfer：为 false 则弹出引导（不可关闭）
		 * 页面 onShow 再次调用，用于从学习/考试页返回后的复检（未完成则再次弹出）
		 */
		check() {
			return this.verify()
		},
		/**
		 * 资金操作门禁：学习/考试未通过则弹引导并返回 false
		 * 页面在真正发起资金动作（提现提交、提交收款信息、换卡）前调用，
		 * 判定口径与 check() 完全一致——同一份 /distributor/status，不在前端另造规则。
		 * @returns {Promise<Boolean>} true=已解锁可继续；false=已弹引导，调用方必须中断
		 */
		verify() {
			return getRequest(distributorStatus).then(res => {
				// 接口异常不阻断（与 check 的宽松口径一致，避免网络抖动导致无法提现）
				if (!res || !res.data || res.data.code != 0) return true
				const data = res.data.data || {}
				const can = this.isWithdraw ? data.can_withdraw : data.can_transfer
				// 严格判定：字段缺失（后端未上线）不弹、不拦，避免误伤
				if (!(can === false || can === 0 || can === '0')) return true
				this.status = parseInt(data.status) || 0
				// status=3 待考试 → 去考试；其余（2 待培训）→ 去学习
				this.step = this.status === 3 ? 'exam' : 'training'
				this.open()
				return false
			}).catch(() => true)
		},
		open() {
			this.$nextTick(() => {
				if (this.$refs.popup) this.$refs.popup.open()
			})
		},
		// 去学习 / 去考试（路径与个人中心任务提醒口径一致）
		goStep() {
			if (this.$refs.popup) this.$refs.popup.close()
			if (this.step === 'exam') {
				uni.navigateTo({ url: '/pages/my/distributor/exam' })
			} else {
				uni.navigateTo({ url: '/pages/my/distributor/study?status=' + this.status })
			}
		}
	}
}
</script>

<!-- 弹窗内容为 uni-popup 的 slot，scoped 样式不生效，故弹窗样式放非 scoped 块（类名统一 ubp- 前缀避免污染） -->
<style>
.ubp-pop {
	width: 560rpx;
	background: #ffffff;
	border-radius: 20rpx;
	padding: 48rpx 40rpx 40rpx;
	display: flex;
	flex-direction: column;
	align-items: center;
	box-sizing: border-box;
}

.ubp-title {
	font-size: 32rpx;
	font-weight: 600;
	color: #000000;
	margin-bottom: 10rpx;
}

.ubp-desc {
	font-size: 28rpx;
	color: #454545;
	line-height: 1.8;
	text-align: center;
	padding-top: 20rpx;
}

.ubp-btn {
	width: 100%;
	height: 80rpx;
	line-height: 80rpx;
	text-align: center;
	border-radius: 40rpx;
	font-size: 30rpx;
	margin-top: 40rpx;
	background-image: linear-gradient(105.03deg, #59d19f 0.81%, #58cbb4 99.19%);
	color: #ffffff;
}
</style>
