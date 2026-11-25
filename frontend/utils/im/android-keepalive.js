// Android 原生保活桥：将 KeepAliveService（原生层 WS 长连 + 通知栏）桥接进现有 IM 模块。
//
// 设计目标：
//  - 不破坏现有 ws.js 的逻辑；仅在「Android + 原生插件可用」时，把 WS 数据源换成原生 Service。
//  - 原生层收到的 message 帧 → 复用现有 dispatch 分发到 store/im.js 的 handlers（与 uni.connectSocket 完全等价）。
//  - 原生层在后台弹出本地通知栏（按会话聚合，微信式）；点击通知 → 唤起 App，
//    conv_id 经 plus.runtime.arguments 标准通道（onShow / newintent）交给 JS 跳转。
//  - H5 / 小程序 / iOS 不使用本模块（ws.js 仍走 uni.connectSocket）。
//
// 注意：本模块只负责「调用原生 + 转发回调」，不持有 WS 状态机（状态机在 KeepAliveService）。

// 统一日志：App 端 console.* 默认不进 logcat，统一走 plus.logger（tag=KeepAlive）便于 adb 排查。
function plog(level, m) {
  // #ifdef APP-PLUS
  try {
    if (plus && plus.logger && plus.logger.log) {
      plus.logger.log('[KeepAlive] ' + String(m));
    }
  } catch (e) { }
  // #endif
}

import * as token from './token';
import { IM_WS } from '../../api/im';

let plugin = null;          // uni.requireNativePlugin 实例
let _handlers = {};         // 与 ws.js 一致的 handlers（open/message/ack/...）
let _available = false;     // 原生插件是否可用
let _started = false;       // 服务是否已启动
let _connected = false;

// 是否在 Android App 且原生插件可用
function isAvailable() {
  // #ifdef APP-PLUS
  if (plus.os.name !== 'Android') return false;
  if (!plugin) {
    try {
      plugin = uni.requireNativePlugin('KeepAlivePlugin');
    } catch (e) {
      plugin = null;
    }
  }
  return !!plugin;
  // #endif
  // #ifndef APP-PLUS
  return false;
  // #endif
}

function isConnected() {
  return _connected;
}

// adjustResize 软键盘黑缝修复：调用原生 KeepAlivePlugin.fixKeyboardBg()，
// 原生层把 Window/DecorView/WebView 背景统一设为浅灰并在布局变化时动态刷新，
// 让键盘弹起瞬间视口收缩露出的系统层间隙显示为浅灰而非黑色。
function fixKeyboardBg() {
  if (!isAvailable()) return;
  try {
    if (plugin && typeof plugin.fixKeyboardBg === 'function') {
      plugin.fixKeyboardBg();
    }
  } catch (e) {
    plog('error', 'fixKeyboardBg 异常 ' + (e && e.stack || e));
  }
}

// 启动保活服务并建立长连（在已登录时调用）
async function connect(handlers) {
  if (handlers) _handlers = handlers;
  if (!isAvailable()) return false;
  _available = true;

  // 注册回调到原生（必须在 connect 前注册，避免丢首帧）
  plugin.onStatus((status) => {
    if (status === 'connected') {
      _connected = true;
      _handlers.open && _handlers.open();
    } else if (status === 'reconnecting' || status === 'connecting') {
      _connected = false;
      // 原生层自动重连，JS 侧无需处理；kick 由 message 帧里的 kick_out 触发
    } else {
      _connected = false;
      _handlers.close && _handlers.close();
    }
  });

  plugin.onMessage((json) => {
    let frame;
    try { frame = JSON.parse(json); } catch (e) { return; }
    const t = frame && frame.type;
    if (t === 'message') {
      // 仅 message 帧（type=message）走 message handler，避免把 conversation_update
      // 等未知帧错误塞进 onReceiveMessage，引发 markRead 回发 / unread 累加的死循环。
      _handlers.message && _handlers.message(frame);
    } else {
      // 其余帧类型（ack/recall/read_receipt/system/kick/conversation_update 等）统一走 _dispatchAll，
      // conversation_update 无对应 handler，会落在 default 被忽略。
      _dispatchAll(frame);
    }
  });

  // 先拉起前台服务（常驻通知），与 IM 长连解耦：通知是否显示不依赖 token 是否就绪。
  plugin.startService();

  // 拉 token 并建立长连
  let access = token.getAccessToken();
  if (!access) {
    try { access = await token.ensureToken(); } catch (e) {
      console.error('[KeepAlive] token unavailable，通知已常驻，稍后由重连补连', e);
      _started = true;
      return true;
    }
  }
  let device = 'android';
  const url = IM_WS + '/ws?token=' + encodeURIComponent(access) + '&device=' + device;

  plugin.connect(url, device);
  _started = true;
  return true;
}

// 与 ws.js 的 dispatch 一致：按 type 分发到 handlers（message 帧已在 onMessage 直接调用，
// 此处处理其余类型，避免重复处理 message）。
function _dispatchAll(frame) {
  const t = frame && frame.type;
  if (t === 'message') return; // 已在上层处理
  switch (t) {
    case 'message_ack': _handlers.ack && _handlers.ack(frame.data || frame); break;
    case 'recall': _handlers.recall && _handlers.recall(frame.data || frame); break;
    case 'read_receipt': _handlers.read && _handlers.read(frame.data || frame); break;
    case 'input_status': _handlers.typing && _handlers.typing(frame.data || frame); break;
    case 'system_notify': _handlers.system && _handlers.system(frame.data || frame); break;
    case 'conversation_update': _handlers.conversationUpdate && _handlers.conversationUpdate(frame.data || frame); break;
    case 'kick_out': _handlers.kick && _handlers.kick(frame.data || frame); break;
    case 'error': _handlers.error && _handlers.error(frame.data || frame); break;
    default: break;
  }
}

function send(frame) {
  if (!_available || !plugin) return false;
  try {
    plugin.send(JSON.stringify(frame));
    return true;
  } catch (e) {
    console.error('[KeepAlive] send failed', e);
    return false;
  }
}

// ===== 通知栏：由 store 层调用（store 持有会话名与真实未读数，原生只负责展示）=====

/** 同步会话标题（后端 message 帧不下发昵称/会话名，原生需从 JS 拿，否则标题会显示成 conv_id） */
function setConvTitle(convId, title) {
  if (!_available || !plugin || !convId) return;
  try { plugin.setNotificationConv(JSON.stringify({ convId: String(convId), title: String(title || '') })); } catch (e) { }
}

/**
 * 弹/更新某会话通知栏（仅后台/被杀时由 store 调用）。
 * @param {string} convId   会话 id
 * @param {string} title    会话名（群聊=群名，单聊=对方昵称）
 * @param {string} preview  最新一条消息内容
 * @param {number} unread   该会话真实未读数（来自服务端 conversation_update，避免叠加）
 * @param {string} sender   发送人昵称（单聊=对方，群聊=发言人；用于微信式「昵称: 内容」）
 * @param {string} convType 会话类型 "C2C" / "GROUP"
 * @param {string} avatar   会话头像 URL（单聊=对方头像，群聊=群头像），用于通知栏右侧大图标
 */
function notify(convId, title, preview, unread, sender, convType, avatar) {
  if (!_available || !plugin || !convId) return;
  try {
    plugin.notifyWithUnread(JSON.stringify({
      convId: String(convId),
      title: String(title || ''),
      preview: String(preview || ''),
      unread: Math.max(1, parseInt(unread, 10) || 1),
      sender: String(sender || ''),
      convType: String(convType || ''),
      avatar: String(avatar || ''),
    }));
  } catch (e) { console.error('[KeepAlive] notify 异常', e); }
}

/** 进入会话/点击通知后清除该会话通知（已看不残留、下次不叠加） */
function clearNotification(convId) {
  if (!_available || !plugin || !convId) return;
  try { plugin.clearNotification(JSON.stringify({ convId: String(convId) })); } catch (e) { }
}

/** 清空全部通知（如全部已读/退出登录） */
function clearAllNotifications() {
  if (!_available || !plugin) return;
  try { plugin.clearAllNotifications('{}'); } catch (e) { }
}

/**
 * 弹一条系统通知（好友申请等）。独立 channel，不参与会话折叠；
 * 点击后经 KeepAliveProxyActivity 以 conv_id="friend_apply" 交给 JS，跳转通讯录/申请页。
 * @param {string} title   通知标题（如"新的好友申请"）
 * @param {string} content 通知内容（如"XX 请求添加你为好友"）
 * @param {number} [badge] 桌面角标总数（未读会话 + 好友申请）。>0 时系统通知自身携带
 *                         setNumber(badge)，使华为/荣耀等"读通知 number"的厂商角标能正确显示
 *                         ——好友申请无会话通知承载角标，必须由这条系统通知承载（微信同款）。
 */
function notifySystem(title, content, badge) {
  if (!_available || !plugin || typeof plugin.notifySystem !== 'function') return;
  try {
    plugin.notifySystem(JSON.stringify({
      title: String(title || '系统通知'),
      content: String(content || '收到一条新消息'),
      badge: Math.max(0, parseInt(badge, 10) || 0),
    }));
  } catch (e) { console.error('[KeepAlive] notifySystem 异常', e); }
}

/**
 * 设置应用桌面图标角标（未读数）。
 * - Android：调用原生插件做厂商适配（华为/小米/OPPO/vivo/三星等）；
 * - iOS：plus.runtime.setBadgeNumber 官方支持；
 * - 其余平台：no-op。
 * @param {number} count 未读数，<=0 清除角标
 */
function setBadge(count) {
  const n = Math.max(0, parseInt(count, 10) || 0);
  // #ifdef APP-PLUS
  if (plus.os.name === 'Android') {
    if (_available && plugin && typeof plugin.setBadgeNumber === 'function') {
      try { plugin.setBadgeNumber(n); } catch (e) { console.error('[KeepAlive] setBadge 异常', e); }
    }
  } else if (plus.os.name === 'iOS') {
    try { plus.runtime.setBadgeNumber(n); } catch (e) { }
  }
  // #endif
}

function close(byUser) {
  if (plugin && _started) {
    if (byUser !== false) {
      plugin.stopService();
      _started = false;
    } else {
      // 用户未主动退出（如页面卸载）：保持服务常驻，仅断开 WS 由上层决定
      plugin.disconnect();
    }
  }
  _connected = false;
}

/**
 * 从 uni-app 标准启动参数通道解析通知点击信息。
 * 标准交互方式（非自由发挥）：
 *  - 原生 ProxyActivity 把被点击的 conv_id（+ 可选 call 标记）放进启动主 Activity 的 Intent extra；
 *  - 冷启动时由 plus.runtime.arguments 携带（uni-app 官方标准拉起带参通道）；
 *  - 热启动（已在前台）时 PandoraEntry 收到 onNewIntent，触发 globalEvent 'newintent'，
 *    同样从 plus.runtime.arguments 读取；
 *  - JS 解析 arguments 得到 conv_id 后跳转，无需原生中转 SharedPreferences，也不依赖
 *    同步返回 String。
 * @returns {{ convId: string, isCall: boolean }} convId=会话 id（无则空串）；isCall=是否来电通知
 *   （原生来电通知点击时置 true，JS 据此恢复通话页而非跳聊天页）。
 */
function consumeNotificationInfo() {
  // #ifdef APP-PLUS
  try {
    const args = plus.runtime.arguments;
    if (!args) return { convId: '', isCall: false };
    // arguments 可能是 JSON 字符串（含 extra）或纯字符串，统一解析
    let convId = '';
    let isCall = false;
    if (typeof args === 'string') {
      try {
        const obj = JSON.parse(args);
        convId = obj.conv_id || '';
        isCall = obj.call === true || obj.call === 1 || obj.call === '1' || obj.call === 'true';
      } catch (e) {
        // 非 JSON：可能直接就是 conv_id
        convId = args;
      }
    } else if (args && typeof args === 'object') {
      convId = args.conv_id || '';
      isCall = args.call === true || args.call === 1 || args.call === '1' || args.call === 'true';
    }
    plog('log', 'consumeNotificationInfo convId=' + convId + ' isCall=' + isCall);
    if (convId || isCall) {
      // 消费成功后清空 arguments，避免 App 下次 onShow 重复读取到旧值再次跳转。
      // （plus.runtime.arguments 在 App 生命周期内会一直缓存上一次的启动参数）
      try { plus.runtime.arguments = ''; } catch (e) { }
    }
    return { convId: convId || '', isCall: !!isCall };
  } catch (e) {
    plog('error', 'consumeNotificationInfo 异常 ' + (e && e.stack || e));
    return { convId: '', isCall: false };
  }
  // #endif
  return { convId: '', isCall: false };
}

/**
 * 兼容旧调用：仅返回 conv_id 字符串（普通消息通知 / 旧版本原生插件无 call 标记）。
 * @returns {string} conv_id（无则空串）
 */
function consumeNotificationConv() {
  return consumeNotificationInfo().convId;
}

/**
 * 查询 App 是否已加入电池优化白名单（不被系统后台冻结）。
 * 华为/荣耀后台 WS 能否稳定收消息完全取决于此。返回 Promise<boolean>。
 */
function isIgnoringBatteryOptimizations() {
  return new Promise((resolve) => {
    // #ifdef APP-PLUS
    if (!isAvailable()) return resolve(false);
    try {
      plugin.isIgnoringBatteryOptimizations((res) => {
        resolve(!!(res && res.ignoring));
      });
    } catch (e) {
      resolve(false);
    }
    // #endif
    // #ifndef APP-PLUS
    resolve(false);
    // #endif
  });
}

/**
 * 引导用户将 App 加入电池优化白名单（跳系统设置页）。
 * 仅原生插件可用时有效；其余平台静默无副作用。
 */
function requestIgnoreBatteryOptimizations() {
  // #ifdef APP-PLUS
  if (!isAvailable()) return;
  try { plugin.requestIgnoreBatteryOptimizations(); } catch (e) { }
  // #endif
}

/**
 * 进入 IM 后引导一次电池优化白名单（华为/荣耀后台收消息稳定工作的必需操作）。
 * 只在「未加入白名单」时弹一次，避免每次连接都打扰；用户拒绝后本次会话不再重复弹。
 */
let _batteryGuideShown = false;
async function guideBatteryOptimizationIfNeeded() {
  if (_batteryGuideShown) return;
  // #ifdef APP-PLUS
  try {
    const ignoring = await isIgnoringBatteryOptimizations();
    if (ignoring) {
      plog('log', '电池优化已白名单，无需引导');
      return;
    }
    _batteryGuideShown = true;
    const confirmed = await new Promise((resolve) => {
      uni.showModal({
        title: '允许后台运行',
        content: '为确保退出应用后仍能及时收到消息，请在本页将本应用设为「不允许」电池优化（不受限制/允许后台活动）。',
        confirmText: '去设置',
        cancelText: '暂不',
        success: (r) => resolve(!!r.confirm),
        fail: () => resolve(false),
      });
    });
    if (confirmed) {
      requestIgnoreBatteryOptimizations();
    }
  } catch (e) {
    plog('error', 'guideBatteryOptimizationIfNeeded 异常 ' + (e && e.stack || e));
  }
  // #endif
}

export {
  isAvailable,
  isConnected,
  fixKeyboardBg,
  connect,
  send,
  setBadge,
  setConvTitle,
  notify,
  notifySystem,
  clearNotification,
  clearAllNotifications,
  consumeNotificationInfo,
  consumeNotificationConv,
  close,
  isIgnoringBatteryOptimizations,
  requestIgnoreBatteryOptimizations,
  guideBatteryOptimizationIfNeeded
};

export default {
  isAvailable,
  isConnected,
  fixKeyboardBg,
  connect,
  send,
  setBadge,
  setConvTitle,
  notify,
  notifySystem,
  clearNotification,
  clearAllNotifications,
  consumeNotificationInfo,
  consumeNotificationConv,
  close,
  isIgnoringBatteryOptimizations,
  requestIgnoreBatteryOptimizations,
  guideBatteryOptimizationIfNeeded
};