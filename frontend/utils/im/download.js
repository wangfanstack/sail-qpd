// 媒体消息本地缓存层（对齐微信文件缓存）
// 职责：
// 1. 把远端 url 下载并持久化到 _doc/im_media/{uid}/{type}/（先按账号、再按媒体类型分目录）
// 2. 提供 fileExists 校验本地文件是否仍然存在
// 3. 命中缓存且文件存在时直接返回本地路径，避免重复下载，并刷新 last_access（LRU 依据）
// 4. 下载并发控制（信号量）+ 失败黑名单/重试 + 完整性校验（statusCode/size）
// 5. 超过总配额时按 LRU 自动回收（enforceQuota）
// 6. 支持带进度回调的下载（供"主动打开未缓存文件/视频"显示确定性进度条）
// 7. 对外暴露下载状态（isDownloading/isFailed/isPending），供气泡区分"下载中/待下载/失败"
//
// 账号隔离：文件落在各自 uid 目录下，索引表也带 owner_uid。
// 清理缓存只影响当前账号，不会误删其他账号已缓存的内容。
//
// H5 端不缓存媒体文件：无 plus.io 且浏览器存储配额有限，
// 图片/视频直接使用远程地址（由浏览器 HTTP Cache 兜底），本模块相关接口全部 no-op。
//
// 说明：expire_at 统一写 0，表示"不按时间自动过期"；容量回收由 LRU 负责，
// 手动清理仍可用（cleanup.clearFileCache），行为与微信一致。

import * as db from './db';
import { getActiveUid } from './uid';
import {
  CACHE_TYPE,
  MAX_DOWNLOAD_CONCURRENCY,
  DL_FAIL_TTL,
  DL_MAX_RETRY,
  MAX_CACHE_MB,
  CACHE_LRU_WATERMARK,
} from './constant';

// 并发去重：相同 url 同时只下载一次
const inflight = {};
// 失败黑名单：url -> { until, count }，短期内失败过的 url 不再自动重试，避免滚动反复触发下载
const _failed = {};
// 下载进度快照：url -> pct(0-100)。
// 下载是模块级 in-flight，用户中途退出会话再进来时下载仍在继续；
// 有这份快照，气泡才能恢复到当前进度，而不是从 0 重新计起。
const _progressMap = {};

// ---------- 下载并发信号量（约 4 路，对齐微信）----------
let _running = 0;
const _waitQ = [];
function acquire() {
  if (_running < MAX_DOWNLOAD_CONCURRENCY) {
    _running += 1;
    return Promise.resolve();
  }
  return new Promise((resolve) => _waitQ.push(resolve));
}
function release() {
  _running = Math.max(0, _running - 1);
  const next = _waitQ.shift();
  if (next) {
    _running += 1;
    next();
  }
}

function hasPlus() {
  return typeof plus !== 'undefined' && plus.io;
}

// 是否为支持本地文件缓存的 App（5+）环境。H5 / 小程序无 plus.io，无法做本地文件缓存
function isApp() {
  return hasPlus();
}

function extOf(url) {
  if (!url) return '';
  try {
    const clean = String(url).split('?')[0];
    const m = clean.match(/\.([a-zA-Z0-9]+)$/);
    return m ? m[1].toLowerCase() : '';
  } catch (e) {
    return '';
  }
}

// 依据扩展名（或显式 hint）推断缓存类型，决定落盘子目录
function typeOf(url, hint) {
  if (hint) return hint;
  const e = extOf(url);
  if (/^(jpg|jpeg|png|gif|webp|bmp|heic)$/.test(e)) return CACHE_TYPE.IMAGE;
  if (/^(mp4|mov|m4v|3gp|avi|mkv|webm)$/.test(e)) return CACHE_TYPE.VIDEO;
  if (/^(mp3|aac|amr|wav|m4a|silk|ogg)$/.test(e)) return CACHE_TYPE.VOICE;
  return CACHE_TYPE.FILE;
}

// 语音/视频可识别的扩展名白名单（与 typeOf 的判定口径保持一致）
const AUDIO_EXT_RE = /^(mp3|aac|amr|wav|m4a|silk|ogg)$/;
const VIDEO_EXT_RE = /^(mp4|mov|m4v|3gp|avi|mkv|webm)$/;

// 按缓存类型规范化落盘扩展名（返回不带点的后缀）。
//
// 背景：utils/uploadFile 在调用方未传 ext 时把 OSS 对象名统一写成 '.png'，
// 而 IM 上传侧历史上只对 FILE 类型传 ext，导致语音/视频在 OSS 上命名为 xxx.png，
// 下载落盘后本地文件也是 .png（内容是 mp3/mp4 数据）。
// 后果：iOS 的 AVFoundation 按扩展名（UTI）识别媒体格式，扩展名与内容不符时
// 直接报 MediaError(-5) 播放失败；Android 的 MediaPlayer 按内容嗅探，不受影响。
// 故落盘时不再盲从远端 url 的扩展名，而按缓存类型强制修正，
// 同时覆盖「历史已上传到 OSS 的错误命名资源」，无需服务端改数据。
function normalizeExt(ext, type) {
  const e = String(ext || '').toLowerCase().replace(/^\./, '');
  if (type === CACHE_TYPE.VOICE) return AUDIO_EXT_RE.test(e) ? e : 'mp3';
  if (type === CACHE_TYPE.VIDEO) return VIDEO_EXT_RE.test(e) ? e : 'mp4';
  return e;
}

// 校验本地文件是否仍存在。非 App 端（无 plus.io）无法校验文件系统，返回 false。
function fileExists(path) {
  return new Promise((resolve) => {
    if (!path) return resolve(false);
    if (!hasPlus()) return resolve(false);
    plus.io.resolveLocalFileSystemURL(
      path,
      () => resolve(true),
      () => resolve(false)
    );
  });
}

// 读取本地文件实际大小（完整性校验/占用统计依据）。失败返回 0。
function fileSize(path) {
  return new Promise((resolve) => {
    if (!path || !hasPlus()) return resolve(0);
    plus.io.resolveLocalFileSystemURL(
      path,
      (entry) => entry.getMetadata((meta) => resolve((meta && meta.size) || 0), () => resolve(0)),
      () => resolve(0)
    );
  });
}

// 读取本地文件的真实大小（字节），用于修正发送时上报的体积。
// 与 fileSize 的区别：fileSize 只服务内部缓存文件（形如 _doc/...），解析失败直接返回 0；
// 这里面对的是 chooseMedia / 文件选择器给出的临时路径（可能是 Android 绝对路径或 file:// 形态，
// plus.io 不一定解析得了），故失败时回落 uni.getFileInfo，尽量拿到真实值。
function localFileSize(path) {
  return new Promise((resolve) => {
    if (!path) return resolve(0);
    const fallback = () => {
      try {
        if (typeof uni !== 'undefined' && typeof uni.getFileInfo === 'function') {
          uni.getFileInfo({
            filePath: path,
            success: (r) => resolve((r && r.size) || 0),
            fail: () => resolve(0),
          });
          return;
        }
      } catch (e) {}
      resolve(0);
    };
    if (hasPlus()) {
      try {
        plus.io.resolveLocalFileSystemURL(
          path,
          (entry) => entry.getMetadata((meta) => resolve((meta && meta.size) || 0), fallback),
          fallback
        );
        return;
      } catch (e) {}
    }
    fallback();
  });
}

// 逐级创建目录：dir/a/b，任一级失败则退回已创建的最深一级，保证仍能落盘
function chain(dir, names) {
  return names.reduce(
    (p, name) => p.then((cur) => new Promise((resolve) => {
      if (!name) return resolve(cur);
      cur.getDirectory(name, { create: true }, (next) => resolve(next), () => resolve(cur));
    })),
    Promise.resolve(dir)
  );
}

// 解析（必要时递归创建）媒体目录：_doc/im_media/{uid}/{type}
// uid 作为一级目录，使不同账号的媒体文件物理隔离，清理互不影响。
function getMediaDir(type, uid) {
  const owner = uid || getActiveUid();
  return new Promise((resolve, reject) => {
    plus.io.resolveLocalFileSystemURL(
      '_doc',
      (root) => {
        root.getDirectory(
          'im_media',
          { create: true },
          (mediaDir) => chain(mediaDir, [owner, type]).then(resolve),
          () => reject(new Error('mkdir im_media failed'))
        );
      },
      () => reject(new Error('no _doc'))
    );
  });
}

// 把下载/本地临时文件复制到持久目录 _doc/im_media/{uid}/{type}/
function saveToPersistent(tempFilePath, ext, type, uid) {
  return new Promise((resolve) => {
    // 非 App 端无法持久化（临时路径刷新即失效），返回空串表示不缓存本地路径
    if (!hasPlus()) return resolve('');
    const name = Date.now() + '_' + Math.random().toString(36).slice(2, 10) + (ext ? '.' + ext : '');
    getMediaDir(type, uid)
      .then((dir) => {
        plus.io.resolveLocalFileSystemURL(
          tempFilePath,
          (f) => {
            f.copyTo(
              dir,
              name,
              (entry) => {
                // 计算 _doc/... 相对路径：uniapp App 端 <image> 支持 _doc/... 本地相对路径，
                // 但绝不能用 convertLocalFileSystemURL 转成 cdvfile://...（<image> 不认，会加载失败），
                // 也不应存 /storage/emulated/0/... 绝对路径（webview 沙箱限制，仅原生层可读）。
                // 统一持久化 _doc/... 形式，交由 msg-bubble.resolveMediaUrl 归一。
                let docPath = '';
                const fp = entry.fullPath || '';
                const i = fp.indexOf('/doc/');
                if (i !== -1) docPath = '_doc' + fp.slice(i + 4);
                else if (typeof entry.toLocalURL === 'function') {
                  const t = entry.toLocalURL();
                  if (t && t.indexOf('_doc') !== -1) docPath = t;
                }
                // 完整性校验：复制出的 0 字节文件视为失败（防御 copyTo 落盘空文件），
                // 删除占位文件并返回空串，上层走重试/回退，避免打开空内容。
                entry.getMetadata(
                  (meta) => {
                    if (meta && meta.size > 0) resolve(docPath || fp);
                    else {
                      entry.remove(() => resolve(''), () => resolve(''));
                    }
                  },
                  () => resolve(docPath || fp) // 拿不到元数据时放行，避免误伤
                );
              },
              (e) => {
                resolve('');
              }
            );
          },
          (e) => {
            resolve('');
          }
        );
      })
      .catch((e) => {
        resolve('');
      });
  });
}

// 原始下载（可选进度回调）。resolve 下载结果，reject 失败。
function rawDownload(url, onProgress) {
  return new Promise((resolve, reject) => {
    const task = uni.downloadFile({
      url,
      success: (res) => {
        resolve(res);
      },
      fail: (err) => {
        reject(err);
      },
    });
    if (task && typeof task.onProgressUpdate === 'function' && typeof onProgress === 'function') {
      task.onProgressUpdate((p) => {
        try {
          onProgress(p.progress, p.totalBytesWritten, p.totalBytesExpectedToWrite);
        } catch (e) {}
      });
    }
  });
}

// LRU 容量回收（节流）：超过总配额时按最近访问时间淘汰至水位以下
let _lastQuotaCheck = 0;
async function enforceQuota(force) {
  if (!hasPlus()) return;
  const now = Date.now();
  if (!force && now - _lastQuotaCheck < 30 * 1000) return; // 30s 节流，避免频繁扫描
  _lastQuotaCheck = now;
  try {
    const mb = await db.getCacheSizeMB();
    if (mb <= MAX_CACHE_MB) return;
    const targetBytes = MAX_CACHE_MB * CACHE_LRU_WATERMARK * 1024 * 1024;
    await db.evictLRU(targetBytes);
  } catch (e) {}
}

function inBlacklist(url) {
  const fb = _failed[url];
  return !!(fb && fb.until > Date.now() && fb.count >= DL_MAX_RETRY);
}
function markFailed(url) {
  const prev = _failed[url] || { count: 0 };
  _failed[url] = { until: Date.now() + DL_FAIL_TTL, count: prev.count + 1 };
}

// 下载并缓存。返回本地路径（成功）或 ''（失败/无网络）。
// opts: { type, onProgress, force }
//  - type: 显式指定缓存类型（image/video/voice/file/thumb），不传则按扩展名推断
//  - onProgress: (progress, written, total) => void  进度回调（用户主动打开时用）
//  - force: true 时忽略失败黑名单，强制重试（用户主动发起的动作）
async function cacheMedia(url, size, opts) {
  opts = opts || {};
  if (!url) return '';
  // H5：不做本地缓存，返回空串。调用方拿不到本地路径会自动回退远程 url 渲染。
  if (!hasPlus()) return '';

  // 命中缓存直接返回，并刷新访问时间（LRU）
  try {
    const hit = await db.getFileCache(url);
    if (hit && hit.local_path && (await fileExists(hit.local_path))) {
      // 缓存完整性：文件存在但为 0 字节、而预期 size > 0 时视为损坏缓存
      // （旧版复制逻辑可能落盘空文件），删除后重新下载，避免打开"有大小但内容为空"。
      const real = await fileSize(hit.local_path);
      const expectSize = Number(size) || 0;
      if (expectSize > 0 && real <= 0) {
        db.deleteFileCacheByUrl(url).catch(() => {});
      } else {
        db.touchFileCache(url).catch(() => {});
        return hit.local_path;
      }
    }
  } catch (e) {}

  // 黑名单内且非强制：直接跳过，避免滚动反复触发无效下载
  if (!opts.force && inBlacklist(url)) return '';

  if (inflight[url]) return inflight[url];

  const type = typeOf(url, opts.type);
  const task = (async () => {
    await acquire();
    try {
      const dl = await rawDownload(url, (p, w, t) => {
        _progressMap[url] = Number(p) || 0; // 进度快照，供退出会话后重进时恢复
        if (opts.onProgress) opts.onProgress(p, w, t);
      });
      // 完整性校验：状态码 200 且有临时文件
      if (!dl || dl.statusCode !== 200 || !dl.tempFilePath) {
        throw new Error('bad response');
      }
      const local = await saveToPersistent(dl.tempFilePath, normalizeExt(extOf(url), type), type);
      if (!local) throw new Error('save failed');
      const realSize = await fileSize(local);
      const now = Date.now();
      await db.upsertFileCache({
        file_key: url,
        local_path: local,
        url,
        size: realSize || size || 0,
        expire_at: 0,
        type,
        last_access: now,
        create_time: now,
      });
      delete _failed[url];
      delete _progressMap[url]; // 下载结束，进度快照随之失效
      enforceQuota(); // 异步 LRU 回收，不阻塞返回
      return local;
    } catch (e) {
      markFailed(url);
      delete _progressMap[url];
      return '';
    } finally {
      release();
    }
  })();

  inflight[url] = task;
  try {
    return await task;
  } finally {
    delete inflight[url];
  }
}

// 把已有本地文件（发送时的临时/本地路径）登记为某 url 的永久缓存。
// 用于发送成功后回写永久缓存路径，避免重复从 OSS 下载，也避免依赖可能被回收的临时文件。
async function registerLocal(url, srcPath, size, type) {
  if (!url || !srcPath || !hasPlus()) return '';
  try {
    const t = typeOf(url, type);
    const local = await saveToPersistent(srcPath, normalizeExt(extOf(url) || extOf(srcPath), t), t);
    if (!local) return '';
    const realSize = await fileSize(local);
    const now = Date.now();
    await db.upsertFileCache({
      file_key: url,
      local_path: local,
      url,
      size: realSize || size || 0,
      expire_at: 0,
      type: t,
      last_access: now,
      create_time: now,
    });
    enforceQuota();
    return local;
  } catch (e) {
    return '';
  }
}

function removeLocalFile(path) {
  return new Promise((resolve) => {
    if (!path || !hasPlus()) return resolve(false);
    try {
      plus.io.resolveLocalFileSystemURL(
        path,
        (entry) => entry.remove(() => resolve(true), () => resolve(false)),
        () => resolve(false)
      );
    } catch (e) {
      resolve(false);
    }
  });
}

// 存量修复：历史上语音/视频被落盘成 .png（OSS 对象名缺扩展名所致），这类文件在 iOS 上
// 无法播放。光改落盘逻辑不够 —— 已缓存文件 fileExists 仍为真，气泡 refreshMediaState
// 判定"本地已就绪"，永远不会重新下载。故需主动失效：删除扩展名与缓存类型不符的记录及文件，
// 之后气泡会因本地文件缺失自动重新下载，落盘时经 normalizeExt 得到正确扩展名。
// 一次性执行（storage 标记），避免每次启动全表扫描。
async function purgeMisnamedMedia() {
  // 本地库未就绪时不做：否则会误写「已修复」标记，导致后续启动再也不清理存量脏数据
  if (!hasPlus() || !db.fileCacheEnabled()) return 0;
  // 标记按账号隔离：缓存表按 owner_uid 分账号，若用全局标记，切换账号后第二个账号的存量会被跳过
  let uid = '';
  try { uid = getActiveUid() || ''; } catch (e) {}
  const FLAG = 'im_media_ext_fixed_v1_' + uid;
  try { if (uni.getStorageSync(FLAG)) return 0; } catch (e) {}
  let n = 0;
  try {
    const files = await db.getAllFileCache();
    const list = files || [];
    for (let i = 0; i < list.length; i += 1) {
      const f = list[i];
      const t = f.type;
      if (t !== CACHE_TYPE.VOICE && t !== CACHE_TYPE.VIDEO) continue;
      const lp = f.local_path || '';
      const e = extOf(lp);
      const ok = t === CACHE_TYPE.VOICE ? AUDIO_EXT_RE.test(e) : VIDEO_EXT_RE.test(e);
      if (ok) continue;
      await removeLocalFile(lp);
      try { await db.deleteFileCacheByUrl(f.url || f.file_key); } catch (err) {}
      n += 1;
    }
  } catch (e) {
    console.error('[im-dl] purgeMisnamedMedia 异常', e);
  }
  try { uni.setStorageSync(FLAG, 1); } catch (e) {}
  if (n) console.log('[im-dl] 已失效扩展名异常的历史媒体缓存 ' + n + ' 条，将按需重新下载');
  return n;
}

// ---------- 下载状态查询（供气泡区分展示）----------
// 气泡需要区分「下载中 / 待下载 / 失败」三种态，而这些状态只有本模块知道，故对外暴露。

// 该 url 是否正在下载（inflight 中）
function isDownloading(url) {
  return !!(url && inflight[url]);
}
// 该 url 当前的下载进度（0-100），未在下载时返回 0。
// 供「退出会话后重新进入」的气泡恢复进度显示（下载本身在模块级继续，不随页面销毁中断）。
function getDownloadProgress(url) {
  if (!url) return 0;
  return Number(_progressMap[url]) || 0;
}
// 该 url 是否已进入失败黑名单（短期内不再自动重试，需用户主动点击重试）
function isFailed(url) {
  return !!(url && inBlacklist(url));
}
// 是否"待下载"：App 端、既没有下载中、也没失败、且本地无缓存记录。
// 典型场景为蜂窝网下大文件未自动预拉，气泡应展示「点击下载 + 体积」而非加载动画。
async function isPending(url) {
  if (!hasPlus() || !url) return false;
  if (isDownloading(url) || isFailed(url)) return false;
  try {
    const hit = await db.getFileCache(url);
    if (hit && hit.local_path && (await fileExists(hit.local_path))) return false;
  } catch (e) {}
  return true;
}
// 清除某 url 的失败标记，让下一次调用可以重新下载（用户点击"重试"时使用）
function clearFailed(url) {
  if (url) delete _failed[url];
}

export {
  cacheMedia,
  registerLocal,
  purgeMisnamedMedia,
  enforceQuota,
  fileExists,
  fileSize,
  localFileSize,
  saveToPersistent,
  hasPlus,
  isApp,
  isDownloading,
  getDownloadProgress,
  isFailed,
  isPending,
  clearFailed
};

export default {
  cacheMedia,
  registerLocal,
  purgeMisnamedMedia,
  enforceQuota,
  fileExists,
  fileSize,
  localFileSize,
  saveToPersistent,
  hasPlus,
  isApp,
  isDownloading,
  getDownloadProgress,
  isFailed,
  isPending,
  clearFailed
};