define([], function () {
    var common = layui.common;
    // jQuery 经由 layui 暴露为 layui.$（非全局 $），在 RequireJS 模块中必须显式取用
    var $ = layui.$;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'system/log',
        export_url: 'system/log/export',
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                toolbar: ['refresh', 'export'],
                cols: [[
                    {field: 'admin_name', width: 100, title: '管理员', search: true},
                    {field: 'ip', width: 130, title: '来源IP地址'},
                    {field: 'url', minWidth: 120, title: '路由地址', search: true},
                    /*{field: 'title', minWidth: 100, title: '日志标题'},*/
                    {field: 'content', minWidth: 260, title: '操作内容'},
                    {field: 'useragent', title: 'useragent'},
                    {
                        field: 'create_time',
                        title: '操作时间',
                        width: 170,
                        search: 'range',
                        sort: true
                    },
                    {
                        title: '操作',
                        width: 80,
                        templet: function (d) {
                            return '<span class="layui-badge layui-bg-blue" style="cursor:pointer" data-log-detail="' + d.id + '">详情</span>';
                        }
                    },
                ]],
            });

            // 详情查看：数据级权限由后端校验，前端仅发起请求并展示
            $(document).on('click', '[data-log-detail]', function () {
                var id = $(this).attr('data-log-detail');
                common.request.get({
                    url: init.index_url + '/detail',
                    data: {id: id}
                }, function (res) {
                    var info = res.data.info || {};
                    // HTML 转义，避免内容破坏布局或被注入
                    var esc = function (s) {
                        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
                            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
                        });
                    };
                    // 标签 + 值的行布局：标签定宽右对齐，值弹性换行
                    var row = function (label, val) {
                        return '<div class="log-detail-row"><div class="log-detail-label">' + label
                            + '</div><div class="log-detail-value">' + esc(val) + '</div></div>';
                    };
                    var html = '<style>'
                        + '.log-detail-body{padding:16px 20px;max-height:60vh;overflow-y:auto}'
                        + '.log-detail-row{display:flex;align-items:flex-start;padding:10px 0;border-bottom:1px solid #f0f0f0}'
                        + '.log-detail-row:last-child{border-bottom:none}'
                        + '.log-detail-label{flex:0 0 90px;color:#888;font-size:13px;text-align:right;padding-right:14px;line-height:1.6}'
                        + '.log-detail-value{flex:1;min-width:0;color:#333;font-size:14px;line-height:1.6;word-break:break-all;white-space:pre-wrap}'
                        + '@media (max-width:480px){.log-detail-label{flex-basis:72px;padding-right:10px;font-size:12px}}'
                        + '</style><div class="log-detail-body">'
                        + row('管理员', info.admin_name) + row('来源IP', info.ip)
                        + row('路由地址', info.url) + row('操作内容', info.content)
                        + row('User-Agent', info.useragent) + row('操作时间', info.create_time)
                        + '</div>';
                    // 标题 / 内容 / 底部操作 三层结构；area 百分比 + 限宽实现自适应，anim+shadeClose 平滑过渡
                    layer.open({
                        type: 1,
                        title: '操作日志详情',
                        area: ['90%', 'auto'],
                        maxWidth: 600,
                        minWidth: 320,
                        anim: 1,
                        shadeClose: true,
                        btn: ['关闭'],
                        yes: function (idx) {
                            layer.close(idx);
                        },
                        content: html
                    });
                }, function (res) {
                    common.msg.error(res.msg || '获取失败');
                });
            });

            common.listen();
        }
    }
    return Controller;
})
