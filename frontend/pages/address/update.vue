<template>
	<view class="container">
		<nav-bar title="编辑地址" @click-left="$back">
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>
		<view class="form-content">
			<view class="form-content_item">
				<view class="form-content_item-label">收件人</view>
				<input v-model="user" placeholder="请输入手机人姓名" />
			</view>

			<view class="form-content_item">
				<view class="form-content_item-label">手机号</view>
				<input type="number" v-model="mobile" placeholder="请输入手机号" />
			</view>

			<view class="form-content_item" @click="areaChoShow()">
				<view class="form-content_item-label">所在地区</view>
				<view style="color: #666666;">
					{{cur_area.name}}
				</view>
				<image class="right-icon flex-right" src="/static/img2/right.png" />
			</view>

			<view class="form-content_item">
				<view class="form-content_item-label">详细地址</view>
				<input style="width: 78%;" v-model="address" placeholder="请输入详细地址" />
			</view>

			<view class="form-content_item">
				<view class="form-content_item-label">门牌号</view>
				<input style="width: 78%;" v-model="block" placeholder="楼单元" />
			</view>
		</view>

		<view class="form-content">
			<view class="form-content_item">
				<view class="form-content_item-label">设为默认</view>
				<switch :checked="defaultType == 1" @change="changeDefault" class="flex-right"
					style="transform:scale(0.7)" />
			</view>
		</view>

		<view @click="editAddress" class="comfirm-btn defaultBtn" :class="{'disBtn': comfirm}">保存并使用</view>
		<view @click="deleteAddress" class="delete-btn">删除收货地址</view>

    <!-- 选择地区弹层 -->
    <uni-popup ref="areaShow" type="bottom">
      <view class="addressPopup">
        <view class="popup-box">
          <view class="ag-ct jt-ct u-font-30 u-p-t-10 u-p-b-10">
            <view class="left u-font-30" @click="cancel">
              取消
            </view>
            <text>选择地区</text>
            <view class="right u-font-30" @click="updateArea">
              确认
            </view>
          </view>
          <view class="center_b">
            <scroll-view :scroll-y="true" class="uni-center center-box">
              <view v-for="(item, index) in provinceList" :key="index" class="uni-list-item"
                    @click="doSelectProvince(item)" :class="provinceCode==item.area_code?'item-in':''">
                {{ item.area_name }}
              </view>
            </scroll-view>
            <scroll-view :scroll-y="true" class="uni-center center-box">
              <view v-for="(item, index) in cityList" :key="index" class="uni-list-item"
                    @click="doSelectCity(item)" :class="cityCode==item.area_code?'item-in':''">
                {{ item.area_name }}
              </view>
            </scroll-view>
            <scroll-view :scroll-y="true" class="uni-center center-box">
              <view v-for="(item, index) in countyList" :key="index" class="uni-list-item"
                    @click="doSelectCounty(item)" :class="countyCode==item.area_code?'item-in':''">
                {{ item.area_name }}
              </view>
            </scroll-view>
          </view>
          <view class="bottom-gap"></view>
        </view>
      </view>
    </uni-popup>
	</view>
</template>

<script>
	import asyncSwitch from "../../components/helang-asyncSwitch/helang-asyncSwitch.vue"
	import addressController from "../../controller/addressController.js"
	import {
		mapMutations
	} from 'vuex'
  import {userAddressInfo} from "../../api";
import { getRequest } from '@/utils/net'
	export default {
		components: {
			"async-switch": asyncSwitch
		},
		computed: {
			comfirm() {
				if (this.user == "" || this.mobile == "" || this.block == "" || this.address == "" || this.cur_area.code ==
					"") {
					return true
				} else {
					return false
				}
			}
		},
		data() {
			return {
				info: null,
				cur_areaname: "请选择所在地区",
				cur_area: {
					name: "",
					code: ""
				},
				provinceList: "", // 省列表
				cityList: "", // 市列表
				countyList: "", // 县列表
				provinceCode: "", // 省区域代码
				cityCode: "", // 市区域代码
				countyCode: "", // 县区域代码
				province: "", // 省
				city: "", // 市
				county: "", // 县

				user: "",
				mobile: "",
				block: "",
				address: "",
				defaultType: 0
			}
		},
		onShow() {
			this.getAreaList(this.info)
		},
    onLoad(e) {
      this.getAddressInfo(e.id)
    },
		methods: {
      getAddressInfo(id) {
        getRequest(userAddressInfo, {
          id: id
        }).then(res => {
          if (res.data.code == 0) {
            this.info = res.data.data;
            this.resetData()
          }
        })
      },
			resetData() {
				this.countyCode = this.info.shipping_area
				this.user = this.info.shipping_name
				this.mobile = this.info.shipping_tel
				this.block = this.info.shipping_house
				this.address = this.info.shipping_address
				this.cur_areaname = this.info.area_name
				this.cur_area.name = this.info.area_name
				this.cur_area.code = this.info.shipping_area
				this.defaultType = this.info.is_default
			},
			cancel() {
        this.$refs.areaShow.close();
				this.provinceCode = ""
				this.province = ""
				this.cityCode = ""
				this.city = ""
				this.countyCode = ""
				this.county = ""
				this.cityList = []
				this.countyList = []
			},
      areaChoShow() {
        this.$refs.areaShow.open();
      },
			updateArea() {
				if (!this.countyCode) {
					uni.showToast({
						title: "请选择完省市区",
						icon: "none"
					})
					return
				}
				this.cur_area.name = this.province + this.city + this.county
				this.cur_area.code = this.countyCode

				this.cancel()
			},
			changeDefault(e) {
				if (e.detail.value) {
					this.defaultType = 1
				} else {
					this.defaultType = 0
				}
			},
			async editAddress() {
				if (this.comfirm) {
					return
				}
				const params = {
					id: this.info.id,
					shipping_name: this.user,
					shipping_tel: this.mobile,
					shipping_area: this.cur_area.code,
					shipping_address: this.address,
					shipping_house: this.block,
					is_default: this.defaultType
				}
				const res = await addressController.editAddress(params)
				if (res) {
					uni.showToast({
						title: "修改成功"
					})
					this.setCurOrderAddress(null)
					setTimeout(() => {
						uni.navigateBack(-1)
					}, 700)
				}

			},
			async deleteAddress() {
				const params = {
					id: this.info.id,
				}

				const res = await addressController.deleteAddress(params)
				if (res) {
					uni.showToast({
						title: "删除成功"
					})
					this.setCurOrderAddress(null)
					setTimeout(() => {
						uni.navigateBack(-1)
					}, 700)
				}
			},
			async getAreaList() {
				const params = {
					type: 0,
					area_code: "",
				}
				const res = await addressController.getAreaList(params)
				if (res) {
					this.provinceList = res;
				}
			},
			async doSelectProvince(v) {
				const params = {
					type: 1,
					area_code: v.area_code
				}
				const res = await addressController.getAreaList(params)
				if (res) {
					this.cityList = res
				}
				this.provinceCode = v.area_code
				this.province = v.area_name

				this.cityCode = ""
				this.city = ""

				this.countyCode = ""
				this.county = ""
				this.countyList = []
			},
			async doSelectCity(v) {
				const params = {
					type: 2,
					area_code: v.area_code
				}
				const res = await addressController.getAreaList(params)
				if (res) {
					this.countyList = res
				}
				this.cityCode = v.area_code
				this.city = v.area_name

				this.countyCode = ""
				this.county = ""
			},
			doSelectCounty(v) {
				this.countyCode = v.area_code
				this.county = v.area_name
			},
			...mapMutations([
				'setCurOrderAddress'
			]),
		}
	}
</script>

<style scoped lang="less">
	@import "./address-action.less";

	.leftBack {
		width: 20rpx;
		height: 30rpx;
	}

	.container {
		position: fixed;
		top: 0;
		bottom: 0;
		left: 0;
		right: 0;
		background: #F3F5F6;
	}

	.left {
		position: absolute;
		left: 30rpx;
		color: #333;
	}

	.jt-ct {
		height: 36px;
		line-height: 36px;
	}

	.paytype-box {
		width: 100%;

		.radio {
			margin-left: 20rpx;

			.no {
				width: 16px;
				height: 16px;
				border-radius: 50%;
				border: 2px solid #E2E2E2;
			}

			.yes {
				width: 20px;
				height: 20px;
				border-radius: 50%;
				text-align: center;
				line-height: 15px;
				background: #f0918e;
				position: relative;
			}

			.yes:after {
				content: "";
				position: absolute;
				top: 6px;
				left: 5px;
				width: 8px;
				height: 4px;
				display: inline-block;
				border-color: #fff;
				border-style: solid;
				border-width: 0 0 2px 2px;
				transform: rotate(-43deg);
			}
		}

		.coupon-wrap {
			height: 100%;
			overflow-y: scroll;
			margin-top: 15px;

			.coupon-item {
				display: flex;
				justify-content: space-between;
				align-items: center;
				width: 88%;
				padding: 18rpx 6%;

				.desc {
					font-size: 30rpx;

					text {
						color: #999;
					}
				}
			}
		}

		.paytype-top {
			width: 100%;
			display: flex;
			position: absolute;
			top: 0;
			justify-content: space-between;
			padding: 5px 15px;
			justify-content: space-between;
			border-bottom: 1px solid #f0f0f0;
		}

		.cancel {
			width: 20%;
			text-align: left;
			color: #999;
			padding-top: 3px;
		}

		.change {
			text-align: left;
			width: 65%;
			font-size: 16px;
		}
	}
</style>
