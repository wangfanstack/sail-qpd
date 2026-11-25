# IM 实时通知与保活插件透传 接入方案

> 适用范围：当前 uni-app 工程（2601_MALL）IM 模块。
> 本文为**方案文档，不含实现代码**。配套规范见 `websocket-api-docs.md`（文档已更新，新增 `message_edited` 帧）。
> 关联已完成/待定需求：① 文档未接入帧的接入计划；② 保活插件通知透传统一（用户问题 1）；③ 语音通话通知文案归一化 + 微信对齐（上轮需求，本文件固化终态）；④ 消息通知的「展示合理性 + 扩展性」设计（本轮讨论，见 §6）。

---

## 0. 背景与范围

IM 实时通道有两条等价数据源，最终都喂给 `store/im.js` 同一套 handlers：

- **`ws.js`**：`uni.connectSocket` 路径（iOS / H5 / Android 前台未走原生时的兜底）。
- **`utils/im/android-keepalive.js`**：Android 原生 `KeepAlivePlugin` 路径。原生 `KeepAliveService` 维持 WS 长连 + 后台本地通知栏；前台时也复用同一 handlers。

两条路径的 `dispatch` 不完全一致，导致部分帧在一条路径接入、另一条缺失（见 §1.2 关键发现 2）。通知栏展示由原生 `KeepAlivePlugin.notifyWithUnread` 完成，当前透传了 `title / preview / sender / convType / avatar` 等字段——这些本可由原生从**共享本地 SQLite** 直接解析（见 §3）。

---

## 1. 文档 vs 当前代码 对照（文档已更新）

### 1.1 帧类型全量对照表

文档 §2.2 当前登记了如下帧（注：文档末行仍写“14 项即为全部”，但表格已多于 14 项，文档内部口径不一致，需修正）。逐帧与代码 `dispatch` 对照：

| # | 帧 type | 方向 | 文档章节 | `ws.js` 分发 | `android-keepalive` 分发 | 客户端处理状态 |
|---|---------|------|----------|--------------|--------------------------|----------------|
| 1 | `heartbeat` | C↔S | 2.2 | 客户端发 | 原生自理 | 已接入 |
| 2 | `heartbeat_ack` | S→C | 2.2 | ✅(PONG 无操作) | 原生自理 | 已接入 |
| 3 | `message` | S→C | 3.x | ✅ | ✅ | 已接入 |
| 4 | `message_ack` | S→C | 3.2 | ✅ | ✅ | 已接入 |
| 5 | `recall` | S→C | 3.3 | ✅ | ✅ | 已接入 |
| 6 | `read_receipt` | C↔S | 3.4 | ✅ | ✅ | 已接入 |
| 7 | `input_status` | C↔S | 3.7 | ✅注册 | ✅注册 | **半接入（处理器空转，无输入指示器 UI）** |
| 8 | `kick_out` | S→C | 3.13 | ✅ | ✅ | 已接入 |
| 9 | `system_notify` | S→C | 3.12 | ✅ | ✅ | **部分接入（仅 `friend_*`；群事件未处理）** |
| 10 | `message_edited` | S→C | 2.2（仅登记，**无详细章节**） | ❌ | ❌ | **未接入（新增帧）** |
| 11 | `ref_invalidated` | S→C | 3.5 | ❌ | ❌ | **未接入** |
| 12 | `profile_update` | S→C | 3.6 | ❌ | ❌ | **未接入** |
| 13 | `conversation_update` | S→C | 3.8 | ❌（缺 case） | ✅（有 case） | **仅原生路径接入，ws.js 缺失（前后台不一致）** |
| 14 | `sync` | S→C | 3.9 | ❌ | ❌ | **未接入** |
| 15 | `presence` | S→C | 3.10 | ❌ | ❌ | **未接入（需先 `POST /api/presence/subscribe`）** |
| 16 | `relation_chain_change` | S→C | 3.11 | ❌（缺 case） | ❌（缺 case） | **未接入（store 注册了 handler 但永不被路由 → 死处理器）** |
| 17 | `error` | S→C | 2.2 | ✅ | ✅ | 已接入 |

> 汇总：
> - **两条路径都完整接入**：`message / message_ack / recall / read_receipt / kick_out / error`（+ `heartbeat*` 原生自理）。
> - **仅原生路径接入**：`conversation_update`。
> - **完全未接入**：`message_edited / ref_invalidated / profile_update / sync / presence / relation_chain_change`（其中 `relation_chain_change` 在 store 注册了 handler 却无路由，属“伪接入”）。
> - **部分接入**：`system_notify`（好友链路 OK，群系统事件缺失）、`input_status`（handler 空转）。

### 1.2 关键发现

1. **`message_edited` 是新增帧**：文档 §2.2 新增登记，但既无详细章节也无客户端分发/handler。属本次文档更新带来的“新增未接入项”。
2. **`conversation_update` 前后台不一致**：`android-keepalive._dispatchAll` 有 `case 'conversation_update'` 并路由到 `handlers.conversationUpdate`；但 `ws.js` 的 `dispatch` 没有该 case。因此 iOS / H5 / Android 走 `uni.connectSocket` 时该帧被 `default` 丢弃——P0-6（会话列表增量刷新）在那些平台实际失效。
3. **`relation_chain_change` 是死处理器**：`store/im.js` 的 `ws.connect(handlers)` 里注册了 `relationChainChange`，但 `ws.js` 与 `android-keepalive.js` 的 `dispatch/_dispatchAll` 都无对应 case，永远到不了。
4. **原生 WS 仅把 `message` 帧交给 JS**：`android-keepalive.onMessage` 里 `type==='message'` 直送 `_handlers.message`，其余帧走 `_dispatchAll`；这与 `ws.js` 的分发矩阵需保持同步（建议抽成同一份帧路由表，见 §2 末）。
5. **`system_notify` 群事件缺口**：`onSystemNotify` 只处理 `friend_apply / friend_accepted / friend_rejected / friend_del`；群相关（`group_apply/accept/reject/invite/kicked/dismiss/mute/mute_all` 等）落 `else` 分支，不刷新会话/无 UI。且文档用 `friend_accepted`（§3.12 双端推送），代码匹配 `friend_accept`，存在命名漏接风险。

---

## 2. 帧接入方案（按优先级）

> 原则：每新增一种帧，**仅**增加 dispatch case + store handler；文本/展示一律走已有的 `utils/im/preview.js` 与 `call-record.js` 归一化函数，不另写分支。

### P0（数据正确性 / 体验）
- **`conversation_update`（§3.8）**：在 `ws.js` 的 `dispatch` 补 `WS_FRAME.CONV_UPDATE` 并 `case` 路由到 `h.conversationUpdate`（与原生路径对齐）；核对 `onConversationUpdate` 已覆盖“新消息/撤回/已读归零/置顶免打扰/删除”局部刷新。→ 修前后台不一致（关键发现 2）。
- **`relation_chain_change`（§3.11）**：补 `WS_FRAME` 常量 + `ws.js`/`android-keepalive` 两处 `dispatch` case，路由到已注册的 `h.relationChainChange`；按 `change_type`(friend_add/delete、block_add/remove、group_join/leave/dismiss) 刷新好友/黑名单/群成员缓存与会话。→ 修死处理器（关键发现 3）。
- **`system_notify` 群事件补全**：`onSystemNotify` 的 `switch` 增加群分支，复用现有“刷新会话/好友”逻辑；同时把 `friend_accept` 与文档 `friend_accepted` 对齐（双端推送）。

### P1
- **`ref_invalidated`（§3.5）**：新增帧常量 + handler，将引用了被撤回消息的气泡置为失效态（与 `recall` 配合，§3.3 联动）。
- **`profile_update`（§3.6）**：新增 handler，刷新本地好友/本人资料缓存（昵称、头像）。
- **`sync`（§3.9）**：按需接入多端同步触发帧，避免本端操作被其他端回推覆盖。
- **`message_edited`（§2.2 新增）**：待文档补齐详细章节（content 结构、编辑后内容如何下发、是否触发预览刷新）后再实现；当前先占位登记，避免后续漏接。

### P2
- **`presence`（§3.10）**：先接 `POST /api/presence/subscribe` 订阅，再在 `dispatch` 接 `presence` 帧刷新联系人在线徽标。
- **`input_status`（§3.7）**：要么实现“对方正在输入”指示器 UI，要么从 `handlers` 移除空 `typing` 处理器，避免误导。
- **统一帧路由表**（本轮固化具体设计，见 §2.3）：将 `ws.js` 与 `android-keepalive.js` 的两套 `dispatch` 合并为同一份 `frame.type → handler` 映射，从根上杜绝“一条路径接、一条漏”的回归。

### 2.3 统一帧路由表（具体设计，非落地代码）

> 现状核查（`ws.js` `dispatch` / `android-keepalive._dispatchAll`）已确认三处不一致：
> 1. `ws.js` 的 `dispatch` **缺 `conversation_update` case**（仅原生路径有）→ iOS/H5/Android 走 `uni.connectSocket` 时该帧被 `default` 丢弃，P0-6 会话增量刷新在那些平台失效；
> 2. `relation_chain_change` **两条路径都无 case**，但 `store/im.js` 注册了 `relationChainChange` handler → 死处理器；
> 3. `ws.js` 用 `WS_FRAME.*` 常量、`android-keepalive` 用**字面量字符串**（`'conversation_update'` 等），字符串散落两处易漂移；且 `WS_FRAME` 常量表本身缺这些项。

**设计目标**：两份 transport 共用同一张 `frame.type → handler` 映射；新增帧只改映射表 + store handler，两个 `dispatch` 函数零改动。

**1) 帧类型常量补全（单一字符串真相源）** — `constant.js` 的 `WS_FRAME` 补登记，杜绝字面量：
- `CONV_UPDATE:'conversation_update'` / `RELATION_CHAIN:'relation_chain_change'`；
- 预留（文档已登记、后续接入）：`MESSAGE_EDITED / REF_INVALIDATED / PROFILE_UPDATE / SYNC / PRESENCE`。

**2) 新建 `utils/im/frame-routes.js`**（路由表 + 单一分发函数，设计示意）：

```
// frame.type → { handler: store handler 名, payload: 'frame'|'data' }
export const FRAME_ROUTES = {
  [WS_FRAME.PUSH]:           { handler: 'message',             payload: 'frame' }, // 需顶层字段给 toMsg
  [WS_FRAME.ACK]:            { handler: 'ack',                payload: 'data'  },
  [WS_FRAME.RECALL]:         { handler: 'recall',             payload: 'data'  },
  [WS_FRAME.READ]:           { handler: 'read',               payload: 'data'  },
  [WS_FRAME.READ_ACK]:       { handler: 'read',               payload: 'data'  },
  [WS_FRAME.TYPING]:         { handler: 'typing',             payload: 'data'  },
  [WS_FRAME.SYSTEM_NOTIFY]:  { handler: 'system',             payload: 'data'  },
  [WS_FRAME.KICK_OUT]:       { handler: 'kick',               payload: 'data'  },
  [WS_FRAME.ERROR]:          { handler: 'error',              payload: 'data'  },
  [WS_FRAME.CONV_UPDATE]:    { handler: 'conversationUpdate', payload: 'data'  }, // 修漂移①
  [WS_FRAME.RELATION_CHAIN]: { handler: 'relationChainChange', payload: 'data'  }, // 修死处理器②
  // message_edited / ref_invalidated / ... 接入时加一行即可
};
export const HEARTBEAT_FRAMES = new Set([WS_FRAME.HEARTBEAT_PING, WS_FRAME.HEARTBEAT_PONG]);

export function routeFrame(frame, handlers) {
  const type = frame && frame.type;
  if (!type || HEARTBEAT_FRAMES.has(type)) return;       // 心跳仅刷新空闲计时
  const route = FRAME_ROUTES[type];
  if (!route) { if (DEBUG) console.warn('[IM] 未知帧被忽略:', type); return; } // 安全网：不再静默丢弃
  const h = handlers[route.handler];
  if (h) h(route.payload === 'frame' ? frame : (frame.data || frame));
}
```

**3) 两处 dispatch 收敛为同一函数（消除特殊分支）**：
- `ws.js`：`dispatch(frame)` 改为 `resetIdle(); routeFrame(frame, _handlers);`（删掉整段 switch）。
- `android-keepalive.js`：删掉 `onMessage` 里 `if (t==='message') … else _dispatchAll(frame)` 的特殊分支与 `_dispatchAll` 函数，直接 `routeFrame(frame, _handlers)`。
  - 原 android 把 `message` 单独 pre-route 是为防止 `conversation_update` 误进 `onReceiveMessage` 触发 markRead 死循环；统一后 `message→handler:'message'`、`conversation_update→handler:'conversationUpdate'` 天然不会误路由，特殊分支可干净删除。

**4) 顺带修复（无额外工作量）**：`conversation_update` 前后台不一致、`relation_chain_change` 死处理器复活、未知帧由静默丢弃改为 DEBUG 告警、字符串字面量漂移消除。

**5) 扩展性公式（核心收益）**：新增一种帧（如 `message_edited`）只改 3 处，`dispatch` 零改动：
- `constant.js`：`WS_FRAME.MESSAGE_EDITED = 'message_edited'`；
- `frame-routes.js`：`[WS_FRAME.MESSAGE_EDITED]: { handler: 'messageEdited', payload: 'data' }`；
- `store/im.js` handlers：`messageEdited: (p) => dispatch('onMessageEdited', p)`，并实现 `onMessageEdited`（写 store / 用 `preview.js` 产预览）。
- 与 §4「展示文本走 `preview.js`/`call-record.js`」形成双层扩展：transport 层 = 路由表一行，展示层 = 归一函数一个；新增类型时原生 `.aar` 与两个 `dispatch` 均无需改动。

**落地注意**：`message` 的 `payload:'frame'` 必须保留（`onReceiveMessage` 读帧顶层 `msg_id/seq/time`）；`routeFrame` 对未登记帧只告警不抛错（向下兼容旧 `.aar`）；回归测试点见 §5 步骤 4。

---

## 3. 保活插件统一透传方案（基于源码核查修订）

> 源码核查对象：`/Users/hozik/workspace/android/KeepAlivePlugin`（Android 原生 `.aar` 工程）。关键类：`KeepAliveNotification.java`、`KeepAliveService.java`、`KeepAliveContactCache.java`、`KeepAlivePlugin.java`。

### 3.0 源码核查结论（修正此前假设）

1. **共享 SQLite 已确认是同一份文件**：JS `constant.js:104` 定义 `DB_NAME='_doc/im_cache.db'`；原生 `KeepAliveContactCache.findDb` 精确匹配 `_doc/im_cache.db`（并兼容 `sqlite` 别名）。两端读的是同一份本地库，已验证，无需新建库。
2. **`notifyWithUnread`（JS 在线时的展示 sink）已是类型无关**：它只渲染 `convId/sender/preview/unread/convType/avatar`，按微信样式组装（群：`sender: preview`；单聊：`preview`；多条：`[N条]sender: preview`），**没有任何消息类型分支**。
3. **但 `KeepAliveService.onMessage`（JS 被冻结 / App 被杀时的兜底路径）包含类型相关、写死的硬编码逻辑**——这才是用户担心的“写死 / 新增类型要改插件”的真实所在：
   - `isCallRecordContent()` 按 `content.sub_type` / `notify_type` 硬判 `call_record` / `group_call_start`；
   - 自行拼通话预览文案：`"通话时长 mm:ss"`、`"发起群通话"`、`"通话记录"`（约 L472–502），**与 JS `call-record.js` 重复**；
   - `notifyIncomingCall()` 针对 `msg_type==9/10` 显示原生来电通知；
   - 仅在“昵称/头像/会话标题”上用了 `KeepAliveContactCache` 从库解析（L394/398/404）。
4. 结论：若本次把通话文案改成微信对齐（§4），**原生兜底路径仍会显示旧的硬编码文案**，必须同步改 `.aar`。这正是要统一的根因——问题不在 `notifyWithUnread`，而在 `KeepAliveService` 的兜底分支。

### 3.1 目标

- 两条路径（JS 在线 / 原生兜底）都收敛到同一个**类型无关**的信封 `NotifyEnvelope`；
- “类型 → 展示文案”的**唯一真相源只在 JS**（`preview.js` / `call-record.js`），原生零类型分支；
- 标题 / 头像 / 发送人昵称从共享 SQLite（`KeepAliveContactCache`）解析，不写死、不重复透传；
- **新增 / 调整消息类型或文案：只改 JS，原生 `.aar` 无需重新发版**。

### 3.2 统一信封 NotifyEnvelope（两条路径共用）

| 字段 | 必填 | 说明 | 原生如何得到展示值 |
|------|------|------|--------------------|
| `conv_id` | ✅ | 会话 id | 主键 |
| `sender_id` | 群聊必填 | 发送人 uid（裸 id 或 `user_` 前缀均可，原生 `stripPrefix` 已兼容） | 昵称：`KeepAliveContactCache.findNickname`（已实现，L394 同款） |
| `conv_type` | ✅ | `C2C` / `GROUP` | 决定“昵称: 内容”是否拼接 |
| `preview` | ✅ | 消息预览正文（**由 JS 单一组合，原生不感知类型**） | JS 在线时显式传入；原生兜底时从 `conversations` 库表读取（见 3.3） |
| `unread` | ✅ | 会话真实未读数（来自 `conversation_update`） | 直接用 |
| `avatar` | 选填 | 会话头像 URL | 有则优先；无则 `KeepAliveContactCache.findConvAvatar` 兜底（L404 同款） |
| `is_call` | 选填 | 是否来电（点击恢复通话页，非展示） | 原生目前无消费；保留接口，被杀场景降级为普通通知 |
| ~~`title`~~ | ❌移除 | — | 原生 `resolveTitle` → `sConvTitles`(JS 同步) → `KeepAliveContactCache.findConvTitle` 兜底 |
| ~~`sender`(昵称)~~ | ❌移除 | — | 改传 `sender_id`，原生解析 |
| ~~头像硬传~~ | ❌移除 | — | 改由 `findConvAvatar` 兜底 |

> 当前 JS-online 桥 `android-keepalive.notify(convId,title,preview,unread,sender,convType,avatar)` 传的是**昵称**而非 uid。统一后改为传 `sender_id`，原生在 `showConv` 用 `findNickname` 解析（与兜底路径一致），JS 不再自行取昵称。

### 3.3 根治“写死”的核心：预览文案持久化到库，原生兜底只读不拼

- JS 在 `onReceiveMessage` / `upsertMessageIntoConv` 处理每条消息时，**把统一 `preview`（含 `call_record`，由 `preview.js` / `call-record.js` 生成）写入 `conversations` 预览字段**。需确认：该字段存在；且当前对 `call_record` 的 `return` 跳过逻辑要补写预览（否则原生兜底看不到通话预览）。
- 原生 `KeepAliveService.onMessage`（JS 冻结分支）：**删除** `isCallRecordContent` / `notifyIncomingCall` / 硬编码通话文案（约 L344–412 整块），改为：
  1. 解析 `conv_id` / `sender_id` / `conv_type` / `unread`；
  2. `title ← findConvTitle`、`avatar ← findConvAvatar`、昵称在 `showConv` 内由 `findNickname(conv_id←sender_id)`；
  3. `preview ←` 读 `conversations` 库表（JS 已写好的统一预览）；读不到则兜底“收到一条新消息”；
  4. `mNotify.notifyWithUnread(envelope)`。
- 效果：原生兜底**完全类型无关**；微信对齐后的通话文案（§4）由 JS 一次写好进库，原生自动采用，**改文案不必动 `.aar`**；新增类型同理——JS 组合 preview 入库即生效。
- 边界：仅当“App 被杀且 `conversations` 该会话行尚未落库”的极端情况原生读不到 preview，降级为通用文案（可忽略）。

### 3.4 各端改动点（设计，非代码）

- **JS 桥 `android-keepalive.js`**：
  - `notify` 改为传 `{conv_id, sender_id, conv_type, preview, unread, avatar?}`；`setNotificationConv` 保留（title 快路径）。
  - 确保 `onReceiveMessage` 对 **`call_record` 也写 `conversations` 预览**（当前可能跳过）。
  - `notifySystem`（好友申请独立 channel）可一并收敛为同一信封 + `system:true` + 自定义 route（`conv_id="friend_apply"`）。
- **原生 `KeepAliveService.java`**（唯一需要改 `.aar` 且一次性去除类型分支之处）：
  - 删除类型相关块（`isCallRecordContent` / `notifyIncomingCall` / 硬编码通话文案），改为读库 preview + 缓存解析后调 `notifyWithUnread`。
  - 被杀场景的来电降级为普通通知“XX 发起了语音通话”（被杀无法自动接听，符合实际），产品上需确认可接受。
- **原生 `KeepAliveNotification.java`**：
  - `showConv` 中 `sender` 改为由 `findNickname(conv_id→sender_id)` 解析（去掉 JS 传昵称）；
  - `loadAvatarAsync` 在 `sConvAvatars` 为空时回退 `findConvAvatar`（与兜底一致）；
  - `notifyWithUnread` 接收 `sender_id` / `is_call`；`resolveTitle` 已有缓存回退，保持不变；
  - 删除 `notifyIncomingCall` 相关（来电在被杀场景降级为普通通知）。
- **（可选/长期）服务端下发 `preview`**：最彻底——服务端在 message 帧 / 离线推送里直接带 `preview`（服务端本就有 textMatrix）。若走此路，原生兜底连“读库”都不需要，彻底无类型逻辑。本期可先用 3.3 的“JS 写库”实现，不依赖服务端。

### 3.5 替代方案对比（修订）

| 方案 | 原生是否需随类型改动 | 头像/昵称来源 | 评价 |
|------|----------------------|--------------|------|
| A. 现状（JS 传 title/sender/avatar 昵称；原生兜底自己拼通话文案） | **是（兜底路径类型写死）** | JS 算好 + 兜底硬编码 | 改文案/加类型要改 `.aar`，否决 |
| B. 仅把 `notifyWithUnread` 做类型无关（前版误以为足够） | 否（仅 JS 在线路径） | 缓存解析 | **漏了原生兜底路径的硬编码**，未根治 |
| **C. 本方案（预览入库 + 原生兜底只读 + 信封统一 + 缓存解析标题/头像/昵称）** | **否（两条路径全类型无关）** | **原生从库解析** | **新增/改类型只动 JS** |
| D. 服务端下发 `preview`（最彻底） | 否 | 服务端组合 + 原生纯显示 | 最佳长期，但需服务端+文档配合 |

→ 采用 **方案 C（本期）**，D 列为长期。

---

## 4. 语音通话通知归一化（微信对齐，终态）

（上轮需求固化；本方案将“单聊严格对齐微信”作为终态。）

> 注意：原生 `KeepAliveService` 当前**硬编码**了通话预览文案（`"通话时长 mm:ss"` 等，§3.0-3）。本方案 §3.3 会删除这些硬编码、改由库里读取 JS 写好的统一预览，因此下面微信对齐后的通话文案在**原生兜底路径也会自动生效**，无需单独改 `.aar` 文案。

### 4.1 唯一归一化函数

`utils/im/call-record.js` 的 `renderCallContent(content, meUid, convType, opts)` 为**会话列表预览 / 聊天气泡 / 通知栏**三处共用唯一入口，避免三处各写文案：

- `opts.resolveName(uid)=>nickname`：由调用方注入昵称解析（好友备注 > 群昵称），**仅群聊使用**；
- `opts.forNotification`：本终态下**不再需要**（单聊文案不带名，见 §4.2），可移除；
- 新增 `isCallNotifyWorthy(content, meUid, convType)`：决定通知栏是否弹（见 §4.3）。

### 4.2 文案矩阵（严格微信：单聊不带昵称，昵称在标题）

- **单聊（content 不带名；昵称由会话标题/通知标题承载）**：

  | 场景 | 我为主叫(inviter=我) | 我为被叫 |
  |------|----------------------|----------|
  | 取消 | 你已取消 | 对方已取消 |
  | 拒绝 | 对方已拒绝 | 你已拒绝 |
  | 忙线 | 对方忙线中 | 你忙线中 |
  | 超时未接 | 对方未接听 | 未接听 |
  | 接通(dur>0) | 通话时长 mm:ss | 通话时长 mm:ss |
  | 接通(dur=0) | 通话未接通 | 通话未接通 |
  | 异常 | 通话异常结束 | 通话异常结束 |

- **群聊（带发起人昵称，因群标题是群名）**：`XX 发起了群语音通话` / `XX 取消了群语音通话` / `未接来电` / `通话时长 mm:ss（N 人未接通）`；`group_call_start` 仅作横幅、不弹通知栏。

### 4.3 通知栏与列表同源

- 列表预览、聊天气泡：直接 `renderCallContent(c, meUid, convType, { resolveName })`。
- 通知栏：`onReceiveMessage` 中通话 `call_record` 不再一律 `return`，改由 `isCallNotifyWorthy` 决策：
  - **已接通的正常通话不打扰**；
  - **仅** 未接通 / 对方取消 / 对方拒接 / 对方忙线 / 超时未接 / 通话异常 才弹；
  - 弹出的 `preview` 复用 `renderCallContent`（**不带名**，与列表一致）；昵称由通知标题（`notifyTitleOf` 已算好 `title`）承载。
- 接入 §3 统一信封后，通知栏调用只需传 `NotifyEnvelope{conv_id, sender_id, conv_type, preview, unread, is_call}`，标题/头像由原生从库解析。

### 4.4 涉及改动文件（终态落地时）

| 文件 | 改动 |
|------|------|
| `utils/im/call-record.js` | `renderCallContent` 单聊回退“你/对方”无昵称矩阵；群聊保留 `resolveName` 带名；`isCallNotifyWorthy` 决策 |
| `utils/im/preview.js` | 列表预览注入 `resolveName`（仅群聊生效） |
| `store/im.js` | `onReceiveMessage` 通话 `call_record` 改走 `isCallNotifyWorthy` + 同源 `renderCallContent`；后续改调 §3 信封 |
| `components/im/msg-bubble.vue` | 气泡注入 `resolveName`（仅群聊生效） |
| `utils/im/android-keepalive.js` | 通知调用收敛为 §3 `NotifyEnvelope`（去掉 title/sender/avatar 透传） |
| 原生 `KeepAlivePlugin.aar`（壳工程） | `notifyWithUnread` 收为信封消费 + 共享 SQLite 直读（§3.4） |

---

## 5. 实施顺序建议（修订）

> 原则：先保功能、后优化；transport / 展示双层扩展；原生 `.aar` 改动单独排期。

1. **保功能基线（阶段 0）**：`store/im.js` 现有弹窗决策、`call-record.js` 文案归一**不动**（§6.1）。
2. **收敛 JS 文本归一（§4）**：风险低、纯 JS，立即让列表/气泡/通知栏三处一致并微信对齐。
3. **修帧路由不一致（P0）**：`ws.js` 补 `conversation_update` / `relation_chain_change` case，补全 `system_notify` 群事件（§2 P0）。
4. **统一帧路由表（§2.3，本轮固化）**：抽 `frame-routes.js` + `routeFrame`，两份 `dispatch` 收敛为同一函数（§2.3）；顺带复活 `relation_chain_change`、消除前后台漂移。可独立于原生先行。
5. **保活插件透传统一（§3）**：JS 桥先改信封形态（向下兼容原生旧字段），原生侧再迭代为共享 SQLite 直读；需跨 JS / `.aar` 协同发版，单独排期。
6. **更合理展示（§6.3，阶段 4）**：前台非 IM 首页的 IM 新消息接 in-app banner（替代直接弹原生栏，零原生改动）；免打扰会话仅角标。
7. **收件箱 / 去重（§6.3，阶段 5，可选）**：`system_notify` / 公告类可回看，避免一闪而过丢失。
8. **P2 其余（`presence` / `input_status`）** 随后续迭代。
9. **长期**：服务端下发 `preview`（§3.4 方案 D）。

---

## 6. 消息通知的展示策略与扩展性（本轮讨论固化）

> 范围：仅 IM 实时通知的「展示合理性 + 扩展性」，不含商城其它业务弹窗。原则与 §2 / §3 / §4 一致：单一真相源在 JS、类型无关信封、统一路由表。

### 6.1 功能正确性基线（先确认不动的部分）
- `store/im.js` 的 `onReceiveMessage` 已有一套完整「是否弹 / 不弹」决策（自己发的、当前会话、前台在会话列表不弹；其余弹原生通知栏），功能正确，**本轮不改动**。
- 通话文案已归一到 `call-record.js`（`isCallNotifyWorthy` + `renderCallContent`），与 §4 终态一致，不改动。

### 6.2 扩展性设计（核心）
由本文已有机制保证，本轮固化：
1. **单一真相源在 JS**：列表预览 / 气泡 / 通知栏 / 未来 in-app banner 的文案都由 `preview.js` / `call-record.js` 生成，原生零类型分支；新增消息类型时展示层零改动。
2. **统一帧路由表（§2.3）**：`ws.js` 与 `android-keepalive.js` 合并为同一 `FRAME_ROUTES`，新增帧只改映射表 + store handler，`dispatch` 零改动。
3. **类型无关信封 `NotifyEnvelope`（§3.2 / §3.3）**：预览由 JS 写入共享 SQLite，原生兜底只读不拼；文案 / 类型调整只动 JS，`.aar` 不需重发。

> 扩展公式（双层）：transport 层扩展 = 路由表一行（§2.3）；展示层扩展 = `preview.js` 一个归一函数（§4）。新增消息 / 帧类型时，原生 `.aar` 与两个 `dispatch` 均无需改动。

### 6.3 更合理的展示（展示形态决策矩阵）
当前「前台非会话列表」直接弹原生通知栏，体验可更合理。建议按场景分级（对齐微信、且不依赖改 `.aar`）：

| 场景 | 展示形态 | 说明 |
|------|----------|------|
| 前台 + 在会话列表 | 仅列表实时更新 | 不弹，避免打扰 |
| 前台 + 在商城其它页 / 其它会话 | **in-app 顶部 banner（非阻断）** | 点击进会话；比直接弹原生栏更连贯、零原生改动 |
| 后台 / App 被杀 | 原生通知栏（`notifyWithUnread`，类型无关） | 现有路径，经 §3 改造后完全类型无关 |
| 自己发的 / 当前会话 | 不弹 | 已在看 |
| 免打扰会话 | 仅角标，不响铃不弹 banner | 不打扰 |
| @我 / 群@ / 重要 | banner 强提示 + 角标 | 比普通消息更突出 |
| 通话 | 已接通不打扰；未接通 / 取消 / 拒接 / 忙线 / 超时 / 异常才弹 | `isCallNotifyWorthy` 已落地 |

补充：
- **in-app 消息中心 / 收件箱**：`system_notify`、公告类（announce）等易错过信息可回看，避免一闪而过丢失。
- **去重 + 串行队列**：同会话同类型短时合并；多个通知排队，不叠罗汉。

### 6.4 待确认（拍板）点
1. 前台非 IM 首页的 IM 新消息：继续弹原生通知栏，还是改 in-app banner？（建议后者）
2. 免打扰会话：是否仅角标、不弹 banner？（建议是）
3. 是否需要 in-app 消息中心回看页？（公告 / `system_notify` 类强需要）
4. 是否把「统一帧路由表」重构纳入本轮？（建议是，扩展性根基，见 §5 步骤 4）
