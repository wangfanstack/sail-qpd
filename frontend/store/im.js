// IM Vuex 模块：内存态 <-> 本地库 <-> 业务/WS 同步
import db from '../utils/im/db';
import ws from '../utils/im/ws';
import conversationBiz from '../utils/im/conversation';
import messageBiz from '../utils/im/message';
import friendBiz from '../utils/im/friend';
import groupBiz from '../utils/im/group';
import userBiz from '../utils/im/user';
import cleanupBiz from '../utils/im/cleanup';
import download from '../utils/im/download';
import constant from '../utils/im/constant';
import formatUtil from '../utils/im/format';
import previewBiz from '../utils/im/preview';
import token from '../utils/im/token';
import { setActiveUid, clearActiveUid } from '../utils/im/uid';
import auth from '../utils/im/auth';
import pinyin from '../utils/im/pinyin';
import { imErrorText, toastApiError } from '../utils/im/error';
// 桌面角标同步：App 端（Android 走原生插件厂商适配，iOS 走 plus.runtime）在底部未读变化时更新图标角标。
import keepAlive from '../utils/im/android-keepalive';
import getCallManager from '@/utils/im/call/manager';
import { CALL_ACTION } from '@/utils/im/call/constant';
import * as uploadBiz from '../utils/im/upload';

// 兜底识别通话信令：部分服务端可能用非 9/10 的 msg_type 下发，按 content.action 识别，
// 避免 _onInvite 不触发导致接听弹窗不出现。仅匹配通话相关 action，不影响普通消息。
function _isCallSignalByContent(frame) {
  try {
    const c = frame && frame.data && frame.data.content;
    if (!c) return false;
    const obj = typeof c === 'string' ? JSON.parse(c) : c;
    if (!obj || !obj.action) return false;
    return Object.values(CALL_ACTION).indexOf(obj.action) !== -1;
  } catch (e) { return false; }
}

const { CONV_TYPE, MSG_TYPE, MSG_STATUS, WS_FRAME, CACHE_TYPE, AUTO_CACHE_CELLULAR_MAX, SK_AUTO_CACHE_CELLULAR } = constant;

let _inited = false;

// App 前后台状态：通知栏只在后台/被杀时弹，前台走 UI（避免打扰）。原生角标仍反映真实未读。
let _appInBackground = false;
// #ifdef APP-PLUS
function initAppState() {
  try {
    if (plus.globalEvent && typeof plus.globalEvent.addEventListener === 'function') {
      plus.globalEvent.addEventListener('pause', () => { _appInBackground = true; });
      plus.globalEvent.addEventListener('resume', () => { _appInBackground = false; });
    }
  } catch (e) {}
}
initAppState();

// 当前是否位于「商信首页（会话列表）」。前台在该页时不弹通知（消息实时显示在列表，避免打扰）。
function isOnImIndex() {
  try {
    const pages = getCurrentPages();
    const cur = pages && pages[pages.length - 1];
    return cur && cur.route === 'pages/im/index';
  } catch (e) { return false; }
}
// #endif

// 取会话标题：优先 store 内已同步的会话名，避免通知栏显示成 conversation_id
function convTitleOf(convId) {
  if (!convId) return '';
  const list = state.conversations || [];
  const conv = list.find((c) => c.conv_id === convId);
  if (conv && conv.title) return conv.title;
  return '';
}

// 通知栏会话标题（与 ENSURE_CONV_DISPLAY / convFromMsg 口径统一）：
// 群聊=群名，单聊=对方备注/昵称；会话列表缺失标题（新会话首条 / 服务端未下发标题）时
// 从群/好友资料补全，避免通知标题回退成 conversation_id（与聊天页、列表展示同源）。
// 群匹配用归一化 group id（normalizeGroupId）：消息 conv_id 形如 group_grp_xxx / grp_xxx / conv_xxx，
// state.groups 的 group_id 是 grp_xxx，二者必须同源匹配，否则群名取不到、标题回退 groupXXX。
function notifyTitleOf(state, m, conv) {
  let title = (conv && conv.title) || '';
  if (m.conv_type === CONV_TYPE.GROUP) {
    // 群聊标题优先真实群名：会话列表可能还是 convFromMsg 生成的"群聊"占位，
    // 不能因 title 非空就短路，否则永远显示占位而非群名。
    if (title && title !== '群聊') return title;
    const norm = m.group_id || messageBiz.normalizeGroupId(m.conv_id);
    const g = (state.groups || []).find((x) => {
      if (x.conv_id === m.conv_id || x.group_id === m.conv_id) return true;
      if (norm && (x.group_id === norm || x.conv_id === norm)) return true;
      return false;
    });
    if (g && g.name) title = g.name;
    return title || '群聊';
  }
  if (title) return title;
  const pid = messageBiz.stripUidPrefix(m.from_user_id);
  const f = (state.friends || []).find((x) => messageBiz.stripUidPrefix(x.friend_id) === pid);
  if (f) title = f.remark || f.nickname || f.name || '';
  return title || (m.from_user_id ? messageBiz.stripUidPrefix(m.from_user_id) : '');
}

// 通知栏会话头像（与 ENSURE_CONV_DISPLAY / convFromMsg 口径统一）：
// 群聊=群头像，单聊=对方头像；优先会话列表已归一化的值，其次群/好友资料补全，
// 最后统一 formatAvatar 归一（相对路径补 IM 网关根地址），避免新会话/相对路径
// 导致原生下载失败而回退应用图标（这是「群聊通知头像偶尔不显示」的根因之一）。
// 群匹配同上：用归一化 group id 同源匹配，避免 group_grp_xxx 与 grp_xxx 形态不一致取不到群头像。
function notifyAvatarOf(state, m, conv) {
  let url = (conv && conv.avatar) || '';
  if (!url) {
    if (m.conv_type === CONV_TYPE.GROUP) {
      const norm = m.group_id || messageBiz.normalizeGroupId(m.conv_id);
      const g = (state.groups || []).find((x) => {
        if (x.conv_id === m.conv_id || x.group_id === m.conv_id) return true;
        if (norm && (x.group_id === norm || x.conv_id === norm)) return true;
        return false;
      });
      if (g) url = g.avatar || '';
    } else {
      const pid = messageBiz.stripUidPrefix(m.from_user_id);
      const f = (state.friends || []).find((x) => messageBiz.stripUidPrefix(x.friend_id) === pid);
      if (f) url = f.avatar || '';
    }
  }
  return formatUtil.formatAvatar(url);
}


// 消息类型 -> 缓存类型（决定本地落盘子目录）
function cacheTypeOfMsg(msgType) {
  if (msgType === MSG_TYPE.IMAGE) return CACHE_TYPE.IMAGE;
  if (msgType === MSG_TYPE.VIDEO) return CACHE_TYPE.VIDEO;
  if (msgType === MSG_TYPE.VOICE) return CACHE_TYPE.VOICE;
  if (msgType === MSG_TYPE.FILE) return CACHE_TYPE.FILE;
  return CACHE_TYPE.FILE;
}

// 读取当前网络类型（wifi/2g/3g/4g/5g/none/unknown）
function getNetworkType() {
  return new Promise((resolve) => {
    try {
      uni.getNetworkType({
        success: (r) => resolve(r.networkType || 'unknown'),
        fail: () => resolve('unknown'),
      });
    } catch (e) {
      resolve('unknown');
    }
  });
}

// 安全的 JSON 解析：解析失败返回 null，避免 WS 推送字段异常时整段逻辑崩溃
function safeParse(str) {
  if (str == null) return null;
  if (typeof str !== 'string') return str;
  try {
    return JSON.parse(str);
  } catch (e) {
    return null;
  }
}

// 当前登录用户的 IM user_id（IM 链路专用，与商城 vuex_uid 解耦）
// im_user_id 由 utils/im/user.js 的 fetchMe(/api/user/info) 写入
// vuex_uid 仅供商城接口使用（login.vue 写入 info.id），IM 链路一律不读 vuex_uid
// 注意：商城 ID 与 IM user_id 设计上保持一致（同一值），故历史混用不会数据错乱；
// 此处解耦是架构层面的改进：响应式需要、关注点分离、未来变更安全。
function myId() {
  return uni.getStorageSync('im_user_id');
}

// 内容指纹：仅取"服务端语义字段"，排除 local_path / thumbnail_local / status / seq 等
// 本地易变字段，用于在 client_msg_id 不一致时判定两条消息是否为同一条。
// 覆盖：服务端回推/离线消息未原样返回 client_msg_id，导致与本地乐观消息主键不同而重复。
function contentFingerprint(m) {
  const c = m.content_json || {};
  const norm = {
    text: c.text || '',
    url: c.url || c.thumbnail || '',
    name: c.name || '',
    duration: c.duration || 0,
  };
  return JSON.stringify(norm);
}

// 状态优先级：用于合并两条同一消息副本时，保留更"终态"的状态（SUCCESS/FAILED/RECALLED > SENDING）。
function betterStatus(a, b) {
  const rank = (s) => {
    if (s === MSG_STATUS.SUCCESS || s === MSG_STATUS.FAILED || s === MSG_STATUS.RECALLED) return 2;
    if (s === MSG_STATUS.SENDING) return 1;
    return 0;
  };
  return rank(b) >= rank(a) ? b : a;
}

// 合并两条"同一消息"的副本：base 为已保留的副本，incoming 为新到的副本。
// - 优先采用"真实"的 client_msg_id（不等于 msg_id 的那个），避免写入 msg_id 充当的占位 client_msg_id；
// - 其余字段：incoming 非空且 base 为空/0 时补入；status 取更终态；content_json 做浅合并（保留本地路径）。
function mergeMsgKeep(base, incoming) {
  const out = Object.assign({}, base);
  const mid = base.msg_id || incoming.msg_id || '';
  const realCid = [base.client_msg_id, incoming.client_msg_id].find((c) => c && c !== mid);
  out.client_msg_id = realCid || base.client_msg_id || incoming.client_msg_id || '';
  for (const k of Object.keys(incoming)) {
    if (k === 'client_msg_id' || k === 'content_json') continue;
    const v = incoming[k];
    if (v === undefined || v === null || v === '') continue;
    if (k === 'status') out.status = betterStatus(out.status, v);
    else if (out[k] === undefined || out[k] === null || out[k] === '' || out[k] === 0) out[k] = v;
  }
  if (incoming.content_json) {
    out.content_json = Object.assign({}, base.content_json || {}, incoming.content_json || {});
  }
  return out;
}

// 跨来源去重：把同一逻辑消息在不同来源（实时推送 / 历史分页 / 本地乐观）下的多条副本合并为一条。
// 判定为同一条的条件：非空 client_msg_id 相同，或 非空 msg_id 相同。
// 设计依据（见 websocket-api-docs.md）：
//   - msg_id 是「服务端消息唯一 ID」（HTTP 历史响应与 WS 推送帧都带），作为去重主键；
//   - client_msg_id 是「客户端幂等键」，仅 WS 推送帧携带，历史响应不含，故仅作缺失 msg_id 时的兜底键
//     （本地乐观发送 / 本地系统提示类消息在收到 msg_id 前只能靠它去重）。
// 旧逻辑仅按 client_msg_id||msg_id 单键去重：历史副本（toMsg 曾用 msg_id 兜底 client_msg_id）与实时副本
// 主键不同（如 "m_123" vs "c_xyz"）而被判为两条 -> 上划加载更多后消息重复显示。现以 msg_id 为主、双键交叉匹配。
function dedupeMessages(arr) {
  if (!Array.isArray(arr) || !arr.length) return arr || [];
  // 性能：seen 直接记录「键 -> result 下标」，命中重复时按下标 O(1) 原地合并，
  // 避免 result.indexOf 线性查找（否则大量重复时整体退化为 O(n²)，历史越长越慢）。
  const idxByKey = new Map(); // 'c:<cid>' / 'm:<mid>' -> result 下标
  const result = [];
  for (const raw of arr) {
    const m = raw || {};
    const cid = m.client_msg_id || '';
    const mid = m.msg_id || '';
    let idx = -1;
    if (mid && idxByKey.has('m:' + mid)) idx = idxByKey.get('m:' + mid);
    else if (cid && idxByKey.has('c:' + cid)) idx = idxByKey.get('c:' + cid);
    if (idx >= 0) {
      const merged = mergeMsgKeep(result[idx], m);
      result[idx] = merged;
      if (merged.msg_id) idxByKey.set('m:' + merged.msg_id, idx);
      if (merged.client_msg_id) idxByKey.set('c:' + merged.client_msg_id, idx);
      continue;
    }
    const rec = Object.assign({}, m);
    const newIdx = result.push(rec) - 1;
    if (mid) idxByKey.set('m:' + mid, newIdx);
    if (cid) idxByKey.set('c:' + cid, newIdx);
  }
  return result;
}

// 解析"应复用的本地 client_msg_id"，杜绝同一条消息出现两条：
// 1) client_msg_id 已在某会话存在 -> 直接复用（UPSERT/APPEND 会原地合并）
// 2) 带服务端 msg_id -> 按 (conv_id, msg_id) 跨会话去重
// 3) 自己发出的消息 -> 按"内容指纹 + 时间窗(60s)"匹配本地自己发的消息
//    （覆盖服务端回推自己消息时未回传 client_msg_id/msg_id 的回声）
function resolveDupClientMsgId(state, m) {
  if (m.client_msg_id) {
    for (const k in state.messages) {
      if ((state.messages[k] || []).some((x) => x.client_msg_id === m.client_msg_id)) return m.client_msg_id;
    }
  }
  if (m.msg_id) {
    for (const k in state.messages) {
      const hit = (state.messages[k] || []).find((x) => x.msg_id === m.msg_id && x.conv_id === m.conv_id);
      if (hit) return hit.client_msg_id;
    }
  }
  if (messageBiz.isSelfMsg(m.from_user_id)) {
    const fp = contentFingerprint(m);
    const t = m.create_time || Date.now();
    for (const k in state.messages) {
      const hit = (state.messages[k] || []).find((x) =>
        messageBiz.isSelfMsg(x.from_user_id) &&
        contentFingerprint(x) === fp &&
        Math.abs((x.create_time || 0) - t) < 60000
      );
      if (hit) return hit.client_msg_id;
    }
  }
  return m.client_msg_id;
}

// 从服务端会话列表按"对端用户 id"反查单聊会话 id。单聊会话 id 形如 single_{a}_{b}，
// 用 peerIdOf 可反解出对端。找不到返回 null（说明是尚未在服务端建好的新会话）。
function resolveSingleConvId(state, peerId) {
  // 兼容 friend_id 带 user_ 前缀与裸 id 两种格式（peerIdOf 已剥离前缀，故入参也需剥离）
  const pid = messageBiz.stripUidPrefix(peerId);
  const found = state.conversations.find(
    (c) => c.conv_type === CONV_TYPE.C2C && messageBiz.peerIdOf(c.conv_id) === pid
  );
  return found ? found.conv_id : null;
}

// 好友通过事件幂等记账：同对端 60s 内仅注入一次会话/消息。
// 同意方在 accept HTTP 成功后主动调用与 WS friend_accepted 帧双路到达，靠它去重；
// 但每次仍照常返回最终会话 id，供调用方（新的朋友页）凭此直接跳转聊天页。
const _acceptedSeen = {};

// 服务端预建会话（conversation_id）晚于本地临时会话（以对端 id 为 key）到达时，
// 把临时会话的消息整体并入服务端权威会话 id，并从列表移除临时项，避免出现两条同会话项。
function _upgradeFallbackConv(state, commit, peerId, convId) {
  if (!convId || convId === peerId) return;
  const hasTemp = state.conversations.some((c) => c.conv_id === peerId);
  const hasReal = state.conversations.some((c) => c.conv_id === convId);
  if (!hasTemp || hasReal) return;
  commit('MIGRATE_MESSAGES', { fromId: peerId, toId: convId });
  commit('REMOVE_CONVERSATION', peerId);
}

// ============ 发送链路：WS 优先，HTTP 兜底 ============
// 每条待确认消息维护一个超时定时器：经 WS 发出后若在 ACK_TIMEOUT 内未收到 ACK，
// 则自动回退 HTTP 发送，避免"连接已建立但 ACK 丢失"导致消息卡在发送中。
const _pending = {};
const ACK_TIMEOUT = 5000;

function clearSendFallback(clientMsgId) {
  const p = _pending[clientMsgId];
  if (p) {
    clearTimeout(p.timer);
    delete _pending[clientMsgId];
  }
}

function scheduleSendFallback(clientMsgId, fallback) {
  clearSendFallback(clientMsgId);
  _pending[clientMsgId] = {
    timer: setTimeout(() => {
      delete _pending[clientMsgId];
      fallback();
    }, ACK_TIMEOUT),
    fallback,
  };
}

// HTTP 兜底发送：成功写入 msg_id/seq 并置 SUCCESS，失败置 FAILED 并按约定错误码提示用户
function httpSendFallback(commit, { convId, sendId, convType, clientMsgId, msgType, content, refMsgId, extra }) {
  return messageBiz.pushToServer(convId, sendId, convType, msgType, content, clientMsgId, refMsgId, extra)
    .then((data) => {
      const seq = (data && (data.conv_seq || data.seq)) || 0;
      const msgId = (data && data.msg_id) || '';
      commit('UPDATE_MESSAGE', { convId, msg: { client_msg_id: clientMsgId, status: MSG_STATUS.SUCCESS, seq, msg_id: msgId } });
    })
    .catch((err) => {
      commit('UPDATE_MESSAGE', { convId, msg: { client_msg_id: clientMsgId, status: MSG_STATUS.FAILED } });
      // 鉴权类错误（20000-20003）由 net.js 直接跳转登录，不再重复提示
      if (err && auth.isTokenUnauthorized(err.code)) return;
      uni.showToast({ title: imErrorText(err && err.code, '消息发送失败，请稍后重试'), icon: 'none' });
    });
}

// WS 优先发送；返回是否走了 WS 路径（true=已发出等待 ACK，false=直接走了 HTTP 兜底）
// 发送帧（见《前端对接消息发送模块说明报告》3.5.2）：type=message，data={to_user_id|group_id,msg_type,content(字符串),client_msg_id}。
// 注：conversation_id / from_user_id 由服务端分配/强制，客户端无需发送。
async function dispatchSend({ commit }, { convId, sendId, convType, clientMsgId, msgType, content, refMsgId, extra }) {
  // 群聊发送需使用真实群 id（grp_xxx），而非服务端会话 id（conv_xxx）。
  // sendId 由调用方显式传入：通讯录进入=groupId；会话列表进入=从会话对象解析出的真实群 id。
  const targetId = convType === CONV_TYPE.GROUP ? (sendId || convId) : messageBiz.peerIdOf(convId);
  const data = {
    client_msg_id: clientMsgId,
    msg_type: msgType,
    content: messageBiz.buildWireContent(msgType, content),
    // 引用以独立字段下发（见接口文档）：文本消息 content 必须为纯文本，引用不能塞进 content
    ref_msg_id: refMsgId || undefined,
  };
  if (convType === CONV_TYPE.GROUP) data.group_id = targetId;
  else data.to_user_id = targetId;
  const frame = { type: WS_FRAME.SEND, data };
  const sent = ws.send(frame); // true=已通过 WS 发出，等待服务端 ACK
    if (!sent) {
      await httpSendFallback(commit, { convId, sendId, convType, clientMsgId, msgType, content, refMsgId, extra });
      return false;
    }
    // WS 已发出：等待 ACK，超时则回退 HTTP
    scheduleSendFallback(clientMsgId, () => {
      httpSendFallback(commit, { convId, sendId, convType, clientMsgId, msgType, content, refMsgId, extra });
    });
  return true;
}

// 消息摘要文案统一委托 preview 模块（原 store/conversation/db 三处重复逻辑已收口）
// resolve(user_id) => nickname：把预览中的 @user_id 渲染为 @昵称；传 undefined 则不改写（conversation.js 本地兜底）
function previewOf(msg, resolve) {
  return previewBiz.previewOfMsg(msg, resolve);
}

// 群聊会话预览：对齐通知栏「发言人: 内容」的显示方式。
// 1) 普通群消息：发言人 = from_user_id 解析（好友备注优先 + 群成员昵称），映射不到回退 from_nickname；
// 2) 群通话记录（call_record）：系统消息 from_user_id 可能为空，发言人以 content.inviter 为准，
//    用 resolver 解析昵称（content 无 inviter_name 字段，accepted_names 仅是接听成员列表）；
// 3) 群通话发起提示（group_call_start）：renderGroupCallStart 已生成「张三 发起了群语音通话」，
//    自带发言人前缀，直接返回基础预览避免重复拼接。
// 4) 单聊预览不加发言人（微信式：单聊会话列表只显示内容）。
function convPreviewWithSender(m, state) {
  let base = previewOf(m, makeNickResolver(state, m.conv_id));
  if (!m || m.conv_type !== CONV_TYPE.GROUP || !base) return base;
  const c = m.content_json || {};
  if (c.sub_type === 'group_call_start' || c.notify_type === 'group_call_start') return base;
  const resolver = makeNickResolver(state, m.conv_id);
  let sender = '';
  // 自己发的消息：微信式显示「我: 内容」
  if (messageBiz.isSelfMsg(m.from_user_id)) {
    sender = '我';
  } else if ((c.sub_type === 'call_record' || c.notify_type === 'call_record') && c.inviter) {
    // 群通话记录：系统消息 from_user_id 可能为空，发言人以 content.inviter 为准
    sender = resolver(c.inviter) || c.inviter_name || '';
  }
  if (!sender) sender = (m.from_user_id && resolver(m.from_user_id)) || m.from_nickname || '';
  if (!sender) return base;
  return sender + ': ' + base;
}
// 昵称解析器（全局唯一，会话列表预览与通知栏共用）：好友备注 > 群备注(群名片) > 群成员昵称 > 兜底。
// 用于会话列表预览 @user_id -> @昵称、群聊「发言人: 内容」发言人解析；
// 群成员已不在群里（members 不含）或缺资料时返回 ''（preview 保持 @user_id），满足「映射失败显示 user_id」。
// 群备注层：仅「我」的群名片由前端已知（state.myGroupCards），在该群范围内优先于个人昵称，
// 但仍可被好友备注覆盖（与其他场景的归一化顺序一致：好友备注 > 群备注 > 昵称）。
function makeNickResolver(state, convId) {
  const friendMap = {};
  (state.friends || []).forEach((f) => {
    const key = f.friend_id && messageBiz.stripUidPrefix(f.friend_id);
    if (key) friendMap[key] = f.remark || f.nickname || f.name || '';
  });
  const memberMap = {};
  const groupCardMap = {};
  if (convId) {
    // 群成员查找：groupMembers 以 sendId（grp_xxx）与 convId 双 key 缓存。
    // 消息的 conv_id 形态可能是 group_grp_xxx / grp_xxx / conv_xxx，
    // 需用归一化 group id（normalizeGroupId）统一兜底匹配，否则 grp_xxx 与 group_grp_xxx
    // 对不上，即使已打开过群聊天（成员已缓存）也取不到 → 发言人昵称丢失。
    const g = (state.groups || []).find((x) => x.conv_id === convId || x.group_id === convId);
    const norm = messageBiz.normalizeGroupId(convId);
    const gids = [convId];
    if (g && g.group_id && !gids.includes(g.group_id)) gids.push(g.group_id);
    if (norm && !gids.includes(norm)) gids.push(norm);
    // 我在本群的群名片（群备注层）：按归一化 group id 匹配 store.myGroupCards，优先于群成员个人昵称
    const meKey = messageBiz.stripUidPrefix(myId());
    const cards = state.myGroupCards || {};
    if (meKey) {
      for (const k of gids) {
        if (cards[k]) { groupCardMap[meKey] = cards[k]; break; }
      }
    }
    const members = (state.groupMembers || {});
    let list = null;
    for (const k of gids) {
      if (members[k] && members[k].length) { list = members[k]; break; }
    }
    (list || []).forEach((m) => {
      const key = m.user_id && messageBiz.stripUidPrefix(m.user_id);
      if (key) memberMap[key] = m.nickname || '';
    });
  }
  return (uid) => {
    const key = messageBiz.stripUidPrefix(uid);
    return friendMap[key] || groupCardMap[key] || memberMap[key] || '';
  };
}

// 由一条消息构造"最小会话对象"：当服务端会话列表未覆盖该会话时（如新会话首条消息、
// 或服务端 /conversation/list 返回空），也能据此在本地列表即时出现，
// 避免"能收到 WS 消息但会话列表为空"。标题/头像尽力从好友资料补全，缺失则给兜底文案。
function convFromMsg(m, state) {
  let title = m.from_nickname || '';
  let avatar = '';
  if (m.conv_type !== CONV_TYPE.GROUP) {
    const pid = messageBiz.stripUidPrefix(m.from_user_id);
    const f = (state.friends || []).find((x) => messageBiz.stripUidPrefix(x.friend_id) === pid);
    if (f) {
      if (!title) title = f.remark || f.nickname || f.name || title;
      avatar = f.avatar || '';
    }
    // 单聊会话标题：好友/昵称优先（ENSURE_CONV_DISPLAY 再补全）；都映射不到则显示对方 user_id（而非「新会话」），满足「映射失败显示 user_id」
    if (!title) title = m.from_user_id ? messageBiz.stripUidPrefix(m.from_user_id) : '新会话';
  } else if (!title) {
    title = '群聊';
  }
  return {
    conv_id: m.conv_id,
    conv_type: m.conv_type,
    target_id: '',
    title,
    avatar,
    // 新会话首条消息预览同样带发言人（群聊对齐通知栏「发言人: 内容」）
    last_msg_preview: convPreviewWithSender(m, state),
    last_msg_type: m.msg_type || 0,
    last_msg_time: m.create_time || Date.now(),
    unread_count: 0,
    draft: '',
    is_top: 0,
    is_mute: 0,
    last_read_seq: 0,
    // 前端维护的 @我 提醒标记：收到 @我 的消息置 1，列表常显，用户查看/定位后清零
    at_me: 0,
    // 已读 @我 截止 seq：用户看过/定位到的最大 @我 消息 seq，用于悬浮条与列表只统计「未读 @我」
    at_me_read_seq: 0,
    ext: null,
  };
}

const state = {
  connected: false,
  conversations: [],
  messages: {},
  friends: [],
  groups: [],
  groupMembers: {}, // group_id -> 群成员列表（含 user_id/nickname），缓存用于会话列表预览把 @user_id 映射为昵称
  myGroupCards: {}, // group_id -> 我在该群的群名片昵称（群备注层），设置后驱动群成员/群聊展示归一化
  groupMemberSyncRev: {}, // group_id -> 自增版本号；关系链(群成员)变更事件刷新缓存后自增，供会话页感知并重拉成员
  pending: [],
  // 好友申请被拒绝时暂存至「待办事项列表」：后续补充接入通讯录角标提示（当前仅暂存数据）
  rejectedApplies: [],
  currentConvId: '',
  historyPage: {},
  // 服务端下发的撤回窗口(ms)，0 表示未下发，撤回按钮判定回退到本地默认 RECALL_LIMIT_MS；
  // 若后端后续在会话列表/配置接口返回 message.recall_window，则在此写入以接管默认值
  recallWindowMs: 0,
};

const mutations = {
  SET_CONNECTED(state, v) { state.connected = v; },
  SET_CONVERSATIONS(state, list) {
    // 保留本地维护的 @我 标记：后端不返回 at_me / at_me_read_seq，重建列表时沿用旧值，
    // 避免每次进入「商信」页拉取会话列表清空「未读 @我」进度（看过即清的标记需跨进入保留）
    const prevAt = {};
    const prevAtRead = {};
    // 保留刷新前本地已生成的非空预览：服务端 /conversation/list 的 last_msg_content 对
    // 系统消息（如通话记录）往往为空串，toConv 据此生成的 last_msg_preview 也会是空。
    // 实时 WS 已写入的「视频通话/语音通话」等本地预览在刷新时被覆盖会丢失，故此处沿用旧值，
    // 仅当新预览为空、旧预览非空时回退，避免「刷新后通话会话最后一条消息变空白」。
    const prevPreview = {};
    state.conversations.forEach((c) => {
      if (c.at_me) prevAt[c.conv_id] = c.at_me;
      if (c.at_me_read_seq) prevAtRead[c.conv_id] = c.at_me_read_seq;
      if (c.last_msg_preview) prevPreview[c.conv_id] = c.last_msg_preview;
    });
    list.forEach((c) => {
      if (prevAt[c.conv_id]) c.at_me = prevAt[c.conv_id];
      if (prevAtRead[c.conv_id]) c.at_me_read_seq = prevAtRead[c.conv_id];
      // 新预览为空、旧预览非空时沿用刷新前的本地预览（如通话「视频通话/语音通话」），
      // 避免服务端 last_msg_content 对系统消息为空导致刷新后最后一条消息变空白。
      // 群聊会话服务端已下发 last_msg_sender，toConv 已生成「发言人: 内容」预览，
      // 本地保留逻辑仅在服务端未提供预览（含系统消息空内容）时兜底，不再覆盖服务端发言人前缀。
      if (!c.last_msg_preview && prevPreview[c.conv_id]) c.last_msg_preview = prevPreview[c.conv_id];
    });
    state.conversations = list.sort((a, b) => (b.is_top - a.is_top) || ((b.last_msg_time || 0) - (a.last_msg_time || 0)));
  },
  // 用本地好友/群资料补全会话的展示标题与头像，保证「消息」列表、聊天头部、转发列表
  // 与「通讯录」「群资料」一致：好友优先用备注(remark)，群用群名(name)，群头像走 formatAvatar 归一。
  ENSURE_CONV_DISPLAY(state) {
    if (!state.conversations || !state.conversations.length) return;
    const friendsByPid = {};
    (state.friends || []).forEach((f) => { friendsByPid[messageBiz.stripUidPrefix(f.friend_id)] = f; });
    const groupsById = {};
    (state.groups || []).forEach((g) => { groupsById[g.group_id] = g; });
    state.conversations.forEach((c) => {
      if (c.conv_type === CONV_TYPE.C2C) {
        const f = friendsByPid[messageBiz.stripUidPrefix(c.target_id)];
        if (f) {
          c.title = f.remark || f.nickname || f.name || c.title;
          if (f.avatar) c.avatar = f.avatar;
        }
      } else if (c.conv_type === CONV_TYPE.GROUP) {
        // 群匹配统一用 conv_id 归一化（group_grp_xxx / conv_xxx → grp_xxx）：
        // convFromMsg 生成的新会话 target_id 恒为空、服务端列表 target_id 也可能是
        // 会话 id（conv_xxx）而非真实群 id，仅按 c.target_id 匹配会永远补不上
        // 群名/群头像（列表与通知栏标题显示"群聊"占位、头像缺失）。
        const norm = messageBiz.normalizeGroupId(c.conv_id);
        let g = groupsById[c.target_id] || groupsById[c.conv_id] || (norm ? groupsById[norm] : null);
        if (!g) {
          g = (state.groups || []).find((x) => x.group_id === norm || x.conv_id === norm || x.conv_id === c.conv_id);
        }
        if (g) {
          if (g.name) c.title = g.name;
          const ga = formatUtil.formatAvatar(g.avatar);
          if (ga) c.avatar = ga;
        }
      }
    });
  },
  UPSERT_CONVERSATION(state, conv) {
    const idx = state.conversations.findIndex((c) => c.conv_id === conv.conv_id);
    if (idx >= 0) state.conversations.splice(idx, 1, Object.assign({}, state.conversations[idx], conv));
    else state.conversations.push(conv);
    state.conversations.sort((a, b) => (b.is_top - a.is_top) || ((b.last_msg_time || 0) - (a.last_msg_time || 0)));
  },
  SET_CONV_UNREAD_ZERO(state, convId) {
    const c = state.conversations.find((x) => x.conv_id === convId);
    if (c) c.unread_count = 0;
  },
  // 用服务端下发的绝对未读数覆盖本地（conversation_update 帧用）。避免本地 INC 与服务端计数叠加。
  SET_CONV_UNREAD(state, { convId, unread }) {
    const c = state.conversations.find((x) => x.conv_id === convId);
    if (c) c.unread_count = unread || 0;
  },
  SET_CONV_TOP(state, { convId, value }) {
    const c = state.conversations.find((x) => x.conv_id === convId);
    if (c) { c.is_top = value ? 1 : 0; state.conversations.sort((a, b) => (b.is_top - a.is_top) || ((b.last_msg_time || 0) - (a.last_msg_time || 0))); }
  },
  SET_CONV_MUTE(state, { convId, value }) {
    const c = state.conversations.find((x) => x.conv_id === convId);
    if (c) c.is_mute = value ? 1 : 0;
  },
  // @我 提醒标记：收到 @我 的消息置 1，用户查看/定位后清零。readSeq 可选，传入则同步「已读 @我 截止 seq」
  SET_CONV_AT_ME(state, { convId, value, readSeq }) {
    const c = state.conversations.find((x) => x.conv_id === convId);
    if (c) {
      c.at_me = value ? 1 : 0;
      if (typeof readSeq === 'number') c.at_me_read_seq = readSeq;
    }
  },
  // 仅更新「已读 @我 截止 seq」，不动 at_me。用于进入会话时的历史基线迁移（保留最新 1 条未读时不能清 at_me）
  SET_CONV_AT_ME_READ_SEQ(state, { convId, readSeq }) {
    const c = state.conversations.find((x) => x.conv_id === convId);
    if (c && typeof readSeq === 'number') c.at_me_read_seq = readSeq;
  },
  INC_CONV_UNREAD(state, convId) {
    const c = state.conversations.find((x) => x.conv_id === convId);
    if (c) c.unread_count = (c.unread_count || 0) + 1;
  },
  UPDATE_CONV_PREVIEW(state, { convId, preview, type, time }) {
    const c = state.conversations.find((x) => x.conv_id === convId);
    if (c) { c.last_msg_preview = preview; c.last_msg_type = type; c.last_msg_time = time; }
  },
  REMOVE_CONVERSATION(state, convId) {
    state.conversations = state.conversations.filter((c) => c.conv_id !== convId);
    delete state.messages[convId];
  },
  SET_MESSAGES(state, { convId, list }) {
    state.messages[convId] = list;
  },
  SET_HISTORY_PAGE(state, { convId, page }) {
    state.historyPage[convId] = page;
  },
  APPEND_MESSAGE(state, { convId, msg }) {
    if (!state.messages[convId]) state.messages[convId] = [];
    const arr = state.messages[convId];
    const idx = arr.findIndex((m) => m.client_msg_id === msg.client_msg_id);
    if (idx >= 0) arr.splice(idx, 1, msg);
    else arr.push(msg);
  },
  // 跨会话合并：按 client_msg_id 定位消息，若它当前在其它会话中，先移除再合并到目标会话。
  // 用于"新会话首次发送后服务端返回真实会话 id"时，把本地临时会话里的消息归并到服务端会话。
  // 注意：本 mutation 与下面的 MIGRATE_MESSAGES 职责不同、不可合并——
  //   UPSERT_MESSAGE_CROSS_CONV：服务端推送/ACK 到达时，按 client_msg_id 在所有会话中查找
  //     乐观消息并原地合并（保留在原临时 key，不迁移），目的是去重防重复气泡；
  //   MIGRATE_MESSAGES：resolveNewConv 拿到服务端真实会话 id 后，把整个临时会话批量迁移到
  //     真实 id，并切换 currentConvId，目的是让后续展示/发送统一走服务端权威 id。
  //   二者覆盖"发送→ACK 窗口期"与"会话 id 切换"两个不同阶段，删任一都会破坏新会话首条消息流程。
  UPSERT_MESSAGE_CROSS_CONV(state, { convId, msg }) {
    const cid = msg.client_msg_id;
    // 若同 client_msg_id 的消息已存在于任一会话（如本端乐观发送的消息），
    // 则原地合并更新，避免被迁移到服务端下发的 conversation_id。
    // 群聊场景下服务端 conversation_id(conv_xxx) 与本地群 id(grp_xxx) 不一致，
    // 原逻辑会把乐观消息从本地群 id key 移除并写入 conv_xxx key，
    // 导致"发送后消息消失、需刷新页面才显示"。
    let existKey = null;
    for (const k in state.messages) {
      const arr = state.messages[k];
      if (!arr || !arr.length) continue;
      if (arr.some((m) => m.client_msg_id === cid)) { existKey = k; break; }
    }
    if (existKey) {
      const arr = state.messages[existKey];
      const idx = arr.findIndex((m) => m.client_msg_id === cid);
      if (idx >= 0) {
        const prev = arr[idx];
        const merged = Object.assign({}, prev, msg);
        // 本端已标记为"自己发的"消息，合并服务端回执/推送时保留 from_user_id 与 is_self，
        // 避免服务端 from_user_id 格式差异把"自己发的消息"误判为对方消息（显示到左侧/不支持）。
        if (prev.is_self === 1) {
          merged.is_self = 1;
          merged.from_user_id = prev.from_user_id;
        }
        // 服务端回执的 content_json 不含本地媒体路径（local_path / thumbnail_local /
        // cover_local / thumb）。合并时必须保留发送方本地的路径，否则发出的图片、视频、
        // 语音、文件会丢失本地渲染源，导致"发送后不显示内容"。
        const pj = prev.content_json || {};
        const mj = merged.content_json || {};
        merged.content_json = Object.assign({}, pj, mj, {
          local_path: mj.local_path || pj.local_path,
          thumbnail_local: mj.thumbnail_local || pj.thumbnail_local,
          cover_local: mj.cover_local || pj.cover_local,
          thumb: mj.thumb || pj.thumb,
        });
        arr.splice(idx, 1, merged);
      }
      return;
    }
    // 全新消息：按服务端会话 id 加入
    if (!state.messages[convId]) state.messages[convId] = [];
    const arr = state.messages[convId];
    const idx = arr.findIndex((m) => m.client_msg_id === cid);
    if (idx >= 0) arr.splice(idx, 1, Object.assign({}, arr[idx], msg));
    else arr.push(msg);
  },
  // 把临时会话（以对端 uid 为 key）的消息整体迁移到服务端返回的真实会话 id，避免新会话首条消息在切换会话 id 后丢失。
  MIGRATE_MESSAGES(state, { fromId, toId }) {
    if (!fromId || fromId === toId) return;
    const src = state.messages[fromId];
    if (!src || !src.length) return;
    if (!state.messages[toId]) state.messages[toId] = [];
    const dst = state.messages[toId];
    for (const m of src) {
      const idx = dst.findIndex((x) => x.client_msg_id === m.client_msg_id);
      if (idx >= 0) {
        const next = Object.assign({}, dst[idx], m);
        if (next.status === MSG_STATUS.SENDING && (dst[idx].status === MSG_STATUS.SUCCESS || dst[idx].status === MSG_STATUS.FAILED)) {
          next.status = dst[idx].status;
        }
        next.content_json =
          dst[idx].content_json && Object.keys(dst[idx].content_json || {}).length
            ? dst[idx].content_json
            : m.content_json;
        next.seq = m.seq || dst[idx].seq || 0;
        next.msg_id = m.msg_id || dst[idx].msg_id || '';
        dst[idx] = next;
      } else {
        dst.push(m);
      }
    }
    dst.sort((a, b) => (Number(a.create_time) || 0) - (Number(b.create_time) || 0));
    delete state.messages[fromId];
  },
  UPDATE_MESSAGE(state, { convId, msg }) {
    const arr = state.messages[convId];
    if (!arr) return;
    const idx = arr.findIndex((m) => m.client_msg_id === msg.client_msg_id);
    if (idx >= 0) arr.splice(idx, 1, Object.assign({}, arr[idx], msg));
  },
  UPDATE_MESSAGE_ANY(state, msg) {
    for (const convId in state.messages) {
      const arr = state.messages[convId];
      const idx = arr.findIndex((m) => m.client_msg_id === msg.client_msg_id);
      if (idx >= 0) { arr.splice(idx, 1, Object.assign({}, arr[idx], msg)); return; }
    }
  },
  REMOVE_MESSAGE(state, { convId, clientMsgId }) {
    if (!state.messages[convId]) return;
    state.messages[convId] = state.messages[convId].filter((m) => m.client_msg_id !== clientMsgId);
  },
  CLEAR_CONV_MESSAGES(state, convId) {
    delete state.messages[convId];
    const c = state.conversations.find((x) => x.conv_id === convId);
    if (c) { c.last_msg_preview = ''; c.last_msg_type = 0; c.last_msg_time = 0; c.unread_count = 0; }
  },
  CLEAR_ALL_MESSAGES(state) {
    state.messages = {};
    state.conversations.forEach((c) => { c.last_msg_preview = ''; c.last_msg_type = 0; c.last_msg_time = 0; c.unread_count = 0; });
  },
  // 彻底重置 IM 全部 state：账号切换/登出时调用，避免上一账号的消息、会话、群成员等残留在内存。
  // 关键根因：原 destroyIM 只关 WS + 重置 _inited，不清 state.messages。
  // 导致 A 账号的消息（含修复前的脏数据：from_user_id='undefined'、msg_type 异常）残留在内存，
  // B 账号登录后仍被展示 → 出现"左右侧分布与上一账号一致"和"undefined/不支持的消息类型"。
  // H5 端正常是因为刷新页面会重建 Vue 实例（store 在某些场景被重置）；APP 端 store 是单例跨页面保留，残留更严重。
  RESET_ALL_STATE(state) {
    state.connected = false;
    state.conversations = [];
    state.messages = {};
    state.friends = [];
    state.groups = [];
    state.groupMembers = {};
    state.myGroupCards = {};
    state.groupMemberSyncRev = {};
    state.pending = [];
    state.rejectedApplies = [];
    state.currentConvId = '';
    state.historyPage = {};
  },
  SET_FRIENDS(state, list) { state.friends = list; },
  UPSERT_FRIEND(state, f) {
    const idx = state.friends.findIndex((x) => x.friend_id === f.friend_id);
    if (idx >= 0) state.friends.splice(idx, 1, Object.assign({}, state.friends[idx], f));
    else state.friends.push(f);
  },
  REMOVE_FRIEND(state, id) { state.friends = state.friends.filter((f) => f.friend_id !== id); },
  // 覆盖群列表时，对「已拉取过完整成员列表」的群保留按成员数算出的人数。
  // 原因：my-list 接口返回的 member_count 在增员/减员后可能滞后，若直接覆盖，
  // 会把群资料页刚同步过来的准确人数又改回旧值，导致通讯录人数显示不对。
  SET_GROUPS(state, list) {
    state.groups = (list || []).map((g) => {
      const members = state.groupMembers[g.group_id] || state.groupMembers[g.conv_id];
      if (members && members.length) {
        return Object.assign({}, g, { member_count: members.length });
      }
      return g;
    });
  },
  // 缓存群成员，供会话列表预览把 @user_id 映射为群成员昵称（映射不到时保持 @user_id）。
  // 同时把「成员列表长度」回写为该群的 member_count：成员列表是刚从服务端拉取的最新快照，
  // 比 my-list 里可能滞后的 member_count 更可信。以此保证通讯录群列表、会话标题、群资料
  // 三处人数同源，避免增员/减员后各处显示不一致。
  SET_GROUP_MEMBERS(state, { groupId, members }) {
    if (!groupId) return;
    const list = members || [];
    state.groupMembers = Object.assign({}, state.groupMembers, { [groupId]: list });
    // 仅当传入的是「完整成员列表」时才回写人数（空列表可能是拉取失败的兜底，不覆盖已有人数）
    if (!list.length) return;
    const idx = state.groups.findIndex((x) => x.group_id === groupId || x.conv_id === groupId);
    if (idx >= 0 && state.groups[idx].member_count !== list.length) {
      state.groups.splice(idx, 1, Object.assign({}, state.groups[idx], { member_count: list.length }));
    }
  },
  // 设置「我在某群的群名片昵称」（群备注层）。昵称为空串表示清除，回退到好友备注/用户昵称。
  SET_MY_GROUP_CARD(state, { groupId, nickname }) {
    if (!groupId) return;
    state.myGroupCards = Object.assign({}, state.myGroupCards, {
      [groupId]: nickname || '',
    });
  },
  // 群成员缓存被关系链变更事件刷新后自增版本号，供会话页感知并在需要时重拉成员（群名片/进出群变更）。
  BUMP_GROUP_MEMBER_SYNC(state, groupId) {
    if (!groupId) return;
    state.groupMemberSyncRev = Object.assign({}, state.groupMemberSyncRev, {
      [groupId]: (state.groupMemberSyncRev[groupId] || 0) + 1,
    });
  },
  // 单独更新某个群的人数（用于无完整成员列表、仅知道增减的场景）
  SET_GROUP_MEMBER_COUNT(state, { groupId, count }) {
    if (!groupId || count == null) return;
    const idx = state.groups.findIndex((x) => x.group_id === groupId || x.conv_id === groupId);
    if (idx >= 0) {
      state.groups.splice(idx, 1, Object.assign({}, state.groups[idx], { member_count: count }));
    }
  },
  UPSERT_GROUP(state, g) {
    const idx = state.groups.findIndex((x) => x.group_id === g.group_id);
    if (idx >= 0) state.groups.splice(idx, 1, Object.assign({}, state.groups[idx], g));
    else state.groups.push(g);
  },
  SET_PENDING(state, list) { state.pending = list; },
  // WS 推送好友申请时实时入列（按 request_id 去重，避免重复推送叠加角标）
  ADD_PENDING(state, item) {
    if (!item || !item.request_id) return;
    if (state.pending.find((x) => x.request_id === item.request_id)) return;
    state.pending.push(item);
  },
  // 申请被接受/拒绝时实时移除，角标自减
  REMOVE_PENDING(state, requestId) {
    state.pending = state.pending.filter((x) => x.request_id !== requestId);
  },
  // 好友申请被拒绝时，将记录暂存至「待办事项列表」（按 user_id 去重）。
  // 注意：将其加入「通讯录」角标提示的功能为后续补充项，此处仅暂存数据，待后续接入角标逻辑。
  ADD_REJECTED_APPLY(state, item) {
    if (!item || !item.user_id) return;
    const uid = messageBiz.stripUidPrefix(item.user_id);
    if (state.rejectedApplies.find((x) => messageBiz.stripUidPrefix(x.user_id) === uid)) return;
    state.rejectedApplies.push(item);
  },
  SET_CURRENT_CONV(state, convId) { state.currentConvId = convId; },
};

const getters = {
  totalUnread: (state) => state.conversations.reduce((s, c) => s + (c.unread_count || 0), 0),
  conversationById: (state) => (id) => state.conversations.find((c) => c.conv_id === id),
  messagesOf: (state) => (id) => state.messages[id] || [],
  friendById: (state) => (id) => state.friends.find((f) => f.friend_id === id),
  // 列表可见会话：展示服务端返回的全部会话（云端真相源）。
  visibleConversations: (state) => state.conversations,
  groupById: (state) => (id) => state.groups.find((g) => g.group_id === id),
  // 通讯录按首字母分组（微信式联系人列表）：中文按拼音首字母归组，'#' 组排最后，组内按拼音序
  groupedFriends: (state) => {
    const groups = {};
    const nameOf = (f) => f.remark || f.nickname || '';
    for (const f of state.friends) {
      if (!f || !f.friend_id) continue; // 过滤无效/空联系人，避免闪现"未命名"
      const letter = pinyin.initialOf(nameOf(f));
      if (!groups[letter]) groups[letter] = [];
      groups[letter].push(f);
    }
    return Object.keys(groups)
      .sort((a, b) => {
        if (a === '#') return 1; // '#' 永远排最后（微信式）
        if (b === '#') return -1;
        return a < b ? -1 : 1;
      })
      .map((letter) => ({
        letter,
        list: groups[letter].slice().sort((x, y) => pinyin.compareNames(nameOf(x), nameOf(y))),
      }));
  },
  pendingApplyCount: (state) => state.pending.length || 0,
  // 被拒绝的好友申请（待办事项）：通讯录角标提示为后续补充项，此处仅暴露计数
  rejectedApplyCount: (state) => state.rejectedApplies.length || 0,
  // 底部「商信」tab 角标 = 会话未读消息之和 + 好友申请之和（纯计算，不在此做副作用）
  bottomBadge: (state, getters) => {
    const total = (getters.totalUnread || 0) + (getters.pendingApplyCount || 0);
    return total;
  },
};

const actions = {
  async initIM({ commit, dispatch, state, rootGetters }) {
    // 无 IM 访问权限（im_status !== 1）则不初始化：避免无谓的 token 换取与 WS 连接
    // 注意：im 为命名空间模块，根 getter 需通过 rootGetters 访问（局部 getters 不含根 getter）
    if (!rootGetters.imEnabled) {
      return;
    }
    if (_inited) return;
    _inited = true;
    // 先确保 IM token 就绪：冷启动无本地缓存时，用商城登录态换取 token，
    // 否则后续拉取会话/离线消息的鉴权请求因缺 Authorization 头而失败。
    // ws.connect 内部也会 ensureToken 兜底，这里提前是为了让首次拉数据即带鉴权。
    try { await token.ensureToken(); } catch (e) { console.error('ensureToken failed', e); }
    // 同步当前用户资料（文档 /api/user/info），确保 uid/昵称/头像与服务端一致。
    // 用 force=true：切换账号后上一账号的 _meCache 可能残留，强制重新拉取当前账号资料。
    try { await userBiz.fetchMe(true); } catch (e) { console.error('fetchMe failed', e); }

    // 本地库初始化必须排在 fetchMe 之后：
    // 本地数据按 owner_uid 隔离，而 uid 由 fetchMe 写入 storage。
    // 若先 initDB，旧数据迁移会把归属记成 _anon，重新登录后读不到自己的数据。
    setActiveUid(uni.getStorageSync('im_user_id'));
    await db.initDB();
    // 启动时做一次容量回收：超过配额则按 LRU 淘汰最久未访问的缓存（安静执行，不阻塞初始化）
    cleanupBiz.enforceCacheQuota().catch(() => {});
    // 存量修复：历史语音/视频落盘成 .png（OSS 对象名缺扩展名所致），iOS 侧无法播放。
    // 失效这些缓存条目，后续按需重新下载并以正确扩展名落盘（一次性，内部有 storage 标记）。
    download.purgeMisnamedMedia().catch(() => {});
    // 冷启动预热关系链（本地库毫秒级读，不阻塞 initIM）：
    // 通知栏标题/发言人/头像强依赖 state.friends（备注）与 state.groups（群名/群头像），
    // 而二者原本只在「商信首页 onShow」才拉取。冷启动直接收到通知/进会话时 store 为空，
    // 导致：① 群成员昵称套不上好友备注（_normalizeMembers 用空 friends）；
    // ② 通知栏群标题落「群聊」占位或回退群 id（grxx-xxxxx）；③ 发言人解析不到返回空。
    // 此处从本地库预热（与 refreshFriends/refreshGroups 的本地库预热同一数据源），
    // 冷启动即让 store 具备群名/群头像/好友备注，通知栏与聊天页展示一致。
    // 注意：仅本地库预热，不发网络请求；服务端最新数据仍由商信首页 refresh() 覆盖刷新。
    try {
      const [lf, lg] = await Promise.all([db.getFriends(), db.getGroups()]);
      if (lf && lf.length) { commit('SET_FRIENDS', lf); commit('ENSURE_CONV_DISPLAY'); }
      if (lg && lg.length) { commit('SET_GROUPS', lg); commit('ENSURE_CONV_DISPLAY'); }
    } catch (e) { console.error('preload friends/groups failed', e); }
    try {
      const convs = await conversationBiz.fetchConversationList((convId) => makeNickResolver(state, convId));
      commit('SET_CONVERSATIONS', convs);
      commit('ENSURE_CONV_DISPLAY');
    } catch (e) { console.error('fetchConversationList failed', e); }
    // 初始化即拉取好友申请列表，写入 pending，使「商信」导航角标（会话未读 + 好友申请）
    // 从冷启动起就包含待处理的好友申请数，无需先进入 IM 页面才触发拉取。
    try {
      const pending = await friendBiz.fetchPending();
      commit('SET_PENDING', pending);
    } catch (e) { console.error('fetchPending failed', e); }
    // 会话未读/待办初始化后，同步桌面图标角标
    dispatch('syncBadge');
    // 离线消息不再在此全量拉取：未读消息 ⊂ 离线消息，进入会话时按 last_read_seq
    // 增量同步未读已覆盖离线场景。未打开的会话仅在打开时按未读同步，符合本地优先。


    const handlers = {
      open: () => { commit('SET_CONNECTED', true); getCallManager().onWsOpen(state.currentConvId); },
      message: (p) => dispatch('onReceiveMessage', p),
      ack: (p) => dispatch('onAck', p),
      recall: (p) => dispatch('onRecall', p),
      read: (p) => dispatch('onRead', p),
      // conversation_update：服务端算好的会话"真相"（未读/预览/置顶免打扰/@我/删除）。
      // 必须用服务端 unread_count 覆盖本地，避免本地 INC 与服务端计数叠加（发一条却显示多个未读）。
      conversationUpdate: (p) => dispatch('onConversationUpdate', p),
      // input_status（对方正在输入）：当前无 UI 消费，暂不处理，避免维护无用的 typing state
      system: (p) => dispatch('onSystemNotify', p),
      // relation_chain_change：好友/群成员关系变更（含群名片修改）。群相关变更若涉及本人所在群，
      // 刷新群成员缓存，使群名片(群内昵称)等经服务端下发后，本端群成员列表、消息发言人、会话预览同步更新。
      relationChainChange: (p) => dispatch('onRelationChainChange', p),
      kick: (p) => {
        commit('SET_CONNECTED', false);
        ws.close(false);
        // 设备达到上限被踢：提示；若携带 Token 失效码（20000/20001/20002/20003）则跳转登录
        if (auth.isTokenUnauthorized(p && p.code)) {
          auth.redirectToLogin((p && (p.reason || (p.data && p.data.reason))) || '登录已失效，请重新登录');
        } else {
          uni.showToast({ title: '账号在其他设备登录', icon: 'none' });
        }
      },
      close: () => commit('SET_CONNECTED', false),
      error: (e) => {
        // WS 鉴权错误帧可能携带 Token 失效码（20000/20001/20002/20003），统一跳转登录
        const code = e && (typeof e.code !== 'undefined' ? e.code : (e.data && e.data.code));
        const msg = (e && (e.message || (e.data && e.data.message))) || '';
        if (auth.isTokenUnauthorized(code)) {
          auth.redirectToLogin(msg || '登录已失效，请重新登录');
        } else {
          console.error('ws error', e);
        }
      },
    };
    try { ws.connect(handlers); } catch (e) { console.error('ws connect failed', e); }
    // 通话模块：初始化 CallManager（前后台监听、断线对账挂钩）
    getCallManager().init();
  },

  // 登出/账号切换时调用：断开 WS + 重置 _inited + 清空内存 state + 清 IM Token。
  //
  // 【不清本地数据】本地库与媒体文件按 owner_uid 隔离、多账号并存（对齐微信）：
  // 退出只是结束当前登录态，数据原样保留在自己的 uid 名下，重新登录即可秒开历史，
  // 也不会因为 A 退出而影响 B 已缓存的内容。清理数据仅由设置页的显式操作触发。
  //
  // 账号错乱防护（历史 Bug）：
  // 1. state.messages 残留 → 由 RESET_ALL_STATE 清空
  // 2. 旧 token 被下个账号读到 → token 已改存 localStorage，clearToken() 同步生效，
  //    不再存在"SQLite 异步清理未完成就被读取"的竞态
  // 3. _pending 发送超时定时器残留 → 逐个 clearSendFallback
  async destroyIM({ commit }) {
    // 传 true 表示用户主动销毁 IM：最终落到 android-keepalive.close(true) → keepAlive.stopService()，
    // 真正停止前台保活服务（否则仅 disconnect，服务仍常驻后台，与"只有特定人员才走保活"的设计冲突，
    // 且应用市场审核易因"无功能却后台常驻"被拒）。
    ws.close(true);
    // 通话模块：销毁 CallManager（清理定时器、退房）
    getCallManager().destroy();
    _inited = false;
    commit('RESET_ALL_STATE');
    // 清 IM Token：内存缓存（_access/_refresh/_expireAt）与 localStorage 一并同步清空
    try { token.clearToken(); } catch (e) { console.error('[IM] clearToken failed', e); }
    // 清发送超时定时器：防止退出后旧消息的 HTTP 兜底回调仍触发
    Object.keys(_pending).forEach((k) => clearSendFallback(k));
    // 清 uid 内存缓存：下次登录由 initIM 依据新账号重新 setActiveUid
    try { clearActiveUid(); } catch (e) {}
    // 清 user.js 的 _meCache：否则切换账号后 fetchMe() 仍返回上一个账号的 me，
    // 导致 chat.vue 的 myUid 取成旧用户 id，消息左右排序（is_self）整列翻转。
    try { userBiz.invalidateMeCache(); } catch (e) {}
  },

  // 同步桌面图标角标（App 端）。在未读/待办变化处显式调用（而非 getter 副作用）。
  // 计算口径与 bottomBadge getter 保持一致；非 App 端 setBadge 内部为空操作。
  syncBadge({ getters }) {
    try {
      const total = (getters.totalUnread || 0) + (getters.pendingApplyCount || 0);
      keepAlive.setBadge(total);
    } catch (e) {
      console.error('[IM] syncBadge 失败', e);
    }
  },

  onReceiveMessage({ commit, dispatch, state }, frame) {
    // 音视频通话信令帧（msg_type 9=视频 10=语音）：不进消息流/不落库/不更新预览，转 CallManager
    const _callMsgType = frame && frame.data && frame.data.msg_type;
    if (_callMsgType === 9 || _callMsgType === 10 || _isCallSignalByContent(frame)) {
      getCallManager().onSignal(frame);
      return;
    }
    const m = messageBiz.toMsg(frame);
    const isSelf = messageBiz.isSelfMsg(m.from_user_id);
    const isCurrent = state.currentConvId === m.conv_id;
    // 确保会话已存在于列表：若该会话尚未在本地（新会话首条消息、或服务端列表未返回），
    // 则依据消息构建最小会话项加入列表。
    if (!state.conversations.find((x) => x.conv_id === m.conv_id)) {
      const conv = convFromMsg(m, state);
      commit('UPSERT_CONVERSATION', conv);
    }
    // 跨来源兜底去重：复用内存中已存在的 client_msg_id，避免 WS 实时推送与进会话拉取重复
    const dupId = resolveDupClientMsgId(state, m);
    if (dupId !== m.client_msg_id) m.client_msg_id = dupId;
    commit('UPSERT_MESSAGE_CROSS_CONV', { convId: m.conv_id, msg: m });
    // 群聊预览带发言人（对齐通知栏「发言人: 内容」），单聊保持纯内容
    commit('UPDATE_CONV_PREVIEW', { convId: m.conv_id, preview: convPreviewWithSender(m, state), type: m.msg_type, time: m.create_time });
    // 收到媒体消息后自动缓存到本地（不阻塞 UI），查看时直接读本地资源。
    if ([MSG_TYPE.IMAGE, MSG_TYPE.VIDEO, MSG_TYPE.VOICE, MSG_TYPE.FILE].includes(m.msg_type)) {
      dispatch('maybeAutoCache', m).catch(() => { });
    }
    // 自己发出的消息（服务端可能回推）不应记为未读；但服务端会把发送方自己也计为未读对象，
    // 因此仍要上报已读，把服务端未读游标推过本条，避免返回列表时自己的消息还显示红点。
    if (isSelf) {
      if (m.conv_id && m.seq) messageBiz.markRead(m.conv_id, m.seq).catch(() => { });
      return;
    }
    if (isCurrent) {
      // 当前正处于该会话详情页，消息视为已读：仅上报服务端已读，不累加本地未读
      messageBiz.markRead(m.conv_id, m.seq).catch(() => { });
      return;
    }
    // @我 提醒：收到 @我（或 @所有人）的消息，且非自己、非当前正在查看的会话，置位 at_me（常留，列表持续提醒）
    const me = myId();
    const atMeHit = m.at_users && m.at_users.length &&
      (m.at_users.indexOf('all') !== -1 ||
       (me && m.at_users.some((u) => messageBiz.stripUidPrefix(u) === messageBiz.stripUidPrefix(me))));
    if (atMeHit) commit('SET_CONV_AT_ME', { convId: m.conv_id, value: 1 });
    commit('INC_CONV_UNREAD', m.conv_id);
    // 未读变化：同步桌面图标角标（原生 setBadge 内部按平台守卫）
    dispatch('syncBadge');
    // 通知弹出时机（对齐微信 + 内嵌商城产品策略）：
    //   - 自己发的消息、正在查看该会话详情（isCurrent）→ 已在上面 return，不弹；
    //   - 前台且在商信首页（会话列表）→ 不弹（消息实时显示在列表，避免打扰）；
    //   - 其余情况（前台在商城其他页面/其他会话、App 后台/被杀）→ 一律弹通知栏提醒。
    // 未读数用 store 真实未读（INC 后），标题用会话名（避免显示成 conversation_id）。
    // #ifdef APP-PLUS
    if (!_appInBackground && isOnImIndex()) return;
    // #endif
    // 通话类系统消息（msg_type=6）：通话结束后服务端补发的 call_record / group_call_start。
    // 对齐微信：已接通的正常通话仅更新会话列表/聊天气泡（「通话时长 xx:xx」），不打扰用户；
    // 未接通 / 对方取消 / 对方拒接 / 对方忙线 / 超时未接 / 通话异常 才弹通知栏，文案由
    // callRecord.renderCallContent(..., {forNotification:true}) 统一生成（与列表/气泡同源）。
    // 未读数 INC / 角标 syncBadge 已在上方执行，此处仅决定是否「弹通知」。
    if (m.msg_type === MSG_TYPE.SYSTEM) {
      const c = m.content_json || {};
      const isCallRecord = c.sub_type === 'call_record' || c.notify_type === 'call_record' ||
        c.sub_type === 'group_call_start' || c.notify_type === 'group_call_start' ||
        c.call_type != null || c.duration != null;
      if (isCallRecord) {
        const meUid = uni.getStorageSync('im_user_id');
        const ct = m.conv_type === CONV_TYPE.GROUP ? 2 : 1;
        if (callRecord.isCallNotifyWorthy(c, meUid, ct)) {
          const conv = (state.conversations || []).find((x) => x.conv_id === m.conv_id);
          const title = notifyTitleOf(state, m, conv);
          // 通知栏正文带对方昵称（下拉只看正文也知道是谁）：单聊标题即对方备注/昵称，
          // 由 notifyTitleOf 按好友备注 > 昵称补全后传入；群聊正文本身已带昵称，无需 peerName。
          const preview = callRecord.renderCallContent(c, meUid, ct, {
            forNotification: true,
            peerName: ct === 1 ? title : '',
            resolveName: makeNickResolver(state, m.conv_id),
          });
          const unread = conv ? (conv.unread_count || 1) : 1;
          const resolver = makeNickResolver(state, m.conv_id);
          const sender = (m.from_user_id && resolver(m.from_user_id)) || m.from_nickname || '';
          const convType = ct === 2 ? 'GROUP' : 'C2C';
          const avatar = notifyAvatarOf(state, m, conv);
          keepAlive.setConvTitle(m.conv_id, title || m.conv_id);
          keepAlive.notify(m.conv_id, title || m.conv_id, preview, unread, sender, convType, avatar);
        }
        return;
      }
    }
    const conv = (state.conversations || []).find((c) => c.conv_id === m.conv_id);
    // 标题/头像统一走 notifyTitleOf / notifyAvatarOf（与列表 ENSURE_CONV_DISPLAY、convFromMsg 同源）：
    // 避免新会话首条、群/好友资料未加载、服务端下发相对路径头像时，通知标题回退成 conv_id、
    // 头像回退成应用图标（「群聊通知发言人/头像偶尔不显示」的 JS 侧根因）。
    const title = notifyTitleOf(state, m, conv);
    const preview = previewOf(m, makeNickResolver(state, m.conv_id));
    const unread = conv ? (conv.unread_count || 1) : 1;
    // 发送人昵称（单聊=对方，群聊=发言人），用于微信式「昵称: 内容」；映射不到时回退 m.from_nickname
    const resolver = makeNickResolver(state, m.conv_id);
    const sender = (m.from_user_id && resolver(m.from_user_id)) || m.from_nickname || '';
    const convType = m.conv_type === CONV_TYPE.GROUP ? 'GROUP' : 'C2C';
    // 会话头像（单聊=对方头像，群聊=群头像），供通知栏右侧大图标；已统一归一与资料兜底
    const avatar = notifyAvatarOf(state, m, conv);
    keepAlive.setConvTitle(m.conv_id, title || m.conv_id);
    keepAlive.notify(m.conv_id, title || m.conv_id, preview, unread, sender, convType, avatar);
  },

  // 清除某会话的 @我 提醒。可传 readSeq 一并记录「已读 @我 截止 seq」，
  // 使列表与悬浮条只统计未读 @我（微信式：看过即清，跨进入保留进度）
  clearConvAtMe({ commit }, payload) {
    const convId = typeof payload === 'string' ? payload : payload && payload.convId;
    const readSeq = typeof payload === 'object' ? payload.readSeq : undefined;
    if (convId) commit('SET_CONV_AT_ME', { convId, value: 0, readSeq });
  },
  // 仅记录「已读 @我 截止 seq」，不清除 at_me（用于进入会话时的历史基线迁移，保留最新 1 条未读）
  setAtMeReadSeq({ commit }, payload) {
    const convId = typeof payload === 'string' ? payload : payload && payload.convId;
    const readSeq = typeof payload === 'object' ? payload.readSeq : undefined;
    if (convId && typeof readSeq === 'number') commit('SET_CONV_AT_ME_READ_SEQ', { convId, readSeq });
  },

  // 把媒体消息的本地缓存路径写回消息 content_json，并同步到本地库与内存态。
  // key='url' 表示主媒体文件（图片/语音/视频/文件），key='cover' 表示视频封面。
  async setLocalPath({ commit, state }, { clientMsgId, convId, key, localPath }) {
    const arr = state.messages[convId];
    const m = arr && arr.find((x) => x.client_msg_id === clientMsgId);
    if (!m) return;
    const c = Object.assign({}, m.content_json || {});
    if (key === 'cover' || key === 'thumbnail') c.thumbnail_local = localPath;
    else c.local_path = localPath;
    commit('UPDATE_MESSAGE', { convId, msg: { client_msg_id: clientMsgId, content_json: c } });
  },

  // 按网络策略决定是否"自动预拉"：大文件/视频在蜂窝网下（且用户未开启蜂窝自动缓存）不预拉，点开再下。
  // 图片/语音体积小，始终自动缓存。用户主动打开（chat.vue）不走此处，不受该策略限制。
  async maybeAutoCache({ dispatch }, m) {
    const c = (m && m.content_json) || {};
    const isBig = m.msg_type === MSG_TYPE.VIDEO || m.msg_type === MSG_TYPE.FILE;
    if (isBig) {
      const size = Number(c.size) || 0;
      const allowCellular = uni.getStorageSync(SK_AUTO_CACHE_CELLULAR);
      if (!allowCellular && size > AUTO_CACHE_CELLULAR_MAX) {
        const net = await getNetworkType();
        if (net !== 'wifi') {
          // 蜂窝网 + 大文件/视频：不预拉主文件（省流量，点开时再下）；
          // 但视频封面体积小，仍缓存以保证列表缩略图正常显示。
          if (m.msg_type === MSG_TYPE.VIDEO) {
            const coverUrl = c.thumbnail || c.cover;
            if (coverUrl) {
              const cl = await download.cacheMedia(coverUrl, 0, { type: CACHE_TYPE.THUMB });
              if (cl) await dispatch('setLocalPath', { clientMsgId: m.client_msg_id, convId: m.conv_id, key: 'thumbnail', localPath: cl });
            }
          }
          return;
        }
      }
    }
    return dispatch('applyLocalPath', m);
  },

  // 媒体消息本地缓存：图片/语音/文件缓存主文件，视频额外缓存封面。
  // 接收消息时自动调用；历史消息进入可视区（msg-bubble）时也会惰性调用（命中缓存不重复下载）。
  async applyLocalPath({ dispatch }, m) {
    const c = (m && m.content_json) || {};
    const type = m.msg_type;
    if (![MSG_TYPE.IMAGE, MSG_TYPE.VIDEO, MSG_TYPE.VOICE, MSG_TYPE.FILE].includes(type)) return;
    try {
      if (type === MSG_TYPE.VIDEO) {
        const coverUrl = c.thumbnail || c.cover;
        // 自动缓存同样把进度广播给气泡（与主动下载同一通道），否则自动下载期间只有转圈、没有百分比
        const onProg = (p) => uni.$emit('im-media-progress', { clientMsgId: m.client_msg_id, pct: p });
        const tasks = [download.cacheMedia(c.url, c.size, { type: CACHE_TYPE.VIDEO, onProgress: onProg })];
        if (coverUrl) tasks.push(download.cacheMedia(coverUrl, 0, { type: CACHE_TYPE.THUMB }));
        const [vl, cl] = await Promise.all(tasks);
        if (vl) await dispatch('setLocalPath', { clientMsgId: m.client_msg_id, convId: m.conv_id, key: 'url', localPath: vl });
        if (cl) await dispatch('setLocalPath', { clientMsgId: m.client_msg_id, convId: m.conv_id, key: 'thumbnail', localPath: cl });
      } else {
        const local = await download.cacheMedia(c.url, c.size, {
          type: cacheTypeOfMsg(type),
          onProgress: (p) => uni.$emit('im-media-progress', { clientMsgId: m.client_msg_id, pct: p }),
        });
        if (local) await dispatch('setLocalPath', { clientMsgId: m.client_msg_id, convId: m.conv_id, key: 'url', localPath: local });
      }
    } catch (e) { }
  },

  onAck({ commit }, frame) {
    const clientMsgId = frame.client_msg_id || (frame.data && frame.data.client_msg_id);
    const convId = frame.conversation_id || frame.conv_id || (frame.data && frame.data.conversation_id) || (frame.data && frame.data.conv_id);
    if (!clientMsgId) return;
    // 收到 ACK，取消 HTTP 兜底定时器（避免重复发送）
    clearSendFallback(clientMsgId);
    const seq = frame.seq || frame.conv_seq || (frame.data && frame.data.seq) || (frame.data && frame.data.conv_seq) || 0;
    const msgId = frame.msg_id || (frame.data && frame.data.msg_id) || '';
    const refMsgId = frame.ref_msg_id || (frame.data && frame.data.ref_msg_id);
    const msg = { client_msg_id: clientMsgId, status: MSG_STATUS.SUCCESS, seq, msg_id: msgId };
    if (refMsgId) msg.ref_msg_id = refMsgId;
    if (convId) commit('UPSERT_MESSAGE_CROSS_CONV', { convId, msg });
    else commit('UPDATE_MESSAGE_ANY', msg);
    // 服务端会把"发送方自己"也计入会话未读（unread_count）。收到自己消息的 ACK 后，
    // 主动上报已读，将服务端未读游标推过本条消息，避免返回列表时自己的消息还显示红点。
    if (convId && seq) {
      messageBiz.markRead(convId, seq).catch(() => { });
    }
  },

  // 收到"撤回"推送：把对应消息置为 RECALLED，并（若其为最后一条）刷新会话列表预览。
  // 推送字段见 websocket-api-docs.md：msg_id / conversation_id / group_id /
  // from_user_id / last_msg_content / is_last。注意服务端按 msg_id 推送，非 client_msg_id。
  onRecall({ commit, state }, frame) {
    const d = frame && frame.data ? frame.data : frame;
    const msgId = d.msg_id;
    if (!msgId) return;
    const convId = d.conversation_id;
    const isLast = d.is_last;
    const lastMsgContent = d.last_msg_content;

    // 1) 按 msg_id（服务端唯一标识）在本地定位被撤回消息，取其 client_msg_id 以便原地更新
    let target = null;
    const list = convId && state.messages[convId]
      ? state.messages[convId]
      : Object.values(state.messages).find((arr) => Array.isArray(arr) && arr.some((m) => m.msg_id === msgId));
    if (list) target = list.find((m) => m.msg_id === msgId);

    if (target) {
      const clientMsgId = target.client_msg_id;
      // 仅改状态为已撤回，保留原文（content_json/at_users/ref_msg_id），供“重新编辑”按条还原
      const patch = { client_msg_id: clientMsgId, status: MSG_STATUS.RECALLED };
      if (convId) commit('UPDATE_MESSAGE', { convId, msg: patch });
      else commit('UPDATE_MESSAGE_ANY', patch);
    }

    // 2) 会话列表预览：仅当被撤回消息为会话最后一条时，置为服务端中性文案；否则保持原预览不变
    if (isLast && convId && lastMsgContent) {
      commit('UPDATE_CONV_PREVIEW', { convId, preview: lastMsgContent, type: MSG_TYPE.TIP, time: Date.now() });
    }
  },

  onRead() {
    // 对方已读回执：仅用于"消息已读"状态展示，不应清除我方未读
  },

  // 处理服务端下发的 conversation_update 帧（未读/预览/置顶免打扰/@我/删除的真相）。
  // 文档 P0-5：客户端应以服务端 unread_count 为准覆盖本地，避免本地 INC 与服务端计数叠加
  // （典型现象：自己发一条消息，服务端把发送方自己也计入未读，列表却显示多个未读）。
  onConversationUpdate({ commit, dispatch, state }, frame) {
    const d = frame && frame.data ? frame.data : frame;
    const convId = d.conversation_id || d.conv_id;
    if (!convId) return;
    // 会话被删除（关系链失效等）：本地移除该会话
    if (d.deleted) {
      commit('REMOVE_CONVERSATION', convId);
      dispatch('syncBadge');
      return;
    }
    const existing = state.conversations.find((x) => x.conv_id === convId);
    if (existing) {
      // 用服务端绝对未读数覆盖（含发送方自身被计入的情况，由服务端决定真正未读数）
      if (typeof d.unread_count === 'number') {
        commit('SET_CONV_UNREAD', { convId, unread: d.unread_count });
        // 未读被服务端纠正：同步桌面角标
        dispatch('syncBadge');
      }
      if (typeof d.is_top === 'number') commit('SET_CONV_TOP', { convId, value: d.is_top });
      if (typeof d.is_muted === 'number') commit('SET_CONV_MUTE', { convId, value: d.is_muted });
      if (typeof d.at_me === 'boolean') commit('SET_CONV_AT_ME', { convId, value: d.at_me ? 1 : 0 });
      if (d.last_msg_content) {
        // 群聊会话列表对齐通知栏「发言人: 内容」：服务端 conv_update 帧已下发 last_msg_sender
        //（发言人用户 ID），用它归一化后解析展示名（备注>昵称>ID）拼前缀；单聊保持纯内容。
        const preview =
          existing.conv_type === CONV_TYPE.GROUP
            ? conversationBiz.convPreviewWithSender(d.last_msg_content, d.last_msg_type, d.last_msg_sender, makeNickResolver(state, convId))
            : d.last_msg_content;
        commit('UPDATE_CONV_PREVIEW', { convId, preview, type: d.last_msg_type || 0, time: d.last_msg_time || Date.now() });
      }
    } else {
      // 服务端下发了本地尚未存在的会话：最小化补建，避免列表缺项（随后列表刷新会补全标题/头像）
      commit('UPSERT_CONVERSATION', {
        conv_id: convId,
        unread_count: typeof d.unread_count === 'number' ? d.unread_count : 0,
        last_msg_preview: d.last_msg_content || '',
        last_msg_type: d.last_msg_type || 0,
        last_msg_time: d.last_msg_time || Date.now(),
        is_top: d.is_top || 0,
        is_mute: d.is_muted || 0,
        at_me: d.at_me ? 1 : 0,
      });
    }
    // 同步会话名给原生通知栏（后端 message 帧不下发昵称/会话名，否则通知标题会显示成 conversation_id）
    const title = (existing && existing.title) || d.target_name || d.title || convTitleOf(convId);
    if (title) keepAlive.setConvTitle(convId, title);
  },

  // 关系链变更（好友增删、群成员变更、群名片修改等）：群相关变更若为本人所在群，
  // 刷新群成员缓存（双 key 落库），并自增 groupMemberSyncRev 通知在看的会话页重拉，
  // 使群名片(群内昵称)、进出群等变更端到端生效：群成员列表、消息发言人、会话预览、通知栏统一更新。
  async onRelationChainChange({ commit, state, dispatch }, frame) {
    const d = (frame && frame.data) ? frame.data : frame;
    const gid = d && d.group_id;
    if (!gid) return;
    const inGroup = (state.groups || []).some((g) => g.group_id === gid || g.conv_id === gid);
    if (!inGroup) return;
    try {
      const members = await groupBiz.fetchGroupMembers(gid);
      if (members && members.length) {
        commit('SET_GROUP_MEMBERS', { groupId: gid, members });
        // 双 key 落库（对齐 call/manager.js 与原生通知栏兜底）：grp_xxx + convId
        try { await db.batchUpsertGroupMembers(gid, members); } catch (e) {}
        const cid = (state.groups || []).find((g) => g.group_id === gid);
        if (cid && cid.conv_id) {
          try { await db.batchUpsertGroupMembers(cid.conv_id, members); } catch (e) {}
        }
      }
    } catch (e) { /* 单群刷新失败不影响其它 */ }
    // 通知会话页：群成员缓存已刷新，可能需重拉以更新气泡发言人（群名片变更）
    commit('BUMP_GROUP_MEMBER_SYNC', gid);
    // 群成员就绪后重算受影响的群会话预览（把退化的裸 user_id 发言人补正为昵称/群名片）
    await dispatch('refreshConvPreviews').catch(() => {});
  },

  async enterConversation({ commit, dispatch, state }, payload) {
    // chat.vue 传入对象 {convId, convType, targetId, groupId}，兼容字符串与对象两种调用
    const rawConvId = typeof payload === 'string' ? payload : (payload && payload.convId);
    // 对端/群组标识：优先显式传入的 targetId / groupId（通讯录、好友页进入时可能只带此值）
    const peerOrGroup = (payload && (payload.targetId || payload.groupId)) || rawConvId || '';
    if (!rawConvId && !peerOrGroup) return null;
    const convType = (typeof payload === 'object' && payload && payload.convType) || CONV_TYPE.C2C;

    // 解析出真实的会话 id（服务端权威）：
    // - 从会话列表进入：rawConvId 已是服务端会话 id，直接使用；
    // - 从通讯录 / 好友页进入：可能只带对端 id / 群 id，需要反查服务端会话列表。
    // 反查不到说明是尚未建好的新会话，仅用对端 / 群 id 作为本地临时 key，不拉历史、不清未读。
    let effectiveConvId = null;
    let isNew = false;

    if (convType === CONV_TYPE.GROUP) {
      // 群会话 conv_id 形如 group_{groupId}；优先按该规则直接匹配，再回退 target_id 匹配
      const grpConvId = 'group_' + peerOrGroup;
      const found = peerOrGroup
        ? state.conversations.find(
          (c) =>
            c.conv_type === CONV_TYPE.GROUP &&
            (c.conv_id === grpConvId || (c.target_id && c.target_id === peerOrGroup))
        )
        : null;
      if (found) effectiveConvId = found.conv_id;
      else if (rawConvId) effectiveConvId = rawConvId;
      else {
        // 新建群 / 首次从群 id 进入：本地尚未建会话记录，但仍应以服务端会话 id（group_{groupId}）为准拉取历史，
        // 不能按“新会话”跳过 fetchHistory——否则服务端已落库的消息（建群系统消息、成员入群提示、其它成员发言）
        // 无法加载，表现为“进群后没有消息”。grpConvId 与既有会话列表 / 服务端群会话 id 形态一致，可直接用于 fetchHistory。
        effectiveConvId = grpConvId;
      }
    } else {
      // 单聊：原始 convId 已是 single_x_y 直接用；否则按对端 id（剥离 user_ 前缀）反查
      if (rawConvId && rawConvId.indexOf('single_') === 0) {
        effectiveConvId = rawConvId;
      } else {
        const peer = messageBiz.stripUidPrefix(peerOrGroup);
        const resolved = resolveSingleConvId(state, peer);
        if (resolved) effectiveConvId = resolved;
        else { effectiveConvId = String(peer); isNew = true; }
      }
    }

    commit('SET_CURRENT_CONV', effectiveConvId);
    commit('SET_HISTORY_PAGE', { convId: effectiveConvId, page: 1 }); // page=1 = 服务端最新一页（Vue.set确保响应式）
    if (isNew) return effectiveConvId; // 新会话：无历史、无未读

        // 纯拉取（云端真相源）：进会话即向服务端拉取最新一页历史展示，不落本地库。
        // 这样设备1重登也能看到设备2收到的最新消息；无需 localConvIds 过滤 / 未读门控。
        const conv = state.conversations.find((c) => c.conv_id === effectiveConvId);
        const srvLastRead = conv ? Number(conv.last_read_seq) || 0 : 0;
        try {
          const serverMsgs = await messageBiz.fetchHistory(effectiveConvId, 1, 50);
          // 合并而非整体替换：拉取期间经 WS 到达内存的消息（如服务端补写的通话记录系统消息、
          // 本端仍在发送中的乐观消息）不在这一页历史里，整页替换会把它们抹掉。
          // 这里保留内存中服务端历史未包含的消息，再合并去重、按时间排序。
          const existing = state.messages[effectiveConvId] || [];
          const serverIds = new Set((serverMsgs || []).map((m) => m.client_msg_id));
          const extra = existing.filter((m) => !serverIds.has(m.client_msg_id));
          const merged = dedupeMessages(
            (serverMsgs || []).concat(extra).map((m) => {
              const dupId = resolveDupClientMsgId(state, m);
              return dupId !== m.client_msg_id ? Object.assign({}, m, { client_msg_id: dupId }) : m;
            })
          );
          merged.sort((a, b) => {
            const t = (a.create_time || 0) - (b.create_time || 0);
            if (t !== 0) return t;
            const s = (a.seq || 0) - (b.seq || 0);
            if (s !== 0) return s;
            return (a.client_msg_id || '') < (b.client_msg_id || '') ? -1 : (a.client_msg_id || '') > (b.client_msg_id || '') ? 1 : 0;
          });
          commit('SET_MESSAGES', { convId: effectiveConvId, list: merged });
          // 同步会话列表「最后一条消息」预览：进入会话拉取的最新一页可能含服务端补写的
          // 通话记录（call_record）等系统消息，退回列表时需与聊天气泡一致地回写预览。
          const lastMsg = merged.length ? merged[merged.length - 1] : null;
          if (lastMsg) {
            commit('UPDATE_CONV_PREVIEW', {
              convId: effectiveConvId,
              preview: convPreviewWithSender(lastMsg, state),
              type: lastMsg.msg_type,
              time: lastMsg.create_time,
            });
          }
        } catch (e) {
          console.error('[im] 拉取历史失败，继续用空列表', e);
        }

        // 3) 进入会话即已读：清零未读 + 上报已读（后台执行，不阻塞首屏渲染）。
        //    已读游标取「服务端权威 last_read_seq」与「本地/服务端真实最大 seq」的较大值：
        //    - 修复现象 1（跨设备未读反复出现）：本地为空时旧逻辑算出 maxSeq=0 而完全不上报，
        //      改用 srvLastRead 作为兜底，保证已读位置不会低于服务端已知值；
        //    - 同步后 state.messages 已含服务端消息，localMaxSeq 覆盖到真实最大 seq，上报准确。
        //    关键优化：markRead 是网络请求，不需要 await 阻塞首屏渲染——消息已通过 SET_MESSAGES 提交，
        //    UI 可以立即渲染并定位到底部，markRead 在后台静默上报即可，减少 0.3-0.8s 的白屏/卡顿。
        commit('SET_CONV_UNREAD_ZERO', effectiveConvId);
        const msgs = state.messages[effectiveConvId] || [];
        let localMaxSeq = 0;
        for (const m of msgs) { const s = Number(m.seq) || 0; if (s > localMaxSeq) localMaxSeq = s; }
        const lastReadSeq = Math.max(srvLastRead, localMaxSeq);
        if (lastReadSeq > 0) {
          messageBiz.markRead(effectiveConvId, lastReadSeq).catch(() => {});
        }
        // 进入会话即已读：同步清除原生通知栏该会话的通知（已看不再残留、下次不叠加），
        // 并刷新角标为最新真实总数。
        keepAlive.clearNotification(effectiveConvId);
        dispatch('syncBadge');
        return effectiveConvId;
  },

  // 拉取会话最新一页并【合并】进内存（不整体替换），用于「服务端在某个动作后才补写消息」的场景。
  // 典型场景：通话挂断后服务端才写入「通话记录」系统消息（call_record，msg_type=6）。
  // 该消息虽然也会经 WS 实时下推，但挂断瞬间通话页正在关闭 / 页面栈切换，推送可能未落到内存
  // （APP 端表现为回到聊天页看不到「通话时长 xx:xx」），故以服务端为准补拉一次，两端行为一致。
  async syncConvLatest({ commit, state }, payload) {
    const convId = typeof payload === 'string' ? payload : (payload && payload.convId);
    if (!convId) return;
    // 该会话从未加载过且不是当前会话时无需补拉：用户下次进入会话会走 enterConversation 全量拉取
    const existing = state.messages[convId];
    if (!existing && state.currentConvId !== convId) return;

    let serverMsgs = [];
    try {
      serverMsgs = await messageBiz.fetchHistory(convId, 1, 50);
    } catch (e) {
      console.error('[im] 同步会话最新消息失败', e);
      return;
    }
    const local = existing || [];
    const serverIds = new Set((serverMsgs || []).map((m) => m.client_msg_id));
    // 保留内存中服务端最新页尚未包含的消息（如刚发出还在发送中的乐观消息），避免补拉把它们抹掉
    const extra = local.filter((m) => !serverIds.has(m.client_msg_id));
    const merged = dedupeMessages(
      (serverMsgs || []).concat(extra).map((m) => {
        const dupId = resolveDupClientMsgId(state, m);
        return dupId !== m.client_msg_id ? Object.assign({}, m, { client_msg_id: dupId }) : m;
      })
    );
    merged.sort((a, b) => {
      const t = (a.create_time || 0) - (b.create_time || 0);
      if (t !== 0) return t;
      const s = (a.seq || 0) - (b.seq || 0);
      if (s !== 0) return s;
      return (a.client_msg_id || '') < (b.client_msg_id || '') ? -1 : (a.client_msg_id || '') > (b.client_msg_id || '') ? 1 : 0;
    });
    commit('SET_MESSAGES', { convId, list: merged });
    // 同步会话列表「最后一条消息」预览：补拉常用于通话结束回到会话（服务端补写 call_record
    // 系统消息，如「通话时长 02:00」）。若不回写 last_msg_preview，列表会停留在上一条旧消息，
    // 与聊天气泡不一致。取最新一条消息（merged 已按时间升序，末位即最新）统一走 preview 渲染。
    const lastMsg = merged.length ? merged[merged.length - 1] : null;
    if (lastMsg) {
      commit('UPDATE_CONV_PREVIEW', {
        convId,
        preview: convPreviewWithSender(lastMsg, state),
        type: lastMsg.msg_type,
        time: lastMsg.create_time,
      });
    }
  },

  async loadMoreMessages({ commit, state }, { convId }) {
    // 纯拉取：向服务端 fetchHistory 翻更早的分页（page 自增，page=1 为最新一页）。
    // historyPage[convId] === -1 表示服务端已无更早消息。
    // 关键：分页size必须与首次加载(enterConversation中size=50)保持一致，
    // 否则服务端 offset=(page-1)*size 会导致page=2 size=20与page=1 size=50数据重叠，
    // 新消息全部被dedupe去掉，newAdded=0被误判为末页，分页无法继续。
    const PAGE_SIZE = 50;
    const curPage = state.historyPage[convId];
    if (curPage === -1) return;
    const nextPage = (curPage || 1) + 1;
    let older = [];
    try {
      older = await messageBiz.fetchHistory(convId, nextPage, PAGE_SIZE);
    } catch (e) {
      console.error('[im] 加载更多失败', e);
      return;
    }
    const list = state.messages[convId] || [];
    if (older.length < PAGE_SIZE) commit('SET_HISTORY_PAGE', { convId, page: -1 }); // 末页标记
    else commit('SET_HISTORY_PAGE', { convId, page: nextPage });
    // 把更早的消息拼接到最前，跨来源去重（实时/历史/乐观副本视为同一条），消除重复气泡
    const merged = dedupeMessages(older.concat(list));
    merged.sort((a, b) => {
      const t = (a.create_time || 0) - (b.create_time || 0);
      if (t !== 0) return t;
      const s = (a.seq || 0) - (b.seq || 0);
      if (s !== 0) return s;
      return (a.client_msg_id || '') < (b.client_msg_id || '') ? -1 : (a.client_msg_id || '') > (b.client_msg_id || '') ? 1 : 0;
    });
    commit('SET_MESSAGES', { convId, list: merged });
  },

  async sendText({ commit, state, dispatch }, { convId, sendId, convType, text, quote, clientMsgId, atUsers }) {
    const cid = clientMsgId || messageBiz.genClientMsgId();
    const content = quote ? { text, quote } : { text };
    const refMsgId = (quote && quote.id) || '';
    // @ 群成员：@ 信息内嵌于文本（content 中写为 @user_id / @all），由服务端按正则解析（见 WS 文档 Mention 章节）。
    // 不再下发 extra.at_users：WS 文档明确 @ 无独立接口、随 content 解析，故仅依赖文本中的 @user_id。
    const atUsersArr = (atUsers && atUsers.length) ? atUsers.slice() : [];
    const msg = {
      client_msg_id: cid, conv_id: convId, conv_type: convType,
      from_user_id: myId(), msg_type: MSG_TYPE.TEXT, content_json: content,
      ref_msg_id: refMsgId,
      at_users: atUsersArr,
      is_self: 1,
      status: MSG_STATUS.SENDING, seq: 0, create_time: Date.now(), is_read: 1,
    };
    commit('APPEND_MESSAGE', { convId, msg });
    commit('UPDATE_CONV_PREVIEW', { convId, preview: convPreviewWithSender(msg, state), type: MSG_TYPE.TEXT, time: msg.create_time });
    // WS 优先发送，未连或 ACK 超时回退 HTTP（成功态由 onAck / HTTP 兜底写入）
    await dispatchSend({ commit }, { convId, sendId, convType, clientMsgId: cid, msgType: MSG_TYPE.TEXT, content, refMsgId });
    // 新会话（本地临时 key）：首次发送成功后服务端已建好会话，拉取真实会话 id
    dispatch('resolveNewConv', { convId, convType });
  },

  async sendMedia({ commit, state, dispatch }, { convId, sendId, convType, msgType, filePath, extra, clientMsgId, quote }) {
    // 失败消息重发时复用原 client_msg_id，使 APPEND_MESSAGE 原地替换失败气泡而非新增一条
    const cid = clientMsgId || messageBiz.genClientMsgId();
    let content = Object.assign({}, extra);
    // 引用：合并进 content（图片走顶层 quote 参数；视频/语音/文件由调用方统一改传顶层 quote）。
    // 快照 sender/snippet/id，使引用自包含、不依赖原消息是否仍在。
    if (quote) content.quote = quote;
    if (filePath) {
      // 发送方本地原始文件：查看时直接读本地，无需再次下载
      content.local_path = filePath;
      // 体积以「本地文件真实大小」为准：uni.chooseMedia 上报的 size 在 iOS 上可能对应相册
      // 原始资产，与导出到临时目录、实际上传的副本并非同一文件，导致视频体积显示错误。
      // 接收方的 size 由服务端随 content 下发，故在此修正一次即两端一致。
      if (msgType === MSG_TYPE.VIDEO || msgType === MSG_TYPE.FILE) {
        try {
          const realSize = await download.localFileSize(filePath);
          if (realSize > 0) content.size = realSize;
        } catch (e) {}
      }
      if (msgType === MSG_TYPE.VIDEO) {
        content.duration = content.duration || 0;
        content.size = content.size || 0;
        // 对齐文档 msg_type=7：视频封面字段为 thumbnail，本地缓存路径为 thumbnail_local
        if (extra && extra.thumbnail) content.thumbnail_local = extra.thumbnail;
      }
      if (msgType === MSG_TYPE.FILE) content.name = (extra && extra.name) || content.name || '';
    }
    // 先落一条“发送中”的消息（带占位 + 进度），让发送方立即看到媒体占位与上传进度（微信式）
    const msg = {
      client_msg_id: cid, conv_id: convId, conv_type: convType,
      from_user_id: myId(), msg_type: msgType, content_json: content,
      ref_msg_id: (quote && quote.id) || '',
      is_self: 1,
      status: MSG_STATUS.SENDING, progress: 0, seq: 0, create_time: Date.now(), is_read: 1,
    };
    commit('APPEND_MESSAGE', { convId, msg });
    commit('UPDATE_CONV_PREVIEW', { convId, preview: convPreviewWithSender(msg, state), type: msgType, time: msg.create_time });
    if (filePath) {
      try {
        // 上传进度回填：progress 仅在发送中状态展示，成功后由气泡隐藏（微信式占位 + 进度）。
        // 必须节流：大文件上传时 onProgressUpdate 回调极密（每秒数十次），每次都 commit 会让
        // 会话页整条消息列表反复重渲染，表现为「上传中界面卡顿、点按钮/返回几秒才有响应」。
        let lastPct = -1;
        let lastAt = 0;
        const onProgress = (p) => {
          const pct = Math.max(0, Math.min(100, Math.round(Number(p) || 0)));
          const now = Date.now();
          // 距上次不足 5% 且不足 300ms 的中间态直接丢弃（100% 必须放行）
          if (pct < 100 && pct - lastPct < 5 && now - lastAt < 300) return;
          lastPct = pct;
          lastAt = now;
          commit('UPDATE_MESSAGE', { convId, msg: { client_msg_id: cid, progress: pct } });
        };
        const up = await uploadBiz.uploadMedia(filePath, msgType, extra && extra.name, onProgress);
        content.url = up.url;
        // 视频：封面图随主文件单独上传 OSS，拿到公网 thumbnail（文档要求视频消息带封面）
        if (msgType === MSG_TYPE.VIDEO && extra && extra.thumbnail) {
          try {
            const tup = await uploadBiz.uploadMedia(extra.thumbnail, MSG_TYPE.IMAGE, '', onProgress);
            if (tup && tup.url) content.thumbnail = tup.url;
          } catch (e) { console.error('upload video thumbnail fail', e); }
        }
        // 上传完成后把永久缓存路径回写 local_path：将本地原始文件登记为 content.url 的缓存，
        // 使发送方重进会话即时可见（不依赖可能被系统回收的临时文件），并与接收方共享同一缓存键。
        try {
          const permanent = await download.registerLocal(content.url, filePath, content.size, cacheTypeOfMsg(msgType));
          if (permanent) content.local_path = permanent;
          // 清理文件选择产生的临时副本（_doc/im_upload/）：已登记为永久缓存，源副本冗余，
          // 不删除会随发送次数无限累积、长期占用内部存储（下载缓存有 LRU，此处无）。
          // 仅清理文件选择专用目录下的副本，不误删图片/视频等其他临时路径。
          if (permanent && typeof filePath === 'string' && filePath.indexOf('_doc/im_upload/') === 0) {
            try {
              if (typeof plus !== 'undefined' && plus.io) {
                plus.io.resolveLocalFileSystemURL(filePath, (e) => e.remove(() => {}, () => {}), () => {});
              }
            } catch (e) {}
          }
          if (msgType === MSG_TYPE.VIDEO && content.thumbnail && extra && extra.thumbnail) {
            const tl = await download.registerLocal(content.thumbnail, extra.thumbnail, 0, CACHE_TYPE.THUMB);
            if (tl) content.thumbnail_local = tl;
          }
        } catch (e) {}
        // 上传完成，写回最终 url（仍保持 SENDING，等待服务端 ACK/HTTP 兜底置 SUCCESS）
        commit('UPDATE_MESSAGE', { convId, msg: { client_msg_id: cid, content_json: content, progress: 100, status: MSG_STATUS.SENDING } });
      } catch (e) {
        commit('UPDATE_MESSAGE', { convId, msg: { client_msg_id: cid, status: MSG_STATUS.FAILED } });
        uni.showToast({ title: '上传失败', icon: 'none' });
        return;
      }
    }
    // WS 优先发送，未连或 ACK 超时回退 HTTP（成功态由 onAck / HTTP 兜底写入）
    await dispatchSend({ commit }, { convId, sendId, convType, clientMsgId: cid, msgType, content, refMsgId: (quote && quote.id) || '', extra });
    // 新会话（本地临时 key）：首次发送成功后服务端已建好会话，拉取真实会话 id
    dispatch('resolveNewConv', { convId, convType });
  },

  async recallMessage({ commit, state }, { convId, clientMsgId }) {
    try {
      // 撤回需服务端 msg_id（文档 /api/message/recall 必填 msg_id）
      const local = (state.messages[convId] || []).find((m) => m.client_msg_id === clientMsgId);
      const msgId = local && local.msg_id;
      if (!msgId) throw new Error('消息ID缺失，无法撤回');
      await messageBiz.recall(msgId, convId);
      // 仅改状态为已撤回，保留 content_json / at_users / ref_msg_id（供“重新编辑”按条还原）
      commit('UPDATE_MESSAGE', { convId, msg: { client_msg_id: clientMsgId, status: MSG_STATUS.RECALLED } });
    } catch (e) { toastApiError(e, '撤回失败'); }
  },

  async deleteMessage({ commit }, { convId, clientMsgId }) {
    // 纯拉取：仅从内存态移除，下次进会话会从服务端重新拉取（服务端为真相源）。
    commit('REMOVE_MESSAGE', { convId, clientMsgId });
  },

  async forwardMessage({ commit }, { targets, original }) {
    const content = Object.assign({}, original.content_json, { forward_from: original.conv_id });
    for (const t of targets) {
      const convType = t.convType;
      const sendId = t.sendId || t.convId;
      const clientMsgId = messageBiz.genClientMsgId();
      const msg = {
        client_msg_id: clientMsgId, conv_id: t.convId, conv_type: convType,
        from_user_id: myId(), msg_type: original.msg_type, content_json: content,
        is_self: 1,
        status: MSG_STATUS.SENDING, seq: 0, create_time: Date.now(), is_read: 1,
      };
      commit('APPEND_MESSAGE', { convId: t.convId, msg });
      commit('UPDATE_CONV_PREVIEW', { convId: t.convId, preview: convPreviewWithSender(msg, state), type: original.msg_type, time: msg.create_time });
      try {
        // 走文档 /api/message/forward 端点：传原始 msg_id + 目标，服务端负责复制原文内容
        const data = await messageBiz.forward(original.msg_id, convType, sendId, t.convId, clientMsgId);
        const seq = (data && (data.seq || data.conv_seq)) || 0;
        const msgId = (data && data.msg_id) || '';
        const realConvId = (data && data.conversation_id) || t.convId;
        commit('UPSERT_MESSAGE_CROSS_CONV', { convId: realConvId, msg: { client_msg_id: clientMsgId, status: MSG_STATUS.SUCCESS, seq, msg_id: msgId } });
      } catch (e) {
        commit('UPDATE_MESSAGE', { convId: t.convId, msg: { client_msg_id: clientMsgId, status: MSG_STATUS.FAILED } });
      }
    }
  },

  async editMessage({ commit, state }, { convId, clientMsgId, text }) {
    try {
      // 编辑需服务端 msg_id（文档 /api/message/edit 必填 msg_id）
      const local = (state.messages[convId] || []).find((m) => m.client_msg_id === clientMsgId);
      const msgId = local && local.msg_id;
      if (!msgId) throw new Error('消息ID缺失，无法编辑');
      const data = await messageBiz.editMessage(msgId, text);
      const newContent = (data && data.content) || text;
      const content_json = Object.assign({}, (local && local.content_json) || {}, { text: newContent });
      commit('UPDATE_MESSAGE', { convId, msg: { client_msg_id: clientMsgId, content_json, status: MSG_STATUS.SUCCESS } });
    } catch (e) { uni.showToast({ title: '编辑失败', icon: 'none' }); }
  },

  async refreshConversations({ commit }) {
    // 会话列表以服务端为唯一真相源：直接拉取服务端覆盖内存列表（不再读本地缓存）。
    const list = await conversationBiz.fetchConversationList((convId) => makeNickResolver(state, convId));
    // 请求成功即应用服务端结果——包括正常空列表（服务端确认无会话时清空内存旧数据）。
    // 请求异常（getRequest reject）会抛错走调用方 try/catch，不执行此处 commit，内存旧数据得以保留
    // （网络抖动/服务端异常时不把"暂时拉不到"误当"没有会话"清空列表）。
    if (Array.isArray(list)) {
      commit('SET_CONVERSATIONS', list);
      commit('ENSURE_CONV_DISPLAY');
    }
    // 会话列表已就绪：对账「进行中通话」，使被叫冷启动未收到推送时也能在列表上看到入口
    getCallManager().checkActiveCalls();
  },
  async refreshFriends({ commit }) {
    // 关系链缓存（需求4：只缓存不落真相源）：本地库预热 → 网络补偿 → 回写库闭环。
    // 本地命中即先填充通讯录/备注，弱网/离线不白屏；网络结果覆盖式刷新保证终态正确。
    try {
      const local = await db.getFriends();
      if (local && local.length) {
        commit('SET_FRIENDS', local);
        commit('ENSURE_CONV_DISPLAY');
      }
    } catch (e) {}
    // 网络补偿（始终以服务端为准）+ 回写本地库（批量落库，仅变更才写）
    const list = await friendBiz.fetchFriends();
    commit('SET_FRIENDS', list);
    commit('ENSURE_CONV_DISPLAY');
    try { await db.batchUpsertFriends(list); } catch (e) {}
  },
  async refreshPending({ commit, dispatch }) {
    const list = await friendBiz.fetchPending();
    commit('SET_PENDING', list);
    // 待办数量变化：同步桌面角标
    dispatch('syncBadge');
  },
  // 好友申请通过后的业务处理（按服务端 friend_accepted 事件处理会话显示）：
  // 服务端在 accept 事务内已预建单聊会话（conversations + 双向 conversation_participants），
  // 并通过 system_notify 帧向申请人与同意方双端分别推送差异化文案 content 与 conversation_id：
  //   申请人端：对方已通过你的好友申请；同意方端：你和 xxx 已成为好友
  // 1) 优先用服务端下发的 conversation_id 注入会话列表（确定性 single_{较小ID}_{较大ID}，
  //    无需任一方先发消息即可直接进入）；缺失时（旧服务端）退化为以对端 id 作本地 key；
  // 2) 双方会话均置未读 1（本端系统消息计为未读），会话列表可见红点，
  //    满足「被申请方同意后双方都能看到会话和未读消息」；
  // 3) 插入本地系统消息（同文案）、刷新好友列表；同意方（新的朋友页）accept 成功后调用本 action，
  //    凭返回的会话 id 直接跳转聊天页。
  // 幂等：同意方主动调用与 WS 帧双路到达，同对端 60s 内只注入一次会话/消息；若本次才拿到服务端
  // conversation_id（此前 fallback 以对端 id 建了临时会话），则整体迁移到权威 id，列表不留重复项。
  async onFriendAccepted({ commit, state, dispatch }, params) {
    try {
      const payload = (params && params.payload) || params || {};
      // 服务端按接收端下发的文案；未携带时兜底为申请人端文案（兼容旧服务端）
      const tipText = (params && params.content) || '对方已通过你的好友申请';
      const peerId = messageBiz.stripUidPrefix(payload.user_id) || '';
      if (!peerId) return null;
      const nickname = payload.nickname || '';
      const avatar = payload.avatar_url || '';
      const friend = state.friends.find((f) => messageBiz.stripUidPrefix(f.friend_id) === peerId);
      const title = (friend && (friend.remark || friend.nickname)) || nickname || '新会话';
      // 会话 id 优先级：服务端预建会话 id（权威）→ 服务端会话列表反查 → 对端 id（本地临时 key）
      const convId = payload.conversation_id || resolveSingleConvId(state, peerId) || peerId;
      const now = Date.now();
      // 幂等防重：重复到达仅升级迁移（fallback → 服务端 id），不重复注入会话/消息/toast
      const seen = _acceptedSeen[peerId];
      const isRepeat = !!seen && (now - seen) < 60000;
      if (isRepeat) {
        if (payload.conversation_id) _upgradeFallbackConv(state, commit, peerId, convId);
        return convId;
      }
      _acceptedSeen[peerId] = now;
      // 首次拿到服务端真实会话 id 且本地已存在临时会话（对端 id key）→ 并入权威 id
      if (convId !== peerId) _upgradeFallbackConv(state, commit, peerId, convId);
      commit('UPSERT_CONVERSATION', {
        conv_id: convId,
        conv_type: CONV_TYPE.C2C,
        target_id: peerId,
        peer_id: peerId,
        title,
        avatar: (friend && friend.avatar) || avatar,
        last_msg_preview: tipText,
        last_msg_type: MSG_TYPE.SYSTEM,
        last_msg_time: now,
        unread_count: 1, // 双方会话可见未读：本地系统消息计为 1 条未读（进入会话即清零）
        draft: '',
        ext: null,
      });
      // 本地系统消息（不进发送链路），文案与服务端 content 一致（双端差异化）
      commit('APPEND_MESSAGE', {
        convId,
        msg: {
          msg_id: messageBiz.genClientMsgId(),
          client_msg_id: messageBiz.genClientMsgId(),
          conversation_id: convId,
          conv_id: convId,
          conv_type: CONV_TYPE.C2C,
          from_user_id: peerId,
          from_nickname: nickname,
          msg_type: MSG_TYPE.SYSTEM,
          content_json: JSON.stringify({ notify_type: 'friend_accept', tip: tipText }),
          create_time: now,
          status: MSG_STATUS.SUCCESS,
          sender_is_self: 0,
          is_local_tip: 1,
        },
      });
      // 刷新好友列表使新好友进入通讯录；补全会话标题/头像展示
      dispatch('refreshFriends').catch(() => {});
      commit('ENSURE_CONV_DISPLAY');
      // 不再弹"已成为好友"toast：会话已创建并带 1 条未读系统消息（列表可见红点），
      // 用户点开会话即看到提示文案（微信式：不打扰，仅凭会话列表感知）
      return convId;
    } catch (e) {
      console.error('[IM] onFriendAccepted 处理失败', e);
      return null;
    }
  },
  // WS system_notify 帧处理：实时维护好友申请未读角标（无需等待接口轮询）
  async onSystemNotify({ commit, dispatch, getters }, p) {
    try {
      const envelope = typeof p === 'string' ? safeParse(p) : p;
      if (!envelope) return;
      const action = envelope.action;
      const payload = safeParse(envelope.data); // data 为 JSON 字符串，需二次解析
      if (action === 'friend_apply') {
        if (payload) {
          commit('ADD_PENDING', payload);
          dispatch('syncBadge'); // 好友申请计入桌面角标
          // 收到好友申请：弹系统通知提醒（独立通知，点击跳转通讯录/申请页）
          // 通知携带全局角标数（未读会话+好友申请）承载桌面角标：好友申请无会话通知，
          // 华为/荣耀等"读通知 number"的厂商靠这条系统通知的 number 显示角标（微信同款）。
          const applyName = (payload && (payload.nickname || payload.from_nickname || payload.remark)) || envelope.title || '新用户';
          const badgeTotal = (getters.totalUnread || 0) + (getters.pendingApplyCount || 0);
          keepAlive.notifySystem('新的好友申请', `${applyName} 请求添加你为好友`, badgeTotal);
        }
      } else if (action === 'friend_accepted') {
        const rid = (payload && payload.request_id) || (typeof envelope.data === 'number' ? envelope.data : null);
        if (rid) commit('REMOVE_PENDING', rid);
        dispatch('syncBadge');
        // 服务端按接收端下发差异化文案（申请人：对方已通过你的好友申请；同意方：你和 xxx 已成为好友），
        // 会话预览/系统消息须用该 content，避免双端显示同一句硬编码文案
        if (payload) await dispatch('onFriendAccepted', { payload, content: envelope.content || '' });
      } else if (action === 'friend_rejected') {
        const rid = (payload && payload.request_id) || (typeof envelope.data === 'number' ? envelope.data : null);
        if (rid) commit('REMOVE_PENDING', rid);
        // 申请未通过：记录暂存至待办事项列表；通讯录角标提示功能后续补充
        if (payload) commit('ADD_REJECTED_APPLY', payload);
        dispatch('syncBadge');
      } else if (action === 'friend_del') {
        // 对方删除我（或我删除了对方被服务端广播）：刷新好友列表使该好友从通讯录移除，
        // 会话列表标题/预览随之补正；删除后会话保留（微信同款），仅关系链数据刷新
        dispatch('refreshFriends').catch(() => {});
        dispatch('refreshConversations').catch(() => {});
      } else {
        //uni.showToast({ title: envelope.content || envelope.message || '新消息', icon: 'none' });
      }
    } catch (e) {
      console.error('[IM] onSystemNotify 解析失败', e, p);
    }
  },
  async refreshGroups({ commit }) {
    // 关系链缓存（需求4：只缓存不落真相源）：本地库预热 → 网络补偿 → 回写库闭环。
    // 本地命中即先填充群名/头像/人数，弱网/离线不白屏；网络结果覆盖式刷新保证终态正确。
    try {
      const local = await db.getGroups();
      if (local && local.length) {
        commit('SET_GROUPS', local);
        commit('ENSURE_CONV_DISPLAY');
      }
    } catch (e) {}
    // 网络补偿（始终以服务端为准）+ 回写本地库（批量落库，仅变更才写）
    const list = await groupBiz.fetchMyGroups();
    commit('SET_GROUPS', list);
    commit('ENSURE_CONV_DISPLAY');
    try { await db.batchUpsertGroups(list); } catch (e) {}
  },
  // 会话列表预取群成员：群会话预览的发言人（群聊「昵称: 内容」）与文本 @昵称 映射。
  // 三级方案（对齐通知栏原生兜底 + 通话链路，共用同一份本地资料缓存）：
  //   1) 本地库优先：im_group_members 有缓存（曾进过群/通话落库）→ 毫秒级读盘写入 store，
  //      冷启动即显示昵称，离线可用（与原生 KeepAliveContactCache 读同一 SQLite，行为一致）；
  //   2) 网络补全：本地库没有的群（新群/从未进过）→ fetchGroupMembers 拉取（覆盖通知栏盲区）；
  //   3) 落库：网络拉回的成员写回 im_group_members（grp_xxx 真实群 id + convId 双 key，
  //      与 call/manager.js 一致），下次冷启动直接读库，且让原生通知栏兜底也能用上。
  // 并发限 5 防群多时瞬时打爆连接；单群失败不影响其它。
  async prefetchGroupMembers({ commit, state, dispatch }) {
    const groupConvIds = [];
    (state.conversations || []).forEach((c) => {
      if (c && c.conv_type === CONV_TYPE.GROUP) groupConvIds.push(c.conv_id);
    });
    if (!groupConvIds.length) return;
    // 归一化为真实群 id（grp_xxx），优先用群列表映射，其次 normalizeGroupId
    const realIds = [];
    groupConvIds.forEach((cid) => {
      const g = (state.groups || []).find((x) => x.conv_id === cid || x.group_id === cid);
      const rid = (g && g.group_id) || messageBiz.normalizeGroupId(cid) || cid;
      if (rid && realIds.indexOf(rid) === -1) realIds.push(rid);
    });
    // 1) 本地库优先：已持久化的群成员直接读盘（不触发网络）
    const localMap = {};
    await Promise.all(realIds.map(async (rid) => {
      try {
        const local = await db.getGroupMembers(rid);
        if (local && local.length) {
          localMap[rid] = local;
          commit('SET_GROUP_MEMBERS', { groupId: rid, members: local });
        }
      } catch (e) { /* 单群读库失败忽略 */ }
    }));
    // 2) 网络补全：内存与本地库都无成员（新群）的走接口拉取
    const todo = realIds.filter((rid) =>
      !localMap[rid]
      && (!(state.groupMembers || {})[rid] || !(state.groupMembers[rid] || []).length)
    );
    const CONCURRENCY = 5;
    for (let i = 0; i < todo.length; i += CONCURRENCY) {
      const batch = todo.slice(i, i + CONCURRENCY);
      await Promise.all(batch.map(async (rid) => {
        try {
          const members = await groupBiz.fetchGroupMembers(rid);
          if (members && members.length) {
            commit('SET_GROUP_MEMBERS', { groupId: rid, members });
            // 3) 落库：真实群 id + convId 双 key（对齐 call/manager.js 与原生通知栏兜底）
            try { await db.batchUpsertGroupMembers(rid, members); } catch (e) {}
            const cid = (state.groups || []).find((g) => g.group_id === rid);
            if (cid && cid.conv_id) { try { await db.batchUpsertGroupMembers(cid.conv_id, members); } catch (e) {} }
          }
        } catch (e) { /* 单个群失败不影响其它 */ }
      }));
    }
    // 群成员就绪后重算受影响的群会话预览（把首次生成时退化的裸 user_id 发言人补正为昵称）
    await dispatch('refreshConvPreviews').catch(() => {});
  },
  // 群成员预取完成后，对仍显示裸 user_id 发言人的群会话预览重新生成：
  // toConv 已保留 last_msg_sender_raw / last_msg_content_raw，此处用最新群成员 resolver 重算并覆盖 preview。
  async refreshConvPreviews({ commit, state }) {
    (state.conversations || []).forEach((c) => {
      if (c.conv_type !== CONV_TYPE.GROUP || !c.last_msg_sender_raw || !c.last_msg_content_raw) return;
      // 当前 resolver 已能解析出发言人昵称才重算（避免覆盖已正常的预览）
      const resolver = makeNickResolver(state, c.conv_id);
      const nick = resolver(c.last_msg_sender_raw);
      if (!nick) return;
      const preview = conversationBiz.convPreviewWithSender(c.last_msg_content_raw, c.last_msg_type, c.last_msg_sender_raw, resolver);
      if (preview && preview !== c.last_msg_preview) {
        commit('UPDATE_CONV_PREVIEW', { convId: c.conv_id, preview, type: c.last_msg_type, time: c.last_msg_time });
      }
    });
  },
  // 别名：页面统一使用 fetch* 命名
  async fetchConversations({ dispatch }) { return dispatch('refreshConversations'); },
  // 新会话首次发送成功后，按对端 id 从服务端会话列表反查真实会话 id，并把 currentConvId 切到服务端 id，
  // 使后续发送、消息展示均使用服务端权威会话 id（避免前端伪造 single_x_y）
  async resolveNewConv({ commit, state, dispatch }, { convId, convType }) {
    if (convType === CONV_TYPE.C2C && typeof convId === 'string' && convId.indexOf('single_') !== 0) {
      try { await dispatch('refreshConversations'); } catch (e) { console.error('refreshConversations failed', e); }
      const real = resolveSingleConvId(state, convId);
      if (real && state.currentConvId === convId) {
        // 把临时会话（对端 uid 为 key）里已发出的消息整体迁移到服务端真实会话 id，避免消息在切换会话 id 后丢失
        commit('MIGRATE_MESSAGES', { fromId: convId, toId: real });
        commit('SET_CURRENT_CONV', real);
      }
    }
  },
  async fetchFriends({ dispatch }) { return dispatch('refreshFriends'); },
  async fetchGroups({ dispatch }) { return dispatch('refreshGroups'); },
  async fetchPending({ dispatch }) { return dispatch('refreshPending'); },
  // 清空聊天记录（用户级软删除）：调服务端 /conversation/clear 置 clear_seq，成功后清本地缓存做“即时反馈”。
  // 注意：消息以服务端为真源，每次进会话都向服务端重拉，本地 state.messages 仅是临时缓存、无本地消息库；
  // 因此这里的清内存只为“成功后让当前界面立即变空”的乐观更新，绝不充当失败兜底——
  // 服务端失败必须抛出错误交调用方提示（重试），不可先清内存制造“假成功”。
  // - 单会话：对该会话调用清空接口；
  // - 全量（无 convId，如设置页“清空全部”）：服务端无“清空全部”接口，遍历当前会话逐个调用（任一失败即整体失败）。
  async clearMessages({ commit, state, dispatch }, { convId, convType, friendId } = {}) {
    if (convId) {
      const isC2C = convType === CONV_TYPE.C2C;
      await conversationBiz.clearConversation({
        convId: isC2C ? '' : convId,
        friendId: isC2C ? (friendId || convId) : '',
      });
      commit('CLEAR_CONV_MESSAGES', convId);
    } else {
      const convs = state.conversations || [];
      await Promise.all(convs.map((c) => {
        const isC2C = c.conv_type === CONV_TYPE.C2C;
        return conversationBiz.clearConversation({
          convId: isC2C ? '' : c.conv_id,
          friendId: isC2C ? c.target_id : '',
        });
      }));
      commit('CLEAR_ALL_MESSAGES');
    }
    // 清空消息后各会话未读归零，同步桌面角标（否则角标残留已清空会话的未读数）
    dispatch('syncBadge');
  },
  // 离开会话：清空当前会话标记，使后续该会话消息重新累计未读。
  // 同时清除同步标记，防止"同步消息中"提示在用户离开后残留。
  leaveConversation({ commit }) {
    commit('SET_CURRENT_CONV', '');
  },
  // 删除会话（用户级软删除）：调服务端 /conversation/delete 置 clear_seq（仅对本人隐藏），成功后移除本地内存态做即时反馈。
  // 同样不可充当失败兜底：服务端失败必须抛出由调用方提示，重试以服务端为准（无本地消息库，内存清了也会被重拉回来）。
  async deleteConversation({ commit, dispatch }, convId) {
    await conversationBiz.deleteConversation(convId);
    commit('REMOVE_CONVERSATION', convId);
    // 会话移除后其未读不再计入，同步桌面角标（否则角标残留已删除会话的未读数）
    dispatch('syncBadge');
  },
};

export default {
  namespaced: true,
  state,
  mutations,
  getters,
  actions,
};
