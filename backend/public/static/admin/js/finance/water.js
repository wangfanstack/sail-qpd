define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'finance/water',
        type_url: 'system/waterType/json'
    };

    var Controller = {
        index: function () {
            let options = {
                init: init,
                url: common.url(init.index_url),
                cols: [[
                    // {field: 'id', width: 50, title: 'ID'},
                    {field: 'username', fixed: 'left', minWidth: 95, title: '用户编号', search: true},
                    //{field: 'user.mobile', minWidth: 120, title: '手机号码', search: true},
                    {
                        field: 'type_code',
                        title: '流水类型',
                        minWidth: 120,
                        search: 'xmSelect',
                        searchUrl:common.url(init.type_url),
                        parasData:(res) => {
                            let temp = []
                            res.data.map((v,i) => {
                                temp.push({name: v.name, value: v.code})
                            })
                            return temp
                        }
                    },
                    {field: 'amount', minWidth: 110, title: '变动数额'},
                    {field: 'balance', minWidth: 110, title: '变动后余额'},
                    {field: 'from_name', title: '来源用户', minWidth: 120, search: true},
                    {field: 'about', minWidth: 110, title: '备注'},
                    {
                        field: 'create_time',
                        title: '时间',
                        minWidth: 170,
                        search: 'range',
                        sort: true
                    }
                ]],
            };
            let water = common.table.render(options);

            var element = layui.element;
            // 切换事件
            element.on('tab(water)', function(obj){
                let coin_id = this.getAttribute('lay-id');
                options.url = common.url(init.index_url, {coin_id: coin_id});
                water.reload(options);

            });
            common.listen();
        }
    }
    return Controller;
})