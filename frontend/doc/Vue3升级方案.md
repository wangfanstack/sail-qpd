# Vue3 升级方案（uni-app 项目 `2601_MALL`）

> 范围：H5 + Android App（离线壳 `HBuilder-HelloUniApp`）+ wgt 热更新，含商城与 IM 全模块
> 状态：**代码迁移全部完成（P0.5～P5、P7、P8）；P6 真机验收按业务决定暂缓**（产物与操作手册已备齐，可直接执行）
> v2 修订（2026-10-06）：1) §9 六项决策全部拍板并落到 §2/§3/§6/§10；2) 新增 §4.9「main.js 标准写法与全局挂载收敛方案」专项讨论
> v3 修订（2026-10-06）：1) §9 增补决策 8/9（D 组排期、不做零全局）；2) 新增 §11「二轮评审：可行性复核 + 按 uni-app 标准的优化项」（O1～O16）；3) 依据新实测**修正两处结论**（框架内置模块重定向、Vue3 不需要 `uni.promisify.adaptor`）；4) 附录 A.2 补内置模块重定向验证
> v4 修订（2026-10-06）：1) §9 增补决策 11～14，O9～O12 全部确认执行；2) 新增 §12「三轮评审：官方/行业标准符合性复核 + 剩余冗余与优化项」（R1～R6、W1～W4、技术债清单）；3) 附录 A.3 补 easycom 与 less 注入实测；4) 工时更新为 20 人日（§12.6）
> v5 修订（2026-10-06，**全部决策已确认**）：1) §9 增补决策 15（R2/R3 无引用代码全部删除）与 16（W1 证书入库保留、不做修改）；2) §12.4 R2 细化为"16 个整函数删除 + 7 个仅去 `export`"，并标注两处级联关系与删除顺序；R3 补充"仅具名导入、无动态取值"的安全性复核；3) §12.5 登记 W1 为已知并接受的风险；4) 工时更新为 **20.5 人日**（不含 P8 约 19）
> v6 修订（2026-10-06，**P0.5 已执行完毕**）：1) 新增 §13「P0.5 执行记录」（删除 257 文件 / −68,213 行 / −1.66MB；悬空引用 0；H5 构建 DONE）；2) 依据执行实测**修正 §6.1 与 §6.2 两处判定错误**（`pages/` 下的"组件式页面"、相对路径 import 归一化）；3) 记录 2 处现存脚本缺陷（`uni.sh` 缺 polyfill、`-p app` vs `-p app-plus`）
> v7 修订（2026-10-06，**P1+P2+P3 已执行完毕**）：新增 §14「P1+P2+P3 执行记录」——工具链切 Vue3/Vite、入口标准重写（`main.js` 226→57 行、全局 43→15）、easycom 化、悬浮球迁移、CJS→ESM 45 文件、配置 JSON 化；**H5 与 app-plus 构建均 DONE，H5 dev 首页渲染通过（正文 1992 字）**；并记录构建暴露并修复的 4 类存量隐患（dev 代理与 `api/` 目录冲突、16 个不存在的 api 常量、`postRequests`、`config/.env` 引用）
> v8 修订（2026-10-06，**P4+P5 已执行完毕**）：新增 §15「P4+P5 执行记录」——Vue2 写法清理全部清零（生命周期 9 / `$set` 10 / `v-if+v-for` 15 / 旧插槽 2 / deep 9 / `~@/` 13 / `@vite-ignore` / `wx.` / `v-html` 3）；**O12 按实际情况调整**（拆出纯变量 `styles/vars.less` 全局注入、删 28 处 theme.less import）；**O7 复核后判定不需要改**；**mp-html 升级 2.1.5→2.5.2**（修复 Vue3 下 `node.vue` 自引用导致的 TDZ 白屏）；新发现并修复 2 个存量缺陷（`crop.vue` 绑定不存在方法的 `dragEnd`、`kf.vue` 未判能力的 `onKeyboardHeightChange`）；新增校验脚本 `scripts/check-handlers.js`、`scripts/check-runtime.js`；**H5 90 页运行期巡检 0 个 JS 错误，H5/App 构建均 DONE**
> 基线环境：HBuilderX 5.23（`plugins/uniapp-cli-vite`，uni-app 编译器 `3.0.0-alpha-5010220260604001`，内置 Vite 5.2.8 / Vue 3.4.21 / Vuex 4.1.0 / Vue-i18n 9.1.9）
> v9 修订（2026-10-06，**P6 准备 + P7 已执行完毕**）：1) 新增 §16「P6 真机验证：分工与操作手册」（三条通路对比、勾选式冒烟清单、日志抓法）与 §17「P7 执行记录」；2) **打包链路修复**：`pack-app.sh` 在环境 JSON 化后 `require('./config/.env.<env>')` 已失效（云打包取不到包名），并清理已失效的 `.build-env.js` 改写逻辑与 webpack 时代注释（该文件**保留**，仍是 HBuilderX GUI 的环境开关）；3) **实测产出**：wgt `b1.2.82.wgt`、离线壳 debug APK（58.7 MB，含 TRTC/keep-alive 原生插件，`plus["uni-app"].control=uni-v3` 已核验）；4) `README.md` 全面改版（Vue3 技术栈 + easycom/白名单/禁止清单等编码规范 + 4 个校验脚本 + 环境切换原理 + 云打包与离线打包说明）
> v10 修订（2026-10-06，**P8 已执行完毕**）：新增 §18「P8 执行记录」——脚本侧全局方法 import 化（90 文件 / 249 调用点），**全局挂载 15 → 7（只剩模板白名单）**；新增校验脚本 `scripts/check-helper-imports.js`；执行中发现并修复 codemod 的「注释误判 → 定义模块自引用 import」bug（`utils/restrictor.js`）
> v11 修订（2026-10-06）：新增 §19「空图片地址拼 `?x-oss-process=` 导致的伪请求」（9 处兜底，含 dev 报 `Failed to resolve import "../../api"` 的根因说明）与 §20「nvue 后代选择器导致通话页按钮文字样式一直未生效」（改为 class 选择器，顺带消除构建日志里 `TrtcCloudImpl.js (5:17/5:25)` 的 sourcemap 位置提示）
> v12 修订（2026-10-06）：新增 §21「app 构建版本号被自增两次（+2）」——根因是 uni-app 对 app 端跑**两遍 Vite 构建**（`nvueAppService` + `nvue`），而 `vite.config.js` 顶层的自增副作用被执行两次；已用 `globalThis` 进程级标记修复为单次自增，并说明版本号**不可回滚**（避免与已产出 wgt 撞号）。同时**更正 §20.2 的错误结论**：那两行 `TrtcCloudImpl.js (5:17/5:25)` sourcemap 提示与 nvue CSS 报错无关（用户实测 CSS 报错已消失而它仍在），实为 app 端 nvue/weex 那一遍编译处理 `TrtcCloudImpl.js`（全项目唯一含 `__awaiter` 降级 helper）时的位置反查失败提示，不影响产物
> v11 修订（2026-10-07，**§24 版本号递增策略收敛**）：`dev`/`build` 一律不再递增版本号，只有 `pack:app`/`pack:wgt` 与 HBuilderX「发行」才递增 —— 判定改用显式标记 `YK_BUMP`（脚本置 1/0，GUI 发行走兜底）；顺带修掉**云打包从不递增**且会带上一次构建残留环境（appid/名称/版本）的问题：抽出 `scripts/sync-manifest.js` 作为 manifest 改写的单一来源，云打包在提交前显式执行 bump + sync
> v10 修订（2026-10-06，**§22 App 白屏已修复 + §23 冗余文件清理**）：1) §22 记录真机白屏的根因与修复（`main.js` 中 `createSSRApp` 字面量劫持 uni 编译器字符串替换 → 改用 `createVueApp`，实测产物计数 0→1）；2) **§23 Vue3 冗余文件清理**：删除 `vue.config.js`（已被 `vite.config.js` 接管，且其 `require('./config/.env')` 已失效）、`h5check*.js`、空目录 `design/`、0 引用的 `uni_modules/uni-data-select/`；`api_docs.json` 归位 `doc/`；清理修复前 APK 与 Vue2 时代旧产物；并记录 `androidPrivacy.json` / `nativeplugins/` / `index.html` 三个"差点误删"项；3) §12.4 R5 的 **W2/W3/W4 全部收口**（`.trae`/`.codebuddy` 忽略、包管理器统一为 npm）；4) 调试埋点与临时脚本已全部清理
> v12 修订（2026-10-07，**§25 金额输入/计算失效修复**）：真机反馈"提现输入被重置、转账不自动计算"，排查确认**与 P8 去掉全局方法无关**（脚本侧仅剩 Vue 内建 + 白名单 `$back`；147 个组件模板 0 处越界；11 个工具函数 0 处漏 import），真因是 **`e.target.value` 在 Vue3 下取不到值**（uni-app 值在 `event.detail.value`，`event.target` 是组件根元素无 `.value`）→ 新增 `getEventValue()` 并修复提现/转账/充值/购物车共 9 处，`e.target.value` 列入 README 禁止清单
> 编写日期：2026-10-06

---

## 0. 结论速览

1. **升级可行，且不需要更换原生 SDK**：离线壳所用的 `Android-SDK@5.23` 中 `uniapp-v8-release.aar` 已同时内置 `uni-jsframework.js`（Vue2）与 `uni-jsframework-vue3.js`（Vue3）；编译器会按源码 `manifest.json` 的 `vueVersion: "3"` 输出 `"control": "uni-v3"`，原生侧据此加载对应 JS 框架。**壳工程与 `build.py` 无需为 Vue3 改动**（详见 §7.4）。
2. **本次升级不需要引入任何 Vue3 npm 依赖，且项目侧依赖版本对编译产物没有影响**：HBuilderX 编译器对 `vue` / `vuex` / `vue-i18n` 全部做了内置重定向（`BUILT_IN_MODULES`），实测在项目 `node_modules` 里放置"一调用即抛错"的 vue2 / vuex3 / vue-i18n8 桩包，H5 与 App 两端仍编译通过且产物用的是内置 **3.4.21 / 4.1.0 / 9.1.9**（详见附录 A.2）。因此主张：**不新增框架依赖，并把 `vue` / `vuex` / `vue-i18n` 三个失效声明从 `package.json` 移除**，避免"版本可控"的误判。
3. **真正的工作量集中在两处**：
   - **CJS → ESM**：`utils/im/**` 等 **42 个源文件**使用 `require()/module.exports`，Vite 源码层不处理 CJS，必须改写（§5）。
   - **Vue2 专有 API/语法清理**：生命周期 13 处、`$set` 9 处、`v-if+v-for` 15 处、`slot=` 2 处、`/deep/` 6 处、`~@/` 7 处、入口全局 API 与 Vuex/i18n 创建方式（§4）。
4. **模板层几乎"零改造"**：全项目 **0** 个 `filters`、**0** 个 `.sync`、**0** 个 `.native`、**0** 个 `$listeners/$scopedSlots/$attrs/$children`、**0** 个 `Vue.extend/observable/mixin/directive/filter`、`props` 默认值已全部是工厂函数、`v-model` 未用于自研组件。Options API 在 Vue3 下完全可用，**页面/组件可整体保留现状写法**。
5. **顺带可精简约 60 个死文件**（59 个未被任何模板引用的组件 + 4 个未在 `pages.json` 声明的页面），见 §6。
6. **`main.js` 可按 uni-app Vue3 标准写法重写，且全局挂载能从 43 项压到 7 项**：27 项全项目 0 使用可直接删、`$store` 交还框架（`$t` 由 i18n 注入）、10 项改为按需 `import`；仅 7 个"模板里必须直接调用"的纯函数保留白名单（"完全零全局"不可行，原因有编译器实测依据），见 §4.9。

---

## 1. 现状基线（客观数据）

| 项目 | 数量 / 说明 |
|---|---|
| `.vue` 文件 | 216（`pages/` 105、`components/` 101、`uni_modules/` 9、`App.vue` 1） |
| `.js` 文件 | 135（不含 `node_modules`） |
| `.nvue` 文件 | 3（`TrtcCloud/view/TrtcLocalView.nvue`、`TrtcRemoteView.nvue`、`pages/im/call/call-video.nvue`） |
| 页面声明 | `pages.json` 声明 102 个，实际文件 106 个（4 个未声明） |
| 状态管理 | Vuex 3（`store/index.js` 根 + `im.js` 110KB + `call.js`），18 个文件使用 `mapState/mapGetters/mapMutations/mapActions` |
| 国际化 | vue-i18n 8，`lang/{en,zh,tw}.js` 仅 **3 个词条**，18 个文件使用 `$t()`，**无任何地方切换 locale**（`store` 的 `lang` mutation 全库无人调用） |
| 条件编译 | `#ifdef/#ifndef/#endif` 1600+ 处，覆盖 H5 / APP-PLUS / APP-NVUE / MP |
| 原生插件 | `TRTCCloudUniPlugin-TRTCCloudImpl`（云打包，pid 7774）、`keep-alive`（离线自研，module `KeepAlivePlugin`） |
| 构建链路 | `npm run dev/build` → `scripts/uni.sh` → HBuilderX 内置 **webpack 版** `uniapp-cli.js`；`vue.config.js` 负责 manifest 动态改写 + 版本自增 + `DefinePlugin` 注入 |
| 关键第三方 | mescroll-uni 1.3.8、mp-html 2.1.5、uni-data-select 1.0.6、colorful-uni-perm 1.0.0、trtc-sdk-v5、crypto-js、js-base64、image-tools |

**Vue2 专有写法命中统计（决定改造量）**

| 项 | 命中 | 处理 |
|---|---|---|
| `filters` / `{{ x \| f }}` | **0** | 无需处理 |
| `.sync` / `.native` / `slot-scope` / `inline-template` / `functional` | **0** | 无需处理 |
| `$listeners` / `$scopedSlots` / `$attrs` / `$children` | **0** | 无需处理 |
| `beforeDestroy` / `destroyed` | 13 处（自研 10、第三方 4） | 改名 |
| `this.$set` | 9 处 / 8 文件 | 直接赋值 |
| `Vue.set` / `Vue.delete` | 8 处（`store/im.js`） | 直接赋值 / `delete` |
| `v-if` + `v-for` 同元素 | 15 处 / 7 文件 | 拆 `<template v-for>` |
| `slot="right"` 旧插槽语法 | 2 处 | 改 `v-slot:right` |
| `this.$scope` / `this.$mp` | 3 处 | 改 `getCurrentPages()` |
| `this.$parent` 链式查找 | 2 文件 6 处（`uni-popup`、`tabBar`） | 保留（Vue3 仍有 `$parent`），运行期验证 |
| `slot="xxx"` / `mixins` / `emits` / `render(h)` | `mixins` 3、`emits` 2、`render(h)` 1（`main.js`） | 个别处理 |
| `require()` / `module.exports` | **42 文件** | 改 ESM（最大工作量） |

---

## 2. 目标技术栈

| 层 | 目标 | 依据 |
|---|---|---|
| 编译器 | HBuilderX 内置 Vue3 编译器 `plugins/uniapp-cli-vite`（uni-app 3.0.0-alpha + Vite 5.2.8） | 无需 `npm i` 框架依赖，与 IDE 云打包行为一致 |
| 运行时 | Vue 3.4.21（HBuilderX 内置 `@dcloudio/uni-h5-vue` / 原生 `uni-jsframework-vue3.js`） | 实测产物已内置 |
| 状态管理 | **Vuex 4.1.0 —— 版本同样由编译器决定**（框架 `BUILT_IN_MODULES` 内置 `vuex: dist/vuex.esm-bundler.js`）✅已确认 | `mapState/mapGetters/...`、`store.subscribe`、`createStore` 全兼容；本期不换 Pinia（框架亦内置 `pinia`，将来可平滑切换） |
| 国际化 | vue-i18n 9.1.9 —— **版本由编译器决定，`package.json` 无法覆盖**（实测 H5/App 均走内置重定向；App 端进一步强制为 `uni-cli-shared/lib/vue-i18n/dist/vue-i18n.runtime.esm-bundler.js` 定制版）✅已确认保留 | 已确认内置运行时包含 `globalInjection` 与"简易 compileToFunction"，可用 `legacy:false` 组合 API（详见 §11.1） |
| 组件写法 | **保留 Options API**，新增代码可用 `<script setup>` ✅已确认 | 216 个文件全量改 Composition API 属高风险重构，收益低（见 §9） |
| 全局挂载 | **43 项 → 7 项模板白名单**，其余按需 `import`（详见 §4.9）✅已确认 | Vue3 模板只能访问组件实例上的属性，纯函数白名单是为模板服务的必要最小集 |
| 构建配置 | 新增 `vite.config.js`，删除 `vue.config.js` | HBuilderX 编译器会优先读取 `UNI_INPUT_DIR/vite.config.js`（实测 `cli/utils.js: resolveConfigFile()`） |
| 框架依赖 | **不新增任何 Vue3 框架依赖**；并移除 `vue` / `vuex` / `vue-i18n` 三个已失效声明（编译器内置重定向） | 实测：项目放 vue2/vuex3/vue-i18n8 桩包，H5/App 产物依旧使用内置 3.4.21 / 4.1.0 / 9.1.9（§11.1） |
| 样式预处理 | 维持 less（HBuilderX `compile-less` 插件，编译链已做别名） | 无需 `npm i less` |

---

## 3. 迁移总览（9 个阶段）

| 阶段 | 内容 | 出口验收 | 状态 |
|---|---|---|---|
| ✅ P0 | 基线固化：拉分支、跑通当前 Vue2 三端构建、留存产物与哈希 | 基线产物可复现 | 已完成 |
| ✅ **P0.5** | **死代码清理（独立提交，先于 Vue3 改动）**：删除 §6.1 的 4 个未声明页面、§6.2 约 55 个未引用组件、`@dcloudio/uni-ui` 依赖与其安装目录（O3）、`components/uLink.vue`（O9）、`utils/ican-H5Api.js`（O10）、§12.4-R1 的 6 个死文件 | 三端构建通过 + 冒烟通过 | **已完成**（257 文件 / −68,213 行，见 §13） |
| ✅ P1 | 工程与工具链切换：`manifest.json` 加 `vueVersion`、依赖瘦身（去 `vue`/`vuex`/`vue-i18n`，O2）、`vite.config.js`、`scripts/*.sh` 切 Vue3 CLI | H5 `dev` 能起服务 | **已完成**（见 §14） |
| ✅ P2 | 入口与全局：`main.js`（按 §4.9 标准写法重写）、全局组件改 **easycom**（O1）、`App.vue`、`store/index.js`、`store/im.js`、`lang/index.js` | H5 首页可渲染、Vuex/i18n 正常、悬浮球可用 | **已完成**（`main.js` 226→57 行） |
| ✅ P3 | 模块规范 CJS→ESM（42 文件，含 `utils/im/**`） | H5 全页面无 `require is not defined` | **已完成**（45 文件） |
| ✅ P4 | Vue2 API/语法清理（§4 全部表格项）+ 规范修正项（O4 `@vite-ignore`、O5 `wx.showModal`、O6 `~@/`、**O11 `v-html`→`mp-html`、O12 less 变量注入**；O7 复核后不需要改） | H5 控制台 0 错误；通话可用；富文本/样式无回归 | **已完成**（见 §15，全部清零） |
| ✅ P5 | 第三方与 uni_modules 处置 | mescroll 列表与富文本正常 | **已完成**（mp-html 2.1.5→2.5.2） |
| ⏸ P6 | App 端验证：真机 + 离线壳 + wgt | 冒烟清单（§7.3）全绿 | **产物/手册已就绪，真机验收按业务决定暂缓**（见 §16） |
| ✅ P7 | 文档更新（`README.md` 构建/调试章节、本方案落档） | 新人可照文档完成三端构建 | **已完成**（见 §17） |
| ✅ **P8** | **脚本侧全局方法 import 化**（§4.9 Tier 3） | 全局挂载收敛到 7 项模板白名单 | **已完成**（90 文件 / 249 调用点，见 §18） |

---

## 4. Vue3 逐项改造清单

### 4.1 入口与全局（P2）

**`main.js`（1-226 行，重写为 Vue3 形态）**

| 现状 | 位置 | 改为 |
|---|---|---|
| `import Vue from 'vue'` + `new Vue({store,i18n,...App}).$mount()` | `main.js:2,121-126` | `import { createSSRApp } from 'vue'`；`export function createApp(){ const app = createSSRApp(App); app.use(store); app.use(i18n); return { app } }`（标准形态见 §4.9 / 附录 C） |
| `App.mpType = 'app'` | `main.js:119` | 删除（Vue2 专用） |
| `Vue.config.productionTip` | `main.js:70` | 删除（Vue3 无此配置） |
| `Vue.prototype.$x = x`（**共 43 项**） | `main.js:31-110` | **收敛为 7 项模板白名单**：删除 27 项未使用挂载、`$store` 交还框架、10 项改按需 `import`（其中 `$showToast`/`$uploadFile` 与白名单交叉共用）（**43 → 7**，逐项见 §4.9） |
| `Vue.prototype.$store = store` | `main.js:72` | 删除：`app.use(store)` 后 Vuex 4 自动注入 `$store`（已核实 `vuex/dist/vuex.esm-bundler.js` 中 `globalProperties.$store = this`；重复挂载会触发 Vuex 警告） |
| `Vue.prototype._i18n = i18n` | `main.js:109` | 删除：`app.use(i18n)` + `globalInjection:true` 后 `$t`/`$i18n` 由 vue-i18n 提供（`_i18n` 全库无读取） |
| `Vue.prototype.$backgroundAudioData` | `main.js:73-77` | **删除**（全库仅此一处，死代码） |
| `Vue.component(name, comp)` × 7 | `main.js:111-117` | `app.component(name, comp)` |
| H5 悬浮球：`new Vue({store, render:h=>h(CallFloatBall)}).$mount()` + `document.body.appendChild` | `main.js:134-142` | 抽到 `utils/im/call/float-ball.js` 的 `mountFloatBallH5()`，在 `App.vue` `onLaunch` 中 `#ifdef H5` 调用：`const el=document.createElement('div'); document.body.appendChild(el); createApp(CallFloatBall).use(store).mount(el)`（该组件只用 `mapState/mapGetters`，已确认不依赖任何自定义全局，故无需 `installGlobals`） |
| APP 悬浮球（`plus.nativeObj.View`） | `main.js:144-226` | 抽到同一文件的 `mountFloatBallApp()`，在 `App.vue` `onLaunch` 中 `#ifdef APP-PLUS` 调用；逻辑不变（`store.subscribe/getters` 均用 import 的 store） |

> **目标**：`main.js` 收敛为"标准 6 行 + 组件注册"，**不再包含任何平台分支与副作用代码**；悬浮球等副作用统一落到 `App.vue`（uni-app 标准生命周期入口）。取舍与依据见 §4.9。

**`App.vue`（不重写，3 处调整）**

| 现状 | 位置 | 改为 |
|---|---|---|
| `this.$store.commit/dispatch/state` | `App.vue:30,33,52,64,74,101,175` | 改为 `import store from '@/store'` 直引（`store.commit(...)`/`store.state.im`）：既去掉对隐式全局的依赖，也符合 Vue3 标准；`mapState` 等 API 在组件内照旧可用 |
| 新增悬浮球挂载调用 | `onLaunch`（`App.vue:8`） | 追加 `mountFloatBall()`（内部按平台分支），承接原 `main.js` 的 H5/APP 悬浮球副作用 |
| 其余 `plus.*`、`#ifdef`、`onLaunch/onShow/onExit/onBackPress` | 全文 | 保持不变 |

**`store/index.js`**

```12:12:store/index.js
const store = new Vuex.Store({
```
→ `createStore({...})`，删除 `Vue.use(Vuex)`（`store/index.js:10`）与 `import Vue`（`:1`）。

```65:65:store/index.js
	  i18n.locale = data;
```
→ i18n 9 改为 `i18n.global.locale.value = data`。

**`store/im.js`（110KB，仅改 3 类点）**

| 现状 | 位置 | 改为 |
|---|---|---|
| `import Vue from 'vue'` | `store/im.js:23` | 删除 |
| `Vue.set(state.x, k, v)` / `Vue.delete(state.x, k)` | `store/im.js:624,627,630,633,688,699,720,740` | `state.x[k] = v` / `delete state.x[k]`（Vue3 Proxy 响应式，新增/删除键均触发更新） |
| `namespaced: true`、`getters(state,getters)` | 全文 | 不变 |

**`lang/index.js`**

```40:44:lang/index.js
const i18n = new VueI18n({
  locale: currentLang || "zh-cn",
  messages,
  silentTranslationWarn: true
});
```
→
```js
const i18n = createI18n({
  legacy: false,            // 组合式 API 模式（Vue3 标准）
  globalInjection: true,    // 模板/Options API 中仍可用 $t
  locale: currentLang || "zh-cn",
  messages,
  missingWarn: false,       // 替代 silentTranslationWarn
  fallbackWarn: false
})
```
并删除 `Vue.use(VueI18n)`（`:7`）、`Vue.config.productuinTip`（`:8`，且拼写错误）。

> `$t()` 调用点（18 文件）在 `legacy:false + globalInjection:true` 下**无需改动**。
> 已验证 HBuilderX 内置的 vue-i18n 运行时包含 `globalInjection` 实现。

### 4.2 生命周期（13 处，机械改名）

`beforeDestroy → beforeUnmount`、`destroyed → unmounted`：

`pages/im/chat.vue:736`、`pages/kf/kf.vue:128,132`、`components/im/chat-input.vue:452`、`components/im/msg-bubble.vue:658`、`components/im/call-group-banner.vue:125`、`components/im/voice-player.vue:49`、`components/course/video-player.vue:211`、`components/member-dynamic/member-dynamic.vue:81`、`components/uni-countdown/uni-countdown.vue:81`、`components/api-set-tabbar.vue:37`
第三方（`uni_modules/mescroll-uni` 2 处、`mp-html` 2 处）→ 见 §4.7。
> 注：`components/uni-countdown/uni-countdown.vue`、`components/api-set-tabbar.vue` 同时命中了 §6.2 的死代码清单——若确认删除，则这两处改名可省。

另需复核 `slot="right"`、`v-if+v-for`、`/deep/` 等修改是否落在 §6.2 待删文件中（例如 `components/tab-nvue/mediaList.vue`、`pages/order/mescroll.vue`），避免"先改后删"的无效工时。

**回归重点**：这些钩子里承载事件解绑、定时器清理、原生资源释放（尤其 `chat-input.vue`、`msg-bubble.vue`、`voice-player.vue`），改名后需逐项验证"退出页面无残留"。

### 4.3 响应式 API

| 文件 | 位置 | 改为 |
|---|---|---|
| `pages/tool/crop.vue` | `:174` `$set(this.$data,k,v)` | 直接赋值（该写法本身可疑，需顺带复核） |
| `pages/mall/order.vue` | `:541` | `this.comboExpanded[key] = ...` |
| `pages/order/detail.vue` | `:939` | 同上 |
| `pages/order/mescroll.vue` | `:455` | 同上（该页为死页面，见 §6） |
| `pages/course/detail.vue` | `:588,589` | `this.detail.is_favorite = ...` |
| `components/im/msg-bubble.vue` | `:498,500` | 直接赋值 |
| `components/course/chapter-timeline.vue` | `:148,192` | 直接赋值 |

### 4.4 模板语法

**(1) `v-if` 与 `v-for` 同元素（15 处，Vue3 中 `v-if` 优先级更高，会拿不到循环变量）**

| 文件 | 位置 |
|---|---|
| `pages/home/home.vue` | `:203,233,269` |
| `pages/mall/productDetails.vue` | `:81,83,175` |
| `pages/mall/sort/sub.vue` | `:84,112` |
| `pages/mall/sub.vue` | `:19,56` |
| `pages/my/goodsCollect.vue` | `:16,44` |
| `pages/my/myHistory.vue` | `:16,44` |
| `components/tab-nvue/mediaList.vue` | `:10` |

改法：
```html
<!-- 改前 -->
<view v-if="cin % 2 == 0" v-for="(cho, cin) in choiceList" :key="cin">
<!-- 改后 -->
<template v-for="(cho, cin) in choiceList" :key="cin">
  <view v-if="cin % 2 == 0">
</template>
```

**(2) 旧具名插槽 `slot="right"`（2 处）** → `v-slot:right` 或 `<template #right>`
`pages/tool/crop.vue:3`、`pages/message/index.vue:3`

**(3) `$scope` / `$mp`（3 处）** —— Vue3 实例不再挂 `$scope`/`$mp`

| 文件 | 位置 | 改为 |
|---|---|---|
| `pages/im/chat.vue` | `:498` `this.$scope.$getAppWebview()` | 直接走已有兜底分支 `getCurrentPages()[n].$getAppWebview()`（`:501`），删掉 `$scope` 分支 |
| `pages/ai/ai.vue` | `:173` `this.$mp.page` | `getCurrentPages()` 取当前页 |
| `pages/kf/kf53.vue` | `:40` `this.$mp.page` | 该页为死页面（§6），直接删除 |

**(4) `this.$parent`（保留观察）**
`components/uni-popup/popup.js:16,19`（向上查找宿主组件）、`components/uni-tabBar/tabBar.vue:142,155`（`$parent.toTop()`）。Vue3 仍有 `$parent`，但语义为"最近父组件实例"，若 `mixin` 层级变化可能取错，列为**运行期必测项**（弹窗打开/关闭、tabbar 置顶）。

**(5) 跨组件事件（保留）**
`uni.$on/$emit/$off` 共 6 文件（`pages/order/order.vue`、`pages/order/mescroll.vue`、`pages/store/mOrder.vue`、`pages/store/mescroll.vue`、`pages/im/settings.vue`、`components/im/msg-bubble.vue`）——uni 全局事件总线在 Vue3 下语义一致，**无需改动**。

### 4.5 样式与静态资源

| 项 | 位置 | 改法 |
|---|---|---|
| `/deep/` 深度选择器（Vue3 已废弃写法） | `pages/mall/sort/index.vue:716`、`components/course/filter-panel.vue:129`、`components/course/course-card.vue:328`、`pages/my/distributor/studyDetail.vue:1041,1045,1050` | 改 `:deep(...)`；`pages/withdrawal/bind.vue:211`、`modifyBankCard.vue:273` 为注释掉的 `///deep/`，可直接删除注释 |
| `~@/static` / `~@/styles`（webpack 专有） | `pages/reg/dl.vue:7,100,105`、`pages/mall/order.vue:664`、`pages/my/setting.vue:694`、`pages/agent/index.vue:442`、`pages/mall/sort/sub.less:150,153,162,168,172`、`pages/safe/safe.less:1` | 去掉 `~`，统一为 `@/...` |
| `::v-deep` | `pages/im/chat.vue:1866` | 改 `:deep(...)`（与上统一风格） |
| `v-html`（跨端不一致，小程序端不支持） | `pages/my/my.vue:240`、`pages/my/distributor/agreement.vue:22`、`pages/my/distributor/protocol.vue:9` | 改 `<mp-html :content="…" />`（O11，项目既有用法共 7 处）；需回归富文本样式 |
| 42 处页面级 `@import "…/theme.less"` | 各页 `<style lang="less">` 顶部 | 改由 `vite.config.js` 的 `css.preprocessorOptions.less.additionalData` 统一注入（O12，已实测生效），各页 import 删除 |
| 其它静态引用 | 121+ 处 `/static/...` 根绝对路径 | **保持不动**（`h5.router.base` 为空，不影响；新增统一写 `@/static`） |

### 4.6 模块规范 CJS → ESM（**最大工作量项**）

Vite 源码层不处理 CommonJS（没有注入 `@rollup/plugin-commonjs`），`require()` 在浏览器/App 运行时会直接 `ReferenceError`，`module.exports` 文件也无法被 `import` 取到默认导出。**必须全量改写**。

改造文件（42 个，按目录分组）：

| 分组 | 文件 |
|---|---|
| IM 数据层（25） | `utils/im/`: `net.js`、`token.js`、`auth.js`、`user.js`、`friend.js`、`group.js`、`message.js`、`conversation.js`、`preview.js`、`call-record.js`、`db.js`、`download.js`、`cleanup.js`、`upload.js`、`format.js`、`display-name.js`、`ws.js`、`android-keepalive.js`、`uid.js`、`constant.js`、`emoji.js`、`filePicker.js`、`adapters/idb.js`、`adapters/schema.js`、`adapters/sqlite.js` |
| 网络层（2） | `api/index.js`（`module.exports = urls`）、`api/im.js`（`require('../config/.env')` + `module.exports`） |
| 公共库（4） | `common/util.js`、`common/graceChecker.js`、`common/airport.js`、`common/permission.js` |
| 配置（4） | `config/.env.js`、`config/.env.beta.js`、`config/.env.pre.js`、`config/.env.prod.js`、`config/.build-env.js` |
| 工具（3） | `utils/md5.js`（UMD）、`utils/wxqrcode.js`（`module.exports`）、`utils/ican-H5Api.js`（第三方压缩库） |
| 组件（5 个 `.vue`） | `pages/course/orderDetail.vue:147`、`pages/order/detail.vue:360`、`components/update-panel/update-panel.vue:41`、`components/uni-tabBar/tabBar.vue:29`、`uni_modules/mp-html/.../mp-html.vue:43`（第三方，见 §4.7） |

**特殊处理（顺带简化）**：

| 文件 | 现状 | 建议 |
|---|---|---|
| `utils/calculate.js:1` | `import { Z_FIXED } from "zlib";`（**误留的 Node 内置模块 import，全库未使用**） | **删除该行**（否则 Vite 直接构建失败） |
| `utils/md5.js` | 200 行 UMD，`eval("require('crypto')")` + `module.exports`；被 `utils/net.js:3` 使用 | **整个文件删除**，改 `import md5 from 'crypto-js/md5'`（`crypto-js` 已是项目依赖，输出同为 hex 小写，与现有 `md5(x).substring(8,24)` 用法兼容） |
| `utils/wxqrcode.js` | UMD，被 `pages/share/share.vue:64` 使用 | 保留实现，仅将 `module.exports = {...}` 改 `export`（或改 `export default`） |
| `utils/im/token.js:83`、`utils/im/net.js:32`、`utils/im/auth.js:24` | 用运行时 `require()` **刻意规避循环依赖** | 改 ESM 时**不能简单顶层 import**：循环依赖用"函数内 `await import()`"或"依赖注入"（`setAccessTokenProvider` 已是该模式）逐一处理，改完必须回归 IM 初始化链路 |
| `config/.env.js` | 运行时 `require('./.env.beta')` 等 + `typeof __APP_ENV__` 分支（约 30 行环境推断） | **改为构建期注入**：`vite.config.js` 的 `define` 注入选定的环境对象，`config/env.js` 直接 `export default __ENV__`，删掉运行时分支与 `require`，同时避免把 3 套环境配置全打进包（详见 §5.2） |

### 4.7 第三方与 `uni_modules`

| 模块 | 现状问题 | 处置建议 |
|---|---|---|
| `uni_modules/mescroll-uni` 1.3.8 | `beforeDestroy`×2、`$set`、`mixins`、`.native` 配置项、`$on/$off` | 该版本已内置 Vue3 分支（`mescroll-top.vue` 同时 `emit('update:modelValue')` 与 `emit('input')`）；**优先就地小改**（生命周期改名）；必要时升级到 mescroll 官方最新版比对 diff |
| `uni_modules/mp-html` 2.1.5 | `beforeDestroy`、`$set`、`require()` | mp-html 2.x 已适配 Vue3，**建议直接升级到 `uni_modules` 商城最新版**（本项目只用其渲染能力，风险低）；升级后回归课程详情/协议页富文本 |
| `uni_modules/uni-data-select` 1.0.6 | 同时支持 `modelValue` 与 `input` | 无需改动 |
| `uni_modules/colorful-uni-perm` 1.0.0 | 纯 `plus.nativeObj.View`，无 Vue2 API | 无需改动 |
| `components/uni-*`（项目内旧版 uni-ui 拷贝） | `uni-popup/popup.js` 用 `$parent` 链、`uni-transition` 用 `uni.requireNativePlugin('animation')` | **保留并就地验证**（勿整体替换为 npm `@dcloudio/uni-ui`：新版 `uni-popup` 的 API/样式差异大，会牵连 23 个页面）；未使用的直接删除（§6） |
| `trtc-sdk-v5` / `TrtcCloud/**` | 顶层 `uni.requireNativePlugin`；`.nvue` 视图 | 运行时（App）验证；`TrtcCloudImpl.js:14-16` 建议加 `try/catch`，避免 H5 端 import 即报错 |

### 4.8 平台特有（App / nvue / 原生插件）

| 项 | 说明 |
|---|---|
| `plus.*`（250+ 处） | uni-app 平台 API 与 Vue 版本无关，**不动** |
| `getCurrentPages()`（14 处 `.vue` + `store/im.js`） | 语义不变，**不动** |
| `#ifdef/#ifndef`（1600+ 处） | Vite 编译器同样支持，**不动** |
| `uni.requireNativePlugin` | Vue3 下可用，**不动**；建议补 `try/catch` 兜底 |
| `.nvue`（3 个） | Vue3 支持 nvue（编译器内置 `uni-app-vite/dist/plugin/nvue.js`），`manifest.json` 保持 `nvueCompiler: "uni-app"`；`pages/im/call/call-video.nvue:4` 的字符串 `:ref="'rv_'+uid"` + `v-for` 在 Vue3 下仍为数组引用，**真机必测 TRTC 远端画面** |
| `uni.promisify.adaptor.js` | **修正（二轮评审）**：官方 Vue2/Vue3 合一模板把该 import 放在 `#ifndef VUE3` 分支内，**Vue3 下不引入**；且本项目实测 **0 处 `await uni.`、0 处 `uni.x().then(`**（全部走 success/fail 回调），无依赖 → 直接去掉 main.js 的引入（文件可保留在仓库，或一并删除）。同时消除"双重 wrap 可能吞掉返回值"的隐患（见 §11.1-2） |

---

### 4.9 专项：`main.js` 能否按 uni-app 标准写法？全局挂载能收敛到什么程度？

> 结论：**能按标准写，且全局挂载可以从 43 项压到 7 项**；但"完全零全局"做不到（也不必要），原因见 4.9.2 的实测。

#### 4.9.1 uni-app Vue3 的标准 `main.js`

```js
import App from './App.vue'
import { createSSRApp } from 'vue'

export function createApp() {
  const app = createSSRApp(App)
  return { app }
}
```

四条硬性约定（与 Vue2 的差异）：

| # | 约定 | 本项目现状 |
|---|---|---|
| 1 | 必须用 `createSSRApp`（**不是** `createApp`） | 现用 `new Vue({...}).$mount()` |
| 2 | 必须 `export function createApp()` 并返回 `{ app }`（小程序/SSR 依赖该签名），**不要**自行 `$mount()` | 现自行 `app.$mount()`（`main.js:126`） |
| 3 | 删除 `App.mpType='app'`、`Vue.config.*`、`Vue.use(Vuex/VueI18n)` | 4 处需删 |
| 3.1 | **Vue3 分支不引入 `uni.promisify.adaptor`**（官方模板把它放在 `#ifndef VUE3` 内） | 现有 `main.js:3` 引入了，需去掉；本项目 0 处依赖 Promise 化的 uni API |
| 4 | 模块顶层不放平台副作用（`main.js` 在小程序/SSR 场景会被重复求值） | 现有 H5 `document.body.appendChild`、APP `plus.nativeObj.View` 都在**模块顶层** |

当前 `main.js`（226 行）不标准之处：43 项全局挂载、1 个单独 `createApp` 式挂载、两个平台分支副作用、`App.mpType`。

#### 4.9.2 为什么"完全零全局"不可行（实测依据）

1. **模板表达式只能访问组件实例上的属性**。用编译器实测：
   ```js
   compile('<view @click="uni.navigateBack()">a</view>', { prefixIdentifiers: true })
   // 产出： onClick: $event => (_ctx.uni.navigateBack())
   ```
   `uni` 不在 Vue 的全局白名单内，会被编译成 `_ctx.uni`；而框架只在 `globalProperties` 上挂了 `$set / $applyOptions / $callMethod / getOpenerEventChannel`（`uni-h5/dist/uni-h5.es.js:16478-16495`），**没有挂 `uni`**。→ 把 `$back` 改成模板里直接写 `uni.navigateBack()` 这条路**不通**。
2. 因此，凡是在 `{{ }}` / `@click` 中调用的函数，只有三种落点：
   - **(a) `app.config.globalProperties` 白名单** ← 本方案采用（Vue3 官方对 `globalProperties` 的定位正是"全局工具方法"）
   - (b) 每个组件 `methods` 内 `import` 后再声明（全局 0，但要改 14 个文件、30+ 处模板，新增页面极易漏，收益低）
   - (c) 模板内不调用函数、先在 `computed` 里算好（`$back` 这类事件处理无法下沉，改动最大）
3. 脚本侧无此限制：`this.$getRequest(...)` 完全可以改写为 `import { getRequest } from '@/utils/net'` + 直接调用。**这部分"该去的一个不留"。**

> 补充事实：uni-app Vue3 会在 `globalProperties` 注入一个 `$set` 兼容实现，所以现有 `this.$set(...)` 大概率"看起来还能跑"——但这属于框架兼容层，跨端行为不一致，仍按 §4.3 全量改为直接赋值。

#### 4.9.3 43 项逐项处置（基于全量实测用量）

统计口径：遍历 `pages/`、`components/` 下全部 `.vue/.nvue`，分别统计模板段与 `<script>` 段中 `$xxx` 的命中次数。

**A. 直接删除（27 项，全项目 0 命中）**

`$restrictor`、`$restrictorPure`、`$inputRestrictor`、`$fix`、`$decimal`、`$_decimal`、`$newDecimal`、`$numberToChinese`、`$upVideo`、`$upImage`、`$formatNumber`、`$formatNumberunit`、`$getCacheImage`、`$hideMobile`、`$handelNum`、`$getHour`、`$add`、`$sub`、`$mul`、`$div`、`$backgroundAudioData`、`$checkContainer`、`_decimal_2`、`_decimal_3`、`_decimal_4`、`$gotopath`、`_i18n`

> 这些函数本体仍保留在 `utils/restrictor.js`、`utils/calculate.js` 中，将来谁要谁 `import`。
> 注意 `$decimals`（复数）在用、`$decimal`（单数）没用；`$formatNumber` 没用、`$formatNumberMath` 在用——不要按名字近似误删。
> （`$t` / `$i18n` 本来就不是项目挂载的，而是 vue-i18n 通过 `globalInjection` 注入的，见 B 组。）
> **与三轮评审的衔接（§12.4 R2，务必先读）**：本组的 27 项挂载里，`$inputRestrictor`、`$newDecimal`、`$_decimal`、`$handelNum`、`$getHour`、`$numberToChinese`、`$upVideo`、`$upImage`、`$hideMobile`、`$formatNumberunit`、`$getCacheImage`、`_decimal_2/3/4`、`$add/$sub/$mul/$div` 对应的函数在 **P0.5 会被整函数删除**（用户端本就无人调用）；而 `restrictorPure`、`getEndNum`、`formatNumber` 因为在 `utils/restrictor.js` 内部被其他（仍在用的）函数调用，只**去掉 `export`**、保留实现 —— 切勿整段删掉，否则会连带破坏在用的函数。

**B. 交还框架，自己不再挂（1 项挂载 + 1 处清理）**

| 项 | 改法 | 依据 |
|---|---|---|
| `$store` | 删除 `Vue.prototype.$store`，仅 `app.use(store)` | Vuex 4 `install()` 内部执行 `app.config.globalProperties.$store = this`（已核实 `vuex/dist/vuex.esm-bundler.js`）；重复挂载还会触发 Vuex 警告 |
| `_i18n` / `$t` / `$i18n` | 删除 `_i18n` 挂载，仅 `app.use(i18n)` + `legacy:false, globalInjection:true` | vue-i18n 9（HBuilderX 内置 runtime）确认支持 `globalInjection`，注入 `$t`（`$i18n` 亦由 `mergeToRoot` 注入） |

**C. 保留为"模板白名单"（7 项）** —— 全部是纯展示型工具，无副作用、无平台依赖：

| 白名单项 | 模板命中 | 脚本命中 | 来源 |
|---|---|---|---|
| `$back` | 33 次 / 32 文件 | 3 | `utils/utils.js` |
| `$goodsImgMt` | 26 次 / 14 文件 | 0 | `utils/imageMgt.js` |
| `$formatNumberMath` | 5 次 / 2 文件 | 0 | `utils/restrictor.js` |
| `$limitNum` | 2 次 / 1 文件 | 0 | `utils/restrictor.js` |
| `$getLocalTime` | 1 次 / 1 文件 | 0 | `utils/restrictor.js` |
| `$uploadFile` | 1 次 / 1 文件 | 5 | `utils/uploadFile.js` |
| `$showToast` | 1 次 / 1 文件 | 2 | `utils/utils.js` |

> 说明：`$uploadFile`、`$showToast` 在脚本侧也有调用——脚本侧改为 import（不依赖全局），模板侧继续由白名单兜底，两条腿并存、互不冲突。

**D. 改为按需 `import`（8 项仅脚本使用；另有 2 项 `$showToast`、`$uploadFile` 与 C 组交叉）**

| 项 | 调用点 | 改法 |
|---|---|---|
| `$getRequest` | 148 处 / 77 文件 | `import { getRequest } from '@/utils/net'` |
| `$postRequest` | 63 处 / 43 文件 | `import { postRequest } from '@/utils/net'` |
| `$checkPrivacy` | 15 处 / 12 文件 | `import { checkPrivacy } from '@/utils/utils'` |
| `$decimals` | 10 处 / 6 文件 | `import { decimals } from '@/utils/restrictor'` |
| `$getHtml` | 2 处 / 2 文件 | `import { getHtml } from '@/utils/restrictor'` |
| `$checkUpdate` | 2 处 / 1 文件 | `import { checkUpdate } from '@/utils/update'` |
| `$showUpdateModal` | 1 处 / 1 文件 | 同上 |
| `$update` | 1 处 / 1 文件 | 同上 |
| `$showToast` | 2 处 / 2 文件 | `import { showToast } from '@/utils/utils'` |
| `$uploadFile` | 5 处 / 5 文件 | `import { uploadFile } from '@/utils/uploadFile'` |

D 组共 **211+ 个调用点、约 120 个文件**，属"机械但量大"的改造：
- **建议排期**：本期只做 A/B/C（P2 阶段完成，全局 43 → 7），D 组作为 **P8（可选批次）** 独立提交，避免与 CJS→ESM（P3）在同一批 diff 里互相干扰；
- 若本期一并做，需增加约 1.5 人日，并配 `no-undef` 校验防漏 import。
- ✅ **执行结果（2026-10-06）**：D 组已按 P8 完成 —— 实测 **249 个调用点 / 90 个文件**（略高于预估），全局挂载 **15 → 7**；漏 import 由新增的 `scripts/check-helper-imports.js` 静态兜底，详见 §18。

#### 4.9.4 目标 `main.js` 形态（示意，约 35 行，无平台分支、无副作用）

```js
// main.js —— uni-app Vue3 标准形态
import App from './App.vue'
import { createSSRApp } from 'vue'
import store from './store'
import i18n from './lang'

import uLink from '@/components/uLink.vue'
import baseLayout from '@/components/base-layout/base-layout.vue'
import statusBar from '@/components/uni-status-bar/uni-status-bar.vue'
import updatePanel from '@/components/update-panel/update-panel.vue'
import tabbar from '@/components/uni-tabBar/tabBar.vue'
import navBar from '@/components/uni-nav-bar/uni-nav-bar.vue'
import popup from '@/components/u-popup/uni-popup.vue'

import { goodsImgMt } from '@/utils/imageMgt'
import { back, showToast } from '@/utils/utils'
import { uploadFile } from '@/utils/uploadFile'
import { formatNumberMath, limitNum, getLocalTime } from '@/utils/restrictor'

// 仅"模板中必须直接调用"的纯函数（其余一律按需 import）
const TEMPLATE_HELPERS = {
  $goodsImgMt: goodsImgMt,
  $back: back,
  $showToast: showToast,
  $uploadFile: uploadFile,
  $formatNumberMath: formatNumberMath,
  $limitNum: limitNum,
  $getLocalTime: getLocalTime
}

const GLOBAL_COMPONENTS = {
  uLink,
  'base-layout': baseLayout,
  'status-bar': statusBar,
  'update-panel': updatePanel,
  tabbar,
  'nav-bar': navBar,
  popup
}

export function createApp() {
  const app = createSSRApp(App)
  app.use(store)
  app.use(i18n)
  Object.entries(TEMPLATE_HELPERS).forEach(([k, v]) => { app.config.globalProperties[k] = v })
  Object.entries(GLOBAL_COMPONENTS).forEach(([k, v]) => app.component(k, v))
  return { app }
}
```

**悬浮球副作用迁移**：新增 `utils/im/call/float-ball.js`，导出 `mountFloatBall()`（内部 `#ifdef H5` → `createApp(CallFloatBall).use(store).mount(el)`；`#ifdef APP-PLUS` → 原 `plus.nativeObj.View` 逻辑），在 `App.vue` 的 `onLaunch` 中调用一次。
- 依据：`components/im/call-float-ball.vue` 只用了 `mapState/mapGetters`（实测 0 处自定义 `$` 全局），因此**不需要安装白名单**，`use(store)` 即可；
- 时机：`onLaunch` 时 H5 的 `document.body`、APP 的 `plus` 均已就绪（现有 `App.vue:15` 已在 onLaunch 里用 `plus.screen.lockOrientation`）。

#### 4.9.5 该专项的风险与验收

| 风险 | 缓解 |
|---|---|
| A 组"未使用"判定有遗漏（例如仅在某 `.nvue` / `uni_modules` 内使用） | 删除前后各跑一次 §7.2 静态巡检；删除后做三端构建 + 全页面巡检；`$decimals`/`$decimal`、`$formatNumber`/`$formatNumberMath` 等近似名逐个人工复核 |
| D 组批量替换漏 import（约 120 文件） | 开启 `no-undef` 校验；按模块分批提交（先 `net` 类，再 `utils` 类） |
| 悬浮球从模块顶层迁到 `onLaunch` 的时机差异 | 真机验证"最小化 → 恢复 → 来电 → 通知栏点击"四条路径；H5 验证首次进入首页即出现悬浮条 |
| 白名单保留 7 项是否算"过多全局" | 7 项均为模板必须、纯函数、无副作用；若坚持零全局，可走 (b) 方案（14 文件加 `methods`），约 +1 人日，收益有限——**默认不做** |

---

## 5. 构建与打包链路改造

### 5.1 工具链切换（`scripts/*.sh`）

当前：`HX_PLUGINS/uniapp-cli/bin/uniapp-cli.js -p <p> [--build]`（webpack 版）。
目标：`HX_PLUGINS/uniapp-cli-vite/node_modules/@dcloudio/vite-plugin-uni/bin/uni.js <dev|build> -p <p>`。

| 文件 | 现状 | 改为 |
|---|---|---|
| `scripts/uni.sh` | `UNI_BIN="$HX_PLUGINS/uniapp-cli/bin/uniapp-cli.js"`（`:67`）；末尾 `node --no-deprecation "$UNI_BIN" -p "$PLATFORM" [--build]`（`:174-177`）；`cd "$HX_PLUGINS/uniapp-cli"`（`:173`） | `UNI_BIN="$HX_PLUGINS/uniapp-cli-vite/node_modules/@dcloudio/vite-plugin-uni/bin/uni.js"`；build 用 `build -p "$PLATFORM"`，dev 用 `-p "$PLATFORM"`；`cd "$HX_PLUGINS/uniapp-cli-vite"`；环境变量（`UNI_INPUT_DIR/UNI_OUTPUT_DIR/UNI_PLATFORM/UNI_HBUILDERX_PLUGINS/HX_APP_ROOT/APP_ENV/NODE_ENV`）**保持不变** |
| `scripts/pack-app.sh` | local 分支 `node -r scripts/polyfill-util.js uniapp-cli.js -p app-plus --build`（`:170`） | 换为上述 vite CLI（`build -p app-plus`）；**去掉 `-r polyfill-util.js`** |
| `scripts/pack-wgt.sh` | 同上（`:99`） | 同上 |
| `scripts/polyfill-util.js` | 仅用于修补 webpack 版 CLI 的 `util.isRegExp` | **删除文件**（Vue3 链路不需要） |
| `scripts/bump-version.js` | 读写 `config/.env.<env>.js`（CJS） | 若配置改 JSON（§5.2），改为读写 JSON |
| Node 版本 | 脚本用系统 `node`（本机 v26.3.0） | **建议固定为 Node 18/20/22 LTS**（HBuilderX 自带 `plugins/node18`）。Vite 5 + Node 26 存在兼容不确定性；脚本中显式优先使用 HBuilderX 内置 node，或加版本校验提示 |
| 平台参数 | `app` | 无需改：Vue3 CLI 的 `PLATFORMS` 含 `app`，内部等价 `app-plus` |

### 5.2 `vue.config.js` → `vite.config.js`

`vue.config.js` 现有职责必须**全部平移**，否则会出现"环境串味 / manifest 版本号不再自增 / 代理指向错误"：

| 现有职责 | 位置 | Vite 下落 |
|---|---|---|
| 生产 app-plus 构建时自增版本号 | `vue.config.js:38-57` | `vite.config.js` 顶层（Node 侧，构建前执行）保留同样条件：`NODE_ENV==='production' && UNI_PLATFORM==='app-plus'` → 调 `scripts/bump-version.js` |
| 动态改写 `manifest.json`（name/appid/description/schemes/versionName/versionCode/appkey/h5 title/domain/代理 target） | `vue.config.js:60-74` | 平移；建议从"正则逐行替换"改为 `JSON.parse → 改字段 → JSON.stringify`，可读性与健壮性更好（**注意会重排格式**，可接受） |
| `chainWebpack` + `DefinePlugin` 注入 `__APP_ENV__` | `vue.config.js:86-103` | 改为 Vite `define: { __ENV__: JSON.stringify(envConfig) }`（并把三套环境配置直接注入为对象字面量，见下） |
| H5 代理 `/api`、`/imapi`（由 manifest `h5.devServer` 提供，`vue.config.js` 只改 target） | `manifest.json:183-201` | 两种方案：① 继续改写 manifest（Vue3 编译器仍读 `h5.devServer`，已验证 `uni-h5-vite/dist/plugin/config.js` 会解析）；② 改在 `vite.config.js` 用 `server.proxy` 直接配置。**建议 ②**：少一处 JSON 改写、少一处静默失效风险（当前 `/mer`、`/websocket` 两个 target 在 `manifest.json` 中根本不存在） |

**环境配置简化（建议）**：`config/.env.{beta,pre,prod}.js` → `config/.env.{beta,pre,prod}.json`；
新增 `config/env.js`：
```js
// 构建期由 vite.config.js 注入：整对象字面量，浏览器端零推断、零 require
export default __ENV__
```
Node 侧（`vite.config.js`、`pack-*.sh`、`bump-version.js`）用 `require('fs')` 读 JSON。
收益：删除 `config/.env.js` 的 ~30 行运行时环境推断 + 4 处 `require`，且**不再把 3 套环境配置全部打进包**。

### 5.3 打包链路影响评估（结论：无需改壳）

| 链路 | 影响 | 结论 |
|---|---|---|
| 云打包 `pack-app.sh cloud`（HBuilderX CLI `pack`） | HBuilderX 读取 `manifest.json` 的 `vueVersion` 决定编译器 | 加字段即可，链路不变 |
| 离线壳 `pack-app-local.sh` → `Android-SDK/build.py` | 壳工程只消费 `www/` 目录；`app-plus` 产物结构（`app-service.js`/`app-config.js`/`manifest.json`/`pages/`/`static/`）与 Vue2 一致 | **`build.py` 无需改动**；`dcloud_properties.xml` 仍按 `manifest.json` 的 `modules` 生成，Vue3 不改变模块清单 |
| 原生运行时 | `uniapp-v8-release.aar` 内置 `uni-jsframework-vue3.js`；产物 `manifest.json` 增加 `"control":"uni-v3"` | 原生自动切 Vue3 框架，**无需换 SDK/重编 aar** |
| wgt 热更新 | 产物目录与打包方式不变 | 链路不变 |
| **⚠️ 外置 www 缓存坑** | 壳工程运行时读外部存储 `.../apps/<appid>/www/`（首次从 APK 解压），`adb install -r` / `pm clear` 都**不会**刷新 | 升级 Vue3 后**必须卸载重装**（或 `rm` 外部 www 再 push），否则仍跑 Vue2 旧包并出现"manifest 未更新、jsframework 选错"类诡异问题 |

---

## 6. 冗余代码清理清单（"简化"部分）

> 已确认执行（§9 决策 3），安排在 **P0.5 独立提交**：只做删除，不做改写，出问题单独 revert 即可。
> 删除范围以本清单为准，删除前对 6.4「判定复核」逐项过一遍。

### 6.1 未使用页面（**实战修正：只有 1 个可删**）

> ⚠️ **P0.5 执行时的修正**：原判断"4 个未在 `pages.json` 声明的页面都是死代码"**不成立**。执行后由"悬空引用校验"发现其中 3 个是被 live 页面当作**子组件 import** 的：

| 文件 | 实际用途 | 结论 |
|---|---|---|
| `pages/order/appraise.vue` | 未被任何文件 import、未在 `pages.json` 声明 | ✅ **删除** |
| `pages/assess/mescroll.vue` | `pages/assess/list.vue:22` `import MescrollItem from "./mescroll.vue"` | ❌ **保留** |
| `pages/order/mescroll.vue` | `pages/order/order.vue:46` 同上（并向 `order.vue` 发 `uni.$emit("globleEvent")`） | ❌ **保留** |
| `pages/store/mescroll.vue` | `pages/store/mOrder.vue:49` 同上（且使用 `api.storeMemberOrder`） | ❌ **保留** |

**教训**：`pages/` 目录下的 `.vue` 不一定都是"页面"，也可能是**组件**——"未在 `pages.json` 声明"只能证明"不可被路由直达"，不能证明"死代码"。判定必须叠加"是否被任何文件 import"。
**最终判定规则**：未声明 + 未被任何文件 import = 真死。

### 6.2 未被任何模板引用的组件（**实战修正：59 个文件**，已确认删除）

> ⚠️ **P0.5 执行时的修正**：初版"约 55 个"的判定方式（标签名字符串比对）有两处缺陷，已在执行时修正并复核：
> 1. **相对路径 import 未按 importer 目录归一化** → 会漏判"以 `../../components/x/y.vue` 方式引用"的组件（如 `helang-asyncSwitch` 被 `pages/address/{add,update}.vue` 引用，必须保留）；
> 2. **未处理"标签名与文件名大小写/连字符变体"**（如 `<helangAsyncSwitch>`、`<chatInput>`）。
>
> **最终判定方式（四步）**：① 标签严格匹配（文件名/目录名 × 原样/kebab/Pascal/小写）；② 路径引用（按 importer 目录归一化）；③ 沿引用关系做**可达性传播**（fixpoint，天然含级联死代码）；④ 对剩余候选做**去连字符的宽松兜底匹配**，命中即保留（宁可少删）。最终删除 **59 个**，其中 2 个宽松命中的（`im-chat/chatinput.vue`、`uni-popup/uni-popup2.vue`）经人工复核确认全库 0 引用后一并删除。

| 分组 | 文件 |
|---|---|
| 旧版 uni-ui 拷贝（22 个） | `uni-calendar/`（含 `uni-calendar-item.vue`）、`uni-card/`、`uni-collapse/`、`uni-collapse-item/`、`uni-countdown/`、`uni-drawer/`、`uni-fab/`、`uni-grid/`、`uni-indexed-list/`、`uni-list/`、`uni-list-item/`、`uni-load-more/`、`uni-notice-bar/`、`uni-number-box/`、`uni-pagination/`、`uni-rate/`、`uni-segmented-control/`、`uni-steps/`、`uni-swipe-action/`、`uni-swiper-dot/`、`uni-tag/`、`uni-badge/` |
| mpvue 遗留（5 个） | `mpvue-citypicker/`、`mpvue-echarts/`、`mpvue-picker/`、`mpvue-picker2/`、`mpvueGestureLock/` |
| 富文本/图表遗留 | `uParse/`（16 文件）、`u-charts/`、`tki-qrcode/`、`components/marked/`（`pages/tool/scan.vue` 仅余引用需复核） |
| IM 旧实现 | `im-chat/`（`chatinput.vue`、`messageshow.vue`）、`components/im/im-popup.vue` |
| 上传组件旧版 | `upload-pic/upload-image.vue`、`upload-pic/upload-images.vue`、`upload-pic/upload-img.vue`、`upload-pic/upload-pic.vue`（现用 `new-upload-image.vue`） |
| 其它 | `components/cell/cell.vue`、`helang-asyncSwitch/`、`index/product-list.vue`、`me-tabs/`（2 文件，互相引用）、`product.vue`、`showModal/`、`tab-nvue/`、`api-set-tabbar.vue`、`uni-popup/uni-popup2.vue` |

**必须保留（易误判，已在方案中排除）**：`uni-status-bar`（以 `<status-bar>` 注册使用）、`uniapp-canvas-drawer`（以 `<canvasdrawer>` 用于 `pages/share/share.vue:56`、`pages/my/distributor/examResult.vue:107`）、`uni-transition`（被两个 popup 使用）、`uni-icon`、`uni-nav-bar`、`im/call-float-ball.vue`、`uni-popup/update-popup.vue`（被 `update-panel` 引用）。

**三轮评审 + P0.5 执行追加删除项**：`components/uLink.vue`（O9）、`utils/ican-H5Api.js`（O10）、3 个纯 JS 死目录（`components/{u-charts,marked,amap-wx}`）、以及 §12.4-R1 的死文件（`common/{city.data,airport,graceChecker,util}.js`、`controller/shopController.js`、`utils/{count,debounce,calculate,checkContainer}.js`）。

### 6.2.1 判定复核（删除前必做）

| 复核点 | 说明 |
|---|---|
| 组件名 ≠ 标签名 的特例 | 已排除 4 个易误判项：`uni-status-bar`（以 `<status-bar>` 使用）、`uniapp-canvas-drawer`（以 `<canvasdrawer>` 使用）、`uni-transition`（被两个 popup 使用）、`uni-popup/update-popup.vue`（被 `update-panel` 引用） |
| 由 `main.js`/`pages.json` 挂载而非模板引用 | `uLink.vue`、`tabBar.vue`、`call-float-ball.vue` 保留 |
| 疑似"动态引用"的三个库 | `u-charts/`、`tki-qrcode/`、`components/marked/`：已确认模板与 import 均为 0 命中，其中 `pages/tool/scan.vue` 对 `marked` 的引用需人工看一眼上下文再决定 |
| 级联死代码 | `uni-list-item` 只在死代码链内被引用、`uni-badge` 只被 `uni-list-item` 引用、`uni-calendar-item` 只被 `uni-calendar` 引用——整链一起删 |

### 6.3 代码级简化（不改变行为）

| 项 | 位置 | 收益 |
|---|---|---|
| 删除 `import { Z_FIXED } from "zlib"` | `utils/calculate.js:1` | 修掉构建阻塞 + 去无用代码 |
| 删除 `utils/md5.js`（200 行 UMD）改用 `crypto-js/md5` | `utils/md5.js`、`utils/net.js:3` | -200 行，去掉 `eval(require('crypto'))` |
| `main.js` 全文 226 行 → 标准 35 行 | `main.js` | 全局挂载 43 → 7（§4.9）；删 27 项死挂载；`$store` 交还框架；平台副作用迁出 |
| 删除 `$backgroundAudioData`、`_i18n` | `main.js:73-77,109` | 死代码 |
| `config/.env.js` 运行时环境推断（~30 行）→ 构建期注入 | `config/.env.js:23-45` | 去 4 处 `require` + 3 套配置同时入包 |
| `vue.config.js`（104 行，含正则改 manifest）→ `vite.config.js`（JSON 改写 + define） | `vue.config.js` | 去 webpack 依赖与脆弱正则 |
| 删除 `scripts/polyfill-util.js` | `scripts/` | 去 webpack 专属补丁 |
| 删除 `@dcloudio/uni-ui` 依赖与其安装目录（O3） | `package.json:3`、`uni_modules/@dcloudio/uni-ui/` | **-1.2MB / -73 个 `.vue`**（全库 0 引用） |
| 删除失效的框架依赖声明（O2） | `package.json` 的 `vue`/`vuex`/`vue-i18n` | 消除"版本可控"的误判（编译器内置，§11.1-1） |
| 去掉 `main.js` 的 `uni.promisify.adaptor` 引入（§11.1-2） | `main.js:3` | 对齐官方 Vue3 模板；避免双重 wrap |
| 删除 `utils/ican-H5Api.js`（O10） | `utils/ican-H5Api.js`（13.9KB）+ `main.js:20` | 内嵌 clipboard.js v2.0.4，全库 0 使用 |
| 删除 `components/uLink.vue`（O9） | 文件 + `main.js:111` 注册 | 模板 0 使用 |
| 删除 6 个死文件（§12.4-R1） | `common/{city.data,airport,graceChecker,util}.js`、`controller/shopController.js`、`utils/debounce.js` | 合计约 33KB，全库 0 引用 |
| `v-html` → `mp-html`（O11） | 3 处（`my.vue`、`my/distributor/agreement.vue`、`protocol.vue`） | 跨端一致（小程序端 `v-html` 不支持） |
| less 变量全局注入替代 42 处 `@import`（O12） | `vite.config.js` + 各页 `<style>` | 去重复 import，编译更快 |
| 删除无引用的导出（R2） | `utils/restrictor.js`、`utils/calculate.js`、`utils/storageHelper.js`、`utils/courseProgress.js`、`utils/videoCache.js` | 16 个整函数 + 7 个仅去 `export`（§12.4 R2-A/B） |
| 删除无引用的接口常量（R3） | `api/index.js`（158 → 137） | 21 个常量（已复核无具名导入之外的使用方式） |
| 本期不做：合并 `components/u-popup` 与 `components/uni-popup` 两套弹窗 | 23 + 5 处调用 | 需专项回归，作为后续独立任务 |
| 本期不做：移除 i18n | 18 文件约 100 个 `$t()` | 已确认保留（§9 决策 4） |

> 说明：本节只列"改代码即变简单"的项；"删文件"的清理见 6.1 / 6.2。

---

## 7. 验证方案

### 7.1 编译期门禁

1. **H5 dev 冒烟**：`npm run dev` → h5 → 控制台 **0 error / 0 Vue3 警告**（重点看 `v-if/v-for` 优先级警告、多根节点继承警告、`beforeDestroy` 弃用警告、`Vue.set` 弃用警告）。
2. **三端构建**：`npm run build`（h5 / app / mp-weixin）全部 DONE，无 `Failed to resolve`、无 `require is not defined`。
3. **产物校验**（App）：`unpackage/dist/build/app-plus/manifest.json` 必须包含
   `"uni-app": { "control": "uni-v3", "vueVersion": "3" }`。
4. **自动巡检**：用现有 `h5check.js`（puppeteer）跑 `pages/home/home` 等页面，收集 console/pageerror/HTTP≥400。

### 7.2 静态检查（编码完成后复跑，用于确认清零）

- `filters\s*:`、`\.sync`、`\.native`、`\$listeners|\$scopedSlots|\$children`、`beforeDestroy|destroyed\s*\(`、`\$set\(|\$delete\(|Vue\.set|Vue\.delete`、`require\(|module\.exports`、`/deep/|::v-deep`、`url\("~@`、`this\.\$scope|this\.\$mp`、`v-if=.*v-for=.*` 全部 0 命中（`uni_modules` 第三方除外）。
- **全局挂载收敛校验**（§4.9）：
  - `main.js` 中 `Vue.prototype` / `globalProperties` 只应出现 §4.9.3-C 的 7 个白名单项；A 组 27 项、B 组（`$store`/`_i18n`）、D 组 10 项在 `main.js` 中须全部 0 命中；
  - `main.js` 中不应出现 `#ifdef` / `document` / `plus.`（副作用已迁至 `App.vue` + `utils/im/call/float-ball.js`）；
  - 全库（除 `uni_modules`）`this.\$getRequest|this.\$postRequest|this.\$checkPrivacy|this.\$decimals|this.\$getHtml|this.\$checkUpdate|this.\$update|this.\$showUpdateModal` 0 命中。
- **二轮评审新增校验**（§11）：
  - `@vite-ignore` 0 命中（`rtc-h5.js` 已修正，O4）；
  - `\bwx\.[a-zA-Z]+\(` 0 命中（O5）；
  - `~@/` 0 命中（O6）；`v-html` 0 命中（O11）；页面级 `@import "…/theme.less"` 0 命中（O12）；
  - `package.json` 中不再出现 `vue` / `vuex` / `vue-i18n` / `@dcloudio/uni-ui`（O2/O3）；
  - 构建日志无 `Component is not found` / `Failed to resolve component`（easycom 规则生效，O1）。
- **删除类改动（R2/R3/R1，P0.5）的验收方式**：删除前后各跑一次三端构建（缺引用会在构建期直接报 `is not exported` / `Cannot find module`）；`api/index.js` 另需确认 21 个常量名在全库 0 命中（可复用本次评审的检索脚本）。

### 7.3 App 真机冒烟清单（必须逐项）

登录/注册与隐私弹窗 → 首页（banner/礼包/跑马灯/甄选礼包）→ 商城列表与商品详情（含礼包/课程）→ 购物车 → 下单与收银台（支付宝/微信）→ 订单列表/详情（礼包父子行、权益券）→ 地址/收藏/历史 → 课程（视频播放、章节、评论、评分）→ 充值/提现/银行卡 → 扫码、裁剪、相册上传 → 版本更新弹窗（`update-panel`）→ **IM**：登录初始化、会话列表、聊天（文本/图片/文件/语音/表情/引用/转发/撤回）、群管理、好友申请 → **通话**：TRTC 语音/视频、最小化悬浮球、通知栏来电 → nvue 视频页远端画面 → wgt 热更新。
关键回归位点：`beforeDestroy→beforeUnmount` 的资源清理、`$parent` 相关弹窗、`store` 中 8 处 `Vue.set/delete` 对应场景（会话/消息增删）、IM 循环依赖改写后的初始化链路。

**`main.js` 收敛专项冒烟（§4.9）**：

| 检查点 | 期望 |
|---|---|
| 模板白名单 7 项 | 任一使用处正常：`$back()`（返回）、`$goodsImgMt()`（商品图）、`$formatNumberMath`/`$limitNum`/`$getLocalTime`（金额/时间显示）、`$uploadFile`、`$showToast` |
| `$store` / `$t` | 由 `app.use(store)` / `app.use(i18n)` 提供：任意页面 `this.$store.state.*`、模板 `$t('加载中...')` 正常；控制台无 Vuex "already defined" 警告 |
| D 组 import 化结果 | 各页面请求正常发出（`getRequest/postRequest`）、隐私弹窗、版本检查弹窗、toast 正常 |
| 悬浮球迁移 | H5：首次进首页即出现悬浮条，点按恢复通话；App：最小化 → 悬浮球常驻 → 点按恢复；来电/通知栏点击路径不回归 |

**二轮/三轮评审新增冒烟项（§11 / §12）**：

| 检查点 | 期望 |
|---|---|
| easycom 化（O1） | 每个用过 `<nav-bar>`/`<popup>`/`<tabbar>`/`<status-bar>`/`<base-layout>`/`<update-panel>`/`<canvasdrawer>` 的页面渲染正常；构建日志无组件解析失败 |
| H5 通话（O4） | H5 发起/接听语音与视频通话可用（`trtc-sdk-v5` 独立 chunk 被正确加载；原先 `@vite-ignore` 会导致静默失败） |
| 购物车删除（O5） | `pages/mall/shopCar/shopCar.vue` 点"删除"正常弹确认框（App/H5 不再报 `wx is not defined`） |
| 原生插件懒加载（O7） | H5 打开通话页不因 `requireNativePlugin` 报错；App 端 TRTC 功能不受影响 |
| 依赖瘦身后（O2/O3） | 三端构建通过、运行期无 `Cannot find module 'vuex'/'vue-i18n'`（由编译器内置提供） |
| 富文本替换（O11） | `pages/my/my.vue` 承诺说明、分销协议页、分销制度页内容正常显示，样式与替换前一致（必要时用 mp-html 的 `tag-style`） |
| less 全局注入（O12） | 各页样式与替换前一致：抽查首页、商品详情、订单详情、我的、IM 聊天页（H5 + App 各一轮） |
| 死文件清理（R1） | 三端构建通过；`deploy`/`分销店铺`/`地址`等路径无 `Cannot find module` 报错 |

### 7.4 打包验证

- **离线壳**：`pack-app.sh <env> android local 1` 全流程；产物安装 → **先卸载旧包**（外置 www 缓存坑）→ 冒烟。
- **云打包 / wgt**：`pack-app.sh ... cloud`、`pack-wgt.sh` 各跑一次，确认版本号自增与 wgt 覆盖更新正常。

---

## 8. 风险与回滚

| # | 风险 | 等级 | 缓解 |
|---|---|---|---|
| 1 | `utils/im/**` CJS→ESM 改写触碰刚交付的 IM 代码，循环依赖处理不当导致 IM 初始化失败 | **高** | 单文件粒度提交；先改无相互依赖的叶子模块；`token/net/auth` 三处循环依赖单独 review + 真机验证 |
| 2 | `vue-i18n` 9 `legacy:false` 在 App 端（编译器强别名到内置 runtime）行为差异 | 中 | 已确认内置 runtime 含 `globalInjection`；若异常，回退 `legacy:true`（改动仅 1 行） |
| 3 | `v-if`+`v-for` 拆分后布局/key 行为变化 | 中 | 15 处逐页视觉回归 |
| 4 | 旧版 uni-ui 拷贝（`uni-popup`/`uni-transition` 等）在 Vue3 下的 `$parent` 行为差异 | 中 | 弹窗相关 23 个页面回归；异常则改用 props/事件重构该 mixin |
| 5 | `.nvue` + TRTC 在 Vue3 下表现 | 中 | 真机专项测试；必要时该页保留 Vue2 写法（nvue 支持度最高） |
| 6 | Vite 5 与系统 Node 26 兼容性 | 中 | 固定 Node LTS；脚本优先用 HBuilderX 内置 node18 |
| 7 | 外置 www 缓存导致"升级后仍是旧逻辑"的误判 | 中 | 验收流程强制"先卸载再安装" |
| 8 | 构建期 manifest 改写/版本自增迁移遗漏 → 发版版本号不涨 | 中 | 打包前置断言：读产物 `manifest.json` 校验 versionName/versionCode/appid |
| 9 | 依赖残留 Vue2（`node_modules/vue@2.7.16`）被解析 | 中 | `package.json` 移除 + `rm -rf node_modules` 重装；构建后 grep 产物确认无 Vue2 特征 |
| 10 | H5 与 App 行为差异（`document`、`$scope`） | 低 | 已按条件编译隔离 |
| 11 | easycom 规则写错 → 组件"未找到"（7 个注册项改 easycom） | 中 | 先在 H5 跑全页面巡检；规则与模板标签名逐一对齐（§11.2 O1）；保留旧 `app.component` 写法作为回退方案（一条 commit 可 revert） |
| 12 | Vue3 下 `@vite-ignore` 导致 H5 通话静默失效 | 中 | 已在 O4 修正；H5 通话列入必测项（§7.3）。此类"静默失败"建议都以"功能冒烟"而非"构建成功"作为验收标准 |
| 13 | 依赖瘦身（去 `vue`/`vuex`/`vue-i18n`）后，某个第三方库直接 `import 'vuex'` 而编译器未覆盖 | 低 | 编译器 `BUILT_IN_MODULES` 已覆盖二者（§11.1-1）；构建后 grep 产物确认无裸模块名残留 |
| 14 | `uni.promisify.adaptor` 移除后，若有隐藏的 `await uni.xxx()` 依赖（含第三方库内部） | 低 | 已实测项目源码 0 处依赖；第三方（uni_modules）内部若有 Promise 化依赖，需在 P5 回归时留意 |
| 15 | `v-html` → `mp-html` 后富文本样式差异（内部 DOM 结构不同） | 中 | 3 页逐个视觉回归；原 `v-html` 内容本就不受 scoped 样式约束，替换后如依赖标签级样式，改用 mp-html `tag-style`（项目已有用例） |
| 16 | less 全局注入后样式覆盖/优先级变化（原页面级 `@import` 改为全局前置注入） | 中 | 注入内容仅含变量与 mixin 时风险极低；若把含选择器的文件（如 `common.less`）也注入则会产生重复样式 → **只注入 `theme.less` 这类变量文件**，并在 H5/App 各抽查 3～5 页 |
| 17 | 死文件清理误删（R1 中个别文件可能被"相对路径 + 动态"引用） | 低 | 删除前后各跑一次三端构建（构建期即可暴露 `Cannot find module`） |

**回滚策略**：全部工作在新分支 `feat/vue3` 上进行，`master` 保持 Vue2 可发版；每个阶段一个 commit（P0.5 死代码 / P1 工具链 / P2 入口 / P3 CJS / P4 语法 / P5 三方 / P6 验证 / P7 文档 / P8 可选），任一阶段验收不过即 `git revert` 该阶段或回退到上一个 tag。

---

## 9. 决策记录（已确认，2026-10-06 拍板）

> 以下 6 项按建议执行，结论已同步到 §2 / §3 / §4.9 / §6 / §10。

| # | 决策项 | 结论 | 落地位置 |
|---|---|---|---|
| 1 | 状态管理 | **沿用 Vuex，升级到 Vuex 4**（HBuilderX 内置 4.1.0）。本期不迁 Pinia；如后续要做，作为独立任务评估 | §2、§4.1（`createStore`）、§4.7 |
| 2 | 组件写法 | **保留 Options API**；存量 216 个 `.vue` 不做 `<script setup>` 重写，仅新增代码允许使用组合式 API | §2、§3 |
| 3 | 死代码清理 | **本期一并删除**：4 个未声明页面（§6.1）+ 约 55 个未被任何模板引用的组件（§6.2）；安排在 **P0.5 独立提交**，先于 Vue3 改动，便于单独回滚 | §3 P0.5、§6 |
| 4 | i18n | **保留 vue-i18n 并升到 v9 组合式模式**（`legacy:false` + `globalInjection:true`）；不移除 `$t` 调用点 | §2、§4.1、§7.3 |
| 5 | 构建入口 | **继续使用 HBuilderX 内置 Vue3 CLI**（`plugins/uniapp-cli-vite`），不改造为 npm CLI 项目 | §2、§5.1 |
| 6 | Node 版本 | **固定使用 HBuilderX 内置 node18**（缺失时再退回 Node 20/22 LTS）；不再直接依赖系统 Node 26 | §5.1、§8 风险 6 |
| 7 | `main.js` 写法与全局挂载（新增讨论项） | **按 uni-app Vue3 标准重写 `main.js`**；全局挂载从 **43 项收敛到 7 项模板白名单**（其余：删 27 项、`$store` 交还框架、import 化 10 项含 2 项交叉）；平台副作用迁出 `main.js` | **§4.9 专项** |
| 8 | D 组（脚本侧 import 化）排期 | **放 P8 可选批次**（约 1.5 人日，独立提交，不与 P3 的 diff 混在一起）；本期 P2 只完成 A/B/C 三组（43 → 7） | §4.9.3、§3、§10 |
| 9 | 是否追求"零全局" | **不追求**：保留 §4.9.3-C 的 7 项纯函数白名单（模板调用的硬需求）。若后续要彻底归零，可另立任务按 14 文件 `methods` 方案处理 | §4.9.3-C、§4.9.5 |
| 10 | 二轮评审新增优化项 | **本期执行 O1～O8**（easycom 化、依赖瘦身、uni-ui 目录清理、`@vite-ignore` 修正、`wx`→`uni`、`~@/` 统一、原生插件懒加载）；O9～O12 待确认；O13～O16 明确不做 | **§11** |
| 11 | O9：删除 `components/uLink.vue` 及其全局注册 | **确认删除**（模板 0 使用，仅 main.js 注册） | §12.2、§6.2 |
| 12 | O10：`utils/ican-H5Api.js` | **确认删除**（13.9KB；仅暴露 `window.ClipboardJS` / `window.__clipboard__`，全库 0 使用；同时删 `main.js:20` 的副作用 import） | §12.2、§6.3 |
| 13 | O11：`v-html` 处理 | **改为 `mp-html`**（3 处；`<mp-html :content="…" />` 已是项目既有用法，共 7 处） | §12.2、§4.5 |
| 14 | O12：less 变量自动注入 | **已实测通过 → 本期做**：`css.preprocessorOptions.less.additionalData` 在 uni 定制 less 插件下生效，可删 42 处页面级 `@import` | §12.2/§12.3、附录 A.3 |
| 15 | R2/R3：无引用的导出函数与接口常量 | **全部删除**（R2：23 个无引用导出 = 16 个整函数删除 + 7 个仅去 `export`；R3：21 个接口常量删除）——删除前已逐个复核"是否被同文件内部使用"与"是否动态引用"，并标注了 2 处级联关系与删除顺序，见 §12.4 | §12.4、§6.3 |
| 16 | W1：`certs/key.keystore` + `certs/pass.json` 入库 | **明确保留，不做任何修改**（保持现有打包流程与协作方式）；仅在方案中登记为已知风险 | §12.5 |

---

## 10. 工作量估算（人日，含自测）

| 阶段 | 内容 | 估时 |
|---|---|---|
| P0 | 基线固化 | 0.5 |
| P0.5 | 死代码清理（4 页面 + 约 55 组件 + `@dcloudio/uni-ui` 目录 + 三轮新增死文件 + R2 无引用导出 + R3 无引用接口常量，独立提交） | 2 |
| P1 | 工具链切换（manifest/依赖瘦身/vite.config.js/scripts） | 1.5 |
| P2 | 入口与全局（`main.js` 标准重写 + 43→7 收敛 + easycom 化 + 悬浮球迁移 + App.vue/store/lang） | 2.5 |
| P3 | CJS→ESM（42 文件，含 IM 循环依赖） | 3.5 |
| P4 | Vue2 API/语法清理（生命周期/`$set`/模板/样式）+ 规范修正项 O4～O7 + O11/O12 | 3 |
| P5 | 第三方与 uni_modules 处置（含 mp-html 升级） | 1.5 |
| P6 | 三端验证 + 真机冒烟 + 离线壳/wgt | 3 |
| P7 | 文档（README 构建与规范章节 + 本方案落档） | 0.5 |
| P8（可选） | 脚本侧全局方法 import 化（D 组，211+ 调用点 / 约 120 文件） | 1.5 |
| 缓冲 | 联调与回归修复 | 1.5 |
| **合计** | | **约 20.5 人日（含 P8 可选批次）；不含 P8 约 19 人日**（决策 15/16 落定后更新，详见 §12.6） |

---

## 11. 二轮评审：可行性复核 + 按 uni-app 标准的优化项

### 11.1 复核新增的实测结论（含对前文的两处修正）

| # | 结论 | 证据 | 对方案的影响 |
|---|---|---|---|
| 1 | **`vue` / `vuex` / `vue-i18n` 一律由编译器内置提供，项目 `node_modules` 里的版本不生效** | ① `vite-plugin-uni/dist/configResolved/plugins/resolveId.js:18-35` 定义 `BUILT_IN_MODULES = { vuex, 'vue-i18n', 'vue-router', '@dcloudio/uni-app', '@dcloudio/uni-shared', pinia, … }`；② `vite-plugin-uni/dist/config/optimizeDeps.js:8-9` 把 `vuex`/`vue-i18n` 列入预打包；③ `uni-h5-vite/dist/plugins/resolveId.js:27` 把 `id === 'vue'` 重定向到 `@dcloudio/uni-h5-vue`；④ `uni-app-vite/dist/plugin/index.js:25` 把 `vue-i18n` 强制指向定制运行时。**实测**：在项目 `node_modules` 放"一调用即抛错"的 vue2/vuex3/vue-i18n8 桩包，H5 与 app-plus **两端均 `DONE`**，产物中桩包标记 **0 命中**，产物内出现 `Vuex 4.1.0` | **修正 1**：不是"必须移除 vue2 以免被解析"，而是"**装什么都不生效**" → §2 改为"不新增框架依赖 + 建议移除 3 个失效声明"；**修正 2**：原"vue-i18n 建议装 ^9.14 以获得 `globalInjection`"作废 —— **版本不可选，按内置 9.1.9 的能力写代码**（已确认该定制版含 `globalInjection` 与"简易 compileToFunction"） |
| 2 | **Vue3 下不需要 `uni.promisify.adaptor`** | HBuilderX 官方模板 `plugins/templates/project/uniapp_vue/default.zip` 的 `main.js` 用 `#ifndef VUE3 … import './uni.promisify.adaptor' … #endif` 包住，Vue3 分支只有 `createSSRApp`；本项目实测 **0 处 `await uni.`**、0 处 `uni.xxx().then(`（全部 success/fail 回调） | 从 `main.js` 去掉该 import（§4.8 / §4.9.1 / 附录 C 已同步）；同时避免双重 wrap 把结果解成 `undefined` 的隐患（adaptor 的 `res.then(r => r[0] ? reject : resolve(r[1]))` 在框架已 Promise 化时会走 `resolve(undefined)`） |
| 3 | **模板 `v-for` 全部带 `:key`**（279/279，缺 key 0 处） | 全量扫描 `pages/` + `components/` 模板 | 确认模板层接近零改造，无 Vue3 "缺少 key" 告警 |
| 4 | **nvue 不引用任何全局注册组件** | `pages/im/call/call-video.nvue`、`TrtcCloud/view/*.nvue` 中无 `<nav-bar>/<popup>/<tabbar>/<status-bar>/<base-layout>` | easycom 化对 nvue 安全（O1 可行） |
| 5 | **全库无动态组件写法**（`:is=` 0 处） | 同上扫描 | easycom 替代全局注册无"动态名"盲区 |
| 6 | **发现 1 个现存真 bug（与 Vue 版本无关）** | `pages/mall/shopCar/shopCar.vue:361` 直接调 `wx.showModal`，且无 `#ifdef MP-WEIXIN` 包裹 → App/H5 下 `wx` 未定义，点"删除商品"必报错 | 顺手修（O5） |
| 7 | **发现 1 个 Vue3 下会静默失效的写法** | `utils/im/call/rtc/rtc-h5.js:40` `await import(/* @vite-ignore */ 'trtc-sdk-v5')`：webpack 忽略该注释、正常打包；**Vite 因 `@vite-ignore` 跳过分析 → 裸模块名残留在产物 → 浏览器无法解析 → H5 通话失败**（被 try/catch 兜住，表现为静默不可用） | 去掉注释（字面量 specifier 不需要它），Vite 会产出独立 chunk（O4） |
| 8 | 官方 manifest 模板确认 `vueVersion` 为**根级字段** | `templates/project/uniapp_vue/default-x.zip/manifest.json` 中 `"vueVersion": "3"`；产物转成 `plus.uni-app.vueVersion` + `control: uni-v3` | §5.3 结论不变，无需调整 |

### 11.2 优化项清单

**A. 本期做（并入既有阶段）**

| # | 优化项 | 现状 | 做法 | 收益 | 风险 | 阶段 |
|---|---|---|---|---|---|---|
| O1 | 全局组件注册 → **easycom** | `main.js` 7 个 `app.component` | `pages.json` 增 `easycom.custom`，**保持模板标签名不变**：`^nav-bar$`/`^popup$`/`^tabbar$`/`^status-bar$`/`^base-layout$`/`^update-panel$`（各自指向现有路径）；同时把 `canvasdrawer` 的两处页面级 `usingComponents` 收敛为一条规则 | 官方推荐写法；小程序端正确；主包按需包含；新增组件零注册 | 低：规则写错会"组件未找到"，需三端回归 | P2 |
| O2 | 移除失效的框架依赖声明 | `package.json` 的 `vue`/`vuex`/`vue-i18n` | 删除（编译期由内置提供，§11.1-1） | 消除"版本可控"的误判 | 低 | P1 |
| O3 | 删除 `@dcloudio/uni-ui` 依赖与其安装目录 | `package.json:3` + `uni_modules/@dcloudio/uni-ui/`（**1.2MB / 73 个 `.vue`**，全库 0 引用） | 一并删除 | -1.2MB 仓库体积 | 低 | P0.5 |
| O4 | 去掉 `@vite-ignore` | `utils/im/call/rtc/rtc-h5.js:40` | `await import('trtc-sdk-v5')`（字面量无需 ignore） | 修复 Vue3 下 H5 通话失效 | 低，需 H5 实测通话 | P4 |
| O5 | `wx.showModal` → `uni.showModal` | `pages/mall/shopCar/shopCar.vue:361` | 改 `uni` API | 修现存 bug | 极低 | P4 |
| O6 | `~@/` 统一为 `@/` | 7 处 CSS `url("~@/…")` + `pages/safe/safe.less:1` 的 `@import '~@/…'` | 批量替换（§4.5 已列） | Vite 下可解析 | 低 | P4 |
| O7 | `TrtcCloud` 顶层 `requireNativePlugin` 懒加载 | `TrtcCloud/lib/TrtcCloudImpl.js:14-16` | 改懒加载工厂 + `try/catch` | 防 H5/无插件环境 import 即报错 | 低 | P4 |
| O8 | 确认 `trtc-sdk-v5` 留在 `dependencies` | `package.json` | 不移动（动态 import 于生产期需要） | 保证 H5 通话可用 | — | P1 |

**B. 原待确认项 —— 已确认执行（2026-10-06）**

| # | 优化项 | 说明 | 结论 |
|---|---|---|---|
| O9 | 删除 `components/uLink.vue` + 其全局注册 | 注册但模板 0 使用 | ✅ **删**（详见 §12.2） |
| O10 | `utils/ican-H5Api.js`（`main.js:20` 顶层副作用引入） | 13.9KB；仅暴露 `window.ClipboardJS` / `window.__clipboard__`，**全库 0 使用** | ✅ **删文件 + 删 import**（详见 §12.2） |
| O11 | `v-html` → `mp-html` | 3 处（`pages/my/my.vue:240`、`pages/my/distributor/agreement.vue:22`、`protocol.vue:9`）；`v-html` 在小程序端不支持 | ✅ **改 `<mp-html :content="…" />`**（项目既有用法，详见 §12.2） |
| O12 | less 变量自动注入 | 可删 42 处页面级 `@import "…/theme.less"` | ✅ **实测通过，本期做**（详见 §12.3 / 附录 A.3） |

**C. 明确不做（评估后否决）**

| # | 项 | 否决理由 |
|---|---|---|
| O13 | `uni.getSystemInfoSync` → `getWindowInfo/getDeviceInfo` | 100+ 处（大量 `statusBarHeight`），非 uni-app x 下该 API 未被废弃，收益低、回归面大 |
| O14 | 页面分包 `subPackages` | 102 页全在主包确实偏重（启动/主包体积），但分包会把 `/pages/x/y` 变成 `/x/y`，牵连全库跳转 URL 与后台配置，风险远超收益 |
| O15 | 迁移到 npm 新版 `@dcloudio/uni-ui` 组件 | 与项目内旧版拷贝的 API/样式差异大（仅 `uni-popup` 就牵连 23 个页面）；本期只删死组件、就地验证在用组件 |
| O16 | 本期改 Pinia | 框架虽内置 `pinia`（`BUILT_IN_MODULES`），但仍需重写 store 与 18 个 `mapXXX` 调用点，列为后续独立任务 |

### 11.3 引用方式规范（写入 README，作为后续开发约定）

1. **框架内置模块不要自己装**：`vue` / `vuex` / `vue-i18n` / `vue-router` / `pinia` / `@dcloudio/uni-app` / `@dcloudio/uni-shared` 由 HBuilderX 编译器提供（§11.1-1），装进 `package.json` 也不生效；业务库（`crypto-js`、`js-base64`、`image-tools`、`trtc-sdk-v5`）正常声明。
2. **组件引用三级策略**：
   - 项目自有组件 → 放 `components/<name>/<name>.vue` 走 easycom 自动引入（模板只写标签，不写 import）；名称与目录不一致的用 `easycom.custom` 声明；
   - `uni_modules` 第三方 → 走 uni_modules 自动 easycom，升级用 HBuilderX「更新插件」，不手改其源码；
   - 一次性的局部组件 → 页面内 `import` + `components` 注册（现状 40+ 文件如此，保持不变）。
3. **动态 import**：字面量 specifier **不要**加 `@vite-ignore`（只有变量拼接路径才需要）；生产期需要的包必须放 `dependencies`。
4. **样式与资源**：新增统一用 `@/static/...`（不用 `~@/`）；深度选择器统一 `:deep()`。
5. **增量代码规范**：新页面/新组件优先 `<script setup>`，生命周期从 `@dcloudio/uni-app` 引入（`onLoad/onShow/onUnload/onReady`）；**不再新增 `Vue.prototype` / `globalProperties` 全局方法**，工具函数一律 `import`（白名单只出不进）。
6. **API**：只用 `uni.*`，禁用 `wx.*`（本项目 vue 页面三端共用，`wx` 仅小程序存在）。
7. **平台判断**：优先编译期 `#ifdef`，而非运行期 `plus.os.name`。

### 11.4 对阶段与工时的影响

| 阶段 | 增量 | 说明 |
|---|---|---|
| P0.5 | +0.5 人日 | 增加 O3（`@dcloudio/uni-ui` 1.2MB / 73 文件清理）与复核 |
| P1 | 不变 | O2 / O8 属顺带 |
| P2 | +0.5 人日 | O1 easycom 化 + 三端回归 |
| P4 | +0.5 人日 | O4 / O5 / O6 / O7 |
| **合计** | | 见 §12.6（决策全部落定后为 **20.5 人日**，不含 P8 约 19） |

---

## 12. 三轮评审：官方/行业标准符合性复核 + 剩余冗余与优化项

### 12.0 结论

1. **方案整体符合 uni-app 官方规范与行业通用写法**（逐条对照见 12.5），无需推翻任何设计；三轮新增的都是"删冗余 + 补规范"。
2. **两处关键改造已用实测排除风险**：`easycom.custom` 替代全局注册（含"文件名与目录名不一致"的场景）、`less.additionalData` 全局变量注入 —— 均已在小工程验证通过（12.3 / 附录 A.3）。
3. 三轮又挖出**约 50KB 死文件**、**1 个 13.9KB 无用第三方库**、**17 个无引用导出**、**21 个无引用接口常量**，以及 4 项工程卫生问题。
4. 上述冗余**已全部确认删除**（§9 决策 15 / §12.4 R2、R3）：共 **23 个无引用导出**（16 个整函数删除 + 7 个因被同文件内部调用而仅去 `export`）+ **21 个接口常量删除**；删除前已复核"同文件内部使用"与"动态引用"两类误删风险。W1（证书入库）经决策**保留不修改**（§9 决策 16），仅登记为已知风险。

### 12.1 官方标准符合性对照（逐条）

| 维度 | 官方/社区标准 | 本方案 | 判定 |
|---|---|---|---|
| 入口文件 | `createSSRApp` + `export function createApp()`，不放模块顶层副作用 | §4.9 / 附录 C | ✅ 与官方模板 `templates/project/uniapp_vue/default.zip` 的 Vue3 分支一致 |
| 全局属性 | `app.config.globalProperties`（Vue3 官方替代 `Vue.prototype`），只放跨组件的工具方法 | 43 → 7 项白名单 | ✅ 官方文档定位；数量最小化 |
| 组件引用 | 优先 easycom 自动引入；其次显式 import | §11.3 三级策略 + easycom.custom | ✅ 官方推荐（且利于小程序端与主包体积） |
| 状态管理 | Vuex 4 `createStore` / Pinia | Vuex 4（框架内置 4.1.0） | ✅ 官方支持 |
| 国际化 | vue-i18n 9 `createI18n` + `legacy:false` + `globalInjection` | §4.1 lang/index.js | ✅ 官方 Vue3 组合式 API 模式 |
| 构建配置 | 项目根 `vite.config.js`（HBuilderX 会优先读取），`defineConfig` + `uni()` | §5.2 | ✅ 与 HBuilderX 内置模板 `vite.config.js` 同构 |
| 环境变量注入 | Vite `define`（替代 webpack `DefinePlugin`） | §5.2 `__ENV__` | ✅ 更标准，且可只注入选中环境 |
| 模块规范 | 源码统一 ESM（Vite 不支持源码 CJS） | §4.6 CJS→ESM 42 文件 | ✅ 必须项 |
| 条件编译 | `#ifdef/#ifndef` | 保持 | ✅ 官方 |
| 静态资源 | 项目内用 `@/static/...` | §4.5 统一 | ✅ Vite 下 `~@` 不可用 |
| 依赖管理 | 框架内置模块不重复安装（避免双实例） | §11.1-1 / §11.3 | ✅ 社区通用做法 |
| 目录结构 | `pages` / `components` / `uni_modules` / `static` / `store` / `utils` | 现存结构一致 | ⚠️ 仅 `TrtcCloud/`（大写、非约定目录）例外，见 R8 |
| 页面分包 | 官方推荐大项目分包 | 本期不做 | ⚠️ 记技术债（O14 已说明 URL 风险） |
| 生命周期/API | 增量用 `<script setup>` + `@dcloudio/uni-app`；API 只用 `uni.*` | §11.3 约定 | ✅ |
| 富文本渲染 | 跨端用 `<rich-text>` / `mp-html`，`v-html` 仅 H5 | O11 改为 mp-html | ✅ 修复跨端不一致 |

### 12.2 原待确认项的落地结论（O9–O12）

| # | 结论 | 依据 | 落地动作 |
|---|---|---|---|
| O9 | 删除 `components/uLink.vue` | 该组件仅在 `main.js:111` 注册；全库模板 0 处 `<uLink>` / `<u-link>` | 删文件 + 删 `main.js` 注册与 import |
| O10 | 删除 `utils/ican-H5Api.js` | 13.9KB（内嵌 clipboard.js v2.0.4 + 一个无人调用的 `fileDownLoad`）；仅暴露 `window.ClipboardJS` / `window.__clipboard__`；**全库无任何 `ClipboardJS` 引用**（`chat-input.vue` 里的 clipboard 是 `uni.getClipboardData` 逻辑，无关） | 删文件 + 删 `main.js:20` 的 `import "./utils/ican-H5Api"` |
| O11 | `v-html` → `mp-html` | 项目已有 7 处 `<mp-html :content="…" />` 用法（如 `pages/aboutUs/protocol.vue:10`），easycom 直接可用 | 3 处替换：`my.vue:240`、`my/distributor/agreement.vue:22`、`protocol.vue:9`；**需回归 3 页富文本样式**（mp-html 内部 DOM 与 `v-html` 不同，原 `v-html` 内容不受 scoped 样式约束，替换后若依赖标签级样式，需改用 mp-html 的 `tag-style`，项目已有该用法可参考） |
| O12 | less 全局变量注入 | 实测：`vite.config.js` 的 `css.preprocessorOptions.less.additionalData` 在 uni 定制 less 插件下生效（附录 A.3） | `vite.config.js` 加 `additionalData: '@import "@/styles/theme.less";'`（按实际变量文件），删除各页 42 处 `@import "…/theme.less"`；**注意样式覆盖率回归**（H5/App 各抽查 3～5 页） |

### 12.3 三轮新增实测（O1 / O12 落地验签）

| 验证 | 做法 | 结果 |
|---|---|---|
| easycom.custom 替代全局注册 | 小工程 `pages.json` 配 `easycom.custom`：`^nav-bar$` → `components/uni-nav-bar/uni-nav-bar.vue`（目录名=文件名）、`^site-header$` → `components/site-header/index.vue`（**目录名≠文件名**）；页面里 `<nav-bar><text>slot-content</text></nav-bar>` + `<site-header />` | 构建 `DONE`；产物中包含 `NB-MARKER`、`SITE-HEADER-MARKER`、`slot-content` → **两条规则都解析成功、插槽正常** |
| less `additionalData` 注入 | `vite.config.js` 配 `additionalData: '@import "@/styles/vars.less";'`（变量 `@brand: #f00`），页面 `<style lang="less" scoped>.x{color:@brand}</style>` 内**不写 import** | 构建 `DONE`；产物 CSS 为 `.x[data-v-…]{color:red}` → **注入生效，且 `@/` 别名在 additionalData 中可解析** |

> 两条都直接决定了 O1 / O12 的可行性，故列为 P2 / P4 的准入前提（已满足）。

### 12.4 三轮新增冗余清单（建议 P0.5 一并清理）

**R1 死文件（0 引用，共约 33KB）**

| 文件 | 体积 | 判定依据 |
|---|---|---|
| `common/city.data.js` | 18KB | 全库 0 引用（城市数据实际由 `components/mpvue-citypicker/city-data/*` 自带，而该组件本就是死代码，见 §6.2） |
| `common/airport.js` | 7KB | 0 引用（uni-app 模板遗留的机场数据） |
| `common/graceChecker.js` | 3KB | 0 引用（模板遗留的校验器） |
| `common/util.js` | 2KB | 0 引用（模板遗留；`formatTime` 的其他 10 处命中均为各文件自定义实现） |
| `controller/shopController.js` | 2KB | 0 引用（`commonController.js` 仍被 `mallController.js` / `addressController.js` 引用，**保留**） |
| `utils/debounce.js` | 1KB | 0 引用（唯一命中是 `chat-input.vue:741` 的日志字符串"debounced"） |
| `utils/count.js` | 1KB | **P0.5 执行时新发现**：全库 0 引用（初版评审漏掉） |
| `utils/calculate.js` | 1KB | 裁剪 `main.js` 后无任何 import（唯一消费者是被删除的 `$add/$sub/$mul/$div` 挂载） |
| `utils/checkContainer.js` | 1KB | 同上（唯一消费者是被删除的 `$checkContainer` 挂载） |
| `utils/ican-H5Api.js` | 14KB | 见 O10 |

**R2 无外部引用的导出 —— 已确认删除**（复核后分三类，避免误删内部依赖）

**R2-A：整函数删除（16 个，仅出现在定义处，同文件亦不使用）**

| 文件 | 删除项 |
|---|---|
| `utils/restrictor.js` | `inputRestrictor`、`newDecimal`、`_decimal`、`handelNum`、`getHour`、`secondToDate`、`numberToChinese`、`upVideo`、`upImage`、`hidename`、`hideMobile`、`formatNumberunit`、`getCacheImage`、`cacheImage`（**14 个**，`cacheImage` 为级联删除，见下方注 2） |
| `utils/calculate.js` | `mul`（`add`/`sub`/`div` 仍在使用，保留） |
| `utils/storageHelper.js` | `removeItem` |

**R2-B：仅去掉 `export`（保留实现）—— 7 个**
这些名字在**本文件内部被其他函数调用**，删掉会连带破坏功能，因此只收敛公共面、不动实现：

| 文件 | 仅去 `export` | 内部调用位置（行号） |
|---|---|---|
| `utils/restrictor.js` | `restrictorPure`、`getEndNum`、`formatNumber` | 61/92、202/205/209、321-327+540（被 `formatNumberMath` 内部调用——而 `formatNumberMath` 在模板白名单里，必须保留） |
| `utils/courseProgress.js` | `FINISH_GAP_SECONDS`、`DELTA_LIMIT` | 19/32、22/56 |
| `utils/videoCache.js` | `isCacheableUrl`、`saveCachedIndex` | 46/61/67/69/200、99/222/225 |

> 注意两处**级联关系**（删除顺序：先 A 组，再复核 B 组）：
> 1. `_decimal`（R2-A）被 `main.js` 的 `_decimal_2/3/4` 包装器引用——那三个包装器本身属 §4.9.3-A 的未使用挂载，会一并删除，故 `_decimal` 可整体删除。
> 2. `cacheImage` 唯一调用者是 `getCacheImage`（`utils/restrictor.js:624`），而 `getCacheImage` 在 R2-A 中删除 → 删完后 `cacheImage` 亦无任何调用者，**应一并删除**（不再属于 B 组）。

**R3 未使用的接口常量 —— 已确认删除（21 个）**
`api/index.js` 158 个常量中 21 个在全库无引用：`ws_api`、`artUnread`、`homeKongo`、`artHomeList`、`categorypidlist`、`mallOrderNumber`、`orderconfirmpage`、`mallOrderResult`、`payswitch`、`payResult`、`goodsBrandList`、`goodsBrandInfo`、`userAddressDefault`、`rchinfo`、`transPage`、`distributorTraining`、`distributorRegister`、`coursePointsList`、`courseFavoriteCheck`、`courseOrderPay`、`coursePackageRecords`。
> 删除安全性已复核：`api/index.js` 全程只用**具名导入**（无 `import api from '@/api'`、无 `import * as`），且全库无 `urls[...]` / `api[...]` 动态取值 → 删除条目不产生"运行时取不到"风险。

**R4 「代码中无跳转入口」的页面 —— 不可直接删**：在 `pages.json` 声明但全库检索不到 URL 字符串的页面共 **14 个**（`pages/index/index`[入口]、`pages/tool/scan`、`pages/reg/reg`、`pages/safe/forgerPayPwd`、`pages/safe/setPwd`、`pages/address/add|list|update`、`pages/withdrawal/list`、`pages/checkIn/checkIn`、`pages/store/index|apply`、`pages/agent/index`、`pages/mall/sub`）。
> ⚠️ 已发现跳转存在**相对路径**写法（如 `pages/login/login.vue:131` `url: "register"`），且 banner/推送/外链可能由**后台配置路径** —— 因此这批页面**只能作为"运营核对清单"**，不进入 P0.5 删除范围。
> 对比：§6.1 的 4 个页面是"**未在 `pages.json` 声明**"（uni-app 不编译未声明页面，确定不可达），删除是安全的。

**R5 工程卫生**

| # | 问题 | 结论 / 建议 | 风险 |
|---|---|---|---|
| W1 | `certs/key.keystore` + `certs/pass.json`（**签名私钥与密码明文**）已入库（`git ls-files` 可查） | **【已决定】保留现状，不做任何修改**（§9 决策 16）——保持现有打包流程与协作方式不变；仅在 §12.5 登记为已知风险 | **高（安全，已知并接受）**。备忘：`scripts/pack-app.sh` 已支持 `KEY_ALIAS/KEY_PASS/STORE_PASS` 环境变量优先，若将来要出库可平滑切换，无需改脚本 |
| W2 | `.trae/documents/*.md` 等 IDE 私有目录入库 | ✅ **已处理**（§23）：`.gitignore` 增 `/.trae/`、`/.codebuddy/`，并 `git rm -r --cached .trae`（**本地文件保留不删**） | 低 |
| W3 | 根目录散落 `h5check.js`、`h5check_noproxy.js`、`api_docs.json` | ✅ **已处理**（§23）：两个一次性调试脚本删除（已被 `scripts/check-runtime.js` 取代）、`api_docs.json` 归位 `doc/` | 低 |
| W4 | 包管理器混用：README 写 `yarn install`，但入库的是 `package-lock.json`（`yarn.lock` 被 gitignore） | ✅ **已处理**（§23）：统一为 npm —— 保留入库的 `package-lock.json`，README 改为 `npm install` 并说明"依赖只有 3+1 个，勿装 vue/vuex/vue-i18n/@dcloudio" | 低 |

**R6 `utils/im/pinyin-data.js`（21KB）**：一度被判定"无引用"，复核后确认由 `utils/im/pinyin.js` 以 `./pinyin-data` 引入 → **保留**。（记录在此，避免后续误删。）

### 12.5 仍存在的技术债（本期不做，记录备查）

| 债 | 触发条件 | 备注 |
|---|---|---|
| 页面未分包（102 页全在主包） | 启动耗时/主包体积成为用户可感知问题 | 需连带改造全库跳转 URL（O14） |
| `uni.getSystemInfoSync` 大量使用（100+） | 迁移到 uni-app x / 官方正式废弃该 API | O13 |
| `TrtcCloud/` 目录命名与位置非约定 | 需要统一目录规范时 | R8（改动牵连 import 路径） |
| 两套弹窗（`components/u-popup` + `components/uni-popup`）并存 | 有专项回归窗口时 | §6.3 已记录 |
| i18n 实际不可切换（3 个词条、无 locale 切换入口） | 需要真多语言时 | §9 决策 4 |
| **`certs/key.keystore` + `certs/pass.json`（签名私钥 + 密码明文）入库** | — | **已决定保留、不做修改**（§9 决策 16）。作为已知风险登记：仓库泄露即等同于签名泄露；`scripts/pack-app.sh` 已支持 `KEY_ALIAS/KEY_PASS/STORE_PASS` 环境变量优先，将来若需出库可平滑切换 |

### 12.6 阶段与工时（三轮评审后）

| 阶段 | 内容（含三轮增量） | 估时 |
|---|---|---|
| P0 | 基线固化 | 0.5 |
| P0.5 | 死代码清理：4 未声明页面 + 约 55 组件 + `@dcloudio/uni-ui` 目录 + R1 死文件 + uLink + ican-H5Api + **R2 无引用导出 + R3 无引用接口常量** | **2** |
| P1 | 工具链切换（manifest / 依赖瘦身 / `vite.config.js` / `scripts`） | 1.5 |
| P2 | 入口与全局（main.js 标准重写 + 43→7 + easycom 化 + 悬浮球迁移 + store/lang/i18n） | 2.5 |
| P3 | CJS→ESM（42 文件，含 IM 循环依赖） | 3.5 |
| P4 | Vue2 API/语法清理 + O4～O7 + O11 mp-html 替换 + O12 less 注入 | 3 |
| P5 | 第三方与 uni_modules 处置（含 mp-html 升级） | 1.5 |
| P6 | 三端验证 + 真机冒烟 + 离线壳/wgt | 3 |
| P7 | 文档（README 构建/规范章节 + 本方案落档 + W4 包管理器说明） | 0.5 |
| P8（可选） | D 组脚本侧 import 化（211+ 调用点） | 1.5 |
| 缓冲 | 联调与回归修复 | 1.5 |
| **合计** | | **约 20.5 人日**（含 P8）；不含 P8 约 **19 人日** |

> 未决项：仅 W2/W3（`.trae/` 忽略、根目录文件归位）与 P8 的排期，均不影响主体开工。

---

## 13. P0.5 执行记录（2026-10-06，已完成）

### 13.1 删除统计

| 指标 | 数值 |
|---|---|
| 变更文件数 | **266**（删除 257、修改 9） |
| 代码行变化 | **+19 / −68,213** |
| 删除文件总体积 | **约 1.66 MB**（含 `uni_modules/@dcloudio` 的 uni-ui 1.2MB / 73 个 `.vue`） |
| 组件目录 | `components/` 由 101 个 `.vue` → **39 个** |
| 页面 | `pages/` 由 106 个 → **104 个**（删 1 个真死页面，保留 3 个"组件式页面"，见 13.3） |

**删除清单**
- **无引用组件 59 个**（旧版 uni-ui 拷贝 22 个、mpvue 遗留 5 个、uParse 16 个、IM 旧实现 3 个、上传组件旧版 4 个、其它 9 个）
- **纯 JS 死目录 3 个**：`components/u-charts`、`components/marked`、`components/amap-wx`
- **真死页面 1 个**：`pages/order/appraise.vue`
- **死文件 11 个**：`common/{city.data,airport,graceChecker,util}.js`、`controller/shopController.js`、`utils/{count,debounce,ican-H5Api,calculate,checkContainer}.js`、`components/uLink.vue`
- **依赖目录 1 个**：`uni_modules/@dcloudio`（uni-ui）

### 13.2 代码侧改动

| 文件 | 改动 | 结果 |
|---|---|---|
| `main.js` | 删除 `uLink`/`ican-H5Api` 引入；删除 27 项无用全局挂载、`_decimal_2/3/4`、`$gotopath`、`_i18n`、`$backgroundAudioData`；删除 `calculate`/`checkContainer` 引入 | 226 → **175 行**（完整收敛到 7 项白名单在 P2 完成） |
| `utils/restrictor.js` | 删除 16 个无引用函数（含级联的 `restrictorPure`/`formatNumber`/`cacheImage`）+ 3 个仅去 `export` + 删除无用 `import {bases, uploadVideo}`、`image-tools` | 628 → **276 行** |
| `api/index.js` | 删除 21 个无引用常量 | 158 → **137 个常量** |
| `utils/courseProgress.js`、`utils/videoCache.js` | 4 个内部使用导出改为非导出 | — |
| `utils/storageHelper.js` | 删除 `removeItem` | — |
| `package.json` | 移除 `@dcloudio/uni-ui`、`image-tools` 两个已无引用的依赖 | — |
| `manifest.json`、`config/.env.beta.js` | 构建过程的 env 改写与版本自增（副作用） | **已还原**，不进入本阶段提交 |

### 13.3 验证结果

| 验证项 | 结果 |
|---|---|
| 悬空引用全量校验（项目内全部 import 路径 + `pages.json` `usingComponents` + `main.js` 组件引用） | **0 处** |
| 语法校验（`node --check`：restrictor / api/index / storageHelper） | 通过 |
| H5 构建（当前 Vue2/webpack 链路，beta） | **DONE Build complete.**，日志无 `error` / `Module not found` / `is not exported` |
| app-plus 构建（补 polyfill 后） | **DONE Build complete.**；`app-service.js` 2,059,278 → **1,926,986 字节**（−6.4%）；nvue 的 `pointer-events`/选择器告警为**既有问题**（`pages/im/call/call-video.nvue`，与本次删除无关） |
| 产物/环境副作用 | `manifest.json`、`config/.env.beta.js` 被构建流程改写与版本自增 → **已还原**，未进入本阶段变更 |
| 执行中回滚的误删（2 处） | ① `pages/{assess,order,store}/mescroll.vue` 被 live 页面当子组件 import → **已回滚**；② `components/helang-asyncSwitch/` 被 `pages/address/{add,update}.vue` 相对路径 import → **已回滚** |

### 13.4 执行中发现的问题（已同步修正 §6.1 / §6.2）

1. **§6.1 判定错误**："未在 `pages.json` 声明 ⇒ 死页面"不成立——`pages/` 下的 `.vue` 可能是被 import 的**组件**。已修正为"未声明 **且** 未被任何文件 import"。
2. **§6.2 判定缺陷**：初版标签比对未做"相对路径按 importer 目录归一化"，且未覆盖标签名的大小写/连字符变体（`<helangAsyncSwitch>`）。已升级为**四步判定法**（严格标签匹配 → 路径引用 → 可达性传播 → 宽松兜底），并补了"悬空引用校验"作为删除后的强制关卡。
3. **`scripts/uni.sh` 的 app 端构建缺陷（现存 bug）**：脚本缺少 `node -r scripts/polyfill-util.js`（`pack-app.sh` / `pack-wgt.sh` 都有），在 Node ≥ 18 下 app/app-plus 构建会因 `util.isRegExp is not a function` 直接失败（H5 不受影响，因为该依赖只在 app 专属的 `url-loader` 链路上）。→ 记入 P1 工具链切换时一并修正。
4. **平台参数差异**：webpack 版 CLI 用 `-p app` 会报"缺少平台 app 插件"，需 `-p app-plus`；而 Vue3 CLI（`uniapp-cli-vite`）的 `PLATFORMS` 接受 `app`（内部等价 `app-plus`）。→ P1 切换时注意区分，避免脚本参数串味。

---

## 14. P1 + P2 + P3 执行记录（2026-10-06，已完成并通过构建/运行验收）

> 三阶段因耦合（切到 Vue3 工具链后，入口不重写则 H5 起不来；入口依赖的 store/api 仍是 CJS）合并为一批执行。

### 14.1 工具链与配置（P1）

| 项 | 内容 |
|---|---|
| `manifest.json` | 新增根级 `"vueVersion": "3"`；产物校验：`"control": "uni-v3"` / `"vueVersion": "3"` / `"compilerVersion": "5.23"` |
| 依赖瘦身 | `package.json` 移除 `vue`、`vuex`、`vue-i18n`、`@dcloudio/uni-ui`、`image-tools`；同步清理 `node_modules` 中的 vue2 系（编译器内置提供，实测不受项目依赖影响） |
| `vite.config.js`（新增） | `uni()` 插件 + ①版本自增（app 生产构建调 `bump-version.js`）②按环境改写 `manifest.json`（JSON 读写替代原正则替换）③`define.__ENV__` 只注入选中环境 ④dev 代理 `/api`、`/imapi` ⑤固定 `port: 8080` |
| 配置结构 | `config/.env.{beta,pre,prod}.js` → **`.json`**；新增 `config/env.js`（`export default __ENV__`）；删除旧 `.env*.js` 与运行时环境推断代码 |
| `scripts/uni.sh` | 切换到 Vue3 CLI（`uniapp-cli-vite/.../vite-plugin-uni/bin/uni.js`）：build 用 `build -p <p>`、dev 用 `-p <p>`；app 端 `-p app` + `UNI_OUTPUT_DIR` 仍指向 `app-plus`（兼容打包脚本）；优先使用 HBuilderX 内置 node18 |
| `scripts/pack-app.sh` / `pack-wgt.sh` | 同步切换 Vue3 CLI（`-p app`）；删除 `-r polyfill-util.js`；`scripts/polyfill-util.js` 删除（Vite 链路不需要） |
| `bump-version.js` | 改为读写 `.json`（逻辑不变：修订号 +1 带进位，versionCode 由 versionName 重算） |

### 14.2 入口与全局（P2）

| 项 | 结果 |
|---|---|
| `main.js` | 重写为**标准形态**：`createSSRApp` + `export function createApp()`；**无平台分支、无模块顶层副作用、无 `promisify.adaptor`**；226 行 → **57 行** |
| 全局挂载 | `Vue.prototype` 43 项 → `app.config.globalProperties` **15 项**（7 项模板白名单 + 8 项 D 组待 P8 收敛）；`$store` 由 Vuex 注入、`$t/$i18n` 由 vue-i18n 注入 |
| easycom 化（O1） | `pages.json` 新增 `easycom.custom` 7 条规则（`nav-bar`/`tabbar`/`status-bar`/`popup`/`base-layout`/`update-panel`/`canvasdrawer`），`main.js` 不再 `app.component` 注册任何组件；**模板零改动** |
| 悬浮球迁移 | 新增 `utils/im/call/float-ball.js`（`mountFloatBall()`，H5 用 `createApp` 挂 body、APP 用 `plus.nativeObj.View`），由 `App.vue` 的 `onLaunch` 调用 |
| `App.vue` | `this.$store.*` → `import store from '@/store'` 直引；onLaunch 挂载悬浮球 |
| `store/index.js` | `new Vuex.Store` → `createStore`；去掉 `Vue.use(Vuex)`；`i18n.locale` → `i18n.global.locale.value` |
| `lang/index.js` | `new VueI18n` → `createI18n({ legacy:false, globalInjection:true, missingWarn:false, fallbackWarn:false })` |
| `store/im.js` | 去掉 `import Vue from 'vue'`；8 处 `Vue.set/delete` → 直接赋值/`delete` |
| `uni.promisify.adaptor.js` | 删除（Vue3 不需要，实测 0 处 Promise 化依赖） |

### 14.3 模块规范 CJS → ESM（P3）

| 项 | 内容 |
|---|---|
| 转换文件数 | **45 个**：`utils/im/**` 25、`api/index.js`、`api/im.js`、`common/permission.js`、`components/wa-permission/permission.js`、`utils/wxqrcode.js`、`TrtcCloud/permission.js`（本就 ESM）、4 个 `.vue`、`store/im.js` 等 |
| 转换策略 | 每个模块统一输出 **具名导出 + default 导出**（兼容 `import x` / `import * as x` / `import { x }` 三种消费写法，避免大批量改调用点）；`require` → `import`（解构→具名、单标识符→命名空间） |
| 循环依赖 | `token ↔ net ↔ auth` 三处：把函数体内的 `require` 上提为顶层 `import`（ESM 活绑定 + 函数声明提升），`token.js` 的 `setAccessTokenProvider(getAccessToken)` 顶层调用安全 |
| `utils/md5.js` | 删除（200 行 UMD，含 `eval(require('crypto'))`），改用 `crypto-js/md5`；`utils/net.js` 调用改为 `.toString().substring(8,24)` |
| 资源引用 | `update-panel.vue` 的 `require("static/...")` → `/static/...` |

### 14.4 构建暴露并修复的存量隐患（webpack 宽松、Vite/Rollup 严格）

| # | 问题 | 影响面 | 处理 |
|---|---|---|---|
| 1 | **dev 代理前缀 `/api` 与源码目录 `api/` 冲突**：Vite dev 模块请求是根相对 URL（`/api/index.js`），被代理到后端 → 404 | H5 dev 运行期 | `vite.config.js` 的 `/api`、`/imapi` 代理加 `bypass`：`*.js/ts/vue/json/css/less/scss/map` 与 `/api/index|im` 交给 Vite |
| 2 | **引用了不存在的 api 常量（共 16 个）** —— webpack 下静默为 `undefined` | 7 个文件 | ① 9 个"导入但未使用"的（`artyd`/`withdConfig`/`orderDigitalCancel`/`orderDigitalNft`/`mobileType`/`BankInfo`/`version`/`memeberCheck`/`aliyunDibbleSyncUsersOne`）→ 摘除导入；② `controller/mallController.js` 中 7 个（`cartAdd`/`orderSend`/`orderJointAdd`/`orderPay`/`goodsFavorites`/`shopCommentList`/`orderExchangeAdd`）**被已失效方法使用**，而这些方法全库 0 调用 → 删除这 7 个死方法与其导入（不臆造 URL） |
| 3 | `components/uni-tabBar/tabBar.vue` 导入不存在的 `postRequests`（未使用） | 1 处 | 摘除 |
| 4 | `api/im.js` / `api/index.js` 的 `config/.env` 引用 | 2 处 | 改 `import env from '@/config/env'` |

> 已把两个校验脚本沉淀进仓库（可随时重跑，建议加入 P4/P6 的验收步骤）：
> - `node scripts/check-imports.js`：收集各模块导出并核对每处 `import { x }` 是否真实存在（Vite 严格模式的提前排雷）；
> - `node scripts/check-api-constants.js`：核对各处 `import { … } from '…/api'` 是否为 `api/index.js` 中真实存在的常量。

### 14.5 验收结果

| 验收项 | 结果 |
|---|---|
| H5 构建（Vue3/Vite，beta） | ✅ **DONE Build complete.** |
| app-plus 构建（Vue3/Vite，beta） | ✅ **DONE Build complete.**；产物 `manifest.json` = `control: uni-v3` / `vueVersion: 3` / `compilerVersion: 5.23` |
| H5 dev 服务 | ✅ `http://localhost:8080/`（固定端口，与 `h5check.js`/README 一致） |
| **首页运行期渲染** | ✅ `/pages/home/home` 正文 **1992 字**、`uni-page` 1 个；内容含"严选精品好物/甄选礼包（礼包卡片+PV/价格）/会员动态"；**礼包数据来自后端 `/api` 代理**，证明 store / i18n / 网络层 / 条件编译均正常 |
| 命名导入校验 / api 常量校验 | ✅ 0 处问题 |

**运行期遗留观察项（不影响本次验收，待 P4/P6 复核）**
1. `[console.error] Hydration completed but contains mismatches.`（H5 dev）：uni-app H5 客户端 hydration 提示，页面渲染正常；P6 时确认是否需处理 `index.html` 占位。
2. `pages/home/home.vue:43` 的 `swiper.title_img.url + '?x-oss-process=…'`：当某条 banner 无 `title_img.url` 时会拼出"只有 query 的相对地址"，被浏览器解析为当前页面路径并请求 → `[http 500] /pages/home/home?x-oss-process=…`。属**既有模板/数据问题**（Vue2 同样存在），建议补 `v-if`/兜底图。
3. uni 统计上报请求（`tongji-collector.dcloud.net.cn`）在离线环境失败，属环境问题。

### 14.6 变更规模

| 指标 | 数值 |
|---|---|
| git 累计（含 P0.5） | 删除 **264** 个文件、修改 **57** 个、新增 7 个（`vite.config.js`、`config/env.js`、3 个 env JSON、`utils/im/call/float-ball.js`、方案文档） |
| 本批新增删除 | 7 个：旧 `config/.env*.js` ×4、`utils/md5.js`、`scripts/polyfill-util.js`、`uni.promisify.adaptor.js` |
| `main.js` | 226 → **57 行** |

---

## 15. P4 + P5 执行记录（2026-10-06，已完成并通过全库运行期巡检）

### 15.1 P4：Vue2 专有写法清理（按当前代码重新全量扫描后执行）

| 项 | 处理前 | 处理方式 | 处理后 |
|---|---|---|---|
| `beforeDestroy` → `beforeUnmount` | 8 处 | 批量改名（跳过注释行） | 0 |
| `destroyed()` → `unmounted()` | 1 处（`pages/kf/kf.vue`） | 同上 | 0 |
| `this.$set(obj, k, v)` | 10 处 | 改为 `obj[k] = v`（保留 `if (...)` 等语句前缀；`store/im.js` 的 8 处在 P3 已处理） | 0 |
| `v-if` + `v-for` 同标签 | 15 处（7 个文件） | 改为 `<template v-for :key>` 包裹 + 内层元素保留 `v-if`，**严格保持 Vue2 的"逐项判断"语义** | 0 |
| 旧插槽 `slot="right"` | 2 处 | 改为 `<template #right>`（`base-layout` 声明了 `<slot name="right">`） | 0 |
| `/deep/`、`::v-deep` | 5 + 4 处 | 改为 `:deep(...)`（2 处 `///deep/` 是注释，未动） | 0 |
| `~@/` | 13 处 | 改为 `@/`（2 处注释未动） | 0 |
| `@vite-ignore`（O4） | 1 处（`rtc-h5.js`） | 去掉注释，保留字面量 specifier（否则 H5 通话静默失效） | 0 |
| `wx.showModal`（O5） | 1 处（`shopCar.vue`） | 改 `uni.showModal` | 0 |
| `v-html` → `mp-html`（O11） | 3 处 | 改 `<mp-html :content>` | 0 |

**O7（`TrtcCloud` 顶层 `requireNativePlugin` 懒加载）复核结论：不需要改**。原判断"import 即调用会报错"不成立——该调用位于 `// #ifdef APP-PLUS` 内，H5 编译后为 `const XXX = null`，且已有 `try/catch` 与空值判断兜底。按"不做无谓改动"原则跳过。

### 15.2 O12：Less 变量全局注入（按实际情况调整方案）

原方案"注入 `theme.less` 并删 42 处 import"在执行时发现**不能照搬**：`styles/theme.less` 里除了变量还有 **10 个工具类选择器**，直接全局注入会把选择器复制进每个组件样式。

实际做法（更安全且同样达到目的）：
1. 拆出 `styles/vars.less`（**仅 7 个变量，无选择器**），`theme.less` 改为 `@import "./vars.less";` + 保留工具类；
2. `vite.config.js` 注入 `css.preprocessorOptions.less.additionalData: '@import "@/styles/vars.less";'`；
3. 各页面/组件不再需要为"取变量"而 import：**删除 28 处 `@import ".../theme.less"`**（含 `styles/index.less`、`styles/util.less` 两处），**保留 `App.vue` 的那一处全局 import**（工具类 `.mainColor` 等继续全站可用——已核实无任何页面重定义同名类）。

### 15.3 P5：mp-html 升级（2.1.5 → 2.5.2）

**发现**：运行期巡检报 `Cannot access 'node' before initialization`，`pages/my/my.vue`、`pages/aboutUs/protocol.vue`、`pages/my/distributor/*` 等富文本页面白屏。
**根因**：`uni_modules/mp-html` 2.1.5 的 `node/node.vue` 里 `import node from './node'` **自引用**，且 `components: { node }` **无 Vue3 条件编译**；Vue3/Rollup 下自引用在模块初始化期读取绑定 → TDZ。
**处理**：`uni_modules/mp-html` 仅有一次 Initial commit（无本地改动），直接从 npm `mp-html@2.5.2` 的 `dist/uni-app/` 覆盖 `components/**` 与 `static/**`，并把 `uni_modules/mp-html/package.json` 版本更新为 `v2.5.2`。2.5.2 已把自注册包在 `// #ifndef ((H5 || APP-PLUS) && VUE3)` 内，并把 `require('./parser')` 改为 `import Parser from './parser'`。

### 15.4 本轮新发现并修复的存量缺陷（Vue3 严格性暴露）

| # | 文件 | 问题 | 后果 | 处理 |
|---|---|---|---|---|
| 1 | `pages/tool/crop.vue:78` | `@touchend.stop="dragEnd"` 绑定了**不存在的方法** | Vue3 的 `withModifiers` 在**渲染期**立即访问 `fn._withMods` → 整页白屏（Vue2 只在该手势触发时报错） | 删除该绑定（本就没有对应逻辑；拖动由 `dragStart`/`dragMove` 完成） |
| 2 | `pages/kf/kf.vue:83` | `uni.onKeyboardHeightChange()` 未做能力判断 | H5 无该 API → `onLoad` 抛错、客服页整页崩溃 | 加 `typeof === 'function'` 判断（`offKeyboardHeightChange` 同样处理） |
| 3 | `pages/tool/crop.vue` | 同上（第 1 条的同类风险面） | — | 见第 1 条 |

> 为系统性排掉第 1 类问题，新增校验脚本 **`scripts/check-handlers.js`**：扫描模板中"裸标识符形态"的事件处理器（如 `@click.stop="xxx"`），核对脚本内是否真有定义（含 `async` 方法、mixin 方法、`$` 前缀全局豁免、HTML 注释剔除）。当前结果：**0 处未定义**。

### 15.5 验收结果

| 验收项 | 结果 |
|---|---|
| `scripts/check-imports.js`（命名导入） | ✅ 0 处 |
| `scripts/check-api-constants.js`（api 常量） | ✅ 0 处 |
| `scripts/check-handlers.js`（未定义事件处理器） | ✅ 0 处 |
| P4 静态扫描（生命周期 / `$set` / `v-if+v-for` / 旧插槽 / deep / `~@/` / `wx.` / `v-html`） | ✅ 全部 0 处（剩余命中均为注释或合法项：`uni.$on` 3、`$parent` 6、`.native` 属性访问 1） |
| H5 构建 | ✅ DONE Build complete.，无 error |
| **H5 全库运行期巡检（puppeteer，90 个页面）** | ✅ **0 个代码级 JS 错误**（唯一一条为未登录访问 IM 转发页时的业务提示"未提供认证Token"） |
| 重点页面复测 | ✅ 首页（正文 1383 字）、`my/my`、`mall/sort/sub`、`my/distributor/protocol`（mp-html 正文 2012 字）、`message/index`、`tool/crop`、`kf/kf` |
| app-plus 构建 | ✅ DONE Build complete.；`app-service.js` 1,431,049 字节；产物 `manifest.json` = `control: uni-v3`（nvue 的 `Selector ... not supported` 与 sourcemap 提示为既有告警，不影响构建） |

**已知遗留（非本轮回归，均为既有问题）**
1. `pages/home/home.vue:43`：某条 banner 缺 `title_img.url` 时拼出"只有 query 的相对地址"→ 请求落到当前页路径（`[http 500] /pages/home/home?x-oss-process=…`）。**已于 §19 修复**。
2. H5 dev 的 `Hydration completed but contains mismatches.` 提示（页面渲染正常）。
3. uni 统计上报在离线环境失败（环境问题）。

---

## 16. P6 真机验证：分工与操作手册

### 16.1 三条通路怎么选

| 通路 | 前置条件 | 命令/操作 | 耗时 | 适用 |
|---|---|---|---|---|
| **A. HBuilderX 自定义调试基座**（推荐日常联调） | 手机开 USB 调试；HBuilderX 登录 DCloud 账号；**必须自定义基座**（项目用了 `TRTCCloudUniPlugin-TRTCCloudImpl`、`keep-alive` 两个原生插件，标准基座跑不了） | HBuilderX →「运行」→「运行到手机或模拟器」→「制作自定义调试基座」（首次，云端约 5–10 min）→ 之后每次「运行到 Android App 基座」 | 首次 10 min，之后 1 min | 改代码即时看效果、断点调试 |
| **B. 本地离线壳 APK**（推荐交付验收） | 本机已具备：Android SDK（`Android-SDK@5.23.82669_20260804`）、JDK17、`gradlew`、`certs/key.keystore` + `pass.json`；首次需联网拉依赖 | `bash scripts/pack-app.sh beta android local 1 0`（debug 包）→ 产物 `unpackage/release/apk/` | 首次 10–40 min，增量 3–5 min | 完整真机验收（与线上包同构） |
| **C. wgt 热更新**（UI 快速回归） | 手机上已装同 appid 的 beta 包，且包版本号低于 wgt | `bash scripts/pack-wgt.sh beta` → 产物 `unpackage/release/b<版本>.wgt` | 2–3 min | 只改前端资源时快速回归 |

> ❌ **不要用 HBuilderX 自带的标准基座**（无原生插件 → 通话/保活会直接失败）。
> ⚠ **外置 www 缓存**：离线壳若沿用旧包升级，必须先**卸载重装**，否则会跑着旧 Vue2 的 www 却以为在验 Vue3。

### 16.2 分工

**我（AI）可自动完成**：app-plus / H5 构建、wgt 打包、本地离线壳 APK 构建、`adb devices` 连接确认、`adb install -r` 装包、`adb logcat` 抓运行日志与崩溃栈、H5 侧全页面 puppeteer 巡检、静态校验（imports / api 常量 / 事件处理器）、产物体检（体积构成、是否夹带 sourcemap）。

**需要你配合的**：

| # | 事项 | 说明 |
|---|---|---|
| 1 | 手机开**开发者选项 + USB 调试**，插上电脑 | 首次连接手机需在弹窗点"允许调试" |
| 2 | 选定通路：A / B / C | 见 16.1；B 我已在本机跑通构建链路，A 需要你在 HBuilderX GUI 里点 |
| 3 | 提供 **beta 环境可登录的测试账号**（手机号 + 验证码） | 首页/商城之外的页面基本都要登录态 |
| 4 | 准备**IM/通话双端**：两台设备（或 1 台真机 + 1 个浏览器 H5）两个账号 | 单账号无法验证收发消息/呼叫 |
| 5 | 按 §16.3 清单逐项点，遇到异常时**记下页面 + 操作 + 现象**，把 `adb logcat` 片段给我 | 我负责定位与修复 |
| 6 | 支付相关如需真付，确认用**沙箱/小额** | 收银台会真实唤起支付宝/微信 |

### 16.3 真机冒烟清单（建议按此顺序，勾选式）

**基础链路**
- [ ] 冷启动进入首页：banner/公告/礼包/甄选/跑马灯正常，**无白屏、无 `Cannot find module`**
- [ ] 登录/注册（验证码）、隐私弹窗首次授权、退出登录
- [ ] 我的：昵称/头像/权益入口、**承诺说明弹窗（`v-html`→`mp-html` 改动点）**
- [ ] 分销中心：制度页 / 协议页（**mp-html 2.5.2 升级点，重点看排版与图片**）

**商城主链路**
- [ ] 商品列表（含 `v-if+v-for` 改造的奇偶双列页：`mall/sub`、`mall/sort/sub`、`my/goodsCollect`、`my/myHistory`、`home`）
- [ ] 商品详情：价格/优惠标签/评论列表（`productDetails` 也是 `v-if+v-for` 改造点）
- [ ] 购物车：增删改数量、**删除确认弹窗（`wx.showModal`→`uni.showModal` 改动点）**
- [ ] 下单 → 收银台 → 支付成功回跳 → 订单列表/详情
- [ ] 地址增删改、收藏、浏览历史
- [ ] 课程：列表/详情/视频播放（**nvue 视频页**：`pages/im/call/call-video.nvue` 及 TRTC 视图）、章节时间线（`$set`→赋值 改动点）、评论/评分

**资金**
- [ ] 充值、提现、银行卡绑定/修改（**含 `:deep()` 改写的输入框样式**）

**工具类**
- [ ] 扫码（Barcode 模块）、图片裁剪（`tool/crop`，**本轮删掉了绑定不存在方法的 `dragEnd`**）、相册上传
- [ ] 消息中心「全部已读」（**`slot="right"`→`<template #right>` 改动点**，按钮要出现在右上角）
- [ ] 版本更新弹窗 `update-panel`

**IM / 通话（重点）**
- [ ] IM 登录初始化、会话列表、进入聊天
- [ ] 收发：文本/图片/文件/语音/表情；引用、转发、撤回
- [ ] 群：建群、邀请、群资料、退群
- [ ] 语音/视频通话：呼叫、接听、挂断、静音、切换摄像头
- [ ] **悬浮球四条路径**：最小化 → 常驻 → 点击恢复；来电、通知栏点击拉起（`main.js` 副作用迁到 `App.vue` 的改动点）
- [ ] 客服页 `kf`（**本轮修了 `uni.onKeyboardHeightChange` 在 H5 不存在导致整页崩溃**；App 端键盘弹起应仍能顶起输入框）

**环境与样式**
- [ ] 全流程 `__ENV__` 正确（请求打到 beta 后端，不跳登录）
- [ ] 抽查样式与 Vue2 版一致：首页、商品详情、订单详情、我的、IM 聊天页（**`theme.less`→`vars.less` 全局注入改动点**）

### 16.4 日志怎么给

| 端 | 抓取方式 |
|---|---|
| Android 真机 | `~/Library/Android/sdk/platform-tools/adb logcat -v time \| grep -iE "console\|js\|Webview\|UniApp"`；崩溃时把 `AndroidRuntime` 段一并给我 |
| HBuilderX GUI 运行 | 「控制台」面板直接复制（含 `console.log` 与报错栈） |
| H5 | Chrome DevTools Console + Network，或我直接用 `scripts/check-runtime.js` 批量巡检 |

### 16.5 本轮为真机验证做的准备（已完成）

1. **离线壳 APK 已构建成功**：`bash scripts/pack-app.sh beta android local 1 0`
   - 产物：`Android-SDK@…/HBuilder-HelloUniApp/dist/app-debug.apk`（58.7 MB，debug flavor）
   - 已复制一份到项目内：`unpackage/release/apk/yk_vue3_beta_1.2.84_debug.apk`（`/unpackage/` 在 .gitignore 内，不入库）
   - 包名 `com.ykbeta.mall` / 应用名 `圆康beta` / 版本 `1.2.84(10284)` / appid `__UNI__9EEF991`
   - **框架选择已核验**：APK 内 `assets/apps/__UNI__9EEF991/www/manifest.json` 的 `plus["uni-app"].control = "uni-v3"`、`vueVersion = "3"`；且 APK 同时内置 `uni-jsframework.js`(Vue2 731 K) 与 `uni-jsframework-vue3.js`(753 K)，原生运行时会按 `control` 选 Vue3 一套 ✓
   - **原生插件已注入**：`TRTCCloudUniPlugin-release.aar`（2 个模块）、`keep-alive.aar`（1 个模块）；`dcloud_uniplugins.json` 共 7 个模块/插件；dcloud_appkey 已注入
   - 构建时长：**1m41s**（增量，依赖已在 gradle 缓存中）
   - ⚠ 提示（脚本输出）：`manifest 未配微信 secret（sdkConfigs.payment.weixin.secret）`，微信支付需手动填 → 现场若测微信支付请提前确认
2. **wgt 已生成**：`unpackage/release/b1.2.82.wgt`（7.2 MB；产物体检：`.map`/`node_modules`/`.vue` 残留 **0**）。
3. 产物体积对比：`app-service.js` **2,059,278 → 1,431,049 字节（−30%）**；旧 `app-view.js`(1.2 M) 已由 Vue3 的 `uni-app-view.umd.js`(355 K) 取代。
4. 已修正 `pack-app.sh` 在环境 JSON 化后的断点（原 `require('./config/.env.<env>')` 读 `.js` → 云打包取不到包名）；`pack-app.sh` / `pack-wgt.sh` 中已失效的 `.build-env.js` 改写逻辑与 webpack/vue.config.js 过时注释一并清理。
   > 说明：`config/.build-env.js` **保留**——它仍是 HBuilderX 图形界面的环境开关（`vite.config.js` 优先级：`APP_ENV` > `.build-env.js` > `NODE_ENV`），脚本构建通过 `APP_ENV` 覆盖。
5. 已实测确认 `__ENV__` 在 app 产物中**残留 0 处**，nvue 编译链同样被正确注入 —— 原先"nvue 走独立链、需临时改写 `.build-env.js`"的坑在 Vue3 下不复存在。
6. **版本号副作用提示**：生产构建会递增 `manifest.json` 的 `versionName/versionCode`（该文件由 `vite.config.js` 按环境改写 + 自增，属既有流程）。⚠️ 曾因"app 端跑两遍 Vite 构建"导致**一次构建 +2**，已修（见 §21）；下一轮真实发版从当前值继续。

### 16.6 真机验证阶段的已知项（非本轮回归，需现场确认）

| 项 | 说明 |
|---|---|
| nvue 样式告警 | 构建期报 `Selector '.ring-btn uni-text' is not supported. nvue only support classname selector`（`pages/im/call/call-video.nvue`）。nvue 不支持元素/后代选择器，**该规则等于未生效**；请现场确认通话页"挂断按钮"文字颜色是否符合设计，若不符合再决定是否改为 class 选择器（属外观调整，需你确认后再动） |
| ~~首页 banner 空 URL~~ | **已于 §19 修复**（9 处同类拼接全部加空值兜底） |
| wgt 体积 | 5.8 M → 7.2 M：因 Vite 按页面拆包（文件数 298→425），但核心包反而更小（见 16.5.2）；如后续在意总量，可评估 `build.rollupOptions` 手动分包 |

---

## 17. P7 执行记录：文档落档

### 17.1 `README.md` 改版（230 → 278 行）

新增内容：

| 新增块 | 作用 |
|---|---|
| **技术栈（Vue3）** 表 | 明确「编译器 = HBuilderX 内置 `uniapp-cli-vite`」「Vuex 4 / vue-i18n 9 **由编译器内置提供，不要装 npm 包**」，避免后人手贱装 `vue@2` 又搞出双版本 |
| **编码规范（Vue3 增量约定）** | ① 组件一律 easycom，不写 import/注册；② 全局方法**只有 7 项白名单**且是模板必需纯函数；③ **禁止清单**（`$set`/`beforeDestroy`/`slot=`/`.native`/`.sync`/`filters`/同标签 `v-if`+`v-for`/绑不存在的方法/模板里写 `uni.xxx()`）逐条给出替代写法；④ 4 个校验脚本用途；⑤ uni_modules 升级方式（覆盖 `dist/uni-app`） |
| 提交前自检 4 个脚本表 | `check-imports` / `check-api-constants` / `check-handlers` / `check-runtime` |

修正的陈旧描述（共 10 处，均为 Vue2/webpack 时代遗留）：

| # | 原描述 | 现描述 |
|---|---|---|
| 1 | 「复用 HBuilderX 内置的 uni CLI（VUE2 / webpack 版）」 | Vue3 / Vite 版 `uniapp-cli-vite` |
| 2 | 「`npm run dev`（webpack watch + worker）」 | Vite dev server + HMR |
| 3 | 「⚠️ vue-cli 工程与 HBuilderX CLI 的已知限制」整节（基于 `vue.config.js` + `cli publish wgt` 被拒） | 改为「HBuilderX CLI 的已知限制」：保留 `pack:wgt` 自打包策略的事实描述，去掉 vue-cli/webpack 的前提 |
| 4 | 「`npm run build -- app-plus <env>`（平台标识必须用 app-plus）」 | `npm run build -- app <env>`（Vue3 CLI 用 `app`） |
| 5 | 快速决策表中的 `config/.env.*.js` | `.json` |
| 6 | 「仅修改 `config/.env.<环境>.js`；`manifest.json` 版本由 `vue.config.js`…自动同步」 | `.json` + `vite.config.js` |
| 7 | 「环境切换原理」：`__APP_ENV__` + `DefinePlugin` + 三份配置全入包 | `__ENV__` + `vite.config.js` 的 `define`（**只注入当前环境**）+ `config/env.js` 消费 |
| 8 | 「怎么切换打包环境」小节的 webpack 说法 | 构建期内联，改完必须重新构建；并说明 `.build-env.js` 仍保留供 GUI 使用 |
| 9 | 「⚠️ VUE2（webpack）已知限制」整节 | 改为「真机调试连其他环境」：dev 代理、离线壳出 prod 调试基座、`cli launch` 无热重载、**自定义基座必需**（TRTC/keep-alive） |
| 10 | 进程清理/平台标识等零散 webpack 措辞 | Vite 措辞 |

### 17.2 其他文档核查

`doc/*.md`、`api/*.md`、`.trae/documents/*.md` 全量扫描 `vue.config` / `webpack` / `vue-cli` / `__APP_ENV__` / `npm run dev` / `app-plus`：
- 仅 `doc/Vue3升级方案.md` 命中（本方案中"现状/对比"章节的刻意描述）；
- 业务方案文档（收银台、课程、IM 系列）中的 `app-plus` 命中均为 **`pages.json` 的合法页面样式键**（`"app-plus": {...}`），**不需要改**。

> 结论：**其他文档无需修改**。

### 17.3 落档清单（新人看什么）

| 场景 | 看哪份 |
|---|---|
| 装依赖、跑 dev/build、打包（云/本地/wgt）、真机调试与外部 www 缓存坑、原生插件流程、版本号规则、环境切换 | `README.md` |
| 为什么升级、逐项改了什么、决策记录、风险与回滚、真机验收手册 | `doc/Vue3升级方案.md`（本文件；重点 §3 阶段表、§9 决策记录、§13～§17 执行记录、§16 真机手册） |
| 业务功能设计 | `doc/` 下各业务方案（未受本次升级影响） |

### 17.4 整体收口

| 验证项 | 结果 |
|---|---|
| `scripts/check-imports.js` | ✅ 0 |
| `scripts/check-api-constants.js` | ✅ 0 |
| `scripts/check-handlers.js` | ✅ 0 |
| P4 静态扫描（生命周期/`$set`/`v-if+v-for`/旧插槽/deep/`~@/`/`wx.`/`v-html`） | ✅ 全 0（余项均为注释或合法项） |
| H5 dev 全库运行期巡检 | ✅ 90 页 0 个代码级 JS 错误 |
| H5 / app-plus 构建 | ✅ 均 DONE |
| 离线壳 APK / wgt | ✅ 均已产出并核验（§16.5） |

**剩余可选项**

1. **P6 真机冒烟**（业务决定暂缓）：按 §16.1 选通路、按 §16.3 清单执行；产物已备。
2. ~~**P8（可选）**：脚本侧全局方法 `import` 化~~ → **已执行完毕**（90 文件 / 249 调用点，全局挂载收敛到 7 项，见 §18）。
3. 上线前建议：`pack-app.sh … local 0`（release 壳）在本机因磁盘 94% 未跑通，正式发版建议走云打包或清理磁盘后本地出 release 包。

---

## 18. P8 执行记录：脚本侧全局方法 import 化

### 18.1 结果

| 项 | 值 |
|---|---|
| 全局挂载 | **15 → 7**（只剩 §4.9.3-C 的模板白名单） |
| 改写文件 | **90** |
| 改写调用点 | **249 个脚本调用点**（`this.$xxx(` / `_this.$xxx(` / `that.$xxx(`）；模板另有 `$showToast`、`$uploadFile` 各 1 处，保留白名单不动 |
| 涉及模块 | `@/utils/net`、`@/utils/utils`、`@/utils/restrictor`、`@/utils/update`、`@/utils/uploadFile` |

各函数用量（脚本段）：

| 函数 | 调用点 | 目标模块 | | 函数 | 调用点 | 目标模块 |
|---|---|---|---|---|---|---|
| `getRequest` | 147 | `@/utils/net` | | `checkUpdate` | 3 | `@/utils/update` |
| `postRequest` | 59 | `@/utils/net` | | `showUpdateModal` | 2 | `@/utils/update` |
| `checkPrivacy` | 15 | `@/utils/utils` | | `getHtml` | 2 | `@/utils/restrictor` |
| `decimals` | 13 | `@/utils/restrictor` | | `showToast` | 2 | `@/utils/utils` |
| `uploadFile` | 5 | `@/utils/uploadFile` | | `update` | 1 | `@/utils/update` |

### 18.2 做法（codemod）

1. **只改脚本区**（`<script>` 内），模板区一律不动；
2. `<recv>.$name(` → `name(`；
3. **import 合并**：按模块 basename 匹配已存在的同源 import（兼容 `../../utils/net` 与 `@/utils/net` 两种写法）→ 合并进已有 `import {}`，否则新增一条；
4. 插入位置：脚本区最后一条 import 之后；无 import 时插在脚本区开头（跳过 `// #ifdef` 注释行）。

### 18.3 两处特殊处理（组件内已有同名方法）

| 文件 | 情况 | 处理 |
|---|---|---|
| `pages/aboutUs/aboutUs.vue` | 组件已有方法 `checkUpdate()`（模板 `@click="checkUpdate"`）；若直接 `import { checkUpdate }`，方法体内的裸调用会解析到 import，虽然**语义正确但极易误读** | 改为 `import { checkUpdate as checkUpdateApi, showUpdateModal } from '@/utils/update'`，调用点写 `checkUpdateApi(...)`；**不动模板与本地方法** |
| `components/update-panel/update-panel.vue` | 同上（本地方法名 `update()`） | `import { update as updateApi } from '@/utils/update'`，调用点写 `updateApi()` |

### 18.4 执行中发现并修复的问题（codemod 自身的 bug）

`utils/restrictor.js` 的 JSDoc 注释里写着 `this.$decimals(num）、this.$decimals(num,4）…` 这类**示例文本**，codemod 按纯文本匹配把它当成了真实调用，于是往"**定义这些函数的模块自身**"插入了自引用 import，生产构建直接失败：

```
utils/restrictor.js (138:13): Identifier "decimals" has already been declared
```

修复动作：

1. 删除该自引用 import（`utils/restrictor.js`）；
2. **全库排查自引用 import** → 结果 0（其余 4 个工具模块未被误伤）；
3. 顺手清掉 2 处**未使用的工具导入**：`controller/commonController.js`（`postRequest, getRequest`）、`components/uni-tabBar/tabBar.vue`（`getRequest`）；
4. 新增 **`scripts/check-helper-imports.js`** 做"漏 import"静态兜底 —— 这类问题**不会构建失败**（未声明标识符会被当作全局变量查找），只会在用户点击时抛 `xxx is not defined`。规则：脚本区出现"裸调用 `name(`"且该文件既未 `import` 该名字、也无本地定义（含 `export function` 形式）即报错，注释行豁免。

### 18.5 验证结果

| 验收项 | 结果 |
|---|---|
| `check-imports.js` / `check-api-constants.js` / `check-handlers.js` | ✅ 0 |
| **`check-helper-imports.js`（新增）** | ✅ 10 个工具函数在全部调用点均已 import（或本地定义） |
| 残留 `this.$<D组>` 调用 | ✅ 0 |
| 自引用 import | ✅ 0 |
| H5 构建 | ✅ DONE（首次因 18.4 的 bug 失败，修复后通过） |
| H5 全库运行期巡检（puppeteer） | ✅ 90 页 **0 个代码级 JS 错误**（仅未登录访问 IM 转发页的业务提示） |
| app-plus 构建 | ✅ DONE |

> 说明：巡检只能覆盖"进页面即触发"的调用（D 组绝大多数在 `onLoad`/`onCreated`/`onShow` 中）；表单提交等**交互后**才触发的路径由 `check-helper-imports.js` 静态保证，真机阶段（§16.3）再实测。

### 18.6 收敛后的入口

`main.js` 全局挂载只剩 7 项：`$goodsImgMt`、`$back`、`$showToast`、`$uploadFile`、`$formatNumberMath`、`$limitNum`、`$getLocalTime`（全部是模板里必须直接调用的展示型纯函数）。`main.js` 保持 57 行、无平台分支、无副作用。

---

## 19. 补充修复：空图片地址拼 `?x-oss-process=` 导致的伪请求

### 19.1 现象

dev 控制台报：

```
[plugin:vite:import-analysis] Failed to resolve import "../../api" from
".../pages/home/home.vue?x-oss-process=image/resize,h_920". Does the file exist?
```

**注意报错里的 `../../api` 是被牵连的**（该导入在正常构建/运行下都能解析）——真正的问题是**请求 URL 本身**：
`pages/home/home.vue?x-oss-process=…` 是一个"模块请求"形态的 URL，Vite 于是去转译 `home.vue`，其 import 解析自然报错。

### 19.2 根因

历史写法把 OSS 处理参数**无条件**拼在图片地址后面：

```js
backgroundImage: 'url(' + swiper.title_img.url + '?x-oss-process=image/resize,h_920)'
```

当 `title_img.url` 为空（接口未返回图 / 占位数据）时，得到的是**只有 query 的相对地址** `?x-oss-process=image/resize,h_920`；浏览器按"相对当前文档"解析 → 请求打到当前页路径 `/pages/home/home?x-oss-process=…`：

- Vue2/webpack dev：被 dev-server 的 history fallback 兜成 `index.html`，**静默 200**（所以历史上没人注意）；
- Vue3/Vite dev：走 transform 中间件 → 当成模块转译 → `Failed to resolve import` + 500。

**属既有缺陷，非本次迁移引入**——只是 Vite 把它从"静默"变成"报错"。

### 19.3 修复（9 处，全部为空值兜底，行为不变）

| 文件:行 | 原写法 | 改法 |
|---|---|---|
| `pages/home/home.vue:43` | `url( + url + '?x-oss-process=h_920)'` | 空值 → `''`（ternary） |
| `pages/assess/mescroll.vue:28` | `backgroundImage` 同上 | 同上 |
| `pages/assess/mescroll.vue:158` | `img_arr.push(url + '?...')` | 加 `if (item.image && item.image.url)` |
| `pages/mall/productDetails.vue:46` | `item.url.url + '?...'` | 空值 → `''` |
| `pages/mall/productDetails.vue:205` | `itemm.image.url + '?...'` | 空值 → `''` |
| `pages/mall/productDetails.vue:268 / 270` | 两处嵌套三元 + 拼接（同一基底表达式） | **抽成 `shopImg(spec)` 方法**（`:src="shopImg('l_200')"` / `checkImage([{ image: { url: shopImg('l_400') } }])`） |
| `pages/mall/productDetails.vue:1131` | `img_arr.push(...)` | 加空值判断 |

> `utils/imageMgt.js`（全局 `$goodsImgMt`，被 26 处模板调用）**本来就有兜底**（空则回退 `/static/icon/error.png`），无需改动。

### 19.4 同类写法排查

全库扫 `x-oss-process`（10 处）与 `+ '...?...'` 拼接：

- `x-oss-process` 一族：**已全部兜底**；
- 另一处 `pages/my/distributor/examResult.vue:226`：`(r.data.data.h5_register || '') + '?code=' + this.code` 也是"裸 query"形态，但它产出的是**分享链接**（不是资源请求，不会触发本次报错），且空值时链接本身即无效（属数据问题）→ **本次不改**，如需一并兜底请告知。

### 19.5 验证状态

- 代码改动已静态复核（三处模板表达式 + `shopImg` 方法语法正常）；
- `x-oss-process` 全量复查：无未兜底拼接；
- **待运行验证**：dev 下访问 `/pages/home/home` 应不再出现 `Failed to resolve import` 与 `?x-oss-process=…` 请求；H5 构建回归。

---

## 20. 补充修复：nvue 后代选择器（通话页按钮文字样式一直未生效）

### 20.1 现象

每次 **app 端构建**都会输出：

```
[plugin:vite:nvue-css] ERROR: Selector `.ctrl-circle uni-text` is not supported. nvue only support classname selector
[plugin:vite:nvue-css] ERROR: Selector `.hangup-btn uni-text` is not supported...
[plugin:vite:nvue-css] ERROR: Selector `.ring-btn uni-text` is not supported...
TrtcCloud/lib/TrtcCloudImpl.js (5:17): Error when using sourcemap for reporting an error: Can't resolve original location of error.
TrtcCloud/lib/TrtcCloudImpl.js (5:25): Error using sourcemap ...
```

### 20.2 那两行 `TrtcCloudImpl.js (5:17/5:25)` 是什么

> ⚠️ **本节已更正**：初版判断为"报告 nvue 样式错误时 sourcemap 反查失败"。**经用户实际构建日志证伪**——按 §20.4 修掉那 3 条 nvue 选择器 ERROR 后，这两行**依旧出现**，说明与 CSS 报错无关。

现在的正确结论：

- 来自 **app 端构建的 nvue(weex) 那一遍**编译（`build.js` 的 `buildByVite({ nvue: true })`）。**H5 构建没有这一遍，所以从来没有过这两行**；
- 触发文件是 `TrtcCloud/lib/TrtcCloudImpl.js` —— 它是全项目**唯一**含 TypeScript 降级 helper `__awaiter` 与顶层 `this`（`var __awaiter = (this && this.__awaiter) || ...`）的文件（已全库 grep 确认：只有它命中）。weex/nvue 转换链对该写法不干净，报了个诊断问题；
- Rollup 报告该问题时想通过 sourcemap 反查原始位置，而这个 vendored 生成产物**没有可用的 sourcemap 链**（`lib/` 下无 `.map`、文件内也无 `sourceMappingURL`）→ 补了这两行"位置解析失败"说明；
- **不致命、不影响产物**：构建照常 `DONE`，wgt 正常产出，真机行为无变化。

**处理建议：保持现状（不管）**。要彻底消除只能改这个 vendored 文件（把 `__awaiter` 降级产物换回原生 `async/await`，仓库里没有对应 `.ts` 源码）或把它移出 nvue 编译图，收益（少两行日志）与风险不匹配。

### 20.3 根因与"是否本次迁移引入"

`pages/im/call/call-video.nvue` 里写了 3 条**后代选择器**（`text` 被编译器归一化为 `uni-text`）：

```less
.ctrl-circle text { color: #ffffff; font-size: 24rpx; text-align: center; }
.hangup-btn  text { color: #ffffff; font-size: 32rpx; font-weight: 600; }
.ring-btn    text { color: #ffffff; font-size: 30rpx; font-weight: 600; }
```

nvue（weex）**只支持 class 选择器**，这 3 条被丢弃 → 按钮里的文字颜色/字号/字重一直没生效。

**结论：不是本次迁移引入的**（两条证据）：

| 证据 | 说明 |
|---|---|
| 限制本身两套编译器都有 | "only support classname selector" 同时存在于 HBuilderX 的 Vue2 编译器（`vue-cli-plugin-hbuilderx/packages/weex-styler`）与 Vue3 编译器（`uni-nvue-styler`） |
| 历史产物对照 | 取升级前 Vue2 的 `unpackage/release/b1.2.76.wgt` 里的 `pages/im/call/call-video.js`，与升级后的 Vue3 产物对比：`hangup-btn text` 匹配数**都是 0** → 这 3 条规则在升级前后**都没生效** |

差别只是：**Vue2 静默丢弃 → Vue3 以 ERROR 打印**（问题被显性化）。

### 20.4 修复（按确认采用"改为 class 选择器"方案）

| 位置 | 改动 |
|---|---|
| 模板 9 处 `<text>` | 加上 class：`ctrl-circle-text`（5 处）、`hangup-btn-text`（2 处）、`ring-btn-text`（2 处） |
| 样式 3 条 | `.ctrl-circle text` → `.ctrl-circle-text`；`.hangup-btn text` → `.hangup-btn-text`；`.ring-btn text` → `.ring-btn-text`（样式值不变） |

**预期效果**：通话页 4 个控制圆钮（静音/免提/摄像/翻转/收起）与挂断、接听按钮内的文字，按设计显示为**白字**（24/30/32rpx，后两者 600 字重）；同时上面 3 条 nvue ERROR 与 2 行 sourcemap 提示**一并消失**（触发源已不存在）。

**回归面**：仅 `pages/im/call/call-video.nvue`；全库其它 nvue（`TrtcCloud/view/TrtcRemoteView.nvue`、`TrtcLocalView.nvue`）已排查，无同类选择器。

### 20.5 验证状态

- ✅ 源码已复核：9 处 class + 3 条 class 选择器，出现次数自校验通过（6/3/3）；
- ✅ **构建已由用户实测**（`npm run pack:wgt`）：日志中 3 条 `nvue only support classname selector` ERROR **已消失**；`TrtcCloudImpl.js (5:17/5:25)` 两行**仍在**（据此更正了 §20.2 的结论）；
- ⏸ **真机观感确认**：这是**可见的样式变化**（文字由默认色变为白色加粗），建议真机进通话页看一眼（呼入中 / 通话中两种态）。

---

## 21. 补充修复：app 构建版本号被自增两次（+2）

### 21.1 现象

一次 `npm run pack:wgt`（或任意 app 端生产构建）日志里出现**两条**自增：

```
[bump] env=beta 版本已递增: 1.2.90(10290) -> 1.2.91(10291)
...编译...
[bump] env=beta 版本已递增: 1.2.91(10291) -> 1.2.92(10292)
```

### 21.2 根因（静态取证，非猜测）

1. `@dcloudio/vite-plugin-uni/dist/cli/build.js` 对 app 平台会跑**两遍 Vite 构建**：
   - `buildByVite({ nvueAppService: true, nvue: true, ... })`（第 122 行附近）
   - `buildByVite({ nvue: true, ... })`（第 127 行附近）
2. 每遍构建都会**重新加载 `vite.config.js`**；而 Vite 加载配置的方式是「把配置打包成临时文件再 import」→ **模块级变量不会跨实例保留**。
3. P1 把版本自增放在配置文件的**顶层副作用**里（`execFileSync(bump-version.js)`），于是两遍各执行一次 → **+2**。

> 这也解释了为什么 §16.5.6 里几次构建出现"跳号"（1.2.84 → 1.2.86、1.2.86 → 1.2.88）：每次实际自增了两次。

### 21.3 修复

`vite.config.js` 改用 **进程级标记**（两遍构建在同一进程内串行执行，`globalThis` 共享）：

```js
const BUMP_FLAG = '__YK_VERSION_BUMPED_ENV__'
if (process.env.NODE_ENV === 'production' && IS_APP && globalThis[BUMP_FLAG] !== envName) {
  execFileSync(process.execPath, [... 'bump-version.js', envName], { stdio: 'inherit' })
  globalThis[BUMP_FLAG] = envName
}
```

- 只自增一次；**按环境分别记账**（万一将来同进程内切换环境构建，仍会各自自增）；
- 自增成功后才置位，失败下轮仍会重试；
- `manifest.json` 的同步改写（配置第 3 步）保持不变——它本身幂等，两遍执行结果一致。

**验证**：语法检查通过；守卫逻辑模拟「3 次配置加载 → 自增 1 次」✓。集成验证见 21.5。

### 21.4 版本号处置：**不要回滚**

本次已消耗的版本号与产物：

| 项 | 值 |
|---|---|
| 用户那次构建产出 | `unpackage/release/b1.2.92.wgt` |
| `config/.env.beta.json` / `manifest.json` 当前 | `1.2.93(10293)` |
| 下一次构建应为 | `1.2.94`（单次自增） |

若把配置回滚到 1.2.92，下一次构建又会产出 1.2.92 → **与已发出的 wgt 撞号**，会导致 wgt 热更新判定失效（服务端/客户端比较版本号）。因此**保持 1.2.93 不动**。

### 21.5 验证状态

- ✅ `vite.config.js` 语法通过；守卫逻辑自测通过；
- ⏸ **待一次 app 构建确认**：日志中应只剩**一条** `[bump] ... 1.2.93 -> 1.2.94`，产物 `unpackage/release/b1.2.94.wgt`；
- ⏸ wgt 覆盖更新验证（把 `b1.2.94.wgt` 推到已装 1.2.92/1.2.93 的包上，应提示可更新）。

---

## 22. 根因修复：App 端启动白屏 —— 编译器把 uni 的包装工厂"改写"到了注释里

### 22.1 现象与排查过程（真机 HBuilderX 自定义基座）

| 轮次 | 手段 | 结论 |
|---|---|---|
| 1 | HBuilderX 控制台 | 只有 vue-i18n 警告 + `当前语言`，**无报错、无 `App Launch`**，控制台"静默" |
| 2 | logcat / 视图层级 / `dcCrashDump` / 设备资源核对 | 进程存活、无原生崩溃、资源完整（23 文件 + 27 页面 chunk 与本地一致）、设备 `manifest.json` = `control: uni-v3`；**视图层级只有 `__uniapp__service`、没有页面 WebView** |
| 3 | `main.js` 加启动埋点（`[boot] 0~10` + 心跳 + `P1~P4` 状态探测） | import 链 ✓、`createSSRApp` ✓、`use(store/i18n)` ✓、`app.mount("#app")` ✓ 且成功返回、**JS 线程连续存活 12s**；但 `__uniConfig.ready=false`、`getApp()` → `undefined`、框架自身打印 `[warn]: getApp() failed`、**`App.vue` 的 `onLaunch` 从未触发** |
| 4 | 重建自定义基座（排除基座版本） | 现象完全一致 → 基座无关 |
| 5 | 顺着运行时源码定位 | `uni-app-plus/dist/uni.runtime.esm.js` 的 `initAppLaunch()` 才会调 `onLaunch`，其最后一行才置 `__uniConfig.ready = true`；`registerApp` 由**原生层**通过 `__registerApp` 桥接点调用 —— 说明**原生层从未拿到 app 实例** |
| 6 | 查编译器生成 boot 代码的模板 | **找到真凶**（见 22.2） |

### 22.2 根因

`@dcloudio/uni-app-vite/dist/vue/plugins/mainJs.js:26`（H5 是 `uni-h5-vite/dist/plugins/mainJs.js:40`，同一份逻辑）：

```js
code = code.replace('createSSRApp', 'createVueApp as createSSRApp')
```

- `createVueApp` 是 **uni 的包装工厂**：它把 app 注册进 uni 运行时（`mountPage` 页面挂载、`onLaunch/onShow` 派发、页面栈、原生桥接）。
- `String.replace` 传**字符串**模式时**只替换第一个匹配**。
- 而 P2 重写的 `main.js` **第 1 行注释**里就写了 `createSSRApp`：

  ```js
  // uni-app Vue3 入口（标准形态：createSSRApp + export function createApp）
  ```

  → 改写**落在注释上**，真正的 `import { createSSRApp } from 'vue'` **原封不动** → App 端用的是 **Vue 原生工厂**，完全绕过 uni 集成层 → 运行时拿不到 app → 不注册、不建页 → **白屏**。

设备 bundle 实证（修复前）：`createVueApp` **0 处**、`vue.createSSRApp(App)` 为实际调用点；修复后 App 产物 `createVueApp` **1 处** ✓

> 同一个隐患**在 H5 端一直存在**，只是 H5 的页面渲染由 `@dcloudio/uni-h5` 插件驱动（boot 末行 `createApp().app.use(__plugin).mount("#app")`），不依赖该包装工厂，所以 90 页巡检一直全绿、问题被掩盖。修复后 H5 也会改走 uni 包装工厂 → **必须回归验证 H5**。

### 22.3 修复

1. `main.js`：**注释中不再出现该工厂名**，并把它**放在注释之后的第一行代码**（保证"第一个匹配"永远是真正的 import）；
2. 在 `main.js` 顶部把这条约束写成注释（含故障现象与排查结论），防止后人再往注释里加同名文本；
3. 清理全部临时启动埋点（`[boot] 0~10` / `P1~P4` / 心跳 / `mount` 拦截）。

### 22.4 教训（可复用到其它 uni-app Vue3 项目）

- uni-app 编译器对 `main.js` 的改写是**朴素字符串替换**，任何在 `main.js` 注释/字符串里出现 `createSSRApp` 的文本都可能劫持这次改写；
- 症状极具迷惑性：**无任何报错、JS 线程健康、控制台安静**，只有"App 启动了却什么都不显示"；
- 排查这类"静默失败"最有效的手段是**在 `main.js` 里加分段埋点 + 状态探测**（本次 3 轮就把范围从"整个启动流程"收敛到"框架注册握手"），配合设备侧（`adb logcat` / 视图层级 / 资源比对）交叉验证；
- 换端排查务必先**核对产物**：同一份源码在 H5 正常、App 白屏时，直接 `adb pull` 设备上的 `app-service.js` 数一下 `createVueApp` 出现几次，比读任何文档都快。

### 22.5 验证状态

| 项 | 结果 |
|---|---|
| App 产物 `createVueApp` 计数 | 修复前 **0** → 修复后 **1** ✅ |
| app-plus 构建 | ✅ DONE Build complete. |
| **真机（HBuilderX 自定义基座，Android）** | ✅ **白屏已解决，App 正常启动**（2026-10-06 21:3x） |
| 自定义基座重建后是否仍白屏 | ✅ 不再白屏（基座版本不匹配这一假设已被证伪并排除） |
| H5 构建 | ✅ DONE |
| **H5 全库运行期巡检（90 页）** | ✅ **0 个代码级 JS 错误**（唯一一条为未登录访问 IM 转发页的业务提示）—— 证明"改走 uni 包装工厂"后 H5 无回归 |
| 四项静态校验 | ✅ `check-imports` / `check-api-constants` / `check-handlers` / `check-helper-imports` 全绿 |
| 调试痕迹清理 | ✅ `main.js` 恢复为 61 行干净版（无 `[boot]`/心跳/状态探测）；设备侧 `_probe.txt`/`_hb.txt` 已删；本机临时脚本与日志已清空 |

> ⚠️ 修复前构建的离线壳 APK（`unpackage/release/apk/yk_vue3_beta_1.2.84_debug.apk`）与 wgt **已失效**（含被劫持的 boot），需重新构建后再做真机冒烟。

---

## 23. Vue3 冗余文件清理（2026-10-06）

### 23.1 删除的源码/配置文件

| # | 文件 | 判定依据 | 备注 |
|---|---|---|---|
| 1 | **`vue.config.js`** | 职责已被 `vite.config.js` 完整接管（manifest 改写、环境注入、版本自增、devServer 代理） | ⚠ **不只是冗余，还有害**：① 它 `require('./config/.env')`，而该文件 P1 已迁为 `.env.<env>.json` → 一旦被任何工具加载就抛错；② 它会改写**源** `manifest.json`；③ 它的存在可能让 HBuilderX 把项目误判为 vue-cli 工程 |
| 2 | `h5check.js`、`h5check_noproxy.js` | 一次性 puppeteer 调试脚本（硬编码 Chrome 路径），能力已被 `scripts/check-runtime.js` 覆盖 | `vite.config.js` 中引用它的注释同步更新 |
| 3 | `design/` | 空目录（0 文件、0 引用） | — |
| 4 | `uni_modules/uni-data-select/`（4 文件） | 全库 0 引用（含 `pages.json` / `manifest.json` / `*.scss` 均无命中） | 另 3 个 uni_modules 均在用：`mescroll-uni`(33 文件) / `mp-html`(8) / `colorful-uni-perm`(4) |

### 23.2 归位（非删除）

`api_docs.json`（42 KB，退货相关 swagger）→ **`doc/api_docs.json`**（§12.4-W3 原计划"归位 `doc/`"）。

### 23.3 清理的失效产物（`unpackage/`，均 gitignore）

| 对象 | 判定 |
|---|---|
| `release/apk/yk_vue3_beta_1.2.84_debug.apk`（58.7 MB） | **含白屏 bug 的修复前包**，留着会被误装 → 删 |
| `dist/build/mp-weixin/`（3.4 M）、`dist/build/web/`（7.4 M） | Vue2 时代旧平台产物，本项目只出 H5 + App → 删 |
| `debug/`（168 M） | 旧调试器资源，可再生 → 删（顺带把数据卷从 95% 降到 94%） |

> 保留：`nativeplugins/`（105 MB，被 `manifest.json` 的 `nativePlugins` 引用，TRTC + keep-alive 原生插件）、`dist/build/app-plus`（当前产物）、`cache/`（编译缓存）、团队历史 wgt/apk（Aug–Sep）。

### 23.4 差点误删的三个文件（记录以免后续误删）

| 文件 | 为什么必须保留 |
|---|---|
| `androidPrivacy.json`（940 B） | DCloud **自动读取**的 App 隐私弹窗模板（`"prompt": "template"`，含《服务协议》《隐私政策》链接）。**不在 `manifest.json` 里引用**，grep 全库 0 命中属正常，删掉会导致隐私弹窗消失 |
| `nativeplugins/` | manifest.json → `app-plus.nativePlugins` 引用；丢了自定义基座就没有 TRTC / keep-alive |
| `index.html` | Vue3 **Vite H5 入口模板**（`<div id="app"><!--app-html--></div>` + `<script type="module" src="/main.js">`）。Vue2 版是 `src="/app.js"`，现在这个才是正确的，勿删 |

### 23.5 顺带收口的工程卫生（§12.4 R5）

- **W2**：`.gitignore` 增 `/.trae/`、`/.codebuddy/`；`git rm -r --cached .trae`（本地文件保留）。
- **W4**：包管理器统一为 **npm**（仓库入库的是 `package-lock.json`，`yarn.lock` 被 gitignore）→ README 的 `yarn install` 改为 `npm install`，并注明"依赖只有 3 个运行时 + 1 个开发依赖，**不要**再装 `vue`/`vuex`/`vue-i18n`/`@dcloudio/*`"。
- **过期注释**：`scripts/uni.sh`、`scripts/pack-app.sh`、`scripts/pack-wgt.sh` 中"版本自增由 `vue.config.js` 执行""`config/.env.js` 在 Node 端读取"等 4 处已改为 `vite.config.js` / 构建期 `__ENV__` 注入的正确描述。

### 23.6 删除 `vue.config.js` 后的验证（关键：manifest 注入不能丢）

| 验证项 | 方法 | 结果 |
|---|---|---|
| manifest 注入仍生效 | 用 `pre` 环境跑 app 构建（鉴别性测试：与构建前残留的 beta 值不同） | ✅ `name=仙喜辣木茯茶pre`、`appid=__UNI__00384D1`、`description=com.xianxifutea.pre`、`appkey` 同步、版本 `1.0.0→1.0.1`（**+1，守卫有效**） |
| 构建后恢复 beta | 跑 `build h5 beta`（H5 不触发版本自增） | ✅ 回到 `圆康beta / 1.2.81 / __UNI__9EEF991 / com.ykbeta.mall` |
| 产物框架 | 读 `dist/build/app-plus/manifest.json` | ✅ `plus["uni-app"].control = "uni-v3"` |
| 白屏修复在产物里 | `grep -c createVueApp dist/build/app-plus/app-service.js` | ✅ **1**（`app-service.js` 1,427,076 B） |
| 四项静态校验 | `check-imports` / `check-api-constants` / `check-handlers` / `check-helper-imports` | ✅ 全绿 |
| H5 构建 + 全库巡检 | `build h5 beta` + `check-runtime.js 100` | ✅ DONE；90 页 **0 个代码级 JS 错误** |
| 脚本语法 | `bash -n` × 3 | ✅ 通过 |

---

## 24. 版本号递增策略收敛（2026-10-07）

**约定**：`dev` / `build` **一律不递增**；只有 **pack 脚本**（`pack:app`、`pack:wgt`）与 **HBuilderX 图形界面「发行」** 才递增。

### 24.1 改动前的问题

| 问题 | 现象 |
|---|---|
| 判定条件过宽 | 原条件是 `NODE_ENV === 'production' && IS_APP`，于是 `bash scripts/uni.sh build app beta` 也会 +1 —— 只是"生成资源"却消耗了版本号，多轮验证会白发版本 |
| 云打包根本不递增 | `pack-app.sh` 的 cloud 模式**不在本地编译**（直接把本地工程提交 DCloud 服务器），`vite.config.js` 从不执行 → 云打包的版本号永远停在最后一次本地构建的值 |
| 云打包还会带上旧环境 | 同上，上传的 `manifest.json` 若是上一次构建的残留，就会出现"打 prod 包却带着 beta 的 appid / 名称 / 版本" |

### 24.2 实现

新增 **`YK_BUMP` 显式标记**，判定集中在 `vite.config.js` §2：

```
YK_BUMP=1        → 递增        （pack-app.sh / pack-wgt.sh 显式导出）
YK_BUMP=0        → 绝不递增     （uni.sh 的 dev 与 build 都导出）
YK_BUMP 未设置    → 兜底：production + app 才递增（= HBuilderX「发行」；「运行」是 development，天然不递增）
```

同时把 manifest 改写逻辑从 `vite.config.js` 抽成独立模块 **`scripts/sync-manifest.js`**（CJS，可 `node scripts/sync-manifest.js <env>` 单独执行），成为单一来源：
- 本地构建 → 由 `vite.config.js` import 调用；
- **云打包 → 由 `pack-app.sh` 在提交任务前显式调用**（含 `bump-version.js`），且放在参数校验之后，校验失败不白耗版本号。

> ⚠️ 踩坑：`sync-manifest.js` **不能带 shebang**。`vite.config.js` 会 import 它，Vite 加载配置时把 CJS 内容内联进临时模块，`#!/usr/bin/env node` 会落到表达式中间，报 `Syntax error "!"`（2026-10-07 实测）。

### 24.3 验证

| 场景 | 命令 | 期望 | 结果 |
|---|---|---|---|
| `build app` 不递增 | `bash scripts/uni.sh build app beta` | 版本不动 | ✅ `1.2.84` → `1.2.84`（改动前会变 `1.2.85`） |
| manifest 仍按环境同步 | 同上 | manifest = beta | ✅ `圆康beta / 1.2.84 / __UNI__9EEF991 / appkey 0f4275…` |
| `pack:wgt` 递增 | `bash scripts/pack-wgt.sh beta` | +1 | ✅ `1.2.84` → `1.2.85`，产出 `b1.2.85.wgt` |
| 云打包路径 | `node scripts/bump-version.js pre` + `node scripts/sync-manifest.js pre` | 版本 +1 且 manifest 切 pre | ✅ `1.0.1→1.0.2`，manifest → `仙喜辣木茯茶pre / __UNI__00384D1 / com.xianxifutea.pre`；随后 `sync-manifest.js beta` 还原 |
| GUI 发行 | 判定走兜底分支，条件与改动前一致 | 递增 | 逻辑等价（未在 GUI 内实测；改动前后的兜底条件完全相同） |

> 本轮同时产出了一份带白屏修复的 `p1.2.26.wgt`（00:39，prod）与 `b1.2.85.wgt`（beta），两者 `app-service.js` 内 `createVueApp` 计数均为 1。

---

## 25. 真机反馈：金额输入/计算失效的根因与修复（2026-10-07）

### 25.1 用户反馈的现象

1. **提现界面金额输入不了 —— 输入后被重置清空**；
2. **转账界面输入金额后不自动计算**手续费与应付金额。

用户怀疑是"P8 去掉全局计算"导致。**排查结论：不是全局方法的问题，而是 `e.target.value` 在 Vue3 下取不到值。**

### 25.2 排除"全局方法"嫌疑的三项证据

| 检查 | 方法 | 结果 |
|---|---|---|
| 脚本侧调用 | `grep -rhoE "this\.\\$[a-zA-Z_]+\\("` 全库统计 | 仅剩 Vue 内建（`$emit` 114 / `$nextTick` 90 / `$t` 28 / `$once` 2 / `$forceUpdate` 2）+ 白名单 `$back` 3 处，**无越界调用** |
| 模板侧调用 | 新增临时脚本扫描 147 个 `.vue/.nvue` 的 `<template>` 区域 | **0 处**调用非白名单全局方法 |
| 工具函数是否漏 import | `scripts/check-helper-imports.js`（已扩到 11 个函数） | **0 处**漏 import（`productDetails.vue` 一度疑似漏 `decimals`，实为多行具名导入，非问题） |

### 25.3 真凶：`e.target.value`

uni-app 各端统一把输入值放在 **`event.detail.value`**；而 `event.target` 指向**组件根元素**（`uni-input` 等），它**没有 `.value`**。Vue2 时代 H5 下 target 恰好是内部原生 input，`e.target.value` "看起来能用"；Vue3 下恒为 `undefined`：

| 页面 | 失效代码 | 后果 |
|---|---|---|
| `pages/withdrawal/index.vue` `flnum` | `$nextTick(() => doall(e.target.value))` | `doall(undefined)` 走 else 分支 → `this.amount = ""` → **输入被清空**（现象 1） |
| `pages/transfer/index.vue` `oninput` | `decimals((e.target.value).replace(...))` | `undefined.replace` **抛异常**，后续手续费/应付计算整段不执行（现象 2） |
| `pages/recharge/recharge.vue` `flNum` | `if (e.target.value) {...}` | 条件恒假 → **充值金额输入完全无效** |
| `pages/mall/shopCar/shopCar.vue` `inpUpdate` | `parseInt(event.target.value)` | 得到 `NaN` → **购物车数量校验与更新失效** |

**天然对照实验**（最能说明问题）：同一批页面里，凡是用 `e.detail.value` 的**都正常** —— 商品详情数量（`productDetails.vue:910`）、地址新增/修改（`address/add.vue:163`、`update.vue:192`）、搜索（`mall/sort/search.vue:62`）；而用户报错的 4 个页面恰好全是 `e.target.value`。

> 说明：用户点名的 **确认订单**（`pages/mall/order.vue`）与**收银台**（`pages/payment/payment.vue`）经查**无此问题**：前者 `decimals/getHtml` 已 import 且计算发生在脚本侧；后者是索引式选择（`@click="selectMain(item)"`，不读事件对象）+ 纯 `parseFloat/Math.min` 计算。

### 25.4 修复

在 `utils/restrictor.js` 新增 **`getEventValue(e, fallback = '')`**：优先 `e.detail.value`，回退 `e.target.value`，都没有则返回兜底值。4 个文件原本就已 import 该模块，故改动极小、不引入新依赖。

两个附带修正：
- 提现/转账原本在 **`$nextTick` 里**读 `e.target.value`（异步读 DOM），现改为 **handler 内同步取出**再进 `$nextTick` —— 顺带消除一个潜在的值过期问题；
- 对 `type="number"` 输入统一 `String(val)` 包裹再 `.replace()`，避免某些端回传数字导致 `replace is not a function`；
- 顺手删除提现页 `switchChange` 里遗留的 `console.log(e.target.value)` 调试输出。

**防御措施**：`e.target.value` 已写入 README「禁止清单」；`getEventValue` 已加入 `scripts/check-helper-imports.js` 的校验清单（合计 11 个函数）。

### 25.5 验证与待复测

| 项 | 结果 |
|---|---|
| 全库 `e.target.*` 扫描 | 仅剩 `e.target.dataset`（uni-app 合法）与 `e.target.result`（FileReader），**业务取值 9 处已全部改完** |
| `$refs.x.value`（另一类 Vue3 破坏点） | 0 处 |
| `.sync` / `filters` / `.native` 残留 | 0 处 |
| 四项静态校验 | ✅ 全绿（helper 校验已覆盖 `getEventValue`） |
| H5 构建 | ✅ DONE Build complete. |
| H5 全库巡检（90 页 × 2 轮） | ✅ 稳定 1 条（未登录访问 IM 转发页的业务提示），**无代码级错误** |
| **真机复测（待用户确认）** | ⬜ 提现输入、转账自动计算、充值金额、购物车数量 —— 请在真机上按这 4 项复测 |

---

## 26. manifest 回写门槛：消除「打包被并发构建污染」（2026-10-07）

### 26.1 事故与溯源

**现象**：`npm run pack:wgt -- prod` 打出 `p1.2.27.wgt`，**包内却是 beta 的 `1.2.84`**（`name=圆康beta`、`description=com.ykbeta.mall`），且该包被上传到 `2601_app/`（prod 路径）。

**溯源结论：不是 Vue3 新引入的缺陷**，Vue2 就存在同样的机制：

| | Vue2（`74623a4`） | 现在 |
|---|---|---|
| 谁回写根 manifest | `vue.config.js` 的 `replaceManifest(...)` | `vite.config.js` → `scripts/sync-manifest.js` |
| 打包如何取版本号命名 | `pack-wgt.sh:107` 读根 `manifest.json` | `pack-wgt.sh:88` 读根 `manifest.json`（同） |
| dev/运行 是否回写 | 是 | 曾是（本次改为否） |

**历史产物审计（19 份 wgt 全部解包比对文件名前缀与包内身份）**：Vue2 时期 `b1.2.68~b1.2.76`、`p1.2.23~p1.2.25` 共 13 份**全部一致**；Vue3 时期仅 **1 份错位**（`p1.2.27.wgt`）→ 该 bug 在 Vue2 是「未触发」，不是「不存在」。

**触发条件**：根 `manifest.json` 是**唯一**被所有构建共享的可变文件（产物目录本身分离：dev→`dist/dev`、build→`dist/build`）；当 HBuilderX「运行到模拟器」+ `dev h5` 与 `pack:wgt prod` 同时在跑，文件名与产物 manifest 在**不同时刻**读到同一份文件、被第三方翻转 → 名字（prod 1.2.27）与内容（beta 1.2.84）双错。

### 26.2 处置

`vite.config.js` §3 的 manifest 回写加门槛 **`NODE_ENV === 'production'`**，与「运行/发行」语义天然对齐（dev 与 HBX 运行都是 development；build/pack/GUI 发行都是 production；cloud 打包本地不编译，由 `pack-app.sh` 显式调用 `sync-manifest.js`，不受门槛影响）。

> 曾评估「打包前检测并发编译进程并拒绝」与「产物自证/校验脚本」两条方案，按业务决定**不做校验脚本**；改为从源头消除竞争（dev/运行 不回写），因此 `dev h5` 回归可与打包**并行**进行，无需互斥。

### 26.3 验证（全程 `dev h5` 并行运行，即过去的事故场景）

| 验证项 | 结果 |
|---|---|
| `dev h5 beta` 启动后根 manifest | ✅ **完全未变**（mtime/md5/内容一致，未由 prod 被改成 beta） |
| `build h5 beta`（dev 并行） | ✅ DONE；manifest 正确写为 `圆康beta / 1.2.84` |
| `build app beta`（dev 并行） | ✅ DONE；产物 `control=uni-v3`、`name=圆康beta`；manifest 正确 |
| `pack:app` cloud 路径 | ✅ 逻辑不受门槛影响（脚本显式调 `sync-manifest.js`） |

**已确认的代价（不修，写入 README）**：dev/运行 的产物沿用上次生产构建的身份（「关于我们」页版本号、H5 标题）；残余风险为「不要并行跑两个不同环境的生产构建」。

---

## 附录 A：实测记录（Vue3 链路可行性验证）

用最小 uni-app 工程（`/tmp/uni3test`，`manifest.json` 含 `"vueVersion":"3"`，`main.js` 用 `createSSRApp` + `vuex createStore` + `vue-i18n createI18n(legacy:false, globalInjection:true)`，并**故意在项目 `node_modules` 放置假的 Vue2 包**）验证：

```bash
cd /Applications/HBuilderX.app/Contents/HBuilderX/plugins/uniapp-cli-vite
UNI_INPUT_DIR=/tmp/uni3test UNI_OUTPUT_DIR=.../dist/build/h5 UNI_PLATFORM=h5 \
UNI_HBUILDERX_PLUGINS=/Applications/HBuilderX.app/Contents/HBuilderX/plugins \
HX_APP_ROOT=/Applications/HBuilderX.app/Contents/HBuilderX NODE_ENV=production APP_ENV=beta \
node node_modules/@dcloudio/vite-plugin-uni/bin/uni.js build -p h5
# → 编译器版本：5.23（vue3）  …  DONE  Build complete.
```

结论：
1. H5 / App 两端编译均 **DONE**，产物未引用到项目 `node_modules` 中的假 Vue2（`vue` 被编译器重定向 / 由原生运行时提供），**证明不需要、也不应引入项目级 Vue3 依赖**。
2. App 产物 `manifest.json` 输出 `"uvue"` 无关项正常，关键字段：
   `"uni-app": { "control": "uni-v3", "vueVersion": "3", "compilerVersion": "5.23" }`。
3. `Android-SDK@5.23` 的 `uniapp-v8-release.aar` 内同时存在
   `assets/uni-jsframework.js`、`assets/uni-jsframework-vue3.js`、`uni-jsframework-vue3-dev.js` → 离线壳**原生侧已支持 Vue3**，无需换 SDK。
4. CLI 调用形式：dev 为 `uni -p <platform>`，build 为 `uni build -p <platform>`（与现脚本 `--build` 不同，需一并改）。
5. 项目 `vite.config.js` 会被优先读取（编译器 `cli/utils.js: resolveConfigFile()` 先找 `UNI_INPUT_DIR/vite.config.*`），因此 manifest 改写/环境注入可平移到项目 `vite.config.js`。
6. `h5.devServer`（含 proxy）在 Vue3 编译器下仍会被解析（`uni-h5-vite/dist/plugin/config.js`）。

### 附录 A.2：内置模块重定向验证（二轮评审）

目的：确认"项目 `node_modules` 里的 vue/vuex/vue-i18n 版本是否会影响编译"。

做法：在最小工程 `/tmp/uni3test/node_modules/` 放置**一调用即抛错的桩包**，且桩包导出可识别标记：

```js
// node_modules/vue/index.js（version 2.7.16）
export const __STUB_VUE2__ = true
export function createSSRApp() { throw new Error('STUB VUE2 USED') }

// node_modules/vuex/index.js（version 3.6.2）
export const __STUB_VUEX3__ = true
export function createStore() { throw new Error('STUB VUEX3 USED') }

// node_modules/vue-i18n/index.js（version 8.28.2）
export const __STUB_I18N8__ = true
export function createI18n() { throw new Error('STUB I18N8 USED') }
```

`main.js` 正常使用 `createSSRApp` + `app.use(createStore(...))` + `app.use(createI18n(...))`，两端分别构建：

```bash
# H5
UNI_INPUT_DIR=/tmp/uni3test UNI_OUTPUT_DIR=/tmp/uni3test/dist/build/h5 UNI_PLATFORM=h5 \
UNI_HBUILDERX_PLUGINS=…/plugins HX_APP_ROOT=… NODE_ENV=production \
node node_modules/@dcloudio/vite-plugin-uni/bin/uni.js build -p h5
# App
… UNI_PLATFORM=app-plus … build -p app-plus
```

结果：

| 检查项 | H5 | app-plus |
|---|---|---|
| 构建结果 | `DONE Build complete.` | `DONE Build complete.` |
| 产物中 `__STUB_VUE2__` / `__STUB_VUEX3__` / `__STUB_I18N8__` | **0 命中** | **0 命中** |
| 产物中出现的实际版本 | `Vuex` / `4.1.0`（内置） | `app-service.js` 内含 `4.1.0`（内置） |
| `manifest.json` | — | `"control":"uni-v3"`、`"vueVersion":"3"`、`"compilerVersion":"5.23"` |

结论：**编译器对 `vue` / `vuex` / `vue-i18n` 做了内置重定向（App 端 `vue-i18n` 进一步强制为定制 runtime），项目侧依赖版本不影响编译产物**；因此"不新增框架依赖 + 移除失效声明"是安全且更清晰的做法。

---

### 附录 A.3：easycom 与 less 注入验证（三轮评审）

工程 `/tmp/uni3t2`：`manifest.json` 带 `"vueVersion":"3"`；`pages.json` 配 `easycom.custom`；项目根含 `vite.config.js`（`uni()` + `css.preprocessorOptions.less.additionalData`）。

```jsonc
// pages.json
{
  "easycom": {
    "autoscan": true,
    "custom": {
      "^nav-bar$": "@/components/uni-nav-bar/uni-nav-bar.vue",   // 目录名 = 文件名
      "^site-header$": "@/components/site-header/index.vue"      // 目录名 ≠ 文件名
    }
  },
  "pages": [{ "path": "pages/index/index" }]
}
```
```js
// vite.config.js
import { defineConfig } from 'vite'
import uni from '@dcloudio/vite-plugin-uni'
export default defineConfig({
  plugins: [uni()],
  css: { preprocessorOptions: { less: { additionalData: '@import "@/styles/vars.less";' } } }
})
```
```vue
<!-- pages/index/index.vue（局部样式不写任何 @import） -->
<template>
  <view class="page">
    <nav-bar><text>slot-content</text></nav-bar>
    <site-header />
    <view class="x">LESS-VAR-TEST</view>
  </view>
</template>
<style lang="less" scoped>.x { color: @brand }</style>
```

结果：

| 检查项 | 期望 | 实际 |
|---|---|---|
| 构建 | `DONE` | ✅ `DONE Build complete.` |
| easycom 规则 1（名实一致） | 组件被打包 | ✅ 产物含 `NB-MARKER` |
| easycom 规则 2（名实不一致） | 组件被打包 | ✅ 产物含 `SITE-HEADER-MARKER` |
| 插槽 | 正常透传 | ✅ 产物含 `slot-content` |
| less 变量注入 | 变量可解析、样式生效 | ✅ 产物 CSS：`.x[data-v-1a696df2]{color:red}`（`@brand:#f00` 被解析/压缩） |
| additionalData 中的 `@/` 别名 | 可解析 | ✅ `@import "@/styles/vars.less"` 成功 |

结论：**O1（easycom 化）与 O12（less 全局注入）均可直接落地**，且 easycom 支持"目录名 ≠ 文件名"的自定义规则，可用于本项目 `nav-bar` / `tabbar` / `status-bar` / `popup` 等既有标签名。

---

## 附录 B：CJS→ESM 待改文件清单（42）

```
api/index.js
api/im.js
common/airport.js
common/graceChecker.js
common/permission.js
common/util.js
config/.build-env.js
config/.env.beta.js
config/.env.js
config/.env.pre.js
config/.env.prod.js
utils/ican-H5Api.js
utils/md5.js
utils/wxqrcode.js
utils/im/adapters/idb.js
utils/im/adapters/schema.js
utils/im/adapters/sqlite.js
utils/im/android-keepalive.js
utils/im/auth.js
utils/im/call-record.js
utils/im/cleanup.js
utils/im/constant.js
utils/im/conversation.js
utils/im/db.js
utils/im/display-name.js
utils/im/download.js
utils/im/emoji.js
utils/im/filePicker.js
utils/im/format.js
utils/im/friend.js
utils/im/group.js
utils/im/message.js
utils/im/net.js
utils/im/preview.js
utils/im/token.js
utils/im/uid.js
utils/im/upload.js
utils/im/user.js
utils/im/ws.js
pages/course/orderDetail.vue        (:147 require)
pages/order/detail.vue              (:360 require)
components/update-panel/update-panel.vue  (:41 require)
components/uni-tabBar/tabBar.vue    (:29 require)
uni_modules/mp-html/.../mp-html.vue (:43 require — 随模块升级处理)
```

---

## 附录 C：`main.js` 改造前后对照（P2 落地参考）

### C.1 改造前（现状，226 行）

```
import App from './App'
import Vue from 'vue'                     ← 改为 createSSRApp
import './uni.promisify.adaptor'          ← 去掉（官方 Vue3 模板不引入，见 §11.1-2）
import store from "./store";
import i18n from "./lang/";
import ... 7 个组件 / net / utils / restrictor / imageMgt / calculate / update
Vue.prototype.$x = x        × 43 项        ← 收敛为 7 项白名单
Vue.component(name, comp)   × 7 项         ← 改为 app.component
App.mpType = 'app'                         ← 删除
const app = new Vue({store,i18n,...App}); app.$mount()   ← 改为 createSSRApp + export createApp
// #ifdef H5  → new Vue(...).$mount() + document.body.appendChild   ← 迁到 float-ball.js + App.onLaunch
// #ifdef APP-PLUS → plus.nativeObj.View 悬浮球                      ← 同上
```

### C.2 改造后（目标）

- `main.js`：见 §4.9.4（标准 `createSSRApp` + `export function createApp()`，约 34 行，**无 `#ifdef`、无 `document`、无 `plus.`、无 `promisify.adaptor`**）。
- `utils/im/call/float-ball.js`（新增）：
  ```js
  import store from '@/store'
  import CallFloatBall from '@/components/im/call-float-ball.vue'

  export function mountFloatBall() {
    // #ifdef H5
    if (typeof document === 'undefined') return
    const el = document.createElement('div')
    document.body.appendChild(el)
    createApp(CallFloatBall).use(store).mount(el)
    return
    // #endif
    // #ifdef APP-PLUS
    // 原 main.js:144-226 的 plus.nativeObj.View 逻辑（render / sync / store.subscribe）
    // #endif
  }
  ```
- `App.vue`：`onLaunch` 内追加 `mountFloatBall()`；`this.$store.*` 改为 `import store from '@/store'` 直引。

### C.3 全局挂载收敛结果一览

| 组别 | 项数 | 处置 |
|---|---|---|
| A 未使用 | 27 | 直接删除挂载（函数本体留在 `utils/*`，按需 import） |
| B 交还框架 | 1 | `$store` → `app.use(store)`；`$t`/`$i18n` 由 `app.use(i18n)` + `globalInjection` 注入（项目本就未挂） |
| C 模板白名单 | 7 | `app.config.globalProperties` 保留：`$back`、`$goodsImgMt`、`$formatNumberMath`、`$limitNum`、`$getLocalTime`、`$uploadFile`、`$showToast` |
| D 仅脚本使用 | 8（另有 `$showToast`、`$uploadFile` 与 C 组交叉，脚本侧同样走 import） | 改为按需 `import`（P8 可选批次，211+ 调用点） |
| 组件注册 | 7 | `app.component` 保持全局注册（uni-app 需要，页面无需 import） |
| **合计** | **43 → 7** | 全局属性 -84%，`main.js` -85% 行数 |
