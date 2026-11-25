define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'mall/express',
        add_url: 'mall/express/add',
        edit_url: 'mall/express/edit',
        save_url: 'mall/express/save',
        delete_url: 'mall/express/delete'
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                cols: [[
                    {type: 'checkbox'},
                    {field: 'id', width: 50, title: 'ID'},
                    {field: 'name', minWidth: 150, title: '快递公司名称', search: true, sort: true},
                    {field: 'code', minWidth: 110, title: '物流编码', search: true, sort: true},
                    {field: 'mobile', minWidth: 110, title: '联系电话'},
                    {field: 'address', minWidth: 200, title: '联系地址'},
                    {field: 'about', minWidth: 300, title: '备注'},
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
            common.listen();
        },
        edit: function () {
            common.listen();
        }
    }
    return Controller;
})