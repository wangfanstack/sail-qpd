<template>
	<!-- 页面六：课程订单详情（设计稿 1415_1831；方案第 10 章）
	     kind=order → course 为对象；kind=redeem → course 为数组（统一按数组渲染多行） -->
	<view class="course-order-detail">
		<nav-bar title="订单详情" title-color="#000" background="#ffffff" @click-left="$back" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>

		<!-- 状态区：文案取展示态（display_status_name，回退 status_name） -->
		<view class="status-area" :class="statusClass">
			<view class="status-icon" v-if="ds === 1">
				<view class="check-mark"></view>
			</view>
			<text class="status-text">{{ displayStatusText(detail) || '-' }}</text>
			<!-- 线下支付凭据审核失败原因（仅 audit_status=2 时有值）：单行居中，多行左对齐 -->
			<text v-if="auditFailReason(detail)" id="statusReason" class="status-reason"
				:class="{ 'is-left': reasonMultiline }">原因：{{ auditFailReason(detail) }}</text>
		</view>

		<!-- 课程列表（点击某行课程 → 课程详情） -->
		<view class="card course-card">
			<view v-for="(course, index) in courseList" :key="index" class="course-row"
				hover-class="course-row-hover" @click="goCourse(course)">
				<image class="c-cover" :src="coverUrl(course)" mode="aspectFill" />
				<view class="c-info">
					<text class="c-title">{{ course.title }}</text>
					<view class="c-tags">
						<view v-if="parseInt(course.lesson_count) > 0" class="tag">{{ course.lesson_count }}课时</view>
						<text v-if="course.category_name" class="tag">{{ course.category_name }}</text>
					</view>
				</view>
				<view class="c-right">
					<!-- <text class="c-num">×1</text> -->
					<text class="c-price">￥{{ course.price }}</text>
				</view>
			</view>
			<view class="total-row">
				<text class="total-text">共{{ courseList.length }}份 合计：<text class="total-price">￥{{ detail.amount
						}}</text></text>
			</view>
		</view>

		<!-- 订单信息 -->
		<view class="card info-card">
			<view class="info-row">
				<text class="label">订单编号</text>
				<view class="value-wrap">
					<text class="value">{{ detail.order_sn }}</text>
					<text class="copy" @click="copySn">复制</text>
				</view>
			</view>
			<view class="info-row">
				<text class="label">支付方式</text>
				<view class="value-wrap">
					<text class="value">{{ payDisplayName }}</text>
					<!-- 有支付记录时展示「查看」，点击弹出支付记录（与商城订单详情一致） -->
					<text v-if="payInfoList.length" class="pay-records-link" @click="openPayRecord">查看</text>
				</view>
			</view>
			<view class="info-row">
				<text class="label">下单时间</text>
				<text class="value">{{ formatTime(detail.create_time) }}</text>
			</view>
			<view class="info-divider"></view>
			<view class="info-row">
				<text class="label">应付总价</text>
				<text class="value price">￥{{ detail.amount }}</text>
			</view>
			<!-- 仅「已支付」显示已付款（原 status===3 已关闭也显示，属既有缺陷，本次修正） -->
			<view v-if="ds === 1" class="info-row is-paid">
				<text class="paid-label">已付款：</text>
				<text class="paid-price">￥{{ detail.amount }}</text>
			</view>
		</view>

		<view class="page-bottom-space"></view>

		<!-- 底部按钮（与列表一致，规则见 utils/courseOrderStatus）：
		     待支付/待上传凭据 → 取消 + 去支付；审核失败 → 取消 + 重新支付；审核中 → 无；已取消/已关闭 → 删除 -->
		<view class="bottom-bar" v-if="showButtons">
			<view v-if="isCancellable(detail)" class="btn btn-line" @click="onCancel">取消订单</view>
			<view v-if="isPayable(detail)" class="btn btn-main" @click="onPay">{{ payBtnText(detail) }}</view>
			<view v-if="isDeletable(detail)" class="btn btn-line" @click="onDelete">删除订单</view>
		</view>

		<!-- 支付记录弹窗（字段口径见接口文档 §4.4 pay_info[]） -->
		<popup :show="payRecordVisible" type="center" @change="onPayRecordChange">
			<view class="pay-records">
				<view class="pay-records-title">支付详情</view>
				<scroll-view class="pay-records-scroll" scroll-y>
					<view class="pay-record-card" v-for="(p, i) in payInfoList" :key="i">
						<view class="pay-record-row" v-if="p.paycode" @click="copyPaycode(p.paycode)">
							<text class="pay-record-label">识别码</text>
							<text class="pay-record-value">{{ p.paycode }}</text>
							<image src="/static/image/copy1.png" class="copy-icon" />
						</view>
						<view class="pay-record-row">
							<text class="pay-record-label">支付方式</text>
							<text class="pay-record-value">{{ p.payment_name || '-' }}</text>
						</view>
						<view class="pay-record-row">
							<text class="pay-record-label">金额</text>
							<text class="pay-record-value">￥{{ p.amount }}（{{ p.status_name || '-' }}）</text>
						</view>
						<view class="pay-record-row">
							<text class="pay-record-label">提交时间</text>
							<text class="pay-record-value">{{ formatTime(p.create_time) }}</text>
						</view>
						<view class="pay-record-row" v-if="Number(p.status) === 5 && p.about">
							<text class="pay-record-label">审核意见</text>
							<text class="pay-record-value">{{ p.about }}</text>
						</view>
						<view class="pay-record-row" v-if="p.voucher">
							<text class="pay-record-label">支付凭证</text>
							<image class="pay-record-voucher" :src="voucherUrl(p.voucher)" mode="aspectFit"
								@click="previewVoucher(p.voucher)" />
						</view>
					</view>
					<view class="pay-record-empty" v-if="!payInfoList.length">暂无支付记录</view>
				</scroll-view>
				<view class="pay-records-btn" @click="payRecordVisible = false">关闭</view>
			</view>
		</popup>

		<confirm-popup ref="confirm" />
	</view>
</template>

<script>
import { courseOrderCancel, courseOrderDelete, courseOrderDetail } from '@/api'
import ConfirmPopup from '@/components/course/confirm-popup.vue'
// 展示态与按钮规则的单一来源（与列表页共用，见接口文档 §4.2.1）
import {
	displayStatus,
	displayStatusText,
	statusThemeClass,
	auditFailReason,
	isCancellable,
	isPayable,
	isDeletable,
	payBtnText,
	orderActions
} from '@/utils/courseOrderStatus'
// 支付凭据等相对路径图片拼完整地址（与 pages/order/detail.vue 同口径）
import env from '@/config/env'
import { getRequest, postRequest } from '@/utils/net'

export default {
	components: {
		ConfirmPopup
	},
	data() {
		return {
			orderSn: '',
			detail: {},
			payRecordVisible: false, // 支付记录弹窗
			reasonMultiline: false // 审核失败原因是否多行（多行改左对齐）
		}
	},
	computed: {
		courseList() {
			if (!this.detail.course) return []
			return Array.isArray(this.detail.course) ? this.detail.course : [this.detail.course]
		},
		// 展示态（0待支付/1已支付/2已取消/3已关闭/10审核中/11审核失败/12待上传凭据）
		ds() {
			return displayStatus(this.detail)
		},
		showButtons() {
			return orderActions(this.detail).length > 0
		},
		statusClass() {
			return statusThemeClass(this.detail)
		},
		// 支付记录列表（接口文档 §4.4：pay_info 为数组；兼容后端返回单对象）
		payInfoList() {
			const info = this.detail.pay_info
			if (Array.isArray(info)) return info
			return info ? [info] : []
		},
		// 支付方式显示名：优先取「最新一条支付记录」的支付方式
		// （已支付 / 审核中 / 审核失败 / 待上传凭据时，订单级 payment 常仍为「未支付」，不足以反映实际支付渠道）
		payDisplayName() {
			const first = this.payInfoList[0]
			if (first && first.payment_name) return first.payment_name
			return this.detail.payment || '-'
		}
	},
	onLoad(options) {
		this.orderSn = (options && options.order_sn) || ''
		this.getDetail()
	},
	onShow() {
		// 从收银台返回时刷新状态
		if (this.orderSn) this.getDetail()
	},
	methods: {
		getDetail() {
			if (!this.orderSn) return
			getRequest(courseOrderDetail, { order_sn: this.orderSn }).then(res => {
				if (res.data.code !== 0) {
					uni.showToast({ title: res.data.msg || '订单不存在', icon: 'none' })
					return
				}
				this.detail = res.data.data || {}
				// 审核失败原因渲染后量一次行数（单行居中 / 多行左对齐）
				this.measureReasonLines()
			})
		},
		// 审核失败原因是否为多行：单行行高与 .status-reason 的 line-height(38rpx) 一致
		measureReasonLines() {
			this.reasonMultiline = false
			this.$nextTick(() => {
				if (!this.auditFailReason(this.detail)) return
				uni.createSelectorQuery().in(this).select('#statusReason').boundingClientRect(rect => {
					if (!rect) return
					this.reasonMultiline = rect.height > uni.upx2px(38) * 1.5
				}).exec()
			})
		},
		coverUrl(course) {
			const cover = course.cover_image || {}
			return cover.url || ''
		},
		// 点击订单里的某门课程 → 课程详情
		// 课程ID 取订单接口课程摘要的 id（§4.4 course[].id）；course_id 为兼容命名
		goCourse(course) {
			const id = course && (course.id || course.course_id)
			if (!id) return
			uni.navigateTo({ url: `/pages/course/detail?id=${id}` })
		},
		copySn() {
			if (!this.detail.order_sn) return
			uni.setClipboardData({
				data: String(this.detail.order_sn),
				success: () => {
					uni.showToast({ title: '已复制', icon: 'none' })
				}
			})
		},
		onCancel() {
			this.$refs.confirm.open({
				title: '温馨提示',
				content: '确定取消该订单吗？'
			}).then(ok => {
				if (!ok) return
				postRequest(courseOrderCancel, { order_sn: this.orderSn }).then(res => {
					if (res.data.code !== 0) {
						uni.showToast({ title: res.data.msg, icon: 'none' })
						return
					}
					uni.showToast({ title: '已取消', icon: 'none' })
					this.getDetail()
				})
			})
		},
		onDelete() {
			this.$refs.confirm.open({
				title: '温馨提示',
				content: '确定删除该订单吗？'
			}).then(ok => {
				if (!ok) return
				postRequest(courseOrderDelete, { order_sn: this.orderSn }).then(res => {
					if (res.data.code !== 0) {
						uni.showToast({ title: res.data.msg, icon: 'none' })
						return
					}
					uni.showToast({ title: '已删除', icon: 'none' })
					setTimeout(() => {
						uni.navigateBack()
					}, 600)
				})
			})
		},
		onPay() {
			// 待支付 / 待上传支付凭据 / 审核失败统一走收银台，由用户自选支付方式
			// （待上传凭据不强绑「继续上传凭证」，允许换成微信/支付宝等其它方式）
			uni.navigateTo({
				url: `/pages/payment/payment?order_sn=${this.orderSn}&price=${this.detail.amount}&area_code=course`
			})
		},
		// ===== 展示态与按钮（统一走 utils/courseOrderStatus，列表/详情同一口径）=====
		displayStatusText,
		statusThemeClass,
		auditFailReason,
		isCancellable,
		isPayable,
		isDeletable,
		payBtnText,
		// ===== 支付记录弹窗（与商城订单详情一致）=====
		openPayRecord() {
			this.payRecordVisible = true
		},
		// 遮罩关闭（u-popup change 事件 e={show:false}）
		onPayRecordChange(e) {
			if (e && e.show === false) this.payRecordVisible = false
		},
		// 支付凭据相对路径 → 完整地址
		voucherUrl(path) {
			if (!path) return ''
			if (/^https?:\/\//.test(path)) return path
			return env.baseUrl + path
		},
		previewVoucher(path) {
			const url = this.voucherUrl(path)
			if (!url) return
			uni.previewImage({ urls: [url] })
		},
		copyPaycode(code) {
			if (!code) return
			uni.setClipboardData({
				data: String(code),
				success: () => {
					uni.showToast({ title: '已复制', icon: 'none' })
				}
			})
		},
		formatTime(ms) {
			const t = parseInt(ms) || 0
			if (!t) return '-'
			const d = new Date(t)
			const pad = n => (n < 10 ? '0' + n : n)
			return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`
		}
	}
}
</script>

<style lang="less" scoped>

.course-order-detail {
	min-height: 100vh;
	background: #f5f5f5;
}

.status-area {
	padding: 40rpx 30rpx 60rpx;
	display: flex;
	flex-direction: column;
	align-items: center;
	background: linear-gradient(180deg, #d0eef8 0%, #f5f5f5 100%);

	.status-icon {
		width: 82rpx;
		height: 82rpx;
		border-radius: 50%;
		background: #ffffff;
		display: flex;
		align-items: center;
		justify-content: center;

		.check-mark {
			width: 26rpx;
			height: 14rpx;
			border-left: 5rpx solid #52c41a;
			border-bottom: 5rpx solid #52c41a;
			transform: rotate(-45deg) translateY(-2rpx);
		}
	}

	.status-text {
		margin-top: 20rpx;
		font-size: 41rpx; // 24px
		font-weight: 500;
		color: @mainColor;
	}

	/* 线下支付凭据审核失败原因：默认居中，超过 1 行由 measureReasonLines 置为左对齐 */
	.status-reason {
		margin-top: 16rpx;
		font-size: 26rpx;
		line-height: 38rpx;
		color: #f5222d;
		text-align: center;
		word-break: break-all;

		&.is-left {
			text-align: left;
		}
	}

	&.is-cancel {
		.status-text {
			color: #999999;
		}

		.check-mark {
			border-color: #999999;
		}
	}

	&.is-auditing {
		.status-text {
			color: #fa8c16;
		}
	}

	&.is-fail {
		.status-text {
			color: #f5222d;
		}
	}

	&.is-upload {
		.status-text {
			color: #1989fa;
		}
	}
}

.card {
	margin: 0 30rpx 24rpx;
	background: #ffffff;
	border-radius: 14rpx;
	padding: 24rpx;
}

.course-row {
	display: flex;
	align-items: flex-start;
	padding: 12rpx 0;

	/* 点击态：课程行可进入课程详情 */
	&.course-row-hover {
		opacity: 0.6;
	}

	.c-cover {
		width: 171rpx;
		height: 171rpx;
		border-radius: 14rpx;
		flex-shrink: 0;
		background: #f5f5f5;
	}

	.c-info {
		flex: 1;
		margin-left: 22rpx;
		min-width: 0;

		.c-title {
			font-size: 28rpx;
			font-weight: 500;
			color: #333333;
			// line-height: 40rpx;
			display: -webkit-box;
			-webkit-line-clamp: 2;
			-webkit-box-orient: vertical;
			overflow: hidden;
		}

		.c-tags {
			margin-top: 10rpx;
			display: flex;
			align-items: center;

			.tag {
				padding: 2rpx 10rpx;
				background: #f8f7f7;
				border-radius: 7rpx;
				font-size: 24rpx;
				color: #666666;
				margin-right: 10rpx;
			}

		}
	}

	.c-right {
		display: flex;
		flex-direction: column;
		align-items: flex-end;
		flex-shrink: 0;
		margin-left: 12rpx;

		.c-num {
			font-size: 24rpx;
			color: #999999;
		}

		.c-price {
			// margin-top: 10rpx;
			font-size: 28rpx;
			// color: @mainColor;
		}
	}
}

.total-row {
	display: flex;
	justify-content: flex-end;
	padding-top: 20rpx;
	border-top: 1rpx solid #f7f7f7;

	.total-text {
		font-size: 28rpx;
		color: #666666;

		.total-price {
			font-size: 34rpx;
			color: @priceColor;
		}
	}
}

.info-card {
	.info-row {
		display: flex;
		align-items: center;
		justify-content: space-between;
		padding: 16rpx 0;

		.label {
			font-size: 28rpx;
			color: #666666;
			flex-shrink: 0;
		}

		.value-wrap {
			display: flex;
			align-items: center;

			/* 支付记录查看入口（样式与商城订单详情一致） */
			.pay-records-link {
				margin-left: 16rpx;
				font-size: 26rpx;
				color: #1989fa;
				text-decoration: underline;
			}
		}

		.value {
			font-size: 28rpx;
			color: #333333;
			word-break: break-all;
			text-align: right;

			&.price {
				font-size: 34rpx;
				color: #000000;
			}
		}

		.copy {
			margin-left: 16rpx;
			font-size: 26rpx;
			color: #333333;
		}

		/* 已付款：标签 + 金额整体右对齐（金额列与「应付总价」右对齐，金额橙色） */
		&.is-paid {
			justify-content: flex-end;

			.paid-label {
				font-size: 28rpx;
				color: #666666;
			}

			.paid-price {
				font-size: 34rpx;
				color: @mainColor;
			}
		}
	}

	.info-divider {
		height: 1rpx;
		background: #eeeeee;
		margin: 8rpx 0;
	}
}

.page-bottom-space {
	height: 140rpx;
}

.bottom-bar {
	position: fixed;
	left: 0;
	right: 0;
	bottom: 0;
	height: 104rpx;
	padding-bottom: constant(safe-area-inset-bottom);
	padding-bottom: env(safe-area-inset-bottom);
	background: #ffffff;
	border-top: 1rpx solid #eeeeee;
	display: flex;
	align-items: center;
	justify-content: flex-end;
	padding-right: 30rpx;
	box-sizing: content-box;
	z-index: 30;

	.btn {
		margin-left: 20rpx;
		min-width: 160rpx;
		height: 64rpx;
		padding: 0 26rpx;
		border-radius: 32rpx;
		display: flex;
		align-items: center;
		justify-content: center;
		font-size: 28rpx;
		box-sizing: border-box;
	}

	.btn-line {
		border: 1rpx solid #666666;
		color: #666666;
	}

	.btn-main {
		background: @mainColor;
		color: #ffffff;
	}
}

/* ===== 支付记录弹窗（视觉与商城订单详情「支付详情」一致）===== */
.pay-records {
	width: 620rpx;
	background: #ffffff;
	border-radius: 24rpx;
	overflow: hidden;

	.pay-records-title {
		padding: 26rpx 0;
		text-align: center;
		font-size: 32rpx;
		font-weight: 600;
		color: #333333;
		border-bottom: 1rpx solid #f0f0f0;
	}

	.pay-records-scroll {
		max-height: 640rpx;
		padding: 0 24rpx;
		box-sizing: border-box;
		margin: 22rpx 0;
	}

	.pay-record-card {
		background: #f9f9f9;
		border-radius: 16rpx;
		padding: 20rpx 24rpx;
		margin-bottom: 20rpx;

		&:last-child {
			margin-bottom: 0;
		}

		.pay-record-row {
			display: flex;
			align-items: center;
			padding: 4rpx 0;
			font-size: 26rpx;

			.pay-record-label {
				flex-shrink: 0;
				width: 130rpx;
				color: #999999;
			}

			.pay-record-value {
				flex: 1;
				color: #333333;
				word-break: break-all;
			}

			.pay-record-voucher {
				width: 200rpx;
				height: 200rpx;
				border-radius: 8rpx;
			}

			.copy-icon {
				width: 28rpx;
				height: 28rpx;
				margin-left: 10rpx;
				flex-shrink: 0;
			}
		}
	}

	.pay-record-empty {
		padding: 40rpx 0;
		text-align: center;
		font-size: 26rpx;
		color: #999999;
	}

	.pay-records-btn {
		padding: 22rpx 0;
		text-align: center;
		font-size: 30rpx;
		color: #ffffff;
		background: @mainColor;
	}
}

/* 弹窗层级需高于自定义 tabbar(999) 与 nav-bar(998) */
.uni-popup {
	z-index: 1000 !important;
}
</style>
