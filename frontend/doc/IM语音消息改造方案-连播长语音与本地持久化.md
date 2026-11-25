# IM 语音消息改造方案（连播 / 长语音 / 消息与已播标记本地持久化 / 语音转文字）

- 版本：v1.0（方案稿，未编码）
- 日期：2026-10-14
- 范围：`2601_MALL` 前端工程（uni-app），服务端本仓无代码
- 需求来源：语音自动播放规则对齐微信；群主/管理员可发长语音（5 分钟）；已播放标记本地持久化；语音转文字可行性

---

## 0. 结论速览

| 需求 | 结论 | 主要落点 |
|---|---|---|
| 1. 语音连播（默认开、设置项、跳过非语音） | 可行，前端独立完成 | `voiceAudio.js` 队列化 + `pages/im/settings.vue` 开关 + `msg-bubble.vue` 红点 |
| 2. 已播放标记本地持久化 | 推荐**随消息本地持久化一起做**（`is_played` 字段），不单独用 `setStorage` | `im_messages` 表 + store 落库 |
| 2'. 消息本地持久化（基于现有后端接口） | 推荐"本地缓存 + 服务端真源回刷"模型，**不引入 sync 接口** | `db.js` / `sqlite.js` / `idb.js` / `schema.js` / `store/im.js` |
| 3. 群主/管理员 5 分钟长语音 | 前端可做（动态上限 + 角色解析） | `chat-input.vue` + `chat.vue` + `constant.js` |
| 4. 服务端不做校验 | 接受，但**必须知晓**：仅 UI 约束，可被改包绕过 | 文档记录风险，后续可补 |
| 5. 播放进度 | 微信无进度条，**本期不做** | — |
| 5'. 语音转文字（不依赖三方） | 纯前端不可能；**不依赖三方的唯一路径是服务端 ASR** | 服务端新增接口（另立项） |

---

## 1. 现状基线（举证）

### 1.1 语音链路
| 环节 | 位置 | 事实 |
|---|---|---|
| 录音 | `components/im/chat-input.vue:2398-2434` | `uni.getRecorderManager()`，`rm.start({ format:'mp3', duration:60000 })`（L2434） |
| 录音 UI | `chat-input.vue:53-57`、`120-126` | 按住说话 + 上滑取消 + 秒数浮层 |
| 时长校验 | `chat-input.vue:2404`、`2407-2410` | 前端用 `Date.now()` 自算，取整**秒**；最短 1s |
| 发送 | `pages/im/chat.vue:1388-1400` → `store/im.js:1564` | `duration` 放 `extra` → 合并进 `content_json` |
| 上传 | `utils/im/upload.js:9`、`35` | OSS 直传，语音 `area:'im',type:2`，强制 `.mp3`；前端无体积校验 |
| 消息体 | `content_json = { url, local_path, duration, quote? }` | `msgType=4`（`constant.js:5-16`） |
| 播放 | `utils/im/voiceAudio.js` | 全局单例 `InnerAudioContext`，同一时刻只播一条 |
| 气泡 | `components/im/voice-player.vue` + `msg-bubble.vue:77-89` | 7 根波形条动画 + 时长；宽度**固定**，不随秒数变化 |
| 引用复用 | `components/im/quote-detail.vue:18-20` | 引用消息里的语音可直接播 |

### 1.2 时长限制的真相
- **默认 60 秒，纯前端硬编码**：全仓仅 `chat-input.vue:2434` 一处。
- **服务端契约对语音无时长校验**：`doc/前端对接消息发送模块说明报告.md:748` — `4（语音）| 无长度校验 | 仅检查非空`。
- 结论：60s 只是客户端约束，服务端无兜底（需求 4 已确认服务端也不加校验）。

### 1.3 自动播放 / 已播放标记：当前为零
- `voiceAudio.js` 只有 `onEnded → playing=false`（L41），无"下一条"概念；状态 `{url, playing}`（L15-18、L20-25）。
- `voice-player.vue:33` 仅按"是否在播本条"控制动画；`L46-51` 首次播放时已 `$emit('play')`。
- **`msg-bubble.vue:84` 渲染 `<voice-player>` 时未接 `@play`** → 播放事件目前被丢弃。
- 全仓无 `played / isPlayed / 已播放` 语音标记；未播放气泡无红点。

### 1.4 本地库现状
- 消息与会话**都不落库**：`store/im.js:501` `messages: {}` 纯内存；`db.js:236`、`cleanup.js:3`、`message.js:222`、`conversation.js:1` 均有明确注释。
- 已有表（`sqlite.js:91-97` DDL）：`im_friends` / `im_groups` / `im_group_members` / `im_file_cache`。**无消息表**。
- H5 侧 IndexedDB **已预埋 `messages` store**：`idb.js:39-45`，`keyPath:['owner_uid','msg_id']` + 索引 `by_conv_seq`、`by_conv_time`，全仓无任何读写方。
  - **注意：与 SQLite 侧结构不对齐**，这是新增消息表时首先要补齐的点。
- 已有设计文档：`doc/IM改造-微信写扩散模型分析与完整可行方案.md:365-409`（`local_messages` / `local_conversations` / `local_sync_state` 建议 DDL）、`L442-455`（区间补拉伪代码）——但该方案依赖服务端 `sync` 接口，本期不适用。

### 1.5 IM 设置项现状（开关的现成范式）
- 入口：`pages/im/index.vue:115-120`「＋」菜单含「设置」→ `index.vue:241-242` 跳 `/pages/im/settings`（`pages.json:884`）。
- 范式：`constant.js:97-101` 常量 → `pages/im/settings.vue:26-31` 原生 `<switch>` → `settings.vue:87` 读、`110-114` 写 → `store/im.js:1164-1171` 业务消费。
- 设置页现有：媒体缓存卡片、`移动网络自动缓存大文件/视频` 开关、清空全部聊天记录。

### 1.6 群角色现状
- 常量：`constant.js:52-57` `GROUP_ROLE = { MEMBER:0, ADMIN:1, OWNER:2 }`。
- 群详情接口**不返回 `my_role`**，`pages/im/group-info.vue:379-392` `resolveMyRole()` 已有成熟逻辑：从成员列表找自己取 `role`，找不到用 `owner_user_id` 兜底。
- `chat.vue` 已加载成员列表（含 `role`，`_normalizeMembers` 保留），但**当前未解析本人角色**。

---

## 2. 需求 1：语音连播（对齐微信 + 产品补充）

### 2.1 规则定义（已确认）
| 规则 | 定义 |
|---|---|
| 默认状态 | **开** |
| 开关位置 | IM 首页 → 设置 → 新增开关项 |
| 连播范围 | 同会话内、当前消息之后的**下一条语音消息** |
| 中间夹非语音 | **跳过**，继续向后找语音 |
| 已播过的语音 | 默认仍顺序播放（不跳过），仅用红点区分"是否听过"（如需跳过可另配） |
| 播放失败 | **停止连播**（不连续跳） |
| 队列结束 | 停止 |
| 中断条件 | 用户手动停止 / 点击其他语音 / 退出会话 / App 进后台 / 开关关闭 |
| 引用消息里的语音 | **不参与连播** |

### 2.2 开关实现（复用现成范式）
1. `utils/im/constant.js` 新增（与 `SK_AUTO_CACHE_CELLULAR` 同区）：
   - `SK_VOICE_AUTO_PLAY = 'im_voice_auto_play'`
   - `VOICE_AUTO_PLAY_DEFAULT = true`
   - 两处导出各加一行（`constant.js:128` 与 `154`）。
2. `pages/im/settings.vue`：
   - `data` 加 `voiceAutoPlay`，`onLoad`（L87 附近）读；
   - 新增一个 `.cell` + `<switch color="#07c160" style="transform: scale(0.8)">`，`@change` 里 `setStorageSync`（照抄 `onToggleCellular` L110-114）。
3. **易错点（必须先说清）**：现有写法 `!!uni.getStorageSync(key)` 只适用于"默认 false"。默认 true 必须写成：
   `const v = uni.getStorageSync(SK_VOICE_AUTO_PLAY); return v === '' || v === null || v === undefined ? true : !!v;`
   否则用户首次进入时开关会显示为关。
4. 消费时机：`voiceAudio.js` 在每次 `onEnded` 时实时 `getStorageSync`（避免设置页改完要重启才生效）。

### 2.3 连播实现
1. `utils/im/voiceAudio.js` 从"单曲播放器"升级为"带队列的播放器"：
   - 保留 `play/stop/toggle/getState/subscribe`；
   - 新增：`setProvider(fn)`（注册"下一条语音"解析器）、`enableAutoPlay(bool)`；
   - `onEnded`（L41）内：若连播开启 → 调 provider 取 `nextUrl` → 有则 `play(nextUrl)`，无则归位停止；
   - `onError`（L42-47）：连播态下**直接停止**，避免连跳。
2. **队列来源用 provider 回调**（推荐），不用静态队列：
   - `chat.vue` 注册 provider：在 `messages`（已按时间排序，`chat.vue:43`）中，从当前播放消息位置向后找第一条 `msg_type===VOICE` 且 media 可用的消息，返回其 `url` + 额外触发"下载未缓存语音"。
   - 好处：消息列表随时被 WS / 翻页 / 撤回更新，provider 每次实时计算，不会出现"队列与列表不一致"。
3. **未缓存语音的处理**：
   - 命中下一条但无本地缓存 → 调 `maybeAutoCache`（`store/im.js:1164-1171`，语音属小文件，任何网络都自动缓存）→ 缓存完成后播放；
   - 下载失败 → 停止连播；
   - 可选优化：当前条播放期间**预取下一条**，实现无缝衔接。
4. **停止时机补全**：
   - 退出会话：已有 `chat.vue:797-808` `voiceAudio.stop()`（需同时清 provider / 队列）；
   - App 进后台：`chat.vue` 的 `onHide`（若无则新增）调用 `voiceAudio.stop()`；
   - 用户点击其他语音：`play()` 内已有"换 src 先 stop"，天然终止上一条的连播。

### 2.4 UI：未播放红点
- `msg-bubble.vue` 语音分支（L77-89）在 `voice-player` 外层加红点（`v-if="isVoice && !content.is_played"`）。
- 已播判定见需求 2（`is_played` 字段）。

---

## 3. 需求 2：已播放标记 + 消息本地持久化（最优方案）

> 用户诉求：已播标识要**本地持久化**；并"结合当前状态和后端接口的支持，如果做消息持久化，给出最优方案"。

> ⚠️ **后续修正**：本章"方案 A"只解决了"数据留在本地"，但**没有解决秒开体验**（进会话仍要 `await` 网络才渲染）。
> 已另出《**IM进入会话秒开方案-本地优先渲染与条件拉取.md**》（已升级至 **v4.0：允许消息漫游**——`history_origin` 门控/方案 B 作废，新设备可拉云端历史、上滑可续拉、删除与清空改为"墓碑 ∪ 拉取过滤水位"；详见其 §13）补齐下述内容：新增 `im_conversations`（会话全字段 + 本机状态位）/ `im_deleted_msgs`（单删墓碑）两张表；进会话"本地先渲染 + 条件拉取"、稳态零消息请求；**`history_origin` 门控（新设备不展示历史，会话列表也为空=方案B）+ 未读发现白名单**；**删除消息/清空会话/删除会话全部改为纯本机语义（不再调服务端 clear/delete 接口）**，且**允许删除聊天中任意消息（含他人）**；**删除媒体类消息时联动删除本地缓存文件**（引用反查防误删 + 写回前校验不复活）；删好友/退群保留聊天记录；覆盖安装保留本地消息的验证；**`SET_CONVERSATIONS` 改为并集合并（否则首页 onShow 会把服务端历史会话覆盖回来）**；**引用回填与@我/引用定位全部纯本地、不调远程接口**；**转发页目标改多来源**；**影响面 18 项（含 5 项高风险）+ 验收用例**。
> **本章的存储设计是该文档的数据底座，两文需结合阅读；若二者表述冲突，以 v2.0 文档为准。**

### 3.1 方案选型

| 方案 | 做法 | 优点 | 缺点 | 结论 |
|---|---|---|---|---|
| **A. 消息本地持久化（含 `is_played`）** | 新增 `im_messages` 表，落库现有拉取到的消息；`is_played` 作为消息字段 | 一次改造同时满足"秒开/离线可用 + 已播持久化"；H5 已预埋 messages store；与已有"本地预热→网络补偿→回写库"范式一致 | 改动面较大（4 个 DB 文件 + store 落库点） | ✅ **推荐** |
| B. 独立"已播放"小表 | 只建 `im_voice_played(owner_uid, key, played_at)` | 最小侵入，不动消息 | 消息仍不落库，"秒开"问题依旧；后续做消息持久化时还要再改一次 | 备选（若本期只做红点） |
| C. 本地唯一真相源（`local_messages`+`local_conversations`+`local_sync_state`+服务端 sync） | 见 `doc/IM改造-微信写扩散模型分析与完整可行方案.md` | 最彻底：离线优先、增量同步、多端一致 | **依赖服务端新增 sync 接口**，超出本期范围 | ❌ 本期不做 |
| D. `uni.setStorageSync` 存 id 集合 | 一个 JSON 数组 | 最简单 | `idb.js:3-6` 已论证 localStorage 5MB 硬顶 + 整表覆写写放大 + 无索引 | ❌ 不采用 |

**推荐路径：方案 A。**理由：
1. 用户要的"已播持久化"本质是"消息的一条本地状态"，放在消息表里天然合理，避免两张表两次改造。
2. H5 侧 store 已预埋（`idb.js:39-45`），只差 SQLite 侧对齐 + CRUD。
3. 现有代码已具备"本地预热 → 网络补偿 → 回写库"的完整范式（好友：`store/im.js:1734`/`1744`；群：`1879`/`1889`；群成员：`1916`/`1937-1939`），照抄即可，无需新架构。
4. **不引入服务端 sync 接口**，完全基于现有"进会话拉第一页 + 翻页 + WS"三条链路，与"服务端为唯一真相源"的现状不冲突。

### 3.2 数据模型

**SQLite（App）**：`sqlite.js:91-97` DDL 数组追加：

```
CREATE TABLE IF NOT EXISTS im_messages (
  owner_uid TEXT NOT NULL,
  client_msg_id TEXT NOT NULL,      -- 前端生成的稳定键，全链路存在
  msg_id TEXT,
  conv_id TEXT NOT NULL,
  conv_type INTEGER DEFAULT 0,
  from_user_id TEXT,
  msg_type INTEGER DEFAULT 0,
  content TEXT,                     -- content_json 序列化后的字符串
  ref_msg_id TEXT,
  is_self INTEGER DEFAULT 0,
  is_read INTEGER DEFAULT 0,
  status INTEGER DEFAULT 1,
  seq INTEGER DEFAULT 0,
  create_time INTEGER DEFAULT 0,
  is_played INTEGER DEFAULT 0,      -- ★ 已播放标记
  played_at INTEGER DEFAULT 0,      -- ★ 播放时间
  PRIMARY KEY (owner_uid, client_msg_id)
);
CREATE INDEX IF NOT EXISTS idx_msg_conv_time ON im_messages(owner_uid, conv_id, create_time);
```

**IndexedDB（H5）**：`idb.js` 需把预埋 store 改造为对齐结构
- 现状 `idb.js:41-45` 的 `keyPath:['owner_uid','msg_id']` 与推荐 `client_msg_id` **不一致**；
- 因 store 已存在，升级需 `IDB_VERSION = 1 → 2`（`idb.js:13`），在 `upgrade()` 内 `deleteObjectStore(ST.MESSAGES)` 后按新 `keyPath:['owner_uid','client_msg_id']` 重建，并重建 `by_conv_time` 索引；
- 若不想动版本号，退而求其次：复用现 store，把 `client_msg_id` 塞进 `msg_id` 字段（语义混淆，不推荐）。

**为什么主键用 `client_msg_id` 而不是 `msg_id`**
- `client_msg_id` 由前端生成、全链路稳定存在（发送中也有）；`msg_id` 在 ACK 前为空（`store/im.js:340/343` 才回填）。
- 现有 UI 去重、排序、`v-for :key` 全部依赖 `client_msg_id`（`chat.vue:43`），一致性能复用。

**共享层**：`schema.js:10-18` 归一化函数基础上，新增 `messageValues()` / `messageEqual()`，并加两处导出（`schema.js:109-133`）。

### 3.3 关键实现约束（都是踩过的坑）
| 约束 | 说明 |
|---|---|
| `content` 序列化 | 内存里 `content_json` 是**对象**，库里必须是**字符串** → 写入 `JSON.stringify`、读出 `JSON.parse`（参考 `utils/im/message.js` 的序列化）。 |
| `progress` 不落库 | 上传进度（`store/im.js:1608-1616`）高频变化，只存内存；落库排除该字段，并对 UPDATE 落库**节流**（现有进度回调 300ms/5% 节流可参考）。 |
| `status=SENDING` 的重启处理 | 重启后残留的"发送中"应恢复为**失败**或直接丢弃（否则永远转圈）。建议读出时 `status===0 → 2`。 |
| diff-only 落库 | 遵守 `sqlite.js:213` / `idb.js:202` 的"先查现值 → 相等则跳过"约定，避免反复写。 |
| 批量走单事务 | `sqlite.js:83-87`（SQL 数组事务）、`idb.js:91-102`（单 transaction）。 |
| `owner_uid` 首段 | 所有表主键第一段必须是 `owner_uid`（多账号并存、退出不清库），uid 由 `db.js:35-37` 统一注入。 |

### 3.4 落库点（写路径全集）

| 场景 | 位置 | 动作 |
|---|---|---|
| 进会话拉第一页（50 条）合并后 | `store/im.js:1421` `SET_MESSAGES` | 追加 `batchUpsertMessages(convId, merged)` |
| 服务端补写消息补拉 | `store/im.js:1494` | 同上 |
| 翻更早页 | `store/im.js:1538` | 同上 |
| 发送消息（乐观插入） | `APPEND_MESSAGE`：`im.js:1556`（文本）、`1599`（媒体）、`1689`（重发）、`1803`（本地系统消息） | 单条 `upsertMessage` |
| WS 入站 | WS 帧处理（参考 `doc/im-realtime-notification-plan.md:183` 的 `onReceiveMessage`） | 单条 `upsertMessage` |
| 状态/内容更新 | `UPDATE_MESSAGE`：`im.js:340/343`（ACK 回填）、`1157`（local_path）、`1255`（撤回）、`1615/1647/1649`（上传结果） | 节流单条 `upsertMessage` |
| 删除单条 | `REMOVE_MESSAGE` mutation `im.js:735-737` / `1674` | `deleteMessage`；**并写本机墓碑 `im_deleted_msgs`**（v2.0：纯本机，见秒开方案 §6.3） |
| 清空某会话 | `CLEAR_CONV_MESSAGES` `im.js:739-743` / `1993` | `deleteMessagesByConv`；**并写 `cleared_at`/`cleared_max_seq`**（v2.0：纯本机，见秒开方案 §6.2） |
| 删除会话 | `REMOVE_CONVERSATION` / `im.js:2017` | `deleteMessagesByConv` + 写 `hidden_at` 墓碑（v2.0：**不再调服务端**，见秒开方案 §6.1） |
| 清空全部 / 登出切号 | `CLEAR_ALL_MESSAGES` / `RESET_ALL_STATE` `im.js:753-756` | `clearChatData()` |
| 清空聊天记录（设置页） | `settings.vue:142-155` → `cleanup.clearChatHistory()` | 已验证会走 `db.clearChatData()`，仅需在其中追加删消息表（`db.js:233-237` 注释已预留） |

### 3.5 读取点（预热）
- 在 `enterConversation`（`store/im.js:1400` 附近）**先**读本地渲染（秒开），**再**后台条件拉取覆盖合并 —— 与好友/群成员的"本地预热 → 网络补偿"完全一致。
- **落库与读取的粒度不同**（v1.1）：`im_messages` **会话内全量保存**，但首帧只读"最近 N 条"窗口渲染（避免几万条一次性进内存），更早历史在 `loadMoreMessages` 时从本地补出。
- DB 初始化已存在：`store/im.js:909-910` `setActiveUid → db.initDB()`。

### 3.6 合并冲突规则（核心）
服务端是唯一真相源，但**本地专属字段与本地墓碑不得被覆盖**：
- 合并（合并内存对象与 DB 记录、以及服务端返回）时，`is_played` / `played_at` 一律**以本地为准**（服务端不下发这两个字段）。
- 即：`batchUpsertMessages` 时若 DB 已有记录且 `is_played=1`，则保留本地值；
- 否则会出现"拉一次历史，红点又全亮"的经典 bug。
- **v2.0 追加**：消息可见性还受本机墓碑约束（`cleared_max_seq` / `im_deleted_msgs` / 会话 `hidden_at`），命中墓碑的消息**不得因合并而保留或回流**；见《IM进入会话秒开方案》§6.4 的 `pruneConv` + `visible`。

### 3.7 容量治理
- ~~**已确认（v1.1）：会话内消息全量保存，不设每会话条数上限**~~ → **⚠️ v4.0 修正：允许漫游后本地库会无限增长，必须引入保留窗口/LRU 裁剪**（每会话建议 1000~2000 条 + 全局阈值，更早历史按需从云端拉取）；详见《IM进入会话秒开方案》§13.8。
- 仍随"清空聊天记录 / 登出"一起清理（`db.js:233-237`、`cleanup.clearChatHistory()`）；删除/清空会话时的裁剪、墓碑与**媒体缓存联动删除**规则见《IM进入会话秒开方案》§6。

### 3.8 已播放标记闭环
1. `voice-player.vue:46-51` 首次播放时已 `$emit('play')`；
2. `msg-bubble.vue:84` **补接 `@play`**，向上抛（需在 `emits` 声明，注意 `msg-bubble.vue:149-160` 已声明的事件不影响）；
3. `chat.vue` 收口 → `commit('im/UPDATE_MESSAGE', { client_msg_id, is_played: 1, played_at })`；
4. 上述落库点写库；
5. 红点 `v-if="!content.is_played"`；
6. 连播自动播放的语音同样标记已播。

---

## 4. 需求 3：群主/管理员长语音（5 分钟）

### 4.1 规则
- 仅**群聊**且本人角色 ∈ {群主, 管理员} → 上限 **300s**；
- 其他角色、单聊 → 上限保持 **60s**；
- 服务端不做校验（需求 4）。

### 4.2 前端实现
1. `utils/im/constant.js` 新增：`VOICE_MAX_MS_DEFAULT = 60000`、`VOICE_MAX_MS_ADMIN = 300000`，替换 `chat-input.vue:2434` 的魔法值。
2. `pages/im/chat.vue` 新增 computed（群聊 + 角色）：
   - 从已加载的 `members` 中按 `myUid` 找本人 `role`；
   - 找不到用 `group.owner_user_id` 兜底（复用 `group-info.vue:382-392` 的逻辑）；
   - 解析不出 → 兜底 **60s**（最小权限）；
   - 结果作为 `voiceMaxMs` 通过 prop 传给 `chat-input`。
3. `components/im/chat-input.vue`：
   - `startRecord`（L2434）改用 prop 上限；
   - 录音浮层（L120-126）显示"最长 5:00"提示与秒数；
   - 到点由 recorder 自动 `onStop`（L2401）正常发送，**确保不被误判为取消**；
   - 可选：超 60s 的气泡加"长语音"角标。
4. 实时性：每次按下录音前重新判定角色（管理员可能刚被降级）。

### 4.3 可选增强
- 语音气泡宽度按 `duration` 递增（微信 1s→60s 映射宽度区间）。当前 `voice-player.vue` 宽度固定（`min-width:120rpx`），如需实现，长语音需额外 clamp 上限。

### 4.4 待真机验证的项
| 项 | 风险 |
|---|---|
| `rm.start({ duration: 300000 })` | 平台是否截断长时长参数 |
| 5 分钟连续录音 | iOS/Android 来电、后台切换中断行为；中断处理 |
| mp3 体积 | 5min mp3（约 0.5–1.5MB）在 OSS `type=2` 上传是否受限 |
| 上传耗时 | 弱网下 5min 文件上传（现有进度环可复用） |

---

## 5. 需求 4：服务端不做校验 —— 风险与边界

- 事实：`doc/前端对接消息发送模块说明报告.md:748` 明确语音"无长度校验"，且本次确认服务端**也不新增**校验。
- 后果：60s / 300s 的限制**仅为客户端 UI 约束**，普通成员通过改包/抓包可直接发送任意时长语音。
- 处置建议（按接受度）：
  1. 产品接受该风险 → 本期只做前端，在文档与需求上记录"非安全约束"；
  2. 后续若需收紧 → 服务端按群角色校验 duration 上限（本仓无需改动，仅前端展示层配合）；
  3. 中间方案 → 服务端至少做"最大时长兜底"（如全局 600s），防止异常数据。

---

## 6. 需求 5：播放进度 & 语音转文字

### 6.1 播放进度
- 微信语音消息**没有播放进度条**，只有波形动画 + 时长文本。
- 现状已与之对齐（`voice-player.vue`：波形 pulse 动画 + `{{ duration }}''`）。
- **结论：本期不做进度条。**

### 6.2 语音转文字（不依赖第三方能否实现）
**结论：纯前端无法实现；"不依赖三方"的唯一路径是服务端 ASR。**

依据：
1. 工程内**零 ASR 能力**：
   - `package.json` 依赖仅 `crypto-js / js-base64 / trtc-sdk-v5`；
   - `manifest.json` 的 `app-plus.modules` 仅 `Barcode / VideoPlayer / SQLite / Record / Camera / Payment`，**无 `Speech`**；
   - `nativeplugins/` 仅 TRTC 与 keep-alive；`uni_modules/` 仅 `colorful-uni-perm / mp-html / mescroll-uni`。
2. 服务端契约**仅一条规划、未实现**：`doc/接口与实时推送对标微信-功能完善清单与实施计划.md:137` `P2-4 POST /api/media/voice-to-text`，归入 `L200-202` 的"迭代 E（按需）"；全仓无该接口定义。
3. 离线打包 SDK 内**有现成但属三方**的 ASR：`Android-SDK@.../SDK/libs/speech_baidu-release.aar`（百度一句话识别）+ DCloud `Speech` 模块 → 需配置百度 appid，且**仅 App 端**，H5/小程序不支持。

可选路线对比：

| 路线 | 依赖三方 | 端支持 | 说明 |
|---|---|---|---|
| A. 服务端 ASR（`POST /api/media/voice-to-text`） | 取决于服务端实现（可自建开源模型） | 全端 | **唯一"前端不依赖三方"的路**，但需服务端新增接口，属另立项 |
| B. DCloud `Speech` 模块（App 端） | 是（百度） | 仅 App | 最快落地，但违背"不依赖三方"；需验证 mp3 格式支持（Speech 模块常见支持 pcm/wav/amr） |
| C. 纯前端本地识别 | — | — | **不存在可行方案**，uni-app/WebView 无内置 ASR |

建议：若确定要做且坚持不依赖三方 → 走路线 A，前端只需上传已有 mp3（`chat-input.vue:2434` 录制、`utils/im/upload.js` 上传），接口返回文本后渲染到气泡下方；服务端侧另行评估自建识别能力。

---

## 7. 改造文件清单

**需求 1（连播 + 红点）**
- `utils/im/voiceAudio.js` — 队列化 / provider / 连播开关 / 失败即停（主要改造）
- `pages/im/settings.vue` — 新增"语音自动播放"开关
- `utils/im/constant.js` — 开关 key 与默认值常量
- `components/im/msg-bubble.vue` — 未播放红点；补接 `@play`
- `components/im/voice-player.vue` — 上报已播放（已有 `@play`，沿用）
- `pages/im/chat.vue` — 注册 provider、收口标记、进后台停止

**需求 2（消息 + 已播放本地持久化）**
- `utils/im/adapters/schema.js` — `messageValues` / `messageEqual` + 导出
- `utils/im/adapters/sqlite.js` — DDL 追加 `im_messages` + CRUD + 导出
- `utils/im/adapters/idb.js` — `IDB_VERSION=2`、重建 `messages` store + CRUD + 导出
- `utils/im/db.js` — 门面转发（消息 API）+ `clearChatData` 追加清理
- `store/im.js` — 8 处落库点 + `enterConversation` 预热 + 合并保留 `is_played`

**需求 3（长语音）**
- `utils/im/constant.js` — `VOICE_MAX_MS_DEFAULT` / `VOICE_MAX_MS_ADMIN`
- `pages/im/chat.vue` — 角色解析 computed + 传 prop
- `components/im/chat-input.vue` — 动态上限 + 浮层文案

**需求 5（可选，另立项）**
- 服务端 `POST /api/media/voice-to-text`（外部仓）

---

## 8. 分期实施建议

| 阶段 | 内容 | 依赖 | 风险 |
|---|---|---|---|
| **阶段 1** | 连播开关 + 连播逻辑 + 未播放红点（标记先内存态） | 无 | 低 |
| **阶段 2** | 消息本地持久化（`im_messages`，含 `is_played`）→ 秒开 + 已播持久化 | 无（纯前端） | 中：双端结构对齐、合并冲突、容量治理 |
| **阶段 3** | 群主/管理员长语音 | 无 | 中：需真机验证长录音稳定性 |
| **阶段 4** | 语音转文字 | **服务端新增接口** | 高：需另立项评估 |

> 说明：阶段 1 与阶段 2 可合并交付——阶段 2 完成后，红点与连播逻辑无需改动即可获得持久化能力。

---

## 9. 待确认清单

1. 连播时遇到"已播放过"的语音：默认**顺序播下去**（不跳过），是否需要改成跳过？
2. ~~消息本地持久化的**保留上限**（每会话条数 / 全局条数）取值？~~ → ~~已确认：会话内全量保存，不设上限~~ → **⚠️ v4.0 重开：允许漫游后必须设保留窗口/LRU（每会话 1000~2000 条 + 全局阈值），取值待拍板**（见 §3.7 与《IM进入会话秒开方案》§13.8/§13.9-⑥）
3. 长语音是否需要气泡上的"长语音"角标、以及录音浮层的倒计时样式？
4. 语音转文字是否立项？若立项走服务端路线（A）还是接受百度依赖（B）？
5. 服务端不校验的风险是否已在产品侧确认接受？
