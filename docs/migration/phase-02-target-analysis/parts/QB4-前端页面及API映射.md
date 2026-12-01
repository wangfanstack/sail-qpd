# QB4 B 商城前端页面与 API 映射

> 阶段 2 / T2-02；执行者：frontend-analyst；日期：2026-11-30；基准：22:17 工作区；证据为相对 E:\yudao-pro 的路径:行号

**阅读约定**

- 路径前缀缩写（均为相对 `E:\yudao-pro`）：`U/` = `yudao-ui/yudao-mall-uniapp/`；`A/` = `yudao-ui/yudao-ui-admin-vue3/src/`；`F/` = `yudao-framework/`；`TC/` = `yudao-module-mall/yudao-module-trade/src/main/java/cn/sailstack/module/trade/`；`TE/` = `yudao-module-mall/yudao-module-trade-api/src/main/java/cn/sailstack/module/trade/enums/`；`PE/` = `yudao-module-pay/src/main/java/cn/sailstack/module/pay/enums/`；`CE/` = `F/yudao-common/src/main/java/cn/sailstack/framework/common/enums/`。
- 标注「前端证据」的结论只说明前端如何取值和展示，不代表后端校验规则；接口含义以 `yudao-module-*` 的 controller / 枚举为准。
- 全文只读分析，未修改任何源码；`.env` 只引用非密钥配置项，密钥类只写键名。
- 工作区与任务描述的差异：任务写 uniapp 版本 2026.10，工作区实际为 `2026.11`（`U/package.json:5`、`U/manifest.json:5`），下文以工作区为准。

## 1. 工程概况

### 1.1 用户端 yudao-mall-uniapp（前端证据）

| 项 | 现状 | 证据 |
| --- | --- | --- |
| 框架 | uni-app + Vue 3（`createSSRApp`）+ Pinia（持久化到 uni storage），HBuilderX 形态工程；包名 `shopro`，显示名「芋道商城」 | `U/package.json:2-6`；`U/main.js:6-15` |
| 构建 | `package.json` 无 build 脚本，仅 `prettier`；编译依赖 HBuilderX | `U/package.json:7-9` |
| 运行依赖 | `vue ^3.5.11`、`pinia ^2.0.33`、`pinia-plugin-persist-uni ^1.2.0`、`luch-request ^3.0.8`、`dayjs ^1.11.7`、`lodash / lodash-es ^4.17.21`、`weixin-js-sdk ^1.6.0` | `U/package.json:90-99` |
| 路由 | `pages.json`：主包 6 页 + 9 个分包（goods / order / user / commission / app / public / coupon / chat / pay / activity）；`meta.auth: true` 表示需登录；tabBar 4 个（首页、分类、购物车、个人中心） | `U/pages.json:9-86,87-672,688-702` |
| baseURL | `baseUrl + apiPath`；`apiPath = SHOPRO_API_PATH = /app-api`；`baseUrl` 开发期取 `SHOPRO_DEV_BASE_URL`，否则 `SHOPRO_BASE_URL`（微信体验版取 `SHOPRO_TRIAL_BASE_URL`） | `U/sheep/request/index.js:50-52`；`U/sheep/config/index.js:7-35`；`U/.env:5,8,11,19` |
| 租户头 | `tenant-id`：取 uni storage 的 `tenant-id`，没有则用 `SHOPRO_TENANT_ID`（默认 1） | `U/sheep/request/index.js:101,304-306`；`U/.env:38` |
| token 头 | `Authorization`：普通请求直接放 accessToken 原值（不加 `Bearer `）；刷新令牌回放与文件上传时为 `Bearer ` + token | `U/sheep/request/index.js:94-97,250,272`；`U/sheep/api/infra/file.js:18` |
| 其它请求头 | `terminal`（10 微信小程序 / 11 微信公众号 / 20 H5 / 31 App，按运行平台换算）、`platform`（平台名）、`Accept: */*`；超时 8000ms | `U/sheep/request/index.js:52-58,98-100`；`U/sheep/helper/const.js:6-32` |
| token 存储 | uni storage 键 `token`、`refresh-token`；`/member/auth/` 响应含 `accessToken` 时自动写入 | `U/sheep/store/user.js:83-95`；`U/sheep/request/index.js:114-117,294-301` |
| 响应约定 | `code === 0` 成功；`code === 401` 走刷新令牌，失败则登出并弹登录框；分销绑定失败码含 `1011007` 只打日志不提示 | `U/sheep/request/index.js:123-139,225-291` |
| 后端兼容 | 后端解析 token 时会去掉可选的 `Bearer ` 前缀，所以加不加前缀都能通过 | `F/yudao-spring-boot-starter-security/src/main/java/cn/sailstack/framework/security/core/util/SecurityFrameworkUtils.java:50-52` |

### 1.2 管理端 yudao-ui-admin-vue3（前端证据）

| 项 | 现状 | 证据 |
| --- | --- | --- |
| 框架与版本 | 版本 `2026.11-snapshot`；Vue `3.5.41`、Element Plus `2.14.4`、TypeScript `6.0.3`（pnpm catalog） | `yudao-ui/yudao-ui-admin-vue3/package.json:3,61,91,142`；`yudao-ui/yudao-ui-admin-vue3/pnpm-workspace.yaml:4-8` |
| 主要依赖 | `vite 8.2.1`、`pinia 4.0.2`、`vue-router 5.2.0`、`axios 1.19.0`、`echarts 6.1.0`、`dayjs ^1.11.20` | `yudao-ui/yudao-ui-admin-vue3/package.json:50,56,59,80,95,148` |
| 构建 | pnpm workspace（仅根包）；`vite build --mode {env.local\|dev\|test\|stage\|prod}`；`pnpm@10.28.0`，Node `^22.22.1 \|\| >=24.11.0` | `yudao-ui/yudao-ui-admin-vue3/package.json:12-16,164-167`；`yudao-ui/yudao-ui-admin-vue3/pnpm-workspace.yaml:1-2` |
| baseURL | `VITE_BASE_URL + VITE_API_URL`，`VITE_API_URL = /admin-api`；超时 30000ms；成功码按 `code === 0 \|\| 200` | `A/config/axios/config.ts:10,14,19`；`A/config/axios/service.ts:187,260,271-272`；`yudao-ui/yudao-ui-admin-vue3/.env.local:13` |
| 租户头 | `VITE_APP_TENANT_ENABLE === 'true'` 时带 `tenant-id`（来自缓存键 `TenantId`）；已登录且设置了访问租户时再带 `visit-tenant-id` | `A/config/axios/service.ts:21,83-90`；`A/utils/auth.ts:102-116`；`yudao-ui/yudao-ui-admin-vue3/.env:11` |
| token 头 | `Authorization: Bearer <accessToken>`；token 存在缓存键 `ACCESS_TOKEN / REFRESH_TOKEN` | `A/config/axios/service.ts:79-81`；`A/utils/auth.ts:6-25` |
| 401 处理 | 用 `/system/auth/refresh-token` 刷新（只对该请求带 `tenant-id`）；失败则提示重新登录并清缓存 | `A/config/axios/service.ts:193-239,303-337` |
| 加密开关 | 请求头标记 `isEncrypt` 时对请求体加密并带加密标识头 | `A/config/axios/service.ts:107-120,156-169` |
| 密钥类键名（仅列名） | `VITE_APP_DEFAULT_LOGIN_PASSWORD`、`VITE_BAIDU_MAP_KEY`、`VITE_APP_API_ENCRYPT_REQUEST_KEY`、`VITE_APP_API_ENCRYPT_RESPONSE_KEY` | `yudao-ui/yudao-ui-admin-vue3/.env:14-28` |
| 路由来源 | 业务路由由后端菜单动态生成，前端只用 `import.meta.glob` 收集 `views/**` 并按菜单 `component` 匹配视图；因此下文管理端只列「视图路径」，不列 URL 路径 | `A/utils/routerHelper.ts:17,101-118`；`A/store/modules/permission.ts:40,50-65` |

环境提示（前端证据）：两个前端的本地 `.env` 都指向 `48080` 端口（`U/.env:11`、`yudao-ui/yudao-ui-admin-vue3/.env.local:7`），而项目 `AGENTS.md` 写的是 dev / test 8800、prod 18800（`AGENTS.md:11`）。这不影响数据迁移，但联调验证前需要核对端口配置。

## 2. 用户端（yudao-mall-uniapp）

**总体结论（前端证据，后端部分已注明）**

- 用户端自己的状态文案不走字典接口，而是硬编码在 `U/sheep/hooks/useGoods.js`（订单 `:117-137`、售后 `:202-228`）；唯一由用户端直接查询的字典是提现页银行列表 `brokerage_bank_name`（`U/pages/commission/withdraw.vue:298`）。
- 但后端在组装用户端响应时会查字典：订单详情的 `payChannelName` 取自 `pay_channel_code`（`TC/convert/order/TradeOrderConvert.java:184`），分销记录 / 提现的 `statusName`、`typeName` 取自 `brokerage_record_status`、`brokerage_withdraw_status`、`brokerage_withdraw_type`（`TC/controller/app/brokerage/AppBrokerageRecordController.java:44-45`；`TC/controller/app/brokerage/AppBrokerageWithdrawController.java:52-53`）。字典缺失时这些位置显示为空，不会报错。
- 所有金额字段按「分」返回，前端统一用 `fen2yuan()`（除以 100 保留两位）展示（`U/sheep/hooks/useGoods.js:338-340`）；时间用 `dayjs` 格式化（`U/sheep/helper/utils.js:227-244`）。
- 图片统一经 `$url.cdn()` 处理：以 `http` 开头原样返回，否则拼接 `app.info.cdnurl`（当前硬编码为 `https://file.sheepjs.com`）（`U/sheep/url/index.js:4-13`；`U/sheep/store/app.js:73-82`）。迁移后的图片 URL 必须是带协议的绝对地址。
- 模板里直接调用 `item.properties.map(...)`，订单项 / 售后项的 `properties` 必须是数组（为 `null` 会抛错）（`U/pages/order/list.vue:30`；`U/pages/order/detail.vue:75`；`U/pages/order/aftersale/list.vue:29`）。

### 2.1 会员中心、资料、积分、钱包

| 页面 | 路由（pages.json） | 调用的 API（`U/sheep/api/` 下文件与接口） | 展示的关键字段 | 状态字典与取值 | 证据 |
| --- | --- | --- | --- | --- | --- |
| 个人中心 | `/pages/index/user`（tabBar，未声明 `auth`） | 进入页面触发 `updateUserData()`：`member/user.js` `/member/user/get`、`pay/wallet.js` `/pay/wallet/get`、`trade/order.js` `/trade/order/get-count`、优惠券未使用数 | 页面本体只渲染装修模板 `template.user`；模板中的 `UserCard / UserOrder / UserWallet / UserCoupon` 分别映射到用户卡片、订单入口、资产卡片、优惠券卡片组件 | 订单角标：`allCount / unpaidCount / undeliveredCount / deliveredCount / uncommentedCount / afterSaleCount`（后端口径见 4.2） | `U/pages/index/user.vue:31-35`；`U/sheep/store/user.js:29-36,50-80,98-115`；`U/sheep/components/s-block-item/s-block-item.vue:52-58`；`U/pages.json:24-33` |
| 用户卡片（装修组件） | 组件 `s-user-card` | 无（读 store） | 头像 `userInfo.avatar`、昵称 `nickname`、未绑手机提示 `mobile` | — | `U/sheep/components/s-user-card/s-user-card.vue:7-16,30` |
| 资产卡片（装修组件） | 组件 `s-wallet-card` | 无（读 store） | 余额 `userWallet.balance`、积分 `userInfo.point`、优惠券 `numData.unusedCouponCount` | — | `U/sheep/components/s-wallet-card/s-wallet-card.vue:7,15,26` |
| 订单入口（装修组件） | 组件 `s-order-card` | 无（读 store） | 待付款 / 待收货 / 待评价 / 售后单 四个入口，点击带 `type` 跳订单或售后列表 | — | `U/sheep/components/s-order-card/s-order-card.vue:8,32-60` |
| 我的信息 | `/pages/user/info`（`auth`） | `member/user.js`：`/member/user/get`、`/member/user/update`（`avatar`、`nickname`） | 昵称、性别、手机号 `userInfo.mobile`、是否有密码 `verification.password`、第三方绑定信息 | — | `U/pages/user/info.vue:43-46,72,93,105,157-163,278-280`；`U/pages.json:264-274` |
| 我的余额 | `/pages/user/wallet/money`（`auth`） | `pay/wallet.js`：`/pay/wallet-transaction/page`（`pageNo`、`pageSize`、`createTime[0..1]`）、`/pay/wallet-transaction/get-summary` | 余额 `balance`；合计 `totalIncome / totalExpense`；流水 `title`、`price`（正数显示 `+`）、`createTime` | 无状态字典 | `U/pages/user/wallet/money.vue:17,41-42,64-72,147-152,164`；`U/sheep/api/pay/wallet.js:16-34` |
| 我的积分 | `/pages/user/wallet/score`（`auth`） | `member/point.js`：`/member/point/record/page`（`addStatus` 按页签） | 总积分 `userInfo.point`；记录 `title`、`description`、`point`（正负号）、`createTime` | 收入 / 支出页签通过 `addStatus` 区分 | `U/pages/user/wallet/score.vue:20,63-70,138-142`；`U/sheep/api/member/point.js:5-16` |
| 签到 | `/pages/app/sign`（`auth`） | `member/signin.js`：`/member/sign-in/config/list`、`/member/sign-in/record/get-summary`、`/member/sign-in/record/create`、`/member/sign-in/record/page` | 签到规则、累计签到数（具体字段未逐项核对） | — | `U/pages/app/sign.vue:122,139,149`；`U/sheep/api/member/signin.js:5-34` |

说明：用户端没有会员等级的展示位。在 `U/pages` 与 `U/sheep` 中检索不到 `levelId / levelName`，唯一的 `level` 是分销团队页的一级 / 二级下级页签（`U/pages/commission/team.vue:50-53,285-324`）。

### 2.2 收货地址

| 页面 | 路由 | API | 关键字段 | 证据 |
| --- | --- | --- | --- | --- |
| 地址列表 | `/pages/user/address/list`（`auth`） | `member/address.js`：`/member/address/list`、`/member/address/delete`；`system/area.js`：`/system/area/tree` | 地址列表 + 地区树 | `U/pages/user/address/list.vue:123,132`；`U/sheep/api/member/address.js:5-50` |
| 编辑地址 | `/pages/user/address/edit`（`auth`） | `member/address.js`：`/member/address/get`、`/create`、`/update`；`/system/area/tree` | 表单字段：收货人 `name`、手机号 `mobile`、省市区 `areaName`（由地区树选择）、详细地址 `detailAddress`、默认 `defaultStatus` | `U/pages/user/address/edit.vue:15-72,108-112,155,181-182,197,210` |

### 2.3 商品列表 / 详情 / 评价

| 页面 | 路由 | API | 关键字段 | 证据 |
| --- | --- | --- | --- | --- |
| 商品列表 | `/pages/goods/list` | `product/spu.js`：`/product/spu/page`（`pageNo`、`pageSize`、`sortField`、`sortOrder`、`categoryId`、`keyword`）；`trade/order.js`：`/trade/order/settlement-product`（叠加活动价） | `id`、`picUrl`、`price`、`promotionPrice`、`marketPrice` | `U/pages/goods/list.vue:271-283`；`U/sheep/api/product/spu.js:17-39`；`U/sheep/hooks/useGoods.js:407-429` |
| 商品详情 | `/pages/goods/index` | `product/spu.js`：`/product/spu/get-detail`；`promotion/coupon.js`、`promotion/activity.js`（按 SPU 查活动）、`promotion/rewardActivity.js`、`product/favorite.js` | 轮播 `sliderPicUrls`、售价 `price`、划线价 `marketPrice`、销量 `salesCount`（精确值展示）、库存 `stock`（`> 0` 才显示购买栏）、详情 `description`、`categoryId` | `U/pages/goods/index.vue:24,59,86-96,168-179,289,395,421` |
| SKU 选择 | 组件 `s-select-sku` | 无（读详情返回） | 由 SKU 的 `properties`（`propertyId / propertyName / valueId / valueName`）反推属性选项 | `U/sheep/hooks/useGoods.js:377-405` |
| 商品评价 | `/pages/goods/comment/list` | `product/comment.js`：`/product/comment/page`（`spuId`、`type`） | 评价分页 | `U/sheep/api/product/comment.js:5-20`；`U/pages/goods/comment/list.vue:68` |

说明：用户端只读 `salesCount` 一个销量字段，没有单独展示「虚拟销量」的字段（前端证据，`U/pages/goods/index.vue:96`）；虚拟销量是否已合并进 `salesCount` 需以后端 VO 为准（未确认）。管理端 SPU 列表则单独展示「虚拟销量」（见 3.1）。

### 2.4 购物车、确认订单

| 页面 | 路由 | API | 关键字段与规则 | 证据 |
| --- | --- | --- | --- | --- |
| 购物车 | `/pages/index/cart`（tabBar） | `trade/cart.js`：`/trade/cart/list`、`/add`、`/update-count`、`/update-selected`、`/delete`；`product/spu.js`：`/product/spu/list-by-ids` | 返回 `validList + invalidList`；行项目读 `spu.picUrl / spu.name / sku.price / sku.properties[].valueName / count / sku.stock`；`spu.status !== 1` 或 `spu.stock <= 0` 视为失效并置灰；合计 = `count × sku.price` | `U/sheep/store/cart.js:16-28`；`U/pages/index/cart.vue:38-61,86,186`；`U/sheep/api/trade/cart.js:4-47` |
| 确认订单 | `/pages/order/confirm`（`auth`） | `trade/order.js`：`GET /trade/order/settlement`（`items[i].skuId / count / cartId`、`couponId`、`deliveryType`、`addressId`、`pickUpStoreId`、`pointStatus`、活动 id）、`POST /trade/order/create`（多 `remark`）；`trade/config.js`：`/trade/config/get` | 价格块 `price.totalPrice / deliveryPrice / couponPrice / discountPrice / vipPrice / payPrice`；积分 `totalPoint / usePoint`；`deliveryType` 1 快递、2 自提 | `U/pages/order/confirm.vue:39-185,300-319,338-356,373`；`U/sheep/api/trade/order.js:6-61,75-81` |

### 2.5 支付

| 页面 | 路由 | API | 关键字段与规则 | 证据 |
| --- | --- | --- | --- | --- |
| 收银台 | `/pages/pay/index` | `pay/order.js`：`/pay/order/get`（`id`、`sync=true`）、`/pay/order/submit`（`id`、`channelCode`、`channelExtras`）；`pay/channel.js`：`/pay/channel/get-enable-code-list?appId=` | 金额 `price`、过期倒计时 `expireTime`；支付单状态换算：`status` 10 或 20 → 已支付，30 → 已过期，其余 → 待支付；钱包项显示 `userWallet.balance` | `U/pages/pay/index.vue:8,41,137-158,168,182`；`U/sheep/api/pay/order.js:5-23`；`U/sheep/api/pay/channel.js:5-11` |
| 支付方式映射 | — | 渠道编码 → 前端方式：`wx_pub`（公众号）、`wx_lite`（小程序）、`alipay_wap`、`alipay_app`、`wallet`、`mock` | 方式列表固定为 微信支付 / 支付宝支付 / 余额支付 / Apple Pay / 模拟支付，按平台与渠道启用情况启用 | `U/sheep/platform/pay.js:90-105,162,202,208,214,234,307-339` |
| 支付结果 | `/pages/pay/result` | `pay/order.js`：`/pay/order/get`（`sync=true`）；`trade/order.js`：`/trade/order/get-detail` | 支付金额 `price` | `U/pages/pay/result.vue:22,122,147` |
| 余额充值 / 充值记录 | `/pages/pay/recharge`、`/pages/pay/recharge-log`（`auth`） | `pay/wallet.js`：`/pay/wallet-recharge-package/list`、`/pay/wallet-recharge/create`、`/pay/wallet-recharge/page` | 套餐 `payPrice / bonusPrice`；充值记录 `payPrice`、`bonusPrice` | `U/pages/pay/recharge.vue:41-43,82,91`；`U/pages/pay/recharge-log.vue:10-11,74` |

### 2.6 订单列表 / 详情

| 页面 | 路由 | API | 关键字段 | 证据 |
| --- | --- | --- | --- | --- |
| 订单列表 | `/pages/order/list`（`auth`，`?type=` 为页签下标） | `trade/order.js`：`/trade/order/page`（`pageNo`、`pageSize`、`status`、`commentStatus`）、`/receive`、`/cancel`、`/delete` | 卡片：`no`、`items[].picUrl / spuName / properties[].valueName / price / count`、`productCount`、`payPrice`、`payOrderId`、`combinationRecordId` | `U/pages/order/list.vue:21-40,195-199,323-328` |
| 订单详情 | `/pages/order/detail`（`auth`，`?id=`；也支持 `?payOrderNo=` 反查） | `trade/order.js`：`/trade/order/get-detail`、`/cancel`、`/receive`；`trade/delivery.js`：`/trade/delivery/pick-up-store/get`；`pay/order.js`：`/pay/order/get` | 状态图与文案；收货 `receiverAreaId / receiverName / receiverMobile / receiverAreaName / receiverDetailAddress`；`no`、`createTime`、`payTime`、`payChannelName`（空显示 `-`）；价格 `totalPrice / deliveryPrice / couponPrice / pointPrice / discountPrice / vipPrice / payPrice / refundPrice`；`payStatus` 决定「已付款 / 需付款」；自提 `pickUpStoreId`、`pickUpVerifyCode` | `U/pages/order/detail.vue:15-47,52-62,139-159,168-201,402-455` |
| 物流轨迹 | `/pages/order/express/log`（`auth`） | `trade/order.js`：`/trade/order/get-express-track-list`、`/trade/order/get-detail` | `logisticsNo`、`logisticsName`；轨迹 `tracks[].content / time` | `U/pages/order/express/log.vue:20-21,43-47,81,86` |
| 商品评价 | `/pages/goods/comment/add`（`auth`） | `trade/order.js`：`/trade/order/get-detail`、`/trade/order/item/create-comment` | — | `U/pages/goods/comment/add.vue:101,124` |

**状态页签（前端硬编码）**：全部 / 待付款 `0` / 待发货 `10` / 待收货 `20` / 待评价 `30`（同时传 `commentStatus=false`）（`U/pages/order/list.vue:147-167,323-328`）。

**状态文案 `formatOrderStatus`（前端硬编码，不走字典）**（`U/sheep/hooks/useGoods.js:117-137`）：

| `status` | 附加条件 | 文案 |
| --- | --- | --- |
| 0 | — | 待付款（描述里用 `payExpireTime` 显示截止时间） |
| 10 | `deliveryType === 1` | 待发货 |
| 10 | `deliveryType === 2` | 待核销 |
| 20 | — | 待收货 |
| 30 | `commentStatus` 为假 | 待评价 |
| 30 | `commentStatus` 为真 | 已完成 |
| 其它（含 40 及任何未知值） | — | 已关闭 |

**按钮可见性 `handleOrderButtons`（前端计算，后端不返回按钮）**（`U/sheep/hooks/useGoods.js:168-195`；渲染 `U/pages/order/list.vue:48-103`、`U/pages/order/detail.vue:206-254`）：

| 按钮 | 条件 |
| --- | --- |
| 拼团详情 | `type === 3` |
| 确认收货 | `status === 20` |
| 查看物流 | `logisticsId > 0` |
| 取消订单、继续支付 | `status === 0`（继续支付跳收银台，参数 `payOrderId`） |
| 评价 | `status === 30 && !commentStatus` |
| 删除订单 | `status === 40`（仅列表页有） |
| 查看详情（仅列表页） | `buttons.length === 0` |

**售后入口（订单详情内）**：订单 `status ∈ {10, 20, 30}` 且订单项 `afterSaleStatus === 0` 显示「申请售后」；`afterSaleStatus === 10` 显示「退款中」；`=== 20` 显示「退款成功」，后两者跳售后详情 `afterSaleId`（`U/pages/order/detail.vue:83-114`）。

### 2.7 售后 / 退款

| 页面 | 路由 | API（`trade/afterSale.js`） | 关键字段与规则 | 证据 |
| --- | --- | --- | --- | --- |
| 售后列表 | `/pages/order/aftersale/list`（`auth`） | `GET /trade/after-sale/page`（`statuses` 逗号分隔）、`DELETE /trade/after-sale/cancel` | `no`、`picUrl`、`spuName`、`properties[].valueName`、`refundPrice`、`way`（10 仅退款，否则退款退货）；页签：全部 / 申请中 `10` / 处理中 `20,30,40` / 已完成 `50` / 已拒绝 `61,62,63` | `U/pages/order/aftersale/list.vue:23-44,90-107,121-125` |
| 售后详情 | `/pages/order/aftersale/detail`（`auth`） | `GET /trade/after-sale/get`、`DELETE /trade/after-sale/cancel` | `refundPrice`、`no`、`createTime`、`updateTime`、`way`、`applyReason`、`applyDescription`、`count` | `U/pages/order/aftersale/detail.vue:51-99,177,192` |
| 售后进度 | `/pages/order/aftersale/log`（`auth`） | `GET /trade/after-sale-log/list?afterSaleId=` | 步骤条按 `status` 分段：`[10]`、`[20,30]`、`[40,50]`、`[61,62,63]` | `U/pages/order/aftersale/detail.vue:201-207`；`U/sheep/api/trade/afterSale.js:44-52` |
| 申请售后 | `/pages/order/aftersale/apply`（`auth`） | `POST /trade/after-sale/create`；`/trade/order/get-detail`；`/trade/config/get` | 可退金额取订单项 `payPrice` | `U/pages/order/aftersale/apply.vue:41,171,213,226` |
| 退货物流 | `/pages/order/aftersale/return-delivery`（`auth`） | `PUT /trade/after-sale/delivery`；`/trade/delivery/express/list` | 快递公司下拉 | `U/pages/order/aftersale/return-delivery.vue:57,69` |

售后状态文案（前端硬编码，`U/sheep/hooks/useGoods.js:202-228`）：`10` 申请售后、`20` 商品待退货、`30` 商家待收货、`40` 等待退款、`50` 退款成功、`61` 买家取消、`62` 商家拒绝、`63` 商家拒收货，其它显示「未知状态」。售后按钮：`status ∈ {10,20,30}` 显示取消；`status === 20` 显示填写退货信息（`U/sheep/hooks/useGoods.js:268-278`）。

### 2.8 分销

| 页面 | 路由（均 `auth`） | API（`trade/brokerage.js`、`pay/transfer.js`、`system/dict.js`） | 关键字段与取值 | 证据 |
| --- | --- | --- | --- | --- |
| 分销中心 | `/pages/commission/index` | 无数据接口（入口页） | — | `U/pages/commission/index.vue:32` |
| 我的佣金 | `/pages/commission/wallet` | `GET /trade/brokerage-user/get-summary`；分佣页签 `/trade/brokerage-record/page`；提现页签 `/trade/brokerage-withdraw/page`、`/get`；`/pay/transfer/sync` | 汇总 `withdrawPrice / frozenPrice / brokeragePrice`；分佣记录 `title / price / createTime / statusName / status`；提现记录 `typeName / price / createTime / status / type / payTransferId`（`status === 10 && type === 5 && payTransferId > 0` 时可同步转账） | `U/pages/commission/wallet.vue:17-44,126-169,242-248,304,322,347` |
| 分销订单 | `/pages/commission/order` | `GET /trade/brokerage-record/page`（`bizType: 1` 获得推广佣金） | 页签：全部 / 待结算 `0` / 已结算 `1`；行内文案 `status` 0 待结算、1 已结算、其它已取消；`bizId` 作为「订单编号」展示、`price`、`title` | `U/pages/commission/order.vue:42-53,105-128,138` |
| 申请提现 | `/pages/commission/withdraw` | `/trade/config/get`、`/trade/brokerage-user/get`、`POST /trade/brokerage-withdraw/create`；`GET /system/dict-data/type?type=brokerage_bank_name` | 提现方式文案：1 钱包余额、2 银行卡转账、3 微信账户、4 支付宝账户、5 微信零钱（类型 6 只出现在表单显隐条件里，页面没有对应文案）；最低金额 `brokerageWithdrawMinPrice`；冻结天数 `frozenDays`；提交金额 × 100 转分 | `U/pages/commission/withdraw.vue:16-35,52-57,86,91,148-151,242-254,282,290,298` |
| 我的团队 | `/pages/commission/team` | `GET /trade/brokerage-user/child-summary-page`、`/get-summary` | 下级 `avatar / nickname / brokeragePrice`；页签为一级 / 二级 | `U/pages/commission/team.vue:50-53,170,237,305,339` |
| 推广商品 | `/pages/commission/goods` | `/product/spu/page`、`GET /trade/brokerage-record/get-product-brokerage-price` | 预计佣金 `brokerageMinPrice / brokerageMaxPrice` | `U/pages/commission/goods.vue:24-28,103,117` |
| 排行榜 | `/pages/commission/promoter`、`/pages/commission/commission-ranking` | `GET /trade/brokerage-user/rank-page-by-user-count`、`/rank-page-by-price`、`/get-rank-by-price` | 按人数 / 按佣金排行 | `U/pages/commission/promoter.vue:88`；`U/pages/commission/commission-ranking.vue:87,105` |
| 绑定关系 | 登录后自动 | `PUT /trade/brokerage-user/bind`（`bindUserId`） | — | `U/sheep/platform/share.js:189`；`U/sheep/store/user.js:143-144` |

补充：`U/sheep/api/migration/`（`app.js`、`third.js`）是旧 Shopro 遗留的小程序直播 / Apple 登录接口，与本次「A → B」数据迁移无关（`U/sheep/api/migration/app.js:3-20`；`U/sheep/api/migration/third.js:3-17`）。

## 3. 管理端（yudao-ui-admin-vue3）

**总体结论（前端证据）**

- 页面都通过 `A/views/**` 下的视图渲染，URL 路径来自后端菜单数据（见 1.2）；按钮权限用 `v-hasPermi` 指令，权限串随表格列出。
- 状态列统一用 `<dict-tag :type="DICT_TYPE.X">` 渲染，字典在登录后一次性由 `/system/dict-data/simple-list` 拉取并缓存在 sessionStorage（`A/store/modules/dict.ts:6-7,13-30`；`A/api/system/dict/dict.data.ts:18`）。字典里没有的取值无法翻译成文案。
- 金额列用 `fenToYuan` / `fenToYuanFormat` / `floatToFixed2` 把「分」转成元显示（`A/views/pay/wallet/balance/index.vue:64-73`；`A/views/mall/trade/brokerage/user/index.vue:84-106`；`A/views/mall/trade/order/components/OrderTableColumn.vue:98-113`）。
- 本版本 `A/utils/dict.ts` 里没有 `MEMBER_USER_STATUS`，会员状态用的是 `COMMON_STATUS`（`A/views/member/user/index.vue:121`；`A/utils/dict.ts:147`）。
- `A/views/pay/` 下没有独立的渠道目录，支付渠道配置挂在「支付应用」页的子表单里（`A/views/pay/app/index.vue:79-178`）。

### 3.1 商品（`A/views/mall/product/`）

| 视图路径 | 调用的 API 文件与接口 | 列表列与表单字段 | 使用的字典类型 | 证据 |
| --- | --- | --- | --- | --- |
| `spu/index.vue`（SPU 列表） | `A/api/mall/product/spu.ts`：`/product/spu/page`（:65）、`/get-count`（:70）、`/create`（:75）、`/update`（:80）、`/update-status`（:85）、`/get-detail`（:90）、`/list`（:95）、`/delete`（:100）、`/export-excel`（:105）、`/list-all-simple`（:110） | 页签：出售中 `0` / 仓库中 `1` / 已售罄 `2` / 警戒库存 `3` / 回收站 `4`（以 `tabType` 传给后端）；搜索：商品名称、商品分类、创建时间；列：商品编号、商品信息、价格 `price`、销量 `salesCount`、库存 `stock`、排序、销售状态、创建时间；展开行：商品分类、市场价、成本价、浏览量、虚拟销量；权限 `product:spu:create / export / update / delete` | 未使用 `DICT_TYPE`；销售状态用前端常量 `ProductSpuStatusEnum`（-1 回收站 / 0 下架 / 1 上架） | `spu/index.vue:14-34,55,64,95-179,186-216,257-281`；`A/utils/constants.ts:215-226` |
| `spu/form/index.vue`（SPU 表单） | 同上 `get-detail / create / update` | 页签：基础设置、价格库存、物流设置、商品详情、其它设置；基础信息：商品名称、分类 `categoryId`、品牌 `brandId`、关键字、简介、封面图 `picUrl`、轮播图 `sliderPicUrls`；SKU：分销类型 `subCommissionType`、规格类型 `specType`、属性、规格表（图片、属性列、条码、销售价、市场价、成本价、库存、重量、体积、一级 / 二级返佣） | — | `spu/form/index.vue:3-44`；`spu/form/InfoForm.vue:4-57`；`spu/form/SkuForm.vue:11-48`；`spu/components/SkuList.vue:11-115` |
| `category/index.vue`（类目） | `A/api/mall/product/category.ts`：`/product/category/list`（:55）、`/create`（:35）、`/update`（:39）、`/delete`（:44）、`/get`（:49） | 列：名称、分类图标、排序、状态、创建时间；权限 `product:category:create / update / delete` | `COMMON_STATUS`（`common_status`） | `category/index.vue:29,40-82` |
| `brand/index.vue`（品牌） | `A/api/mall/product/brand.ts`：`/product/brand/page`（:55）、`/list-all-simple`（:60）、`/create`（:35）、`/update`（:39）、`/delete`（:44）、`/get`（:49） | 列：品牌名称、品牌图片、品牌排序、开启状态、创建时间 | `COMMON_STATUS` | `brand/index.vue:13-94` |
| `property/index.vue`、`property/value/index.vue`（属性） | `A/api/mall/product/property.ts`：`/product/property/page`（:51）、`/simple-list`（:56）、`/create`（:31）、`/update`（:36）、`/delete`（:41）；`/product/property/value/page`（:63）、`/simple-list`（:88）、`/create`（:73）、`/update`（:78）、`/delete`（:83） | 属性列：编号、属性名称、备注、创建时间；属性值列：编号、属性值名称、备注 | 无 | `property/index.vue:13-80`；`property/value/index.vue:11-72` |
| `comment/index.vue`（评价） | `A/api/mall/product/comment.ts`：`/product/comment/page`（:28）、`/get`（:33）、`/create`（:38）、`/update-visible`（:43）、`/reply`（:48） | 搜索：回复状态、商品名称、用户名称、订单编号、评论时间；列：评论编号、商品信息、用户名称、商品评分 `descriptionScores`、服务评分 `benefitScores`、评论内容、回复内容、评论时间、是否展示；权限 `product:comment:create / update` | 无 | `comment/index.vue:13-151` |

### 3.2 订单（`A/views/mall/trade/order/`）

| 视图路径 | 调用的 API 文件与接口（`A/api/mall/trade/order/index.ts`） | 列表列与表单字段 | 使用的字典类型 | 证据 |
| --- | --- | --- | --- | --- |
| `index.vue` + `components/OrderTableColumn.vue`（订单列表） | `/trade/order/page`（:125）、`/summary`（:130）、`/get-detail`（:135）、`/get-express-track-list`（:141）、PUT `/delivery`（:153）、`/update-remark`（:158）、`/update-price`（:163）、`/update-address`（:168）、`/pick-up-by-id`（:173）、`/pick-up-by-verify-code`（:179）、`/get-by-pick-up-verify-code`（:187） | 搜索：订单状态 `status`、支付方式 `payChannelCode`、创建时间、订单来源 `terminal`、订单类型 `type`、配送方式 `deliveryType`、快递公司 `logisticsId`、自提门店 `pickUpStoreId`、核销码 `pickUpVerifyCode`、聚合搜索；列：商品 `spuName`、订单号 `no`、下单时间 `createTime`、订单来源、支付渠道、支付时间 `payTime`、订单类型、商品原价×数量 `price / count`、售后状态 `afterSaleStatus`、实际支付 `payPrice`、买家 / 收货人（`user.nickname`、`receiverName`、`receiverMobile`、`receiverAreaName`、`receiverDetailAddress`，自提时显示门店）、配送方式、订单状态；行操作：详情（`trade:order:query`）、更多（`trade:order:update`）→ 发货（快递 + 待发货）、备注 | `TRADE_ORDER_STATUS`、`TRADE_ORDER_TYPE`、`TRADE_ORDER_ITEM_AFTER_SALE_STATUS`、`TRADE_DELIVERY_TYPE`、`PAY_CHANNEL_CODE`、`TERMINAL` | `index.vue:14-127,175-207,235`；`components/OrderTableColumn.vue:40-159` |
| `detail/index.vue`（订单详情） | `/trade/order/get-detail`（:308）、`/get-express-track-list`（:341） | 订单信息：订单号、买家、订单类型、订单来源、买家留言 `userRemark`、商家备注 `remark`、支付单号 `payOrderId`、付款方式、推广用户 `brokerageUser`、订单状态；商品表：`spuName / price / count / payPrice / afterSaleStatus`；金额：商品总额 `totalPrice`、运费金额 `deliveryPrice`、订单调价 `adjustPrice`、优惠劵优惠 `couponPrice`、VIP 优惠 `vipPrice`、活动优惠 `discountPrice`、积分抵扣 `pointPrice`、应付金额 `payPrice`；收货 / 物流 / 自提门店；按钮（`trade:order:update`）：待支付 → 调价、修改收货地址、备注；待发货且快递 → 发货、修改地址；待发货且自提 → 核销 | 同上 | `detail/index.vue:5-29,79-106,110-145,146-194` |
| `form/OrderDeliveryForm.vue` | `/trade/delivery`（:153） | 发货方式、物流公司、物流单号 | — | `form/OrderDeliveryForm.vue:4-21,76` |
| `form/OrderPickUpForm.vue` | `/pick-up-by-verify-code`（:179） | 核销码 `pickUpVerifyCode` | — | `form/OrderPickUpForm.vue:11,72` |
| `form/OrderUpdateAddressForm.vue` | `/update-address`（:168） | 收件人、手机号、所在地（地区树）、详细地址 | — | `form/OrderUpdateAddressForm.vue:4-18,35,72` |
| `form/OrderUpdatePriceForm.vue` | `/update-price`（:163） | 应付金额（总）、订单调价、调价后 | — | `form/OrderUpdatePriceForm.vue:4-11,72` |
| `form/OrderUpdateRemarkForm.vue` | `/update-remark`（:158） | 商家备注（字段未逐项核对） | — | `index.vue:232`；`A/api/mall/trade/order/index.ts:157-158` |

### 3.3 售后（`A/views/mall/trade/afterSale/`）

| 视图路径 | 调用的 API 文件与接口（`A/api/mall/trade/afterSale/index.ts`） | 列表列与表单字段 | 使用的字典类型 | 证据 |
| --- | --- | --- | --- | --- |
| `index.vue`（售后列表） | `/trade/after-sale/page`（:61） | 搜索：商品名称 `spuName`、退款编号 `no`、订单编号 `orderNo`、售后状态、售后方式、售后类型、创建时间；列：退款编号、订单编号、商品信息、订单金额 `refundPrice`、买家 `user.nickname`、申请时间、售后状态、售后方式 | `TRADE_AFTER_SALE_STATUS`、`TRADE_AFTER_SALE_WAY`、`TRADE_AFTER_SALE_TYPE` | `index.vue:7-80,115-159,176,267` |
| `detail/index.vue`（售后详情） | `/trade/after-sale/get-detail`（:68）、PUT `/agree`（:73）、`/disagree`（:78）、`/receive`（:83）、`/refuse`（:88）、`/refund`（:93） | 订单信息块读 `order.*`（配送方式、订单类型、订单来源、付款方式、商家备注、买家）；售后信息：退款编号 `no`、申请时间、售后类型 `type`、售后方式 `way`、退款金额、退款原因 `applyReason`、补充描述 `applyDescription`、凭证图片、退款状态；按钮：状态 10 → 同意售后 / 不同意；30 → 收货 / 拒绝收货；40 → 确认退款；售后日志操作人类型用 `USER_TYPE` | `TRADE_AFTER_SALE_STATUS / TYPE / WAY`、`TRADE_ORDER_TYPE`、`TRADE_DELIVERY_TYPE`、`TERMINAL`、`PAY_CHANNEL_CODE`、`USER_TYPE` | `detail/index.vue:5-31,36-79,94-111,139,156,175` |

### 3.4 分销（`A/views/mall/trade/brokerage/`）

| 视图路径 | 调用的 API 文件与接口（`A/api/mall/trade/brokerage/`） | 列表列与表单字段 | 使用的字典类型 | 证据 |
| --- | --- | --- | --- | --- |
| `user/index.vue`（分销用户） | `user/index.ts`：`/trade/brokerage-user/page`（:24）、`/create`（:18）、`/get`（:31）、PUT `/update-bind-user`（:36）、`/clear-bind-user`（:41）、`/update-brokerage-enable`（:46） | 搜索：推广员编号 `bindUserId`、推广资格 `brokerageEnabled`、创建时间；列：用户编号、头像、昵称、推广人数 `brokerageUserCount`、推广订单数量 `brokerageOrderCount`、推广订单金额 `brokerageOrderPrice`、已提现金额 `withdrawPrice`、已提现次数 `withdrawCount`、未提现金额 `price`、冻结中佣金 `frozenPrice`、推广资格、成为推广员时间 `brokerageTime`、上级推广员编号 `bindUserId`、推广员绑定时间 `bindUserTime`；权限 `trade:brokerage-user:create` | 无 | `user/index.vue:13-33,54,69-142,208` |
| `withdraw/index.vue`（提现） | `withdraw/index.ts`：`/trade/brokerage-withdraw/page`（:27）、`/get`（:32）、PUT `/approve`（:37）、`/reject`（:42） | 搜索：用户编号、提现类型、账号 `userAccount`、真实名字 `userName`、提现银行 `bankName`、状态、申请时间；列：编号、用户信息、提现金额 `price`、提现方式 `type`（1 显示 `-`，2 显示账号 / 真实姓名 / 银行）、提现信息（含收款码 `qrCodeUrl`）、申请时间、备注 `remark`、状态（附 `auditTime / auditReason / transferErrorMsg`）；操作（`trade:brokerage-withdraw:audit`）：通过 / 拒绝，提现失败（21）时另重试入口 | `BROKERAGE_WITHDRAW_TYPE`、`BROKERAGE_WITHDRAW_STATUS`、`BROKERAGE_BANK_NAME` | `withdraw/index.vue:13-80,101-197,219-221` |
| `record/index.vue`（佣金记录） | `record/index.ts`：`/trade/brokerage-record/page`（:5）、`/get`（:10） | 搜索：用户编号、业务类型 `bizType`、状态 `status`、创建时间；列：编号、用户编号、头像 `userAvatar`、昵称 `userNickname`、业务类型、业务编号 `bizId`、标题 `title`、金额 `price`、说明 `description`、状态、解冻时间 `unfreezeTime`、创建时间 | `BROKERAGE_RECORD_BIZ_TYPE`、`BROKERAGE_RECORD_STATUS` | `record/index.vue:13-47,68-106,122-124` |

### 3.5 支付（`A/views/pay/`）

| 视图路径 | 调用的 API 文件与接口（`A/api/pay/`） | 列表列与表单字段 | 使用的字典类型 | 证据 |
| --- | --- | --- | --- | --- |
| `app/index.vue`（支付应用，含渠道配置） | `app/index.ts`：`/pay/app/page`（:35）、`/get`（:40）、`/create`（:45）、`/update`（:50）、`/update-status`（:55）、`/delete`（:60）；`channel/index.ts`：`/pay/channel/get`（:25）、`/create`（:30）、`/update`（:35） | 列：应用标识 `appKey`、应用名、开启状态、支付宝配置、微信配置、钱包支付配置、模拟支付配置（按 `channelCodes` 判断是否已配置）；权限 `pay:app:create / update / delete` | `COMMON_STATUS` | `app/index.vue:12-56,67-196,223-266` |
| `order/index.vue`（支付单） | `order/index.ts`：`/pay/order/page`（:61）、`/get-detail`（:79）、POST `/submit`（:84）、`/export-excel`（:89） | 搜索：应用编号 `appId`、支付渠道、商户单号 `merchantOrderId`、支付单号 `no`、渠道单号 `channelOrderNo`、支付状态、创建时间；列：编号、创建时间、支付金额 `price`、退款金额 `refundPrice`、手续金额 `channelFeePrice`、订单号（`no`、`channelOrderNo`）、支付状态、支付渠道、支付时间 `successTime`、支付应用 `appName`、商品标题 `subject`；权限 `pay:order:export / query` | `PAY_ORDER_STATUS`、`PAY_CHANNEL_CODE` | `order/index.vue:14-81,100,111-172,192-197` |
| `refund/index.vue`（退款单） | `refund/index.ts`：`/pay/refund/page`（:56）、`/get`（:61）、POST `/create`（:66）、PUT `/update`（:71）、`/delete`（:76）、`/export-excel`（:81） | 搜索：应用编号、退款渠道、商户支付单号 `merchantOrderId`、商户退款单号 `merchantRefundId`、渠道支付单号 `channelOrderNo`、渠道退款单号 `channelRefundNo`、退款状态、创建时间；列：编号、创建时间、支付金额 `payPrice`、退款金额 `refundPrice`、退款订单号、支付订单号、退款状态、退款渠道、成功时间 `successTime`；权限 `pay:refund:export / query` | `PAY_REFUND_STATUS`、`PAY_CHANNEL_CODE` | `refund/index.vue:13-89,108,119-188,208-211` |
| `transfer/index.vue`（转账单） | `transfer/index.ts`：`/pay/transfer/page`（:29）、`/get`（:36）、`/export-excel`（:41） | 搜索：转账单号 `no`、转账渠道、商户单号 `merchantOrderId`、转账状态、收款人姓名 `userName`、收款人账号 `userAccount`、渠道单号 `channelTransferNo`、创建时间；列：编号、创建时间、支付应用 `appName`、转账金额 `price`、转账状态、订单号、收款人姓名、收款账号、转账标题 `subject`、转账渠道、转账成功时间 `successTime`；权限 `pay:transfer:export` | `PAY_CHANNEL_CODE`、`PAY_TRANSFER_STATUS` | `transfer/index.vue:11-86,105,116-170,189-190` |
| `wallet/balance/index.vue`（钱包余额） | `wallet/balance/index.ts`：`/pay/wallet/get`（:27）、`/page`（:32）、PUT `/update-balance`（:37） | 搜索：用户编号 `userId`、用户类型 `userType`、创建时间；列：编号、用户编号、用户类型、余额 `balance`、累计支出 `totalExpense`、累计充值 `totalRecharge`、冻结金额 `freezePrice`、创建时间 | `USER_TYPE` | `wallet/balance/index.vue:11-35,56-82,103-105` |
| `wallet/transaction/WalletTransactionList.vue`（钱包流水，内嵌于会员详情「余额」页签） | `wallet/transaction/index.ts`：`/pay/wallet-transaction/page`（:13） | 列：编号、关联业务标题 `title`、交易金额 `price`、钱包余额 `balance`、交易时间 `createTime` | 无 | `A/views/member/user/detail/UserBalanceList.vue:4-16,32` |
| `wallet/rechargePackage/index.vue`（充值套餐） | `wallet/rechargePackage/index.ts`：`/pay/wallet-recharge-package/page`（:13）、`/get`（:18）、`/create`（:23）、`/update`（:28）、`/delete`（:33） | 列：编号、套餐名、支付金额 `payPrice`、赠送金额 `bonusPrice`、状态、创建时间 | `COMMON_STATUS` | `wallet/rechargePackage/index.vue:11-30,48,59-93,115-118` |

### 3.6 会员（`A/views/member/`）

| 视图路径 | 调用的 API 文件与接口（`A/api/member/`） | 列表列与表单字段 | 使用的字典类型 | 证据 |
| --- | --- | --- | --- | --- |
| `user/index.vue`（会员用户） | `user/index.ts`：`/member/user/page`（:43）、`/select-page`（:54）、`/select-list`（:62）、`/get`（:69）、PUT `/update`（:74）、`/update-level`（:79）、`/update-point`（:84） | 搜索：用户昵称、手机号、邮箱、注册时间、登录时间、用户标签 `tagIds`、用户等级 `levelId`、用户分组 `groupId`；列：用户编号、头像、手机号、邮箱、昵称、等级 `levelName`、分组 `groupName`、用户标签 `tagNames`、积分 `point`、状态 `status`、登录时间 `loginDate`、注册时间 `createTime` | `COMMON_STATUS`（会员状态） | `user/index.vue:13-68,80,95-149,216-217` |
| `user/detail/index.vue`（会员详情） | 同上 `/get`；`A/api/pay/wallet/balance` | 页签：积分、签到、成长值、余额、收货地址、订单管理、售后管理、收藏记录、优惠劵、推广用户；账户信息：等级、成长值、当前积分、总积分、当前余额、支出金额、充值金额；基本信息：用户名、昵称、手机号、邮箱、性别、所在地、注册 IP、生日、注册时间、最后登录时间 | `SYSTEM_USER_SEX` | `user/detail/index.vue:33-62,74-75`；`user/detail/UserAccountInfo.vue:5-41,49-50`；`user/detail/UserBasicInfo.vue:14-68,143-145` |
| `user/detail/UserAddressList.vue`（收货地址，详情内嵌） | `address/index.ts`：`/member/address/list`（:14） | 列：地址编号、收件人名称 `name`、手机号 `mobile`、所在地区 `areaName`、收件详细地址 `detailAddress`、是否默认 `defaultStatus`、创建时间 | `COMMON_STATUS` | `user/detail/UserAddressList.vue:3-16,23-25` |
| `user/detail/` 下的 `UserBalanceList.vue`、`UserPointList.vue`、`UserExperienceRecordList.vue`、`UserSignList.vue` | `/pay/wallet-transaction/page`；`point/record/index.ts`：`/member/point/record/page`（:17）；`experience-record/index.ts`：`/member/experience-record/page`（:17）；`signin/record/index.ts`：`/member/sign-in/record/page`（:12） | 积分列：编号、获得时间、获得积分 `point`、总积分 `totalPoint`、标题 `title`、描述 `description`、业务编码 `bizId`、业务类型 `bizType` | `MEMBER_POINT_BIZ_TYPE`、`MEMBER_EXPERIENCE_BIZ_TYPE` | `user/detail/UserPointList.vue:11-84,99-101`；`user/detail/UserExperienceRecordList.vue:19`；`user/detail/index.vue:33-62` |
| `user/detail/` 下的 `UserOrderList.vue`、`UserAftersaleList.vue`、`UserFavoriteList.vue`、`UserCouponList.vue`、`UserBrokerageList.vue` | 复用订单 / 售后 / 商品 / 优惠券 / 分销接口 | 会员维度的订单、售后、收藏、优惠券、下级推广用户列表 | `TRADE_ORDER_STATUS`、`TRADE_ORDER_TYPE`、`TRADE_ORDER_ITEM_AFTER_SALE_STATUS`、`TRADE_DELIVERY_TYPE`、`PAY_CHANNEL_CODE`、`TERMINAL`、`TRADE_AFTER_SALE_STATUS / TYPE / WAY`、`PRODUCT_SPU_STATUS`、`PROMOTION_COUPON_STATUS / TAKE_TYPE`、`PROMOTION_DISCOUNT_TYPE` | `user/detail/UserOrderList.vue:14-70`；`user/detail/UserAftersaleList.vue:41-71`；`user/detail/UserFavoriteList.vue:30`；`user/detail/UserCouponList.vue:42-68` |
| `point/record/index.vue`（积分记录） | `/member/point/record/page`（:17） | 搜索：用户、业务类型、积分标题；列同上，多一列用户 | `MEMBER_POINT_BIZ_TYPE` | `point/record/index.vue:13-37,62-85,103-105` |
| `level/index.vue`（等级） | `level/index.ts`：`/member/level/list`（:16）、`/get`（:21）、`/list-all-simple`（:26）、`/create`（:31）、`/update`（:36）、`/delete`（:41） | 列：编号、等级图标 `icon`、等级背景图 `backgroundUrl`、等级名称、等级 `level`、升级经验 `experience`、享受折扣 `discountPercent`、状态、创建时间 | `COMMON_STATUS` | `level/index.vue:13-35,45-94,108-110` |
| `group/index.vue`（分组） | `group/index.ts`：`/member/group/page`（:12）、`/get`（:17）、`/create`（:22）、`/list-all-simple`（:27）、`/update`（:32）、`/delete`（:37） | 列：编号、名称、备注、状态、创建时间 | `COMMON_STATUS` | `group/index.vue:13-85,106-108` |
| `tag/index.vue`（标签） | `tag/index.ts`：`/member/tag/page`（:10）、`/get`（:15）、`/list-all-simple`（:20）、`/create`（:25）、`/update`（:30）、`/delete`（:35） | 列：编号、标签名称、创建时间 | 无 | `tag/index.vue:13-69,91` |
| `signin/config/index.vue`、`signin/record/index.vue`（签到） | `signin/config/index.ts`：`/member/sign-in/config/list`（:13）到 `/delete`（:33）；`signin/record/index.ts`：`/member/sign-in/record/page`（:12） | 签到记录列：编号、签到用户 `nickname`、签到天数 `day`、获得积分 `point`、签到时间 | `COMMON_STATUS`（仅配置页） | `signin/config/index.vue:29`；`signin/record/index.vue:13-71,87` |

说明：`A/views/member/` 下没有独立的收货地址页面，地址只在会员详情里只读展示（视图目录清单见 3.6 第 3 行的证据）。

### 3.7 文件（`A/views/infra/`）

| 视图路径 | 调用的 API 文件与接口（`A/api/infra/`） | 列表列与表单字段 | 使用的字典类型 | 证据 |
| --- | --- | --- | --- | --- |
| `file/index.vue`（文件列表） | `file/index.ts`：`/infra/file/page`（:17）、`/delete`（:22）、`/delete-list`（:27）、`/presigned-url`（:33）、`/create`（:40）、`/upload`（:45） | 搜索：文件路径 `path`、文件类型 `type`、创建时间；列：文件名 `name`、文件路径 `path`、URL `url`、文件大小 `size`、文件类型 `type`、文件内容（按 `url` 预览）、上传时间 `createTime`；权限 `infra:file:delete` | 无 | `file/index.vue:12-30,45,52,64-117,141` |
| `fileConfig/index.vue`（文件配置） | `fileConfig/index.ts`：`/infra/file-config/page`（:33）、`/get`（:38）、PUT `/update-master`（:43）、`/create`（:48）、`/update`（:53）、`/delete`（:58）、`/delete-list`（:63）、`/test`（:68） | 列：编号、配置名 `name`、存储器 `storage`、备注 `remark`、主配置 `master`、创建时间；权限 `infra:file-config:create / update / delete` | `INFRA_FILE_STORAGE`、`INFRA_BOOLEAN_STRING` | `fileConfig/index.vue:13-37,55-64,76-120,140-145` |

## 4. 状态字典与展示规则汇总

### 4.1 字典类型与取值

说明：字典常量取自 `A/utils/dict.ts`；「取值 → 文案」取自后端 Java 枚举（代码逻辑的权威来源）。`system_dict_data` 的种子数据不在仓库内，字典表里的实际文案未确认，可能与枚举名略有出入。

| 字典类型常量 | 字典编码 | 取值 → 文案 | 用在哪些页面 | 证据 |
| --- | --- | --- | --- | --- |
| `TRADE_ORDER_STATUS` | `trade_order_status` | 0 待支付（用户端显示「待付款」）、10 待发货（自提订单显示「待核销」）、20 已发货（用户端显示「待收货」）、30 已完成（用户端按 `commentStatus` 显示「待评价 / 已完成」）、40 已取消（用户端显示「已关闭」） | 管理端订单列表 / 详情、售后详情、会员详情订单页签；用户端订单列表 / 详情 / 页签 / 角标（硬编码） | `A/utils/dict.ts:217`；`TE/order/TradeOrderStatusEnum.java:20-24`；`A/utils/constants.ts:416-436`；`U/sheep/hooks/useGoods.js:117-137` |
| `TRADE_ORDER_TYPE` | `trade_order_type` | 0 普通订单、1 秒杀订单、2 砍价订单、3 拼团订单、4 积分商城 | 管理端订单列表 / 详情、售后详情、会员详情订单页签；用户端 `type === 3` 显示拼团按钮 | `A/utils/dict.ts:216`；`TE/order/TradeOrderTypeEnum.java:19-23`；`U/sheep/hooks/useGoods.js:170-173` |
| `TRADE_ORDER_ITEM_AFTER_SALE_STATUS` | `trade_order_item_after_sale_status` | 0 未售后、10 售后中、20 售后成功 | 管理端订单列表「售后状态」列与详情商品表；用户端订单详情售后按钮（10 退款中、20 退款成功） | `A/utils/dict.ts:218`；`TE/order/TradeOrderItemAfterSaleStatusEnum.java:19-21`；`U/pages/order/detail.vue:83-106` |
| `TRADE_DELIVERY_TYPE` | `trade_delivery_type` | 1 快递发货、2 用户自提（前端常量写作「到店自提」） | 管理端订单列表 / 详情、售后详情、会员详情订单页签；用户端订单文案、确认订单页 | `A/utils/dict.ts:219`；`TE/delivery/DeliveryTypeEnum.java:18-19`；`A/utils/constants.ts:403-410`；`U/sheep/helper/const.js:104-107` |
| `TERMINAL` | `terminal` | 0 未知、10 微信小程序、11 微信公众号、20 H5 网页、31 手机 App | 管理端订单列表 / 详情、售后详情、会员详情订单页签；用户端每个请求带 `terminal` 头 | `A/utils/dict.ts:148`；`CE/TerminalEnum.java:18-22`；`U/sheep/helper/const.js:6-12` |
| `TRADE_AFTER_SALE_STATUS` | `trade_after_sale_status` | 10 申请中（用户端「申请售后」）、20 卖家通过（「商品待退货」）、30 待卖家收货（「商家待收货」）、40 等待平台退款（「等待退款」）、50 完成（「退款成功」）、61 买家取消售后、62 卖家拒绝、63 卖家拒绝收货 | 管理端售后列表 / 详情、会员详情售后页签；用户端售后列表 / 详情 / 进度（硬编码） | `A/utils/dict.ts:213`；`TE/aftersale/AfterSaleStatusEnum.java:26-54`；`U/sheep/hooks/useGoods.js:202-228` |
| `TRADE_AFTER_SALE_WAY` | `trade_after_sale_way` | 10 仅退款、20 退货退款 | 管理端售后列表 / 详情、会员详情售后页签；用户端售后列表 / 详情（硬编码） | `A/utils/dict.ts:215`；`TE/aftersale/AfterSaleWayEnum.java:18-19`；`U/pages/order/aftersale/list.vue:34` |
| `TRADE_AFTER_SALE_TYPE` | `trade_after_sale_type` | 10 售中退款、20 售后退款 | 管理端售后列表 / 详情、会员详情售后页签 | `A/utils/dict.ts:214`；`TE/aftersale/AfterSaleTypeEnum.java:18-19` |
| `PAY_ORDER_STATUS` | `pay_order_status` | 0 未支付、10 支付成功、20 已退款、30 支付关闭 | 管理端支付单列表；用户端收银台（10 / 20 视为已支付，30 视为已过期） | `A/utils/dict.ts:193`；`PE/order/PayOrderStatusEnum.java:19-22`；`U/pages/pay/index.vue:137-158` |
| `PAY_REFUND_STATUS` | `pay_refund_status` | 0 未退款、10 退款成功、20 退款失败 | 管理端退款单列表 / 详情 | `A/utils/dict.ts:194`；`PE/refund/PayRefundStatusEnum.java:17-19` |
| `PAY_CHANNEL_CODE` | `pay_channel_code`（字符串型） | `wx_pub`、`wx_lite`、`wx_app`、`wx_native`、`wx_wap`、`wx_bar`、`alipay_pc`、`alipay_wap`、`alipay_app`、`alipay_qr`、`alipay_bar`、`alipay_lite`、`mock`、`wallet` | 管理端订单 / 售后 / 支付单 / 退款单 / 转账单列表；用户端订单详情的 `payChannelName`（后端查字典）与收银台渠道列表 | `A/utils/dict.ts:192`；`PE/PayChannelEnum.java:20-36`；`A/utils/constants.ts:108-159`；`TC/convert/order/TradeOrderConvert.java:184` |
| `PAY_TRANSFER_STATUS` | `pay_transfer_status` | 0 等待转账、5 转账进行中、10 转账成功、20 转账关闭 | 管理端转账单列表 / 详情（该页用字符串方式取字典） | `A/utils/dict.ts:198`；`PE/transfer/PayTransferStatusEnum.java:17-20`；`A/views/pay/transfer/index.vue:52` |
| `PAY_TRANSFER_TYPE` | `pay_transfer_type` | 未确认（未定位枚举） | 管理端转账相关表单 | `A/utils/dict.ts:197` |
| `PRODUCT_SPU_STATUS` | `product_spu_status` | 0 下架、1 上架（前端常量另有 -1 回收站） | 管理端会员详情收藏页签；SPU 列表用前端常量；用户端购物车 `spu.status !== 1` 视为失效 | `A/utils/dict.ts:209`；`yudao-module-mall/yudao-module-product/src/main/java/cn/sailstack/module/product/enums/spu/ProductSpuStatusEnum.java:19-20`；`A/utils/constants.ts:215-226`；`U/pages/index/cart.vue:38` |
| `COMMON_STATUS` | `common_status` | 0 开启、1 关闭 | 会员用户状态（代替 `member_user_status`）、类目、品牌、等级、分组、签到配置、支付应用、充值套餐、默认地址 | `A/utils/dict.ts:147`；`CE/CommonStatusEnum.java:19-20`；`yudao-module-member/src/main/java/cn/sailstack/module/member/dal/dataobject/user/MemberUserDO.java:59-63`；`A/views/member/user/index.vue:121` |
| `USER_TYPE` | `user_type` | 1 会员、2 管理员 | 管理端钱包余额列表、售后日志操作人 | `A/utils/dict.ts:146`；`CE/UserTypeEnum.java:16-17` |
| `BROKERAGE_WITHDRAW_STATUS` | `brokerage_withdraw_status` | 0 审核中、10 审核通过、11 提现成功、20 审核不通过、21 提现失败 | 管理端提现列表；用户端提现记录（后端查字典生成 `statusName`） | `A/utils/dict.ts:226`；`TE/brokerage/BrokerageWithdrawStatusEnum.java:18-22`；`A/utils/constants.ts:356-375` |
| `BROKERAGE_WITHDRAW_TYPE` | `brokerage_withdraw_type` | 1 钱包、2 银行卡、3 微信收款码、4 支付宝收款码、5 微信零钱、6 支付宝余额 | 管理端提现列表；用户端提现记录（后端查字典生成 `typeName`） | `A/utils/dict.ts:223`；`TE/brokerage/BrokerageWithdrawTypeEnum.java:19-24`；`A/utils/constants.ts:381-398` |
| `BROKERAGE_RECORD_STATUS` | `brokerage_record_status` | 0 待结算、1 已结算、2 已取消 | 管理端佣金记录；用户端分销订单 / 佣金记录 | `A/utils/dict.ts:225`；`TE/brokerage/BrokerageRecordStatusEnum.java:18-20`；`U/pages/commission/order.vue:44` |
| `BROKERAGE_RECORD_BIZ_TYPE` | `brokerage_record_biz_type` | 1 获得推广佣金、2 提现申请、3 提现申请驳回 | 管理端佣金记录；用户端分销订单（固定查 `bizType: 1`） | `A/utils/dict.ts:224`；`TE/brokerage/BrokerageRecordBizTypeEnum.java:18-20`；`U/pages/commission/order.vue:47,138` |
| `BROKERAGE_BANK_NAME` | `brokerage_bank_name`（字符串型） | 未确认（银行名称列表） | 管理端提现列表 / 搜索；用户端提现页银行下拉 | `A/utils/dict.ts:222`；`U/pages/commission/withdraw.vue:298` |
| `MEMBER_POINT_BIZ_TYPE`、`MEMBER_EXPERIENCE_BIZ_TYPE` | `member_point_biz_type`、`member_experience_biz_type` | 未确认（未定位枚举） | 管理端积分记录、会员详情积分 / 成长值页签 | `A/utils/dict.ts:205-206` |
| `INFRA_FILE_STORAGE`、`SYSTEM_USER_SEX`、`PROMOTION_COUPON_STATUS / TAKE_TYPE`、`PROMOTION_DISCOUNT_TYPE` | `infra_file_storage`、`system_user_sex`、`promotion_coupon_status / take_type`、`promotion_discount_type` | 未确认 | 文件配置、会员基本信息、会员优惠券页签 | `A/utils/dict.ts:152,177,229,232-233` |

### 4.2 订单角标口径（后端）

`/trade/order/get-count` 按当前登录用户统计：全部、待付款 = 状态 0、待发货 = 10、待收货 = 20、待评价 = 状态 30 且未评价、售后 = 申请中的售后单（`TC/controller/app/order/AppTradeOrderController.java:140-161`）。

### 4.3 前端常量与后端枚举不一致处（前端证据）

- 管理端前端常量 `PayOrderStatusEnum` 只有 0 / 10 / 20，且把 20 写成「未支付」；后端是 0 未支付 / 10 支付成功 / 20 已退款 / 30 支付关闭（`A/utils/constants.ts:196-208` 对 `PE/order/PayOrderStatusEnum.java:19-22`）。列表展示走字典，不受影响；若有逻辑引用该常量需另行核对。
- 管理端前端常量 `BrokerageWithdrawTypeEnum` 只到 4，后端到 6（`A/utils/constants.ts:381-398` 对 `TE/brokerage/BrokerageWithdrawTypeEnum.java:19-24`）。
- 用户端提现页只给出 1～5 的文案，类型 6 只出现在表单显隐条件中（`U/pages/commission/withdraw.vue:31-35,52-57`）。

## 5. 文件访问与租户上下文

### 5.1 图片 URL 与上传（前端证据）

| 端 | 图片 URL 如何拼接 | 上传走哪个接口 | 证据 |
| --- | --- | --- | --- |
| 用户端 | 不调文件接口换 URL，直接用业务接口返回的 URL，再经 `$url.cdn()` 处理：以 `http` 开头原样返回，否则拼接 `app.info.cdnurl`（硬编码 `https://file.sheepjs.com`）；缩略图 `$url.thumb()` 按 `app.info.filesystem`（硬编码 `qcloud`）追加裁剪参数 | 服务端上传：`uni.uploadFile` → `POST {baseURL}/app-api/infra/file/upload`，表单字段 `file`、`directory`，自带请求头 `tenant-id`（直接取 `.env` 的 `SHOPRO_TENANT_ID`）和 `Authorization: Bearer`；直连上传：`GET /infra/file/presigned-url` 后 `POST /infra/file/create`；当前 `SHOPRO_UPLOAD_TYPE=server` | `U/sheep/url/index.js:4-21,54-58`；`U/sheep/store/app.js:80-81`；`U/sheep/api/infra/file.js:6-43,46-64`；`U/.env:16` |
| 管理端 | 业务页面直接使用接口返回的 URL 字段（如商品列表 `row.picUrl`、文件列表 `url` 列），前端不拼接域名 | 上传组件 `UploadFile / UploadImg / UploadImgs` 用自定义 `http-request`：服务端上传 `POST {VITE_BASE_URL}/admin-api/infra/file/upload`（走统一 axios 封装，token 与租户头由拦截器注入），成功后 `response.data` 即文件 URL 并写回表单字段；直连上传走 `presigned-url` → `PUT uploadUrl` → `/infra/file/create`；当前 `VITE_UPLOAD_TYPE=server` | `A/views/mall/product/spu/index.vue:135-137`；`A/views/infra/file/index.vue:66`；`A/components/UploadFile/src/UploadFile.vue:11,98,151-160`；`A/components/UploadFile/src/useUpload.ts:13,28,43-59,65`；`A/api/infra/file/index.ts:31-46`；`yudao-ui/yudao-ui-admin-vue3/.env.local:10` |

迁移含义：业务表里的图片字段存的是完整 URL 字符串。迁移后若写入不以 `http` 开头的相对路径，用户端会把它拼到 Shopro 的示例 CDN 域名下，管理端则按相对路径请求当前站点，两边都无法显示。

### 5.2 租户携带（前端证据）

| 端 | 请求头名 | 从哪里取 | 证据 |
| --- | --- | --- | --- |
| 用户端 | `tenant-id` | uni storage 的 `tenant-id`，没有则取 `.env` 的 `SHOPRO_TENANT_ID`（默认 1）。启动时 `adaptTenant()` 解析租户：H5 先取 URL 参数 `tenantId`，没有则按当前 host 调 `GET /system/tenant/get-by-website`；小程序按 appId 调同一接口 | `U/sheep/request/index.js:101,304-306`；`U/sheep/store/app.js:134-165`；`U/sheep/api/infra/tenant.js:8-16` |
| 管理端 | `tenant-id`（`VITE_APP_TENANT_ENABLE=true` 时）；`visit-tenant-id`（已登录且设置了访问租户时） | 缓存键 `TenantId`：登录页按租户名调 `getTenantIdByName`，或按访问域名调 `getTenantByWebsite`，结果写入缓存 | `A/config/axios/service.ts:21,83-90`；`A/utils/auth.ts:102-116`；`A/views/Login/components/LoginForm.vue:217-218,239-245` |

### 5.3 未登录 / 切换租户时的行为（前端证据）

| 场景 | 用户端 | 管理端 |
| --- | --- | --- |
| 访问需登录的页面 | 路由守卫发现 `meta.auth` 且未登录时弹出登录弹窗，不跳转独立登录页（`U/sheep/router/index.js:69-70`） | 重定向到 `/login?redirect=<原路径>`；白名单为 `/login`、`/social-login`、`/auth-redirect`、`/bind`、`/register`、`/oauthLogin/gitee`、`/pms/kb/document/share`（`A/permission.ts:109-117,184-187`） |
| 接口返回未认证 | 刷新令牌，失败则登出并弹登录框（`U/sheep/request/index.js:123-127,225-291`） | 刷新令牌，失败则弹「重新登录」确认，清用户缓存与 token 后刷新页面（`A/config/axios/service.ts:193-239,315-337`） |
| 未登录调用需登录的接口 | `custom.auth: true` 的接口在未登录时直接拒绝并弹登录框（`U/sheep/request/index.js:74-78`） | 无对应机制，token 由拦截器统一附加（`A/config/axios/service.ts:74-81`） |
| 切换租户 | 启动时解析出的租户与旧值不同：清 token，用户需重新登录（`U/sheep/store/app.js:166-176`）；登出时重置用户、钱包、角标与购物车缓存（`U/sheep/store/user.js:117-127`） | 登录页重新识别租户后 `setTenantId`，再以新的 `tenant-id` 发起登录（`A/views/Login/components/LoginForm.vue:217-218,242-245`） |

## 6. 对历史数据展示的要求

以下条件都是从两个前端「读了哪些字段、按什么规则渲染」倒推出来的，均为前端证据；数据库非空、外键、唯一性等约束以 QB2（交易模块）、QB3（支付会员与基础模块）为准。

### 6.1 历史订单 / 售后 / 支付

| 类别 | 要求 | 证据 |
| --- | --- | --- |
| 归属用户 | 订单、售后按登录用户隔离（角标统计与列表都以当前登录用户为条件）；历史订单必须挂到迁移后的会员 `userId` 上，否则用户端查不到 | `TC/controller/app/order/AppTradeOrderController.java:145-159`；`U/sheep/api/trade/order.js:83-106` |
| 订单状态取值 | `status` ∈ {0, 10, 20, 30, 40}，其它值在用户端一律显示「已关闭」；`commentStatus` 必须有值（状态 30 时决定「待评价 / 已完成」）；`deliveryType` ∈ {1, 2}；`type` ∈ {0..4}（3 会显示拼团按钮，需要 `combinationRecordId`） | `U/sheep/hooks/useGoods.js:117-137,168-195` |
| 订单项 | `items[]` 每项需要 `id`、`spuId`、`skuId`、`picUrl`（绝对地址）、`spuName`、`properties[]`（数组，可为空但不能为 null）、`price`、`count`、`afterSaleStatus`（0 / 10 / 20）、`afterSaleId` | `U/pages/order/list.vue:26-33`；`U/pages/order/detail.vue:69-122` |
| 金额（单位：分） | `totalPrice`、`deliveryPrice`、`couponPrice`、`pointPrice`、`discountPrice`、`vipPrice`、`payPrice`、`refundPrice`、`adjustPrice`（管理端）以及订单项 `price` 都按分存储，前端统一除以 100 | `U/pages/order/detail.vue:168-201`；`U/sheep/hooks/useGoods.js:338-340`；`A/views/mall/trade/order/detail/index.vue:110-145` |
| 时间 | 后端把 `LocalDateTime` 序列化成毫秒时间戳，前端用 dayjs 格式化；迁移只需保证库内时间为正确的 `DATETIME` | `F/yudao-common/src/main/java/cn/sailstack/framework/common/util/json/databind/TimestampLocalDateTimeSerializer.java:58`；`U/sheep/helper/index.js:274-277` |
| 收货 / 物流 | 快递订单：`receiverAreaId > 0` 才显示地址块，且需要 `receiverName / receiverMobile / receiverAreaName / receiverDetailAddress`；`logisticsId > 0` 才显示「查看物流」，物流页读 `logisticsNo / logisticsName`；自提订单：`pickUpStoreId` 要能查到门店，`deliveryType === 2` 且已付款时显示核销码 | `U/pages/order/detail.vue:52-62,417-423`；`U/pages/order/express/log.vue:20-21`；`U/sheep/hooks/useGoods.js:178-181` |
| 支付关联 | `payChannelCode` 应是 `pay_channel_code` 字典里的编码，否则用户端「支付方式」显示 `-`；`payStatus` 决定「已付款 / 需付款」；待付款订单要有有效的 `payOrderId` 才能继续支付；`payTime` 为空则不显示支付时间 | `U/pages/order/detail.vue:150-159,192`；`TC/convert/order/TradeOrderConvert.java:184`；`U/pages/order/list.vue:97-103` |
| 管理端补充 | 列表「买家」读 `user.nickname`，自提订单按 `pickUpStoreId` 匹配门店名；详情「推广用户」读 `brokerageUser`；售后详情需要 `order`（订单信息）和 `orderItem`（商品行）两个关联对象 | `A/views/mall/trade/order/components/OrderTableColumn.vue:116-150`；`A/views/mall/trade/order/detail/index.vue:19,308`；`A/views/mall/trade/afterSale/detail/index.vue:5-31,94` |
| 售后 | `status` ∈ {10, 20, 30, 40, 50, 61, 62, 63}，`way` ∈ {10, 20}，`type` ∈ {10, 20}；用户端列表 / 详情直接读 `no`、`spuName`、`picUrl`、`properties[]`、`refundPrice`、`applyReason`、`applyDescription`、`count` | `U/pages/order/aftersale/list.vue:23-35`；`U/pages/order/aftersale/detail.vue:63-99`；`U/sheep/hooks/useGoods.js:202-228` |
| 支付单 | 支付单 `status` ∈ {0, 10, 20, 30}；`appId` 必须指向存在的支付应用（收银台用它查可用渠道）；`merchantOrderId` 关联交易订单（用户端支持用支付单号反查订单详情）；渠道编码须在字典内 | `U/pages/pay/index.vue:137-158,182`；`U/pages/order/detail.vue:445-451`；`PE/order/PayOrderStatusEnum.java:19-22` |

### 6.2 历史会员、钱包、积分、商品、分销

| 类别 | 要求 | 证据 |
| --- | --- | --- |
| 会员 | `status` ∈ {0, 1}（`common_status`）；`levelId`、`groupId` 要指向存在的等级 / 分组，列表显示后端给出的 `levelName / groupName`；`avatar` 为绝对地址；`mobile` 为空时用户端会提示绑定手机 | `A/views/member/user/index.vue:104-121`；`U/sheep/components/s-user-card/s-user-card.vue:7-10,30` |
| 收货地址 | `areaId` 要能在 `/system/area/tree` 地区树里找到（用户端据此显示地区名）；管理端显示 `name / mobile / areaName / detailAddress / defaultStatus` | `U/pages/user/address/list.vue:132`；`U/pages/user/address/edit.vue:15-72`；`A/views/member/user/detail/UserAddressList.vue:3-10` |
| 钱包 | 每个用户一条钱包（`balance` 按分）；流水必须带 `title`（后端创建流水时写入业务类型描述，是持久化字段）、带正负号的 `price`、`balance`、`bizType` ∈ {1..6}、`createTime` | `U/pages/user/wallet/money.vue:41-72`；`yudao-module-pay/src/main/java/cn/sailstack/module/pay/dal/dataobject/wallet/PayWalletTransactionDO.java:53`；`yudao-module-pay/src/main/java/cn/sailstack/module/pay/service/wallet/PayWalletServiceImpl.java:212,256`；`PE/wallet/PayWalletBizTypeEnum.java:18-23` |
| 积分 | 记录需带 `title`、`point`（正负）、`bizType`（管理端用 `member_point_biz_type` 翻译）、`bizId`、`totalPoint`、`createTime` | `U/pages/user/wallet/score.vue:63-70`；`A/views/member/point/record/index.vue:62-85` |
| 商品 | `status` ∈ {0, 1}（为 1 才能在购物车和详情页购买）；`stock`、`salesCount` 为数值；`picUrl`、`sliderPicUrls[]` 为绝对地址；每个 SKU 的 `properties[]` 为数组；类目 / 品牌的 `status` 用 `common_status` | `U/pages/goods/index.vue:24,59,96,179`；`U/pages/index/cart.vue:38-41`；`U/sheep/hooks/useGoods.js:377-405` |
| 分销 | 提现：`type` ∈ {1..6}、`status` ∈ {0, 10, 11, 20, 21}，银行卡类型的 `bankName` 要在 `brokerage_bank_name` 字典内，类型 5 且 `status === 10` 时读 `payTransferId`；佣金记录：`status` ∈ {0, 1, 2}、`bizType` ∈ {1, 2, 3}、`title`、`price`、`bizId`；分销用户：`bindUserId` 指向上级 | `U/pages/commission/wallet.vue:126-169`；`TE/brokerage/BrokerageWithdrawTypeEnum.java:19-24`；`A/views/mall/trade/brokerage/user/index.vue:69-139` |
| 字典 | 4.1 列出的字典类型在 B 库中要有对应数据：管理端用它渲染状态标签和筛选下拉，后端用它生成用户端的 `payChannelName / statusName / typeName`；整型字典与字符串字典的取值类型要与前端取法一致（`PAY_CHANNEL_CODE`、`PAY_TRANSFER_STATUS`、`BROKERAGE_BANK_NAME` 按字符串取） | `A/views/mall/trade/order/index.vue:32,53,73`；`A/views/pay/transfer/index.vue:52`；`A/views/mall/trade/brokerage/withdraw/index.vue:63`；`A/store/modules/dict.ts:13-30` |

### 6.3 A 商城概念在 B 前端没有展示位的部分（前端证据）

以下结论基于本报告覆盖到的页面；装修组件、营销活动页等未逐一检索。

| A 商城概念 | B 前端现状 | 证据 |
| --- | --- | --- |
| 礼包父子行 | 订单列表 / 详情把 `order.items` 当作平铺列表逐行渲染，没有父子行或明细折叠结构，订单项也没有父项标识的展示 | `U/pages/order/list.vue:26-34`；`U/pages/order/detail.vue:69-124`；`A/views/mall/trade/order/components/OrderTableColumn.vue:98-113` |
| 订金 / 尾款 | 用户端订单价格块只有商品总额、运费、优惠券、积分抵扣、活动优惠、会员优惠、需付款 / 已付款、已退款；管理端多一项订单调价；订单状态枚举没有「待付尾款」一类状态 | `U/pages/order/detail.vue:164-202`；`A/views/mall/trade/order/detail/index.vue:110-145`；`TE/order/TradeOrderStatusEnum.java:20-24` |
| 多币种账户 | 用户端余额页和管理端钱包列表都只有一个 `balance`，没有币种字段或多账户切换 | `U/pages/user/wallet/money.vue:17`；`A/views/pay/wallet/balance/index.vue:56-73` |
| 权益券码 | 管理端会员优惠券列表只有优惠券名称、类型、领取方式、状态、领取时间、使用时间；用户端优惠券页面未检索到券码字段 | `A/views/member/user/detail/UserCouponList.vue:42-68`；`U/pages/coupon/list.vue:19-22` |
| 分销等级 | 用户端没有分销等级展示（只有一级 / 二级下级页签）；管理端分销用户列表没有等级列；会员详情「推广用户」里的「等级」列读的是 `level` 字段（按用户端同名页签推断为层级，未在后端核对） | `U/pages/commission/team.vue:50-53,285`；`A/views/mall/trade/brokerage/user/index.vue:69-139`；`A/views/member/user/detail/UserBrokerageList.vue:11,46` |

## 7. 源码依据索引

### 7.1 结论与证据

| 结论 | 证据（路径:行号） |
| --- | --- |
| 用户端工程形态、依赖与版本 | `U/package.json:2-9,90-103`；`U/main.js:6-15`；`U/pages.json:9-86,688-702` |
| 用户端 baseURL、接口前缀、租户默认值 | `U/sheep/config/index.js:7-35`；`U/sheep/request/index.js:50-52`；`U/.env:5,11,16,19,38` |
| 用户端请求头（Authorization / terminal / tenant-id） | `U/sheep/request/index.js:94-101`；`U/sheep/helper/const.js:6-32` |
| 用户端 token 存储与 401 处理 | `U/sheep/store/user.js:83-95`；`U/sheep/request/index.js:114-127,225-291` |
| 后端兼容有无 `Bearer ` 前缀 | `F/yudao-spring-boot-starter-security/src/main/java/cn/sailstack/framework/security/core/util/SecurityFrameworkUtils.java:50-52` |
| 管理端依赖、构建与版本 | `yudao-ui/yudao-ui-admin-vue3/package.json:3,12-16,50-95,142-167`；`yudao-ui/yudao-ui-admin-vue3/pnpm-workspace.yaml:1-8` |
| 管理端 baseURL、请求头、401 处理、加密开关 | `A/config/axios/config.ts:10-25`；`A/config/axios/service.ts:79-90,107-120,193-239,303-337` |
| 管理端路由动态生成与登录守卫 | `A/utils/routerHelper.ts:17,101-118`；`A/store/modules/permission.ts:40,50-65`；`A/permission.ts:109-117,184-187` |
| 用户端订单状态文案、按钮、角标 | `U/sheep/hooks/useGoods.js:117-137,168-195`；`U/pages/order/list.vue:48-103,147-167,323-328`；`U/pages/order/detail.vue:206-254`；`TC/controller/app/order/AppTradeOrderController.java:140-161` |
| 用户端售后状态文案与按钮 | `U/sheep/hooks/useGoods.js:202-228,268-278`；`U/pages/order/aftersale/list.vue:90-107` |
| 用户端订单详情字段 | `U/pages/order/detail.vue:15-62,139-201,402-455` |
| 用户端收银台与支付渠道 | `U/pages/pay/index.vue:137-158,168,182`；`U/sheep/api/pay/order.js:5-23`；`U/sheep/api/pay/channel.js:5-11`；`U/sheep/platform/pay.js:90-105,307-339` |
| 用户端钱包 / 积分 / 地址 / 购物车字段 | `U/pages/user/wallet/money.vue:17,41-72,147-164`；`U/pages/user/wallet/score.vue:20,63-70,138-142`；`U/pages/user/address/edit.vue:15-72,108-112`；`U/sheep/store/cart.js:16-28`；`U/pages/index/cart.vue:38-61` |
| 用户端分销页面与字典调用 | `U/pages/commission/wallet.vue:17-44,126-169,242-248`；`U/pages/commission/order.vue:42-53,105-138`；`U/pages/commission/withdraw.vue:31-35,52-57,282-298` |
| 用户端个人中心由装修模板驱动 | `U/pages/index/user.vue:31-35`；`U/sheep/store/user.js:29-36,50-115`；`U/sheep/components/s-block-item/s-block-item.vue:52-58` |
| 用户端无会员等级展示 | `U/pages/commission/team.vue:50-53,285-324`（唯一的 `level` 引用） |
| 图片 URL 拼接规则 | `U/sheep/url/index.js:4-21,54-58`；`U/sheep/store/app.js:73-82` |
| 用户端上传接口 | `U/sheep/api/infra/file.js:6-43,46-64` |
| 管理端上传接口 | `A/components/UploadFile/src/useUpload.ts:13,28,43-59,65`；`A/components/UploadFile/src/UploadFile.vue:11,98,151-160`；`A/api/infra/file/index.ts:31-46` |
| 用户端租户解析与切换 | `U/sheep/request/index.js:101,304-306`；`U/sheep/store/app.js:134-180`；`U/sheep/api/infra/tenant.js:8-16` |
| 管理端租户来源 | `A/utils/auth.ts:102-116`；`A/views/Login/components/LoginForm.vue:217-218,239-245` |
| 用户端需登录页面与接口的处理 | `U/sheep/router/index.js:69-70`；`U/sheep/request/index.js:74-78` |
| 字典常量定义 | `A/utils/dict.ts:146-148,152,177,192-198,205-226,229,232-233` |
| 字典加载与缓存 | `A/store/modules/dict.ts:6-7,13-30`；`A/api/system/dict/dict.data.ts:18` |
| 前端常量与后端枚举不一致 | `A/utils/constants.ts:196-208,356-398`；`PE/order/PayOrderStatusEnum.java:19-22`；`TE/brokerage/BrokerageWithdrawTypeEnum.java:19-24` |
| 订单 / 售后 / 配送 / 分销枚举取值 | `TE/order/TradeOrderStatusEnum.java:20-24`；`TE/order/TradeOrderTypeEnum.java:19-23`；`TE/order/TradeOrderItemAfterSaleStatusEnum.java:19-21`；`TE/aftersale/AfterSaleStatusEnum.java:26-54`；`TE/aftersale/AfterSaleTypeEnum.java:18-19`；`TE/aftersale/AfterSaleWayEnum.java:18-19`；`TE/delivery/DeliveryTypeEnum.java:18-19`；`TE/brokerage/BrokerageWithdrawStatusEnum.java:18-22`；`TE/brokerage/BrokerageRecordStatusEnum.java:18-20`；`TE/brokerage/BrokerageRecordBizTypeEnum.java:18-20` |
| 支付 / 商品 / 通用枚举取值 | `PE/order/PayOrderStatusEnum.java:19-22`；`PE/refund/PayRefundStatusEnum.java:17-19`；`PE/transfer/PayTransferStatusEnum.java:17-20`；`PE/wallet/PayWalletBizTypeEnum.java:18-23`；`PE/PayChannelEnum.java:20-36`；`yudao-module-mall/yudao-module-product/src/main/java/cn/sailstack/module/product/enums/spu/ProductSpuStatusEnum.java:19-20`；`CE/CommonStatusEnum.java:19-20`；`CE/UserTypeEnum.java:16-17`；`CE/TerminalEnum.java:18-22` |
| 会员状态使用通用状态枚举 | `yudao-module-member/src/main/java/cn/sailstack/module/member/dal/dataobject/user/MemberUserDO.java:59-63`；`A/views/member/user/index.vue:121` |
| 用户端名称字段由后端查字典生成 | `TC/convert/order/TradeOrderConvert.java:184`；`yudao-module-pay/src/main/java/cn/sailstack/module/pay/enums/DictTypeConstants.java:10`；`TC/controller/app/brokerage/AppBrokerageRecordController.java:44-45`；`TC/controller/app/brokerage/AppBrokerageWithdrawController.java:52-53` |
| 钱包流水 `title` 为持久化字段 | `yudao-module-pay/src/main/java/cn/sailstack/module/pay/dal/dataobject/wallet/PayWalletTransactionDO.java:53`；`yudao-module-pay/src/main/java/cn/sailstack/module/pay/service/wallet/PayWalletServiceImpl.java:212,256` |
| 后端时间序列化为毫秒时间戳 | `F/yudao-common/src/main/java/cn/sailstack/framework/common/util/json/databind/TimestampLocalDateTimeSerializer.java:58` |
| 金额按分存储、前端换算 | `U/sheep/hooks/useGoods.js:338-340`；`A/views/pay/wallet/balance/index.vue:64-73`；`A/views/mall/trade/order/components/OrderTableColumn.vue:98-113` |
| `properties` 被直接 `.map()` | `U/pages/order/list.vue:30`；`U/pages/order/detail.vue:75`；`U/pages/order/aftersale/list.vue:29` |
| 管理端订单列表 / 详情列与操作 | `A/views/mall/trade/order/index.vue:14-127,175-207`；`A/views/mall/trade/order/components/OrderTableColumn.vue:40-159`；`A/views/mall/trade/order/detail/index.vue:5-194,308,341`；`A/api/mall/trade/order/index.ts:125-187` |
| 管理端售后列与操作 | `A/views/mall/trade/afterSale/index.vue:7-80,115-159`；`A/views/mall/trade/afterSale/detail/index.vue:5-79`；`A/api/mall/trade/afterSale/index.ts:61-93` |
| 管理端分销列与字典 | `A/views/mall/trade/brokerage/user/index.vue:13-142`；`A/views/mall/trade/brokerage/withdraw/index.vue:13-197`；`A/views/mall/trade/brokerage/record/index.vue:13-106` |
| 管理端商品列与字典 | `A/views/mall/product/spu/index.vue:14-216,257-281`；`A/views/mall/product/spu/form/InfoForm.vue:4-57`；`A/views/mall/product/spu/components/SkuList.vue:11-115`；`A/views/mall/product/category/index.vue:29-82`；`A/views/mall/product/brand/index.vue:13-94`；`A/views/mall/product/comment/index.vue:13-151` |
| 管理端支付列与字典 | `A/views/pay/app/index.vue:12-196`；`A/views/pay/order/index.vue:14-172`；`A/views/pay/refund/index.vue:13-188`；`A/views/pay/transfer/index.vue:11-170`；`A/views/pay/wallet/balance/index.vue:11-82` |
| 管理端会员列与字典 | `A/views/member/user/index.vue:13-149`；`A/views/member/user/detail/index.vue:33-62`；`A/views/member/user/detail/UserAddressList.vue:3-16`；`A/views/member/user/detail/UserPointList.vue:11-84`；`A/views/member/level/index.vue:13-94`；`A/views/member/point/record/index.vue:13-85` |
| 管理端文件列与字典 | `A/views/infra/file/index.vue:12-117`；`A/views/infra/fileConfig/index.vue:13-120` |
| A 概念无展示位 | `U/pages/order/list.vue:26-34`；`U/pages/order/detail.vue:164-202`；`U/pages/user/wallet/money.vue:17`；`A/views/pay/wallet/balance/index.vue:56-73`；`A/views/member/user/detail/UserCouponList.vue:42-68`；`A/views/member/user/detail/UserBrokerageList.vue:11,46` |
| 环境端口与项目说明不一致 | `U/.env:11`；`yudao-ui/yudao-ui-admin-vue3/.env.local:7`；`AGENTS.md:11` |

### 7.2 未确认项

| 事项 | 原因 |
| --- | --- |
| 字典表（`system_dict_data`）里各字典的实际取值与文案 | 仓库内未找到字典种子数据；4.1 的文案来自 Java 枚举 |
| `pay_transfer_type`、`member_point_biz_type`、`member_experience_biz_type`、`infra_file_storage`、`system_user_sex`、`brokerage_bank_name`、优惠券相关字典的取值 | 未定位到对应枚举或未展开读取 |
| 管理端各页面的 URL 路径 | 由后端菜单数据决定，前端代码中没有 |
| 管理端 SPU 页签 `tabType`（0～4）如何映射到状态 / 库存条件 | 由后端 `/product/spu/page` 解释，未在后端核对 |
| 用户端 `salesCount` 是否包含虚拟销量 | 前端只读一个字段，需看后端 VO |
| 个人中心实际启用哪些装修组件 | 取决于后端装修模板数据 |
| `UserBrokerageList.vue` 的 `level` 字段含义 | 未在后端核对 |
| 签到页、订单备注表单、支付单 / 退款单 / 转账单详情弹窗的逐项字段 | 未逐行读取 |
