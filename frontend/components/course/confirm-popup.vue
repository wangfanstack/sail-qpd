<template>
	<!--
		统一二次确认弹窗（课程板块）
		- 规范来源：方案 §20.1（对照设计稿 794_2267 的清空收藏确认弹窗）
		- 明确要求：禁止使用 uni.showModal，全站二次确认统一走本组件
		- 用法：<course-confirm ref="confirm" /> 然后 this.$refs.confirm.open({ title, content }).then(ok => ...)
		       只保留一个按钮：open({ content, showCancel: false, confirmText: '去考试' })
		       → 隐藏「取消」按钮，点遮罩关闭仍返回 false（不影响默认双按钮行为）
		       强制点按钮：open({ content, showCancel: false, maskClick: false, confirmText: '去考试' })
		       → 同时禁用遮罩点击关闭，点屏幕弹窗不消失（不影响默认行为）
		       或 props 方式：<course-confirm :show="visible" title="温馨提示" content="确定删除该订单吗？" @confirm="..." @cancel="..." />
	-->
	<popup :show="visible" :mask-click="optMaskClick" type="center" @change="onChange">
		<view class="confirm-box">
			<view class="confirm-title">{{ optTitle }}</view>
			<view class="confirm-content">{{ optContent }}</view>
			<view class="confirm-btns">
				<view class="btn btn-cancel" v-if="optCancelVisible" hover-class="btn-hover"
					@click.stop="onCancel">{{ optCancelText }}</view>
				<view class="btn btn-confirm" hover-class="btn-hover" @click.stop="onConfirm">{{ optConfirmText }}
				</view>
			</view>
		</view>
	</popup>
</template>

<script>
export default {
	emits: [
		'cancel',
		'confirm',
		'update:show',
	],

	name: 'CourseConfirm',
	props: {
		show: {
			type: Boolean,
			default: false
		},
		title: {
			type: String,
			default: '温馨提示'
		},
		content: {
			type: String,
			default: ''
		},
		confirmText: {
			type: String,
			default: '确定'
		},
		cancelText: {
			type: String,
			default: '取消'
		},
		// 是否显示「取消」按钮（默认显示，既有调用不受影响）；
		// 仅保留一个按钮时用 open({ showCancel: false }) 关闭（点遮罩仍算取消）
		showCancel: {
			type: Boolean,
			default: true
		},
		// 点遮罩是否可关闭（默认可关闭，既有调用不受影响）；
		// 需要「必须点按钮」时用 open({ maskClick: false })，点屏幕弹窗不再消失
		maskClick: {
			type: Boolean,
			default: true
		}
	},
	data() {
		return {
			visible: this.show,
			selfClosed: false, // 区分「本组件主动关闭」与「用户点遮罩关闭」
			// 弹窗内容（默认取 props；open({...}) 可覆盖，避免直接改 props）
			optTitle: this.title,
			optContent: this.content,
			optConfirmText: this.confirmText,
			optCancelText: this.cancelText,
			// 取消按钮是否显示（open({ showCancel: false }) 可单独关闭）
			optCancelVisible: this.showCancel !== false,
			// 点遮罩是否可关闭（open({ maskClick: false }) 时点屏幕不消失）
			optMaskClick: this.maskClick !== false
		}
	},
	watch: {
		show(val) {
			if (val) {
				this.selfClosed = false
			}
			this.visible = val
		},
		title(val) {
			this.optTitle = val
		},
		content(val) {
			this.optContent = val
		},
		confirmText(val) {
			this.optConfirmText = val
		},
		cancelText(val) {
			this.optCancelText = val
		},
		showCancel(val) {
			this.optCancelVisible = val !== false
		},
		maskClick(val) {
			this.optMaskClick = val !== false
		}
	},
	methods: {
		// Promise 方式打开：await this.$refs.confirm.open({ title, content, confirmText, cancelText }) → true/false
		open(opt = {}) {
			this.selfClosed = false
			this.lastResolve = null
			// 未传的项回落到 props 默认值
			this.optTitle = opt.title !== undefined ? opt.title : this.title
			this.optContent = opt.content !== undefined ? opt.content : this.content
			this.optConfirmText = opt.confirmText !== undefined ? opt.confirmText : this.confirmText
			this.optCancelText = opt.cancelText !== undefined ? opt.cancelText : this.cancelText
			// showCancel: false → 只保留确认按钮（未传时按 props 默认值，保持既有行为）
			this.optCancelVisible = opt.showCancel !== undefined
				? opt.showCancel !== false
				: this.showCancel !== false
			// maskClick: false → 点遮罩不关闭（必须点按钮；未传时保持既有行为）
			this.optMaskClick = opt.maskClick !== undefined
				? opt.maskClick !== false
				: this.maskClick !== false
			this.visible = true
			this.$emit('update:show', true)
			return new Promise(resolve => {
				this.lastResolve = resolve
			})
		},
		close() {
			this.visible = false
			this.$emit('update:show', false)
		},
		resolveAndClose(result) {
			this.selfClosed = true
			if (this.lastResolve) {
				this.lastResolve(result)
				this.lastResolve = null
			}
			this.close()
		},
		onConfirm() {
			this.$emit('confirm')
			this.resolveAndClose(true)
		},
		onCancel() {
			this.$emit('cancel')
			this.resolveAndClose(false)
		},
		// 遮罩点击 → 视为取消（不执行任何操作）
		onChange(e) {
			if (!e || e.show !== false) return
			if (this.selfClosed) return
			this.$emit('cancel')
			if (this.lastResolve) {
				this.lastResolve(false)
				this.lastResolve = null
			}
		}
	}
}
</script>

<style lang="less" scoped>

/* 弹窗层级需高于自定义 tabbar(999) 与 nav-bar(998) */
.uni-popup {
	z-index: 1000 !important;
}

.confirm-box {
	width: 561rpx; // 329px
	box-sizing: border-box;
	padding: 40rpx 30rpx 30rpx;
	background: #ffffff;
	border-radius: 14rpx; // 8px
	display: flex;
	flex-direction: column;
	align-items: center;

	.confirm-title {
		font-size: 31rpx; // 18px
		font-weight: 500;
		color: #000000;
		line-height: 44rpx;
		text-align: center;
	}

	.confirm-content {
		margin-top: 24rpx;
		font-size: 27rpx; // 16px
		color: #666666;
		line-height: 40rpx;
		text-align: center;
		word-break: break-all;
	}

	.confirm-btns {
		margin-top: 48rpx;
		display: flex;
		align-items: center;
		justify-content: space-evenly;
		width: 100%;
		box-sizing: border-box;

		.btn {
			width: 171rpx; // 100px
			height: 64rpx; // 42px
			border-radius: 48rpx; // 28px
			display: flex;
			align-items: center;
			justify-content: center;
			font-size: 27rpx;
			line-height: 1;
		}

		.btn-cancel {
			background: #ffffff;
			border: 1rpx solid #cccccc;
			color: #333333;
		}

		.btn-confirm {
			background: @mainColor;
			border: 1rpx solid @mainColor;
			color: #ffffff;
		}

		.btn-hover {
			opacity: 0.85;
		}
	}
}
</style>
