# 分销协议 e签宝接入方案（v2.4 定稿）

> **版本**：v2.4（定稿）
> **更新日期**：2026-10-08
> **需求来源**：分销中心 → 合规承诺书签署环节，将《二级分销合作协议》由「前端勾选即生效」升级为通过 e签宝完成具备法律效力的电子签署
> **接入文档**：https://t.esign.cn/saOlurg （→ 语雀《SaaS API V3 对接流程》）
> **评审依据**：《分销协议e签宝接入方案评审意见》（`docs/分销协议e签宝接入方案评审意见.md`，2026-09-30）；**二次审查（2026-10-08，流程融合性专项）**
> **状态**：R-01 ~ R-13 已处置；**v2.1 增补 D8/D9/D10**；**v2.2 完成二次审查处置：明确 D11（无协议分销员口径）、D12（到期自动续签）；修复 I-02（0 元重签死循环）、I-04（沙箱污染生产数据）；I-05 风险登记**；**v2.3 新增 D13（先签后购 / 先购后签双路径并存）+ 协议内容获取与已签协议查看两项需求**；**v2.4 新增 D14（统一「协议有效性」门禁，含 D11 豁免）与 D15（协议正文改由 e签宝模板提供，废弃富文本作为正文来源）**，可进入开发

**变更记录**

| 版本 | 日期 | 变更内容 |
|---|---|---|
| v1.0 | 2026-09-20 | 初稿 |
| v1.1 | 2026-09-22 | 确定 `psnName` 必填；姓名前端收集；不收集身份证号；删除 `need_auth` / `auth_url` / `need_name` 分支与 `esign_identity` 表 |
| **v2.0** | **2026-09-30** | **评审修正版**：①修正 `markSigned` 漏 0 元 `zero_signed` 分支（R-01）；②补齐回调 IP 白名单 + HMAC-SHA256 验签，修正 `eventId` 错误（R-02）；③`create` 接口去阻塞（R-03）；④归档异步化（R-04）；⑤协议文本单一事实来源（R-05）；⑥`true_name` 以核验姓名回写（R-06）；⑦新增管理后台（R-07）；⑧**新增存量重签链路**；⑨新增沙箱/生产环境隔离；⑩**移除降级开关**（业务明确不接受降级）；⑪按「不含微信小程序」裁剪前端方案 |
| **v2.1** | **2026-09-30** | **签约模板参数增补（D8，反转 v1.1 决策）**：①新增 §3.4 签约模板参数字段约定（`trueName`/`cardNo`/`startDate`/`endDate`）；②**前端新增身份证号采集**，后端落库 `users.card_no`；③新增 §5.5 身份证号合规要求（加密存储 / 脱密展示 / 访问审计 / 隐私政策）；④`users.card_no` 扩列至密文长度；⑤`psnIDCardNum` 由「不传」改为「必传」；⑥新增模板 `componentKey` 自检；⑦**新增 §6.12 签署人账号（`psnAccount`）取值规则（D9）：`mobile` 为空则取 `email`**，`esign_sign_flow` 增加 `signer_account_type`；⑧**确定邮箱账号走「邮件通知」（D10），`noticeTypes` 按账号类型动态生成，取值以官方文档为准** |
| **v2.2** | **2026-10-08** | **二次审查处置（流程融合性专项）**：①新增 **D11**：白名单跳过签署 / 后台手动设置分销员两类人群**明确无需签署**（含风险登记）；②新增 **D12**：协议到期由 **e签宝自动续签**，我方**不自建到期判断**，`endDate` 仅作留档；③**修复 I-02**：重签分流判据由 `status` 改为 `resign_status`，解决 0 元分销员重签死循环；④**修复 I-04**：新增 §6.13 沙箱环境业务落库隔离；⑤I-05（重签拦截仅前端）登记为已知悉风险；⑥修正 R-12 ~ R-19：进行中流程按 `biz_type` 隔离、对账任务改走 `SystemSettlement`、模板缓存 TTL、`client_type` 端点识别、重签留痕、二次放号风险、绑定引导 |
| **v2.3** | **2026-10-08** | **双路径与协议查看需求**：①新增 **D13**：**保留「先签后购」与「先购后签」两条路径并存**，明确各自时序、收敛点与状态处理差异；②新增 **§9.3 双路径并存设计**；③补充 **0 元落位兜底保护**（防止签署链路绕过 `settleZeroDistributorAfterFall` 导致级别兑现丢失，§6.9 约束 4）；④新增 **§7.6 协议正文获取与展示**（复用 `GET /api/article/text`，含加载状态与异常处理）；⑤新增 **§7.7 已签署协议查看**（入口 / 跳转 / 权限）与 **§6.4.4 已签文件获取接口**；⑥**安全改造**：已签 PDF 由「公开 URL」改为「OSS objectKey + 短期签名 URL + 归属校验」（§8.1、§8.5） |
| **v2.4** | **2026-10-08** | **门禁与正文来源**：①新增 **D14：引入统一「协议有效性」门禁** `DistributorService::hasValidAgreement()`，在提现 / 邀请资格 / 开班课等入口统一调用（§9.4）；**同步引入 D11 豁免机制**（新增 `agreement_exempt` 字段 + 回填脚本），避免 D11 两类人群被误拦；**I-05 风险随之收口**；②新增 **D15：协议正文改由 e签宝模板提供**，前端展示内容与签署件同源，**废弃 `articleText` 富文本作为协议正文来源**（§7.5、§7.6）；③新增 §6.4.5 协议正文预览接口契约；④§13 风险、§14 工作量、§15 验收用例同步更新 |

---

## 0. 决策基线（业务已确认，作为设计前提）

| # | 决策项 | 结论 | 对设计的影响 |
|---|---|---|---|
| D1 | 平台方签署主体 | **已确定**；用户侧为**纯个人签署方** | 模板配置 `orgParticipant`（企业自动落章）+ 单一 `psnParticipant` |
| D2 | 客户端范围 | **仅 App（iOS / Android）+ H5**，**不含微信小程序** | 移除 `web-view` 页与微信业务域名配置；前端简化为系统浏览器/当前页跳转 |
| D3 | 存量已签用户 | **需要重签**；**单独标记**；**只做签署动作** | 新增 `resign_status` 标记 + 重签链路；重签**不推进 `user_distributor.status`** |
| D4 | 沙箱环境 | **需支持沙箱测试** | 配置按环境分组；`esign_sign_flow` / `esign_notify_log` 增加 `env` 字段，防止沙箱单污染生产数据 |
| D5 | 降级策略 | **不接受降级** | 不做「回退勾选签署」；e签宝为唯一签署通道；旧接口下线；改为强化可用性保障（对账 + 告警 + 人工补偿） |
| D6 | 协议文本法务 | **已过法务** | R-13 关闭；保留 `template_version` 留档以支撑后续版本变更 |
| D7 | 服务商选型 | **只选 e签宝** | 不做服务商比价；保留轻量 `EsignProvider` 接口作为内部解耦规范（成本极低） |
| **D8** | **签约模板参数与身份证号** | **模板需填充 `trueName`（姓名）、`cardNo`（身份证号）、`startDate`（有效期起）、`endDate`（有效期止）；有效期按签约之日起算一年；前端采集姓名 + 身份证号，后端分别落库 `users.true_name`、`users.card_no`** | **反转 v1.1「不收集身份证号」决策**：`psnIDCardNum` 必传；`card_no` 需加密存储 + 扩列；新增合规章节 §5.5；前端弹窗新增身份证号输入框 |
| **D9** | **签署人账号（`psnAccount`）取值** | **`psnAccount = users.mobile`；`mobile` 为空（或非中国大陆号码）则取 `users.email`；两者皆不可用时拒绝发起** | 账号可能为邮箱 → 短信通知需联动调整；新增 §6.12 取值规则；`esign_sign_flow` 增加 `signer_account_type` 留痕 |
| **D10** | **邮箱账号的通知方式** | **邮箱作为 `psnAccount` 时**必须选**「邮件通知」**；`noticeTypes` 具体取值与实现一律**按 e签宝官方文档处理** | `EsignService` 按 `signer_account_type` 动态生成 `noticeTypes`，禁止硬编码；两种账号类型的通知可达性均需沙箱验证（§6.12） |
| **D11** | **无协议分销员的处置口径** | **① 白名单跳过签署步骤的用户；② 后台手动设置的分销员 —— 这两类人群均「无需签署」协议** | 二者**不纳入任何签署 / 补签 / 重签链路**；批量标记口径须显式排除（§10.1）；**风险已在 §13-28 登记，业务已知悉并接受** |
| **D12** | **协议到期（有效期一年）的处置** | **到期由 e签宝自动续签，我方不做任何处理** | 我方**不自建到期判断**（不得用本地 `endDate` 拦截业务动作）；`endDate` 仅作留档与展示参考；协议有效性判定只认「是否存在 `env=prod` 且 `status=2` 的签署记录」（§3.4.2） |
| **D13** | **签署时机：双路径并存** | **保留「先签后购」（0 元分销员 B 路径）与「先购后签」（主链路）两条路径并存**，不做二选一；两条路径均须完整走通签署与状态流转 | 新增 §9.3 双路径设计；`markSigned` 的 `isZeroSign` 分支承载「先签后购」语义；新增**落位兜底保护**，防止签署链路绕过 `settleZeroDistributorAfterFall` 导致级别兑现丢失（§6.9 约束 4） |
| **D14** | **统一「协议有效性」门禁** | **引入单一判定入口 `DistributorService::hasValidAgreement(int $uid): bool`**，在提现 / 邀请资格 / 开班课等「分销员特权动作」入口统一调用；**判定只认「存在 `env=prod` 且 `status=2` 的签署记录」，不含到期判断**（D12） | **必须同时引入 D11 豁免**：白名单跳过签署 / 后台手动设置的两类人群**无签署记录**，若严格判定会被误拦（无法提现/邀请/学习）→ 新增 `user_distributor.agreement_exempt` 字段 + 回填脚本（§9.4、§8.3）；**I-05 风险随之收口** |
| **D15** | **协议正文来源** | **前端展示的协议正文由 e签宝模板提供，须与签署件内容完全一致**；**废弃 `articleText(id=5/7/6)` 富文本作为协议正文来源** | 新增 §6.4.5 预览接口；两条实现路径（模板原件 / 模板填充生成）以 M1 实测确定，**均不得回退到富文本**（§7.6）；§7.5 单一事实来源随之重写 |


---

## 1. 现状与差距

### 1.1 前端现状

分销中心入口在 `pages/my/my.vue`，任务列表第一步「合规承诺书」点击后弹出弹窗，展示富文本协议内容，用户勾选后点击「同意」即调用签署接口：

```
[pages/my/my.vue] 承诺书弹窗 → 勾选 → 点「同意」
   → this.$postRequest(distributorSign, {}, true)   // POST /api/distributor/sign
   → 前端自行判定「签署成功」并刷新
```

协议正文来源：`articleText(id=5)`（承诺书）、`articleText(id=7)`（分销协议）、`articleText(id=6)`（管理规则）；阅读状态用本地缓存 `distributor_agreed_{id}` 记录。

### 1.2 后端现状

后端为 **webman** 框架（`Webman\Route` + `DI\Attribute\Inject` + `support\Log`），非 ThinkPHP。

签署入口现状：

```432:497:app/api/service/distributor/DistributorService.php
    public function signCommitment(int $uid): CHttpResponse
    {
        // 状态校验 → 0 元分销员分支（仅置 zero_signed=1，status 保持 1）
        // → 写 document_read_log(type=4) → 非 0 元置 STATUS_WAIT_TRAINING
        // → reconcileAndRegister(白名单自动注册收口)
    }
```

路由定义（`app/api/route/distributor.php`）统一挂载 `ApiTokenCheck` + `ActionHook` 中间件；支付回调类路由则只挂 `ActionHook`（见 `app/api/route/pay.php`），可作回调路由的参照。

### 1.3 差距清单

| 项 | 现状 | 目标 |
|---|---|---|
| 签署主体 | 无 | 用户个人实名签署 + 平台企业自动落章 |
| 实名认证 | 无 | e签宝实名认证（**姓名 + 身份证号均由前端弹窗收集**，如未实名则由签署页完成人脸核验） |
| 签署判定权 | 前端点击即成功 | e签宝回调 `sign-flow-finished` 为准 |
| 签署留痕 | 仅 `document_read_log` 一条记录 | 签署流程 ID、已签 PDF、回调原文全链路留痕 |
| 法律效力 | 不成立 | 具备（正式生产环境） |
| **存量用户** | 无重签概念 | **支持存量已签用户重签，单独标记，只做签署动作** |
| **协议正文来源** | `articleText(id=5/7/6)` **富文本**（与签署件**不同源**，存在漂移风险） | **改由 e签宝模板提供**（与签署件**同源**；D15），富文本降级为「要点解读」 |
| **签署有效性校验** | 各入口零散判断，**后端无收口** | **统一门禁 `hasValidAgreement()`**（D14），提现 / 邀请资格 / 开班课后端硬拦截；须配套 D11 豁免 |

---

## 2. 接入文档要点

### 2.1 五步接入流程

```
沙箱环境开通 → 业务梳理 → 接口集成开发&测试 → 切换生产环境 → 上线正式使用
```

| 环节 | 关键动作 | 文档 |
|---|---|---|
| 沙箱开通 | 企业开发者账号注册及实名、管理员分配开发者账号、开通沙箱模拟应用 | `/doc/opendoc/helper/ogfnv9`、`/doc/opendoc/helper/etspg7l01wy74nrm`、`/doc/opendoc/dev-guide3/qwnnsb` |
| 业务梳理 | 选择「基于文件发起签署」或「基于流程模板发起签署」 | `http://t.esign.cn/xLGkh8R`、`https://t.esign.cn/XXGomRaA` |
| 开发测试 | 官方 DEMO、错误码查询工具 | `/doc/opendoc/apiv3-guide/kwsb88`、`https://open.esign.cn/tools/error-code` |
| 切生产 | 申请正式环境应用、上线正式环境套餐 | `/doc/opendoc/helper/xw5hlihdd1zdrzx9`、`/doc/opendoc/dev-guide3/mezw5n` |
| 上线 | 提前 1~3 个工作日通知交付经理 | — |

### 2.2 环境与后台（D4：沙箱必须支持）

| 平台 | 地址 | 用途 |
|---|---|---|
| 正式 SaaS 官网 | https://web.esign.cn/workspace/home | 正式环境企业账号、印章、模板、订单 |
| 沙箱 SaaS 官网 | https://smlfront.esign.cn:8880/workspace/home | 沙箱环境（与生产**物理隔离**，数据不可混用） |
| 开放平台控制台 | https://open.esign.cn/my-apps/home | 创建/管理应用、IP 白名单 |

> ⚠️ 沙箱环境签署的合同与认证操作**不具备法律效力**，正式签约必须切换到生产环境。

### 2.3 重要域名

| 环境 | API 域名 |
|---|---|
| 生产 | `https://openapi.esign.cn` |
| 沙箱 | `https://smlopenapi.esign.cn` |

### 2.4 回调安全机制（R-02 新增）

| 机制 | 内容 |
|---|---|
| IP 白名单 | 测试环境 `47.96.79.204`；正式环境 `118.31.35.8` |
| 签名验签 | HMAC-SHA256；请求头 `X-Tsign-Open-App-Id` / `X-Tsign-Open-SIGNATURE` / `X-Tsign-Open-TIMESTAMP` / `X-Tsign-Open-SIGNATURE-ALGORITHM`（默认 `hmac-sha256`）；签名数据 = `时间戳字节 + query(按 key 字典序拼 value) + body 原始字节流`，密钥为项目 `appSecret`，结果为**小写十六进制** |

> ⚠️ 上述 header 命名出自 e签宝「悟空版」《通知的安全机制》。**V3 版必须以《签署回调通知接收说明》复核** header 名与拼接口径，M1 阶段以验签连通脚本实测为准。
> ⚠️ **body 必须按原始字节流处理，不得 `json_decode` 后重新序列化**；比对使用恒定时间比较（`hash_equals`）。
> ⚠️ 官方回调 Body **无 `eventId` 字段**，幂等需自行构造（见 §6.8）。

---

## 3. 方案选型

### 3.1 技术路线对比

e签宝 V3 提供两条技术路线：

| 路线 | 核心接口 | 适用场景 | 结论 |
|---|---|---|---|
| 基于文件发起签署 | `POST /v3/sign-flow/create-by-file` | 需自行生成 PDF、自行计算签署区坐标 | ❌ 不选 |
| **基于流程模板发起签署** | `GET /v3/sign-templates/detail` + `POST /v3/sign-flow/create-by-sign-template` | 模板在 e签宝后台可视化制作，API 仅填充控件值 | ✅ **采用** |

### 3.2 选型理由

1. 分销协议属于「固定法律文本 + 少量变量（姓名、身份证号、日期等）」，模板化后**文本版本由运营在 e签宝后台维护**，前端与后端无需关心排版；
2. 无需处理签署区坐标（模板中已配置签署控件）；
3. 支持 `autoFillAndSubmit=true`，跳过填写环节，用户直达签署页；
4. 平台方可配置自动落章，个人签署方不支持自动签（符合业务）。

### 3.3 签署端形态

**统一使用 H5 签署链接**（`POST /v3/sign-flow/{signFlowId}/sign-url`），App 与 H5 共用同一套后端逻辑（D2：不含微信小程序）。

### 3.4 签约模板参数字段约定（D8 新增）

#### 3.4.1 模板需配置的填充控件

e签宝后台制作《二级分销合作协议》**流程模板**时，必须创建以下 **4 个填充控件**，`componentKey` 固定命名（大小写敏感）：

| # | 业务含义 | 控件名 | `componentKey` | 控件类型 | 填写方 | 取值来源 |
|---|---|---|---|---|---|---|
| 1 | 姓名 | 真实姓名 | `trueName` | 单行文本（由发起方填充） | 后端填充 | 前端提交的 `psn_name` |
| 2 | 身份证号码 | 身份证号 | `cardNo` | 单行文本（由发起方填充） | 后端填充 | 前端提交的 `card_no` |
| 3 | 有效期起 | 协议生效日期 | `startDate` | 日期 | 后端计算 | 发起签署当日 |
| 4 | 有效期止 | 协议到期日期 | `endDate` | 日期 | 后端计算 | 发起签署当日 + 1 年 |

#### 3.4.2 有效期（`startDate` / `endDate`）计算规则

| 项 | 规则 |
|---|---|
| 起算日 | **发起签署当日**（`date('Y-m-d')`，Asia/Shanghai），即 `startDate` |
| 到期日 | `endDate = startDate + 1 年`（同月同日）；**闰日边界**：`02-29` → 次年 `02-28` |
| 格式 | `yyyy-MM-dd`（与 e签宝日期控件保持一致），**不得带时分秒** |
| 实现 | 后端统一由 `EsignService::buildValidityPeriod(): array{start:string,end:string}` 产出，禁止前端计算后传入（防止客户端时间被篡改） |
| **到期后** | **由 e签宝自动续签（D12）**：我方**不做任何到期处理、不拦截任何业务动作**；`endDate` 落库仅作留档与后台展示参考 |

```php
public function buildValidityPeriod(): array
{
    $start = new \DateTimeImmutable(date('Y-m-d'), new \DateTimeZone('Asia/Shanghai'));
    $end   = $start->modify('+1 year');   // 2/29 自动落到次年 2/28
    return ['start' => $start->format('Y-m-d'), 'end' => $end->format('Y-m-d')];
}
```

> ⚠️ **口径说明（实施前需业务复核）**：模板控件值在**创建流程时一次性填充**，e签宝合同创建后不支持修改正文内容，因此有效期以「**发起签署当日**」起算。若业务要求以「**用户实际签署完成日**」起算，需改走「创建流程时留空 → 签署完成后补签补充协议」，成本显著增加，不建议。

#### 3.4.3 与发起签署接口的字段映射

模板控件通过 `components[]` 批量填充；签署人身份信息同时通过 `participants[]` 传入：

| 模板侧 | 发起签署 API 侧 | 说明 |
|---|---|---|
| 控件 `trueName` | `components[].componentKey = "trueName"`<br>`components[].componentValue = psn_name` | 合同正文填充 |
| 控件 `cardNo` | `components[].componentKey = "cardNo"`<br>`components[].componentValue = card_no` | 合同正文填充 |
| 控件 `startDate` | `components[].componentKey = "startDate"`<br>`components[].componentValue = YYYY-MM-DD` | 合同正文填充 |
| 控件 `endDate` | `components[].componentKey = "endDate"`<br>`components[].componentValue = YYYY-MM-DD` | 合同正文填充 |
| 签署方-姓名 | `participants[].psnParticipant.psnName = psn_name` | 参与方身份（用于实名匹配） |
| 签署方-证件号 | `participants[].psnParticipant.psnIDCardNum = card_no` | 参与方身份（用于实名匹配） |

> `components[]` 中的 `fileId` / `componentKey` 均从 `GET /v3/sign-templates/detail` 读取（**不要硬编码**）；签署区控件（`componentType=6` / `11`）不填充。

#### 3.4.4 模板自检（新增，防漏配）

模板由运营在 e签宝后台人工制作，**漏配控件会导致流程创建失败或合同正文留空**。因此在 M1 引入启动自检 / 后台自检：

| 检查项 | 判定 | 失败处理 |
|---|---|---|
| 模板可访问 | `GET /v3/sign-templates/detail` 返回成功 | 抛异常拒绝服务启动（或后台红字告警） |
| 必需 `componentKey` 齐全 | 存在 `trueName` / `cardNo` / `startDate` / `endDate` 四项 | 同上，并明确打印缺失项 |
| 参与方配置完整 | 个人签署方 + 平台企业方（`orgParticipant`）各一 | 同上 |
| `orgId` 与企业印章已授权 | 模板中含企业签署区且经办人已授权 | 同上 |

**缓存策略（R-15）**：自检结果与模板详情缓存至 Redis，TTL 取 `config('esign.template_cache_ttl')`（默认 600 秒），避免每次发起都查模板详情。

> ⚠️ 两点要求：
> 1. **缓存 Key 必须含 `env` 与 `template_id`**（如 `esign:tpl:{env}:{template_id}`），避免沙箱与生产串用；
> 2. **必须提供后台手动刷新入口**（如 `POST /admin/esign/template/refresh`），运营在 e签宝后台调整模板后点一次即生效；否则最长要等 TTL 到期，期间自检可能"通过"但控件已变。

---

## 4. 整体时序

### 4.1 首次签署链路

```
[前端] 弹窗：协议正文预览 + 真实姓名 + 身份证号 + 勾选 → 「同意并签署」
   │  POST /api/distributor/sign/create { psn_name, card_no }
   ▼
[DistributorSignService]
  ├ 1. 校验：user_distributor.status ∈ {待签署}（含 0 元未升级态）
  ├ 2. 幂等锁：DistributorSignLock::business('sign_' + uid)
  ├ 3. 已有进行中流程(status ∈ {0,1})？ → 复用 signFlowId，重新取签署链接返回
  ├ 4. 组装签署人：psnAccount = users.mobile（为空或非大陆号码时取 users.email，规则见 §6.12）、
  │                psnName = psn_name、psnIDCardNum = card_no
  ├ 5. GET  /v3/sign-templates/detail → 缓存 participantId / componentKey / fileId + template_version
  │       + 模板自检：trueName / cardNo / startDate / endDate 四项 componentKey 必须齐全（§3.4.4）
  ├ 6. 计算有效期：startDate = 发起当日、endDate = 发起当日 + 1 年（§3.4.2，后端计算）
  ├ 7. POST /v3/sign-flow/create-by-sign-template
  │       participants: 个人(psnAccount=mobile, psnName=psn_name, psnIDCardNum=card_no)
  │                     + 平台企业(自动落章)
  │       components: 按 componentKey 填充 4 项 —— trueName / cardNo / startDate / endDate
  │       signFlowConfig: autoStart=true, autoFinish=true, autoFillAndSubmit=true,
  │                      notifyUrl=回调, redirectConfig.redirectUrl=回跳
  ├ 8. 落库用户身份信息：users.true_name（仅当为空）、users.card_no（加密写入，仅当为空）
  ├ 9. 【非阻塞】尝试取签署链接 sign-url
  │       ├ 就绪   → 返回 { sign_url, short_url, status=1 }
  │       └ 未就绪 → 返回 { sign_flow_id, status=0 }（前端 1s 退避重试 create）
  ├ 10. 落库 esign_sign_flow(biz_type=1, env=当前环境)
  └ 11. 返回
   ▼
[前端] 打开签署链接（App = 系统浏览器 / H5 = 当前页）
   ▼
[e签宝 H5] 实名认证(首次) → 手写签名 → 提交 → 平台方企业章自动落章 → 流程结束
   ▼
[后端] POST /api/esign/notify（免 Token，验签）
   ├ ① IP 白名单校验
   ├ ② HMAC-SHA256 验签（body 原始字节流）
   ├ ③ 幂等落 esign_notify_log（sign_flow_id + action + signer_ref 唯一键）
   ├ ④ signer-sign-completed → 记录签署人完成时间
   ├ ⑤ sign-flow-finished   → markSigned(uid, signFlowId, bizType=1)
   │      ├ 保留 0 元分支：zero_signed=1 且 status 保持 1（防绕过礼包）
   │      └ 以 e签宝核验实名信息校正 users.true_name；核验 card_no 一致性（不一致记日志告警）
   ├ ⑥ document_read_log(type=4, ext=sign_flow_id)
   └ ⑦ 投递 esign-archive-queue（异步下载 + 转存 OSS 私有前缀，回写 file_object）
   ▼
[前端] onShow / 轮询 GET /api/distributor/sign/status → 完成 → 刷新为「去学习」/「去推广」
```

### 4.2 存量重签链路（D3 新增）

```
[运营] 后台批量标记存量已签用户 → user_distributor.resign_status = 1
   ▼
[前端] 分销中心进入 / 触发敏感操作
   │  GET /api/distributor/status → { need_resign: true, resign_status: 1 }
   ├ 顶部醒目横幅 + 进入时弹窗引导「请重新签署最新版分销协议」
   └ 拦截：提现申请、邀请/推广入口（其余浏览不受限）
   ▼
[前端] 点「立即重签」→ 填姓名 + 身份证号（已有值则脱敏预填，可覆盖）→ 勾选
   │  POST /api/distributor/sign/create { psn_name, card_no }
   ▼
[后端] 识别为重签场景（**判据：resign_status == 1，与 status 无关** —— I-02 修复）
  ├ biz_type = 2，其余流程与首次签署一致
  └ 返回 { sign_url, short_url, status, sign_type: 2 }
   ▼
[前端] 打开签署链接 → e签宝完成签署
   ▼
[回调] sign-flow-finished → markSigned(uid, signFlowId, bizType=2)
  ├ ⚠️ 只做签署动作：不推进 user_distributor.status、不触发 reconcileAndRegister
  ├ 置 resign_status = 2、resign_time = now
  └ document_read_log 仅刷新 update_time（**不覆盖首次 ext**，R-17）
   ▼
[前端] 轮询 → resigned = true → 隐藏横幅、解除拦截
```

> **重签语义要点**：重签是**纯留痕动作**，不参与入驻状态机、不发放任何奖励、不影响 `is_distributor` / `level_v` / `zero_signed`。用户原有权益与状态完全不变。

**分流优先级（I-02 修复要点）**：

`POST /api/distributor/sign/create` 按以下**固定优先级**决定 `sign_type`，**不得依赖 `status` 推断是否重签**：

| 优先级 | 条件 | `sign_type` | 说明 |
|---|---|---|---|
| 1 | `resign_status == 2` | — | 已完成重签 → 幂等返回「已重新签署分销协议」 |
| 2 | **`resign_status == 1`** | **`2`** | **重签**。**无论 `status` 为何值**（含 0 元未升级态的 `status=1`）均走此分支 |
| 3 | `status == STATUS_WAIT_SIGN(1)` 且 `zero_signed == 0` | `1` | 首次签署（普通用户） |
| 4 | `status == STATUS_WAIT_SIGN(1)` 且 `zero_signed == 1` | — | 0 元已签署且未被标记重签 → 幂等返回「已签署承诺书」 |
| 5 | `status >= STATUS_WAIT_TRAINING(2)` 且 `resign_status == 0` | — | 已签署且无需重签（**含 D11 的两类人群**）→ 幂等返回「已签署承诺书」 |

> **原缺陷（I-02）**：分流判据原为「`resign_status == 1` **且** `status >= STATUS_WAIT_TRAINING`」。0 元未升级用户 `status` 恒为 `1`，永远落不到重签分支；而首次签署分支又因其 `zero_signed == 1` 幂等返回 → **每次点「重签」都提示成功但 `resign_status` 永远为 1** 的死循环。修正后判据只看 `resign_status`，与 `status` 完全解耦。

---

## 5. 签署人身份信息（姓名 + 身份证号）取值策略

> **v2.1 变更（D8）**：本节**反转** v1.1「不收集身份证号」的决策。因签约模板需填充 `cardNo`（身份证号）且需落库 `users.card_no`，因此恢复采集，并**同步补足由此产生的合规义务（见 §5.5）**。

### 5.1 结论

| 字段 | 必填 | 采集位置 | 落库目标 | 存储形态 |
|---|---|---|---|---|
| 姓名（`psn_name`） | **是** | 前端承诺书弹窗内 | `users.true_name` | 明文（列已存在，`varchar(32)`） |
| 身份证号（`card_no`） | **是** | 前端承诺书弹窗内 | `users.card_no` | **AES-256-GCM 密文**（列需扩长，见 §8.3） |

两者均在**同一弹窗内一次收集**，随发起请求一并提交，**0 次额外往返**。

### 5.2 判断依据

| # | 依据 | 说明 |
|---|---|---|
| 1 | e签宝「发起签署」接口文档 | `participants[].psnParticipant.psnName` 为必填；`psnIDCardNum` 用于实名信息匹配 |
| 2 | e签宝控制台「使用模板发起 → 设置参与方」 | 个人乙方「真实姓名」红字必填校验；「证件号」控制台默认可选，**本项目按 D8 要求必填并传入** |
| 3 | e签宝帮助中心《合同签署时，提示"当前账号与发起方指定的信息不一致"》 | 发起方指定的姓名/证件号会与签署人账号的实名信息做匹配，标红即为不一致 |
| 4 | 我方用户画像 | 绝大多数用户从未注册 / 实名过 e签宝，落在「无账号 / 未实名」场景，该场景姓名与证件号均需正确传入 |
| 5 | **签约模板要求（D8）** | 协议正文需填充 `trueName` / `cardNo`，缺项会导致合同正文留空或流程创建失败 |

> ⚠️ 注意区分：**「获取签署页面链接」`POST /v3/sign-flow/{signFlowId}/sign-url`** 只需要 `operator.psnAccount` / `psnId`（二选一），**不需要姓名与证件号**；需要它们的是**「发起签署」**接口。两者是不同环节。

### 5.3 不做分支的理由

| 场景 | psnName / psnIDCardNum | 传了会怎样 |
|---|---|---|
| 未实名用户（绝大多数） | **必填** | ✅ 正常创建 |
| 已实名用户（极少数） | 可免传 | ✅ **传了也不报错**（与账号实名一致即可） |

→ 因此**无条件传姓名 + 证件号**，两类场景都成立，代码中无需任何 `if` 分支。

### 5.4 明确砍掉的设计

| 砍掉的 | 原因 |
|---|---|
| `GET /v3/persons/identity-info` 探测是否已实名 | 无条件传身份信息后已无意义 |
| `need_name` / `need_card_no` 二次往返 | 前端一次收齐 |
| `POST /v3/psn-auth-url` 前置认证页分支 | 身份信息已在 App 内收集 |
| 响应中的 `need_auth` / `auth_url` / `need_name` 状态字段 | 无分支即无状态 |
| `esign_identity` 实名缓存表 | 姓名 / 证件号分别落 `users.true_name` / `users.card_no`，无需独立表 |

### 5.5 身份证号合规要求（v2.1 新增，必须落实）

**v1.1 之所以不收集身份证号，正是为了规避以下成本；v2.1 恢复采集后，这些义务全部成立，必须逐项落实**：

| # | 要求 | 具体做法 | 验收方式 |
|---|---|---|---|
| 1 | **加密存储** | AES-256-GCM 加密后落库，密文格式 `v1:{base64(iv ‖ ciphertext ‖ tag)}`；密钥取自 `.env`（`CRYPTO_KEY`，32 字节），**禁止硬编码、禁止复用 `config/sign.php` 的默认 `encrypt_key`**；密钥缺失时**拒绝启动**而非降级明文 | 单测：写入后直读 DB 为密文；解密回读一致 |
| 2 | **脱敏展示** | 统一 `maskIdCard()`：保留前 3 位 + 后 4 位，中间 `*` 填充（如 `310***********1234`）；**任何接口/页面/导出默认只返回脱敏值** | 单测 + 接口响应抽查 |
| 3 | **明文查看审计** | 后台查看明文需独立权限码，且每次查看写后台审计日志（复用现有审计体系，`GET /admin/audit/list` 可查：操作人 / 目标 uid / 时间 / IP） | 后台查看后审计日志有记录 |
| 4 | **日志脱敏** | **禁止**将 `card_no` 明文写入任何日志（含 `setErrLog` / `Log::error`）；参照既有做法（`CourseAdminService` 关联 `users` 时显式裁剪 `card_no` 等敏感列） | 代码扫描 + 回调原文入库前脱敏 |
| 5 | **最小必要** | 仅用于「电子合同签署 + 实名信息匹配」，**不得**用于营销、风控评分等其他用途 | 代码评审 |
| 6 | **留存期限** | 保存至协议到期后不少于 5 年（且不早于法定要求）；到期删除需走审批流程，禁止随手 `UPDATE` 清空 | 制度 + 后台删除需审批 |
| 7 | **隐私政策** | 《用户隐私政策》需新增「收集身份证号用于电子合同签署实名认证」条目，并在弹窗内提供可点击的授权告知 | 法务 / 合规复核 |
| 8 | **列表裁剪** | 新增或改造任何 `users` 查询时，`field()` 必须显式列出所需列，禁止 `SELECT *` 带出 `card_no` | 代码评审 |

> **实现建议**：新增 `app/common/service/CryptoService.php`（`encrypt()` / `decrypt()` / `maskIdCard()`）作为唯一出入口；`config/crypto.php` 只读 `env('CRYPTO_KEY')`，**不提供默认值**。

### 5.6 落库与校正策略

| 时机 | 处理 |
|---|---|
| **发起签署**（后端收到 `psn_name` + `card_no`） | **立即落库**：`users.true_name`（仅当为空时写入）、`users.card_no`（**加密后**写入，仅当为空时写入） |
| 重签场景（库中已有值） | 若本次提交值与库中不一致 → **以本次为准更新**，并写审计日志（便于运营追溯更正行为）；一致则不动 |
| 回调 / 查询拿到 e签宝**核验实名信息** | ① 姓名：若与库中不一致，以**核验值**校正 `true_name` 并记日志；② 证件号：做**一致性校验**，不一致仅记告警日志，**不自动覆盖**（避免误改用户真实身份） |

> v2.0 曾设计「仅以核验姓名回写、发起时只作参数」；v2.1 按 D8 要求改为**发起时即落库**，同时保留**回调核验校正**作为二道防线，两者不冲突。

### 5.7 兜底

若用户填写的姓名/证件号与其真实身份不一致，e签宝签署页会提示「当前账号与发起方指定的信息不一致」并提供**【验证信息】按钮**，用户可当场更正，**流程不会死锁**，后端无需额外处理。

> 协议的法律凭证仍是**已签 PDF（含数字证书）**，库中字段仅作业务留痕与后续复用（提现、开票等）。

---

## 6. 后端方案

### 6.1 新增配置文件（`config/esign.php` + `config/crypto.php`）

**采用环境分组配置**（D4），避免切换环境时漏改单项导致 host 与凭据错配：

```php
<?php
/**
 * e签宝（SaaS API V3）配置
 * 环境切换：ESIGN_ENV = sandbox | prod（沙箱与生产物理隔离，凭据不可混用）
 */
$env = env('ESIGN_ENV', 'sandbox');

$profiles = [
    'sandbox' => [
        'host'         => 'https://smlopenapi.esign.cn',
        'app_id'       => env('ESIGN_SANDBOX_APP_ID', ''),
        'app_secret'   => env('ESIGN_SANDBOX_APP_SECRET', ''),
        'org_id'       => env('ESIGN_SANDBOX_ORG_ID', ''),
        'template_id'  => env('ESIGN_SANDBOX_TPL_ID', ''),
    ],
    'prod' => [
        'host'         => 'https://openapi.esign.cn',
        'app_id'       => env('ESIGN_PROD_APP_ID', ''),
        'app_secret'   => env('ESIGN_PROD_APP_SECRET', ''),
        'org_id'       => env('ESIGN_PROD_ORG_ID', ''),
        'template_id'  => env('ESIGN_PROD_TPL_ID', ''),
    ],
];

return array_merge($profiles[$env] ?? $profiles['sandbox'], [
    'env'               => $env === 'prod' ? 'prod' : 'sandbox',   // 落库用环境标识
    'template_version'  => env('ESIGN_TPL_VERSION', 'v1'),         // 协议版本号（留档）
    'notify_url'        => env('ESIGN_NOTIFY_URL', '/api/esign/notify'),
    'redirect_url'      => env('ESIGN_REDIRECT_URL', ''),          // 签署完成回跳地址
    'timeout'           => env('ESIGN_TIMEOUT', 10),
    // 回调来源 IP 白名单（沙箱/生产分开）
    'notify_ip_whitelist' => $env === 'prod'
        ? ['118.31.35.8']
        : ['47.96.79.204'],
    // 是否允许生产环境产生沙箱单（生产必须为 false）
    'allow_sandbox_in_prod' => false,
    // 沙箱测试账号 uid 白名单（sandbox 环境必填，为空则拒绝启动；§6.13）
    'sandbox_test_uids' => array_filter(array_map('intval',
        explode(',', (string)env('ESIGN_SANDBOX_TEST_UIDS', ''))
    )),
    // 模板详情缓存 TTL（秒）：运营在 e签宝后台改模板后，最长等待该时长自动生效（R-15）
    'template_cache_ttl' => env('ESIGN_TPL_CACHE_TTL', 600),
]);
```

**环境隔离约束**：

1. `env` 字段参与所有落库与回调校验，**沙箱回调不得修改生产数据**；
2. **沙箱环境的业务落库隔离见 §6.13（I-04 修复）**：`env = sandbox` 时 `persistIdentity()` / `markSigned()` / `writeReadLog()` **全部跳过写入**；
3. 生产环境启动自检：若 `ESIGN_ENV=prod` 而 `host` 含 `sml`，直接抛异常拒绝启动；若 `ESIGN_ENV=sandbox` 而 `sandbox_test_uids` 为空，同样拒绝启动（§6.13）；
4. `.env` 示例：

```dotenv
ESIGN_ENV = sandbox
ESIGN_SANDBOX_TEST_UIDS =            # 沙箱测试账号 uid 白名单（逗号分隔，非空才允许启动）
ESIGN_SANDBOX_APP_ID =
ESIGN_SANDBOX_APP_SECRET =
ESIGN_SANDBOX_ORG_ID =
ESIGN_SANDBOX_TPL_ID =
ESIGN_PROD_APP_ID =
ESIGN_PROD_APP_SECRET =
ESIGN_PROD_ORG_ID =
ESIGN_PROD_TPL_ID =
ESIGN_TPL_VERSION = v1
ESIGN_REDIRECT_URL =

# 身份证号加密密钥（32 字节，仅存 .env，禁止入库房/仓库；D8 新增）
CRYPTO_KEY =
```

```php
<?php
/**
 * 加密配置（D8）——身份证号等敏感字段的唯一密钥来源
 * 注意：不提供默认值；缺失时拒绝服务，禁止降级为明文存储
 */
return [
    'key'    => env('CRYPTO_KEY', ''),
    'cipher' => 'aes-256-gcm',
];
```
> ⚠️ **不要复用 `config/sign.php` 的 `encrypt_key` / `encrypt_iv`**：其默认值硬编码在仓库中，用于身份证号加密不满足安全要求。

### 6.2 新增文件清单

| 文件 | 职责 |
|---|---|
| `config/esign.php` | 环境分组配置 |
| **`config/crypto.php`** | **加密密钥配置（仅读 `env('CRYPTO_KEY')`，无默认值；D8 新增）** |
| **`app/common/service/CryptoService.php`** | **AES-256-GCM 加解密 + `maskIdCard()` 脱敏（唯一出入口；D8 新增）** |
| `app/common/service/esign/EsignProvider.php` | 服务商抽象接口（内部解耦规范，D7） |
| `app/common/service/esign/EsignClient.php` | 底层客户端：签名、Content-MD5、HTTP（`workerman/http-client`）、错误码、日志 |
| `app/common/service/esign/EsignService.php` | 业务封装：模板详情与**模板自检**、创建流程、取签署链接、查状态、下载已签文件、**回调验签**、**有效期计算** |
| `app/api/service/distributor/DistributorSignService.php` | 业务编排：状态校验、幂等、流程复用、重签分流、落库、**身份信息加密落库（`persistIdentity()`）** |
| `app/api/controller/distributor/DistributorSignController.php` | `signCreate` / `signStatus` / **`signFile`（v2.3，下发短期签名 URL）** / **`agreementPreview`（v2.4，协议正文预览）** |
| **`app/common/service/AliyunOssService.php`（改造）** | **新增 `signedGetUrl()`：生成 OSS 私有读 GET 签名 URL（TTL 300s；§8.5）** |
| `app/api/controller/esign/EsignNotifyController.php` | 回调入口（免 Token，验签） |
| `app/common/model/esign/EsignSignFlow.php` | 流程记录模型 |
| `app/common/model/esign/EsignNotifyLog.php` | 回调流水模型（幂等） |
| `app/common/lock/DistributorSignLock.php` | 签署链路分布式锁（继承 `yzh52521\WebmanLock\Locker`） |
| `app/queue/redis/fast/EsignFileArchive.php` | 归档消费者（下载 + 转存 OSS） |
| `app/command/EsignReconcile.php` (或 `process\Task` 定时) | 对账兜底任务 |
| **`app/command/CardNoEncryptMigrate.php`** | **`users.card_no` 存量明文加密迁移脚本（支持 `--dry-run` / `--limit` / 断点续跑；D8 新增）** |
| `app/admin/controller/distributor/EsignSignFlowController.php` | 后台：记录列表 / 详情 / 重发 / 对账 |
| `app/admin/controller/distributor/EsignResignController.php` | 后台：存量重签标记 / 进度查询 |
| `app/admin/service/distributor/EsignSignFlowService.php` | 后台业务 |
| `app/admin/route/esign.php` | 后台路由 |
| `app/api/route/distributor.php` | 新增 2 条需登录路由（改造） |
| `app/api/route/esign.php` | 回调路由（只挂 `ActionHook`） |
| `sql/feature_2601_esign.sql` | 建表 / 变更脚本 |

### 6.3 路由定义

```php
// app/api/route/distributor.php 内新增（沿用现有 ApiTokenCheck + ActionHook 中间件）
Route::post('/sign/create', [DistributorSignController::class, 'signCreate']); // 创建/获取签署链接（首次+重签共用）
Route::get('/sign/status',  [DistributorSignController::class, 'signStatus']); // 查询签署状态
Route::get('/sign/file',    [DistributorSignController::class, 'signFile']);   // 获取已签协议（短期签名 URL，v2.3 新增）
Route::get('/agreement/preview', [DistributorSignController::class, 'agreementPreview']); // 协议正文预览（e签宝同源，v2.4 新增）
```

```php
// app/api/route/esign.php（新建，回调无鉴权，与 app/api/route/pay.php 回调组一致）
Route::group($app, function () {
    Route::group('/esign', function () {
        Route::post('/notify', [EsignNotifyController::class, 'notify']); // e签宝回调（内部验签）
    });
})->middleware([
    \Webman\ActionHook\ActionHook::class
]);
```

**旧接口处置（D5：不接受降级）**：

| 项 | 处理 |
|---|---|
| `POST /api/distributor/sign` | **过渡期保留路由但不再执行任何写入**，一律返回 `code=-1, msg="请升级至最新版本，通过电子签署完成协议签署"`；一个版本周期后从路由中移除 |
| `DistributorService::signCommitment()` | 逻辑抽取为 `markSigned()`（内部方法），不再对外暴露 |
| 降级开关 | **不实现**（业务明确不接受降级） |

### 6.4 接口契约

#### 6.4.1 创建 / 获取签署链接（首次 + 重签共用）

- **接口地址**：`POST /api/distributor/sign/create`
- **鉴权**：是（`ApiTokenCheck`）
- **Content-Type**：`application/json`

**请求参数**（Body）：

| 字段 | 类型 | 必填 | 说明 |
|---|---|---|---|
| `psn_name` | string | **是** | 签署人真实姓名，由前端在承诺书弹窗内收集；2~20 位，中文 / `·` / 字母 |
| `card_no` | string | **是** | 签署人身份证号，由前端在承诺书弹窗内收集；**18 位**（17 位数字 + 校验位，校验位可为 `X`/`x`）；后端校验格式与校验位后**加密落库** `users.card_no`（§5.5） |
| `client_type` | string | **是** | 客户端类型：`app` / `h5`（D2 仅此两端）。后端据此生成对应的 `redirectConfig.redirectUrl`（App 走 Scheme 回跳 / H5 走网页回跳）—— **R-16 修复**；非法值按 `h5` 处理 |

> **传输安全**：`card_no` 全程走 HTTPS，**请求日志必须脱敏**（不得把请求体明文写入日志）；接口响应**不回显** `card_no`（如需展示返回脱敏值）。
> **校验规则**：长度 18；前 17 位为数字；末位为数字或 `X`/`x`（统一转大写）；可选用 GB 11643-1999 校验位算法做进一步校验，非法则返回「请填写正确的身份证号」。

**成功响应**：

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

**响应字段说明**：

| 字段 | 类型 | 说明 |
|---|---|---|
| `sign_flow_id` | string | e签宝签署流程 ID |
| `sign_url` | string | 长签署链接（`status=0` 时为空） |
| `short_url` | string | 短签署链接（App 内展示更友好） |
| `status` | int | 流程状态：`0`=创建中（前端退避重试），`1`=签署中，`2`=已完成 |
| `sign_type` | int | `1`=首次签署，`2`=存量重签（前端据此切换文案） |

> **`status=0` 就绪重试（R-03）**：流程刚创建时签署链接可能尚未就绪。此时接口立即返回 `status=0`，前端按 1s 退避重试本接口（后端复用 `signFlowId`），**后端不做同步 `sleep` 轮询**，避免阻塞 webman worker。重试上限 8 次，超过提示「签署页准备中，请稍后重试」。

**失败响应**：

| code | msg | 触发场景 |
|---|---|---|
| -1 | `请填写真实姓名` | `psn_name` 为空或格式非法 |
| -1 | `请填写正确的身份证号` | `card_no` 为空 / 长度非 18 / 格式或校验位非法 |
| -1 | `身份证号加密失败，请稍后重试` | `CRYPTO_KEY` 缺失或加密异常（**不得降级为明文写入**） |
| -1 | `尚未购买分销礼包` | `user_distributor` 记录不存在 |
| -1 | `当前状态不可签署分销协议` | 状态非「待签署」且非「待重签」 |
| 0 | `已签署分销协议` | 幂等：已完成签署（首次） |
| 0 | `已重新签署分销协议` | 幂等：已完成重签 |
| -1 | `请先绑定手机号或邮箱后再签署` | `users.mobile` 与 `users.email` 均不可用（非大陆号码且无有效邮箱，见 §6.12） |
| -1 | `签署流程创建失败，请稍后重试` | e签宝接口异常 |

#### 6.4.2 查询签署状态

- **接口地址**：`GET /api/distributor/sign/status`
- **鉴权**：是

**成功响应**：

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
|---|---|---|
| `sign_status` | int | `0`=未创建 `1`=签署中 `2`=已完成 `3`=已过期 `4`=已撤销 `5`=失败 |
| `signed` | bool | 是否已完成签署（首次签署完成态） |
| `resigned` | bool | 是否已完成重签（`resign_status=2`） |
| `sign_type` | int | 当前应执行的签署类型：`1`=首次 `2`=重签 `0`=无需签署 |
| `sign_time` | int | 签署完成时间（Unix 秒） |
| `has_file` | bool | 已签文件是否已归档（回调后异步完成）。**取文件请调 §6.4.4 `GET /api/distributor/sign/file` 换取短期签名 URL**，本接口不下发任何文件地址 |
| `can_retry` | bool | 是否允许重新发起（失败/过期时为 `true`） |

> 兜底：若本地为「签署中」但超过 5 分钟未收到回调，对账任务主动调用 e签宝「查询签署流程详情」修正状态。

#### 6.4.3 e签宝回调（免鉴权）

- **接口地址**：`POST /api/esign/notify`
- **鉴权**：无（**必须 IP 白名单 + 验签**）
- **处理动作**：`SIGNER_SIGN_COMPLETED`（签署方完成签署）、`SIGN_FLOW_FINISHED`（流程结束）——**事件名以 V3 文档为准**
- **幂等**：`esign_notify_log` 唯一键 `sign_flow_id + action + signer_ref`，重复回调直接返回成功
- **响应**：HTTP 200 + `{"code":0}`
- **要求**：公网 HTTPS、不被 WAF 拦截、**提前 1~3 个工作日**报备

#### 6.4.4 获取已签署协议文件（v2.3 新增）

- **接口地址**：`GET /api/distributor/sign/file`
- **鉴权**：是（`ApiTokenCheck`）
- **用途**：用户在「我的协议」查看 / 下载已签署 PDF

**入参**：

| 字段 | 类型 | 必填 | 说明 |
|---|---|---|---|
| `sign_flow_id` | string | 否 | 指定流程；不传则返回**当前用户最新一条已完成**（`status=2` AND `env=prod`）的记录 |
| `biz_type` | int | 否 | `1`=首次签署（默认）、`2`=重签；仅在未传 `sign_flow_id` 时生效 |

**成功响应**：

```json
{
  "code": 0,
  "data": {
    "sign_flow_id": "c4d1e2f3a4b5c6d7e8f9",
    "biz_type": 1,
    "signed_time": 1759257600,
    "agreement_version": "v1",
    "file_url": "https://oss-xxx.aliyuncs.com/esign/2026/10/xxx.pdf?Expires=...&OSSAccessKeyId=...&Signature=...",
    "expires_in": 300
  },
  "msg": "获取成功"
}
```

| 字段 | 说明 |
|---|---|
| `file_url` | **短期签名 URL**（TTL 5 分钟），**非公开地址** |
| `expires_in` | 有效期（秒），前端据此提前刷新 |
| `agreement_version` | 签署时的协议版本（取自 `template_version`） |
| `signed_time` | 签署完成时间（Unix 秒） |

**失败响应**：

| code | msg | 场景 |
|---|---|---|
| -1 | `暂无已签署的协议` | 无 `status=2` 记录 |
| -1 | `协议文件生成中，请稍后重试` | 归档未完成（`file_object` 为空，回调后队列处理中） |

**安全要求（强制）**：

1. **归属校验**：只允许查询 `sign_flow.uid === 当前登录 uid` 的记录。`sign_flow_id` 越权时**返回与「不存在」完全相同的提示**，避免被枚举探测；
2. **禁止下发公开 URL**：`AliyunOssService::publicUrl()` 产出的是公开可读地址，**不得用于已签 PDF**（文件内含姓名、身份证号、手写签名）；
3. **不返回 `file_object`**：对外只返回带时效的签名 URL，客户端拿不到存储路径；
4. 签名 URL **TTL 建议 300 秒**，过期由前端重新调用本接口换取（不做永久链接）。

#### 6.4.5 协议正文预览（v2.4 新增，D15）

- **接口地址**：`GET /api/distributor/agreement/preview`
- **鉴权**：是（`ApiTokenCheck`）
- **用途**：返回与签署件**同源**的协议正文文件地址，供前端在签署前渲染展示

**入参**：

| 字段 | 类型 | 必填 | 说明 |
|---|---|---|---|
| `biz_type` | int | 否 | `1`=首次签署（默认）、`2`=重签 |
| `psn_name` | string | 否 | 传入则用于「填充预览」（路径 A），应与创建签署时的值一致 |
| `card_no` | string | 否 | 同上；**仅透传给 e签宝生成预览，不落库、不回显、不写日志** |

**成功响应**：

```json
{
  "code": 0,
  "data": {
    "file_url": "https://oss-xxx.aliyuncs.com/esign/tpl/prod/TPLxxxx.pdf?Expires=...&Signature=...",
    "expires_in": 300,
    "agreement_version": "v1",
    "preview_mode": "template_original"
  },
  "msg": "获取成功"
}
```

| 字段 | 说明 |
|---|---|
| `file_url` | **短期签名 URL**（TTL 300 秒），指向 PDF |
| `preview_mode` | `template_filled`（路径 A，已填充）｜`template_original`（路径 B，模板原件）—— 前端据此决定是否显示「变量将填入」提示 |
| `agreement_version` | 当前协议版本（取自 `ESIGN_TPL_VERSION`） |

**失败响应**：

| code | msg | 场景 |
|---|---|---|
| -1 | `协议内容暂不可用，请联系客服` | e签宝接口异常 / 模板未配置 / 自检未通过 |

**安全与性能要求**：

1. **路径 B 必须缓存**：模板原件缓存至 OSS 私有前缀 `esign/tpl/{env}/{template_id}.pdf`，按 `template_id` 命中缓存，避免每次请求都打 e签宝；
2. **路径 A 不缓存**（按用户填充），需评估调用频率与 e签宝计费；建议前端在**用户姓名 / 身份证号填写完成后再请求**，避免边输边调；
3. **`card_no` 仅透传**：不落库、不回显、不写日志（§5.5）；
4. 本接口可被「尚未签署」的用户调用（签署前预览），**不做门禁校验**（否则用户永远看不到协议）；
5. 模板未通过 §3.4.4 自检时，本接口**直接失败**，**不得返回空文件或占位内容**。

### 6.5 回调验签实现（R-02 核心）

```php
/**
 * 校验回调来源（IP 白名单 + HMAC-SHA256 验签）
 * 注意：body 必须使用原始字节流，不能 json_decode 后重新序列化
 *
 * @param array  $headers 归一化小写键名的请求头
 * @param string $rawBody $request->rawBody()
 * @param array  $query   回调地址携带的 query 参数
 */
public function verifyNotify(array $headers, string $rawBody, array $query): bool
{
    // ① IP 白名单
    if (!in_array(getClientIp(), (array)config('esign.notify_ip_whitelist'), true)) {
        Log::warning('e签宝回调来源 IP 不在白名单', ['ip' => getClientIp()]);
        return false;
    }

    // ② HMAC-SHA256 验签
    $timestamp = (string)($headers['x-tsign-open-timestamp'] ?? '');
    $signature = (string)($headers['x-tsign-open-signature'] ?? '');
    if ($timestamp === '' || $signature === '') {
        return false;
    }
    // 时间戳新鲜度窗口（防重放），±5 分钟
    if (abs(time() * 1000 - (int)$timestamp) > 5 * 60 * 1000) {
        return false;
    }

    ksort($query);                                     // query 按 key 字典序
    $data = $timestamp . implode('', array_values($query)) . $rawBody;
    $mySign = hash_hmac('sha256', $data, (string)config('esign.app_secret')); // 小写十六进制

    return hash_equals(strtolower($signature), strtolower($mySign));          // 恒定时间比较
}
```

> 若 V3 版回调不提供签名头，则降级为「IP 白名单 + 收到通知后主动查询 `detail` 核对」双重校验（**不采信通知内容本身作为状态依据**），并以 M1 实测结论为准更新本节。

### 6.6 e签宝接口调用清单

| 步骤 | 接口 | 方法 | 说明 |
|---|---|---|---|
| 1 | `/v3/sign-templates/detail` | GET | 查询流程模板详情，取 `participantId`、`componentKey`、`fileId`（只需查一次，可缓存） |
| 2 | `/v3/sign-flow/create-by-sign-template` | POST | 通过流程模板创建合同拟定与签署流程，返回 `signFlowId` |
| 3 | `/v3/sign-flow/{signFlowId}/sign-url` | POST | 获取签署页面链接，返回 `url` / `shortUrl` |
| 4 | `/v3/sign-flow/{signFlowId}/detail` | GET | 查询流程状态（`signFlowStatus`：`1`=签署中，`2`=已完成），用于对账兜底 |
| 5 | `/v3/sign-flow/{signFlowId}/file-download-url` | GET | 流程结束后下载已签文件（`downloadUrl` 有效期 60 分钟，**异步转存 OSS**） |

> 注：**不再调用**「查询个人认证信息」与「个人认证&授权页面链接」——姓名与证件号已由前端收集，无需探测实名状态或做前置认证。

**关键参数要点（创建流程）**：

| 参数 | 说明 |
|---|---|
| `signTemplateId` | 流程模板 ID |
| `signFlowConfig.signFlowTitle` | 签署任务主题，如「二级分销合作协议 - 张三」（重签加 `- 重签` 后缀便于运营区分） |
| `signFlowConfig.autoStart` | `true`，创建后自动开启 |
| `signFlowConfig.autoFinish` | `true`，全部签完自动结束 |
| `signFlowConfig.signConfig.autoFillAndSubmit` | `true`，跳过填写环节 |
| `signFlowConfig.noticeConfig.noticeTypes` | `"1"` 由 e签宝发短信通知；不传则不通知 |
| `signFlowConfig.notifyUrl` | 回调地址 |
| `signFlowConfig.redirectConfig.redirectUrl` | 签署完成回跳地址 |
| `participants[].participantId` | 来自模板详情 |
| `participants[].psnParticipant.psnAccount` | 个人签署人 **e签宝账号**（手机号或邮箱），**必填**；取值：`users.mobile`，为空或非大陆号码时取 `users.email`（详见 §6.12） |
| `participants[].psnParticipant.psnName` | 个人签署人姓名，**必填**，取前端提交的 `psn_name` |
| `participants[].psnParticipant.psnIDCardNum` | **必传**，取前端提交的 `card_no`（D8 由「不传」改为「必传」） |
| `participants[].orgParticipant.transactor.*` | 企业经办人（平台方，自动签） |
| `components[]` | **4 项按 `componentKey` 填充**（详见下表）；`fileId` 从模板详情读取，签署区控件（`componentType=6`/`11`）不填充 |

**`components[]` 填充明细（对应 §3.4）**：

| `componentKey` | `componentValue` | 来源 |
|---|---|---|
| `trueName` | `psn_name` | 前端提交（姓名） |
| `cardNo` | `card_no` | 前端提交（身份证号） |
| `startDate` | `YYYY-MM-DD` | 后端计算：发起签署当日 |
| `endDate` | `YYYY-MM-DD` | 后端计算：发起签署当日 + 1 年 |

> ⚠️ `componentKey` 必须与模板实际配置一致（大小写敏感），建议在 M1 通过 `GET /v3/sign-templates/detail` 打印实际 `componentKey` 列表核对后再固化代码；缺失项按 §3.4.4 自检拦截。

### 6.7 鉴权与签名（底层，重点）

请求头（Signature 模式）：

```
X-Tsign-Open-App-Id       : <AppId>
X-Tsign-Open-Auth-Mode    : Signature
X-Tsign-Open-Ca-Timestamp : <毫秒时间戳>
X-Tsign-Open-Ca-Signature : Base64(HmacSHA256(appSecret, stringToSign))
Content-MD5               : Base64(MD5(body))
Content-Type              : application/json
Accept                    : */*
```

签名算法：

```
signature = base64(hmac_sha256(appSecret, stringToSign, raw_output=true))
```

`stringToSign` 由 **HTTP Method / Accept / Content-MD5 / Content-Type / 自定义 Header 串 / 相对 URL** 拼接而成。

> ⚠️ **必须按官方《请求签名鉴权方式说明》（`/doc/opendoc/dev-guide3/tggw2e`）与官方 DEMO 校准拼接顺序与大小写**，不要凭经验猜测。

**已知高频坑**：

1. **GET 请求的 `Content-MD5`** 为 `base64(md5(""))` = `1B2M2Y8AsgTpgAmY7PhCfg==`，不能省略或传错；
2. `Accept`、`Content-Type` 的大小写与空格必须与签名时**完全一致**；
3. 时间戳为**毫秒级**，与服务器时间偏差过大会返回 401（需保证 NTP 同步）；
4. 相对 URL 必须**不含 host**，query 是否参与签名以官方文档为准；
5. 建议 PHP 实现：`base64_encode(hash_hmac('sha256', $stringToSign, $appSecret, true))`；
6. HTTP 调用使用 `workerman/http-client`（异步，已具备依赖），**避免同步 curl 阻塞事件循环**。

> **开发第一步（M1）**：写两个沙箱连通性脚本——① 调用 `GET /v3/sign-templates/detail` 打通签名；② 构造回调验签用例打通验签。两者通过后再开发业务代码。

### 6.8 幂等与并发控制

| 环节 | 手段 |
|---|---|
| 创建流程 | `DistributorSignLock::business('sign_' . $uid, ...)`（继承既有 `Locker` 封装）+ 「进行中流程复用」 |
| **流程复用范围（R-12 修正）** | 复用查询**必须同时限定 `biz_type` 与 `env`**：`where uid = ? AND biz_type = ? AND env = 当前环境 AND status IN (0,1)`。否则重签时可能复用残留的 `biz_type=1` 首次流程，导致「重签」实际签的是旧协议 |
| 回调去重 | `esign_notify_log` 唯一键 `sign_flow_id + action + signer_ref`，插入冲突即视为已处理，直接 200 |
| 状态流转 | `markSigned()` 内部幂等（**顺序要求：先判 `bizType === 2`，再判首次签署**，见 §6.9 v2.2 约束 1） |
| 并发更新 | 状态落库使用条件更新（`where status < 2`）+ 事务，避免回调与对账任务互相覆盖 |

> **不使用官方 `eventId`**（官方回调 Body 无此字段）：`signer_ref` 由 `order` / `accountId` 组合生成。

### 6.9 `markSigned()` 重构（R-01 核心，保留 0 元分支）

将现有 `signCommitment()` 的落地逻辑抽取为内部方法，**分支语义逐行保留**，并按 `bizType` 分流：

```php
/**
 * 签署完成后的统一落地（回调 / 对账共用，幂等）
 *
 * @param int    $uid
 * @param string $signFlowId
 * @param int    $bizType 1=首次签署 2=存量重签
 */
public function markSigned(int $uid, string $signFlowId, int $bizType = 1): CHttpResponse
{
    $record = $this->distributorModel->where('uid', $uid)->find();
    if (empty($record)) {
        return res()->fail('尚未购买分销礼包');
    }

    // ============ 分支 A：存量重签（只做签署动作，不动状态机） ============
    if ($bizType === 2) {
        if ((int)$record['resign_status'] === 2) {
            return res()->success('已重新签署分销协议');   // 幂等
        }
        $now = time();
        $record->save([
            'resign_status' => 2,
            'resign_time'   => $now,
            'update_time'   => $now,
        ]);
        $this->writeReadLog($uid, $signFlowId . ':resign');
        // ⚠️ 不推进 status、不调 reconcileAndRegister、不发任何奖励
        return res()->success('重新签署成功');
    }

    // ============ 分支 B：首次签署 ============
    if ((int)$record['status'] >= UserDistributor::STATUS_WAIT_TRAINING) {
        return res()->success('已签署承诺书');             // 幂等
    }

    // ↓↓↓ 0 元分销员未升级态分支：必须保留（防绕过礼包，R8 加固） ↓↓↓
    $signUser = $this->userModel->where('id', $uid)
        ->field('level_v,is_zero_distributor')->find();
    $isZeroSign = (int)($signUser['is_zero_distributor'] ?? 0) === 1
        && (int)($signUser['level_v'] ?? 0) === 0;
    if ($isZeroSign && (int)$record['zero_signed'] === 1) {
        return res()->success('已签署承诺书');             // 幂等
    }

    // 写 document_read_log(type=4)：存在则 update，否则 insert（保持原语义）
    $this->writeReadLog($uid, $signFlowId);

    if ($isZeroSign) {
        // 0 元阶段签署：仅标记签署（status 保持 1），等待购礼包落位后转「待培训」
        $record->save([
            'zero_signed' => 1,
            'sign_time'   => time(),
            'update_time' => time(),
        ]);
        return res()->success('签署成功');
    }

    // 正式：推进「待培训」
    $record->save([
        'status'      => UserDistributor::STATUS_WAIT_TRAINING,
        'sign_time'   => time(),
        'update_time' => time(),
    ]);

    // 白名单用户：若后续已无未跳过步骤，自动完成注册（逻辑完全不变）
    $this->reconcileAndRegister($uid);

    return res()->success('签署成功');
}
```

**`writeReadLog()`（从原 `signCommitment` 抽取，语义不变）**：

```php
private function writeReadLog(int $uid, string $ext = ''): void
{
    $now = msectime();
    $exists = $this->documentModel
        ->where('uid', $uid)
        ->where('document_type', DocumentReadLog::TYPE_DISTRIBUTION_COMMITMENT)
        ->find();
    if ($exists) {
        $exists->save(['update_time' => $now, 'ext' => $ext]);
    } else {
        $this->documentModel->insert([
            'uid'           => $uid,
            'document_type' => DocumentReadLog::TYPE_DISTRIBUTION_COMMITMENT,
            'status'        => 1,
            'ext'           => $ext,
            'create_time'   => $now,
            'update_time'   => $now,
        ]);
    }
}
```

> 现有 `signCommitment()` 原实现见 `app/api/service/distributor/DistributorService.php#L432-L497`，重构必须逐行对齐其语义（含 `isZeroSign` 判定、`zero_signed` 幂等出口、`document_read_log` 的 upsert 行为、`reconcileAndRegister` 收口）。
>
> **v2.2 追加约束（二次审查）**：
>
> 1. **`bizType` 优先级必须高于 `status`**：入口处**先**判 `bizType === 2`，**再**做首次签署的 `status >= STATUS_WAIT_TRAINING` 幂等判断。顺序颠倒会让 0 元用户的重签请求走进首次分支并被幂等吞掉（**I-02 根因**）；
> 2. **沙箱守卫**：方法首行做 `env=sandbox` 判定，命中则**整体跳过所有写入**并直接返回成功（§6.13）；
> 3. **重签不得覆盖首次留痕（R-17）**：`writeReadLog()` 在 `bizType === 2` 时**不覆盖已有 `ext`**（保留首次 `sign_flow_id`），重签流程 ID 由 `esign_sign_flow(biz_type=2)` 承担留痕，避免 `document_read_log` 反复 upsert 导致首次签署的流程 ID 丢失。
> 4. **0 元落位兜底保护（D13 新增）**：正式签署分支在推进 `status` **之前**，必须先判断：
>
>    ```php
>    if ((int)$record['zero_signed'] === 1
>        && (int)$record['status'] === UserDistributor::STATUS_WAIT_SIGN) {
>        // 异常态：0 元已签 + 已购礼包 + 落位逻辑未执行（settleZeroDistributorAfterFall 未跑到）
>        // ❌ 禁止直接 status = STATUS_WAIT_TRAINING
>        // ✅ 应：① setErrLog 留痕告警；② 触发落位补偿（保证级别兑现）；
>        //        ③ 返回「已签署承诺书」（幂等语义）
>    }
>    ```
>
>    原因：`status 1→2` 在「先签后购」路径中本应由 `CheckBonus::settleZeroDistributorAfterFall()` 驱动，该方法**同时承担级别兑现**（老板判定 + 写 `user_upgrade`）。若签署链路抢先置 `status=2`，落位逻辑的 `status === STATUS_WAIT_SIGN` 前置条件即不再成立，**用户会永久丢失晋级结果**。
>    建议实现：将 `settleZeroDistributorAfterFall()` 抽为公共服务（如 `ZeroDistributorService::settleAfterFall()`）供签署链路与队列共用，避免逻辑复制漂移。

### 6.9.1 身份信息落库与校正（D8 新增）

`markSigned()` 只负责状态机落地；身份信息（姓名 / 身份证号）的落库由 `DistributorSignService::persistIdentity()` 承担，**在发起签署时立即写入**：

```php
/**
 * 签署人身份信息落库（发起签署时调用）
 * - true_name：明文；仅当为空时写入（重签时允许以本次为准更正）
 * - card_no  ：AES-256-GCM 密文；仅当为空时写入（重签时允许以本次为准更正）
 * - 加密失败必须抛错，禁止降级为明文写入
 */
private function persistIdentity(int $uid, string $psnName, string $cardNo): void
{
    $user = $this->userModel->where('id', $uid)->field('id,true_name,card_no')->find();
    if (empty($user)) {
        throw new \RuntimeException('用户不存在: ' . $uid);
    }

    $update = [];
    if ((string)($user['true_name'] ?? '') === '') {
        $update['true_name'] = $psnName;
    }
    if ((string)($user['card_no'] ?? '') === '') {
        $update['card_no'] = CryptoService::encrypt($cardNo);   // 密文写入
    }

    if ($update !== []) {
        $this->userModel->where('id', $uid)->save($update);
    }
}
```

**写入 / 覆盖规则**：

| 场景 | `true_name` | `card_no` |
|---|---|---|
| 首次签署（库中为空） | 写入 `psn_name` | 加密写入 `card_no` |
| 首次签署（库中已有值，值相同） | 不动 | 不动 |
| **重签**（库中已有值，且与本次提交**不一致**） | 以本次为准更新，并写审计日志 | 以本次为准更新（加密），并写审计日志 |
| 回调核验（e签宝返回实名信息） | 若与库中不一致 → 以核验值校正并记日志 | 仅做一致性校验，**不一致只记告警日志，不自动覆盖** |

**强制约束**：

1. 加密失败（`CRYPTO_KEY` 缺失 / 异常）→ **直接抛错，禁止明文落库**（对应 §6.4.1 失败响应 `身份证号加密失败`）；
2. 任何日志、异常堆栈、调试输出**不得包含 `card_no` 明文**；
3. 查询 `users` 时必须 `field()` 显式列字段，禁止 `SELECT *`（参照 `CourseAdminService` 裁剪 `card_no` 的既有做法）。

### 6.10 回调处理器与异步归档（R-04）

```php
// EsignNotifyController::notify
$rawBody = $request->rawBody();
$headers = array_change_key_case($request->header(), CASE_LOWER);

// ① 验签（不通过直接 403，且不落业务表）
if (!$this->esignService->verifyNotify($headers, $rawBody, $request->get())) {
    return response('forbidden', 403);
}

$data = json_decode($rawBody, true) ?: [];

// ② 幂等落 esign_notify_log（唯一键冲突即视为已处理，直接 200）
// ③ 校验 env：沙箱回调不得修改生产数据
// ④ 状态流转（仅 DB 操作，快）：markSigned(uid, signFlowId, bizType)
// ⑤ 投递异步归档
Redis::send('esign-archive-queue', ['sign_flow_id' => $signFlowId, 'env' => $env]);

return json(['code' => 0]);
```

**归档消费者** `app/queue/redis/fast/EsignFileArchive.php`：

| 项 | 值 |
|---|---|
| 队列名 | `esign-archive-queue` |
| 消费者目录 | `app/queue/redis/fast`（已在 `config/plugin/webman/redis-queue/process.php` 注册） |
| 职责 | 调 `file-download-url` → 下载 PDF → `AliyunOssService::putObject()` 转存至**私有前缀** `esign/{env}/{yyyy}/{MM}/{sign_flow_id}.pdf` → 回写 **`esign_sign_flow.file_object`（objectKey，非 URL）** |
| **安全约束** | **禁止调用 `AliyunOssService::publicUrl()`**；只写 objectKey，签名 URL 由 §6.4.4 接口按需生成（§8.5） |
| 重试 | 依赖 `redis-queue` 的 `max_attempts=5` / `retry_seconds=5` |

> ⚠️ 不要使用 `QueueService::send()`——其内部会经过 `TaskService::checkSettleStatus($code)` 业务结算闸门，新队列 code 未登记会被拦截。本模块直接使用 `Webman\RedisQueue\Redis::send()`。

### 6.11 对账兜底任务

| 项 | 值 |
|---|---|
| **调度机制（R-13 修正）** | **复用工程既有定时任务体系**：在 `system_settlement` 表登记 `type=1` 任务（`code = esign_reconcile`），由 `process\Task` → `TaskService::addCrontab()` 注册（见 `app/common/service/TaskService.php`、`process/Task.php`）。**不要另建 `app/command` 脚本**（依赖外部 crontab 调度，且后台无法开关） |
| 频率 | 每 5 分钟（`settle_type=1, settle_space=5`；后台可调频率、可停用） |
| **扫描条件（R-14 修正）** | `status IN (0,1)` AND `env = 当前环境` AND `last_check_time < now - 300` |
| **扫描后必做（R-14 修正）** | 无论对账结果如何，**都更新 `last_check_time = now`** —— 原设计用 `update_time` 判定却不刷新，同一批记录会被每 5 分钟重复扫描 |
| 对账动作 | 调 `/v3/sign-flow/{id}/detail` → 修正 `status` / `finish_time`；若已结束则补触发 `markSigned()` 与归档投递 |
| 保护 | 单次处理量上限（如 200 条，按 `last_check_time` 升序取），异常 `setErrLog` 告警；已结束但 `file_object` 为空的记录补投归档队列 |

### 6.12 签署人账号（`psnAccount`）取值规则

`psnAccount` 是 e签宝的**签署人账号标识**（支持手机号 / 邮箱 / e签宝账号 ID），用于「发起签署」时指定签署方，并与该账号的实名信息做匹配。

**取值优先级**：

| 优先级 | 取值 | 判定条件 | `signer_account_type` |
|---|---|---|---|
| 1 | `users.mobile` | 非空 **且** 为可用手机号（见下） | `1` = 手机号 |
| 2 | `users.email` | 手机不可用时兜底；需通过邮箱格式校验 | `2` = 邮箱 |
| — | 无可用值 | 两者皆不可用 → **拒绝发起**，返回「请先绑定手机号或邮箱后再签署」 | — |

**「手机号可用」的判定（重要）**：

`users` 表带 `mobile_area`（国家区号，`varchar(6)`），说明 `mobile` **可能是境外号码**；而 e签宝 `psnAccount` 手机号一般要求**中国大陆 11 位号码**（不含 `+86` / 区号前缀）。因此不能只判非空：

```php
/**
 * 选取 e签宝签署人账号（psnAccount）
 *
 * @param array $user 需含 mobile / mobile_area / email
 * @return array{account:string,type:int}  type: 1=手机号 2=邮箱
 */
private function resolveSignerAccount(array $user): array
{
    $mobile = trim((string)($user['mobile'] ?? ''));
    $area   = trim((string)($user['mobile_area'] ?? ''));

    // ① 手机号：区号须为空或中国（+86 / 86 / 0086），且号码为大陆 11 位
    $areaIsCn = in_array($area, ['', '+86', '86', '0086'], true);
    if ($mobile !== '' && $areaIsCn && preg_match('/^1[3-9]\d{9}$/', $mobile)) {
        return ['account' => $mobile, 'type' => 1];
    }

    // ② 邮箱兜底
    $email = trim((string)($user['email'] ?? ''));
    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['account' => $email, 'type' => 2];
    }

    // ③ 无可用账号：拒绝发起，不产生「空账号」脏流程
    throw new AppException('请先绑定手机号或邮箱后再签署');
}
```

**与通知配置的联动（D10：已定稿）**：

| `signer_account_type` | `signFlowConfig.noticeConfig.noticeTypes` |
|---|---|
| `1`（手机号） | **短信通知**，现状不变 |
| `2`（邮箱） | **邮件通知** |

> **D10 结论**：邮箱作为 `psnAccount` 时**必须选择「邮件通知」**，否则用户收不到任何签署提醒。`noticeTypes` 的**具体取值以 e签宝 V3 官方文档为准**（如短信/邮件分别对应何值），**M1 阶段实测确认，不得凭经验写死**；若官方对邮箱账号另有约定机制，一律按官方文档处理。
> **实现要求**：`EsignService` 根据 `signer_account_type` **动态生成** `noticeTypes`，**禁止硬编码单一取值**；两种账号类型的通知可达性均需在沙箱各验证一次（M7 联调项）。

**留痕**：`esign_sign_flow` 落库实际使用的账号与类型（`signer_account` + `signer_account_type`），便于运营排查「为什么这个用户没收到短信」。

**其它注意**：

1. 邮箱作为账号时，用户在 e签宝签署页仍会走实名认证（填身份证号 + 人脸），与 `psnName` / `psnIDCardNum` 做匹配，链路一致；
2. `psnAccount` **不等于** `operator.psnAccount`：取签署链接接口（`sign-url`）的 `operator` 为发起方视角，与本规则无关，不要混用；
3. 手机号/邮箱后续变更只影响**新建流程**；历史流程按 `signer_account` 留痕可回溯；
4. 本规则与 `psnName` / `psnIDCardNum` 相互独立：账号只是「用哪个 e签宝账号签」，姓名与证件号是「实名身份」，两者都需要。

### 6.13 沙箱环境业务落库隔离（I-04 修复）

**问题**：D4 要求支持沙箱测试，但 `env` 字段只落在 `esign_sign_flow` / `esign_notify_log`；**业务落库没有 env 保护**。若沙箱联调连接的是生产库，测试数据会污染真实用户的身份信息与入驻状态机。

**修复设计**：以 `config('esign.env')` 为唯一开关，在**三个落库点**统一拦截：

| # | 落库点 | `env = sandbox` 时的行为 |
|---|---|---|
| 1 | `DistributorSignService::persistIdentity()` | **完全跳过**，不写 `users.true_name` / `users.card_no` |
| 2 | `DistributorService::markSigned()` | **完全跳过状态机与重签标记**，不写 `user_distributor.status` / `zero_signed` / `resign_status` / `sign_time` / `resign_time` |
| 3 | `DistributorService::writeReadLog()` | **完全跳过**，不写 `document_read_log` |

**只落 `esign_sign_flow`（`env='sandbox'`）** 用于链路验证与留痕；后台签署记录列表**默认过滤 `env='prod'`**，沙箱记录需显式切换查看。

**双保险：沙箱测试 uid 白名单**

```php
// config/esign.php 追加
'sandbox_test_uids' => array_filter(array_map('intval',
    explode(',', (string)env('ESIGN_SANDBOX_TEST_UIDS', ''))
)),
```

```php
/**
 * 沙箱环境下的发起准入（双保险）
 * 目的：即使沙箱环境误连生产库，影响也仅限白名单内的测试账号
 */
private function assertSandboxAllowance(int $uid): void
{
    if (config('esign.env') !== 'sandbox') {
        return; // 生产环境不限制
    }
    $allow = (array)config('esign.sandbox_test_uids', []);
    if ($allow === [] || !in_array($uid, $allow, true)) {
        throw new AppException('沙箱环境仅允许测试账号发起签署');
    }
}
```

**生产环境启动自检**（补充 §6.1 环境隔离约束）：

| 检查项 | 处理 |
|---|---|
| `ESIGN_ENV=prod` 且 `host` 含 `sml` | **拒绝启动** |
| `ESIGN_ENV=sandbox` 且 `sandbox_test_uids` 为空 | **拒绝启动**（避免误放行全量用户） |
| `ESIGN_ENV=sandbox` 且库中存在 `env='prod'` 的进行中流程 | 仅告警，不阻断 |

> **验收**（对应 §15.2-25）：沙箱环境用非白名单 uid 发起 → 被拒绝；用白名单 uid 发起 → 全链路可走通，但 `users` / `user_distributor` / `document_read_log` **无任何写入**。

---

## 7. 前端方案（App + H5，D2 不含小程序）

### 7.1 改动点清单

| 文件 | 改动内容 |
|---|---|
| `api/index.js` | 新增 `distributorSignCreate: "/distributor/sign/create"`、`distributorSignStatus: "/distributor/sign/status"`、**`distributorSignFile: "/distributor/sign/file"`（v2.3）**、**`distributorAgreementPreview: "/distributor/agreement/preview"`（v2.4）** |
| `pages/my/my.vue` | 弹窗内**新增「真实姓名」+「身份证号」输入框**与隐私政策授权勾选；`confirmPromise()` 改为「带 `psn_name` + `card_no` + `client_type` 调创建接口 → 打开签署链接 → 轮询状态」；`onShow` 补一次状态校验；**正文加载状态与异常处理（§7.6）**；**已签署后按钮替换为「查看已签协议」（§7.7.1）** |
| 账号设置页（`pages/my/setting/*`，以实际路径为准） | **新增账号绑定引导（R-19）**：`account_ready = false` 时，弹窗除置灰按钮外需提供「去绑定手机号 / 邮箱」跳转入口。工程侧已支持邮箱/手机号注册（`RegisterService::uMobile()/uEmail()` 均为条件写入），故"两者皆无"是真实场景，必须给出路而非仅拒绝 |
| `pages/my/distributor/protocol.vue` | 已签署后增加「查看已签协议」入口（**调 `/distributor/sign/file` 换签名 URL 后打开**，非直接用 `file_url`）；页面底部已签署 → 「查看已签 PDF」，未签署 → 「去签署」（§7.7） |
| `pages/my/distributor/*` | **新增存量重签引导**：顶部横幅 + 进入弹窗 + 敏感操作拦截（见 §10.5） |
| **分销中心 · 我的协议入口（v2.3）** | **新增「我的协议」菜单项**：已签显示「查看已签协议」，未签显示「暂无已签署协议」（§7.7.1） |
| **PDF 渲染能力（v2.4 新增）** | H5 引入 **`pdf.js`**（弹窗内嵌渲染）；App 使用 **`web-view` 或原生 PDF 组件**；均需暴露「渲染完成 / 失败」事件以驱动按钮置灰（§7.6.2~3） |
| `utils/esign.js` | **新增**：`openSignUrl()`（跨端打开签署链接）+ **`openSignedFile()`（跨端打开已签 PDF，v2.3）**；App / H5 两分支 |
| `manifest.json` | 配置 **App Scheme**（用于 e签宝签署完成后回跳 App） |

> D2 确认不含微信小程序，因此**不新增** `signWebview.vue`、**不需要**微信业务域名配置与 `pages.json` web-view 页注册。

### 7.2 跨端打开签署链接

```js
// utils/esign.js
export function openSignUrl(url) {
  // #ifdef APP-PLUS
  // 系统浏览器：人脸/活体识别最稳定，避免 web-view 权限与 UA 限制
  plus.runtime.openURL(url);
  // #endif

  // #ifdef H5
  window.location.href = url;
  // #endif
}
```

**说明**：

- **App 端优先系统浏览器**：e签宝 H5 实名认证 / 人脸活体在 web-view 内常受摄像头权限与 UA 限制，系统浏览器成功率最高；
- **回跳地址必须按端生成（R-16 修正）**：前端调 `sign/create` 时**必须带 `client_type`**（`app` / `h5`），后端据此设置 `signFlowConfig.redirectConfig.redirectUrl`：
  - `app` → App Scheme（如 `yourapp://esign/callback`），需在 `manifest.json` 注册，**并在 e签宝控制台登记该 Scheme**；
  - `h5` → H5 分销中心页面 URL；
  - ⚠️ e签宝侧通常只允许**已登记的重定向地址**，请在 M0 阶段把**两类地址一并报备**，避免生产期才发现 App 回跳失败；
- **H5 端**直接跳转，`redirectUrl` 指回 H5 分销中心页面；
- 无论哪端，**回到 App/H5 后都必须靠轮询确认结果**，不能依赖跳转回传。

### 7.3 轮询策略（配合 `status=0` 就绪重试）

```
点「同意并签署」
  → POST /sign/create { psn_name }
    ├ status=1（有链接）→ 打开签署页 → 每 10s 轮询 /sign/status
    └ status=0（创建中）→ 1s 退避重试 create（上限 8 次）→ 有链接后同上
轮询：
  ├ signed=true（首次）/ resigned=true（重签） → 关弹窗、Toast、刷新状态
  ├ 页面 onShow 触发 → 立即补查一次（覆盖用户从浏览器返回的场景）
  └ 3 分钟仍未完成 → 停止轮询，提示「如已完成签署请稍后刷新」
                      +「继续签署」按钮（重调 create，后端复用 signFlowId 返回新链接）
```

### 7.4 弹窗结构（首次签署）

```
┌ 阅读并签署承诺书                       ×
├ 协议正文（PDF 渲染，来源 e签宝模板 → §7.6）                     ← v2.4 变更（D15）
├ ★ 真实姓名    [ 请填写与身份证一致的真实姓名 ]                  ← 新增
├ ★ 身份证号    [ 请填写 18 位身份证号 ]                          ← 新增（v2.1 / D8）
├ ☑ 我已阅读并同意《二级分销合作协议》《二级分销平台公示管理规则》
├ ☑ 我已阅读并同意《用户隐私政策》，授权平台为电子合同签署采集以上身份信息   ← 新增（v2.1，合规要求）
└ [ 同意并签署 ]
```

- **协议正文改由 e签宝模板提供**（PDF 渲染，见 §7.6）；原 `articleText(id=5)` 富文本**不再作为正文来源**（D15），若保留仅作「要点解读」；
- **新增「真实姓名」输入框**（放在正文与复选框之间）：
  - 后端返回的 `true_name` 有值 → **预填**，老用户可直接提交；
  - 为空 → placeholder「请填写与身份证一致的真实姓名」，提交前做非空 + 格式校验（2~20 位，中文 / `·` / 字母）；
- **新增「身份证号」输入框**（v2.1）：
  - `type="idcard"`（唤起数字+字母键盘）、`maxlength=18`、**不做本地缓存**（不写 `localStorage`/`uni.setStorage`）；
  - placeholder「请填写 18 位身份证号」，提交前做非空 + 格式校验（18 位，末位数字或 `X`）；
  - **不回填历史值**：库中已有 `card_no` 时**不返回明文**，重签时需用户重新完整输入（安全优先）；
  - 输入框旁展示合规提示：「身份证号仅用于电子合同签署实名认证，加密存储（详见《用户隐私政策》）」；
- **新增隐私政策授权勾选**（v2.1，对应 §5.5 第 7 条）：未勾选时「同意并签署」按钮置灰；
- 勾选后按钮文案改为「同意并签署」；
- 点击后带 `psn_name` + `card_no` 一次性发起签署并跳转签署页。

**重签场景**：同一弹窗，标题改为「重新签署分销协议」、按钮改为「同意并重新签署」、新增提示「平台已更新分销协议，请重新签署以继续使用分销权益」；姓名可预填，**身份证号需重新输入**。

**预填数据来源**：在 `GET /api/distributor/status` 响应中增加 `true_name`、`has_card_no`（布尔，**仅表示是否已留存，不返回号码本身**）、`need_resign`、`resign_status` 字段（或复用 `/api/user/info`）。

> **安全约束**：`card_no` 明文**绝不下发到前端**（列表、详情、预填一律不回显）；接口响应中如需展示一律返回脱敏值（§5.5）。

**账号前置校验（D9 联动）**：前端打开弹窗时先校验账号可用性——若用户**既无可用手机号也无有效邮箱**，直接提示「请先绑定手机号或邮箱后再签署」并置灰「同意并签署」按钮，避免用户填完身份信息后才被后端拒绝；`GET /api/distributor/status` 可一并返回账号可用性标识（不发回手机号/邮箱原值）。

### 7.5 协议文本单一事实来源（R-05，**D15 定稿：彻底消除双源**）

**v2.4 变更（D15）**：前端展示的协议正文**改为直接取 e签宝模板内容**，因此 `articleText(id=5/7/6)` 富文本**不再作为协议正文来源**——「双源漂移」风险（R-05）从根上消除。

| 角色 | 来源 | 说明 |
|---|---|---|
| **协议正文（展示）** | **e签宝模板** | 与签署件同源，见 §6.4.5、§7.6 |
| **协议正文（签署）** | **e签宝模板** | 同一份模板、同一填充值 |
| `articleText(id=5/7/6)` | **降级为「协议要点解读」（可选保留）** | 若运营需要一份便于阅读的白话说明，可作为补充材料，但**必须显著标注「本文为要点说明，正式协议以签署件为准」**，且**不得**出现在签署确认区 |

**约束（硬性）**：

1. **e签宝模板为唯一事实来源**，一切「协议内容」以模板为准；
2. 运营变更协议 = **只改 e签宝模板**，改完必须点后台「刷新模板缓存」（§3.4.4），**不再需要同步富文本**；
3. 每次变更同步提升 `ESIGN_TPL_VERSION`（写入 `esign_sign_flow.template_version`），作为「哪位用户签的是哪一版」的追溯依据；
4. 变更记录留存变更人 / 时间 / 变更前后版本号（写入 `docs/协议文本变更SOP.md`，M0 产出）；
5. 若保留 `articleText` 作为要点解读，其内容**不得**与模板条款冲突；冲突时一律以模板为准。

### 7.6 协议正文获取与展示（v2.3 需求 1 ｜ **v2.4 按 D15 重写**）

> **v2.4 变更（D15）**：协议正文改为**由 e签宝模板提供**（与签署件同源），以下内容已重写。原「复用 `GET /api/article/text` 富文本」的方案**已作废**。

#### 7.6.1 接口交互方式（**新增接口**）

| 项 | 内容 |
|---|---|
| 接口 | **`GET /api/distributor/agreement/preview`**（**新增**；鉴权：是） |
| 用途 | 返回与签署件**同源**的协议正文文件地址，供前端渲染展示 |
| 入参 | `biz_type`（`1`=首次 / `2`=重签，默认 1）；`psn_name`、`card_no`（**可选**，传入则用于「填充预览」，见下方路径 A） |
| 响应 | `{ code:0, data:{ file_url, expires_in, agreement_version, preview_mode } }`，契约详见 **§6.4.5** |

**为什么不再用 `articleText`**：富文本与 e签宝模板是**两套渲染**，条款文字、版式、顺序均可能漂移；D15 要求「与签署内容完全一致」，故必须改用模板来源。

**两条实现路径（M1 实测确定，均不得回退富文本）**：

| 路径 | 做法 | 一致性强度 | 前置条件 |
|---|---|---|---|
| **A. 模板填充预览（优先）** | 调 e签宝「模板 + 填充值生成文件」能力，使用与签署**完全相同的 `signTemplateId` 与 `components` 值**生成 PDF | **最高**：渲染引擎、模板、填充值全同；差异仅在于无签名 / 无签署时间 / 无数字证书 | 需 e签宝提供该能力（**M1 必须确认接口名、调用限制与计费**） |
| **B. 模板原件（兜底）** | 经 `GET /v3/sign-templates/detail` 取模板 `fileId` → 下载模板 PDF 原件（变量为空） | **模板级一致**：条款文字与版式 100% 同源，仅变量位置空白 | 需确认模板原件可下载 |

> **决策规则**：M1 若确认路径 A 可用 → 采用 A；否则采用 B。**两条路径都不允许回退到 `articleText` 富文本。**

**缓存策略**：路径 B 的模板原件在首次拉取后**缓存至我方 OSS 私有前缀**（`esign/tpl/{env}/{template_id}.pdf`），前端统一经我方签名 URL 展示（复用 §8.5 能力）；运营改模板后由后台「刷新模板缓存」重新拉取（§3.4.4）。路径 A 因按用户填充，**不缓存、实时调用**。

#### 7.6.2 展示位置与渲染方式

协议正文由富文本**改为 PDF**，前端渲染方式随之变化：

| 位置 | 内容 | 渲染方式 |
|---|---|---|
| 合规承诺书弹窗（`pages/my/my.vue`） | 协议正文预览 | **App**：`web-view` 或系统组件内嵌 PDF 渲染；**H5**：`<iframe>` / `pdf.js` 嵌入（推荐 pdf.js，可控渲染与加载态）。**必须位于签署按钮之上** |
| 协议详情页（`pages/my/distributor/protocol.vue`） | 完整协议 | 同上，提供「全屏查看 / 下载」入口 |
| 已签署协议查看 | 已签 PDF | 见 §7.7（走系统浏览器 / 新标签，**不复用弹窗内渲染**） |

> ⚠️ **新增前端能力**：需引入 PDF 渲染方案（推荐 `pdf.js`，或 App 端原生 PDF 组件）。这是 D15 带来的**新增前端工作量**（已计入 §14 M6）。
> ⚠️ 若最终采用路径 B（模板原件），弹窗内可在变量位置以浮层提示「此处将填入您填写的姓名 / 身份证号 / 有效期」，**但提示必须在视觉上与协议正文区分**（避免用户误以为正文即含其信息）。

#### 7.6.3 加载状态

| 阶段 | 表现 |
|---|---|
| 请求中 | 正文区域显示**骨架屏 / loading**（不得显示空白，避免用户误判为「协议无内容」） |
| 请求成功 | **PDF 渲染完成**（pdf.js 渲染完成回调 / 内嵌组件 onLoad）后，才认为"正文已就绪"；在此之前**「同意并签署」保持置灰** |
| 加载超时 / 连续失败 | 3 次失败后显示「协议加载失败」+ **「重新加载」按钮**；按钮保持置灰 |
| 本地缓存 | 允许缓存**协议文件**（优先级：文件下载缓存 > 不缓存），缓存 key 必须含 `template_version`；**签署前必须校验版本号与后端一致**，防止阅读了旧版协议仍可签署 |

> ⚠️ **强制约束**：正文**未成功加载 → 禁止签署**。用户在未阅读协议的情况下签署，会对「知情同意」的法律效力构成瑕疵。

#### 7.6.4 异常处理

| 异常 | 处理 |
|---|---|
| 网络异常 / 请求失败 | 错误占位 + 「重试」；**按钮置灰** |
| `code != 0` | 「协议内容暂不可用，请联系客服」；**按钮置灰**，并上报监控 |
| `file_url` 为空 / 文件 0 字节 / PDF 渲染失败 | 视为异常，同上；**按钮置灰**（不得"空白协议也可签"） |
| 签名 URL 过期（打开即 403） | 重新调 `agreement/preview` 换新 URL 后重试（**不缓存 URL**） |
| 缓存版本与后端 `template_version` 不一致 | 以**后端**为准，强制重新拉取后才允许签署（呼应 §7.5 单一事实来源） |
| 路径 A 下 e签宝生成失败 | 降级为**路径 B（模板原件）**展示，并在界面标注「变量将以您填写的信息填入」；两条路径均失败才报错置灰 |

### 7.7 已签署协议查看（v2.3 需求 2）

#### 7.7.1 入口

| 入口 | 位置 | 展示条件 |
|---|---|---|
| 分销中心 · 「我的协议」 | 分销中心页（`pages/my/distributor/*`）菜单项 | 已签署（`sign_status=2` / `has_file=true`）时显示；否则显示「暂无已签署协议」 |
| 承诺书弹窗 | 已签署后再打开弹窗 | 原「同意并签署」按钮替换为「查看已签协议」 |
| `protocol.vue` | 页面底部 | 已签署 → 「查看已签 PDF」；未签署 → 「去签署」 |

#### 7.7.2 跳转方式

```
点「查看已签协议」
  → GET /api/distributor/sign/file            （鉴权；见 §6.4.4）
    ├ 成功 → 拿到 5 分钟有效的签名 URL
    │   ├ App ：plus.runtime.openURL(url) → 系统浏览器 / 系统 PDF 查看器
    │   └ H5  ：window.open(url, '_blank')（新标签页；被拦截时降级 location.href）
    └ 失败 → 见 7.7.4
```

**跨端封装**（扩展 §7.2 的 `utils/esign.js`，新增 `openSignedFile()`）：

```js
// utils/esign.js
export function openSignedFile(url) {
  // #ifdef APP-PLUS
  plus.runtime.openURL(url);            // 系统浏览器 / PDF 查看器
  // #endif
  // #ifdef H5
  const w = window.open(url, '_blank');
  if (!w) window.location.href = url;    // 弹窗被拦截时降级
  // #endif
}
```

> **不做 App 内置 PDF 预览**：签名 URL 为短期一次性链接，内置 web-view 会增加下载器复杂度且无法复用系统能力；若后续要求「App 内直接看」，再评估 `uni.downloadFile` + 原生预览。

#### 7.7.3 查看权限

| 角色 | 权限 | 说明 |
|---|---|---|
| **签署人本人** | ✅ 查看 / 下载**自己**的已签协议 | 经 `uid` 归属校验（§6.4.4） |
| 其他普通用户 | ❌ 不可查看 | 越权返回与「不存在」**完全相同**的提示，防枚举探测 |
| 运营 / 客服（后台） | ⚠️ 需**独立权限码**，且每次查看**写审计日志** | 敏感度等同身份证号明文查看（§5.5 第 3 条、§11） |
| 未登录 | ❌ 不可查看 | 由 `ApiTokenCheck` 拦截 |

#### 7.7.4 异常处理

| 异常 | 处理 |
|---|---|
| 无已签记录 | 文案「暂无已签署协议」；入口不展示或置灰 |
| 归档未完成（返回「协议文件生成中」） | 提示 + 「重试」按钮；**不阻塞**其它功能 |
| 签名 URL 过期（打开后 403） | 前端**不缓存 URL**，每次点击都重新调接口换新；`expires_in` 仅用于提示文案 |
| 接口失败 | Toast「获取失败，请重试」，入口保留可再次点击 |

> ⚠️ **禁止把签名 URL 写入本地缓存 / 日志 / 埋点参数**：URL 本身即访问凭证，缓存会让"5 分钟有效期"形同虚设。

---

## 8. 数据库设计

### 8.1 新增表 `esign_sign_flow`

```sql
CREATE TABLE `esign_sign_flow` (
  `id`               int unsigned NOT NULL AUTO_INCREMENT,
  `uid`              int unsigned NOT NULL COMMENT '用户ID',
  `biz_type`         tinyint NOT NULL DEFAULT 1 COMMENT '业务类型：1=分销协议首次签署 2=分销协议重签',
  `env`              varchar(16) NOT NULL DEFAULT 'prod' COMMENT '环境：sandbox/prod（沙箱与生产数据隔离）',
  `sign_flow_id`     varchar(64)  NOT NULL COMMENT 'e签宝签署流程ID',
  `template_id`      varchar(64)  NOT NULL DEFAULT '' COMMENT '流程模板ID（留档）',
  `template_version` varchar(32)  NOT NULL DEFAULT '' COMMENT '协议版本号（留档，支撑版本追溯）',
  `signer_account`   varchar(64)  NOT NULL DEFAULT '' COMMENT '签署人 e签宝账号（手机号或邮箱，取值见 §6.12）',
  `signer_account_type` tinyint NOT NULL DEFAULT 0 COMMENT '签署账号类型：0未知 1=手机号 2=邮箱',
  `signer_name`      varchar(64)  NOT NULL DEFAULT '' COMMENT '签署人姓名（以 e签宝核验结果回写）',
  `status`           tinyint NOT NULL DEFAULT 0 COMMENT '0创建中1签署中2已完成3已过期4已撤销5失败',
  `short_url`        varchar(255) NOT NULL DEFAULT '' COMMENT '短签署链接（不持久化长链接）',
  `file_object`      varchar(255) NOT NULL DEFAULT '' COMMENT '已签署文件 OSS objectKey（私有读；对外仅下发短期签名 URL，禁止公开 URL）',
  `create_time`      int unsigned NOT NULL DEFAULT 0,
  `update_time`      int unsigned NOT NULL DEFAULT 0,
  `finish_time`      int unsigned NOT NULL DEFAULT 0,
  `last_check_time`  int unsigned NOT NULL DEFAULT 0 COMMENT '对账任务最近一次查询时间（R-14，扫描后必刷新）',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_sign_flow_id` (`sign_flow_id`),
  KEY `idx_uid_biz_env` (`uid`,`biz_type`,`env`),
  KEY `idx_status_env_check` (`status`,`env`,`last_check_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='e签宝签署流程记录';
```

> 相比 v1.1：新增 `biz_type`（重签）/ `env`（沙箱隔离）/ `signer_name` / `template_version`；**不持久化 `sign_url`**（含敏感 token）与 `notify_raw`（改存独立流水表）。

### 8.2 新增表 `esign_notify_log`（幂等 + 留痕）

```sql
CREATE TABLE `esign_notify_log` (
  `id`           bigint unsigned NOT NULL AUTO_INCREMENT,
  `sign_flow_id` varchar(64) NOT NULL COMMENT '签署流程ID',
  `action`       varchar(64) NOT NULL COMMENT '事件类型',
  `signer_ref`   varchar(64) NOT NULL DEFAULT '' COMMENT 'order/accountId 组合，区分签署方',
  `env`          varchar(16) NOT NULL DEFAULT 'prod' COMMENT '环境',
  `verify_ok`    tinyint NOT NULL DEFAULT 0 COMMENT '验签是否通过',
  `raw`          text NULL COMMENT '回调原文',
  `create_time`  int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_dedup` (`sign_flow_id`,`action`,`signer_ref`),
  KEY `idx_create_time` (`create_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='e签宝回调流水（幂等+留痕）';
```

### 8.3 既有表变更

```sql
-- ① 存量重签标记（D3）
ALTER TABLE `user_distributor`
  ADD COLUMN `resign_status` tinyint NOT NULL DEFAULT 0
      COMMENT '重签状态：0=不涉及 1=待重签 2=已重签',
  ADD COLUMN `resign_time` int unsigned NOT NULL DEFAULT 0
      COMMENT '重签完成时间',
  ADD KEY `idx_resign_status` (`resign_status`);

-- ② 签署流程ID留痕（R-05 追溯）
ALTER TABLE `document_read_log`
  ADD COLUMN `ext` varchar(64) NOT NULL DEFAULT ''
      COMMENT '扩展：e签宝首次签署流程ID（重签不覆盖，R-17）';

-- ③ 协议豁免标记（D14）：D11 两类人群无签署记录，须豁免统一门禁
ALTER TABLE `user_distributor`
  ADD COLUMN `agreement_exempt` tinyint NOT NULL DEFAULT 0
      COMMENT '协议豁免：0=否 1=是（D11：白名单跳过签署 / 后台手动设置分销员）',
  ADD KEY `idx_agreement_exempt` (`agreement_exempt`);

-- ③-1 回填（一次性，须在门禁上线前执行；脚本支持 --dry-run 预演）
-- (a) 白名单跳过签署者
UPDATE `user_distributor` ud
SET ud.agreement_exempt = 1
WHERE ud.del_time IS NULL
  AND ud.agreement_exempt = 0
  AND EXISTS (
      SELECT 1 FROM `distributor_unlock_whitelist` w
      WHERE w.uid = ud.uid AND (w.skip_steps & 1) = 1
  );

-- (b) 后台手动设置分销员（已注册但从未产生 type=4 签署留痕）
UPDATE `user_distributor` ud
SET ud.agreement_exempt = 1
WHERE ud.del_time IS NULL
  AND ud.agreement_exempt = 0
  AND ud.status = 5
  AND NOT EXISTS (
      SELECT 1 FROM `document_read_log` d
      WHERE d.uid = ud.uid AND d.document_type = 4
  );

-- ④ 身份证号密文扩容（D8）：原 varchar(20) 仅够明文 18 位
--    AES-256-GCM 密文格式 v1:{base64(iv12 + cipher18 + tag16)} ≈ 67 字符，取 255 留足余量
ALTER TABLE `users`
  MODIFY COLUMN `card_no` varchar(255) CHARACTER SET utf8 COLLATE utf8_unicode_ci NULL
      COMMENT '身份证号码（AES-256-GCM 密文，格式 v1:{base64}；禁止明文）';
```

| 表 | 变更 | 说明 |
|---|---|---|
| `user_distributor` | 新增 `resign_status` / `resign_time` / **`agreement_exempt`（D14）** | 重签标记（D3）；`sign_time` 语义不变，改由 `markSigned` 写入；**`agreement_exempt` 供统一门禁豁免 D11 两类人群**（§9.4.2） |
| `document_read_log` | 新增 `ext` | 存 `sign_flow_id`；复用既有 `TYPE_DISTRIBUTION_COMMITMENT = 4`（`app/common/model/document/DocumentReadLog.php#L22-L29`） |
| **`users`** | **① 复用既有 `true_name`（`varchar(32)`，明文，无 DDL）；② `card_no` 由 `varchar(20)` 扩至 `varchar(255)` 以承载密文** | `true_name` 落姓名（D8）；`card_no` 落身份证号密文（D8 + §5.5） |

> **⚠️ 存量明文迁移（上线前置，必须执行）**：`users.card_no` 中若已有历史明文数据（长度 15/18 且非 `v1:` 前缀），需在切生产前用一次性脚本加密迁移：
> 1. 扫描 `card_no IS NOT NULL AND card_no <> '' AND card_no NOT LIKE 'v1:%'` 的记录；
> 2. 逐条 `CryptoService::encrypt()` 后回写，**迁移过程日志只输出 uid 计数，不输出号码**；
> 3. 迁移后校验：全部记录均以 `v1:` 开头，且抽样 `decrypt()` 可还原；
> 4. 迁移脚本需支持 `--dry-run` 与断点续跑，**执行前先备份 `users.card_no` 列**。

### 8.4 写入影响面（已核查代码）

**`users.true_name`（姓名）**

| 使用位置 | 实际字段 | 是否受影响 |
|---|---|---|
| `WithdrawService` | `user_bank.true_name`（收款人姓名，独立表） | ❌ 不受影响 |
| `BankController` / `UserBank` 校验 | 同上，提现绑卡字段 | ❌ 不受影响 |
| `AgentService` | `users.true_name`，作展示名兜底（`true_name ?: nick_name`） | ⚠️ 分销团队列表将由昵称改为显示真实姓名（正向变化，可接受） |

**`users.card_no`（身份证号，v2.1 新增写入）**

| 使用位置 | 实际字段 | 是否受影响 |
|---|---|---|
| 本模块（发起签署 / 重签） | `users.card_no`，加密写入 | ✅ 新写入点 |
| `CourseAdminService` | 课程订单关联 `users` 时**显式裁剪** `card_no` 等敏感列 | ⚠️ **裁剪逻辑必须保持**，不得放宽为 `SELECT *` |
| 其它 `users` 查询 | 需全量排查是否存在 `SELECT *` 带出 `card_no` | ⚠️ **实施前做一次全仓扫描**，命中即改为 `field()` 显式列字段 |
| 接口响应 / 导出 / 日志 | 一律脱敏，禁止明文外泄（§5.5） | 强制 |

> **实施动作**：M2 阶段增加一次全仓扫描——检索 `new Users()` / `Db::name('users')` 中未使用 `field()` 的查询，以及 `card_no` 出现在响应组装中的位置，形成整改清单后一并修复。

### 8.5 已签文件存储与访问安全（v2.3 新增）

**背景**：已签署 PDF 内含**姓名、身份证号、手写签名、企业公章**，属高敏感文件。v2.2 及之前把它作为 `file_url`（OSS 归档地址）落库并直接下发——若使用 `AliyunOssService::publicUrl()`，**任何拿到链接的人都能下载**（CDN 公开读），属重大隐私风险。

**现状核对（已核查代码）**：

```108:114:app/common/service/AliyunOssService.php
    /**
     * objectKey → 对外访问 URL（CDN 优先，未配置 CDN 时回退 OSS 源站）
     */
    public function publicUrl(string $object): string
    {
        return ossFullUrl(ltrim($object, '/'));
    }
```

`publicUrl()` **只产出公开 URL，工程内暂无 OSS GET 签名能力**（`doPut()` 内仅实现了 PUT 的 V1 签名）。因此本方案需**新增 GET 签名方法**。

**设计**：

| 项 | 方案 |
|---|---|
| 存储位置 | 独立前缀 `esign/{env}/{yyyy}/{MM}/{sign_flow_id}.pdf`，与公开资源前缀隔离 |
| 桶策略 | 该前缀**必须私有读**；**不得**接入公开 CDN 域名 |
| 落库 | 只存 `file_object`（objectKey），**不存 URL** |
| 下载 | 后端生成 **OSS V1 GET 签名 URL**，TTL 300 秒 |
| 入口 | 客户端仅 `GET /api/distributor/sign/file`（鉴权 + 归属校验）；后台走独立权限码 + 审计（§11） |

**新增方法（示意）**：

```php
/**
 * 生成 OSS 私有读临时签名 URL（V1 签名）
 * StringToSign = "GET\n\n\n{expires}\n{canonicalizedResource}"
 */
public function signedGetUrl(string $object, int $ttl = 300): string
{
    $expires  = time() + max(60, $ttl);
    $resource = '/' . $this->config['bucket'] . '/' . ltrim($object, '/');
    $stringToSign = "GET\n\n\n{$expires}\n{$resource}";
    $signature = base64_encode(hash_hmac('sha1', $stringToSign, $this->accessKeySecret(), true));

    return 'https://' . $this->originHost() . '/'
        . str_replace('%2F', '/', rawurlencode(ltrim($object, '/')))
        . '?OSSAccessKeyId=' . urlencode($this->accessKeyId())
        . '&Expires=' . $expires
        . '&Signature=' . urlencode($signature);
}
```

> ⚠️ 两点须在 M0 与运维确认：
> 1. 若上传使用 **STS 临时凭证**，生成签名 URL 时**需一并携带 `security-token`**，具体以 OSS V1 签名文档为准；
> 2. 若该前缀挂了 CDN，必须在 CDN 侧配置**回源鉴权 / 带签名回源**，否则会出现「绕过签名直连 CDN」的漏洞。

**归档消费者调整**：`EsignFileArchive` 转存后写入 **`file_object`（objectKey）**，并**禁止**调用 `publicUrl()`。

**验收（对应 §15.2-31 / 32）**：

| 场景 | 预期 |
|---|---|
| 用他人 `sign_flow_id` 或未登录请求 `sign/file` | 拒绝，且提示与「不存在」一致 |
| 直接拼接 OSS 源站地址访问该 object（不带签名） | **403（私有读生效）** |
| 签名 URL 过期后访问 | 403 |

---

## 9. 状态机对齐

### 9.1 首次签署（`biz_type = 1`）

| `user_distributor.status` | 现状触发点 | 改造后触发点 |
|---|---|---|
| `1` 已购买礼包待签署 | 礼包支付成功自动创建 | 不变 |
| **`2` 已签署待培训** | ⚠️ 前端点击 `/distributor/sign` | ✅ e签宝回调 → `markSigned(bizType=1)` |
| `3` 已培训待考试 | 课程学完自动推进 | 不变 |
| `4` 考试通过待注册 | 考试通过自动推进 | 不变 |
| `5` 已注册分销员 | 自动/手动注册 | 不变 |
| **0 元未升级态** | 签署仅置 `zero_signed=1`，status 保持 1 | ✅ **`markSigned` 同样保留该分支** |

**改造要点**：

1. 将 `DistributorService::signCommitment()` 中的落地逻辑抽取为 `markSigned(int $uid, string $signFlowId, int $bizType = 1)`；
2. 回调成功后调用 `markSigned()`，逻辑保持幂等（已签署直接返回成功）；
3. 白名单相关逻辑（`applyUnlockWhitelistSkips`、`reconcileAndRegister`、`onGiftPackPurchased`）**完全不用改**；
4. 旧接口 `POST /api/distributor/sign` 过渡期保留路由但一律返回引导错误，不做任何写入。

### 9.2 存量重签（`biz_type = 2`，D3）

| 项 | 设计 |
|---|---|
| 标记字段 | `user_distributor.resign_status`：`0`=不涉及 `1`=待重签 `2`=已重签 |
| 触发入口 | `/api/distributor/status` 返回 `need_resign` / `resign_status`；`/sign/create` 自动分流 `sign_type=2` |
| **状态影响** | **无**。不推进 `status`、不改 `is_distributor` / `level_v` / `zero_signed`、不调 `reconcileAndRegister`、不发任何奖励 |
| 留痕 | 新增 `esign_sign_flow(biz_type=2)` 记录；`document_read_log` **仅刷新 `update_time`，不覆盖首次的 `ext`**（R-17，见 §6.9 约束 3）——重签流程 ID 由 `esign_sign_flow` 承担留痕 |
| 完成标记 | 回调 → `markSigned(bizType=2)` → `resign_status=2` + `resign_time` |
| 幂等 | `resign_status=2` 直接返回成功 |

### 9.3 双路径并存设计（D13 新增）

业务确认**不做二选一**：「先签后购」与「先购后签」两条路径**并存**，由用户所处身份状态自然决定走哪条。本节明确两条路径的差异、收敛点与实现约束。

#### 9.3.1 两条路径对比

| 维度 | **路径 A：先购后签**（主链路） | **路径 B：先签后购**（0 元分销员） |
|---|---|---|
| 适用人群 | 普通用户 | `users.is_zero_distributor = 1`（绑定邀请人即获得 0 元身份） |
| 记录创建 | 礼包**支付成功**后 `UserDistributor::createApply()` 创建 `status=1` | 绑定邀请人时 `UserDistributor::ensureZeroApply()` **预创建** `status=1` |
| 签署时机 | 购礼包**之后**（分销中心 → 合规承诺书） | 购礼包**之前**（0 元阶段即可签署，签完即可推广） |
| 签署完成动作 | `markSigned` → `status = STATUS_WAIT_TRAINING(2)` | `markSigned` → **`zero_signed = 1`，`status` 保持 `1`** |
| `status 1→2` 由谁驱动 | **签署链路本身**（`markSigned`） | **购礼包 + 落位后的 `CheckBonus::settleZeroDistributorAfterFall()`** |
| 签署后能否推广 | 需继续走培训/考试/注册 | **已签 0 元即可推广**（`can_promote`，`status` 仍为 1） |
| 未签署即购礼包 | —（顺序相反） | `settleZeroIdentityOnGiftPaid()` **清零** `is_zero_distributor` → 回归路径 A |

> **识别依据**：`markSigned` 的 `isZeroSign = (users.is_zero_distributor === 1 && users.level_v === 0)`，与现有 `signCommitment()` 判定完全一致（保留即兼容）。

#### 9.3.2 收敛点

两条路径最终都收敛到 **`user_distributor.status = 2`（已签署待培训）**，随后流程完全一致（培训 → 考试 → 注册 → 分销员）。

```
路径 A：礼包支付 → createApply(status=1) → e签宝签署 → markSigned → status=2 ─┐
                                                                              ├→ 培训 → 考试 → 注册
路径 B：绑定邀请人 → ensureZeroApply(status=1) → e签宝签署 → zero_signed=1 ────┤
        → 购礼包（settleZeroIdentityOnGiftPaid，保留 0 元身份）                 │
        → 落位（CheckBonus::settleZeroDistributorAfterFall）→ status=2 ───────┘
```

#### 9.3.3 对签署链路的三条硬约束

| # | 约束 | 原因 |
|---|---|---|
| 1 | **路径 B 的签署结果只能写 `zero_signed`，严禁推进 `status`** | 否则 0 元用户可绕过购礼包直接进入培训流程（现有 `isZeroUnupgraded` / `isZeroDistributor` / `doRegister` 多道防线共同拦截，见 `DistributorService` 内 R8 加固注释） |
| 2 | **`isZeroSign` 判定必须沿用 `is_zero_distributor === 1 && level_v === 0`** | 与现有 `signCommitment()` 一致；`level_v >= 1`（已购礼包）时该分支自动失效，语义正确 |
| 3 | **`bizType=1` 的正式分支若遇到 `zero_signed === 1 && status === STATUS_WAIT_SIGN`，不得直接推进 `status`** | 该组合表示「0 元已签、已购礼包、但落位逻辑尚未执行（异常态）」。此时若由签署链路置 `status=2`，会**跳过 `settleZeroDistributorAfterFall()` 的级别兑现**（老板判定 / `user_upgrade` 记录）→ 用户丢失晋级结果。见 §6.9 约束 4 |

#### 9.3.4 前端引导差异

`GET /api/distributor/status` 增加 **`sign_path`** 字段，前端据此切换文案：

| 取值 | 场景 | 前端表现 |
|---|---|---|
| `pre_purchase` | `is_zero_distributor=1 && level_v=0` | 「签署后即可开始推广；购买分销礼包可解锁培训与更多权益」 |
| `post_purchase` | 其它（`status=1` 且 `zero_signed=0`） | 「签署后进入培训流程」 |
| `none` | 无需签署（已完成 / D11 两类人群 / 待重签另计） | 不展示签署入口 |

### 9.4 统一「协议有效性」门禁（D14 新增）

#### 9.4.1 单一判定入口

**现状问题**：签署有效性由多个入口各自判断（前端横幅、各业务点零散校验），口径易漂移，且**后端无收口**（即 I-05）。D14 引入单一事实来源：

```php
/**
 * 协议有效性统一判定（唯一入口，禁止各业务点自行拼条件）
 *
 * 判定顺序（短路）：
 *   ① 豁免（D11）：agreement_exempt = 1 → 有效
 *   ② 待重签：resign_status = 1 → 无效
 *   ③ 有效签署记录：存在 env='prod' AND status=2 的 esign_sign_flow → 有效
 *   ④ 其它 → 无效
 *
 * 注意：按 D12，**不含到期判断**（到期由 e签宝自动续签）
 */
public function hasValidAgreement(int $uid): bool
{
    $record = $this->distributorModel->where('uid', $uid)
        ->field('uid,agreement_exempt,resign_status')->find();
    if (empty($record)) {
        return false;
    }
    // ① D11 豁免（必须前置，否则两类人群被误拦）
    if ((int)$record['agreement_exempt'] === 1) {
        return true;
    }
    // ② 待重签 → 无效
    if ((int)$record['resign_status'] === 1) {
        return false;
    }
    // ③ 只认生产环境 + 已完成的有效签署记录
    return (new EsignSignFlow())
        ->where('uid', $uid)
        ->where('env', 'prod')
        ->where('status', EsignSignFlow::STATUS_FINISHED)
        ->whereIn('biz_type', [EsignSignFlow::BIZ_DISTRIBUTOR, EsignSignFlow::BIZ_RESIGN])
        ->count() > 0;
}
```

#### 9.4.2 与 D11 的冲突及豁免机制（**必须实现，否则构成业务事故**）

**冲突**：D11 明确「白名单跳过签署」与「后台手动设置分销员」两类人群**无需签署**，其**不存在 `esign_sign_flow` 记录**。若门禁严格按「有签署记录」判定，这两类人将被**误拦** → 无法提现、无法作为邀请人、无法学习开班课。

**解法**：新增豁免标记 `user_distributor.agreement_exempt`，按 D11 口径回填：

| 人群 | 回填判据 |
|---|---|
| 白名单跳过签署 | `EXISTS(distributor_unlock_whitelist w WHERE w.uid = ud.uid AND (w.skip_steps & 1) = 1)` |
| 后台手动设置分销员 | `ud.status = 5 AND NOT EXISTS(document_read_log d WHERE d.uid = ud.uid AND d.document_type = 4)` 且非白名单 |

> 两类人群的共同特征是**不存在 `document_read_log(type=4)` 记录**（与 §10.1 重签排除口径同源），据此可区分。

**新增数据时同步打标**：

| 时机 | 动作 |
|---|---|
| 后台 `setDistributor()` 新建记录 | `agreement_exempt = 1` |
| `applyUnlockWhitelistSkips()` 因 `SKIP_STEP_SIGN` 推进状态 | `agreement_exempt = 1` |
| `markSigned()` 签署成功 | `agreement_exempt = 0`（若曾被误标则纠正） |

#### 9.4.3 接入点清单

| # | 入口 | 代码位置 | 拦截方式 |
|---|---|---|---|
| 1 | **提现申请** | `POST /api/with/add` → `WithdrawController::add` / `WithdrawService` | **硬拦截**（**I-05 收口点**） |
| 2 | **邀请资格**（他人绑定我为邀请人） | `UserDistributor::isEligibleInviter()` / `POST /api/user/bind` | **硬拦截**：无有效协议者**不可作为邀请人** |
| 3 | **开班课学习** | `CourseClassService` / `CourseService` 的分销员准入判定 | **硬拦截** |
| 4 | 推广物料 / 邀请码展示 | 前端展示层（后端无独立接口） | 前端拦截（§10.5） |
| 5 | **奖金结算** | `app/queue/redis/bonus/CheckBonus.php` | ⚠️ **仅告警不拦截**：拦截会影响历史数据与资金安全，需业务另行确认后再收紧 |

**返回约定**：拦截统一返回业务错误码 + 文案「请先完成分销协议签署」（重签场景为「请先重新签署最新版分销协议」），由前端引导跳转签署。

#### 9.4.4 性能与缓存

`hasValidAgreement()` 会在提现、邀请、开班课等**高频入口**调用，逐次查库会成为热点：

- 结果缓存 Redis，Key `esign:agree:{uid}`，TTL 300 秒；
- **签署完成 / 重签完成 / 豁免标记变更 / 身份恢复**时主动 `del`（写后失效）；
- **fail-closed**：缓存异常时按「无效」处理并告警，**不得降级为放行**。

---

## 10. 存量重签专项（D3）

### 10.1 重签对象口径（已定稿 D11：显式排除两类无需签署人群）

```sql
-- 存量已签用户（已完成签署动作）且未标记过重签
SELECT ud.uid
FROM user_distributor ud
WHERE ud.del_time IS NULL
  AND (ud.status >= 2 OR ud.zero_signed = 1)          -- 已完成签署动作
  AND ud.resign_status = 0                            -- 未标记过
  AND ud.sign_time > 0
  -- 排除「白名单跳过签署」用户：其 sign_time 由跳步逻辑写入，
  -- 但从未真实签署过协议，不构成「存量已签」
  AND EXISTS (
      SELECT 1 FROM document_read_log d
      WHERE d.uid = ud.uid AND d.document_type = 4
  );
```

> ✅ **已定稿（D11）**：以下两类人群**明确无需签署**，批量标记口径必须显式排除，**不得**以"补齐协议"为由放宽条件：
>
> | 人群 | 识别方式 | 为何排除 |
> |---|---|---|
> | 白名单跳过签署 | `distributor_unlock_whitelist.skip_steps & SKIP_STEP_SIGN` | 业务决策：其入驻流程免签署（§13-28 风险已登记） |
> | 后台手动设置的分销员 | `DistributorAdminService::setDistributor()` 直插 `status = STATUS_REGISTERED`，且无 `document_read_log(type=4)` 记录 | 业务决策：其免签署（同上） |
>
> 两类人群的共同特征是**不存在 `document_read_log(type=4)` 记录**，故当前口径的 `EXISTS(...)` 条件已**天然排除**，无需额外 SQL；但**必须在代码注释中写明这是有意为之**（引用 D11），避免后续维护者误判为"漏标"而放宽条件。
>
> 其对应行为：这两类人群若调用 `sign/create`，按 §4.2 优先级 5 幂等返回「已签署承诺书」，**不产生签署流程**，也不写任何留痕——符合 D11。

### 10.2 批量标记入口

| 入口 | 用途 |
|---|---|
| **后台按钮**（`POST /admin/esign/resign/mark`） | 按条件批量标记：全部存量用户 / 指定 uid 列表 / 指定注册时间区间；返回影响行数 |
| **CLI 脚本**（`php webman esign:resign-mark`） | 首次全量标记、灰度分批标记；支持 `--dry-run` 预演与 `--limit` 分批 |
| 后台单个标记/取消 | 客服个案处理 |

**标记动作**：`UPDATE user_distributor SET resign_status = 1 WHERE <口径条件> AND resign_status = 0`（**只标记待重签用户，不回退任何状态**）。

### 10.3 灰度与全量策略

| 阶段 | 范围 | 说明 |
|---|---|---|
| 灰度 | 指定 uid 名单（如内部账号 + 员工账号） | 验证沙箱→生产全链路 |
| 分批 | 按 `register_time` / `uid` 区间分批，每批观察 1~2 天 | 观察签署成功率、客诉量 |
| 全量 | 剩余存量用户 | 全量后开启强制拦截（见 §10.5） |

### 10.4 重签进度可观测

| 指标 | 来源 |
|---|---|
| 待重签总数 / 已完成数 / 完成率 | `resign_status` 分组统计 |
| 按批次完成率与日均完成量 | `resign_time` 按日聚合 |
| 重签失败/过期单量 | `esign_sign_flow(biz_type=2, status IN (3,4,5))` |

后台提供上述看板与导出。

### 10.5 前端拦截引导

| 位置 | 行为 |
|---|---|
| 分销中心首页 | `need_resign=true` → 顶部**醒目横幅** + 进入时**弹窗引导**（不可静默忽略） |
| 提现申请入口 | 拦截，提示「请先重新签署最新版分销协议」 |
| 邀请 / 推广入口 | 拦截，同上 |
| 我的-协议查看 | 展示最新版 + 「重新签署」按钮 |
| 其余浏览类功能 | 不受限 |

> **说明**：业务明确「只做签署动作」，故拦截范围首期限定为**合规敏感动作**（提现、邀请推广），不阻断全站功能。是否扩大拦截范围由运营后续决定，无需改代码（走配置或后续迭代）。

> ✅ **v2.4 已收口（D14）**：原「仅前端拦截、后端可绕过」的风险（I-05）已通过**统一门禁**关闭——`resign_status = 1` 的用户在**提现 / 邀请资格 / 开班课**入口会被**后端硬拦截**（判定见 §9.4.1 步骤②，接入点见 §9.4.3）。本节的前端拦截降级为**体验层引导**（提前告知 + 跳转签署），不再是唯一防线。

---

## 11. 管理后台（R-07 新增）

### 11.1 路由

```php
// app/admin/route/esign.php（中间件组合参照 app/admin/route/distributor.php）
Route::group($app, function () {
    Route::group('/esign', function () {
        // 签署流程
        Route::any('/flow',          [EsignSignFlowController::class, 'index']);      // 签署记录列表
        Route::get('/flow/detail',   [EsignSignFlowController::class, 'detail']);     // 详情（含回调流水）
        Route::post('/flow/reissue', [EsignSignFlowController::class, 'reissue']);    // 重新发起
        Route::post('/flow/reconcile',[EsignSignFlowController::class, 'reconcile']); // 主动对账
        Route::post('/template/refresh', [EsignSignFlowController::class, 'refreshTemplate']); // 刷新模板详情缓存（R-15）
        Route::get('/flow/file',     [EsignSignFlowController::class, 'file']);        // 查看已签文件（独立权限码 + 审计，v2.3）
        // 存量重签
        Route::any('/resign',        [EsignResignController::class, 'index']);        // 重签进度列表
        Route::any('/resign/stats',  [EsignResignController::class, 'stats']);        // 重签看板
        Route::post('/resign/mark',  [EsignResignController::class, 'mark']);         // 批量标记
        Route::post('/resign/cancel',[EsignResignController::class, 'cancel']);       // 取消标记
        Route::any('/exempt',        [EsignResignController::class, 'exemptList']);   // 协议豁免名单（D14，v2.4）
        Route::post('/exempt/set',   [EsignResignController::class, 'setExempt']);    // 设置/取消协议豁免（D14，v2.4）
    });
})->middleware([
    \app\middleware\AuthTokenCheck::class,
    \app\middleware\AuthRoleCheck::class,
    \Webman\ActionHook\ActionHook::class
]);
```

### 11.2 能力清单

| 能力 | 说明 |
|---|---|
| 签署记录列表 | 按 uid / 手机号 / `biz_type` / `status` / `env` / 时间区间筛选 |
| 签署详情 | `sign_flow_id`、模板版本、签署人、状态时间线、回调流水（`esign_notify_log`）、已签文件下载 |
| **已签文件查看（v2.3）** | 经 `GET /admin/esign/flow/file` 换取**短期签名 URL**（§8.5）；**需独立权限码**，且**每次查看写审计日志**（操作人 / 目标 uid / sign_flow_id / 时间 / IP）。**默认脱敏**，与身份证号明文查看同等级管控 |
| **协议豁免管理（v2.4 / D14）** | 豁免名单查询（按来源筛选：白名单 / 后台设置）+ 单个设置 / 取消豁免；**变更写审计日志 + 清理门禁缓存**（`del esign:agree:{uid}`）；批量回填由 CLI 脚本执行（§8.3） |
| 重新发起 | 对失败/过期单重发签署链接 |
| 主动对账 | 对「卡在签署中」的记录即时触发 `detail` 查询修正 |
| 重签进度列表 | 按 `resign_status` 筛选，展示待重签/已重签用户 |
| 重签看板 | 总数、完成率、分批完成趋势（按日聚合） |
| 批量标记 | 按条件标记待重签（含 dry-run 预演） |

> 前端后台页面（另一工程）建议在「分销管理」菜单下新增「电子签记录」与「重签进度」两个子菜单。

---

## 12. 可用性保障（D5：不接受降级前提下）

业务明确不接受「降级回勾选签署」，因此 **e签宝成为唯一签署通道**，必须通过工程手段压缩不可用窗口：

| # | 措施 | 说明 |
|---|---|---|
| 1 | **高频对账** | 对账任务每 5 分钟扫描，压缩「回调丢失」导致的状态滞留 |
| 2 | **失败即时告警** | 创建流程失败率、验签失败、归档失败超阈值 → `setErrLog` + 告警通知 |
| 3 | **创建即重试** | 前端 `status=0` 退避重试（8 次），覆盖服务端瞬时抖动 |
| 4 | **运营人工补偿** | 后台支持「代发起 + 手动对账 + 手动置完成（需附已签文件）」，作为极端情况下的最后手段 |
| 5 | **服务健康探针** | 后台展示 e签宝连通性（模板详情接口探活），便于运营第一时间发现异常 |
| 6 | **提前报备** | 上线前 1~3 个工作日通知 e签宝交付经理，确保回调地址不被拦 |
| 7 | **沟通预案** | 若 e签宝侧长时间故障，运营通过站内信/客服话术引导用户「稍后重试」，**不提供替代签署方式** |

> 本条为评审 R-08 的处置结论：**不采纳降级开关**（业务决策），改为以上可用性措施 + 人工补偿；风险由业务方已知悉并接受。

---

## 13. 风险与坑

| # | 风险 | 应对 |
|---|---|---|
| 1 | 签名 / Content-MD5 不一致 → 401 `INVALID_SIGNATURE` | M1 先跑通沙箱连通脚本，下载官方 DEMO 比对；GET 请求 Content-MD5 不能省 |
| 2 | 回调验签口径（body 原始字节、query 排序、header 名） | 按 V3 文档复核；body 用 `rawBody()`；恒定时间比较；M1 验签连通脚本实测 |
| 3 | 回调丢失或重复 | 回调 + 对账双通道；`esign_notify_log` 唯一键幂等；对账任务 5 分钟一次 |
| 4 | 回调地址要求 | 必须公网 HTTPS、不被 WAF 拦截；新增路由**不挂 `ApiTokenCheck`**；**提前 1~3 工作日报备** |
| 5 | 模板依赖人工配置 | 企业实名、印章创建、经办人授权、流程模板制作是**一次性运营动作**，未完成则接口必失败（M0 前置） |
| 6 | 姓名与身份证不一致 / 前端漏传姓名 | 后端强校验（为空或格式非法直接返回「请填写真实姓名」）；e签宝签署页提示「信息不一致」并提供【验证信息】按钮当场更正，流程不会死锁 |
| 7 | **沙箱单污染生产数据** | `esign_sign_flow.env` 落库 + 回调校验 env 一致；生产启动自检 host 与 env 匹配 |
| 8 | 沙箱无法律效力 | 上线必须切生产（`ESIGN_ENV=prod`），并提前 1~3 个工作日通知交付经理 |
| 9 | 协议模板版本变更 | 留档 `template_id` + `template_version`；协议文本变更需同步富文本（SOP） |
| 10 | 并发重复点击建出多条流程 | 分布式锁 `DistributorSignLock` + 「进行中流程复用」 |
| 11 | **0 元分销员绕过购礼包** | `markSigned` 强制保留 `isZeroSign` 分支；单测覆盖两条路径 |
| 12 | **重签误推进状态机** | `bizType=2` 分支独立且**不触碰 `status`**；单测覆盖重签不影响 `status` / `is_distributor` / `level_v` |
| 13 | `create` 阻塞 worker | 去同步 sleep，改 `status=0` + 前端退避重试；HTTP 用异步客户端 |
| 14 | 归档拖慢回调 | 队列异步化 + 重试 |
| 15 | 姓名未核验即落 `true_name` | 以 e签宝核验姓名回写 |
| 16 | 费用按份计费 | 确认套餐余量；沙箱与生产配额分开核算；重签同样计费，需按重签人数评估成本 |
| 17 | 时间戳偏差 | 服务器 NTP 同步，偏差过大会 401 |
| 18 | App 内 web-view 人脸受限 | App 端优先 `plus.runtime.openURL` 走系统浏览器 |
| 19 | 白名单跳过签署的用户 | **按 D11 明确无需签署**；不纳入重签（§10.1）。**风险已登记并接受** |
| 20 | **e签宝单点故障（不降级）** | 见 §12：对账 + 告警 + 人工补偿；风险由业务方已知悉 |
| 21 | **身份证号泄露（v2.1 新增合规风险）** | 加密落库（AES-256-GCM）+ 全链路脱敏 + 明文查看审计 + 日志禁写 + 查询裁剪；密钥入 `.env` 不入仓库（详见 §5.5） |
| 22 | **`users.card_no` 存量明文数据** | 上线前一次性加密迁移（`--dry-run` + 备份 + 校验），见 §8.3 |
| 23 | **模板 4 项控件漏配 / `componentKey` 大小写不一致** | §3.4.4 模板自检拦截；M1 打印实际 `componentKey` 核对后再固化代码 |
| 24 | **有效期起算口径（发起日 vs 签署完成日）** | 合同创建后不可修改内容，明确以**发起当日**起算；实施前需业务确认（§3.4.2） |
| 25 | `card_no` 经 `SELECT *` 意外外泄 | 全仓扫描 `users` 查询，强制 `field()` 显式列字段（§8.4） |
| 26 | **`mobile` 为境外号码 / `mobile_area` 非中国** → e签宝拒绝该 `psnAccount` | 按 §6.12 判定：非大陆 11 位号码自动降级取 `email`；两者皆不可用则拒绝发起并提示绑定 |
| 27 | **邮箱作账号时短信通知无法送达** | 按 **D10** 联动：邮箱账号走**邮件通知**（§6.12）；`noticeTypes` 按账号类型**动态生成**，取值以官方文档为准；两种类型均需沙箱验证通知可达 |
| 28 | **存在「无协议分销员」（D11 已知悉）** | 白名单跳过签署 + 后台手动设置的两类人群，系统内**不存在任何签署凭证**。业务已确认无需签署（D11）。**建议由法务/运营以线下协议或后台承诺书另行兜底**；若后续监管要求补签，可直接复用本方案的首次签署链路（只需放开 §10.1 的 `EXISTS` 条件，无需改代码结构） |
| 29 | ~~重签拦截仅前端，后端未拦截（I-05）~~ | ✅ **v2.4 已收口（D14）**：引入统一门禁 `hasValidAgreement()`，在提现 / 邀请资格 / 开班课入口**后端硬拦截**（§9.4.3），I-05 风险**关闭** |
| 30 | **手机号二次放号导致 e签宝实名冲突** | 号码易主后新机主用该号注册我方平台，可能撞上旧机主已绑实名 → 发起签署时提示「信息不一致」。**应对**：签署页用户可当场【验证信息】更正；若无法更正，引导换绑邮箱后按 D9 走邮箱账号（§6.12） |
| 31 | **`signer_ref` 取值口径需实测** | 官方回调中 `order` / `accountId` 是否存在、是否稳定，直接决定幂等键能否成立。**M1 阶段必须用沙箱回调实测**，若字段缺失则改用 `thirdOrderNo`（建议发起时主动传业务单号） |
| 32 | **已签 PDF 公开可读导致隐私泄露（v2.3 修复）** | 原设计直接下发归档地址，而 `AliyunOssService::publicUrl()` 产出的是**公开 URL**。**已改为**：私有读前缀 + 落库 objectKey + 接口换短期签名 URL + 归属校验（§8.5） |
| 33 | **私有读前缀若挂 CDN 会绕过签名** | 若 `esign/` 前缀接入公开 CDN，签名保护形同虚设。**M0 必须与运维确认**桶策略与 CDN 回源鉴权配置（§8.5） |
| 34 | **签署链路抢先推进 `status` 导致 0 元级别兑现丢失（D13）** | 已签 0 元用户购礼包后若落位逻辑未执行，签署链路**不得**直接置 `status=2`，否则 `settleZeroDistributorAfterFall()` 的老板判定与 `user_upgrade` 记录**永久丢失**。见 §6.9 约束 4 |
| 35 | **正文未加载即可签署** | 对「知情同意」的法律效力构成瑕疵。§7.6.3 强制：正文未成功加载时「同意并签署」**保持置灰** |
| 36 | **签名 URL 被前端缓存导致有效期失效** | URL 即访问凭证，禁止写入本地缓存 / 日志 / 埋点参数；每次点击重新换取（§7.7.4） |
| 37 | **D14 门禁误拦 D11 两类人群（v2.4，高危）** | 白名单跳过签署 / 后台手动设置分销员**无签署记录**，严格判定会导致其**无法提现 / 邀请 / 学习**。**必须实现 `agreement_exempt` 豁免并前置判断**（§9.4.2）；上线前用 SQL 抽样核对豁免回填覆盖率 |
| 38 | **门禁异常导致大面积阻断提现（v2.4）** | `hasValidAgreement()` 位于提现等关键链路，若异常按「无效」fail-closed 会**批量阻断提现**。**应对**：异常告警 + 优先取缓存上次值；发布前压测 + 灰度 |
| 39 | **协议正文改 PDF 的前端渲染风险（v2.4）** | App 内嵌 PDF 渲染可能受 web-view 权限 / UA 限制；H5 需引入 `pdf.js`。**应对**：弹窗内 `pdf.js`（H5）/ 原生组件（App），并提供「全屏查看」降级到系统浏览器 |
| 40 | **路径 A 依赖 e签宝「模板填充生成」能力，可能不存在（v2.4）** | 若 M1 确认无此能力则只能走路径 B，**变量位置为空白**，需界面明示「将填入您填写的信息」。**M1 必须确认接口名与计费** |
| 41 | **门禁误伤「浏览与签署入口」** | 门禁只拦**特权动作**，**不得**拦截分销中心浏览与签署入口（否则用户无法去签署）。§6.4.5 明确预览接口**不做门禁校验** |

---

## 14. 里程碑与工作量

| 阶段 | 内容 | 人日 |
|---|---|---|
| **M0 前置准备** | 企业开发者实名、开通沙箱、创建应用、制作流程模板（**须含 4 个填充控件 `trueName` / `cardNo` / `startDate` / `endDate`**）、企业印章 / 经办人授权；确定重签口径与名单；产出《协议文本变更 SOP》；**《用户隐私政策》修订**（合规） | 1 ~ 1.5（运营 / 商务 / 法务） |
| **M1 签名打通** | `EsignClient` 签名实现 + 沙箱连通脚本（模板详情接口，**打印实际 `componentKey` 核对**）+ **回调验签脚本** + **模板自检**；环境切换验证 | 1 ~ 1.5 |
| **M2 后端核心** | 建表（含 `card_no` 扩列）、`CryptoService`（加密 / 解密 / 脱敏）、`EsignService` / `EsignProvider`、`DistributorSignService`、2 个业务接口、`markSigned` 重构（含 0 元分支）、**身份信息落库** | 3 ~ 4 |
| **M2.5 敏感数据治理（v2.1 新增）** | `card_no` 存量明文迁移脚本；全仓 `SELECT *` 扫描整改；后台明文查看权限与审计日志 | 1 |
| **M2.6 沙箱隔离与分流修复（v2.2 新增）** | `env=sandbox` 三处落库拦截（§6.13）+ 测试 uid 白名单 + 启动自检；`sign/create` 分流优先级重构（I-02）+ `biz_type/env` 流程复用隔离（R-12） | 1 |
| **M2.7 双路径与文件安全（v2.3 新增）** | 双路径并存验证 + **落位兜底保护**（抽 `ZeroDistributorService::settleAfterFall()` 供签署链路与队列共用，§6.9 约束 4）；**OSS `signedGetUrl()` + `sign/file` 接口 + 归属校验**（§8.5） | 1.5 |
| **M2.8 协议有效性门禁（v2.4 新增）** | `hasValidAgreement()` 单一入口 + Redis 缓存（写后失效 + fail-closed 告警）+ **`agreement_exempt` 豁免机制与回填脚本** + 三处接入点（提现 / 邀请资格 / 开班课）+ 后台豁免管理 | 1.5 |
| **M3 回调与异步** | 验签 + `esign_notify_log` 幂等 + 归档队列（**写 objectKey 至私有前缀**）+ **对账任务（走 `SystemSettlement` 注册，R-13）** | 1.5 ~ 2 |
| **M4 重签链路** | 存量标记（后台 + CLI）（**须按 D11 显式排除两类人群**）、重签分流与回调分支、重签看板 | 1.5 ~ 2 |
| **M5 管理后台** | 签署记录列表 / 详情（**默认脱敏、默认过滤 `env=prod`**）/ 重发 / 对账 / **模板缓存刷新入口** + 明文查看审计 + 前端后台页（另一工程） | 1 ~ 1.5 |
| **M6 前端改造** | **姓名 + 身份证号弹窗**、**隐私政策授权勾选**、**`client_type` 传参与分端回跳**、**账号绑定引导**、**协议正文改为 PDF 渲染（引入 `pdf.js` / App 原生组件，§7.6.2）**、**协议正文加载状态与异常处理（§7.6.3~4）**、**「我的协议」入口与已签 PDF 查看（§7.7）**、`utils/esign.js`（含 `openSignedFile`）、就绪重试与轮询、App Scheme 回跳、重签横幅与拦截 | 2 ~ 2.5 |
| **M7 沙箱联调** | 未实名 / 已实名 / 中途放弃 / 重复点击 / 回调丢失 / **0 元分销员** / **重签不影响状态** / **4 项控件填充正确** / **有效期恰为一年** / **身份证号加密落库** / **沙箱不污染生产（§6.13 验收）** / **0 元重签走通（I-02 回归）** 全场景 | 2 ~ 2.5 |
| **M8 上线** | **`card_no` 存量迁移**、**OSS 私有读前缀与 CDN 策略确认（§8.5）**、切生产、生产真机验证、通知交付经理、重签灰度 | 1 ~ 1.5 |
| **合计** | 不含 e签宝侧企业资质审核耗时 | **20 ~ 25 人日** |

> 相比 v2.0（10 ~ 13 人日）上调，来源：身份证号合规改造（加密 / 脱敏 / 审计 / 迁移）+ 模板 4 项控件与自检 + 前端身份证号交互 + 联调用例扩充；**v2.2 再加约 1 人日**（沙箱落库隔离 I-04 + 分流优先级重构 I-02 + 流程复用隔离 R-12）；**v2.3 再加约 2 人日**（双路径与落位兜底 1 + 已签文件私有化与签名 URL 1）；**v2.4 再加约 3 人日**（协议有效性门禁与豁免 1.5 + 协议正文改 PDF 渲染与预览接口 1 + 前端 pdf.js 适配 0.5）。

### 建议开发顺序

```mermaid
graph TD
  A["M0 前置资质/模板/重签口径"] --> B["M1 签名+验签连通脚本"]
  B --> C["M2 建表/CryptoService + markSigned(保留zero分支) + 2接口"]
  C --> C2["M2.5 card_no 加密迁移 + SELECT* 扫描整改"]
  C2 --> C3["M2.6 沙箱隔离 + 分流优先级修复"]
  C3 --> C4["M2.7 双路径与落位兜底 + 已签文件私有化"]
  C4 --> C5["M2.8 协议有效性门禁 + D11 豁免"]
  C5 --> D["M3 回调验签+幂等+异步归档+对账"]
  D --> E["M4 重签链路(标记/分流/看板)"]
  E --> F["M5 管理后台"]
  F --> G["M6 前端(App+H5)"]
  G --> H["M7 沙箱全场景联调"]
  H --> I["M8 切生产 + 灰度上线"]
```

---

## 15. 上线与验收

### 15.1 上线前置检查

- [ ] `ESIGN_ENV=prod`，且 host 为 `https://openapi.esign.cn`（启动自检通过）
- [ ] 生产模板、企业印章、经办人授权均已就绪并经沙箱验证
- [ ] **生产模板 4 项 `componentKey`（`trueName` / `cardNo` / `startDate` / `endDate`）自检通过**
- [ ] 回调地址公网可达、HTTPS、未被 WAF 拦；已提前 1~3 工作日报备
- [ ] 对账定时任务已启动；告警通道已验证
- [ ] 重签名单已 `--dry-run` 预演并人工抽样核对
- [ ] 旧接口 `POST /api/distributor/sign` 已返回引导错误（前端已同步发版）
- [ ] **`CRYPTO_KEY` 已在生产 `.env` 配置（32 字节）且未进版本库；密钥已纳入备份与轮换计划**
- [ ] **`users.card_no` 存量明文已加密迁移完毕并校验通过（全部以 `v1:` 开头）**
- [ ] **全仓 `users` 查询已完成 `SELECT *` 扫描整改；后台明文查看权限与审计日志已验证**
- [ ] **《用户隐私政策》已更新发布；弹窗隐私授权勾选已上线**
- [ ] **`noticeTypes` 已按账号类型（手机号→短信 / 邮箱→邮件）动态生成，取值经官方文档核对，且两类通知均在生产前实测可达（D10）**
- [ ] **已签文件私有读前缀 `esign/` 已配置，未接入公开 CDN；签名 URL 生成与过期行为已验证（§8.5）**
- [ ] **后台「查看已签文件」独立权限码与审计日志已验证（§11.2）**
- [ ] **`agreement_exempt` 回填已完成，并按 §9.4.2 口径抽样核对覆盖率（D14 上线前置，防误拦）**
- [ ] **门禁三处接入点已验证：无有效协议用户提现 / 邀请资格 / 开班课被正确拦截；D11 两类人群正常放行**
- [ ] **协议正文预览已验证与签署件同源（路径 A 或 B），且模板变更后经「刷新模板缓存」即时生效**

### 15.2 验收用例

| # | 场景 | 预期 |
|---|---|---|
| 1 | 未实名用户首次签署 | 创建成功 → 签署页实名 → 回调 → `status=2`；`users.true_name` / `users.card_no` 已写入（回调核验后可校正） |
| 2 | 已实名用户首次签署 | 传姓名 + 证件号不报错，流程正常，无重复实名障碍 |
| 3 | **0 元分销员签署** | `zero_signed=1` 且 **`status` 保持 1**（不进入待培训） |
| 4 | 中途放弃 | 状态停留「签署中」，3 分钟后前端停止轮询，可「继续签署」复用流程 |
| 5 | 重复点击 / 并发 | 只产生一条进行中流程，锁生效 |
| 6 | 回调丢失 | 对账任务 5 分钟内修正状态 |
| 7 | 回调重复 / 伪造 | 重复幂等返回 200；非白名单 IP 或验签失败返回 403，不写业务表 |
| 8 | 沙箱回调打到生产 | `env` 校验拦截，不修改生产数据 |
| 9 | **存量重签完成** | `resign_status=2`，**`status` / `is_distributor` / `level_v` / `zero_signed` 全部不变** |
| 10 | 重签未完成时提现/邀请 | 被拦截并引导重签 |
| 11 | 已签文件归档 | 回调后异步落 OSS **私有前缀**，`file_object` 已回写；经 `sign/file` 换取签名 URL 后可下载且为最新版本（§8.5） |
| 12 | 超时过期 | 状态置 3，`can_retry=true`，可重新发起 |
| **13** | **模板 4 项控件填充（D8）** | 已签 PDF 中 `trueName` = 提交姓名、`cardNo` = 提交身份证号、`startDate` = 发起当日、`endDate` = 发起当日 + 1 年，**4 项无留空** |
| **14** | **身份证号落库与加密（D8）** | `users.card_no` 为 `v1:{base64}` 密文（**明文不可见**）；`CryptoService::decrypt()` 可还原；`users.true_name` = 提交姓名 |
| **15** | **身份证号格式校验** | 长度非 18 / 含非法字符 → 返回「请填写正确的身份证号」；末位 `x` 自动转大写后通过 |
| **16** | **身份证号脱敏与日志** | 所有接口响应、后台列表仅返回 `310***********1234`；全流程日志检索不到身份证号明文 |
| **17** | **模板自检** | 人为删除模板任一必需 `componentKey` → 发起签署时被自检拦截并明确提示缺失项，不产生脏数据 |
| **18** | **存量明文迁移** | 迁移后 `users.card_no` 全部以 `v1:` 开头；抽样解密可还原；`--dry-run` 不产生写入 |
| **19** | **有效期边界** | 发起日为 `02-29` → `endDate` 为次年 `02-28`（闰日处理正确） |
| **20** | **密钥缺失保护** | 移除 `CRYPTO_KEY` → 发起签署返回「身份证号加密失败」，**不写入明文** |
| **21** | **账号取值：`mobile` 有值** | `psnAccount` = `users.mobile`；`esign_sign_flow.signer_account_type = 1` |
| **22** | **账号取值：`mobile` 为空 → `email` 兜底** | `psnAccount` = `users.email`；`signer_account_type = 2`；**自动切换为邮件通知**，且该邮箱能实际收到签署提醒（D10） |
| **23** | **账号取值：`mobile` 为境外号码** | `mobile_area` 非中国区号（如 `+1`）→ **不使用手机号**，自动降级取 `email` |
| **24** | **账号取值：两者皆不可用** | 拒绝发起并返回「请先绑定手机号或邮箱后再签署」，**不产生空账号脏流程** |
| **25** | **沙箱不污染生产（I-04 修复验收）** | 沙箱环境：非白名单 uid 发起被拒绝；白名单 uid 全链路走通，但 `users.true_name` / `users.card_no` / `user_distributor.*` / `document_read_log` **均无任何写入**；仅 `esign_sign_flow(env='sandbox')` 落库 |
| **26** | **0 元分销员重签走通（I-02 回归）** | 已签 0 元用户被标记 `resign_status=1` → 点重签 → **能拿到签署链接**（不落首次分支）→ 完成后 `resign_status=2`，且 `zero_signed` / `status` **均不变** |
| **27** | **重签不复用首次流程（R-12）** | 用户存在残留 `biz_type=1` 进行中流程时发起重签 → **新建 `biz_type=2` 流程，不复用旧流程** |
| **28** | **D11 两类人群不产生签署** | 白名单跳过签署用户 / 后台手动设置的分销员调用 `sign/create` → 幂等返回「已签署承诺书」，**不落 `esign_sign_flow`、不写 `document_read_log`** |
| **29** | **对账任务不重复扫描（R-14）** | 对账执行后 `last_check_time` 被刷新；同一记录在 5 分钟内**不被二次扫描** |
| **30** | **模板缓存刷新（R-15）** | 在 e签宝后台增删控件后，未刷新缓存时自检结果不变；调用后台刷新入口后**立即生效** |
| **31** | **已签文件不可公开访问（v2.3）** | 直接拼接 OSS 源站地址（不带签名）访问 → **403**；带签名 URL 可正常下载 |
| **32** | **已签文件越权防护（v2.3）** | 用他人 `sign_flow_id` / 未登录请求 `sign/file` → 拒绝，且提示与「不存在」**完全一致**（不可枚举） |
| **33** | **双路径 A：先购后签（D13）** | 普通用户：购礼包 → 签协议 → `status=2` |
| **34** | **双路径 B：先签后购（D13）** | 0 元用户：签协议 → `zero_signed=1` 且 `status` **保持 1** → 购礼包 → 落位 → `status=2` |
| **35** | **0 元级别兑现不被绕过（D13 约束 4）** | 构造「已签 0 元 + 已购礼包 + 落位未执行」异常态后再次发起签署 → **不直接置 `status=2`**，而是触发落位补偿，`level_v` / `user_upgrade` 正确兑现 |
| **36** | **正文未加载禁止签署（§7.6）** | 断网 / 接口失败 / 正文为空 → 「同意并签署」**保持置灰**，无法提交 |
| **37** | **正文版本一致性（§7.6.3）** | 本地缓存版本与后端不一致 → 强制刷新后才允许签署 |
| **38** | **我的协议入口（§7.7）** | 已签 → 「查看已签协议」可打开 PDF；未签 → 「暂无已签署协议」；归档未完成 → 提示「生成中」且可重试 |
| **39** | **门禁：无有效协议被拦截（D14）** | 已注册但无签署记录的用户 → 提现 / 邀请资格 / 开班课**均被拒绝**并提示签署引导 |
| **40** | **门禁：D11 两类人群正常放行（D14 关键回归）** | 白名单跳过签署用户、后台手动设置的分销员 → **提现 / 邀请 / 开班课全部正常**（豁免生效），**不得出现误拦** |
| **41** | **门禁：待重签用户被拦截（I-05 收口验证）** | `resign_status=1` 用户 → 后端硬拦截（直接调接口也被拒），完成重签后恢复 |
| **42** | **门禁：缓存与 fail-closed** | 签署完成 / 豁免变更后缓存即时失效；Redis 异常时按「无效」处理并告警，**不出现静默放行** |
| **43** | **协议正文与签署件同源（D15 关键验收）** | 弹窗内展示的协议 PDF 与签署完成后下载的已签 PDF：**条款文字、版式、条款顺序完全一致**，差异仅在于签名 / 签署时间 / 证书（路径 A）或变量空白（路径 B） |
| **44** | **协议正文不再依赖富文本（D15）** | 停用/清空 `articleText(id=5/7/6)` 后，协议预览仍正常展示（证明已不依赖富文本）；富文本若保留，仅作要点解读且标注「以正式协议为准」 |

---

## 附录 A：接口清单

### A.1 客户端 API

| 接口 | 方法 | 鉴权 | 说明 |
|---|---|---|---|
| `/api/distributor/sign/create` | POST | 是 | 创建 / 获取签署链接（首次 + 重签共用） |
| `/api/distributor/sign/status` | GET | 是 | 查询签署状态（含 `has_file`：已签文件是否已归档） |
| **`/api/distributor/sign/file`** | **GET** | **是** | **获取已签协议（返回短期签名 URL + 归属校验；v2.3 新增，§6.4.4）** |
| **`/api/distributor/agreement/preview`** | **GET** | **是** | **协议正文预览（**e签宝模板同源**；**不做门禁校验**；v2.4 新增，§6.4.5）** |
| `/api/distributor/status` | GET | 是 | 改造：新增 `true_name` / `has_card_no`（布尔，**不返回号码**）/ `account_ready`（是否具备可用签署账号，D9）/ **`sign_path`（`pre_purchase` / `post_purchase` / `none`，D13）** / `need_resign` / `resign_status` |
| `/api/article/text` | ANY | 否 | 富文本接口（既有）。**v2.4 起不再作为协议正文来源**（D15）；如保留，仅供「协议要点解读」使用（§7.5） |
| `/api/esign/notify` | POST | 否（验签） | e签宝回调 |
| `/api/distributor/sign` | POST | 是 | 旧接口，过渡期返回引导错误，不做写入 |

### A.2 管理后台 API

| 接口 | 方法 | 说明 |
|---|---|---|
| `/admin/esign/flow` | ANY | 签署记录列表（身份信息**默认脱敏**） |
| `/admin/esign/flow/detail` | GET | 签署详情（含回调流水，**默认脱敏**） |
| `/admin/esign/flow/reissue` | POST | 重新发起 |
| `/admin/esign/flow/reconcile` | POST | 主动对账 |
| **`/admin/esign/flow/idcard`** | **GET** | **查看身份证号明文（独立权限码，强制写审计日志；v2.1 新增）** |
| **`/admin/esign/template/refresh`** | **POST** | **刷新模板详情缓存（运营改模板后必点；R-15 新增）** |
| **`/admin/esign/flow/file`** | **GET** | **后台查看已签文件（独立权限码 + 强制审计；v2.3 新增）** |
| `/admin/esign/resign` | ANY | 重签进度列表 |
| `/admin/esign/resign/stats` | ANY | 重签看板 |
| `/admin/esign/resign/mark` | POST | 批量标记待重签 |
| `/admin/esign/resign/cancel` | POST | 取消重签标记 |
| **`/admin/esign/exempt`** | **ANY** | **协议豁免名单查询（D14，v2.4）** |
| **`/admin/esign/exempt/set`** | **POST** | **设置 / 取消协议豁免（写审计 + 清门禁缓存；D14，v2.4）** |

---

## 附录 B：评审意见处置对照表

| 编号 | 等级 | 处置结论 | 对应章节 |
|---|---|---|---|
| R-01 | 🔴 阻塞 | ✅ 已修正：`markSigned()` 按 `bizType` 分流，首次签署**逐行保留** `isZeroSign` / `zero_signed` 分支并补单测要求 | §6.9、§9.1、§15.2-3 |
| R-02 | 🟠 严重 | ✅ 已修正：补齐 IP 白名单 + HMAC-SHA256 验签（含 body 原始字节、恒定时间比较、时间戳新鲜度）；移除 `eventId`，改用 `sign_flow_id + action + signer_ref` | §2.4、§6.5、§6.8 |
| R-03 | 🟠 严重 | ✅ 已修正：`create` 去同步轮询，改 `status=0` + 前端 1s 退避重试；HTTP 用异步客户端 | §4.1-7、§6.4.1、§7.3 |
| R-04 | 🟠 严重 | ✅ 已修正：回调只做状态流转，归档投递 `esign-archive-queue` 异步执行 | §6.10 |
| R-05 | 🟡 中等 | ✅ 已采纳：模板 PDF 为唯一事实来源 + `template_version` 留档 + 变更 SOP | §7.5、§8.1 |
| R-06 | 🟡 中等 | ✅ 已采纳（**v2.1 修订**）：按 D8 改为**发起签署时即落库** `users.true_name` / `users.card_no`（身份证号加密），并保留**回调核验校正**作二道防线 | §5.6、§6.9.1 |
| R-07 | 🟡 中等 | ✅ 已采纳：新增管理后台（签署记录 / 重发 / 对账 / 重签看板 / 明文查看审计） | §11、附录 A.2 |
| R-08 | 🟡 中等 | ⚠️ **不采纳降级**（业务决策 D5），改为可用性保障 + 人工补偿 | §12、§13-20 |
| R-09 | 🔵 建议 | ✅ 已采纳：不持久化 `sign_url`，仅存 `short_url` | §8.1 |
| R-10 | 🔵 建议 | ✅ 已消解：D2 确认不含微信小程序，无需业务域名配置 | §7.1 |
| R-11 | 🔵 建议 | ✅ 部分采纳：保留轻量 `EsignProvider` 接口作内部解耦规范（D7 只选 e签宝，不做多商适配） | §6.2 |
| R-12 | 🔵 建议 | ✅ 已采纳：工作量上调至 **14~18 人日**（计入重签链路、环境隔离、身份证号合规改造） | §14 |
| R-13 | 🔵 建议 | ✅ 已关闭：协议文本已过法务（D6） | §0-D6 |

---

## 附录 C：业务决策对照表

| # | 决策项 | 采纳的结论 | 落地章节 |
|---|---|---|---|
| D1 | 签署主体 | 已定企业主体；用户侧纯个人签署方 | §2.2、§6.6 |
| D2 | 客户端范围 | 仅 App + H5，不含小程序 | §7 |
| D3 | 存量重签 | 需要重签；单独标记；只做签署动作 | §4.2、§9.2、§10 |
| D4 | 沙箱环境 | 支持沙箱测试 | §2.2、§6.1、§8.1 |
| D5 | 降级策略 | 不接受降级 | §6.3、§12 |
| D6 | 法务 | 协议文本已过法务 | §0 |
| D7 | 服务商 | 只选 e签宝 | §3、§6.2 |
| **D8** | **签约模板参数与身份证号** | **模板填充 `trueName` / `cardNo` / `startDate` / `endDate`；有效期按签约之日起算一年；前端采集姓名 + 身份证号，后端落库 `users.true_name` / `users.card_no`（加密）** | **§3.4、§5、§6.4.1、§6.6、§6.9.1、§7.4、§8.3、§8.4** |
| **D9** | **签署人账号（`psnAccount`）取值** | **`psnAccount = users.mobile`；`mobile` 为空（或非中国大陆号码）则取 `users.email`；两者皆不可用时拒绝发起** | **§4.1-4、§6.4.1、§6.6、§6.12、§8.1** |
| **D10** | **邮箱账号的通知方式** | **邮箱作账号时选「邮件通知」；取值与实现按官方文档处理** | **§6.12、§13-27、§15.1、§15.2-22** |
| **D11** | **无协议分销员的处置口径** | **白名单跳过签署 / 后台手动设置分销员 —— 两类人群均无需签署** | **§0-D11、§4.2 优先级 5、§10.1、§13-19/28、§15.2-28** |
| **D12** | **协议到期处置** | **e签宝自动续签，我方不自建到期判断** | **§0-D12、§3.4.2、§13** |
| **D13** | **签署时机：双路径并存** | **保留「先签后购」与「先购后签」两条路径，均须完整走通** | **§0-D13、§9.3、§6.9 约束 4、§15.2-33~35** |
| **D14** | **统一「协议有效性」门禁** | **引入 `hasValidAgreement()` 单一入口 + D11 豁免机制**，在提现 / 邀请资格 / 开班课入口后端硬拦截；不含到期判断 | **§0-D14、§9.4、§8.3、§13-29/37/38/41、§15.2-39~42** |
| **D15** | **协议正文来源** | **协议正文由 e签宝模板提供，与签署件完全一致；废弃富文本作为正文来源** | **§0-D15、§6.4.5、§7.5、§7.6、§13-39/40、§15.2-43/44** |

---

## 附录 D：二次审查（2026-10-08）处置对照表

**审查主题**：流程融合性专项 —— 签署是否覆盖所有「成为分销员」的路径。

| 编号 | 严重度 | 问题 | 处置结论 | 章节 |
|---|---|---|---|---|
| **I-01** | 🔴 致命 | 白名单跳过签署 / 后台手动设置分销员两类人群「无协议却是分销员」，且**在现方案下既进不了首次签署、也不在重签范围** | ✅ **按 D11 明确：无需签署**（业务决策）；口径显式排除 + 风险登记 | §0-D11、§4.2 优先级 5、§10.1、§13-19/28、§15.2-28 |
| **I-02** | 🔴 致命 | 0 元分销员被标记重签后**死循环**（分流判据依赖 `status`，0 元用户 `status` 恒为 1） | ✅ **已修复**：分流判据改为只看 `resign_status`，与 `status` 解耦；新增分流优先级表 | §4.2、§6.8、§6.9 v2.2 约束 1 |
| **I-03** | 🔴 致命 | 协议有效期一年，但**无到期管理链路** | ✅ **按 D12 明确：e签宝自动续签，我方不自建到期判断**，`endDate` 仅作留档 | §0-D12、§3.4.2 |
| **I-04** | 🟠 严重 | 沙箱测试会**污染生产业务数据**（`users` / `user_distributor` / `document_read_log` 无 env 保护） | ✅ **已修复**：新增沙箱业务落库隔离 + 测试 uid 白名单 + 启动自检 | §6.1、§6.13、§15.2-25 |
| **I-05** | 🟠 严重 | 重签拦截**仅前端**，可直接调后端接口绕过 | ⚠️ **业务确认暂不处理**；已登记为已知悉风险并给出后续收口方案 | §10.5、§13-29 |
| R-12 | 🟡 | 进行中流程复用未按 `biz_type` / `env` 隔离 | ✅ 已修复：复用查询同时限定 `biz_type` 与 `env` | §6.8、§15.2-27 |
| R-13 | 🟡 | 对账任务调度方式未定（方案原文写"二选一"） | ✅ 已修正：走 `SystemSettlement(type=1)` + `process\Task`，后台可开关 | §6.11 |
| R-14 | 🟡 | 对账扫描用 `update_time` 判定却不刷新 → 重复扫描 | ✅ 已修复：改用 `last_check_time` 并在扫描后必刷新 | §6.11、§8.1、§15.2-29 |
| R-15 | 🟡 | 模板详情缓存无失效策略 | ✅ 已修复：TTL + Key 含 `env`/`template_id` + 后台手动刷新入口 | §3.4.4、§6.1、§15.2-30 |
| R-16 | 🟡 | App / H5 回跳共用一个 `redirectUrl`，后端无法分端 | ✅ 已修复：`sign/create` 新增 `client_type`，后端按端生成回跳地址 | §6.4.1、§7.1、§7.2 |
| R-17 | 🔵 | `writeReadLog` 重签覆盖首次 `ext`，留痕丢失 | ✅ 已修正：重签不覆盖首次留痕 | §6.9 v2.2 约束 3 |
| R-18 | 🔵 | 手机号二次放号导致 e签宝实名冲突 | ✅ 已登记风险 + 应对（当场更正 / 换绑邮箱走 D9） | §13-30 |
| R-19 | 🔵 | 注册可不填手机号与邮箱，仅"置灰按钮"用户无出路 | ✅ 已补充前端绑定引导跳转入口 | §7.1 |
| — | — | `signer_ref` 幂等键字段可用性未验证 | ⏳ 待 M1 沙箱实测确认 | §13-31、待复核-12 |

> **仍未决策**：~~第 9 项（签署时机）~~ ✅ **已定稿（D13）**；第 **10** 项（是否引入统一「协议有效性」门禁）仍待决策。

---

## 附录 E：v2.3 / v2.4 需求处置对照表

### E.1 v2.3 需求

| 需求 | 要求 | 处置结论 | 章节 |
|---|---|---|---|
| **决策 9** | 保留两条签署路径并存，且两条路径逻辑正常 | ✅ **D13 已定稿**：新增 §9.3 双路径设计（对比表 / 收敛点 / 三条硬约束 / 前端引导差异）；**并发现并修复「落位兜底」缺口**——签署链路可能绕过 `settleZeroDistributorAfterFall()` 导致 0 元级别兑现丢失 | §0-D13、§9.3、§6.9 约束 4 |
| **需求 1** | 前端通过后端接口获取协议内容并展示（接口交互 / 展示位置 / 加载状态 / 异常处理） | ⚠️ **本项已被 v2.4 修订**：v2.3 原结论为「复用 `GET /api/article/text` 富文本」，**D15 已作废该方案**，改为 e签宝模板同源 + 新增 `agreement/preview` 接口（见 E.2）；展示位置 / 加载状态 / 异常处理三部分设计**继续沿用** | §7.6（已重写） |
| **需求 2** | 支持查看已签署协议（链接入口 / 跳转方式 / 查看权限） | ✅ 新增入口（我的协议 / 弹窗按钮替换 / 协议详情页）、跳转方式（换取签名 URL 后：App 系统浏览器 / H5 新标签）、查看权限矩阵（本人 ✅｜他人 ❌｜后台需独立权限 + 审计｜未登录 ❌）；**并修复已签文件公开可读的隐私风险** | §6.4.4、§7.7、§8.5、§11.2 |
| 附加修复 | 已签 PDF 原将公开 URL 直接下发（`publicUrl()`） | ✅ 改为「私有读前缀 + `file_object`（objectKey）落库 + `signedGetUrl()` 短期签名 URL + 归属校验」 | §8.1、§8.5 |

### E.2 v2.4 需求

| 需求 | 要求 | 处置结论 | 章节 |
|---|---|---|---|
| **决策 10** | 引入统一「协议有效性」门禁 | ✅ **D14 已定稿**：`hasValidAgreement()` 单一入口 + 三处接入点（提现 / 邀请资格 / 开班课）+ Redis 缓存与 fail-closed；**I-05 风险随之关闭** | §0-D14、§9.4、§13-29 |
| **决策 10 风险提示** | — | ⚠️ **发现并处置高危冲突**：D11 两类人群**无签署记录**，严格判定会**误拦**（无法提现/邀请/学习）→ 引入 **`agreement_exempt` 豁免字段 + 回填 SQL + 新数据同步打标**，并在门禁中**前置判断** | §9.4.2、§8.3、§13-37、§15.2-40 |
| **需求 2（修订）** | 协议正文获取要求后端**直接读 e签宝内容**，与签署内容**完全一致** | ✅ **D15 已定稿**：新增 §6.4.5 预览接口；两条实现路径（**A 模板填充生成** / **B 模板原件**）以 M1 实测确定；**废弃 `articleText` 富文本作为正文来源**，R-05 双源风险从根消除 | §0-D15、§6.4.5、§7.5、§7.6 |
| 附加影响 | 正文由富文本改 PDF | ⚠️ **新增前端 PDF 渲染能力**（H5 引入 `pdf.js`、App 用原生组件 / web-view），工作量计入 M6（+0.5~1） | §7.6.2、§7.1、§14 |
| 附加风险 | 路径 A 依赖 e签宝能力，可能不存在 | ⚠️ 已登记风险 #40；**M1 必须确认接口名、调用限制与计费**；无则走路径 B 并在界面明示「变量将填入」 | §13-40、§7.6.1 |

---

## 附：官方文档索引

| 文档 | 地址 |
|---|---|
| SaaS API V3 对接流程（本次来源） | https://t.esign.cn/saOlurg |
| SaaS API V3 版对接指南 | https://open.esign.cn/doc/opendoc/apiv3-guide/tfb6gn |
| SaaS API V3 版 API 列表 | https://open.esign.cn/doc/opendoc/apiv3-guide/zkgi4m |
| SaaS API V3 版时序图 | https://open.esign.cn/doc/opendoc/apiv3-guide/dtsgz1 |
| 下载对接示例 DEMO | https://open.esign.cn/doc/opendoc/apiv3-guide/kwsb88 |
| 请求签名鉴权方式说明 | https://open.esign.cn/doc/opendoc/dev-guide3/tggw2e |
| OAuthToken 鉴权方式说明 | https://open.esign.cn/doc/opendoc/dev-guide3/dvb866 |
| 公有云 API 域名列表 | https://open.esign.cn/doc/opendoc/dev-guide3/ggdqzx |
| 基于文件发起签署（完整版） | https://open.esign.cn/doc/opendoc/pdf-sign3/su5g42 |
| 获取签署页面链接 | https://open.esign.cn/doc/opendoc/pdf-sign3/pvfkwd |
| 查询签署流程详情 | https://open.esign.cn/doc/opendoc/pdf-sign3/xxk4q6 |
| 下载已签署文件及附属材料 | https://open.esign.cn/doc/opendoc/pdf-sign3/kczf8g |
| 上传本地文件 | https://open.esign.cn/doc/opendoc/pdf-sign3/rlh256 |
| 签署方-签署结果通知 | https://open.esign.cn/doc/opendoc/notify3/zzcdf8 |
| 流程结束通知 | https://open.esign.cn/doc/opendoc/notify3/glqgy1 |
| 签署回调通知接收说明 | https://open.esign.cn/doc/opendoc/notify3/sblzg8 |
| 全网回调通知接收说明 | https://open.esign.cn/doc/opendoc/notify3/etrrn6c04lb0294i |
| 通知的安全机制（悟空版，header/验签参考） | https://open.esign.cn/docs/wk/接口文档/通知回调/通知安全机制.html |
| 查询个人认证信息（备用，本方案未使用） | https://open.esign.cn/doc/opendoc/auth3/vssvtu |
| 获取个人认证&授权页面链接（备用，本方案未使用） | https://open.esign.cn/doc/opendoc/auth3/rx8igf |
| 沙箱模拟环境使用说明 | https://open.esign.cn/doc/opendoc/dev-guide3/qwnnsb |
| 正式生产环境使用说明 | https://open.esign.cn/doc/opendoc/dev-guide3/mezw5n |
| 错误码查询工具 | https://open.esign.cn/tools/error-code |
| 基于流程模板发起签署（参考实现） | https://t.esign.cn/XXGomRaA |
| 基于文件发起签署（参考实现） | http://t.esign.cn/xLGkh8R |

---

## 附：实施前仍需业务复核的口径细节

| # | 事项 | 状态 / 默认建议 |
|---|---|---|
| ~~1~~ | ~~白名单跳过签署的用户是否纳入重签~~ | ✅ **已定稿（D11）**：无需签署，不纳入 |
| 2 | 重签拦截范围是否扩大 | 首期仅拦截提现申请、邀请/推广入口；其余不受限（§10.5） |
| 3 | 重签是否有完成时限要求 | 未设时限；如需强制，可后续加定时提醒（站内信/短信） |
| 4 | 重签费用预算 | 重签按份计费，需按存量人数评估套餐余量（§13-16） |
| **5** | **协议有效期起算口径** | 默认**以发起签署当日**起算（合同创建后不可改正文，见 §3.4.2）；如需以「签署完成日」起算，成本显著增加，需业务明确 |
| **6** | **身份证号留存期限** | 默认保存至协议到期后**不少于 5 年**且不早于法定要求；到期删除需审批（§5.5 第 6 条） |
| **7** | **身份证号明文查看权限范围** | 默认仅授予极少数运营/客服角色，且每次查看留审计；是否开放给全部客服需业务确认（§5.5 第 3 条） |
| **8** | **`users.card_no` 存量数据处置** | 默认**全量加密迁移**（含非分销业务产生的历史明文），见 §8.3；如需按范围筛选需业务确认 |
| ~~9~~ | ~~签署时机：先签后买 vs 先买后签~~ | ✅ **已定稿（D13）**：**保留两条路径并存**，不做二选一；已补双路径设计（§9.3）与落位兜底保护（§6.9 约束 4） |
| ~~10~~ | ~~是否引入统一「协议有效性」门禁~~ | ✅ **已定稿（D14）**：已引入 `hasValidAgreement()` 单一入口，**并配套 D11 豁免机制**（§9.4） |
| **11** | **D11 两类人群的线下兜底（v2.2 新增）** | 系统侧本期不做；建议由**法务/运营以线下协议或后台承诺书**另行兜底（§13-28） |
| **12** | **`signer_ref` 幂等键字段可用性（v2.2 新增）** | M1 沙箱实测确认；若 `order` / `accountId` 不可用，改为发起时主动传 `thirdOrderNo`（§13-31） |
| **13** | **OSS 私有读前缀与 CDN 策略（v2.3 新增）** | 需与运维确认 `esign/` 前缀的私有读策略、是否接入 CDN、CDN 回源鉴权配置（§8.5）。**M0 必须确认**，否则签名 URL 保护可能失效 |
| **14** | **App 内置 PDF 预览（v2.3 新增）** | 默认**不做**（走系统浏览器打开）；若产品要求「App 内直接查看」，需评估 `uni.downloadFile` + 原生预览方案（§7.7.2） |
| **15** | **协议正文实现路径 A 可行性（v2.4 新增，M0/M1 必确认）** | e签宝是否提供「模板 + 填充值生成文件」能力（**接口名、调用限制、计费**）。可用 → 路径 A（**变量也一致，一致性最高**）；不可用 → 路径 B（模板原件，变量空白，需界面明示「将填入您填写的信息」） |
| **16** | **`agreement_exempt` 回填覆盖率复核（v2.4 新增，上线前置）** | 回填脚本执行后须抽样核对：① D11 两类人群是否**全部命中**（漏标 → 误拦）；② 是否有**正常签署用户被误标为豁免**（误标 → 门禁失效） |
| **17** | **奖金结算是否纳入门禁（v2.4 新增，待业务确认）** | 当前 §9.4.3 第 5 项为「**仅告警不拦截**」（避免影响历史数据与资金安全）。若业务要求「无有效协议不得拿奖」，需另行评估对存量奖金的影响 |
