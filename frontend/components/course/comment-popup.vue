<template>
	<!--
		评论输入弹窗（方案 §7.6；从底部弹出）
		- 星级必填（1~5）+ 文字 ≤500 字 + **图片 ≤3 张**（接口 `images` 为 path 数组，非必填）
		- 图片走项目通用上传 `$uploadFile(tempFilePath, 'cts', 0, success, fail, ext, onProgress)`，成功后拿相对路径 `path`
	-->
	<popup :show="show" type="bottom" @change="onChange">
		<view class="comment-popup" @click.stop>
			<view class="head">
				<text class="title">发表评论</text>
				<view class="close" @click="close"></view>
			</view>

			<view class="rate-row">
				<text class="label">课程评分</text>
				<star-rate :value="score" :size="44" :gap="14" :readonly="false" @change="onScoreChange" />
			</view>

			<view class="textarea-wrap">
				<textarea class="textarea" v-model="content" placeholder="说点什么吧…" placeholder-class="ph"
					maxlength="500" :show-confirm-bar="false" :auto-height="false" :adjust-position="true" />
				<text class="counter">{{ content.length }}/500</text>
			</view>

			<!-- 图片上传（最多 3 张） -->
			<view class="img-row">
				<view v-for="(img, index) in images" :key="index" class="img-item">
					<image class="img" :src="img.local || img.url" mode="aspectFill" @click="previewImage(index)" />
					<!-- 上传中：半透明遮罩 + 进度 -->
					<view v-if="!img.path" class="img-mask">
						<text>{{ img.progress >= 100 ? '处理中…' : img.progress + '%' }}</text>
					</view>
					<view class="img-del" @click.stop="removeImage(index)"></view>
				</view>
				<view v-if="images.length < maxImages" class="img-add" @click="chooseImage">
					<view class="plus"></view>
					<text>添加图片</text>
				</view>
			</view>
			<text class="img-tip">{{ images.length }}/{{ maxImages }}（选填，最多 3 张）</text>

			<view class="submit-btn" :class="{ 'is-disabled': submitting }" @click="onSubmit">
				<text>{{ submitting ? '提交中…' : '发表' }}</text>
			</view>
			<view class="safe-bottom"></view>
		</view>
	</popup>
</template>

<script>
	import StarRate from './star-rate.vue'
import { uploadFile } from '@/utils/uploadFile'

	const MAX_IMAGES = 3

	export default {
	emits: [
		'close',
		'submit',
		'update:show',
	],

		name: 'CourseCommentPopup',
		components: {
			StarRate
		},
		props: {
			show: {
				type: Boolean,
				default: false
			},
			submitting: {
				type: Boolean,
				default: false
			}
		},
		data() {
			return {
				score: 5,
				content: '',
				// [{ local, url, path, progress }]：path 为空表示仍在上传
				images: [],
				maxImages: MAX_IMAGES,
				selfClosed: false
			}
		},
		watch: {
			show(val) {
				if (val) {
					this.selfClosed = false
					this.score = 5
					this.content = ''
					this.images = []
				}
			}
		},
		methods: {
			onScoreChange(n) {
				this.score = n
			},
			// 选图（支持相册/拍照，压缩后上传）
			chooseImage() {
				const rest = MAX_IMAGES - this.images.length
				if (rest <= 0) return
				uni.chooseImage({
					count: rest,
					sizeType: ['compressed'],
					sourceType: ['album', 'camera'],
					success: (res) => {
						(res.tempFilePaths || []).forEach(p => this.uploadOne(p))
					}
				})
			},
			uploadOne(localPath) {
				if (this.images.length >= MAX_IMAGES) return
				const item = {
					local: localPath,
					url: '',
					path: '',
					progress: 0
				}
				this.images.push(item)
				const ext = (String(localPath).match(/\.[a-zA-Z0-9]+$/) || ['.png'])[0]
				uploadFile(
					localPath,
					'cts',
					0,
					(allpath, path) => {
						// 成功：填回相对路径（提交用）+ 完整地址（预览用）
						item.url = allpath
						item.path = path
						item.progress = 100
					},
					() => {
						this.removeImage(this.images.indexOf(item))
					},
					ext,
					(progress) => {
						item.progress = progress
					}
				)
			},
			removeImage(index) {
				if (index < 0) return
				this.images.splice(index, 1)
			},
			// 预览（已上传用远端地址，上传中或失败用本地临时路径）
			previewImage(index) {
				const urls = this.images.map(it => it.url || it.local)
				if (!urls.length) return
				uni.previewImage({
					urls: urls,
					current: index
				})
			},
			onSubmit() {
				if (this.submitting) return
				if (!this.score) {
					uni.showToast({ title: '请先评分', icon: 'none' })
					return
				}
				if (!this.content.trim()) {
					uni.showToast({ title: '请输入评论内容', icon: 'none' })
					return
				}
				if (this.images.some(it => !it.path)) {
					uni.showToast({ title: '图片上传中，请稍候', icon: 'none' })
					return
				}
				this.$emit('submit', {
					score: this.score,
					content: this.content.trim(),
					// 接口 images：图片相对路径数组（非必填，空数组则不传也无妨）
					images: this.images.map(it => it.path)
				})
			},
			close() {
				this.selfClosed = true
				this.$emit('update:show', false)
				this.$emit('close')
			},
			onChange(e) {
				if (!e || e.show !== false) return
				if (this.selfClosed) return
				this.$emit('update:show', false)
				this.$emit('close')
			}
		}
	}
</script>

<style lang="less" scoped>

	.uni-popup {
		z-index: 1001 !important;
	}

	.comment-popup {
		width: 100%;
		background: #ffffff;
		border-radius: 24rpx 24rpx 0 0;
		padding: 30rpx 30rpx 0;
		box-sizing: border-box;

		.head {
			display: flex;
			align-items: center;
			justify-content: center;
			position: relative;
			height: 60rpx;

			.title {
				font-size: 32rpx;
				font-weight: 500;
				color: #000000;
			}

			.close {
				position: absolute;
				right: 0;
				top: 50%;
				transform: translateY(-50%);
				width: 40rpx;
				height: 40rpx;

				&::before,
				&::after {
					content: '';
					position: absolute;
					left: 50%;
					top: 50%;
					width: 32rpx;
					height: 2rpx;
					background: #999999;
				}

				&::before {
					transform: translate(-50%, -50%) rotate(45deg);
				}

				&::after {
					transform: translate(-50%, -50%) rotate(-45deg);
				}
			}
		}

		.rate-row {
			display: flex;
			align-items: center;
			margin-top: 30rpx;

			.label {
				font-size: 28rpx;
				color: #333333;
				margin-right: 24rpx;
			}
		}

		.textarea-wrap {
			position: relative;
			margin-top: 24rpx;
			border-radius: 16rpx;
			background: #f8f7f7;
			padding: 20rpx;

			.textarea {
				width: 100%;
				height: 200rpx;
				font-size: 28rpx;
				color: #333333;
				line-height: 42rpx;
			}

			.counter {
				position: absolute;
				right: 20rpx;
				bottom: 12rpx;
				font-size: 22rpx;
				color: #999999;
			}
		}

		/* 图片上传 */
		.img-row {
			margin-top: 24rpx;
			display: flex;
			flex-wrap: wrap;

			.img-item {
				position: relative;
				width: 180rpx;
				height: 180rpx;
				margin: 0 18rpx 18rpx 0;
				border-radius: 12rpx;
				overflow: hidden;
				background: #f5f5f5;

				.img {
					display: block;
					width: 100%;
					height: 100%;
				}

				.img-mask {
					position: absolute;
					left: 0;
					top: 0;
					right: 0;
					bottom: 0;
					background: rgba(0, 0, 0, 0.35);
					display: flex;
					align-items: center;
					justify-content: center;

					text {
						font-size: 22rpx;
						color: #ffffff;
					}
				}

				/* 右上角删除（×） */
				.img-del {
					position: absolute;
					right: 0;
					top: 0;
					width: 44rpx;
					height: 44rpx;
					background: rgba(0, 0, 0, 0.45);
					border-radius: 0 0 0 12rpx;

					&::before,
					&::after {
						content: '';
						position: absolute;
						left: 50%;
						top: 50%;
						width: 22rpx;
						height: 2rpx;
						background: #ffffff;
					}

					&::before {
						transform: translate(-50%, -50%) rotate(45deg);
					}

					&::after {
						transform: translate(-50%, -50%) rotate(-45deg);
					}
				}
			}

			.img-add {
				width: 180rpx;
				height: 180rpx;
				margin: 0 18rpx 18rpx 0;
				border: 2rpx dashed #d9d9d9;
				border-radius: 12rpx;
				box-sizing: border-box;
				display: flex;
				flex-direction: column;
				align-items: center;
				justify-content: center;

				.plus {
					position: relative;
					width: 36rpx;
					height: 36rpx;
					margin-bottom: 10rpx;

					&::before,
					&::after {
						content: '';
						position: absolute;
						left: 50%;
						top: 50%;
						transform: translate(-50%, -50%);
						background: #cccccc;
					}

					&::before {
						width: 36rpx;
						height: 2rpx;
					}

					&::after {
						width: 2rpx;
						height: 36rpx;
					}
				}

				text {
					font-size: 22rpx;
					color: #999999;
				}
			}
		}

		.img-tip {
			display: block;
			margin-top: -6rpx;
			font-size: 22rpx;
			color: #999999;
		}

		.submit-btn {
			margin-top: 30rpx;
			height: 88rpx;
			border-radius: 44rpx;
			background: @mainColor;
			display: flex;
			align-items: center;
			justify-content: center;

			text {
				color: #ffffff;
				font-size: 30rpx;
				font-weight: 500;
			}

			&.is-disabled {
				opacity: 0.6;
			}
		}

		.safe-bottom {
			height: calc(30rpx + constant(safe-area-inset-bottom));
			height: calc(30rpx + env(safe-area-inset-bottom));
		}
	}
</style>
