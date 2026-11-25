// 群组业务：详情、成员、创建、邀请、申请加入、审批、移除、设管理员、转让、解散、禁言
// 群关系数据不落地本地缓存，统一以服务端为准
import { API } from '../../api/im';
import { getRequest, postRequest, putRequest } from './net';
import { formatAvatar } from './format';

// 服务端群组 -> 本地群组（对齐文档 Group schema，字段名对应本地 im_groups 表：owner_user_id/my_role/mute_all/notice）
function toGroup(g) {
  return {
    conv_id: g.group_id || '',
    group_id: g.group_id || '',
    name: g.name || '',
    avatar: formatAvatar(g.avatar_url),
    owner_user_id: g.owner_id || '',
    my_role: g.my_role || 0,
    member_count: g.member_count || 0,
    join_mode: g.join_mode || 0,
    mute_all: g.is_muted_all ? 1 : 0,
    notice: g.announcement || '',
    ext: g,
  };
}

// 服务端群成员 -> 本地成员（对齐文档 GroupMember schema：role/is_muted/joined_at）
function toMember(m) {
  return {
    user_id: m.user_id || '',
    nickname: m.nickname || '',
    avatar: formatAvatar(m.avatar_url),
    role: (m.role != null ? m.role : 0),
    join_time: m.joined_at || m.join_time || 0,
    mute: m.is_muted ? 1 : 0,
    ext: m,
  };
}

async function fetchGroupInfo(groupId) {
  const data = (await getRequest(API.GROUP_INFO + '/' + groupId)) || {};
  const g = data.group || data;
  return toGroup(g);
}
async function fetchGroupMembers(groupId) {
  const list = (await getRequest(API.GROUP_MEMBERS + '/' + groupId + '/members')) || [];
  return list.map(toMember);
}
async function fetchMyGroups() {
  const list = (await getRequest(API.GROUP_MY_LIST)) || [];
  return list.map(toGroup);
}
// 建群：文档 create 仅需 {name, avatar_url, max_members}；成员通过 invite 逐一邀请
async function createGroup(name, memberIds, avatar) {
  const ids = Array.isArray(memberIds) ? memberIds : (memberIds ? [memberIds] : []);
  const data = await postRequest(API.GROUP_CREATE, {
    name,
    avatar_url: avatar || '',
    max_members: 500,
    member_ids: ids,
  });
  return data;
}
// 邀请：文档 {group_id, user_id}（单用户），多个则逐一调用
async function invite(groupId, userIds) {
  const ids = Array.isArray(userIds) ? userIds : [userIds];
  for (const uid of ids) {
    await postRequest(API.GROUP_INVITE, { group_id: groupId, user_id: uid });
  }
}
// 申请/加入群：返回 JoinGroupResult { joined, need_approval, request_status, member_count }
// joined=true 直接入群；need_approval=true（request_status=pending）需审批；50016 已有待审批申请
async function join(groupId, message) {
  return await postRequest(API.GROUP_JOIN, { group_id: groupId, message: message || '' });
}
// 审批：文档 {request_id, approved}（无 group_id）
async function approve(applicationId, approved) {
  return await postRequest(API.GROUP_APPROVE, { request_id: applicationId, approved: !!approved });
}
// 移除成员：{group_id, user_id}
async function removeMember(groupId, userId) {
  return await postRequest(API.GROUP_REMOVE_MEMBER, { group_id: groupId, user_id: userId });
}
// 设置/取消管理员：{group_id, user_id, set_admin}
async function setAdmin(groupId, userId, val) {
  return await postRequest(API.GROUP_SET_ADMIN, { group_id: groupId, user_id: userId, set_admin: !!val });
}
// 转让群主：{group_id, new_owner_id}
async function transfer(groupId, newOwnerId) {
  return await postRequest(API.GROUP_TRANSFER, { group_id: groupId, new_owner_id: newOwnerId });
}
async function dismiss(groupId) {
  return await postRequest(API.GROUP_DISMISS, { group_id: groupId });
}
// 全员禁言：{group_id, muted_all}
async function muteAll(groupId, mute) {
  return await postRequest(API.GROUP_MUTE_ALL, { group_id: groupId, muted_all: !!mute });
}
// 禁言单个成员：{group_id, user_id, duration_seconds}
async function muteMember(groupId, userId, seconds) {
  return await postRequest(API.GROUP_MUTE_MEMBER, { group_id: groupId, user_id: userId, duration_seconds: seconds || 0 });
}
// 退群：文档 POST /api/group/{group_id}/leave（路径参数风格，无 body）
async function leave(groupId) {
  return await postRequest(API.GROUP_INFO + '/' + groupId + '/leave');
}
// 更新群资料：文档 PUT /api/group/{group_id}，body {name?, avatar_url?, announcement?}（群主/管理员）
async function updateGroup(groupId, fields) {
  const body = {};
  if (fields && fields.name != null) body.name = fields.name;
  if (fields && fields.avatar != null) body.avatar_url = fields.avatar;
  if (fields && fields.avatar_url != null) body.avatar_url = fields.avatar_url;
  if (fields && fields.notice != null) body.announcement = fields.notice;
  if (fields && fields.announcement != null) body.announcement = fields.announcement;
  return await putRequest(API.GROUP_INFO + '/' + groupId, body);
}
// 更新群公告：文档 POST /api/group/{group_id}/announcement，body {content}
async function updateAnnouncement(groupId, content) {
  return await postRequest(API.GROUP_INFO + '/' + groupId + '/announcement', { content: content || '' });
}
// 更新群设置：文档 POST /api/group/{group_id}/settings，body {join_mode?, muted_all?}
async function updateSettings(groupId, settings) {
  const body = {};
  if (settings && settings.join_mode != null) body.join_mode = settings.join_mode;
  if (settings && settings.muted_all != null) body.muted_all = !!settings.muted_all;
  return await postRequest(API.GROUP_INFO + '/' + groupId + '/settings', body);
}

// 查询群名片（当前用户在指定群的群昵称）：GET /api/group/member-card/{group_id}/{user_id}
// 注意：群昵称字段为 group_nickname（非 nickname）；未设置时为空串，由调用方回退个人昵称/「未设置」。
async function fetchMemberCard(groupId, userId) {
  const data =
    (await getRequest(API.GROUP_MEMBER_CARD + '/' + groupId + '/' + userId)) || {};
  const m = data.member || data;
  return (m && m.group_nickname) || '';
}
// 设置群名片（群昵称）：POST /api/group/member-card
// 同时传 nickname 与 group_nickname（值一致），兼容服务端对字段名的不同约定，确保群昵称被持久化。
// nickname/group_nickname 空串表示清除，回退用户昵称；≤30 字符
async function setMemberCard(groupId, nickname) {
  return await postRequest(API.GROUP_MEMBER_CARD, {
    group_id: groupId,
    nickname: nickname || '',
    group_nickname: nickname || '',
  });
}
export {
  toGroup,
  toMember,
  fetchGroupInfo,
  fetchGroupMembers,
  fetchMyGroups,
  createGroup,
  invite,
  join,
  approve,
  removeMember,
  setAdmin,
  transfer,
  dismiss,
  muteAll,
  muteMember,
  leave,
  updateGroup,
  updateAnnouncement,
  updateSettings,
  fetchMemberCard,
  setMemberCard
};

export default {
  toGroup,
  toMember,
  fetchGroupInfo,
  fetchGroupMembers,
  fetchMyGroups,
  createGroup,
  invite,
  join,
  approve,
  removeMember,
  setAdmin,
  transfer,
  dismiss,
  muteAll,
  muteMember,
  leave,
  updateGroup,
  updateAnnouncement,
  updateSettings,
  fetchMemberCard,
  setMemberCard
};