<template>
	<view class="help-page">
		<!-- 顶部导航栏（统一 nav） -->
		<nav-bar title="帮助中心" title-color="#000" background="#fff" @click-left="back" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>

		<!-- 顶部 banner 图片 -->
		<image class="banner" src="/static/my/help/11.png" mode="widthFix" />

		<!-- 搜索框 + 内容卡片整体搭在 banner 上，卡片延伸到页面底部 -->
		<view class="float-wrap">
			<!-- 搜索框（白色卡片外） -->
			<view class="search-box">
				<image class="search-icon" src="/static/my/help/10.svg" />
				<input
					class="search-input"
					v-model="keyword"
					placeholder="请输入关键词"
					placeholder-class="search-placeholder"
					confirm-type="search"
					@confirm="onSearch"
				/>
				<view class="search-btn" @click="onSearch">搜索</view>
			</view>

			<!-- 内容卡片（延伸到页面底部，列表在卡内滚动） -->
			<view class="content-card">
				<!-- 分类标签（资讯类型列表，pid=10） -->
				<view class="cate-head">
					<scroll-view class="cate-scroll" scroll-x="true" :show-scrollbar="false">
						<view class="cate-tabs">
							<view
								v-for="(cate, ci) in categories"
								:key="ci"
								class="cate-tab-wrap"
							>
								<text
									class="cate-tab"
									:class="{ active: cate.id === activeTypeId }"
									@click="onCateClick(cate)"
								>{{ cate.name }}</text>
								<text v-if="cate.id === -1" class="cate-close" @click.stop="closeSearch">×</text>
							</view>
						</view>
					</scroll-view>
				</view>

				<!-- 文章列表（卡内滚动，分页） -->
				<scroll-view class="article-scroll" scroll-y="true" @scrolltolower="loadMore">
					<view class="article-list">
						<view
							class="article-item"
							v-for="(item, idx) in articles"
							:key="item.id"
							@click="onArticleClick(item)"
						>
							<view class="article-info">
								<text class="article-title">{{ item.title }}</text>
								<text class="article-about" v-if="item.about">{{ item.about }}</text>
								<text class="article-time">{{ item.create_time }}</text>
							</view>
							<image
								v-if="item.title_img && (item.title_img.url || item.title_img.path)"
								class="article-img"
								mode="aspectFill"
								:src="item.title_img.url || item.title_img.path"
							/>
							<view class="article-divider" v-if="idx < articles.length - 1"></view>
						</view>
					</view>

					<!-- 空数据（显示在卡片内） -->
					<view class="empty" v-if="!initialLoading && !articles.length">
						<image class="empty-icon" src="/static/image/nodata.png" mode="widthFix" />
						<text class="empty-tip">暂无数据~</text>
					</view>
					<!-- 加载状态 -->
					<view class="list-tip" v-if="initialLoading && !articles.length">加载中...</view>
					<view class="list-tip" v-if="!initialLoading && articles.length">
						<text v-if="loading">加载中...</text>
						<text v-else-if="noMore">没有更多了</text>
					</view>
				</scroll-view>
			</view>
		</view>
	</view>
</template>

<script>import { getRequest } from '@/utils/net'


	import {
		articleType,
		articleList
	} from "../../api/";

	export default {
		data() {
			return {
				categories: [],
				activeTypeId: 0,
				articles: [],
				page: 1,
				limit: 10,
				loading: false,
				noMore: false,
				initialLoading: true,
				keyword: '', // 搜索框输入
				searchKeyword: '', // 当前生效的搜索关键词
				lastCateId: 0 // 进入搜索前选中的分类，关闭搜索结果时恢复
			}
		},
		onLoad() {
			this.loadCategories();
		},
		methods: {
			back() {
				uni.navigateBack({
					delta: 1
				});
			},
			// 资讯类型列表（pid=10）
			loadCategories() {
				getRequest(articleType, {
					pid: 10,
					lang: "zh-cn"
				}).then(res => {
					if (res.data.code == 0) {
						let data = res.data.data || [];
						// 兼容 data 为数组或 {list:[]} 两种结构
						let list = Array.isArray(data) ? data : (data.list || []);
						const dbCates = list.map(item => ({
							id: item.id,
							name: item.type_name || item.name || item.title || ""
						}));
						// 第一个分类固定为"热门"，其余从数据库获取
						this.categories = [{
							id: 0,
							name: "热门"
						}].concat(dbCates);
						// 默认选中"热门"
						this.activeTypeId = 0;
						// 加载默认分类文章
						this.resetList();
					} else {
						uni.showToast({
							title: res.data.msg || "获取分类失败",
							icon: "none"
						});
						this.initialLoading = false;
					}
				}).catch(() => {
					this.initialLoading = false;
				});
			},
			// 点击分类
			onCateClick(cate) {
				if (this.activeTypeId === cate.id) return;
				this.activeTypeId = cate.id;
				if (cate.id !== -1) {
					this.lastCateId = cate.id;
				}
				this.resetList();
			},
			// 搜索
			onSearch() {
				const kw = (this.keyword || '').trim();
				if (!kw) {
					uni.showToast({
						title: "请输入搜索内容",
						icon: "none"
					});
					return;
				}
				this.searchKeyword = kw;
				this.lastCateId = this.activeTypeId;
				// 若搜索结果分类不存在则添加到最前面
				if (!this.categories.some(c => c.id === -1)) {
					this.categories.unshift({
						id: -1,
						name: "搜索结果"
					});
				}
				this.activeTypeId = -1;
				this.resetList();
			},
			// 关闭搜索结果分类
			closeSearch() {
				// 移除搜索结果分类
				this.categories = this.categories.filter(c => c.id !== -1);
				this.keyword = "";
				this.searchKeyword = "";
				// 恢复进入搜索前的分类
				this.activeTypeId = this.lastCateId;
				this.resetList();
			},
			// 重置并加载第一页
			resetList() {
				this.articles = [];
				this.page = 1;
				this.noMore = false;
				this.initialLoading = true;
				this.loadMore();
			},
			// 加载下一页
			loadMore() {
				if (this.loading || this.noMore) return;
				this.loading = true;
				const params = {
					page: this.page,
					limit: this.limit,
					lang: "zh-cn"
				};
				// 热门（id=0）：查头条 is_first=1
				if (this.activeTypeId === 0) {
					params.is_first = "1";
					params.type_id = "10";
				} else if (this.activeTypeId === -1) {
					// 搜索结果：按标题关键词查询
					params.keyword = this.searchKeyword;
					params.type_id = "10";
				} else {
					// 普通分类：按分类筛选
					params.type_id = this.activeTypeId;
				}
				getRequest(articleList, params).then(res => {
					this.loading = false;
					this.initialLoading = false;
					if (res.data.code == 0) {
						let arr = (res.data.data && res.data.data.list) || [];
						this.articles = this.articles.concat(arr);
						this.page += 1;
						if (arr.length < this.limit) {
							this.noMore = true;
						}
					} else {
						this.noMore = true;
						uni.showToast({
							title: res.data.msg || "加载失败",
							icon: "none"
						});
					}
				}).catch(() => {
					this.loading = false;
					this.initialLoading = false;
					this.noMore = true;
				});
			},
			// 点击文章 -> 复用公告详情页，并带上帮助中心标题
			onArticleClick(item) {
				uni.navigateTo({
					url: "/pages/message/details?type_id=" + item.id + "&title=" + encodeURIComponent("帮助中心")
				});
			}
		}
	}
</script>

<style scoped>
	.help-page {
		height: 100vh;
		box-sizing: border-box;
		display: flex;
		flex-direction: column;
		overflow: hidden;
		background: #F5F5F5;
	}

	/* banner（固定不滚动） */
	.banner {
		width: 100%;
		display: block;
		flex-shrink: 0;
	}

	/* 搜索框 + 内容卡片整体搭在 banner 上，延伸到页面底部 */
	.float-wrap {
		flex: 1;
		display: flex;
		flex-direction: column;
		margin-top: -360rpx;
		position: relative;
		z-index: 2;
		min-height: 0;
	}

	/* 搜索框（白色卡片外，搭在 banner 上） */
	.search-box {
		position: relative;
		z-index: 5;
		display: flex;
		align-items: center;
		height: 88rpx;
		margin: 0 30rpx;
		background: #ffffff;
		border-radius: 12rpx;
		padding: 0 30rpx;
		border: 1px solid #EEEEEE;
		flex-shrink: 0;
	}

	/* 内容卡片（延伸到页面底部，列表在卡内滚动） */
	.content-card {
		flex: 1;
		min-height: 0;
		display: flex;
		flex-direction: column;
		margin: 20rpx 30rpx 30rpx;
		background: #fff;
		border-radius: 12rpx;
		padding: 30rpx 30rpx 0;
		box-shadow: 0 6rpx 18rpx 0 rgba(26, 25, 26, 0.07);
		overflow: hidden;
	}

	.search-icon {
		width: 32rpx;
		height: 32rpx;
		margin-right: 14rpx;
		flex-shrink: 0;
	}

	.search-input {
		flex: 1;
		height: 88rpx;
		font-size: 28rpx;
		color: #333333;
	}

	.search-placeholder {
		font-size: 28rpx;
		color: #999999;
	}

	.search-btn {
		flex-shrink: 0;
		margin-left: 16rpx;
		padding: 0 24rpx;
		height: 56rpx;
		line-height: 56rpx;
		border-radius: 28rpx;
		font-size: 32rpx;
		color: #333;
	}

	/* 分类标签 */
	.cate-head {
		flex-shrink: 0;
		margin-bottom: 20rpx;
	}

	.cate-scroll {
		white-space: nowrap;
	}

	.cate-tabs {
		display: inline-flex;
		align-items: center;
	}

	.cate-tab-wrap {
		display: inline-flex;
		align-items: center;
		margin-right: 40rpx;
		flex-shrink: 0;
	}

	.cate-tab {
		font-size: 32rpx;
		color: #666666;
	}

	.cate-tab.active {
		font-size: 44rpx;
		font-weight: 400;
		color: #000;
	}

	.cate-close {
		display: inline-flex;
		align-items: center;
		justify-content: center;
		width: 32rpx;
		height: 32rpx;
		margin-left: 6rpx;
		margin-top: 0rpx;
		border-radius: 50%;
		background: #bbb;
		color: #fff;
		font-size: 26rpx;
		align-self: flex-start;
	}

	/* 文章列表（卡内滚动） */
	.article-scroll {
		flex: 1;
		min-height: 0;
	}

	.article-item {
		position: relative;
		display: flex;
		align-items: flex-start;
		justify-content: space-between;
		padding: 24rpx 0;
	}

	.article-info {
		display: flex;
		flex-direction: column;
		flex: 1;
		min-width: 0;
		padding-right: 20rpx;
	}

	.article-title {
		font-size: 32rpx;
		color: #333333;
		line-height: 48rpx;
		word-break: break-all;
	}

	.article-about {
		margin-top: 8rpx;
		font-size: 26rpx;
		color: #999999;
		line-height: 40rpx;
		overflow: hidden;
		text-overflow: ellipsis;
		display: -webkit-box;
		-webkit-line-clamp: 2;
		-webkit-box-orient: vertical;
	}

	.article-time {
		font-size: 24rpx;
		color: #bbbbbb;
	}

	.article-img {
		width: 140rpx;
		height: 140rpx;
		border-radius: 8rpx;
		flex-shrink: 0;
		background: #f5f5f5;
	}

	.article-divider {
		position: absolute;
		left: 0;
		right: 0;
		bottom: 0;
		height: 1px;
		background: #EEEEEE;
	}

	/* 空数据（卡片内） */
	.empty {
		display: flex;
		flex-direction: column;
		align-items: center;
		padding: 80rpx 0;
	}

	.empty-icon {
		width: 280rpx;
	}

	.empty-tip {
		margin-top: 20rpx;
		font-size: 24rpx;
		color: #999999;
	}

	/* 加载提示（卡片内） */
	.list-tip {
		padding: 40rpx 0;
		text-align: center;
		font-size: 28rpx;
		color: #999999;
	}
</style>
