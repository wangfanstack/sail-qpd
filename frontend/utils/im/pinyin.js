// 中文拼音首字母工具
// 背景：APP 端 WebView 的 Intl.Collator 对中文拼音排序支持不稳定（拼音 collation 常被忽略），
// 导致原先基于运行环境自检的首字母分组在 APP 下全部回退到 '#'。
// 因此首字母分组改为使用预计算的内置映射表（pinyin-data.js），保证 APP/H5 表现完全一致。
import { PINYIN_FIRST_LETTER } from './pinyin-data';

const START = 0x4e00; // CJK 统一汉字起始
const END = 0x9fff;   // CJK 统一汉字结束

// 取名称首字符的分组字母：英文 -> 大写字母；汉字 -> 拼音首字母；其他（数字/符号/空）-> '#'
function initialOf(name) {
  const ch = String(name || '').trim().charAt(0);
  if (!ch) return '#';
  if (/[a-zA-Z]/.test(ch)) return ch.toUpperCase();
  const cp = ch.codePointAt(0);
  if (cp >= START && cp <= END) return PINYIN_FIRST_LETTER[cp - START] || '#';
  return '#';
}

// 名称排序比较器：优先按拼音序（运行环境支持时），否则退化为码点比较。
// 首字母分组已由 initialOf 保证正确，此比较器仅决定组内顺序。
function compareNames(a, b) {
  const x = String(a || '');
  const y = String(b || '');
  const cmp = getCmp();
  if (cmp) return cmp(x, y);
  return x < y ? -1 : x > y ? 1 : 0;
}

// 运行环境拼音比较能力（H5 可用，用于组内精细排序；APP 下通常不可用，compareNames 回退码点）
let _cmp;
function getCmp() {
  if (_cmp !== undefined) return _cmp;
  _cmp = null;
  try {
    let fn = null;
    if (typeof Intl !== 'undefined' && Intl.Collator) {
      const c = new Intl.Collator('zh-Hans-CN-u-co-pinyin');
      fn = (a, b) => c.compare(a, b);
    } else if (''.localeCompare) {
      fn = (a, b) => a.localeCompare(b, 'zh-Hans-CN');
    }
    // 正确性自检：若环境忽略 zh 排序规则（退化为按码点比较），下列断言会失败。
    if (fn && fn('阿', '八') < 0 && fn('错', '哒') < 0 && fn('八', '嚓') < 0) {
      _cmp = fn;
    }
  } catch (e) {
    _cmp = null;
  }
  return _cmp;
}

export default { initialOf, compareNames };
