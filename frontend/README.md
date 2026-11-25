# YK

## 技术栈（Vue3）
| 项 | 说明 |
| --- | --- |
| 框架 | uni-app **Vue3**，编译器使用 HBuilderX 内置的 `plugins/uniapp-cli-vite`（Vite 5 + Rollup），**不再有 webpack / vue.config.js** |
| 状态管理 | Vuex **4** —— 由编译器内置提供，**不要**在 `package.json` 里装 `vue` / `vuex` / `vue-i18n`（装了反而会引入第二份运行时） |
| 国际化 | vue-i18n **9**（`legacy:false` + `globalInjection`），同上由编译器内置提供 |
| 富文本 | `uni_modules/mp-html` **v2.5.2**（Vue3 兼容版；升级方式见下「uni_modules 升级」） |
| 包管理 | npm —— 仓库入库的是 `package-lock.json`（`yarn.lock` 被 gitignore，故以 npm 为准）；仅用于 `puppeteer-core` 等开发依赖，运行时不依赖任何 Vue 生态 npm 包 |

> 升级背景、逐项改造记录与遗留项见 **`doc/Vue3升级方案.md`**。

## Project setup
```
npm install
```

> 依赖只有 3 个运行时包（`crypto-js` / `js-base64` / `trtc-sdk-v5`）与 1 个开发依赖（`puppeteer-core`，仅本仓库校验脚本用）。
> **不要**再装 `vue` / `vuex` / `vue-i18n` / `@dcloudio/*` —— 它们由 HBuilderX 内置的 Vue3 编译器提供，装了会产生第二份运行时。

## 编码规范（Vue3 增量约定）

存量 200+ 个 `.vue` 保持 **Options API** 不动；新代码可按下面约定写，避免把 Vue2 的坑带回来。

**组件引用**：一律用 **easycom 自动扫描**（`components/<name>/<name>.vue`、`uni_modules/<id>/components/...`），模板里直接写标签即可，**不要**再手写 `import` + `components` 注册，也不要往 `main.js` 里加全局组件。

**全局方法白名单（只有这 7 个，且都是模板里必须直接调用的纯函数）**：

`$back`、`$goodsImgMt`、`$formatNumberMath`、`$limitNum`、`$getLocalTime`、`$uploadFile`、`$showToast`

> 其余工具函数一律 `import` 后调用（脚本侧）；**新代码不要新增 `app.config.globalProperties` 挂载**。`$store` / `$t` 分别由 `app.use(store)`、`app.use(i18n)` 自动注入，也不要自己挂。

**禁止清单（Vue2 专有，Vue3 下会静默失效或直接崩）**：

| 禁止 | 改用 |
| --- | --- |
| `this.$set(o, k, v)` / `this.$delete` | `o[k] = v` / `delete o[k]`（Vue3 已全量代理） |
| `beforeDestroy` / `destroyed` | `beforeUnmount` / `unmounted` |
| `slot="name"` | `<template #name>` |
| `.native` / `.sync` / `filters` | 普通属性 / `v-model:xxx` / `computed` 或方法 |
| 同一元素同时写 `v-if` 与 `v-for` | `<template v-for :key>` 包裹，内层再 `v-if` |
| 给事件绑一个**不存在的方法** | Vue3 的 `withModifiers` 在**渲染期**就取值 → 整页白屏（见 `scripts/check-handlers.js`） |
| 模板里写 `uni.xxx()` | `uni` 不在模板作用域内（编译成 `_ctx.uni`），请在 `methods` 中调用 |

**提交前自检（5 个脚本，均可直接 `node scripts/xxx.js`）**：

| 脚本 | 作用 |
| --- | --- |
| `check-imports.js` | 命名导入是否存在（ESM 下不存在的导出会直接构建失败/运行报错） |
| `check-api-constants.js` | 是否引用了 `api/index.js` 里不存在的接口常量 |
| `check-handlers.js` | 模板里是否绑了未定义的事件处理器（上文白屏坑） |
| `check-helper-imports.js` | 工具函数（`getRequest` / `postRequest` / `checkPrivacy` / `decimals` / `getHtml` / `checkUpdate` / `update` / `showUpdateModal` / `showToast` / `uploadFile` / `getEventValue`）是否**漏了 import** —— 漏 import 不会构建失败，只会在点下去时报 `xxx is not defined` |
| `check-runtime.js` | 启动 dev 后按 `pages.json` 逐页跑一遍，收集 console 错误（`node scripts/check-runtime.js 100`） |

**uni_modules 升级（第三方）**：不要原地手改源码。Vue3 布局在 npm 包内是 `dist/uni-app/{components,static}`，可直接覆盖 `uni_modules/<id>/` 对应目录并同步 `package.json` 版本号（`mp-html` 即按此方式 2.1.5 → 2.5.2）。

## HBuilderX 版本
最新版（5.x，支持 `cli launch` 纯 CLI 运行 App 到真机/模拟器，无需打开 IDE）。

## 启动 / 构建 / 打包脚本

统一通过 `scripts/uni.sh`（dev / build）、`scripts/pack-app.sh` 与 `scripts/pack-wgt.sh`（打包）驱动，复用 HBuilderX 内置的 uni CLI（**Vue3 / Vite 版**：`uniapp-cli-vite`）。

命令收敛为 **4 个入口**，运行时**交互选择端与环境**，不再罗列几十条固定命令。

### 入口命令
| npm 命令 | 动作 | 交互内容（数字选择，回车取默认） |
| --- | --- | --- |
| `npm run dev` | 本地开发 / 真机调试（run） | 端：`h5` / `app` / `mp-weixin` → 环境：`beta` / `prod` / `pre`；选 `app` 时进一步选设备运行（真机调试） |
| `npm run build` | 生产构建（build） | 同上；选 `app` 时仅生成离线打包资源，不安装运行 |
| `npm run pack:app` | App 云打包 | 环境：`prod` / `beta` / `pre` → 平台：`android` / `ios` |
| `npm run pack:wgt` | 制作 wgt 热更新包 | 环境：`prod` / `beta` / `pre` |

例：
```
$ npm run dev
请选择运行端:
  1) h5
  2) app
  3) mp-weixin
请选择 [1-3，回车默认 h5]: 2
请选择环境:
  1) beta
  2) prod
  3) pre
请选择 [1-3，回车默认 beta]: 3
▶ 运行: dev | 端: app | 环境: pre

检测到以下可用设备/模拟器:
  1) Android 真机 (abcdefg123)
  2) iOS 模拟器: iPhone 15 Pro Max
  3) 仅编译资源（不运行到设备）
是否运行到设备？[1-3，回车默认仅编译]: 1
▶ 运行 App 到设备: platform=android deviceId=abcdefg123
```

### App 真机调试（npm run dev 选 `app` 时）

`npm run dev` 选 `app` 端且为**交互模式**时，脚本会枚举本机可用设备，可选「运行到设备」（等价于 HBuilderX「运行到手机或模拟器」，用于真机调试）。`npm run build` 选 `app` 仅生成离线打包资源，不安装运行，故不弹此菜单：

- **Android 真机**：通过 `adb devices` 列出已连接且状态为 `device` 的设备；
- **iOS 模拟器**：通过 `xcrun simctl list devices available` 列出已创建的模拟器；
- **iOS 真机**（可选）：若本机装有 `libimobiledevice` 的 `idevice_id`，一并列出。

选中后调用最新版 HBuilderX 自带的 `cli launch`（纯 CLI 模式，无需打开 IDE）：

```shell
# Android
/Applications/HBuilderX.app/Contents/MacOS/cli launch app-android \
  --project <项目绝对路径> --deviceId <安卓序列号>

# iOS 模拟器
/Applications/HBuilderX.app/Contents/MacOS/cli launch app-ios \
  --project <项目绝对路径> --iosTarget simulator --deviceId <模拟器UDID>
```

要点：
- CLI 路径默认 `/Applications/HBuilderX.app/Contents/MacOS/cli`，可用环境变量 `HBUILDERX_CLI` 覆盖。
- 该模式为一次性「编译并安装运行」，**不支持热重载**；需要热重载调试请改用 HBuilderX 图形界面的「运行到手机或模拟器」。
- 若未检测到任何设备/模拟器，脚本会回退为「仅编译资源」（产出 `unpackage/dist/build/app`），不报错。
- 非交互模式（直接传参 `bash scripts/uni.sh dev app prod`）只会编译资源，**不会**自动运行到设备。

### 非交互 / CI 用法（直接传参，跳过菜单）
```bash
bash scripts/uni.sh <dev|build> <端> <环境>
bash scripts/pack-app.sh <环境> <android|ios>
bash scripts/pack-wgt.sh <环境> [导出名]
```
等价 npm 透传：`npm run build -- h5 prod`、`npm run pack:app -- prod android`。

### 进程清理（终止命令时自动杀掉子进程）
所有脚本（`uni.sh` / `pack-app.sh` / `pack-wgt.sh`）都通过 `scripts/_common.sh` 的 `run_tracked` + `trap EXIT/INT/TERM` 把子命令放进**独立进程组**后台运行：
- 你按 `Ctrl+C`、或进程被 `kill` 终止时，脚本退出前对子进程所在进程组发 `SIGINT` 再兜底 `SIGTERM`，**连带杀掉其 fork 的 worker / 派生进程**，不会残留。
- 覆盖场景：`npm run dev`（Vite dev server + HMR）、`npm run build`（Vite 生产构建）、`npm run pack:app`（HBuilderX 云打包 cli，长时间等待服务器编译）、`npm run pack:wgt`（Vite 编译 app 资源 + 自打包 wgt）。
- 因此打包/调试中途退出，无需手动 `pkill node` 或清理残留的 `cli` 进程。

### ⚠️ HBuilderX CLI 的已知限制（`pack:wgt` 不走 `cli publish wgt`）
`cli publish wgt` 依赖 HBuilderX 的「生成本地打包 App 资源」，本项目未走该 GUI 流程（历史上还因 vue-cli 工程结构被拒），因此：
- **`npm run pack:wgt` 不用 `cli publish wgt`**：改用内置 Vite 编译器产出 `unpackage/dist/build/app-plus`，再把该目录整体 zip 成 `.wgt`（wgt 本质即产物目录的压缩包，解压后顶层为 `manifest.json` / `app-service.js` 等，与 HBuilderX GUI 导出的结构一致）。产物落在 `unpackage/release/`，命名 `<环境前缀><versionName>.wgt`（beta→`b`、prod→`p`、pre→`r`，如 `b1.2.82.wgt`）。
- **云打包**（`npm run pack:app -- <env> <platform>`）走 HBuilderX CLI 提交 DCloud；若报「不支持导出本地打包App资源」之类的错误，可先在 HBuilderX 图形界面中打开本项目（让 CLI 识别 workspace）再重试。
- HBuilderX **图形界面**「发行 → 制作 wgt / 原生 App 打包」对本项目始终可用。
- 本地离线壳打包（`pack-app.sh … local`）**不受上述限制**，可完全在命令行完成（见下文「本地离线打包」）。

### 本地离线打包（pack local）与真机调试

除云打包外，支持**本地离线打包**：用 Android 离线 SDK 壳工程直接在本地出 APK（debug 包可 `adb` 安装调试，含 keep-alive/TRTC 原生插件，无需云打包等待）。

```bash
# 完整本地打包（编译 JS → 同步壳工程 → Gradle 出包），版本自动递增
bash scripts/pack-app.sh <env> android local <1|0>
#   <1> → debug 包（可 adb 调试，console 日志输出到 logcat）
#   <0> → release 包（dcloud_control.xml 无 debug/syncDebug，直读 APK 内置资源）
```

产物：`/Users/hozik/workspace/Android-SDK@5.23.82669_20260804/HBuilder-HelloUniApp/dist/app-<debug|release>.apk`

前置（壳工程）：
- 壳工程已集成 keep-alive 原生插件，`app/libs/keep-alive.aar` 为最新编译产物；
- 壳工程 `app/build.gradle` 已补 `okhttp:3.12.12`（keep-alive 插件 `compileOnly` 依赖，由宿主提供，与云打包内置一致）；
- 云打包用**瘦 aar**（仅业务类）；壳工程勿用手工内嵌依赖的**胖 aar**（会被 `build.py` 覆盖成瘦 aar 后缺 okhttp 崩溃）。

### ⚠️ 外部 www 缓存陷阱（真机调试必读）

uni-app 引擎运行时读的是**外部存储** `/storage/emulated/0/Android/data/<pkg>/apps/<appid>/www/`（首次安装时从 APK 解压），**不是** APK 内置 `assets/www`。后果：

- `adb install -r` 覆盖安装**不清外部 www** → 改的 JS / 版本号不生效（一直停留在首次安装那份，曾导致版本号卡 1.1.94、改动全无效）；
- `pm clear` 只清内部数据，也清不掉外部 www；
- **debug 包（`syncDebug=true`）必踩此坑**；**release 包直读 APK 内置资源，无此问题**（云打包/正式包不受影响）。

处理：`adb uninstall` 卸载重装（清外部数据），或手动清空外部 www 后重装/推送。

### 离线 SDK 调试完整流程（Android 壳工程）

本地离线打包 = 用 Android 离线 SDK 壳工程在本地出 APK（含 keep-alive/TRTC 原生插件，无需云打包等待）。调试分两种节奏，先按「改动范围」决定走哪条：

#### A. 仅改 JS / 页面 / 环境配置（最常见，几十秒一轮）—— 推送资源到外部 www

适用前提：**当前装的是一个会读外部 www 的包**（debug 基座，或任何经 wgt 更新过的包）。release 包直读 APK 内置资源，推到外部 www **不生效**（见下方判别法）。

```bash
# ① 编译 app 资源（Vue3/Vite CLI 的平台标识为 app，等价于旧版的 app-plus）
npm run build -- app <env>      # env: beta | prod | pre

# ② 清空并推送外部 www，再重启 app（下面是为本项目填好的默认值，换项目改 pkg / appid / SN）
PKG=com.ykbeta.mall
APPID=__UNI__9EEF991
SN=7e9dd28                           # adb devices 看到的序列号；单设备可省略 -s
SRC=unpackage/dist/build/app-plus
DST=/storage/emulated/0/Android/data/$PKG/apps/$APPID/www
adb -s $SN shell "rm -rf $DST && mkdir -p $DST"
adb -s $SN push "$SRC/." "$DST/"
adb -s $SN shell am force-stop $PKG
adb -s $SN shell am start -n $PKG/io.dcloud.PandoraEntry
```

> 与 HBuilderX 自定义调试基座（GUI + 云端账号，保存即实时同步）同原理的本地版。**改原生插件仍须重编 aar + 重打 APK**，推资源方式对原生无效。

#### B. 改了原生插件（keep-alive / TRTC 等）—— 必须重打 APK

推资源对原生无效，需重编 aar + 重出 APK：

```bash
# ① 重编原生插件 aar（见「原生插件改动流程」），覆盖 web 工程与壳工程两处
# ② 重出包（版本自动递增），再安装
bash scripts/pack-app.sh <env> android local <1|0>
#   <1> → debug 包（读外部 www，之后可继续走 A 快速迭代）
#   <0> → release 包（直读 APK 内置资源，推资源无效）
adb -s $SN install -r /Users/hozik/workspace/Android-SDK@5.23.82669_20260804/HBuilder-HelloUniApp/dist/app-<debug|release>.apk
```

#### 推送后改动不生效？先判别当前包读不读外部 www

- `adb -s $SN shell cat $DST/manifest.json` 看 `versionName` 是否与刚编的一致；
  - **版本号对上了但仍不生效** → 装的是 release 包，直读 APK 内置资源，推了也白推，走 B 重出 debug 包；
  - **版本号对不上** → push 没成功（路径 / SN 错、或多设备串了），重新推。
- 或干脆 `adb -s $SN install -r` 重装一个 debug 包，再走 A。

#### 快速决策表

| 改动范围 | 命令 | 是否重装 |
| --- | --- | --- |
| 仅 JS / Vue 页面 | `npm run build -- app <env>` + 推送（A） | 否 |
| `config/.env.*.json`（环境 / 版本号） | 同上（版本号构建期写死进产物） | 否 |
| `manifest.json` 其他配置 | `build app-plus` 已重新生成，推送即可（A） | 否 |
| 原生插件（keep-alive / TRTC） | 重编 aar + `pack:app local` + `adb install`（B） | 是 |

### 原生插件（KeepAlivePlugin）改动流程

keep-alive 原生插件源码在 `/Users/hozik/workspace/android/KeepAlivePlugin`：

```bash
cd /Users/hozik/workspace/android/KeepAlivePlugin
export JAVA_HOME=/usr/local/Cellar/openjdk@17/17.0.19/libexec/openjdk.jdk/Contents/Home
./gradlew clean assembleRelease --offline -x lint --no-build-cache --rerun-tasks
# 覆盖 web 工程（云打包用）+ 壳工程（本地打包用）两处
cp build/outputs/aar/KeepAlivePlugin-release.aar <web>/nativeplugins/keep-alive/android/keep-alive.aar
cp build/outputs/aar/KeepAlivePlugin-release.aar <壳>/app/libs/keep-alive.aar
```

要点（踩坑记录）：
- **`fireFilePick` 必须用 String 承载 JSON**：uni-app 桥接会把 `JSONObject` 类型参数解析成 `null`（文件选择曾因此"选了提示未选中"），String 参数桥接正常。
- **原生复制文件目标必须是 `_doc` 真实物理目录**（`Android/data/<pkg>/apps/<appid>/doc/im_upload/`），不能用 `getFilesDir()`——否则 JS 端 `_doc/...` 解析不到、`uni.uploadFile` 读不到文件导致 **OSS 上传 400**。
- 改原生后必须重编 aar 覆盖两处 + 重打 APK（推资源方式对原生无效）。

### 自动递增版本号（只在 pack / 发行时）

**只有"打包"动作才递增版本号**，`dev` 与 `build` 一律不动（2026-10-07 起）：

| 入口 | 是否递增 | 实现方式 |
| --- | --- | --- |
| `npm run dev`（H5 / App 真机运行） | ❌ 不递增 | `scripts/uni.sh` 导出 `YK_BUMP=0` |
| `npm run build`（h5 / app 任何平台） | ❌ 不递增 | 同上（`YK_BUMP=0`，**即使 `build app` 也不递增**） |
| `npm run pack:wgt` | ✅ 递增 | `pack-wgt.sh` 导出 `YK_BUMP=1`，由 `vite.config.js` 执行 |
| `npm run pack:app`（local 本地离线壳） | ✅ 递增 | 同上（`pack-app.sh` 导出 `YK_BUMP=1`） |
| `npm run pack:app`（cloud 云打包） | ✅ 递增 | 云端编译、本地不构建，故脚本显式调 `bump-version.js` + `sync-manifest.js` |
| HBuilderX 图形界面「发行」 | ✅ 递增 | 不识别 `YK_BUMP`，走 `vite.config.js` 的兜底分支（production + app） |
| HBuilderX 图形界面「运行」 | ❌ 不递增 | `NODE_ENV=development` |

判定逻辑集中在 `vite.config.js` 的「§2 版本号自增」：`YK_BUMP=1` → 递增；`YK_BUMP=0` → 绝不递增；未设置 → 兜底（production + app 才递增，即 GUI 发行）。

规则细节：
- 格式：`主版本(2位).次版本(2位).修订号(2位)`，各段为 0–99 整数（versionName 显示**不补零**，如 `1.0.9` / `1.0.10` / `2.5.12`）。
- `versionCode` = 主×10000 + 次×100 + 修订，**由 `versionName` 重新计算**（保证严格对齐，不再用「整体 +1」）。
- 递增：每次**修订号 +1**；修订号满 99 进位次版本，次版本满 99 进位主版本。
- 例：`1.0.7`/`10007` → `1.0.8`/`10008`；`1.0.99` → `1.1.0`/`10100`。
- 手动改 `versionName`（升主/次版本）后，下次 pack 会基于新值递增修订号并重新计算 `versionCode`。

**「同步 manifest」≠「递增版本号」**：`manifest.json` 的 name / appid / 版本 / appkey 等在**每次**构建（含 `dev` 与 `build`）都会按所选环境同步，这样改环境、换包名能立刻生效；但版本号**只**在 pack / 发行时递增。两者职责分开：同步由 `scripts/sync-manifest.js` 负责（本地构建由 `vite.config.js` 调用，云打包由 `pack-app.sh` 调用，同一份实现），递增由 `scripts/bump-version.js` 负责。

> 一次构建只自增**一次**：app 端会跑两遍 Vite 构建（`nvueAppService` + `nvue`），`vite.config.js` 顶层用 `globalThis` 标记去重（详见 `doc/Vue3升级方案.md` §21）。
> 注意：每次**打包**都会让对应环境文件版本 +1，记得把 `config/.env.<环境>.json` 的版本变更提交到仓库，否则团队间版本号会不连续；也**不要为了"看起来只加了一次"而回滚版本号**——会导致与已产出的 wgt 撞号、热更新失效。

### 环境切换原理（Vue3 / Vite）
环境在**构建期**确定并内联进产物（`vite.config.js` 的 `define: { __ENV__: ... }`，由 `config/env.js` 以 `export default __ENV__` 消费），因此**改环境后必须重新构建**；且产物里只会包含**当前所选环境**的一份配置（旧 webpack 方案会把 beta/pre/prod 三份全打进去）。

环境名解析优先级（`vite.config.js#resolveEnvName`）：

1. `APP_ENV`：命令行打包时由脚本 `export`（如 `npm run build` 选 beta）；
2. `config/.build-env.js`：**HBuilderX 图形界面打包**（不设 `APP_ENV`）时用的环境开关；
3. 兜底：`NODE_ENV === 'production' ? 'prod' : 'beta'`。

各环境配置在 `config/.env.<env>.json`（beta / prod / pre，JSON 格式，P1 已从 `.js` 迁过来），版本号固化在各文件内，由打包脚本自动递增。

> `config/.build-env.js` 仍**保留**且必须保留——它是 HBuilderX 图形界面打包的唯一环境开关；命令行脚本一律通过 `APP_ENV` 覆盖它（脚本不再改写该文件）。
> nvue 页面（通话页、TRTC 视图）也走同一份 define，已实测 app 产物中 `__ENV__` 残留为 0 —— 旧版「nvue 独立编译链读不到环境」的坑在 Vue3 下不存在了。

### ⚠️ manifest 回写只在「生产构建」发生（dev / 运行 不回写）

根 `manifest.json` 是**所有构建唯一共享的可变文件**（产物目录本身是分离的：dev 写 `unpackage/dist/dev/*`，build 写 `unpackage/dist/build/*`）。因此只要 dev / 运行 也回写，就会与并行的打包/发行**争抢同一份文件**，导致产物身份与文件名错位：

> 2026-10-07 事故：HBuilderX「运行到模拟器」+ `npm run dev` 同时在线时执行 `npm run pack:wgt -- prod`，打出 `p1.2.27.wgt`，**包内却是 beta 的 `1.2.84`**（文件名与产物 manifest 是在不同时刻读到同一份文件，被第三方进程翻转）。

故 `vite.config.js` 加了 `NODE_ENV === 'production'` 门槛，与「运行 / 发行」的语义天然对齐：

| 入口 | NODE_ENV | 是否回写 manifest |
| --- | --- | --- |
| `npm run dev`（h5 / app） | development | ❌ 不回写 |
| HBuilderX 图形界面「运行」（真机 / 模拟器 / 浏览器） | development | ❌ 不回写 |
| `npm run build`（h5 / app） | production | ✅ 回写 |
| `npm run pack:app`（local）/ `pack:wgt` | production | ✅ 回写 |
| HBuilderX 图形界面「发行」（云打包 / 制作 wgt / 原生 App） | production | ✅ 回写 |
| `npm run pack:app`（cloud，本地不编译） | — | 由 `pack-app.sh` 显式调用 `scripts/sync-manifest.js`（不受门槛影响） |

**代价（仅调试期可见，不影响任何产物正确性，也无需处理）**：dev / 运行 的产物会沿用**上一次生产构建**的身份 —— 表现为「关于我们」页显示的版本、H5 页面标题、`plus.runtime.getProperty().version` 是上次打包的值。
> 也就是说：**运行环境（请求打到哪个后端）永远按 dev/运行时选择的环境走**（来自构建期注入的 `__ENV__`，与 manifest 无关）；只有"身份/展示"字段是陈旧的。调试期看到版本号与实际所选环境不一致属预期，不必处理。

**残余风险**：不要**同时**跑两个**不同环境**的生产构建（如 `build h5 beta` 与 `pack:wgt prod` 并行）；同环境并行无害。

### 怎么切换打包环境
- **命令行**：`npm run build -- h5 beta`、`npm run pack:app -- beta android`、`npm run pack:wgt -- beta` 等（脚本会 `export APP_ENV`，优先级最高）。
- **HBuilderX 图形界面（运行 / 发行 / 云打包）**：编辑 `config/.build-env.js`，把导出值改为 `'beta'` / `'prod'` / `'pre'`，保存后重新运行/打包即可（同样是构建期写死，改完必须重跑）。

### 真机调试连其他环境
- **H5**：`npm run dev` / `npm run build` 选任意环境均有效；dev 下 `/api`、`/imapi` 由 `vite.config.js` 的 `server.proxy` 转发（替代旧版「改写 manifest.devServer.proxy」的做法）。
- **App 生产构建 / 云打包**：按所选环境解析并写死进产物（不再一律 prod）。
- **App 真机调试**：`npm run dev` 选 `app` 走 `cli launch`（development 编译链）。环境由 `APP_ENV` / `config/.build-env.js` / `NODE_ENV` 依次兜底决定；想连 prod 后端调试，请用本地离线壳出调试基座：
  `bash scripts/pack-app.sh prod android local 1 0`（debug=1 的基座可读外部 www，便于后续推资源快速迭代）。
- `npm run build` 选 `app` 仅生成离线打包资源，不安装运行。
  - `cli launch` 为纯 CLI 编译运行，**不支持热重载**；需要热重载调试请用 HBuilderX 图形界面「运行到手机或模拟器」——注意本项目用了 `TRTCCloudUniPlugin-TRTCCloudImpl` 与 `keep-alive` 两个原生插件，**必须制作自定义调试基座**，标准基座会缺能力。
