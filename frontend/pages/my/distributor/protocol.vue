<template>
	<view class="protocol-page">
		<nav-bar :title="title" background="#fff" @click-left="back">
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>
		<scroll-view class="content-scroll" scroll-y @scrolltolower="onScrollToBottom" :lower-threshold="60">
			<mp-html class="content" :content="content" />
		</scroll-view>
		<view class="bottom-bar">
			<view class="agree-btn" :class="{active: !alreadyAgreed && scrolledToBottom, done: alreadyAgreed}" @click="onAgree">
				{{ alreadyAgreed ? '已同意' : '我已阅读并同意' }}
			</view>
		</view>
	</view>
</template>

<script>
	import { articleText } from "../../../api/";
import { getRequest } from '@/utils/net'
	export default {
		data() {
			return {
				title: '',
				content: '',
				articleId: 6,
				scrolledToBottom: false,
				alreadyAgreed: false, // 是否已同意（缓存）
			}
		},
		onLoad(e) {
			this.articleId = e.id || 6;
			this.title = e.title ? decodeURIComponent(e.title) : '二级分销合作协议';
			// 读取缓存，判断是否已同意
			this.alreadyAgreed = uni.getStorageSync('distributor_agreed_' + this.articleId) || false;
			this.scrolledToBottom = this.alreadyAgreed;
			this.getInfo();
		},
		methods: {
			getInfo() {
				getRequest(articleText, { id: this.articleId }).then(res => {
					if (res.data.code == 0) {
						if (res.data.data && res.data.data.details) {
							let details = res.data.data.details;
							this.title = details.title ? details.title : this.title;
							this.content = details.content || '';
						}
					} else {
						uni.showToast({ title: res.data.message, icon: 'none' });
					}
				});
			},
			onScrollToBottom() {
				this.scrolledToBottom = true;
			},
			onAgree() {
				if (this.alreadyAgreed) {
					uni.navigateBack();
					return;
				}
				if (!this.scrolledToBottom) {
					uni.showToast({ title: '请先阅读完整内容', icon: 'none' });
					return;
				}
				// 缓存已同意状态
				uni.setStorageSync('distributor_agreed_' + this.articleId, true);
				uni.navigateBack();
			},
			back() {
				uni.navigateBack();
			},
		}
	}
</script>

<style lang="less">
	page {
		background: #f5f5f5;
	}

	.protocol-page {
		height: 100vh;
		display: flex;
		flex-direction: column;
		background: #f5f5f5;

		.content-scroll {
			flex: 1;
			min-height: 0;
			background: #fff;

			.content {
				padding: 24rpx 30rpx 40rpx;
				font-size: 28rpx;
				color: #454545;
				line-height: 44rpx;
				word-break: break-all;
			}
		}

		.bottom-bar {
			flex-shrink: 0;
			border-top: 1px solid #f2f2f7;
			background: #fff;
			padding: 12rpx 30rpx;
			padding-bottom: calc(12rpx + constant(safe-area-inset-bottom));
			padding-bottom: calc(12rpx + env(safe-area-inset-bottom));

			.agree-btn {
				height: 88rpx;
				border-radius: 44rpx;
				display: flex;
				align-items: center;
				justify-content: center;
				font-size: 30rpx;
				font-weight: 700;
				color: #fff;
				background: #cccccc;

				&.active {
					background-image: linear-gradient(90deg, #ff8345 0%, #ff5500 100%);
				}

				&.done {
					background: #e8e8e8;
					color: #999999;
				}
			}
		}
	}
</style>
