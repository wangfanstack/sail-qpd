<template>
	<mescroll-uni :fixed="false" :down="downOption" :up="upOption" @up="upCallback" @init="mescrollInit">
		<view class="bodys">
			<view class="boxs" v-for="(itms, inds) in list" :key="inds">
        <view class="box-t">
          <view class="left">
            会员UID：{{itms.username}}
          </view>
          <view></view>
          <!--订单状态status:'订单状态（0未付款 1已付款待审核 2已付款待发货 3已发货 4已收货）-->
          <view class="u-p-r-20" :class="statusColor(itms)">
            {{itms.used_name}}（{{statusText(itms)}}）
          </view>
        </view>
				<view class="box-c"
					@click="go('/pages/store/mOrderInfo?id=' + itms.id)+'type='">
					<view class="top" v-for="(itm, ind) in itms.orderGoods" :key="ind">
						<view class="top-l cover-img" :style="{backgroundImage: 'url('+$goodsImgMt(itm.goods_image)+')'}">
						</view>

						<view class="top-r">
							<view class="left">
								<view class="txt-t">{{itm.goods_name}}</view>
								<view class="txt-c flex-1">{{itm.key_name}}</view>

                <view class="u-flex u-m-t-10">
                  <text  class="pro-dre-coin" v-if="itm.pv_v&&itm.pv_v>0">PV {{parseFloat(itm.pv_v)}}</text>
                </view>
							</view>
							<view class="right ">
								<view class="txt-t tx-nowarp">¥{{parseFloat(itm.price)}}</view>
								<text class="txt-c" v-if="parseFloat(itm.market_price) > parseFloat(itm.price)">
									¥{{parseFloat(itm.market_price)}}</text>
								<view class="txt-d">x{{itm.quantity}}</view>
							</view>
						</view>
					</view>
          <view class="box-t">
            <view>{{itms.create_time}}</view>
            <view>
              共{{itms.quantity}}件商品 合计:
              <text class="u-price-color uni-bold u-font-30 u-m-l-10 u-m-r-10">
                ¥{{parseFloat(itms.total)}}
              </text>
              <text v-if="itms.postage_type==1">(含运费¥{{itms.postage_type}})</text>
            </view>
          </view>
        </view>

        <view v-if="itms.used == 0" style="border-top: 2rpx solid #f1f1f1;" class="u-p-b-20"></view>
        <view class="box-d">
          <text class="btn defaultBtn" @click="operate(itms)" v-if="itms.used == 0">确认使用</text>
        </view>
			</view>
		</view>
	</mescroll-uni>
</template>

<script>
import {storeMemberOrder, storeOrderUse} from "../../api/";
import { getRequest } from '@/utils/net'

    export default {
	emits: [
		'globleEvent',
	],

		data() {
			return {
				list: [],
				type: '',
				pay_id: '',
				tid: '',
				mescroll: null, //mescroll实例对象
				downOption: {
					use: false, // 是否启用下拉刷新; 默认true
				},
				upOption: {
					use: true, // 是否启用上拉加载; 默认true
					auto: true, // 是否在初始化完毕之后自动执行上拉加载的回调; 默认true
					page: {
						num: 0, // 当前页码,默认0,回调之前会加1,即callback(page)会从1开始
						size: 20 // 每页数据的数量
					},
					noMoreSize: 5, //如果列表已无数据,可设置列表的总数量要大于半页才显示无更多数据;避免列表数据过少(比如只有一条数据),显示无更多数据会不好看; 默认5
					empty: {
						tip: '暂无数据', // 提示
					}
				},
				popShow: false,
				info: "",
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
      Dates:{
        type:String,
        default:''
      },
      keyword: String,
      searchNum: { // 当前搜索数
        type: Number,
        default () {
          return 0
        }
      }
		},
		created() {
			if (this.mescroll) {
				this.list = []; //清空
				this.mescroll.resetUpScroll();
			}
		},

		watch: {
			// 监听下标的变化
			index(val) {
				if (this.mescroll) {
					this.list = []; //清空
					this.mescroll.resetUpScroll();
				}
			},
      // 监听刷新数据
      Dates(val){
        if (this.i === this.index) {
          if (this.mescroll) {
            this.list = []; //清空
            this.mescroll.resetUpScroll();
          }
        }
      },
      searchNum(val){
        this.mescroll.resetUpScroll();
      },
		},
		methods: {
			mescrollInit(mescroll) {
				this.mescroll = mescroll;
			},

			upCallback(page) {
				const param = {
					page: page.num,
					limit: page.size,
					status: this.i - 1,//订单状态（-1全部，0未付款 1已付款待审核 2已付款待发货 3已发货 4已收货）
          keyword: this.keyword,
        };
				getRequest(storeMemberOrder, param).then(({
					data: {
						code,
						data,
						msg
					}
				}) => {
					if (code === 0) {
						let arr = data||[];
						if (page.num === 1) this.list = [];
						this.list = this.list.concat(arr);
						setTimeout(() => {
							this.$nextTick(() => {
								this.mescroll.endSuccess(arr.length)
							})
						}, 100)
					} else {
            setTimeout(() => {
              this.mescroll.endSuccess(0)
            }, 100)
						uni.showToast({
							title: msg,
							icon: "none",
						});
					}
				});
			},

      statusColor(itms) {
        // 检查 itms 是否存在，以及是否包含 status 和 status_cx 字段
        if (!itms || typeof itms.status === 'undefined' || typeof itms.status_cx === 'undefined') {
          return ''; // 或者返回一个默认的错误提示
        }

        // <!--订单状态status:'订单状态（0未付款 1已付款待审核 2已付款待发货 3已发货 4已收货）-->
        switch (itms.used) {
          case 0:
            return 'status-red';
          case 1:
            return 'mainColor';
          default:
            return 'mainColor';
        }
      },
      statusText(itms) {
        // 检查 itms 是否存在
        if (!itms) {
          return ''; // 或者返回一个默认的错误提示
        }

        // <!--订单状态status:'订单状态（0未付款 1已付款待审核 2已付款待发货 3已发货 4已收货）-->
        switch (itms.status) {
          case 0:
            return itms.status_cx !== 0 ? '已取消' :itms.pay_status==5 ? '审核失败': '待付款';
          case 1:
            return '审核中';
          case 2:
            return '待发货';
          case 3:
            return '待收货';
          case 4:
            return itms.is_comment==1?'已完成':'待评价';
          default:
            return itms.status_name;
        }
      },
      operate(items) {
        // 向父页面传值
        uni.$emit("globleEvent", {
          popShow: true,
          info: items,
        })
        return;
      },
			go(e) {
				uni.navigateTo({
					url: e,
				})
			},
		}
	}
</script>

<style lang="less">
	.bodys {
		padding: 0 20rpx;

		.dre {
			font-size: 22rpx;
			border-radius: 6rpx;
			border: 1px solid #FA4734;
			padding: 0 4rpx;
			display: inline-block;
			color: #FA4734;
			line-height: 1.4;
			margin-right: 8rpx;
			margin-bottom: 6rpx;
		}

		.tx-nowarp {
			white-space: nowrap;
		}

		.boxs {
			margin: 20rpx 0 0 0;
			background-color: #fff;
			border-radius: 20rpx;

			.box-t {
				padding: 16rpx 0 0;
				display: flex;
				justify-content: space-between;
				align-items: center;

				.left {
					padding: 0 0 0 20rpx;
					display: flex;
					align-items: center;
          font-weight: bold;

					.img-l {
						width: 32rpx;
						height: 28rpx;
					}

					.tet {
						margin: 0 10rpx;
						color: #333;
						font-weight: 700;
					}

					.mintxt {
						padding: 0 8rpx;
						background-color: #FA4734;
						border-radius: 10rpx;
						color: #fff;
						font-size: 24rpx;
						transform: scale(.8);
					}
				}
			}

			.box-c {
				padding: 0 20rpx 6rpx;

				.top {
					padding-top: 14rpx;
					display: flex;
					align-items: stretch;

					.top-l {
						width: 156rpx;
						height: 156rpx;
						background-repeat: no-repeat;
						border-radius: 10rpx;
						position: relative;

            .txt-l {
              padding: 0 12rpx;
              background-color: #FA4734;
              color: #fff;
              font-size: 20rpx;
              position: absolute;
              top: -12rpx;
              left: 0;
              border-radius: 10rpx 0 10rpx 0;
              line-height: 1.6;
            }
					}

					.top-r {
						margin: 0 0 0 20rpx;
						flex: 1;
						display: flex;
						justify-content: space-between;
						align-items: stretch;

						.left {

							.txt-t {
								color: #333;
								//font-weight: 700;
								line-height: 1.4;
								overflow: hidden;
								text-overflow: ellipsis;
								display: -webkit-box;
								-webkit-box-orient: vertical;
								-webkit-line-clamp: 2;
							}
							.goods-item_info-size {

								font-size: 22rpx;
								color: #9E9E9E;
								line-height: 1.4;

								}
							.txt-c {
								color: #9E9E9E;
								font-size: 24rpx;
							}

							.txt-cx {
								padding: 0 6rpx;
								border: 2rpx solid #FA4734;
								border-radius: 10rpx;
								color: #FA4734;
								font-size: 24rpx;
							}

							.txt-d {
								margin: 0 0 0 -12rpx;
								padding: 0 10rpx;
								border: 2rpx solid #FA4734;
								color: #FA4734;
								font-size: 24rpx;
								transform: scale(.8);
							}
						}

						.right {
							display: flex;
							flex-direction: column;
							justify-content: space-between;
							align-items: stretch;
              margin-left: 18rpx;

							.txt-t {
								text-align: right;
								color: #333;
                line-height: 1.2;
							}

							.txt-c {
								text-align: right;
								text-decoration: line-through;
								color: #999;
							}

							.txt-d {
								text-align: right;
								color: #999;
							}
						}
					}
				}

				.bottom {
					margin: 30rpx 0 0 0;
					text-align: right;
					font-size: 26rpx;
				}
			}

			.box-d {
				padding: 0 20rpx 22rpx;
				display: flex;
				justify-content: flex-end;

				.btn {
					width: 6em;
					margin: 0 0 0 20rpx;
					border-radius: 60rpx;
					text-align: center;
				}

				.btn1 {
					width: 6em;
					border-radius: 60rpx;
					text-align: center;
				}
			}
		}
    .status{
      &-red{
        color: #F81435;
      }

      &-blue{
        color: #1B86E9;
      }
    }
	}
</style>
