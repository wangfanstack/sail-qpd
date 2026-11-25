#!/usr/bin/env node
/**
 * 工具函数「漏 import」校验
 *
 * 背景：P8 把原先靠 `this.$getRequest(...)`（globalProperties）调用的工具函数改为**按需 import**。
 * 这类改写最大的风险是漏加 import —— 而漏 import **不会**导致构建失败（JS 里未声明的标识符
 * 会被当成全局变量查找），只会在真实点击/请求时抛 `xxx is not defined`。因此用本脚本静态兜底。
 *
 * 校验范围：项目自有代码（pages / components / utils / store / api / common / controller / TrtcCloud + App.vue）。
 * 判定规则：脚本区出现"裸调用 `name(`"，且该文件既没有 import 该名字、也没有本地定义 → 报错。
 *
 * 用法：node scripts/check-helper-imports.js
 */
const fs = require('fs');
const path = require('path');
const ROOT = path.join(__dirname, '..');
process.chdir(ROOT);

// 与 main.js 的 GLOBAL_HELPERS / P8 改造清单保持一致
const HELPERS = [
  'getRequest', 'postRequest', 'checkPrivacy', 'decimals', 'getHtml',
  'checkUpdate', 'update', 'showUpdateModal', 'showToast', 'uploadFile',
  // Vue3 事件取值助手（utils/restrictor.js）：替代失效的 e.target.value，漏 import 同样是静默失效
  'getEventValue'
];

const walk = (d, out = []) => {
  for (const f of fs.readdirSync(d)) {
    if (f === 'node_modules') continue;
    const fp = path.join(d, f);
    if (fs.statSync(fp).isDirectory()) walk(fp, out);
    else if (/\.(vue|nvue|js)$/.test(f)) out.push(fp.split(path.sep).join('/'));
  }
  return out;
};
const files = ['pages', 'components', 'utils', 'store', 'api', 'common', 'controller', 'lang', 'TrtcCloud']
  .filter(d => fs.existsSync(d)).flatMap(d => walk(d)).concat(['App.vue']);

const esc = s => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
let problems = 0;

for (const f of files) {
  const src = fs.readFileSync(f, 'utf8');
  const sTag = src.indexOf('<script');
  const isVue = sTag !== -1;
  const sTagEnd = isVue ? src.indexOf('>', sTag) + 1 : 0;
  const sEnd = isVue ? src.lastIndexOf('</script>') : src.length;
  const script = isVue ? src.slice(sTagEnd, sEnd) : src;
  const line0 = isVue ? src.slice(0, sTagEnd).split('\n').length - 1 : 0;

  for (const h of HELPERS) {
    // 是否 import 了该名字（含 as 重命名）
    const imported = new RegExp('import\\s*\\{[^}]*\\b' + esc(h) + '\\b[^}]*\\}\\s*from').test(script);
    if (imported) continue;
    // 是否本地定义（方法 / 函数声明 / 变量；均允许 export 前缀，如 `export function getHtml()`）
    const defined =
      new RegExp('^\\s*(?:async\\s+)?' + esc(h) + '\\s*\\(', 'm').test(script) ||
      new RegExp('^\\s*(?:export\\s+)?(?:default\\s+)?(?:async\\s+)?function\\s+' + esc(h) + '\\b', 'm').test(script) ||
      new RegExp('^\\s*(?:export\\s+)?(?:const|let|var)\\s+' + esc(h) + '\\b', 'm').test(script);
    if (defined) continue;
    // 裸调用：前面不是 . / $ / 单词字符
    const lines = script.split('\n');
    lines.forEach((l, i) => {
      if (/^\s*(\/\/|\*)/.test(l)) return;                 // 注释跳过
      const re = new RegExp('(^|[^.\\w$])' + esc(h) + '\\s*\\(', 'g');
      if (re.test(l)) {
        console.log('  ✗ ' + f + ':' + (line0 + i + 1) + '  裸调用 ' + h + '() 但未 import → ' + l.trim().slice(0, 80));
        problems++;
      }
    });
  }
}

console.log(problems
  ? '\n共 ' + problems + ' 处漏 import（运行时会抛 "xxx is not defined"）'
  : '校验通过：' + HELPERS.length + ' 个工具函数在全部调用点均已 import（或本地定义）');
process.exit(problems ? 1 : 0);
