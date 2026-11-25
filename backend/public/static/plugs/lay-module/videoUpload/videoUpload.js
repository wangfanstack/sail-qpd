/**
 * 视频上传模块 - 阿里云OSS STS直传，独立于图片上传
 *
 * 特性：
 * - STS临时凭证 + authorizationV4 + refreshSTSToken自动刷新
 * - >100MB 走 multipartUpload 分片上传（partSize 1MB, parallel 4）
 * - ≤100MB 走 put 简单上传（同样支持进度回调）
 * - 实时进度条与百分比、上传速度
 * - checkpoint 断点续传 + 失败重试
 * - 成功后内嵌 <video> 可播放预览
 * - 拖拽上传支持
 */
layui.define([], function(exports) {
    'use strict';

    var $ = layui.$;
    var common = layui.common;
    var layer = layui.layer;

    // ==================== 常量 ====================
    var PART_SIZE = 1024 * 1024;                      // 分片大小 1MB
    var PARALLEL = 4;                                  // 并发上传分片数
    var MULTIPART_THRESHOLD = 100 * 1024 * 1024;       // 100MB 分片阈值
    var MAX_FILE_SIZE = 2 * 1024 * 1024 * 1024;        // 2GB 上限

    // ==================== 工具函数 ====================

    /** 生成 checkpoint 存储键（文件名+大小+修改时间） */
    function getCheckpointKey(file) {
        return 'oss_video_cp_' + file.name + '_' + file.size + '_' + (file.lastModified || 0);
    }

    /** 格式化文件大小 */
    function formatSize(bytes) {
        if (bytes === undefined || bytes === null) return '0 B';
        if (bytes >= 1073741824) return (bytes / 1073741824).toFixed(2) + ' GB';
        if (bytes >= 1048576) return (bytes / 1048576).toFixed(2) + ' MB';
        if (bytes >= 1024) return (bytes / 1024).toFixed(1) + ' KB';
        return bytes + ' B';
    }

    // ==================== 模块定义 ====================

    var videoUpload = {
        config: {
            stsUrl: 'aliyun/sts',
        },

        /** 所有实例状态存储，key = field name */
        _state: {},

        /**
         * 渲染视频上传组件
         *
         * @param {Object} options
         * @param {string} options.elem      - 容器选择器，指向 layui-form-item > layui-input-block
         * @param {string} options.field     - hidden input 的 name，默认 'video'
         * @param {string} options.area      - STS 模块参数，默认 'adv'
         * @param {string} options.type      - STS 类型参数，默认 '0'
         * @param {string} options.exts      - 允许的扩展名，默认 'mp4'
         * @param {number} options.maxSize   - 文件大小上限(byte)，默认 2GB
         */
        render: function(options) {
            var self = this;
            var opts = $.extend({
                elem: null,
                field: 'video',
                area: 'adv',
                type: '0',
                exts: 'mp4',
                maxSize: MAX_FILE_SIZE,
                durationField: 'duration',    // 上传成功后回填时长的字段名
            }, options);

            var $container = $(opts.elem);
            if (!$container.length) {
                console.error('[videoUpload] container not found:', opts.elem);
                return;
            }

            var stateKey = opts.field;
            self._state[stateKey] = {
                opts: opts,
                $container: $container,
                client: null,
                bucketHost: '',
                cdnHost: '',
                bucketPath: '',
                objectName: '',
                currentFile: null,
                checkpoint: null,
                cancelled: false,
                uploadStartTime: 0,
            };

            // 读取 hidden input 的初始值
            var $hidden = $container.find('input[name="' + opts.field + '"]');
            var initialValue = $hidden.val() || '';
            var initialDataUrl = $hidden.attr('data-url') || '';

            // 构建 UI
            self._buildUI(stateKey);

            // 如果有初始值，显示预览
            if (initialDataUrl) {
                self._showSuccess(stateKey, initialDataUrl, initialValue);
            }

            // 获取 STS 并初始化 OSS 客户端
            self._initClient(stateKey);
        },

        // ==================== UI 构建 ====================

        _buildUI: function(stateKey) {
            var self = this;
            var state = self._state[stateKey];
            var $container = state.$container;

            var wrapperCSS = 'border:2px dashed #d9d9d9;border-radius:6px;padding:0;text-align:center;background:#fafafa;min-height:170px;position:relative;transition:border-color 0.3s,background 0.3s;';
            var iconCSS = 'font-size:48px;color:#1E9FFF;';
            var labelCSS = 'margin:10px 0 5px;font-size:14px;color:#666;';
            var hintCSS = 'margin:0;font-size:12px;color:#999;';
            var progBarCSS = 'height:8px;background:#e8e8e8;border-radius:4px;overflow:hidden;';
            var progFillCSS = 'height:100%;width:0%;background:linear-gradient(90deg,#1E9FFF,#69C0FF);border-radius:4px;transition:width 0.3s;';

            var html = ''
                + '<div class="video-upload-wrapper" style="' + wrapperCSS + '">'

                // ── 待上传状态 ──
                + '<div class="vu-state vu-state-idle">'
                + '  <div class="vu-trigger" style="cursor:pointer;padding:35px 20px 30px;">'
                + '    <i class="layui-icon layui-icon-upload-drag" style="' + iconCSS + '"></i>'
                + '    <p style="' + labelCSS + '">点击或拖拽视频文件到此处</p>'
                + '    <p style="' + hintCSS + '">支持 mp4 格式，单文件最大 ' + formatSize(MAX_FILE_SIZE) + '</p>'
                + '  </div>'
                + '</div>'

                // ── 上传中状态 ──
                + '<div class="vu-state vu-state-uploading layui-hide">'
                + '  <div style="padding:20px 24px;">'
                + '    <div style="margin-bottom:14px;text-align:left;">'
                + '      <span class="vu-file-name" style="color:#333;font-size:13px;"></span>'
                + '      <span class="vu-file-size" style="color:#999;font-size:12px;margin-left:10px;"></span>'
                + '    </div>'
                + '    <div style="' + progBarCSS + '">'
                + '      <div class="vu-progress-fill" style="' + progFillCSS + '"></div>'
                + '    </div>'
                + '    <div style="margin-top:8px;display:flex;justify-content:space-between;align-items:center;">'
                + '      <span class="vu-progress-status" style="color:#1E9FFF;font-size:13px;font-weight:bold;">准备上传...</span>'
                + '      <div>'
                + '        <span class="vu-progress-percent" style="color:#1E9FFF;font-size:16px;font-weight:bold;">0%</span>'
                + '        <span class="vu-progress-speed" style="color:#999;font-size:11px;margin-left:8px;"></span>'
                + '      </div>'
                + '    </div>'
                + '  </div>'
                + '</div>'

                // ── 上传成功状态 ──
                + '<div class="vu-state vu-state-success layui-hide">'
                + '  <div class="vu-preview" style="padding:12px;">'
                + '    <video class="vu-video" controls preload="metadata"'
                + '      style="max-width:100%;max-height:300px;border-radius:4px;display:block;margin:0 auto;">'
                + '      <source src="" type="video/mp4">'
                + '      您的浏览器不支持视频播放'
                + '    </video>'
                + '    <div style="margin-top:12px;">'
                + '      <button type="button" class="vu-reupload-btn layui-btn layui-btn-xs" style="margin-right:8px;">'
                + '        <i class="layui-icon layui-icon-upload-drag"></i> 重新上传'
                + '      </button>'
                + '      <button type="button" class="vu-delete-btn layui-btn layui-btn-xs layui-btn-danger">'
                + '        <i class="layui-icon layui-icon-delete"></i> 删除视频'
                + '      </button>'
                + '    </div>'
                + '  </div>'
                + '</div>'

                // ── 上传失败/取消状态 ──
                + '<div class="vu-state vu-state-failed layui-hide">'
                + '  <div style="padding:30px 20px;">'
                + '    <i class="layui-icon layui-icon-close-fill" style="font-size:36px;color:#FF5722;"></i>'
                + '    <p class="vu-failed-msg" style="margin:12px 0 8px;color:#666;font-size:14px;">上传失败，请重试</p>'
                + '    <p class="vu-failed-detail" style="margin:0 0 16px;color:#999;font-size:12px;"></p>'
                + '    <div>'
                + '      <button type="button" class="vu-retry-btn layui-btn layui-btn-xs layui-btn-normal" style="margin-right:8px;">'
                + '        <i class="layui-icon layui-icon-refresh-1"></i> 重试上传'
                + '      </button>'
                + '      <button type="button" class="vu-reselect-btn layui-btn layui-btn-xs layui-btn-primary">'
                + '        重新选择文件'
                + '      </button>'
                + '    </div>'
                + '  </div>'
                + '</div>'

                + '</div>';

            // 插入到 layui-input-block 中
            var $block = $container.find('.layui-input-block');
            if ($block.length) {
                $block.append(html);
            } else {
                $container.append(html);
            }

            // 绑定事件
            self._bindEvents(stateKey);
        },

        _bindEvents: function(stateKey) {
            var self = this;
            var state = self._state[stateKey];
            var $w = state.$container.find('.video-upload-wrapper');

            // 点击选择文件
            $w.on('click', '.vu-trigger', function() {
                self._openFileDialog(stateKey);
            });

            // 拖拽上传
            $w.on('dragover', function(e) {
                e.preventDefault();
                e.stopPropagation();
                $(this).css({'border-color': '#1E9FFF', 'background': '#E6F7FF'});
            }).on('dragleave', function(e) {
                e.preventDefault();
                e.stopPropagation();
                $(this).css({'border-color': '#d9d9d9', 'background': '#fafafa'});
            }).on('drop', function(e) {
                e.preventDefault();
                e.stopPropagation();
                $(this).css({'border-color': '#d9d9d9', 'background': '#fafafa'});
                var files = e.originalEvent.dataTransfer.files;
                if (files.length > 0) {
                    self._startUpload(stateKey, files[0]);
                }
            });

            // 取消上传
            $w.on('click', '.vu-cancel-btn', function() {
                self._cancelUpload(stateKey);
            });

            // 重新上传
            $w.on('click', '.vu-reupload-btn', function() {
                self._openFileDialog(stateKey);
            });

            // 删除视频
            $w.on('click', '.vu-delete-btn', function() {
                layer.confirm('确定删除已上传的视频吗？', {title: '删除确认'}, function(index) {
                    layer.close(index);
                    self._deleteVideo(stateKey);
                    self._switchState(stateKey, 'idle');
                });
            });

            // 重试
            $w.on('click', '.vu-retry-btn', function() {
                self._retryUpload(stateKey);
            });

            // 重新选择
            $w.on('click', '.vu-reselect-btn', function() {
                // 清除当前文件重新选择
                state.currentFile = null;
                state.checkpoint = null;
                self._openFileDialog(stateKey);
            });
        },

        // ==================== 状态切换 ====================

        _switchState: function(stateKey, newState) {
            var state = this._state[stateKey];
            var $w = state.$container.find('.video-upload-wrapper');
            $w.find('.vu-state').addClass('layui-hide');
            $w.find('.vu-state-' + newState).removeClass('layui-hide');
        },

        // ==================== 文件选择 ====================

        _openFileDialog: function(stateKey) {
            var $input = $('<input type="file" accept="video/mp4" style="display:none;">');
            var self = this;
            $input.on('change', function() {
                if (this.files.length > 0) {
                    self._startUpload(stateKey, this.files[0]);
                }
                $input.remove();
            });
            $('body').append($input);
            $input.trigger('click');
        },

        // ==================== 上传流程 ====================

        _startUpload: function(stateKey, file) {
            var self = this;
            var state = self._state[stateKey];
            var opts = state.opts;

            if (!file) return;

            // 扩展名校验
            var ext = file.name.split('.').pop().toLowerCase();
            var allowedExts = (opts.exts || 'mp4').split('|');
            if (allowedExts.indexOf(ext) === -1) {
                layer.msg('不支持的文件格式，仅支持 ' + allowedExts.join(', '), {icon: 2});
                return;
            }

            // 大小校验
            if (file.size > opts.maxSize) {
                layer.msg('文件大小超过限制（最大 ' + formatSize(opts.maxSize) + '）', {icon: 2});
                return;
            }

            // OSS 客户端就绪检查
            if (!state.client) {
                layer.msg('OSS 客户端尚未就绪，请稍后重试', {icon: 2});
                return;
            }

            // 准备上传参数
            state.currentFile = file;
            state.cancelled = false;
            state.checkpoint = null;
            state.uploadStartTime = 0;

            var timestamp = Date.now();
            state.objectName = state.bucketPath + '/' + timestamp + '.' + ext;

            // 更新 UI
            self._switchState(stateKey, 'uploading');
            var $w = state.$container.find('.video-upload-wrapper');
            $w.find('.vu-file-name').text(file.name);
            $w.find('.vu-file-size').text(formatSize(file.size));
            $w.find('.vu-progress-fill').css('width', '0%');
            $w.find('.vu-progress-percent').text('0%');
            $w.find('.vu-progress-speed').text('');
            $w.find('.vu-progress-status').text('准备上传...');

            // 大文件：检查是否有断点记录
            if (file.size > MULTIPART_THRESHOLD) {
                var cpKey = getCheckpointKey(file);
                var savedCp = null;
                try {
                    var savedCpStr = localStorage.getItem(cpKey);
                    if (savedCpStr) {
                        savedCp = JSON.parse(savedCpStr);
                    }
                } catch(e) { /* ignore */ }

                if (savedCp) {
                    layer.confirm(
                        '检测到该文件有未完成的上传记录（' + (savedCp.uploadedSize ? formatSize(savedCp.uploadedSize) : '部分') + '），是否续传？',
                        {btn: ['续传', '重新上传'], title: '断点续传'},
                        function(index) {
                            layer.close(index);
                            state.checkpoint = savedCp;
                            self._doUpload(stateKey);
                        },
                        function(index) {
                            layer.close(index);
                            localStorage.removeItem(cpKey);
                            self._doUpload(stateKey);
                        }
                    );
                    return;
                }
            }

            self._doUpload(stateKey);
        },

        _doUpload: function(stateKey) {
            var self = this;
            var state = self._state[stateKey];
            var file = state.currentFile;
            var cpKey = getCheckpointKey(file);

            state.uploadStartTime = Date.now();

            var progressCallback = function(p, cpt) {
                if (state.cancelled) return;

                var now = Date.now();
                var percent = Math.min(Math.round(p * 100), 100);
                var elapsed = Math.max((now - state.uploadStartTime) / 1000, 0.1);
                var uploadedBytes = Math.round((p || 0) * file.size);
                var speed = elapsed > 0 ? uploadedBytes / elapsed : 0;

                var $w = state.$container.find('.video-upload-wrapper');
                $w.find('.vu-progress-fill').css('width', percent + '%');
                $w.find('.vu-progress-percent').text(percent + '%');
                $w.find('.vu-progress-speed').text(formatSize(speed) + '/s');

                if (percent < 100) {
                    $w.find('.vu-progress-status').text('上传中...');
                } else {
                    $w.find('.vu-progress-status').text('处理中...');
                }

                // 分片上传时保存 checkpoint
                if (cpt && file.size > MULTIPART_THRESHOLD) {
                    state.checkpoint = cpt;
                    try {
                        localStorage.setItem(cpKey, JSON.stringify(cpt));
                    } catch(e) { /* storage full */ }
                }
            };

            var useMultipart = file.size > MULTIPART_THRESHOLD;
            var $w = state.$container.find('.video-upload-wrapper');
            $w.find('.vu-progress-status').text(useMultipart ? '分片上传中...' : '上传中...');

            if (useMultipart) {
                // ── 分片上传 ──
                state.client.multipartUpload(state.objectName, file, {
                    progress: progressCallback,
                    partSize: PART_SIZE,
                    parallel: PARALLEL,
                    checkpoint: state.checkpoint || undefined,
                }).then(function(result) {
                    if (state.cancelled) return;
                    localStorage.removeItem(cpKey);
                    self._onUploadSuccess(stateKey, result);
                }).catch(function(err) {
                    if (state.cancelled) return;
                    // 保留 checkpoint 以便重试
                    self._onUploadFailed(stateKey, err);
                });
            } else {
                // ── 简单上传（同样有进度回调） ──
                state.client.put(state.objectName, file, {
                    progress: progressCallback,
                }).then(function(result) {
                    if (state.cancelled) return;
                    localStorage.removeItem(cpKey);
                    self._onUploadSuccess(stateKey, result);
                }).catch(function(err) {
                    if (state.cancelled) return;
                    self._onUploadFailed(stateKey, err);
                });
            }
        },

        _onUploadSuccess: function(stateKey, result) {
            var self = this;
            var state = self._state[stateKey];
            var opts = state.opts;

            var objectName = result.name || state.objectName;
            // 上传完成后对外返回的访问地址走 CDN 加速域名（未配置 CDN 时后端下发 bucketHost，自动回退）
            var videoUrl = (state.cdnHost || state.bucketHost) + '/' + objectName;

            // 回填 hidden input
            var $hidden = state.$container.find('input[name="' + opts.field + '"]');
            if ($hidden.length) {
                $hidden.val(objectName).trigger('input');
                $hidden.attr('data-url', videoUrl);
            }

            // 显示成功预览
            self._showSuccess(stateKey, videoUrl, objectName);
            // 提取视频时长回填 duration 字段
            self._fillDurationFromVideo(stateKey);
            layer.msg('视频上传成功', {icon: 1, time: 2000});
        },

        _showSuccess: function(stateKey, videoUrl, objectName) {
            var state = this._state[stateKey];
            this._switchState(stateKey, 'success');

            var $w = state.$container.find('.video-upload-wrapper');
            $w.find('.vu-video source').attr('src', videoUrl);
            // 触发 video 重新加载
            var videoEl = $w.find('.vu-video')[0];
            if (videoEl) {
                videoEl.load();
            }
        },

        /**
         * 视频元数据加载完成后，提取时长（秒，取整）回填至 durationField 字段
         */
        _fillDurationFromVideo: function(stateKey) {
            var self = this;
            var state = self._state[stateKey];
            var opts = state.opts;
            if (!opts.durationField) return;

            var $w = state.$container.find('.video-upload-wrapper');
            var videoEl = $w.find('.vu-video')[0];
            if (!videoEl) return;

            var applied = false;
            var applyDuration = function() {
                if (applied) return;
                var d = videoEl.duration;
                if (d && !isNaN(d) && isFinite(d)) {
                    var seconds = Math.round(d); // 浮点秒数取整
                    // duration 控件位于表单内（与本模块容器同级），需向上查找 form 范围
                    var $form = state.$container.closest('form');
                    var $dur = $form.length
                        ? $form.find('input[name="' + opts.durationField + '"]')
                        : $('input[name="' + opts.durationField + '"]');
                    if ($dur.length && $dur.val() !== String(seconds)) {
                        $dur.val(seconds).trigger('input');
                    }
                    applied = true;
                }
            };

            if (videoEl.readyState >= 1) {
                // 元数据已就绪（如浏览器缓存），直接读取
                applyDuration();
            } else {
                // 监听元数据加载完成
                videoEl.addEventListener('loadedmetadata', applyDuration, {once: true});
                // 兜底：部分场景下 loadedmetadata 未触发时，可播放阶段再读一次
                videoEl.addEventListener('canplay', applyDuration, {once: true});
                // 极端兜底：3 秒后强制读取一次
                setTimeout(applyDuration, 3000);
            }
        },

        _onUploadFailed: function(stateKey, err) {
            var state = this._state[stateKey];
            this._switchState(stateKey, 'failed');

            var msg = '上传失败，请检查网络后重试';
            if (err) {
                if (err.code) {
                    msg = err.code + ': ' + (err.message || '未知错误');
                } else if (err.message) {
                    msg = err.message;
                }
            }

            var $w = state.$container.find('.video-upload-wrapper');
            $w.find('.vu-failed-msg').text(msg);
            $w.find('.vu-failed-detail').text('已保存上传进度，可点击「重试上传」继续');

            layer.msg('上传失败', {icon: 2});
        },

        // ==================== 取消 / 删除 / 重试 ====================

        _cancelUpload: function(stateKey) {
            var state = this._state[stateKey];
            state.cancelled = true;

            var $w = state.$container.find('.video-upload-wrapper');
            $w.find('.vu-failed-msg').text('上传已取消');
            $w.find('.vu-failed-detail').text('可重新选择文件上传');
            this._switchState(stateKey, 'failed');

            layer.msg('已取消上传', {icon: 0});
        },

        _deleteVideo: function(stateKey) {
            var state = this._state[stateKey];
            var opts = state.opts;

            // 清空 hidden input
            var $hidden = state.$container.find('input[name="' + opts.field + '"]');
            if ($hidden.length) {
                $hidden.val('').trigger('input');
                $hidden.attr('data-url', '');
            }

            // 重置状态
            state.currentFile = null;
            state.checkpoint = null;
            state.objectName = '';

            layer.msg('视频已删除', {icon: 1, time: 1500});
        },

        _retryUpload: function(stateKey) {
            var state = this._state[stateKey];
            if (!state.currentFile) {
                this._openFileDialog(stateKey);
                return;
            }
            state.cancelled = false;
            state.uploadStartTime = 0;
            this._doUpload(stateKey);
        },

        // ==================== OSS 客户端初始化 ====================

        _initClient: function(stateKey) {
            var self = this;
            var state = self._state[stateKey];
            var opts = state.opts;

            var params = {area: opts.area, type: opts.type};

            common.request.get({url: common.url(self.config.stsUrl, params)}, function(res) {
                if (!res || !res.data) {
                    console.error('[videoUpload] STS 凭证获取失败');
                    return;
                }

                var data = res.data;
                state.bucketHost = data.bucketHost;
                // 展示/回填 URL 优先使用 CDN 加速域名；cdnHost 缺失（旧后端）时回退 bucketHost
                state.cdnHost = data.cdnHost || data.bucketHost;
                state.bucketPath = data.bucketPath;

                require(['aliyun_oss_sdk'], function(OssSdk) {
                    state.client = new OssSdk({
                        region: data.region,
                        accessKeyId: data.credentials.AccessKeyId,
                        accessKeySecret: data.credentials.AccessKeySecret,
                        stsToken: data.credentials.SecurityToken,
                        bucket: data.bucket,
                        authorizationV4: true,
                        refreshSTSToken: async function() {
                            // STS 过期时自动刷新凭证
                            var tokenRes = await new Promise(function(resolve, reject) {
                                common.request.get(
                                    {url: common.url(self.config.stsUrl, params)},
                                    function(innerRes) {
                                        if (innerRes && innerRes.data && innerRes.data.credentials) {
                                            resolve(innerRes.data.credentials);
                                        } else {
                                            reject(new Error('STS刷新失败'));
                                        }
                                    },
                                    function(err) {
                                        reject(err || new Error('STS刷新失败'));
                                    }
                                );
                            });
                            return {
                                accessKeyId: tokenRes.AccessKeyId,
                                accessKeySecret: tokenRes.AccessKeySecret,
                                stsToken: tokenRes.SecurityToken,
                            };
                        },
                    });
                });
            });
        },
    };

    exports('videoUpload', videoUpload);
});
