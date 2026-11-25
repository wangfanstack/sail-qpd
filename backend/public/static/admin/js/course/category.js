define([], function () {
    var common = layui.common;
    // 局部 jQuery 别名（项目未挂全局 $，统一取 layui.$）
    var $ = layui.$ || layui.jquery;
    var auth = (window.COURSE_AUTH && window.COURSE_AUTH.category) || {};
    var listLayer = null;
    var formLayer = null;

    // 开关列模板
    function switchTpl(field, filterName, tips) {
        return function (d) {
            var checked = Number(d[field]) === 1 ? 'checked' : '';
            return '<input type="checkbox" lay-skin="switch" lay-text="' + tips + '" lay-filter="' + filterName + '" value="' + d.id + '" ' + checked + '>';
        };
    }

    // 操作列模板
    function operatTpl(d) {
        var html = '';
        if (auth.edit === 1) {
            html += '<a class="layui-btn layui-btn-success layui-btn-xs" data-cate-action="edit" data-id="' + d.id + '" data-name="' + d.name + '" data-icon="' + d.icon + '" data-sort="' + d.sort + '" data-is_show="' + d.is_show + '" data-status="' + d.status + '">编辑</a>';
        }
        if (auth.delete === 1) {
            html += '<a class="layui-btn layui-btn-danger layui-btn-xs" data-cate-action="delete" data-id="' + d.id + '">删除</a>';
        }
        return html;
    }

    // 表格列配置
    function cols() {
        return [[
            {field: 'id', width: 70, title: 'ID', sort: true},
            {field: 'name', minWidth: 140, title: '名称'},
            {field: 'icon_url', width: 100, title: '图标', templet: function (d) { return d.icon_url ? '<img style="max-width:50px;max-height:50px;" src="' + d.icon_url + '" data-image="图标">' : '—'; }},
            {field: 'sort', width: 80, title: '排序', sort: true},
            {field: 'is_show', width: 110, title: '是否展示', templet: switchTpl('is_show', 'categoryIsShow', '展示|隐藏')},
            {field: 'status', width: 110, title: '状态', templet: switchTpl('status', 'categoryStatus', '启用|禁用')},
            {width: 150, title: '操作', align: 'center', templet: operatTpl}
        ]];
    }

    // 加载列表数据并渲染（common.request 内置 loading，无需重复展示）
    function reloadList() {
        common.request.get('course/category/list', function (res) {
            var list = (res.data && res.data.list) ? res.data.list : [];
            layui.table.render({
                elem: '#categoryTable',
                data: list,
                page: false,
                limit: 10000,
                text: {none: '暂无分类，点击「新增分类」添加'},
                cols: cols(),
                done: function () {
                    layui.form.render();
                }
            });
        });
    }

    // 列表弹层 HTML
    function listHtml() {
        var btn = '';
        if (auth.add === 1) {
            btn = '<button class="layui-btn layui-btn-sm layui-btn-normal" id="category-add-btn">新增分类</button>';
        }
        return '<div style="padding:15px;">' +
            '<div class="layui-btn-container" style="margin-bottom:10px;">' + btn + '</div>' +
            '<table id="categoryTable" lay-filter="categoryTable"></table>' +
            '</div>';
    }

    // 表单弹层
    function openForm(d) {
        var isEdit = !!d;
        d = d || {};
        var html = '<form class="layui-form" style="padding:20px;" lay-filter="categoryForm">' +
            (isEdit ? '<input type="hidden" name="id" value="' + d.id + '">' : '') +
            '<div class="layui-form-item">' +
            '<label class="layui-form-label">名称</label>' +
            '<div class="layui-input-block"><input class="layui-input" name="name" lay-verify="required" placeholder="请输入分类名称" value="' + (d.name || '') + '"></div>' +
            '</div>' +
            '<div class="layui-form-item">' +
            '<label class="layui-form-label">图标</label>' +
            '<div class="layui-input-block"><input class="layui-input" name="icon" placeholder="OSS相对路径" value="' + (d.icon || '') + '">' +
            (d.icon_url ? '<img style="max-height:40px;margin-top:6px;" src="' + d.icon_url + '" data-image="图标">' : '') +
            '</div>' +
            '</div>' +
            '<div class="layui-form-item">' +
            '<label class="layui-form-label">排序</label>' +
            '<div class="layui-input-block"><input class="layui-input" name="sort" type="number" min="0" step="1" value="' + (d.sort === undefined ? 0 : d.sort) + '"></div>' +
            '</div>' +
            '<div class="layui-form-item">' +
            '<label class="layui-form-label">是否展示</label>' +
            '<div class="layui-input-block"><input type="hidden" name="is_show" value="' + (d.is_show === undefined ? 1 : d.is_show) + '"><input type="checkbox" lay-skin="switch" lay-text="展示|隐藏" lay-filter="cateFormIsShow" ' + (Number(d.is_show) === 1 ? 'checked' : '') + '></div>' +
            '</div>' +
            '<div class="layui-form-item">' +
            '<label class="layui-form-label">状态</label>' +
            '<div class="layui-input-block"><input type="hidden" name="status" value="' + (d.status === undefined ? 1 : d.status) + '"><input type="checkbox" lay-skin="switch" lay-text="启用|禁用" lay-filter="cateFormStatus" ' + (Number(d.status) === 1 ? 'checked' : '') + '></div>' +
            '</div>' +
            '<div class="layui-form-item" style="text-align:center;margin-top:20px;">' +
            '<button type="submit" class="layui-btn layui-btn-normal" lay-submit lay-filter="categoryFormSubmit">提交</button>' +
            '</div>' +
            '</form>';
        formLayer = layui.layer.open({
            type: 1,
            title: isEdit ? '编辑分类' : '新增分类',
            area: ['520px', '460px'],
            content: html,
            success: function () {
                layui.form.render();
            }
        });
    }

    // 表单开关同步隐藏域
    layui.form.on('switch(cateFormIsShow)', function (obj) {
        $(obj.elem).closest('form').find('input[name="is_show"]').val(obj.elem.checked ? 1 : 0);
    });
    layui.form.on('switch(cateFormStatus)', function (obj) {
        $(obj.elem).closest('form').find('input[name="status"]').val(obj.elem.checked ? 1 : 0);
    });

    // 表单提交
    layui.form.on('submit(categoryFormSubmit)', function (data) {
        var field = data.field;
        var url = field.id ? 'course/category/save' : 'course/category/add';
        common.request.post({url: url, data: field}, function (res) {
            common.msg.success(res.msg || '保存成功', function () {
                layui.layer.close(formLayer);
                reloadList();
            });
        });
        return false;
    });

    // 列表行内开关
    layui.form.on('switch(categoryIsShow)', function (obj) {
        categoryModify(obj.value, 'is_show', obj.elem.checked ? 1 : 0);
    });
    layui.form.on('switch(categoryStatus)', function (obj) {
        categoryModify(obj.value, 'status', obj.elem.checked ? 1 : 0);
    });

    function categoryModify(id, field, value) {
        common.request.post({url: 'course/category/modify', data: {id: id, field: field, value: value}}, function () {
            reloadList();
        });
    }

    // 新增/编辑/删除按钮事件（模块级注册一次）
    $(document).off('click', '[data-cate-action]').on('click', '[data-cate-action]', function () {
        var action = $(this).attr('data-cate-action');
        if (action === 'add') {
            openForm(null);
        } else if (action === 'edit') {
            openForm({
                id: $(this).attr('data-id'),
                name: $(this).attr('data-name'),
                icon: $(this).attr('data-icon'),
                sort: $(this).attr('data-sort'),
                is_show: $(this).attr('data-is_show'),
                status: $(this).attr('data-status')
            });
        } else if (action === 'delete') {
            var id = $(this).attr('data-id');
            common.msg.confirm('确定删除该分类？删除后该分类下的课程将变为「未分类」，课程与用户学习数据不受影响。', function () {
                common.request.post({url: 'course/category/delete', data: {id: id}}, function (res) {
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
         * @param {String} container 容器选择器，默认 #courseCategoryPage
         */
        render: function (container) {
            auth = (window.COURSE_AUTH && window.COURSE_AUTH.category) || {};
            $(container || '#courseCategoryPage').html(listHtml());
            reloadList();
            $('#category-add-btn').off('click').on('click', function () {
                openForm(null);
            });
        }
    };
});