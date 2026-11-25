define([], function () {
    var common = layui.common;
    // 局部 jQuery 别名（项目未挂全局 $，统一取 layui.$）
    var $ = layui.$ || layui.jquery;
    var auth = (window.COURSE_AUTH && window.COURSE_AUTH.word) || {};
    var formLayer = null;

    function switchTpl(d) {
        var checked = Number(d.status) === 1 ? 'checked' : '';
        return '<input type="checkbox" lay-skin="switch" lay-text="启用|停用" lay-filter="wordStatus" value="' + d.id + '" ' + checked + '>';
    }

    function operatTpl(d) {
        var html = '';
        if (auth.edit === 1) {
            html += '<a class="layui-btn layui-btn-success layui-btn-xs" data-word-action="edit" data-id="' + d.id + '" data-word="' + d.word + '" data-status="' + d.status + '">编辑</a>';
        }
        if (auth.delete === 1) {
            html += '<a class="layui-btn layui-btn-danger layui-btn-xs" data-word-action="delete" data-id="' + d.id + '">删除</a>';
        }
        return html;
    }

    function cols() {
        return [[
            {field: 'id', width: 70, title: 'ID', sort: true},
            {field: 'word', minWidth: 200, title: '词语'},
            {field: 'status', width: 110, title: '状态', templet: switchTpl},
            {width: 130, title: '操作', align: 'center', templet: operatTpl}
        ]];
    }

    function reloadList() {
        common.request.get('course/word/list', function (res) {
            var list = (res.data && res.data.list) ? res.data.list : [];
            layui.table.render({
                elem: '#wordTable',
                data: list,
                page: false,
                limit: 10000,
                text: {none: '暂无敏感词，点击「新增敏感词」或「批量导入」添加'},
                cols: cols(),
                done: function () {
                    layui.form.render();
                }
            });
        });
    }

    function listHtml() {
        var btn = '';
        if (auth.add === 1) {
            btn = '<button class="layui-btn layui-btn-sm layui-btn-normal" id="word-add-btn">新增敏感词</button>';
            btn += '<button class="layui-btn layui-btn-sm layui-btn-primary" id="word-batch-btn">批量导入</button>';
        }
        return '<div style="padding:15px;">' +
            '<div class="layui-btn-container" style="margin-bottom:10px;">' + btn + '</div>' +
            '<table id="wordTable" lay-filter="wordTable"></table>' +
            '</div>';
    }

    function openForm(d) {
        var isEdit = !!d;
        d = d || {};
        var html = '<form class="layui-form" style="padding:20px;" lay-filter="wordForm">' +
            (isEdit ? '<input type="hidden" name="id" value="' + d.id + '">' : '') +
            '<div class="layui-form-item">' +
            '<label class="layui-form-label">词语</label>' +
            '<div class="layui-input-block"><input class="layui-input" name="word" maxlength="64" lay-verify="required" placeholder="请输入敏感词（最多 64 字）" value="' + (d.word || '') + '"></div>' +
            '</div>' +
            '<div class="layui-form-item">' +
            '<label class="layui-form-label">状态</label>' +
            '<div class="layui-input-block"><input type="hidden" name="status" value="' + (d.status === undefined ? 1 : d.status) + '"><input type="checkbox" lay-skin="switch" lay-text="启用|停用" lay-filter="wordFormStatus" ' + (Number(d.status) === 1 ? 'checked' : '') + '></div>' +
            '</div>' +
            '<div class="layui-form-item" style="text-align:center;margin-top:20px;">' +
            '<button type="submit" class="layui-btn layui-btn-normal" lay-submit lay-filter="wordFormSubmit">提交</button>' +
            '</div>' +
            '</form>';
        formLayer = layui.layer.open({
            type: 1,
            title: isEdit ? '编辑敏感词' : '新增敏感词',
            area: ['440px', '260px'],
            content: html,
            success: function () {
                layui.form.render();
            }
        });
    }

    layui.form.on('switch(wordFormStatus)', function (obj) {
        $(obj.elem).closest('form').find('input[name="status"]').val(obj.elem.checked ? 1 : 0);
    });

    layui.form.on('submit(wordFormSubmit)', function (data) {
        var field = data.field;
        var url = field.id ? 'course/word/save' : 'course/word/add';
        common.request.post({url: url, data: field}, function (res) {
            common.msg.success(res.msg || '保存成功', function () {
                layui.layer.close(formLayer);
                reloadList();
            });
        });
        return false;
    });

    layui.form.on('switch(wordStatus)', function (obj) {
        common.request.post({url: 'course/word/modify', data: {id: obj.value, field: 'status', value: obj.elem.checked ? 1 : 0}}, function () {
            reloadList();
        });
    });

    /**
     * 批量导入：每行一个词（兼容逗号/顿号分隔），逐条调用新增接口（复用 adminCourseWordAdd 权限）
     * 与单条新增保持同一套后端校验（长度、空值），结束后汇总成功/失败
     */
    function openBatchForm() {
        var html = '<form class="layui-form" style="padding:20px;" lay-filter="wordBatchForm">' +
            '<div class="layui-form-item">' +
            '<label class="layui-form-label">词语列表</label>' +
            '<div class="layui-input-block">' +
            '<textarea class="layui-textarea" id="word-batch-text" rows="10" placeholder="每行一个敏感词（也支持逗号/顿号分隔），最多 200 个，单个不超过 64 字"></textarea>' +
            '<div class="layui-form-mid layui-word-aux">重复词自动去重；已存在的词会计入失败数</div>' +
            '</div>' +
            '</div>' +
            '<div class="layui-form-item" style="text-align:center;">' +
            '<button type="button" class="layui-btn layui-btn-normal" id="word-batch-submit">开始导入</button>' +
            '</div>' +
            '</form>';
        var batchLayer = layui.layer.open({
            type: 1,
            title: '批量导入敏感词',
            area: ['520px', '420px'],
            content: html,
            success: function () {
                layui.form.render();
                $('#word-batch-submit').off('click').on('click', function () {
                    var raw = $('#word-batch-text').val() || '';
                    var words = [];
                    raw.split(/[\n,，、;；]/).forEach(function (w) {
                        w = String(w).trim();
                        if (w !== '' && words.indexOf(w) === -1) {
                            words.push(w);
                        }
                    });
                    if (!words.length) {
                        common.msg.error('请输入需要导入的敏感词');
                        return;
                    }
                    if (words.length > 200) {
                        common.msg.error('单次最多导入 200 个敏感词');
                        return;
                    }
                    for (var i = 0; i < words.length; i++) {
                        if (words[i].length > 64) {
                            common.msg.error('存在超过 64 字的词，请先修正：' + words[i]);
                            return;
                        }
                    }

                    var $btn = $('#word-batch-submit');
                    $btn.addClass('layui-btn-disabled').text('导入中…');
                    var ok = 0, fail = 0, firstFail = '', index = 0;
                    var next = function () {
                        if (index >= words.length) {
                            layui.layer.close(batchLayer);
                            common.msg.success('导入完成：成功 ' + ok + ' 个，失败 ' + fail + ' 个' + (firstFail ? '（首个失败原因：' + firstFail + '）' : ''), function () {
                                reloadList();
                            });
                            return;
                        }
                        var word = words[index++];
                        common.request.post({url: 'course/word/add', data: {word: word, status: 1}}, function () {
                            ok++;
                            next();
                        }, function (res) {
                            fail++;
                            if (firstFail === '') {
                                firstFail = (res && res.msg) ? res.msg : '未知原因';
                            }
                            next();
                        });
                    };
                    next();
                });
            }
        });
    }

    $(document).off('click', '[data-word-action]').on('click', '[data-word-action]', function () {
        var action = $(this).attr('data-word-action');
        var id = $(this).attr('data-id');
        if (action === 'edit') {
            openForm({id: id, word: $(this).attr('data-word'), status: $(this).attr('data-status')});
        } else if (action === 'delete') {
            common.msg.confirm('确定删除该敏感词？删除后评论将不再拦截该词，已发表评论不受影响。', function () {
                common.request.post({url: 'course/word/delete', data: {id: id}}, function (res) {
                    common.msg.success(res.msg || '删除成功', function () {
                        reloadList();
                    });
                });
            });
        }
    });

    return {
        /**
         * 页面模式（P3 独立页面）：渲染到容器
         * @param {String} container 容器选择器，默认 #courseWordPage
         */
        render: function (container) {
            auth = (window.COURSE_AUTH && window.COURSE_AUTH.word) || {};
            $(container || '#courseWordPage').html(listHtml());
            reloadList();
            $('#word-add-btn').off('click').on('click', function () {
                openForm(null);
            });
            $('#word-batch-btn').off('click').on('click', function () {
                openBatchForm();
            });
        }
    };
});