/**
 * e签宝电子签署（二级分销合作协议）前端工具层
 *
 * 上游契约：doc/distributor-api.md §4.2（sign/create、sign/status、sign/file）
 *          doc/分销协议e签宝接入方案-v3.2.md §7
 * 前端方案：doc/分销协议e签宝接入前端方案.md §3.3 / §6.3 / §11.2
 *
 * ⚠️ 安全约束（务必遵守）：
 * 1. `sign_url` / `file_url` 都是一次性访问凭证，**只在内存中传递**，
 *    禁止写入 storage / 日志 / 埋点参数；
 * 2. `card_no` 只用于提交，**不得本地缓存**；
 * 3. 签署结果一律以服务端 `/distributor/sign/status` 为准，前端点击不代表成功。
 */
import { getRequest, postRequest } from '@/utils/net'
import { cacheMedia } from '@/utils/im/download'
import {
	distributorSignCreate,
	distributorSignStatus,
	distributorSignFile
} from '@/api'

/* ==================== 常量 ==================== */

/** 签署流程状态（与 /sign/status 的 sign_status 一一对应） */
export const SIGN_STATUS = {
	CREATING: 0, // 创建中（链接未就绪，需退避重试）
	SIGNING: 1, // 签署中
	DONE: 2, // 已完成
	EXPIRED: 3, // 已过期
	REVOKED: 4, // 已撤销
	FAILED: 5 // 失败
}

/** 签署类型（服务端返回，前端据此切换文案） */
export const SIGN_TYPE = {
	NONE: 0, // 无需签署
	FIRST: 1, // 首次签署
	AGAIN: 2 // 存量重签
}

/** 失败 / 过期 / 撤销 → 可「重新发起」 */
const RETRYABLE = [SIGN_STATUS.EXPIRED, SIGN_STATUS.REVOKED, SIGN_STATUS.FAILED]

/** 签署页链接就绪的最大重试次数（1s 退避） */
const CREATE_MAX_RETRY = 8

/** 本机是否已发起过签署（仅用于把按钮文案切成「继续签署」，不参与状态判定） */
const OPENED_AT_KEY = 'distributor_sign_opened_at'

/** 当前端标识：app / h5（后端据此生成回跳地址） */
let _clientType = 'h5'
// #ifdef APP-PLUS
_clientType = 'app'
// #endif

export function getClientType() {
	return _clientType
}

/** 是否 App 端（App 需要先落本地再渲染；H5 走 iframe） */
export function isAppPlus() {
	return _clientType === 'app'
}

/* ==================== 状态判定 ==================== */

/** 是否为「已完成」态 */
export function isSignDone(signStatus) {
	return Number(signStatus) === SIGN_STATUS.DONE
}

/** 是否可「重新发起」 */
export function isSignRetryable(signStatus) {
	return RETRYABLE.indexOf(Number(signStatus)) > -1
}

/** 记录本次签署动作（纯本地弱信号） */
export function markSignOpened() {
	try {
		uni.setStorageSync(OPENED_AT_KEY, Date.now())
	} catch (e) { /* 忽略 */ }
}

/** 本次会话是否发起过签署（用于「继续签署」文案） */
export function hasSignOpened() {
	try {
		return !!uni.getStorageSync(OPENED_AT_KEY)
	} catch (e) {
		return false
	}
}

export function clearSignOpened() {
	try {
		uni.removeStorageSync(OPENED_AT_KEY)
	} catch (e) { /* 忽略 */ }
}

/* ==================== 账号 / 姓名 ==================== */

/**
 * 取签署账号：手机号优先，其次邮箱（D9）
 * 注意：仅用于**只读展示**，实际取值由后端完成，不参与提交。
 */
export function resolveSignerAccount(userInfo) {
	const info = userInfo || {}
	const mobile = (info.mobile || '').toString().trim()
	const email = (info.email || '').toString().trim()
	return mobile || email || ''
}

/**
 * 取签署姓名（预填）
 * 来源：GET /distributor/status 的 `true_name`（已留存真实姓名），未留存时为空串。
 */
export function resolveSignerName(distributorInfo) {
	const info = distributorInfo || {}
	return (info.true_name || '').toString().trim()
}

/* ==================== 表单校验（与后端规则一致） ==================== */

const NAME_RE = /^[\u4e00-\u9fa5·a-zA-Z]{2,20}$/
const CARD_RE = /^\d{17}[\dXx]$/

export function validatePsnName(name) {
	const v = (name || '').trim()
	if (!v) return '请填写姓名'
	if (!NAME_RE.test(v)) return '请填写与身份证一致的姓名'
	return ''
}

export function validateCardNo(cardNo) {
	const v = (cardNo || '').trim()
	if (!v) return '请填写身份证号'
	if (!CARD_RE.test(v)) return '请填写正确的身份证号'
	return ''
}

/* ==================== 接口封装 ==================== */

/**
 * 创建 / 获取签署链接（首次签署与重签共用）
 * @returns {Promise<{ok:boolean, done:boolean, needRetry:boolean, signUrl:string, signType:number, status:number, message:string}>}
 *  - done=true     ：服务端幂等返回（已签署承诺书 / 已签署分销协议 / 已重新签署分销协议）
 *  - needRetry=true：status=0 链接未就绪，调用方按 1s 退避重试（上限 8 次）
 */
export function createSignFlow(psnName, cardNo) {
	return postRequest(distributorSignCreate, {
		psn_name: (psnName || '').trim(),
		card_no: (cardNo || '').trim().toUpperCase(),
		client_type: getClientType()
	}).then(res => {
		if (!res || !res.data) {
			return { ok: false, done: false, message: '网络异常，请稍后重试' }
		}
		const body = res.data
		const data = body.data && typeof body.data === 'object' ? body.data : {}
		if (body.code === 0) {
			const status = data.status === undefined ? null : parseInt(data.status)
			const signType = parseInt(data.sign_type) || SIGN_TYPE.FIRST
			// 已下发链接 → 正常打开
			if (data.sign_url) {
				return {
					ok: true,
					done: false,
					needRetry: false,
					signUrl: data.sign_url,
					shortUrl: data.short_url || '',
					status: status,
					signType,
					message: body.msg || ''
				}
			}
			// 链接未就绪 → 1s 退避重试（上限 8 次）
			if (status === SIGN_STATUS.CREATING) {
				return { ok: true, done: false, needRetry: true, signType, status, message: body.msg || '' }
			}
			// 幂等返回「已签署承诺书 / 已签署分销协议 / 已重新签署分销协议」→ 视为已完成
			return { ok: true, done: true, needRetry: false, signType, status, message: body.msg || '' }
		}
		return { ok: false, done: false, message: body.msg || '签署发起失败，请稍后重试' }
	}).catch(() => {
		return { ok: false, done: false, message: '网络异常，请稍后重试' }
	})
}

/**
 * 查询签署状态
 * @param {boolean} refresh 传 true 时服务端会主动向 e签宝核对一次（服务端已节流）
 * @returns {Promise<object|null>} 失败返回 null（调用方回退本地状态展示）
 */
export function fetchSignStatus(refresh) {
	return getRequest(distributorSignStatus, refresh ? { refresh: 1 } : {}).then(res => {
		if (!res || !res.data || res.data.code !== 0) return null
		const d = res.data.data || {}
		return {
			signStatus: parseInt(d.sign_status) || 0,
			signed: !!d.signed,
			resigned: !!d.resigned,
			signType: parseInt(d.sign_type) || 0,
			signTime: parseInt(d.sign_time) || 0,
			hasFile: !!d.has_file,
			canRetry: !!d.can_retry
		}
	}).catch(() => null)
}

/**
 * 获取已签协议文件的短期签名 URL（有效期 300s，禁止缓存）
 *
 * `page_images` 为**可选**字段（建议后端补充）：把已签 PDF 逐页转成图片后的
 * 签名 URL 数组。有它时 Android 可在 tab 内嵌展示且**签章 / 日期完整**；
 * 没有时 Android 退到系统 PDF 查看器（见 agreement.vue）。
 * @returns {Promise<{ok:boolean, fileUrl:string, pageImages:string[], expiresIn:number, signedTime:number, agreementVersion:string, message:string}>}
 */
export function fetchSignedFileUrl(params) {
	return getRequest(distributorSignFile, params || {}).then(res => {
		if (!res || !res.data) {
			return { ok: false, message: '网络异常，请稍后重试' }
		}
		const body = res.data
		if (body.code === 0 && body.data && body.data.file_url) {
			const d = body.data
			return {
				ok: true,
				fileUrl: d.file_url,
				// 后端可选下发：转好的页图（含注释层签章 / 日期）
				pageImages: Array.isArray(d.page_images) ? d.page_images.filter(u => !!u) : [],
				expiresIn: parseInt(d.expires_in) || 300,
				signedTime: parseInt(d.signed_time) || 0,
				agreementVersion: d.agreement_version || '',
				bizType: parseInt(d.biz_type) || 1
			}
		}
		return { ok: false, message: body.msg || '获取已签协议失败' }
	}).catch(() => {
		return { ok: false, message: '网络异常，请稍后重试' }
	})
}

/* ==================== 打开外链 / 文件 ==================== */

/**
 * 打开 e签宝签署页（外链）
 * App → 系统浏览器（人脸/活体校验在 web-view 中受限，见上游 §20.2）
 * H5  → 当前页跳转
 */
export function openSignUrl(url) {
	if (!url) return
	// #ifdef APP-PLUS
	plus.runtime.openURL(url)
	// #endif
	// #ifdef H5
	window.location.href = url
	// #endif
}

/**
 * 降级：用系统预览打开本地 PDF（唯一会离开当前页面的路径，仅作兜底）
 */
export function openDocumentFallback(localPath) {
	if (!localPath) return
	// #ifdef APP-PLUS
	uni.openDocument({
		filePath: localPath,
		fileType: 'pdf',
		showMenu: true,
		fail: () => {
			uni.showToast({ title: '打开失败，请重试', icon: 'none' })
		}
	})
	// #endif
}

/* ==================== 已签 PDF：下载到本地（pdf.js 渲染 / 系统查看器打开） ==================== */

/**
 * 下载已签 PDF 到本地（App 专用）
 * H5 恒返回 ''（由 iframe 直接渲染远端 URL）
 */
export function prepareSignedFile(fileUrl, onProgress) {
	if (!fileUrl) return Promise.resolve('')
	// #ifdef APP-PLUS
	// force: 用户主动发起的动作，忽略失败黑名单
	return Promise.resolve(
		cacheMedia(fileUrl, 0, { type: 'file', onProgress, force: true })
	).then(p => p || '').catch(() => '')
	// #endif
	// #ifndef APP-PLUS
	return Promise.resolve('')
	// #endif
}

/* ==================== 内置 pdf.js（Android 端渲染注释层签章） ==================== */

let _pdfJsBase = ''

/**
 * pdf.js 静态资源根路径（static/pdfjs/）
 * App：转成文件系统绝对路径（file:// 页面下 <script src> 可正常加载）
 * H5 ：/static/pdfjs/
 */
export function getPdfJsBase() {
	if (_pdfJsBase) return _pdfJsBase
	let base = '/static/pdfjs/'
	// #ifdef APP-PLUS
	try {
		base = plus.io.convertLocalFileSystemURL('_www/static/pdfjs/')
		if (base.charAt(base.length - 1) !== '/') base += '/'
	} catch (e) { /* 保持默认 */ }
	// #endif
	_pdfJsBase = base
	return base
}

/**
 * 读取本地文件为 base64（去掉 dataURL 前缀）
 * 供 renderjs 侧把 PDF 字节交给 pdf.js（避免 file:// 下 XHR 被同源策略拦截）
 */
export function readFileAsBase64(localPath) {
	if (!localPath) return Promise.resolve('')
	// #ifdef APP-PLUS
	return new Promise(resolve => {
		let url = localPath
		try {
			url = plus.io.convertLocalFileSystemURL(localPath)
		} catch (e) { /* 用原值兜底 */ }
		try {
			plus.io.resolveLocalFileSystemURL(url, entry => {
				entry.file(file => {
					const reader = new plus.io.FileReader()
					reader.onloadend = e => {
						const r = String((e && e.target && e.target.result) || '')
						const i = r.indexOf(',')
						resolve(i > -1 ? r.slice(i + 1) : '')
					}
					reader.onerror = () => resolve('')
					reader.readAsDataURL(file)
				}, () => resolve(''))
			}, () => resolve(''))
		} catch (e) {
			resolve('')
		}
	})
	// #endif
	// #ifndef APP-PLUS
	return Promise.resolve('')
	// #endif
}

/**
 * 清理历史版本遗留的页图临时目录（_doc/esign_pdf/）
 * 早期版本用系统 PdfRenderer 逐页渲染页图，现已统一改用内置 pdf.js，
 * 该目录不再产生；保留本函数仅用于清理老版本升级用户的残留文件。
 */
export function clearPdfCache() {
	// #ifdef APP-PLUS
	try {
		plus.io.resolveLocalFileSystemURL(plus.io.convertLocalFileSystemURL('_doc/esign_pdf'), entry => {
			entry.removeRecursively(() => { /* 成功 */ }, () => { /* 忽略 */ })
		}, () => { /* 目录不存在，忽略 */ })
	} catch (e) { /* 忽略 */ }
	// #endif
}


/**
 * H5：把远端 PDF 取成 blob objectURL（MIME 自控，不依赖 OSS 的 Content-Disposition）
 * 失败时返回 ''，调用方回退 iframe 直连
 */
export function renderSignedFileAsBlobUrl(fileUrl) {
	if (!fileUrl) return Promise.resolve('')
	// #ifdef H5
	return fetch(fileUrl)
		.then(r => r.blob())
		.then(b => URL.createObjectURL(new Blob([b], { type: 'application/pdf' })))
		.catch(() => '')
	// #endif
	// #ifndef H5
	return Promise.resolve('')
	// #endif
}

/** H5：触发浏览器另存（失败时回退新标签打开） */
export function downloadViaH5(fileUrl, fileName) {
	if (!fileUrl) return
	// #ifdef H5
	fetch(fileUrl)
		.then(r => r.blob())
		.then(b => {
			const url = URL.createObjectURL(new Blob([b], { type: 'application/pdf' }))
			const a = document.createElement('a')
			a.href = url
			a.download = fileName || '二级分销合作协议.pdf'
			document.body.appendChild(a)
			a.click()
			document.body.removeChild(a)
			setTimeout(() => URL.revokeObjectURL(url), 5000)
		})
		.catch(() => {
			window.open(fileUrl)
		})
	// #endif
}

/* ==================== 展示辅助 ==================== */

/** 下载文件名：二级分销合作协议-YYYYMMDD.pdf */
export function buildPdfFileName(signedTime) {
	const d = signedTime ? new Date(Number(signedTime) * 1000) : new Date()
	const p = n => (n < 10 ? '0' + n : '' + n)
	return '二级分销合作协议-' + d.getFullYear() + p(d.getMonth() + 1) + p(d.getDate()) + '.pdf'
}

/** Unix 秒 → YYYY-MM-DD */
export function formatSignDate(signedTime) {
	if (!signedTime) return ''
	const d = new Date(Number(signedTime) * 1000)
	const p = n => (n < 10 ? '0' + n : '' + n)
	return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate())
}

/** 跳转单篇协议富文本阅读页（签署前阅读材料，不改动其实现） */
export function goProtocolPage(id, title) {
	uni.navigateTo({
		url: '/pages/my/distributor/protocol?id=' + id + '&title=' + encodeURIComponent(title || '')
	})
}

export default {
	SIGN_STATUS,
	SIGN_TYPE,
	getClientType,
	isAppPlus,
	isSignDone,
	isSignRetryable,
	markSignOpened,
	hasSignOpened,
	clearSignOpened,
	resolveSignerAccount,
	resolveSignerName,
	validatePsnName,
	validateCardNo,
	createSignFlow,
	fetchSignStatus,
	fetchSignedFileUrl,
	openSignUrl,
	openDocumentFallback,
	prepareSignedFile,
	getPdfJsBase,
	readFileAsBase64,
	clearPdfCache,
	renderSignedFileAsBlobUrl,
	downloadViaH5,
	buildPdfFileName,
	formatSignDate,
	goProtocolPage
}
