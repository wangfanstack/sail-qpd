// 音视频通话 —— 常量定义
// 注意：call_type 与 WS msg_type 取值不同，别混淆：
//   - call_type（信令体内，契约 §3.1）：1=语音 2=视频
//   - msg_type（WS 帧顶层，用于识别"这是一通通话帧"）：9=视频 10=语音
export const CALL_TYPE = {
  VOICE: 1,
  VIDEO: 2,
};

// WS 帧 msg_type（与 utils/im/constant.js 的 MSG_TYPE 保持一致，这里集中引用便于阅读）
export const CALL_MSG_TYPE = {
  VIDEO: 9,
  VOICE: 10,
};

export const CONV_TYPE = {
  SINGLE: 1,
  GROUP: 2,
};

// 通话状态机
export const CALL_STATE = {
  IDLE: 'idle',
  CALLING: 'calling', // 主叫：已发出邀请，等待对方响应
  RINGING: 'ringing', // 被叫：收到邀请，响铃中
  CONNECTING: 'connecting', // 双方都已 accept，正在进房/建连
  CONNECTED: 'connected', // 通话中
  ENDED: 'ended', // 已结束（短暂展示原因后清理）
};

// 角色
export const CALL_ROLE = {
  CALLER: 'caller',
  CALLEE: 'callee',
};

// 下行动作（服务端经 WS 推送，契约 §4 / 方案 §3.3）
export const CALL_ACTION = {
  INVITE: 'invite',
  ACCEPT: 'accept',
  REJECT: 'reject',
  CANCEL: 'cancel',
  BUSY: 'busy',
  HANGUP: 'hangup',
  // 服务端真正结束信令（契约 §4.5/§4.6）：action=end，携带 reason（hangup/cancel/timeout/error），
  // 广播给所有参与方。客户端原先只监听 'hangup'，与契约不符，导致 _onHangup 永不触发、自动挂断全靠 TRTC 退房回调兜底。
  END: 'end',
  // 服务端检测到对端网络断开（TRTC 回调触发，契约 §4.5）。作用同 remote_leave：覆盖"服务端未下发 end"的情况。
  NET_BROKEN_PEER: 'net_broken_peer',
  TIMEOUT: 'timeout',
  MEMBER_UPDATE: 'member_update',
  GROUP_INVITE: 'group_invite',
  GROUP_CANCEL: 'group_cancel',
  JOIN: 'join',
  SWITCH_AUDIO: 'switch_audio',
  REMOTE_LEAVE: 'remote_leave',
  LEAVE: 'leave', // 群成员主动离开（非挂断）
};

// 上行拒绝原因（仅 reject 一种，busy 为服务端仲裁专属）
export const REJECT_REASON = {
  REJECT: 'reject',
};

// 超时与兜底（方案 §5.3 第 8 点 / §七）
export const CALL_TIMEOUT = {
  // 主叫未接听自动取消（服务端 45s，前端本地 50s 兜底）
  CALLING_LOCAL: 50000,
  // 被叫响铃超时（服务端 45s，前端本地 50s 兜底）
  RINGING_LOCAL: 50000,
  // 第三层保险：回调关闭时，对端 remote-leave 后多久主动 hangup（契约 §8.10 default 10s）
  REMOTE_LEAVE: 10000,
  // 进房超时：发起 enterRoom 后多久仍未 onEnterRoom 成功，判为进房失败
  ENTER_ROOM: 8000,
};

// 人数上限（方案 §一 B3）
export const CALL_LIMIT = {
  VOICE_MAX: 20,
  VIDEO_MAX: 9,
};

// 错误码（契约 §2.3，5xxxx 段；仅前端需要感知的）
export const CALL_ERR = {
  PEER_BUSY: 50100, // 被叫忙线（服务端仲裁，只推主叫）
  SELF_BUSY: 50106, // 自己已在通话（群聊已有 active 通话，引导加入而非报错）
  GONE: 50101, // 通话已失效（cancel/timeout 后 accept）
  ALREADY_ACTIVE: 50102,
  MEMBER_LIMIT: 50103,
};

// 结束原因（用于 UI 文案 / 通话记录）
export const CALL_END_REASON = {
  FINISH: 'finish', // 正常结束（挂断）
  CANCEL: 'cancel', // 主叫取消
  REJECT: 'reject', // 被叫拒绝
  BUSY: 'busy', // 对方忙线
  TIMEOUT: 'timeout', // 超时未接听
  HANGUP: 'hangup',
  LEAVE: 'leave', // 群成员离开
  ERROR: 'error',
};

// 群成员通话内状态（member_update.members[].state）
export const MEMBER_STATE = {
  INVITED: 'invited', // 已邀请未响应
  ACCEPTED: 'accepted', // 已接听/已接通
  CONNECTED: 'connected', // 已进房（部分服务端实现）
  LEAVED: 'leaved', // 已离开
  LEFT: 'left', // 已离开（服务端可能用 left）
  TIMEOUT: 'timeout', // 响铃超时未接
  REJECT: 'reject', // 已拒绝
};
