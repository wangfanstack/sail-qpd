// 消息预览文案生成（统一收口原 store/im.js previewOf、conversation.js convPreview、
// db.js previewOfMsg 三处重复逻辑）。仅依赖常量，避免与 db/message 形成循环依赖。
import { MSG_TYPE, MSG_STATUS, CONV_TYPE } from './constant';
import * as callRecord from './call-record';

function safeParse(str) {
  try { return JSON.parse(str); } catch (e) { return { text: str }; }
}

// 把 content_json（对象 / JSON 字符串 / 纯文本）归一为对象，供预览取字段
function parseContent(raw) {
  if (raw == null) return {};
  if (typeof raw === 'object') return raw;
  const parsed = safeParse(raw);
  return parsed && typeof parsed === 'object' ? parsed : { text: raw };
}

// 文本中的 @user_id / @all 渲染为 @昵称 / @所有人（仅展示用，不改原数据）。
// resolve(user_id) => nickname：调用方（store）按「好友优先 + 该群成员」提供；
// 解析不到（如未传 resolver 或群成员已不在群里）则保持原 @user_id，满足「映射失败显示 user_id」。
// resolve 可缺省：缺省时 @all 仍渲染为 @所有人，普通 @user_id 保持原样（不抛错）。
function renderAtName(txt, resolve) {
  if (!txt) return txt;
  const r = typeof resolve === 'function' ? resolve : () => '';
  return String(txt).replace(/@([\w][\w.-]*)/g, (full, id) => {
    if (/^all$/i.test(id)) return '@所有人';
    const nick = r(id);
    return nick ? '@' + nick : full;
  });
}

// 生成会话最后一条消息的摘要文案。
// msg_type 对齐文档：1文字 2表情 3图片 4语音 5文件 6系统 7视频 8短视频
// msg.content_json 可为对象、JSON 字符串或纯文本（兼容 SQLite 落库字符串与历史数据）
// resolve 可选：传入时把 @user_id 映射为 @昵称；缺省时 @all 仍渲染为 @所有人、@user_id 保持原样。
function previewOfMsg(msg, resolve) {
  if (!msg) return '';
  if (msg.status === MSG_STATUS.RECALLED) return '[撤回了一条消息]';
  const c = parseContent(msg.content_json);
  let text = '';
  switch (msg.msg_type) {
    case MSG_TYPE.IMAGE: text = '[图片]'; break;
    case MSG_TYPE.VOICE: text = '[语音]'; break;
    case MSG_TYPE.VIDEO:
    case MSG_TYPE.SHORT_VIDEO: text = '[视频]'; break;
    case MSG_TYPE.FILE:
      // 兼容旧数据：早期视频复用 FILE 类型（带 cover/thumb/video_url/is_video 标记），
      // 现 MSG_TYPE.VIDEO 已独立，此处仅作向后兼容，统一在一处维护。
      text = (c.cover || c.thumb || c.video_url || c.is_video) ? '[视频]' : '[文件]';
      break;
    case MSG_TYPE.EMOJI: text = '[动画表情]'; break;
    case MSG_TYPE.SYSTEM: {
      // 通话类系统消息（msg_type=6）：服务端下发的通话记录/群通话开始等。
      // 按文档 §5.5 信令方向约束 + §6.5/§6.6 textMatrix 做双视角渲染：
      // 对比 content.inviter 与本地 im_user_id 区分主叫/被叫，生成「已取消/对方已取消/
      // 未接来电/通话时长」等，content.text 仅作兜底。
      // 普通系统消息（入群/退群/好友等）仍优先 tip，其次 text。
      const isCallRecord =
        c.sub_type === 'call_record' || c.notify_type === 'call_record' ||
        c.sub_type === 'group_call_start' || c.notify_type === 'group_call_start' ||
        (c.call_type != null) || (c.duration != null);
      if (isCallRecord) {
        const meUid = uni.getStorageSync('im_user_id');
        text = callRecord.renderCallContent(c, meUid, msg.conv_type === CONV_TYPE.GROUP ? 2 : 1, { resolveName: resolve });
      } else {
        text = c.tip || c.text || '';
      }
      break;
    }
    default:
      // 兜底：服务端 msg_type 异常（如字符串 '3' 被 normalize 误判为 TEXT、未知数字被吞成 1），
      // 但 content_json 实际是图片/视频/语音/文件结构时，绝不能把原始 JSON 字符串透传到通知栏/会话列表预览。
      // 这里按 content 字段特征二次推断媒体类型（对齐微信式脱敏）。
      // 优先级：含视频特征（cover/thumb/video_url/is_video）→ 视频；含 url 且 width/height → 图片；
      // 含 voice_url/duration 特征 → 语音；含 url → 文件。
      // 注意：上游 normalizeContent 在 type=TEXT 时会把 raw 整个塞进 c.text（兼容 {text:"..."} 形式），
      // 即对图片对象 `{"width":0,"height":0}` 会得到 c.text === '{"width":0,"height":0}'。
      // 为此若 c 顶层无媒体字段，但 c.text 是 JSON 字符串（以 { 开头），
      // 尝试解析出 c2 并以其媒体字段做兜底（避免原始 JSON 字符串原样显示到通知栏）。
      const tryParseText = (s) => {
        if (typeof s !== 'string') return null;
        const trimmed = s.trim();
        if (!trimmed || trimmed[0] !== '{') return null;
        try { const o = JSON.parse(trimmed); return (o && typeof o === 'object') ? o : null; } catch (e) { return null; }
      };
      const c2 = tryParseText(c.text);
      const pick = (...keys) => {
        if (c) for (const k of keys) if (c[k] != null && c[k] !== '') return true;
        if (c2) for (const k of keys) if (c2[k] != null && c2[k] !== '') return true;
        return false;
      };
      if (pick('cover', 'thumb', 'video_url', 'is_video')) {
        text = '[视频]';
      } else if (pick('voice_url') || (pick('url', 'duration') && !pick('width', 'height'))) {
        text = '[语音]';
      } else if (pick('thumbnail', 'thumbnail_local') || pick('width', 'height')) {
        // 含 thumbnail/cover 已在前面的视频分支处理；走到这里说明不是视频，
        // 但仍含 width/height 媒体特征（图片标志性字段），按图片兜底。
        // 覆盖服务端简化协议（仅下发 width/height，无 url/cover）和 msg_type 异常归一场景。
        text = '[图片]';
      } else if (pick('url', 'file_url')) {
        text = '[文件]';
      } else {
        text = c.text || (typeof msg.content_json === 'string' ? msg.content_json : '');
      }
  }
  if (c.quote) text = '「引用」' + text;
  if (c.forward_from) text = '[转发]' + text;
  // 注：会话列表的「[有人@我]」提醒改由会话级 at_me 标记在 conv-item 统一渲染（常留，不随最后一条消息变化而消失），
  // 故此处不再按最后一条消息的 at_users 加前缀，避免与 at_me 重复。
  // @ 昵称渲染（会话列表预览统一把 @user_id 映射为 @昵称；缺省时 @all 仍渲染为 @所有人、@user_id 保持原样）
  if (msg.msg_type === MSG_TYPE.TEXT || msg.msg_type === MSG_TYPE.EMOJI) {
    text = renderAtName(text, resolve);
  }
  return text;
}

export {
  previewOfMsg
};

export default {
  previewOfMsg
};