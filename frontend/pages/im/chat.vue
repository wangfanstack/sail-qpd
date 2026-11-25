<template>
  <view class="chat-page" :style="pageHeight ? { height: pageHeight + 'px' } : {}" @touchmove="onPageTouchMove">
    <!-- 导航头 -->
    <nav-bar background="#fff" @click-left="goBack" fixed>
      <template #left>
        <image src="/static/components/base-layout/back_black.png" class="leftImg" />
      </template>
      <template #default>
        <view class="title-wrap" >
          <text class="title">{{ title }}</text>
          <text v-if="convType === CONV_GROUP && memberCount" class="title">({{ memberCount }})</text>
        </view>
      </template>
      <template #right>
        <image src="/static/im/more.png" class="nav-more" @click="onMore"/>
      </template>
    </nav-bar>

    <!-- 微信式「有人@我」悬浮条：进入会话后若存在 @我 消息则常驻顶部，点击定位到第一条 @我 消息 -->
    <view v-if="hasAtMe" class="at-me-bar" @click="locateAtMe">
      <text class="at-me-bar-text">有人@我</text>
      <text v-if="atMeUnreadList.length > 1" class="at-me-bar-count">（{{ atMeUnreadList.length }}）</text>
      <view class="at-me-arrow"></view>
    </view>

    <!-- 进行中通话横幅：进入会话若已有 active 通话则提示（群聊「N人正在通话」/单聊「正在通话」），点击回到/加入通话 -->
    <call-group-banner ref="callGroupBanner" :conv-id="convId" :conv-type="convType" />

    <!-- 消息流容器：scroll-view始终渲染，首屏loading遮罩覆盖，等滚动定位完毕再移除遮罩 -->
    <view class="msg-area" :style="msgAreaStyle">
      <scroll-view
        class="msg-scroll"
        scroll-y
        :scroll-into-view="scrollReady ? bottomId : ''"
        :scroll-with-animation="animateScroll"
        @scroll="onScroll"
        @scrolltoupper="onPullOlder"
        @touchstart="onTouchStart"
      >
        <view v-if="loadingOlder" class="older-tip">加载中…</view>
        <view class="msg-scroll-inner" :style="scrollViewHeight > 0 ? { minHeight: scrollViewHeight + 'px' } : {}">
          <template v-if="scrollReady">
            <view v-for="(m, i) in messages" :key="m.client_msg_id" :id="'msg-' + m.client_msg_id" :class="{ 'msg-hl': m.client_msg_id === highlightId }">
              <!-- 微信式时间条：与上一条间隔 >= 5 分钟才显示 -->
              <view v-if="shouldShowTime(i)" class="time-tip"><text>{{ chatTimeOf(m) }}</text></view>
              <view v-if="i === unreadBoundaryIndex" class="unread-tip"><text>以下消息未读</text></view>
              <msg-bubble
                :msg="m"
                :self="m.is_self === 1"
                :show-name="convType === CONV_GROUP"
                :members="members"
                @at-me="onAtMe"
                @recall-edit="onReEditRecall"
                @longpress="onLongPress(m, $event)"
                @preview-image="onPreviewImage(m)"
                @tap-video="onTapVideo(m)"
                @tap-file="onTapFile(m)"
                @retry="onRetry(m)"
                @avatar="onAvatar(m)"
                @avatar-longpress="onAvatarLongPress(m)"
                @quote-tap="onQuoteTap"
              />
            </view>
            <view id="msg-bottom" style="height: 20rpx"></view>
          </template>
        </view>
      </scroll-view>
      <!-- 首屏加载遮罩：覆盖scroll-view，所有初始滚动定位都在遮罩背后完成，用户看不到跳屏 -->
      <view v-if="!uiReady" class="msg-mask">
        <view class="loading-spinner"></view>
      </view>
    </view>

    <!-- 微信式新消息提示：浏览历史时收到新消息，点击平滑跳到底部 -->
    <view v-if="newMsgCount > 0" class="new-msg-tip" @click="onTapNewMsg">
      <text>{{ newMsgCount }} 条新消息</text>
      <view class="new-msg-arrow"></view>
    </view>

    <!-- 输入栏 -->
    <chat-input
      ref="chatInput"
      :quote="quote"
      :is-group="convType === CONV_GROUP"
      :members="members"
      @focus="onInputFocus"
      @blur="onInputBlur"
      @height-change="onInputHeightChange"
      @keyboard-height-change="onInputKeyboardHeightChange"
      @panel-open="onPanelOpen"
      @send-text="onSendText"
      @send-image="onSendImage"
      @send-video="onSendVideo"
      @send-voice="onSendVoice"
      @send-file="onSendFile"
      @create-sending-file="onCreateSendingFile"
      @update-file-progress="onUpdateFileProgress"
      @cancel-sending-file="onCancelSendingFile"
      @clear-quote="quote = null"
      @call="onChatInputCall"
    />

    <!-- 长按操作菜单（微信式：在长按点附近弹出气泡） -->
    <im-context-menu
      :visible="showMenu"
      :x="menuX"
      :y="menuY"
      :actions="menuActions"
      @select="onMenuSelect"
      @close="showMenu = false"
    />

    <!-- 引用消息详情弹窗（点击引用条弹出展示原消息内容，对齐微信新版交互） -->
    <quote-detail
      :visible="quoteDetailVisible"
      :msg="quoteDetailMsg"
      :members="members"
      @close="quoteDetailVisible = false"
      @locate="onQuoteLocate"
      @preview-image="onQuotePreview"
      @tap-video="onQuoteVideo"
      @tap-file="onQuoteFile"
    />

    <!-- 定位到被引用消息后：右下角「回到引用位置」浮层（与"新消息提示"同款白底胶囊风格），点击回到点击引用条时所在位置 -->
    <view v-if="backToQuoteVisible" class="back-to-quote" @click="onBackToQuote">
      <text class="back-to-quote-text">回到引用位置</text>
      <view class="back-to-quote-arrow"></view>
    </view>

    <!-- 视频播放弹层：全屏铺满、覆盖到标题栏之上（z-index 高于自定义导航栏 1002）。
         ① App 端 <video> 是原生组件，层级恒高于 webview 普通 view，「左上角悬浮关闭按钮」
            必须用 cover-view/cover-image（官方写法：作为 video 的子元素），普通 view 会被盖住点不到。
         ② cover-view 与内层 cover-image 都要挂 click：内层图片会吞掉点击（同 nav-bar-cover.vue 的教训）。
         ③ 点遮罩/点视频本身都不关闭，左上角关闭按钮是唯一返回入口。 -->
    <view v-if="videoUrl" class="video-mask">
      <video class="video-el" :src="videoUrl" autoplay controls object-fit="contain" :show-center-play-btn="true"
        :enable-progress-gesture="false" :show-loading="true">
        <cover-view class="video-close" :style="{ top: videoCloseTop }" @click="closeVideo">
          <cover-image class="video-close-icon" src="/static/icon/close-white.png" @click="closeVideo" />
        </cover-view>
      </video>
    </view>


    <im-confirm
      :visible="confirmCfg.show"
      :title="confirmCfg.title"
      :content="confirmCfg.content"
      :ok-color="confirmCfg.okColor"
      @confirm="onImConfirm"
      @cancel="closeConfirm"
    />

    <!-- 群呼成员选择器 -->
    <contact-picker
      :visible="callPickerVisible"
      title="选择通话成员"
      :list="callPickerList"
      :forced-keys="callPickerForcedKeys"
      multi
      @cancel="callPickerVisible = false"
      @confirm="onGroupCallConfirm"
    />

  </view>
</template>

<script>
import { mapGetters } from 'vuex';
import msgBubble from '@/components/im/msg-bubble.vue';
import chatInput from '@/components/im/chat-input.vue';
import imContextMenu from '@/components/im/im-context-menu.vue';
import imConfirm from '@/components/im/im-confirm.vue';
import quoteDetail from '@/components/im/quote-detail.vue';
import { MSG_TYPE, MSG_STATUS, CONV_SINGLE, CONV_GROUP, RECALL_LIMIT_MS } from '@/utils/im/constant';
import dl from '@/utils/im/download';
import { docPathToNative } from '@/utils/im/filePicker';
import messageJs from '@/utils/im/message';
import displayNameJs from '@/utils/im/display-name';
import * as group from '@/utils/im/group';
import db from '@/utils/im/db';
import * as user from '@/utils/im/user';
import fmt from '@/utils/im/format';
import getCallManager from '@/utils/im/call/manager';
import voiceAudio from '@/utils/im/voiceAudio';
import callGroupBanner from '@/components/im/call-group-banner.vue';
import contactPicker from '@/components/im/contact-picker.vue';

// 依据文件路径/文件名提取扩展名，作为 uni.openDocument 的 fileType 参数，
// 帮助系统（尤其 Android）选择正确的打开方式，避免打开空白/错误内容。
function fileTypeOf(name) {
  const m = /\.([A-Za-z0-9]+)$/.exec(name || '');
  return m ? m[1].toLowerCase() : '';
}


export default {
	emits: [
		'im-media-progress',
	],

  components: { msgBubble, chatInput, imContextMenu, imConfirm, callGroupBanner, contactPicker, quoteDetail },
  data() {
    return {
      CONV_SINGLE,
      CONV_GROUP,
      convId: '',
      convType: CONV_SINGLE,
      title: '',
      avatar: '',
      targetId: '',
      sendId: '', // 真实发送目标：群聊=真实群 id（grp_xxx），单聊=会话 id（peerIdOf 处理）
      memberCount: 0,
      unreadTip: 0, // 进入时该会话的未读数（>0 表示有未读，需在分界线展示“以下消息未读”）
      showUnreadDivider: false, // 未读分界线是否展示：仅“从会话列表外进入且当时有未读”时为真；停留在会话内收新消息不再展示（微信式）
      animateScroll: false, // 首次定位不带动画，避免进入会话时滚屏/闪屏
      statusBarHeight: 20,
      quote: null,
      members: [], // 群成员列表（含 user_id/nickname/avatar），用于 @ 群成员选择
      highlightId: '',
      showMenu: false,
      callPickerVisible: false,
      callPickerType: 1,
      callPickerList: [],
      callPickerForcedKeys: [],
      activeMsg: null,
      menuActions: [],
      menuX: 0,
      menuY: 0,
      quoteDetailVisible: false, // 引用详情弹窗是否展示
      quoteDetailMsg: null, // 被引用的原消息（归一化后）
      backToQuoteVisible: false, // 右下角「回到引用位置」浮层是否展示
      backToQuoteId: '', // 点击引用条时所在消息的 client_msg_id（回到引用位置的锚点）
      lastTouch: null, // 最近一次触摸坐标，作为长按事件无坐标时的兜底
      bottomId: '', // scroll-into-view锚点：初始为空不触发滚动；首批消息就绪后由watcher设置正确锚点，所有初始滚动在遮罩背后完成
      atBottom: false, // 用户是否贴底（决定收到新消息是否自动跟随到底）。注意：进入会话初始化定位完成前不要为 true，
                        // 否则进入瞬间的 scrollToBottom 跟随会基于“看似贴底”去滚，与初始 scroll-into-view 锚定打架，造成概率性跳底。
      entryLock: true, // 进入会话初始化定位期间为 true：锁定 messages watcher 的“新消息自动跟随到底”，
                       // 避免初始锚定未稳时被第二波列表更新误触发 scrollToBottom；稳定窗口结束后解除。
      _scrollH: 0, // scroll-view 可视高度（用于贴底判定）
      scrollViewHeight: 0, // scroll-view 内容区高度：给 msg-scroll-inner 设 min-height，让消息少时也能贴底
      loadingOlder: false, // 加载更多进行中（防重入）
      newMsgCount: 0, // 浏览历史（非贴底）时收到的新消息条数，用于展示“N 条新消息”提示
      scrollReady: false, // 消息列表渲染就绪：首批消息+myUid+nickMap全部到位后才渲染消息DOM
      uiReady: false, // UI展示就绪：scroll-into-view定位完成后才移除遮罩，让用户看到最终位置
      ready: false, // 首屏定位完成后再允许"新消息跟随"，避免覆盖未读分界线定位
      _allowAutoLoad: false, // 首屏定位期间禁用“接近顶部自动续加载”，避免未读贴近顶部时误触发把视图顶飞
      videoUrl: '',
      // 是否需要手动预留键盘高度 / 手动抬输入栏：iOS（adjustNothing 视口不收缩）与
      // H5（浏览器键盘不收缩视口）需要手动 padding；Android 用 adjustResize 系统自动顶起。
      isIOS: (() => {
        // #ifdef H5
        return true;
        // #endif
        return (uni.getSystemInfoSync().platform || '') === 'ios';
      })(),
      manualPad: (() => {
        // #ifdef H5
        return true;
        // #endif
        return (uni.getSystemInfoSync().platform || '') === 'ios';
      })(),
      // 输入栏高度（px）：fixed 定位后用于给消息列表预留底部空间，避免最后一条消息被遮挡
      inputHeight: 0,
      // 页面高度（px，实测窗口高度）：替代 100vh，避免部分机型页面可滚动露出底部空白
      pageHeight: 0,
      // 基础窗口高度（无键盘时）：adjustResize 下 Android 页面高度 = 基础高度 - 键盘高度
      _baseWinH: 0,
      // 键盘高度（px）：用于在键盘弹起时额外压缩消息列表，使最新消息位于输入框上方
      keyboardHeight: 0,
      inputFocused: false, // 输入框是否聚焦：用于判断“用户滚动消息区”时是否需释放焦点
      _suppressBlur: false, // 程序化滚动（发送/点新消息后滚到底部）期间抑制“滚动即失焦”，保持键盘常驻
      _suppressBlurTimer: null,
      _suppressBlurUntil: 0, // 抑制窗口截止时间戳：多处触发时取最长，避免较短窗口把长窗口覆盖掉
      _kbdPollTimer: null, // 键盘弹起后量输入栏 bottom 压缩页面的定时器（兜底小米9 不报键盘高度事件）
      // 主动打开未缓存的视频/文件时的确定性下载进度遮罩（后台/惰性缓存不显示进度，仅前台动作显示）
      dlVisible: false,
      dlProgress: 0,
      dlTitle: '',
      _sendScrollTimer: null, // 发送消息后"键盘稳定再钉一次"的延迟计时器
      _kbdMeasureTimer: null, // 键盘弹起/收起动画结束后延迟重测 scroll-view 高度
      _iosProbeTimer: null, // [iOS 诊断] 键盘弹起后延迟量页面实际渲染位置
      _lastLoadMoreEnd: 0, // 上次loadMore结束时间戳（冷却期防重入）
      _locating: false, // 是否正在"定位到指定消息"（期间禁止接近顶部自动续加载，防锚定跳动）
      _locatingTimer: null,
      // userId -> avatar，用于给每条消息补上发言者头像（消息体本身不含头像）
      avatarMap: {},
      // 当前登录用户的 IM user_id（响应式）。
      // 关键：isSelfMsg 必须用响应式 myUid 判断，而非读 storage（非响应式）。
      // 原因：fetchMe 异步完成写入 im_user_id，若组件渲染时 im_user_id 尚未就绪，
      // is_self 会被误判（自己发的消息显示在左侧），且被 memo 缓存锁死、后续 im_user_id 到位也不刷新。
      // 这是「同一账号在 APP/网页版左右不一致」的根因：两端 fetchMe 时序不同，导致首屏 is_self 计算不同。
      // 由 loadAvatars 中 fetchMe 完成后回写，触发 messages computed 重新计算。
      myUid: '',
      // userId -> nickname 昵称映射（响应式）。
      // 关键：消息接口不下发 from_nickname（用户确认），群聊昵称必须由前端从群成员列表转换。
      // 原实现直接把空 from_nickname 透传给 msg-bubble，导致群聊气泡回退显示裸 from_user_id。
      // 由 loadAvatars 中拉取群成员后构建，messages computed 据此补全 from_nickname。
      nickMap: {},
      confirmCfg: { show: false, title: '', content: '', okColor: '', onConfirm: null },
    };
  },
  computed: {
    ...mapGetters('im', ['messagesOf', 'conversationById', 'groupById']),
    // 视频弹层关闭按钮的顶部位置。
    // 参照微信视频播放：用「固定 30px」而不是跟随状态栏高度 —— 微信的按钮落在状态栏区域内
    // 的左侧空隙（刘海居中，左侧不受影响），刘海机与无刘海机观感一致；
    // 若跟随 statusBarHeight，大刘海机会被推到刘海下方、明显偏低。
    // cover-view 只认定值，样式无法依赖运行时状态栏高度，故用 inline style 下发。
    videoCloseTop() {
      return '30px';
    },
    // 撤回窗口：服务端配置的 message.recall_window（ms）优先；服务端未下发时回退到本地默认 RECALL_LIMIT_MS
    recallWindowMs() {
      return this.$store.state.im.recallWindowMs || RECALL_LIMIT_MS;
    },
    // 好友列表：用于把群成员昵称替换为我设置的备注名
    friends() {
      return this.$store.state.im.friends || [];
    },
    // 我在本群的群名片昵称（群备注层），供群内展示名归一化使用
    myGroupCard() {
      return (this.$store.state.im.myGroupCards || {})[this.sendId] || '';
    },
    // 群成员缓存刷新版本号（关系链变更事件自增）；变化时重拉本群成员，使群名片/进出群变更即时反映到气泡发言人
    groupMemberSyncRev() {
      return (this.$store.state.im.groupMemberSyncRev || {})[this.sendId] || 0;
    },
    // 未读分界线索引：第一条未读消息在列表中的位置（本会话最后 unreadTip 条视为未读）
    unreadBoundaryIndex() {
      // 仅在进入瞬间（有未读）展示分界线；停留在会话内收新消息不展示“以下消息未读”（微信式）
      if (!this.showUnreadDivider || !this.unreadTip) return -1;
      const len = this.messages.length;
      if (!len) return -1;
      const idx = len - this.unreadTip;
      return idx >= 0 && idx < len ? idx : 0;
    },
    // 消息列表底部留白：输入栏 fixed 定位脱离文档流，必须预留其高度。
    // APP 端 adjustResize 系统已收缩视口把输入栏放到键盘顶部，msg-area 只需预留输入栏高度；
    // H5 浏览器键盘不收缩视口，需额外预留键盘高度（输入栏 manualPad 用键盘高度做 padding）。
    msgAreaStyle() {
      const pad = this.inputHeight + (this.manualPad ? this.keyboardHeight : 0);
      return { paddingBottom: pad + 'px' };
    },
    // 是否为支持本地文件缓存的 App（5+）环境；H5 / 小程序无 plus.io，不做本地缓存，统一使用远端 url
    noCache() { return !dl.hasPlus(); },
    messages() {
      // 进入会话详情前的最后一道归一化（防止任何源头下发的字符串 msg_type / 缺失字段
      // 直接透传给气泡，导致出现“未支持的消息”或“undefined”昵称——WS 推送与 fetchHistory
      // 下发的字段形态在此统一兜底，避免来源不一致引发该现象）。
      // APP端紧急修复：彻底禁用memo缓存！
      // 现象：badCount始终为0说明数据正常，但APP端仍出现"undefined"、"不支持的消息类型"、"有昵称但消息空白"——
      // 这是典型的组件复用错位：memo返回的旧对象引用 + APP端nvue/weex组件池复用，导致props与实际渲染错位。
      // H5正常是因为浏览器DOM没有原生组件池复用机制。
      // 每次都重建全新out对象，牺牲少量性能换取渲染正确性。
      const myUid = this.myUid;
      const nickMap = this.nickMap;
      const list = (this.messagesOf(this.convId) || []).map((m) => {
        const fromUserId = (m.from_user_id && m.from_user_id !== 'undefined') ? String(m.from_user_id) : '';
        const avatar = this.avatarMap[fromUserId] || '';
        const rawType = Number(m.msg_type);
        // 非 1-10 一律按文本兜底，不显示“不支持”（必须同时检查上下界，缺失上界会导致 msg_type=11/99 等走到 v-else 兜底）
        const msgType = (rawType >= 1 && rawType <= 10) ? rawType : 1;
        // 昵称补全：消息接口不下发 from_nickname（用户确认），群聊昵称必须由前端从群成员列表转换。
        // 优先级：消息自带 from_nickname > nickMap[from_user_id] > 空串（msg-bubble 会回退到 from_user_id）。
        // 原实现直接透传空 from_nickname，导致群聊气泡显示裸 from_user_id。
        const rawNick = (m.from_nickname && m.from_nickname !== 'undefined') ? String(m.from_nickname) : '';
        const fromNick = rawNick || (nickMap[fromUserId] || '');
        let content = m.content_json;
        if (typeof content === 'string') {
          try { content = JSON.parse(content); } catch (e) { content = {}; }
        }
        if (!content || typeof content !== 'object') content = {};
        const out = {
          ...m,
          msg_type: msgType,
          from_user_id: fromUserId,
          from_nickname: fromNick,
          content_json: content,
          // 本地库未存储 is_self，统一按发送方 uid 归正左右对齐（自己发的在右侧）。
          // 关键：用响应式 myUid 作为 me 参数传入 isSelfMsg，而非让函数内部读 storage（非响应式）。
          // myUid 由 fetchMe 回写，变化时触发本 computed 重算，is_self 即时归正。
          // 兼容服务端 from_user_id 的 user_ 前缀与本地裸 id 两种格式（stripUidPrefix 内部剥离）。
          is_self: messageJs.isSelfMsg(fromUserId, myUid) ? 1 : 0,
          // 从 avatarMap 补发言者头像；缺省时 msg-bubble 会走首字兜底
          avatar,
        };
        return out;
      });
      this._msgMemo = null;
      // 兜底按时间升序排序，防止乱序到达（WS 推送/加载更多边界）导致消息顺序错乱；
      // 并列时用 seq、client_msg_id 兜底，保证顺序确定（现象 3：每次打开坏消息位置不同）
      list.sort((a, b) => {
        const t = (a.create_time || 0) - (b.create_time || 0);
        if (t !== 0) return t;
        const s = (a.seq || 0) - (b.seq || 0);
        if (s !== 0) return s;
        return (a.client_msg_id || '') < (b.client_msg_id || '') ? -1 : (a.client_msg_id || '') > (b.client_msg_id || '') ? 1 : 0;
      });
      return list;
    },
    // 本地是否还有更早消息可加载（historyPage[convId] === -1 表示已到底）
    historyHasMore() {
      return this.$store.state.im.historyPage[this.convId] !== -1;
    },
    // 本会话内命中「@我」的消息列表（@所有人 或 含我的 user_id），按时间升序；用于顶部「有人@我」悬浮条与定位
    // 用响应式 myUid 而非 messageJs.myId()（读 storage 非响应式）：
    // myUid 变化时本 computed 自动重算，避免 fetchMe 未完成时漏判 @我
    atMeList() {
      const me = this.myUid;
      if (!me) return [];
      const meKey = messageJs.stripUidPrefix(me);
      return this.messages.filter((m) => m.at_users && m.at_users.length &&
        (m.at_users.indexOf('all') !== -1 || m.at_users.some((u) => messageJs.stripUidPrefix(u) === meKey)));
    },
    // 本会话内命中「@我」且尚未阅读的消息（seq 大于会话已读截止 at_me_read_seq），仅当 at_me=1 时统计，用于悬浮条数量
    atMeUnreadList() {
      const conv = this.conversationById(this.convId);
      if (!conv || !conv.at_me) return [];
      const readSeq = conv.at_me_read_seq || 0;
      return this.atMeList.filter((m) => (m.seq || 0) > readSeq);
    },
    // 是否展示「有人@我」悬浮条：严格依据权威标记 at_me（与列表角标一致）。
    // 刷新页面后 at_me 由服务器会话重建为 0（列表不显示），进入会话也不会闪现悬浮；
    // 只有实时收到 @我（onReceiveMessage 置 at_me=1）才展示。
    hasAtMe() {
      const conv = this.conversationById(this.convId);
      return !!(conv && conv.at_me);
    },
    // 最早一条未读 @我 消息（时间最旧），定位与自动清除均以此为基准
    firstUnreadAtMeMsgId() {
      return this.atMeUnreadList.length ? this.atMeUnreadList[0].client_msg_id : '';
    },
  },
  watch: {
    // 视频弹层开关 → 同步系统状态栏（App 端）。
    // 视频铺满全屏会侵入状态栏区域并被系统状态栏文字/图标遮挡，故打开时隐藏状态栏（沉浸）、
    // 关闭时恢复。用 watcher 统一收口，而不是在 videoUrl 的每个赋值点手动调用
    //（onTapVideo 里有 3 处赋值，散着调极易漏，而漏掉的后果是全局状态栏残留消失）。
    videoUrl(nv) {
      this._setFullscreen(!!nv);
    },
    // 新会话首次发送成功后，store 会把 currentConvId 由本地临时 key 切换为服务端 single_x_y。
    // 仅当该服务端会话的对端与本会话一致时才同步本地 convId，使消息展示/后续发送均走服务端权威 id
    '$store.state.im.currentConvId'(val) {
      if (val && messageJs.peerIdOf(val) === String(this._peer)) {
        this.convId = val;
      }
    },
    // 微信式新消息处理：贴底自动跟随；浏览历史时累计提示，点击跳到底部。
    // 关键修正：不再以“末尾消息 id 是否变化”来判定新消息（该判断脆弱——上划加载历史会重建/重排消息数组，
    // 历史消息的 client_msg_id 可能变化、或重投递被当成新条追加，导致末尾 id 变化而误报“新消息”）。
    // 改为：记录已见过的消息 id，仅当“真正新增（此前未见过）且追加在底部（create_time 不早于此前最后一条）
    // 且非自己发送”的消息到达时才提示；上划加载的更早消息 create_time 更小，天然被排除，不会误报。
    messages(list) {
      if (!this.ready) {
        this._syncSeen(list);
        return;
      }

      // 性能短路：真正的新到达消息必然使列表“净增长”（追加在末尾）。而会话内高频触发本监听的
      // 状态更新（发送中->成功/失败）、去重合并、原地更新都不会增长长度；仅历史加载/新消息才会。
      // 因此列表长度未增长时无需 O(n) 全量差量扫描，直接维护游标返回，避免每次状态变更都遍历全表。
      if (list.length <= (this._prevLen || 0)) {
        this._prevLen = list.length;
        this._prevLastTime = list.length ? (list[list.length - 1].create_time || 0) : 0;
        return;
      }
      const prevLastTime = this._prevLastTime || 0;
      let added = 0;
      let addedNonSelf = 0;
      for (const m of list) {
        if (!m.client_msg_id || this._seenMsgIds[m.client_msg_id]) continue;
        this._seenMsgIds[m.client_msg_id] = 1;
        if (m.msg_id) this._seenMid[m.msg_id] = 1;
        // 仅“比此前最后一条更新”的消息视为新到达（追加在底部）；更早的历史消息被排除
        if ((m.create_time || 0) >= prevLastTime) {
          added += 1;
          if (m.is_self !== 1) addedNonSelf += 1;
        }
      }
      if (added > 0) {
        // 进入初始化定位期间（entryLock）不自动跟随：避免初始锚定未稳时被列表更新误触发滚动。
        // 稳定窗口结束后若确实贴底，scrollToBottom 收尾会确保停在正确位置。
        // 贴底：自动跟随到底部。必须用 scrollToBottomSoon（含 250ms 后的二次钉底）：
        // 新消息节点刚入列时原生 scroll-view 尚未完成布局，单次 scroll-into-view 会落空，
        // 表现为“收到新消息但没滚到当前屏、被输入框/键盘遮住”。
        if (this.atBottom && !this.entryLock) this.scrollToBottomSoon(250);
        else this.newMsgCount += addedNonSelf; // 非贴底且仅他人消息：累计新消息数
      }
      this._prevLen = list.length;
      this._prevLastTime = list.length ? (list[list.length - 1].create_time || 0) : 0;
      // 对齐微信：消息流变化后若已就绪且贴底，未读 @我 消息已在屏内则自动清除（看到即清）
      if (this.ready && this.atBottom && this.hasAtMe) {
        clearTimeout(this._atMeCheckTimer);
        this._atMeCheckTimer = setTimeout(() => this.checkAndAutoClearAtMe(), 200);
      }
    },
    // 群资料页设置「我在群里的昵称」后，store.myGroupCards 更新；
    // 重新套用群内展示名归一化（好友备注 > 群备注 > 昵称），使本会话气泡即时反映群昵称。
    myGroupCard() {
      if (this.convType !== CONV_GROUP) return;
      if (this._rawMembers && this._rawMembers.length) {
        this._applyGroupMembers(this._normalizeMembers(this._rawMembers));
      }
    },
    // 群成员缓存被关系链变更事件刷新（如他人改群名片/进出群）后，重拉本群成员，
    // 使气泡发言人、@ 选择面板、群通话选人均即时反映最新群昵称。
    groupMemberSyncRev() {
      if (this.convType !== CONV_GROUP || !this.sendId) return;
      if (this._alive !== false) this._refreshGroupMembersRemote();
    },
    // ⚠️ 本组件此前误写成「两个 watch 键」：另一个被放在生命周期之后，
    // JS 对象字面量中同名键后者覆盖前者，导致 messages / myGroupCard / groupMemberSyncRev
    // 三个 watcher 从未注册 —— 直接表现就是「收到新消息不滚动、不累加新消息提示」。
    // 现全部合并到本 watch 块内，禁止再拆分。
    inputHeight() {
      // 输入栏高度变化会改变 scroll-view 可视高度，需同步更新内容层 min-height
      this.measureScrollGeometry();
    },
    keyboardHeight() {
      // APP 端 adjustResize：视口收缩，页面高度 = 基础窗口高度 - 键盘高度，保证消息停在输入栏上方；
      // H5 浏览器键盘不收缩视口，页面高度不变。
      if (!this.manualPad && this._baseWinH) {
        this.pageHeight = Math.max(0, this._baseWinH - this.keyboardHeight);
      }
      this.measureScrollGeometry();
    },
  },
  onLoad(options) {
    // 页面存活标志：后台群成员补偿、网络请求据此避免销毁后写内存
    this._alive = true;
    // 软键盘模式：pages.json 默认 adjustNothing（iOS 视口不收缩，overlay + 手动 padding 顶起，
    // 键盘高度用 iOS 原生通知精确取值，见 chat-input 组件）；Android 黑缝修复依赖 adjustResize
    // 视口收缩，须在页面创建时运行时改为 adjustResize（页面级 webview.setStyle）。
    // #ifdef APP-PLUS
    try {
      const sys = uni.getSystemInfoSync();
      if (sys.platform === 'android') {
        let wv = this.$scope && this.$scope.$getAppWebview();
        if (!wv) {
          const ps = getCurrentPages();
          wv = ps[ps.length - 1] && ps[ps.length - 1].$getAppWebview();
        }
        if (wv) wv.setStyle({ softinputMode: 'adjustResize' });
        // 键盘背景兜底再刷一次：App.vue onLaunch 的调用可能早于 Activity 就绪被原生
        // 跳过（KeyboardBgFix 内部幂等，这里确保进入聊天页键盘弹出时背景已刷成浅灰，防黑色块）
        try {
          const ka = uni.requireNativePlugin('KeepAlivePlugin');
          if (ka && ka.fixKeyboardBg) ka.fixKeyboardBg();
        } catch (e2) {}
      }
    } catch (e) {}
    // #endif
    // 页面高度用实测窗口高度（px）而非 100vh：避免部分 Android/iOS 上 100vh 含系统栏
    // 导致页面可滚动，拖动输入框时露出底部空白（可上下滑动的留白）。
    try {
      const win = (uni.getWindowInfo && uni.getWindowInfo()) || uni.getSystemInfoSync() || {};
      this.pageHeight = win.windowHeight || 0;
      this._baseWinH = win.windowHeight || 0;
    } catch (e) {}
    // 进入初始化定位状态重置：每次进入都从干净的“锁住跟随”状态开始，
    // 避免上一次会话的 entryLock 残留导致本次进入不滚底或乱滚。
    this.entryLock = true;
    this.atBottom = false;
    // 首屏遮罩精确揭示标志：onScroll 滚到接近底部时移除遮罩（替代固定死等）
    this._pendingReveal = false;
    // 初始化“已见消息集”记账（非响应式，仅用于新消息差量判定）
    this._seenMsgIds = {};
    this._seenMid = {};
    this._prevLastTime = 0;
    this._prevLen = 0;
    this.newMsgCount = 0;
    // 返回导航防重入标志：_goBackToConvList 中主动 navigateBack 会再次触发 onBackPress，需放行
    this._backing = false;
    try {
      this.statusBarHeight = uni.getSystemInfoSync().statusBarHeight || 20;
    } catch (e) {}
    // URL 参数中的中文需显式解码：跳转方用 encodeURIComponent 编码（如 friend-info 的备注/昵称、
    // 群列表的群名、头像地址），而 App 端 onLoad 的 options 不会自动解码
    // → 标题栏会直接显示 %E5%BC%A0… 编码串（H5 端框架多已解码，故仅 App 端必现）。
    // 只对含 '%' 的值解码：中文解码后不含 '%'，据此保证幂等，避免对已解码内容二次解码。
    const dec = (v) => {
      if (!v || typeof v !== 'string' || v.indexOf('%') < 0) return v;
      try {
        return decodeURIComponent(v);
      } catch (e) {
        return v;
      }
    };
    this.convId = dec(options.convId);
    this.convType = Number(options.convType) || CONV_SINGLE;
    this.title = dec(options.title) || '';
    this.avatar = dec(options.avatar) || '';
    this.targetId = dec(options.targetId || options.groupId) || '';
    // 群聊发送需使用真实群 id（grp_xxx），而非从会话列表进入时的服务端会话 id（conv_xxx）。
    // 通讯录进入会显式带 groupId；会话列表进入由 openConv 解析出真实群 id 并带来 groupId。
    this.sendId = this.convType === CONV_GROUP ? (options.groupId || options.targetId || this.convId) : this.convId;
    // 记录本会话对端 id，用于“新会话首次发送、服务端返回真实会话 id”后，
    // 在 watch 中把本地 convId 切换到服务端权威 id（仅当对端一致才切换，避免误切其它会话）
    this._peer = this.targetId || options.convId;

    // 同步初始化 myUid：若 fetchMe 之前已登录过（im_user_id 已在 storage），首屏 messages 计算即可正确判断 is_self，
    // 不必等 loadAvatars 内 fetchMe 完成才修正，减少首屏「自己消息显示在左侧」的短暂闪烁。
    // 若 im_user_id 尚未就绪（首次登录），myUid 保持空，fetchMe 完成后回写触发重算修正。
    this.myUid = uni.getStorageSync('im_user_id') || '';

    const conv = this.conversationById(this.convId);
    if (conv) {
      this.title = this.title || conv.title;
      this.avatar = this.avatar || conv.avatar;
      // 进入前捕获未读数（enterConversation 会在加载后清零），用于未读分界线定位
      this.unreadTip = conv.unread_count || 0;
      // 仅在"从会话列表外进入且当时确有未读"时展示未读分界线；停留在会话内收新消息不再展示（微信式）
      this.showUnreadDivider = this.unreadTip > 0;
    }
    if (this.convType === CONV_GROUP) {
      // 群列表按真实群 id（grp_xxx）索引，convId 可能是服务端会话 id（conv_xxx），需用 sendId 查找
      const g = this.groupById(this.sendId) || this.groupById(this.convId);
      if (g) this.memberCount = g.member_count;
    }

    // 首次定位先关闭动画，消息加载完成后瞬间定位到未读分界线/底部，避免滚屏与闪屏
    this.animateScroll = false;

    // 并行等待：历史消息加载 + 用户信息加载（myUid、群聊nickMap）
    // 关键：必须等myUid到位后messages computed才能正确计算is_self，
    // 必须等nickMap到位后才能正确显示昵称，否则首屏渲染的数据是错的，
    // 数据纠正后会触发重渲染和二次滚动，这是"先滚到底又滚到别处"的根因。
    // loadAvatars 内部会完成 fetchMe（设置myUid）和群聊 fetchGroupMembers（设置nickMap）
    const avatarPromise = this.loadAvatars()

    const enterPromise = this.$store.dispatch('im/enterConversation', {
      convId: this.convId,
      convType: this.convType,
      targetId: this.targetId,
    }).then((id) => {
      if (id) this.convId = id;
    });

    // 安全兜底：Promise.all 无 .catch() 时，若 loadAvatars 或 enterConversation reject，
    // scrollReady 永远不会被设为 true → v-if="scrollReady" 导致所有消息不渲染（"界面不更新"根因）。
    // 加 .catch 兜底：即使出错也必须设 scrollReady/uiReady/ready，让消息至少能显示。
    const finishReady = () => {
      if (this.scrollReady) return; // 已完成则跳过
      this.bottomId = '';
      this.animateScroll = false;
      this.scrollReady = true;
      setTimeout(() => {
        this.uiReady = true;
        this.animateScroll = true;
        this.ready = true;
        this._allowAutoLoad = false;
        setTimeout(() => { this._allowAutoLoad = true; }, 400);
      }, 30);
    };

    Promise.all([enterPromise, avatarPromise]).then(() => {
      // 所有关键数据就绪：历史消息已加载、myUid已到位、nickMap已到位
      // 此时messages computed已能产出正确的is_self和昵称数据

      // 单聊：convId可能在enterConversation中被更新为服务端权威id，
      // 此时再补一次对端昵称映射，确保nickMap正确
      if (this.convType !== CONV_GROUP) {
        const peer = this.targetId || messageJs.peerIdOf(this.convId) || this.convId;
        const convAfter = this.conversationById(this.convId);
        if (convAfter && convAfter.avatar) this.setAvatar(peer, convAfter.avatar);
        if (convAfter && convAfter.title) {
          this.nickMap = Object.assign({}, this.nickMap, { [String(peer)]: String(convAfter.title) });
        }
      }

      this.$nextTick(() => {
        // 第一阶段：只渲染消息DOM，不触发scroll-into-view（bottomId保持空）
        // 关键：APP端原生scroll-view需要元素先存在于DOM中，scroll-into-view才能正确定位。
        // 如果在渲染消息的同时设置scroll-into-view目标，原生组件会因元素尚未完成布局而无法正确滚动。
        this.bottomId = '';
        this.animateScroll = false;
        this.scrollReady = true;

        // 第二阶段：等DOM渲染和原生布局完成后，再设置锚点触发scroll-into-view
        // 不用$nextTick（它只等Vue虚拟DOM更新，不等原生布局完成），用setTimeout留足时间
        // 进入定位：先渲染消息DOM（scrollReady），等原生布局稳定后再设锚点触发 scroll-into-view。
        // 50条数据布局较重，留 120ms（非50ms）确保布局完成，否则 scroll-into-view 可能因元素未完成
        // 布局而定位不准；揭示时机由 onScroll 的 nowBottom 接管，故此处等待不会拖慢体感。
        setTimeout(() => {
          const list = this.messages;
          const boundary = this.unreadBoundaryIndex;
          // 有未读 → 锚定到未读分界线（首条未读消息）；无未读 → 锚定到底部占位元素，
          // 与 scrollToBottom 的锚点口径保持一致。
          const targetId = boundary >= 0 ? 'msg-' + list[boundary].client_msg_id : 'msg-bottom';
          // 使用clear-then-set模式确保scroll-into-view一定触发
          // （从''到targetId虽然值变了，但在APP端某些时序下可能不触发，先清空再设置更可靠）
          this.bottomId = '';
          this.$nextTick(() => {
            this.bottomId = targetId;
          });
          // 揭示时机：必须先等滚动真正到位，再揭遮罩。否则遮罩揭开瞬间用户会看到
          // “从顶部滚动到底部”的过程（50条数据布局+scroll-into-view异步，rAF/30ms过早揭示即滚屏）。
          // 故：_pendingReveal 仅标记，真正揭示由 onScroll 的 nowBottom（滚到目标附近）触发；
          // 兜底超时（与收尾钉底对齐）防止原生偶发不滚动导致永不揭示。
          this._pendingReveal = true;
          // 收尾钉底（确定性兜底）：初始 scroll-into-view 在 APP 原生下偶发不触发时，
          // 等窗口结束做一次确定性的 scrollToBottom(false) 把视图钉到底部；其触发的 onScroll
          // 会自然揭示遮罩。同时解除 entryLock，此后新消息才允许按 atBottom 正常跟随。
          this.entryLock = true;
          setTimeout(() => {
            this.entryLock = false;
            this.scrollToBottom(false); // 钉底，触发 onScroll→nowBottom→_revealNow
            this._revealNow(); // 幂等兜底：若 onScroll 未上报则直接揭示，避免遮罩不消失
          }, 800);
        }, 120);
      });
    }).catch((e) => {
      // 兜底：loadAvatars / enterConversation 任一 reject 时，仍必须渲染消息
      console.error('[chat] 初始化失败，强制渲染消息', e);
      finishReady();
    });
    // 超时兜底：5s 后若仍未就绪，强制渲染（防止网络慢/接口挂导致白屏永久卡死）
    setTimeout(() => { finishReady(); }, 5000);
  },
    onShow() {
      // 回到本会话详情：恢复 currentConvId（onHide 离开时为正确判定「非当前会话」已清空），
      // 使本会话内新消息按已读处理（不弹通知），对齐微信行为。
      this.$store.commit('im/SET_CURRENT_CONV', this.convId);
      if (this.convType === CONV_GROUP) {
        // 同 onLoad：按真实群 id（sendId）查找，convId（conv_xxx）匹配不到群
        const g = this.groupById(this.sendId) || this.groupById(this.convId);
        if (g) this.memberCount = g.member_count;
        // 标题人数以 store.groupMembers 回写的 member_count 为准：群资料页在增员/移除/
        // 退群等操作点已通过 SET_GROUP_MEMBERS 把最新人数同步进 store，并返回时即时
        // 回写本地库（persistMembers），故此处无需再发网络拉取，避免与 onLoad 重复请求。
      }
      // 通话结束返回本会话：以「回到本会话」这一事件为触发，确定性补拉一次最新一页，
      // 把服务端补写的「通话记录」系统消息（call_record，msg_type=6，如「通话时长 02:00」）
      // 合并进内存。事件驱动、不轮询；以服务端为真相源、合并去重，不会重复气泡；
      // 即便服务端写入稍慢，稍后 WS 实时推送到达 store 也会经 messages computed 响应式补上。
      const endedCid = getCallManager().consumeEndedConvId();
      if (endedCid && endedCid === this.convId) {
        this.$store.dispatch('im/syncConvLatest', endedCid).catch(() => {});
      }
      // 群聊进行中通话横幅：回到本群时重新对账是否仍有进行中通话。横幅组件是子组件、收不到
      // 页面 onShow，且它自身 mounted 只跑一次，不重查会一直显示“通话中”，故由聊天页代为触发。
      const banner = this.$refs.callGroupBanner;
      if (banner && banner.refresh) banner.refresh();
      // 刷新 scroll-view 可视高度：返回后/横竖屏切换会使 _scrollH 过时，
      // 进而导致 atBottom 判定错误（误以为非贴底，新消息不跟随或提示异常）
      this.measureScrollGeometry();
      // 屏蔽输入框系统长按菜单（Android 仿微信自绘菜单的配套；iOS/H5 用系统菜单不受影响）。
      // 单 Activity 架构下必须精确开关：离开聊天页即恢复，避免影响其他页面的输入框。
      this.setSystemInputMenu(false);
    },
    onHide() {
      // 离开会话页时停止横幅人数轮询，避免后台空请求
      if (this.$refs.callGroupBanner) this.$refs.callGroupBanner.stopPoll();
      // 切到其他 tab / 切后台时清空 currentConvId：此时本会话不再视为「当前正在查看」，
      // 之后收到该会话的新消息将正确弹通知（对齐微信：非当前会话即弹）。
      // 注意不能只放在 beforeDestroy（切 tab 不销毁页面），否则 currentConvId 残留会误判为已读不弹。
      this.$store.dispatch('im/leaveConversation', this.convId);
      // 恢复系统长按菜单（聊天页之外不受屏蔽影响）
      this.setSystemInputMenu(true);
    },
    onUnload() {
      // 页面销毁：标记不再存活，后台群成员补偿等异步任务据此跳过写内存
      this._alive = false;
      this.setSystemInputMenu(true);
      // 兜底恢复系统状态栏：setFullscreen 是应用级全局状态，页面销毁时若仍处于视频沉浸态
      //（如用户播放中直接退出页面），不恢复会让整个 App 之后都没有状态栏。
      this._setFullscreen(false);
    },
    onResize() {
      // 视频播放期间：隐藏/恢复状态栏（沉浸全屏）本身就会改变视口高度并触发 onResize。
      // 若照常覆盖 pageHeight 并重算滚动几何，底层聊天页会在黑遮罩背后重排，
      // 关闭视频后可能出现跳动、贴底判定错乱。播放期间直接跳过，保持进入前的布局。
      if (this.videoUrl) return;
      // 键盘弹起（adjustResize 视口收缩）也会触发 onResize，但部分设备（小米9）此时
      // windowHeight 上报的仍是全屏旧值，会覆盖 watch(keyboardHeight) 计算出的收缩高度，
      // 导致消息区回弹、最新消息不显示在输入栏上方。聚焦期间属于键盘场景，
      // 忽略 onResize 的高度覆盖，由键盘高度逻辑（watch/focus-poll）负责。
      if (this.inputFocused) {
        this.measureScrollGeometry();
        return;
      }
      try {
        const win = (uni.getWindowInfo && uni.getWindowInfo()) || uni.getSystemInfoSync() || {};
        if (win.windowHeight) this.pageHeight = win.windowHeight;
      } catch (e) {}
      this.measureScrollGeometry();
    },
    onReady() {
      // 获取 scroll-view 可视高度，用于“是否贴底”判定及内容层最小高度（消息少时贴底）
      this.measureScrollGeometry();
      // 首屏渲染稳定后，若未读 @我 消息已在屏内则自动清除（对齐微信「进入会话且 @我 消息可见即清」）
      setTimeout(() => this.checkAndAutoClearAtMe(), 500);
    },
  beforeUnmount() {
    clearTimeout(this._stabilizeTimer);
    clearTimeout(this._sendScrollTimer);
    clearTimeout(this._suppressBlurTimer);
    clearTimeout(this._kbdMeasureTimer);
    clearTimeout(this._kbdPollTimer);
    clearTimeout(this._iosProbeTimer);
    // 语音播放器是全局单例，不会随气泡组件销毁而停止，离开会话需显式停止，
    // 否则退出聊天页后语音仍在播（旧实现由组件 beforeUnmount destroy ctx 兜底）
    voiceAudio.stop();
    this.$store.dispatch('im/leaveConversation', this.convId);
  },
  methods: {
    // App 端「沉浸全屏」开关：隐藏 / 恢复系统状态栏（plus.navigator.setFullscreen 全屏模式下
    // 系统状态栏不显示）。用于视频弹层：视频铺满全屏会与状态栏内容相互遮挡。
    //
    // 重要：这是「应用级」全局状态，不是页面级 —— 一旦漏恢复，整个 App 之后都没有状态栏
    //（连切到别的页面也消失）。因此除 videoUrl watcher 的正常进出外，
    // 还必须在 onUnload（页面销毁）兜底恢复一次。
    _setFullscreen(on) {
      // #ifdef APP-PLUS
      try {
        plus.navigator.setFullscreen(!!on);
      } catch (e) {}
      // #endif
    },
    // Android：屏蔽/恢复输入框系统长按菜单（仿微信，配合 chat-input 的自绘菜单）。
    // 传 restore=true 表示恢复系统菜单；屏蔽由聊天页 onShow 触发。
    setSystemInputMenu(restore) {
      // #ifdef APP-PLUS
      try {
        const plat = (uni.getSystemInfoSync().platform || '');
        if (plat !== 'android') return;
        const plugin = uni.requireNativePlugin('KeepAlivePlugin');
        // 诊断：基座未重打时 disableInputMenu 不存在，屏蔽静默失效（键盘/菜单异常先看这条）
        if (plugin && plugin.disableInputMenu) plugin.disableInputMenu(!restore);
      } catch (e) {}
      // #endif
    },
    // 测量 scroll-view 几何：用于贴底判定 + 给消息内容层设 min-height（内容少时贴底对齐）
    measureScrollGeometry() {
      this.$nextTick(() => {
        uni.createSelectorQuery().in(this).select('.msg-scroll').boundingClientRect((rect) => {
          if (!rect) return;
          this._scrollH = rect.height || 0;
          this.scrollViewHeight = rect.height || 0;
        }).exec();
      });
    },
    // 微信式时间条：首条消息、或与上一条间隔 >= 5 分钟时显示
    shouldShowTime(i) {
      const cur = this.messages[i];
      if (!cur || !cur.create_time) return false;
      if (i === 0) return true;
      const prev = this.messages[i - 1];
      if (!prev || !prev.create_time) return true;
      return fmt.normMs(cur.create_time) - fmt.normMs(prev.create_time) >= 5 * 60 * 1000;
    },
    chatTimeOf(m) {
      return fmt.formatChatTime(m.create_time);
    },
    onPageTouchMove(e) {
      // 阻止横向滑动，允许纵向滚动
      if (e.touches && e.touches.length === 1) {
        const touch = e.touches[0];
        if (this._lastTouchX !== undefined) {
          const deltaX = touch.clientX - this._lastTouchX;
          const deltaY = touch.clientY - this._lastTouchY;
          // 如果横向滑动幅度大于纵向，阻止默认行为
          if (Math.abs(deltaX) > Math.abs(deltaY) && Math.abs(deltaX) > 10) {
            e.preventDefault();
          }
        }
        this._lastTouchX = touch.clientX;
        this._lastTouchY = touch.clientY;
      }
    },
    onScroll(e) {
      const d = e.detail || {};
      const h = this._scrollH || 0;
      const nowBottom = (d.scrollHeight || 0) - (d.scrollTop || 0) - h < 80;
      if (nowBottom && !this.atBottom) {
        // 用户滚回底部：清除“N 条新消息”提示
        this.newMsgCount = 0;
        // 滚到底部即视为已读位置，隐藏未读分界线（微信式：分界线只在进入瞬间定位，之后不再显示）
        this.showUnreadDivider = false;
      }
      this.atBottom = nowBottom;
      // 用户滚动消息区（非程序化滚动）时释放输入焦点：APP 原生 scroll-view 的 touchstart
      // 不触发，故改用 scroll 事件；_suppressBlur 排除“发送/点新消息后滚到底部”等程序化滚动，保留键盘。
      if (this.inputFocused && !this._suppressBlur) {
        this.inputFocused = false;
        if (this.$refs.chatInput && this.$refs.chatInput.blur) this.$refs.chatInput.blur();
      }
      // 首屏精确揭示：设锚点后监听滚动，一旦滚到接近底部立即移除遮罩（替代固定死等）
      if (this._pendingReveal && nowBottom) this._revealNow();
      // 微信式：接近顶部即自动续加载更早消息（无需滚到最顶），加载后顶部锚定保持位置
      // 增加500ms冷却期：loadMore锚定滚动完成后短时间内忽略scroll事件，防止scrollTop<120时重复触发
      const now = Date.now();
      // 定位到指定消息期间（_locating）不自动续加载：顶部插入历史消息会让被定位消息下移，导致定位跳动/闪屏
      if (!this._locating && (d.scrollTop || 0) < 120 && this.historyHasMore && !this.loadingOlder && this._allowAutoLoad && (now - this._lastLoadMoreEnd > 500)) {
        this.onPullOlder();
      }
    },
    // 首屏遮罩精确移除：滚动到接近底部（或兜底超时）时调用一次，避免固定死等
    _revealNow() {
      if (!this._pendingReveal) return;
      this._pendingReveal = false;
      if (this.uiReady) return;
      this.uiReady = true;
      this.migrateAtMeBaseline();
      this.animateScroll = true;
      this.ready = true;
      this._allowAutoLoad = false;
      setTimeout(() => { this._allowAutoLoad = true; }, 400);
    },
    // 滚到底部：把锚点设到最新一条消息。
    // 先清空再恢复锚点，强制 scroll-into-view 重新触发（即使锚点 id 未变也会重排）。
    // 这能抵消“发送消息后键盘先收起再弹起”造成的布局高度变化——scroll-into-view 只在
    // bottomId 变化时触发一次，若只在消息入列时滚一次，新消息会被之后的键盘布局变化遮挡。
    // 抑制“滚动即失焦”：程序化滚动（发送/新消息/首屏定位/输入框高度变化）期间不释放焦点，
    // 保留输入法。多处会同时触发（发送滚动 + 高度变化 + 键盘高度变化），窗口取【最长】，
    // 否则短窗口会把长窗口覆盖掉 → 抑制提前失效 → 键盘被误收。
    _suppressScrollBlur(ms) {
      if (!ms || ms <= 0) return;
      const until = Date.now() + ms;
      if (this._suppressBlur && this._suppressBlurUntil >= until) return; // 已有更长的窗口
      this._suppressBlurUntil = until;
      this._suppressBlur = true;
      clearTimeout(this._suppressBlurTimer);
      this._suppressBlurTimer = setTimeout(() => {
        this._suppressBlur = false;
        this._suppressBlurUntil = 0;
      }, ms);
    },
    scrollToBottom(animate = false, suppressMs = 250) {
      // suppressMs：抑制窗口时长。发送等场景用较长窗口覆盖动画与布局重排；新消息自动跟随
      // 用短窗口，避免连续消息反复重置导致用户手动滚动无法失焦。
      if (suppressMs > 0) {
        this._suppressScrollBlur(suppressMs);
      }
      this.animateScroll = !!animate;
      this.atBottom = true;
      this.showUnreadDivider = false; // 跳到底部即隐藏未读分界线
      // 锚定到内容末尾的固定占位元素 #msg-bottom（而不是最后一条消息）：
      //  - 最后一条消息「已部分可见」时，原生会判定无需滚动 → 最新消息停在输入栏下方只露一点；
      //  - #msg-bottom 在最底部，滚到它所需 scrollTop 必然超过上限，会被原生 clamp 到最大值
      //    → 正好到底；到底时它已可见则不滚动；内容不超一屏时同样不滚动（消息少时贴顶）。
      this.bottomId = '';
      this.$nextTick(() => { this.bottomId = 'msg-bottom'; });
    },
    // 发送消息后滚动到底部：布局高度在首次滚动后才稳定，故立即滚一次，并在 250ms 后再钉
    // 一次，确保新消息不被输入框遮挡。suppressMs 同时用于两次滚动的“滚动不失焦”窗口：
    // 发送场景传更长窗口，覆盖消息入列 + 布局重排 + 图片加载等全部后续 scroll 事件，
    // 避免抑制窗口过期后 onScroll 把键盘收掉（微信行为：发送后键盘常驻）。
    scrollToBottomSoon(suppressMs = 250) {
      this.scrollToBottom(false, suppressMs);
      clearTimeout(this._sendScrollTimer);
      this._sendScrollTimer = setTimeout(() => {
        if (!this.atBottom) return;
        // 二次钉底：等布局稳定后重新锚定一次（#msg-bottom 占位元素）
        this.scrollToBottom(false, suppressMs);
      }, 250);
    },

    // 进入会话时的首次定位（实现见 loadAvatars 内联逻辑）：
    // - 有未读：锚定到第一条未读消息（分界线），并展示“以下消息未读”提示
    // - 无未读：回到消息最底部
    // 进入定位使用 animate=false（无动画），避免进入时用户感受到滚屏/闪屏。
    // 把当前消息列表全部标记为“已见”（进入定位阶段使用，不参与新消息计数）
    _syncSeen(list) {
      for (const m of list) {
        if (m.client_msg_id) this._seenMsgIds[m.client_msg_id] = 1;
        if (m.msg_id) this._seenMid[m.msg_id] = 1;
      }
      this._prevLen = list.length;
      this._prevLastTime = list.length ? (list[list.length - 1].create_time || 0) : 0;
    },
    // 布局稳定后强制重新钉一次：先清空锚点再还原，使 scroll-into-view 重新触发，
    // 抵消头像/图片异步加载造成的高度变化导致的偶发跳屏（无动画，用户无感）。
    // 仅在贴底时执行：若用户已在浏览历史（非贴底），重锚会把视图强行拉回底部造成跳屏。
    stabilizeScroll() {
      if (!this.ready) return;
      if (!this.atBottom) return; // 非贴底时不干预，避免打断用户浏览历史
      // 重新锚定到底部占位元素（clear-then-set 保证 scroll-into-view 必然重新触发），
      // 抵消图片/视频异步加载造成的高度变化导致的偶发跳屏。仅在贴底时执行。
      this.animateScroll = false;
      this.bottomId = '';
      this.$nextTick(() => { this.bottomId = 'msg-bottom'; });
    },
    // 点击“N 条新消息”提示：清空计数并平滑跳到底部（微信式）
    onTapNewMsg() {
      this.newMsgCount = 0;
      this.scrollToBottom(true);
    },
    // 统一返回：会话详情的返回一律回到会话列表（商信 tab）。
    // - 上一页是会话列表（pages/im/index）：正常 navigateBack（保留原栈、手势自然回退）；
    // - 从「新的朋友」等其它页面进入：switchTab 切回商信 tab（关闭中间页），
    //   保证无论从哪进入聊天，返回（导航栏箭头 / Android 返回键 / iOS 侧滑）都回到会话列表。
    _goBackToConvList() {
      if (this._backing) return;
      const pages = getCurrentPages();
      const prev = pages.length > 1 ? pages[pages.length - 2] : null;
      const fromList = !!(prev && prev.route === 'pages/im/index');
      this._backing = true;
      if (fromList) {
        uni.navigateBack();
      } else {
        uni.switchTab({ url: '/pages/im/index' });
      }
    },
    // 返回/离开会话前同步清理输入框原生状态（菜单 IME hook/焦点/键盘），
    // 防止泄漏到会话列表或下个会话导致自动弹键盘（对齐微信：离开即干净收起）。
    _cleanupBeforeLeave() {
      const ci = this.$refs.chatInput;
      if (ci && ci.forceCleanup) ci.forceCleanup();
    },
    goBack() {
      this._cleanupBeforeLeave();
      this._goBackToConvList();
    },
    // 页面级返回拦截（App 端）：Android 实体返回键（from=backbutton）与 iOS 侧滑返回（from=navigateBack）
    // 统一收口到 _goBackToConvList，与导航栏返回箭头行为完全一致，避免手势返回走默认栈导致
    // 回到「新的朋友」等中间页而不是会话列表。
    onBackPress(e) {
      // 视频播放中：返回键/侧滑只关闭视频，不退出会话。
      // 关闭按钮是唯一返回入口，若此时走默认返回会直接离开聊天页（视频随之销毁），
      // 用户感知是"没返回聊天界面而是退出了"。
      if (this.videoUrl) {
        this.closeVideo();
        return true;
      }
      // 我们主动 navigateBack 时放行（否则会阻止自己的返回）
      if (this._backing) return false;
      const from = e && e.from;
      if (from !== 'backbutton' && from !== 'navigateBack') return false;
      this._cleanupBeforeLeave();
      this._goBackToConvList();
      return true; // 拦截默认返回，由 _goBackToConvList 自行导航
    },
    // 拉取本会话发言者头像与昵称映射，按 userId 建索引写入 avatarMap / nickMap：
    // - 群聊：从群成员列表取各成员头像与昵称（成员接口需后端返回 avatar_url/nickname）
    // - 自己：从当前登录用户信息取头像，并把 user_id 回写 myUid（响应式，驱动 messages computed 重算 is_self）
    // - 单聊：对端头像取自会话头像(conversationById)，昵称取自会话标题
    async loadAvatars() {
      try {
        // fetchMe 已加进程内/ storage 缓存：非首次进聊天页直接命中，不再发网络、不再阻塞首屏；
        // 首次进入仍发一次请求并落缓存，但 myUid 已用 storage 在 onLoad 同步预热，此处仅补 myAvatar。
        const me = await user.fetchMe();
        if (me && me.user_id) {
          this.setAvatar(me.user_id, me.avatar);
          // 回写响应式 myUid：触发 messages computed 重算 is_self（修复左右归属缓存锁死）
          // fetchMe 内部已写 im_user_id 到 storage，但 storage 非响应式，必须同步到 data 才能驱动 computed
          this.myUid = String(me.user_id);
        }
      } catch (e) {}
      if (this.convType === CONV_GROUP) {
        // 首屏只等「本地库预热」（毫秒级），立即解锁聊天界面；
        // 网络补偿（fetchGroupMembers + 回写库）改为后台 fire-and-forget，不阻塞首屏：
        // 本地有缓存时首屏昵称/头像即正确；本地为空（新设备/首进群）先显示裸 id，网络回来响应式补正。
        await this.reloadGroupMembers();
        // 后台补偿：页面存活期间异步拉取最新成员并落库（用 _alive 守卫防销毁后写内存）
        if (this._alive !== false) {
          this._refreshGroupMembersRemote().catch(() => {});
        }
      } else {
        const peer = this.targetId || messageJs.peerIdOf(this.convId) || this.convId;
        const conv = this.conversationById(this.convId);
        if (conv && conv.avatar) this.setAvatar(peer, conv.avatar);
        // 单聊：把对端昵称也写入 nickMap（取自会话标题），补全 from_nickname
        if (conv && conv.title) {
          this.nickMap = Object.assign({}, this.nickMap, { [String(peer)]: String(conv.title) });
        }
      }
    },
    // 拉取群成员并刷新标题人数/昵称映射/头像缓存。
    // 首屏路径（loadAvatars 内）只做「阶段一本地库预热」并立即返回，不再 await 网络，
    // 以毫秒级解锁聊天界面；最新成员由 _refreshGroupMembersRemote 后台补偿（不阻塞首屏）。
    async reloadGroupMembers() {
      if (this.convType !== CONV_GROUP || !this.sendId) return;
      // 阶段一：本地库预热（秒开关键，先于网络填充 nickMap/avatarMap）
      let local = [];
      try { local = (await db.getGroupMembers(this.sendId)) || []; } catch (e) {}
      if (local.length) {
        this._rawMembers = local;
        this._applyGroupMembers(local);
      }
    },
    // 后台网络补偿 + 回写库（不进首屏 Promise.all，fire-and-forget）：
    // 拉到最新成员后覆盖式刷新内存与本地库，下次进群本地预热即最新。
    // 用 _alive 守卫：页面销毁后不再写内存，避免无意义操作。
    async _refreshGroupMembersRemote() {
      if (this.convType !== CONV_GROUP || !this.sendId || this._alive === false) return;
      try {
        const raw = await group.fetchGroupMembers(this.sendId);
        if (this._alive === false) return;
        // 拉取「我」在该群的群名片（群昵称），写入 store 供归一化与跨页同步；
        // 即使失败也不影响成员列表展示。GET 未设置时回退个人昵称，需与成员列表个人昵称比较
        // 以识别「未设置」（避免把个人昵称误当作已设置的群名片）。
        const meKey = messageJs.stripUidPrefix(this.myUid);
        if (meKey) {
          const self = (raw || []).find((m) => messageJs.stripUidPrefix(m.user_id) === meKey);
          if (self) {
            try {
              const card = await group.fetchMemberCard(this.sendId, self.user_id);
              const personal = self.nickname || '';
              const effective = card && card !== personal ? card : '';
              this.$store.commit('im/SET_MY_GROUP_CARD', { groupId: this.sendId, nickname: effective });
            } catch (e) {}
          }
        }
        const members = this._normalizeMembers(raw);
        this._applyGroupMembers(members);
        // 缓存原始成员（个人昵称），供群名片变更时重算展示名
        this._rawMembers = raw;
        // 批量落库（仅变更才写，事务原子执行）；以 sendId 与 convId 双 key 缓存（兼容 conv_xxx / grp_xxx）
        try { await db.batchUpsertGroupMembers(this.sendId, members); } catch (e) {}
        if (this.convId && this.convId !== this.sendId) {
          try { await db.batchUpsertGroupMembers(this.convId, members); } catch (e) {}
        }
      } catch (e) {}
    },
    // 群成员昵称统一套用「好友备注 > 群备注(群名片) > 昵称」归一化（复用全局 displayNameWith）：
    // 备注优先；其次为该成员在群内的群名片（前端目前已知「我」的群名片，取 store.myGroupCards）；
    // 未设置群名片时降级为原昵称。在此处一次性覆盖 nickname，使下游（消息气泡、@ 选择、群通话选人）一致显示。
    _normalizeMembers(raw) {
      const remarkMap = displayNameJs.buildRemarkMap(this.friends);
      const meKey = messageJs.stripUidPrefix(this.myUid);
      const groupCardMap = {};
      if (meKey && this.myGroupCard) groupCardMap[meKey] = this.myGroupCard;
      return (raw || []).map((mem) => Object.assign({}, mem, {
        nickname: displayNameJs.displayNameWith(remarkMap, mem.user_id, mem.nickname, mem.user_id, groupCardMap),
      }));
    },
    // 把成员数组写入内存：members / 群人数 / store.groupMembers / nickMap / avatarMap
    _applyGroupMembers(members) {
      if (!members || !members.length) return;
      this.members = members;
      // 群列表可能尚未加载完成（fetchGroups 异步），用实际成员数兜底刷新标题群人数
      this.memberCount = members.length;
      // 缓存群成员到 store，供会话列表预览把 @user_id 映射为群成员昵称（映射不到时保持 @user_id）。
      // 同时以 sendId(真实群 id) 与当前 convId 两个 key 缓存，兼容不同会话 id 形态（conv_xxx / grp_xxx）
      this.$store.commit('im/SET_GROUP_MEMBERS', { groupId: this.sendId, members });
      if (this.convId) this.$store.commit('im/SET_GROUP_MEMBERS', { groupId: this.convId, members });
      // 构建 user_id -> nickname 映射（响应式）：messages computed 据此补全 from_nickname，
      // 修复群聊气泡显示裸 from_user_id 的问题。
      // 用 Object.assign({}, ...) 生成新对象，确保引用变化触发 computed 重算与 memo 失效。
      const nextNick = {};
      members.forEach((mem) => {
        if (mem.user_id) {
          this.setAvatar(mem.user_id, mem.avatar);
          // 昵称优先 nickname，缺失则留空（msg-bubble 会回退到 from_user_id）
          if (mem.nickname) nextNick[String(mem.user_id)] = String(mem.nickname);
        }
      });
      this.nickMap = nextNick;
    },
    // 写入并触发响应式更新（重新赋值整个对象）
    setAvatar(uid, avatar) {
      if (!uid) return;
      this.avatarMap = Object.assign({}, this.avatarMap, { [uid]: avatar || '' });
    },
    onMore() {
      if (this.convType === CONV_GROUP) {
        // 群资料页需要真实群 id（grp_xxx），用 sendId 而非会话 id（conv_xxx）
        uni.navigateTo({ url: `/pages/im/group-info?groupId=${this.sendId}` });
      } else {
        // 从会话列表进入时只带了 convId（形如 single_a_b）、没有 targetId，
        // 需反解出对端裸 uid 作为 friendId，否则资料页按 friend_id 查找会失败显示错误
        const peer = this.targetId || messageJs.peerIdOf(this.convId) || this.convId;
        uni.navigateTo({ url: `/pages/im/friend-info?friendId=${peer}` });
      }
    },

    // ============ 音视频通话入口 ============
    // chat-input「+」面板与标题栏按钮共用此入口；单聊直接拨打，群聊先选成员
    onChatInputCall(type) {
      if (this.convType === CONV_GROUP) this.openGroupCallPicker(type);
      else this.startSingleCall(type);
    },
    startSingleCall(type) {
      // 兜底解析对端 id（与 onMore 一致）：会话列表进入时可能只有 convId 没有 targetId
      const peer = this.targetId || (messageJs.peerIdOf ? messageJs.peerIdOf(this.convId) : this.convId);
      getCallManager().startCall({
        convType: CONV_SINGLE,
        callType: type,
        convId: this.convId,
        targetId: peer,
        peerId: peer,
        peerName: this.title,
      });
    },
    openGroupCallPicker(type) {
      this.callPickerType = type;
      // 去重：同一用户可能因 user_ 前缀差异在 members 里出现多次
      const seen = new Set();
      this.callPickerList = (this.members || [])
        .filter((m) => {
          const k = messageJs.stripUidPrefix(m.user_id);
          if (seen.has(k)) return false;
          seen.add(k);
          return true;
        })
        .map((m) => ({
          friend_id: m.user_id,
          nickname: m.nickname || m.user_id,
          avatar: m.avatar || '',
        }));
      // 强制选中自己：发起者必须在通话中，且不可取消
      const myIdNorm = messageJs.stripUidPrefix(this.$store.state.im.imUserId || messageJs.myId() || '');
      const me = (this.members || []).find((m) => messageJs.stripUidPrefix(m.user_id) === myIdNorm);
      this.callPickerForcedKeys = me ? [me.user_id] : [];
      this.callPickerVisible = true;
    },
    onGroupCallConfirm(selected) {
      this.callPickerVisible = false;
      if (!selected || !selected.length) return;
      const invitees = selected.map((s) => s.friend_id);
      getCallManager().startCall({
        convType: CONV_GROUP,
        callType: this.callPickerType,
        convId: this.convId,
        groupId: this.sendId,
        invitees,
        peerName: this.title,
      });
    },
    onAvatar(m) {
      if (m.from_user_id) {
        uni.navigateTo({ url: `/pages/im/friend-info?friendId=${m.from_user_id}` });
      }
    },
    // 群聊长按他人头像：直接在输入框插入 @该成员（对齐微信：长按头像快速 @人）
    onAvatarLongPress(m) {
      if (this.convType !== CONV_GROUP) return;
      if (!m || !m.from_user_id) return;
      // 从群成员列表找该发言人的昵称（昵称优先于 user_id；找不到则退化为 user_id，发送时按 @user_id 解析）
      const pid = (m.from_user_id || '').replace(/^user_/, '');
      const member = (this.members || []).find((mm) => mm && mm.user_id && mm.user_id.replace(/^user_/, '') === pid);
      const target = member || { user_id: m.from_user_id, nickname: m.from_nickname || '' };
      if (this.$refs.chatInput && this.$refs.chatInput.insertAtMember) {
        this.$refs.chatInput.insertAtMember(target);
      }
    },
    // 输入框聚焦：把最新消息滚动到输入框上方（微信式）
    onInputFocus() {
      this.inputFocused = true;
      // 抑制窗口取 400ms：覆盖键盘弹起动画期间由布局变化引发的 scroll，避免刚聚焦就被
      // onScroll 判成“用户滚动”而收掉键盘。
      this.scrollToBottomSoon(400);
      // 兜底：部分旧 Android（小米9）在 adjustResize 下不触发 keyboard-height-change 事件，
      // watch(keyboardHeight) 无法压缩页面高度，消息区底部会落在键盘区域被遮挡。
      // 键盘弹起动画结束后量输入栏（fixed bottom:0）的 bottom 压缩页面。
      // H5 浏览器键盘不收缩视口，无需此压缩。
      clearTimeout(this._kbdPollTimer);
      this._kbdPollTimer = setTimeout(() => {
        if (!this.$refs.chatInput) return;
        if (this.manualPad) return;
        uni.createSelectorQuery().in(this.$refs.chatInput).select('.chat-input-wrapper')
          .boundingClientRect((r) => {
            const vb = r && r.bottom;
            if (vb && this._baseWinH && vb < this._baseWinH) {
              this.pageHeight = vb;
              this.measureScrollGeometry();
            }
          }).exec();
      }, 400);
    },
    // 输入框失焦：同步聚焦状态（程序化失焦/系统收起键盘时）
    onInputBlur() {
      this.inputFocused = false;
      // 键盘收起：APP 端 adjustResize 恢复基础页面高度（兜底小米9）；
      // H5 浏览器键盘不收缩视口，页面高度不变，无需恢复。
      clearTimeout(this._kbdPollTimer);
      if (!this.manualPad && this._baseWinH && this.pageHeight !== this._baseWinH) {
        this.pageHeight = this._baseWinH;
        this.measureScrollGeometry();
      }
    },
    // 输入栏高度变化：预留底部空间，避免 fixed 输入栏遮挡消息
    onInputHeightChange(h) {
      const prev = this.inputHeight;
      this.inputHeight = h || 0;
      // 换行/删行导致输入栏高度变化时，消息区（msgAreaStyle.paddingBottom）会重排并产生
      // scroll 事件；此时若被 onScroll 的“滚动即失焦”命中，会调用 chatInput.blur() 收起
      // 键盘且不再恢复（Android「删字减到少一行、输入框变矮时键盘被收」的根因）。
      // 布局重排期间短暂抑制“滚动失焦”，用户真正拖动消息区滚动时仍会正常收键盘。
      if (this.inputFocused && prev !== this.inputHeight) {
        this._suppressScrollBlur(400);
      }
      // 输入栏变高（表情/加号面板展开、输入框换行）会同步抬高 msgAreaStyle 的底部留白，
      // 压缩 scroll-view 的可视高度。此时 scrollTop 不变，最新消息就被裁到可视区之外，
      // 表现为“点开表情/加号后最新消息看不见”。键盘路径已有滚动兜底，面板路径在此补齐。
      if (this.atBottom && this.inputHeight > prev) {
        this.scrollToBottomSoon(400);
      }
    },
    // 键盘高度变化：拿到高度后更新消息区底部留白（msgAreaStyle = 键盘高 + 输入栏高）；
    // 键盘弹起且当前贴底时滚到底部，使最新消息停在输入框上方
    onInputKeyboardHeightChange(h) {
      this.keyboardHeight = h || 0;
      // 键盘弹起/高度变化会引发消息区重排 + 滚动；抑制“滚动失焦”窗口取 400ms 覆盖动画，
      // 避免键盘刚弹起就被 onScroll 收掉。
      if (this.keyboardHeight > 0 && this.atBottom) this.scrollToBottomSoon(400);
      // 键盘动画结束后再重测一次 scroll-view 高度，确保 flex-end 贴底与贴底判定准确
      clearTimeout(this._kbdMeasureTimer);
      this._kbdMeasureTimer = setTimeout(() => this.measureScrollGeometry(), 300);
    },
    // 表情/加号面板展开：无条件滚到底展示最新消息（对齐微信）。
    // 与「输入框换行变高」不同，面板展开是用户的显式意图，即使当时正在浏览历史也应回到最新一条。
    onPanelOpen() {
      this.atBottom = true;
      this.scrollToBottomSoon(400);
    },
    onSendText(payload) {
      const text = typeof payload === 'string' ? payload : (payload && payload.text);
      const atUsers = (payload && payload.atUsers) || [];
      if (!text) return;
      this.$store.dispatch('im/sendText', {
        convId: this.convId,
        sendId: this.sendId,
        convType: this.convType,
        text,
        quote: this.quote || null,
        atUsers,
      });
      this.quote = null;
      // 发送场景：抑制“滚动失焦”取长窗口（900ms），覆盖消息入列 + 布局重排 + 滚动动画，
      // 保证键盘全程不收（微信行为：发消息后键盘常驻、不失焦）。
      this.scrollToBottomSoon(900);
    },
    // 撤回后“重新编辑”：把某条被撤回消息（含 @/@引用）整体还原回输入框。
    // 直接从消息体还原（content_json 在撤回时已保留），支持撤回多条后任选一条编辑。
    // wire(@user_id/@all) → 展示态(@昵称/@所有人)，与聊天气泡渲染一致；引用条一并恢复。
    onReEditRecall(msg) {
      if (!msg) return;
      const cj = msg.content_json || {};
      const display = this.wireToDisplay(cj.text || '');
      this.quote = (cj.quote && cj.quote.id) ? cj.quote : null; // 原消息带引用则恢复引用条
      this.$nextTick(() => {
        if (this.$refs.chatInput && this.$refs.chatInput.restoreText) {
          this.$refs.chatInput.restoreText(display);
        }
        this.scrollToBottomSoon();
      });
    },
    // wire(@user_id/@all) → 展示态(@昵称/@所有人)；群成员缺失时保留 @user_id 兜底。
    wireToDisplay(text) {
      if (!text) return text;
      const map = {};
      (this.members || []).forEach((m) => { if (m.user_id) map[m.user_id] = m.nickname || m.user_id; });
      return String(text).replace(/@([\w][\w.-]*)/g, (full, id) => {
        if (/^all$/i.test(id)) return '@所有人';
        const nick = map[id];
        return nick ? '@' + nick : full;
      });
    },
    onSendImage(payload) {
      const path = typeof payload === 'string' ? payload : payload.path;
      const extra = (typeof payload === 'object' && payload) ? { width: payload.width || 0, height: payload.height || 0 } : {};
      this.$store.dispatch('im/sendMedia', {
        convId: this.convId,
        sendId: this.sendId,
        convType: this.convType,
        msgType: MSG_TYPE.IMAGE,
        filePath: path,
        quote: this.quote || null,
        extra,
      });
      this.quote = null;
      this.scrollToBottomSoon();
    },
    onSendVideo(payload) {
				this.$store.dispatch('im/sendMedia', {
					convId: this.convId,
					sendId: this.sendId,
					convType: this.convType,
					msgType: MSG_TYPE.VIDEO,
					filePath: payload.path,
					quote: this.quote || null,
					extra: {
						thumbnail: payload.cover,
						duration: payload.duration,
						size: payload.size,
						width: payload.width || 0,
						height: payload.height || 0,
					},
				});
      this.quote = null;
      this.scrollToBottomSoon();
    },
    onSendVoice(payload) {
      // duration 需放入 extra，由 sendMedia 合并进 content_json（放顶层会被 sendMedia 忽略导致语音时长丢失）
				this.$store.dispatch('im/sendMedia', {
					convId: this.convId,
					sendId: this.sendId,
					convType: this.convType,
					msgType: MSG_TYPE.VOICE,
					filePath: payload.path,
					quote: this.quote || null,
					extra: { duration: payload.duration },
				});
      this.quote = null;
      this.scrollToBottomSoon();
    },
    onSendFile(payload) {
      const cid = payload.cid || ('cm' + Date.now() + Math.random().toString(36).slice(2, 8));
      this.$store.dispatch('im/sendMedia', {
        convId: this.convId,
        sendId: this.sendId,
        convType: this.convType,
        msgType: MSG_TYPE.FILE,
        filePath: payload.path,
        clientMsgId: cid,
        quote: this.quote || null,
        extra: { name: payload.name, size: payload.size },
      });
      this.quote = null;
      this.scrollToBottomSoon();
    },
    // 选文件即预创建“发送中”气泡（复制阶段进度回填），保证“复制+上传”进度同一气泡
    onCreateSendingFile({ cid, name, size }) {
      const content = { name: name || '', size: size || 0 };
      const msg = {
        client_msg_id: cid,
        conv_id: this.convId,
        conv_type: this.convType,
        from_user_id: this.sendId,
        msg_type: MSG_TYPE.FILE,
        content_json: content,
        is_self: 1,
        status: MSG_STATUS.SENDING,
        progress: 0,
        seq: 0,
        create_time: Date.now(),
        is_read: 1,
      };
      this.$store.commit('APPEND_MESSAGE', { convId: this.convId, msg });
      this.scrollToBottomSoon();
    },
    onUpdateFileProgress({ cid, pct }) {
      this.$store.commit('UPDATE_MESSAGE', {
        convId: this.convId,
        msg: { client_msg_id: cid, progress: pct },
      });
    },
    // 复制阶段失败/用户取消且气泡已创建：撤回该预创建气泡
    onCancelSendingFile({ cid }) {
      this.$store.commit('REMOVE_MESSAGE', { convId: this.convId, clientMsgId: cid });
    },
    // 是否仍在撤回窗口内：仅自己发送且已落地的消息可撤回；超过窗口不显示撤回按钮（服务端仍会以 50003 兜底）
    canRecall(msg) {
      if (!msg || msg.is_self !== 1 || !msg.msg_id) return false;
      const t = Number(msg.create_time) || 0;
      if (!t) return true; // 无时间信息则放行，交由服务端裁决
      return Date.now() - t <= this.recallWindowMs;
    },
    onLongPress(msg, e) {

      this.activeMsg = msg;
      this.menuX = this.menuPoint(e).x;
      this.menuY = this.menuPoint(e).y;
      const acts = [];
      if (msg.msg_type === MSG_TYPE.TEXT) acts.push({ key: 'copy', label: '复制' });
      if (msg.is_self === 1) {
        // 仅当消息已落地（有服务端 msg_id）且在撤回窗口内才允许撤回；超时由服务端 50003 兜底
        if (msg.msg_id && this.canRecall(msg)) acts.push({ key: 'recall', label: '撤回' });
        //acts.push({ key: 'delete', label: '删除', color: '#FA5151' });
      }
      acts.push({ key: 'quote', label: '引用' });
      acts.push({ key: 'forward', label: '转发' });
      this.menuActions = acts;
      this.showMenu = true;
    },
    // 点击气泡内「有人@我」提示：定位到 @我 消息并清除列表提醒
    onAtMe() {
      this.locateAtMe();
    },
    // 微信式「有人@我」悬浮定位：定位到第一条未读 @我 消息；若不在已加载内存则翻历史页查找；定位后标记全部已读并清除
    async locateAtMe() {
      const id = this.firstUnreadAtMeMsgId;
      if (id && this.messages.some((m) => m.client_msg_id === id)) {
        this.scrollToMessage(id);
        this.markAtMeRead();
        return;
      }
      if (!this.historyHasMore) {
        if (id) this.scrollToMessage(id);
        else uni.showToast({ title: '未找到@我的消息', icon: 'none' });
        this.markAtMeRead();
        return;
      }
      uni.showLoading({ title: '定位@消息', mask: false });
      try {
        let guard = 0;
        while (this.historyHasMore && guard++ < 100) {
          await this.$store.dispatch('im/loadMoreMessages', { convId: this.convId, convType: this.convType });
          const t = this.firstUnreadAtMeMsgId;
          if (t) {
            this.$nextTick(() => this.scrollToMessage(t));
            break;
          }
        }
        if (!this.firstUnreadAtMeMsgId) uni.showToast({ title: '未找到@我的消息', icon: 'none' });
      } catch (e) {
        uni.showToast({ title: '定位失败', icon: 'none' });
      } finally {
        uni.hideLoading();
        this.markAtMeRead();
      }
    },
    // 将本会话内已加载到的 @我 消息全部标记为已读：以最大 seq 作为已读截止，清除列表 @我 标记与悬浮条（微信式看过即清）
    markAtMeRead() {
      const readSeq = this.atMeList.reduce((mx, m) => Math.max(mx, m.seq || 0), 0);
      this.$store.dispatch('im/clearConvAtMe', { convId: this.convId, readSeq });
    },
    // 历史基线迁移：进入会话、首屏历史加载完成后，对「at_me_read_seq 仍为 0（从未初始化）」的会话，
    // 把历史已加载的 @我 消息全部视为已读（read_seq = 最大 seq），避免旧会话历史 @我 全部复活为未读计数。
    // 关键：只更新 read_seq，绝不点亮 at_me —— 是否有未读 @我 以权威标记 at_me 为准（列表与悬浮条一致），
    // 因此刷新页面后列表不显示 @我 时，进入会话也不会闪现悬浮。进入之后实时到达的 @我（at_me 由推送置 1）仍正常显示与计数。
    migrateAtMeBaseline() {
      const conv = this.conversationById(this.convId);
      if (!conv || conv.at_me_read_seq) return; // 已初始化过则不覆盖（避免清掉用户真实未读进度）
      if (!this.atMeList.length) return;
      const maxSeq = this.atMeList.reduce((mx, m) => Math.max(mx, m.seq || 0), 0);
      this.$store.dispatch('im/setAtMeReadSeq', { convId: this.convId, readSeq: maxSeq });
    },
    // 对齐微信：进入会话后若最早的未读 @我 消息已在屏幕可视区内（无需滚动即可看到），自动标记已读并清除悬浮条（不滚动、不打扰）
    checkAndAutoClearAtMe() {
      const id = this.firstUnreadAtMeMsgId;
      if (!id || !this.messages.some((m) => m.client_msg_id === id)) return;
      const q = uni.createSelectorQuery().in(this);
      q.select('.msg-scroll').boundingClientRect();
      q.select('#msg-' + id).boundingClientRect();
      q.exec((res) => {
        const sv = res[0];
        const el = res[1];
        if (!sv || !el) return;
        const visible = el.top >= sv.top - 4 && el.bottom <= sv.top + sv.height + 4;
        if (visible) this.markAtMeRead();
      });
    },
    // 解析长按点的视口坐标（px）：不同端 longpress 事件坐标来源不一致，逐级兜底
    menuPoint(e) {
      // msg-bubble 直接 emit 的 {x, y} 坐标对象（优先，最精确）
      if (e && typeof e.x === 'number' && typeof e.y === 'number') return { x: e.x, y: e.y };
      const t = (e && (e.touches && e.touches[0])) || (e && e.changedTouches && e.changedTouches[0]);
      if (t && typeof t.clientX === 'number') return { x: t.clientX, y: t.clientY };
      if (e && typeof e.clientX === 'number') return { x: e.clientX, y: e.clientY };
      if (e && e.detail && typeof e.detail.x === 'number') return { x: e.detail.x, y: e.detail.y };
      if (this.lastTouch) return this.lastTouch;
      return { x: this.menuX, y: this.menuY };
    },
    onTouchStart(e) {
      const t = e.touches && e.touches[0];
      if (t) this.lastTouch = { x: t.clientX, y: t.clientY };
      // 触摸/滚动消息区：主动收起输入法、释放输入框焦点。否则焦点残留，键盘不收起，
      // 且再次点击输入框时 focus 不再触发，最新消息无法滚出（onInputFocus 只在聚焦时滚到底）。
      if (this.$refs.chatInput && this.$refs.chatInput.blur) this.$refs.chatInput.blur();
    },
    // 把文本中的 @user_id / @all 渲染为 @昵称 / @所有人（与消息气泡 displayText 同源）。
    // 复制消息时用它，使剪贴板内容为昵称形式；粘贴回输入框后才会再次走 @昵称→@user_id 归一化。
    renderAtName(txt) {
      if (!txt) return txt;
      if (!this.members || !this.members.length) return txt;
      const map = {};
      this.members.forEach((mm) => { if (mm.user_id) map[String(mm.user_id)] = mm.nickname || mm.user_id; });
      return String(txt).replace(/@([\w][\w.-]*)/g, (full, id) => {
        if (/^all$/i.test(id)) return '@所有人';
        const nick = map[id];
        return nick ? '@' + nick : full;
      });
    },
    onMenuSelect(a) {
      this.showMenu = false;
      const m = this.activeMsg;
      if (!m) return;
      if (a.key === 'copy') {
        const raw = (m.content_json && m.content_json.text) ? m.content_json.text : '';
        // showToast:false 关掉 uni 默认“内容已复制”，提示统一为“已复制”
        uni.setClipboardData({
          data: this.renderAtName(raw),
          showToast: false,
          success: () => uni.showToast({ title: '已复制', icon: 'none' }),
          fail: () => uni.showToast({ title: '复制失败', icon: 'none' }),
        });
      } else if (a.key === 'recall') {
        this.$store.dispatch('im/recallMessage', { convId: this.convId, clientMsgId: m.client_msg_id });
      } else if (a.key === 'delete') {
        this.$store.dispatch('im/deleteMessage', { convId: this.convId, clientMsgId: m.client_msg_id });
			} else if (a.key === 'quote') {
				const snippet = this.snippetOf(m);
				this.quote = { sender: (m.from_nickname || (m.is_self ? '我' : m.from_user_id) || ''), snippet, id: m.msg_id || m.client_msg_id };
			} else if (a.key === 'forward') {
        uni.navigateTo({
          url: '/pages/im/forward',
          success: (res) => res.eventChannel.emit('forwardMsg', m),
        });
      }
    },
    openConfirm(title, content, okColor, onConfirm) {
      this.confirmCfg = { show: true, title, content, okColor, onConfirm };
    },
    closeConfirm() {
      this.confirmCfg.show = false;
    },
    // 代理：仅当 confirmCfg.onConfirm 为函数时才回调，避免 @confirm 绑定到 null 触发 Vue 警告
    onImConfirm() {
      const fn = this.confirmCfg.onConfirm;
      if (typeof fn === 'function') fn();
    },
    snippetOf(m) {
      const c = m.content_json || {};
      if (m.msg_type === MSG_TYPE.TEXT) return c.text || '';
      if (m.msg_type === MSG_TYPE.IMAGE) return '[图片]';
      if (m.msg_type === MSG_TYPE.VOICE) return '[语音]';
      if (m.msg_type === MSG_TYPE.VIDEO) return '[视频]';
      if (m.msg_type === MSG_TYPE.FILE) return '[文件]';
      if (m.msg_type === MSG_TYPE.EMOJI) return '[动画表情]';
      return '[消息]';
    },
    // 点击引用条：在已加载消息中定位原消息；内存未命中则翻历史页查找；
    // 找到后按消息类型直接预览（图片/视频）或弹窗展示内容（文本/文件/语音等），不再滚动定位（对齐微信新版交互）
    async onQuoteTap(quote, fromMsg) {
      if (!quote || !quote.id) return;
      // 记录点击引用条时所在消息的 id，供「回到引用位置」浮层定位（微信式）
      this.backToQuoteId = (fromMsg && (fromMsg.client_msg_id || fromMsg.msg_id)) || '';
      const match = (mm) => (mm.msg_id && mm.msg_id === quote.id) || (mm.client_msg_id === quote.id);
      let found = this.messages.find(match);
      // 内存未命中：优先用单条消息接口 GET /message/{msg_id} 直接加载原消息（一次请求即得，替代逐页翻历史）；
      // 接口失败才回退翻历史页兜底
      if (!found) {
        uni.showLoading({ title: '加载原消息', mask: false });
        try {
          found = await messageJs.fetchMessage(quote.id);
        } catch (e) { /* 忽略：走兜底 */ }
        if (!found && this.historyHasMore) {
          let guard = 0;
          while (this.historyHasMore && guard++ < 100) {
            await this.$store.dispatch('im/loadMoreMessages', { convId: this.convId, convType: this.convType });
            found = this.messages.find(match);
            if (found) break;
          }
        }
        uni.hideLoading();
      }
      if (!found) { uni.showToast({ title: '原消息已不可见', icon: 'none' }); return; }
      // 接口单条加载的消息缺少昵称，补全后再展示（与 messages computed 的归一化口径一致）
      this.openQuoteDetail(this.decorateApiMsg(found));
    },
    // 单条接口加载的消息补全展示字段：from_nickname（群成员昵称映射）、is_self（对齐 messages computed 归一化）
    decorateApiMsg(m) {
      if (!m) return m;
      const out = Object.assign({}, m);
      const fromUserId = (m.from_user_id && m.from_user_id !== 'undefined') ? String(m.from_user_id) : '';
      const rawNick = (m.from_nickname && m.from_nickname !== 'undefined') ? String(m.from_nickname) : '';
      out.from_nickname = rawNick || (this.nickMap && this.nickMap[fromUserId]) || '';
      if (fromUserId) out.is_self = messageJs.isSelfMsg(fromUserId, this.myUid) ? 1 : 0;
      return out;
    },
    // 打开引用消息：图片/视频直接全屏预览；文件与其余类型弹窗展示内容
    openQuoteDetail(m) {
      const c = m.content_json || {};
      // 兼容旧数据：早期视频复用 FILE 类型（带 cover/thumb/is_video 标记）
      const videoCompat = m.msg_type === MSG_TYPE.FILE && !!(c.cover || c.thumb || c.is_video);
      if (m.msg_type === MSG_TYPE.IMAGE) { this.onPreviewImage(m); return; }
      if (m.msg_type === MSG_TYPE.VIDEO || m.msg_type === MSG_TYPE.SHORT_VIDEO || videoCompat) { this.onTapVideo(m); return; }
      this.quoteDetailMsg = m;
      this.quoteDetailVisible = true;
    },
    // 引用弹窗内的媒体操作：先关闭弹窗，再走常规预览/播放/打开逻辑（微信式：从弹窗直接进入全屏预览）
    onQuotePreview(m) { this.quoteDetailVisible = false; this.onPreviewImage(m); },
    onQuoteVideo(m) { this.quoteDetailVisible = false; this.onTapVideo(m); },
    onQuoteFile(m) { this.quoteDetailVisible = false; this.onTapFile(m); },
    // 全屏详情页点击「定位到聊天位置」：关闭弹窗、滚到被引用消息并高亮，展示右下角「回到引用位置」浮层。
    // 关键：被引用消息可能由单条接口(GET /message/{id})加载、尚未进入 messages 列表——
    // scroll-into-view 只认列表里真实存在的 DOM（msg-{id}），列表里没有该元素时不会滚动。
    // 故先确保目标消息在列表里（不在则翻历史页拉取），再滚动定位。
    async onQuoteLocate(m) {
      this.quoteDetailVisible = false;
      if (!m) return;
      const id = m.client_msg_id || m.msg_id;
      if (!id) return;
      const match = (mm) => (mm.msg_id && mm.msg_id === id) || (mm.client_msg_id === id);
      if (!this.messages.find(match)) {
        // 目标消息不在当前加载列表：逐页翻历史把它加载进列表（与 onQuoteTap 的兜底同源），
        // 否则 scroll-into-view 找不到 DOM 元素、无法定位
        uni.showLoading({ title: '定位原消息', mask: false });
        try {
          let guard = 0;
          while (this.historyHasMore && guard++ < 100) {
            await this.$store.dispatch('im/loadMoreMessages', { convId: this.convId, convType: this.convType });
            if (this.messages.find(match)) break;
          }
        } catch (e) { /* 忽略：找不到走下方提示 */ } finally { uni.hideLoading(); }
        if (!this.messages.find(match)) { uni.showToast({ title: '原消息已不可见', icon: 'none' }); return; }
      }
      this.scrollToMessage(id);
      this.backToQuoteVisible = true;
    },
    // 点击右下角「回到引用位置」：滚回点击引用条时所在消息位置，并隐藏浮层
    onBackToQuote() {
      this.backToQuoteVisible = false;
      if (this.backToQuoteId) this.scrollToMessage(this.backToQuoteId);
    },
    // 滚动到指定消息并短暂高亮。
    // 微信式定位：瞬时跳转（无长距离平滑动画，避免"滚屏严重/闪屏"）+ 高亮引导。
    // 定位期间禁止"接近顶部自动续加载"，防止顶部插入历史消息导致锚定位置跳动。
    scrollToMessage(clientMsgId) {
      this.highlightId = clientMsgId;
      this._locating = true;
      this.animateScroll = false;
      // clear-then-set：与 scrollToBottom 同款，确保 scroll-into-view 一定触发——
      // 若目标 id 与当前 bottomId 相同，直接赋值值不变不会触发滚动（重复定位同一条消息时）
      this.bottomId = '';
      this.$nextTick(() => { this.bottomId = 'msg-' + clientMsgId; });
      clearTimeout(this._locatingTimer);
      this._locatingTimer = setTimeout(() => { this._locating = false; }, 900);
      setTimeout(() => { this.highlightId = ''; }, 1600);
    },
    onPreviewImage(m) {
      const imgs = this.messages
        .filter((x) => x.msg_type === MSG_TYPE.IMAGE && x.content_json)
        .map((x) => (this.noCache ? x.content_json.url : (x.content_json.local_path || x.content_json.url)))
        .filter(Boolean);
      const c = m.content_json || {};
      const url = this.noCache ? c.url : (c.local_path || c.url);
      // 单条接口加载的图片消息可能不在 messages 列表中，确保其 url 也参与预览（对齐微信：引用预览后左右滑到它）
      if (url && imgs.indexOf(url) === -1) imgs.push(url);
      const idx = imgs.indexOf(url);
      uni.previewImage({ urls: imgs, current: idx >= 0 ? idx : 0 });
    },
    async onTapVideo(m) {
      const c = m.content_json || {};
      // H5/小程序无本地缓存：直接播放远端
      if (this.noCache) { if (c.url) this.videoUrl = c.url; return; }
      // 本地缓存必须校验文件真实存在：local_path 可能已失效（缓存清理/LRU 淘汰/扩展名修复迁移），
      // 直接塞给 <video> 会加载失败，用户只看到气泡里的封面图，误以为"点了没反应"。
      const lp = c.local_path;
      if (lp && typeof plus !== 'undefined' && plus.io && !/^https?:\/\//i.test(lp)) {
        const exists = await new Promise((resolve) => {
          plus.io.resolveLocalFileSystemURL(lp, () => resolve(true), () => resolve(false));
        });
        if (exists) { this.videoUrl = docPathToNative(lp); return; }
      }
      if (!c.url) return;
      // 未缓存/本地已失效：显示确定性进度，下载完成后本地播放并回写缓存路径（弱网下不再静默卡顿）
      const local = await this.cacheWithProgress(m, c.url, 'video', '视频加载中');
      this.videoUrl = local ? docPathToNative(local) : c.url; // 下载失败则回退远端直接播放
    },
    // 点击文件消息：本地有缓存直接打开，无缓存/已失效则下载后打开。
    // 打开策略按类型分流（对齐微信）：系统可直接预览的（pdf/office/txt）走 uni.openDocument；
    // 其余类型交给 plus.runtime.openFile 拉起系统「选择应用打开」，不再一律复制链接。
    onTapFile(m) {
      const c = m.content_json || {};
      const name = c.name || c.url || '';
      const lp = this.noCache ? '' : c.local_path;
      if (!lp && !c.url) return;
      // 无本地缓存（H5/小程序，或缓存路径本身就是远端地址）
      if (!lp || /^https?:\/\//i.test(lp)) {
        if (this.noCache && c.url) this.downloadAndOpen(c.url);
        else this.downloadFileWithProgress(m);
        return;
      }
      // 本地缓存需校验文件真实存在（可能被缓存清理/LRU 淘汰），否则重新下载。
      // 原实现只对文档类做校验，其它类型直接复制链接，导致「所有文件都只提示已复制地址」。
      if (typeof plus !== 'undefined' && plus.io) {
        plus.io.resolveLocalFileSystemURL(
          lp,
          () => this.openLocalFile(lp, name),
          () => this.downloadFileWithProgress(m)
        );
        return;
      }
      this.openLocalFile(lp, name);
    },
    // 打开本地文件：统一交给系统处理（弹「打开方式」选择器，可挑第三方应用）。
    // 不再按扩展名分流到 uni.openDocument —— 它对本机未安装预览组件/编码特殊的类型很挑剔，
    // 常表现为「打不开」；统一走外部应用与微信行为一致，覆盖面也更广（pdf/doc 也一并如此）。
    openLocalFile(localPath, name) {
      this.openBySystem(docPathToNative(localPath), name);
    },
    // 用系统能力打开：App 端弹「打开方式」选择器（可选第三方应用）
    openBySystem(nativePath, name) {
      // #ifdef APP-PLUS
      try {
        plus.runtime.openFile(
          nativePath,
          {},
          () => uni.showToast({ title: '未找到可打开该文件的应用', icon: 'none' })
        );
        return;
      } catch (e) {}
      // #endif
      uni.showToast({ title: '当前环境不支持打开该类型文件', icon: 'none' });
    },
    // 带确定性进度地缓存媒体到本地，并把永久缓存路径回写消息，返回本地路径（失败返回 ''）
    async cacheWithProgress(m, url, type, title) {
      const clientMsgId = m && m.client_msg_id;
      this.dlTitle = title || '加载中';
      this.dlProgress = 0;
      // 进度通过 uni.$emit 回流到对应气泡（气泡内圆环呈现），不再弹全屏遮罩：
      // 下载允许后台执行，用户可以继续翻消息/返回列表，不会被挡住页面。
      const emitProgress = (pct) => uni.$emit('im-media-progress', { clientMsgId, pct });
      try {
        const size = (m.content_json && m.content_json.size) || 0;
        const local = await dl.cacheMedia(url, size, {
          type,
          force: true, // 用户主动发起，忽略失败黑名单强制重试
          onProgress: (p) => { this.dlProgress = p || 0; emitProgress(p); },
        });
        if (local) {
          // 必须等 local_path 写回完成再通知收尾：否则气泡重新校验时仍看到旧路径，
          // 会判定本地缺失而立刻重复发起一次下载。
          await this.$store.dispatch('im/setLocalPath', {
            clientMsgId: m.client_msg_id,
            convId: this.convId,
            key: type === 'thumb' ? 'thumbnail' : 'url',
            localPath: local,
          });
        }
        return local;
      } catch (e) {
        return '';
      } finally {
        // 收尾通知（成功/失败都发）：气泡据此重新校验并切换状态
        uni.$emit('im-media-progress', { clientMsgId, done: true });
        this.dlVisible = false;
      }
    },
    // 文件：带进度下载到本地缓存后用系统打开；缓存失败回退临时下载打开
    async downloadFileWithProgress(m) {
      const c = m.content_json || {};
      if (!c.url) return;
      const local = await this.cacheWithProgress(m, c.url, 'file', '文件下载中');
      if (local) this.openLocalFile(local, c.name || c.url);
      else this.downloadAndOpen(c.url);
    },
    // 从远端下载文件并调用系统打开（缓存失败时的兜底路径）
    downloadAndOpen(url) {
      if (!url) return;
      uni.showLoading({ title: '打开中' });
      uni.downloadFile({
        url,
        success: (res) => {
          uni.hideLoading();
          if (res.statusCode === 200) {
            // 临时路径同样按扩展名分流：文档走 openDocument，其余走系统「选择应用打开」
            this.openLocalFile(res.tempFilePath, url);
          } else {
            uni.showToast({ title: '文件下载失败', icon: 'none' });
          }
        },
        fail: () => {
          uni.hideLoading();
          uni.showToast({ title: '文件下载失败', icon: 'none' });
        },
      });
    },
    closeVideo() {
      this.videoUrl = '';
    },
    onRetry(m) {
      // 按消息类型分流重发：文本走 sendText；媒体走 sendMedia（复用原 client_msg_id 原地替换失败气泡）。
      // 原实现统一调 sendText，媒体消息会用空文本发出且丢失原内容。
      const c = m.content_json || {};
      if (m.msg_type === MSG_TYPE.TEXT) {
        this.$store.dispatch('im/sendText', {
          convId: this.convId,
          sendId: this.sendId,
          convType: this.convType,
          text: c.text,
          clientMsgId: m.client_msg_id,
          quote: c.quote,
        });
      } else if ([MSG_TYPE.IMAGE, MSG_TYPE.VIDEO, MSG_TYPE.VOICE, MSG_TYPE.FILE].includes(m.msg_type)) {
        const filePath = c.local_path;
        if (!filePath) {
          uni.showToast({ title: '文件已失效，无法重发', icon: 'none' });
          return;
        }
        // 复用原本地文件重新上传；剔除已上传的 url/本地缓存路径，由 sendMedia 重新生成
        const extra = Object.assign({}, c);
        delete extra.local_path;
        delete extra.url;
        delete extra.thumbnail_local;
        // 引用随原 content_json 一并恢复（从 extra 抽出顶层传递，与发送路径保持一致）
        delete extra.quote;
        this.$store.dispatch('im/sendMedia', {
          convId: this.convId,
          sendId: this.sendId,
          convType: this.convType,
          msgType: m.msg_type,
          filePath,
          quote: c.quote,
          extra,
          clientMsgId: m.client_msg_id,
        });
      }
      this.$nextTick(() => this.scrollToBottomSoon());
    },
    async onPullOlder() {
      if (this.loadingOlder) return;
      if (!this.historyHasMore) return; // 本地已无更早消息，不再请求
      // 冷却期：距上次loadMore结束不足500ms则忽略，防止scroll事件抖动导致重复触发
      if (Date.now() - this._lastLoadMoreEnd < 500) return;
      // 微信式顶部锚定：记录加载前最旧消息作为锚点，加载更多后定位到它，
      // 旧消息无缝插入其上方，用户正在看的那条消息纹丝不动，浏览位置保持连续。
      const anchorMsg = this.messages[0];
      if (!anchorMsg) return;
      const anchorId = 'msg-' + anchorMsg.client_msg_id;
      const beforeCount = this.messages.length;
      this.loadingOlder = true;
      this.animateScroll = false; // 加载更多不带动画，避免视觉滑动
      try {
        await this.$store.dispatch('im/loadMoreMessages', {
          convId: this.convId,
          convType: this.convType,
        });
      } catch (e) { /* 加载失败时静默处理，loading状态由下方release释放 */ }
      const afterCount = this.messages.length;
      const newAdded = afterCount - beforeCount;
      const releaseLoading = () => {
        this.loadingOlder = false;
        this._lastLoadMoreEnd = Date.now();
      };
      if (newAdded <= 0) {
        // 无新消息插入：无需锚定滚动（列表位置没变化），直接释放
        releaseLoading();
        return;
      }
      // 有新消息插入顶部：需要锚定滚动，保持用户浏览位置不跳动
      this.bottomId = '';
      setTimeout(() => {
        this.bottomId = anchorId;
        // 锚定完成后再释放loadingOlder，让滚动事件settle完毕
        setTimeout(releaseLoading, 150);
      }, 80);
    },
  },
};
</script>

<style scoped>
.chat-page {
  position: relative;
  display: flex;
  flex-direction: column;
  height: 100vh;
  background: #f5f5f5;
  overflow: hidden;
  overscroll-behavior: none;
}
.nav {
  background: #ededed;
}
/* 自定义导航栏提到所有菜单遮罩之上（普通消息菜单遮罩 z-index:1000、输入框菜单遮罩 z-index:90），
   保证长按菜单显示时返回/更多按钮依然可点（消除任何 stacking context 歧义导致的点不到）。 */
:deep(.uni-navbar--fixed) {
  z-index: 1002 !important;
}
.nav-bar {
  height: 88rpx;
  display: flex;
  align-items: center;
  padding: 0 20rpx;
}
.back {
  font-size: 56rpx;
  color: #1a1a1a;
  width: 70rpx;
}
.title-wrap {
  flex: 1;
  height: 100%;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
}
.title {
  font-size: 34rpx;
  font-weight: 600;
  color: #333333;
}
.sub {
  font-size: 26rpx;
  color: #999999;
}
.more {
  font-size: 44rpx;
  color: #1a1a1a;
  width: 70rpx;
  text-align: right;
}
.msg-area {
  flex: 1;
  position: relative;
  overflow: hidden;
  display: flex;
  flex-direction: column;
  box-sizing: border-box;
}
.msg-scroll {
  flex: 1;
  overflow: hidden;
  padding: 10rpx 0;
}
/* 消息内容内层：min-height 撑满 scroll-view（内容不足一屏时占满，避免可滑动留白），
   justify-content: flex-start 让消息少时贴顶排列（对齐微信），而不是贴着输入框。 */
.msg-scroll-inner {
  display: flex;
  flex-direction: column;
  justify-content: flex-start;
  min-height: 100%;
  box-sizing: border-box;
}
.msg-mask {
  position: absolute;
  left: 0;
  right: 0;
  top: 0;
  bottom: 0;
  background: #f5f5f5;
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 10;
}
.loading-spinner {
  width: 48rpx;
  height: 48rpx;
  border: 4rpx solid #e5e5e5;
  border-top-color: #07c160;
  border-radius: 50%;
  animation: spin 0.8s linear infinite;
}
@keyframes spin {
  to { transform: rotate(360deg); }
}
.older-tip {
  text-align: center;
  color: #999;
  font-size: 24rpx;
  padding: 16rpx 0;
}
.msg-hl {
  background: rgba(255, 214, 102, 0.35);
  border-radius: 12rpx;
  transition: background 0.5s ease;
}
/* 微信式时间条：居中灰色小字，无背景 */
.time-tip {
  display: flex;
  justify-content: center;
  padding: 18rpx 0 6rpx;
}
.time-tip text {
  font-size: 24rpx;
  color: #b2b2b2;
}
.unread-tip {
  display: flex;
  align-items: center;
  justify-content: center;
  margin: 16rpx 0 8rpx;
  color: #fa9d3b;
  font-size: 24rpx;
}
.unread-tip::before,
.unread-tip::after {
  content: '';
  flex: 1;
  height: 1rpx;
  background: #f0d9b8;
  margin: 0 20rpx;
}
.new-msg-tip {
  position: absolute;
  left: 50%;
  bottom: 200rpx;
  transform: translateX(-50%);
  display: flex;
  align-items: center;
  background: #ffffff;
  color: #576b95;
  font-size: 24rpx;
  padding: 12rpx 28rpx;
  border-radius: 40rpx;
  box-shadow: 0 4rpx 16rpx rgba(0, 0, 0, 0.15);
  z-index: 50;
}
.new-msg-tip:active {
  opacity: 0.85;
}
.new-msg-arrow {
  width: 0;
  height: 0;
  margin-left: 12rpx;
  border-left: 8rpx solid transparent;
  border-right: 8rpx solid transparent;
  border-top: 12rpx solid #576b95;
}
/* 微信式「有人@我」悬浮条：常驻顶部，点击定位到第一条 @我 消息 */
.at-me-bar {
  position: absolute;
  left: 50%;
  top: 100rpx;
  transform: translateX(-50%);
  display: flex;
  align-items: center;
  background: #ffffff;
  color: #FA5151;
  font-size: 24rpx;
  padding: 12rpx 28rpx;
  border-radius: 40rpx;
  box-shadow: 0 4rpx 16rpx rgba(0, 0, 0, 0.15);
  z-index: 50;
}
.at-me-bar:active {
  opacity: 0.85;
}
.at-me-bar-text {
  font-weight: 600;
}
.at-me-bar-count {
  margin-left: 4rpx;
}
.at-me-arrow {
  width: 0;
  height: 0;
  margin-left: 12rpx;
  border-left: 8rpx solid transparent;
  border-right: 8rpx solid transparent;
  border-bottom: 12rpx solid #FA5151;
}
/* 右下角「回到引用位置」浮层：与"新消息提示"(.new-msg-tip) 统一白底胶囊风格 */
.back-to-quote {
  position: absolute;
  right: 32rpx;
  bottom: 220rpx;
  z-index: 60;
  display: flex;
  align-items: center;
  background: #ffffff;
  color: #576b95;
  font-size: 24rpx;
  padding: 12rpx 28rpx;
  border-radius: 40rpx;
  box-shadow: 0 4rpx 16rpx rgba(0, 0, 0, 0.15);
}
.back-to-quote:active {
  opacity: 0.85;
}
.back-to-quote-text {
  font-weight: 500;
}
/* 向下箭头：指示回到下方引用位置 */
.back-to-quote-arrow {
  width: 0;
  height: 0;
  margin-left: 12rpx;
  border-left: 8rpx solid transparent;
  border-right: 8rpx solid transparent;
  border-top: 12rpx solid #576b95;
}
.video-mask {
  position: fixed;
  left: 0;
  top: 0;
  right: 0;
  bottom: 0;
  background: #000000;
  /* 必须高于自定义导航栏（::deep(.uni-navbar--fixed) 为 1002），否则黑色遮罩被标题栏盖住。
     注意：<video> 本体是原生组件、层级更高，这里只负责让遮罩压住标题栏。 */
  z-index: 2000;
}
/* 视频铺满全屏。object-fit:contain 等比完整显示、不裁剪 —— 竖屏设备（宽 < 高）下
   视频宽度必然先撑满屏幕、高度按比例自适应，视觉上即「适配宽度填满」（与系统播放器一致）；
   仅超长竖屏视频（比屏幕还窄高）才会两侧留细黑边。
   关闭按钮样式在文件末尾的非 scoped 块中（cover-view 属原生层渲染，scoped 不生效）。 */
.video-el {
  width: 100%;
  height: 100%;
}
.dl-mask {
  position: fixed;
  left: 0;
  top: 0;
  right: 0;
  bottom: 0;
  background: rgba(0, 0, 0, 0.45);
  z-index: 210;
  display: flex;
  align-items: center;
  justify-content: center;
}
.dl-box {
  width: 420rpx;
  padding: 36rpx 32rpx;
  background: rgba(0, 0, 0, 0.8);
  border-radius: 16rpx;
  display: flex;
  flex-direction: column;
  align-items: center;
}
.dl-title {
  color: #fff;
  font-size: 26rpx;
  margin-bottom: 20rpx;
}
.dl-bar {
  width: 100%;
  height: 10rpx;
  background: rgba(255, 255, 255, 0.25);
  border-radius: 10rpx;
  overflow: hidden;
}
.dl-bar-inner {
  height: 100%;
  background: #07c160;
  border-radius: 10rpx;
  transition: width 0.15s linear;
}
.dl-pct {
  color: #fff;
  font-size: 24rpx;
  margin-top: 16rpx;
}
.nav-more {
  width: 25px;
  height: 25px;
}
.nav-call-btns {
  display: flex;
  flex-direction: row;
  align-items: center;
  margin-right: 16rpx;
}
.nav-call-btn {
  padding: 6rpx 16rpx;
  margin-right: 12rpx;
  font-size: 24rpx;
  color: #fff;
  background: rgba(255,255,255,0.18);
  border-radius: 24rpx;
}
</style>

<!-- cover-view / cover-image 由原生层渲染，scoped 的属性选择器命不中原生层节点，
     故这组样式必须放在非 scoped 块里（同 components/base-layout/nav-bar-cover.vue 的做法）。
     类名 .video-close / .video-close-icon 全项目仅此处使用，无全局污染风险。 -->
<style>
/* 视频悬浮关闭按钮：App 端 <video> 是原生组件，普通 view 会被盖住点不到，
   只有 cover-view 能压在它之上。位置（top）由 inline style 给出，对齐微信视频播放。 */
.video-close {
  /* 用 fixed 而非 absolute：不依赖 <video>（原生组件）自身的定位上下文，
     App 端相对窗口、H5 端相对视口，与全屏视频重合，两端表现一致 */
  position: fixed;
  left: 32rpx;
  z-index: 10;
  width: 68rpx;
  height: 68rpx;
  border-radius: 50%;
  /* 中性灰半透明底（对照微信视频播放）：纯黑底在黑视频上整个隐形，纯白底又会随亮画面变白。
     中性灰 + 中等不透明度两头都稳：黑底上落到约 #444444 的中灰、亮画面上也只是灰而非白，
     同时保留半透明通透感。 */
  background-color: rgba(110, 110, 110, 0.62);
  display: flex;
  align-items: center;
  justify-content: center;
}

/* 白色 X 图标（约占圆底一半，对齐微信）。click 同时挂在外层 cover-view 与它自己上
   （内层图片会吞掉点击） */
.video-close-icon {
  width: 34rpx;
  height: 34rpx;
}
</style>
