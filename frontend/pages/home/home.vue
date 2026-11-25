<template>
	<view class="tabs">
		<mescroll-body :down="downOption" :up="upOption" :bottom="120" @up="upCallback" @init="mescrollInit">
			<view class="pagetop">
				<!-- 顶部搜索栏 -->
				<view class="topBG" :class="{ 'header-solid': headerScrolled }"
					:style="{ 'padding-top': statusBarHeight + 'px' }">
					<view class="topBox">
						<!-- 去掉原 logo 行；搜索框 + 购物车同一行，购物车移到搜索框右侧 -->
						<view class="searchRow">
							<view class="search ag-ct" @click="goPath('/pages/mall/sort/search')">
								<image class="icon" src="/static/home/searchb.png" />
								<view class="txt">请输入关键词</view>
								<view class="search-btn">搜索</view>
							</view>
							<!-- 购物车入口：由底部导航移到商城首页（现位于搜索框右侧），带商品数量角标 -->
							<view class="cart ag-ct" @click="goPath('/pages/mall/shopCar/shopCar')">
								<image class="cart-icon" src="/static/tabbar/icon3.svg" mode="widthFix">
								</image>
								<view class="num" v-if="carNum > 0">{{ carNum > 99 ? '99+' : carNum }}</view>
							</view>
						</view>
					</view>
				</view>
				<view>
					<!-- 轮播banner图（平铺到顶） -->
					<view class="banner">
						<swiper class="swiper" :indicator-dots="swiperList.length > 1"
							indicator-color="rgba(255,255,255,0.6)" indicator-active-color="#fff"
							:circular="swiperList.length > 1" @change="handleChange"
							:autoplay="swiperList.length > 1 ? 'true' : 'false'"
							:disable-touch="swiperList.length <= 1">
							<swiper-item v-for="(swiper, index) in swiperList" :key="index">
								<view class="swiper-item-img cover-img"
									:style="{ backgroundImage: swiper.title_img.url ? 'url(' + swiper.title_img.url + '?x-oss-process=image/resize,h_920)' : '' }"
									:class="currentIndex == index ? 'swiperactive' : ''"> </view>
							</swiper-item>
						</swiper>
					</view>
					<!-- 礼包商品（重叠在banner底部，单张图展示） -->
					<view class="gift-section" :class="{ 'gift-section--list': giftPackage.length > 1 }"
						v-if="giftPackage.length > 0">
						<view class="gift-header">
							<view class="feature-item">
								<image src="/static/home/design/mr8okn9c-fqaeak8.svg" mode="aspectFit"></image>
								<text>严选精品好物</text>
							</view>
							<view class="feature-item">
								<image src="/static/home/design/mr8okn9c-r8ebfym.svg" mode="aspectFit"></image>
								<text>好价好物极速达</text>
							</view>
							<view class="feature-item">
								<image src="/static/home/design/mr8okn9c-tbb3kvu.svg" mode="aspectFit"></image>
								<text>售后无忧保障</text>
							</view>
						</view>
						<!-- 礼包只有 1 个：单张图展示 -->
						<image v-if="giftPackage.length === 1" class="gift-img"
							:src="$goodsImgMt(giftPackage[0].image, 600)" mode="widthFix"
							@click="godetails(giftPackage[0])" />
						<!-- 礼包大于 1 个：甄选礼包列表 -->
						<view class="giftlist-section" v-else>
							<view class="section-header">
								<view class="title-box">
									<text class="title">甄选礼包</text>
								</view>
								<view class="view-all" @click="goPath('/pages/mall/sort/sub?gift=1&title=甄选礼包')">
									<text>查看全部</text>
									<image src="/static/home/design/mr8okn9c-o2zjogr.svg" mode="aspectFit"></image>
								</view>
							</view>
							<scroll-view scroll-x class="giftlist-products" :show-scrollbar="false">
								<view class="giftlist-product-card" :style="giftCardWidthStyle"
									v-for="(item, index) in giftPackage" :key="index" @click="godetails(item)">
									<image class="product-img" :style="giftImgHeightStyle"
										:src="$goodsImgMt(item.image)" mode="aspectFill" />
									<text class="product-name">{{ item.name }}</text>
									<view class="pv-tag" v-if="parseFloat(item.pv) > 0">PV {{ item.pv }}</view>
									<view class="price-row">
										<view class="price">
											<text class="symbol">￥</text>
											<text class="integer">{{ formatPriceInt(item.price) }}</text>
											<text class="decimal">{{ formatPriceDec(item.price) }}</text>
										</view>
									</view>
								</view>
							</scroll-view>
						</view>
					</view>
					<!-- 会员动态：标题、跑马灯数据、查看全部> 同一行（白底 + #B7E1B0 边框）。
					     刻意用父级内联实现（不用 member-dynamic 自定义组件）：
					     实测冷启动首屏 setData 高峰期间，该自定义组件的视图层节点会概率性地不被创建，
					     导致跑马灯整片空白（父级普通元素则始终正常）。内联后与标题同帧渲染，
					     既不空白、也不会因为“晚出来”把下方内容往下挤。member-dynamic 仍供会员动态页（list 模式）使用。
					     区块始终占位（固定 88rpx），只在接口已返回且确实无数据时才折叠，避免布局抖动。 -->
					<view class="member-section"
						:class="{ 'member-section--hidden': memberLoaded && memberList.length === 0 }">
						<text class="ms-title">会员动态</text>
						<view class="ms-marquee">
							<view class="mk-marquee">
								<view class="mk-track" :class="{ 'mk-run': memberList.length > 0 }">
									<view class="mk-item" v-for="(item, index) in memberMarqueeItems" :key="index">
										<image class="mk-avatar" :src="item.avatar || '/static/my/head.png'"
											mode="aspectFill"></image>
										<text class="mk-name">{{ item.name }}</text>
										<text class="mk-time">--{{ item.timeText }}</text>
									</view>
								</view>
							</view>
						</view>
						<view class="ms-more" @click="goPath('/pages/members/memberReg')">
							<image src="/static/home/design/mr8okn9c-o2zjogr.svg" mode="aspectFit"></image>
						</view>
					</view>
					<!-- 菜单栏（金刚区：精选爆款、新品上市固定 + 动态分类 + 全部分类） -->
					<view class="menu-box" v-if="filteredMenuList.length > 1">
						<view class="contBox flex-row">
							<view class="cont2" v-for="(it, i) in filteredMenuList" :key="i" @click="onMenuClick(it)">
								<view class="contLeft">
									<image class="img" :src="it.icon" mode="aspectFit"></image>
									<view class="tit">{{ it.name }}</view>
								</view>
							</view>
						</view>
					</view>
				</view>
			</view>
			<!-- 精选爆款 -->
			<view class="hot-section" v-if="hotList.length > 0">
				<view class="section-header">
					<view class="title-box">
						<text class="title">精选爆款</text>
						<image class="title-icon" src="/static/home/design/mr8okn9c-cflh91d.svg" mode="aspectFit">
						</image>
					</view>
					<view class="view-all" @click="goPath('/pages/mall/sort/sub?dis_site=4&title=精选爆款')">
						<text>查看全部</text>
						<image src="/static/home/design/mr8okn9c-o2zjogr.svg" mode="aspectFit"></image>
					</view>
				</view>
				<scroll-view scroll-x class="hot-products" :show-scrollbar="false">
					<view class="hot-product-card" v-for="(item, index) in hotList" :key="index"
						@click="godetails(item)">
						<image class="product-img" :src="$goodsImgMt(item.image)" mode="aspectFill" />
						<text class="product-name">{{ item.name }}</text>
						<view class="pv-tag" v-if="parseFloat(item.pv) > 0">PV {{ item.pv }}</view>
						<view class="price-row">
							<view class="price">
								<text class="symbol">￥</text>
								<text class="integer">{{ formatPriceInt(item.price) }}</text>
								<text class="decimal">{{ formatPriceDec(item.price) }}</text>
							</view>
							<view class="cart-icon" @click.stop="addCart(item)">
								<image src="/static/home/design/mr8okn9c-nrt3j53.svg" mode="aspectFit" />
							</view>
						</view>
					</view>
				</scroll-view>
			</view>
			<!-- 新品上市 -->
			<view class="new-section" v-if="newList.length > 0">
				<view class="section-header">
					<view class="title-box">
						<text class="title">新品上市</text>
						<image class="title-icon" src="/static/home/design/mr8okn9c-eqp2wv3.svg" mode="aspectFit">
						</image>
					</view>
					<view class="view-all" @click="goPath('/pages/mall/sort/sub?dis_site=2&title=新品上市')">
						<text>查看全部</text>
						<image src="/static/home/design/mr8okn9c-o2zjogr.svg" mode="aspectFit"></image>
					</view>
				</view>
				<scroll-view scroll-x class="new-products" :show-scrollbar="false">
					<view class="new-product-card" v-for="(item, index) in newList" :key="index"
						@click="godetails(item)">
						<image class="product-img" :src="$goodsImgMt(item.image)" mode="aspectFill" />
						<text class="product-name">{{ item.name }}</text>
						<view class="pv-tag" v-if="parseFloat(item.pv) > 0">PV {{ item.pv }}</view>
						<view class="price-row">
							<view class="price">
								<text class="symbol">￥</text>
								<text class="integer">{{ formatPriceInt(item.price) }}</text>
								<text class="decimal">{{ formatPriceDec(item.price) }}</text>
							</view>
							<view class="cart-icon" @click.stop="addCart(item)">
								<image src="/static/home/design/mr8okn9c-nrt3j53.svg" mode="aspectFit" />
							</view>
						</view>
					</view>
				</scroll-view>
			</view>
			<!-- 商品列表 -->
			<view class="goods-box">
				<view class="goodslist">
					<template v-for="(cho, cin) in choiceList" :key="cin">
     	<view v-if="cin % 2 == 0" class="goodsitem">
						<view class="selectedLIst" @click="godetails(cho)">
							<view class="selectedItemImg">
								<image style="width: 100%; height: 100%; border-radius: 16rpx 16rpx 0 0;"
									mode="aspectFill" :src="$goodsImgMt(cho.image)" />
							</view>
							<view class="infobox">
								<view class="title">{{ cho.name }}</view>
								<view class="tags-row">
									<view class="pv-tag-main" v-if="parseFloat(cho.pv) > 0">PV {{ cho.pv }}</view>
									<view class="sold-tag" v-if="cho.sale > 0">已售：{{ cho.sale }}</view>
								</view>
								<view class="money">
									<view class="current-price">
										<text class="symbol">￥</text>
										<text class="integer">{{ formatPriceInt(cho.price) }}</text>
										<text class="decimal">{{ formatPriceDec(cho.price) }}</text>
										<text class="original-price"
											v-if="parseFloat(cho.market_price) > parseFloat(cho.price)">￥{{
												cho.market_price }}</text>
									</view>
									<view class="cart-icon" @click.stop="addCart(cho)">
										<image src="/static/home/design/mr8okn9c-nrt3j53.svg" mode="aspectFit" />
									</view>
								</view>
							</view>
						</view>
					</view>
     </template>
				</view>
				<view class="goodslist">
					<template v-for="(cho, cin) in choiceList" :key="cin">
     	<view v-if="cin % 2 != 0" class="goodsitem">
						<view class="selectedLIst" @click="godetails(cho)">
							<view class="selectedItemImg">
								<image style="width: 100%; height: 100%; border-radius: 16rpx 16rpx 0 0;"
									mode="aspectFill" :src="$goodsImgMt(cho.image)" />
							</view>
							<view class="infobox">
								<view class="title">{{ cho.name }}</view>
								<view class="tags-row">
									<view class="pv-tag-main" v-if="parseFloat(cho.pv) > 0">PV {{ cho.pv }}</view>
									<view class="sold-tag" v-if="cho.sale > 0">已售：{{ cho.sale }}</view>
								</view>
								<view class="money">
									<view class="current-price">
										<text class="symbol">￥</text>
										<text class="integer">{{ formatPriceInt(cho.price) }}</text>
										<text class="decimal">{{ formatPriceDec(cho.price) }}</text>
										<text class="original-price"
											v-if="parseFloat(cho.market_price) > parseFloat(cho.price)">￥{{
												cho.market_price }}</text>
									</view>
									<view class="cart-icon" @click.stop="addCart(cho)">
										<image src="/static/home/design/mr8okn9c-nrt3j53.svg" mode="aspectFit" />
									</view>
								</view>
							</view>
						</view>
					</view>
     </template>
				</view>
			</view>
		</mescroll-body>
		<!--	公告弹窗-->
		<gg-popup ref="notice" type="center" :maskClick="false">
			<view class="popBox flex-column">
				<view class="img"></view>
				<view class="body flex-column sp-bw">
					<template v-for="(itm, ind) in newsLis" :key="ind">
     	<scroll-view scroll-y class="part" v-if="newsId == ind">
						<view class="tit">{{ itm.title }}</view>
						<rich-text :nodes="getHtml(itm.content)"></rich-text>
					</scroll-view>
     </template>
					<view class="minbox">
						<view class="btn" style="border: 2rpx solid #c3c3c3" @click="close(newsLis[newsId], 0)">
							{{ $t("关闭") }}</view>
						<view class="btn" style="background: linear-gradient(to right, #0394fa, #007af5); color: #fff"
							@click="close(newsLis[newsId], 1)" v-if="newsId != newsLis.length - 1">{{ $t("下一条") }}
						</view>
					</view>
				</view>
			</view>
		</gg-popup>
		<tabbar currentPage="/pages/home/home" />
		<update-panel />
	</view>
</template>

<script>
import {
	mallGoodsList,
	bannerList,
	mallCategory,
	articleUnread,
	articleList,
	mallGoodsInfo,
	mallCartAdd,
	mallCart,
	userLatest
} from "../../api";
import {
	postRequest,
	getRequest
} from "../../utils/net";
import ggPopup from "@/components/u-popup/uni-popup.vue";
export default {
	name: "index",
	components: {
		ggPopup
	},
	data() {
		return {
			statusBarHeight: uni.getSystemInfoSync().statusBarHeight,
			oc: 1,
			marginTop: '0',
			width: '100%',
			no_read_num: 0, //
			carNum: 0, // 购物车商品数量（右上角角标）
			good_type: 0,//0普通商品，1签到商品，2套餐商品
			siv2: '',//subTab滑向
			subIndex: 0,//分类选择下标
			menuList: [],
			tabIndex: 0,
			mescroll: null, //mescroll实例对象
			downOption: {
				use: false // 是否启用下拉刷新; 默认true
			},
			upOption: {
				onScroll: true, // 监听滚动事件
				textLoading: this.$t("加载中..."),
				textNoMore: this.$t(" 到底啦～ "),
				use: true, // 是否启用上拉加载; 默认true
				auto: true, // 是否在初始化完毕之后自动执行上拉加载的回调; 默认true
				page: {
					num: 0, // 当前页码,默认0,回调之前会加1,即callback(page)会从1开始
					size: 20 // 每页数据的数量
				},
				noMoreSize: 1, //如果列表已无数据,可设置列表的总数量要大于半页才显示无更多数据;避免列表数据过少(比如只有一条数据),显示无更多数据会不好看; 默认5
				empty: {
					use: true, // false不使用空布局
					icon: "",
					tip: this.$t("暂无数据~") // 提示
				}
			},
			newsLis: [], //公告列表
			newsId: 0,
			swiperList: [{ 'title_img': { 'url': '' } }, { 'title_img': { 'url': '' } }],
			currentIndex: 0,
			articleItem: [], //头条
			choiceList: [],
			giftPackage: [], // 礼包商品（数组，按数量决定单图/列表展示）
			headerScrolled: false, // 头部是否滚动变色
			_homeActive: true, // 首页是否处于前台（控制是否处理滚动，避免切走/冷启动时误处理）
			_homeReady: false,
			_homeLockScroll: false, // H5 进入后的锁定观察期，期间强制归零，抵消浏览器恢复滚动位置
			_homeHideTimer: null,
			_homeReadyTimer: null,
			hotList: [], // 精选爆款商品（dis_site=4）
			newList: [], // 新品上市商品（dis_site=2）
			// 会员动态（父级内联实现）：数据列表 + 接口是否已返回。
			// memberLoaded 用于区分「还没加载」和「确实没数据」，避免加载期间折叠造成布局抖动
			memberList: [],
			memberLoaded: false,
			};
	},
	computed: {
		isAppMount() {
			return this.$store.state.isAppMount;
		},
		// 礼包卡片宽度：2个商品 340rpx（=170px），3个商品 220rpx（=110px），4个及以上保持默认样式
		// px→rpx 按 375px 设计稿换算（1px = 2rpx）
		giftCardWidthStyle() {
			const len = this.giftPackage.length;
			if (len === 2) return 'width: 320rpx;';
			if (len === 3) return 'width: 210rpx;';
			return '';
		},
		// 礼包商品图高度：与卡片宽度一致
		giftImgHeightStyle() {
			const len = this.giftPackage.length;
			if (len === 2) return 'height: 320rpx;';
			if (len === 3) return 'height: 210rpx;';
			return '';
		},
		// 金刚区列表：精选爆款/新品上市无商品时隐藏对应项，仅剩全部分类时整个金刚区不显示
		filteredMenuList() {
			return this.menuList.filter(item => {
				if (item.type === 'hot' && this.hotList.length === 0) return false;
				if (item.type === 'new' && this.newList.length === 0) return false;
				return true;
			});
		},
		// 跑马灯无缝滚动：复制一份拼接，第一组滚出后第二组接上（-50% 位移刚好一轮）
		memberMarqueeItems() {
			return this.memberList.concat(this.memberList);
		}
	},
	onLoad() {
		uni.setStorageSync("noshow", "");
	},
	onReady() {
		// #ifdef APP-PLUS
		// iOS：禁用 WebView 回弹（橡皮筋）效果。
		// 首页用 mescroll-body（页面级滚动），页面的回弹由 WKWebView 原生 UIScrollView 控制，
		// pages.json 已配 bounce:"none"，此处 setStyle 双保险
		plus.webview.currentWebview().setStyle({
			bounces: false
		});
		if (!this.isAppMount) {
			plus.navigator.closeSplashscreen();
			this.$store.commit("isAppMount", true);
		}
		// #endif
	},
	// 页面级滚动监听（mescroll-body 基于页面滚动，不派发 scroll 事件）。
	// 注意：本项目 page 设置了 overflow-y:auto，滚动发生在 .uni-page-body 容器内部、
	// document 不滚动，导致 onPageScroll 在 App/H5 都不触发。因此头部背景色变化与
	// mescroll 的滚动同步统一改为 bindBodyScroll 直接监听容器 scroll 实现（见 methods）。
	// 这里保留 onPageScroll 仅作为 document 滚动时的兜底，并同步给 mescroll。
	onPageScroll(e) {
		if (!this._homeReady) return; // 忽略初始化/恢复滚动位置的误触发
		if (this._homeLockScroll) { this._homeForceTop(); return; } // 锁定期间强制归零，忽略浏览器恢复滚动
		let scrollTop = (e && e.scrollTop) || 0;
		if (scrollTop <= 20) {
			this.headerScrolled = false;
		} else {
			this.headerScrolled = true;
		}
		if (this.mescroll) this.mescroll.onPageScroll(e);
	},
	// 上拉加载更多：mescroll-body 依赖页面级 onReachBottom 生命周期来触发 upCallback。
	// 之前用 mescroll-uni 时由组件内部 scroll 事件触发，切到 mescroll-body 后必须由页面声明该方法；
	// 否则上划加载更多（加载下一页商品）不会触发。
	onReachBottom() {
		if (!this._homeReady || this._homeLockScroll) return; // 忽略初始化/锁定期间的误触发
		if (this.mescroll) this.mescroll.onReachBottom();
	},
	onShow() {
		// 购物车角标：每次回到商城页刷新（从购物车页返回后数量会变）
		this.loadCartNum();
		// goodsBack 只表示「从商品详情返回首页」，仅用于跳过商品列表的重置（保留浏览位置）。
		// 顶部区块（banner / 甄选礼包 / 金刚区）必须每次进入都拉取：该标记是持久化 storage、
		// 只由首页消费，一旦残留（如详情页规格弹窗拦截返回时已置标记、App 被杀后再打开），
		// 首页顶部会整片空白（banner 无图、礼包区块 v-if 不成立），必须再切一次页面才恢复。
		const backFromGoods = !!uni.getStorageSync("goodsBack");
		uni.removeStorageSync("goodsBack");

		let token = uni.getStorageSync("token")
		if (token) {
			this.getUnread();
			this.getarticleList()
		}
		this.getbannerList();
		this.getkongolist();
		this.getGiftPackage();
		// 爆款/新品是随机抽样的展示位：从商品详情返回时保持原样，避免每次返回商品位都跳动
		if (!backFromGoods) {
			this.getHotList();
			this.getNewList();
		}
		// 会员动态：每次进入都拉取（父级内联实现，不再依赖子组件 emit）
		this.getMemberList();
		if (this.mescroll && !backFromGoods) {
			this.choiceList = []; //清空
			this.mescroll.resetUpScroll();
		}
		clearTimeout(this._homeHideTimer); // 取消离开页面的延迟置否
		this._homeActive = true;
		this.bindBodyScroll();
		this._homeReady = false;
		clearTimeout(this._homeReadyTimer);
		// #ifdef H5
		this.headerScrolled = false;
		// 进入完成：归零并放开监听
		// H5 需等 load（或已 complete）再放开，避免浏览器恢复滚动位置在 300ms 后才触发导致误显示
		try {
			if ('scrollRestoration' in history) history.scrollRestoration = 'manual'; // 禁用浏览器滚动位置自动恢复
		} catch (e) { }
		if (document.readyState === 'complete') {
			this._enterReady();
		} else {
			window.removeEventListener('load', this._homeLoadReady, true);
			window.addEventListener('load', this._homeLoadReady, true);
			this._homeReadyTimer = setTimeout(() => { this._homeLoadReady(); }, 800); // 兜底
		}
		// #endif
		// #ifndef H5
		// App：页面位置由原生 webview 保留，从其他页面返回时仍停在离开前的滚动位置，
		// 因此不能无条件清掉顶部色块（否则会出现「界面不在最顶部、色块却不显示，滑动一下才出现」）。
		// 这里改为按实际滚动位置还原色块（见 syncHeaderScrolled），拿不到布局时保持原值。
		this._homeReadyTimer = setTimeout(() => {
			this._homeReady = true;
			this.syncHeaderScrolled();
		}, 300);
		// #endif
	},
	onHide() {
		// 延迟置否：冷启动期 onHide（如原生启动图）后若很快 onShow，则保持前台，避免监听失效
		clearTimeout(this._homeHideTimer);
		this._homeHideTimer = setTimeout(() => { this._homeActive = false; }, 300);
	},
	onUnload() {
		this.unbindBodyScroll();
	},
	mounted() {
		// #ifdef H5
		// 冷启动首屏 onShow 可能早于文档滚动环境就绪，重新绑定一次确保监听有效
		if (this._homeScrollFn) {
			document.removeEventListener('scroll', this._homeScrollFn, true);
			this._homeScrollFn = null;
		}
		this.bindBodyScroll();
		// #endif
	},
	methods: {
		// 直接监听实际滚动容器（.uni-page-body），兼容 page 内部滚动导致 onPageScroll 不触发的情况。
		// 同时把 scrollTop 同步给 mescroll.onPageScroll，保证上拉加载、回到顶部按钮、scroll 事件正常。
		bindBodyScroll() {
			// #ifdef H5
			if (this._homeScrollFn) return;
			const handler = (e) => {
				if (!this._homeActive || !this._homeReady) return; // 非前台或初始化期不处理
				if (this._homeLockScroll) { this._homeForceTop(); return; } // 锁定期间强制归零，忽略浏览器恢复滚动
				// 捕获阶段监听可拿到实际滚动元素，兼容 .uni-page-body / document / mescroll 内部容器等差异
				let scrollTop = 0;
				const target = e && e.target;
				if (target && target.scrollTop != null) {
					scrollTop = Math.max(scrollTop, target.scrollTop);
				}
				scrollTop = Math.max(
					scrollTop,
					window.pageYOffset || 0,
					(document.documentElement && document.documentElement.scrollTop) || 0
				);
				this.headerScrolled = scrollTop > 20;
				if (this.mescroll) this.mescroll.onPageScroll({ scrollTop });
				// H5 上拉加载更多：本项目 page 内部滚动导致 onReachBottom 不触发，
				// 这里直接监听实际滚动容器是否触底，手动触发上拉回调（mescroll 内部会校验 isUpScrolling/hasNext，不会重复加载）
				if (this.mescroll && target && target.scrollHeight != null) {
					const _distance = target.scrollHeight - target.scrollTop - target.clientHeight;
					if (_distance <= 60) {
						this.mescroll.onReachBottom();
					}
				}
			};
			this._homeScrollFn = handler;
			// 捕获阶段监听 document 的 scroll，能捕获页面内任意元素（含子容器）的滚动事件
			document.addEventListener('scroll', handler, true);
			// #endif
		},
		unbindBodyScroll() {
			// #ifdef H5 || APP-PLUS
			if (this._homeScrollFn) {
				document.removeEventListener('scroll', this._homeScrollFn, true);
			}
			if (this._homeScrollTimer) clearInterval(this._homeScrollTimer);
			if (this._homeReadyTimer) clearTimeout(this._homeReadyTimer);
			this._homeScrollFn = null;
			this._homeScrollEl = null;
			// #endif
			// #ifdef H5
			window.removeEventListener('load', this._homeLoadReady, true);
			// #endif
		},
		// 进入完成：归零并放开滚动监听
		// 强制回到顶部并清颜色（H5 进入/锁定期间反复调用，抵消浏览器恢复滚动位置）
		_homeForceTop() {
			try {
				window.scrollTo(0, 0);
				// 归零所有可能的页面级滚动容器（H5 实际滚动容器不一定是 document/.uni-page-body）
				const sels = ['.uni-page-body', '.mescroll-body', '.mescroll-body-content', '.tabs', 'body', 'html'];
				sels.forEach((sel) => {
					const nodes = document.querySelectorAll(sel);
					nodes.forEach((n) => { try { n.scrollTop = 0; } catch (e) { } });
				});
			} catch (e) { }
			this.headerScrolled = false;
			if (this.mescroll) this.mescroll.onPageScroll({ scrollTop: 0 });
		},
		// 按实际滚动位置还原顶部色块：
		// 从其他页面返回首页时页面仍停留在离开前的滚动位置，而 headerScrolled 只在滚动事件里更新，
		// 会出现「界面没有停在最顶部、色块却不显示，需要滑动一下才出现」。
		// 这里用顶部内容块相对视口的偏移换算 scrollTop 作为兜底（不依赖 onPageScroll 是否触发），
		// 拿不到布局时保持当前状态，避免误清色块。
		syncHeaderScrolled() {
			uni.createSelectorQuery().in(this).select('.pagetop').boundingClientRect(rect => {
				if (!rect) return;
				const scrollTop = Math.max(0, -(rect.top || 0));
				this.headerScrolled = scrollTop > 20;
			}).exec();
		},
		_enterReady() {
			this._homeForceTop();
			this._homeReady = true;
			// 进入后短暂锁定：浏览器可能在 load 之后才恢复滚动位置，锁定期间任何滚动都强制归零，避免误显示
			this._homeLockScroll = true;
			clearTimeout(this._homeLockTimer);
			this._homeLockTimer = setTimeout(() => {
				this._homeLockScroll = false;
			}, 800);
		},
		// H5：load 完成后再归零并放开，覆盖浏览器在 load 后才恢复滚动位置的时机
		_homeLoadReady() {
			window.removeEventListener('load', this._homeLoadReady, true);
			clearTimeout(this._homeReadyTimer);
			this._enterReady();
		},
		// 加入购物车
		addCart(item) {
			if (!uni.getStorageSync('token')) {
				uni.navigateTo({ url: '/pages/login/login' })
				return;
			}
			if (!item.add_cart) {
				uni.showToast({ title: '该商品暂不支持加入购物车', icon: 'none' })
				return;
			}
			uni.showLoading({ title: '加载中' })
			getRequest(mallGoodsInfo, { id: item.id }).then(res => {
				uni.hideLoading()
				if (res.data.code != 0) {
					uni.showToast({ title: res.data.msg || '获取商品信息失败', icon: 'none' })
					return;
				}
				let g_data = res.data.data || {};
				let specData = g_data.suk_list || { difference: [{ key: null, id: '' }] };
				let diff = specData.difference || [];
				if (!diff.length) {
					uni.showToast({ title: '商品规格信息异常', icon: 'none' })
					return;
				}
				if (diff[0].key) {
					uni.showToast({ title: '该商品有多种规格，请前往详情页选择', icon: 'none' })
					setTimeout(() => {
						uni.navigateTo({ url: '/pages/mall/productDetails?id=' + item.id })
					}, 1000)
					return;
				}
				let params = {
					goods_id: item.id,
					num: 1,
					sku_id: diff[0].id
				}
				postRequest(mallCartAdd, params).then(r => {
					if (r.data.code == 0) {
						uni.showToast({ title: '已加入购物车', icon: 'none' })
						this.loadCartNum(); // 加入成功后立刻刷新首页购物车角标
					} else {
						uni.showToast({ title: r.data.msg, icon: 'none' })
					}
				})
			}).catch(() => {
				uni.hideLoading()
			})
		},
		// 格式化价格-整数部分
		formatPriceInt(price) {
			let str = String(price || '0');
			let idx = str.indexOf('.');
			return idx >= 0 ? str.substring(0, idx) + '.' : str;
		},
		// 格式化价格-小数部分
		formatPriceDec(price) {
			let str = String(price || '0');
			let idx = str.indexOf('.');
			return idx >= 0 ? str.substring(idx + 1) : '';
		},

		//切换轮播
		handleChange(e) {
			this.currentIndex = e.detail.current;
		},
		getbannerList() {
			let param = {
				type: 3,
			};
			getRequest(bannerList, param).then(({
				data: {
					code,
					data,
					msg
				}
			}) => {
				if (code == 0) {
					this.swiperList = data

				} else {
					uni.showToast({
						title: msg,
						icon: "none"
					});
				}
			});
		},
		//获取公告未读数量
		getUnread() {
			getRequest(articleUnread).then(res => {
				if (res.data.code == 0) {
					this.no_read_num = res.data.data.un_read_num;
				} else {
					uni.showToast({
						title: res.data.msg,
						icon: "none"
					});
				}
			})
		},
		//购物车商品数量（右上角角标）：与购物车页同接口，数量按件数求和
		loadCartNum() {
			if (!uni.getStorageSync("token")) {
				this.carNum = 0;
				return;
			}
			getRequest(mallCart).then(res => {
				if (res.data.code === 0) {
					const arr = res.data.data || [];
					let n = 0;
					arr.forEach(item => {
						n += parseInt(item.num) || 0;
					});
					this.carNum = n;
				}
			}).catch(() => { });
		},
		getarticleList() {
			let param = {
				page: 1,
				limit: 10,
				type_id: 9,
			};
			getRequest(articleList, param).then(({
				data: {
					code,
					data,
					msg
				}
			}) => {
				if (code == 0) {
					this.articleItem = data.list

				} else {
					uni.showToast({
						title: msg,
						icon: "none"
					});
				}
			});
		},
		//subTab点击
		subTabCli(e, good_type) {
			this.subIndex = e;
			this.siv2 = 'sub' + (e == 0 ? 0 : e - 1);
			this.good_type = good_type;
			if (this.mescroll) {
				this.mescroll.resetUpScroll();
			}
		},
		mescrollInit(mescroll) {
			this.mescroll = mescroll;
		},
		upCallback(page) {
			const param = {
				page: page.num,
				limit: page.size,
				type: this.good_type,
				sort: 'desc'
			};
			getRequest(mallGoodsList, param).then(({
				data: {
					code,
					data,
					msg
				}
			}) => {
				if (code === 0) {
					// 兼容两种返回结构：data 直接是数组，或 { list, total }
					let arr = Array.isArray(data) ? data : (data && data.list) || [];
					let total = (data && data.total != null) ? data.total : null;
					if (page.num === 1) this.choiceList = [];
					this.choiceList = this.choiceList.concat(arr);
					setTimeout(() => {
						this.$nextTick(() => {
							// 优先用后端 total 判断是否还有下一页；否则按"本页是否装满"判断，
							// 这样滑到最后一页时 hasNext=false，mescroll 才会显示"到底啦～"
							let hasNext = total != null
								? page.num * page.size < total
								: arr.length >= page.size;
							this.mescroll.endSuccess(arr.length, hasNext);
						});
					}, 500);
				} else {
					setTimeout(() => {
						this.mescroll.endSuccess(0)
					}, 50)
					uni.showToast({
						title: msg,
						icon: "none"
					});
				}
			});
		},

		// 获取礼包商品（is_gift=1，取1个）
		getGiftPackage() {
			const param = {
				page: 1,
				limit: 20,
				gift: 1,
				sort: 'asc'
			};
			getRequest(mallGoodsList, param).then(({
				data: {
					code,
					data,
					msg
				}
			}) => {
				// 兼容两种返回结构：data 直接是数组，或 { list, total }（与 upCallback 保持一致）
				let arr = Array.isArray(data) ? data : (data && data.list) || [];
				this.giftPackage = code === 0 ? arr : [];
			});
		},

		// 获取精选爆款商品（dis_site=4）：请求20条，随机展示8条
		getHotList() {
			const param = {
				page: 1,
				limit: 20,
				dis_site: 4,
				sort: 'desc'
			};
			getRequest(mallGoodsList, param).then(({
				data: {
					code,
					data,
					msg
				}
			}) => {
				if (code === 0) {
					this.hotList = this.randomPick(data || [], 8);
				}
			});
		},

		// 获取新品上市商品（dis_site=2）：请求20条，随机展示8条
		getNewList() {
			const param = {
				page: 1,
				limit: 20,
				dis_site: 2,
				sort: 'desc'
			};
			getRequest(mallGoodsList, param).then(({
				data: {
					code,
					data,
					msg
				}
			}) => {
				if (code === 0) {
					this.newList = this.randomPick(data || [], 8);
				}
			});
		},

		// 会员动态数据（父级内联实现；取数与字段映射与 member-dynamic 组件保持一致）
		getMemberList() {
			getRequest(userLatest).then(({ data: { code, data } }) => {
				this.memberLoaded = true;
				if (code == 0 && data) {
					this.memberList = (data.list || []).slice(0, 10).map(item => ({
						name: item.nick_name || item.username || "",
						avatar: item.head_img || "",
						timeText: this.formatRegTime(item.create_time)
					}));
				}
			}).catch(() => {
				this.memberLoaded = true;
			});
		},

		// 注册时间格式化（与 member-dynamic 组件保持一致）：
		// <1小时 → X分钟前；1小时~1天 → X小时前；1~7天 → X天前；
		// 7天~1个月(30天) → X周前；1个月~1年 → X个月前；≥1年 → X年前
		formatRegTime(str) {
			if (!str) return "";
			let t = new Date(String(str).replace(/-/g, "/")).getTime();
			if (isNaN(t)) return "";
			let diff = Date.now() - t;
			if (diff < 0) diff = 0;
			const MIN = 60 * 1000;
			const HOUR = 60 * MIN;
			const DAY = 24 * HOUR;
			const WEEK = 7 * DAY;
			const MONTH = 30 * DAY;
			const YEAR = 365 * DAY;
			if (diff < MIN) return "刚刚注册";
			if (diff < HOUR) return Math.floor(diff / MIN) + "分钟前注册";
			if (diff < DAY) return Math.floor(diff / HOUR) + "小时前注册";
			if (diff < WEEK) return Math.floor(diff / DAY) + "天前注册";
			if (diff < MONTH) return Math.floor(diff / WEEK) + "周前注册";
			if (diff < YEAR) return Math.floor(diff / MONTH) + "个月前注册";
			return Math.floor(diff / YEAR) + "年前注册";
		},

		// 从数组中随机抽取n条（Fisher-Yates洗牌）
		randomPick(arr, n) {
			// 兼容守卫：接口把列表包在 data.list 里返回时（对象而非数组），取 .list 兜底，
			// 避免 "(t||[]).slice is not a function" 未捕获报错
			if (arr && !Array.isArray(arr) && Array.isArray(arr.list)) arr = arr.list;
			if (!Array.isArray(arr)) return [];
			if (arr.length <= n) return arr;
			let shuffled = arr.slice();
			for (let i = shuffled.length - 1; i > 0; i--) {
				let j = Math.floor(Math.random() * (i + 1));
				[shuffled[i], shuffled[j]] = [shuffled[j], shuffled[i]];
			}
			return shuffled.slice(0, n);
		},

		godetails(value) {
			uni.navigateTo({
				url: "/pages/mall/productDetails?id=" + value.id
			});
		},
		// tabbar点击当前页时回到顶部
		toTop() {
			// #ifdef H5
			let scrollDivs = document.querySelectorAll('.uni-scroll-view');
			if (scrollDivs && scrollDivs.length > 1) {
				scrollDivs[1].scrollTop = 0;
			}
			// #endif
			// #ifndef H5
			if (this.mescroll) {
				this.mescroll.scrollTo(0, 300);
			}
			// #endif
		},

		//金刚区跳转
		async goPath(url, login) {
			//login=1需要登录
			let token = uni.getStorageSync("token")
			if (!token && login == 1) {
				uni.navigateTo({
					url: "/pages/login/login"
				});
				return
			}

			uni.navigateTo({
				url: url
			});
		},

		//获取金刚区信息（顶级分类，前2个固定精选爆款/新品上市，最后1个固定全部分类）
		getkongolist() {
			getRequest(mallCategory, { pid: 0 }).then(({
				data: {
					code,
					data,
					msg
				}
			}) => {
				if (code == 0) {
					// 兼容两种返回结构：data 直接是数组，或 { list }（接口异常/包装时不再抛 slice 未捕获错误）
					let categories = Array.isArray(data) ? data : (data && data.list) || [];
					// 中间动态分类最多7个（保证总共最多10个=2行×5列）
					let dynamicList = categories.slice(0, 7).map(item => ({
						id: item.id,
						name: item.name,
						icon: item.image.url,
						type: 'category'
					}));
					this.menuList = [
						{ name: '精选爆款', icon: '/static/home/design/mr8oknb3-t6s8tze.png', type: 'hot' },
						{ name: '新品上市', icon: '/static/home/design/mr8oknb3-r7ftcvz.png', type: 'new' },
						...dynamicList,
						{ name: '全部分类', icon: '/static/home/design/mr8oknb3-ux958rx.png', type: 'all' }
					];
				} else {
					uni.showToast({
						title: msg,
						icon: "none"
					});
				}
			});
		},
		// 金刚区点击处理
		onMenuClick(item) {
			if (item.type === 'hot') {
				// 跳转到搜索结果页，显示精选爆款数据
				uni.navigateTo({ url: '/pages/mall/sort/sub?dis_site=4&title=精选爆款' });
			} else if (item.type === 'new') {
				// 跳转到搜索结果页，显示新品上市数据
				uni.navigateTo({ url: '/pages/mall/sort/sub?dis_site=2&title=新品上市' });
			} else if (item.type === 'all') {
				// 跳转到分类页，默认第一个分类（分类页已退出 tabBar，改为普通页面跳转）
				uni.navigateTo({ url: '/pages/mall/sort/index' });
			} else {
				// 跳转到分类页，通过storage传递category_id
				uni.setStorageSync('sort_category_id', item.id);
				uni.navigateTo({ url: '/pages/mall/sort/index' });
			}
		},
		// 滚动到指定区块
		scrollToSection(selector) {
			uni.createSelectorQuery().in(this).select(selector).boundingClientRect(rect => {
				if (!rect) return;
				// #ifdef H5
				let scrollDivs = document.querySelectorAll('.uni-scroll-view');
				if (scrollDivs && scrollDivs.length > 1) {
					scrollDivs[1].scrollTop += rect.top - 100;
				}
				// #endif
				// #ifndef H5
				if (this.mescroll) {
					this.mescroll.scrollTo(rect.top - 100, 300);
				}
				// #endif
			}).exec();
		},
		goView(value) {
			uni.navigateTo({
				url: '/pages/message/details?type_id=' + value.id
			})
		},
		back() {
			uni.navigateBack();
		},
		getHtml(str) {
			let s = "";
			if (str.length == 0) return "";
			s = str.replace(/&amp;/g, "&");
			s = s.replace(/&lt;/g, "<");
			s = s.replace(/&lt;/g, "<");
			s = s.replace(/&lt;/g, "<");
			s = s.replace(/&gt;/g, ">");
			s = s.replace(/&nbsp;/g, "<span style='width: 0.4em;height: 1px;display: inline-block;'></span>");
			s = s.replace(/nbsp;/g, "nbsp;");
			s = s.replace(/&#39;/g, "'");
			s = s.replace(/&quot;/g, '"');
			s = s.replace(/<br>/g, "\n");
			s = s.replace(/font/g, "p");
			s = s.replace(/section/g, "p");
			s = s.replace(/o:p/g, "span");
			s = s.replace(/figure/g, "div");
			s = s.replace(/<img/g, '<img style="display:block;width:100%;height:auto;"');
			s = s.replace(/"Helvetica Neue"/g, "'Helvetica Neue'");
			s = s.replace(/"PingFang SC"/g, "'PingFang SC'");
			s = s.replace(/"Hiragino Sans GB"/g, "'Hiragino Sans GB'");
			s = s.replace(/"Microsoft YaHei UI"/g, "'Microsoft YaHei UI'");
			s = s.replace(/"Microsoft YaHei"/g, "'Microsoft YaHei'");
			return s;
		},
		close(e, type) {
			if (type == 1) {
				if (this.newsLis.length - 1 > this.newsId) {
					this.newsId += 1;
				} else {
					this.$refs.notice.close();
				}
			}
			const parma = {
				id: e.article_id
			};
			postRequest(artNoticeYd, parma).then(({
				data: {
					code,
					msg
				}
			}) => {
				if (code == 0) {
					if (type == 0) {
						this.$refs.notice.close();
						uni.setStorageSync("newsStatus", "show");
						this.gethomepage();
					}
				} else {
					uni.showToast({
						title: msg,
						icon: "none"
					});
				}
			});
		},
	}
};
</script>

<style lang="less">
@import "./home.less";

page {
	background-image: none;
}

.popBox {
	width: 80vw;
	height: 70vh;
	margin-top: -80rpx;

	.img {
		height: 220rpx;
		background-image: url(/static/img/news_bg1.png);
		background-repeat: no-repeat;
		background-size: 100% 100%;
	}

	.body {
		height: 20%;
		flex: 1;
		padding: 30rpx 20rpx;
		background-color: #fff;
		border-bottom-left-radius: 18rpx;
		border-bottom-right-radius: 18rpx;

		.part {
			height: 20%;
			flex: 1;

			.tit {
				text-align: center;
				font-size: 40rpx;
				font-weight: 700;
			}
		}

		.minbox {
			display: flex;
			justify-content: space-between;
			align-items: center;

			.btn {
				width: 40%;
				margin: 20rpx auto 0;
				padding: 10rpx 0;
				border-radius: 40rpx;
				text-align: center;
			}
		}
	}
}
</style>
