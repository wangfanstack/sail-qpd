// 通话管理器（单例状态机）
// 所有通话状态迁移在此收敛：WS 下行 → 解析 → 更新 Vuex(store/call) → 驱动 RTC 进/退房 → 打开/关闭通话页。
// 依赖：
//   - store/call.js（响应式状态）
//   - utils/im/call/signaling.js（上下行）
//   - utils/im/call/rtc（双端 RTC 适配）
//   - utils/im/message.js（取本端 user_id）
import store from '@/store';
import messageBiz from '@/utils/im/message';
import db from '@/utils/im/db';
import groupBiz from '@/utils/im/group';
import signaling, { parseIncoming } from './signaling';
import getRtc from './rtc';
import permission from '@/common/permission';
import {
  CALL_STATE, CALL_ROLE, CALL_ACTION, CALL_TYPE, CONV_TYPE, REJECT_REASON,
  CALL_TIMEOUT, CALL_END_REASON, CALL_ERR, CALL_LIMIT, MEMBER_STATE,
} from './constant';

function nowMs() { return Date.now(); }
function genClientCallId() {
  return 'cc_' + nowMs() + '_' + Math.random().toString(36).slice(2, 8);
}

// 直通 logcat 的调试日志（APP 端用 plus.logger，JS console 不一定进 adb logcat）。
// 关键节点用它打印，便于 adb 抓取定位「卡在正在接通」的进房链路。
function clog(level, msg) {
  const line = '[CallManager] ' + String(msg);
  // #ifdef APP-PLUS
  try {
    if (plus && plus.logger && plus.logger.log) plus.logger.log(line);
  } catch (e) {}
  // #endif
  try {
    if (level === 'error') console.error(line); else console.log(line);
  } catch (e) {}
}

class CallManager {
  constructor() {
    this._inited = false;
    this._timers = {};
    this._pageOpened = false;
    this._bgListener = null;
    this._rtcReady = false;
    this._roomEntering = false; // 进房去重：HTTP accept 与下行 accept 回声可能各触发一次
    this._roomEntered = false;
    this._enteredCallId = '';   // 已进房的 callId：去重必须按通话维度，否则会拦截下一通电话
    this._pendingSyncConvId = null; // 刚结束通话的会话 id：供聊天页 onShow 消费并触发一次同步
    this._ringtone = null; // 来电响铃 AudioContext（未接通前循环播放，接通/结束时停止）
    this._profileLoaded = false; // 通话内资料缓存是否已兜底加载（DB + 信令昵称）
    // 最近一次结束的通话（callId + 时间戳）：用于防 invite 重放——WS 重连后服务端可能重发
    // 刚结束的 invite，若不去重，会 RESET 本地状态并重新打开通话页（表现为「挂断后又跳进通话界面」）。
    this._lastEndedCallId = '';
    this._lastEndedAt = 0;
    this._finishing = false; // 收尾幂等守卫：多路信令（end 回声 / TRTC 退房回调）并发收尾时不重复执行
  }

  // 进房相关的一次性标记复位（每通新通话开始 / 通话结束时都要调用）。
  // 必须复位，否则上一通残留的 _roomEntered=true 会让下一通在 _enterRoomAsCalleeOrCaller
  // 首行被直接 return，表现为「双方都停在正在接通、不倒计时」。
  _resetRoomFlags() {
    this._roomEntering = false;
    this._roomEntered = false;
    this._enteredCallId = '';
    this._pendingRemoteLeave = null;
  }

  // —— 初始化（在 store/im.js 的 initIM 中调用）——
  init() {
    if (this._inited) return;
    this._inited = true;
    // 前后台监听（方案 §5.3 第 4 点）
    // #ifdef APP-PLUS
    if (typeof plus !== 'undefined' && plus.push) {
      // 预留 V2 推送
    }
    // #endif
    // H5 的 visibilitychange 在页面内处理；这里仅记录标记
    this._onShow = () => this._onForeground();
    if (typeof document !== 'undefined' && document.addEventListener) {
      document.addEventListener('visibilitychange', this._onShow);
    }
    // 断线/冷启动对账在 WS 重连成功后由 store/im.js 调用 reconcile()
    // 冷启动后主动对账一次：被叫未收到推送时，进入会话列表即可看到「进行中通话」标记
    this.checkActiveCalls();
  }

  destroy() {
    if (!this._inited) return;
    this._inited = false;
    if (typeof document !== 'undefined' && document.removeEventListener) {
      document.removeEventListener('visibilitychange', this._onShow);
    }
    this._clearAllTimers();
    this._safeExitRoom();
  }

  get state() { return store.state.call; }

  // 按 user_id 反查昵称。契约 invite/cancel 等下行帧不携带昵称字段，需本地从好友/群成员列表补全，
  // 否则接收方顶部只会显示兜底文案「对方」。
  _resolvePeerName(peerId, convType, groupId) {
    const pid = messageBiz.stripUidPrefix(peerId);
    if (!pid) return '';
    const im = store.state.im || {};
    // 1) 好友备注 / 昵称
    const friends = im.friends || [];
    const f = friends.find((x) => messageBiz.stripUidPrefix(x.friend_id) === pid);
    const fn = (f && (f.remark || f.nickname || f.name)) || '';
    if (fn) return fn;
    // 2) 群成员昵称
    if (convType === CONV_TYPE.GROUP) {
      const gm = (im.groupMembers && im.groupMembers[groupId]) || [];
      const m = gm.find((x) => messageBiz.stripUidPrefix(x.user_id) === pid);
      if (m && m.nickname) return m.nickname;
    }
    // 3) 兜底：返回 user_id，避免空昵称
    return pid;
  }

  // ========== 对外入口：发起通话 ==========
  // opts: { convType, callType, convId, targetId?, groupId?, invitees?, peerName?, peerId? }
  async startCall(opts) {
    if (!(await this._ensureCallPermissions(opts.callType))) return; // 无权限则不发起（避免 TRTC -1317）
    if (this.state.active) {
      uni.showToast({ title: '您已在通话中', icon: 'none' });
      return;
    }
    const convType = opts.convType || (opts.groupId ? CONV_TYPE.GROUP : CONV_TYPE.SINGLE);
    const isGroup = convType === CONV_TYPE.GROUP;
    const clientCallId = genClientCallId();
    const payload = {
      client_call_id: clientCallId,
      conv_type: convType,
      call_type: opts.callType,
      conv_id: opts.convId,
    };
    if (isGroup) {
      payload.group_id = opts.groupId;
      payload.invitees = opts.invitees || [];
    } else {
      payload.to_user_id = opts.targetId;
    }

    // 预置本地状态（主叫）
    store.commit('call/RESET');
    this._resetRoomFlags();
    store.commit('call/SET', {
      active: true,
      role: CALL_ROLE.CALLER,
      callType: opts.callType,
      convType,
      convId: opts.convId,
      targetId: opts.targetId || opts.groupId,
      groupId: opts.groupId || '',
      peerName: opts.peerName || this._resolvePeerName(opts.peerId || opts.targetId, convType, opts.groupId) || '',
      peerId: opts.peerId || opts.targetId || '',
      status: CALL_STATE.CALLING,
      clientCallId,
    });
    if (isGroup) {
      // 主叫立即用「自己 + 被邀请成员」预置宫格（不依赖 member_update 下行），
      // 保证等待接通阶段也能看到所有受邀成员及其接通状态（微信风格）。
      const initialMembers = this._buildInitialGroupMembers([], payload.invitees, true);
      store.commit('call/SET_GROUP', { invitees: payload.invitees, members: initialMembers });
    }
    // 主叫方也可能未进入商信界面：兜底加载好友/群成员资料，保证成员条昵称/头像正确
    this._ensureProfiles();

    this._openPage(opts.callType);
    // 主叫未接通前循环播放来电铃音，按本地免提设置（speakerOn）决定听筒/外放
    this._playRingtone(this.state.speakerOn);

    try {
      const data = await signaling.invite(payload);
      store.commit('call/SET', {
        callId: data.call_id,
        roomId: data.room_id,
        sdkAppId: data.sdk_app_id,
        userSig: data.user_sig,
        expire: data.expire,
      });
      // 群聊已有 active 通话 → 引导加入而非报错
      if (data.already_active) {
        store.commit('call/SET', { alreadyActive: true, isJoinable: !!data.is_joinable });
        // 自动以 join 方式进入（契约 §8.6：展示加入按钮；这里直接尝试加入）
        if (data.is_joinable) {
          this._doJoin(data.call_id);
          return;
        }
      }
      this._startCallingTimer();
    } catch (e) {
      this._handleInviteError(e);
    }
  }

  _handleInviteError(e) {
    const code = e && e.code;
    if (code === CALL_ERR.SELF_BUSY) {
      // 群聊已有通话，引导加入
      store.commit('call/SET', { alreadyActive: true, isJoinable: true });
      // 尝试加入当前进行中的通话
      this._reconcileActive(store.state.call.convId);
      return;
    }
    if (code === CALL_ERR.PEER_BUSY) {
      store.commit('call/SET_END', { reason: CALL_END_REASON.BUSY });
      uni.showToast({ title: '对方忙线中', icon: 'none' });
      this._finishEnd();
      return;
    }
    uni.showToast({ title: (e && e.message) || '发起通话失败', icon: 'none' });
    this._finishEnd();
  }

  // ========== 下行分发 ==========
  onSignal(frame) {
    let parsed;
    try {
      parsed = parseIncoming(frame);
    } catch (e) {
      return;
    }
    const { action, body, meta } = parsed;
    if (!action) return;
    // 幂等：仅处理本会话相关动作；若本地无 active 通话，仅接受 invite
    switch (action) {
      case CALL_ACTION.INVITE: return this._onInvite(body, meta);
      case CALL_ACTION.ACCEPT: return this._onAccept(body, meta);
      case CALL_ACTION.REJECT: return this._onReject(body, meta);
      case CALL_ACTION.CANCEL: return this._onCancel(body, meta);
      case CALL_ACTION.BUSY: return this._onBusy(body, meta);
      case CALL_ACTION.HANGUP: return this._onHangup(body, meta, false);
      case CALL_ACTION.END: return this._onHangup(body, meta, true);
      case CALL_ACTION.NET_BROKEN_PEER: return this._onRemoteLeave(body, meta);
      case CALL_ACTION.TIMEOUT: return this._onTimeout(body, meta);
      case CALL_ACTION.MEMBER_UPDATE: return this._onMemberUpdate(body, meta);
      case CALL_ACTION.GROUP_INVITE: return this._onGroupInvite(body, meta);
      case CALL_ACTION.GROUP_CANCEL: return this._onGroupCancel(body, meta);
      case CALL_ACTION.JOIN: return this._onJoinEvent(body, meta);
      case CALL_ACTION.SWITCH_AUDIO: return this._onSwitchAudio(body, meta);
      case CALL_ACTION.REMOTE_LEAVE: return this._onRemoteLeave(body, meta);
      case CALL_ACTION.LEAVE: return this._onLeave(body, meta);
      default:
        console.warn('[CallManager] 未处理的动作', action);
    }
  }

  // —— 被叫收到邀请 ——
  _onInvite(body, meta) {
    const myId = messageBiz.myId();
    // 自己发出的邀请回推：忽略（不重复弹窗）
    if (body.inviter === myId) return;
    // 防 invite 重放：刚结束（6s 内）的同 callId 通话被服务端重发/补发 invite（WS 重连重放）时忽略，
    // 避免 RESET 本地状态并重新 _openPage 打开一个「只有对端+挂断按钮」的孤立通话界面。
    // 注意用 strip 后比较，兼容 user_ 前缀差异。
    const normCallId = String(body.call_id || '');
    if (this._lastEndedCallId && normCallId && this._lastEndedCallId === normCallId
      && nowMs() - this._lastEndedAt < 6000) {
      clog('log', '[onInvite] ✗ 刚结束的通话 invite 重放，忽略 call_id=' + normCallId);
      return;
    }
    // 已在进行中的通话：忽略重复 invite（幂等）
    if (this.state.active && this.state.callId && this.state.callId !== body.call_id) {
      // 不同通话：若本地是 caller 且对方也在别的通话，按服务端仲裁；这里忽略非当前 callId 的 invite
      if (this.state.role === CALL_ROLE.CALLER) return;
    }
    if (this.state.active && this.state.callId === body.call_id) return; // 去重

    store.commit('call/RESET');
    this._resetRoomFlags();
    // 先把邀请者昵称写入通话内资料缓存：未进入商信界面时 store.im.friends 为空，
    // 这里能立刻拿到昵称（body.inviter_name），避免初始「昵称显示为 user_id」。
    // 头像等信息由 _ensureProfiles 异步从本地 DB / 已连接 IM 补充。
    if (body.inviter) {
      const pid = messageBiz.stripUidPrefix(body.inviter);
      store.commit('call/SET_PROFILES', { [pid]: { name: body.inviter_name || '', avatar: '' } });
    }
    // 注意：此处同步置 pageOpened=true 与「active=true」同一 commit——
    // 本端收到来电必然要打开通话页（下方 _openPage），若不同步置位，
    // store.subscribe 会在 active=true 而 pageOpened=false 的瞬间触发悬浮球 sync()
    // 显示一帧（「弹出来电界面前悬浮球闪一下」，群聊因 _buildInitialGroupMembers 组装
    // 间隙更长更明显）。后台 navigateTo 失败时 _openPage 的 fail 回调会回退
    // pageOpened=false，悬浮球兜底显示（能力不受影响）。
    store.commit('call/SET', {
      active: true,
      role: CALL_ROLE.CALLEE,
      callId: body.call_id,
      callType: body.call_type,
      convType: body.conv_type,
      convId: body.conv_id,
      groupId: body.group_id || '',
      peerId: body.inviter,
      // 优先用信令昵称（已写入 profiles），好友/DB 到达后由 _syncPeerName 再次修正
      peerName: this.resolveProfile(body.inviter).name || '',
      status: CALL_STATE.RINGING,
      ringStart: nowMs(),
      inviter: body.inviter,
      minimized: false,
      pageOpened: true,
    });
    // 被叫立即用「邀请者 + 被邀请成员」预置宫格（不依赖 member_update 下行），
    // 保证来电屏能显示「谁邀请的」以及下方的被邀请成员列表（微信风格）。
    if (body.conv_type === CONV_TYPE.GROUP) {
      const initialMembers = this._buildInitialGroupMembers(
        [body.inviter],
        body.invitees || [],
        false
      );
      store.commit('call/SET_GROUP', {
        invitees: body.invitees || [],
        members: initialMembers,
      });
    }
    // 铃声/震动在通话页内处理（RINGING 态由通话页展示来电屏，两端一致）
    this._startRingingTimer();
    // 被叫未接通前循环播放来电铃音，强制外放（扬声器响铃）
    this._playRingtone(true);
    // 被叫收到邀请后，两端统一直接打开通话房间页（该页本身即来电屏，
    // status === RINGING 时显示接听/拒绝）。APP 无 document 无法 body 挂弹窗、
    // H5 也不再使用 body 弹窗，故两端交互完全一致。主叫已在 invite() 中经 _openPage 打开。
    if (this.state.role === CALL_ROLE.CALLEE) this._openPage(this.state.callType);

    this._ensureProfiles();
  }

  // —— 对方接听 ——
  _onAccept(body, meta) {
    clog('log', '[onAccept] enter call_id=' + body.call_id
      + ' state.callId=' + this.state.callId
      + ' role=' + this.state.role
      + ' status=' + this.state.status);
    if (this.state.callId !== body.call_id) { clog('log', '[onAccept] ✗ callId 不匹配，return'); return; }
    // 群聊 member_update 会持续带来 accept；这里仅在未进房时处理一次
    if (this.state.status === CALL_STATE.CONNECTED) { clog('log', '[onAccept] ✗ 已 CONNECTED，return'); return; }
    // 主叫没有自己的 accept 接口，靠下行 accept 进房；
    // 被叫的进房已在 accept() 的 HTTP 响应中用返回凭证完成，
    // 若这里再进房会与 HTTP accept 并发，先到的那次 sdkAppId 尚未写入（'' → 0）
    // 抛 INVALID_PARAMETER（实际后到的有效调用才真正进房，故「报错但通话正常」）。
    if (this.state.role !== CALL_ROLE.CALLER) { clog('log', '[onAccept] ✗ 非主叫，return'); return; }
    clog('log', '[onAccept] ✓ 主叫接听确认，进入进房流程');
    store.commit('call/SET', { status: CALL_STATE.CONNECTING });
    this._clearCallingTimer();
    this._clearRingingTimer();
    // 对方已接听：主叫本地铃声应立即停止（标准行为，也避免与 TRTC 音频会话争用）。
    // 不依赖后续进房流程，确保「正在接通」那一刻铃音即停。
    this._stopRingtone();
    this._enterRoomAsCalleeOrCaller();
  }

  // —— 对方拒绝 ——
  _onReject(body, meta) {
    if (this.state.callId !== body.call_id) return;
    const myId = messageBiz.myId();
    if (body.actor === myId) return; // 自己操作的回推忽略
    store.commit('call/SET_END', { reason: CALL_END_REASON.REJECT });
    uni.showToast({ title: '对方已拒绝', icon: 'none' });
    this._finishEnd();
  }

  // —— 对端取消（主叫取消）——
  _onCancel(body, meta) {
    if (this.state.callId !== body.call_id) return;
    const myId = messageBiz.myId();
    if (body.actor === myId) return;
    store.commit('call/SET_END', { reason: CALL_END_REASON.CANCEL });
    this._finishEnd();
  }

  // —— 对方忙线（服务端仲裁，仅推主叫）——
  _onBusy(body, meta) {
    if (this.state.callId !== body.call_id) return;
    if (this.state.role !== CALL_ROLE.CALLER) return; // 仅主叫感知
    store.commit('call/SET_END', { reason: CALL_END_REASON.BUSY });
    uni.showToast({ title: '对方忙线中', icon: 'none' });
    this._finishEnd();
  }

  // —— 超时未接听（服务端下推）——
  _onTimeout(body, meta) {
    if (this.state.callId !== body.call_id) return;
    store.commit('call/SET_END', { reason: CALL_END_REASON.TIMEOUT });
    this._finishEnd();
  }

  // —— 对方挂断 / 通话结束（服务端 action=end，契约 §4.5/§4.6）——
  // isEnd=true 表示服务端整通结束信令（action=end）：权威终态，无条件收尾。
  // isEnd=false 表示 action=hangup：可能是对方单方挂断的回推，保留 actor=自己 的回声忽略。
  _onHangup(body, meta, isEnd) {
    // 兼容不同服务端字段：无 call_id 时只要当前有进行中通话就处理（避免对端已挂断但本端不结束）
    if (body.call_id && this.state.callId !== body.call_id) return;
    if (!isEnd) {
      const myId = messageBiz.myId();
      // 忽略自己发出的挂断回声（主动挂断方也会收到服务端广播，actor=自己）→ 避免重复收尾
      if (body.actor && body.actor === myId) return;
    }
    // 服务端真正的结束信令是 action=end（携带 reason，如 hangup/cancel/timeout/error，契约 §4.6），
    // 单聊与群聊（最后一人离开）均为整通结束。群聊中途成员离开走 member_update + leave，不会到这。
    // 注意：end 的 actor 可能是最后触发整通结束的一方（包括我自己）——该帧对每位参与方都广播，
    // 若按 actor=自己 忽略会吞掉结束信令，导致最后一人「通话已结束但本端一直停在通话界面」。
    const reason = body.reason
      ? (CALL_END_REASON[String(body.reason).toUpperCase()] || CALL_END_REASON.HANGUP)
      : CALL_END_REASON.HANGUP;
    store.commit('call/SET_END', { reason });
    this._finishEnd();
  }

  // —— 群成员状态变更 ——
  _onMemberUpdate(body, meta) {
    if (this.state.callId !== body.call_id) return;
    const map = new Map();
    (body.members || []).forEach((m) => {
      const pid = messageBiz.stripUidPrefix(m.user_id);
      // 同一用户可能因 user_ 前缀差异重复出现，以 strip 后 userId 去重，保留最后一条
      // 注：member_update 下行仅含 user_id/state，不含昵称/头像，昵称由 _ensureProfiles 拉群成员列表补全
      map.set(pid, {
        userId: m.user_id,
        name: m.name || '',
        mic: m.mic !== false,
        camera: !!m.camera,
        // 显式 state 优先；缺失时按 'invited' 处理（避免被默认为 connected 导致「未接通却显示绿点」）
        state: m.state || 'invited',
      });
    });
    const members = Array.from(map.values());
    store.commit('call/SET', { members });
  }

  // —— 群聊中途邀请 ——
  _onGroupInvite(body, meta) {
    if (this.state.callId !== body.call_id) return;
    const names = (body.invitees || []).map((i) => i.name || i.user_id).join('、');
    uni.showToast({ title: '已邀请：' + names, icon: 'none' });
  }

  // —— 群主取消整个通话 ——
  _onGroupCancel(body, meta) {
    if (this.state.callId !== body.call_id) return;
    store.commit('call/SET_END', { reason: CALL_END_REASON.CANCEL });
    this._finishEnd();
  }

  // —— 群成员加入（本人 join 后收到 actor=自己）——
  _onJoinEvent(body, meta) {
    if (this.state.callId !== body.call_id) return;
    // 自己加入：确保进房
    if (body.actor === messageBiz.myId()) {
      this._enterRoomAsCalleeOrCaller();
    } else {
      this._upsertMember({ userId: body.actor, state: MEMBER_STATE.CONNECTED });
    }
  }

  // —— 视频转语音（群）——
  _onSwitchAudio(body, meta) {
    if (this.state.callId !== body.call_id) return;
    store.commit('call/SET', { callType: CALL_TYPE.VOICE, cameraOn: false });
  }

  // —— 第三层保险：对端异常退房（回调关闭时）——
  _onRemoteLeave(body, meta) {
    // 仅 RTC 远端离开回调会触发（通话已接通），不依赖 body.call_id（该回调只带 actor）
    if (this.state.status !== CALL_STATE.CONNECTED) return;
    const actor = body.actor || (meta && meta.fromUserId);
    this._pendingRemoteLeave = { actor, at: nowMs() };
    if (this._remoteLeaveTimer) clearTimeout(this._remoteLeaveTimer);
    // 对端退出房间即视为挂断/掉线：短延迟后主动结束，覆盖“服务端未下发 hangup 信令”的情况。
    // 短延时用于规避网络抖动误判；若期间收到正式 hangup，status 已改变则不会重复结束。
    this._remoteLeaveTimer = setTimeout(() => {
      if (this._pendingRemoteLeave && this.state.status === CALL_STATE.CONNECTED) {
        this._pendingRemoteLeave = null;
        if (this.state.convType === CONV_TYPE.GROUP) {
          if (actor) this._removeMember(actor);
          // 兜底：群聊所有其他成员都已离开（members 只剩本端/为空）→ 本端自动结束。
          // 覆盖服务端未及时下发 end、或 end 的 actor=自己 被旧逻辑吞掉导致「卡在通话界面」的场景。
          const myIdN = messageBiz.stripUidPrefix(messageBiz.myId());
          const others = (this.state.members || [])
            .filter((m) => messageBiz.stripUidPrefix(m.userId) !== myIdN);
          if (!others.length) {
            clog('log', '[onRemoteLeave] 群聊其他成员已全部离开，本端自动结束');
            this.hangup();
          }
        } else {
          this.hangup();
        }
      }
    }, 1500);
  }

  _onLeave(body, meta) {
    if (this.state.callId !== body.call_id) return;
    this._removeMember(body.actor);
  }

  // ========== 用户操作 ==========
  // 被叫接听
  async accept() {
    const callId = this.state.callId;
    if (!callId) return;
    if (!(await this._ensureCallPermissions(this.state.callType))) { this._stopRingtone(); return; } // 无权限则不接听，停铃
    store.commit('call/SET', { status: CALL_STATE.CONNECTING });
    this._clearRingingTimer();
    try {
      const data = await signaling.accept(callId);
      // 调试：打印 accept 响应，确认后端是否返回有效的 sdk_app_id / user_sig（当前为 0 即后端未配置 TRTC）
      store.commit('call/SET', {
        roomId: data.room_id, sdkAppId: data.sdk_app_id,
        userSig: data.user_sig, expire: data.expire,
      });
      this._closeInviteModal();
      this._openPage(this.state.callType);
      this._enterRoomAsCalleeOrCaller();
    } catch (e) {
      uni.showToast({ title: '接听失败', icon: 'none' });
      this._finishEnd();
    }
  }

  // 被叫拒绝
  async reject() {
    const callId = this.state.callId;
    if (!callId) return;
    this._clearRingingTimer();
    try { await signaling.reject(callId, REJECT_REASON.REJECT); } catch (e) {}
    store.commit('call/SET_END', { reason: CALL_END_REASON.REJECT });
    this._finishEnd();
  }

  // 主叫取消
  async cancel() {
    const callId = this.state.callId;
    this._clearCallingTimer();
    if (callId) {
      try { await signaling.cancel(callId); } catch (e) {}
    }
    store.commit('call/SET_END', { reason: CALL_END_REASON.CANCEL });
    this._finishEnd();
  }

  // 挂断（通话中 / 群成员离开）
  async hangup() {
    const callId = this.state.callId;
    if (!callId) { this._finishEnd(); return; }
    try { await signaling.hangup(callId); } catch (e) {}
    store.commit('call/SET_END', { reason: CALL_END_REASON.FINISH });
    this._finishEnd();
  }

  // 群聊中途加入（横幅/引导）
  async joinActive(convId) {
    if (!(await this._ensureCallPermissions(this.state.callType))) return; // 无权限则不加群通话
    const active = await signaling.getActive(convId);
    if (!active) { uni.showToast({ title: '当前没有进行中的通话', icon: 'none' }); return; }
    this._doJoin(active.call_id, active.call_type, active.conv_type, convId);
  }

  async _doJoin(callId, callType, convType, convId) {
    try {
      const data = await signaling.join(callId);
      store.commit('call/RESET');
      store.commit('call/SET', {
        active: true,
        role: CALL_ROLE.CALLEE,
        callId,
        callType: callType || data.call_type || this.state.callType || CALL_TYPE.VOICE,
        convType: convType || CONV_TYPE.GROUP,
        convId: convId || this.state.convId,
        groupId: this.state.groupId,
        status: CALL_STATE.CONNECTING,
        roomId: data.room_id,
        sdkAppId: data.sdk_app_id,
        userSig: data.user_sig,
        expire: data.expire,
      });
      this._openPage(this.state.callType);
      this._enterRoomAsCalleeOrCaller();
    } catch (e) {
      uni.showToast({ title: '加入失败', icon: 'none' });
    }
  }

  // 被叫冷启动/未收到 invite 信令（推送过期、WS 未补发）时，从服务端查到打给我的单聊来电：
  // 重建本端被叫状态并接听（用 accept 接口，而非 join），避免「加入失败」。
  // 群聊中途加入（本端未参与）仍走 _doJoin(join 接口)。
  async acceptActive(convId) {
    if (!(await this._ensureCallPermissions(this.state.callType))) return; // 无麦克风权限则不接听
    let active;
    try {
      active = await signaling.getActive(convId);
    } catch (e) { active = null; }
    if (!active || !active.call_id) {
      uni.showToast({ title: '当前没有进行中的通话', icon: 'none' });
      return;
    }
    const callId = active.call_id;
    // 群聊：本端未参与 → 中途加入
    if (active.conv_type === CONV_TYPE.GROUP) {
      this._doJoin(callId, active.call_type, active.conv_type, convId);
      return;
    }
    // 单聊：这是打给我的来电，用 accept 接口接听
    store.commit('call/RESET');
    store.commit('call/SET', {
      active: true,
      role: CALL_ROLE.CALLEE,
      callId,
      callType: active.call_type || CALL_TYPE.VOICE,
      convType: CONV_TYPE.SINGLE,
      convId,
      peerId: active.inviter || '',
      peerName: this.resolveProfile(active.inviter).name,
      inviter: active.inviter || '',
      status: CALL_STATE.RINGING,
      pageOpened: false,
    });
    // 冷启动未走 _onInvite，需主动兜底加载好友/群成员资料，保证头像/昵称可解析
    this._ensureProfiles();
    try {
      const data = await signaling.accept(callId);
      store.commit('call/SET', {
        roomId: data.room_id, sdkAppId: data.sdk_app_id, userSig: data.user_sig, expire: data.expire,
      });
      this._openPage(this.state.callType);
      this._enterRoomAsCalleeOrCaller();
    } catch (e) {
      uni.showToast({ title: '接听失败', icon: 'none' });
      this._finishEnd();
    }
  }

  // 被叫冷启动后，会话页对账发现「打给我的单聊来电」但本端无状态：重建本地被叫状态，
  // 让悬浮球显示「接听语音」入口（不自动进房，等用户点悬浮球接听），避免只靠横幅且点错接口。
  // 仅在本端无进行中通话时生效，避免覆盖正常 invite 流程。
  restoreIncoming(active, convId) {
    if (this.state.active) return;
    if (!active || !active.call_id) return;
    if (active.conv_type === CONV_TYPE.GROUP) return; // 群聊不经过此路径（走 join）
    const inviter = active.inviter || '';
    store.commit('call/RESET');
    store.commit('call/SET', {
      active: true,
      role: CALL_ROLE.CALLEE,
      callId: active.call_id,
      callType: active.call_type || CALL_TYPE.VOICE,
      convType: CONV_TYPE.SINGLE,
      convId,
      peerId: inviter,
      peerName: this.resolveProfile(inviter).name,
      inviter,
      status: CALL_STATE.RINGING,
      minimized: false,
      pageOpened: false,
    });
    // 冷启动未走 _onInvite，需主动兜底加载好友/群成员资料，保证头像/昵称可解析
    this._ensureProfiles();
  }

  // 群聊会中追加邀请
  async groupInvite(invitees) {
    const callId = this.state.callId;
    if (!callId) return;
    try {
      const data = await signaling.groupInvite(callId, invitees);
      const skipped = (data.skipped || []).map((s) => s.name || s.user_id).join('、');
      if (skipped) uni.showToast({ title: '已跳过：' + skipped, icon: 'none' });
    } catch (e) {
      uni.showToast({ title: '邀请失败', icon: 'none' });
    }
  }

  // 视频转语音
  async switchToAudio() {
    const callId = this.state.callId;
    if (!callId) return;
    store.commit('call/SET', { callType: CALL_TYPE.VOICE, cameraOn: false });
    try { await signaling.switchAudio(callId); } catch (e) {}
    const rtc = getRtc();
    if (rtc) rtc.switchToAudio();
  }

  // 静音切换
  toggleMute() {
    const next = !this.state.micMuted;
    store.commit('call/SET', { micMuted: next });
    const rtc = getRtc();
    if (rtc) rtc.setLocalAudioMute(next);
  }

  // 免提切换
  toggleSpeaker() {
    const next = !this.state.speakerOn;
    store.commit('call/SET', { speakerOn: next });
    const rtc = getRtc();
    if (rtc) rtc.setAudioRouteToSpeakerphone(next);
  }

  // 切换摄像头
  switchCamera() {
    const rtc = getRtc();
    if (rtc) rtc.switchCamera();
  }

  // 最小化（返回聊天页，保留通话）
  minimize() {
    store.commit('call/SET', { minimized: true, pageOpened: false });
    this._pageOpened = false;
    uni.navigateBack({ delta: 1, fail: () => {} });
  }

  // 恢复本端正在进行（未必接通）的通话页：悬浮球/单聊横幅点击入口。
  // 不要求 minimized——只要本端仍 active（calling/ringing/connecting/connected 任一）即可重开页面。
  // 幂等防重入：App.vue 的 onShow 与 checkArguments（newintent）都可能消费同一通知点击并调用
  // resumeCall()。若两次都执行，第一次 _pageOpened=false 复位会让 _openPage 的防重入失效，
  // 通话页被 navigateTo 两次 → 「点击来电通知跳转 2 次（先悬浮球界面，又从右侧展开）」。
  // 这里用 _resumePending 在 800ms 窗口内合并重复调用（覆盖两次 navigateTo 的时序间隔）。
  resumeCall() {
    if (!this.state.active) return;
    if (this._resumePending) return; // 已有一次恢复在途，合并重复触发
    // 通话页已打开（pageOpened=true）时直接返回——页面栈已有通话页，无需（也不应）重新
    // navigateTo（重复 navigateTo 同页面会出现「从右侧再展开一次」的双跳动画）。
    if (this.state.pageOpened && !this.state.minimized) return;
    this._resumePending = true;
    setTimeout(() => { this._resumePending = false; }, 800);
    store.commit('call/SET', { minimized: false, pageOpened: false });
    this._pageOpened = false;
    this._openPage(this.state.callType);
  }

  restorePage() {
    // 悬浮球点击恢复：无论是否最小化都重新打开通话页（最小化态才可点击，故恒重开）
    this.resumeCall();
  }

  // ========== 内部：进房 / 退房 ==========
  async _enterRoomAsCalleeOrCaller() {
    const callId = this.state.callId;
    clog('log', '[enterRoom] start callId=' + callId
      + ' _roomEntering=' + this._roomEntering
      + ' _roomEntered=' + this._roomEntered
      + ' _enteredCallId=' + this._enteredCallId
      + ' status=' + this.state.status);
    // 去重：被叫的 HTTP accept 与下行 accept 回声可能各触发一次，保证同一通话只进房一次。
    // 注意必须按 callId 判定——用全局布尔会把下一通电话一起拦掉。
    if (this._roomEntering) { clog('log', '[enterRoom] ✗ _roomEntering=true 去重 return'); return; }
    if (this._roomEntered && this._enteredCallId === callId) { clog('log', '[enterRoom] ✗ 已进房去重 return'); return; }
    if (this.state.status === CALL_STATE.CONNECTED && getRtc().inRoom) { clog('log', '[enterRoom] ✗ 已 CONNECTED+inRoom return'); return; }
    const rtc = getRtc();
    this._roomEntering = true;
    clog('log', '[enterRoom] → await _ensureRtc() ...');
    await this._ensureRtc();
    clog('log', '[enterRoom] → _ensureRtc() 完成，rtcReady=' + this._rtcReady);
    if (!this._rtcReady) {
      clog('error', '[enterRoom] ✗ RTC 未就绪，无法进房（TRTC 插件初始化失败）');
      console.error('[CallManager] RTC 未就绪，无法进房');
      this._roomEntering = false;
      uni.showToast({ title: '音视频初始化失败', icon: 'none' });
      this.hangup();
      return;
    }
    const myId = messageBiz.myId();
    // 开始进房即停止响铃：此时仍在循环播放的铃音会与 TRTC 音频会话（iOS AudioSession / Android AudioTrack）
    // 争用，导致 enterRoom + startLocalAudio 后双方音频轨无声。接听/拨通瞬间停铃是标准行为，也给 TRTC 让路。
    this._stopRingtone();
    // 计时起点在真正进房成功后再写（此处写会让「正在接通」的耗时被算进通话时长）
    store.commit('call/SET', { status: CALL_STATE.CONNECTING });
    let opts = {
      sdkAppId: this.state.sdkAppId,
      userId: myId,
      userSig: this.state.userSig,
      roomId: this.state.roomId,
      callType: this.state.callType,
    };
    // 凭证兜底：sdkAppId / userSig 缺失会让 enterRoom 抛 INVALID_PARAMETER（'sdkAppId cannot be 0'），
    // 根因多为某个上行接口（如 /call/accept）未返回有效 sdk_app_id / user_sig。
    // 契约提供 GET /call/usersig 独立签发，这里先兜底补齐，避免整通电话卡在「正在接通」。
    if (!this._isCredentialOk(opts)) {
      const fixed = await this._refillCredential();
      if (fixed) opts = Object.assign({}, opts, fixed);
    }
    if (!this._isCredentialOk(opts)) {
      console.error('[CallManager] 通话凭证无效，无法进房（检查后端 invite/accept 是否返回有效 sdk_app_id、user_sig、room_id）', {
        role: this.state.role,
        sdkAppId: opts.sdkAppId,
        userSig: opts.userSig ? String(opts.userSig).slice(0, 8) + '...' : opts.userSig,
        roomId: opts.roomId,
      });
      uni.showToast({ title: '通话配置缺失，无法进房', icon: 'none' });
      // 必须复位，否则 _roomEntering 恒为 true，本端此后所有进房都会被去重逻辑拦死
      this._roomEntering = false;
      this.hangup();
      return;
    }
    try {
      clog('log', '[enterRoom] → await rtc.enterRoom() ... roomId=' + opts.roomId
        + ' sdkAppId=' + opts.sdkAppId + ' callType=' + opts.callType);
      await rtc.enterRoom(opts);
      clog('log', '[enterRoom] ✓ rtc.enterRoom() resolve（onEnterRoom 成功回调），进入 CONNECTED');
      rtc.startLocalAudio();
      if (this.state.callType === CALL_TYPE.VIDEO) {
        // 视频：本地预览由通话页的 nvue 组件挂载后调用 startLocalPreview
        store.commit('call/SET', { cameraOn: true });
      }
      store.commit('call/SET', { status: CALL_STATE.CONNECTED, startTimestamp: nowMs() });
      // 套用当前免提状态（默认 speakerOn=false → 听筒）。TRTC 音频通话默认走扬声器外放，
      // 必须在接通后显式设置路由，否则「默认听筒」与「实际外放」不一致。
      if (rtc) rtc.setAudioRouteToSpeakerphone(this.state.speakerOn);
      this._roomEntered = true;
      this._enteredCallId = callId;
      // 接通瞬间：停止来电响铃；语音通话双方震动提醒（视频不震动，对齐微信）
      this._stopRingtone();
      this._vibrateOnConnected();
      this._roomEntering = false;
      this._startDurationTick();
    } catch (e) {
      this._roomEntering = false; // 允许失败后重试
      clog('error', '[enterRoom] ✗ 进房异常/失败: ' + (e && e.stack || e));
      console.error('[CallManager] 进房失败', e);
      uni.showToast({ title: '进房失败，请重试', icon: 'none' });
      // 进房失败说明本次通话无法建立：主动结束并复位状态（active 复位，避免阻塞后续被叫邀请弹窗），
      // 同时向对端下发 hangup 信令使对端及时退出。否则 active 长期为 true，下一次被叫 invite 会在
      // _onInvite 的「active && role===CALLER && callId 不同」分支被提前 return，表现为“被叫不弹窗”。
      this.hangup();
    }
  }

  _isCredentialOk(opts) {
    return !!(opts && Number(opts.sdkAppId) > 0 && opts.userSig && Number(opts.roomId) > 0);
  }

  // 用 GET /call/usersig 独立签发补齐 sdkAppId / userSig（room_id 只能来自 invite/accept/join，无法兜底）
  async _refillCredential() {
    try {
      const d = await signaling.getUsersig();
      if (!d || Number(d.sdk_app_id) <= 0 || !d.user_sig) return null;
      const patch = { sdkAppId: d.sdk_app_id, userSig: d.user_sig };
      store.commit('call/SET', Object.assign({ expire: d.expire }, patch));
      console.warn('[CallManager] 上行接口未返回有效凭证，已通过 /call/usersig 兜底补齐');
      // usersig 接口返回的 user_id 才是签名绑定的 TRTC userId，必须一致否则进房鉴权失败
      if (d.user_id) patch.userId = String(d.user_id);
      return patch;
    } catch (e) {
      console.error('[CallManager] 兜底获取 user_sig 失败', e);
      return null;
    }
  }

  _ensureRtc() {
    if (this._rtcReady) return Promise.resolve();
    const rtc = getRtc();
    if (!rtc) return Promise.resolve();
    // H5 的 init 是异步（需动态加载 SDK），必须 await，否则 enterRoom 会在 SDK 就绪前触发
    // 注意：APP 端 RtcApp.init 若因 TRTC 插件初始化失败而 reject，这里必须捕获并标记未就绪，
    // 否则 await this._ensureRtc() 会抛出 unhandled rejection，导致进房流程静默卡在「正在接通」。
    return Promise.resolve(rtc.init({
      onUserVideoAvailable: (p) => this._onUserVideoAvailable(p),
      onUserAudioAvailable: (p) => this._onUserAudioAvailable(p),
      onUserVoiceVolume: (p) => this._onUserVoiceVolume(p),
      onRemoteUserLeaveRoom: (p) => this._onRemoteLeave({ actor: p.userId }),
      onEnterRoom: () => {},
      onError: (p) => console.error('[rtc] error', p),
    })).then((ok) => {
      this._rtcReady = ok !== false;
      clog('log', '[ensureRtc] ✓ 完成，ok=' + ok + ' _rtcReady=' + (ok !== false));
      if (ok === false) console.error('[CallManager] RTC 初始化失败（H5 需 npm i trtc-sdk-v5 且站点为 HTTPS）');
    }).catch((e) => {
      this._rtcReady = false;
      clog('error', '[ensureRtc] ✗ RTC 初始化异常: ' + (e && (e.stack || e.message || e)));
      console.error('[CallManager] RTC 初始化异常', e);
    });
  }

  _onUserVideoAvailable(p) {
    store.commit('call/SET_REMOTE_VIDEO', { userId: p.userId, available: !!p.available });
  }
  _onUserAudioAvailable(p) {
    const uid = messageBiz.stripUidPrefix(p.userId);
    store.commit('call/SET_REMOTE_AUDIO', { userId: uid, available: !!p.available });
  }
  // 说话音量回调 → 计算「谁在说话」标记（仅对话成员列表内的成员参与）
  _onUserVoiceVolume(p) {
    const myId = messageBiz.myId();
    const incoming = (p && p.userVolumes) || [];
    // 归一化 userId：去除 user_ 前缀，保证 TRTC 回调里的 id 与服务端 member_update 的 id 可匹配
    const myIdN = messageBiz.stripUidPrefix(myId);
    const volMap = {};
    incoming.forEach((v) => {
      const id = messageBiz.stripUidPrefix(v.userId) || myIdN; // APP 回调中本地麦克风 userId 为空，归一到本端
      volMap[id] = (typeof v.volume === 'number') ? v.volume : 0;
    });
    const THRESHOLD = 3;
    const speaking = {};
    (this.state.members || []).forEach((m) => {
      speaking[messageBiz.stripUidPrefix(m.userId)] = (volMap[messageBiz.stripUidPrefix(m.userId)] || 0) > THRESHOLD;
    });
    speaking[myIdN] = (volMap[myIdN] || 0) > THRESHOLD;
    // 变化检测：避免每 300ms 都 commit 造成无谓的视图抖动
    const prev = this._speakingCache || {};
    let changed = Object.keys(speaking).length !== Object.keys(prev).length;
    if (!changed) {
      for (const k of Object.keys(speaking)) {
        if (!!speaking[k] !== !!prev[k]) { changed = true; break; }
      }
    }
    if (changed) {
      this._speakingCache = speaking;
      store.commit('call/SET_SPEAKING', speaking);
    }
  }
  // 解析通话成员的展示信息（昵称 + 头像），供通话页成员条渲染。
  // 查找优先级：好友(进过商信界面) → 群成员 → 通话内资料缓存(本地DB兜底+信令昵称) → 兜底 user_id。
  // 关键：用户未进入商信界面时 store.im.friends / groupMembers 为空，必须以通话内缓存兜底，
  // 否则「登录后直接接来电」会显示错误的昵称/头像。
  resolveProfile(userId) {
    const pid = messageBiz.stripUidPrefix(userId);
    const im = store.state.im || {};
    // 1) 好友（通讯录/会话已加载过）
    const f = (im.friends || []).find((x) => messageBiz.stripUidPrefix(x.friend_id) === pid);
    if (f) return { name: f.remark || f.nickname || f.name || pid, avatar: f.avatar || '' };
    // 2) 群成员（群详情已加载过）
    if (this.state.convType === CONV_TYPE.GROUP) {
      const gm = (im.groupMembers && im.groupMembers[this.state.convId]) || [];
      const m = gm.find((x) => messageBiz.stripUidPrefix(x.user_id) === pid);
      if (m) return { name: m.nickname || pid, avatar: m.avatar || '' };
    }
    // 3) 通话内资料缓存（本地 DB 持久数据 + 信令昵称/头像兜底）
    // 注意：缓存里的 name 可能来自信令下发的原始昵称，若该用户其实是我的好友且设过备注，
    // 仍应显示备注名（此处 friends 尚未加载时才会走到，故不与分支 1 冲突）。
    const p = (store.state.call.profiles || {})[pid];
    if (p && (p.name || p.avatar)) return { name: p.name || pid, avatar: p.avatar || '' };
    // 4) 兜底 user_id（call.vue 会显示首字母）
    return { name: pid, avatar: '' };
  }

  // 构造群通话初始成员宫格（主叫/被叫在尚未收到 member_update 下行时本地预置）。
  // inviterList: 已进房/发起方 userId 列表（主叫传自己，被叫传 inviter）；
  // invitees: 被邀请的 userId 列表；isCaller 表示本端是否为主叫。
  // 返回 call/members 结构：[{ userId, name, mic, camera, state }]，state 按是否本端/邀请方区分。
  _buildInitialGroupMembers(inviterList, invitees, isCaller) {
    const myId = messageBiz.stripUidPrefix(messageBiz.myId());
    const seen = new Set();
    const list = [];
    const push = (userId, state) => {
      const pid = messageBiz.stripUidPrefix(userId);
      if (!pid || seen.has(pid)) return;
      seen.add(pid);
      const p = this.resolveProfile(userId);
      list.push({
        userId,
        name: p.name || '',
        mic: true,
        camera: this.state.callType === CALL_TYPE.VIDEO,
        state,
      });
    };
    // 邀请者（已发起/已进房）标为 connected（主叫即本端，也标 connected，符合微信「我已在通话」观感）
    (inviterList || []).forEach((u) => push(u, MEMBER_STATE.CONNECTED));
    // 被邀请成员默认 invited（未接通）；主叫本端也可能出现在 invitees 中，去重后已置 connected
    (invitees || []).forEach((u) => {
      const pid = messageBiz.stripUidPrefix(u);
      // 主叫本端在 invitees 中时视为已进房（connected），其余为 invited
      push(u, isCaller && pid === myId ? MEMBER_STATE.CONNECTED : MEMBER_STATE.INVITED);
    });
    // 主叫/被叫本端若未出现在邀请者或 invitees 中，强制追加（确保自己一直在宫格里）
    if (!seen.has(myId)) {
      push(messageBiz.myId(), MEMBER_STATE.CONNECTED);
    }
    return list;
  }

  // 单聊同步 peerName：好友/群成员资料到达后，用 resolveProfile 的昵称回写 call/peerName。
  // 原因：_onInvite/startCall 时 store.im.friends 为空，peerName 会被 _resolvePeerName 兜底成
  // user_id；若只写入 profiles 缓存而不回写 peerName，call.vue 顶部昵称仍一直显示 user_id。
  // 规则：若 peerName 已是正确昵称（如信令 inviter_name 非空）则不覆盖，避免改回 pid。
  _syncPeerName() {
    if (this.state.convType === CONV_TYPE.GROUP) return; // 群聊不依赖 call/peerName
    const pid = messageBiz.stripUidPrefix(this.state.peerId);
    if (!pid) return;
    const cur = this.state.peerName || '';
    if (cur && cur !== pid) return; // 已有正确昵称（如 inviter_name），不覆盖
    const resolved = this.resolveProfile(this.state.peerId);
    const name = (resolved.name && resolved.name !== pid) ? resolved.name : cur;
    if (name && name !== cur) store.commit('call/SET', { peerName: name });
  }

  // 通话内资料缓存兜底加载：用户未进入商信界面时 store.im.friends/groupMembers 为空，
  // 必须从本地 DB 持久缓存 + 已连接的 IM 拉取好友（含头像），保证来电也能显示正确昵称/头像。
  async _ensureProfiles() {
    if (this._profileLoaded) return;
    this._profileLoaded = true; // 每通通话仅兜底一次
    const acc = {};
    const merge = (pid, name, avatar) => {
      if (!pid) return;
      const cur = acc[pid] || store.state.call.profiles[pid] || {};
      acc[pid] = { name: name || cur.name || '', avatar: avatar || cur.avatar || '' };
    };
    // 1) 本地 DB 持久缓存（登录后即使未进商信界面也可能有历史好友/群成员数据）
    try {
      const friends = (await db.getFriends()) || [];
      friends.forEach((f) => merge(messageBiz.stripUidPrefix(f.friend_id), f.remark || f.nickname || f.name, f.avatar));
    } catch (e) { /* ignore */ }
    if (Object.keys(acc).length) store.commit('call/SET_PROFILES', acc);
    this._syncPeerName(); // 本地 DB 好友到达后回写单聊昵称
    // 群聊：主动拉取群成员列表（含 nickname/avatar），这是群成员昵称/头像的权威来源。
    // member_update 下行仅含 user_id/state 不含昵称；未进商信界面时 store.im.groupMembers 也为空，
    // 必须以 groupBiz.fetchGroupMembers 补齐，否则昵称会回退成 user_id。
    if (this.state.convType === CONV_TYPE.GROUP && this.state.groupId) {
      // 离线兜底：本地 DB 群成员缓存（用户曾进过群详情时才有）
      try {
        const cache = (await db.getGroupMembers(this.state.groupId)) || [];
        const accG0 = {};
        cache.forEach((m) => {
          const pid = messageBiz.stripUidPrefix(m.user_id);
          if (pid) accG0[pid] = { name: m.nickname || '', avatar: m.avatar || '' };
        });
        if (Object.keys(accG0).length) store.commit('call/SET_PROFILES', accG0);
      } catch (e) { /* ignore */ }
      // 网络权威：拉取完整群成员列表，写入通话内缓存与会话级群成员缓存（双 key 兼容 conv_id/group_id）
      try {
        const members = (await groupBiz.fetchGroupMembers(this.state.groupId)) || [];
        const accG = {};
        members.forEach((m) => {
          const pid = messageBiz.stripUidPrefix(m.user_id);
          if (pid) accG[pid] = { name: m.nickname || '', avatar: m.avatar || '' };
        });
        if (Object.keys(accG).length) {
          store.commit('call/SET_PROFILES', accG);
          store.commit('im/SET_GROUP_MEMBERS', { groupId: this.state.groupId, members });
          store.commit('im/SET_GROUP_MEMBERS', { groupId: this.state.convId, members });
          // 关系链缓存闭环：群成员网络权威拉取后批量回写本地库（仅变更才写，事务原子执行）
          try { await db.batchUpsertGroupMembers(this.state.groupId, members); } catch (e) {}
          if (this.state.convId && this.state.convId !== this.state.groupId) {
            try { await db.batchUpsertGroupMembers(this.state.convId, members); } catch (e) {}
          }
        }
      } catch (e) { /* ignore */ }
    }
    // 2) 若 IM 已连接，主动拉取最新好友（含头像），覆盖 DB 陈旧数据
    const im = store.state.im || {};
    if (im.connected) {
      store.dispatch('im/refreshFriends').then(() => {
        const acc2 = {};
        (store.state.im.friends || []).forEach((f) => {
          const pid = messageBiz.stripUidPrefix(f.friend_id);
          if (pid) acc2[pid] = { name: f.remark || f.nickname || f.name || '', avatar: f.avatar || '' };
        });
        if (Object.keys(acc2).length) store.commit('call/SET_PROFILES', acc2);
        this._syncPeerName(); // 最新好友到达后回写单聊昵称
      }).catch(() => {});
    }
  }

  _safeExitRoom() {
    const rtc = getRtc();
    if (rtc) {
      try { rtc.exitRoom(); } catch (e) {}
    }
  }

  // ========== 内部：页面导航 ==========
  _openPage(callType) {
    if (this._pageOpened) return;
    // 乐观置 pageOpened=true：本端主动打开通话页时，需立刻同步，避免 navigateTo 异步回调前
    // store 处于 active 且 pageOpened=false，导致悬浮球闪现一帧再被通话页遮挡（不友好）。
    // 仅当 navigateTo 真失败（如后台被系统拦截）时，fail 回调回退为 false，悬浮球才会真正显示。
    this._pageOpened = true;
    store.commit('call/SET', { minimized: false, pageOpened: true });
    // APP 视频通话必须用 nvue 页面（原生 trtc 组件仅 nvue 可用，方案 §5.5）
    let url = '/pages/im/call/call';
    // #ifdef APP-PLUS
    if (callType === CALL_TYPE.VIDEO) url = '/pages/im/call/call-video';
    // #endif
    uni.navigateTo({
      url,
      success: () => { this._pageOpened = true; store.commit('call/SET', { minimized: false, pageOpened: true }); },
      fail: () => { this._pageOpened = false; store.commit('call/SET', { pageOpened: false }); },
    });
  }

  _closeInviteModal() {
    store.commit('call/SET', { ringing: false });
  }

  // ========== 内部：计时器 ==========
  _startCallingTimer() {
    this._clearCallingTimer();
    this._timers.calling = setTimeout(() => {
      // 本地兜底（方案 §5.3 第 8 点）：50s 未接通 → 自动结束并对账
      if (this.state.status === CALL_STATE.CALLING) {
        this.cancel();
      }
    }, CALL_TIMEOUT.CALLING_LOCAL);
  }
  _clearCallingTimer() { if (this._timers.calling) { clearTimeout(this._timers.calling); this._timers.calling = null; } }

  _startRingingTimer() {
    this._clearRingingTimer();
    this._timers.ringing = setTimeout(() => {
      if (this.state.status === CALL_STATE.RINGING) {
        // 被叫响铃超时：拒接（服务端也会下推 timeout）
        this.reject();
      }
    }, CALL_TIMEOUT.RINGING_LOCAL);
  }
  _clearRingingTimer() { if (this._timers.ringing) { clearTimeout(this._timers.ringing); this._timers.ringing = null; } }

  _startDurationTick() {
    if (this._timers.duration) return;
    this._timers.duration = setInterval(() => {
      if (this.state.status === CALL_STATE.CONNECTED) {
        const s = Math.floor((nowMs() - (this.state.startTimestamp || nowMs())) / 1000);
        store.commit('call/SET_DURATION', s);
      }
    }, 1000);
  }
  _clearDurationTick() { if (this._timers.duration) { clearInterval(this._timers.duration); this._timers.duration = null; } }

  _clearAllTimers() {
    this._clearCallingTimer();
    this._clearRingingTimer();
    this._clearDurationTick();
    if (this._remoteLeaveTimer) { clearTimeout(this._remoteLeaveTimer); this._remoteLeaveTimer = null; }
  }

  // ========== 内部：铃音与震动 ==========
  // 未接通前循环播放来电铃声（主叫/被叫播同一文件，区别在音频路由）：
  //   - 主叫：按本地免提设置（speakerOn）决定听筒/外放；
  //   - 被叫：强制外放（扬声器响铃）。
  // APP 端在 RTC 已 init 时通过 setAudioRouteToSpeakerphone 设置整个 App 输出设备（含此铃声）；
  // 未 init 或 H5 时降级为扬声器（H5 无听筒概念）。
  _playRingtone(speaker) {
    this._stopRingtone();
    // #ifdef APP-PLUS
    try { getRtc().setAudioRouteToSpeakerphone(speaker); } catch (e) {}
    // #endif
    // 铃声资源路径：优先用基座/打包均稳定的相对根路径 '/static/...'。
    // 注意：release 打包后 plus.io.convertLocalFileSystemURL('_www/...') 在部分机型
    // 解析出的路径 createInnerAudioContext 无法加载（表现为「基座响、打包不响」），
    // 故不再覆盖成 convertLocalFileSystemURL，根路径 /static 在 App 端由 WebView 正确映射到 _www。
    let src = '/static/im/ring.wav';
    const ctx = uni.createInnerAudioContext();
    ctx.src = src;
    ctx.loop = true;
    ctx.onError((e) => {
      console.warn('[CallManager] 响铃播放失败 src=' + src, e);
    });
    ctx.play();
    this._ringtone = ctx;
  }
  _stopRingtone() {
    if (this._ringtone) {
      try { this._ringtone.stop(); } catch (e) {}
      try { this._ringtone.destroy(); } catch (e) {}
      this._ringtone = null;
    }
  }
  // 语音通话接通时双方震动提醒（视频通话不震动，对齐微信）
  _vibrateOnConnected() {
    if (this.state.callType !== CALL_TYPE.VOICE) return;
    // #ifndef H5
    if (uni.vibrateShort) { try { uni.vibrateShort(); } catch (e) {} }
    // #endif
    // #ifdef H5
    if (navigator.vibrate) { try { navigator.vibrate(200); } catch (e) {} }
    // #endif
  }

  // 进房/采集前确保通话所需权限已授予；被拒则提示并引导去设置，返回 false 表示不应继续通话。
  // callType: 1 语音（仅需麦克风）/ 2 视频（需麦克风 + 相机）。
  // 仅原生端需要（H5 由浏览器 getUserMedia 弹窗授权，无需前置）。
  // 权限申请统一走 permission.requestAndroid → 由 colorful-uni-perm 插件全局处理
  // （先弹「权限说明」浮层、再弹系统授权、永久拒绝弹统一「去设置」引导），此处不再单独写弹窗。
  async _ensureCallPermissions(callType) {
    // #ifdef H5
    return true;
    // #endif
    // #ifndef H5
    try {
      const needCamera = callType === 2; // 视频通话需相机
      let ok = true;

      if (permission.isIOS) {
        // iOS record() 仅查询状态：null=未决定 1=已授权 0=已拒绝
        const micSt = await permission.requestIOS('record');
        if (micSt === 0) {
          uni.showModal({
            title: '需要麦克风权限',
            content: '通话需要麦克风权限，请在系统设置中开启后重试',
            confirmText: '去设置', cancelText: '取消',
            success: (r) => { if (r.confirm) permission.gotoAppSetting(); },
          });
          return false;
        }
        if (needCamera) {
          const camSt = await permission.requestIOS('camera');
          if (camSt === 0) {
            uni.showModal({
              title: '需要相机权限',
              content: '视频通话需要相机权限，请在系统设置中开启后重试',
              confirmText: '去设置', cancelText: '取消',
              success: (r) => { if (r.confirm) permission.gotoAppSetting(); },
            });
            return false;
          }
        }
        return true; // 未决定时由系统在使用时弹窗；已授权则直接通过
      }

      // Android：麦克风必查；视频额外查相机。均走插件统一流程。
      const micSt = await permission.requestAndroid('android.permission.RECORD_AUDIO');
      if (micSt !== 1) {
        // 永久拒绝由插件统一弹「去设置」引导；本次拒绝给轻提示
        if (micSt !== -1) uni.showToast({ title: '请允许麦克风权限后再通话', icon: 'none' });
        ok = false;
      }
      if (ok && needCamera) {
        const camSt = await permission.requestAndroid('android.permission.CAMERA');
        if (camSt !== 1) {
          if (camSt !== -1) uni.showToast({ title: '请允许相机权限后再视频通话', icon: 'none' });
          ok = false;
        }
      }
      return ok;
    } catch (e) {
      console.warn('[CallManager] 通话权限检查异常，降级放行', e);
      return true; // 检查异常不阻断（permission 模块不可用等）
    }
    // #endif
  }

  // ========== 内部：收尾 ==========
  _finishEnd() {
    // 幂等守卫：end 回声 + TRTC 退房回调 + 本地挂断可能并发触发收尾，只执行一次
    if (this._finishing) return;
    this._finishing = true;
    // 记录刚结束的通话 callId + 时间戳：供 _onInvite 防重放（WS 重连重发 invite 时不重开页面）
    this._lastEndedCallId = this.state.callId || '';
    this._lastEndedAt = nowMs();
    this._stopRingtone(); // 任一路径结束通话都停止来电响铃（覆盖取消/拒接/挂断/超时/忙线）
    this._clearAllTimers();
    this._safeExitRoom();
    // 释放 RTC 实例并复位初始化标记，确保下一次通话能重新 init + enterRoom。
    // 注意：这里原先写的是 this._rtc（该字段根本不存在）→ 抛异常被 catch 静默吞掉，
    // RTC 从未真正释放，且下面的标记复位一度遗漏，导致第二通电话永远进不了房。
    try {
      const rtc = getRtc();
      if (rtc && typeof rtc.destroy === 'function') rtc.destroy();
    } catch (e) {
      console.error('[CallManager] 释放 RTC 失败', e);
    }
    this._rtcReady = false;
    this._pageOpened = false;
    this._resetRoomFlags();
    // 通话结束「返回聊天页」时，由 chat.vue 的 onShow 以「回到本会话」这一事件为触发，
    // 确定性地调一次 im/syncConvLatest 把服务端补写的「通话记录」系统消息（call_record，msg_type=6，
    // 如「通话时长 02:00」）合并进内存。不再用 setTimeout 轮询猜服务端写入时机：
    //   - 事件驱动：挂断→通话页关闭→聊天页 onShow，时机精确，无需猜 800ms/2500ms；
    //   - 以服务端为真相源、合并去重，不会重复气泡；
    //   - 即便服务端写入稍慢，稍后 WS 实时推送到达 store 也会经聊天页响应式渲染补上。
    this._pendingSyncConvId = this.state.convId || null;
    // 短暂展示结束态后清理（由通话页/弹窗读 status=ended 展示原因）；
    // 同时复位 _finishing，使下一通通话的收尾守卫生效。
    setTimeout(() => {
      this._finishing = false;
      if (store.state.call.status === CALL_STATE.ENDED) {
        store.commit('call/RESET');
      }
    }, 1500);
  }

  // 通话结束后供聊天页 onShow 消费：返回刚结束通话的会话 id，并清空（一次性）。
  // chat.vue 据此在「回到本会话」时确定性触发一次 im/syncConvLatest，把服务端补写的
  // 通话记录系统消息合并进内存；事件驱动，避免定时器轮询猜服务端写入时机。
  consumeEndedConvId() {
    const cid = this._pendingSyncConvId;
    this._pendingSyncConvId = null;
    return cid;
  }

  // ========== 内部：成员管理（群聊）==========
  _upsertMember(m) {
    const list = this.state.members.slice();
    const pid = messageBiz.stripUidPrefix(m.userId);
    const i = list.findIndex((x) => messageBiz.stripUidPrefix(x.userId) === pid);
    if (i >= 0) list[i] = Object.assign({}, list[i], m);
    else list.push(m);
    store.commit('call/SET', { members: list });
  }
  _removeMember(userId) {
    const pid = messageBiz.stripUidPrefix(userId);
    const list = this.state.members.filter((x) => messageBiz.stripUidPrefix(x.userId) !== pid);
    store.commit('call/SET', { members: list });
  }

  // ========== 对账（断线/冷启动/重连）==========
  async reconcile(convId) {
    if (this.state.active) return; // 进行中无需对账
    const active = await signaling.getActive(convId);
    if (active) {
      // 存在进行中通话：弹横幅由聊天页处理；这里仅返回
      return active;
    }
    return null;
  }

  async _reconcileActive(convId) {
    const active = await signaling.getActive(convId);
      if (active && active.call_id !== this.state.callId) {
      this._doJoin(active.call_id, active.call_type, active.conv_type, store.state.call.convId);
    }
  }

  // 对账「本端进行中的来电」：冷启动 / 进入前台 / 会话列表刷新后调用。
  // 目的：被叫方在未收到推送（推送过期）时才打开 APP，进入会话列表页即可看到全局悬浮球并接听，
  // 无需进入会话详情。正常只有一个来电，故遍历本地单聊会话找到打给本端的那一通即止（不填充列表项）。
  // 仅在本端无进行中通话时生效，避免覆盖正常 invite / active 流程。群聊形式保持不变。
  async reconcileActiveCalls() {
    if (this.state.active) return; // 本端已在通话中无需对账
    if (typeof signaling.getActive !== 'function') return;
    try {
      const convs = (store.state.im && store.state.im.conversations) || [];
      const singleConvIds = convs
        .filter((c) => c.conv_type === CONV_TYPE.SINGLE && c.conv_id)
        .map((c) => c.conv_id);
      const me = uni.getStorageSync('im_user_id') || '';
      for (const cid of singleConvIds) {
        let active = null;
        try { active = await signaling.getActive(cid); } catch (e) { active = null; }
        // 找到打给本端的进行中单聊来电 → 重建本地被叫状态，全局悬浮球即可显示接听入口
        if (active && active.call_id && active.conv_type === CONV_TYPE.SINGLE
          && active.inviter && messageBiz.stripUidPrefix(active.inviter) === messageBiz.stripUidPrefix(me)) {
          this.restoreIncoming(active, cid);
          break; // 正常只有一个来电
        }
      }
    } catch (e) {
      console.error('[call] reconcileActiveCalls failed', e);
    }
  }

  // 供 store/im.js 在「会话列表刷新完成」后调用（冷启动/进入前台时列表已就绪）。
  // 注意：refreshConversations 在 fetch 完成并 commit 会话列表后才调用本方法，此时 conversations
  // 已填充，可直接对账。不引入防抖定时器，否则会在 fetch 完成前就执行、遍历到空列表而漏掉来电。
  checkActiveCalls() {
    this.reconcileActiveCalls();
  }

  _onForeground() {
    // 回到前台：若本地处于通话中但 RTC 掉线，重新进房
    if (this.state.active && this.state.status === CALL_STATE.CONNECTED) {
      const rtc = getRtc();
      if (rtc && !rtc.inRoom) {
        this._enterRoomAsCalleeOrCaller();
      }
    }
    // 回到前台：对账会话列表中进行中的通话（被叫冷启动未收到推送时，列表上即可见入口）
    this.reconcileActiveCalls();
  }

  // WS 重连成功：若通话进行中但 RTC 掉线，重新进房（对账）
  onWsOpen() {
    if (this.state.active && this.state.status === CALL_STATE.CONNECTED) {
      const rtc = getRtc();
      if (rtc && !rtc.inRoom) this._enterRoomAsCalleeOrCaller();
    }
  }
}

let _mgr = null;
export function getCallManager() {
  if (!_mgr) _mgr = new CallManager();
  return _mgr;
}
export default getCallManager;
