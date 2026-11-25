<template>
	<mescroll-uni :down="downOption" :up="upOption" @up="upCallback" @init="mescrollInit">
		<view class="ae" v-for="(itm, ind) in list" :key="ind">
			<view class="aeI">
				<view class="aeIT">
					<view class="aeITImg"
						:style="{backgroundImage: 'url('+(itm.head_img?(itm.head_img.url?itm.head_img.url:'/static/my/head.png'):'/static/my/head.png')+')'}">
					</view>
					<view class="aeITB">
						<view class="sp-bw ag-ct">
							<view class="aeITBT">
								{{(itm.is_anony==1||!itm.username)?"匿名用户":(itm.username.substr(0, 2)+'****'+itm.username.substr(-1))}}
							</view>
							<view class="aeITBDR">{{itm.create_time}}</view>
						</view>

						<view class="aeITBD">
							<view class="aeITBDL">
								<image class="aeITBDLImg" v-for="(i, indx) in 5" :key="indx"
									:src="itm.score>=i?'/static/img/star_comment.png':'/static/img/star_comment_gray.png'" />
							</view>
							<!--							<view class="aeITBDR">{{itm.create_time}}</view>-->
						</view>
					</view>
				</view>
				<view class="aeIC">{{itm.comment}}</view>
				<view class="aeIB">
					<view class="aeIBImg" :style="{backgroundImage: item.image.url ? 'url('+item.image.url+'?x-oss-process=image/resize,l_400)' : ''}"
						v-for="(item, index) in itm.commentImage" :key="index" @click="check(itm.commentImage, index)">
					</view>
				</view>
				<view class="aeID" v-if="itm.reply">客服回复：{{itm.reply}}</view>
			</view>
		</view>
	</mescroll-uni>
</template>

<script>import { getRequest } from '@/utils/net'


	import {
		goodscommentlist
	} from "../../api/";

	export default {
		data() {
			return {
				mescroll: null, //mescroll实例对象
				downOption: {
					use: false, // 是否启用下拉刷新; 默认true
				},
				upOption: {
					textLoading: "加载中...",
					use: true, // 是否启用上拉加载; 默认true
					auto: true, // 是否在初始化完毕之后自动执行上拉加载的回调; 默认true
					page: {
						num: 0, // 当前页码,默认0,回调之前会加1,即callback(page)会从1开始
						size: 10 // 每页数据的数量
					},
					noMoreSize: 1, //如果列表已无数据,可设置列表的总数量要大于半页才显示无更多数据;避免列表数据过少(比如只有一条数据),显示无更多数据会不好看; 默认5
					empty: {
						tip: "暂无数据~", // 提示
						icon: "",
						use: true,
					}
				},
				list: [],
				popShow: false,
				popType: 0,
			}
		},

		props: {
			i: Number, // 每个tab页的专属下标
			index: { // 当前tab的下标
				type: Number,
				default () {
					return 0
				}
			},
			goods_id: "",
		},

		created() {
			if (uni.getStorageSync("token")) {
				this.getType(this.i)
				this.upOption.auto = true
			} else {
				this.upOption.auto = false
			}
		},

		watch: {
			// 监听下标的变化
			index(val) {
				if (uni.getStorageSync("token")) {
					this.getType(this.i);
				}
			},
		},

		methods: {
			getType(e) {
				if (e == 0) {
					this.type = 0;
				} else if (e == 1) {
					this.type = 1;
				} else if (e == 2) {
					this.type = 2;
				} else if (e == 3) {
					this.type = 3;
				} else if (e == 4) {
					this.type = 4;
				}
				if (this.mescroll) {
					this.list = []; //清空
					this.mescroll.resetUpScroll();
				}
			},

			mescrollInit(mescroll) {
				this.list = [],
					this.mescroll = mescroll;
			},

			//加载更多
			upCallback(page) {
				const param = {
					page: page.num,
					limit: page.size,
					type: this.type,
					goods_id: this.goods_id,
				};
				getRequest(goodscommentlist, param).then(res => {
					if (res.data.code === 0) {
						let arr = [];
						if (res.data.data) arr = res.data.data;
						if (page.num === 1) this.list = [];
						this.list = this.list.concat(arr);
						setTimeout(() => {
							this.$nextTick(() => {
								this.mescroll.endSuccess(arr.length)
							})
						}, 500)
					} else {
						uni.showToast({
							title: res.data.msg,
							icon: "none",
						});
					}
				});
			},

			// 预览图片
			check(list, ind) {
				let img_arr = [];
				list.map(item => {
					if (item.image && item.image.url) img_arr.push(item.image.url + "?x-oss-process=image/resize,l_600");
				})
				uni.previewImage({
					urls: img_arr,
					current: ind,
				});
			},
		},
	}
</script>
<style lang="less">
	.ae {
		margin-bottom: 18rpx;
		padding: 0 30rpx;
		background-color: #fff;

		.aeI {
			padding: 20rpx 0;

			/*border-bottom: 2rpx solid #f7f5f9;*/
			.aeIT {
				padding: 0 10rpx;
				display: flex;
				align-items: center;

				.aeITImg {
					width: 100rpx;
					height: 100rpx;
					background: no-repeat 50%;
					background-size: cover;
					border-radius: 50%;
				}

				.aeITB {
					margin: 0 0 0 20rpx;
					flex: 1;

					.aeITBT {}

					.aeITBD {
						display: flex;
						justify-content: space-between;
						align-items: center;

						.aeITBDL {
							.aeITBDLImg {
								width: 34rpx;
								height: 34rpx;
							}
						}

					}
				}
			}

			.aeITBDR {
				/*color: #afaeb1;*/
				font-size: 26rpx;
			}

			.aeIC {
				padding: 10rpx;
				word-break: break-all;
			}

			.aeIB {
				margin: 0 10rpx;
				/*padding: 10rpx 0;*/
				border-radius: 20rpx;
				display: flex;
				align-items: center;
				flex-wrap: wrap;

				.aeIBImg {
					flex-shrink: 0;
					width: 160rpx;
					height: 160rpx;
					margin: 0 10rpx 10rpx;
					background: no-repeat 50%;
					background-size: cover;
					border-radius: 12rpx;
				}
			}

			.aeID {
				padding: 20rpx 20rpx;
				color: #666;
				line-height: 1.5;
				background: #F3F3F3;
				border-radius: 8rpx;
				border: 1px solid #DFDFDF;
			}
		}
	}
</style>
