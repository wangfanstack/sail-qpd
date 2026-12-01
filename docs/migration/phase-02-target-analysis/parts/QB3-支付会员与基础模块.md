# QB3 B 商城支付、会员与基础模块

> 阶段 2 / T2-01、T2-03、T2-04、T2-07；执行者：backend-analyst；日期：2026-11-30；基准：22:17 工作区；证据为相对 E:\yudao-pro 的路径:行号。
>
> 只读分析：未连接数据库、未运行构建、未启动应用。pay 模块含未提交改动（PayOrderServiceImpl、PayRefundServiceImpl、PayNotifyServiceImpl、PayWallet*ServiceImpl、WalletPayClient、PayRefundMapper 等），本文以工作区现状为准。
>
> 文档与代码不一致提示：`AGENTS.md` §2 写的是「server 只引入 system、infra，member / pay / mall 参与构建但未引入」，而工作区的 `yudao-server/pom.xml`（未提交改动）已经引入 member、pay、product、promotion、trade、statistics、ai1-springai、im。本文以 pom 为准。

**路径缩写**（均为相对 `E:\yudao-pro` 的路径）：

| 缩写 | 实际路径 |
| --- | --- |
| `PAY/` | `yudao-module-pay/src/main/java/cn/sailstack/module/pay/` |
| `MEM/` | `yudao-module-member/src/main/java/cn/sailstack/module/member/` |
| `INFRA/` | `yudao-module-infra/src/main/java/cn/sailstack/module/infra/` |
| `SYS/` | `yudao-module-system/src/main/java/cn/sailstack/module/system/` |
| `TRADE/` | `yudao-module-mall/yudao-module-trade/src/main/java/cn/sailstack/module/trade/` |
| `PROMO/` | `yudao-module-mall/yudao-module-promotion/src/main/java/cn/sailstack/module/promotion/` |
| `FW-M/` | `yudao-framework/yudao-spring-boot-starter-mybatis/src/main/java/cn/sailstack/framework/mybatis/` |
| `FW-T/` | `yudao-framework/yudao-spring-boot-starter-biz-tenant/src/main/java/cn/sailstack/framework/tenant/` |
| `FW-S/` | `yudao-framework/yudao-spring-boot-starter-security/src/main/java/cn/sailstack/framework/security/` |
| `FW-W/` | `yudao-framework/yudao-spring-boot-starter-web/src/main/java/cn/sailstack/framework/web/` |
| `FW-C/` | `yudao-framework/yudao-common/src/main/java/cn/sailstack/framework/common/` |
| `B02` | `docs/migration/phase-02-target-analysis/B02-数据库完整结构.md` |
| `B09` | `docs/migration/phase-02-target-analysis/B09-实际数据抽样分析.md` |
| `SQL-PAY` / `SQL-MEMBER` | `script/sql/pay/2026_11_27-pay-create_table.sql` / `script/sql/member/2026_11_27-member-create_table.sql` |
| `SS-CRYPTO` | 本地 Maven 仓库 `org/springframework/security/spring-security-crypto/6.5.11/` 的 `-sources.jar` 内 `BCryptPasswordEncoder.java`、`BCrypt.java` |

**文档缺陷提示**：`B02` 逐表「索引」小表的「唯一」列对所有非主键索引都显示「是」（例如 `B02:2682`、`B02:5059`），但 `B02:18` 概览写明主键以外的唯一索引只存在于 `ai_*`、`im_*` 表，`B09:160`（TB-02）也记录业务表没有唯一索引，建表脚本同样只有普通 `KEY`（`SQL-MEMBER:227-228`、`SQL-PAY:179-181`）。本报告以概览、B09 与建表脚本为准：**pay / member / infra / system 相关表没有任何唯一索引**；`B02` 的「唯一」列不可作为依据，建议修正该文档。

## 1. 模块与调用链

模块均已引入 `yudao-server`（`yudao-server/pom.xml:36-46` member 与 pay、`:54-58` promotion、`:59-63` trade）。URL 前缀由包名决定：`controller.admin` → `/admin-api`，`controller.app` → `/app-api`。

### 1.1 会员

| 实体 / 操作 | 入口 | Service（关键方法） | DO → Mapper → 表 |
| --- | --- | --- | --- |
| 会员注册 / 登录 | `AppAuthController`（app，`/member/auth`）：register `MEM/controller/app/auth/AppAuthController.java:43-46`、login `:50-53`、smsLogin `:79-82`、socialLogin `:116-119`、weixinMiniAppLogin `:123-126` | `MemberAuthServiceImpl`：register `MEM/service/auth/MemberAuthServiceImpl.java:65-81`、login `:85-98`、login0 `:204-219`、smsLogin `:101-123` → `MemberUserServiceImpl`：createUserIfAbsent `MEM/service/user/MemberUserServiceImpl.java:80-88`、createUser（私有）`:97-117`、createUserForRegister `:121-137`、isPasswordMatch `:253-255` | `MemberUserMapper`（`MEM/dal/mysql/user/MemberUserMapper.java:24`，selectByMobile `:26-28`）→ `MemberUserDO`（`MEM/dal/dataobject/user/MemberUserDO.java:35`）→ `member_user` |
| 会员资料（app） | `AppMemberUserController`（`/member/user`）：update `MEM/controller/app/user/AppMemberUserController.java:42-44`、update-mobile `:49-51`、update-password `:63-65`、reset-password `:70-73` | `MemberUserServiceImpl`：updateUser `:171-180`、updateUserMobile `:183-202`、updateUserPassword `:217-228`、resetUserPassword `:230-242` | 同上 → `member_user` |
| 会员管理（admin） | `MemberUserController`（`/member/user`）：updateUser `MEM/controller/admin/user/MemberUserController.java:57-62`、updateUserLevel `:65-70`、updateUserPoint `:73-79`、get `:82-99`、page `:101-104`。**没有新增会员的接口**（类中仅有 update / update-level / update-point / 查询，`:57-140`） | `MemberUserServiceImpl.updateUser` `:267-285`；`MemberLevelServiceImpl.updateUserLevel` `MEM/service/level/MemberLevelServiceImpl.java:186-228`；`MemberPointRecordServiceImpl.createPointRecord` `MEM/service/point/MemberPointRecordServiceImpl.java:67-100` | 同上 → `member_user` |
| 跨模块 API | `MemberUserApiImpl`：getUser `MEM/api/user/MemberUserApiImpl.java:30`、getUserByMobile `:46`、validateUser `:51-56` | `MemberUserServiceImpl.getUser` `:157-160`、getUserByMobile `:69-72` | 同上 → `member_user` |
| 收件地址 | `AppAddressController`（`/member/address`）：create `MEM/controller/app/address/AppAddressController.java:32-34`、update `:38-40`、delete `:45-48`、get-default `:61-63`、list `:68-70`；管理端 `AddressController.getAddressList` `MEM/controller/admin/address/AddressController.java:32-36`（只读） | `AddressServiceImpl`：createAddress `MEM/service/address/AddressServiceImpl.java:32-46`、updateAddress `:49-64`、deleteAddress `:67-72`、getDefaultUserAddress `:92-95` | `MemberAddressMapper` → `MemberAddressDO`（`MEM/dal/dataobject/address/MemberAddressDO.java:22`）→ `member_address` |
| 等级 / 升降级 | `MemberLevelController`（`/member/level`）：create `MEM/controller/admin/level/MemberLevelController.java:30-33`、update `:37-40`、delete `:45-49`；`MemberLevelRecordController`（`/member/level-record`，`:27`）与 `MemberExperienceRecordController`（`/member/experience-record`，`:27`）只读 | `MemberLevelServiceImpl`：validateConfigValid `:144-152`、validateLevelHasUser `:155-160`、updateUserLevel `:186-228`、addExperience `:231-261`、calculateNewLevel `:270-292`；`MemberLevelRecordServiceImpl.createLevelRecord` `MEM/service/level/MemberLevelRecordServiceImpl.java:35-38`；`MemberExperienceRecordServiceImpl.createExperienceRecord` `MEM/service/level/MemberExperienceRecordServiceImpl.java:46-53` | `MemberLevelDO`（`MEM/dal/dataobject/level/MemberLevelDO.java:25`）→ `member_level`；`MemberLevelRecordDO`（`MEM/dal/dataobject/level/MemberLevelRecordDO.java:25`）→ `member_level_record`；`MemberExperienceRecordDO`（`MEM/dal/dataobject/level/MemberExperienceRecordDO.java:24`）→ `member_experience_record` |
| 分组 / 标签 | `MemberGroupController`（`/member/group`）：create `MEM/controller/admin/group/MemberGroupController.java:32-35`、update `:39-42`、delete `:47-51`；`MemberTagController`（`/member/tag`）：create `MEM/controller/admin/tag/MemberTagController.java:35-38`、update `:42-45`、delete `:50-54` | `MemberGroupServiceImpl`：createGroup `MEM/service/group/MemberGroupServiceImpl.java:40-43`、updateGroup `:49-54`、deleteGroup `:58-76`；`MemberTagServiceImpl`：createTag `MEM/service/tag/MemberTagServiceImpl.java:40-45`、updateTag `:51-58`、deleteTag `:62-98` | `MemberGroupDO`（`MEM/dal/dataobject/group/MemberGroupDO.java:23`）→ `member_group`；`MemberTagDO`（`MEM/dal/dataobject/tag/MemberTagDO.java:22`）→ `member_tag` |
| 积分 / 经验记录 | `MemberPointRecordController`（`/member/point/record`）page `MEM/controller/admin/point/MemberPointRecordController.java:40-43` 只读。写入只有两条路：管理端 `update-point`，以及跨模块 `MemberPointApiImpl` addPoint `MEM/api/point/MemberPointApiImpl.java:28-37`、reducePoint `:40-47` | `MemberPointRecordServiceImpl.createPointRecord` `:67-100` → `MemberUserServiceImpl.updateUserPoint` `:366-373` → `MemberUserMapper.updatePointIncr` `:83-89` / `updatePointDecr` `:98-105`，再 `memberPointRecordMapper.insert`（`:99`） | `MemberPointRecordDO`（`MEM/dal/dataobject/point/MemberPointRecordDO.java:23`）→ `member_point_record` |

### 1.2 支付

| 实体 / 操作 | 入口 | Service（关键方法） | DO → Mapper → 表 |
| --- | --- | --- | --- |
| 支付应用 | `PayAppController`（admin，`/pay/app`，`PAY/controller/admin/app/PayAppController.java:31`） | `PayAppServiceImpl`：createApp `PAY/service/app/PayAppServiceImpl.java:47-53`、updateApp `:59-67`、deleteApp `:93-105`、validPayApp(appKey) `:144-147`、validatePayApp `:155-165` | `PayAppMapper`（`PAY/dal/mysql/app/PayAppMapper.java:11`，selectByAppKey `:22-24`）→ `PayAppDO`（`PAY/dal/dataobject/app/PayAppDO.java:27`）→ `pay_app` |
| 支付渠道 | `PayChannelController`（`/pay/channel`，`PAY/controller/admin/channel/PayChannelController.java:28`）；app 端 `AppPayChannelController`（`:24`） | `PayChannelServiceImpl`：createChannel `PAY/service/channel/PayChannelServiceImpl.java:51-63`、updateChannel `:66-74`、deleteChannel `:100-106`、validPayChannel `:132-143`、getPayClient `:165-168` | `PayChannelMapper`（selectByAppIdAndCode `PAY/dal/mysql/channel/PayChannelMapper.java:17-18`）→ `PayChannelDO`（`PAY/dal/dataobject/channel/PayChannelDO.java:41`）→ `pay_channel` |
| 创建支付单 | 业务方调用 `PayOrderApiImpl.createOrder` `PAY/api/order/PayOrderApiImpl.java:24-26`（交易侧入口：`TRADE/service/order/TradeOrderUpdateServiceImpl.java:274-283`、钱包充值：`PAY/service/wallet/PayWalletRechargeServiceImpl.java:98-104`） | `PayOrderServiceImpl.createOrder` `PAY/service/order/PayOrderServiceImpl.java:126-149` | `PayOrderMapper`（`PAY/dal/mysql/order/PayOrderMapper.java`）→ `PayOrderDO`（`PAY/dal/dataobject/order/PayOrderDO.java:27`）→ `pay_order` |
| 提交支付 | `AppPayOrderController`（app，`/pay/order`，`PAY/controller/app/order/AppPayOrderController.java:39`） | `PayOrderServiceImpl`：submitOrder `:152-160`、submitOrder0 `:162-212`、createOrderExtension `:223-232`、validateOrderCanSubmit `:371-389`、validateChannelCanSubmit `:421-432` | `PayOrderExtensionMapper`（`PAY/dal/mysql/order/PayOrderExtensionMapper.java`）→ `PayOrderExtensionDO`（`PAY/dal/dataobject/order/PayOrderExtensionDO.java:30`）→ `pay_order_extension` |
| 渠道回调 | `PayNotifyController`（`/pay/notify`，`@PermitAll` + `@TenantIgnore`，`PAY/controller/admin/notify/PayNotifyController.java:45`、`:65-66`）notifyOrder `:67-81` | `PayOrderServiceImpl`：notifyOrder(channelId, notify) `:445-450`、notifyOrder(channel, notify) `:458-472`、notifyOrderSuccess `:474-486`、updateOrderSuccess `:494-516`、`:526-556` | 更新 `pay_order_extension`、`pay_order`，并创建 `pay_notify_task` |
| 退款 | 业务方调用 `PayRefundApiImpl`（`PAY/api/refund/PayRefundApiImpl.java`）；管理端 `PayRefundController`（`/pay/refund`，`PAY/controller/admin/refund/PayRefundController.java:37`）只读 | `PayRefundServiceImpl`：createRefund `PAY/service/refund/PayRefundServiceImpl.java:124-152`、createOrRetryRefund `:320-354`、validatePayOrderCanRefund `:438-453`、validateRefundCanCreate `:463-480`、invokeRefund `:239-310`、notifyRefund `:508-514`、notifyRefundSuccess `:587-619` | `PayRefundMapper`（selectByAppIdAndMerchantRefundId `PAY/dal/mysql/refund/PayRefundMapper.java:27-31`）→ `PayRefundDO`（`PAY/dal/dataobject/refund/PayRefundDO.java:33`）→ `pay_refund` |
| 通知业务方 | 定时 `PayNotifyJob` `PAY/job/notify/PayNotifyJob.java:25-29`；以及创建任务后的事务提交回调 | `PayNotifyServiceImpl`：createPayNotifyTask `PAY/service/notify/PayNotifyServiceImpl.java:96-129`、executeNotify `:131-152`、`:187-203`、executeNotify0 `:205-224`、executeNotifyInvoke `:232-259`、processNotifyResult `:270-299` | `PayNotifyTaskMapper`（`PAY/dal/mysql/notify/PayNotifyTaskMapper.java:16`）→ `PayNotifyTaskDO`（`PAY/dal/dataobject/notify/PayNotifyTaskDO.java:26`）→ `pay_notify_task`；`PayNotifyLogDO`（`PAY/dal/dataobject/notify/PayNotifyLogDO.java:22`）→ `pay_notify_log` |
| 钱包 | app：`AppPayWalletController`（`/pay/wallet`，`PAY/controller/app/wallet/AppPayWalletController.java:24`）、`AppPayWalletRechargeController`（`/pay/wallet-recharge`，`:39`）；admin：`PayWalletController` update-balance `PAY/controller/admin/wallet/PayWalletController.java:53-66`；跨模块：`PayWalletApiImpl` addWalletBalance `PAY/api/wallet/PayWalletApiImpl.java:25-33`、getOrCreateWallet `:36-39` | `PayWalletServiceImpl`：getOrCreateWallet `PAY/service/wallet/PayWalletServiceImpl.java:66-75`、createWalletIfAbsent `:89-100`、orderPay `:113-123`、orderRefund `:129-169`、reduceWalletBalance `:172-215`、addWalletBalance `:218-259`、freezePrice `:261-267`；`PayWalletTransactionServiceImpl.createWalletTransaction` `PAY/service/wallet/PayWalletTransactionServiceImpl.java:69-75`；`PayWalletRechargeServiceImpl` createWalletRecharge `:79-109`、updateWalletRechargerPaid `:119` 起、refundWalletRecharge `:198` 起 | `PayWalletDO`（`PAY/dal/dataobject/wallet/PayWalletDO.java:18`）→ `pay_wallet`；`PayWalletTransactionDO`（`PAY/dal/dataobject/wallet/PayWalletTransactionDO.java:18`）→ `pay_wallet_transaction`；`PayWalletRechargeDO`（`PAY/dal/dataobject/wallet/PayWalletRechargeDO.java:20`）→ `pay_wallet_recharge`；`PayWalletRechargePackageDO`（`PAY/dal/dataobject/wallet/PayWalletRechargePackageDO.java:19`）→ `pay_wallet_recharge_package` |

### 1.3 文件与系统（仅迁移相关部分）

| 实体 / 操作 | 入口 | Service | DO → Mapper → 表 |
| --- | --- | --- | --- |
| 文件 | `FileController`（admin，`/infra/file`，`INFRA/controller/admin/file/FileController.java:32`）：upload `:43-46`、create `:61-63`、get `:67-71`、delete `:86-89`、page `:103-106`；跨模块 `FileApiImpl` createFileRecord `INFRA/api/file/FileApiImpl.java:38-41` | `FileServiceImpl`：createFile `INFRA/service/file/FileServiceImpl.java:76-90`、doCreateFile `:121-146`、createFile(VO) `:185-196`、createFileRecord `:199-212` | `FileDO`（`INFRA/dal/dataobject/file/FileDO.java:25`，类上 `@TenantIgnore` `:24`）→ `infra_file` |
| 文件配置 | `FileConfigController`（admin） | `FileConfigServiceImpl.getMasterFileClient` `INFRA/service/file/FileConfigServiceImpl.java:209`（selectByMaster `INFRA/dal/mysql/file/FileConfigMapper.java:21`） | `FileConfigDO`（`INFRA/dal/dataobject/file/FileConfigDO.java:37`，类上 `@TenantIgnore` `:36`）→ `infra_file_config` |
| 管理员账号 | system 模块管理端认证 Controller（未展开） | `AdminUserServiceImpl` 使用同一个 `passwordEncoder`（`SYS/service/user/AdminUserServiceImpl.java:85`、isPasswordMatch `:645-646`、encode `:656`） | `AdminUserDO`（`SYS/dal/dataobject/user/AdminUserDO.java:29`，继承 TenantBaseDO）→ `system_users` |
| 社交账号绑定 | 会员登录时绑定：`MEM/service/auth/MemberAuthServiceImpl.java:92`、`:117`、`:142`、`:170` → `socialUserApi.bindSocialUser` | `SocialUserServiceImpl.bindSocialUser` `SYS/service/social/SocialUserServiceImpl.java:62-79` | `SocialUserDO`（`SYS/dal/dataobject/social/SocialUserDO.java:22`）→ `system_social_user`；`SocialUserBindDO`（`SYS/dal/dataobject/social/SocialUserBindDO.java:23`）→ `system_social_user_bind` |
| 租户 / OAuth2 客户端 | 全局表，无迁移入口 | — | `TenantDO`（`SYS/dal/dataobject/tenant/TenantDO.java:30`，`@TenantIgnore` `:29`）→ `system_tenant`；`OAuth2ClientDO`（`SYS/dal/dataobject/oauth2/OAuth2ClientDO.java:27`，`@TenantIgnore` `:26`）→ `system_oauth2_client` |

## 2. 数据对象与表

金额一律为 `int` 分；积分、经验为整数计数；时间列为 `datetime`（秒级精度）。各表均带审计列 `creator`、`create_time`（NOT NULL，默认 CURRENT_TIMESTAMP）、`updater`、`update_time`（NOT NULL，默认 CURRENT_TIMESTAMP 且 `on update CURRENT_TIMESTAMP`）、`deleted`（bit(1)，NOT NULL，默认 b'0'），下表不再重复。除「全局表」外，所有表都有 `tenant_id bigint NOT NULL DEFAULT 0`（无论 DO 是否继承 TenantBaseDO，见 §7）。

### 2.1 会员

| 表 | DO（基类） | 关键字段含义与单位 | 目标库约束（B02） |
| --- | --- | --- | --- |
| `member_user` | `MemberUserDO`（TenantBaseDO，`:35`） | `mobile`（`:47`）、`email`（`:51`）、`password` BCrypt 哈希（`:57`）、`status` CommonStatusEnum（`:63`）、`registerIp`（`:67`，varchar(32)）、`registerTerminal` TerminalEnum（`:72`，可空）、`loginIp` / `loginDate`（`:80`）、`nickname`（`:87`）、`avatar`（`:95`）、`name`、`sex`、`birthday`、`areaId`、`mark`（`:100-120`）、`point` 积分（`:127`，整数，默认 0）、`tagIds` 逗号分隔的标签 id（`:133-134`，varchar(255)）、`levelId`（`:141`）、`experience` 经验（`:145`，整数，可空）、`groupId`（`:151`） | NOT NULL：`tenant_id`、`mobile varchar(11)`、`password varchar(100)`、`status`、`register_ip`、`nickname varchar(30)`、`avatar varchar(255)`（`B02:2650-2662`）；库字符集 utf8mb4（`B02:15`） |
| `member_address` | `MemberAddressDO`（BaseDO，`:22`） | `userId`、`name`、`mobile`、`areaId`（Long）、`detailAddress`、`defaultStatus`（`:32-54`） | NOT NULL：`name varchar(10)`、`mobile varchar(20)`、`area_id bigint`、`detail_address varchar(250)`、`default_status`（`B02:2413-2419`） |
| `member_level` | `MemberLevelDO`（BaseDO，`:25`） | `name`、`level`、`experience` 升级所需经验、`discountPercent` 折扣（默认 100）、`icon`、`backgroundUrl`、`status` CommonStatusEnum（`:35-62`） | `experience NOT NULL DEFAULT 0`、`discount_percent DEFAULT 100`、`status DEFAULT 0`（`B02:2507-2514`） |
| `member_level_record` | `MemberLevelRecordDO`（BaseDO，`:25`） | `userId`、`levelId`、`level`、`discountPercent`、`experience` 本次变动经验（可负）、`userExperience` 变动后经验、`remark`、`description`（`:37-69`） | `level_id`、`remark`、`description` 均 NOT NULL（`B02:2533-2540`） |
| `member_group` | `MemberGroupDO`（BaseDO，`:23`） | `name`、`remark`、`status`（`:33-43`） | `remark` 也 NOT NULL（`B02:2487-2489`） |
| `member_tag` | `MemberTagDO`（BaseDO，`:22`） | 只有 `name`（`:32`），**没有状态列**（`B02:2632-2633`） | `name varchar(30) NOT NULL` |
| `member_point_record` | `MemberPointRecordDO`（BaseDO，`:23`） | `userId`、`bizId`（varchar(255)）、`bizType`、`title`、`description`、`point` 变动积分（正得负耗）、`totalPoint` 变动后积分（`:35-67`） | 除 `description` 外全部 NOT NULL（`B02:2560-2566`） |
| `member_experience_record` | `MemberExperienceRecordDO`（BaseDO，`:24`） | `userId`、`bizType`、`bizId`（**varchar(64)**）、`title`（varchar(30)）、`description`、`experience`、`totalExperience`（`:36-62`） | 业务列全部 NOT NULL，含 `description varchar(512)`（`B02:2457-2464`） |
| `member_config` | `MemberConfigDO`（BaseDO，`:22`） | 积分抵扣开关、`pointTradeDeductUnitPrice`（分）、`pointTradeDeductMaxPrice`、`pointTradeGivePoint`（`:32-46`） | 配置表，与迁移无关 |

### 2.2 支付

| 表 | DO（基类） | 关键字段含义与单位 | 目标库约束（B02） |
| --- | --- | --- | --- |
| `pay_app` | `PayAppDO`（BaseDO，`:27`） | `appKey`（`:37`，业务方用它标识应用）、`name`、`status`、`remark`、`orderNotifyUrl` / `refundNotifyUrl` / `transferNotifyUrl`（`:55-64`） | NOT NULL：`name`、`status`、`refund_notify_url`（`B02:2693-2698`） |
| `pay_channel` | `PayChannelDO`（TenantBaseDO，`:41`） | `code` 渠道编码、`status`、`feeRate` 百分比、`appId`、`config` JSON（经 `PayClientConfigTypeHandler`，`:77-78`） | `code`、`status`、`fee_rate`、`app_id`、`config varchar(10240)` 均 NOT NULL（`B02:2719-2724`） |
| `pay_order` | `PayOrderDO`（BaseDO，`:27`） | `appId`、`channelId`（可空）、`channelCode`、`userId` / `userType`、`merchantOrderId` 业务单号（`:68`）、`subject`、`body`、`notifyUrl`（`:80`，取自 `pay_app.order_notify_url`）、`price` 分（`:87`）、`channelFeeRate` / `channelFeePrice` 手续费（分，HALF_UP 取整，`FW-C/util/number/MoneyUtils.java:30-31`）、`status`、`userIp`、`expireTime`、`successTime`、`extensionId`、`no` = 支付成功时拓展单的 `no`（`:127`）、`refundPrice` 累计退款额（分，`:133`）、`channelUserId`、`channelOrderNo`（`:141-145`） | NOT NULL：`app_id`、`merchant_order_id varchar(64)`、`subject varchar(32)`、`body varchar(128)`、`notify_url varchar(1024)`、`status`、`user_ip varchar(50)`、`expire_time`（`B02:2798-2812`） |
| `pay_order_extension` | `PayOrderExtensionDO`（BaseDO，`:30`） | `no` = 提交给渠道的商户订单号（`:45`）、`orderId`、`channelId`、`channelCode`、`userIp`、`status`（PayOrderStatusEnum）、`channelExtras` JSON、`channelErrorCode` / `channelErrorMsg`、`channelNotifyData`（`:51-94`） | NOT NULL：`no`、`order_id`、`channel_id`、`channel_code`、`status`（`B02:2840-2845`） |
| `pay_refund` | `PayRefundDO`（BaseDO，`:33`） | `no`、`appId`、`channelId`、`channelCode`、`orderId`、`orderNo`、`userId` / `userType`、`merchantOrderId`、`merchantRefundId`、`notifyUrl`（取自 `pay_app.refund_notify_url`）、`status`、`payPrice` 原支付金额、`refundPrice` 本次退款金额（分）、`reason`、`userIp`、`channelOrderNo`、`channelRefundNo`、`successTime`、`channelErrorCode` / `channelErrorMsg`、`channelNotifyData`（`:47-167`） | NOT NULL：`app_id`、`channel_id`、`channel_code`、`order_id`、`merchant_order_id`、`notify_url`、`status`、`reason varchar(256)`、`channel_order_no`（`B02:2872-2887`） |
| `pay_notify_task` | `PayNotifyTaskDO`（TenantBaseDO，`:26`） | `appId`、`type`、`dataId`、`merchantOrderId` / `merchantRefundId` / `merchantTransferId`、`status`、`nextNotifyTime`、`lastExecuteTime`、`notifyTimes`、`maxNotifyTimes`、`notifyUrl`（`:48-100`）；重试间隔常量 `NOTIFY_FREQUENCY`（秒）`= {15, 15, 30, 180, 1800, 1800, 1800, 3600}`（`:33-36`） | NOT NULL：`app_id`、`type`、`data_id`、`merchant_order_id`、`status`、`notify_times`、`max_notify_times`、`notify_url`（`B02:2767-2778`） |
| `pay_notify_log` | `PayNotifyLogDO`（BaseDO，`:22`） | `taskId`、`notifyTimes`、`response`、`status`（`:33-49`） | 四个业务列均 NOT NULL（`B02:2744-2747`） |
| `pay_wallet` | `PayWalletDO`（BaseDO，`:18`） | `userId` / `userType`、`balance` 余额、`freezePrice` 冻结、`totalExpense` 累计支出、`totalRecharge` 累计充值，**全部单位分**（`:32-57`） | `user_id` NOT NULL；`user_type`、四个金额列 NOT NULL DEFAULT 0（`B02:2955-2960`） |
| `pay_wallet_transaction` | `PayWalletTransactionDO`（BaseDO，`:18`） | `no` 流水号、`walletId`、`bizType`、`bizId`（varchar(64)）、`title`、`price` 交易金额（分，正值增加、负值减少）、`balance` 交易后余额（分）（`:29-65`） | `no`、`wallet_id`、`biz_type`、`biz_id`、`balance` NOT NULL（`B02:3037-3043`） |
| `pay_wallet_recharge` | `PayWalletRechargeDO`（BaseDO，`:20`） | `walletId`、`totalPrice` 到账金额、`payPrice` 实付、`bonusPrice` 赠送（注释未标单位，但实付金额直接写入 `pay_order.price`，故同为分，`PAY/service/wallet/PayWalletRechargeServiceImpl.java:98-104`）、`packageId`、`payStatus` 布尔（`:63`）、`payOrderId`、`payChannelCode`、`payTime`、`payRefundId`、三个退款金额、`refundTime`、`refundStatus`（`:33-114`） | `pay_status bit(1) NOT NULL DEFAULT b'0'`、`refund_status int NOT NULL DEFAULT 0`（`B02:2985`、`:2994`） |
| `pay_wallet_recharge_package` | `PayWalletRechargePackageDO`（BaseDO，`:19`） | `name`、`payPrice`、`bonusPrice`、`status`（`:29-45`） | 配置表 |

### 2.3 文件与系统

| 表 | DO（基类） | 关键字段 | 目标库约束 / 关系 |
| --- | --- | --- | --- |
| `infra_file` | `FileDO`（BaseDO + `@TenantIgnore`，`:24-25`） | `configId`、`name`、`path`、`url`、`type`（MIME）、`size`（`:36-56`） | 全局表，无 `tenant_id` 列；`path`、`url` NOT NULL，`size int NOT NULL`（`B02:2293-2299`，注意 DO 的 `size` 是 Long 而列是 int） |
| `infra_file_config` | `FileConfigDO`（BaseDO + `@TenantIgnore`，`:36-37`） | `name`、`storage`、`remark`、`master`、`config` JSON（`:46-68`） | 全局表，无 `tenant_id` 列；`storage tinyint`、`master`、`config varchar(4096)` NOT NULL（`B02:2317-2321`）。本文未读取任何配置内容 |
| `system_tenant` | `TenantDO`（BaseDO + `@TenantIgnore`，`:29-30`） | `name`（唯一）、`contactUserId`、`status`、`websites`、`packageId`、`expireTime`、`accountCount`（`:44-87`） | 全局表，无 `tenant_id` 列（`B02:4939-4964` 段内无该列） |
| `system_users` | `AdminUserDO`（TenantBaseDO，`:29`） | `username`、`password`、`mobile`、`status`、`tenantId`（`:39-86`） | 管理员与会员是**两套独立账号**：`UserTypeEnum.ADMIN = 2`、`MEMBER = 1`（`FW-C/enums/UserTypeEnum.java:16-17`），`member_user.id` 与 `system_users.id` 互不相关；`pay_order.user_type` / `pay_wallet.user_type` 用来区分二者。`B09:160` 记录该表已有 1 组重复用户名 |
| `system_social_user` | `SocialUserDO`（BaseDO，`:22`） | `type`、`openid`、`token`、`rawTokenInfo`、`nickname`、`avatar`、`rawUserInfo`、`code`、`state`（`:34-69`） | `type`、`openid`、`raw_token_info`、`nickname`、`raw_user_info`、`code` NOT NULL（`B02:4894-4901`）；有 `tenant_id`（`B02:4908`） |
| `system_social_user_bind` | `SocialUserBindDO`（BaseDO，`:23`） | `userId`、`userType`、`socialUserId`、`socialType`（`:35-54`） | 代码假定每个（userId, userType, socialType）只有一条绑定（`selectOne`，`SYS/dal/mysql/social/SocialUserBindMapper.java:37-41`），索引是普通索引（`B02:4936`） |
| `system_oauth2_client` | `OAuth2ClientDO`（BaseDO + `@TenantIgnore`，`:26-27`） | `clientId`、`secret`、`status`、令牌有效期等 | 代码层是全局表（查询不带租户条件）；表中仍有 `tenant_id bigint NOT NULL DEFAULT 0`（`B02:4610`），代码不会填充它。会员登录固定使用客户端 `default`（`MEM/service/auth/MemberAuthServiceImpl.java:185-187`，`SYS/enums/oauth2/OAuth2ClientConstants.java:10`）；登录会写 `system_oauth2_access_token` / `refresh_token`，这两张表不应迁移 |

## 3. 业务状态及枚举

| 枚举 | 取值（值 = 含义） | 用在哪 / 证据 |
| --- | --- | --- |
| PayOrderStatusEnum | WAITING 0 未支付；SUCCESS 10 支付成功；REFUND 20 已退款（**全部退款后仍是 20，不是 30**）；CLOSED 30 支付关闭 | `pay_order.status`、`pay_order_extension.status`；`PAY/enums/order/PayOrderStatusEnum.java:19-22` |
| PayOrderNotifyStatusEnum | **代码中不存在该枚举**（全仓库 `*.java` 检索无命中）。支付通知状态由下一行的 PayNotifyStatusEnum 表达 | — |
| PayRefundStatusEnum | WAITING 0 未退款；SUCCESS 10 退款成功；FAILURE 20 退款失败 | `pay_refund.status`、`pay_wallet_recharge.refund_status`；`PAY/enums/refund/PayRefundStatusEnum.java:17-19` |
| PayNotifyStatusEnum | WAITING 0 等待通知；SUCCESS 10 通知成功；FAILURE 20 通知失败（多次尝试后彻底失败）；REQUEST_SUCCESS 21 请求成功但业务方返回失败；REQUEST_FAILURE 22 请求失败 | `pay_notify_task.status`、`pay_notify_log.status`；`PAY/enums/notify/PayNotifyStatusEnum.java:15-19` |
| PayNotifyTypeEnum | ORDER 1 支付单；REFUND 2 退款单；TRANSFER 3 转账单 | `pay_notify_task.type`；`PAY/enums/notify/PayNotifyTypeEnum.java:15-17` |
| PayTransferStatusEnum | WAITING 0 等待转账；PROCESSING 5 转账进行中；SUCCESS 10 转账成功；CLOSED 20 转账关闭 | `pay_transfer.status`；`PAY/enums/transfer/PayTransferStatusEnum.java:17-20` |
| 钱包充值状态 | 没有独立枚举：`pay_wallet_recharge.pay_status` 布尔，true 已支付、false 未支付；`refund_status` 复用 PayRefundStatusEnum | `PAY/dal/dataobject/wallet/PayWalletRechargeDO.java:58-63`、`:110-114` |
| PayWalletBizTypeEnum（钱包流水 biz_type） | RECHARGE 1 充值；RECHARGE_REFUND 2 充值退款；PAYMENT 3 支付；PAYMENT_REFUND 4 支付退款；UPDATE_BALANCE 5 更新余额；TRANSFER 6 转账 | `pay_wallet_transaction.biz_type`；`PAY/enums/wallet/PayWalletBizTypeEnum.java:18-23` |
| 会员用户状态 | CommonStatusEnum：ENABLE 0 开启；DISABLE 1 关闭 | `member_user.status`；`FW-C/enums/CommonStatusEnum.java:19-20`、`MEM/dal/dataobject/user/MemberUserDO.java:63` |
| 注册终端 TerminalEnum | UNKNOWN 0 未知；WECHAT_MINI_PROGRAM 10 微信小程序；WECHAT_WAP 11 微信公众号；H5 20 H5 网页；APP 31 手机 App | `member_user.register_terminal`；`FW-C/enums/TerminalEnum.java:18-22` |
| 用户类型 UserTypeEnum | MEMBER 1 会员；ADMIN 2 管理员 | `pay_order.user_type`、`pay_wallet.user_type`、`system_social_user_bind.user_type`；`FW-C/enums/UserTypeEnum.java:16-17` |
| 等级 / 分组 / 标签状态 | 等级、分组用 CommonStatusEnum（0 开启 / 1 关闭）；**标签没有状态** | `MEM/dal/dataobject/level/MemberLevelDO.java:58-62`、`MEM/dal/dataobject/group/MemberGroupDO.java:39-43`、`MEM/dal/dataobject/tag/MemberTagDO.java:24-34` |
| 积分业务类型 MemberPointBizTypeEnum | SIGN 1 签到；ADMIN 2 管理员修改；ORDER_USE 11 订单积分抵扣；ORDER_USE_CANCEL 12 抵扣后整单取消（退还）；ORDER_USE_CANCEL_ITEM 13 抵扣后单品退款（退还）；ORDER_GIVE 21 订单积分奖励；ORDER_GIVE_CANCEL 22 奖励后整单取消（扣回）；ORDER_GIVE_CANCEL_ITEM 23 奖励后单品退款（扣回） | `member_point_record.biz_type`；`MEM/enums/point/MemberPointBizTypeEnum.java:19-28` |
| 经验业务类型 MemberExperienceBizTypeEnum | ADMIN 0 管理员调整；INVITE_REGISTER 1 邀新奖励；SIGN_IN 4 签到奖励；LOTTERY 5 抽奖奖励；ORDER_GIVE 11 下单奖励；ORDER_GIVE_CANCEL 12 下单奖励后整单取消；ORDER_GIVE_CANCEL_ITEM 13 下单奖励后单品退款 | `member_experience_record.biz_type`；`MEM/enums/MemberExperienceBizTypeEnum.java:21-27` |
| 文件存储类型 FileStorageEnum | **DB 1 数据库；LOCAL 10 本地磁盘；FTP 11；SFTP 12；S3 20（S3 兼容对象存储）** | `infra_file_config.storage`；`INFRA/framework/file/core/enums/FileStorageEnum.java:27-33` |
| 渠道编码 PayChannelEnum | wx_pub 微信 JSAPI、wx_lite 微信小程序、wx_app 微信 App、wx_native 微信 Native、wx_wap 微信 H5、wx_bar 微信付款码；alipay_pc、alipay_wap、alipay_app、alipay_qr、alipay_bar、alipay_lite；mock 模拟支付；wallet 钱包支付 | `pay_channel.code`、`pay_order.channel_code` 等；`PAY/enums/PayChannelEnum.java:20-36` |

补充说明：

- 两个 biz 枚举的最后一个参数字段名为 `add`，按取值 true = 增加、false = 扣减；`MEM/enums/point/MemberPointBizTypeEnum.java:44-46` 的注释写的是「是否为扣减积分」，与字段名相反。已读代码中只有经验枚举的 `isAdd()` 被使用（`MEM/service/level/MemberLevelServiceImpl.java:236`）。
- `PayChannelEnum` 里没有「对公转账 / 线下转账」这类渠道；客户端工厂遇到枚举外的 code 会断言失败（`PAY/framework/pay/core/client/impl/PayClientFactoryImpl.java:91-94`，随后 `:80` 调用 `client.init()`）。
- 「非终态」值会被定时任务持续处理：`pay_notify_task.status ∈ {0, 21, 22}` 被 PayNotifyJob 重放（`PAY/dal/mysql/notify/PayNotifyTaskMapper.java:26-31`）；`pay_refund.status = 0` 被 PayRefundSyncJob 轮询（`PAY/service/refund/PayRefundServiceImpl.java:660-669`）；`pay_order.status = 0` 且已过期被 PayOrderExpireJob 关单（`PAY/service/order/PayOrderServiceImpl.java:704-718`）。**迁移写入的状态只能是终态值**（见 §6）。

## 4. 业务流程与副作用（迁移重点）

### 4.1 会员注册与创建

- 密码注册 `register`（`MEM/service/auth/MemberAuthServiceImpl.java:65-81`，事务）：按手机号查 `member_user`，已存在抛 AUTH_MOBILE_USED（`:68-70`）→ **消费短信验证码** `smsCodeApi.useSmsCode`（`:74`）→ `createUserForRegister`（`:77-78`）→ 写登录日志、更新登录 IP / 时间、签发令牌（`createTokenAfterLoginSuccess` `:177-190`）。
- `createUserForRegister`（`MEM/service/user/MemberUserServiceImpl.java:121-137`，事务）：`validateMobileUnique`（`:123`，实现在 `:300-315`：空手机号直接放行，否则 `selectByMobile` 命中他人则抛 USER_MOBILE_USED）→ 新建 DO：status ENABLE、`password = encodePassword(明文)`（`:127-128`）、registerIp / registerTerminal、昵称为空时取「用户」+ 6 位随机数（`:131-133`）→ `insert`（`:134`）→ **事务提交后发布 `MemberUserCreateMessage`**（`:136`，实现在 `:140-149`）。
- 短信登录 `smsLogin`（`MemberAuthServiceImpl.java:101-123`）→ `createUserIfAbsent`（`MemberUserServiceImpl.java:80-88`）：`selectByMobile` 查不到就 `createUser`。**这里没有唯一性校验、没有锁，数据库也没有唯一索引**（`SQL-MEMBER:227` 是普通 `KEY`），并发下可以产生同手机号的两行。
- 私有 `createUser`（`:97-117`）：密码是随机 UUID 再编码（`:100`、`:105`），因此社交登录建出的会员没有可用密码。
- 社交登录 `socialLogin`（`MemberAuthServiceImpl.java:126-154`）对未绑定用户调用 `createUser(nickname, avatar, ip, terminal)`（`:141`），此时 `mobile` 为 null（`MemberUserServiceImpl.java:93-95`、`:103`）；目标库 `mobile` NOT NULL（`B02:2652`），该路径在目标库上的实际行为未运行验证。
- 事件消费方：`CouponTakeByRegisterConsumer`（`PROMO/mq/consumer/coupon/CouponTakeByRegisterConsumer.java:24-28`，`@Async` + `@EventListener`）→ `couponService.takeCouponByRegister` 给新会员发注册优惠券。promotion 模块已引入 server（`yudao-server/pom.xml:54-58`），所以这条链路在 B 运行时是生效的。

### 4.2 密码编码与 `$2y$` 兼容性

- 编码器 Bean：`new BCryptPasswordEncoder(securityProperties.getPasswordEncoderLength())`（`FW-S/config/YudaoSecurityAutoConfiguration.java:63-66`）；强度默认 4（`FW-S/config/SecurityProperties.java:62`），`yudao-server` 的 `application*.yaml` 没有覆盖该键（检索 `password-encoder-length` 仅命中该默认值）。
- 校验入口：会员 `MemberUserServiceImpl.isPasswordMatch`（`:253-255`）、管理员 `AdminUserServiceImpl.isPasswordMatch`（`SYS/service/user/AdminUserServiceImpl.java:645-646`），都是 `passwordEncoder.matches(明文, 库中哈希)`。
- `$2y$` 兼容性证据（`SS-CRYPTO`；Spring Security 版本由 Spring Boot 3.5.15 的 BOM 管理为 6.5.11：`pom.xml:55`，本地仓库 `spring-boot-dependencies-3.5.15.pom:200`）：
  1. 校验正则 `\A\$2(a|y|b)?\$(\d\d)\$[./0-9A-Za-z]{53}` 接受 `$2a$`、`$2y$`、`$2b$` 与无版本前缀（`BCryptPasswordEncoder.java:38`）；不匹配只打告警并返回 false（`:129-131`），匹配则调用 `BCrypt.checkpw`（`:133`）。
  2. `BCrypt` 实现接受修订号 a / x / y / b（`BCrypt.java:635-637`）。
  3. 强度参数只用于 `encode`，校验时的轮数取自哈希本身。
- 结论：**A 侧 PHP `password_hash` 产生的 `$2y$` cost 10 哈希可以原样写入 `member_user.password`（varchar(100)，哈希 60 字符），B 侧能够直接校验，不需要转换。** 需要同时注意：
  - 哈希不能带 `{bcrypt}` 之类前缀：Bean 是 `BCryptPasswordEncoder` 而不是 `DelegatingPasswordEncoder`。
  - A 侧若有非 bcrypt 哈希（例如早期 md5），B 无法校验；A 侧哈希分布未确认。
  - 登录入参限制密码长度 4–16（`MEM/controller/app/auth/vo/AppAuthLoginReqVO.java:31`，注册 `AppAuthRegisterReqVO.java:31`）。A 侧超过 16 位的密码即使正确也会被参数校验拒绝。
  - B 侧之后改密 / 重置会生成 `$2a$`（默认版本，`BCryptPasswordEncoder.java:79`）且强度为 4，低于 A 的 cost 10。这是安全观察项，是否调整由用户决定。
  - bcrypt 只使用密码前 72 字节，PHP 与 Java 行为一致（算法固有行为，未在本仓库逐行核对）。

### 4.3 登录

`login0`（`MEM/service/auth/MemberAuthServiceImpl.java:204-219`）：按手机号读 `member_user`（`selectOne`；若同租户同手机号有两行，MyBatis-Plus 的 `selectOne` 会因多行抛异常——框架行为，未在本仓库核对）→ `isPasswordMatch`（`:212`）→ 禁用校验（`:192-197`）→ 可选绑定社交账号（`:91-94`）→ `createTokenAfterLoginSuccess`（`:177-190`）：写 `system_loginlog`（`:221-237`）、更新 `member_user.login_ip` / `login_date`（`:234-235` → `MemberUserServiceImpl.java:152-155`）、写 OAuth2 令牌（`:185-187`）。

### 4.4 积分与经验的增减 API

- 管理端 `PUT /admin-api/member/user/update-point`（`MEM/controller/admin/user/MemberUserController.java:73-79`）→ `createPointRecord(userId, point, ADMIN, 操作人 id)`（`MEM/service/point/MemberPointRecordServiceImpl.java:67-100`，事务）：`point = 0` 直接返回（`:69-71`）；余额不足时 ORDER_USE 抛异常，其它类型打 error 日志后跳过（`:76-85`）；原子增减 `member_user.point`（`MEM/dal/mysql/user/MemberUserMapper.java:83-105`，扣减带「余额 ≥ 扣减额」条件，失败抛 USER_POINT_NOT_ENOUGH `:88-91`）；重读余额作为 `totalPoint`（`:92`）；插入 `member_point_record`（`:95-99`）。
- 跨模块 `MemberPointApi.addPoint / reducePoint`（`MEM/api/point/MemberPointApiImpl.java:28-37`、`:40-47`）：遇到不认识的 bizType，`addPoint` 记日志后返回，`reducePoint` 抛异常。
- 经验 `MemberLevelServiceImpl.addExperience`（`MEM/service/level/MemberLevelServiceImpl.java:231-261`，事务）：按 bizType 的 add 标志修正符号（`:236-238`）→ 新经验 = max(当前 + 变动, 0)（`:242-243`）→ 写 `member_experience_record`（`:246-247`）→ `calculateNewLevel`（`:270-292`：取「升级经验 ≤ 新经验」的最高启用等级）→ 等级有变化则写 `member_level_record`（`:250-253`）→ 更新 `member_user.level_id` / `experience`（`:260`；levelId 为空时写 0，`MemberUserServiceImpl.java:341-348`）。
- 管理端调整等级 `updateUserLevel`（`:186-228`，事务）：写 `member_level_record` 与 `member_experience_record`（bizType ADMIN，bizId "0"），并把会员经验直接改成目标等级的升级经验（`:211-212`）。

### 4.5 支付下单 → 渠道 → 回调 → 通知业务方 → 成功

1. **创建支付单**：交易侧 `TRADE/service/order/TradeOrderUpdateServiceImpl.java:274-283` 组装 DTO（`TRADE/convert/order/TradeOrderConvert.java:103-116`）→ `PayOrderApiImpl.createOrder`（`PAY/api/order/PayOrderApiImpl.java:24-26`）→ `PayOrderServiceImpl.createOrder`（`PAY/service/order/PayOrderServiceImpl.java:126-149`，方法上没有事务注解，沿用调用方事务）：`validPayApp(appKey)`（`:128`，不存在 / 禁用抛 APP_NOT_FOUND / APP_IS_DISABLE，`PAY/service/app/PayAppServiceImpl.java:155-165`）→ 按（app_id, merchant_order_id）查重，已存在直接返回原支付单 id（`:131-137`）→ 插入 `pay_order`：`notify_url = pay_app.order_notify_url`（`:142`）、status WAITING、`refund_price = 0`（`:144-146`）。此时 `pay_order.no` 为空。交易侧把支付单 id 回写 `trade_order.pay_order_id`（`TradeOrderUpdateServiceImpl.java:281`）。读 `pay_app`，读写 `pay_order`。
2. **提交支付** `submitOrder`（`:152-160`，有意不加事务 `:151`）：微信非付款码渠道加 Redis 锁 `pay_order:lock:{orderId}`（`:66`、`:154-157`，120 秒）→ `validateOrderCanSubmit`（`:371-389`：必须 WAITING、未过期，并逐个拓展单核对是否已支付，会向渠道发查询 `:397-419`）→ `validateChannelCanSubmit`（`:421-432`）→ 复用或新建 `pay_order_extension`（`:223-232`；单号 = 前缀 + yyyyMMddHHmmss + Redis 自增，`PAY/dal/redis/no/PayNoRedisDAO.java:29-37`）→ **调用渠道 `unifiedOrder`**（`:186`，外部调用）→ 渠道同步返回成功时立即 `notifyOrder`（`:194-202`，异常只告警）。
3. **渠道异步回调**：`PayNotifyController`（`@PermitAll` + `@TenantIgnore`，`PAY/controller/admin/notify/PayNotifyController.java:65-66`）→ PayClient 解析验签 → `notifyOrder(channelId, notify)`（`PayOrderServiceImpl.java:445-450`）→ `validPayChannel` → **`TenantUtils.execute(渠道所属租户, …)`**（`:449`）→ 事务方法 `notifyOrder`（`:458-472`）→ `notifyOrderSuccess`（`:474-486`）：拓展单 WAITING→SUCCESS（按状态条件更新 `:509-513`）→ 支付单 WAITING→SUCCESS，写入渠道号、成功时间、extension_id、no、手续费（`:543-553`）→ `createPayNotifyTask(ORDER, 支付单 id)`（`:484-485`）。幂等：已成功且同一拓展单则跳过（`:533-537`）。
4. **通知业务方**：`createPayNotifyTask`（`PAY/service/notify/PayNotifyServiceImpl.java:96-129`，事务）插入 `pay_notify_task`（WAITING、`next_notify_time = now`、最多 9 次，`:98-100`；`notify_url` 取自支付单 / 退款单）→ **事务提交后**异步执行（`:120-128`，`@Async` `:177-180`）→ Redis 锁 `pay_notify:lock:{taskId}` + 通知次数校验（`:187-203`）→ 事务方法 `executeNotify0`（`:205-224`）→ **HTTP POST** JSON `{merchantOrderId, payOrderId}` 到 `notify_url`，带请求头 `tenant-id`（`:232-259`）→ 写 `pay_notify_log`。成功置 SUCCESS(10)；失败置 21 / 22 并按 `NOTIFY_FREQUENCY` 安排下一次（`:284-299`），第 9 次失败置 FAILURE(20)（`:287-290`）。
5. **重试任务** `PayNotifyJob`（`@TenantJob`，按租户并行，`FW-T/core/job/TenantJobAspect.java:32-55`）：`selectListByNotify` 取 status ∈ {0, 21, 22} 且 `next_notify_time ≤ now` 的任务（`PAY/dal/mysql/notify/PayNotifyTaskMapper.java:26-31`）逐个重放。租户列表取 `system_tenant` 全表（`SYS/service/tenant/TenantServiceImpl.java:78-81`）。调度频率在任务表里（`script/sql/install/install-all.sql:10030` 有这几个任务名），具体 cron 未确认。
6. **业务方接收**：交易侧 `TRADE/controller/app/order/AppTradeOrderController.java:84-85` 用 `Long.valueOf(merchantOrderId)` 找订单 → `TRADE/service/order/TradeOrderUpdateServiceImpl.java:288` 的 `updateOrderPaid` 改订单为已支付及其后续动作（交易侧副作用未展开）。
7. **同步与过期**：`PayOrderSyncJob`（`@TenantJob`）只同步**近 10 分钟创建**、状态 WAITING 的拓展单（`PAY/job/order/PayOrderSyncJob.java:30`、`:38-39`，查询 `PayOrderServiceImpl.java:642-655`），向渠道查询后走 `notifyOrder`；`PayOrderExpireJob`（`@TenantJob`）取 WAITING 且 `expire_time < now` 的支付单（`:704-718`），逐个拓展单调用渠道关单后再关闭本地单（`:766` 起）；渠道客户端不存在时记 error 并放弃（`:783-786`）。

### 4.6 退款 PayRefundApi

- 入参校验（`PAY/api/refund/dto/PayRefundCreateReqDTO.java`）：appKey、userIp（`@NotEmpty` `:28-29`）、merchantOrderId（`:45-46`）、merchantRefundId（`:51-52`）、reason（`@NotEmpty`，≤ 128，`:57-59`）、price ≥ 1（`:67-68`）。
- `createRefund`（`PAY/service/refund/PayRefundServiceImpl.java:124-152`，**事务传播 NOT_SUPPORTED**：退款单独立提交，不随调用方回滚 `:122-124`）：`validPayApp(appKey)` → `validatePayOrderCanRefund`（`:438-453`：按（app_id, merchant_order_id）找支付单，必须 SUCCESS / REFUND，累计退款 ≤ 支付金额）→ 按支付单的 `channel_id` 取渠道与客户端（`:131-136`）→ 已有 WAITING 退款单则走 `retryWaitingRefund`（`:139-142`）→ 否则 Redis 锁 `pay_refund:lock:{orderId}`（`:147-148`）→ `createOrRetryRefund`（`:320-354`）：同一支付单不能有两个退款中（`:465-468`）；同 `merchant_refund_id` 已存在且非失败则抛 REFUND_EXISTS（`:469-476`）；失败的可复用原单号重置为 WAITING（`:338-351`）；插入 `pay_refund`（status WAITING、`pay_price` = 支付金额、`refund_price` = 本次金额、`notify_url = pay_app.refund_notify_url`，`:326-337`）→ `invokeRefund`（`:239-310`）：**调用渠道 `unifiedRefund`（真实退款，`:251`）**，结果不明时再向渠道查询一次（`:260-263`）→ `notifyRefund`。
- `notifyRefund`（`:508-514`，先切到渠道租户）→ 事务方法（`:538-554`）→ `notifyRefundSuccess`（`:587-619`）：退款单 WAITING→SUCCESS（`:607`）→ `updateOrderRefundPrice` 累加 `pay_order.refund_price` 并把支付单置为 REFUND(20)（`:614` → `PayOrderServiceImpl.java:592-613`；**任一次退款成功后即变为 20，部分退款也是**）→ `createPayNotifyTask(REFUND, 退款单 id)`（`:617-618`）→ 之后的 HTTP 回调与重试同 §4.5 第 4–5 步。
- 交易侧：`merchantRefundId = "order-" + trade_order.id`（`TRADE/service/order/TradeOrderUpdateServiceImpl.java:1020`）。
- `PayRefundSyncJob`（`@TenantJob`）轮询所有 `status = WAITING` 的退款单并向渠道查询（`PayRefundServiceImpl.java:660-669`）。

### 4.7 钱包支付与钱包流水

- **钱包支付**：渠道 code = `wallet`，`channelExtras` 带 `walletId`（`PAY/framework/pay/core/client/impl/wallet/WalletPayClient.java:45`、`:72`）→ `PayWalletServiceImpl.orderPay`（`PAY/service/wallet/PayWalletServiceImpl.java:113-123`，事务）按拓展单号取支付单 id → `reduceWalletBalance(PAYMENT)`（`:172-215`）：Redis 锁 `pay_wallet:lock:{walletId}`（`:184`）→ 条件更新「`balance ≥ price` 才扣减」并累加 `total_expense`（`PAY/dal/mysql/wallet/PayWalletMapper.java:48-55`），更新 0 行抛 WALLET_BALANCE_NOT_ENOUGH（`:201-203`）→ 重读余额（`:206`）→ 写 `pay_wallet_transaction`（price 为负、balance 为交易后余额、biz_id = 支付单 id，`:210-213`）。
- **增加余额** `addWalletBalance`（`:218-259`）：同样加锁；PAYMENT_REFUND 回增并冲减 `total_expense`、RECHARGE 累加 `total_recharge`、UPDATE_BALANCE / TRANSFER 只加 `balance`（`PayWalletMapper.java:34-39`、`:63-69`、`:77-82`）；写流水。
- **钱包退款** `orderRefund`（`:129-169`，READ_COMMITTED 事务）：对退款单行 `FOR UPDATE`（`:140`），按（biz_id = 退款单 id，biz_type = PAYMENT_REFUND）查已有退款流水，存在则直接返回（幂等 `:147-156`）；再用退款单的 `channel_order_no` 找原支付流水（`:158-162`）→ `addWalletBalance(PAYMENT_REFUND)`（`:168`）。
- **钱包充值** `createWalletRecharge`（`PAY/service/wallet/PayWalletRechargeServiceImpl.java:79-109`，事务）：取 / 建钱包 → 插入 `pay_wallet_recharge`（`pay_status = false`）→ 创建支付单（appKey = `wallet`，`PAY/framework/pay/config/PayProperties.java:18`、`:67`；`merchant_order_id` = 充值记录 id，`:98-104`）→ 回写 `pay_order_id`（`:106`）。支付成功回调后 `updateWalletRechargerPaid`（`:119` 起）把 `pay_status` 置 true 并 `addWalletBalance(RECHARGE)`（`:159`），再发订阅消息（`:163`）。
- **管理端调余额** `PUT /admin-api/pay/wallet/update-balance`（`PAY/controller/admin/wallet/PayWalletController.java:53-66`）：`addWalletBalance(walletId, userId 字符串, UPDATE_BALANCE, 余额)`；`updateWhenAdd` 没有非负保护（`PayWalletMapper.java:77-82`）。
- **钱包懒创建**：`getOrCreateWallet`（`PayWalletServiceImpl.java:66-75`）查不到就加锁，并在 REQUIRES_NEW 事务里插入 0 余额钱包（`:89-100`）。唯一性只靠「（tenant_id, user_id, user_type）普通索引 + 先查后插」（`PayWalletMapper.java:15-18`、`SQL-PAY:307`）。

### 4.8 文件

- 上传：`createFile`（`INFRA/service/file/FileServiceImpl.java:76-90`）→ `doCreateFile`（`:121-146`）：取主配置客户端（`:134`）→ **上传到存储器**（`:136`）→ 插入 `infra_file`（`config_id` = 主配置 id、path、url、type、size，`:138-142`）。
- 仅登记外部文件：`createFileRecord(name, url)`（`:199-212`）不上传，URL 原样保留（含查询参数），`config_id` 取主配置。`createFile(FileCreateReqVO)`（`:185-196`）则会去掉 URL 的查询参数（`:190`）。
- 删除：`deleteFile`（`:234` 起）会调用存储客户端删除文件（`:241`）。

### 4.9 导入历史数据时绝对不能触发的副作用

| # | 副作用 | 触发它的代码 | 导入时必须避免的做法 |
| --- | --- | --- | --- |
| 1 | 新会员自动获得注册优惠券 | `MEM/service/user/MemberUserServiceImpl.java:136`、`:140-149` → `PROMO/mq/consumer/coupon/CouponTakeByRegisterConsumer.java:24-28` | 不调用 `createUser*` / `createUserIfAbsent` / `register` |
| 2 | 消费或发送短信验证码 | `MEM/service/auth/MemberAuthServiceImpl.java:74`、`:105`、`:193-198`、`:222-223`、`:236`、`:281` | 不走 `AppAuthController` 的任何接口 |
| 3 | 签发登录令牌（写 OAuth2 令牌表） | `MemberAuthServiceImpl.java:185-187` | 同上 |
| 4 | 写登录日志，改写 `login_ip` / `login_date` / `update_time` | `MemberAuthServiceImpl.java:221-237`；`MemberUserServiceImpl.java:152-155` | 同上 |
| 5 | 会员积分被增减并写记录（重跑会重复累加） | `MEM/service/point/MemberPointRecordServiceImpl.java:87-99`；`MEM/dal/mysql/user/MemberUserMapper.java:83-105` | 不用 `update-point` / `addPoint` / `reducePoint` 录入期初积分 |
| 6 | 经验被增减、等级按 B 的阈值被重算、`level_id` / `experience` 被覆盖 | `MEM/service/level/MemberLevelServiceImpl.java:211-212`、`:232-261`、`:270-292` | 不用 `update-level` / `addExperience` 录入等级与经验 |
| 7 | 生成新支付单、调用渠道下单、消耗单号序列 | `PAY/service/order/PayOrderServiceImpl.java:126-149`、`:186` | 不用 `PayOrderApi.createOrder` / `submitOrder` 导入历史支付单 |
| 8 | 向渠道发起真实退款 | `PAY/service/refund/PayRefundServiceImpl.java:251` | 不用 `PayRefundApi.createRefund` 导入历史退款单 |
| 9 | 创建支付通知任务并向业务方发 HTTP 回调 | `PayOrderServiceImpl.java:484-485`；`PayRefundServiceImpl.java:617-618`；`PAY/service/notify/PayNotifyServiceImpl.java:120-128`、`:232-259` | 不导入状态为 0 / 21 / 22 的 `pay_notify_task`（建议整表不导入，或只导终态 10 / 20） |
| 10 | 定时任务重放通知 | `PAY/dal/mysql/notify/PayNotifyTaskMapper.java:26-31`；`PAY/job/notify/PayNotifyJob.java:25-29` | 同上 |
| 11 | 过期任务对 WAITING 的历史支付单反复尝试关单 | `PayOrderServiceImpl.java:704-718`、`:766-798` | 历史支付单不写 `status = 0` |
| 12 | 同步任务向渠道查询 WAITING 的拓展单 / 退款单 | `PayOrderServiceImpl.java:642-655`；`PayRefundServiceImpl.java:660-669` | `pay_order_extension` / `pay_refund` 不写 `status = 0` |
| 13 | 枚举外的渠道编码导致客户端创建抛异常 | `PAY/framework/pay/core/client/impl/PayClientFactoryImpl.java:91-94`、`:80` | 历史单据关联的渠道 code 必须在 PayChannelEnum 内，或保证这些单据不再走到取客户端的代码 |
| 14 | 钱包余额 / 冻结 / 累计值被改写并写流水（重跑会重复加钱） | `PAY/service/wallet/PayWalletServiceImpl.java:172-275` | 期初余额只录一次；导入前保证这些用户的钱包未被懒创建 |
| 15 | 充值到账、退款到钱包、发送订阅消息 | `PAY/service/wallet/PayWalletRechargeServiceImpl.java:159`、`:163-174`；`PayWalletServiceImpl.java:168` | 不导入 `pay_status = false` 的充值记录；不调用 `updateWalletRechargerPaid` / `orderRefund` |
| 16 | 上传文件到存储器、从存储器删除文件、URL 查询参数被去掉 | `INFRA/service/file/FileServiceImpl.java:134-136`、`:190`、`:234-247` | 历史文件记录用 `createFileRecord` 或 SQL；不调用 `upload` / `deleteFile` / `createFile(FileCreateReqVO)` |
| 17 | 调微信接口取手机号 / 社交用户并写绑定 | `MemberAuthServiceImpl.java:129`、`:159`、`:207`；`SYS/service/social/SocialUserServiceImpl.java:62-79` | 社交绑定历史数据只用 SQL 或专用导入写入 |

## 5. 写入约束

### 5.1 member_user

| 约束 | 内容 | 证据 |
| --- | --- | --- |
| NOT NULL 业务列 | `tenant_id`（默认 0）、`mobile varchar(11)`、`password varchar(100)`、`status`、`register_ip varchar(32)`、`nickname varchar(30)`、`avatar varchar(255)` | `B02:2651-2662` |
| 严格模式 | `sql_mode` 含 STRICT_TRANS_TABLES：超长或 NULL 写入会报错，而不是截断 | `B02:14` |
| 可空 / 有默认值的列 | `sex` 默认 0、`point` 默认 0；`register_terminal`、`email`、`login_ip`、`login_date`、`tag_ids`、`level_id`、`experience`、`group_id`、`mark` 可空 | `B02:2653-2672` |
| 代码对可空列的处理 | 经验为 null 按 0 处理（`MEM/service/level/MemberLevelServiceImpl.java:242`）；积分为 null 按 0 处理（`MEM/service/point/MemberPointRecordServiceImpl.java:74`）；`level_id` 读取时要求 > 0（`MemberLevelServiceImpl.java:164`），写回时空值转 0（`MEM/service/user/MemberUserServiceImpl.java:343`） | 见左 |
| 手机号唯一性校验的位置 | **只在 Service 层**：`validateMobileUnique`（`MemberUserServiceImpl.java:300-315`），被 `createUserForRegister`（`:123`）、`updateUserMobile`（`:188`）、`updateUserMobileByWeixin`（`:211`）、`updateUser`（`:273`）调用；注册与发验证码前另有 `getUserByMobile` 判重（`MEM/service/auth/MemberAuthServiceImpl.java:68`、`:254`、`:261`、`:268`）。`createUserIfAbsent`（`:83`）只查不校验。**数据库层没有唯一索引**：建表脚本是普通 `KEY idx_mobile (tenant_id, mobile)`（`SQL-MEMBER:227`）；DO 注释里的「uk_mobile」已过时（`MEM/dal/dataobject/user/MemberUserDO.java:24`） | 见左 |
| 邮箱唯一性 | `validateEmailUnique`（`MemberUserServiceImpl.java:318-333`）；普通索引 `idx_email`（`SQL-MEMBER:228`） | 见左 |
| 手机号格式 | 入参校验 `@Mobile` → 中国大陆手机号，可带 +86 / 0086 前缀（`FW-C/util/validation/ValidationUtils.java:21`、`:27-29`） | 见左 |
| 标签 | `tag_ids varchar(255)` 逗号分隔（`B02:2669`）；查询用 `FIND_IN_SET`（`MEM/dal/mysql/user/MemberUserMapper.java:44-46`、`:72-75`） | 见左 |

### 5.2 支付单据的必填项与长度

| 列 | `pay_order` | `pay_refund` | `pay_order_extension` / 说明 |
| --- | --- | --- | --- |
| `app_id` | NOT NULL，必须指向同租户已有的 `pay_app`（创建时由 app_key 查出，`PAY/service/order/PayOrderServiceImpl.java:128`、`:140`） | NOT NULL | — |
| `channel_id` | **可空** | **NOT NULL** | **NOT NULL**。三张表约束不对称（`B02:2799`、`:2873`、`:2842`） |
| `channel_code` | 可空，varchar(32) | NOT NULL，varchar(32) | NOT NULL。枚举外的值会让客户端工厂断言失败（`PAY/framework/pay/core/client/impl/PayClientFactoryImpl.java:91-94`） |
| `merchant_order_id` | NOT NULL，varchar(64) | NOT NULL，varchar(64) | 存业务单 id 的字符串（见 §5.4） |
| `merchant_refund_id` | — | 可空（`B02:2880`），但代码按它查重与重试（`PAY/dal/mysql/refund/PayRefundMapper.java:27-31`），必须填 | — |
| `notify_url` | NOT NULL，varchar(1024) | NOT NULL | 代码总是用 `pay_app` 的回调地址覆盖（`PayOrderServiceImpl.java:142`；`PAY/service/refund/PayRefundServiceImpl.java:331`）；历史单也必须填一个值 |
| `user_ip` | NOT NULL，varchar(50)（DTO `@NotEmpty`，`PAY/api/order/dto/PayOrderCreateReqDTO.java:31-32`） | 可空（`B02:2886`；DTO `@NotEmpty`，`PAY/api/refund/dto/PayRefundCreateReqDTO.java:28-29`） | 可空 |
| `reason` | — | NOT NULL，varchar(256)（DTO ≤ 128，`PayRefundCreateReqDTO.java:57-59`） | — |
| `subject` / `body` | NOT NULL，varchar(32) / varchar(128)；`body` 可为空串（钱包充值写 `""`，`PAY/service/wallet/PayWalletRechargeServiceImpl.java:102`） | — | — |
| `channel_order_no` | 可空 | NOT NULL（`B02:2887`） | — |
| 金额 | `price` 库内可空但 DTO 要求 > 0（`PayOrderCreateReqDTO.java:69`）；`refund_price` 累计退款额 | `pay_price` / `refund_price` 可空；DTO 要求退款额 ≥ 1（`PayRefundCreateReqDTO.java:67-68`） | — |
| `expire_time` | NOT NULL 且**默认 CURRENT_TIMESTAMP**（`B02:2812`）：漏填即「已过期」 | — | — |
| `success_time` | 可空但**默认 CURRENT_TIMESTAMP**（`B02:2813`）：漏填即「导入时刻」 | 可空 | — |
| `status` | 只写终态 10 / 20 / 30 | 只写终态 10 / 20 | 只写终态 10 / 30 |
| 一致性 | `refund_price` 不得超过 `price`（`PayOrderServiceImpl.java:601-603`）；有成功退款的支付单状态为 20（`:606-609`） | 同一支付单的全部成功退款之和 = 支付单 `refund_price` | — |

`pay_notify_task`、`pay_notify_log` 不建议导入（§6.6）；如确需保留历史通知记录，`pay_notify_task` 的 `app_id`、`type`、`data_id`、`merchant_order_id`、`status`、`notify_times`、`max_notify_times`、`notify_url` 均 NOT NULL（`B02:2767-2778`），`status` 只能是 10 或 20。

### 5.3 代码假定的唯一性（数据库全部没有唯一索引）

出现重复时，对应的 `selectOne` 会抛异常，登录、下单、退款、钱包读取直接失败（框架行为，未在本仓库核对）。

| 假定唯一的键 | 依赖它的代码 | 实际索引（普通） |
| --- | --- | --- |
| `pay_app`：(tenant_id, app_key) | `PAY/dal/mysql/app/PayAppMapper.java:22-24`；创建 / 更新时 `validateAppKeyUnique`（`PAY/service/app/PayAppServiceImpl.java:49`、`:63`） | `SQL-PAY:32` |
| `pay_channel`：(tenant_id, app_id, code) | `PAY/dal/mysql/channel/PayChannelMapper.java:17-18`；`PAY/service/channel/PayChannelServiceImpl.java:53-56` | `SQL-PAY:53` |
| `pay_order`：(tenant_id, app_id, merchant_order_id) | `PAY/dal/mysql/order/PayOrderMapper.java:46-48`；`createOrder` 的幂等依赖它（`PayOrderServiceImpl.java:131-137`） | `SQL-PAY:179` |
| `pay_order`：(tenant_id, no) | `PayOrderMapper.java:51-53` | `SQL-PAY:180` |
| `pay_order_extension`：(tenant_id, no) | `PAY/dal/mysql/order/PayOrderExtensionMapper.java:14`；回调按 no 定位拓展单（`PayOrderServiceImpl.java:496`） | `SQL-PAY:206` |
| `pay_refund`：(tenant_id, app_id, merchant_refund_id) | `PAY/dal/mysql/refund/PayRefundMapper.java:27-31` | `SQL-PAY:246` |
| `pay_refund`：(tenant_id, no)、(app_id, no) | `PayRefundMapper.java:46`、`:40-44` | `SQL-PAY:247` |
| 同一支付单同时只有一个 WAITING 退款 | `PayRefundMapper.java:33-38`；`PayRefundServiceImpl.java:465-468` | `SQL-PAY:248` |
| `pay_wallet`：(tenant_id, user_id, user_type) | `PAY/dal/mysql/wallet/PayWalletMapper.java:15-18` | `SQL-PAY:307` |
| `pay_wallet_transaction`：(tenant_id, biz_type, biz_id)、(tenant_id, no) | `PAY/dal/mysql/wallet/PayWalletTransactionMapper.java:55-67` | `SQL-PAY:374-375` |
| `member_user`：(tenant_id, mobile)、(tenant_id, email) | §5.1 | `SQL-MEMBER:227-228` |
| `system_social_user_bind`：(user_id, user_type, social_type) | `SYS/dal/mysql/social/SocialUserBindMapper.java:37-41` | `B02:4936`（索引列不含 tenant_id 与 social_type） |

### 5.4 单号、租户、审计、主键与业务单关联

- **单号生成**：`PayNoRedisDAO.generate(prefix)` = 前缀 + `yyyyMMddHHmmss` + Redis `INCR`（key `pay_no:{前缀}{时间}`，1 分钟过期；`PAY/dal/redis/no/PayNoRedisDAO.java:29-37`）。支付拓展单前缀 `P`、退款单前缀 `R`（`PAY/framework/pay/config/PayProperties.java:15-16`、`:55`、`:61`），钱包流水前缀 `W`（`PAY/service/wallet/PayWalletTransactionServiceImpl.java:38`、`:72`）。`pay_order.no` 不单独生成，支付成功时取拓展单的 no（`PayOrderServiceImpl.java:546`）。计数器每分钟从 1 开始，历史数据若沿用同格式单号需避免与「同一分钟的新单号」撞号（`pay_order.no`、拓展单 `no`、退款单 `no` 都按 `selectOne` 查询）。
- **租户字段**：所有非全局表的 `tenant_id` 为 `NOT NULL DEFAULT 0`（例如 `B02:2651`、`:2797`）。走 MyBatis 时由租户拦截器自动追加；直接写 SQL 必须显式赋值，否则落成 0（见 §7.6）。
- **审计字段**：`BaseDO` 的 `createTime`（INSERT 填充）、`updateTime`（INSERT_UPDATE 填充）、`creator` / `updater`（按登录用户填充）、`deleted`（`@TableLogic`）（`FW-M/core/dataobject/BaseDO.java:29-54`）。`DefaultDBFieldHandler.insertFill` 只在字段为空时才填当前时间，`creator` / `updater` 只在有登录用户时填（`FW-M/core/handler/DefaultDBFieldHandler.java:22-46`）；`updateFill` 同理（`:49-62`）。含义：通过 MyBatis 插入时可以在 DO 上预设历史的 `createTime` / `updateTime` 并被保留；`update_time` 列带 `on update CURRENT_TIMESTAMP`，此后的任何业务更新都会刷新它。
- **主键**：各 DO 的 `id` 为 `@TableId`（例如 `PAY/dal/dataobject/order/PayOrderDO.java:32`），全局 `id-type: NONE`（`yudao-server/src/main/resources/application.yaml:82`），MySQL 下被解析为 `AUTO`（`FW-M/config/IdTypeEnvironmentPostProcessor.java:57-58`），表上为 `auto_increment`（`B02:2650`）。按 MyBatis-Plus 的既有行为，`IdType.AUTO` 时 `insert()` 语句不包含 id 列，因此**走 Mapper 插入无法保留 A 侧主键**（框架行为，未在本仓库核对；如需确认应以测试验证）。
- **与业务单的关联**：
  - `pay_order.merchant_order_id` = 业务单主键的字符串。交易订单为 `trade_order.id`（`TRADE/convert/order/TradeOrderConvert.java:109`）；钱包充值为 `pay_wallet_recharge.id`（`PAY/service/wallet/PayWalletRechargeServiceImpl.java:101`）。
  - 交易侧把支付单 id 存在 `trade_order.pay_order_id`（`TRADE/service/order/TradeOrderUpdateServiceImpl.java:281`）。
  - `pay_order.user_id` / `user_type`：会员为（member_user.id, 1）。
  - 应用通过 `app_key` 关联：交易用配置项 `orderProperties.getPayAppKey()`（`TradeOrderConvert.java:106`），钱包充值用 `wallet`（`PayProperties.java:18`、`:67`）。
  - 退款：`pay_refund.merchant_refund_id` = `"order-" + trade_order.id`（`TradeOrderUpdateServiceImpl.java:1020`），`pay_refund.order_id` 指向 `pay_order.id`。

## 6. 历史数据导入方式建议

以下只给分析与建议，不写代码；标注「待决策」的地方需要用户确认。

### 6.0 三种方式的适用性

| 方式 | 能做到 | 做不到 / 代价 | 适用 |
| --- | --- | --- | --- |
| A. 复用现有 Service / API | 无需新代码；租户、审计字段由框架处理 | 全部是「增量业务」语义，会触发 §4.9 的副作用；密码只能传明文并被重新编码（`MEM/service/user/MemberUserServiceImpl.java:128`），无法带入 A 侧哈希；主键由数据库分配；业务方法不暴露历史时间字段；积分 / 钱包 API 只能表达「变动量」 | 只适合本身就是「一次性增量」的数据（见 §6.5 的钱包期初余额） |
| B. 专用导入服务（新增代码，走 Mapper，外包 `TenantUtils.execute`） | 可带入哈希与全部业务字段；可在 DO 上预设历史 `createTime` / `updateTime`（§5.4）；有事务，可控可测 | 需要新增代码并评审；主键仍由自增分配（§5.4）；导入后需下线或转为运维工具 | 项目不允许裸 SQL 时的替代方案 |
| C. 受控 SQL（外部生成 INSERT，经评审与回滚预案） | 可原样保留 A 侧主键、创建 / 更新时间、哈希和全部历史字段；可审查、可回滚 | 绕过框架：`tenant_id`、审计列、`deleted` 都要手填（漏填 `tenant_id` 落成 0）；没有任何业务校验，唯一性与引用完整性全靠预检和事后核对 | 历史会员、地址、等级归属、积分 / 经验、历史支付单、退款单、文件记录等「存量快照」 |

**建议**：存量快照以 C 为主，B 仅在项目不允许裸 SQL 时替代 C；A 只用于 §6.5 的钱包期初余额，且必须自带幂等预检。（待决策：方式选择，以及是否允许为迁移执行数据 SQL——按项目规范，编写脚本不等于获准执行。）

### 6.1 历史会员

- **建议方式**：C（或 B）。A 不可行：管理端没有新增会员接口（`MEM/controller/admin/user/MemberUserController.java:57-140`），App 注册会触发 §4.9 的 1–4 项且无法带入哈希。
- **必填内容**：显式的 `tenant_id`；`mobile`、`password`、`nickname`、`avatar`、`register_ip`、`status`；`create_time` = A 侧注册时间；`creator` 用固定标记（如 `migration`）便于追溯；`deleted = 0`。`register_terminal` 映射到 TerminalEnum（0 / 10 / 11 / 20 / 31），A 侧的来源取值待确认。
- **密码**：直接写 A 的 `$2y$` 哈希（§4.2 已证明可校验），不做任何转换；导入后用若干 A 侧测试账号在 B 登录做抽样验证。
- **主键策略**（待决策）：保留 A 侧 id 可让支付单、地址等引用关系不必换算，但要求目标库里现有 20 行测试会员（`B02:2646`、`B09:159`）先清理或确认不冲突，并把自增游标推到导入最大 id 之后；重映射则每个外键都要经映射表换算（地址、积分记录、钱包、支付单、交易订单、社交绑定等）。
- **手机号为空或非 11 位**：列是 `varchar(11) NOT NULL` + 严格模式，不能原样写入；并且 B 以手机号为登录账号（`MEM/service/auth/MemberAuthServiceImpl.java:207`）且入参有 `@Mobile` 校验，没有有效手机号的用户在 B 无法用密码登录。建议（待决策）：
  1. 带 `+86` / `0086` 前缀的先规范化为 11 位。
  2. 空号、非 11 位、国际号、座机 → 写占位号 `'0' + LPAD(A 用户 id, 10, '0')`（恰 11 位、以 0 开头，必不满足 `@Mobile`，不会被当成真实号，也不会与真实号冲突），原值写入 `mark`（varchar(255)，管理端可见的备注列，`B02:2667`）或迁移映射表。这类用户只能在 B 通过短信 / 社交登录后补绑手机号。
  3. A 内重复的手机号 → 需要合并或停用其中一个（数据库不会拦截）。
- **长度风险**：`nickname` 超过 30 个字符、`avatar` 超过 255 个字符、`register_ip` 超过 32 个字符（完整 IPv6 最长 39）都会在严格模式下报错，需要截断 / 置空策略；头像缺失写空串。
- **核对**：导入前后各做一次（tenant_id, mobile）与非空（tenant_id, email）去重检查，并核对「每个 A 用户恰好一行」。

### 6.2 历史地址

建议 C（或 B）。约束：`name varchar(10)`（A 侧超过 10 个字符的收件人名需截断策略）、`detail_address varchar(250)`、`area_id bigint NOT NULL`（需要「A 地区 id → B 地区 id」映射，映射关系待确认）；每个用户最多一条默认地址（代码取第一条作为默认，`MEM/service/address/AddressServiceImpl.java:94`）；A 侧已删除的地址不建议带入。

### 6.3 等级归属、分组、标签

- B 已有 3 条等级配置（`B02:2502`）。把 A 的等级按名称 / 等级值映射到 B 的 `level_id`，直接写 `member_user.level_id` 与 `experience`；**不要**走 `update-level` / `addExperience`（§4.9 第 6 项，它们会按 B 的阈值重算并覆盖经验）。
- 等级变动记录（可选）：若要保留审计轨迹，每个会员补一条 `member_level_record`（`remark` 写「迁移」）与一条 `member_experience_record`（biz_type 用 ADMIN 0，biz_id 用迁移标记）。这两个写入方法本身只是纯 insert（`MEM/service/level/MemberLevelRecordServiceImpl.java:35-38`、`MEM/service/level/MemberExperienceRecordServiceImpl.java:46-53`），方式 B 下可直接调用，方式 C 下直接写表。
- 分组：先在 B 建好 `member_group`（管理端 `createGroup` 或 SQL），再把 `group_id` 写入 `member_user`。
- 标签：`member_tag` 没有状态列；`member_user.tag_ids` 是逗号分隔的 **B 侧标签 id**（varchar(255)，容量约十几个 id）。A 的标签需先建到 B 再回填；不要借用 `updateTag` / `deleteTag` 流程。

### 6.4 积分与经验

- `member_user.point` 直接写 A 的当前积分（非负整数），不要用增量 API。
- 记录的表达（待决策，二选一或组合）：

| 方案 | 做法 | 得到 | 失去 |
| --- | --- | --- | --- |
| 期初一条 | 每人一条 `member_point_record`：biz_type = ADMIN(2)，biz_id = 迁移标记（如 `migration-opening`），title / description 写「迁移期初积分」，point = total_point = 当前积分，create_time = 切换时刻 | 简单、易核对 | A 侧积分明细 |
| 全量明细 | A 的每条流水映射 biz_type（能对应的用 B 枚举值，对应不上的统一用 ADMIN 2 并以 biz_id 前缀区分），biz_id = `A-{A 流水号}`，point 保留正负，total_point 按时间顺序重算（最后一条等于 `member_user.point`），create_time = A 时间 | 完整明细 | ETL 复杂；A 的 biz_type 映射表待确认 |

- 无论哪种方案：`user_id`、`biz_id`、`biz_type`、`title`、`point`、`total_point` 全部 NOT NULL（`B02:2560-2566`）。经验同理，biz_type 用 ADMIN(0)；注意经验记录的 `biz_id` 只有 varchar(64)、`title` varchar(30)，`description` 也 NOT NULL（`B02:2460-2462`）。
- 核对不变量（代码不校验，但应作为导入后的核对 SQL）：每个用户最后一条积分记录的 `total_point = member_user.point`，最后一条经验记录的 `total_experience = member_user.experience`。

### 6.5 期初钱包余额与流水

- **钱包行**：每个会员一行 `pay_wallet`（`user_type = 1`），`balance` = A 余额换算为分，`freeze_price` = A 冻结额，`total_expense` / `total_recharge` = A 累计值（拿不到则 0）。A 侧金额的单位与精度、换算时的取整规则待确认。负余额可以存入（列是 int），但支付时会因「`balance ≥ price`」条件失败（`PAY/dal/mysql/wallet/PayWalletMapper.java:53`），属合理拒绝。
- **期初余额的两种录法**：

| 方式 | 做法 | 得到 | 失去 / 风险 |
| --- | --- | --- | --- |
| A（现有 API） | `PayWalletApi.addWalletBalance(userId, 1, bizType = 5, bizId = 迁移标记, price = 余额)`（`PAY/api/wallet/PayWalletApiImpl.java:25-33`） | 零新代码；自动建钱包；事务与锁由现有代码保证；写入一条流水（交易后余额正确） | **没有幂等**：重复调用会重复加钱（API 不按 biz_id 查重）；只能表达「增加」；冻结额与累计值写不了；流水标题固定「更新余额」、时间为导入时刻；必须在租户上下文中调用 |
| C（SQL） | 直接写 `pay_wallet` + 一条 `pay_wallet_transaction`（biz_type = 5，biz_id = 迁移标记，title「迁移期初余额」，price = balance = 期初余额，create_time = 切换时刻） | 可同时写冻结 / 累计；可保留 A 的全部历史流水；可保留时间 | §6.0-C 的代价 |

- **期初流水的 biz_type**：建议 UPDATE_BALANCE(5)，最贴近「余额调整」且不会像 RECHARGE(1) 那样暗示累计充值。
- **历史流水（可选）**：逐条写 `pay_wallet_transaction`，biz_type 映射到 1–6，price 遵循 B 的「正增负减」约定，balance 为该笔之后的余额，按 A 时间排序；`no` 需在（tenant_id, no）内唯一，建议使用带迁移前缀的编号以避开 B 的 `W + 时间 + 自增` 生成规则。最后一条的 balance 必须等于钱包 balance。
- **顺序**：钱包必须在任何会触发 `getOrCreateWallet` 的业务之前导入完毕，否则会出现同用户两个钱包（§4.9 第 14 项）；切换窗口内应停止应用或停掉定时任务。

### 6.6 历史支付单

- **建议方式**：C（或 B）。不要走 `PayOrderApi.createOrder` / `submitOrder`。
- **范围**：建议只导入「已支付 / 已退款」的支付单（status 10 / 20）。未支付的 A 单据不建议带入；如确需保留，status 写 CLOSED(30)，**绝不能写 0**（§4.9 第 11 项）。
- **字段建议**：
  - `app_id` → B 中一个专用的 `pay_app`（如 app_key = `legacy`）。建议把该应用设为禁用（status 1）：既满足外键展示，又让 `createRefund` 在第一步 `validPayApp` 就失败（`PAY/service/refund/PayRefundServiceImpl.java:127` → `PAY/service/app/PayAppServiceImpl.java:155-165`），作为防止对历史单发起退款的第二道防线。
  - `merchant_order_id` 保留 A 的业务单号（≤ 64 字符）；若交易订单也迁移并保留了 A 的 id，则二者对应，否则在交易侧保留映射。
  - `channel_id` 置 NULL（该列可空），`channel_code` 保留 A 的原渠道码或统一占位值；`channel_order_no` / `channel_user_id` 保留 A 的渠道交易号（≤ 64 / 255 字符）。
  - `no` 填 A 的支付单号（≤ 64 字符），需在（tenant_id, no）内唯一；B 的新单号是 `P + yyyyMMddHHmmss + 自增`，只要历史单号不是「同一分钟 + 小序号」的同格式值就不会冲突。
  - `notify_url` NOT NULL：填专用应用的回调地址或空串。历史单不会产生通知任务，该地址不会被调用。
  - `user_ip` NOT NULL：未知时填空串；`expire_time`、`success_time` 显式给历史值（两者都有 CURRENT_TIMESTAMP 默认值，§5.2）。
- **拓展单**（可选）：不导入时 `extension_id` / `no` 关联为空，管理端详情页的拓展单区域为空（是否报错未确认）。导入则 `channel_id` NOT NULL，需要占位渠道（见下）。
- **外部渠道（微信 / 支付宝 / 对公转账）在 B 没有渠道配置时**（`B09:163` 记录目标库未配置任何外部支付渠道，只有钱包）：
  - `pay_order` 层面可以不依赖渠道（`channel_id` 可空）。
  - `pay_refund` 与 `pay_order_extension` 的 `channel_id` NOT NULL，因此**导入历史退款单 / 拓展单的前提是 B 中存在对应的 `pay_channel` 行**。可选路径（待决策）：(a) 为每个历史渠道建一条禁用（status 1）的占位 `pay_channel`，code 取 PayChannelEnum 内的值（如 `alipay_pc`、`wx_lite`）；「对公转账」在枚举中没有对应值，只能另行处理；(b) 申请把这两列改为可空（DDL，需评审）；(c) 历史退款不进 `pay_refund`，只保留在交易侧的售后记录里。
  - 占位渠道的 `config` 列 NOT NULL，且读取时要反序列化（`PAY/dal/dataobject/channel/PayChannelDO.java:90-117`），格式错误会抛异常并连带影响该租户 `pay_channel` 的读取。可用的最小 JSON 结构未确认（需参照库中现有 wallet 渠道行，本文未读取配置内容）。
- **可操作性**：导入后这些支付单不应再发起退款（B 没有对应渠道，无法真实退款）；历史单的售后建议走线下流程。

### 6.7 历史退款单

建议 C（或 B），只导 status = 10 的成功退款；失败 / 处理中的不建议导入（0 会被轮询，§4.9 第 12 项）。一致性要求：`order_id` 指向导入的 `pay_order`；`pay_price` = 支付单 price；`refund_price` = 本次退款额；同一支付单全部成功退款之和 = `pay_order.refund_price`；有成功退款的支付单 status = 20。必填项见 §5.2；`pay_notify_task` / `pay_notify_log` 不导入。

### 6.8 历史文件记录

- `infra_file` 是全局登记表（无 `tenant_id`），业务表保存的是 URL 字符串（例如 `member_user.avatar`）。历史文件是否迁移取决于 A 的图片能否继续从 A 的域名访问（未确认）。
- 三种做法：物理迁移（下载 A 文件 → `FileService.createFile` 上传到 B 存储 → 用新 URL 改写业务数据）；只登记（`FileApi.createFileRecord(name, url)`，`INFRA/api/file/FileApiImpl.java:38-41`、`INFRA/service/file/FileServiceImpl.java:199-212`，写入 A 的原 URL，不上传、保留查询参数）；或方式 C 直接写 `infra_file`（`config_id` 取 B 的主配置 id，该列可空）。
- 注意：不要对「只登记」的记录调用 `deleteFile`（会尝试从 B 存储删除一个不存在的路径，`FileServiceImpl.java:234-247`）；不要用 `createFile(FileCreateReqVO)` 登记带签名参数的 A 地址（查询参数会被去掉，`:190`）。
- A 的存储类型若为 OSS / COS / 七牛等，B 的 FileStorageEnum 只有 S3 兼容（20）可以对应，能否直接对接未确认（未读 S3 客户端配置）。

## 7. 多租户与数据权限规则（迁移重点）

### 7.1 开关与配置

- `yudao.tenant.enable: true`（`yudao-server/src/main/resources/application.yaml:362-363`）；租户自动配置在该开关开启（或未设置）时生效（`FW-T/config/YudaoTenantAutoConfiguration.java:53`）。
- 同一配置段：`ignore-urls`（`:364-371`）、`ignore-visit-urls`（`:372-374`）、**`ignore-tables` 为空**（`:375`）、`ignore-caches`（`:377-383`）。
- 拦截器注册：`TenantLineInnerInterceptor(new TenantDatabaseInterceptor(properties))`（`FW-T/config/YudaoTenantAutoConfiguration.java:75-78`）。

### 7.2 哪些表隔离、哪些表不隔离

`TenantDatabaseInterceptor.ignoreTable`（`FW-T/core/db/TenantDatabaseInterceptor.java:46-61`）依次判断：

1. 全局忽略：`TenantContextHolder.isIgnore()` 为 true → 所有表都不加租户条件（`:48-50`）。
2. 表名在忽略缓存里：来自配置的 `ignore-tables`（`:33-35`）加 `DUAL`（`:37`）。
3. 否则 `computeIgnoreTable`（`:68-81`）：表没有被 MyBatis-Plus 映射 → 忽略；DO 继承 `TenantBaseDO` → **不忽略**；DO 类上有 `@TenantIgnore` → 忽略；其余（只继承 BaseDO 且无注解）→ **不忽略**。

| 类别 | DO / 表 | 含义 |
| --- | --- | --- |
| 继承 `TenantBaseDO`（DO 自带 `tenantId`，`FW-T/core/db/TenantBaseDO.java:19`） | `MemberUserDO`、`PayChannelDO`、`PayNotifyTaskDO`、`AdminUserDO` → `member_user`、`pay_channel`、`pay_notify_task`、`system_users` | 查询自动带 `tenant_id = 当前租户`；写入自动带当前租户 |
| 只继承 `BaseDO`、无 `@TenantIgnore`（**仍然隔离**） | `PayAppDO`、`PayOrderDO`、`PayOrderExtensionDO`、`PayRefundDO`、`PayNotifyLogDO`、`PayTransferDO`、`PayWalletDO`、`PayWalletTransactionDO`、`PayWalletRechargeDO`、`PayWalletRechargePackageDO`、`MemberAddressDO`、`MemberLevelDO`、`MemberLevelRecordDO`、`MemberGroupDO`、`MemberTagDO`、`MemberPointRecordDO`、`MemberExperienceRecordDO`、`MemberConfigDO`、`SocialUserDO`、`SocialUserBindDO` | 表里有 `tenant_id` 列（§2），DO 里没有 `tenantId` 字段；`tenant_id` 的写入与过滤完全依赖拦截器，业务代码读不到它 |
| 全局表（`@TenantIgnore`） | `infra_file`（`FileDO` `:24`）、`infra_file_config`（`FileConfigDO` `:36`）、`system_tenant`（`TenantDO` `:29`）——**无 `tenant_id` 列**；`system_oauth2_client`（`OAuth2ClientDO` `:26`）——有 `tenant_id` 列但代码不读写（`B02:4610`） | 不加租户条件，所有租户共享 |

### 7.3 当前租户从哪里来

- Web 请求：`TenantContextWebFilter` 从请求头 `tenant-id` 读取并写入 `TenantContextHolder`，请求结束时清理（`FW-T/core/web/TenantContextWebFilter.java:26-34`；头名见 `FW-W/core/util/WebFrameworkUtils.java:26`、`:49-50`）。
- `TenantSecurityWebFilter`（`FW-T/core/security/TenantSecurityWebFilter.java:64-110`）：已登录且未带请求头 → 用登录用户的租户（`:71-73`）；请求头与登录用户的租户不一致 → 拒绝「您无权访问该租户的数据」（`:75-82`）；没有租户且 URL 不在忽略列表 → 拒绝「请求的租户标识未传递」（`:88-93`）；校验租户合法（存在 / 开启 / 未过期，`:95-101`；实现 `FW-T/core/service/TenantFrameworkServiceImpl.java:66-67`）；忽略列表内的 URL 且没有租户 → 置为忽略租户（`:103-105`）。
- 定时任务：`@TenantJob` 切面取 `system_tenant` 全部租户，逐个在 `TenantUtils.execute(tenantId, …)` 中**并行**执行（`FW-T/core/job/TenantJobAspect.java:32-55`；租户列表 `SYS/service/tenant/TenantServiceImpl.java:78-81`，不按状态或到期时间过滤）。
- 支付回调：Controller 上 `@TenantIgnore`（`PAY/controller/admin/notify/PayNotifyController.java:65-66`），随后代码显式切到渠道所属租户执行（`PAY/service/order/PayOrderServiceImpl.java:449`、`PAY/service/refund/PayRefundServiceImpl.java:513`）。

### 7.4 没有租户上下文时的行为

`getTenantId()` 返回 `new LongValue(TenantContextHolder.getRequiredTenantId())`（`FW-T/core/db/TenantDatabaseInterceptor.java:41-43`）；`getRequiredTenantId` 在上下文为空时抛 `NullPointerException("TenantContextHolder 不存在租户编号！…")`（`FW-T/core/context/TenantContextHolder.java:37-44`）。也就是说：**只要不是被忽略的表，任何 SQL 在没有租户上下文时都会直接抛异常**，而不会返回全部数据。上下文是 `TransmittableThreadLocal`（`TenantContextHolder.java:16`、`:21`）。

### 7.5 TenantIgnore 与 TenantUtils

- `@TenantIgnore`（可用于方法或类，`FW-T/core/aop/TenantIgnore.java:20-23`）由切面在方法执行期间置 `ignore = true`（`FW-T/core/aop/TenantIgnoreAspect.java:24-39`）；标注在 Controller 上时对应 URL 自动加入忽略列表（`FW-T/config/YudaoTenantAutoConfiguration.java:133-155`）；标注在 DO 上时对应表被忽略（§7.2）。
- `TenantUtils.execute(tenantId, …)`：临时切换租户并**强制取消忽略**，结束后恢复（`FW-T/core/util/TenantUtils.java:26-38`、`:50-69`）；`executeIgnore(…)`：临时忽略（`:76-85`、`:93-104`）。

### 7.6 对导入程序的含义

1. **在 B 应用内运行**（Job、一次性命令、管理端接口）：方法外包 `TenantUtils.execute(租户 id, () -> …)`；用 `@TenantJob` 会按所有租户并行各跑一遍，不适合幂等性没有保证的导入。没有登录用户时 `creator` / `updater` 不会填充（`FW-M/core/handler/DefaultDBFieldHandler.java:36-44`；`FW-S/core/util/SecurityFrameworkUtils.java:74-91`），需要时由导入代码显式赋值。
2. **应用外直接写库**（SQL / JDBC）：不经过拦截器，`tenant_id` 必须逐行显式写；漏写会落成默认值 0（各表 `tenant_id NOT NULL DEFAULT 0`，如 `B02:2651`），而应用查询固定带 `tenant_id = 当前租户`，租户 0 的行对应用不可见，预检查询也看不到它们。
3. **跨租户**：A → B 的租户归属需要显式指定，`B09:162`（TB-04）给出默认只能落租户 1；一个 A 会员在一个 B 租户内只能有一行（手机号唯一性按租户隔离，`SQL-MEMBER:227`）。
4. **预检 / 核对**跨租户重复时，需要 `TenantUtils.executeIgnore(…)`，或者用不带租户条件的 SQL。
5. **全局表**（`infra_file`、`infra_file_config`、`system_tenant`）没有 `tenant_id` 列，导入时无需也无法写租户。
6. **配置观察**：`application.yaml:366-369` 的忽略 URL 写的是 `/app-api/auth/...`，而会员认证控制器的实际路径是 `/app-api/member/auth/...`（`MEM/controller/app/auth/AppAuthController.java:30`）。是否另有覆盖配置或实际生效情况未运行验证；与迁移无直接关系，仅提示。
7. **数据权限**：member、pay 模块源码中未发现 `@DataPermission` 使用（检索无命中）；部门级数据权限机制若启用则作用于管理端查询，未系统排查，未确认。

## 8. 源码依据索引

### 8.1 结论与证据

| 结论 | 证据（路径:行号） |
| --- | --- |
| member / pay / promotion / trade 已引入 server（工作区 pom，未提交改动；与 `AGENTS.md` §2 描述不一致） | `yudao-server/pom.xml:36-46`、`:54-58`、`:59-63` |
| 管理端没有新增会员接口 | `MEM/controller/admin/user/MemberUserController.java:57-140` |
| 注册校验手机号唯一并消费短信验证码 | `MEM/service/auth/MemberAuthServiceImpl.java:65-81` |
| 创建会员后事务提交即发布事件 | `MEM/service/user/MemberUserServiceImpl.java:121-137`、`:140-149`；`MEM/mq/producer/user/MemberUserProducer.java:27-29` |
| 注册事件由 promotion 消费并发券 | `PROMO/mq/consumer/coupon/CouponTakeByRegisterConsumer.java:24-28` |
| 短信登录懒创建会员，无唯一性校验、无锁 | `MEM/service/user/MemberUserServiceImpl.java:80-88`；`MEM/service/auth/MemberAuthServiceImpl.java:101-123` |
| 手机号 / 邮箱唯一性只在 Service 层校验 | `MEM/service/user/MemberUserServiceImpl.java:300-333` |
| 目标库相关表没有唯一索引 | `SQL-MEMBER:227-228`；`SQL-PAY:32`、`:53`、`:179-181`、`:206-208`、`:246-248`、`:307`、`:374-376`；`B02:18`；`B09:160` |
| B02 逐表「唯一」列不可信 | `B02:2682`、`:5059` 对比 `B02:18` 与 `SQL-MEMBER:227` |
| member_user NOT NULL 列与严格模式 | `B02:2650-2662`；`B02:14` |
| 密码编码器与强度 | `FW-S/config/YudaoSecurityAutoConfiguration.java:63-66`；`FW-S/config/SecurityProperties.java:62` |
| 会员与管理员共用同一编码器校验密码 | `MEM/service/user/MemberUserServiceImpl.java:253-265`；`SYS/service/user/AdminUserServiceImpl.java:645-656` |
| `$2y$` 哈希可被校验 | `SS-CRYPTO`：`BCryptPasswordEncoder.java:38`、`:121-133`、`:79`；`BCrypt.java:635-637`；版本 `pom.xml:55` 与本地 `spring-boot-dependencies-3.5.15.pom:200` |
| 登录 / 注册密码长度 4–16 | `MEM/controller/app/auth/vo/AppAuthLoginReqVO.java:31`；`MEM/controller/app/auth/vo/AppAuthRegisterReqVO.java:31` |
| 手机号入参格式 | `FW-C/util/validation/ValidationUtils.java:21`、`:27-29` |
| 积分 API 是增量语义、原子增减 | `MEM/service/point/MemberPointRecordServiceImpl.java:67-100`；`MEM/dal/mysql/user/MemberUserMapper.java:83-105` |
| 经验 API 会重算等级并覆盖经验 | `MEM/service/level/MemberLevelServiceImpl.java:231-261`、`:270-292`；`MEM/service/user/MemberUserServiceImpl.java:341-348` |
| 创建支付单的幂等键与 notify_url 来源 | `PAY/service/order/PayOrderServiceImpl.java:126-149` |
| 提交支付调用渠道，微信渠道加 Redis 锁 | `PAY/service/order/PayOrderServiceImpl.java:151-212`、`:366-369` |
| 单号生成规则 | `PAY/dal/redis/no/PayNoRedisDAO.java:29-37`；`PAY/framework/pay/config/PayProperties.java:15-16`、`:55`、`:61`；`PAY/service/wallet/PayWalletTransactionServiceImpl.java:38`、`:72` |
| 回调在渠道所属租户内执行 | `PAY/service/order/PayOrderServiceImpl.java:445-450`；`PAY/service/refund/PayRefundServiceImpl.java:508-514` |
| 支付成功创建通知任务 | `PAY/service/order/PayOrderServiceImpl.java:474-486`、`:543-553` |
| 通知在事务提交后异步 HTTP 回调，最多 9 次 | `PAY/service/notify/PayNotifyServiceImpl.java:96-129`、`:187-224`、`:232-259`、`:284-299`；`PAY/dal/dataobject/notify/PayNotifyTaskDO.java:33-36` |
| PayNotifyJob 重放非终态任务 | `PAY/dal/mysql/notify/PayNotifyTaskMapper.java:26-31`；`PAY/job/notify/PayNotifyJob.java:25-29` |
| 过期 / 同步任务只处理 WAITING | `PAY/service/order/PayOrderServiceImpl.java:642-655`、`:704-718`、`:766-798` |
| 退款独立事务并调用渠道真实退款 | `PAY/service/refund/PayRefundServiceImpl.java:122-152`、`:239-310` |
| 退款成功后支付单置 20 | `PAY/service/refund/PayRefundServiceImpl.java:587-619`；`PAY/service/order/PayOrderServiceImpl.java:592-613` |
| 退款同步轮询 WAITING | `PAY/service/refund/PayRefundServiceImpl.java:660-669` |
| 枚举外渠道码使客户端工厂断言失败 | `PAY/framework/pay/core/client/impl/PayClientFactoryImpl.java:75-95` |
| 渠道 config 读取时反序列化 | `PAY/dal/dataobject/channel/PayChannelDO.java:77-78`、`:90-117` |
| 钱包条件扣减并写流水 | `PAY/service/wallet/PayWalletServiceImpl.java:172-215`；`PAY/dal/mysql/wallet/PayWalletMapper.java:48-55` |
| 钱包懒创建与唯一性假定 | `PAY/service/wallet/PayWalletServiceImpl.java:66-100`；`PAY/dal/mysql/wallet/PayWalletMapper.java:15-18`；`SQL-PAY:307` |
| 加余额 API 无幂等、无非负保护 | `PAY/api/wallet/PayWalletApiImpl.java:25-33`；`PAY/dal/mysql/wallet/PayWalletMapper.java:77-82` |
| 钱包充值创建支付单 | `PAY/service/wallet/PayWalletRechargeServiceImpl.java:79-109` |
| 文件上传 / 登记 / 删除的副作用 | `INFRA/service/file/FileServiceImpl.java:121-146`、`:185-212`、`:234-247` |
| 文件与文件配置是全局表 | `INFRA/dal/dataobject/file/FileDO.java:24`；`INFRA/dal/dataobject/file/FileConfigDO.java:36`；`B02:2293-2304`、`:2316-2326` |
| 存储类型取值 | `INFRA/framework/file/core/enums/FileStorageEnum.java:27-33` |
| 支付单 / 退款单 / 拓展单 NOT NULL 列 | `B02:2798-2813`；`B02:2872-2887`；`B02:2840-2845` |
| 支付单与业务单的关联字段 | `TRADE/convert/order/TradeOrderConvert.java:103-116`；`TRADE/service/order/TradeOrderUpdateServiceImpl.java:274-283`、`:1020`；`PAY/service/wallet/PayWalletRechargeServiceImpl.java:98-104` |
| 租户开关与忽略配置 | `yudao-server/src/main/resources/application.yaml:362-383`；`FW-T/config/YudaoTenantAutoConfiguration.java:53`、`:75-78` |
| 表是否隔离的判定 | `FW-T/core/db/TenantDatabaseInterceptor.java:40-81` |
| 无租户上下文抛异常 | `FW-T/core/context/TenantContextHolder.java:37-44` |
| 请求头 tenant-id 与安全校验 | `FW-T/core/web/TenantContextWebFilter.java:26-34`；`FW-W/core/util/WebFrameworkUtils.java:26`、`:49-50`；`FW-T/core/security/TenantSecurityWebFilter.java:64-110` |
| 定时任务按租户并行 | `FW-T/core/job/TenantJobAspect.java:32-55`；`SYS/service/tenant/TenantServiceImpl.java:78-81` |
| TenantIgnore / TenantUtils | `FW-T/core/aop/TenantIgnore.java:20-23`；`FW-T/core/aop/TenantIgnoreAspect.java:24-39`；`FW-T/core/util/TenantUtils.java:26-104` |
| 全局表 DO | `INFRA/dal/dataobject/file/FileDO.java:24`；`INFRA/dal/dataobject/file/FileConfigDO.java:36`；`SYS/dal/dataobject/tenant/TenantDO.java:29`；`SYS/dal/dataobject/oauth2/OAuth2ClientDO.java:26`；`B02:4610` |
| 审计字段与逻辑删除 | `FW-M/core/dataobject/BaseDO.java:29-54`；`FW-M/core/handler/DefaultDBFieldHandler.java:22-62` |
| 无登录用户时 creator 不填充 | `FW-S/core/util/SecurityFrameworkUtils.java:74-91` |
| 主键为数据库自增 | `yudao-server/src/main/resources/application.yaml:82`；`FW-M/config/IdTypeEnvironmentPostProcessor.java:48-58` |
| 状态与业务类型枚举取值 | §3 各行所列证据 |
| 目标库现有数据与渠道现状 | `B09:159`、`:160`、`:162`、`:163` |

### 8.2 未确认项

1. A 侧数据分布（哈希前缀、密码长度、手机号格式、积分 / 余额的单位与精度）——属 A 侧分析范围。
2. 目标库实际索引：依据建表脚本、`B02:18` 与 `B09:160`，未连接数据库核对；`B02` 逐表「唯一」列有误，建议用 `SHOW INDEX` 人工确认 `member_user`。
3. 三处 MyBatis-Plus 框架行为来自既有认知，未在本仓库源码或测试中核对：`IdType.AUTO` 时 `insert()` 不含 id 列；`selectOne` 多行抛异常；拦截器为没有 `tenantId` 字段的 DO 自动补 `tenant_id` 列。
4. 支付通知 / 过期 / 同步 4 个定时任务的实际 cron（在任务表中，未读取）。
5. 占位 `pay_channel.config` 的最小可用 JSON 结构（未读取任何配置内容）。
6. 管理端在 `channel_code` 为枚举外值、或支付单没有拓展单时的页面展示是否报错。
7. `@Async` 通知线程中租户上下文的传递方式（未读线程池配置）。
8. `application.yaml:366-369` 的忽略 URL 与控制器实际路径不一致，是否有其它配置覆盖。
9. `password-encoder-length` 只检索了 `yudao-server` 资源目录与 framework，未覆盖其它配置来源。
10. S3 客户端能否对接 A 侧对象存储；部门级数据权限机制的实际范围。

### 8.3 待决策项

1. 导入方式：受控 SQL 为主，还是必须走专用导入服务（§6.0）。
2. 主键：保留 A 侧 id，还是重映射（§6.1）。
3. 无有效手机号用户的占位规则与补绑流程（§6.1）。
4. 积分 / 经验记录：期初一条还是全量明细（§6.4）。
5. 钱包期初余额：现有 API 还是 SQL；是否导入历史流水（§6.5）。
6. 历史退款单 / 拓展单在 `channel_id NOT NULL` 下的处理路径（占位渠道、改列约束，或不进 `pay_refund`）（§6.6）。
7. 是否调整密码长度上限（现 4–16）与 B 侧哈希强度（现 4），二者都会影响迁移后用户能否登录与密码安全性（§4.2）。
