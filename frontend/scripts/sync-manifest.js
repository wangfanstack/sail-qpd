/**
 * 按所选环境改写根 manifest.json
 * （name / appid / description / schemes / versionName / versionCode / 云打包 appkey / h5 title+domain）。
 *
 * 单一来源：vite.config.js 在每次构建时调用它；pack-app.sh 的「云打包」模式也直接调用它
 * —— 云打包是把**本地** manifest.json 上传到 DCloud 服务器编译，本地不跑构建，
 * 因此必须在提交前显式同步，否则会把上一次构建残留的环境信息（甚至旧版本号）带上去。
 *
 * 用法：
 *   node scripts/sync-manifest.js <env>            # env: beta | prod | pre
 *   node scripts/sync-manifest.js <env> <manifest路径>
 *
 * ⚠️ 本文件**故意不带 shebang**（`#!/usr/bin/env node`）：vite.config.js 会 import 本文件，
 * Vite 加载配置时会把 CJS 内容内联进临时模块，shebang 会落到表达式中间导致
 * "Syntax error "!""（2026-10-07 实测）。调用方一律用 `node scripts/sync-manifest.js`。
 */
const fs = require('fs')
const path = require('path')

const ROOT = path.join(__dirname, '..')

function loadEnv (envName) {
  const file = path.join(ROOT, 'config', `.env.${envName}.json`)
  if (!fs.existsSync(file)) {
    throw new Error(`找不到环境配置文件: ${file}（env=${envName}）`)
  }
  return JSON.parse(fs.readFileSync(file, 'utf8'))
}

/**
 * @param {string} envName 环境名（beta/prod/pre）
 * @param {object} [options] { env, manifestPath, quiet }
 * @returns {boolean} 是否真的改写了
 */
function syncManifest (envName, options) {
  const opts = options || {}
  const env = opts.env || loadEnv(envName)
  const manifestPath = opts.manifestPath || path.join(ROOT, 'manifest.json')

  if (!fs.existsSync(manifestPath)) {
    if (!opts.quiet) console.warn(`[manifest] 未找到 ${manifestPath}，跳过`)
    return false
  }

  const manifest = JSON.parse(fs.readFileSync(manifestPath, 'utf8'))

  manifest.name = env.name
  manifest.appid = env.appid
  manifest.description = env.description
  manifest.versionName = env.versionName
  manifest.versionCode = String(env.versionCode)
  if (env.schemes) manifest.schemes = env.schemes

  const appPlus = manifest['app-plus'] || (manifest['app-plus'] = {})
  const distribute = appPlus.distribute || (appPlus.distribute = {})
  const sdkConfigs = distribute.sdkConfigs || (distribute.sdkConfigs = {})
  if (env.DCLOUD_APPKEY) {
    sdkConfigs.dcloud = sdkConfigs.dcloud || {}
    sdkConfigs.dcloud.appkey = env.DCLOUD_APPKEY
  }

  if (manifest.h5) {
    manifest.h5.title = env.name
    manifest.h5.domain = env.name
    // 代理统一由 vite.config.js 的 server.proxy 管理（原先改写 manifest.h5.devServer.proxy 的做法已移除）
    if (manifest.h5.devServer) delete manifest.h5.devServer.proxy
  }

  fs.writeFileSync(manifestPath, JSON.stringify(manifest, null, 4) + '\n', 'utf8')

  // ---- 同步根目录 AndroidManifest.xml 的 package ----
  // 各环境安卓包名不同（见 config/.env.<env>.json 的 description；pack-app.sh 云打包时
  // 也用它作为 --android.packagename）。该清单只声明 Android 11+ 的 TTS 引擎可见性，
  // 但其 package 属性必须与实际打包包名一致，故与 manifest.json 一起按环境同步。
  const androidManifestPath = path.join(ROOT, 'AndroidManifest.xml')
  if (env.description && fs.existsSync(androidManifestPath)) {
    try {
      const xml = fs.readFileSync(androidManifestPath, 'utf8')
      const next = xml.replace(/(<manifest\b[^>]*\bpackage=")([^"]*)(")/, `$1${env.description}$3`)
      if (next !== xml) {
        fs.writeFileSync(androidManifestPath, next, 'utf8')
        if (!opts.quiet) console.log(`[android] AndroidManifest.xml package -> ${env.description}`)
      }
    } catch (e) {
      console.warn('[android] 同步 AndroidManifest.xml 失败：', e && e.message)
    }
  }

  if (!opts.quiet) {
    console.log(`[manifest] 已按环境 ${envName} 同步：name=${env.name} appid=${env.appid} version=${env.versionName}(${env.versionCode})`)
  }
  return true
}

module.exports = { syncManifest, loadEnv }

if (require.main === module) {
  const envName = process.argv[2]
  if (!envName) {
    console.error('用法: node scripts/sync-manifest.js <env>')
    process.exit(1)
  }
  try {
    syncManifest(envName)
  } catch (e) {
    console.error('[manifest] 同步失败:', e && e.message)
    process.exit(1)
  }
}
