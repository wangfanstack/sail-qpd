// 群二维码工具：二维码内容协议、扫码结果解析、base64 图片跨端保存
import { GROUP_QR_PREFIX } from './constant';

// 生成群二维码内容：协议内携带 group_id，扫码后经 parseGroupId 还原群ID
export function groupQrText(groupId) {
  return `${GROUP_QR_PREFIX}${groupId || ''}`;
}

// 解析扫码结果 -> 群 ID：支持 ?group_id=xxx / ?groupId=xxx 参数，及 grp_ 前缀纯文本
export function parseGroupId(result) {
  if (!result) return '';
  const str = String(result).trim();
  const m = str.match(/[?&]group_id=([^&]+)/i) || str.match(/[?&]groupId=([^&]+)/i);
  if (m && m[1]) {
    try {
      return decodeURIComponent(m[1]);
    } catch (e) {
      return m[1];
    }
  }
  if (/^grp_[\w-]+$/i.test(str)) return str;
  return '';
}

// base64 -> ArrayBuffer（APP 端写文件用）
function base64ToArrayBuffer(base64) {
  const b64 = String(base64).replace(/^data:[^,]+,/, '');
  const binary = atob(b64);
  const bytes = new Uint8Array(binary.length);
  for (let i = 0; i < binary.length; i++) bytes[i] = binary.charCodeAt(i);
  return bytes.buffer;
}

// 跨端保存 base64 图片：
//   H5 直接触发下载；APP 写临时文件后存相册；小程序写临时文件后存相册
export function saveBase64Image(base64, filename) {
  const name = (filename || 'qrcode.png').replace(/[\\/:*?"<>|]/g, '_');
  return new Promise((resolve, reject) => {
    if (!base64) {
      reject(new Error('no image'));
      return;
    }
    // #ifdef H5
    try {
      const link = document.createElement('a');
      link.download = name;
      link.href = base64;
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
      resolve();
    } catch (e) {
      reject(e);
    }
    // #endif
    // #ifdef APP-PLUS
    try {
      const bytes = base64ToArrayBuffer(base64);
      plus.io.resolveLocalFileSystemURL('_doc/', (dirEntry) => {
        dirEntry.getFile(name, { create: true }, (fileEntry) => {
          fileEntry.createWriter((writer) => {
            writer.onwrite = () => {
              const abs = plus.io.convertLocalFileSystemURL(fileEntry.toLocalURL());
              uni.saveImageToPhotosAlbum({
                filePath: abs,
                success: () => resolve(),
                fail: (err) => reject(err),
              });
            };
            writer.onerror = (e) => reject(e);
            writer.write(bytes);
          }, (e) => reject(e));
        }, (e) => reject(e));
      }, (e) => reject(e));
    } catch (e) {
      reject(e);
    }
    // #endif
    // #ifndef H5 || APP-PLUS
    try {
      const fsm = uni.getFileSystemManager();
      const userDataPath =
        (fsm && fsm.USER_DATA_PATH) || (typeof wx !== 'undefined' && wx.env && wx.env.USER_DATA_PATH) || '';
      const filePath = `${userDataPath}/qrcode_${Date.now()}.png`;
      fsm.writeFile({
        filePath,
        data: String(base64).replace(/^data:[^,]+,/, ''),
        encoding: 'base64',
        success: () => {
          uni.saveImageToPhotosAlbum({
            filePath,
            success: () => resolve(),
            fail: (err) => reject(err),
          });
        },
        fail: (err) => reject(err),
      });
    } catch (e) {
      reject(e);
    }
    // #endif
  });
}
