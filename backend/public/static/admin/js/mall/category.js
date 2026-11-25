define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'mall/category',
        add_url: 'mall/category/add',
        edit_url: 'mall/category/edit',
        save_url: 'mall/category/save',
        delete_url: 'mall/category/delete',
        modify_url: 'mall/category/modify'
    };

    var Controller = {
        index: function () {
            layui.use(['treeTable'], function () {
                var treeTable = layui.treeTable
                    , $ = layui.$

                let cols = common.table.formatCols([[
                    {type: 'checkbox', fixed: 'left'},
                    {field: 'image.url', minWidth: 100, title: '分类图片', templet: common.table.image},
                    {field: 'name', minWidth: 200, title: '分类标题', align: 'left', search: true},
                    {field: 'subtitle', minWidth: 150, title: '副标题'},
                    {
                        field: 'app',
                        title: '显示端',
                        minWidth: 180,
                    },
                    {
                        field: 'hide',
                        title: '是否隐藏',
                        minWidth: 100,
                        templet: common.table.switch,
                        tips:"是|否",
                        search: 'select',
                        selectList: {0: '否', 1: '是'},
                    },
                    {field: 'sort', minWidth: 80, title: '排序', edit: 'text', search: false},
                    {
                        minWidth: 200,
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
                    toolbar: ['refresh', 'add', 'delete'],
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
                let treeCategory = treeTable.render(options);
                $('body').on('click', '[data-treetable-refresh]', function () {
                    treeCategory.reload()
                });
                // 监听表格搜索开关显示
                common.table.listenToolbar(options.layFilter, options.id);
                // 监听表格开关切换
                common.table.listenSwitch({filter: 'hide', url: init.modify_url});
                // 监听表格开关切换
                common.table.listenEdit(init, options.layFilter, init.table_render_id, true);
                common.listen();
            })
        },
        add: function () {
            layui.use(['layCascader', 'aliUpload'], function () {
                let $ = layui.$
                    , dropdown = layui.dropdown
                    , form = layui.form
                    , layCascader = layui.layCascader
                    , aliUpload = layui.aliUpload

                let avgs = {
                    filter: {}
                }
                common.request.get({url: common.url(init.index_url, avgs)}, function (res) {
                    let temp = []
                    for (let i in res.data) {
                        let d = res.data[i]
                        temp[i] = {id: d.id, pid: d.pid, value: d.id.toString(), label: d.name}
                    }
                    let tree = common.table.buildTree(temp, 'id', 'pid', 'children')
                    tree.unshift({id: '0', pid: '0', value: '0', label: '顶级菜单'})
                    let val = (layui.form.val('component-form').pid || 0).toString();
                    layCascader({
                        elem: '#category-dropdown',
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
                    elem: '#app',
                    name: 'app',
                    data: [{id: 0, name: 'APP'}, {id: 1, name: '小程序'}, {id: 2, name: 'H5'}],
                    value: $('#app').data('value'),
                    parseData: function (res) {
                        //console.log('res', res)
                        return res.map(v => {
                            return {val: v.id, title: v.name}
                        })
                    },
                })
                let params = {'area': 'gds', 'type': 0}
                aliUpload.render(params);
                common.listen();
            })
        },
        edit: function () {
            layui.use(['layCascader', 'aliUpload'], function () {
                let $ = layui.$
                    , dropdown = layui.dropdown
                    , aliUpload = layui.aliUpload

                let avgs = {
                    filter: {}
                }
                common.request.get({url: common.url(init.index_url, avgs)}, function (res) {
                    let temp = []
                    for (let i in res.data) {
                        let d = res.data[i]
                        temp[i] = {id: d.id, pid: d.pid, value: d.id.toString(), label: d.name}
                    }
                    let tree = common.table.buildTree(temp, 'id', 'pid', 'children')
                    tree.unshift({id: '0', pid: '0', value: '0', label: '顶级菜单'})
                    let val = (layui.form.val('component-form').pid || 0).toString();
                    var layCascader = layui.layCascader;
                    layCascader({
                        elem: '#category-dropdown',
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
                    elem: '#app',
                    name: 'app',
                    data: [{id: 0, name: 'APP'}, {id: 1, name: '小程序'}, {id: 2, name: 'H5'}],
                    value: $('#app').data('value'),
                    parseData: function (res) {
                        //console.log('res', res)
                        return res.map(v => {
                            return {val: v.id, title: v.name}
                        })
                    },
                })
                let params = {'area': 'gds', 'type': 0}
                aliUpload.render(params);
                common.listen();
            })
        },
    }
    return Controller;
})