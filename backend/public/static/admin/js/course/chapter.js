define([], function () {
    // 枚举字典由页面 <script> 引入 dict.js 后挂到 window.COURSE_DICT
    // （不使用 define(['./dict'])：require.js 对解析为绝对路径的相对模块名不会补 .js，会 404）
    var dict = window.COURSE_DICT || {};
    var common = layui.common;
    // 局部 jQuery 别名（项目未挂全局 $，统一取 layui.$）
    var $ = layui.$ || layui.jquery;
    var chapterAuth = (window.COURSE_AUTH && window.COURSE_AUTH.chapter) || {};
    var videoAuth = (window.COURSE_AUTH && window.COURSE_AUTH.video) || {};

    var currentCourseId = null;
    var currentChapterId = null;
    var chapterFormLayer = null;
    var videoFormLayer = null;
    var courseMap = {};

    // ===================== 公共 =====================

    function escAttr(s) {
        return String(s === undefined || s === null ? '' : s)
            .replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#39;')
            .replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function getQuery(name) {
        var m = new RegExp('[?&]' + name + '=([^&#]*)').exec(window.location.search);
        return m ? decodeURIComponent(m[1]) : '';
    }

    // layui 表格渲染后的 tbody（拖拽容器）
    function tableTbody(tableId) {
        return document.querySelector('.layui-table-view[lay-id="' + tableId + '"] .layui-table-body tbody');
    }

    // 按当前 DOM 顺序取出主键（P3-2 拖拽排序）
    function rowIds(tableId) {
        var ids = [];
        var tbody = tableTbody(tableId);
        if (!tbody) {
            return ids;
        }
        var cache = layui.table.cache[tableId] || [];
        $(tbody).find('tr').each(function () {
            var row = cache[parseInt($(this).attr('data-index'), 10)];
            if (row && row.id !== undefined) {
                ids.push(row.id);
            }
        });
        return ids;
    }

    function bindDragSort(tableId, url, reload, enabled) {
        if (enabled !== 1) {
            return;
        }
        layui.use(['sortable'], function () {
            var Sortable = layui.sortable;
            var tbody = tableTbody(tableId);
            if (!tbody || typeof Sortable === 'undefined' || typeof Sortable.create !== 'function') {
                return;
            }
            Sortable.create(tbody, {
                animation: 150,
                onEnd: function () {
                    var ids = rowIds(tableId);
                    if (ids.length < 2) {
                        return;
                    }
                    common.request.post({url: url, data: {ids: ids}}, function (res) {
                        common.msg.success(res.msg || '排序已保存');
                        reload();
                    }, function (res) {
                        common.msg.error((res && res.msg) ? res.msg : '排序保存失败');
                        reload();
                    });
                }
            });
        });
    }

    // ===================== 章节 =====================

    function chapterCols() {
        return [[
            {field: 'id', width: 70, title: 'ID', sort: true},
            {field: 'title', minWidth: 200, title: '标题'},
            {field: 'sort', width: 100, title: '排序', sort: true},
            {width: 200, title: '操作', align: 'center', templet: chapterOperatTpl}
        ]];
    }

    function chapterOperatTpl(d) {
        var html = '';
        // 进入视频管理需 video.list 权限
        if (videoAuth.list === 1) {
            html += '<a class="layui-btn layui-btn-normal layui-btn-xs" data-chapter-action="video" data-id="' + d.id + '">视频</a>';
        }
        if (chapterAuth.edit === 1) {
            html += '<a class="layui-btn layui-btn-success layui-btn-xs" data-chapter-action="edit" data-id="' + d.id + '" data-title="' + escAttr(d.title) + '" data-sort="' + d.sort + '">编辑</a>';
        }
        if (chapterAuth.delete === 1) {
            html += '<a class="layui-btn layui-btn-danger layui-btn-xs" data-chapter-action="delete" data-id="' + d.id + '">删除</a>';
        }
        return html;
    }

    function reloadChapters() {
        // 每次重绘面板（重新渲染表格元素，避免旧视图残留）
        $('#courseChapterPanel').html(currentCourseId
            ? chapterListHtml()
            : '<div class="layui-word-aux" style="padding:6px;">请先选择课程</div>');
        if (!currentCourseId) {
            return;
        }
        // 注意：common.request.get(option, ok, no, ex) —— 参数必须放在 option.data 里，
        // 写成 get('url', {参数}, cb) 会把参数对象当成成功回调（common.js 内 ok(res) 报 "ok is not a function"）
        common.request.get({url: 'course/chapter/list', data: {course_id: currentCourseId}}, function (res) {
            var list = (res.data && res.data.list) ? res.data.list : [];
            layui.table.render({
                elem: '#chapterTable',
                id: 'chapterTable',
                data: list,
                page: false,
                limit: 10000,
                text: {none: '暂无章节，点击「新增章节」添加'},
                cols: chapterCols(),
                done: function () {
                    layui.form.render();
                    bindDragSort('chapterTable', 'course/chapter/sort', reloadChapters, chapterAuth.sort);
                }
            });
        });
    }

    function chapterListHtml() {
        var btn = '';
        if (chapterAuth.add === 1) {
            btn = '<button class="layui-btn layui-btn-sm layui-btn-normal" id="chapter-add-btn">新增章节</button>';
        }
        return '<div class="layui-btn-container" style="margin-bottom:10px;">' + btn + '</div>' +
            '<table id="chapterTable" lay-filter="chapterTable"></table>';
    }

    function openChapterForm(d) {
        var isEdit = !!d;
        d = d || {};
        var html = '<form class="layui-form" style="padding:20px;" lay-filter="chapterForm">' +
            (isEdit ? '<input type="hidden" name="id" value="' + d.id + '">' : '') +
            '<div class="layui-form-item">' +
            '<label class="layui-form-label">标题</label>' +
            '<div class="layui-input-block"><input class="layui-input" name="title" lay-verify="required" placeholder="请输入章节标题" value="' + escAttr(d.title || '') + '"></div>' +
            '</div>' +
            '<div class="layui-form-item">' +
            '<label class="layui-form-label">排序</label>' +
            '<div class="layui-input-block"><input class="layui-input" name="sort" type="number" min="0" step="1" value="' + (d.sort === undefined ? 0 : d.sort) + '"></div>' +
            '</div>' +
            '<div class="layui-form-item" style="text-align:center;margin-top:20px;">' +
            '<button type="submit" class="layui-btn layui-btn-normal" lay-submit lay-filter="chapterFormSubmit">提交</button>' +
            '</div>' +
            '</form>';
        chapterFormLayer = layui.layer.open({
            type: 1,
            title: isEdit ? '编辑章节' : '新增章节',
            area: ['460px', '280px'],
            content: html,
            success: function () {
                layui.form.render();
            }
        });
    }

    layui.form.on('submit(chapterFormSubmit)', function (data) {
        var field = data.field;
        var url = 'course/chapter/save';
        if (!field.id) {
            url = 'course/chapter/add';
            field.course_id = currentCourseId;
            field.is_trial = 0;
        } else {
            field.is_trial = 0;
        }
        common.request.post({url: url, data: field}, function (res) {
            common.msg.success(res.msg || '保存成功', function () {
                layui.layer.close(chapterFormLayer);
                reloadChapters();
            });
        });
        return false;
    });

    $(document).off('click', '[data-chapter-action]').on('click', '[data-chapter-action]', function () {
        var action = $(this).attr('data-chapter-action');
        var id = $(this).attr('data-id');
        if (action === 'video') {
            // 页面模式：右侧面板展示该章节视频
            var cache = layui.table.cache['chapterTable'] || [];
            var title = '';
            for (var i = 0; i < cache.length; i++) {
                if (String(cache[i].id) === String(id)) {
                    title = cache[i].title;
                    break;
                }
            }
            openVideoPanel(id, title);
        } else if (action === 'edit') {
            openChapterForm({id: id, title: $(this).attr('data-title'), sort: $(this).attr('data-sort')});
        } else if (action === 'delete') {
            common.msg.confirm('删除该章节后，其下全部视频将一并删除，确定？', function () {
                common.request.post({url: 'course/chapter/delete', data: {id: id}}, function (res) {
                    common.msg.success(res.msg || '删除成功', function () {
                        if (String(currentChapterId) === String(id)) {
                            currentChapterId = null;
                            $('#video-panel-title').text('视频列表（请先选择左侧章节）');
                            $('#courseVideoPanel').html('');
                        }
                        reloadChapters();
                    });
                });
            });
        }
    });

    // 新增章节（按钮随面板重绘，使用委托绑定）
    $(document).off('click', '#chapter-add-btn').on('click', '#chapter-add-btn', function () {
        if (!currentCourseId) {
            common.msg.error('请先选择课程');
            return;
        }
        openChapterForm(null);
    });

    // ===================== 视频 =====================

    function videoCols() {
        return [[
            {field: 'id', width: 70, title: 'ID', sort: true},
            {field: 'title', minWidth: 140, title: '标题'},
            {field: 'duration', width: 90, title: '时长(秒)'},
            {field: 'cover_image_url', width: 90, title: '封面', templet: function (d) {
                if (d.cover_image_url) {
                    return '<img style="max-width:50px;max-height:50px;" src="' + escAttr(d.cover_image_url) + '" data-image="封面">';
                }
                // 无封面时展示截帧状态：生成中/失败可见，便于及时重试
                var st = parseInt(d.cover_snapshot_status, 10) || 0;
                if (st === 1) {
                    return '<span style="color:#FFB800;">生成中</span>';
                }
                if (st === 3) {
                    return '<span style="color:#FF5722;">截帧失败</span>';
                }
                return '—';
            }},
            {field: 'play_url', width: 90, title: '播放地址', templet: function (d) { return d.play_url ? '<a href="' + escAttr(d.play_url) + '" target="_blank">查看</a>' : '—'; }},
            {field: 'trial_seconds', width: 90, title: '试看秒数'},
            {field: 'transcode_status', width: 100, title: '转码状态', templet: function (d) { return dict.transcodeStatus[d.transcode_status] || '—'; }},
            {field: 'audit_status', width: 100, title: '审核状态', templet: function (d) { return dict.auditStatus[d.audit_status] || '—'; }},
            {field: 'sort', width: 70, title: '排序'},
            {width: 130, title: '操作', align: 'center', templet: videoOperatTpl}
        ]];
    }

    function videoOperatTpl(d) {
        var html = '';
        if (videoAuth.edit === 1) {
            html += '<a class="layui-btn layui-btn-success layui-btn-xs" data-video-action="edit" data-id="' + d.id + '">编辑</a>';
        }
        if (videoAuth.delete === 1) {
            html += '<a class="layui-btn layui-btn-danger layui-btn-xs" data-video-action="delete" data-id="' + d.id + '">删除</a>';
        }
        return html;
    }

    function reloadVideos() {
        if (!currentChapterId) {
            return;
        }
        common.request.get({url: 'course/video/list', data: {chapter_id: currentChapterId}}, function (res) {
            var list = (res.data && res.data.list) ? res.data.list : [];
            layui.table.render({
                elem: '#videoTable',
                id: 'videoTable',
                data: list,
                page: false,
                limit: 10000,
                text: {none: '暂无视频，点击「新增视频」或「从VOD选片」添加'},
                cols: videoCols(),
                done: function () {
                    layui.form.render();
                    bindDragSort('videoTable', 'course/video/sort', reloadVideos, videoAuth.sort);
                }
            });
        });
    }

    function videoListHtml() {
        var btns = '';
        if (videoAuth.add === 1) {
            btns += '<button class="layui-btn layui-btn-sm layui-btn-normal" id="video-add-btn">新增视频</button>';
        }
        if (videoAuth.sync === 1) {
            btns += '<button class="layui-btn layui-btn-sm layui-btn-warm" id="video-sync-btn">VOD同步</button>';
        }
        if (videoAuth.search === 1) {
            btns += '<button class="layui-btn layui-btn-sm" id="video-pick-btn">从VOD选片</button>';
        }
        return '<div class="layui-btn-container" style="margin-bottom:10px;">' + btns + '</div>' +
            '<table id="videoTable" lay-filter="videoTable"></table>';
    }

    /**
     * 页面模式：右侧面板承载当前章节的视频列表
     */
    function openVideoPanel(chapterId, chapterTitle) {
        currentChapterId = chapterId;
        $('#video-panel-title').text('视频列表 · ' + (chapterTitle || ('章节ID ' + chapterId)));
        $('#courseVideoPanel').html(videoListHtml());
        reloadVideos();
        $('#video-add-btn').off('click').on('click', function () {
            openVideoForm(null);
        });
        $('#video-sync-btn').off('click').on('click', function () {
            openVodSync();
        });
        $('#video-pick-btn').off('click').on('click', function () {
            window.COURSE_OPEN_TAB(
                common.url('course/vod-page?course_id=' + currentCourseId + '&chapter_id=' + currentChapterId),
                'VOD选片'
            );
        });
    }

    function openVideoForm(d) {
        var isEdit = !!d;
        d = d || {};
        // 封面截帧状态提示（生成中/失败），仅编辑态展示
        var coverStatus = parseInt(d.cover_snapshot_status, 10) || 0;
        var coverStatusTip = '';
        if (isEdit) {
            if (coverStatus === 1) {
                coverStatusTip = '<div class="layui-form-mid layui-word-aux" style="color:#FFB800;padding:0;margin-top:4px;">首帧封面生成中，完成后自动更新（可稍后点「VOD同步」查看）</div>';
            } else if (coverStatus === 3) {
                coverStatusTip = '<div class="layui-form-mid layui-word-aux" style="color:#FF5722;padding:0;margin-top:4px;">上次截帧失败，可点「重截首帧」重试</div>';
            }
        }
        var snapshotBtn = (isEdit && videoAuth.snapshot === 1)
            ? '<button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="video-cover-snapshot-btn">重截首帧</button>'
            : '';
        // 布局：弹窗自适应视口高度（避免固定 800px 在 768/900 高度屏上把标题栏与提交按钮挤出屏幕），
        //       主体内容区滚动、底部「提交」固定，任何分辨率下所有字段与按钮均可访问
        var html = '<form class="layui-form" lay-filter="videoForm" style="height:100%;display:flex;flex-direction:column;box-sizing:border-box;overflow:hidden;">' +
            (isEdit ? '<input type="hidden" name="id" value="' + d.id + '">' +
                '<input type="hidden" name="transcode_status" value="' + (d.transcode_status === undefined ? 2 : d.transcode_status) + '">' +
                '<input type="hidden" name="audit_status" value="' + (d.audit_status === undefined ? 1 : d.audit_status) + '">' : '') +
            '<div class="video-form-body" style="flex:1 1 auto;overflow-y:auto;overflow-x:hidden;padding:16px 20px 4px;box-sizing:border-box;">' +
            (isEdit ? '' : ('<div class="layui-form-item">' +
                '<label class="layui-form-label">上传视频</label>' +
                '<div class="layui-input-block">' +
                '<button type="button" class="layui-btn layui-btn-normal layui-btn-sm" id="video-upload-btn">选择文件并上传</button>' +
                '<span class="layui-word-aux" style="margin-left:8px;">直传阿里云 VOD（自动转码/审核/生成清晰度）</span>' +
                '<div class="layui-progress layui-progress-big" lay-showPercent="yes" lay-filter="videoUploadBar" id="video-upload-bar" style="margin-top:10px;display:none;">' +
                '<div class="layui-progress-bar layui-bg-blue" lay-percent="0%"></div>' +
                '</div>' +
                '<div class="layui-form-mid layui-word-aux" style="margin-top:6px;line-height:18px;">上传完成后请等待转码（列表「转码状态」= 完成 即可播放），可点「VOD同步」刷新；下方手填「播放地址」适用于已在别处上传完成的视频（<b>不经过转码与审核</b>，请自行确认合规）。</div>' +
                '</div>' +
                '</div>')) +
            '<div class="layui-form-item">' +
            '<label class="layui-form-label">标题</label>' +
            '<div class="layui-input-block"><input class="layui-input" name="title" lay-verify="required" placeholder="请输入视频标题" value="' + escAttr(d.title || '') + '"></div>' +
            '</div>' +
            // 时长/试看秒数/排序 合并为一行（inline 自动换行），压缩弹窗纵向占用
            '<div class="layui-form-item">' +
            '<div class="layui-inline">' +
            '<label class="layui-form-label" style="width:80px;">时长(秒)</label>' +
            '<div class="layui-input-inline" style="width:86px;"><input class="layui-input" name="duration" type="number" min="0" step="1" value="' + (d.duration === undefined ? 0 : d.duration) + '"></div>' +
            '</div>' +
            '<div class="layui-inline">' +
            '<label class="layui-form-label" style="width:90px;">试看秒数</label>' +
            '<div class="layui-input-inline" style="width:86px;"><input class="layui-input" name="trial_seconds" type="number" min="0" step="1" value="' + (d.trial_seconds === undefined ? 0 : d.trial_seconds) + '"></div>' +
            '</div>' +
            '<div class="layui-inline">' +
            '<label class="layui-form-label" style="width:60px;">排序</label>' +
            '<div class="layui-input-inline" style="width:76px;"><input class="layui-input" name="sort" type="number" min="0" step="1" value="' + (d.sort === undefined ? 0 : d.sort) + '"></div>' +
            '</div>' +
            '</div>' +
            '<div class="layui-form-item">' +
            '<label class="layui-form-label">封面</label>' +
            '<div class="layui-input-block">' +
            '<div style="display:flex;align-items:flex-start;">' +
            '<img class="layuimini-upload-btn upload-cover_image" data-upload="cover_image" data-upload-number="1" data-upload-exts="png|jpg|jpeg" title="点击上传封面" style="position:static;width:88px;height:88px;flex:none;">' +
            '<div style="flex:1;margin-left:10px;min-width:0;">' +
            '<input class="layui-input" name="cover_image" placeholder="OSS相对路径 / 完整URL；留空则自动截取首帧" value="' + escAttr(d.cover_image || '') + '" data-url="' + escAttr(d.cover_image_url || '') + '">' +
            '<div style="margin-top:6px;">' + snapshotBtn +
            '<span class="layui-word-aux"' + (snapshotBtn ? ' style="margin-left:6px;"' : '') + '>点击左侧图片上传封面；留空提交后，转码完成将自动截取首帧</span>' +
            '</div>' + coverStatusTip +
            '</div>' +
            '</div>' +
            '</div>' +
            '</div>' +
            '<div class="layui-form-item">' +
            '<label class="layui-form-label">播放地址</label>' +
            '<div class="layui-input-block"><input class="layui-input" name="play_url" placeholder="播放地址" value="' + escAttr(d.play_url || '') + '"></div>' +
            '</div>' +
            '<div class="layui-form-item">' +
            '<label class="layui-form-label">VOD视频ID</label>' +
            '<div class="layui-input-block"><input class="layui-input" name="vod_video_id" placeholder="阿里云VOD视频ID" value="' + escAttr(d.vod_video_id || '') + '"></div>' +
            '</div>' +
            '</div>' +
            // 固定底部操作区（不随内容滚动，保证提交按钮始终可见可点）
            '<div style="flex:none;padding:10px 20px;text-align:center;border-top:1px solid #f0f0f0;background:#fff;">' +
            '<button type="submit" class="layui-btn layui-btn-normal" lay-submit lay-filter="videoFormSubmit">提交</button>' +
            '</div>' +
            '</form>';

        // 视口自适应：弹窗高度不超过可视区域（上下各预留 30px），宽度不低于 360px
        var wantH = isEdit ? 700 : 760;
        var fitLayerSize = function () {
            var vh = window.innerHeight || document.documentElement.clientHeight || 800;
            var vw = window.innerWidth || document.documentElement.clientWidth || 1024;
            return {
                w: Math.min(560, Math.max(360, vw - 40)),
                h: Math.min(wantH, Math.max(360, vh - 60))
            };
        };
        var size = fitLayerSize();

        videoFormLayer = layui.layer.open({
            type: 1,
            title: isEdit ? '编辑视频' : '新增视频',
            area: [size.w + 'px', size.h + 'px'],
            resize: false,
            content: html,
            success: function (layero) {
                // 内容区：去掉 layer 默认内边距，由表单自身控制留白；
                // 同步校正内容区高度 = 弹窗高度 - 标题栏，保证「主体滚动 + 底部按钮固定」生效
                var $content = layero.find('.layui-layer-content');
                var applyFit = function () {
                    var s = fitLayerSize();
                    // 注意：success 回调早于 layer.open() 返回值赋值（首次 videoFormLayer 仍为旧值/undefined），
                    // 统一用 layero 上的 times 属性（= layer 索引）定位，首次与 resize 场景都可靠
                    var index = parseInt(layero.attr('times'), 10) || videoFormLayer;
                    layui.layer.style(index, {width: s.w + 'px', height: s.h + 'px'});
                    $content.height(s.h - (layero.find('.layui-layer-title').outerHeight() || 42));
                };
                $content.css('padding', '0');
                applyFit();
                // 窗口缩放/旋转时同步收缩弹窗，避免内容被裁出可视区域
                $(window).off('resize.videoFormLayer').on('resize.videoFormLayer', applyFit);

                layui.form.render();
                bindVideoUpload(isEdit);
                // 封面上传：复用后台统一图片上传组件（STS 直传自有 OSS），上传后自动回填 input 并预览
                layui.use(['aliUpload'], function () {
                    try {
                        layui.aliUpload.render({area: 'video', type: 0});
                    } catch (e) {
                        console.error('[course] aliUpload init failed', e);
                    }
                });
                // 重截首帧（仅编辑态）
                bindCoverSnapshot(isEdit ? d.id : 0);
            },
            end: function () {
                // 关闭时释放窗口监听，避免残留
                $(window).off('resize.videoFormLayer');
                videoFormLayer = null;
            }
        });
    }

    /**
     * 绑定「重截首帧」：强制重新截取首帧并覆盖当前封面（含人工上传的封面）
     */
    function bindCoverSnapshot(videoId) {
        var $btn = $('#video-cover-snapshot-btn');
        if (!$btn.length || !videoId) {
            return;
        }
        $btn.off('click').on('click', function () {
            common.msg.confirm('将重新截取视频首帧并覆盖当前封面（含人工上传的封面），确定继续？', function () {
                $btn.addClass('layui-btn-disabled');
                common.request.post({url: 'course/video/snapshot', data: {id: videoId}}, function (res) {
                    common.msg.success(res.msg || '已提交首帧截图，稍后刷新查看', function () {
                        layui.layer.close(videoFormLayer);
                        reloadVideos();
                    });
                }, function (res) {
                    $btn.removeClass('layui-btn-disabled');
                    common.msg.error((res && res.msg) ? res.msg : '提交失败，请稍后重试');
                });
            });
        });
    }

    // ===================== 视频上传（VOD 直传） =====================

    /**
     * 阿里云 VOD 上传 SDK（aliyun-vod-upload-sdk 2.x）
     *
     * 注意（2.0.0 UMD 实测）：
     * - 非 AMD 环境下挂的全局是 window.AliyunVodUpload（不是 window.VodUpload）；
     * - 本项目用 require.js 加载时，UMD 会走 define(["exports"], factory) 分支，
     *   **不会写任何全局**，因此必须缓存 require 回调返回的模块对象。
     */
    var vodSdkModule = null;

    function vodUploadSdk() {
        return vodSdkModule || window.AliyunVodUpload || window.VodUpload || null;
    }

    /** 绑定「选择文件并上传」（仅新增态） */
    function bindVideoUpload(isEdit) {
        if (isEdit) {
            return;
        }
        var $btn = $('#video-upload-btn');
        if (!$btn.length) {
            return;
        }
        var $file = $('<input type="file" accept="video/*" style="display:none;">');
        $btn.after($file);
        $btn.off('click').on('click', function () {
            $file.trigger('click');
        });
        $file.off('change').on('change', function () {
            var file = this.files && this.files[0];
            if (file) {
                startVodUpload(file);
            }
        });
    }

    var VOD_SDK_TIP = '未加载 VOD 上传 SDK：请安装 aliyun-vod-upload-sdk（2.x）并将其 UMD 产物 vod-upload.umd.js ' +
        '放到 public/static/plugs/aliyun/（require 路径已注册为 aliyun_upload_sdk）';

    /** 按需加载 SDK 后执行上传 */
    function startVodUpload(file) {
        var run = function () {
            var sdk = vodUploadSdk();
            if (sdk && typeof sdk.createUploader === 'function') {
                doStartVodUpload(file, sdk);
                return;
            }
            common.msg.error(VOD_SDK_TIP);
        };
        if (vodUploadSdk()) {
            run();
            return;
        }
        require(['aliyun_upload_sdk'], function (sdk) {
            // AMD 分支下 UMD 不写全局，需用模块返回值
            if (sdk) {
                vodSdkModule = sdk;
            }
            run();
        }, function () {
            common.msg.error(VOD_SDK_TIP);
        });
    }

    /**
     * VOD 直传（aliyun-vod-upload-sdk 2.x）
     * 凭证由 getAuth 回调委托后端签发（CreateUploadVideo / RefreshUploadVideo），
     * 后端返回 OpenAPI 原始字段（UploadAuth/UploadAddress/VideoId）由 SDK 自动解码。
     */
    function doStartVodUpload(file, sdk) {
        var title = $.trim($('input[name="title"]').val() || '') || file.name;
        var trial = parseInt($('input[name="trial_seconds"]').val(), 10) || 0;
        var sort = parseInt($('input[name="sort"]').val(), 10) || 0;
        var createdId = 0;

        var request = function (url, data, ok, fail) {
            common.request.post({url: url, data: data}, function (res) {
                ok((res && res.data) ? res.data : {});
            }, function (res) {
                fail((res && res.msg) ? res.msg : '获取上传凭证失败');
            });
        };

        var uploader = sdk.createUploader({
            getAuth: function (ctx) {
                return new Promise(function (resolve, reject) {
                    if (ctx && ctx.kind === 'refresh-video') {
                        // 续传 / 凭证过期：按 VideoId 刷新
                        request('course/video/refresh-auth', {video_id: ctx.videoId}, function (d) {
                            resolve(d);
                        }, reject);
                        return;
                    }
                    // 首次上传：签发凭证并预建 course_video 行
                    request('course/video/upload-auth', {
                        course_id: currentCourseId,
                        chapter_id: currentChapterId,
                        title: title,
                        file_name: file.name,
                        trial_seconds: trial,
                        sort: sort
                    }, function (d) {
                        createdId = d.id || createdId;
                        resolve(d);
                    }, reject);
                });
            }
        });

        $('#video-upload-bar').show();
        layui.element.progress('videoUploadBar', '0%');

        uploader.upload(file, {
            meta: {title: title},
            onProgress: function (percent) {
                layui.element.progress('videoUploadBar', Math.floor((percent || 0) * 100) + '%');
            }
        }).then(function () {
            layui.element.progress('videoUploadBar', '100%');
            common.msg.success('上传成功，正在同步转码状态；转码完成后将自动截取首帧作为封面…', function () {
                syncUploadedVideo(createdId);
            });
        }).catch(function (e) {
            if (!e || e.name === 'AbortError') {
                // 用户取消/暂停：保留预建行与 VideoId，便于断点续传
                return;
            }
            // 明确失败：清理预建行，避免视频列表残留空记录（VOD 侧媒资需在控制台回收）
            if (createdId) {
                common.request.post({url: 'course/video/delete', data: {id: createdId}}, function () {
                    reloadVideos();
                });
            }
            common.msg.error((e && (e.suggestion || e.message)) || '上传失败');
        });
    }

    /** 上传完成后回拉 VOD 信息（回调未达时的补偿） */
    function syncUploadedVideo(id) {
        if (!id) {
            return;
        }
        var close = function () {
            layui.layer.close(videoFormLayer);
            reloadVideos();
        };
        common.request.post({url: 'course/video/sync-vod', data: {ids: id}}, function () {
            close();
        }, function () {
            common.msg.error('已上传，但同步失败，请在列表点「VOD同步」重试');
            close();
        });
    }

    layui.form.on('submit(videoFormSubmit)', function (data) {
        var field = data.field;
        var url = 'course/video/save';
        if (!field.id) {
            url = 'course/video/add';
            field.chapter_id = currentChapterId;
            field.course_id = currentCourseId;
        }
        common.request.post({url: url, data: field}, function (res) {
            common.msg.success(res.msg || '保存成功', function () {
                layui.layer.close(videoFormLayer);
                reloadVideos();
            });
        });
        return false;
    });

    $(document).off('click', '[data-video-action]').on('click', '[data-video-action]', function () {
        var action = $(this).attr('data-video-action');
        var id = $(this).attr('data-id');
        if (action === 'edit') {
            var row = layui.table.cache['videoTable'];
            var data = null;
            if (row) {
                for (var i = 0; i < row.length; i++) {
                    if (String(row[i].id) === String(id)) {
                        data = row[i];
                        break;
                    }
                }
            }
            openVideoForm(data);
        } else if (action === 'delete') {
            common.msg.confirm('确定删除该视频？删除后用户端将无法继续播放，已产生的学习进度保留。', function () {
                common.request.post({url: 'course/video/delete', data: {id: id}}, function (res) {
                    common.msg.success(res.msg || '删除成功', function () {
                        reloadVideos();
                    });
                });
            });
        }
    });

    // ===================== VOD 同步 =====================

    function openVodSync() {
        var html = '<form class="layui-form" style="padding:20px;" lay-filter="vodSyncForm">' +
            '<div class="layui-form-item">' +
            '<label class="layui-form-label">同步范围</label>' +
            '<div class="layui-input-block">' +
            '<select name="scope">' +
            '<option value="pending" selected>待同步（未转码/转码中）</option>' +
            '<option value="failed">转码失败</option>' +
            '<option value="all">全部（已有VOD视频ID）</option>' +
            '</select>' +
            '</div>' +
            '</div>' +
            '<div class="layui-form-mid layui-word-aux">默认按范围同步全部视频，当前课程：' + (currentCourseId || '—') + '</div>' +
            '<div class="layui-form-item" style="text-align:center;margin-top:20px;">' +
            '<button type="button" class="layui-btn layui-btn-normal" id="vod-sync-current">同步当前课程</button>' +
            '<button type="button" class="layui-btn layui-btn-warm" id="vod-sync-scope" style="margin-left:10px;">按范围同步</button>' +
            '</div>' +
            '</form>';
        layui.layer.open({
            type: 1,
            title: 'VOD 批量同步',
            area: ['480px', '320px'],
            content: html,
            success: function () {
                layui.form.render();
                $('#vod-sync-current').off('click').on('click', function () {
                    doVodSync({course_id: currentCourseId});
                });
                $('#vod-sync-scope').off('click').on('click', function () {
                    var scope = $('#vodSyncForm select[name="scope"]').val();
                    doVodSync({scope: scope});
                });
            }
        });
    }

    function doVodSync(data) {
        common.request.post({url: 'course/video/sync-vod', data: data}, function (res) {
            var d = res.data || {};
            var total = d.total || 0;
            var success = d.success || 0;
            var failed = d.failed || 0;
            // 命中单次条数上限说明仍有剩余待同步数据，需再次触发
            var moreTip = d.has_more ? '<p style="color:#FF5722;">单次最多 ' + (d.limit || 50) + ' 条，仍有剩余数据，请再次点击同步</p>' : '';
            if (failed > 0) {
                var failList = d.fail_list || [];
                var html = '<div style="padding:20px;">' +
                    '<p>总数：' + total + '，成功：' + success + '，失败：' + failed + '</p>' + moreTip +
                    '<table class="layui-table"><thead><tr><th>ID</th><th>VOD视频ID</th><th>原因</th></tr></thead><tbody>';
                for (var i = 0; i < failList.length; i++) {
                    html += '<tr><td>' + failList[i].id + '</td><td>' + escAttr(failList[i].video_id) + '</td><td>' + escAttr(failList[i].reason) + '</td></tr>';
                }
                html += '</tbody></table></div>';
                layui.layer.open({type: 1, title: '同步结果', area: ['600px', '400px'], content: html});
            } else {
                common.msg.success((res.msg || '同步完成') + (d.has_more ? '；仍有剩余，请再次点击同步' : ''), function () {
                    reloadVideos();
                });
            }
            if (failed === 0) {
                reloadVideos();
            }
        });
    }

    // ===================== 课程选择 =====================

    function courseTip() {
        var row = courseMap[currentCourseId];
        $('#chapter-course-tip').text(row
            ? ('当前课程：[' + row.id + '] ' + row.title)
            : (currentCourseId ? ('当前课程ID：' + currentCourseId) : '请选择课程'));
    }

    function loadCourseOptions() {
        common.request.get({url: 'course/options', data: {limit: 200}}, function (res) {
            var list = (res.data && res.data.list) ? res.data.list : [];
            courseMap = {};
            var html = '<option value="">请选择课程</option>';
            for (var i = 0; i < list.length; i++) {
                courseMap[list[i].id] = list[i];
                html += '<option value="' + list[i].id + '"' +
                    (String(list[i].id) === String(currentCourseId) ? ' selected' : '') + '>' +
                    '[' + list[i].id + '] ' + escAttr(list[i].title) + '</option>';
            }
            $('#chapter-course-select').html(html);
            layui.form.render('select');
            courseTip();
            if (currentCourseId) {
                reloadChapters();
            }
        });
    }

    layui.form.on('select(chapterCourseSelect)', function (data) {
        currentCourseId = data.value ? parseInt(data.value, 10) : null;
        currentChapterId = null;
        courseTip();
        $('#video-panel-title').text('视频列表（请先选择左侧章节）');
        $('#courseVideoPanel').html('');
        reloadChapters();
    });

    return {
        /**
         * 页面模式（P3 独立页面）：章节 / 视频双栏管理
         */
        render: function () {
            chapterAuth = (window.COURSE_AUTH && window.COURSE_AUTH.chapter) || {};
            videoAuth = (window.COURSE_AUTH && window.COURSE_AUTH.video) || {};
            currentCourseId = getQuery('course_id') || null;
            currentChapterId = null;
            courseMap = {};

            $('#courseVideoPanel').html('');
            $('#video-panel-title').text('视频列表（请先选择左侧章节）');
            reloadChapters();

            loadCourseOptions();
        }
    };
});
