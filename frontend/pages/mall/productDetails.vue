<template>
	<!-- 触摸事件用捕获阶段监听，避免内部 swiper/scroll-view 阻止冒泡导致侧滑手势失效 -->
	<view class="product-container" @touchstart.capture="onSwipeBackStart" @touchend.capture="onSwipeBackEnd"
		@touchcancel.capture="onSwipeBackCancel">
		<!-- 头部导航 -->
		<view class="head-n-bar flex-row sp-bw ag-ct"
			:style="{ height: (44 + nbTop) + 'px', 'padding-top': nbTop + 'px', 'box-sizing': 'border-box' }">
			<view class="hb-icon ag-ct jt-ct" @click="backOneStep">
				<image class="leftImg" src="/static/components/base-layout/back_black.png" />
			</view>
			<view class="title-cell flex-row sp-bw ag-ct">
				<view class="n-title flex-1" @click="tapTit(0)"><text class="n-tx"
						:class="[headTitIndex === 0 ? 'title-in' : '']">商品</text></view>
				<view class="n-title flex-1" @click="tapTit(1)"><text class="n-tx"
						:class="[headTitIndex === 1 ? 'title-in' : '']">评价</text></view>
				<view class="n-title flex-1" @click="tapTit(2)"><text class="n-tx"
						:class="[headTitIndex === 2 ? 'title-in' : '']">详情</text></view>
			</view>
			<view class="flex-row" style="padding-right: 10rpx;">

				<view class="right-icon-bar ag-ct jt-ct"></view>
			</view>
		</view>
		<!-- 垂直滚动区域 -->
		<scroll-view :style="{ height: sHeight }" :scroll-into-view="siv" scroll-y @scroll="viewScroll">
			<view id="h-swiper" :style="{ height: (44 + nbTop) + 'px', width: (44 + nbTop) + 'px' }"></view>
			<!--轮播图-->
			<view class="show-swiper" :style="{ height: style.imageHeight }">
				<swiper @change="changeCurrent" :indicator-dots="false" :autoplay="false"
					:style="{ height: style.imageHeight }">
					<!-- 图片列表空，使用默认图 -->
					<swiper-item v-if="img_list.length == 0">
						<image :style="{ width: style.imageHeight, height: style.imageHeight }" :src="goods_info.image"
							mode="aspectFill" @click="checkImage([{ image: { url: goods_info.image } }], 0)"></image>
					</swiper-item>


					<!-- 轮播图 -->
					<swiper-item v-for="(item, index) in img_list" :key="index" v-else>
						<view v-if="index == 0 && supportVideo(item.url.url)" style="background-color: #fff;"
							:style="{ width: style.imageHeight, height: style.imageHeight }">
							<video id="goodsVideo" :style="{ width: style.imageHeight, height: style.videoHeight }"
								:src="item.url.url" :poster="goods_info.image" :enable-progress-gesture="false"></video>
						</view>
						<image v-else :style="{ width: style.imageHeight, height: style.imageHeight }"
							:src="(item.url && item.url.url) ? item.url.url + '?x-oss-process=image/resize,l_600' : ''" mode="aspectFill"
							@click="checkSwiperImage(img_list, index)"></image>
					</swiper-item>
				</swiper>
				<view v-if="img_list.length > 1 && !(current == 0 && supportVideo(img_list[0].url.url))"
					class="image-tips flex-row">
					<view class="tips-item" :class="[current + 1 == n ? 'tips-in' : '']" v-for="n in img_list.length"
						:key="n">
					</view>
				</view>
			</view>

			<!--商品信息-->
			<view class="goods-info">
				<view class="g-info-pd flex-row sp-bw ag-ct">
					<view class="flex-row" style="align-items: baseline;">
						<text class="goods-info_price-unit tx-bold">¥</text>
						<text class="g-price-num tx-bold">{{ shit(goods_info.goods_price)[1] ?
							shit(goods_info.goods_price).join(".") : shit(goods_info.goods_price)[0] }}</text>
						<text v-if="goods_info.purchase > parseFloat(goods_info.goods_price)" class="old-price">¥{{
							goods_info.purchase }}</text>
					</view>
					<view class="flex-row">
						<text v-if="goods_info.pv && goods_info.pv > 0" class="dre-coin">PV
							{{ parseFloat(goods_info.pv) }}</text>
					</view>
				</view>
				<view class="g-info-pd1">
					<view v-if="goods_info.tag" class='flex-row flex-wrap'>
						<text v-for="(tag, n) in goods_info.tag.split(',')" :key="n" class="goods-tag">{{ tag }}</text>
					</view>
					<view>
						<view class="text-one">{{ goods_info.goods_name }}</view>
					</view>
					<view class="flex-row flex-wrap">
						<template v-for="(op, n) in discount" :key="'t' + n">
      	<text class="dre" v-if="op.type != 0">{{ op.name
						}}</text>
      </template>
						<template v-for="(op, n) in discount" :key="n">
      	<text class="dre" v-if="op.type == 0 && op.discount > 0">{{
							op.name + (op.discount > 0 && op.discount < 10 ? '(' + parseFloat(op.discount) + '折)' : '')
								}}</text>
      </template>
					</view>
					<text v-if="goods_info.sub_title" class="sub-title-text">{{ goods_info.sub_title }}</text>
					<view class="flex-row">
						<text class="goods-info-buypeople flex-1">库存：{{ (parseInt(goodsStock) >= 999999 ? '货源充足' :
							goodsStock) }}</text>
						<text v-if="goods_info.goods_sale > 0" class="goods-info-buypeople flex-1 tx-ct">销量：{{
							goods_info.goods_sale }}</text>
						<text v-else class="goods-info-buypeople flex-1 tx-ct"></text>
						<text class="goods-info-buypeople flex-1" style="text-align: right;">{{ goods_info.ship_area
						}}</text>
					</view>
				</view>
			</view>

			<view class="gap-empty-line"></view>
			<!--已选展示-->
			<view id="pick-comments" class="goods-deliver">
				<view class="g-cell-bar flex-row ag-ct" style="margin-bottom: 16rpx;">
					<text class="g-cell-title">配送</text>
					<text class="normal-fs">{{ goods_info.postage_type }}</text>
				</view>
				<!-- is_basis==0显示多规格选择，is_basis==1显示商品数量选择 -->
				<view v-if="specData.difference[0].key" class="g-cell-bar flex-row sp-bw ag-ct"
					@click="joinCar(actionType)">
					<view class="flex-row ag-ct flex-1">
						<text class="g-cell-title">选择</text>
						<view class="flex-1">
							<text class="normal-fs pick-tx">{{ pickTx }}</text>
						</view>
					</view>
					<image class="p-right" src="/static/icon/right.png"></image>
				</view>
				<view v-else class="g-cell-bar flex-row sp-bw ag-ct" @click="">
					<view class="flex-row sp-bw ag-ct flex-1">
						<text class="g-cell-title">购买数量</text>
						<view style="width: 250rpx;">
							<!--无规格商品-->
							<view class="goods_number flex-row ag-ct">
								<view class="number-add">
									<text @click.stop="sub(num)"
										:style="num <= 1 || parseInt(goodsStock) <= 1 ? 'color: #ccc' : ''"
										class="a-icon tx-ct">-</text>
								</view>
								<input class="mini-num-input flex-1" v-model="num" type="number" @input="limitSpecNum"
									@blur="inpUpdate()" />
								<view class="number-add">
									<text @click.stop="add(num)"
										:style="num >= parseInt(goodsStock) ? 'color: #ccc' : ''"
										class="a-icon tx-ct">+</text>
								</view>
							</view>
						</view>
					</view>
				</view>
			</view>
			<view class="gap-empty-line"></view>
			<!-- 甄选礼包 -->
			<view v-if="goods_info.is_gift == 1 && goods_info.combo_list.length > 0" class="combo-panel">
				<view class="combo-header flex-row ag-ct">
					<text class="combo-bar"></text>
					<text class="combo-title">礼包内商品</text>
				</view>
				<scroll-view class="combo-scroll" scroll-x :show-scrollbar="false">
					<view class="combo-list flex-row">
						<view class="combo-item" v-for="(item, index) in goods_info.combo_list" :key="index"
							@click="goComboDetail(item)">
							<view class="combo-img-box">
								<image class="combo-img" :src="$goodsImgMt(item.image)" mode="aspectFill"></image>
								<text class="combo-num">x{{ item.quantity }}</text>
							</view>
							<text class="combo-name">{{ item.goods_name }}</text>
							<text class="combo-price">¥{{ shit(item.price)[1] ? shit(item.price).join(".") :
								shit(item.price)[0] }}</text>
						</view>
					</view>
				</scroll-view>
			</view>
			<view class="gap-empty-line"></view>
			<!-- 商品评价-->
			<view id="comments" class="comments">
				<view v-if="comment_list.length > 0" class="flex-row sp-bw ag-ct">
					<text class="comment-tit">商品评价({{ goods_info.comment_count ? goods_info.comment_count : '0'
					}})</text>
					<image class="p-right" src="/static/icon/right.png"
						@click="go('/pages/assess/list?goods_id=' + goods_id)"></image>
				</view>
				<view v-else>
					<text class="comment-tit">暂无评价</text>
				</view>
				<template v-for="(item, index) in comment_list" :key="index">
    	<view class="comment-list" v-if="comment_list.length > 0">
					<view class="flex-row sp-bw">
						<view class="flex-row ag-ct">
							<image v-if="item.head_img && item.head_img.url" class="face-img" :src="item.head_img.url"
								mode="aspectFill"></image>
							<image v-else class="face-img" src="/static/my/head.png" mode="aspectFill"></image>
							<view class="info—r">
								<text class="username">{{ !item.username ? "匿名用户" : (item.is_anony == 1 ? "匿名用户" :
									(item.username.substr(0,
										2) + '****' + item.username.substr(-1))) }}</text>
								<!-- 评星 -->
								<view class="flex-row">
									<image v-for="index in parseFloat(item.score)" :key="index" class="comment-star"
										src="/static/img/star_comment.png" mode="aspectFill"></image>
								</view>
							</view>
						</view>
						<text class="righttime">{{ item.create_time }}</text>
					</view>
					<!-- 用户评语/晒图 -->
					<view class="comment-content">
						<text class="normal-tx">{{ item.comment ? item.comment : "该用户没来得及评论" }}</text>
						<view class="flex-row flex-wrap">
							<image v-for="(itemm, indexx) in item.commentImage" :key="indexx" class="comment-img"
								@click="checkImage(item.commentImage, indexx)"
								:src="itemm.image.url ? itemm.image.url + '?x-oss-process=image/resize,l_400' : ''" mode="aspectFill">
							</image>
						</view>
					</view>
					<text class="kefusay" v-if="item.reply">客服回复：{{ item.reply }}</text>
				</view>
    </template>
				<view v-if="goods_info.comment_count > 0" class="flex-1 ag-ct jt-ct">
					<text class="gomore" @click="go('/pages/assess/list?goods_id=' + goods_id)">查看全部</text>
				</view>

			</view>
			<view class="gap-empty-line"></view>
			<!--店铺-->
			<view id="detail-anchor" class="anchor-hide"></view>
			<!--商品详情-->
			<view class="goods-introduce">
				<text class="goods-in-title" :class="[introduceType == 1 ? 'active-goods-in-title' : '']"
					@click="introduceType = 1">商品详情</text>
				<view class="goods-introduce-content">
					<mp-html :content="goods_info.goods_detail" scroll-table selectable use-anchor :tag-style="tagStyle"
						@load="load" @ready="ready" @imgtap="imgtap" @linktap="linktap" />
				</view>
			</view>
			<view class="bottom-white-bar"></view>
		</scroll-view>
		<!-- foot bar -->
		<view class="mall-footer" v-if="canPurchase">
			<view class="flex-row ag-ct">
				<view class="foot-img-box msg-icon flex-column ag-ct jt-ct" @click="collect()">
					<image class="foot-image1"
						:src="goods_info.is_collect ? '/static/icon/sc.png' : '/static/icon/nsc.png'"></image>
				</view>
				<view v-if="goods_info.add_cart" class="foot-img-box flex-column ag-ct jt-ct" @click="goCar">
					<image class="foot-image" src="/static/icon/shopcar-a.png"></image>
					<text class="cart-num" v-if="cartNum > 0">{{ cartNum }}</text>
				</view>

				<view class="flex-row flex-1 right-btn-area">
					<view v-if="goods_info.add_cart" class="go-buy-btn add-car-btn ag-ct jt-ct"
						@click="joinCar('cart')">
						<text class="add-btn-tx">加入购物车</text>
					</view>
					<view v-if="!specData.difference[0].key && goodsStock == 0"
						class="go-buy-btn buy-now-btn ag-ct jt-ct" :class="[!goods_info.add_cart ? 'long-btn' : '']"
						@click="emptyTip"><text class="buy-btn-tx">{{ isGiftGoods() ? '立即预购' : '立即购买' }}</text>
					</view>
					<view v-else class="go-buy-btn buy-now-btn ag-ct jt-ct"
						:class="[!goods_info.add_cart ? 'long-btn' : '']" @click="joinCar('buy')"><text
							class="buy-btn-tx">{{ isGiftGoods() ? '立即预购' : '立即购买' }}</text>
					</view>
				</view>
			</view>
		</view>
		<!-- 规格弹窗 -->
		<uni-popup ref="guige" type="bottom" :mask-click="false">
			<view class="gg-height" :style="{ height: sHeight }">
				<!-- <view class="flex-1" @click="closeBuyPanel"></view> -->
				<view class="mall-action_box flex-column">
					<!-- 图片/价格/库存 -->
					<view class="flex-row sp-bw" style="padding: 30rpx;">
						<view class="flex-1 flex-row">
							<image class="goods-box-image"
								:src="shopImg('l_200')"
								mode="aspectFill"
								@click="checkImage([{ image: { url: shopImg('l_400') } }], 0)">
							</image>
							<view>
								<text v-if="curShopItem.price" class="goods-box-price">¥{{ shit(curShopItem.price)[1] ?
									shit(curShopItem.price).join(".") : shit(curShopItem.price)[0] }}</text>
								<text v-else class="goods-box-price">¥{{ shit(goods_info.goods_price)[1] ?
									shit(goods_info.goods_price).join(".") : shit(goods_info.goods_price)[0] }}</text>
								<view class="flex-row">
									<view class="flex-row">
										<text v-if="curShopItem.pv > 0" class="dre-coin">PV
											{{ parseFloat(curShopItem.pv) }}</text>
										<text v-else-if="goods_info.pv > 0 && Object.keys(curShopItem).length == 0"
											class="dre-coin">PV {{ parseFloat(goods_info.pv) }}</text>
									</view>
								</view>
								<!--  -->
								<view class="goods-box-store price-gap"> 库存:{{ parseInt(curStock) >= 999999 ? '货源充足' :
									curStock }}</view>
							</view>
						</view>

						<view class="mall-action-close-box ag-ct jt-ct" @click="closeBuyPanel">
							<image class="mall-action-close" src="/static/icon/close.png"></image>
						</view>
					</view>
					<!-- 规格展示 -->
					<view>
						<scroll-view style="max-height: 600rpx;" scroll-y>
							<view class="size-out" v-for="(ProductItem, n) in specData.specifications" :key="n">
								<text class="size-tag">{{ ProductItem.name }}</text>
								<view class="flex-wrap flex-row ag-ct">
									<text v-for="(oItem, index) in ProductItem.item" :key="index" class="size-item"
										@click="specificationBtn(oItem.name, n, $event, index)"
										:class="[oItem.isShow ? '' : 'noneActive', (subIndex[n] == index && oItem.isShow) ? 'goods_size' : '']">{{
											oItem.name }}</text>
								</view>
							</view>
							<view style="height: 20rpx;"></view>
						</scroll-view>
					</view>
					<!-- 购买数量 -->
					<view class="num-show-buy flex-row sp-bw ag-ct" v-if="canPurchase">
						<text class="normal-tx" style="margin-left: 32rpx;">购买数量</text>
						<view class="input-num-right-box">
							<!--多规格商品-->
							<view class="goods_number flex-row ag-ct">
								<view class="number-add">
									<text @click.stop="sub(num)"
										:style="(num <= 1 || curStock == 0 || curStock == 1) ? 'color: #ccc' : ''"
										class="a-icon tx-ct">-</text>
								</view>
								<input class="mini-num-input flex-1" v-model="num" type="number" @input="limitSpecNum"
									@blur="inpUpdate()" />
								<view class="number-add">
									<text @click.stop="add(num)" :style="num >= curStock ? 'color: #ccc' : ''"
										class="a-icon tx-ct">+</text>
								</view>
							</view>
						</view>
					</view>
					<!-- 购买按钮 -->
					<view class="flex-1 ag-ct jt-ct" v-if="canPurchase">
						<text v-if="curStock == 0 || goodsStock == 0" class="goods-comfirm-btn empty-confirm">{{
							actionType
								== 'cart' ? '加入购物车' : (isGiftGoods() ? '立即预购' : '立即购买') }}</text>
						<text v-else @click="comfirm" class="goods-comfirm-btn">{{ actionType == 'cart' ? '加入购物车' :
							(isGiftGoods() ? '立即预购' : '立即购买') }}</text>
					</view>
				</view>
			</view>
		</uni-popup>

		<!-- 不可购买提示弹窗（存在未完成支付的礼包订单） -->
		<uni-popup ref="cannotBuyPopup" type="center" :mask-click="false">
			<view class="cannot-buy-popup">
				<view class="cannot-buy-title">提示</view>
				<view class="cannot-buy-tip">您有未完成支付的礼包商品订单，请先完成支付。</view>
				<view class="cannot-buy-btn" @click="goOrderList">我知道了</view>
			</view>
		</uni-popup>

	</view>
</template>

<script>
import htmlParser from '@/common/html-parser'
import {
	mapMutations
} from 'vuex';
import {
	mallGoodsInfo,
	mallCartAdd,
	mallCart,
	mallOrderConfirm,
	goodsCollect
} from "../../api";
import {
	postRequest,
	getRequest
} from "../../utils/net";
import {
	decimals,
	getLocalTime
} from "../../utils/restrictor";

import {
	getItem
} from "@/utils/storageHelper";
import {
	goCustomer
} from "../../utils/customer";

export default {
	components: {
	},
	data() {
		return {
			spec_value_id: null, //规格id
			tagStyle: {
				table: 'box-sizing: border-box; border-top: 1px solid #dfe2e5; border-left: 1px solid #dfe2e5;',
				th: 'border-right: 1px solid #dfe2e5; border-bottom: 1px solid #dfe2e5;',
				td: 'border-right: 1px solid #dfe2e5; border-bottom: 1px solid #dfe2e5;',
				li: 'margin: 5px 0;'
			},
			imageUrl: "",
			goods_id: "",
			goods_info: {
				goods_price: "",
				goods_name: "",
				goods_spec: "",
				goods_unit: "",
				goods_sale: "",
				goods_detail: "",
				goods_about: "",
				goods_stock: 1,
				goods_limit: 0,
				image: "",
				purchase: "",
				postage_type: "",
				comment_count: 0,
				is_collect: false, //收藏
				member_count: 0,
				sub_title: "",
				ship_area: "",
				tag: "",
				shop_type: "",
				postage_type_left: "",
				is_basis: 1,//是否多规格
				type: 0, //商品类型【0普通商品 1虚拟商品】
				is_gift: 0, //是否礼包
				combo_list: [], //礼包内商品
				pv_v: 0,
				s_pv: 0,
				add_cart: false,
				canbuy: true, //是否允许直接购买（存在未完成支付的礼包订单时为false）
				is_tips: 0,
				tips_text: 0,
				status: 0, //上架状态【0上架 1下架】
				supply_status: 0, //供应链上架状态【0上架 1下架
			},
			cartNum: 0,
			img_list: [],
			introduceType: 1,
			current: 0,

			style: {
				imageHeight: uni.getSystemInfoSync().windowWidth + 'px',
				videoHeight: uni.getSystemInfoSync().windowWidth - uni.upx2px(30) + 'px',
			},
			actionShow: false,
			actionType: 'buy',
			simulatedDATA: [], //多规格数据
			hideCar: false,
			infoSuccess: false, //成功获取详情数据
			comment_list: [],
			headTitIndex: 0,
			siv: '',
			nbTop: uni.getSystemInfoSync().statusBarHeight,
			sHeight: uni.getSystemInfoSync().screenHeight + 'px',
			pickTx: '选择规格',
			commentsTop: 0,
			disWatchScroll: false,
			//规格相关
			num: 1,
			selectArr: [], //存放被选中的值
			shopItemInfo: {}, //存放要和选中的值进行匹配的数据
			curStock: 0, //选中商品的库存
			curShopItem: {}, //选中商品的数据
			subIndex: [], //是否选中 因为不确定是多规格还是但规格，所以这里定义数组来判断
			keyId: [], //
			total_stock: '', //商品总库存
			specData: {
				"difference": [{ key: null }],
				"specifications": []
			},
			timer: null,
			showMallAction: false, //立即加购弹出弹窗
			goodsStock: 0, //总库存
			discount: [], //换购折扣
			exStore: '0', //商品库存
			disCheckImage: false,
			openSpec: false, //弹窗开启状态
			comfirmDis: false, //提交dis
			zhibo: false, //是否直播过来的
			area: '', //是否换购
			// iOS 侧滑返回手势：本页原生 popGesture 已关闭，用触摸事件复刻（见 onSwipeBack*）
			_swipeFromEdge: false, //本次触摸是否从屏幕左边缘起手
			_swipeStartX: 0,
			_swipeStartY: 0,
		}
	},
	onReady() {
		this.videoContext = uni.createVideoContext('goodsVideo') || null;
	},
	computed: {
		// status === 0 时隐藏底部操作区与规格弹窗里的数量/购买区；
		// 数据未加载完成前保持显示，避免进入页面瞬间闪没
		canPurchase() {
			return !this.infoSuccess || this.goods_info.status !== 0;
		}
	},
	onLoad(e) {
		this.goods_id = e.id

		if (e.type) {
			this.hideCar = e.type == 'buy' ? true : false;
			this.actionType = e.type == 'buy' ? 'buy' : e.type == 'cart' ? 'cart' : '';
			if (e.type == 'cart') {
				this.showMallAction = true;
			}
		}

	},
	onShow() {
		this.getData();
	},
	mounted() {
		this.setCommentsTop();
	},
	onBackPress() {
		// Android 返回键、以及安卓系统的手势返回（本质就是返回键事件）都会走这里。
		// iOS 的侧滑返回是原生手势、不走 onBackPress，见 onSwipeBackEnd 里的处理。
		if (this.interceptBack()) return true; // 页面内部消化，不离开页面
		this.markBackToHome();
		return false;
	},
	methods: {
		goCustomer,
		// 返回被页面内部消化：返回 true 表示不离开页面（返回键与 iOS 侧滑手势共用）
		interceptBack() {
			// 规格弹窗打开时只关闭弹窗、不离开页面，此时不能置「返回首页不刷新」标记，
			// 否则标记会残留在 storage 里，导致下次首页 onShow 跳过数据加载、顶部区块空白
			if (this.openSpec) {
				this.$refs.guige.close();
				this.openSpec = false;
				return true;
			}
			return false;
		},
		// ========== iOS 侧滑返回手势 ==========
		// pages.json 里本页 app-plus.popGesture 已设为 none：iOS 原生侧滑由系统直接退栈，
		// 不会触发 onBackPress，无法拦截（规格弹窗打开时也会把整页退掉）。
		// 关闭原生手势后，用下面三个触摸回调复刻侧滑，行为与返回键完全一致：
		// 弹窗打开 → 只关弹窗；否则 → 返回上一页（并保留首页浏览位置）。
		// 安卓侧滑是系统返回键事件，已由 onBackPress 拦截，这里不再重复处理，避免退两层。
		isIOSSwipeBack() {
			// #ifdef APP-PLUS
			return plus.os.name === 'iOS';
			// #endif
			// #ifndef APP-PLUS
			return false;
			// #endif
		},
		onSwipeBackStart(e) {
			this._swipeFromEdge = false;
			if (!this.isIOSSwipeBack()) return;
			const t = (e.touches && e.touches[0]) || (e.changedTouches && e.changedTouches[0]);
			if (!t) return;
			// 只认屏幕左边缘起手，避免与轮播图/横向滑动冲突（与 iOS 原生手势热区一致）
			if (t.clientX > 24) return;
			this._swipeFromEdge = true;
			this._swipeStartX = t.clientX;
			this._swipeStartY = t.clientY;
		},
		onSwipeBackCancel() {
			this._swipeFromEdge = false;
		},
		onSwipeBackEnd(e) {
			const fromEdge = this._swipeFromEdge;
			this._swipeFromEdge = false;
			if (!fromEdge) return;
			const t = (e.changedTouches && e.changedTouches[0]) || (e.touches && e.touches[0]);
			if (!t) return;
			const dx = t.clientX - this._swipeStartX;
			const dy = Math.abs(t.clientY - this._swipeStartY);
			// 右滑位移足够大、且基本为横向移动，才算侧滑返回
			if (dx < 80 || dy > 60) return;
			if (this.interceptBack()) return; // 弹窗打开：只关弹窗，页面不动
			this.backOneStep();
		},
		//是否为礼包商品
		isGiftGoods() {
			return this.goods_info && this.goods_info.is_gift == 1;
		},
		//跳转礼包内商品详情
		goComboDetail(item) {
			if (!item || !item.goods_id) return;
			uni.navigateTo({
				url: '/pages/mall/productDetails?id=' + item.goods_id
			});
		},
		time(time) {
			return getLocalTime(time)
		},
		...mapMutations([
			'setGoodsInfo'
		]),
		load() {
		},
		ready(e) {
		},
		imgtap(e) {
		},
		linktap(e) {
		},
		shit(price) {
			price = parseFloat(decimals(price));
			price = price.toString();
			price = price.split(".")
			return price
		},

		supportVideo(url) {
			let str = url + '';
			if ((str.toLowerCase().substr(-4) == ('.mp4' || '.flv')) || str.toLowerCase().substr(-5) == '.m3u8') {
				return true;
			} else {
				return false;
			}
		},
		goCar() {
			// 同上：购物车是二级页面，用 navigateTo（页面内已加返回按钮）
			uni.navigateTo({
				url: '/pages/mall/shopCar/shopCar'
			})
		},
		//获取评论区高度
		setCommentsTop() {
			let view = uni.createSelectorQuery().in(this).select("#comments");
			view.boundingClientRect(data => {
				if (data) {
					this.commentsTop = data.height + data.top;
				}

			}).exec();
		},
		//导航滚动
		viewScroll(e) {
			if (!this.disWatchScroll) {
				if (e.detail.scrollTop <= uni.getSystemInfoSync().windowWidth) {
					if (this.headTitIndex != 0) {
						this.headTitIndex = 0;
					}
				} else if (e.detail.scrollTop <= this.commentsTop + this.nbTop && e.detail.scrollTop > uni
					.getSystemInfoSync().windowWidth) {
					if (this.headTitIndex != 1) {
						this.headTitIndex = 1;
					}
				} else {
					if (this.headTitIndex != 2) {
						this.headTitIndex = 2;
					}
				}
			}
		},
		joinCar(t) {
			// 存在未完成支付的礼包订单时，拦截购买行为
			if (t === 'buy' && this.goods_info.canbuy === false) {
				this.showCannotBuy();
				return;
			}
			if (this.infoSuccess) {
				if (t) {
					this.actionType = t;
				}

				//多规格
				if (!this.specData.difference[0].key) {
					this.comfirm();
				} else {
					this.actionType = t;
					this.$refs.guige.open();
					this.openSpec = true;
					if (this.videoContext) {
						this.videoContext.pause();
					}
				}
			}
		},
		//商品收藏/取消收藏
		collect() {
			const params = {
				goods_id: this.goods_id
			}
			postRequest(goodsCollect, params).then(res => {
				if (res.data.code == 0) {
					if (!this.goods_info.is_collect) {
						uni.showToast({
							title: "收藏成功",
						});
						this.goods_info.is_collect = true;
					} else {
						uni.showToast({
							title: "已取消收藏",
							icon: "none"
						});
						this.goods_info.is_collect = false;
					}

				} else {
					uni.showToast({
						title: res.data.msg,
						icon: "none"
					})
				}
			})
		},

		//获取数据
		getData() {
			this.infoSuccess = false
			const params = {
				id: this.goods_id,
			}
			getRequest(mallGoodsInfo, params).then(res => {
				if (res.data.code == 0) {
					uni.hideLoading();
					let g_data = res.data.data;
					this.goods_info.id = res.data.id;
					this.goods_info.goods_name = g_data.name
					this.goods_info.goods_unit = g_data.unit
					this.goods_info.goods_price = g_data.price
					this.goods_info.purchase = g_data.market_price
					this.goods_info.goods_sale = g_data.sale
					this.goods_info.tag = g_data.tag
					this.goods_info.image = g_data.image ? g_data.image.url : '';
					this.goods_info.member_count = g_data.favorites_count
					this.goods_info.postage_type = g_data.postage_type == 0 ? "包邮" : g_data.postage_type == -
						1 ? "到付" : '¥ ' + g_data.postage_type

					this.goods_info.goods_detail = this.getHtml(g_data.details)
					this.goodsStock = g_data.store == '-1' ? 999999 : g_data.store
					this.goods_info.is_collect = g_data.is_collect
					this.goods_info.shop_type = g_data.shop_type
					this.goods_info.comment_count = g_data.comment_count
					this.goods_info.sub_title = g_data.subtitle;
					this.goods_info.ship_area = g_data.ship_area;
					// this.goods_info.is_basis = g_data.is_basis; //0多规格 1无规格
					this.discount = g_data.discount; //换购折扣
					this.img_list = g_data.goodsFile; //轮播图
					this.goods_info.type = g_data.type; //商品类型（0普通 1虚拟）
					this.goods_info.is_gift = g_data.is_gift; //是否礼包
					this.goods_info.combo_list = (g_data.is_gift == 1 && Array.isArray(g_data.combo_list)) ? g_data.combo_list : []; //礼包内商品
					this.goods_info.pv = g_data.pv; //pv_v
					this.goods_info.is_tips = g_data.is_tips;
					this.goods_info.tips_text = g_data.tips_text;
					this.goods_info.add_cart = g_data.add_cart; //是否允许加入购物车
					this.goods_info.canbuy = g_data.canbuy; //是否允许直接购买（存在未完成支付的礼包订单时为false）
					this.goods_info.status = g_data.status;
					this.goods_info.supply_status = g_data.supply_status;
					// this.goods_info.sku_key = g_data.sku_key;
					this.curShopItem = {}
					this.subIndex = []
					this.keyId = []
					if (g_data.suk_list.difference && Array.isArray(g_data.suk_list.difference)) {
						g_data.suk_list.difference.map((item, i) => {
							if (item.store == '-1') {
								item.store = 999999;
							}

						})
					}
					this.specData = g_data.suk_list;
					//规格初始逻辑
					this.selectArr = []
					this.shopItemInfo = {}
					this.total_stock = 0;
					this.exStore = this.specData.difference[0].store
					for (var i in this.specData.difference) {
						this.shopItemInfo[this.specData.difference[i].key] = this.specData.difference[i]; //修改数据结构格式，改成键值对的方式，以方便和选中之后的值进行匹配
						this.total_stock += parseFloat(this.specData.difference[i].store);
					}
					this.checkItem();
					this.curStock = 0;
					this.curStock = this.total_stock + 0;

					this.comment_list = [];
					if (Object.keys(g_data.goods_comment).length > 0) {
						this.comment_list.push(g_data.goods_comment); //评论,固定返回1条
					}

					if (uni.getStorageSync("token")) {
						this.getCarNum(); //购物车数量
					}
					this.infoSuccess = true;
					this.pickTx = "选择规格";
					this.setCommentsTop();

					if (this.showMallAction && this.specData.difference[0].key) {
						this.showMallAction = false;
						this.$refs.guige.open();
						this.openSpec = true;
					}
				} else {
					uni.showToast({
						title: res.data.msg,
						icon: 'none'
					})
				}
			});


		},
		//点击规格子项
		specificationBtn: function (item, n, event, index) {
			let rArr = []
			if (this.specData.specifications[n].item[index].isShow) {
				if (this.selectArr[n] != item) {
					this.selectArr[n] = item;
					this.subIndex[n] = index;
					this.keyId[n] = this.specData.specifications[n].item_id[index];
				} else {
					this.selectArr[n] = "";
					this.subIndex[n] = -1; //去掉选中的颜色
					this.keyId[n] = "";
				}
				//已选显示
				let s_arr = this.selectArr.filter(s_item => {
					return s_item != '';
				});
				this.pickTx = s_arr.length == 0 ? '选择规格' : s_arr.join('，');
			} else {
				return;
			}
			this.specData.specifications.map((sItem, sIndex) => {
				rArr.push(this.keyId[sIndex] ? this.keyId[sIndex].toString() : '')
			})
			this.curStock = this.total_stock + 0;
			this.curShopItem = {};
			for (var aKey in this.shopItemInfo) {
				let rTrue = rArr.every((rItem, rIndex) => {
					return aKey.split('_').includes(rItem.toString())
				})
				if (rTrue) {
					this.curStock = this.shopItemInfo[aKey].store;
					this.curShopItem = this.shopItemInfo[aKey];
					break;
				} else {
					continue
				}
			}
			if (Object.keys(this.curShopItem).length > 0) {
				this.specNum();
			}
			this.checkItem();
		},
		checkItem: function () {
			let option = this.specData.specifications;
			let result = []; //定义数组存储被选中的值
			for (var i in option) {
				result[i] = this.keyId[i] ? this.keyId[i].toString() : '';
			}
			for (var i in option) {
				let last = result[i].toString(); //把选中的值存放到字符串last去
				for (var k in option[i].item_id) {
					result[i] = option[i].item_id[k].toString(); //赋值，存在直接覆盖，不存在往里面添加name值
					option[i].item[k].isShow = this.isMay(result); //在数据里面添加字段isShow来判断是否可以选择
				}

				result[i] = last; //还原，目的是记录点下去那个值，避免下一次执行循环时避免被覆盖
			}
			this.$forceUpdate(); //重绘
		},
		isMay: function (result) {
			for (var i in result) {
				if (result[i] == '') {
					return true; //如果数组里有为空的值，那直接返回true
				}
			}
			let rsMay = false
			for (var aKey in this.shopItemInfo) {
				let rTrue = result.every((rItem, rIndex) => {
					return aKey.split('_').includes(rItem.toString())
				})
				if (rTrue) {
					if (this.shopItemInfo[aKey].store == 0) {
						rsMay = false
					} else {
						rsMay = true
					}
					break;
				} else {
					continue
				}
			}
			return rsMay
		},
		specNum() {
			this.$nextTick(() => {
				if (parseInt(this.num) > parseInt(this.curStock)) {
					this.num = parseInt(this.curStock);
				}
			})
		},
		//数量减
		sub() {
			if (this.num <= 1) {
				return
			}
			this.num -= 1
		},
		//数量加
		add() {

			if (this.specData.difference[0].key) { // 多规格

				if (this.num >= this.curStock) {
					return;
				}
			} else { // 单规格
				if (this.num >= this.goodsStock) {
					return;
				}
			}
			this.num += 1;
		},
		limitNum(e) {
			const curNum = parseInt(e.detail.value) > parseInt(this.goodsStock) ? parseInt(this.goodsStock) : parseInt(
				e.detail.value);
			clearTimeout(this.timer);
			this.timer = setTimeout(() => {
				this.$nextTick(() => {
					if (isNaN(curNum)) {
						this.num = 1;
					} else {
						this.num = curNum + 0;
					}
				})
			}, 50)
			return;
		},
		//多规格 数量输入
		limitSpecNum(e) {
			let stock = (this.specData.difference[0].key ? this.curStock : this.goodsStock);
			const curNum = parseInt(e.detail.value.replace(/[^\d]/g, "")) > parseInt(stock) ? parseInt(stock) : parseInt(e.detail.value.replace(/[^\d]/g, ""));
			clearTimeout(this.timer);
			this.timer = setTimeout(() => {
				this.$nextTick(() => {
					if (isNaN(curNum)) {
						this.num = '';
					} else {
						this.num = curNum + 0;
					}
				})

			}, 50)
		},
		inpUpdate() {
			if (isNaN(this.num) || this.num == 0) {
				this.num = 1;
			}
		},
		//添加购物车/购买
		comfirm() {

			if (!this.comfirmDis) {
				//多次点击dis
				this.comfirmDis = true;
				setTimeout(() => {
					this.comfirmDis = false;
				}, 500);
				if (!uni.getStorageSync("token")) {
					uni.navigateTo({
						url: "/pages/login/login"
					});
					return
				}
				let params = {};
				if (isNaN(this.num) || this.num == '' || this.num == 0) {
					uni.showToast({
						title: "请输入数量",
						icon: "none"
					});
					return;
				}
				if (!this.specData.difference[0].key) {
					// 单规格
					params = {
						goods_id: this.goods_id,
						num: this.num <= this.goodsStock ? this.num : this.goodsStock,
						sku_id: this.specData.difference[0].id
					}
				} else if (Object.keys(this.curShopItem).length < 1) {
					//规格选择提示
					for (var i in this.specData.specifications) {
						if (this.keyId[i] == undefined || this.keyId[i] == '') {
							uni.showToast({
								title: "请选择" + this.specData.specifications[i].name,
								icon: "none"
							});
							return
						}
					}
					return
				} else {
					//多规格
					params = {
						goods_id: this.goods_id,
						sku_id: this.curShopItem.id, //规格id
						num: this.num <= this.curStock ? this.num : this.curStock,

					}
				}
				//订单操作
				if (this.actionType == 'cart') {
					//加入购物车
					uni.showLoading();
					postRequest(mallCartAdd, params).then(res => {
						if (!res) {
							setTimeout(() => {
								uni.hideLoading()
							}, 1000)
						}
						if (res.data.code == 0) {
							uni.showToast({
								title: "添加购物车成功"
							})
							setTimeout(() => {
								this.getCarNum();
							}, 500)
						} else {
							uni.showToast({
								title: res.data.msg,
								icon: 'none'
							})
						}
					})
					this.$refs.guige.close();
					this.openSpec = false;
				} else {
					//立即购买
					params.type = 1; //type = 1立即下单

					uni.setStorageSync('orderParams', JSON.stringify(params)); //订单页面刷新数据用
					uni.showLoading();
					getRequest(mallOrderConfirm, params).then(res => {
						if (!res) {
							setTimeout(() => {
								uni.hideLoading()
							}, 1000)
						}
						if (res.data.code == 0) {
							uni.hideLoading();
							this.setGoodsInfo(res.data.data);
							setTimeout(() => {
								uni.navigateTo({
									url: './order?sku_id=' + (params.sku_id ? params.sku_id :
										'') + '&good_id=' + this.goods_id + '&num=' + this
											.num + '&type=' + this
												.goods_info.type
								})
							}, 300)
						} else {
							uni.showToast({
								title: res.data.msg,
								icon: 'none'
							})
						}
					})
					this.$refs.guige.close();
					this.openSpec = false;
				}
			}

		},
		//购物车数字
		getCarNum() {
			getRequest(mallCart, {
				page: 1,
				limit: 9999
			}).then(list_res => {
				if (list_res.data.code == 0) {
					let list_num = 0;
					if (list_res.data.data && list_res.data.data.length > 0) {
						// list_res.data.data.map(item => {
						// 	list_num += item.length;
						// })
						this.cartNum = list_res.data.data.length;
					}
				}
			})
		},
		getHtml(str, isParser = false) {
			let node_arr = [];
			let s = "";
			if (!str) {
				return "";
			}
			if (str.length == 0) return "";
			s = str.replace(/&amp;/g, "&");
			s = s.replace(/&lt;/g, "<");
			s = s.replace(/&gt;/g, ">");
			s = s.replace(/&nbsp;/g, "　");
			s = s.replace(/&#39;/g, "\'");
			s = s.replace(/&quot;/g, "\"");
			s = s.replace(/<br>/g, "\n");
			s = s.replace(/font/g, "p");
			s = s.replace(/section/g, "p");
			s = s.replace(/figure/g, "div");
			s = s.replace(/<u/g, "<span");
			s = s.replace(/<\/u/g, "<\/span");
			s = s.replace(/<img([\s\w"-=\/\.:;]+)((?:(height="[^"]+")))/ig, '<img$1')
				.replace(/<img([\s\w"-=\/\.:;]+)((?:(width="[^"]+")))/ig, '<img$1')
				.replace(/<img([\s\w"-=\/\.:;]+)((?:(style="[^"]+")))/ig, '<img$1')
				.replace(/<img([\s\w"-=\/\.:;]+)((?:(alt="[^"]+")))/ig, '<img$1')
				.replace(/<img/g, "<img style=\"display:block;width:100%;height:auto;\"")
			s = s.replace(/<div/g, "<div style=\"display:block;width:100% !important;height:auto !important;\"");
			if (isParser) {
				node_arr = htmlParser(s);
			}
			return isParser ? node_arr : s;
		},
		closeBuyPanel() {
			this.$refs.guige.close();
			this.openSpec = false;
		},
		/**
		 * 规格图 URL：优先当前规格图，回退商品主图；**地址为空时返回空串**
		 * （原先直接在模板里拼 `+ '?x-oss-process=...'`，地址为空就会拼出"只有 query 的相对地址"，
		 *   浏览器会把请求打到当前页面路径上：H5 下表现为对 `?x-oss-process=...` 的无效请求、
		 *   dev server 会把它当模块请求转译并报 Failed to resolve import）
		 */
		shopImg(spec) {
			const base = (this.curShopItem && this.curShopItem.image && this.curShopItem.image.url)
				? this.curShopItem.image.url
				: this.goods_info.image
			return base ? base + '?x-oss-process=image/resize,' + spec : ''
		},
		// 预览图片
		checkImage(list, ind) {
			if (!this.disCheckImage) {
				this.disCheckImage = true;
				setTimeout(() => {
					this.disCheckImage = false;
				}, 300);
				let img_arr = [];
				list.map(item => {
					if (item.image && item.image.url) img_arr.push(item.image.url + "?x-oss-process=image/resize,l_600");
				})
				uni.previewImage({
					urls: img_arr,
					current: ind,
				});
			}
		},
		// swiper图片
		checkSwiperImage(list, ind) {
			if (!this.disCheckImage) {
				this.disCheckImage = true;
				setTimeout(() => {
					this.disCheckImage = false;
				}, 300);
				let img_arr = [];
				let index = ind;
				list.map(item => {
					img_arr.push(item.url.url);
				})
				if (this.supportVideo(list[0].url.url)) {
					img_arr.splice(0, 1);
					index = index - 1;
				}
				uni.previewImage({
					urls: img_arr,
					current: index,
				});
			}
		},
		go(e) {
			if (!e) {
				uni.showToast({
					title: "功能开发中",
					icon: "none"
				})
			}
			uni.navigateTo({
				url: e,
			})
		},
		goUrl(e) {
			if (!getItem("token")) {
				uni.navigateTo({
					url: "/pages/login/login"
				});
				return
			}
			uni.navigateTo({
				url: e,
			})
		},
		goKefu() {
			let productInfo = {
				isProduct: true,
				store_name: this.goods_info.goods_name,
				price: this.goods_info.goods_price,
				image: this.goods_info.image,
				sales: this.goods_info.goods_sale,
				stock: (parseInt(this.curStock) >= 999999 ? '货源充足' : this.curStock)
			}
			this.goCustomer(productInfo)
		},

		// 返回首页不刷新：仅当上一页确实是首页时才置标记，避免标记残留影响其他页面
		markBackToHome() {
			try {
				const pages = getCurrentPages();
				const prev = pages.length > 1 ? pages[pages.length - 2] : null;
				if (prev && prev.route === 'pages/home/home') {
					uni.setStorageSync("goodsBack", true);
				}
			} catch (e) { }
		},

		backOneStep() {
			this.markBackToHome();
			uni.navigateBack({
				delta: 1
			});
		},
		changeCurrent(e) {
			this.current = e.detail.current;
			if (this.videoContext && this.current != 0) {
				this.videoContext.pause();
			}
		},
		//点击顶部导航
		tapTit(n) {
			if (this.headTitIndex != n) {
				this.headTitIndex = n;
				this.disWatchScroll = true;
				setTimeout(() => {
					this.disWatchScroll = false;
				}, 300)
				if (n == 0) {
					this.siv = "h-swiper";
				}
				if (n == 1) {
					this.siv = "pick-comments";
				}
				if (n == 2) {
					this.siv = "detail-anchor";
				}
			}
		},

		// 不可购买提示（存在未完成支付的礼包订单）
		showCannotBuy() {
			this.$refs.cannotBuyPopup.open();
		},
		// 跳转我的订单列表（待付款）
		goOrderList() {
			this.$refs.cannotBuyPopup.close();
			uni.navigateTo({
				url: '/pages/order/order?type=1'
			});
		},

		emptyTip() {
			uni.showToast({
				title: '库存不足',
				icon: 'none'
			})
		}

	}
}
</script>

<style scoped>
.seebox {
	padding: 0 20rpx 0 20rpx;
	height: 64rpx;
	background: #FC2B55;
	border-radius: 32rpx 0 0 32rpx;
	position: fixed;
	right: 0;
	top: 500rpx;
	z-index: 90;
}

.stxt {
	font-size: 26rpx;
	color: #fff;
}

.simg {
	width: 24rpx;
	height: 24rpx;
	margin-right: 6rpx;
}


.flex-wrap {
	flex-wrap: wrap;
}

.tx-bold {
	font-weight: bold;
}

.flex-row {
	flex-direction: row;
}

.flex-column {
	flex-direction: column;
}

.sp-bw {
	justify-content: space-between;
}

.jt-ct {
	justify-content: center;
}

.jt-end {
	/* justify-content: end; */
}

.ag-ct {
	align-items: center;
}

.ag-end {
	align-items: flex-end;
}

.flex-1 {
	flex: 1;
}

.tx-ct {
	text-align: center;
}

.normal-tx {
	font-size: 28rpx;
}

.head-n-bar {
	position: fixed;
	z-index: 99;
	left: 0;
	top: 0;
	width: 750rpx;
	border-top-color: #fff;
	height: 44px;
	background: #fff;
}

.leftImg {
	width: 48rpx;
	height: 48rpx;
}

/* 头部统一 44px 内容高度，返回按钮、标题文字、选中下划线共用同一条中线 */
.title-cell {
	width: 360rpx;
	height: 44px;
}

.n-title {
	width: 100rpx;
	height: 44px;
	display: flex;
	align-items: center;
	justify-content: center;
	font-size: 28rpx;
}

.n-tx {
	font-size: 32rpx;
	/* 固定行高与盒高，保证选中/未选中时文字位置一致、下划线紧贴文字下方 */
	line-height: 20px;
	height: 28px;
	padding: 4px 0 2px;
	box-sizing: border-box;
}

.title-in {
	color: #FD4A4C;
	border-bottom: 2px solid #FD4A4C;
}

.hb-icon {
	width: 44px;
	height: 44px;
	/* 命中区域仍是整行 44px，图标底部对齐标题选中下划线（下划线距行底 8px） */
	align-items: flex-end;
	padding: 0 0 8px;
	box-sizing: border-box;
}

.back-icon {
	width: 20px;
	height: 20px;
}

.right-icon-bar {
	width: 68rpx;
	height: 44px;
	/* background-color: #00BFFF;
		border: 1px solid; */
}

.b-icon {
	width: 48rpx;
	height: 48rpx;
	padding: 4rpx;
}

.show-swiper {
	position: relative;
	background-color: #fff;
}

.image-tips {
	position: absolute;
	right: 34rpx;
	bottom: 70rpx;
}

.tips-item {
	/* margin-left: 14rpx; */
	width: 32rpx;
	height: 32rpx;
	border-radius: 50%;
	background: #eee;
	border: 1px solid #fff;
	transform: scale(0.5);
	/* box-shadow: 0 0 4rpx #eee; */
}

.tips-in {
	background: #7F170F;
	box-shadow: 0 0 0 #eee;
}

.goods-info {
	/* position: relative;
		z-index: 9; */
	width: 750rpx;
	background-color: #fff;
	border-top-color: #F3F5F6;
	border-top-style: solid;
	border-top-width: 1px;
	border-left-color: #F3F5F6;
	border-left-style: solid;
	border-left-width: 1px;
	border-right-color: #F3F5F6;
	border-right-style: solid;
	border-right-width: 1px;
}

.g-info-pd {
	padding: 26rpx 32rpx 10rpx;
	align-items: flex-start;
}

.g-info-pd1 {
	padding: 0 32rpx 16rpx;
}

.tuan-tx {
	margin-right: 10rpx;
	background: #FC371F;
	border-radius: 46rpx;
	height: 44rpx;
	line-height: 44rpx;
	padding: 0 26rpx;
	font-size: 28rpx;
	color: #fff;
}

.pv-bar {
	margin: 18rpx 0 28rpx;
	padding: 20rpx 28rpx;
	font-size: 26rpx;
	color: #FF1717;
	background: #FEF1F1;
	border-radius: 12rpx;
}

.goods-info_title {
	line-height: 40rpx;
	font-size: 32rpx;
	font-weight: 400;
	color: #333333;
	/* word-wrap: break-word; */
}

.goods-info_size {
	font-size: 24rpx;
	color: #888888;
	transform: translateY(-6rpx);
}

.price-gap {
	margin-bottom: 10rpx;
}

.goods-info_price {
	margin-top: 20rpx;
	/*color: #fe7459;*/
	color: #FC371F;
	font-size: 40rpx;
	/* align-items: baseline; */
	transform: translateY(-10rpx);
}

.goods-info_price-unit {
	font-size: 30rpx;
	color: #FD4A4C;
	margin-right: 6rpx;
}

.g-price-num {
	color: #FD4A4C;
	font-size: 46rpx;
	line-height: 46rpx;
}

.goods-info_price-type {
	font-size: 24rpx;
	color: #666666
}

.goods-info-buypeople {
	color: #acacac;
	font-size: 26rpx;
}

.old-price {
	margin-left: 20rpx;
	font-size: 28rpx;
	color: #c1c1c1;
	text-decoration: line-through;
}

.gap-empty-line {
	width: 750rpx;
	height: 24rpx;
	background-color: #F3F5F6;
}

.p-right {
	width: 34rpx;
	height: 34rpx;
}

.pick-tx {
	color: #8a8a8a !important;
	/* word-break: break-all; */
}

.normal-fs {
	font-size: 30rpx;
}

.g-cell-title {
	padding: 12rpx 0;
	margin-right: 56rpx;
	line-height: 30rpx;
	font-size: 30rpx;
	color: #acacac;
}

.g-cell-bar {
	padding: 0 30rpx;
}

.goods-deliver {
	width: 750rpx;
	padding: 20rpx 0;
	background: #FFFFFF;
}

.product-container {
	width: 750rpx;
	background-color: #f8f9fd;
}

.comments {
	padding: 32rpx;
	background-color: #fff;
}

.comment-tit {
	font-size: 32rpx;
}

.comment-list {
	margin-top: 30rpx;
}

.face-img {
	margin-right: 14rpx;
	width: 60rpx;
	height: 60rpx;
	border-radius: 50%;
	border: 1px solid #eee;
}

.comment-star {
	width: 30rpx;
	height: 30rpx;
}

.righttime {
	color: #6d6c6c;
	font-size: 26rpx;
	line-height: 26rpx;
}

.username {
	font-size: 28rpx;
	color: #333;
	line-height: 40rpx;
}

.comment-content {
	margin-top: 20rpx;
	margin-bottom: 20rpx;
}

.comment-img {
	width: 170rpx;
	height: 170rpx;
	margin-right: 20rpx;
	border: 1px solid #eee;
	border-radius: 10rpx;
	margin-top: 20rpx;
	margin-bottom: 20rpx;
}

.kefusay {
	background-color: #F0F0F0;
	border-radius: 10rpx;
	padding: 10rpx 20rpx;
	font-size: 26rpx;
	margin-bottom: 15rpx;
	color: #6d6c6c;
}

.gomore {
	width: 228rpx;
	border: 1px solid #c0bdc0;
	font-size: 26rpx;
	font-weight: 500;
	border-radius: 40rpx;
	color: #333;
	text-align: center;
	padding: 10rpx;
}

.shop-panel {
	padding-bottom: 30rpx;
	background-color: #fff;
}

.shop-name {
	margin-bottom: 26rpx;
	color: #333;
}

.shop-about {
	color: #8c8c8c;
	font-size: 26rpx;
}

.shop-img {
	margin-right: 16rpx;
	width: 100rpx;
	height: 100rpx;
	border-radius: 20rpx;
	background-color: #ececec;
}

.collect-icon {
	margin-bottom: 8rpx;
	width: 44rpx;
	height: 44rpx;
}

.show-collect {
	width: 112rpx;
	margin-top: 8rpx;
	color: #8C8C8C;
	font-size: 24rpx;
}

.enter-btn {
	margin: 0 30rpx;
	height: 60rpx;
	padding: 0 50rpx;
	border: 2rpx solid #c0bdc0;
	border-radius: 40rpx;
}

.btn-img {
	margin-right: 10rpx;
	width: 34rpx;
	height: 32rpx;
}

.shop-btn-fs {
	font-size: 26rpx;
}

.shop-btn-gap {
	margin-top: 30rpx;
}

.goods-introduce {
	position: relative;
	padding-top: 24rpx;
	background: #fff;
}

.goods-in-title {
	margin: 40rpx 32rpx;
	text-align: center;
	padding: 10rpx 0 10rpx;
	font-size: 32rpx;
	width: 170rpx;
}

.active-goods-in-title {
	position: relative;
	color: #FD4A4C !important;
	border-bottom: 2px solid #FD4A4C;
}

.bottom-white-bar {
	width: 750rpx;
	height: 108rpx;
	background-color: #fff;
}

.cart-num {
	background-image: linear-gradient(to bottom, #FE725A, #FC371F);
	border-radius: 50%;
	font-size: 20rpx !important;
	color: #FFFFFF;
	position: absolute;
	text-align: center !important;
	width: 32rpx;
	height: 32rpx;
	line-height: 32rpx;
	right: 16rpx;
	top: 14rpx;
	align-items: center;
}

.mall-footer {
	position: fixed;
	bottom: -1px;
	left: 0;
	right: 0;
	border-top-color: #F3F5F6;
	border-top-width: 1px;
	border-top-style: solid;
	background: #fff;
}

.footer-top {
	background: #666666;
	color: #eae8e8;
	text-align: center;
	line-height: 80rpx;
}

.foot-img-box {
	position: relative;
	width: 100rpx;
	height: 100rpx;
}

.foot-image {
	width: 44rpx;
	height: 44rpx;
}

.foot-image1 {
	width: 50rpx;
	height: 50rpx;
}

.go-buy-btn {
	font-size: 30rpx;
	width: 228rpx;
	line-height: 76rpx;
	height: 78rpx;
	color: #fff;
	border-radius: 80rpx;
	transform-origin: center;
	transform: scale(0.9);
}

.long-btn {
	flex: 1;
	color: #fff !important;
	margin: 14rpx;
	/* width: 490rpx!important; */
}

.buy-btn-tx {
	font-size: 28rpx;
	color: #fff;
}

.add-btn-tx {
	font-size: 28rpx;
	color: #FF5500;
}

.add-car-btn {
	border: 1px solid #FF5500;
	background: #FFFFFF;
}

.buy-now-btn {
	background-image: linear-gradient(to right, #FF5500, #FF5500);
}

.right-btn-area {
	padding-right: 20rpx;
	justify-content: flex-end;
}

.msg-icon {
	margin-left: 20rpx;

}

.mall-action {
	position: fixed;
	top: 0;
	bottom: -1px;
	left: 0;
	right: 0;
	background: rgba(0, 0, 0, .6);
	z-index: 999;
}

.mall-action_box {
	width: 750rpx;
	background-color: #fff;
	border-radius: 10px 10px 0px 0px;
	position: absolute;
	bottom: 0;
}

.gg-height {
	justify-content: flex-end;
	width: 750rpx;
}

.mall-action-close {
	width: 30rpx;
	height: 30rpx;
}

.mall-action-close-box {
	width: 68rpx;
	height: 68rpx;
}

.goods-box-image {
	height: 188rpx;
	width: 188rpx;
	border-radius: 20rpx;
	margin-right: 30rpx;
}

.goods-box-price {
	font-size: 36rpx;
	font-weight: 500;
	color: #FD4A4C;
	margin-top: 20rpx;
}

.goods-box-store {
	font-size: 28rpx;
	font-weight: 400;
	color: #B2B2B2;
	margin-top: 25rpx;
}

.size-out {
	padding-right: 20rpx;
}

.size-tag {
	margin-left: 32rpx;
	margin-top: 20rpx;
	font-size: 28rpx;
	line-height: 28rpx;
}

.size-item {
	line-height: 70rpx;
	margin-left: 32rpx;
	margin-top: 15rpx;
	padding: 0 30rpx;
	font-size: 30rpx;
	border-radius: 5px;
	text-align: center;
	border: 1px solid #D8DFE5;
	color: #595959;
}

.noneActive {
	color: #b2b2b2 !important;
	border-color: #eee !important;
}

.goods_size {
	color: #FD4A4C;
	border: 1px solid #FD4A4C;
}

.num-show-buy {
	padding-top: 50rpx;
	border-top: 1rpx solid #ddd;
}

.goods_number {
	justify-content: center;
	align-items: center;
	border-radius: 10rpx;
}

.mini-num-input {
	height: 46rpx;
	justify-content: center;
	align-items: center;
	text-align: center;
	font-size: 28rpx;
	font-weight: bold;
	color: #000;
	background: #EFF5F5;
	margin: 0 6rpx;
}

.number-add {
	width: 70rpx;
	height: 46rpx;
	margin: 0 3px;
	text-align: center;
	background-color: #EFF5F5;
}

.a-icon {
	font-size: 28rpx;
	height: 46rpx;
	line-height: 46rpx;
	justify-content: center;
	align-items: center;
	font-weight: bold;
	background-color: #EFF5F5;
	border-color: #fff !important;

}

.goods-comfirm-btn {
	width: 680rpx;
	margin-bottom: 26rpx;
	font-size: 32rpx;
	font-weight: 400;
	color: #FFFFFF;
	line-height: 88rpx;
	height: 88rpx;
	background-image: linear-gradient(to right, #FF5500, #FF5500);
	border-radius: 24px;
	text-align: center;
	margin-top: 50rpx;
}

.empty-confirm {
	background: #bbb !important;
}

.input-num-right-box {
	width: 240rpx;
	margin-right: 32rpx;
}


.dre-coin {
	color: #F9A51D;
	border: 1px solid #F9A51D;
	border-radius: 6rpx;
	font-size: 22rpx;
	padding: 0 16rpx;
}

.fenhong-coin {
	color: #FFA800;
	border: 1px solid #FFA800;
	border-radius: 40rpx;
	font-size: 22rpx;
	padding: 0 16rpx;
	margin-right: 10rpx;
}

.collect-box {
	padding-top: 34rpx;
	padding-right: 34rpx;
}

.shop-l-box {
	padding-left: 34rpx;
	padding-top: 34rpx;
}

.goods-tag {
	background-image: linear-gradient(to right, #FD4A4C, #fa3c41);
	font-size: 24rpx;
	color: #FFFFFF;
	border-radius: 8rpx;
	border: 1px solid #FD4A4C;
	margin-bottom: 10rpx;
	padding: 2rpx 16rpx;
	margin-right: 8rpx;
}

.zi-ying {
	height: 32rpx;
	line-height: 32rpx;
	font-size: 12px;
	background: #7F170F;
	border-radius: 2px;
	color: #fff;
	padding: 0 3px;
	margin-left: 5px;
}

.text-one {
	font-size: 30rpx;
	line-height: 46rpx;
	margin-bottom: 16rpx;
}

.sub-title-text {
	font-size: 24rpx;
	color: #777;
	line-height: 40rpx;
}

.goods-bottom-bar {
	padding: 16rpx 0;
	background-color: #FEF1F1;
}

.goods-bottom-img {
	margin-right: 4rpx;
	width: 30rpx;
	height: 30rpx;
}

.g-info-tx {
	font-size: 26rpx;
	line-height: 26rpx;
}

.dre {
	margin-top: 10rpx;
	margin-right: 12rpx;
	font-size: 22rpx;
	line-height: 32rpx;
	border-radius: 6rpx;
	border: 1px solid #7F170F;
	padding: 0 4rpx;
	color: #7F170F;
	/* #ifndef APP-NVUE */
	white-space: nowrap;
	/* #endif */
}

.cannot-buy-popup {
	width: 560rpx;
	background-color: #FFFFFF;
	border-radius: 20rpx;
	padding: 48rpx 40rpx 40rpx;
	flex-direction: column;
	align-items: center;
}

.cannot-buy-title {
	font-size: 32rpx;
	font-weight: 600;
	color: #000000;
	margin-bottom: 30rpx;
	text-align: center;
}

.cannot-buy-tip {
	width: 100%;
	font-size: 28rpx;
	color: #333333;
	line-height: 44rpx;
	text-align: center;
}

.cannot-buy-btn {
	margin-top: 40rpx;
	width: 100%;
	height: 80rpx;
	line-height: 80rpx;
	text-align: center;
	border-radius: 40rpx;
	background-image: linear-gradient(to right, #FF5500, #FF5500);
	color: #FFFFFF;
	font-size: 30rpx;
}

/* 甄选礼包 */
.combo-panel {
	padding: 32rpx;
	background-color: #fff;
}

.combo-header {
	margin-bottom: 24rpx;
}

.combo-bar {
	width: 8rpx;
	height: 32rpx;
	background: #FD4A4C;
	border-radius: 4rpx;
	margin-right: 12rpx;
}

.combo-title {
	font-size: 32rpx;
	color: #333;
}

.combo-scroll {
	width: 100%;
	white-space: nowrap;
}

.combo-list {
	display: flex;
	flex-direction: row;
}

.combo-item {
	display: flex;
	flex-direction: column;
	width: 178rpx;
	margin-right: 20rpx;
	flex-shrink: 0;
}

.combo-img-box {
	position: relative;
	width: 178rpx;
	height: 178rpx;
}

.combo-img {
	width: 100%;
	height: 100%;
	border-radius: 16rpx;
	background-color: #f5f5f5;
}

.combo-num {
	position: absolute;
	right: 0;
	bottom: 0;
	height: 34rpx;
	line-height: 34rpx;
	padding: 0 12rpx;
	font-size: 22rpx;
	color: #fff;
	background-color: rgba(0, 0, 0, 0.45);
	border-radius: 16rpx 0 16rpx 0;
}

.combo-name {
	margin-top: 12rpx;
	font-size: 24rpx;
	color: #333;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.combo-price {
	font-size: 28rpx;
	color: #FD4A4C;
	font-weight: bold;
}
</style>
