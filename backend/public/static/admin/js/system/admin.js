define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'system/admin',
        add_url: 'system/admin/add',
        edit_url: 'system/admin/edit',
        save_url: 'system/admin/save',
        delete_url: 'system/admin/delete',
        modify_url: 'system/admin/modify',
        roles_url: 'system/role/json'
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                lineStyle: 'height:75px',
                toolbar: ['refresh','add'],
                cols: [[
                    //{type: "checkbox", fixed: 'left'},
                    // {field: 'id', width: 80, title: 'ID'},
                    {field:'username', title:'登录账号', width:120, fixed: 'left', sort: true, search: true},
                    {field: 'image.url', title: '头像', imageHeight: 35, templet: common.table.image},
                    {field:'nickname', title:'真实姓名', width:100},
                    {field:'mobile', title:'手机号', width:120, search: true},
                    {field:'role_name', title:'角色', minWidth:100},
                    {
                        field: 'status',
                        title: '状态',
                        width: 85,
                        search: 'select',
                        selectList: {0: '禁用', 1: '正常'},
                        templet: common.table.switch
                    },
                    {field:'login_time', title:'最后登录信息', width:180, templet: '#login_time'},
                    {field:'create_time', title:'添加时间', width:110, sort: true},
                    {field:'update_time', title:'更新时间', width:110, sort: true},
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
            layui.use(['layCascader','aliUpload'], function () {
                let $ = layui.$
                    , aliUpload = layui.aliUpload
                    , f_home = parent.layer.getFrameIndex(window.name);

                common.request.get({url: common.url(init.roles_url, {})}, function (res) {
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
                        elem: '#roles-dropdown',
                        value: val,
                        options: tree,
                        clearable: true,
                        filterable: true,
                        props: {
                            checkStrictly: true
                        }
                    });
                })
                $('#layui-btn-close').on('click', function (e) {
                    parent.layer.close(f_home);
                });
                let params = {'area': 'hd', 'type': 0}
                aliUpload.render(params);
                common.listen();
            })
        },
        edit: function () {
            layui.use(['layCascader','aliUpload'], function () {
                let $ = layui.$
                    , aliUpload = layui.aliUpload
                    , f_home = parent.layer.getFrameIndex(window.name);

                let avgs = {}
                common.request.get({url: common.url(init.roles_url, avgs)}, function (res) {
                    let temp = []
                    for (let i in res.data) {
                        let d = res.data[i]
                        temp[i] = {id: d.id, pid: d.pid, value: d.id.toString(), label: d.name}
                    }
                    let tree = common.table.buildTree(temp, 'id', 'pid', 'children')
                    //tree.unshift({id: '0', pid: '0', value: '0', label: '顶级'})
                    let val = (layui.form.val('component-form').roles || 0).toString();
                    var layCascader = layui.layCascader;
                    var pid_select = layCascader({
                        elem: '#roles-dropdown',
                        value: val,
                        options: tree,
                        clearable: true,
                        filterable: true,
                        props: {
                            checkStrictly: true
                        }
                    });
                })
                $('#layui-btn-close').on('click', function (e) {
                    parent.layer.close(f_home);
                });
                let params = {'area': 'hd', 'type': 0}
                aliUpload.render(params);
                common.listen();
            })
        },
        info: function (){
            layui.use(['aliUpload'], function () {
                let $ = layui.$
                    , aliUpload = layui.aliUpload

                let params = {'area': 'hd', 'type': 0}
                aliUpload.render(params);
                common.listen();
            })
        }
    }
    return Controller;
})