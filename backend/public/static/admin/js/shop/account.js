define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'shop/account',
        coin_url: 'system/coin/json',
        arr_config_url: 'config/arr',
    };

    var Controller = {
        accountList: function () {
            let cols = [
                {field:'shop_name', title:'店铺名称', minWidth:120, sort: false, search: true},
                {field:'username', title:'用户编号', minWidth:120, sort: false, search: true},
                {field:'mobile', title:'手机号码', minWidth:120, sort: false, search: true},
                {
                    field: 'user_status',
                    title: '用户状态',
                    width: 100,
                    tips: "正常|禁用",
                    search: 'select',
                    selectList: {0: '禁用', 1: '正常'},
                },
                {
                    field: 'status_name',
                    title: '店铺状态',
                    minWidth: 90,
                    search: 'xmSelect',
                    searchUrl: common.url(init.arr_config_url, {name: 'shop_status'}),
                    parasData: (res) => {
                        let temp = []
                        res.data.map((v, i) => {
                            temp.push({name: v.name, value: v.id})
                        })
                        return temp
                    }
                },
            ];
            let avgs = {
                filter: {type: 1, status: 1},
            }
            common.request.get({url: common.url(init.coin_url, avgs)}, function (res) {
                let list = res.data;
                for (let k in list) {
                    if(list[k]['status'] === 1 && list[k]['type'] === 1) {
                        cols.push({
                            field: 'amount_' + list[k]['id'],
                            title: list[k]['name_cn'],
                            minWidth: 120,
                            templet: '#account_' + list[k]['id']
                        });
                    }
                }
                cols.push({field:'shop_create_time', title:'开通时间', width:180, sort: true, search: 'range'});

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