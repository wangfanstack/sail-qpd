layui.define([], function (exports) {
    var $ = layui.$
        , common = layui.common
    layui.link(PATH_CONFIG.ckeditor5)

    /**
     * 阿里云 OSS 直传适配器（CKEditor5 UploadAdapter 实现）
     *
     * 背景：原实现（OSS 封装类 + 适配器 + FileRepository 挂载插件）是被编译进
     * public/static/plugs/ckeditor5/ 构建产物里的，随构建一起打包、无法单独维护；
     * 一旦重新构建编辑器（补齐 Alignment / FontSize / FontColor 等插件）就会丢失上传能力。
     * 这里改为项目自有实现，通过官方公开 API
     * `editor.plugins.get('FileRepository').createUploadAdapter` 在运行时挂载，
     * 从而与具体构建解耦：任何 ckeditor5 构建（含后续重新构建）均可直接复用。
     *
     * 行为与原内置实现保持一致：
     * - STS 临时凭证取自 config.aliyunUpload.stsUrl
     * - 文件名 = 毫秒时间戳 + 原扩展名
     * - 上传目录默认按日期分目录 editor/YYYY/MM/（原实现为固定 /test/），
     *   可通过 config.aliyunUpload.dir 覆盖，支持 {Y}/{m}/{d} 占位符
     * - 小于 5MB 走 put，大于等于 5MB 走分片上传（parallel 5 / partSize 1MB）
     * - 成功后以 OSS 返回的 res.url 作为图片地址
     */
    const MULTIPART_THRESHOLD = 5 * 1024 * 1024;

    function AliyunUploadAdapter(loader, options, OssSdk) {
        this.loader = loader;
        this.options = options || {};
        this.OssSdk = OssSdk;
        this.stsUrl = this.options.stsUrl;
        this.client = null;
        this.uploadTask = null;
    }

    /**
     * 解析上传目录：默认按日期分目录 editor/YYYY/MM/，
     * 支持 config.aliyunUpload.dir 覆盖，占位符 {Y} 年 / {m} 月 / {d} 日
     */
    AliyunUploadAdapter.prototype.getDir = function () {
        const now = new Date();
        const pad = num => String(num).padStart(2, '0');
        const dir = this.options.dir || 'editor/{Y}/{m}/';
        return dir
            .replace('{Y}', now.getFullYear())
            .replace('{m}', pad(now.getMonth() + 1))
            .replace('{d}', pad(now.getDate()));
    };

    /**
     * 获取 STS 临时凭证（响应结构：{code:0, data:{region, bucket, credentials:{...}}}）
     */
    AliyunUploadAdapter.prototype.getStsToken = function () {
        return fetch(this.stsUrl).then(function (res) {
            if (!res.ok) {
                throw new Error('Network response was not ok');
            }
            return res.json();
        }).then(function (res) {
            if (res.code !== 0) {
                throw new Error('获取临时上传凭据失败');
            }
            return res.data;
        });
    };

    /**
     * 获取（并缓存）OSS 客户端，凭证过期自动刷新
     */
    AliyunUploadAdapter.prototype.getClient = function () {
        let self = this;
        if (self.client) {
            return Promise.resolve(self.client);
        }
        return self.getStsToken().then(function (data) {
            self.client = new self.OssSdk({
                region: data.region,
                accessKeyId: data.credentials.AccessKeyId,
                accessKeySecret: data.credentials.AccessKeySecret,
                stsToken: data.credentials.SecurityToken,
                bucket: data.bucket,
                refreshSTSToken: async () => {
                    const token = await self.getStsToken();
                    return {
                        accessKeyId: token.credentials.AccessKeyId,
                        accessKeySecret: token.credentials.AccessKeySecret,
                        stsToken: token.credentials.SecurityToken
                    };
                }
            });
            return self.client;
        });
    };

    AliyunUploadAdapter.prototype.upload = function () {
        let self = this;
        return this.loader.file.then(file => new Promise((resolve, reject) => {
            self.getClient().then(client => {
                const ext = (file.name.split('.').pop() || '').toLowerCase();
                const name = String(Date.now()) + (ext ? '.' + ext : '');
                const key = self.getDir() + name;
                const done = res => resolve({default: res.url});
                if (file.size < MULTIPART_THRESHOLD) {
                    self.uploadTask = client.put(key, file);
                    self.uploadTask.then(done).catch(reject);
                } else {
                    self.uploadTask = client.multipartUpload(key, file, {
                        parallel: 5,
                        partSize: 1024 * 1024,
                        progress: (percent) => {
                            self.loader.uploadTotal = file.size;
                            self.loader.uploaded = Math.round(file.size * percent);
                        }
                    });
                    self.uploadTask.then(done).catch(reject);
                }
            }).catch(reject);
        }));
    };

    AliyunUploadAdapter.prototype.abort = function () {
        if (this.uploadTask && typeof this.uploadTask.abort === 'function') {
            this.uploadTask.abort();
        }
    };

    /**
     * 需要启用的插件清单
     *
     * CKEditor5 v44+ 改为全量分发：构建不再内置插件，必须在 create() 时通过 config.plugins 显式声明。
     * 名称取自 ckeditor5 UMD 包的导出（public/static/plugs/ckeditor5/ckeditor5.umd.js）。
     * 下方 resolvePlugins() 会过滤掉不存在的名称，避免版本升级后个别插件改名导致编辑器整体不可用。
     */
    const EDITOR_PLUGINS = [
        // 基础编辑能力
        'Essentials', 'Paragraph', 'Heading', 'Undo', 'Clipboard', 'PasteFromOffice',
        'Autoformat', 'TextTransformation', 'SelectAll', 'FindAndReplace',
        // 文本样式
        'Bold', 'Italic', 'Underline', 'Strikethrough', 'Subscript', 'Superscript', 'Code',
        'Alignment', 'Font', 'RemoveFormat', 'Highlight',
        // 块级元素 / 列表
        'BlockQuote', 'CodeBlock', 'HorizontalLine', 'PageBreak',
        'List', 'ListProperties', 'TodoList', 'Indent', 'IndentBlock',
        // 链接 / 媒体
        'Link', 'AutoLink', 'LinkImage', 'MediaEmbed', 'AutoMediaEmbed', 'HtmlEmbed',
        // 图片（上传适配器见下方 attachUploadAdapter）
        'Image', 'ImageBlock', 'ImageInline', 'ImageCaption', 'ImageInsert', 'ImageInsertViaUrl',
        'ImageResize', 'ImageResizeButtons', 'ImageResizeEditing', 'ImageResizeHandles',
        'ImageStyle', 'ImageTextAlternative', 'ImageToolbar', 'ImageUpload', 'ImageUtils',
        'AutoImage', 'PictureEditing',
        // 表格
        'Table', 'TableCaption', 'TableProperties', 'TableCellProperties', 'TableToolbar',
        'TableSelection', 'TableClipboard', 'TableKeyboard', 'TableMouse', 'TableUtils',
        // 特殊字符 / 高级
        'SpecialCharacters', 'SpecialCharactersEssentials', 'SpecialCharactersArrows',
        'SpecialCharactersCurrency', 'SpecialCharactersLatin', 'SpecialCharactersMathematical',
        'SpecialCharactersText',
        'SourceEditing', 'WordCount', 'GeneralHtmlSupport'
    ];

    /**
     * 按名称从 UMD 命名空间取插件类，过滤掉当前版本不存在的项
     */
    function resolvePlugins(namespace) {
        const plugins = [];
        const missing = [];
        EDITOR_PLUGINS.forEach(function (name) {
            if (namespace[name]) {
                plugins.push(namespace[name]);
            } else {
                missing.push(name);
            }
        });
        if (missing.length) {
            console.warn('[ckeditor] 以下插件在当前构建中不存在，已跳过：', missing.join(', '));
        }
        return plugins;
    }

    let ckeditor = {
        config: {
            // CKEditor5 v44+ 自托管必填：使用 GPL 授权（项目需以 GPL 兼容方式分发）
            licenseKey: 'GPL',
            aliyunUpload: {
                stsUrl: common.url('aliyun/sts')
                ,dir: 'files/{Y}/{m}/', // 上传目录，默认按日期分目录，支持 {Y}/{m}/{d} 占位符
            }
        },
        /**
         * 挂载阿里云上传适配器（在 create 之后执行，覆盖构建内置的默认适配器）
         * @param editor 编辑器实例
         * @param OssSdk 阿里云 OSS SDK（require 加载）
         * @param aliOptions config.aliyunUpload 配置
         */
        attachUploadAdapter: function (editor, OssSdk, aliOptions) {
            if (!editor || !OssSdk || !aliOptions || !aliOptions.stsUrl) {
                return;
            }
            try {
                editor.plugins.get('FileRepository').createUploadAdapter = (loader) => {
                    return new AliyunUploadAdapter(loader, aliOptions, OssSdk);
                };
            } catch (e) {
                console.warn('[ckeditor] 挂载阿里云上传适配器失败：', e);
            }
        },
        render: (options) => {
            options.elem = options.elem || undefined
            options.config = options.config || {}
            options.done = options.done || undefined
            require(['ckeditor5', 'ckeditor5_zh', 'aliyun_oss_sdk'], function (ckeditor5, translations, OssSdk) {
                if (window.CKEDITOR === undefined) {
                    window.CKEDITOR = {
                        instances: []
                    }
                }
                // v48 单根模式下 holder 本身即 inline 编辑区（无后代 .ck-editor__editable），
                // 且 inline 主题默认边框透明，故样式直接作用在 holder 上：补外框、默认高度、悬停/聚焦态
                if (!document.getElementById('ckeditor5-base-css')) {
                    let styleEl = document.createElement('style');
                    styleEl.id = 'ckeditor5-base-css';
                    styleEl.textContent = [
                        '.ckeditor5-holder.ck-editor__editable{min-height:220px;padding:12px 14px;box-sizing:border-box;background:#fff;border:1px solid var(--ck-color-base-border,#d9d9d9);border-radius:var(--ck-border-radius,2px);transition:border-color .15s ease;}',
                        '.ckeditor5-holder.ck-editor__editable.ck-focused{border-color:var(--ck-color-focus-border,#1874ff);box-shadow:inset 0 0 0 1px var(--ck-color-focus-border,#1874ff);}'
                    ].join('\n');
                    document.head.appendChild(styleEl);
                }
                let $elem = $(options.elem);
                if ($elem.data('ckeditor5-ready')) {
                    return; // 同一元素重复初始化保护
                }
                let holder = document.createElement('div');
                holder.className = 'ckeditor5-holder';
                $elem.after(holder);
                $elem.hide();
                $elem.data('ckeditor5-ready', true);

                let editorConfig = {...ckeditor.config, ...options.config}
                let content = options.content !== undefined ? options.content : $elem.val();
                ckeditor5.DecoupledEditor.create({
                    ...editorConfig,
                    initialData: content,
                    plugins: resolvePlugins(ckeditor5),
                    root: {element: holder}
                }).then(editor => {
                    // DecoupledEditor：工具栏与编辑区分离，需手动把工具栏挂到编辑区之前
                    let toolbarElement = editor.ui.view.toolbar ? editor.ui.view.toolbar.element : null;
                    if (toolbarElement && holder.parentNode) {
                        holder.parentNode.insertBefore(toolbarElement, holder);
                    }
                    ckeditor.attachUploadAdapter(editor, OssSdk, editorConfig.aliyunUpload);
                    window.CKEDITOR.instances[$elem.attr('name')] = editor;
                    typeof options.done === 'function' && options.done(editor, options)
                }).catch(error => {
                    console.error('[ckeditor] 编辑器初始化失败：', error);
                });
            });
        },
        get: function (name) {
            return window.CKEDITOR.instances[name]
        }
    }
    exports('ckeditor', ckeditor);
});
