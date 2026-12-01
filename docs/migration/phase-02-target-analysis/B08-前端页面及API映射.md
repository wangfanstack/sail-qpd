# B08 前端页面及 API 映射（B 商城）

> 生成时间：2026-11-30 23:28（+0800）。任务：T2-02。执行工具：ZCode。
> **基准**：2026-11-30 22:17 的工作区（含用户未提交的改动；`yudao-ui/*/AGENTS.md` 为用户新增的暂存文件，本工具未使用）。
> **依据**：`parts/QB4-前端页面及API映射.md`（426 行，含 `路径:行号` 证据）。本文件是其汇总，不含任何凭据。
> **性质**：前端只是辅助证据；字段约束、唯一性以 `B04`、`B05` 为准。两个前端工程均未安装 `node_modules`，本阶段未运行任何前端构建。

## 1. 工程概况

| 端 | 工程 | 技术 | 对接方式 | 证据 |
| --- | --- | --- | --- | --- |
| 用户端 | `yudao-ui/yudao-mall-uniapp`（`shopro`，实际版本 2026.11） | uni-app Vue 3 | 请求封装 `sheep/request/index.js`；`Authorization: Bearer`；`tenant-id` 取自本地存储或 `.env` 的 `SHOPRO_TENANT_ID`（默认 1）；启动时按域名 / appId 解析租户 | QB4 §1.1、§5.2 |
| 管理端 | `yudao-ui/yudao-ui-admin-vue3` | Vue 3 + Element Plus | 统一 axios 封装 `config/axios/service.ts` 注入 token 与 `tenant-id`（已登录且设置访问租户时另带 `visit-tenant-id`）；登录页按租户名或访问域名识别租户 | QB4 §1.2、§5.2 |

提示（QB4 §1.1）：用户端本地 `.env` 指向的端口与 `AGENTS.md` 记载的 dev 端口（8800）不一致，属开发配置问题，与迁移无关。

## 2. 用户端页面与 API（与迁移数据展示相关）

| 页面 | 路由 | 主要接口（前缀 `/app-api`） | 展示的关键字段 / 规则 | 证据（QB4） |
| --- | --- | --- | --- | --- |
| 会员中心、资料、积分、钱包 | `/pages/user/*`、`/pages/user/wallet/*` | `/member/user/get`、`/pay/wallet/get`、`/pay/wallet-transaction/page`、`/member/point/record/page` | 钱包 `balance`（分）；流水 `title`、带正负号的 `price`、`balance`、`createTime`；积分 `point`、`totalPoint`、`bizType` | §2.1 |
| 收货地址 | `/pages/user/address/*` | `/member/address/list` 等；地区树 `/system/area/tree` | `areaId` 须能在地区树中找到 | §2.2 |
| 商品列表 / 详情 / 评价 | `/pages/goods/*` | `/product/spu/page`、`/get-detail`；`/product/comment/list` | 只展示 `status = 1` 的商品；销量 = `salesCount`；图片须为绝对地址；`properties[]` 为数组 | §2.3 |
| 购物车、确认订单 | `/pages/index/cart`、`/pages/order/create` 等 | `/trade/cart/*`、`/trade/order/settlement`、`/create` | `spu.status !== 1` 的购物车行视为失效 | §2.4 |
| 收银台、支付结果 | `/pages/pay/index`、`/pages/pay/result` | `/pay/order/get`、`/submit`；`/pay/channel/get-enable-code-list` | 支付单 `status` 10 / 20 视为已支付、30 视为已过期；继续支付依赖有效的 `payOrderId` | §2.5 |
| 订单列表 / 详情 | `/pages/order/list`、`/pages/order/detail` | `/trade/order/page`、`/get-detail`、`/receive`、`/cancel`、`/delete`、`/get-express-track-list` | 状态文案**前端硬编码**；按钮由前端按状态计算（见 §4）；详情读 `payChannelName`（空显示 `-`）、`receiverAreaId`、`logisticsId` | §2.6 |
| 物流轨迹 | `/pages/order/express/log` | `/trade/order/get-express-track-list` | `logisticsNo`、`logisticsName` | §2.6 |
| 售后列表 / 详情 / 进度 / 申请 | `/pages/order/aftersale/*` | `/trade/after-sale/page`、`/get`、`/create`、`/cancel`、`/delivery`；`/trade/after-sale-log/list` | 页签按状态分组；文案硬编码（见 §4） | §2.7 |
| 分销 | `/pages/commission/*` | `/trade/brokerage-user/*`、`/trade/brokerage-record/page`、`/trade/brokerage-withdraw/*` | 一级 / 二级团队页签；提现类型文案 1～5 | §2.8 |

## 3. 管理端页面与 API（与迁移数据展示相关）

| 视图（`src/views/`） | 主要接口（前缀 `/admin-api`） | 列表列 / 表单要点 | 使用的字典 | 证据（QB4） |
| --- | --- | --- | --- | --- |
| `mall/product/spu`、`category`、`brand`、`property`、`comment` | `/product/spu/*`、`/product/category/*`、`/product/brand/*`、`/product/property/*`、`/product/comment/*` | SPU 页签：出售中 / 仓库中 / 已售罄 / 警戒库存 / 回收站；列含价格、销量、库存、销售状态；展开行含市场价、成本价、浏览量、虚拟销量 | 销售状态用前端常量；类目 / 品牌用 `common_status` | §3.1 |
| `mall/trade/order`（列表、详情、发货 / 核销 / 改价 / 改地址 / 备注表单） | `/trade/order/page`、`/get-detail`、`/delivery`、`/update-remark`、`/update-price`、`/update-address`、`/pick-up-by-*` | 商品、订单号、下单时间、订单来源、支付渠道、支付时间、订单类型、售后状态、实际支付、买家 / 收货人、配送方式、订单状态 | `trade_order_status`、`trade_order_type`、`trade_order_item_after_sale_status`、`trade_delivery_type`、`pay_channel_code`、`terminal` | §3.2 |
| `mall/trade/afterSale` | `/trade/after-sale/page`、`/get-detail`、`/agree`、`/disagree`、`/receive`、`/refuse`、`/refund` | 退款编号、订单编号、商品、退款金额、买家、状态、方式；按钮随状态出现（40 →「确认退款」会真实发起渠道退款） | `trade_after_sale_status / type / way`、`user_type` | §3.3 |
| `mall/trade/brokerage/{user,withdraw,record}` | `/trade/brokerage-user/*`、`/trade/brokerage-withdraw/*`、`/trade/brokerage-record/*` | 推广人数、推广订单、已提现 / 未提现、冻结佣金、上级推广员；提现审核；佣金记录 | `brokerage_withdraw_type / status`、`brokerage_record_biz_type / status`、`brokerage_bank_name` | §3.4 |
| `pay/{app,order,refund,transfer}`、`pay/wallet/*` | `/pay/app/*`（含渠道子表单）、`/pay/order/*`、`/pay/refund/*`、`/pay/transfer/*`、`/pay/wallet/*` | 支付单：金额、退款金额、手续费、订单号、渠道单号、状态、渠道、支付时间、应用、商品标题；退款单：支付 / 退款金额、商户退款单号、渠道退款单号 | `pay_order_status`、`pay_refund_status`、`pay_transfer_status`、`pay_channel_code`、`user_type` | §3.5 |
| `member/user`（列表、详情及内嵌页签）、`member/point/*`、`member/level`、`member/group`、`member/tag`、`member/signin/*` | `/member/user/*`、`/member/point/record/page`、`/member/level/*`、`/member/group/*`、`/member/tag/*`、`/member/sign-in/*` | 会员列：编号、头像、手机号、邮箱、昵称、等级、分组、标签、积分、状态、登录 / 注册时间；详情页签：积分、签到、成长值、余额、地址、订单、售后、收藏、优惠券、推广用户 | `common_status`（会员状态）、`member_point_biz_type`、`member_experience_biz_type`、`system_user_sex` | §3.6 |
| `infra/file`、`infra/fileConfig` | `/infra/file/*`、`/infra/file-config/*` | 文件名、路径、URL、大小、类型；配置的存储器、主配置 | `infra_file_storage` | §3.7 |

管理端的菜单 URL 路径来自后端菜单数据（`system_menu`），不是前端硬编码（QB4 §3）。

## 4. 前端硬编码的状态规则（用户端）

| 场景 | 规则 | 证据（QB4） |
| --- | --- | --- |
| 订单状态文案 | 0 待付款；10 待发货（配送方式 2 时「待核销」）；20 待收货；30 按 `commentStatus` 显示待评价 / 已完成；**其它（含 40 及任何未知值）一律「已关闭」** | §2.6 |
| 订单按钮 | 确认收货 `status = 20`；查看物流 `logisticsId > 0`；取消 / 继续支付 `status = 0`；评价 `status = 30 && !commentStatus`；删除 `status = 40` | §2.6 |
| 售后入口 | 订单 `status ∈ {10, 20, 30}` 且订单项 `afterSaleStatus = 0` 可申请；10 显示「退款中」、20 显示「退款成功」 | §2.6 |
| 售后状态文案 | 10 申请售后、20 商品待退货、30 商家待收货、40 等待退款、50 退款成功、61 买家取消、62 商家拒绝、63 商家拒收货；其它「未知状态」 | §2.7 |
| 订单角标 | 后端 `/trade/order/get-count`：待付款 = 0、待发货 = 10、待收货 = 20、待评价 = 30 且未评价 | §4.2 |
| 支付单状态 | 10 / 20 已支付；30 已过期；其余待支付 | §2.5 |

## 5. 文件访问与租户上下文

| 项 | 结论 | 证据（QB4） |
| --- | --- | --- |
| 图片 URL | 业务表存完整 URL 字符串；用户端 `$url.cdn()`：以 `http` 开头原样返回，否则拼接硬编码的示例 CDN 域名；缩略图按硬编码的 `qcloud` 追加裁剪参数 | §5.1 |
| 上传 | 用户端 `POST /app-api/infra/file/upload`（表单 `file`、`directory`，自带 `tenant-id`）；管理端 `POST /admin-api/infra/file/upload`；直连上传走 `presigned-url` → `create` | §5.1 |
| 租户头 | 两端都是 `tenant-id`；管理端另有 `visit-tenant-id` | §5.2 |
| 未登录 / 切换租户 | 用户端弹登录框；管理端重定向登录页；切换租户会清 token 并要求重新登录 | §5.3 |

## 6. 对历史数据展示的要求（汇总）

详见 `B05` §8。要点：图片必须是绝对 URL；订单状态只认 0 / 10 / 20 / 30 / 40；订单项 `properties[]` 不能为 null；金额按分；`payChannelCode` 须在字典内；`levelId` / `groupId` 须指向存在的配置；流水须带 `title` 与带符号的金额。

## 7. A 商城概念在 B 前端没有展示位的部分

| A 商城概念 | B 前端现状 |
| --- | --- |
| 礼包父子行 | 订单项平铺渲染，无父子结构 |
| 订金 / 尾款 | 无「待付尾款」状态，价格块无订金项 |
| 多币种账户 | 只有一个 `balance` |
| 权益券码 | 无券码字段 |
| 分销等级、市场位置 | 只有一级 / 二级团队页签 |

## 8. 前端常量与后端枚举的不一致（仅记录）

- 管理端 `PayOrderStatusEnum` 只有 0 / 10 / 20 且把 20 写成「未支付」（后端是 20 已退款、30 支付关闭）；`BrokerageWithdrawTypeEnum` 只到 4（后端到 6）。列表展示走字典，不受影响。
- 用户端提现页缺少类型 6 的文案。
- 本版本没有 `member_user_status` 字典，会员状态用 `common_status`。

## 9. 源码依据

全部 `路径:行号` 证据见 `parts/QB4-前端页面及API映射.md` §7.1；未确认项见其 §7.2（字典实际文案、`pay_transfer_type` 等字典取值、管理端 URL 路径、`salesCount` 是否含虚拟销量、装修模板配置）。
