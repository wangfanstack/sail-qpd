define([], function () {
    // 枚举字典由页面 <script> 引入 dict.js 后挂到 window.COURSE_DICT
    var dict = window.COURSE_DICT || {};
    var common = layui.common;
    // 布局只引入 layui.js（layui 仅暴露 layui.$ / layui.jquery，未挂全局 $），
    // 按项目惯例（js/users.js、js/pay/payment.js 等）在模块内取局部别名
    var $ = layui.$ || layui.jquery;

    /**
     * 动态加载同目录模块（按绝对路径交给 require.js，避免相对模块名不补 .js 的 404）
     * 用法：useModule('goodsPicker', function (picker) { picker.open({...}); });
     */
    function useModule(name, cb) {
        require([BASE_URL + 'admin/js/course/' + name + '.js'], function (m) {
            if (m && typeof cb === 'function') {
                cb(m);
            }
        });
    }

    // 供其它模块（如 package.js）复用加载器
    window.COURSE_USE = useModule;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'course',
        add_url: 'course/add',
        edit_url: 'course/edit',
        save_url: 'course/save',
        delete_url: 'course/delete',
        modify_url: 'course/modify',
    };

    // 分类 id -> name 缓存（供列表分类列展示）
    var categoryMap = {};

    // 分类列展示模板
    function categoryTpl(d) {
        return categoryMap[d.category_id] || '—';
    }

    // 章节/视频入口按钮模板（按 chapter.list 权限显示）
    function chapterTpl(d) {
        var ca = (window.COURSE_AUTH && window.COURSE_AUTH.chapter) || {};
        if (ca.list !== 1) {
            return '—';
        }
        return '<a class="layui-btn layui-btn-normal layui-btn-xs" data-course-action="chapter" data-id="' + d.id + '">章节/视频</a>';
    }

    // 分类筛选远程数据转换（{list:[]} -> [{value,name}]）
    function categoryParasData(res) {
        var list = (res.data && res.data.list) ? res.data.list : [];
        var arr = [];
        for (var i = 0; i < list.length; i++) {
            arr.push({value: list[i].id, name: list[i].name});
        }
        return arr;
    }

    // 评论操作列模板
    function commentOperatTpl(d) {
        var elem = $('#currentTable');
        var html = '';
        if (elem.attr('data-auth-pass') === '1' && Number(d.status) !== 1) {
            html += '<a class="layui-btn layui-btn-success layui-btn-xs" data-comment-action="pass" data-id="' + d.id + '">通过</a>';
        }
        if (elem.attr('data-auth-reject') === '1' && Number(d.status) !== 2) {
            html += '<a class="layui-btn layui-btn-warm layui-btn-xs" data-comment-action="reject" data-id="' + d.id + '">驳回</a>';
        }
        if (elem.attr('data-auth-delete') === '1') {
            html += '<a class="layui-btn layui-btn-danger layui-btn-xs" data-comment-action="delete" data-id="' + d.id + '">删除</a>';
        }
        return html;
    }

    // 订单详情按钮模板
    function orderDetailTpl(d) {
        if ($('#currentTable').attr('data-auth-detail') !== '1') {
            return '—';
        }
        return '<a class="layui-btn layui-btn-primary layui-btn-xs" data-order-detail="' + d.id + '">查看详情</a>';
    }

    // 填充课程类型下拉
    function fillTypeSelect(selected) {
        var html = '<option value="">请选择课程类型</option>';
        for (var k in dict.courseType) {
            html += '<option value="' + k + '"' + (k === selected ? ' selected' : '') + '>' + dict.courseType[k] + '</option>';
        }
        $('#course-type-select').html(html);
        layui.form.render('select');
    }

    // 填充课程分类下拉（仅启用分类）
    function fillCategorySelect(selected) {
        common.request.get('course/category/list', function (res) {
            var html = '<option value="0">未分类</option>';
            var list = (res.data && res.data.list) ? res.data.list : [];
            for (var i = 0; i < list.length; i++) {
                if (Number(list[i].status) === 1) {
                    html += '<option value="' + list[i].id + '"' + (String(list[i].id) === String(selected) ? ' selected' : '') + '>' + list[i].name + '</option>';
                }
            }
            $('#course-category-select').html(html);
            layui.form.render('select');
        });
    }

    // ===================== 关联商品（P2-3：改为商品选择弹层） =====================

    var relatedGoodsIds = [];
    var relatedGoodsNameMap = {};

    function renderRelatedGoodsTags() {
        var html = '';
        if (!relatedGoodsIds.length) {
            html = '<span class="layui-word-aux">未选择商品</span>';
        } else {
            for (var i = 0; i < relatedGoodsIds.length; i++) {
                var id = relatedGoodsIds[i];
                var name = relatedGoodsNameMap[id] || '';
                html += '<span class="layui-btn layui-btn-primary layui-btn-xs" style="margin:2px;">' +
                    (name ? '[' + id + '] ' + name : 'ID:' + id) +
                    ' <a href="javascript:;" data-related-goods-remove="' + id + '" style="color:#FF5722;">&times;</a></span>';
            }
        }
        $('#related-goods-tags').html(html);
        $('#related_goods_ids_value').val(JSON.stringify(relatedGoodsIds));
    }

    // 初始化关联商品：回显已选名称 + 打开商品选择弹层
    function initRelatedGoods() {
        var raw = $('#related_goods_ids_value').val() || '[]';
        try {
            relatedGoodsIds = (JSON.parse(raw) || []).map(String);
        } catch (e) {
            relatedGoodsIds = [];
        }
        relatedGoodsNameMap = {};

        if (relatedGoodsIds.length) {
            common.request.get({url: 'course/goods/search', data: {ids: relatedGoodsIds.join(','), limit: 50}}, function (res) {
                var list = (res.data && res.data.list) ? res.data.list : [];
                for (var i = 0; i < list.length; i++) {
                    relatedGoodsNameMap[String(list[i].id)] = list[i].name;
                }
                renderRelatedGoodsTags();
            }, function () {
                renderRelatedGoodsTags();
            });
        } else {
            renderRelatedGoodsTags();
        }

        $('#related-goods-pick-btn').off('click').on('click', function () {
            useModule('goodsPicker', function (picker) {
                picker.open({
                    multiple: true,
                    selected: relatedGoodsIds,
                    onOk: function (rows) {
                        relatedGoodsIds = rows.map(function (r) {
                            return String(r.id);
                        });
                        relatedGoodsNameMap = {};
                        for (var i = 0; i < rows.length; i++) {
                            relatedGoodsNameMap[String(rows[i].id)] = rows[i].name || '';
                        }
                        renderRelatedGoodsTags();
                    }
                });
            });
        });
    }

    // 移除已选商品（标签上的 ×）
    $(document).off('click', '[data-related-goods-remove]').on('click', '[data-related-goods-remove]', function () {
        var id = String($(this).attr('data-related-goods-remove'));
        var idx = relatedGoodsIds.indexOf(id);
        if (idx > -1) {
            relatedGoodsIds.splice(idx, 1);
        }
        renderRelatedGoodsTags();
    });

    // 表单提交前字段归一 + 联动校验（返回 false 时 formSubmit 会中断提交）
    function normalizeCourse(data) {
        ['duration', 'sort', 'price', 'points', 'trial_value'].forEach(function (k) {
            var v = Number(data[k]);
            data[k] = (data[k] === '' || data[k] === undefined || isNaN(v)) ? 0 : v;
        });
        if (data.category_id === '' || data.category_id === undefined) {
            data.category_id = 0;
        }
        // 付费课必须有价格，否则用户端无法下单
        if (data.type === 'PAID' && data.price <= 0) {
            layui.layer.msg('付费课程的价格必须大于 0');
            return false;
        }
        // 按秒试看必须有试看秒数，否则等同于无试看
        if (data.trial_mode === 'second' && data.trial_value <= 0) {
            layui.layer.msg('试看模式为「按秒试看」时，试看秒数必须大于 0');
            return false;
        }
        return data;
    }

    // 渲染订单详情弹层
    function buildOrderDetailHtml(d) {
        var unbound = '<span style="color:#999">未绑定</span>';
        var rows = [
            ['订单号', d.order_sn],
            ['用户编号', d.uid + ' | ' + d.username || '—'],
            ['手机号', d.mobile || unbound],
            ['邮箱', d.email || unbound],
            ['课程', d.course_id + ' | ' + d.course_name],
            ['课程原价', '￥' + (d.price || 0)],
            ['实付金额', '￥' + (d.pay_amount || 0)],
            // pay_type 为支付币种ID，展示名称以服务端 pay_type_name（支付方式配置）为准，缺失时回退原始ID
            ['支付方式', d.pay_type_name || (d.pay_type !== undefined && d.pay_type !== 0 ? d.pay_type : '—')],
            ['状态', d.status_name || (dict.orderStatus[d.status] || '')],
            ['支付时间', d.pay_time ? layui.util.toDateString(d.pay_time) : '—'],
            ['关闭时间', d.close_time ? layui.util.toDateString(d.close_time) : '—'],
            ['下单时间', d.create_time ? layui.util.toDateString(d.create_time) : '—']
        ];
        var html = '<table class="layui-table"><tbody>';
        for (var i = 0; i < rows.length; i++) {
            html += '<tr><td style="width:120px;color:#999;background:#fafafa;">' + rows[i][0] + '</td><td>' + rows[i][1] + '</td></tr>';
        }
        html += '</tbody></table>';
        return html;
    }

    var Controller = {
        index: function () {
            // 先加载分类映射，再渲染表格
            common.request.get('course/category/list', function (res) {
                categoryMap = {};
                var list = (res.data && res.data.list) ? res.data.list : [];
                for (var i = 0; i < list.length; i++) {
                    categoryMap[list[i].id] = list[i].name;
                }
                renderCourseTable();
            });

            function renderCourseTable() {
                common.table.render({
                    init: init,
                    // 注意：框架约定自定义按钮必须「对象再包一层数组」，否则 tool/toolbar 会按对象属性迭代，
                    // 导致 toolSpliceUrl 收到 undefined 而抛 "reading 'indexOf'"（见 common.js#L823）
                    toolbar: ['refresh', 'add',
                        [{type: 'batchDelete', class: 'layui-btn layui-btn-sm layui-btn-danger', text: '删除', method: 'none', extend: 'data-course-action="batchDelete"', auth: 'delete'}],
                        [{type: 'category', class: 'layui-btn layui-btn-sm layui-btn-primary', text: '分类管理', method: 'none', extend: 'data-course-action="category"', auth: 'category'}],
                        [{type: 'package', class: 'layui-btn layui-btn-sm layui-btn-primary', text: '课程包管理', method: 'none', extend: 'data-course-action="package"', auth: 'package'}],
                        [{type: 'word', class: 'layui-btn layui-btn-sm layui-btn-primary', text: '敏感词管理', method: 'none', extend: 'data-course-action="word"', auth: 'word'}],
                        [{type: 'stats', class: 'layui-btn layui-btn-sm layui-btn-primary', text: '数据统计', method: 'none', extend: 'data-course-action="stats"', auth: 'stats'}]
                    ],
                    text: {none: '暂无课程，点击「添加」创建第一门课程'},
                    cols: [[
                        {type: 'checkbox', fixed: 'left'},
                        {field: 'id', width: 80, title: 'ID', sort: true},
                        {field: 'title', minWidth: 160, title: '课程名称', search: true},
                        {field: 'cover_image_url', width: 100, title: '封面', templet: '#coverTpl', search: false},
                        {field: 'type', width: 100, title: '类型', templet: common.table.list, selectList: dict.courseType, search: 'select'},
                        {field: 'category_id', width: 110, title: '分类', templet: categoryTpl, search: 'xmSelect', searchUrl: 'course/category/list', parasData: categoryParasData},
                        {field: 'duration', width: 100, title: '时长', templet: '#durationTpl', search: false},
                        {field: 'sort', width: 80, title: '排序', edit: 'text', search: false},
                        {field: 'status', width: 100, title: '状态', templet: common.table.switch, tips: '上架|下架', search: 'select', selectList: dict.courseStatus},
                        {field: 'create_time', width: 170, title: '创建时间', sort: true, templet: '#createTimeTpl', search: 'range'},
                        {field: 'id', width: 110, title: '章节/视频', align: 'center', fixed: 'right', search: false, templet: chapterTpl},
                        {width: 150, fixed: 'right', title: '操作', align: 'center', templet: common.table.tool, operat: ['edit', [{
                            class: 'layui-btn layui-btn-danger layui-btn-xs',
                            text: '删除',
                            title: '确定删除该课程？删除后将在用户端立即下架，章节/视频/评论不再对外可见；若存在有效权益或未完成订单将禁止删除。',
                            method: 'get',
                            url: 'course/delete',
                            field: 'id',
                            auth: 'delete',
                            action: 'delete'
                        }]]}
                    ]]
                });
                common.listen();

                $('body').off('click', '[data-course-action]').on('click', '[data-course-action]', function () {
                    var action = $(this).attr('data-course-action');
                    // P3：管理入口统一跳转独立页面（页签打开）
                    if (action === 'category') {
                        window.COURSE_OPEN_TAB(common.url('course/category-page'), '分类管理');
                    } else if (action === 'package') {
                        window.COURSE_OPEN_TAB(common.url('course/package-page'), '课程包管理');
                    } else if (action === 'word') {
                        window.COURSE_OPEN_TAB(common.url('course/word-page'), '敏感词管理');
                    } else if (action === 'stats') {
                        window.COURSE_OPEN_TAB(common.url('course/stats-page'), '数据统计');
                    } else if (action === 'chapter') {
                        window.COURSE_OPEN_TAB(common.url('course/chapter-page?course_id=' + $(this).attr('data-id')), '章节视频管理');
                    } else if (action === 'batchDelete') {
                        var checked = layui.table.checkStatus('currentTableRenderId').data;
                        if (!checked.length) {
                            common.msg.error('请勾选需要删除的课程');
                            return;
                        }
                        var ids = [];
                        for (var i = 0; i < checked.length; i++) {
                            ids.push(checked[i].id);
                        }
                        common.msg.confirm('确定删除选中的 ' + ids.length + ' 门课程？删除后将在用户端立即下架，章节/视频/评论不再对外可见；若存在有效权益或未完成订单将禁止删除。', function () {
                            common.request.post({url: 'course/delete', data: {id: ids}}, function (res) {
                                common.msg.success(res.msg || '删除成功', function () {
                                    layui.table.reload('currentTableRenderId');
                                });
                            });
                        });
                    }
                });
            }
        },

        add: function () {
            // 关键：表单提交初始化必须独立于视频上传，避免视频模块异常导致 common.listen 未执行
            layui.use(['aliUpload', 'form'], function () {
                var $ = layui.$;
                var form = layui.form;
                layui.aliUpload.render({'area': 'adv', 'type': 0});
                form.on('switch(status)', function (obj) {
                    $('#status_value').val(obj.elem.checked ? 1 : 0);
                });
                form.on('switch(is_member)', function (obj) {
                    $('#is_member_value').val(obj.elem.checked ? 1 : 0);
                });
                common.listen(normalizeCourse);
            });
            layui.use(['videoUpload'], function () {
                try {
                    layui.videoUpload.render({
                        elem: '#video-upload-container',
                        field: 'video',
                        durationField: 'duration',
                        area: 'adv',
                        type: '0',
                    });
                } catch (e) {
                    console.error('[course] videoUpload init failed', e);
                }
            });
            fillTypeSelect('FREE');
            fillCategorySelect(0);
            initRelatedGoods();
        },

        edit: function () {
            layui.use(['aliUpload', 'form'], function () {
                var $ = layui.$;
                var form = layui.form;
                layui.aliUpload.render({'area': 'adv', 'type': 0});
                form.on('switch(status)', function (obj) {
                    $('#status_value').val(obj.elem.checked ? 1 : 0);
                });
                form.on('switch(is_member)', function (obj) {
                    $('#is_member_value').val(obj.elem.checked ? 1 : 0);
                });
                common.listen(normalizeCourse);
            });
            layui.use(['videoUpload'], function () {
                try {
                    layui.videoUpload.render({
                        elem: '#video-upload-container',
                        field: 'video',
                        durationField: 'duration',
                        area: 'adv',
                        type: '0',
                    });
                } catch (e) {
                    console.error('[course] videoUpload init failed', e);
                }
            });
            fillTypeSelect($('#course-type-select').attr('data-value'));
            fillCategorySelect($('#course-category-select').attr('data-value'));
            initRelatedGoods();
        },

        commentList: function () {
            var commentInit = {
                table_elem: '#currentTable',
                table_render_id: 'currentTableRenderId',
                index_url: 'course/comment/list',
                modify_url: false,
            };

            // 评论图片列（审核需要看图）
            function commentImagesTpl(d) {
                var imgs = d.images || [];
                if (!imgs.length) {
                    return '—';
                }
                var html = '';
                for (var i = 0; i < imgs.length; i++) {
                    html += '<img style="max-width:36px;max-height:36px;margin-right:2px;" src="' + imgs[i] + '" data-image="评论图">';
                }
                return html;
            }

            // 课程下拉远程数据转换（paginator -> [{value,name}]）
            function courseParasData(res) {
                var rows = (res.data && res.data.data) ? res.data.data : [];
                var arr = [];
                for (var i = 0; i < rows.length; i++) {
                    arr.push({value: rows[i].id, name: '[' + rows[i].id + '] ' + rows[i].title});
                }
                return arr;
            }

            common.table.render({
                init: commentInit,
                toolbar: ['refresh'],
                cols: [[
                    {field: 'id', width: 80, title: 'ID', sort: true},
                    {field: 'content', minWidth: 220, title: '评论内容', templet: '#commentContentTpl', search: false},
                    {field: 'images', width: 130, title: '图片', templet: commentImagesTpl, search: false},
                    {field: 'course_id', minWidth: 140, title: '所属课程', templet: function (d) { return d.course_title || '—'; }, search: 'xmSelect', searchUrl: 'course', parasData: courseParasData, laySearch: true},
                    {field: 'uid', width: 120, title: '用户', templet: '#commentUserTpl', search: true},
                    {field: 'score', width: 90, title: '评分', search: 'select', selectList: dict.commentScore, templet: function (d) { return d.score ? d.score + ' 星' : '—'; }},
                    {field: 'status', width: 110, title: '状态', search: 'select', selectList: dict.commentStatus, templet: function (d) { return d.status_name || (dict.commentStatus[d.status] || '—'); }},
                    {field: 'audit_time', width: 170, title: '审核时间', templet: '#commentAuditTimeTpl', search: false},
                    {field: 'create_time', width: 170, title: '发表时间', templet: '#commentTimeTpl', search: 'range'},
                    {width: 180, fixed: 'right', title: '操作', align: 'center', templet: commentOperatTpl}
                ]]
            });
            common.listen();

            $('body').off('click', '[data-comment-action]').on('click', '[data-comment-action]', function () {
                var action = $(this).attr('data-comment-action');
                var id = $(this).attr('data-id');
                var url = action === 'pass' ? 'course/comment/pass' : (action === 'reject' ? 'course/comment/reject' : 'course/comment/delete');
                var doReq = function () {
                    common.request.post({url: url, data: {id: id}}, function (res) {
                        common.msg.success(res.msg || '操作成功', function () {
                            layui.table.reload('currentTableRenderId');
                        });
                    });
                };
                if (action === 'delete') {
                    common.msg.confirm('确定删除该评论？', doReq);
                } else {
                    doReq();
                }
            });
        },

        orderList: function () {
            var orderInit = {
                table_elem: '#currentTable',
                table_render_id: 'currentTableRenderId',
                index_url: 'course/order/list',
                modify_url: false,
                export_url: 'course/order/export',
            };
            common.table.render({
                init: orderInit,
                toolbar: ['refresh', 'export'],
                cols: [[
                    //{field: 'id', width: 80, title: 'ID', sort: true},
                    {field: 'order_sn', width: 210, title: '订单号', search: true},
                    // {field: 'uid', width: 90, title: '用户ID', search: true, searchOp: '='},
                    // 用户编号/手机号/邮箱：与商城订单列表保持一致（手机号列同时展示手机与邮箱，另设隐藏邮箱列用于搜索）
                    {field: 'user.username', minWidth: 110, title: '用户编号', search: true, templet: function (d) {
                        var u = d.user || {};
                        return u.username ? u.username : '<span style="color:#999">—</span>';
                    }},
                    {field: 'user.mobile', minWidth: 150, title: '手机号', search: true, templet: function (d) {
                        var u = d.user || {};
                        var m = u.mobile ? u.mobile : '<span style="color:#999">未绑定</span>';
                        var e = u.email ? u.email : '<span style="color:#999">未绑定</span>';
                        return '<div style="font-size:12px;line-height:1.4;padding:2px 0;">'
                            + '<div style="white-space:nowrap;">手机：' + m + '</div>'
                            + '<div style="white-space:nowrap;">邮箱：' + e + '</div>'
                            + '</div>';
                    }},
                    {field: 'user.email', minWidth: 0, title: '邮箱号', search: true, hide: true},
                    {field: 'course_name', minWidth: 180, title: '课程', search: true},
                    {field: 'pay_amount', width: 110, title: '实付金额', search: false, templet: function (d) { return '￥' + (d.pay_amount || 0); }},
                    {field: 'status', width: 110, title: '状态', search: 'select', selectList: dict.orderStatus, templet: function (d) { return d.status_name || (dict.orderStatus[d.status] || '—'); }},
                    {field: 'create_time', width: 170, title: '下单时间', templet: '#orderTimeTpl', search: 'range'},
                    {width: 110, fixed: 'right', title: '操作', align: 'center', templet: orderDetailTpl}
                ]]
            });
            common.listen();

            $('body').off('click', '[data-order-detail]').on('click', '[data-order-detail]', function () {
                var id = $(this).attr('data-order-detail');
                common.request.get({url: 'course/order/detail', data: {id: id}}, function (res) {
                    var d = res.data;
                    if (!d) {
                        common.msg.error('订单不存在');
                        return;
                    }
                    layui.layer.open({type: 1, title: '订单详情', area: ['640px', '560px'], content: buildOrderDetailHtml(d)});
                });
            });
        },

        // ===================== 独立页面调度入口（P3） =====================

        categoryPage: function () {
            useModule('category', function (m) {
                m.render();
            });
        },

        packagePage: function () {
            useModule('package', function (m) {
                m.render();
            });
        },

        wordPage: function () {
            useModule('word', function (m) {
                m.render();
            });
        },

        chapterPage: function () {
            useModule('chapter', function (m) {
                m.render();
            });
        },

        statsPage: function () {
            useModule('stats', function (m) {
                m.render();
            });
        },

        vodPage: function () {
            useModule('vod', function (m) {
                m.render();
            });
        },
    };
    return Controller;
});