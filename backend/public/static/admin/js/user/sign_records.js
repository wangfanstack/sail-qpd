define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'user/sign/record',
        arr_config_url: 'config/arr',
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                cols: [[
                    // {type: 'checkbox', fixed: 'left'},
                    {field: 'id', width: 50, title: 'ID'},
                    {field: 'username', fixed: 'left', minWidth: 100, title: '用户编号', search: true},
                    {field: 'mobile', fixed: 'left', minWidth: 120, title: '手机号', search: true},
                    {field: 'level_name', minWidth: 120, title: '会员级别'},
                    {
                        field: 'sign_time',
                        title: '签到时间',
                        minWidth: 150,
                        search: 'range',
                        sort: true
                    },
                    {field: 'amount', minWidth: 120, title: '入账金额'},
                ]],
            });
            common.listen();
        },
    }
    return Controller;
})