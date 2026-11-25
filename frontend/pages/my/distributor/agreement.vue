<template>
	<view class="agreement-page">
		<!-- 顶部导航 -->
		<nav-bar title="我的协议" title-color="#000" background="#ffffff" @click-left="back" fixed>
			<template v-slot:left>
				<image src="/static/components/base-layout/back_black.png" class="leftImg" />
			</template>
		</nav-bar>

		<!-- 协议标签栏（固定在nav下方） -->
		<view class="tab-bar" :style="{top: navBarHeight + 'px'}">
			<view class="tab-item" v-for="(tab, i) in tabs" :key="i"
				:class="{active: currentTab === i}" @click="switchTab(i)">
				<text class="tab-text">{{tab.name}}</text>
				<view class="tab-line" v-if="currentTab === i"></view>
			</view>
		</view>

		<!-- ==================== 承诺书 / 管理规则：富文本（保持原样） ==================== -->
		<scroll-view v-if="currentTab !== 1" class="content-scroll" scroll-y>
			<view v-if="loading" class="loading-tip">加载中...</view>
			<mp-html v-else-if="content" class="content" :content="content" />
			<view v-else class="empty-tip">暂无内容</view>
		</scroll-view>

		<!-- ==================== 分销协议：tab 内直接渲染已签 PDF ====================
		     详见 doc/分销协议e签宝接入前端方案.md §6.1 ~ §6.7。
		     「已签署」的判定以 GET /distributor/sign/file 为准：
		       - 返回 file_url        → 已签署，渲染
		       - 「暂无已签署的协议」  → 未签署，仅文案
		       - 「协议文件生成中…」   → 归档中，可重试
		-->
		<view v-else class="pdf-pane">
			<!-- 未签署 -->
			<view v-if="pdfState === 'unsigned'" class="empty-tip">您还未签署分销协议</view>

			<!-- 换取 URL / 下载中 -->
			<view v-else-if="pdfState === 'loading'" class="loading-tip">
				协议加载中<text v-if="pdfProgress > 0"> {{ pdfProgress }}%</text>
			</view>

			<!-- 渲染中 -->
			<view v-else-if="pdfState === 'rendering'" class="loading-tip">协议渲染中…</view>

			<!-- 归档未完成 -->
			<view v-else-if="pdfState === 'archiving'" class="empty-tip">
				协议文件生成中，请稍后重试
				<text class="pdf-retry" @click="loadPdf(true)">重试</text>
			</view>

			<!-- 失败 -->
			<view v-else-if="pdfState === 'error'" class="empty-tip">
				{{ pdfErrMsg || '协议加载失败' }}
				<text class="pdf-retry" @click="loadPdf(true)">重新加载</text>
				<text v-if="pdfFallbackPath" class="pdf-retry" @click="openInSystem">在系统预览中打开</text>
			</view>

			<!-- 渲染成功 -->
			<template v-else-if="pdfState === 'ready'">
				<!-- #ifdef APP-PLUS -->
				<!-- App ①：后端转好的页图（若 /sign/file 下发了 page_images），签章完整 -->
				<scroll-view v-if="pdfPages.length" class="pdf-scroll" scroll-y>
					<image v-for="(p, idx) in pdfPages" :key="idx" class="pdf-page" :src="p" mode="widthFix"
						@click="previewPage(idx)" />
				</scroll-view>
				<!-- App ②：内置 pdf.js（Android / iOS 统一）。
				     为什么 iOS 也用它：WKWebView 内嵌 PDF 时是由 WebKit 渲染成原生视图
				     （WKPDFView），其「屏宽适配」与「多页滚动」都在原生内部完成、CSS 无法干预，
				     实测只显示第一页且不自适应；而 pdf.js 是纯 canvas + DOM，滚动与缩放
				     完全由我们的 CSS 掌控。
				     宿主用独立 class 定位：App 端 this.$el 不保证是可挂载子节点的 DOM 元素。 -->
				<view v-else class="pdf-embed yk-pdfjs-host" :pdf-data="pdfData"
					:change:pdf-data="pdfRender.loadPdfJs"></view>
				<!-- #endif -->

				<!-- #ifdef H5 -->
				<!-- H5：内嵌 iframe（blob objectURL 优先，回退直连签名 URL） -->
				<view class="pdf-frame-wrap">
					<iframe class="pdf-iframe" :src="pdfIframeSrc" frameborder="0"></iframe>
				</view>
				<!-- #endif -->

				<view class="pdf-bar">
					<view class="pdf-btn" :class="{ loading: pdfDownloading }" @click="downloadPdf">
						<text v-if="pdfDownloading" class="pdf-btn-spin"></text>{{ pdfBtnText }}
					</view>
				</view>
			</template>

			<!-- pdf.js 渲染失败时的兜底引导：改用系统 PDF 查看器
			     （系统查看器能完整渲染注释层的签章与日期） -->
			<template v-else-if="pdfState === 'system'">
				<view class="pdf-system">
					<view class="pdf-system-icon">📄</view>
					<view class="pdf-system-title">协议已在系统预览中打开</view>
					<view class="pdf-system-desc">可在预览界面查看完整签章与签署日期，并使用右上角「分享 / 保存到文件」下载</view>
					<view class="pdf-system-btn" @click="openInSystem">再次打开</view>
				</view>
				<view class="pdf-bar">
					<view class="pdf-btn" :class="{ loading: pdfDownloading }" @click="downloadPdf">
						<text v-if="pdfDownloading" class="pdf-btn-spin"></text>{{ pdfBtnText }}
					</view>
				</view>
			</template>

			<!-- 兜底：未进入任何明确状态时按加载中处理 -->
			<view v-else class="loading-tip">加载中...</view>
		</view>
	</view>
</template>

<script>
	import { articleText } from "@/api"
	import { getRequest } from '@/utils/net'
	import {
		isAppPlus,
		fetchSignedFileUrl,
		prepareSignedFile,
		clearPdfCache,
		renderSignedFileAsBlobUrl,
		downloadViaH5,
		openDocumentFallback,
		buildPdfFileName,
		getPdfJsBase,
		readFileAsBase64
	} from '@/utils/esign'

	// 已渲染结果复用窗口（签名 URL 有效期 300s，留 50s 余量）
	const REUSE_WINDOW = 250000

	export default {
		data() {
			return {
				// 状态栏高度 + 导航栏高度(44px)
				navBarHeight: uni.getSystemInfoSync().statusBarHeight + 44,
				tabs: [
					{ name: '承诺书', id: 5 },
					{ name: '分销协议', id: 7 },
					{ name: '管理规则', id: 6 }
				],
				currentTab: 0,
				content: '',
				loading: false,
				// 缓存已加载的内容，避免重复请求
				cache: {},

				// ===== 分销协议 PDF（tab 内渲染） =====
				// idle=未加载 loading=取件下载中 rendering=渲染中 ready=可展示
				// system=已交给系统 PDF 查看器（内嵌渲染不可用时的兜底）
				// unsigned=未签署 archiving=归档中 error=失败
				pdfState: 'idle',
				pdfProgress: 0,
				pdfPageImages: [], // 后端转好的页图（App 内嵌展示用，含签章）
				pdfPages: [], // 实际用于展示的图片路径
				pdfLocalPath: '', // App：已下载到本地的 PDF 路径
				pdfFallbackPath: '', // 降级入口（本地 PDF）
				pdfFileUrl: '', // ⚠️ 仅内存态，禁止落 storage / 日志 / 埋点
				pdfIframeSrc: '', // H5：blob objectURL 或签名 URL
				pdfData: null, // App：交给 renderjs 用 pdf.js 渲染的 { base64, base }
				pdfDownloading: false, // 「下载 PDF」进行中（按钮 loading 态）
				pdfErrMsg: '',
				pdfSignedTime: 0,
				pdfLoadedAt: 0,
				// 「下载 PDF」进度（uni.downloadFile 的 onProgressUpdate）
				pdfDownloadProgress: 0
			}
		},
		computed: {
			// 下载按钮文案：正在下载 n% / 下载 PDF
			pdfBtnText() {
				if (!this.pdfDownloading) return '下载 PDF'
				return this.pdfDownloadProgress > 0 ? '正在下载 ' + this.pdfDownloadProgress + '%' : '正在下载…'
			}
		},
		onLoad(options) {
			// 深链支持：agreement?tab=1 直接定位到「分销协议」
			if (options && options.tab !== undefined && options.tab !== '') {
				const idx = parseInt(options.tab)
				if (!isNaN(idx) && idx >= 0 && idx < this.tabs.length) {
					this.currentTab = idx
				}
			}
			this.loadCurrentTab()
		},
		onShow() {
			// 签署完成返回后：分销协议 tab 需要重新取件
			// （已就绪 / 加载中 / 已交给系统查看器时不重复加载）
			const settled = ['ready', 'loading', 'rendering', 'system']
			if (this.currentTab === 1 && settled.indexOf(this.pdfState) === -1) {
				this.loadPdf(false)
			}
		},
		onUnload() {
			// 清理页图临时目录与内存中的签名 URL / PDF 数据
			clearPdfCache()
			this.pdfFileUrl = ''
			this.pdfIframeSrc = ''
			this.pdfData = null
		},
		methods: {
			back() {
				uni.navigateBack()
			},
			switchTab(i) {
				if (this.currentTab === i) return
				this.currentTab = i
				this.loadCurrentTab()
			},
			loadCurrentTab() {
				if (this.currentTab === 1) {
					this.loadPdf(false)
				} else {
					this.loadContent()
				}
			},

			/* ==================== 承诺书 / 管理规则（原逻辑不变） ==================== */
			loadContent() {
				let tab = this.tabs[this.currentTab]
				// 命中缓存
				if (this.cache[tab.id]) {
					this.content = this.cache[tab.id]
					return
				}
				this.loading = true
				this.content = ''
				getRequest(articleText, { id: tab.id }).then(res => {
					this.loading = false
					if (res && res.data && res.data.code == 0) {
						let details = res.data.data && res.data.data.details
						let html = details ? (details.content || '') : ''
						this.content = html
						this.cache[tab.id] = html
					} else {
						uni.showToast({ title: (res && res.data && res.data.msg) || '加载失败', icon: 'none' })
					}
				}).catch(() => {
					this.loading = false
				})
			},

			/* ==================== 分销协议：加载已签 PDF ==================== */
			/**
			 * @param {Boolean} force 忽略复用窗口，强制重新取件
			 */
			loadPdf(force) {
				if (this.pdfState === 'loading' || this.pdfState === 'rendering') return
				// 复用本次会话已渲染结果（§6.6）
				if (!force && (this.pdfState === 'ready' || this.pdfState === 'system')
					&& (Date.now() - this.pdfLoadedAt) < REUSE_WINDOW) {
					return
				}
				this.pdfState = 'loading'
				this.pdfProgress = 0
				this.pdfErrMsg = ''
				this.pdfFallbackPath = ''
				this.pdfPageImages = []
				this.pdfPages = []

				fetchSignedFileUrl().then(r => {
					if (!r.ok) {
						this.resolveFetchFail(r.message)
						return
					}
					this.pdfFileUrl = r.fileUrl
					this.pdfSignedTime = r.signedTime
					// 后端转好的页图（可选字段，含注释层的签章 / 日期）
					this.pdfPageImages = r.pageImages || []
					this.render(r.fileUrl)
				})
			},

			// 取件失败：区分「未签署 / 归档中 / 其它错误」
			resolveFetchFail(message) {
				const msg = message || ''
				if (msg.indexOf('暂无') > -1) {
					this.pdfState = 'unsigned'
					return
				}
				if (msg.indexOf('生成中') > -1) {
					this.pdfState = 'archiving'
					return
				}
				this.pdfState = 'error'
				this.pdfErrMsg = msg || '协议加载失败'
			},

			// 按端渲染：App 先落本地再逐页渲染为图片；H5 走 iframe
			render(fileUrl) {
				if (isAppPlus()) {
					this.renderApp(fileUrl)
				} else {
					this.renderH5(fileUrl)
				}
			},

			// App 端（Android / iOS 统一）
			//
			// 电子签章 / 签署日期都在 PDF 的【注释层】，各渲染器的支持情况：
			//   · Android 系统 PdfRenderer：完全不能渲染注释（无开关可控制）
			//   · iOS WKWebView 内嵌 PDF ：能渲染，但由 WebKit 原生视图负责画与滚动，
			//     屏宽适配与多页滚动 CSS 管不到，实测只出第一页
			//   · pdf.js                 ：canvas 绘制 widget 外观（已 patch HIDDEN +
			//     renderInteractiveForms:false），滚动与缩放完全由我们的 CSS 掌控 ✅
			// 因此两端统一：
			//   ① 后端若在 /distributor/sign/file 下发 page_images（转好的页图）→ 直接用
			//   ② 否则用内置 pdf.js 渲染
			//   ③ pdf.js 不可用 → 退系统 PDF 查看器
			renderApp(fileUrl) {
				if (this.pdfPageImages.length) {
					this.pdfPages = this.pdfPageImages
					this.pdfState = 'ready'
					this.pdfLoadedAt = Date.now()
					return
				}
				this.renderAppPdfJs(fileUrl)
			},

			// App 主路径：下载 → base64 → renderjs 侧 pdf.js（能渲染注释层签章 / 日期）
			renderAppPdfJs(fileUrl) {
				this.pdfState = 'loading'
				prepareSignedFile(fileUrl, (progress) => {
					this.pdfProgress = progress || 0
				}).then(localPath => {
					if (!localPath) {
						this.pdfState = 'error'
						this.pdfErrMsg = '协议加载失败'
						return
					}
					this.pdfLocalPath = localPath
					this.pdfFallbackPath = localPath
					this.pdfState = 'rendering'
					readFileAsBase64(localPath).then(base64 => {
						if (!base64) {
							this.onPdfViewerFail('协议文件读取失败')
							return
						}
						this.pdfState = 'ready'
						this.pdfLoadedAt = Date.now()
						// 先置 null 再下一帧赋值，形成一次真实的属性变化以触发 renderjs 的 change
						this.pdfData = null
						this.$nextTick(() => {
							this.pdfData = { base64: base64, base: getPdfJsBase() }
						})
					})
				})
			},

			// pdf.js 渲染成功（renderjs 回调）
			onPdfViewerReady() {
				// 无需额外处理，占位便于后续埋点
			},

			// pdf.js 不可用（资源加载失败 / 解析失败）→ 退系统 PDF 查看器（签章同样完整）
			onPdfViewerFail(msg) {
				console.warn('[agreement] pdf.js 渲染失败，降级系统预览：', msg)
				this.pdfState = 'system'
				if (this.pdfLocalPath) {
					openDocumentFallback(this.pdfLocalPath)
				} else {
					this.pdfState = 'error'
					this.pdfErrMsg = '协议加载失败'
				}
			},

			renderH5(fileUrl) {
				renderSignedFileAsBlobUrl(fileUrl).then(blobUrl => {
					// blob 被 CORS 拦截时回退 iframe 直连签名 URL
					this.pdfIframeSrc = blobUrl || fileUrl
					this.pdfState = 'ready'
					this.pdfLoadedAt = Date.now()
				})
			},

			/* ==================== 交互 ==================== */

			// 点页图 → 全屏预览 + 缩放（复用工程既有能力）
			previewPage(index) {
				if (!this.pdfPages.length) return
				uni.previewImage({
					urls: this.pdfPages,
					current: index
				})
			},

			// 降级：用系统预览打开本地 PDF（唯一会离开本页的路径）
			openInSystem() {
				if (!this.pdfFallbackPath) return
				openDocumentFallback(this.pdfFallbackPath)
			},

			/**
			 * 底部「下载 PDF」
			 * App：uni.downloadFile 下载 → uni.openDocument 交系统 PDF 查看器打开
			 *      （系统查看器右上「分享 / 保存到文件」由用户自行另存）
			 * H5 ：浏览器另存（blob + a[download]）
			 * 复用：渲染阶段已落本地的文件直接打开，不重复下载。
			 */
			downloadPdf() {
				if (this.pdfDownloading) return

				// ① App 已有本地文件（渲染阶段已下载）→ 直接打开，避免重复下载
				if (isAppPlus() && this.pdfLocalPath) {
					openDocumentFallback(this.pdfLocalPath)
					return
				}
				if (!this.pdfFileUrl) {
					uni.showToast({ title: '协议文件不可用，请重新加载', icon: 'none' })
					return
				}

				// ② H5：浏览器另存
				if (!isAppPlus()) {
					downloadViaH5(this.pdfFileUrl, buildPdfFileName(this.pdfSignedTime))
					uni.showToast({ title: '已开始下载，请在浏览器「下载内容」中查看', icon: 'none', duration: 2500 })
					return
				}

				// ③ App：用 uni 的下载接口把 PDF 取到本地，再交系统查看器打开
				this.pdfDownloading = true
				this.pdfDownloadProgress = 0
				const task = uni.downloadFile({
					url: this.pdfFileUrl,
					success: (res) => {
						if (res.statusCode !== 200 || !res.tempFilePath) {
							uni.showToast({ title: '下载失败，请稍后重试', icon: 'none' })
							return
						}
						// 记录本地路径：本次会话内再次点击直接打开，不重复下载
						this.pdfLocalPath = res.tempFilePath
						this.pdfFallbackPath = res.tempFilePath
						openDocumentFallback(res.tempFilePath)
					},
					fail: () => {
						uni.showToast({ title: '下载失败，请检查网络后重试', icon: 'none' })
					},
					complete: () => {
						this.pdfDownloading = false
					}
				})
				// 进度回显到按钮（uni.downloadFile 返回 DownloadTask）
				if (task && typeof task.onProgressUpdate === 'function') {
					task.onProgressUpdate((res) => {
						this.pdfDownloadProgress = (res && res.progress) || 0
					})
				}
			}
		}
	}
</script>

<!--
  App 端内嵌 PDF（renderjs）—— Android / iOS 统一走内置 pdf.js
  ==================================================================
  背景：电子签章 / 签署日期都在 PDF 的【注释层（annotation）】，各渲染器表现：
    · Android 系统 android.graphics.pdf.PdfRenderer → 完全不渲染注释，无开关可控
    · iOS WKWebView 内嵌 PDF → 由 WebKit 原生视图（WKPDFView）绘制与滚动，
      「屏宽适配」「多页滚动」CSS 无法干预，实测只显示第一页且不自适应
    · pdf.js → canvas 绘制 widget 外观，滚动与缩放完全由我们的 CSS 掌控 ✅
  所以两端统一用 pdf.js：

    `loadPdfJs`：动态加载 static/pdfjs 下的 pdf.js（UMD），PDF 字节由逻辑层读成
                 base64 传入，交给 pdf.js 渲染。已对 pdf.js 做两处本地 patch
                 （见 pdf.worker.js 内的 [YK-PATCH]）：去掉签名域 HIDDEN 标记、
                 _isViewable 忽略 HIDDEN，否则电子签章不会显示。

  触发方式：`:change:pdf-data="pdfRender.loadPdfJs"` —— 逻辑层先置 null、下一帧再
  赋真值，制造一次真实的属性变化以触发 change（首次创建元素时 change 不会触发）。

  pdf.js 资源清单（static/pdfjs/，约 2.7MB）：
    build/pdf.js、build/pdf.worker.js、web/pdf_viewer.js、
    web/pdf_viewer.css、web/images/*
  说明 1：pdf.worker 在 file:// 协议下可能无法创建 Worker，pdf.js 会自动回退到
          主线程（fake worker），功能不受影响。
  说明 2：宿主元素不用 this.$el —— App 端它不是可挂载子节点的 DOM 元素，
          appendChild 会抛 "This node type does not support this method"，
          故改用 class 选择器定位（参考 pages/kf/kf.vue 的做法）。
-->
<script module="pdfRender" lang="renderjs">
	// cmaps / standard_fonts 走 CDN：App 端页面是 file:// 协议，XHR 读本地目录会被
	// 同源策略拦截；且 e签宝生成的 PDF 通常已内嵌字体，此处仅作万无一失的兜底。
	const CMAP_CDN = 'https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/cmaps/'
	const FONT_CDN = 'https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/standard_fonts/'

	export default {
		methods: {
			/**
			 * 定位宿主 DOM 节点。
			 * ⚠️ 不要直接用 this.$el：App 端（Android）真机上它不是可挂载子节点的
			 * DOM 元素，appendChild 会抛
			 * "Failed to execute 'appendChild' on 'Node': This node type does not support this method"。
			 * 这里按项目既有做法（pages/kf/kf.vue）用 class 选择器定位。
			 */
			findHost(selector) {
				let host = null
				try {
					host = document.querySelector(selector)
				} catch (e) {
					host = null
				}
				if (!host) {
					try {
						const el = this.$el
						if (el && el.nodeType === 1) host = el
					} catch (e) { /* 忽略 */ }
				}
				if (host) {
					console.log('[pdfRender] host =', host.nodeName, 'nodeType=' + host.nodeType)
				}
				return host
			},

			/* ========== App（Android / iOS 统一）：内置 pdf.js 渲染（注释层签章可见） ========== */
			/**
			 * @param {Object} payload { base64: PDF 字节的 base64, base: static/pdfjs 根路径 }
			 */
			loadPdfJs(payload, oldValue, ownerInstance) {
				if (!payload || !payload.base64) return
				if (ownerInstance) this._owner = ownerInstance
				this._base = payload.base || this._base || ''
				this.ensureLibs()
					.then(libs => this.mountPdfJs(payload.base64, libs))
					.catch(err => this.reportFail(err && err.message ? err.message : String(err)))
			},

			// 懒加载 pdf.js / pdf_viewer 的 js 与 css（只加载一次）
			//
			// 版本说明：这里用的是 pdfjs-dist@2.4.456 的 **es5/** 构建。
			// v3.x（含它的 legacy 构建）会用到 `#私有方法`（Chrome 84+）、逻辑赋值、
			// globalThis 等语法，在大量 Android 10/11 设备的系统 WebView 上会直接
			// 抛 SyntaxError（真机已复现：`Unexpected token '(' at pdf_viewer.js:298`）。
			// v2.4.456 的 es5 构建是纯 ES5 + class（Chrome 49+），兼容面最广。
			ensureLibs() {
				if (this._libs) return Promise.resolve(this._libs)
				if (this._libsPromise) return this._libsPromise
				const base = this._base
				this._libsPromise = this.loadStyle(base + 'web/pdf_viewer.css')
					.then(() => this.polyfillGlobalThis())
					.then(() => this.loadScript(base + 'build/pdf.js'))
					.then(() => this.loadScript(base + 'web/pdf_viewer.js'))
					.then(() => {
						const pdfjsLib = window.pdfjsLib
						const pdfjsViewer = window.pdfjsViewer
						if (!pdfjsLib || !pdfjsViewer) throw new Error('pdfjsLib / pdfjsViewer 未挂载')
						// file:// 下 Worker 可能被拦，pdf.js 会自动回退主线程（fake worker）
						try {
							pdfjsLib.GlobalWorkerOptions.workerSrc = base + 'build/pdf.worker.js'
						} catch (e) { /* 忽略，走 fake worker */ }
						this._libs = { pdfjsLib: pdfjsLib, pdfjsViewer: pdfjsViewer }
						return this._libs
					})
					.catch(err => {
						this._libsPromise = null
						throw err
					})
				return this._libsPromise
			},

			// 老 WebView 兼容：v2.4 es5 构建里引用了 globalThis（该全局对象 Chrome 71+ 才有）。
			// 它只是运行时全局标识符、不是语法，补一个指向 window 的等价引用即可。
			polyfillGlobalThis() {
				try {
					if (typeof globalThis === 'undefined') {
						window.globalThis = window
					}
				} catch (e) { /* 忽略 */ }
				return Promise.resolve()
			},

			loadScript(src) {
				return new Promise((resolve, reject) => {
					const exist = document.querySelector('script[data-yk-src="' + src + '"]')
					if (exist) {
						if (exist.getAttribute('data-loaded') === '1') return resolve()
						exist.addEventListener('load', () => resolve())
						exist.addEventListener('error', () => reject(new Error('资源加载失败：' + src)))
						return
					}
					const s = document.createElement('script')
					s.setAttribute('data-yk-src', src)
					s.src = src
					s.onload = () => {
						s.setAttribute('data-loaded', '1')
						resolve()
					}
					s.onerror = () => reject(new Error('资源加载失败：' + src))
					document.head.appendChild(s)
				})
			},

			loadStyle(href) {
				return new Promise(resolve => {
					if (document.querySelector('link[data-yk-href="' + href + '"]')) return resolve()
					const l = document.createElement('link')
					l.rel = 'stylesheet'
					l.setAttribute('data-yk-href', href)
					l.href = href
					l.onload = () => resolve()
					l.onerror = () => resolve() // 样式失败不阻断渲染
					document.head.appendChild(l)
				})
			},

			b64ToBytes(b64) {
				const bin = atob(b64)
				const len = bin.length
				const bytes = new Uint8Array(len)
				for (let i = 0; i < len; i++) bytes[i] = bin.charCodeAt(i)
				return bytes
			},

			mountPdfJs(base64, libs) {
				const host = this.findHost('.yk-pdfjs-host')
				if (!host) {
					this.reportFail('未找到 PDF 宿主元素')
					return
				}
				this.unmount()
				const pdfjsLib = libs.pdfjsLib
				const pdfjsViewer = libs.pdfjsViewer

				// pdf_viewer 需要的 DOM 骨架：滚动容器 + class="pdfViewer" 的挂载点
				const container = document.createElement('div')
				container.style.cssText = 'position:absolute;top:0;left:0;right:0;bottom:0;' +
					'overflow:auto;-webkit-overflow-scrolling:touch;background:#f5f5f5;'
				const viewerEl = document.createElement('div')
				viewerEl.className = 'pdfViewer'
				viewerEl.style.cssText = 'position:relative;width:100%;'
				container.appendChild(viewerEl)
				host.appendChild(container)
				this._container = container

				const eventBus = new pdfjsViewer.EventBus()
				const linkService = new pdfjsViewer.PDFLinkService({ eventBus: eventBus })
				// ⚠️ 电子签章（Sig 签名域）能否显示，取决于下面两个开关：
				//
				//  ① annotationLayerFactory 必须传 —— PDFViewer 构造里是
				//     `this.annotationLayerFactory = options.annotationLayerFactory`，
				//     不传就完全不创建注释层，其它类型注释会整体丢失。
				//
				//  ② renderInteractiveForms 必须为 **false** —— pdf.js 里 canvas 与 DOM
				//     注释层是「二选一」关系，不能同时画：
				//       · false：canvas 绘制 widget 的外观流（WidgetAnnotation.getOperatorList
				//                会走基类，把 appearance 画出来）→ 电子签章可见 ✅
				//                DOM 层因 isRenderable=false 跳过，也不会有遮挡/输入框；
				//       · true ：WidgetAnnotation.getOperatorList 直接返回空 OperatorList
				//                （canvas 不画外观），而 DOM 层对 Sig 类型只创建空 div
				//                → 签章完全不显示 ❌（曾经踩过这个坑）
				const annotationLayerFactory = new pdfjsViewer.DefaultAnnotationLayerFactory()
				const viewer = new pdfjsViewer.PDFViewer({
					container: container,
					viewer: viewerEl,
					eventBus: eventBus,
					linkService: linkService,
					textLayerMode: 0,
					removePageBorders: false,
					annotationLayerFactory: annotationLayerFactory,
					renderInteractiveForms: false
				})
				linkService.setViewer(viewer)
				this._viewer = viewer
				this._eventBus = eventBus

				// 首屏适配屏宽：必须等首页 viewport 就绪（pagesinit）后再设。
				// 若在 setDocument 之后立即设，页面还没创建 → 'page-width' 算不出来
				// 会回退成 scale=1，A4（595pt 宽）就会撑出手机屏幕。
				this._onPagesInit = () => {
					this.fitToWidth()
					// 双保险：个别机型上 pagesinit 时容器宽度可能尚未稳定
					requestAnimationFrame(() => this.fitToWidth())
					setTimeout(() => this.fitToWidth(), 300)
					this.reportReady()
				}
				eventBus.on('pagesinit', this._onPagesInit)
				// 横竖屏切换 / 容器尺寸变化后重新适配
				this._onResize = () => this.fitToWidth()
				window.addEventListener('resize', this._onResize)

				pdfjsLib.getDocument({
					data: this.b64ToBytes(base64),
					cMapUrl: CMAP_CDN,
					cMapPacked: true,
					standardFontDataUrl: FONT_CDN
				}).promise.then(doc => {
					this._pdfDoc = doc
					viewer.setDocument(doc)
					linkService.setDocument(doc, null)
					this.dumpAnnotations(doc)
				}).catch(err => {
					this.reportFail(err && err.message ? err.message : String(err))
				})
			},

			/**
			 * 诊断输出：把第 1 页的注释摘要打到控制台。
			 * 用于定位「电子签章不显示」—— 关键看 subtype / fieldType / hasAppearance / flags / viewable。
			 *   flags=2 表示 HIDDEN（应为 0，若为 2 说明 patch 未生效或 PDF 自身带 HIDDEN）
			 *   hasAppearance=false 说明该域没有外观流，pdf.js 无法画出签章
			 *   注释数=0 说明签章根本不是注释形式（而是页面内容），需要换思路
			 * 确认稳定后可删除本方法。
			 */
			dumpAnnotations(doc) {
				try {
					doc.getPage(1).then(page => page.getAnnotations()).then(list => {
						const arr = list || []
						console.log('[pdfRender] 第1页注释数 = ' + arr.length)
						arr.slice(0, 12).forEach((a, i) => {
							console.log('[pdfRender] annot[' + i + ']'
								+ ' subtype=' + a.subtype
								+ ' fieldType=' + a.fieldType
								+ ' fieldName=' + a.fieldName
								+ ' hasAppearance=' + a.hasAppearance
								+ ' flags=' + a.flags
								+ ' viewable=' + a.viewable
								+ ' rect=' + JSON.stringify(a.rect))
						})
					}).catch(e => {
						console.log('[pdfRender] 读取注释失败：' + (e && e.message))
					})
				} catch (e) { /* 忽略 */ }
			},

			// 让页面宽度恰好铺满容器
			fitToWidth() {
				const viewer = this._viewer
				if (!viewer) return
				try {
					viewer.currentScaleValue = 'page-width'
				} catch (e) {
					console.warn('[pdfRender] 适配屏宽失败：' + (e && e.message))
				}
			},

			reportReady() {
				if (this._owner && this._owner.callMethod) this._owner.callMethod('onPdfViewerReady')
			},

			reportFail(msg) {
				console.warn('[pdfRender] ' + msg)
				if (this._owner && this._owner.callMethod) this._owner.callMethod('onPdfViewerFail', msg)
			},

			unmount() {
				// 解绑 pdf.js 事件与窗口监听
				try {
					if (this._eventBus && this._onPagesInit) {
						this._eventBus.off('pagesinit', this._onPagesInit)
					}
				} catch (e) { /* 忽略 */ }
				this._onPagesInit = null
				if (this._onResize) {
					try {
						window.removeEventListener('resize', this._onResize)
					} catch (e) { /* 忽略 */ }
					this._onResize = null
				}
				this._eventBus = null
				// 销毁 pdf.js 视图
				try {
					if (this._viewer) {
						this._viewer.cleanup()
						this._viewer = null
					}
				} catch (e) { /* 忽略 */ }
				try {
					if (this._pdfDoc) {
						this._pdfDoc.destroy()
						this._pdfDoc = null
					}
				} catch (e) { /* 忽略 */ }
				if (this._container && this._container.parentNode) {
					this._container.parentNode.removeChild(this._container)
				}
				this._container = null
			}
		},
		unmounted() {
			this.unmount()
		}
	}
</script>

<style lang="less" scoped>
	page {
		background: #f5f5f5;
	}

	.agreement-page {
		// 固定视口高度 + 内部各自滚动：PDF 区（iframe / 页图流）需要确定高度才能滚动
		height: 100vh;
		display: flex;
		flex-direction: column;
		overflow: hidden;

		// 标签栏（固定在nav下方）
		.tab-bar {
			position: fixed;
			left: 0;
			right: 0;
			z-index: 99;
			display: flex;
			background: #ffffff;
			border-bottom: 2rpx solid #f2f2f2;

			.tab-item {
				flex: 1;
				display: flex;
				flex-direction: column;
				align-items: center;
				padding: 24rpx 0 20rpx;
				position: relative;

				.tab-text {
					font-size: 30rpx;
					color: #666666;
				}

				.tab-line {
					margin-top: 12rpx;
					width: 48rpx;
					height: 4rpx;
					border-radius: 4rpx;
					background: #ff5500;
				}

				&.active {
					.tab-text {
						color: #ff5500;
						font-weight: 600;
					}
				}
			}
		}

		// 内容滚动区（留出tab-bar高度 + 间距）
		.content-scroll {
			flex: 1;
			min-height: 0;
			background: #ffffff;
			padding-top: 120rpx;

			.content {
				padding: 30rpx;
				font-size: 28rpx;
				color: #454545;
				line-height: 44rpx;
				word-break: break-all;
			}

			.loading-tip,
			.empty-tip {
				padding: 80rpx 0;
				text-align: center;
				color: #999999;
				font-size: 28rpx;
			}
		}

		// ===== 分销协议：PDF 区（tab 内容区，非 scroll-view 外层） =====
		.pdf-pane {
			flex: 1;
			min-height: 0; // 允许在内容超高时收缩，保证内部滚动区拿到确定高度
			background: #ffffff;
			padding-top: 120rpx;
			display: flex;
			flex-direction: column;
			overflow: hidden;

			.loading-tip,
			.empty-tip {
				padding: 80rpx 30rpx;
				text-align: center;
				color: #999999;
				font-size: 28rpx;
				line-height: 44rpx;
			}

			.pdf-retry {
				margin-left: 16rpx;
				color: #ff5500;
			}

			// App(Android)：页图流（本层即唯一滚动容器，禁止再嵌一层 scroll-view）
			.pdf-scroll {
				flex: 1;
				min-height: 0;
				overflow: hidden;

				.pdf-page {
					display: block;
					width: 100%;
					border-bottom: 1rpx solid #f2f2f2;
				}
			}

			// App(iOS)：WKWebView 内嵌 PDF（iframe 由 renderjs 插入，样式走行内）
			.pdf-embed {
				flex: 1;
				min-height: 0;
				position: relative;
				background: #ffffff;
				overflow: hidden;
			}

			// H5：iframe 必须铺满「确定高度」的容器，否则 PDF 阅读器内容会被裁掉且无法滚动
			.pdf-frame-wrap {
				flex: 1;
				min-height: 0;
				position: relative;
				background: #ffffff;
				overflow: hidden;

				.pdf-iframe {
					position: absolute;
					top: 0;
					left: 0;
					width: 100%;
					height: 100%;
					border: 0;
					display: block;
				}
			}

			// Android 无内嵌能力时的引导态（已交给系统 PDF 查看器）
			.pdf-system {
				flex: 1;
				min-height: 0;
				display: flex;
				flex-direction: column;
				align-items: center;
				justify-content: center;
				padding: 0 60rpx;

				.pdf-system-icon {
					font-size: 96rpx;
					line-height: 1;
				}

				.pdf-system-title {
					margin-top: 36rpx;
					font-size: 30rpx;
					color: #333333;
					text-align: center;
				}

				.pdf-system-desc {
					margin-top: 16rpx;
					font-size: 26rpx;
					color: #999999;
					line-height: 42rpx;
					text-align: center;
				}

				.pdf-system-btn {
					margin-top: 48rpx;
					width: 320rpx;
					height: 80rpx;
					border-radius: 40rpx;
					display: flex;
					align-items: center;
					justify-content: center;
					font-size: 28rpx;
					color: #ff5500;
					border: 2rpx solid #ff5500;
					background: #ffffff;
				}
			}

			// 底部操作条（与 protocol.vue 同规格）
			.pdf-bar {
				flex-shrink: 0;
				background: #ffffff;
				border-top: 1rpx solid #f2f2f7;
				padding: 12rpx 30rpx;
				padding-bottom: calc(12rpx + constant(safe-area-inset-bottom));
				padding-bottom: calc(12rpx + env(safe-area-inset-bottom));

				.pdf-btn {
					height: 88rpx;
					border-radius: 44rpx;
					display: flex;
					align-items: center;
					justify-content: center;
					font-size: 32rpx;
					font-weight: 500;
					color: #ffffff;
					background-image: linear-gradient(90deg, #ff8345 0%, #ff5500 100%);

					// 下载中：降透明度 + 内置转圈，明确「正在处理」的反馈
					&.loading {
						opacity: 0.75;
					}

					.pdf-btn-spin {
						width: 30rpx;
						height: 30rpx;
						margin-right: 12rpx;
						border: 4rpx solid rgba(255, 255, 255, 0.5);
						border-top-color: #ffffff;
						border-radius: 50%;
						animation: pdf-spin 0.8s linear infinite;
					}
				}
			}
		}
	}

	@keyframes pdf-spin {
		from {
			transform: rotate(0deg);
		}

		to {
			transform: rotate(360deg);
		}
	}
</style>
