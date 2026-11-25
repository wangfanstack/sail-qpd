/** layuiAdmin.std-v1.4.0 LPPL License By https://www.layui.com/admin/ */
;layui.define(function (e) {
    var $ = layui.$
        , setter = layui.setter
        , admin = layui.admin
        , form = layui.form
        , laydate = layui.laydate
        , laytpl = layui.laytpl
        , table = layui.table
        , layer = layui.layer
        , dropdown = layui.dropdown
        , util = layui.util;

    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
    };

    var common = {
        config: {
            shade: [0.02, '#000'],
        },
        isUrl: function (str) {
            try {
                new URL(str);
                return true;
            } catch (error) {
                return false;
            }
        },
        url: function (url, params = {}) {
            if (common.isUrl(url)) {
                return url
            }
            if (!common.empty(params) && Object.keys(params).length > 0) {
                url += '?' + common.toUrlParamsString(params)
            }
            if (url.startsWith(CONFIG.ADMIN)) {
                return url;
            }
            return CONFIG.ADMIN + '/' + url;
        },
        // 获取url参数
        getUrlParams: function (args, url) {
            let info = layui.url(url)
            if (typeof args === 'string') {
                return info.search[args] || undefined
            }

            function UrlParams(args, url) {
                Object.keys(info.search).forEach((k) => {
                    if (common.inArray(k, args)) {
                        this[k] = info.search[k]
                    }
                })
            }

            let p = new UrlParams(args, url)
            UrlParams.prototype.toString = function dogToString() {
                let temp = {}
                Object.keys(this).forEach((i) => {
                    temp[i] = this[i]
                })
                return (new URLSearchParams(temp)).toString()
            };
            return p
        },
        // 参数转url字符串
        toUrlParamsString: function (params) {
            Object.keys(params).map((key) => {
                if (params[key] instanceof Object) {
                    params[key] = JSON.stringify(params[key])
                }
            })
            return (new URLSearchParams(params)).toString()
        },
        headers: function () {
            return {'X-CSRF-TOKEN': window.CONFIG.CSRF_TOKEN};
        },
        //js版empty，判断变量是否为空
        empty: function (r) {
            var n, t, e, f = [void 0, null, !1, 0, "", "0"];
            for (t = 0, e = f.length; t < e; t++) if (r === f[t]) return !0;
            if ("object" == typeof r) {
                for (n in r) if (r.hasOwnProperty(n)) return !1;
                return !0
            }
            return !1
        },
        inArray: function (search, array) {
            for (var i in array) {
                if (array[i] == search) {
                    return true;
                }
            }
            return false;
        },
        checkAuth: function (node, elem) {
            if (node === true) {
                return true;
            }
            if ($(elem).attr('data-auth-' + node) === '1') {
                return true;
            } else {
                return false;
            }
        },
        parame: function (param, defaultParam) {
            return param !== undefined ? param : defaultParam;
        },
        request: {
            post: function (option, ok, no, ex) {
                return common.request.ajax('post', option, ok, no, ex);
            },
            get: function (option, ok, no, ex) {
                option = typeof option === 'string' ? {url: option} : option
                return common.request.ajax('get', option, ok, no, ex);
            },
            ajax: function (type, option, ok, no, ex) {
                type = type || 'get';
                option.url = option.url || '';
                option.data = option.data || {};
                option.prefix = option.prefix || true;
                option.statusName = option.statusName || setter.response.statusName;
                option.statusCode = option.statusCode || setter.response.statusCode.ok;
                ok = ok || function (res) {
                };
                no = no || function (res) {
                    var msg = res.msg == undefined ? '返回数据格式有误' : res.msg;
                    common.msg.error(msg, function () {
                        if (res.url != '' && res.url != undefined) {
                            //登录过期时需要跳转到登录页
                            window.location.href = res.url;
                        }
                    });
                    return false;
                };
                ex = ex || function (res) {
                };
                if (option.url == '') {
                    common.msg.error('请求地址不能为空');
                    return false;
                }
                if (option.prefix == true) {
                    option.url = common.url(option.url);
                }
                var index = common.msg.loading('加载中');
                $.ajax({
                    url: option.url,
                    type: type,
                    contentType: "application/x-www-form-urlencoded; charset=UTF-8",
                    dataType: "json",
                    headers: common.headers(),
                    data: option.data,
                    timeout: 60000,
                    success: function (res) {
                        common.msg.close(index);
                        if (eval('res.' + option.statusName) == option.statusCode) {
                            return ok(res);
                        } else {
                            if (layui.setter.debug) {
                                if (res.hasOwnProperty('traces')) {
                                    console.error(res.traces)
                                } else {
                                    console.error(res.msg)
                                }
                            }
                            return no(res);
                        }
                    },
                    error: function (xhr, textstatus, thrown) {
                        common.msg.error('Status:' + xhr.status + '，' + xhr.statusText + '，请稍后再试！', function () {
                            ex(this);
                        });
                        return false;
                    },
                    complete: function (e) {
                        let csrf = e.getResponseHeader('X-Csrf-Token');
                        if (csrf) {
                            window.CONFIG.CSRF_TOKEN = csrf
                        }
                    }
                });
            }
        },
        msg: {
            // 成功消息
            success: function (msg, callback) {
                if (callback === undefined) {
                    callback = function () {
                    }
                }
                var index = layer.msg(msg, {
                    icon: 1,
                    shade: common.config.shade,
                    scrollbar: false,
                    time: 2000,
                    shadeClose: true
                }, callback);
                return index;
            },
            // 失败消息
            error: function (msg, callback) {
                if (callback === undefined) {
                    callback = function () {
                    }
                }
                var index = layer.msg(msg, {
                    icon: 2,
                    shade: common.config.shade,
                    scrollbar: false,
                    time: 3000,
                    shadeClose: true
                }, callback);
                return index;
            },
            // 警告消息框
            alert: function (msg, callback) {
                var index = layer.alert(msg, {end: callback, scrollbar: false});
                return index;
            },
            // 对话框
            confirm: function (msg, ok, no) {
                var index = layer.confirm(msg, {title: '操作确认', btn: ['确认', '取消']}, function () {
                    typeof ok === 'function' && ok.call(this);
                }, function () {
                    typeof no === 'function' && no.call(this);
                    // self.close(i); // 新tab也会触发关闭本页面
                });
                return index;
            },
            // 消息提示
            tips: function (msg, time, callback) {
                var index = layer.msg(msg, {
                    time: (time || 3) * 1000,
                    shade: this.shade,
                    end: callback,
                    shadeClose: true
                });
                return index;
            },
            // 加载中提示
            loading: function (msg, callback) {
                var index = msg ? layer.msg(msg, {
                    icon: 16,
                    scrollbar: false,
                    shade: this.shade,
                    time: 0,
                    end: callback
                }) : layer.load(2, {time: 0, scrollbar: false, shade: this.shade, end: callback});
                return index;
            },
            // 关闭消息框
            close: function (index) {
                return layer.close(index);
            }
        },
        table: {
            // buildTree: function (source, id, parentId, children) {
            //     let cloneData = JSON.parse(JSON.stringify(source))
            //     id = id || 'id';
            //     parentId = parentId || 'pid';
            //     children = children || 'children';
            //     return cloneData.filter(father => {
            //         let branchArr = cloneData.filter(child => father[id] == child[parentId]);
            //
            //         if (branchArr.length > 0){
            //             father[children] = branchArr
            //             father['isParent'] = true
            //         }else{
            //             father[children] = null
            //             father['isParent'] = false
            //         }
            //         // branchArr.length > 0 ? father[children] = branchArr : null;
            //         return father[parentId] == 0;        // 如果第一层不是parentId=0，请自行修改
            //     })
            // },
            buildTree: function (source, id, parentId, children) {
                let cloneData = JSON.parse(JSON.stringify(source))
                id = id || 'id';
                parentId = parentId || 'pid';
                children = children || 'children';
                const idMapping = cloneData.reduce((acc, el, i) => {
                    acc[el[id]] = i;
                    return acc;
                }, {});
                let root = [];
                cloneData.forEach(el => {
                    // 判断根节点
                    if (el[parentId] === null || el[parentId] === 0) {
                        root.push(el)
                        return;
                    }
                    if (!idMapping.hasOwnProperty(el[parentId])) {
                        root.push(el)
                        return;
                    }
                    // 用映射表找到父元素
                    const parentEl = cloneData[idMapping[el[parentId]]];
                    // 把当前元素添加到父元素的`children`数组中
                    parentEl[children] = [...(parentEl[children] || []), el];
                });
                return root
            },
            parseData: function (res) {
                if (res.code !== 0) {
                    return false
                }
                if (!res.data.hasOwnProperty('current_page') && !res.data.hasOwnProperty('last_page') && !res.data.hasOwnProperty('per_page')) {
                    return {
                        'code': res.code,
                        'msg': res.msg, //解析提示文本
                        'count': res.data.length, //解析数据长度
                        'data': res.data //解析数据列表
                    };
                }

                return {
                    'code': res.code,
                    'msg': res.msg, //解析提示文本
                    'count': res.data.total, //解析数据长度
                    'data': res.data.data //解析数据列表
                };
            },

            buildOptions: function (options) {
                options.init = options.init || init;
                options.modifyReload = common.parame(options.modifyReload, true);
                options.elem = options.elem || options.init.table_elem;
                options.id = options.id || options.init.table_render_id;
                options.layFilter = options.id + '_LayFilter';
                options.url = options.url || common.url(options.init.index_url);
                options.headers = common.headers();
                options.page = common.parame(options.page, true);
                options.search = common.parame(options.search, true);
                options.skin = options.skin || 'line';
                options.limit = options.limit || 15;
                options.limits = options.limits || [10, 15, 20, 25, 50, 100];
                options.cols = options.cols || [];
                options.defaultToolbar = (options.defaultToolbar === undefined && !options.search) ? ['filter', 'print', 'exports'] : ['filter', 'print', 'exports', {
                    title: '搜索',
                    layEvent: 'TABLE_SEARCH',
                    icon: 'layui-icon-search',
                    extend: 'data-table-id="' + options.id + '"'
                }];
                options.parseData = options.parseData || common.table.parseData

                // 判断是否为移动端
                if (common.checkMobile()) {
                    options.defaultToolbar = !options.search ? ['filter'] : ['filter', {
                        title: '搜索',
                        layEvent: 'TABLE_SEARCH',
                        icon: 'layui-icon-search',
                        extend: 'data-table-id="' + options.id + '"'
                    }];
                }

                // 判断元素对象是否有嵌套的
                options.cols = common.table.formatCols(options.cols, options.init);

                // 初始化表格lay-filter
                $(options.elem).attr('lay-filter', options.layFilter);

                // 初始化表格搜索
                if (options.search === true) {
                    common.table.renderSearch(options.cols, options.elem, options.id);
                }

                // 初始化表格左上方工具栏
                options.toolbar = options.toolbar || ['refresh', 'add', 'delete', 'export'];
                options.toolbar = common.table.renderToolbar(options.toolbar, options.elem, options.id, options.init);

                // 判断是否有操作列表权限
                options.cols = common.table.renderOperat(options.cols, options.elem);

                let done = options.done
                options.done = (res, curr, count, origin) => {
                    common.table.renderDoneInit(res, curr, count, origin, options.cols, options.elem, options.id)
                    typeof done === 'function' && done(res, curr, count, origin)
                }
                return options;
            },
            render: function (options) {
                options = common.table.buildOptions(options)
                // 初始化表格
                var newTable = table.render(options);

                // 监听表格搜索开关显示
                common.table.listenToolbar(options.layFilter, options.id);

                // 监听表格开关切换
                common.table.renderSwitch(options.cols, options.init, options.id, options.modifyReload);

                // 监听表格开关切换
                common.table.listenEdit(options.init, options.layFilter, options.id, options.modifyReload);

                // 监听表格操作栏下拉框
                // common.table.listenColToolbar(options.cols, options.init, options.id)

                return newTable;
            },
            // 表格渲染完成 初始化
            renderDoneInit: function (res, curr, count, origin, cols, elem, tableId) {
                cols = cols[0] || {};
                let dropdowns = $('[lay-table-id="' + tableId + '"] .layui-table-main').find('.table-col-action-more').children('div')
                let tableCache = table.cache[tableId]
                $.each(dropdowns, function (i, e) {
                    let node = $(e), index = node.data('index'), id = node.attr('id'), colData = tableCache[index]
                    let data = layui.table.cache[tableId][index]
                    if (cols.length > 0) {
                        $.each(cols, function (i, option) {
                            if (option.operat === undefined) {
                                return true;
                            }
                            $.each(option.operat, function (ii, item) {
                                if (typeof item === 'string') {
                                    if (item === 'more') {
                                        let aa = JSON.parse(JSON.stringify(option.moreOptions))

                                        let moreData = []
                                        $.each(aa.data || [], function (k, vv) {
                                            vv.field = vv.field || 'id'
                                            if (vv.hasOwnProperty('url')){
                                                vv.url = common.table.toolSpliceUrl(vv.url, vv.field, colData);
                                            }
                                            vv.title = vv.title || vv.text
                                            vv.text = vv.text || vv.title
                                            vv.method = vv.method || 'none'
                                            vv.action = vv.action || vv.auth
                                            let stat = true;
                                            if (option.operatWhere !== undefined && option.operatWhere[vv.action] && typeof option.operatWhere[vv.action] === 'function') {
                                                let r = option.operatWhere[vv.action](data)
                                                if (r !== undefined) {
                                                    stat = r;
                                                }
                                            }
                                            if (vv.auth !== undefined) {
                                                stat = common.checkAuth(vv.auth, elem)
                                            }
                                            if (stat) {
                                                moreData.push(vv)
                                            }
                                        })
                                        aa.data = moreData
                                        let args = Object.assign(
                                            {
                                                elem: e, // 绑定元素选择器,
                                                ready: function (elemPanel, elem) {
                                                    // 监听弹出层的打开
                                                    $('body div[lay-dropdown-id="' + this.id + '"]' + ' ul li').on('click', '[data-open]', function () {
                                                        common.openByNode($(this))
                                                    }).on('click', '[data-request]', function () {
                                                        common.requestByNode($(this))
                                                    });
                                                },
                                                templet: function (d) {
                                                    return common.table.buildMoreOperatHtml(JSON.parse(JSON.stringify(d)));
                                                }
                                            },
                                            aa
                                        )
                                        dropdown.render(args);
                                    }
                                } else {
                                }
                            })
                        });
                    }
                })
            },
            renderToolbar: function (data, elem, tableId, init) {
                data = data || [];
                if (!Array.isArray(data)) {
                    return;
                }
                var toolbarHtml = '';
                $.each(data, function (i, v) {
                    if (v === 'refresh') {
                        toolbarHtml += ' <button class="layui-btn layui-btn-sm layui-btn-primary" data-table-refresh="' + tableId + '"><i class="layui-icon layui-icon-refresh"></i> </button>\n';
                    } else if (v === 'add') {
                        if (common.checkAuth('add', elem)) {
                            toolbarHtml += '<button class="layui-btn layui-btn-sm layui-btn-normal" data-open="' + init.add_url + '" data-title="添加"><i class="layui-icon layui-icon-addition"></i> 添加</button>\n';
                        }
                    } else if (v === 'delete') {
                        if (common.checkAuth('delete', elem)) {
                            toolbarHtml += '<button class="layui-btn layui-btn-sm layui-btn-danger" data-url="' + init.delete_url + '" data-table-delete="' + tableId + '"><i class="layui-icon layui-icon-delete"></i> 删除</button>\n';
                        }
                    } else if (v === 'export') {
                        if (common.checkAuth('export', elem)) {
                            toolbarHtml += '<button class="layui-btn layui-btn-sm layui-btn-success easyadmin-export-btn" data-url="' + init.export_url + '" data-table-export="' + tableId + '"><i class="layui-icon layui-icon-export"></i> 导出</button>\n';
                        }
                    } else if (typeof v === "object") {
                        $.each(v, function (ii, vv) {
                            vv.class = vv.class || '';
                            vv.icon = vv.icon || '';
                            vv.auth = vv.auth || '';
                            vv.url = vv.url || '';
                            vv.method = vv.method || 'open';
                            vv.title = vv.title || vv.text;
                            vv.text = vv.text || vv.title;
                            vv.extend = vv.extend || '';
                            vv.checkbox = vv.checkbox || false;
                            vv.reload = vv.reload === undefined ? vv.reload || true : vv.reload; // 是否刷新本表格
                            if (common.checkAuth(vv.auth, elem)) {
                                toolbarHtml += common.table.buildToolbarHtml(vv, tableId);
                            }
                        });
                    }
                });
                return '<div>' + toolbarHtml + '</div>';
            },
            renderSearch: function (cols, elem, tableId) {
                // TODO 只初始化第一个table搜索字段，如果存在多个(绝少数需求)，得自己去扩展
                cols = cols[0] || {};
                var newCols = [];
                var formHtml = '';
                var xmSelectOptions = [];
                $.each(cols, function (i, d) {
                    d.field = d.field || false;
                    d.fieldAlias = common.parame(d.fieldAlias, d.field);
                    d.title = d.title || d.field || '';
                    d.selectList = d.selectList || {};
                    d.search = common.parame(d.search, false);
                    d.searchTip = d.searchTip || (d.search === 'xmSelect' ? '请选择' : '请输入') + d.title || '';
                    d.searchValue = d.searchValue || '';
                    d.searchOp = d.searchOp || '%*%';
                    d.timeType = d.timeType || 'datetime';
                    d.searchUrl = d.searchUrl || null; // xm 远程查询url get
                    d.parasData = d.parasData || null; // xm 远程查询url get
                    if (d.field !== false && d.search !== false) {
                        switch (d.search) {
                            case true:
                                formHtml += '\t<div class="layui-form-item layui-inline">\n' +
                                    '<label class="layui-form-label">' + d.title + '</label>\n' +
                                    '<div class="layui-input-inline">\n' +
                                    '<input id="c-' + d.fieldAlias + '" name="' + d.fieldAlias + '" data-search-op="' + d.searchOp + '" value="' + d.searchValue + '" placeholder="' + d.searchTip + '" class="layui-input">\n' +
                                    '</div>\n' +
                                    '</div>';
                                break;
                            case  'select':
                                d.searchOp = '=';
                                var selectHtml = '';
                                $.each(d.selectList, function (sI, sV) {
                                    var selected = '';
                                    if (sI === d.searchValue) {
                                        selected = 'selected=""';
                                    }
                                    selectHtml += '<option value="' + sI + '" ' + selected + '>' + sV + '</option>/n';
                                });
                                formHtml += '\t<div class="layui-form-item layui-inline">\n' +
                                    '<label class="layui-form-label">' + d.title + '</label>\n' +
                                    '<div class="layui-input-inline">\n' +
                                    '<select class="layui-select" ' + (d.laySearch ? 'lay-search' : '') + ' id="c-' + d.fieldAlias + '" name="' + d.fieldAlias + '"  data-search-op="' + d.searchOp + '" >\n' +
                                    '<option value="">全部</option> \n' +
                                    selectHtml +
                                    '</select>\n' +
                                    '</div>\n' +
                                    '</div>';
                                break;
                            case 'xmSelect':
                                d.searchOp = '=';
                                formHtml += '\t<div class="layui-form-item layui-inline">\n' +
                                    '<label class="layui-form-label">' + d.title + '</label>\n' +
                                    '<div class="layui-input-inline">\n' +
                                    '<select class="layui-select" ' + (d.laySearch ? 'lay-search' : '') + ' id="c-' + d.fieldAlias + '" name="' + d.fieldAlias + '"  data-search-op="' + d.searchOp + '" >\n' +
                                    '<option value="">全部</option> \n' +
                                    selectHtml +
                                    '</select>\n' +
                                    '</div>\n' +
                                    '</div>';
                                xmSelectOptions.push({
                                    el: '#c-' + d.fieldAlias,
                                    name: d.fieldAlias,
                                    data: d.selectList,
                                    initValue: d.searchValue,
                                    url: d.searchUrl,
                                    parasData: d.parasData
                                })

                                // d.searchOp = 'in';
                                // formHtml += '\t<div class="layui-form-item layui-inline">\n' +
                                //     '<label class="layui-form-label">' + d.title + '</label>\n' +
                                //     '<div class="layui-input-inline">\n' +
                                //     '<div id="c-' + d.fieldAlias + '" data-search-op="' + d.searchOp + '"></div>\n' +
                                //     '</div>\n' +
                                //     '</div>';
                                // var data = [];
                                // $.each(d.selectList, function (sI, sV) {
                                //     data.push({name: sV, value: sI});
                                // })
                                // xmSelectOptions.push({
                                //     el: '#c-' + d.fieldAlias,
                                //     name: d.fieldAlias,
                                //     data: data,
                                //     initValue: d.searchValue.split(','),
                                //     tips: d.searchTip,
                                //     // filterable: d.laySearch === true,
                                //     size: 'small',
                                //     url: d.searchUrl,
                                //     parasData: d.parasData
                                // })
                                break;
                            case 'range':
                                d.searchOp = 'range';
                                formHtml += '\t<div class="layui-form-item layui-inline">\n' +
                                    '<label class="layui-form-label">' + d.title + '</label>\n' +
                                    '<div class="layui-input-inline">\n' +
                                    '<input id="c-' + d.fieldAlias + '" name="' + d.fieldAlias + '"  data-search-op="' + d.searchOp + '"  value="' + d.searchValue + '" placeholder="' + d.searchTip + '" class="layui-input">\n' +
                                    '</div>\n' +
                                    '</div>';
                                break;
                            case 'time':
                                d.searchOp = '=';
                                formHtml += '\t<div class="layui-form-item layui-inline">\n' +
                                    '<label class="layui-form-label">' + d.title + '</label>\n' +
                                    '<div class="layui-input-inline">\n' +
                                    '<input id="c-' + d.fieldAlias + '" name="' + d.fieldAlias + '"  data-search-op="' + d.searchOp + '"  value="' + d.searchValue + '" placeholder="' + d.searchTip + '" class="layui-input">\n' +
                                    '</div>\n' +
                                    '</div>';
                                break;
                        }
                        newCols.push(d);
                    }
                });
                if (formHtml !== '') {

                    $(elem).before('<fieldset id="searchFieldset_' + tableId + '" class="table-search-fieldset">\n' +
                        '<legend>条件搜索</legend>\n' +
                        '<form class="layui-form layui-form-pane form-search" lay-filter="' + tableId + '">\n' +
                        formHtml +
                        '<div class="layui-form-item layui-inline table-search-btn">\n' +
                        '<button type="submit" class="layui-btn layui-btn-normal" data-type="tableSearch" data-table="' + tableId + '" lay-submit lay-filter="' + tableId + '_filter"> 搜 索</button>\n' +
                        '<button type="reset" class="layui-btn layui-btn-primary" data-table-reset="' + tableId + '"> 重 置 </button>\n' +
                        ' </div>' +
                        '</form>' +
                        '</fieldset>');

                    common.table.listenTableSearch(tableId);

                    // 初始化form表单
                    form.render();
                    $.each(newCols, function (ncI, ncV) {
                        if (ncV.search === 'range') {
                            laydate.render({range: true, type: ncV.timeType, elem: '[name="' + ncV.fieldAlias + '"]'});
                        }
                        if (ncV.search === 'time') {
                            laydate.render({type: ncV.timeType, elem: '[name="' + ncV.fieldAlias + '"]'});
                        }
                    });
                    if (!common.empty(xmSelectOptions)) {
                        layui.use('xmSelect', () => {
                            $.each(xmSelectOptions, function (xmI, xmV) {
                                let data = xmV.data
                                if (xmV.url) {
                                    common.request.get(xmV.url, (res) => {
                                        data = res.data
                                        if (typeof xmV.parasData === 'function') {
                                            data = xmV.parasData(res)
                                        }
                                        let selectHtml = '';
                                        $.each(data, function (sI, sV) {
                                            var selected = '';
                                            // initValue 为空表示"全部"，不应匹配任何选项（避免 0 == '' 误选中 value=0 的项）
                                            if (xmV.initValue !== '' && sV.value == xmV.initValue) {
                                                selected = 'selected=""';
                                            }
                                            selectHtml += '<option value="' + sV.value + '" ' + selected + '>' + sV.name + '</option>/n'
                                        })
                                        $(xmV.el).append(selectHtml)
                                        layui.form.render('select')
                                    })
                                } else {
                                    let selectHtml = '';
                                    $.each(xmV.data, function (sI, sV) {
                                        var selected = '';
                                        if (sI === xmV.initValue) {
                                            selected = 'selected=""';
                                        }
                                        selectHtml += '<option value="' + sI + '" ' + selected + '>' + sV + '</option>/n';
                                    });
                                    $(xmV.el).append(selectHtml)
                                    layui.form.render('select')
                                }
                            })
                        })
                    }
                }
            },
            renderSwitch: function (cols, tableInit, tableId, modifyReload) {
                tableInit.modify_url = tableInit.modify_url || false;
                cols = cols[0] || {};
                tableId = tableId || init.table_render_id;
                if (cols.length > 0) {
                    $.each(cols, function (i, v) {
                        v.filter = v.filter || false;
                        if (v.filter !== false && tableInit.modify_url !== false) {
                            common.table.listenSwitch({
                                filter: v.filter,
                                url: tableInit.modify_url,
                                tableId: tableId,
                                modifyReload: modifyReload
                            });
                        }
                    });
                }
            },
            renderOperat(data, elem) {
                for (dk in data) {
                    var col = data[dk];
                    var operat = col[col.length - 1].operat;
                    if (operat !== undefined) {
                        var check = false;
                        for (key in operat) {
                            var item = operat[key];
                            if (typeof item === 'string') {
                                if (common.checkAuth(item, elem)) {
                                    check = true;
                                    break;
                                }
                            } else {
                                for (k in item) {
                                    var v = item[k];
                                    if (v.auth !== undefined && common.checkAuth(v.auth, elem)) {
                                        check = true;
                                        break;
                                    }
                                }
                            }
                        }
                        if (!check) {
                            data[dk].pop()
                        }
                    }
                }
                return data;
            },
            buildToolbarHtml: function (toolbar, tableId) {
                var html = '';
                toolbar.class = toolbar.class || '';
                toolbar.icon = toolbar.icon || '';
                toolbar.auth = toolbar.auth || '';
                toolbar.url = toolbar.url || '';
                toolbar.extend = toolbar.extend || '';
                toolbar.method = toolbar.method || 'open';
                toolbar.field = toolbar.field || 'id';
                toolbar.title = toolbar.title || toolbar.text;
                toolbar.text = toolbar.text || toolbar.title;
                toolbar.checkbox = toolbar.checkbox || false;
                toolbar.reload = toolbar.reload === undefined ? toolbar.reload || true : toolbar.reload; // 是否刷新本表格

                var formatToolbar = toolbar;
                formatToolbar.icon = formatToolbar.icon !== '' ? '<i class="' + formatToolbar.icon + '"></i> ' : '';
                formatToolbar.class = formatToolbar.class !== '' ? 'class="' + formatToolbar.class + '" ' : '';
                if (toolbar.method === 'open') {
                    formatToolbar.method = formatToolbar.method !== '' ? 'data-open="' + formatToolbar.url + '" data-title="' + formatToolbar.title + '" ' : '';
                } else if (toolbar.method === 'none') { // 常用于与extend配合，自定义监听按钮
                    formatToolbar.method = '';
                } else {
                    formatToolbar.method = formatToolbar.method !== '' ?
                        'data-request="' + formatToolbar.url + '" data-title="' + formatToolbar.title + '" '
                        + 'data-method="' + formatToolbar.method + '" '
                        : '';
                }
                formatToolbar.checkbox = toolbar.checkbox ? ' data-checkbox="true" ' : '';
                formatToolbar.reload = toolbar.reload ? ' data-reload="true" ' : ' data-reload="false" ';
                formatToolbar.tableId = tableId !== undefined ? ' data-table="' + tableId + '" ' : '';
                html = '<button ' + formatToolbar.class + formatToolbar.method + formatToolbar.extend + formatToolbar.checkbox + formatToolbar.reload + formatToolbar.tableId + '>' + formatToolbar.icon + formatToolbar.text + '</button>';
                return html;
            },
            buildOperatHtml: function (operat) {
                var html = '';
                operat.class = operat.class || '';
                operat.icon = operat.icon || '';
                operat.auth = operat.auth || '';
                operat.url = operat.url || '';
                operat.extend = operat.extend || '';
                operat.method = operat.method || 'open';
                operat.field = operat.field || 'id';
                operat.title = operat.title || operat.text;
                operat.text = operat.text || operat.title;

                var formatOperat = operat;
                formatOperat.icon = formatOperat.icon !== '' ? '<i class="' + formatOperat.icon + '"></i> ' : '';
                formatOperat.class = formatOperat.class !== '' ? 'class="' + formatOperat.class + '" ' : '';
                if (operat.method === 'open') {
                    formatOperat.method = formatOperat.method !== '' ? 'data-open="' + formatOperat.url + '" data-title="' + formatOperat.title + '" ' : '';
                } else if (operat.method === 'none') { // 常用于与extend配合，自定义监听按钮
                    formatOperat.method = '';
                } else {
                    formatOperat.method = formatOperat.method !== '' ? 'data-request="' + formatOperat.url + '" data-title="' + formatOperat.title + '" ' : '';
                }
                html = '<a ' + formatOperat.class + formatOperat.method + formatOperat.extend + '>' + formatOperat.icon + formatOperat.text + '</a>';

                return html;
            },
            buildMoreOperatHtml: function (operat) {
                var html = '';
                operat.class = operat.class || '';
                operat.icon = operat.icon || '';
                operat.auth = operat.auth || '';
                operat.url = operat.url || '';
                operat.extend = operat.extend || '';
                operat.method = operat.method || 'open';
                operat.field = operat.field || 'id';
                operat.title = operat.title || operat.text;
                operat.text = operat.text || operat.title;

                var formatOperat = operat;
                formatOperat.icon = formatOperat.icon !== '' ? '<i class="' + formatOperat.icon + '"></i> ' : '';
                formatOperat.class = formatOperat.class !== '' ? 'class="' + formatOperat.class + '" ' : '';
                if (operat.method === 'open') {
                    formatOperat.method = formatOperat.method !== '' ? 'data-open="' + formatOperat.url + '" data-title="' + formatOperat.title + '" ' : '';
                } else if (operat.method === 'none') { // 常用于与extend配合，自定义监听按钮
                    formatOperat.method = '';
                } else {
                    formatOperat.method = formatOperat.method !== '' ? 'data-request="' + formatOperat.url + '" data-title="' + formatOperat.title + '" ' : '';
                }
                html = '<a ' + formatOperat.class + formatOperat.method + formatOperat.extend + '>' + formatOperat.icon + formatOperat.text + '</a>';

                return html;
            },
            toolSpliceUrl(url, field, data) {
                url = url.indexOf("?") !== -1 ? url + '&' + field + '=' + data[field] : url + '?' + field + '=' + data[field];
                return url;
            },
            formatCols: function (cols, init) {
                for (i in cols) {
                    var col = cols[i];
                    for (index in col) {
                        var val = col[index];

                        // 判断是否包含初始化数据
                        if (val.init === undefined) {
                            cols[i][index]['init'] = init;
                        }

                        // 格式化列操作栏
                        if (val.templet === common.table.tool && val.operat === undefined) {
                            cols[i][index]['operat'] = ['edit', 'delete'];
                        }

                        // 判断是否包含开关组件
                        if (val.templet === common.table.switch && val.filter === undefined) {
                            cols[i][index]['filter'] = val.field;
                        }

                        // 判断是否含有搜索下拉列表
                        if (val.selectList !== undefined && val.search === undefined) {
                            cols[i][index]['search'] = 'select';
                        }

                        // 判断是否初始化对齐方式
                        if (val.align === undefined) {
                            cols[i][index]['align'] = 'left';
                        }

                        // 部分字段开启排序
                        var sortDefaultFields = ['id', 'sort'];
                        if (val.sort === undefined && sortDefaultFields.indexOf(val.field) >= 0) {
                            cols[i][index]['sort'] = true;
                        }

                        // 初始化图片高度
                        if (val.templet === common.table.image && val.imageHeight === undefined) {
                            cols[i][index]['imageHeight'] = 40;
                        }

                        // 判断是否多层对象
                        if (val.field !== undefined && val.field !== false) {
                            if(val.field.split(".").length > 1){
                                if (val.templet === undefined) {
                                    cols[i][index]['templet'] = common.table.value;
                                }
                            }
                        }

                        // 判断是否列表数据转换
                        if (val.selectList !== undefined && val.templet === undefined) {
                            cols[i][index]['templet'] = common.table.list;
                        }

                    }
                }
                return cols;
            },
            tool: function (data, option) {
                if (option === undefined) {
                    option = data.LAY_COL
                }
                option.operat = option.operat || ['edit', 'delete'];
                var elem = option.init.table_elem || init.table_elem;
                var html = '';
                $.each(option.operat, function (i, item) {
                    if (typeof item === 'string') {
                        let stat = true;
                        if (option.operatWhere !== undefined && option.operatWhere[item] && typeof option.operatWhere[item] === 'function') {
                            let r = option.operatWhere[item](data)
                            if (r !== undefined) {
                                stat = r
                            }
                        }
                        switch (item) {
                            case 'edit':
                                var operat = {
                                    class: 'layui-btn layui-btn-success layui-btn-xs',
                                    method: 'open',
                                    field: 'id',
                                    icon: '',
                                    text: '编辑',
                                    title: '编辑信息',
                                    auth: 'edit',
                                    url: option.init.edit_url,
                                    extend: "",
                                    action: 'edit'
                                };
                                operat.url = common.table.toolSpliceUrl(operat.url, operat.field, data);
                                if (common.checkAuth(operat.auth, elem) && stat) {
                                    html += common.table.buildOperatHtml(operat);
                                }
                                break;
                            case 'delete':
                                var operat = {
                                    class: 'layui-btn layui-btn-danger layui-btn-xs',
                                    method: 'get',
                                    field: 'id',
                                    icon: '',
                                    text: '删除',
                                    title: '确定删除？',
                                    auth: 'delete',
                                    url: option.init.delete_url,
                                    extend: "",
                                    action: 'delete'
                                };
                                operat.url = common.table.toolSpliceUrl(operat.url, operat.field, data);
                                if (common.checkAuth(operat.auth, elem) && stat) {
                                    html += common.table.buildOperatHtml(operat);
                                }
                                break;
                            case 'more':
                                var operat = {
                                    class: 'layui-btn layui-btn-normal layui-btn-xs table-col-action-more',
                                    method: 'none',
                                    icon: '',
                                    text: `<div data-index="${data.LAY_INDEX}" lay-filter="dropdown${data.LAY_INDEX}" id="dropdown${data.LAY_INDEX}"">更多<i class="layui-icon layui-icon-down"></i></div>`,
                                    title: '',
                                    auth: true,
                                    url: '',
                                    extend: "",
                                    action: 'more'
                                };
                                if (common.checkAuth(operat.auth, elem)) {
                                    html += common.table.buildOperatHtml(operat);
                                }
                                break;
                            case 'br':
                                html += '<br>';
                                break;
                        }

                    } else if (typeof item === 'object') {
                        $.each(item, function (i, operat) {
                            operat.class = operat.class || '';
                            operat.icon = operat.icon || '';
                            operat.auth = operat.auth || '';
                            operat.url = operat.url || '';
                            operat.method = operat.method || 'open';
                            operat.field = operat.field || 'id';
                            operat.title = operat.title || operat.text;
                            operat.text = operat.text || operat.title;
                            operat.extend = operat.extend || '';
                            operat.action = operat.action || operat.auth;

                            // 自定义表格opreat按钮的弹窗标题风格，extra是表格里的欲加入标题中的字段
                            operat.extra = operat.extra || '';
                            if (data[operat.extra] !== undefined) {
                                operat.title = data[operat.extra] + ' - ' + operat.title;
                            }

                            operat.url = common.table.toolSpliceUrl(operat.url, operat.field, data);

                            let stat = true;
                            if (option.operatWhere !== undefined && option.operatWhere[operat.action] && typeof option.operatWhere[operat.action] === 'function') {
                                let r = option.operatWhere[operat.action](data)
                                if (r !== undefined) {
                                    stat = r
                                }
                            }

                            if (common.checkAuth(operat.auth, elem) && stat) {
                                html += common.table.buildOperatHtml(operat);
                            }
                        });
                    }
                });
                return html;
            },
            list: function (data, option) {
                if (option === undefined) {
                    option = data.LAY_COL
                }
                option.selectList = option.selectList || {};
                var field = option.field;
                try {
                    var value = eval("data." + field);
                } catch (e) {
                    var value = undefined;
                }
                if (option.selectList[value] === undefined || option.selectList[value] === '' || option.selectList[value] === null) {
                    return value;
                } else {
                    return option.selectList[value];
                }
            },
            image: function (data, option) {
                if (option === undefined) {
                    option = data.LAY_COL
                }
                option.imageWidth = option.imageWidth || 200;
                option.imageHeight = option.imageHeight || 40;
                option.imageSplit = option.imageSplit || '|';
                option.imageJoin = option.imageJoin || '<br>';
                option.title = option.title || option.field;
                var field = option.field,
                    title = data[option.title];
                try {
                    var value = eval("data." + field);
                } catch (e) {
                    var value = undefined;
                }
                if (value === undefined || value === null || value === '') {
                    return '';
                } else {
                    var values = value.split(option.imageSplit),
                        valuesHtml = [];
                    values.forEach((value, index) => {
                        valuesHtml.push('<img style="max-width: ' + option.imageWidth + 'px; max-height: ' + option.imageHeight + 'px;" src="' + value + '?x-oss-process=image/resize,h_' + option.imageHeight + '" data-image="' + title + '">');
                    });
                    return valuesHtml.join(option.imageJoin);
                }
            },
            url: function (data, option) {
                if (option === undefined) {
                    option = data.LAY_COL
                }
                var field = option.field;
                try {
                    var value = eval("data." + field);
                } catch (e) {
                    var value = undefined;
                }
                return '<a class="layuimini-table-url" href="' + value + '" target="_blank" class="label bg-green">' + value + '</a>';
            },
            switch: function (data, option) {
                if (option === undefined) {
                    option = data.LAY_COL
                }
                var field = option.field;
                option.filter = option.filter || option.field || null;
                option.checked = option.checked || 1;
                option.tips = option.tips || '开|关';
                try {
                    var value = eval("data." + field);
                } catch (e) {
                    var value = undefined;
                }
                var checked = value === option.checked ? 'checked' : '';
                return laytpl('<input type="checkbox" name="' + option.field + '" value="' + data.id + '" lay-skin="switch" lay-text="' + option.tips + '" lay-filter="' + option.filter + '" ' + checked + ' >').render(data);
            },
            price: function (data, option) {
                if (option === undefined) {
                    option = data.LAY_COL
                }
                var field = option.field;
                try {
                    var value = eval("data." + field);
                } catch (e) {
                    var value = undefined;
                }
                return '<span>￥' + value + '</span>';
            },
            percent: function (data, option) {
                if (option === undefined) {
                    option = data.LAY_COL
                }
                var field = option.field;
                try {
                    var value = eval("data." + field);
                } catch (e) {
                    var value = undefined;
                }
                return '<span>' + value + '%</span>';
            },
            icon: function (data, option) {
                if (option === undefined) {
                    option = data.LAY_COL
                }
                var field = option.field;
                try {
                    var value = eval("data." + field);
                } catch (e) {
                    var value = undefined;
                }
                return '<i class="' + value + '"></i>';
            },
            text: function (data, option) {
                if (option === undefined) {
                    option = data.LAY_COL
                }
                var field = option.field;
                try {
                    var value = eval("data." + field);
                } catch (e) {
                    var value = undefined;
                }
                return '<span class="line-limit-length">' + value + '</span>';
            },
            value: function (data, option) {
                if (option === undefined) {
                    option = data.LAY_COL
                }
                var field = option.field;
                try {
                    var value = eval("data." + field);
                } catch (e) {
                    var value = undefined;
                }
                return '<span>' + value + '</span>';
            },
            //时间戳转日期
            date: function (data, option) {
                if (option === undefined) {
                    option = data.LAY_COL
                }
                var field = option.field, value = '';
                try {
                    value = eval("data." + field);
                } catch (e) {
                }
                if (!common.empty(value)) {
                    value = value.toString();
                    // 兼容秒级(10位)与毫秒级(13位)时间戳
                    if (value.length === 10) {
                        value = value * 1000;
                    }
                    // 超过13位(微秒等)截断到毫秒
                    if (value.length > 13) {
                        value = value.substr(0, 13);
                    }
                    value = util.toDateString(parseInt(value, 10), option.format || 'yyyy-MM-dd HH:mm:ss');
                }
                return '<span>' + value + '</span>';
            },
            listenTableSearch: function (tableId) {
                form.on('submit(' + tableId + '_filter)', function (data) {
                    var dataField = data.field;
                    var formatFilter = {},
                        formatOp = {};
                    $.each(dataField, function (key, val) {
                        if (val !== '') {
                            formatFilter[key] = val;
                            var op = $('#c-' + key).attr('data-search-op');
                            op = op || '%*%';
                            formatOp[key] = op;
                        }
                    });
                    table.reload(tableId, {
                        page: {
                            curr: 1
                        }
                        , where: {
                            filter: JSON.stringify(formatFilter),
                            op: JSON.stringify(formatOp)
                        }
                    }, 'data');
                    return false;
                });
            },
            listenSwitch: function (option, ok) {
                option.filter = option.filter || '';
                option.url = option.url || '';
                option.field = option.field || option.filter || '';
                option.tableId = option.tableId || init.table_render_id;
                option.modifyReload = option.modifyReload || false;
                form.on('switch(' + option.filter + ')', function (obj) {
                    var checked = obj.elem.checked ? 1 : 0;
                    if (typeof ok === 'function') {
                        return ok({
                            id: obj.value,
                            checked: checked,
                        });
                    } else {
                        var data = {
                            id: obj.value,
                            field: option.field,
                            value: checked,
                        };
                        common.request.post({
                            url: option.url,
                            prefix: true,
                            data: data,
                        }, function (res) {
                            if (option.modifyReload) {
                                table.reload(option.tableId);
                            }
                        }, function (res) {
                            common.msg.error(res.msg, function () {
                                table.reload(option.tableId);
                            });
                        }, function () {
                            table.reload(option.tableId);
                        });
                    }
                });
            },
            listenToolbar: function (layFilter, tableId) {
                table.on('toolbar(' + layFilter + ')', function (obj) {
                    // 搜索表单的显示
                    switch (obj.event) {
                        case 'TABLE_SEARCH':
                            var searchFieldsetId = 'searchFieldset_' + tableId;
                            var _that = $("#" + searchFieldsetId);
                            if (_that.hasClass("layui-hide")) {
                                _that.removeClass('layui-hide');
                            } else {
                                _that.addClass('layui-hide');
                            }
                            break;
                    }
                });
            },
            listenEdit: function (tableInit, layFilter, tableId, modifyReload) {
                tableInit.modify_url = tableInit.modify_url || false;
                tableId = tableId || init.table_render_id;
                if (tableInit.modify_url !== false) {
                    table.on('edit(' + layFilter + ')', function (obj) {
                        var value = obj.value,
                            data = obj.data,
                            id = data.id,
                            field = obj.field;
                        var _data = {
                            id: id,
                            field: field,
                            value: value,
                        };
                        common.request.post({
                            url: tableInit.modify_url,
                            prefix: true,
                            data: _data,
                        }, function (res) {
                            if (modifyReload) {
                                table.reload(tableId);
                            }
                        }, function (res) {
                            common.msg.error(res.msg, function () {
                                table.reload(tableId);
                            });
                        }, function () {
                            table.reload(tableId);
                        });
                    });
                }
            },
        },
        checkMobile: function () {
            var userAgentInfo = navigator.userAgent;
            var mobileAgents = ["Android", "iPhone", "SymbianOS", "Windows Phone", "iPad", "iPod"];
            var mobile_flag = false;
            //根据userAgent判断是否是手机
            for (var v = 0; v < mobileAgents.length; v++) {
                if (userAgentInfo.indexOf(mobileAgents[v]) > 0) {
                    mobile_flag = true;
                    break;
                }
            }
            var screen_width = window.screen.width;
            var screen_height = window.screen.height;
            //根据屏幕分辨率判断是否是手机
            if (screen_width < 600 && screen_height < 800) {
                mobile_flag = true;
            }
            return mobile_flag;
        },
        open: function (title, url, width, height, isResize, shadeClose = false) {
            isResize = isResize === undefined ? true : isResize;
            var index = layer.open({
                title: title,
                type: 2,
                area: [width, height],
                content: url,
                maxmin: true,
                moveOut: true,
                shadeClose: shadeClose,
                success: function (layero, index) {
                    var body = layer.getChildFrame('body', index);
                    if (body.length > 0) {
                        $.each(body, function (i, v) {

                            // // todo 优化弹出层背景色修改
                            // $(v).before('<style>\n' +
                            //     'html, body {\n' +
                            //     '    background: #ffffff;\n' +
                            //     '}\n' +
                            //     '</style>');
                        });
                    }
                },
                end: function () {
                    index = null
                }
            });
            if (common.checkMobile() || width === undefined || height === undefined) {
                layer.full(index);
            }
            if (isResize) {
                $(window).on("resize", function () {
                    index && layer.full(index);
                })
            }
        },
        openByNode: function (elem) {
            var clienWidth = elem.attr('data-width'),
                clientHeight = elem.attr('data-height'),
                dataFull = elem.attr('data-full'),
                checkbox = elem.attr('data-checkbox'),
                url = elem.attr('data-open'),
                external = elem.attr('data-external') || false,
                tableId = elem.attr('data-table');

            if (checkbox === 'true') {
                tableId = tableId || init.table_render_id;
                var checkStatus = table.checkStatus(tableId),
                    data = checkStatus.data;
                if (data.length <= 0) {
                    common.msg.error('请勾选需要操作的数据');
                    return false;
                }
                var ids = [];
                $.each(data, function (i, v) {
                    ids.push(v.id);
                });
                if (url.indexOf("?") === -1) {
                    url += '?id=' + ids.join(',');
                } else {
                    url += '&id=' + ids.join(',');
                }
            }

            if (clienWidth === undefined || clientHeight === undefined) {
                var width = document.body.clientWidth,
                    height = document.body.clientHeight;
                if (width >= 800 && height >= 600) {
                    clienWidth = '800px';
                    clientHeight = '600px';
                } else {
                    clienWidth = '100%';
                    clientHeight = '100%';
                }
            }
            if (dataFull === 'true') {
                clienWidth = '100%';
                clientHeight = '100%';
            }

            common.open(
                elem.attr('data-title'),
                external ? url : common.url(url),
                clienWidth,
                clientHeight,
            );
        },
        requestByNode: function (elem) {
            var title = elem.attr('data-title'),
                url = elem.attr('data-request'),
                tableId = elem.attr('data-table'),
                addons = elem.attr('data-addons'),
                checkbox = elem.attr('data-checkbox'),
                direct = elem.attr('data-direct'),
                method = elem.attr('data-method'),
                reload = elem.attr('data-reload') || true,
                field = elem.attr('data-field') || 'id';

            title = title || '确定进行该操作？';

            if (direct === 'true') {
                common.msg.confirm(title, function () {
                    window.location.href = url;
                });
                return false;
            }

            var postData = {};
            if (checkbox === 'true') {
                tableId = tableId || init.table_render_id;
                var checkStatus = table.checkStatus(tableId),
                    data = checkStatus.data;
                if (data.length <= 0) {
                    common.msg.error('请勾选需要操作的数据');
                    return false;
                }
                var ids = [];
                $.each(data, function (i, v) {
                    ids.push(v[field]);
                });
                postData[field] = ids;
            }

            if (addons !== true && addons !== 'true') {
                url = common.url(url);
            }
            tableId = tableId || init.table_render_id;
            common.msg.confirm(title, function () {
                switch (method) {
                    case 'get':
                        common.request.get({
                            url: url,
                            // data: postData,
                        }, function (res) {
                            common.msg.success(res.msg, function () {
                                if (reload) {
                                    table.reload(tableId);
                                }
                            });
                        })
                        break;
                    default:
                        common.request.post({
                            url: url,
                            data: postData,
                        }, function (res) {
                            common.msg.success(res.msg, function () {
                                if (reload) {
                                    table.reload(tableId);
                                }
                            });
                        })
                }
            });
        },
        listen: function (preposeCallback, ok, no, ex) {
            // 监听表单是否为必填项
            common.api.formRequired();

            // 监听表单提交事件
            common.api.formSubmit(preposeCallback, ok, no, ex);

            // // 初始化图片显示以及监听上传事件
            // admin.api.upload();

            // 监听富文本初始化
            common.api.editor();

            // 监听下拉选择生成
            common.api.select();

            // 监听时间控件生成
            common.api.date();

            // 初始化layui表单
            form.render();

            // 监听弹出层的打开
            $('body').on('click', '[data-open]', function () {
                common.openByNode($(this))
            });

            // 放大图片
            $('body').on('click', '[data-image]', function () {
                var title = $(this).attr('data-image'),
                    src = $(this).attr('src'),
                    alt = $(this).attr('alt');
                let srcArr = src.split("?");
                var thumb = srcArr[0];
                var photos = {
                    "title": title,
                    "id": Math.random(),
                    "data": [
                        {
                            "alt": alt,
                            "pid": Math.random(),
                            "src": thumb,
                            "thumb": src
                        }
                    ]
                };
                layer.photos({
                    photos: photos,
                    anim: 5,
                    footer: false
                });
                return false;
            });

            // 放大一组图片
            $('body').on('click', '[data-images]', function () {
                var title = $(this).attr('data-images'),
                    // 从当前元素向上找layuimini-upload-show找到第一个后停止, 再找其所有子元素li
                    doms = $(this).closest(".layuimini-upload-show").children("li"),
                    // 被点击的图片地址
                    now_src = $(this).attr('src'),
                    alt = $(this).attr('alt'),
                    data = [];
                $.each(doms, function (key, value) {
                    var src = $(value).find('img').attr('src');
                    if (src != now_src) {
                        // 压入其他图片地址
                        data.push({
                            "alt": alt,
                            "pid": Math.random(),
                            "src": src,
                            "thumb": src
                        });
                    } else {
                        // 把当前图片插入到头部
                        data.unshift({
                            "alt": alt,
                            "pid": Math.random(),
                            "src": now_src,
                            "thumb": now_src
                        });
                    }
                });
                var photos = {
                    "title": title,
                    "id": Math.random(),
                    "data": data,
                };
                layer.photos({
                    photos: photos,
                    anim: 5
                });
                return false;
            });

            // 监听动态表格刷新
            $('body').on('click', '[data-table-refresh]', function () {
                var tableId = $(this).attr('data-table-refresh');
                if (tableId === undefined || tableId === '' || tableId == null) {
                    tableId = init.table_render_id;
                }
                table.reload(tableId);
            });

            // 监听搜索表格重置
            $('body').on('click', '[data-table-reset]', function () {
                var tableId = $(this).attr('data-table-reset');
                if (tableId === undefined || tableId === '' || tableId == null) {
                    tableId = init.table_render_id;
                }
                table.reload(tableId, {
                    page: {
                        curr: 1
                    }
                    , where: {
                        filter: '{}',
                        op: '{}'
                    }
                }, 'data');
            });

            // 监听请求
            $('body').on('click', '[data-request]', function () {
                common.requestByNode($(this))
                return false;
            });

            // excel导出
            $('body').on('click', '[data-table-export]', function () {
                var tableId = $(this).attr('data-table-export') || init.table_render_id,
                    url = common.url($(this).attr('data-url')),
                    formatFilter = {},
                    formatOp = {};
                $.each(form.val(tableId), function (key, val) {
                    if (val !== '') {
                        formatFilter[key] = val;
                        var op = $('[id=\'c-' + key + '\']').attr('data-search-op');
                        op = op || '%*%';
                        formatOp[key] = op;
                    }
                });
                var index = common.msg.confirm('根据查询进行导出，确定导出？', function () {
                    window.location = url + (url.indexOf('?') !== -1 ? '&' : '?') + 'filter=' + JSON.stringify(formatFilter) + '&op=' + JSON.stringify(formatOp);
                    layer.close(index);
                });
            });

            // 数据表格多删除
            $('body').on('click', '[data-table-delete]', function () {
                var tableId = $(this).attr('data-table-delete'),
                    url = $(this).attr('data-url');
                tableId = tableId || init.table_render_id;
                url = url !== undefined ? common.url(url) : window.location.href;
                var checkStatus = table.checkStatus(tableId),
                    data = checkStatus.data;
                if (data.length <= 0) {
                    common.msg.error('请勾选需要删除的数据');
                    return false;
                }
                var ids = [];
                $.each(data, function (i, v) {
                    ids.push(v.id);
                });
                common.msg.confirm('确定删除？', function () {
                    common.request.post({
                        url: url,
                        data: {
                            id: ids
                        },
                    }, function (res) {
                        common.msg.success(res.msg, function () {
                            table.reload(tableId);
                        });
                    });
                });
                return false;
            });
        },
        form: {
            linkDisplay: {
                render: function (options) {
                    options.filter = options.filter || undefined // 表单filter
                    options.node = options.node || [] // 监听的节点filter
                    if (common.empty(options.filter)) {
                        throw Error('filter is empty.');
                    }
                    this.init(options)
                },
                init: function (options) {
                    let that = this, parent = layui.$('[lay-filter="' + options.filter + '"]')
                    let nodes = parent.find('[data-linkDisplay]')
                    let onList = {}
                    nodes.each((i, item) => {
                        let node = $(item),
                            type = node.attr('type') || node.data('type'),
                            name = node.attr('lay-filter') || node.attr('name')

                        if (type === undefined) {
                            // 判断是否是tab
                            if (node.hasClass('layui-tab')) {
                                type = 'tab'
                            }
                        }
                        onList[name] = type
                    })

                    that.setFormValue(options.filter)

                    // 初始化节点显示
                    for (const name in onList) {
                        that.on(onList[name], name, options.filter)
                        let from = this.getFormValue(options.filter);
                        if (from[name] !== undefined) {
                            let val = from[name]
                            parent.find('[data-linkDisplay]' + '[value="' + val + '"]').each((i, e) => {
                                that.instance(e, val, options.filter)
                            })
                        }
                    }
                },
                on: function (type, name, filter) {
                    let that = this
                    switch (type) {
                        case 'tab':
                            let parent = $('[lay-filter="' + filter + '"]')
                            let tabCon = parent.find('[lay-filter="' + name + '"]')
                            let layid = tabCon.data('value'), field = tabCon.data('field') || name, args = {}

                            // hash 地址定位
                            var hashName = 'tabid';
                            if (!layid) {
                                layid = location.hash.replace(new RegExp('^#' + hashName + '='), ''); // 获取 lay-id 值
                            }

                            // 初始表单
                            if (parent.find('input[name="' + field + '"]').length === 0) {
                                parent.append(`<input type="hidden" name="${field}" value="${layid}">`);
                                args[field] = layid

                                layui.form.val(filter, args)
                                that.setFormValue(filter)

                                // 初始切换
                                layui.element.tabChange(name, layid);
                                that.instance(tabCon.find('li.layui-this'), layid, filter)
                            }

                            // 监听切换
                            layui.element.on('tab(' + name + ')', function (obj) {
                                let field = obj.elem.data('field') || name, args = {}
                                args[field] = this.getAttribute('lay-id')
                                layui.form.val(filter, args)
                                that.instance($(obj.elem.context), args[field], filter)
                                common.form.linkDisplay.reloadFormValue(filter)
                                location.hash = hashName + '=' + this.getAttribute('lay-id');
                            })
                            break;
                        case 'select':
                            break;
                        case 'checkbox':
                            form.on('checkbox(' + name + ')', function (data) {
                                that.instance(data.elem, data.value, filter)
                                common.form.linkDisplay.reloadFormValue(filter)
                            })
                            break;
                        case 'switch':
                            break;
                        case 'radio':
                            form.on('radio(' + name + ')', function (data) {
                                that.instance(data.elem, data.value, filter)
                                common.form.linkDisplay.reloadFormValue(filter)
                            })
                            break;
                        default:
                    }
                },
                instance: (elem, value, filter) => {
                    let defaultFormValue = common.form.linkDisplay.getFormValue(filter)
                    let node = $(elem), name = node.attr('name'), type = node.attr('type')
                    let show = common.form.linkDisplay.getAttr(node, 'data-show'),
                        hide = common.form.linkDisplay.getAttr(node, 'data-hide')

                    // 判断组件类型

                    if (node.parent().parent().hasClass('layui-tab')) {
                        type = 'tab'
                    }

                    let lastNode = undefined
                    switch (type) {
                        case 'tab':
                            let tabCon = node.parent().parent()
                            name = tabCon.data('field') || tabCon.attr('lay-filter')

                            if (defaultFormValue[name] !== value) {
                                lastNode = tabCon.find('[lay-id="' + defaultFormValue[name] + '"]')
                                let nodeShow = common.form.linkDisplay.getAttr(lastNode, 'data-show'),
                                    nodeHide = common.form.linkDisplay.getAttr(lastNode, 'data-hide')
                                if (nodeShow.length > 0) {
                                    common.form.linkDisplay.each(nodeShow, function (elem) {
                                        elem.addClass('layui-hide')
                                    })
                                }
                                if (nodeHide.length > 0) {
                                    common.form.linkDisplay.each(nodeHide, function (elem) {
                                        elem.removeClass('layui-hide')
                                    })
                                }
                            }

                            // 节点显示
                            if (show.length > 0) {
                                show.forEach(function (v, i) {
                                    $('body [lay-filter="' + v + '"]').removeClass('layui-hide')
                                })
                            }
                            // 节点隐藏
                            if (hide.length > 0) {
                                hide.forEach(function (v, i) {
                                    $('body [lay-filter="' + v + '"]').addClass('layui-hide')
                                })
                            }

                            break;
                        case 'checkbox':
                            // 选中
                            lastNode = node
                            let nodeShow = common.form.linkDisplay.getAttr(lastNode, 'data-show'),
                                nodeHide = common.form.linkDisplay.getAttr(lastNode, 'data-hide')

                            if (node.prop('checked')) {
                                // show 显示
                                if (nodeShow.length > 0) {
                                    common.form.linkDisplay.each(nodeShow, function (elem) {
                                        elem.removeClass('layui-hide')
                                    })
                                }
                                // hide 隐藏
                                if (nodeHide.length > 0) {
                                    common.form.linkDisplay.each(nodeHide, function (elem) {
                                        elem.addClass('layui-hide')
                                    })
                                }
                            } else {
                                // 取消选中
                                // 显示的隐藏
                                if (nodeShow.length > 0) {
                                    common.form.linkDisplay.each(nodeShow, function (elem) {
                                        elem.addClass('layui-hide')
                                    })
                                }
                                // 隐藏的显示
                                if (nodeHide.length > 0) {
                                    common.form.linkDisplay.each(nodeHide, function (elem) {
                                        elem.removeClass('layui-hide')
                                    })
                                }
                            }
                            break;
                        default:
                            if (defaultFormValue[name] !== value) {
                                lastNode = $('[name="' + name + '"][value="' + defaultFormValue[name] + '"]')

                                let nodeShow = common.form.linkDisplay.getAttr(lastNode, 'data-show'),
                                    nodeHide = common.form.linkDisplay.getAttr(lastNode, 'data-hide')
                                if (nodeShow.length > 0) {
                                    common.form.linkDisplay.each(nodeShow, function (elem) {
                                        elem.addClass('layui-hide')
                                    })
                                }
                                if (nodeHide.length > 0) {
                                    common.form.linkDisplay.each(nodeHide, function (elem) {
                                        elem.removeClass('layui-hide')
                                    })
                                }
                            }

                            // 节点显示
                            if (show.length > 0) {
                                show.forEach(function (v, i) {
                                    $('body [lay-filter="' + v + '"]').removeClass('layui-hide')
                                })
                            }
                            // 节点隐藏
                            if (hide.length > 0) {
                                hide.forEach(function (v, i) {
                                    $('body [lay-filter="' + v + '"]').addClass('layui-hide')
                                })
                            }
                    }
                },
                getAttr: function (elem, attr, defval = []) {
                    return elem.attr(attr) ? elem.attr(attr).split(',') : defval
                },
                each: function (node, callback) {
                    if (node.length > 0) {
                        node.forEach(function (v, i) {
                            // let name = v + '_node'
                            let elem = $('body [lay-filter="' + v + '"]')
                            typeof callback === 'function' && callback(elem, v, node)
                        })
                    }
                },
                setFormValue: function (filter) {
                    this.defaultFormValue = this.defaultFormValue || {}
                    // if (!this.defaultFormValue.hasOwnProperty(filter)) {
                    //     this.defaultFormValue[filter] = form.val(filter)
                    // }
                    this.defaultFormValue[filter] = form.val(filter)
                },
                getFormValue: function (filter) {
                    return this.defaultFormValue[filter] || undefined
                },
                reloadFormValue: function (filter) {
                    this.defaultFormValue[filter] = form.val(filter)
                }
            }
        },
        api: {
            form: function (url, data, ok, no, ex, refreshTable) {
                if (refreshTable === undefined) {
                    refreshTable = true;
                }
                ok = ok || function (res) {
                    res.msg = res.msg || '';
                    common.msg.success(res.msg, function () {
                        common.api.closeCurrentOpen({
                            refreshTable: refreshTable
                        });
                    });
                    return false;
                };
                common.request.post({
                    url: url,
                    data: data,
                }, ok, no, ex);
                return false;
            },
            closeCurrentOpen: function (option) {
                option = option || {};
                option.refreshTable = option.refreshTable || false;
                option.refreshFrame = option.refreshFrame || false;
                if (option.refreshTable === true) {
                    option.refreshTable = init.table_render_id;
                }
                var index = parent.layer.getFrameIndex(window.name);
                parent.layer.close(index);
                if (option.refreshTable !== false) {
                    parent.layui.table.reload(option.refreshTable);
                }
                if (option.refreshFrame) {
                    parent.location.reload();
                }
                return false;
            },
            refreshFrame: function () {
                parent.location.reload();
                return false;
            },
            refreshTable: function (tableName) {
                tableName = tableName || 'currentTable';
                table.reload(tableName);
            },
            formRequired: function () {
                var verifyList = document.querySelectorAll("[lay-verify]");
                if (verifyList.length > 0) {
                    $.each(verifyList, function (i, v) {
                        var verify = $(this).attr('lay-verify');

                        // todo 必填项处理
                        if (verify.includes('required')) {
                            var label = $(this).parent().prev();
                            if (label.is('label') && !label.hasClass('required')) {
                                label.addClass('required');
                            }
                            if ($(this).attr('lay-reqtext') === undefined && $(this).attr('placeholder') !== undefined) {
                                $(this).attr('lay-reqtext', $(this).attr('placeholder'));
                            }
                            if ($(this).attr('placeholder') === undefined && $(this).attr('lay-reqtext') !== undefined) {
                                $(this).attr('placeholder', $(this).attr('lay-reqtext'));
                            }
                        }

                    });
                }
            },
            formSubmit: function (preposeCallback, ok, no, ex) {
                var formList = document.querySelectorAll("[lay-submit]");

                // 表单提交自动处理
                if (formList.length > 0) {
                    $.each(formList, function (i, v) {
                        var that = $(this), filter = that.attr('lay-filter'),
                            type = that.attr('data-type'),
                            refresh = that.attr('data-refresh'),
                            url = that.attr('lay-submit');

                        // 表格搜索不做自动提交
                        if (type === 'tableSearch') {
                            return false;
                        }
                        // 判断是否需要刷新表格
                        if (refresh === 'false') {
                            refresh = false;
                        } else {
                            refresh = true;
                        }

                        // 自动添加layui事件过滤器
                        if (filter === undefined || filter === '') {
                            filter = 'save_form_' + (i + 1);
                            that.attr('lay-filter', filter)
                        }
                        if (url === undefined || url === '' || url === null) {
                            url = window.location.href;
                        } else {
                            url = common.url(url);
                        }

                        form.on('submit(' + filter + ')', function (data) {
                            var dataField = data.field;

                            // 富文本数据处理
                            var editorList = document.querySelectorAll(".editor");
                            if (editorList.length > 0) {
                                $.each(editorList, function (i, v) {
                                    let name = $(this).attr('name');
                                    dataField[name] = CKEDITOR.instances[name].getData();
                                });
                            }
                            // 标签数据数据
                            var inputTag = document.querySelectorAll('.fairy-tag-input')
                            if (inputTag.length > 0) {
                                $.each(inputTag, function (i, v) {
                                    let name = $(this).attr('name');
                                    dataField[name] = $(this).data('value');
                                });
                            }
                            if (typeof preposeCallback === 'function') {
                                try {
                                    dataField = preposeCallback(dataField);
                                    if (dataField === false) {
                                        return false;
                                    }
                                } catch (e) {
                                    return false;
                                }
                            }
                            common.api.form(url, dataField, ok, no, ex, refresh);

                            return false;
                        });
                    });
                }
            },
            /**
             * 富文本编辑器统一配置（CKEditor5 DecoupledEditor，官方 v48.5.0 全插件分发）
             *
             * 插件在 lay-module/ckeditor/ckeditor.js 的 EDITOR_PLUGINS 清单中显式声明，
             * 此处仅声明工具栏布局与各组件的详细配置。
             */
            editorConfig: {
                toolbar: {
                    items: [
                        'undo', 'redo', '|',
                        'heading', '|',
                        'fontFamily', 'fontSize', '|',
                        'fontColor', 'fontBackgroundColor', '|',
                        'bold', 'italic', 'underline', 'strikethrough', 'subscript', 'superscript', 'removeFormat', '|',
                        'alignment', '|',
                        'bulletedList', 'numberedList', 'todoList', '|',
                        'outdent', 'indent', '|',
                        'link', 'insertImage', 'insertTable', 'blockQuote', 'codeBlock', '|',
                        'horizontalLine', 'pageBreak', 'specialCharacters', '|',
                        'highlight', 'htmlEmbed', '|',
                        'findAndReplace', 'selectAll', 'sourceEditing'
                    ],
                    // 按钮平铺换行，不再折叠进“更多”按钮
                    shouldNotGroupWhenFull: true
                },
                heading: {
                    options: [
                        {model: 'paragraph', title: '正文', class: 'ck-heading_paragraph'},
                        {model: 'heading1', view: 'h1', title: '标题 1', class: 'ck-heading_heading1'},
                        {model: 'heading2', view: 'h2', title: '标题 2', class: 'ck-heading_heading2'},
                        {model: 'heading3', view: 'h3', title: '标题 3', class: 'ck-heading_heading3'},
                        {model: 'heading4', view: 'h4', title: '标题 4', class: 'ck-heading_heading4'}
                    ]
                },
                fontSize: {
                    options: [12, 14, 'default', 16, 18, 20, 24, 28, 32, 40, 48]
                },
                fontFamily: {
                    options: [
                        'default',
                        '宋体, SimSun, serif',
                        '黑体, SimHei, sans-serif',
                        '微软雅黑, Microsoft YaHei, sans-serif',
                        '楷体, KaiTi, serif',
                        'Arial, Helvetica, sans-serif',
                        'Georgia, serif',
                        'Tahoma, Geneva, sans-serif',
                        'Times New Roman, Times, serif',
                        'Verdana, Geneva, sans-serif'
                    ]
                },
                fontColor: {
                    colors: [
                        {color: 'hsl(0, 0%, 0%)', label: '黑色'},
                        {color: 'hsl(0, 0%, 30%)', label: '深灰'},
                        {color: 'hsl(0, 0%, 60%)', label: '灰色'},
                        {color: 'hsl(0, 0%, 90%)', label: '浅灰'},
                        {color: 'hsl(0, 0%, 100%)', label: '白色', hasBorder: true},
                        {color: 'hsl(0, 75%, 60%)', label: '红色'},
                        {color: 'hsl(30, 75%, 60%)', label: '橙色'},
                        {color: 'hsl(60, 75%, 60%)', label: '黄色'},
                        {color: 'hsl(90, 75%, 60%)', label: '浅绿'},
                        {color: 'hsl(120, 75%, 60%)', label: '绿色'},
                        {color: 'hsl(210, 75%, 60%)', label: '蓝色'},
                        {color: 'hsl(270, 75%, 60%)', label: '紫色'}
                    ]
                },
                fontBackgroundColor: {
                    colors: [
                        {color: 'hsl(0, 75%, 60%)', label: '红色'},
                        {color: 'hsl(30, 75%, 60%)', label: '橙色'},
                        {color: 'hsl(60, 75%, 60%)', label: '黄色'},
                        {color: 'hsl(120, 75%, 60%)', label: '绿色'},
                        {color: 'hsl(210, 75%, 60%)', label: '蓝色'},
                        {color: 'hsl(270, 75%, 60%)', label: '紫色'},
                        {color: 'hsl(0, 0%, 90%)', label: '浅灰'},
                        {color: 'hsl(0, 0%, 0%)', label: '黑色'}
                    ]
                },
                alignment: {
                    options: ['left', 'center', 'right', 'justify']
                },
                image: {
                    toolbar: [
                        'toggleImageCaption', 'imageTextAlternative', '|',
                        'imageStyle:inline', 'imageStyle:wrapText', 'imageStyle:breakText', '|',
                        'resizeImage'
                    ]
                },
                table: {
                    contentToolbar: [
                        'tableColumn', 'tableRow', 'mergeTableCells',
                        'tableProperties', 'tableCellProperties', 'toggleTableCaption'
                    ]
                },
                list: {
                    properties: {
                        styles: true,
                        startIndex: true,
                        reversed: true
                    }
                },
                link: {
                    addTargetToExternalLinks: true,
                    defaultProtocol: 'https://'
                },
                // 字数统计（无工具栏按钮，显示在编辑器底部）
                wordCount: {
                    displayWords: true,
                    displayCharacters: false
                },
                // 允许保留粘贴内容的内联样式（配合 GeneralHtmlSupport 插件）
                htmlSupport: {
                    allow: [
                        {
                            name: /^(span|p|h[1-6]|div|strong|em|u|s|sub|sup|font|a|ul|ol|li|table|td|th|img)$/,
                            attributes: true,
                            classes: true,
                            styles: true
                        }
                    ]
                },
                placeholder: '请输入内容…',
                language: 'zh-cn'
            },
            editor: function () {
                layui.use(['ckeditor'], () => {
                    let editorList = document.querySelectorAll('.editor');
                    if (editorList.length > 0) {
                        $.each(editorList, function (i, elem) {
                            layui.ckeditor.render({
                                elem: elem,
                                // 显式传入 textarea 原始内容作为 initialData，保证编辑已有内容时正常回显
                                content: $(elem).val(),
                                config: common.api.editorConfig
                            })
                        })
                    }
                })
            },
            select: function () {
                var selectList = document.querySelectorAll("[data-select]");
                $.each(selectList, function (i, v) {
                    var url = $(this).attr('data-select'),
                        selectFields = $(this).attr('data-fields'),
                        value = $(this).attr('data-value'),
                        that = this,
                        html = '<option value=""></option>';
                    var fields = selectFields.replace(/\s/g, "").split(',');
                    if (fields.length !== 2) {
                        return common.msg.error('下拉选择字段有误');
                    }
                    common.request.get(
                        {
                            url: url,
                            data: {
                                selectFields: selectFields
                            },
                        }, function (res) {
                            var list = res.data;
                            list.forEach(val => {
                                var key = val[fields[0]];
                                if (value !== undefined && key.toString() === value) {
                                    html += '<option value="' + key + '" selected="">' + val[fields[1]] + '</option>';
                                } else {
                                    html += '<option value="' + key + '">' + val[fields[1]] + '</option>';
                                }
                            });
                            $(that).html(html);
                            form.render();
                        }
                    );
                });
            },
            date: function () {
                var dateList = document.querySelectorAll("[data-date]");
                if (dateList.length > 0) {
                    $.each(dateList, function (i, v) {
                        var format = $(this).attr('data-date'),
                            type = $(this).attr('data-date-type'),
                            range = $(this).attr('data-date-range');
                        if (type === undefined || type === '' || type === null) {
                            type = 'datetime';
                        }
                        var options = {
                            elem: this,
                            type: type,
                        };
                        if (format !== undefined && format !== '' && format !== null) {
                            options['format'] = format;
                        }
                        if (range !== undefined) {
                            if (range === null || range === '') {
                                range = '-';
                            }
                            options['range'] = range;
                        }
                        laydate.render(options);
                    });
                }
            },
        },
        xm: {
            checkbox: (options) => {
                options.elem = options.elem || null
                options.value = options.value || null; // 选中值
                options.name = options.name || 'checkbox'; // 表单名称
                options.type = options.type || 'checkbox'; // 表单类型
                options.url = options.url || null; // 远程数据源
                options.data = options.data || null; // 本地数据源
                options.parseData = options.parseData || null; // 解析响应格式
                options.renderHtml = options.renderHtml || function (options) {
                    let inputD = document.createElement('input');
                    inputD.setAttribute('type', 'hidden');
                    inputD.setAttribute('name', options.name + '[]');
                    node.append(inputD)
                    options.data.map((v, i) => {
                        let input = document.createElement('input');
                        input.setAttribute('type', options.type);
                        input.setAttribute('name', options.name + '[' + v.val + ']');
                        input.setAttribute('title', v.title);
                        if (!common.empty(options.value) && common.inArray(v.val, options.value)) {
                            input.setAttribute('checked', 'checked')
                        }
                        node.append(input)
                    })
                }

                options.callback = options.callback || function (res, node) {
                    form.render('checkbox')
                }
                if (!Array.isArray(options.value)) {
                    options.value = [options.value]
                }
                let node = $(options.elem)
                if (options.url) {
                    common.request.get(options.url, (res) => {
                        if (typeof options.parseData === 'function') {
                            options.data = options.parseData(res)
                        }
                        options.renderHtml(options)
                        typeof options.callback === 'function' && options.callback(res, node)
                    })
                } else {
                    if (typeof options.parseData === 'function') {
                        options.data = options.parseData(options.data)
                    }
                    options.renderHtml(options)
                    typeof options.callback === 'function' && options.callback(options.data, node, options)
                }
            }
        }
    }

    // 公共监听事件
    admin.events.logout = function () {
        common.request.get({
            url: common.url('logout')
        }, function (res) {
            common.msg.success(res.msg, function () {
                admin.exit(function () {
                    location.href = common.url('login')
                })
            })
        })
    }

    e("common", common)
});