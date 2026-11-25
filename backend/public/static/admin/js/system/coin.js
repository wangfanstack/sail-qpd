define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'system/coin',
        add_url: 'system/coin/add',
        edit_url: 'system/coin/edit',
        save_url: 'system/coin/save',
        delete_url: 'system/coin/delete',
        sync_url: 'system/coin/sync',
        arr_config_url: 'config/arr',
        extend_url: 'system/coin/extend',
        extend_del_url: 'system/coin/extendDel'
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                toolbar: ['refresh', 'add'],
                page:false,
                cols: [[
                    //{type: 'checkbox'},
                    {field: 'id',  width: 40, title: 'ID'},
                    {field: 'name_en', minWidth: 80, title: '名称', search: true},
                    {field: 'name_cn', minWidth: 110, title: '别名', search: true},
                    {field: 'places', title: '小数位', width: 100},
                    {
                        field: 'type',
                        title: '类型',
                        width: 120,
                        search: 'xmSelect',
                        searchUrl: common.url(init.arr_config_url, {name: 'coin_type'}),
                        parasData: (res) => {
                            let temp = []
                            res.data.map((v, i) => {
                                temp.push({name: v.name, value: v.id})
                            })
                            return temp
                        }
                    },
                    {field: 'about', minWidth: 80, title: '备注'},
                    {
                        field: 'status',
                        title: '状态',
                        width: 85,
                        templet: common.table.switch
                    },
                    {
                        field: 'active', title: '账户状态',
                        templet: function (d) {
                            if (d.active === 1) {
                                return '<span class="layui-badge layui-bg-green">已同步</span>';
                            } else {
                                return '<span class="layui-badge layui-bg-red">未同步</span>';
                            }
                        }
                        , width: 90
                    },
                    {
                        width: 180,
                        title: '操作',
                        sort:false,
                        field: 'id',
                        templet: common.table.tool,
                        moreOptions: {
                            data: [{
                                text: '同步',
                                url: init.sync_url,
                                method: 'post',
                                auth: 'sync',
                            },
                                {
                                    text: '扩展配制',
                                    url: init.extend_url,
                                    method: 'open',
                                    auth: 'extend', // 扩展功能
                                }
                            ],
                        },
                        operat: [
                            'edit',
                            'delete',
                            'more'
                        ]
                    }
                ]],
            });
            common.listen();
        },
        add: function () {
            let $ = layui.$

            common.request.get({
                url: common.url(init.arr_config_url, {
                    name: 'coin_type'
                })}, function (res) {
                let list = res.data, node = $('#type_select')
                console.log(list)
                for (let k in list) {
                    let v = list[k], name = v.name, id = v.id
                    let option = document.createElement('option');
                    option.setAttribute('value', id);
                    option.innerText = name;
                    node.append(option)
                }
                // 渲染
                layui.form.render('select', 'component-form-add')
            })
            common.listen();
        },
        sync: function () {
            common.listen();
        },
        edit: function () {
            let $ = layui.$

            common.request.get({url: common.url(init.arr_config_url, {
                    name: 'coin_type'
                })}, function (res) {
                let list = res.data, node = $('#type_select'), type = $('#type').val();
                for (let k in list) {
                    let v = list[k], name = v.name, id = v.id
                    let option = document.createElement('option');
                    option.setAttribute('value', id);
                    option.innerText = name;
                    if (id.toString() === type){
                        option.selected = true // 选中
                    }
                    node.append(option)
                }
                // 渲染
                layui.form.render('select', 'component-form-add')
            })
            common.listen();
        },
        extend: function () {
            var id = common.getUrlParams('id');
            common.table.render({
                url:common.url(init.extend_url, {id:id}),
                toolbar: ['refresh'],
                page:false,
                cols: [[
                    //{type: 'checkbox'},
                    {field: 'coin_name',  width: 90, title: '当前币种'},
                    {field: 'code', minWidth: 80, title: '功能代号'},
                    {field: 'name', minWidth: 110, title: '功能名称'},
                    {
                        field: 'to_coin_id', title: '兑换币种',
                        templet: function (d) {
                            if (d.to_coin_id !== -1) {
                                return '<span class="layui-badge layui-bg-gray">['+d.to_coin_id+']'+d.to_coin_name+'</span>';
                            } else {
                                return '--';
                            }
                        }
                        , minWidth: 90
                    },
                    {
                        field: 'type', title: '充值方式',
                        templet: function (d) {
                            if (d.type !== -1) {
                                return '<span class="layui-badge layui-bg-gray">'+d.type_name+'</span>';
                            } else {
                                return '--';
                            }
                        }
                        , minWidth: 90
                    },
                    {
                        field: 'id', title: '状态',
                        templet: function (d) {
                            if (d.id !== 0) {
                                return '<span class="layui-badge layui-bg-green">已添加</span>';
                            } else {
                                return '<span class="layui-badge layui-bg-red">未添加</span>';
                            }
                        }
                        , width: 100
                    },
                    {
                        width: 100,
                        title: '操作',
                        field: 'code',
                        templet: common.table.tool,
                        operatWhere: {
                            extend: (d) => {
                                // 条件判断
                                if (d.id === 0) {
                                    return true;
                                }
                                return false;
                            },
                            extendDel: (d) => {
                                // 条件判断
                                if (d.id !== 0) {
                                    return true;
                                }
                                return false;
                            }
                        },
                        operat: [
                            [{
                                text: '初始化',
                                title: '确定要初始化吗？',
                                field: 'coin_type',
                                url:common.url(init.extend_url, {id:id}),
                                method: 'post',
                                auth: 'extend',
                                class: 'layui-btn layui-btn-xs layui-btn-normal',
                            }],
                            [{
                                text: '删除',
                                title: '确定要删除此扩展功能吗？',
                                field: 'coin_type',
                                url: init.extend_del_url,
                                method: 'post',
                                auth: 'extendDel',
                                class: 'layui-btn layui-btn-xs layui-btn-danger',
                            }],
                        ]
                    }
                ]],
            });
            common.listen();
        },
    }
    return Controller;
})