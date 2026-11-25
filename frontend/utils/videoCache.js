/**
 * 视频本地缓存（App 端）—— 课程板块与分销培训「开班课」共用
 *
 * 一、缓存什么
 *   只缓存**单文件 MP4**：`plus.downloader` 只能下一个文件，且 App 原生 `<video>` 播不了本地 m3u8
 *   （没有可服务本地分片的 HTTP 层）→ 地址不是 .mp4（如 HLS 的 .m3u8）一律不缓存。
 *
 * 二、放哪儿 / 怎么索引（两个模块共用同一份缓存）
 *   文件：_doc/video_cache/video_{videoId}.mp4   （plus 把 _doc 映射到 Android/data/<pkg>/apps/<appid>/doc/）
 *   索引：storage key `video_cache_path_v{videoId}` → { path, size, quality, createTime }
 *   - **键只认 video_id + 文件名只认 video_id**：课程是「一课多课时」，用 course_id 会串课时；
 *   - 索引**不存播放 URL**（签名会过期），下载只使用当次 play/info 返回的地址；
 *   - 兼容历史值：开班课旧版往同一个 key 里写的是**纯路径字符串**，读取时按字符串处理。
 *
 * 三、播放侧约定（调用方）
 *   1) 取址成功后先 getCachedIndex(videoId) → localPlayUrl(path) 命中则直接播本地文件；
 *   2) 命中后仍要 cachedFileExists() 校验（文件可能被用户/系统清掉）或播放报错时回退在线；
 *   3) **试看课时不缓存**（未解锁不落盘），播放真正开始后再调 downloadVideo（避免点开即退也下载）。
 *
 * 四、策略
 *   - 不做 Wi-Fi / 容量限制（按产品要求）；
 *   - 同一时刻只跑 1 个下载任务（跨课时不取消已在跑的任务——那份缓存依然有效）；
 *   - 下载失败删半成品并重试，最多 RETRY_MAX 次，仍失败**静默放弃**（不影响在线播放）。
 */

// 索引 key 前缀（历史版本用 `video_cache_path_{courseId}`，清理时用更宽的前缀一并带走）
const KEY_PREFIX = 'video_cache_path_v';
const KEY_PREFIX_ALL = 'video_cache_path_';
// 缓存目录（plus 的 _doc 相对路径）
const DIR = '_doc/video_cache/';
// 下载失败重试次数（总尝试次数 = 1 + RETRY_MAX）
const RETRY_MAX = 2;
// 失败重试间隔（毫秒）
const RETRY_DELAY = 500;

// 运行环境是否具备 App 能力（H5 / 小程序为 false，缓存逻辑整体不生效）
function hasPlus() {
	return typeof plus !== 'undefined' && !!(plus.io && plus.downloader);
}

/**
 * 地址是否可缓存（必须是单文件 MP4）
 * @param {string} url 播放地址（可能带签名参数）
 * @returns {boolean}
 */
function isCacheableUrl(url) {
	if (!url || typeof url !== 'string') return false;
	if (/\.m3u8(\?|$)/i.test(url)) return false; // HLS：无法缓存
	return /\.mp4(\?|$)/i.test(url);
}

/**
 * 解析「用于缓存」的地址（必须是 MP4），优先级：
 *   ① 接口扩展字段 cache.url（阿里云方案 §3.7 预案）→ ② definition_list 里的 mp4 档 → ③ play_url 本身是 mp4
 * @param {object} info play/info 的 data
 * @returns {{url:string, quality:string}|null} 无可用 MP4 源时返回 null（调用方不缓存）
 */
export function pickCacheSource(info) {
	if (!info) return null;
	const cache = info.cache || {};
	if (isCacheableUrl(cache.url)) {
		return { url: cache.url, quality: cache.quality_code || cache.quality || '' };
	}
	const defs = info.definition_list || [];
	for (let i = 0; i < defs.length; i++) {
		const def = defs[i] || {};
		if (isCacheableUrl(def.url)) return { url: def.url, quality: def.name || '' };
	}
	if (isCacheableUrl(info.play_url)) return { url: info.play_url, quality: '' };
	return null;
}

/**
 * 读缓存索引（同步）
 * @param {number|string} videoId 课时（视频）ID
 * @returns {{videoId:string, path:string, size:number, quality:string, createTime:number}|null}
 */
export function getCachedIndex(videoId) {
	if (!videoId) return null;
	try {
		const raw = uni.getStorageSync(KEY_PREFIX + videoId);
		if (!raw) return null;
		// 兼容旧版（纯路径字符串）
		if (typeof raw === 'string') {
			return { videoId: String(videoId), path: raw, size: 0, quality: '', createTime: 0 };
		}
		if (raw && raw.path) {
			return Object.assign({ videoId: String(videoId), size: 0, quality: '', createTime: 0 }, raw);
		}
	} catch (e) { }
	return null;
}

/**
 * 写缓存索引
 * @param {number|string} videoId 课时（视频）ID
 * @param {object} data { path, size, quality }
 */
function saveCachedIndex(videoId, data) {
	if (!videoId || !data || !data.path) return;
	try {
		uni.setStorageSync(KEY_PREFIX + videoId, {
			videoId: String(videoId),
			path: data.path,
			size: Number(data.size) || 0,
			quality: data.quality || '',
			createTime: Date.now()
		});
	} catch (e) { }
}

/**
 * 本地缓存文件的可播放地址（file:// 形式）
 * @param {string} path 索引里的 plus 路径（_doc/...）
 * @returns {string} 转换失败返回 ''（调用方应回退在线播放）
 */
export function localPlayUrl(path) {
	if (!path) return '';
	let url = '';
	// #ifdef APP-PLUS
	try {
		url = plus.io.convertLocalFileSystemURL(path) || '';
	} catch (e) {
		url = '';
	}
	// #endif
	return url;
}

/**
 * 校验缓存文件是否真实存在（索引在、文件被清理时的兜底）
 * @param {string} path 索引里的 plus 路径
 * @returns {Promise<boolean>}
 */
export function cachedFileExists(path) {
	if (!path || !hasPlus()) return Promise.resolve(false);
	return new Promise(resolve => {
		try {
			plus.io.resolveLocalFileSystemURL(path, () => resolve(true), () => resolve(false));
		} catch (e) {
			resolve(false);
		}
	});
}

// 删除单个缓存文件（尽力而为，失败忽略）
function removeFile(path) {
	if (!path || !hasPlus()) return;
	try {
		plus.io.resolveLocalFileSystemURL(path, entry => {
			if (entry && entry.remove) entry.remove(() => { }, () => { });
		}, () => { });
	} catch (e) { }
}

// 读文件大小（拿不到按 0）
function readFileSize(path) {
	if (!path || !hasPlus()) return Promise.resolve(0);
	return new Promise(resolve => {
		try {
			plus.io.resolveLocalFileSystemURL(path, entry => {
				try {
					entry.file(file => resolve(Number(file.size) || 0), () => resolve(0));
				} catch (e) {
					resolve(0);
				}
			}, () => resolve(0));
		} catch (e) {
			resolve(0);
		}
	});
}

/**
 * 清掉某个课时的缓存（索引 + 文件）
 * @param {number|string} videoId 课时（视频）ID
 */
export function clearCached(videoId) {
	if (!videoId) return;
	const idx = getCachedIndex(videoId);
	try {
		uni.removeStorageSync(KEY_PREFIX + videoId);
	} catch (e) { }
	if (idx && idx.path) removeFile(idx.path);
}

// 同一时刻只跑一个下载任务（模块级；跨课时切换不取消已在跑的任务）
let downloading = false;

/**
 * 后台静默下载并写入索引（仅 App 端）
 * - 非 MP4 / 无 videoId / 已有任务在跑 / 已缓存 → 直接跳过（返回 false/true）
 * - 下载成功才写索引；失败删半成品后重试，最多 RETRY_MAX 次，仍失败静默放弃
 * @param {number|string} videoId 课时（视频）ID
 * @param {string} url 缓存源地址（当次签发的 MP4 地址，不落索引）
 * @param {string} quality 清晰度名称（仅记录，便于后续展示/清理）
 * @returns {Promise<boolean>} 是否已缓存成功
 */
export function downloadVideo(videoId, url, quality) {
	if (!hasPlus() || !videoId || !isCacheableUrl(url)) return Promise.resolve(false);
	if (downloading) return Promise.resolve(false);
	if (getCachedIndex(videoId)) return Promise.resolve(true); // 已有缓存（存在性由播放前校验兜底）
	downloading = true;
	return attemptDownload(videoId, url, quality, 0).then(ok => {
		downloading = false;
		return ok;
	}).catch(() => {
		downloading = false;
		return false;
	});
}

// 单次下载尝试（失败时递归重试，见 RETRY_MAX）
function attemptDownload(videoId, url, quality, tried) {
	return new Promise(resolve => {
		const path = DIR + 'video_' + videoId + '.mp4';
		let task = null;
		const onDone = (d, status) => {
			if (status === 200) {
				// 落库路径优先取下载器回传的 filename（与请求一致，兜底用请求路径）
				const saved = (d && d.filename) ? d.filename : path;
				saveCachedIndex(videoId, { path: saved, quality: quality, size: 0 });
				// 大小异步补写（拿不到就算了，仅用于「清除缓存」展示占用）
				readFileSize(saved).then(size => {
					if (size > 0) saveCachedIndex(videoId, { path: saved, quality: quality, size: size });
				});
				resolve(true);
				return;
			}
			// 失败：删掉半成品再重试（可能是地址过期/网络抖动）
			removeFile(path);
			if (tried < RETRY_MAX) {
				setTimeout(() => resolve(attemptDownload(videoId, url, quality, tried + 1)), RETRY_DELAY);
			} else {
				resolve(false);
			}
		};
		try {
			task = plus.downloader.createDownload(url, { filename: path }, onDone);
			task.start();
		} catch (e) {
			resolve(false);
		}
	});
}

/**
 * 缓存占用汇总（「我的 - 设置 - 清除视频缓存」展示用）
 * 直接扫缓存目录：能带上旧版本遗留的缓存文件，比按索引统计更准
 * @returns {Promise<{count:number, size:number}>} size 单位字节
 */
export function getCacheSummary() {
	if (!hasPlus()) return Promise.resolve({ count: 0, size: 0 });
	return new Promise(resolve => {
		const empty = () => resolve({ count: 0, size: 0 });
		try {
			plus.io.resolveLocalFileSystemURL(DIR, entry => {
				if (!entry || !entry.createReader) return empty();
				let reader = null;
				try {
					reader = entry.createReader();
				} catch (e) {
					return empty();
				}
				reader.readEntries(entries => {
					let count = 0;
					let size = 0;
					let pending = 0;
					let settled = false;
					const finish = () => {
						if (settled || pending > 0) return;
						settled = true;
						resolve({ count: count, size: size });
					};
					(entries || []).forEach(f => {
						if (!f || !f.isFile) return;
						count += 1;
						pending += 1;
						try {
							f.file(file => {
								size += Number(file.size) || 0;
								pending -= 1;
								finish();
							}, () => {
								pending -= 1;
								finish();
							});
						} catch (e) {
							pending -= 1;
						}
					});
					finish();
				}, empty);
			}, empty); // 目录不存在 = 没有缓存
		} catch (e) {
			empty();
		}
	});
}

/**
 * 清除全部视频缓存（只清缓存，**不动学习进度**）
 * 删掉整个缓存目录（连旧版本遗留的 course_{id}.mp4 一起），并清掉全部索引 key
 * @returns {number} 清掉的索引条数
 */
export function clearAllCache() {
	if (hasPlus()) {
		try {
			plus.io.resolveLocalFileSystemURL(DIR, entry => {
				if (entry && entry.removeRecursively) entry.removeRecursively(() => { }, () => { });
			}, () => { });
		} catch (e) { }
	}
	let count = 0;
	try {
		const info = uni.getStorageInfoSync() || {};
		(info.keys || []).forEach(key => {
			if (key.indexOf(KEY_PREFIX_ALL) !== 0) return;
			try {
				uni.removeStorageSync(key);
			} catch (e) { }
			count += 1;
		});
	} catch (e) { }
	return count;
}
