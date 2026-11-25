define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'system/menu',
        add_url: 'system/menu/add',
        edit_url: 'system/menu/edit',
        save_url: 'system/menu/save',
        delete_url: 'system/menu/delete',
        modify_url: 'system/menu/modify',
        cache_url: 'system/menu/refresh_cache'
    };

    var Controller = {
        index: function () {
            layui.use(['treeTable'], function () {
                var treeTable = layui.treeTable
                    , $ = layui.$

                let cols = common.table.formatCols([[
                    //{type: 'checkbox', fixed: 'left'},
                    {field: 'title', fixed: 'left', width: 180, title: '规则名称', search: true},
                    // {field: 'icon', width: 80, title: '图标', templet: common.table.icon},
                    {
                        field: 'auth_type',
                        width: 80,
                        title: '类型',
                        templet: function (d) {
                            if (d.is_home === 1) {
                                return '<span class="layui-badge layui-badge">首页</span>';
                            }
                            switch (d.auth_type) {
                                case '2':
                                    return '<span class="layui-badge layui-bg-blue">按钮</span>';
                                    break;
                                case '3':
                                    return '<span class="layui-badge layui-bg-gray">接口</span>';
                                    break;
                                default:
                                    return '<span class="layui-badge layui-bg-green">菜单</span>';
                                    break;
                            }
                        },
                        search: 'select',
                        selectList: {1: '菜单', 2: '按钮', 3: '接口'},
                    },
                    {
                        field: 'route',
                        width: 260,
                        title: '路由',
                        templet: function (d) {
                            if (d.methods.length > 0) {
                                return '<span class="layui-badge layui-bg-orange">'+d.methods+'</span> '+d.route;
                            }else {
                                return '';
                            }
                        },
                        search: 'select',
                        selectList: {1: '菜单', 2: '按钮', 3: '接口'},
                    },
                    /*{field: 'route', minWidth: 80, title: '路由', align: 'left', search: true},*/
                    {field: 'about', minWidth: 80, title: '备注', search: false},
                    {
                        field: 'status',
                        title: '状态',
                        width: 80,
                        templet: common.table.switch,
                        search: 'select',
                        selectList: {0: '禁用', 1: '启用'},
                    },
                    {field: 'sort', width: 80, title: '排序', edit: 'text', search: false},
                    {
                        width: 185,
                        title: '操作',
                        templet: common.table.tool,
                        operat: [
                            [{
                                text: '添加下级',
                                url: init.add_url,
                                method: 'open',
                                auth: 'add',
                                class: 'layui-btn layui-btn-xs layui-btn-normal',
                                extend: 'data-full="true"',
                            }],
                            'edit',
                            'delete'
                        ]
                    }
                ]], init)

                let options = {
                    init: init,
                    id: init.table_render_id,
                    elem: init.table_elem,
                    url: common.url(init.index_url),
                    toolbar: ['refresh', 'add',
                        [{
                            text: '重载缓存',
                            url: init.cache_url,
                            method: 'get',
                            auth: 'cache',
                            class: 'layui-btn layui-btn-sm layui-btn-primary',
                            icon: 'layui-icon layui-icon-template-1',
                            reload: false, // 是否刷新本表格
                        }]
                    ],
                    page: false,
                    skin: 'line',
                    cols: cols,
                    tree: {
                        customName: {
                            name: 'title',
                            pid: 'pid',
                        }
                    },
                    parseData: function (res) {
                        res = common.table.parseData(res)
                        res.data = common.table.buildTree(res.data)
                        return res;
                    },
                }
                options = common.table.buildOptions(options)
                let treeMenu = treeTable.render(options);
                $('body').on('click', '[data-treetable-refresh]', function () {
                    treeMenu.reload()
                });
                // 监听表格搜索开关显示
                common.table.listenToolbar(options.layFilter, options.id);
                // 监听表格开关切换
                common.table.listenSwitch({filter: 'status', url: init.modify_url});
                // 监听表格开关切换
                common.table.listenEdit(init, options.layFilter, init.table_render_id, true);
                common.listen();
            })
        },
        add: function () {
            layui.use(['iconPicker','layCascader'], function () {
                let $ = layui.$
                    , dropdown = layui.dropdown
                    , form = layui.form
                    , iconPicker = layui.iconPicker
                    , layCascader = layui.layCascader

                let avgs = {
                    filter: {auth_type: [1, 2]},
                    op: {auth_type: 'in'}
                }
                common.request.get({url: common.url(init.index_url, avgs)}, function (res) {
                    let temp = []
                    for (let i in res.data) {
                        let d = res.data[i]
                        temp[i] = {id: d.id, pid: d.pid, value: d.id.toString(), label: d.title}
                    }
                    let tree = common.table.buildTree(temp, 'id', 'pid', 'children')
                    tree.unshift({id: '0', pid: '0', value: '0', label: '顶级菜单'})
                    let val = (layui.form.val('component-form').pid || 0).toString();
                    layCascader({
                        elem: '#menu-dropdown',
                        value: val,
                        options: tree,
                        clearable: true,
                        filterable: true,
                        props: {
                            checkStrictly: true
                        },
                    });
                })
                iconPicker.render({
                    elem: '#iconPicker',
                    type: 'fontClass',
                });

                // 表单联动
                common.form.linkDisplay.render({
                    filter: 'component-form', // 表单filter
                    node: ['auth_type', 'methods'] // 监听的节点filter
                })

                common.listen();
            })
        },
        edit: function () {
            layui.use(['iconPicker','layCascader'], function () {
                let $ = layui.$
                    , dropdown = layui.dropdown
                    , iconPicker = layui.iconPicker

                let avgs = {
                    filter: {auth_type: [1, 2]},
                    op: {auth_type: 'in'}
                }
                common.request.get({url: common.url(init.index_url, avgs)}, function (res) {
                    let temp = []
                    for (let i in res.data) {
                        let d = res.data[i]
                        temp[i] = {id: d.id, pid: d.pid, value: d.id.toString(), label: d.title}
                    }
                    let tree = common.table.buildTree(temp, 'id', 'pid', 'children')
                    tree.unshift({id: '0', pid: '0', value: '0', label: '顶级菜单'})
                    let val = (layui.form.val('component-form').pid || 0).toString();
                    var layCascader = layui.layCascader;
                    layCascader({
                        elem: '#menu-dropdown',
                        value: val,
                        options: tree,
                        clearable: true,
                        filterable: true,
                        props: {
                            checkStrictly: true
                        },
                    });
                })
                iconPicker.render({
                    elem: '#iconPicker',
                    type: 'fontClass',
                });
                let icon = layui.form.val().icon
                if (icon) {
                    iconPicker.checkIcon('iconPicker', icon);
                }

                // 表单联动
                common.form.linkDisplay.render({
                    filter: 'component-form', // 表单filter
                    node: ['auth_type', 'methods'] // 监听的节点filter
                })

                common.listen();
            })
        },
    }
    return Controller;
})