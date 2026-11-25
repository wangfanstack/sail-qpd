define([], function () {
    var common = layui.common;
    var $ = layui.$;
    var table = layui.table;

    /* ===================== 活动列表 / 新增 / 编辑 ===================== */
    var index_init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'mall/activity',
        add_url: 'mall/activity/add',
        edit_url: 'mall/activity/edit',
        save_url: 'mall/activity/save',
        delete_url: 'mall/activity/delete',
        modify_url: 'mall/activity/modify',
    };

    /* ===================== 发放记录 ===================== */
    var grant_init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'mall/activity/grantLog',
    };

    var Controller = {
        /* ---------- 活动列表 ---------- */
        index: function () {
            common.table.render({
                init: index_init,
                // 不提供批量删除（活动删除为逐条操作，避免误删）
                toolbar: ['refresh', 'add'],
                cols: [[
                    {field: 'id', width: 80, title: 'ID', sort: true},
                    {field: 'name', minWidth: 180, title: '活动名称', search: false},
                    {field: 'type_name', width: 130, title: '活动类型', search: false},
                    {field: 'validity', width: 180, title: '有效期', templet: '#validityTpl', search: false},
                    {
                        field: 'time_valid', width: 100, title: '状态',
                        templet: '#timeValidTpl', search: false
                    },
                    {
                        field: 'status', width: 100, title: '启用',
                        templet: common.table.switch,
                        tips: '启用|禁用',
                        search: 'select',
                        selectList: {0: '禁用', 1: '启用'},
                    },
                    {field: 'goods_count', width: 100, title: '关联商品', search: false},
                    {
                        field: 'create_time', width: 170, title: '创建时间',
                        sort: true, templet: '#createTimeTpl', search: 'range',
                    },
                    {
                        width: 220, fixed: 'right', title: '操作', align: 'center',
                        templet: common.table.tool,
                        operat: [
                            'edit',
                            'delete',
                            {goods: {text: '商品配置', title: '商品与积分配置', url: 'mall/activity/goods', auth: 'adminActivityGoods', method: 'open', field: 'id', class: 'layui-btn layui-btn-normal layui-btn-xs'}},
                            'br',
                            // 发放记录：订单维度（订单结算链路，如买商品送积分）
                            {grant: {text: '发放记录', title: '积分发放记录', url: 'mall/activity/grantLog', auth: 'adminActivityGrantLog', method: 'open', field: 'id', action: 'grant', class: 'layui-btn layui-btn-normal layui-btn-xs'}},
                            // 学习送积分记录：用户维度（type=3 学习课程送积分，全局每位用户只发一次）
                            {learn: {text: '学习送积分记录', title: '学习送积分发放记录', url: 'mall/activity/learnGrantLog', auth: 'adminActivityLearnGrantLog', method: 'open', field: 'id', action: 'learn', class: 'layui-btn layui-btn-normal layui-btn-xs'}},
                            {statistics: {text: '数据统计', title: '活动数据统计', url: 'mall/activity/statistics', auth: 'adminActivityStatistics', method: 'open', field: 'id', class: 'layui-btn layui-btn-normal layui-btn-xs'}},
                        ],
                        // 按活动类型显示入口：type=3（学习课程送积分）走用户维度记录页，其余走订单维度发放记录页
                        operatWhere: {
                            grant: function (data) {
                                return data.type != 3;
                            },
                            learn: function (data) {
                                return data.type == 3;
                            }
                        },
                    }
                ]],
            });
            common.listen();
        },

        /* ---------- 新增活动 ---------- */
        add: function () {
            layui.use(['form', 'laydate'], function () {
                var form = layui.form, laydate = layui.laydate;
                laydate.render({elem: '#start_time', type: 'datetime'});
                laydate.render({elem: '#end_time', type: 'datetime'});
                form.on('switch(status)', function (obj) {
                    $('#status_value').val(obj.elem.checked ? 1 : 0);
                });
                common.listen(prepose);
            });
        },

        /* ---------- 编辑活动 ---------- */
        edit: function () {
            layui.use(['form', 'laydate'], function () {
                var form = layui.form, laydate = layui.laydate;
                laydate.render({elem: '#start_time', type: 'datetime'});
                laydate.render({elem: '#end_time', type: 'datetime'});
                // 毫秒时间戳 -> 显示字符串
                $('#start_time').val(fmt($('#start_time').val()));
                $('#end_time').val(fmt($('#end_time').val()));
                form.on('switch(status)', function (obj) {
                    $('#status_value').val(obj.elem.checked ? 1 : 0);
                });
                common.listen(prepose);
            });
        },

        /* ---------- 商品与积分配置 ---------- */
        goods: function () {
            var ACTIVITY_ID = $('#activity_id').val();
            var goodsData = [];      // 当前配置数据
            var giftGoods = [];      // 可选商品礼包

            layui.use(['table', 'form', 'layer'], function () {
                loadGiftGoods();
                loadGoods();

                // 添加
                $('#btn-add').on('click', function () {
                    openForm(-1);
                });

                // 保存配置
                $('#btn-save').on('click', function () {
                    var loading = layer.load(1);
                    common.api.form(common.url('mall/activity/goodsSave'), {
                        activity_id: ACTIVITY_ID,
                        goods: goodsData
                    }, function (res) {
                        layer.close(loading);
                        common.msg.success(res.msg, function () {
                            loadGoods();
                        });
                    }, function (res) {
                        layer.close(loading);
                        common.msg.error(res.msg);
                    });
                });

                // 表单弹窗确定
                $('#f_submit').on('click', function () {
                    submitForm();
                });
                $('#f_cancel').on('click', function () {
                    layer.close(layer.index);
                });

                // 表格操作事件
                table.on('tool(goodsTable)', function (obj) {
                    if (obj.event === 'edit') {
                        openForm(obj.data.LAY_INDEX !== undefined ? obj.data.LAY_INDEX : findIndex(obj.data.goods_id), obj.data);
                    } else if (obj.event === 'del') {
                        layer.confirm('确定删除该商品配置？', function () {
                            removeGoods(obj.data.goods_id);
                            layer.close(layer.index);
                        });
                    }
                });
            });

            function loadGiftGoods() {
                $.get(common.url('mall/activity/goodsJson'), function (res) {
                    if (res.code === 0) {
                        giftGoods = res.data || [];
                    }
                });
            }

            function loadGoods() {
                $.get(common.url('mall/activity/goods') + '?activity_id=' + ACTIVITY_ID, function (res) {
                    goodsData = (res.code === 0 && res.data) ? res.data : [];
                    renderTable();
                });
            }

            function renderTable() {
                table.render({
                    elem: '#goodsTable',
                    data: goodsData,
                    cols: [[
                        {field: 'goods_id', width: 90, title: '商品ID'},
                        {field: 'goods_name', minWidth: 180, title: '商品名称'},
                        {field: 'coin_id', width: 140, title: '赠送币种', templet: function (d) { return d.coin_id == 2 ? '消费积分' : ('币' + d.coin_id); }},
                        {field: 'point', width: 120, title: '赠送积分', edit: false},
                        {
                            width: 150, title: '操作', align: 'center', templet: function (d) {
                                return '<a class="layui-btn layui-btn-xs layui-btn-normal" lay-event="edit">编辑</a>' +
                                    '<a class="layui-btn layui-btn-xs layui-btn-danger" lay-event="del">删除</a>';
                            }
                        }
                    ]]
                });
            }

            function openForm(index, data) {
                $('#f_index').val(index);
                if (data) {
                    $('#f_goods_id').html('<option value="' + data.goods_id + '">' + data.goods_name + '</option>').prop('disabled', true);
                    $('#f_point').val(data.point);
                } else {
                    var opts = '<option value="">请选择商品礼包</option>';
                    $.each(giftGoods, function (i, g) {
                        opts += '<option value="' + g.id + '">' + g.name + '(ID:' + g.id + ')</option>';
                    });
                    $('#f_goods_id').html(opts).prop('disabled', false);
                    $('#f_point').val('');
                    layui.form.render('select');
                }
                layui.form.render('select');
                layer.open({
                    type: 1,
                    title: data ? '编辑商品积分' : '添加商品积分',
                    area: ['520px', '360px'],
                    content: $('#goodsForm')
                });
            }

            function submitForm() {
                var goodsId = parseInt($('#f_goods_id').val());
                var point = parseFloat($('#f_point').val());
                var index = parseInt($('#f_index').val());
                if (!goodsId) {
                    common.msg.error('请选择商品礼包');
                    return;
                }
                if (!(point > 0)) {
                    common.msg.error('赠送积分需大于0');
                    return;
                }
                var goodsName = $('#f_goods_id option:selected').text();
                var item = {goods_id: goodsId, goods_name: goodsName, coin_id: 2, point: point};

                if (index >= 0 && goodsData[index]) {
                    goodsData[index] = item;
                } else {
                    // 去重：同商品仅保留一条
                    var existIdx = -1;
                    $.each(goodsData, function (i, g) {
                        if (g.goods_id === goodsId) existIdx = i;
                    });
                    if (existIdx >= 0) {
                        goodsData[existIdx] = item;
                    } else {
                        goodsData.push(item);
                    }
                }
                renderTable();
                layer.close(layer.index);
            }

            function removeGoods(goodsId) {
                goodsData = goodsData.filter(function (g) {
                    return g.goods_id !== goodsId;
                });
                renderTable();
            }

            function findIndex(goodsId) {
                for (var i = 0; i < goodsData.length; i++) {
                    if (goodsData[i].goods_id === goodsId) return i;
                }
                return -1;
            }
        },

        /* ---------- 发放记录 ---------- */
        grantLog: function () {
            var ACTIVITY_ID = $('#activity_id').val() || 0;
            var init = {
                table_elem: '#currentTable',
                table_render_id: 'currentTableRenderId',
                index_url: 'mall/activity/grantLog' + (ACTIVITY_ID ? '?activity_id=' + ACTIVITY_ID : ''),
            };
            common.table.render({
                init: init,
                toolbar: ['refresh'],
                cols: [[
                    {field: 'id', width: 80, title: 'ID', sort: true},
                    {field: 'activity_name', minWidth: 160, title: '活动名称', search: false},
                    {field: 'order_sn', minWidth: 175, title: '订单号', search: true, searchTip: '请输入订单号'},
                    {field: 'username', width: 120, title: '获赠用户', search: true, searchTip: '请输入获赠用户编号'},
                    {field: 'goods_name', minWidth: 160, title: '商品', search: false},
                    {field: 'coin_name', width: 120, title: '币种', search: false},
                    {field: 'point', width: 120, title: '发放积分', search: false},
                    {field: 'status', width: 90, title: '状态', templet: '#statusTpl', search: 'select', selectList: {1: '成功', 2: '失败'}},
                    {field: 'err_msg', minWidth: 200, title: '失败原因', templet: '#errTpl', search: false},
                    {field: 'create_time', width: 170, title: '发放时间', sort: true, templet: '#createTimeTpl', search: 'range'},
                    {
                        width: 110, fixed: 'right', title: '操作', align: 'center',
                        templet: common.table.tool, operat: ['more'],
                        moreOptions: {
                            data: [
                                {text: '重新发放', title: '重新发放', url: 'mall/activity/grantRetry', auth: 'adminActivityGrantRetry', method: 'request', field: 'id'},
                            ]
                        },
                        operatWhere: {
                            adminActivityGrantRetry: function (data) {
                                return data.status == 2;
                            }
                        }
                    }
                ]],
            });
            common.listen();
        },

        /* ---------- 学习送积分发放记录（活动类型 type=3） ---------- */
        learnGrantLog: function () {
            var ACTIVITY_ID = $('#activity_id').val() || 0;
            var init = {
                table_elem: '#currentTable',
                table_render_id: 'currentTableRenderId',
                index_url: 'mall/activity/learnGrantLog' + (ACTIVITY_ID ? '?activity_id=' + ACTIVITY_ID : ''),
            };
            common.table.render({
                init: init,
                toolbar: ['refresh'],
                cols: [[
                    {field: 'id', width: 80, title: 'ID', sort: true},
                    {field: 'activity_name', minWidth: 160, title: '活动名称', search: false},
                    {field: 'username', width: 130, title: '获赠用户', search: true, searchTip: '请输入获赠用户编号'},
                    {field: 'goods_name', minWidth: 160, title: '礼包商品', search: false},
                    {field: 'coin_name', width: 110, title: '币种', search: false},
                    {field: 'point', width: 120, title: '发放积分', search: false},
                    {field: 'status', width: 90, title: '状态', templet: '#statusTpl', search: 'select', selectList: {1: '成功', 2: '失败'}},
                    {field: 'err_msg', minWidth: 200, title: '失败原因', templet: '#errTpl', search: false},
                    {field: 'create_time', width: 170, title: '发放时间', sort: true, templet: '#createTimeTpl', search: 'range'},
                    {
                        width: 110, fixed: 'right', title: '操作', align: 'center',
                        templet: common.table.tool, operat: ['more'],
                        moreOptions: {
                            data: [
                                {text: '重新发放', title: '重新发放', url: 'mall/activity/learnGrantRetry', auth: 'adminActivityLearnGrantRetry', method: 'request', field: 'id'},
                            ]
                        },
                        operatWhere: {
                            adminActivityLearnGrantRetry: function (data) {
                                return data.status == 2;
                            }
                        }
                    }
                ]],
            });
            common.listen();
        },

        /* ---------- 数据统计 ---------- */
        statistics: function () {
            $.get(common.url('mall/activity/statistics'), function (res) {
                if (res.code !== 0) {
                    common.msg.error(res.msg || '数据加载失败');
                    return;
                }
                var data = res.data || {};
                var summary = data.summary || {};
                $('#total_activities').text(summary.total_activities || 0);
                $('#active_activities').text(summary.active_activities || 0);
                $('#total_grant').text(formatMoney(summary.total_grant || 0));
                $('#fail_count').text(summary.fail_count || 0);

                renderTrend(data.trend || {dates: [], amounts: []});
                renderByActivity(data.by_activity || []);
            }, 'json');

            function formatMoney(v) {
                if (typeof v === 'number') {
                    return v.toFixed(2).replace(/\.00$/, '');
                }
                return v;
            }

            function renderTrend(trend) {
                if (typeof echarts === 'undefined') {
                    $('#trendChart').html('<div class="layui-text" style="color:#999;padding:40px;text-align:center;">图表组件未加载</div>');
                    return;
                }
                var chart = echarts.init(document.getElementById('trendChart'));
                chart.setOption({
                    tooltip: {trigger: 'axis'},
                    grid: {left: 50, right: 20, top: 30, bottom: 40},
                    xAxis: {type: 'category', data: trend.dates, axisLabel: {rotate: 45}},
                    yAxis: {type: 'value', name: '积分'},
                    series: [{
                        name: '赠送积分',
                        type: 'line',
                        smooth: true,
                        areaStyle: {opacity: 0.15},
                        data: trend.amounts,
                        itemStyle: {color: '#16B777'}
                    }]
                });
                window.addEventListener('resize', function () {
                    chart.resize();
                });
            }

            function renderByActivity(list) {
                table.render({
                    elem: '#byActivity',
                    data: list,
                    page: false,
                    cols: [[
                        {field: 'activity_id', width: 90, title: '活动ID'},
                        {field: 'activity_name', minWidth: 180, title: '活动名称'},
                        {field: 'grant_count', width: 140, title: '发放笔数'},
                        {
                            field: 'total_point', width: 160, title: '累计赠送积分', templet: function (d) {
                                return formatMoney(d.total_point);
                            }
                        },
                    ]]
                });
            }
        },
    };

    /* ===================== 新增 / 编辑 辅助函数 ===================== */
    function fmt(v) {
        if (!v) return '';
        return layui.util.toDateString(parseInt(v), 'yyyy-MM-dd HH:mm:ss');
    }

    /* 时间字符串转毫秒时间戳：'-' 换 '/' 以兼容对非 ISO 格式解析失败的浏览器（如 Safari） */
    function parseTime(v) {
        if (!v) return 0;
        var ts = Date.parse(String(v).replace(/-/g, '/'));
        return isNaN(ts) ? 0 : ts;
    }

    function prepose(data) {
        data.start_time = parseTime(data.start_time);
        data.end_time = parseTime(data.end_time);
        return data;
    }

    return Controller;
});
