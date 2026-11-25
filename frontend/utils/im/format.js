// IM 通用格式化（时间、时长、大小），供页面复用
function pad(n) {
  return n < 10 ? '0' + n : '' + n;
}

// 会话列表时间：今天 HH:mm / 昨天 / 几月几日 / 年/月/日
function formatConvTime(ts) {
  if (!ts) return '';
  const d = new Date(ts * 1000);
  const now = new Date();
  if (d.toDateString() === now.toDateString()) {
    return pad(d.getHours()) + ':' + pad(d.getMinutes());
  }
  const yest = new Date(now);
  yest.setDate(now.getDate() - 1);
  if (d.toDateString() === yest.toDateString()) return '昨天';
  if (d.getFullYear() === now.getFullYear()) {
    return d.getMonth() + 1 + '月' + d.getDate() + '日';
  }
  return d.getFullYear() + '/' + (d.getMonth() + 1) + '/' + d.getDate();
}

// 消息气泡时间：HH:mm
function formatMsgTime(ts) {
  if (!ts) return '';
  const d = new Date(ts * 1000);
  return pad(d.getHours()) + ':' + pad(d.getMinutes());
}

// 时间戳归一为毫秒：create_time 来源混杂（本地 Date.now() 为毫秒，服务端 send_time 为秒）
function normMs(ts) {
  const n = Number(ts) || 0;
  return n > 0 && n < 1e12 ? n * 1000 : n;
}

// 24 小时制时间：HH:mm
function hhmm(d) {
  return pad(d.getHours()) + ':' + pad(d.getMinutes());
}

// 聊天窗内的时间条（24 小时制）：
// 今天 -> 15:30；昨天 -> 昨天 15:30；7 天内 -> 星期二 15:30；
// 今年 -> 6月3日 15:30；跨年 -> 2025年12月1日 15:30
function formatChatTime(ts) {
  const ms = normMs(ts);
  if (!ms) return '';
  const d = new Date(ms);
  const now = new Date();
  const t = hhmm(d);
  if (d.toDateString() === now.toDateString()) return t;
  const yest = new Date(now.getTime() - 86400000);
  if (d.toDateString() === yest.toDateString()) return '昨天 ' + t;
  // 7 天内显示星期几（按自然日差计算，排除今天/昨天）
  const dayStart = (x) => new Date(x.getFullYear(), x.getMonth(), x.getDate()).getTime();
  const diffDays = Math.round((dayStart(now) - dayStart(d)) / 86400000);
  if (diffDays > 0 && diffDays < 7) {
    const week = ['日', '一', '二', '三', '四', '五', '六'];
    return '星期' + week[d.getDay()] + ' ' + t;
  }
  if (d.getFullYear() === now.getFullYear()) {
    return d.getMonth() + 1 + '月' + d.getDate() + '日 ' + t;
  }
  return d.getFullYear() + '年' + (d.getMonth() + 1) + '月' + d.getDate() + '日 ' + t;
}

// 语音时长：12"
function formatDuration(sec) {
  if (!sec) return "0'";
  return Math.ceil(sec) + "'";
}

// 字节 -> MB
function bytesToMB(n) {
  if (!n) return '0';
  return (n / 1024 / 1024).toFixed(1);
}

// 头像地址归一化：
// - 空 -> 返回空串（由 UI 走首字兜底）
// - 已是绝对地址(http/https/data:) -> 原样返回
// - 相对路径 -> 拼接 IM 网关根地址(IM_BASE)，避免 mall 页面域下 404
import { IM_BASE } from '../../api/im';
function formatAvatar(url) {
  if (!url) return '';
  const s = String(url).trim();
  if (/^(https?:|data:|blob:)/i.test(s)) return s;
  if (s[0] === '/') return IM_BASE + s;
  return s;
}

export {
  formatConvTime,
  formatMsgTime,
  formatChatTime,
  normMs,
  formatDuration,
  bytesToMB,
  formatAvatar
};

export default {
  formatConvTime,
  formatMsgTime,
  formatChatTime,
  normMs,
  formatDuration,
  bytesToMB,
  formatAvatar
};