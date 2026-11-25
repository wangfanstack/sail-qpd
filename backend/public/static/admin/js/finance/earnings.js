define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'finance/earnings',
        detail_url: 'finance/earnings/detail',
        arr_config_url: 'config/arr',
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                cols: [[
                    // {field: 'id', width: 50, title: 'ID'},
                    {field: 'username', fixed: 'left', width: 95, title: '用户编号', search: true},
                    //{field: 'user.mobile', minWidth: 120, title: '手机号码', search: true},
                    {
                        field: 'class',
                        fixed: 'left',
                        title: '佣金类型',
                        width: 110,
                        search: 'xmSelect',
                        searchUrl: common.url(init.arr_config_url, {name: 'bonus_type'}),
                        parasData: (res) => {
                            let temp = []
                            res.data.map((v, i) => {
                                temp.push({name: v.name, value: v.id})
                            })
                            return temp
                        },
                        templet: function(d){
                            return d.class_name;
                        },
                    },
                    {field: 'amount', minWidth: 110, title: '佣金数额'},
                    /*{field: 'top_fire', minWidth: 110, title: '烧伤数额'},
                    {field: 'coin_id', minWidth: 100, title: '关联账户'},
                    {field: 'rate', minWidth: 110, title: '汇率'},*/
                    {field: 'finish', minWidth: 110, title: '实际数额'},
                    {
                        field: 'active',
                        title: '状态',
                        width: 80,
                        search: 'select',
                        selectList: {0: '未入账', 1: '已入账', 2: '无效', 3: '退回'},
                    },
                    {field: 'from_name', title: '来源用户', width: 110, search: true},
                    {field: 'other', minWidth: 110, title: '计算公式'},
                    {field: 'about', minWidth: 110, title: '备注'},
                    {
                        field: 'create_time',
                        title: '时间',
                        width: 170,
                        search: 'range',
                        sort: true
                    },
                    /*{
                        width: 100,
                        fixed: 'right',
                        title: '操作',
                        templet: common.table.tool,
                        operat: [
                            [{
                                text: '查看明细',
                                url: init.detail_url,
                                method: 'open',
                                auth: 'detail',
                                class: 'layui-btn layui-btn-xs layui-btn-normal',
                                extend: 'data-full="true"',
                            }]
                        ]
                    }*/
                ]],
            });
            common.listen();
        },
        detail: function () {
            let id = common.getUrlParams('id')
            init.detail_url = common.url(init.detail_url, {id})

            common.table.render({
                init: init,
                url: common.url(init.detail_url),
                cols: [[
                    {field: 'id', width: 50, title: 'ID'},
                    {field: 'username', minWidth: 120, title: '用户编号'},
                    //{field:'mobile', minWidth:120, title:'手机号码', search: true},
                    {field: 'amount', minWidth: 110, title: '佣金数额'},
                    {field: 'fire', minWidth: 110, title: '烧伤数额'},
                    {field: 'coin_id', minWidth: 100, title: '入账账户'},
                    {field: 'from_name', title: '来源用户', width: 110},
                    {field: 'other', minWidth: 110, title: '计算公式'},
                    {field: 'about', minWidth: 110, title: '备注'},
                    {field: 'create_time', minWidth: 170, title: '时间', sort: true}
                ]],
            });
            common.listen();
        },
    }
    return Controller;
})