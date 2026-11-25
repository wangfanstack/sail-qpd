// 会话业务：列表拉取、删除（均以服务端为唯一真相源，不落本地）
import { API } from '../../api/im';
import { getRequest, postRequest } from './net';
import * as preview from './preview';
import { CONV_TYPE } from './constant';
import { stripUidPrefix } from './message';

// 会话列表只展示最后一条消息的摘要：文字显示内容，其余类型显示对应类型文字。
// 文案生成统一委托 preview.previewOfMsg，避免与 store/db 维护多份重复逻辑。
// resolve 可选：传入时把 @user_id 映射为 @昵称（与实时消息预览一致）。
function convPreview(content, type, resolve) {
  if (content === undefined || content === null || content === '') return '';
  return preview.previewOfMsg({ msg_type: type, content_json: content, status: 0 }, resolve);
}

// 群聊会话列表的「最后一条消息」预览：对齐通知栏「发言人: 内容」的显示方式。
// 服务端已下发 last_msg_sender（最后一条消息发言者用户 ID，群聊可区分成员、单聊为对方 ID、
// 系统行为如撤回/通话系统消息 msg_type=6 时为空串 ""）。此处做归一化后按「好友备注 > 昵称 > 归一化 ID」展示。
// resolve 可选：传入时把 user_id 解析为展示名（好友备注优先 + 群成员昵称），解析不到回退归一化 ID。
function convPreviewWithSender(content, type, senderId, resolve) {
  const base = convPreview(content, type, resolve);
  if (!base) return '';
  const sender = stripUidPrefix(senderId);
  if (!sender) return base;
  // 群通话发起提示（「张三 发起了群语音通话」）服务端文案已含发言人，不再重复拼接
  if (String(content || '').indexOf('发起了群') > -1) return base;
  // 归一化后解析展示名：好友备注优先 + 群成员昵称；解析不到回退归一化后的用户 ID
  const name = (typeof resolve === 'function' && resolve(senderId)) || sender;
  return name + ': ' + base;
}

// 服务端会话 -> 本地会话（字段对齐文档 Conversation schema：conversation_id/type/last_msg_content/last_msg_time/last_msg_type/last_msg_sender/last_read_seq/unread_count/target_name/target_avatar）
// resolve 可选：传入时把最后一条消息的 @user_id 渲染为 @昵称 / @all 渲染为 @所有人（与聊天详情一致），
// 并解析 last_msg_sender 为用户展示名（备注优先 + 昵称）。
function toConv(c, resolve) {
  // 群会话服务端不单独返回 target_id/group_id，需从 conversation_id（形如 group_xxx）解析真实群 id
  let rawTargetId = c.target_id || c.group_id || '';
  if (!rawTargetId && c.conversation_id && String(c.conversation_id).indexOf('group_') === 0) {
    rawTargetId = String(c.conversation_id).slice('group_'.length);
  }
  const isGroup = c.type === 2;
  return {
    conv_id: c.conversation_id || c.conv_id || '',
    conv_type: c.type === 2 ? CONV_TYPE.GROUP : CONV_TYPE.C2C,
    target_id: rawTargetId || '',
    title: c.target_name || '',
    avatar: c.target_avatar || '',
    // 群聊会话列表对齐通知栏「发言人: 内容」：last_msg_sender 归一化后解析展示名（备注>昵称>ID）；
    // 单聊保持纯内容（微信式）。通话发起提示（msg_type=6「张三 发起了群语音通话」）文案自带发言人，不重复拼。
    last_msg_preview: isGroup
      ? convPreviewWithSender(c.last_msg_content, c.last_msg_type, c.last_msg_sender, resolve)
      : convPreview(c.last_msg_content, c.last_msg_type, resolve),
    // 预览重算所需的原始字段（群聊）：首次生成 preview 时若群成员未缓存（会话列表冷启动），
    // 发言人会退化成裸 user_id；保留原始 sender/内容，供群成员预取完成后 refreshConvPreviews 重算。
    last_msg_sender_raw: isGroup ? (c.last_msg_sender || '') : '',
    last_msg_content_raw: c.last_msg_content || '',
    last_msg_type: c.last_msg_type || 0,
    last_msg_time: c.last_msg_time || 0,
    unread_count: c.unread_count || 0,
    draft: '',
    is_top: c.is_top ? 1 : 0,
    is_mute: 0,
    last_read_seq: c.last_read_seq || 0,
    // 前端维护的 @我 提醒标记：收到 @我 的消息置 1，列表常显，用户查看/定位后清零（见 store SET_CONV_AT_ME）
    at_me: 0,
    // 已读 @我 截止 seq：用户看过/定位到的最大 @我 消息 seq，用于悬浮条与列表只统计「未读 @我」（微信式看过即清）
    at_me_read_seq: 0,
    ext: c,
  };
}

// 拉取服务端会话列表（GET /conversation/list，按文档返回 Conversation 数组）
// makeResolver(convId) 可选：按会话 id 提供 @user_id -> 昵称 的解析器（好友 + 该群成员）。
async function fetchConversationList(makeResolver) {
  const data = (await getRequest(API.CONVERSATION_LIST)) || [];
  const list = Array.isArray(data) ? data : (data.list || []);
  return list.map((c) => toConv(c, makeResolver ? makeResolver(c.conversation_id) : undefined));
}

// 删除会话（用户级软删除）：POST /conversation/delete，body 传 conversation_id。
// 服务端将当前用户 clear_seq 置为当前 conv_seq，仅对本人隐藏会话及历史；有新消息后自动重现（微信行为）。
async function deleteConversation(convId) {
  await postRequest(API.CONVERSATION_DELETE, { conversation_id: convId });
}

// 清空会话消息（用户级软删除）：POST /conversation/clear。
// 单聊传 friend_id（好友 ID，后端自动推导会话并清空）；群聊传 conversation_id。二者至少其一，按文档二选一。
// 与删除共用 clear_seq 游标，仅对本人隐藏 conv_seq <= clear_seq 的消息；会话本身保留。
async function clearConversation({ convId, friendId } = {}) {
  const body = {};
  if (friendId) body.friend_id = friendId;
  if (convId) body.conversation_id = convId;
  await postRequest(API.CONVERSATION_CLEAR, body);
}

export {
  toConv,
  convPreviewWithSender,
  fetchConversationList,
  deleteConversation,
  clearConversation
};

export default {
  toConv,
  convPreviewWithSender,
  fetchConversationList,
  deleteConversation,
  clearConversation
};