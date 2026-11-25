define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'setting/rate',
        add_url: 'setting/rate/add',
        edit_url: 'setting/rate/edit',
        save_url: 'setting/rate/save',
        delete_url: 'setting/rate/del',
        modify_url: 'setting/rate/modify',
        coin_url: 'system/coin/json'
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                cols: [[
                    {type: "checkbox", fixed: 'left'},
                    // {field: 'id', width: 80, title: 'ID'},
                    {
                        field: 'f_coin_id',
                        fixed: 'left',
                        title: '来源币种',
                        minWidth: 100,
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
                    {
                        field: 't_coin_id',
                        title: '兑换币种',
                        minWidth: 100,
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
                    {field: 'rate', minWidth: 80, title: '汇率', search: false},
                    {field: 'about', minWidth: 80, title: '备注', search: false},
                    {
                        field: 'status',
                        title: '状态',
                        minWidth: 85,
                        search: 'select',
                        selectList: {0: '禁用', 1: '启用'},
                        templet: common.table.switch
                    },
                    // {field: 'create_time', minWidth: 80, title: '创建时间', search: 'range'},
                    {
                        minWidth: 120,
                        title: '操作',
                        fixed: 'right',
                        templet: common.table.tool,
                        operat: [
                            'edit',
                            'delete'
                        ]
                    }
                ]],
            });
            common.listen();
        },
        add: function () {
            let $ = layui.$

            let avgs = {
                filter: {status: 1},
            }
            common.request.get({url: common.url(init.coin_url, avgs)}, function (res) {
                let list = res.data, node1 = layui.$('#f_coin_id_select'), node2 = layui.$('#t_coin_id_select')
                let f_coin_id = node1.attr('value') || common.getUrlParams('f_coin_id')
                for (let k in list) {
                    let v = list[k], name = v.name_cn, id = v.id
                    let option = document.createElement('option');
                    option.setAttribute('value', id);
                    option.innerText = name;
                    if (id.toString() === f_coin_id){
                        option.selected = true // 选中
                    }
                    node1.append(option)
                }
                let t_coin_id = node2.attr('value') || common.getUrlParams('t_coin_id')
                for (let k in list) {
                    let v = list[k], name = v.name_cn, id = v.id
                    let option = document.createElement('option');
                    option.setAttribute('value', id);
                    option.innerText = name;
                    if (id.toString() === t_coin_id){
                        option.selected = true // 选中
                    }
                    node2.append(option)
                }

                // 渲染
                layui.form.render('select', 'component-form')
            })
            common.listen();
        },
        edit: function () {
            let $ = layui.$

            let avgs = {
                filter: {status: 1},
            }
            common.request.get({url: common.url(init.coin_url, avgs)}, function (res) {
                let list = res.data, node1 = layui.$('#f_coin_id_select'), node2 = layui.$('#t_coin_id_select')
                let f_coin_id = node1.attr('value') || common.getUrlParams('f_coin_id')
                for (let k in list) {
                    let v = list[k], name = v.name_cn, id = v.id
                    let option = document.createElement('option');
                    option.setAttribute('value', id);
                    option.innerText = name;
                    if (id.toString() === f_coin_id){
                        option.selected = true // 选中
                    }
                    node1.append(option)
                }
                let t_coin_id = node2.attr('value') || common.getUrlParams('t_coin_id')
                for (let k in list) {
                    let v = list[k], name = v.name_cn, id = v.id
                    let option = document.createElement('option');
                    option.setAttribute('value', id);
                    option.innerText = name;
                    if (id.toString() === t_coin_id){
                        option.selected = true // 选中
                    }
                    node2.append(option)
                }

                // 渲染
                layui.form.render('select', 'component-form')
            })
            common.listen();
        },
    }
    return Controller;
})