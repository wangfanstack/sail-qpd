define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'finance/transform',
        coin_url: 'system/coin/json'
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                cols: [[
                    {field: 'id', width: 50, title: 'ID'},
                    {field: 'username', minWidth: 110, title: '用户编号', search: true},
                    {field: 'user.mobile', minWidth: 120, title: '手机号码', search: true},
                    {
                        field: 'coin_id',
                        title: '兑换币种',
                        width: 110,
                        search: 'xmSelect',
                        searchUrl:common.url(init.coin_url, {filter: {status: 1}}),
                        parasData:(res) => {
                            let temp = []
                            res.data.map((v,i) => {
                                temp.push({value: v.id, name: v.name_cn})
                            })
                            return temp
                        }
                    },
                    {field: 'amount', minWidth: 110, title: '兑换数额'},
                    {field: 'fee', minWidth: 110, title: '手续费'},
                    {
                        field: 'to_coin_id',
                        title: '入账账户',
                        width: 110,
                        search: 'xmSelect',
                        searchUrl:common.url(init.coin_url, {filter: {status: 1}}),
                        parasData:(res) => {
                            let temp = []
                            res.data.map((v,i) => {
                                temp.push({value: v.id, name: v.name_cn})
                            })
                            return temp
                        }
                    },
                    {field: 'rate', minWidth: 110, title: '入账汇率'},
                    {field: 'finish', minWidth: 110, title: '入账金额'},
                    {field: 'about', minWidth: 110, title: '备注'},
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