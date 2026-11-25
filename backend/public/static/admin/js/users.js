define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'user',
        add_url: 'user/add',
        edit_url: 'user/edit',
        reset_url: 'user/reset',
        modify_url: 'user/modify',
        bind_url: 'user/bind',
        inviter_url: 'user/inviter',
        delete_url: 'user/delete',
        arr_config_url: 'config/arr',
        store_json_url: 'store/json',
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                lineStyle: 'height: 85px;',
                toolbar: ['refresh','add'],
                cols: [[
                    /*{type: 'checkbox'},*/
                    {field: 'id', fixed: 'left', width: 40, title: 'ID'},
                    {field: 'username', fixed: 'left', title: '用户编号', minWidth: 90, sort: false, search: true},
                    {
                        field: 'mobile',
                        title: '手机 / 邮箱',
                        minWidth: 160,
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
                    //{field: 'nick_name', title: '昵称', minWidth: 120, sort: false, search: true},
                    {field: 'referral_name', title: '推荐人', minWidth: 100, sort: false, search: true},
                    {field: 'orange_key', title: '邀请码', minWidth: 85, sort: false, search: false},
                    /*{
                        field: 'store_id',
                        title: '所属门店',
                        minWidth: 110,
                        search: 'xmSelect',
                        searchUrl: common.url(init.store_json_url),
                        parasData: (res) => {
                            let temp = []
                            res.data.map((v, i) => {
                                temp.push({name: v.store_name, value: v.id})
                            })
                            return temp
                        }
                    },
                    {
                        field: 'agent_level',
                        title: '代理级别',
                        minWidth: 90,
                        search: 'xmSelect',
                        searchUrl: common.url(init.arr_config_url, {name: 'agent_level'}),
                        parasData: (res) => {
                            let temp = []
                            res.data.map((v, i) => {
                                temp.push({name: v.name, value: v.id})
                            })
                            return temp
                        }
                    },
                    {
                        field: 'level',
                        title: '调整级别',
                        minWidth: 90,
                        search: 'xmSelect',
                        searchUrl: common.url(init.arr_config_url, {name: 'user_level'}),
                        parasData: (res) => {
                            let temp = []
                            res.data.map((v, i) => {
                                temp.push({name: v.name, value: v.id})
                            })
                            return temp
                        }
                    },*/
                    {
                        field: 'level_v',
                        title: '会员级别',
                        minWidth: 120,
                        templet: function(d){
                            var pv = d.gift_amount !== undefined && d.gift_amount !== null && d.gift_amount !== ''
                                ? ' (' + d.gift_amount + 'pv)'
                                : '';
                            // 0 元分销员未升级态（未购礼包，level_v=0）：级别列显式区分，避免与普通注册会员混淆（方案 §3.15）
                            if (d.is_zero_distributor == 1 && (d.level_v === 0 || d.level_v === '0' || d.level_v === undefined || d.level_v === null)) {
                                return '<span class="layui-badge layui-bg-cyan">0元分销员</span><span style="font-size:12px;color:#999">（未购礼包）</span>';
                            }
                            // 0 元分销员升级中（已购礼包，level_v>=1）：级别徽标后追加 0 元角标，
                            // 原独立「0元分销员」列移除后信息不丢失（方案 §3.15）
                            var zeroTag = d.is_zero_distributor == 1
                                ? ' <span class="layui-badge layui-bg-cyan">0</span><span style="font-size:12px;color:#999">（升级中）</span>'
                                : '';
                            switch (d.level) {
                                case 1:
                                    return '<span class="layui-badge layui-bg-red">'+d.level_name+'</span>'+pv+zeroTag;
                                case 2:
                                    return '<span class="layui-badge layui-bg-green">'+d.level_name+'</span>'+pv+zeroTag;
                                case 3:
                                    return '<span class="layui-badge layui-bg-blue">'+d.level_name+'</span>'+pv+zeroTag;
                                case 4:
                                    return '<span class="layui-badge layui-bg-orange">'+d.level_name+'</span>'+pv+zeroTag;
                                default:
                                    return '<span>'+(d.level_name||'')+pv+zeroTag+'</span>';
                            }
                        },
                        search: 'xmSelect',
                        searchUrl: common.url(init.arr_config_url, {name: 'user_level'}),
                        parasData: (res) => {
                            let temp = []
                            res.data.map((v, i) => {
                                temp.push({name: v.name, value: v.id})
                            })
                            // 「0元分销员」并入会员级别筛选（独立标识 -101；后端转译为 is_zero_distributor=1 条件，含升级中）
                            temp.push({name: '0元分销员', value: -101})
                            return temp
                        }
                    },
                    {
                        field: 'status',
                        title: '状态',
                        width: 100,
                        templet: common.table.switch,
                        tips: "正常|禁用",
                        search: 'select',
                        selectList: {0: '禁用', 1: '正常'},
                    },
                    {
                        field: 'im_status',
                        title: 'IM开启',
                        width: 100,
                        templet: common.table.switch,
                        tips: "开启|关闭",
                        filter: 'im_status',
                    },
                    {
                        field: 'is_distributor',
                        title: '分销员状态',
                        width: 100,
                        templet: function (d) {
                            return d.is_distributor == 1
                                ? '<span class="layui-badge layui-bg-green">生效</span>'
                                : '<span class="layui-badge layui-bg-gray">未生效</span>';
                        },
                        search: 'select',
                        selectList: {0: '未生效', 1: '生效'},
                    },
                    /*{
                        field: 'active',
                        title: '激活状态',
                        width: 90,
                        search: 'xmSelect',
                        searchUrl: common.url(init.arr_config_url, {name: 'user_active'}),
                        parasData: (res) => {
                            let temp = []
                            res.data.map((v, i) => {
                                temp.push({name: v.name, value: v.id})
                            })
                            return temp
                        },
                        templet: '#active_status'
                    },*/
                    {field: 'login_ip', title: '登录信息', minWidth: 180, templet: '#last_login'},
                    /*{field: 'login_time', title: '最后登录时间', width: 180, sort: true, search: false},*/
                    {field: 'create_time', title: '添加时间', minWidth: 110, sort: true, search: 'range'},
                    {
                        minWidth: 160,
                        title: '操作',
                        align: 'center',
                        templet: common.table.tool,
                        operatWhere: {
                            delete: (d) => {
                                if(d.level_v !== 0){
                                    return false
                                }
                            },
                        },
                        operat: [
                            'edit',
                            [{
                                text: '重置密码',
                                url: init.reset_url,
                                method: 'open',
                                auth: 'reset',
                                class: 'layui-btn layui-btn-xs layui-btn-normal',
                            }],
                            [{
                                text: '绑定邀请人',
                                url: init.bind_url,
                                method: 'open',
                                auth: 'bind',
                                class: 'layui-btn layui-btn-xs layui-btn-normal',
                            }],
                            'delete',
                        ]
                    }
                ]],
            });
            common.listen();
        },
        add: function () {
                common.listen();
        },
        edit: function () {
            common.listen();
        },
        reset: function () {
            // 重置类型 radio 切换、密码字段联动、form.verify 均由 reset.html 末尾的 inline <script> 完成
            //（避开 layui form.on 在 iframe 中异步加载时的事件系统时序问题）

            // 提交前清理：仅保留实际填写的密码字段，未填写的密码保持不变
            common.listen(function (dataField) {
                if (dataField.type === 'safe_password') {
                    delete dataField.password;
                } else {
                    delete dataField.safe_password;
                }
                return dataField;
            });
        },
        bind: function () {
            common.listen();
            var $ = layui.jquery;
            var $code = $('#re_code');
            var $card = $('#inviterCard');
            var $empty = $('#inviterEmpty');

            // 手机号中间四位脱敏：138****1234
            function maskMobile(m) {
                if (!m) return '';
                m = String(m);
                if (m.length <= 7) return m;
                return m.substring(0, 3) + '****' + m.substring(m.length - 4);
            }

            // 重置展示为缺省/提示状态
            function resetInviter(msg) {
                $card.hide();
                $empty.removeClass('error').show();
                if (msg) {
                    $empty.addClass('error').html('<i class="layui-icon layui-icon-close"></i> <span>' + msg + '</span>');
                } else {
                    $empty.html('<i class="layui-icon layui-icon-tips"></i> <span>请输入邀请码后点击「查询邀请人」，以查看邀请人基础信息</span>');
                }
                $('#ivId').text('--');
                $('#ivUsername').text('--');
                $('#ivMobile').text('--');
            }

            // 根据邀请码实时查询并渲染邀请人信息
            function queryInviter() {
                var code = $.trim($code.val());
                if (!code) {
                    resetInviter();
                    return;
                }
                common.request.get({
                    url: common.url(init.inviter_url, {re_code: code})
                }, function (res) {
                    var d = res.data || {};
                    $('#ivId').text(d.id !== undefined && d.id !== '' ? d.id : '--');
                    $('#ivUsername').text(d.username || '--');
                    $('#ivMobile').text(maskMobile(d.mobile) || '--');
                    $empty.hide();
                    $card.show();
                }, function (res) {
                    resetInviter(res.msg || '邀请码不可用或邀请人不存在');
                });
            }

            var timer = null;
            // 输入时实时查询（防抖），并提供手动查询按钮
            $code.on('input', function () {
                clearTimeout(timer);
                timer = setTimeout(queryInviter, 400);
            });
            $('#checkInviter').on('click', function () {
                clearTimeout(timer);
                queryInviter();
            });
            // 重置表单时同步清空展示
            $('form').on('reset', function () {
                setTimeout(resetInviter, 0);
            });
        },
    }
    return Controller;
})