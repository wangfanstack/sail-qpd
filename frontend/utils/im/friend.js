// 好友 / 黑名单业务（好友关系链数据不落地本地缓存，统一以服务端为准）
import { API } from '../../api/im';
import { getRequest, postRequest, deleteRequest } from './net';

function toFriend(f) {
  const userId = f.user_id || '';
  const friendId = f.friend_id || userId;
  return {
    friend_id: friendId,
    user_id: f.user_id || f.friend_id || '',
    nickname: f.nickname || '',
    avatar: f.avatar_url || f.avatar || '',
    online_status: f.online_status || 0,
    remark: f.remark || '',
    signature: f.signature || '',
    // 文档黑名单字段为 is_black
    is_blocked: f.is_black ? 1 : 0,
    ext: f,
  };
}

async function searchUser(keyword) {
  return (await getRequest(API.USER_SEARCH, { keyword })) || [];
}
async function fetchFriends() {
  const list = await getRequest(API.FRIEND_LIST) || [];
  return list.map(toFriend).filter((f) => f && f.friend_id);
}
async function fetchPending() {
  return (await getRequest(API.FRIEND_PENDING)) || [];
}
async function sendRequest(targetUserId, reason) {
  return await postRequest(API.FRIEND_REQUEST, { to_user_id: targetUserId, message: reason || '' });
}
async function accept(requestId) {
  return await postRequest(API.FRIEND_ACCEPT, { request_id: requestId });
}
async function reject(requestId) {
  return await postRequest(API.FRIEND_REJECT, { request_id: requestId });
}
async function deleteFriend(friendId) {
  await deleteRequest(API.FRIEND_DELETE + '/' + friendId);
}
// 设置好友备注名（空字符串表示清除备注，回退显示原昵称）。
// 服务端限制最长 128 字符，这里同步截断，避免超长直接被判参数校验失败。
async function setRemark(friendId, remark) {
  const text = (remark == null ? '' : String(remark)).trim().slice(0, 128);
  await postRequest(API.FRIEND_REMARK, { friend_id: friendId, remark: text });
  return text;
}
async function block(friendId) {
  return await postRequest(API.BLACKLIST_ADD, { blocked_user_id: friendId });
}
async function unblock(blockedUserId) {
  return await deleteRequest(API.BLACKLIST_REMOVE + '/' + blockedUserId);
}
async function fetchBlacklist() {
  return (await getRequest(API.BLACKLIST_LIST)) || [];
}
// 校验与指定用户的关系状态（文档 /api/friend/check/{user_id}，供好友详情页展示黑名单状态）
// data 返回：is_friend（是否为好友）、is_blocked（我是否拉黑对方）、is_blocked_by（对方是否拉黑我）
async function checkFriend(userId) {
  const data = (await getRequest(API.FRIEND_CHECK + '/' + userId)) || {};
  return {
    is_friend: !!data.is_friend,
    is_blocked: !!data.is_blocked,
    is_blocked_by: !!data.is_blocked_by,
    friend: data.friend || null,
  };
}

export {
  toFriend,
  searchUser,
  fetchFriends,
  fetchPending,
  sendRequest,
  accept,
  reject,
  deleteFriend,
  setRemark,
  block,
  unblock,
  fetchBlacklist,
  checkFriend
};

export default {
  toFriend,
  searchUser,
  fetchFriends,
  fetchPending,
  sendRequest,
  accept,
  reject,
  deleteFriend,
  setRemark,
  block,
  unblock,
  fetchBlacklist,
  checkFriend
};