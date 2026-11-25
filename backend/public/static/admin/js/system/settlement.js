define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'system/settle',
        add_url: 'system/settle/add',
        edit_url: 'system/settle/edit',
        save_url: 'system/settle/save',
        delete_url: 'system/settle/delete'
    };

    // settle_type 对应的「执行间隔」标签与输入框下方的说明文字
    var settleTypeHints = {
        0: {label: '执行间隔', hint: '每 N 秒执行一次'},
        1: {label: '执行间隔', hint: '每隔 N 分钟执行一次，以上一次执行时间为基准'},
        2: {label: '执行间隔', hint: '每隔 N 小时执行一次，以上一次执行时间为基准'},
        3: {label: '执行间隔', hint: '每隔 N 天执行一次（滑动间隔、跨月不重置），以上一次执行时间为基准'},
        4: {label: '定点日期', hint: '每月 N 日执行，N 填写 1-31；再于下方「定点执行时刻」执行'},
        5: {label: '星期几', hint: '每周 N 执行一次；N：0=周日、1=周一…6=周六；再于下方「定点执行时刻」执行'}
    };

    // 根据 settle_type 联动：显隐定点时刻输入、更新间隔输入标签与其下方说明
    var applySettleTypeUi = function (val) {
        var $ = layui.$;
        // 定点执行时刻输入：仅月(4)/周(5)类型显示
        $('#settle_at_item').toggleClass('layui-hide', !(val == 4 || val == 5));
        // 间隔输入的标签与下方说明随类型变化（提示放输入框下方，避免长文案在框内截断）
        var hint = settleTypeHints[val];
        if (hint) {
            $('#settle_space_label').text(hint.label);
            $('#settle_space_hint').text(hint.hint);
        }
    };

    var bindSettleAtToggle = function () {
        var $ = layui.$;
        var $select = $('select[name="settle_type"]');
        if ($select.length === 0) {
            return;
        }
        layui.use('form', function () {
            var form = layui.form;
            form.on('select(settleTypeFilter)', function (data) {
                applySettleTypeUi(data.value);
            });
            // 首次按当前选中值初始化（edit 页读取后台回填的 settle_type）
            applySettleTypeUi($select.val());
            form.render('select');
        });
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                page:false,
                cols: [[
                    {type: 'checkbox'},
                    {field: 'id', width: 60, title: 'ID'},
                    {field: 'code', minWidth: 110, title: '队列代码', search: true},
                    {field: 'name', title: '结算名称', minWidth: 100, search: true},
                    {
                        field: 'type', title: '任务类型', minWidth: 100,
                        templet: function (d) {
                            if (d.type === 1) {
                                return '<span class="layui-badge layui-bg-purple">定时执行</span>';
                            } else {
                                return '<span class="layui-badge layui-bg-green">秒执行</span>';
                            }
                        }
                    },
                    {
                        field: 'settle_time', minWidth: 180, title: '上一次执行时间',
                        templet: function (d) {
                            if (d.type === 1) {
                                return d.settle_time;
                            } else {
                                return '';
                            }
                        }
                    },
                    {
                        field: 'settle_space', title: '结算间隔',
                        templet: function (d) {
                            var vStr = d.settle_space;
                            var weekName = ['周日', '周一', '周二', '周三', '周四', '周五', '周六'];
                            if (d.settle_type === 1) {
                                vStr += '分钟';
                            } else if(d.settle_type === 2){
                                vStr += '小时';
                            } else if(d.settle_type === 3){
                                vStr += '天';
                            } else if(d.settle_type === 4){
                                vStr = '每月' + d.settle_space + '日 ' + (d.settle_at || '');
                            } else if(d.settle_type === 5){
                                vStr = '每周' + (weekName[d.settle_space] || d.settle_space) + ' ' + (d.settle_at || '');
                            } else {
                                vStr += '秒';
                            }
                            return '<span class="layui-badge layui-bg-green">'+vStr+'</span>';
                        }
                        , width: 170
                    },
                    {field: 'about', minWidth: 100, title: '备注'},
                    {
                        field: 'status', title: '状态',
                        templet: function (d) {
                            if (d.status === 1) {
                                return '<span class="layui-badge layui-bg-green">已启用</span>';
                            } else {
                                return '<span class="layui-badge layui-bg-red">禁用</span>';
                            }
                        }
                        , width: 90
                    },
                    {
                        width: 115,
                        fixed: 'right',
                        title: '操作',
                        templet: common.table.tool,
                        operat: [
                            'edit',
                            'delete'
                        ]
                    }
                ]],
            });
            common.listen();
        },
        add: function () {
            let $ = layui.$
                , laydate = layui.laydate;

            //日期时间选择器
            laydate.render({
                elem: '#settle_time'
                ,type: 'datetime'
            });
            common.form.linkDisplay.render({
                filter: 'component-form', // 表单filter
                node: ['type', 'space_type'] // 监听的节点filter
            })
            bindSettleAtToggle();
            common.listen();
        },
        edit: function () {
            bindSettleAtToggle();
            common.listen();
        },
    }
    return Controller;
})