define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'upgrade',
        arr_config_url: 'config/arr',
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                cols: [[
                    {type: 'checkbox'},
                    {field: 'id', width: 80, title: 'ID'},
                    {field:'username', title:'用户编号', width:120, sort: false, search: true},
                    {field:'user.mobile', title:'手机号码', width:120, sort: false, search: true},
                    {
                        field: 'level',
                        title: '变动前级别',
                        minWidth: 90,
                        templet: function(d){
                            return d.level_name;
                        },
                        search: 'xmSelect',
                        searchUrl: common.url(init.arr_config_url, {name: 'user_level'}),
                        parasData: (res) => {
                            let temp = []
                            res.data.map((v, i) => {
                                temp.push({name: v.name, value: v.id})
                            })
                            return temp
                        }
                    },
                    {
                        field: 'hlevel',
                        title: '变动后级别',
                        minWidth: 90,
                        templet: function(d){
                            return d.hlevel_name;
                        },
                        search: 'xmSelect',
                        searchUrl: common.url(init.arr_config_url, {name: 'user_level'}),
                        parasData: (res) => {
                            let temp = []
                            res.data.map((v, i) => {
                                temp.push({name: v.name, value: v.id})
                            })
                            return temp
                        }
                    },
                    {field:'act_type', title:'操作类型', minWidth:80, sort: true, search: 'select',
                        selectList: {0: '自动晋级', 1: '后台更改'}
                    },
                    {field:'about', title:'备注', minWidth:120, sort: false, search: false},
                    {field:'create_time', title:'添加时间', width:180, sort: true, search: 'range'},
                ]],
            });
            common.listen();
        },
    }
    return Controller;
})