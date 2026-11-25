#!/usr/bin/env node
/**
 * H5 运行期批量巡检（需先启动 dev 服务）
 *
 * 用途：Vue3 迁移后按 pages.json 逐页打开，收集 console 错误 / pageerror / 资源 404，
 *       用于快速发现"渲染期崩溃""模块加载失败"这类构建期查不出来的问题。
 *
 * 依赖：devDependencies 里的 puppeteer-core + 本机 Chrome。
 * 用法：
 *   node scripts/uni.sh dev h5 beta      # 另开一个终端启动 dev（默认 http://localhost:8080）
 *   node scripts/check-runtime.js        # 默认巡检前 30 个页面
 *   node scripts/check-runtime.js 100    # 巡检前 100 个页面
 *   node scripts/check-runtime.js 30 'pages/im, pages/kf'   # 只巡检匹配路由的页面（逗号分隔正则片段）
 */
const fs = require('fs');
const path = require('path');
const ROOT = path.join(__dirname, '..');
const puppeteer = require(path.join(ROOT, 'node_modules/puppeteer-core'));

const CHROME = '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome';
const BASE = process.env.H5_BASE || 'http://localhost:8080';

// 需要参数或依赖相机/相册、登录态的页面默认跳过（可按需放开）
const DEFAULT_SKIP = /scan|crop|productDetails|order\/detail|protocol|agreement|studyDetail|chat$|call|customer|dl$/;

const limit = Number(process.argv[2] || 30);
const filter = process.argv[3];

const pj = JSON.parse(fs.readFileSync(path.join(ROOT, 'pages.json'), 'utf8'));
let routes = pj.pages.map(p => '/' + p.path);
if (filter) {
  const parts = filter.split(',').map(s => s.trim()).filter(Boolean);
  routes = routes.filter(r => parts.some(p => r.includes(p)));
} else {
  routes = routes.filter(r => !DEFAULT_SKIP.test(r));
}
routes = routes.slice(0, limit);

(async () => {
  const browser = await puppeteer.launch({ executablePath: CHROME, headless: 'new', args: ['--no-sandbox', '--disable-setuid-sandbox'] });
  let bad = 0;
  for (const r of routes) {
    const page = await browser.newPage();
    const errs = [];
    page.on('console', m => { if (m.type() === 'error') errs.push(m.text().slice(0, 140)); });
    page.on('pageerror', e => errs.push('PAGEERROR: ' + String(e.message).slice(0, 160)));
    let len = 0;
    try {
      await page.goto(BASE + r, { waitUntil: 'domcontentloaded', timeout: 30000 });
      await new Promise(x => setTimeout(x, 2500));
      len = await page.evaluate(() => (document.body.innerText || '').replace(/\s+/g, '').length);
    } catch (e) { errs.push('GOTO: ' + e.message.slice(0, 90)); }
    // 过滤环境类噪声：离线统计上报、favicon、已知既有问题
    const real = errs.filter(t => !/tongji|favicon|Failed to load resource|x-oss-process|Hydration/.test(t));
    if (real.length) {
      bad++;
      console.log('✗ ' + r + '  正文=' + len);
      real.slice(0, 3).forEach(t => console.log('     ' + t));
    } else {
      console.log('· ' + r + '  正文=' + len);
    }
    await page.close();
  }
  console.log('\n扫描 ' + routes.length + ' 页，有 JS 错误的 ' + bad + ' 页');
  await browser.close();
  process.exit(bad ? 1 : 0);
})();
