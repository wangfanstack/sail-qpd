const fs = require('fs'), path = require('path');
process.chdir(__dirname + "/..");

// api/index.js 的实际一级键
const apiSrc = fs.readFileSync('api/index.js', 'utf8');
const m = apiSrc.match(/const urls = \{([\s\S]*?)\n\};/);
let depth = 0; const keys = new Set();
for (const line of m[1].split('\n')) {
  if (depth === 0) { const k = line.match(/^\s*([A-Za-z_$][\w$]*)\s*:/); if (k) keys.add(k[1]); }
  for (const ch of line) { if (ch === '{') depth++; else if (ch === '}') depth--; }
}
// api/im.js 的实际导出
const imSrc = fs.readFileSync('api/im.js', 'utf8');
const imKeys = new Set(['IM_BASE', 'IM_WS', 'HTTP', 'API']);

const walk = (d, out = []) => {
  for (const f of fs.readdirSync(d)) {
    if (f === 'node_modules') continue;
    const fp = path.join(d, f);
    if (fs.statSync(fp).isDirectory()) walk(fp, out);
    else if (/\.(vue|js|nvue)$/.test(f)) out.push(fp.split(path.sep).join('/'));
  }
  return out;
};
const files = ['pages', 'components', 'utils', 'store', 'api', 'common', 'controller', 'lang', 'TrtcCloud'].filter(d => fs.existsSync(d)).flatMap(d => walk(d)).concat(['main.js', 'App.vue']);

const problems = [];
for (const f of files) {
  if (f === 'api/index.js' || f === 'api/im.js') continue;
  const src = fs.readFileSync(f, 'utf8');
  const re = /import\s*\{([^}]*)\}\s*from\s*['"]([^'"]*\bapi(?:\/(?:index(?:\.js)?|im(?:\.js)?))?\/?)['"]/g;
  let mm;
  while ((mm = re.exec(src))) {
    const names = mm[1].split(',').map(s => s.trim().split(/\s+as\s+/)[0].trim()).filter(Boolean);
    const from = mm[2];
    const isIm = /api\/im|api\/im\.js/.test(from);
    const pool = isIm ? imKeys : keys;
    const missing = names.filter(n => !pool.has(n));
    if (missing.length) problems.push({ f, from, missing });
  }
}
console.log('=== 引用了不存在的 api 导出的文件（' + problems.length + ' 个文件）===');
problems.forEach(p => console.log('  ' + p.f + '  ←  ' + p.from + '\n     缺失: ' + p.missing.join(', ')));
console.log('\n（api/index.js 实际键数 ' + keys.size + '）');
