define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'mall/brand',
        add_url: 'mall/brand/add',
        edit_url: 'mall/brand/edit',
        save_url: 'mall/brand/save',
        delete_url: 'mall/brand/delete',
        modify_url: 'mall/brand/modify'
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                cols: [[
                    {type: 'checkbox'},
                    {field: 'id', width: 50, title: 'ID'},
                    {field: 'image.url', width: 100, title: '品牌LOGO', templet: common.table.image},
                    {field: 'name', minWidth: 200, title: '品牌名称', search: true},
                    {field: 'about', minWidth: 300, title: '品牌介绍'},
                    {
                        field: 'status',
                        title: '状态',
                        width: 80,
                        templet: common.table.switch,
                        search: 'select',
                        selectList: {0: '关闭', 1: '启用'},
                    },
                    {
                        field: 'create_time',
                        title: '时间',
                        width: 170,
                        search: 'range',
                        sort: true
                    },
                    {
                        width: 120,
                        title: '操作',
                        fixed: 'right',
                        templet: common.table.tool,
                        operatWhere: {
                            delete: (d) => {
                                // 条件判断
                                if (d.g_count === 0) {
                                    return true;
                                }
                                return false;
                            }
                        },
                        operat: [
                            'edit',
                            'delete'
                        ]
                    }
                ]],
            });
            common.listen();
            // 监听表格开关切换
            common.table.listenSwitch({filter: 'status', url: init.modify_url});
        },
        add: function () {
            layui.use(['aliUpload'], function () {
                let $ = layui.$
                    , aliUpload = layui.aliUpload

                let params = {'area': 'gds', 'type': 0}
                aliUpload.render(params);
                common.listen();
            })
        },
        edit: function () {
            layui.use(['aliUpload'], function () {
                let $ = layui.$
                    , aliUpload = layui.aliUpload

                let params = {'area': 'gds', 'type': 0}
                aliUpload.render(params);
                common.listen();
            })
        }
    }
    return Controller;
})