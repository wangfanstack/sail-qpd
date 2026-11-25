define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'distributor',
        detail_url: 'distributor/detail',
        set_distributor_url: 'distributor/setDistributor',
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                toolbar: ['refresh'],
                cols: [[
                    {field: 'id', width: 80, title: 'ID', sort: true},
                    {field: 'uid', width: 80, title: '用户ID', sort: true},
                    {field: 'username', width: 120, title: '用户名', search: true},
                    {field: 'nick_name', width: 120, title: '昵称', search: true},
                    {field: 'mobile', width: 130, title: '手机号', search: true},
                    {
                        field: 'status',
                        width: 140,
                        title: '入驻状态',
                        templet: '#statusTpl',
                        search: 'select',
                        selectList: {
                            0: '未开始',
                            1: '已购买礼包待签署',
                            2: '已签署待培训',
                            3: '已培训待考试',
                            4: '考试通过待注册',
                            5: '已注册分销员',
                        },
                    },
                    {
                        field: 'is_distributor',
                        width: 110,
                        title: '是否分销员',
                        templet: '#distributorTpl',
                        search: 'select',
                        selectList: {0: '否', 1: '是'},
                    },
                    {
                        // 0 元分销员标识（方案 §3.15）：status=1 且 is_zero_distributor=1 为 0 元未升级态
                        field: 'is_zero_distributor',
                        width: 110,
                        title: '0元分销员',
                        templet: function (d) {
                            return d.is_zero_distributor == 1
                                ? '<span class="layui-badge layui-bg-cyan">0元分销员</span>'
                                : '<span class="layui-badge layui-bg-gray">非0元</span>';
                        },
                        search: 'select',
                        selectList: {0: '非0元', 1: '0元分销员'},
                    },
                    {
                        field: 'sign_time',
                        width: 170,
                        title: '签署时间',
                        templet: '#timeTpl',
                    },
                    {
                        field: 'training_time',
                        width: 170,
                        title: '培训完成时间',
                        templet: '#timeTpl',
                    },
                    {
                        field: 'exam_pass_time',
                        width: 170,
                        title: '考试通过时间',
                        templet: '#timeTpl',
                    },
                    {
                        field: 'register_time',
                        width: 170,
                        title: '注册时间',
                        templet: '#timeTpl',
                    },
                    {
                        field: 'create_time',
                        width: 170,
                        title: '申请创建时间',
                        sort: true,
                        templet: '#timeTpl',
                        search: 'range',
                    },
                    {
                        fixed: 'right',
                        minWidth: 180,
                        title: '操作',
                        align: 'center',
                        templet: '#operatTpl',
                    },
                ]],
            });

            // 操作列事件监听
            layui.table.on('tool(currentTable)', function (obj) {
                var data = obj.data;
                if (obj.event === 'detail') {
                    // 查看详情
                    common.request.get({
                        url: common.url(init.detail_url, {uid: data.uid})
                    }, function (res) {
                        if (res.code === 0) {
                            showDetailModal(res.data);
                        } else {
                            layer.msg(res.msg || '获取详情失败');
                        }
                    });
                } else if (obj.event === 'setDistributor') {
                    layer.confirm('确认将用户「' + (data.nick_name || data.username) + '」直接设置为分销员？此操作将跳过所有步骤。', {
                        title: '确认操作',
                        btn: ['确认', '取消'],
                    }, function () {
                        common.request.post({
                            url: common.url(init.set_distributor_url),
                            data: {uid: data.uid}
                        }, function (res) {
                            if (res.code === 0) {
                                layer.msg(res.msg, {icon: 1});
                                layui.table.reload(init.table_render_id);
                            } else {
                                layer.msg(res.msg || '操作失败');
                            }
                        });
                    });
                }
            });

            common.listen();
        },
    };

    /**
     * 展示详情弹窗
     */
    function showDetailModal(data) {
        var statusMap = {
            0: '未开始',
            1: '已购买礼包待签署',
            2: '已签署待培训',
            3: '已培训待考试',
            4: '考试通过待注册',
            5: '已注册分销员',
        };

        var examHtml = '';
        if (data.exam_record) {
            examHtml = '<hr><p><strong>考试记录：</strong></p>' +
                '<p>总题数：' + (data.exam_record.total_questions || 0) + '</p>' +
                '<p>答对数：' + (data.exam_record.correct_count || 0) + '</p>' +
                '<p>得分：' + (data.exam_record.score || 0) + '</p>' +
                '<p>是否通过：' + (data.exam_record.is_pass == 1 ? '<span style="color:#5FB878">通过</span>' : '<span style="color:#FF5722">未通过</span>') + '</p>';
        }

        var content =
            '<div style="padding:10px;">' +
            '<p><strong>用户名：</strong>' + (data.username || '-') + '</p>' +
            '<p><strong>昵称：</strong>' + (data.nick_name || '-') + '</p>' +
            '<p><strong>入驻状态：</strong>' + (statusMap[data.status] || '未知') + '</p>' +
            '<p><strong>是否分销员：</strong>' + (data.is_distributor == 1 ? '<span style="color:#5FB878">是</span>' : '否') + '</p>' +
            '<p><strong>0元分销员：</strong>' + (data.is_zero_distributor == 1 ? '是' + (data.status == 1 ? '（' + ((data.zero_signed == 1) ? '已签署' : '待签署') + '，待购礼包）' : '') : '否') + '</p>' +
            '<p><strong>签署时间：</strong>' + (data.sign_time > 0 ? layui.util.toDateString(data.sign_time * 1000) : '-') + '</p>' +
            '<p><strong>培训完成时间：</strong>' + (data.training_time > 0 ? layui.util.toDateString(data.training_time * 1000) : '-') + '</p>' +
            '<p><strong>考试通过时间：</strong>' + (data.exam_pass_time > 0 ? layui.util.toDateString(data.exam_pass_time * 1000) : '-') + '</p>' +
            '<p><strong>注册时间：</strong>' + (data.register_time > 0 ? layui.util.toDateString(data.register_time * 1000) : '-') + '</p>' +
            '<p><strong>申请创建时间：</strong>' + (data.create_time > 0 ? layui.util.toDateString(data.create_time * 1000) : '-') + '</p>' +
            examHtml +
            '</div>';

        layer.open({
            type: 1,
            title: '分销员详情 - ' + (data.nick_name || data.username),
            area: ['500px', '450px'],
            content: content,
        });
    }

    return Controller;
});
