<template>
  <view class="about">
    <nav-bar title="关于我们" @click-left="back" fixed>
      <template v-slot:left>
        <image class="leftImg" src="/static/components/base-layout/back_black.png" />
      </template>
    </nav-bar>
    <view class="hd ag-ct jt-ct flex-column u-p-t-80">
      <view class="imgBox">
        <image src="/static/logo/logo.png" />
      </view>
      <text class="mg-t-10 tx_color" style="font-size: 22px">圆康</text>
      <!-- #ifdef APP-PLUS -->
      <text class="mg-t-5 tx_color">版本：{{ currentVersion }}</text>
      <!-- #endif -->
    </view>
    <!-- #ifdef APP-PLUS -->
    <view class="bt" hover-class="uni-list-cell-hover">
      <view class="cell sp-bw ag-ct" @click="checkUpdate">
        <text class="tx_color">版本更新</text>
        <view class="ag-ct tx_color">
          <text>{{ info }}</text>
          <text class="arrow-a"></text>
        </view>
      </view>
    </view>
    <!-- #endif -->
    <view class="bt" hover-class="uni-list-cell-hover" @click="goxyzc(2)">
      <view class="cell sp-bw ag-ct" >
        <text class="tx_color">注册协议</text>
        <view class="ag-ct tx_color">
          <text class="arrow-a"></text>
        </view>
      </view>
    </view>
    <view class="bt" hover-class="uni-list-cell-hover" @click="goxyzc(3)">
      <view class="cell sp-bw ag-ct" >
        <text class="tx_color">隐私政策</text>
        <view class="ag-ct tx_color">
          <text class="arrow-a"></text>
        </view>
      </view>
    </view>
    <update-panel />
  </view>
</template>
<script>import { checkUpdate as checkUpdateApi, showUpdateModal } from '@/utils/update'


	export default {
		data() {
			return {
				info: "",
				currentVersion: ""
			};
		},
		onLoad() {
			//#ifdef APP-PLUS
			plus.runtime.getProperty(plus.runtime.appid, (wgtinfo) => {
				if (wgtinfo.version !== "") {
					this.currentVersion = wgtinfo.version;
				}
			});
			checkUpdateApi().then((shouldUpdate) => {
				if (shouldUpdate == true) {
					this.info = "有新版本可更新";
				} else {
					this.info = "已是最新版本";
				}
			});
			//#endif
		},
		methods: {
			//返回上一级组件
			back() {
				uni.navigateBack();
			},
			checkUpdate() {
				// 手动检查更新：不受「暂不更新」抑制，有新版本必定弹出更新弹窗
				checkUpdateApi().then((shouldUpdate) => {
					if (shouldUpdate == true) {
						this.info = "有新版本可更新";
						showUpdateModal();
					} else {
						this.info = "已是最新版本";
						uni.showToast({
							title: "已是最新版本",
							icon: "none"
						});
					}
				});
			},
			goxyzc(val) {
				uni.navigateTo({
					url: "/pages/aboutUs/protocol?type=" + val
				});
			}
		}
	};
</script>

<style lang="less">
	.about {
    height: 100%;
		.txt-col {
			color: #fff;
		}

		.hd {
			padding: 20rpx;

			.imgBox {
				width: 170rpx;
				height: 170rpx;

				image {
					width: 100%;
					height: 100%;
					border-radius: 24rpx;
				}
			}
		}

		.tx_color {
			//color: #fff !important;
		}

		.bt {
			margin-bottom: 1px;

			.cell {
				padding: 20rpx;
				background-color: #ffffff;

				//color: #fff;
				.icon {
					margin-left: 5px;
					width: 32rpx;
					height: 32rpx;
				}
			}
		}
	}
</style>
