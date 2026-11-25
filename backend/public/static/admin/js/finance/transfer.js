define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'finance/transfer',
        edit_url: 'finance/transfer/edit',
        save_url: 'finance/transfer/save',
        delete_url: 'finance/transfer/delete',
        coin_url: 'system/coin/json'
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                cols: [[
                    {field: 'id', fixed: 'left', width: 50, title: 'ID'},
                    {field: 'username', fixed: 'left', minWidth: 110, title: '转出用户', search: true},
                    {
                        field: 'user.mobile',
                        title: '转出手机 / 邮箱',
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
                    {field: 'to_username', minWidth: 110, title: '转入用户', search: true},
                    {
                        field: 'touser.mobile',
                        title: '转入手机 / 邮箱',
                        minWidth: 180,
                        sort: false,
                        search: true,
                        templet: function (d) {
                            var u = d.touser || {};
                            var m = u.mobile ? u.mobile : '<span style="color:#999">未绑定</span>';
                            var e = u.email ? u.email : '<span style="color:#999">未绑定</span>';
                            return '<div style="font-size:12px;line-height:1.4;padding:2px 0;">'
                                + '<div style="white-space:nowrap;">手机：' + m + '</div>'
                                + '<div style="white-space:nowrap;">邮箱：' + e + '</div>'
                                + '</div>';
                        }
                    },
                    {
                        field: 'coin_id',
                        title: '转账账户',
                        width: 110,
                        templet: function (d) {
                            return d.coin_name
                        },
                        search: 'xmSelect',
                        searchUrl:common.url(init.coin_url, {filter: {status: 1}}),
                        parasData:(res) => {
                            let temp = []
                            res.data.map((v,i) => {
                                temp.push({name: v.name_cn, value: v.id})
                            })
                            return temp
                        }
                    },
                    {field: 'amount', minWidth: 100, title: '转账数额'},
                    {field: 'fee', minWidth: 100, title: '手续费'},
                    {field: 'finish', minWidth: 100, title: '到账数额'},
                    {field: 'about', minWidth: 100, title: '备注'},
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
        }
    }
    return Controller;
})