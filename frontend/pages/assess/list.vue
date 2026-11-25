<template>
	<view class="or">
		<base-layout title="全部评价" :showLeft="true" @click-left="back">
			<view class="orT">
				<view class="orTI flex-1 tx-ct" :class="curIndex==itm.id?'mainColor':''"
					v-for="(itm, ind) in tabs" :key="ind" @click="choose(itm)">{{itm.title}}</view>
			</view>

			<view class="orD">
				<swiper class="orDI" :current="curIndex" @change="swiperChange" :duration="show?'300':'0'">
					<swiper-item v-for="(itm, ind) in tabs" :key="ind">
						<mescroll-item :i="ind" :index="curIndex" :goods_id="goods_id"
							v-if="curIndex==ind"></mescroll-item>
					</swiper-item>
				</swiper>
			</view>
		</base-layout>
	</view>
</template>

<script>
	import MescrollItem from "./mescroll.vue";

	export default {
		components: {
			MescrollItem
		},

		data() {
			return {
				tabs: [{
						title: "全部",
						id: 0,
					},
					{
						title: "好评",
						id: 1,
					},
					{
						title: "中评",
						id: 2,
					},
					{
						title: "差评",
						id: 3,
					},
					{
						title: "看图",
						id: 4,
					},
				],
				show: false,
				curIndex: 0,
				goods_id: "",
			}
		},

		onLoad(e) {
			e.index ? this.curIndex = e.index : this.curIndex = 0;
			this.goods_id = e.goods_id;
		},

		methods: {
			// 轮播菜单
			swiperChange(e) {
				this.choose(e.detail.current);
				this.show = true;
			},

			// 切换菜单
			choose(e) {
				if (!isNaN(parseInt(e))) {
					this.curIndex = e;
				} else {
					this.curIndex = e.id;
				}
				this.show = false;
			},

			back() {
				uni.navigateBack()
			},
		}
	}
</script>

<style lang="less">
	.or {
		height: 100%;
		overflow-y: hidden;

		.orT {
			background-color: #fff;
			display: flex;
			justify-content: space-around;
			align-items: center;
			border-radius: 0px 0px 15px 15px;

			.orTI {
				padding: 20rpx 0;
				color: #333;
			}
		}

		.orD {
			height: 100%;
			margin: 20rpx 0 0 0;

			.orDI {
				height: 100%;
			}
		}
	}
</style>
