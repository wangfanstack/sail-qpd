# 分销协议 e签宝接入 · 前端方案

> **版本**：v1.3
> **日期**：2026-10-09
> **上游依据**：`doc/分销协议e签宝接入方案-v3.2.md`（接口契约 §7、状态机 §10、前端实现 §18~§24）
> **定位**：从 v3.2 全量方案中**单独抽离的前端实施文档**。只回答两件事：**① 改哪些页面；② 每个页面在每种状态下长什么样、点什么、提示什么**。
> **范围**：App + H5（不含微信小程序，D2）。
> **前置代码基线**：签署判定权仍在 `my.vue` 前端；协议正文走 `mp-html` + `/api/article/text`。
>
> **v1.3 修订（业务确认）**
> 8. **不新增页面** —— 已签 PDF **直接在「我的协议 → 分销协议」tab 内渲染**（废弃 v1.2 的 `signed-agreement.vue` 独立查看页方案），保证「我的协议」三个 tab 连续浏览不被割裂；底部操作条提供**下载 PDF**。
> 9. **取消成功态弹窗** —— 签署完成后**不弹任何成功态**，自动关闭弹窗并由「我的」页**分销中心卡按分销员状态改变展示**。连带：弹窗内「查看已签协议」按钮**删除**，已签 PDF 的**唯一入口** = 「我的协议 → 分销协议」tab（§5.2.2.1）。
> 10. **App 渲染方式定为 A2（PDF → 页图片流）** —— 纯 Vue 渲染、无原生组件层级风险；A1 同层原生组件列为后续增强，本期不做（§6.3.1）。
> 11. **未签署态仅文案**（无「去签署」按钮）；**重签提醒仅在「分销中心」页弹，「我的」页不弹**。
>
> **v1.2 修订（业务确认）：已签 PDF 改为端内渲染**
> 6. **已签协议改为应用内渲染浏览 + 下载按钮** —— 废弃「跳系统浏览器」方案。App 用**原生能力在页/tab 内嵌渲染**；H5 用**内嵌 iframe 渲染**。两端均提供**下载**按钮。⚠️ 该调整**反转**了上游 v3.2 §3「不做：App 内置 PDF 预览」与 §21.2 的结论，需同步回写上游文档。
> 7. **签名 URL 短时效（300s）→ 必须先落本地再渲染**（App）；H5 渲染走 blob 时不依赖 OSS 的 `Content-Disposition`。
>
> **v1.1 修订（业务确认）**
> 1. **签署改为两步弹窗** —— 第一步沿用原「阅读 + 勾选 + 同意」弹窗；点「同意」后弹出**第二步签署信息弹窗**（姓名 / 身份证 / 电话·Email，按业务给定稿）。所有**状态态弹窗统一复用第二步的版式**，仅状态文案与按钮不同；**签署完成弹窗不再展示协议正文**。
> 2. **重签只弹第二步** —— 重签不再走阅读步骤；重签提醒改为「分销中心**弹窗提醒**」（原横幅方案作废）。
> 3. **「我的协议」页收敛改造** —— 三 tab 不变；承诺书 / 管理规则照旧读富文本；**分销协议 tab**：已签署 → 直接打开已签 PDF（可下载），未签署 → tab 内显示「您还未签署分销协议」。**不新增签署状态卡与底部操作条**。
> 4. **单篇协议阅读页（`protocol.vue`）不改动** —— 仍为富文本阅读页；已签署用户不会进入该页（分销协议 tab 直接打开 PDF）。
> 5. **门禁拦截（提现 / 邀请）本期不做** —— 保持现状，前端不加任何拦截。

---

## 目录

- [1. 前端范围与继承约束](#1-前端范围与继承约束)
- [2. 现状盘点（改动前基线）](#2-现状盘点改动前基线)
  - [2.1 工程已有可复用能力（PDF 渲染选型的依据）](#21-工程已有可复用能力pdf-渲染选型的依据)
- [3. 改动总览](#3-改动总览)
  - [3.1 文件改动清单](#31-文件改动清单)
  - [3.2 页面地图](#32-页面地图)
  - [3.3 新增 utils/esign.js](#33-新增-utilsesignjs)
  - [3.4 新增签署弹窗组件](#34-新增签署弹窗组件)
- [4. 接口契约（前端消费视角）](#4-接口契约前端消费视角)
- [5. 页面改造详述 · 页面 A：签署两步弹窗](#5-页面改造详述--页面-a签署两步弹窗)
- [6. 页面改造详述 · 页面 B：我的协议页](#6-页面改造详述--页面-我的协议页)
  - [6.2 分销协议 tab 二态](#62-分销协议-tab-二态)
  - [6.3 App 端：tab 内渲染方案](#63-app-端tab-内渲染方案)
  - [6.4 H5 端：tab 内渲染方案](#64-h5-端tab-内渲染方案)
  - [6.5 「下载」按钮行为矩阵](#65-下载按钮行为矩阵)
  - [6.6 交互细则（tab 内渲染特有）](#66-交互细则tab-内渲染特有)
  - [6.7 异常与兜底](#67-异常与兜底)
  - [6.8 其他](#68-其他)
- [7. 页面改造详述 · 页面 C：单篇协议阅读页（不改动）](#7-页面改造详述--页面-c单篇协议阅读页不改动)
- [8. 页面改造详述 · 页面 D：分销中心](#8-页面改造详述--页面-d分销中心)
- [9. 状态 → UI 映射总表（唯一口径）](#9-状态--ui-映射总表唯一口径)
- [10. 签署中断与返回 App（前端专项）](#10-签署中断与返回-app前端专项)
- [11. 跨端打开与跳转](#11-跨端打开与跳转)
  - [11.1 签署链接（外链）](#111-签署链接外链)
  - [11.2 已签 PDF（tab 内渲染 + 下载）](#112-已签-pdftab-内渲染--下载)
- [12. 异常与降级](#12-异常与降级)
- [13. 埋点与日志](#13-埋点与日志)
- [14. 前端验收自测用例](#14-前端验收自测用例)
- [15. 待确认与风险](#15-待确认与风险)
- [16. 视觉规范速查](#16-视觉规范速查)

---

## 1. 前端范围与继承约束

| # | 约束 | 出处 | 对前端的具体影响 |
|---|---|---|---|
| 1 | 签署判定权归 e签宝回调，**前端点击不再等于成功** | D1/D5/§1.2 | 原 `postRequest(distributorSign)` 的「点击即成功」链路废弃，改为「创建流程 → 跳外链 → 回查状态」 |
| 2 | 客户端仅 **App + H5** | D2 | 无需小程序授权、无需业务域名配置 |
| 3 | **不接受降级**（无「回退勾选签署」） | D5 | 不保留旧勾选通道兜底；e签宝不可用只能提示重试 |
| 4 | 协议正文**保留富文本 `GET /api/article/text`**，不读 e签宝 | D15 | 正文渲染仍用 `mp-html`，**无新增接口、无 PDF 渲染依赖** |
| 5 | 前端采集**姓名 + 身份证号**，有效期由后端算 | D8/§12.4 | 表单只提交 `psn_name` / `card_no`；**禁止前端计算有效期** |
| 6 | **签署账号由后端取值**（手机号优先，不可用则邮箱） | D9 | 「电话/Email」框为**自动填充展示**，不参与提交 |
| 7 | 无「账号为空」补全引导 | v3.2 §22 | 不新增绑定手机号 / 邮箱的引导入口 |
| 8 | ~~已签 PDF 走系统浏览器，App 内不渲染~~ → **已签 PDF 改为端内渲染** | **业务确认（v1.2 反转 §3/§21；v1.3 收口到 tab 内）** | 已签 PDF **直接在「我的协议 → 分销协议」tab 内渲染**（**不新增页面**）：App 用 **A2（PDF→页图片流）**，H5 用**内嵌 iframe**；tab 底部提供**下载**按钮。**不引入 pdf.js**；不使用 `web-view` 直连 PDF（见 §6.3 选型） |
| 9 | 已签文件为 **300s 短期签名 URL**，**禁止缓存** | §7.3 | 每次进入该 tab **重新换取**；App 必须先 `downloadFile` 落本地再渲染；URL 不落 storage / 不上报埋点 |
| 10 | 存量重签**只做签署动作**，不改状态与权益 | D3/§10.3 | 重签仅切换文案与 `sign_type`，页面不出现「权益变化」类文案 |
| 11 | **门禁拦截（提现 / 邀请）本期前端不做** | 业务确认 | 提现、邀请入口保持现状，不新增拦截与提示 |
| 12 | **H5 内嵌渲染优先走 blob，不依赖 OSS 响应头** | §15.2 + 新增 | 走 `fetch → blob → objectURL` 时 MIME 自控；若改走 iframe 直连，则后端签名 URL **必须**带 `response-content-disposition=inline`（见 §15 待确认 1） |
| 13 | **原生 PDF 渲染能力为新增依赖** | 新增 | 工程当前无 PDF 渲染能力（`uni_modules` 仅 `mp-html`/`mescroll-uni`/`colorful-uni-perm`），需原生同学新增并按 `build.py` 同步（见 §6.3.1 / §6.3.4） |
| 14 | **App 端渲染方式已定：A2「PDF→页图片流」** | 业务确认 | 因 uni-app App 端 vue 页面第三方原生组件**默认非同层**（可能盖住 tab 栏 / 底部按钮），**本期确定用 A2**（原生逐页渲染为图片 + Vue 图片流），无层级风险；A1 同层原生组件列为后续增强 |

---

## 2. 现状盘点（改动前基线）

| 页面 / 文件 | 现状 | 与目标差距 |
|---|---|---|
| `pages/my/my.vue`<br>合规承诺书弹窗（L232-256） | 自定义遮罩弹窗 `.promise-mask/.promise-dialog`；`mp-html` 渲染 `articleText(id=5)`；单个勾选框 + 「同意」按钮；点按钮直接 `POST /api/distributor/sign` → Toast「签署成功」 | ① 无身份信息采集；② 点即成功（无法律效力）；③ 无任何签署中 / 失败 / 过期状态 |
| `pages/my/distributor/agreement.vue`<br>「我的协议」 | 三个 tab（承诺书5 / 分销协议7 / 管理规则6），`mp-html` 渲染 + 本地 `cache` 缓存 | 「分销协议」tab 仍为富文本正文，未与「已签 PDF / 未签署」状态联动 |
| `pages/my/distributor/protocol.vue`<br>单篇协议阅读 | `mp-html` + 底部「我已阅读并同意」（滚到底可点） | **不改动**（v1.1 修订） |
| `pages/my/team/team.vue`<br>分销中心 | 快捷入口已有「我的协议」（L63-67，跳 `agreement`） | 需新增**重签提醒弹窗**（`need_resign=true`） |
| `pages/withdrawal/index.vue`<br>提现 | 无门禁前置校验 | **不改动**（v1.1 修订） |
| `pages/share/share.vue`<br>邀请推广 | 无门禁前置校验 | **不改动**（v1.1 修订） |
| `api/index.js` | 已有 `articleText` / `distributorStatus` / `distributorSign`(旧) | 需新增 3 个接口常量，`distributorSign` 停用 |
| `utils/` | 无外链打开封装 | 需新增 `utils/esign.js` |
| `manifest.json` | 已有 `"schemes": "ykmall"`（L202） | 需在 e签宝控制台报备为回跳 Scheme（不改代码） |

### 2.1 工程已有可复用能力（PDF 渲染选型的依据）

| 能力 | 现状 | 对本次改造的价值 |
|---|---|---|
| `uni.openDocument({filePath, fileType:'pdf'})` | **已有先例**：`pages/im/chat.vue` L1748、L1836-1854 | App 端**零依赖**文档预览兜底通道（独立全屏原生预览，非页面内嵌） |
| `uni.downloadFile` + 本地路径 | **已有先例**：`pages/im/chat.vue` L1828-1854 | PDF 落地本地的成熟写法 |
| `utils/im/download.js#cacheMedia(url, size, {onProgress})` | **已封装**，App 专用（H5 返回 `''`），带进度 + LRU 缓存 | PDF 下载可直接复用（进度与超时治理现成） |
| `plus.runtime.openFile` | **已有先例**：`pages/im/chat.vue` L1776-1792 | 兜底「选择应用打开」 |
| `web-view` 组件 | **已有先例**：`pages/ai/ai.vue`、`pages/kf/kf53.vue`；**并有「旧内核白屏」兜底经验**（`ai.vue` L213-223） | ⚠️ 仅作为**风险参考**：直连 PDF 在 Android WebView 会白屏/触发下载，**不采用** |
| PDF 预览插件 / pdf.js | **均无**（`uni_modules` 仅 `mp-html` / `mescroll-uni` / `colorful-uni-perm`） | 需新增（原生插件） |
| 原生插件工程能力 | `nativeplugins/`（`keep-alive`、`TRTCCloudUniPlugin`）+ 壳工程 `build.py` 支持动态同步 `uni-*.aar` | 新增 PDF 预览原生插件**可行**，iOS 侧需同步 `plugin` 配置 |

**当前链路（待替换）**

```
用户勾选 ☑ → 点「同意」→ POST /api/distributor/sign → code=0 → Toast「签署成功」→ 刷新状态
```

**目标链路（前端视角）**

```
[弹窗①·阅读] 正文富文本 + 勾选 → 点「同意」
      ▼
[弹窗②·签署信息] 姓名 / 身份证 / 电话·Email → 点「确认去签署」
      ▼
POST /sign/create {psn_name, card_no, client_type}
  ├ status=0 → 1s 退避重试（上限 8 次），按钮「准备中…」
  └ status=1 → openURL(sign_url) → App 退后台（暂停轮询）
        ▼ 用户在系统浏览器完成 e签宝实名 + 手写签名 + 企业落章
     onShow 回前台 → GET /sign/status?refresh=1
        ├ signed=true → 🚫 关闭弹窗（无成功态）+ 刷新分销中心卡（§5.2.2.1）
        └ 仍 status=1 → 「上次签署未完成」+「继续签署」
```

---

## 3. 改动总览

### 3.1 文件改动清单

| # | 文件 | 类型 | 改动摘要 | 优先级 |
|---|---|---|---|---|
| 1 | `api/index.js` | 改造 | 新增 `distributorSignCreate` / `distributorSignStatus` / `distributorSignFile`；`distributorSign` 保留但不再调用 | P0 |
| 2 | `utils/esign.js` | **新增** | `openSignUrl()` / `fetchSignedFileUrl()` / `prepareSignedFile()` / `renderPdfPages()` / `downloadSignedFile()` / `SIGN_STATUS` / `SIGN_TYPE` | P0 |
| 3 | `components/distributor/sign-agreement-popup.vue` | **新增** | 两步签署弹窗（步骤①阅读、步骤②签署信息），承载全部状态态 | P0 |
| 4 | `pages/my/my.vue` | 改造 | 移除内联承诺书弹窗（改调组件）；`onShow` 增加签署状态回查；任务流第 1 步接入新弹窗 | P0 |
| 5 | **`pages/my/distributor/agreement.vue`** | 改造 | **「分销协议」tab 内直接渲染已签 PDF + 底部下载条**（见 §6.1~§6.7）；未签署显示「您还未签署分销协议」；承诺书 / 管理规则 tab **不动**；`onLoad` 支持 `?tab=1` 深链（§6.6） | P0 |
| 6 | **原生 PDF 渲染能力**（`nativeplugins/` 或 `uni_modules/`） | **新增** | **已确认走 A2**：Android `android.graphics.pdf.PdfRenderer`（API 21+，零外部依赖）/ iOS `PDFKit`（iOS 11+）→ **逐页渲染为图片**，供 Vue 图片流展示。**需原生同学实现 + 壳工程 `build.py` 同步**（§6.3.4） | P0 |
| 7 | `pages/my/team/team.vue` | 改造 | 新增**重签提醒弹窗**（`need_resign=true`）；「我的协议」入口**不调整** | P1 |
| 8 | `manifest.json` | 配置 | **不改代码**；确认 `schemes=ykmall` 已在 e签宝控制台登记（M0 报备） | P0 |
| — | `pages/my/distributor/protocol.vue` | **不改动** | 保持原富文本阅读页 | — |
| — | `pages/withdrawal/index.vue` / `pages/share/share.vue` | **不改动** | 门禁拦截本期不做 | — |

### 3.2 页面地图

```
「我的」pages/my/my.vue
 ├─ 分销中心卡（三态）──┬─ 未签： [签署承诺书] ──→ ★弹窗①(阅读) ─「同意」→ ★弹窗②(签署信息)
 │                     └─ 任务流第1步「合规承诺书」─→ ★弹窗① ─「同意」→ ★弹窗②
 └─ 常用工具 [提现] ──→ 保持现状（无拦截）

「分销中心」pages/my/team/team.vue
 ├─ ★ 重签提醒弹窗（新增，need_resign=true 自动弹出）
 │        └─ 点「去重签」──→ ★弹窗②(重签变体)
 └─ 快捷入口 [我的协议]（不调整）──→ pages/my/distributor/agreement.vue
                                        ├─ tab 承诺书   → 富文本（原样）
                                        ├─ tab 管理规则 → 富文本（原样）
                                        └─ tab 分销协议 → ★ 已签署：**本 tab 内直接渲染 PDF**
                                                             + 底部【下载 PDF】
                                                          未签署：「您还未签署分销协议」
                                        ↑ 查看已签 PDF 的**唯一入口**（弹窗内不再提供）

签署完成（sign_status=2）
 └─ 🚫 不弹窗：关闭弹窗 → 刷新 user/info + /distributor/status
      → 「我的」页分销中心卡自动切换展示分支（§5.2.2.1）

pages/my/distributor/protocol.vue（单篇阅读，不改动）
```

### 3.3 新增 `utils/esign.js`

| 导出 | 签名 | 职责 | 关键实现 |
|---|---|---|---|
| `SIGN_STATUS` | `{CREATING:0, SIGNING:1, DONE:2, EXPIRED:3, REVOKED:4, FAILED:5}` | 状态常量，全局唯一口径 | 常量表 |
| `SIGN_TYPE` | `{NONE:0, FIRST:1, AGAIN:2}` | 签署类型常量 | 常量表 |
| `openSignUrl(url)` | `(url: string) => void` | 打开 e签宝签署页（**外链**） | App → `plus.runtime.openURL(url)`；H5 → `window.location.href = url` |
| `fetchSignedFileUrl()` | `() => Promise<{file_url, expires_in, signed_time, agreement_version}>` | 换取已签 PDF 短期签名 URL | 包 `distributorSignFile`；**不缓存**，每次调用都重新换取 |
| `prepareSignedFile()` | `() => Promise<localPath\|''>` | 下载 PDF 到本地（App 专用） | 复用 `utils/im/download.js#cacheMedia(url, size, {onProgress})`；H5 直接返回 `''` |
| `renderPdfPages(localPath)` | `=> Promise<string[]>` | App 端把本地 PDF **逐页渲染成图片**，返回图片路径数组 | 调用原生 `renderPdfPages`（Android `PdfRenderer` / iOS `PDFKit`）；结果写 `_doc/.esign_pdf/`；H5 空实现（由组件内 `iframe` 渲染） |
| `renderSignedFileAsBlobUrl()` | `=> Promise<string>` | H5 端生成 `[object URL]` 供 `iframe` 渲染 | `fetch(file_url)` → `blob` → `URL.createObjectURL({type:'application/pdf'})`；被 CORS 拦则回退返回原始 `file_url`（iframe 直连） |
| `downloadSignedFile({localPath, url})` | `=> void` | tab 底部「下载 PDF」按钮 | App：原生 `saveToDownloads()`（Android `_downloads/` + 媒体扫描，iOS 系统「存储到文件」）；H5：`a[download]` / blob 另存 |
| `clearPdfCache()` | `=> void` | 清理临时渲染产物 | 清 `_doc/.esign_pdf/`；在 `onUnload` 或超 300s 调用 |

> **禁止**在本文件中做任何 URL 缓存（§7.3 安全要求 4）。`fetchSignedFileUrl()` 的返回值**只在内存中传递**。

### 3.4 新增签署弹窗组件

**为什么抽组件**：`my.vue` 已 ~1800 行；本次弹窗从 2 个状态（显示/隐藏）扩展为 **2 个步骤 + 7 种业务状态 + 3 项表单**，就地改造会显著增加维护成本。

`components/distributor/sign-agreement-popup.vue` 对外接口：

| 项 | 设计 |
|---|---|
| `props` | `visible: Boolean`、`signType: Number`（1 首次 / 2 重签）、`prefillName: String`、`account: String`（当前账号，手机号优先）、`signPath: String` |
| `events` | `@close`、`@signed`（签署完成，父页刷新状态）、`@go-protocol`（`{id, title}` 跳协议阅读页） |
| 内部步骤 | `step: 1`（协议阅读）/ `2`（签署信息）；`signType=2` 或存在状态时**直接从 step=2 进入** |
| 内部状态 | `signStatus` / `contentLoading` / `contentError` / `psnName` / `cardNo` / `agreeChecked` / `retryCount` / `pollTimer` |
| 复用 | `mp-html` 渲染正文（与既有页面一致）；`.promise-*` 样式原样迁移 |

---

## 4. 接口契约（前端消费视角）

| 接口 | 调用时机 | 前端必读字段 |
|---|---|---|
| `POST /api/distributor/sign/create`<br>`{psn_name, card_no, client_type}` | 弹窗②点「确认去签署」/「继续签署」/「重新发起」 | `status`(0/1/2)、`sign_url`、`short_url`、`sign_type`、`sign_flow_id` |
| `GET /api/distributor/sign/status?refresh=1` | 弹窗打开、`onShow` 回前台、轮询 | `sign_status`、`signed`、`resigned`、`sign_type`、`has_file`、`can_retry` |
| `GET /api/distributor/sign/file` | 切到「我的协议 → 分销协议」tab 时（已签署） | `file_url`、`expires_in`、`signed_time`、`agreement_version` |
| `GET /api/article/text?id=` | 弹窗①正文、协议阅读页 | `details.content`、`details.title` |
| `GET /api/distributor/status`（改造） | 页面 `onShow` | `true_name`（预填）、`sign_path`、`need_resign`、`resign_status`、`has_card_no` |

**字段 → UI 映射**：

| 字段 | UI 用途 |
|---|---|
| `true_name` | 弹窗②「姓名」输入框预填 |
| `has_card_no` | 仅用于展示「已留存身份证信息」提示，**不预填输入框** |
| `sign_path` | `pre_purchase`（0元未购，先签后购）→ 文案「签署后即可推广」；`post_purchase` → 「签署后进入培训」；`none` → 无提示 |
| `need_resign` | 分销中心进入时弹出**重签提醒弹窗** |
| `sign_type=2` | 弹窗标题 / 按钮 / 提示全部切重签文案 |

**「电话 / Email」框取值（前端本地拼装，不提交）**：

```
account = userInfo.mobile 存在且为可用值 ? maskMobile(mobile) : userInfo.email
  ├ 两者都有  → 展示手机号（D9 优先级）
  ├ 仅邮箱    → 展示邮箱
  └ 都无      → 展示 placeholder「请输入电话/邮箱」（理论不可达，仅防御）
```

- 输入框为**只读展示**（灰底 `#f7f7f7`、字色 `#999`），不可编辑；
- **该值不参与 `sign/create` 提交**（账号由后端按 D9 取值），仅作签署前告知。

**失败响应 → Toast 文案（原样透传 `msg`）**：

| msg | 前端处理 |
|---|---|
| `请填写真实姓名` / `请填写正确的身份证号` | 对应输入框下方红字 + Toast；**不清空输入** |
| `身份证号加密失败，请稍后重试` | Toast + 允许重试 |
| `尚未购买分销礼包` / `当前状态不可签署分销协议` | Toast；关闭弹窗并刷新分销状态 |
| `已签署分销协议` / `已重新签署分销协议` | 视为成功，直接切「已完成」态 |
| `签署流程创建失败，请稍后重试` | Toast + 保留输入，按钮恢复可点 |

---

## 5. 页面改造详述 · 页面 A：签署两步弹窗

**文件**：`pages/my/my.vue`（内联弹窗 → 改造为调用 `components/distributor/sign-agreement-popup.vue`）
**入口**：① 分销中心卡「签署承诺书」按钮（L109-117）；② 任务流第 1 步「合规承诺书」（`onTaskClick` step=0）
**契约**：§7.1 / §7.2 / §7.4

### 5.1 步骤①：协议阅读弹窗（**沿用原交互**）

首次进入、且**无任何签署记录**（`sign_status` 不存在 / 未创建）时才走本步骤。

```
┌─ 阅读并签署承诺书 ──────────────────── ✕ ┐   648rpx / 圆角 20rpx / 遮罩 rgba(0,0,0,.8)
│ ┌────────────────────────────────────┐ │
│ │  mp-html 富文本正文（scroll-view）  │ │   ← 来源 /api/article/text?id=5
│ │  ……                                │ │   ← 加载中=骨架；失败=「协议内容暂不可用」+「重新加载」
│ └────────────────────────────────────┘ │
├────────────────────────────────────────┤   ── 分隔线（#eeeeee）
│ ☐ 我已阅读并同意《二级分销合作协议》      │   ← 点击跳 protocol?id=7
│      《二级分销平台公示管理规则》         │   ← 点击跳 protocol?id=6
├────────────────────────────────────────┤
│            [      同意      ]            │   ← 88rpx / 圆角 44rpx
└────────────────────────────────────────┘
```

| 项 | 规则 |
|---|---|
| 展示条件 | `signType=1` **且** 该用户无签署记录（首次进入） |
| 「同意」可用条件 | **正文加载成功** 且 **已勾选** |
| 正文加载中 / 失败 | 「同意」**置灰**，Toast 提示；**正文未加载成功禁止进入步骤②**（§19.3） |
| 未勾选点「同意」 | Toast「请先勾选同意」 |
| 点「同意」 | 不调任何接口，仅 `step = 2`（**不关闭弹窗，原地切步骤**） |
| 两个协议链接 | 沿用既有 `goAgreement()` / `goRules()` 跳转（`protocol.vue`，不改动） |
| 关闭方式 | 右上角 ✕ / 点遮罩 → 关闭弹窗（**不写任何状态**） |

> ⚠️ **合规项**：v3.2 §14.3-7 要求「收集身份证号用于电子合同签署实名认证」的授权告知。本步骤沿用**单勾选**的原交互形态，建议将勾选文案扩为「我已阅读并同意《二级分销合作协议》《二级分销平台公示管理规则》《用户隐私政策》」（**不改交互形态，仅加文案与链接**）。若业务坚持完全原样，则授权告知落在步骤②的温馨提示中（见 §15 待确认第 1 条）。

### 5.2 步骤②：签署信息弹窗（**业务给定稿 · 所有状态态统一复用本版式**）

#### 5.2.1 首次填写态（未发起）

```
┌─ 阅读并签署承诺书 ──────────────────── ✕ ┐
│                                          │
│ 电子协议签署温馨提示：                     │   ← 30rpx / #333 / 加粗
│   为保障您分销员合规权益，您需要同公司签署   │   ← 28rpx / #666 / line-height 44rpx
│   二级分销合作协议后才能享受相应权益。       │      「为保障您分销员…」整段首行缩进 2 字
│                                          │
│ 以下是签署重要信息，请认真填写并按相应流程    │   ← 28rpx / #666
│ 完成签署。                                 │
│                                          │
│ 姓　　名：  [ 请输入姓名              ]    │   ← 标签 160rpx / 输入框灰底 #f7f7f7 / 高 88rpx
│ 身 份 证：  [ 请输入有效身份证号码     ]    │      / 圆角 12rpx / 居中或左对齐占位色 #bbb
│ 电话/Email：[ 138****8888            ]    │   ← 只读灰字（自动填充当前账号）
│                                          │
│         [      确认去签署      ]          │   ← 高 88rpx / 圆角 44rpx / 橙色渐变
└──────────────────────────────────────────┘
```

| 控件 | 规格 / 校验 |
|---|---|
| 弹窗容器 | 宽 `648rpx`、圆角 `20rpx`、`padding: 48rpx 40rpx 40rpx`、`max-height: 90vh` |
| 温馨提示 | 两段文案**逐字使用业务稿**（见下方文案清单） |
| 姓名 | `maxlength=20`；失焦校验 `/^[\u4e00-\u9fa5·a-zA-Z]{2,20}$/`，失败红字「请填写与身份证一致的姓名」；`true_name` 有值则预填 |
| 身份证 | `type="idcard"`、`maxlength=18`；失焦校验 `/^\d{17}[\dXx]$/`，失败红字「请填写正确的身份证号」；输入自动 `toUpperCase()`；**不回填历史值** |
| 电话/Email | **只读**；值取当前账号（手机号优先，脱敏展示 或 原值，见 §15-2） |
| 主按钮 | 高 `88rpx`、圆角 `44rpx`、橙渐变；文本「确认去签署」 |
| 主按钮可用条件 | 姓名非空合法 且 身份证非空合法 且 非「准备中」 |

**文案清单（逐字使用）**：

| 位置 | 文案 |
|---|---|
| 标题 | 阅读并签署承诺书（重签时 → **重新签署分销协议**） |
| 温馨提示 1 | 电子协议签署温馨提示： |
| 温馨提示 2 | 为保障您分销员合规权益，您需要同公司签署二级分销合作协议后才能享受相应权益。 |
| 温馨提示 3 | 以下是签署重要信息，请认真填写并按相应流程完成签署。 |
| 姓名占位 | 请输入姓名 |
| 身份证占位 | 请输入有效身份证号码 |
| 电话占位 | 请输入电话/邮箱 |
| 主按钮 | 确认去签署（重签时 → **确认重新签署**） |

**点击「确认去签署」**：

```
校验通过 → POST /sign/create {psn_name, card_no, client_type}
  ├ status=1 → 记 sign_opened_at（仅文案）→ openSignUrl(sign_url) → 暂停轮询
  ├ status=2 → 直接切「已完成」态
  └ status=0 → 按钮「准备中…」置灰 + 1s 退避重试（上限 8 次）
                 └ 8 次仍不就绪 → Toast「签署页准备中，请稍后重试」+ 按钮恢复
```

#### 5.2.2 各状态展示效果（**均复用 5.2.1 版式**）

所有状态共用同一弹窗骨架（标题 + 温馨提示 + 表单 + 按钮区），仅**顶部提示条 / 表单可见性 / 按钮**不同。
**例外**：`sign_status=2`（已完成）**不渲染弹窗**（见 5.2.2.1）。

| 状态 | 弹窗表现 | 主按钮 | 次按钮 |
|---|---|---|---|
| `0` 准备中 | 表单保持可见可改；按钮内转圈 | 置灰「准备中…」 | 「暂不签署」 |
| **`1` 未完成（返回后）** | 表单可见；顶部**中性提示条**「上次签署未完成，可继续完成」 | **「继续签署」** | 「暂不签署」 |
| `1` 未完成（首次进入步骤②） | 表单可见，无提示条 | 「确认去签署」 | 「暂不签署」 |
| **`2` 已完成** | 🚫 **不展示弹窗** —— 自动关闭 + 「我的」页分销中心卡按分销员状态刷新（见下方 5.2.2.1） | — | — |
| `3` 已过期 | 表单可见；顶部**警示提示条**「签署链接已过期，需重新发起」 | **「重新发起」** | 「暂不签署」 |
| `4` 已撤销 | 表单可见；顶部中性提示条「本次签署已撤销」 | 「重新发起」 | 「关闭」 |
| `5` 失败 | 表单可见；顶部警示提示条「签署未成功，请重新发起」 | 「重新发起」 | 「暂不签署」 |

**状态 `1`（返回后）线框**：

```
┌─ 阅读并签署承诺书 ──────────────────── ✕ ┐
│ ⓘ 上次签署未完成，可继续完成               │   ← 灰底 #f5f7fa / 圆角 12rpx / 字 #666
├──────────────────────────────────────────┤
│ 电子协议签署温馨提示：                     │
│   为保障您分销员合规权益，您需要同公司签署… │
│ 以下是签署重要信息，请认真填写并按相应流程… │
│ 姓　　名：  [ 张三                    ]    │   ← 预填 true_name
│ 身 份 证：  [ 请输入有效身份证号码     ]    │   ← 重签/继续均需重新输入
│ 电话/Email：[ 138****8888            ]    │
├──────────────────────────────────────────┤
│   [ 继续签署 ]        [ 暂不签署 ]        │   ← 主按钮橙渐变；次按钮白底描边
└──────────────────────────────────────────┘
```

#### 5.2.2.1 状态 `2`（已完成）：**取消成功态弹窗**

> **业务确认（v1.3）**：签署完成后**不再展示任何成功态弹窗**。用户从「我的」页**分销中心卡的状态变化**感知签署结果。

**处理流程**（替代原成功态弹窗）：

```
用户在 e签宝侧完成签署
  └ 返回 App（onShow / visibilitychange）
      └ GET /sign/status?refresh=1 → signed=true
          ├ ① 立即关闭签署弹窗（无成功态、无过渡动画）
          ├ ② 刷新「我的」页数据：user/info（zero_signed）+ /distributor/status
          │     → 分销中心卡自动由「签署承诺书按钮 / 任务流」分支
          │       切换到「已解锁」分支（佣金数据 / 后续任务步骤）
          └ ③ 静默完成，**不 Toast、不弹窗**（避免与卡片变化重复反馈）
```

**取消后受影响的入口**：

| 项 | 变更 |
|---|---|
| 弹窗内「查看已签协议」按钮 | **删除**。查看已签 PDF 的**唯一入口** = 「我的」→「我的协议」→「分销协议」tab（§6） |
| 弹窗② 标题 / 温馨提示 | 成功态骨架整体移除，`2` 状态不再渲染弹窗 |
| 「协议已签署完成」文案 | **不再使用**（已从 §9 文案清单移除） |
| D11 两类人群（`sign/create` 幂等返回「已签署承诺书」） | 按同一逻辑处理：**关闭弹窗 + 刷新状态**，不再切成功态 |

**状态 `3`（已过期）线框**：

```
┌─ 阅读并签署承诺书 ──────────────────── ✕ ┐
│ ⚠ 签署链接已过期，需重新发起               │   ← 底 #fff7f0 / 字 #ff5500 / 左橙边 6rpx
├──────────────────────────────────────────┤
│ 电子协议签署温馨提示：                     │
│   ……（同 5.2.1）                          │
│ 姓　　名：  [ 张三                    ]    │
│ 身 份 证：  [ 请输入有效身份证号码     ]    │
│ 电话/Email：[ 138****8888            ]    │
├──────────────────────────────────────────┤
│   [ 重新发起 ]        [ 暂不签署 ]        │
└──────────────────────────────────────────┘
```

#### 5.2.3 交互细则

| 行为 | 处理 |
|---|---|
| 弹窗②打开 | 并行 `GET /sign/status` + 读取 `true_name` / 账号；按状态重绘 |
| `status=1` 且本地有 `sign_opened_at` | 顶部提示条文案用「上次签署未完成，可继续完成」 |
| 点主按钮（未完成 / 过期 / 撤销 / 失败） | 统一走 `POST /sign/create`（**后端复用进行中流程**，前端不区分新建） |
| 回查发现**已完成**（`sign_status=2`） | **关闭弹窗**（不渲染成功态）+ 刷新 `user/info` / `/distributor/status` → 分销中心卡切换分支（§5.2.2.1）；无 Toast |
| 弹窗**关闭后**系统状态已变为已完成 | 「我的」页再次点签署入口时，入口本身已不存在（卡片已切分支）；若仍被触发，`sign/create` 幂等返回后同样**只关弹窗 + 刷新** |
| 点「暂不签署」 | 关闭弹窗，Toast「已保存，可稍后继续」（**不显示「已取消」**）；流程保留 |
| 返回 App（`onShow`） | `GET /sign/status?refresh=1` → 按状态重绘（详见 §10） |
| 轮询 | 用户停留页面时 10s 一次，**窗口 2 分钟**；超时仅停止轮询，**不判失败** |
| 关闭方式 | 右上角 ✕ / 点遮罩 / 「暂不签署」均**不销毁流程** |

### 5.3 重签变体（`sign_type=2`）

**重签不经过步骤①**，直接弹出步骤②（信息弹窗）。

| 元素 | 首次签署 | **重签** |
|---|---|---|
| 进入方式 | 弹窗①「同意」→ 弹窗② | **直接弹窗②**（分销中心重签提醒弹窗 → 「去重签」） |
| 标题 | 阅读并签署承诺书 | **重新签署分销协议** |
| 温馨提示 | 同 §5.2.1 | **追加**：「平台已更新分销协议，请重新签署以继续使用分销权益」 |
| 姓名 | 预填 `true_name` | 预填 `true_name` |
| 身份证号 | 输入 | **必须重新输入**（安全优先，不回填） |
| 主按钮 | 确认去签署 | **确认重新签署** |
| 完成后表现 | 🚫 关闭弹窗 + 刷新卡片（无成功态弹窗） | **同上**：关闭弹窗，`need_resign` 变 false 后不再提醒 |
| 页内提醒 | — | 重签提醒**不在弹窗内**，位于分销中心（§8.1）；**「我的」页不弹** |

> 重签**不出现**任何权益/等级变化相关文案（D3：只做签署动作）。

---

## 6. 页面改造详述 · 页面 B：我的协议页

**文件**：`pages/my/distributor/agreement.vue`
**契约**：§7.3 / §7.4
**改造范围**：**三个 tab 的结构、顺序、样式完全不变**；**不新增页面、不新增签署状态卡**。只把「分销协议」tab 的**内容渲染源**从富文本（id=7）改为「**已签 PDF 端内渲染 + 下载**」/「未签署提示」。

> **v1.3 修订**：已签 PDF **就在「分销协议」tab 内直接渲染**，不再跳转到独立页面（原 §6.3 的 `signed-agreement.vue` 方案已废弃），保证「我的协议」三个 tab 是一体的连续浏览体验。本页同时是查看已签 PDF 的**唯一入口**（签署弹窗成功后不再提供「查看已签协议」按钮）。

### 6.1 页面结构与代码骨架

```
┌ nav 「我的协议」                                ┐
├ tab：承诺书 | 分销协议 | 管理规则                 │   ← 三个 tab 不变，下划线 #ff5500
├──────────────────────────────────────────────┤
│                                              │
│  tab = 承诺书(5) / 管理规则(6)                  │
│   └ <scroll-view> + <mp-html>  ← **完全不动**    │
│                                              │
│  tab = 分销协议(7)          ★ 本次唯一改造对象     │
│   └ <view class="pdf-pane"> (flex:1，非 scroll-view)│
│      ├ 未签 → 「您还未签署分销协议」              │
│      └ 已签 → PDF 渲染区（占满剩余高度，自滚动）    │
│              + 底部操作条 [ 下载 PDF ]           │
│                                              │
└──────────────────────────────────────────────┘
```

**模板改造示意（`agreement.vue` template，其余部分不动）**：

```html
<!-- 承诺书 / 管理规则：保持原样 -->
<scroll-view v-if="currentTab !== 1" class="content-scroll" scroll-y>
  <view v-if="loading" class="loading-tip">加载中...</view>
  <mp-html v-else-if="content" class="content" :content="content" />
  <view v-else class="empty-tip">暂无内容</view>
</scroll-view>

<!-- 分销协议：★ PDF 端内渲染（新增分支） -->
<view v-else class="pdf-pane">
  <view v-if="pdfState === 'unsigned'" class="empty-tip">您还未签署分销协议</view>
  <view v-else-if="pdfState === 'loading'" class="loading-tip">协议加载中 {{pdfProgress}}%</view>
  <view v-else-if="pdfState === 'archiving'" class="empty-tip">协议文件生成中，请稍后重试</view>
  <view v-else-if="pdfState === 'error'" class="empty-tip">
    协议加载失败<text class="retry" @click="reloadPdf">重新加载</text>
  </view>

  <template v-else>
    <!-- #ifdef APP-PLUS -->
    <!-- 方案 A2：PDF 逐页渲染为图片，用图片流滚动（见 §6.3） -->
    <scroll-view class="pdf-scroll" scroll-y>
      <image v-for="p in pdfPages" :key="p" :src="p" mode="widthFix" @click="previewPage(p)" />
    </scroll-view>
    <!-- #endif -->
    <!-- #ifdef H5 -->
    <iframe class="pdf-iframe" :src="pdfIframeSrc" frameborder="0" />
    <!-- #endif -->

    <view class="pdf-bar">
      <view class="pdf-btn" @click="downloadPdf">下载 PDF</view>
    </view>
  </template>
</view>
```

**样式要点**（沿用现有类名与 `#ff5500` 体系）：

| 项 | 规则 |
|---|---|
| `.pdf-pane` | 与 `.content-scroll` 同级位置：`flex:1; background:#fff; padding-top:120rpx`；`display:flex; flex-direction:column; overflow:hidden` |
| `.pdf-scroll` / `.pdf-iframe` | `flex:1; width:100%`；`.pdf-scroll` **本身就是唯一的一层滚动容器**，内部**不得再嵌第二层 `scroll-view`**（App 会滑动冲突，见 §6.3） |
| `.pdf-bar` | 白底 + 上边框 `1rpx #f2f2f7`，`padding:12rpx 30rpx` + `env(safe-area-inset-bottom)`，**与 `protocol.vue` L102-108 底部操作条完全同规格** |
| `.pdf-btn` | 高 `88rpx`、圆角 `44rpx`、橙渐变 `linear-gradient(90deg,#ff8345,#ff5500)`、字色 `#fff` |
| tab 切换 | `v-if` 天然卸载 PDF 视图；回到其它 tab 时**释放**渲染资源（见 §6.6） |

### 6.2 「分销协议」tab 二态

`tabs` 第二项 `{ name:'分销协议', id:7 }` 的加载逻辑改为**状态分流**（不再 `getRequest(articleText, {id:7})`，**不再渲染富文本**）：

```
切到「分销协议」tab（currentTab === 1）
  │
  ├─ 未签署（sign_status ∈ {未创建,0,1,3,4,5}）
  │     → 内容区渲染空状态「您还未签署分销协议」
  │
  └─ 已签署（sign_status=2，或 need_resign=true 的存量已签）
        → ① fetchSignedFileUrl()  换取短期签名 URL（内存态）
        → ② App：prepareSignedFile() 下载到本地 → 解析成页
          H5 ：直接交给 iframe
        → ③ 在 tab 内容区（仍在该 tab 内）渲染 PDF
        → ④ 底部出现「下载 PDF」按钮
```

#### 6.2.1 已签署态（**tab 内直接渲染**）

```
┌ nav 「我的协议」                                ┐
├ tab：承诺书 | 分销协议 | 管理规则                 │
├──────────────────────────────────────────────┤
│ ╔══════════════════════════════════════════╗ │
│ ║                                          ║ │
│ ║   ┌──────────────────────────────────┐   ║ │
│ ║   │                                  │   ║ │
│ ║   │   ★ PDF 渲染区（占满剩余高度）      │   ║ │
│ ║   │      ● 可上下滚动 / 左右缩放        │   ║ │   ← App：PDF 页图片流（§6.3）
│ ║   │      ● 停留在本 tab 内，不跳页面     │   ║ │     H5：iframe（§6.4）
│ ║   │                                  │   ║ │
│ ║   │   二级分销合作协议                  │   ║ │
│ ║   │   甲方：……                        │   ║ │
│ ║   │   乙方：张三  身份证：3301**********│   ║ │
│ ║   │   ……                              │   ║ │
│ ║   └──────────────────────────────────┘   ║ │
│ ║                                          ║ │
│ ╚══════════════════════════════════════════╝ │
├ 底部操作条（仅本 tab 显示，白底 + 上边框）        │
│      [        下载 PDF        ]               │   ← 高 88rpx / 圆角 44rpx / 橙渐变
└──────────────────────────────────────────────┘
```

| 阶段 | tab 内容区表现 |
|---|---|
| 换取 URL + 下载中（App） | 「协议加载中 32%」+ 进度（复用 `cacheMedia` 的 `onProgress`）；**不得白屏** |
| 解析/渲染中 | 「协议渲染中…」 |
| 渲染成功 | PDF 区域铺满内容区滚动展示；底部「下载 PDF」**可点** |
| 渲染失败 | 内容区居中「协议加载失败 / 重新加载」；底部操作条**隐藏** |
| 归档未完成 | 内容区「协议文件生成中，请稍后重试」+「重试」；底部操作条隐藏 |
| H5 | 不下载到本地，`iframe` 直接渲染；底部「下载 PDF」同样可点 |

**关键**：全程**停留在 tab 内**，用户左右切 tab 即在「承诺书 / PDF / 管理规则」之间切换，体验不割裂。

#### 6.2.2 未签署态

```
┌ tab：承诺书 | 分销协议 | 管理规则          ┐
├──────────────────────────────────────────┤
│                                          │
│              📄                          │   ← 灰色文档图标 96rpx
│                                          │
│        您还未签署分销协议                  │   ← 30rpx / #999 / 居中
│                                          │
└──────────────────────────────────────────┘
```

- ✅ **已确认（业务）**：**仅文案，不含按钮**；签署入口仍为「我的」页分销中心卡 / 任务流。

### 6.3 App 端：tab 内渲染方案

#### 6.3.1 选型

工程当前**无** PDF 渲染能力（`uni_modules` 仅 `mp-html` / `mescroll-uni` / `colorful-uni-perm`，无 pdf.js）。要在 tab 内渲染，可选路径如下：

| 方案 | 实现 | 结论 |
|---|---|---|
| **A2. PDF → 页图片流（✅ 本期采用）** | 原生 module 提供 `renderPdfPages(pdfPath, {scale}) -> [imgPath...]`：Android `PdfRenderer`（API 21+，**零外部依赖**）/ iOS `PDFKit`（iOS 11+）逐页渲染成 PNG 落 `_doc/.esign_pdf/`；前端用 `<scroll-view>` + `<image mode="widthFix">` 纵向展示，点页图调 `uni.previewImage` 缩放 | ✅ **主选**。纯 Vue 组件渲染，**与「承诺书 / 管理规则」tab 结构完全一致**；不存在原生组件层级 / 同层渲染坑；缩放复用工程既有 `previewImage`；下载直接用已落盘的 PDF 原件 |
| **A1. 原生 PDF 组件（component 型）** | `<pdf-viewer :src="localPath" />` 直接放进 tab 内容区 | 🔜 **后续可选增强（本期不做）**。体验最接近原生阅读器（连续滚动 / 页码），但 uni-app **vue 页面的第三方原生组件默认非同层**，存在**盖住 tab 栏 / 底部下载按钮**与**`scroll-view` 内滑动冲突**的风险，需先验证同层渲染。**本期按 A2 实现**，待 A2 上线稳定后再评估 |
| **A3. plus 反射调系统 API** | `plus.android.importClass('android.graphics.pdf.PdfRenderer')` 等直接反射调用 | ⚠️ **不推荐**。无需打原生包，但代码脆弱、iOS 无对称实现、难维护；仅作应急技术储备 |
| **B. `uni.openDocument`** | `downloadFile` → 系统预览（`pages/im/chat.vue` L1748 / L1836 已有同源写法） | ⚠️ **兜底**。会离开 tab 打开独立原生预览页（破坏「不割裂」），仅在 A1/A2 均失败时作为「在系统预览中打开」的次级入口 |
| C. `web-view` 直连 PDF URL | — | ❌ Android WebView 默认不支持内嵌 PDF（触发下载 / 白屏）；工程 `pages/ai/ai.vue` L213-223 已有「旧内核白屏」踩坑 |
| D. pdf.js + canvas 自绘 | 内置 pdf.js，`renderjs` 渲染 | ❌ 与「不引入 PDF 渲染依赖（§1-8）」冲突，且需自做分页 / 缩放 / 内存管理 |

> **结论（已确认）**：**本期按 A2 实现**；A1 作为后续可选增强（两者都依赖同一套原生 Base 能力，可共存切换）。

#### 6.3.2 渲染流程

```
切到「分销协议」tab（currentTab === 1）
  └ fetchSignedFileUrl()               # 换取短期签名 URL，仅存内存
      └ prepareSignedFile()            # cacheMedia 下载到 _doc，带 onProgress
          └ isPdfValid(localPath)      # 校验完整性，防残缺导致黑屏
              └ renderPdfPages(localPath, { scale: 2 })
                  → [ _doc/.esign_pdf/p0.png, p1.png, ... ]
                      └ <scroll-view><image mode="widthFix" v-for /></scroll-view>
                          └ 点任意页 → uni.previewImage({ urls, current })
```

#### 6.3.3 关键约束

1. **必须先落本地再渲染** —— 签名 URL 仅 **300s**（§7.3），且解析需要真实文件；流程固定为上图顺序。
2. **禁止把原生组件再包一层 `scroll-view`**（A1 时尤其，Android 会滑动冲突）；A2 用 `scroll-view` 包 `<image>` 是安全的。
3. **临时文件治理**：`.esign_pdf/` 在页面 `onUnload` 或切走 tab 超过 300s 时清理，避免磁盘累积（策略同 `cacheMedia`）。
4. **内存上限**：页数建议封顶 **50 页**，超出则「渲染兜底」——提示并选择在系统预览中打开（方案 B）。
5. **权限**：渲染读 `_doc`（应用私有）**不需要**任何权限；只有**下载**到公共目录时 Android 才需要存储权限。
6. 页间隙：`<image>` 加 `display:block`；容器背景 `#ffffff` 无缝衔接，页分隔用 `1rpx #f2f2f2` 底线。

#### 6.3.4 原生接口（建议，供原生同学实现）

| 能力 | 建议签名 | 说明 |
|---|---|---|
| 渲染为页图 | `renderPdfPages(pdfPath, {width, scale}) -> Promise<string[]>` | 主选方案核心；返回 `_doc/.esign_pdf/pN.png` 路径数组 |
| 校验文件 | `isPdfValid(pdfPath) -> boolean` | 防下载残缺导致黑屏 |
| 下载落盘 | `saveToDownloads(pdfPath, fileName) -> Promise<{saved, path}>` | Android 写 `_downloads/` + 媒体扫描；iOS 弹系统「存储到文件」 |
| （A1 时）组件 | `<pdf-viewer :src="localPath" @loaded @error />` | **本期不实现**，仅登记为后续增强 |
| 清理 | `clearPdfCache(dir)` | 清理 `.esign_pdf/` |

### 6.4 H5 端：tab 内渲染方案

| 方案 | 实现 | 评价 |
|---|---|---|
| **H5-A（推荐）blob + objectURL** | `fetch(file_url)` → `blob` → `URL.createObjectURL(new Blob([blob], {type:'application/pdf'}))` → 赋给 `iframe.src` | ✅ **MIME 由前端控制**，不依赖 OSS 的 `Content-Disposition`，浏览器原生 PDF 阅读器必然内嵌渲染。**需 OSS 允许 H5 域名 CORS GET** |
| H5-B（备选）iframe 直连 | `<iframe :src="file_url" />` + 后端在签名 URL 追加 `response-content-disposition=inline; filename="二级分销合作协议.pdf"` 与 `response-content-type=application/pdf` | 无需 CORS、流式加载；但若 OSS 返回 `Content-Disposition: attachment` 会**直接下载**，返回 `X-Frame-Options` / CSP 会**拒绝嵌入** |
| 布局 | `iframe` 位于 tab 内容区，`flex:1; width:100%; height:100%; border:0`；**不用 `scroll-view` 包裹** | 保证「停留在本 tab 内」 |

> 无论 A/B，下载按钮统一走 `fetch → blob → a[download]`。

### 6.5 「下载」按钮行为矩阵

按钮位于**「分销协议」tab 的底部操作条**（§6.1），**仅本 tab 且渲染成功时出现**。

| 端 | 实现 | 落点 | 用户提示 |
|---|---|---|---|
| **Android** | 原生 `saveToDownloads(pdfPath, fileName)` → 复制 PDF 原件到 `_downloads/` + `MediaScannerConnection` 扫描 | 手机「下载」/「文件」目录 | Toast「已保存到手机下载目录，可在「文件」中查看」 |
| **iOS** | 沙箱无公共下载目录 → 系统分享面板 / `UIDocumentPickerViewController`（导出模式）→「存储到文件」 | 「文件」App 或用户选择的 app | 系统面板（原生自带） |
| **H5** | `fetch(file_url)` → blob → `<a :href :download="文件名">` 触发另存；失败降级 `window.open(file_url)` | 浏览器默认下载目录 | 浏览器自带下载提示 |
| 兜底（A1/A2 均失败） | 「在系统预览中打开」（`uni.openDocument`）→ 用预览界面自带的分享 / 存储 | 系统决定 | 原生面板 |

**命名规则**：`二级分销合作协议-{signed_time 格式化 YYYYMMDD}.pdf`（H5 由 `a[download]` 决定；App 由原生落盘参数决定）。

### 6.6 交互细则（tab 内渲染特有）

| 行为 | 处理 |
|---|---|
| 切到该 tab | 拉 `/distributor/status` 判态 → 已签则走 §6.3.2 渲染；未签显示「您还未签署分销协议」 |
| 切走再切回 | **复用**本次会话已渲染结果（图已落盘且未过期）→ **不重复下载**；超过 300s 则重新换取 URL |
| 切走 tab | 保留数据不销毁；A1（原生组件）必须 `v-if` 卸载，避免遮挡其它 tab |
| `onShow` | 重新拉 `/distributor/status`；若刚完成签署 → 自动重渲染为 PDF；保证 tab 判态与最新一致 |
| **深链接（预留）** | 本页为查看已签 PDF 的**唯一入口**（弹窗内已无「查看已签协议」按钮）。仍保留 `onLoad` 读 `options.tab` 的能力：`agreement?tab=1` 可直接定位到「分销协议」tab，供后续其它位置复用 |
| 页面滑动 | A2 由内容区 `scroll-view` 承担；H5 由 `iframe` 内部承担；**禁止双层滚动** |
| 点页图 / 双指 | `uni.previewImage({urls, current})` 全屏预览 + 缩放（工程既有能力） |
| 清理 | `onUnload` 清 `.esign_pdf/` 临时图；本地 PDF 原件**保留到下载完成或页面卸载后再清** |

### 6.7 异常与兜底

| 异常 | 处理 |
|---|---|
| `sign/file` 返回「暂无已签署的协议」 | tab 内显示「您还未签署分销协议」；隐藏底部操作条 |
| `sign/file` 返回「协议文件生成中，请稍后重试」 | tab 内「协议文件生成中，请稍后重试」+「重试」（**每 5s 自动重试，上限 3 次**后改手动）；隐藏底部操作条 |
| 签名 URL 领取失败 | 「协议加载失败 / 重新加载」；不复用上一次 URL |
| PDF 下载失败 / 超时（>30s） | 「加载超时，请检查网络后重试」+「重新加载」 |
| `isPdfValid` 校验失败（文件残缺） | 「协议加载失败 / 重新加载」 |
| `renderPdfPages` 失败 | 先自动重试 1 次；仍失败 → 「协议加载失败」+ **次级入口「在系统预览中打开」** |
| 页数 > 50 / 内存告警 | 显示前 50 页 + 底部提示「文档较长，可下载或在系统预览中查看完整版」 |
| ~~A1 同层渲染未通过验证~~ | **本期不适用**（已确定 A2）。A2 不可用时 → 回退方案 B「在系统预览中打开」 |
| 停留超 300s（App） | 已渲染的图片流不受影响（本地文件）；重新触发更新时才重新换取 URL |
| Android 存储权限被拒（下载） | Toast「请开启存储权限后重试」+ 引导 `plus.runtime.openSettings`（复用工程既有权限引导） |

### 6.8 其他

| 项 | 处理 |
|---|---|
| 承诺书 / 管理规则 tab | **完全不动**（`articleText` + `cache` + `mp-html`） |
| tab 数量 / 顺序 / 样式 | **完全不动** |
| `cache` 缓存 | 仅对 id=5/6 生效；id=7 走文件接口，**不入 cache**；PDF 临时图入 `.esign_pdf/` 单独管理 |
| `onShow` | 重新拉 `GET /distributor/status` 判定 `need_resign` / 签署态，保证从签署弹窗返回后 tab 判定正确 |
| 富文本版本标注 | 本期不加（§15 待确认第 3 条） |

---

## 7. 页面改造详述 · 页面 C：单篇协议阅读页（不改动）

**文件**：`pages/my/distributor/protocol.vue`

| 项 | 结论 |
|---|---|
| 改动 | **无**。保持现有「富文本 + 底部『我已阅读并同意』」形态 |
| 说明 | 该页仅由弹窗①的《二级分销合作协议》《二级分销平台公示管理规则》链接进入，是**签署前的阅读材料**；已签署用户的 PDF 查看走「我的协议」页，**不会进入本页** |
| 既有 `distributor_agreed_<id>` 缓存 | 保持现状，**不代表签署**，不参与任何门禁判断 |

---

## 8. 页面改造详述 · 页面 D：分销中心

**文件**：`pages/my/team/team.vue`
**改造范围**：**仅新增重签提醒弹窗**；「我的协议」入口（L63-67）**不调整**。

### 8.1 重签提醒弹窗（新增，**弹窗形态，非横幅**）

触发：**进入「分销中心」页**且 `need_resign === true` → **自动弹出**（可通过 ✕ / 「暂不」关闭，本次会话不再自动弹）。

> ✅ **已确认（业务）**：重签提醒**只在「分销中心」页弹**；**「我的」页（`my.vue`）不弹**任何重签提醒。

```
┌─ 温馨提示 ──────────────── ✕ ┐
│                               │
│           ⚠  （或 🔔 图标）    │   ← 90rpx
│                               │
│   分销协议已更新，请重新签署     │   ← 32rpx / #333 / 居中
│   以继续使用分销权益            │   ← 28rpx / #666 / 居中
│                               │
├───────────────────────────────┤
│      [    去重签    ]         │   ← 高 88rpx / 圆角 44rpx / 橙渐变
│      [    暂不      ]         │   ← 文字按钮 / #999
└───────────────────────────────┘
```

| 元素 | 规则 |
|---|---|
| 弹窗规格 | 宽 `560rpx`、圆角 `20rpx`、`padding: 48rpx 40rpx 40rpx`（沿用既有 `.remind-pop` 规范） |
| 遮罩 | 沿用页面既有 `uni-popup type="center"` 或 `.promise-mask` |
| 「去重签」 | 关闭提示 → 唤起**弹窗②（重签变体，§5.3）** |
| 「暂不」 | 关闭提示，不做任何跳转 |
| 闭环 | 重签完成后 `@signed` → 刷新 `distributorStatus` → `need_resign` 变 false → **不再弹** |

### 8.2 保持现状（不调整项）

| 项 | 结论 |
|---|---|
| 「我的协议」入口（`action-row` 第三个卡：图标 + 「我的协议」） | **不调整**：不加角标、不加状态副标题 |
| 快捷入口卡位布局（推广海报 / 圆康开班课 / 我的协议） | 保持现状（开班课按既有 `status>=2` 规则显隐，布局无需适配） |
| 顶部分销数据、推广列表、收益入口 | 全部不动 |

---

## 9. 状态 → UI 映射总表（唯一口径）

**唯一事实来源 = `/sign/status` 的 `sign_status`**；前端**不得**自行推断「用户没签完」这类业务状态（§24.2）。

| `sign_status` | 弹窗①（阅读） | 弹窗②（签署信息） | 我的协议 · 分销协议 tab | 说明 |
|---|---|---|---|---|
| 未创建 | ✅ 展示（首次进入） | 点「同意」后展示 ·「确认去签署」 | 「您还未签署分销协议」 | 完整两步 |
| `0` 创建中 | — | 「准备中…」置灰 + 转圈 | 「您还未签署分销协议」 | — |
| `1` 签署中 | — | **「继续签署」**/「暂不签署」+ 灰色提示条 | 「您还未签署分销协议」 | 直接进弹窗②，跳过步骤① |
| `2` 已完成 | — | 🚫 **不弹窗**：自动关闭 + 刷新分销中心卡（§5.2.2.1） | **tab 内直接渲染已签 PDF + 下载**（§6.2.1） | — |
| `3` 已过期 | — | 警示提示条 ·「重新发起」/「暂不签署」 | 「您还未签署分销协议」 | — |
| `4` 已撤销 | — | 中性提示条 ·「重新发起」/「关闭」 | 「您还未签署分销协议」 | — |
| `5` 失败 | — | 警示提示条 ·「重新发起」/「暂不签署」 | 「您还未签署分销协议」 | — |
| `need_resign` | — | 重签变体（标题/按钮/提示切换） | 存量已签 → 进入端内渲染页（旧 PDF） | 提醒位于分销中心弹窗 |

**关键文案清单（逐字使用）**：

| 场景 | 文案 |
|---|---|
| 弹窗② 温馨提示 | 电子协议签署温馨提示： / 为保障您分销员合规权益，您需要同公司签署二级分销合作协议后才能享受相应权益。 / 以下是签署重要信息，请认真填写并按相应流程完成签署。 |
| 返回 App 且未完成 | **上次签署未完成，可继续完成** |
| 返回 App 且已完成 | **（无文案）** —— 弹窗静默关闭，仅分销中心卡状态变化，不再有「协议已签署完成」提示 |
| 返回 App 且已过期 | **上次签署链接已过期，需重新发起** |
| 用户点「暂不签署」 | Toast：**已保存，可稍后继续** |
| 继续签署时链接未就绪 | **签署页准备中，请稍后重试** |
| 弹窗①正文加载失败 | **协议内容暂不可用，请联系客服** |
| 我的协议 · 未签署 | **您还未签署分销协议** |
| 分销协议 tab · 加载中 | **协议加载中 {n}%** / **协议渲染中…** |
| 分销协议 tab · 加载失败 | **协议加载失败** + **重新加载** / **在系统预览中打开** |
| 分销协议 tab · 加载超时 | **加载超时，请检查网络后重试** |
| 分销协议 tab · 下载成功 | **已保存到手机下载目录，可在「文件」中查看** |
| 分销协议 tab · 文档过长 | **文档较长，可下载或在系统预览中查看完整版** |
| 归档未完成 | **协议文件生成中，请稍后重试** |
| 分销中心重签提醒 | **分销协议已更新，请重新签署以继续使用分销权益** |

---

## 10. 签署中断与返回 App（前端专项）

> 完整规则见上游 §24。本章为**前端落地清单**。

### 10.1 三条原则

1. **不依赖「浏览器关闭」事件** —— App 无法监听系统浏览器关闭，只能靠回前台回查；
2. **不信任本地状态** —— 任何一次回到前台都**必须**回查服务端；
3. **回跳参数仅作触发器** —— 收到 `redirectUrl` 回跳后**立即回查**，**不用回跳参数判定结果**。

### 10.2 前端实现要点

| # | 实现点 | 位置 | 说明 |
|---|---|---|---|
| 1 | App `onShow` 回查 | `pages/my/my.vue`（弹窗组件 `visible` 且 `signStatus=1`） | `fetchSignStatus(1)`；同一 `onShow` 只发一次 |
| 2 | H5 `visibilitychange` + `pageshow` | 弹窗组件内（`#ifdef H5`） | 含 `event.persisted`（bfcache）返回场景 |
| 3 | `openURL` 前置本地标记 | 弹窗组件 | 写 `sign_opened_at`；**仅用于把按钮文案切成「继续签署」**，不参与判定 |
| 4 | 退后台暂停轮询 | 弹窗组件 | App `onHide` → `clearInterval`；`onShow` 回查后再恢复 |
| 5 | 轮询窗口 | 弹窗组件 | 10s / 次，**2 分钟后停**；停后按钮仍可点 |
| 6 | 回跳 Scheme 处理 | `App.vue` | 收到 `ykmall://esign/callback` → 触发回查（不做结果判定） |

### 10.3 前端时序（含两步弹窗）

```
[我的页] 点「签署承诺书」
 └ 弹窗①（阅读）：正文富文本 + 勾选 → 点「同意」（本地切步骤，不调接口）
      ▼
   弹窗②（签署信息）：填姓名/身份证，电话·Email 自动填充 → 点「确认去签署」
      ├ 记 sign_opened_at（仅文案）
      ├ POST /sign/create → sign_url
      ├ openSignUrl(sign_url)（App 退后台 / H5 当前页跳转）
      └ 暂停轮询
            ▼ 用户在 e签宝页面操作（可能完成 / 未完成即返回）
[App onShow / H5 visibilitychange]
 ├ GET /sign/status?refresh=1
 │   ├ signed=true            → 🚫 **关闭弹窗**（无成功态）+ 刷新 user/info、/distributor/status
 │   │                            → 分销中心卡切换分支（§5.2.2.1）
 │   ├ 服务端主动对账后完成    → 同上（感知延迟秒级）
 │   └ 仍 status=1            → 弹窗②顶部提示条「上次签署未完成」+「继续签署」
 └ 恢复 10s 轮询（2 分钟窗口）
```

> **重签路径**：分销中心重签提醒弹窗 →「去重签」→ 直接进入弹窗②（重签变体），后续时序完全一致。

---

## 11. 跨端打开与跳转

### 11.1 签署链接（外链）

| 端 | 打开方式 |
|---|---|
| App | `plus.runtime.openURL(url)`（**系统浏览器**） |
| H5 | `window.location.href = url`（当前页跳转） |

**`client_type` 与回跳地址**：

| 端 | `client_type` | `redirectUrl` | 前端需做 |
|---|---|---|---|
| App | `app` | `ykmall://esign/callback` | 确认 `manifest.json` `schemes=ykmall` **已在 e签宝控制台登记**（M0 报备） |
| H5 | `h5` | H5 分销中心页 URL | 无 |

> ⚠️ 两类回跳地址须**在 M0 一并报备**，否则生产期才发现 App 回跳失败（§20.2）。
> **签署页不使用 web-view**：人脸/活体校验在 web-view 中受限，必须走系统浏览器（§20.2）。

### 11.2 已签 PDF（tab 内渲染 + 下载）

**发起位置**：**「我的协议 → 分销协议」tab 自身**（不跳转任何页面），也是查看已签 PDF 的**唯一入口**（签署弹窗内已不提供该按钮，替换为「签署完成即关闭弹窗 + 刷新卡片」）。

| 端 | 获取 | 渲染 | 下载 |
|---|---|---|---|
| **App** | `fetchSignedFileUrl()` → `prepareSignedFile()`（`cacheMedia` 落 `_doc`，带进度） | `renderPdfPages()` → **页图片流**，由 `<scroll-view> + <image>` 在 **tab 内容区内**渲染（§6.3.1） | 原生 `saveToDownloads()`：Android → `_downloads/` + 媒体扫描；iOS → 系统「存储到文件」 |
| **H5** | `fetchSignedFileUrl()` | `fetch` → `blob` → `URL.createObjectURL({type:'application/pdf'})` → `iframe` 在 **tab 内容区内**渲染（备选：iframe 直连 + OSS `inline`） | `fetch` → `blob` → `<a download="二级分销合作协议-YYYYMMDD.pdf">` |
| 降级（原生能力不可用） | 同 App | 「在系统预览中打开」→ `uni.openDocument({filePath, fileType:'pdf'})`（**唯一会离开 tab 的路径**，仅作为失败兜底） | 用系统预览界面自带的「分享 / 存储」 |

**关键约束**：

1. **App 必须先下载到本地再渲染** —— 签名 URL 仅 300s，且解析需要真实文件；**不允许**把 URL 直接交给原生层。
2. **H5 渲染不依赖 OSS 的 `Content-Disposition`**（走 blob 时 MIME 自控）；若为 H5-B 方案，则**必须**由后端追加 `response-content-disposition=inline`（§15 待确认 1）。
3. **每次进入该 tab 都重新换取 URL**，不复用、不缓存（§7.3）；切走 300s 内切回可复用已渲染结果。
4. **禁止把原生组件再包一层 `scroll-view`**（App 滑动冲突 + 层级遮挡 tab 栏/底部按钮）。
5. 详细结构 / 选型 / 异常 / 交互细则见 **§6.1 ~ §6.7**。

---

## 12. 异常与降级

| 场景 | 前端处理 |
|---|---|
| 弹窗①正文加载失败 / `details` 为空 | 正文区「协议内容暂不可用，请联系客服」+「重新加载」；**「同意」置灰，禁止进入步骤②** |
| 创建接口失败（网络 / `code!=0`） | Toast 透传 `msg`；**保留姓名/身份证输入不清空**；按钮恢复可点 |
| `status=0` 重试 8 次仍未就绪 | Toast「签署页准备中，请稍后重试」；按钮恢复可点 |
| 用户中途放弃 / 跳浏览器未完成 | **不判失败**；按 §10 回查；提供「继续签署」（复用同一流程）与「暂不签署」 |
| 已签文件归档未完成 | 分销协议 tab 内容区显示「协议文件生成中，请稍后重试」+「重试」；底部下载条隐藏 |
| 签名 URL 过期 | **不缓存 URL**，每次进入该 tab / 每次点「重新加载」都重新换取 |
| PDF 下载失败（App） | tab 内容区「协议加载失败」+「重新加载」；可一键 **「在系统预览中打开」** |
| PDF 下载超时（>30s） | 取消下载，tab 内提示「加载超时，请检查网络后重试」 |
| 页图渲染 `renderPdfPages` 失败 | 自动重试 1 次；仍失败 → tab 内「协议加载失败」+ 次级入口「在系统预览中打开」 |
| 原生 PDF 能力不可用（未就绪 / 未打包） | tab 内降级为「在系统预览中打开」（`uni.openDocument`），功能不中断；埋点告警 `esign_pdf_fallback` |
| ~~原生组件遮挡 tab 栏 / 下载按钮（A1）~~ | **本期不适用**：已确定用 A2（页图片流），纯 Vue 渲染无层级问题 |
| H5 blob 渲染被 CORS 拦截 | 自动降级为 iframe 直连 `file_url`；仍失败 → 「协议加载失败，请在浏览器中查看」+ 新标签打开 |
| H5 大文件内存压力（blob） | 超过阈值（如 20MB）直接走 iframe 直连，避免对象 URL 占用 |
| Android 存储权限被拒（下载） | Toast「请开启存储权限后重试」+ 引导 `plus.runtime.openSettings`（复用工程既有权限引导） |
| e签宝不可用 | 无降级通道（D5）：Toast「服务繁忙，请稍后重试」；引导后台人工补偿 |
| `status=1` 持续无变化 | 停止轮询（2 分钟）；提示可稍后再来，**不下「失败」结论** |

---

## 13. 埋点与日志

| 事件 | 参数（**禁止携带身份证号 / 签名 URL / 手机号明文**） |
|---|---|
| `esign_step1_agree` | `sign_type`, `entry`(my/task) |
| `esign_step2_view` | `sign_type`, `entry`, `prefill_name`(0/1) |
| `esign_create_submit` | `sign_type`, `retry_count` |
| `esign_create_result` | `sign_type`, `status`(0/1), `code`, `cost_ms` |
| `esign_url_opened` | `sign_type` |
| `esign_return_query` | `sign_status`, `refresh_used`(0/1), `elapsed_ms` |
| `esign_signed` | `sign_type`, `sign_status` |
| `esign_file_url_fetch` | `scene`(tab/popup/reload), `result`(ok/fail), `fail_msg` |
| `esign_pdf_tab_enter` | `scene`(switch/deeplink/reload), `sign_status`, `need_resign`, `reuse`(0/1 是否复用已渲染结果) |
| `esign_pdf_render_result` | `platform`(app/h5), `renderer`(pages/native/openDocument/iframe/blob), `result`(ok/fail), `fail_type`(download/timeout/render/plugin/iframe/cors), `pages`, `download_ms` |
| `esign_pdf_preview` | `platform`, `result`(ok) | tab 内点页图触发 `uni.previewImage` |
| `esign_pdf_download` | `platform`(android/ios/h5), `result`(ok/fail/denied), `fail_msg` |
| `esign_pdf_fallback` | `from`(native→pages→openDocument / blob→iframe), `reason` |
| `esign_content_fail` | `fail_type`(network/empty/code) |
| `esign_resign_popup` | `action`(show/go/later) |

> 明确禁止：`card_no`、`psn_name`、`mobile`、`email`、`file_url`、`sign_url` 进入任何日志 / 埋点 / storage。

---

## 14. 前端验收自测用例

| # | 场景 | 预期 |
|---|---|---|
| 1 | 首次进入（未签） | 先出**弹窗①**（正文富文本）；未勾选时「同意」置灰/Toast；点「同意」**不调接口**，原地切**弹窗②** |
| 2 | 弹窗①正文未加载完 / 断网 | 「同意」置灰；断网 → 「协议内容暂不可用」+「重新加载」，**无法进入步骤②** |
| 3 | 弹窗②表单 | 姓名有 `true_name` 则预填；身份证不回填；电话/Email **自动填充且只读**（手机号优先） |
| 4 | 姓名 / 身份证格式非法 | 提交前校验拦截，红字 + Toast，**输入不清空** |
| 5 | 点「确认去签署」→ `status=0` | 按钮「准备中…」；1s 退避重试至就绪；8 次失败有兜底 Toast |
| 6 | 跳浏览器后直接返回（未操作） | 弹窗②显示「上次签署未完成」+「继续签署」；点继续 → **复用同一流程**（不新建） |
| 7 | 浏览器完成签署后返回 | `onShow` 回查 + `refresh=1` → **秒级关闭弹窗**（**无任何成功态弹窗、无 Toast**）→ 「我的」页分销中心卡自动切换展示分支 |
| 8 | 返回后在 App 内停留 | 恢复 10s 轮询；2 分钟后停止，**不产生持续请求** |
| 9 | 流程过期后返回 | 显示「签署链接已过期，需重新发起」+「重新发起」 |
| 10 | 点「暂不签署」 | Toast「已保存，可稍后继续」（非「已取消」）；流程保留；再进入仍可继续 |
| 11 | 已完成后再次触发弹窗 | **不出现成功态弹窗**：`sign/create` 幂等返回已完成 → **关闭弹窗 + 刷新卡片**；查看已签 PDF 走「我的协议 → 分销协议」tab |
| 12 | 重签流程 | 不出现弹窗①；弹窗②标题为「重新签署分销协议」，主按钮「确认重新签署」，身份证未回填 |
| 13 | 分销中心重签提醒 | `need_resign=true` 自动弹出提醒弹窗；点「去重签」→ 弹窗②重签变体；「暂不」关闭不再弹 |
| 14 | 重签完成闭环 | 完成后 `need_resign=false` → 提醒弹窗不再出现 |
| 15 | 我的协议 · 承诺书 / 管理规则 tab | 富文本正常渲染，**与改造前一致** |
| 16 | 我的协议 · 分销协议 tab（未签） | 内容区显示「您还未签署分销协议」，**不渲染富文本、无按钮** |
| 17 | 我的协议 · 分销协议 tab（已签） | 切 tab **停在本 tab 内**显示加载进度 → 直接渲染 PDF；**不跳转任何页面**；左右切 tab 即在与承诺书/管理规则间切换 |
| 17a | **App tab 内渲染** | tab 内容区显示「协议加载中 n%」→ 页图片流滚动展示 PDF；点页图 `uni.previewImage` 可缩放；底部「下载 PDF」可用 |
| 17b | **App tab 内下载** | Android：Toast「已保存到手机下载目录」且在「文件」中可见；iOS：弹出系统「存储到文件」 |
| 17c | **H5 tab 内渲染** | tab 内容区 `iframe` 渲染 PDF（blob 或直连）；底部「下载 PDF」可另存，文件名 `二级分销合作协议-YYYYMMDD.pdf` |
| 17d | 原生能力未就绪 / 报错 | tab 内降级为「在系统预览中打开」（`uni.openDocument`），功能不中断；**无白屏** |
| 17e | tab 内断网 / 下载失败 | tab 内容区显示「协议加载失败」+「重新加载」；不出现空白页 |
| 17f | **App A2 图片流不遮挡 tab 栏** | 页图片流滚动时不盖住顶部 tab 栏与底部「下载 PDF」条 |
| 17g | 切走再切回（300s 内） | **复用**已渲染结果，不重复下载；超 300s 才重新换取 URL |
| 18 | 已签 PDF 重复进入 | 每次超时后**重新换取**签名 URL 并重新加载；**URL 未进 storage / 埋点 / 日志** |
| 19 | 单篇协议阅读页 | **行为与改造前完全一致**（富文本 + 「我已阅读并同意」） |
| 20 | 提现 / 邀请入口 | **行为与改造前完全一致**（无任何新增拦截） |
| 21 | D11 两类人群 | `sign/create` 幂等返回「已签署承诺书」→ **关闭弹窗 + 刷新卡片**（不切成功态），**不出现重试循环** |
| 22 | 连续快速切换前台 | `refresh=1` 被节流（30s 内不重复请求） |
| 23 | `refresh=1` 时接口异常 | 回退本地状态展示，不报错、不阻塞 |
| 24 | H5 端 | `visibilitychange` / `pageshow` 回查生效；`location.href` 跳转正常 |
| 25 | 键盘弹起 | 弹窗②输入框不被键盘遮挡（App 真机验证） |
| 26 | 归档未完成时切到 tab | tab 内容区显示「协议文件生成中，请稍后重试」+「重试」；下载条隐藏 |
| 27 | Android 存储权限被拒（下载） | Toast 提示并引导开启权限；不崩溃 |
| 28 | 文档超 50 页 | 渲染前 50 页 + 「文档较长，可下载或在系统预览中查看完整版」；不 OOM |
| 29 | 切 tab 到承诺书 / 管理规则 | PDF 视图卸载干净，富文本正常显示，**无残留遮挡** |

---

## 15. 待确认与风险

| # | 事项 | 影响 | 默认处置 |
|---|---|---|---|
| 1 | **隐私授权的落位**（v3.2 §14.3-7 要求） | 合规 | 弹窗①勾选文案扩为「…《用户隐私政策》」（单勾选形态不变）；若坚持原样则在弹窗②温馨提示中补一句授权告知 |
| 2 | **电话 / Email 展示是否脱敏** | 隐私与合规 | 默认**只读展示原值**（用户本人可见）；如要求脱敏则展示 `138****8888` |
| 3 | **「我的协议」是否加协议版本 / 生效日期标注** | 双源漂移缓解（§19.4-3） | 本期**不加**；后续按需 |
| 4 | ✅ **已确认** · 未签署态是否需要「去签署」按钮 | 转化路径 | **不要按钮，仅文案**。tab 内只显示「您还未签署分销协议」（§6.2.2） |
| 5 | ✅ **已确认** · 重签提醒弹窗的触发时机 | 触达率 | **仅在「分销中心」页弹**（进入时自动弹一次，本会话一次）；**「我的」页不弹**（§8.1） |
| 6 | **`sign_opened_at` 是否需要** | 文案「上次签署未完成」 | 默认实现（纯本地弱信号，不影响判定） |
| 7 | **弹窗②键盘遮挡方案** | App 表单可用性 | 监听 `onKeyboardHeightChange` 上移弹窗；真机验证后固化 |
| 8 | **H5 内嵌渲染是否依赖 OSS 响应头** | H5 能否内嵌 | 默认走 **H5-A（blob + objectURL）**，需 OSS **CORS 允许 H5 域名 GET**；若走 H5-B（iframe 直连）则后端签名 URL **必须**带 `response-content-disposition=inline; filename=…` 与 `response-content-type=application/pdf`。**两项均需后端 + 运维确认（M0 前置，同 §15.2）** |
| 9 | **OSS 该前缀是否挂 CDN / 有 `X-Frame-Options`** | H5 iframe 是否被拦 | 需运维确认；若被拦则强制走 blob 方案（无 iframe 嵌入限制） |
| 10 | ✅ **已确认** · App 渲染方案选型 | tab 内渲染能否落地 | **本期按 A2（PDF→页图片流）实现**：纯 Vue 渲染、无层级坑、与其余 tab 结构一致（§6.3.1）。A1 同层原生组件**列为后续可选增强**，本期不做同层渲染验证。**仍需原生同学评人日 + `build.py` 同步改造**；A2 不可用时用 `uni.openDocument` 兜底 |
| 11 | **iOS「下载」落点** | 下载体验 | iOS 无公共下载目录，默认走系统「存储到文件」面板；若产品要求「一键保存」需评估沙箱持久化（`uni.saveFile`）方案 |
| 12 | **App 端是否需要存储权限引导** | 下载成功率 | Android 10 以下写 `_downloads` 需权限；渲染读 `_doc` **不需要权限**。复用工程既有权限引导组件 |
| 13 | **PDF 文件名规则** | 用户识别 | 默认 `二级分销合作协议-{签署日期 YYYYMMDD}.pdf` |
| 14 | **渲染分辨率 / 页图体积** | 清晰度与内存 | 建议按屏幕宽度 ×2 倍输出（`scale:2`）；需真机验证内存与首屏耗时；超 50 页走系统预览兜底 |
| 15 | **门禁拦截（提现 / 邀请）** | 合规一致性 | 本期**不做**（保持现状）；后端门禁与前端引导口径以上游 v3.2 §10.5 为准，如需前端补齐另立需求 |
| 16 | ✅ **已确认** · 签署完成是否保留成功态弹窗 | 结果反馈方式 | **取消成功态弹窗**：完成后自动关闭弹窗，由「我的」页分销中心卡按分销员状态改变展示（§5.2.2.1）。连带：弹窗内「查看已签协议」按钮删除，已签 PDF 唯一入口变为「我的协议 → 分销协议」tab |

> **本期不做但已登记后续项**：A1「同层原生 PDF 组件」（§6.3.1）——等 A2 上线稳定后评估是否作为体验增强切换。

---

## 16. 视觉规范速查

> 全部沿用**现有分销页面既有规范**，不引入新色值。

| 项 | 值 | 出处 |
|---|---|---|
| 主色 | `#ff5500` | `my.vue` / `protocol.vue` / `agreement.vue` |
| 主色渐变（主按钮） | `linear-gradient(90deg, #ff8345 0%, #ff5500 100%)` | `protocol.vue` L122、`my.vue` L1723 |
| 成功色 | `#62b140`（完成态）/ `#33cc82`（考试态） | `study.vue` / `exam.vue` |
| 主按钮 | 高 `88rpx`、圆角 `44rpx`、`color:#fff`、`font-weight:500` | `protocol.vue` L111-112 |
| 禁用按钮 | `background:#cccccc` | `protocol.vue` L119 |
| 输入框（弹窗②） | 灰底 `#f7f7f7`、高 `88rpx`、圆角 `12rpx`、占位色 `#bbb` | 本次新增（对齐业务稿） |
| 只读输入框 | 灰底 `#f7f7f7`、字色 `#999` | 本次新增 |
| 弹窗（阅读 / 信息） | 宽 `648rpx`、圆角 `20rpx`、`max-height:90vh` | `my.vue` L1609-1615 |
| 弹窗（重签提醒 / 空状态提示） | 宽 `560rpx`、圆角 `20rpx` | `my.vue` L1730-1733 |
| 遮罩 | `rgba(0,0,0,0.8)` | `my.vue` L1601 |
| 勾选框 | `32rpx`、边框 `2rpx #ff5500`、圆角 `6rpx` | `my.vue` L1670-1696 |
| 链接色 | `#008cff` | `my.vue` L1705 |
| 卡片 | 白底 + 圆角 `16rpx` + `box-shadow: 0 6rpx 18rpx 0 rgba(26,25,26,0.07)` | `my.vue` L1296-1297 |
| 富文本排版 | `28rpx / #454545 / line-height 44rpx` | `protocol.vue` L95-97 |
| 提示条（中性） | 底 `#f5f7fa`、字 `#666`、圆角 `12rpx` | 本次新增 |
| 提示条（警示 / 重签） | 底 `#fff7f0`、字 `#ff5500`、左橙边 `6rpx` | 本次新增 |

**「分销协议」tab PDF 区（§6.1 ~ §6.7）专用**：

| 项 | 值 |
|---|---|
| `.pdf-pane` | 与 `.content-scroll` 同级；`flex:1; background:#fff; padding-top:120rpx; overflow:hidden`（`120rpx` 用于避让固定 tab 栏，与现状一致） |
| PDF 区域 | `.pdf-scroll`（App）/`iframe`（H5）：`flex:1; width:100%; height:100%; border:0`；App 页图 `display:block`，页分隔线 `1rpx #f2f2f2` |
| 底部操作条 | 白底 + 上边框 `1rpx #f2f2f7`；`padding: 12rpx 30rpx` + 安全区（`env(safe-area-inset-bottom)`），**与 `protocol.vue` L102-108 完全一致** |
| 下载按钮 | 高 `88rpx`、圆角 `44rpx`、橙渐变；与页面其它主按钮同规格 |
| 加载 / 失败 / 空状态 | 复用现有 `.loading-tip` / `.empty-tip`（`padding:80rpx 0; text-align:center; #999; 28rpx`），**不引入新样式** |

---

**变更管理**：本文为**前端实施基线**，接口契约与状态口径以 `doc/分销协议e签宝接入方案-v3.2.md` 为准。若上游契约变更（尤其 §7 接口字段、§24 状态定义），本文第 4、9、10 章须同步更新。

**⚠️ 需回写上游 v3.2 的差异（v1.2 / v1.3 引入）**：

| # | 上游原文 | 本方案 | 说明 |
|---|---|---|---|
| 1 | §3「不做：App 内置 PDF 预览」 | **改为做**：在「分销协议」**tab 内**嵌渲染已签 PDF + 下载 | 业务确认反转 |
| 2 | §21.2「App：`plus.runtime.openURL` 系统浏览器；不做 App 内置预览；若后续要求再评估 `uni.downloadFile` + 原生预览」 | **即本次要求**，改为默认 tab 内渲染 | 同上 |
| 3 | §19.2「已签协议查看 —— 打开 e签宝生成的已签 PDF，走系统浏览器 / 新标签，不在页面内渲染」 | **改为 tab 内渲染**（App 页图片流 / 同层原生组件，H5 iframe） | 同上 |
| 4 | §18~§24 未涉及新增依赖 | **新增原生 PDF 渲染能力**（Android `PdfRenderer` / iOS `PDFKit`），需纳入 §25 排期与 `build.py` 打包清单 | 新增项 |
| 5 | §25 M10 前端工作量「2 ~ 2.5 人日」 | **需上调**：tab 内渲染逻辑 + 原生 PDF 渲染能力 + 两端下载（建议再 +2 ~ +3 人日，含原生日） | 待评估 |
