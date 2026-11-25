#!/usr/bin/env node
/**
 * 模板事件处理器校验
 *
 * 背景：Vue3 下 `_withModifiers(fn, [...])` 是**渲染期立即执行**的
 * （uni-h5-vue 实现：`const cache = fn._withMods || (fn._withMods = {})`），
 * 因此一旦模板把带修饰符的事件绑到**不存在的方法/属性**上，页面会在渲染时直接抛
 * `Cannot read properties of undefined (reading '_withMods')` 而白屏；
 * Vue2 只在事件真正触发时才报错，属于"隐性"问题。
 *
 * 本脚本扫描所有 .vue/.nvue 模板中"裸标识符形态"的事件处理器（如 @click.stop="xxx"），
 * 校验其是否在脚本中有定义（methods/computed/data/props/setup/import/const 等）。
 *
 * 用法：node scripts/check-handlers.js
 */
const fs = require('fs');
const path = require('path');
const ROOT = path.join(__dirname, '..');
process.chdir(ROOT);

const walk = (d, out = []) => {
  for (const f of fs.readdirSync(d)) {
    if (f === 'node_modules') continue;
    const fp = path.join(d, f);
    if (fs.statSync(fp).isDirectory()) walk(fp, out);
    else if (/\.(vue|nvue)$/.test(f)) out.push(fp.split(path.sep).join('/'));
  }
  return out;
};
const files = ['pages', 'components'].filter(d => fs.existsSync(d)).flatMap(d => walk(d));

const EVENT_RE = /(?:@|v-on:)([a-zA-Z-]+)((?:\.[a-zA-Z]+)*)\s*=\s*"([^"]*)"/g;
const IDENT_RE = /^[A-Za-z_$][\w$]*$/;

let problems = 0;
for (const f of files) {
  const src = fs.readFileSync(f, 'utf8');
  const m = src.match(/<script[^>]*>([\s\S]*?)<\/script>/);
  const script = m ? m[1] : '';
  const tplStart = src.indexOf('<template');
  const template = (tplStart === -1 ? src : src.slice(tplStart)).replace(/<!--[\s\S]*?-->/g, '');

  // 已知声明集合：宽松匹配（方法名(、名:、名,、名=、import 名、const 名、以及模板 slot 名）
  const declared = new Set();
  const collect = [/^\s*(?:async\s+)?([A-Za-z_$][\w$]*)\s*\(/gm, /^\s*([A-Za-z_$][\w$]*)\s*:/gm, /([A-Za-z_$][\w$]*)\s*[,}]/g,
    /(?:const|let|var|function)\s+([A-Za-z_$][\w$]*)/g, /import\s+([A-Za-z_$][\w$]*)/g,
    /import\s*\{([^}]*)\}/g, /(?:computed|methods|props|data|watch)\s*[:(]/g];
  // mixin：把 mixin 文件里的方法名也计入（如 mescroll 的 downCallback/mescrollInit）
  const mixinFiles = [];
  script.replace(/import\s+([A-Za-z_$][\w$]*)\s+from\s+['"]([^'"]+)['"]/g, (mm, name, from) => {
    if (/mixin/i.test(name) || /mixin/i.test(from)) mixinFiles.push(from);
  });
  for (const re of collect) {
    let x;
    while ((x = re.exec(script))) {
      if (x[1]) x[1].split(',').forEach(n => { const t = n.trim().split(/\s+as\s+/).pop().trim(); if (/^[A-Za-z_$][\w$]*$/.test(t)) declared.add(t); });
    }
  }
  for (const mf of mixinFiles) {
    const p = mf.startsWith('@/') ? mf.slice(2) : path.posix.normalize(path.posix.join(path.dirname(f), mf));
    const hit = [p, p + '.js', p + '.vue'].find(x => fs.existsSync(x));
    if (!hit) continue;
    const msrc = fs.readFileSync(hit, 'utf8');
    let x;
    const re = /^\s*(?:async\s+)?([A-Za-z_$][\w$]*)\s*\(/gm;
    while ((x = re.exec(msrc))) declared.add(x[1]);
  }
  // 模板内 v-for / slot / ref 声明的局部名
  template.replace(/v-for\s*=\s*"\(?\s*([\w$,\s]+)\)?\s+in\s/g, (mm, names) => names.split(',').forEach(n => declared.add(n.trim())));
  template.replace(/v-slot[^=]*=\s*"\{?\s*([^}"]*)\}?"/g, (mm, names) => names.split(',').forEach(n => declared.add(n.trim().split(':').pop().trim())));

  let e;
  EVENT_RE.lastIndex = 0;
  while ((e = EVENT_RE.exec(template))) {
    const expr = e[3].trim();
    if (!IDENT_RE.test(expr)) continue;              // 只校验裸标识符形态（表达式/调用不检查）
    if (declared.has(expr)) continue;
    if (['true', 'false', 'null', 'undefined'].includes(expr)) continue;
    if (/^[$_]/.test(expr)) continue;                // $back / $emit 等全局或内置属性，另行人工确认
    const line = template.slice(0, e.index).split('\n').length + (src.slice(0, tplStart === -1 ? 0 : tplStart).split('\n').length - 1);
    console.log('  ✗ ' + f + ':' + line + '  @' + e[1] + e[2] + '="' + expr + '"  → 未找到定义');
    problems++;
  }
}
console.log(problems ? '\n共 ' + problems + ' 处未定义的处理器（Vue3 下带修饰符会导致渲染期崩溃，务必修复）' : '校验通过：无未定义的裸标识符事件处理器');
