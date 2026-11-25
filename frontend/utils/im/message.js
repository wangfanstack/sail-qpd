// 消息业务：发送 / 历史分页 / 离线拉取 / 撤回 / 已读上报 / 规范化
import { API } from '../../api/im';
import { getRequest, postRequest } from './net';
import { CONV_TYPE, MSG_TYPE, MSG_STATUS } from './constant';

// 服务端约定（见《前端对接消息发送模块说明报告》第 4.1/4.2 节）：
// content 始终是 string。文字(1)=纯文本；表情(2)/图片(3)/语音(4)/文件(5)/系统(6)=JSON 字符串。
// 发送时：文本取正文，其它类型把对象序列化为 JSON 字符串（不是嵌套对象）。
function buildWireContent(msgType, content) {
  if (typeof content === 'string') return content;
  if (msgType === MSG_TYPE.TEXT) {
    return content && content.text != null ? String(content.text) : '';
  }
  // 表情/图片/语音/文件/系统：对象 -> JSON 字符串
  return JSON.stringify(content);
}

// 接收时：把服务端返回的 content（始终为 string）按 msg_type 还原为渲染结构。
// 文字(1) -> { text }；其余类型 -> JSON.parse(...) 得到 { url/duration/... } 等对象。
// 兼容历史数据（content 可能是被 JSON 序列化的对象字符串或已是对象）。
function normalizeContent(msgType, raw) {
  const isText = msgType === MSG_TYPE.TEXT;
  if (raw == null) return isText ? { text: '' } : {};
  if (typeof raw !== 'string') return raw; // 历史对象格式，直接复用
  if (isText) {
    // 服务端 TEXT content 即纯文本；兼容旧数据 {"text":"..."} 形式
    const parsed = safeParse(raw);
    if (parsed && typeof parsed === 'object' && parsed.text != null) return parsed;
    return { text: raw };
  }
  // 表情/图片/语音/文件/系统：content 是 JSON 字符串，解析为对象
  const parsed = safeParse(raw);
  if (parsed && typeof parsed === 'object' && parsed !== null) return parsed;
  return { text: raw };
}

// 生成幂等 client_msg_id
function genClientMsgId() {
  const rand = Math.random().toString(16).slice(2, 10);
  return 'c_' + Date.now().toString(36) + '_' + rand;
}

// 当前登录用户的 IM user_id（与 store/im.js 保持一致）。
// im_user_id 由 fetchMe(/api/user/info) 写入，与商城 vuex_uid 解耦：
// - vuex_uid 仅供商城接口使用（login.vue 写入 info.id）
// - im_user_id 仅供 IM 链路使用（isSelfMsg / myId / ws.hasLogin 等）
// 服务端下发的 from_user_id 是“裸 id、字符串”（如 "138"），不带 user_ 前缀；
// 比较时仍需做类型归一（String()），否则 "138" !== 138 恒成立，
// 会导致“自己发出的消息”被误判为对方消息而错误累加未读。
function myId() {
  return uni.getStorageSync('im_user_id');
}

function stripUidPrefix(id) {
  return String(id == null ? '' : id).replace(/^user_/, '');
}

// 判断 from_user_id 是否为当前登录用户（兼容裸 id 与 user_ 前缀两种格式）
// me 为可选参数：传入时用 me（响应式来源，如 chat.vue 的 this.myUid），不传则回退读 storage（im_user_id）。
// 让 chat.vue 的 messages computed 能用响应式 myUid 判断 is_self，避免 storage 非响应式 + memo 缓存锁死。
function isSelfMsg(fromUserId, me) {
  const meId = me != null ? me : myId();
  if (!meId) return false;
  return stripUidPrefix(fromUserId) === stripUidPrefix(meId);
}

// 单聊会话 id 形如 single_{uidA}_{uidB}，to_user_id 应取对端 uid（非自己），
// 而非会话 id 本身。好友页直接进入时 convId 即是对端 id（无 single_ 前缀），原样返回。
function peerIdOf(convId) {
  const me = stripUidPrefix(myId());
  if (typeof convId === 'string' && convId.indexOf('single_') === 0) {
    const ids = convId.slice('single_'.length).split('_');
    const others = ids.filter((id) => stripUidPrefix(id) !== me);
    return others.length ? others[0] : (ids[ids.length - 1] || convId);
  }
  return convId;
}

// 已知消息类型集合（对齐 constant.js 的 MSG_TYPE：1-10）
const KNOWN_MSG_TYPES = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10];

// 字符串归一化：服务端某些异常推送会把字段值下发为字符串 'undefined'/'null'（而非 undefined 值），
// 这些值是 truthy，|| 与 ?? 都不会过滤，必须显式判断。
// 在 toMsg 源头统一清洗 from_user_id 与 from_nickname，使所有下游（chat.vue / msg-bubble.vue quote / store onRecall 等）
// 拿到的都是干净数据，避免出现 "undefined：" 引用块 / "undefined 撤回了一条消息" 等问题。
// 关键：msg-bubble 的 quote computed 直接读 store（未经 chat.vue 过滤），只有 toMsg 源头清洗才能根治。
function cleanStr(v) {
  if (v == null) return '';
  const s = String(v).trim();
  if (!s || s === 'undefined' || s === 'null') return '';
  return s;
}

// msg_type 归一化：仅已知 1-10 类型才透传，其余（NaN/0/负数/>10 的未知类型/字符串 'undefined'）
// 一律按文本兜底。用户确认实际数据只有 1/3/4/5/7，此处为防御性兜底，无副作用。
function normalizeMsgType(v) {
  const t = Number(v);
  return KNOWN_MSG_TYPES.indexOf(t) !== -1 ? t : MSG_TYPE.TEXT;
}

// 将服务端帧/离线记录规范化为本地消息结构（字段对齐接口文档 Message schema / baseFrame）
// 兼容两种传入：完整帧(raw.data 存在) 或 数据对象；msg_id/seq/time 在帧顶层(data 外)，content 在 data 内
// 解析 @ 群成员列表（严格按协议）：群聊 message 帧 data 直接携带 mentioned_user_ids 与 is_at_all，
// 服务端已从 content 解析并过滤（普通成员的 @all 会降级为 is_at_all=false）。客户端仅比对这两个字段，
// 不自行解析 content。@all 以 'all' 占位（与 atMe / at_me 逻辑一致）。
function resolveAtUsers(d) {
  const list = [];
  if (Array.isArray(d.mentioned_user_ids)) list.push(...d.mentioned_user_ids);
  if (d.is_at_all) list.push('all');
  return Array.from(new Set(list.filter(Boolean)));
}

// 从 conv_id / group_id 中提取「真实群 id」（grp_xxx 或裸 id）。
// 服务端群会话 conversation_id 形如 group_grp_xxx（也可能 grp_xxx / conv_xxx 直出），
// 统一剥离 group_ 前缀，使下游（昵称解析/标题/头像/原生缓存查询）都基于同一把钥匙匹配，
// 根治「打开过群聊天但发言人/头像仍不显示、标题显示成 groupXXX」的 id 形态不统一问题。
function normalizeGroupId(v) {
  const s = String(v == null ? '' : v).trim();
  if (!s) return '';
  if (s.indexOf('group_') === 0) return s.slice('group_'.length);
  if (s.indexOf('grp_') === 0) return s;
  if (s.indexOf('conv_') === 0) return s.slice('conv_'.length);
  return s;
}

// 判断是否为群会话：group_id 字段存在，或 conv_id 以 group_/g_ 前缀（对齐服务端形态）。
// 历史 bug：只判 startsWith('g_')，而实际群会话 conversation_id 形如 group_grp_xxx（gr 开头），
// 导致群聊被误判为单聊 → 发言人/群名/群头像全部走错分支。
function isGroupConv(convId, groupId) {
  if (groupId) return true;
  const c = String(convId || '');
  return c.indexOf('group_') === 0 || c.indexOf('g_') === 0;
}

function toMsg(raw) {
  const d = (raw && raw.data) ? raw.data : (raw || {});
  // msg_type 归一化：服务端可能下发字符串（如 "3"），直接透传给 msg-bubble 的严格 === 比较会全部失配、
  // 被误判为“未支持的消息”。normalizeMsgType 统一转 Number 并对未知类型按 TEXT 兜底
  // （用户确认实际数据只有 1/3/4/5/7，此处为防御性兜底，无副作用）。
  const type = normalizeMsgType(d.msg_type != null ? d.msg_type : (raw.msg_type != null ? raw.msg_type : MSG_TYPE.TEXT));
  // content 提取必须回退到帧顶层 raw.content / raw.content_json：
  // 服务端 PUSH/ACK 帧会把部分字段同时放在 data 内层和帧顶层（见 ACK 帧 msg_id/seq/time 同时出现在两层）。
  // 若 PUSH 帧的 content 在顶层而非 data 内层，仅查 d.content 会读到 undefined，
  // 导致"接收到的WS没有content"、消息内容为空。其他字段（from_user_id/conv_id/msg_type 等）都有 raw 回退，content 也必须一致。
  const content = d.content != null ? d.content : (raw.content != null ? raw.content : (d.content_json != null ? d.content_json : raw.content_json));
  // cleanStr 在源头清洗：服务端某些异常推送会把字段值下发为字符串 'undefined'/'null'（而非 undefined 值），
  // 这些值是 truthy，|| 与 ?? 都不会过滤，必须显式判断。
  // 在 toMsg 源头统一清洗，使所有下游（chat.vue / msg-bubble.vue quote / store onRecall 等）拿到的都是干净数据，
  // 避免 “undefined：” 引用块 / “undefined 撤回了一条消息” / 显示裸 id 等问题。
  const fromUserId = cleanStr(d.from_user_id) || cleanStr(raw.from_user_id) || '';
  return {
    // 注意：client_msg_id 是「客户端幂等键」，仅 WebSocket 推送帧携带，HTTP 历史响应不含该字段（见文档）。
    // 历史消息无 client_msg_id 时用 msg_id 兜底（而非随机生成）：
    // - dedupeMessages 优先按 msg_id 去重（store/im.js:124 `if (mid && idxByKey.has('m:' + mid))`），
    //   client_msg_id 是否等于 msg_id 不影响去重正确性（原注释担心"漏去重"是错误的，已验证）。
    // - 关键：用 msg_id 兜底使 client_msg_id 稳定，避免 loadMore 时重新 toMsg 生成不同随机值，
    //   导致 :key="m.client_msg_id" 不稳定、APP 端原生组件复用错位（显示 undefined / 不支持的消息类型）。
    //   原 genClientMsgId() 每次生成不同随机值，loadMore 后 older 副本的 client_msg_id 与 list 不同，
    //   mergeMsgKeep 的 realCid 选中新随机值覆盖旧值，:key 变化触发 DOM 销毁重建，
    //   APP 原生组件池复用过程中 props 错位 → 某条文本消息显示出 undefined/不支持的消息类型。
    // - 用 msg_id 兜底后，loadMore 时 older 与 list 的 client_msg_id 一致（都是 msg_id），
    //   或 list 已被 realCid 覆盖为真实值（不变），loadMore 后 :key 稳定。
    // - 仅当 msg_id 也缺失时（本地乐观发送 / 本地提示，发送成功前无 msg_id）才用 genClientMsgId 随机生成。
    client_msg_id: d.client_msg_id || raw.client_msg_id || d.msg_id || raw.msg_id || genClientMsgId(),
    msg_id: d.msg_id || raw.msg_id || '',
    conv_id: d.conversation_id || d.conv_id || raw.conversation_id || raw.conv_id || '',
    // 群 id 归一化：消息帧可能带 group_id（grp_xxx），也可能只有 conversation_id（group_grp_xxx）。
    // 统一归一为真实群 id，供昵称解析/标题/头像/原生缓存查询同源匹配（根治 id 形态不统一）。
    group_id: normalizeGroupId(d.group_id || raw.group_id || d.conversation_id || d.conv_id || raw.conversation_id || raw.conv_id || ''),
    conv_type: isGroupConv(d.conversation_id || d.conv_id || raw.conversation_id || raw.conv_id, d.group_id || raw.group_id) ? CONV_TYPE.GROUP : CONV_TYPE.C2C,
    from_user_id: fromUserId,
    // 必须映射 from_nickname：否则群聊气泡只能回退展示原始 from_user_id（甚至 undefined）
    // cleanStr 清洗 'undefined'/'null' 字符串（服务端异常推送可能下发）
    // 注意：消息接口实际不下发昵称（用户确认），此处恒为 ''，真正补全由 chat.vue 从群成员/好友列表转换
    from_nickname: cleanStr(d.from_nickname) || cleanStr(raw.from_nickname) || '',
    // 数值归一：避免字符串类型被严格比较误判为“不支持”
    msg_type: type,
    content_json: normalizeContent(type, content),
    // 是否自己发送：决定气泡左右对齐（之前缺失，导致所有消息都显示为对方消息）
    is_self: isSelfMsg(fromUserId) ? 1 : 0,
    // 服务端已撤回的消息（is_recalled）渲染为撤回态（与微信一致展示提示条），
    // 而非成功态；msg-bubble 依据 status===RECALLED 渲染居中灰色提示条。
    status: (d.is_recalled || raw.is_recalled) ? MSG_STATUS.RECALLED : MSG_STATUS.SUCCESS,
    seq: Number(d.conv_seq || d.seq || raw.seq || raw.conv_seq || 0),
    create_time: Number(d.send_time || d.time || raw.time || d.create_time || Date.now()),
    is_read: 0,
    // 引用：服务端以独立字段 ref_msg_id 下发（引用摘要不随推送下发，见接口文档），
    // 接收方据此从本会话缓存找回原消息以渲染引用预览
    ref_msg_id: d.ref_msg_id || raw.ref_msg_id || '',
    // @ 群成员：按协议从 message 帧 data 的 mentioned_user_ids / is_at_all 解析（见 resolveAtUsers）
    at_users: resolveAtUsers(d),
  };
}

function safeParse(str) {
  try { return JSON.parse(str); } catch (e) { return { text: str }; }
}

// 发送消息（HTTP）：按会话类型选端点，字段对齐文档
// 单聊 /api/message/send: { to_user_id, msg_type, content, client_msg_id, extra }
// 群聊 /api/message/group-send: { group_id, msg_type, content, client_msg_id, extra }
// sendId：群聊时传入真实群 id（grp_xxx），避免把服务端会话 id（conv_xxx）当作群 id 发送
async function pushToServer(convId, sendId, convType, msgType, content, clientMsgId, refMsgId, extra) {
  const isGroup = convType === CONV_TYPE.GROUP;
  const endpoint = isGroup ? API.MESSAGE_GROUP_SEND : API.MESSAGE_SEND;
  const targetKey = isGroup ? 'group_id' : 'to_user_id';
  const targetVal = isGroup ? (sendId || convId) : peerIdOf(convId);
  const payload = {
    [targetKey]: targetVal,
    msg_type: msgType,
    content: buildWireContent(msgType, content),
    client_msg_id: clientMsgId,
    ref_msg_id: refMsgId || undefined,
    // @ 群成员：随独立 extra 扩展字段下发（见接口文档群消息发送示例 extra={"at_users":[...]}）
    extra: extra || undefined,
  };
  const data = await postRequest(endpoint, payload);
  return data || {};
}

// 历史消息分页（文档 /api/message/list/{conversation_id} 使用 page/size 页码式）。
// 仅负责从服务端拉取并归一化，不在此写入本地库；是否落库/是否跳过已删除由调用方决定。
async function fetchHistory(convId, page, size) {
  const params = { page: page || 1, size: size || 20 };
  const pageObj = (await getRequest(API.MESSAGE_LIST + '/' + convId, params)) || {};
  // 响应体 data 结构: { items: [...], total, page, size }
  const list = Array.isArray(pageObj) ? pageObj : (pageObj.items || pageObj.list || []);
  const arr = list.map(toMsg).filter(Boolean);
  arr.sort((a, b) => (a.create_time || 0) - (b.create_time || 0) || (a.seq || 0) - (b.seq || 0));
  return arr;
}

// 按 ID 查询单条消息（文档 GET /message/{msg_id}，引用消息预览回填/跨会话引用解析）。
// 校验当前用户可见性：单聊需为收发方之一，群聊需为活跃成员。返回 toMsg 归一化后的消息或 null。
async function fetchMessage(msgId) {
  if (!msgId) return null;
  try {
    const data = (await getRequest(API.MESSAGE_DETAIL + encodeURIComponent(msgId))) || {};
    const raw = (data && data.message) ? data.message : data;
    if (!raw || !raw.msg_id) return null;
    return toMsg(raw);
  } catch (e) {
    console.error('[im] fetchMessage 失败, msg_id=', msgId, (e && e.message) || e);
    return null;
  }
}

// 撤回（文档：msg_id 必填）
async function recall(msgId, convId) {
  return await postRequest(API.MESSAGE_RECALL, { msg_id: msgId });
}

// 已读游标上报（文档：conversation_id + last_read_seq 必填）
async function markRead(convId, lastReadSeq) {
  return await postRequest(API.MESSAGE_READ, { conversation_id: convId, last_read_seq: lastReadSeq || 0 });
}

// 转发（文档 /api/message/forward：{msg_id, to_user_id|group_id, client_msg_id}）
// sendId：群聊传真实群 id（grp_xxx，默认 convId），单聊传对端 id（默认 peerIdOf(convId)）
// 返回 {msg_id, client_msg_id, conversation_id, seq}（conversation_id 为服务端权威会话 id，可能与本地临时 key 不同）
async function forward(msgId, convType, sendId, convId, clientMsgId) {
  const isGroup = convType === CONV_TYPE.GROUP;
  const targetKey = isGroup ? 'group_id' : 'to_user_id';
  const targetVal = isGroup ? (sendId || convId) : (sendId || peerIdOf(convId));
  const payload = { msg_id: msgId, [targetKey]: targetVal, client_msg_id: clientMsgId };
  return (await postRequest(API.MESSAGE_FORWARD, payload)) || {};
}

// 编辑（文档 /api/message/edit：{msg_id, new_content}）
// 返回 {msg_id, client_msg_id, content, edit_time}，content 为服务端落库后的最终文本
async function editMessage(msgId, newContent) {
  return (await postRequest(API.MESSAGE_EDIT, { msg_id: msgId, new_content: newContent })) || {};
}

export {
  genClientMsgId,
  toMsg,
  pushToServer,
  fetchHistory,
  fetchMessage,
  recall,
  markRead,
  forward,
  editMessage,
  peerIdOf,
  buildWireContent,
  isSelfMsg,
  stripUidPrefix,
  myId,
  cleanStr,
  normalizeMsgType,
  normalizeGroupId,
  isGroupConv
};

export default {
  genClientMsgId,
  toMsg,
  pushToServer,
  fetchHistory,
  fetchMessage,
  recall,
  markRead,
  forward,
  editMessage,
  peerIdOf,
  buildWireContent,
  isSelfMsg,
  stripUidPrefix,
  myId,
  cleanStr,
  normalizeMsgType,
  normalizeGroupId,
  isGroupConv
};