define([], function () {
    let common = layui.common;
    let init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'mall/return',
        info_url: 'mall/return/info',
        pass_url: 'mall/return/pass',
        reject_url: 'mall/return/reject',
        confirm_url: 'mall/return/confirm',
        refund_url: 'mall/return/refund',
        refund_complete_url: 'mall/return/refundComplete',
        save_return_address_url: 'mall/return/saveReturnAddress',
    };

    let Controller = {
        index: function () {
            let options = {
                init: init,
                url: common.url(init.index_url),
                cols: [[
                    {field: 'id', width: 80, title: 'ID', sort: true},
                    {field: 'order_sn', minWidth: 180, title: '订单编号', search: true, sort: true},
                    {field: 'username', minWidth: 120, title: '用户编号', search: true},
                    {
                        field: 'return_type',
                        title: '退货类型',
                        width: 100,
                        templet: function(d){
                            return d.return_type == 1 ? '仅退款' : '退货退款';
                        }
                    },
                    {field: 'return_amount', minWidth: 100, title: '退款金额', sort: true},
                    {
                        field: 'status',
                        title: '状态',
                        width: 100,
                        templet: function(d){
                            return d.status_name;
                        },
                        search: 'xmSelect',
                        searchUrl: common.url('config/arr', {name: 'return_status'}),
                        parasData: function(res) {
                            let temp = [];
                            if (res && res.data) {
                                res.data.map(function(v, i) {
                                    temp.push({name: v.name, value: v.id});
                                });
                            }
                            return temp;
                        }
                    },
                    {field: 'create_time', width: 170, title: '申请时间', search: 'range', sort: true},
                    {field: 'audit_time', width: 170, title: '审核时间', search: 'range', sort: true},
                    {
                        width: 110,
                        title: '操作',
                        fixed: 'right',
                        templet: common.table.tool,
                        /*operatWhere: {
                            pass: function(d) {
                                return d.status === 0;
                            },
                            reject: function(d) {
                                return d.status === 0;
                            },
                            confirm: function(d) {
                                return d.status === 2;
                            },
                            refund: function(d) {
                                return d.status === 2 || d.status === 3;
                            }
                        },*/
                        operat: [
                            [{
                                text: '查看详情',
                                url: init.info_url,
                                method: 'open',
                                auth: 'info',
                                class: 'layui-btn layui-btn-xs layui-btn-normal',
                                extend: 'data-full="true"'
                            }],
                            /*[{
                                text: '审核通过',
                                url: init.pass_url,
                                method: 'post',
                                auth: 'pass',
                                class: 'layui-btn layui-btn-xs layui-btn-green'
                            }],
                            [{
                                text: '审核拒绝',
                                url: init.reject_url,
                                method: 'post',
                                auth: 'reject',
                                class: 'layui-btn layui-btn-xs layui-btn-danger'
                            }],
                            [{
                                text: '确认收货',
                                url: init.confirm_url,
                                method: 'post',
                                auth: 'confirm',
                                class: 'layui-btn layui-btn-xs layui-btn-blue'
                            }],
                            [{
                                text: '发起退款',
                                url: init.refund_url,
                                method: 'post',
                                auth: 'refund',
                                class: 'layui-btn layui-btn-xs layui-btn-orange'
                            }],
                            [{
                                text: '退款完成',
                                url: init.refund_complete_url,
                                method: 'post',
                                auth: 'refundComplete',
                                class: 'layui-btn layui-btn-xs layui-btn-normal'
                            }]*/
                        ]
                    }
                ]],
                toolbar: ['refresh'],
                search: true
            };
            common.table.render(options);
            common.listen();
        },
        info: function () {
            let form = layui.form;
            let $ = layui.$;

            common.listen();
            form.on('submit(submitAuditPass)', function(data) {
                let returnType = data.field.return_type;
                
                if (returnType == '2') {
                    common.request.post({
                        url: common.url(init.pass_url),
                        data: {id: data.field.id}
                    }, function(res) {
                        if (res.data && res.data.need_select_address) {
                            let addressList = res.data.address_list;
                            if (!addressList || addressList.length === 0) {
                                common.msg.error('暂无退货地址，请先添加退货地址');
                                return;
                            }
                            let html = '<div class="layui-form" style="padding: 20px;">';
                            addressList.forEach(function(addr) {
                                html += '<div class="layui-form-item">';
                                html += '<input type="radio" name="address_id" value="' + addr.id + '" title="' + addr.name + ' ' + addr.phone + ' ' + addr.province + addr.city + addr.district + addr.address + '">';
                                html += '</div>';
                            });
                            html += '</div>';
                            
                            layer.open({
                                type: 1,
                                title: '选择退货地址',
                                content: html,
                                area: ['500px', '400px'],
                                btn: ['确定', '取消'],
                                yes: function(idx, layero) {
                                    let addressId = $('input[name="address_id"]:checked').val();
                                    if (!addressId) {
                                        common.msg.error('请选择退货地址');
                                        return;
                                    }
                                    common.request.post({
                                        url: common.url(init.save_return_address_url),
                                        data: {id: data.field.id, address_id: addressId}
                                    }, function(res) {
                                        common.msg.success(res.msg, function() {
                                            location.href = common.url(init.info_url, {id: data.field.id});
                                        });
                                    }, function(res) {
                                        common.msg.error(res.msg);
                                    });
                                    layer.close(idx);
                                }
                            });
                            layui.form.render('radio');
                        } else {
                            common.msg.success(res.msg, function() {
                                location.href = common.url(init.info_url, {id: data.field.id});
                            });
                        }
                    }, function(res) {
                        common.msg.error(res.msg);
                    });
                } else {
                    layer.confirm('确定要审核通过该申请吗？', {
                        title: '审核通过',
                        btn: ['确定', '取消']
                    }, function(index) {
                        common.request.post({
                            url: common.url(init.pass_url),
                            data: {id: data.field.id}
                        }, function(res) {
                            common.msg.success(res.msg, function() {
                                location.href = common.url(init.info_url, {id: data.field.id});
                            });
                        }, function(res) {
                            common.msg.error(res.msg);
                        });
                        layer.close(index);
                    });
                }
                return false;
            });

            form.on('submit(submitAuditReject)', function(data) {
                layer.prompt({
                    title: '请输入拒绝原因',
                    formType: 2,
                    maxlength: 200
                }, function(value, index, elem) {
                    if (!value) {
                        common.msg.error('请输入拒绝原因');
                        return;
                    }
                    common.request.post({
                        url: common.url(init.reject_url),
                        data: {id: data.field.id, reason: value}
                    }, function(res) {
                        common.msg.success(res.msg, function() {
                            location.href = common.url(init.info_url, {id: data.field.id});
                        });
                    }, function(res) {
                        common.msg.error(res.msg);
                    });
                    layer.close(index);
                });
                return false;
            });

            form.on('submit(submitConfirmReceipt)', function(data) {
                layer.confirm('确定要确认收货吗？确认后将进入退款流程', {
                    title: '确认收货',
                    btn: ['确定', '取消']
                }, function(index) {
                    common.request.post({
                        url: common.url(init.confirm_url),
                        data: {id: data.field.id}
                    }, function(res) {
                        common.msg.success(res.msg, function() {
                            location.href = common.url(init.info_url, {id: data.field.id});
                        });
                    }, function(res) {
                        common.msg.error(res.msg);
                    });
                    layer.close(index);
                });
                return false;
            });

            form.on('submit(submitRefundComplete)', function(data) {
                // 扫码支付人工退款：不会调用任何支付接口，需提示操作员确认已线下打款
                let isManualRefund = data.field.is_manual_refund == 1;
                layer.confirm(isManualRefund ? '请确认已通过线下方式向用户打款，确定要完成退款吗？' : '确定要完成退款吗？', {
                    title: '退款完成',
                    btn: ['确定', '取消']
                }, function(index) {
                    common.request.post({
                        url: common.url(init.refund_complete_url),
                        data: {id: data.field.id}
                    }, function(res) {
                        common.msg.success(res.msg, function() {
                            location.href = common.url(init.info_url, {id: data.field.id});
                        });
                    }, function(res) {
                        common.msg.error(res.msg);
                    });
                    layer.close(index);
                });
                return false;
            });

            form.on('submit(submitRefund)', function(data) {
                layer.confirm('确定要发起退款吗？', {
                    title: '发起退款',
                    btn: ['确定', '取消']
                }, function(index) {
                    common.request.post({
                        url: common.url(init.refund_url),
                        data: {id: data.field.id}
                    }, function(res) {
                        common.msg.success(res.msg, function() {
                            location.href = common.url(init.info_url, {id: data.field.id});
                        });
                    }, function(res) {
                        common.msg.error(res.msg);
                    });
                    layer.close(index);
                });
                return false;
            });

        }
    };
    return Controller;
})
