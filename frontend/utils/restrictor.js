const presdNum = num => {
  let arr = "",
    returnNum = "",
    count = 0;
  for (let i = 0; i < num.length; i++) {
    if (num[i] == "." && count < 1) {
      count = 1;
      arr += num[i];
      returnNum = arr;
    } else if (!isNaN(num[i]) && num[i] != "." && num[i] != " ") {
      arr += num[i];
      returnNum = arr;
    } else {
      returnNum = arr;
    }
  }
  return returnNum;
};

const pureNum = num => {
  let arr = "";
  let returnNum = "";
  for (let i = 0; i < num.length; i++) {
    if (!isNaN(num[i]) && num[i] != " ") {
      arr += num[i];
      returnNum = arr;
    } else {
      returnNum = arr;
    }
  }
  return returnNum;
};

const bit = 3;

export const fix = (text, num) => {
  var isbit = 0;
  if (!num) { isbit = bit } else { isbit = num }
  return Math.floor(parseFloat(text) * Math.pow(10, isbit)) / Math.pow(10, isbit);
};

export const restrictor = text => {
  let output;

  if (!isNaN(text) && text.indexOf(" ") == -1) {
    output = text;
  } else {
    output = presdNum(text);
  }
  if (text.indexOf("+") != -1) {
    output = presdNum(text);
  }
  if (text.indexOf(".") != -1 && text.split(".")[1].length > bit) {
    output = fix(text);
    output = output.toString();
  }

  return output;
};

export const decimal = (num, type) => {
  num = num + "";
  if (num && num != undefined && num != "undefined") {
    var result = parseFloat(num);
    if (isNaN(result)) {
      return "0.00";
    }
    if (type == 'floor') {
      result = Math.floor(num * 1000) / 1000;
    } else {
      result = Math.round(num * 100) / 100;
    }
    var s_x = result.toString();
    var pos_decimal = s_x.indexOf('.');
    if (pos_decimal < 0) {
      pos_decimal = s_x.length;
      s_x += '.';
    }
    if (type == 'floor') {
      while (s_x.length <= pos_decimal + 3) {
        s_x += '0';
      }
    } else {
      while (s_x.length <= pos_decimal + 2) {
        s_x += '0';
      }
    }
    return s_x;
  } else {
    return num
  }
};
// 显示数量超万
export const limitNum = (num1) => {
  //取万
  let addLimit = parseFloat(num1) / 10000;
  //不到1万小数
  if (addLimit < 1) {
    //取2位小数
    return getEndNum(num1, 100);
  } else {
    //取两位小数
    return getEndNum(addLimit, 100) + '万';
  }
}
//取小数后面几位 , 四舍五入
const getEndNum = function (num, end) {
  const numNum = Number(parseFloat(num) * parseFloat(end));
  return Math.round(numNum) / end
}
// !四舍五入
export const formatNumberMath = (number) => {
  if (number >= 100000000) {
    let formatted = (number / 100000000).toFixed(3);
    return formatted.substring(0, formatted.length - 1) + '亿';
  } else if (number >= 10000) {
    let formatted = (number / 10000).toFixed(3);
    return formatted.substring(0, formatted.length - 1) + '万';
  } else {
    return parseFloat(number);
  }
}


/**
 * 从 uni-app 事件对象里安全取出输入值。
 *
 * ⚠️ 背景（Vue3 迁移踩坑）：uni-app 各端（H5 / App / 小程序）的 `<input>`、`<textarea>`、
 * `<picker>` 等事件，值统一放在 `event.detail.value`；而 `event.target` 指向的是
 * **组件根元素**（`uni-input` 等），它并没有 `.value` 属性。
 * Vue2 时代 H5 下 target 恰好是内部的原生 input，`e.target.value` “看起来能用”；
 * 迁到 Vue3 后 `e.target.value` 恒为 `undefined`，后果是：
 *   · 提现 / 充值 / 购物车：取到空值 → 输入内容被重置清空（用户感知：输入不了）
 *   · 转账：`(e.target.value).replace(...)` 直接抛异常 → 后面的费用计算整段不执行
 * 因此统一改用本函数取值（优先 detail.value，回退 target.value，两者都没有则返回兜底值）。
 *
 * @param {object} e 事件对象
 * @param {*} fallback 取不到时的兜底值
 * @returns {string|number}
 */
export const getEventValue = (e, fallback = '') => {
  if (!e) return fallback
  const detail = e.detail
  if (detail && detail.value !== undefined && detail.value !== null) return detail.value
  const target = e.target
  if (target && target.value !== undefined && target.value !== null) return target.value
  return fallback
}

/**
 * 保留数字的小数点位数（字符串截取、无限循环小数处理、传空或NaN处理 ）
 *
 * @param {number || string} num  需要计算的数字(数据)
 * @param {number}           len  保留小数位数，传0为取整，不传默认保留两位
 * @param {string}           type  仅支持传入'inp'，仅适用于input的输入限制或者是不需要自动补零的情况，不传则用于其他
 * @returns {number || string} 返回一个数字(自动补零)
 *
 * 用例（在函数里的环境下）
 * decimals(num）、decimals(num,4）、decimals(num,2,'inp'）
 * */
export const decimals = (num, len, type) => {
  if (!len && len !== 0) len = 2;  //不传值则默认保留两位小数
  if (num) {
    num = num.toString();
    if (num.length >= 16 && (num.indexOf("8888888888") > -1 || num.indexOf("9999999999") > -1)) {  //运算导致以8或9开始的无限循环小数需四舍五入，例子：(1.4-0.5) 、("19.9" * 100)
      num = (Math.floor(num * Math.pow(10, len)) / Math.pow(10, len)).toString();
    }
    var result;
    if (len === 0) {   //等于0即为取整
      result = parseInt(num);
      if (isNaN(result)) {
        return 0;
      }
      return result
    }
    result = parseFloat(num);
    if (isNaN(result)) {
      let a = 0
      return a.toFixed(len);
    }
    let curValue = num;
    let dotIndex = curValue.indexOf('.');
    if (dotIndex > -1) {
      if (curValue.split('.')[1].length > len) {
        let curArr = curValue.split('.');
        curValue = curArr[0] + '.' + curArr[1].substr(0, len)
      }
    }
    if (type == 'inp') {    //仅适用于input的输入限制
      return curValue
    }
    var s_x = curValue.toString();
    var pos_decimal = s_x.indexOf('.');
    if (pos_decimal < 0) {
      pos_decimal = s_x.length;
      s_x += '.';
    }
    while (s_x.length <= pos_decimal + len) {
      s_x += '0';
    }
    return s_x;
  } else {
    if (type == 'inp') {    //仅适用于input的输入限制
      return num
    }
    let b = 0
    return b.toFixed(len)
  }
};

/**
 * 去除数字多余的零
 * value
* */
/**
 * 时间戳转日期
 * @param {string}    e  需要转换的时间戳
 * @returns {string}  返回一个日期（形式：2021-03-17 20:34:26）
 * */
export const getLocalTime = (e) => {
  if (!e) return ''
  let time = Number(e);

  // 参数类型检查
  if (typeof time !== 'number' || isNaN(time)) {
    return e;
  }

  // 时间戳转日期
  let now = new Date(time);

  // 异常处理
  if (isNaN(now.getTime())) {
    return e;
  }

  const formatNumber = (num) => num > 9 ? num : "0" + num;
  const year = now.getFullYear();
  const month = formatNumber(now.getMonth() + 1);
  const date = formatNumber(now.getDate());
  const hour = now.getHours() === 0 ? "00" : formatNumber(now.getHours());
  const minute = now.getMinutes() === 0 ? "00" : formatNumber(now.getMinutes());
  const second = now.getSeconds() === 0 ? "00" : formatNumber(now.getSeconds());

  return `${year}-${month}-${date} ${hour}:${minute}:${second}`;
}
/**
 * 时间戳转日期 只保留时分秒
 * @param {string}    time  需要转换的时间戳
 * @returns {string}  返回一个日期（形式：2021-03-17 20:34:26）
 * */
/*  时间秒转时长（天：时：分：秒）*/
// 数字转中文 支持到12位
/**
 * 上传视频
 * */
/**
 * 上传图片
 * */
// 截取字符串前后几位，中间隐藏
// 截取字符串前后几位，中间隐藏
export function getHtml(str) {
  let s = "";
  if (!str || str.length == 0) return "";
  s = str.replace(/&amp;/g, "&");
  s = s.replace(/&lt;/g, "<");
  s = s.replace(/&lt;/g, "<");
  s = s.replace(/&lt;/g, "<");
  s = s.replace(/&gt;/g, ">");
  s = s.replace(/&nbsp;/g, "<span style='width: 0.4em;height: 1px;display: inline-block;'></span>");
  s = s.replace(/nbsp;/g, "nbsp;");
  s = s.replace(/&#39;/g, "\'");
  s = s.replace(/&quot;/g, "\"");
  s = s.replace(/<br>/g, "\n");
  s = s.replace(/font/g, "p");
  s = s.replace(/section/g, "p");
  s = s.replace(/o:p/g, "span");
  s = s.replace(/figure/g, "div");
  s = s.replace(/<img/g, "<img style=\"display:block;width:100%;height:auto;\"");

  s = s.replace(/"Helvetica Neue"/g, "'Helvetica Neue'");
  s = s.replace(/"PingFang SC"/g, "'PingFang SC'");
  s = s.replace(/"Hiragino Sans GB"/g, "'Hiragino Sans GB'");
  s = s.replace(/"Microsoft YaHei UI"/g, "'Microsoft YaHei UI'");
  s = s.replace(/"Microsoft YaHei"/g, "'Microsoft YaHei'");
  return s;
}

/**
 * 缓存图片
 * * @param {string}    path  网络图片
 * @returns {string}  返回一个临时图片路径转base64的路径
 * */

/**
 * 获取缓存图片
 * * @param {string}    path  网络图片
 * @returns {string}  返回一个base64路径
 * */