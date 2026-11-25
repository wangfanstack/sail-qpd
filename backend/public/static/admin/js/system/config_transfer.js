define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'system/config/trans',
        edit_url: 'system/config/trans/edit',
        save_url: 'system/config/trans/save',
        modify_url: 'system/config/trans/modify',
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
                    {field: 'trans_fee', minWidth: 90, title: '手续费率'},
                    {field: 'trans_fee_min', minWidth: 105, title: '最低手续费'},
                    {field: 'trans_min', minWidth: 115, title: '单笔最小'},
                    {field: 'trans_bei', minWidth: 90, title: '转账倍数'},
                    {field: 'trans_max', minWidth: 100, title: '单笔最大'},
                    {field: 'space', minWidth: 115, title: '转账间隔(时)'},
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
            let $ = layui.$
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
            common.listen();
        },
    }
    return Controller;
})