define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'finance/recharge',
        edit_url: 'finance/recharge/edit',
        save_url: 'finance/recharge/save',
        delete_url: 'finance/recharge/delete',
        coin_url: 'system/coin/json'
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                cols: [[
                    {type: 'checkbox', fixed: 'left'},
                    {field: 'id', fixed: 'left', width: 50, title: 'ID'},
                    {field: 'username', fixed: 'left', minWidth: 100, title: '用户编号', search: true},
                    {field: 'user.mobile', minWidth: 120, title: '手机号码', search: true},
                    {
                        field: 'type',
                        title: '充值方式',
                        width: 110,
                        search: 'select',
                        selectList: {0: '银行卡', 1: '微信线上', 2: '支付宝线上', 3: '微信线下', 4: '支付宝线下'},
                    },
                    {field: 'amount', minWidth: 110, title: '充值数额'},
                    {
                        field: 'coin_type',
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
                    {field: 'rate', minWidth: 110, title: '汇率'},
                    {field: 'finish', minWidth: 110, title: '实际入账'},
                    {
                        field: 'active',
                        title: '状态',
                        width: 80,
                        search: 'select',
                        selectList: {0: '未处理', 1: '已打款', 2: '已到账', 3: '失败'},
                    },
                    {field: 'about', minWidth: 100, title: '备注'},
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
                            [{
                                text: '审核',
                                url: init.edit_url,
                                method: 'open',
                                auth: 'edit',
                                class: 'layui-btn layui-btn-xs layui-btn-normal',
                                extend: 'data-full="true"',
                            }],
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