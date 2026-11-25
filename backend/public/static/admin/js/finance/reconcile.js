define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'finance/reconcile',
        close_url: 'finance/reconcile/close',
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                toolbar: [
                    'refresh',
                    [{
                        auth: true,
                        text: '关闭差异',
                        icon: 'layui-icon-close',
                        method: 'none',
                        checkbox: true,
                        class: 'layui-btn-sm layui-btn-normal',
                        extend: 'lay-event="closeDiff"'
                    }]
                ],
                cols: [[
                    {type: 'checkbox', fixed: 'left'},
                    {field: 'id', title: 'ID', width: 70},
                    {field: 'bill_date', title: '对账日', width: 100},
                    {field: 'diff_type_text', title: '差异类型', width: 110},
                    {field: 'order_sn', title: '提现单号', width: 200},
                    {field: 'order_username', title: '用户', width: 130},
                    {field: 'order_finish', title: '到账金额', width: 100},
                    {field: 'amount_diff', title: '差额', width: 90},
                    {field: 'occur_times', title: '次数', width: 70},
                    {field: 'status_text', title: '状态', width: 90},
                    {field: 'remark', title: '说明', minWidth: 260},
                    {field: 'handler', title: '处理人', width: 110},
                    {field: 'close_time_text', title: '关闭时间', width: 160},
                    {field: 'create_time_text', title: '发现时间', width: 160}
                ]]
            });

            layui.table.on('toolbar(currentTableRenderId_LayFilter)', function (obj) {
                if (obj.event !== 'closeDiff') {
                    return;
                }
                var tableId = obj.config.id;
                var data = (layui.table.checkStatus(tableId).data || []).filter(function (d) {
                    return parseInt(d.status, 10) !== 2;
                });
                if (!data.length) {
                    common.msg.error('请先勾选未关闭的差异记录');
                    return;
                }
                layui.layer.prompt({
                    title: '处理说明（必填，会记入台账）',
                    formType: 2,
                    maxlength: 200
                }, function (value, index) {
                    var remark = (value || '').trim();
                    if (!remark) {
                        common.msg.error('请填写处理说明');
                        return;
                    }
                    layui.layer.close(index);
                    Controller.postEach(data, remark, tableId);
                });
            });

            common.listen();
        },

        /** 串行关闭：单条失败不影响后续，最后汇总 */
        postEach: function (rows, remark, tableId) {
            var loading = common.msg.loading('关闭中...');
            var i = 0, ok = 0, fail = 0, firstErr = '';
            var next = function () {
                if (i >= rows.length) {
                    common.msg.close(loading);
                    var text = '已关闭 ' + ok + ' 条';
                    if (fail) {
                        text += '，失败 ' + fail + ' 条' + (firstErr ? '（' + firstErr + '）' : '');
                        common.msg.error(text);
                    } else {
                        common.msg.success(text);
                    }
                    layui.table.reload(tableId);
                    return;
                }
                var row = rows[i++];
                common.request.post({
                    url: init.close_url,
                    prefix: true,
                    data: {id: row.id, remark: remark}
                }, function () {
                    ok++;
                    next();
                }, function (res) {
                    fail++;
                    if (!firstErr) {
                        firstErr = (res && res.msg) ? res.msg : '操作失败';
                    }
                    next();
                }, function () {
                    fail++;
                    if (!firstErr) {
                        firstErr = '网络异常';
                    }
                    next();
                });
            };
            next();
        }
    };

    return Controller;
});
