define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'article/type',
        add_url: 'article/type/add',
        edit_url: 'article/type/edit',
        save_url: 'article/type/save',
        delete_url: 'article/type/delete',
        modify_url: 'article/type/modify',
        json_url: 'article/type/json'
    };

    var Controller = {
        index: function () {
            // 预取类型数据，用于「父级类型」列名称映射与搜索下拉数据源
            var pidMap = {};
            common.request.get({url: common.url(init.json_url)}, function (res) {
                (res.data || []).forEach(function (item) {
                    pidMap[item.id] = item.type_name;
                });
            }, function (res) {
                common.msg.error(res.msg || '类型数据加载失败');
            });

            common.table.render({
                init: init,
                page: false, // ArticleTypeService isPage=false，接口返回全量数组，无需分页
                cols: [[
                    {type: "checkbox", fixed: 'left'},
                    {field: 'id', width: 80, title: 'ID', search: false},
                    {field: 'type_name', minWidth: 160, title: '类型名称', search: true},
                    {
                        field: 'pid',
                        minWidth: 160,
                        title: '父级类型',
                        templet: function (data) {
                            if (!data.pid || data.pid == 0) {
                                return '<span class="layui-badge layui-bg-gray">顶级</span>';
                            }
                            return pidMap[data.pid] || ('<span class="layui-badge layui-bg-orange">未知</span>');
                        },
                        search: 'xmSelect',
                        searchUrl: common.url(init.json_url),
                        parasData: (res) => {
                            let temp = [];
                            (res.data || []).map((v) => {
                                temp.push({name: v.type_name, value: v.id})
                            })
                            return temp
                        }
                    },
                    {field: 'sort', width: 90, title: '排序', edit: 'text', search: false},
                    {field: 'create_time', title: '添加时间', minWidth: 110, sort: true, search: 'range'},
                    {
                        width: 120,
                        fixed: 'right',
                        title: '操作',
                        templet: common.table.tool,
                        operat: [
                            'edit',
                            'delete'
                        ]
                    }
                ]],
            });
            common.listen();
        },
        add: function () {
            var $ = layui.jquery;
            common.request.get({url: common.url(init.json_url)}, function (res) {
                var list = res.data || [];
                var html = '<option value="0">顶级</option>';
                list.forEach(function (item) {
                    if (item.pid == 0) {
                        html += '<option value="' + item.id + '">' + item.type_name + '</option>';
                    }
                });
                $('#type-dropdown').html(html);
                layui.form.render('select');
            }, function (res) {
                common.msg.error(res.msg || '父级类型加载失败');
            });

            common.listen();
        },
        edit: function () {
            var $ = layui.jquery;
            common.request.get({url: common.url(init.json_url)}, function (res) {
                var list = res.data || [];
                var curId = (layui.form.val('component-form').id || '').toString();
                var curPid = ($('#type-dropdown').data('pid') || 0).toString();

                // 递归收集当前ID自身及其全部后代ID，避免形成循环父子关系
                var excludeIds = {};
                (function collect(pid) {
                    list.forEach(function (d) {
                        if (d.pid.toString() === pid && !excludeIds[d.id]) {
                            excludeIds[d.id] = true;
                            collect(d.id.toString());
                        }
                    });
                })(curId);

                // 仅展示一级类型（pid==0），排除自身及后代
                var html = '<option value="0"' + (curPid === '0' ? ' selected=""' : '') + '>顶级</option>';
                list.forEach(function (item) {
                    if (item.pid == 0 && !excludeIds[item.id]) {
                        var selected = (item.id.toString() === curPid) ? ' selected=""' : '';
                        html += '<option value="' + item.id + '"' + selected + '>' + item.type_name + '</option>';
                    }
                });
                $('#type-dropdown').html(html);
                layui.form.render('select');
            }, function (res) {
                common.msg.error(res.msg || '父级类型加载失败');
            });

            common.listen();
        },
    };
    return Controller;
})
