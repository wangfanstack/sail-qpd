define([], function () {
    var common = layui.common;
    var init = {
        clean_url: 'clean',
        data_url: 'consoleData'
    };

    // 金额格式化（千分位 + 2 位小数）
    function fmtMoney(v) {
        v = parseFloat(v || 0);
        return v.toLocaleString('zh-CN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function fmtInt(v) {
        return (parseInt(v || 0)).toLocaleString('zh-CN');
    }

    var Controller = {
        index: () => {
            layui.use(function (e) {
                let $ = layui.jquery;
                $('body').on('click', '#clean', (e) => {
                    common.msg.confirm('是否清除缓存？', () => {
                        common.request.get(init.clean_url, (res) => {
                            common.msg.success(res.msg)
                        })
                    })
                })
            })
        },

        // 综合统计仪表板
        console: () => {
            layui.use(['laydate', 'jquery'], function () {
                var $ = layui.jquery;
                var laydate = layui.laydate;

                var rangeVal = '';   // 选中的时间范围字符串
                var timer = null;    // 自动刷新定时器

                function pad(n) { return n < 10 ? '0' + n : n; }

                // 将 "YYYY-MM-DD - YYYY-MM-DD" 转为毫秒时间戳
                function parseRange(str) {
                    if (!str) return { start: 0, end: 0 };
                    var parts = str.split(' - ');
                    if (parts.length !== 2) return { start: 0, end: 0 };
                    var s = new Date(parts[0] + ' 00:00:00').getTime();
                    var e = new Date(parts[1] + ' 23:59:59').getTime();
                    return { start: s, end: e };
                }

                function setText(id, text) { $('#' + id).text(text); }

                function render(d) {
                    var m = d.member || {};
                    var o = d.order || {};
                    var c = d.channel || {};
                    var b = d.bonus || {};
                    var bal = d.balance || {};

                    // 会员
                    setText('m-total', fmtInt(m.total));
                    setText('m-register', fmtInt(m.register));
                    setText('m-agent', fmtInt(m.agent));
                    setText('m-boss', fmtInt(m.boss));
                    setText('m-new', fmtInt(m.new_add));

                    // 订单收款
                    setText('o-gift-cnt', fmtInt(o.gift ? o.gift.count : 0));
                    setText('o-gift-amt', fmtMoney(o.gift ? o.gift.amount : 0));
                    setText('o-normal-cnt', fmtInt(o.normal ? o.normal.count : 0));
                    setText('o-normal-amt', fmtMoney(o.normal ? o.normal.amount : 0));

                    // 收款渠道
                    setText('c-total', fmtMoney(c.total));
                    setText('c-wechat', fmtMoney(c.wechat));
                    setText('c-alipay', fmtMoney(c.alipay));
                    setText('c-scan', fmtMoney(c.scan));
                    setText('c-three', fmtMoney(c.three));

                    // 奖项支出
                    setText('b-total', fmtMoney(b.total));
                    setText('b-promote', fmtMoney(b.promote));
                    setText('b-increment', fmtMoney(b.increment));
                    setText('b-boss', fmtMoney(b.boss));
                    setText('b-help', fmtMoney(b.help));
                    setText('b-ratio', (b.ratio || 0) + '%');

                    // 余额提现
                    setText('bal-total', fmtMoney(bal.total_balance));
                    setText('bal-withdrawn', fmtMoney(bal.withdrawn));
                    setText('bal-fee', fmtMoney(bal.fee_total));
                    setText('bal-available', fmtMoney(bal.available));

                    // 更新时间与范围标签
                    $('#stats-update-time').text(new Date().toLocaleString('zh-CN'));
                    $('#stats-range-label').text(rangeVal || '全部');
                }

                function loadData() {
                    var r = parseRange(rangeVal);
                    var params = {};
                    if (r.start) params.start_time = r.start;
                    if (r.end) params.end_time = r.end;
                    common.request.get({ url: init.data_url, data: params }, function (res) {
                        if (res.code === 0 && res.data) {
                            render(res.data);
                        } else {
                            common.msg.error(res.msg || '数据加载失败');
                        }
                    });
                }

                // 初始化时间范围选择器（默认近 7 天）
                var now = new Date();
                var end = new Date(now.getFullYear(), now.getMonth(), now.getDate(), 23, 59, 59);
                var start = new Date(now.getTime() - 6 * 24 * 3600 * 1000);
                start = new Date(start.getFullYear(), start.getMonth(), start.getDate(), 0, 0, 0);
                var defStart = start.getFullYear() + '-' + pad(start.getMonth() + 1) + '-' + pad(start.getDate());
                var defEnd = end.getFullYear() + '-' + pad(end.getMonth() + 1) + '-' + pad(end.getDate());
                rangeVal = defStart + ' - ' + defEnd;

                laydate.render({
                    elem: '#stats-date-range',
                    range: true,
                    value: rangeVal,
                    max: 0,
                    trigger: 'click',
                    done: function (value) {
                        rangeVal = value;
                        loadData();
                    }
                });

                // 手动刷新
                $('#stats-refresh').on('click', function () { loadData(); });

                // 首次加载
                loadData();

                // 自动刷新（每 60 秒）
                timer = setInterval(function () { loadData(); }, 60000);
                // 离开页面清理定时器
                $(window).on('beforeunload', function () { clearInterval(timer); });
            });
        }
    };
    return Controller;
})
