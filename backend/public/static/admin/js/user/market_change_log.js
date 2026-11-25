define([], function () {
    var common = layui.common;
    // jQuery 经由 layui 暴露为 layui.$（非全局 $），在 RequireJS 模块中必须显式取用
    var $ = layui.$;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'user/marketChangeLog',
        rollback_url: 'user/marketChangeLog/rollback',
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                toolbar: [
                    'refresh',
                    {
                        text: '批量撤回',
                        icon: 'layui-icon-refresh-3',
                        method: 'post',
                        checkbox: true,
                        field: 'id',
                        url: init.rollback_url,
                        title: '确定撤回勾选的轮换记录？撤回后市场位置与更换次数将恢复轮换前状态',
                        auth: true,
                        class: 'layui-btn layui-btn-danger layui-btn-sm',
                    }
                ],
                cols: [[
                    {type: 'checkbox', fixed: 'left'},
                    {field: 'id', width: 80, title: 'ID', sort: true},
                    {field: 'referral_search', width: 140, title: '领导人', search: true, searchTip: 'ID/用户名', templet: function (d) {
                        return d.referral_username ? d.referral_username : (d.referral_id || '-');
                    }},
                    {field: 'old_search', width: 140, title: '轮换出用户', search: true, searchTip: 'ID/用户名', templet: function (d) {
                        return d.old_username ? d.old_username : (d.old_uid || '-');
                    }},
                    {field: 'old_mark_change', width: 110, title: '轮换次数'},
                    /*{field: 'old_area', width: 100, title: '原市场', templet: function (d) {
                        return d.old_area == 1 ? '市场1' : (d.old_area == 2 ? '市场2' : d.old_area);
                    }},*/
                    {field: 'new_search', width: 140, title: '轮换入用户', search: true, searchTip: 'ID/用户名', templet: function (d) {
                        return d.new_username ? d.new_username : (d.new_uid || '-');
                    }},
                    {field: 'new_mark_change', width: 110, title: '轮换次数'},
                    {field: 'new_area', width: 100, title: '轮换市场', templet: function (d) {
                        return d.new_area == 1 ? '市场1' : (d.new_area == 2 ? '市场2' : d.new_area);
                    }},
                    {field: 'result', width: 90, title: '结果', search: 'select', selectList: {1: '成功', 0: '失败'}, templet: function (d) {
                        return d.result == 1
                            ? '<span class="layui-badge layui-bg-green">成功</span>'
                            : '<span class="layui-badge layui-bg-red">失败</span>';
                    }},
                    {
                        field: 'rollback_status',
                        width: 90,
                        title: '撤回状态',
                        templet: function (d) {
                            return d.rollback_status == 1
                                ? '<span class="layui-badge layui-bg-gray">已撤回</span>'
                                : '<span class="layui-badge layui-bg-blue">未撤回</span>';
                        }
                    },
                    {field: 'err_msg', minWidth: 160, title: '失败原因'},
                    {
                        field: 'change_time',
                        title: '更换时间',
                        width: 170,
                        search: 'range',
                        sort: true,
                        templet: function (d) {
                            return d.change_time ? layui.util.toDateString(d.change_time) : '-';
                        }
                    },
                    {
                        minWidth: 100,
                        fixed: 'right',
                        title: '操作',
                        templet: common.table.tool,
                        operatWhere: {
                            rollback: function (d) {
                                // 仅成功且未撤回的轮换记录可撤回
                                return d.result == 1 && d.rollback_status != 1;
                            }
                        },
                        operat: [
                            [{
                                text: '撤回',
                                url: init.rollback_url,
                                method: 'post',
                                field: 'id',
                                action: 'rollback',
                                auth: true,
                                title: '确定撤回该条轮换记录？撤回后市场位置与更换次数将恢复轮换前状态',
                                class: 'layui-btn layui-btn-danger layui-btn-xs',
                            }]
                        ]
                    }
                ]],
            });
            common.listen();
        }
    }
    return Controller;
})
