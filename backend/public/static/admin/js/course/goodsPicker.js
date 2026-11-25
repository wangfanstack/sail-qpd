/**
 * 商品选择弹层（课程模块专用）
 * 复用后台课程侧商品搜索接口 course/goods/search
 *
 * 可选规则（按业务下发，服务端同样强校验）：
 *   - virtualOnly: true  仅虚拟商品（课程包关联商品）
 *   - allStatus:   true  上架 + 下架均可选（课程包允许先绑定商品，再决定何时上架）
 *
 * 用法：
 *   window.COURSE_USE('goodsPicker', function (picker) {
 *       picker.open({multiple: true, selected: ['12', '34'], onOk: function (rows) { ... }});
 *       // 课程包：picker.open({multiple: false, virtualOnly: true, allStatus: true, ...});
 *   });
 *   （COURSE_USE 由 course.js 暴露；按绝对路径加载，避免相对模块名不补 .js 的 404）
 */
define([], function () {
    var common = layui.common;
    // 局部 jQuery 别名（项目未挂全局 $，统一取 layui.$）
    var $ = layui.$ || layui.jquery;

    var state = {
        multiple: false,
        selected: [],
        rowMap: {},
        layerIndex: null,
        onOk: null,
        // 规则：默认与原行为一致（仅上架、不限商品类型）
        virtualOnly: false,
        allStatus: false
    };

    function esc(s) {
        return String(s === undefined || s === null ? '' : s)
            .replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#39;')
            .replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function remember(rows) {
        for (var i = 0; i < rows.length; i++) {
            state.rowMap[String(rows[i].id)] = rows[i];
        }
    }

    function renderSelected() {
        var html = '';
        if (!state.selected.length) {
            html = '<span class="layui-word-aux">未选择商品</span>';
        } else {
            for (var i = 0; i < state.selected.length; i++) {
                var id = state.selected[i];
                var row = state.rowMap[id] || {};
                html += '<span class="layui-btn layui-btn-primary layui-btn-xs" style="margin:2px;">' +
                    esc(row.name ? ('[' + id + '] ' + row.name) : ('ID:' + id)) +
                    ' <a href="javascript:;" data-goods-remove="' + esc(id) + '" style="color:#FF5722;">&times;</a></span>';
            }
        }
        $('#goods-picker-selected').html('已选 ' + state.selected.length + ' 个：' + html);
    }

    function renderTable(list) {
        // 列按规则裁剪：类型列仅在「不限类型」时展示，状态列仅在「上下架均可选」时展示
        var cols = [
            {field: 'id', width: 80, title: 'ID'},
            {field: 'image', width: 70, title: '图片', templet: function (d) {
                return d.image_url
                    ? '<img style="max-width:40px;max-height:40px;" src="' + esc(d.image_url) + '" data-image="商品">'
                    : '—';
            }}
        ];
        if (!state.virtualOnly) {
            cols.push({field: 'type', width: 80, title: '类型', templet: function (d) {
                return Number(d.type) === 1 ? '虚拟' : '普通';
            }});
        }
        if (state.allStatus) {
            cols.push({field: 'status', width: 80, title: '状态', templet: function (d) {
                return Number(d.status) === 1
                    ? '<span style="color:#16B777;">上架</span>'
                    : '<span style="color:#FF5722;">下架</span>';
            }});
        }
        cols.push({field: 'name', minWidth: 240, title: '商品名称'});
        cols.push({width: 90, title: '操作', align: 'center', templet: function (d) {
            if (state.multiple) {
                var checked = state.selected.indexOf(String(d.id)) > -1 ? ' checked' : '';
                return '<input type="checkbox" lay-skin="primary" lay-filter="goodsPick" data-goods-check="' + d.id + '"' + checked + '>';
            }
            return '<a class="layui-btn layui-btn-normal layui-btn-xs" data-goods-pick="' + d.id + '">选择</a>';
        }});

        layui.table.render({
            elem: '#goodsPickerTable',
            id: 'goodsPickerTable',
            data: list || [],
            page: false,
            text: {none: '暂无数据，请输入商品名称或ID搜索'},
            cols: [cols],
            done: function () {
                layui.form.render();
            }
        });
    }

    function search() {
        var loadIndex = common.msg.loading('加载中');
        common.request.get({
            url: 'course/goods/search',
            data: {
                keyword: $('#goods-picker-keyword').val() || '',
                limit: 40,
                // 规则随查询下发，服务端按规则过滤（仅虚拟商品 / 上下架均可）
                virtual_only: state.virtualOnly ? 1 : 0,
                all_status: state.allStatus ? 1 : 0
            }
        }, function (res) {
            common.msg.close(loadIndex);
            var list = (res.data && res.data.list) ? res.data.list : [];
            remember(list);
            renderTable(list);
            renderSelected();
        }, function () {
            common.msg.close(loadIndex);
        });
    }

    function preloadSelected() {
        if (!state.selected.length) {
            renderSelected();
            return;
        }
        common.request.get({url: 'course/goods/search', data: {ids: state.selected.join(','), limit: 50}}, function (res) {
            remember((res.data && res.data.list) ? res.data.list : []);
            renderSelected();
        }, function () {
            renderSelected();
        });
    }

    function finish(rows) {
        if (typeof state.onOk === 'function') {
            state.onOk(rows);
        }
        if (state.layerIndex !== null) {
            layui.layer.close(state.layerIndex);
        }
    }

    // 多选：勾选/取消
    layui.form.on('checkbox(goodsPick)', function (obj) {
        var id = String($(obj.elem).attr('data-goods-check') || '');
        if (id === '') {
            return;
        }
        var idx = state.selected.indexOf(id);
        if (obj.elem.checked && idx === -1) {
            state.selected.push(id);
        } else if (!obj.elem.checked && idx > -1) {
            state.selected.splice(idx, 1);
        }
        renderSelected();
    });

    // 移除已选项（同步刷新表格勾选态）
    $(document).off('click', '[data-goods-remove]').on('click', '[data-goods-remove]', function () {
        var id = String($(this).attr('data-goods-remove'));
        var idx = state.selected.indexOf(id);
        if (idx > -1) {
            state.selected.splice(idx, 1);
        }
        renderSelected();
        renderTable(layui.table.cache['goodsPickerTable'] || []);
    });

    // 单选：点击即返回
    $(document).off('click', '[data-goods-pick]').on('click', '[data-goods-pick]', function () {
        var id = String($(this).attr('data-goods-pick'));
        finish([state.rowMap[id] || {id: id}]);
    });

    // 规则提示文案（按调用方下发的规则动态展示）
    function ruleTip() {
        if (state.virtualOnly && state.allStatus) {
            return '仅显示虚拟商品（上架 / 下架均可选择）';
        }
        if (state.virtualOnly) {
            return '仅显示「上架中」的虚拟商品';
        }
        if (state.allStatus) {
            return '显示非礼包商品（上架 / 下架均可选择）';
        }
        return '仅显示「上架中」的非礼包商品';
    }

    function layerHtml() {
        return '<div style="padding:15px;">' +
            '<div class="layui-form" style="margin-bottom:10px;">' +
            '<div class="layui-inline"><input class="layui-input" id="goods-picker-keyword" placeholder="商品名称 / 商品ID" style="width:240px;"></div>' +
            '<button type="button" class="layui-btn layui-btn-normal" id="goods-picker-search" style="margin-left:8px;">搜索</button>' +
            '<span class="layui-word-aux" style="margin-left:8px;">' + ruleTip() + '</span>' +
            '</div>' +
            '<div id="goods-picker-selected" class="layui-form-mid" style="margin-bottom:6px;"></div>' +
            '<table id="goodsPickerTable" lay-filter="goodsPickerTable"></table>' +
            (state.multiple
                ? '<div style="text-align:center;margin-top:12px;"><button type="button" class="layui-btn layui-btn-normal" id="goods-picker-ok">确定</button></div>'
                : '') +
            '</div>';
    }

    return {
        /**
         * @param {Object} options {multiple:Boolean, selected:Array, onOk:Function,
         *                         virtualOnly:Boolean, allStatus:Boolean}
         */
        open: function (options) {
            options = options || {};
            state.multiple = !!options.multiple;
            state.selected = (options.selected || []).map(String);
            state.rowMap = {};
            state.onOk = options.onOk || null;
            state.virtualOnly = !!options.virtualOnly;
            state.allStatus = !!options.allStatus;

            state.layerIndex = layui.layer.open({
                type: 1,
                title: state.multiple ? '选择商品（可多选）' : '选择商品',
                area: ['860px', '600px'],
                content: layerHtml(),
                success: function () {
                    preloadSelected();
                    search();
                    $('#goods-picker-search').off('click').on('click', function () {
                        search();
                    });
                    $('#goods-picker-keyword').off('keydown').on('keydown', function (e) {
                        if (e.keyCode === 13) {
                            search();
                        }
                    });
                    $('#goods-picker-ok').off('click').on('click', function () {
                        var rows = [];
                        for (var i = 0; i < state.selected.length; i++) {
                            rows.push(state.rowMap[state.selected[i]] || {id: state.selected[i]});
                        }
                        finish(rows);
                    });
                },
                end: function () {
                    state.layerIndex = null;
                }
            });
        }
    };
});
