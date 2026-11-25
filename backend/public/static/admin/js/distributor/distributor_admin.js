define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'distributor',
        detail_url: 'distributor/detail',
        set_distributor_url: 'distributor/setDistributor',
    };

    // 通用时间戳格式化 templet（通过 this.field 获取当前字段名）
    function timeFormatter(d) {
        var field = this.field;
        if (d[field] && d[field] > 0) {
            return layui.util.toDateString(d[field] * 1000);
        }
        return '-';
    }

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
                    {
                        field: 'mobile',
                        title: '手机 / 邮箱',
                        minWidth: 180,
                        sort: false,
                        search: true,
                        templet: function (d) {
                            var m = d.mobile ? d.mobile : '<span style="color:#999">未绑定</span>';
                            var e = d.email ? d.email : '<span style="color:#999">未绑定</span>';
                            return '<div style="font-size:12px;line-height:1.4;padding:2px 0;">'
                                + '<div style="white-space:nowrap;">手机：' + m + '</div>'
                                + '<div style="white-space:nowrap;">邮箱：' + e + '</div>'
                                + '</div>';
                        }
                    },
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
                        field: 'sign_time',
                        width: 170,
                        title: '签署时间',
                        templet: timeFormatter,
                    },
                    {
                        field: 'training_time',
                        width: 170,
                        title: '培训完成时间',
                        templet: timeFormatter,
                    },
                    {
                        field: 'exam_pass_time',
                        width: 170,
                        title: '考试通过时间',
                        templet: timeFormatter,
                    },
                    {
                        field: 'register_time',
                        width: 170,
                        title: '注册时间',
                        templet: timeFormatter,
                    },
                    {
                        field: 'create_time',
                        width: 170,
                        title: '申请创建时间',
                        sort: true,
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

            // 操作列事件监听（框架将 lay-filter 改写为 init.table_render_id + '_LayFilter'）
            layui.table.on('tool(' + init.table_render_id + '_LayFilter)', function (obj) {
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

        var statusStyleMap = {
            0: {bg: '#f5f5f5', color: '#999', border: '#d9d9d9'},
            1: {bg: '#fff7e6', color: '#fa8c16', border: '#ffd591'},
            2: {bg: '#e6f7ff', color: '#1890ff', border: '#91d5ff'},
            3: {bg: '#e6f7ff', color: '#1890ff', border: '#91d5ff'},
            4: {bg: '#f9f0ff', color: '#722ed1', border: '#d3adf7'},
            5: {bg: '#f6ffed', color: '#52c41a', border: '#b7eb8f'},
        };

        var statusStyle = statusStyleMap[data.status] || statusStyleMap[0];
        var isDistributor = data.is_distributor == 1;
        var avatarText = (data.username || 'U').charAt(0).toUpperCase();

        var examHtml = '';
        if (data.exam_record) {
            examHtml =
                '<div style="font-size:14px;font-weight:bold;color:#333;border-left:3px solid #1E9FFF;padding-left:8px;margin:20px 0 12px;">考试记录</div>' +
                '<div style="background:#f8f9fa;border-radius:6px;padding:16px;">' +
                '<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">' +
                '<div><div style="color:#999;font-size:12px;margin-bottom:4px;">总题数</div><div style="color:#333;font-size:14px;font-weight:500;">' + (data.exam_record.total_questions || 0) + '</div></div>' +
                '<div><div style="color:#999;font-size:12px;margin-bottom:4px;">答对数</div><div style="color:#333;font-size:14px;font-weight:500;">' + (data.exam_record.correct_count || 0) + '</div></div>' +
                '<div><div style="color:#999;font-size:12px;margin-bottom:4px;">得分</div><div style="color:#333;font-size:14px;font-weight:500;">' + (data.exam_record.score || 0) + '</div></div>' +
                '<div><div style="color:#999;font-size:12px;margin-bottom:4px;">是否通过</div><div style="font-size:14px;font-weight:500;">' + (data.exam_record.is_pass == 1 ? '<span style="color:#52c41a;">通过</span>' : '<span style="color:#ff4d4f;">未通过</span>') + '</div></div>' +
                '</div>' +
                '</div>';
        }

        var content =
            '<div style="padding:20px;">' +
            // 头部用户信息卡片
            '<div style="display:flex;align-items:center;margin-bottom:20px;padding:16px;background:#f8f9fa;border-radius:8px;">' +
            '<div style="width:48px;height:48px;border-radius:50%;background:linear-gradient(135deg,#1E9FFF,#16b777);color:#fff;display:flex;align-items:center;justify-content:center;font-size:20px;font-weight:bold;margin-right:16px;flex-shrink:0;">' +
            avatarText +
            '</div>' +
            '<div style="flex:1;min-width:0;">' +
            '<div style="font-size:18px;font-weight:bold;color:#333;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">' + (data.nick_name || data.username || '-') + '</div>' +
            '<div style="color:#999;font-size:13px;margin-top:4px;">用户名：' + (data.username || '-') + (data.mobile ? '&nbsp;&nbsp;|&nbsp;&nbsp;手机：' + data.mobile : '') + (data.email ? '&nbsp;&nbsp;|&nbsp;&nbsp;邮箱：' + data.email : '') + '</div>' +
            '<div style="margin-top:8px;">' +
            '<span style="display:inline-block;padding:2px 8px;border-radius:12px;font-size:12px;background:' + statusStyle.bg + ';color:' + statusStyle.color + ';border:1px solid ' + statusStyle.border + ';margin-right:6px;">' + (statusMap[data.status] || '未知') + '</span>' +
            (isDistributor
                ? '<span style="display:inline-block;padding:2px 8px;border-radius:12px;font-size:12px;background:#f6ffed;color:#52c41a;border:1px solid #b7eb8f;">已分销员</span>'
                : '<span style="display:inline-block;padding:2px 8px;border-radius:12px;font-size:12px;background:#f5f5f5;color:#999;border:1px solid #d9d9d9;">非分销员</span>') +
            '</div>' +
            '</div>' +
            '</div>' +

            // 入驻信息
            '<div style="font-size:14px;font-weight:bold;color:#333;border-left:3px solid #1E9FFF;padding-left:8px;margin-bottom:12px;">入驻信息</div>' +
            '<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:8px;">' +
            '<div style="background:#f8f9fa;border-radius:6px;padding:12px;">' +
            '<div style="color:#999;font-size:12px;margin-bottom:4px;">签署时间</div>' +
            '<div style="color:#333;font-size:14px;font-weight:500;">' + formatDetailTime(data.sign_time) + '</div>' +
            '</div>' +
            '<div style="background:#f8f9fa;border-radius:6px;padding:12px;">' +
            '<div style="color:#999;font-size:12px;margin-bottom:4px;">培训完成时间</div>' +
            '<div style="color:#333;font-size:14px;font-weight:500;">' + formatDetailTime(data.training_time) + '</div>' +
            '</div>' +
            '<div style="background:#f8f9fa;border-radius:6px;padding:12px;">' +
            '<div style="color:#999;font-size:12px;margin-bottom:4px;">考试通过时间</div>' +
            '<div style="color:#333;font-size:14px;font-weight:500;">' + formatDetailTime(data.exam_pass_time) + '</div>' +
            '</div>' +
            '<div style="background:#f8f9fa;border-radius:6px;padding:12px;">' +
            '<div style="color:#999;font-size:12px;margin-bottom:4px;">注册时间</div>' +
            '<div style="color:#333;font-size:14px;font-weight:500;">' + formatDetailTime(data.register_time) + '</div>' +
            '</div>' +
            '<div style="background:#f8f9fa;border-radius:6px;padding:12px;grid-column:1 / -1;">' +
            '<div style="color:#999;font-size:12px;margin-bottom:4px;">申请创建时间</div>' +
            '<div style="color:#333;font-size:14px;font-weight:500;">' + formatDetailTime(data.create_time) + '</div>' +
            '</div>' +
            '</div>' +

            examHtml +
            '</div>';

        layer.open({
            type: 1,
            title: '分销员详情 - ' + (data.nick_name || data.username),
            area: ['520px', 'auto'],
            content: content,
        });
    }

    // 详情弹窗时间格式化（兼容 Unix 时间戳与已格式化的日期字符串）
    function formatDetailTime(value) {
        if (!value || value == 0 || value === '0' || value === '0000-00-00 00:00:00') {
            return '-';
        }
        if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}/.test(value)) {
            return value;
        }
        return layui.util.toDateString(value * 1000);
    }

    return Controller;
});
