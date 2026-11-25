/**
 * uni-app Vue3 入口（标准形态：SSR 工厂 + export function createApp）
 *
 * ⚠️ 关键约束，勿删（2026-10-06 踩过）：uni-app 编译器
 *   （@dcloudio/uni-app-vite → vue/plugins/mainJs.js；H5 是 uni-h5-vite 同名文件）
 *   是这样改写本文件的：
 *     code.replace('<下面 import 的那个工厂名>', 'createVueApp as <工厂名>')
 *   createVueApp 是 **uni 的包装工厂**，它负责把 app 注册进 uni 运行时
 *   （页面挂载 mountPage、App 生命周期 onLaunch/onShow、页面栈、原生桥接）。
 *   而 String.replace 传字符串时**只替换第一个匹配**——
 *   所以本文件注释里一旦出现同样的文本，改写就会落在注释上，
 *   真正的 import 保持为 Vue 原生工厂 → App 端绕过 uni 集成层 →
 *   运行时拿不到 app（__uniConfig.ready 恒为 false、getApp() 为 undefined、
 *   App.vue 的 onLaunch 不触发、页面 WebView 不创建）→ **启动白屏**。
 *
 *   结论：本文件所有注释都不得出现该工厂的名字；import 必须保持在注释之后的第一行代码。
 */
import { createSSRApp } from 'vue'
import App from './App.vue'
import store from './store'
import i18n from './lang'

import { goodsImgMt } from '@/utils/imageMgt'
import { showToast, back } from '@/utils/utils'
import { uploadFile } from '@/utils/uploadFile'
import { limitNum, getLocalTime, formatNumberMath } from '@/utils/restrictor'

/**
 * 全局工具方法（app.config.globalProperties）—— **只保留模板里必须直接调用的纯函数**
 *
 * 收敛过程见 doc/Vue3升级方案.md §4.9.3 / §18：
 *   A 组 27 项（全项目 0 引用）已删除挂载；
 *   B 组 `$store` / `$t` 交还框架（Vuex 4、vue-i18n 9 自行注入）；
 *   C 组即下表 7 项「模板白名单」——都是无副作用的展示型工具；模板表达式只能访问
 *       组件实例属性，故必须挂在 globalProperties 上；
 *   D 组 10 项（getRequest / postRequest / checkPrivacy / decimals / getHtml /
 *       checkUpdate / update / showUpdateModal / showToast / uploadFile）
 *       已全部改为按需 import（其中 showToast / uploadFile 因模板也有调用而保留在 C 组）。
 *
 * 规范：**不要新增挂载**，新代码一律 import 工具函数（见 README「编码规范（Vue3 增量约定）」）。
 */
const GLOBAL_HELPERS = {
  $goodsImgMt: goodsImgMt,
  $back: back,
  $showToast: showToast,
  $uploadFile: uploadFile,
  $formatNumberMath: formatNumberMath,
  $limitNum: limitNum,
  $getLocalTime: getLocalTime
}

export function createApp () {
  const app = createSSRApp(App)
  // Vuex 4 自行注入 $store；vue-i18n 9 通过 globalInjection 注入 $t/$i18n
  app.use(store)
  app.use(i18n)
  Object.entries(GLOBAL_HELPERS).forEach(([key, fn]) => {
    app.config.globalProperties[key] = fn
  })
  return { app }
}
