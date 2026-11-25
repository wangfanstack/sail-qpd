define([], function () {
    // 枚举字典由页面 <script> 引入 dict.js 后挂到 window.COURSE_DICT
    var dict = window.COURSE_DICT || {};
    var common = layui.common;
    // 局部 jQuery 别名（项目未挂全局 $，统一取 layui.$）
    var $ = layui.$ || layui.jquery;
    var auth = (window.COURSE_AUTH && window.COURSE_AUTH.package) || {};

    var listLayer = null;
    var formLayer = null;
    var coursesLayer = null;

    function operatTpl(d) {
        var html = '';
        html += '<a class="layui-btn layui-btn-normal layui-btn-xs" data-pkg-action="courses" data-id="' + d.id + '" data-count="' + d.course_count + '">设置课程</a>';
        if (auth.edit === 1) {
            html += '<a class="layui-btn layui-btn-success layui-btn-xs" data-pkg-action="edit" data-id="' + d.id + '">编辑</a>';
        }
        if (auth.delete === 1) {
            html += '<a class="layui-btn layui-btn-danger layui-btn-xs" data-pkg-action="delete" data-id="' + d.id + '">删除</a>';
        }
        return html;
    }

    function cols() {
        return [[
            {field: 'id', width: 70, title: 'ID', sort: true},
            {field: 'name', minWidth: 140, title: '名称'},
            {field: 'cover_image_url', width: 90, title: '封面', templet: function (d) { return d.cover_image_url ? '<img style="max-width:50px;max-height:50px;" src="' + d.cover_image_url + '" data-image="封面">' : '—'; }},
            {field: 'price', width: 90, title: '价格', templet: function (d) { return '￥' + (d.price || 0); }},
            {field: 'goods_id', minWidth: 160, title: '关联商品', templet: function (d) {
                if (!d.goods_id) {
                    return '—';
                }
                var name = d.goods_name ? ('[' + d.goods_id + '] ' + d.goods_name) : ('ID:' + d.goods_id);
                var status = d.goods_status_name
                    ? ' <span style="color:' + (Number(d.goods_status) === 1 ? '#16B777' : '#FF5722') + ';">' + d.goods_status_name + '</span>'
                    : '';
                return name + status;
            }},
            {field: 'status', width: 90, title: '状态', templet: function (d) { return dict.packageStatus[d.status] || '—'; }},
            {field: 'course_count', width: 90, title: '课程数'},
            {field: 'description', minWidth: 160, title: '描述', templet: function (d) { return d.description || '—'; }},
            {width: 200, title: '操作', align: 'center', templet: operatTpl}
        ]];
    }

    function reloadList() {
        common.request.get('course/package/list', function (res) {
            var list = (res.data && res.data.list) ? res.data.list : [];
            layui.table.render({
                elem: '#packageTable',
                data: list,
                page: false,
                limit: 10000,
                text: {none: '暂无课程包，点击「新增课程包」添加'},
                cols: cols(),
                done: function () {
                    layui.form.render();
                }
            });
        });
    }

    function listHtml() {
        var btn = '';
        if (auth.add === 1) {
            btn = '<button class="layui-btn layui-btn-sm layui-btn-normal" id="package-add-btn">新增课程包</button>';
        }
        return '<div style="padding:15px;">' +
            '<div class="layui-btn-container" style="margin-bottom:10px;">' + btn + '</div>' +
            '<table id="packageTable" lay-filter="packageTable"></table>' +
            '</div>';
    }

    function openForm(d) {
        var isEdit = !!d;
        d = d || {};
        var html = '<form class="layui-form" style="padding:20px;" lay-filter="packageForm">' +
            (isEdit ? '<input type="hidden" name="id" value="' + d.id + '">' : '') +
            '<div class="layui-form-item">' +
            '<label class="layui-form-label">名称</label>' +
            '<div class="layui-input-block"><input class="layui-input" name="name" lay-verify="required" placeholder="请输入课程包名称" value="' + (d.name || '') + '"></div>' +
            '</div>' +
            '<div class="layui-form-item">' +
            '<label class="layui-form-label">封面</label>' +
            '<div class="layui-input-block"><input class="layui-input" name="cover_image" placeholder="OSS相对路径" value="' + (d.cover_image || '') + '">' +
            (d.cover_image_url ? '<img style="max-height:40px;margin-top:6px;" src="' + d.cover_image_url + '" data-image="封面">' : '') +
            '</div>' +
            '</div>' +
            '<div class="layui-form-item">' +
            '<label class="layui-form-label">价格</label>' +
            '<div class="layui-input-block"><input class="layui-input" name="price" type="number" min="0" step="0.01" value="' + (d.price === undefined ? 0 : d.price) + '"></div>' +
            '</div>' +
            '<div class="layui-form-item">' +
            '<label class="layui-form-label">关联商品</label>' +
            '<div class="layui-input-block">' +
            '<input type="hidden" name="goods_id" id="pkg-goods-id" value="' + (d.goods_id || 0) + '">' +
            '<button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="pkg-goods-pick-btn">选择商品</button>' +
            '<button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="pkg-goods-clear-btn">清空</button>' +
            '<span id="pkg-goods-name" class="layui-word-aux" style="margin-left:8px;"></span>' +
            '<div class="layui-form-mid layui-word-aux">用户购买该商品后生成课程包权益码（与商品 1:1 绑定；仅可绑定虚拟商品，上架/下架均可选择）</div>' +
            '</div>' +
            '</div>' +
            '<div class="layui-form-item">' +
            '<label class="layui-form-label">状态</label>' +
            '<div class="layui-input-block"><input type="hidden" name="status" value="' + (d.status === undefined ? 1 : d.status) + '"><input type="checkbox" lay-skin="switch" lay-text="上架|下架" lay-filter="pkgFormStatus" ' + (Number(d.status) === 1 ? 'checked' : '') + '></div>' +
            '</div>' +
            '<div class="layui-form-item">' +
            '<label class="layui-form-label">描述</label>' +
            '<div class="layui-input-block"><textarea class="layui-textarea" name="description" placeholder="简介">' + (d.description || '') + '</textarea></div>' +
            '</div>' +
            '<div class="layui-form-item" style="text-align:center;margin-top:20px;">' +
            '<button type="submit" class="layui-btn layui-btn-normal" lay-submit lay-filter="packageFormSubmit">提交</button>' +
            '</div>' +
            '</form>';
        formLayer = layui.layer.open({
            type: 1,
            title: isEdit ? '编辑课程包' : '新增课程包',
            area: ['540px', '560px'],
            content: html,
            success: function () {
                layui.form.render();

                // 关联商品：回显名称 + 选择/清空（仅虚拟商品；上架 / 下架均可绑定）
                var currentGoodsId = String($('#pkg-goods-id').val() || '0');
                if (currentGoodsId !== '0' && currentGoodsId !== '') {
                    common.request.get({url: 'course/goods/search', data: {ids: currentGoodsId, limit: 1}}, function (res) {
                        var row = (res.data && res.data.list && res.data.list[0]) ? res.data.list[0] : null;
                        $('#pkg-goods-name').text(row
                            ? ('当前：[' + row.id + '] ' + row.name + '（' + (row.status_name || '') + '）')
                            : ('当前商品ID：' + currentGoodsId + '（商品不存在或已删除）'));
                    });
                } else {
                    $('#pkg-goods-name').text('未关联商品');
                }
                $('#pkg-goods-pick-btn').off('click').on('click', function () {
                    window.COURSE_USE('goodsPicker', function (picker) {
                        var cur = String($('#pkg-goods-id').val() || '0');
                        picker.open({
                            multiple: false,
                            // 课程包规则：仅虚拟商品，且上架 / 下架商品均可选择与设置
                            virtualOnly: true,
                            allStatus: true,
                            selected: (cur === '0' || cur === '') ? [] : [cur],
                            onOk: function (rows) {
                                var row = rows[0] || {};
                                $('#pkg-goods-id').val(row.id || 0);
                                $('#pkg-goods-name').text(row.id
                                    ? ('当前：[' + row.id + '] ' + (row.name || '') + '（' + (row.status_name || '') + '）')
                                    : '未关联商品');
                            }
                        });
                    });
                });
                $('#pkg-goods-clear-btn').off('click').on('click', function () {
                    $('#pkg-goods-id').val(0);
                    $('#pkg-goods-name').text('未关联商品');
                });
            }
        });
    }

    layui.form.on('switch(pkgFormStatus)', function (obj) {
        $(obj.elem).closest('form').find('input[name="status"]').val(obj.elem.checked ? 1 : 0);
    });

    layui.form.on('submit(packageFormSubmit)', function (data) {
        var field = data.field;
        var url = field.id ? 'course/package/save' : 'course/package/add';
        common.request.post({url: url, data: field}, function (res) {
            common.msg.success(res.msg || '保存成功', function () {
                layui.layer.close(formLayer);
                reloadList();
            });
        });
        return false;
    });

    // 课程设置弹层（全量替换）：先取包内已选课程ID，避免"未勾选即全量替换"误清空
    function openCoursesLayer(packageId) {
        common.request.get({url: 'course/package/course-ids', data: {package_id: packageId}}, function (res0) {
            var selected = (res0.data && res0.data.course_ids) ? res0.data.course_ids.map(String) : [];
            renderCoursesLayer(packageId, selected);
        }, function () {
            renderCoursesLayer(packageId, []);
        });
    }

    // 渲染课程勾选弹层（selected：包内已选课程ID字符串数组）
    function renderCoursesLayer(packageId, selected) {
        // filter/op 必须传 JSON 字符串：请求 data 由 jQuery 深度序列化（对象会变成 filter[type]=PAID 的数组形式），
        // 而后端 buildTableParames 按 json_decode 解析 filter/op（与 common.table 搜索请求的约定一致）
        common.request.get({
            url: 'course',
            data: {
                filter: JSON.stringify({type: 'PAID'}),
                op: JSON.stringify({type: '='}),
                page: 1,
                limit: 1000
            }
        }, function (res) {
            var courses = (res.data && res.data.data) ? res.data.data : [];
            var checkHtml = '';
            for (var i = 0; i < courses.length; i++) {
                var c = courses[i];
                var checked = selected.indexOf(String(c.id)) > -1 ? ' checked' : '';
                checkHtml += '<input type="checkbox" name="course_ids[]" value="' + c.id + '" title="[' + c.id + '] ' + c.title + '" lay-skin="primary"' + checked + '><br>';
            }
            var html = '<form id="packageCoursesForm" class="layui-form" style="padding:20px;" lay-filter="packageCoursesForm">' +
                '<div class="layui-form-mid layui-word-aux" style="color:#f60;">保存后将全量替换课程包内课程</div>' +
                '<div class="layui-form-item" style="margin-top:10px;max-height:320px;overflow:auto;">' + checkHtml + '</div>' +
                '<div class="layui-form-item" style="text-align:center;margin-top:20px;">' +
                '<button type="button" class="layui-btn layui-btn-normal" id="package-courses-submit">保存</button>' +
                '</div>' +
                '</form>';
            coursesLayer = layui.layer.open({
                type: 1,
                title: '设置课程',
                area: ['560px', '480px'],
                content: html,
                success: function () {
                    layui.form.render();
                    $('#package-courses-submit').off('click').on('click', function () {
                        var checked = [];
                        $('#packageCoursesForm input[name="course_ids[]"]:checked').each(function () {
                            checked.push($(this).val());
                        });
                        common.request.post({
                            url: 'course/package/set-courses',
                            data: {package_id: packageId, 'course_ids[]': checked}
                        }, function (res2) {
                            var count = (res2.data && res2.data.course_count !== undefined) ? res2.data.course_count : checked.length;
                            common.msg.success('已保存 ' + count + ' 门课程', function () {
                                layui.layer.close(coursesLayer);
                                reloadList();
                            });
                        }, function (res2) {
                            // 失败必须显式提示，避免「看似保存成功但未落库」
                            common.msg.error((res2 && res2.msg) ? res2.msg : '设置失败，请重试');
                        });
                    });
                }
            });
        });
    }

    $(document).off('click', '[data-pkg-action]').on('click', '[data-pkg-action]', function () {
        var action = $(this).attr('data-pkg-action');
        var id = $(this).attr('data-id');
        if (action === 'courses') {
            openCoursesLayer(id);
        } else if (action === 'edit') {
            var row = layui.table.cache['packageTable'];
            var data = null;
            if (row) {
                for (var i = 0; i < row.length; i++) {
                    if (String(row[i].id) === String(id)) {
                        data = row[i];
                        break;
                    }
                }
            }
            openForm(data);
        } else if (action === 'delete') {
            common.msg.confirm('确定删除该课程包？（将解除其下课程关联）', function () {
                common.request.post({url: 'course/package/delete', data: {id: id}}, function (res) {
                    common.msg.success(res.msg || '删除成功', function () {
                        reloadList();
                    });
                });
            });
        }
    });

    return {
        /**
         * 页面模式（P3 独立页面）：渲染到容器
         * @param {String} container 容器选择器，默认 #coursePackagePage
         */
        render: function (container) {
            auth = (window.COURSE_AUTH && window.COURSE_AUTH.package) || {};
            $(container || '#coursePackagePage').html(listHtml());
            reloadList();
            $('#package-add-btn').off('click').on('click', function () {
                openForm(null);
            });
        }
    };
});