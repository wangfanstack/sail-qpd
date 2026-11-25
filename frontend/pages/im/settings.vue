<template>
  <view class="page">
    <nav-bar title="设置" background="#fff" @click-left="goBack" fixed>
      <template #left>
        <image src="/static/components/base-layout/back_black.png" class="leftImg" />
      </template>
    </nav-bar>

    <scroll-view scroll-y class="body">
      <!-- 媒体缓存：仅 App 端有本地缓存；H5 直接使用远程地址，整块隐藏 -->
      <view class="card cells" v-if="cacheEnabled">
        <view class="cell">
          <text class="c-label">已缓存文件</text>
          <text class="c-value">{{ cacheMB }} MB（{{ fileCount }} 个）</text>
        </view>
        <view class="cell" v-for="t in typeStats" :key="t.key">
          <text class="c-label c-sub">{{ t.label }}</text>
          <text class="c-value">{{ t.mb }} MB（{{ t.count }} 个）</text>
        </view>
        <view class="cell" @click="clearFileCache">
          <text class="c-label">清理缓存</text>
          <text class="c-arrow">›</text>
        </view>
      </view>

      <view class="card cells" v-if="cacheEnabled">
        <view class="cell">
          <text class="c-label">移动网络自动缓存大文件/视频</text>
          <switch :checked="autoCacheCellular" color="#07c160" style="transform: scale(0.8)" @change="onToggleCellular" />
        </view>
      </view>

      <view class="card cells">
        <view class="cell danger" @click="clearAll">清空全部聊天记录</view>
      </view>

      <view class="note" v-if="cacheEnabled">
        说明：清理缓存只影响当前账号，不会删除聊天记录，文件在需要时会重新下载。缓存超过 {{ quotaMB }}MB 时会自动按“最久未使用”回收。移动网络下默认不自动缓存大文件/视频（点开时再下载），可在上方开关调整。
      </view>
      <view class="note" v-else>
        说明：网页端不缓存媒体文件，图片与视频均直接从服务器加载。
      </view>
    </scroll-view>

    <im-confirm
      :visible="confirmCfg.show"
      :title="confirmCfg.title"
      :content="confirmCfg.content"
      :ok-color="confirmCfg.okColor"
      @confirm="onImConfirm"
      @cancel="closeConfirm"
    />
  </view>
</template>

<script>
import * as cleanup from '@/utils/im/cleanup';
import { toastApiError } from '@/utils/im/error';
import { MAX_CACHE_MB, SK_AUTO_CACHE_CELLULAR } from '@/utils/im/constant';
import imConfirm from '@/components/im/im-confirm.vue';

const TYPE_LABELS = { image: '图片', video: '视频', voice: '语音', file: '文件', thumb: '视频封面' };

export default {
	emits: [
		'im-cache-cleared',
	],

  components: { imConfirm },
  data() {
    return {
      statusBarHeight: 20,
      cacheMB: '0',
      fileCount: 0,
      typeStats: [], // 各类型占用 [{ key, label, mb, count }]
      quotaMB: MAX_CACHE_MB,
      autoCacheCellular: false, // 移动网络下是否自动缓存大文件/视频
      // 当前端是否支持媒体文件缓存（H5 不缓存，直接走远程地址）
      cacheEnabled: cleanup.fileCacheEnabled(),
      confirmCfg: { show: false, title: '', content: '', okColor: '', onConfirm: null },
    };
  },
  onLoad() {
    try {
      this.statusBarHeight = uni.getSystemInfoSync().statusBarHeight || 20;
    } catch (e) {}
    this.autoCacheCellular = !!uni.getStorageSync(SK_AUTO_CACHE_CELLULAR);
    this.refreshCache();
  },
  methods: {
    goBack() {
      uni.navigateBack();
    },
    async refreshCache() {
      try {
        const mb = await cleanup.getCacheSizeMB();
        this.cacheMB = (Number(mb) || 0).toFixed(1);
        this.fileCount = await cleanup.getFileCacheCount();
        const stats = await cleanup.getFileCacheStatsByType();
        this.typeStats = Object.keys(stats || {})
          .map((k) => ({
            key: k,
            label: TYPE_LABELS[k] || k,
            mb: ((stats[k].bytes || 0) / (1024 * 1024)).toFixed(1),
            count: stats[k].count || 0,
          }))
          .filter((t) => t.count > 0);
      } catch (e) {}
    },
    onToggleCellular(e) {
      const on = !!(e && e.detail && e.detail.value);
      this.autoCacheCellular = on;
      uni.setStorageSync(SK_AUTO_CACHE_CELLULAR, on);
    },
    openConfirm(title, content, okColor, onConfirm) {
      this.confirmCfg = { show: true, title, content, okColor, onConfirm };
    },
    closeConfirm() {
      this.confirmCfg.show = false;
    },
    // 代理：避免 @confirm 绑定到 null 触发 Vue 警告
    onImConfirm() {
      const fn = this.confirmCfg.onConfirm;
      if (typeof fn === 'function') fn();
    },
    // 清理缓存：只删本地媒体文件，聊天记录与关系链均不受影响；
    // 文案明确"不会删除聊天记录"，避免用户误以为是清空记录。
    clearFileCache() {
      this.openConfirm('清理缓存', '将删除已缓存到本机的图片、视频、语音和文件，释放存储空间。聊天记录不会被删除，需要时会重新下载。确定清理？', '#FF5500', async () => {
        this.closeConfirm();
        try {
          await cleanup.clearFileCache();
          uni.$emit('im-cache-cleared');
          this.refreshCache();
          uni.showToast({ title: '已清理', icon: 'none' });
        } catch (e) {
          uni.showToast({ title: '清理失败', icon: 'none' });
        }
      });
    },
    // 清空全部聊天记录：含清理缓存；按产品确认保留好友与群关系
    clearAll() {
      this.openConfirm('清空聊天记录', '将删除全部聊天记录，并清理已缓存的图片、视频等文件（保留好友与群关系）。此操作不可恢复，确定？', '#FF5500', async () => {
        this.closeConfirm();
        try {
          await this.$store.dispatch('im/clearMessages');
          await cleanup.clearChatHistory();
          uni.$emit('im-cache-cleared');
          this.refreshCache();
          uni.showToast({ title: '已清空', icon: 'none' });
        } catch (e) {
          toastApiError(e, '清空失败');
        }
      });
    },
  },
};
</script>

<style scoped>
.page {
  display: flex;
  flex-direction: column;
  height: 100vh;
  background: #f5f5f5;
}
.nav {
  background: #ededed;
}
.nav-bar {
  height: 88rpx;
  display: flex;
  align-items: center;
  padding: 0 20rpx;
}
.back {
  font-size: 56rpx;
  width: 70rpx;
  color: #1a1a1a;
}
.title {
  flex: 1;
  text-align: center;
  font-size: 34rpx;
  font-weight: 600;
  color: #1a1a1a;
}
.placeholder {
  width: 70rpx;
}
.body {
  flex: 1;
  overflow: hidden;
}
.cells {
  background: #fff;
  margin: 20rpx 24rpx;
  border-radius: 20rpx;
  box-shadow: 0 4rpx 20rpx rgba(0, 0, 0, 0.06);
  padding: 0 24rpx;
}
.cell {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 30rpx 0;
  border-bottom: 1rpx solid #f5f5f5;
  font-size: 30rpx;
  color: #333333;
}
.cell:last-child {
  border-bottom: none;
}
.c-label {
  color: #333333;
}
.c-sub {
  padding-left: 24rpx;
  font-size: 28rpx;
  color: #666666;
}
.c-value {
  color: #999999;
}
.c-arrow {
  color: #999999;
  font-size: 36rpx;
}
.cell.danger {
  justify-content: center;
  color: #fa5151;
}
.note {
  margin: 30rpx 40rpx;
  font-size: 24rpx;
  color: #999999;
  line-height: 1.6;
}
</style>
