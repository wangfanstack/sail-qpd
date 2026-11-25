// 通话 Vuex 模块
// 由 CallManager 直接 commit 更新，通话页 / 弹窗 / 悬浮球 / 横幅均从此模块读取响应式状态。
import { CALL_STATE } from '@/utils/im/call/constant';

const state = {
  active: false, // 是否处于一通通话（含响铃/通话中）
  status: CALL_STATE.IDLE, // 状态机
  role: '', // caller / callee
  callType: 1, // 1 语音 2 视频
  convType: 1, // 1 单聊 2 群聊
  convId: '',
  callId: '',
  targetId: '',
  groupId: '',
  peerId: '',
  peerName: '',
  inviter: '',
  roomId: '',
  sdkAppId: '',
  userSig: '',
  expire: 0,
  clientCallId: '',

  micMuted: false,
  speakerOn: false,
  cameraOn: false,
  minimized: false, // 是否已最小化（显示悬浮球）
  pageOpened: false, // 通话页是否真正打开（navigateTo 成功）。后台来电时 navigateTo 失败，页未开但通话进行中，需据此显示入口

  // 计时
  startTimestamp: 0,
  durationSec: 0,

  // 群聊
  members: [], // [{ userId, name, mic, camera, state }]
  invitees: [], // 本次邀请的群成员 user_id 列表
  alreadyActive: false, // 群聊已有 active 通话（引导加入而非报错）
  isJoinable: false,

  // 会话列表「进行中通话」预览：{ [conv_id]: CallActiveInfo }，由 index 页拉取 active-groups 填充
  activeGroups: {},

  // 远端视频可用标记：{ [userId]: bool }
  remoteVideo: {},
  remoteAudio: {},

  // 正在说话标记：{ [userId]: bool }，由 RTC onUserVoiceVolume 回调驱动的「谁在说话」视图
  speaking: {},

  // 通话内成员资料缓存：{ [userId]: { name, avatar } }
  // 兜底用：当用户未进入商信界面时，store.im.friends / groupMembers 为空，
  // resolveProfile 优先用好友/群成员，其次退回本缓存（由 DB 持久数据 + 信令昵称填充）。
  profiles: {},

  // 结束原因（status=ended 时展示）
  endReason: '',
};

const getters = {
  isCalling: (s) => s.status === CALL_STATE.CALLING,
  isRinging: (s) => s.status === CALL_STATE.RINGING,
  isConnected: (s) => s.status === CALL_STATE.CONNECTED,
  isEnded: (s) => s.status === CALL_STATE.ENDED,
  isVideo: (s) => s.callType === 2,
  isGroup: (s) => s.convType === 2,
  durationText: (s) => {
    const d = s.durationSec || 0;
    const m = Math.floor(d / 60).toString().padStart(2, '0');
    const sec = (d % 60).toString().padStart(2, '0');
    return m + ':' + sec;
  },
};

const mutations = {
  RESET(s) {
    Object.assign(s, {
      active: false, status: CALL_STATE.IDLE, role: '', callType: 1, convType: 1,
      convId: '', callId: '', targetId: '', groupId: '', peerId: '', peerName: '',
      inviter: '', roomId: '', sdkAppId: '', userSig: '', expire: 0, clientCallId: '',
      micMuted: false, speakerOn: false, cameraOn: false, minimized: false, pageOpened: false,
      startTimestamp: 0, durationSec: 0, members: [], invitees: [],
      alreadyActive: false, isJoinable: false, remoteVideo: {}, remoteAudio: {}, speaking: {}, profiles: {},
      endReason: '',
    });
  },
  SET(s, patch) { Object.assign(s, patch); },
  SET_GROUP(s, { invitees, members }) {
    if (invitees) s.invitees = invitees;
    if (members) s.members = members;
  },
  SET_DURATION(s, sec) { s.durationSec = sec; },
  SET_END(s, { reason }) {
    s.status = CALL_STATE.ENDED;
    s.active = false;
    s.endReason = reason;
    s.minimized = false;
    s.pageOpened = false;
  },
  SET_REMOTE_VIDEO(s, { userId, available }) {
    s.remoteVideo = Object.assign({}, s.remoteVideo, { [userId]: available });
  },
  SET_REMOTE_AUDIO(s, { userId, available }) {
    s.remoteAudio = Object.assign({}, s.remoteAudio, { [userId]: available });
  },
  // 更新「谁在说话」标记：speaking 为 { [userId]: bool }
  SET_SPEAKING(s, speaking) {
    s.speaking = speaking || {};
  },
  // 合并写入通话内成员资料缓存：profiles 为 { [userId]: { name, avatar } }
  SET_PROFILES(s, profiles) {
    s.profiles = Object.assign({}, s.profiles, profiles || {});
  },
  // 用 active-groups 返回的 CallActiveInfo[] 重建 activeGroups 映射（key=conv_id）
  SET_ACTIVE_GROUPS(s, list) {
    const map = {};
    (list || []).forEach((c) => { if (c && c.conv_id) map[c.conv_id] = c; });
    s.activeGroups = map;
  },
};

const actions = {};

export default {
  namespaced: true,
  state,
  getters,
  mutations,
  actions,
};
