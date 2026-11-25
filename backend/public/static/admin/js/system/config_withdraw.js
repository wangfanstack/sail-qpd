define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'system/config/with',
        edit_url: 'system/config/with/edit',
        save_url: 'system/config/with/save',
        modify_url: 'system/config/with/modify',
        coin_url: 'system/coin/json'
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                cols: [[
                    {
                        field: 'coin_id',
                        fixed: 'left',
                        title: '币种',
                        minWidth: 85,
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
                    {field: 'with_fee', minWidth: 90, title: '手续费率'},
                    {field: 'with_fee_min', minWidth: 105, title: '最低手续费'},
                    {field: 'with_min', minWidth: 100, title: '单笔最小'},
                    {field: 'with_bei', minWidth: 90, title: '提现倍数'},
                    {field: 'with_max', minWidth: 100, title: '单笔最大'},
                    {field: 'with_max_per', minWidth: 130, title: '最大提现百分比'},
                    {field: 'with_auto_max', minWidth: 115, title: '最大自动审核'},
                    {field: 'space', minWidth: 115, title: '提币间隔N小时'},
                    {field: 'start_time', minWidth: 165, title: '允许提现时间区间',
                        templet: function (d) {
                            return '<span class="layui-badge layui-bg-green">'+d.start_time+'</span>~'+
                             '<span class="layui-badge layui-bg-red">'+d.end_time+'</span>';
                        }
                    },
                    {
                        field: 'status',
                        title: '状态',
                        minWidth: 90,
                        tips: '启用|禁用',
                        templet: common.table.switch
                    },
                    {
                        minWidth: 90,
                        fixed: 'right',
                        title: '操作',
                        field: 'id',
                        templet: common.table.tool,
                        operat: [
                            'edit'
                        ]
                    }
                ]],
            });
            common.listen();
        },
        edit: function () {
            layui.use([], function () {
                let $ = layui.$
                form = layui.form
                laydate = layui.laydate;

                let avgs = {
                    filter: {status: 1},
                }
                common.request.get({url: common.url(init.coin_url, avgs)}, function (res) {
                    let list = res.data, node = $('#coin_id_select')
                    let coin_id = node.attr('value') || common.getUrlParams('coin_id')
                    for (let k in list) {
                        let v = list[k], name = v.name_cn, id = v.id
                        let option = document.createElement('option');
                        option.setAttribute('value', id);
                        option.innerText = name;
                        if (id.toString() === coin_id){
                            option.selected = true // 选中
                        }
                        node.append(option)
                    }
                    // 渲染
                    layui.form.render('select', 'component-form')
                })

                // 时间选择器
                laydate.render({
                    elem: '#start_time',
                    type: 'time'
                });
                laydate.render({
                    elem: '#end_time',
                    type: 'time'
                });
                common.listen();
            });
        },
    }
    return Controller;
})