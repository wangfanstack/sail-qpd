<template>
	<view class="list-pd" >
		<view class="cell-pd">
			<view class="uni-uploader">
				<view class="uni-uploader-body">
					<view class="uni-uploader__files" >
						<block v-for="(image,index) in imageList" :key="index">
							<view class="uni-uploader__file">
								<view class="icon-shanchu" @tap="delect(index)">
									<image src="/static/img/delete.png" />
								</view>
								<image class="uni-uploader__img" :src="image" :data-src="image" @tap="previewImage" mode="aspectFill"></image>
							</view>
						</block>
						<view class="uni-uploader__input-box" style="background-color: #F7F7F7;" v-if="imageList.length<5">
							<image src="/static/img/camera1.png" />
							<text>添加照片</text>
							<view class="uni-uploader__input" @tap="chooseImage"></view>
						</view>
					</view>
				</view>
			</view>
		</view>
	</view>
</template>

<script>import { uploadFile } from '@/utils/uploadFile'


	var sourceType = [
		['camera'],
		['album'],
		['camera', 'album']
	]
	var sizeType = [
		['compressed'],
		['original'],
		['compressed', 'original']
	]

	export default {
	emits: [
		'upload',
	],

		data() {
			return {
				imageList: [],
				sourceTypeIndex: 2,
				sourceType: ['拍照', '相册', '拍照或相册'],
				sizeTypeIndex: 2,
				sizeType: ['压缩', '原图', '压缩或原图'],
				countIndex: 8,
				count: [1, 2, 3, 4, 5],
				// image_id:"",
				images: []
			}
		},

		methods: {
			login() {
				uni.navigateTo({
					url: "/pages/login/login"
				});
			},

			//上传图片
			/*accessToken	string	required		登录颁发的token
			upload_type	string	required|in:binary,base64		上传图片类型，支持图片二进制流，base64
			image	binary|string	required		图片文件内容,不能为空
			image_input_title	string	required		包括后缀名的图片标题,不能为空，如Bule.jpg, 图片上传后取图片文件的默认名
			image_type	string	required|in:complaints,aftersales,rate		图片类型, complaints 用户投诉商家图片, aftersales售后图片, rate 评价图片*/
			chooseImage: async function() {
				const _this = this;
				const token = uni.getStorageSync("token");

				if (!token || token === "") return this.login();
				if (this.imageList.length === 5) return;

				uni.chooseImage({
					sourceType: sourceType[this.sourceTypeIndex],
					sizeType: sizeType[this.sizeTypeIndex],
					count: 1,
					success: (res) => {
						uploadFile(res.tempFilePaths[0],'cts',0, (allpath, path) => {
							_this.imageList.push(allpath);
							_this.images.push(`${path},`)
							_this.$emit('upload', _this.imageList, _this.images.join(""), );
							uni.hideLoading();
							//  uni.showToast({title:'上传成功'})
						})
					}
				})
			},

			previewImage: function(e) {
				var current = e.target.dataset.src
				uni.previewImage({
					current: current,
					urls: this.imageList
				})
			},

			delect(index) {
				uni.showModal({
					title: '提示',
					content: '是否要删除该图片',
					success: (res) => {
						if (res.confirm) {
							this.imageList.splice(index, 1);
							// this.$emit('upload',this.imageList);
							this.images.splice(index, 1).join("");
							this.$emit('upload', this.imageList, this.images.join(""), );
						}
					}
				});
			},
		}
	}
</script>

<style>
	.uni-uploader__file {
		position: relative;
		width: 86px;
		height: 86px;
	}

	.uni-uploader__img {
		width: 86px;
		height: 86px;
    border-radius: 10px;
	}

	.icon-shanchu {
		position: absolute;
		right: -16upx;
		top: -8upx;
		z-index: 10;
		padding: 0 10upx;
	}

	.icon-shanchu image {
		background: #fff;
		width: 15px;
		height: 15px;
		border-radius: 50%;
	}

	.uni-uploader__input-box {
		position: relative;
		margin: 5px;
		width: 86px;
		height: 86px;
		border: none;
    border-radius: 10px;
	}

	.uni-uploader__input {
		position: absolute;
		z-index: 1;
		top: 0;
		left: 0;
		width: 100%;
		height: 100%;
		opacity: 0;
	}

	.uni-uploader__input-box image {
		width: 37px;
		height: 37px;
		display: block;
		margin: 15px auto 0;
	}

	.uni-uploader__input-box text {
		color: #999;
		font-size: 12px;
		display: block;
		text-align: center;
		line-height: 1.4;
		margin-top: 3px;
	}

	.uni-uploader__input-box:after,
	.uni-uploader__input-box:before {
		background-color: transparent !important;
	}
</style>
