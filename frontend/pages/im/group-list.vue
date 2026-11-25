<template>
  <view class="page">
    <nav-bar title="群聊" background="#fff" @click-left="goBack" fixed>
      <template #left>
        <image src="/static/components/base-layout/back_black.png" class="leftImg" />
      </template>
    </nav-bar>

    <scroll-view scroll-y class="body">
      <view v-if="!groups.length" class="tip">暂无群聊</view>
      <group-item
        v-for="g in groups"
        :key="g.group_id"
        :group="g"
        @click="openGroup"
      />
    </scroll-view>
  </view>
</template>

<script>
import { CONV_GROUP } from '@/utils/im/constant';
import * as group from '@/utils/im/group';
import groupItem from '@/components/im/group-item.vue';

export default {
  components: { groupItem },
  computed: {
    // 直接取 store（而非拷贝到 data）：群资料页移除/添加成员后会回写 store 里的
    // member_count，这样本页返回时人数能自动更新，避免显示旧快照
    groups() {
      return this.$store.state.im.groups || [];
    },
  },
  onShow() {
    this.load();
  },
  methods: {
    goBack() {
      uni.navigateBack();
    },
    async load() {
      try {
        await this.$store.dispatch('im/fetchGroups');
      } catch (e) {}
      this.syncCounts();
    },
    // my-list 返回的 member_count 可能滞后（增员/减员后不准），这里按群逐个拉取成员列表，
    // 用真实成员数回写 store，保证通讯录人数与群资料页、会话标题一致。
    // 并发拉取但整体容错：单个群失败不影响其它群展示。
    syncCounts() {
      const list = this.groups;
      if (!list.length) return;
      list.forEach((g) => {
        const gid = g.group_id;
        if (!gid) return;
        group
          .fetchGroupMembers(gid)
          .then((members) => {
            if (!members || !members.length) return;
            this.$store.commit('im/SET_GROUP_MEMBERS', { groupId: gid, members });
          })
          .catch(() => {});
      });
    },
    openGroup(g) {
      const title = encodeURIComponent(g.name || '');
      uni.navigateTo({
        url: `/pages/im/chat?convType=${CONV_GROUP}&groupId=${g.group_id}&title=${title}`,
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
.leftImg {
  width: 40rpx;
  height: 40rpx;
}
.body {
  flex: 1;
  overflow: hidden;
  padding-bottom: 20rpx;
  box-sizing: border-box;
}
.tip {
  text-align: center;
  color: #999999;
  font-size: 28rpx;
  padding: 160rpx 0;
}
</style>
