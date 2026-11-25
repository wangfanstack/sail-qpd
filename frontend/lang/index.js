import { createI18n } from 'vue-i18n';
import enLocale from "./en";
import zhLocale from "./zh";
import twLocale from "./tw";


const messages = {
  "en-us": {
    ...enLocale
  },
  "zh-cn": {
    ...zhLocale
  },
  "zh-tw": {
    ...twLocale
  }
};
/**
 * 使用Object.keys()方法获取对象所有key（键名），返回值为一个数组
 使用includes() 方法判断一个key数组是否包含一个指定的key值
 * */
let currentLang = uni.getStorageSync("lang");
var keys = Object.keys(messages);
if(keys.includes(currentLang)){
  // console.log("对象中存在lang");
}else{
  currentLang = ""
}

if(currentLang==""||currentLang==null){
  uni.setStorage({
    key: "lang",
    data: "zh-cn"
  });
}
console.log("当前语言:",currentLang)
const i18n = createI18n({
  legacy: false,         // 组合式 API 模式（Vue3 标准）
  globalInjection: true, // 模板与 Options API 中仍可用 $t
  locale: currentLang || "zh-cn",
  messages,
  missingWarn: false,    // 替代 VueI18n 8 的 silentTranslationWarn
  fallbackWarn: false
});

export default i18n;
