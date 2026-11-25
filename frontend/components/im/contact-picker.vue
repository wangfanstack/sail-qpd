<template>
	<view v-if="visible" class="picker-mask" @tap="cancel">
		<view class="picker-panel" @tap.stop>
			<view class="picker-header">
				<text class="cancel" @tap="cancel">取消</text>
				<text class="title">{{ title }}</text>
				<text class="confirm" :class="{ disabled: selected.length === 0 }" @tap="confirm">
					确定{{ selected.length ? '(' + selected.length + ')' : '' }}
				</text>
			</view>
			<view class="search-box">
				<input class="search-input" v-model="keyword" placeholder="搜索" confirm-type="search" />
			</view>
			<scroll-view class="picker-list" scroll-y>
				<view v-for="item in filteredList" :key="itemKey(item)" class="picker-item" @tap="toggle(item)">
					<view class="check" :class="{ checked: isChecked(item) }">
						<text v-if="isChecked(item)" class="tick">✓</text>
					</view>
					<image v-if="item.avatar" class="avatar" :src="item.avatar" mode="aspectFill"></image>
					<view v-else class="avatar avatar-fallback">{{ nameOf(item).substring(0,1) }}</view>
					<text class="name">{{ nameOf(item) }}</text>
				</view>
				<view v-if="filteredList.length === 0" class="empty">无匹配结果</view>
			</scroll-view>
		</view>
	</view>
</template>

<script>
export default {
	emits: [
		'cancel',
		'confirm',
	],

	name: 'contact-picker',
	props: {
		visible: { type: Boolean, default: false },
		title: { type: String, default: '选择联系人' },
		list: { type: Array, default() { return []; } },
		multi: { type: Boolean, default: true },
		idField: { type: String, default: '' },
		// 强制选中的 key 列表：打开时默认选中，且用户不可取消
		forcedKeys: { type: Array, default() { return []; } }
	},
	data() {
		return {
			keyword: '',
			selected: []
		};
	},
	watch: {
		visible(v) {
			if (v) {
				this.keyword = '';
				// 强制选中项默认加入，且不可由用户取消
				this.selected = (this.list || []).filter((it) => this.isForced(this.itemKey(it)));
			}
		}
	},
	computed: {
		filteredList() {
			const kw = this.keyword.trim().toLowerCase();
			if (!kw) return this.list;
			return this.list.filter((it) => this.nameOf(it).toLowerCase().indexOf(kw) >= 0);
		}
	},
	methods: {
		itemKey(item) {
			return item.friend_id || item.group_id || item.user_id || item.conv_id || item.id;
		},
		nameOf(item) {
			return item.remark || item.nickname || item.name || item.title || item.user_id || '未命名';
		},
		isForced(k) {
			return (this.forcedKeys || []).some((fk) => String(fk) === String(k));
		},
		isChecked(item) {
			const k = this.itemKey(item);
			return this.selected.some((s) => this.itemKey(s) === k);
		},
		toggle(item) {
			const k = this.itemKey(item);
			const idx = this.selected.findIndex((s) => this.itemKey(s) === k);
			if (idx >= 0) {
				if (this.isForced(k)) return; // 强制选中项不可取消
				this.selected.splice(idx, 1);
			} else {
				if (!this.multi) this.selected = [];
				this.selected.push(item);
			}
			if (!this.multi) this.confirm();
		},
		confirm() {
			if (this.selected.length === 0) return;
			this.$emit('confirm', this.selected.slice());
		},
		cancel() {
			this.$emit('cancel');
		}
	}
};
</script>

<style scoped>
.picker-mask {
	position: fixed;
	left: 0; top: 0; right: 0; bottom: 0;
	z-index: 998;
	background: rgba(0, 0, 0, 0.4);
	display: flex;
	flex-direction: column;
	justify-content: flex-end;
}
.picker-panel {
	background: #f5f5f5;
	border-radius: 24rpx 24rpx 0 0;
	height: 80vh;
	display: flex;
	flex-direction: column;
	animation: slideUp 0.25s ease;
}
@keyframes slideUp { from { transform: translateY(100%); } to { transform: translateY(0); } }
.picker-header {
	display: flex;
	flex-direction: row;
	align-items: center;
	justify-content: space-between;
	padding: 28rpx 30rpx;
	background: #fff;
	border-radius: 24rpx 24rpx 0 0;
}
.cancel { font-size: 30rpx; color: #999; }
.title { font-size: 32rpx; color: #333; font-weight: 600; }
.confirm { font-size: 30rpx; color: #FF5500; font-weight: 500; }
.confirm.disabled { color: #ccc; }
.search-box { padding: 16rpx 30rpx; background: #fff; }
.search-input {
	background: #f0f0f0;
	border-radius: 30rpx;
	height: 64rpx;
	padding: 0 24rpx;
	font-size: 28rpx;
}
.picker-list { flex: 1; height: 0; }
.picker-item {
	display: flex;
	flex-direction: row;
	align-items: center;
	padding: 18rpx 30rpx;
	background: #fff;
	border-bottom: 1rpx solid #f5f5f5;
}
.check {
	width: 40rpx;
	height: 40rpx;
	border-radius: 50%;
	border: 2rpx solid #ccc;
	margin-right: 24rpx;
	display: flex;
	align-items: center;
	justify-content: center;
}
.check.checked { background: #FF5500; border-color: #FF5500; }
.tick { color: #fff; font-size: 26rpx; }
.avatar { width: 80rpx; height: 80rpx; border-radius: 12rpx; margin-right: 20rpx; }
.avatar-fallback {
	display: flex;
	align-items: center;
	justify-content: center;
	background: linear-gradient(135deg, #90efa3, #60c665);
	color: #fff;
	font-size: 32rpx;
}
.name { font-size: 30rpx; color: #333; }
.empty { text-align: center; color: #999; font-size: 28rpx; padding: 60rpx 0; }
</style>
