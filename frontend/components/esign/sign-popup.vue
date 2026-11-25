<template>
	<view v-if="visible" class="esign-mask" @click="onMaskClick">
		<view class="esign-dialog" @click.stop>
			<view class="esign-close" @click="close">
				<text class="esign-close-x">×</text>
			</view>

			<!-- ==================== 步骤①：协议阅读（仅首次签署） ==================== -->
			<template v-if="step === 1">
				<view class="esign-title">阅读并签署承诺书</view>
				<view class="esign-line"></view>

				<scroll-view class="esign-content" scroll-y>
					<view v-if="contentLoading" class="esign-tip">加载中...</view>
					<mp-html v-else-if="content" class="esign-content-inner" :content="content" />
					<view v-else class="esign-tip">
						协议内容暂不可用，请联系客服
						<text class="esign-retry" @click="loadContent">重新加载</text>
					</view>
				</scroll-view>

				<view class="esign-check-row">
					<view class="esign-checkbox" :class="{ checked: checked, disabled: !canCheck }"
						@click="toggleCheck">
					</view>
					<view class="esign-check-text">
						我已阅读并同意
						<text class="esign-link" @click="goAgreement">《二级分销合作协议》</text>
						<text class="esign-link" @click="goRules">《二级分销平台公示管理规则》</text>
					</view>
				</view>

				<view class="esign-btn" :class="{ active: canAgree }" @click="agree">同意并继续</view>
			</template>

			<!-- ==================== 步骤②：签署信息（所有状态复用本版式） ==================== -->
			<template v-else>
				<view class="esign-title">{{ isResign ? '重新签署分销协议' : '阅读并签署承诺书' }}</view>
				<view class="esign-line"></view>

				<view v-if="tipText" class="esign-tipbar" :class="tipType">{{ tipText }}</view>

				<scroll-view class="esign-form-scroll" scroll-y>
					<view class="esign-form">
						<view class="esign-form-title">电子协议签署温馨提示：</view>
						<view class="esign-form-desc">
							　　为保障您分销员合规权益，您需要同圆康签署二级分销合作协议后才能享受相应权益。
						</view>
						<view class="esign-form-desc">以下是签署重要信息，请认真填写并按相应流程完成签署。</view>

						<view class="esign-field">
							<text class="esign-label">姓　名：</text>
							<input class="esign-input" type="text" v-model="form.name" placeholder="请输入姓名"
								placeholder-class="esign-ph" :maxlength="20" :disabled="submitting"
								@blur="onNameBlur" />
						</view>
						<view class="esign-err" v-if="nameErr">{{ nameErr }}</view>

						<view class="esign-field">
							<text class="esign-label">身份证：</text>
							<input class="esign-input" type="idcard" :value="form.cardNo" placeholder="请输入有效身份证号码"
								placeholder-class="esign-ph" :maxlength="18" :disabled="submitting" @input="onCardInput"
								@blur="onCardBlur" />
						</view>
						<view class="esign-err" v-if="cardErr">{{ cardErr }}</view>

						<!-- <view class="esign-field">
							<text class="esign-label">电话/邮箱：</text>
							<view class="esign-input esign-input-readonly">{{ account || '—' }}</view>
						</view> -->
					</view>
				</scroll-view>

				<view class="esign-actions">
					<view class="esign-btn" :class="{ active: canSubmit }" @click="submit">
						<text v-if="submitting" class="esign-btn-loading"></text>{{ mainText }}
					</view>
					<view class="esign-btn-sub" @click="close">{{ subText }}</view>
				</view>
			</template>
		</view>
	</view>
</template>

<script>
import { getRequest } from '@/utils/net'
import { articleText } from '@/api'
import {
	SIGN_STATUS,
	SIGN_TYPE,
	createSignFlow,
	fetchSignStatus,
	openSignUrl,
	markSignOpened,
	hasSignOpened,
	clearSignOpened,
	validatePsnName,
	validateCardNo,
	goProtocolPage
} from '@/utils/esign'

const POLL_INTERVAL = 10000 // 轮询间隔 10s
const POLL_MAX = 12 // 2 分钟窗口

export default {
	name: 'esign-sign-popup',
	props: {
		// 已留存真实姓名，用于预填。来源：GET /distributor/status 的 true_name
		prefillName: {
			type: String,
			default: ''
		},
		// 签署账号（手机号优先，其次邮箱），只读展示，不参与提交
		account: {
			type: String,
			default: ''
		}
	},
	emits: ['signed', 'close'],
	data() {
		return {
			visible: false,
			step: 1,
			signType: SIGN_TYPE.FIRST,
			// 步骤①
			content: '',
			contentLoading: false,
			checked: false,
			// 「我已阅读并同意」两个协议链接的已读标记（由 protocol.vue 写入 storage）
			agreedAgreement: false, // 《二级分销合作协议》id=7
			agreedRules: false, // 《二级分销平台公示管理规则》id=6
			// 步骤②
			form: {
				name: '',
				cardNo: ''
			},
			nameErr: '',
			cardErr: '',
			// 流程
			signStatus: null, // sign_status：0/1/2/3/4/5
			submitting: false,
			createAttempt: 0,
			lastReturned: false, // 本地是否已发起过签署（决定「继续签署」文案）
			pollTimer: null,
			pollCount: 0
		}
	},
	computed: {
		isResign() {
			return Number(this.signType) === SIGN_TYPE.AGAIN
		},
		// 正文是否加载成功（§5.1：正文未加载成功禁止进入步骤②）
		contentLoaded() {
			return !!this.content
		},
		// 两个协议都阅读完毕后才能勾选（沿用原交互）
		canCheck() {
			return this.agreedAgreement && this.agreedRules
		},
		// 正文加载成功 + 已勾选
		canAgree() {
			return this.contentLoaded && this.canCheck && this.checked
		},
		canSubmit() {
			return !this.submitting
				&& !!this.form.name.trim()
				&& !!this.form.cardNo.trim()
				&& !this.nameErr
				&& !this.cardErr
		},
		/** 顶部提示条文案与样式（§5.2.2） */
		tipText() {
			const s = Number(this.signStatus)
			if (s === SIGN_STATUS.SIGNING && this.lastReturned) return '上次签署未完成，可继续完成'
			if (s === SIGN_STATUS.EXPIRED) return '签署链接已过期，需重新发起'
			if (s === SIGN_STATUS.REVOKED) return '本次签署已撤销'
			if (s === SIGN_STATUS.FAILED) return '签署未成功，请重新发起'
			return ''
		},
		tipType() {
			const s = Number(this.signStatus)
			if (s === SIGN_STATUS.EXPIRED || s === SIGN_STATUS.FAILED) return 'warn'
			return 'info'
		},
		mainText() {
			if (this.submitting) return '准备中…'
			const s = Number(this.signStatus)
			if (s === SIGN_STATUS.EXPIRED || s === SIGN_STATUS.REVOKED || s === SIGN_STATUS.FAILED) {
				return '重新发起'
			}
			if (s === SIGN_STATUS.SIGNING && this.lastReturned) return '继续签署'
			return this.isResign ? '确认重新签署' : '确认去签署'
		},
		subText() {
			const s = Number(this.signStatus)
			if (s === SIGN_STATUS.REVOKED) return '关闭'
			return '暂不签署'
		}
	},
	mounted() {
		// e签宝 scheme 回跳（ykmall://esign/callback）→ 立刻主动对账一次
		this._onEsignCallback = () => {
			if (this.visible && this.step === 2) this.loadStatus(true)
		}
		uni.$on('esign:callback', this._onEsignCallback)
	},
	beforeUnmount() {
		this.stopPolling()
		if (this._onEsignCallback) {
			uni.$off('esign:callback', this._onEsignCallback)
			this._onEsignCallback = null
		}
	},
	methods: {
		/* ==================== 对外方法 ==================== */

		/**
		 * 打开弹窗
		 * @param {Object} opt
		 * @param {Number} opt.signType 1=首次签署（走步骤①阅读）｜2=重签（直接步骤②）
		 */
		open(opt) {
			const options = opt || {}
			this.signType = Number(options.signType) || SIGN_TYPE.FIRST
			this.checked = false
			this.nameErr = ''
			this.cardErr = ''
			this.signStatus = null
			this.submitting = false
			this.createAttempt = 0
			// 姓名只做预填，身份证每次都要重新输入（不预填、不缓存）
			this.form.name = (this.prefillName || '').trim()
			this.form.cardNo = ''
			this.lastReturned = hasSignOpened()
			// 同步两个协议的已读标记（用户上次可能已读过）
			this.syncAgreed()
			this.visible = true

			if (this.isResign) {
				// 重签不经过步骤①
				this.step = 2
				this.loadStatus(false)
			} else {
				this.step = 1
				this.loadContent()
			}
		},

		close() {
			this.visible = false
			this.stopPolling()
			this.$emit('close')
		},

		/**
		 * 页面 onShow 时由宿主调用。
		 * 两种返回场景都会走到这里：
		 * ① 从「协议阅读页」返回 → 同步已读标记，解锁勾选框；
		 * ② 从系统浏览器签署后切回 App → 主动对账一次（refresh=1）。
		 */
		onPageShow() {
			if (!this.visible) return
			if (this.step === 1) {
				this.syncAgreed()
				return
			}
			this.loadStatus(true)
		},

		/* ==================== 步骤① ==================== */

		loadContent() {
			if (this.contentLoading) return
			// 正文已在本次会话加载过则不再重复请求（点「重新加载」时先清空即可）
			if (this.content) return
			this.contentLoading = true
			getRequest(articleText, { id: 5 }).then(res => {
				this.contentLoading = false
				if (res && res.data && res.data.code == 0 && res.data.data && res.data.data.details) {
					this.content = res.data.data.details.content || ''
				} else {
					this.content = ''
				}
			}).catch(() => {
				this.contentLoading = false
				this.content = ''
			})
		},

		// 两个协议都读完才能勾选（沿用原交互）
		// 读取单个协议的已读标记（key 由 pages/my/distributor/protocol.vue 写入）
		readAgreed(id) {
			try {
				return !!uni.getStorageSync('distributor_agreed_' + id)
			} catch (e) {
				return false
			}
		},

		// 同步「《二级分销合作协议》id=7 / 《二级分销平台公示管理规则》id=6」的已读状态
		syncAgreed() {
			this.agreedAgreement = this.readAgreed(7)
			this.agreedRules = this.readAgreed(6)
		},

		toggleCheck() {
			this.syncAgreed()
			if (!this.canCheck) {
				uni.showToast({ title: '请先阅读两个规则', icon: 'none' })
				return
			}
			this.checked = !this.checked
		},

		agree() {
			this.syncAgreed()
			if (!this.contentLoaded) {
				uni.showToast({ title: '协议内容暂不可用，请联系客服', icon: 'none' })
				return
			}
			if (!this.canCheck) {
				uni.showToast({ title: '请先阅读两个规则', icon: 'none' })
				return
			}
			if (!this.checked) {
				uni.showToast({ title: '请先勾选同意', icon: 'none' })
				return
			}
			this.step = 2
			this.loadStatus(false)
		},

		goAgreement() {
			goProtocolPage(7, '入驻协议')
		},

		goRules() {
			goProtocolPage(6, '二级分销平台公示管理规则')
		},

		/* ==================== 步骤②：状态对账 ==================== */

		loadStatus(refresh) {
			fetchSignStatus(!!refresh).then(s => {
				if (!s) return
				if (s.signType) this.signType = s.signType
				this.signStatus = s.signStatus
				// 已完成 → 不渲染成功态，静默关闭并通知宿主刷新（§5.2.2.1）
				if (s.signed || s.resigned || s.signStatus === SIGN_STATUS.DONE) {
					this.finish()
					return
				}
				if (s.signStatus === SIGN_STATUS.SIGNING && refresh) {
					this.lastReturned = true
					this.startPolling()
				}
			})
		},

		// 完成后：清本地弱信号 → 关闭弹窗 → 通知宿主刷新（无 Toast、无成功态弹窗）
		finish() {
			clearSignOpened()
			this.visible = false
			this.stopPolling()
			this.$emit('signed', {
				signType: this.signType,
				resigned: this.isResign
			})
		},

		/* ==================== 步骤②：表单 ==================== */

		onCardInput(e) {
			const v = ((e && e.detail && e.detail.value) || '').toUpperCase()
			this.form.cardNo = v
			if (this.cardErr) this.cardErr = ''
		},

		onNameBlur() {
			this.nameErr = this.form.name ? validatePsnName(this.form.name) : ''
		},

		onCardBlur() {
			this.cardErr = this.form.cardNo ? validateCardNo(this.form.cardNo) : ''
		},

		/* ==================== 步骤②：提交 ==================== */

		submit() {
			if (this.submitting) return
			// 表单校验（不通过时输入不清空）
			this.nameErr = validatePsnName(this.form.name)
			this.cardErr = validateCardNo(this.form.cardNo)
			if (this.nameErr || this.cardErr) {
				uni.showToast({ title: this.nameErr || this.cardErr, icon: 'none' })
				return
			}

			this.submitting = true
			this.createAttempt = 0
			this.tryCreate()
		},

		/**
		 * 创建签署流程；status=0（链接未就绪）时按 1s 退避重试，上限 8 次。
		 * 同一用户并发由后端分布式锁串行化，重复调用不会产生重复签署单。
		 */
		tryCreate() {
			this.createAttempt += 1
			const attempt = this.createAttempt
			createSignFlow(this.form.name, this.form.cardNo).then(r => {
				if (!r.ok) {
					this.submitting = false
					uni.showToast({ title: r.message || '签署发起失败', icon: 'none' })
					return
				}
				// 幂等：服务端返回「已签署承诺书 / 已签署分销协议 / 已重新签署分销协议」
				if (r.done) {
					this.submitting = false
					this.finish()
					return
				}
				// 链接未就绪 → 退避重试
				if (r.needRetry) {
					if (attempt >= 8) {
						this.submitting = false
						this.signStatus = null
						uni.showToast({ title: '签署页准备中，请稍后重试', icon: 'none' })
						return
					}
					setTimeout(() => {
						if (this.visible) this.tryCreate()
					}, 1000)
					return
				}
				// 拿到链接 → 打开签署页
				if (r.signType) this.signType = r.signType
				this.submitting = false
				this.signStatus = SIGN_STATUS.SIGNING
				markSignOpened()
				this.lastReturned = true
				openSignUrl(r.signUrl)
				this.startPolling()
			})
		},

		/* ==================== 轮询 ==================== */

		// 用户停留在 App 时每 10s 查一次，2 分钟后停止（仅停止轮询，不判失败）
		startPolling() {
			this.stopPolling()
			this.pollCount = 0
			this.pollTimer = setInterval(() => {
				if (!this.visible) {
					this.stopPolling()
					return
				}
				this.pollCount += 1
				if (this.pollCount > POLL_MAX) {
					this.stopPolling()
					return
				}
				fetchSignStatus(false).then(s => {
					if (!s) return
					this.signStatus = s.signStatus
					if (s.signed || s.resigned || s.signStatus === SIGN_STATUS.DONE) {
						this.finish()
					}
				})
			}, POLL_INTERVAL)
		},

		stopPolling() {
			if (this.pollTimer) {
				clearInterval(this.pollTimer)
				this.pollTimer = null
			}
		},

		/* ==================== 其它 ==================== */

		// 关闭方式：✕ / 点遮罩 / 「暂不签署」均不销毁流程（后端保留进行中流程）
		onMaskClick() {
			this.close()
		}
	}
}
</script>

<style lang="less" scoped>
.esign-mask {
	position: fixed;
	top: 0;
	left: 0;
	right: 0;
	bottom: 0;
	background: rgba(0, 0, 0, 0.8);
	z-index: 1000;
	display: flex;
	align-items: center;
	justify-content: center;
}

.esign-dialog {
	position: relative;
	width: 648rpx;
	background: #ffffff;
	border-radius: 20rpx;
	padding: 40rpx 0 0;
	display: flex;
	flex-direction: column;
	// 整体高度上限（参考原承诺书弹窗）；配合下方滚动区的固定限高，
	// 保证「正文很长时」底部勾选行 / 按钮始终可见。
	// 注意：不要加 overflow:hidden —— 右上角 ✕ 定位在弹窗外（top:-30rpx），会被裁掉
	max-height: 90vh;

	.esign-close {
		position: absolute;
		top: -30rpx;
		right: -20rpx;
		width: 61rpx;
		height: 61rpx;
		border-radius: 50%;
		background: #d9d9d9;
		display: flex;
		align-items: center;
		justify-content: center;
		z-index: 1;

		.esign-close-x {
			font-size: 40rpx;
			color: #fff;
			line-height: 1;
		}
	}

	.esign-title {
		text-align: center;
		font-size: 34rpx;
		font-weight: 500;
		color: #000;
		padding: 0 30rpx;
	}

	.esign-line {
		margin-top: 30rpx;
		height: 1px;
		background: #eeeeee;
		flex-shrink: 0;
	}

	/* ---------- 步骤① ---------- */
	// 承诺书正文区：限高 + 内部滚动（参考原承诺书弹窗）
	// 用显式高度（而非 flex:1）保证 <scroll-view> 拿到确定高度，跨端滚动可靠
	.esign-content {
		// 52vh 为基准高度；不锁 flex-shrink，异常小屏下可自动收缩（仍可滚动），
		// 配合弹窗 max-height:90vh 保证底部勾选行 / 按钮永不被挤出
		height: 52vh;
		overflow: hidden;

		.esign-content-inner {
			padding: 24rpx 30rpx;
			font-size: 27rpx;
			color: #454545;
			line-height: 40rpx;
			word-break: break-all;
		}

		.esign-tip {
			padding: 80rpx 30rpx;
			text-align: center;
			font-size: 27rpx;
			color: #999999;
		}
	}

	.esign-retry {
		margin-left: 12rpx;
		color: #008cff;
	}

	.esign-check-row {
		display: flex;
		align-items: flex-start;
		padding: 40rpx 30rpx;
		border-top: 1px solid #eeeeee;
		flex-shrink: 0;

		.esign-checkbox {
			width: 32rpx;
			height: 32rpx;
			border: 2rpx solid #ff5500;
			border-radius: 6rpx;
			background: #fff;
			margin-right: 16rpx;
			margin-top: 4rpx;
			flex-shrink: 0;
			display: flex;
			align-items: center;
			justify-content: center;

			&.checked::after {
				content: '';
				width: 9rpx;
				height: 16rpx;
				border: solid #ff5500;
				border-width: 0 3rpx 3rpx 0;
				transform: rotate(45deg);
				margin-top: -4rpx;
			}

			&.disabled {
				border-color: #cccccc;
			}
		}

		.esign-check-text {
			flex: 1;
			font-size: 27rpx;
			color: #000;
			line-height: 40rpx;

			.esign-link {
				color: #008cff;
			}
		}
	}

	/* ---------- 步骤② ---------- */
	.esign-tipbar {
		margin: 24rpx 30rpx 0;
		padding: 18rpx 24rpx;
		border-radius: 12rpx;
		font-size: 26rpx;
		line-height: 38rpx;
		flex-shrink: 0;

		&.info {
			background: #f5f7fa;
			color: #666666;
		}

		&.warn {
			background: #fff7f0;
			color: #ff5500;
			border-left: 6rpx solid #ff5500;
		}
	}

	// 签署信息表单区：限高 + 内部滚动（键盘弹起时可滚动查看被遮挡字段）
	.esign-form-scroll {
		// 同步骤①：46vh 基准高度，超出内部滚动，小屏可自动收缩
		height: 38vh;
		overflow: hidden;

		.esign-form {
			padding: 30rpx 40rpx 10rpx;

			.esign-form-title {
				font-size: 30rpx;
				font-weight: 500;
				color: #333333;
				line-height: 46rpx;
			}

			.esign-form-desc {
				margin-top: 30rpx;
				font-size: 28rpx;
				color: #666666;
				line-height: 44rpx;
			}

			.esign-field {
				display: flex;
				align-items: center;
				margin-top: 28rpx;

				.esign-label {
					width: 120rpx;
					font-size: 28rpx;
					color: #333333;
					flex-shrink: 0;
				}

				.esign-input {
					flex: 1;
					height: 88rpx;
					background: #f7f7f7;
					border-radius: 12rpx;
					padding: 0 24rpx;
					font-size: 28rpx;
					color: #333333;
					box-sizing: border-box;
					line-height: 88rpx;
				}

				.esign-input-readonly {
					color: #999999;
				}

				.esign-ph {
					color: #bbbbbb;
					font-size: 28rpx;
				}
			}

			.esign-err {
				margin-top: 10rpx;
				padding-left: 160rpx;
				font-size: 24rpx;
				color: #ff3b30;
			}
		}
	}

	.esign-actions {
		padding: 20rpx 48rpx 40rpx;
		flex-shrink: 0;

		.esign-btn {
			height: 88rpx;
			border-radius: 44rpx;
			display: flex;
			align-items: center;
			justify-content: center;
			font-size: 32rpx;
			font-weight: 500;
			color: #fff;
			background: #cccccc;

			&.active {
				background-image: linear-gradient(90deg, #ff8345 0%, #ff5500 100%);
			}

			.esign-btn-loading {
				width: 30rpx;
				height: 30rpx;
				margin-right: 12rpx;
				border: 4rpx solid rgba(255, 255, 255, 0.5);
				border-top-color: #ffffff;
				border-radius: 50%;
				animation: esign-spin 0.8s linear infinite;
			}
		}

		.esign-btn-sub {
			margin-top: 16rpx;
			height: 80rpx;
			display: flex;
			align-items: center;
			justify-content: center;
			font-size: 28rpx;
			color: #999999;
		}
	}

	/* 步骤① 主按钮（沿用原版式） */
	>.esign-btn {
		margin: 0rpx 48rpx 40rpx;
		height: 88rpx;
		border-radius: 44rpx;
		display: flex;
		align-items: center;
		justify-content: center;
		font-size: 32rpx;
		font-weight: 500;
		color: #fff;
		background: #cccccc;
		flex-shrink: 0;

		&.active {
			background-image: linear-gradient(90deg, #ff8345 0%, #ff5500 100%);
		}
	}
}

@keyframes esign-spin {
	from {
		transform: rotate(0deg);
	}

	to {
		transform: rotate(360deg);
	}
}
</style>
