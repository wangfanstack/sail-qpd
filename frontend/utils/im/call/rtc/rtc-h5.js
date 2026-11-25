// H5 端 RTC 适配层（trtc-sdk-v5）
// 文档：https://web.sdk.qcloud.com/trtc/webrtc/trtc-sdk-v5/index.html
// 依赖：npm i trtc-sdk-v5；站点必须 HTTPS（getUserMedia 安全上下文硬要求）。
// 未安装时所有方法走 try/catch 兜底，不阻塞前端流程。
//
// 注意：trtc-sdk-v5 的 API 与 v4（TRTCSDK）完全不同，常见坑：
//  - 没有 getMediaStream / updateLocalStream / startRemoteView / switchDevice；
//  - 本地采集用 startLocalAudio() / startLocalVideo({ view })；
//  - 远端订阅用 startRemoteVideo({ userId, streamType, view })；
//  - 静音用 updateLocalAudio({ mute }) / updateLocalVideo({ mute })；
//  - 切摄像头用 updateLocalVideo({ option: { useFrontCamera } })；
//  - 事件常量在 TRTC.EVENT.*（如 REMOTE_VIDEO_AVAILABLE），不再是 'onUserVideoAvailable' 这类字符串。
class TrtcH5Adapter {
  constructor() {
    this.trtc = null;
    this._TRTC = null;
    this._STREAM_MAIN = null;
    this._inRoom = false;
    this._listeners = {};
    this._localView = null;
    this._videoStarted = false;
    this._front = true;
    this._remoteStarted = new Set();
    this._audioUsers = new Set(); // 已发布音频的远端 userId（用于自动播放恢复）
    this._gestureBound = false;
  }

  isSupported() {
    return !!this.trtc; // 仅在 init() 成功加载 trtc-sdk-v5 后才为真
  }

  async init(handlers = {}) {
    this._listeners = handlers;
    // #ifndef H5
    return false;
    // #endif
    // #ifdef H5
    try {
      // 字面量 specifier：交给打包器静态分析并产出独立 chunk（生产环境必需）。
      // 不要加 @vite-ignore —— 那会让裸模块名残留在产物里，浏览器无法解析导致通话静默失败。
      const mod = await import('trtc-sdk-v5');
      const TRTC = mod.default || mod;
      this._TRTC = TRTC;
      this._STREAM_MAIN = TRTC.TYPE ? TRTC.TYPE.STREAM_TYPE_MAIN : 'main';
      // 上一通残留的实例必须先销毁，否则旧实例仍持有房间/设备，且事件会重复绑定
      if (this.trtc) {
        try { this.trtc.destroy(); } catch (e) {}
        this.trtc = null;
      }
      this.trtc = TRTC.create();
      this._bindEvents();
      return true;
    } catch (e) {
      console.error('[rtc-h5] 初始化失败（需先 npm i trtc-sdk-v5 并确保 HTTPS）', e);
      return false;
    }
    // #endif
  }

  _emit(name, payload) {
    const fn = this._listeners[name];
    if (typeof fn === 'function') fn(payload);
  }

  _bindEvents() {
    if (!this.trtc || !this._TRTC) return;
    const t = this.trtc;
    const E = this._TRTC.EVENT;
    t.on(E.ERROR, (e) => this._emit('onError', e));
    t.on(E.REMOTE_USER_ENTER, (e) => this._emit('onRemoteUserEnterRoom', { userId: e.userId }));
    t.on(E.REMOTE_USER_LEAVE, (e) => this._emit('onRemoteUserLeaveRoom', { userId: e.userId }));
    t.on(E.REMOTE_VIDEO_AVAILABLE, (e) => this._emit('onUserVideoAvailable', { userId: e.userId, available: 1 }));
    t.on(E.REMOTE_VIDEO_UNAVAILABLE, (e) => this._emit('onUserVideoAvailable', { userId: e.userId, available: 0 }));
    t.on(E.REMOTE_AUDIO_AVAILABLE, (e) => {
      this._audioUsers.add(e.userId);
      this._emit('onUserAudioAvailable', { userId: e.userId, available: 1 });
    });
    t.on(E.REMOTE_AUDIO_UNAVAILABLE, (e) => {
      this._audioUsers.delete(e.userId);
      this._emit('onUserAudioAvailable', { userId: e.userId, available: 0 });
    });
    // 说话音量回调：v5 通过 TRTC.EVENT.USER_VOICE_VOLUME 提供 volumeMap（{ userId: 0~100 }）
    if (E.USER_VOICE_VOLUME) {
      t.on(E.USER_VOICE_VOLUME, (e) => {
        const map = (e && e.result && e.result.volumeMap) || (e && e.volumeMap) || {};
        const userVolumes = Object.keys(map).map((id) => ({ userId: id, volume: map[id] }));
        this._emit('onUserVoiceVolume', { userVolumes, totalVolume: 0 });
      });
    }
    t.on(E.NETWORK_QUALITY, (e) => this._emit('onNetworkQuality', e));
  }

  async enterRoom({ sdkAppId, userId, userSig, roomId, callType }) {
    if (!this.trtc) return Promise.reject(new Error('not-ready'));
    await this.trtc.enterRoom({
      sdkAppId: Number(sdkAppId),
      userId: String(userId),
      userSig: String(userSig),
      roomId: Number(roomId),
      scene: 'rtc', // 通话场景：trtc-sdk-v5 的 scene 只接受 'rtc' | 'live'，'call' 是原生端枚举
    });
    this._inRoom = true;
    // v5 进房不自动采集/发布，需由下方 startLocalAudio() / attachLocalView() 显式触发
    // 同时挂一个手势监听，绕过浏览器自动播放限制（主叫侧进房发生在 WS accept 之后，已脱离点击手势）
    this._armAutoplayResume();
  }

  // 浏览器自动播放策略会拦截 enterRoom 后 SDK 自动发起的 audio.play()，
  // 需在用户手势（点击/触摸）上下文内调用 muteRemoteAudio(userId, false) 恢复远端音频播放。
  _armAutoplayResume() {
    if (this._gestureBound) return;
    this._gestureBound = true;
    const resume = () => {
      if (!this.trtc) return;
      let resumed = false;
      this._audioUsers.forEach((uid) => {
        try { this.trtc.muteRemoteAudio(uid, false); resumed = true; } catch (e) {}
      });
      // 已成功恢复过音频后解除监听：AudioContext 一旦解锁，后续远端音频由 SDK 自动播放
      if (resumed) this._disarmAutoplayResume();
    };
    window.addEventListener('pointerdown', resume);
    window.addEventListener('touchstart', resume);
    window.addEventListener('click', resume);
    this._autoplayResume = resume;
  }

  _disarmAutoplayResume() {
    if (!this._gestureBound) return;
    const resume = this._autoplayResume;
    window.removeEventListener('pointerdown', resume);
    window.removeEventListener('touchstart', resume);
    window.removeEventListener('click', resume);
    this._gestureBound = false;
    this._autoplayResume = null;
  }

  exitRoom() {
    if (!this.trtc) return;
    try { this.trtc.exitRoom(); } catch (e) {}
    this._inRoom = false;
    this._videoStarted = false;
    this._remoteStarted.clear();
    this._audioUsers.clear();
    this._disarmAutoplayResume();
  }

  async startLocalAudio() {
    if (!this.trtc) return;
    // 开启音量评估，驱动「谁在说话」视图（v5 在 startLocalAudio 前调用）
    try { this.trtc.enableAudioVolumeEvaluation(300); } catch (e) { console.warn('[rtc-h5] enableAudioVolumeEvaluation fail', e); }
    await this.trtc.startLocalAudio();
  }

  stopLocalAudio() {
    if (!this.trtc) return;
    try { this.trtc.stopLocalAudio(); } catch (e) {}
  }

  // 采集并发布本地视频（trtc-sdk-v5：startLocalVideo({ view })）
  async startLocalVideo(view) {
    if (!this.trtc) return;
    const v = view || this._localView;
    if (!v) return;
    this._localView = v;
    await this.trtc.startLocalVideo({ view: v });
    this._videoStarted = true;
  }

  async stopLocalVideo() {
    if (!this.trtc || !this._videoStarted) return;
    try { await this.trtc.stopLocalVideo(); } catch (e) {}
    this._videoStarted = false;
  }

  // 把本地视频挂到 DOM 元素（H5 用原生 video 元素），call.vue 视频通话时调用
  attachLocalView(el) {
    this._localView = el;
    if (!this.trtc || !this._inRoom) return;
    this.startLocalVideo(el);
  }

  // call.vue(H5) 关摄像头时调用，等同 stopLocalVideo
  stopLocalPreview() {
    this.stopLocalVideo();
  }

  // 订阅远端视频（trtc-sdk-v5：startRemoteVideo({ userId, streamType, view })）
  async startRemote(member) {
    if (!this.trtc || !member) return;
    const userId = String(member.userId);
    const view = member.localView;
    if (!view || this._remoteStarted.has(userId)) return;
    await this.trtc.startRemoteVideo({
      userId,
      streamType: this._STREAM_MAIN,
      view,
    });
    this._remoteStarted.add(userId);
  }

  async stopRemote(member) {
    if (!this.trtc || !member) return;
    const userId = String(member.userId);
    try {
      await this.trtc.stopRemoteVideo({ userId, streamType: this._STREAM_MAIN });
    } catch (e) {}
    this._remoteStarted.delete(userId);
  }

  // call.vue(H5) 直接按 userId + 元素订阅远端视频
  async attachRemoteView(userId, el) {
    if (!this.trtc || !el) return;
    userId = String(userId);
    if (this._remoteStarted.has(userId)) return;
    await this.trtc.startRemoteVideo({
      userId,
      streamType: this._STREAM_MAIN,
      view: el,
    });
    this._remoteStarted.add(userId);
  }

  async stopRemoteView(userId) {
    if (!this.trtc) return;
    userId = String(userId);
    try {
      await this.trtc.stopRemoteVideo({ userId, streamType: this._STREAM_MAIN });
    } catch (e) {}
    this._remoteStarted.delete(userId);
  }

  async setLocalAudioMute(mute) {
    if (!this.trtc) { console.warn('[rtc-h5] 静音失败：trtc 未就绪'); return; }
    // v5 用 updateLocalAudio({ mute }) 控制麦克风静音
    try {
      await this.trtc.updateLocalAudio({ mute });
    } catch (e) {
      console.error('[rtc-h5] 静音失败', e);
    }
  }

  setAudioRouteToSpeakerphone() {
    // H5 无法切换听筒/扬声器，忽略
  }

  async switchCamera() {
    if (!this.trtc) return;
    this._front = !this._front;
    try {
      await this.trtc.updateLocalVideo({ option: { useFrontCamera: this._front } });
    } catch (e) {
      console.warn('[rtc-h5] 切换摄像头失败', e);
    }
  }

  async switchToAudio() {
    await this.stopLocalVideo();
  }

  destroy() {
    this.exitRoom();
    // v5 需显式 destroy 释放实例，否则下次 create 的新实例与旧实例并存
    if (this.trtc) {
      try { this.trtc.destroy(); } catch (e) { console.error('[rtc-h5] destroy fail', e); }
      this.trtc = null;
    }
    this._listeners = {};
    this._localView = null;
    this._videoStarted = false;
  }

  get inRoom() { return this._inRoom; }
}

let _inst = null;
export function getH5Rtc() {
  if (!_inst) _inst = new TrtcH5Adapter();
  return _inst;
}
export default getH5Rtc;
