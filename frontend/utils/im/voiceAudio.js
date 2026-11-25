// IM 语音播放器：全局单例 InnerAudioContext
//
// 为什么不再让每条语音各自持有 ctx：
// 1) 实例泄漏：原实现中每条语音气泡点一次就 new 一个 InnerAudioContext 且长期不销毁，
//    长会话翻几页就累积几十个音频实例，iOS 上音频实例资源有限，累积后新建/播放会失败
//    （表现为"前面几条能播，后面全播不了"）。
// 2) 实例残留：消息列表的组件实例会被复用去渲染其它消息，组件上缓存的 audio 若不随 url
//    重建，会出现"点了这条却播上一条"或直接播不出来。
//
// 方案：整个 App 共用一个 ctx，切换语音只换 src；同一时刻只允许一条在播（对齐微信）。
// 组件不再持有任何音频实例，只订阅 { url, playing } 状态用于渲染动画。

import { docPathToNative } from './filePicker';

let ctx = null;
let curUrl = '';
let playing = false;
const subs = [];

function emit() {
  const s = { url: curUrl, playing: playing };
  for (let i = 0; i < subs.length; i += 1) {
    try { subs[i](s); } catch (e) {}
  }
}

// iOS 静音键：obeyMuteSwitch 默认为 true，静音键打开时 play() 不发声，
// 用户感知就是"点了没反应 / 播不了"。必须在创建 InnerAudioContext 之前设置才生效。
function applyAudioOption() {
  try {
    if (typeof uni !== 'undefined' && typeof uni.setInnerAudioOption === 'function') {
      uni.setInnerAudioOption({ obeyMuteSwitch: false });
    }
  } catch (e) {}
}

function ensureCtx() {
  if (ctx) return ctx;
  applyAudioOption();
  ctx = uni.createInnerAudioContext();
  ctx.onEnded(() => { playing = false; emit(); });
  ctx.onError((e) => {
    console.error('[im-voice] 播放失败', e);
    playing = false;
    emit();
    uni.showToast({ title: '播放失败', icon: 'none' });
  });
  // 被系统或其它音频打断（来电、其它 App 占用）时也归位，避免动画卡在播放态
  try { if (typeof ctx.onStop === 'function') ctx.onStop(() => { playing = false; emit(); }); } catch (e) {}
  return ctx;
}

// 播放指定语音；若正在播另一条则先停掉
function play(url) {
  if (!url) return;
  const c = ensureCtx();
  try {
    if (curUrl !== url) {
      try { c.stop(); } catch (e) {}
      // iOS 侧原生音频模块对 _doc/ 相对路径的解析与 Android 不一致（上传/打开文档处
      // 同样处理过），故统一转成平台可识别的路径；Android 原样返回，无副作用。
      c.src = docPathToNative(url);
      curUrl = url;
    } else {
      try { c.seek(0); } catch (e) {}
    }
    playing = true;
    emit();
    c.play();
  } catch (e) {
    playing = false;
    emit();
  }
}

function stop() {
  if (!ctx) { playing = false; curUrl = ''; emit(); return; }
  try { ctx.stop(); } catch (e) {}
  playing = false;
  emit();
}

// 点击气泡：正在播本条则停止，否则播放本条
function toggle(url) {
  if (!url) return;
  if (playing && curUrl === url) stop();
  else play(url);
}

function getState() {
  return { url: curUrl, playing: playing };
}

// 订阅播放状态变化，返回取消订阅函数
function subscribe(fn) {
  if (typeof fn !== 'function') return () => {};
  subs.push(fn);
  return () => {
    const i = subs.indexOf(fn);
    if (i >= 0) subs.splice(i, 1);
  };
}

export {
  play,
  stop,
  toggle,
  getState,
  subscribe
};

export default {
  play,
  stop,
  toggle,
  getState,
  subscribe
};
