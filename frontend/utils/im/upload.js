// 媒体上传封装：复用商城阿里云 OSS 直传（utils/uploadFile），拿到公网 url 后塞入消息
import { uploadFile } from '../../utils/uploadFile';
import { MSG_TYPE } from './constant';
import { docPathToNative } from './filePicker';

// msgType -> OSS 参数（area 固定 im；type: 0 图片 1 视频 2 音频 3 其它文件）
function ossParams(msgType) {
  if (msgType === MSG_TYPE.VIDEO) return { area: 'im', type: 1 };
  if (msgType === MSG_TYPE.VOICE) return { area: 'im', type: 2 };
  if (msgType === MSG_TYPE.FILE) return { area: 'im', type: 3 };
  return { area: 'im', type: 0 };
}

// 取文件扩展名（含点），用于 OSS 对象名
function extOf(filePath, name) {
  const src = name || filePath || '';
  const m = /\.[A-Za-z0-9]+$/.exec(src);
  return m ? m[0].toLowerCase() : '.png';
}

// OSS 对象名扩展名按消息类型确定，必须反映真实媒体类型。
//
// 历史 bug：此前只有 FILE 类型传 ext，语音/视频/图片一律传 undefined，
// 而 utils/uploadFile 在 ext 缺省时把对象名统一写成 '.png'，
// 于是语音（mp3 数据）在 OSS 上被命名为 xxx.png。
// iOS 的 AVFoundation 按扩展名（UTI）识别媒体格式，扩展名与内容不符时
// 直接 MediaError(-5) 播放失败；Android 按内容嗅探，故只有 iOS 暴露问题。
const AUDIO_EXT_RE = /\.(mp3|aac|amr|wav|m4a|silk|ogg)$/i;
const VIDEO_EXT_RE = /\.(mp4|mov|m4v|3gp|avi|mkv|webm)$/i;
const IMAGE_EXT_RE = /\.(jpg|jpeg|png|gif|webp|bmp|heic)$/i;

function extForMsgType(msgType, filePath, name) {
  const src = name || filePath || '';
  // 语音：录音固定 mp3（chat-input 使用 format:'mp3'），源路径扩展名不可靠时直接定 .mp3
  if (msgType === MSG_TYPE.VOICE) return AUDIO_EXT_RE.test(src) ? extOf(filePath, name) : '.mp3';
  if (msgType === MSG_TYPE.VIDEO) return VIDEO_EXT_RE.test(src) ? extOf(filePath, name) : '.mp4';
  if (msgType === MSG_TYPE.FILE) return extOf(filePath, name);
  // 图片：保留真实后缀；识别不出时回退 .png，与 uploadFile 的缺省行为一致
  return IMAGE_EXT_RE.test(src) ? extOf(filePath, name) : '.png';
}

function uploadMedia(filePath, msgType, name, onProgress) {
  return new Promise((resolve, reject) => {
    const { area, type } = ossParams(msgType);
    // 各类型都给真实扩展名：缺扩展名会让 OSS 对象名被写成 .png，iOS 侧无法播放（见 extForMsgType 注释）
    const ext = extForMsgType(msgType, filePath, name);
    // 上传前校验本地文件明确为 0 字节时拦截（文件选择/复制环节异常可能产生空文件，
    // 直接上传会污染 OSS，接收方下载到的也是空文件）。
    // 注意：resolveLocalFileSystemURL 对 Android 绝对路径（/storage/...）可能无法解析，
    // 此时返回 -1 放行，交由 uni.uploadFile 自行处理，避免误伤正常文件。
    const checkLocal = (typeof plus !== 'undefined' && plus.io)
      ? new Promise((res) => {
          plus.io.resolveLocalFileSystemURL(
            filePath,
            (entry) => entry.getMetadata((meta) => res((meta && meta.size) || 0), () => res(-1)),
            () => res(-1)
          );
        })
      : Promise.resolve(1);
    checkLocal.then((sz) => {
      if (sz === 0) {
        reject(new Error('本地文件为空，请重新选择文件'));
        return;
      }
      // iOS：_doc/ 相对路径需转 file:// 绝对路径，否则 uni.uploadFile 发不出有效
      // 文件 part，OSS 回 400（Android 保持 _doc/ 原样，见 docPathToNative 注释）
      const uploadPath = docPathToNative(filePath);
      uploadFile(
        uploadPath,
        area,
        type,
        async (allpath, path) => {
          resolve({ url: allpath, path });
        },
        (err) => reject(err),
        ext,
        onProgress
      );
    });
  });
}

export {
  uploadMedia
};

export default {
  uploadMedia
};