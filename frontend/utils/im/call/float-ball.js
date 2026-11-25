// 通话「最小化悬浮球」的常驻实现（两端各一套）
//
// 为什么单独成文件：main.js 需保持 uni-app 标准形态（无平台分支、无模块顶层副作用），
// 故把原先写在 main.js 顶层的悬浮球挂载迁到这里，由 App.vue 的 onLaunch 调用一次。
// 详见 doc/Vue3升级方案.md §4.9.4 与附录 C。
//
// 两端交互约定：被叫来电屏均由 manager 在收到 invite 时 uni.navigateTo 打开通话房间页
// （pages/im/call/call / call-video），不再使用 body 挂弹窗；仅"最小化悬浮球"需要常驻全局层：
//   - H5 是单页应用：body 挂载一个独立 Vue 应用即可全局覆盖；
//   - APP 运行在原生引擎、无 document：改用 plus.nativeObj.View 原生浮层（跨页面常驻）。
import store from '@/store'

// #ifdef H5
import { createApp } from 'vue'
import CallFloatBall from '@/components/im/call-float-ball.vue'
// #endif

// #ifdef APP-PLUS
import getCallManager from '@/utils/im/call/manager'
import { CALL_STATE } from '@/utils/im/call/constant'
// #endif

// #ifdef H5
function mountFloatBallH5 () {
  if (typeof document === 'undefined') return
  const el = document.createElement('div')
  document.body.appendChild(el)
  // 该组件仅使用 mapState/mapGetters，无需额外全局属性
  createApp(CallFloatBall).use(store).mount(el)
}
// #endif

// #ifdef APP-PLUS
function mountFloatBallApp () {
  try {
    if (typeof plus === 'undefined' || !plus.nativeObj || !plus.nativeObj.View) return
    // 长条圆角 + 时间显示，与 H5 端 call-float-ball.vue 保持一致
    const pillW = 110 // 长条宽度（缩小，避免偏长）
    const pillH = 36 // 长条高度（缩小，避免偏高）
    const r = pillH / 2 // 圆角半径 = 半高 → 胶囊形
    // 放左上角：消息流自下而上增长，悬浮在右下/底部会遮挡刚收发的消息。
    // 顶部让开状态栏 + 导航栏（44）再留 8 的间距，避免压住返回按钮。
    let statusBar = 20
    try { statusBar = plus.navigator.getStatusbarHeight() || 20 } catch (e) { }
    const left = 12
    const top = statusBar + 52
    const view = new plus.nativeObj.View('call-float-ball', {
      top: top + 'px',
      left: left + 'px',
      width: pillW + 'px',
      height: pillH + 'px',
      backgroundColor: 'rgba(0,0,0,0)'
    })
    const durationText = () => store.getters['call/durationText'] || '00:00'
    const render = (label) => {
      // 采用项目内已验证的 drawRect + drawText 写法（见 uni_modules/colorful-uni-perm/popup.js）：
      //  - drawRect(styles, position)：styles 中 color 与 radius 为【同级】字段，radius=半高即胶囊形长条；
      //    切勿写成 color:{color,radius}（color 非法 → 矩形不绘制 → 露出白色背景）。
      //  - drawText(text, position, styles)：对齐/颜色/字号放在 styles 内。
      //  注意：本引擎 view.clear() 会把整块清没导致不可见，故【不】用 clear。
      //  改用"每帧先画不透明绿色背景（无 id → 叠在最上层）盖住上一秒旧文字，再画新文字"来消重影。
      view.drawRect(
        { color: '#07c160', radius: r + 'px' },
        { top: '0px', left: '0px', width: pillW + 'px', height: pillH + 'px' }
      )
      view.drawText(
        label,
        { top: '0px', left: '0px', width: pillW + 'px', height: pillH + 'px' },
        { align: 'center', color: '#ffffff', size: '13px', verticalAlign: 'middle' }
      )
    }
    const buildLabel = (s) => {
      if (!s) return '通话 ' + durationText()
      const type = s.callType === 'video' ? '视频' : '语音'
      if (s.status === CALL_STATE.RINGING) return '接听' + type
      if (s.status === CALL_STATE.CALLING) return '取消' + type
      if (s.status === CALL_STATE.CONNECTING) return '接通中'
      return type + '通话 ' + durationText()
    }
    render(buildLabel(store.state.call))
    view.addEventListener('click', () => {
      try {
        render(buildLabel(store.state.call))
        getCallManager().resumeCall()
      } catch (e) { console.error('[call-float] restore fail', e) }
    })
    let shown = false
    let lastLabel = ''
    const sync = (s) => {
      // 本端通话进行中（含未接通的呼叫/来电）且通话页未真正打开时显示入口。
      // 覆盖：最小化返回、手势返回、以及后台收到来电（navigateTo 失败→pageOpened 仍为 false）。
      const show = !!(s && s.active && !s.pageOpened)
      if (show && !shown) {
        render(buildLabel(s))
        view.show()
        shown = true
      } else if (!show && shown) {
        view.hide()
        shown = false
      }
      if (shown) {
        const label = buildLabel(s)
        if (label !== lastLabel) { render(label); lastLabel = label }
      }
    }
    store.subscribe((m, s) => sync(s.call))
    sync(store.state.call)
  } catch (e) {
    console.error('[call-float] APP 悬浮球创建失败', e)
  }
}
// #endif

/** 挂载通话悬浮球（幂等由调用方保证：仅 App.vue onLaunch 调用一次） */
export function mountFloatBall () {
  // #ifdef H5
  mountFloatBallH5()
  // #endif
  // #ifdef APP-PLUS
  mountFloatBallApp()
  // #endif
}
