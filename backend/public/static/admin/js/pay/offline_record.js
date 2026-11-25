define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'finance/pay/offline/record',
        add_url: 'finance/pay/offline/record/add',
        edit_url: 'finance/pay/offline/record/edit',
        save_url: 'finance/pay/offline/record/save',
        delete_url: 'finance/pay/offline/record/delete',
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                cols: [[
                    {type: 'checkbox'},
                    {field: 'id', width: 50, title: 'ID'},
                    {field: 'username', minWidth: 110, title: '用户编号', search: true},
                    {field: 'user.mobile', minWidth: 120, title: '手机号码', search: true},
                    {field: 'pv', minWidth: 110, title: 'pv'},
                    {field: 'amount', minWidth: 110, title: '收款金额'},
                    {field: 'remarks', minWidth: 110, title: '备注'},
                    {
                        field: 'create_time',
                        title: '时间',
                        width: 170,
                        search: 'range',
                        sort: true
                    },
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