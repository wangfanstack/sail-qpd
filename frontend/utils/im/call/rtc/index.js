// RTC 适配层统一出口：按运行环境分发到 APP / H5 实现
// 统一接口（详见 rtc-app.js / rtc-h5.js）：
//   init(handlers) / enterRoom(opts) / exitRoom() / startLocalAudio() / stopLocalAudio()
//   startLocalPreview(view) / stopLocalPreview() / startRemoteView(userId, view) / stopRemoteView(userId)
//   switchCamera() / setLocalAudioMute(mute) / setAudioRouteToSpeakerphone(bool) / switchToAudio() / destroy()
import { getAppRtc } from './rtc-app';
import { getH5Rtc } from './rtc-h5';

function detectPlatform() {
  // #ifdef APP-PLUS
  return 'app';
  // #endif
  // #ifdef H5
  return 'h5';
  // #endif
  return 'other';
}

let _adapter = null;
export function getRtc() {
  if (_adapter) return _adapter;
  const p = detectPlatform();
  if (p === 'app') _adapter = getAppRtc();
  else if (p === 'h5') _adapter = getH5Rtc();
  else _adapter = getH5Rtc(); // 小程序等默认走 h5 形态兜底
  return _adapter;
}

export default getRtc;
