import { defineConfig } from 'vite'
import uni from '@dcloudio/vite-plugin-uni'
import fs from 'fs'
import path from 'path'
import { execFileSync } from 'child_process'
import syncManifestModule from './scripts/sync-manifest.js'

const { syncManifest } = syncManifestModule

/**
 * uni-app Vue3 构建配置（替代原 vue.config.js）
 *
 * 职责（与原 vue.config.js 一一对应）：
 *   1. **打包场景**自增版本号（写回 config/.env.<env>.json），规则见下方「§2 版本号自增」；
 *   2. 按所选环境改写 manifest.json（复用 scripts/sync-manifest.js，与云打包模式共用同一实现）；
 *   3. 以 define 注入运行期环境配置 __ENV__（config/env.js 消费），只注入选中环境；
 *   4. dev 代理 /api、/imapi（替代原先“改写 manifest.devServer.proxy”的脆弱做法）。
 *
 * 环境选择优先级：APP_ENV（脚本注入）> config/.build-env.js（HBuilderX 图形界面开关）> NODE_ENV 兜底。
 */

const ROOT = process.env.UNI_INPUT_DIR || process.cwd()
const PLATFORM = process.env.UNI_PLATFORM || 'h5'
const IS_APP = PLATFORM === 'app' || PLATFORM === 'app-plus'

// ---- 1. 解析构建环境 ----
function resolveEnvName () {
  if (process.env.APP_ENV) return process.env.APP_ENV
  const rebuildEnvFile = path.join(ROOT, 'config', '.build-env.js')
  if (fs.existsSync(rebuildEnvFile)) {
    const m = fs.readFileSync(rebuildEnvFile, 'utf8').match(/['"]([A-Za-z]+)['"]/)
    if (m) return m[1]
  }
  return process.env.NODE_ENV === 'production' ? 'prod' : 'beta'
}

const envName = resolveEnvName()
const envFile = path.join(ROOT, 'config', `.env.${envName}.json`)

if (!fs.existsSync(envFile)) {
  throw new Error(`[env] 找不到环境配置：${envFile}（env=${envName}，可选 beta/pre/prod）`)
}

// ---- 2. 版本号自增：只在「打包」场景自增 ----
// 约定（2026-10-06 起）：
//   · scripts/uni.sh 的 dev / build —— 一律**不**递增（YK_BUMP=0）
//   · scripts/pack-app.sh、scripts/pack-wgt.sh —— 递增（显式 export YK_BUMP=1）
//   · HBuilderX 图形界面「发行」—— 递增（不识别 YK_BUMP，走兜底分支）
//   · HBuilderX 图形界面「运行」—— 不递增（NODE_ENV=development）
// 判定逻辑：
//   YK_BUMP=1        → 递增（脚本打包）
//   YK_BUMP=0        → 绝不递增（uni.sh dev/build）
//   YK_BUMP 未设置    → 兜底：production + app 平台才递增（= GUI 发行）
// ⚠️ 为什么需要 globalThis 标记：
//   app 端会跑【两遍】Vite 构建（app-service 一遍、nvue 一遍），见
//   @dcloudio/vite-plugin-uni/dist/cli/build.js 里两处 buildByVite(nvueAppService) / buildByVite(nvue)；
//   每遍都会重新加载本配置文件，而 Vite 加载配置是「先打包成临时文件再 import」——
//   模块级变量不会跨实例保留，因此顶层无条件自增会导致同一轮构建 +2
//   （历史现象：1.2.90 → 1.2.91 → 1.2.92）。
//   两遍构建在同一进程内串行执行，故用 globalThis 记录「本次构建已按哪个环境自增过」。
const BUMP_FLAG = '__YK_VERSION_BUMPED_ENV__'
const YK_BUMP = process.env.YK_BUMP
const SHOULD_BUMP = YK_BUMP === '1' ||
  (YK_BUMP == null && process.env.NODE_ENV === 'production' && IS_APP)

if (SHOULD_BUMP && globalThis[BUMP_FLAG] !== envName) {
  try {
    execFileSync(process.execPath, [path.join(ROOT, 'scripts', 'bump-version.js'), envName], { stdio: 'inherit' })
    globalThis[BUMP_FLAG] = envName
  } catch (e) {
    console.warn('[bump] 自动递增版本号失败（打包仍会继续）：', e && e.message)
  }
}

const env = JSON.parse(fs.readFileSync(envFile, 'utf8'))

if (!env.versionName || !env.versionCode) {
  console.warn(`[env] 警告：${envName} 环境缺少 versionName/versionCode，请在 config/.env.${envName}.json 中补充`)
}

// ---- 3. 改写 manifest.json（仅「生产构建」，复用 scripts/sync-manifest.js）----
// 为什么加 NODE_ENV === 'production' 这道门槛（2026-10-07）：
//   根 manifest.json 是**唯一**被所有构建共享的可变文件（产物目录是分离的：dev 写
//   unpackage/dist/dev/*，build 写 unpackage/dist/build/*），因此**只要 dev / 运行 也回写**，
//   就会与并行的打包/发行进程争抢同一份文件，导致产物身份与文件名错位。
//   事故：HBX 运行到模拟器 + dev h5 同时在线时执行 pack:wgt prod，打出 p1.2.27.wgt，
//   包内却是 beta 的 1.2.84（文件名读到的时刻与产物 manifest 读到的时刻被第三方翻转）。
//
// 门槛映射（与「运行 / 发行」的语义天然对齐）：
//   · dev h5 / dev app（uni.sh）        → NODE_ENV=development → **不回写**
//   · HBX 图形界面「运行」（真机/模拟器）→ NODE_ENV=development → **不回写**
//   · uni.sh build h5/app（生产构建）   → NODE_ENV=production  → 回写（H5 标题/域名等需要）
//   · pack:wgt / pack:app local         → NODE_ENV=production  → 回写
//   · HBX 图形界面「发行」（云打包/wgt） → NODE_ENV=production  → 回写
//   · pack:app cloud（本地不编译）      → 由 pack-app.sh 显式调用 sync-manifest.js（不受此门槛影响）
//
// 代价（仅调试期可见，不影响任何产物正确性）：dev/运行 的产物会沿用**上一次生产构建**的
// name/appid/version —— 表现为「关于我们」页显示的版本、H5 页面标题是上次打包的值。
const manifestPath = path.join(ROOT, 'manifest.json')
if (process.env.NODE_ENV === 'production' && fs.existsSync(manifestPath)) {
  try {
    syncManifest(envName, { env, manifestPath, quiet: true })
  } catch (e) {
    console.warn('[manifest] 改写 manifest.json 失败（构建继续）：', e && e.message)
  }
}

// ---- 4. dev 代理 ----
// ⚠️ 注意：本项目源码目录名为 api/，而 dev 代理前缀也是 /api。
// Vite dev 下模块请求是「根相对 URL」（如 /api/index.js），若不放过会被代理到后端造成 404
// （webpack 时代源码被打包，不存在该冲突）。故对「看起来像源码模块」的请求 bypass 代理。
const skipSourceModule = (req) => {
  const url = (req.url || '').split('?')[0]
  if (/\.(js|mjs|ts|vue|nvue|json|css|less|scss|map)$/.test(url)) return url
  if (/^\/api\/(index|im)(\.js)?$/.test(url)) return url
  return undefined
}
const devProxy = {
  '/api': { target: env.baseUrl, changeOrigin: true, bypass: skipSourceModule },
  '/imapi': { target: env.imBaseUrl || env.baseUrl, changeOrigin: true, bypass: skipSourceModule }
}
// 注（2026-10-07）：原有一条 `devProxy['/websocket'] → env.wsUrl` 规则已删除 ——
// 全库无任何代码使用 /websocket 前缀（IM 的 WS 由 api/im.js 的 IM_WS 即 env.imWsUrl 直连，
// 不走 dev 代理）；env.wsUrl 仅 pre 配置有值，属 Vue2 时代遗留。请勿再加回来。

/**
 * @type {import('vite').UserConfig}
 */
export default defineConfig({
  plugins: [uni()],
  css: {
    preprocessorOptions: {
      less: {
        // 全局注入 Less 变量（纯声明，无选择器）：各页面/组件无需再手动 @import theme.less
        additionalData: '@import "@/styles/vars.less";'
      }
    }
  },
  define: {
    // 运行期环境配置（config/env.js 消费）：只注入选中环境，浏览器端零推断
    __ENV__: JSON.stringify(env)
  },
  server: {
    // 监听所有网卡（0.0.0.0），否则 Vite 默认只绑 localhost（::1），
    // 局域网 / 真机无法通过 http://<本机IP>:8080 访问。
    host: '0.0.0.0',
    port: 8080, // 与迁移前保持一致（README / scripts/check-runtime.js 均按 8080 使用）
    // Vite 5+ 用 allowedHosts 替代已移除的 disableHostCheck；允许任意 Host 访问。
    allowedHosts: true,
    proxy: devProxy
  }
})
