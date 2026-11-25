define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'finance/withdraw',
        edit_url: 'finance/withdraw/edit',
        save_url: 'finance/withdraw/save',
        delete_url: 'finance/withdraw/delete',
        export_url: 'finance/withdraw/exportBatchTransfer',
        sync_url: 'finance/withdraw/sync',
        resend_url: 'finance/withdraw/resend',
        finish_url: 'finance/withdraw/finish',
        pause_url: 'finance/withdraw/pause',
        pause_status_url: 'finance/withdraw/pauseStatus',
        arr_config_url: 'config/arr',
        coin_url: 'system/coin/json',
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                toolbar: [
                    'refresh',
                    [{
                        auth: 'export',
                        text: '导出待批量转账列表',
                        icon: 'layui-icon-export',
                        method: 'none',
                        checkbox: true,
                        class: 'layui-btn-sm layui-btn-warm',
                        extend: 'lay-event="exportBatchTransfer"'
                    }],
                    // 自动打款运维（仅对勾选的自动打款单生效）
                    [{
                        auth: true, // 已登录+CSRF 保护；如需按权限收紧，改为 'huifuSync' 并在模板补 data-auth
                        text: '查单',
                        icon: 'layui-icon-refresh',
                        method: 'none',
                        checkbox: true,
                        class: 'layui-btn-sm layui-btn-primary',
                        extend: 'lay-event="huifuSync"'
                    }, {
                        auth: true,
                        text: '重发',
                        icon: 'layui-icon-play',
                        method: 'none',
                        checkbox: true,
                        class: 'layui-btn-sm layui-btn-normal',
                        extend: 'lay-event="huifuResend"'
                    }, {
                        auth: true,
                        text: '完结',
                        icon: 'layui-icon-ok-circle',
                        method: 'none',
                        checkbox: true,
                        class: 'layui-btn-sm',
                        extend: 'lay-event="huifuFinish"'
                    }, {
                        auth: true,
                        text: '暂停自动打款',
                        method: 'none',
                        class: 'layui-btn-sm layui-btn-danger',
                        // id 供状态同步使用（文案随开关态切换）
                        extend: 'lay-event="huifuPause" id="huifuPauseBtn"'
                    }]
                ],
                cols: [[
                    {type: 'checkbox', fixed: 'left'},
                    // {field: 'id', width: 50, title: 'ID'},
                    {field: 'username', fixed: 'left', minWidth: 95, title: '用户编号', search: true},
                    {
                        field: 'user.mobile',
                        title: '手机 / 邮箱',
                        minWidth: 160,
                        sort: false,
                        search: true,
                        templet: function (d) {
                            var u = d.user || {};
                            var m = u.mobile ? u.mobile : '<span style="color:#999">未绑定</span>';
                            var e = u.email ? u.email : '<span style="color:#999">未绑定</span>';
                            return '<div style="font-size:12px;line-height:1.4;padding:2px 0;">'
                                + '<div style="white-space:nowrap;">手机：' + m + '</div>'
                                + '<div style="white-space:nowrap;">邮箱：' + e + '</div>'
                                + '</div>';
                        }
                    },
                    /*{
                        field: 'type',
                        title: '提现方式',
                        minWidth: 100,
                        templet: function (d) {
                            return d.type_name
                        },
                        search: 'xmSelect',
                        searchUrl: common.url(init.arr_config_url, {name: 'Withdraw_type'}),
                        parasData: (res) => {
                            let temp = []
                            res.data.map((v, i) => {
                                temp.push({name: v.name, value: v.id})
                            })
                            return temp
                        }
                    },*/
                    {field: 'amount', minWidth: 90, title: '提现数额'},
                    /*{
                        field: 'coin_type',
                        title: '提现账户',
                        width: 100,
                        templet: function (d) {
                            return d.coin_name
                        },
                        search: 'xmSelect',
                        searchUrl:common.url(init.coin_url, {filter: {status: 1}}),
                        parasData:(res) => {
                            let temp = []
                            res.data.map((v,i) => {
                                temp.push({name: v.name_cn, value: v.id})
                            })
                            return temp
                        }
                    },*/
                    {field: 'fee', minWidth: 75, title: '手续费'},
                    {field: 'finish', minWidth: 90, title: '实际到账'},
                    {field: 'about', minWidth: 100, title: '备注'},
                    {
                        field: 'bank_name',
                        title: '收款账户信息',
                        width: 280,
                        templet: function (d) {
                            return '开户名称：'+d.bank_name + '<br>收款户名：' + d.bank_user + '<br>收款账号：' + d.bank_card
                        }
                    },
                    {
                        field: 'post_time',
                        title: '时间',
                        minWidth: 170,
                        search: 'range',
                        sort: true
                    },
                    {
                        field: 'channel',
                        title: '通道',
                        width: 80,
                        templet: function (d) {
                            return d.channel === 'huifu'
                                ? '<span style="color:#16b777">自动</span>'
                                : '<span style="color:#999">人工</span>';
                        }
                    },
                    {
                        field: 'active',
                        title: '状态',
                        width: 110,
                        search: 'xmSelect',
                        searchUrl: common.url(init.arr_config_url, {name: 'withdraw_status'}),
                        parasData: (res) => {
                            let temp = []
                            res.data.map((v, i) => {
                                temp.push({name: v.name, value: v.id})
                            })
                            return temp
                        },
                        templet: function (d) {
                            // 自动打款单按通道状态渲染（含待重发/待人工），人工单沿用审核状态
                            if (d.channel === 'huifu') {
                                var text = d.remit_text || '处理中';
                                var cls = 'layui-badge layui-bg-blue';
                                if (d.remit_status === 5) {
                                    cls = 'layui-badge layui-bg-green';
                                } else if (d.remit_status === 3) {
                                    cls = 'layui-badge layui-bg-gray';
                                } else if (d.remit_status === 7 || d.remit_status === 8) {
                                    cls = 'layui-badge layui-bg-orange';
                                }
                                return '<span class="' + cls + '">' + text + '</span>';
                            }
                            return d.active_name;
                        },
                    },
                    {
                        minWidth: 80,
                        title: '操作',
                        templet: common.table.tool,
                        operatWhere: {
                            edit: (d) => {
                                if (d.active !== 0) {
                                    return false;
                                }
                                // 汇付单：仅「从未发起支付」的转人工单可审核（超出自动审核限额的单）。
                                // 已发起支付的单放行会与「审核失败→退余额」叠加造成双退
                                if (d.channel === 'huifu') {
                                    return parseInt(d.remit_status, 10) === 0 && !d.pay_req_seq_id;
                                }
                                return true;
                            }
                        },
                        operat: [
                            [{
                                text: '审核',
                                url: init.edit_url,
                                method: 'open',
                                auth: 'edit',
                                class: 'layui-btn layui-btn-xs layui-btn-normal'
                            }]
                        ]
                    }
                ]],
            });
            // 工具栏自定义事件：导出待批量转账列表
            layui.table.on('toolbar(currentTableRenderId_LayFilter)', function (obj) {
                var tableId = obj.config.id; // 'currentTableRenderId'
                if (obj.event === 'exportBatchTransfer') {
                    // 仅对选中记录生效
                    var checkStatus = layui.table.checkStatus(tableId);
                    var data = checkStatus.data || [];
                    if (data.length === 0) {
                        common.msg.error('请先勾选要导出的提现记录');
                        return;
                    }
                    var ids = data.map(function (item) { return item.id; }).filter(Boolean);
                    if (ids.length === 0) {
                        common.msg.error('请先勾选要导出的提现记录');
                        return;
                    }
                    common.msg.confirm('确认导出选中的 ' + ids.length + ' 条提现记录为银行批量转账文件吗？', function () {
                        var loadingIndex = common.msg.loading('正在生成批量转账文件...');
                        // 以 POST 二进制流下载，避免 GET 长度限制与中文乱码
                        var xhr = new XMLHttpRequest();
                        xhr.open('POST', common.url(init.export_url), true);
                        xhr.responseType = 'blob';
                        xhr.setRequestHeader('Content-Type', 'application/json');
                        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
                        xhr.setRequestHeader('X-CSRF-TOKEN', window.CONFIG.CSRF_TOKEN);
                        xhr.onload = function () {
                            common.msg.close(loadingIndex);
                            if (xhr.status === 200) {
                                var dispo = xhr.getResponseHeader('Content-Disposition') || '';
                                var m = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/.exec(dispo);
                                var fname = m && m[1] ? decodeURIComponent(m[1]) : ('批量转账_' + Date.now() + '.xlsx');
                                var blob = xhr.response;
                                if (blob && blob.size > 0) {
                                    var url = window.URL.createObjectURL(blob);
                                    var a = document.createElement('a');
                                    a.href = url;
                                    a.download = fname;
                                    document.body.appendChild(a);
                                    a.click();
                                    document.body.removeChild(a);
                                    window.URL.revokeObjectURL(url);
                                    common.msg.success('已生成批量转账文件，共 ' + ids.length + ' 条');
                                } else {
                                    common.msg.error('导出内容为空，请确认所选记录状态');
                                }
                            } else {
                                // 业务错误（JSON envelope）时尝试解析提示
                                try {
                                    var reader = new FileReader();
                                    reader.onload = function () {
                                        try {
                                            var json = JSON.parse(reader.result);
                                            common.msg.error(json.msg || '导出失败，请稍后再试');
                                        } catch (e) {
                                            common.msg.error('导出失败，请稍后再试');
                                        }
                                    };
                                    reader.readAsText(xhr.response);
                                } catch (e) {
                                    common.msg.error('导出失败，请稍后再试');
                                }
                            }
                        };
                        xhr.onerror = function () {
                            common.msg.close(loadingIndex);
                            common.msg.error('网络异常，导出失败');
                        };
                        xhr.send(JSON.stringify({ids: ids}));
                    });
                    return;
                }
                if (obj.event === 'huifuSync' || obj.event === 'huifuResend' || obj.event === 'huifuFinish') {
                    Controller.huifuOps(obj.event, tableId);
                    return;
                }
                if (obj.event === 'huifuPause') {
                    Controller.huifuPause();
                    return;
                }
            });
            common.listen();
            // 按钮文案与真实开关态对齐：否则会出现「按钮写暂停、弹窗问是否恢复」
            Controller.loadPauseState();
        },

        /** 勾选的自动打款记录 */
        huifuRows: function (tableId) {
            var data = layui.table.checkStatus(tableId).data || [];
            return data.filter(function (d) {
                return d.channel === 'huifu';
            });
        },

        /** 串行调用（单条失败不影响后续，最后汇总） */
        huifuPostEach: function (url, rows, onDone, extra) {
            var i = 0, ok = 0, fail = 0, firstErr = '';
            var next = function () {
                if (i >= rows.length) {
                    onDone(ok, fail, firstErr);
                    return;
                }
                var row = rows[i++];
                var payload = {id: row.id};
                if (extra) {
                    for (var k in extra) {
                        if (Object.prototype.hasOwnProperty.call(extra, k)) {
                            payload[k] = extra[k];
                        }
                    }
                }
                common.request.post({url: url, prefix: true, data: payload}, function () {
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
        },

        huifuOps: function (event, tableId) {
            var rows = Controller.huifuRows(tableId);
            if (!rows.length) {
                common.msg.error('请先勾选「通道=自动」的提现记录');
                return;
            }
            if (event === 'huifuFinish') {
                Controller.huifuFinish(rows, tableId);
                return;
            }
            var isSync = event === 'huifuSync';
            var tip = isSync
                ? '对选中的 ' + rows.length + ' 条自动打款记录发起查单？'
                : '对选中的 ' + rows.length + ' 条记录重新发起打款？仅「待重发/待人工」状态可执行。';
            common.msg.confirm(tip, function () {
                var loading = common.msg.loading(isSync ? '查单中...' : '提交中...');
                Controller.huifuPostEach(isSync ? init.sync_url : init.resend_url, rows, function (ok, fail, msg) {
                    common.msg.close(loading);
                    var text = (isSync ? '查单' : '重发') + '完成：成功 ' + ok + ' 条，失败 ' + fail + ' 条';
                    if (fail && msg) {
                        text += '（' + msg + '）';
                    }
                    if (fail) {
                        common.msg.error(text);
                    } else {
                        common.msg.success(text);
                    }
                    layui.table.reload(tableId);
                });
            });
        },

        huifuFinish: function (rows, tableId) {
            // 批量完结：一次最多 20 条，串行提交（单条失败不影响后续）
            if (rows.length > 20) {
                common.msg.error('一次最多处理 20 条，请分批操作');
                return;
            }
            var multi = rows.length > 1;
            var preview = rows.slice(0, 5).map(function (d) {
                return d.order_sn;
            }).join('、') + (rows.length > 5 ? ' 等 ' + rows.length + ' 条' : '');
            layui.layer.open({
                type: 1,
                title: multi ? ('人工完结（共 ' + rows.length + ' 条）') : '人工完结',
                area: ['520px', 'auto'],
                content: '<div style="padding:16px 20px;">'
                    + '<div style="margin-bottom:10px;line-height:1.6;">本次处理：<b>' + rows.length + ' 条</b>'
                    + (multi ? '<br><span style="color:#999">单号：' + preview + '</span>' : '')
                    + '<br><span style="color:#999">请先在汇付控台/查单确认资金实际位置，再选择完结结果。</span></div>'
                    + '<div style="margin:10px 0;">'
                    + '<label style="margin-right:18px;"><input type="radio" name="hfResult" value="paid" checked> 已到账（完结）</label>'
                    + '<label><input type="radio" name="hfResult" value="failed"> 未打款（退回用户余额）</label>'
                    + '</div>'
                    + (multi ? '<div style="color:#c00;margin-bottom:8px;">批量处理会逐条执行：选择「已到账」将把全部所选标记为已到账且不退款；选择「未打款」将逐条退回用户余额。请确认后再提交。</div>' : '')
                    + '<textarea id="hfRemark" class="layui-textarea" placeholder="备注（必填，记录到单据与操作日志）"></textarea>'
                    + '<div style="text-align:right;margin-top:14px;">'
                    + '<button type="button" class="layui-btn layui-btn-sm" id="hfSubmit">确认提交</button>'
                    + '</div></div>',
                success: function (layero) {
                    // 提交主体抽成函数：「已到账」批量时先二次确认，再复用同一段逻辑
                    var doSubmit = function (result, remark) {
                        layero.find('#hfSubmit').prop('disabled', true).addClass('layui-btn-disabled');
                        var loading = common.msg.loading('提交中...');
                        Controller.huifuPostEach(init.finish_url, rows, function (ok, fail, msg) {
                            common.msg.close(loading);
                            layui.layer.closeAll();
                            var text = '完结完成：成功 ' + ok + ' 条，失败 ' + fail + ' 条';
                            if (fail && msg) {
                                text += '（' + msg + '）';
                            }
                            if (fail) {
                                common.msg.error(text);
                            } else {
                                common.msg.success(text);
                            }
                            layui.table.reload(tableId);
                        }, {result: result, remark: remark});
                    };

                    layero.find('#hfSubmit').on('click', function () {
                        var result = layero.find('input[name=hfResult]:checked').val();
                        var remark = (layero.find('#hfRemark').val() || '').trim();
                        if (remark === '') {
                            common.msg.error('请填写备注');
                            return;
                        }
                        // 「已到账」不可逆且不退款：批量时再确认一次
                        if (result === 'paid' && multi) {
                            common.msg.confirm(
                                '将把 ' + rows.length + ' 条记录标记为「已到账」且不退款，'
                                + '请确认已逐笔核对该批资金确实到账，是否继续？',
                                function () {
                                    doSubmit(result, remark);
                                }
                            );
                            return;
                        }
                        doSubmit(result, remark);
                    });
                }
            });
        },

        huifuPause: function () {
            common.request.get({url: init.pause_status_url, prefix: true}, function (res) {
                var paused = !!(res.data && res.data.paused);
                var tip = paused
                    ? '当前【已暂停】自动打款，是否恢复？'
                    : '暂停后，新受理的提现单将不再自动打款（已投递的在途单仍会查单收敛），是否暂停？';
                common.msg.confirm(tip, function () {
                    common.request.post({
                        url: init.pause_url,
                        prefix: true,
                        data: {paused: paused ? 0 : 1}
                    }, function (r) {
                        common.msg.success((r && r.msg) ? r.msg : '操作成功');
                        // 立刻同步按钮，避免用户以为没生效而重复点击
                        Controller.refreshPauseBtn(!paused);
                    }, function (r) {
                        common.msg.error((r && r.msg) ? r.msg : '操作失败');
                    });
                });
            }, function (res) {
                // 透出后端真实原因（常见：无权限访问 / 路由未生效）
                common.msg.error((res && res.msg) ? res.msg : '获取开关状态失败');
            });
        },

        /** 读取开关态并刷新按钮（toolbar 由 layui 异步插入，先等按钮就位） */
        loadPauseState: function () {
            var tries = 0;
            var run = function () {
                // 本模块是 AMD 模块，全局没有 $，统一用 layui 内置 jQuery
                var jq = layui.$ || layui.jquery;
                if (!jq('#huifuPauseBtn').length) {
                    if (++tries < 20) {
                        setTimeout(run, 100);
                    }
                    return;
                }
                common.request.get({url: init.pause_status_url, prefix: true}, function (res) {
                    Controller.refreshPauseBtn(!!(res.data && res.data.paused));
                }, function () {
                    // 静默失败：保持默认文案，不影响其它操作
                });
            };
            setTimeout(run, 100);
        },

        /** 按状态渲染按钮：暂停中 → 「恢复自动打款」（橙色）；运行中 → 「暂停自动打款」（红色） */
        refreshPauseBtn: function (paused) {
            var jq = layui.$ || layui.jquery;
            var $btn = jq('#huifuPauseBtn');
            if (!$btn.length) {
                return;
            }
            if (paused) {
                $btn.removeClass('layui-btn-danger').addClass('layui-btn-warm')
                    .attr('data-paused', '1')
                    .text('恢复自动打款');
            } else {
                $btn.removeClass('layui-btn-warm').addClass('layui-btn-danger')
                    .attr('data-paused', '0')
                    .text('暂停自动打款');
            }
        },
        add: function () {
            common.listen();
        },
        edit: function () {
            common.listen();
        }
    }
    return Controller;
})