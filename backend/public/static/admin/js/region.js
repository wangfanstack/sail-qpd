define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'region',
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                cols: [[
                    {type: 'checkbox'},
                    {field: 'id', width: 80, title: 'ID'},
                    {field:'area_code', title:'区域编码', width:120, sort: false, search: true},
                    {field:'area_name', title:'地区名称', width:120, sort: false, search: true},
                    {field:'is_close', title:'注册代理', minWidth:120, sort: true, search: 'select',
                        selectList: {0:'开启',1:'关闭'}
                    },
                    {field:'is_daili', title:'入驻正式代理', minWidth:180, sort: true, search: 'select',
                        selectList: {0:'未入驻',1:'已入驻'}
                    },
                ]],
            });
            common.listen();
        },
    }
    return Controller;
})