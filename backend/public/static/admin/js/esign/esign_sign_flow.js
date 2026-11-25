/**
 * 电子签署后台页面 JS
 * ---------------------------------------------------------------------------
 * 对应控制器：app/admin/controller/esign/EsignSignFlowController.php
 * 加载方式：布局自动加载 `admin/js/esign/esign_sign_flow.js` 后按 action 调用
 *           Controller.index / Controller.resign / Controller.exempt
 *
 * 约定：
 *  - 表格统一用 common.table.render（filter/op 搜索协议由框架生成表单）；
 *  - 自定义工具栏按钮走 method:'none' + extend 指定 id，再用事件委托绑定
 *    （视图 HTML 经 AJAX 注入，直接 .on() 会绑定落空）；
 *  - 枚举与后端模型常量对齐，需同步维护：
 *      EsignSignFlow::STATUS_MAP / BIZ_MAP / BIZ_RESIGN
 *      UserDistributor::STATUS_MAP
 */
define([], function () {
    var common = layui.common;
    // 布局只引入 layui.js（未挂全局 $），按项目惯例取局部别名
    var $ = layui.$ || layui.jquery;

    // 静态枚举（与后端模型常量对齐）
    var BIZ_TYPE = {1: '首次签署', 2: '重签'};
    var FLOW_STATUS = {0: '创建中', 1: '签署中', 2: '已完成', 3: '已过期', 4: '已撤销', 5: '失败'};
    var FLOW_STATUS_COLOR = {0: '#999999', 1: '#1E9FFF', 2: '#5FB878', 3: '#FFB800', 4: '#999999', 5: '#FF5722'};
    var DB_STATUS = {
        0: '未开始', 1: '已购买礼包待签署', 2: '已签署待培训',
        3: '已培训待考试', 4: '考试通过待注册', 5: '已注册分销员'
    };
    var RESIGN_STATUS = {0: '不涉及', 1: '待重签', 2: '已重签'};
    var RESIGN_STATUS_COLOR = {0: '#999999', 1: '#FF5722', 2: '#5FB878'};
    var ACCOUNT_TYPE = {0: '未知', 1: '手机号', 2: '邮箱'};
    var ENV_TEXT = {prod: '生产', sandbox: '沙箱'};
    // 「环境」列搜索下拉专用：额外提供「全部」→ 服务端不施加 env 条件（跨环境排查用）。
    // 不与 ENV_TEXT 合一是因为后者还用于详情展示，混入 all 会误导。
    var ENV_SEARCH_LIST = {prod: '生产', sandbox: '沙箱', all: '全部'};

    // 接口地址（与 app/admin/route/esign.php 保持一致）
    var API = {
        flowList: 'esign/flow',
        flowDetail: 'esign/flow/detail',
        reissue: 'esign/flow/reissue',
        reconcile: 'esign/flow/reconcile',
        file: 'esign/flow/file',
        idcard: 'esign/flow/idcard',
        resignList: 'esign/resign',
        resignStats: 'esign/resign/stats',
        resignMark: 'esign/resign/mark',
        resignCancel: 'esign/resign/cancel',
        exemptList: 'esign/exempt',
        exemptSet: 'esign/exempt/set',
        tplRefresh: 'esign/template/refresh',
        userSearch: 'esign/user/search'
    };

    // 表格渲染 id（框架约定：lay-filter 会被改写为 id + '_LayFilter'）
    var TABLE_ID = 'currentTableRenderId';
    var TABLE_ELEM = '#currentTable';
    var LAY_FILTER = TABLE_ID + '_LayFilter';

    /** 读取表格上的 data-auth-* 权限标记（由视图 {:auth()} 输出 1 / 空） */
    function hasAuth(name) {
        return $(TABLE_ELEM).attr('data-auth-' + name) === '1';
    }

    /** 时间戳格式化（毫秒 / 秒兼容） */
    function fmtTime(ts) {
        if (!ts) {
            return '—';
        }
        var n = parseInt(ts, 10);
        if (!n) {
            return '—';
        }
        if (n < 1e12) {
            n = n * 1000; // 秒 → 毫秒
        }
        try {
            return layui.util.toDateString(n);
        } catch (e) {
            return '—';
        }
    }

    /** 文本兜底 */
    function dash(v) {
        return (v === undefined || v === null || v === '') ? '—' : v;
    }

    /** 状态着色小标签 */
    function badge(text, color) {
        return '<span style="color:' + (color || '#666') + ';">' + text + '</span>';
    }

    /** 打开详情弹层 */
    function openDetail(id) {
        common.request.get({
            url: common.url(API.flowDetail, {id: id})
        }, function (res) {
            if (res.code !== 0) {
                layer.msg(res.msg || '获取详情失败');
                return;
            }
            var d = res.data || {};
            layer.open({
                type: 1,
                title: '签署详情',
                area: ['860px', '620px'],
                content: buildDetailHtml(d),
                success: function () {
                    layui.form.render();
                }
            });
        });
    }

    /** 组装详情 HTML */
    function buildDetailHtml(d) {
        var flow = d.flow || {};
        var user = d.user || {};
        var dist = d.distributor || {};
        var logs = d.notify_logs || [];

        function rows(list) {
            var h = '<table class="layui-table" style="margin:0;"><tbody>';
            for (var i = 0; i < list.length; i++) {
                h += '<tr><td style="width:150px;color:#999;background:#fafafa;">' + list[i][0] + '</td>'
                    + '<td>' + list[i][1] + '</td></tr>';
            }
            return h + '</tbody></table>';
        }

        var flowRows = rows([
            ['签署流程 ID', '<span style="font-family:monospace;">' + dash(flow.sign_flow_id) + '</span>'],
            ['业务类型', dash(flow.biz_type_text)],
            ['运行环境', ENV_TEXT[flow.env] || dash(flow.env)],
            ['流程状态', badge(dash(flow.status_text), FLOW_STATUS_COLOR[flow.status])],
            ['协议版本', dash(flow.template_version)],
            ['签署账号', dash(flow.signer_account) + '（' + (ACCOUNT_TYPE[flow.signer_account_type] || '未知') + '）'],
            ['签署人', dash(flow.signer_name)],
            ['创建时间', fmtTime(flow.create_time)],
            ['完成时间', flow.finish_time ? fmtTime(flow.finish_time * 1000) : '—'],
            ['已签文件', flow.has_file
                ? (hasAuth('file') ? '<a class="layui-btn layui-btn-xs layui-btn-normal" id="detailFileBtn" data-id="' + flow.id + '">查看文件</a>' : '<span style="color:#999;">已归档（无查看权限）</span>')
                : '<span style="color:#999;">未归档 / 生成中</span>']
        ]);

        var userRows = rows([
            ['用户编号', dash(user.username) + '（UID: ' + dash(user.id) + '）'],
            ['昵称', dash(user.nick_name)],
            ['手机号', dash(user.mobile)],
            ['邮箱', dash(user.email)],
            ['真实姓名', dash(user.true_name)],
            ['身份证号', user.has_card_no
                ? (user.card_no_masked + '　' + (hasAuth('idcard') ? '<a class="layui-btn layui-btn-xs layui-btn-danger" id="detailIdcardBtn" data-uid="' + user.id + '">查看明文</a>' : ''))
                : '<span style="color:#999;">未留存</span>'],
            ['分销身份', 'level_v=' + dash(user.level_v) + '，正式分销员=' + ((user.is_distributor == 1) ? '是' : '否')],
            ['0 元分销员', (user.is_zero_distributor == 1) ? '是' : '否']
        ]);

        var distRows = rows([
            ['入驻状态', badge(dash(dist.status_text || DB_STATUS[dist.status]), '#1E9FFF')],
            ['0 元已签', (dist.zero_signed == 1) ? '是' : '否'],
            ['重签状态', badge(RESIGN_STATUS[dist.resign_status] || '—', RESIGN_STATUS_COLOR[dist.resign_status])],
            ['重签时间', dist.resign_time ? fmtTime(dist.resign_time * 1000) : '—'],
            ['协议豁免', (dist.agreement_exempt == 1) ? '<span style="color:#5FB878;">是</span>' : '否'],
            ['门禁判定', (dist.agreement_valid === true)
                ? '<span style="color:#5FB878;">协议有效</span>'
                : '<span style="color:#FF5722;">无有效协议（邀请 / 开班课将被拦截）</span>']
        ]);

        var logHtml = '<div style="color:#999;margin:0 0 6px;">共 ' + logs.length + ' 条（最多展示 100 条）</div>'
            + '<table class="layui-table" style="margin:0;"><thead><tr>'
            + '<th style="width:60px;">#</th><th style="width:220px;">事件</th>'
            + '<th>签署方标识</th><th style="width:80px;">验签</th><th style="width:170px;">时间</th>'
            + '</tr></thead><tbody>';
        if (!logs.length) {
            logHtml += '<tr><td colspan="5" style="text-align:center;color:#999;">暂无回调</td></tr>';
        } else {
            for (var i = 0; i < logs.length; i++) {
                var g = logs[i];
                logHtml += '<tr><td>' + (i + 1) + '</td>'
                    + '<td style="font-family:monospace;">' + dash(g.action) + '</td>'
                    + '<td style="font-family:monospace;">' + dash(g.signer_ref) + '</td>'
                    + '<td>' + ((Number(g.verify_ok) === 1) ? '<span style="color:#5FB878;">通过</span>' : '<span style="color:#FF5722;">未通过</span>') + '</td>'
                    + '<td>' + dash(g.create_time_text) + '</td></tr>';
            }
        }
        logHtml += '</tbody></table>';

        return '<div style="padding:12px;max-height:560px;overflow-y:auto;">'
            + '<blockquote class="layui-elem-quote" style="padding:8px 12px;margin-bottom:10px;">签署流程</blockquote>' + flowRows
            + '<blockquote class="layui-elem-quote" style="padding:8px 12px;margin:14px 0 10px;">用户与身份信息（默认脱敏）</blockquote>' + userRows
            + '<blockquote class="layui-elem-quote" style="padding:8px 12px;margin:14px 0 10px;">入驻与门禁</blockquote>' + distRows
            + '<blockquote class="layui-elem-quote" style="padding:8px 12px;margin:14px 0 10px;">回调流水</blockquote>' + logHtml
            + '</div>';
    }

    /** 打开「查看身份证号明文」弹层 */
    function openIdcard(uid) {
        var html = '<div style="padding:15px;">'
            + '<blockquote class="layui-elem-quote" style="padding:8px 12px;color:#FF5722;">'
            + '此操作会记录审计日志（操作人 / 目标用户 / 时间 / IP），请仅在确有必要时使用。</blockquote>'
            + '<div class="layui-form-item">'
            + '<label class="layui-form-label">用户ID</label>'
            + '<div class="layui-input-block">'
            + '<input type="text" id="idcardUid" value="' + (uid || '') + '" placeholder="用户ID" class="layui-input" ' + (uid ? 'readonly' : '') + '>'
            + '</div></div>'
            + '<div class="layui-form-item"><div class="layui-input-block">'
            + '<button type="button" class="layui-btn layui-btn-danger" id="idcardQuery">查询明文</button>'
            + '</div></div>'
            + '<div id="idcardResult" style="padding:0 15px 10px;font-size:14px;"></div>'
            + '</div>';

        layer.open({
            type: 1,
            title: '查看身份证号明文（强制审计）',
            area: ['520px', '320px'],
            content: html,
            success: function () {
                $('#idcardQuery').on('click', function () {
                    var v = $.trim($('#idcardUid').val());
                    if (v === '') {
                        layer.msg('请输入用户ID或手机号');
                        return;
                    }
                    common.request.get({
                        url: common.url(API.idcard, {keyword: v})
                    }, function (res) {
                        if (res.code === 0 && res.data) {
                            $('#idcardResult').html(
                                '<div class="layui-elem-quote" style="padding:8px 12px;">'
                                + '用户：' + dash(res.data.true_name) + '（UID: ' + res.data.uid + '）<br>'
                                + '身份证号：<span style="font-family:monospace;color:#FF5722;">' + res.data.card_no + '</span>'
                                + '</div>'
                            );
                        } else {
                            $('#idcardResult').html('<span style="color:#FF5722;">' + (res.msg || '未找到留存记录') + '</span>');
                        }
                    });
                });
                if (uid) {
                    $('#idcardQuery').trigger('click');
                }
            }
        });
    }

    /** 查看已签文件（换取签名 URL 后新窗口打开） */
    function viewFile(id) {
        common.request.get({
            url: common.url(API.file, {id: id})
        }, function (res) {
            if (res.code === 0 && res.data && res.data.file_url) {
                window.open(res.data.file_url, '_blank');
                layer.msg('文件链接有效期 ' + (res.data.expires_in || 300) + ' 秒，请勿转发', {icon: 1});
            } else {
                layer.msg(res.msg || '获取文件失败');
            }
        });
    }

    /**
     * 签署记录 · 操作列模板
     *
     * 用 JS 函数而非内联 laytpl `<script type="text/html">`：项目布局只引入 layui.js，
     * `$` 仅在模块内以局部别名存在，内联模板作用域里取不到（与 course.js 的做法一致）。
     */
    function flowOperatTpl(d) {
        var html = '';
        if (hasAuth('detail')) {
            html += '<a class="layui-btn layui-btn-xs" lay-event="detail">详情</a>';
        }
        if (Number(d.has_file) === 1 && hasAuth('file')) {
            html += '<a class="layui-btn layui-btn-xs layui-btn-normal" lay-event="file">文件</a>';
        }
        if (hasAuth('reconcile')) {
            html += '<a class="layui-btn layui-btn-xs layui-btn-primary" lay-event="reconcile">对账</a>';
        }
        // 仅「创建中 / 已过期 / 已撤销 / 失败」允许重新发起，避免误撤销进行中或已完成的流程
        var st = Number(d.status);
        if (hasAuth('reissue') && (st === 0 || st === 3 || st === 4 || st === 5)) {
            html += '<a class="layui-btn layui-btn-xs layui-btn-warm" lay-event="reissue">重发</a>';
        }
        return html || '—';
    }

    /**
     * 手机 / 邮箱双行展示（与解锁白名单页口径一致）
     *
     * 搜索框按 `mobile` 提交，服务端对 `mobile` 与 `email` 做同框模糊匹配。
     */
    function contactTpl(d) {
        var m = d.mobile ? d.mobile : '<span style="color:#999">未绑定</span>';
        var e = d.email ? d.email : '<span style="color:#999">未绑定</span>';
        return '<div style="font-size:12px;line-height:1.4;padding:2px 0;">'
            + '<div style="white-space:nowrap;">手机：' + m + '</div>'
            + '<div style="white-space:nowrap;">邮箱：' + e + '</div>'
            + '</div>';
    }

    /** 重签列表 · 正式分销员列模板 */
    function resignDistributorTpl(d) {
        return (Number(d.is_distributor) === 1)
            ? '<span style="color:#5FB878;">是</span>'
            : '<span style="color:#999;">否</span>';
    }

    /** 豁免名单 · 操作列模板 */
    function exemptOperatTpl() {
        if (!hasAuth('set')) {
            return '—';
        }
        return '<a class="layui-btn layui-btn-xs layui-btn-danger" lay-event="cancel">取消豁免</a>';
    }

    var Controller = {
        /** 签署记录列表 */
        index: function () {
            var init = {
                table_elem: TABLE_ELEM,
                table_render_id: TABLE_ID,
                index_url: API.flowList,
                modify_url: false
            };

            common.table.render({
                init: init,
                toolbar: [
                    'refresh',
                    // 自定义按钮须「对象再包一层数组」（框架按对象属性迭代）
                    [{
                        class: 'layui-btn layui-btn-sm layui-btn-primary',
                        method: 'none',
                        icon: 'layui-icon layui-icon-refresh-3',
                        text: '刷新模板缓存',
                        extend: ' id="esignTplRefresh"',
                        auth: 'tplrefresh'
                    }, {
                        class: 'layui-btn layui-btn-sm layui-btn-danger',
                        method: 'none',
                        icon: 'layui-icon layui-icon-search',
                        text: '查看身份证号',
                        extend: ' id="esignIdcardBtn"',
                        auth: 'idcard'
                    }]
                ],
                cols: [[
                    {field: 'id', width: 70, title: 'ID', sort: true, search: true, searchOp: '='},
                    {field: 'uid', width: 80, title: '用户ID', sort: true, search: true, searchOp: '='},
                    {
                        field: 'username', width: 120, title: '用户', search: true,
                        templet: function (d) {
                            return dash(d.nick_name || d.username);
                        }
                    },
                    {field: 'mobile', width: 150, title: '手机 / 邮箱', search: true, templet: contactTpl},
                    {
                        field: 'sign_flow_id', minWidth: 200, title: '签署流程ID', search: true,
                        templet: function (d) {
                            return '<span style="font-family:monospace;font-size:12px;">' + dash(d.sign_flow_id) + '</span>';
                        }
                    },
                    {
                        field: 'biz_type', width: 100, title: '类型', search: 'select',
                        selectList: BIZ_TYPE,
                        templet: function (d) {
                            return dash(d.biz_type_text || BIZ_TYPE[d.biz_type]);
                        }
                    },
                    {
                        field: 'env', width: 80, title: '环境', search: 'select', selectList: ENV_SEARCH_LIST,
                        templet: function (d) {
                            return (d.env === 'prod')
                                ? '<span style="color:#5FB878;">生产</span>'
                                : '<span style="color:#FFB800;">沙箱</span>';
                        }
                    },
                    {
                        field: 'status', width: 100, title: '状态', search: 'select',
                        selectList: FLOW_STATUS,
                        templet: function (d) {
                            return badge(dash(d.status_text || FLOW_STATUS[d.status]), FLOW_STATUS_COLOR[d.status]);
                        }
                    },
                    {
                        field: 'signer_name', width: 110, title: '签署人', search: true,
                        templet: function (d) {
                            return dash(d.signer_name);
                        }
                    },
                    {field: 'template_version', width: 100, title: '协议版本', search: true},
                    {
                        field: 'create_time', width: 165, title: '创建时间', sort: true, search: 'range',
                        templet: function (d) {
                            return fmtTime(d.create_time);
                        }
                    },
                    {
                        field: 'finish_time', width: 165, title: '完成时间', search: 'range',
                        templet: function (d) {
                            return d.finish_time ? fmtTime(d.finish_time * 1000) : '—';
                        }
                    },
                    {width: 220, fixed: 'right', title: '操作', align: 'center', templet: flowOperatTpl}
                ]]
            });

            common.listen();

            // 工具栏：刷新模板缓存
            $(document).off('click', '#esignTplRefresh').on('click', '#esignTplRefresh', function () {
                layer.confirm('确定刷新 e签宝模板缓存并重新自检？<br><span style="color:#999;font-size:12px;">运营在 e签宝后台修改模板后必须执行一次。</span>', {
                    title: '刷新模板缓存', btn: ['确认刷新', '取消']
                }, function () {
                    common.request.post({url: common.url(API.tplRefresh)}, function (res) {
                        if (res.code === 0) {
                            var missing = (res.data && res.data.missing) ? res.data.missing : [];
                            layer.msg(missing.length ? ('自检通过，控件：' + missing.join('、')) : '模板缓存已刷新，自检通过', {icon: 1});
                        } else {
                            layer.msg(res.msg || '刷新失败');
                        }
                    });
                });
            });

            // 工具栏：查看身份证号明文
            $(document).off('click', '#esignIdcardBtn').on('click', '#esignIdcardBtn', function () {
                openIdcard('');
            });

            // 操作列事件
            layui.table.on('tool(' + LAY_FILTER + ')', function (obj) {
                var d = obj.data;
                switch (obj.event) {
                    case 'detail':
                        openDetail(d.id);
                        break;
                    case 'reissue':
                        layer.confirm('确认将该签署流程置为「已撤销」并允许用户重新发起？', {
                            title: '重新发起', btn: ['确认', '取消']
                        }, function () {
                            common.request.post({url: common.url(API.reissue), data: {id: d.id}}, function (res) {
                                common.msg.success(res.msg || '操作完成', function () {
                                    layui.table.reload(TABLE_ID);
                                });
                            });
                        });
                        break;
                    case 'reconcile':
                        common.request.post({url: common.url(API.reconcile), data: {id: d.id}}, function (res) {
                            if (res.code === 0) {
                                layer.msg('对账完成：' + (res.data ? res.data.status_text : ''), {icon: 1});
                                layui.table.reload(TABLE_ID);
                            } else {
                                layer.msg(res.msg || '对账失败');
                            }
                        });
                        break;
                    case 'file':
                        viewFile(d.id);
                        break;
                    case 'idcard':
                        openIdcard(d.uid);
                        break;
                }
            });

            // 详情弹层内的按钮（弹层内容是动态注入的，用全局委托）
            $(document).off('click', '#detailFileBtn').on('click', '#detailFileBtn', function () {
                viewFile($(this).attr('data-id'));
            });
            $(document).off('click', '#detailIdcardBtn').on('click', '#detailIdcardBtn', function () {
                openIdcard($(this).attr('data-uid'));
            });
        },

        /** 重签管理 */
        resign: function () {
            var init = {
                table_elem: TABLE_ELEM,
                table_render_id: TABLE_ID,
                index_url: API.resignList,
                modify_url: false
            };

            loadResignStats();

            common.table.render({
                init: init,
                toolbar: [
                    'refresh',
                    [{
                        class: 'layui-btn layui-btn-sm layui-btn-normal',
                        method: 'none',
                        icon: 'layui-icon layui-icon-search',
                        text: '预览待标记名单',
                        extend: ' id="resignPreview"',
                        auth: 'mark'
                    }, {
                        class: 'layui-btn layui-btn-sm layui-btn-warm',
                        method: 'none',
                        icon: 'layui-icon layui-icon-ok',
                        text: '批量标记待重签',
                        extend: ' id="resignMark"',
                        auth: 'mark'
                    }, {
                        class: 'layui-btn layui-btn-sm',
                        method: 'none',
                        icon: 'layui-icon layui-icon-close',
                        text: '取消重签标记',
                        extend: ' id="resignCancel"',
                        auth: 'cancel'
                    }]
                ],
                cols: [[
                    {field: 'uid', width: 90, title: '用户ID', sort: true, search: true, searchOp: '='},
                    {
                        field: 'username', width: 130, title: '用户', search: true,
                        templet: function (d) {
                            return dash(d.nick_name || d.username);
                        }
                    },
                    {field: 'mobile', width: 150, title: '手机 / 邮箱', search: true, templet: contactTpl},
                    {
                        field: 'status', width: 150, title: '入驻状态', search: 'select',
                        selectList: DB_STATUS,
                        templet: function (d) {
                            var t = DB_STATUS[d.status] || '未知';
                            // 0 元未升级态 status=1 语义与正式流程不同，需区分展示
                            if (Number(d.zero_signed) === 1 && Number(d.status) === 1) {
                                t = '0元已签署(待购礼包)';
                            }
                            return t;
                        }
                    },
                    {
                        field: 'zero_signed', width: 100, title: '0元已签', search: 'select',
                        selectList: {0: '否', 1: '是'},
                        templet: function (d) {
                            return (Number(d.zero_signed) === 1) ? '<span style="color:#5FB878;">是</span>' : '否';
                        }
                    },
                    {
                        field: 'sign_time', width: 165, title: '首次签署时间', search: 'range',
                        templet: function (d) {
                            return d.sign_time ? fmtTime(d.sign_time * 1000) : '—';
                        }
                    },
                    {
                        field: 'resign_status', width: 110, title: '重签状态', search: 'select',
                        selectList: RESIGN_STATUS,
                        templet: function (d) {
                            return badge(RESIGN_STATUS[d.resign_status] || '—', RESIGN_STATUS_COLOR[d.resign_status]);
                        }
                    },
                    {
                        field: 'resign_time', width: 165, title: '重签时间', search: 'range',
                        templet: function (d) {
                            return d.resign_time ? fmtTime(d.resign_time * 1000) : '—';
                        }
                    },
                    {
                        field: 'agreement_exempt', width: 100, title: '协议豁免', search: 'select',
                        selectList: {0: '否', 1: '是'},
                        templet: function (d) {
                            return (Number(d.agreement_exempt) === 1) ? '<span style="color:#1E9FFF;">已豁免</span>' : '否';
                        }
                    },
                    {
                        field: 'level_v', width: 90, title: '级别',
                        templet: function (d) {
                            return (Number(d.level_v) >= 2) ? '老板' : ((Number(d.level_v) === 1) ? '分销员' : '—');
                        }
                    },
                    {field: 'is_distributor', width: 90, title: '正式分销员', templet: resignDistributorTpl}
                ]]
            });

            common.listen();

            // 预览（dry-run）
            $(document).off('click', '#resignPreview').on('click', '#resignPreview', function () {
                common.request.post({url: common.url(API.resignMark), data: {dry_run: 1}}, function (res) {
                    if (res.code !== 0) {
                        layer.msg(res.msg || '预览失败');
                        return;
                    }
                    var d = res.data || {};
                    var sample = d.sample || [];
                    var html = '<div style="padding:12px;">'
                        + '<blockquote class="layui-elem-quote" style="padding:8px 12px;">'
                        + '命中 <strong style="color:#FF5722;font-size:16px;">' + (d.matched || 0) + '</strong> 人'
                        + '（cutover 时间戳：' + (d.cutover_time || 0) + '）</blockquote>'
                        + '<div style="color:#999;font-size:12px;margin-bottom:6px;">样本（最多 20 条，按首次签署时间升序）：</div>'
                        + '<table class="layui-table" style="margin:0;"><thead><tr>'
                        + '<th style="width:90px;">UID</th><th style="width:170px;">入驻状态</th>'
                        + '<th style="width:100px;">0元已签</th><th>首次签署时间</th></tr></thead><tbody>';
                    if (!sample.length) {
                        html += '<tr><td colspan="4" style="text-align:center;color:#999;">无命中记录</td></tr>';
                    } else {
                        for (var i = 0; i < sample.length; i++) {
                            var s = sample[i];
                            html += '<tr><td>' + s.uid + '</td>'
                                + '<td>' + (DB_STATUS[s.status] || s.status) + '</td>'
                                + '<td>' + (Number(s.zero_signed) === 1 ? '是' : '否') + '</td>'
                                + '<td>' + fmtTime(s.sign_time * 1000) + '</td></tr>';
                        }
                    }
                    html += '</tbody></table></div>';
                    layer.open({
                        type: 1, title: '待标记名单预览（未写入）',
                        area: ['620px', '480px'], content: html
                    });
                });
            });

            // 正式标记
            $(document).off('click', '#resignMark').on('click', '#resignMark', function () {
                layer.prompt({
                    title: '请输入本次标记上限条数（建议先预览核对）',
                    formType: 0,
                    value: '5000'
                }, function (value, index) {
                    var limit = parseInt(value, 10);
                    if (!limit || limit <= 0) {
                        layer.msg('请输入大于 0 的条数');
                        return;
                    }
                    layer.close(index);
                    layer.confirm('确认执行批量标记？该操作会把命中的存量用户置为「待重签」，其邀请 / 开班课将被拦截。', {
                        title: '确认执行', btn: ['确认执行', '取消']
                    }, function () {
                        common.request.post({url: common.url(API.resignMark), data: {dry_run: 0, limit: limit}}, function (res) {
                            if (res.code === 0) {
                                layer.msg('标记完成：命中 ' + (res.data.matched || 0) + ' 人，写入 ' + (res.data.updated || 0) + ' 人', {icon: 1});
                                layui.table.reload(TABLE_ID);
                                loadResignStats();
                            } else {
                                layer.msg(res.msg || '标记失败');
                            }
                        });
                    });
                });
            });

            // 取消标记（按行操作更安全，这里提供按 UID 输入）
            $(document).off('click', '#resignCancel').on('click', '#resignCancel', function () {
                layer.prompt({
                    title: '请输入要取消重签标记的用户ID（多个用英文逗号分隔）',
                    formType: 0
                }, function (value, index) {
                    var uids = String(value).split(',').map(function (v) {
                        return parseInt($.trim(v), 10);
                    }).filter(function (v) {
                        return !!v && v > 0;
                    });
                    if (!uids.length) {
                        layer.msg('请输入有效的用户ID');
                        return;
                    }
                    layer.close(index);
                    common.request.post({url: common.url(API.resignCancel), data: {uids: uids}}, function (res) {
                        if (res.code === 0) {
                            layer.msg('已取消 ' + (res.data.updated || 0) + ' 条标记', {icon: 1});
                            layui.table.reload(TABLE_ID);
                            loadResignStats();
                        } else {
                            layer.msg(res.msg || '操作失败');
                        }
                    });
                });
            });
        },

        /** 协议豁免名单 */
        exempt: function () {
            var init = {
                table_elem: TABLE_ELEM,
                table_render_id: TABLE_ID,
                index_url: API.exemptList,
                modify_url: false
            };

            common.table.render({
                init: init,
                toolbar: [
                    'refresh',
                    [{
                        class: 'layui-btn layui-btn-sm layui-btn-normal',
                        method: 'none',
                        icon: 'layui-icon layui-icon-addition',
                        text: '设置豁免',
                        extend: ' id="exemptAdd"',
                        auth: 'set'
                    }]
                ],
                cols: [[
                    {field: 'uid', width: 90, title: '用户ID', sort: true, search: true, searchOp: '='},
                    {
                        field: 'username', width: 140, title: '用户', search: true,
                        templet: function (d) {
                            return dash(d.nick_name || d.username);
                        }
                    },
                    {field: 'mobile', width: 150, title: '手机 / 邮箱', search: true, templet: contactTpl},
                    {
                        field: 'status', width: 150, title: '入驻状态', search: 'select',
                        selectList: DB_STATUS,
                        templet: function (d) {
                            var t = DB_STATUS[d.status] || '未知';
                            if (Number(d.zero_signed) === 1 && Number(d.status) === 1) {
                                t = '0元已签署(待购礼包)';
                            }
                            return t;
                        }
                    },
                    {
                        field: 'resign_status', width: 110, title: '重签状态', search: 'select',
                        selectList: RESIGN_STATUS,
                        templet: function (d) {
                            return badge(RESIGN_STATUS[d.resign_status] || '—', RESIGN_STATUS_COLOR[d.resign_status]);
                        }
                    },
                    {
                        field: 'agreement_exempt', width: 100, title: '豁免', search: 'select',
                        selectList: {1: '已豁免'},
                        templet: function () {
                            return '<span style="color:#1E9FFF;">已豁免</span>';
                        }
                    },
                    {width: 120, fixed: 'right', title: '操作', align: 'center', templet: exemptOperatTpl}
                ]]
            });

            common.listen();

            $(document).off('click', '#exemptAdd').on('click', '#exemptAdd', function () {
                openExemptForm();
            });

            layui.table.on('tool(' + LAY_FILTER + ')', function (obj) {
                if (obj.event === 'cancel') {
                    var d = obj.data;
                    layer.confirm('确认取消用户「' + dash(d.nick_name || d.username) + '」的协议豁免？<br>'
                        + '<span style="color:#FF5722;font-size:12px;">取消后该用户若无有效签署记录，邀请 / 开班课将立即被拦截。</span>', {
                        title: '取消豁免', btn: ['确认取消', '返回']
                    }, function () {
                        common.request.post({url: common.url(API.exemptSet), data: {uid: d.uid, exempt: 0}}, function (res) {
                            common.msg.success(res.msg || '操作完成', function () {
                                layui.table.reload(TABLE_ID);
                            });
                        });
                    });
                }
            });
        }
    };

    /** 加载重签看板数据 */
    function loadResignStats() {
        common.request.get({url: common.url(API.resignStats)}, function (res) {
            if (res.code !== 0 || !res.data) {
                return;
            }
            var d = res.data;
            $('#statTotal').text(d.total || 0);
            $('#statPending').text(d.pending || 0);
            $('#statDone').text(d.done || 0);
            $('#statPct').text((d.progress_pct || 0) + '%');
            $('#statExempt').text(d.exempt || 0);
        });
    }

    /** 设置豁免弹层（先查用户确认存在入驻记录） */
    function openExemptForm() {
        // 「查询用户」需 adminEsignUserSearch 权限；无权限时隐藏按钮，可直接输入用户ID 或 用户编号（username）
        var canSearch = hasAuth('search');
        var html = '<div style="padding:15px;">'
            + '<form class="layui-form" lay-filter="exemptForm">'
            + '<div class="layui-form-item">'
            + '<label class="layui-form-label">用户</label>'
            + '<div class="layui-input-block">'
            + '<input type="text" id="exemptKeyword" placeholder="' + (canSearch ? '输入用户ID / 用户名 / 昵称 / 手机号' : '输入用户ID 或 用户编号') + '" autocomplete="off" class="layui-input">'
            + (canSearch
                ? '<button type="button" class="layui-btn layui-btn-primary" id="exemptSearch" style="margin-top:6px;">查询用户</button>'
                : '')
            + '<span id="exemptTip" style="margin-left:8px;color:#5FB878;"></span>'
            + '<input type="hidden" id="exemptUid" value="0">'
            + '<div style="color:#999;margin-top:4px;">豁免人群无需签署协议，门禁直接放行（白名单跳过签署 / 后台手动设置的两类人群）。</div>'
            + (canSearch ? '' : '<div style="color:#FF5722;margin-top:4px;">当前账号无「查询用户」权限，可直接输入用户ID 或 用户编号。</div>')
            + '</div></div>'
            + '<div class="layui-form-item"><div class="layui-input-block">'
            + '<button type="button" class="layui-btn" id="exemptSubmit">设为豁免</button>'
            + '<button type="button" class="layui-btn layui-btn-primary" id="exemptCancel">取消</button>'
            + '</div></div>'
            + '</form></div>';

        var index = layer.open({
            type: 1,
            title: '设置协议豁免',
            area: ['580px', '340px'],
            content: html,
            success: function () {
                layui.form.render();

                if (canSearch) {
                    $('#exemptSearch').on('click', function () {
                        var kw = $.trim($('#exemptKeyword').val());
                        if (kw === '') {
                            layer.msg('请输入用户ID / 用户名 / 昵称 / 手机号');
                            return;
                        }
                        common.request.get({url: common.url(API.userSearch, {keyword: kw})}, function (res) {
                            if (res.code === 0 && res.data) {
                                $('#exemptUid').val(res.data.id);
                                $('#exemptTip').text('已选择：' + (res.data.nick_name || res.data.username) + '（UID:' + res.data.id + '）');
                            } else {
                                $('#exemptUid').val(0);
                                $('#exemptTip').text('');
                                layer.msg(res.msg || '未找到用户');
                            }
                        });
                    });
                } else {
                    // 无查询权限：输入内容在提交时交由后端解析（支持 UID 或 用户编号 username），
                    // 此处不再把输入强转为 UID（否则用户编号会被丢弃）
                }

                $('#exemptCancel').on('click', function () {
                    layer.close(index);
                });

                $('#exemptSubmit').on('click', function () {
                    var uid = parseInt($('#exemptUid').val(), 10);
                    var kw = $.trim($('#exemptKeyword').val());
                    if ((!uid || uid <= 0) && kw === '') {
                        layer.msg(canSearch ? '请先查询并选择用户' : '请输入用户ID 或 用户编号');
                        return;
                    }
                    var data = {uid: (uid > 0 ? uid : 0), exempt: 1};
                    if (!uid || uid <= 0) {
                        // 未通过查询选择时，按输入内容解析（用户ID 或 用户编号 username）
                        data.user = kw;
                    }
                    common.request.post({url: common.url(API.exemptSet), data: data}, function (res) {
                        if (res.code === 0) {
                            layer.msg(res.msg || '已设为豁免', {icon: 1});
                            layer.close(index);
                            layui.table.reload(TABLE_ID);
                        } else {
                            layer.msg(res.msg || '设置失败');
                        }
                    });
                });
            }
        });
    }

    return Controller;
});
