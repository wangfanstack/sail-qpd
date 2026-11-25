<template>
  <view class="ai-page" :class="{ 'is-receding': receding }"
    :style="kbdHeight ? { paddingBottom: kbdHeight + 'px' } : ''">
    <!-- 整页背景图（纯装饰不拦点击）：铺满视口，居中裁切适配各种屏幕比例 -->
    <view class="bg-layer">
      <image class="bg-img" src="/static/ai/bg.png" mode="aspectFill" />
    </view>

    <!-- ① 顶部：logo + 首页/会话 + 语音播报开关 + 消息 -->
    <view class="ai-header" :style="{ paddingTop: statusBarHeight + 'px' }">
      <image class="hd-logo" src="/static/home/design/mr8oknb3-d383y8z.png" mode="heightFix" />
      <view class="hd-tabs">
        <view class="hd-tab" :class="{ on: tab === 'home' }" @click="switchTab('home')">首页</view>
        <view class="hd-tab" :class="{ on: tab === 'chat' }" @click="switchTab('chat')">会话</view>
      </view>
      <view class="hd-ops">
        <!-- 点按开关播报（仅切换状态并弹窗提示，不实际发声） -->
        <view class="hd-op" @click="toggleSpeak">
          <image class="hd-op-icon" :src="speakOn ? '/static/ai/icon-voice-on.svg' : '/static/ai/icon-voice-off.svg'"
            mode="aspectFit" />
        </view>
        <view class="hd-op hd-op-msg" @click="goMessage">
          <image class="hd-op-icon" src="/static/my/icon-message.svg" mode="aspectFit" />
          <view class="hd-badge" v-if="unread > 0">{{ unread > 99 ? '99+' : unread }}</view>
        </view>
      </view>
    </view>

    <!-- ② 首页：AI 形象 + 推荐问题 + 礼包推荐 -->
    <scroll-view v-show="tab === 'home'" class="ai-body" scroll-y :show-scrollbar="false">
      <view class="hero" :class="{ 'hero-gif': avatarMode === 'gif' }">
        <!-- 形象两套实现二选一（都保留，方便对比效果）：
             avatarMode = 'gif'    整段人物动图（static/ai/avatar-anim.gif）
             avatarMode = 'layers' 原来的多图层合成动效（挥手帧 + 眨眼补丁 + 说话补丁） -->
        <!-- GIF 模式：形象按设计稿靠左摆放（画布内手掌左侧有留白，故容器左边距取小值） -->
        <ai-avatar-gif v-if="avatarMode === 'gif'" class="hero-fig-gif" ref="avatarHome" :size="300"
          :state="avatarState" />
        <ai-avatar v-else ref="avatarHome" :size="240" :state="avatarState" />
        <view class="hero-title">Hi,我是圆圆</view>
        <view class="hero-sub">是你在圆康AI生活上的小搭档</view>
      </view>

      <!-- 推荐问题：点击直接问（切到会话并即时出答案） -->
      <view class="quick-list">
        <view class="quick-item" v-for="q in quickQuestions" :key="q.id" @click="askQuick(q)">
          <image class="quick-icon" :src="q.icon" mode="aspectFill" />
          <text class="quick-text">{{ q.text }}</text>
        </view>
      </view>

      <!-- 圆圆AI为您推荐：礼包商品横滑 -->
      <view class="rec-card">
        <view class="rec-head">
          <image class="rec-head-avatar" src="/static/ai/ai-head.png" mode="aspectFill" />
          <text class="rec-head-title">圆圆AI为您推荐</text>
        </view>
        <scroll-view class="rec-scroll" scroll-x :show-scrollbar="false" @scroll="onRecScroll">
          <view class="rec-row">
            <view class="rec-item" v-for="(g, i) in giftList" :key="i" @click="goGoods(g)">
              <image class="rec-img" :src="$goodsImgMt(g.image)" mode="aspectFill" />
              <text class="rec-name">{{ g.name }}</text>
              <view class="rec-price">
                <text class="rec-sym">￥</text>
                <text class="rec-num">{{ formatPrice(g.price) }}</text>
              </view>
            </view>
          </view>
        </scroll-view>
        <!-- 滑动指示条（设计稿里商品行下方的小横条） -->
        <view class="rec-bar" v-if="recScrollable || giftList.length > 4">
          <view class="rec-bar-active" :style="{ transform: 'translateX(' + recBarX + 'rpx)' }"></view>
        </view>
      </view>

      <view class="body-bottom"></view>
    </scroll-view>

    <!-- ③ 会话：与圆圆的对话 -->
    <scroll-view v-show="tab === 'chat'" id="chatScroll" class="ai-body" scroll-y :show-scrollbar="false"
      :scroll-into-view="scrollInto" :scroll-with-animation="scrollAnimate" @scroll="onChatScroll">
      <view class="chat-list">
        <!-- 会话页顶部的数字人：回答时嘴巴会动、思考时会低头，让「AI 形象」在对话里也活着 -->
        <view class="chat-hero">
          <!-- 顶部小头像：关掉呼吸浮动与自发挥手（小尺寸下会被看成「上下跳动」），
               只保留眨眼 + 对话触发的点头/挥手/说话 -->
          <ai-avatar-gif v-if="avatarMode === 'gif'" ref="avatarChat" :size="150" :state="avatarState" :breath="false"
            :idle-wave="false" />
          <ai-avatar v-else ref="avatarChat" :size="150" :state="avatarState" :breath="false" :idle-wave="false" />
          <view class="chat-hero-status">
            <text class="ch-name">圆圆</text>
            <text class="ch-state">{{ avatarState === 'think' ? '正在思考…' : (avatarState === 'speak' ? '正在回答…' :
              (avatarState === 'listen' ? '听你说…' : '随时为你解答')) }}</text>
          </view>
        </view>

        <!-- 聊天记录分页：只渲染末尾 visibleCount 条，滚到顶部自动加载更早的（loadMore） -->
        <view class="load-more" v-if="hasMore" @click="loadMore">
          <text>{{ loadingMore ? '加载中…' : '点击或下拉，加载更早的消息' }}</text>
        </view>
        <view class="msg" :class="m.role === 'me' ? 'msg-me' : 'msg-ai'" v-for="(m, i) in pagedMessages"
          :key="startIdx + i" :id="'msg-' + (startIdx + i)">
          <image v-if="m.role === 'ai'" class="msg-face" src="/static/ai/ai-head1.png" mode="aspectFill" />
          <image v-else class="msg-face" :src="userFace" mode="aspectFill" @error="onUserFaceError" />
          <view class="msg-body">
            <!-- 语音消息（录音时长） -->
            <view class="bubble" v-if="m.voice">
              <image class="bubble-mic" src="/static/ai/icon-mic.svg" mode="aspectFit" />
              <text class="bubble-voice">{{ m.duration }}″</text>
            </view>
            <view class="bubble" v-else>
              <!-- 流式输出中的回答：末尾带闪烁光标，逐字上屏 -->
              <text class="bubble-text">{{ m.text }}<text v-if="m.streaming" class="stream-cursor">▌</text></text>
              <view class="bubble-actions" v-if="m.actions && m.actions.length">
                <view class="bubble-action" v-for="(a, j) in m.actions" :key="j" @click="goAction(a)"
                  hover-class="bubble-action--hover" :hover-start-time="0" :hover-stay-time="120">
                  {{ a.label }}
                </view>
              </view>
            </view>
          </view>
        </view>

        <!-- 思考中 -->
        <view class="msg msg-ai" v-if="thinking">
          <image class="msg-face" src="/static/ai/ai-head.png" mode="aspectFill" />
          <view class="bubble bubble-typing">
            <view class="typing-dot"></view>
            <view class="typing-dot"></view>
            <view class="typing-dot"></view>
          </view>
        </view>
        <view id="chat-bottom" class="chat-bottom"></view>
      </view>
    </scroll-view>

    <!-- ④ 底部输入区：左侧固定搜索图标，右侧为 语音/键盘 切换按钮 -->
    <view class="ai-inputbar">
      <view class="ib-search">
        <image src="/static/ai/icon-search.svg" mode="aspectFit" />
      </view>

      <template v-if="inputMode === 'text'">
        <input class="ib-input" type="text" v-model="draft" placeholder="发消息…" placeholder-class="ib-ph"
          confirm-type="send" :adjust-position="false" @confirm="sendText" @focus="onInputFocus" @blur="onInputBlur" />
        <view class="ib-send" v-if="draft.trim()" @click="sendText">
          <image src="/static/ai/icon-send.svg" mode="aspectFit" />
        </view>
        <view class="ib-mode" v-else @click="toggleInputMode">
          <image src="/static/ai/icon-voice-circle.svg" mode="aspectFit" />
        </view>
      </template>

      <template v-else>
        <view class="ib-hold" :class="{ holding: recording }" @touchstart.stop.prevent="startRecord"
          @touchend.stop.prevent="stopRecord" @touchcancel.stop.prevent="cancelRecord">
          <text>{{ recording ? '松开发送 ' + recordSeconds + '″' : '按住 说话' }}</text>
        </view>
        <!-- 录音中：音量波形条（纯装饰，给出「在录」的即时反馈） -->
        <view class="ib-rec" v-if="recording">
          <view class="ib-rec-bar" v-for="n in 3" :key="n"></view>
        </view>
        <view class="ib-mode" @click="toggleInputMode">
          <image src="/static/ai/icon-keyboard-circle.svg" mode="aspectFit" />
        </view>
      </template>
    </view>

    <!-- 与全局 tabBar 占位对齐：tabBar 组件是 fixed 悬浮胶囊 -->
    <!-- 键盘弹起时隐藏占位：此时 tabBar 被键盘挡住，输入栏直接贴键盘顶部 -->
    <view class="tabbar-space" v-show="!kbdOpen"></view>
    <!-- 键盘弹起（输入中）时隐藏底部 tabBar：Android adjustResize 下 fixed tabBar 会浮在键盘上方 -->
    <tabbar v-show="!kbdOpen" currentPage="/pages/ai/index" />
    <update-panel />
  </view>
</template>

<script>
/**
 * 圆圆AI 首页（AI 助手）
 *
 * 结构：顶部（logo / 首页·会话 / 播报开关 / 消息）+ 首页内容（数字人 + 推荐问题 + 礼包推荐）+ 会话 + 底部输入框
 *
 * 几个关键决策：
 * 1) 页面整体固定高度的 flex 列（100vh），中段用 scroll-view 滚动 —— 输入框与 tabBar 始终可见，
 *    与设计稿“输入框贴着底部 tabBar”的层级一致；tabBar 是 fixed 悬浮组件，用 .tabbar-space 占位。
 * 2) 数字人形象在 components/ai/ai-avatar.vue（多图层：挥手帧 / 眨眼补丁 / 说话补丁）。
 * 3) 快捷提问与回答：utils/ai/qa.js（本地话术，接口就绪后替换 answer()，见该文件注释）。
 * 4) 聊天记录本地持久化：utils/ai/chatStore.js —— 按账号（vuex_uid）隔离，存全量不设上限；
 *    H5 用 IndexedDB、App 用 plus.sqlite（与 IM 本地库同一套适配器思路）。
 *    界面侧分页：只渲染末尾 PAGE_SIZE 条，滚到顶部自动加载更早的（loadMore）。
 * 5) 回答按「统一节奏引擎」上屏：时长摊到每个字符（标点加权形成换气停顿，停顿后追赶），
 *    约 40 字/秒的快速 token 流，接近常见 AI 助手。文字流与语音是两条独立路径：
 *    是否播报不影响文字节奏，语音单独播放；语音的真实进度事件
 *    （H5 boundary / Android onRangeStart）只作为「文字下限」兜底，保证「先出字、后出声」。
 *    输出中自动跟随滚动（用户上滑则暂停）。
 * 6) 语音播报默认打开，开关状态本地持久化（不会每次进页都重置）；打开时回答会实际
 *    朗读（utils/ai/tts.js），嘴型与语音同步。
 * 7) 语音输入：uni.getRecorderManager() 真实录音；语音转文字（ASR）接口未定，
 *    这里按“已录音 + 时长”展示并给出文字兜底回复，接入后只需改 sendVoice()。
 */
import aiAvatar from '@/components/ai/ai-avatar.vue';
import aiAvatarGif from '@/components/ai/ai-avatar-gif.vue';
import { QUICK_QUESTIONS, answer } from '@/utils/ai/qa';
import chatStore from '@/utils/ai/chatStore';
import tts from '@/utils/ai/tts';
import { mallGoodsList, articleUnread } from '@/api/';
import { getRequest } from '@/utils/net';

// 回复前“思考”时长（毫秒）：纯粹是节奏感，让数字人先进入思考状态再回答
const THINK_DELAY = 700;

// 语音播报开关的本地存储键：记住用户开/关选择，避免每次进 AI 页都重置
const SPEAK_STORE_KEY = 'ai_speak_on';
// 读取播报开关：首次进入（无记录）默认「打开」
function readSpeakOn() {
  try {
    const v = uni.getStorageSync(SPEAK_STORE_KEY);
    if (v === '' || v === null || v === undefined) return true;
    return v === true || v === 'true' || v === 1 || v === '1';
  } catch (e) {
    return true;
  }
}
function saveSpeakOn(on) {
  try { uni.setStorageSync(SPEAK_STORE_KEY, !!on); } catch (e) { }
}

// 首次进入（本账号无历史记录）时的欢迎语（会话里显示；语音不再朗读，见 GREETING_TEXT）
const WELCOME_TEXT = '你好呀，我是圆圆 👋\n想了解圆康、礼包、课程还是怎么赚奖励？问我就可以。';
// 冷启动问候语：每次冷启动播一段（只出声，不写进会话、不落库）
const GREETING_TEXT = '你好呀,我是圆圆，是你在圆康上的小搭档。';

// 会话界面一次渲染的消息条数（分页窗口）：存全量、渲染末尾 PAGE_SIZE 条，上滑加载更早
const PAGE_SIZE = 30;

export default {
  components: { 'ai-avatar': aiAvatar, 'ai-avatar-gif': aiAvatarGif },
  data() {
    return {
      statusBarHeight: uni.getSystemInfoSync().statusBarHeight || 0,
      tab: 'home', // home 首页 / chat 会话
      // 数字人形象实现：'gif' 整段动图（默认）｜ 'layers' 多图层合成动效；
      // 改这一个值即可切换对比（两套组件都保留）
      avatarMode: 'gif',
      speakOn: readSpeakOn(), // 语音播报开关（默认打开；开关状态本地持久化，不会每次进页重置）
      unread: 0, // 消息未读数（公告未读，与首页顶部消息一致）
      quickQuestions: QUICK_QUESTIONS,
      giftList: [],
      recBarX: 0,
      recScrollable: false, // 商品行是否可横滑（量出来才知道，默认按 >4 个兜底）
      _recViewW: 0, // 商品行可视宽（px）
      _recContentW: 0, // 商品行内容宽（px）
      // 会话
      messages: [],
      thinking: false,
      avatarState: 'idle', // idle / think / speak / listen
      scrollInto: '',
      // 输入区
      inputMode: 'text', // text 文字 / voice 语音
      draft: '',
      recording: false,
      recordSeconds: 0,
      recordStartAt: 0,
      _recorderBound: false,
      _recordDuration: 0,
      _recordTimer: null,
      _replyTimer: null,
      _streamTimer: null,
      _chatViewH: 0, // 会话滚动区可视高（onReady 量一次，算「是否在底部」用）
      // 信息流滚动跟随：输出中默认贴底；用户上滑翻历史后暂停，回到底部附近恢复
      follow: true,
      scrollAnimate: true,
      // 聊天记录分页：messages 存全量，界面渲染末尾 visibleCount 条
      visibleCount: PAGE_SIZE,
      loadingMore: false,
      _topArmed: true, // 顶部翻页防连发：触发一次后需离开顶部再重新武装
      // TTS 播报（默认打开、状态本地持久化；打开后回答会朗读）
      _speakTimer: null,
      _speakUntil: 0, // 当前这次 TTS 预计读完的时间戳（嘴型保持到读完）
      _userFaceFailed: false, // 用户头像加载失败则回退默认头像
      _chatLoaded: false, // 历史/欢迎语只加载一次，避免来回切换重复触发
      _chatUid: '', // 当前会话所属账号（AI 页为 tab 缓存页，换号后要重载）
      receding: false, // 跳转过渡：tab 跳转前整页「后撤」（缩放 + 淡出）
      // 语音播报闸门：页面「真正可见」后才允许出声（见 armSpeak），
      // 避免 APP 还停在启动图/进入转场时就播报
      canSpeak: false,
      _pageReady: false, // onReady 是否已触发（首帧渲染完成）
      _pendingWelcome: false, // 欢迎语已排队：等闸门打开再整段开始（文字+语音一起）
      _armTimer: null,
      _everArmed: false, // 是否已经历过「首次延时开闸」
      _pageHidden: false, // 页面是否已隐藏（onHide 置 true）：等布局期间离开则不开闸
      _greetingTried: false, // 本次冷启动是否已处理过问候语（播过或跳过），避免重复
      _greetingSkipped: false, // 本次冷启动是否因更新弹窗跳过问候语（策略甲）
      _greetingActive: false, // 问候语语音是否正在播（用于弹窗出现时只停问候语，不停回答）
      _greetingTimer: null, // 问候语预计结束计时器
      // 软键盘（APP）：避免系统整页上移，把顶部导航挤出屏幕
      kbdHeight: 0, // iOS 手动把内容垫到键盘之上的高度（px）
      kbdOpen: false, // 键盘是否弹起（控制底部 tabBar 占位隐藏）
      _isAndroid: false,
      _safeBottom: 0,
      _kbdHandler: null,
      _kbdShow: null,
      _kbdHide: null,
      _kbdBlurTimer: null
    };
  },
  computed: {
    // 分页窗口起点（全量数组中的下标）
    startIdx() {
      return Math.max(0, this.messages.length - this.visibleCount);
    },
    pagedMessages() {
      return this.messages.slice(this.startIdx);
    },
    hasMore() {
      return this.startIdx > 0;
    },
    // 当前登录用户的头像（与商城登录态一致：vuex_user.head_img.url），
    // 取不到时回退到默认头像，避免「我」的消息出现裂图
    userFace() {
      if (this._userFaceFailed) return '/static/my/head.png';
      try {
        const u = uni.getStorageSync('vuex_user') || {};
        const h = u.head_img;
        return (h && h.url) ? h.url : '/static/my/head.png';
      } catch (e) {
        return '/static/my/head.png';
      }
    }
  },
  watch: {
    // 更新弹窗出现：本次冷启动不再播问候语（策略甲：弹过就不播）。
    // 若问候语正在播则立即停掉；但不打断「回答播报」（需求明确不加此保护）。
    '$store.state.update_alert_show'(visible) {
      if (!visible) return;
      this._greetingSkipped = true;
      this._greetingTried = true;
      if (this._greetingActive) {
        this._greetingActive = false;
        clearTimeout(this._greetingTimer);
        try { tts.stop(); } catch (e) { }
        if (this.avatarState === 'speak') {
          this.avatarState = 'idle';
          clearTimeout(this._speakTimer);
        }
      }
    }
  },
  onLoad() {
    this.loadGifts();
    // 历史聊天记录的加载放到 onShow（见 loadChat）：登录态下才建会话，
    // 未登录只浏览首页（礼包/快速问答），进会话/发消息时才拦截去登录。
    // 注意：TTS 预热 / 键盘初始化都是同步原生桥调用，挪到 onReady 之后执行，
    //       否则会阻塞首帧、拖慢启动图（见 onReady）。
  },
  onReady() {
    // 量会话滚动区可视高（此时 tab 多半还隐藏、量到 0，switchTab('chat') 会重新量）
    this.measureChatView();
    // #ifdef APP-PLUS
    // 显式关闭启动图：manifest 里 splashscreen.autoclose = false，而 AI 页是冷启动落地页，
    // 之前没有任何地方调用关闭 → 首帧稍慢，启动图就停留很久。首帧渲染完成即关闭。
    try { plus.navigator.closeSplashscreen(); } catch (e) { }
    // #endif
    // 重活延后到首帧之后：TTS 预热（安卓 TextToSpeech 反射）与键盘初始化（取 webview /
    // setStyle）都是同步原生桥调用，放 onLoad 会阻塞首帧。延后不影响播报 ——
    // 引擎未就绪时 tts 内部会挂起、onInit 后补播（见 utils/ai/tts.js）。
    setTimeout(() => {
      if (tts.warmup) tts.warmup();
      this.initKeyboard();
    }, 300);
    // 首帧渲染完成：开始「可见性」计时，页面真正露出来后才允许播报
    this._pageReady = true;
    this.armSpeak(true);
  },
  onShow() {
    this._pageHidden = false;
    // 从其它页面返回时刷新未读数（未登录时 loadUnread 内部已短路返回）
    this.loadUnread();
    // AI 页已是 tab 缓存页：换号（uid 变化）后丢弃旧会话，按新账号重载，避免串号
    const uid = this.currentUid();
    if (uid !== this._chatUid) {
      this._chatUid = uid;
      this._chatLoaded = false;
      this._pendingWelcome = false;
      this.messages = [];
      clearTimeout(this._replyTimer);
      this.thinking = false;
    }
    // 登录态下首次进入加载历史 / 流式欢迎语；未登录不建会话（进会话/发消息已各自拦截）
    if (uni.getStorageSync('token') && !this._chatLoaded) this.loadChat();
    // 回到前台：重新打开播报闸门（首次会等 onReady + 延时，见 armSpeak）
    this.armSpeak(false);
  },
  onUnload() {
    clearTimeout(this._replyTimer);
    clearInterval(this._recordTimer);
    tts.stop();
    clearTimeout(this._speakTimer);
    clearTimeout(this._greetingTimer);
    this._greetingActive = false;
    this.finishStreamNow(); // 流式输出中断：立即补全并落库
    this.destroyKeyboard();
  },
  onHide() {
    this._pageHidden = true;
    this._greetingActive = false;
    clearTimeout(this._greetingTimer);
    tts.stop(); // 离开页面即停止播报，避免后台“自说自话”
    clearTimeout(this._speakTimer);
    this.finishStreamNow(); // 切后台同理，避免记录里残留半句
    this.avatarState = 'idle';
    // 键盘状态归零：离开页面时可能残留键盘高度，避免下次进入先被垫高
    this.kbdHeight = 0;
    this.kbdOpen = false;
    this.receding = false; // 「后撤」状态复位，避免下次回来页面还是缩着/暗着
    // 关掉播报闸门：后台/离开期间不出声，回到前台再由 onShow + armSpeak 重新打开
    this.canSpeak = false;
    clearTimeout(this._armTimer);
  },
  methods: {
    /* ---------------- 顶部 ---------------- */
    // 进入会话 / 发送消息 / 快速问答 前的登录态校验：
    // 已登录返回 true；未登录跳转登录页（沿用「登录后 navigateBack 自动回跳本页」），返回 false
    checkLogin() {
      if (uni.getStorageSync('token')) return true;
      uni.navigateTo({ url: '/pages/login/login' });
      return false;
    },
    // 当前账号标识（与 utils/ai/chatStore 同一口径）：未登录记为 anon
    currentUid() {
      try {
        const id = uni.getStorageSync('vuex_uid');
        return id !== '' && id != null ? String(id) : 'anon';
      } catch (e) {
        return 'anon';
      }
    },

    /* ---------------- 软键盘（APP）----------------
       目标：键盘弹起时不要把整页顶起，否则顶部导航会被挤出屏幕。
       - Android：运行时把页面 webview 切到 adjustResize，系统收缩视口，
         头部固定在顶部、输入栏随视口底部抬到键盘之上（无需手动垫高）。
       - iOS：视口不收缩（adjustNothing，键盘浮层），用原生键盘通知取真实高度，
         给 .ai-page 加 padding-bottom 把内容垫到键盘之上，头部保持不动。
       - 两端都维护 kbdOpen，用于隐藏底部 tabBar 占位（此时 tabBar 被键盘挡住）。 */
    initKeyboard() {
      // #ifdef APP-PLUS
      try {
        const sys = uni.getSystemInfoSync() || {};
        this._isAndroid = sys.platform === 'android';
        // iPhone 底部 Home 条高度：优先 getWindowInfo（新版 getSystemInfoSync 已弱化该字段）
        let sa = 0;
        try {
          const wi = (uni.getWindowInfo && uni.getWindowInfo()) || {};
          sa = (wi.safeAreaInsets || {}).bottom || 0;
        } catch (e1) { sa = (sys.safeAreaInsets || {}).bottom || 0; }
        this._safeBottom = sa;
        if (this._isAndroid) {
          // Android：切到 adjustResize，让系统收缩视口（头部不被顶走）
          let wv = this.$scope && this.$scope.$getAppWebview && this.$scope.$getAppWebview();
          if (!wv) {
            const ps = getCurrentPages();
            const cur = ps[ps.length - 1];
            wv = cur && cur.$getAppWebview && cur.$getAppWebview();
          }
          if (wv && wv.setStyle) wv.setStyle({ softinputMode: 'adjustResize' });
          // 仅用于控制 tabBar 占位显隐（高度不参与垫高，避免与系统收缩叠加）
          if (uni.onKeyboardHeightChange) {
            this._kbdHandler = (res) => this.onKbdRes(res);
            uni.onKeyboardHeightChange(this._kbdHandler);
          }
        } else {
          // iOS：uni 全局事件兜底 + 原生通知取精确高度
          if (uni.onKeyboardHeightChange) {
            this._kbdHandler = (res) => this.onKbdRes(res);
            uni.onKeyboardHeightChange(this._kbdHandler);
          }
          if (typeof plus !== 'undefined' && plus.globalEvent) {
            this._kbdShow = (e) => {
              const f = e && e.keyboardFrame;
              const h = f && f.height ? Math.round(f.height) : 0;
              if (h > 0) this.onKbdChange(Math.max(0, h - this._safeBottom));
            };
            this._kbdHide = () => this.onKbdChange(0);
            plus.globalEvent.addEventListener('UIKeyboardWillShow', this._kbdShow);
            plus.globalEvent.addEventListener('UIKeyboardWillHide', this._kbdHide);
          }
        }
      } catch (e) { }
      // #endif
    },
    destroyKeyboard() {
      // #ifdef APP-PLUS
      try {
        if (this._kbdHandler && uni.offKeyboardHeightChange) uni.offKeyboardHeightChange(this._kbdHandler);
        if (typeof plus !== 'undefined' && plus.globalEvent) {
          if (this._kbdShow) plus.globalEvent.removeEventListener('UIKeyboardWillShow', this._kbdShow);
          if (this._kbdHide) plus.globalEvent.removeEventListener('UIKeyboardWillHide', this._kbdHide);
        }
      } catch (e) { }
      this._kbdHandler = null;
      this._kbdShow = null;
      this._kbdHide = null;
      // #endif
    },
    onKbdChange(h) {
      h = h > 0 ? h : 0;
      this.kbdOpen = h > 0;
      // Android 由 adjustResize 收缩视口，无需手动垫高；iOS 才用 padding 垫高
      if (!this._isAndroid) this.kbdHeight = h;
      // 可视高变了：会话页重新量高并贴底，保证输入时仍停在最新消息
      if (this.tab === 'chat') {
        this.$nextTick(() => { this.measureChatView(); this.scrollToBottom(false); });
      }
    },
    onKbdRes(res) {
      this.onKbdChange((res && res.height) || 0);
    },
    // 输入框聚焦：键盘弹起 → 隐藏底部 tabBar。
    // Android 上部分机型不回调 uni.onKeyboardHeightChange，故以聚焦/失焦为主信号。
    onInputFocus() {
      // #ifdef APP-PLUS
      clearTimeout(this._kbdBlurTimer);
      this.kbdOpen = true;
      // #endif
    },
    // 输入框失焦：键盘收起。稍作延迟，避免「收起又立刻因其它控件聚焦弹起」时闪烁
    onInputBlur() {
      // #ifdef APP-PLUS
      clearTimeout(this._kbdBlurTimer);
      this._kbdBlurTimer = setTimeout(() => {
        this.kbdOpen = false;
        if (!this._isAndroid) this.kbdHeight = 0;
      }, 60);
      // #endif
    },
    // 读回本账号的历史聊天记录（chatStore 异步：H5 IndexedDB / App SQLite），
    // 按 vuex_uid 隔离，换号 / 登出互不串；没有历史时（首次进入）打欢迎语
    loadChat() {
      this._chatLoaded = true;
      chatStore.load().then((history) => {
        if (history && history.length) {
          if (this.messages.length) return; // 历史回来前用户已开口，以当前会话为准
          this.messages = history;
        } else if (!this.messages.length) {
          // 欢迎语要等页面「真正可见」后再开始，避免启动图阶段就上屏
          if (this.canSpeak) this.streamReply(WELCOME_TEXT, undefined, true); // silent：只显示不出声
          else this._pendingWelcome = true;
        }
      });
    },
    // 播报闸门：只有「首帧渲染完成(onReady) + 处于前台 + 首页内容已布局完成」且过了短延时
    // 之后才允许出声（兜掉启动图 / 进入转场 / 首屏重排）。之后回到本页立即打开。
    armSpeak(first) {
      if (this._pageReady !== true) return;
      clearTimeout(this._armTimer);
      // 已开过闸（非首次）：回到本页立即允许出声，不重复播问候语
      if (!first && this._everArmed) {
        this.canSpeak = true;
        this.flushWelcome();
        return;
      }
      // 首次：等首页真正布局完成（.hero 有尺寸）后再延时 300ms 开闸，
      // 避免「页面还没显示完就出声」。查询失败/超时不会阻塞开闸。
      this.waitHomeLaidOut().then(() => {
        this._armTimer = setTimeout(() => {
          if (this._pageHidden) return; // 等待期间已离开页面：交给下次 onShow 处理
          this._everArmed = true;
          this.canSpeak = true;
          this.flushWelcome();
          this.playGreeting(); // 冷启动问候语（每次冷启动一次，不落库、不进会话）
        }, 300);
      });
    },
    // 轮询等待首页主内容(.hero)布局完成；最多等 maxWait，避免 selector 异常时永不开闸
    waitHomeLaidOut(maxWait = 1500, interval = 100) {
      return new Promise(resolve => {
        const start = Date.now();
        const tick = () => {
          this.measureHomeLaidOut(ok => {
            if (ok || Date.now() - start >= maxWait) resolve(ok);
            else setTimeout(tick, interval);
          });
        };
        tick();
      });
    },
    measureHomeLaidOut(cb) {
      try {
        const q = uni.createSelectorQuery().in(this);
        q.select('.hero').boundingClientRect();
        q.exec(res => {
          const r = res && res[0];
          cb(!!(r && r.width > 0 && r.height > 0));
        });
      } catch (e) {
        cb(true); // 查询异常：不阻塞开闸
      }
    },
    // 闸门打开后补播欢迎语：会话里只显示文字（语音由 cold-start 问候语负责），
    // 期间用户已开口则丢弃
    flushWelcome() {
      if (!this._pendingWelcome) return;
      this._pendingWelcome = false;
      if (this.messages.length) return; // 排队期间用户已发问，以当前会话为准
      this.streamReply(WELCOME_TEXT, undefined, true); // silent：会话里只显示不出声
    },
    // 冷启动问候语：每次冷启动播一次（只出声，不写进会话、不落库）
    // 受「语音播报」开关控制；本次冷启动若已出现更新弹窗则跳过（策略甲）
    playGreeting() {
      if (!this.speakOn || !this.canSpeak) return;
      if (this._greetingTried || this._greetingSkipped) return;
      this._greetingTried = true;
      if (this.updatePopupVisible()) {
        this._greetingSkipped = true;
        return;
      }
      const dur = this.speakDuration(GREETING_TEXT);
      this._greetingActive = true;
      clearTimeout(this._greetingTimer);
      this._greetingTimer = setTimeout(() => { this._greetingActive = false; }, dur + 300);
      tts.speak(GREETING_TEXT, {
        onEnd: () => {
          // 语音真正读完 → 嘴型收尾（无 onEnd 回调的端由 avatarSay 时长兜底）
          this._greetingActive = false;
          clearTimeout(this._greetingTimer);
          if (this.avatarState === 'speak') {
            this.avatarState = 'idle';
            clearTimeout(this._speakTimer);
          }
        }
      });
      this.avatarSay('speak', dur); // 嘴型兜底（onEnd 未回调时按时长收起）
    },
    // 更新弹窗 / 下载进度是否正在展示（用于决定是否允许问候语出声）
    updatePopupVisible() {
      try {
        const s = this.$store && this.$store.state;
        return !!(s && (s.update_alert_show || s.update_progress_show));
      } catch (e) {
        return false;
      }
    },
    switchTab(t) {
      // 进入「会话」需登录：未登录先去登录页，登录成功自动回跳本页
      if (t === 'chat' && !this.checkLogin()) return;
      this.tab = t;
      if (t === 'chat') {
        this.measureChatView(); // tab 刚显示，重新量可视高（onReady 时是隐藏的，量到 0）
        this.scrollToBottom(false); // 进会话直接贴底最新消息，不播放「从顶到底」动画
      }
    },
    // 语音播报开关：切换时本地持久化，保证下次进入仍是用户上次的选择（默认打开）
    toggleSpeak() {
      this.speakOn = !this.speakOn;
      if (!this.speakOn) {
        tts.stop();
        this.avatarState = 'idle';
      }
      saveSpeakOn(this.speakOn);
      uni.showToast({ title: this.speakOn ? '语音播报已开启' : '已关闭语音播报', icon: 'none' });
    },
    // 按文本长度与当前语速估算朗读时长（中文 TTS 实测约 220~280ms/字，取 240 校准）。
    // 不再封顶：嘴型以 TTS 真实 onEnd 收尾（见 streamReply.onEnd / finishStream），
    // 这里的估算只作「无 onEnd 回调时」的兜底时长。
    speakDuration(text) {
      const rate = (tts.getOptions().rate) || 1;
      const len = String(text || '').length;
      return Math.max(1500, Math.round((len * 240) / rate));
    },
    // 让形象进入某状态并在时长后回到待机
    avatarSay(state, duration) {
      clearTimeout(this._speakTimer);
      this.avatarState = state;
      this._speakTimer = setTimeout(() => { this.avatarState = 'idle'; }, duration);
    },
    goMessage() {
      if (!uni.getStorageSync('token')) {
        uni.navigateTo({ url: '/pages/login/login' });
        return;
      }
      uni.navigateTo({ url: '/pages/message/index?&num=' + this.unread });
    },
    loadUnread() {
      if (!uni.getStorageSync('token')) return;
      getRequest(articleUnread).then(res => {
        if (res.data.code == 0) this.unread = res.data.data.un_read_num || 0;
      }).catch(() => { });
    },

    /* ---------------- 礼包推荐 ---------------- */
    loadGifts() {
      // 与首页「甄选礼包」同口径：is_gift=1（参数名 gift，见 pages/home/home.vue getGiftPackage）
      getRequest(mallGoodsList, { page: 1, limit: 20, gift: 1, sort: 'asc' }).then(res => {
        const { code, data } = res.data || {};
        const arr = Array.isArray(data) ? data : (data && data.list) || [];
        this.giftList = code === 0 ? arr : [];
        // 列表渲染后量一次商品行宽度，指示条才能算出滑动进度
        this.$nextTick(() => this.measureRecTrack());
      }).catch(() => { });
    },
    // 量一次「可视宽 / 内容宽」：uni 的 scroll 事件不带 clientWidth，只能自己量，
    // 否则算不出可滚动距离，指示条就永远停在起点（之前就是这个坑）
    measureRecTrack() {
      const q = uni.createSelectorQuery().in(this);
      q.select('.rec-scroll').boundingClientRect();
      q.select('.rec-row').boundingClientRect();
      q.exec(res => {
        if (!res || !res[0]) return;
        this._recViewW = res[0].width || 0;
        this._recContentW = (res[1] && res[1].width) || 0;
        this.recScrollable = this._recContentW - this._recViewW > 4;
      });
    },
    onRecScroll(e) {
      // 指示条跟随滑动进度（内容宽 > 可视宽时才有效）
      const d = e.detail || {};
      const max = (this._recContentW || d.scrollWidth || 0) - (this._recViewW || 0);
      if (max <= 0) {
        this.recBarX = 0;
        return;
      }
      const ratio = Math.min(1, Math.max(0, (d.scrollLeft || 0) / max));
      this.recBarX = Math.round(ratio * 28); // 轨道 60rpx、滑块 32rpx → 可移动 28rpx
    },
    formatPrice(price) {
      const n = parseFloat(price);
      if (!isFinite(n)) return price || '';
      return n % 1 === 0 ? String(n) : n.toFixed(2);
    },
    goGoods(g) {
      if (!g || !g.id) return;
      uni.navigateTo({ url: '/pages/mall/productDetails?id=' + g.id });
    },

    /* ---------------- 数字人动作 ---------------- */
    // 首页与会话页各有一个数字人实例，动作需要同步播放
    eachAvatar(method) {
      ['avatarHome', 'avatarChat'].forEach(k => {
        const a = this.$refs[k];
        if (a && typeof a[method] === 'function') a[method]();
      });
    },

    /* ---------------- 会话 ---------------- */
    scrollToBottom(animate = true) {
      // 进入会话 / 流式跟随时传 animate=false：直接定位到底部，避免「从顶到底」的跳动动画
      // （对齐 IM：进会话一眼在最底部最新消息，而不是先停在顶再滑下去）
      this.scrollAnimate = !!animate;
      // scroll-into-view 值不变不会重复触发，先清空再置底
      this.scrollInto = '';
      this.$nextTick(() => { this.scrollInto = 'chat-bottom'; });
    },
    // 用户头像加载失败（如 url 过期 / 跨域）回退默认头像
    onUserFaceError() {
      this._userFaceFailed = true;
    },
    // 快捷提问：切到会话并立即发问
    askQuick(q) {
      if (!this.checkLogin()) return; // 快速问答需登录
      this.tab = 'chat';
      this.ask(q.ask || q.text);
    },
    // 发一条消息并取回复
    ask(text) {
      const t = String(text || '').trim();
      if (!t) return;
      this.messages.push({ role: 'me', text: t, time: Date.now() });
      this.persistMessages();
      this.thinking = true;
      this.eachAvatar('playNod'); // 先点头「收到」，再进入思考
      this.avatarState = 'think';
      this.scrollToBottom();
      clearTimeout(this._replyTimer);
      this._replyTimer = setTimeout(() => {
        const res = answer(t); // 本地话术；接接口后此处改为请求（见 utils/ai/qa.js）
        this.thinking = false;
        this.streamReply(res.text, res.actions);
      }, THINK_DELAY);
    },

    /* ---------------- 信息流式回答（文字 / 播报 / 嘴型三者同步） ---------------- */
    // 统一节奏引擎：把整段回答的时长摊到每个字符上 ——
    //   每字基础 1 个权重；句末标点（。！？…换行）+6、次级标点（，、；：）+3，
    //   换算成「换气」停顿，停顿结束后按时间线自然追赶，观感与真人说话一致。
    //   - 文字流与语音相互独立：文字始终走快速 token 流（约 40 字/秒，接近常见 AI 助手），
    //     与是否播报无关；语音单独播放。语音进度只作「下限」兜底，保证「先出字、后出声」。
    streamReply(text, actions, silent) {
      const full = String(text || '');
      const msg = { role: 'ai', text: '', full: full, actions: [], streaming: true, time: Date.now() };
      this.messages.push(msg);
      this.follow = true; // 用户刚提问，回答从一开始就自动跟随
      this.scrollAnimate = false; // 高频跟底时关掉滚动动画，否则动画互相打断反而抖动
      this.scrollToBottom(false);
      this.eachAvatar('playWave'); // 回答前先挥手打招呼
      this.avatarState = 'speak'; // 输出期间保持「说话」嘴型

      const n = full.length;
      if (!n) {
        this.finishStream(msg, actions);
        return;
      }
      // 实际送读的文本（与 tts 内部 clean 同一规则），语音进度下标都基于它
      const spoken = tts.cleanText ? tts.cleanText(full) : full;
      const spokenLen = Math.max(1, spoken.length);

      // 文字上屏由「时间线」持续推进（见下方 tick），语音进度事件只当「下限」用：
      // 文字位置 >= 语音当前位置 + LEAD，确保「先出字、后出声」——
      // 即输出只会快于语音，绝不会慢于语音。关闭播报时走快速流式节奏。
      // 只有「开关打开 + 页面已展示（闸门）+ 非静默」时才真正出声（见 armSpeak）
      const speaking = this.speakOn && this.canSpeak && !silent;

      const speechMs = speaking ? this.speakDuration(spoken) : 0;
      // 文字流与语音是「两条独立路径」：文字始终走自己的快速 token 流
      // （与关闭播报时同速，约 40 字/秒，接近常见 AI 助手），不跟随朗读速度；语音单独播放。
      const total = Math.max(900, n * 24);
      // 语音进度只作「下限」兜底：万一某台设备文字流落后，就立即补到（语音位置 + LEAD），
      // 保证「先出字、后出声」。文字本就远快于语音，正常几乎不会触发。
      const LEAD_CHARS = Math.min(30, Math.max(6, Math.round(spokenLen * 1200 / Math.max(1, speechMs))));
      let speechFloor = 0; // 由语音进度推算出的文字「下限」（字符数）
      this._boundarySeen = false;
      this._ttsDone = false;
      if (speaking) {
        tts.speak(spoken, {
          onBoundary: (charIndex) => {
            // boundary 下标基于送读文本（clean 后），按比例映射回原文位置，再前置 LEAD
            this._boundarySeen = true;
            const pos = Math.min(n, Math.round((charIndex / spokenLen) * n) + LEAD_CHARS);
            if (pos > speechFloor) {
              speechFloor = pos;
              // 立即把文字推到这个下限：两帧之间语音也可能超过文字，这一步兜住
              if (msg.streaming && pos > msg.text.length) {
                msg.text = full.slice(0, pos);
                if (this.follow) this.scrollToBottom(false);
              }
            }
          },
          onEnd: () => {
            this._ttsDone = true;
            if (msg.streaming) {
              this.finishStream(msg, actions);
            } else if (this.avatarState === 'speak') {
              // 文字已流完、语音此刻才真正读完 → 嘴型收尾（不等估算时长）
              this.avatarState = 'idle';
              clearTimeout(this._speakTimer);
            }
          }
        });
        // 嘴型兜底截止：真实收尾以 onEnd 为准，这里留 50% 余量 + 2s，
        // 避免估算偏短时嘴型提前停；有 onEnd 的端会提前收尾。
        this._speakUntil = Date.now() + speechMs * 1.5 + 2000;
      } else {
        this._speakUntil = 0;
      }

      // 时间线：at[k] = 第 k 个字「应出现」的时刻（毫秒，自流开始计）。
      // 每字基础 1 权重，句末标点 +6、次级标点 +3 —— 形成「换气」停顿，停顿后追赶
      const HARD = /[。！？!?…\n]/;
      const SOFT = /[，、；;：:]/;
      let w = 0;
      const weights = new Array(n);
      for (let k = 0; k < n; k++) {
        const c = full[k];
        weights[k] = 1 + (HARD.test(c) ? 6 : SOFT.test(c) ? 3 : 0);
        w += weights[k];
      }
      const unit = total / w;
      const at = new Array(n);
      let acc = 0;
      for (let k = 0; k < n; k++) {
        acc += weights[k] * unit;
        at[k] = acc;
      }

      const t0 = Date.now();
      clearTimeout(this._streamTimer);
      let shown = 0;
      let lastScroll = 0;
      const tick = () => {
        const elapsed = Date.now() - t0;
        // 时间线推进文字：追到时间线允许的位置（停顿后一次补齐若干字，形成「停顿→连发」）
        while (shown < n && at[shown] <= elapsed) shown++;
        // 语音进度下限兜底：文字不得落后于（语音位置 + LEAD），避免「先出声后出字」
        if (speechFloor > shown) shown = Math.min(n, speechFloor);
        if (msg.text.length !== shown) msg.text = full.slice(0, shown);
        // 滚动跟随做 80ms 节流，不必每帧触发
        if (this.follow && Date.now() - lastScroll > 80) {
          lastScroll = Date.now();
          this.scrollToBottom(false);
        }
        // 文字流完即收尾（语音可能还在读后面，嘴型保持到预计读完时间，见 finishStream）
        if (shown >= n) {
          this.finishStream(msg, actions);
          return;
        }
        this._streamTimer = setTimeout(tick, 50);
      };
      this._streamTimer = setTimeout(tick, 180); // 「思考完→开口」前的小停顿
    },
    // 流式输出完成：恢复滚动动画、补齐行动按钮、落库。
    // 嘴型收尾：语音已真正读完（_ttsDone）就立即回待机；否则先按估算兜底，
    // 真实 onEnd 到达时会提前收尾（见 streamReply.onEnd）。
    finishStream(msg, actions) {
      clearTimeout(this._streamTimer);
      this._streamTimer = null;
      this.scrollAnimate = true;
      if (msg.full && msg.text.length < msg.full.length) msg.text = msg.full; // 边界模式收尾兜底
      msg.streaming = false;
      msg.actions = Array.isArray(actions) ? actions : [];
      const remain = this._speakUntil - Date.now();
      if (!this._ttsDone && remain > 200) {
        this.avatarSay('speak', remain);
      } else {
        this.avatarState = 'idle';
      }
      this.scrollToBottom();
      this.persistMessages();
    },
    // 中断流式输出（离开页面 / 切后台）：立即补全文字并落库，避免记录里残留半句
    finishStreamNow() {
      if (!this._streamTimer) return;
      clearTimeout(this._streamTimer);
      this._streamTimer = null;
      this.scrollAnimate = true;
      const last = this.messages[this.messages.length - 1];
      if (last && last.streaming) {
        if (last.full) last.text = last.full;
        last.streaming = false;
      }
      this.persistMessages();
    },
    // 量会话滚动区可视高：onChatScroll 判断「是否贴底」要用。
    // ⚠️ 必须在 tab 可见时量 —— onReady 时 v-show 隐藏，量到 0 会让「距底距离」全部算错，
    // 导致流式输出时 follow 被误判为「用户上滑」而停止跟底（文字全在视口外长，播完才跳底）。
    measureChatView() {
      this.$nextTick(() => {
        const q = uni.createSelectorQuery().in(this);
        q.select('#chatScroll').boundingClientRect();
        q.exec((res) => {
          if (res && res[0] && res[0].height) this._chatViewH = res[0].height;
        });
      });
    },
    // 会话滚动监听：
    // 1) 距底超过 120px 视为「用户在上滑翻历史」→ 暂停自动跟底，回到底部恢复；
    // 2) 滚到顶部附近触发加载更早的记录（loadMore 有防连发：需离开顶部后重新武装）
    onChatScroll(e) {
      const d = e.detail || {};
      // 可视高没量到（tab 尚未显示过）时先补量，本次事件不参与判断，避免误关跟随
      if (!this._chatViewH) {
        this.measureChatView();
        return;
      }
      const dist = (d.scrollHeight || 0) - (d.scrollTop || 0) - this._chatViewH;
      if (dist > 120) {
        this.follow = false;
      } else if (dist < 60) {
        this.follow = true;
      }
      if (d.scrollTop > 200) {
        this._topArmed = true;
      } else if (d.scrollTop < 80 && this._topArmed) {
        this._topArmed = false;
        this.loadMore();
      }
    },
    /* ---------------- 聊天记录分页（下拉到顶部加载更早） ---------------- */
    // 存储是全量，界面只渲染末尾 visibleCount 条；到顶部后扩大窗口并把
    // 「加载前的首条」设为锚点，视觉位置不跳变
    loadMore() {
      if (this.loadingMore || !this.hasMore) return;
      this.loadingMore = true;
      const anchor = 'msg-' + this.startIdx;
      this.visibleCount = Math.min(this.messages.length, this.visibleCount + PAGE_SIZE);
      this.$nextTick(() => {
        this.scrollInto = '';
        this.$nextTick(() => {
          this.scrollInto = anchor;
          this.loadingMore = false;
        });
      });
    },
    // 聊天记录落库：utils/ai/chatStore.js 按账号隔离（H5 IndexedDB / App SQLite）
    persistMessages() {
      chatStore.save(this.messages);
    },
    // 回答里的行动按钮跳转：
    // - tab 页（商城/学苑/我的）系统没有原生转场动画 → 先把整页「后撤」（缩放+淡出）再 switchTab，缓解硬切；
    // - 非 tab 页保留系统原生滑入动画，直接跳，不再叠加（避免双动画打架）。
    // 按压反馈由按钮的 hover-class 负责（见 .bubble-action--hover）。
    goAction(a) {
      if (!a || !a.url) return;
      if (a.tab) {
        this.receding = true;
        setTimeout(() => {
          uni.switchTab({ url: a.url, fail: () => { uni.navigateTo({ url: a.url }); } });
          // 跳转后复位，保证下次回到 AI 页不残留「后撤」状态
          setTimeout(() => { this.receding = false; }, 350);
        }, 190);
      } else {
        uni.navigateTo({ url: a.url, animationType: 'slide-in-right', animationDuration: 260, fail: () => { } });
      }
    },

    /* ---------------- 输入区 ---------------- */
    sendText() {
      if (!this.checkLogin()) return; // 发消息需登录
      const t = this.draft.trim();
      if (!t) return;
      this.draft = '';
      if (this.tab !== 'chat') this.tab = 'chat';
      this.ask(t);
    },
    toggleInputMode() {
      this.inputMode = this.inputMode === 'text' ? 'voice' : 'text';
      this.avatarState = this.inputMode === 'voice' ? 'listen' : 'idle';
      // #ifdef APP-PLUS
      if (this.inputMode === 'voice') {
        uni.hideKeyboard();
        // 切语音：输入框隐藏、键盘收起 → 复原底部 tabBar
        clearTimeout(this._kbdBlurTimer);
        this.kbdOpen = false;
        this.kbdHeight = 0;
      }
      // #endif
    },
    /* 录音：uni.getRecorderManager 真实录音；ASR 接口未定，先回文字兜底（见 sendVoice） */
    startRecord() {
      if (!this.checkLogin()) return; // 语音发送需登录
      this.recording = true;
      this.avatarState = 'listen'; // 聆听姿态：身体略前倾
      this.recordSeconds = 0;
      this.recordStartAt = Date.now();
      clearInterval(this._recordTimer);
      this._recordTimer = setInterval(() => {
        this.recordSeconds = Math.floor((Date.now() - this.recordStartAt) / 1000);
        if (this.recordSeconds >= 60) this.stopRecord();
      }, 200);
      const rec = this.ensureRecorder();
      if (!rec) {
        this.recording = false;
        clearInterval(this._recordTimer);
        uni.showToast({ title: '当前环境无法录音', icon: 'none' });
        return;
      }
      try {
        rec.start({
          duration: 60000, sampleRate: 16000, numberOfChannels: 1, encodeBitRate: 48000, format: 'mp3'
        });
      } catch (e) {
        this.recording = false;
        clearInterval(this._recordTimer);
        uni.showToast({ title: '当前环境无法录音', icon: 'none' });
      }
    },
    // 录音管理器回调只绑定一次（反复绑定会在部分端累积重复回调）；
    // H5 等不支持录音的环境返回 null，由调用方给出提示
    ensureRecorder() {
      if (this._recorderBound) {
        try { return uni.getRecorderManager(); } catch (e) { return null; }
      }
      try {
        const rec = uni.getRecorderManager();
        rec.onStop(this._onRecordStop);
        rec.onError(this._onRecordError);
        this._recorderBound = true;
        return rec;
      } catch (e) {
        return null;
      }
    },
    stopRecord() {
      if (!this.recording) return;
      const sec = Math.floor((Date.now() - this.recordStartAt) / 1000);
      if (sec < 1) {
        this.recording = false;
        clearInterval(this._recordTimer);
        try { uni.getRecorderManager().stop(); } catch (e) { }
        uni.showToast({ title: '说话时间太短', icon: 'none' });
        return;
      }
      // 记录时长，onStop 回调里用（录音管理器回调不带我们自己的上下文）
      this._recordDuration = sec;
      this.recording = false;
      clearInterval(this._recordTimer);
      try { uni.getRecorderManager().stop(); } catch (e) { }
    },
    cancelRecord() {
      if (!this.recording) return;
      this.recording = false;
      this._recordDuration = 0;
      clearInterval(this._recordTimer);
      try { uni.getRecorderManager().stop(); } catch (e) { }
    },
    _onRecordStop(res) {
      const sec = this._recordDuration || Math.round((res.duration || 0) / 1000) || 1;
      this._recordDuration = 0;
      this.eachAvatar('playNod'); // 录完点头回应
      this.sendVoice(res.tempFilePath, sec);
    },
    _onRecordError() {
      this.recording = false;
      clearInterval(this._recordTimer);
      uni.showToast({ title: '录音失败，请检查麦克风权限', icon: 'none' });
    },
    // 语音消息：先上屏（含时长），再给回复。
    // ⚠️ 对接 ASR（语音转文字）后：把 tempFilePath 上传识别，用识别文本替换下面的兜底文案。
    sendVoice(tempFilePath, duration) {
      if (this.tab !== 'chat') this.tab = 'chat';
      this.messages.push({ role: 'me', voice: true, duration: duration, src: tempFilePath, time: Date.now() });
      this.persistMessages();
      this.thinking = true;
      this.avatarState = 'think';
      this.scrollToBottom();
      clearTimeout(this._replyTimer);
      this._replyTimer = setTimeout(() => {
        this.thinking = false;
        const text = '收到你 ' + duration + ' 秒的语音啦～语音转文字还在接入中，先用文字给你回复：\n' +
          '可以问我「圆康是什么」「礼包怎么选」「怎么成为分销伙伴」，或者点右下角用文字告诉我。';
        this.streamReply(text);
      }, THINK_DELAY);
    }
  }
};
</script>

<style lang="less" scoped>
/* 主色沿用全局 @mainColor（styles/vars.less 已全局注入），
   页面专属的浅绿底与点缀色写成本文件局部变量，避免污染全局主题 */
@ai-bg-top: #DFFBEF; // 背景图顶部取色，用作兜底色
@ai-ink: #1F2A25;
@ai-gray: #8A948F;

.ai-page {
  position: relative;
  width: 100%;
  height: 100vh;
  overflow: hidden;
  display: flex;
  flex-direction: column;
  box-sizing: border-box;
  // 背景改由 static/ai/bg.png 整幅铺满（见下方 .bg-layer），这里只留兜底色
  background: @ai-bg-top;
  // 跳转过渡（仅 tab 跳转时加 .is-receding）：整页轻微后撤 + 淡出，缓解硬切
  transition: transform 0.2s ease-out, opacity 0.2s ease-out;

  &.is-receding {
    transform: scale(0.97);
    opacity: 0.5;
  }
}

/* 整页背景图：铺在内容之下，不参与交互。
   用 <image> 而不是 CSS background-image —— App 端打包后 CSS 里的 /static 路径
   在部分版本上解析不稳定，image 组件两端都可靠。 */
.bg-layer {
  position: absolute;
  left: 0;
  top: 0;
  right: 0;
  bottom: 0;
  pointer-events: none;
  z-index: 0;

  .bg-img {
    width: 100%;
    height: 100%;
    display: block;
  }
}

/* ---------------- ① 顶部 ---------------- */
.ai-header {
  position: relative;
  z-index: 2;
  flex-shrink: 0;
  display: flex;
  align-items: center;
  height: 96rpx;
  padding: 0 30rpx;
  box-sizing: content-box;

  .hd-logo {
    width: 200rpx;
    height: 76rpx;
  }

  .hd-tabs {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;

    .hd-tab {
      padding: 10rpx 26rpx;
      border-radius: 40rpx;
      font-size: 32rpx;
      font-weight: 700;
      color: #3C4742;
      line-height: 1;
      transition: all 0.18s;

      &.on {
        color: @mainColor;
        background: #FFFFFF;
        box-shadow: 0 6rpx 18rpx rgba(255, 85, 0, 0.12);
      }
    }
  }

  .hd-ops {
    display: flex;
    align-items: center;

    .hd-op {
      position: relative;
      width: 52rpx;
      height: 52rpx;
      display: flex;
      align-items: center;
      justify-content: center;

      &+.hd-op {
        margin-left: 22rpx;
      }

      // 语音播报与消息图标保持同尺寸，避免视觉上「一大一小」
      .hd-op-icon {
        width: 52rpx;
        height: 52rpx;
      }
    }

    .hd-badge {
      position: absolute;
      right: -8rpx;
      top: -6rpx;
      min-width: 30rpx;
      height: 30rpx;
      padding: 0 4rpx;
      border-radius: 15rpx;
      background: #FA5151;
      color: #FFFFFF;
      font-size: 20rpx;
      line-height: 30rpx;
      text-align: center;
      box-sizing: border-box;
    }
  }
}

/* ---------------- 中段滚动区 ---------------- */
.ai-body {
  position: relative;
  z-index: 1;
  flex: 1;
  min-height: 0;
}

/* ② 首页 */
.hero {
  // padding: 6rpx 0 24rpx;
  display: flex;
  flex-direction: column;
  align-items: center;

  // GIF 模式下形象靠左（参照设计稿：人物约占屏宽 28%，手掌距左边缘约 52rpx）
  .hero-fig-gif {
    align-self: flex-start;
    margin-left: 64rpx;
    padding-top: 60rpx;
  }

  // GIF 模式下两段文案也跟着靠左（设计稿里文案距左约 75rpx）
  &.hero-gif {
    align-items: flex-start;

    .hero-title,
    .hero-sub {
      margin-left: 64rpx;
    }
  }

  .hero-title {
    margin-top: 10rpx;
    font-size: 56rpx;
    font-weight: 800;
    color: @ai-ink;
    line-height: 1.2;
    letter-spacing: 1rpx;
  }

  .hero-sub {
    margin-top: 10rpx;
    font-size: 27rpx;
    color: @ai-gray;
    line-height: 1.2;
  }
}

/* 推荐问题：像聊天气泡一样「宽随内容」，超过一行自动换行 */
.quick-list {
  padding: 40rpx 38rpx 0;
  display: flex;
  flex-direction: column;
  align-items: flex-start; // 子项不拉伸，宽度由内容决定

  .quick-item {
    display: flex;
    align-items: center;
    align-self: flex-start;
    max-width: 100%; // 内容超宽时在此宽度内换行
    min-height: 100rpx;
    padding: 0 34rpx 0 14rpx;
    background: #FFFFFF;
    border-radius: 58rpx;
    box-shadow: 0 8rpx 24rpx rgba(31, 42, 37, 0.05);
    box-sizing: border-box;

    &+.quick-item {
      margin-top: 22rpx;
    }

    .quick-icon {
      width: 88rpx;
      height: 88rpx;
      border-radius: 50%;
      flex-shrink: 0;
    }

    .quick-text {
      margin-left: 22rpx;
      font-size: 30rpx;
      font-weight: 600;
      color: #2B3630;
      line-height: 1.4;
      white-space: normal; // 允许换行（uni-app 的 text 默认不换行）
      word-break: break-word;
    }
  }
}

/* 圆圆AI为您推荐 */
.rec-card {
  margin: 20rpx 38rpx 0;
  padding: 10rpx 0 18rpx 20rpx;
  background: #FFFFFF;
  border-radius: 36rpx;
  box-shadow: 0 8rpx 24rpx rgba(31, 42, 37, 0.05);

  .rec-head {
    display: flex;
    align-items: center;
    padding-right: 26rpx;

    .rec-head-avatar {
      width: 84rpx;
      height: 84rpx;
      border-radius: 50%;
      background: #F1FAF6;
      flex-shrink: 0;
    }

    .rec-head-title {
      margin-left: 20rpx;
      font-size: 34rpx;
      font-weight: 800;
      color: @ai-ink;
    }
  }

  .rec-scroll {
    margin-top: 10rpx;
    width: 100%;
    white-space: nowrap;

    .rec-row {
      display: inline-flex;
      align-items: flex-start;
    }

    .rec-item {
      width: 152rpx;
      margin-right: 20rpx;
      display: flex;
      flex-direction: column;

      .rec-img {
        width: 152rpx;
        height: 152rpx;
        border-radius: 16rpx;
        background: #F5F6F6;
      }

      .rec-name {
        margin-top: 14rpx;
        font-size: 26rpx;
        color: #2B3630;
        line-height: 1.3;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
      }

      .rec-price {
        margin-top: 6rpx;
        display: flex;
        align-items: baseline;
        color: @priceColor;

        .rec-sym {
          font-size: 22rpx;
          font-weight: 600;
        }

        .rec-num {
          font-size: 32rpx;
          font-weight: 700;
          line-height: 1;
        }
      }
    }
  }

  .rec-bar {
    position: relative;
    width: 60rpx;
    height: 8rpx;
    margin: 6rpx auto 0;
    border-radius: 4rpx;
    background: #EDF1EF;

    .rec-bar-active {
      width: 32rpx;
      height: 8rpx;
      border-radius: 4rpx;
      background: #C8D2CD;
      transition: transform 0.2s;
    }
  }
}

.body-bottom {
  height: 40rpx;
}

/* ③ 会话 */
.chat-list {
  padding: 24rpx 30rpx 20rpx;

  /* 会话页数字人：小尺寸 + 状态提示，回答时嘴型/身体动效可见 */
  .chat-hero {
    display: flex;
    align-items: center;
    margin-bottom: 26rpx;
    padding: 16rpx 24rpx;
    background: rgba(255, 255, 255, 0.66);
    border-radius: 28rpx;

    .chat-hero-status {
      margin-left: 18rpx;
      display: flex;
      flex-direction: column;

      .ch-name {
        font-size: 30rpx;
        font-weight: 700;
        color: @ai-ink;
        line-height: 1.2;
      }

      .ch-state {
        margin-top: 6rpx;
        font-size: 24rpx;
        color: @ai-gray;
        line-height: 1.2;
      }
    }
  }

  /* 加载更早的记录（分页提示） */
  .load-more {
    display: flex;
    justify-content: center;
    padding: 4rpx 0 26rpx;
    font-size: 24rpx;
    color: @ai-gray;
  }

  .msg {
    display: flex;
    align-items: flex-start;
    margin-bottom: 28rpx;

    .msg-face {
      width: 72rpx;
      height: 72rpx;
      border-radius: 50%;
      background: #FFFFFF;
      flex-shrink: 0;
    }

    .msg-body {
      max-width: 520rpx;
      display: flex;
      flex-direction: column;
    }

    .bubble {
      position: relative;
      padding: 22rpx 26rpx;
      background: #FFFFFF;
      border-radius: 8rpx 28rpx 28rpx 28rpx;
      box-shadow: 0 6rpx 20rpx rgba(31, 42, 37, 0.05);

      .bubble-text {
        font-size: 29rpx;
        color: #2B3630;
        line-height: 1.55;
        white-space: pre-wrap;
        word-break: break-word;
      }

      /* 流式输出中的打字机光标 */
      .stream-cursor {
        color: @mainColor;
        animation: ai-cursor 0.8s step-end infinite;
      }

      .bubble-mic {
        width: 34rpx;
        height: 34rpx;
        vertical-align: middle;
      }

      .bubble-voice {
        margin-left: 14rpx;
        font-size: 30rpx;
        color: #2B3630;
        vertical-align: middle;
      }

      .bubble-actions {
        margin-top: 18rpx;
        display: flex;
        flex-wrap: wrap;

        .bubble-action {
          padding: 12rpx 26rpx;
          margin: 0 16rpx 10rpx 0;
          border-radius: 30rpx;
          border: 2rpx solid fade(@mainColor, 45%);
          color: @mainColor;
          font-size: 26rpx;
          line-height: 1;
          // 按压反馈（体感舒适的关键）：点下瞬间轻微缩小 + 浅色填充
          transition: transform 0.12s ease, background-color 0.12s ease, opacity 0.12s ease;
        }

        // hover-class 按下态（与 .bubble-action 同级，保证 scoped 下也能命中）
        .bubble-action--hover {
          transform: scale(0.96);
          background-color: fade(@mainColor, 12%);
          opacity: 0.9;
        }
      }
    }
  }

  .msg-ai {
    .msg-body {
      margin-left: 18rpx;
    }
  }

  .msg-me {
    flex-direction: row-reverse;

    .msg-body {
      margin-right: 18rpx;
      align-items: flex-end;
    }

    .bubble {
      background: @mainColor;
      border-radius: 28rpx 8rpx 28rpx 28rpx;
      box-shadow: 0 6rpx 20rpx fade(@mainColor, 22%);

      .bubble-text {
        color: #FFFFFF;
      }
    }
  }

  /* 思考中的三点动画 */
  .bubble-typing {
    display: flex;
    align-items: center;
    padding: 26rpx 28rpx;

    .typing-dot {
      width: 12rpx;
      height: 12rpx;
      margin-right: 10rpx;
      border-radius: 50%;
      background: #B9C5BF;
      animation: ai-typing 1.1s ease-in-out infinite;

      &:nth-child(2) {
        animation-delay: 0.18s;
      }

      &:nth-child(3) {
        animation-delay: 0.36s;
        margin-right: 0;
      }
    }
  }
}

.chat-bottom {
  height: 10rpx;
}

@keyframes ai-rec {

  0%,
  100% {
    height: 12rpx;
  }

  50% {
    height: 34rpx;
  }
}

@keyframes ai-typing {

  0%,
  100% {
    transform: translateY(0);
    opacity: 0.5;
  }

  40% {
    transform: translateY(-8rpx);
    opacity: 1;
  }
}

@keyframes ai-cursor {

  0%,
  100% {
    opacity: 1;
  }

  50% {
    opacity: 0;
  }
}

/* ---------------- ④ 底部输入区 ---------------- */
.ai-inputbar {
  position: relative;
  z-index: 2;
  flex-shrink: 0;
  display: flex;
  align-items: center;
  margin: 0 30rpx 20rpx;
  padding: 0 26rpx 0 26rpx;
  height: 90rpx;
  background: #FFFFFF;
  border-radius: 48rpx;
  box-shadow: 0 10rpx 28rpx rgba(31, 42, 37, 0.08);

  // 左侧固定搜索图标（纯展示）
  .ib-search {
    width: 50rpx;
    height: 50rpx;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;

    image {
      width: 50rpx;
      height: 50rpx;
    }
  }

  .ib-input {
    flex: 1;
    height: 96rpx;
    margin-left: 32rpx;
    font-size: 29rpx;
    color: @ai-ink;
    background: transparent;
  }

  .ib-ph {
    color: #AEB8B3;
    font-size: 29rpx;
  }

  .ib-hold {
    flex: 1;
    height: 72rpx;
    margin-left: 16rpx;
    border-radius: 36rpx;
    // background: #F3F6F4;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 29rpx;
    color: #4A554F;

    &.holding {
      background: fade(@mainColor, 10%);
      color: @mainColor;
    }
  }

  /* 录音波形（装饰） */
  .ib-rec {
    display: flex;
    align-items: flex-end;
    height: 40rpx;
    margin-left: 16rpx;

    .ib-rec-bar {
      width: 6rpx;
      height: 14rpx;
      margin-left: 6rpx;
      border-radius: 3rpx;
      background: @mainColor;
      animation: ai-rec 0.7s ease-in-out infinite;

      &:nth-child(2) {
        animation-delay: 0.15s;
      }

      &:nth-child(3) {
        animation-delay: 0.3s;
      }
    }
  }

  // 右侧模式切换按钮（圆圈图标：文字模式=语音、语音模式=键盘）
  .ib-mode {
    width: 50rpx;
    height: 50rpx;
    flex-shrink: 0;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;

    image {
      width: 50rpx;
      height: 50rpx;
    }
  }

  .ib-send {
    width: 66rpx;
    height: 66rpx;
    flex-shrink: 0;
    border-radius: 50%;
    background: @mainColor;
    display: flex;
    align-items: center;
    justify-content: center;

    image {
      width: 36rpx;
      height: 36rpx;
    }
  }
}

/* 与 fixed 悬浮 tabBar 对齐（tabBar 内容高 120rpx + 16rpx 下边距） */
.tabbar-space {
  flex-shrink: 0;
  height: 140rpx;
  padding-bottom: constant(safe-area-inset-bottom);
  padding-bottom: env(safe-area-inset-bottom);
  box-sizing: content-box;
}
</style>
