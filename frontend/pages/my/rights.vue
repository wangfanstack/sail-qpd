<template>
	<!-- 页面十一：权益券（设计稿 1221_1260 未使用 / 1222_1399 已使用；方案第 15 章）
	     已拍板 B6：只做「未使用 / 已使用」两个 Tab，已作废(status=2)归入「已使用」；
	     卡片样式按设计稿还原：橙色渐变票券（上下半圆缺口 + 券码区虚线）+ 右上角状态角标，
	     已使用/已作废为白底 + 灰字（对应设计稿 1222_1399）。 -->
	<view class="rights-page">
		<nav-bar title="权益券" title-color="#000" background="#ffffff" @click-left="$back" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>

		<view class="tab-bar" :style="{ top: barH + 'px' }">
			<view v-for="(item, index) in tabs" :key="index" class="tab-item"
				:class="{ 'is-active': tabIndex === index }" @click="onTabChange(index)">
				<text>{{ item.label }}{{ item.count > 0 ? '(' + item.count + ')' : '' }}</text>
				<view v-if="tabIndex === index" class="tab-line"></view>
			</view>
		</view>

		<mescroll-uni :top="(barH + tabBarH) + 'px'" :down="downOption" :up="upOption" @init="mescrollInit"
			@up="upCallback">
			<view class="list-inner">
				<view v-for="(item, index) in list" :key="item.id || index" class="coupon-card"
					:class="{ 'is-used': !isValid(item) }">
					<!-- 上下两个半圆缺口（与页面同色；卡片 overflow:hidden 后只露出内半圆，形成票券剪裁） -->
					<view class="coupon-notch is-top"></view>
					<view class="coupon-notch is-bottom"></view>

					<!-- 左侧券图标（设计稿插图：未使用彩色 / 已使用灰） -->
					<image class="coupon-icon" :src="isValid(item) ? ICON_ACTIVE : ICON_USED" mode="aspectFit" />

					<!-- 券码区分隔虚线 -->
					<view class="coupon-split"></view>

					<!-- 右侧内容：名称 + 券码 + 复制 -->
					<view class="coupon-main">
						<text class="coupon-name">{{ couponName(item) }}</text>
						<view class="code-row">
							<text class="coupon-code">{{ codeText(item) }}</text>
							<text class="copy-btn" @click.stop="copyCode(item.code)">复制</text>
						</view>
					</view>

					<!-- 右上角状态角标 -->
					<text class="status-tag">{{ statusText(item.status) }}</text>
				</view>
			</view>
		</mescroll-uni>
	</view>
</template>

<script>
import { courseVoucherCount, courseVoucherList } from '@/api'
import { getRequest } from '@/utils/net'

// 设计稿导出的券图标（未使用彩色 / 已使用灰），见 static/rights/
const ICON_ACTIVE = '/static/rights/coupon-active.svg'
const ICON_USED = '/static/rights/coupon-used.svg'

export default {
	data() {
		return {
			ICON_ACTIVE,
			ICON_USED,
			barH: uni.getSystemInfoSync().statusBarHeight + 44,
			tabs: [{
				label: '未使用',
				count: 0
			}, {
				label: '已使用',
				count: 0
			}],
			tabIndex: 0,
			list: [],
			downOption: {
				use: false
			},
			upOption: {
				textLoading: '加载中...',
				use: true,
				auto: true,
				page: {
					num: 0,
					size: 10
				},
				noMoreSize: 1,
				empty: {
					use: true,
					icon: '',
					tip: '暂无权益券~'
				}
			},
			mescroll: null
		}
	},
	computed: {
		// 单位约定：系统度量（状态栏/nav 44px）用 px；设计尺寸用 rpx，混用时经 uni.upx2px 换算
		tabBarH() {
			return uni.upx2px(78) // Tab 行高度 78rpx
		}
	},
	onLoad() {
		if (!uni.getStorageSync('token')) {
			uni.navigateTo({ url: '/pages/login/login' })
			return
		}
		this.getCount()
	},
	methods: {
		mescrollInit(mescroll) {
			this.mescroll = mescroll
		},
		getCount() {
			getRequest(courseVoucherCount).then(res => {
				if (res.data.code !== 0) return
				const data = res.data.data || {}
				this.tabs[0].count = parseInt(data.valid_count) || 0
				// 已使用 = 已使用 + 已作废（B6）
				this.tabs[1].count = (parseInt(data.used_count) || 0) + (parseInt(data.invalid_count) || 0)
			})
		},
		upCallback(page) {
			if (this.tabIndex === 0) {
				this.fetchPage(0, page)
			} else {
				// 「已使用」= status 1 + status 2 两次请求合并（接口 status 为单值筛选）
				Promise.all([
					this.fetchList(1, page),
					this.fetchList(2, page)
				]).then(([used, invalid]) => {
					const arr = used.concat(invalid)
					if (page.num === 1) this.list = []
					this.list = this.list.concat(arr)
					setTimeout(() => {
						this.mescroll.endSuccess(arr.length)
					}, 50)
				}).catch(() => {
					setTimeout(() => {
						this.mescroll.endSuccess(0)
					}, 50)
				})
			}
		},
		fetchPage(status, page) {
			this.fetchList(status, page).then(arr => {
				if (page.num === 1) this.list = []
				this.list = this.list.concat(arr)
				setTimeout(() => {
					this.mescroll.endSuccess(arr.length)
				}, 50)
			}).catch(() => {
				setTimeout(() => {
					this.mescroll.endSuccess(0)
				}, 50)
			})
		},
		fetchList(status, page) {
			return new Promise(resolve => {
				getRequest(courseVoucherList, {
					status: status,
					page: page.num,
					limit: page.size
				}).then(res => {
					if (res.data.code !== 0) return resolve([])
					resolve((res.data.data && res.data.data.list) || [])
				}).catch(() => resolve([]))
			})
		},
		onTabChange(index) {
			if (this.tabIndex === index) return
			this.tabIndex = index
			this.list = []
			this.mescroll.resetUpScroll()
		},
		// 未使用（status=0）为「有效」态：橙卡 + 可复制；已使用/已作废为灰态（设计稿 1222_1399）
		isValid(item) {
			return parseInt(item.status) === 0
		},
		couponName(item) {
			return item.goods_name || item.package_name || '权益券'
		},
		statusText(status) {
			const s = parseInt(status)
			if (s === 0) return '未使用'
			if (s === 1) return '已使用'
			return '已作废'
		},
		// 券码展示（对照设计稿两张卡）：
		// - 纯数字串号（如 8888 7777 7777 666）→ 每 4 位加空格
		// - 其它券码（如 YT348382934）→ 加「券码：」前缀
		codeText(item) {
			const str = String((item && item.code) || '')
			if (!str) return ''
			if (/^\d{8,}$/.test(str)) return str.replace(/(.{4})/g, '$1 ').trim()
			return '券码：' + str
		},
		copyCode(code) {
			if (!code) return
			uni.setClipboardData({
				data: String(code),
				success: () => {
					uni.showToast({ title: '已复制', icon: 'none' })
				}
			})
		}
	}
}
</script>

<style lang="less" scoped>

.rights-page {
	min-height: 100vh;
	background: #f5f5f5;
}

.tab-bar {
	position: fixed;
	left: 0;
	right: 0;
	height: 78rpx;
	background: #ffffff;
	display: flex;
	align-items: center;
	z-index: 20;

	.tab-item {
		position: relative;
		flex: 1;
		height: 100%;
		display: flex;
		align-items: center;
		justify-content: center;

		text {
			font-size: 28rpx;
			font-weight: 500;
			color: #666666;
		}

		&.is-active {
			text {
				color: @mainColor;
			}
		}

		/* 设计稿：55×4px 圆角条（≈94×7rpx），距 Tab 行底部 4px */
		.tab-line {
			position: absolute;
			left: 50%;
			bottom: 8rpx;
			transform: translateX(-50%);
			width: 94rpx;
			height: 7rpx;
			border-radius: 4rpx;
			background: @mainColor;
		}
	}
}

.list-inner {
	// 设计稿：左右 20px、卡片间距 26px、Tab 行下 40px
	padding: 68rpx 34rpx 40rpx;
}

/* 券卡片：设计稿为票券形状（408×108 的 SVG 折算）
	   - 未使用：橙色渐变底 + 白/浅橙字 + 橙黄角标
	   - 已使用/已作废：白底 + 灰字 + 灰角标 */
.coupon-card {
	position: relative;
	min-height: 171rpx; // 100px
	box-sizing: border-box;
	border-radius: 14rpx; // 8px
	margin-bottom: 44rpx; // 26px
	overflow: hidden;
	background: linear-gradient(90deg, #FA6612 0%, #FC4F62 100%);
	box-shadow: 0 4rpx 8rpx rgba(0, 0, 0, 0.11);

	/* 上下半圆缺口：圆心正好落在卡片上下边缘（x=98.5px）→ 卡片 overflow:hidden 后只露出内半圆 */
	.coupon-notch {
		position: absolute;
		left: 152rpx;
		z-index: 3;
		width: 32rpx; // 半径 9.5px
		height: 32rpx;
		border-radius: 50%;
		background: #f5f5f5; // 与页面底色一致

		&.is-top {
			top: -16rpx;
		}

		&.is-bottom {
			bottom: -16rpx;
		}
	}

	/* 左侧券图标：66×66px，垂直居中 */
	.coupon-icon {
		position: absolute;
		left: 19rpx;
		top: 50%;
		margin-top: -56rpx;
		width: 112rpx;
		height: 112rpx;
	}

	/* 券码区分隔虚线：贯穿到缺口中线，上下各留 11px */
	.coupon-split {
		position: absolute;
		left: 168rpx;
		top: 19rpx;
		bottom: 19rpx;
		border-left: 2rpx dashed #d9d9d9;
	}

	.coupon-main {
		position: absolute;
		left: 210rpx; // 设计稿 x=114px（相对卡片左边 110px）
		right: 31rpx;
		top: 36rpx; // 设计稿 y=22px
	}

	.coupon-name {
		display: block;
		font-size: 30rpx; // 18px
		font-weight: 500;
		color: #ffffff;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}

	.code-row {
		margin-top: 10rpx;
		display: flex;
		align-items: center;
		justify-content: space-between;
	}

	.coupon-code {
		flex: 1;
		min-width: 0;
		font-size: 28rpx; // 16px
		color: #FFDEA9;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}

	/* 复制：设计稿为白描边胶囊 60×30px */
	.copy-btn {
		flex-shrink: 0;
		margin-left: 16rpx;
		width: 102rpx;
		height: 52rpx;
		box-sizing: border-box;
		border: 2rpx solid #ffffff;
		border-radius: 26rpx;
		display: flex;
		align-items: center;
		justify-content: center;
		font-size: 28rpx;
		color: #ffffff;
	}

	/* 右上角状态角标：右上/左下圆角（设计稿 55×20px、#FDAB34） */
	.status-tag {
		position: absolute;
		right: 0;
		top: 0;
		z-index: 2;
		height: 44rpx;
		padding: 0 16rpx;
		box-sizing: border-box;
		border-top-right-radius: 14rpx;
		border-bottom-left-radius: 14rpx;
		background: #FDAB34;
		color: #ffffff;
		font-size: 28rpx; // 14px
		line-height: 40rpx;
		text-align: center;
	}

	/* 已使用 / 已作废：白底 + 灰字（设计稿 1222_1399） */
	&.is-used {
		background: #ffffff;

		.coupon-name,
		.coupon-code {
			color: #cccccc;
		}

		.copy-btn {
			border-color: #cccccc;
			color: #cccccc;
		}

		.status-tag {
			background: #d9d9d9;
		}
	}
}
</style>
