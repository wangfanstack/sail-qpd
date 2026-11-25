define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'user/agent',
        edit_url: 'user/agent/edit',
        save_url: 'user/agent/save',
        cancel_url: 'user/agent/cancel',
        arr_config_url: 'config/arr',
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                cols: [[
                    // {type: 'checkbox', fixed: 'left'},
                    // {field: 'id', width: 50, title: 'ID'},
                    {field: 'username', fixed: 'left', minWidth: 100, title: '用户编号', search: true},
                    {field: 'user.mobile', fixed: 'left', minWidth: 120, title: '手机号', search: true},
                    {field: 'service_name', minWidth: 120, title: '代理名称'},
                    {
                        field: 'level',
                        title: '代理级别',
                        width: 100,
                        search: 'xmSelect',
                        searchUrl: common.url(init.arr_config_url, {name: 'agent_level'}),
                        parasData: (res) => {
                            let temp = []
                            res.data.map((v, i) => {
                                if(v.id > 0) {
                                    temp.push({name: v.name, value: v.id})
                                }
                            })
                            return temp
                        }
                    },
                    {field: 'area_name', minWidth: 170, title: '服务区域', search: true},
                    {field: 'name', minWidth: 80, title: '联系人'},
                    {field: 'mobile', minWidth: 120, title: '联系电话'},
                    {field: 'address', minWidth: 200, title: '联系地址'},
                    {
                        field: 'active',
                        title: '状态',
                        width: 90,
                        search: 'xmSelect',
                        searchUrl: common.url(init.arr_config_url, {name: 'agent_active'}),
                        parasData: (res) => {
                            let temp = []
                            res.data.map((v, i) => {
                                temp.push({name: v.name, value: v.id})
                            })
                            return temp
                        }
                    },
                    {field: 'about', minWidth: 150, title: '备注'},
                    {
                        field: 'create_time',
                        title: '时间',
                        minWidth: 150,
                        search: 'range',
                        sort: true
                    },
                    {
                        field: 'active_time',
                        title: '审核时间',
                        minWidth: 150,
                        search: 'range',
                        sort: true
                    },
                    {
                        minWidth: 115,
                        fixed: 'right',
                        title: '操作',
                        templet: common.table.tool,
                        operatWhere: {
                            cancel: (d) => {
                                // 条件判断
                                if (d.active_id === 1) {
                                    return true;
                                }
                                return false;
                            }
                        },
                        operat: [
                            [{
                                text: '审核/编辑',
                                url: init.edit_url,
                                method: 'open',
                                auth: 'edit',
                                class: 'layui-btn layui-btn-xs layui-btn-normal',
                            }],
                            [{
                                text: '撤销',
                                url: init.cancel_url,
                                method: 'post',
                                auth: 'cancel',
                                class: 'layui-btn layui-btn-xs layui-btn-normal',
                            }]
                        ]
                    }
                ]],
            });
            common.listen();
        },
        edit: function () {
            layui.use(['aliUpload'], function () {
                let $ = layui.$
                    , aliUpload = layui.aliUpload

                let params = {'area': 'adv', 'type': 0}
                aliUpload.render(params);
            })
            common.listen();
        },
        cancel: function () {
            common.listen();
        },
        save: function () {
            common.listen();
        },
        verify: function () {
            common.listen();
        }
    }
    return Controller;
})