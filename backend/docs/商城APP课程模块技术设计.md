# 商城APP课程模块 · 技术设计文档 V1.3（design）

> 依据：《商城APP课程模块开发规划.md》（含决策①课程评论纳入本期、决策②开班课完课口径维持现状）与《商城APP课程模块用户端接口文档.md》（30 个用户端接口、错误码 401xx~405xx）
> 项目：mall_2601（PHP webman + ThinkORM 多应用：app/api 用户端 / app/admin 后台 / app/common 公共）
> 本文档将需求（WHAT）转化为技术实现方案（HOW），供任务拆解与编码阶段使用。

---

# 一、需求与存量功能关系分析

## 1.1 需求功能与存量功能对比

### 1.1.1 已实现功能

以下功能在存量代码中已完整实现，本期直接复用，不做结构改动。

| 需求功能 | 存量功能 | 代码位置 | 匹配度 |
|---------|---------|---------|--------|
| 课程订单支付走统一支付体系（微信/支付宝回调、支付记录） | `shop` 支付模块全链路（PayBusiness 收单 → 业务回调） | `app/common/service/pay/PayBusiness.php`、`app/common/interfaces/PayLogicInterface.php`、`config/pay.php` | 100%（机制复用，仅新增业务类） |
| 分销员"培训完成"状态流转 | `DistributorService::completeTraining()`（STATUS_WAIT_TRAINING → STATUS_WAIT_EXAM，幂等：已达标直接返回成功） | `app/api/service/distributor/DistributorService.php:384-411` | 100% |
| 礼包支付成功 → 分销链路触发点 | `ShopBusiness::success()` 中礼包付清分支调用 `UserDistributor::createApply` + `onGiftPackPurchased` | `app/common/pay/business/ShopBusiness.php:191-200` | 100%（本期在此处挂开班课开通钩子） |
| 学习进度"断点 + 完成标记"存储 | `user_course_progress` 表（uid+course_id 唯一，learned_duration/status/finish_time）与"取 max 防回退"逻辑 | `sql/feature_2601.sql:204-222`、`app/api/service/course/CourseService.php:226-247` | 100% |
| 定时任务注册与分发机制 | `system_settlement` 配置 + `process/Task.php` 启动注册 Crontab → 到点推 `time` 队列 → `TimeQueue::consume` 按 code 分发执行器 | `app/common/service/TaskService.php:109-179`、`process/Task.php`、`app/queue/redis/fast/TimeQueue.php` | 100%（机制复用，新增任务配置行与执行器） |
| redis 异步队列（含延迟） | webman/redis-queue，`queue('前缀')->send()` / `setDelay()`，消费者按目录自动注册 | `app/functions.php:131-134`、`config/plugin/webman/redis-queue/process.php` | 100% |
| 业务错误码返回通道 | `CHttpResponse::fail($msg, $code)` 支持自定义业务 code | `app/common/service/CHttpResponse.php:159` | 100% |
| 用户鉴权与公开/登录路由分组 | `ApiTokenCheck` 中间件 + webman 路由组按组挂载 | `app/api/route/course.php`、`app/middleware/ApiTokenCheck.php` | 100% |
| 后台管理框架（layuimini 渲染 + BaseService 单表 CRUD 模式） | `CourseAdminService extends BaseService`、admin 视图层 `$this->fetch()/assign()` | `app/admin/service/course/CourseAdminService.php`、`app/admin/controller/course/CourseController.php` | 100%（模式复用） |
| 图片相对路径 → 完整 URL 拼接 | `ossHost()` + `toFullUrl()`（OSS 配置读取） | `app/api/service/course/CourseService.php:32-58` | 100% |

### 1.1.2 需要扩展的功能

以下功能存量代码有部分对应实现，需在现有基础上改造。

| 需求功能 | 存量功能 | 差异说明 | 扩展方向 |
|---------|---------|---------|---------|
| 支付模块接入课程订单 | `config/pay.php` 仅 `handle['shop']/type['shop']/area_table['shop']` | 差异：①业务类不同（课程订单 vs 商城订单）；②流水类型 `courseOrderPay`；③area_table 映射 `course_order` | 新增 `handle['course'] = CourseBusiness`、`type['course'] = 'courseOrderPay'`、`area_table['course'] = 'course_order'`；新增 `app/common/pay/business/CourseBusiness.php` 完整实现 `PayLogicInterface` 7 方法（详见 2.1.3 流程A） |
| 权益码兑换课程包 | `VirtualCodeService::redeem()`（校验码状态 + 条件更新防并发） | 差异：①归属校验强制"码须属于本人 mall_order"，但课程包兑换码同样出自本人礼包订单，此校验可保留复用；②`action` 取全局配置 `virtual_code_redeem`，课程包需按码上 `action` 快照字段区分；③核销成功后的动作由通用核销承担，课程包需接管"批量开通权益"业务 | `VirtualCodeService` 扩展：`redeem()` 内识别 `COURSE_PACKAGE` action 后委托课程服务在**同一事务**完成批量开通（校验→定位课程包→写 `user_course_benefit`→落兑换记录）；条件更新防并发模式原样保留（详见 2.1.3 流程C） |
| 课程列表/详情接口 | `CourseService::getList/getDetail`（单表、无分类/类型/价格/章节） | 差异：①请求参数新增 category_id/sort；②响应新增 type/price/view_count/章节树/permission 按钮态/comments 汇总；③开班课不进公开列表；④list/detail 须改为公开接口（登录态仅影响学习状态回显） | 保留原方法语义并增强（字段向后兼容增量），分类/章节/权限态聚合逻辑下沉到新服务；路由拆"公开组 + 登录组"（详见 2.4 兼容性设计） |
| 进度上报 | `CourseService::syncProgress`（断点语义，course 级） | 差异：①新接口为 video 级 + 增量真实时长 `duration_delta`（拖动/挂机不计）；②需服务端限幅防刷；③完课判定从"is_finish 显式上报"扩展为"finish 事件或 position/duration≥0.95"自动判定；④完课触发积分发放（幂等） | 保留 `POST /api/course/syncProgress` 原样兼容（决策②口径不变更）；新增 `POST /api/course/progress/report` 独立走视频级进度 + 明细流水（详见 2.1.3 流程E） |
| 完课联动分销员 | `syncProgress` 内"全部启用课程完成 → completeTraining" | 差异：新进度上报完课也要触发同一判定（**决策②：口径维持"全部启用课程"不变更**，两处共用同一私有方法避免逻辑分叉） | 抽取"完课判定 + completeTraining 调用"为共用方法，新旧上报链路同源调用（详见 2.1.3 流程E 说明） |
| 积分账户入账 | `AccountService` 链式入账（coinId/typeCode/fromId/fromUid/waterClass/about/send → user_account + 流水） | 差异：积分发放需确定币种 coin_id、流水 typeCode（需扩展 `course_points` 类型）、幂等键 | 新增 `CoursePointsService`：封装"完课 → 查课程积分配置 → AccountService 入账 → 写 `course_points_log`"（唯一键防重复发放，详见 2.1.3 流程E） |
| 后台课程管理 | `CourseAdminService` 单表 CRUD + 软删除 + 排序/启停 | 差异：新增字段（type/price/category/积分/试看/VOD）；新增分类/章节/视频/课程包/订单/权益/评论审核/敏感词 8 类管理面 | 原课程 CRUD 按新字段扩展表单；其余按域新增 admin Controller/Service（见 2.2.1 后台归属清单） |
| 队列消费者注册 | `config/plugin/webman/redis-queue/process.php` 有 fast/bonus/im 三个消费目录 | 差异：课程模块需自有消费者目录 | 新增 `redis_consumer_course` 消费目录 `app/queue/redis/course/`，内含一键同步、VOD 转码回调处理等消费者 |
| 积分明细查询 | 无（仅 user_account 总账 + 通用流水） | 差异：需课程维度明细（course_id/course_title/points） | 新增 `course_points_log` 表 + 查询服务（2.3 数据模型） |

### 1.1.3 需要新增的功能或接口

存量代码完全没有对应实现、本期从零新增的部分，按域分组：

**展示域（课程中心）**
- `course_category` 分类管理与分类列表接口：输入分类 CRUD 数据，输出启用分类树（含 icon 完整 URL、is_show 开关）；依赖 Course 模型。
- 课程→章节→视频三级结构与章节树聚合：输入 course_id，输出章节树（含每视频试看标记、学习进度）；依赖 `course_chapter`/`course_video` 模型。
- 课程 Banner 接口（公开）：复用商城轮播图配置（`dis_site=course_home`）输出 Banner 列表（图片/标题/跳转类型/排序），不新建课程专属表。

**播放与学习域**
- 播放信息接口（播放鉴权 + 试看判定 + 断点 + 连播 next_video）：输入 video_id + 登录态，输出播放凭证/地址（无权限绝不返回）；依赖权益服务、VOD 服务。
- 视频级进度上报（5 秒心跳/seek/pause/exit/finish 事件、增量真实时长、服务端限幅）：输出课程进度/完课标记/积分到账/培训完成标记。
- 课程排行榜（按课程学习人数降序前 10）、"他们也在学"（用户去重 + 脱敏前 5 + `total` 全站学习人数去重）。课程排行榜基于 `course.view_count` 实时排序，不依赖 learn_log 聚合。
- 我的课程列表（按状态 待学习/学习中/已完成 分桶，含试看/购买/兑换；列表项含 `learned_lessons`/`lesson_count`（响应字段：已完成视频数 / 课程视频总数，表内无对应列）；附权益券列表 + 权益券数量统计）。
- 浏览记录列表（按 `browse_time` 倒序、同课程去重、仅含在售课程）：访问课程详情时自动 upsert `user_course_browse`（`uid+course_id` 唯一），无需前端上报。

**交易域（课程订单）**
- 独立课程订单全生命周期：创建（重复购买拦截 40201）/发起支付/列表（kind=order|redeem|all 合并视图）/详情/取消/删除（仅已取消/已关闭可删，软删除，否则 40205）；依赖统一支付 course 模块。
- 30 分钟超时关闭定时任务（system_settlement 配置 + TimeQueue 分发执行器）。

**兑换域（课程包）**
- `course_package`/`course_package_course` 模型与后台管理；权益激活接口、兑换记录接口；一键同步异步任务（差集补录 + 重试 + 可选站内信）。

**社交域（课程评论，决策①已确认纳入本期）**
- 评论发表（先审后发 + 敏感词拦截 + 学习校验）/列表（仅审核通过 + 昵称脱敏）/删除（本人 + 软删除）；依赖敏感词库服务、学习记录校验。
- 课程收藏：添加/取消/我的收藏列表/收藏状态判定/清空收藏；收藏关系落 `user_course_favorite`（`uid+course_id` 唯一，软删除），`course.favorite_count` 实时维护（下限 0，清空时按课程聚合批量回减）。

**基础设施**
- 阿里云 VOD 服务（上传凭证/转码回调/播放凭证）：composer 新增 `alibabacloud/vod20170321` 依赖；与现有 OSS 直存并行兼容。
- 课程模块错误码类（40101~40507 收敛定义）。
- 敏感词库服务（词库表 + 命中检测）。

## 1.2 存量功能详细分析

### 1.2.1 统一支付链路（本期最重的复用点）

- **接口契约**：`PayLogicInterface` 定义 7 个方法——`payment`（收银台取应付金额）、`before`（支付前置校验，返回 fromId/pay_amount/stage_amount/subject/goods_name/is_merge）、`after`（支付后置）、`success`（支付成功业务处理，**接口注释明确"禁止开启事务"**）、`failed`、`refund`、`callback`（从支付记录反查 uid/order_sn）。
- **业务规则**：`config/pay.php` 三段配置驱动——`handle[模块]` 业务类、`type[模块]` 流水类型、`area_table[模块]` 订单表名；`pay_record.from_table` 由 area_table 决定，回调时按 `from_id` 反查订单。
- **事务边界（关键约束）**：`PayBusiness::success()` 在 `Db::startTrans()` 外层事务中调用业务类的 `success()`（`app/common/service/pay/PayBusiness.php:236-269`），业务类**自身不得再开事务**，否则嵌套事务语义由 SavePoint 兜底但增加复杂度；业务 success 内 throw 异常会回滚整个支付确认。`ShopBusiness::success` 的幂等先例：礼包订单以 `paid_stage=2` 判重直接返回。
- **扩展点**：无需改动 PayBusiness；纯配置 + 新业务类即可接入全链路（含对账、退款记录基建）。
- **约束**：`ShopBusiness::success` 中非关键副作用（如兑换码生成失败）用 try-catch 记日志不阻断，CourseBusiness 沿用该风格处理站内信等非关键动作，但**权益开通属于关键动作必须参与事务**。

### 1.2.2 VirtualCodeService（权益码）

- **接口契约**：`redeem(string $code, int $uid): array{ok,msg,data}`；状态常量 0 有效/1 已使用/2 已作废；`generateForOrder` 幂等生成。
- **业务规则**：核销流程 = 查码 → 归属校验（码的 order_id 对应 mall_order.uid 必须是本人，uid=0 跳过供后台用）→ 状态/过期校验 → **条件更新**（`where status=0 and (expire_time=0 or expire_time>now)` 置 1，受影响行数为 0 即并发失败）→ 返回 action 快照。
- **关键约束**：条件更新防并发仅保证"码只被核销一次"，但**核销成功与业务动作（开通权益）目前不在同一事务**——课程包兑换要求"码状态更新 + 权益批量开通 + 兑换记录"原子完成，这是本次扩展的核心改造点：校验与条件更新逻辑保留，但把"置已使用 + 业务动作"移入同一数据库事务。
- **扩展点**：`mall_order_virtual_code.action` 字段是生成时的快照（取全局配置 `virtual_code_redeem.action`），表结构已具备按码区分动作的能力，无需加字段（规划文档已确认不加字段）；`action` 判定为 `COURSE_PACKAGE` 时委托课程服务接管。

### 1.2.3 CourseService::syncProgress（完课联动现状）

- **业务规则**：course 级断点更新（lock(true) 行锁 + 取 max 防回退）→ 完成时统计"启用中课程总数 == 用户已完成数"→ 调 `DistributorService::completeTraining()`。
- **约束（决策②）**：该判定口径"全部启用课程"本期**维持不变**；新进度上报链路完课时的联动必须复用同一判定实现，不允许出现第二套口径。
- **扩展点**：`course` 表上线普通课程（FREE/PAID）后，普通完课同样计入该判定（产品侧已知悉，见规划文档决策②影响说明）。

### 1.2.4 DistributorService（分销员状态机）

- **接口契约**：`getStatus/getExamConfig/...`；本期涉及 `completeTraining(uid)`（幂等：状态 ≥ WAIT_EXAM 直接成功）与 `onGiftPackPurchased(uid)`。
- **业务规则**：状态机 0 未开始 → 5 已注册（未开始/待签署/待培训/待考试/待注册/已注册）；开班课可见性校验需要"是否分销员"及"是否处于被回收状态"信息，由 `getStatus()` 与 `UserDistributor` 模型状态推导。
- **联动点**：礼包支付成功（ShopBusiness::success 付清分支）→ 本期新增"自动开通全部开班课权益"；取消分销资格入口（后台操作）→ 回收开班课权益（置失效）；重新成为分销员 → 恢复权益（进度天然保留在 progress 表，无需迁移）。

### 1.2.5 AccountService（积分/币种账户）

- **接口契约**：链式构造——`coinId()` 选币种、`typeCode()` 流水类型、`fromId()/fromUid()` 来源、`about()` 备注、`send($_money)` 入账；落 `user_account`（amount/in_amount 等字段）+ 币种流水表。
- **约束**：积分是"币种账户"体系的一类 coin；学习积分发放必须走该统一入口（PRD"共用商城积分账户"），不可直写 user_account；流水 typeCode 需要新扩展课程类型（对齐现有类型注册方式）。
- **开放点**：课程积分对应的具体 coin_id 需在开发前与现有积分链路负责人对齐（规划文档遗留问题④），设计中以"课程积分币种"配置项收敛，避免硬编码。

### 1.2.6 路由与鉴权现状

- `app/api/route/course.php` 当前 3 条路由全部挂在带 `ApiTokenCheck` 的组内——**list/detail 也在登录组内**。接口文档要求 list/detail/category/peers/comment-list 为公开接口，因此路由需重组为"公开组（无 ApiTokenCheck）+ 登录组"，公开组内需要登录态的场合（学习状态回显）由服务层通过可选 uid 兼容（从请求头解析 token，解析失败按游客处理）。

---

# 二、增量设计方案

## 2.1 实现模型

### 2.1.1 上下文视图

课程模块与外部系统的交互关系（高频：学习进度上报/列表；低频：支付回调/兑换/同步）：

```plantuml
@startuml
skinparam componentStyle rectangle

actor "商城APP用户端" as app
actor "后台运营" as admin

package "课程模块（本期）" {
  [CourseApi 用户端接口群] as api
  [CourseAdmin 后台管理] as adm
  [核心服务层\nCourseXxxService] as svc
}

package "现有系统（复用）" {
  [统一支付 PayBusiness
config/pay.php:course] as pay
  [VirtualCodeService
权益码核销] as vcode
  [DistributorService
分销员状态机] as dist
  [AccountService
积分/币种账户] as acct
  [TaskService + TimeQueue
定时任务分发] as task
  [AliyunStsService / OSS] as oss
  [mall_goods
商品表] as mg
}

package "外部服务" {
  [微信/支付宝\n支付渠道] as channel
  [阿里云 VOD\n上传/转码/播放] as vod
  [redis-queue\n异步任务] as queue
}

app --> api : HTTP /api/course/*（公开+登录两组）
admin --> adm : layuimini 后台
api --> svc
adm --> svc
svc --> pay : CourseBusiness（支付回调事务内开通权益）
pay --> channel : 收单/异步回调
svc --> vcode : redeem 委托 COURSE_PACKAGE
svc --> dist : completeTraining / 开通·回收·恢复开班课
svc --> acct : 完课积分入账（统一账户）
svc --> oss : 旧视频/封面（兼容期）
svc --> vod : 上传凭证/播放凭证（新视频）
svc --> mg : 课程包关联商品查询(goods_id FK)
queue --> vod : 转码完成回调（HTTP 回调入口 + 队列消费）
svc --> queue : 一键同步 / 转码处理（redis-queue course 前缀）
task --> queue : 到点推 time 队列（订单超时关闭按 code 分发）
@enduml
```

要点：
- 与支付的集成是**被动**的（支付回调驱动 CourseBusiness::success），与分销/积分的集成是**同步调用**（事务内），与 VOD/一键同步的集成是**异步**（redis-queue）。
- VOD 回调属于 HTTP 入口，须挂在免鉴权路由组并以签名校验保证安全；回调仅做"落库状态 + 推队列"，重活由消费者执行。

### 2.1.2 服务/组件总体架构

对应规划文档 2.4 的七个域，落到具体目录与命名空间（模型与跨端服务收敛 `app/common`，用户端/后台分别落 `app/api`、`app/admin`）：

| 域 | 目录 / 命名空间 | 核心类 |
|---|---|---|
| 展示域 | `app/common/model/course/`、`app/api/service/course/`、`app/admin/controller/course/` | `CourseCategory`、`Course`（扩展）、`CourseChapter`、`CourseVideo`；`CourseCatalogService`（分类+列表+详情+章节树聚合） |
| 权限域 | `app/common/model/course/`、`app/common/service/course/` | `UserCourseBenefit`；`CourseBenefitService`（统一授权入口：buy/redeem/distributor 三来源，唯一键防重，回收/恢复） |
| 交易域 | `app/common/model/course/`、`app/common/pay/business/`、`app/api/service/course/` | `CourseOrder`；`CourseBusiness`（PayLogicInterface）；`CourseOrderService`（下单/支付/列表/取消）；超时关闭执行器 `CourseOrderCloseJob` |
| 兑换域 | `app/common/model/course/`、`app/common/service/course/`、`app/common/service/mall/`（扩展） | `CoursePackage`、`CoursePackageCourse`；`CoursePackageService`（兑换/记录/一键同步）；`VirtualCodeService`（扩展 COURSE_PACKAGE 分支） |
| 学习域 | `app/common/model/course/`、`app/api/service/course/` | `UserCourseProgress`（保留）、`UserVideoProgress`、`CourseLearnLog`、`CoursePointsLog`、`UserCourseBrowse`；`CoursePlayService`（鉴权+播放信息）、`CourseLearnService`（进度上报/完课/课程排行榜/他们也在学/我的课程列表（状态分桶）/浏览记录）、`CoursePointsService`（积分发放） |
| 社交域 | `app/common/model/course/`、`app/common/service/course/`、`app/admin/controller/course/` | `CourseComment`、`CourseCommentImage`、`SensitiveWord`、`UserCourseFavorite`；`CourseCommentService`、`SensitiveWordService`、`CourseFavoriteService`（收藏/取消/列表/状态判定/清空） |
| 媒体域 | `app/common/service/course/` | `AliyunVodService`（上传凭证/播放凭证/转码回调验签）、`VodCallbackController`（免鉴权入口） |
| 商品域 | `app/common/model/mall/`（复用） | `MallGoods`（课程包 `goods_id` 外键关联，查询商品信息用于兑换成功页展示） |

组件依赖关系（调用频率标注）：

```plantuml
@startuml
skinparam componentStyle rectangle

[CourseCatalogService] --> [CourseBenefitService] : 权限态判定(高频)
[CoursePlayService] --> [CourseBenefitService] : 播放鉴权(高频)
[CoursePlayService] --> [AliyunVodService] : 播放凭证(高频)
[CourseLearnService] --> [CoursePointsService] : 完课发放(低频)
[CourseLearnService] --> [DistributorService] : completeTraining(低频,决策②口径)
[CourseOrderService] --> [PayBusiness] : 发起支付(中频)
[PayBusiness] --> [CourseBusiness] : 回调事务内(低频)
[CourseBusiness] --> [CourseBenefitService] : 权益开通(事务内,必须幂等)
[VirtualCodeService] --> [CoursePackageService] : COURSE_PACKAGE接管(低频)
[CoursePackageService] --> [CourseBenefitService] : 批量开通/差集补录
[CoursePackageService] --> redis-queue : 一键同步任务
[CoursePackageService] --> [MallGoods] : 查询关联商品信息(goods_id FK)
[CourseCommentService] --> [SensitiveWordService] : 敏感词拦截(中频)
[CourseOrderCloseJob] --> [CourseOrder] : 超时关闭(定时)
@enduml
```

配置项策略（收敛于 `sys_config`，避免硬编码）：
- `course_redeem_action = COURSE_PACKAGE`：课程包兑换码的动作标识（生成快照与核销识别共用）。
- `course_points_coin_id`：课程积分对应币种（对齐遗留问题④，开发前确认）。
- 进度上报限幅（**未做成配置项**）：现由 `CourseService::MAX_DURATION_DELTA` 常量控制，单次增量上限 60 秒，超限截断（当前未记录防刷日志；增量可信化未实现）。
- `vod_transcode_template`：VOD 转码模板 ID。

### 2.1.3 实现设计文档

#### 流程A：课程购买支付闭环（CourseBusiness 实现要点）

`config/pay.php` 新增：`handle['course'] = CourseBusiness::class`、`type['course'] = 'courseOrderPay'`、`area_table['course'] = 'course_order'`。CourseBusiness 各方法职责（以 ShopBusiness 为模板，去除礼包/分期/PV/奖金等无关分支）：

| 方法 | 设计要点 |
|---|---|
| `payment` | 按 order_sn 查 course_order（area_table 映射保证 pay_record 关联），返回 `finish` = 订单应付金额 |
| `before` | 校验订单状态：非待支付 → 业务码 40203（已支付）/ 40204（已关闭/已取消）；返回 `fromId=order_sn`、`pay_amount`、`stage_amount`、`subject='课程购买'`、`goods_name=课程名`、`is_merge=0` |
| `after` | 空实现（预留） |
| `success` | **关键流程，见下** |
| `failed` | 空实现（课程不退款，无失败补偿动作） |
| `refund` | 抛业务异常：课程不支持退款（402xx 语义），后台不出现退款入口 |
| `callback` | 按 from_id 查 course_order，返回 `['uid'=>..., 'order_sn'=>...]` 供支付记录回显 |

`success` 流程（在 PayBusiness 外层事务内执行，**自身不开事务**）：

```plantuml
@startuml
start
:按 order_sn 查 course_order（行锁）;
if (订单不存在?) then (是)
  :throw BusinessException 中断支付;
  stop
endif
if (status == 已支付?) then (是)
  :幂等返回成功;
  stop
endif
:置 status=1 已支付、pay_time=now;
:调 CourseBenefitService::grantByBuy(uid, course_id, order_sn)\n（同事务：唯一键 uid+course_id 防重，已存在则跳过）;
:更新 course.view_count+1（学习人数，幂等豁免）;
if (课程为开班课购买场景?\n(本期开班课仅随礼包开通，此分支预留)) then (否)
  :正常返回;
else (是)
  :预留分销联动钩子;
endif
stop
@enduml
```

幂等保障三重：①订单状态判重（已支付直接 return）；②`user_course_benefit` 唯一键 `uk_uid_course` 兜底（重复插入冲突即跳过）；③回调重放时上述两关全部短路。金额校验依赖 PayBusiness 已有的 `pay_amount` 比对，CourseBusiness 不重复校验。

#### 流程B：课程订单超时关闭（30 分钟）

复用 `system_settlement` + TaskService + TimeQueue 机制：
1. `system_settlement` 新增配置行：`code=course_order_close`、`type=1`、`settle_space=1`、`settle_type=0`（每 60 秒执行一次，间隔由配置控制）。
2. `TimeQueue::consume` 的 switch 中新增 `case 'course_order_close'` 分发到执行器。
3. 执行器逻辑：批量将 `status=0 且 create_time <= now-30min` 的订单条件更新为 `status=3 已关闭`（条件更新保证与用户取消/支付回调并发安全——若支付回调先到，订单已非待支付状态，关闭不生效）；单批限量循环处理避免大事务；受影响订单记录日志。
4. 并发安全说明：`CourseBusiness::success` 置已支付与关闭任务都基于"当前 status=0"条件更新，两者只可能有一个成功，天然互斥。

#### 流程C：权益码兑换课程包（VirtualCodeService 扩展）

改造原则：**校验与防并发模式不动，接管事务边界**。

```plantuml
@startuml
start
:用户提交 code（/api/course/package/redeem）;
:查码 → 不存在返回 40301;
:归属校验（码.order_id → mall_order.uid = 本人）\n不通过返回 40301;
if (status==已使用?) then (是) :40302; stop endif
if (status==已作废?) then (是) :40303; stop endif
if (已过期?) then (是) :40301; stop endif
:读取码上 action 快照字段;
if (action == COURSE_PACKAGE?) then (否)
  :走原有通用核销（全局配置动作，行为不变）;
  stop
endif
:Db::transaction 开始;
:按 goods_id 定位 course_package\n（包不存在或下架 → 回滚，返回 40304）;
:若 goods_id 非空 → 预查 mall_goods\n（用于兑换成功响应中携带商品信息）;
:条件更新码 status 0→1（乐观锁，受影响行数=0\n→ 回滚，返回 40305 重复兑换）;
:读 course_package_course 冻结快照课程清单;
:逐课程调 CourseBenefitService::grantByRedeem\n（唯一键防重，已开通跳过）;
:写 course_package_redeem_record 兑换记录\n（code 唯一键防重）;
:提交事务;
:返回 unlocked 课程列表;
stop
@enduml
```

并发防重三重：①码条件更新（乐观锁，只成功一次）；②`user_course_benefit` 唯一键；③兑换记录唯一键。三者均在同一事务内，任一失败整体回滚，不会出现"码已用但权益未开通"。

**快照规则**：兑换成功仅解锁当时包内课程；后续包新增课程**不自动解锁**，由后台"一键同步"处理；包移除课程**不回收**已解锁权益。若课程包 `goods_id` 非空（已关联商品），兑换成功响应中携带 `goods_id` 与 `goods_name`（商品名称，取自 `mall_goods.title`），前端可在兑换成功页展示关联商品信息。

**一键同步异步任务设计**：
- 后台触发 `CoursePackageService::syncToRedeemedUsers(packageId)` → 计算"已兑换用户 ∩ 未开通课程"差集 → 分批（每批 100 用户）`queue('course')->setDelay(0)->send(['type'=>'package_sync', 'package_id'=>..., 'course_ids'=>..., 'batch'=>...])`。
- 消费者（`app/queue/redis/course/PackageSyncConsumer.php`）逐批开通权益（唯一键天然幂等，失败可重试），写同步进度到缓存（供后台轮询展示"已处理/总数"），整批失败自动重试最多 3 次（延迟递增），可选推站内信通知用户新增课程。
- 幂等：同一 package_id+course_ids+batch 重复投递不产生重复权益（唯一键兜底）。

#### 流程D：播放鉴权与试看判定

```plantuml
@startuml
start
:入参 video_id，加载 video→chapter→course 链路;
if (课程不存在/已下架/视频未过审?) then (是) :40103; stop endif
if (course.type == open_class?) then (是)
  if (用户非分销员?) then (是) :40102; stop endif
  if (分销员但权益被回收且未恢复?) then (是) :40104; stop endif
else
  :查 user_course_benefit（uid+course_id, status=1）;
  if (无权益?) then (是)
    if (课程为免费课?) then (是)
      :注册用户即可播（免费课首次播放时\n自动写入 benefit 来源=free，幂等）;
    else
      :计算有效试看秒数（video.trial_seconds>0 取之；否则 course.trial_mode='second' 取 trial_value；否则 0）;
      if (有效试看秒数>0 且未购/未兑?) then (是)
        :is_trial=1，返回试看限制参数\n（trial_limit/trial_end），不返回完整 play_url 之外的限制;
      else (否)
        :40101（play_url 永不返回）;
        stop
      endif
    endif
  endif
endif
:计算断点 resume_position\n（video 级进度 → 无则 0）;
:取 next_video（章节内排序下一视频）;
:AliyunVodService::getPlayInfo\n（播放凭证/地址 + definition_list）;
:返回播放信息;
stop
@enduml
```

试看判定规则（**统一按视频配置**）：有效试看秒数 = `video.trial_seconds > 0 ? video.trial_seconds : (course.trial_mode = 'second' ? course.trial_value : 0)`；有效秒数 `>0` 且用户无权益（未购/未兑/非免费）时返回 `is_trial=1` + `trial_limit`/`trial_end`（=有效秒数），客户端播放到该位置弹购买引导；有效秒数为 0 且无权益则 `40101`（play_url 永不返回）。`chapter`（按章节试看）模式已废弃，`course_chapter.is_trial` 冗余标记不再使用。免费课权益自动落库的动机：把"权限获得路径"统一收敛到 `user_course_benefit` 单表判定，避免播放/详情/评论多处重复推断"免费课=注册用户可看"。

#### 流程E：进度上报、完课判定与积分发放

新增 `POST /api/course/progress/report`（旧 syncProgress 保留兼容，见 2.4）。服务端处理：

```plantuml
@startuml
start
:校验课程/视频存在（40103）;
:限幅校验 duration_delta\n(<= MAX_DURATION_DELTA，默认60秒)\n超限 → 截断为上限值;
if (event == finish 或 is_finish=1\n或 watched_duration/duration >= 0.95\n或 剩余秒数 <= min(5, 时长×5%)?) then (是)
  :置视频完成;
else (否)
  :写 user_video_progress（position=max 防回退、watched_duration 增量、last_position 实时、status/finish_time 按完课判定）;
endif
:累加课程级已学时长\n（course_progress.learned_duration = 该课程全部视频 watched_duration 之和）;
:写 course_learn_log 明细流水\n（uid/course_id/video_id/delta/event，学习动态与课程排行榜学习人数计数数据源）;
:重算课程进度（已完成视频数 / 课程视频总数）;
if (课程内全部有效视频已完成 且首次达标?) then (是)
  :课程置已完成（幂等：status 原值判断）;
  :CoursePointsService::grant（幂等）\n查 course.points>0 → AccountService::send 入账\n（course_points_log 唯一键 uid+course_id 防重复）;
  :开班课联动：调共用方法 "完课判定+completeTraining"\n【决策②：口径维持全部启用课程，与旧 syncProgress 同源】;
else (否)
  :保持学习中;
endif
:返回 learning_status/course_progress/completed/points_granted/training_done;
stop
@enduml
```

积分发放幂等设计：`course_points_log` 建 `uk_uid_course` 唯一键；发放动作 = 条件插入明细（冲突即已发放）→ 明细插入成功才调 `AccountService::send`；若入账异常，事务回滚后下次上报重试（明细不落库则视为未发放）。用户连续上报但课程已完成：`points_granted` 固定返回 0（不重复发）。

#### 流程F：VOD 接入与 OSS 兼容过渡

| 环节 | 设计 |
|---|---|
| 依赖 | composer 新增 `alibabacloud/vod20170321`（现仅有 sts-20150401） |
| 上传 | 后台章节视频管理 → `AliyunVodService::createUploadVideo(title, filename)` → 返回 upload_address/auth 给前端直传；同时落 `course_video` 行（`vod_video_id` + `transcode_status=上传中`） |
| 转码回调 | 免鉴权路由 `POST /api/course/vod/callback`：VOD 控制台配置 HTTP 回调（转码完成/审核完成事件）；验签（MD5 with 回调密钥）→ 推 `queue('course')` → 消费者更新 `course_video.transcode_status`（1 转码中/2 成功/3 失败）与 `definition_list`（多清晰度 JSON）；**转码失败 → 视频标记不可播 + 后台红点提示；审核未通过 → 自动下架所属课程（status=0）** |
| 播放 | `AliyunVodService::getPlayInfo(vodVideoId)`：优先播放凭证（临时授权，防盗链）；返回 play_url + definition_list |
| 兼容过渡 | `course_video.source_type`（1=OSS 旧路径 / 2=VOD）：source_type=1 时播放信息直接由 `video` 相对路径拼 OSS URL（沿用 `toFullUrl()`），不查 VOD；存量 `course.video` 数据迁移脚本将其升级为"单章节单视频"结构（source_type=1），旧字段保留不删 |

#### 流程G：课程评论（先审后发）

- 发表（8.2）：登录 → 学习校验（benefit 存在或存在任意学习流水，含试看）→ 40501 拦截 → 参数校验（≤500 字 40502、图片 ≤3 张 40503、评分 1~5 整数 40504）→ 敏感词命中 40505 直接拦截（不产生记录）→ 落库 `status=0 审核中` → 返回"审核通过后展示"提示。
- 列表（8.1）：公开接口；仅 `status=1` 且未删除；昵称脱敏复用通用脱敏规则（"张**"）；图片批量组装完整 URL。
- 删除（8.3）：本人校验（40507）、软删除；删除后详情页 `comments` 实时更新——`comments.count/good_rate` 直接由 `course_comment` 聚合查询（status=1 未删除；好评率 = score≥4 占比取整），不做冗余计数器，避免删除/审核驳回后的数据不一致；聚合查询加短 TTL 缓存（60 秒）抗读压力，缓存随删除/审核通过主动失效。
- 后台审核：通过/驳回操作置 status 1/2；驳回即对外不可见；敏感词库后台维护（增删改 + 批量导入）。

#### 流程H：开班课与分销员联动（Phase 5）

| 触发点 | 动作 |
|---|---|
| 礼包支付付清（ShopBusiness::success 现有分支） | 新增钩子：`CourseBenefitService::grantOpenClassByDistributor(uid)`——开通全部启用中 open_class 课程的权益（来源=distributor，唯一键幂等）；try-catch 包裹记日志，不阻断支付主流程（对齐现有 onGiftPackPurchased 的容错风格） |
| 完课（新旧两条上报链路） | 共用"完课判定 + completeTraining"方法，**决策②：口径维持全部启用课程，不改造** |
| 取消分销资格（后台） | `CourseBenefitService::revokeOpenClass(uid)`：来源=distributor 的权益置 status=0 失效（购买/兑换来源的不受影响）；进度数据保留 |
| 重新成为分销员 | `restoreOpenClass(uid)`：失效权益恢复 status=1（进度天然保留，无需重学） |

#### 流程I：课程收藏与取消收藏

- **添加收藏（9.1）**：校验课程存在且在售（`status=1` 且 `del_time IS NULL`，否则 `40103`）→ 按 `(uid,course_id)` 查 `user_course_favorite`：
  - 不存在 → 插入新行（`favorite_time=now`、`del_time=NULL`），`course.favorite_count +1`；
  - 已存在且 `del_time IS NULL` → 已收藏，幂等返回（计数不 +1）；
  - 已存在且 `del_time` 非 NULL → 重藏（置 `del_time=NULL`、`favorite_time=now`），`course.favorite_count +1`。
- **取消收藏（9.2）**：校验课程在售（否则 `40103`）→ 置 `del_time=now`；若影响行数>0（收藏→非收藏跳变）则 `course.favorite_count -1`（下限 0）；未收藏调用幂等成功。
- **计数一致性**：`favorite_count` 仅在状态跳变时增减，与有效收藏数一致；更新在事务内与收藏记录同提交。
- **我的收藏列表（9.3）**：`WHERE uid=? AND del_time IS NULL` 关联 `course`（过滤 `status=1 AND del_time IS NULL`），按 `favorite_time` 倒序分页。
- **收藏状态判定（9.4）**：`WHERE uid=? AND course_id=? AND del_time IS NULL` 是否存在；课程不存在返回 `is_favorite=0`。
- **清空收藏（9.5）**：事务内将当前用户全部有效收藏（`uid=? AND del_time IS NULL`）批量置 `del_time=now`；按课程聚合受影响行数，批量执行 `course.favorite_count -1`（下限 0）；无收藏时幂等成功，返回 `cleared` 数量。

**CourseFavoriteService（社交域·收藏）**

```php
// 添加收藏；返回最新 favorite_count 与 is_favorite（1）；课程不存在抛 40103
public function add(int $uid, int $courseId): CHttpResponse;
// 取消收藏；返回最新 favorite_count 与 is_favorite（0）；课程不存在抛 40103
public function cancel(int $uid, int $courseId): CHttpResponse;
// 我的收藏列表（按 favorite_time 倒序分页，仅含在售课程）
public function lists(int $uid, int $page, int $limit): CHttpResponse;
// 收藏状态判定
public function check(int $uid, int $courseId): CHttpResponse;
// 清空收藏（批量软删除 + favorite_count 按课程聚合批量回减，事务内；返回 cleared 数量）
public function clear(int $uid): CHttpResponse;
```

- 异常映射：40103（课程不存在或已下架）；计数维护（`favorite_count`）与收藏记录写入同事务，保证幂等一致。

## 2.2 接口设计

### 2.2.1 总体设计

**用户端 30 个接口 → 实现归属清单**（Controller 全部为 `app/api/controller/course/` 下新建或扩展，请求/响应契约以《用户端接口文档.md》为准，此处仅列归属）：

| # | 接口 | Controller 方法 | Service | 主要依赖模型 |
|---|---|---|---|---|
| 1 | GET /api/course/category/list | CategoryController::list | CourseCatalogService | CourseCategory |
| 2 | GET /api/course/list（增强） | CourseController::list（改造） | CourseCatalogService | Course/Category/Chapter/UserCourseProgress | 新增 keyword 参数（课程名称模糊匹配）、sort 扩展（latest/learning/click/comment/favorite）；响应新增 category_id/category_name/chapter_count/comment_count/favorite_count 字段 |
| 3 | GET /api/course/detail（增强） | CourseController::detail（改造） | CourseCatalogService | Course/Chapter/Video/Benefit/Comment/Favorite | 响应含 category_name/chapter_count/favorite_count |
| 4 | GET /api/course/ranking | LearnController::ranking | CourseLearnService | Course（view_count）/Category/Chapter | 按 `course.view_count` 降序，不依赖 learn_log 聚合；返回 category_name/chapter_count/comment_count/favorite_count |
| 5 | GET /api/course/play/info | PlayController::info | CoursePlayService | CourseVideo/Benefit/AliyunVodService |
| 6 | POST /api/course/progress/report | LearnController::report | CourseLearnService | Progress/LearnLog/Points |
| 7 | GET /api/course/learn/overview | LearnController::overview | CourseLearnService | Progress/Benefit/PointsLog/Video | 我的课程列表（按 learning_status 分桶：待学习/学习中/已完成；含试看/购买/兑换；列表项含 learned_lessons/lesson_count：已完成视频数 / 课程视频总数，均为响应字段实时统计） |
| 8 | GET /api/course/learn/peers | LearnController::peers | CourseLearnService | CourseLearnLog/User |
| 9 | GET /api/course/points/list | PointsController::list | CoursePointsService | CoursePointsLog |
| 10 | POST /api/course/order/create | OrderController::create | CourseOrderService | Course/CourseOrder/Benefit |
| 11 | POST /api/course/order/pay | OrderController::pay | CourseOrderService → PayBusiness | CourseOrder/pay_record |
| 12 | GET /api/course/order/list | OrderController::list | CourseOrderService | CourseOrder/兑换记录 | 每条订单与 §4.4 详情同构：`kind=order` 的 `course` 为对象，`kind=redeem` 的 `course` 为课程数组（不返回课程包元信息） |
| 13 | GET /api/course/order/detail | OrderController::detail | CourseOrderService | CourseOrder/Course/兑换记录 | `kind=redeem` 时 `course` 返回课程包内课程数组，不返回课程包元信息 |
| 14 | POST /api/course/order/cancel | OrderController::cancel | CourseOrderService | CourseOrder | 仅待支付可取消 |
| 15 | POST /api/course/package/redeem | PackageController::redeem | CoursePackageService ← VirtualCodeService 扩展 | mall_order_virtual_code/Package/Benefit/MallGoods | 校验码→定位课程包→并发防重→批量开通；若课程包 goods_id 非空，响应中携带关联商品信息 |
| 16 | GET /api/course/package/records | PackageController::records | CoursePackageService | 兑换记录表 |
| 17 | GET /api/course/class/list | ClassController::list | CourseCatalogService | Course/Benefit/Distributor |
| 18 | GET /api/course/comment/list | CommentController::list | CourseCommentService | CourseComment/CourseCommentImage/User |
| 19 | POST /api/course/comment/add | CommentController::add | CourseCommentService | CourseComment/SensitiveWord |
| 20 | POST /api/course/comment/delete | CommentController::delete | CourseCommentService | CourseComment |
| 21 | POST /api/course/favorite/add | FavoriteController::add | CourseFavoriteService | UserCourseFavorite/Course | 校验课程在售→按 (uid,course_id) 唯一键写入（插入/重藏）；favorite_count+1（幂等） |
| 22 | POST /api/course/favorite/cancel | FavoriteController::cancel | CourseFavoriteService | UserCourseFavorite/Course | 软删除（del_time）；影响行>0 时 favorite_count-1（下限 0，幂等） |
| 23 | GET /api/course/favorite/list | FavoriteController::lists | CourseFavoriteService | UserCourseFavorite/Course/Progress | 按 favorite_time 倒序分页，仅含在售课程 |
| 24 | GET /api/course/favorite/check | FavoriteController::check | CourseFavoriteService | UserCourseFavorite | 判定 is_favorite |
| 25 | GET /api/course/voucher/list | VoucherController::list | CourseVoucherService / 复用 mall_order_virtual_code | 经 `order_id` 关联 `mall_order.uid` 过滤（表无 uid 字段），关联商品/课程包 |
| 26 | GET /api/course/banner | BannerController::list | CourseCatalogService（复用轮播图配置） | 轮播图配置（`dis_site=course_home`） | 公开；不新建课程 Banner 表；返回 image/title/link_type/link_value/sort |
| 27 | GET /api/course/voucher/count | VoucherController::count | CourseVoucherService / 复用 mall_order_virtual_code | 经 `order_id` 关联 `mall_order.uid`，按 status 分组计数（有效/已使用/已作废/总数） |
| 28 | GET /api/course/browse/list | BrowseController::list | CourseBrowseService | UserCourseBrowse/Course/Category/Chapter | 按 browse_time 倒序分页，仅含在售课程；课程详情访问时自动 upsert（去重） |
| 29 | POST /api/course/order/delete | OrderController::delete | CourseOrderService → CourseOrder | CourseOrder | 仅 status∈{2,3} 可删（软删除置 del_time），否则 40205 |
| 30 | POST /api/course/favorite/clear | FavoriteController::clear | CourseFavoriteService | UserCourseFavorite/Course | 批量软删除 + favorite_count 按课程聚合批量回减（下限 0，事务内幂等） |

**路由重组**（`app/api/route/course.php` 拆两组）：
- 公开组（无 ApiTokenCheck）：category/list、list、detail、learn/peers、comment/list、ranking、banner——组内仍挂 ActionHook；服务层以"可选 uid"处理学习状态回显。
- 登录组（ApiTokenCheck + ActionHook）：play/info、progress/report、learn/overview、points/list、order/*（含 delete）、package/*、class/list、comment/add、comment/delete、favorite/*（含 clear）、voucher/list、voucher/count、browse/list、syncProgress（保留旧接口）。
- 免鉴权但独立验签组：POST /api/course/vod/callback（VOD 回调）。

**错误码实现方案**：新建 `app/common/constants/course/CourseErrorCode.php` 常量类，集中定义 40101~40507（分组：401xx 权限/402xx 交易/403xx 兑换/404xx 积分/405xx 评论），所有 `res()->fail(msg, code)` 调用一律引用常量而非裸数字；幂等/防刷类错误（40305）在前端提示文案中区分于常规失败。HTTP 层统一 200 + 业务 code，符合现有信封约定。

**后台管理实现归属**（`app/admin/controller/course/` + 对应 service/view，沿用 layuimini 渲染）：

| 管理面 | Controller | 要点 |
|---|---|---|
| 分类管理 | CategoryController | CRUD/排序/is_show；删除校验"分类下无课程" |
| 课程管理（扩展） | CourseController（现有增强） | 新增 type/price/points/trial_mode/trial_value/category_id/related_goods_ids 字段编辑；开班课仅分销可见提示 |
| 章节视频管理 | ChapterController/VideoController | 章节排序、视频 VOD 上传凭证签发、转码状态列表回显（轮询）、失败重传 |
| 课程包管理 | PackageController | CRUD + 关联课程多选 + 兑换用户数统计 + 一键同步按钮（进度轮询） |
| 课程订单 | OrderController | 列表/详情/手动关闭待支付订单；**无退款按钮**（业务不支持） |
| 用户权益 | BenefitController | 按用户查询权益（来源/状态）；手动失效/恢复（开班课回收用） |
| 评论审核 | CommentController | 审核列表（status 筛选）/通过/驳回；敏感词库维护页 |
| 数据统计 | StatController | 播放量/完课率/兑换率/积分发放/课程排行榜（按 view_count）/学习统计导出 |

### 2.2.2 接口清单

以下为新增核心服务的接口签名（服务层契约，Controller 薄壳调用；响应均为 CHttpResponse 信封）。

**CourseBenefitService（权限域统一入口）**

```php
// 购买开通：事务内调用；唯一键 uid+course_id 幂等，已存在返回 false（跳过）
public function grantByBuy(int $uid, int $courseId, string $orderSn): bool;
// 兑换开通：同上，source=redeem，记录 redeem_code
public function grantByRedeem(int $uid, int $courseId, string $code): bool;
// 分销开通开班课（全部启用 open_class）；幂等
public function grantOpenClassByDistributor(int $uid): int; // 返回本次新开数量
// 查询权益：有有效权益返回记录，否则 null
public function getBenefit(int $uid, int $courseId): ?array;
// 开班课回收/恢复（仅 source=distributor 生效）
public function revokeOpenClass(int $uid): int;
public function restoreOpenClass(int $uid): int;
```

- 前置条件：课程存在且启用；后置条件：`user_course_benefit` 新增一行或命中唯一键跳过；异常映射：课程不存在抛 40103 语义异常。

**CourseBusiness（交易域支付业务类，实现 PayLogicInterface）**

```php
public function payment($uid, $orderSn, $params): CHttpResponse;
public function before($uid, $payment, $orderSn, $params): CHttpResponse;
public function after($uid, $payment, $orderSn, $params): CHttpResponse;
public function success($uid, $payment, $orderSn, $payAmount, $checkResult): CHttpResponse;
public function failed($uid, $payment, $orderSn, $payAmount, $checkResult): CHttpResponse;
public function refund(int $uid, string $orderSn);          // 一律抛异常：课程不退款
public function callback($fromId, $payRecordInfo): CHttpResponse;
```

- `success` 前置条件：PayBusiness 外层事务已开启（自身禁开事务）；后置条件：订单已支付 + 权益已开通（或幂等跳过）；异常映射：订单不存在 → BusinessException 中断支付回调并记日志。

**CourseOrderService（交易域）**

```php
public function create(int $uid, int $courseId): CHttpResponse;   // 40201 重复购买拦截
public function pay(int $uid, string $orderSn, array $payParams): CHttpResponse; // 透传 PayBusiness
public function getList(int $uid, int $page, int $limit, int $status, string $kind): CHttpResponse;
public function getDetail(int $uid, string $orderSn): CHttpResponse;
public function cancel(int $uid, string $orderSn): CHttpResponse; // 仅待支付可取消
public function delete(int $uid, string $orderSn): CHttpResponse; // 仅已取消/已关闭可删除（软删除），否则 40205
public function closeTimeoutOrders(int $batchSize = 200): int;    // 定时任务执行器入口
```

- `create` 业务规则：课程在售（paid 且启用未删）校验 → 已有有效权益（buy/redeem）返回 40201 → 存在未支付同课程订单则复用该订单返回（防重复下单）→ 否则建 `status=0` 订单，`expire_at = create_time + 30min`；订单号规则 `C` + 日期 + 序列（对齐文档示例 `C20260915121600012345`）。
- `closeTimeoutOrders` 前置：由 TimeQueue 按 `course_order_close` code 定时调用；后置：超时待支付订单置 3 已关闭。
- `delete` 业务规则：订单属主校验；仅 `status∈{2,3}`（已取消/已关闭）可删除，否则返回 40205；软删除置 `del_time`，删除后不再出现在订单列表（§4.3）与详情（§4.4）。

**CoursePackageService（兑换域）**

```php
// 被 VirtualCodeService 在事务内委托调用；接管"校验包→条件更新码→批量开通→落记录"
public function redeemByCode(int $uid, array $codeInfo): CHttpResponse;
public function getRecords(int $uid, int $page, int $limit): CHttpResponse;
// 一键同步：计算差集 → 分批推 course 队列；返回总任务数
public function syncToRedeemedUsers(int $packageId, bool $notifyUser = false): int;
```

- `redeemByCode` 前置：调用方已完成码的基础校验（存在/状态/过期/归属）且位于数据库事务内；后置：码置已使用 + 权益开通 + 兑换记录落库，任一失败整体回滚；若课程包 `goods_id` 非空，响应中携带关联商品信息（`goods_id`、`goods_name` 取自 `mall_goods.title`）；异常映射：40304（包下线）、40305（并发重复）。

**CoursePlayService（学习域·播放）**

```php
// 返回播放信息；无权限时直接返回对应错误码响应，play_url 永不为空值下发
public function getPlayInfo(int $uid, int $videoId): CHttpResponse;
```

- 异常映射：40103（课程/视频不存在或不可播）、40102（非分销员访问开班课）、40104（分销权益被回收）、40101（未购买且不可试看）。

**CourseLearnService（学习域·进度与榜单）**

```php
public function report(int $uid, array $params): CHttpResponse; // video_id/course_id/position/duration_delta/event/is_finish
public function overview(int $uid): CHttpResponse;              // stats + list（列表项含 learned_lessons/lesson_count：取 user_video_progress 中 status=2 的已完成视频数 + 课程启用视频总数）
public function getPeers(int $limit = 5): CHttpResponse;        // 用户去重 + 脱敏 + total（全站学习人数去重，≥100 前端显示"99+人"）
public function getCourseRanking(int $limit = 10): CHttpResponse; // 课程排行榜：按 view_count 降序前 10，公开
public function getBrowseList(int $uid, int $page, int $limit): CHttpResponse; // 浏览记录：按 browse_time 倒序，同课程去重，仅含在售课程
```

- `report` 服务端兜底：`duration_delta > limit` 截断并记防刷日志（同 uid 高频异常计入监控）；完课判定与积分/培训联动见流程E。

**CourseCommentService（社交域）**

```php
public function getList(int $courseId, int $page, int $limit): CHttpResponse; // 公开，仅审核通过
public function add(int $uid, int $courseId, int $score, string $content, array $images): CHttpResponse;
public function delete(int $uid, int $commentId): CHttpResponse;
public function getSummary(int $courseId): array; // ['count'=>int, 'good_rate'=>int] 60s 缓存
```

- `add` 校验链：40501（未学习）→ 40502（超 500 字）→ 40503（图片超 3）→ 40504（评分非法）→ 40505（敏感词）；后置：status=0 审核中。
- `getSummary` 被详情接口复用；删除/审核动作后主动失效对应课程缓存键。

### 2.1.4 课程列表查询 SQL 优化方案

**查询条件与索引策略**：

| 查询条件 | SQL 模式 | 索引策略 | 说明 |
|----------|----------|----------|------|
| `keyword` 模糊匹配 | `WHERE title LIKE '%keyword%'` | B-tree 索引无法利用前缀匹配；数据量小时全表扫描+limit；数据量大时建议引入 FULLTEXT 索引或 Elasticsearch | 本期先以全表扫描+limit 兜底，limit 上限 50 控制返回量 |
| `category_id` 筛选 | `WHERE category_id = ?` | `idx_category` | 等值查询，索引命中 |
| `sort=latest` | `ORDER BY publish_time DESC` | `idx_publish_time`（建议新增） | 发布时间倒序 |
| `sort=click` | `ORDER BY view_count DESC` | `idx_view_count`（已有） | 学习人数降序 |
| `sort=comment` | `ORDER BY comment_count DESC` | `idx_comment_count`（新增） | 评论数降序 |
| `sort=favorite` | `ORDER BY favorite_count DESC` | `idx_favorite_count`（新增） | 收藏数降序 |
| `type` 过滤 | `WHERE type != 'open_class' AND status=1` | `idx_type` + `idx_status`（建议联合索引 `idx_type_status`） | 过滤开班课与下架课程 |

**推荐联合索引**：
```sql
-- 列表查询高频组合：类型+状态+发布时间（latest 排序）
ALTER TABLE `course` ADD KEY `idx_type_status_publish` (`type`,`status`,`publish_time` DESC);
-- 列表查询高频组合：类型+状态+学习人数（click 排序）
ALTER TABLE `course` ADD KEY `idx_type_status_view` (`type`,`status`,`view_count` DESC);
-- 列表查询高频组合：类型+状态+评论数（comment 排序）
ALTER TABLE `course` ADD KEY `idx_type_status_comment` (`type`,`status`,`comment_count` DESC);
-- 列表查询高频组合：类型+状态+收藏数（favorite 排序）
ALTER TABLE `course` ADD KEY `idx_type_status_favorite` (`type`,`status`,`favorite_count` DESC);
```

**派生字段 `category_name` / `chapter_count` 实现口径**：`category_name` 由 `course.category_id` 关联 `course_category.name` 取（未分类返回空串），随列表/详情查询 JOIN；`chapter_count` 本期采用聚合查询 `COUNT(course_chapter WHERE course_id=? AND del_time IS NULL)`（命中 `idx_course`），**不新增冗余列**；若后续数据量增大再评估在 `course` 增 `chapter_count` 由章节管理维护。

**分页优化**：
- 深分页（`page > 10`）时使用 `WHERE id > 上一页最大ID LIMIT N` 替代 `OFFSET`，避免 filesort。
- 前端默认 `limit=10`，上限 50，控制单次返回数据量。

**keyword LIKE 性能兜底**：
- 若 `mall_goods` 表数据量 < 1 万，直接走 `LIKE '%keyword%'` 全表扫描+limit，MySQL 执行计划中 type=ALL 可接受。
- 若数据量增长后出现性能问题，升级路径：①MySQL 5.6+ FULLTEXT 索引（`ALTER TABLE course ADD FULLTEXT(title)`）；②引入 Elasticsearch 全文检索。

**AliyunVodService（媒体域）**

```php
public function createUploadVideo(string $title, string $filename): array;  // upload_url/auth/video_id
public function getPlayInfo(string $vodVideoId): array;                     // play_url + definition_list + 凭证
public function refreshTranscodeStatus(string $vodVideoId): array;          // 主动轮询兜底（回调丢失补偿）
```

- 转码回调入口 Controller（免鉴权组）仅做验签 + 推队列，消费者 `VodCallbackConsumer` 落库状态与清晰度 JSON；审核未通过事件触发课程自动下架。

**SensitiveWordService（社交域基础设施）**

```php
public function hit(string $content): bool;       // 命中即 true（DFA 匹配，词库全量缓存）
public function reload(): void;                    // 词库变更后刷新缓存
```

**CourseErrorCode（常量类，示意）**

```php
final class CourseErrorCode
{
    public const NOT_PURCHASED = 40101;        // 未购买该付费课
    public const NOT_DISTRIBUTOR = 40102;      // 非分销员
    public const COURSE_NOT_FOUND = 40103;     // 课程不存在或已下架
    public const DISTRIBUTOR_REVOKED = 40104;  // 分销权益被回收
    public const DUPLICATE_PURCHASE = 40201;   // 重复购买
    public const ORDER_NOT_FOUND = 40202;
    public const ORDER_PAID = 40203;
    public const ORDER_CLOSED = 40204;
    public const ORDER_NOT_DELETABLE = 40205;  // 订单不可删除（仅已取消/已关闭可删除）
    public const CODE_INVALID = 40301;         // 兑换码无效
    public const CODE_USED = 40302;
    public const CODE_VOIDED = 40303;
    public const PACKAGE_OFFLINE = 40304;
    public const REDEEM_CONCURRENT = 40305;    // 重复兑换（并发只成功一次）
    public const POINTS_PARAM_ERROR = 40401;
    public const COMMENT_NOT_LEARNED = 40501;
    public const COMMENT_TOO_LONG = 40502;
    public const COMMENT_IMAGES_OVERFLOW = 40503;
    public const COMMENT_SCORE_INVALID = 40504;
    public const COMMENT_SENSITIVE = 40505;
    public const COMMENT_NOT_FOUND = 40506;
    public const COMMENT_NOT_OWNER = 40507;
}
```

调用示例（典型场景——权益码兑换的错误映射路径）：

```php
// CoursePackageService::redeemByCode 内，课程包校验失败映射
if (empty($package) || (int)$package['status'] !== 1) {
    return res()->fail('课程包已下线，如需帮助请联系客服', CourseErrorCode::PACKAGE_OFFLINE);
}
```

## 2.3 数据模型

### 2.3.1 设计目标

1. 支撑课程中心（分类/课程/章节/视频）、交易（订单）、兑换（课程包/兑换记录）、权限（权益）、学习（进度/明细/积分）、社交（评论）六个业务域的数据存取。
2. 与存量约定完全兼容：毫秒时间戳（`bigint(13)` + `msectime()`/`insertAuto`）、软删除（`del_time` 可空）、`int(11) unsigned` 主键、InnoDB + utf8mb4。
3. 幂等防重靠唯一键：权益开通 `uid+course_id`、积分发放 `uid+course_id`、兑换码 `code`、订单号 `order_sn` 唯一。
4. 两种语义的进度数据分离存储：断点语义沿用 `user_course_progress`（不破坏现有接口），增量真实时长走新表 `course_learn_log`（学习动态/统计数据源）；课程排行榜基于 `course.view_count`（学习人数去重），互不污染。
5. 兼容存量数据：`course` 表仅 ALTER 增列，`video` 字段保留；存量视频通过迁移脚本升级为"单章节单视频"结构（source_type=1 OSS）。

### 2.3.2 模型实现

**领域对象关系（类图）**：

```plantuml
@startuml
class Course {
  +id
  +category_id
  +type : free/paid/open_class
  +price : decimal
  +points : int
  +trial_mode / trial_value
  +view_count
}
class CourseCategory {
  +name / icon / sort / is_show
}
class CourseChapter {
  +course_id / title / sort / is_trial
}
class CourseVideo {
  +chapter_id
  +source_type : 1=OSS 2=VOD
  +vod_video_id / oss_path
  +transcode_status / definition_list
  +is_trial / duration
}
class UserCourseBenefit {
  +uid +course_id
  +source : buy/redeem/distributor/free
  +source_sn / package_id
  +status : 1有效 0失效
}
class CourseOrder {
  +order_sn +uid +course_id
  +amount / status / expire_at
}
class CoursePackage {
  +name +goods_id : bigint, NULL, FK → mall_goods.id
  +status
}
class CoursePackageCourse {
  +package_id +course_id
}
class MallGoods {
  +id : bigint PK
  +title
  +price
}

CourseCategory "1" --> "0..*" Course : 归类
Course "1" *-- "1..*" CourseChapter : 章节
CourseChapter "1" *-- "1..*" CourseVideo : 视频
Course "1" --> "0..*" UserCourseBenefit : 授权
UserCourseBenefit "0..*" --> "1" CourseOrder : source=buy 时溯源
Course "0..*" --> "0..*" CoursePackage : 通过 CoursePackageCourse 多对多
CoursePackage "1" *-- "1..*" CoursePackageCourse
CoursePackage "1" --> "0..1" MallGoods : 1:1 关联商品(goods_id 外键,可空)
CoursePackage "1" --> "0..*" CoursePackageRedeemRecord : 兑换
Course "1" --> "0..1" UserCourseProgress : 每用户每课一行
Course "1" --> "0..*" CourseLearnLog : 学习流水
Course "1" --> "0..1" CoursePointsLog : 完课积分（唯一）
Course "1" --> "0..*" CourseComment : 评论
CourseComment "1" *-- "0..3" CourseCommentImage : 评论图
@enduml
```

**完整 DDL（可重复执行脚本约定：新表 DROP IF EXISTS + CREATE，ALTER 用 information_schema 探测列存在性，对齐 `sql/migrate_type_refactor_gift.sql` 的防御式写法）**

**① course 表 ALTER（存量表，仅增列不破坏）**：

```sql
ALTER TABLE `course`
  ADD COLUMN `category_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '分类ID(course_category.id, 0=未分类)' AFTER `title`,
  ADD COLUMN `type` varchar(20) NOT NULL DEFAULT 'paid' COMMENT '课程类型(free免费/paid付费/open_class开班课/member_only预留)' AFTER `category_id`,
  ADD COLUMN `price` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '售价(元, type=paid 时有效)' AFTER `type`,
  ADD COLUMN `points` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '完课奖励积分(默认0=不发)' AFTER `price`,
  ADD COLUMN `trial_mode` varchar(10) NOT NULL DEFAULT '' COMMENT '试看模式(空=不试看/second=课程级默认按时长试看;chapter已废弃,统一按视频trial_seconds配置)' AFTER `points`,
  ADD COLUMN `trial_value` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程级默认试看秒数(仅trial_mode=second时作为视频未单独设置trial_seconds的兜底)' AFTER `trial_mode`,
  ADD COLUMN `is_member` tinyint(1) NOT NULL DEFAULT 0 COMMENT '会员专属(预留,本期恒0)' AFTER `trial_value`,
  ADD COLUMN `view_count` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '学习人数(支付/兑换/开班开通/免费首播去重后+1)' AFTER `is_member`,
  ADD COLUMN `comment_count` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '评论数(审核通过的评论总数,由后台评论模块维护,评论新增/删除/审核驳回时实时更新)' AFTER `view_count`,
  ADD COLUMN `favorite_count` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '收藏数(由收藏/取消/清空接口实时维护,下限0,幂等)' AFTER `comment_count`,
  ADD COLUMN `related_goods_ids` varchar(512) NOT NULL DEFAULT '' COMMENT '关联商品ID(JSON数组,预留)' AFTER `favorite_count`,
  ADD COLUMN `publish_time` bigint(13) NOT NULL DEFAULT 0 COMMENT '发布时间(毫秒,排序latest用)' AFTER `del_time`,
  ADD KEY `idx_category` (`category_id`),
  ADD KEY `idx_type` (`type`),
  ADD KEY `idx_view_count` (`view_count`),
  ADD KEY `idx_comment_count` (`comment_count`),
  ADD KEY `idx_favorite_count` (`favorite_count`);
```

**② course_category 分类表**：

```sql
DROP TABLE IF EXISTS `course_category`;
CREATE TABLE `course_category` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL DEFAULT '' COMMENT '分类名称',
  `icon` varchar(512) NOT NULL DEFAULT '' COMMENT '图标(OSS相对路径)',
  `sort` int(11) NOT NULL DEFAULT 0 COMMENT '排序(值越大越靠前)',
  `is_show` tinyint(1) NOT NULL DEFAULT 1 COMMENT '前台展示(0隐藏/1展示)',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '状态(0禁用/1启用)',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  `del_time` bigint(13) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sort` (`sort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='课程分类表';
```

**③ course_chapter 章节表**：

```sql
DROP TABLE IF EXISTS `course_chapter`;
CREATE TABLE `course_chapter` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `course_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程ID',
  `title` varchar(200) NOT NULL DEFAULT '' COMMENT '章节标题',
  `sort` int(11) NOT NULL DEFAULT 0 COMMENT '排序(值越大越靠前)',
  `is_trial` tinyint(1) NOT NULL DEFAULT 0 COMMENT '试看章节标记(已废弃,试看统一按视频trial_seconds配置,保留兼容存量)',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  `del_time` bigint(13) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_course` (`course_id`),
  KEY `idx_sort` (`sort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='课程章节表';
```

**④ course_video 视频表（三级结构终点，兼容 OSS 与 VOD 双源）**：

```sql
DROP TABLE IF EXISTS `course_video`;
CREATE TABLE `course_video` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `course_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程ID(冗余,免联查)',
  `chapter_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '章节ID',
  `title` varchar(200) NOT NULL DEFAULT '' COMMENT '视频标题',
  `source_type` tinyint(1) NOT NULL DEFAULT 1 COMMENT '视频源(1=OSS直存/2=VOD)',
  `oss_path` varchar(512) NOT NULL DEFAULT '' COMMENT 'OSS相对路径(source_type=1时使用)',
  `vod_video_id` varchar(128) NOT NULL DEFAULT '' COMMENT 'VOD视频ID(source_type=2时使用)',
  `duration` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '时长(秒,VOD转码完成后回填)',
  `cover_image` varchar(512) NOT NULL DEFAULT '' COMMENT '视频封面(OSS相对路径)',
  `transcode_status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '转码状态(0上传中/1转码中/2成功/3失败; source_type=1恒2)',
  `audit_status` tinyint(1) NOT NULL DEFAULT 2 COMMENT '审核状态(0无需审核/1审核中/2通过/3未通过;未通过自动下架课程)',
  `definition_list` text COMMENT '清晰度列表(JSON:[{name,url}]，VOD多码率回填)',
  `trial_seconds` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '单视频试看时长(秒,0=继承课程级配置/>0=该视频独立试看前N秒)',
  `is_trial` tinyint(1) NOT NULL DEFAULT 0 COMMENT '试看标记(派生:有效试看秒数>0时为1)',
  `sort` int(11) NOT NULL DEFAULT 0 COMMENT '章节内排序',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '状态(0禁用/1启用)',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  `del_time` bigint(13) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_course` (`course_id`),
  KEY `idx_chapter` (`chapter_id`),
  KEY `idx_vod_video_id` (`vod_video_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='课程视频表';
```

**④-b user_video_progress 视频级学习进度表（支撑按视频试看与"视频已学时长/正在学习的视频"）**：

```sql
DROP TABLE IF EXISTS `user_video_progress`;
CREATE TABLE `user_video_progress` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '用户ID',
  `course_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程ID',
  `video_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '视频ID',
  `watched_duration` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '累计真实观看秒数(该视频,增量累加,拖动/挂机不计)',
  `position` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '断点续播位置(秒,max防回退)',
  `last_position` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '最近一次上报播放位置(秒)',
  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '视频级学习状态(0未开始/1学习中/2已完成)',
  `finish_time` bigint(13) NOT NULL DEFAULT 0 COMMENT '完成时间(毫秒,首次完课时写入)',
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_uid_course_video` (`uid`,`course_id`,`video_id`),
  KEY `idx_uid` (`uid`),
  KEY `idx_course_video` (`course_id`,`video_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='视频级学习进度表(已学时长/断点/完课)';
```

**④-c user_course_favorite 用户课程收藏表（支撑收藏/取消/我的收藏/收藏状态判定）**：

```sql
DROP TABLE IF EXISTS `user_course_favorite`;
CREATE TABLE `user_course_favorite` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '用户ID',
  `course_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程ID',
  `favorite_time` bigint(13) NOT NULL DEFAULT 0 COMMENT '收藏时间(毫秒,取消后重藏更新)',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  `del_time` bigint(13) DEFAULT NULL COMMENT '软删除(取消收藏置非NULL)',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_uid_course` (`uid`,`course_id`),
  KEY `idx_uid` (`uid`),
  KEY `idx_course` (`course_id`),
  KEY `idx_favorite_time` (`favorite_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户课程收藏表';
```

**④-d user_course_browse 用户课程浏览记录表（支撑浏览记录列表 §3.6）**：

```sql
DROP TABLE IF EXISTS `user_course_browse`;
CREATE TABLE `user_course_browse` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '用户ID',
  `course_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程ID',
  `browse_time` bigint(13) NOT NULL DEFAULT 0 COMMENT '最近浏览时间(毫秒,重复浏览更新)',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  `del_time` bigint(13) DEFAULT NULL COMMENT '软删除',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_uid_course` (`uid`,`course_id`),
  KEY `idx_uid` (`uid`),
  KEY `idx_course` (`course_id`),
  KEY `idx_browse_time` (`browse_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户课程浏览记录表';
```

**⑤ user_course_benefit 权益表（购买/兑换/分销/免费四源统一）**：

```sql
DROP TABLE IF EXISTS `user_course_benefit`;
CREATE TABLE `user_course_benefit` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '用户ID',
  `course_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程ID',
  `source` tinyint(1) NOT NULL DEFAULT 1 COMMENT '来源(1=单独购买/2=兑换/3=分销开通/4=免费课自动)',
  `source_sn` varchar(64) NOT NULL DEFAULT '' COMMENT '来源单号(课程订单号/兑换码/礼包订单号)',
  `package_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '来源课程包ID(0=非包)',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '权益状态(1有效/0失效,开班课回收用)',
  `grant_time` bigint(13) NOT NULL DEFAULT 0 COMMENT '权益生效时间(毫秒)',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  `del_time` bigint(13) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_uid_course` (`uid`,`course_id`),
  KEY `idx_uid` (`uid`),
  KEY `idx_course` (`course_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户课程权益表';
```

> 说明：`uid+course_id` 唯一键即"权益统一收敛"的落地——同一用户对同一课程只保留一行，重复授权（支付回调重放/兑换并发/重复成为分销员）命中唯一键即跳过；`status` 支撑开班课回收/恢复；若未来出现"更高优先级来源覆盖"场景（如分销开通后单独购买），以 `update source` 覆盖而非插行。

**⑥ course_order 课程订单表（独立于 mall_order）**：

```sql
DROP TABLE IF EXISTS `course_order`;
CREATE TABLE `course_order` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `order_sn` varchar(40) NOT NULL DEFAULT '' COMMENT '订单编号(C+日期+序列)',
  `uid` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '用户ID',
  `course_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程ID',
  `course_title` varchar(200) NOT NULL DEFAULT '' COMMENT '课程名称快照',
  `course_cover` varchar(512) NOT NULL DEFAULT '' COMMENT '课程封面快照(OSS相对路径)',
  `amount` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '订单金额',
  `payment` int(11) NOT NULL DEFAULT 0 COMMENT '支付方式编号(100微信/101支付宝等)',
  `pay_time` bigint(13) NOT NULL DEFAULT 0 COMMENT '支付时间(毫秒,0=未支付)',
  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '状态(0待支付/1已支付/2已取消/3已关闭)',
  `expire_at` bigint(13) NOT NULL DEFAULT 0 COMMENT '支付截止时间(毫秒,create_time+30min)',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  `del_time` bigint(13) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_order_sn` (`order_sn`),
  KEY `idx_uid` (`uid`),
  KEY `idx_course` (`course_id`),
  KEY `idx_status_expire` (`status`,`expire_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='课程订单表';
```

**⑦ course_package / course_package_course 课程包**：

```sql
DROP TABLE IF EXISTS `course_package`;
CREATE TABLE `course_package` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL DEFAULT '' COMMENT '课程包名称',
  `goods_id` bigint(20) unsigned DEFAULT NULL COMMENT '关联商品ID(一对一,外键关联mall_goods.id;NULL=未关联商品)',
  `intro` varchar(1000) NOT NULL DEFAULT '' COMMENT '课程包说明',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '状态(0下线/1上架;下线后码不可兑换)',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  `del_time` bigint(13) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_goods` (`goods_id`),
  KEY `idx_goods` (`goods_id`),
  CONSTRAINT `fk_course_package_goods` FOREIGN KEY (`goods_id`) REFERENCES `mall_goods` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='课程包表';

DROP TABLE IF EXISTS `course_package_course`;
CREATE TABLE `course_package_course` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `package_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程包ID',
  `course_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程ID',
  `sort` int(11) NOT NULL DEFAULT 0 COMMENT '排序',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_package_course` (`package_id`,`course_id`),
  KEY `idx_course` (`course_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='课程包-课程关联表';
```

**⑧ course_package_redeem_record 兑换记录表**：

```sql
DROP TABLE IF EXISTS `course_package_redeem_record`;
CREATE TABLE `course_package_redeem_record` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '兑换用户ID',
  `package_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程包ID',
  `package_name` varchar(200) NOT NULL DEFAULT '' COMMENT '课程包名称快照',
  `goods_name` varchar(255) NOT NULL DEFAULT '' COMMENT '礼包商品名称快照(取自码)',
  `code` varchar(64) NOT NULL DEFAULT '' COMMENT '兑换码(唯一,防重放)',
  `course_count` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '解锁课程数快照',
  `redeem_time` bigint(13) NOT NULL DEFAULT 0 COMMENT '兑换时间(毫秒)',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  `del_time` bigint(13) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_code` (`code`),
  KEY `idx_uid` (`uid`),
  KEY `idx_package` (`package_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='课程包兑换记录表';
```

**⑨ course_learn_log 学习流水表（增量真实时长，学习动态/统计数据源）**：

```sql
DROP TABLE IF EXISTS `course_learn_log`;
CREATE TABLE `course_learn_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '用户ID',
  `course_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程ID',
  `video_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '视频ID',
  `duration_delta` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '本次真实观看秒数(服务端限幅后)',
  `event` varchar(10) NOT NULL DEFAULT 'heartbeat' COMMENT '事件(heartbeat/seek/pause/exit/finish)',
  `report_time` bigint(13) NOT NULL DEFAULT 0 COMMENT '上报时间(毫秒)',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_uid_course` (`uid`,`course_id`),
  KEY `idx_report_time` (`report_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='课程学习流水表(增量真实时长)';
```

> 说明：该表为高频写入（每 5 秒一条心跳），按规划文档 2.5 的结论独立于进度表，支撑"他们也在学"与学习统计；课程排行榜基于 `course.view_count`（学习人数去重），无需聚合本表。上线后数据量增长可通过定期归档（如 90 天前明细归档、汇总表承接）扩展，本期先建 `report_time` 索引 + 服务层短 TTL 缓存（peers 10 秒）抗读压力。

**⑩ course_points_log 学习积分明细表（唯一键即幂等键）**：

```sql
DROP TABLE IF EXISTS `course_points_log`;
CREATE TABLE `course_points_log` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '用户ID',
  `course_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程ID',
  `points` int(11) NOT NULL DEFAULT 0 COMMENT '发放积分数',
  `create_time` bigint(13) NOT NULL DEFAULT 0 COMMENT '发放时间(毫秒)',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_uid_course` (`uid`,`course_id`),
  KEY `idx_uid` (`uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='学习积分明细表';
```

**⑪ course_comment / course_comment_image 评论**：

```sql
DROP TABLE IF EXISTS `course_comment`;
CREATE TABLE `course_comment` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '发表用户ID',
  `course_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程ID',
  `score` tinyint(1) NOT NULL DEFAULT 5 COMMENT '评分(1~5星整数)',
  `content` varchar(600) NOT NULL DEFAULT '' COMMENT '评论内容(≤500字,校验在服务层)',
  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '审核状态(0审核中/1审核通过/2审核未通过)',
  `create_time` bigint(13) NOT NULL DEFAULT 0 COMMENT '发表时间(毫秒)',
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  `del_time` bigint(13) DEFAULT NULL COMMENT '软删除(用户删/后台删)',
  PRIMARY KEY (`id`),
  KEY `idx_course_status` (`course_id`,`status`),
  KEY `idx_uid` (`uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='课程评论表(先审后发)';

DROP TABLE IF EXISTS `course_comment_image`;
CREATE TABLE `course_comment_image` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `comment_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '评论ID',
  `path` varchar(512) NOT NULL DEFAULT '' COMMENT '图片路径(OSS相对路径)',
  `sort` int(11) NOT NULL DEFAULT 0 COMMENT '排序',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_comment` (`comment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='课程评论图片表(单评论≤3张)';
```

**⑫ course_sensitive_word 敏感词库**：

```sql
DROP TABLE IF EXISTS `course_sensitive_word`;
CREATE TABLE `course_sensitive_word` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `word` varchar(100) NOT NULL DEFAULT '' COMMENT '敏感词',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '状态(0停用/1启用)',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  `del_time` bigint(13) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_word` (`word`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='课程敏感词库';
```

**⑬ user_course_progress 表 ALTER（断点语义表扩展真实时长汇总字段）——设计稿，未执行**：

> 与线上实际结构不一致（2026-09 核对）：`user_course_progress` 实际列为
> `id/uid/course_id/learned_duration/status/finish_time/create_time/update_time/del_time`，**未新增** `watched_duration`/`finished_videos`。
> 视频级进度由新表 `user_video_progress` 承载；课程级"已完成视频数"改为响应字段 `learned_lessons`（按 `user_video_progress.status=2` 实时统计）。

```sql
-- 历史设计稿：未执行，勿照此迁移
-- ALTER TABLE `user_course_progress`
--   ADD COLUMN `watched_duration` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '累计真实观看秒数(增量累加,拖动/挂机不计)' AFTER `learned_duration`,
--   ADD COLUMN `finished_videos` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '已完成视频数(视频级完课计数)' AFTER `watched_duration`;
```

> `learned_duration` 实际语义：课程级累计已学时长（`progress/report` 按该课程全部视频 `watched_duration` 求和写入；旧接口 `syncProgress` 仍写位置值，兼容保留）；增量真实时长明细在 `course_learn_log`；"已完成视频数"由视频级完课判定统计得出，不落课程级列。

**⑭ 存量数据迁移（幂等：仅处理尚无章节的视频型课程）**：

```sql
-- 将存量 course.video 直存课程升级为"单章节单视频"结构（source_type=1 OSS）
-- 可重复执行：仅迁移没有章节的课程
INSERT INTO `course_chapter` (`course_id`,`title`,`sort`,`is_trial`,`create_time`,`update_time`)
SELECT c.`id`, '默认章节', 100, 0, c.`create_time`, c.`update_time`
FROM `course` c
WHERE c.`del_time` IS NULL
  AND c.`video` <> ''
  AND NOT EXISTS (SELECT 1 FROM `course_chapter` ch WHERE ch.`course_id` = c.`id` AND ch.`del_time` IS NULL);

INSERT INTO `course_video` (`course_id`,`chapter_id`,`title`,`source_type`,`oss_path`,`duration`,`transcode_status`,`audit_status`,`sort`,`status`,`create_time`,`update_time`)
SELECT c.`id`, ch.`id`, c.`title`, 1, c.`video`, c.`duration`, 2, 2, 100, 1, c.`create_time`, c.`update_time`
FROM `course` c
JOIN `course_chapter` ch ON ch.`course_id` = c.`id` AND ch.`del_time` IS NULL
WHERE c.`del_time` IS NULL
  AND c.`video` <> ''
  AND NOT EXISTS (SELECT 1 FROM `course_video` v WHERE v.`chapter_id` = ch.`id` AND v.`del_time` IS NULL);
```

**⑮ 定时任务配置（system_settlement，随 DDL 脚本交付）**：

```sql
INSERT INTO `system_settlement` (`type`,`code`,`name`,`process_id`,`settle_time`,`settle_space`,`settle_type`,`status`,`about`,`create_time`)
SELECT 1, 'course_order_close', '课程订单超时关闭', 0, NOW(), 60, 0, 1, '每60秒扫描一次：待支付超30分钟的课程订单置为已关闭', UNIX_TIMESTAMP()*1000
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `system_settlement` WHERE `code` = 'course_order_close');
```

**模型类清单**（`app/common/model/course/`，全部继承 BaseModel，`insertAuto` 自动毫秒时间戳）：`CourseCategory`、`Course`（扩展现有）、`CourseChapter`、`CourseVideo`、`UserCourseBenefit`、`CourseOrder`、`CoursePackage`、`CoursePackageCourse`、`CoursePackageRedeemRecord`、`CourseLearnLog`、`CoursePointsLog`、`CourseComment`、`CourseCommentImage`、`SensitiveWord`、`UserVideoProgress`、`UserCourseFavorite`、`UserCourseBrowse`；`UserCourseProgress`（现有，扩展）。

## 2.4 兼容性与迁移设计

**现有 3 个接口的兼容策略**（对齐接口文档第九章）：

| 现有接口 | 处置 | 兼容要点 |
|---|---|---|
| `GET /api/course/list` | 增强 | ①响应保留全部现有字段（id/title/cover_image/cover_image_url/video/video_url/intro/duration/sort/status/status_name/learning_status/learning_status_name/learned_duration/progress）原语义；②新增字段为增量（type/type_name/price/is_free/category_id/category_name/chapter_count/view_count/comment_count/favorite_count 等）；③参数兼容：旧参数 `sort_field`/`sort_order` 继续生效，新参数 `sort=latest|learning|click|comment|favorite` 优先级更高、`category_id` 为增量、`keyword` 为新增模糊匹配参数；④自动过滤 open_class 与下架课程（旧客户端只见普通课程，行为收窄为超集反向——存量均为普通课程，无实际变化） |
| `GET /api/course/detail` | 增强 | 旧响应为"课程平铺对象 + 学习进度"，新响应为结构化契约；兼容做法：顶层保留旧字段全集（含 video_url/learned_duration），新增 category_name/chapter_count/favorite_count/chapters/related_goods/permission/comments/rank 为增量字段；旧客户端读不到新字段不受影响，灰度期由前端切换 |
| `POST /api/course/syncProgress` | 原样保留 | 行为与口径完全不变（决策②）；仅内部将"完课判定 + completeTraining"抽取为共用方法供新链路复用；新客户端切换 `POST /api/course/progress/report`，接口文档已注明迁移期两接口并存，下线时间另行评估 |

**路由变更兼容**：list/detail 从登录组迁至公开组，对已登录旧客户端为无感变化（token 继续携带），对未登录场景是能力放宽（超集）；`syncProgress` 留在登录组不变。

**数据兼容**：`course` 仅增列；`user_course_progress` **无结构变更**（⑬中 `watched_duration`/`finished_videos` 两列未落地；实际新增的是视频级表 `user_video_progress`）；存量视频迁移为"默认章节 + OSS 视频"结构（⑭脚本，幂等可重跑）；旧 `course.video` 字段保留为只读兼容源（OSS 播放兜底），新写入一律走 `course_video`。

**配置兼容**：`config/pay.php` 新增 course 三段配置，不动 shop 现有键；`TimeQueue` switch 新增 case 不影响既有任务分发。

## 2.5 风险对策在设计中的落实

| 风险（规划 3.4） | 设计落实点 |
|---|---|
| 支付模块扩展复杂（高） | 流程A：CourseBusiness 以 ShopBusiness 为模板最小化裁剪；success 三重幂等（订单状态判重/权益唯一键/回调重放短路）；自身禁开事务遵循 PayBusiness 事务边界（1.2.1） |
| 真实观看时长防刷（高） | 流程E：`duration_delta` 服务端限幅（`CourseService::MAX_DURATION_DELTA` 常量，单次增量上限 60 秒/次，超限截断；防刷日志与增量可信化**未实现**）；进度（断点）与时长（增量）分离存储，挂机拖动不影响断点语义；上线后按 learn_log 异常占比监控 |
| 权益码并发安全（中） | 流程C：码条件更新（乐观锁）+ benefit 唯一键 + 兑换记录 code 唯一键，三重防重同事务，任一失败整体回滚 |
| VOD 异步链路（中） | 流程F：回调验签 + 推队列异步落库；`refreshTranscodeStatus` 主动轮询兜底回调丢失；转码失败标记不可播、审核未通过自动下架；source_type 双源设计保证 OSS 存量不受影响 |
| 积分账户口径（中） | `course_points_coin_id` 配置项收敛（不硬编码）；发放走 AccountService 统一入账；唯一键保证不重复加；开发前与积分链路负责人确认 coin_id 与流水类型（遗留问题④） |
| 完课口径与 PRD 不一致（低，已决策②） | 新旧两条上报链路共用同一"完课判定 + completeTraining"方法，杜绝口径分叉；判定逻辑位置与现状完全一致，无迁移风险 |
| 课程排行榜/peers 数据量（低） | 课程排行榜基于 `course.view_count` 实时排序（免聚合）；"他们也在学"走 learn_log + 短 TTL 缓存（10s）+ report_time 索引；归档策略预留（规划 2.5） |
| 评论审核运营成本（低） | 敏感词命中前置拦截（40505，不产生记录）降低人工审核量；词库缓存 + 后台维护页 |
| 课程列表 keyword LIKE 性能（中） | 2.1.4 节 SQL 优化方案：limit 上限 50 控制返回量；数据量小时全表扫描+limit；数据量大时升级 FULLTEXT 索引或 Elasticsearch；排序字段独立索引避免 filesort |

---

# 三、待确认设计决策点

以下为本次设计中新引入、未在需求规格阶段显式确认的技术决策，请评审时确认（均为低风险、有默认方案，不确认则按默认执行）：

| # | 决策点 | 默认方案 | 备选说明 |
|---|---|---|---|
| 1 | 课程积分对应的币种 coin_id | 配置项 `course_points_coin_id`，开发前与积分链路负责人对齐（规划遗留问题④） | 确认后写入 sys_config；积分发放入口统一走 AccountService |
| 2 | 兑换记录存储 | 独立新表 `course_package_redeem_record`（code 唯一，快照包名/课程数），供 5.2 兑换记录接口与订单列表 `kind=redeem` 的 `course` 数组回溯 | 也可仅依赖 `mall_order_virtual_code` 回查（少一张表，但缺包名/课程数快照，包改名后历史展示失真） |
| 3 | 免费课权限建模 | 首次播放时自动落 `user_course_benefit`（source=4 free），权限判定全站统一单表 | 备选：免费课不做权益落库、播放时实时推断（少写一行，但播放/详情/评论三处需重复推断"免费=可看"） |
| 4 | 课程订单号规则 | 前缀 `C` + 日期时间 + 序列（如 `C20260915121600012345`），与接口文档示例一致 | — |
| 5 | 课程类型存储方式 | `course.type` 用 varchar 存小写枚举（free/paid/open_class），与接口文档透出值一致、免转换 | 备选：tinyint + 常量映射（更省空间，需映射层） |
| 6 | 重复下单策略 | 同用户对同课程存在待支付订单时复用该订单（刷新过期时间），避免订单堆积 | 备选：每次新建（列表会出现多条待支付） |
| 7 | 超时关闭任务频率 | system_settlement 配置 60 秒/次扫描，单批 200 条循环 | 频率与批量可在配置侧调整 |
| 8 | 课程进度计算口径 | 视频级完课（`finish` / 观看量 ≥95% / 片尾剩余 ≤min(5s, 时长×5%)）+ 课程级"全部有效视频完成"；已完成视频数为响应字段 `learned_lessons`（表内无 `finished_videos` 列） | PRD 以 position/duration≥0.95 为单视频完课依据，课程级按视频聚合，符合 PRD 6.7 语义 |

---

> 文档结束。本文档与《商城APP课程模块开发规划.md》《商城APP课程模块用户端接口文档.md》共同构成课程模块的需求规格 + 技术设计基线；编码阶段按 Phase 0~6 顺序实施，接口契约以接口文档为准。


