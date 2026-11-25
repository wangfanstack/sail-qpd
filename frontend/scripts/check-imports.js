const fs = require('fs'), path = require('path');
process.chdir(__dirname + "/..");

const walk = (d, out = []) => {
  for (const f of fs.readdirSync(d)) {
    if (f === 'node_modules') continue;
    const fp = path.join(d, f);
    if (fs.statSync(fp).isDirectory()) walk(fp, out);
    else if (/\.(js|vue|nvue)$/.test(f)) out.push(fp.split(path.sep).join('/'));
  }
  return out;
};
const dirs = ['pages', 'components', 'utils', 'store', 'api', 'common', 'controller', 'lang', 'uni_modules', 'TrtcCloud'].filter(d => fs.existsSync(d));
const files = dirs.flatMap(d => walk(d)).concat(['main.js', 'App.vue']);

// ---- 收集每个模块的导出 ----
const exportsMap = new Map();
function collectExports(file) {
  let src = fs.readFileSync(file, 'utf8');
  if (file.endsWith('.vue') || file.endsWith('.nvue')) {
    const m = src.match(/<script[^>]*>([\s\S]*?)<\/script>/);
    src = m ? m[1] : '';
  }
  const names = new Set();
  let hasDefault = false, isCJS = false;
  let m;
  // 去掉注释，避免把注释文字当成导出名
  src = src.replace(/\/\*[\s\S]*?\*\//g, '').replace(/^\s*\/\/.*$/gm, '').replace(/([^:])\/\/.*$/gm, '$1');
  const re1 = /export\s+(?:const|let|var|function|async function|class)\s+([A-Za-z_$][\w$]*)/g;
  while ((m = re1.exec(src))) names.add(m[1]);
  const re2 = /export\s*\{([\s\S]*?)\}/g;
  while ((m = re2.exec(src))) {
    m[1].split(',').forEach(x => {
      const t = x.trim().split(/\s+as\s+/).pop().trim();
      if (/^[A-Za-z_$][\w$]*$/.test(t)) names.add(t);
    });
  }
  if (/export\s+default/.test(src)) hasDefault = true;
  if (/module\.exports|exports\.[A-Za-z_$]/.test(src)) isCJS = true;
  exportsMap.set(file, { names, hasDefault, isCJS });
}
files.forEach(collectExports);

// ---- 校验命名导入 ----
const resolve = (from, importer) => {
  if (from.startsWith('@/')) return from.slice(2);
  if (!from.startsWith('.')) return null;
  return path.posix.normalize(path.posix.join(path.posix.dirname(importer), from));
};
const problems = [];
for (const f of files) {
  let src = fs.readFileSync(f, 'utf8');
  const re = /import\s*\{([\s\S]*?)\}\s*from\s*['"]([^'"]+)['"]/g;
  let m;
  while ((m = re.exec(src))) {
    const names = m[1].split(',').map(s => s.trim().split(/\s+as\s+/)[0].trim()).filter(Boolean);
    const target = resolve(m[2], f);
    if (!target) continue;
    const cands = [target, target + '.js', target + '.vue', target + '.nvue', target + '/index.js'];
    const hit = cands.find(c => fs.existsSync(c));
    if (!hit) continue; // 路径解析失败由构建报错，此处只查导出名
    const info = exportsMap.get(hit);
    if (!info) continue;
    if (info.isCJS && info.names.size === 0) { problems.push({ f, from: m[2], target: hit, missing: names, cjs: true }); continue; }
    const missing = names.filter(n => !info.names.has(n));
    if (missing.length) problems.push({ f, from: m[2], target: hit, missing });
  }
}
console.log('=== 命名导入校验：问题 ' + problems.length + ' 处 ===');
problems.forEach(p => {
  console.log('  ' + p.f + '\n      from ' + p.from + '  (' + p.target + ')' + (p.cjs ? ' [目标为 CJS]' : '') + '\n      缺失导出: ' + p.missing.join(', '));
});
