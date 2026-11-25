define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'relation',
    };

    var Controller = {
        index: function () {
            layui.use(['treeTable'], function () {
                let treeTable = layui.treeTable
                    , $ = layui.$

                let cols = common.table.formatCols([[
                    {field: 'username', width: 240,fixed: 'left', title: '用户名',align:'left', search: true},
                    {
                        field: 'mobile',
                        align:'left',
                        minWidth: 180,
                        title: '手机 / 邮箱',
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
                    {field: 'mark_area',align:'center',width: 80, title: '市场'},
                    {field: 'level', minWidth: 110,align:'center', title: '会员级别' , templet: function(d){
                            // 0 元分销员并入会员级别展示（口径对齐用户列表 §3.15 v8.1）：
                            // 未购礼包（is_zero=1 且 level_v=0）→ 0 元徽标；升级中（is_zero=1 且 level_v>=1）→ 级别 + 0元角标
                            var isZero = d.is_zero_distributor == 1;
                            var isZeroUnupgraded = isZero && (d.level_v === 0 || d.level_v === '0' || d.level_v === undefined || d.level_v === null);
                            if (isZeroUnupgraded) {
                                return '<span class="layui-badge layui-bg-cyan">0元分销员</span><span style="font-size:12px;color:#999">（未购礼包）</span>';
                            }
                            var zeroTag = isZero
                                ? ' <span class="layui-badge layui-bg-cyan">0</span><span style="font-size:12px;color:#999">（升级中）</span>'
                                : '';
                            return (d.level_name || '') + zeroTag;
                        }
                    },
                    /*{field: 'is_agent', width: 80,align:'center', title: '代理'},
                    {field: 'agent_level', minWidth: 100,align:'center', title: '代理级别'},*/
                    {field: 'is_distributor', width: 120,align:'center', title: '分销员状态', templet: function(d){
                            return d.is_distributor == 1 ? '<span style="color: #5FB878">已生效</span>' : '未生效';
                        }
                    },
                    {field: 're_act_num', minWidth: 110,align:'center', title: '直推人数' , templet: function(d){
                            return d.re_num;
                        }
                    },
                    {field: 're_team_num', minWidth: 110,align:'center', title: '团队人数' , templet: function(d){
                            return d.re_team_num;
                        }
                    },
                    {field: 'sale_amount', minWidth: 168,align:'center', title: '个人/团队业绩' , templet: function(d){
                            return d.self_amount+' / '+d.re_team_total;
                        }
                    },

                ]], init)

                let options = {
                    init: init,
                    id: init.table_render_id,
                    elem: init.table_elem,
                    url: common.url(init.index_url),
                    toolbar: ['refresh'],
                    page: false,
                    skin: 'line',
                    cols: cols,
                    tree: {
                        customName: {
                            name: 'username',
                            pid: 'pid',
                        }
                    },
                    parseData: function (res) {
                        res = common.table.parseData(res)
                        res.data = common.table.buildTree(res.data)
                        return res;
                    },
                }
                options = common.table.buildOptions(options)
                let treeRelation = treeTable.render(options);
                $('body').on('click', '[data-treetable-refresh]', function () {
                    treeRelation.reload()
                });
                // 监听表格搜索开关显示
                common.table.listenToolbar(options.layFilter, options.id);
                // 监听表格开关切换
                common.table.listenEdit(init, options.layFilter, init.table_render_id, true);
                common.listen();
            })
        },
    }
    return Controller;
})