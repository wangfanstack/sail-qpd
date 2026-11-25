# HiChat WebSocket API 文档

> 版本：V2.7 | 最后更新：2026-07-31 | 配套 JSON 规范：`websocket-api-docs.json`
>
> **V2.7 变更（迭代 C/D：消息可用性 + 关系链/多端）**：新增 3 个基础消息帧 —— `sync`（多端同步触发帧，连接建立后下发，见 3.9）、`presence`（在线状态变更帧，需订阅后推送，见 3.10）、`relation_chain_change`（关系链变更通知帧，好友/群成员关系变更实时下发，见 3.11）；2.2 帧类型一览表补充上述 3 项；目录同步更新。配套 HTTP 接口见 `client-api-docs.json`（`POST /api/message/delete`、`GET /api/message/search`、`GET /api/message/read-detail`、`POST /api/message/forward`、`POST /api/group/member-card`、`GET /api/relation/query`、`POST /api/relation/chain-change`、`GET /api/device/list`、`POST /api/device/kick`、`POST /api/presence/subscribe`、`GET /api/group/apply-list`）。
>
> **V2.6 变更**：补全 5.5 信令方向约束表；扩展 6.0 基础枚举（MessageType / ConversationType / UserOnlineStatus / CallDevice）；新增 6.1 通话信令 CallSignal 字段完整定义、6.2 CallMemberSnapshot；扩展 6.6 CallRecordContent 补充群聊统计字段 + 单聊/群聊全文案矩阵 textMatrix；6.7 GroupCallStartContent 文案修正为含 call_type 区分（语音/视频）；新增 6.8 CallActiveInfo 模型 + 横幅渲染规范；9.1 补 system/emoji 消息长度限制。
>
> **V2.5 变更**：新增 `conversation_update` 增量帧（3.8）及 `POST /api/conversation/setting` 写接口，落地 P0-6——会话列表项（新消息/撤回/已读/置顶免打扰/删除）实时增量推送，客户端无需全量轮询；并解除 3.7 中「`@我` 仅依赖拉列表」的临时限制。
>
> **V2.4 变更**：补录已实现但此前漏登记的 `ref_invalidated`（3.5）、`profile_update`（3.6）两个帧；新增 `@我` 未读标记服务端持久化说明（3.7）；修正 `msg_type` 枚举表、撤回落库字段、`online_status` 与 `call_signal` 两处不存在的帧类型描述。

---

## 目录

1. [连接建立](#1-连接建立)
2. [帧格式总览](#2-帧格式总览)
3. [基础消息帧](#3-基础消息帧)
   - 3.5 [引用失效（ref_invalidated）](#35-引用失效ref_invalidated) ← **补录**
   - 3.6 [用户资料变更（profile_update）](#36-用户资料变更profile_update) ← **补录**
   - 3.7 [@我 未读标记](#37-我-未读标记服务端持久化) ← **新增**
   - 3.9 [多端同步触发帧（sync）](#39-多端同步触发帧sync) ← **V2.7 新增**
   - 3.10 [在线状态变更帧（presence）](#310-在线状态变更帧presence) ← **V2.7 新增**
   - 3.11 [关系链变更通知帧（relation_chain_change）](#311-关系链变更通知帧relation_chain_change) ← **V2.7 新增**
4. [通话信令帧](#4-通话信令帧)
5. [通话信令交互流程](#5-通话信令交互流程) ← **新增**
   - 5.5 [信令方向约束](#55-信令方向约束) ← **V2.5 新增**
6. [数据模型](#6-数据模型)
   - 6.0 [基础枚举](#60-基础枚举)（MessageType / ConversationType / UserOnlineStatus / CallDevice）
   - 6.1 [通话信令帧（CallSignal）](#61-通话信令帧callsignal--msg_type-910)
   - 6.2 [通话成员快照（CallMemberSnapshot）](#62-通话成员快照callmembersnapshot)
   - 6.6 [通话记录系统消息（CallRecordContent）](#66-通话记录系统消息callrecordcontent) ← **V2.5 补全字段+文案矩阵**
   - 6.7 [群通话发起提示（GroupCallStartContent）](#67-群通话发起提示groupcallstartcontent)
   - 6.8 [通话激活信息（CallActiveInfo）](#68-通话激活信息callactiveinfo) ← **V2.5 新增**
7. [连接恢复与兜底策略](#7-连接恢复与兜底策略)
8. [错误处理](#8-错误处理)
9. [限制与约束](#9-限制与约束)

---

## 1. 连接建立

### 1.1 连接地址

```
ws://{host}:{port}/ws?token={access_token}
wss://{host}:{port}/ws?token={access_token}
```

### 1.2 认证方式

**首选：URL Query String**（推荐）

```
ws://localhost:8080/ws?token=eyJhbGciOiJIUzI1NiIs...
```

**备选：Header**

```
Authorization: Bearer eyJhbGciOiJIUzI1NiIs...
```

> 两种方式返回的登录用户身份等同。JWT 中携带 `tenant_id` 和 `user_id`，网关据此关联 WS 连接与租户/用户。

### 1.3 连接限制

| 限制项 | 值 |
|--------|-----|
| 单用户最大连接数（同租户） | 10 |
| WebSocket 消息体最大 | 64 KB |
| 心跳间隔（客户端→服务端） | 55 秒 |
| 空闲超时（无数据帧） | 120 秒 |
| 重连最小间隔 | 1 秒 |
| 重连最大间隔 | 30 秒 |

### 1.4 在线状态同步

- 连接建立时：`users.online_status → 1`
- 连接关闭时：`users.online_status → 0`
- 心跳丢失 120s → 触发被动离线清理

> ⚠️ **现状说明**：服务端**不存在** `online_status` 广播帧。上下线仅落库到 `users.online_status`，不会主动推送给好友或群成员。客户端如需展示他人在线状态，当前只能主动调用 `POST /api/user/online-status` 批量查询。
> 上下线实时推送（`presence` 帧 + 订阅接口）为后续规划项，见《接口与实时推送对标微信-功能完善清单与实施计划》P1-9。

---

## 2. 帧格式总览

### 2.1 通用帧结构

```json
{
  "type": "帧类型",
  "data": {},
  "time": 1690000000000,
  "seq": 12345
}
```

| 字段 | 类型 | 说明 |
|------|------|------|
| `type` | string | 帧类型（见下方类型表） |
| `data` | object | 载荷内容，依 type 不同 |
| `time` | int64 | 服务端毫秒时间戳 |
| `seq` | int64 | 帧序号（部分帧类型携带） |

### 2.2 帧类型一览

| type | 方向 | 说明 |
|------|------|------|
| `heartbeat` | C ↔ S | 心跳帧 |
| `heartbeat_ack` | S → C | 心跳应答（服务端收到后立即返回） |
| `message` | S → C | 消息/信令推送帧（msg_type=1~6 普通消息，msg_type=9/10 通话信令） |
| `message_ack` | S → C | 消息发送回执（返回 msg_id + seq） |
| `recall` | S → C | 消息撤回通知 |
| `read_receipt` | C ↔ S | 已读回执（客户端发送 → 服务端广播） |
| `input_status` | C → S / S → C | 输入状态（对方正在输入…） |
| `kick_out` | S → C | 多端互踢/管理员踢出 |
| `system_notify` | S → C | 系统通知（好友申请/群组事件等）。好友同意后 `friend_accepted` 向申请人与同意方**双端**推送，详见 3.12 |
| `message_edited` | S → C | 消息已编辑通知 |
| `ref_invalidated` | S → C | 引用失效通知（被引用的消息已撤回） |
| `profile_update` | S → C | 用户资料变更（S2S 同步后无感下发给本人在线连接） |
| `conversation_update` | S → C | 会话列表项增量更新（新消息/撤回/已读/置顶免打扰/删除，局部刷新无需重拉全量） |
| `sync` | S → C | 多端同步触发帧（客户端连接建立后下发，提示本地增量同步） |
| `presence` | S → C | 在线状态变更（需经 `POST /api/presence/subscribe` 订阅后推送） |
| `relation_chain_change` | S → C | 关系链变更通知（好友增删、群成员变更等） |
| `error` | S → C | 服务端错误回传 |

> 📌 **帧类型全集以 `app/gateway/server.go` 的 `FrameType*` 常量为准**，上表 14 项即为全部。
> 说明两点易混淆处：
> 1. **不存在独立的 `call_signal` 帧类型**。通话信令复用 `type="message"`，通过 `data.msg_type=9/10` 区分（`buildCallSignalFrame()` 中 `Type: gateway.FrameTypeMessage`）。文档第 4 章沿用「通话信令帧」作为**逻辑概念名**，便于与普通消息区分描述，实际线上帧的 `type` 字段值恒为 `message`。
> 2. **不存在 `online_status` 帧**，见 1.4 节说明。

### 2.3 帧序号机制

- `message` / `message_ack` 帧携带全局递增的 `seq`
- 客户端持久化已收到的最新 `seq`，用于断线重连后的增量同步
- `seq` 单调递增，不能用于判断时间顺序（用 `data.ts` 排序）
- 通话信令虽复用 `message` 帧，但**不入库、不占用消息 seq**，客户端不得用信令帧更新本地 seq 水位

---

## 3. 基础消息帧

### 3.1 消息类型（msg_type）

> 权威定义：`model/message.go` 的 `MsgType*` 常量，与 `client-api-docs.json` 保持一致。

| msg_type | 名称 | 说明 | 是否入库 |
|----------|------|------|----------|
| 1 | 文字消息 | 纯文本，≤5000 字符 | ✅ |
| 2 | 系统表情 | content 为表情标识码 | ✅ |
| 3 | 图片消息 | content 为图片 URL | ✅ |
| 4 | 语音消息 | content 为语音 URL + 时长 | ✅ |
| 5 | 文件消息 | content 为文件 URL + 文件名/大小 | ✅ |
| 6 | 系统消息 | 会话内系统通知（入群/退群/改名/通话记录等） | ✅ |
| 7 | 视频消息 | content 为视频 URL + 缩略图 | ✅ |
| 8 | 短视频消息 | content 为短视频 URL | ✅ |
| 9 | **视频通话信令** | 不入库，仅实时推送 | ❌ |
| 10 | **语音通话信令** | 不入库，仅实时推送 | ❌ |

> ⚠️ **媒体消息现状**：2~5、7、8 类消息的 `content` 需由客户端**自行直传对象存储**后填入 URL，服务端目前**没有提供任何上传接口**（`/api/media/*` 尚未实现，`client-api-docs.json` 中错误码 60000/60001/60002 为预留、当前不会返回）。服务端不校验 URL 可达性与文件大小。

### 3.2 消息发送与接收（msg_type 1~8）

```
客户端                      服务端                     对端客户端
  |                           |                           |
  |-- POST /api/message/send ->|                           |
  |                           | 持久化到 messages 表        |
  |                           |-- WS message (type=message) ->|  ← 实时推送
  |<-- HTTP 200 (msg_id, seq) |                           |
  |<-- WS message_ack ---------|                           |  ← 发送回执
  |                           |                           |
  |                           |<-- WS read_receipt --------|  ← 对端已读
  |<-- WS read_receipt --------|                           |
```

### 3.3 消息撤回

- 发送方 → HTTP POST `/api/message/recall`
- 服务端 → WS push `{type: "recall", data: {msg_id, conv_type, conv_id, ...}}`
- 撤回窗口：由服务端配置 `Message.RecallWindow` 控制，默认 120 秒
- 撤回后该消息标记为 `messages.is_recalled = 1`（**不是** `status=2`），历史列表中以「消息已撤回」占位呈现
- 若被撤回的消息是会话最后一条，服务端会同步刷新会话预览（`last_msg_content`），并在 recall 帧中回传新的预览内容
- **联动帧**：撤回还会触发 `ref_invalidated`，通知所有引用了这条消息的气泡将引用块置为失效态，详见 3.5

### 3.4 输入状态

```
客户端 A 开始输入:
  → WS: {type: "input_status", data: {conv_type, conv_id, status: 1}}
  → 服务端广播给 B: {type: "input_status", data: {user_id: "A", status: 1}}

客户端 A 停止输入:
  → WS: {type: "input_status", data: {conv_type, conv_id, status: 0}}
  → 服务端广播给 B: {type: "input_status", data: {user_id: "A", status: 0}}
```

> 仅支持单聊。群聊「某某正在输入」暂未实现。

### 3.5 引用失效（ref_invalidated）

当一条消息被撤回时，除 `recall` 帧外，服务端还会查出所有**引用了该消息且自身未被撤回**的消息，向其所在会话的参与方逐条推送 `ref_invalidated`。

由于发送时强制校验「引用消息与被引用消息必须同属一个会话」，引用方与被引用方恒在同一会话，因此按会话参与方投递即可完整覆盖。

**帧示例**

```json
{
  "type": "ref_invalidated",
  "data": {
    "ref_msg_id": "msg_abc123456",
    "quoted_msg_id": "msg_abc123999",
    "conversation_id": "conv_abc123456"
  },
  "time": 1690000000650
}
```

| 字段 | 说明 |
|------|------|
| `ref_msg_id` | 被撤回的原消息 ID（即引用链的目标，等同 recall 帧的 `msg_id`） |
| `quoted_msg_id` | 引用了该原消息的那条消息的 msg_id，客户端据此定位需要更新的气泡 |
| `conversation_id` | 引用方消息所属会话 ID |

**客户端处理**

1. 按 `quoted_msg_id` 定位聊天窗口中的气泡，把它的**引用块**渲染为「引用的消息已被撤回」失效态（灰显、去掉点击跳转），**不要删除引用方消息本身**
2. 一条消息被 N 条消息引用时会收到 N 帧，逐帧处理
3. 该会话未打开时可仅更新本地缓存，下次进入直接呈现失效态
4. `recall` 与 `ref_invalidated` 相互独立，需同时处理：前者处理被撤回消息本体，后者处理引用它的其他消息

代码位置：`app/gateway/server.go FrameTypeRefInvalidated` + `service/message_service.go pushRefInvalidated()`

### 3.6 用户资料变更（profile_update）

商户通过 S2S 接口 `POST /merchant/sync-user-profile` 同步用户昵称/头像/手机号后，服务端向**该用户本人**的所有在线连接下发本帧，使客户端免退出重登即可刷新本地资料。

**帧示例**

```json
{
  "type": "profile_update",
  "data": {
    "user_id": "1001",
    "nickname": "张三（新）",
    "avatar_url": "https://cdn.example.com/avatars/u1_v2.jpg",
    "version": 7
  },
  "time": 1690000000800
}
```

| 字段 | 说明 |
|------|------|
| `user_id` | 资料发生变更的用户 ID |
| `nickname` | 变更后的昵称；本次未变更时**不下发该字段**（omitempty） |
| `avatar_url` | 变更后的头像 URL；本次未变更时不下发 |
| `phone` | 变更后的手机号；本次未变更时不下发 |
| `version` | 服务端资料版本号，单调递增 |

**客户端处理**

1. **增量合并**：帧内只包含本次变更的字段，必须做「字段存在才覆盖」的合并更新，**不可用整帧替换**本地资料对象，否则未下发的字段会被清空
2. **按 version 幂等**：仅当收到的 `version` **大于**本地已保存的 version 时才应用，否则丢弃，以规避多端乱序或重复投递导致的资料回退

**投递范围与限制**

- 仅在同步真正生效（`applied=true`）时推送
- 接收方**仅为资料变更者本人的全部在线端**，不广播给好友或群成员；他人侧的昵称/头像刷新依赖主动拉取
- 投递复用 `deliverRealtime`（本实例直推 + Redis Pub/Sub 跨实例），用户不在线时静默丢弃，**不入离线队列**

代码位置：`app/gateway/server.go ProfileUpdateFrame` + `service/user_service.go pushProfileUpdate()`

### 3.7 @我 未读标记（服务端持久化）

群聊消息 @ 到某成员（含管理员 @全体）时，服务端会在该成员的会话参与记录上打持久化标记，用于会话列表展示「[有人@我]」并支持定位跳转。

| 环节 | 说明 |
|------|------|
| 存储 | `conversation_participants.at_me` / `at_me_msg_id` / `at_me_seq` |
| 写入时机 | 群消息 @提及成员时逐个打标（在线、离线成员一视同仁）。**已存在未读标记时不覆盖**，从而始终保留「最早一条未读 @我 消息」作为定位点，与微信行为一致 |
| 清除时机 | `POST /api/message/read` 推进已读游标且 `at_me_seq <= last_read_seq` 时自动清除；删除会话、清空会话消息时一并清除。仅部分已读、@我 消息仍在未读区间时标记**保留** |
| 读取方式 | `GET /api/conversation/list` → `ConversationInfo.at_me` / `at_me_msg_id`（`unread_count` 为 0 时服务端强制不返回 at_me，防御历史脏数据） |

**客户端处理**

1. 收到群聊 `message` 帧且 `is_at_all=true` 或 `mentioned_user_ids` 含本人 → 先本地置位角标
2. 冷启动/重装后从会话列表接口恢复角标，用 `at_me_msg_id` 支持点击跳转定位
3. 角标清除**交由服务端在已读时完成**，客户端不应仅做本地清除，否则多端状态会不一致

**当前限制已解除**：自 V2.5 起，`at_me` 变化已通过 `conversation_update` 增量帧主动推送（群聊 `message` 帧内 `is_at_all=true` 或 `mentioned_user_ids` 含本人即触发），客户端无需轮询会话列表即可实时刷新角标。详见 3.8。

代码位置：`service/message_service.go markAtMeBatch() / clearAtMe()`，由 `service/group_service.go storeGroupOfflineMessages()` 调用

---

### 3.9 多端同步触发帧（sync）← **V2.7 新增**

连接建立（鉴权成功）后，服务端向该连接下发 `sync` 帧，提示客户端进行本地增量同步（拉取会话列表、未读等），解决多端数据不一致与冷启动收敛问题。本帧**不携带业务数据**，仅作「去同步一下」的指令，避免为每个状态字段单独设计增量帧。对齐微信「其他设备修改后本机弹确认/刷新」的多端一致性体验。

**帧示例**

```json
{
  "type": "sync",
  "data": {
    "trigger": "connect",
    "server_time": 1690000000500
  },
  "time": 1690000000500
}
```

**字段说明**

| 字段 | 说明 |
|------|------|
| `trigger` | 触发原因，当前枚举仅 `connect`（连接建立：首次握手/断线重连） |
| `server_time` | 服务端下发时间（毫秒），可用于校时或去重 |

**客户端处理**

1. 收到 `sync` 帧后，在空闲时调用 `GET /api/conversation/list`、`GET /api/conversation/unread-total` 等接口刷新本地状态，使多端视图一致
2. `sync` 帧不是数据载荷帧，应忽略其 `data` 或仅作触发条件；具体数据以 HTTP 拉取结果为准
3. 对同一次 `connect` 触发做幂等（避免重连风暴下重复拉取）

> 后续可在置顶/免打扰/资料等状态被「其他端」修改且不适合细粒度增量帧时，复用本帧广播给同用户其余在线端。

代码位置：`app/gateway/server.go FrameTypeSync="sync"` + 连接建立后由 `sendSyncFrame()` 推送 `trigger=connect`

### 3.10 在线状态变更帧（presence）← **V2.7 新增**

用户在线/离线状态变化经 `POST /api/presence/subscribe` 订阅后，服务端向订阅方推送 `presence` 帧，用于刷新联系人列表在线徽标。仅推送**已订阅**目标的状态变化，服务端不主动广播全员；状态来源为 `users.online_status`（连接建立置 1、断开置 0）。

**帧示例**

```json
{
  "type": "presence",
  "data": {
    "target_type": "user",
    "target_id": "1005",
    "user_id": "1005",
    "online": true,
    "device_platform": "ios",
    "time": 1690000000600
  },
  "time": 1690000000600
}
```

**字段说明**

| 字段 | 说明 |
|------|------|
| `target_type` | 订阅维度：`user`=单用户 / `group`=群内成员 |
| `target_id` | 用户 ID 或群 ID（依 `target_type`） |
| `user_id` | 状态变化的用户 ID（`group` 订阅时为目标成员） |
| `online` | `true`=上线 / `false`=下线 |
| `device_platform` | 触发本次状态的设备平台（可选） |
| `time` | 状态变更时间（ms） |

**订阅与推送约束**

- 仅推送已订阅目标的状态变化，未订阅不投递；订阅关系由 `POST /api/presence/subscribe` 维护
- 状态变化经 `service/user_service.go SetUserOnline`（集成上下线钩子）在登录/登出/心跳超时切换时触发
- 好友/群成员维度默认不自动订阅，需客户端显式订阅

代码位置：`app/gateway/server.go FrameTypePresence="presence"`（由 `user_service` 钩子经 gateway 按订阅关系投递）

### 3.11 关系链变更通知帧（relation_chain_change）← **V2.7 新增**

好友/拉黑/群成员关系变更后，服务端向相关用户推送 `relation_chain_change` 帧，提示客户端增量刷新关系缓存、好友列表、会话列表。由 `friend_service` / `group_service` 的变更方法内部触发。

**帧示例**

```json
{
  "type": "relation_chain_change",
  "data": {
    "change_type": "friend_add",
    "target_user_id": "1005",
    "operator_id": "1003"
  },
  "time": 1690000000700
}
```

**字段说明**

| 字段 | 说明 |
|------|------|
| `change_type` | 变更类型：`friend_add` / `friend_delete` / `block_add` / `block_remove` / `group_join` / `group_leave` / `group_dismiss` |
| `target_user_id` | 关系变化的对方用户 ID |
| `operator_id` | 发起变更的用户 ID |
| `group_id` | 群相关变更时的群 ID；好友/拉黑事件时为 `""` |

**客户端处理**

1. `friend_add` / `friend_delete` → 增量刷新好友列表与好友会话（add 后好友列表需补拉）
2. `block_add` / `block_remove` → 更新黑名单态，移除/恢复会话
3. `group_join` / `group_leave` / `group_dismiss` → 若为本人所在群，刷新群成员列表；leave/dismiss 后移除会话
4. 该帧与 `system_notify`（群系统事件）互补：`relation_chain_change` 偏重「关系数据侧」变更，`system_notify` 偏重「提示文案侧」通知，二者可并存

代码位置：`app/gateway/server.go FrameTypeRelationChainChange="relation_chain_change"`（由 `friend_service` / `group_service` 在关系变更后触发）

---

### 3.12 好友申请同意事件（friend_accepted）← **双端推送**

好友申请被对方同意后，服务端通过 `system_notify` 帧 `action="friend_accepted"` 向**申请人与同意方双端**分别推送确认通知，使双方都能即时弹出「已成为好友」提示并展示对方资料，避免同意方只能靠列表刷新被动感知。

**触发时机**：`POST /api/friend/accept` 事务内双向好友关系落库、**单聊会话（`conversations`）与双向 `conversation_participants` 预建**、申请状态置为 `accepted` 全部成功后（三者同一事务，原子一致）。会话 ID 由双方用户 ID 确定性生成（`single_{较小ID}_{较大ID}`），重复同意时幂等不会重建。

**推送设计**

| 接收端 | content（文案） | data 载荷 | 离线兜底 |
|--------|----------------|-----------|---------|
| 申请人 `from_user_id` | `对方已通过你的好友申请` | `{user_id: 同意方ID, nickname, avatar_url, conversation_id}` | `GET /api/friend/pending` 轮询 + `OfflineNotification` 落库 |
| 同意方 `to_user_id` | `你和 {对方昵称} 已成为好友`（昵称空时兜底为对方 user_id） | `{user_id: 申请人ID, nickname, avatar_url, conversation_id}` | `OfflineNotification` 落库 |

> `conversation_id` 为预建的单聊会话 ID。好友通过后该会话已存在且双方均为参与方，客户端可直接凭此 ID 将新会话注入会话列表并跳转进入，**无需任一方先发消息**。

**同意方视角帧示例**

```json
{
  "type": "system_notify",
  "data": {
    "action": "friend_accepted",
    "content": "你和 张三 已成为好友",
    "data": "{\"user_id\":\"1001\",\"nickname\":\"张三\",\"avatar_url\":\"https://cdn.example.com/avatars/u1.jpg\",\"conversation_id\":\"single_1001_1002\"}"
  },
  "time": 1690000000601
}
```

**客户端处理**

1. 收到 `friend_accepted` 后，按 `data.user_id` 判断是对方（非本人）即展示「已成为好友」提示，并刷新好友列表；同时取 `data.conversation_id` 将新会话项（含对方资料）注入会话列表首项，使会话立即可见并可点击进入
2. 与 `relation_chain_change(friend_add)` 互补：前者偏重「提示文案 + 对方资料 + 会话 ID」，后者偏重「关系数据刷新指令」，两端都应处理；若 `conversation_id` 缺失（服务端旧版本），则退化为本地重新拉取 `GET /api/conversation/list` 自行发现会话

代码位置：`service/friend_service.go AcceptFriendRequest()`（复用 `buildFriendNotifyFrame` + `deliverRealtime` + `SaveIfOffline`）

---

### 3.13 群创建 / 成员加入通知（group_create / group_join / group_join_self）← **新增**

首次创建群聊或邀请成员入群后，服务端预建**群会话**（`conversations` 记录 + 各成员 `conversation_participants`），并推送系统通知与 `conversation_update` 增量帧，保证每位群成员的对话列表**立即展示该群**、且新成员清楚"自己已入群 + 群里有谁"。

**预建会话规则**

| 时机 | 操作 | 一致性 |
|------|------|--------|
| `POST /api/group/create` | 事务内创建 `conversations`（`conversation_id=group_<group_id>`、`type=group`、`conv_seq=1`，须 > 参与者 `clear_seq=0` 才会计入会话列表）并 `EnsureParticipants(群主)` | 与 `groups`/`group_members` 同事务，原子一致 |
| `InviteMember` / 入群审批通过 | `addMemberTx` 内 `EnsureParticipants(新成员)`，幂等（已存在则跳过） | 与 `group_members` 同事务 |

**推送设计**

| action | 接收端 | data 载荷 | 说明 |
|--------|--------|-----------|------|
| `group_create` | 群主 | `{conversation_id, group_name, member_count, member_user_ids}` | 创建即通知，群主会话列表立即出现该群 |
| `group_join` | 除新成员外的群成员 | `{conversation_id, group_name, member_count, member_user_ids}` | 老成员感知名单变化 |
| `group_join_self` | 新成员本人 | `{conversation_id, group_name, member_count, member_user_ids}` | 新成员知晓"已加入 + 群里有谁"，据此展示群会话 |

同时：
- `relation_chain_change(group_join)` 照常推送（关系数据侧刷新）
- `conversation_update` 增量帧推送：群创建后给群主、成员加入后给新成员（老成员暂不推，靠群消息/列表刷新兜底）

**客户端处理**

1. 收到 `group_join_self` / `group_create` 后，取 `data.conversation_id` + `group_name` 将群会话项注入会话列表首项（`member_user_ids` 可作群成员列表展示），无需等第一条群消息
2. 收到 `conversation_update` 后按既有约定局部刷新会话列表
3. 若 `conversation_id` 缺失（服务端旧版本），退化本地拉取 `GET /api/conversation/list` 自行发现会话

代码位置：`service/group_service.go CreateGroup()` / `addMemberToGroup()`（复用 `buildGroupSystemNotify` + `deliverRealtime` + `pushConversationUpdate`）

---

### 3.8 会话列表增量更新（conversation_update）← **新增**

对标题 P0-6 落地：客户端此前只能靠 `GET /api/conversation/list` 全量轮询来感知会话列表变化（新消息 / 撤回 / 已读归零 / 置顶免打扰 / 删除）。现新增 `conversation_update` 增量帧，任何会改变会话列表项的操作都会实时下发给**该用户自身**的所有在线连接，实现局部刷新、对齐微信体验。

| 环节 | 说明 |
|------|------|
| 帧定义 | `app/gateway/server.go` → `FrameTypeConversationUpdate = "conversation_update"` |
| 构建/推送 | `service/message_service.go` → `buildConversationUpdate()` / `pushConversationUpdate()`（仅下发增量字段，target_name/avatar 由客户端本地已有项补全） |
| 未读数一致性 | `buildConversationUpdate` 的 `unread_count` 与全量拉取严格一致（`conv_seq > last_read_seq` 且 `> clear_seq` 且未物理删除），避免实时值与全量值冲突 |
| 触发器 | ①单聊 `SendMessage` 推收发双方；②群聊 `sendGroupMessageCore` 推发送者自身 + 在线成员；③`RecallMessage` 推全部参与方（含撤回发起方）；④`MarkAsRead` 推本人多端（未读归零）；⑤`DeleteConversation` 推 `deleted=true`；⑥`ClearConversationMessages` / `ClearSingleChatMessagesByFriend` 推未读归零；⑦`SetConversationSetting` 推置顶/免打扰变化 |
| 写接口 | `POST /api/conversation/setting` 设置 is_top / is_muted（用户级，不传字段表示不修改），详见 client-api-docs.json |
| 多端同步 | 推送给用户自身全部在线连接，天然实现多端会话列表一致，无需客户端自行轮询 |

**帧 `data` 字段**

| 字段 | 类型 | 说明 |
|------|------|------|
| `conversation_id` | string | 会话ID |
| `last_msg_content` | string | 最后一条消息摘要（撤回后为「撤回了一条消息」预览） |
| `last_msg_time` | int64 | 最后一条消息时间(毫秒) |
| `last_msg_sender` | string | 最后一条消息发言者用户ID。群聊可区分具体成员；单聊为对方ID；通话系统消息（`msg_type=6`）由发起方入库，返回其真实用户ID（可展示「张三：发起了群语音通话」）；仅纯服务端系统行为（如撤回后预览变更）无真实发言者时为 `""` 空串 |
| `unread_count` | int64 | 该用户在此会话的未读消息数 |
| `is_top` | bool | 是否置顶（对应 `conversation_participants.is_pinned`） |
| `is_muted` | bool | 是否免打扰 |
| `at_me` | bool | 是否存在未读 @我（群聊有效），仅在存在未读时为真 |
| `at_me_msg_id` | string | 最早一条未读 @我 消息的 msg_id，供定位跳转 |
| `deleted` | bool | `true` 时客户端应移除该项；`false` 按其余字段增量刷新 |

**客户端处理**：本帧为增量下发，按 `conversation_id` 定位本地会话项做字段级合并（覆盖 `last_msg_content`/`last_msg_time`/`last_msg_sender`/`unread_count`/`is_top`/`is_muted`/`at_me`/`at_me_msg_id`）；本地无该项则忽略或按需重建；`deleted=true` 直接移除项（或调全量拉取兜底）。帧内不含 target_name/avatar，保留项由本地补全。

**示例**
```json
{
  "type": "conversation_update",
  "data": {
    "conversation_id": "conv_abc123456",
    "last_msg_content": "在吗？",
    "last_msg_time": 1690000000900,
    "last_msg_sender": "1001",
    "unread_count": 2,
    "is_top": false,
    "is_muted": false,
    "at_me": false,
    "at_me_msg_id": "",
    "deleted": false
  },
  "time": 1690000000950
}
```

---

## 4. 通话信令帧

> 📌 **本节为 V2.2 新增内容**，对应 `websocket-api-docs.json` 中 `x-frame-types.call_signal` 及 `x-call-signal-flows` 章节。
>
> ⚠️ 「通话信令帧」是**逻辑概念名**，线上并不存在 `type="call_signal"` 的帧。实际帧的 `type` 恒为 `message`，通过 `data.msg_type=9/10` 区分，详见 2.2 与 4.7。

### 4.1 核心设计原则

1. **服务端是唯一状态权威**：客户端通过 HTTP REST API 发起意图（invite/accept/hangup），服务端完成状态机转换后通过 WS 推送事实信令给所有相关方
2. **msg_type=9/10 不入库**：通话信令为实时推送帧，不写入 messages 表，不参与离线补推。离线用户需通过 `GET /api/call/active` 轮询兜底
3. **TRTC 仅负责媒体层**：信令层完全由自建 WS 网关承载，TRTC 只负责音视频流的传输
4. **Redis 跨实例路由**：多实例部署下，`PushCallSignal()` → `RedisBus.Publish` 将信令投递到对应实例的本地网关 `deliverRealtime()`

### 4.2 数据通路

```
客户端 HTTP     →  CallController     →  CallService (状态机 + DB 落盘)
                                              │
                                PushCallSignal()
                                              │
                        ┌─────────────────────┼─────────────────────┐
                        ▼                                           ▼
                deliverRealtime()                        push.RedisBus.Publish()
               (本实例在线用户)                           (跨实例 → 目标实例
                        │                                  deliverRealtime())
                        ▼
                buildCallSignalFrame()
                        │
        Frame { type: "message", data: CallSignal }
                        │
                ws.WriteJSON(frame)  →  客户端
```

### 4.3 帧类型

**复用 `type: "message"`**，通过 `data.msg_type` 区分：

- `msg_type = 9`：视频通话信令（MsgTypeVideoCall）
- `msg_type = 10`：语音通话信令（MsgTypeVoiceCall）

**帧方向：S → C（仅服务端推送）**
- 客户端不得通过 WS 发送 call_signal 帧
- 所有通话意图必须通过 HTTP REST API 发起（POST /api/call/*）
- 消息发送管道 `validateMessage()` 拦截 msg_type=9/10 的 C→S 发送

### 4.4 CallSignal 数据结构

```json
{
  "type": "message",
  "data": {
    "msg_type": 9,
    "call_id": "call_abc123456",
    "room_id": 10001,
    "action": "invite",
    "call_type": 2,
    "conv_type": 1,
    "conv_id": "single_userA_userB",
    "inviter": "userA",
    "invitees": ["userB"],
    "actor": "userA",
    "device": "ios",
    "members": [],
    "reason": "",
    "duration": 0,
    "ts": 1690000000000
  },
  "seq": 12346,
  "time": 1690000000000
}
```

| 字段 | 类型 | 说明 |
|------|------|------|
| `msg_type` | int8 | 9=视频通话信令 / 10=语音通话信令 |
| `call_id` | string(64) | 通话唯一ID（服务端生成，群通话复用） |
| `room_id` | uint32 | TRTC 数字房间号（Redis INCR 全局发号） |
| `action` | string | 信令动作，见 [4.5 信令动作枚举](#45-信令动作枚举) |
| `call_type` | int8 | 1=语音 / 2=视频 |
| `conv_type` | int8 | 1=单聊 / 2=群聊 |
| `conv_id` | string | 会话ID：`single_<a>_<b>` 或 `group_<gid>` |
| `inviter` | string | 发起方 user_id |
| `invitees` | string[] | 被邀请人 user_id 列表（invite 帧） |
| `actor` | string | 触发本信令的 user_id |
| `device` | string | actor 设备类型：ios / android / web / pc |
| `members` | CallMember[] | 成员状态快照（member_update 帧） |
| `reason` | string | 结束原因（end 帧） |
| `duration` | int | 通话时长秒数（end 帧） |
| `ts` | int64 | 服务端毫秒时间戳，客户端按序处理 |

### 4.5 信令动作枚举

| action | 触发方式 | 推送对象 | 说明 |
|--------|---------|---------|------|
| `invite` | POST /api/call/invite | 被邀请人 | 发起邀请。客户端应振铃/弹窗/播放提示音 |
| `cancel` | POST /api/call/cancel | 所有 ringing 被叫 | 发起方取消邀请。关闭弹窗、显示「对方已取消」 |
| `accept` | POST /api/call/accept | 发起方 + 其他被叫端 | 接听。发起方进入 TRTC 房间，其他端关闭弹窗 |
| `reject` | POST /api/call/reject | 发起方 + 群聊其他成员 | 拒接 |
| `busy` | 自动（Invite 查重） | 发起方 | 被叫忙线。被叫已在另一通话中，服务端自动拒绝 |
| `timeout` | 自动（ScanCallTimeouts） | 发起方 + 所有 ringing 被叫 | 振铃超时（45s 无人接听）。显示「无人接听」 |
| `end` | hangup/cancel/reject/timeout | 所有当前参与方 | 通话结束，携带 reason + duration。退出 TRTC |
| `member_update` | 群聊成员状态变更 | 所有活跃成员 | 成员列表快照更新，应用中 members[] 替换本地 UI |
| `switch_audio` | POST /api/call/switch-audio | 通话中其他成员 | 切换摄像头/麦克风模式 |
| `net_broken_peer` | 自动（TRTC 回调） | 仍在线的参与方 | 检测到对方网络断开 |

### 4.6 帧示例

**发起通话（invite）：**
```json
{
  "type": "message",
  "data": {
    "msg_type": 9,
    "call_id": "call_abc123456",
    "room_id": 10001,
    "action": "invite",
    "call_type": 2,
    "conv_type": 1,
    "conv_id": "single_userA_userB",
    "inviter": "userA",
    "invitees": ["userB"],
    "actor": "userA",
    "device": "ios",
    "ts": 1690000000000
  },
  "seq": 1001,
  "time": 1690000000000
}
```

**接听（accept）：**
```json
{
  "type": "message",
  "data": {
    "msg_type": 9,
    "call_id": "call_abc123456",
    "room_id": 10001,
    "action": "accept",
    "call_type": 2,
    "conv_type": 1,
    "conv_id": "single_userA_userB",
    "inviter": "userA",
    "actor": "userB",
    "device": "android",
    "ts": 1690000000500
  },
  "seq": 1002,
  "time": 1690000000500
}
```

**挂断（end）：**
```json
{
  "type": "message",
  "data": {
    "msg_type": 9,
    "call_id": "call_abc123456",
    "room_id": 10001,
    "action": "end",
    "call_type": 2,
    "conv_type": 1,
    "conv_id": "single_userA_userB",
    "inviter": "userA",
    "actor": "userA",
    "device": "ios",
    "reason": "hangup",
    "duration": 120,
    "ts": 1690000001200
  },
  "seq": 1003,
  "time": 1690000001200
}
```

**群聊成员更新（member_update）：**
```json
{
  "type": "message",
  "data": {
    "msg_type": 9,
    "call_id": "call_grp789",
    "room_id": 20001,
    "action": "member_update",
    "call_type": 2,
    "conv_type": 2,
    "conv_id": "group_g123",
    "inviter": "userA",
    "members": [
      { "user_id": "userA", "state": "accepted" },
      { "user_id": "userB", "state": "accepted" },
      { "user_id": "userC", "state": "ringing" }
    ],
    "ts": 1690000000800
  },
  "seq": 1004,
  "time": 1690000000800
}
```

### 4.7 与普通消息帧的区分

| 特性 | 普通消息 (msg_type 1~6) | 通话信令 (msg_type 9/10) |
|------|----------------------|------------------------|
| 是否入库 | ✅ messages 表 | ❌ 不持久化 |
| 离线补推 | ✅ GET /api/message/sync | ❌ GET /api/call/active 轮询 |
| 发送方式 | HTTP POST /api/message/send | HTTP POST /api/call/* |
| C→S WS 发送 | ❌ 不支持 | ❌ 不支持 |
| 幂等去重 | client_msg_id (Redis) | call_id (DB unique) |
| 已读状态 | ✅ 支持 | ❌ 不适用 |
| 撤回 | ✅ 2 分钟内 | ❌ 不适用 |

---

## 5. 通话信令交互流程

### 5.1 单人通话完整流程

```
用户 A（发起方）                     服务端                      用户 B（被叫方）
     |                                |                              |
     |-- (1) POST /api/call/invite -->|                              |
     |   {to: "B", call_type: 2}      |  生成 call_id + room_id      |
     |<-- 200 {call_id, room_id} -----|  DB 写入 call_records        |
     |                                |-- WS invite ────────────────>| (2) 振铃
     |  [本地呼叫等待 UI]              |                              |  [弹窗+提示音]
     |                                |                              |
     |                          ~~ 情况 a：接听 ~~                    |
     |                                |<-- (3a) POST /api/call/accept|
     |                                |  更新 status → active        |
     |<-- WS accept ─────────────────|-- WS accept ───────────────>| (推给 B 其他端=关弹窗)
     |  A/B 各调用 TRTC.enterRoom(room_id)                           |
     |  ════════════ 音视频通话中 ════════════                        |
     |                                |                              |
     |-- (4) POST /api/call/hangup -->|                              |
     |   {duration: 120}              |  更新 status → ended          |
     |<-- 200 -----------------------|-- WS end ───────────────────>|
     |<-- WS end (其他端) -----------|  (reason:hangup, duration:120) |
     |<-- WS system_notify ----------|-- WS system_notify ──────────>| (msg_type=6 入库)
     |   {sub_type:"call_record",     |   {text:"通话时长 02:00"}      |
     |    text:"通话时长 02:00"}      |                              |
     |  退出 TRTC 房间                |                              |
     |                                |                              |
     |                          ~~ 情况 b：拒接 ~~                    |
     |                                |<-- (3b) POST /api/call/reject|
     |<-- WS end(reason:reject) ------|                              |
     |<-- WS system_notify ----------|                              |
     |                                |                              |
     |                          ~~ 情况 c：发起方取消 ~~              |
     |-- (3c) POST /api/call/cancel ->|                              |
     |<-- 200 -----------------------|-- WS end(reason:cancel) ----->|
     |                                |-- WS system_notify ──────────>|
     |                                |                              |
     |                          ~~ 情况 d：45s 超时 ~~                |
     |                                |  ScanCallTimeouts() 检测超时  |
     |<-- WS timeout -----------------|-- WS timeout ───────────────>|
     |<-- WS end(reason:timeout) -----|-- WS end ───────────────────>|
     |<-- WS system_notify ----------|-- WS system_notify ──────────>|
```

### 5.2 群通话流程

```
发起方 A 向群 G（成员 A/B/C/D）发起视频通话，邀请 B、C

1. A → POST /api/call/group-invite {groupId: "G", toUsers: ["B","C"], call_type: 2}
   服务端生成 call_id + room_id
   DB: call_records (status:ringing) + 4 条 call_members (A:accepted, B:ringing, C:ringing)
   → WS invite 推送给 B、C（含 members 快照）
   → WS member_update 推送给**全体群成员**（含 D，使其实时看到"进行中通话"横幅并可中途加入）
   → WS system_notify（msg_type=6, sub_type=group_call_start）推送给**全体群成员**
      content.text = "{inviter昵称|userID} 发起了群{语音|视频}通话"
     （inviter_name 优先取昵称，昵称空时兜底为 userID；call_type=1 显示"语音"，call_type=2 显示"视频"）

2. B 接听 → POST /api/call/accept {call_id}
   B.state → accepted, call.status → active
   → WS accept 推送给 A（含 members 全量快照：[A:accepted, B:accepted, C:ringing]）
   → WS member_update 推送给 C（同上快照）
   A、B 进入 TRTC 房间

3. D(未被邀请的群成员) 中途加入 → POST /api/call/join {call_id, device: "web"}
   D.state → accepted
   → WS member_update 推送给 A/B/C（含 D 的全量快照）
   D 获得 room_id + user_sig → 进入 TRTC 房间

4. C 挂断离开 → POST /api/call/hangup {call_id}
   C.state → left
   → WS member_update 推送给 A/B/D（不含 C 的全量）
   C 退出 TRTC，A/B/D 继续通话

5. 仅剩最后一人时挂断 → call.status → ended
   → WS end 推送最后一人
   → msg_type=6 系统消息入库
```

### 5.3 TRTC 回调兜底流程

当客户端因网络断开未发送 hangup HTTP 请求时：

```
TRTC 云端               服务端                         残留在线方
   |                      |                               |
   |-- POST /api/callback/trtc ->|                         |
   |  {EventGroupId:2, EventType:303 (ROOM_DISMISS)}      |
   |                      |  检查通话状态                   |
   |                      |  → 未被 client hangup 正常结束  |
   |                      |  等待 broken_grace(30s)         |
   |                      |  → 宽限期到期后检查房间内已无    |
   |                      |    accepted 成员(countAccepted==0)|
   |                      |    才触发自动 finishCall          |
   |                      |  timedout → 自动 finishCall     |
   |                      |-- WS end(reason:error) -------->|
   |                      |-- WS system_notify ------------>|

   **关键规则**：`scheduleBrokenGraceEnd` 仅在 `countAccepted(members) == 0`
   时才触发 call end。若宽限期后仍有成员在 TRTC 房间内（如 2 人通话中 1 人
   TRTC 断连，剩余 1 人仍在线），call 不会被终结，剩余方继续通话。
```

### 5.4 多端协同

- 同一用户的多设备连接会同时收到 `call_signal` 帧
- **actor 所在端**：保持通话 UI 活跃
- **非 actor 的其他端**：收到同一信令后应**关闭弹窗/振铃 UI** 并退出等待状态
- 客户端通过对比 `data.actor` 与本地 `user_id` + 当前通话状态判断自身角色

### 5.5 信令方向约束

| 信令 action | 方向 | 发送方 | 接收方 | 说明 |
|-------------|------|--------|--------|------|
| `invite` | S→C | 服务端 | 被叫方 | 发起方通过 HTTP POST 发起，服务端 WS 推送给被叫 |
| `accept` | S→C | 服务端 | 发起方 + 被叫其他端 | 被叫通过 HTTP POST 接听，服务端广播 |
| `reject` | S→C | 服务端 | 发起方 + 被叫其他端 | 被叫拒接 |
| `cancel` | S→C | 服务端 | 被叫方 + 发起方其他端 | 发起方取消邀请 |
| `hangup` | S→C | 服务端 | 通话其他参与方 + 本方其他端 | 任一方挂断后广播 |
| `timeout` | S→C | 服务端 | 发起方 + 被叫方 | 45s 超时，定时器触发 |
| `end` | S→C | 服务端 | 通话全体成员 | 通话终态，含 duration + reason |
| `member_update` | S→C | 服务端 | 单聊=通话双方 / 群聊=全体群成员 | 成员状态变更实时快照 |
| `switch_audio` | S→C | 服务端 | 通话其他成员 | 视频通话切换纯音频 |

**关键规则**：
- 客户端**不通过 WebSocket 直接发送信令**，所有操作均通过 HTTP POST `/api/call/*` 接口触发
- `member_update` 是唯一的**全域广播信令**（群聊推给全体群成员），其他信令按需推送
- 同一行为的不同信令（如 hangup → end + member_update + system_notify）由服务端按事务顺序串行下发

---

## 6. 数据模型

### 6.0 基础枚举

#### 消息类型（MessageType）

| 值 | 常量名 | 说明 | 是否入库 |
|----|--------|------|----------|
| 1 | `text` | 文本消息 | ✅ |
| 2 | `image` | 图片消息 | ✅ |
| 3 | `file` | 文件消息 | ✅ |
| 4 | `video` | 视频消息 | ✅ |
| 5 | `location` | 位置消息 | ✅ |
| 6 | `system` | 系统消息（含通话记录、群通知） | ✅ |
| 9 | `VoiceCall` | 语音通话信令（WS 实时推送，不持久化） | ❌ |
| 10 | `VideoCall` | 视频通话信令（WS 实时推送，不持久化） | ❌ |

#### 会话类型（ConversationType）

| 值 | 常量名 | 说明 |
|----|--------|------|
| 1 | `single` | 单聊会话 |
| 2 | `group` | 群聊会话 |

#### 用户在线状态（UserOnlineStatus）

| 值 | 常量名 | 说明 |
|----|--------|------|
| 0 | `offline` | 离线 |
| 1 | `online` | 在线（至少一个设备连接） |

#### 通话设备类型（CallDevice）

| 值 | 说明 |
|----|------|
| `"mobile"` | 移动端 |
| `"web"` | Web/PC 端 |

### 6.1 通话信令帧（CallSignal / msg_type 9/10）

通话过程中 WS 推送的实时信令结构，不持久化，不可离线补推：

```json
{
  "action": "invite",
  "call_id": "call_abc123456",
  "room_id": 519902,
  "call_type": 2,
  "conv_type": 1,
  "conv_id": "userA_userB",
  "inviter": "userA",
  "invitees": ["userB"],
  "actor": "userA",
  "device": "mobile",
  "members": [
    {"user_id": "userA", "state": "accepted"},
    {"user_id": "userB", "state": "ringing"}
  ],
  "reason": "",
  "duration": 0,
  "ts": 1690000000000
}
```

| 字段 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `action` | string | ✅ | 信令动作（invite/accept/reject/cancel/hangup/timeout/end/member_update/switch_audio） |
| `call_id` | string | ✅ | 通话唯一标识 |
| `room_id` | int | ✅ | TRTC 房间号 |
| `call_type` | int | ✅ | 1=语音 / 2=视频 |
| `conv_type` | int | ✅ | 1=单聊 / 2=群聊 |
| `conv_id` | string | ✅ | 会话 ID |
| `inviter` | string | ✅ | 发起方 user_id |
| `invitees` | []string | ❌ | 被邀请人列表（invite/group-invite 时填充） |
| `actor` | string | ❌ | 触发方 user_id（多端协同：actor 端保持活跃，非 actor 端关闭弹窗） |
| `device` | string | ❌ | 触发方设备类型（mobile/web），accept/hangup 时填充 |
| `members` | array | ❌ | 成员快照（invite/accept/hangup/member_update 时填充） |
| `reason` | string | ❌ | 结束原因（cancel/reject/busy/timeout 时填充） |
| `duration` | int | ❌ | 通话时长秒数（end 时填充） |
| `ts` | int64 | ✅ | 服务端时间戳（毫秒） |

### 6.2 通话成员快照（CallMemberSnapshot）

```json
{ "user_id": "userA", "state": "accepted" }
```

| 字段 | 类型 | 说明 |
|------|------|------|
| `user_id` | string | 用户 ID |
| `state` | string | 成员状态：invited/ringing/accepted/rejected/left/timeout |

### 6.3 通话状态（CallStatus）

| 状态 | 说明 |
|------|------|
| `ringing` | 振铃中（初始状态，等待接听） |
| `active` | 通话中（至少一方接听，TRTC 房间活跃） |
| `ended` | 已结束（终态，不可再操作） |

### 6.4 结束原因（CallEndReason）

| 原因 | 说明 |
|------|------|
| `hangup` | 正常挂断 |
| `cancel` | 发起方取消邀请 |
| `reject` | 被叫拒接 |
| `busy` | 被叫忙线 |
| `timeout` | 振铃超时（45s） |
| `error` | 系统异常/TRTC 断网 |

### 6.5 成员状态（CallMemberState）

| 状态 | 说明 |
|------|------|
| `invited` | 已邀请（刚发起） |
| `ringing` | 振铃中 |
| `accepted` | 已接听（进入 TRTC 房间） |
| `rejected` | 已拒接 |
| `left` | 已离开（接听后挂断） |
| `timeout` | 超时未接听 |

### 6.6 通话记录系统消息（CallRecordContent）

通话结束后补发的 `msg_type=6` 系统消息 content 结构。

**单聊示例（未接通）**：
```json
{
  "sub_type": "call_record",
  "call_id": "call_abc123456",
  "call_type": 2,
  "end_reason": "cancel",
  "duration": 0,
  "inviter": "userA",
  "text": "对方已取消"
}
```

**群聊示例（部分未接通）**：
```json
{
  "sub_type": "call_record",
  "call_id": "call_abc123456",
  "call_type": 1,
  "end_reason": "hangup",
  "duration": 120,
  "inviter": "userA",
  "text": "通话时长 02:00（2 人未接通）",
  "accepted_count": 3,
  "missed_count": 2,
  "total_count": 5,
  "accepted_names": ["张三", "李四", "王五"]
}
```

| 字段 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `sub_type` | string | ✅ | 固定值 `"call_record"` |
| `call_id` | string | ✅ | 关联的通话 ID |
| `call_type` | int | ✅ | 1=语音 / 2=视频 |
| `end_reason` | string | ✅ | 结束原因（同 CallEndReason） |
| `duration` | int | ✅ | 通话时长秒数（0 表示未接通） |
| `inviter` | string | ✅ | 发起方 user_id（客户端据此判断对话视角） |
| `text` | string | ✅ | 服务端兜底文案（未接方/通用视角），详见下方文案矩阵 |
| `accepted_count` | int | ❌ | 已接听人数（仅群聊） |
| `missed_count` | int | ❌ | 未接通人数（仅群聊） |
| `total_count` | int | ❌ | 总邀请人数（仅群聊） |
| `accepted_names` | []string | ❌ | 已接听成员昵称列表（仅群聊） |

#### 文案矩阵（textMatrix）

客户端应使用 `inviter` 字段对比本地 `user_id` 实现双视角渲染，`text` 仅为服务端兜底。

##### 单聊文案矩阵

| 场景 | end_reason | duration | 发起方视角 | 被叫方视角 | 服务端 text（兜底） |
|------|------------|----------|-----------|-----------|-------------------|
| 正常挂断（已接通） | `hangup` | >0 | 通话时长 mm:ss | 通话时长 mm:ss | 通话时长 mm:ss |
| 正常挂断（未接通） | `hangup` | ≤0 | 通话未接通 | 通话未接通 | 通话未接通 |
| 发起方取消 | `cancel` | =0 | 已取消 | 对方已取消 | 对方已取消 |
| 被叫拒接 | `reject` | =0 | 对方已拒绝 | 已拒绝 | 对方已拒绝 |
| 被叫忙线 | `busy` | =0 | 对方忙线中 | 对方忙线中 | 对方忙线中 |
| 超时未接 | `timeout` | =0 | 对方未接听 | 未接来电 | 未接来电 |
| 异常结束 | `error` | — | 通话异常结束 | 通话异常结束 | 通话异常结束 |

##### 群聊文案矩阵

| 场景 | end_reason | 条件 | 服务端 text（兜底） |
|------|------------|------|-------------------|
| 正常挂断（全部接通） | `hangup` | dur>0, missed=0 | 通话时长 mm:ss |
| 正常挂断（部分未接通） | `hangup` | dur>0, missed>0 | 通话时长 mm:ss（N 人未接通） |
| 正常挂断（无人接通） | `hangup` | dur≤0 | 通话未接通 |
| 发起方取消（单聊群） | `cancel` | — | 对方已取消 |
| 被叫拒接（单聊群） | `reject` | — | 对方已拒绝 |
| 被叫忙线（单聊群） | `busy` | — | 对方忙线中 |
| 超时未接（部分） | `timeout` | missed>0 | 未接通，共 N 人未应答 |
| 超时未接（全部） | `timeout` | missed=0 | 未接来电 |
| 异常/默认 | 其他 | missed>0 && accepted>0 | N 人已接通，M 人未接通 |
| 异常/默认 | 其他 | — | 通话异常结束 |

### 6.7 群通话发起提示（GroupCallStartContent）

群通话发起时推送给全体群成员（含未被邀请的成员）的 `msg_type=6` 系统消息：

```json
{
  "sub_type": "group_call_start",
  "call_id": "call_abc123456",
  "call_type": 1,
  "inviter": "userA",
  "inviter_name": "张三",
  "text": "张三 发起了群语音通话"
}
```

| 字段 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `sub_type` | string | ✅ | 固定值 `"group_call_start"` |
| `call_id` | string | ✅ | 关联的通话 ID（客户端可据此调用 GET /api/call/active 获取详情） |
| `call_type` | int | ✅ | 1=语音 / 2=视频（客户端据此决定横幅图标） |
| `inviter` | string | ✅ | 发起方 user_id |
| `inviter_name` | string | ✅ | 发起方昵称（优先 DB 昵称，昵称空时兜底为 userID，不会为空字符串） |
| `text` | string | ✅ | 服务端生成的提示文案：`"{inviter_name} 发起了群{语音\|视频}通话"`（call_type=1 渲染"语音"，call_type=2 渲染"视频"） |

#### 客户端横幅渲染

群聊中，当 `ActiveGroups` 接口返回某群存在通话时，客户端应在群聊顶部渲染绿色横幅：

```
📞 3人正在语音通话  [加入]
```
或
```
📹 3人正在视频通话  [加入]
```

横幅文案中的人数 = `member_count`（accepted 成员数，为 0 时表示振铃中不展示人数），`call_type` 决定图标和文案后缀。点击 [加入] 调用 POST `/api/call/join`。

### 6.8 通话激活信息（CallActiveInfo）

`GET /api/call/active` 和 `GET /api/call/active-groups` 返回的通话实例：

```json
{
  "call_id": "call_abc123456",
  "room_id": 519902,
  "conv_id": "group_g123",
  "conv_type": 2,
  "call_type": 1,
  "inviter": "userA",
  "inviter_name": "张三",
  "status": "active",
  "members": [
    {"user_id": "userA", "state": "accepted"},
    {"user_id": "userB", "state": "accepted"},
    {"user_id": "userC", "state": "accepted"}
  ],
  "member_count": 3,
  "created_at": 1690000000000
}
```

| 字段 | 类型 | 说明 |
|------|------|------|
| `call_id` | string | 通话唯一标识 |
| `room_id` | int | TRTC 房间号 |
| `conv_id` | string | 会话 ID |
| `conv_type` | int | 1=单聊 / 2=群聊 |
| `call_type` | int | 1=语音 / 2=视频 |
| `inviter` | string | 发起方 user_id |
| `inviter_name` | string | 发起方昵称 |
| `status` | string | ringing/active |
| `members` | array | 成员状态快照 |
| `member_count` | int | accepted 成员数（为 0 表示振铃中，不计入未接听成员） |
| `created_at` | int64 | 创建时间（毫秒戳） |

---

## 7. 连接恢复与兜底策略

### 7.1 WS 断连恢复

WS 断连期间丢失的通话信令**不会自动补推**（不入库、无离线队列）。客户端必须在 WS 重连成功后按以下步骤恢复：

```
步骤 1: WS onOpen 触发，连接恢复完成
步骤 2: 立即调用 GET /api/call/active
        ← 返回 [{call_id, status, call_type, room_id, inviter, ...}]
步骤 3: 按 status 重建 UI：
  - ringing: 发起方 → 重新进入呼叫等待 UI；被叫 → 重新振铃弹窗
  - active:  重新获取 UserSig → TRTC.enterRoom(room_id)
  - ended:   清除残留 UI 弹窗
步骤 4: TRTC SDK 自身在后台自动重试重连（最多 98s），优先利用 TRTC SDK 恢复。
        若 TRTC 也断开，在步骤 3 中重新 enterRoom。
```

### 7.2 超时参数

| 参数 | 默认值 | 配置路径 | 说明 |
|------|--------|---------|------|
| 振铃超时 | 45s | `trtc.ring_timeout` | invite → accept 最大等待时间 |
| 回调宽限 | 30s | `trtc.broken_grace` | TRTC ROOM_DISMISS 后的额外等待 |
| 定时扫描间隔 | 30s | main.go goroutine | ScanCallTimeouts 执行频率 |
| UserSig 有效期 | 86400s (24h) | `trtc.sig_expire` | 过期前需重新获取 |
| 群语音最大人数 | 20 人 | constants | 群通话同时在线限制 |
| 群视频最大人数 | 9 人 | constants | 群通话同时在线限制 |

### 7.3 UserSig 获取

```
GET /api/call/user-sig?call_id=xxx
← 200 {user_sig: "eJyrVgr...", sdk_app_id: 1400000000}
```

- UserSig 由 HMAC-SHA256 服务端计算，**绝不下发 secret_key**
- 客户端在进入 TRTC 房间前调用此接口，传入 user_sig 给 `TRTC.enterRoom()`
- UserSig 过期后需重新获取并调用 `TRTC.switchRoom()` 续期

---

## 8. 错误处理

### 8.1 服务端错误帧

```json
{
  "type": "error",
  "data": {
    "error": "错误描述"
  },
  "time": 1690000000000
}
```

> ⚠️ **当前限制**：错误帧**不携带 `client_msg_id`**，客户端无法把失败精确回指到具体消息气泡，只能做会话级或全局提示。回指字段为后续规划项。

### 8.2 通话相关错误码（HTTP API）

| 错误码 | HTTP 状态码 | 说明 |
|--------|-----------|------|
| 50100 | 400 | 无效通话参数 |
| 50101 | 409 | 已经有一个活跃通话 |
| 50102 | 404 | 通话不存在 |
| 50103 | 403 | 无权操作该通话 |
| 50104 | 410 | 通话已结束 |
| 50105 | 400 | 不支持的操作 |
| 50106 | 400 | 通话成员已满 |

### 8.3 常见错误场景与处理

| 场景 | 错误 | 客户端处理 |
|------|------|-----------|
| 被叫已在通话中 | 50101 + busy 信令 | 发起方显示「对方忙线」 |
| 通话已结束仍操作 | 50104 | 客户端重置通话 UI |
| 振铃期间 WS 断连 | 无信令接收 | WS 恢复后按 7.1 步骤恢复 |
| 挂断时 WS 断连 | hangup HTTP 正常、但不收 end 信令 | 可忽略（通话已结束），重连后 status 为 ended |
| miss 多个信令（网络波动） | ts 乱序 | 按 ts 排序处理，丢弃过时信令 |

---

## 9. 限制与约束

### 9.1 消息限制

| 限制项 | 值 |
|--------|-----|
| 文字消息最大长度 | 5000 字符 |
| 系统消息最大长度 | 1000 字符 |
| 表情消息最大长度 | 200 字符 |
| 媒体文件大小 | **服务端不限制**（无上传接口，客户端直传对象存储，限制由存储侧决定） |
| ws 消息体最大 | 64 KB |
| 单条消息 @ 最多人数 | 50 |
| 消息撤回时间窗口 | 120 秒（配置项 `Message.RecallWindow`） |
| 离线消息保留时间 | 7 天 |

### 9.2 通话限制

| 限制项 | 值 |
|--------|-----|
| 单用户同时最多通话数 | 1（重复来信自动返回 busy） |
| 群语音最大人数 | 20 |
| 群视频最大人数 | 9 |
| 振铃超时 | 45s |
| 单用户同租户最大 WS 连接数 | 10 |
| 同一通话去重窗口 (call_invite_dedups) | 10s |

### 9.3 客户端实现注意事项

1. **信令时序处理**：按 `data.ts` 排序，丢弃 ts 小于当前已处理最新 ts 的旧帧（防止乱序）
2. **幂等信令**：同一 `(call_id, action, actor)` 组合只处理一次，防止重复弹窗/振铃
3. **多端互踢**：收到 `kick_out` 帧（reason: "multi_login"）后应断开 WS 并清除本地 token
4. **心跳保活**：每 55s 发送 `{type: "heartbeat"}`。120s 无心跳服务端主动断开连接
5. **通话期间的心跳**：WebSocket 心跳独立于 TRTC 媒体流，心跳正常 ≠ TRTC 正常，反之亦然

---

> **相关文档**：
> - `client-api-docs.json` — HTTP REST API（消息/通话/好友等）
> - `admin-api-docs.json` — 管理后台 API
> - `websocket-api-docs.json` — 本文件的 JSON 结构版本（机器可读）
> - `config/config.yaml` — 服务端配置（TRTC/WebSocket 参数）
