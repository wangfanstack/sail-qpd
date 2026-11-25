# 方案评审意见：分销协议 e签宝接入方案

**评审对象**：《分销协议 e签宝接入方案》v1.1（2026-09-22）
**评审日期**：2026-09-30
**评审范围**：方案 §1~§11 全部内容，并对照现有代码实现（webman 后端 `mall_2601`）逐条核对
**评审结论**：⚠️ **有条件通过** —— 技术路线正确、可落地；存在 1 项阻塞问题 + 3 项严重问题 + 4 项中等问题，修订并复核通过后方可进入开发

---

## 整体评估

方案主体质量高于一般水平：选型正确（基于流程模板发起签署）、隐私取舍明智（不收集身份证号）、签署判定权收敛正确（以 e签宝回调为准）、可靠性设计到位（回调 + 主动查询双通道）。**技术路线推荐保留**。

主要不足集中在三处：① 对现有代码状态机细节（0 元分销员 `zero_signed` 分支）掌握不完整，**按现方案字面实现会造成功能性回退**；② 回调安全只给结论未给实现，且幂等键 `eventId` 在官方回调中并不存在；③ 在 webman 常驻进程模型下对性能与异步考虑不足。

---

## 一、优点（值得保留）

| # | 优点 | 说明 |
|---|---|---|
| 1 | **选型正确** | 固定法律文本 + 少量变量场景选用「流程模板发起签署」，规避了自行生成 PDF 与签署区坐标计算，文本版本交由运营在 e签宝后台维护，取舍正确 |
| 2 | **隐私合规取舍明智** | 不收集身份证号，实名/人脸交给 e签宝，避免成为身份证收集方，省去加密存储/脱敏/访问审计/隐私政策修订成本；法律凭证以已签 PDF + 数字证书为准，逻辑成立 |
| 3 | **签署判定权收敛正确** | 从「前端点击即成功」改为「以 e签宝回调为准」，是本方案最有价值的改造 |
| 4 | **可靠性设计到位** | 回调 + 主动查询双通道、`uk_sign_flow_id` 唯一键、「进行中流程复用」、分布式锁，方向正确 |
| 5 | **改动面收口好** | 抽取 `markSigned()` 复用现有落地逻辑，白名单链路（`applyUnlockWhitelistSkips` / `reconcileAndRegister` / `onGiftPackPurchased`）不动，blast radius 小 |
| 6 | **风险清单质量高** | 覆盖了 Content-MD5、毫秒时间戳、模板人工配置、沙箱无法律效力、按份计费等真实高频坑 |

---

## 二、问题清单（汇总）

| 编号 | 等级 | 问题 | 所在章节 |
|---|---|---|---|
| R-01 | 🔴 阻塞 | `markSigned()` 漏掉 0 元分销员 `zero_signed` 分支，将破坏「防绕过礼包」保护 | §8 改造要点 1 |
| R-02 | 🟠 严重 | 回调「验签」无实现；幂等键 `eventId` 在官方回调中不存在 | §5.4.3、§9-2 |
| R-03 | 🟠 严重 | `create` 接口内同步轮询 3~5s，阻塞 webman worker | §4 时序步骤 7 |
| R-04 | 🟠 严重 | 已签文件下载 + OSS 归档同步执行在回调处理内 | §4 时序步骤 10 |
| R-05 | 🟡 中等 | 富文本预览与模板 PDF 双源，存在法律文本漂移风险 | §6.4 |
| R-06 | 🟡 中等 | `true_name` 落库来源为前端未核验输入 | §4.1 |
| R-07 | 🟡 中等 | 缺少管理后台设计（签署记录查询/对账/重发） | §5.2 文件清单 |
| R-08 | 🟡 中等 | e签宝为单点依赖，无降级预案 | §8.4、§11 |
| R-09 | 🔵 建议 | `sign_url` 持久化（含敏感 token，`varchar(1024)` 可能不足） | §7.1 |
| R-10 | 🔵 建议 | 小程序 `web-view` 业务域名只列一个，实际可能不全 | §6.2 |
| R-11 | 🔵 建议 | 建议增加服务商抽象层，避免业务强耦合 e签宝字段 | 架构 |
| R-12 | 🔵 建议 | 工作量估算偏乐观（6~8 人日 → 实际 9~12 人日） | §10 |
| R-13 | 🔵 建议 | 未提法务对协议文本（二级分销）的确认 | §11 |

---

## 三、问题详情

### 🔴 R-01（阻塞）`markSigned()` 漏掉 0 元分销员 `zero_signed` 分支

**Location:** 方案 §8「改造要点 1」
**证据:** `app/api/service/distributor/DistributorService.php#L446-L487`

**Analysis:** 方案把落地逻辑概括为「写 `document_read_log`、置 `STATUS_WAIT_TRAINING`、`sign_time`、`reconcileAndRegister`」，但现有代码在推进状态之前**还有一个关键分支**：

```php
// FILEPATH: app/api/service/distributor/DistributorService.php

// 0 元分销员未升级态（C4 已确认）：签署仅置 zero_signed=1，status 保持 1
//（不推进「待培训」，防误开放开班课/培训）；购礼包落位后按条件兑现级别与状态流转。
$signUser = $this->userModel->where('id', $uid)
    ->field('level_v,is_zero_distributor')->find();
$isZeroSign = (int)($signUser['is_zero_distributor'] ?? 0) === 1
    && (int)($signUser['level_v'] ?? 0) === 0;
if ($isZeroSign && (int)$record['zero_signed'] === 1) {
    return res()->success('已签署承诺书');   // 幂等出口
}
// ... 写 document_read_log（存在则 update，否则 insert） ...
if ($isZeroSign) {
    $record->save([                          // status 保持 1，不推进
        'zero_signed' => 1,
        'sign_time'   => time(),
        'update_time' => time(),
    ]);
    return res()->success('签署成功');
}

$record->save([
    'status'      => UserDistributor::STATUS_WAIT_TRAINING,   // 仅正式用户推进
    'sign_time'   => time(),
    'update_time' => time(),
]);
```

**影响:** 若按方案字面实现 `markSigned()`，0 元分销员签署后会被错误推进到 `STATUS_WAIT_TRAINING`，**等于绕过购礼包**——而这正是代码中多处加固（`isZeroUnupgraded` / `isZeroDistributor` / `doRegister` 兜底，注释标注「R8 加固」「v8.0 点 3 全期拦截」）要防住的场景。属**功能性回退**，等级：阻塞。

**修改建议:**

1. `markSigned()` 必须逐行保留 `isZeroSign` 判定与 `zero_signed` 幂等分支；
2. 幂等条件补全为：`status >= STATUS_WAIT_TRAINING` **或** `zero_signed == 1`；
3. 补充单元测试覆盖两条路径：① 0 元未升级用户签署 → `zero_signed=1` 且 `status` 保持 1；② 正式用户签署 → `status=2`；
4. `document_read_log` 的「存在则 update、否则 insert」语义也要保留。

---

### 🟠 R-02（严重）回调「验签」无实现，且幂等键 `eventId` 不存在

**Location:** 方案 §5.4.3、§9 风险项 2
**证据:** e签宝开放平台《通知的安全机制》《签署回调通知接收说明》

**Analysis（问题 A — 验签未给实现）:** 方案仅写「鉴权：无（**必须验签**）」「免 Token，走验签」，但未给出任何实现口径。e签宝回调实际提供两种来源校验：

| 机制 | 内容 |
|---|---|
| IP 白名单 | 测试环境 `47.96.79.204`；正式环境 `118.31.35.8` |
| 签名验签 | HMAC-SHA256；请求头 `X-Tsign-Open-SIGNATURE` / `X-Tsign-Open-TIMESTAMP` / `X-Tsign-Open-SIGNATURE-ALGORITHM`；签名数据 = `时间戳字节 + query(按 key 字典序拼 value) + body 原始字节流`，密钥为 `appSecret` |

关键坑：**body 必须按原始字节处理，不能 `json_decode` 后重新序列化**（否则验签必失败）；比对需**恒定时间比较**（`hash_equals`）。

**Analysis（问题 B — `eventId` 不存在）:** 方案 §4 时序与 §5.4.3 均写「按 `eventId` / `signFlowId` 去重」，但**官方回调 Body 中无 `eventId` 字段**。可用幂等维度为 `flowId` / `order` / `accountId` / `thirdOrderNo`。

**Analysis（问题 C — 版本口径未标注）:** 上述 header 命名出自 e签宝「悟空版」《通知的安全机制》；**V3 版须以《签署回调通知接收说明》复核**，不可直接照搬。

**修改建议:**

1. 明确实现「IP 白名单 + HMAC-SHA256 验签」双保险；
2. 幂等改用 `signFlowId + action + order/accountId` 组合唯一键，移除全文 `eventId` 表述；
3. 回调处理用 `$request->rawBody()` 取原始字节（可参照 `app/api/controller/pay/PayController.php` 中 `wechatV3Notify` 的既有做法）；
4. 开发第一步增加「验签连通脚本」，先打通再写业务代码。

---

### 🟠 R-03（严重）`create` 接口内同步轮询 3~5 秒，阻塞 webman worker

**Location:** 方案 §4 时序步骤 7「轮询 `signFlowStatus == 1`（进入签署阶段，通常 3~5 秒）」

**Analysis:** webman 为常驻进程 + 事件循环模型，同步 `sleep` / 阻塞等待会占用 worker，直接影响该进程承载的其它请求；同理，若 `EsignClient` 使用同步 curl，也会阻塞事件循环。

**修改建议:**

1. 改为**有限次数、短退避的异步就绪判断**；未就绪则返回 `status=0`（创建中）+ `sign_flow_id`，由前端按 1s 退避重试 `create`（后端复用 `signFlowId`），端到端体验一致且不占 worker；
2. `EsignClient` 选用仓库已有依赖 `workerman/http-client`（异步，见 `composer.json`）；
3. 若必须同步，重试上限控制在 1 次、总耗时 < 1s。

---

### 🟠 R-04（严重）已签文件下载 + OSS 归档同步执行在回调内

**Location:** 方案 §4 时序步骤 10「下载已签文件 → OSS 归档，写 `file_url`」

**Analysis:** `file-download-url` 有效期 60 分钟；下载 PDF + 上传 OSS 属耗时 IO 操作。官方**回调重试策略未公开**，在回调内做重 IO 易超时并放大重复投递，且会拖慢回调响应、存在被判定失败的风险。

**修改建议:** 回调内只做验签 + 幂等 + 状态流转（`markSigned`），随后**投递队列异步归档**。仓库已具备条件（`config/plugin/webman/redis-queue/process.php` 已配置 `app/queue/redis/fast` 消费者目录），归档能力可直接复用 `app/common/service/AliyunOssService.php` 的 `buildObject()` / `putObject()`。

> 注意：`QueueService::send()` 会经过 `TaskService::checkSettleStatus($code)` 业务结算闸门，新队列 code 未登记会被拦截，本模块建议直接用 `Webman\RedisQueue\Redis::send()`。

---

### 🟡 R-05（中等）富文本预览与模板 PDF 双源，存在法律文本漂移风险

**Location:** 方案 §6.4「与现有协议预览的关系」

**Analysis:** 前端仍展示 `articleText(id=5/7/6)` 富文本（用户「读到的」），而具法律效力的是 e签宝模板 PDF（用户「签的」）。方案未定义两者的同步机制，运营只改一边即产生**用户阅读内容与签署内容不一致**的法律风险。

**修改建议:**

1. 明确「模板 PDF 为唯一事实来源」，富文本为展示副本，建立《协议文本变更 SOP》；
2. `esign_sign_flow` 增加 `template_version` 留档（方案已有 `template_id`，建议补版本号）；
3. 可选：弹窗内展示由模板生成的同版本 PDF 链接，彻底消除歧义。

---

### 🟡 R-06（中等）`true_name` 落库来源为前端未核验输入

**Location:** 方案 §4.1「姓名落库：写入 `users.true_name`（仅当为空时写入一次）」
**证据:** `app/api/service/user/AgentService.php#L37`

**Analysis:** 前端采集的姓名未经核验，而 e签宝允许用户在签署页当场「验证信息」更正。若把用户输入直接写入 `users.true_name`，库里可能存留**与实名不一致的姓名**，且该字段会被外显（`'nick_name' => ($item['true_name'] ?: $item['nick_name']) ?: $item['username']`）。

**修改建议:** 用户输入仅作**发起参数**；`users.true_name` 改为**以回调/查询返回的签署方实名姓名回写**（仍仅当为空时写一次）。方案对影响面的核查结论正确（提现走独立 `user_bank.true_name`，不受影响），无需更改。

---

### 🟡 R-07（中等）缺少管理后台设计

**Location:** 方案 §5.2 文件清单

**Analysis:** 文件清单仅有 API 侧（控制器/路由/模型/服务），无管理后台能力。签署纠纷举证、卡单排查、失败重发均需运营侧入口。

**修改建议:** 新增 `app/admin/route/esign.php` 与后台控制器，提供：签署记录列表（按 uid/手机号/状态/时间筛选）、详情（含回调流水）、已签文件下载、主动对账、失败重发。中间件组合参照既有范式（`app/admin/route/distributor.php`）：`AuthTokenCheck + AuthRoleCheck + ActionHook`。

---

### 🟡 R-08（中等）e签宝为单点依赖，无降级预案

**Location:** 方案 §8.4（「旧接口建议保留但降级为内部兼容 / 管理端补偿入口」）、§11

**Analysis:** e签宝不可用将导致分销入驻全链路卡死，方案未定义降级口径。

**修改建议:**

1. 增加配置开关 `ESIGN_ENABLED`；
2. 关闭时前端回退旧 `POST /api/distributor/sign`（勾选即签署），并强化留痕（记录协议版本 + IP/UA）；
3. 旧接口明确定位为**受控降级 / 管理端补偿**入口，前端默认不再调用；
4. 需业务方确认是否接受「降级为勾选签署」的法律效力下降。

---

### 🔵 R-09 ~ R-13（建议）

| 编号 | 建议 | 理由 |
|---|---|---|
| R-09 | `esign_sign_flow` 不持久化 `sign_url`，只存 `short_url`，长链按需重新获取 | 签署链接含一次性 token，落库属多余敏感面；`varchar(1024)` 也可能不足 |
| R-10 | 小程序 `web-view` 业务域名需**实测列举**（不止 `open.esign.cn`，可能含 `front.esign.cn` 等） | 只配一个域名大概率不全，会导致白屏 |
| R-11 | 建议抽 `EsignProvider` 接口（`createFlow` / `getSignUrl` / `queryDetail` / `verifyNotify`），业务层不直接依赖 e签宝字段 | 便于后续换商 / 接多家，降低耦合 |
| R-12 | 工作量由 6~8 人日上调至 **9~12 人日** | 新增回调验签 + 幂等表 + 异步归档 + 对账任务 + 管理后台 + 0 元分支修复 + 降级开关 |
| R-13 | 补充法务对《二级分销合作协议》文本的确认环节 | 二级分销属合规敏感，需法务背书 |

---

## 四、待确认事项（需业务/运营答复后方可冻结设计）

| # | 问题 | 影响 | 责任方 |
|---|---|---|---|
| 1 | 平台方签署主体企业是否已定？用户侧是否纯个人签署方？ | 模板制作与 `orgParticipant` 配置 | 商务 / 运营 |
| 2 | 客户端范围是否含微信小程序？ | `web-view` 域名配置；**是否需评估腾讯电子签**（小程序内免跳转，签约体验更优） | 产品 |
| 3 | 存量已签用户是否重签，还是仅增量用户走新流程？ | 数据迁移与状态机 | 产品 |
| 4 | e签宝套餐 / 计费与配额（沙箱与生产分开核算） | 上线成本 | 商务 |
| 5 | 是否接受「e签宝不可用时降级为勾选签署」？ | 决定 `ESIGN_ENABLED` 降级策略 | 业务 / 法务 |
| 6 | 协议文本是否已过法务？ | 合规 | 法务 |
| 7 | 服务商最终选型（e签宝 vs 腾讯电子签），若主战场为微信小程序建议先做半天实测比价 | 可能影响服务商选型 | 产品 / 技术 |

> 说明：原方案 §11 待确认事项第 2 项（`psnName` 必填、姓名前端收集、不收集身份证号）已定稿，本次评审无异议，予以确认。

---

## 五、修订复核清单

修订完成后，请方案作者按下表逐项自证，评审方据此复核：

- [ ] **R-01** `markSigned()` 含 `isZeroSign` / `zero_signed` 分支，并附两条路径的单测结论
- [ ] **R-02** 补充回调验签具体实现（IP 白名单 + HMAC-SHA256、body 原始字节、恒定时间比较）；全文移除 `eventId` 表述，改为 `signFlowId + action + signer` 唯一键；标注 V3 文档复核结论
- [ ] **R-03** 时序图中去除同步 `sleep` 轮询；明确 `status=0` 就绪重试流程
- [ ] **R-04** 归档改为队列异步；补充消费者类与队列名
- [ ] **R-05** 补充协议文本单一事实来源机制 + `template_version` 留档 + 变更 SOP
- [ ] **R-06** `true_name` 改为以核验姓名回写；明确「发起参数」与「落库值」分离
- [ ] **R-07** 补充管理后台接口清单与路由文件
- [ ] **R-08** 补充 `ESIGN_ENABLED` 降级开关与旧接口定位说明
- [ ] **R-09 ~ R-13** 按建议修订，或在方案中写明「不采纳 + 理由」
- [ ] 新增 / 更新：`esign_notify_log` 幂等表 DDL、对账定时任务说明、里程碑与工作量修订

---

## 六、评审结论

⚠️ **有条件通过。**

技术路线（基于流程模板发起 + H5 签署 + 回调为准）**正确且推荐保留**，方案主体质量高于一般水平。但：

- **R-01 属阻塞项**：若按现方案字面实现，将造成 0 元分销员绕过购礼包的**功能性回退**，必须修正；
- **R-02 ~ R-04** 涉及回调安全、服务可用性与 webman 运行时特性，须在开发前冻结实现口径。

建议修订顺序：**R-01 → R-02 → R-03 / R-04 → R-05 ~ R-08 → R-09 ~ R-13**，修订稿复核通过后即可进入 M0 / M1 开发。

---

| 角色 | 意见 | 日期 |
|---|---|---|
| 技术评审 | 有条件通过（见上述清单） | 2026-09-30 |
| 方案作者 | 待签署 | |
| 业务 / 产品 | 待确认第四节第 1~7 项 | |
