// 通话消息双视角渲染（对齐文档 §5.5 信令方向约束 + §6.6 textMatrix，
// 文案措辞以 doc/im-realtime-notification-plan.md §4.2「严格微信」矩阵为准）。
// 会话列表预览（preview.js）、聊天气泡（msg-bubble.vue）、通知栏（store/im.js）统一调用本模块，
// 按 inviter 对比本地 user_id 生成主叫/被叫视角文案，content.text 仅作服务端兜底。
// 昵称策略：群聊带昵称（群标题是群名）；单聊不带昵称（会话标题已是对方昵称，与微信一致），
// 仅通知栏因正文需自解释而带（opts.peerName）。
import { MSG_TYPE } from './constant';

function strip(id) {
  return String(id == null ? '' : id).replace(/^user_/, '');
}

function fmtDuration(sec) {
  const s = Number(sec) || 0;
  const m = Math.floor(s / 60);
  const ss = String(s % 60).padStart(2, '0');
  return (m > 0 ? m + ':' : '0:') + ss;
}

// 格式化 mm:ss 时长文本（已接通场景）
function durationText(sec) {
  const s = Number(sec) || 0;
  return '通话时长 ' + fmtDuration(s);
}

// 是否通话类系统消息（call_record / group_call_start）
function isCallContent(c) {
  if (!c || typeof c !== 'object') return false;
  return (
    c.sub_type === 'call_record' || c.notify_type === 'call_record' ||
    c.sub_type === 'group_call_start' || c.notify_type === 'group_call_start' ||
    c.call_type != null || c.duration != null
  );
}

// 解析对方显示名。分场景决定是否带昵称（doc/im-realtime-notification-plan.md §4.2）：
// - 群聊：群标题是群名，必须指名（resolveName(inviter) > inviter_name > '有人/你'）；
// - 单聊列表/气泡：会话标题已是对方昵称，严格对齐微信统一用「对方」，不带昵称；
// - 单聊通知栏：正文需自解释（下拉只看正文也知道是谁），用 opts.peerName（会话对方备注/昵称）。
function otherName(c, convType, meUid, opts) {
  const resolve = opts && typeof opts.resolveName === 'function' ? opts.resolveName : null;
  const isSelf = strip(c.inviter) === strip(meUid);
  if (convType === 2) {
    if (!isSelf && resolve) {
      const n = resolve(c.inviter);
      if (n) return n;
    }
    return c.inviter_name || (isSelf ? '你' : '有人');
  }
  if (opts && opts.forNotification) {
    if (opts.peerName) return opts.peerName;
    // peerName 缺失时兜底：仅「对方是发起方」的情形能从 inviter 反查昵称
    if (!isSelf) {
      if (resolve) {
        const n = resolve(c.inviter);
        if (n) return n;
      }
      if (c.inviter_name) return c.inviter_name;
    }
  }
  return '对方';
}

// 中文排版：昵称后留空格（「张三 忙线中」），代词「你/对方」后不留（「对方忙线中」）。
// 「动作 + 宾语」句式（已取消语音通话）本身连写，不套用本规则。
function nameSpace(name) {
  return name === '你' || name === '对方' ? '' : ' ';
}

// 单聊通话记录双视角文案（§4.2 单聊矩阵），严格对齐微信：
// 单聊会话标题/通知标题已承载对方昵称，正文不带昵称——自操作「你」，对方操作「对方」。
// 通话类型后缀仅用于「动作 + 宾语」句式（取消/拒绝）；忙线/超时/未接通是状态描述，加后缀不通顺，不带。
// opts.forNotification=true 时用于通知栏：把「对方」换成 opts.peerName，使正文自解释。
function renderSingleCallRecord(c, meUid, opts) {
  const isSelf = strip(c.inviter) === strip(meUid);
  const reason = c.end_reason;
  const dur = Number(c.duration) || 0;
  const label = c.call_type === 2 ? '视频通话' : '语音通话';
  const name = otherName(c, 1, meUid, opts);
  const forNotify = !!(opts && opts.forNotification);
  switch (reason) {
    case 'cancel':
      // 我取消 → 你已取消；对方取消 → 对方已取消
      return (isSelf ? '你' : name) + ' 已取消' + label;
    case 'reject':
      // 我主叫、对方拒 → 对方已拒绝；我拒接 → 你已拒绝
      return isSelf ? name + ' 已拒绝' + label : '你已拒绝' + label;
    case 'busy':
      // 我主叫、对方忙 → 对方忙线中；我忙线（被叫）→ 你忙线中
      return isSelf ? name + ' 忙线中' : '你忙线中';
    case 'timeout':
      if (isSelf) return name + '未接听'; // 我主叫、对方未接
      // 我未接听（对方发起）：通知栏用「XX 发起了语音通话」，列表/气泡用「未接来电」
      return forNotify ? name + ' 发起了' + label : '未接来电';
    case 'error':
      return '通话异常结束';
    case 'hangup':
      return dur > 0 ? durationText(dur) : '通话未接通';
    default:
      return c.text || (c.call_type === 2 ? '[视频通话]' : '[语音通话]');
  }
}

// 群聊通话记录双视角文案（§6.5 群聊 textMatrix）。
function renderGroupCallRecord(c, meUid, opts) {
  const isSelf = strip(c.inviter) === strip(meUid);
  const reason = c.end_reason;
  const dur = Number(c.duration) || 0;
  const missed = Number(c.missed_count) || 0;
  const label = c.call_type === 2 ? '视频' : '语音';
  const name = otherName(c, 2, meUid, opts);
  if (reason === 'cancel') return (isSelf ? '你' : name) + ' 取消了群' + label + '通话';
  if (reason === 'reject') return (isSelf ? '你' : name) + ' 发起了群' + label + '通话，对方已拒绝';
  if (reason === 'busy') return (isSelf ? '你' : name) + ' 发起了群' + label + '通话，对方忙线';
  if (reason === 'timeout') {
    if (isSelf) return missed > 0 ? `未接通，共 ${missed} 人未应答` : '未接来电';
    return c.text || '未接来电';
  }
  if (reason === 'error') return '通话异常结束';
  if (reason === 'hangup') {
    if (dur > 0) return missed > 0 ? `${durationText(dur)}（${missed} 人未接通）` : durationText(dur);
    return '通话未接通';
  }
  return c.text || (c.call_type === 2 ? '[视频通话]' : '[语音通话]');
}

// 群通话发起提示（§6.7 GroupCallStartContent）：inviter_name 优先，兜底 user_id/“有人”
function renderGroupCallStart(c, meUid, opts) {
  const name = otherName(c, 2, meUid, opts);
  const type = c.call_type === 2 ? '视频' : '语音';
  return `${name} 发起了群${type}通话`;
}

// 统一入口（会话列表预览 / 通知栏 / 聊天气泡 共用，单一归一化函数避免三处文案各写一份）：
// 传入 content（对象/JSON 串）与本地 user_id、会话类型，返回双视角文案。
// convType：CONV_TYPE.C2C(1) / CONV_TYPE.GROUP(2)。meUid 为空时回退服务端 text。
// opts.resolveName(uid) => nickname：注入昵称解析（好友备注 > 群昵称），仅群聊生效（单聊正文不带昵称）。
// opts.forNotification=true + opts.peerName：通知栏专用，正文把「对方」换成对方昵称以自解释。
function renderCallContent(content, meUid, convType, opts) {
  const c = typeof content === 'string' ? (() => { try { return JSON.parse(content); } catch (e) { return { text: content }; } })() : (content || {});
  if (!isCallContent(c)) return '';
  const hasMe = !!meUid;
  const fallback = c.text || (c.call_type === 2 ? '视频通话' : '语音通话');
  if (c.sub_type === 'group_call_start' || c.notify_type === 'group_call_start') {
    return hasMe ? renderGroupCallStart(c, meUid, opts) : (c.inviter_name || c.inviter || '有人') + ' 发起了群' + (c.call_type === 2 ? '视频' : '语音') + '通话';
  }
  if (c.sub_type === 'call_record' || c.notify_type === 'call_record') {
    if (convType === 2) return hasMe ? renderGroupCallRecord(c, meUid, opts) : fallback;
    return hasMe ? renderSingleCallRecord(c, meUid, opts) : fallback;
  }
  // 仅带 call_type/duration 的通话相关消息（兜底）
  return fallback;
}

// 通话记录是否需要在通知栏弹提醒（对齐微信：已接通的正常通话不打扰，
// 未接通 / 对方取消 / 对方拒接 / 对方忙线 / 超时未接 / 通话异常 才提醒）。
// 群通话发起提示（group_call_start）仅作横幅，不弹通知。
function isCallNotifyWorthy(content, meUid, convType) {
  const c = typeof content === 'string' ? (() => { try { return JSON.parse(content); } catch (e) { return {}; } })() : (content || {});
  if (c.sub_type === 'group_call_start' || c.notify_type === 'group_call_start') return false;
  const reason = c.end_reason;
  if (reason === 'hangup') return (Number(c.duration) || 0) <= 0; // 仅「未接通」提醒
  if (reason === 'cancel') return strip(c.inviter) !== strip(meUid); // 仅对方取消提醒（自己取消不打扰）
  if (reason === 'reject') return strip(c.inviter) === strip(meUid); // 仅对方拒绝你的呼叫时提醒
  if (reason === 'busy') return strip(c.inviter) === strip(meUid); // 仅对方忙线时提醒
  if (reason === 'timeout') return true; // 超时（未接/对方未接）均提醒，避免漏接
  if (reason === 'error') return true;
  return false;
}

export {
  strip,
  fmtDuration,
  isCallContent,
  renderSingleCallRecord,
  renderGroupCallRecord,
  renderGroupCallStart,
  renderCallContent,
  isCallNotifyWorthy
};

export default {
  strip,
  fmtDuration,
  isCallContent,
  renderSingleCallRecord,
  renderGroupCallRecord,
  renderGroupCallStart,
  renderCallContent,
  isCallNotifyWorthy
};