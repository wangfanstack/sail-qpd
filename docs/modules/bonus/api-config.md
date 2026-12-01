# bonus 模块 - 奖金配置 API（管理后台）

> 前缀 `/admin-api` 由包路径自动映射；权限标识格式 `bonus:{域}:{操作}`。
> 三类配置都是**只新增版本**：没有 update / delete 接口，历史版本不可修改。每次新增都会写一条 `bonus_operation_log` 审计日志（与业务操作同事务）。
> 菜单与按钮权限见 `script/sql/bonus/2026_12_01-bonus-phase1-menu.sql`。

## 1. 商品奖金规则 `/admin-api/bonus/product-rule`

维护每个 SPU / SKU 的单品 PV 以及是否参与各类奖金。商品销售价与 PV 分开维护，PV 不默认等同于售价。

### 1.1 新增版本 `POST /create`

权限：`bonus:product-rule:create`

| 参数 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| spuId | Long | 是 | 商品 SPU 编号 |
| skuId | Long | 否 | 商品 SKU 编号；为空表示新增该 SPU 的默认规则（落库为 0） |
| isGiftPackage | Boolean | 是 | 是否尊享礼包 |
| directEnabled | Boolean | 是 | 是否参与尊享礼包直推佣金 |
| incrementalEnabled | Boolean | 是 | 是否参与老板增量佣金 |
| marketEnabled | Boolean | 是 | 是否计入市场业绩 PV |
| unitPv | BigDecimal | 是 | 单品 PV，最多 14 位整数、4 位小数，不能为负 |
| effectiveTime | LocalDateTime | 是 | 生效时间 |
| reason | String | 是 | 变更原因，最多 255 字符 |
| remark | String | 否 | 备注，最多 500 字符 |

逻辑：校验 SPU 存在、SKU 存在且属于该 SPU → 版本号 = 该 SKU 最大版本 + 1 → 写入新版本 → 写审计日志。返回版本编号。

### 1.2 获得版本 `GET /get?id=`

权限：`bonus:product-rule:query`。返回 `BonusProductRuleRespVO`（含 id、spuId、skuId、version、四个开关、unitPv、effectiveTime、reason、remark、createTime）。

### 1.3 版本分页 `GET /page`

权限：`bonus:product-rule:query`。查询条件：spuId、skuId、isGiftPackage、createTime[]。

## 2. PV 换算率版本 `/admin-api/bonus/exchange-rate`

PV 兑人民币的换算率，当前默认 1 PV = 1 元。订单支付成功时锁定当时适用的版本。

| 接口 | 权限 | 说明 |
| --- | --- | --- |
| `POST /create` | `bonus:exchange-rate:create` | 入参：rate（最多 12 位整数、6 位小数，不能为负）、effectiveTime、reason、remark；版本号全局递增 |
| `GET /get?id=` | `bonus:exchange-rate:query` | 返回 id、version、rate、effectiveTime、reason、remark、createTime |
| `GET /page` | `bonus:exchange-rate:query` | 查询条件：createTime[] |

## 3. 奖金规则版本 `/admin-api/bonus/rule-version`

各类奖金比例与算法版本。V1.7 确认的比例：第 1、2 名有效直推 30%；老板第 3 名及以后 55%；增量佣金 25%；平级奖励 40%；帮扶奖金池 20%。

| 接口 | 权限 | 说明 |
| --- | --- | --- |
| `POST /create` | `bonus:rule-version:create` | 入参：directFirstRate、directBossRate、incrementalRate、peerRate、supportRate（取值 [0, 1]，4 位小数）、algorithmVersion（≤ 32 字符）、effectiveTime、reason、remark；版本号全局递增 |
| `GET /get?id=` | `bonus:rule-version:query` | 返回全部字段与 createTime |
| `GET /page` | `bonus:rule-version:query` | 查询条件：createTime[] |

## 4. 错误码

| 错误码 | 说明 |
| --- | --- |
| `1_020_000_000` | 奖金表只允许追加，禁止更新或删除 |
| `1_020_000_001` | 金额小数位超过 2 位，不能转换为分 |
| `1_020_001_000` | 商品奖金规则不存在 |
| `1_020_001_001` | 商品 SPU 不存在 |
| `1_020_001_002` | 商品 SKU 不存在 |
| `1_020_001_003` | 商品 SKU 不属于该 SPU |
| `1_020_002_000` | PV 换算率版本不存在 |
| `1_020_003_000` | 奖金规则版本不存在 |

## 5. 配置项

`application.yaml` 的 `yudao.bonus.*`（对应 `BonusProperties`）：

| 配置项 | 默认 | 说明 |
| --- | --- | --- |
| enabled | false | 总开关 |
| shadow-mode | true | 影子模式：只计算不入账 |
| direct-bonus-enabled | false | 直推佣金生成 |
| incremental-bonus-enabled | false | 老板增量佣金生成 |
| unfreeze-enabled | false | 奖金解冻 |
| settlement-enabled | false | 周结算 |
| rotation-enabled | false | 市场周随机轮换 |
| legacy-brokerage-enabled | false | 旧分销（trade_brokerage_*）；新旧两套不得同时计奖 |
| business-time-zone | Asia/Shanghai | 业务时区；业务周为 [周一 00:10, 下周一 00:10) |
