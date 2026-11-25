define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'user/virtual_user',
        add_url: 'user/virtual_user/add',
        edit_url: 'user/virtual_user/edit',
        save_url: 'user/virtual_user/save',
        delete_url: 'user/virtual_user/delete',
        modify_url: 'user/virtual_user/modify'
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                cols: [[
                    {type: 'checkbox'},
                    {field: 'id', width: 70, title: 'ID', sort: true},
                    {
                        field: 'head_img',
                        width: 90,
                        title: '头像',
                        templet: function (d) {
                            if (!d.head_img) {
                                return '<span class="layui-badge layui-bg-gray">暂无</span>';
                            }
                            return '<img src="' + d.head_img + '" style="width:42px;height:42px;border-radius:50%;object-fit:cover;display:inline-block;vertical-align:middle;" onerror="this.onerror=null;this.parentNode.innerHTML=\'<span class=&quot;layui-badge layui-bg-gray&quot;>暂无</span>\';">';
                        }
                    },
                    {field: 'username', minWidth: 130, title: '账号', search: true},
                    {field: 'nick_name', minWidth: 150, title: '昵称', search: true},
                    /*{
                        field: 'status',
                        title: '状态',
                        width: 90,
                        templet: common.table.switch,
                        search: 'select',
                        selectList: {0: '禁用', 1: '启用'},
                    },*/
                    {
                        field: 'create_time',
                        title: '创建时间',
                        minWidth: 160,
                        search: 'range',
                        sort: true
                    },
                    {
                        width: 130,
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
            // 监听状态开关切换
            common.table.listenSwitch({filter: 'status', url: init.modify_url});
        },
        add: function () {
            layui.use([], function () {
                common.listen();
            });
        },
        edit: function () {
            layui.use([], function () {
                common.listen();
            });
        }
    };
    return Controller;
});
