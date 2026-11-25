define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'article',
        add_url: 'article/add',
        edit_url: 'article/edit',
        save_url: 'article/save',
        delete_url: 'article/delete',
        modify_url: 'article/modify',
        type_url: 'article/type/json'
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                lineStyle: 'height:75px',
                cols: [[
                    {type: "checkbox", fixed: 'left'},
                    // {field: 'id', width: 80, title: 'ID'},
                    {field: 'title', fixed: 'left', minWidth: 150, title: '文章标题', search: false},
                    {
                        field: 'type_id',
                        title: '文章类型',
                        templet: function (d) {
                            return d.type_name;
                        },
                        minWidth: 100,
                        search: 'xmSelect',
                        searchUrl: common.url(init.type_url),
                        parasData: (res) => {
                            let temp = []
                            res.data.map((v, i) => {
                                temp.push({name: v.type_name, value: v.id})
                            })
                            return temp
                        }
                    },
                    {field: 'lng.title_img.url', minWidth: 120, title: '标题图片', templet: common.table.image},
                    {
                        field: 'is_first',
                        title: '是否头条',
                        width: 100,
                        tips: "是|否",
                        search: 'select',
                        selectList: {0: '否', 1: '是'},
                        templet: common.table.switch,
                    },
                    {
                        field: 'is_tip',
                        title: '是否弹窗',
                        width: 100,
                        tips: "是|否",
                        search: 'select',
                        selectList: {0: '否', 1: '是'},
                        templet: common.table.switch
                    },
                    {field: 'sort', width: 80, title: '排序', edit: 'text', search: false},
                    {field: 'create_time', minWidth: 120, title: '创建时间'},
                    {
                        width: 120,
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
            layui.use(['layCascader', 'aliUpload'], function () {
                let $ = layui.$
                    , layCascader = layui.layCascader
                    , aliUpload = layui.aliUpload

                let avgs = {
                    filter: {}
                }
                common.request.get({url: common.url(init.type_url, avgs)}, function (res) {
                    let temp = []
                    for (let i in res.data) {
                        let d = res.data[i]
                        temp[i] = {id: d.id, pid: d.pid, value: d.id.toString(), label: d.type_name}
                    }
                    let tree = common.table.buildTree(temp, 'id', 'pid', 'children')

                    function addLevelToTree(tree, level = 0) {
                        tree.forEach(node => {
                            // 添加或更新节点的层级属性
                            node.level = level;
                            // 如果节点有子节点，则递归调用此函数，层级增加1
                            if (node.children && Array.isArray(node.children)) {
                                addLevelToTree(node.children, level + 1);
                            }
                        });
                    }

                    addLevelToTree(tree);
                    layCascader({
                        elem: '#type-dropdown',
                        options: tree,
                        clearable: true,
                        filterable: true,
                    });
                })
                let params = {'area': 'adv', 'type': 0}
                aliUpload.render(params);
                common.listen();
            })
        },
        edit: function () {
            layui.use(['layCascader', 'aliUpload'], function () {
                let $ = layui.$
                    , layCascader = layui.layCascader
                    , aliUpload = layui.aliUpload

                let avgs = {
                    filter: {}
                }
                common.request.get({url: common.url(init.type_url, avgs)}, function (res) {
                    let temp = []
                    for (let i in res.data) {
                        let d = res.data[i]
                        temp[i] = {id: d.id, pid: d.pid, value: d.id.toString(), label: d.type_name}
                    }
                    let tree = common.table.buildTree(temp, 'id', 'pid', 'children')

                    function addLevelToTree(tree, level = 0) {
                        tree.forEach(node => {
                            // 添加或更新节点的层级属性
                            node.level = level;
                            // 如果节点有子节点，则递归调用此函数，层级增加1
                            if (node.children && Array.isArray(node.children)) {
                                addLevelToTree(node.children, level + 1);
                            }
                        });
                    }

                    addLevelToTree(tree);
                    let val = (layui.form.val('component-form').type_id || 0).toString();
                    layCascader({
                        elem: '#type-dropdown',
                        value: val,
                        options: tree,
                        clearable: true,
                        filterable: true,
                    });
                })
                let params = {'area': 'adv', 'type': 0}
                aliUpload.render(params);
                common.listen();
            })
        },
    }
    return Controller;
})