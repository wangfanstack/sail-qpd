// 信令层：上行走 HTTP（/imapi/call/*），下行经 WS 推送由本模块解析
// 字段以《音视频通话模块开发计划与接口契约》为准。
// 底层 HTTP 复用 IM 统一封装：postRequest/getRequest（utils/im/net.js，Bearer 鉴权 + {code,msg,data} 解析）
import { postRequest, getRequest } from '@/utils/im/net';
import { API } from '@/api/im';

// 下行解析：WS message 帧 → { action, body, frame }
// 帧结构：{ type, time, data:{ conversation_id, msg_type, from_user_id, to_user_id, content } }
// content 为 JSON 字符串（信令体），含 action + 业务字段
export function parseIncoming(frame) {
  const d = (frame && frame.data) || {};
  let body = {};
  try {
    body = typeof d.content === 'string' ? JSON.parse(d.content) : (d.content || {});
  } catch (e) {
    console.error('[signaling] 信令体解析失败', d.content, e);
    body = {};
  }
  return {
    action: body.action,
    body,
    frame,
    meta: {
      msgType: d.msg_type,
      fromUserId: d.from_user_id,
      toUserId: d.to_user_id,
      conversationId: d.conversation_id,
    },
  };
}

// ——— 上行接口（契约 §3）———
// postRequest 在 code!==0 时会抛出带 code 的 Error，调用方直接 try/catch 取 err.code
export function invite(payload) {
  // payload: { client_call_id, conv_type, call_type, to_user_id | group_id+invitees[], conv_id }
  return postRequest(API.CALL_INVITE, payload);
}

export function accept(callId) {
  return postRequest(API.CALL_ACCEPT, { call_id: callId });
}

export function reject(callId, reason = 'reject') {
  return postRequest(API.CALL_REJECT, { call_id: callId, reason });
}

export function cancel(callId) {
  return postRequest(API.CALL_CANCEL, { call_id: callId });
}

export function hangup(callId) {
  return postRequest(API.CALL_HANGUP, { call_id: callId });
}

export function switchAudio(callId) {
  return postRequest(API.CALL_SWITCH_AUDIO, { call_id: callId });
}

export function groupInvite(callId, invitees) {
  return postRequest(API.CALL_GROUP_INVITE, { call_id: callId, invitees });
}

// 群聊中途加入（未被邀请成员点横幅/引导加入）
export function join(callId) {
  return postRequest(API.CALL_JOIN, { call_id: callId });
}

// 查询会话进行中的通话（聊天页横幅、断线恢复对账）。单聊/群聊通用。
// 后端返回体 data.call 为 CallActiveInfo 对象；无进行中通话时 data.call = null。
// 这里解包为 CallActiveInfo 直接返回，无通话返回 null（调用方按 call_id 判空即可）。
export async function getActive(convId) {
  const data = await getRequest(API.CALL_ACTIVE, { conv_id: convId });
  return (data && data.call) ? data.call : null;
}

// 批量查询「我所在群组中正在进行通话的群」（会话列表「进行中通话」预览）。
// 后端返回体 data.list 为 CallActiveInfo[]；无则空数组。
export async function getActiveGroups() {
  const data = await getRequest(API.CALL_ACTIVE_GROUPS, {});
  return (data && Array.isArray(data.list)) ? data.list : [];
}

// 独立签发 user_sig（重连/续期用）
export function getUsersig() {
  return getRequest(API.CALL_USERSIG);
}

// 默认导出聚合对象：manager.js / call-group-banner.vue 以 `import signaling from ...` 方式使用。
// 若缺失默认导出，signaling 为 undefined，signaling.invite() 会抛 TypeError 且被上层 catch 吞掉，
// 表现为「点击拨打无任何请求发出」。
export default {
  invite,
  accept,
  reject,
  cancel,
  hangup,
  switchAudio,
  groupInvite,
  join,
  getActive,
  getActiveGroups,
  getUsersig,
};
