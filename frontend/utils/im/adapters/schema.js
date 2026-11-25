// 本地库共享层：值归一化 + 字段级 diff
//
// SQLite（App）与 IndexedDB（H5）两套适配器共用本模块，保证两端行为完全一致：
// - 同一份归一化规则：避免一端把 is_blocked 存 true、另一端存 1，导致 diff 永远不相等而反复写。
// - 同一份 diff 规则：「仅变更才落库」的判定在两端必须给出相同结果。
//
// owner_uid 是所有表主键的第一段，用于多账号数据并存（对齐微信：退出不清库，按账号取回）。

// 统一转字符串，null/undefined 归一为空串（避免 'null' 字面量入库）
function s(v) {
  return v == null ? '' : String(v);
}
function n(v) {
  return Number(v) || 0;
}
function b(v) {
  return v ? 1 : 0;
}

// ---------- 好友 ----------
function friendValues(uid, friend) {
  return {
    owner_uid: s(uid),
    friend_id: s(friend.friend_id),
    nickname: s(friend.nickname),
    avatar: s(friend.avatar),
    remark: s(friend.remark),
    signature: s(friend.signature),
    is_blocked: b(friend.is_blocked),
    ext: JSON.stringify(friend.ext || {}),
  };
}
function friendEqual(a, b2) {
  return s(a.friend_id) === s(b2.friend_id) &&
    s(a.nickname) === s(b2.nickname) &&
    s(a.avatar) === s(b2.avatar) &&
    s(a.remark) === s(b2.remark) &&
    s(a.signature) === s(b2.signature) &&
    b(a.is_blocked) === b(b2.is_blocked) &&
    s(a.ext) === s(b2.ext);
}

// ---------- 群 ----------
function groupValues(uid, group) {
  return {
    owner_uid: s(uid),
    group_id: s(group.group_id),
    name: s(group.name),
    avatar: s(group.avatar),
    owner_user_id: s(group.owner_user_id),
    my_role: n(group.my_role),
    member_count: n(group.member_count),
    join_mode: n(group.join_mode),
    mute_all: b(group.mute_all),
    notice: s(group.notice),
    ext: JSON.stringify(group.ext || {}),
  };
}
function groupEqual(a, b2) {
  return s(a.group_id) === s(b2.group_id) &&
    s(a.name) === s(b2.name) &&
    s(a.avatar) === s(b2.avatar) &&
    s(a.owner_user_id) === s(b2.owner_user_id) &&
    n(a.my_role) === n(b2.my_role) &&
    n(a.member_count) === n(b2.member_count) &&
    n(a.join_mode) === n(b2.join_mode) &&
    b(a.mute_all) === b(b2.mute_all) &&
    s(a.notice) === s(b2.notice) &&
    s(a.ext) === s(b2.ext);
}

// ---------- 群成员 ----------
function memberValues(uid, groupId, member) {
  return {
    owner_uid: s(uid),
    group_id: s(groupId),
    user_id: s(member.user_id),
    nickname: s(member.nickname),
    avatar: s(member.avatar),
    role: n(member.role),
    mute: b(member.mute),
  };
}
function memberEqual(a, b2) {
  return s(a.group_id) === s(b2.group_id) &&
    s(a.user_id) === s(b2.user_id) &&
    s(a.nickname) === s(b2.nickname) &&
    s(a.avatar) === s(b2.avatar) &&
    n(a.role) === n(b2.role) &&
    b(a.mute) === b(b2.mute);
}

// ---------- 文件缓存（仅 App；H5 不缓存媒体文件）----------
function fileValues(uid, file) {
  const now = Date.now();
  return {
    owner_uid: s(uid),
    file_key: s(file.file_key),
    local_path: s(file.local_path),
    url: s(file.url),
    size: n(file.size),
    expire_at: n(file.expire_at),
    type: s(file.type),
    last_access: n(file.last_access) || now,
    create_time: n(file.create_time) || now,
  };
}

export {
  s,
  n,
  b,
  friendValues,
  friendEqual,
  groupValues,
  groupEqual,
  memberValues,
  memberEqual,
  fileValues
};

export default {
  s,
  n,
  b,
  friendValues,
  friendEqual,
  groupValues,
  groupEqual,
  memberValues,
  memberEqual,
  fileValues
};