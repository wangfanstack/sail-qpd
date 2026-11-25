define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'system/params/group',
        add_url: 'system/params/group/add',
        edit_url: 'system/params/group/edit',
        save_url: 'system/params/group/save',
        delete_url: 'system/params/group/delete',
        modify_url: 'system/params/group/modify',
        params_index_url: 'system/params',
    };
    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                page: false,
                cols: [[
                    {type: "checkbox"},
                    {
                        field: 'type', minWidth: 80, title: '类型', templet: function (d) {
                            let t = parseInt(d.type)
                            switch (t){
                                case 0:
                                    t =  '<span class="layui-badge layui-bg-green">系统配置</span>';
                                    break;
                                case 1:
                                    t =  '<span class="layui-badge layui-bg-blue">三方配置</span>';
                                    break;
                                case 2:
                                    t =  '<span class="layui-badge layui-bg-orange">支付配置</span>';
                                    break;
                                default:
                                    t =  '<span class="layui-badge layui-bg-gray">其他配置</span>';
                            }
                            return t
                        }
                    },
                    {field: 'group', minWidth: 80, title: '标识'},
                    {field: 'title', minWidth: 80, title: '名称'},
                    {field: 'remark', minWidth: 80, title: '备注', search: false},
                    {field: 'sort', minWidth: 80, title: '排序', edit: true},
                    {
                        field: 'status',
                        title: '状态',
                        width: 85,
                        search: 'select',
                        selectList: {0: '禁用', 1: '启用'},
                        templet: common.table.switch
                    },
                    {
                        width: 250,
                        title: '操作',
                        templet: common.table.tool,
                        operat: [
                            [{
                                text: '配置列表',
                                url: init.params_index_url,
                                method: 'open',
                                auth: 'add',
                                class: 'layui-btn layui-btn-xs layui-btn-normal',
                                extend: 'data-full="true"',
                            }],
                            'edit',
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
        },
    }
    return Controller;
})