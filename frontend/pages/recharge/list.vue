<template>
	<view class="recharge">
    <nav-bar title="充值记录" title-color="#000" background="#ffffff" @click-left="back" fixed>
      <template v-slot:left>
        <view class="back">
          <image src="/static/components/base-layout/back_black.png" class="leftImg" />
        </view>
      </template>
    </nav-bar>
    <view style="height: 1px;"></view>
		<view class="content">
			<mescroll-uni :down="downOption" :up="upOption" @up="upCallback" @init="mescrollInit" :fixed="false">
				<view class=" u-p-t-20">
					<view class="list" v-for="(item,index) in list" :key="index">
            <view>
              <image src="/static/icon/no_img.png" mode="aspectFill" style="width: 116rpx; height: 116rpx; display: block; border: 1px solid #CCCCCC; border-radius: 10rpx;"></image>
            </view>
						<view class="u-flex-2">
							<view class="hz" :class="{'u-red-color':item.active==3}">
                【{{item.type_name}}】
                {{item.active==1?'待审核':item.active==2?'充值成功':item.active==3?'充值失败':'待支付'}}
              </view>
              <view class="u-999-color u-font-24 u-p-l-20">
                {{$getLocalTime(item.create_time)}}
              </view>
						</view>

            <view class="u-flex-col u-col-center">
              <view class="u-red-color u-font-36 u-line-height-15">
                +{{parseFloat(item.finish)||0}}
              </view>
              <view v-if="item.fee>0" class="u-font-24 u-999-color">手续费：{{parseFloat(item.fee)}}</view>
              <view @click="goPay(item)" class="u-text-center u-999-color u-font-24 u-radius-30 u-m-t-5" style="border: 1px solid #CCCCCC; width: 6em;">
                去支付
              </view>
            </view>

					</view>
				</view>
			</mescroll-uni>
		</view>
	</view>
</template>

<script>import { getRequest } from '@/utils/net'


	import {
		rchList,
	} from "../../api";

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
						size: 30, // 每页数据的数量
					},
					noMoreSize: 1, //如果列表已无数据,可设置列表的总数量要大于半页才显示无更多数据;避免列表数据过少(比如只有一条数据),显示无更多数据会不好看; 默认5
					empty: {
						use: true,
						icon: "",
						tip: "暂无记录", // 提示
					}
				},
				list: [],
				t_type: 0,
				ntj_type: 6,
				style: {
					content_top: (uni.getSystemInfoSync().statusBarHeight + 45) + 'px'
				},
				coin_id: null,
			}
		},
		onLoad(e) {
			this.coin_id = e.coin_id
			if (this.mescroll) {
				this.list = []; //清空
				this.mescroll.resetUpScroll();
			}
		},
		onShow() {},
		onBackPress(options) {
			if (options.from === 'navigateBack') return false;
			this.back();
			return true;
		},
		methods: {
			mescrollInit(mescroll) {
				this.mescroll = mescroll;
			},

			//获取列表数据
			upCallback(page) {
				const param = {
					page: page.num,
					limit: page.size,
					coin_id: this.coin_id
				};
				getRequest(rchList, param).then(res => {
					if (res.data.code == 0) {
						let arr = res.data.data||[];
						if (page.num === 1) this.list = [];
						this.list = this.list.concat(arr);
						setTimeout(() => {
							this.$nextTick(() => {
								this.mescroll.endSuccess(arr.length)
							})
						}, 500)
					} else {
						uni.showToast({
							title: this.$t(res.data.msg),
							icon: 'none',
						})
					}
				})
			},

			changeType(index) {
				if (this.t_type == index) return;
				this.t_type = index;
				if (index == 0) {
					this.ntj_type = 6;
				}
				if (index == 1) {
					this.ntj_type = 9;
				}
				if (index == 2) {
					this.ntj_type = 10;
				}
				if (this.mescroll) {
					this.list = [];
					this.mescroll.resetUpScroll();
				}
			},
      goPay(item){
        uni.redirectTo({
          url: "/pages/payment/payment?order_sn=" + item.order_sn +
              '&identifier='+item.identifier
              +'&price=' + item.amount
              + '&area_code=recharge'
        })
      },
			back() {
				uni.redirectTo({
					url: "/pages/recharge/recharge?coin_id=" + this.coin_id
				})
			},
		}
	}
</script>

<style lang="less">

.recharge{
  display: flex;
  flex-direction: column;
  height: 100%;
  overflow-y: hidden;
  .content {
    flex: 5;
    overflow-y: auto;
  }
  .list {
    padding: 20rpx 30rpx 20rpx 20rpx;
    box-sizing: border-box;
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    position: relative;
    background-color: #ffffff;
  }

  .list::before {
    position: absolute;
    bottom: 0;
    left: 0;
    width: 100%;
    height: 1px;
    content: "";
    background-color: #F0F0F0;
  }

  .hz {
    font-size: 16px;
  }

  .h {
    font-size: 14px;
    color: #8b9497;
    display: flex;
    justify-content: space-between;
  }

  .exchange-type {
    background: #FFFFFF;

    .tab-box {
      margin: auto;
      width: 60%;
    }

    view {
      height: 45px;
      line-height: 45px;
      text-align: center;
    }

    .active-type {
      color: #ee5026;
      position: relative;

      &:after {
        content: "";
        position: absolute;
        bottom: 0;
        width: 90%;
        left: 5%;
        border-bottom: 2px solid #ee5026;
      }
    }
  }


}

</style>
