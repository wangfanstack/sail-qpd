define(function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'system/params',
        add_url: 'system/params/add',
        edit_url: 'system/params/edit',
        save_url: 'system/params/save',
        delete_url: 'system/params/delete',
        modify_url: 'system/params/modify',
        group_url: 'system/params/group',
    };
    var Controller = {
        index: function () {
            let group_id = common.getUrlParams('id')
            init.add_url = common.url(init.add_url, {group_id}) // 重写添加url

            common.table.render({
                init: init,
                url: common.url(init.index_url, {group_id}),
                page: false,
                cols: [[
                    {type: "checkbox"},
                    {field: 'name', minWidth: 80, title: '配置名称', align: 'left'},
                    {field: 'field', minWidth: 80, title: '字段变量', align: 'left'},
                    {field: 'type', minWidth: 80, title: '字段类型', align: 'left'},
                    {field: 'value', minWidth: 80, title: '字段值', align: 'left'},
                    {field: 'tips', minWidth: 80, title: '提示信息', align: 'left'},
                    {field: 'sort', minWidth: 80, title: '排序', edit: true},
                    {field: 'status', title: '状态', width: 90, templet: common.table.switch, tips: '启用|禁用'},
                    {
                        width: 250,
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
            let $ = layui.$

            let avgs = {
                filter: {status: 1},
            }
            common.request.get({url: common.url(init.group_url, avgs)}, function (res) {
                let list = res.data, node = layui.$('#group_select')
                let group_id = node.attr('value') || common.getUrlParams('group_id')
                for (let k in list) {
                    let v = list[k], name = v.title, id = v.id
                    let option = document.createElement('option');
                    option.setAttribute('value', id);
                    option.innerText = name;
                    if (id.toString() === group_id){
                        option.selected = true // 选中
                    }
                    node.append(option)
                }

                // 渲染
                layui.form.render('select', 'component-form')
            })

            // 表单联动
            common.form.linkDisplay.render({
                filter: 'component-form', // 表单filter
                node: ['setup_node'] // 监听的节点filter
            })
            // 验证规则自动填写
            $('.validate_rule_list span').on('click', function (e) {
                let elm = e.target
                let validate_rule = layui.form.val()['validate_rule'] || ''
                let rule = validate_rule.split('|').filter(Boolean)
                if (!common.inArray(elm.innerHTML, rule)) {
                    rule.push(elm.innerHTML)
                    layui.form.val('component-form', {validate_rule: rule.join('|')})
                }
            })
            common.listen();
        },
        edit: function () {
            let $ = layui.$

            let avgs = {
                filter: {status: 1},
            }
            common.request.get({url: common.url(init.group_url, avgs)}, function (res) {
                let list = res.data, node = layui.$('#group_select')
                let group_id = node.attr('value') || common.getUrlParams('group_id')
                for (let k in list) {
                    let v = list[k], name = v.title, id = v.id
                    let option = document.createElement('option');
                    option.setAttribute('value', id);
                    option.innerText = name;
                    if (id.toString() === group_id){
                        // 选中
                        option.setAttribute('selected', 'selected');
                    }
                    node.append(option)
                }
                // 渲染
                layui.form.render('select', 'component-form')
            })

            // 表单联动
            common.form.linkDisplay.render({
                filter: 'component-form', // 表单filter
                node: ['setup_node'] // 监听的节点filter
            })
            // 验证规则自动填写
            $('.validate_rule_list span').on('click', function (e) {
                let elm = e.target
                let validate_rule = layui.form.val()['validate_rule'] || ''
                let rule = validate_rule.split('|').filter(Boolean)
                if (!common.inArray(elm.innerHTML, rule)) {
                    rule.push(elm.innerHTML)
                    layui.form.val('component-form', {validate_rule: rule.join('|')})
                }
            })
            common.listen();
        },
    }
    return Controller;
})