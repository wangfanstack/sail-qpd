define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'mall/category/home',
        add_url: 'mall/category/home/add',
        edit_url: 'mall/category/home/edit',
        save_url: 'mall/category/home/save',
        delete_url: 'mall/category/home/delete',
        modify_url: 'mall/category/home/modify',
        category_url: 'mall/category',
        goods_url: 'mall/goods',
    };

    var Controller = {
        index: function () {
            common.table.render({
                lineStyle: 'height:65px',
                init: init,
                cols: [[
                    {type: 'checkbox'},
                    {field: 'id', width: 50, title: 'ID' ,hide: true},
                    {field: 'serial', minWidth: 150, title: '序号', search: false, sort: true},
                    {field: 'icon.url', minWidth: 100, title: '图标', templet: common.table.image},
                    {field: 'name', minWidth: 150, title: '分类标题', search: true, sort: true},
                    {field: 'subtitle', minWidth: 150, title: '分类副标题', search: true, sort: true},
                    /*{field: 'type_name', minWidth: 150, title: '关联类型', search: false, sort: true},*/
                    {field: 'homeCategorys', minWidth: 100, title: '关联分类', templet: '#home_category'},
                    {field: 'category_name', minWidth: 100, title: '关联分类', search: true, hide: true, fieldAlias: 'category_name', searchOp: '%*%'},
                    {field: 'sort', minWidth: 80, title: '排序', edit: 'text', search: false},
                    {
                        field: 'update_time',
                        title: '时间',
                        width: 170,
                        search: 'false',
                        sort: true
                    },
                    {
                        width: 120,
                        title: '操作',
                        fixed: 'right',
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
            layui.use(['layCascader','aliUpload'], function () {
                let $ = layui.$
                    , dropdown = layui.dropdown
                    , form = layui.form
                    , layCascader = layui.layCascader
                    , aliUpload = layui.aliUpload
                let formData = form.val('component-form')

                let avgs = {
                    filter: {}
                }
                /*common.request.get({url: common.url(init.category_url, avgs)}, function (res) {
                    let temp = []
                    for (let i in res.data) {
                        let d = res.data[i]
                        temp[i] = {id: d.id, pid: d.pid, value: d.id.toString(), label: d.name}
                    }
                    let tree = common.table.buildTree(temp, 'id', 'pid', 'children')
                    tree.unshift({id: '0', pid: '0', value: '0', label: '顶级菜单'})
                    let val = (layui.form.val('component-form').pid || 0).toString();
                    layCascader({
                        elem: '#category-dropdown',
                        value: val,
                        options: tree,
                        clearable: true,
                        filterable: true,
                        props: {
                            checkStrictly: true
                        },
                    });
                })*/
                common.request.get({url: common.url(init.category_url, avgs)}, function (res) {
                    let temp = []
                    for (let i in res.data) {
                        let d = res.data[i]
                        temp[i] = {id: d.id, pid: d.pid, value: d.id.toString(), label: d.name}
                    }
                    let tree = common.table.buildTree(temp, 'id', 'pid', 'children')

                    function addLevelToTree(tree, level = 0) {
                        tree.forEach(node => {
                            // 添加或更新节点的层级属性
                            node.level = level;
                            if (level < 2) {
                                node.disabled = true
                            }
                            // 如果节点有子节点，则递归调用此函数，层级增加1
                            if (node.children && Array.isArray(node.children)) {
                                addLevelToTree(node.children, level + 1);
                            }
                        });
                    }

                    addLevelToTree(tree)
                    let val = formData.category ? formData.category.split(',') : [];
                    layCascader({
                        elem: '#category-dropdown',
                        value: val,
                        options: tree,
                        clearable: true,
                        filterable: true,
                        props: {
                            multiple: true,
                            checkStrictly: true
                        },
                    });
                })
                let params = {'area': 'adv', 'type': 0}
                aliUpload.render(params);
                common.listen();
            })
            layui.use(['form'], function(){
                var form = layui.form; // 只需执行一次，全局获取form模块的API
                // 监听单选框的选择事件
                form.on('radio(typeFilter)', function(data){
                    // 根据选择的值进行后续操作，例如更改其他控件的状态
                    if (data.value === '0') {
                        layui.$('#g_type').hide();
                        layui.$('#c_type').show();
                    } else if (data.value === '1') {
                        layui.$('#g_type').show();
                        layui.$('#c_type').hide();
                    }
                });
                let avgs = {
                    limit : -1
                }
                common.request.get({url: common.url(init.goods_url, avgs)}, function (res) {
                    // 获取select元素
                    var selectEl = document.getElementById('typeSelect');
                    // 只有当元素存在时才进行操作
                    if (selectEl) {
                        // 清空原有的选项
                        selectEl.innerHTML = '';
                        // 遍历数据，为每个元素创建<option>标签

                        // 插入默认选项
                        var defaultOption = document.createElement('option');
                        defaultOption.value = '0'; // 或者设置一个特殊的值，如 '0' 或 'default'
                        defaultOption.text = '请选择商品';
                        defaultOption.selected = true; // 设置为默认选中状态
                        selectEl.appendChild(defaultOption);

                        res.data.forEach(function(item) {
                            var option = document.createElement('option');
                            option.value = item.id;
                            option.text = item.name;
                            selectEl.appendChild(option);
                        });
                    }
                })
                // 初始化时检查默认状态
                var defaultVal = (layui.form.val('component-form').b_type || 0).toString();
                if (defaultVal === '0') {
                    layui.$('#g_type').hide();
                    layui.$('#c_type').show();
                } else if (defaultVal === '1') {
                    layui.$('#g_type').show();
                    layui.$('#c_type').hide();
                }
                // 手动渲染，通常在动态添加了单选框之后调用
                form.render('radio');
            });

        },
        edit: function () {

            layui.use(['layCascader', 'aliUpload'], function () {
                let $ = layui.$
                    , dropdown = layui.dropdown
                    , form = layui.form
                    , aliUpload = layui.aliUpload
                    , layCascader = layui.layCascader
                let formData = form.val('component-form')

                let avgs = {
                    filter: {}
                }
                /*common.request.get({url: common.url(init.category_url, avgs)}, function (res) {
                    let temp = []
                    for (let i in res.data) {
                        let d = res.data[i]
                        temp[i] = {id: d.id, pid: d.pid, value: d.id.toString(), label: d.name}
                    }
                    let tree = common.table.buildTree(temp, 'id', 'pid', 'children')
                    tree.unshift({id: '0', pid: '0', value: '0', label: '顶级菜单'})
                    let val = (layui.form.val('component-form').pid || 0).toString();
                    var layCascader = layui.layCascader;
                    layCascader({
                        elem: '#category-dropdown',
                        value: val,
                        options: tree,
                        clearable: true,
                        filterable: true,
                        props: {
                            checkStrictly: true
                        },
                    });
                })*/
                // 分类
                common.request.get({url: common.url(init.category_url, avgs)}, function (res) {
                    let temp = []
                    for (let i in res.data) {
                        let d = res.data[i]
                        temp[i] = {id: d.id, pid: d.pid, value: d.id.toString(), label: d.name}
                    }
                    let tree = common.table.buildTree(temp, 'id', 'pid', 'children')
                    console.log('res',res)

                    function addLevelToTree(tree, level = 0) {
                        tree.forEach(node => {
                            // 添加或更新节点的层级属性
                            node.level = level;
                            if (level < 2) {
                                node.disabled = true
                            }
                            // 如果节点有子节点，则递归调用此函数，层级增加1
                            if (node.children && Array.isArray(node.children)) {
                                addLevelToTree(node.children, level + 1);
                            }
                        });
                    }

                    addLevelToTree(tree)
                    let val = formData.category ? formData.category.split(',') : [];
                    layCascader({
                        elem: '#category-dropdown',
                        value: val,
                        options: tree,
                        clearable: true,
                        filterable: true,
                        props: {
                            multiple: true,
                            checkStrictly: true
                        },
                    });
                })
                let params = {'area': 'adv', 'type': 0}
                aliUpload.render(params);
                common.listen();
            })

            layui.use(['form'], function(){
                var form = layui.form; // 只需执行一次，全局获取form模块的API
                // 监听单选框的选择事件
                form.on('radio(typeFilter)', function(data){
                    // 根据选择的值进行后续操作，例如更改其他控件的状态
                    if (data.value === '0') {
                        layui.$('#g_type').hide();
                        layui.$('#c_type').show();
                    } else if (data.value === '1') {
                        layui.$('#g_type').show();
                        layui.$('#c_type').hide();
                    }
                });
               
                // 初始化时检查默认状态
                var defaultVal = (layui.form.val('component-form').b_type || 0).toString();
                if (defaultVal === '0') {
                    layui.$('#g_type').hide();
                    layui.$('#c_type').show();
                } else if (defaultVal === '1') {
                    layui.$('#g_type').show();
                    layui.$('#c_type').hide();
                }
                // 手动渲染，通常在动态添加了单选框之后调用
                form.render('radio');
                layui.form.render('select', 'component-form') //重新渲染表单
            });
        }
    }
    return Controller;
})
