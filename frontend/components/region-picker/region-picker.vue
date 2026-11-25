<template>
	<!-- 省市两级联动选择器（数据源：/api/region/list，不新增字典） -->
	<uni-popup ref="popup" type="bottom">
		<view class="rp-wrap">
			<view class="rp-head">
				<view class="rp-cancel" @click="cancel">取消</view>
				<text class="rp-title">选择地区</text>
				<view class="rp-confirm" @click="confirm">确认</view>
			</view>
			<view class="rp-body">
				<scroll-view :scroll-y="true" class="rp-col">
					<view v-for="item in provinceList" :key="item.area_code" class="rp-item"
						:class="{'rp-item-on': provCode === item.area_code}" @click="selectProvince(item)">
						{{ item.area_name }}
					</view>
				</scroll-view>
				<scroll-view :scroll-y="true" class="rp-col">
					<view v-if="cityLoading" class="rp-tip">加载中…</view>
					<view v-else-if="!cityList.length" class="rp-tip">请先选择省份</view>
					<view v-for="item in cityList" :key="item.area_code" class="rp-item"
						:class="{'rp-item-on': cityCode === item.area_code}" @click="selectCity(item)">
						{{ item.area_name }}
					</view>
				</scroll-view>
			</view>
			<view class="rp-gap"></view>
		</view>
	</uni-popup>
</template>

<script>
import { getRequest } from '@/utils/net'
import { regionList } from '@/api'

// 省级列表一次会话内缓存（区划变动极低，避免反复请求）
let provinceCache = null;

export default {
	name: 'region-picker',
	props: {
		// 回显用：已选省市（6 位国标码）
		provId: { type: String, default: '' },
		areaId: { type: String, default: '' },
		provName: { type: String, default: '' },
		areaName: { type: String, default: '' }
	},
	data() {
		return {
			provinceList: [],
			cityList: [],
			cityLoading: false,
			provCode: '',
			provLabel: '',
			cityCode: '',
			cityLabel: ''
		};
	},
	methods: {
		open() {
			// 每次打开都回到父组件当前值，避免上一次未确认的选择残留
			this.provCode = this.provId || '';
			this.provLabel = this.provName || '';
			this.cityCode = this.areaId || '';
			this.cityLabel = this.areaName || '';
			this.cityList = [];
			this.$refs.popup.open();
			this.loadProvince();
		},
		close() {
			this.$refs.popup.close();
		},
		cancel() {
			this.close();
		},
		loadProvince() {
			if (provinceCache && provinceCache.length) {
				this.provinceList = provinceCache;
				if (this.provCode) this.loadCity(this.provCode);
				return;
			}
			getRequest(regionList, { type: 0, area_code: '' }).then(res => {
				if (res && res.data && res.data.code == 0) {
					const list = res.data.data || [];
					provinceCache = list;
					this.provinceList = list;
					if (this.provCode) this.loadCity(this.provCode);
				} else {
					uni.showToast({ title: (res && res.data && res.data.msg) || '加载失败，请重试', icon: 'none' });
				}
			}).catch(() => {
				uni.showToast({ title: '网络异常，请稍后重试', icon: 'none' });
			});
		},
		loadCity(code) {
			this.cityLoading = true;
			getRequest(regionList, { type: 1, area_code: code }).then(res => {
				this.cityLoading = false;
				if (res && res.data && res.data.code == 0) {
					this.cityList = res.data.data || [];
				} else {
					this.cityList = [];
				}
			}).catch(() => {
				this.cityLoading = false;
				this.cityList = [];
			});
		},
		selectProvince(item) {
			if (this.provCode === item.area_code) return;
			// 省变化必须清空市，避免省市不匹配
			this.provCode = item.area_code;
			this.provLabel = item.area_name;
			this.cityCode = '';
			this.cityLabel = '';
			this.cityList = [];
			this.loadCity(item.area_code);
		},
		selectCity(item) {
			this.cityCode = item.area_code;
			this.cityLabel = item.area_name;
		},
		confirm() {
			if (!this.provCode) {
				uni.showToast({ title: '请选择开户行所在省', icon: 'none' });
				return;
			}
			if (!this.cityCode) {
				uni.showToast({ title: '请选择开户行所在市', icon: 'none' });
				return;
			}
			this.$emit('confirm', {
				prov_id: this.provCode,
				prov_name: this.provLabel,
				area_id: this.cityCode,
				area_name: this.cityLabel
			});
			this.close();
		}
	}
};
</script>

<style scoped lang="less">
.rp-wrap {
	width: 100%;
	background: #fff;
}

/* 头部：flex 三段布局 + 上下留白，取消/确认不再贴顶 */
.rp-head {
	display: flex;
	align-items: center;
	padding: 24rpx 30rpx;
	border-bottom: 1rpx solid #eee;

	.rp-cancel,
	.rp-confirm {
		width: 120rpx;
		font-size: 28rpx;
	}

	.rp-cancel {
		text-align: left;
		color: #666;
	}

	.rp-confirm {
		text-align: right;
		color: #FF5500;
	}

	.rp-title {
		flex: 1;
		text-align: center;
		font-size: 30rpx;
		color: #333;
	}
}

.rp-body {
	display: flex;
	height: 600rpx;
}

.rp-col {
	flex: 1;
	height: 600rpx;
	text-align: center;
}

.rp-item {
	padding: 20rpx 0;
	font-size: 28rpx;
	color: #333;
}

.rp-item-on {
	background: #FF5500;
	color: #fff;
}

.rp-tip {
	padding: 40rpx 0;
	font-size: 26rpx;
	color: #999;
}

.rp-gap {
	height: constant(safe-area-inset-bottom);
	height: env(safe-area-inset-bottom);
}
</style>
