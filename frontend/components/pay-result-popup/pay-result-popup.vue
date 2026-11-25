<template>
    <!--
		收银台「支付结果」弹窗（统一承载 5 个状态，避免跳转第三方支付返回后的"无反馈真空期"）
		规范来源：components/course/confirm-popup.vue（禁止 uni.showModal，视觉统一走这套规格）
		用法：
			<pay-result-popup ref="payResult" @retry="..." @view-order="..." @close="..." />
			this.$refs.payResult.showLaunching()        // 即将拉起微信（不可关闭）
			this.$refs.payResult.showConfirming()       // 返回 APP 后轮询确认中（不可关闭）
			this.$refs.payResult.showSuccess('8.88')    // 支付成功（点遮罩不关，自动跳转由页面负责）
			this.$refs.payResult.showPending('8.88')    // 轮询结束仍未确认（可点遮罩关闭）
			this.$refs.payResult.showFailed('原因')      // 拉起失败（可点遮罩关闭）
			this.$refs.payResult.close()                // 程序关闭（不触发 close 事件）
	-->
    <popup :show="visible" type="center" :mask-click="maskClick" @change="onChange">
        <view class="pr-box">
            <view class="pr-icon" :class="'pr-icon--' + status">
                <view v-if="isLoading" class="pr-spinner"></view>
                <view v-else-if="status === 'success'" class="pr-check"></view>
                <text v-else class="pr-mark">!</text>
            </view>

            <view class="pr-title">{{ titleText }}</view>
            <view class="pr-desc" v-if="descText">{{ descText }}</view>
            <view class="pr-amount" v-if="status === 'success' && amount !== ''">¥{{ amount }}</view>

            <view class="pr-btns" v-if="hasButtons">
                <view class="pr-btn pr-btn--ghost" v-if="subText" hover-class="pr-btn--hover" @click.stop="onSub">
                    {{ subText }}
                </view>
                <view class="pr-btn pr-btn--primary" v-if="mainText" hover-class="pr-btn--hover" @click.stop="onMain">
                    {{ mainText }}
                </view>
            </view>
        </view>
    </popup>
</template>

<script>
export default {
    emits: ['retry', 'view-order', 'close'],
    name: 'PayResultPopup',
    data() {
        return {
            visible: false,
            // launching | confirming | success | pending | failed
            status: 'confirming',
            amount: '',
            reason: '',
            selfClosed: false // 区分「本组件主动关闭」与「用户点遮罩关闭」
        }
    },
    computed: {
        isLoading() {
            return this.status === 'launching' || this.status === 'confirming'
        },
        // 仅"可决策"的状态允许点遮罩关闭；确认中/拉起中必须停留在弹窗
        maskClick() {
            return this.status === 'pending' || this.status === 'failed'
        },
        titleText() {
            const map = {
                launching: '正在打开微信…',
                confirming: '正在确认支付结果',
                success: '支付成功',
                pending: '暂未查询到支付结果',
                failed: '支付未完成'
            }
            return map[this.status] || ''
        },
        descText() {
            if (this.status === 'launching') return '请在微信内完成支付'
            if (this.status === 'confirming') return '请稍候，正在核对，请勿关闭页面'
            if (this.status === 'pending') return '若您已完成支付，稍后会自动同步到订单'
            if (this.status === 'failed') return this.reason || '请重试或更换支付方式'
            return ''
        },
        hasButtons() {
            return this.status === 'success' || this.status === 'pending' || this.status === 'failed'
        },
        mainText() {
            if (this.status === 'success') return '查看订单'
            if (this.status === 'pending') return '重新查询'
            if (this.status === 'failed') return '重试'
            return ''
        },
        subText() {
            if (this.status === 'pending') return '查看订单'
            if (this.status === 'failed') return '取消'
            return ''
        }
    },
    methods: {
        // ===== 对外：状态切换 =====
        showLaunching() {
            this._open('launching')
        },
        showConfirming() {
            this._open('confirming')
        },
        showSuccess(amount) {
            this._open('success', amount)
        },
        showPending(amount) {
            this._open('pending', amount)
        },
        showFailed(reason) {
            this._open('failed', '', reason)
        },
        // 程序关闭（不触发 close 事件，避免页面误判为"用户主动关闭"）
        close() {
            this.selfClosed = true
            this.visible = false
        },
        isOpen() {
            return this.visible
        },
        getStatus() {
            return this.status
        },

        // ===== 内部 =====
        _open(status, amount, reason) {
            this.selfClosed = false
            this.status = status
            this.amount = amount !== undefined && amount !== null ? amount : ''
            this.reason = reason || ''
            this.visible = true
        },
        onMain() {
            // 成功 → 查看订单；pending → 重新查询；失败 → 重试
            if (this.status === 'success') return this.$emit('view-order')
            return this.$emit('retry')
        },
        onSub() {
            // pending → 查看订单；失败 → 取消（等同关闭，留在收银台）
            if (this.status === 'pending') return this.$emit('view-order')
            this.close()
            this.$emit('close', { user: true })
        },
        // 点遮罩关闭 → 视为"用户主动关闭"（页面据此退回"Toast + 回订单列表"的旧行为）
        onChange(e) {
            if (!e || e.show !== false) return
            if (this.selfClosed) {
                this.selfClosed = false
                return
            }
            this.visible = false
            this.$emit('close', { user: true })
        }
    }
}
</script>

<style lang="less" scoped>
/* 层级需高于自定义 tabbar(999) 与 nav-bar(998) */
.uni-popup {
    z-index: 1000 !important;
}

.pr-box {
    width: 561rpx;
    box-sizing: border-box;
    padding: 40rpx 30rpx 30rpx;
    background: #ffffff;
    border-radius: 14rpx;
    display: flex;
    flex-direction: column;
    align-items: center;
}

/* 状态图标 */
.pr-icon {
    width: 96rpx;
    height: 96rpx;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 8rpx;
}

.pr-icon--success {
    background: #52c41a;
}

.pr-icon--pending,
.pr-icon--failed {
    background: #f9a51d;
}

.pr-icon--launching,
.pr-icon--confirming {
    background: transparent;
}

.pr-spinner {
    width: 64rpx;
    height: 64rpx;
    border: 6rpx solid #f1f1f1;
    border-top-color: @mainColor;
    border-radius: 50%;
    animation: pr-rotate 0.8s linear infinite;
}

@keyframes pr-rotate {
    to {
        transform: rotate(360deg);
    }
}

.pr-check {
    width: 22rpx;
    height: 44rpx;
    border-right: 8rpx solid #ffffff;
    border-bottom: 8rpx solid #ffffff;
    transform: rotate(45deg) translate(-4rpx, -6rpx);
}

.pr-mark {
    color: #ffffff;
    font-size: 56rpx;
    font-weight: bold;
    line-height: 1;
}

.pr-title {
    font-size: 31rpx;
    font-weight: 500;
    color: #000000;
    line-height: 44rpx;
    text-align: center;
}

.pr-desc {
    margin-top: 16rpx;
    font-size: 27rpx;
    color: #666666;
    line-height: 40rpx;
    text-align: center;
    word-break: break-all;
}

.pr-amount {
    margin-top: 12rpx;
    font-size: 40rpx;
    font-weight: bold;
    color: #fa381f;
}

.pr-btns {
    margin-top: 48rpx;
    display: flex;
    align-items: center;
    justify-content: space-evenly;
    width: 100%;
    box-sizing: border-box;
}

.pr-btn {
    min-width: 171rpx;
    height: 64rpx;
    padding: 0 24rpx;
    box-sizing: border-box;
    border-radius: 48rpx;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 27rpx;
    line-height: 1;
}

.pr-btn--ghost {
    background: #ffffff;
    border: 1rpx solid #cccccc;
    color: #333333;
}

.pr-btn--primary {
    background: @mainColor;
    border: 1rpx solid @mainColor;
    color: #ffffff;
}

.pr-btn--hover {
    opacity: 0.85;
}
</style>
