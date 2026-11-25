define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'system/role',
        add_url: 'system/role/add',
        edit_url: 'system/role/edit',
        save_url: 'system/role/save',
        delete_url: 'system/role/delete',
        modify_url: 'system/role/modify',
        menu_url: 'system/menu/json',
        roles_url: 'system/role/json'
    };

    var Controller = {
        index: function () {
            layui.use(['treeTable'], function () {
                var treeTable = layui.treeTable
                    , $ = layui.$

                let cols = common.table.formatCols([[
                    //{type: "checkbox", fixed: 'left'},
                    // {field: 'id', width: 80, title: 'ID'},
                    {field: 'name', fixed: 'left', minWidth: 180, title: '角色名称', search: true},
                    {field: 'title', minWidth: 180, title: '角色说明'},
                    /*{
                        field: 'rules',
                        title: '权限规则',
                        minWidth: 280,
                        templet: ''
                    },*/
                    {
                        field: 'status',
                        title: '状态',
                        width: 85,
                        search: 'select',
                        selectList: {0: '禁用', 1: '启用'},
                        templet: common.table.switch
                    },
                    {field: 'create_time', minWidth: 120, title: '创建时间', search: 'range'},
                    {
                        width: 185,
                        title: '操作',
                        templet: common.table.tool,
                        operat: [
                            [{
                                text: '添加下级',
                                url: init.add_url,
                                method: 'open',
                                auth: 'add',
                                class: 'layui-btn layui-btn-xs layui-btn-normal',
                            }],
                            'edit',
                            'delete'
                        ]
                    }
                ]], init)
                let options = {
                    init: init,
                    id: init.table_render_id,
                    elem: init.table_elem,
                    url: common.url(init.index_url),
                    toolbar: ['refresh', 'add'],
                    page: false,
                    skin: 'line',
                    cols: cols,
                    tree: {
                        customName: {
                            name: 'name',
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
                let treeCategory = treeTable.render(options);
                $('body').on('click', '[data-treetable-refresh]', function () {
                    treeCategory.reload()
                });
                // 监听表格搜索开关显示
                common.table.listenToolbar(options.layFilter, options.id);
                // 监听表格开关切换
                common.table.listenSwitch({filter: 'status', url: init.modify_url});
                // 监听表格开关切换
                common.table.listenEdit(init, options.layFilter, init.table_render_id, true);
                common.listen();
            });
        },
        add: function () {
            layui.use(['layCascader'], function () {
                let $ = layui.$
                    , form = layui.form
                    , f_home = parent.layer.getFrameIndex(window.name)
                    , tree = layui.tree;

                let pid = common.getUrlParams('id') ?? '';
                common.request.get({url: common.url(init.roles_url, {type: 1})}, function (res) {
                    let temp = []
                    for (let i in res.data) {
                        let d = res.data[i]
                        temp[i] = {id: d.id, pid: d.pid, value: d.id.toString(), label: d.name}
                    }
                    let tree = common.table.buildTree(temp, 'id', 'pid', 'children')
                    //tree.unshift({id: '0', pid: '0', value: '0', label: '顶级'})
                    let val = pid; // (layui.form.val('component-form').pid || 0).toString();
                    var layCascader = layui.layCascader;
                    var pid_select = layCascader({
                        elem: '#pid-dropdown',
                        value: val,
                        options: tree,
                        clearable: true,
                        filterable: true,
                        props: {
                            checkStrictly: true
                        }
                    });
                    showAuthTree(val);
                    pid_select.changeEvent(function (value, node) {
                        showAuthTree(value); //联动菜单权限
                    });
                });

                function showAuthTree(id) {
                    common.request.get({url: common.url(init.menu_url, {role_id: id})}, function (res) {
                        let temp = []
                        tree.render({
                            elem: '#auth_tree'
                            , data: res.data
                            , showCheckbox: true  //是否显示复选框
                            , id: 'authId'
                            , isJump: false //是否允许点击节点时弹出新窗口跳转
                            , oncheck: function (obj) {
                                //获取已存在的数据
                                let checkData = tree.getChecked('authId');
                                let ids = '';
                                checkData.forEach(function (v) {
                                    //console.log('999', v.id)
                                    ids += v.id + ',';
                                    if (v.children) {
                                        v.children.forEach(function (v1) {
                                            ids += v1.id + ',';
                                            if (v1.children) {
                                                v1.children.forEach(function (v2) {
                                                    ids += v2.id + ',';
                                                    if (v2.children) {
                                                        v2.children.forEach(function (v3) {
                                                            ids += v3.id + ',';
                                                        })
                                                    }
                                                })
                                            }
                                        })
                                    }
                                })
                                //console.log('ids', ids);
                                $("#rules").val(ids);
                            }
                        });
                    });
                }

                $('#layui-btn-close').on('click', function (e) {
                    parent.layer.close(f_home);
                });
                common.listen();
            })
        },
        edit: function () {
            layui.use(['layCascader'], function () {
                let $ = layui.$
                    , form = layui.form
                    , f_home = parent.layer.getFrameIndex(window.name)
                    , tree = layui.tree;

                let id = common.getUrlParams('id');
                common.request.get({url: common.url(init.roles_url, {type: 1, role_id: id})}, function (res) {
                    let temp = []
                    for (let i in res.data) {
                        let d = res.data[i]
                        temp[i] = {id: d.id, pid: d.pid, value: d.id.toString(), label: d.name}
                    }
                    let tree = common.table.buildTree(temp, 'id', 'pid', 'children')
                    //tree.unshift({id: '0', pid: '0', value: '0', label: '顶级'})
                    let val = (layui.form.val('component-form').pid || 0).toString();
                    var layCascader = layui.layCascader;
                    var pid_select = layCascader({
                        elem: '#pid-dropdown',
                        value: val,
                        options: tree,
                        clearable: true,
                        filterable: true,
                        props: {
                            checkStrictly: true
                        },
                    });
                    showAuthTree(val);
                    pid_select.changeEvent(function (value, node) {
                        showAuthTree(value); //联动菜单权限
                    });
                })

                function showAuthTree(id) {
                    common.request.get({url: common.url(init.menu_url, {role_id: id})}, function (res) {
                        let temp = []
                        tree.render({
                            elem: '#auth_tree'
                            , data: res.data
                            , showCheckbox: true  //是否显示复选框
                            , id: 'authId'
                            , isJump: false //是否允许点击节点时弹出新窗口跳转
                            , oncheck: function (obj) {
                                //获取已存在的数据
                                let checkData = tree.getChecked('authId');
                                let ids = '';
                                checkData.forEach(function (v) {
                                    //console.log('999', v.id)
                                    ids += v.id + ',';
                                    if (v.children) {
                                        v.children.forEach(function (v1) {
                                            ids += v1.id + ',';
                                            if (v1.children) {
                                                v1.children.forEach(function (v2) {
                                                    ids += v2.id + ',';
                                                    if (v2.children) {
                                                        v2.children.forEach(function (v3) {
                                                            ids += v3.id + ',';
                                                        })
                                                    }
                                                })
                                            }
                                        })
                                    }
                                })
                                //console.log('ids', ids);
                                $("#rules").val(ids);
                            }
                        });
                        let rules = $("#rules").val();
                        let saved = rules.split(',').map(Number).filter(function (n) {
                            return !isNaN(n);
                        });
                        // 收集所有"父节点"id（含子节点的节点）。
                        // 说明：layui 的 setChecked 会对命中的节点触发真实点击 t.click()，
                        // 而点击父节点会向下级联勾选其全部子节点。若回显时把被误存入 rules 的
                        // 父节点 id 也传入，就会导致"部分选中"被级联成"全选"。
                        // 因此回显时仅勾选叶子节点，父节点的全选/半选状态交由 layui 自动向上冒泡计算。
                        let parentIds = {};
                        (function collectParents(nodes) {
                            (nodes || []).forEach(function (nd) {
                                if (nd.children && nd.children.length) {
                                    parentIds[nd.id] = true;
                                    collectParents(nd.children);
                                }
                            });
                        })(res.data);
                        let leafChecked = saved.filter(function (id) {
                            return !parentIds[id];
                        });
                        tree.setChecked('authId', leafChecked); //仅勾选叶子节点，避免父节点级联全选
                    });
                }

                $('#layui-btn-close').on('click', function (e) {
                    parent.layer.close(f_home);
                });
                common.listen();
            })
        },
    }
    return Controller;
})