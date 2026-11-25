# IM 改造：服务端接口改造契约

> 配套文档：《IM 改造：需求与本地唯一真相源方案》。
> 本文档定义为满足"本地库为唯一真相源（微信个人版模式）"所需的**服务端接口改造**，包含：
> 1. `GET /api/message/sync`（新增）
> 2. `GET /conversation/list`（改造）
> 3. WS `sync` 帧扩展（`trigger=gap`）
>
> 分析依据：`doc/websocket-api-docs.md`、`doc/client-api-docs.json` 及当前项目代码。
> 所有字段为建议契约，需与后端对齐确认。

---

## 一、`GET /api/message/sync`（新增接口）

增量同步的**唯一入口**，承担离线/断线期间遗漏消息的补齐。替代现有 `/message/offline`（后者用 read_seq 做基线会丢消息，废弃）。

### 1.1 请求参数（Query）

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `cursor` | string | 是 | 本端水印（断点）。首次进入传 `""` 或 `0` |
| `limit` | int | 否 | 单批返回上限，默认 200，最大 500 |
| `mode` | string | 否 | `incr`（默认，增量补齐）/ `align`（新设备对齐，只把水印推进到最新，不回放历史） |

### 1.2 响应参数

```json
{
  "code": 0,
  "data": {
    "messages": [
      {
        "msg_id": "m_xxx",
        "client_msg_id": "c_xxx",
        "conversation_id": "xxx",
        "conv_seq": 12,
        "user_seq": 5301,          // ★ 新增：全局水印，替代 read_seq 做同步基线
        "from_user_id": "u_1",
        "to_user_id": "u_2",
        "group_id": "",
        "msg_type": 1,
        "content": "hello",
        "extra": {},
        "is_recalled": false,
        "ref_msg_id": "",
        "mentioned_user_ids": [],   // ★ 新增：用于 @ 判断
        "send_time": 1700000000
      }
    ],
    "events": [                    // ★ 新增：离线期间的状态变更补偿
      { "type": "recall", "msg_id": "m_xxx", "conversation_id": "xxx" },
      { "type": "edit",   "msg_id": "m_yyy", "content": "..." },
      { "type": "ref_invalidated", "ref_msg_id": "m_zzz" }
    ],
    "next_cursor": "5301",         // ★ 下一页水印
    "has_more": false,
    "max_cursor": "5400",          // ★ 服务端当前最大水印
    "server_time": 1700000050
  }
}
```

### 1.3 关键设计点
- **`user_seq`**：全局递增水印，不再用 `last_read_seq`（已读光标）做同步基线——否则多端必丢消息。
- **`mode` 由本端水印状态决定，与"是否新设备"无关**：
  - 本地无 `user_seq` 水印（新设备首次、或用户清空本地库）→ `mode=align`：请求 `cursor=0`，服务端**不回放历史**，只返回 `max_cursor`，本端把本地水印直接设为 `max_cursor`，从此仅补齐其后新消息。
    ```
    GET /api/message/sync?cursor=0&mode=align
    → { "messages": [], "next_cursor": "5400", "max_cursor": "5400", "has_more": false }
    ```
  - 本地已有 `user_seq` 水印（老设备/运行期增量）→ `mode=incr`：请求 `cursor=<本地水印>`，服务端返回该水印之后的增量消息 + `events[]` 补偿。
    ```
    GET /api/message/sync?cursor=5380&mode=incr&limit=200
    → { "messages": [...5381~5400], "next_cursor": "5400", "has_more": false }
    ```
  - **要点**：后端按 `cursor` + `mode` 返回，`mode=align` 只对齐基线不回放，`mode=incr` 才补增量；"新设备不同步历史"= 新设备用 `mode=align`，本地消息库从空开始，seq ≤ max_cursor 的历史永不拉取。
- **`events[]`**：合并离线期间的撤回/编辑/引用失效，避免增量流漏掉"状态变更类"消息。
- **`has_more` + `next_cursor`**：本端循环翻页直至 `has_more=false`，确保离线期间遗漏全量补齐。

---

## 二、`GET /conversation/list`（改造）—— 会话同步接口

> 注意：本接口是**会话（conversation）同步接口**，与"关系链（好友/群）缓存"是两件不同的事。关系链（好友列表、群信息、群成员）由独立的关系链接口负责（需求 4：只缓存不落库，初始化拉全量），**不在本接口职责内**。本接口只负责同步"有哪些会话、会话的最新状态（未读、预览、at_me、是否置顶/免打扰等）"。

会话同步与消息同步是**两个独立对象**，各自有独立水印：
- 消息水印：`user_seq`（`/message/sync`）。
- 会话水印：`sync_time`（`/conversation/list`）。

### 2.1 请求参数（Query）

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `since` | int64 | 否 | 会话水印（本地持久化的 `sync_time`）。**不传 = 表示本端无任何会话基线**（新设备/清空后）；传值 = 增量刷新 |
| `limit` | int | 否 | 默认 100 |
| `cursor` | string | 否 | 分页游标（增量翻页） |

### 2.2 响应参数

**无 `since`（本端无会话基线，如新设备）：返回空数组**

```json
{
  "code": 0,
  "data": []
}
```
> 服务端对"无基线"请求**不回放历史会话快照**——新设备本地会话从空开始，运行期只接收实时/增量产生的新会话。满足需求 3"新设备不重新同步会话历史"。

**有 `since`（增量刷新）：返回对象**

```json
{
  "code": 0,
  "data": {
    "conversations": [
      {
        "conversation_id": "xxx",
        "type": 1,
        "peer_user_id": "u_1",
        "group_id": "",
        "title": "...",
        "avatar": "...",
        "last_msg_preview": "...",
        "last_msg_time": 1700000000,
        "unread_count": 0,
        "at_me": false,
        "at_me_msg_id": "",
        "is_blocked": false,
        "is_pinned": false,
        "is_muted": false,
        "max_conv_seq": 12,          // 本端校验会话是否落后的依据
        "updated_at": 1700000040,    // 会话增量排序依据
        "deleted": false             // 会话失效标记（关系链失效导致，非用户主动删除）
      }
    ],
    "deleted": [ "conv_id_1", "conv_id_2" ],  // 关系链失效的会话（好友删除/退群），本端据此清缓存
    "next_cursor": "...",
    "has_more": false,
    "sync_time": 1700000050        // 下次会话增量基线，回写本地
  }
}
```

### 2.3 关键设计点
- **新设备不拉会话历史靠服务端语义，不靠客户端不调接口**：新设备也统一调用本接口，但传 `since` 为空 → 服务端返回空，不回放历史会话快照。这样"调用了也不会有数据"，本地会话从空开始，之后只增量接收运行期产生的新会话。
- **增量刷新（老设备/运行期）**：传 `since` = 本地 `sync_time`，只返回 `updated_at > since` 的会话变更；`deleted[]` 标记关系链失效的会话，本端清除缓存（注意：这是关系链失效导致会话不可用，不是用户主动删会话）。
- **`deleted` 字段语义**：仅表示"关系链失效"（好友删除/被踢出群）导致会话失效，本端据此清除本地会话缓存；**不是**用户主动删除会话（用户删除只影响本端、不通知服务端，见需求 2）。
- **`max_conv_seq`**：本端可据此判断"该会话是否还有未同步消息"，驱动对 `/message/sync` 的定向补齐。
- **`sync_time`**：会话增量水印，独立于消息 `user_seq`；每次响应后回写本地，作为下次 `since` 基线。
- **与消息同步解耦**：会话同步只同步"会话元信息/状态"，不携带消息体；消息体由 `/message/sync` 单独补齐。

---

## 三、WS `sync` 帧扩展（可靠性兜底）

现有 `sync` 帧（文档 3.9）仅 `trigger=connect`。新增 `trigger=gap` 作为断线重连后主动增量补齐的兜底信号。

### 3.1 扩展后 `sync` 帧

```json
{
  "type": "sync",
  "trigger": "gap",              // ★ 新增：断线重连后发现本地落后时由服务端推送
  "hint": {
    "max_cursor": "5400",        // 服务端当前最大水印，提示本端需要补齐
    "gap_conversations": ["conv_id_1", "conv_id_2"]  // 可选：提示哪些会话有缺口
  }
}
```

### 3.2 行为约定
- 客户端收到 `trigger=gap` 后，主动调用 `GET /api/message/sync`（`mode=incr`，`cursor` = 本地水印）补齐。
- 此为**可选增强**，主同步路径仍由客户端主动轮询/启动时触发 `/api/message/sync` 保证，WS `gap` 仅作补充，避免重连竞态下漏消息。

---

## 四、需与后端对齐的确认清单

1. `/message/sync` 当前是**未实现**还是**未文档化**？（`websocket-api-docs.md` 670 行引用了它，但 `client-api-docs.json` 中无此接口，存在文档不一致）
2. `user_seq` 用 **方案 A（全局自增序列）** 还是 **方案 B（不透明游标）**？B 对后端改造更小（约 1d vs 2d）。
3. 撤回/编辑的 `events` 能否合并进 `/message/sync` 响应？
4. `/conversation/list` 的"新设备无基线返回空、不回放历史会话快照"语义后端是否可实现？（本接口是会话同步，非关系链；关系链由独立接口负责。）
5. `mode=align` 的语义（只跳游标、不回放历史）后端是否可实现且符合存储模型？

---

## 五、后端工作量粗估

| 项 | 估时 |
|----|------|
| `user_seq` 全局水印（方案 A 2d / 方案 B 1d） | 1–2 人日 |
| `/api/message/sync` 新增 | 2 人日 |
| `/conversation/list` 增量改造 | 1 人日 |
| WS `sync` 帧 `trigger=gap` 扩展 | 0.5 人日 |
| 联调 | 1 人日 |
| **合计** | **5.5–6.5 人日** |

---

*本文档为服务端接口改造契约建议，未做任何代码改动。*
