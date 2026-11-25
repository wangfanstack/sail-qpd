<template>
	<view class="sort-page flex-column">
		<!-- 头部：搜索 + 1级分类 -->
		<view class="header" :style="{ paddingTop: statusBarHeight + 'px' }">
			<view class="search-row">
				<!-- 返回按钮（本页已从 tabBar 改为二级页面）：置于搜索框外、头部背景上 -->
				<view class="back-btn" @click="goBack">
					<view class="back-arrow"></view>
				</view>
				<view class="search-box flex-row ag-ct" @click="jumpPath('./search?isMall=1')">
					<view class="s-icon cover-img" style="background-image: url(/static/home/searchb.png);"></view>
					<view class="s-words lh-1">请输入关键词</view>
					<view class="search-btn">搜索</view>
				</view>
			</view>
			<view class="top-cate-wrap flex-row ag-ct" v-if="topList.length > 0">
				<scroll-view scroll-x class="top-cate" :show-scrollbar="false">
					<view class="top-item" v-for="(item, i) in topList" :key="i" :class="{ active: i === topIndex }"
						@click="tapTop(item, i)">
						<image class="top-icon" :src="item.image.url" mode="aspectFit"></image>
						<view class="top-name-wrap" :class="{ active: i === topIndex }">
							<text class="top-name">{{ item.name }}</text>
						</view>
					</view>
				</scroll-view>
				<!-- 全部按钮固定在右侧（弹窗占位，后续补充） -->
				<view class="all-btn flex-column ag-ct" @click="showAllCategory">
					<text class="all-text">全</text>
					<text class="all-text">部</text>
					<image class="all-icon" src="/static/home/design/sort-all-icon.svg" mode="aspectFit"></image>
				</view>
			</view>
		</view>
		<!-- 主体区域 -->
		<view class="sort-body flex-row flex-1">
			<!-- 左侧2级分类 -->
			<scroll-view scroll-y class="left-list">
				<view class="left-item" v-for="(item, i) in leftList" :key="i" :class="{ active: i === leftIndex }"
					@click="tapLeft(item, i)">
					<view class="bar" v-if="i === leftIndex"></view>
					<text class="left-name">{{ item.name }}</text>
				</view>
			</scroll-view>
			<!-- 右侧区域 -->
			<view class="right-area flex-column flex-1">
				<!-- 3级分类 -->
				<scroll-view scroll-x class="three-cate" v-if="threeList.length > 0" :show-scrollbar="false">
					<view class="three-item" v-for="(item, i) in threeList" :key="i"
						:class="{ active: i === threeIndex }" @click="tapThree(item, i)">
						{{ item.name }}
					</view>
				</scroll-view>
				<!-- 排序栏 -->
				<view class="sort-bar flex-row ag-ct">
					<view class="sort-item flex-row ag-ct" :class="{ active: !sortType }" @click="setSort('')">
						<text>综合</text>
					</view>
					<view class="sort-item flex-row ag-ct" :class="{ active: sortType === 'sale' }"
						@click="setSort('sale')">
						<text>销量</text>
						<view class="arrow" :class="{ up: sortType === 'sale' && sortAsc }"></view>
					</view>
					<view class="sort-item flex-row ag-ct" :class="{ active: sortType === 'price' }"
						@click="setSort('price')">
						<text>价格</text>
						<view class="arrow" :class="{ up: sortType === 'price' && sortAsc }"></view>
					</view>
					<view class="sort-item flex-row ag-ct" :class="{ active: sortType === 'pv' }"
						@click="setSort('pv')">
						<text>PV</text>
						<view class="arrow" :class="{ up: sortType === 'pv' && sortAsc }"></view>
					</view>
				</view>
				<!-- 商品列表 -->
				<mescroll-uni ref="mescrollRef" @init="mescrollInit" @up="upCallback" :down="downOption" :up="upOption"
					:fixed="false" :bottombar="false" class="goods-scroll">
					<view class="goods-item" v-for="(item, i) in goodsList" :key="i" @click="goDetail(item)">
						<image class="goods-img" :src="$goodsImgMt(item.image)" mode="aspectFill"></image>
						<view class="goods-info flex-column sp-bw">
							<view class="goods-name">{{ item.name }}</view>
							<view class="tags-row flex-row ag-ct">
								<view class="pv-tag" v-if="parseFloat(item.pv) > 0">PV {{ item.pv }}</view>
								<view class="sold-tag" v-if="item.sale > 0">已售：{{ item.sale }}</view>
							</view>
							<view class="price-row flex-row ag-ct sp-bw">
								<view class="price-box flex-row ag-ct">
									<view class="price flex-row ag-ct">
										<text class="symbol">￥</text>
										<text class="integer">{{ formatPriceInt(item.price) }}</text>
										<text class="decimal">{{ formatPriceDec(item.price) }}</text>
									</view>
									<text class="original-price"
										v-if="parseFloat(item.market_price) > parseFloat(item.price)">￥{{
											item.market_price }}</text>
								</view>
								<view class="cart-icon ag-ct jt-ct" @click.stop="addCart(item)">
									<image src="/static/home/design/mr8okn9c-nrt3j53.svg" mode="aspectFit"></image>
								</view>
							</view>
						</view>
					</view>
				</mescroll-uni>
			</view>
		</view>
		<!-- 全部分类弹窗 -->
		<transition name="cate-fade">
			<view class="cate-mask" v-if="showCatePopup" @click="showCatePopup = false"></view>
		</transition>
		<transition name="cate-slide">
			<view class="cate-popup" v-if="showCatePopup" :style="{ paddingTop: statusBarHeight + 'px' }">
				<view class="cate-popup-title">全部分类</view>
				<scroll-view scroll-y class="cate-scroll">
					<view class="cate-grid">
						<view class="cate-grid-item" v-for="(item, i) in topList" :key="i"
							:class="{ active: i === topIndex }" @click="onSelectTopCate(item, i)">
							<image class="cate-grid-icon" :src="item.image.url" mode="aspectFit"></image>
							<text class="cate-grid-name">{{ item.name }}</text>
						</view>
					</view>
				</scroll-view>
				<view class="cate-footer" @click="showCatePopup = false">
					<text class="cate-footer-text">收起</text>
					<view class="cate-footer-arrow"></view>
				</view>
			</view>
		</transition>
	</view>
</template>

<script>
import {
	mallCategory,
	mallGoodsList,
	mallGoodsInfo,
	mallCartAdd
} from "../../../api"
import {
	postRequest,
	getRequest
} from "../../../utils/net";
import mallController from "../../../controller/mallController";
export default {
	data() {
		return {
			statusBarHeight: uni.getSystemInfoSync().statusBarHeight,
			topList: [],      // 1级分类
			topIndex: 0,      // 当前1级分类下标
			leftList: [],     // 2级分类（含精选爆款、新品上市）
			leftIndex: 0,     // 当前2级分类下标
			threeList: [],    // 3级分类
			threeIndex: 0,    // 当前3级分类下标
			goodsList: [],    // 商品列表
			sortType: '',     // 排序字段: sale/price/pv
			sortAsc: false,   // 升序/降序
			mescroll: null,   // mescroll实例
			downOption: { use: false }, // 不启用下拉刷新
			upOption: {
				auto: false, // 不自动加载（分类加载完成后手动触发）
				page: { num: 0, size: 20 },
				noMoreSize: 5,
				empty: { use: true, tip: '暂无数据~' },
				textNoMore: '到底啦～',
				textLoading: '加载中...'
			},
			pendingCategoryId: null,
			cartNum: 0,
			showCatePopup: false, // 全部分类弹窗
			catePopupTop: 0, // 弹窗距顶部距离
		}
	},
	onShow() {
		let categoryId = uni.getStorageSync('sort_category_id');
		if (categoryId) {
			uni.removeStorageSync('sort_category_id');
			this.pendingCategoryId = categoryId;
		}
		this.getTopSort();
		if (uni.getStorageSync("token")) {
			this.getCartNum();
		}
	},
	methods: {
		jumpPath(url) {
			uni.navigateTo({ url })
		},
		// 返回上一页：本页已从 tabBar 改为二级页面（由 navigateTo 进入）；
		// 若栈中没有上一页（如直接进入），兜底回首页
		goBack() {
			const pages = getCurrentPages();
			if (pages.length > 1) {
				uni.navigateBack();
			} else {
				uni.switchTab({ url: '/pages/home/home' });
			}
		},
		async getCartNum() {
			const num = await mallController.getCartNum()
			if (num) this.cartNum = num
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
		// 获取1级分类
		getTopSort() {
			getRequest(mallCategory, { pid: 0 }).then(res => {
				if (res.data.code == 0) {
					this.topList = res.data.data || [];
					if (this.pendingCategoryId) {
						let idx = this.topList.findIndex(item => item.id == this.pendingCategoryId);
						if (idx >= 0) this.topIndex = idx;
						this.pendingCategoryId = null;
					}
					if (this.topList.length > 0) {
						this.getSubSort(this.topList[this.topIndex].id);
					}
				}
			})
		},
		// 点击1级分类
		tapTop(item, i) {
			if (this.topIndex === i) return;
			this.topIndex = i;
			this.getSubSort(item.id);
		},
		// 获取2级分类（含精选爆款、新品上市）
		getSubSort(pid) {
			getRequest(mallCategory, { pid }).then(res => {
				if (res.data.code == 0) {
					let categories = res.data.data || [];
					let cid = this.topList[this.topIndex] ? this.topList[this.topIndex].id : '';
					// 并行检查热销和新品是否有商品
					Promise.all([
						getRequest(mallGoodsList, { page: 1, limit: 1, dis_site: 4, category_id: cid }),
						getRequest(mallGoodsList, { page: 1, limit: 1, dis_site: 2, category_id: cid })
					]).then(([hotRes, newRes]) => {
						let hasHot = hotRes.data.code == 0 && (hotRes.data.data || []).length > 0;
						let hasNew = newRes.data.code == 0 && (newRes.data.data || []).length > 0;
						let list = [];
						if (hasHot) list.push({ id: pid, name: '精选爆款', type: 'hot' });
						if (hasNew) list.push({ id: pid, name: '新品上市', type: 'new' });
						list.push(...categories.map(c => ({ ...c, type: 'category' })));
						this.leftList = list;
						// 重置状态，避免tapLeft防重复拦截
						this.goodsList = [];
						this.leftIndex = -1;
						this.tapLeft(this.leftList[0], 0);
					});
				}
			})
		},
		// 点击2级分类
		tapLeft(item, i) {
			if (this.leftIndex === i && this.goodsList.length > 0) return;
			this.leftIndex = i;
			this.threeIndex = 0;
			this.sortType = '';
			if (item.type === 'category') {
				// 使用同步返回的3级分类数据（2级分类接口已包含list）
				let list = item.list || [];
				this.threeList = [
					{ id: 'all', name: '全部', pid: item.id },
					...list
				];
				this.threeIndex = 0;
			} else {
				this.threeList = [];
			}
			if (this.mescroll) this.mescroll.resetUpScroll();
		},
		// 点击3级分类
		tapThree(item, i) {
			if (this.threeIndex === i) return;
			this.threeIndex = i;
			if (this.mescroll) this.mescroll.resetUpScroll();
		},
		// 排序切换
		setSort(type) {
			if (!type) {
				// 综合：默认排序，无升降序
				this.sortType = '';
				this.sortAsc = false;
			} else if (this.sortType === type) {
				this.sortAsc = !this.sortAsc;
			} else {
				this.sortType = type;
				this.sortAsc = false;
			}
			if (this.mescroll) this.mescroll.resetUpScroll();
		},
		// 获取当前分类ID
		getCurrentCid() {
			let item = this.leftList[this.leftIndex];
			if (!item) return '';
			// 3级分类优先
			if (item.type === 'category' && this.threeList.length > 0) {
				let three = this.threeList[this.threeIndex];
				// 选中"全部"时，使用2级分类ID查询
				if (three && three.id === 'all') {
					return item.id;
				}
				return three ? three.id : item.id;
			}
			return item.id;
		},
		// 显示全部分类弹窗
		showAllCategory() {
			uni.createSelectorQuery().in(this)
				.select('.header')
				.boundingClientRect(rect => {
					if (rect) this.catePopupTop = rect.bottom;
					this.showCatePopup = true;
				})
				.exec();
		},
		// 弹窗选择1级分类
		onSelectTopCate(item, i) {
			this.showCatePopup = false;
			this.tapTop(item, i);
		},
		// mescroll初始化
		mescrollInit(mescroll) {
			this.mescroll = mescroll;
		},
		// 上拉加载回调（mescroll分页）
		upCallback(page) {
			let item = this.leftList[this.leftIndex];
			let params = {
				page: page.num,
				limit: page.size,
				type: 0,
				category_id: this.getCurrentCid(),
			};
			if (this.sortType) {
				// sort_type: 1销量 2价格 4pv
				const sortTypeMap = { sale: 1, price: 2, pv: 4 };
				params.sort_type = sortTypeMap[this.sortType];
				params.sort = this.sortAsc ? 'asc' : 'desc';
			} else if (item && item.type === 'hot') {
				// 精选爆款：dis_site=4（热门），并附带当前分类category_id
				params.dis_site = 4;
			} else if (item && item.type === 'new') {
				// 新品上市：dis_site=2（上新），并附带当前分类category_id
				params.dis_site = 2;
			}
			getRequest(mallGoodsList, params).then(res => {
				if (res.data.code == 0) {
					let arr = res.data.data || [];
					if (page.num === 1) this.goodsList = [];
					this.goodsList = this.goodsList.concat(arr);
					this.mescroll.endSuccess(arr.length, arr.length >= page.size);
				} else {
					this.mescroll.endErr();
				}
			}).catch(() => {
				this.mescroll.endErr();
			})
		},
		// 跳转商品详情
		goDetail(item) {
			uni.navigateTo({ url: '/pages/mall/productDetails?id=' + item.id })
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
			// 先获取商品规格信息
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
				// 多规格商品跳转详情页选择规格
				if (diff[0].key) {
					uni.showToast({ title: '该商品有多种规格，请前往详情页选择', icon: 'none' })
					setTimeout(() => {
						uni.navigateTo({ url: '/pages/mall/productDetails?id=' + item.id })
					}, 1000)
					return;
				}
				// 单规格直接加车
				let params = {
					goods_id: item.id,
					num: 1,
					sku_id: diff[0].id
				}
				postRequest(mallCartAdd, params).then(r => {
					if (r.data.code == 0) {
						uni.showToast({ title: '已加入购物车', icon: 'none' })
						this.getCartNum();
					} else {
						uni.showToast({ title: r.data.msg, icon: 'none' })
					}
				})
			}).catch(() => {
				uni.hideLoading()
			})
		},
	}
}
</script>

<style lang="less">
page {
	background: #f5f5f5;
	overflow-x: hidden;
}

.sort-page {
	height: 100%;
	overflow-x: hidden;

	// 头部：搜索 + 1级分类
	.header {
		// 使用设计图头部背景图片
		background-image: url(/static/home/design/sort-header-bg.png);
		background-size: 100% 100%;
		background-repeat: no-repeat;
		background-position: center top;

		// 搜索行：返回按钮（框外）+ 搜索框
		.search-row {
			margin: 20rpx 24rpx 0;
			display: flex;
			align-items: center;
			justify-content: flex-start;

			// 返回按钮（二级页面）：在搜索框外、浅绿头部背景上，用深色箭头（与该区 .top-name 的 #454545 一致）
			.back-btn {
				width: 56rpx;
				height: 56rpx;
				flex-shrink: 0;
				display: flex;
				align-items: center;
				justify-content: center;
				margin-right: 12rpx;

				.back-arrow {
					width: 20rpx;
					height: 20rpx;
					border-left: 4rpx solid #666;
					border-bottom: 4rpx solid #666;
					transform: rotate(45deg);
					margin-left: 4rpx;
				}
			}

			// 搜索栏 (设计: 412×44px, 圆角8px, 白底, padding 11px 28px 11px 16px, top 20px)
			.search-box {
				flex: 1;
				min-width: 0;
				height: 75rpx;
				border-radius: 14rpx;
				background: #ffffff;
				padding: 0 48rpx 0 27rpx;
				display: flex;
				align-items: center;

				.s-icon {
					width: 20rpx;
					height: 20rpx;
					margin-right: 12rpx;
					opacity: 0.6;
				}

				.s-words {
					color: #999999;
					font-size: 24rpx;
					flex: 1;
				}

				.search-btn {
					color: #000000;
					font-size: 24rpx;
				}
			}
		}

		// 1级分类区域 (设计: 图标51×51px, 圆角10px, 文字14px, 间距10px)
		.top-cate-wrap {
			position: relative;
			display: flex;
			align-items: flex-start;

			.top-cate {
				flex: 1;
				min-width: 0;
				white-space: nowrap;
				padding: 24rpx 92rpx 17rpx 24rpx;

				.top-item {
					display: inline-flex;
					flex-direction: column;
					align-items: center;
					margin-right: 30rpx;
					vertical-align: top;

					.top-icon {
						width: 87rpx;
						height: 87rpx;
						border-radius: 17rpx;
						border: 2rpx solid transparent;
					}

					.top-name-wrap {
						margin-top: 17rpx;
						padding: 0 12rpx;
						border-radius: 10rpx;

						.top-name {
							font-size: 24rpx;
							line-height: 29rpx;
							color: #454545;
						}

						// 选中态：橙色胶囊背景 (设计: bg #ff5500, 文字白色, 圆角6px)
						&.active {
							background: #ff5500;

							.top-name {
								color: #ffffff !important;
							}
						}
					}

					// 选中态：图标加橙色边框+阴影 (设计: border 1px solid #ff5500, drop-shadow)
					&.active .top-icon {
						border: 2rpx solid #ff5500;
						box-shadow: 5rpx 5rpx 7rpx rgba(255, 85, 0, 0.35);
					}
				}
			}

			// "全部"按钮绝对定位覆盖整个1级分类区域高度，靠右 (设计: bg #c6e7cc, 无阴影)
			.all-btn {
				position: absolute;
				right: 0;
				top: 0;
				bottom: 0;
				width: 68rpx;
				padding: 0;
				background: #c6e7cc;
				align-items: center;
				justify-content: center;
				z-index: 2;

				.all-text {
					font-size: 24rpx;
					font-weight: 600;
					color: #000000;
					line-height: 29rpx;
				}

				.all-icon {
					width: 19rpx;
					height: 17rpx;
					margin-top: 7rpx;
				}
			}
		}
	}

	// 主体区域
	.sort-body {
		overflow: hidden;
		background: #ffffff;

		// 左侧2级分类 (设计: 宽104px, bg #f6f6f6, 行高58px)
		.left-list {
			width: 177rpx;
			height: 100%;
			background: #f6f6f6;

			.left-item {
				position: relative;
				height: 99rpx;
				display: flex;
				align-items: center;
				justify-content: center;

				// 选中态橙色竖条 (设计: 6×26px, 圆角17px, bg #ff5500)
				.bar {
					position: absolute;
					left: 6rpx;
					top: 50%;
					transform: translateY(-50%);
					width: 10rpx;
					height: 44rpx;
					border-radius: 29rpx;
					background: #ff5500;
				}

				.left-name {
					font-size: 24rpx;
					color: #454545;
				}

				// 选中态：白底 + 橙色文字
				&.active {
					background: #ffffff;

					.left-name {
						color: #ff5500;
						font-weight: 600;
					}
				}
			}
		}

		// 右侧区域
		.right-area {
			background: #ffffff;
			overflow: hidden;
			margin-top: 24rpx;

			// 3级分类 (设计: 高51px, item 68×27px, 圆角4px, 选中bg #ffefe7, 未选bg #f0f0f0)
			.three-cate {
				white-space: nowrap;
				padding: 0 24rpx;
				height: 56rpx;
				display: flex;
				align-items: center;

				.three-item {
					display: inline-flex;
					align-items: center;
					justify-content: center;
					margin-right: 10rpx;
					min-width: 116rpx;
					height: 46rpx;
					padding: 0 10rpx;
					font-size: 24rpx;
					color: #454545;
					background: #f0f0f0;
					border-radius: 7rpx;

					&.active {
						color: #ff5500;
						font-weight: 600;
						background: #ffefe7;
					}
				}
			}

			// 排序栏 (设计: margin-top 9px, 字号16px, color #454545, 箭头11×11px, 靠右对齐, padding-right 9px)
			.sort-bar {
				margin-top: 20rpx;
				padding: 0 24rpx 0 0;
				justify-content: flex-end;

				.sort-item {
					font-size: 27rpx;
					color: #999999;

					&+.sort-item {
						margin-left: 30rpx;
					}

					// CSS绘制箭头 (设计: 11×11px, margin-left 5px/3px)
					.arrow {
						width: 0;
						height: 0;
						margin-left: 7rpx;
						border-left: 6rpx solid transparent;
						border-right: 6rpx solid transparent;
						border-top: 9rpx solid #999999;

						// 升序时箭头翻转向上
						&.up {
							border-top: none;
							border-bottom: 9rpx solid #ff5500;
						}
					}

					&.active {
						color: #ff5500;

						.arrow {
							border-top-color: #ff5500;
						}
					}
				}
			}

			// 商品列表 (设计: margin-top 17px from sort bar)
			.goods-scroll {
				flex: 1;
				min-height: 0;
				overflow: hidden;
				padding-top: 24rpx;

				// mescroll内容区允许超出滚动
				:deep(.mescroll-uni-content) {
					height: auto;
					min-height: 100%;
					box-sizing: border-box;
					// 本页已改为二级页面（无底部 tabBar），不再需要 120rpx 占位，
					// 仅保留少量留白 + 底部安全区，避免“到底啦”紧贴屏幕边缘
					padding-bottom: 24rpx;
					padding-bottom: calc(24rpx + constant(safe-area-inset-bottom));
					padding-bottom: calc(24rpx + env(safe-area-inset-bottom));
				}

				// 商品项 (设计: 图片98×98px, 圆角16px, 间距16px, 分割线margin-top 11px)
				.goods-item {
					display: flex;
					padding: 0 24rpx 19rpx;
					margin-top: 27rpx;
					border-bottom: 2rpx solid #f2f2f2;

					&:first-child {
						margin-top: 0;
					}

					.goods-img {
						width: 167rpx;
						height: 167rpx;
						border-radius: 27rpx;
						flex-shrink: 0;
					}

					.goods-info {
						flex: 1;
						margin-left: 29rpx;
						display: flex;
						flex-direction: column;

						// 商品名称 (设计: 16px, color #333, 行高20px)
						.goods-name {
							font-size: 27rpx;
							color: #333333;
							line-height: 40rpx;
							word-break: break-all;
						}

						// 标签行
						.tags-row {
							margin-top: 12rpx;

							// PV标签 (设计: 76×22px, border 1px #f9a51d, 圆角4px, 文字12px)
							.pv-tag {
								border: 2rpx solid #f9a51d;
								border-radius: 7rpx;
								color: #f9a51d;
								font-size: 20rpx;
								font-weight: 500;
								padding: 2rpx 9rpx;
								margin-right: 12rpx;
								line-height: 31rpx;
							}

							// 已售标签 (设计: 69×22px, 同PV样式)
							.sold-tag {
								border: 2rpx solid #f9a51d;
								border-radius: 7rpx;
								color: #f9a51d;
								font-size: 20rpx;
								font-weight: 500;
								padding: 2rpx 9rpx;
								line-height: 31rpx;
							}
						}

						// 价格行
						.price-row {
							margin-top: 12rpx;
							display: flex;
							align-items: center;
							justify-content: space-between;

							.price-box {
								flex: 1;
								display: flex;
								align-items: flex-end;
								line-height: 1;

								// 当前价格 (设计: ￥12px, 整数20px, color #ff5500, weight 700)
								.price {
									color: #ff5500;
									display: flex;
									align-items: flex-end;
									line-height: 1;

									.symbol {
										font-size: 20rpx;
										font-weight: 700;
									}

									.integer {
										font-size: 34rpx;
										font-weight: 700;
									}

									.decimal {
										font-size: 20rpx;
										font-weight: 700;
									}
								}

								// 市场价 (设计: 12px, color #999, 划线)
								.original-price {
									font-size: 20rpx;
									color: #999999;
									text-decoration: line-through;
									margin-left: 12rpx;
									line-height: 1;
								}
							}

							// 购物车图标 (设计: 圆形, bg #ff5500, padding 7px 5px 5px, 图标17×16px)
							.cart-icon {
								width: 40rpx;
								height: 40rpx;
								border-radius: 50%;
								background: #ff5500;
								display: flex;
								align-items: center;
								justify-content: center;
								flex-shrink: 0;
								padding: 9rpx 7rpx 7rpx;

								image {
									width: 22rpx;
									height: 20rpx;
								}
							}
						}
					}
				}
			}
		}
	}

	// 全部分类弹窗
	.cate-mask {
		position: fixed;
		top: 0;
		left: 0;
		right: 0;
		bottom: 0;
		background: rgba(0, 0, 0, 0.5);
		z-index: 1000;
	}

	// 遮罩淡入淡出
	.cate-fade-enter-active,
	.cate-fade-leave-active {
		transition: opacity 0.3s;
	}

	.cate-fade-enter,
	.cate-fade-leave-to {
		opacity: 0;
	}

	// 弹窗滑入滑出
	.cate-slide-enter-active,
	.cate-slide-leave-active {
		transition: transform 0.3s ease;
	}

	.cate-slide-enter,
	.cate-slide-leave-to {
		transform: translateY(-100%);
	}

	.cate-popup {
		position: fixed;
		top: 0;
		left: 0;
		right: 0;
		background: #ffffff;
		z-index: 1001;
		max-height: 70vh;
		border-radius: 0 0 24rpx 24rpx;
		display: flex;
		flex-direction: column;
		overflow: hidden;

		.cate-popup-title {
			font-size: 30rpx;
			font-weight: 700;
			color: #333;
			text-align: left;
			padding: 40rpx 24rpx 20rpx;
		}

		.cate-scroll {
			flex: 1;
			overflow: hidden;
			padding: 30rpx 0 20rpx;

			.cate-grid {
				display: flex;
				flex-wrap: wrap;
				padding: 0 20rpx;
				padding-bottom: 10rpx;

				.cate-grid-item {
					width: calc(20% - 16rpx);
					margin-right: 20rpx;
					display: flex;
					flex-direction: column;
					align-items: center;
					margin-bottom: 30rpx;

					&:nth-child(5n) {
						margin-right: 0;
					}

					.cate-grid-icon {
						width: 87rpx;
						height: 87rpx;
						border-radius: 17rpx;
						border: 2rpx solid transparent;
					}

					.cate-grid-name {
						margin-top: 12rpx;
						font-size: 24rpx;
						line-height: 29rpx;
						color: #454545;
						padding: 8rpx 16rpx;
						border-radius: 10rpx;
					}

					// 选中态
					&.active {
						.cate-grid-icon {
							border: 2rpx solid #ff5500;
							box-shadow: 5rpx 5rpx 7rpx rgba(255, 85, 0, 0.35);
						}

						.cate-grid-name {
							background: #ff5500;
							color: #ffffff;
						}
					}
				}
			}
		}

		.cate-footer {
			display: flex;
			align-items: center;
			justify-content: center;
			padding: 20rpx 0;
			border-top: 2rpx solid #f2f2f2;

			.cate-footer-text {
				font-size: 24rpx;
				color: #999;
				margin-right: 10rpx;
			}

			// 向上箭头(CSS三角形)
			.cate-footer-arrow {
				width: 0;
				height: 0;
				border-left: 10rpx solid transparent;
				border-right: 10rpx solid transparent;
				border-bottom: 12rpx solid #999;
			}
		}
	}
}
</style>
