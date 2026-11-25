#!/usr/bin/env node
// 打包前自动递增指定环境的版本号。
// 规则（见 config/.env.*.json）：
//   版本号 = 主版本(2位).次版本(2位).修订号(2位)，拼接成 versionCode 数字
//   例: 1.0.16 -> 01 00 16 -> 10016；1.1.0 -> 01 01 00 -> 10100；2.5.12 -> 20512
// 递增：每次修订号 +1（RR 满 99 进位 SS，SS 满 99 进位 MM）。
//   versionCode 始终由 versionName 重新计算，保证两者严格对齐（不采用「整体 +1」）。
// 仅修改 config/.env.<env>.json；manifest.json 由 scripts/sync-manifest.js 同步
// （本地构建时由 vite.config.js 调用；pack-app.sh 云打包模式直接调用）。
// 调用方：
//   - vite.config.js（pack:app / pack:wgt 脚本，或 HBuilderX「发行」；YK_BUMP 判定见该文件 §2）
//   - pack-app.sh 云打包模式（本地不跑构建，必须显式调用）
// 用法: node scripts/bump-version.js <env>   默认 env=prod
const fs = require('fs');
const path = require('path');

const env = process.argv[2] || 'prod';
const file = path.join(__dirname, '..', 'config', `.env.${env}.json`);

if (!fs.existsSync(file)) {
  console.error(`[bump] 找不到环境配置文件: ${file}（env=${env}）`);
  process.exit(1);
}

const config = JSON.parse(fs.readFileSync(file, 'utf-8'));
const beforeName = config.versionName;
const beforeCode = config.versionCode;

if (!beforeName) {
  console.error('[bump] 未找到 versionName，终止。');
  process.exit(1);
}

// 解析 versionName -> [MM, SS, RR]
const parts = String(beforeName).split('.').map((n) => parseInt(n, 10));
const [mM, sS, rR] = parts;
if ([mM, sS, rR].some((n) => Number.isNaN(n))) {
  console.error(`[bump] versionName "${beforeName}" 不符合 MM.SS.RR 格式，终止。`);
  process.exit(1);
}

// 修订号 +1，带进位（每段 0–99）
let mm = mM, ss = sS, rr = rR;
rr += 1;
if (rr > 99) { rr = 0; ss += 1; }
if (ss > 99) { ss = 0; mm += 1; }
if (mm > 99) {
  console.error('[bump] 主版本超过 99，请手动升级规则，终止。');
  process.exit(1);
}

const afterName = `${mm}.${ss}.${rr}`;
// versionCode = 主(2位) 次(2位) 修订(2位) 拼接数字
const afterCode = mm * 10000 + ss * 100 + rr;

config.versionName = afterName;
config.versionCode = afterCode;

fs.writeFileSync(file, JSON.stringify(config, null, 2) + '\n', 'utf-8');
console.log(`[bump] env=${env} 版本已递增: ${beforeName}(${beforeCode}) -> ${afterName}(${afterCode})`);
