# 汇付收银台（`huifuCashier`）前端接入方案

> 依据（后端对接文档）：`doc/汇付收银台支付接口对接文档.md`
> 关联文档：`doc/收银台支付逻辑整理方案.md`（收银台现状、组合支付、礼包尾款限制、返回行为、结果确认）
>
> **判定依据只有一个**：`/pay/submit` 响应的 **`pay_type === 'huifuCashier'`** → 走「拉起汇付微信小程序收银台」路径；其它一律沿用既有逻辑。
> 拉起方式：**H5 直接打开 `scheme_code`**；**APP 用 `plus.runtime.openURL(scheme_code)` 为主，失败由 `plus.share`（微信 OpenSDK）兜底**。
>
> **硬约束**：① 微信支付方式继续沿用 `coin_id = 100`，不新增/不调整任何编码；② 通道按请求返回动态判断，前端不预设。
>
> **状态**：✅ 已编码并简化（2026-10-15）。改动 `utils/pay.js`、`pages/payment/payment.vue`、`utils/net.js`（1 行加固）。

---

## 0. 结论先行

| 问题 | 结论 |
|---|---|
| 判定方式 | **只看 `pay_type`**：`huifuCashier` → 收银台拉起路径；其它 `pay_type` → 原逻辑一行不改。**不使用 `pay_data.invoke_type`** |
| 拉起参数 | `pay_data.scheme_code`（缺失时退 `pay_url`） |
| APP 端 | **主力**：`plus.runtime.openURL(scheme_code)`（调用即视为已发起）→ **兜底**：失败回调触发 `plus.share` 微信 OpenSDK `launchMiniProgram({ id: gh_id, path: 'path?p=pre_order_id&s=app', type: 0 })` |
| H5 端 | 直接 `window.location.href = scheme_code` |
| 小程序端 | 不支持（`weixin://` 只能由原生层打开）→ 明确提示 |
| 结果确认 | 沿用 `hasInitiatedPayment` + `onShow → queryPayStatus(paycode)`；收银台通道放宽为 6 次 / 2s |
| 灰度/回滚 | 后端 `pay_wechat_channel` 切回 `huifu` 即回滚，前端无感 |
| 发布顺序（硬性） | **前端先发版**，后端才能切 `pay_wechat_channel=huifuCashier`（后端文档 §1/§7-1） |

---

## 1. 后端能力速览（前端只需知道这些）

### 1.1 `pay_type` 全通道枚举

| `pay_type` | 通道 | 前端动作 |
|---|---|---|
| `wechat` | 微信支付（V2/V3） | `wxpay()`（有 `prepayid` 调起；H5 跳 `mweb_url`） |
| `alipay` | 支付宝 | `alipay()` / `pay_url` / `pay_qr` |
| `sandpay` / `jainpay` | 杉德 / 嘉联 | 跳 `pay_url` / 展示 `pay_qr`（本项目当前无此分支） |
| `huifu` | 汇付·聚合支付（原生调起） | `wxpay()`（SDK 参数透传） |
| **`huifuCashier`** | **汇付·收银台** | **拉起汇付微信小程序收银台（本方案）** |
| *(无 / `data` 为 `null`)* | 内部支付（余额、积分） | 无需调起，`code=0` 即完成（现状） |

> ⚠️ **字段陷阱**：`data.order_sn` **不是业务订单号**，实为**支付流水号 paycode**；轮询用 `data.paycode`（本项目已用），业务订单号前端自行持有。
>
> ⚠️ **通道由后台决定**：`pay_wechat_channel` 可在 `huifu`（原生）⇄ `huifuCashier`（收银台）秒级切换，**前端请求参数完全一致**，只能依据响应里的 `pay_type` 执行；不得用 `coin_id` 等前端条件猜通道。

### 1.2 `huifuCashier` 响应结构（真实联调返回）

```json
{
  "code": 0, "payment_type": "shop",
  "data": {
    "order_sn": "261015143026447791",
    "pay_amount": "0.13",
    "paycode": "261015143026447791",
    "identifier": "261015143026447791",
    "pay_type": "huifuCashier",
    "pre_order_type": "3",
    "pre_order_id": "H2023112713461700667284637",
    "pay_data": {
      "invoke_type": "miniapp_scheme",
      "scheme_code": "weixin://dl/business/?t=f5x3WMhYPat",
      "jump_url": "",
      "appid": "wxd1b54ceabdfdbd4f",
      "gh_id": "gh_1a8554fca417",
      "path": "pages/cashier/cashier",
      "private_info": "oppsHosting://",
      "seq_id": "APP_2022033147154783"
    },
    "pay_info": "{...miniapp_data 原文...}",
    "pay_url": "weixin://dl/business/?t=f5x3WMhYPat",
    "pay_qr": ""
  }
}
```

| 字段 | 前端用途 |
|---|---|
| `paycode` | `/pay/status` 轮询凭据 |
| `pay_data.scheme_code` | **拉起用的微信 URL Scheme**（APP 走原生层打开；H5 直接跳转）；缺失时退 `pay_url` |
| `pay_data.gh_id` / `path` + `pre_order_id` | **`plus.share` 兜底**用：`launchMiniProgram({ id: gh_id, path: path?p=pre_order_id&s=app, type: 0 })` |
| `pay_amount` | 展示核对（金额以服务端为准） |
| `pay_data.invoke_type` / `jump_url` / `appid` / `seq_id` / `private_info` | **前端不使用**（后端保留字段，排障时参考） |

### 1.3 后端注意事项中与前端相关的 4 条

| # | 内容 | 前端动作 |
|---|---|---|
| 1 | 旧版本不含 `pay_type=huifuCashier` 分支，切通道后无法拉起 | 先发前端、后端再切 |
| 2 | 成功判定唯一依据是 `/pay/status` | 不得以 submit 返回值/回跳参数判成功 |
| 3 | 轮询要有兜底，间隔 1–2s，超时提示并允许手动刷新 | 见 §4.3 |
| 4 | 调起参数有效期由汇付控制，**立即使用不要缓存**；`weixin://` 只能由**原生层**打开 | 拿到即打开 |

---

## 2. 现状盘点（前端，精确到行号）

| 项 | 现状 | 位置 |
|---|---|---|
| 支付方式编码 | `<100` 平台余额；`100` 微信、`101` 支付宝；`103/104/106/107` 线下 | `pages/payment/payment.vue:62-66` |
| 提交入口 | `balancePay()` → `postRequest(paysubmit, param, true)` | `payment.vue:463-...` |
| 线上分流 | `isOnline(payId)` → `wxpay()` / `alipay()`（APP）、跳 `h5_url`（H5） | `payment.vue:487-...` |
| 结果确认 | `queryPayStatus(paycode)`：3 次 / 1.5s、单次 3s 超时；`onShow` 自动触发 | `payment.vue:151-156, 590-...` |
| 微信配置 | `manifest.json` 已配 `payment.weixin` 与 `share.weixin`（`wxe51bf53ee11bf217` + UniversalLinks） | `manifest.json:59-86` |
| 请求头 | `postRequest` 已支持第 4 参 `extraHeaders`（与 `getRequest` 对齐） | `utils/net.js:207-209` |

> 现有 `huifu` 聚合通道的参数（`appid/partnerid/prepayid/...`）由 `utils/pay.js` 的 `wxpay()` 透传给 `uni.requestPayment`，`huifuCashier` 响应**不带这些字段**，不分支就会调起失败 —— 这就是必须改的原因。

---

## 3. 拉起方式设计

### 3.1 分发总览

```
/pay/submit 成功 (code===0)
   │
   ├─ data 为 null / pay_type 为空        → 内部支付（余额/积分）：直接成功页（现状）
   │
   ├─ pay_type === 'huifuCashier'         → 拉起汇付微信小程序收银台
   │      ├─ H5        ──► window.location.href = pay_data.scheme_code
   │      ├─ APP       ──► plus.runtime.openURL(scheme_code)
   │      │                  └─ 失败(errorCB) ──► plus.share → launchMiniProgram(gh_id, path?p=pre_order_id&s=app)
   │      └─ 小程序端   ──► 提示「当前平台不支持」
   │
   └─ 其它 pay_type（wechat / alipay / huifu…）→ 现有逻辑一行不改
```

### 3.2 为什么是「openURL 主力 + OpenSDK 兜底」

| 级别 | 方式 | 前提 | 说明 |
|---|---|---|---|
| 主力 | `plus.runtime.openURL(scheme_code)` | 已安装微信 | 最贴合汇付约定；`weixin://` scheme 只能由原生层打开；**无需 APP 与小程序关联** |
| 兜底 | `plus.share` → `weixin.launchMiniProgram({ id: gh_id, path, type: 0 })` | **微信开放平台需将 APP 与该小程序关联**；`manifest.json` 已配 `share.weixin` | OpenSDK 直达小程序收银台页（`gh_id`/`path`/`pre_order_id` 均由后端下发），`openURL` 失败时使用 |

> uni-app 官方口径：App 端**不支持** `uni.navigateToMiniProgram`，App 打开微信小程序用 `plus.share.launchMiniProgram`（`id` 为小程序**原始 ID**，`gh_` 开头；`type` `0`=正式版/`1`=测试版/`2`=体验版）。

### 3.3 返回 APP 的时机

| 情形 | 是否触发 `onShow` | 结果确认 |
|---|---|---|
| 小程序内支付完成并返回 APP | ✅ | `queryPayStatus(paycode)` → `paid` → 成功页 |
| 支付后**停留在微信** | ❌ | 后端异步通知落库；订单列表/详情可见最新状态 |
| 中途退出小程序/杀微信 | ✅（回 APP 即触发） | 继续轮询，可能查到 `paid` |

---

## 4. 实现（已落地）

### 4.1 `utils/pay.js`：`openHuifuCashier`

```js
// #ifdef APP-PLUS
export function openHuifuCashier(payData, handlers) {
  handlers = handlers || {};
  const pd = (payData && payData.pay_data) || {};
  const schemeCode = pd.scheme_code || (payData && payData.pay_url) || '';
  const preOrderId = payData && payData.pre_order_id;

  const ok = (type) => { if (typeof handlers.onLaunch === 'function') handlers.onLaunch(type); };
  const fail = (reason) => {
    console.warn('[huifuCashier] 拉起失败: ' + reason);
    if (typeof handlers.onError === 'function') handlers.onError(reason);
  };

  // 兜底：微信 OpenSDK 直达小程序收银台页（path 需拼预下单号与来源标识）
  const launchByOpenSDK = () => {
    if (!(pd.gh_id && pd.path && preOrderId)) return fail('缺少小程序调起参数');
    if (!plus.share || !plus.share.getServices) return fail('当前环境不支持微信分享服务');
    const sep = String(pd.path).indexOf('?') > -1 ? '&' : '?';
    plus.share.getServices(
      (services) => {
        const weixin = (services || []).find((s) => s.id === 'weixin');
        if (!weixin) return fail('未找到微信分享服务');
        weixin.launchMiniProgram(
          { id: pd.gh_id, path: `${pd.path}${sep}p=${preOrderId}&s=app`, type: 0 }, // type 0=正式版
          () => ok('sdk'),
          (e) => fail('小程序拉起失败' + (e && e.message ? ('（' + e.message + '）') : ''))
        );
      },
      () => fail('获取微信分享服务失败')
    );
  };

  if (!schemeCode) return launchByOpenSDK();

  // 主力：微信 URL Scheme（weixin:// 只能由原生层打开）
  // ⚠️ plus.runtime.openURL 返回 void（不是 boolean），失败只能靠 errorCB 感知：
  //    调用即按"已发起"处理，失败回调里再走 OpenSDK 兜底
  try {
    plus.runtime.openURL(schemeCode, (e) => {
      console.warn('[huifuCashier] openURL 失败: ' + (e && e.message));
      launchByOpenSDK();
    });
    return ok('scheme');
  } catch (e) {
    console.warn('[huifuCashier] openURL 异常: ' + (e && e.message));
    return launchByOpenSDK();
  }
}
// #endif

// #ifndef APP-PLUS
// H5 不调用本函数；小程序端 weixin:// 只能由原生层打开 → 直接走失败分支
export function openHuifuCashier(payData, handlers) {
  if (handlers && typeof handlers.onError === 'function') handlers.onError('当前平台不支持');
}
// #endif
```

### 4.2 `pages/payment/payment.vue`：按 `pay_type` 分支

```js
if (isOnline(payId)) {
  this.hasInitiatedPayment = true;
  this.pay.channel = payData.pay_type || '';

  if (this.pay.channel === 'huifuCashier') {
    const schemeCode = (payData.pay_data && payData.pay_data.scheme_code) || payData.pay_url || '';
    // #ifdef H5
    if (schemeCode) {
      window.location.href = schemeCode;            // H5：直接打开 scheme_code
    } else {
      this.hasInitiatedPayment = false;
      uni.showToast({ title: '支付链接缺失', icon: 'none' });
    }
    // #endif
    // #ifndef H5
    this.relaxCheckForCashier();                    // 放宽结果确认节奏
    openHuifuCashier(payData, {
      onLaunch: () => uni.showToast({ title: '请在微信内完成支付', icon: 'none', duration: 2500 }),
      onError: (reason) => {
        this.hasInitiatedPayment = false;
        this.pay.channel = '';
        console.error('汇付收银台拉起失败：', reason);
        uni.showToast({ title: '支付拉起失败：' + (reason || '请重新下单'), icon: 'none', duration: 3000 });
      }
    });
    // #endif
  } else {
    // #ifdef H5 … 现有 h5_url 跳转 … #endif
    // #ifndef H5  if (payId == 100) wxpay(...) else alipay(...)  // #endif
  }
}
```

> 只新增一个 `if` 分支，`wxpay/alipay`、线下、余额、组合支付逻辑**一律不改**。

**组合支付（与通道无关，无需特殊处理）**

组合支付（余额主腿 + 微信副腿）时前端一次提交两腿：`payment[0]`（平台币，`-1`=余额全额/已付金额）、`payment[1]`（`100`，`null`=支付剩余全部）。**余额腿由服务端扣除**，`/pay/submit` 返回的只是微信腿的调起参数，收银台只收"还需支付"这一笔 —— 天然是单笔支付，与通道无关：

| 后端通道 | 组合支付时返回 | 前端动作 |
|---|---|---|
| `huifu`（原生） | 微信 SDK 参数 | `wxpay()` |
| `huifuCashier`（收银台） | `pay_type=huifuCashier` + `scheme_code`（金额=还需支付） | 拉起收银台 |

### 4.3 结果确认与错误码

| 项 | 处理 |
|---|---|
| 结果确认 | 沿用 `queryPayStatus(paycode)`（`onShow` 自动触发）；收银台通道 `relaxCheckForCashier()` → `maxCheckCount=6`、`checkInterval=2000` |
| 未确认到 | Toast「支付结果确认中，请稍后在订单列表查看」+ 回订单列表（现有逻辑） |
| `8082` 订单已支付 | 直接按成功处理（`successGoUrl()`） |
| `8090` 金额不一致 | 重新 `getPayList()` + Toast「金额已变化，请重新支付」 |
| `-1` | Toast 服务端返回信息，提示重试 |
| `10000` | `utils/net.js` 已自动跳登录 |

### 4.4 平台差异

| 平台 | 处理 |
|---|---|
| App-Android / App-iOS | `openHuifuCashier`（`openURL` + OpenSDK 兜底）；**必须整包发布**（wgt 热更不含原生层） |
| H5 | 直接 `window.location.href = scheme_code` |
| 微信小程序 | 不调用（`#ifndef H5` 内走非 APP 的失败分支，提示「当前平台不支持」） |

---

## 5. 改动清单（已实施）

| 文件 | 改动 |
|---|---|
| `utils/pay.js` | 新增 `openHuifuCashier(payData, handlers)`：`#ifdef APP-PLUS` 实现（`openURL(scheme_code)` + `plus.share` OpenSDK 兜底）；`#ifndef APP-PLUS` 失败分支 |
| `pages/payment/payment.vue` | import +1；`data.pay.channel`；`data.checkInterval`；`online` 分支按 `pay_type` 分发（H5 直接打开 scheme / APP 走 `openHuifuCashier`）；`relaxCheckForCashier()`；`retryPayStatus` 用 `this.checkInterval`；`8082`/`8090` 分流 |
| `utils/net.js` | `postRequest` 增加第 4 参 `extraHeaders` 并透传（1 行加固） |
| `manifest.json` / `pages.json` | **无需改动** |

---

## 6. 发布顺序与灰度（硬性）

| 步骤 | 动作 | 说明 |
|---|---|---|
| 1 | 前端发布含 `pay_type=huifuCashier` 分支的版本并灰度 | **必须先行**；否则后端一切通道，旧版 APP 拉起即失败 |
| 2 | 后端 `pay` 组 `pay_wechat_channel` 切 `huifuCashier` | 秒级生效、可随时切回 `huifu` 回滚 |
| 3 | 观察 `/pay/status` 轮询成功率与拉起失败率 | 前端已有 `[huifuCashier]` 日志可定位 |

> 回滚 = 后端切回 `huifu`，前端无感、无需发版。

---

## 7. 边界与兜底

| # | 场景 | 前端处理 |
|---|---|---|
| 1 | `scheme_code` 缺失 | 直接走 OpenSDK 兜底；两者都不可用时 Toast「支付拉起失败：<原因>」 |
| 2 | 未安装微信 | `openURL` 失败 → OpenSDK `nativeClient=false` → 同上提示 |
| 3 | APP 未与小程序关联（OpenSDK 兜底） | `launchMiniProgram` 失败 → 同上提示；上线前真机验证 |
| 4 | scheme 已失效/次数用尽 | 打开无反应 → 用户返回 APP 后轮询得 `unpaid` → 可重新支付（重新提交生成新预下单） |
| 5 | 小程序内取消支付 | 不误报成功；订单待付，可再次确认支付 |
| 6 | 支付后停留微信不回 APP | 轮询不触发；异步通知落库，订单列表可见最新状态 |
| 7 | 轮询到上限仍未确认 | Toast「支付结果确认中，请稍后在订单列表查看」+ 回订单列表 |
| 8 | 重复点击「确认支付」 | `isChecking` 去重（现有逻辑） |
| 9 | 组合支付（余额 + 微信） | 与通道无关，按后端配置执行（§4.2） |
| 10 | 礼包尾款 | 规则不变：订金用过的在线支付方式仍隐藏/禁提交，微信按 `100` 参与 |
| 11 | 支付成功回跳 | 不变：`shop`→`/pages/order/order?type=0`、`course`→`/pages/course/order` |

---

## 8. 自测清单（真机）

| # | 场景 | 期望 |
|---|---|---|
| 1 | 商城订单选微信 → 确认支付（后端 `huifuCashier`） | 拉起微信「汇付收银台」小程序 |
| 2 | 小程序内支付成功 → 返回 APP | `onShow` 确认到 `paid` → 成功 Toast → 回订单列表 |
| 3 | 小程序内支付成功但停留微信 | 订单列表显示已支付（异步通知），无错误提示 |
| 4 | 小程序内取消支付 | 不误报成功；订单待付，可重新支付 |
| 5 | 卸载/禁用微信 | 提示「支付拉起失败：…」，可换支付方式，不卡死 |
| 6 | 后端切回 `huifu`（回滚演练） | 走原生 `uni.requestPayment`，行为与改前一致 |
| 7 | 课程订单（`area_code=course`） | 支付成功回 `/pages/course/order` |
| 8 | 礼包订金 / 尾款 | 金额=阶段金额；尾款仍禁用订金用过的在线支付方式 |
| 9 | 组合支付（余额不足 → 副支付微信） | 金额=还需支付；两种通道各验证一次 |
| 10 | 重复快速点击「确认支付」 | 只拉起一次，不重复预下单 |
| 11 | iOS / Android 双端 | 均能拉起；iOS 重点验证 `weixin://` 可被 `openURL` 打开 |
| 12 | H5 端 | 直接打开 `scheme_code`（微信），返回后 `onShow` 可确认结果 |
| 13 | 通道来回切换 | 前端均能正确拉起（验证按 `pay_type` 动态分发） |

---

## 9. 前端侧风险

| # | 风险 | 影响 | 缓解 |
|---|---|---|---|
| 1 | iOS 无法打开 `weixin://` | 拉起失败 | 真机验证；失败由 OpenSDK 兜底 |
| 2 | APP 未在微信开放平台关联小程序 | OpenSDK 兜底失效 | 提前完成关联；主力 `openURL` 不依赖关联 |
| 3 | scheme 有效期/次数限制（微信侧控制） | 偶发拉起无反应 | 立即打开不缓存；失败给明确提示 |
| 4 | 用户停留微信不回 APP | 无法即时确认 | 异步通知 + 订单列表状态；`onShow` 兜底查询 |
| 5 | 发布顺序颠倒（后端先切） | 旧版 APP 拉起失败、客诉 | 严格执行 §6 步骤 1→2 |
| 6 | 误把 `data.order_sn` 当业务订单号 | 查单/对账错 | 轮询一律用 `data.paycode` |

---

## 10. 决策记录（2026-10-15）

| # | 问题 | 结论 |
|---|---|---|
| 1 | 通道固定还是按返回执行？ | **按请求返回的通道执行**：只看 `pay_type`，不预设、不硬编码；后台切通道前端零改动 |
| 2 | 判定是否使用 `invoke_type`？ | **不使用**。`pay_type === 'huifuCashier'` 即走拉起小程序路径 |
| 3 | APP 拉起方式 | `plus.runtime.openURL(scheme_code)` + `plus.share`（微信 OpenSDK）兜底 |
| 4 | H5 拉起方式 | 直接打开 `scheme_code` |
| 5 | `frontUrl` | 暂传空串 |
| 6 | 是否新增 webview 承载页 | **不加** |
| 7 | 组合支付是否走收银台 | **按后端配置执行，前端不加限制** |
| 8 | 结果确认节奏 | 收银台通道 6 次 / 2s |

---

## 11. 实施与修复记录

### 11.1 已实施

| 文件 | 改动 |
|---|---|
| `utils/pay.js` | `openHuifuCashier(payData, handlers)`（`#ifdef APP-PLUS` 实现 + `#ifndef APP-PLUS` 失败分支） |
| `pages/payment/payment.vue` | `import`、`data.pay.channel`、`data.checkInterval`、按 `pay_type` 分发、`relaxCheckForCashier()`、`retryPayStatus` 用 `this.checkInterval`、`8082`/`8090` 分流 |
| `utils/net.js` | `postRequest` 第 4 参 `extraHeaders`；顺带清理多余的第 4 个实参 |

### 11.2 联调问题修复（重要坑）

| # | 现象 | 根因 | 修复 |
|---|---|---|---|
| 1 | APP 下**必然**「支付拉起失败，请重新下单」，小程序未被拉起 | **`plus.runtime.openURL` 返回 `void`（不是 `boolean`）**。原实现 `if (plus.runtime.openURL(scheme)) {...}` 条件**恒为假** → 主路径永远被判失败、每次都掉进兜底；未关联小程序即失败 → `onError` | 改为「调用即视为已发起 + `errorCB` 里再兜底」 |
| 2 | 判定逻辑含 `invoke_type`（`miniapp_scheme` / `url`）与 webview 分支，冗余 | 需求明确：**只按 `pay_type` 判断**即可；不使用 `invoke_type` | 删除 `invoke_type`、`jump_url`、Android Intent 兜底、`isApplicationExist` 诊断等分支 |

### 11.3 诊断日志（HBuilderX 控制台 / chrome://inspect）

```
[huifuCashier] scheme_code=weixin://dl/business/?t=xxx gh_id=gh_xxx path=pages/cashier/cashier pre_order_id=H...
[huifuCashier] openURL 失败: <message>       ← openURL 异步失败时打印，随后自动走 OpenSDK 兜底
[huifuCashier] 拉起失败: <原因>               ← 两级都失败时打印
```

> `onError(reason)` 的原因会同时 Toast 出来（联调期便于现场定位；上线可按需改回统一文案）。

---

## 12. 附录

### 12.1 参考文档

| 内容 | 位置 |
|---|---|
| 后端对接文档（本文依据） | `doc/汇付收银台支付接口对接文档.md` |
| 收银台现状/组合支付/礼包尾款/返回行为 | `doc/收银台支付逻辑整理方案.md` |
| 汇付 App 收银台 | https://paas.huifu.com/docs/bzb/#/ythsk/tyzxsyt/app_syt |
| 微信小程序预下单（`pre_order_type=3` → `miniapp_data.scheme_code`） | https://paas.huifu.com/open/doc/api/#/cpjs/api_cpjs_wxpreorder |
| uni-app 小程序跳转（App 端用 `plus.share`） | https://uniapp.dcloud.net.cn/api/plugins/navigateToMiniProgram.html |
| HTML5+ `plus.runtime.openURL` / `plus.share.launchMiniProgram` | https://www.html5plus.org/doc/zh_cn/runtime.html 、 https://www.html5plus.org/doc/zh_cn/share.html |

### 12.2 关键结论留档

1. `pre_order_type=3`（微信预下单）返回的是 **`miniapp_data`（小程序调起参数，核心 `scheme_code`）**，不是 H5 地址；前端用 `pay_data.scheme_code`（兜底 `pay_url`）。
2. APP 端拉起顺序：**`plus.runtime.openURL(scheme_code)` 主力 → 失败用 `plus.share.launchMiniProgram` 兜底**；H5 直接 `location.href = scheme_code`（`weixin://` 只能由原生层打开）。
3. **`plus.runtime.openURL` 无返回值**（`void`），失败只能通过 `errorCB` 感知 —— 不能用 `if (openURL(...))` 判断。
4. `data.order_sn` 是 **paycode**（支付流水号），不是业务订单号。
5. 通道按 `pay_type` 动态分发；组合支付与独立支付同等对待，不做通道限制。
6. **必须先发前端**，后端才能切 `pay_wechat_channel=huifuCashier`。
