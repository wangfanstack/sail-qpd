// 用户中心业务：个人资料、资料修改、在线状态（对齐文档 /api/user/* 接口）
import { API } from '../../api/im';
import { getRequest, postRequest, putRequest } from './net';
import { formatAvatar } from './format';

// 服务端当前用户 -> 本地结构（对齐文档 /api/user/info 响应）
function toMe(u) {
  return {
    user_id: u.user_id || u.id || '',
    nickname: u.nickname || '',
    avatar: formatAvatar(u.avatar_url || u.avatar),
    phone: u.phone || '',
    signature: u.signature || '',
    gender: u.gender != null ? u.gender : 0,
    ext: u,
  };
}

// 进程内缓存：避免每次进聊天页都打一次 /api/user/info。
// 首屏只需 user_id（已在 storage 持久化）+ 头像/昵称用于展示；
// 加了缓存后，非首次进入直接命中，不再阻塞聊天页首屏。
let _meCache = null;

// 当前登录用户资料（文档 GET /api/user/info）
// 优化：内存命中或 storage 缓存命中时跳过网络（首屏不再被 fetchMe 阻塞）；
// 仅首次/强制刷新才真正请求。头像、昵称一并落 storage，供离线/秒开展示。
async function fetchMe({ force = false } = {}) {
  if (!force) {
    if (_meCache && _meCache.user_id) return _meCache;
    // storage 兜底：进程冷启但上次已登录过
    const uid = uni.getStorageSync('im_user_id');
    const avatar = uni.getStorageSync('im_user_avatar');
    const nickname = uni.getStorageSync('im_user_nickname');
    if (uid) {
      _meCache = { user_id: uid, avatar: avatar || '', nickname: nickname || '' };
      return _meCache;
    }
  }
  const data = (await getRequest(API.USER_INFO)) || {};
  const me = toMe(data);
  // IM user_id 独立持久化，与商城 vuex_uid 彻底解耦：
  // - vuex_uid 仅供商城接口使用（login.vue 写入 info.id）
  // - im_user_id 仅供 IM 链路使用（isSelfMsg / myId / ws.hasLogin 等）
  if (me.user_id) {
    uni.setStorageSync('im_user_id', me.user_id);
    // 头像/昵称一并持久化，使下次进聊天页本地即可拿到，无需网络
    if (me.avatar) uni.setStorageSync('im_user_avatar', me.avatar);
    if (me.nickname) uni.setStorageSync('im_user_nickname', me.nickname);
  }
  _meCache = me;
  return me;
}
// 资料变更（改头像/昵称）后失效进程内缓存，下次 fetchMe(force) 重新拉
function invalidateMeCache() {
  _meCache = null;
}

// 修改昵称/头像等（文档 PUT /api/user/update {nickname, avatar_url, signature}）
async function updateMe(profile) {
  const payload = {
    nickname: profile.nickname || '',
    avatar_url: profile.avatar || '',
    signature: profile.signature || '',
  };
  const data = (await putRequest(API.USER_UPDATE, payload)) || {};
  const me = toMe(data.user || data);
  // 修改成功后直接刷新进程内缓存与 storage，避免下次进聊天页拉到旧数据
  if (me.user_id) {
    _meCache = me;
    uni.setStorageSync('im_user_id', me.user_id);
    if (me.avatar) uni.setStorageSync('im_user_avatar', me.avatar);
    if (me.nickname) uni.setStorageSync('im_user_nickname', me.nickname);
  }
  return me;
}

// 批量在线状态（文档 POST /api/user/online-status {user_ids:[...]} -> [{user_id,is_online,last_active}]）
async function fetchOnlineStatus(userIds) {
  const ids = Array.isArray(userIds) ? userIds : [userIds];
  const data = (await postRequest(API.USER_ONLINE_STATUS, { user_ids: ids })) || [];
  const list = Array.isArray(data) ? data : (data.list || []);
  const map = {};
  list.forEach((it) => { map[it.user_id] = it; });
  return map;
}

export {
  toMe,
  fetchMe,
  invalidateMeCache,
  updateMe,
  fetchOnlineStatus
};

export default {
  toMe,
  fetchMe,
  invalidateMeCache,
  updateMe,
  fetchOnlineStatus
};