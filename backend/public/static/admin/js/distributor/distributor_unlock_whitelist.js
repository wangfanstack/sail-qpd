define([], function () {
    var common = layui.common;
    var $ = layui.$;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'distributor/unlockWhitelist',
        search_url: 'distributor/unlockWhitelist/searchUser',
        add_url: 'distributor/unlockWhitelist/add',
        remove_url: 'distributor/unlockWhitelist/remove',
    };


    // 三个入驻步骤对应的位掩码
    var STEP_BIT = {sign: 1, training: 2, exam: 4};

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                toolbar: ['refresh'],
                cols: [[
                    {field: 'id', width: 80, title: 'ID', sort: true},
                    {field: 'uid', width: 90, title: '用户ID', sort: true},
                    {field: 'username', width: 120, title: '用户名', search: true},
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
                        field: 'skip_steps_text',
                        minWidth: 320,
                        title: '解锁步骤',
                        templet: '#stepsTpl',
                    },
                    {field: 'remark', minWidth: 200, title: '备注'},
                    {
                        field: 'create_time',
                        width: 170,
                        title: '添加时间',
                        sort: true,
                        search: 'range',
                    },
                    {
                        field: 'update_time',
                        width: 170,
                        title: '更新时间',
                        sort: true,
                        search: 'range',
                    },
                    {
                        fixed: 'right',
                        width: 140,
                        title: '操作',
                        align: 'center',
                        templet: '#operatTpl',
                    },
                ]],
            });

            // 添加白名单
            // 采用事件委托：本页为 layuiAdmin SPA 模式，视图 HTML 经 AJAX 注入 DOM，
            // 若 index() 执行时 #addBtn 尚未注入，直接 .on('click') 会绑定落空导致点击无反应；
            // 委托到 document 可保证按钮无论何时注入都能响应（与框架对 [data-open] 的写法一致）
            $(document).off('click', '#addBtn').on('click', '#addBtn', function () {
                openForm({}, '添加解锁分销员白名单');
            });

            // 操作列事件（框架将 lay-filter 改写为 init.table_render_id + '_LayFilter'）
            layui.table.on('tool(' + init.table_render_id + '_LayFilter)', function (obj) {
                var data = obj.data;
                if (obj.event === 'edit') {
                    openForm(data, '编辑解锁分销员白名单');
                } else if (obj.event === 'remove') {
                    layer.confirm('确认将用户「' + (data.nick_name || data.username) + '」移出解锁白名单？', {
                        title: '确认操作',
                        btn: ['确认', '取消'],
                    }, function () {
                        common.request.post({
                            url: common.url(init.remove_url),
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
     * 打开添加/编辑弹窗
     * @param object data 编辑时传入行数据，新增时为空
     * @param string title 弹窗标题
     */
    function openForm(data, title) {
        var isEdit = !!(data && data.uid);
        data = data || {};
        var userNameText = (data.nick_name || data.username || '');

        var html = '<div style="padding:15px;">' +
            '<form class="layui-form" lay-filter="unlockForm" id="unlockForm">' +
            '<div class="layui-form-item">' +
            '<label class="layui-form-label">用户</label>' +
            '<div class="layui-input-block">' +
            '<input type="text" id="wlKeyword" value="' + (isEdit ? userNameText : '') + '" placeholder="输入用户ID/用户名/昵称/手机号" autocomplete="off" class="layui-input" ' + (isEdit ? 'disabled' : '') + '>' +
            (isEdit ? '' : '<button type="button" class="layui-btn layui-btn-primary" id="wlSearch" style="margin-top:6px;">查询用户</button>') +
            '<span id="wlUserTip" style="color:#5FB878;margin-left:8px;">' + (isEdit ? ('已选择：' + userNameText) : '') + '</span>' +
            '<input type="hidden" id="wlUid" value="' + (isEdit ? data.uid : 0) + '">' +
            '</div></div>' +
            '<div class="layui-form-item">' +
            '<label class="layui-form-label">解锁步骤</label>' +
            '<div class="layui-input-block">' +
            '<input type="checkbox" name="step" value="1" title="签署分销承诺书（第1步）" ' + ((data.skip_steps & 1) ? 'checked' : '') + '>' +
            '<input type="checkbox" name="step" value="2" title="完成分销培训学习（第2步）" ' + ((data.skip_steps & 2) ? 'checked' : '') + '>' +
            '<input type="checkbox" name="step" value="4" title="通过分销资格考试（第3步）" ' + ((data.skip_steps & 4) ? 'checked' : '') + '>' +
            '<div style="color:#999;margin-top:4px;">勾选用户可跳过的入驻步骤，支持任意组合。</div>' +
            '</div></div>' +
            '<div class="layui-form-item">' +
            '<label class="layui-form-label">备注</label>' +
            '<div class="layui-input-block">' +
            '<textarea name="remark" id="wlRemark" placeholder="备注说明（选填）" class="layui-textarea">' + (data.remark || '') + '</textarea>' +
            '</div></div>' +
            '<div class="layui-form-item">' +
            '<div class="layui-input-block">' +
            '<button type="button" class="layui-btn" id="wlSubmit">保存</button>' +
            '<button type="button" class="layui-btn layui-btn-primary" id="wlCancel">取消</button>' +
            '</div></div>' +
            '</form></div>';

        var index = layer.open({
            type: 1,
            title: title,
            area: ['560px', '460px'],
            content: html,
            success: function () {
                layui.form.render();

                if (!isEdit) {
                    // 查询用户并回填 uid
                    $('#wlSearch').on('click', function () {
                        var keyword = $.trim($('#wlKeyword').val());
                        if (keyword === '') {
                            layer.msg('请输入用户ID/用户名/昵称/手机号');
                            return;
                        }
                        common.request.get({
                            url: common.url(init.search_url, {keyword: keyword})
                        }, function (res) {
                            if (res.code === 0 && res.data) {
                                $('#wlUid').val(res.data.id);
                                $('#wlUserTip').text('已选择：' + (res.data.nick_name || res.data.username) + '（ID:' + res.data.id + '）');
                            } else {
                                $('#wlUid').val(0);
                                $('#wlUserTip').text('');
                                layer.msg(res.msg || '未找到用户');
                            }
                        });
                    });
                }

                $('#wlCancel').on('click', function () {
                    layer.close(index);
                });

                $('#wlSubmit').on('click', function () {
                    var uid = parseInt($('#wlUid').val(), 10);
                    if (!uid || uid <= 0) {
                        layer.msg('请先查询并选择用户');
                        return;
                    }
                    var skipSteps = 0;
                    $.each($('input[name="step"]:checked'), function () {
                        skipSteps += parseInt($(this).val(), 10);
                    });
                    if (skipSteps <= 0) {
                        layer.msg('请至少选择一项需要跳过的入驻步骤');
                        return;
                    }
                    common.request.post({
                        url: common.url(init.add_url),
                        data: {
                            uid: uid,
                            skip_steps: skipSteps,
                            remark: $.trim($('#wlRemark').val()),
                        }
                    }, function (res) {
                        if (res.code === 0) {
                            layer.msg(res.msg, {icon: 1});
                            layer.close(index);
                            layui.table.reload(init.table_render_id);
                        } else {
                            layer.msg(res.msg || '保存失败');
                        }
                    });
                });
            }
        });
    }

    return Controller;
});
