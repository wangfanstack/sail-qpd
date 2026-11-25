define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'address',
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                cols: [[
                    {type: 'checkbox'},
                    {field: 'id', width: 80, title: 'ID'},
                    {field:'username', title:'用户编号', width:120, sort: false, search: true},
                    {
                        field: 'user.mobile',
                        title: '手机 / 邮箱',
                        minWidth: 180,
                        sort: false,
                        search: true,
                        templet: function (d) {
                            var u = d.user || {};
                            var m = u.mobile ? u.mobile : '<span style="color:#999">未绑定</span>';
                            var e = u.email ? u.email : '<span style="color:#999">未绑定</span>';
                            return '<div style="font-size:12px;line-height:1.4;padding:2px 0;">'
                                + '<div style="white-space:nowrap;">手机：' + m + '</div>'
                                + '<div style="white-space:nowrap;">邮箱：' + e + '</div>'
                                + '</div>';
                        }
                    },
                    {field:'shipping_name', title:'收货人姓名', width:120, sort: false, search: true},
                    {field:'shipping_tel', title:'收货人电话', width:200, sort: false, search: true},
                    {field:'shipping_address', title:'收货人地址', sort: false, search: true},
                    {field:'is_default', title:'默认地址', width:160, sort: true, search: 'select',
                        selectList: {0: '否', 1: '是'}
                    },
                    {field:'create_time', title:'添加时间', width:180, sort: true, search: 'range'},
                ]],
            });
            common.listen();
        },
    }
    return Controller;
})