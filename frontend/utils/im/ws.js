// WebSocket 管理器：连接 / 心跳 / 指数退避重连 / 帧解析与事件分发
import { IM_WS } from '../../api/im';
import * as token from './token';
import {
  WS_FRAME,
  WS_HEARTBEAT_INTERVAL,
  WS_IDLE_TIMEOUT,
} from './constant';
// Android 原生保活桥：在 Android App 且原生插件可用时，把 WS 数据源切换为原生层长连。
// 其余平台（H5/小程序/iOS）仍走下方 uni.connectSocket。
import * as keepAlive from './android-keepalive';

let socketTask = null;
let _handlers = {};
let _connected = false;
let _closedByUser = false;
// 调试日志开关：仅开发环境输出每帧 SEND/RECV 全量内容，生产环境关闭以避免冗余输出与消息内容泄露
const DEBUG = true;

let heartbeatTimer = null;
let idleTimer = null;
let reconnectTimer = null;
let reconnectAttempts = 0;
// 重连次数上限：连续失败到此值后停止自动重连，避免未登录/永久失效时的无限风暴
const MAX_RECONNECT_ATTEMPTS = 8;
let _seq = 0;

// 判断是否已登录（IM 连接的前提）：无商城登录态时重连无意义，直接放弃
function hasLogin() {
  try {
    // IM 连接前提：im_user_id 已就绪（fetchMe 完成）+ 商城登录态有效（用于换 IM token）
    const user_id = uni.getStorageSync('im_user_id');
    const mallToken = uni.getStorageSync('authorization') || uni.getStorageSync('token');
    return !!(user_id && mallToken);
  } catch (e) {
    return false;
  }
}

function nextSeq() {
  _seq += 1;
  return _seq;
}

function isConnected() {
  return _connected;
}

function clearTimers() {
  if (heartbeatTimer) { clearInterval(heartbeatTimer); heartbeatTimer = null; }
  if (idleTimer) { clearTimeout(idleTimer); idleTimer = null; }
}

// 空闲看门狗：120s 无任何帧则主动断开触发重连
function resetIdle() {
  if (idleTimer) clearTimeout(idleTimer);
  idleTimer = setTimeout(() => {
    console.warn('IM WS idle timeout, reconnecting');
    reconnect();
  }, WS_IDLE_TIMEOUT);
}

function startHeartbeat() {
  clearTimers();
  heartbeatTimer = setInterval(() => {
    send({ type: WS_FRAME.HEARTBEAT_PING });
  }, WS_HEARTBEAT_INTERVAL);
  resetIdle();
}

function send(frame) {
  // Android 原生保活分支：经原生 Service 发送
  if (keepAlive.isAvailable()) {
    const ok = keepAlive.send(frame);
    if (!ok) console.warn('[IM-WS] SEND 忽略：原生未连接', frame && frame.type);
    return ok;
  }
  if (!socketTask || !_connected) {
    console.warn('[IM-WS] SEND 忽略：未连接', frame && frame.type, frame && frame.data && frame.data.client_msg_id);
    return false;
  }
  if (frame.seq == null && frame.type === WS_FRAME.SEND) frame.seq = nextSeq();
  try {
    if (DEBUG) console.log('[IM-WS] SEND', JSON.stringify(frame, null, 2));
    socketTask.send({ data: JSON.stringify(frame) });
    return true;
  } catch (e) {
    console.error('[IM-WS] SEND 失败', frame && frame.type, e);
    return false;
  }
}

function dispatch(frame) {
  resetIdle();
  if (DEBUG) console.log('[IM-WS] RECV', JSON.stringify(frame, null, 2));
  const h = _handlers;
  switch (frame.type) {
    case WS_FRAME.PUSH:
      // 接口文档 message 帧的 msg_id/seq/time 在帧顶层(baseFrame)，需传完整帧以便 toMsg 读取
      h.message && h.message(frame);
      break;
    case WS_FRAME.ACK:
      h.ack && h.ack(frame.data || frame);
      break;
    case WS_FRAME.RECALL:
      h.recall && h.recall(frame.data || frame);
      break;
    case WS_FRAME.READ:
      // READ 与 READ_ACK 在接口文档中同为 read_receipt（已读回执双向），合并处理
      h.read && h.read(frame.data || frame);
      break;
    case WS_FRAME.TYPING:
      h.typing && h.typing(frame.data || frame);
      break;
    case WS_FRAME.SYSTEM_NOTIFY:
      h.system && h.system(frame.data || frame);
      break;
    case WS_FRAME.KICK_OUT:
      h.kick && h.kick(frame.data || frame);
      break;
    case WS_FRAME.HEARTBEAT_PONG:
      // 心跳回执，仅刷新空闲计时（已在 resetIdle 完成）
      break;
    case WS_FRAME.ERROR:
      h.error && h.error(frame.data || frame);
      break;
    default:
      break;
  }
}

function bindEvents() {
  socketTask.onOpen(() => {
    _connected = true;
    reconnectAttempts = 0;
    startHeartbeat();
    _handlers.open && _handlers.open();
  });
  socketTask.onMessage((res) => {
    let frame;
    try { frame = JSON.parse(res.data); } catch (e) { return; }
    dispatch(frame);
  });
  socketTask.onClose((e) => {
    _connected = false;
    clearTimers();
    console.warn('[IM-WS] CLOSED 连接断开', e && (e.code || e.reason || e));
    _handlers.close && _handlers.close();
    if (!_closedByUser) scheduleReconnect();
  });
  socketTask.onError((e) => {
    _connected = false;
    console.error('[IM-WS] ❌ ERROR 连接出错', e);
    _handlers.error && _handlers.error(e);
    if (!_closedByUser) scheduleReconnect();
  });
}

// 指数退避重连：1s → 2s → ... → 30s 上限
function scheduleReconnect() {
  if (reconnectTimer) return;
  if (reconnectAttempts >= MAX_RECONNECT_ATTEMPTS) {
    console.warn('IM WS 重连次数已达上限，停止自动重连');
    return;
  }
  const delay = Math.min(30000, 1000 * Math.pow(2, reconnectAttempts));
  reconnectAttempts += 1;
  reconnectTimer = setTimeout(() => {
    reconnectTimer = null;
    connect(_handlers);
  }, delay);
}

function reconnect() {
  _closedByUser = false;
  if (socketTask) {
    try { socketTask.close(); } catch (e) { }
  }
}

async function connect(handlers) {
  if (handlers) _handlers = handlers;
  _closedByUser = false;
  // 未登录态无需连接（重连也无意义），直接放弃，避免无效重连风暴
  if (!hasLogin()) {
    console.warn('IM WS 未登录，放弃连接');
    return;
  }
  // ===== Android 原生保活分支 =====
  // 原生层在独立 Service 中维持长连 + 弹通知栏，比 JS 线程更不易被回收。
  if (keepAlive.isAvailable()) {
    try {
      const ok = await keepAlive.connect(_handlers);
      if (ok) {
        // 方案2：进入 IM 后引导一次电池优化白名单（华为/荣耀后台收消息稳定工作的必需操作）
        //keepAlive.guideBatteryOptimizationIfNeeded();
        return;
      }
    } catch (e) {
      console.error('[IM-WS] 原生保活连接失败，回退 uni.connectSocket', e);
    }
  }
  // ===== 原 JS 分支（H5 / 小程序 / iOS / 原生插件不可用）=====
  let access = token.getAccessToken();
  if (!access) {
    try { access = await token.ensureToken(); } catch (e) {
      console.error('IM WS token unavailable', e);
      scheduleReconnect();
      return;
    }
  }
  let device = 'app';
  try { device = (uni.getSystemInfoSync().platform) || 'app'; } catch (e) { }
  const url = IM_WS + '/ws?token=' + encodeURIComponent(access) + '&device=' + device;
  socketTask = uni.connectSocket({
    url,
    complete: () => { },
    fail: (err) => { console.error('[IM-WS] connect failed', err); },
  });
  bindEvents();
}

function close(byUser) {
  // Android 原生保活分支：登出(byUser=true)时停掉整个后台服务；其他情况仅断开 WS
  if (keepAlive.isAvailable()) {
    keepAlive.close(byUser);
  }
  _closedByUser = byUser !== false;
  clearTimers();
  if (reconnectTimer) { clearTimeout(reconnectTimer); reconnectTimer = null; }
  if (socketTask) {
    try { socketTask.close(); } catch (e) { }
    socketTask = null;
  }
  _connected = false;
}

export {
  connect,
  close,
  send,
  isConnected
};

export default {
  connect,
  close,
  send,
  isConnected
};