// IM 全局常量：消息类型、WS 帧类型、撤回时限、清理展示默认值

// 消息类型（对齐接口文档 x-dataModels.MessageType：1文字 2表情 3图片 4语音 5文件 6系统 7视频 8短视频 9视频通话 10语音通话）
// 视频(7) content 字段：url/thumbnail/duration/size；封面本地缓存字段为 thumbnail_local
const MSG_TYPE = {
  TEXT: 1,
  EMOJI: 2,
  IMAGE: 3,
  VOICE: 4,
  FILE: 5,
  SYSTEM: 6,
  VIDEO: 7, // 视频（对接文档 msg_type=7）
  SHORT_VIDEO: 8, // 短视频（文档 msg_type=8）
  VIDEO_CALL: 9, // 视频通话信令（文档 msg_type=9，不入库）
  VOICE_CALL: 10, // 语音通话信令（文档 msg_type=10，不入库）
};

// 会话类型
const CONV_SINGLE = 1; // 单聊
const CONV_GROUP = 2; // 群聊
const CONV_TYPE = {
  C2C: CONV_SINGLE,
  GROUP: CONV_GROUP,
};

// 消息状态（本地）
const MSG_STATUS = {
  SENDING: 0,
  SUCCESS: 1,
  FAILED: 2,
  RECALLED: 3,
  DELETED: 4, // 仅自己可见
};

// WS 帧 type（以接口文档 x-websocket 为准：message/message_ack/recall/read_receipt/input_status/heartbeat/heartbeat_ack/system_notify/kick_out）
// 注：message 帧上行(发送)与下行(推送)复用同一 type；message_ack 为送达确认；read_receipt 已读回执双向
const WS_FRAME = {
  SEND: 'message',
  ACK: 'message_ack',
  PUSH: 'message',
  RECALL: 'recall',
  READ: 'read_receipt',
  READ_ACK: 'read_receipt',
  TYPING: 'input_status',
  HEARTBEAT_PING: 'heartbeat',
  HEARTBEAT_PONG: 'heartbeat_ack',
  SYSTEM_NOTIFY: 'system_notify',
  ERROR: 'error',
  KICK_OUT: 'kick_out',
};

// 群成员角色
const GROUP_ROLE = {
  MEMBER: 0,
  ADMIN: 1,
  OWNER: 2,
};

// 群二维码内容协议前缀：二维码内容 = 前缀 + 群ID，扫码后按 ?group_id= 提取还原
const GROUP_QR_PREFIX = 'imgroup://group/join?group_id=';

// 撤回时限（毫秒）：客户端默认回退值，2 分钟。
// 真实窗口以服务端配置 message.recall_window 为准（超时时服务端以 50003 兜底拒绝）；
// 若服务端在接口中下发 recall_window，应优先使用并写入 store.im.recallWindowMs
const RECALL_LIMIT_MS = 3 * 60 * 1000;

// 心跳 / 空闲（对齐方案 §三：心跳 60s、空闲 120s）
const WS_HEARTBEAT_INTERVAL = 60 * 1000;
const WS_IDLE_TIMEOUT = 120 * 1000;

// 手动清理展示默认值（仅展示，不自动执行）
const MSG_RETENTION_DAYS = 90;
// @deprecated 按天数过期清理已下线：容量回收改由 LRU 负责（超配额才淘汰最久未访问），
// 按时间过期会误删高频使用的老文件，且让用户以为"文件会突然失效"。保留常量仅为兼容旧引用。
const FILE_RETENTION_DAYS = 30;
const MAX_CACHE_MB = 500;
const CACHE_CLEAN_MB = 50; // 仅当缓存大于该值时建议清理

// ===== 媒体缓存（对齐微信文件缓存）=====
// 缓存资源分类（对应 _doc/im_media/{uid}/{type} 子目录，按账号隔离）
const CACHE_TYPE = {
  IMAGE: 'image',
  VIDEO: 'video',
  VOICE: 'voice',
  FILE: 'file',
  THUMB: 'thumb', // 视频封面/缩略图
};
// 下载并发上限（微信约 4 路）
const MAX_DOWNLOAD_CONCURRENCY = 4;
// 下载失败黑名单 TTL（毫秒）：命中后一段时间内不再自动重试，避免滚动反复触发
const DL_FAIL_TTL = 5 * 60 * 1000;
// 单个 url 在会话内的最大自动重试次数（超过则进入黑名单直到 TTL 过期）
const DL_MAX_RETRY = 2;
// LRU 自动回收：超过总配额后按最近访问时间淘汰至该水位
const CACHE_LRU_WATERMARK = 0.9; // 回收至 90% 配额以下
// 蜂窝网下自动预拉大文件/视频的开关默认值（false=仅 Wi-Fi 自动缓存大文件/视频）
const AUTO_CACHE_CELLULAR_DEFAULT = false;
// 判定“大文件”的阈值（字节）：超过该值在蜂窝网下不自动预拉，点开时再下载
const AUTO_CACHE_CELLULAR_MAX = 2 * 1024 * 1024; // 2MB
// 用户设置在本地存储中的 key
const SK_AUTO_CACHE_CELLULAR = 'im_auto_cache_cellular';

// 本地库名
const DB_NAME = '_doc/im_cache.db';

export {
  MSG_TYPE,
  CONV_TYPE,
  CONV_SINGLE,
  CONV_GROUP,
  MSG_STATUS,
  WS_FRAME,
  GROUP_ROLE,
  GROUP_QR_PREFIX,
  RECALL_LIMIT_MS,
  WS_HEARTBEAT_INTERVAL,
  WS_IDLE_TIMEOUT,
  FILE_RETENTION_DAYS,
  MAX_CACHE_MB,
  CACHE_CLEAN_MB,
  CACHE_TYPE,
  MAX_DOWNLOAD_CONCURRENCY,
  DL_FAIL_TTL,
  DL_MAX_RETRY,
  CACHE_LRU_WATERMARK,
  AUTO_CACHE_CELLULAR_DEFAULT,
  AUTO_CACHE_CELLULAR_MAX,
  SK_AUTO_CACHE_CELLULAR,
  DB_NAME
};

export default {
  MSG_TYPE,
  CONV_TYPE,
  CONV_SINGLE,
  CONV_GROUP,
  MSG_STATUS,
  WS_FRAME,
  GROUP_ROLE,
  GROUP_QR_PREFIX,
  RECALL_LIMIT_MS,
  WS_HEARTBEAT_INTERVAL,
  WS_IDLE_TIMEOUT,
  FILE_RETENTION_DAYS,
  MAX_CACHE_MB,
  CACHE_CLEAN_MB,
  CACHE_TYPE,
  MAX_DOWNLOAD_CONCURRENCY,
  DL_FAIL_TTL,
  DL_MAX_RETRY,
  CACHE_LRU_WATERMARK,
  AUTO_CACHE_CELLULAR_DEFAULT,
  AUTO_CACHE_CELLULAR_MAX,
  SK_AUTO_CACHE_CELLULAR,
  DB_NAME
};