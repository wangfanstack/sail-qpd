<template>
	<view>
		<view class="od" style="padding-bottom: 240rpx" @click="yhqClose">
			<nav-bar title="提交订单" title-color="#000" background="#fff" @click-left="$back" fixed>
				<template v-slot:left>
					<image class="leftImg" src="/static/components/base-layout/back_black.png" />
				</template>
			</nav-bar>
			<view class="address-item ag-ct" v-if="needShipping" @click="goPage('/pages/address/choose')">
				<image class="addr-icon" src="/static/img/dz.png"></image>
				<view class="address-item-tips" v-if="curOrderAddress == null">暂无收货地址,请前往设置</view>
				<view class="address-item_info flex-column jt-ct" v-else>
					<view class="address-item_info-mobile">
						<text>{{ curOrderAddress.shipping_name }}</text>
						<text>{{ curOrderAddress.shipping_tel }}</text>
						<text class="address-item_info-default defaultBtn"
							v-if="curOrderAddress.is_default == 1">默认</text>
					</view>
					<view class="address-item_info-address ag-ct">
						<text>{{ curOrderAddress.area_name }}{{ curOrderAddress.shipping_address }}{{
							curOrderAddress.shipping_house
						}}</text>
					</view>
				</view>

				<view class="address-item_update flex-right">
					<image src="/static/img/right-arrow.png"></image>
				</view>
			</view>

			<!--普通商品-->
			<view class="goods-list pt0" v-if="goodsGroups.length > 0">
				<view class="goods-group" v-for="(group, gIndex) in goodsGroups" :key="gIndex">
					<view class="goods-item" v-if="group.parent">
						<view class="goods-item_image cover-img"
							:style="{ backgroundImage: 'url(' + $goodsImgMt(group.parent.image) + ')' }" />
						<view class="goods-item_info flex-row flex-1 u-row-between">
							<view class="flex-column flex-5">
								<view class="goods-item_info-name">
									<text class="goods-name-lh">{{ group.parent.name }}</text>
								</view>
								<view
									v-if="group.parent.sku && (group.parent.sku + '').indexOf('基础值') == -1 && (group.parent.sku + '').indexOf('基础模型') == -1"
									class="goods-item_info-size">{{ group.parent.sku }}</view>
								<view class="u-flex u-m-t-10">
									<text v-if="group.parent.pv && group.parent.pv > 0" class="pro-dre-coin">PV
										{{ parseFloat(group.parent.pv) }}</text>
								</view>
							</view>
							<view class="flex-2 flex-column ag-end">
								<view class="r-price-tx">
									<text class="">¥{{ shit(group.parent.price)[1] ? shit(group.parent.price).join(".")
										:
										shit(group.parent.price)[0] }}</text>
								</view>
								<text v-if="group.parent.purchase > parseFloat(group.parent.price)"
									class="old-price flex-1">¥{{
										group.parent.purchase }}</text>
								<view class="goods-item_info-num flex-1">×{{ group.parent.num }}</view>
							</view>
						</view>
					</view>
					<!-- 礼包内含商品 -->
					<view class="combo-box" v-if="group.children.length > 0">
						<view class="combo-box-header flex-row ag-ct">
							<text class="combo-box-bar"></text>
							<text class="combo-box-title">礼包内含以下 {{ comboTotalCount(group.children) }} 件精选商品</text>
							<view class="combo-box-line"></view>
						</view>
						<view class="combo-cell" v-for="(child, cIndex) in comboVisibleChildren(group.children, gIndex)"
							:key="cIndex" @click="goGoodsDetail(child)">
							<image class="combo-cell-img" :src="$goodsImgMt(child.image)" mode="aspectFill"></image>
							<view class="combo-cell-info">
								<text class="combo-cell-name">{{ child.name }}</text>
								<text v-if="comboSpecText(child)" class="combo-cell-spec">{{ comboSpecText(child)
								}}</text>
							</view>
							<view class="combo-cell-right">
								<text class="combo-cell-price">¥{{ parseFloat(child.price) }}</text>
								<text class="combo-cell-num">x{{ child.num }}</text>
							</view>
						</view>
						<view class="combo-more" v-if="group.children.length > 2" @click="comboToggle(gIndex)">
							<text class="combo-more-tx">{{ comboIsExpanded(gIndex) ? '收起' : '更多' }}</text>
							<view class="combo-more-arrow"
								:class="[comboIsExpanded(gIndex) ? 'combo-more-arrow--up' : '']"></view>
						</view>
					</view>
				</view>
			</view>
			<!--商品-->
			<view class="goods-list">
				<view class="add-info-cell sp-bw ag-ct">
					<text class="cell-name">商品金额</text>
					<text class="cell-price">¥{{ shit(goodsInfo.total)[1] ? shit(goodsInfo.total).join(".") :
						shit(goodsInfo.total)[0] }}</text>
				</view>

				<view class="add-info-cell sp-bw ag-ct">
					<text class="cell-name">运费</text>
					<text class="cell-price">¥{{ goodsInfo.postage_type == -1 ? '到付' : shit(goodsInfo.postage_type)[1] ?
						shit(goodsInfo.postage_type).join(".") : shit(goodsInfo.postage_type)[0] }}</text>
				</view>
				<view class="add-info-cell sp-bw">
					<view class="flex-left" style="flex-shrink: 0;">
						<view class="" style="margin-right: 20rpx;line-height: normal;">买家留言:</view>
					</view>
					<view class="flex-right flex-1">
						<textarea class="msg-area" v-model="remark" maxlength="50" cursor-spacing="50"
							placeholder="留言建议协商（50字以内）" auto-height />
					</view>
				</view>

				<view class="goods-total">
					<view class="flex-right lh-1">
						<text class="goods-total_totalNum">共{{ displayQuantity }}件</text>
						<text class="goods-total_tips">商品小计: </text>
						<text class="u-price-color u-font-32 uni-bold">¥{{ shit(goodsInfo.finish)[1] ?
							shit(goodsInfo.finish).join(".") : shit(goodsInfo.finish)[0] }}</text>
					</view>
				</view>
			</view>

			<view class="order-footer">
				<view class="box ag-ct">
					<image @tap="openM" class="img"
						:src="ischeck ? '/static/icon/checked.png' : '/static/icon/Unchecked.png'">
					</image>
					<view>我已阅读并同意 <text class="mainColor" @tap="openM(1)">《购物须知》</text></view>
				</view>
				<view class="flex-row" style="padding: 10rpx 0">
					<view class="order-footer_info flex-column jt-ct">
						<view style="display: flex;align-items: baseline;">
							<text class="u-font-26" style="font-size: 26rpx;">{{ goodsInfo.is_gift == 1 ? '订金: ' :
								'合计:' }}</text>
							<text class="u-price-color u-font-22 u-m-l-10">¥</text>

							<text class="u-price-color u-m-l-5 u-font-32 uni-bold">
								{{ goodsInfo.is_gift == 1
									? (shit(goodsInfo.deposit_amount)[1] ? shit(goodsInfo.deposit_amount).join(".") :
										shit(goodsInfo.deposit_amount)[0])
									: (shit(goodsInfo.finish)[1] ? shit(goodsInfo.finish).join(".") :
										shit(goodsInfo.finish)[0]) }}
							</text>
							<text v-if="goodsInfo.is_gift == 1"
								style="font-size: 22rpx;color:#999;margin-left: 16rpx;">尾款
								¥{{ shit(goodsInfo.balance_amount)[1] ? shit(goodsInfo.balance_amount).join(".") :
									shit(goodsInfo.balance_amount)[0] }}</text>
						</view>
						<view v-if="goodsInfo.is_gift != 1 && goodsInfo.postage_type > 0"
							style="text-align: right; transform: translateY(-16rpx);">
							<text style="font-size: 22rpx;">含运费：{{
								'¥' + shit(goodsInfo.postage_type)[1] ? shit(goodsInfo.postage_type).join(".") :
									shit(goodsInfo.postage_type)[0] }}</text>
						</view>
					</view>
					<view class="order-footer_btngrounp flex-right">
						<view @click="sendPay" :class="!ischeck ? 'disBtn' : ''"
							class="order-footer_btngrounp-comfirm defaultBtn">
							提交订单
						</view>
					</view>
				</view>
			</view>
		</view>

		<!-- 绑定邀请人弹窗 -->
		<uni-popup ref="yqrPopup" type="center" :mask-click="false">
			<view class="tipPup">
				<view class="tipPup-top-nl">购买礼包商品需先绑定邀请人</view>
				<view class="tipPup-center">
					<view class="tipPup-input ag-ct" style="text-align: center; margin: 0 40rpx; padding: 20rpx 0;">
						<input :placeholder="'请输入好友的邀请码'" class="flex-1" v-model="yqrCode" maxlength="8" />
						<!--#ifdef APP-PLUS-->
						<view class="qr-icon" @click="scan"></view>
						<!--#endif-->
					</view>
				</view>
				<view class="tipPup-btn">
					<view class="tipPup-btn tipPup-cancel" @click="cancel2">取消</view>
					<view class="tipPup-btn tipPup-confirm" @click="confirm2">确定</view>
				</view>
			</view>
		</uni-popup>

		<!-- 礼包订金支付确认弹窗 -->
		<uni-popup ref="giftPopup" type="center" :mask-click="false">
			<view class="tipPup">
				<view class="tipPup-top-nl">温馨提示</view>
				<view class="tipPup-center">
					<view>该礼包为预购商品，订金支付后犹豫期为7天，7天内可随时退单，7天后需再支付订单尾款礼包权益才会生效！</view>
				</view>
				<view class="tipPup-btn">
					<view class="tipPup-btn tipPup-cancel" @click="cancelGiftConfirm">取消</view>
					<view class="tipPup-btn tipPup-confirm" @click="confirmGiftSubmit">确定</view>
				</view>
			</view>
		</uni-popup>

		<!--免责声明弹窗-->
		<gg-popup ref="mianze" type="center" :maskClick="false" style="z-index: 999;">
			<view class="mzsm-out-box">
				<view class="mzsm-bg">
					<view class="mzsm-title-bg">
						<view class="mzsm-title-bar flex-row ag-ct jt-ct">
							<text class="mzsm-title-dot"></text>
							<text class="mzsm-title tx-bold">购物须知</text>
							<text class="mzsm-title-dot"></text>
						</view>
						<view class="mzsm-rich-warpper">
							<scroll-view class="mzsm-content" scroll-y>
								<rich-text class="mzsm-rich-text" :nodes="license" />
							</scroll-view>
						</view>
					</view>
				</view>
				<view class="mzsm-btn-box flex-row jt-ct ag-ct">
					<text v-if="mzsmTime <= 0 || disclaimer" class="mzsm-btn defaultBtn tx-ct tx-bold"
						@click="doYes">我已知晓</text>
					<text v-else class="mzsm-btn disBtn tx-ct tx-bold">我已知晓({{ mzsmTime }}s后开启)</text>
				</view>
			</view>
		</gg-popup>

		<popup :show="keyboard.show" position="bottom" :custom="true">
			<number-keyboard @on-model="onModel" @on-cancel="onCancel" @on-confirm="sendPay(1)" ref="keyboard" />
		</popup>
	</view>
</template>

<script>
import {
	mallOrderAdd,
	mallOrderConfirm,
	articleText,
	finAccount, userbindInvitationCode
} from "../../api/";
import ggPopup from "@/components/u-popup/uni-popup.vue";
import { getRequest, postRequest } from '@/utils/net'
import { checkPrivacy } from '@/utils/utils'
import { decimals, getHtml } from '@/utils/restrictor'
import {
	mapGetters,
	mapMutations
} from 'vuex'

export default {
	components: {
		ggPopup,
	},
	computed: {
		...mapGetters([
			'goodsInfo',
			'curOrderAddress'
		]),
		//是否需要填写收货地址（纯虚拟/全虚拟礼包不需要）
		needShipping() {
			return Number(this.goodsInfo.need_shipping) === 1;
		},
		//礼包父子项分组：父行 combo_id=0，子行 combo_id==父行id
		goodsGroups() {
			const list = this.goodsList || [];
			const parents = list.filter(r => !r.combo_id || Number(r.combo_id) === 0);
			const children = list.filter(r => Number(r.combo_id) > 0);
			const groups = parents.map(p => ({
				parent: p,
				children: children.filter(c => Number(c.combo_id) === Number(p.id))
			}));
			//未匹配到父行的子行，归入最后一个父行，避免丢商品
			const unmatched = children.filter(c => !parents.some(p => Number(p.id) === Number(c.combo_id)));
			if (unmatched.length) {
				if (groups.length) {
					groups[groups.length - 1].children = groups[groups.length - 1].children.concat(unmatched);
				} else {
					groups.push({ parent: unmatched[0], children: unmatched.slice(1) });
				}
			}
			return groups;
		},
		//底部“共X件”：礼包时取（子商品数量之和 × 主商品数量）
		displayQuantity() {
			let total = 0;
			let hasChildren = false;
			this.goodsGroups.forEach(g => {
				if (g.children && g.children.length) {
					hasChildren = true;
					const childSum = g.children.reduce((n, c) => n + (parseFloat(c.num) || 0), 0);
					const parentQty = parseFloat(g.parent && g.parent.num) || 1;
					total += childSum * parentQty;
				}
			});
			return hasChildren ? total : this.goodsInfo.quantity;
		},
	},
	onLoad(e) {
		this.firstOrder = true;
		setTimeout(() => {
			this.firstOrder = false;
		}, 300);

		this.area_code = e.area_code || 'shop';//不传area_code,默认商城

		this.sku_id = e.sku_id;
		this.good_id = e.good_id;
		this.type = e.type; //类型 0购物车 1立即下单
		if (e.cart_id) {
			this.cart_id = e.cart_id;
		}

		this.num = e.num;
		// 每一次进来的提交订单页面的时候，需要清空当时订单地址
		// 这一步不能在onhiden处理
		this.setCurOrderAddress(null)
	},
	onShow() {

		if (uni.getStorageSync("disclaimer")) {
			this.disclaimer = uni.getStorageSync("disclaimer");
		}
		if (uni.getStorageSync("invite_code")) {
			this.yqrCode = uni.getStorageSync("invite_code");
			uni.setStorage({
				key: "invite_code",
				data: ''
			});
		}
		if (!this.firstOrder) {
			//非首次加载，刷新数据
			this.getOrderData();
		}
		// 需要收货地址且当前地址为空时，获取默认地址
		if (this.needShipping && this.curOrderAddress == null) {
			this.getAddress()
		}

		if (this.firstOrder) { //首次加载，onload,获取store订单数据
			let goodsArr = [];
			for (var item in this.goodsInfo.goods_list) {
				goodsArr.push(this.goodsInfo.goods_list[item])
			}
			this.goodsList = goodsArr.concat();
		}
		this.getMzsm();
	},
	data() {
		return {
			imageUrl: "",
			goodsList: [],
			remark: "",
			cl: false,
			sku_id: '', //多规格id
			good_id: '', //商品id
			cart_id: '', //购物车id
			num: '', //商品数量
			yqr: "", //邀请人
			yqrShow: false, //绑定邀请人
			yqrCode: "", //绑定邀请人的邀请码
			mzsmTime: 10, //购物须知 同意倒计时秒数
			mzTimer: null, //须知 倒计时
			license: null, //购物须知
			disclaimer: null, //第一次必须出现倒计时，状态存本地
			ischeck: false, //是否勾选
			keyboard: {
				show: undefined,
				pwd: ""
			},
			firstOrder: true,
			popTip: false, //弹窗
			type: '', //商品类型 1虚拟点卡
			balance: 0,//提货券余额
			comboExpanded: {}, //礼包内商品展开状态

		}
	},
	watch: {},
	methods: {
		//如果是组合支付，获取提货券的余额  余额不足不能下单
		getBalance() {
			getRequest(finAccount, { coin_id: 4 }).then(res => {
				if (res.data.code == 0) {
					this.balance = res.data.data.list[0].balance || 0
				}
			})
		},
		//更新订单数据
		getOrderData() {
			let params = JSON.parse(uni.getStorageSync('orderParams'));
			getRequest(mallOrderConfirm, params).then(res => {
				if (res.data.code == 0) {
					this.setGoodsInfo(res.data.data);
					let goodsArr = [];
					setTimeout(() => {
						for (var item in this.goodsInfo.goods_list) {
							goodsArr.push(this.goodsInfo.goods_list[item])
						}
						this.goodsList = goodsArr.concat();


					}, 100);
					this.$forceUpdate();
				} else {
					uni.showToast({
						title: res.data.msg,
						icon: "none"
					})
				}
			})
		},
		onModel(val) {
			this.keyboard.pwd = val;
		},
		onCancel() {
			this.keyboard.show = false;
			this.keyboard.pwd = "";
		},
		//勾选显示购物须知
		openM(type) {
			if (type == 1) { //单纯显示购物须知，不做勾选动作
				this.$refs.mianze.open();
			} else {
				if (!this.ischeck && !this.disclaimer) {
					this.$refs.mianze.open();
				}
				this.ischeck = !this.ischeck;
			}
			this.mzTimer = setInterval(() => {
				if (this.mzsmTime > 0) {
					this.mzsmTime--;
				} else {
					this.mzsmTime = 0;
					clearInterval(this.mzTimer);
				}
			}, 1000)
		},
		//点击同意购物须知
		doYes() {
			this.$refs.mianze.close();
			clearInterval(this.mzTimer)
			uni.setStorageSync("disclaimer", "disclaimer");
			this.disclaimer = "disclaimer";
		},
		//购物须知内容
		getMzsm() {
			getRequest(articleText, {
				id: 4//文本类型【2:注册协议，3:隐私政策，4:购物须知】【更多查看配置：disclaimer】
			}).then(res => {
				if (res.data.code == 0) {
					if (res.data.data && res.data.data.details) {
						this.license = getHtml(res.data.data.details.content);
					}

				} else {
					uni.showToast({
						title: res.data.msg,
						icon: "none"
					})
				}
			})
		},
		//邀请码扫一扫
		async scan() {
			//敏感权限，需要先判断隐私同意
			const agree = await checkPrivacy();
			if (agree) {
				uni.scanCode({
					success: (res) => {
						this.yqrCode = res.result.split('?code=')[1] || '';
					}
				})
			}
		},

		//取消
		cancel2() {
			this.$refs.yqrPopup.close();
			this.yqrCode = "";
		},
		//确定
		confirm2() {
			if (!this.yqrCode) {
				uni.showToast({
					title: "请输入邀请码",
					icon: "none"
				});
				return
			}
			if (!this.dis) {
				this.dis = true;
				const token = uni.getStorageSync("token");
				const param = {
					accessToken: token,
					re_code: this.yqrCode
				};
				postRequest(userbindInvitationCode, param, true).then(res => {
					if (res.data.code === 0) {
						uni.showToast({
							title: "绑定成功"
						});
						this.cancel2();
						this.dis = false;
					} else {
						this.dis = false;
						uni.showToast({
							title: res.data.msg,
							icon: "none"
						});
					}
				});
			}
		},



		shit(price) {
			price = parseFloat(decimals(price));
			price = price.toString();
			price = price.split(".")
			return price
		},
		getAddress() {
			this.$store.dispatch('setCurOrderAddress')
		},
		goPage(url) {
			uni.navigateTo({
				url: url
			})
		},
		//跳转商品详情（礼包子商品）
		goGoodsDetail(item) {
			const id = item && (item.goods_id || item.id);
			if (!id) return;
			uni.navigateTo({
				url: '/pages/mall/productDetails?id=' + id
			});
		},
		//礼包内商品是否展开
		comboIsExpanded(key) {
			return !!this.comboExpanded[key];
		},
		//切换礼包内商品展开/收起
		comboToggle(key) {
			this.comboExpanded[key] = !this.comboExpanded[key];
		},
		//礼包内商品展示（多于2个默认收起）
		comboVisibleChildren(children, key) {
			const list = children || [];
			if (list.length > 2 && !this.comboIsExpanded(key)) {
				return list.slice(0, 2);
			}
			return list;
		},
		//礼包内含商品数量（子商品数量之和）
		comboTotalCount(children) {
			return (children || []).reduce((n, c) => n + (parseFloat(c.num) || 0), 0);
		},
		//礼包子商品规格文案（与主商品一致，过滤基础值/基础模型）
		comboSpecText(child) {
			if (!child) return '';
			const spec = (child.key_name || child.sku || '') + '';
			if (!spec) return '';
			if (spec.indexOf('基础值') > -1 || spec.indexOf('基础模型') > -1) return '';
			return spec;
		},
		async sendPay(type) {
			if (this.needShipping && !this.curOrderAddress) return uni.showToast({
				title: "请设置收货地址",
				icon: "none"
			})
			if (!this.ischeck) return uni.showToast({
				title: "请先仔细阅读《购物须知》并同意",
				icon: "none",
				duration: 2500
			})

			// 礼包预购商品：提交前弹窗提示订金支付规则，确认后才执行下单
			if (this.goodsInfo.is_gift == 1) {
				this.$refs.giftPopup.open();
				return;
			}
			this.doSubmit();
		},
		//礼包订金确认弹窗-取消
		cancelGiftConfirm() {
			this.$refs.giftPopup.close();
		},
		//礼包订金确认弹窗-确定
		confirmGiftSubmit() {
			this.$refs.giftPopup.close();
			this.doSubmit();
		},
		//执行提交订单
		doSubmit() {
			if (this.cl == false) {
				this.cl = true;
				let params = {};
				params = {
					goods_id: this.good_id,//商品ID
					sku_id: this.sku_id,//
					num: this.num,//
					remarks: this.remark,
					type: 1,//类型 0购物车 1立即下单

				};

				//需要收货地址且已选择地址时才传地址ID
				if (this.curOrderAddress) {
					params.address_id = this.curOrderAddress.id;
				}

				//礼包：订金原样传回（confirm 返回的 deposit_amount）
				if (this.goodsInfo.is_gift == 1) {
					params.deposit_amount = this.goodsInfo.deposit_amount;
				}

				if (this.cart_id) {
					params.cart_id = this.cart_id,
						params.type = 0

				}
				postRequest(mallOrderAdd, params, true, 1).then(res => {
					uni.hideLoading();
					this.cl = false;
					this.keyboard.show = false
					if (this.$refs.keyboard) {
						this.$refs.keyboard.payKeyboredClear();
					}
					this.keyboard.pwd = "";

					if (res.data.code == 0) {
						uni.redirectTo({
							url: "/pages/payment/payment?order_sn=" + res.data.data.order_sn +
								'&price=' + (this.goodsInfo.is_gift == 1 ? (this.goodsInfo.deposit_amount || this.goodsInfo.total) : this.goodsInfo.total) + '&identifier=' + res.data.data.identifier + '&area_code=' + this.area_code
						})

					} else if (res.data.code == 1001) {
						this.$refs.yqrPopup.open();
					} else {
						uni.showToast({
							title: res.data.msg,
							icon: "none"
						});
					}
				});

			}
		},
		yhqClose() {
			this.yhqArrOff = false;
		},

		...mapMutations([
			'setCurOrderAddress',
			'setGoodsInfo'
		]),
	}
}
</script>

<style scoped lang="less">
.qr-icon {
	margin: 10rpx 0 10rpx 10rpx;
	padding: 10rpx 20rpx;
	width: 40rpx;
	height: 40rpx;
	background-image: url("@/static/scan/ercode1.png");
	background-size: 40rpx 40rpx;
	background-repeat: no-repeat;
	background-position: center;
}

.coupon2 {
	width: 612rpx;
	border-radius: 20rpx;
	background: #fff;
	overflow: hidden;

	.title {
		font-size: 34rpx;
		font-weight: 500;
		border: 1px solid #EEEEEE;
		padding: 14rpx 0;
	}

	.box {
		box-sizing: border-box;
		padding: 0rpx 50rpx;

		.max {
			font-size: 30rpx;
			color: #FF0A0A;
			font-weight: 500;
			margin-top: 10rpx;
			margin-bottom: 10rpx;
		}

		.con {
			padding-top: 10rpx;
			max-height: 480rpx;
			overflow-y: auto;
			padding-bottom: 20rpx;

			.item {
				margin-bottom: 20rpx;

				.img {
					width: 40rpx;
					height: 40rpx;
					margin-right: 30rpx;
				}

				.con2 {
					background-size: 100% 100%;
					background-repeat: no-repeat;
					width: 430rpx;
					height: 128rpx;
					margin: 10rpx 0;

					.left {
						min-width: 160rpx;
						box-sizing: border-box;
						padding-left: 10rpx;
						text-align: center;
						font-weight: bold;
						color: #FFFFFF;
						font-size: 56rpx;
						align-items: baseline;

						.fh {
							font-size: 20rpx;
							color: #fff;
							font-weight: normal;
						}
					}

					.right {
						margin-left: 50rpx;

						.tit {
							font-size: 26rpx;
							color: #FFFFFF;
						}

						.txt {
							font-size: 20rpx;
							color: #FFFFFF;
						}

						.tip2 {
							font-size: 20rpx;
							color: #FFFFFF;
						}
					}
				}
			}
		}

		.tip {
			color: #EB2626;
			font-size: 30rpx;
			margin-bottom: 20rpx;
			padding-left: 20rpx;

			.num {
				margin: 0 6rpx;
			}
		}

		.foot {
			padding-bottom: 40rpx;

			.btn {
				width: 216rpx;
				height: 72rpx;
				background: #FFFFFF;
				border-radius: 60rpx;
				font-size: 30rpx;
				color: #ADADAD;
				border: 1px solid #999;
			}

			.btn2 {
				background: #EC2281;
				border-color: #EC2281;
				color: #fff;
			}
		}

		.nodata {
			text-align: center;
			padding: 100rpx 0;
			color: #aaa;
		}
	}
}

.dkBox {
	width: 612rpx;
	border-radius: 20rpx;
	background: #fff;
	overflow: hidden;

	.title {
		font-size: 34rpx;
		font-weight: bolder;
		border: 1px solid #EEEEEE;
		padding: 14rpx 0;
	}

	.box {
		box-sizing: border-box;
		padding: 10rpx 50rpx;

		.max {
			font-size: 30rpx;
			color: #FF0A0A;
			font-weight: 500;
		}

		.inpbox {
			border-bottom: 1px solid #DDDDDD;
			padding: 20rpx 0 10rpx;

			uni-input {
				text-align: center;
				font-size: 76rpx;
			}
		}

		.balance {
			color: #FF0A0A;
			font-size: 30rpx;
			margin: 24rpx 0 40rpx;
			font-weight: 500;
		}

		.foot {
			padding-bottom: 40rpx;

			.btn {
				width: 216rpx;
				height: 72rpx;
				background: #FFFFFF;
				border-radius: 60rpx;
				font-size: 30rpx;
				color: #ADADAD;
				border: 1px solid #999;
			}

			.btn2 {
				background: #EC2281;
				border-color: #EC2281;
				color: #fff;
			}
		}
	}
}

.pt0 {
	padding-top: 0 !important;
}

.pb0 {
	padding-bottom: 0 !important;
}

.l-back {
	width: 22px;
	height: 22px;
}

.jt-end {
	justify-content: flex-end;
}

.p-right {
	flex-shrink: 0;
	margin-right: 10rpx;
	width: 32rpx;
	height: 28rpx;
}

.flex-left {
	margin: 0 auto;
	margin-left: 0;
}

.flex-right {
	margin: 0 auto;
	margin-right: 0;
}

.order-footer {
	position: fixed;
	bottom: 0;
	bottom: constant(safe-area-inset-bottom);
	bottom: env(safe-area-inset-bottom);
	left: 0;
	right: 0;
	background: #FFFFFF;
	z-index: 66;

	.box {
		border-top: 1px solid #f0f0f0;
		border-bottom: 10rpx solid #f0f0f0;
		padding: 20rpx 0;

		.img {
			width: 42rpx;
			height: 40rpx;
			min-width: 20px;
			min-height: 20px;
			margin-right: 20rpx;
			margin-left: 32rpx;
		}

	}

	.order-footer_info {
		margin-top: 6rpx;
		margin-left: 32rpx;
		align-items: flex-start;
	}

	.order-footer_btngrounp {
		margin-right: 40rpx;

		.order-footer_btngrounp-comfirm {
			margin-top: 10rpx;
			width: 210rpx;
			height: 72rpx;
			line-height: 72rpx;
			border-radius: 76rpx;
			font-size: 26rpx;
			font-weight: 400;
			text-align: center;
		}
	}
}

.order-message {
	height: 140rpx;
	width: 92%;
	margin: 24rpx auto 0;
	border-radius: 20px;
	display: flex;
	background: #FFFFFF;
	align-items: center;
	box-sizing: border-box;
	padding: 0 30rpx;

	.flex-left {
		width: 23%;
	}

	.flex-right {
		min-height: 140rpx;
		width: 77%;
		display: flex;
		align-items: center;
	}
}

.goods-total {
	display: flex;
	align-items: center;
	padding-top: 20rpx;
	padding-right: 40rpx;

	.goods-total_totalNum {
		font-size: 24rpx;
		color: #8E8E8E;
		margin-right: 20rpx;
	}

	.goods-total_tips {
		font-size: 24rpx;
		margin-right: 15rpx;
	}
}

.add-info-cell {
	padding: 0 40rpx 24rpx;
	position: relative;

	.right {
		display: flex;
		color: #E43C25;
		align-items: center;

		.img-1 {
			width: 30rpx;
			height: 30rpx;
			margin-left: 6rpx;
		}

		.img-2 {
			width: 30rpx;
			height: 30rpx;
			margin-left: 6rpx;
		}
	}

	.cell-name {
		color: #4D4D4D;
	}

	.cell-price {
		color: #333;
		font-weight: 500;
	}

	.cell-price-a {
		color: #999;
		font-size: 26rpx;

	}

	.right-txt-b {
		color: #999;
		font-size: 26rpx;
	}

	.right-txt-a {
		color: #FC371F;
		font-weight: bold;
		font-size: 26rpx;
	}

	.img {
		width: 20rpx;
		height: 20rpx;
		margin-left: 6rpx;
	}

	.num {
		color: #E43C25;
		margin: 0 6rpx;
		font-size: 30rpx;
	}
}

.chanbox {
	margin-top: 30rpx;

	.citem {
		box-sizing: border-box;
		padding: 20rpx;
		border-top: 1px solid #f3f3f3;
		transition: 0.2s;

		.name {
			margin-right: 20rpx;
			min-width: 180rpx;
		}

		.con {
			.txt {
				line-height: 1.5;
			}

			.cimg {
				flex-shrink: 0;
				width: 42rpx;
				height: 40rpx;
				min-width: 21px;
				min-height: 20px;
				margin-left: 20rpx;
			}
		}
	}

	.cc {
		color: #d8d8d8 !important;
	}
}

.goods-list {
	margin: 20rpx 20rpx 0;
	padding-top: 32rpx;
	padding-bottom: 40rpx;
	background: #FFFFFF;
	border-radius: 16rpx;

	.shop-name {
		padding: 20rpx 40rpx 0;
		font-weight: 700;
	}

	.goods-group {
		.combo-box {
			padding: 20rpx 40rpx 0;
			box-sizing: border-box;
		}

		.combo-box-header {
			margin: 20rpx 0 30rpx 0;
		}

		.combo-box-bar {
			width: 6rpx;
			height: 28rpx;
			background: #FA4734;
			border-radius: 4rpx;
			margin-right: 12rpx;
			flex-shrink: 0;
		}

		.combo-box-title {
			font-size: 26rpx;
			color: #333;
			font-weight: 500;
			flex-shrink: 0;
		}

		.combo-box-line {
			flex: 1;
			height: 1px;
			background: #eee;
			margin-left: 16rpx;
		}

		.combo-cell {
			display: flex;
			flex-direction: row;
			align-items: flex-start;
			margin-bottom: 20rpx;
			padding-left: 20rpx;
		}

		.combo-cell-img {
			width: 100rpx;
			height: 100rpx;
			flex-shrink: 0;
			border-radius: 10rpx;
			background-color: #f5f5f5;
		}

		.combo-cell-info {
			flex: 1;
			min-width: 0;
			margin: 0 40rpx 0 20rpx;
			display: flex;
			flex-direction: column;
		}

		.combo-cell-name {
			font-size: 26rpx;
			color: #333;
			line-height: 1.4;
			overflow: hidden;
			text-overflow: ellipsis;
			white-space: nowrap;
		}

		.combo-cell-spec {
			margin-top: 6rpx;
			font-size: 24rpx;
			color: #999;
			line-height: 1.4;
			overflow: hidden;
			text-overflow: ellipsis;
			white-space: nowrap;
		}

		.combo-cell-right {
			flex-shrink: 0;
			display: flex;
			flex-direction: column;
			align-items: flex-end;
		}

		.combo-cell-price {
			font-size: 26rpx;
			color: #333;
			line-height: 1.4;
		}

		.combo-cell-num {
			font-size: 24rpx;
			color: #999;
			line-height: 1.4;
		}

		.combo-more {
			display: flex;
			flex-direction: row;
			align-items: center;
			justify-content: center;
			padding: 4rpx 0 8rpx;
		}

		.combo-more-tx {
			font-size: 24rpx;
			color: #999;
		}

		.combo-more-arrow {
			width: 14rpx;
			height: 14rpx;
			margin-left: 10rpx;
			margin-top: -6rpx;
			border-right: 2rpx solid #999;
			border-bottom: 2rpx solid #999;
			transform: rotate(45deg);
			transition: transform .2s;
		}

		.combo-more-arrow--up {
			margin-top: 6rpx;
			transform: rotate(-135deg);
		}
	}

	.goods-item {
		padding: 30rpx 40rpx 0;
		box-sizing: border-box;
		display: flex;
		position: relative;

		.goods-item_image {
			width: 162rpx;
			height: 162rpx;
			flex-shrink: 0;
			border-radius: 10px;
		}

		.goods-item_info-num {
			color: #8E8E8E;
			letter-spacing: 1px;
			font-size: 24rpx;
		}

		.goods-item_info {
			margin-left: 25rpx;
			transform: translateY(-5rpx);

			.goods-item_info-price {
				color: #E97070;
				font-size: 24rpx;
				display: flex;

			}

			.goods-item_info-name {
				font-weight: 500;
				color: #2B2B2B;

				.goods-name-lh {
					line-height: 1.4;
					display: inline-block;
					display: -webkit-box;
					-webkit-line-clamp: 2;
					overflow: hidden;
					text-overflow: ellipsis;
					-webkit-box-orient: vertical;
				}
			}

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

			.goods-item_info-size {
				display: inline-block;
				font-size: 22rpx;
				color: #9E9E9E;
				border-radius: 4px;
			}
		}
	}
}

.old-price {
	color: #9c9c9c;
	text-decoration-line: line-through;
}

.goods-deliver {
	height: 80rpx;
	line-height: 80rpx;
	display: flex;
	width: 92%;
	margin: 0 auto;
	padding: 0 30rpx;
	box-sizing: border-box;
	background: #FFFFFF;
	border-radius: 0 0 10px 10px;

	view {
		font-size: 26rpx;
		line-height: 80rpx;
		font-weight: 500;
	}

	view:first-child {
		font-size: 26rpx;
		line-height: 80rpx;
		font-weight: 300;
	}
}

.address-item {
	display: flex;
	margin: 20rpx 20rpx 0;
	padding-top: 0;
	background: #FFFFFF;
	border-radius: 10px;
	box-sizing: border-box;

	.addr-icon {
		flex-shrink: 0;
		margin-left: 20rpx;
		width: 48rpx;
		height: 48rpx;
	}

	.address-item-tips {
		width: 100%;
		min-height: 164rpx;
		text-align: center;
		font-size: 26rpx;
		color: #838383;
		line-height: 164rpx;
	}

	.address-item_info {
		min-height: 160rpx;
		margin-left: 20rpx;
		box-sizing: border-box;

		.address-item_info-mobile {
			text {
				font-size: 32rpx;
				font-weight: 500;
			}

			transform: translateY(-2rpx);
		}

		.address-item_info-detailAddress {
			min-height: 44rpx;
			line-height: 44rpx;
			font-size: 32rpx;
			font-weight: 500;
		}

		.address-item_info-default {
			margin-left: 18rpx;
			border-radius: 8px;
			padding: 0 24rpx;
			font-size: 20rpx !important;
			display: inline-block;
			transform: translateY(-5rpx);
			min-width: 2em;
			text-align: center;
		}

		.address-item_info-mobile text:first-child {
			margin-right: 12rpx;
		}

		.address-item_info-address {
			font-size: 26rpx;
			color: #999;
			line-height: 1.2;
		}
	}

	.address-item_update {
		align-items: center;
		display: flex;
		margin-right: 30rpx;

		image {
			width: 28rpx;
			height: 28rpx;
		}
	}
}

.msg-area {
	width: 100%;
	height: 60rpx;
	color: #838383 !important;
	font-size: 28rpx !important;
}


.r-price-tx {
	margin-left: 20rpx;
	color: #333;
}

.mintxt {
	padding: 0 8rpx;
	background-color: #af53d9;
	border-radius: 10rpx;
	color: #fff;
	font-size: 24rpx;
	transform: scale(.85);
}


.mzsm-out-box {
	padding-bottom: 30rpx;
	width: 600rpx;
	background-color: #fff;
	border-radius: 36rpx;

	.mzsm-title-dot {
		width: 12rpx;
		height: 12rpx;
		background: #FF5500;
		transform: rotate(45deg);
	}

	.mzsm-bg {
		border-radius: 36rpx;
		//background-image: linear-gradient(to bottom, #067a6d, #fff);
		box-sizing: border-box;
		padding: 10rpx 10rpx 0 10rpx;
	}

	.mzsm-title-bg {
		border-radius: 36rpx 36rpx 0 0;
		background-color: #fff;
	}

	.mzsm-title-bar {
		padding: 30rpx 0;
	}

	.mzsm-title {
		padding: 0 16rpx;
		font-size: 34rpx;
	}

	.mzsm-rich-warpper {
		margin: 0rpx 30rpx;
		background-color: #f9fbfa;
		box-sizing: border-box;
		padding: 0rpx 20rpx 0rpx;
	}

	.mzsm-content {
		height: 700rpx;
	}

	.mzsm-rich-text {
		font-size: 30rpx;
		background-color: rgba(255, 255, 255, 0);
	}

	.mzsm-book-tx {
		margin: 10rpx 40rpx 30rpx;
	}

	.mzsm-book {
		color: #145ff2;
	}

	.mzsm-btn {
		height: 70rpx;
		font-size: 28rpx;
		line-height: 70rpx;
		border-radius: 100rpx;
		padding: 0 60rpx;
	}

	.lock-w {
		width: 4em;
	}

	.mzsm-btn-no {
		border: 1px solid #8a8a8a;
		color: #666666;
	}

	.mzsm-btn-empty {
		background-color: #ccc;
		color: #fff;
	}

	.mzsm-btn-active {
		background-image: linear-gradient(to right, #FE3C3D, #FE3C3D);
		color: #fff;
	}

	.mzsm-btn-box {
		margin-top: 30rpx;
	}
}

.popBg {
	background-color: rgba(0, 0, 0, .6);
	position: fixed;
	top: 0;
	bottom: 0;
	left: 0;
	right: 0;
	z-index: 999;
}

.popB {
	width: 80%;
	margin: 0 auto;
	background-color: #fff;
	position: fixed;
	top: 35%;
	left: 10%;
	right: 10%;
	z-index: 999;
	border-radius: 10rpx;

	.popBH {
		padding: 20rpx 0;
		text-align: center;
		font-size: 36rpx;
	}

	.popBT {
		padding: 20rpx 50rpx;
		text-align: center;
		border-bottom: 2rpx solid #f1f1f1;
	}

	.popBB {
		padding: 20rpx 0;
		text-align: center;
		color: #1989FA;
	}
}

.popup {
	width: 600rpx;
	border-radius: 20rpx;
	background: #fff;
	overflow: hidden;

	.title {
		font-size: 34rpx;
		font-weight: 500;
		border: 1px solid #EEEEEE;
		padding: 20rpx 0;
	}

	.box {
		box-sizing: border-box;
		padding: 0rpx 50rpx;

		.con {
			font-size: 32rpx;
			font-weight: 500;
			word-break: break-all;
			box-sizing: border-box;
			padding: 50rpx 0rpx;
			line-height: 1.5;
		}

		.foot {
			padding-bottom: 40rpx;

			.btn {
				width: 208rpx;
				height: 84rpx;
				background: #CCCCCC;
				border-radius: 60rpx;
				font-size: 30rpx;
				font-weight: bold;
				color: #fff;
			}

			.btn2 {
				background-image: linear-gradient(to right, #FE3C3D, #FE3C3D);
			}
		}
	}
}

.coupon {
	width: 612rpx;
	border-radius: 20rpx;
	background: #fff;
	overflow: hidden;

	.title {
		font-size: 34rpx;
		font-weight: 500;
		border: 1px solid #EEEEEE;
		padding: 14rpx 0;
	}

	.box {
		box-sizing: border-box;
		padding: 0rpx 50rpx;

		.con {
			padding-top: 10rpx;
			max-height: 480rpx;
			overflow-y: auto;
			padding-bottom: 20rpx;

			.item {
				margin-top: 20rpx;

				.img {
					width: 40rpx;
					height: 40rpx;
					margin-right: 40rpx;
				}

				.quan {
					// background-image: url("/static/icon/xfqbg.png");
					background-size: 100% 100%;
					background-repeat: no-repeat;
					width: 384rpx;
					height: 100rpx;
					box-sizing: border-box;
					padding-left: 150rpx;

					.txt {
						font-size: 30rpx;
						font-weight: bolder;
						color: #fff;
						line-height: 1;
						margin-bottom: 6rpx;
					}

					.num {
						color: #fff;
						line-height: 1;
					}
				}
			}
		}

		.tip {
			color: #EB2626;
			font-size: 30rpx;
			margin-bottom: 20rpx;
			padding-left: 20rpx;

			.num {
				margin: 0 6rpx;
			}
		}

		.foot {
			padding-bottom: 40rpx;

			.btn {
				width: 216rpx;
				height: 72rpx;
				background: #FFFFFF;
				border-radius: 60rpx;
				font-size: 30rpx;
				color: #ADADAD;
				border: 1px solid #999;
			}

			.btn2 {
				background: #EC2281;
				border-color: #EC2281;
				color: #fff;
			}
		}

		.nodata {
			text-align: center;
			padding: 100rpx 0;
			color: #aaa;
		}
	}
}

.pay-box {
	background-color: #fff;
	border-radius: 30rpx 30rpx 0 0;
	min-height: 200rpx;
	padding: 30rpx;

	.title {
		text-align: center;
		font-weight: bold;
	}

	.pay-list {
		padding-top: 10rpx;

		.cell {
			padding: 20rpx 0;

			.left {
				align-items: center;
				display: flex;
				align-items: center;

				.img {
					height: 60rpx;
				}

				.img image {
					width: 60rpx;
					height: 60rpx;
					padding-right: 30rpx;
				}

				.name {
					height: 60rpx;
					line-height: 60rpx;
				}

				.redname {
					color: #FC371F;
					font-weight: bold;
				}
			}

			.right {
				image {
					width: 40rpx;
					height: 40rpx;

				}
			}
		}
	}
}
</style>
