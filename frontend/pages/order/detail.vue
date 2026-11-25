<template>
	<view class="">
		<nav-bar title="订单详情" @click-left="back" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>
		<view class="box">
			<view class="header-d">
				<view class="top">
					<image class="img-l" src="/static/icon/wait.png" />
					<view class="txt-r">
						<!--	-->
						{{ data.status_name }}
					</view>
				</view>
				<view class="u-red-color u-m-t-20 u-m-b-10 u-p-l-60 u-p-r-60 u-text-left u-flex u-col-top"
					v-if="firstPay && firstPay.status == 5 && data.status == 10">
					<view style="word-break: keep-all;">原因：</view>
					<view>{{ firstPay.about }}</view>
				</view>
				<view class="time"
					v-if="expire_time > 0 && !data.fact_finish && data.status == 0 && data.status_cx == 0">
					请在{{ tmOut }}内完成支付
				</view>
			</view>

			<!--纯虚拟/全虚拟礼包：不展示收货地址-->
			<view class="body" style="margin-top: 0" v-if="needShipping">
				<view class="minbox-t">
					<view class="img-o">
						<image class="img" src="/static/img/dz.png" />
					</view>

					<view class="box-o">
						<view class="top">{{ data.shipping_name || '' }} {{ data.shipping_tel || '' }}</view>
						<view class="bottom">地址：{{ data.shipping_area + data.shipping_address + data.shipping_house }}
						</view>
					</view>

					<view class="edit-addr" v-if="canEditAddress" @click="openEditAddress">
						<image class="edit-addr-icon" src="/static/img/address_list_update.png" />
					</view>
				</view>
			</view>

			<view class="body">
				<view class="minbox-c u-p-t-10">
					<!--					<view class="top">
						<view class="left" v-if="data.area_code!='health'&&data.area_code!='task'"
							@click="goPage('/pages/shop/shop?id=' + data.shop.id)">
							<image class="img-l" src="/static/mall/s_shop.png" />
							<view class="txt">{{data.shop.name}}</view>
							<text class="mintxt" v-if="data.shop.type == 1">自营</text>
							<text class="arrow-a" style="margin: 0;"></text>
						</view>
					</view>-->
					<view class="center">
						<view class="goods-group" v-for="(group, gIndex) in goodsGroups" :key="gIndex">
							<view class="item" v-if="group.parent" @click="goGoodsDetail(group.parent)">
								<view class="item-img cover-img"
									:style="{ backgroundImage: 'url(' + $goodsImgMt(group.parent.goods_image) + ')' }">
								</view>

								<view class="item-box">
									<view class="box-l">
										<view class="txt-t">{{ group.parent.goods_name }}</view>
										<template v-if="data.discount">
											<view v-if="data.discount.redeem_type == 0 && data.discount.discount > 0"
												class="dre">
												{{ data.discount.name }} <text
													v-if="data.discount.discount > 0 && data.discount.discount < 10">({{
														parseFloat(data.discount.discount) + '折' }})</text>
											</view>
											<text v-else-if="data.discount.name" class="dre">{{ data.discount.name
											}}</text>
										</template>
										<view class="txt-c">
											{{ group.parent.key_name }}</view>
										<view class="u-flex u-m-t-10">
											<text class="pro-dre-coin"
												v-if="group.parent.pv && parseFloat(group.parent.pv) > 0">PV
												{{ parseFloat(group.parent.pv) }}</text>
										</view>
									</view>
									<view class="box-r">
										<view class="txt-t">¥{{ parseFloat(group.parent.price) }}</view>
										<view class="txt-d">
											x{{ group.parent.quantity }}
											<text style="margin-left: 10rpx;white-space: nowrap;"
												v-if="group.parent.ship_quantity > 0 && group.parent.quantity != group.parent.ship_quantity">(已发货{{
													group.parent.ship_quantity }}件)</text>
										</view>
									</view>
								</view>
							</view>
							<!-- 礼包内含商品 -->
							<view class="combo-box" v-if="group.children.length > 0">
								<view class="combo-box-header flex-row ag-ct">
									<text class="combo-box-bar"></text>
									<text class="combo-box-title">礼包内含以下 {{ comboTotalCount(group.children) }}
										件精选商品</text>
									<view class="combo-box-line"></view>
								</view>
								<view class="combo-cell"
									v-for="(child, cIndex) in comboVisibleChildren(group.children, gIndex)"
									:key="cIndex" @click="goGoodsDetail(child)">
									<image class="combo-cell-img" :src="$goodsImgMt(child.goods_image)"
										mode="aspectFill">
									</image>
									<view class="combo-cell-info">
										<text class="combo-cell-name">{{ child.goods_name }}</text>
										<text v-if="comboSpecText(child)" class="combo-cell-spec">{{
											comboSpecText(child)
										}}</text>
									</view>
									<view class="combo-cell-right">
										<text class="combo-cell-price">¥{{ parseFloat(child.price) }}</text>
										<text class="combo-cell-num">x{{ child.quantity }}</text>
									</view>
								</view>
								<view class="combo-more" v-if="group.children.length > 2" @click="comboToggle(gIndex)">
									<text class="combo-more-tx">{{ comboIsExpanded(gIndex) ? '收起' : '更多' }}</text>
									<view class="combo-more-arrow"
										:class="[comboIsExpanded(gIndex) ? 'combo-more-arrow--up' : '']"></view>
								</view>
							</view>
						</view>
						<view class="item-foot">
							共{{ displayQuantity }}件商品 合计:
							<text class="u-price-color u-m-l-10 u-m-r-10 u-font-30 uni-bold">
								¥{{ parseFloat(data.total) }}
							</text>
						</view>
					</view>

					<!--					<view class="bottom" @click="goKeFu()">-->
					<!--						<image class="img-l" src="/static/icon/kf.png" />-->
					<!--						<text>联系客服</text>-->
					<!--					</view>-->
				</view>
			</view>
			<view class="body u-p-t-20 u-p-b-10">
				<view class="minbox-d" @click="copy(data.order_sn)">
					<view class="left txt">订单编号：</view>
					<view class="right txt" style="font-weight: 700;">{{ data.order_sn }}
						<image src="/static/image/copy1.png" class="copy-icon" />
					</view>
				</view>
				<view class="minbox-d">
					<view class="left txt">下单时间：</view>
					<view class="right txt" style="font-weight: 700;">
						{{ data.create_time }}
					</view>
				</view>
				<view class="u-p-t-10" v-if="data.status !== 0 || payInfoList.length > 0">
					<view class="minbox-d">
						<view class="left txt">支付方式：</view>
						<view class="right txt" style="font-weight: 700;">
							{{ payDisplayName }}
							<text v-if="payInfoList.length > 0" class="pay-records-link" @click="openPayInfo">查看</text>
						</view>
					</view>
				</view>
				<view class="minbox-d">
					<view class="left txt">配送方式：</view>
					<view class="right txt" style="font-weight: 700;">
						{{
							data.postage_type == -1 ? "到付" :
								data.postage_type == 0 ? "包邮" :
									data.postage_type == 1 ? "不包邮" :
										""
						}}
					</view>
				</view>
				<view class="minbox-d">
					<view class="left txt" style="border-bottom: 2rpx solid #f1f1f1">买家留言：</view>
					<view class="right txt"
						style="border-bottom: 2rpx solid #f1f1f1;font-weight: 700;white-space: normal;word-break: break-all;">
						{{ data.remarks }}</view>
				</view>

				<view class="minbox-d">
					<view class="left txt">商品总额</view>
					<view class="right txt" style="text-align: right;font-weight: 700;">¥{{ parseFloat(data.total) }}
					</view>
				</view>
				<view class="minbox-d" v-if="data.area_code == 'exchange' && data.ex_points > 0 && data.money > 0">
					<view class="left txt" style="width: 10em;">
						{{ data.discount.coin_name }}抵扣
					</view>
					<view class="right txt" style="text-align: right;font-weight: 700;">
						-{{ data.ex_type == 15 ? parseFloat(data.ex_points) + data.discount.coin_name : "¥" +
							parseFloat(data.ex_finish) }}
					</view>
				</view>
				<view class="minbox-d" v-if="data.deduction_name">
					<view class="left txt">{{ data.deduction_name }}抵扣</view>
					<view class="right txt" style="text-align: right;font-weight: 700;">
						¥{{ parseFloat(data.deduction_amount) }}</view>
				</view>
				<view class="minbox-d">
					<view class="left txt">运费</view>
					<view class="right txt" style="text-align: right;font-weight: 700;">
						¥{{ parseFloat(data.postage) }}</view>
				</view>


				<view class="u-p-b-10 u-p-t-10 u-p-l-20 u-p-r-20" style="text-align: right;" v-if="isGiftOrder">
					<view class="u-font-26">订金 ¥{{ parseFloat(data.deposit_amount) }} 尾款
						¥{{ parseFloat(data.balance_amount) }}
					</view>
				</view>

				<view class="u-p-b-10 u-p-t-10 u-p-l-20 u-p-r-20 u-flex u-row-right u-flex" style="text-align: right;"
					v-if="data.status != 8">
					<view class="u-font-26">{{ isOrderPayable ? "需付款" : "已付款" }}：</view>
					<view class="u-price-color uni-bold">
						<view>
							<view class="u-font-30">
								¥{{ parseFloat(isGiftOrder ? (
									data.status == 5 || data.status == 6 || data.paid_stage == 0
										? data.deposit_amount
										: data.paid_stage == 1
											? data.balance_amount
											: data.finish
								) : data.finish) }}
							</view>
						</view>
					</view>
				</view>
			</view>


			<view class="foot" v-if="shouldShowButtons">
				<view class="btns lineBtn" @click="operate(0)" v-if="isOrderCancellable">取消订单</view>
				<view class="btns1 defaultBtn" @click="operate(1)" v-if="isOrderPayable">{{ data.paid_stage == 1 ?
					'支付尾款'
					:
					(data.paid_stage == 0 && isGiftOrder ? '支付订金' : '去支付') }}</view>
				<view class="btns lineBtn" @click="operate(2)" v-if="isLogisticsCheckable">查看物流</view>
				<view class="btns lineBtn" @click="openRightsCoupon" v-if="hasRightsCoupon">查看权益券</view>
				<!--        <view class="btns1 lineBtn" @click="goKeFu()" v-if="isCustomerServiceAccessible">联系客服</view>-->
				<view class="btns1 defaultBtn" @click="operate(7)" v-if="isReceiptConfirmable">确认收货</view>
				<view class="btns1 secondaryBtn" @click="operate(4)" v-if="isAfterSaleApplicable">申请售后</view>
				<view class="btns1 secondaryBtn" @click="operate(5)" v-if="isCommentable">去评价</view>
			</view>

			<uni-popup ref="popPopup" type="center" :mask-click="false">
				<view class="tipPup">
					<view class="tipPup-top-nl">温馨提示</view>
					<view class="tipPup-center" style="text-align: center;">
						<view>{{ type == 0 ? '是否取消订单' : '是否确认收货' }}?</view>
					</view>
					<view class="tipPup-btn">
						<view class="tipPup-btn tipPup-cancel" @tap="closePop">取消</view>
						<view class="tipPup-btn tipPup-confirm" @tap="operates()">确认</view>
					</view>
				</view>
			</uni-popup>
			<!-- 支付记录弹窗 -->
			<uni-popup ref="payInfoPopup" type="center" :mask-click="false">
				<view class="pay-records">
					<view class="pay-records-title">支付详情</view>
					<scroll-view class="pay-records-scroll" scroll-y>
						<view class="pay-record-card" v-for="(p, i) in payInfoList" :key="i">
							<view class="pay-record-row" @click="copy(p.from_id)">
								<text class="pay-record-label">支付单号</text>
								<text class="pay-record-value">{{ p.from_id }}</text>
								<image src="/static/image/copy1.png" class="copy-icon" />
							</view>
							<view class="pay-record-row">
								<text class="pay-record-label">支付方式</text>
								<text class="pay-record-value">{{ p.payment_name }}</text>
							</view>
							<view class="pay-record-row">
								<text class="pay-record-label">金额</text>
								<text class="pay-record-value">¥{{ parseFloat(p.finish) }}（{{ p.status_name }}）</text>
							</view>
							<view class="pay-record-row">
								<text class="pay-record-label">支付时间</text>
								<text class="pay-record-value">{{ p.create_time }}</text>
							</view>
							<view class="pay-record-row" v-for="(it, j) in formatPayInfo(p)" :key="j">
								<text class="pay-record-label">{{ it.label }}</text>
								<image v-if="it.label == '支付凭证'" class="pay-record-voucher"
									:src="payVoucherUrl(it.value)" mode="aspectFit"
									@click="previewPayVoucher(it.value)" />
								<text v-else class="pay-record-value">{{ it.value }}</text>
							</view>
						</view>
					</scroll-view>
					<view class="pay-records-btn secondaryBtn" @click="closePayInfo">关闭</view>
				</view>
			</uni-popup>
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
								<text class="rights-group-name">{{ group.goods_name }}</text>
							</view>
							<view class="rights-row" v-for="(item, cIndex) in group.list" :key="cIndex">
								<view class="rights-code-dot"
									:class="[item.status == 0 ? '' : 'rights-code-dot--used']"></view>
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
		</view>
	</view>

</template>

<script>
import {
	orderCancel,
	orderConfirm,
	orderInfo,
	orderDel,
	orderEditAddress
} from '../../api/';
import ggPopup from "@/components/u-popup/uni-popup.vue";
import { goCustomer } from "../../utils/customer";
import { mapGetters, mapMutations } from "vuex";
import env from '@/config/env';
import { getRequest, postRequest } from '@/utils/net'
export default {
	components: {
		ggPopup
	},
	data() {
		return {
			pdTop: (uni.getSystemInfoSync().statusBarHeight + 10) * 2 + 'rpx',
			padtop: uni.getSystemInfoSync().statusBarHeight + uni.upx2px(30) + 'px',
			heightTop: 0,
			data: {
				shipping_name: "", // 收件人
				shipping_tel: "", // 收件人手机号
				shipping_area: "", // 地区
				shipping_address: "", // 地址
				shipping_house: "", // 楼栋门牌号
				total: "0.00", // 订单总金额
				quantity: 0, // 总数量
				// area_code: "", // 订单类型
				status: 0, // 订单状态status:'订单状态（0未付款 1审核 2待发货 3已发货 4已收货 5退款中 6已退款 7退款失败 8已取消 9已完成 10审核失败）
				status_cx: 0, // 取消订单状态
				orderGoods: [],
				order_sn: "", // 订单号
				merge_order_no: "", // 支付订单号
				create_time: "", // 创建时间
				payment: 0, // 支付方式（1余额 2支付宝 3微信）
				money: "0.00", // 支付金额
				postage: "0.00", // 邮费
				finish: "0.00", // 实付金额
				area_code: "", // 所属区域(common普通商品， exchange换购商品， health组合六将， joint拼购商品， vip尊享商品)
				remarks: "", // 留言
				is_comment: 0, //评价状态
				shop: {
					id: "",
					name: "",
					type: 0,
				},
				discount: {
					coin_id: 0,
					discount: "",
					coin_name: "",
				},
				ex_type: 0,
				ex_points: "",
				ex_finish: "",
				status_pg_name: "", //拼购状态描述
				status_win: 0, //拼中状态（0。未拼中， 1.已拼中）
				type: 0,
				trade_status: [],
				fact_finish: '',
				order_goods: [],//订单商品
				point_list: [],//点卡列表
				is_gift: 0, //是否礼包订单
				need_shipping: 1, //是否需要收货地址（纯虚拟/全虚拟礼包=0）
				virtual_codes: [], //权益券（虚拟兑换码）

				pay_info: [],//支付记录列表（数组，第一条为最新一笔）status：支付状态【0待支付、1待审核、2已支付、3取消支付、4已退款、5审核失败】
			},
			order_id: 0,
			num: function (e = "0.00", type) {
				return e.split(".")[type]
			},
			popShow: false,
			shopName: "",
			type: 0,
			odType: 0,
			expire_time: 0,
			timeClear: null,
			tmOut: 0,
			detailPop: false,
			showType: function (e = "") {
				return `${e.slice(0, 4)}......${e.slice(e.length - 4)}`
			},
			datas: {
				address: "",
				tokenid: "",
				standard: "",
				blockchain: "",
			},
			goods_name: "",
			path: "",
			editAddressMode: false,//是否处于编辑收货地址流程（从选择地址页返回时应用）
			comboExpanded: {}, //礼包内商品展开状态
		}
	},

	computed: {
		...mapGetters(["curOrderAddress"]),
		//支付记录列表（兼容单条/多条）
		payInfoList() {
			if (Array.isArray(this.data.pay_info)) return this.data.pay_info;
			return this.data.pay_info ? [this.data.pay_info] : [];
		},
		//第一条 = 最新一笔支付记录
		firstPay() {
			return this.payInfoList[0] || null;
		},
		//支付方式显示名：订单级字段优先，缺失取第一条
		payDisplayName() {
			return this.data.payment_name || (this.firstPay && this.firstPay.payment_name) || '';
		},
		isGiftOrder() {//礼包订单
			return Number(this.data.is_gift) === 1;
		},
		needShipping() {//是否需要收货地址（纯虚拟/全虚拟礼包=0）
			return Number(this.data.need_shipping) === 1;
		},
		//礼包父子项分组：父行 combo_id=0，子行 combo_id==父行goods_id
		goodsGroups() {
			const list = this.data.order_goods || [];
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
		//底部“共X件”：礼包时取（子商品数量之和 × 主商品数量）
		displayQuantity() {
			let total = 0;
			let hasChildren = false;
			this.goodsGroups.forEach(g => {
				if (g.children && g.children.length) {
					hasChildren = true;
					const childSum = g.children.reduce((n, c) => n + (parseFloat(c.quantity) || 0), 0);
					const parentQty = parseFloat(g.parent && g.parent.quantity) || 1;
					total += childSum * parentQty;
				}
			});
			return hasChildren ? total : this.data.quantity;
		},
		//订单是否含权益券（虚拟商品/礼包子虚拟项）
		hasRightsCoupon() {
			const codes = Array.isArray(this.data.virtual_codes) ? this.data.virtual_codes : [];
			const hasVirtual = (this.data.order_goods || []).some(g => Number(g.is_virtual) === 1);
			return [2, 3, 4, 9].includes(this.data.status) && (codes.length > 0 || hasVirtual);
		},
		//权益券按商品名分组（virtual_codes 为空时回退取虚拟子行的 code）
		rightsGroups() {
			let list = Array.isArray(this.data.virtual_codes) ? this.data.virtual_codes.slice() : [];
			if (!list.length) {
				list = (this.data.order_goods || [])
					.filter(g => Number(g.is_virtual) === 1 && g.code)
					.map(g => ({
						goods_id: g.goods_id,
						goods_name: g.goods_name,
						code: g.code,
						status: Number(g.code_status) || 0
					}));
			}
			const groups = [];
			let seq = 0;
			list.forEach(item => {
				seq += 1;
				let group = groups.find(g => g.goods_name === item.goods_name);
				if (!group) {
					group = { goods_name: item.goods_name, list: [] };
					groups.push(group);
				}
				group.list.push({
					...item,
					seq,
					status: Number(item.status)
				});
			});
			return groups;
		},
		rightsTotal() {
			return this.rightsGroups.reduce((n, g) => n + g.list.length, 0);
		},
		shouldShowButtons() {//底部按钮是否显示
			return (
				this.isOrderCancellable || this.isOrderPayable || this.isLogisticsCheckable || this.isReceiptConfirmable || this.isCommentable || this.isAfterSaleApplicable || this.hasRightsCoupon
			);
		},
		isOrderCancellable() {//取消订单
			return [0, 7, 10].includes(this.data.status);
		},
		isOrderPayable() {//去支付
			return [0, 7, 10].includes(this.data.status);
		},
		isLogisticsCheckable() {//查看物流（需要收货地址的订单才有物流）
			return [3, 4, 9].includes(this.data.status) && Number(this.data.need_shipping) === 1;
		},
		isCustomerServiceAccessible() {//联系客服
			return [1, 2, 3].includes(this.data.status);
		},
		isReceiptConfirmable() {//确认收货
			return this.data.status === 3 && this.data.quantity === this.data.ship_quantity;
		},
		isCommentable() {//去评价
			return this.data.status === 4
		},
		isAfterSaleApplicable() {//申请售后（礼包不支持售后）
			return (
				[2, 3, 4, 7, 9].includes(this.data.status) // 已付款待发货、已发货、已收货、退款失败、已完成
				&& this.data.order_goods[0] && Number(this.data.is_gift) !== 1
			);
		},
		hasNegativeTradeStatus() {//订单状态是否包含-1
			return this.data.trade_status && this.data.trade_status.includes(-1);
		},
		canEditAddress() {//发货前（status<3），可修改收货地址
			return Number(this.data.status) < 3;
		},
	},

	onLoad(e) {
		this.order_id = e.id;
		this.odType = e.odType;
	},

	onShow() {
		// 从地址选择页返回时跳过 getInfo，避免旧数据覆盖正在提交的修改结果
		if (!this.editAddressMode) {
			this.getInfo();
		}
		this.handleEditAddressReturn();
		clearInterval(this.timeClear);
	},

	onPageScroll(e) {
		this.heightTop = e.scrollTop;
	},

	onHide() {
		clearInterval(this.timeClear);
	},

	onUnload() {
		clearInterval(this.timeClear);
	},

	onBackPress(options) {
		if (options.from === 'navigateBack') return false;
		this.back();
		return true;
	},

	methods: {
		...mapMutations(["setCurOrderAddress"]),
		//解析支付信息（兼容 JSON 字符串 / 数组 / 空值）
		parsePayInfo(payment_info) {
			try {
				if (!payment_info) return null;
				if (typeof payment_info === 'string') return JSON.parse(payment_info);
				if (Array.isArray(payment_info) && payment_info.length) {
					const v = payment_info[0];
					return typeof v === 'string' ? JSON.parse(v) : v;
				}
				return payment_info;
			} catch (e) {
				return null;
			}
		},
		//格式化支付信息为展示项 [{label, value}]；104/106/107 线下支付先展示识别码 paycode
		formatPayInfo(p) {
			const rows = [];
			if ((p.payment == 104 || p.payment == 106 || p.payment == 107) && p.paycode) {
				rows.push({ label: '识别码', value: p.paycode });
			}
			const info = this.parsePayInfo(p.payment_info);
			if (!info) return rows;
			if (p.payment == 100 || p.payment == 101) {
				rows.push({ label: '交易号', value: info.transaction_id });
			} else if (p.payment == 104) {
				rows.push(
					{ label: '收款银行', value: info.bankName },
					{ label: '收款账户', value: info.bankPayee },
					{ label: '收款卡号', value: info.bankCardNumber }
				);
			} else if (p.payment == 106 || p.payment == 107) {
				if (info.bankVoucher) rows.push({ label: '支付凭证', value: info.bankVoucher });
			}
			return rows;
		},
		//相对路径图片拼接完整地址
		payVoucherUrl(path) {
			if (!path) return '';
			if (/^https?:\/\//.test(path)) return path;
			return env.baseUrl + path;
		},
		//打开支付记录弹窗
		openPayInfo() {
			this.$refs.payInfoPopup.open();
		},
		closePayInfo() {
			this.$refs.payInfoPopup.close();
		},
		//打开/关闭权益券弹窗
		openRightsCoupon() {
			this.$refs.rightsPopup.open();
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
		//预览支付凭证图
		previewPayVoucher(src) {
			uni.previewImage({ urls: [this.payVoucherUrl(src)] });
		},
		goCustomer,
		goKeFu() {
			let goods = this.data.order_goods[0]
			let productInfo = {
				isProduct: true,
				store_name: goods.goods_name || '',
				image: goods.goods_image && goods.goods_image.url ? goods.goods_image.url : '',
				order_id: this.data.order_sn,
				create_time: this.data.create_time,
				total_num: this.data.quantity,
				pay_price: parseFloat(this.data.total),
			}
			this.goCustomer(productInfo)
		},
		copy(mgs) {
			uni.setClipboardData({
				data: mgs,
				success: function () {
					uni.showToast({
						title: "复制成功"
					});
				},
				fail: function () {
					uni.showToast({
						title: "复制失败",
						icon: "none"
					});
				}
			});
		},
		getInfo() {
			const param = {
				order_id: this.order_id,
			}
			getRequest(orderInfo, param).then(({
				data: {
					code,
					data,
					msg
				}
			}) => {
				if (code == 0) {
					this.data = data;
					if (data.point_list && data.point_list.length > 0) {
						this.showOpen = false
					}
					if (data.re_now_time < data.re_cancel_time && data.status == 0 && data.status_cx == 0) {

						this.expire_time = parseInt((data.re_cancel_time - data.re_now_time) / 1000);
						if (this.expire_time > 0 && !data.fact_finish) {
							this.timeClear = setInterval(() => {
								this.formatDate();
							}, 1000);
						}
					}
				} else {
					uni.showToast({
						title: msg,
						icon: "none",
					})
				}
			})
		},
		//预览图片
		ylImg(data, index) {
			let arr = [];
			arr = data.map(item => item.image.url);
			uni.previewImage({
				urls: arr,
				current: index
			});
		},
		//倒计时
		formatDate() {
			if (this.expire_time > 0) {
				this.expire_time = this.expire_time - 1;
				let d = Math.floor(this.expire_time / 86400);
				let h = Math.floor(this.expire_time % 86400 / 3600);
				let m = Math.floor(this.expire_time % 3600 / 60);
				let s = Math.floor(this.expire_time % 3600 % 60);
				if (h < 10) {
					h = '0' + h;
				}
				if (m < 10) {
					m = '0' + m;
				}
				if (s < 10) {
					s = '0' + s;
				}
				let time1 = '';
				if (d > 0) {
					time1 = d + '天' + h + ':' + m + ':' + s + '';
				} else if (d <= 0 && h > 0) {
					time1 = h + ':' + m + ':' + s;
				} else if (d <= 0 && h <= 0 && m > 0) {
					time1 = m + ':' + s;
				} else if (d <= 0 && h <= 0 && m <= 0 && s > 0) {
					time1 = m + ':' + s;
				}
				this.tmOut = time1;
			} else {
				clearInterval(this.timeClear);
				this.data.status_cx = 3;
				setTimeout(() => {
					this.getInfo();
				}, 1000);

				return
			}
		},

		operate(type) {
			// 取消订单、确认收货
			if (type == 0 || type == 7) {
				this.$refs.popPopup.open();
				this.type = type;
				return
			}

			// 去支付
			if (type == 1) {
				// 支付尾款（礼包 paid_stage==1）前需弹窗提示
				if (this.data.paid_stage == 1) {
					this.$refs.balanceTipPopup.open();
					return;
				}
				this.goPay();
			}

			// 查看物流
			if (type == 2) {
				if (this.data.ship_status == 0) {
					uni.navigateTo({
						url: "/pages/logistics/details?order_sn=" + this.data.order_sn +
							"&type=0",
					});
				} else {
					uni.navigateTo({
						url: "/pages/logistics/list?order_sn=" + this.data.order_sn + "&type=0" +
							"&ship_status=" + this.data.ship_status + "&order_id=" + this.data.id,
					})
				}
				return
			}

			// 申请售后
			if (type == 4) return uni.navigateTo({
				url: "/pages/postsale/apply?id=" + this.data.id,
			})

			// 去评价
			if (type == 5) return uni.navigateTo({
				url: "/pages/assess/assess?order_id=" + this.data.id,
			})
		},
		closePop() {
			this.$refs.popPopup.close();
		},
		closeBalanceTip() {
			this.$refs.balanceTipPopup.close();
		},
		confirmBalancePay() {
			this.$refs.balanceTipPopup.close();
			this.goPay();
		},
		goPay() {
			let payPrice = this.data.total;
			if (this.isGiftOrder) {
				payPrice = this.data.paid_stage == 1 ? this.data.balance_amount : this.data.deposit_amount;
			}
			uni.navigateTo({
				url: "/pages/payment/payment?order_sn=" + this.data.merge_order_no + "&price=" + parseFloat(
					payPrice) + '&identifier=' + this.data.identifier + '&area_code=shop'
			});
		},
		operates() {
			if (this.type == 0) return this.orderOper(orderCancel);
			if (this.type == 7) return this.orderOper(orderConfirm);
		},
		orderOper(api) {
			let param = {
				order_id: this.order_id,
			};
			/*t确认收货接口传ship_status，删除订单接口不用此参数，传了报错*/
			if (this.type == 7) {
				param.ship_status = this.data.ship_status;
			}

			postRequest(api, param).then(({
				data: {
					code,
					data,
					msg
				}
			}) => {
				if (code === 0) {
					uni.showToast({
						title: this.type == 0 ? msg : this.type == 7 ? "收货成功" : "",
						icon: msg.length > 7 ? "none" : "success",
						duration: 2000,
					})
					this.$refs.popPopup.close();
					this.getInfo();

				} else {
					uni.showToast({
						title: msg,
						icon: "none",
					});
				}
			});
		},

		go(e) {
			plus.runtime.openURL(`${e}${this.datas.address}:${this.datas.tokenid}`, function (res) { });
		},

		back() {
			if (this.odType == 0) return uni.redirectTo({
				url: "/pages/order/order"
			})

			uni.redirectTo({
				url: "/pages/order/order?type=" + (this.data.status_cx == 0 && this.data.is_comment == 0 && parseFloat(this.data.status) < 2 ? (parseFloat(this.data.status) + 1)
					: (this.data.status_cx == 0 && this.data.is_comment == 0 && parseFloat(this.data.status)) >= 2 ? parseFloat(this.data.status) : 0)
			})
		},
		goPage(url) {
			uni.navigateTo({
				url: url
			})
		},
		// 跳转商品详情
		goGoodsDetail(itm) {
			if (!itm || !itm.goods_id) return;
			uni.navigateTo({
				url: "/pages/mall/productDetails?id=" + itm.goods_id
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

		// 编辑收货地址：跳转到地址选择页（与下单一致）
		openEditAddress() {
			if (!this.canEditAddress) return;
			this.editAddressMode = true;
			uni.navigateTo({
				url: "/pages/address/choose"
			});
		},

		// 从地址选择页返回后，应用选中的地址
		handleEditAddressReturn() {
			if (!this.editAddressMode) return;
			this.editAddressMode = false;
			const addr = this.curOrderAddress;
			this.setCurOrderAddress(null);
			if (addr) {
				this.submitEditAddress(addr);
			}
		},

		// 调用修改收货地址接口
		submitEditAddress(addr) {
			uni.showLoading({
				title: "提交中"
			});
			postRequest(orderEditAddress, {
				order_id: this.order_id,
				shipping_name: addr.shipping_name,
				shipping_tel: addr.shipping_tel,
				shipping_area: addr.shipping_area, // 地区编码（县区级）
				shipping_address: addr.shipping_address,
				shipping_house: addr.shipping_house,
			}).then(({
				data: {
					code,
					msg
				}
			}) => {
				uni.hideLoading();
				if (code === 0) {
					// 更新本地展示
					this.data.shipping_name = addr.shipping_name;
					this.data.shipping_tel = addr.shipping_tel;
					this.data.shipping_area = addr.area_name; // 展示用地区名
					this.data.shipping_address = addr.shipping_address;
					this.data.shipping_house = addr.shipping_house;
					uni.showToast({
						title: "修改成功"
					});
				} else {
					uni.showToast({
						title: msg || "修改失败",
						icon: "none"
					});
				}
			}).catch(() => {
				uni.hideLoading();
				uni.showToast({
					title: "网络错误，请重试",
					icon: "none"
				});
			});
		},
	},
}
</script>

<style lang="less">
.pay-records-link {
	margin-left: 16rpx;
	font-size: 26rpx;
	color: #1989FA;
	text-decoration: underline;
}

.pay-records {
	width: 620rpx;
	background: #fff;
	border-radius: 24rpx;
	overflow: hidden;

	.pay-records-title {
		padding: 26rpx 0;
		text-align: center;
		font-size: 32rpx;
		font-weight: 600;
		color: #333;
		border-bottom: 1px solid #f0f0f0;
	}

	.pay-records-scroll {
		max-height: 640rpx;
		padding: 0rpx 24rpx;
		box-sizing: border-box;
		margin: 22rpx 0;
	}

	.pay-record-card {
		background: #f9f9f9;
		border-radius: 16rpx;
		padding: 20rpx 24rpx;
		margin-bottom: 20rpx;

		&:last-child {
			margin-bottom: 0;
		}
	}

	.pay-record-row {
		display: flex;
		align-items: center;
		padding: 4rpx 0;
		font-size: 26rpx;

		.pay-record-label {
			width: 160rpx;
			flex-shrink: 0;
			color: #999;
		}

		.pay-record-value {
			//flex: 1;
			color: #333;
			word-break: break-all;
		}

		.pay-record-voucher {
			width: 200rpx;
			height: 200rpx;
			border-radius: 8rpx;
		}

		.copy-icon {
			width: 24rpx;
			height: 24rpx;
			margin-left: 8rpx;
			filter: brightness(0) opacity(0.5); // 灰色 #999
		}
	}

	.pay-records-btn {
		padding: 22rpx 0;
		text-align: center;
		font-size: 30rpx;
		color: #fff;
	}
}

.bankBox {
	width: 652rpx;
	background: #FFFFFF;
	border-radius: 20rpx;
	box-sizing: border-box;
	padding: 0 10rpx 40rpx;

	.title {
		padding: 30rpx 0;
		font-size: 34rpx;
		font-weight: 500;
		border-bottom: 1px solid #f0f0f0;
	}

	.cont {
		box-sizing: border-box;
		padding: 30rpx 30rpx 0rpx;
		max-height: 800rpx;

		.item {
			padding: 10rpx 0;

			.txt,
			.num {
				font-size: 30rpx;
			}

			.num {
				flex: 1;
				text-align: right;
				margin-left: 60rpx;
				word-break: break-all;
			}
		}

		.cbox {
			margin: 50rpx 0 60rpx;
			flex-wrap: wrap;

			.code {
				width: 164rpx;
				height: 126rpx;
				border: 1px dashed #f0f0f0;
				margin-right: 20rpx;
				margin-bottom: 20rpx;
			}
		}
	}

	.foot {
		.btn {
			width: 228rpx;
			height: 80rpx;
			background: #FFFFFF;
			border: 1px solid #666666;
			border-radius: 40rpx;
			font-size: 30rpx;
			font-weight: 500;
		}
	}
}

.box {
	padding: 0 16rpx 120rpx;

	.header {
		display: flex;
		justify-content: space-between;
		align-items: center;

		.img {
			width: 46rpx;
			height: 46rpx;
			padding: 2rpx;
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

	.header-d {
		text-align: center;
		padding: 30rpx 0 0;

		.top {
			display: flex;
			justify-content: center;
			align-items: center;

			.img-l {
				width: 44rpx;
				height: 44rpx;
			}

			.txt-r {
				margin: 0 0 0 20rpx;
				color: #FA4734;
				font-size: 40rpx;
				font-weight: 700;
				line-height: 2;
			}
		}

		.time {
			margin: 14rpx 0 10rpx;
			font-weight: 700;
		}

		.btn {
			width: 6em;
			margin: 14rpx auto 0;
			padding: 4rpx 4rpx;
			border-radius: 40rpx;
		}
	}

	.body {
		margin: 30rpx 0 0 0;
		background-color: #fff;
		border-radius: 20rpx;

		.minbox-t {
			margin-top: 30rpx;
			padding: 30rpx 20rpx;
			display: flex;
			align-items: center;

			.img-o {
				flex-shrink: 0;
				width: 48rpx;
				height: 48rpx;
				margin: 0 20rpx 0 0;

				.img {
					width: 100%;
					height: 100%;
				}
			}

			.box-o {
				flex: 1;
				min-width: 0;

				.top {
					color: #333;
					font-size: 32rpx;
					font-weight: 700;
				}

				.bottom {
					color: #999;
					font-size: 24rpx;
				}
			}

			.edit-addr {
				flex-shrink: 0;
				margin-left: 16rpx;
				padding: 10rpx;
				display: flex;
				align-items: center;

				.edit-addr-icon {
					width: 40rpx;
					height: 40rpx;
				}
			}
		}

		.minbox-c {

			.top {
				padding: 20rpx 20rpx 0;
				display: flex;
				justify-content: space-between;
				align-items: center;

				.left {
					display: flex;
					align-items: center;

					.img-l {
						width: 32rpx;
						height: 28rpx;
					}

					.txt {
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

					.img-r {
						width: 30rpx;
						height: 30rpx;
					}
				}
			}

			.center {
				padding: 0 20rpx 10rpx;
				border-bottom: 2rpx solid #f1f1f1;

				.item {
					margin: 30rpx 0 0;
					display: flex;
					align-items: stretch;

					.item-img {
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

					.item-box {
						margin: 0 0 0 20rpx;
						flex: 1;
						display: flex;
						justify-content: space-between;
						align-items: stretch;

						.box-l {
							.txt-t {
								color: #333;
								font-weight: 700;
								line-height: 1.4;
								overflow: hidden;
								text-overflow: ellipsis;
								display: -webkit-box;
								-webkit-box-orient: vertical;
								-webkit-line-clamp: 2;
							}

							.txt-c {
								color: #9E9E9E;
								font-size: 24rpx;
							}

							.txt-cm {
								padding: 0 6rpx;
								border: 2rpx solid #FA4734;
								border-radius: 10rpx;
								color: #FA4734;
								font-size: 24rpx;
							}

							.txt-cm1 {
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

						.box-r {
							margin-left: 18rpx;

							.txt-t {
								text-align: right;
								color: #333;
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

				.item-foot {
					//padding: 16rpx 0;
					text-align: right;
					font-size: 26rpx;
				}
			}

			.bottom {
				padding: 16rpx 0;
				display: flex;
				justify-content: center;
				align-items: center;

				.img-l {
					width: 32rpx;
					height: 32rpx;
					margin: 0 10rpx 0 0;
				}
			}
		}

		.minbox-d {
			padding: 0 20rpx;
			display: flex;

			.left {
				width: 5em;
			}

			.right {
				flex: 1;
			}

			.txt {
				padding: 10rpx 0;
				color: #333;
				font-size: 26rpx;
				word-break: keep-all;
			}

			.copy-icon {
				width: 24rpx;
				height: 24rpx;
				margin-left: 8rpx;
				filter: brightness(0) opacity(0.5); // 灰色 #999
			}
		}
	}

	.foot {
		padding: 20rpx 0;
		background-color: #fff;
		position: fixed;
		bottom: 0;
		left: 0;
		right: 0;
		z-index: 9;
		display: flex;
		justify-content: flex-end;
		align-items: center;
		border-top: 2rpx solid #f1f1f1;

		.btns {
			width: 6em;
			margin: 0 30rpx 0 0;
			padding: 4rpx 10rpx;
			text-align: center;
			border-radius: 80rpx;
		}

		.btns1 {
			width: 6em;
			margin: 0 30rpx 0 0;
			padding: 4rpx 10rpx;
			text-align: center;
			border-radius: 80rpx;
		}
	}

	.popbg {
		background-color: rgba(0, 0, 0, .4);
		position: fixed;
		top: 0;
		bottom: 0;
		left: 0;
		right: 0;
		z-index: 999;

		.tipPop {
			width: 70%;
			background-color: #fff;
			border-radius: 20rpx;
			position: fixed;
			top: 35%;
			left: 15%;

			.tit {
				padding: 20rpx 0;
				text-align: center;
				font-size: 36rpx;
				font-weight: 700;
			}

			.txt {
				padding: 20rpx 0;
				border-bottom: 2rpx solid #f1f1f1;
				text-align: center;
			}

			.btnBox {
				padding: 20rpx 0;
				display: flex;
				justify-content: space-between;
				align-items: center;

				.btn {
					width: 50%;
					text-align: center;
				}

				.bline {
					height: 40rpx;
					border-left: 2rpx solid #f1f1f1;
				}
			}
		}
	}

}

/* 礼包内含商品 */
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

.rights-code {
	flex: 1;
	font-size: 28rpx;
	color: #333;
	word-break: break-all;
}

.rights-code-dot {
	flex-shrink: 0;
	width: 10rpx;
	height: 10rpx;
	margin-right: 14rpx;
	border-radius: 50%;
	background-color: #666;
}

.rights-code-dot--used {
	background-color: #d5d5d5;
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