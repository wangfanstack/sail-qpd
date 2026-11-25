// 业务错误码 -> 用户可读提示，依据 doc/client-api-docs.json 的 x-error-codes 约定。
// 仅做文案映射：鉴权类（20000-20003）由 auth.js 跳转登录，不在此处理。
const IM_ERROR_TEXT = {
  // 通用错误 (10000-19999)
  10000: '服务器开小差了，请稍后重试',
  10001: '请求参数有误',
  10002: '请求格式错误',
  10003: '资源不存在',
  10004: '发送过于频繁，请稍后再试',
  10005: '操作不被允许',
  // 用户/关系链错误 (40000-49999)
  40000: '用户不存在',
  40001: '该用户已被禁用',
  40003: '好友关系不存在',
  40004: '你们已经是好友了',
  40005: '你已被对方拉黑，消息无法送达',
  40006: '你们还不是好友，请先添加好友',
  40007: '无权限进行此操作',
  40008: '在线设备已达上限',
  // 消息/群组错误 (50000-59999)
  50000: '消息内容过长',
  50001: '暂不支持该消息类型',
  50002: '请勿重复发送相同消息',
  50003: '消息已超过可撤回时间',
  50004: '仅本人发送的消息可撤回',
  50005: '群聊不存在',
  50006: '你不在该群聊中',
  50007: '群权限不足',
  50008: '群成员已满',
  50009: '你已是群成员',
  50010: '入群申请已过期',
  50011: '该群聊已解散',
  50016: '你已有待审批的入群申请',
  50012: '群聊已全体禁言',
  50013: '你已被群管理员禁言',
  50014: '会话不存在',
};

// 把接口返回的业务 code 转为用户可读提示；未收录的 code 回退到 fallback。
export function imErrorText(code, fallback) {
  if (code != null && IM_ERROR_TEXT[code] != null) return IM_ERROR_TEXT[code];
  return fallback || '操作失败，请稍后重试';
}

// 统一把接口错误以 Toast 提示给用户（按约定错误码映射文案）。
// 鉴权类（20000-20003）由 net.js 跳转登录，不在此重复提示。
export function toastApiError(err, fallback) {
  const code = err && err.code;
  if (code != null && code >= 20000 && code <= 20003) return;
  uni.showToast({ title: imErrorText(code, fallback), icon: 'none' });
}

export default { IM_ERROR_TEXT, imErrorText, toastApiError };
