/**
 * 语音播报（TTS）：把圆圆AI 的回复/欢迎语读出来。
 *
 * 为什么不用 uni 内置能力：uni-app 没有 TTS API（plus.speech 只有语音识别 ASR），
 * 所以这里按端桥接系统能力，全部 try/catch 兜底，任何一端不支持都静默降级为「不播报」，
 * 绝不因为播报失败影响聊天主流程。
 *
 *  - H5：浏览器 SpeechSynthesis（在 getVoices() 里优先挑中文女声，支持语速/音调）
 *  - App-Android：系统 TextToSpeech（plus.android 反射，中文用 Locale.CHINA，支持语速/音调；
 *                尽量通过 getVoices() 切到中文女声，切不到则用引擎默认，如需更换请在系统设置里换语音包）
 *  - App-iOS：AVSpeechSynthesizer（plus.ios 反射，在 speechVoices() 里优先挑中文女声如 Ting-Ting，
 *            同性别内再优先「增强/高级」(enhanced/premium) 音色，明显比默认 compact 音色自然）
 *
 * ⚠️ App 端两条通道需真机验证；H5 端浏览器可能要求先有用户交互才允许发声（自动播报会被拦截）。
 *
 * 对外接口：
 *   isSupported()          是否支持播报
 *   warmup()               预热系统 TTS（建议进播报页先调一次，避免首次播报被丢）
 *   speak(text)            播报（会先打断上一次）
 *   stop()                 停止播报
 *   getOptions()           当前音色/语速/音调
 *   setOptions(partial)    修改并持久化（改完建议试听一句）
 *   listVoices()           可选音色列表（H5 / iOS 可取到；Android 返回空数组）
 */

const STORE_KEY = 'ai_tts_options';
// 默认音色策略：语速略放慢、音调略提高 —— 中文合成听起来更柔和（偏女声）且不那么「念稿」
const DEFAULT_OPTIONS = {
  rate: 1.1, // 语速倍率（1 = 系统默认）
  pitch: 1.08, // 音调倍率（略高于默认，强化柔和的女声感）
  voiceId: '' // 指定音色，空 = 自动挑一个中文女声（尽量）
};

// ---- 音色选择：性别优先（女声），再按音质，最后才回落到任意中文 ----
// 女性音色关键词（越靠前越优先）：覆盖常见中文女声（微软 晓晓/晓伊、苹果 Ting-Ting/Mei-Jia 等）
const FEMALE_HINTS = [
  'xiaoxiao', 'xiaoyi', 'xiaomo', 'xiaorui', 'xiaoshuang', 'xiaohan',
  'huihui', 'yaoyao', 'tingting', 'ting-ting', 'meijia', 'mei-jia', 'sinji',
  'female', '女'
];
// 男性音色关键词（命中直接排除，避免选中云希/云健/李牧等男声）
const MALE_HINTS = ['yunxi', 'yunjian', 'yunyang', 'yunze', 'kangkang', 'li-mu', 'limu', 'male', '男'];
// 音质关键词（同性别内优先，越靠前越优先）
const QUALITY_HINTS = ['premium', 'enhanced', '增强', '高级', 'neural', 'natural'];

// 音色打分：男声返回 -1（排除）；女声按关键词顺序加分，未知性别低优先；再叠加音质分
function scoreVoice(text) {
  const t = String(text || '').toLowerCase();
  if (MALE_HINTS.some(k => t.indexOf(k) > -1)) return -1;
  let s = 100; // 未知性别的基础分（低于命中女性关键词）
  const fi = FEMALE_HINTS.findIndex(k => t.indexOf(k) > -1);
  if (fi > -1) s = 1000 - fi * 10;
  const qi = QUALITY_HINTS.findIndex(k => t.indexOf(k) > -1);
  if (qi > -1) s += 100 - qi * 10;
  return s;
}

// 从列表中挑一个「女声优先」的音色；全部命中男声时返回 null（交给调用方回落默认）
function pickVoice(list, getText) {
  let best = null;
  let bestScore = -1;
  for (let i = 0; i < (list || []).length; i++) {
    const sc = scoreVoice(getText(list[i]));
    if (sc < 0) continue;
    if (sc > bestScore) { bestScore = sc; best = list[i]; }
  }
  return best;
}

function loadOptions() {
  try {
    const v = uni.getStorageSync(STORE_KEY);
    if (v && typeof v === 'object') return Object.assign({}, DEFAULT_OPTIONS, v);
  } catch (e) { }
  return Object.assign({}, DEFAULT_OPTIONS);
}

let options = loadOptions();

function saveOptions() {
  try {
    uni.setStorageSync(STORE_KEY, options);
  } catch (e) { }
}

/* ------------------------- 文本清洗 ------------------------- */
// TTS 读不出 markdown/表情，去掉符号与多余空白。
// 注意：这里不再截断长度——长文本由下方 splitChunks 分块后串行播报。
function clean(text) {
  return String(text || '')
    .replace(/[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}]/gu, '') // emoji
    .replace(/[#*`>_~\[\]()]/g, '')
    .replace(/\s+/g, ' ')
    .trim();
}

// 把长文本切成若干块：优先在句末标点处断开（念起来自然），已达 size 仍未遇标点则硬切。
// 各端单次上限不同，由调用方传入 size：
// - H5：浏览器对超长 utterance 有提前中断（约 15s），需切小
// - Android：TextToSpeech.speak 单次上限约 4000 字，需切
// - iOS：AVSpeechSynthesizer 支持长文本，不分块
function splitChunks(text, size) {
  const t = String(text || '');
  if (!t) return [];
  if (!size || t.length <= size) return [t];
  const ENDERS = '。！？!?；;…\n';
  const chunks = [];
  let buf = '';
  for (let i = 0; i < t.length; i++) {
    buf += t[i];
    const atEnd = ENDERS.indexOf(t[i]) > -1;
    // 到句末且已过半 → 断开（句子边界更自然）；或已达硬上限 → 强切
    if (buf.length >= size || (atEnd && buf.length >= Math.floor(size * 0.5))) {
      chunks.push(buf);
      buf = '';
    }
  }
  if (buf) chunks.push(buf);
  return chunks;
}

let inited = false; // App 端是否已探测过系统 TTS
let androidTTS = null;
let androidReady = false;
let androidHandler = null; // 当前这次播报的进度回调（onBoundary/onEnd）
let pendingAndroid = null; // 引擎尚未就绪时挂起的播报（构造 TextToSpeech 的 onInit 是异步的，首次易丢）
let androidInitTries = 0; // 初始化失败后的重试次数（限制次数，避免引擎不可用时反复 new 造成泄漏）
// 安卓分块续播的会话序号与状态：新的 speak / stop 会让旧队列自动作废
let androidSeq = 0;
let androidChunks = null; // 当前播报的分块列表
let androidChunkIdx = 0; // 下一块下标
let androidChunkOffset = 0; // 下一块在完整文本中的起始下标
let androidFinalHandlers = null; // 对外回调（onBoundary/onEnd）
let iosSynth = null;
let iosVoiceId = ''; // iOS 当前选用的音色 identifier

/* ------------------------- H5 ------------------------- */
function h5Voices() {
  try {
    const synth = typeof window !== 'undefined' ? window.speechSynthesis : null;
    if (!synth) return [];
    return (synth.getVoices() || []).filter(v => /^zh/i.test(v.lang || ''));
  } catch (e) {
    return [];
  }
}

// 每块最大字数：Chrome 等浏览器对超长 utterance 会提前中断（约 15s），取 ~80 字较稳
const H5_CHUNK = 80;
// H5 分块续播的会话序号：新的 speak / stop 会自增，旧队列据此自动作废
let h5Seq = 0;

function speakH5(text, handlers) {
  const synth = typeof window !== 'undefined' ? (window.speechSynthesis || null) : null;
  if (!synth) return false;
  const chunks = splitChunks(text, H5_CHUNK);
  if (!chunks.length) return false;
  // 音色只选一次（所有分块共用）
  const voices = h5Voices();
  let voice = null;
  if (options.voiceId) voice = voices.find(v => v.voiceURI === options.voiceId || v.name === options.voiceId) || null;
  if (!voice) voice = pickVoice(voices, v => `${v.name} ${v.voiceURI}`);

  const seq = ++h5Seq;
  let idx = 0;
  let offset = 0; // 当前块在完整文本中的起始下标（用于把 boundary 映射回全文）
  const next = () => {
    if (seq !== h5Seq) return; // 已被新的 speak / stop 取消
    if (idx >= chunks.length) {
      if (handlers && handlers.onEnd) { try { handlers.onEnd(); } catch (x) { } }
      return;
    }
    const chunk = chunks[idx];
    const start = offset;
    offset += chunk.length;
    idx++;
    const utter = new window.SpeechSynthesisUtterance(chunk);
    utter.lang = 'zh-CN';
    utter.rate = options.rate;
    utter.pitch = options.pitch;
    if (voice) utter.voice = voice;
    // 真实进度回调：boundary 的 charIndex 是「块内」下标 → 加上块起始偏移即全文下标
    if (handlers && handlers.onBoundary) {
      utter.onboundary = (e) => { try { handlers.onBoundary(start + (e.charIndex || 0)); } catch (x) { } };
    }
    // 每块读完接着读下一块；最后一块读完才回调 onEnd
    utter.onend = () => next();
    utter.onerror = () => next();
    try { synth.speak(utter); } catch (x) { next(); }
  };
  // 上一句已在 speak() 的 stop() 里 cancel；这里不再重复 cancel，
  // 避免个别浏览器「连续 cancel + speak」把首块吞掉。
  next();
  return true;
}

/* ------------------------- App-Android ------------------------- */
function initAndroid() {
  if (inited) return;
  inited = true;
  try {
    const TextToSpeech = plus.android.importClass('android.speech.tts.TextToSpeech');
    const main = plus.android.runtimeMainActivity();
    // OnInitListener 是接口，plus.android.implements 生成代理实现
    const listener = plus.android.implements('android.speech.tts.TextToSpeech$OnInitListener', {
      onInit: function (status) {
        androidReady = status === 0; // 0 = SUCCESS
        if (!androidReady) {
          // 初始化失败（引擎缺失 / 未装语言包 / 安卓 11+ 包可见性未声明等）：清掉，
          // 允许下次播报重新初始化，避免「一次失败就永久静默」；
          // 但限制重试次数，防止引擎不可用时反复 new 造成泄漏。
          if (androidInitTries < 3) {
            androidInitTries += 1;
            inited = false;
            androidTTS = null;
            androidListenerInited = false;
          }
          return;
        }
        try {
          const Locale = plus.android.importClass('java.util.Locale');
          const ok = androidTTS.setLanguage(Locale.CHINA); // 返回 -1/-2 表示不支持中文
          androidReady = ok !== -1 && ok !== -2;
          if (androidReady) {
            androidInitTries = 0;
            selectAndroidFemaleVoice(); // 尽量切到中文女声（引擎不支持则保持默认）
          }
          applyAndroidOptions();
          flushPendingAndroid(); // 就绪后补播之前挂起的那次
        } catch (e) { }
      }
    });
    androidTTS = new TextToSpeech(main, listener);
    plus.android.importClass(androidTTS);
  } catch (e) {
    androidTTS = null;
  }
}

function applyAndroidOptions() {
  try {
    if (androidTTS) {
      androidTTS.setSpeechRate(options.rate); // 1.0 为正常
      androidTTS.setPitch(options.pitch); // 1.0 为正常
    }
  } catch (e) { }
}

// 尽量选择中文女声：枚举系统 TTS 引擎的语音，挑「中文 + 女声优先」的一个。
// 不同引擎差异很大（有的只有一个音色 / getVoices 返回空），失败则保持 setLanguage 的默认音色。
function selectAndroidFemaleVoice() {
  try {
    if (!androidTTS) return;
    const raw = androidTTS.getVoices(); // java.util.Set<Voice>（API 21+）
    if (!raw) return;
    const it = plus.android.invoke(raw, 'iterator');
    let best = null;
    let bestScore = -1;
    while (it && plus.android.invoke(it, 'hasNext')) {
      const voice = plus.android.invoke(it, 'next');
      if (!voice) continue;
      plus.android.importClass(voice);
      let lang = '';
      try {
        const locale = voice.getLocale();
        plus.android.importClass(locale);
        lang = String(locale.getLanguage() || '').toLowerCase();
      } catch (e0) { }
      if (lang !== 'zh') continue;
      const name = String(voice.getName() || '');
      const sc = scoreVoice(name);
      // 只在「能明确识别为女声」时才切换（scoreVoice 女声>=860、未知=100~200）：
      // 安卓语音名多不含性别标识，乱切可能换到更差的音色，故识别不到就保持引擎默认。
      if (sc < 500) continue;
      if (sc > bestScore) { bestScore = sc; best = voice; }
    }
    if (best) androidTTS.setVoice(best);
  } catch (e) { }
}

// 进度监听只注册一次；回调转发给「当前这次播报」的 handler（androidHandler）。
// onRangeStart（API 26+）随朗读逐段触发，start 即读到的字符偏移 —— 用于文字跟随语音；
// 低版本系统不会触发该回调，调用方需保留时间线兜底。
let androidListenerInited = false;
function initAndroidListener() {
  if (androidListenerInited || !androidTTS) return;
  androidListenerInited = true;
  try {
    const Listener = plus.android.importClass('android.speech.tts.UtteranceProgressListener');
    const l = plus.android.implements('android.speech.tts.UtteranceProgressListener', {
      onStart: function (id) { },
      onDone: function (id) {
        const h = androidHandler;
        androidHandler = null;
        if (h && h.onEnd) { try { h.onEnd(); } catch (e) { } }
      },
      onError: function (id) {
        const h = androidHandler;
        androidHandler = null;
        if (h && h.onEnd) { try { h.onEnd(); } catch (e) { } }
      },
      onRangeStart: function (id, start, end, frame) {
        const h = androidHandler;
        if (h && h.onBoundary) { try { h.onBoundary(Number(start) || 0); } catch (e) { } }
      }
    });
    androidTTS.setOnUtteranceProgressListener(l);
  } catch (e) { }
}

// 每块最大字数：TextToSpeech.speak 单次上限约 4000（getMaxSpeechInputLength），取 3000 留余量
const ANDROID_CHUNK = 3000;

// 引擎就绪后补播之前挂起的一次（首次播报常见：构造 TextToSpeech 后 onInit 才异步回调）
function flushPendingAndroid() {
  const p = pendingAndroid;
  pendingAndroid = null;
  if (!p || !androidReady || !androidTTS) return;
  try {
    applyAndroidOptions();
    initAndroidListener();
    speakAndroidChunks(p.text, p.handlers);
  } catch (e) { }
}

function speakAndroidChunks(text, handlers) {
  const seq = ++androidSeq;
  androidChunks = splitChunks(text, ANDROID_CHUNK);
  androidChunkIdx = 0;
  androidChunkOffset = 0;
  androidFinalHandlers = handlers || null;
  speakAndroidNext(seq);
}

function speakAndroidNext(seq) {
  if (seq !== androidSeq) return; // 已被新的 speak / stop 取消
  if (!androidChunks || androidChunkIdx >= androidChunks.length) {
    // 全部分块读完 → 只在这里回调一次 onEnd
    const h = androidFinalHandlers;
    androidFinalHandlers = null;
    if (h && h.onEnd) { try { h.onEnd(); } catch (e) { } }
    return;
  }
  const chunk = androidChunks[androidChunkIdx];
  const start = androidChunkOffset;
  androidChunkOffset += chunk.length;
  androidChunkIdx++;
  androidHandler = {
    // 块内偏移 + 块起始下标 → 全文下标
    onBoundary: (i) => {
      if (androidFinalHandlers && androidFinalHandlers.onBoundary) {
        try { androidFinalHandlers.onBoundary(start + (Number(i) || 0)); } catch (e) { }
      }
    },
    // 本块读完（onDone/onError）→ 接着读下一块
    onEnd: () => speakAndroidNext(seq)
  };
  try {
    // QUEUE_FLUSH=0：打断上一句；utteranceId 传空字符串
    androidTTS.speak(chunk, 0, null, '');
  } catch (e) {
    speakAndroidNext(seq);
  }
}

function speakAndroid(text, handlers) {
  try {
    initAndroid();
    if (!androidTTS) return false;
    if (!androidReady) {
      // 引擎尚在异步初始化：先挂起，待 onInit 就绪后自动补播（返回 true 表示已受理）
      pendingAndroid = { text: text, handlers: handlers || null };
      return true;
    }
    applyAndroidOptions();
    initAndroidListener();
    speakAndroidChunks(text, handlers || null);
    return true;
  } catch (e) {
    return false;
  }
}

/* ------------------------- App-iOS ------------------------- */
function iosSpeechVoices() {
  try {
    const Voice = plus.ios.importClass('AVSpeechSynthesisVoice');
    const arr = Voice.speechVoices(); // NSArray
    if (!arr) return [];
    // 实测：`speechVoices()` 返回的 NSArray 不能用 `.` 取方法（arr.count 不是函数），
    // 这类「未导入的实例」要用 plus.ios.invoke 调用；注意不要对它调用 importClass（只吃类名）。
    const cnt = Number(plus.ios.invoke(arr, 'count')) || 0;
    const out = [];
    for (let k = 0; k < cnt; k++) {
      const v = plus.ios.invoke(arr, 'objectAtIndex:', k);
      if (!v) continue;
      const lang = String(plus.ios.invoke(v, 'language') || '');
      if (lang.toLowerCase().indexOf('zh') !== 0) continue;
      out.push({
        id: String(plus.ios.invoke(v, 'identifier') || ''),
        name: String(plus.ios.invoke(v, 'name') || ''),
        lang: lang
      });
    }
    return out;
  } catch (e) {
    return [];
  }
}

// iOS 音频会话：设成 Playback 才不受「静音拨片」影响（否则 iPhone 静音键一开就整段没声）。
// AVAudioSession 是 App 级单例，设置一次全局生效；录音等会把它改回 Record，故每次播报前重设。
function ensureIosAudioSession() {
  try {
    // 双保险①：uni 官方开关（项目内 IM 语音播放也在用同一套）
    try { uni.setInnerAudioOption({ obeyMuteSwitch: false }); } catch (e0) { }
    // 双保险②：直接设置 AVAudioSession 类别并激活
    // （多参选择器用 invoke，冒号分隔；Native.js 调用失败只返回 null、不抛异常）
    const AVAudioSession = plus.ios.importClass('AVAudioSession');
    const session = AVAudioSession.sharedInstance();
    plus.ios.invoke(session, 'setCategory:error:', 'AVAudioSessionCategoryPlayback', null);
    plus.ios.invoke(session, 'setActive:error:', true, null);
    return true;
  } catch (e) {
    return false;
  }
}

function speakIos(text) {
  try {
    ensureIosAudioSession();
    // 单例，避免每次播报都新建合成器（多实例会互相打断且不释放）
    if (!iosSynth) {
      const Cls = plus.ios.importClass('AVSpeechSynthesizer');
      if (!Cls) return false;
      // 官方 Native.js 写法：用 new 实例化（即 alloc+init）；失败再退回 newObject。
      // 注意：plus.ios.invoke(cls,'alloc') 不创建实例（只静默返回 null），不能用。
      try { iosSynth = new Cls(); } catch (e0) { iosSynth = null; }
      if (!iosSynth) iosSynth = plus.ios.newObject('AVSpeechSynthesizer');
      if (!iosSynth) return false;
    }
    const Utterance = plus.ios.importClass('AVSpeechUtterance');
    // 类方法用 `.` 调用（不带冒号）
    const utter = Utterance.speechUtteranceWithString(text);
    if (!utter) return false;
    // 音色：指定优先，否则自动挑中文里最「高级」的（增强/高级音色明显比 compact 自然）
    let identifier = options.voiceId;
    if (!identifier) {
      const picked = pickVoice(iosSpeechVoices(), v => `${v.id} ${v.name}`);
      if (picked) identifier = picked.id;
      iosVoiceId = identifier;
    }
    const Voice = plus.ios.importClass('AVSpeechSynthesisVoice');
    let voice = identifier ? Voice.voiceWithIdentifier(identifier) : null;
    if (!voice) voice = Voice.voiceWithLanguage('zh-CN');
    // 实例属性必须用 plusSetAttribute 设置；rate 默认 0.5（AVSpeechUtteranceDefaultSpeechRate）
    if (voice) utter.plusSetAttribute('voice', voice);
    utter.plusSetAttribute('rate', Math.max(0.1, Math.min(1, 0.5 * options.rate)));
    utter.plusSetAttribute('pitchMultiplier', options.pitch);
    iosSynth.speakUtterance(utter);
    return true;
  } catch (e) {
    return false;
  }
}

/* ------------------------- 对外 ------------------------- */
export function isSupported() {
  // #ifdef H5
  try {
    return !!(window.speechSynthesis && window.SpeechSynthesisUtterance);
  } catch (e) {
    return false;
  }
  // #endif
  // #ifdef APP-PLUS
  return true; // 系统 TTS 基本都存在，失败时 speak() 内部静默降级
  // #endif
  // #ifndef H5 || APP-PLUS
  return false;
  // #endif
}

/**
 * 播报一段文本
 * @param {string} text  待读文本
 * @param {object} [handlers] 可选进度回调：
 *   onBoundary(charIndex)  朗读进度（H5 boundary 事件 / Android onRangeStart，API26+）
 *   onEnd()                本段朗读结束（含出错中断）
 * @returns {boolean} 是否成功发起播报
 */
export function speak(text, handlers) {
  const t = clean(text);
  if (!t) return false;
  stop();
  // #ifdef H5
  return speakH5(t, handlers);
  // #endif
  // #ifdef APP-PLUS
  const sys = (uni.getSystemInfoSync().platform || '').toLowerCase();
  return sys === 'ios' ? speakIos(t) : speakAndroid(t, handlers);
  // #endif
  // #ifndef H5 || APP-PLUS
  return false;
  // #endif
}

export function stop() {
  androidHandler = null; // 丢弃未完成的进度回调
  pendingAndroid = null; // 放弃尚未开始的挂起播报，避免停播后又突然出声
  // 让分块续播队列作废：旧队列的回调据此直接 return，不会再念下一块
  h5Seq++;
  androidSeq++;
  androidChunks = null;
  androidFinalHandlers = null;
  // #ifdef H5
  try {
    if (window.speechSynthesis) window.speechSynthesis.cancel();
  } catch (e) { }
  // #endif
  // #ifdef APP-PLUS
  try {
    if (androidTTS) androidTTS.stop();
  } catch (e) { }
  try {
    if (iosSynth) iosSynth.stopSpeakingAtBoundary(0);
  } catch (e) { }
  // #endif
}

export function getOptions() {
  return Object.assign({}, options);
}

export function setOptions(partial) {
  options = Object.assign({}, options, partial || {});
  saveOptions();
  // #ifdef APP-PLUS
  try {
    if ((uni.getSystemInfoSync().platform || '').toLowerCase() !== 'ios') applyAndroidOptions();
  } catch (e) { }
  // #endif
  return getOptions();
}

// 可选音色列表：H5 来自 speechSynthesis.getVoices()，iOS 来自 AVSpeechSynthesisVoice.speechVoices()；
// Android 由系统引擎决定音色，返回空数组（改音色需在系统设置里换 TTS 引擎/语音包）。
export function listVoices() {
  // #ifdef H5
  return h5Voices().map(v => ({ id: v.voiceURI, name: v.name || v.voiceURI, lang: v.lang }));
  // #endif
  // #ifdef APP-PLUS
  try {
    if ((uni.getSystemInfoSync().platform || '').toLowerCase() === 'ios') {
      return iosSpeechVoices().map(v => ({ id: v.id, name: v.name || v.id, lang: v.lang }));
    }
  } catch (e) { }
  return [];
  // #endif
  // #ifndef H5 || APP-PLUS
  return [];
  // #endif
}

/**
 * 预热系统 TTS 引擎（可选，建议进入播报页时先调一次）。
 * Android 的 TextToSpeech 构造后是异步回调 onInit，提前初始化可避免「首次播报被丢」。
 */
export function warmup() {
  // #ifdef APP-PLUS
  try {
    const sys = (uni.getSystemInfoSync().platform || '').toLowerCase();
    if (sys !== 'ios') initAndroid();
  } catch (e) { }
  // #endif
}

export default { isSupported, speak, stop, getOptions, setOptions, listVoices, warmup, cleanText: clean };
