// APP 端 TRTC 适配（uni-app native plugin: TRTCCloudUniPlugin）
//
// 对接 TrtcCloud 真实 API（见 TrtcCloud/lib）：
//   - TrtcCloud 是「类」：必须用 TrtcCloud.createInstance() 取实例（new TrtcCloud() 不会初始化内部单例，
//     on/enterRoom 会因 _getInstance() 抛错而失败）
//   - 事件用 trtc.on(eventName, cb) 注册（不存在 setEventHandler）
//   - enterRoom(params, scene)：scene 为第二个参数（TRTCAppScene 枚举），不要放进 params
//   - startRemoteView(userId, streamType, viewId) / stopRemoteView(userId, streamType) 需传 streamType
//   - setAudioRoute(route) 传 TRTCAudioRoute 枚举；switchCamera(isFrontCamera) 传布尔
//
// 老的调用方通过 init(handlers) 注册回调；此处把 SDK 的 on* 事件转成 manager 期望的回调签名。
import TrtcCloud, {
  TRTCAppScene,
  TRTCVideoStreamType,
  TRTCAudioQuality,
  TRTCAudioRoute,
} from '@/TrtcCloud/lib';
import { CALL_TIMEOUT } from '@/utils/im/call/constant';

let _inst = null;
export function getAppRtc() {
  if (!_inst) _inst = new RtcApp();
  return _inst;
}

class RtcApp {
  constructor() {
    this.trtc = null;        // TrtcCloud 实例
    this._handlers = {};     // manager 注册的回调
    this._entered = false;   // 是否已成功进房
    this._frontCamera = true;
    this._enterRoomTimer = null; // 进房超时兜底定时器
    this._pendingEnter = null;   // 当前进房等待的回调（由 init 的 onEnterRoom 转发唤醒）
  }

  // 兼容旧调用（setEventHandler 已废弃，统一在 init 中通过 on() 注册）
  setEventHandler(handlers) { this._handlers = handlers || {}; }

  _emit(name, ...args) {
    const h = this._handlers[name];
    if (typeof h === 'function') {
      try { h(...args); } catch (e) { console.error('[rtc-app] handler error', name, e); }
    }
  }

  async init(handlers) {
    try {
      if (handlers) this._handlers = handlers;
      // 取消挂断时挂起的延迟销毁（避免误伤本实例上紧接着发起的新通话）
      if (this._destroyTimer) { clearTimeout(this._destroyTimer); this._destroyTimer = null; }
      // 复用已存在的实例；若已被 destroy，则重新创建。
      // 注意：必须用 TrtcCloud.createInstance()。该方法才会真正调用 TrtcCloudImpl._createInstance()
      // 初始化内部单例 trtcCloud；若用 new TrtcCloud()，实例方法 on/enterRoom 在调 _getInstance() 时会抛
      // “get trtcCloud failed, please create trtcCloud first”，导致进房永远失败、APP 端进不去房间。
      if (!this.trtc) {
        try { TrtcCloud.destroyInstance(); } catch (e) {}
        try {
          this.trtc = TrtcCloud.createInstance();
        } catch (e) {
          console.error('[rtc-app] createInstance 失败: ' + (e && (e.stack || e.message || e)));
          throw e;
        }
      }
      // 注册 SDK 事件，转成 CallManager 期望的回调签名
      // 注意：SDK 的 on 在部分实现下是「覆盖式」——后注册的会顶掉先注册的监听。
      // 因此全局只在这里注册一次 onEnterRoom，enterRoom 内部不再额外 on，
      // 而是复用本转发：在转发给 manager 的同时，唤醒 enterRoom 挂起的 Promise（若有）。
      const bind = (event, cb) => {
        try {
          this.trtc.on(event, cb);
        } catch (e) {
          console.error('[rtc-app] bind ' + event + ' 失败: ' + (e && (e.stack || e.message || e)));
          throw e;
        }
      };
      bind('onEnterRoom', (result) => {
        this._emit('onEnterRoom', { result });
        if (typeof this._pendingEnter === 'function') this._pendingEnter(result);
      });
      bind('onExitRoom', (reason) => this._emit('onExitRoom', { reason }));
      bind('onError', (code, message, extra) => this._emit('onError', { code, message, extra }));
      bind('onUserVideoAvailable', (userId, available) =>
        this._emit('onUserVideoAvailable', { userId, available }));
      bind('onUserAudioAvailable', (userId, available) =>
        this._emit('onUserAudioAvailable', { userId, available }));
      bind('onRemoteUserLeaveRoom', (userId) =>
        this._emit('onRemoteUserLeaveRoom', { userId }));
      bind('onUserVoiceVolume', (userVolumes, totalVolume) => {
        // 兼容：APP SDK 文档声明 userVolumes 为数组，但实际回调可能返回对象 { userId: volume }
        // 统一归一化为 [{ userId, volume }] 数组，避免 manager._onUserVoiceVolume 中 forEach 抛错
        let list = userVolumes;
        if (!Array.isArray(list)) {
          list = Object.keys(list || {}).map((id) => ({ userId: id, volume: list[id] }));
        }
        this._emit('onUserVoiceVolume', { userVolumes: list, totalVolume });
      });
      return Promise.resolve();
    } catch (e) {
      console.error('[rtc-app] init 抛错: ' + (e && (e.stack || e.message || e)));
      // 标记未就绪，让上层 _ensureRtc 能感知失败，而非静默卡住
      this._entered = false;
      return Promise.reject(e);
    }
  }

  enterRoom(opts) {
    if (!this.trtc) return Promise.reject(new Error('[rtc-app] 未初始化'));
    const scene = (opts.callType === 2)
      ? TRTCAppScene.TRTCAppSceneVideoCall
      : TRTCAppScene.TRTCAppSceneAudioCall;
    const params = {
      sdkAppId: Number(opts.sdkAppId),
      userId: String(opts.userId),
      userSig: opts.userSig,
      roomId: Number(opts.roomId),
    };
    // 关键修复：原生 TRTC 的 enterRoom 是「同步发起、异步回调结果」——进房成功/失败通过
    // onEnterRoom(result) 回调告知（result>0 成功，result<0 失败），而 enterRoom 本身返回值
    // 不可信（部分 uni-app 插件实现返回永远 pending 的 Promise 或不 resolve）。
    // 因此不能「乐观 await enterRoom 返回值」直接判定接通，否则会：
    //   - 立即 resolve → 假接通、计时提前开始；或
    //   - 永远 pending → 一直停『正在接通』、从不计时。
    // 这里改为以 onEnterRoom 回调为唯一判据：回调由 init 注册的转发统一唤醒（见 init 末尾），
    // 成功才 resolve（manager 据此置 CONNECTED 并开始计时），失败才 reject。
    return new Promise((resolve, reject) => {
      if (typeof this._pendingEnter === 'function') {
        // 防御：上一次进房未 settle 又发起新进房，先拒绝掉旧等待
        try { this._pendingEnter(-1); } catch (e) {}
      }
      let settled = false;
      const settle = (fn) => (arg) => {
        if (settled) return;
        settled = true;
        this._pendingEnter = null;
        if (this._enterRoomTimer) { clearTimeout(this._enterRoomTimer); this._enterRoomTimer = null; }
        fn(arg);
      };
      this._pendingEnter = (raw) => {
        const code = Number(raw && typeof raw === 'object' ? raw.result : raw);
        if (code > 0) {
          this._entered = true;
          settle(resolve)(code);
        } else {
          this._entered = false;
          const err = new Error('[rtc-app] 进房失败 onEnterRoom result=' + code);
          err.enterRoomResult = code;
          settle(reject)(err);
        }
      };
      // 超时兜底：超过 ENTER_ROOM 仍未收到 onEnterRoom，判为进房失败，避免永久停在「正在接通」
      this._enterRoomTimer = setTimeout(() => {
        settle(reject)(new Error('[rtc-app] 进房超时（未收到 onEnterRoom）'));
      }, CALL_TIMEOUT.ENTER_ROOM || 8000);
      try {
        this.trtc.enterRoom(params, scene);
      } catch (e) {
        this._entered = false;
        settle(reject)(e);
      }
    });
  }

  exitRoom() {
    if (!this.trtc) return;
    try { this.trtc.exitRoom(); } catch (e) { console.error('[rtc-app] exitRoom fail', e); }
    this._entered = false;
  }

  startLocalAudio() {
    if (!this.trtc) return;
    // 开启音量评估，驱动「谁在说话」视图（必须在 startLocalAudio 之前调用才生效）
    try { this.trtc.enableAudioVolumeEvaluation(300); } catch (e) { console.warn('[rtc-app] enableAudioVolumeEvaluation fail', e); }
    try { this.trtc.startLocalAudio(TRTCAudioQuality.TRTCAudioQualityDefault); } catch (e) { throw e; }
  }

  stopLocalAudio() {
    if (!this.trtc) return;
    try { this.trtc.stopLocalAudio(); } catch (e) { console.error('[rtc-app] stopLocalAudio fail', e); }
  }

  startLocalPreview(view) {
    if (!this.trtc) return;
    try { this.trtc.startLocalPreview(this._frontCamera, view); } catch (e) { throw e; }
  }

  stopLocalPreview() {
    if (!this.trtc) return;
    try { this.trtc.stopLocalPreview(); } catch (e) { console.error('[rtc-app] stopLocalPreview fail', e); }
  }

  startRemoteView(userId, view) {
    if (!this.trtc) return;
    try {
      this.trtc.startRemoteView(String(userId), TRTCVideoStreamType.TRTCVideoStreamTypeBig, view);
    } catch (e) { throw e; }
  }

  stopRemoteView(userId) {
    if (!this.trtc) return;
    try {
      this.trtc.stopRemoteView(String(userId), TRTCVideoStreamType.TRTCVideoStreamTypeBig);
    } catch (e) { console.error('[rtc-app] stopRemoteView fail', e); }
  }

  switchCamera() {
    this._frontCamera = !this._frontCamera;
    if (!this.trtc) return;
    try { this.trtc.switchCamera(this._frontCamera); } catch (e) { console.error('[rtc-app] switchCamera fail', e); }
  }

  setLocalAudioMute(mute) {
    if (!this.trtc) { console.warn('[rtc-app] 静音失败：trtc 未就绪'); return; }
    try { this.trtc.muteLocalAudio(!!mute); } catch (e) { console.error('[rtc-app] 静音失败', e); }
  }

  setAudioRouteToSpeakerphone(bool) {
    if (!this.trtc) return;
    try {
      this.trtc.setAudioRoute(bool ? TRTCAudioRoute.TRTCAudioRouteSpeaker : TRTCAudioRoute.TRTCAudioRouteEarpiece);
    } catch (e) { console.error('[rtc-app] setAudioRoute fail', e); }
  }

  switchToAudio() {
    if (!this.trtc) return;
    try { this.trtc.switchToAudio(); } catch (e) { console.error('[rtc-app] switchToAudio fail', e); }
  }

  destroy() {
    try { this.exitRoom(); } catch (e) {}
    // 关键：原生 exitRoom 是异步的，需等其向 TRTC 云服务上报"退房"后，对端才会收到
    // onRemoteUserLeaveRoom。若紧接着立刻 destroyInstance 会把原生实例立即撕毁，
    // 导致对端收不到 remote-leave（本端挂断时对方不自动挂断）。这里延迟销毁留出上行窗口。
    if (this._destroyTimer) clearTimeout(this._destroyTimer);
    this._destroyTimer = setTimeout(() => {
      try { TrtcCloud.destroyInstance(); } catch (e) {}
      this.trtc = null;
      this._entered = false;
      this._handlers = {};
    }, 500);
  }

  get inRoom() { return this._entered; }
}

export default RtcApp;
