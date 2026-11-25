# IM 消息本地化与漫游 —— 最终方案

- 版本：**v5.1（漫游基线 + 预览用"原始消息素材"本地渲染 + 引用/定位按需远程）**
- 日期：2026-10-16
- 范围：`2601_MALL` 前端工程（uni-app）；以**服务端已实现且前端实际在用**的接口为准
- 关联文档：《IM语音消息改造方案-连播长语音与本地持久化.md》（连播规则 / 长语音 / `im_messages` 底座与已播标记）——本文不改动该部分
- 文件名说明：沿用旧名以保持引用不断；内容已从"秒开"扩展为**消息本地化 + 漫游的完整语义**

**版本沿革**：v3.5（不漫游）→ v4.0/v4.1（允许漫游）→ v4.2（后台同步器 + 角标后到 + 服务端文案兜底）→ v5.0（删后台同步器/角标后到/服务端文案）→ **v5.1（删"懒拉最后一页"与"缺口自动补齐"；预览改用服务端 `last_msg_*` 的**原始消息**素材本地渲染；引用与定位改为"按需远程 + 入库 + 响应式"）**。

**v5.1 相对 v5.0 的净变更（5 条）**

1. **删除"懒拉最后一页"**：预览素材由服务端列表接口直接给出（`last_msg_*` 改为承载**原始消息**而不是已渲染文案），前端本地渲染 → **全量会话预览零额外请求**，不需要 `preview_synced_at`、并发限速、续跑。
2. **删除 `has_gap` 与 `backfillConvGap`**：漫游模式下"本地缺一段历史"是常态（用户没上滑而已），把它当"漏消息"既没必要也不可控（原机制一次会拉 10 页）；漏读改由"再次进会话拉最新页 + 上滑续拉"自然闭合。
3. **引用/定位改为"按需远程 + 入库 + 响应式补正"**：本地未命中时才联网（单条入库 / 定向拉页），不阻塞首屏，请求未回来前显示"加载中"占位，失败才显示"原消息已不可见"。
4. **撤回预览统一为「发言人：`[撤回了一条消息]`」**：文案对齐（前后端一致），并**要求 `last_msg_sender` 保真**（现状撤回时被置空 → 群聊拼不出发言人）。
5. **系统消息（type=6）本期保持现状**（服务端渲染文案），是否改为透传原始 content **另案沟通**。

---

## 0. 摘要（一页读懂）

**核心模型**：**历史以云端为真相源，本机库是缓存、也是唯一的展示源**。本地优先展示；本地没有就拉云端（含新设备）。

**三条铁律**
1. **删除/清空永不调服务端** —— 删除消息、清空会话、删除会话都是纯本机行为，不影响该账号的其他设备；
2. **本地优先、云端兜底** —— 进会话先出本地历史（秒开），本地没有/落后时后台拉云端；
3. **展示只读本地镜像** —— 网络响应只承担"入库素材"角色，视图不直接消费响应对象。

**必须同时做的四件配套事**（否则方案自我击穿）
- **会话列表并集合并**：禁止整体替换，否则本机删除/清空的会话会被服务端列表顶回来；
- **删除/清空的"拉取侧过滤"**（§5.4）：漫游会把历史重新拉回来，必须用「墓碑 ∪ 清空水位 ∪ 裁剪水位 ∪ 删除水位」在**入库前**过滤；
- **墓碑双键**（§7.1）：`msg_id` 与 `client_msg_id` 都要写、都要校验，否则漫游会把本机删掉的消息"复活"；
- **落库映射全覆盖**（§9）：不存在"只进内存"的业务数据；`markRead` 与未读清零必须晚于 flush（§3.3）。

**另两条同源结论（v5.1）**
- **预览由本地渲染，素材（含"最后一条消息"）来自两处**：① 本机有该会话消息 → 本地消息；② 本机无消息 → 服务端 `last_msg_*` 的**原始消息素材**（§5.5 / §6）。**服务端已渲染的文案不再直显**（除撤回文案外，见 §5.5）。
- **引用与定位不再"纯本地"**：本地未命中时按需远程拉取并入库（§8）——因为引用摘要在发送时就被压平、服务端并不持有（见 §8.1），只靠本地必然长期占位。

---

### 0.1 架构总纲：单一数据流原则（全案判定标准）

> **入库是最终要求，不是同步前置。**
> 展示只消费**本地数据**（本地库及其内存镜像），**不直接消费网络响应对象**；同一份归一化数据走两条路：
> **投影先行**（更新内存镜像 → 视图，零感知延迟）+ **持久化随后**（写队列批量入库，最终一致）。

```
网络 / WS 帧
   ├─ 归一化 + 拉取侧过滤（墓碑 ∪ 清空/裁剪/删除水位）   （一套逻辑，两路共用）
   ├─[投影] 立即更新内存镜像 → 视图                     （不等 I/O）
   └─[持久化] 入写队列 → 批量 flush 到本地库             （最终一致）
```

**为什么不是"先入库后展示"**：那会让每条 WS 消息的展示都多等一次 DB 写（单条约 1~10ms，批量时累积到百 ms 级），群里刷屏时能明显看到"消息一条条慢慢冒出来"。**延迟来自"是否 `await` I/O"，与原则无关**。

**三个推论**
1. **不存在"读服务端"的展示路径**：服务端字段与推送帧只承担"入库素材"的角色（预览素材见 §5.5，同样走本地渲染）。
2. **内存镜像 = 本地库的回写式前镜像（write-behind cache）**：凡跨会话/跨页面/跨启动可见的数据，最终都必须落库。
3. **"新设备看到历史会话"不是复活**：它与"本机删除过的会话因新消息重新出现"（真正的**会话复活**）是两件事。

### 0.2 三条不变式（验收与代码评审的判定标准）

| # | 不变式 | 违反后的用户可见表现 |
|---|---|---|
| **INV-1** | **列表上任何"有内容"的表现，都必须能在本地找到对应数据**（本地消息，或 §5.5 的预览素材）；都找不到时只能显示类型占位 | "列表有预览/红点，点进去却没有消息" |
| **INV-2** | **未读清零与 `markRead` 上报，必须发生在"该区间消息 flush 落库成功之后"**；失败时**保留未读**并重试，绝不清零 | 崩溃/弱网后这批消息在服务端已算已读，**永久拉不回** |
| **INV-3** | **一律由本地渲染**（本地消息，或 §5.5 素材）；服务端**已渲染文案**不得直接上屏 | 预览与聊天页不一致（撤回不显示、群通话视角错、昵称退化为裸 id） |

### 0.3 术语统一

| 术语 | 含义 |
|---|---|
| **投影 / 入库 / 写队列 / flush** | 同 v5.0：投影立即更新内存；入库写本地库；写队列按 50ms 或 20 条合并为单事务 flush |
| **拉取侧过滤** | 漫游拉回的数据在**入库前**按「墓碑 ∪ 清空水位 ∪ 裁剪水位 ∪ 删除水位」丢弃（§5.4） |
| **预览素材** | 服务端 `last_msg_type/content/sender/time` 承载的**原始消息**片段，供前端本地渲染列表预览（§5.5） |
| **定向拉页** | 定位时按目标消息的 `seq` 估算页码，只拉那一页（而非逐页翻）（§8.3） |
| **会话复活** | **仅**指"本机删除过的会话因新消息重新出现在列表" |

---

## 1. 目标与范围

### 1.1 目标
| 目标 | 说明 |
|---|---|
| 秒开 | 进会话首帧用本地库渲染，不等网络；IM 首页同理 |
| 稳态零请求 | 本地已是最新时不向服务端请求历史 |
| **列表预览零额外请求** | 预览素材随列表接口一起返回，不在进首页后再逐会话补拉（§5.5） |
| 本机删除语义 | 删除/清空/删除会话只影响本机，且**漫游拉取也不会让它们回来** |
| 云端兜底 | 本地没有的历史可以拉（新设备同样适用）；引用与定位也能按需联网补齐 |
| 数据可靠性 | 覆盖安装保留，卸载重装才丢失 |
| 空间可回收 | 删除媒体类消息时同步删除其本地缓存文件；本地保留窗口可裁剪 |

### 1.2 明确不做（本期）
| 不做 | 原因 |
|---|---|
| 推动服务端**新增接口**（`max_conv_seq` / `message/history` / `message/offline` / 用户级单条删除 / `clear-all`） | 产品确认本期不推动 |
| **系统消息（type=6）透传原始 content** | 本期保持服务端渲染文案（`[语音通话]` 前缀等），**另案沟通**后再改 |
| 消息搜索 / 导出 / 收藏 / 备份 | 前端当前没有这些功能 |
| 撤销服务端已有的 `clear_seq` | 不可逆（§15.3） |
| 多端**已读**状态同步 | 受服务端能力限制（§15.1） |

> 本期需要的服务端配合**只有"字段语义"层面的 3 条**（不新增字段），见 §16。

---

## 2. 已确认决策清单（最终基线，v5.1）

| # | 决策 |
|---|---|
| 1 | 删除单条消息 = **纯本机**；允许删除聊天中**任意消息（含他人）** |
| 2 | 清空会话消息 = **纯本机**（保留会话项）；`cleared_max_seq` 同时是**拉取过滤水位** |
| 3 | 删除会话 = **纯本机**（`hidden_at` 墓碑 + `hidden_max_seq` 删除水位） |
| 4 | 删除好友 / 退群 / 被踢 / 群解散 → **会话与聊天记录全部保留**，仅标记 `link_invalid` |
| 5 | 覆盖安装**保留**本地消息；仅卸载重装 / 系统"清除数据"丢失 |
| 6 | **允许消息漫游**：新设备可拉云端历史；会话列表启动即全量拉取 |
| 7 | **不做"后台同步器"，不做"未读角标后到"**：未读直接采用服务端值；进入会话在**落库成功后**清零并上报（INV-2） |
| 8 | 删除/清空时**同步删除对应媒体缓存文件**；下载中被删**不复活** |
| 9 | **删除 `has_gap` 与 `backfillConvGap`**：漫游下"本地缺历史"是常态，不做自动补齐 |
| 10 | 引用回填 = 快照 → 本地库 → **按需远程单条（入库）** → 占位；**不阻塞首屏**，加载中显示占位（§8.1） |
| 11 | 定位（@我 / 引用跳转）= 本地命中 → **定向拉页（入库）** → 文案兜底（§8.3） |
| 12 | 会话列表预览**一律本地渲染**；本机无消息时用 `last_msg_*` 的**原始消息素材**渲染（**不用服务端已渲染文案**，撤回文案除外）（§5.5 / §6） |
| 13 | 撤回预览 = `发言人: [撤回了一条消息]`；**要求 `last_msg_sender` 保真**（§5.5.4） |
| 14 | 全案遵循**单一数据流原则**与 **INV-1/2/3**（§0.1 / §0.2） |
| 15 | 所有远程业务数据**必须入库**（§9），仅瞬时态/聚合值/搜索结果豁免 |
| 16 | 本地保留窗口：每会话 2000 条 / 全局 20 万条或 200MB / 墓碑 5000 条 + 90 天（默认值，可调，§5.7） |
| 17 | 文案口径统一（§11） |

---

## 3. 取值与入库的时序：write-behind 模型

### 3.1 两条路，共用一套逻辑

```mermaid
sequenceDiagram
  autonumber
  participant N as 网络 / WS
  participant P as 管线（归一化 + 拉取侧过滤）
  participant M as 内存镜像
  participant V as 视图
  participant Q as 写队列
  participant DB as 本地库

  N->>P: message 帧 / 拉取页 / conversation_update
  P->>P: 归一化 + 墓碑/水位过滤
  par 投影（不等 I/O）
    P->>M: 更新内存镜像
    M->>V: 立即渲染（零感知延迟）
  and 持久化（批量）
    P->>Q: 入队（client_msg_id 幂等）
    Q->>DB: 每 50ms 或累积 20 条 → 单事务 flush
  end
  Note over Q,DB: flush 完成后才允许：markRead 上报、进入会话的未读清零、翻页游标推进
```

### 3.2 差异化策略

| 类别 | 策略 | 依据 |
|---|---|---|
| **被动接收**：WS `message` / `conversation_update` / 拉取到的历史页 / 引用与定位的远程取数 | **投影先行 + 批量回写**（窗口 50ms 或累积 20 条，单事务 flush） | 高频；追求零感知延迟与低写放大 |
| **用户主动写**：发送消息、删除消息、清空会话、删除会话、翻页游标推进、**已读上报与未读清零** | **先落库（或先 flush 到该 seq）再生效/反馈** | 低频；对用户是"承诺"，不可假成功 |

### 3.3 五条顺序约束

| # | 约束 | 违反后果 |
|---|---|---|
| 1 | **`markRead` 必须晚于 flush**：上报的 `last_read_seq` 覆盖的消息必须已落库 | "内存有、库里没有 + 已报已读" → 服务端 `unread_count=0` → 崩溃后这些消息**永远拉不回来** |
| 2 | **进入会话的"未读清零"同样晚于 flush** | 清零在前、拉取失败在后 → 红点消失但没有消息（INV-1 被破坏） |
| 3 | **翻页游标（`historyPage`）推进必须晚于该页落库** | 崩溃后本地缺页、游标提前 → 用户上滑跳过该页 |
| 4 | **删除类操作（墓碑 / 清空水位）先落库，再删媒体文件** | 墓碑是"不复活"的唯一依据，必须先于物理文件删除 |
| 5 | **过滤/预览/裁剪的判定依据 = 内存镜像 ∪ 库** | flush 未完成时内存领先库，只看库会把刚收到的消息裁掉/预览滞后 |

### 3.4 崩溃窗口与兜底

| 数据 | 崩溃后 | 兜底 |
|---|---|---|
| 被动接收的消息（未 flush，≤50ms） | 库里缺最后一批 | **未读水位 + 陈旧检测**（`unread_count > 0` / `last_read_seq > 本地最大 seq` / `last_msg_time > 本地末条时间`）重新发现并入库（§10.3） |
| 自己发送的消息 | 乐观消息属"主动写"，**先落库**，不受窗口影响 | — |
| 已读上报 / 未读清零 | 受 §3.3-1/2 保护（必须先落库） | 未上报成功则保留未读，下次重试 |
| 会话状态位（未读/置顶/免打扰/@我） | 回退到上一次 flush 的状态 | 下次 `conversation_update` / 列表合并校正 |
| 墓碑（删除意图） | 属"主动写"，先落库 | — |

> **v5.1 变化**：删除了 `has_gap` 这条"崩溃兜底线索"，改为**纯水位 + 陈旧检测**——因为在漫游模型下"本地缺历史"不再等于"漏消息"。

### 3.5 批量参数（可调）
窗口 **50ms** / 累积 **20 条** / 单次 flush **1 个事务**；同一消息按 `client_msg_id` 幂等去重；flush 失败进入有限重试（失败项保留在队列，不吞数据）；`whenFlushedTo(convId, seq)` 供 `markRead`、未读清零、翻页游标依赖。

---

## 4. 数据模型

### 4.1 五张表
| 表 | 作用 | 状态 |
|---|---|---|
| `im_messages` | 消息，会话内保存（受保留窗口裁剪） | 新增 |
| `im_conversations` | 会话全字段 + 本机状态位 + 水位 | 新增 |
| `im_deleted_msgs` | 本机"单条删除"墓碑（**不区分发送者**） | 新增 |
| `im_friend_requests` | 好友申请本地化 | 新增 |
| `im_file_cache` | 媒体缓存（键 = `url`） | 已有 |

> 另：`im_group_members` 增加 `card` 列（群名片本地化）。

### 4.2 `im_conversations` 字段
| 分组 | 字段 |
|---|---|
| 身份/展示 | `conv_id` / `conv_type` / `target_id` / `title` / `avatar` |
| **预览（最终值）** | `last_msg_preview` / `last_msg_type` / `last_msg_time` —— 一律由**本地渲染**写入（§6） |
| **预览素材（v5.1）** | `srv_last_msg_content` / `srv_last_msg_type` / `srv_last_msg_sender` / `srv_last_msg_time` —— 服务端返回的**原始消息素材**，供"本机无消息"时本地渲染（§5.5），**不直接上屏** |
| 服务端水位 | `last_read_seq` / `unread_count` |
| 用户设置 | `is_top` / `is_mute` / `at_me` / `at_me_read_seq` |
| 本机水位 | `local_max_seq` / `cleared_max_seq` / `trim_max_seq` / `hidden_max_seq` |
| 本机状态位 | `hidden_at` / `cleared_at` / `link_invalid` / `pending_sync`（"已读上报/拉取待重试"标记） |
| 诊断 | `history_origin`（恒 `'local'`，**不参与任何门控**） |
| **已废弃** | `has_gap`（v5.1 删除缺口机制）、`unread_pending`（v5.0 删除同步器）—— **列保留（避免迁移成本），代码不再读写** |

### 4.3 `im_deleted_msgs`
- 主键：`owner_uid + msg_key`；
- **双键写入**：删除时同时写 `msg_id`（若有）与 `client_msg_id` 两条记录（旧实现只写 `msg_id || client_msg_id`，漫游会把本机删掉的消息复活）；
- 附列 `conv_id` / `seq`：支持按会话清理与诊断；
- 治理：每账号上限 **5000 条 + 90 天 TTL**。

### 4.4 约定与存储位置
- 适配器约定：`schema.js` 归一化 / `sqlite.js` DDL + CRUD / `idb.js`（H5 无模式）；`owner_uid` 主键首段；diff-only；批量单事务。
- App：新增列走 `ensureColumn` 通用补列；H5：`messages` 的 keyPath 为 `[owner_uid, client_msg_id]`，**按会话读取必须走 `by_conv_seq` 三段索引**。
- 存储位置：`DB_NAME = '_doc/im_cache.db'` = `plus.io.PRIVATE_DOC`。**不得改用缓存目录**（覆盖安装保留的前提）。

---

## 5. 取数模型（漫游）

### 5.1 会话列表：全量拉取 + 并集合并
| 项 | 处置 |
|---|---|
| 触发 | 启动/登录、IM 首页 `onShow`（节流）、WS 重连（`sync` 帧） |
| 请求 | `GET /conversation/list`（一次全量） |
| 处理 | **并集合并**（见下），**绝不整体替换** |
| 失败 | 保留本地列表，不阻塞；下次时机重试 |

```
for s in 服务端列表:
  l = 本地[s.conv_id]
  1) 服务端没有但本地有的会话 → 保留（退群/删好友/本机独有）
  2) 本机已删（hidden_at>0）且 s.last_msg_time <= hidden_at → 跳过（不显示）
     否则 hidden_at>0 且 s.last_msg_time > hidden_at → 复活（清 hidden_at 并入库，按 hidden_max_seq 过滤旧消息）
  3) 本机已清空（cleared_at>0）且 s.last_msg_time <= cleared_at → 只更新非展示字段；
     预览保持空、未读保持 0（服务端旧预览/未读不得回流）
  4) 未读：直接采用服务端值（受 3) 的"清空保护"约束）
  5) 预览素材：更新 srv_last_msg_*（仅当服务端时间更新或不更旧时）
  6) 预览正文：**本地渲染**（§6）—— 本机有消息用本地消息；否则用 srv_last_msg_* 素材
  7) 保留本地 at_me；本机状态位（hidden_at / cleared_at*_max_seq / trim_max_seq /
     local_max_seq / link_invalid）永不被服务端覆盖
```

### 5.2 进入会话：本地优先 + 只拉最新一页（漫游口径，v5.2）
```
enterConversation(convId):
  ① 本地窗口（≤50 条，过拉取侧过滤）→ SET_MESSAGES → scrollReady=true   # 毫秒级，不等网络
  ② 后台（fire-and-forget）——**漫游语义：只拉"最新一页"，与未读无关**：
     if 本地无可见消息 || stale(srv_last_msg_time > 本地末条时间):
        fetchHistory(page=1, size=50) → 拉取侧过滤（§5.4）→ ingestServerMessages   # 落库（写队列）
        （仅此一页；更早的历史/未读区间一律"上滑时才拉" —— 漫游按需，不丢数据）
  ③ 清零与上报（INV-2，必须晚于落库）：
     await whenFlushedTo(convId, 本次入库最大 seq / 本地最大 seq)
     清零未读（内存 + 落库；属主动写）
     上报值 = max(srv_last_read_seq, local_max_seq, 本页最大 seq)
                                                    # 不再计算"连续水位"：漫游下缺口是常态，
                                                    #  且 getMsgSeqStats + getMessageSeqs + getDeletedSeqsByConv
                                                    #  在 H5 是 3 次全量扫描
     markRead 成功 → 完成；失败 → pending_sync=1，下次重试
  ④ 保留窗口裁剪（trim，节流 60s/会话）—— 不做缺口检测（v5.1 删除）
```
> **v5.2 变更（漫游口径）**：删除"按未读拉取"的两个残留条件——旧触发条件里的 `unread > 0`（`store/im.js:1845`）
> 与循环内的"未读区间已覆盖即停止"（`:1861-1863`）。口径改为：**进会话即清零未读**，默认只显示最新一页；
> 未读区间里更早的消息不自动入库，用户上滑时按页拉回。这也使"逐页 ingest / 累积 N 页一次投影"的讨论作废
> （现在进会话最多 1 页）。

### 5.3 上滑翻历史（v5.2：预取 + 本地优先 + 来源标记）
1. **预取（新增，§13.3 D27）**：`scrollTop < 300px` 触发 `prefetchOlderPage(convId)` —— 拉 `page+1`、
   **只入库、不进内存窗口**（不改当前视图、不插 DOM），落库成功后推进游标（红线晚于落库）；
   `_prefetchedPage` 防重复、500ms 节流、失败静默回退。等用户真正滑到顶部时，第 2 步直接命中 → **零请求**；
2. **本地优先**：取"早于当前内存窗口最早 seq、`seq > base`、过拉取侧过滤"的最近 50 条
   （H5 走 `by_conv_seq` **索引游标**，只读 50 行；旧实现是全量读 + JS 排序）→ 有则合并渲染、**不发请求**，返回 `'local'`；
3. **本地掏空**：`fetchHistory(page+1, 50)` → 拉取侧过滤 → `ingestServerMessages`（投影先行 → 立即上屏）→
   **游标推进晚于该页落库**（§3.3-3）→ 返回 `'network'`；
4. 服务端到底（本页 < 50 条 / 整页被水位过滤）→ 顶部提示"没有更多消息"（返回 `'end'`）；
5. **页面释放时机**（§13.3 D30）：来源 `'local'` → `nextTick` + 1 帧完成锚定并释放 `loadingOlder`；
   来源 `'network'` → 保留 80ms 锚定 + 150ms settle；
6. **不做缺口检测/自动补齐**（v5.1 删除 `has_gap` / `backfillConvGap`）：漏读由"再次进会话拉最新页 + 上滑续拉"自然闭合。

### 5.4 拉取侧过滤（漫游下的"删除/清空不回流"）

```
filterForIngest(conv, msgs):
  丢弃 if 命中墓碑（msg_id 或 client_msg_id 任一命中，§7.1）
  丢弃 if seq > 0 && seq <= max(cleared_max_seq, trim_max_seq)          # 清空水位 ∪ 裁剪水位
  丢弃 if 会话已删除(hidden_at>0) && seq > 0 && seq <= hidden_max_seq    # 删除水位（复活后只显示新消息）
  否则：以 seq 为准合并（同 seq 覆盖；保留本地 is_played / local_path 等本地专属字段）
```

| 语义 | 本机记录 | 拉取侧过滤 |
|---|---|---|
| **单删消息** | `im_deleted_msgs`（双键，跨启动持久） | 入库前双键校验 → 漫游**不会**拉回本机已删消息。**墓碑不跨设备**：卸载重装/换设备后墓碑丢失 → 该消息随漫游恢复，**产品已确认接受**（文案说明"删除仅在本机生效"） |
| **清空会话** | `cleared_at` + `cleared_max_seq` | `seq <= cleared_max_seq` 一律丢弃；**一旦本页最旧 seq <= cleared_max_seq 即停止翻页** |
| **删除会话** | `hidden_at` + `hidden_max_seq` | 隐藏期间无入口、不主动拉取；仅"新消息"（`last_msg_time > hidden_at`）触发复活；复活后按 `hidden_max_seq` 过滤旧消息 |

### 5.5 预览素材契约（v5.1 核心，替代 v5.0 的"懒拉最后一页"）

> **目标**：全量会话的第二行正文都能**本地渲染**（与聊天页同源），且**零额外请求**、不依赖用户上滑。

#### 5.5.1 为什么不是"用服务端已渲染文案"

服务端 `last_msg_content` 现状是**已渲染文案**（`[图片]`、`撤回了一条消息`、`[语音通话] 通话时长 02:30`），与前端本地渲染口径**不一致**（§6.4 列出的 3 类缺陷）。因此改为：服务端把该字段写成**原始消息素材**，前端用**同一套渲染函数**处理。

#### 5.5.2 字段语义（**不新增字段**，只改 `last_msg_content` 的载荷）

| 字段 | 约定 |
|---|---|
| `last_msg_type` | 原始 `msg_type`（1..8），不变 |
| `last_msg_sender` | 原始 `from_user_id`，不变（群聊可取到具体发言人；**撤回场景也必须保真**，见 5.5.4） |
| `last_msg_time` | 原始 `send_time`（毫秒），不变 |
| **`last_msg_content`** | **写"原始 content"**：文本=正文；其它类型=发送时写入的 content 字符串（JSON 原样透传）。**唯一例外：撤回写 `[撤回了一条消息]`**（服务端已有行为，仅需对齐文案） |

逐类型：

| 最后一条消息 | `last_msg_content` | 前端渲染结果 |
|---|---|---|
| 文本(1) | 正文纯文本（**现状即如此，无需改**） | 正文（@user_id 会本地映射为 @昵称） |
| 图片(3)/语音(4)/文件(5)/视频(7,8)/表情(2) | **原始 content 字符串**（原样透传） | `[图片]` / `[语音]` / `[文件]` / `[视频]` / `[动画表情]` |
| 系统(6) | **本期保持现状**（服务端渲染文案；是否透传原案另行沟通） | 按文本显示（`[语音通话] 通话时长 02:30` 等） |
| 撤回 | `[撤回了一条消息]` | `发言人: [撤回了一条消息]`（§5.5.4） |
| 存量老数据 | 仍是文案（如 `[图片]`） | 解析不出结构化 → 当文本显示 → **恰好正确** |

#### 5.5.3 前端解析算法（可直接落地）

```js
// 由会话的服务端素材还原"最后一条消息"最小对象，喂给既有的 previewOfMsg / convPreviewWithSender
function srvLastMsgOf(conv) {
  const type = Number(conv.srv_last_msg_type) || 0;
  const raw  = String(conv.srv_last_msg_content == null ? '' : conv.srv_last_msg_content);
  const common = {
    from_user_id: conv.srv_last_msg_sender || '',
    conv_type: conv.conv_type,                       // 本机已有 → 系统消息双视角正确
    create_time: Number(conv.srv_last_msg_time) || 0,
    status: MSG_STATUS.SUCCESS,
  };
  if (!raw) return type ? Object.assign({ msg_type: type, content_json: {} }, common) : null;  // 类型占位
  if (type === MSG_TYPE.TEXT) {                      // 文本一律当正文（含撤回文案）
    return Object.assign({ msg_type: MSG_TYPE.TEXT, content_json: { text: raw } }, common);
  }
  const obj = tryParseJsonObject(raw);               // 仅当 trim 以 { 开头、parse 成功且为对象
  if (obj) return Object.assign({ msg_type: type, content_json: obj }, common);                // 结构化 → 原始类型
  // 非结构化（撤回文案 / 老数据文案 / 系统文案）→ 降级为 TEXT 原样显示，避免被类型分支吞掉
  return Object.assign({ msg_type: MSG_TYPE.TEXT, content_json: { text: raw } }, common);
}
// 渲染：convPreviewWithSender(srvLastMsgOf(conv), state)
```

**为什么这套算法"前端一定能实现、且可灰度"**
1. 复用既有 `normalizeContent` / `previewOfMsg` **无需新解析器**；
2. **降级为 TEXT** 是关键：媒体类型的 `previewOfMsg` 分支会忽略 content（`case IMAGE → '[图片]'`），若不降级，"撤回文案/老数据文案"会被吞掉；
3. **后端分批改也不会出现坏展示**：新数据走结构化分支、老数据走文本分支，两者都正确。

#### 5.5.4 撤回预览（含发言人）

| 场景 | 列表预览 |
|---|---|
| 群聊 · 他人撤回 | `张三: [撤回了一条消息]` |
| 群聊 · 自己撤回 | `我: [撤回了一条消息]` |
| 单聊 | `[撤回了一条消息]`（沿用现有 `convPreviewWithSender` 口径：单聊不加发言人） |

**实现依赖（必须满足）**：
- 文案对齐：前端 `previewOfMsg` 输出 `[撤回了一条消息]`，**服务端也写这个带方括号的文案**（现状是不带方括号）；
- **发言人保真**：服务端撤回时 `last_msg_sender` **必须仍返回撤回者 `user_id`**（现状被置空 → 群聊拼不出发言人）；
- 前端过渡兜底：收到 WS `recall` 帧（携带 `from_user_id`）时，把该 `from_user_id` 写入会话行的 `srv_last_msg_sender`，并 `recomputeConvPreview` —— 使在线场景**在后端修正前即可正确显示**；
- 本地路径天然正确：本机有该消息时 `status=RECALLED` → `previewOfMsg` 直接输出 `[撤回了一条消息]`，群聊由 `convPreviewWithSender` 加发言人（`store/im.js:539-556`）。

### 5.6 未读与角标

| 场景 | 口径 |
|---|---|
| 列表合并 | 未读 = **服务端 `unread_count`**（受"清空保护"约束）；红点**立即显示** |
| WS 实时消息 | 本地未读 **+1**（同时落库），红点与消息**同时**出现 |
| 进入会话 | 落库成功后**清零**（内存 + 落库）→ 上报 `max(srvLastRead, contiguous_max_seq)`（INV-2） |
| 上报失败 | 保留 `pending_sync=1` 重试；服务端未读未归零时，下次列表合并会把未读覆盖回来（红点重现，但本地已有消息 → 不再"点进去没有"） |
| 桌面角标 | Σ `unread_count` |

### 5.7 本地保留窗口与 `trim_max_seq`
| 项 | 口径（默认值，可调） |
|---|---|
| 每会话保留窗口 | 最近 **2000 条**；超限按 `seq` 升序裁剪最旧，被裁掉的最大 `seq` 写入 `trim_max_seq` |
| 全局上限 | 20 万条或 200MB，超限按 LRU（会话最近访问时间）裁剪 |
| 裁剪保护 | **不裁剪**发送中/失败消息、未读区间消息 |
| 水位统一 | **拉取过滤 / 翻页起点 / 连续水位计算**一律取 `base = max(cleared_max_seq, trim_max_seq)`；**裁剪不触发补拉**（只有用户上滑才拉更早历史） |

---

## 6. 会话列表预览（本地渲染唯一路径）

### 6.1 两个数据源、一个渲染器

```
recomputeConvPreview(convId):                     # 实现名；写 last_msg_preview/type/time + 落库
  msg = 内存 state.messages[convId] 中"可见的最后一条"（过拉取侧过滤）
  if (!msg) msg = srvLastMsgOf(conv)              # 本机无消息 → 用服务端素材（§5.5.3）
  if (msg)  last_msg_preview = convPreviewWithSender(msg, state)
  else      → 类型占位（§6.3）
```
**触发时机**：消息落库后（收 / 发 / 拉取 / 转发 / 引用回填）、撤回（含 recall 帧）、编辑、删除消息、清空会话、群成员就绪（重算昵称）、会话首次创建、列表合并。

### 6.2 排序口径
排序用 `last_msg_time`（本地优先；本机无消息时用 `srv_last_msg_time`），保证"预览与排序同源"。乐观消息用本地 `Date.now()`，与服务端时间可能有偏差（既有问题，不更差）。

### 6.3 类型占位（**不含正文**）
| 情形 | 显示 |
|---|---|
| 素材为空但有类型（`last_msg_type` 有值、content 为空） | 类型占位：`[图片]`/`[语音]`/`[视频]`/`[文件]`；文本类型留空 |
| 既无素材也无类型 | 空 |

### 6.4 本地渲染修掉的三类缺陷（服务端文案做不到）
1. **撤回状态**：服务端文案不带方括号且（若不修正）无发言人；
2. **群通话视角**：本地渲染可按 `conv_type` 出群/单聊双视角；
3. **昵称退化**：发言人 / @ 昵称由本地关系链解析（好友备注 > 群名片 > 群成员昵称），不必依赖服务端 raw 字段。

---

## 7. 删除语义（全部纯本机）

### 7.1 删除单条消息（任意消息）
- UI：删除项对**所有消息**可见；撤回仍仅自己 + 窗口内，两者并存；
- 顺序（红线 §3.3-4）：
  1. 写墓碑：**`msg_id` 与 `client_msg_id` 两条都写**（附 `conv_id`/`seq`）→ 落库成功；
  2. 删本地消息行（物理删除）；
  3. 内存移除 → `recomputeConvPreview`（预览回退为上一条）→ 若删的是带 `at_me` 的消息则一并清 `at_me`；
  4. 媒体联动删缓存（§7.4）；若语音在播 → `voiceAudio.stop()`。
- 边界：删除"发送中"消息 = 取消（ACK/补拉回来也按墓碑过滤）；删除他人消息只影响本机。

### 7.2 清空会话 / 删除会话 / 清空全部
| 操作 | 步骤 | 不调用的接口 |
|---|---|---|
| **清空会话** | ① 删 `im_messages(convId)` + 清媒体；② 写 `cleared_at` / `cleared_max_seq` / `local_max_seq=0`；③ 会话项保留、预览清空、未读清零 | `/conversation/clear` |
| **删除会话** | ① 删 `im_messages(convId)` + 清媒体；② 写 `hidden_at=now` / `hidden_max_seq=最新 seq` / `local_max_seq=0`；③ 内存移除会话项 | `/conversation/delete` |
| **清空全部** | ① 所有会话按"清空会话"处理；② `db.clearFileCache()`；③ 墓碑**保留**（防回流）；④ 预览/未读全清 | `/conversation/clear`（原遍历） |

**隐藏/复活判定**：`hidden = hidden_at>0 && lastSeenMsgTime <= hidden_at`；`revive = hidden_at>0 && lastSeenMsgTime > hidden_at`。

### 7.3 关系链失效（删好友 / 退群 / 被踢 / 解散）
- **绝不删除 `im_messages`**；置 `link_invalid=1`，**会话保留在列表**；
- UI 提示"该聊天已失效，无法发送"，**发送入口统一拦截**；
- 用户可主动"删除该聊天"（走 7.2）；
- 依赖 §5.1 的并集合并：服务端不再返回该会话时也不能被顶掉。

### 7.4 媒体缓存联动删除（含"不复活"）
```
releaseMediaOfMessages(msgs):                 # 异步、幂等、"宁可少删"
  urls = content.url + content.thumbnail（兼容旧 cover/thumb）
  for u in urls:
      if !u: continue
      if stillReferenced(u): continue         # 三层校验，任一命中即不删
      download.releaseUrl(u)                  # 删文件 + 删表行

stillReferenced(u):
  ① 库里是否还有未被墓碑/水位过滤的消息引用 u
  ② 内存 state.messages 中是否还有
  ③ 查询失败 = 视为仍被引用（保守）
```
- 下载中删除消息 → `cacheMedia` / `registerLocal` **写回 `im_file_cache` 之前**校验引用；已无引用 → 丢弃文件、不写表（**不复活**）；
- 清空全部 / 设置页"清理缓存" → `clearFileCache()`；完成后 `uni.$emit('im-cache-cleared')`。

---

## 8. 引用、定位、转发（v5.1 改为"按需远程 + 入库 + 响应式"）

### 8.1 为什么必须联网（结论前置）

- 引用摘要（`content.quote`）**在发送时就被压平**：文本消息走 `buildWireContent` 只取 `content.text`（`utils/im/message.js:9-16`），`quote` 没上服务端；
- 接口再明确"引用摘要不随推送下发"，接收方只有 `ref_msg_id`（`utils/im/message.js:187-189`）；
- 因此**服务端并不持有摘要**：接收方（以及重新拉取的发送方）只能靠 `ref_msg_id` 去本地/远程找原消息。

### 8.2 引用气泡（三级 + 响应式）
```
渲染：
  ① content.quote 快照命中 → 直接渲染（自己发的那条、媒体消息可能自带）
  ② 本地库（内存 → 库，按 ref_msg_id 双键匹配）命中 → 渲染
  ③ 未命中 → 显示占位：
        resolving（已发起查询）→ "加载中…"
        missing（确认取不到） → "原消息已不可见"
     后台：fetchMessage(ref_msg_id) → **入库**（§9）→ 通知该气泡重渲染
              ↓ 失败（已删除/无权限）
           置 missing → "原消息已不可见"
```
- **不阻塞首屏**、不阻塞气泡首次渲染（占位先上，回来自动替换）；
- 同一 `ref_msg_id` 只查一次（组件内 `quoteDbResolved` 幂等）；
- 现状代码已实现"本地库 → 远程单条入库"（`components/im/msg-bubble.vue:560-576` → `im/fetchMessageIntoLocal`），v5.1 要补的是：**占位三态**与**"点引用条打开详情"（`onQuoteTap`）也走远程兜底**（现状只查到本地库就 toast）。

### 8.3 定位（@我 / 引用跳转）
```
① 内存窗口命中 → 滚动 + 高亮
② 本地库命中（窗口外）→ 需先"进窗口"：
     若命中位置与当前窗口不相邻 → 用 eq 定向拉页（见下）
③ 定向拉页（v5.1，「估算 + 一次校正」）：
    targetSeq = fetchMessage(id).seq          # 仅当内存/本地库都没命中时才走远程单条
    newestSeq = conv.local_max_seq；若为 0（本机从未拉到该会话）→ 先拉 page 1 拿到真实最新 seq
    d = newestSeq - targetSeq
    page = floor(d / 50) + 1                  # ★ 必须 floor：服务端分页为
                                              #   ORDER BY conv_seq DESC LIMIT 50 OFFSET (page-1)*50
                                              #   目标 = 第 (d+1) 新的消息 → page = floor(d/size)+1
     → fetchHistory(page, 50) → 拉取侧过滤 → 入库 → 进入窗口 → 滚动 + 高亮
     → 未命中则用"该页真实 seq 区间"**校正一次**（最多再 1 次请求）：
          目标 > 页最大 seq → page -= 1
          目标 < 页最小 seq → page += ceil((页最小 seq - 目标 seq) / 50)
          仍不命中 → ④（服务端删消息 / 本地水位过滤造成的偏移在此收敛）
④ 都失败 → toast："未找到@我的消息" / "未找到引用的消息"
```
- **删除"串行翻页 ≤5 次"的旧定位**（深历史会白拉 250 条仍失败）；
- **单条注入 ≠ 可定位**：单条入库的消息不在窗口内、列表无 DOM，无法滚动 —— 这正是必须"定向拉页"的原因；
- **不依赖 `total`**：`fetchHistory` 是否返回 `total`（`message.js:227-230`）不影响定位，无需改其返回结构；
- 旧稿的 `ceil(d/50)+1` 是**错的**：`d` 非 50 整除时多算一页（实测 page 1 返回 `735,734,…` 递减 1，符合 `OFFSET` 分页）→ 拉错页、定位直接失败；本稿必须用 `floor`。

### 8.4 转发页
目标 = **本地会话 ∪ 好友 ∪ 我加入的群**（去重），支持转发给从未聊过的好友。

---

## 9. 硬约束：所有远程取数必须入库

> 凡"远程请求拉回来的业务数据"，都必须经归一化 → 入库（写队列或先落库）→ 由本地镜像投影展示；**禁止"只进内存"或"只用于一次性展示"**。

| 远程来源 | 处置 |
|---|---|
| `GET /conversation/list` | 入库 + 并集合并（§5.1），同时作为**预览素材**来源（§5.5） |
| `GET /message/list/{conv}`（分页历史 / 定向拉页） | 统一走 `ingestServerMessages`（进会话 / 上滑 / 定向拉页 / 通话补拉） |
| `GET /message/{msg_id}`（单条：引用回填 / 定位探测） | 现状已入库（`im/fetchMessageIntoLocal`，含拉取侧过滤）；**保持** |
| 发送 / 撤回 / 编辑 / 转发的响应 | 主动写：先落库再生效 |
| 关系链：好友 / 群 / 群成员 / 群名片 | 先落库后投影 |
| 好友申请 `pending` | 入库 `im_friend_requests` |
| 群资料 / 好友资料页 | 需入库（`upsertGroup` / `upsertFriend`） |
| 未读汇总等聚合值 / 搜索结果 / 在线与输入中 / 通话信令 / 下载进度 | **豁免** |

**验收**：抽查任一远程请求（含引用单条、群/好友资料页），**重启后仍能从本地库读回**。

---

## 10. 关键时序图

### 10.1 冷启动 / 登录
```mermaid
sequenceDiagram
  autonumber
  participant App as IM store
  participant DB as 本地库
  participant API as IM HTTP
  participant WS as WebSocket
  App->>API: token / fetchMe
  App->>DB: setActiveUid + initDB（按 owner_uid 隔离）+ 载入墓碑
  App->>DB: 预热 friends / groups + 读本地会话快照
  App-->>App: 立即渲染首页（秒开，未读取本地值）
  App->>API: GET /conversation/list（全量）
  API-->>App: 会话列表（unread_count / last_read_seq / last_msg_* 原始素材）
  App->>DB: SET_CONVERSATIONS 并集合并（墓碑/水位/状态位保护）+ 写队列
  App-->>App: 列表更新：未读=服务端值；**预览本地渲染**（本机无消息→素材渲染）
  App->>WS: connect → sync 帧 → 再执行一次列表合并
```

### 10.2 收到新消息（WS `message` 帧）
```mermaid
sequenceDiagram
  autonumber
  participant WS as WebSocket
  participant Store as IM store
  participant M as 内存镜像
  participant UI as 列表/聊天页
  participant WQ as 写队列
  WS-->>Store: message 帧（conv_id / msg_type / content / conv_seq）
  Store->>Store: 拉取侧过滤（墓碑 / 清空∪裁剪水位 / 已删会话）
  alt 命中过滤
    Store-->>Store: 丢弃（不投影、不入库）
  else 通过
    Store->>Store: 本地无该会话 → convFromMsg + UPSERT_CONVERSATION
    par 投影
      Store->>M: 插入消息（去重）+ 未读+1 + 推进 local_max_seq + 预览重算
      M->>UI: 立即刷新（气泡/列表）+ 非当前会话通知
    and 持久化
      Store->>WQ: 入队（幂等）
      WQ->>DB: 50ms / 20 条 → 单事务 flush
    end
  end
```

### 10.3 自己发送消息（主动写）
```mermaid
sequenceDiagram
  autonumber
  participant UI as 聊天页
  participant Store as IM store
  participant DB as 本地库
  Store->>UI: 发送
  Store->>DB: ① 先落库：乐观消息（status=SENDING）
  Store-->>UI: ② 再投影（发送中）
  Store->>Store: WS 发送 → message_ack / HTTP 兜底
  Store->>DB: 回填 msg_id / seq（先落库）
  Store-->>UI: 投影更新；新会话按响应 conversation_id 迁移（内存 + 库）
```

### 10.4 进入会话（核心）
```mermaid
sequenceDiagram
  autonumber
  participant U as 用户
  participant Page as chat.vue
  participant Store as IM store
  participant DB as 本地库
  participant API as IM HTTP
  U->>Page: 点击会话
  Page->>Store: enterConversation(convId)
  Store->>DB: 读会话 + 本地消息窗口（过拉取侧过滤）
  Store-->>Page: SET_MESSAGES + scrollReady=true（秒开）
  Note over Store,API: 以下后台执行，不阻塞渲染
  alt 本地无消息 / 有未读 / 陈旧
    loop page=1..10（收敛：本页最旧 seq <= 本地最早 seq，且覆盖未读区间）
      Store->>API: GET /message/list?page&size=50
      API-->>Store: 页消息 → 拉取侧过滤
    end
    Store->>DB: ingest（写队列批量）
  end
  Note over Store,DB: ★ INV-2：落库完成前不清零、不上报
  Store->>DB: await whenFlushedTo(本次最大 seq)
  Store->>Store: 清零未读（内存 + 落库）
  Store->>API: POST /message/read {last_read_seq = max(srvLastRead, contiguous_max_seq)}
  Store->>DB: 保留窗口裁剪 → trim_max_seq（无缺口检测）
```

### 10.5 引用回填 / 定位（v5.1 新增）
```mermaid
sequenceDiagram
  autonumber
  participant UI as 气泡/聊天页
  participant DB as 本地库
  participant Store as IM store
  participant API as IM HTTP
  UI->>UI: 渲染引用块 → 快照/本地库未命中 → 显示"加载中…"
  UI->>Store: fetchMessageIntoLocal(ref_msg_id)
  Store->>API: GET /message/{id}
  API-->>Store: 单条消息
  Store->>Store: 拉取侧过滤（本机已删/清空 → 丢弃）
  Store->>DB: 入库（写队列）
  Store-->>UI: 响应式补正（"加载中…" → 真实引用）
  Note over UI,API: 失败 → "原消息已不可见"
  alt 点击定位
    UI->>Store: 定向拉页（单条拿 seq → 估算 page → 拉该页 → 入库）
    Store-->>UI: 消息进入窗口 → 滚动 + 高亮
  end
```

---

## 11. 文案口径（最终）

| 场景 | 文案 |
|---|---|
| 删除会话 | "删除后**仅在本机**移除该聊天，不影响其他设备" |
| 删除消息（自己/他人） | "**仅在本机删除**该消息，其他设备仍可见" |
| 清空会话 | "将清空本机聊天记录，**不影响其他设备**" |
| 清空全部 | "将清空**本机**全部聊天记录，不影响其他设备、不删除好友与群" |
| IM 首页/设置页说明 | "**聊天记录仅保存在本机**，更换设备或重新安装应用后不会恢复" |
| 空列表 | "本机暂无聊天记录"（附一条说明） |
| 加载更早历史到服务端尽头 | "没有更多消息" |
| 列表预览（素材未到位 / 无正文） | 类型占位：`[图片]`/`[语音]`/`[视频]`/`[文件]`；文本类型留空 |
| 撤回（含发言人） | 群聊：`张三: [撤回了一条消息]` / `我: [撤回了一条消息]`；单聊：`[撤回了一条消息]` |
| 引用占位（加载中 / 取不到） | "加载中…" / "原消息已不可见" |
| 定位失败 | "未找到@我的消息" / "未找到引用的消息" |
| 关系链失效会话 | "该聊天已失效，无法发送" |
| 单删消息在多端 | 删除仅在本机生效；其他设备/重装后仍可见 |

---

## 12. 改造清单（文件级）

### 12.1 删除（历史遗留，本次必须移除）
| 项 | 位置 |
|---|---|
| `unread_pending` 的全部读写与展示口径 | `store/im.js`（列表合并、`SET_CONV_UNREAD_ZERO`、`previewFieldsOf`、清空/重置分支） |
| 后台同步器（`syncUnreadConversations` worker / 超时兜底 / `SET_CONV_UNREAD_SYNCED` / `SYNC_*` 常量） | `store/im.js` |
| 预同步 `ingestUnreadRange`（逻辑并入 §5.2 主拉取） | `store/im.js` |
| **`has_gap` + `backfillConvGap` + `SET_CONV_GAP` + `getMsgSeqStats` 的缺口判定** | `store/im.js`、`utils/im/adapters/*`（字段保留、判定删除） |
| 预览的服务端文案直显 | `previewFieldsOf`、`SET_CONVERSATIONS` 对应分支 |
| 白名单② `fromPush` 机制 | `App.vue`、`pages/im/chat.vue`、`enterConversation` |
| 定位的"串行翻页 ≤5 次" | `pages/im/chat.vue` `resolveMessageForLocate` |

### 12.2 新增 / 修改
| 项 | 位置 |
|---|---|
| `srvLastMsgOf(conv)`（素材 → 消息对象，§5.5.3） | `store/im.js` 或 `utils/im/conversation.js` |
| 墓碑**双键**写入与校验 | `deleteMessage`、`isVisibleMsg` / 拉取侧过滤 |
| 撤回发言人兜底（recall 帧 → `srv_last_msg_sender` + 预览重算） | `store/im.js` `onRecall` |
| 引用/定位三点：`onQuoteTap` 远程兜底、定位改定向拉页、占位三态 | `pages/im/chat.vue`、`components/im/msg-bubble.vue` |
| `fetchHistory` 返回 `total`（估算页码用） | `utils/im/message.js` |
| 墓碑 TTL/上限清理 | `store/im.js`（启动时清理） |

### 12.3 存储层
- `schema.js`：`messageValues/Equal`、`conversationValues/Equal`、`deletedMsgValues/Equal`、`friendRequestValues/Equal`、`memberValues/Equal`（含 `card`）；
- `sqlite.js`：四张表 DDL + `im_group_members.card` + CRUD（`countMessagesReferencingUrl` / `migrateMessagesToConv` / `updateGroupMemberCard` / `getDeletedSeqsByConv`）+ `ensureColumn` 补列；
- `idb.js`：`messages` 按会话读取**必须走 `by_conv_seq`**；`conversations` / `deleted_msgs` / `friend_requests` store；群成员 `card`；
- `db.js`：门面转发；`clearChatData` 清聊天类三表、保留好友申请与关系链；暴露 `deleteFileCacheByUrl`；
- `download.js`：`releaseUrl(url)`；`cacheMedia` / `registerLocal` 写回前校验引用；
- `writeQueue.js`：50ms / 20 条单事务 flush、幂等、失败有限重试、`whenFlushedTo(seq)`、`purgeConv`、`reset()`。

### 12.4 状态层（`store/im.js`）
- `SET_CONVERSATIONS`：并集合并 + 预览素材更新 + 预览本地渲染（§5.1）；
- `enterConversation`：本地优先 + 条件拉取（收敛 + 覆盖未读区间）+ **清零晚于落库**；
- `loadMoreMessages`：本地优先 + 游标晚于落库（无缺口机制）；
- `recomputeConvPreview`：预览唯一入口（本地消息 → 素材 → 类型占位）；
- 删除族：`deleteMessage`（双键墓碑）/ `clearMessages` / `deleteConversation` / 清空全部；
- `onConversationUpdate`：`deleted=true` 只置 `link_invalid`；帧字段写入 `srv_*`；
- `onRecall`：撤回状态落库 + **recall 帧 `from_user_id` 写入 `srv_last_msg_sender`** + 预览重算；
- `resolveNewConv`：用响应 `conversation_id`（内存迁移 + `migrateMessagesToConv` + 删临时会话行）；
- `syncConvLatest`：只保留"新产生"消息 + 撤回/编辑覆盖；
- `markRead`：连续水位 + `whenFlushedTo`；
- 状态位落库：置顶/免打扰/@我/@我已读水位/群名片。

### 12.5 页面 / 组件层
- `pages/im/chat.vue`：`scrollReady` 解耦；`messages` 过滤；删除菜单对任意消息可见；**定位改定向拉页**；`link_invalid` 提示 + 发送拦截；文案；
- `components/im/msg-bubble.vue`：引用三级 + 占位三态 + 远程兜底（已具备大部分）；
- `pages/im/index.vue`：`onShow` 全量合并；入群本地 upsert；删除会话文案；
- `pages/im/forward.vue`：多来源去重；
- `pages/im/group-info.vue` / `friend-info.vue`：保留记录 + `link_invalid`；清空纯本机；文案；
- `pages/im/settings.vue`：清空全部纯本机 + `clearFileCache` + `im-cache-cleared`；
- `App.vue`：移除 `fromPush`。

---

## 13. 待修缺陷清单（执行前必读，已逐条核对代码）

### 13.1 随 §12.1 删除而消失（不需单独修）
| # | 现象 | 证据 |
|---|---|---|
| D1 | 列表有红点/预览、点进去没有消息 | 进入会话先清零并清 `unread_pending`（`store/im.js:1810-1813`），拉取在并发后台且失败静默（`:1802-1804`） |
| D2 | 正在看的会话被 worker 直接标记已读、不校验消息是否入库 | `store/im.js:2364-2371` |
| D3 | 超时兜底把"待同步未读"当正式未读显示 | `store/im.js:2349-2357` |
| D4 | 第 21 个及之后的未读会话永远没有角标 | `SYNC_MAX_CONV = 20`（`:54/2344`） |
| D5 | 进会话双路并发拉同一未读区间 | `:1780` 与 `:2369` |

### 13.2 必须单独处理（含当前状态）

| # | 现象 | 证据 | 处置 | 状态 |
|---|---|---|---|---|
| D6 | 预览用服务端渲染文案上屏（INV-3） | `previewFieldsOf`、`SET_CONVERSATIONS` | 改为 `srvLastMsgOf` 素材渲染（§5.5.3） | ✅ **已改**（v5.1） |
| D7 | **墓碑漏 `client_msg_id`**：漫游后本机删掉的消息可能复活 | `msgKeyOf` 取 `msg_id \|\| client_msg_id`；删除只写 `key` 与 `msg_id` | 双键都写、双键校验 | ✅ **已改**（v5.1：`deleteMessage` 写三键 → 去重为 msg_id/client_msg_id；`isVisibleMsg` 双键校验） |
| D8 | 墓碑内存集合启动全量加载、只增不删 | `initIM` 载入 `_deletedKeys` | 加 5000 条 + 90 天 TTL 清理 | ✅ **已改**（v5.1：新增 `db.pruneDeletedMsgs`，启动时先治理再载入） |
| D14 | **进会话只拉最新 1 页**：未读 >50 时其余未读不入库，随后未读被清零 | `enterConversation` 只 `fetchHistory(page=1,size=50)` | 循环收敛：与本地最早 seq 重叠 / 覆盖未读区间 / 到底，10 页保护 | ✅ **已改**（v5.1） |
| D21 | 进入会话"清零未读"早于落库（INV-2） | 同步清零 + 清 pending | 拉取 → `whenFlushedTo` → 清零 → 上报；拉取失败不清零 | ✅ **已改**（v5.1） |
| D23 | 引用/定位三点缺失：① `onQuoteTap` 无远程兜底；② 定位"串行翻页 ≤5 次"；③ 占位缺"加载中" | `chat.vue` / `msg-bubble.vue` | 按 §8.2 / §8.3 改造 | ✅ **已改**（v5.1：远程兜底 + 定向拉页 `fetchHistoryPage` + 占位三态） |
| D24 | `has_gap`/`backfillConvGap` 仍在使用 | `getMsgSeqStats`、`backfillConvGap` | 按 §5.3-4 删除 | ✅ **已改**（v5.1：action/mutation/调用点全删；字段保留恒 0；连续水位计算保留） |
| D25 | **定位页号估算公式错误（多算一页）+ 无校正** | `chat.vue:1556` 用 `ceil((newestSeq - targetSeq)/50)+1`；服务端分页实为 `ORDER BY conv_seq DESC LIMIT 50 OFFSET (page-1)*50` | 改 `floor(d/50)+1` + 用返回页真实 seq 区间**校正一次** + `local_max_seq=0` 时先拉 page 1（§8.3）。`total` 不需要 | ✅ **已改（P1 本轮）**：`chat.vue` 定位已改 `floor` + 一次校正 + page 1 兜底；`fetchHistoryPage` 返回 `{count,min,max}` |
| D9 | 会话复活时 `hidden_at` 被旧值覆盖 | 复活分支 `:691-704` | 复活即清 0 并落库 | ✅ 已改（`:702/704`），需复跑 |
| D10 | 队列残留旧会话快照覆盖墓碑/未读 | `writeQueue.js:171-173` | `purgeConv` 同时清 msg 与 conv 条目 | ✅ 已改，需复跑 |
| D11 | 批量落库覆盖 `is_played` / `local_path` | `preserveLocalFields`（`:158`）用于 `:1903` / `:2484` | 统一回填 | ✅ 已改，需复跑 |
| D12 | H5 按会话读取用两段主键前缀 → 恒空 | `idb.js` 主键 `[owner_uid, client_msg_id]` | 改走 `by_conv_seq` | ✅ 已改（5 处），需复核 |
| D13 | 翻页游标推进早于落库 | `loadMoreMessages`（`:1964`） | `whenFlushedTo` 后推进 | ✅ 已改，需复跑 |
| D15 | 切号污染（残队列/水位/墓碑） | `destroyIM`（`:1252-1256`）、`writeQueue.reset` | `flushNow` → `reset()` → 清墓碑内存 | ✅ 已改，需复跑 |
| D16 | ~~`has_gap` 只记录不补齐~~ | — | **改为删除**（见 D24） | ⛔ 作废 |
| D19 | `resolveNewConv` 全量列表反查、库内消息不迁移 | `:2769` | 用响应 `conversation_id` + 库迁移 + 删临时会话行 | ✅ 已改，需复跑 |
| D17 | 入群后本地无会话 → 立即进会话为空 | `index.vue` + `ensureGroupConv` | 本地 upsert | ✅ 已改，需复跑 |
| D18 | 退群仍执行"移除会话" | `group-info.vue` | 改 `link_invalid` 保留 | ✅ 已改，需复跑 |
| D20 | @我已读水位 / 群名片只改内存 | `clearConvAtMe` / `setAtMeReadSeq` / `updateGroupMemberCard` | 补落库 | ✅ 已改，需复核 |
| D22 | ~~置顶/免打扰只改内存~~ | 已核实**无用户操作入口**，仅服务端帧更新且随帧落库（`:1610-1620`） | 无需处理 | ✅ 不适用 |

> **执行状态（v5.1 本轮已落地）**：§12.1 的删除项与 13.2 的上一批 🔴 项已改完（D6/D7/D8/D14/D21/D23/D24），
> D9–D20 为上一轮已完成、本轮保持；`has_gap` / `backfillConvGap` / `SET_CONV_GAP` 已从代码中移除，
> 字段保留（恒 0）避免 DB 迁移成本。
> **本轮新增**：D25（定位页号估算）与 §13.3 的加载更多性能项（D26–D34）。
> **P0 已落地**：D33（`pruneConvOf` 守卫 + 适配器 `beforeSeq <= 0` 不删）与 D34（H5 单事务批量删）。
> **P1 已落地**：§5.2 漫游口径（只拉最新一页、去未读驱动、上报简化）、D25（定位 `floor` + 一次校正 + page1 兜底）、
> D26（随 §5.2 自动消除）、D27（新增 `prefetchOlderPage` + 300px 触发）、D28（H5 索引游标读取）、
> D30（`'local'` 来源 `nextTick` 释放）。
> **P2 已落地**：D29（① ②：`mergeWindowMessages` 增量合并 + 渲染侧"已有序即跳过排序"）、D31（冷却仅在空结果/失败后）、
> D32（H5 裁剪改索引游标 + 分片删除）。**D29 ③（渲染上限/虚拟列表）经评估未做**，理由见 §13.3 备注。
> **待复测**：① 本地库是否留住历史（不再被清空）；② 上滑"首次联网、之后零请求"；
> ③ 定位到 300 条以前/@我 能一次拉对页并高亮；④ 未读 200 条进会话只显示最新一页且未读清零；
> ⑤ 连续上滑 10 页每页耗时无明显增长；⑥ 库里超 2000 条时裁剪不卡（H5）。
> **剩余**：仅 D29 ③（虚拟列表，按需另开）。下一步按 §14 逐条验收（重点：用例 4/7/8/13/14/15、19–23、29–33）。

### 13.3 上滑"加载更多"慢（v5.1 新发现，性能）

> 现象：上滑加载明显偏慢。**根因已确定 = D33**（本地历史根本存不住 + H5 每次 ingest 逐条事务删全表），
> D26/D27/D28/D29/D30 是叠加在这之上的固定成本。

| # | 现象 | 证据 | 处置 | 状态 |
|---|---|---|---|---|
| **D33** | 🔥 **根因：每次 ingest 都把该会话本地消息删光**。`pruneConvOf` 以 `cleared_max_seq`（未清空过的会话 = **0**）调用 `deleteMessagesByConv(convId, 0)`，而两端适配器都把 `0`（falsy）当作"无水位"→ **退化为删除该会话全部本地行**。结果："上一页刚入库、下一次 ingest 全删光" → 本地优先**永不命中**（每次翻页都必须联网）、秒开读不到本地历史、引用/定位本地命中全部失效。这也解释了为什么"翻页慢"是稳定的每页成本，而非偶发 | `store/im.js:210-220`（`pruneConvOf`）且 `:2427` 在**每次** `ingestServerMessages` 结尾调用；`sqlite.js:451-454`（`beforeSeq ? ' AND seq <= …' : ''`）；`idb.js:414-419`（`!beforeSeq \|\| …` + 逐条 `delByKey`） | ① `pruneConvOf` 加 `if (clearedMax > 0)` 守卫；② 两端适配器把 `beforeSeq <= 0` 视为"不删"，"删全部"改用显式无参调用 | ✅ **已改（P0 本轮）**：`store/im.js:211-220`（守卫）、`sqlite.js:450-464`、`idb.js:414-428`（`undefined/null` 才删全部） |
| **D34** | H5 `deleteMessagesByConv` 逐条 `delByKey`（N 个独立 IDB 事务，N 可达 2000）→ 主线程被上千次事务往返占住（D33 每次 ingest 都触发它，代价被放大成"每页都卡"） | `idb.js:414-419`（对照 `trimMessagesByConv` 已用 `batchDelete` 单事务：`idb.js:483`） | 改 `batchDelete`（单事务） | ✅ **已改（P0 本轮）**：`idb.js:414-428` |
| D26 | ~~**重复拉已入库的页**~~（旧：`enterConversation` 无条件置 `historyPage=1`，而收敛循环可能已拉 1..N 页） | — | **随 §5.2 v5.2 自动消除**：进会话最多 1 页，`historyPage = 1` 就是正确游标 | ✅ 已消除（P1 本轮） |
| D27 | **无预取**：本地更早余量被 D33 清空 → 每次上滑 = 等 1 次网络往返才见内容 | `chat.vue:918` 仅在 `scrollTop < 120` 触发 | 距顶部 < 300px 时**预取下一页**（并发 1、失败静默），滚到顶时页面已就绪 | ✅ **已改（P1 本轮）**：新增 `im/prefetchOlderPage`（只入库不入内存窗口、落库后推进游标）+ `chat.vue` 300px 触发、500ms 节流、防重入 |
| D28 | **H5 本地窗口读取是"全量取该会话 + JS 排序"**：先取该会话全部行（上限 `KEEP_MSG_PER_CONV=2000`）再排序 slice，每次上滑都白付一次（本地命中与否都要付） | `idb.js:385-391`（SQLite 端是索引 `LIMIT` 查询，无此问题） | 改**游标式**：`openCursor` 自 `beforeSeq` 向下取满 `limit` 即停（或三段索引 + `IDBKeyRange.upperBound`） | ✅ **已改（P1 本轮）**：`idb.getMessageWindow` 改 `by_conv_seq` 索引游标 `prev` 读取，只读 limit 行 |
| D29 | **每页入库都重建整窗口并全量重渲染**：合并侧对全量做 `dedupe + sort + 整体 SET_MESSAGES`；渲染侧 `messages` computed 对全量 `map`（每条新建对象、显式禁用缓存 `_msgMemo = null`）再全量 `sort`，且无虚拟列表 → 窗口越大越卡 | `store/im.js:1991-2000` / `:2411-2422`；`chat.vue:377-418` | ① 合并改"按 `client_msg_id` 增量插入/替换"；② `messages` 只归一新增段并复用旧引用；③ 渲染层设单次上限 + 上滑分段（或虚拟列表） | ✅ **① ② 已改（P2 本轮）**：新增 `mergeWindowMessages`（同 id 原地替换 + 仅新增段排序，快路径前置/追加拼接）+ `messages` computed "已升序即跳过排序"；③ 见下方备注（未做） |
| D30 | **固定假延时**：锚定后 `80ms + 150ms` 才释放 `loadingOlder`，本地毫秒级命中也要等 230ms | `chat.vue:1988-1992` | 本地命中（`newAdded > 0`）改 `nextTick` + 1 帧释放；仅网络路径保留锚定等待 | ✅ **已改（P1 本轮）**：`loadMoreMessages` 返回 `'local'/'network'/'end'`，`'local'` 走 `nextTick` + 1 帧释放 |
| D31 | 上滑冷却 500ms：连续快速上滑被静默忽略 → "不响应" | `chat.vue:918`、`chat.vue:1960` | 冷却只保留在"空结果/失败"分支；成功加载后允许立即续拉 | ✅ **已改（P2 本轮）**：改为 `_emptyLoadCooldownUntil`（仅在 `newAdded <= 0` 时设 500ms 冷却） |
| D32 | 裁剪 `trimConvIfNeeded` 单事务删数百行（H5 上 IDB 事务占主线程）→ 偶发卡顿 | `store/im.js:2363-2376` | 后台队列化 + 分片删除（每批 ≤100 条） | ✅ **已改（P2 本轮）**：`idb.trimMessagesByConv` 改 `idx.count()` + 索引游标（读到位即停）+ 每批 ≤100 条分片删除 |

> **D29 ③ 的取舍（重要）**：**没有**引入"单次渲染上限 / 虚拟列表"。原因：聊天页是**向上无限浏览**——渲染上限会让窗口外的消息没有 DOM，
> 直接破坏三件事：① 上滑加载的旧消息不显示；② 顶部锚定（`anchorMsg = messages[0]`）失效导致跳动；③ 定位（`scroll-into-view` 按 `msg-client_msg_id` 找 DOM）找不到元素。
> 本轮改为"降低每次更新的成本"（增量合并 + 跳过无谓排序 + 定位/上滑零请求），把每页更新从 O(窗口 log 窗口) 降到 O(新增量)；
> 若实机仍见长帧，再单独做**虚拟列表**（按可视区间渲染 + 锚定高度占位），那时需同步改造锚定与定位逻辑。

---

## 14. 验收用例（v5.1）

**体验**
1. 进会话首帧即出（断网也能看到本地历史）；2. 本地已最新时进会话**不产生**消息请求；3. IM 首页冷启动秒显本地列表，不被服务端内容整体覆盖。

**漫游与预览**
4. 新设备登录：会话列表**完整出现**、未读立即显示、**每个会话的第二行都有正确正文**（文本显示正文、图片显示 `[图片]`），且**未产生任何额外请求**；
5. 本机无消息的会话点进去：能看到云端历史（最新一页）；
6. 上滑到底：提示"没有更多消息"；
7. 预览与聊天页一致：撤回最后一条 → **`张三: [撤回了一条消息]`**；群通话成为最后一条 → 群聊视角；群名片加载后发言人补正；
8. **兼容老数据**：仍返回旧文案（`[图片]`/`撤回了一条消息`）的会话，列表显示正确、无乱码、无空白。

**删除语义（漫游下的不回流）**
9. 删除自己/他人的任意消息：本机消失；**上滑拉云端历史、重启、重进会话都不复活**；
10. 清空会话：本机空、其他设备不受影响；上滑**不把清空区间拉回**、预览/未读不回流；
11. 删除会话：列表消失；对方再发消息后复活且**只显示新消息**；
12. 删好友/退群/被踢/解散：记录保留、标记失效、服务端列表刷新后不被顶掉。

**未读与角标（INV-2）**
13. 未读 200 条：进会话能全部拉回（覆盖未读区间），且不漏；
14. **删除缺口机制后**：上滑/进会话反复操作**不再触发任何"自动补拉"**；已删消息留下的空号不会被当成缺口；
15. 拉取失败（模拟断网进会话）：**未读不被清零**、红点保留，消息补齐后自动清零；
16. 群内短时间连发 20 条：视图逐条即时出现，库内 ≤50ms 一次事务写入 20 条；
17. 收到消息后立即杀进程：重连/下次进会话由未读水位 + 陈旧检测重新发现；
18. 上滑拉一页后立即杀进程：重启后 `historyPage` 未被提前推进。

**引用 / 定位（v5.1 新增）**
19. 新设备（本机无历史）打开一条引用了更早消息的气泡：先显示"加载中…"，**不阻塞其它内容渲染**；随后显示真实引用；
20. 引用指向已被本机删除/已清空区间的消息 → 保持"原消息已不可见"（不得回填）；
21. 点引用条打开详情（`onQuoteTap`）：本机没有时也能通过远程单条拿到并展示；
22. 点"定位到聊天位置"（引用 / @我）指向 300 条以前的消息：能**定向拉页**、滚动并高亮（不靠串行翻 5 页）；
23. 重复触发同一引用（同一 `ref_msg_id`）→ 只请求一次（入库后二次命中本地）。

**媒体 / 其它**
24. 删除图片/视频/语音/文件 → 本地缓存文件被删；转发副本不受影响；
25. 下载中删除消息 → 不写回缓存表（不复活）；26. 删除正在播放的语音 → 播放停止；
27. 本机无会话时仍可从好友/群转发；
28. 撤回帧到达时本机离线 → 重新进入会话后列表预览正确显示 `张三: [撤回了一条消息]`。

**加载更多性能（§13.3）**
29. 未读 200 条进入会话后**首次上滑**：请求的是"下一页新内容"（**不重复拉已入库的页**），一次就能看到新消息（无"滑一下没反应");
30. 本地库已有更早历史时上滑：**零网络请求**，且 `loadingOlder` 在**一帧内**消失（不再固定 230ms）；
31. 连续上滑 10 页（窗口 500+ 条）：**每页耗时无明显增长**（不存在整窗口重建导致的长帧）；
32. 距顶部 300px 时下一页已预取完成，滚到顶**无需等待**；
33. H5：单页窗口读取耗时与该会话总条数**无关**（2000 条窗口下仍 < 20ms）。

---

## 15. 风险、红线与不可逆事项

### 15.1 风险
| 项 | 说明 | 处置 |
|---|---|---|
| 多端历史/已读不一致 | 模型与后端能力决定 | 文案说明；已读以服务端为真相源 |
| 引用/定位引入联网 | 本地未命中时 1~2 次请求 | 不阻塞首屏；入库后二次命中不再请求 |
| 定向拉页的页码估算偏差 | 服务端按 `page/size` 分页，`seq` 未必与序号严格对应（删消息会留空号） | **估算 + 用返回页真实 seq 区间校正一次**（§8.3），仍不命中即文案兜底 |
| 加载更多每页都要一次网络往返 | 漫游语义下本地通常无更早余量（§13.3 D27） | 顶部 300px 预取 + §13.3 D26 消除重复页 |
| 转发共享 url 误删缓存 | 引用反查 | 宁可少删（误删只是重新下载） |
| 本地存储增长 | 漫游 + 全量保存 | 保留窗口裁剪（§5.7） |
| write-behind 崩溃窗口（≤50ms） | 已投影未落库 | 未读水位 + 陈旧检测重新发现（§3.4） |
| 墓碑不跨设备 | 重装后墓碑丢失 | 产品已接受；文案说明 |
| 服务端遗留 `clear_seq` | 旧版本清空过的历史拉不回 | 不可逆，文案说明 |
| H5 | 无本地文件缓存 | 媒体删除逻辑自动跳过 |

### 15.2 实施红线（进开发自测清单）
1. **禁止**在 `flush` 覆盖到目标 `seq` 之前调用 `markRead`、**清零未读**或推进 `historyPage`（INV-2 / §3.3-1、2、3）；
2. **禁止**存在"只在内存、永不落库"的业务数据（§9）；
3. **禁止**"先删媒体文件、后落墓碑"的顺序倒置；
4. **禁止**列表/预览出现"本地没有对应数据"的实质正文（INV-1）；
5. **禁止**任何绕过"拉取侧过滤"的入库路径（§5.4）；
6. **禁止**把服务端**已渲染文案**直接上屏（INV-3）—— 必须走 §5.5.3 素材渲染；撤回文案是唯一例外。

### 15.3 不可逆事项（需各端知晓）
- 旧版本已写入服务端的 `clear_seq` **无法撤销** → 那部分历史在所有设备均不可见；
- 本改造后服务端不再收到删除/清空 → **服务端存储不再释放**（后端成本知晓）。

---

## 16. 需服务端配合（3 条，均不新增字段）+ 剩余待确认

### 16.1 需协调后端（不新增字段，只改 `last_msg_content` 的载荷语义）
| # | 事项 | 说明 |
|---|---|---|
| 1 | `last_msg_content` 对**类型 2、3、4、5、7、8** 改为透传**原始 content 字符串**；类型 1 现状已是正文，无需改 | 前端据此本地渲染（§5.5.2）；老数据天然兼容 |
| 2 | **撤回时 `last_msg_sender` 保真**（仍返回撤回者 `user_id`，现状置空） | 否则群聊拼不出"张三: [撤回了一条消息]"（§5.5.4） |
| 3 | 撤回文案与前端统一为 `[撤回了一条消息]`（带方括号） | 避免"本地有消息/无消息"两种状态文案跳变 |

> 系统消息（type=6）**本期保持现状**（服务端渲染文案），是否透传原始 content 另案沟通（§1.2）。
> 上述 3 条**由产品侧另行与后端沟通**；前端已做兼容兜底（解析不出结构化 → 当文本显示），
> 因此**不阻塞上线**：未改动前表现为"部分类型预览仍显示服务端文案"，改动后自动切换为本地渲染。
> 已落地的前端兜底：`onRecall` 收到 `recall` 帧时用 `from_user_id` 回填 `srv_last_msg_sender`，
> 使群聊撤回在内网在线场景即可显示 `张三: [撤回了一条消息]`。

### 16.2 剩余待确认：**已确认**
| # | 议题 | 结论 |
|---|---|---|
| 1 | 单聊撤回是否带发言人 | **不带**（沿用 `convPreviewWithSender` 现状：单聊不加发言人，只显示 `[撤回了一条消息]`） |

---

## 附：与另一份文档的关系
- 《IM语音消息改造方案-连播长语音与本地持久化.md》：连播开关与规则、群主/管理员长语音、`im_messages` 存储底座与 `is_played` 已播标记（本文沿用并扩展，本轮不改动）。
- 本文（**v5.1**）：在 v3.5 的**单一数据流原则 + write-behind（投影先行 / 批量入库）**、本地优先渲染、纯本机删除语义（含任意消息）、媒体缓存联动、覆盖安装保留等基础上，确立：
  - **漫游为基线**（本地优先 + 云端兜底，新设备同样适用）；
  - **删除/清空/隐藏的拉取侧过滤**（墓碑双键 ∪ 清空水位 ∪ 裁剪水位 ∪ 删除水位）；
  - **未读取服务端值**（无后台同步器、无角标后到），清零与上报严格晚于落库；
  - **预览一律本地渲染**，素材 = 本地消息 ∪ 服务端 `last_msg_*` 的原始消息片段（**零额外请求**）；
  - **删除 `has_gap`/`backfillConvGap`**（漫游下"本地缺历史"是常态）；
  - **引用/定位按需远程 + 入库 + 响应式**；
  - **三条不变式 INV-1/2/3** 与**六条实施红线**。
- **两文若表述冲突，以本文为准。**
