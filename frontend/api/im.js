// IM 模块统一端点与地址配置
import env from '@/config/env';

//#ifdef H5
// H5 开发态：env.imBaseUrl 改写为同源 origin，实际 HTTP 地址即 <origin>/imapi，
// 由 vite.config.js 的 server.proxy['/imapi'] 转发到**所选环境**（APP_ENV / config/.build-env.js）
// 的真实 IM 后端。网关前缀本身就是 /imapi，故**不需要 pathRewrite**。
// WS 不走代理：IM 的 WS 地址由 env.imWsUrl 直接给出，H5 dev 下直连真实后端。
if (typeof window !== 'undefined' && window.location) {
  const h5Origin = window.location.protocol + '//' + window.location.host;
  env.imBaseUrl = h5Origin
}
//#endif


// 去掉字符串末尾的指定后缀（用于规范化 base 地址，避免重复拼接）
function stripSuffix(str, suffix) {
  if (!str) return str;
  const s = String(str);
  return suffix && s.endsWith(suffix) ? s.slice(0, -suffix.length) : s;
}

// 归一化为网关根地址（去掉可能多余的 /imapi 后缀，避免重复拼接）
const IM_BASE = stripSuffix(env.imBaseUrl, '/imapi'); // HTTP 网关根地址（下面拼接 /imapi）
const IM_WS = stripSuffix(env.imWsUrl, '/ws');         // WS 根地址（ws.js 再拼接 /ws?token=）
// 实际 HTTP 请求地址：根地址 + /imapi 网关前缀
// H5 开发态下 IM_BASE 为同源 origin，请求走同源 /imapi，由 dev server 代理转发到真实后端
const HTTP = IM_BASE + '/imapi';

const API = {
  USER_TOKEN: '/im/silent-login', // 商城接口（非 IM 服务器），经商城 base 拼接为 /im/silent-login
  USER_REFRESH_TOKEN: '/user/refresh-token',
  USER_INFO: '/user/info',
  USER_SEARCH: '/user/search',
  USER_ONLINE_STATUS: '/user/online-status',

  CONVERSATION_LIST: '/conversation/list',
  CONVERSATION_DELETE: '/conversation/delete', // POST body:{conversation_id} 用户级软删除（游标法）
  CONVERSATION_CLEAR: '/conversation/clear',   // POST body:{conversation_id} 清空会话消息（与删除共用 clear_seq 游标）

  MESSAGE_SEND: '/message/send',
  MESSAGE_GROUP_SEND: '/message/group-send',
  MESSAGE_LIST: '/message/list',
  MESSAGE_DETAIL: '/message/', // GET /message/{msg_id}：按 ID 查询单条消息（引用消息预览回填/跨会话引用解析）
  MESSAGE_RECALL: '/message/recall',
  MESSAGE_READ: '/message/read',
  MESSAGE_OFFLINE: '/message/offline',
  MESSAGE_FORWARD: '/message/forward',
  MESSAGE_EDIT: '/message/edit',

  FRIEND_REQUEST: '/friend/request',
  FRIEND_ACCEPT: '/friend/accept',
  FRIEND_REJECT: '/friend/reject',
  FRIEND_DELETE: '/friend',
  FRIEND_LIST: '/friend/list',
  FRIEND_PENDING: '/friend/pending',
  FRIEND_CHECK: '/friend/check',
  FRIEND_REMARK: '/friend/remark',

  BLACKLIST_ADD: '/blacklist/add',
  BLACKLIST_REMOVE: '/blacklist',
  BLACKLIST_LIST: '/blacklist/list',

  GROUP_CREATE: '/group/create',
  GROUP_INVITE: '/group/invite',
  GROUP_JOIN: '/group/join',
  GROUP_APPROVE: '/group/approve',
  GROUP_REMOVE_MEMBER: '/group/remove-member',
  GROUP_SET_ADMIN: '/group/set-admin',
  GROUP_TRANSFER: '/group/transfer',
  GROUP_DISMISS: '/group/dismiss',
  GROUP_MUTE_ALL: '/group/mute-all',
  GROUP_MUTE_MEMBER: '/group/mute-member',
  GROUP_INFO: '/group',
  GROUP_MEMBERS: '/group',
  GROUP_MY_LIST: '/group/my-list',
  GROUP_MEMBER_CARD: '/group/member-card', // POST 设置群名片 / GET 查询群名片（路径参数 group_id/user_id）

  // 音视频通话（网关暴露 /imapi/call/*，由网关注射到后端 /api/call/*，契约 §3）
  CALL_INVITE: '/call/invite',
  CALL_ACCEPT: '/call/accept',
  CALL_REJECT: '/call/reject',
  CALL_CANCEL: '/call/cancel',
  CALL_HANGUP: '/call/hangup',
  CALL_SWITCH_AUDIO: '/call/switch-audio',
  CALL_GROUP_INVITE: '/call/group-invite',
  CALL_JOIN: '/call/join',
  CALL_ACTIVE: '/call/active',
  CALL_ACTIVE_GROUPS: '/call/active-groups',
  CALL_USERSIG: '/call/usersig',
};

export {
  IM_BASE,
  IM_WS,
  // HTTP 即 IM 网关地址，已包含 /imapi 前缀
  HTTP,
  API,
};

export default {
  IM_BASE,
  IM_WS,
  HTTP,
  API,
};
