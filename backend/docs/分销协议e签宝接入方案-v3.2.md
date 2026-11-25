# 分销协议 e签宝接入方案（v3.2）

> **版本**：v3.2
> **日期**：2026-10-09
> **定位**：本文为**前后端协作审阅与开发**的接入方案。由 v2.4 定稿重构而来——内容完整保留，层级重新组织，按「总览 → 契约 → 后端 → 前端 → 交付」五段式分层，每章标注责任方。
> **v3.1 修订**：①新增 §24（签署中断与返回 App 的处理）；②**D15 反转**——协议正文保留富文本接口 `GET /api/article/text`，**不读 e签宝**；移除 `agreement/preview` 接口、PDF 渲染依赖与相关验收项，并登记双源同步风险（§19.4、§28-C8）。
> **v3.2 修订（业务确认）**：①**移除「账号为空」场景** —— 注册采用手机号/邮箱**二选一**，不存在"两者皆无"，故删除 §22.2「签署账号缺失时的补全引导」、`account_ready` 字段与账号设置页引导入口；后端仅保留**防御性拒绝分支**（§13.3）；②**重签范围明确** —— 仅针对"上线前已签署的存量用户"，标记口径新增**排除 e签宝新签署用户**的条件与 `ESIGN_CUTOVER_TIME` 兜底（§10.3），并补充上线复核要求（§26）与验收用例。
> **v3.2 实施修正（编码阶段发现，回填）**：③**闰日口径更正** —— 原文误写「`modify('+1 year')` 闰日 02-29 自动落到次年 02-28」，实测 PHP **会溢出为次年 `03-01`**，故已改为**显式钳制**；§12.4 补入真实实现与说明，新增风险 §27.2-19 与验收用例 §27.1-15。
> ④**请求签名口径更正** —— 原文误写「GET 的 `Content-MD5` = `base64(md5(""))`」，实测该写法**稳定返回 `401 INVALID_SIGNATURE`**；官方口径为 **GET/DELETE 时该行为空串**，且第 5 行（Date 位）留空。§12.2 补入完整 `StringToSign` 规范、签名变体自动探测与**出站 IP 白名单**说明，新增风险 §27.2-20/21。
> ⑤**企业授权主体 `orgId` 与 query 排序（联调新增）** —— 实测 `orgId` 是**业务参数**（GET→query / POST→body），**不是请求头**（5 种头写法全部无效）；且 **query 必须排序后参与签名**，否则 `401 INVALID_SIGNATURE`。原方案未提及 `orgId`，故新增 §12.2.1 与风险 §27.2-22/23。
> ⑥**模板详情解析修正（沙箱实测，含 1 处严重缺陷）** —— ①🔴 `participantType` 语义为 **`1`=机构、`2`=个人**，原方案/实现取反，会导致**签署人错位**；②`fileId` 真实路径为 `data.docs[0].fileId`；③控件真实路径为 `data.independentComponents` 与 `data.participants[].components`（旧实现均未覆盖，会造成「已配控件但自检永不通过」）。新增 §12.4.1、风险 §27.2-24/25，并补 `esign:ping --raw` 结构诊断。
> ⑦**模板ID 与 模板文件ID 区分（联调新增）** —— 误把 `docs[].fileId` 当模板 ID 会报 `1451026 流程模板不存在`（两者都是 32 位 hex）。新增 §12.4.2、风险 §27.2-26，并补 `esign:ping --list`（列出本企业全部模板及正确模板ID）。
> ⑫✅ **创建流程沙箱全链路打通（实测固化）** —— 逐个打通并固化了请求侧四条硬规则：① 🔴 **企业参与方经办人 `transactor` 必填**，合法配对二选一（`orgId`+`transactorPsnId` 或 `orgName`+`transactorPsnAccount`+`transactorName`，**不可混用**），`transactorPsnId` 经 `GET /v3/persons/identity-info` 换取并缓存 30 天（新增 `ESIGN_TRANSACTOR_ACCOUNT`）；② 🔴 **日期控件值须匹配模板预设格式**（`yyyy年MM月dd日`），改为**从模板 `componentSpecialAttribute.dateFormat` 动态读取并转换**，不硬编码；③ **`componentId`/`componentKey` 二选一**（统一用 `componentKey`）；④ `signerType`（0=个人/1=机构）与 `participantType` **语义相反**。新增 §13.8.1–13.8.3、风险 §27.2-31/32/33；自检 M1–M4 已锁定（含日期格式转换的行为断言）。**沙箱实测已成功创建流程并取到签署链接。**
> ⑪🔴 **机构参与方 `orgId` 必须嵌套（建流程被拒修复）** —— `orgId` 平铺在 participant 上会让该参与方 `psnParticipant`/`orgParticipant` **皆为空**，e签宝报「参数错误: 同一个参与方，个人和机构不能同时为空或同时传值」，且**不指明哪个 participantId**。正确写法：`{participantId, orgParticipant:{orgId}}`。新增 **§13.8 创建流程请求体结构**（含个人/机构对照表、两层防护：本地 `assertParticipantsWellFormed()` 指名校验 + `esign:sign-demo --dry-run` 离线预览）、风险 §27.2-30；自检 L1–L4 已锁定（L4 为脱敏行为断言，初版漏脱 `componentValue`，实测抓到）。
> ⑩**模型/数组边界（线上 TypeError 修复）** —— `find()` 返回**模型对象**，直接传给 `array $x` 参数会抛 `TypeError: Argument #1 ($user) must be of type array, ...Users given`（线上实测 uid=394，`resolveSignerAccount()` / `persistIdentity()` 两处）。已在该边界显式 `->toArray()`，并抽出 **§13.7 模型/数组边界约定**（含"反向也要注意：需 `->save()` 时不可提前转数组"）；风险 §27.2-29；自检 K1/K2 锁定（K2 经正/反向双向验证）。
> ⑪**后台「电子签记录」列表环境过滤修正** —— 实测 `total=0`（库中实有 9 条沙箱记录），两处原因：① 默认环境**硬编码 `env=prod`**，而实例 `ESIGN_ENV=sandbox` 只可能产生沙箱数据 → 列表恒空；② 前端「环境」列经 `filter` 提交，与默认条件**重复 AND** → 在界面上选「沙箱」也恒为 0。已收敛为 `EsignSignFlowService::resolveEnv()`（URL 参数 > 搜索表单 > 实例环境，只产生一个条件，支持 `env=all`），并新增只读诊断命令 `php webman esign:flow-diag`。新增 §17.1、工具表条目、风险 §27.2-42/43，自检 T 节 20 条行为断言。
> ⑩**沙箱「放行全部用户」开关（`ESIGN_SANDBOX_ALLOW_ALL`）** —— 支持**用任意真实账号在测试实例上走完整流程**（不校验 uid，签署结果真实写入业务表）。实现为**显式开关**（默认 `false`），仅对 `env=sandbox` 生效；`assertEnvSafe()` 要求「白名单 或 全量放行」二选一（避免"没配就等于全放"）；写入时 `Log::warning` 留痕；`esign:ping` / `esign:preflight` 头部显著标注当前策略。§11.1/§11.2 更新，风险 §27.2-40/41，自检 S1–S4 已锁定（含 prod 下开关无效的行为断言）。
> ⑨**部署自检（发布保障）** —— 代码未传全时，线上报错会指向"注解/DI 配置"（典型：缺 Service 文件 → `InvalidAttribute: ...does not look like a valid class`）。新增 `php webman esign:preflight`：新增文件完整性（含"为空/被截断"）、既有文件**版本哨兵**、类可加载性 + `classmap-authoritative` 诊断、**全仓 `#[Inject]` 类型审计**（本地实测审计 101 个属性）。新增 §12.2.3、风险 §27.2-28。
> ⑧🔴 **`queryComponents` 默认 `false`（联调终局坑）** —— 模板详情接口不显式传 `queryComponents=true` 时，`independentComponents` / `participants[].components` **恒为 `null`**，导致「模板已配好 4 个填充控件、自检却一直报缺失」的假失败（会把人引向反复改模板）。修正后沙箱实测 `[3/3] 模板自检通过`，`componentKey` = `trueName / cardNo / startDate / endDate`，且控件名绑定正确。新增 §12.4.1（含控件分布与 `componentType` 表）、风险 §27.2-27，并将详情缓存键升版为 `v2`。
> **相关文档**：`分销协议e签宝接入-决策方案.md`（精简决策基线）｜`分销协议e签宝接入方案评审意见.md`（R-01~R-13 评审）
> **需求**：将分销中心「合规承诺书」由「前端勾选即生效」升级为 e签宝电子签署，具备法律效力。

---

## 阅读导航

| 角色 | 建议路径 | 关注重点 |
|---|---|---|
| **后端工程师** | 第一部分 → 第二部分 → **第三部分** → §24.8 / §25 / §27 / §28 | 接口契约、数据模型、状态机、e签宝对接、文件安全、主动对账 |
| **前端工程师** | 第一部分 → 第二部分（§7、§10）→ **第四部分**（重点 §20、**§24**）→ §27 | 接口契约、弹窗交互、协议正文展示、**返回 App 的中断处理** |
| **测试 / 验收** | 第一部分 → §10 → **§24.9** → §27 → §26 | 状态机规则、中断场景用例、验收用例、上线前置检查 |
| **产品 / 运营** | §1 → §2 → §3 → §5 → **§24.6** → §28 / §29 | 目标与边界、决策基线、端到端流程、**中断文案**、风险与待确认 |

> **共同契约优先**：第二部分（§6~§10）是前后端**共同遵守**的边界，任何一方改动须双方确认。

---

## 总目录

```
第一部分 · 方案总览（全员必读）
  1. 背景与目标
  2. 决策基线 D1~D15
  3. 范围与边界
  4. 术语与角色
  5. 端到端流程与关键节点

第二部分 · 接口与数据契约（前后端共同遵守）
  6. 接口总清单
  7. 客户端接口契约
     7.1 创建 / 获取签署链接    7.2 查询签署状态
     7.3 获取已签协议文件       7.4 协议正文获取
     7.5 分销状态查询（改造）
  8. e签宝回调契约
     8.1 安全机制  8.2 处理动作与幂等  8.3 响应约定
  9. 数据模型
     9.1 esign_sign_flow   9.2 esign_notify_log
     9.3 既有表变更         9.4 影响面
  10. 状态机与业务规则
      10.1 首次签署   10.2 双路径并存   10.3 存量重签
      10.4 分流优先级  10.5 协议有效性门禁

第三部分 · 后端实现
  11. 配置与环境隔离
  12. e签宝对接（签名 / 验签 / 模板参数）
  13. 签署链路实现（含 markSigned 落地）
  14. 身份信息与合规
  15. 文件归档与安全访问
  16. 定时任务与可用性保障
  17. 管理后台接口

第四部分 · 前端实现
  18. 改动清单与页面职责
  19. 协议正文展示（富文本）
  20. 签署交互流程（弹窗 / 跳转 / 轮询）
  21. 已签协议查看
  22. 重签引导与门禁提示
  23. 异常处理与降级
  24. 签署中断与返回 App 的处理   ← 新增
      24.1 问题场景   24.2 状态定义   24.3 状态回传机制
      24.4 状态同步   24.5 可执行操作  24.6 界面反馈与文案
      24.7 完整时序   24.8 后端配合    24.9 验收用例

第五部分 · 交付与验收
  25. 里程碑与工作量
  26. 上线前置检查
  27. 验收用例
  28. 风险与冲突点
  29. 待确认事项

附录
  A. 评审与需求处置对照（R / I / 需求）
  B. 官方文档索引
```

---
---

# 第一部分 · 方案总览

## 1. 背景与目标

**责任方：全员**

### 1.1 现状

分销中心入口在 `pages/my/my.vue`，第一步「合规承诺书」为富文本预览 + 勾选，勾选后调用签署接口即视为签署成功——**签署判定权在前端，不具法律效力**。

后端为 **webman** 框架（非 ThinkPHP）。现状签署入口：

```432:497:app/api/service/distributor/DistributorService.php
    public function signCommitment(int $uid): CHttpResponse
    // 状态校验 → 0 元分销员分支（仅置 zero_signed=1，status 保持 1）
    // → 写 document_read_log(type=4) → 非 0 元置 STATUS_WAIT_TRAINING
    // → reconcileAndRegister(白名单自动注册收口)
```

### 1.2 目标

1. 签署《二级分销合作协议》具备**法律效力**（已签 PDF + 数字证书）
2. 签署判定权由「前端点击」改为「**e签宝回调为准**」
3. 签署结果用于**协议有效性门禁**，收口邀请资格 / 开班课等特权动作
4. 用户可在签署前阅读协议正文（**富文本接口**），签署后可查看**已签 PDF**
5. 支持**存量用户重签**，且重签不扰动既有状态与权益

### 1.3 差距清单

| 项 | 现状 | 目标 |
|---|---|---|
| 签署主体 | 无 | 用户个人实名签署 + 平台企业自动落章 |
| 实名认证 | 无 | e签宝实名认证（姓名 + 身份证号由前端弹窗收集） |
| 签署判定权 | 前端点击即成功 | e签宝回调为准 |
| 签署留痕 | 仅 `document_read_log` 一条 | 流程 ID、已签 PDF、回调原文全链路留痕 |
| 法律效力 | 不成立 | 具备（正式生产环境） |
| 存量用户 | 无重签概念 | 支持重签，单独标记，只做签署动作 |
| 协议正文来源 | `articleText` **富文本** | **保持富文本**（`GET /api/article/text`，不读 e签宝）；e签宝模板仅作为**签署件**载体 |
| 有效性校验 | 各入口零散判断，后端无收口 | **统一门禁** + D11 豁免（D14） |

---

## 2. 决策基线（D1~D15）

**责任方：全员 ｜ 开发期不得自行变更，如需调整须更新本文**

| # | 事项 | 结论 |
|---|---|---|
| D1 | 签署主体 | 企业主体已定；用户侧为**纯个人签署方**，平台企业自动落章 |
| D2 | 客户端范围 | **仅 App + H5**，不含微信小程序 |
| D3 | 存量用户 | **需要重签**；单独标记；**只做签署动作** |
| D4 | 环境 | **支持沙箱测试**，沙箱与生产数据必须隔离 |
| D5 | 降级 | **不接受降级**：不做「回退勾选签署」，e签宝为唯一签署通道 |
| D6 | 法务 | 协议文本**已过法务** |
| D7 | 服务商 | **只选 e签宝** |
| D8 | 模板参数 | 模板填充 `trueName` / `cardNo` / `startDate` / `endDate`；**有效期按签署日起算一年**；前端采集**姓名 + 身份证号**，落库 `users.true_name` / `users.card_no` |
| D9 | 签署账号 | `psnAccount = users.mobile`；为空或**非中国大陆号码**时取 `users.email`。**注册采用手机号 / 邮箱二选一，故"两者皆无"不存在**；后端仅保留防御性拒绝分支（§13.3） |
| D10 | 通知方式 | 手机号账号走**短信**、邮箱账号走**邮件**；取值按 e签宝官方文档 |
| D11 | 无协议分销员 | 白名单跳过签署 / 后台手动设置的两类人群**均无需签署** |
| D12 | 协议到期 | 由 **e签宝自动续签**，我方**不自建到期判断** |
| D13 | 签署时机 | 「先签后购」与「先购后签」**两条路径并存**，均须完整走通 |
| D14 | 协议有效性门禁 | 引入**统一门禁** + **D11 豁免机制**；**邀请资格**后端硬拦截；**不含提现**（提现属用户资金权益，仅前端引导）。🔴 **2026-10 修订**：**开班课已改用独立口径** `hasSignedAgreement()`（含存量 `sign_time`），与邀请资格**刻意分开**，详见 §10.5 |
| D15 | 协议正文 | 协议正文**保留富文本接口 `GET /api/article/text`，不读 e签宝**；e签宝模板仅作为**签署件**载体（填充 `trueName`/`cardNo`/`startDate`/`endDate`）。⚠️ 由此**恢复"双源"**（富文本 vs 模板），需人工保持同步，缓解措施见 §19.4 |

---

## 3. 范围与边界

**责任方：全员**

**做**：电子签署全链路、协议正文富文本展示、已签文件安全查看、存量重签、协议有效性门禁、管理后台。

**不做**：小程序适配｜降级签署通道｜协议到期管理与续签｜D11 两类人群补签｜多服务商适配｜奖金结算门禁（仅告警）｜App 内置 PDF 预览。

**不得改动**（既有防线，任何改动会引发回归）：

| 保护 | 位置 | 说明 |
|---|---|---|
| 白名单跳步与自动注册 | `applyUnlockWhitelistSkips` / `reconcileAndRegister` | 逻辑不变 |
| 0 元身份归属 | `ShopBusiness::settleZeroIdentityOnGiftPaid` | 逻辑不变 |
| 0 元防绕过礼包 | `isZeroUnupgraded` / `isZeroDistributor` / `doRegister` 兜底 | 必须保留 |
| 奖金结算算法 | `CheckBonus` 结算逻辑 | 仅允许抽出落位方法 |

---

## 4. 术语与角色

**责任方：全员**

| 术语 | 含义 |
|---|---|
| `signFlowId` | e签宝签署流程 ID（唯一键） |
| `psnAccount` | e签宝签署人**账号标识**（手机号或邮箱） |
| `psnName` / `psnIDCardNum` | 签署人姓名 / 身份证号（参与方身份，用于实名匹配） |
| `componentKey` | 模板填充控件的键（`trueName`/`cardNo`/`startDate`/`endDate`） |
| **首次签署** | `biz_type=1`，签署后推进入驻状态机 |
| **重签** | `biz_type=2`，纯留痕，**不推进任何状态** |
| **0 元未升级态** | `is_zero_distributor=1 且 level_v=0`（已绑邀请人未购礼包） |
| **D11 两类人群** | 白名单跳过签署者、后台手动设置的分销员——**无需签署** |
| **豁免** | `user_distributor.agreement_exempt=1`，门禁直接放行 |
| 落位 | 0 元用户购礼包后由 `settleZeroDistributorAfterFall` 推进状态并兑现级别 |

| 角色 | 说明 |
|---|---|
| 签署人 | 用户本人（个人签署方） |
| 平台企业 | 已实名企业主体，自动落章 |
| 运营 | 维护 e签宝模板、刷新缓存、处理重签名单 |

---

## 5. 端到端流程与关键节点

**责任方：全员（前后端接口对接的共识基准）**

### 5.1 主流程

```
[前端] 弹窗：协议正文(富文本) + 姓名 + 身份证号 + 隐私授权 → 点「同意并签署」
   │  POST /api/distributor/sign/create { psn_name, card_no, client_type }
   ▼
[后端] ① 校验状态与账号 → ② 加锁 → ③ 复用进行中流程或新建
      ④ 填 4 项模板控件（含有效期）→ ⑤ 尝试取签署链接
      ├ 就绪   → { sign_url, status:1 }
      └ 未就绪 → { status:0 }   前端 1s 退避重试（后端不阻塞）
   ▼
[前端] 打开签署链接（App=系统浏览器 / H5=当前页）
   ▼
[e签宝] 实名认证(首次) → 手写签名 → 平台企业自动落章 → 流程结束
   ▼
[后端] POST /api/esign/notify（免鉴权，IP 白名单 + 验签）
      ① 验签 → ② 幂等落库 → ③ 状态流转 markSigned → ④ 投递异步归档
   ▼
[前端] 轮询 /sign/status → 完成 → 刷新分销状态
```

### 5.2 关键节点

| # | 节点 | 触发方 | 处理方 | 成功判据 |
|---|---|---|---|---|
| 1 | 创建签署流程 | 前端 | 后端 → e签宝 | 返回 `signFlowId` |
| 2 | 链接就绪 | 前端重试 | 后端 → e签宝 | 返回 `sign_url` |
| 3 | 用户完成签署 | 用户 | e签宝 | e签宝侧流程结束 |
| 4 | 回调通知 | e签宝 | 后端 | 验签通过 + 幂等写入 |
| 5 | 状态落地 | — | 后端 | `markSigned` 幂等完成 |
| 6 | 文件归档 | — | 后端队列 | `file_object` 已回写 |
| 7 | 前端确认 | 前端轮询 | 后端 | `signed=true` / `resigned=true` |

### 5.3 两条签署路径（D13）

| 维度 | **先购后签**（普通用户） | **先签后购**（0 元分销员） |
|---|---|---|
| 记录创建 | 礼包支付成功后创建 `status=1` | 绑定邀请人时预创建 `status=1` |
| 签署时机 | 购礼包**之后** | 购礼包**之前** |
| 签署结果 | `status = 2` | **`zero_signed=1`，`status` 保持 1** |
| `status 1→2` 驱动方 | **签署链路** | **购礼包 + 落位逻辑** |
| 收敛点 | — | 两条路径均收敛到 `status=2`，后续培训/考试/注册完全一致 |

> 详细规则见 §10。

---
---

# 第二部分 · 接口与数据契约

## 6. 接口总清单

**责任方：前后端共同确认**

### 6.1 客户端 API

| 接口 | 方法 | 鉴权 | 说明 | 章节 |
|---|---|---|---|---|
| `/api/distributor/sign/create` | POST | 是 | 创建 / 获取签署链接（首次 + 重签共用） | §7.1 |
| `/api/distributor/sign/status` | GET | 是 | 查询签署状态 | §7.2 |
| `/api/distributor/sign/file` | GET | 是 | 获取已签协议（短期签名 URL） | §7.3 |
| `/api/distributor/status` | GET | 是 | 分销入驻状态（**改造**：新增字段） | §7.5 |
| `/api/distributor/sign/revoke` | POST | 是 | **撤销进行中的签署流程**（可选能力，待产品确认是否启用） | §24.5 |
| `/api/esign/notify` | POST | 否（验签） | e签宝回调 | §8 |
| `/api/distributor/sign` | POST | 是 | **旧接口**：过渡期返回引导错误，不做写入 | §13.6 |
| **`/api/article/text`** | **ANY** | **否** | **协议正文来源（保留既有接口，不读 e签宝）**；`id`=5 承诺书 / 7 分销协议 / 6 管理规则 | **§7.4、§19** |

### 6.2 管理后台 API

| 接口 | 方法 | 说明 | 章节 |
|---|---|---|---|
| `/admin/esign/flow` | ANY | 签署记录列表（默认脱敏 + 过滤 `env=prod`） | §17 |
| `/admin/esign/flow/detail` | GET | 签署详情（含回调流水） | §17 |
| `/admin/esign/flow/reissue` | POST | 重新发起 | §17 |
| `/admin/esign/flow/reconcile` | POST | 主动对账 | §17 |
| `/admin/esign/flow/file` | GET | 查看已签文件（**独立权限 + 强制审计**） | §17 |
| `/admin/esign/template/refresh` | POST | 刷新模板缓存（改模板后必点） | §11.3 |
| `/admin/esign/resign` | ANY | 重签进度列表 | §17 |
| `/admin/esign/resign/mark` / `cancel` | POST | 批量标记 / 取消重签 | §17 |
| `/admin/esign/exempt` | ANY | 协议豁免名单（D14） | §17 |
| `/admin/esign/exempt/set` | POST | 设置 / 取消豁免（写审计 + 清门禁缓存） | §17 |

---

## 7. 客户端接口契约

**责任方：后端提供，前端消费 ｜ 变更需双方确认**

### 7.1 创建 / 获取签署链接

`POST /api/distributor/sign/create`（鉴权：是）

**请求**：

| 字段 | 类型 | 必填 | 说明 |
|---|---|---|---|
| `psn_name` | string | 是 | 真实姓名，2~20 位，中文 / `·` / 字母 |
| `card_no` | string | 是 | 身份证号，**18 位**（末位可 `X`）；后端校验后**加密落库** |
| `client_type` | string | 是 | `app` / `h5`；用于**按端生成回跳地址**；非法值按 `h5` |

**响应**：

```json
{ "code": 0,
  "data": { "sign_flow_id": "c4d1e2f3", "sign_url": "https://...", "short_url": "https://...",
            "status": 1, "sign_type": 1 },
  "msg": "获取成功" }
```

| 字段 | 说明 |
|---|---|
| `status` | `0`=创建中（**前端退避重试**）｜`1`=签署中｜`2`=已完成 |
| `sign_type` | `1`=首次签署｜`2`=存量重签（前端据此切换文案） |

**就绪重试约定**：流程刚创建时链接可能未就绪 → 接口立即返回 `status=0`，前端按 **1s 退避重试本接口**（上限 8 次）。**后端不做同步 sleep**，避免阻塞 worker。

**失败响应**：

| msg | 场景 |
|---|---|
| `请填写真实姓名` | `psn_name` 空 / 格式非法 |
| `请填写正确的身份证号` | `card_no` 空 / 长度非 18 / 格式非法 |
| `身份证号加密失败，请稍后重试` | 密钥缺失或加密异常（**不得降级明文**） |
| `请先绑定手机号或邮箱后再签署` | **防御性分支（理论不可达）**：注册已二选一，正常用户不会命中；仅当数据异常（如境外号码且无邮箱）时兜底 |
| `尚未购买分销礼包` | 无 `user_distributor` 记录 |
| `当前状态不可签署分销协议` | 无任何可签署场景（如 `status=0` 脏数据） |
| `已签署分销协议` / `已重新签署分销协议` | 幂等返回 |
| `签署流程创建失败，请稍后重试` | e签宝异常 |

### 7.2 查询签署状态

`GET /api/distributor/sign/status`（鉴权：是）

**入参**：

| 字段 | 类型 | 必填 | 说明 |
|---|---|---|---|
| `refresh` | int | 否 | 传 `1` 时：若本地 `status IN (0,1)` 且距上次对账 > 30 秒，服务端**主动调 e签宝 `detail` 核对后再返回**。用于「用户从浏览器切回 App」时缩短感知延迟（详见 §24.8）。**服务端须节流**，避免频繁触发 |

```json
{ "code": 0,
  "data": { "sign_status": 1, "signed": false, "resigned": false, "sign_type": 1,
            "sign_time": 0, "has_file": false, "can_retry": true },
  "msg": "查询成功" }
```

| 字段 | 说明 |
|---|---|
| `sign_status` | `0`未创建 `1`签署中 `2`已完成 `3`已过期 `4`已撤销 `5`失败 |
| `signed` / `resigned` | 首次签署完成态 / 重签完成态 |
| `sign_type` | 应执行的签署类型：`1`首次｜`2`重签｜`0`无需签署 |
| `has_file` | 已签文件是否已归档。**本接口不下发任何文件地址**，取文件请调 §7.3 |
| `can_retry` | 失败 / 过期时 `true` |

### 7.3 获取已签协议文件

`GET /api/distributor/sign/file`（鉴权：是）

**入参**：`sign_flow_id`（可选，不传则返回本人最新一条已完成记录）、`biz_type`（可选，`1`/`2`）

**响应**：

```json
{ "code": 0,
  "data": { "sign_flow_id": "c4d1e2f3", "biz_type": 1, "signed_time": 1759257600,
            "agreement_version": "v1", "file_url": "https://oss-.../xxx.pdf?Expires=...&Signature=...",
            "expires_in": 300 },
  "msg": "获取成功" }
```

**安全要求（强制）**：

1. **归属校验**：只允许查询本人记录；越权时**返回与「不存在」完全相同的提示**，防枚举；
2. `file_url` 为**短期签名 URL**（TTL 300s），**非公开地址**；
3. **不返回 `file_object`**（objectKey 不下发）；
4. 前端**不得缓存该 URL**（URL 即凭证）。

**失败响应**：`暂无已签署的协议`（无记录）／`协议文件生成中，请稍后重试`（归档未完成）

### 7.4 协议正文获取（复用既有接口）

**协议正文不新增接口，直接复用 `GET /api/article/text`**（既有，**免鉴权**）。

| 项 | 内容 |
|---|---|
| 接口 | `GET /api/article/text?id={id}` |
| 实现 | `ArticleController::text()` → `ArticleService::getText($id)` |
| 入参 | `id`：**5** = 入驻承诺书、**7** = 分销协议、**6** = 管理规则（须存在于后台 `disclaimer` 配置，否则返回「文本类型传参有误」） |
| 响应 | `{ code:0, data:{ details:{...}, annex:{...} }, msg:"成功" }`；`details` 为正文详情，`annex` 为附件按 `file_type` 分组 |
| 前端渲染 | 富文本（`scroll-view`），详见 §19 |

> **定位说明**：协议正文（阅读材料）走**富文本**；**e签宝模板仅作为签署件载体**（填充 `trueName`/`cardNo`/`startDate`/`endDate`）。二者是**两个来源**，同步要求见 §19.4。

**要求**：

1. 本接口**不做门禁校验**（未签署用户也需能阅读协议）；
2. 正文未成功加载时**禁止签署**（§19.3）；
3. 前端可缓存正文，但**签署前须校验版本一致**（§19.4）。

### 7.5 分销状态查询（改造）

`GET /api/distributor/status`（鉴权：是）——**在原响应基础上新增字段**：

| 新增字段 | 类型 | 说明 |
|---|---|---|
| `true_name` | string | 已留存姓名（用于弹窗预填） |
| `has_card_no` | bool | 是否已留存身份证号（**不返回号码本身**） |
| `sign_path` | string | `pre_purchase` / `post_purchase` / `none`（D13，前端切换引导文案） |
| `need_resign` / `resign_status` | bool / int | 重签引导 |

> **隐私约束**：手机号、邮箱、身份证号**一律不回传原值**。

---

## 8. e签宝回调契约

**责任方：后端（前端无需感知）**

### 8.1 安全机制

| 机制 | 内容 |
|---|---|
| **IP 白名单** | 生产 `118.31.35.8`；沙箱 `47.96.79.204`（与自动配置的 `env` 绑定） |
| **签名验签** | HMAC-SHA256；请求头 `X-Tsign-Open-SIGNATURE` / `-TIMESTAMP` / `-ALGORITHM`；签名数据 = **时间戳字节 + query（按 key 字典序拼 value）+ body 原始字节流**，密钥为 `appSecret` |

**实现硬约束**：

1. **body 必须用 `$request->rawBody()`**，**不得 `json_decode` 后重新序列化**；
2. 使用**恒定时间比较**（`hash_equals`）；
3. 时间戳新鲜度窗口（如 ±5 分钟）防重放；
4. ⚠️ 上述 header 名出自 e签宝「悟空版」文档，**V3 版须以《签署回调通知接收说明》复核**；若 V3 不提供签名头，则降级为「IP 白名单 + 收到通知后主动查询 `detail` 核对」，**不采信通知内容本身**.

### 8.2 处理动作与幂等

| 项 | 约定 |
|---|---|
| 处理动作 | `SIGNER_SIGN_COMPLETED`（签署方完成）、`SIGN_FLOW_FINISHED`（流程结束）——**事件名以 V3 文档为准** |
| **幂等键** | `esign_notify_log` 唯一键 **`sign_flow_id + action + signer_ref`** |
| **不使用 `eventId`** | 官方回调 Body **无该字段**；`signer_ref` 由 `order` / `accountId` 组合生成 |
| 重复回调 | 唯一键冲突即视为已处理，**直接返回 200** |
| `env` 校验 | 沙箱回调**不得修改生产数据** |

### 8.3 响应与要求

| 项 | 约定 |
|---|---|
| 响应 | HTTP 200 + `{"code":0}`；验签失败返回 **403 且不写业务表** |
| 部署要求 | 公网 HTTPS、不被 WAF 拦截、**提前 1~3 个工作日**报备 |
| 路由 | `app/api/route/esign.php`，**只挂 `ActionHook`，不挂 `ApiTokenCheck`** |
| 处理耗时 | **只做验签 + 幂等 + 状态流转**；下载与转存走队列（§15.1） |

---

## 9. 数据模型

**责任方：后端**

### 9.1 新增表 `esign_sign_flow`

```sql
CREATE TABLE `esign_sign_flow` (
  `id`                  int unsigned NOT NULL AUTO_INCREMENT,
  `uid`                 int unsigned NOT NULL COMMENT '用户ID',
  `biz_type`            tinyint NOT NULL DEFAULT 1 COMMENT '1=首次签署 2=重签',
  `env`                 varchar(16) NOT NULL DEFAULT 'prod' COMMENT 'sandbox/prod',
  `sign_flow_id`        varchar(64) NOT NULL COMMENT 'e签宝签署流程ID',
  `template_id`         varchar(64) NOT NULL DEFAULT '' COMMENT '模板ID（留档）',
  `template_version`    varchar(32) NOT NULL DEFAULT '' COMMENT '协议版本（追溯）',
  `signer_account`      varchar(64) NOT NULL DEFAULT '' COMMENT '签署账号（手机号或邮箱）',
  `signer_account_type` tinyint NOT NULL DEFAULT 0 COMMENT '0未知 1=手机号 2=邮箱',
  `signer_name`         varchar(64) NOT NULL DEFAULT '' COMMENT '签署人姓名（核验回写）',
  `status`              tinyint NOT NULL DEFAULT 0 COMMENT '0创建中1签署中2已完成3已过期4已撤销5失败',
  `short_url`           varchar(255) NOT NULL DEFAULT '' COMMENT '短链接（不持久化长链）',
  `file_object`         varchar(255) NOT NULL DEFAULT '' COMMENT '已签文件 objectKey（私有读）',
  `last_check_time`     int unsigned NOT NULL DEFAULT 0 COMMENT '对账最近查询时间',
  `create_time` / `update_time` / `finish_time` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_sign_flow_id` (`sign_flow_id`),
  KEY `idx_uid_biz_env` (`uid`,`biz_type`,`env`),
  KEY `idx_status_env_check` (`status`,`env`,`last_check_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='e签宝签署流程记录';
```

> 设计要点：① **不持久化 `sign_url`**（含敏感 token）；② `file_object` 存 objectKey **不存 URL**；③ `env` 保证沙箱/生产隔离。

### 9.2 新增表 `esign_notify_log`

```sql
CREATE TABLE `esign_notify_log` (
  `id`           bigint unsigned NOT NULL AUTO_INCREMENT,
  `sign_flow_id` varchar(64) NOT NULL,
  `action`       varchar(64) NOT NULL,
  `signer_ref`   varchar(64) NOT NULL DEFAULT '' COMMENT 'order/accountId 组合，区分签署方',
  `env`          varchar(16) NOT NULL DEFAULT 'prod',
  `verify_ok`    tinyint NOT NULL DEFAULT 0,
  `raw`          text NULL COMMENT '回调原文',
  `create_time`  int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_dedup` (`sign_flow_id`,`action`,`signer_ref`),
  KEY `idx_create_time` (`create_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='e签宝回调流水（幂等+留痕）';
```

### 9.3 既有表变更

```sql
-- ① 存量重签标记（D3）
ALTER TABLE `user_distributor`
  ADD COLUMN `resign_status` tinyint NOT NULL DEFAULT 0 COMMENT '0=不涉及 1=待重签 2=已重签',
  ADD COLUMN `resign_time` int unsigned NOT NULL DEFAULT 0 COMMENT '重签完成时间',
  ADD KEY `idx_resign_status` (`resign_status`);

-- ② 协议豁免标记（D14）：D11 两类人群无签署记录，须豁免门禁
ALTER TABLE `user_distributor`
  ADD COLUMN `agreement_exempt` tinyint NOT NULL DEFAULT 0 COMMENT '0=否 1=是（D11 两类人群）',
  ADD KEY `idx_agreement_exempt` (`agreement_exempt`);

-- ③ 签署流程ID留痕（首次；重签不覆盖）
ALTER TABLE `document_read_log`
  ADD COLUMN `ext` varchar(64) NOT NULL DEFAULT '' COMMENT 'e签宝首次签署流程ID（重签不覆盖）';

-- ④ 身份证号密文扩容（D8）：原 varchar(20) 仅够明文 18 位
ALTER TABLE `users`
  MODIFY COLUMN `card_no` varchar(255) CHARACTER SET utf8 COLLATE utf8_unicode_ci NULL
      COMMENT '身份证号码（AES-256-GCM 密文 v1:{base64}；禁止明文）';
```

**豁免回填（一次性，须在门禁上线前执行；脚本支持 `--dry-run`）**：

```sql
-- (a) 白名单跳过签署者
UPDATE `user_distributor` ud SET ud.agreement_exempt = 1
WHERE ud.del_time IS NULL AND ud.agreement_exempt = 0
  AND EXISTS (SELECT 1 FROM `distributor_unlock_whitelist` w
              WHERE w.uid = ud.uid AND (w.skip_steps & 1) = 1);

-- (b) 后台手动设置分销员（已注册但从未产生 type=4 留痕）
UPDATE `user_distributor` ud SET ud.agreement_exempt = 1
WHERE ud.del_time IS NULL AND ud.agreement_exempt = 0 AND ud.status = 5
  AND NOT EXISTS (SELECT 1 FROM `document_read_log` d
                  WHERE d.uid = ud.uid AND d.document_type = 4);
```

> 两类人群共同特征：**不存在 `document_read_log(type=4)` 记录**（与重签排除口径同源）。

### 9.4 影响面（已核查代码）

**`users.true_name`**

| 使用位置 | 实际字段 | 影响 |
|---|---|---|
| `WithdrawService` / `BankController` | `user_bank.true_name`（独立表） | ❌ 不受影响 |
| `AgentService` | `users.true_name` 作展示名兜底 | ⚠️ 团队列表由昵称变真实姓名（正向） |

**`users.card_no`（新增写入）**

| 位置 | 影响 |
|---|---|
| `CourseAdminService` | 已显式裁剪 `card_no` 等敏感列——**必须保持**，不得放宽为 `SELECT *` |
| 其它 `users` 查询 | ⚠️ **实施前做全仓扫描**，命中 `SELECT *` 即改为 `field()` 显式列字段 |

---

## 10. 状态机与业务规则

**责任方：后端实现，前端按返回字段驱动 UI**

### 10.1 首次签署（`biz_type=1`）

| `user_distributor.status` | 现状触发点 | 改造后触发点 |
|---|---|---|
| `1` 已购礼包待签署 | 礼包支付成功自动创建 | 不变 |
| **`2` 已签署待培训** | ⚠️ 前端点击 | ✅ e签宝回调 → `markSigned(bizType=1)` |
| `3`/`4`/`5` 培训 / 考试 / 注册 | 自动推进 | 不变 |
| **0 元未升级态** | 签署仅置 `zero_signed=1`，`status` 保持 1 | ✅ **必须保留该分支** |

### 10.2 双路径并存（D13）

| 维度 | 先购后签 | 先签后购（0 元） |
|---|---|---|
| 识别依据 | `is_zero_distributor=0` | `is_zero_distributor=1 且 level_v=0` |
| 签署结果 | `status=2` | `zero_signed=1`，`status` **保持 1** |
| `1→2` 驱动方 | 签署链路 | 购礼包 + 落位逻辑（`settleZeroDistributorAfterFall`） |
| 未签即购礼包 | — | `settleZeroIdentityOnGiftPaid` **清零** 0 元身份 → 回归先购后签 |

**三条硬约束**：

1. 路径 B 的签署结果**只能写 `zero_signed`，严禁推进 `status`**（否则绕过购礼包）；
2. `isZeroSign` 判定沿用 `is_zero_distributor === 1 && level_v === 0`；
3. **落位兜底保护**：正式分支若遇 `zero_signed=1 且 status=待签署`，**禁止直接推进 status**，须触发落位补偿（见 §13.4 约束 4）。

### 10.3 存量重签（`biz_type=2`）

| 项 | 设计 |
|---|---|
| 标记字段 | `resign_status`：`0`不涉及 `1`待重签 `2`已重签 |
| 触发入口 | `/api/distributor/status` 返回 `need_resign`；`/sign/create` 自动分流 `sign_type=2` |
| **状态影响** | **无**：不推进 `status`、不改权益、不发奖、不调 `reconcileAndRegister` |
| 留痕 | 新增 `esign_sign_flow(biz_type=2)`；`document_read_log` **仅刷新 `update_time`，不覆盖首次 `ext`** |
| 幂等 | `resign_status=2` 直接返回成功 |

**重签对象范围（业务确认）**：重签**仅针对"上线前已签署协议"的存量用户** —— 即"有真实签署记录、但签署发生在 e签宝流程上线之前"的人。**上线后通过 e签宝完成签署的用户不纳入重签**。

**标记口径（三重排除）**：

```sql
SELECT ud.uid FROM user_distributor ud
WHERE ud.del_time IS NULL
  -- ① 存量已签署（须有真实签署动作）
  AND (ud.status >= 2 OR ud.zero_signed = 1)
  AND ud.resign_status = 0 AND ud.sign_time > 0
  AND EXISTS (SELECT 1 FROM document_read_log d
              WHERE d.uid = ud.uid AND d.document_type = 4)
  -- ② 排除 D11 两类人群（无需签署）——由上面的 EXISTS 天然满足
  -- ③ 排除"已通过 e签宝签署"的新用户（防上线后重复标记）
  AND NOT EXISTS (SELECT 1 FROM esign_sign_flow f
                  WHERE f.uid = ud.uid
                    AND f.env = 'prod' AND f.status = 2);
```

| # | 排除项 | 判据 | 目的 |
|---|---|---|---|
| ① | 从未签署者 | 无 `document_read_log(type=4)` | 只处理"确有签署记录"的人 |
| ② | D11 两类人群 | 同 ①（天然排除） | 白名单跳过签署 / 后台设置者**无需签署** |
| ③ | **已走 e签宝的新签署用户** | 存在 `env='prod' AND status=2` 的 `esign_sign_flow` | **防"上线后跑脚本"把新签用户误标为重签** |

> ⚠️ **排除项 ③ 是上线期的关键保障**：标记脚本可能在上线后**多次运行**（补跑、修正口径），而同期新用户会陆续通过 e签宝完成签署。若不加此条件，新签用户会被误标为「待重签」，造成无谓的二次签署与用户投诉。

**上线时点（cutover）双重保险**：建议同时配置 `ESIGN_CUTOVER_TIME`（e签宝签署上线生效时间戳），标记脚本仅处理 `ud.sign_time < ESIGN_CUTOVER_TIME` 的用户。

| 判据 | 类型 | 冲突时 |
|---|---|---|
| ③ 不存在 e签宝完成记录 | **实际签署方式**（权威） | ✅ **以此为准** |
| `sign_time < ESIGN_CUTOVER_TIME` | 时间兜底（辅助） | 从属于 ③ |

> **D11 说明**：`EXISTS(...)` 已天然排除 D11 两类人群。**必须在代码注释中写明这是有意为之**（引用 D11），避免后人误判为漏标而放宽条件。

### 10.4 分流优先级（**关键**）

`/sign/create` 按以下**固定优先级**决定 `sign_type`，**不得依赖 `status` 推断是否重签**：

| 优先级 | 条件 | `sign_type` | 说明 |
|---|---|---|---|
| 1 | `resign_status == 2` | — | 已完成重签 → 幂等返回 |
| **2** | **`resign_status == 1`** | **`2`** | **重签。无论 `status` 为何值**（含 0 元的 `status=1`）均走此分支 |
| 3 | `status == 1` 且 `zero_signed == 0` | `1` | 首次签署（普通用户） |
| 4 | `status == 1` 且 `zero_signed == 1` | — | 0 元已签未标记重签 → 幂等返回 |
| 5 | `status >= 2` 且 `resign_status == 0` | — | 已签署无需重签（**含 D11 两类人群**）→ 幂等返回 |

> **原缺陷提示**：判据曾为「`resign_status==1` **且** `status>=2`」，导致 0 元用户（`status` 恒为 1）永远落不到重签分支 → **每次点重签都提示成功但状态不变**的死循环。修正后只看 `resign_status`。

### 10.5 协议有效性门禁（D14）

**单一入口** `AgreementGateService::hasValidAgreement(int $uid): bool`：

```
判定顺序（短路）：
  ① agreement_exempt == 1                        → 有效（D11 豁免，必须前置）
  ② resign_status == 1                           → 无效（待重签）
  ③ 存在 env=当前环境(EsignClient::env()) 且 status=2 的签署记录 → 有效
  ④ 其它（含「无 user_distributor 记录」）        → 无效
```

**⚠️ 不含到期判断**（D12：e签宝自动续签）。

**接入点**：

| # | 入口 | 代码位置 | 方式 |
|---|---|---|---|
| 1 | **邀请资格**（他人绑定我为邀请人） | `UserDistributor::isEligibleInviter()` / `POST /api/user/bind` | **硬拦截**（本门禁） |
| 2 | ~~开班课学习~~ | ~~`CourseClassService` / `CourseService`~~ | 🔴 **已改判**，见下方 2026-10 修订 |
| 3 | 提现申请 | `WithdrawController::add` | ⚠️ **不拦后端**（D14），仅前端引导 |
| 4 | 奖金结算 | `CheckBonus` | ⚠️ **仅告警** |

> 🔴 **2026-10 修订：开班课准入已搬离本门禁，两层口径刻意分开**
>
> | 用途 | 判定方法 | 覆盖存量协议 | 理由 |
> |---|---|---|---|
> | 邀请资格 | `AgreementGateService::hasValidAgreement()`（本门禁） | ❌ 只认 e签宝 + 豁免 | 对外**拉人**，安全边界须严格：待重签者不得邀请 |
> | 开班课学习 | `UserDistributor::hasSignedAgreement()` | ✅ 含 `sign_time > 0` 存量承诺书 | 开班课是**已付费权益**：买了礼包又签了承诺书的存量用户必须能学 |
>
> **原因**：e签宝是本轮新增能力，`esign_sign_flow` 在生产上**没有历史数据**。开班课若继续复用本门禁（只认 ③），
> 所有「买了礼包 + 签了承诺书（`user_distributor.sign_time > 0`）」的存量用户升级后会**全部失去开班课** ——
> 与 §27.2-42/43 同属「只认新凭证、不给旧数据留通道」的故障。
>
> `hasSignedAgreement()` 判定顺序：**豁免 → 待重签(拦截) → `sign_time>0` → e签宝完成 → 未签**。
> ⚠️ **待重签必须先于存量标记**，否则待重签用户会靠旧记录被放行。
> 判定逻辑已抽为纯函数 `decideSignedAgreement()`，由自检 **W 节 18 条真值表**锁定
> （含"待重签优先于 sign_time / e签宝"两条顺序红线）；并断言 `isEligible()` 不得改回
> `hasValidAgreement()`、`isEligibleInviter()` 不得改用新口径 —— **防止两者被再次合并**。

**性能与容错**：结果缓存 Redis（Key `esign:agree:{uid}`，TTL 300s），**签署完成 / 重签完成 / 豁免变更 / 身份恢复时 `del`（写后失效）**；**fail-closed**：缓存异常按「无效」处理并告警，**不得降级为放行**。

---
---

# 第三部分 · 后端实现

## 11. 配置与环境隔离

**责任方：后端**

### 11.1 配置文件

需新增 `config/esign.php`（e签宝参数）与 `config/crypto.php`（身份证加密密钥）。

| 配置 | 说明 |
|---|---|
| `env` | `sandbox` / `prod`，**唯一环境开关**，参与落库与回调校验 |
| `host` / `app_id` / `app_secret` / `org_id` / `template_id` | **按环境分组**，避免切换时漏改单项导致 host 与凭据错配 |
| `template_version` | 协议版本号，写入 `esign_sign_flow.template_version` |
| `notify_url` / `redirect_url` / `timeout` | 回调与回跳 |
| `notify_ip_whitelist` | 按 `env` 自动取生产/沙箱 IP |
| `sandbox_test_uids` | 沙箱测试账号 uid 白名单（与 `sandbox_allow_all` **二选一**，均为空则拒绝启动） |
| `sandbox_allow_all` | 🔴 **沙箱放行全部用户**（默认 `false`）。`true` 时不校验 uid，任何用户可发起签署且**真实写入业务表**；仅限**数据库不与生产共用**的测试实例。仅对 `env=sandbox` 生效 |
| `template_cache_ttl` | 模板详情缓存 TTL（默认 600s） |
| `CRYPTO_KEY`（`.env`） | 身份证加密密钥（32 字节）；**仅存环境变量，不入仓库、不复用 `config/sign.php` 的硬编码密钥** |

### 11.2 环境隔离约束

1. `env` 字段参与所有落库与回调校验，**沙箱回调不得修改生产数据**；
2. **沙箱业务落库隔离（按 uid 白名单判定，v3.2 修订）**：

| 环境 | uid | 业务落库 | 说明 |
|---|---|---|---|
| `prod` | 任意 | ✅ 写入 | 正常生产链路（`sandbox_allow_all` 在 prod **无作用**） |
| `sandbox` | 任意（`ESIGN_SANDBOX_ALLOW_ALL=true`） | ✅ 写入 | **测试实例等价生产行为**：用任意真实账号走完整流程 |
| `sandbox` | **在 `ESIGN_SANDBOX_TEST_UIDS`** | ✅ 写入 | 用于在沙箱验证**完整链路** |
| `sandbox` | 不在白名单且未放行全部 | ❌ 跳过 | 防污染真实用户数据 |

> 🔴 **`ESIGN_SANDBOX_ALLOW_ALL=true` 的数据安全前提**（开启前必须确认其一）：
> ① 该实例数据库**不是**生产库；或 ② 能接受这些真实账号的 `user_distributor` / `users`
> 行被沙箱流程改写。**沙箱签署是真实写入**，只是 e签宝侧走沙箱通道 —— 若与生产共用库，
> 真实用户的实名信息与分销状态会被测试流程污染，且**事后无法区分来源**。
> 开启后每次写业务表都会打 `Log::warning` 留痕；`esign:ping` 与 `esign:preflight`
> 会在**输出头部显著标注**当前放行策略。

统一判据：**`EsignClient::shouldWriteBusiness($uid)`**，作用于三处落库点与发起入口：

| # | 落库点 | 非白名单（沙箱）行为 |
|---|---|---|
| 0 | `createSignFlow()` 发起入口 | **拒绝发起**（`当前环境未开放签署`） |
| 1 | `persistIdentity()` → `users.true_name` / `card_no` | 跳过 |
| 2 | `markSigned()` → `user_distributor` 状态机与重签标记 | 跳过 |
| 3 | `writeReadLog()` → `document_read_log` | 跳过（由 `markSigned` 提前返回间接跳过） |

> ⚠️ **v3.2 修订原因（实测暴露的设计缺陷）**：原实现为「`env=sandbox` 时**一律**不写业务表」，
> 后果是**沙箱无法验证任何业务落地** —— §27 验收用例中的「0 元用户签署后 `status` 保持 1
> 且 `zero_signed=1`」「状态推进到待培训」「重签标记」「门禁生效」等
> **只能等到生产才能验证**，测试覆盖存在真实盲区（本次联调即因此无法闭环：
> e签宝侧流程已完成、回调已到达且验签通过，但业务表零变化）。
>
> 改为「沙箱 + 白名单 uid」放行后，两类目标同时满足：**真实用户仍被完全隔离**，
> 而**指定测试账号可走完整链路**（含状态推进与门禁）。
>
> ⚠️ 上线前必须确认 `ESIGN_SANDBOX_TEST_UIDS` **仅包含测试账号**，不得含真实用户 uid。

3. **启动自检**：`prod` 而 host 含 `sml` → 拒绝启动；`sandbox` 而白名单为空 → 拒绝启动；
4. 后台签署记录列表**默认过滤 `env='prod'`**，沙箱记录需显式切换查看。

### 11.3 模板自检与缓存

模板由运营在 e签宝后台人工制作，**漏配控件会导致流程创建失败或签署件正文留空**（注：用户**阅读**用的协议正文走富文本，与此无关），故必须自检：

| 检查项 | 失败处理 |
|---|---|
| 模板可访问 | 拒绝服务启动 / 后台红字告警 |
| 必需 `componentKey` 齐全（`trueName`/`cardNo`/`startDate`/`endDate`） | 同上，并打印缺失项 |
| 参与方配置完整（个人 + 平台企业） | 同上 |
| 企业印章与经办人已授权 | 同上 |

**缓存**：自检结果与模板详情缓存至 Redis，Key **必须含 `env` 与 `template_id`**（避免沙箱/生产串用），TTL 取 `template_cache_ttl`；**必须提供后台手动刷新入口**，运营改模板后点一次即生效。

---

## 12. e签宝对接

**责任方：后端**

### 12.1 接口调用清单

| 步骤 | 接口 | 方法 | 说明 |
|---|---|---|---|
| 1 | `/v3/sign-templates/detail` | GET | 取 `participantId` / `componentKey` / `fileId`（缓存） |
| 2 | `/v3/sign-flow/create-by-sign-template` | POST | 创建流程，返回 `signFlowId` |
| 3 | `/v3/sign-flow/{id}/sign-url` | POST | 取签署链接 |
| 4 | `/v3/sign-flow/{id}/detail` | GET | 对账兜底 |
| 5 | `/v3/sign-flow/{id}/file-download-url` | GET | 结束后下载（60 分钟有效，**异步转存**） |

> **不再调用**「查询个人认证信息」与「个人认证&授权页面链接」——身份信息已由前端收集。

### 12.2 请求签名

```php
$signature = base64_encode(hash_hmac('sha256', $stringToSign, $appSecret, true));
```

**待签名字符串 `StringToSign` 为 6 行**，以 `\n` 连接（第 5 行 Date 位留空但**换行符保留**）：

| 行 | 内容 | 取值 |
|---|---|---|
| 1 | `HTTPMethod` | 大写，如 `GET` / `POST` |
| 2 | `Accept` | 固定 `*/*`（与请求头一致） |
| 3 | `Content-MD5` | **GET/DELETE 必须为空串**；POST 为 `base64(md5(rawBody, true))` |
| 4 | `Content-Type` | **GET/DELETE 必须为空串**；POST 与请求头逐字符一致（`application/json`） |
| 5 | （空行） | 对应官方模板的 Date 位，**留空** |
| 6 | `CanonicalizedResource` | 路径（**不含 `scheme://host`**）+ 可选 query |

请求头：`X-Tsign-Open-App-Id` / `X-Tsign-Open-Auth-Mode: Signature` / `X-Tsign-Open-Ca-Timestamp`(毫秒) / `X-Tsign-Open-Ca-Signature`。GET/DELETE **不带** `Content-MD5` 与 `Content-Type`。

| # | 坑 |
|---|---|
| 1 | 🔴 **GET 的 `Content-MD5` 行必须为空串** —— 若填「空 body 的 MD5 base64」（`1B2M2Y8AsgTpgAmY7PhCfg==`）会**稳定返回 `401 INVALID_SIGNATURE`**。官方口径：GET/DELETE 且 Body 无数据时此参数为空或不传。（**v3.2 实施修正**：原文档此处写反，见下表） |
| 2 | **第 5 行为空行**，不要填时间戳；第 2 行 `Accept` 固定 `*/*` |
| 3 | `Accept` / `Content-Type` 的**大小写与空格**必须与请求头逐字符一致（含 `charset`、分号后空格） |
| 4 | 时间戳为**13 位毫秒**，需 NTP 同步；秒级会返回 `INVALID_TIMESTAMP` |
| 5 | 相对 URL **不含 host**；query 的**编码方式**必须与实发 URL 完全一致 |
| 6 | 🔴 **query 参数必须排序后参与签名** —— e签宝按**自身顺序**规范化，实发顺序与签名串不一致会得到 `401 INVALID_SIGNATURE`。实测：`signTemplateId` 在 `orgId` 之前 → 401；同样的参数**排序后**（`orgId` 在前）→ `code=0` 成功 |
| 7 | 🔴 **POST 的业务参数必须在 body 内** —— 放 query 会被视为**未传**（实测 `signTemplateId` 放 query + body 为空 → 报「signTemplateId不能为空」） |
| 8 | `INVALID_SIGNATURE` 排查优先级：GET 的 `Content-MD5` → 第 5 行 → **query 是否排序** → Accept/Content-Type → 时间戳 |

> ⚠️ **签名口径存在多版文档分歧**（第 5 行是空行还是时间戳、资源串是否含 query、`x-tsign-open-*` 是否入签）。方案已实现**签名变体自动探测**：默认用上表口径，若返回 `INVALID_SIGNATURE` 且请求为 **GET（幂等）**，自动换下一个变体重试，命中后缓存至 Redis `esign:sign_variant`。**探测只在 GET 上做**，避免对 `create-by-sign-template` 这类非幂等接口重复创建流程。
>
> 对拍工具：官方签名计算器 https://open.esign.cn/tools/signature ；本地打印待签串：`php webman esign:ping --signature`；重置变体：`php webman esign:ping --reset-variant`。

> ⚠️ **出站 IP 白名单（联调必踩）**：签名通过后，若返回 **`IP白名单不匹配`**，指的是 e签宝控制台配置的**调用方出口 IP 白名单**（与 §8.1 的**回调来源 IP** 白名单无关）。需在 e签宝开放平台应用详情中加入**服务器出口 IP**；生产环境需加入**生产服务器**的出口 IP。`esign:ping` 会在遇到该错误时自动打印本机出口 IP。

#### 12.2.1 企业授权主体 `orgId`（联调必踩）

企业维度接口（模板详情、创建签署流程等）**必须携带 `orgId`**，否则返回：

```
code=1451047  校验认证授权失败: 请求参数错误: 授权主体oid不能为空
```

**⚠️ 实测结论：`orgId` 是「业务参数」，不是请求头。**

| 请求方法 | 传递位置 | 实测证据 |
|---|---|---|
| `GET` / `DELETE` | **query 参数** `orgId`（与其它参数一起 `ksort` 排序） | `GET /v3/sign-templates/detail?orgId=...&signTemplateId=...` → `code=0` 成功 |
| `POST` | **请求体字段** `orgId` | `POST /v3/sign-flow/create-by-sign-template` + body 内 `orgId` → 通过 oid 校验，前进到下一个参数校验 |

**实测无效的写法**（5 种请求头写法结果**完全一致**，均报 oid 为空）：

```
X-Tsign-Open-Org-Id / X-Tsign-Open-OrgId / X-Tsign-Open-Org-ID
X-Tsign-Open-Project-Id / X-Tsign-Open-Oid
```

> ⚠️ 容易混淆的是：部分第三方资料（含 AI 生成的整理稿）会把 `X-Tsign-Open-Org-Id` 列为「公共请求头」，但**实测对本接口无效**。以实测为准。
>
> **取值**：`orgId` 是企业账号在 e签宝的唯一 ID（形如 32 位 hex），**不是 AppId，也不是统一社会信用代码**。它已纳入 `EsignClient::assertEnvSafe()` 必填校验，缺失时启动即报错而非等到调用失败。

#### 12.2.2 联调自验证工具

| 命令 | 用途 | 写业务表 |
|---|---|---|
| `php webman esign:ping` | 环境自检 + 模板详情 + **模板控件自检**（失败时打印实际 `componentKey`，便于核对大小写） | 否 |
| `php webman esign:ping --refresh` | 忽略缓存，强制拉取模板详情并刷新缓存 | 否 |
| `php webman esign:ping --signature` | 打印待签名字符串与签名，用于与官方工具对拍 | 否 |
| `php webman esign:ping --raw` | 打印模板详情**原始响应的结构树**（只出键名/类型，不打印值），标注控件节点落点与项数（§12.4.1） | 否 |
| `php webman esign:ping --list` | 列出本企业（orgId）下全部签署模板：名称 / **模板ID** / 状态 / 更新时间（专治「模板 ID 认错」，§12.4.2） | 否 |
| `php webman esign:preflight` | **部署自检**：文件完整性（含「为空/被截断」）/ 版本哨兵 / 类可加载性 / `#[Inject]` 类型审计（§12.2.3） | 否 |
| `php webman esign:flow-diag` | **后台列表为空**的诊断：`esign_sign_flow` 的 `env` 分布 + 各入参下**真实服务**的命中数（含 `env=all` 用例，§17.1） | 否 |

#### 12.2.3 部署自检：`esign:preflight`

**它解决的故障**：代码**未传全**时，线上报错往往指向"别处"，最典型的是缺某个 Service 文件：

```
DI\Definition\Exception\InvalidAttribute: #[Inject] found on property
app\api\controller\distributor\DistributorSignController::service but unable to
guess what to inject, the type of the property does not look like a valid class
or interface name
```

报错文案在说"注入类型不像有效类名"，很容易被误判成 **注解写错 / DI 配置问题**，
真实原因只是 `app/api/service/distributor/DistributorSignService.php`
**在服务器上不存在**（未上传 / 上传为空 / 上传成旧版本）。

**四类检查**：

| # | 检查 | 能查出的问题 |
|---|---|---|
| ① | 新增文件存在 + **非空** + 命名空间与磁盘路径一致 | 漏传；上传被截断（文件 0 字节）；Linux 大小写敏感的路径错配 |
| ② | 既有文件**版本哨兵** | 文件存在但内容仍是旧版 —— `ls` 看不到，运行时行为是新旧混用 |
| ③ | 类可加载性 + **autoload 模式诊断** | 类加载不到；`classmap-authoritative` 关闭 PSR-4 兜底后需 `composer dump-autoload` |
| ④ | **全仓控制器 `#[Inject]` 类型审计** | 直接对应本故障，可在部署前拦住 |

```
$ php webman esign:preflight
[1/4] 新增文件完整性        ✓ 22 个
[2/4] 既有文件版本哨兵      ✓ 6 个（哨兵串命中）
[3/4] 类可加载性            ✓ autoload 模式：PSR-4；✓ 16 个类
[4/4] DI 属性审计           ✓ 审计 101 个 #[Inject] 属性，类型全部可加载
全部通过
```

> 用法建议：**每次发布后、灰度前先跑一遍**。它把"代码没传全"从"运行时看报错猜原因"
> 变成"上线前一次可读的检查结果"。`--di` 可只跑第 ④ 项（排查本类报错最快）。
>
> ⚠️ webman 为常驻进程：上传后必须 `php start.php restart -d` 才生效。
| `php webman esign:ping --reset-variant` | 清除签名变体缓存，下次请求重新探测 | 否 |
| `php webman esign:sign-demo` | **端到端**：建流程 → 取签署链接 → 查状态 → 取已签文件 | **否**（仅 Redis 记流程 ID） |
| `php webman esign:sign-demo --dry-run` | 只组装并打印创建请求体（**不发送请求**、不产生脏流程），标注参与方结构违规项；输出脱敏（§13.8） | 否 |
| `php webman esign:sign-demo --transactor-account=<手机号/邮箱>` | 指定机构经办人（缺省取 `ESIGN_TRANSACTOR_ACCOUNT`）；`--dry-run` 会显示其 `transactorPsnId` 是否已解析（§13.8.1） | 否 |

**`esign:sign-demo` 的设计约束**（在**前端介入之前**先确认后端四项能力：建流程 / 取链接 / 查状态 / 取文件）：

- **不写任何业务表**：不落 `esign_sign_flow`、不动 `user_distributor` / `document_read_log`、不调 `markSigned`、不发任何奖励；
- **`env=prod` 默认拒绝执行**（该命令会在 e签宝**真实创建流程**），须显式追加 `--force`；
- **默认不发送签署通知**（避免打扰真实号码）；需验证短信/邮件通道时加 `--with-notice`（对应 §13.3 的「通知可达」要求）；
- 身份信息从命令行（`--account` / `--name` / `--card-no`，推荐**不落盘**）或 `.env`（`ESIGN_TEST_SIGNER_ACCOUNT` / `_NAME` / `_CARD_NO`）读取，输出**一律脱敏**；
- 签署链接为**异步就绪**，命令按 `--wait`（默认 20 秒）退避轮询；未就绪时**不判定为失败**（与 §24 前端口径一致）。

```bash
# ① 建流程并等待签署链接（通知默认不发）
php webman esign:sign-demo --account=13xxxxxxxxx --name=张三 --card-no=310101xxxxxxxxxxxx

# ② 浏览器打开链接完成签署后，回查状态与已签文件
php webman esign:sign-demo --status-only
php webman esign:sign-demo --status-only --download    # 顺带下载并校验 PDF 头
```

> ⚠️ 该命令**绕过了 uid 白名单**。走 API 路径（`/api/distributor/sign/create`）时，仍须把测试 uid 加入
> `ESIGN_SANDBOX_TEST_UIDS`（当前配置见 `.env`），否则沙箱下会被拒绝发起。

### 12.3 回调验签

见 §8.1。**实现第一步是写沙箱连通性脚本**：① 调 `sign-templates/detail` 打通签名；② 构造回调验签用例。两者通过后再开发业务代码。

### 12.4 模板参数字段约定（D8）

**模板须配置 4 个填充控件**，`componentKey` 固定命名（大小写敏感）：

| # | 业务含义 | `componentKey` | 控件类型 | 取值 |
|---|---|---|---|---|
| 1 | 姓名 | `trueName` | 单行文本 | 前端提交 `psn_name` |
| 2 | 身份证号 | `cardNo` | 单行文本 | 前端提交 `card_no` |
| 3 | 有效期起 | `startDate` | 日期 | **发起签署当日** |
| 4 | 有效期止 | `endDate` | 日期 | **发起签署当日 + 1 年** |

#### 12.4.1 模板详情响应的真实字段路径（实测修正）

🔴 **首要坑：`queryComponents` 默认 `false`，不传则控件信息恒为 `null`**

`GET /v3/sign-templates/detail` 有一个 **query 参数 `queryComponents`（boolean，默认 `false`）**：
「是否需要查询控件信息」。**不传时响应里的 `independentComponents` 与
`participants[].components` 恒为 `null`** —— 键在，值永远是 null。

后果极具迷惑性：**模板明明已配好 4 个填充控件，自检却一直报「缺失必需控件」**，
排查者会反复去 e签宝后台确认控件（控件其实没问题），而真凶是少传了一个参数。

> **实测证据**：同一模板、同一签名，仅加 `queryComponents=true` 前后对比 ——
> 前：`participants[].components=null`，`[3/3] 模板自检未通过`；
> 后：`participants[].components=array[6]`，`[3/3] 模板自检通过`，
> `componentKey` 列表 = `endDate, trueName, cardNo, startDate`。
>
> 故 `templateDetail()` 与 `templateDetailRaw()` **两处调用都必须显式传 `'queryComponents' => 'true'`**；
> 缓存键已升版为 `esign:tpl:detail:v2:*`，避免命中旧进程写入的「无控件版本」。


`GET /v3/sign-templates/detail` 的真实响应结构（沙箱实测，**与早期实现的三处假设都不同**）：

| 内容 | **真实路径** | 早期实现的错误假设 | 后果 |
|---|---|---|---|
| 模板文件 ID | `data.docs[0].fileId` | `data.fileId` | 恒为空 → 控件 `fileId` 传空 |
| 模板级控件 | `data.independentComponents` | `data.components` | 未覆盖 |
| 参与方控件 | `data.participants[].components` | `data.docs[].components` | 未覆盖 → **模板已配控件但自检永不通过** |
| 参与方类型 | `participantType`：**`1`=机构、`2`=个人** | `1`=个人、`2`=机构 | 🔴 **签署人错位**：平台企业被填 `psnParticipant`、待签个人只填 `orgId` |

**`participantType` 的三重判据**（沙箱真实响应，互为印证）：

| `participantFlag` | `participantType` | `sealTypes` | `participantSetMode` | `orgParticipant` | 结论 |
|---|---|---|---|---|---|
| 甲方（圆康运营管理…合伙企业） | `1` | `1`（企业章） | `4`（平台自动落章） | 有值（`orgName`=企业名） | **机构** |
| 乙方（待填签署人） | `2` | `3`（个人签名） | `1`（签署方自签） | `null` | **个人** |

> 实现上以 `orgParticipant` / `psnParticipant` 的**实际取值**优先判定，两者皆空时（模板尚未绑定签署人）再回退 `participantType`——避免单一字段误判。

**控件分布与类型（实测样本）**：控件挂在 `participants[].components`（**不是**顶层 `independentComponents`）。

| 归属 | 控件名 | `componentKey` | `componentType` | 是否需填充 |
|---|---|---|---|---|
| 甲方（机构） | 企业章1 | `null` | `6` | 否（自动落章） |
| 乙方（个人） | 姓名 | `trueName` | `1`（文本） | ✅ |
| 乙方（个人） | 身份证号 | `cardNo` | `16`（身份证号） | ✅ |
| 乙方（个人） | 有效期起 | `startDate` | `3`（日期） | ✅ |
| 乙方（个人） | 有效期止 | `endDate` | `3`（日期） | ✅ |
| 乙方（个人） | 个人章/签名 | `null` | `6` | 否 |

> 即：**签署/盖章类控件（`componentType=6`）的 `componentKey` 为 `null`**，创建流程时由模板自身处理，
> 只有 4 个填充控件需要传 `componentValue`。校验 `componentKey` 与**控件名**的对应关系
> （`esign:ping` 的 `[2/3]` 步会打印 `componentKey → 控件名`）——key 拼对但绑到别的字段上，
> 只比对 key 是看不出来的。

**排查工具**：`php webman esign:ping --raw` 打印原始响应的**结构树**（只出键名与类型，不打印值——响应含带签名的下载 URL），并标注控件节点的落点与项数。

#### 12.4.2 「模板ID」与「模板文件ID」不可混用（联调必踩）

e签宝模板详情页存在**两个都是 32 位 hex、肉眼无法分辨**的标识，混用会得到 `code=1451026 流程模板不存在`：

| 标识 | 字段 | 位置 | 用途 |
|---|---|---|---|
| **模板ID** | `signTemplateId` | 模板详情页 / `─list` 接口 | ✅ **配置项 `ESIGN_*_TEMPLATE_ID` 填这个** |
| 模板文件ID | `fileId` | `docs[].fileId` / `esign:ping --raw` 可见 | ❌ 仅用于创建流程时给**控件**回填 `fileId`，不能当模板 ID 查/用 |

**实测案例**：误把旧模板的 `docs[0].fileId` 填入 `ESIGN_SANDBOX_TEMPLATE_ID` 后，
调用报 `1451026 流程模板不存在`；而同一 org、同一签名下，正确的模板 ID 返回 `code=0 成功`。
**同一 org 内两个 ID 不通用**，且 `fileId` 无法反查模板。

**自助核对**：

```bash
php webman esign:ping --list    # 输出该企业下全部模板的「模板ID / 名称 / 状态 / 更新时间」
php webman esign:ping --raw     # 输出 docs[].fileId（明确标注「不是模板ID」）
```

> `esign:ping` 主流程的 `[2/3]` 步现在会打印**模板名称**与**模板文件ID**，用于一眼确认
> 「当前配置的模板ID指向的是不是想要的那个模板」——名称是唯一可肉眼核对的锚点。

**有效期计算**（后端统一产出，禁止前端计算后传入）：

```php
public function buildValidityPeriod(): array
{
    $tz    = new \DateTimeZone('Asia/Shanghai');
    $start = new \DateTimeImmutable(date('Y-m-d'), $tz);
    $end   = $this->addOneYearClamped($start);
    return ['start' => $start->format('Y-m-d'), 'end' => $end->format('Y-m-d')];
}

/**
 * +1 年（闰日钳制：2/29 → 次年 2/28）
 */
private function addOneYearClamped(\DateTimeImmutable $start): \DateTimeImmutable
{
    $isLeapDay = $start->format('m-d') === '02-29';
    $end = $start->modify('+1 year');
    if ($isLeapDay) {
        // modify('+1 year') 会溢出到 03-01，钳制回 02-28
        $end = $end->setDate((int)$end->format('Y'), 2, 28);
    }
    return $end;
}
```

> ⚠️ **闰日必须显式钳制（实施修正）**：PHP 的 `modify('+1 year')` 对 `02-29` **不会**回落到次年的 `02-28`，而是**溢出为次年 `03-01`**：
>
> ```php
> (new \DateTimeImmutable('2028-02-29'))->modify('+1 year')->format('Y-m-d'); // 2029-03-01 ❌
> ```
>
> 故**不能直接依赖 `modify('+1 year')`**，必须显式钳制为 `02-28`。实现见 `EsignService::addOneYearClamped()`，单测覆盖三种边界：`02-29 → 次年 02-28`、普通日期同月同日、`02-28 → 次年 02-28`（平年不误钳制）。
>
> 影响：若不钳制，闰日发起的协议有效期会比业务口径**多 1 天**（3/1 到期）。

> ⚠️ **口径说明**：模板控件值在**创建流程时一次性填充**，e签宝合同创建后不支持改正文，故有效期以「**发起当日**」起算。若要求以「签署完成日」起算，需改走补充协议，成本显著增加。

**与 API 的字段映射**：

| 模板侧 | API 侧 |
|---|---|
| 控件 `trueName` / `cardNo` / `startDate` / `endDate` | `components[]` 按 `componentKey` 填充（`fileId` 从模板详情读，**不要硬编码**） |
| 签署方姓名 / 证件号 | `participants[].psnParticipant.psnName` / `psnIDCardNum` |

---

## 13. 签署链路实现

**责任方：后端**

### 13.1 创建流程（去阻塞）

```
校验状态与账号 → 加锁 → 复用进行中流程或新建 → 填 4 项控件 → 尝试取链接
  ├ 就绪   → 返回 status=1 + sign_url
  └ 未就绪 → 返回 status=0（前端 1s 退避重试，后端不 sleep）
```

**进行中流程复用**：查询**必须同时限定 `biz_type` 与 `env`**（`status IN (0,1)`）——否则重签可能复用残留的 `biz_type=1` 流程，导致「重签」实际签的是旧协议。

### 13.2 幂等与并发

| 环节 | 手段 |
|---|---|
| 创建流程 | 分布式锁 `DistributorSignLock::business('sign_' . $uid, ...)`（继承既有 `Locker` 封装）+ 流程复用 |
| 回调去重 | `esign_notify_log` 唯一键（§8.2） |
| 状态流转 | `markSigned()` 内部幂等（**先判 `bizType===2`，再判首次签署**） |
| 并发更新 | 条件更新（`where status < 2`）+ 事务 |

### 13.3 签署账号取值（D9）

| 优先级 | 取值 | 判定条件 | `signer_account_type` |
|---|---|---|---|
| 1 | `users.mobile` | 非空 **且** 为大陆 11 位（区号为空/`+86`/`86`/`0086`，号码匹配 `^1[3-9]\d{9}$`） | `1` |
| 2 | `users.email` | 手机不可用时兜底，须通过邮箱格式校验 | `2` |
| — | 无可用值 | **防御性拒绝**（理论不可达） | — |

> `users` 表带 `mobile_area`（国家区号），说明手机号可能是**境外号码**，而 e签宝要求大陆 11 位 → **不能只判非空**。

> **为什么"无可用值"是理论不可达**：注册采用**手机号 / 邮箱二选一**（`app/functions.php#L103-L105` 提供 `uMobile()` 与 `uEmail()` 两种注册入口），任一路径都会落到其中一个字段，因此不存在"两者皆无"的账号。
> 该拒绝分支**仍须实现**（数据可能被后台误改、或历史脏数据），但**前端无需为它设计引导入口**（原「补全引导」已按业务确认移除，见 §23 说明）。
> ⚠️ **唯一残留边界**：若用户以**境外号码**注册（`mobile_area` 非中国）且**未绑邮箱**，会命中该分支。若业务存在此类用户，需另行确认处置方式。

**与通知配置联动**：

| 账号类型 | `noticeTypes` |
|---|---|
| 手机号 | **短信通知** |
| 邮箱 | **邮件通知** |

> `noticeTypes` 须**按账号类型动态生成**，**禁止硬编码单一取值**；具体取值按官方文档，两类通知均需沙箱验证可达。

### 13.4 `markSigned()` 落地（**核心，须逐条对齐**）

`markSigned(int $uid, string $signFlowId, int $bizType = 1)` 按 `bizType` 分流，**分支语义逐行保留**：

**分支 A：重签（`bizType=2`）**

```
resign_status == 2 → 幂等返回「已重新签署分销协议」
否则：置 resign_status=2 + resign_time → 写留痕（不覆盖首次 ext）
⚠️ 不推进 status、不调 reconcileAndRegister、不发任何奖励
```

**分支 B：首次签署（`bizType=1`）**

```
status >= STATUS_WAIT_TRAINING(2) → 幂等返回「已签署承诺书」
isZeroSign = (is_zero_distributor === 1 && level_v === 0)
  ├ isZeroSign && zero_signed === 1 → 幂等返回
  ├ isZeroSign                     → 仅置 zero_signed=1，status 保持 1
  └ 否则                            → status = STATUS_WAIT_TRAINING + reconcileAndRegister
（写 document_read_log type=4：存在则 update，否则 insert）
```

**四条硬约束**：

| # | 约束 | 原因 |
|---|---|---|
| 1 | **`bizType` 优先级必须高于 `status`**：入口先判 `bizType===2`，再做首次签署幂等判断 | 顺序颠倒会让 0 元用户的重签请求走进首次分支被幂等吞掉（**死循环根因**） |
| 2 | **沙箱守卫**：`env=sandbox` 时整体跳过写入，直接返回成功 | 防污染生产数据（§11.2） |
| 3 | **重签不覆盖首次留痕**：`writeReadLog()` 在 `bizType===2` 时不覆盖已有 `ext` | 避免首次签署流程 ID 丢失（追溯失效） |
| 4 | **落位兜底保护** | 见下 |

**约束 4 详解（0 元落位兜底）**：正式分支推进 `status` **之前**必须先判断：

```php
if ((int)$record['zero_signed'] === 1
    && (int)$record['status'] === UserDistributor::STATUS_WAIT_SIGN) {
    // 异常态：0 元已签 + 已购礼包 + 落位逻辑未执行
    // ❌ 禁止直接 status = STATUS_WAIT_TRAINING
    // ✅ ① setErrLog 告警；② 触发落位补偿；③ 返回「已签署承诺书」
}
```

> **原因**：`status 1→2` 在「先签后购」路径中本应由 `CheckBonus::settleZeroDistributorAfterFall()` 驱动，该方法**同时承担级别兑现**（老板判定 + 写 `user_upgrade`）。签署链路若抢先置 `status=2`，落位逻辑的 `status===STATUS_WAIT_SIGN` 前置条件不再成立 → **用户永久丢失晋级结果**。
> **建议**：将 `settleZeroDistributorAfterFall()` 抽为公共服务（如 `ZeroDistributorService::settleAfterFall()`）供签署链路与队列共用，避免逻辑复制漂移。

### 13.5 重签分流

见 §10.4 分流优先级表。

### 13.6 旧接口处置（过渡期）

| 项 | 处理 |
|---|---|
| `POST /api/distributor/sign` | **过渡期保留路由但不再执行任何写入**，一律返回 `code=-1, msg="请升级至最新版本，通过电子签署完成协议签署"`；一个版本周期后移除 |
| `DistributorService::signCommitment()` | 逻辑抽取为 `markSigned()`，不再对外暴露 |

> ⚠️ **前端必须同步发版**，否则老版本用户签署会被阻断。建议灰度放量并观察老版本占比后再彻底移除。

---

### 13.7 模型 / 数组边界约定（**运行时 TypeError 高发区**）

工程模型继承 `think\Model`：**`find()` / `select()` 返回的是模型对象，不是数组**。模型虽支持
数组访问（`$user['mobile']` 可用），但**不能满足 `array` 的类型声明**。把模型直接传给
`array $x` 参数会在**运行时**抛错（线上实测 uid=394）：

```
TypeError: app\api\service\distributor\DistributorSignService::resolveSignerAccount():
Argument #1 ($user) must be of type array, app\common\model\Users given
```

**约定（三条）**：

| # | 约定 | 说明 |
|---|---|---|
| 1 | 需要传给 `array` 参数时，**在模型/数组边界显式 `->toArray()`** 一次 | 不要指望 ArrayAccess 能顶替类型声明 |
| 2 | **模型变量与数组变量分开命名** | 如 `$userRow`（模型）→ `$user`（数组）。同名变量既当模型又当数组，是这类 bug 的温床 |
| 3 | 只在需要**调用模型方法**时才保留模型 | 仅读取字段的场景统一转数组 |

> ⚠️ **反向也要注意**：需要 `$record->save([...])` 的地方**必须**保留模型，不能提前
> `toArray()`（数组没有 `save()`）。即先判断下游是「用数组访问」还是「用模型方法」，
> 再决定是否转换。
>
> 自检 K1 断言 `resolveSignerAccount` / `persistIdentity` 的 array 契约与边界转换；
> K2 扫描「模型变量直接喂 array 参数」的调用形态。

---

### 13.8 创建流程请求体结构（**参与方二选一**）

`POST /v3/sign-flow/create-by-sign-template` 的 `participants[]`：**每个参与方必须恰好提供
`psnParticipant` 与 `orgParticipant` 中的一个**。

| 场景 | 正确写法 | 错误写法 |
|---|---|---|
| 个人（分销员） | `{participantId, psnParticipant:{psnAccount, psnName, psnIDCardNum}}` | 把 `psnAccount` 平铺在 participant 上 |
| 机构（平台企业） | `{participantId, orgParticipant:{orgId}}` | 🔴 **把 `orgId` 平铺在 participant 上** |

**实测故障**（沙箱，2026-10-10）：机构方平铺 `orgId` 后，该参与方 `psnParticipant` 与
`orgParticipant` **皆为空**，e签宝报：

```
参数错误: 同一个参与方，个人和机构不能同时为空或同时传值
```

⚠️ 这个报错**不指明是哪个 `participantId`**，排查成本高。故实现上做了两层防护：

1. **本地前置校验** `assertParticipantsWellFormed()`：在发送前逐个校验"恰好二选一"，
   违规时抛出**指名到 participantId** 的异常，并区分「皆为空」（漏嵌套）与「同时有值」（误加个人字段）；
2. **离线预览** `php webman esign:sign-demo --dry-run`：只组装并打印请求体（**不发送**），
   不消耗沙箱额度、不产生脏流程。截图化的输出会直接标注每个参与方是"个人 / 机构 / 违规"。

```json
"participants": [
  { "participantId": "<甲方 UUID>", "orgParticipant": { "orgId": "<企业 orgId>" } },
  { "participantId": "<乙方 UUID>", "psnParticipant": {
      "psnAccount": "138****0001", "psnName": "张**", "psnIDCardNum": "310***********1234" } }
]
```

> 请求体结构以 **`sign-templates/detail` 返回的 `participants`** 为镜像参照最可靠
> （模板怎么定义，请求就怎么填）；`esign:ping --raw` 可查看该结构。
>
> ⚠️ 预览输出**必须脱敏**：组件值的字段名统一是 `componentValue`，只能靠兄弟字段
> `componentKey`（`cardNo` / `trueName`）判断是否敏感 —— 按字段名匹配会漏掉身份证号
> （初版即如此，已被自检 L4 拦下）。

#### 13.8.1 机构经办人（`transactor`）**必填**

模板参与方设为「**发起人本人**」时，创建流程必须指定发起方经办人，否则：

```
参数错误: 企业参与方经办人不能为空
```

**合法配对（沙箱实测，二选一，混用会被拒）**：

| 组合 | 企业侧 | 经办人侧 | 说明 |
|---|---|---|---|
| ① | `orgId` | `transactor{transactorPsnId}` | ✅ **本项目采用**：`orgId` 无歧义 |
| ② | `orgName` | `transactor{transactorPsnAccount, transactorName}` | ⚠️ `orgName` 须与 e签宝登记名称**逐字符一致**，易错 |

> 混用（如 `orgId` + `transactorPsnAccount`）会报
> 「企业参与方与经办人传入必须为 orgId与transactorPsnId 或 orgName与transactorPsnAccount」。

**`transactorPsnId` 怎么来**：调用 **`GET /v3/persons/identity-info`**（查询个人认证信息），
入参 `psnId` / `psnAccount` / `psnIDCardNum` **三选一**（优先级 `psnId > psnAccount > psnIDCardNum`），
用经办人的**手机号或邮箱**换取账号ID。实现见 `EsignService::resolveTransactorPsnId()`：

- 账号取自配置 `ESIGN_TRANSACTOR_ACCOUNT`（需为**已在 e签宝注册**的账号）；
- 结果缓存 Redis `esign:psn_id:{account}` **30 天**（psnId 长期不变，避免每次发起多打一次接口）；
- 未配置 / 账号未注册时抛出**可指导修复**的异常。

#### 13.8.2 日期控件的值必须匹配**模板预设格式**

日期类控件（`componentType=3`）的值须严格匹配模板预设格式，否则：

```
code=1451012 日期控件'有效期止'格式与预设不符: yyyy年MM月dd日
```

格式来源：模板详情 `components[].componentSpecialAttribute.dateFormat`（**Java 风格**模式串）。
故实现**动态读取而非硬编码**（`formatByDatePattern()` + `javaPatternToPhp()`）——
模板侧改成 `yyyy-MM-dd` 或 `yyyy/MM/dd`，代码自动跟随。支持 `yyyy/yy/MM/dd/HH/mm/ss`。

#### 13.8.3 `components` 的标识符**二选一**

```
参数错误: componentId和componentKey不能同时传值或同时为空
```

每个控件**只能**提供 `componentId` 或 `componentKey` 之一。本项目固定用 **`componentKey`**：
它是模板侧由我们定义（`REQUIRED_COMPONENT_KEYS`）、跨模板重建稳定的业务标识。

> 另：**签署方的 `signerType` 与模板的 `participantType` 语义相反** ——
> `signerType`：`0`=个人、`1`=机构。且个人账号在 `psnSigner.psnAccount.accountMobile`，
> **不在**顶层 `psnAccount`。解析签署方时勿按直觉取值（`esign:sign-demo` 的签署方展示已按此修正）。

---

## 14. 身份信息与合规

**责任方：后端（前端负责采集与传输安全）**

### 14.1 采集与校验

| 字段 | 必填 | 校验 | 落库目标 |
|---|---|---|---|
| 姓名 `psn_name` | 是 | 2~20 位，中文 / `·` / 字母 | `users.true_name`（明文） |
| 身份证号 `card_no` | 是 | **18 位**，前 17 位数字，末位数字或 `X` | `users.card_no`（**密文**） |

### 14.2 加密存储（强制）

| # | 要求 |
|---|---|
| 1 | AES-256-GCM，密文格式 `v1:{base64(iv‖cipher‖tag)}` |
| 2 | 密钥仅来自 `.env`（`CRYPTO_KEY`，32 字节），**禁止硬编码、禁止复用 `config/sign.php` 的默认密钥** |
| 3 | 密钥缺失时**拒绝写入并报错**，**禁止降级为明文** |
| 4 | 统一出入口 `CryptoService`（`encrypt` / `decrypt` / `maskIdCard`） |

### 14.3 合规要求（**必须逐项落实**）

| # | 要求 | 做法 | 验收 |
|---|---|---|---|
| 1 | **加密存储** | 见 §14.2 | 直读 DB 为密文，可解密还原 |
| 2 | **脱敏展示** | `maskIdCard()` 保留前 3 + 后 4（`310***********1234`）；**所有接口/页面/导出默认只返回脱敏值** | 接口响应抽查 |
| 3 | **明文查看审计** | 后台查看明文需独立权限码 + 每次写审计日志 | 审计可查 |
| 4 | **日志脱敏** | **禁止**将 `card_no` 明文写入任何日志（含 `setErrLog`） | 代码扫描 |
| 5 | **最小必要** | 仅用于电子合同签署与实名匹配，不得用于营销等其它用途 | 代码评审 |
| 6 | **留存期限** | 保存至协议到期后不少于 5 年；到期删除需审批 | 制度 |
| 7 | **隐私政策** | 新增「收集身份证号用于电子合同签署实名认证」条目 + 弹窗授权告知 | 法务复核 |
| 8 | **列表裁剪** | 任何 `users` 查询必须 `field()` 显式列字段，**禁止 `SELECT *`** | 全仓扫描 |

### 14.4 存量明文迁移（上线前置）

| 步骤 | 内容 |
|---|---|
| 1 | 扫描 `card_no` 非空且**不以 `v1:` 开头**的记录 |
| 2 | 逐条 `encrypt()` 回写，**日志只输出 uid 计数，不输出号码** |
| 3 | 校验：全部以 `v1:` 开头，抽样 `decrypt()` 可还原 |
| 4 | 脚本支持 `--dry-run` 与断点续跑；**执行前备份该列** |

---

## 15. 文件归档与安全访问

**责任方：后端**

### 15.1 归档（异步）

| 项 | 值 |
|---|---|
| 队列名 | `esign-archive-queue` |
| 消费者 | `app/queue/redis/fast/EsignFileArchive.php`（目录已在 `config/plugin/webman/redis-queue/process.php` 注册） |
| 职责 | 调 `file-download-url` → 下载 PDF → 转存**私有前缀** `esign/{env}/{yyyy}/{MM}/{sign_flow_id}.pdf` → 回写 **`file_object`（objectKey，非 URL）** |
| 约束 | **禁止调用 `AliyunOssService::publicUrl()`**；重试依赖 `redis-queue` 的 `max_attempts=5` / `retry_seconds=5` |

> ⚠️ 不要使用 `QueueService::send()`——其内部会经过 `TaskService::checkSettleStatus()` 业务结算闸门，新队列 code 未登记会被拦截。直接使用 `Webman\RedisQueue\Redis::send()`。

#### 15.1.1 归档失败的可见性与自愈（实测故障复盘）

**故障现象**：沙箱签署全流程走通（回调到达、验签通过、业务落地），但
`GET /api/distributor/sign/file` **永久**返回「协议文件生成中，请稍后重试」。

**真实原因**：e签宝控制台「调用方 **出站** IP 白名单」不含服务器出口 IP
→ `file-download-url` 返回 `403 IP白名单不匹配`
→ 归档任务抛异常 → redis-queue 重试 `max_attempts=5` → **耗尽后任务被静默丢弃**
→ `file_object` 永远为空 → 接口永远回「生成中」，**且不会自愈**。

> ⚠️ 出站 IP 白名单是**整应用**级别：未登记时**所有**接口一起 403（不只是文件下载）。
> 开发机出口 IP 常为动态，会突然失效 —— 排查时先跑 `php webman esign:ping`
> 看出口 IP（该命令命中此错误时会自动打印本机出口 IP），**不要先怀疑代码**。

**三道防线**（缺一不可）：

| # | 机制 | 作用 |
|---|---|---|
| ① | 消费者 `EsignFileArchive` 捕获异常 → `setErrLog(flowId + 原因)` → **再抛出** | 失败**可见**（否则队列静默丢弃，运维零线索）；仍向上抛以保留队列重试 |
| ② | 对账任务扫描「`status=2` 且 `file_object=''`」→ 补投归档 | **自愈**：外部原因修好后下一轮自动补投（`last_check_time` 节流，避免堆积） |
| ③ | `php webman esign:flow --archive-pending` | **人工补归档**：批量同步归档，修好外部原因后**无需用户重新签署** |

**排查命令**：

```bash
php webman esign:flow --flow-id=xxx            # 看「协议文件归档」段 + 队列积压数
php webman esign:flow --flow-id=xxx --archive  # 同步归档，直接暴露真实错误（绕过队列）
php webman esign:flow --archive-pending        # 批量补归档，按失败原因聚合输出
```

> 设计教训：**异步任务的失败必须显式留痕**。队列重试机制会掩盖错误，
> 让「外部配置问题」表现为「产品功能异常」，且用户侧看到的文案（「请稍后重试」）
> 暗示这是暂时的 —— 实际上永远不会恢复。凡进入队列的外部依赖调用，都要有失败告警。

### 15.2 私有读与签名 URL

**背景**：已签 PDF 含**姓名、身份证号、手写签名、企业公章**。工程现有 `AliyunOssService` **只有 `publicUrl()`（公开读 URL）**，**没有 GET 签名能力**（`doPut()` 仅实现 PUT 的 V1 签名），直接下发等于"拿到链接就能下载"。

| 项 | 方案 |
|---|---|
| 存储位置 | 独立前缀 `esign/{env}/...`，与公开资源隔离 |
| 桶策略 | 该前缀**必须私有读**；**不得**接入公开 CDN |
| 落库 | 只存 `file_object`（objectKey） |
| 下载 | 新增 `signedGetUrl()`：OSS V1 GET 签名，**TTL 300 秒** |

**新增方法要点**：`StringToSign = "GET\n\n\n{expires}\n{canonicalizedResource}"` → `base64(hmac_sha1(...))`。

> ⚠️ 两点须与运维确认：① 若上传用 **STS 临时凭证**，签名 URL **需携带 `security-token`**；② 若该前缀挂了 CDN，必须配置**回源鉴权**，否则可绕过签名直连 CDN。

### 15.3 归属校验

见 §7.3 安全要求。与 §7.4 的差异：已签文件**必须限本人**，协议预览可对未签署用户开放。

---

## 16. 定时任务与可用性保障

**责任方：后端**

### 16.1 对账兜底任务

| 项 | 值 |
|---|---|
| **调度机制** | 复用工程既有定时任务体系：在 `system_settlement` 登记 `type=1` 任务（`code = esign_reconcile`），由 `process\Task` → `TaskService::addCrontab()` 注册。**不要另建 `app/command` 脚本**（依赖外部 crontab，且后台无法开关） |
| 频率 | 每 5 分钟（后台可调、可停） |
| 扫描条件 | `status IN (0,1)` AND `env = 当前环境` AND **`last_check_time < now - 300`** |
| **扫描后必做** | 无论结果如何**都更新 `last_check_time = now`**（否则同批记录被反复扫描） |
| 动作 | 调 `/detail` 修正 `status`/`finish_time`；已结束则补触发 `markSigned()` 与归档投递 |
| 保护 | 单次处理上限（如 200 条，按 `last_check_time` 升序）；异常告警 |

### 16.2 可用性保障（D5：不接受降级）

e签宝是**唯一签署通道**，故须用工程手段压缩不可用窗口：

| # | 措施 |
|---|---|
| 1 | 对账任务每 5 分钟扫描，压缩回调丢失导致的状态滞留 |
| 2 | 创建失败率 / 验签失败 / 归档失败超阈值 → 告警 |
| 3 | 创建即重试（前端 `status=0` 退避重试）覆盖服务端抖动 |
| 4 | 后台支持「代发起 + 手动对账 + 手动置完成（需附已签文件）」作为极端手段 |
| 5 | 后台展示 e签宝连通性探针 |
| 6 | 上线前 1~3 工作日通知 e签宝交付经理，确保回调不被拦 |

---

## 17. 管理后台接口

**责任方：后端提供，后台前端消费**

路由文件 `app/admin/route/esign.php`，中间件组合参照 `app/admin/route/distributor.php`（`AuthTokenCheck` + `AuthRoleCheck` + `ActionHook`）。

| 能力 | 说明 |
|---|---|
| 签署记录列表 | 按 uid / 手机号 / `biz_type` / `status` / `env` / 时间筛选；**默认脱敏** + 环境过滤见 §17.1 |
| 签署详情 | `sign_flow_id`、模板版本、签署人、状态时间线、回调流水、已签文件入口 |
| 重新发起 / 主动对账 | 失败单重发；卡单即时对账 |
| 已签文件查看 | 换取短期签名 URL；**独立权限码 + 每次查看写审计日志** |
| 模板缓存刷新 | 运营改模板后必点 |
| 重签进度列表 + 批量标记/取消 | 标记须严格按 **§10.3 三重排除口径**：① 无签署留痕者不标；② **D11 两类人群不标**；③ **已通过 e签宝签署的新用户不标**。批量标记须先 `--dry-run` 预览命中数与样本，人工确认后再执行 |
| 协议豁免名单与设置 | 变更写审计日志 + **清门禁缓存**（`del esign:agree:{uid}`） |

### 17.1 签署记录列表的环境（`env`）过滤

`esign_sign_flow.env` 让「能查到几条」同时取决于**当前实例环境**、**URL 参数**、**搜索表单条件**三者。
实现收敛在 `EsignSignFlowService::resolveEnv()`，**只产生一个 `where` 条件**：

| 优先级 | 来源 | 说明 |
|---|---|---|
| ① | URL 参数 `env` | `?env=sandbox` / `?env=prod` / `?env=all`（`all` = **不施加**环境条件，跨环境排查用） |
| ② | 搜索表单 `filter.env` | 前端「环境」列是 `search:'select'`，选中值经 `filter` 提交（**不是** URL 参数） |
| ③ | 当前实例环境 | 默认值取 `EsignClient::env()` —— sandbox 实例看沙箱数据、prod 实例看生产数据 |

> 🔴 **联调实测的两个坑**（都会表现为「库里明明有记录，后台却 total=0」）：
>
> **① 默认值不能硬编码 `'prod'`。** `ESIGN_ENV=sandbox` 的实例（测试环境）**只可能产生沙箱数据**，
> 硬编码 prod 会让列表**恒为空**，排查方向被彻底带偏。
>
> **② 必须把 `env` 从 `filter` 中剥离。** 若不剥离，会先按默认值加 `env=prod`、
> 再由 `buildSearchCondition()` 加 `env=sandbox` —— 同一字段被 **AND 两次** → 恒为 0，
> 表现为「**在界面上选『沙箱』也查不到**」。
>
> 实测（库里 9 条沙箱记录）：修前「默认」「表单选沙箱」「表单选生产」**全为 0**；
> 修后分别为 `9 / 9 / 0`（后者正确 —— 该库确无生产记录）。

**自助排查**：`php webman esign:flow-diag`（只读）打印 `esign_sign_flow` 的 `env` 分布，
并**调用真实列表服务方法**输出各种入参下的命中数，直接区分「没数据」/「被环境过滤」/「条件冲突」。

---
---

# 第四部分 · 前端实现

## 18. 改动清单与页面职责

**责任方：前端**

| 文件 | 改动 |
|---|---|
| `api/index.js` | 新增 `distributorSignCreate` / `distributorSignStatus` / `distributorSignFile`；**协议正文沿用既有 `articleText`（无需新增）** |
| `pages/my/my.vue` | 协议正文**富文本展示** + 姓名/身份证号输入 + 隐私授权 + 发起与轮询 + 已签后按钮替换 |
| `pages/my/distributor/protocol.vue` | 协议正文富文本 + 已签 PDF 入口 |
| 分销中心页 | **「我的协议」入口** + 重签横幅 |
| `utils/esign.js` | `openSignUrl()`（打开签署链接）+ `openSignedFile()`（打开已签 PDF） |
| `manifest.json` | App Scheme 注册（签署完成回跳） |

---

## 19. 协议正文展示（富文本）

**责任方：前端 ｜ 契约见 §7.4**

### 19.1 正文来源

**协议正文使用富文本接口 `GET /api/article/text`**，**不读 e签宝**：

| 内容 | `id` | 展示位置 |
|---|---|---|
| 入驻承诺书 | `5` | 承诺书弹窗 |
| 分销协议 | `7` | 协议详情页 / 弹窗内跳转 |
| 管理规则 | `6` | 协议详情页 |

**e签宝模板的定位**：**仅作为签署件载体**，填充 `trueName` / `cardNo` / `startDate` / `endDate`（§12.4）。用户实际签署的是 e签宝生成的 PDF。

> **两个来源的关系**：富文本 = **阅读材料**；e签宝模板 = **签署件**。二者需人工保持同步，要求见 §19.4。

### 19.2 展示位置与渲染方式

| 位置 | 渲染方式 |
|---|---|
| 合规承诺书弹窗（`my.vue`） | `scroll-view` 内渲染富文本；**必须位于签署按钮之上** |
| 协议详情页（`protocol.vue`） | 三段式（承诺书 / 分销协议 / 管理规则），承接弹窗内「查看完整协议」跳转 |
| **已签协议查看** | ⚠️ **另一路径**：打开 e签宝生成的**已签 PDF**，走系统浏览器 / 新标签，**不在页面内渲染**（§21） |

> **无需引入 PDF 渲染依赖**：签署前用富文本、签署后用系统能力打开 PDF，**不需要 `pdf.js` 等前置方案**。

### 19.3 加载状态（**强制**）

| 阶段 | 表现 |
|---|---|
| 请求中 | 骨架屏 / loading（**不得显示空白**，避免用户误判"协议无内容"） |
| 加载完成 | **解除「同意并签署」的置灰** |
| 超时 / 连续失败 | 3 次失败 → 「协议加载失败」+「重新加载」；按钮**保持置灰** |
| 本地缓存 | 可缓存正文（key 含协议版本号）实现二次秒开；**签署前须校验版本一致** |

> ⚠️ **正文未成功加载 → 禁止签署**。未阅读即签署会对「知情同意」的法律效力构成瑕疵。

### 19.4 异常处理与「双源同步」要求

**异常处理**

| 异常 | 处理 |
|---|---|
| 网络失败 / `code != 0`（如 `id` 未在 `disclaimer` 配置） | 「协议内容暂不可用，请联系客服」→ 按钮置灰 + 上报监控 |
| `details` 为空 / 正文为空串 | 视为异常，同上（**不得"空白协议也可签"**） |
| 缓存版本与后端不一致 | 以后端为准，强制刷新后才允许签署 |

**⚠️ 双源同步要求（协议正文走富文本后的必然后果）**

| 来源 | 角色 | 维护方 |
|---|---|---|
| `articleText` 富文本（id=5/7/6） | **用户阅读的协议正文** | 运营（后台富文本） |
| e签宝模板 | **用户实际签署的 PDF** | 运营（e签宝后台） |

**风险**：只改其中一处 → 用户「读到的」与「签的」**不一致**，构成法律效力瑕疵（即原 R-05 双源漂移）。该风险**已被业务接受**，须以下措施缓解：

| # | 缓解措施（必须落实） |
|---|---|
| 1 | **以 e签宝模板为法律依据**，富文本为阅读材料；两者冲突时**以模板为准** |
| 2 | 运营变更协议时**必须同步更新两处**，流程写入 `docs/协议文本变更SOP.md`（M0 产出） |
| 3 | 每次变更同步提升版本号（`template_version`），并在富文本页**显著标注协议版本与生效日期** |
| 4 | 建议富文本末尾加一行提示：「本文与电子签署件内容一致；如有差异，以电子签署件为准」 |
| 5 | 变更留痕：变更人 / 时间 / 变更前后版本号 |

---

## 20. 签署交互流程（弹窗 / 跳转 / 轮询）

**责任方：前端 ｜ 契约见 §7.1、§7.2**

### 20.1 弹窗结构

```
┌ 阅读并签署承诺书                       ×
├ 协议正文（富文本 scroll-view，来源 GET /api/article/text）
├ ★ 真实姓名  [ 请填写与身份证一致的真实姓名 ]        ← 有 true_name 则预填
├ ★ 身份证号  [ 请填写 18 位身份证号 ]                ← 不回填历史值
├ ☑ 我已阅读并同意《二级分销合作协议》《…管理规则》
├ ☑ 我已阅读并同意《用户隐私政策》，授权采集上述身份信息   ← 未勾选则按钮置灰
└ [ 同意并签署 ]   ← 正文未加载 / 隐私授权未勾选时置灰
```

| 字段 | 交互要求 |
|---|---|
| 真实姓名 | 有 `true_name` 则**预填**；提交前做非空 + 格式校验 |
| 身份证号 | `type="idcard"`、`maxlength=18`、**不做本地缓存**；**不回填历史值**（安全优先，重签需重新输入）；旁注合规提示 |
| 隐私授权 | 未勾选时按钮置灰（§14.3 第 7 条） |

**重签场景**：标题改「重新签署分销协议」、按钮改「同意并重新签署」、加提示「平台已更新分销协议，请重新签署以继续使用分销权益」；姓名可预填，**身份证号需重新输入**。

### 20.2 跨端打开签署链接

| 端 | 方式 | 说明 |
|---|---|---|
| App | `plus.runtime.openURL(url)` | 系统浏览器：人脸/活体最稳，避免 web-view 权限与 UA 限制 |
| H5 | `window.location.href = url` | 当前页跳转 |

**回跳地址必须按端生成（`client_type`）**：

| `client_type` | `redirectUrl` |
|---|---|
| `app` | App Scheme（如 `yourapp://esign/callback`），需在 `manifest.json` 注册，**并在 e签宝控制台登记该 Scheme** |
| `h5` | H5 分销中心页面 URL |

> ⚠️ e签宝侧通常只允许**已登记的重定向地址**，**M0 阶段须把两类地址一并报备**，避免生产期才发现 App 回跳失败。

### 20.3 轮询策略

```
点「同意并签署」→ POST /sign/create
  ├ status=1（有链接）→ 打开签署页 → 每 10s 轮询 /sign/status
  └ status=0（创建中）→ 1s 退避重试 create（上限 8 次）→ 有链接后同上

轮询：
  ├ signed=true（首次）/ resigned=true（重签）→ 关弹窗、Toast、刷新状态
  └ 2 分钟未完成 → 停止轮询（按钮仍可点，避免持续无效请求）
```

> ⚠️ **App 跳浏览器场景的轮询是无效的**：用户切到浏览器后 App 进入后台，定时器会被系统挂起，轮询既不生效也不该耗电。**该场景由「返回 App 时回查 + 主动对账」承接**，完整设计见 **§24**。
>
> 因此**不设「3 分钟超时即判失败」**——超时只意味着"本轮停止轮询"，**不代表签署失败**，用户随时可继续。

---

## 21. 已签协议查看

**责任方：前端 ｜ 契约见 §7.3**

### 21.1 入口

| 入口 | 展示条件 |
|---|---|
| 分销中心「我的协议」菜单项 | 已签显示「查看已签协议」；未签显示「暂无已签署协议」 |
| 承诺书弹窗 | 已签署后再打开 → 原按钮替换为「查看已签协议」 |
| `protocol.vue` 底部 | 已签 → 「查看已签 PDF」；未签 → 「去签署」 |

### 21.2 跳转方式

```
点「查看已签协议」→ GET /api/distributor/sign/file（鉴权）
  ├ 成功 → 得 5 分钟签名 URL
  │   ├ App：plus.runtime.openURL(url)   系统浏览器 / PDF 查看器
  │   └ H5 ：window.open(url,'_blank')   被拦截时降级 location.href
  └ 失败 → 见 21.4
```

**不做 App 内置 PDF 预览**（走系统浏览器）；若后续要求「App 内直接看」，再评估 `uni.downloadFile` + 原生预览。

### 21.3 查看权限

| 角色 | 权限 |
|---|---|
| **签署人本人** | ✅ 可查看/下载自己的已签协议 |
| 其他普通用户 | ❌ 越权返回与「不存在」**完全相同**的提示，防枚举 |
| 运营 / 客服（后台） | ⚠️ 需**独立权限码**，每次查看**写审计日志** |
| 未登录 | ❌ 由 `ApiTokenCheck` 拦截 |

### 21.4 异常处理

| 异常 | 处理 |
|---|---|
| 无已签记录 | 「暂无已签署协议」；入口置灰 |
| 归档未完成 | 「协议文件生成中，请稍后重试」+ 重试；不阻塞其它功能 |
| 签名 URL 过期 | **不缓存 URL**，每次点击重新换取 |
| 接口失败 | Toast + 保留入口可重试 |

> ⚠️ **禁止把签名 URL 写入本地缓存 / 日志 / 埋点参数**。

---

## 22. 重签引导与门禁提示

**责任方：前端**

### 22.1 重签引导与拦截

| 位置 | 行为 |
|---|---|
| 分销中心首页 | `need_resign=true` → 顶部横幅 + 进入弹窗引导 |
| **提现入口** | **前端拦截**并提示「请先重新签署最新版分销协议」（**后端不拦，D14**——前端是唯一提示位，必须保留） |
| 邀请 / 推广入口 | 前端拦截，同上 |
| 其余浏览类功能 | 不受限 |

---

## 23. 异常处理与降级

**责任方：前端**

| 场景 | 处理 |
|---|---|
| 创建接口失败 | Toast + 允许重试（保留姓名/身份证号输入，不清空） |
| `status=0` 重试 8 次仍未就绪 | 提示「签署页准备中，请稍后重试」 |
| 用户中途放弃 / 跳浏览器未完成 | **完整设计见 §24**：返回 App 时回查 + 主动对账；提供「继续签署」（复用同一流程）与「暂不签署」；**不判定为失败** |
| e签宝不可用（无降级通道） | 提示稍后重试；后台人工补偿（§16.2） |
| 已签文件生成中 | 「生成中，请稍后重试」，不阻塞其它功能 |

> **已移除的设计（业务确认）**：原「签署账号缺失时的补全引导」**不再需要** —— 注册采用**手机号 / 邮箱二选一**（见 `app/functions.php#L103-L105` 的两种注册入口），不存在"两者皆无"的账号，故前端无需提供绑定引导入口，`/api/distributor/status` 也**不再返回 `account_ready`** 字段。后端仍保留**防御性拒绝**分支（见 §13.3），属理论不可达路径。

---

## 24. 签署中断与返回 App 的处理

**责任方：前端主导，后端配合 ｜ 契约补充见 §7.2**

> 本章针对「**App → 系统浏览器 → 未完成签署 → 返回 App**」这一高频边界场景，补齐状态定义、回传机制、状态同步、可执行操作与文案矩阵。**本章结论覆盖 §20.3 的轮询约定。**

### 24.1 问题场景

用户在 App 内点「同意并签署」→ 跳系统浏览器 → **未完成签署就返回 App**。可能的实际情况：

| # | 用户实际做了什么 | e签宝侧状态 |
|---|---|---|
| 1 | 直接返回，没做任何操作 | 签署中（流程有效） |
| 2 | 读了协议 / 做了实名，但没提交签名 | 签署中（流程有效） |
| 3 | **签完了但回调还没到** | 已完成（App 尚不知道） |
| 4 | 中途放弃，隔了较长时间回来 | 签署中，或已过有效期 → 已过期 |
| 5 | 在浏览器里主动撤销 / 拒签 | 已撤销 / 流程结束 |

**关键认知**：**"用户未完成"不是一个独立状态**——它与"未打开"、"已完成但回调未到"在服务端都表现为 `status=1`，必须靠**回查与对账**区分，**不能靠前端推测**。

### 24.2 状态定义

**服务端状态**（`esign_sign_flow.status`，唯一事实来源）保持不变：

| `status` | 含义 | 说明 |
|---|---|---|
| `0` | 创建中 | 链接未就绪，前端退避重试 |
| `1` | 签署中 | **涵盖「未打开」「已打开未完成」「已完成但回调未到」三种子情形** |
| `2` | 已完成 | 签署成功 |
| `3` | 已过期 | 链接失效，需重新发起 |
| `4` | 已撤销 | 用户撤销或流程被撤销 |
| `5` | 失败 | 创建或签署失败 |

**是否区分「未打开」与「已打开未完成」**：

| 方案 | 判定依据 | 可用性 |
|---|---|---|
| 推荐 | e签宝「**签署方-已读**」回调（落库 `read_time`） | ⚠️ **需 M1 确认该回调是否提供** |
| 兜底 | **不区分**，统一显示「继续签署」 | 始终可用 |

> **原则**：服务端状态**只用 e签宝可核验的信号**，不引入前端推测的"业务状态"。若「已读」回调不可用，则合并展示，**不做假区分**。

**本地弱信号（可选，仅用于文案优化）**：前端在 `openURL` 前置本地标记 `sign_opened_at`。弹窗再次打开时，若 `status=1` 且存在该标记 → 文案改为「**上次签署未完成**」。**该标记不参与任何状态判定**，仅影响措辞。

### 24.3 状态回传机制（六条通道）

| # | 通道 | 触发时机 | 作用 | 可靠性 |
|---|---|---|---|---|
| 1 | **e签宝回调** | 签署方完成 / 流程结束 /（可选）签署方已读 | **主通道**，写 `esign_sign_flow` | 高（有延迟，可能丢失） |
| 2 | **`redirectUrl` 回跳** | 完成签署后 e签宝跳回 | **仅作触发器**：收到后立即回查；**不用于判定结果** | 中（用户可能不走回跳） |
| 3 | **App `onShow` / H5 `visibilitychange`** | 用户从浏览器切回 | **关键通道**：立即回查服务端 | 高 |
| 4 | **主动对账（`refresh=1`）** | 回查时若 `status=1` 且距上次 > 30s | 服务端调 e签宝 `detail` 核对，**把"已完成未回调"的感知延迟从分钟级降到秒级** | 高 |
| 5 | **页面内轮询** | 用户停留在弹窗 / 页面 | 10s 间隔，2 分钟窗口 | 中（App 后台会被挂起） |
| 6 | **定时对账任务** | 每 5 分钟 | 兜底修正 | 高（兜底） |

**三条核心原则**：

1. **不依赖「浏览器关闭」事件**——App 无法监听系统浏览器关闭，**只能靠回前台后的回查**；
2. **不信任本地状态**——任何一次回到前台都**必须回查服务端**；
3. **回跳参数仅作触发器**——不做结果判定，避免被伪造或参数缺失导致误判。

### 24.4 App 内状态同步时序

```
[App] 点「同意并签署」
  → 本地记 sign_opened_at（仅用于文案）
  → openURL(签署链接)
  → App 退到后台：**暂停轮询**（后台定时器会被系统挂起，轮询无意义）

      ▼ 用户在浏览器中操作（可能完成，也可能未完成就返回）

[App] onShow 触发（用户切回）
  → ① 立即 GET /sign/status?refresh=1
      ├ signed = true（回调已到）        → 成功态
      ├ 服务端主动对账后返回 signed=true  → 成功态（**感知延迟降到秒级**）
      └ 仍 status = 1                    → 未完成态（见 24.6）
  → ② 恢复 10s 轮询（窗口 2 分钟；用户仍停留则继续，离开则自然停止）

[H5] 无「后台/回前台」概念，用 visibilitychange + pageshow（含 bfcache 返回）承接同样逻辑
```

### 24.5 用户可执行的操作

| 操作 | 适用状态 | 行为 | 是否调用 e签宝 |
|---|---|---|---|
| **继续签署** | `status=1`（流程仍有效） | 复用**同一流程**重新取链接打开 | 取签署链接 |
| **重新发起** | `status IN (3,4,5)` | 新建流程（旧流程作废） | 创建流程 |
| **查看已签协议** | `status=2` | 换取签名 URL 打开（§21） | 无 |
| **暂不签署** | 任意未完成态 | 仅关闭弹窗，**流程保留**，可随时回来继续 | 无 |
| **撤销本次签署** | `status=1`（**仅「我的协议」页，非弹窗主流程**） | 调 e签宝撤销 → `status=4` | 撤销接口 |

**关于「取消签署」的设计取舍**：

| 方案 | 说明 | 建议 |
|---|---|---|
| 轻量取消 = `暂不签署`（关弹窗） | 中途放弃是常态，流程保留用户可随时续签 | ✅ **主流程采用** |
| 正式撤销 = 调 e签宝撤销接口 | 用于主动作废（如身份信息填错需重来）或释放流程额度 | ✅ **仅放在「我的协议」页作次要入口**，**不放在弹窗主流程** |

> 理由：在弹窗里放"取消"按钮会诱导用户误点，且撤销后需重新创建流程、重走实名，成本高。

### 24.6 各状态的界面反馈与引导文案

#### 24.6.1 签署弹窗（主流程）

| 状态 | 界面反馈 | 主按钮 | 次按钮 | 文案 |
|---|---|---|---|---|
| 准备中 `0` | 转圈 | 置灰「准备中…」 | — | 签署页准备中，请稍候 |
| **未完成 `1`**（返回后） | 顶部提示条（中性色） | **「继续签署」** | 「暂不签署」 | 主：**上次签署未完成**<br>副：可继续完成签署，或稍后再来 |
| 未完成 `1`（首次进入） | 正常 | 「同意并签署」 | 「暂不签署」 | 请完成签署后继续 |
| 已完成 `2` | 成功图标 | 「查看已签协议」 | 「关闭」 | 协议已签署完成 |
| 已过期 `3` | 警示色 | **「重新发起」** | 「暂不签署」 | 主：**签署链接已过期**<br>副：需重新发起签署 |
| 已撤销 `4` | 中性 | 「重新发起」 | 「关闭」 | 本次签署已撤销 |
| 失败 `5` | 警示色 | 「重新发起」 | 「暂不签署」 | 签署未成功，请重新发起 |

#### 24.6.2 分销中心 / 我的协议页

| 状态 | 展示 | 操作入口 |
|---|---|---|
| 未发起 | 「待签署」 | 「去签署」 |
| `1` | 「**签署进行中**」（避免用户误以为失效） | 「继续签署」 |
| `2` | 「已签署」 | 「查看已签协议」 |
| `3` | 「签署已过期」 | 「重新发起」 |
| `4` | 「签署已撤销」 | 「重新发起」 |
| `5` | 「签署未成功」 | 「重新发起」 |

#### 24.6.3 关键文案清单

| 场景 | 文案 |
|---|---|
| 返回 App 且未完成 | **「上次签署未完成，可继续完成」** |
| 返回 App 且已完成 | 「协议已签署完成」 |
| 返回 App 且流程已过期 | 「上次签署链接已过期，需重新发起」 |
| 用户点「暂不签署」 | Toast：「已保存，可稍后继续」（**不显示"已取消"，避免误解为流程作废**） |
| 继续签署时链接获取失败 | 「签署页准备中，请稍后重试」 |

### 24.7 完整交互时序（未完成场景）

```
[App] 点「同意并签署」
  ├ 记本地 sign_opened_at
  ├ POST /sign/create → 得 sign_url
  ├ openURL(sign_url) → App 退后台，暂停轮询
  ▼
[浏览器] 用户读协议 / 实名 / 未提交即返回
  ▼
[App] onShow
  ├ GET /sign/status?refresh=1
  │   └ 服务端：本地 status=1 且距上次对账 >30s → 调 e签宝 detail → 返回真实状态
  ├ 仍 status=1 → 弹窗显示「上次签署未完成」+「继续签署」
  └ 恢复 10s 轮询（2 分钟窗口）
  ▼
[用户] 点「继续签署」
  └ POST /sign/create（**复用进行中流程**）→ 取新链接 → openURL
```

### 24.8 后端配合要求

| # | 要求 |
|---|---|
| 1 | `/sign/status` 支持 **`refresh=1`**：本地 `status IN (0,1)` 且距上次对账 > 30 秒时，**主动调 e签宝 `detail` 核对**后再返回；**节流用 Redis**，避免频繁 onShow 打爆 e签宝接口 |
| 2 | 「进行中流程复用」**必须同时限定 `biz_type` 与 `env`**（§13.1）——否则「继续签署」可能复用到旧类型流程 |
| 3 | 过期 / 撤销状态由**对账任务或 `detail` 修正**，**不由前端推断** |
| 4 | （可选）若 e签宝提供「签署方-已读」回调 → 落库 `read_time`，供前端区分「未打开 / 已打开未完成」；**该字段缺失不影响主流程** |
| 5 | 撤销接口（若启用）须落库 `status=4`，并保证用户可立即重新发起 |

### 24.9 验收用例

| # | 场景 | 预期 |
|---|---|---|
| 1 | 跳浏览器后直接返回，未做任何操作 | 弹窗显示「上次签署未完成」，可「继续签署」且**复用同一流程** |
| 2 | 浏览器中完成签署后返回 | `onShow` 回查 + 主动对账 → **秒级**显示「签署完成」（不必等 5 分钟对账） |
| 3 | 完成签署但回调丢失 | 同上（主动对账兜底） |
| 4 | 返回后在 App 内停留 | 恢复 10s 轮询；2 分钟后停止，**不产生持续无效请求** |
| 5 | 流程过期后返回 | 显示「链接已过期」+「重新发起」，不得仍显示「继续签署」 |
| 6 | 用户点「暂不签署」 | 流程保留；再次进入弹窗仍显示「继续签署」 |
| 7 | 用户在「我的协议」撤销 | `status=4`；弹窗显示「本次签署已撤销」+「重新发起」 |
| 8 | 连续快速多次切换前台 | 主动对账被节流（30 秒内不重复打 e签宝接口） |
| 9 | `refresh=1` 时 e签宝接口异常 | 返回本地状态（不报错、不阻塞），并记日志告警 |

---
---

# 第五部分 · 交付与验收

## 25. 里程碑与工作量

**责任方：全员**

| 阶段 | 内容 | 人日 |
|---|---|---|
| M0 前置 | 企业实名、沙箱开通、应用创建、**模板制作（4 控件）**、印章/经办人授权；隐私政策修订；**双源同步 SOP（富文本 ↔ 协议模板）**；OSS 私有读与 CDN 策略确认 | 1 ~ 1.5 |
| M1 打通 | 签名连通脚本 + **回调验签脚本** + 模板自检（核对实际 `componentKey`） | 1 ~ 1.5 |
| M2 核心 | 建表、`CryptoService`、`EsignService`、签署链路、`markSigned`（含 0 元分支与落位兜底）、账号取值与身份落库 | 3 ~ 4 |
| M3 数据治理 | `card_no` 明文迁移 + `SELECT *` 扫描整改 + **`agreement_exempt` 回填** | 1 |
| M4 回调与异步 | 验签 + 幂等 + 归档队列 + 对账任务 | 1.5 ~ 2 |
| M5 重签 | 存量标记（**三重排除 + cutover 兜底**，§10.3）+ 分流 + 列表 | 1.5 |
| M6 门禁 | `hasValidAgreement` + 豁免 + **两处接入点（邀请资格 / 开班课）** + 缓存 | 1.5 |
| M7 文件安全 | 私有读归档 + 签名 URL + `sign/file` 归属校验 | 1 |
| M8 协议正文 | 富文本正文展示（**复用既有接口，无新增开发**）+ 模板缓存/刷新 + **双源同步 SOP** | 0.5 |
| M9 后台 | 记录/详情/重发/对账/豁免/文件查看 | 1 ~ 1.5 |
| M10 前端 | 弹窗（**富文本正文** + 身份信息）、跨端打开、轮询、我的协议、重签引导 | 2 ~ 2.5 |
| M11 联调上线 | 全场景联调 + 切生产 + 存量迁移 + 灰度 | 2 ~ 2.5 |
| **合计** | | **约 17 ~ 21 人日**（v3.1：协议正文回归富文本，较 v3.0 减约 0.5 人日） |

---

## 26. 上线前置检查

**责任方：后端 / 运营**

- [ ] `ESIGN_ENV=prod` 且 host 为 `https://openapi.esign.cn`（启动自检通过）
- [ ] 生产模板 4 项 `componentKey` 自检通过；企业印章、经办人授权就绪
- [ ] **`ESIGN_TRANSACTOR_ACCOUNT` 已配置为生产企业的经办人账号**（机构参与方必填，缺失则创建流程直接失败，见 §13.8.1）；该经办人已在 e签宝注册且已授权
- [ ] 回调地址公网可达、HTTPS、未被 WAF 拦；**已提前 1~3 工作日报备**
- [ ] 对账定时任务已启动；告警通道已验证
- [ ] **e签宝控制台「调用方 IP 白名单」已加入生产服务器出口 IP**（在服务器上执行 `php webman esign:ping` 获取；未登记会导致**所有**接口 403，归档随之失败 → 用户看到永久「协议文件生成中」）
- [ ] **归档补投验证**：`php webman esign:flow --archive-pending` 无失败项（确认归档链路端到端可用）
- [ ] `CRYPTO_KEY` 已配置（32 字节，未进版本库）；**`card_no` 存量明文迁移完成并校验通过**
- [ ] 全仓 `users` 查询完成 `SELECT *` 扫描整改；后台明文查看权限与审计已验证
- [ ] 《用户隐私政策》已更新发布；弹窗授权勾选已上线
- [ ] `noticeTypes` 按账号类型动态生成，取值经官方核对，两类通知实测可达
- [ ] **签署链路已用 `php webman esign:sign-demo` 端到端走通**（建流程 → 取链接 → 查状态 → 取已签文件，见 §12.2.2）；`esign:ping` 全绿
- [ ] **`php webman esign:preflight` 在目标环境全绿**（文件完整性 / 版本哨兵 / 类加载 / DI 审计，见 §12.2.3）；上传后已 `restart -d`
- [ ] 🔴 **生产环境 `ESIGN_SANDBOX_ALLOW_ALL` 未设置或为 `false`**，且生产 `ESIGN_ENV=prod`（`esign:ping` 头部「用户放行」应显示「全量（生产）」，不得显示沙箱放行提示，见 §11.2）
- [ ] **`agreement_exempt` 回填完成，并抽样核对覆盖率**（漏标=误拦，误标=门禁失效）
- [ ] **门禁验证**：无有效协议用户在邀请资格 / 开班课被拦；D11 两类人群正常放行；**提现不受影响**
- [ ] 已签文件私有读前缀已配置、未接公开 CDN；签名 URL 生成与过期行为已验证
- [ ] 重签名单已 `--dry-run` 预演并人工抽样核对
- [ ] **重签标记口径已含"排除 e签宝新签署用户"条件（`NOT EXISTS esign_sign_flow`），且 `ESIGN_CUTOVER_TIME` 已配置**
- [ ] **上线后首次运行标记脚本前，先抽样确认：近 7 天通过 e签宝签署的用户 `resign_status` 仍为 0（未被误标）**
- [ ] 旧接口已返回引导错误，且**前端已同步发版**

---

## 27. 验收用例

**责任方：测试**

> 签署中断与返回 App 场景的专项用例见 **§24.9**（9 条）。

**功能主链路**

| # | 场景 | 预期 |
|---|---|---|
| 1 | 未实名用户首次签署 | 创建成功 → 实名 → 回调 → `status=2`；`true_name`/`card_no` 正确落库 |
| 2 | 已实名用户首次签署 | 传身份信息不报错，流程正常 |
| 3 | **0 元分销员签署** | `zero_signed=1` 且 **`status` 保持 1** |
| 4 | **双路径 A：先购后签** | 购礼包 → 签协议 → `status=2` |
| 5 | **双路径 B：先签后购** | 签协议（`zero_signed=1`）→ 购礼包 → 落位 → `status=2` |
| 6 | **0 元级别兑现不被绕过** | 构造「已签 0 元 + 已购礼包 + 未落位」异常态再签署 → 触发落位补偿，`level_v`/`user_upgrade` 正确 |
| 7 | **存量重签完成** | `resign_status=2`，**`status` / `is_distributor` / `level_v` / `zero_signed` 全部不变** |
| 8 | **0 元重签走通** | 已签 0 元用户被标记重签 → **能拿到链接并完成**（不死循环） |
| 9 | **D11 两类人群不产生签署** | 调用 `sign/create` → 幂等返回「已签署承诺书」，不落任何记录 |
| 10 | 用户中途放弃 | 2 分钟后停止轮询，可「继续签署」复用流程（详见 §24.9） |
| 11 | 重复点击 / 并发 | 只产生一条进行中流程 |
| 12 | **重签不复用首次流程** | 存在残留 `biz_type=1` 流程时发起重签 → 新建 `biz_type=2`，不复用 |
| 13 | **邮箱注册用户签署（D9 兜底）** | `psnAccount` = `users.email`；`signer_account_type = 2`；**通知走邮件且实际可达** |
| 14 | **重签标记不误伤新签署（上线关键）** | 上线后通过 e签宝完成签署的用户，**跑标记脚本时不得被标记为 `resign_status=1`**（判据：已存在 `env=prod` 且 `status=2` 的 `esign_sign_flow` 记录） |
| 15 | **有效期闰日边界** | 发起日为 `02-29` → `endDate` 为次年 `02-28`（**不得为 `03-01`**）；普通日期保持同月同日；`02-28` 不误钳制 |

**可靠性与安全**

| # | 场景 | 预期 |
|---|---|---|
| 13 | 回调伪造 / 非白名单 IP | 403 且不写业务表；重复回调幂等返回 200 |
| 14 | 回调丢失 | 5 分钟内被对账修正；**同批记录不被重复扫描** |
| 15 | 沙箱不污染生产 | 沙箱全链路走通，但业务表**零写入**；非白名单 uid 被拒 |
| 16 | 身份信息加密 | 直读 DB 为 `v1:` 密文；接口/后台仅返回脱敏值；日志无明文 |
| 17 | 存量迁移 | 迁移后全部以 `v1:` 开头，抽样可解密 |
| 18 | 已签文件安全 | 直连 OSS → 403；越权不可枚举；签名 URL 过期 → 403 |
| 19 | **协议正文为富文本** | 弹窗内正常渲染 `articleText(id=5)`；**不依赖 e签宝接口**（e签宝不可用时正文仍可阅读） |
| 20 | **双源同步（R-05 缓解）** | 富文本页显著标注协议版本与生效日期；变更协议后两处内容一致（按 SOP 抽查） |
| 21 | **正文未加载禁止签署** | 断网 / 接口失败 / 空正文 → 按钮置灰，无法提交 |
| 22 | 正文版本一致性 | 本地缓存与后端版本不一致 → 强制刷新后才可签 |

**门禁**

| # | 场景 | 预期 |
|---|---|---|
| 23 | 无有效协议 | **邀请资格 / 开班课被拒**；**提现不受影响** |
| 24 | **D11 两类人群** | 邀请 / 开班课**全部正常**（豁免生效，无误拦） |
| 25 | 待重签用户 | 直接调接口（邀请 / 开班课）**也被拒**；完成重签后恢复 |
| 26 | 门禁缓存 | 签署完成 / 豁免变更后**即时失效**；Redis 异常时按「无效」处理并告警，**不静默放行** |

---

## 28. 风险与冲突点

**责任方：全员关注**

### 27.1 冲突点（改动前必读）

| # | 冲突点 | 说明与处置 |
|---|---|---|
| **C1** | **门禁误拦 D11 两类人群**（高危） | 两类人群**无签署记录**，严格判定会使其**无法作为邀请人、无法学习开班课**。**必须**先完成 `agreement_exempt` 回填并在门禁中**前置判断** |
| **C2** | **提现不受后端门禁保护（已知悉）** | 提现属用户资金权益，硬拦有资金纠纷风险 → D14 决定不拦，**仅前端引导**。残留影响：待重签/无协议用户可直调接口提现；如后续收口，**只加在「用户主动申请」入口，不得影响后台代付/审核** |
| **C3** | **落位逻辑归属** | `settleZeroDistributorAfterFall()` 现位于 `CheckBonus`（队列内），签署链路需复用 → **抽取为公共服务**，避免复制漂移 |
| **C4** | **命名冲突：`sign` 已被签到占用** | `app/api/route/sign.php` 与 `app/api/controller/SignController` 属**签到**模块。本方案**统一用 `Esign*` / `DistributorSign*`**，路由文件 `route/esign.php`，**禁止新建 `SignController`** |
| **C5** | **`users.card_no` 语义变更** | 该列由明文改密文 → 须确认其它读取方不受影响；**全仓扫描 `users` 查询的 `SELECT *`** |
| **C6** | **旧接口下线时序** | 过渡期返回引导错误 → **前端必须同步发版**，否则老版本用户签署被阻断。建议灰度观察老版本占比后再移除 |
| **C7** | **`document_read_log.ext` 首次/重签共用** | 重签**不得覆盖**首次留痕；重签留痕由 `esign_sign_flow(biz_type=2)` 承担 |
| **C8** | **协议正文与签署件"双源"（D15 反转后恢复）** | 富文本（阅读）与 e签宝模板（签署件）是两个来源，**只改一处会导致"读到的"与"签的"不一致**，构成法律效力瑕疵。**缓解**：以模板为法律依据 + 变更须同步两处（SOP）+ 版本号与生效日期标注（§19.4） |
| **C9** | **通知方式与账号类型联动** | 邮箱账号走邮件通知，`noticeTypes` 须动态生成，取值按官方文档；两类须沙箱验证可达 |
| **C10** | **沙箱测试连生产库** | 未隔离会写入真实用户身份与入驻状态 → 已用「三处落库跳过 + uid 白名单」双重防护，**上线前必验** |
| ~~C11~~ | ~~前端新增 PDF 渲染依赖~~ | ✅ **已消除**：协议正文回归富文本，已签 PDF 走系统能力打开，**无需引入 PDF 渲染依赖**（原 D15 带来的改动已撤回） |
| **C12** | **模板人工配置遗漏** | 4 个 `componentKey` 漏配/改名 → 流程创建失败或正文留空；依赖 §11.3 自检，**M1 需打印实际 `componentKey` 核对后再固化代码** |

### 27.2 风险清单（摘要）

| # | 风险 | 应对 |
|---|---|---|
| 1 | 签名不一致 → `401 INVALID_SIGNATURE` | **GET 的 `Content-MD5` 行必须为空串**（填 MD5 base64 必失败）；第 5 行为空行；M1 用 `esign:ping --signature` 与官方工具对拍（§12.2） |
| 2 | 回调验签口径（body 原始字节、query 排序、header 名） | 按 V3 文档复核；M1 验签脚本实测 |
| 3 | 回调丢失/重复 | 回调 + 对账双通道；唯一键幂等 |
| 4 | **0 元绕过购礼包** | `markSigned` 强制保留 `isZeroSign` 分支；单测覆盖 |
| 5 | **重签误推进状态机** | `bizType=2` 分支独立且不触碰 `status`；单测覆盖 |
| 6 | **签署链路抢先推进 `status` 导致级别兑现丢失** | §13.4 约束 4 落位兜底保护 |
| 7 | 身份证号泄露 | 加密 + 脱敏 + 审计 + 日志禁写 + 查询裁剪 |
| 8 | **已签 PDF 公开可读** | 私有读前缀 + objectKey 落库 + 签名 URL + 归属校验 |
| 9 | **私有读前缀挂 CDN 绕过签名** | M0 与运维确认桶策略与 CDN 回源鉴权 |
| 10 | 沙箱无法律效力 | 上线必须切生产，并提前通知交付经理 |
| 11 | 并发重复建流程 | 分布式锁 + 进行中流程复用（限 `biz_type`+`env`） |
| 12 | 费用按份计费 | 确认套餐余量；沙箱与生产配额分开核算；重签同样计费 |
| 13 | 时间戳偏差 | NTP 同步 |
| 14 | 白名单跳过签署用户 | 按 D11 明确无需签署，不纳入重签 |
| 15 | `signer_ref` 取值口径需实测 | M1 沙箱实测；若 `order`/`accountId` 不可用则改用 `thirdOrderNo` |
| 16 | 手机号二次放号导致实名冲突 | 签署页可当场【验证信息】更正；无法更正则换绑邮箱走 D9 |
| 17 | **重签标记误伤「上线后新签署」的用户** | 标记脚本**必须含 `NOT EXISTS esign_sign_flow(env='prod', status=2)` 排除条件**，并配 `ESIGN_CUTOVER_TIME` 兜底（§10.3）；上线后首次运行前抽样复核（§26） |
| 18 | 境外号码注册用户无法取到可用签署账号 | 属"两者皆无"的**唯一残留边界**（无邮箱且 `mobile_area` 非中国）。后端保留防御性拒绝；**若业务存在此类用户需另行确认处置**（§13.3） |
| 19 | **闰日 `02-29` 被 `modify('+1 year')` 溢出为 `03-01`** | **不能依赖 PHP 原生 `+1 year`**：必须显式钳制为次年 `02-28`（`addOneYearClamped()`，§12.4）；否则协议有效期比业务口径多 1 天。单测覆盖三种边界（§27-15） |
| 20 | **`IP白名单不匹配`（出站 IP 未登记）** | 这是 e签宝控制台的**调用方出口 IP 白名单**，与回调来源 IP 无关。需在开放平台应用详情登记服务器出口 IP；**生产需登记生产服务器出口 IP**。`esign:ping` 遇到该错误会自动打印本机出口 IP（§12.2） |
| 21 | **签名口径存在多版文档分歧**（第 5 行、query 是否入签、`x-tsign-open-*` 是否入签） | 默认采用官方实测口径（§12.2 表）；实现**签名变体自动探测**（仅对 GET 重试，命中后缓存 Redis `esign:sign_variant`）；并对拍官方工具 https://open.esign.cn/tools/signature |
| 22 | **`授权主体oid不能为空`（code 1451047）** | 企业维度接口须携带 `orgId`，且它是**业务参数**（GET→query / POST→body），**不是请求头**（5 种头写法实测无效）。取值须为**企业账号 ID**，非 AppId、非统一社会信用代码。已纳入 `assertEnvSafe()` 必填（§12.2.1） |
| 23 | **query 参数顺序影响签名** | e签宝按自身顺序规范化 query；实发顺序与签名串不一致 → `401 INVALID_SIGNATURE`。须 `ksort()` 后**同时**用于 URL 与签名串（§12.2 坑 6） |
| 24 | 🔴 **`participantType` 语义取反 → 签署人错位** | 实测 **`1`=机构、`2`=个人**（原实现写反）。取反会把平台企业填成 `psnParticipant`、把待签个人只填 `orgId`，导致建流程失败或签署人错位。判据与实现见 §12.4.1；自检 I1 已锁定 |
| 25 | 🔴 **模板详情字段路径错误 → 自检假失败** | 文件在 `data.docs[0].fileId`；控件在 `data.independentComponents` 与 `data.participants[].components`。旧实现三条路径都没覆盖，会出现「模板已配控件但自检永不通过」。排查用 `esign:ping --raw`（§12.4.1） |
| 26 | **模板ID 与 模板文件ID 混用 → `1451026 流程模板不存在`** | 两者都是 32 位 hex、肉眼不可分辨。`signTemplateId` 才是模板标识；`docs[].fileId` 只是模板内文件，**不能反查模板**，且两者在同一 org 内不通用。核对用 `esign:ping --list`（§12.4.2） |
| 27 | 🔴 **`queryComponents` 默认 `false` → 控件恒为 null，自检假失败** | 不传该参数时 `independentComponents` / `participants[].components` **永远为 null**，表现为「模板已配控件但自检一直报缺失」，极易被误判为模板问题而去反复改模板。`templateDetail()` 与 `templateDetailRaw()` **两处都必须传 `'queryComponents' => 'true'`**；自检 I7 已锁定（§12.4.1） |
| 28 | 🔴 **代码未传全 → 报错指向"注解/DI 配置"** | 缺 Service 文件时抛 `InvalidAttribute: ...the type of the property does not look like a valid class or interface name`，文案会把人引向注解写法。**发布后先跑 `php webman esign:preflight`**（§12.2.3）；另注意 `classmap-authoritative` 模式下需 `composer dump-autoload` |
| 29 | 🔴 **模型对象喂给 `array` 类型参数 → 运行时 TypeError** | `find()` 返回**模型对象**（`think\Model`），不是数组。传给 `array $x` 参数会抛 `TypeError: Argument #1 ($user) must be of type array, app\common\model\Users given`（线上实测 uid=394）。**约定见 §13.7**；自检 K1/K2 已锁定 |
| 30 | 🔴 **机构参与方 `orgId` 未嵌套 → 建流程被拒** | `orgId` 必须写成 `orgParticipant:{orgId}`；平铺在 participant 上会让该参与方 psn/org **皆为空**，报「同一个参与方，个人和机构不能同时为空或同时传值」（**不指明哪个 participantId**，排查成本高）。已加本地前置校验（指名到 participantId）+ `--dry-run` 离线预览（§13.8）；自检 L1/L2 已锁定 |
| 31 | 🔴 **企业参与方经办人 `transactor` 必填** | 模板参与方为「发起人本人」时须传 `transactor`，缺失报「企业参与方经办人不能为空」。合法配对二选一（**不可混用**）：`orgId`+`transactorPsnId`（本项目采用）或 `orgName`+`transactorPsnAccount`+`transactorName`。`transactorPsnId` 由 `GET /v3/persons/identity-info` 用经办人手机号/邮箱换取并缓存 30 天（`ESIGN_TRANSACTOR_ACCOUNT`）。见 §13.8.1 |
| 32 | 🔴 **日期控件值须匹配模板预设格式** | 模板 `componentSpecialAttribute.dateFormat` 为 `yyyy年MM月dd日` 时，传 `2027-10-10` 会被拒（`code=1451012 格式与预设不符`）。实现须**动态读取模板格式**并转换（Java 模式 → PHP），不可硬编码 `Y-m-d`。见 §13.8.2 |
| 33 | **`componentId` 与 `componentKey` 二选一** | 每个控件只能提供其一（同时传或都为空报「不能同时传值或同时为空」）。本项目统一用 `componentKey`。另注意 `signerType`（0=个人/1=机构）与 `participantType` **语义相反**。见 §13.8.3 |
| 34 | 🔴 **归档失败被队列静默丢弃 → 「协议文件生成中」永久卡住** | 归档走 redis-queue，**重试耗尽后任务被丢弃且无告警**：实测归档持续失败时，用户侧永久看到「协议文件生成中，请稍后重试」，且**不会自愈**（文案暗示"稍后重试"，实际永不恢复）。三道防线：① 消费者失败 `setErrLog` 留痕（含 flowId 与原因）；② 对账任务补投「已完成但 `file_object` 为空」（自愈）；③ `esign:flow --archive-pending` 批量补归档。见 §15.1.1 |
| 35 | **出站 IP 白名单是"整应用"级别的** | 未登记时**所有**接口一起 403（不只是文件下载）。开发机出口 IP 多为动态、会突然失效——排查时**先跑 `esign:ping` 看出口 IP**（命中该错误时会自动打印本机出口 IP），别先怀疑代码 |
| 36 | 🔴 **下载地址响应字段名不能只猜一个** | 实测（测试服）：`file-download-url` 返回 `code=0`，但按 `data.fileUrl`/`data.url` 取值**为空** → 抛「未获取到已签文件下载地址」→ 归档失败 → 用户永久「协议文件生成中」。须**多候选字段 + 嵌套数组 + 递归兜底**，且全部失败时抛出**含实际字段名**的异常（否则每次排查都要靠猜）。见 `EsignService::extractDownloadUrl()`；自检 Q1/Q2 已锁定 |
| 37 | **同一故障在不同环境表现不同** | 同一时刻：开发机报 `403 IP白名单不匹配`（环境问题），测试服报 `未获取到已签文件下载地址`（代码问题）。**"本地验证通过" ≠ "线上通过"** —— 出口 IP、配置、数据都可能不同，此类排查必须在**目标环境**执行（`--archive` 即为把队列吞掉的错误直接打出而设计） |
| 38 | 🔴 **STS 凭证签发的下载 URL 报 `403 SignatureDoesNotMatch`** | 实测（同一 objectKey、同一时刻）：**STS 临时凭证**签发的下载 URL → `403 SignatureDoesNotMatch`；**主账号 AK/SK** 签发的 → `206 Partial Content` 成功。原因：URL 签名 + STS 时 `x-oss-security-token` 的参与方式与 OSS 侧重算不一致（本方法写进 CanonicalizedOSSHeaders，而该 token 实际以 query 参数下发、请求头中不存在）。**故 `signedGetUrl()` 改为优先主账号 AK/SK**，STS 仅作兜底（`putObject` 是「STS→AK 依次尝试」，上传不受影响）。`esign:flow --file-url` 可判别 |
| 39 | **用 HEAD 探测 GET 签名的 URL → 必然 403（假阳性）** | OSS 的 URL 签名 `StringToSign` **含 HTTP 动词**：按 GET 签的 URL 用 HEAD 访问必然 `SignatureDoesNotMatch`。排查下载地址时**不要用 HEAD/`CURLOPT_NOBODY`**，应 GET + `Range: 0-1023`（既拿到错误正文，又不下载整份 PDF），且把 **206 也视为成功**。⚠️ 本人即因此误判过一轮，并据此错误改动过共用代码 |
| 40 | **`ESIGN_SANDBOX_ALLOW_ALL` 被带进生产 / 测试实例共用生产库** | 该开关仅对 `sandbox` 生效、prod 无作用（代码已保证），**但它会让测试实例放行任何 uid 并真实写业务表** —— 若测试实例与生产共用数据库，真实用户的 `user_distributor` / `users.true_name,card_no` 会被测试流程污染且**事后无法区分来源**。上线检查须确认生产 `ESIGN_SANDBOX_ALLOW_ALL` 未设置或为 `false`；`esign:ping` / `esign:preflight` 头部会显著标注当前放行策略（§11.2） |
| 41 | **审计日志异常连带拖垮安全闸门** | `shouldWriteBusiness()` 内的 `Log::warning()` 在**日志配置缺失**（纯 CLI / 单测 / 日志组件故障）时会抛 `TypeError: Log::handlers(): Argument #1 ($config) must be of type array, null given`。若向上冒泡，`markSigned()` 会**业务落地失败**、`createSignFlow()` 会让用户无法签署 —— 实测由行为断言发现。已包裹 `auditLog()` 吞掉日志异常（§11.2 判据实现）；自检 S4 已锁定 |
| 42 | 🔴 **后台列表默认硬编码 `env=prod` → 沙箱实例列表恒为空** | `ESIGN_ENV=sandbox` 的实例（测试环境）**只可能产生沙箱数据**，硬编码 prod 会让「电子签记录」页 `total=0`，而库里确有记录 → 排查方向被彻底带偏。默认值应取**当前实例环境**（§17.1） |
| 43 | 🔴 **同一字段被 AND 两次 → 搜索条件恒空** | 前端「环境」列经 `filter` 提交（不是 URL 参数），若默认条件不剥离 `filter.env`，会形成 `env=prod AND env=sandbox` → **在界面上选「沙箱」也查不到**。实测：9 条沙箱记录，修前「默认 / 选沙箱 / 选生产」全为 0，修后 `9 / 9 / 0`。已收敛到 `resolveEnv()` 并加行为断言（§17.1、自检 T 节） |
| 44 | 🔴 **开班课复用 D14 门禁 → 存量用户全部失去已付费权益** | 门禁只认 e签宝记录 + 豁免，而 `esign_sign_flow` 是新增表、**生产无历史数据** → 所有「买了礼包 + 签了承诺书（`sign_time > 0`）」的存量用户升级后**开班课全部看不到**（表现为「我明明买了也签了」）。已改为开班课专用 `hasSignedAgreement()`（含 `sign_time` 存量分支），并**与邀请资格刻意分开**（§10.5、自检 W 节 18 条真值表）。⚠️ 顺序红线：**待重签必须优先于存量标记**，否则待重签用户会被旧记录放行 |

---

## 29. 待确认事项

| # | 事项 | 时机 | 默认处置 |
|---|---|---|---|
| 1 | **协议双源同步 SOP**（富文本 ↔ e签宝模板） | **M0 产出** | 变更协议须同步更新两处；富文本页标注版本与生效日期；冲突时以模板为准（§19.4） |
| 2 | **`agreement_exempt` 回填覆盖率** | 上线前置 | 先 `--dry-run` 预演，核对两类人群命中数与「误标正常签署用户」数 |
| 3 | **OSS 私有读前缀与 CDN 策略** | **M0 必确认** | 若前缀接公开 CDN，须配置回源鉴权 |
| 4 | **协议有效期起算口径** | 模板制作前 | 默认**以发起签署当日**起算（合同创建后不可改正文） |
| 5 | **身份证号留存期限与明文查看权限范围** | 上线前 | 默认保存至协议到期后不少于 5 年；明文查看仅授极少数角色 + 审计 |
| 6 | **`users.card_no` 存量数据处置范围** | 迁移前 | 默认**全量加密迁移**（含非分销业务产生的历史明文） |
| 7 | **重签拦截范围是否扩大** | 上线后 | 首期仅前端拦截提现/邀请；其余不受限 |
| 8 | **奖金结算是否纳入门禁** | 待业务确认 | 当前**仅告警不拦截**（避免影响历史资金安全） |
| 9 | **App 内置 PDF 预览** | 有需求时 | 默认不做（走系统浏览器） |
| **是否启用「撤销签署」能力** | 开发前 | 默认**不启用**（主流程只提供「暂不签署」，流程保留可续签）；如启用见 §24.5 |
| 10 | **D11 两类人群的线下兜底** | 由法务/运营定 | 系统侧本期不做，建议线下协议或后台承诺书兜底 |

---
---

# 附录

## 附录 A：评审与需求处置对照

### A.1 首轮评审（R-01 ~ R-13）

| 编号 | 等级 | 处置 |
|---|---|---|
| R-01 | 🔴 阻塞 | `markSigned()` 按 `bizType` 分流，首次签署**逐行保留** 0 元分支 → §13.4 |
| R-02 | 🟠 严重 | 补齐 IP 白名单 + HMAC 验签；移除 `eventId`，改用组合唯一键 → §8、§12.3 |
| R-03 | 🟠 严重 | `create` 去同步轮询，改 `status=0` + 前端退避重试 → §7.1、§13.1 |
| R-04 | 🟠 严重 | 回调只做状态流转，归档异步化 → §15.1 |
| R-05 | 🟡 中等 | 模板为唯一事实来源 + `template_version` 留档 → §19 |
| R-06 | 🟡 中等 | 身份信息发起时落库 + 回调核验校正 → §14 |
| R-07 | 🟡 中等 | 新增管理后台 → §17 |
| R-08 | 🟡 中等 | 不采纳降级（D5），改为可用性保障 → §16.2 |
| R-09 | 🔵 建议 | 不持久化 `sign_url`，仅存短链 → §9.1 |
| R-10 | 🔵 建议 | 不含小程序（D2），无需业务域名配置 |
| R-11 | 🔵 建议 | 不采纳抽象层（只选 e签宝，D7） |
| R-12 | 🔵 建议 | 工作量上调（见 §25） |
| R-13 | 🔵 建议 | 已关闭（协议文本已过法务，D6） |

### A.2 二次审查（I-01 ~ I-05）

| 编号 | 问题 | 处置 |
|---|---|---|
| I-01 | 无协议分销员无法闭合 | ✅ 按 D11 明确无需签署；口径显式排除 → §10.3 |
| I-02 | 0 元重签死循环 | ✅ 分流判据改为只看 `resign_status` → §10.4 |
| I-03 | 无到期管理 | ✅ 按 D12 e签宝自动续签，不自建到期判断 |
| I-04 | 沙箱污染生产数据 | ✅ 三处落库隔离 + uid 白名单 → §11.2 |
| I-05 | 重签拦截仅前端 | ✅ 由 D14 门禁收口；提现维度按 D14 调整为仅前端 → §10.5、§28-C2 |

### A.3 后续需求（v2.3 / v2.4）

| 需求 | 处置 |
|---|---|
| 保留两条签署路径并存 | ✅ D13 → §10.2、§13.4 |
| 协议正文获取与展示 | ⚠️ **v3.0 修订**：原按 D15 改为「e签宝模板同源」，**已反转为保留富文本 `GET /api/article/text`**（不读 e签宝）→ §7.4、§19；**双源漂移风险随之恢复**，缓解措施见 §19.4、§28-C8 |
| 已签署协议查看 | ✅ 入口/跳转/权限 → §21；并修复文件公开可读风险 → §15.2 |
| 统一协议有效性门禁 | ✅ D14 → §10.5；配套 D11 豁免 → §9.3 |
| **签署中断与返回 App 的处理** | ✅ 新增 **§24**：定义 `status=1` 下的三种子情形、六条回传通道、`refresh=1` 主动对账、可执行操作与文案矩阵；**修正原「3 分钟超时即失效」的错误设计**（§20.3） |
| **账号为空场景（v3.2 移除）** | ✅ 业务确认：注册为**手机号/邮箱二选一**，不存在"两者皆无"。**移除** §22.2 补全引导、`account_ready` 字段、账号设置页引导入口；保留 §13.3 防御性拒绝分支（唯一残留边界见风险 18） |
| **重签范围（v3.2 明确）** | ✅ 业务确认：重签**仅针对上线前已签署的存量用户**。§10.3 标记口径新增**排除 e签宝新签署用户**（`NOT EXISTS esign_sign_flow`）+ `ESIGN_CUTOVER_TIME` 兜底；§17 后台批量标记须预演；§26 增加上线抽样复核；§27 新增用例 14 |

---

## 附录 B：官方文档索引

| 文档 | 地址 |
|---|---|
| SaaS API V3 对接流程 | https://t.esign.cn/saOlurg |
| SaaS API V3 版对接指南 | https://open.esign.cn/doc/opendoc/apiv3-guide/tfb6gn |
| SaaS API V3 版 API 列表 | https://open.esign.cn/doc/opendoc/apiv3-guide/zkgi4m |
| SaaS API V3 版时序图 | https://open.esign.cn/doc/opendoc/apiv3-guide/dtsgz1 |
| 请求签名鉴权方式说明 | https://open.esign.cn/doc/opendoc/dev-guide3/tggw2e |
| 公有云 API 域名列表 | https://open.esign.cn/doc/opendoc/dev-guide3/ggdqzx |
| 基于流程模板发起签署（参考实现） | https://t.esign.cn/XXGomRaA |
| 获取签署页面链接 | https://open.esign.cn/doc/opendoc/pdf-sign3/pvfkwd |
| 查询签署流程详情 | https://open.esign.cn/doc/opendoc/pdf-sign3/xxk4q6 |
| 下载已签署文件及附属材料 | https://open.esign.cn/doc/opendoc/pdf-sign3/kczf8g |
| 签署回调通知接收说明 | https://open.esign.cn/doc/opendoc/notify3/sblzg8 |
| 通知的安全机制（验签参考） | https://open.esign.cn/docs/wk/接口文档/通知回调/通知安全机制.html |
| 沙箱模拟环境使用说明 | https://open.esign.cn/doc/opendoc/dev-guide3/qwnnsb |
| 正式生产环境使用说明 | https://open.esign.cn/doc/opendoc/dev-guide3/mezw5n |
| 错误码查询工具 | https://open.esign.cn/tools/error-code |
| OSS V1 签名（签名 URL） | https://help.aliyun.com/zh/oss/developer-reference/include-signatures-in-urls |

---

**变更管理**：本文为前后端协作基线。§2 决策基线、§7 接口契约、§9 数据模型、§10 状态机规则为**双方共同契约**，任何一方变更须双方确认并更新本文。
