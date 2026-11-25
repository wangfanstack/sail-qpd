define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'system/waterType',
        add_url: 'system/waterType/add',
        edit_url: 'system/waterType/edit',
        save_url: 'system/waterType/save',
        delete_url: 'system/waterType/delete',
        coin_url: 'system/coin/json'
    };

    var Controller = {
        index: function () {
            layui.use(['treeTable'], function () {
                var treeTable = layui.treeTable
                    , $ = layui.$

                let cols = common.table.formatCols([[
                    {type: 'checkbox', fixed: 'left'},
                    {field: 'name', minWidth: 80, title: '名称', align: 'left', search: true},
                    {field: 'code', minWidth: 80, title: '别名', align: 'left', search: true},
                    {
                        field: 'coin_ids',
                        minWidth: 80,
                        title: '关联币种',
                        templet: function (d) {
                            return d[this.field].map(v => '<span class="layui-badge-rim">' + v + '</span>')
                        },
                    },
                    {field: 'about', minWidth: 80, title: '备注', align: 'left', search: false},
                    {
                        width: 200,
                        title: '操作',
                        fixed: 'right',
                        templet: common.table.tool,
                        operat: [
                            [{
                                text: '添加下级',
                                url: init.add_url,
                                method: 'open',
                                auth: 'add',
                                class: 'layui-btn layui-btn-xs layui-btn-normal',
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
                    toolbar: ['refresh', 'add', 'delete',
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
                            name: 'name',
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
            layui.use(['layCascader'], function () {
                let $ = layui.$
                    , form = layui.form
                    , layCascader = layui.layCascader

                common.request.get({url: common.url(init.index_url)}, function (res) {
                    let temp = []
                    for (let i in res.data) {
                        let d = res.data[i]
                        temp[i] = {id: d.id, pid: d.pid, value: d.id.toString(), label: d.name}
                    }
                    let tree = common.table.buildTree(temp, 'id', 'pid', 'children')
                    tree.unshift({id: '0', pid: '0', value: '0', label: '顶级分类'})
                    let val = (layui.form.val('component-form').pid || 0).toString();
                    layCascader({
                        elem: '#water-dropdown',
                        value: val,
                        options: tree,
                        clearable: true,
                        filterable: true,
                        props: {
                            checkStrictly: true
                        },
                    });
                })

                common.xm.checkbox({
                    elem: '#coin_ids',
                    name: 'coin_ids',
                    url: init.coin_url,
                    parseData: function (res) {
                        return res.data.map(v => {
                            return {val: v.id, title: v.name_cn}
                        })
                    },
                })

                common.listen();
            })
        },
        edit: function () {
            layui.use(['layCascader'], function () {
                let $ = layui.$
                    , form = layui.form
                    , layCascader = layui.layCascader
                common.request.get({url: common.url(init.index_url)}, function (res) {
                    let temp = []
                    for (let i in res.data) {
                        let d = res.data[i]
                        temp[i] = {id: d.id, pid: d.pid, value: d.id.toString(), label: d.name}
                    }
                    let tree = common.table.buildTree(temp, 'id', 'pid', 'children')
                    tree.unshift({id: '0', pid: '0', value: '0', label: '顶级分类'})
                    let val = (layui.form.val('component-form').pid || 0).toString();
                    layCascader({
                        elem: '#water-dropdown',
                        value: val,
                        options: tree,
                        clearable: true,
                        filterable: true,
                        props: {
                            checkStrictly: true
                        },
                    });
                })

                common.xm.checkbox({
                    elem: '#coin_ids',
                    name: 'coin_ids',
                    value: $('#coin_ids').data('value'),
                    url: init.coin_url,
                    parseData: function (res) {
                        return res.data.map(v => {
                            return {val: v.id, title: v.name_cn}
                        })
                    },
                })
                common.listen();
            })
        },
    }
    return Controller;
})