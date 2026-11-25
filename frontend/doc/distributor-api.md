# 分销员入驻流程 — 前端 API 接口文档

> **版本**：v1.1  
> **更新日期**：2026-10-09  
> **0 元分销员扩展（2026-09-24）**：本流程已扩展「0 元分销员」（注册绑定有效邀请人自动成为、签署后可推广/邀请、购礼包付清后转入正式流程）——涉及 `status` 接口新增字段与 `next_step=promote` 新值、`sign` 0 元分支行为、培训/考试/注册接口对 0 元未购礼包的新增拦截、邀请码资格扩展等变更，**请以 `docs/0元分销员接口文档.md` 为准**（两者冲突时以该文档为准）。
>
> **⚠️ 电子签署（e签宝）改造（2026-10-09）**：签署环节由「前端勾选即生效」升级为**具备法律效力的 e签宝电子签署**，**前端必须同步改造**：
> - **新增 3 个接口**：`POST /api/distributor/sign/create`（创建/获取签署链接）、`GET /api/distributor/sign/status`（查询签署状态）、`GET /api/distributor/sign/file`（获取已签协议）——详见 [4.2 节](#42-签署分销承诺书)；
> - **旧接口 `POST /api/distributor/sign` 已停用**：过渡期一律返回引导错误、**不再写入任何数据**，前端须改为调用新链路；
> - `GET /api/distributor/status` **新增 5 个字段**：`true_name` / `has_card_no` / `sign_path` / `need_resign` / `resign_status`；
> - 前端需**采集真实姓名 + 身份证号**，并新增**隐私政策授权勾选**（未勾选禁止提交）；
> - 完整设计与上下文见 `docs/分销协议e签宝接入方案-v3.2.md`。

---

## 目录

- [1. 业务流程概述](#1-业务流程概述)
- [2. 通用约定](#2-通用约定)
- [3. 状态码定义](#3-状态码定义)
- [4. 接口列表](#4-接口列表)
  - [4.1 获取入驻状态](#41-获取入驻状态)
  - [4.2 签署分销承诺书](#42-签署分销承诺书)
    - [4.2.1 创建 / 获取签署链接](#421-创建--获取签署链接)
    - [4.2.2 查询签署状态](#422-查询签署状态)
    - [4.2.3 获取已签协议文件](#423-获取已签协议文件)
    - [4.2.4 完整前端流程（含首次签署与重签）](#424-完整前端流程含首次签署与重签)
    - [4.2.5 旧接口（过渡期，已停用）](#425-旧接口过渡期已停用)
  - [4.3 完成培训学习](#43-完成培训学习)
  - [4.4 获取考试配置](#44-获取考试配置)
  - [4.5 获取考试题目](#45-获取考试题目)
  - [4.6 提交考试答案](#46-提交考试答案)
  - [4.7 获取考试结果](#47-获取考试结果)
  - [4.8 手动注册分销员](#48-手动注册分销员)
  - [4.9 一键成为分销员（白名单）](#49-一键成为分销员白名单)
  - [4.10 课程列表](#410-课程列表)
  - [4.11 课程详情](#411-课程详情)
  - [4.12 同步学习进度](#412-同步学习进度)
- [5. 用户信息接口变更](#5-用户信息接口变更)
- [6. 通用考试接口（备用）](#6-通用考试接口备用)
- [7. 业务错误码汇总](#7-业务错误码汇总)
- [8. 数据库相关](#8-数据库相关)
  - [8.6 新增表 course / user_course_progress](#86-新增表-course--user_course_progress)
  - [8.7 新增表 esign_sign_flow（电子签署流程）](#87-新增表-esign_sign_flow电子签署流程v11)
  - [8.8 新增表 esign_notify_log（回调流水）](#88-新增表-esign_notify_log回调流水v11)
  - [8.9 电子签署回调地址（运维配置）](#89-电子签署回调地址运维配置)
- [9. 前端交互指引](#9-前端交互指引)

---

## 1. 业务流程概述

```
用户购买商品礼包  →  展示「分销中心」入口  →  签署分销承诺书  →  完成培训学习  →  通过资格考试  →  注册为分销员
   （支付成功）          （user_distributor          （步骤一）         （步骤二）       （步骤三）       （自动 / 手动）
                         status ≥ 1）
```

**核心规则**：

- 用户必须购买指定商品礼包（`mall_order.goods_type = 2`）并支付成功后，才开放分销中心入口。
- 三步流程**必须严格按顺序**完成：未签署承诺书 → 不可培训；未完成培训 → 不可考试。
- ⚠️ **步骤一「签署」已改为 e签宝电子签署（2026-10-09）**：用户需填写**真实姓名 + 身份证号**并勾选隐私授权，跳转 e签宝 H5 签署页完成实名与签名，**签署结果由服务端回调决定**（前端点击不再直接生效）。接口见 [4.2 节](#42-签署分销承诺书)。
- 考试通过后系统**自动注册**为分销员；考试未通过可重新答题。
- 系统注册成功后，`users.is_distributor` 置为 `1`。
- **解锁白名单用户**可经后台配置跳过部分或全部入驻步骤：用户在 `distributor_unlock_whitelist` 表中被授权后，系统会在其**购买礼包支付成功**或**完成最后一个未被跳过的步骤**时**自动注册为正式分销员**，**全程无需用户二次确认 / 点击**。
  - 全部步骤跳过（`skip_steps = 7`）：用户购买礼包支付成功即直接成为分销员（零前端操作）；
  - 部分步骤跳过：用户仅需完成未被跳过的步骤，完成后系统立即自动注册；
  - 注册时机由后端在各自然完成点调用统一收口逻辑，前端只需轮询 `/api/distributor/status` 观察 `is_distributor` 与 `next_step` 即可，详见 [4.9 节](#49-一键成为分销员白名单)。

---

## 2. 通用约定

### 2.1 请求基址

| 环境 | 地址 |
|------|------|
| 接口前缀 | `/api` |
| 完整示例 | `https://your-domain.com/api/distributor/status` |

### 2.2 鉴权方式

所有接口均使用 **Token 鉴权**。请求头 `Authorization` 或自定义参数中携带登录 Token。

> 鉴权中间件：`app\middleware\ApiTokenCheck`  
> Token 过期将返回 `code = 10000`。

### 2.3 统一响应格式

```json
{
  "code": 0,
  "data": {},
  "msg": "操作成功"
}
```

| 字段 | 类型 | 说明 |
|------|------|------|
| `code` | int | `0` = 成功，非 `0` = 失败 |
| `data` | mixed | 响应数据（成功时返回业务数据，失败时为空字符串） |
| `msg` | string | 提示信息 |

---

## 3. 状态码定义

### 3.1 分销员入驻状态（`user_distributor.status`）

| 状态值 | 常量 | 名称 | 含义 |
|--------|------|------|------|
| `0` | `STATUS_NONE` | 未开始 | 尚未购买分销礼包 |
| `1` | `STATUS_WAIT_SIGN` | 已购买礼包待签署 | 需签署分销承诺书 |
| `2` | `STATUS_WAIT_TRAINING` | 已签署待培训 | 需完成培训学习 |
| `3` | `STATUS_WAIT_EXAM` | 已培训待考试 | 需参加资格考试 |
| `4` | `STATUS_WAIT_REGISTER` | 考试通过待注册 | 考试通过，等待注册 |
| `5` | `STATUS_REGISTERED` | 已注册分销员 | 正式分销员 |

### 3.2 前端步骤判断

| 当前状态 | `next_step` 值 | 可操作项 |
|----------|---------------|----------|
| `0` | `buy_gift` | 引导购买礼包 |
| `1` | `sign` | 签署承诺书 |
| `2` | `training` | 完成培训 |
| `3` | `exam` | 参加考试（白名单跳过第3步时，完成前序步骤后由系统自动注册） |
| `4` | `register` | 等待注册（白名单用户到达此节点后由系统自动注册，无需前端操作） |
| `5` | `completed` | 全部完成 |

> 历史字段 `can_quick_register` 与 `next_step = quick_register` 已废弃：白名单用户不再依赖「一键成为分销员」按钮，系统在其完成未被跳过的步骤后自动注册，前端可忽略这两个字段。

---

## 4. 接口列表

---

### 4.1 获取入驻状态

查询当前登录用户的入驻进度及各步骤完成情况，前端依据返回结果决定展示哪个步骤页面。

- **接口地址**：`GET /api/distributor/status`
- **鉴权**：是

#### 请求参数

无

#### 成功响应示例

```json
{
  "code": 0,
  "data": {
    "status": 3,
    "status_name": "已培训待考试",
    "is_distributor": 0,
    "is_whitelist": 0,
    "skip_steps": 0,
    "skip_steps_text": [],
    "steps": {
      "sign": {
        "done": true,
        "time": 1720435200
      },
      "training": {
        "done": true,
        "time": 1720438800
      },
      "exam": {
        "done": false,
        "time": 0,
        "record_id": 0,
        "score": 0,
        "is_pass": false
      }
    },
    "next_step": "exam",
    "can_sign": false,
    "can_training": false,
    "can_exam": true,
    "can_quick_register": false,
    "true_name": "张三",
    "has_card_no": true,
    "sign_path": "none",
    "need_resign": false,
    "resign_status": 0
  },
  "msg": "查询成功"
}
```

#### 响应字段说明

| 字段 | 类型 | 说明 |
|------|------|------|
| `status` | int | 当前入驻状态值，见 [3.1 节](#31-分销员入驻状态user_distributorstatus) |
| `status_name` | string | 状态中文名称 |
| `is_distributor` | int | 是否正式分销员（`0`=否，`1`=是） |
| `is_whitelist` | int | 是否在解锁分销员白名单中（`0`=否，`1`=是） |
| `skip_steps` | int | 白名单跳过的入驻步骤位掩码（见 [8.5 节](#85-新增表-distributor_unlock_whitelist)）；非白名单用户为 `0` |
| `skip_steps_text` | array | 跳过的步骤名称列表（白名单用户有效，否则为空数组 `[]`） |
| `steps.sign.done` | bool | 签署步骤是否完成 |
| `steps.sign.time` | int | 签署时间（Unix 秒级时间戳，`0` 表示未完成） |
| `steps.training.done` | bool | 培训步骤是否完成 |
| `steps.training.time` | int | 培训完成时间 |
| `steps.exam.done` | bool | 考试步骤是否完成（通过） |
| `steps.exam.time` | int | 考试通过时间 |
| `steps.exam.record_id` | int | 最新考试记录 ID |
| `steps.exam.score` | float | 历史最高分（百分制） |
| `steps.exam.is_pass` | bool | 是否有通过记录 |
| `next_step` | string | 前端需展示的下一步：`buy_gift` / `sign` / `training` / `exam` / `register` / `completed` |
| `can_sign` | bool | 当前是否可以签署 |
| `can_training` | bool | 当前是否可以培训 |
| `can_exam` | bool | 当前是否可以考试 |
| `can_quick_register` | bool | **已废弃字段**（恒为 `false`）：白名单用户不再依赖「一键成为分销员」按钮，系统自动注册；前端请勿据此展示按钮 |
| `true_name` | string | 已留存真实姓名，用于签署弹窗**预填**；未留存时为空串 |
| `has_card_no` | bool | 是否已留存身份证号。**仅返回布尔值，不下发号码本身**（安全约束） |
| `sign_path` | string | 签署路径，前端据此切换引导文案：`pre_purchase`=先签后购（0 元分销员未购礼包）｜`post_purchase`=先购后签（已购礼包待签）｜`none`=不涉及（已签署 / 无记录 / 其他状态） |
| `need_resign` | bool | 是否需要重签（等价于 `resign_status == 1`）：为 `true` 时前端须展示**重签横幅**并引导进入重签弹窗 |
| `resign_status` | int | 重签状态：`0`=不涉及｜`1`=待重签｜`2`=已重签 |

> **隐私约束**：手机号、邮箱、身份证号**一律不回传原值**（`has_card_no` 仅为布尔标记）。

#### 首次调用（未购买礼包时）

```json
{
  "code": 0,
  "data": {
    "status": 0,
    "status_name": "未开始",
    "is_distributor": 0,
    "is_whitelist": 0,
    "skip_steps": 0,
    "skip_steps_text": [],
    "steps": {
      "sign": { "done": false, "time": 0 },
      "training": { "done": false, "time": 0 },
      "exam": { "done": false, "time": 0, "record_id": 0, "score": 0, "is_pass": false }
    },
    "next_step": "buy_gift",
    "can_sign": false,
    "can_training": false,
    "can_exam": false,
    "can_quick_register": false,
    "true_name": "",
    "has_card_no": false,
    "sign_path": "none",
    "need_resign": false,
    "resign_status": 0
  },
  "msg": "查询成功"
}
```

---

### 4.2 签署分销承诺书

> **⚠️ 本节已于 2026-10-09 改造为 e签宝电子签署**。原「勾选即生效」的 `POST /api/distributor/sign` **已停用**（见 [4.2.5](#425-旧接口过渡期已停用)），请使用以下 3 个新接口。

**改造要点**：

- 签署在 **e签宝** 完成（H5 签署页，App 走系统浏览器 / H5 直接当前页跳转），**具备法律效力**；
- 用户需在弹窗内填写**真实姓名 + 身份证号**（用于合同正文填充与实名匹配），并**勾选隐私政策授权**；
- **签署结果以服务端为准**：前端点击不再直接决定状态，须以 `sign/status` 返回为准；
- 签署记录仍写入 `document_read_log`（`document_type = 4`），另在 `esign_sign_flow` 留存签署流程；

**状态影响**：

| 场景 | `user_distributor` 变化 |
|------|------------------------|
| 首次签署（正式用户） | `status` **1 → 2**（已签署待培训），`sign_time` 写入 |
| 首次签署（**0 元分销员未购礼包**） | **仅置 `zero_signed = 1`，`status` 保持 `1`**（防绕过购礼包；购礼包落位后才转「待培训」） |
| **重签**（存量用户） | **仅置 `resign_status = 2` + `resign_time`**，**完全不触碰** `status` / `is_distributor` / `level_v` / `zero_signed` |

---

#### 4.2.1 创建 / 获取签署链接

首次签署与存量重签**共用本接口**（由服务端自动分流，前端通过返回的 `sign_type` 切换文案）。

- **接口地址**：`POST /api/distributor/sign/create`
- **鉴权**：是

**请求参数**（Body）：

| 字段 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `psn_name` | string | **是** | 真实姓名，**2~20 位**，仅允许中文 / `·` / 字母 |
| `card_no` | string | **是** | 身份证号，**18 位**（前 17 位数字 + 末位数字或 `X`/`x`，自动转大写） |
| `client_type` | string | 是 | `app` / `h5`，用于**按端生成回跳地址**；非法值按 `h5` 处理 |

> **传输安全**：`card_no` 全程走 HTTPS；**响应不回显**该字段。
> **前端约束**：身份证号**不得写入本地缓存**（`localStorage` / `uni.setStorage`）；提交前做非空 + 格式校验。

**成功响应示例**：

```json
{
  "code": 0,
  "data": {
    "sign_flow_id": "c4d1e2f3a4b5c6d7e8f9",
    "sign_url": "https://smlfront.esign.cn/xxx",
    "short_url": "https://t.esign.cn/xxx",
    "status": 1,
    "sign_type": 1
  },
  "msg": "获取成功"
}
```

| 字段 | 类型 | 说明 |
|------|------|------|
| `sign_flow_id` | string | 签署流程 ID（**前端重试本接口时无需回传**，服务端按用户复用） |
| `sign_url` | string | 签署页长链接。`status=0` 时为空串 |
| `short_url` | string | 签署页短链接（可用于短信分享，一般前端用 `sign_url` 即可） |
| `status` | int | `0`=**创建中（需重试）**｜`1`=签署中｜`2`=已完成 |
| `sign_type` | int | `1`=首次签署｜`2`=存量重签（前端据此切换标题与按钮文案） |

**就绪重试约定（重要）**：

签署页链接存在**秒级就绪延迟**。当 `status = 0`（链接未就绪）时：

- **服务端不做任何同步等待**（不阻塞、不 sleep），立即返回 `status=0`；
- 前端按 **1 秒退避重试本接口**（**上限 8 次**）；服务端会自动复用同一流程，不会产生重复签署单；
- 8 次仍未就绪 → 提示「签署页准备中，请稍后重试」。

**失败响应示例**：

| HTTP Status | code | msg | 触发场景 |
|-------------|------|-----|----------|
| 200 | -1 | `请填写真实姓名` | `psn_name` 为空或格式非法 |
| 200 | -1 | `请填写正确的身份证号` | `card_no` 为空 / 长度非 18 / 格式非法 |
| 200 | -1 | `身份证号加密失败，请稍后重试` | 服务端密钥异常（**不会降级为明文存储**） |
| 200 | -1 | `尚未购买分销礼包` | 无 `user_distributor` 记录（**0 元分销员在绑定邀请人时已预创建记录，不会命中本拦截**） |
| 200 | -1 | `当前状态不可签署分销协议` | 无任何可签署场景（异常数据） |
| 200 | -1 | `签署处理中，请稍后重试` | 并发重复点击（分布式锁拦截） |
| 200 | -1 | `签署流程创建失败，请稍后重试` | e签宝接口异常 |
| 200 | 0 | `已签署承诺书` | 幂等：0 元已签、或已签署无需重签（含白名单跳过签署人群） |
| 200 | 0 | `已签署分销协议` | 幂等：首次签署已完成 |
| 200 | 0 | `已重新签署分销协议` | 幂等：重签已完成 |

> **并发**：同一用户并发点击由服务端分布式锁串行化，只产生一条进行中流程；被拦截方返回 `签署处理中，请稍后重试`。

---

#### 4.2.2 查询签署状态

用于轮询签署结果、以及在用户从签署页返回 App 时**主动对账**。

- **接口地址**：`GET /api/distributor/sign/status`
- **鉴权**：是

**请求参数**：

| 字段 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `refresh` | int | 否 | 传 `1` 时：若本地流程仍处于「创建中 / 签署中」且**距上次对账超过 30 秒**，服务端会**主动向 e签宝核对一次**后再返回，用于缩短「用户从浏览器切回 App」的感知延迟。服务端做节流，前端**无需担心频繁触发** |

**成功响应示例**：

```json
{
  "code": 0,
  "data": {
    "sign_status": 1,
    "signed": false,
    "resigned": false,
    "sign_type": 1,
    "sign_time": 0,
    "has_file": false,
    "can_retry": true
  },
  "msg": "查询成功"
}
```

| 字段 | 类型 | 说明 |
|------|------|------|
| `sign_status` | int | 流程状态：`0`未创建｜`1`签署中｜`2`已完成｜`3`已过期｜`4`已撤销｜`5`失败 |
| `signed` | bool | **首次签署**是否已完成（0 元已签同样为 `true`） |
| `resigned` | bool | **重签**是否已完成 |
| `sign_type` | int | 当前应执行的签署类型：`1`首次｜`2`重签｜`0`无需签署 |
| `sign_time` | int | 签署完成时间（Unix 秒级时间戳，`0` 表示未完成） |
| `has_file` | bool | 已签文件是否已归档。**本接口不下发任何文件地址**，取文件请调 [4.2.3](#423-获取已签协议文件) |
| `can_retry` | bool | 流程失败 / 过期 / 已撤销时为 `true`，前端可展示「重新发起」 |

---

#### 4.2.3 获取已签协议文件

- **接口地址**：`GET /api/distributor/sign/file`
- **鉴权**：是

**请求参数**：

| 字段 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `sign_flow_id` | string | 否 | 指定流程；不传则返回本人**最新一条已完成**记录 |
| `biz_type` | int | 否 | `1`=首次签署原件｜`2`=重签件；不传则不限 |

**成功响应示例**：

```json
{
  "code": 0,
  "data": {
    "sign_flow_id": "c4d1e2f3a4b5c6d7e8f9",
    "biz_type": 1,
    "signed_time": 1759257600,
    "agreement_version": "v1",
    "file_url": "https://oss-xxx.aliyuncs.com/esign/prod/2026/10/xxx.pdf?Expires=...&Signature=...",
    "expires_in": 300
  },
  "msg": "获取成功"
}
```

| 字段 | 类型 | 说明 |
|------|------|------|
| `sign_flow_id` | string | 流程 ID |
| `biz_type` | int | `1`=首次签署｜`2`=重签 |
| `signed_time` | int | 签署完成时间（Unix 秒级） |
| `agreement_version` | string | 协议版本号（用于展示「您签署的是 v1 版协议」） |
| `file_url` | string | 已签 PDF 的**短期签名 URL**（**有效期 300 秒**） |
| `expires_in` | int | URL 有效期（秒） |

**安全约束（前端必须遵守）**：

1. 仅可查询**本人**记录；越权访问返回与「不存在」**完全相同**的提示（防枚举）；
2. `file_url` 即访问凭证，**禁止写入本地缓存 / 日志 / 埋点参数**；
3. URL **有效期仅 5 分钟**，每次点击打开都应**重新调用本接口换取**，不要长期持有。

**失败响应示例**：

| HTTP Status | code | msg | 触发场景 |
|-------------|------|-----|----------|
| 200 | -1 | `暂无已签署的协议` | 无已完成记录（含越权） |
| 200 | -1 | `协议文件生成中，请稍后重试` | 流程已完成但文件仍在异步归档 |

---

#### 4.2.4 完整前端流程（含首次签署与重签）

```
用户点「签署」（或重签横幅）
│
├─ 1. 弹窗：协议正文（富文本，scroll-view）
│      + 真实姓名输入（true_name 有值则预填）
│      + 身份证号输入（18 位，不预填、不缓存）
│      + ☑ 隐私政策授权勾选（未勾选则按钮置灰）
│      + ☑ 我已阅读并同意《二级分销合作协议》《…管理规则》
│
├─ 2. POST /api/distributor/sign/create { psn_name, card_no, client_type }
│      ├ status = 1（有链接）→ 打开 sign_url
│      └ status = 0（创建中）→ 1s 退避重试本接口（上限 8 次）→ 有链接后打开
│
├─ 3. 打开签署页
│      ├ App ：plus.runtime.openURL(sign_url)   → 系统浏览器（人脸/活体最稳）
│      └ H5  ：window.location.href = sign_url  → 当前页跳转
│      （签署页内：实名认证 → 手写签名 → 平台企业自动落章 → 流程结束）
│
├─ 4. 轮询 GET /api/distributor/sign/status
│      ├ 每 10 秒一次；signed / resigned = true → 关闭弹窗 + Toast + 刷新页面
│      ├ 用户从浏览器切回 App（onShow）→ 带 refresh=1 补查一次（主动对账）
│      └ 2 分钟未完成 → 停止轮询，提示「如已完成请稍后刷新」+ 提供「继续签署」
│
└─ 5. 完成后
       ├ 首次签署：next_step 推进为 training（0 元分销员保持 status=1，转「去推广」）
       ├ 重签    ：need_resign 变为 false，提现 / 邀请入口恢复
       └ 「我的协议」入口（见 4.2.3）可查看已签 PDF
```

**重签场景的差异**：

| 项 | 首次签署 | 重签 |
|---|---|---|
| 触发 | `next_step = sign` | `need_resign = true`（顶部横幅引导） |
| 弹窗标题 | 阅读并签署承诺书 | **重新签署分销协议**（附提示「平台已更新分销协议，请重新签署以继续使用分销权益」） |
| 按钮文案 | 同意并签署 | 同意并重新签署 |
| 姓名 | 预填 | 预填 |
| 身份证号 | 需输入 | **需重新完整输入**（服务端不下发原值） |
| 完成标志 | `sign_status.signed = true` | `sign_status.resigned = true` |

**未完成重签的影响**（前端需提示）：`need_resign = true` 期间，**提现入口、邀请 / 推广入口会被拦截**（提现为前端拦截，后端不做硬拦；邀请 / 开班课为后端硬拦截）。

---

#### 4.2.5 旧接口（过渡期，已停用）

- **接口地址**：`POST /api/distributor/sign`
- **鉴权**：是 · **状态**：**已停用，不再写入任何数据**

**行为**：一律返回引导错误，提示用户升级客户端。**旧版客户端未升级将无法完成签署**，请务必与前端发版同步。

| HTTP Status | code | msg |
|-------------|------|-----|
| 200 | -1 | `请升级至最新版本，通过电子签署完成协议签署` |

> 该接口保留仅为**过渡期兼容**，将在后续版本移除。内部/管理端补偿走 `DistributorService::markSigned()`，不经由本接口。

---

### 4.3 完成培训学习

前端在用户确认学习完毕后调用，完成后状态更新为 **3**（已培训待考试）。

> **正常流程已自动触发**：随着 [4.12 同步学习进度](#412-同步学习进度) 的上线，用户学完**所有启用课程**后，后端会自动调用本接口完成步骤二，无需前端手动点击。本接口作为**兼容 / 兜底入口保留**，正常业务不再需要调用。

- **接口地址**：`POST /api/distributor/training`
- **鉴权**：是

#### 请求参数

无

#### 成功响应示例

```json
{
  "code": 0,
  "data": "培训完成",
  "msg": "培训完成"
}
```

#### 失败响应示例

| HTTP Status | code | msg | 触发场景 |
|-------------|------|-----|----------|
| 200 | -1 | `尚未购买分销礼包` | 用户未购买礼包 |
| 200 | -1 | `请先签署分销承诺书` | 未完成步骤一（状态 < 2） |
| 200 | 0 | `已完成培训` | 重复调用（幂等） |

---

### 4.4 获取考试配置

获取分销资格考试的配置信息，包括题目总数、合格线、考试时长等。

- **接口地址**：`GET /api/distributor/exam/config`
- **鉴权**：是

#### 请求参数

无

#### 成功响应示例

```json
{
  "code": 0,
  "data": {
    "id": 1,
    "total_questions": 20,
    "pass_score": 60,
    "choice_count": 15,
    "judge_count": 5,
    "choice_score": 4,
    "judge_score": 4,
    "total_score": 80,
    "pass_line": 48,
    "exam_duration": 1800,
    "status": 1,
    "create_time": 1720435200000,
    "update_time": 1720435200000
  },
  "msg": "获取成功"
}
```

#### 响应字段说明

| 字段 | 类型 | 说明 |
|------|------|------|
| `id` | int | 考试配置 ID |
| `total_questions` | int | 每次考试抽题总数（`choice_count + judge_count`） |
| `pass_score` | int | 合格分数线（百分制），达到此值即为通过 |
| `choice_count` | int | 选择题数量 |
| `judge_count` | int | 判断题数量 |
| `choice_score` | float | 选择题单题分值（如 `4` 表示每题 4 分） |
| `judge_score` | float | 判断题单题分值 |
| `total_score` | float | 本次考试满分（派生：`choice_count × choice_score + judge_count × judge_score`） |
| `pass_line` | float | 合格线实得分（派生：`total_score × pass_score / 100`） |
| `exam_duration` | int | 考试时限（秒），如 `1800` = 30 分钟 |
| `status` | int | 配置状态（`1`=启用，`0`=禁用） |

#### 失败响应示例

```json
{
  "code": -1,
  "data": "",
  "msg": "考试配置不存在"
}
```

---

### 4.5 获取考试题目

从题库中随机抽取考试题目（按配置比例抽取选择题 + 判断题），**不返回正确答案**。

- **接口地址**：`GET /api/distributor/exam/questions`
- **鉴权**：是

#### 请求参数

无

#### 成功响应示例

```json
{
  "code": 0,
  "data": {
    "questions": [
      {
        "id": 1,
        "question_type": 1,
        "title": "以下哪项是分销员必须遵守的行为规范？",
        "options": {
          "A": "可以自行修改商品价格",
          "B": "必须遵守平台定价策略",
          "C": "可以私下交易",
          "D": "可以跨区域销售"
        },
        "sort": 0,
        "score": 4
      },
      {
        "id": 10,
        "question_type": 2,
        "title": "分销员需要年满18周岁。",
        "options": {
          "A": "正确",
          "B": "错误"
        },
        "sort": 0,
        "score": 4
      }
    ],
    "total": 20,
    "duration": 1800,
    "pass_score": 60,
    "choice_score": 4,
    "judge_score": 4,
    "total_score": 80,
    "pass_line": 48
  },
  "msg": "获取成功"
}
```

#### 响应字段说明

| 字段 | 类型 | 说明 |
|------|------|------|
| `questions` | array | 题目列表（顺序已随机打乱） |
| `questions[].id` | int | 题目 ID，提交答题时使用 |
| `questions[].question_type` | int | 题型：`1`=选择题，`2`=判断题 |
| `questions[].title` | string | 题目内容 |
| `questions[].options` | object | 选项（选择题为 A/B/C/D，判断题仅 A/B：`A`=正确、`B`=错误） |
| `questions[].sort` | int | 排序值 |
| `questions[].score` | float | 本题分值（选择题=`choice_score`，判断题=`judge_score`） |
| `total` | int | 实际返回题目数 |
| `duration` | int | 考试时限（秒） |
| `pass_score` | int | 合格分数线（百分制） |
| `choice_score` | float | 选择题单题分值 |
| `judge_score` | float | 判断题单题分值 |
| `total_score` | float | 本次考试满分 |
| `pass_line` | float | 合格线实得分 |

> **注意**：题库不足时，返回的 `total` 可能小于 `config.total_questions`。

#### 失败响应示例

```json
{
  "code": -1,
  "data": "",
  "msg": "考试配置不存在"
}
```

---

### 4.6 提交考试答案

提交用户答题结果，系统自动批改。**通过后自动注册为分销员**，无需再调注册接口。

- **接口地址**：`POST /api/distributor/exam/submit`
- **鉴权**：是
- **Content-Type**：`application/json`

#### 请求参数

| 字段 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `answers` | array | 是 | 答题数组 |

**`answers` 数组中每个元素的结构**：

| 字段 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `question_id` | int | 是 | 题目 ID |
| `answer` | string | 是 | 用户答案（选择题为 A/B/C/D，判断题为 `A` / `B`，`A`=正确、`B`=错误） |

#### 请求体示例

```json
{
  "answers": [
    { "question_id": 1, "answer": "B" },
    { "question_id": 2, "answer": "A" },
    { "question_id": 10, "answer": "A" },
    { "question_id": 11, "answer": "B" }
  ]
}
```

#### 成功响应示例（考试通过，自动注册为分销员）

```json
{
  "code": 0,
  "data": "已成为分销员",
  "msg": "已成为分销员"
}
```

> 此时 `users.is_distributor` 已变更为 `1`，`user_distributor.status` 变更为 `5`。

#### 成功响应示例（考试未通过，可重考）

```json
{
  "code": 0,
  "data": {
    "record_id": 12,
    "total_questions": 20,
    "correct_count": 8,
    "choice_correct": 6,
    "judge_correct": 2,
    "obtained_score": 32,
    "total_score": 80,
    "score": 40.00,
    "pass_line": 48,
    "is_pass": false,
    "pass_score": 60,
    "detail": {
      "1": {
        "question_title": "以下哪项是分销员必须遵守的行为规范？",
        "question_type": 1,
        "question_score": 4,
        "user_answer": "A",
        "correct_answer": "B",
        "is_right": false
      },
      "10": {
        "question_title": "分销员需要年满18周岁。",
        "question_type": 2,
        "question_score": 4,
        "user_answer": "B",
        "correct_answer": "A",
        "is_right": false
      }
    }
  },
  "msg": "很遗憾，未通过考试"
}
```

#### 响应字段说明（未通过时）

| 字段 | 类型 | 说明 |
|------|------|------|
| `record_id` | int | 本次考试记录 ID |
| `total_questions` | int | 总题数 |
| `correct_count` | int | 答对数量（= `choice_correct + judge_correct`） |
| `choice_correct` | int | 答对选择题数 |
| `judge_correct` | int | 答对判断题数 |
| `obtained_score` | float | 实得分（按分值：`choice_correct × choice_score + judge_correct × judge_score`） |
| `total_score` | float | 本次考试满分 |
| `score` | float | 得分（百分制：`obtained_score / total_score × 100`，保留两位小数） |
| `pass_line` | float | 合格线实得分 |
| `is_pass` | bool | 是否通过（仍按 `score >= pass_score` 判定） |
| `pass_score` | int | 合格分数线（百分制） |
| `detail` | object | 答题明细（以 `question_id` 为 key） |
| `detail.{qid}.question_title` | string | 题目内容 |
| `detail.{qid}.question_type` | int | 题型 |
| `detail.{qid}.question_score` | float | 本题分值 |
| `detail.{qid}.user_answer` | string | 用户答案（已转大写） |
| `detail.{qid}.correct_answer` | string | 正确答案 |
| `detail.{qid}.is_right` | bool | 是否答对 |

#### 失败响应示例

| HTTP Status | code | msg | 触发场景 |
|-------------|------|-----|----------|
| 200 | -1 | `尚未购买分销礼包` | 未购买礼包 |
| 200 | -1 | `请先完成培训学习` | 未完成步骤一和二 |
| 200 | -1 | `答题数据不能为空` | 提交空答案 |
| 200 | -1 | `考试配置不存在` | 后台未启用考试配置 |
| 200 | -1 | `未找到有效的考试题目` | 题库无有效题目 |
| 200 | -1 | `保存考试记录失败` | 数据库写入异常 |

---

### 4.7 获取考试结果

查询用户历次考试的最高分、最近一次成绩、是否通过等汇总信息。

- **接口地址**：`GET /api/distributor/exam/result`
- **鉴权**：是

#### 请求参数

无

#### 成功响应示例

```json
{
  "code": 0,
  "data": {
    "is_pass": true,
    "pass_time": 1720442400000,
    "best_score": 90,
    "best_obtained_score": 72,
    "best_total_score": 80,
    "last_score": 90,
    "last_obtained_score": 72,
    "last_total_score": 80,
    "last_exam_time": 1720442400000,
    "total_exam_count": 3
  },
  "msg": "查询成功"
}
```

#### 响应字段说明

| 字段 | 类型 | 说明 |
|------|------|------|
| `is_pass` | bool | 是否有通过记录 |
| `pass_time` | int | 通过时间（毫秒级时间戳，`0` 表示未通过） |
| `best_score` | float | 历史最高分（百分制） |
| `best_obtained_score` | float | 历史最高实得分（按分值） |
| `best_total_score` | float | 对应考试满分 |
| `last_score` | float | 最近一次得分（百分制） |
| `last_obtained_score` | float | 最近一次实得分 |
| `last_total_score` | float | 最近一次考试满分 |
| `last_exam_time` | int | 最近一次考试时间（毫秒级时间戳） |
| `total_exam_count` | int | 累计考试次数 |

---

### 4.8 手动注册分销员

考试通过后系统会自动注册，前端通常无需调用。此接口用于异常场景下的补偿注册。

- **接口地址**：`POST /api/distributor/register`
- **鉴权**：是

#### 请求参数

无

#### 成功响应示例

```json
{
  "code": 0,
  "data": "已成为分销员",
  "msg": "已成为分销员"
}
```

#### 失败响应示例

| HTTP Status | code | msg | 触发场景 |
|-------------|------|-----|----------|
| 200 | -1 | `尚未购买分销礼包` | 未购买礼包 |
| 200 | -1 | `请先通过分销资格考试` | 状态 < 4，考试未通过 |
| 200 | 0 | `已成为分销员` | 重复调用（幂等） |

---

### 4.9 一键成为分销员（白名单，可选 / 应急补偿接口）

> **重要变更**：白名单用户的正式注册已由系统在各自然完成点**自动完成**（购买礼包成功或全部步骤完成即注册），**无需前端点击**。本接口仅作为后台 / 应急补偿入口保留，正常业务流程不再需要调用。

针对**解锁分销员白名单**用户：若因异常未自动注册，可手动调用本接口补注册，无需发起签署 / 培训 / 考试，直接完成注册。

- **接口地址**：`POST /api/distributor/quickRegister`
- **鉴权**：是

#### 前置依赖

- 调用方当前登录用户必须存在于 `distributor_unlock_whitelist` 表（即 `status` 返回的 `is_whitelist = 1`）。
- 经白名单跳过配置落地后，`user_distributor.status` 必须已达到「待注册」（`STATUS_WAIT_REGISTER = 4`）；否则需先完成未被跳过的步骤。
- 跳过步骤位掩码 `skip_steps` 含义见 [8.5 节](#85-新增表-distributor_unlock_whitelist)。

#### 请求参数

无（用户身份取自登录 Token）。

#### 成功响应示例

```json
{
  "code": 0,
  "data": "已成为分销员",
  "msg": "已成为分销员"
}
```

> 调用成功后 `users.is_distributor` 变更为 `1`，`user_distributor.status` 变更为 `5`（`STATUS_REGISTERED`）。后续 `status` 接口的 `next_step` 返回 `completed`。

#### 失败响应示例

| HTTP Status | code | msg | 触发场景 |
|-------------|------|-----|----------|
| 200 | -1 | `您不在解锁分销员白名单中，无法一键成为分销员` | 当前用户未被加入白名单 |
| 200 | -1 | `尚未初始化入驻流程` | 白名单配置异常，未生成入驻申请记录 |
| 200 | -1 | `请先完成未跳过的入驻步骤` | 入驻状态未达到「待注册」（`status < 4`） |
| 200 | 0 | `已成为分销员` | 重复调用（幂等，返回成功） |
| 200 | -1 | `操作异常` | 服务器内部异常（可查看日志） |

#### 与其他接口的关系

- 本接口是 [4.8 手动注册分销员](#48-手动注册分销员) 的「白名单快捷版」：二者最终都调用同一注册逻辑（设置 `status = 5`、`is_distributor = 1`），区别仅在于前置校验——白名单用户免除了签署 / 培训 / 考试的逐步校验。
- **正常流程不再需要本接口**：白名单用户在购买礼包成功或完成未被跳过的步骤后已由后端自动注册，前端只需轮询 [4.1 获取入驻状态](#41-获取入驻状态) 观察 `is_distributor` 与 `next_step = completed`，无需展示/调用任何「一键成为分销员」按钮。

---

### 4.10 课程列表

获取培训课程列表，返回课程基础信息及**当前用户的学习状态**。支持分页与多字段排序，数据结构包含封面、视频、名称、介绍、时长、已学时长、学习状态等全部字段。

> 接口挂载于 `/api/course/*`（与考试接口 `/api/exam/*` 同级），需登录鉴权。

- **接口地址**：`GET /api/course/list`
- **鉴权**：是

#### 请求参数

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `page` | int | 否 | 页码，默认 `1` |
| `limit` | int | 否 | 每页条数，默认 `10` |
| `sort_field` | string | 否 | 排序字段，可选 `sort`（默认）/`id`/`duration`/`create_time` |
| `sort_order` | string | 否 | 排序方向，`desc`（默认）/`asc` |

#### 成功响应示例

```json
{
  "code": 0,
  "data": {
    "list": [
      {
        "id": 1,
        "title": "分销员职业认知",
        "cover_image": "adv_/1720435200000.jpg",
        "cover_image_url": "https://your-bucket.oss-cn-hangzhou.aliyuncs.com/adv_/1720435200000.jpg",
        "video": "adv_/1720435201000.mp4",
        "video_url": "https://your-bucket.oss-cn-hangzhou.aliyuncs.com/adv_/1720435201000.mp4",
        "intro": "<p>本课程介绍分销员的基本职责与职业认知……</p>",
        "duration": 600,
        "sort": 100,
        "status": 1,
        "status_name": "启用",
        "learning_status": 1,
        "learning_status_name": "学习中",
        "learned_duration": 320,
        "progress": 53
      }
    ],
    "total": 3,
    "per_page": 10,
    "current_page": 1,
    "last_page": 1
  },
  "msg": "获取成功"
}
```

#### 响应字段说明（list 元素）

| 字段 | 类型 | 说明 |
|------|------|------|
| `id` | int | 课程 ID |
| `title` | string | 课程名称 |
| `cover_image` | string | 封面图片（OSS 相对路径） |
| `cover_image_url` | string | 封面图片完整访问地址 |
| `video` | string | 视频地址（OSS 相对路径） |
| `video_url` | string | 视频完整访问地址 |
| `intro` | string | 课程介绍（富文本 HTML） |
| `duration` | int | 课程时长（秒） |
| `sort` | int | 排序值（越大越靠前） |
| `status` | int | 课程状态（`1`=启用，`0`=禁用） |
| `status_name` | string | 课程状态名称 |
| `learning_status` | int | 学习状态（`0`=未开始，`1`=学习中，`2`=已完成） |
| `learning_status_name` | string | 学习状态名称 |
| `learned_duration` | int | 已学时长（秒） |
| `progress` | int | 学习进度百分比（`0~100`） |

#### 失败响应示例

| HTTP Status | code | msg | 触发场景 |
|-------------|------|-----|----------|
| 200 | -1 | `操作异常` | 服务器内部异常（可查看日志） |

---

### 4.11 课程详情

获取单门课程的完整详情，包含**完整课程介绍**与**用户实时学习进度**。

- **接口地址**：`GET /api/course/detail`
- **鉴权**：是

#### 请求参数

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `id` | int | 是 | 课程 ID |

#### 成功响应示例

```json
{
  "code": 0,
  "data": {
    "id": 1,
    "title": "分销员职业认知",
    "cover_image": "adv_/1720435200000.jpg",
    "cover_image_url": "https://your-bucket.oss-cn-hangzhou.aliyuncs.com/adv_/1720435200000.jpg",
    "video": "adv_/1720435201000.mp4",
    "video_url": "https://your-bucket.oss-cn-hangzhou.aliyuncs.com/adv_/1720435201000.mp4",
    "intro": "<p>本课程介绍分销员的基本职责与职业认知，包含：</p><p>1. 分销员定位……</p>",
    "duration": 600,
    "sort": 100,
    "status": 1,
    "status_name": "启用",
    "learning_status": 1,
    "learning_status_name": "学习中",
    "learned_duration": 320,
    "progress": 53
  },
  "msg": "获取成功"
}
```

#### 失败响应示例

| HTTP Status | code | msg | 触发场景 |
|-------------|------|-----|----------|
| 200 | -1 | `课程不存在或已下架` | 课程 ID 不存在或已禁用/删除 |
| 200 | -1 | `操作异常` | 服务器内部异常（可查看日志） |

---

### 4.12 同步学习进度

前端在用户学习过程中**定频（如每 3 秒一次）**上报当前播放位置，以及**课程结束时主动上报完成**。后端更新已学时长与学习状态；当该用户学完**所有启用课程**时，自动触发并完成分销员「第二步财商学习」（即 `user_distributor.status` 由「已签署待培训」推进到「已培训待考试」）。

- **接口地址**：`POST /api/course/syncProgress`
- **鉴权**：是

#### 请求参数（请求体 JSON）

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `course_id` | int | 是 | 课程 ID |
| `learned_duration` | int | 是 | 已学时长（秒）；定频上报时为当前播放位置，结束上报时为总时长 |
| `is_finish` | int | 否 | 是否学完（`0`=否，`1`=是）；默认 `0` |

#### 请求体示例

```json
{
  "course_id": 1,
  "learned_duration": 320,
  "is_finish": 0
}
```

```json
{
  "course_id": 1,
  "learned_duration": 600,
  "is_finish": 1
}
```

#### 成功响应示例（定频上报）

```json
{
  "code": 0,
  "data": {
    "course_id": 1,
    "status": 1,
    "status_name": "学习中",
    "learned_duration": 320,
    "progress": 53,
    "all_completed": false,
    "training_done": false
  },
  "msg": "进度已更新"
}
```

#### 成功响应示例（完成最后一门课，自动解锁步骤二）

```json
{
  "code": 0,
  "data": {
    "course_id": 3,
    "status": 2,
    "status_name": "已完成",
    "learned_duration": 480,
    "progress": 100,
    "all_completed": true,
    "training_done": true
  },
  "msg": "学习完成"
}
```

#### 响应字段说明

| 字段 | 类型 | 说明 |
|------|------|------|
| `course_id` | int | 课程 ID |
| `status` | int | 本课程最新学习状态（`0`=未开始，`1`=学习中，`2`=已完成） |
| `status_name` | string | 学习状态名称 |
| `learned_duration` | int | 最新已学时长（秒） |
| `progress` | int | 学习进度百分比（`0~100`） |
| `all_completed` | bool | 是否已完成全部启用课程 |
| `training_done` | bool | 是否已完成步骤二解锁（`all_completed=true` 且后端成功推进入驻状态） |

#### 逻辑说明

- **防回退**：已学时长采用 `max(已存已学时长, 本次上报)` 合并，避免前端定频上报乱序导致进度回退。
- **完成判定**：`is_finish=1` 或 `已学时长 ≥ 课程时长` 时，将本课程标记为「已完成」。
- **自动解锁**：当「启用中课程总数 == 该用户已完成数」时，自动调用 `DistributorService::completeTraining($uid)`（与 [4.3 节](#43-完成培训学习) 同逻辑，幂等），将 `user_distributor.status` 推进至「已培训待考试」并处理白名单自动注册。`training_done` 反映解锁是否成功。
- 旧接口 [4.3 完成培训学习](#43-完成培训学习)（`POST /api/distributor/training`）保留作为兼容/兜底入口，正常流程由课程完成自动触发，无需前端手动调用。

#### 失败响应示例

| HTTP Status | code | msg | 触发场景 |
|-------------|------|-----|----------|
| 200 | -1 | `课程不存在或已下架` | 课程 ID 不存在或已禁用/删除 |
| 200 | -1 | `操作异常` | 服务器内部异常（可查看日志） |

---

## 5. 用户信息接口变更

### `GET /api/user/info`

用于前端判断是否展示「分销中心」入口。响应中新增以下字段：

| 字段 | 类型 | 说明 |
|------|------|------|
| `is_distributor` | int | 是否正式分销员（`0`=否，`1`=是） |
| `distributor_status` | int | 入驻状态值，见 [3.1 节](#31-分销员入驻状态user_distributorstatus) |
| `distributor_status_name` | string | 入驻状态中文名称 |

> **v1.1 说明**：**重签相关字段（`need_resign` / `resign_status`）与签署预填字段（`true_name` / `has_card_no` / `sign_path`）只在 `GET /api/distributor/status` 返回**，本接口**未新增**字段。若需在分销中心入口处即展示重签红点/横幅，请进入分销中心后调用 `/api/distributor/status` 获取（该接口已做门禁缓存，开销可控）。

#### 响应示例（新增字段部分）

```json
{
  "code": 0,
  "data": {
    "info": {
      "...": "...",
      "is_distributor": 0,
      "distributor_status": 1,
      "distributor_status_name": "已购买礼包待签署"
    }
  },
  "msg": "获取成功"
}
```

#### 前端判断逻辑

```
if (distributor_status >= 1) {
    // 展示「分销中心」入口
}

if (is_distributor === 1) {
    // 已是正式分销员，可使用分销功能
}
```

---

## 6. 通用考试接口（备用）

以下接口为原考试模块的通用接口，已注册到 `/api/exam/*` 路由。不与分销流程强制绑定，可供其他业务场景复用：

| 方法 | 接口 | 说明 | 鉴权 |
|------|------|------|------|
| `GET` | `/api/exam/config` | 获取考试配置 | 是 |
| `GET` | `/api/exam/questions` | 随机抽题 | 是 |
| `POST` | `/api/exam/submit` | 提交答案 | 是 |
| `GET` | `/api/exam/passStatus` | 通过状态查询 | 是 |
| `GET` | `/api/exam/recordList` | 考试记录列表（支持分页） | 是 |

> 分销流程推荐使用 `/api/distributor/exam/*` 系列接口，步骤校验更完整。

---

## 7. 业务错误码汇总

| 错误信息 | 触发条件 |
|----------|----------|
| `授权凭据不存在或已过期，请重新登录` | Token 无效或过期 |
| `尚未购买分销礼包` | 未购买礼包即调用培训/考试/注册 |
| `尚未购买分销礼包，无法签署承诺书` | ~~未购买礼包即调用签署~~（**旧接口文案，已停用**） |
| `当前状态不可签署承诺书` | ~~状态异常（< 1）~~（**旧接口文案，已停用**） |
| `请填写真实姓名` | 签署发起时 `psn_name` 为空或格式非法（[4.2.1](#421-创建--获取签署链接)） |
| `请填写正确的身份证号` | 签署发起时 `card_no` 为空 / 长度非 18 / 格式非法 |
| `身份证号加密失败，请稍后重试` | 服务端加密密钥异常（不降级明文） |
| `请先绑定手机号或邮箱后再签署` | **防御性分支（理论不可达）**：注册为手机号/邮箱二选一，仅数据异常时命中 |
| `签署处理中，请稍后重试` | 同一用户并发发起签署（分布式锁拦截） |
| `签署流程创建失败，请稍后重试` | e签宝接口异常 |
| `当前状态不可签署分销协议` | 无任何可签署场景（异常数据） |
| `暂无已签署的协议` | 获取已签文件时无已完成记录（含越权访问） |
| `协议文件生成中，请稍后重试` | 流程已完成但已签文件仍在异步归档 |
| `请升级至最新版本，通过电子签署完成协议签署` | 调用**已停用**的旧接口 `POST /api/distributor/sign` |
| `请先签署分销承诺书` | 未签署即调用培训 |
| `请先完成培训学习` | 未培训即调用考试 |
| `请先通过分销资格考试` | 考试未通过即调用注册 |
| `尚未完成全部步骤` | 注册时步骤不完整 |
| `您不在解锁分销员白名单中，无法一键成为分销员` | 非白名单用户调用 `quickRegister` |
| `尚未初始化入驻流程` | 白名单配置异常，未生成入驻申请记录时调用 `quickRegister` |
| `请先完成未跳过的入驻步骤` | 白名单用户入驻状态未达到「待注册」即调用 `quickRegister` |
| `考试配置不存在` | 后台未启用考试配置 |
| `未找到有效的考试题目` | 题库中无有效题目 |
| `答题数据不能为空` | 提交空答案列表 |
| `保存考试记录失败` | 数据库写入异常 |
| `操作异常` | 服务器内部异常（可查看日志） |

---

## 8. 数据库相关

### 8.1 新增表 `user_distributor`

| 字段 | 类型 | 说明 |
|------|------|------|
| `id` | int(11) unsigned | 主键，自增 |
| `uid` | int(11) unsigned | 用户 ID（唯一索引） |
| `status` | tinyint(1) unsigned | 入驻状态（详见 [3.1](#31-分销员入驻状态user_distributorstatus)） |
| `sign_time` | int(11) unsigned | 签署承诺书时间（Unix 秒级时间戳）。**v1.1 起由电子签署回调写入** |
| `training_time` | int(11) unsigned | 培训完成时间 |
| `exam_record_id` | int(11) unsigned | 关联的考试记录 ID |
| `exam_pass_time` | int(11) unsigned | 考试通过时间 |
| `register_time` | int(11) unsigned | 注册为分销员时间 |
| `zero_signed` | tinyint(1) | `0` | **0 元分销员**是否已签署协议（详见 `docs/0元分销员接口文档.md`） |
| `resign_status` | tinyint(1) | `0` | **重签状态**（v1.1 新增）：`0`=不涉及｜`1`=待重签｜`2`=已重签 |
| `resign_time` | int(11) unsigned | `0` | **重签完成时间**（v1.1 新增，Unix 秒级） |
| `agreement_exempt` | tinyint(1) | `0` | **协议门禁豁免**（v1.1 新增）：`1`=豁免（白名单跳过签署 / 后台手动设置的两类人群，**无需签署**） |
| `create_time` | bigint(13) | 创建时间（毫秒） |
| `update_time` | bigint(13) | 更新时间（毫秒） |
| `del_time` | bigint(13) | 删除时间（软删除，毫秒） |

> DDL 脚本：`sql/feature_2601.sql`（基础表）、`sql/feature_esign.sql`（v1.1 新增字段）

### 8.2 `users` 表新增字段

| 字段 | 类型 | 默认值 | 说明 |
|------|------|--------|------|
| `is_distributor` | tinyint(1) unsigned | `0` | 是否分销员（`0`=否，`1`=是） |
| `true_name` | varchar(32) | 空 | 真实姓名。**v1.1 起**：由电子签署发起时采集写入，并可由 e签宝**核验结果校正** |
| `card_no` | varchar(255) | NULL | 身份证号码。**v1.1 起语义变更为「AES-256-GCM 密文」**（格式 `v1:{base64}`），**同一列曾被其它业务写入明文，已由迁移脚本一次性加密**；任何读取方不得假定明文 |

> ⚠️ **`card_no` 为高敏字段**：查询 `users` 时**必须用 `field()` 显式列出所需列**，禁止 `SELECT *`；接口 / 导出 / 日志一律脱敏或不下发（`/api/distributor/status` 仅返回 `has_card_no` 布尔值）。

### 8.3 `document_read_log` 新增类型

| 类型值 | 含义 |
|--------|------|
| `4` | 分销承诺书（`TYPE_DISTRIBUTION_COMMITMENT`） |

**v1.1 新增字段**：

| 字段 | 类型 | 说明 |
|------|------|------|
| `ext` | varchar(64) | 扩展字段，存 **e签宝签署流程 ID**（`sign_flow_id`），便于从留痕反查签署流程 |

> ⚠️ **重签不覆盖首次留痕**：重签时**仅刷新 `update_time`，不覆盖 `ext`**（保留首次签署的流程 ID 作为原始凭证）；重签件本身由 `esign_sign_flow(biz_type=2)` 承担。

### 8.4 触发时机

当用户支付商品礼包（`mall_order.goods_type = 2`）成功后，`ShopBusiness::success()` 自动调用 `UserDistributor::createApply($uid)` 创建 `user_distributor` 记录；若为**全跳白名单**用户，则在同一次支付成功回调中由 `DistributorService::onGiftPackPurchased()` 直接自动注册为分销员（`status = 5`、`is_distributor = 1`），无需前端主动触发。

其余自然完成点（签署 `sign`、培训 `training`、考试通过 `exam/submit`）也会在各自成功后调用统一收口逻辑 `reconcileAndRegister()`：若白名单用户已无未跳过步骤，则立即自动注册。白名单用户注册全程无需二次确认 / 点击。

SQL 脚本位于：`sql/feature_2601.sql`

### 8.5 新增表 distributor_unlock_whitelist

后台用于指定「可跳过分销入驻部分 / 全部强制步骤、一键成为正式分销员」的用户。与 [4.9 节](#49-一键成为分销员白名单) 直接关联。

| 字段 | 类型 | 说明 |
|------|------|------|
| `id` | int(11) unsigned | 主键，自增 |
| `uid` | int(11) unsigned | 用户 ID（唯一索引） |
| `skip_steps` | tinyint(1) unsigned | 跳过的入驻步骤**位掩码**（见下表） |
| `remark` | varchar(255) | 备注说明（选填） |
| `admin_id` | int(11) unsigned | 操作管理员 ID |
| `create_time` | int(11) unsigned | 创建时间 |
| `update_time` | int(11) unsigned | 更新时间 |

#### `skip_steps` 位掩码枚举

| 位值 | 常量 | 含义 |
|------|------|------|
| `1` | `SKIP_STEP_SIGN` | 跳过第1步：签署分销承诺书 |
| `2` | `SKIP_STEP_TRAINING` | 跳过第2步：完成分销培训学习 |
| `4` | `SKIP_STEP_EXAM` | 跳过第3步：通过分销资格考试 |

> 支持任意组合（合法取值 `1~7`），例如 `skip_steps = 5` 表示同时跳过第1步与第3步；`skip_steps = 7` 表示三步全部跳过。解析后的人读列表由 `DistributorUnlockWhitelist::decodeSteps()` 返回，对应 `status` 接口中的 `skip_steps_text`。

### 8.6 新增表 course / user_course_progress

培训课程体系（财商学习第二步）的持久化表，分别对应「课程配置」与「用户学习进度」。SQL 脚本位于 `sql/feature_2601.sql`。

#### 8.6.1 course 课程表

| 字段 | 类型 | 说明 |
|------|------|------|
| `id` | int(11) unsigned | 主键，自增 |
| `title` | varchar(200) | 课程名称 |
| `cover_image` | varchar(512) | 封面图片（OSS 相对路径） |
| `video` | varchar(512) | 视频地址（OSS 相对路径） |
| `intro` | text | 课程介绍（富文本 HTML） |
| `duration` | int(11) unsigned | 课程时长（秒） |
| `sort` | int(11) | 排序（值越大越靠前） |
| `status` | tinyint(1) | 状态（`0`=禁用，`1`=启用） |
| `create_time` | bigint(13) | 创建时间（毫秒时间戳） |
| `update_time` | bigint(13) | 更新时间（毫秒时间戳） |
| `del_time` | bigint(13) | 删除时间（毫秒时间戳，软删除） |

#### 8.6.2 user_course_progress 用户课程学习进度表

| 字段 | 类型 | 说明 |
|------|------|------|
| `id` | int(11) unsigned | 主键，自增 |
| `uid` | int(11) unsigned | 用户 ID |
| `course_id` | int(11) unsigned | 课程 ID |
| `learned_duration` | int(11) unsigned | 已学时长（秒） |
| `status` | tinyint(1) | 学习状态（`0`=未开始，`1`=学习中，`2`=已完成） |
| `finish_time` | bigint(13) | 完成时间（毫秒时间戳） |
| `create_time` | bigint(13) | 创建时间（毫秒时间戳） |
| `update_time` | bigint(13) | 更新时间（毫秒时间戳） |

> 唯一索引 `uk_uid_course (uid, course_id)`，保证每用户每课程仅一条进度记录。`status` 状态枚举与 [4.12 节](#412-同步学习进度) 的 `learning_status` 一致。

### 8.7 新增表 `esign_sign_flow`（电子签署流程，v1.1）

e签宝签署流程记录，对应 [4.2 节](#42-签署分销承诺书) 全部接口。SQL 脚本位于 `sql/feature_esign.sql`。

| 字段 | 类型 | 说明 |
|------|------|------|
| `id` | int unsigned | 主键，自增 |
| `uid` | int unsigned | 用户 ID |
| `biz_type` | tinyint | 业务类型：`1`=首次签署｜`2`=重签 |
| `env` | varchar(16) | 运行环境 `sandbox` / `prod`（**沙箱与生产数据隔离**） |
| `sign_flow_id` | varchar(64) | e签宝签署流程 ID（唯一索引 `uk_sign_flow_id`） |
| `template_id` | varchar(64) | 流程模板 ID（留档） |
| `template_version` | varchar(32) | 协议版本号（留档，用于展示 `agreement_version`） |
| `signer_account` | varchar(64) | 签署人 e签宝账号（手机号或邮箱；接口层不回传原值） |
| `signer_account_type` | tinyint | `0`=未知｜`1`=手机号｜`2`=邮箱 |
| `signer_name` | varchar(64) | 签署人姓名（以 e签宝核验结果回写） |
| `status` | tinyint | `0`创建中｜`1`签署中｜`2`已完成｜`3`已过期｜`4`已撤销｜`5`失败 |
| `short_url` | varchar(255) | 签署页短链接（**不持久化长链**，长链含一次性 token） |
| `file_object` | varchar(255) | 已签文件 **OSS objectKey**（私有读，**不存 URL**；对外一律换取 5 分钟签名 URL） |
| `last_check_time` | int unsigned | 对账最近查询时间（秒，用于节流与兜底扫描） |
| `finish_time` | int unsigned | 签署完成时间（秒） |
| `create_time` / `update_time` / `del_time` | bigint(13) | 毫秒时间戳 / 软删除 |

### 8.8 新增表 `esign_notify_log`（回调流水，v1.1）

e签宝回调流水，用于**幂等去重 + 留痕**。唯一索引 `uk_dedup (sign_flow_id, action, signer_ref)`。

| 字段 | 类型 | 说明 |
|------|------|------|
| `id` | bigint unsigned | 主键，自增 |
| `sign_flow_id` | varchar(64) | 签署流程 ID |
| `action` | varchar(64) | 事件类型（如 `sign-flow-finished`） |
| `signer_ref` | varchar(64) | 签署方标识（由 `order` / `accountId` / `thirdOrderNo` 组合） |
| `env` | varchar(16) | 运行环境 |
| `verify_ok` | tinyint | 验签是否通过 |
| `raw` | text | 回调原文（**白名单化后落库，不含任何身份信息**） |
| `create_time` / `update_time` / `del_time` | bigint(13) | 毫秒时间戳 / 软删除 |

> **说明**：e签宝官方回调 **无 `eventId` 字段**，故幂等键由 `sign_flow_id + action + signer_ref` 构造。
> **关键**：该表**仅用于留痕与重复投递短路**，「是否已处理」以**业务表实际结果**判定（首次签署：`status>=2` 或 `zero_signed=1`；重签：`resign_status=2`），确保首次处理中途失败后 e签宝重试仍能补齐业务状态。

### 8.9 电子签署回调地址（运维配置）

| 项 | 值 |
|----|----|
| 回调地址 | `POST /api/esign/notify` |
| 鉴权 | **免 Token**（路由不挂 `ApiTokenCheck`），来源校验为 **IP 白名单 + HMAC-SHA256 验签** |
| 幂等 | 见 [8.8](#88-新增表-esign_notify_log回调流水v11) |
| 兜底 | 定时对账任务（5 分钟级）扫描卡在中途的流程并修正，回调丢失不影响最终一致 |

> 前端**无需感知**回调细节；此处仅登记，便于前后端联调时确认「回调已到达但前端仍显示未签署」类问题的排查路径。

---

## 9. 前端交互指引

### 9.1 入口展示判断

在用户登录态下，从 `/api/user/info` 获取 `distributor_status`：

- **`distributor_status = 0`**：不展示分销中心入口，引导用户购买商品礼包
- **`distributor_status >= 1`**：展示「分销中心」入口

### 9.2 进入分销中心后的页面流程

1. **调用 `/api/distributor/status`** 获取当前进度
2. 根据 `next_step` 渲染对应页面：

| `next_step` | 渲染页面 | 用户操作 |
|-------------|----------|----------|
| `sign` | 签署承诺书弹窗 | 展示协议正文（富文本）+ 采集**真实姓名 + 身份证号** + 隐私授权勾选 → `POST /api/distributor/sign/create` → 打开 `sign_url` → 轮询 `GET /api/distributor/sign/status`（详见 [4.2.4](#424-完整前端流程含首次签署与重签)） |
| `training` | 培训学习页 | 调用 `GET /api/course/list` 展示课程列表 → 进入课程 `GET /api/course/detail` 播放视频，学习中每 3 秒 `POST /api/course/syncProgress` 上报进度，结束时 `is_finish=1` 上报；全部课程完成后后端自动推进至 `exam` 步骤（无需手动调用 `training`） |
| `exam` | 资格考试页 | 调用 `GET /api/distributor/exam/questions` 获取题目 → 答题 → `POST /api/distributor/exam/submit` |
| `register` | 等待/确认页 | 提示「即将注册」或调用 `POST /api/distributor/register` 补注册（白名单用户到达此节点后由系统自动注册，通常无需前端操作） |
| `completed` | 分销主页 | 已是分销员，展示分销功能 |

### 9.3 课程学习页面交互细节

```
进入培训学习页
│
├─ 调用 GET /api/course/list（分页/排序，返回每门课程学习状态）
├─ 用户点击某课程 → GET /api/course/detail（完整介绍 + 实时进度）
│
├─ 播放视频
│   ├─ 每 3 秒 → POST /api/course/syncProgress（learned_duration=当前位置, is_finish=0）
│   │   └─ 后端 max 合并已学时长，状态置「学习中」
│   └─ 播放结束 → POST /api/course/syncProgress（learned_duration=总时长, is_finish=1）
│       └─ 本课程置「已完成」
│
├─ 循环完成全部课程
│   └─ 最后一门完成上报后，后端判定「启用课程全部完成」
│       └─ 自动调用 completeTraining → user_distributor.status 推进至「已培训待考试」
│           └─ 返回 all_completed=true, training_done=true
└─ 轮询 GET /api/distributor/status，next_step 变为 exam，进入资格考试
```

### 9.4 考试页面交互细节

```
进入考试页
│
├─ 调用 GET /api/distributor/exam/config（获取时长、题数）
├─ 调用 GET /api/distributor/exam/questions（获取题目）
│
├─ 倒计时开始（根据 exam_duration）
├─ 用户答题
│
├─ 提交 → POST /api/distributor/exam/submit
│   ├─ is_pass = true  → 显示「恭喜，已成为分销员！」（得分 X / 满分 Y）
│   └─ is_pass = false → 显示实得分 / 满分 / 合格线 + 分题型答对统计 + 答题明细，允许「重新考试」
└─ 查询成绩 → GET /api/distributor/exam/result（返回 best/last 的实得分与满分）
```

### 9.5 注意事项

- **三步顺序**不可跳过：`can_sign` / `can_training` / `can_exam` 为 `true` 时才允许对应操作。
- 签署和培训为**幂等操作**：重复调用不会重复记录时间。培训完成现已由课程进度自动触发（见 [4.12 节](#412-同步学习进度)），`POST /api/distributor/training` 仅作为兼容/兜底入口保留。
- 考试**可重考**：未通过时 `user_distributor.status` 保持为 `3`，下次可重新提交。
- 考试通过后**自动注册**：`POST /api/distributor/exam/submit` 在 `is_pass = true` 时直接返回 `已成为分销员`，无需额外调用。
- **白名单自动开通（无需用户操作）**：白名单用户在购买礼包成功（全部跳过）或完成最后一个未被跳过的步骤（部分跳过）后，由后端自动注册为分销员（`is_distributor = 1`、`next_step = completed`），前端**无需**展示或调用「一键成为分销员」按钮；如需兜底可参考 [4.9 节](#49-一键成为分销员白名单) 的应急接口，但正常流程不依赖它。
- 登录鉴权：所有接口要求登录 Token，未登录返回 `code = 10000`。
- **签署已改为 e签宝电子签署**（详见 [4.2 节](#42-签署分销承诺书)）：前端不再「勾选即完成」，须 `sign/create` 打开签署页 + 轮询 `sign/status` 确认；**旧接口 `POST /api/distributor/sign` 已停用**，调用仅返回升级提示。
- **身份证号与隐私授权（强制）**：签署弹窗须采集真实姓名 + 身份证号，并提供**隐私政策授权勾选**（未勾选禁止提交）；身份证号**不得本地缓存**，接口回显一律脱敏或仅返回布尔标记。
- **重签引导**：`/api/distributor/status` 返回 `need_resign = true` 时，须在分销中心顶部展示**重签横幅**并在用户进入时弹出重签弹窗（文案见 [4.2.4](#424-完整前端流程含首次签署与重签)）；未完成重签期间，**提现入口与邀请/推广入口须由前端拦截**并引导去重签（提现后端不做硬拦，前端是唯一提示位，务必保留）。

### 9.6 分数统计与结果展示示例

考试计分口径（与后端一致）：

- **满分（total_score）** = `choice_count × choice_score + judge_count × judge_score`
- **实得分（obtained_score）** = `答对选择题数 × choice_score + 答对判断题数 × judge_score`
- **百分制（score）** = `obtained_score / total_score × 100`（保留两位小数）
- **合格线实得分（pass_line）** = `total_score × pass_score / 100`
- **是否通过** 仍以 `score >= pass_score` 判定（`pass_score` 为百分制阈值，逻辑不变）

> 例如默认配置 `choice_score = 4`、`judge_score = 4`、`choice_count = 15`、`judge_count = 5`：满分 `15×4 + 5×4 = 80`，合格线 `80 × 60 / 100 = 48`。若用户答对选择题 12 道、判断题 4 道，则实得分 `12×4 + 4×4 = 64`，百分制 `64 / 80 × 100 = 80`，通过。

#### 答题页（取数自 4.5 获取考试题目）

- 顶部提示：`本次考试满分 {total_score} 分，合格线 {pass_line} 分`
- 每题标注：`本题 {questions[i].score} 分`（选择题显示 `choice_score`、判断题显示 `judge_score`）
- 倒计时依据 `duration`（秒）

#### 结果页（取数自 4.6 提交考试答案 / 4.7 获取考试结果）

- 主分数：`您的得分：{obtained_score} / {total_score} 分（百分制 {score} 分）`
- 合格线：`合格线：{pass_line} 分`
- 分题型统计：`选择题 答对 {choice_correct}/{choice_count}　判断题 答对 {judge_correct}/{judge_count}`
- 明细：`detail` 中每项含 `question_score`、`user_answer`、`correct_answer`、`is_right`，用于逐题回顾
- 通过时显示「恭喜，已成为分销员！」；未通过时提供「重新考试」入口

> 历史成绩可在 4.7 接口获取 `last_obtained_score / last_total_score` 与 `best_obtained_score / best_total_score`，用于成绩趋势展示。
