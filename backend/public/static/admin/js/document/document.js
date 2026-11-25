define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'document',
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                toolbar: ['refresh'],
                cols: [[
                    {field: 'id', width: 80, title: 'ID', sort: true},
                    {field: 'uid', width: 80, title: '用户ID', sort: true},
                    {field: 'username', width: 120, title: '用户名', search: true},
                    {field: 'nick_name', width: 120, title: '昵称', search: true},
                    {field: 'mobile', width: 130, title: '手机号'},
                    {
                        field: 'document_type',
                        width: 130,
                        title: '文档类型',
                        templet: '#docTypeTpl',
                        search: 'select',
                        selectList: {1: '分销协议', 2: '分销公示规则', 3: '入驻承诺书', 4: '分销承诺书'},
                    },
                    {
                        field: 'create_time',
                        width: 170,
                        title: '首次已读时间',
                        sort: true,
                        templet: '#createTimeTpl',
                        search: 'range',
                    },
                    {
                        field: 'update_time',
                        width: 170,
                        title: '最近更新时间',
                        templet: '#updateTimeTpl',
                    },
                ]],
            });
            common.listen();
        },
    };
    return Controller;
});
