<template>
	<mescroll-uni :fixed="false" :down="downOption" :up="upOption" @up="upCallback" @init="mescrollInit">
		<view class="bodys">
			<view class="boxs" v-for="(itms, inds) in list" :key="inds">
				<view class="box-t">
					<!--				<view class="left" @click="go('/pages/shop/shop?id=' + itms.shop.id)"
					v-if="itms.area_code!='health'&&itms.area_code!='task'">
					<image class="img-l" src="/static/icon/s_shop.png" />
					<view class="tet">{{itms.shop != null?itms.shop.name:""}}</view>
					<text class="mintxt" v-if="itms.shop.type == 1">自营</text>
					<text class="arrow-a" style="margin: 0;"></text>
				</view>-->
					<view></view>
					<!--订单状态status:'订单状态（0未付款 1已付款待审核 2已付款待发货 3已发货 4已收货）-->
					<view class="u-p-r-40" :class="statusColor(itms)">
						{{ statusText(itms) }}
					</view>
				</view>
				<view class="box-c" @click="go('/pages/order/detail?id=' + itms.id)">
					<view class="goods-group" v-for="(group, gIndex) in groupsOf(itms)" :key="gIndex">
						<view class="top" v-if="group.parent">
							<view class="top-l cover-img"
								:style="{ backgroundImage: 'url(' + $goodsImgMt(group.parent.goods_image) + ')' }">
							</view>

							<view class="top-r">
								<view class="left">
									<view class="txt-t">{{ group.parent.goods_name }}</view>
									<view
										v-if="group.parent.key_name && (group.parent.key_name + '').indexOf('基础值') == -1 && (group.parent.key_name + '').indexOf('基础模型') == -1"
										class="txt-c flex-1">{{ group.parent.key_name }}</view>

									<view class="u-flex u-m-t-10">
										<text class="pro-dre-coin" v-if="group.parent.pv && group.parent.pv > 0">PV {{
											parseFloat(group.parent.pv) }}</text>
									</view>
								</view>
								<view class="right ">
									<view class="txt-t tx-nowarp">¥{{ parseFloat(group.parent.price) }}</view>
									<view class="txt-d">x{{ group.parent.quantity }}</view>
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
							<view class="combo-cell"
								v-for="(child, cIndex) in comboVisibleChildren(group.children, comboKey(itms.id, gIndex))"
								:key="cIndex">
								<image class="combo-cell-img" :src="$goodsImgMt(child.goods_image)" mode="aspectFill">
								</image>
								<view class="combo-cell-info">
									<text class="combo-cell-name">{{ child.goods_name }}</text>
									<text v-if="comboSpecText(child)" class="combo-cell-spec">{{ comboSpecText(child)
									}}</text>
								</view>
								<view class="combo-cell-right">
									<text class="combo-cell-price">¥{{ parseFloat(child.price) }}</text>
									<text class="combo-cell-num">x{{ child.quantity }}</text>
								</view>
							</view>
							<view class="combo-more" v-if="group.children.length > 2"
								@click.stop="comboToggle(comboKey(itms.id, gIndex))">
								<text class="combo-more-tx">{{ comboIsExpanded(comboKey(itms.id, gIndex)) ? '收起' : '更多'
								}}</text>
								<view class="combo-more-arrow"
									:class="[comboIsExpanded(comboKey(itms.id, gIndex)) ? 'combo-more-arrow--up' : '']">
								</view>
							</view>
						</view>
					</view>

					<view class="bottom">
						共{{ displayQuantity(itms) }}件商品 合计:
						<text class="u-color-333 uni-bold u-font-30 u-m-l-10 u-m-r-10">
							¥{{ parseFloat(itms.total) }}
						</text>
						<text v-if="itms.postage_type == 1">(含运费¥{{ itms.postage_type }})</text>
					</view>
					<view style="text-align: right; font-size: 26rpx;" v-if="itms.deposit_amount > 0">
						订金:
						<text class="u-color-333 uni-bold u-font-30 u-m-l-10 u-m-r-10">
							¥{{ parseFloat(itms.deposit_amount) }}
						</text>
						尾款:
						<text class="u-color-333 uni-bold u-font-30 u-m-l-10 u-m-r-10">
							¥{{ parseFloat(itms.balance_amount) }}
						</text>
					</view>
				</view>

				<view v-if="shouldShowButtons(itms)" style="border-top: 2rpx solid #f1f1f1;" class="u-p-b-20"></view>
				<view class="box-d">
					<text class="btn1 lineBtn" @click="operate(itms, 1)" v-if="isOrderCancellable(itms)">取消订单</text>
					<text class="btn secondaryBtn" @click="operate(itms, 0)" v-if="isOrderPayable(itms)">{{
						payBtnText(itms) }}</text>
					<text class="btn1 lineBtn" @click="operate(itms, 2)" v-if="isDelOrder(itms)">删除订单</text>
					<view class="btn1 lineBtn" @click="operate(itms, 6)" v-if="isLogisticsCheckable(itms)">查看物流</view>
					<text class="btn1 lineBtn" @click="openRightsCoupon(itms)"
						v-if="isRightsCouponVisible(itms)">查看权益券</text>
					<text class="btn defaultBtn" @click="operate(itms, 3)" v-if="isReceiptConfirmable(itms)">确认收货</text>
					<text class="btn secondaryBtn" @click="operate(itms, 5)" v-if="isCommentable(itms)">去评价</text>
					<text class="btn secondaryBtn" @click="operate(itms, 4)"
						v-if="isAfterSaleApplicable(itms)">申请售后</text>
				</view>
			</view>
		</view>
		<!-- 支付尾款提示弹窗 -->
		<uni-popup ref="balanceTipPopup" type="center" :mask-click="false">
			<view class="tipPup">
				<view class="tipPup-top-nl">温馨提示</view>
				<view class="tipPup-center" style="text-align: center; line-height: 1.6;">
					<view>尾款支付完成后，礼包权益立即生效。</view>
					<view>权益生效后，将不支持7天无理由退货。</view>
				</view>
				<view class="tipPup-btn">
					<view class="tipPup-btn tipPup-cancel" @tap="closeBalanceTip">再想想</view>
					<view class="tipPup-btn tipPup-confirm" @tap="confirmBalancePay">去支付</view>
				</view>
			</view>
		</uni-popup>
		<!-- 权益券弹窗 -->
		<uni-popup ref="rightsPopup" type="center" :mask-click="false">
			<view class="rights-popup">
				<view class="rights-popup-header">
					<text class="rights-popup-title">权益券({{ rightsTotal }})</text>
					<view class="rights-popup-close" @click="closeRightsCoupon">
						<image src="/static/icon/close.png" />
					</view>
				</view>
				<scroll-view class="rights-popup-scroll" scroll-y>
					<view class="rights-group" v-for="(group, gIndex) in rightsGroups" :key="gIndex">
						<view class="rights-group-title flex-row ag-ct">
							<text class="rights-group-bar"></text>
							<text class="rights-group-name">{{ group.goods_name }}权益券</text>
						</view>
						<view class="rights-row" v-for="(item, cIndex) in group.list" :key="cIndex">
							<view class="rights-code-dot" :class="[item.status == 0 ? '' : 'rights-code-dot--used']">
							</view>
							<text class="rights-code" :class="[item.status == 0 ? '' : 'rights-code--used']">{{
								formatRightsCode(item.code) }}</text>
							<text class="rights-status"
								:class="[item.status == 0 ? 'rights-status--unused' : 'rights-status--used']">{{
									rightsStatusText(item.status) }}</text>
							<view class="rights-copy"
								:class="[item.status == 0 ? 'rights-copy--active' : 'rights-copy--disabled']"
								@click="copyRightsCode(item)">复制</view>
						</view>
					</view>
					<view v-if="rightsGroups.length === 0" class="rights-empty">暂无权益券</view>
				</scroll-view>
			</view>
		</uni-popup>
	</mescroll-uni>
</template>

<script>
import { mallOrderList, orderInfo } from "../../api/";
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
				noMoreSize: 1, //如果列表已无数据,可设置列表的总数量要大于半页才显示无更多数据;避免列表数据过少(比如只有一条数据),显示无更多数据会不好看; 默认5
				empty: {
					tip: '暂无数据', // 提示
				}
			},
			popShow: false,
			info: "",
			opType: 0,
			curBalanceOrder: null, //当前点击支付尾款的订单
			comboExpanded: {}, //礼包内商品展开状态
			rightsGroups: [], //权益券弹窗分组数据
			rightsTotal: 0, //权益券总数
		}
	},

	props: {
		i: Number, // 每个tab页的专属下标
		index: { // 当前tab的下标
			type: Number,
			default() {
				return 0
			}
		},
		Dates: {
			type: String,
			default: ''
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
		Dates(val) {
			if (this.i === this.index) {
				if (this.mescroll) {
					this.list = []; //清空
					this.mescroll.resetUpScroll();
				}
			}
		}
	},
	methods: {
		mescrollInit(mescroll) {
			this.mescroll = mescroll;
		},

		upCallback(page) {
			const param = {
				page: page.num,
				limit: page.size,
				status: this.i < 2 ? this.i - 1 : this.i,//订单状态（-1全部，0未付款 1已付款待审核 2已付款待发货 3已发货 4已收货）
			};
			getRequest(mallOrderList, param).then(({
				data: {
					code,
					data,
					msg
				}
			}) => {
				if (code === 0) {
					let arr = data || [];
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
			switch (itms.status) {
				case 0:
					return itms.status_cx !== 0 ? 'u-999-color' : itms.pay_status == 5 ? 'status-red' : 'mainColor';
				case 1:
					return 'status-blue';
				default:
					return itms.status_re != 0 ? 'status-red' : 'mainColor';
			}
		},
		statusText(itms) {
			// 检查 itms 是否存在
			if (!itms) {
				return ''; // 或者返回一个默认的错误提示
			}

			// <!--订单状态status:'订单状态（0未付款 1已付款待审核 2已付款待发货 3已发货 4已收货）-->
			switch (itms.status) {
				// case 0:
				// 	return itms.status_cx !== 0 ? '已取消' : itms.pay_status == 5 ? '审核失败' : '待付款';
				// case 1:
				// 	return '审核中';
				// case 2:
				//   return '待发货';
				// case 3:
				//   return '待收货';
				// case 4:
				//   return itms.is_comment==1?'已完成':'待评价';
				default:
					return itms.status_name;
			}
		},

		//支付按钮文案（与订单详情一致：礼包 paid_stage=0 支付订金、paid_stage=1 支付尾款，普通去支付）
		payBtnText(itms) {
			const isGift = itms.is_gift == 1;
			if (itms.need_balance_pay == 1 || itms.paid_stage == 1) return '支付尾款';
			if (itms.paid_stage == 0 && isGift) return '支付订金';
			return '去支付';
		},

		operate(e, type) {
			// 去付款
			if (type == 0) {
				// 支付尾款（礼包 paid_stage==1 / need_balance_pay==1）前需弹窗提示
				if (e.paid_stage == 1 || e.need_balance_pay == 1) {
					this.curBalanceOrder = e;
					this.$refs.balanceTipPopup.open();
					return;
				}
				this.doPay(e);
			}

			// 取消订单&&删除订单&&确认收货
			if (type == 1 || type == 2 || type == 3) {
				// 向父页面传值
				uni.$emit("globleEvent", {
					popShow: true,
					info: e,
					opType: type,
				})
				return;
			}

			// 申请售后
			if (type == 4) return uni.navigateTo({
				url: "/pages/postsale/apply?id=" + e.id
			})

			// 去评价
			if (type == 5) return uni.navigateTo({
				url: "/pages/assess/assess?order_id=" + e.id
			})

			// 查看物流
			if (type == 6) {
				if (e.ship_status == 0) {
					uni.navigateTo({
						url: "/pages/logistics/details?order_sn=" + e.order_sn + "&type=0",
					})
				} else {
					uni.navigateTo({
						url: "/pages/logistics/list?order_sn=" + e.order_sn + "&type=0" +
							"&ship_status=" + e.ship_status + "&order_id=" + e.id,
					})
				}
				return
			}
		},

		doPay(e) {
			let payPrice = e.total;
			if (e.is_gift == 1) {
				payPrice = e.paid_stage == 1 ? e.balance_amount : e.deposit_amount;
			}
			uni.navigateTo({
				url: "/pages/payment/payment?order_sn=" + e.merge_order_no + '&price=' + payPrice + '&expire_time=' + e.expire_time + '&identifier=' + e.identifier + '&area_code=shop'
			});
		},
		closeBalanceTip() {
			this.$refs.balanceTipPopup.close();
		},
		confirmBalancePay() {
			this.$refs.balanceTipPopup.close();
			if (this.curBalanceOrder) this.doPay(this.curBalanceOrder);
		},
		shouldShowButtons(itms) {//底部按钮是否显示
			return (
				this.isOrderCancellable(itms) || this.isOrderPayable(itms) || this.isLogisticsCheckable(itms) || this.isReceiptConfirmable(itms) || this.isCommentable(itms) || this.isDelOrder(itms) || this.isAfterSaleApplicable(itms) || this.isRightsCouponVisible(itms)
			);
		},
		isOrderCancellable(itms) {//取消订单
			return [0, 7, 10].includes(itms.status);
		},
		isOrderPayable(itms) {//去支付
			return [0, 7, 10].includes(itms.status);
		},
		isLogisticsCheckable(itms) {//查看物流（需要收货地址的订单才有物流）
			return [3, 4, 9].includes(itms.status) && Number(itms.need_shipping) === 1;
		},
		isReceiptConfirmable(itms) {//确认收货
			return itms.status === 3 && itms.quantity === itms.ship_quantity;
		},
		isCommentable(itms) {//去评价
			return itms.status === 4
		},
		isDelOrder(itms) {//删除订单
			return itms.status === 8;
		},
		isAfterSaleApplicable(itms) {//申请售后（礼包不支持售后）
			return (
				[2, 3, 4, 7, 9].includes(itms.status) // 已付款待发货、已发货、已收货、退款失败、已完成
				&& itms.orderGoods[0] && Number(itms.is_gift) !== 1
			);
		},
		//礼包父子项分组：父行 combo_id=0，子行 combo_id==父行goods_id
		groupsOf(itms) {
			const list = (itms && itms.orderGoods) || [];
			const parents = list.filter(r => !r.combo_id || Number(r.combo_id) === 0);
			const children = list.filter(r => Number(r.combo_id) > 0);
			const groups = parents.map(p => ({
				parent: p,
				children: children.filter(c => Number(c.combo_id) === Number(p.goods_id))
			}));
			//未匹配到父行的子行，归入最后一个父行，避免丢商品
			const unmatched = children.filter(c => !parents.some(p => Number(p.goods_id) === Number(c.combo_id)));
			if (unmatched.length) {
				if (groups.length) {
					groups[groups.length - 1].children = groups[groups.length - 1].children.concat(unmatched);
				} else {
					groups.push({ parent: unmatched[0], children: unmatched.slice(1) });
				}
			}
			return groups;
		},
		//跳转商品详情（礼包子商品）
		goGoodsDetail(itm) {
			if (!itm || !itm.goods_id) return;
			uni.navigateTo({
				url: '/pages/mall/productDetails?id=' + itm.goods_id
			});
		},
		//礼包展开状态 key（按订单+分组区分）
		comboKey(orderId, gIndex) {
			return orderId + '_' + gIndex;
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
			return (children || []).reduce((n, c) => n + (parseFloat(c.quantity) || 0), 0);
		},
		//礼包子商品规格文案（与主商品一致，过滤基础值/基础模型）
		comboSpecText(child) {
			if (!child) return '';
			const spec = (child.key_name || child.sku || '') + '';
			if (!spec) return '';
			if (spec.indexOf('基础值') > -1 || spec.indexOf('基础模型') > -1) return '';
			return spec;
		},
		//底部“共X件”：礼包时取（子商品数量之和 × 主商品数量）
		displayQuantity(itms) {
			let total = 0;
			let hasChildren = false;
			this.groupsOf(itms).forEach(g => {
				if (g.children && g.children.length) {
					hasChildren = true;
					const childSum = g.children.reduce((n, c) => n + (parseFloat(c.quantity) || 0), 0);
					const parentQty = parseFloat(g.parent && g.parent.quantity) || 1;
					total += childSum * parentQty;
				}
			});
			return hasChildren ? total : itms.quantity;
		},
		//是否显示“查看权益券”（已完成且含权益券/虚拟子项）
		isRightsCouponVisible(itms) {
			const hasVirtual = ((itms && itms.orderGoods) || []).some(g => Number(g.is_virtual) === 1);
			return itms && [2, 3, 4, 9].includes(itms.status) && hasVirtual;
		},
		//打开权益券弹窗（列表无完整码时拉取订单详情）
		openRightsCoupon(itms) {
			const codes = (itms && Array.isArray(itms.virtual_codes)) ? itms.virtual_codes : [];
			if (codes.length) {
				this.setRightsCoupon(codes);
				this.$refs.rightsPopup.open();
				return;
			}
			uni.showLoading({
				title: '加载中'
			});
			getRequest(orderInfo, {
				order_id: itms.id
			}).then(({ data: { code, data, msg } }) => {
				uni.hideLoading();
				if (code === 0) {
					const list = Array.isArray(data.virtual_codes) ? data.virtual_codes : [];
					const fallback = list.length ? list : (data.order_goods || [])
						.filter(g => Number(g.is_virtual) === 1 && g.code)
						.map(g => ({
							goods_id: g.goods_id,
							goods_name: g.goods_name,
							code: g.code,
							status: Number(g.code_status) || 0
						}));
					this.setRightsCoupon(fallback);
					this.$refs.rightsPopup.open();
				} else {
					uni.showToast({
						title: msg || '获取权益券失败',
						icon: 'none'
					});
				}
			}).catch(() => {
				uni.hideLoading();
				uni.showToast({
					title: '网络错误，请重试',
					icon: 'none'
				});
			});
		},
		//组装权益券分组数据
		setRightsCoupon(list) {
			const groups = [];
			(list || []).forEach(item => {
				let group = groups.find(g => g.goods_name === item.goods_name);
				if (!group) {
					group = { goods_name: item.goods_name, list: [] };
					groups.push(group);
				}
				group.list.push({
					...item,
					status: Number(item.status)
				});
			});
			this.rightsGroups = groups;
			this.rightsTotal = groups.reduce((n, g) => n + g.list.length, 0);
		},
		closeRightsCoupon() {
			this.$refs.rightsPopup.close();
		},
		//权益券码展示（每4位加空格，仅展示用）
		formatRightsCode(code) {
			if (!code) return '';
			return (code + '').replace(/(.{4})/g, '$1 ').trim();
		},
		//权益券状态文案
		rightsStatusText(status) {
			const s = Number(status);
			if (s === 1) return '已兑换';
			if (s === 2) return '已作废';
			return '未使用';
		},
		//复制权益券码（仅未使用可复制）
		copyRightsCode(item) {
			if (!item || Number(item.status) !== 0 || !item.code) return;
			uni.setClipboardData({
				data: item.code,
				success: () => {
					uni.showToast({
						title: '复制成功'
					});
				}
			});
		},
		go(e) {
			uni.navigateTo({
				url: e + "&odType=" + this.i,
			})
		},
	}
}
</script>

<style lang="less">
.bodys {
	//padding: 0 20rpx;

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
		//border-radius: 20rpx;

		.box-t {
			padding: 16rpx 0 0;
			display: flex;
			justify-content: space-between;
			align-items: center;

			.left {
				padding: 0 0 0 20rpx;
				display: flex;
				align-items: center;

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
			padding: 0 40rpx 6rpx;

			.goods-group {
				.combo-box {
					padding: 14rpx 0;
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
							font-weight: 500;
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
						justify-content: flex-start;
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
				//margin: 30rpx 0 0 0;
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
				margin: 0 0 0 20rpx;
				border-radius: 60rpx;
				text-align: center;
			}
		}
	}

	.status {
		&-red {
			color: #F81435;
		}

		&-blue {
			color: #1B86E9;
		}
	}

	.pro-dre-coin {
		color: #999;
		border: 1px solid #999;
		border-radius: 3px;
		font-size: 11px;
		padding: 0 8px;
	}
}

/* 权益券弹窗 */
.rights-popup {
	width: 620rpx;
	background: #fff;
	border-radius: 24rpx;
	overflow: hidden;
}

.rights-popup-header {
	position: relative;
	padding: 26rpx 0;
	border-bottom: 1px solid #f0f0f0;
}

.rights-popup-title {
	display: block;
	text-align: center;
	font-size: 32rpx;
	font-weight: 600;
	color: #333;
}

.rights-popup-close {
	position: absolute;
	right: 20rpx;
	top: 20rpx;
	width: 44rpx;
	height: 44rpx;
	display: flex;
	align-items: center;
	justify-content: center;

	image {
		width: 30rpx;
		height: 30rpx;
	}
}

.rights-popup-scroll {
	max-height: 720rpx;
	padding: 10rpx 30rpx 70rpx;
	box-sizing: border-box;
}

.rights-group {
	margin-top: 24rpx;
}

.rights-group-title {
	margin-bottom: 10rpx;
}

.rights-group-bar {
	width: 6rpx;
	height: 28rpx;
	background: #FA4734;
	border-radius: 4rpx;
	margin-right: 12rpx;
}

.rights-group-name {
	font-size: 28rpx;
	font-weight: 600;
	color: #333;
}

.rights-row {
	display: flex;
	align-items: center;
	padding: 16rpx 0;
	border-bottom: 1px solid #f5f5f5;
}

.rights-code-dot {
	flex-shrink: 0;
	width: 12rpx;
	height: 12rpx;
	margin-right: 14rpx;
	border-radius: 50%;
	background-color: #333;
}

.rights-code-dot--used {
	background-color: #d5d5d5;
}

.rights-code {
	flex: 1;
	font-size: 28rpx;
	color: #333;
	word-break: break-all;
}

.rights-code--used {
	color: #bbb;
}

.rights-status {
	margin: 0 16rpx;
	font-size: 26rpx;
}

.rights-status--unused {
	color: #FA4734;
}

.rights-status--used {
	color: #bbb;
}

.rights-copy {
	flex-shrink: 0;
	width: 108rpx;
	height: 52rpx;
	line-height: 52rpx;
	text-align: center;
	border-radius: 26rpx;
	font-size: 26rpx;
}

.rights-copy--active {
	color: #FA4734;
	border: 1px solid #FA4734;
}

.rights-copy--disabled {
	color: #bbb;
	border: 1px solid #ddd;
}

.rights-empty {
	padding: 80rpx 0;
	text-align: center;
	color: #999;
	font-size: 28rpx;
}
</style>
