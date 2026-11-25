// 统一的「用户展示名」解析（全端唯一归一化入口）：当前用户给好友设置的备注名(remark) > 群备注(群名片 groupCard) > 对方原始昵称(nickname)。
//
// 规则（全端一致，适用于好友列表、会话标题、群聊气泡、群成员列表、@提及、转发选人、通话、会话预览、通知栏等）：
//   remark（我给对方的备注） > 群备注 groupCard（群内昵称，如「我在群里的昵称」） > nickname（对方原始昵称） > 兜底（传入的 fallback，通常是 user_id）
// 备注/群备注为空串/空白视为「未设置」，自动降级，不会显示空白。
//
// 说明：
// - 群备注是「群名片」，仅在该群范围内生效；通常只有「我」的群名片由前端已知（store.myGroupCards），
//   其它成员的群名片需服务端在成员列表/变更事件中下发，未下发时该层留空自动降级到昵称。
// - 备注与群备注都是「当前登录用户」的私有展示数据，仅影响本端展示；前端只需保证「不把备注/群备注
//   写回昵称字段、不随消息发送出去」即可（消息气泡的发言人昵称由本端从群成员缓存补全）。

import { stripUidPrefix } from './message';

// 空白安全取值：null/undefined/纯空格都视为空
function pick(v) {
  const s = v == null ? '' : String(v).trim();
  return s;
}

// 从好友对象上取展示名（不含兜底）。兼容后端/本地多种字段命名。
function nameOfFriend(f) {
  if (!f) return '';
  return pick(f.remark) || pick(f.nickname) || pick(f.name) || '';
}

// 用好友列表构建 「裸 user_id -> 备注名」 索引。
// 只收录确实设置了备注的好友，便于调用方判断「是否需要覆盖原昵称」。
function buildRemarkMap(friends) {
  const map = {};
  (friends || []).forEach((f) => {
    if (!f) return;
    const key = stripUidPrefix(f.friend_id || f.user_id);
    const remark = pick(f.remark);
    if (key && remark) map[key] = remark;
  });
  return map;
}

// 核心解析：给定 userId 与该用户的原始昵称，返回本端应展示的名字。
// friends 传当前好友列表（store.state.im.friends）。
// 非好友或未设置备注时，自然降级为 nickname，再降级为 fallback。
// groupCardMap（可选）：裸 user_id -> 群名片昵称（群内昵称）。群内场景传入，
// 使成员设置的群名片优先于个人昵称展示，但仍可被好友备注覆盖。
//   归一化顺序（全局统一，群聊气泡/群成员/@提及/会话预览/通知栏均复用本规则）：
//     好友备注(remark) > 群备注(群名片 groupCard) > 昵称(nickname) > 兜底(fallback)
// 说明：群备注是「我在群里的昵称」之类的群名片，仅在该群范围内生效；
// 它同样是当前登录用户的私有展示数据（仅影响本端），不随消息发送出去。
function displayName(userId, nickname, friends, fallback, groupCardMap) {
  const key = stripUidPrefix(userId);
  const remarkMap = buildRemarkMap(friends);
  return (
    (key && remarkMap[key]) ||
    (key && groupCardMap && groupCardMap[key]) ||
    pick(nickname) ||
    pick(fallback) ||
    ''
  );
}

// 已有 remarkMap 时的轻量版本，避免在列表渲染里反复重建索引（群成员列表、群聊气泡、会话预览等场景用）。
// 优先级与 displayName 一致：好友备注(remark) > 群备注(群名片 groupCard) > 昵称(nickname) > 兜底(fallback)。
// groupCardMap（可选）：裸 user_id -> 群名片昵称；群内场景传入。目前仅「我」的群名片由前端已知
// （store.myGroupCards），其它成员需服务端在成员列表/变更事件中下发，未下发时该层留空自动降级。
function displayNameWith(remarkMap, userId, nickname, fallback, groupCardMap) {
  const key = stripUidPrefix(userId);
  return (
    (key && remarkMap && remarkMap[key]) ||
    (key && groupCardMap && groupCardMap[key]) ||
    pick(nickname) ||
    pick(fallback) ||
    ''
  );
}

// 取展示名首字符，用于无头像时的字母/文字头像占位。
function initialOfName(name) {
  const s = pick(name);
  return s ? s.charAt(0) : '?';
}

export {
  nameOfFriend,
  buildRemarkMap,
  displayName,
  displayNameWith,
  initialOfName
};

export default {
  nameOfFriend,
  buildRemarkMap,
  displayName,
  displayNameWith,
  initialOfName
};