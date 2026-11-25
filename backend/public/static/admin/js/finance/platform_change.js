define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'finance/platform/change',
        add_url: 'finance/platform/change/add',
        coin_url: 'system/coin/json',
        arr_config_url: 'config/arr',
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                cols: [[
                    // {field: 'id', width: 50, title: 'ID'},
                    {field: 'username', fixed: 'left', minWidth: 95, title: '用户编号', search: true},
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
                    {
                        field: 'coin_id',
                        title: '账户类型',
                        minWidth: 110,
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
                    {field: 'amount', minWidth: 150, title: '增减数额'},
                    {field: 'balance', minWidth: 150, title: '变动后余额'},
                    {field: 'admin_name', minWidth: 300, title: '操作员'},
                    {
                        field: 'create_time',
                        title: '时间',
                        width: 170,
                        search: 'range',
                        sort: true
                    },
                ]],
                toolbar: ['refresh',
                    [{
                        text: '账户增减',
                        url: init.add_url,
                        method: 'open',
                        auth: 'add',
                        class: 'layui-btn layui-btn-sm layui-btn-normal',
                    }]
                ],
            });
            common.listen();
        },
        add: function () {
            let $ = layui.$

            common.request.get({
                url: common.url(init.arr_config_url, {
                    name: 'coin_change',
                    desc: true
                })
            }, function (res) {
                let list = res.data, node = $('#coin_id_select')
                for (let k in list) {
                    let v = list[k], name = v.name, id = v.id
                    let option = document.createElement('option');
                    option.setAttribute('value', id);
                    option.innerText = name;
                    node.append(option)
                }
                // 渲染
                layui.form.render('select', 'component-form')
            })
            common.listen();
        }
    }
    return Controller;
})