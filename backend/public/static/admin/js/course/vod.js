define([], function () {
    // 枚举字典由页面 <script> 引入 dict.js 后挂到 window.COURSE_DICT
    var dict = window.COURSE_DICT || {};
    var common = layui.common;
    // 局部 jQuery 别名（项目未挂全局 $，统一取 layui.$）
    var $ = layui.$ || layui.jquery;
    var videoAuth = {};

    var currentCourseId = null;
    var currentChapterId = null;
    var chapters = [];
    var searchPage = 1;

    function escAttr(s) {
        return String(s === undefined || s === null ? '' : s)
            .replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#39;')
            .replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function getQuery(name) {
        var m = new RegExp('[?&]' + name + '=([^&#]*)').exec(window.location.search);
        return m ? decodeURIComponent(m[1]) : '';
    }

    function pageHtml() {
        return '<div class="layui-form layui-form-pane" style="margin-bottom:10px;">' +
            '<div class="layui-inline" style="width:260px;">' +
            '<select id="vod-course-select" lay-filter="vodCourseSelect" lay-search><option value="">请选择课程</option></select>' +
            '</div>' +
            '<div class="layui-inline" style="width:260px;margin-left:8px;">' +
            '<select id="vod-chapter-select" lay-filter="vodChapterSelect" lay-search><option value="">请选择章节</option></select>' +
            '</div>' +
            '<div class="layui-inline" style="margin-left:8px;">' +
            '<input class="layui-input" id="vod-pick-keyword" placeholder="标题 / VOD视频ID" style="width:200px;">' +
            '</div>' +
            '<div class="layui-inline" style="margin-left:8px;">' +
            '<select id="vod-pick-status">' +
            '<option value="">全部状态</option>' +
            '<option value="Normal">正常</option>' +
            '<option value="Uploading">上传中</option>' +
            '<option value="UploadFail">上传失败</option>' +
            '</select>' +
            '</div>' +
            '<button class="layui-btn layui-btn-normal" id="vod-pick-search" style="margin-left:8px;">搜索</button>' +
            '<button class="layui-btn layui-btn-warm" id="vod-batch-import" style="margin-left:8px;">批量引入</button>' +
            '</div>' +
            '<div class="layui-form-mid layui-word-aux" id="vod-target-tip" style="margin-bottom:6px;">请先选择课程与章节</div>' +
            '<table id="vodPickTable" lay-filter="vodPickTable"></table>';
    }

    function targetTip() {
        if (!currentCourseId || !currentChapterId) {
            $('#vod-target-tip').html('<span style="color:#FF5722;">请先选择课程与章节，再执行引入</span>');
            return;
        }
        var title = '';
        for (var i = 0; i < chapters.length; i++) {
            if (String(chapters[i].id) === String(currentChapterId)) {
                title = chapters[i].title;
                break;
            }
        }
        $('#vod-target-tip').text('引入目标：课程 ' + currentCourseId + ' / 章节 ' + currentChapterId + (title ? ('（' + title + '）') : ''));
    }

    function loadCourses() {
        common.request.get({url: 'course/options', data: {limit: 200}}, function (res) {
            var list = (res.data && res.data.list) ? res.data.list : [];
            var html = '<option value="">请选择课程</option>';
            for (var i = 0; i < list.length; i++) {
                html += '<option value="' + list[i].id + '"' +
                    (String(list[i].id) === String(currentCourseId) ? ' selected' : '') + '>' +
                    '[' + list[i].id + '] ' + escAttr(list[i].title) + '</option>';
            }
            $('#vod-course-select').html(html);
            layui.form.render('select');
            if (currentCourseId) {
                loadChapters();
            }
        });
    }

    function loadChapters() {
        if (!currentCourseId) {
            chapters = [];
            $('#vod-chapter-select').html('<option value="">请选择章节</option>');
            layui.form.render('select');
            targetTip();
            return;
        }
        common.request.get({url: 'course/chapter/list', data: {course_id: currentCourseId}}, function (res) {
            chapters = (res.data && res.data.list) ? res.data.list : [];
            var html = '<option value="">请选择章节</option>';
            for (var i = 0; i < chapters.length; i++) {
                html += '<option value="' + chapters[i].id + '"' +
                    (String(chapters[i].id) === String(currentChapterId) ? ' selected' : '') + '>' +
                    '[' + chapters[i].id + '] ' + escAttr(chapters[i].title) + '</option>';
            }
            $('#vod-chapter-select').html(html);
            layui.form.render('select');
            targetTip();
        });
    }

    function doSearch(page) {
        searchPage = page || 1;
        common.request.post({
            url: 'course/video/search-vod',
            data: {
                keyword: $('#vod-pick-keyword').val() || '',
                status: $('#vod-pick-status').val() || '',
                page: searchPage,
                limit: 10
            }
        }, function (res) {
            var d = res.data || {};
            layui.table.render({
                elem: '#vodPickTable',
                id: 'vodPickTable',
                data: d.list || [],
                page: {
                    count: d.total || 0,
                    limit: d.limit || 10,
                    curr: d.page || 1,
                    limits: [10, 20, 50]
                },
                text: {none: '暂无媒资，请调整搜索条件'},
                cols: [[
                    {type: 'checkbox'},
                    {field: 'video_id', minWidth: 190, title: 'VOD视频ID'},
                    {field: 'title', minWidth: 180, title: '标题'},
                    {field: 'duration', width: 90, title: '时长(秒)'},
                    {field: 'cover', width: 80, title: '封面', templet: function (row) { return row.cover ? '<img style="max-width:50px;max-height:40px;" src="' + escAttr(row.cover) + '" data-image="封面">' : '—'; }},
                    {field: 'status', width: 90, title: '状态'},
                    {field: 'transcode_status', width: 100, title: '转码', templet: function (row) { return dict.transcodeStatus[row.transcode_status] || '—'; }},
                    {field: 'imported', width: 100, title: '是否已引入', templet: function (row) { return Number(row.imported) === 1 ? '<span style="color:#f60;">已引入</span>' : '未引入'; }},
                    {width: 90, title: '操作', align: 'center', templet: function (row) {
                        return '<a class="layui-btn layui-btn-normal layui-btn-xs" data-vod-pick="' + escAttr(row.video_id) + '"' +
                            ' data-title="' + escAttr(row.title) + '" data-duration="' + (parseInt(row.duration, 10) || 0) + '"' +
                            ' data-cover="' + escAttr(row.cover) + '">选择</a>';
                    }}
                ]],
                done: function () {
                    layui.form.render();
                }
            });
        });
    }

    layui.table.on('page(vodPickTable)', function (obj) {
        doSearch(obj.curr);
    });

    layui.form.on('select(vodCourseSelect)', function (data) {
        currentCourseId = data.value ? parseInt(data.value, 10) : null;
        currentChapterId = null;
        loadChapters();
        targetTip();
    });

    layui.form.on('select(vodChapterSelect)', function (data) {
        currentChapterId = data.value ? parseInt(data.value, 10) : null;
        targetTip();
    });

    /**
     * 引入单条：新增视频 → 同步播放地址
     *
     * 注意：不写入 VOD 平台封面（默认"中间帧"，且开启 URL 鉴权时直链会 403）；
     *       封面统一由「首帧截帧」自动生成（转码完成/同步兜底时提交截图作业）。
     */
    function importOne(videoId, title, duration, cover, done) {
        common.request.post({
            url: 'course/video/add',
            data: {
                chapter_id: currentChapterId,
                course_id: currentCourseId,
                title: title,
                duration: duration,
                cover_image: '',
                play_url: '',
                vod_video_id: videoId,
                trial_seconds: 0,
                sort: 0
            }
        }, function (addRes) {
            var newId = (addRes.data && addRes.data.id) ? addRes.data.id : 0;
            if (!newId) {
                common.msg.error(addRes.msg || '引入失败');
                done && done(false);
                return;
            }
            common.request.post({url: 'course/video/sync-vod', data: {ids: newId}}, function () {
                done && done(true);
            }, function () {
                common.msg.error('「' + title + '」已引入，但同步失败，请在章节视频页点「VOD同步」重试');
                done && done(true);
            });
        }, function () {
            done && done(false);
        });
    }

    $(document).off('click', '[data-vod-pick]').on('click', '[data-vod-pick]', function () {
        if (!checkTarget()) {
            return;
        }
        var $el = $(this);
        var title = $el.attr('data-title') || '';
        common.msg.confirm('确认将「' + title + '」引入所选章节？', function () {
            importOne($el.attr('data-vod-pick'), title, $el.attr('data-duration') || 0, $el.attr('data-cover') || '', function (ok) {
                if (ok) {
                    common.msg.success('已引入并同步完成');
                    doSearch(searchPage);
                }
            });
        });
    });

    function checkTarget() {
        if (!currentCourseId || !currentChapterId) {
            common.msg.error('请先选择课程与章节');
            return false;
        }
        return true;
    }

    // 批量引入：勾选多条媒资
    $(document).off('click', '#vod-batch-import').on('click', '#vod-batch-import', function () {
        if (!checkTarget()) {
            return;
        }
        var checked = layui.table.checkStatus('vodPickTable').data;
        if (!checked.length) {
            common.msg.error('请勾选需要引入的媒资');
            return;
        }
        common.msg.confirm('确认将选中的 ' + checked.length + ' 条媒资引入所选章节？', function () {
            var $btn = $('#vod-batch-import');
            $btn.addClass('layui-btn-disabled').text('引入中…');
            var index = 0, ok = 0, fail = 0;
            var next = function () {
                if (index >= checked.length) {
                    $btn.removeClass('layui-btn-disabled').text('批量引入');
                    common.msg.success('批量引入完成：成功 ' + ok + ' 条，失败 ' + fail + ' 条', function () {
                        doSearch(searchPage);
                    });
                    return;
                }
                var row = checked[index++];
                importOne(row.video_id, row.title || '', row.duration || 0, row.cover || '', function (success) {
                    success ? ok++ : fail++;
                    next();
                });
            };
            next();
        });
    });

    return {
        /**
         * 页面模式（P3 独立页面）：VOD 选片
         */
        render: function () {
            videoAuth = (window.COURSE_AUTH && window.COURSE_AUTH.video) || {};
            currentCourseId = getQuery('course_id') ? parseInt(getQuery('course_id'), 10) : null;
            currentChapterId = getQuery('chapter_id') ? parseInt(getQuery('chapter_id'), 10) : null;

            $('#courseVodPage').html(pageHtml());
            targetTip();

            $('#vod-pick-search').off('click').on('click', function () {
                doSearch(1);
            });
            $('#vod-pick-keyword').off('keydown').on('keydown', function (e) {
                if (e.keyCode === 13) {
                    doSearch(1);
                }
            });

            loadCourses();
            doSearch(1);
        }
    };
});
