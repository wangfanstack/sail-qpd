define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'account',
        coin_url: 'system/coin/json',
    };

    var Controller = {
        index: function () {
            let cols = [
                {field:'username', title:'用户编号', minWidth:120, sort: false, search: true},
                {
                    field: 'mobile',
                    title: '手机号',
                    minWidth: 180,
                    sort: false,
                    search: true,
                    templet: function (d) {
                        var m = d.mobile ? d.mobile : '<span style="color:#999">未绑定</span>';
                        var e = d.email ? d.email : '<span style="color:#999">未绑定</span>';
                        return '<div style="font-size:12px;line-height:1.4;padding:2px 0;">'
                            + '<div style="white-space:nowrap;">手机：' + m + '</div>'
                            + '<div style="white-space:nowrap;">邮箱：' + e + '</div>'
                            + '</div>';
                    }
                },
                {field:'email', title:'邮箱号', minWidth:0, search:true, hide:true},
            ];
            let avgs = {
                filter: {type: 0, status: 1},
            }
            common.request.get({url: common.url(init.coin_url, avgs)}, function (res) {
                let list = res.data;
                for (let k in list) {
                    if(list[k]['status'] === 1 && list[k]['type'] === 0) {
                        let title = list[k]['name_cn'];
                        cols.push({
                            field: 'amount_' + list[k]['id'],
                            title: title,
                            minWidth: 120,
                            templet: '#account_' + list[k]['id']
                        });
                    }
                }
                cols.push({field:'reg_time', title:'注册时间', width:180, sort: true, search: 'range'});

                common.table.render({
                    init: init,
                    cols: [cols],
                });
            })

            common.listen();
        },
    }
    return Controller;
})