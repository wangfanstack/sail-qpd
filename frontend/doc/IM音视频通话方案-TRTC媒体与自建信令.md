# IM 音视频通话方案 — TRTC 媒体 + 自建 WS 信令（模式 B）

> 版本：v1.3（2026-07-29，依据再次调整的《音视频通话模块开发计划与接口契约》再对齐）
> 适用范围：uniapp + vue2，App（iOS/Android）+ H5，不含小程序端
> 前置约束：媒体层采用腾讯 TRTC（纯 SDK，无 UI 无信令）；信令层复用现有自建 IM WS 通道（`msg_type 9/10`，不入库）

---

## 一、方案背景与选型结论

### 1.1 项目现状

- IM 为**完全自建**体系：HTTP 网关（`/imapi`）+ 自建 WS（`utils/im/ws.js`）+ 本地 SQLite 落库 + Vuex（`store/im.js`）。
- `utils/im/constant.js` 已预留通话信令类型：`MSG_TYPE.VIDEO_CALL = 9`、`MSG_TYPE.VOICE_CALL = 10`（注释标明"不入库"），后端协议已为通话信令预留通道。
- 现无任何 RTC 能力：`manifest.json` 的 `nativePlugins` 仅有支付类模块（`SandPayTypeModule` / `SDPTLib-SDPLibModule`），无 TRTC/LivePusher 插件、无麦克风/摄像头权限，需新增 TRTC 原生插件并补充权限声明。

### 1.2 选型结论

| 层 | 选型 | 说明 |
|----|------|------|
| 媒体传输 | **腾讯 TRTC（纯 SDK 模式）** | App 端用 DCloud 市场官方原生插件 `TRTCCloudUniPlugin-TRTCCloudImpl`（DCloud id 7774，`【官方】腾讯云实时音视频SDK`）；H5 端用 `trtc-sdk-v5`。uni-app 生态支持最好，vue2 无兼容问题 |
| 信令 | **自建 WS + HTTP 混合** | 控制面（上行）走 HTTP `/imapi/call/*`；通知面（下行）走现有 WS `msg_type 9/10` 推送 |
| 呼叫业务 | **自建状态机（服务端权威）** | 超时、忙线、多端仲裁、通话记录全部自主掌控 |

**不选 TUICallKit（含 UI 含信令模式）的原因**：其信令依赖腾讯云 IM（Chat），会导致项目并存两套 IM；UI 黑盒难以贴合现有聊天风格；通话记录难以进自建消息流。

**保留的自由度**：信令层与业务层与媒体供应商解耦，未来可只替换 `rtc/` 适配层切换到声网或自建 SFU。

---

## 二、总体架构

```
┌──────────────── 前端 uniapp（App / H5）────────────────┐
│  控制面（上行）: HTTP /imapi/call/*   ← 同步返回结果       │
│  通知面（下行）: 现有 WS msg_type 9/10 推送 ← 实时信令      │
│  媒体面:        TRTC SDK（App原生插件 / trtc-sdk-v5）     │
└────────────────────────────────────────────────────────┘
          │ HTTP + WS                     │ 音视频流
          ▼                               ▼
   IM 后端（新增 Call 服务模块）          TRTC 云
   · 通话状态机（唯一权威）               · 房间/推拉流/大小流
   · 信令推送、超时兜底、忙线仲裁          · 3A/弱网对抗
   · UserSig 签发、房间号分配
   · 通话记录落库 + 结束后补发系统消息
```

### 职责边界

- **TRTC 只管媒体**：进房、推拉流、大小流、弱网对抗、3A 音频处理。谁能进房由 UserSig + room_id 控制。
- **自建 IM 管业务**：呼叫、振铃、接听、拒绝、超时、忙线、多端仲裁、通话记录。
- **真相源**：呼叫建立前以 IM 后端 CallSession 为准；通话建立后成员在/离状态以 TRTC 房间事件为准，信令仅作 UI 提示补充。

### 关键设计决策：控制面 HTTP、通知面 WS

- 发起/接听/挂断等操作需要**同步结果**（忙线、房间号、call 状态校验），HTTP 有响应码天然合适；
- WS 只做下行推送（复用 `msg_type 9/10` 帧，服务端不入库），弱网时 WS 断了控制面仍可用；
- TRTC 模式下**无需 SDP/ICE 交换**（媒体协商由 SDK 与 TRTC 云完成），信令量很小，混合通道完全够用。

---

## 三、信令协议设计

### 3.1 下行 WS 信令帧

沿用 `ws.js` 现有帧结构（帧顶层含 `type/time/conversation_id`，`data.msg_type = 9(视频)/10(语音)`，`content` 为 JSON 字符串）。`conversation_id` 由后端在帧顶层下发，前端解析**不能依赖帧上的 group_id 区分单/群聊**，应以信令体内 `conv_type/conv_id` 为准：

```json
{
  "type": "message",
  "time": 1753600000000,
  "data": {
    "conversation_id": "single_u1001_u1002",
    "msg_type": 9,
    "from_user_id": "系统或对端uid",
    "to_user_id": "u1002",
    "content": "<JSON字符串，信令体见下>"
  }
}
```

### 3.2 信令体字段

| 字段 | 类型 | 说明 |
|------|------|------|
| `action` | string | 见 3.3 动作表 |
| `call_id` | string | 通话唯一 ID（服务端生成 uuid），幂等去重键 |
| `room_id` | number | TRTC 数字房间号（服务端分配） |
| `call_type` | number | 1=语音 2=视频（与 msg_type 10/9 冗余对齐） |
| `conv_type` | number | 1=单聊 2=群聊（对齐现有 `CONV_TYPE`） |
| `conv_id` | string | 会话 id（用于通话记录定位会话） |
| `inviter` | string | 发起人 user_id |
| `invitees` | string[] | 被邀请人列表（群聊多人） |
| `actor` | string | 本条信令的动作发起者 user_id |
| `device` | string | 动作发起端设备（多端收敛用） |
| `members` | object[] | 群聊当前房间成员快照 `[{user_id, state}]` |
| `reason` | string | 结束原因：`hangup/timeout/busy/reject/cancel/error` |
| `duration` | number | 通话时长秒（end 信令携带） |
| `ts` | number | 服务端毫秒时间戳（乱序丢弃用） |

### 3.3 动作表

| action | 方向 | 说明 |
|--------|------|------|
| `invite` | S→被叫 | 来电（含全部房间信息） |
| `cancel` | S→被叫 | 主叫在接听前取消 |
| `accept` | S→主叫 + 被叫其他端 | 某端已接听（其他端收起弹窗） |
| `reject` | S→主叫 + 被叫其他端 | 拒绝 |
| `busy` | S→主叫 | 被叫忙线（服务端仲裁后下发） |
| `timeout` | S→双方 | 45s 无应答，服务端兜底结束 |
| `end` | S→房间所有人 | 通话结束（含 reason/duration） |
| `member_update` | S→房间所有人 | 群聊成员状态变化，带 `members` 全量快照 |
| `switch_audio` | S→房间所有人 | 视频通话降级为语音 |
| `net_broken_peer` | S→对端 | 对端异常退房（TRTC 回调侦测），提示"对方网络异常" |

**幂等/乱序规则**：客户端按 `call_id` 维护当前通话；收到 `call_id` 不匹配、`ts` 早于本地最新信令、或本地状态机不接受的 action，一律丢弃。

**设计原则**：客户端只发"意图"（HTTP），服务端发"事实"（WS）。`timeout/end/member_update` 等只能由服务端产生，前端不自行裁决会话结束，避免双端状态分裂。

### 3.4 上行 HTTP 控制接口（新增，前端走网关暴露路径 `/imapi/call/*`，由网关注射到后端 `/api/call/*`；IM token 鉴权，接口字段以《音视频通话模块开发计划与接口契约》为准）

| 接口 | 入参 | 返回 | 说明 |
|------|------|------|------|
| `POST /imapi/call/invite` | `client_call_id, conv_type, call_type, to_user_id \| group_id + invitees[], conv_id` | `{call_id, room_id, sdk_app_id, user_sig, expire, already_active, is_joinable}` | 创建通话；`client_call_id` 为弱网幂等键（必填）；被叫忙线→50100、自己已有通话→50106；群聊若已有 active 通话返回 `already_active=true`+`is_joinable` 引导「加入」而非报错；同时向被叫推 `invite` |
| `POST /imapi/call/accept` | `call_id` | `{room_id, sdk_app_id, user_sig, expire}` | 校验通话仍有效（可能已 cancel/timeout→410）；推 `accept` |
| `POST /imapi/call/reject` | `call_id, reason(reject)` | `{}` | 推 `reject`；`reason` 仅允许 `reject`，`busy` 为服务端仲裁专属动作（见契约 §3.3/§8.9），客户端不得模拟 |
| `POST /imapi/call/cancel` | `call_id` | `{}` | 仅主叫、仅未接听态可调 |
| `POST /imapi/call/hangup` | `call_id` | `{}` | 通话中挂断；单聊→结束通话；群聊→仅本人离开 |
| `POST /imapi/call/group-invite` | `call_id, invitees[]` | `{invited[], skipped[]}` | 群聊会中追加邀请；`skipped` 为被跳过者（忙线/已在通话/非群成员），前端据其提示 |
| `POST /imapi/call/join` | `call_id` | `{room_id, sdk_app_id, user_sig, expire}` | 群聊中途加入（未被邀请成员点横幅/引导加入）；返回进房凭证，加入后收到 `accept`(actor=自己) 收起横幅 |
| `GET /imapi/call/active?conv_id=` | — | `{call?}`（字段见契约 §3.10） | 查询会话进行中的群通话（聊天页"通话中"横幅、断线恢复对账） |
| `GET /imapi/call/usersig` | — | `{sdk_app_id, user_id, user_sig, expire}` | 独立签发（重连/续期用）；常规流程已在 invite/accept/join 返回中内联 |

> UserSig 在 `invite`/`accept` 响应中直接带回，省一次往返，弱网下加快接通。

---

## 四、后端设计

### 4.1 通话状态机（服务端为唯一权威）

```
                    ┌──────── cancel(主叫) ────────┐
                    │                              ▼
 idle ──invite──▶ ringing ──accept──▶ active ──hangup/all_left──▶ ended
                    │                              ▲
                    ├── reject/busy ──▶ ended      │
                    └── 45s timeout ──▶ ended   (群聊: 成员级状态独立)
```

**单聊规则**：
- call 级状态即双方状态；任一方 hangup → `end` 推双方。

**群聊规则**：
- call 级状态 + 成员级状态（`invited/ringing/accepted/rejected/left/timeout`）；
- 首个 accept 时 call 进入 `active`；
- 成员 hangup 只置本人 `left` 并广播 `member_update`；
- 房间内人数 ≤1 且无 ringing 成员 → call 结束推 `end`；
- 会中 `group-invite` 对新成员单独走 invite → 45s 超时。

**忙线仲裁**：`invite` 时服务端查被叫是否有 `ringing/active` 的 call → 直接 409 给主叫并推 `busy` 信令，**不打扰被叫**。

**超时兜底**：`ringing` 态起 45s 定时器（Redis 延迟队列/时间轮），到期推 `timeout`——防主叫断网导致被叫永远响铃。

**保活校验**：call `active` 期间订阅 TRTC 服务端回调（房间解散/成员退出事件），与信令状态互为兜底：若 TRTC 回调显示双方均已退房但未收到 hangup（App 被杀），30s 后服务端自动结束 call。

### 4.2 数据表

```
call_record:  call_id(pk), room_id, conv_id, conv_type, call_type,
              inviter, status, created_at, connected_at, ended_at,
              duration, end_reason
call_member:  call_id, user_id, state, ring_at, join_at, leave_at
```

活跃会话辅助（Redis）：

```
user_active_call:{uid}      = call_id   // 忙线判断
conv_active_call:{conv_id}  = call_id   // 群聊"通话中"横幅 & 防重复发起
```

### 4.3 通话结束补发系统消息（入库）

call 结束时后端生成一条**普通消息**写入会话（走既有消息管道，客户端无需特殊拉取逻辑）：

- `msg_type = 6 (SYSTEM)`，`content = JSON.stringify({sub_type:'call_record', call_id, call_type, end_reason, duration, inviter, text})`；`text` 由服务端按「我是否 inviter × end_reason」生成（文案矩阵见契约 §5.5），前端直接渲染、无需客户端拼装；
- 渲染以服务端下发的 `text` 为准（服务端按契约 §5.5 双视角文案矩阵生成）；群聊统一渲染「群语音通话已结束」；
- 未接方的这条消息驱动会话列表红点（复用现有未读机制，天然获得"未接来电"提醒）。

### 4.4 房间号与 UserSig

- `room_id`：服务端全局发号器（Redis INCR，范围控制在 uint32），call 结束后不复用近期号段；
- `user_id`：直接用 IM 的 `user_id`（前端 `im_user_id` 同值），TRTC userId 与 IM 完全对齐，无映射表；
- UserSig：后端用 TRTC 密钥按官方 HMAC 算法计算，有效期 24h，**密钥绝不下发前端**。

---

## 五、前端设计

### 5.1 模块结构

```
utils/im/call/
  constant.js       # CALL_ACTION / CALL_STATE / CALL_TYPE / 超时时长(45s)
  signaling.js      # ① 下行：接收信令帧解析→交 manager
                    # ② 上行：封装 /imapi/call/* HTTP 请求
  manager.js        # CallManager 单例状态机（核心，平台无关）
                    #  - 持有当前 call 上下文（call_id/room_id/members）
                    #  - 驱动 store/call.js 状态、控制铃声/振动/页面跳转
  rtc/index.js      # 条件编译分发
  rtc/rtc-app.js    # #ifdef APP-PLUS: TRTC uni原生插件封装
  rtc/rtc-h5.js     # #ifdef H5: trtc-sdk-v5 封装
                    # 两者暴露统一接口: enterRoom/exitRoom/muteMic/
                    #   switchCamera/enableCamera/setSpeaker/on(event)

store/call.js       # 通话 Vuex 模块：callState/callInfo/members/
                    # duration/micMuted/cameraOff/speakerOn/minimized

pages/im/call/call.vue                # 通话页（单聊+群聊合一，按 conv_type 切布局）
                                      # 同时承担来电屏：status===RINGING 时显示接听/拒绝
pages/im/call/call-video.nvue         # 视频通话页（APP nvue 原生渲染）
components/im/call-record-bubble.vue  # 通话记录气泡
components/im/call-float-ball.vue     # 最小化悬浮球（H5 body 挂载；APP 用 plus.nativeObj.View）
```

### 5.2 对现有代码的侵入点（刻意最小化，共 4 处 + App.vue）

| 文件 | 改动 |
|------|------|
| `store/im.js` 的 message handler | 头部拦截：`data.msg_type === 9 \|\| 10` → `signaling.onSignal(frame)` 后 `return`（不进消息流、不落 SQLite、不更新会话预览） |
| `store/im.js` 的 `initIM` / `destroyIM` | init 时 `CallManager.init()`（注册全局监听）；destroy 时 `CallManager.destroy()`（挂断进行中通话） |
| `components/im/msg-bubble.vue` | SYSTEM 消息新增 `sub_type==='call_record'` 渲染分支 → `call-record-bubble` |
| `pages/im/chat.vue` + `chat-input.vue` | 标题栏（单聊）/"+"面板新增「语音通话」「视频通话」入口；群聊入口先弹 `contact-picker`（复用）选成员 |
| `main.js` | 挂载最小化悬浮球全局层：H5 用 body 挂 `call-float-ball`，APP 用 `plus.nativeObj.View` 原生浮层；来电屏不用弹窗，两端统一由 manager `navigateTo` 打开通话页 |

### 5.3 前端状态机（CallManager）

```
idle ──发起(invite API成功)──▶ calling(播回铃音)
idle ──收到invite──▶ ringing(响铃+振动+弹窗)
calling ──收到accept──▶ connecting ──TRTC onEnterRoom+对端流到达──▶ connected
ringing ──点击接听(accept API成功)──▶ connecting ──同上──▶ connected
任意态 ──cancel/reject/busy/timeout/end/本地挂断──▶ ended ──清理──▶ idle
connected ──网络断开(TRTC断线)──▶ reconnecting(30s内)──恢复──▶ connected
                                              └─超时──▶ ended
```

状态迁移全部收敛在 `manager.js`，通话页和弹窗只读 `store/call.js` 渲染 + 派发用户动作。

**关键实现要点**：
1. **单例 + 全局注册**：`initIM` 时初始化 CallManager 并注册信令监听。来电可能在任何页面到达，弹窗组件挂 App.vue 层；
2. **幂等与乱序防护**：维护 `currentCallId`；不匹配/过期信令直接丢弃；WS 重连重推的重复 invite 忽略；
3. **主叫提前进房**：invite API 成功后立即 enterRoom 等待（缩短接通耗时；TRTC 计费从第二人进房才实质产生通话分钟）；
4. **前后台处理**：`onHide` 时视频通话停本地视频推流（保留音频），回前台恢复；
5. **权限前置**：发起/接听前检查麦克风（+摄像头）权限（复用 `colorful-uni-perm`），拒绝则 toast 引导设置页，不产生任何信令；
6. **与语音消息互斥**：通话中 `chat-input` 禁用按住说话（麦克风占用冲突，读 `store/call` 状态）；
7. **冷启动/断线对账**：回前台或重连成功后调 `GET /call/active` 对账，恢复或清理本地状态。
8. **本地兜底定时器**：服务端 45s 超时经多实例 DB 扫描最坏 ~55s 才下发 `timeout`；前端在 `calling`/`ringing` 态各起本地定时器（建议 50s），到期自动置 `ended` 并调 `GET /call/active` 对账，避免 WS 断开时 UI 永久卡在呼叫中。

### 5.4 UI / 交互设计

**入口**：
- 单聊：`chat.vue` 标题栏电话图标 → ActionSheet「语音通话 / 视频通话」；`chat-input` "+"面板同款入口；
- 群聊：入口 → `contact-picker` 多选群成员（默认不全选；上限：语音 20 人 / 视频 9 人，含自己）→ 发起。

**来电弹窗（全局）**：顶部横幅式（不打断当前操作），显示头像/昵称/「邀请你语音(视频)通话」，按钮：接听/拒绝；点横幅本体展开全屏来电页。响铃 45s 自动消失。App 端 `onShow` 时若有错过的 ringing 态立即补弹。

**通话页 `call.vue`**：
- 单聊语音：头像 + 状态文案（等待接听/计时）+ 底部三键（静音/挂断/免提）；
- 单聊视频：远端全屏 + 本地小窗（可拖拽、点击互换）+ 底部五键（静音/挂断/免提/切摄像头/转语音）；
- 群聊：宫格布局（2×2 / 3×3 自适应），成员格显示状态（响铃中=头像置灰+呼吸动效、已加入=视频画面或头像声纹）；右上角「+」会中邀请（仅群聊）；
- 最小化：左上角收起 → 全局悬浮球（显示计时），点击回通话页。悬浮期间通话逻辑全在 `manager.js`，不依赖页面存活。

**通话记录气泡**：气泡内 icon + 文案（通话时长/已拒绝/未接听，未接方红色高亮），点击直接向对方重新发起同类型通话。

**群聊"通话中"横幅**：进聊天页时调 `GET /call/active`，`member_update` 信令实时刷新，点击加入现有通话。

### 5.5 TRTC 集成要点

| 端 | 方案 | 要点 |
|----|------|------|
| App | DCloud 市场官方插件 `TRTCCloudUniPlugin-TRTCCloudImpl` | JS 封装层 `import TrtcCloud from "@/TrtcCloud/lib/index"`（官方 `TrtcCloud.zip` 放工程根目录）；**视频画面原生组件（`trtc-local-view` 等）仅能在 `.nvue` 中使用**，故视频通话页须用 nvue、语音通话可 vue；注意原生组件层级，弹层用 cover-view/subNVue；需**云打包自定义基座**；`enterRoom(sdkAppId, userId, userSig, roomId, scene=CALL)` |
| H5 | `trtc-sdk-v5`（npm） | 页面必须 HTTPS；视频容器 div 挂载；浏览器自动播放策略——接听按钮点击事件内同步调 `startLocalAudio`（保持用户手势上下文） |

统一适配层接口（`rtc/adapter`）：

```
enterRoom / exitRoom / startLocalAudio(Video) / muteMic / enableCamera /
switchCamera / setSpeaker /
on('remote-join' | 'remote-leave' | 'remote-video' | 'network-quality' |
   'disconnected' | 'reconnected')
```

**大小流（性能核心）**：视频群聊开启 simulcast，宫格订阅小流、单人全屏订阅大流（App 插件 `setRemoteVideoStreamType`；H5 `setRemoteVideoProfile`）；离屏成员 `stopRemoteView` 只留音频。

---

## 六、交互流程图

### 6.1 单聊呼叫主流程（接通 → 挂断）

```mermaid
sequenceDiagram
    participant A as 主叫A(前端)
    participant S as IM后端
    participant T as TRTC云
    participant B as 被叫B(前端)

    A->>A: 权限检查(麦克风/摄像头)
    A->>S: POST /call/invite {call_type, to_user_id}
    S->>S: 忙线检查→创建call(ringing)→分配room_id→起45s定时器
    S-->>A: 200 {call_id, room_id, sdk_app_id, user_sig}
    S->>B: WS推 invite (msg_type 9/10)
    A->>T: enterRoom(提前进房等待, 播回铃音)
    B->>B: 响铃+振动+全局来电弹窗
    B->>S: POST /call/accept {call_id}
    S->>S: 校验call有效→active→取消超时定时器
    S-->>B: 200 {room_id, user_sig}
    S->>A: WS推 accept
    S->>B: WS推 accept(被叫其他在线端→收起弹窗)
    B->>T: enterRoom
    T-->>A: onRemoteUserEnter / 远端流到达
    T-->>B: 远端流到达
    Note over A,B: connected，双方开始计时
    A->>S: POST /call/hangup {call_id}
    S->>B: WS推 end {reason:hangup, duration}
    A->>T: exitRoom
    B->>T: exitRoom
    S->>S: call→ended，落库
    S->>A: 补发系统消息(msg_type 6, call_record)入会话
    S->>B: 同左（走既有消息管道，驱动未读/会话预览）
```

### 6.2 未接通分支（取消 / 拒绝 / 超时 / 忙线）

```mermaid
sequenceDiagram
    participant A as 主叫A
    participant S as IM后端
    participant B as 被叫B

    A->>S: POST /call/invite
    alt B忙线(已有ringing/active通话)
        S-->>A: 409 busy
        S->>A: WS推 busy
        Note over A: 提示"对方忙线中"，B无感知
    else 正常振铃
        S-->>A: 200
        S->>B: WS推 invite，B响铃
        alt A取消
            A->>S: POST /call/cancel
            S->>B: WS推 cancel → B收起弹窗停铃
            Note over A,B: 系统消息:「已取消」/「对方已取消」
        else B拒绝
            B->>S: POST /call/reject
            S->>A: WS推 reject → A停回铃音,提示"对方已拒绝"
        else 45s无应答
            S->>S: 定时器触发
            S->>A: WS推 timeout →「对方无应答」
            S->>B: WS推 timeout → 停铃收起
            Note over B: 系统消息「未接听」+ 会话未读红点
        end
    end
```

### 6.3 群聊通话（发起 / 陆续加入 / 会中邀请 / 结束）

```mermaid
sequenceDiagram
    participant A as 发起人A
    participant S as IM后端
    participant T as TRTC云
    participant B as 成员B
    participant C as 成员C(会中邀请)

    A->>S: POST /call/invite {conv_type:2, group_id, invitees:[B,...]}
    S-->>A: 200 {call_id, room_id, user_sig}
    A->>T: enterRoom
    S->>B: WS推 invite(逐个成员定向推送)
    B->>S: POST /call/accept
    S-->>B: 200 {user_sig}
    B->>T: enterRoom
    S->>S: call→active
    S->>A: WS推 member_update {members全量快照}
    Note over A,B: 宫格刷新: B从"响铃中"→画面/声纹
    A->>S: POST /call/group-invite {invitees:[C]}
    S->>C: WS推 invite(新起45s超时)
    S->>A: WS推 member_update(C=ringing)
    C->>S: POST /call/accept → enterRoom → member_update
    B->>S: POST /call/hangup (仅自己离开)
    S->>A: WS推 member_update(B=left)
    Note over S: 房间剩1人且无ringing成员
    S->>A: WS推 end
    S->>S: 落库+补发群系统消息「群语音通话已结束」
```

### 6.4 通话中异常（断网 / 杀进程兜底）

```mermaid
sequenceDiagram
    participant A as 用户A
    participant S as IM后端
    participant T as TRTC云
    participant B as 用户B

    Note over A: 通话中A网络抖动
    T-->>A: disconnected事件
    A->>A: 状态→reconnecting(UI提示"网络不稳定")
    Note over T: TRTC内部重连，B侧暂无感知
    alt 30s内恢复
        T-->>A: reconnected → connected
        A->>S: (若WS也断了) ws.js指数退避重连+GET /call/active 对账
    else A进程被杀/长时间断网
        T->>S: 服务端回调: A退房
        S->>S: 30s无hangup信令→兜底结束call
        S->>B: WS推 end {reason:error}
        Note over B: 提示"通话已结束"，B退房
    end
```

---

## 七、异常与边界场景清单

| 场景 | 处理 |
|------|------|
| 多端登录，一端接听 | 服务端向被叫所有在线端推 `accept`（带 `device`），非处理端收起弹窗显示「已在其他设备接听」 |
| 通话中收到 `kick_out`（被顶号） | `destroyIM` 触发 `CallManager.destroy()` → 调 hangup + exitRoom 后再断 WS |
| 接听时 call 已失效（cancel/timeout 竞态） | `POST /accept` 返回 410，前端提示「通话已结束」收起 |
| WS 断开期间信令丢失 | 回前台/重连成功后调 `GET /call/active` 对账：有活跃通话则恢复/提示，本地有僵尸通话则清理 |
| UserSig 过期（长通话/重连） | `enterRoom` 失败码识别 → `GET /call/usersig` 重取后重进 |
| 权限被拒 | 呼叫前置拦截，不产生任何信令 |
| App 切后台（通话中） | 语音继续（Android 需前台服务保活）；视频停采集推流，回前台恢复；iOS 后台仅音频 |
| 视频转语音 | 任一方点「转语音」→ `switch_audio` 广播 → 双方关摄像头、UI 切语音布局（不可逆） |
| 通话中来第二个电话 | 服务端忙线仲裁自动回 busy；前端双保险不响铃 |
| TRTC 回调关闭（`callback_enabled=false`） | connected 态监听 `remote-leave`，若 `remote_leave_timeout`(默认10s) 内对端未恢复则主动 hangup，避免幽灵房间（第三层保险，契约 §8.10） |
| 离线来电（App 未运行） | V1 不支持（项目无推送模块），未接系统消息 + 红点补偿；预留 V2 接 uni-push |

---

## 十一、待补齐/待对齐缺口（与契约文档联动）

以下项原列为待补齐缺口，现已全部闭环（以契约文档为准），留档备查：

| # | 缺口 | 状态 | 说明 |
|---|------|------|------|
| A2 | 群聊「中途加入」`join` 接口 | ✅ 已闭环（契约 §3.8） | `POST /call/join {call_id}` 校验群成员，返回进房凭证；方案 §3.4 已补该接口 |
| A5 | 上行幂等键 `client_call_id` | ✅ 已闭环（契约 §3.1/§7） | invite 必填 `client_call_id`，Redis(60s TTL)+DB 唯一键双重去重 |
| B2 | 群聊已有通话交互分支 | ✅ 已闭环（契约 §3.1/§8.6） | invite 返回 `already_active`/`is_joinable` 引导「加入现有通话」而非 50106 |
| C3 | 系统消息文案矩阵 | ✅ 已闭环（契约 §5.4/§5.5） | content 新增 `text`，服务端按双视角生成；方案 §4.3 已引用 |
| C4 | TRTC 控制台运维清单 | ✅ 已闭环（契约 §7） | 回调 URL / CallbackKey / 事件类型等；方案 §八 已引用 |
| — | `/call/active` 响应内联 user_sig | ⚪ 已降级（契约 §8.11） | 明确不内联；join/accept/invite 已各自返回 user_sig，客户端缓存复用或 `GET /call/usersig` 续期 |
| — | `reject` 的 `reason=busy` 语义 | ✅ 已闭环（契约 §3.3/§8.9） | `reject` 仅允许 `reason=reject`；`busy` 仅由服务端忙线仲裁产生、只推主叫，客户端不得模拟 |
| B5 | 回调可关闭的第三层保险 | ✅ 已闭环（契约 §4/§8.10） | 新增 `trtc.callback_enabled` 开关；关闭时前端 connected 态监听 `remote-leave`，`remote_leave_timeout`(10s) 内对端未恢复则主动 hangup |

> 说明：路由 `/imapi/call/*`（前端网关路径）与 `/api/call/*`（后端真实路由）经网关映射，不冲突；错误码以契约文档的 `5xxxx` 段为准（旧《音频视屏通话后端方案》已废弃）。

## 八、配置与工程改动

| 项 | 内容 |
|----|------|
| `manifest.json` | `nativePlugins` 引入 TRTC 插件；`modules` 加 `LivePusher`/`LivePlayer`；Android 权限：`RECORD_AUDIO`、`MODIFY_AUDIO_SETTINGS`、`BLUETOOTH_CONNECT`、`FOREGROUND_SERVICE`；iOS：`NSMicrophoneUsageDescription`（相机描述已有） |
| 打包 | 云打包自定义基座；**首次上线必须发整包**（wgt 热更无法携带原生插件），之后 JS 层迭代可回 wgt 热更 |
| `package.json` | 新增 `trtc-sdk-v5`（仅 H5 用，App 条件编译不打入） |
| H5 部署 | 站点 HTTPS + WS 升级为 wss（`getUserMedia` 安全上下文硬要求） |
| TRTC 控制台 | 回调 URL / CallbackKey / 回调事件（RoomDismiss、ExitRoom）按契约 §7 运维清单配置 |
| `api/im.js` | 新增 `/imapi/call/*` 端点常量 |
| `utils/im/constant.js` | 新增 CALL 相关常量（信令 action、状态、超时时长） |

---

## 九、成本参考

- TRTC 免费额度：每月 1 万分钟（语音 1:1 抵扣，视频按分辨率加权抵扣）；
- 超出后约：语音 ~7 元/千分钟、标清视频 ~14 元/千分钟（以官网现价为准）；
- 对比自建 SFU：省去媒体服务器带宽（通常比 RTC 计费更贵）+ coturn/SFU 运维人力。

---

## 十、实施拆分（前后端可并行）

| 阶段 | 前端 | 后端 |
|------|------|------|
| 1 基础 | manifest 改造、TRTC 插件基座、`rtc/` 适配层双端跑通 demo 房间 | TRTC 开通、UserSig 签发、call 表、`/call/*` 接口骨架 |
| 2 单聊语音 | signaling + manager 状态机、来电弹窗、通话页(语音)、通话记录气泡 | 状态机 + 信令推送 + 超时/忙线 + 系统消息补发 |
| 3 单聊视频 | 视频布局、切摄像头、转语音 | `switch_audio` 广播 |
| 4 群聊 | 成员选择、宫格、member_update、会中邀请、聊天页横幅 | 成员级状态机、group-invite、TRTC 回调兜底 |
| 5 加固 | 断线对账、悬浮球、多端收敛、双端真机音频路由测试 | `GET /call/active` 对账、压测 |

---

## 附：候选厂商对比（选型过程留档）

| 厂商 | uni-app App 端支持 | H5 支持 | 群聊 | 与自建 IM 兼容性 | 免费额度 |
|------|------|------|------|------|------|
| **腾讯 TRTC**（选定） | ★★★ 官方原生插件 + 文档活跃维护 | ★★★ trtc-sdk-v5 | ✅ 群组通话、中途邀请 | 纯 SDK 模式可完全自建信令 | 1 万分钟/月 |
| 声网 Agora（备选） | ★★ 官方 uni-app 插件，更新频率一般 | ★★★ agora-rtc-sdk-ng | ✅ | 纯 RTC，信令完全自建 | 1 万分钟/月 |
| 即构 ZEGO | ★★ 有 uni-app 插件和 CallKit | ★★ | ✅ | 类似 TRTC 双模式 | 1 万分钟 |
| 网易云信 NERTC | ★ uni-app 生态弱 | ★★ | ✅ | 需绑定其 IM 体系较深 | 有 |
| 阿里云 ARTC / 火山 veRTC | ★ uni-app 支持弱或无官方插件 | ★★ | ✅ | — | — |
