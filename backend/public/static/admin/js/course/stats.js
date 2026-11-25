define([], function () {
    var common = layui.common;
    // 局部 jQuery 别名（项目未挂全局 $，统一取 layui.$）
    var $ = layui.$ || layui.jquery;
    var auth = {};
    var currentDays = 7;
    var orderChart = null;
    var learnChart = null;

    var metrics = [
        {key: 'course_total', label: '课程总数'},
        {key: 'open_class_total', label: '开班课数'},
        {key: 'category_total', label: '分类数'},
        {key: 'package_total', label: '课程包数'},
        {key: 'comment_total', label: '评论总数'},
        {key: 'comment_pending', label: '待审核评论', highlight: true},
        {key: 'learn_total', label: '学习人数'},
        {key: 'video_progress_total', label: '视频进度总数'},
        {key: 'favorite_total', label: '收藏数'},
        {key: 'browse_total', label: '浏览数'},
        {key: 'order_total', label: '订单总数'},
        {key: 'order_paid', label: '已支付订单数'},
        {key: 'points_total', label: '累计发放积分'}
    ];

    function layoutHtml() {
        return '<div class="layui-row layui-col-space10" id="statsCards"></div>' +
            '<div class="layui-row layui-col-space15" style="margin-top:10px;">' +
            '<div class="layui-col-md6">' +
            '<div class="layui-card" style="box-shadow:none;border:1px solid #eee;">' +
            '<div class="layui-card-header">订单量与营收</div>' +
            '<div class="layui-card-body"><div id="statsTrendOrder" style="height:300px;"></div></div>' +
            '</div>' +
            '</div>' +
            '<div class="layui-col-md6">' +
            '<div class="layui-card" style="box-shadow:none;border:1px solid #eee;">' +
            '<div class="layui-card-header">学习人数与完课</div>' +
            '<div class="layui-card-body"><div id="statsTrendLearn" style="height:300px;"></div></div>' +
            '</div>' +
            '</div>' +
            '</div>';
    }

    function cardsHtml(d) {
        var html = '';
        for (var i = 0; i < metrics.length; i++) {
            var m = metrics[i];
            var val = (d[m.key] === undefined || d[m.key] === null) ? 0 : d[m.key];
            var highlight = m.highlight && Number(val) > 0;
            html += '<div class="layui-col-md2 layui-col-sm3">' +
                '<div style="padding:16px;border-radius:4px;text-align:center;box-shadow:0 1px 4px rgba(0,0,0,.1);' +
                (highlight ? 'background:#fff3cd;border:1px solid #ffc107;color:#8a6d3b;' : 'background:#fff;') + '">' +
                '<div style="font-size:14px;color:#999;">' + m.label + '</div>' +
                '<div style="font-size:26px;font-weight:bold;margin-top:6px;' + (highlight ? 'color:#d9534f;' : '') + '">' + val + '</div>' +
                '</div>' +
                '</div>';
        }
        return html;
    }

    function loadStats() {
        common.request.get('course/stats', function (res) {
            $('#statsCards').html(cardsHtml(res.data || {}));
        });
    }

    function renderTrend(data) {
        if (typeof echarts === 'undefined') {
            $('#statsTrendOrder, #statsTrendLearn').html('<div class="layui-text" style="color:#999;padding:40px;text-align:center;">图表组件未加载</div>');
            return;
        }
        if (!orderChart) {
            orderChart = echarts.init(document.getElementById('statsTrendOrder'));
        }
        if (!learnChart) {
            learnChart = echarts.init(document.getElementById('statsTrendLearn'));
        }
        orderChart.setOption({
            tooltip: {trigger: 'axis'},
            legend: {data: ['订单量', '营收(元)']},
            grid: {left: 55, right: 55, top: 45, bottom: 40},
            xAxis: {type: 'category', data: data.dates || []},
            yAxis: [{type: 'value', name: '订单量'}, {type: 'value', name: '营收(元)'}],
            series: [
                {name: '订单量', type: 'bar', data: data.order_counts || [], itemStyle: {color: '#1E9FFF'}},
                {name: '营收(元)', type: 'line', yAxisIndex: 1, smooth: true, data: data.order_amounts || [], itemStyle: {color: '#16B777'}}
            ]
        }, true);

        learnChart.setOption({
            tooltip: {trigger: 'axis'},
            legend: {data: ['学习人数', '完课视频', '完课课程']},
            grid: {left: 55, right: 25, top: 45, bottom: 40},
            xAxis: {type: 'category', data: data.dates || []},
            yAxis: {type: 'value'},
            series: [
                {name: '学习人数', type: 'line', smooth: true, areaStyle: {opacity: 0.15}, data: data.learn_users || [], itemStyle: {color: '#1E9FFF'}},
                {name: '完课视频', type: 'line', smooth: true, data: data.video_finishes || [], itemStyle: {color: '#16B777'}},
                {name: '完课课程', type: 'line', smooth: true, data: data.course_finishes || [], itemStyle: {color: '#FFB800'}}
            ]
        }, true);
    }

    function loadTrend() {
        common.request.get({url: 'course/stats/trend', data: {days: currentDays}}, function (res) {
            renderTrend(res.data || {});
        });
    }

    function bindDays() {
        $('[data-stats-days]').off('click').on('click', function () {
            currentDays = parseInt($(this).attr('data-stats-days'), 10) || 7;
            $('[data-stats-days]').addClass('layui-btn-primary');
            $(this).removeClass('layui-btn-primary');
            loadTrend();
        });
    }

    return {
        /**
         * 页面模式（P3 独立页面）：渲染到容器
         * @param {String} container 容器选择器，默认 #courseStatsPage
         */
        render: function (container) {
            auth = (window.COURSE_AUTH && window.COURSE_AUTH.stats) || {};
            $(container || '#courseStatsPage').html(layoutHtml());
            loadStats();

            if (auth.trend === 0) {
                $('#statsTrendOrder, #statsTrendLearn').html('<div class="layui-text" style="color:#999;padding:40px;text-align:center;">无「数据趋势」权限</div>');
                return;
            }
            bindDays();
            loadTrend();

            // 容器尺寸变化时自适应
            $(window).off('resize.courseStats').on('resize.courseStats', function () {
                orderChart && orderChart.resize();
                learnChart && learnChart.resize();
            });
        }
    };
});
