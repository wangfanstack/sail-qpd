define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'exam',
        add_url: 'exam/add',
        edit_url: 'exam/edit',
        save_url: 'exam/save',
        delete_url: 'exam/delete',
        modify_url: 'exam/modify',
        config_url: 'exam/config',
        records_url: 'exam/records',
        // 缓存选择题态已输入的选项内容，切换题型时保留
        _examOptionCache: {},
    };

    var Controller = {
        // 题库列表
        index: function () {
            common.table.render({
                init: init,
                toolbar: ['refresh', 'add', 'delete'],
                cols: [[
                    {type: 'checkbox', fixed: 'left'},
                    {field: 'id', width: 80, title: 'ID', sort: true},
                    {field: 'question_type_name', width: 100, title: '类型'},
                    {field: 'title', title: '题目标题', minWidth: 200},
                    {field: 'answer', width: 100, title: '正确答案'},
                    {field: 'sort', width: 80, title: '排序'},
                    {
                        field: 'status',
                        width: 100,
                        title: '状态',
                        templet: common.table.switch,
                        tips: '启用|禁用',
                        search: 'select',
                        selectList: {0: '禁用', 1: '启用'},
                    },
                    {
                        field: 'question_type',
                        title: '题型',
                        width: 100,
                        hide: true,
                        search: 'select',
                        selectList: {1: '选择题', 2: '判断题'},
                    },
                    {
                        field: 'create_time',
                        width: 170,
                        title: '创建时间',
                        sort: true,
                        templet: '#createTimeTpl',
                        search: 'range',
                    },
                    {
                        fixed: 'right',
                        minWidth: 150,
                        title: '操作',
                        align: 'center',
                        templet: common.table.tool,
                        operat: [
                            'edit',
                            'delete',
                        ]
                    }
                ]],
            });
            common.listen();
        },

        // 生成单个选项输入框 HTML
        // key: 选项标识; val: 默认值; fixed: 是否固定不可编辑
        _examOptionHtml: function (key, val, fixed) {
            var ro = fixed ? ' readonly' : '';
            var v = (val === undefined || val === null) ? '' : String(val);
            v = v.replace(/"/g, '&quot;');
            return '<div class="option-item" style="margin-bottom:8px;">' +
                '<span style="display:inline-block;width:30px;">' + key + '</span>' +
                '<input type="text" name="options[' + key + ']" class="layui-input" style="display:inline-block;width:300px;" placeholder="选项' + key + '" value="' + v + '"' + ro + '>' +
                '</div>';
        },

        // 根据题目类型渲染选项列表与正确答案下拉
        // type: 1=选择题, 2=判断题
        _renderExamByType: function (type) {
            var $ = layui.$;
            var self = this;
            var optList = $('#option-list');
            var answerSel = $('select[name="answer"]');
            var answerVal = answerSel.val();

            if (type == 2) {
                // 判断题：仅 A(对)、B(错)，固定不可编辑；答案仅可选 A/B
                optList.html(
                    self._examOptionHtml('A', '对', true) +
                    self._examOptionHtml('B', '错', true)
                );
                answerSel.html('<option value="A">A</option><option value="B">B</option>');
                $('#options-container').show();
            } else {
                // 选择题：保持 A B C D 可编辑，仅选择题态才缓存已输入内容（避免被判断题固定值污染）
                optList.find('input').each(function () {
                    var m = $(this).attr('name').match(/options\[(\w+)\]/);
                    if (m) self._examOptionCache[m[1]] = $(this).val();
                });
                optList.html(
                    self._examOptionHtml('A', self._examOptionCache['A'] || '') +
                    self._examOptionHtml('B', self._examOptionCache['B'] || '') +
                    self._examOptionHtml('C', self._examOptionCache['C'] || '') +
                    self._examOptionHtml('D', self._examOptionCache['D'] || '')
                );
                answerSel.html('<option value="">请选择</option><option value="A">A</option><option value="B">B</option><option value="C">C</option><option value="D">D</option>');
                $('#options-container').show();
            }
            layui.form.render('select');
            // 恢复正确答案选中项（仅当该选项在当前题型中存在）
            if (answerVal && answerSel.find('option[value="' + answerVal + '"]').length) {
                answerSel.val(answerVal);
                layui.form.render('select');
            }
        },

        // 添加题目
        add: function () {
            common.listen();
            var self = this;
            var $ = layui.$;
            // 状态开关：同步到隐藏域，确保“禁用”也能正确提交（layui 不提交未勾选的 checkbox）
            layui.form.on('switch(status)', function (obj) {
                $('#status_value').val(obj.elem.checked ? 1 : 0);
            });
            // 初始默认选择题时保留静态 A/B/C/D；若默认判断题则按要求渲染
            var initType = $('select[name="question_type"]').val();
            if (initType == 2) {
                self._renderExamByType(2);
            }
            // 监听题目类型切换：选择题与判断题互不干扰
            layui.form.on('select(question_type)', function (data) {
                self._renderExamByType(data.value);
            });
        },

        // 编辑题目
        edit: function () {
            common.listen();
            var self = this;
            var $ = layui.$;
            // 回显题型与正确答案选中项（静态 select 不会自动读取 data-value）
            ['question_type', 'answer'].forEach(function (name) {
                var val = $('select[name="' + name + '"]').attr('data-value');
                if (val !== undefined && val !== '') {
                    $('select[name="' + name + '"]').val(val);
                }
            });
            layui.form.render('select');
            // 根据题目类型渲染选项与答案下拉
            var questionType = $('select[name="question_type"]').val();
            if (questionType == 2) {
                // 判断题：强制仅 A(对)/B(错)，答案仅可选 A/B
                self._renderExamByType(2);
            } else {
                // 选择题：保持服务端渲染的现有选项与答案，互不干扰
                $('#options-container').show();
            }
            // 监听题目类型切换：选择题与判断题互不干扰
            layui.form.on('select(question_type)', function (data) {
                self._renderExamByType(data.value);
            });
            // 状态开关：同步到隐藏域，确保“禁用”也能正确提交（layui 不提交未勾选的 checkbox）
            layui.form.on('switch(status)', function (obj) {
                $('#status_value').val(obj.elem.checked ? 1 : 0);
            });
            // 编辑弹窗为 iframe，表单较高时下拉面板易被底部边界截断，
            // 将“正确答案”下拉改为向上展开，确保 C、D 选项完整可见可点
            var answerSel = $('select[name="answer"]');
            var answerWrap = answerSel.next('.layui-form-select');
            if (!answerWrap.length) {
                answerWrap = answerSel.prev('.layui-form-select');
            }
            answerWrap.addClass('answer-select-up');
        },

        // 考试配置
        config: function () {
            common.listen();
        },

        // 考试记录列表
        records: function () {
            common.table.render({
                init: {
                    table_elem: '#currentTable',
                    table_render_id: 'currentTableRenderId',
                    index_url: 'exam/records',
                },
                toolbar: ['refresh'],
                cols: [[
                    {field: 'id', width: 80, title: 'ID', sort: true},
                    {field: 'uid', width: 80, title: '用户ID'},
                    {field: 'username', width: 120, title: '用户名'},
                    {field: 'total_questions', width: 80, title: '总题数'},
                    {field: 'correct_count', width: 80, title: '答对数'},
                    {field: 'score', width: 80, title: '得分'},
                    {
                        field: 'is_pass',
                        width: 100,
                        title: '是否通过',
                        templet: '#isPassTpl',
                        search: 'select',
                        selectList: {0: '未通过', 1: '通过'},
                    },
                    {
                        field: 'create_time',
                        width: 170,
                        title: '考试时间',
                        sort: true,
                        templet: '#createTimeTpl',
                        search: 'range',
                    },
                ]],
            });
            common.listen();
        },
    };
    return Controller;
});
