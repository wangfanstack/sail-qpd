define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'finance/pay',
        check_url: 'finance/pay/check',
        sync_url: 'finance/pay/syncQuery',
        arr_config_url: 'config/arr',
        paymentName: 'pay/payment/getPaymentName',
        order_url: 'mall/order/payList'
    };

    /**
     * 商城 / 课程两套展示列配置。
     *
     * 支付记录按模块（tab）关联不同业务订单表：商城主表 mall_order、课程主表 course_order，
     * 两者可用字段不同（课程无合单、无物流/退款，金额只有 原价/实付），因此按模块切换
     * 展示项（hide）与表头文案，字段口径见 app/admin/service/finance/PayRecordService::getList()。
     *
     * 注意：切换模块时**不能**给 table.reload 传新的 cols 数组——新列未经过
     * common.table.formatCols()（缺 init/align/selectList 对应的 list templet），
     * 会在 common.table.tool 中报 "option.init is undefined"。
     * 这里改为在渲染后的列对象上切换 hide/title（与 static/admin/js/mall/goods.js 的 tab 列切换一致）。
     */
    var MODULE_CONFIG = {
        shop: {
            hide: ['course_name', 'order_status'],
            title: {order_sn: '商品订单号'}
        },
        course: {
            hide: ['rate'],
            title: {order_sn: '课程订单号', username: '用户（编号/手机）'}
        }
    };

    /** 需按模块还原/切换的列标题（其余列标题固定） */
    var BASE_TITLES = {order_sn: '业务订单号', username: '用户编号'};

    /** 仅用于搜索、不在列表展示的列 */
    var ALWAYS_HIDE_FIELDS = ['mobile'];

    /**
     * 课程专属搜索项（搜索表单在页面加载时一次性生成于 common.table.renderSearch，
     * 表格 reload 不会重建搜索表单，故切换 tab 时用显示/隐藏处理，
     * 与 static/admin/js/mall/order.js 的 #c-status 显示/隐藏同思路）。
     */
    var COURSE_ONLY_SEARCH = ['course_name', 'order_status'];

    /**
     * 切换列所属模块：重算 hide 与表头文案（列对象已由 formatCols 处理，仅改这两个属性）
     * @param {Array} cols 单行列表数组（table.config.cols[0]）
     * @param {string} tab 模块标识（shop / course）
     */
    function applyModule(cols, tab) {
        var moduleConfig = MODULE_CONFIG[tab] || MODULE_CONFIG.shop;
        layui.each(cols, function (i, col) {
            if (!col.field) {
                return;
            }
            col.hide = ALWAYS_HIDE_FIELDS.indexOf(col.field) > -1
                || moduleConfig.hide.indexOf(col.field) > -1;
            if (BASE_TITLES[col.field]) {
                col.title = moduleConfig.title[col.field] || BASE_TITLES[col.field];
            }
        });
        return cols;
    }

    /**
     * 生成列定义（商城 + 课程并集，搜索项覆盖两个模块）
     * @param {string} defaultStatus 默认状态筛选值（仅用于初始化搜索下拉）
     */
    function buildCols(defaultStatus) {
        return [
            {type: 'checkbox'},
            {field: 'id', minWidth: 68, title: 'ID'},
            {field: 'from_id', title: '支付单号', minWidth: 175, search: true},
            {field: 'order_sn', title: '业务订单号', minWidth: 175, search: true},
            {
                field: 'username',
                title: '用户编号',
                minWidth: 150,
                search: true,
                templet: function (d) {
                    var name = d.username ? d.username : '<span style="color:#999">—</span>';
                    // 课程订单表无冗余用户编号，展示 编号 + 手机号（与课程订单后台列表口径一致）
                    if (d.order_type === 'course' && d.mobile) {
                        return '<div style="font-size:12px;line-height:1.4;padding:2px 0;">'
                            + '<div style="white-space:nowrap;">编号：' + name + '</div>'
                            + '<div style="white-space:nowrap;">手机：' + d.mobile + '</div>'
                            + '</div>';
                    }
                    return name;
                }
            },
            {field: 'course_name', title: '课程名称', minWidth: 180, search: true},
            {
                field: 'paymentName',
                fieldAlias: 'payment',
                title: '支付方式',
                minWidth: 120,
                search: 'xmSelect',
                searchUrl: common.url(init.paymentName),
                parasData: (res) => {
                    let temp = []
                    res.data.map((v, i) => {
                        temp.push({name: v.name, value: v.id})
                    })
                    return temp
                }
            },
            {field: 'paycode', title: '识别码', minWidth: 120, search: true},
            {field: 'amount', title: '支付金额', minWidth: 110},
            {field: 'rate', title: '支付汇率', minWidth: 100},
            {field: 'finish', title: '实际金额', minWidth: 110},
            {
                field: 'statusName',
                fieldAlias: 'status',
                title: '状态',
                minWidth: 100,
                search: 'xmSelect',
                searchValue: defaultStatus,
                searchUrl: common.url(init.arr_config_url, {name: 'pay_status'}),
                parasData: (res) => {
                    let temp = []
                    res.data.map((v, i) => {
                        temp.push({name: v.name, value: v.id})
                    })
                    return temp
                }
            },
            {
                // 课程订单状态：与支付记录状态语义不同（凭据审核中时课程订单仍为 0=待支付）
                field: 'order_status',
                title: '课程订单状态',
                minWidth: 110,
                search: 'select',
                selectList: {0: '待支付', 1: '已支付', 2: '已取消', 3: '已关闭'}
            },
            // 手机号：仅用于搜索（商城/课程均可按用户手机号筛选），不在列表展示
            {field: 'mobile', minWidth: 0, title: '手机号', search: true, hide: true},
            {field: 'about', title: '备注', minWidth: 120},
            {
                field: 'create_time',
                title: '时间',
                width: 170,
                search: 'range',
                sort: true
            },
            {
                minWidth: 141,
                title: '操作',
                fixed: 'right',
                templet: common.table.tool,
                operatWhere: {
                    check: (d) => {
                        if(d.status !== 1){
                            return false
                        }
                    },
                    view: (d) => {
                        if(d.status === 1){
                            return false
                        }
                    },
                },
                operat: [
                    [{
                        text: '审核',
                        url: init.check_url,
                        method: 'open',
                        auth: 'check',
                        action: 'check',
                        class: 'layui-btn layui-btn-xs layui-btn-normal',
                    }],
                    [{
                        text: '查看',
                        title: '支付详情',
                        url: init.check_url,
                        method: 'open',
                        auth: 'check',
                        action: 'view',
                        class: 'layui-btn layui-btn-xs',
                    }],
                    [{
                        text: '查看订单',
                        title: '支付订单信息',
                        // 传支付记录ID：由后端按 from_table 分派（商城→mall_order、课程→course_order）
                        field: 'id',
                        url: init.order_url,
                        method: 'open',
                        auth: 'orderList',
                        class: 'layui-btn layui-btn-xs layui-btn-normal',
                    }]
                ]
            }
        ];
    }

    /**
     * 切换模块专属搜索项的显示/隐藏：课程字段（课程名称/课程订单状态）仅课程模块展示
     */
    function toggleSearchFields(tab) {
        var $ = layui.$;
        var isCourse = tab === 'course';

        layui.each(COURSE_ONLY_SEARCH, function (i, alias) {
            // 用 closest 定位搜索项容器，不依赖 layui 搜索表单的 DOM 层级
            var input = $('#c-' + alias);
            var item = input.closest('.layui-form-item');
            if (!item.length) {
                return;
            }
            isCourse ? item.show() : item.hide();
            if (!isCourse) {
                // 隐藏同时清空值：隐藏元素的值仍会被搜索表单收集，跨 tab 提交会导致条件错配
                input.val('');
            }
        });
    }

    /**
     * 当前激活的 tab（页面首个 tab 为默认模块，与服务端 current(array_keys(pay_type_model)) 一致）
     */
    function currentTab() {
        var layId = layui.$('.layui-tab[lay-filter="pay_record"] > .layui-tab-title > li.layui-this').attr('lay-id');
        if (layId) {
            return layId;
        }
        var first = layui.$('.layui-tab[lay-filter="pay_record"] > .layui-tab-title > li').first().attr('lay-id');
        return first || 'shop';
    }

    /**
     * HTML 转义（查单结果回显，避免后端文案/关键字注入）
     */
    function escapeHtml(str) {
        return String(str === undefined || str === null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    /**
     * 当前列表的查询条件（tab 模块 + 状态筛选），查单后刷新列表时保持筛选不丢失
     */
    function currentListQuery() {
        var tab = currentTab();
        var where = {tab: tab};
        var statusVal = layui.$('#c-status').val() || '';
        if (statusVal) {
            where.filter = JSON.stringify({status: statusVal});
            where.op = JSON.stringify({status: '='});
        }
        return {url: common.url(init.index_url, {tab: tab}), where: where};
    }

    /**
     * 刷新支付记录列表（保持当前模块与筛选条件）
     */
    function reloadList(tableId) {
        layui.table.reload(tableId, currentListQuery());
    }

    /**
     * 手动同步查单弹层
     *
     * 场景：三方支付异步通知（notify_url）丢失或超时时，用户已付款但支付记录仍为「待支付」，
     * 订单无法入账。管理员输入支付单号/业务订单号，主动向支付平台查单并按幂等规则补单；
     * 仅「待支付」记录有效，查单结果由后端返回（成功入账/待支付/交易关闭/金额不一致等）。
     */
    function openSyncDialog(tableId) {
        var $ = layui.$;
        // 若列表中已勾选记录，自动带入其支付单号（优先识别码 paycode，兜底支付单号 from_id）
        var checked = layui.table.checkStatus(tableId).data || [];
        var preset = checked.length ? (checked[0].paycode || checked[0].from_id || '') : '';
        var html = '<div class="layui-form" style="padding:20px 25px;">'
            + '<div class="layui-form-item">'
            + '<label class="layui-form-label">支付单号</label>'
            + '<div class="layui-input-block">'
            + '<input type="text" id="pay-sync-keyword" class="layui-input" autocomplete="off"'
            + ' placeholder="支付单号(paycode) / 业务订单号 / 三方交易号">'
            + '</div>'
            + '</div>'
            + '<div class="layui-form-mid layui-word-aux" style="padding-left:110px;line-height:1.7;">'
            + '用于异步通知丢失时主动向支付平台确认支付结果并补单；仅「待支付」记录有效。'
            + '</div>'
            + '<div id="pay-sync-result" style="display:none;padding:6px 0 0 110px;"></div>'
            + '</div>';
        layui.layer.open({
            type: 1,
            title: '手动同步查单',
            area: ['580px', '360px'],
            content: html,
            btn: ['立即查单', '关闭'],
            success: function () {
                if (preset) {
                    $('#pay-sync-keyword').val(preset);
                }
                $('#pay-sync-keyword').off('keydown').on('keydown', function (e) {
                    if (e.keyCode === 13) {
                        e.preventDefault();
                        submitSyncQuery(tableId);
                    }
                });
            },
            yes: function () {
                submitSyncQuery(tableId);
            }
        });
    }

    /**
     * 提交查单请求：结果以面板回显，失败同时弹提示（请求头已由 common.request 附带 CSRF）
     */
    function submitSyncQuery(tableId) {
        var $ = layui.$;
        var keyword = $.trim($('#pay-sync-keyword').val() || '');
        if (!keyword) {
            common.msg.error('请输入支付单号或业务订单号');
            return;
        }
        common.request.post({
            url: common.url(init.sync_url),
            data: {keyword: keyword}
        }, function (res) {
            renderSyncResult(res);
            reloadList(tableId);
        }, function (res) {
            renderSyncResult(res);
            common.msg.error(res.msg || '查单失败');
        });
    }

    /**
     * 回显查单结果（支付单号/业务订单号/通道/状态变化/结果说明）
     */
    function renderSyncResult(res) {
        var $ = layui.$;
        var d = res.data || {};
        var isOk = res.code === 0;
        var statusText = d.status_before || '—';
        if (d.status_after && d.status_after !== d.status_before) {
            statusText += ' → ' + d.status_after;
        }
        var rows = [
            ['支付单号', d.paycode],
            ['业务订单号', d.from_id],
            ['支付通道', d.channel],
            ['记录状态', statusText],
            ['查单结果', res.msg || '']
        ];
        var html = '<div style="border:1px solid ' + (isOk ? '#e6e6e6' : '#ffd7d7') + ';border-radius:4px;'
            + 'padding:10px 12px;background:' + (isOk ? '#fafafa' : '#fff6f6') + ';font-size:13px;line-height:1.9;">';
        layui.each(rows, function (i, item) {
            html += '<div><span style="color:#999;">' + item[0] + '：</span>' + escapeHtml(item[1]) + '</div>';
        });
        html += '</div>';
        $('#pay-sync-result').html(html).show();
    }

    var Controller = {

        index: function () {
            // 默认筛选状态：仅在页面首次加载、且无自定义筛选参数时，自动按"待审核"(pay_status=1)筛选
            let urlParams = new URLSearchParams(window.location.search);
            let hasCustomStatus = urlParams.has('status');
            let defaultStatus = hasCustomStatus ? '' : '1';
            let defaultWhere = hasCustomStatus ? {} : {
                filter: JSON.stringify({status: '1'}),
                op: JSON.stringify({status: '='})
            };
            let tab = currentTab();
            let options = {
                init: init,
                url: common.url(init.index_url),
                // 顶部工具栏：手动同步查单（auth 与视图 data-auth-syncQuery 对应，无权限自动隐藏）
                toolbar: [
                    'refresh',
                    [{
                        auth: 'syncQuery',
                        text: '手动同步查单',
                        icon: 'layui-icon-refresh-3',
                        method: 'none',
                        class: 'layui-btn-sm layui-btn-warm',
                        extend: 'lay-event="syncQuery"'
                    }]
                ],
                where: defaultWhere,
                cols: [applyModule(buildCols(defaultStatus), tab)],
            };
            let payRecord = common.table.render(options);
            // 首次进入即按模块隐藏/展示搜索项（课程字段默认不展示在商城筛选里）
            toggleSearchFields(tab);

            // 工具栏自定义事件：手动同步查单（异步通知丢失时向支付平台确认支付结果并补单）
            layui.table.on('toolbar(' + init.table_render_id + '_LayFilter)', function (obj) {
                if (obj.event === 'syncQuery') {
                    openSyncDialog(obj.config.id);
                }
            });

            var element = layui.element;
            element.on('tab(pay_record)', function (data) {
                let tab = this.getAttribute('lay-id')
                // 切换标签时保留当前状态筛选，避免筛选条件被重置
                let where = {tab: tab};
                // 本工程后台 JS 不暴露全局 jQuery，须用 layui.$（否则报 $ is not defined）
                let statusVal = layui.$('#c-status').val() || '';
                if (statusVal) {
                    where.filter = JSON.stringify({status: statusVal});
                    where.op = JSON.stringify({status: '='});
                }
                // 展示列与搜索项随模块切换（课程：课程名称/课程订单状态；商城：商品订单号/支付汇率等）
                // 只改渲染后列对象的 hide/title，不传新 cols（新列未经 formatCols，会报 option.init 未定义）
                if (payRecord.config && payRecord.config.cols && payRecord.config.cols[0]) {
                    applyModule(payRecord.config.cols[0], tab);
                }
                toggleSearchFields(tab);
                payRecord.reload({
                    // tab 固定到 url：表格「搜索」重载只会覆盖 where 而不带 tab，
                    // 否则搜索/重置后模块会回退到默认（第一个）模块，出现"课程tab显示商城数据"
                    url: common.url(init.index_url, {tab: tab}),
                    where: where,
                })
            });
            common.listen();
        },
        check: function () {
            common.listen();
        },
    }
    return Controller;
})
