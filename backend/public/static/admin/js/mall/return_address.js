define([], function () {
    let common = layui.common;
    let init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'mall/return_address',
        add_url: 'mall/return_address/add',
        edit_url: 'mall/return_address/edit',
        delete_url: 'mall/return_address/delete',
    };

    let Controller = {
        index: function () {
            common.table.render({
                init: init,
                cols: [[
                    {field: 'id', title: 'ID', width: 80, fixed: 'left'},
                    {field: 'name', title: '收货人姓名', width: 120},
                    {field: 'phone', title: '联系电话', width: 150},
                    {field: 'province', title: '省份', width: 100},
                    {field: 'city', title: '城市', width: 100},
                    {field: 'district', title: '区县', width: 100},
                    {field: 'address', title: '详细地址', minWidth: 200},
                    {field: 'is_default', title: '是否默认', width: 100, templet: function(d) {
                        return d.is_default == 1 ? '<span class="layui-badge layui-bg-green">是</span>' : '<span class="layui-badge">否</span>';
                    }},
                    {field: 'create_time', width: 170, title: '申请时间', search: 'range', sort: true},
                    {
                        width: 120,
                        title: '操作',
                        fixed: 'right',
                        templet: common.table.tool,
                        operat: [
                            'add',
                            'edit',
                            'delete'
                        ]
                    }
                ]],
                search: true
            });
            common.listen();
        },
        add: function () {
            common.listen();
        },
        edit: function () {
            common.listen();
        }
    };
    return Controller;
})
