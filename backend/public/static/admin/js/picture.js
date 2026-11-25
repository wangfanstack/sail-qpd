define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'picture',
        add_url: 'picture/add',
        edit_url: 'picture/edit',
        save_url: 'picture/save',
        delete_url: 'picture/delete',
        modify_url: 'picture/modify',
        arr_config_url: 'config/arr'
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                lineStyle: 'height:75px',
                toolbar: ['refresh','add'],
                cols: [[
                    //{type: "checkbox", fixed: 'left'},
                    {field: 'id', fixed: 'left', minWidth: 30, title: 'ID'},
                    {field: 'title', fixed: 'left', minWidth: 120, title: '标题', search: false},
                    {
                        field: 'type',
                        title: '图片位置',
                        templet: function (d) {
                            return d.type_name;
                        },
                        width: 130,
                        search: 'xmSelect',
                        searchUrl: common.url(init.arr_config_url, {name: 'picture_type'}),
                        parasData: (res) => {
                            let temp = []
                            res.data.map((v, i) => {
                                temp.push({name: v.name, value: v.id})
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
                    {
                        field: 'status',
                        title: '状态',
                        width: 100,
                        tips: "启用|禁用",
                        search: 'select',
                        selectList: {0: '禁用', 1: '启用'},
                        templet: common.table.switch
                    },
                    {field: 'sort', width: 80, title: '排序', edit: 'text', search: false},
                    {
                        field: 'app',
                        title: '显示端',
                        width: 100,
                    },
                    {field: 'create_time', title: '添加时间', minWidth: 180, sort: true, search: 'range'},
                    {
                        width: 115,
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
            layui.use(['aliUpload'], function () {
                let $ = layui.$
                    , aliUpload = layui.aliUpload

                common.xm.checkbox({
                    elem: '#app',
                    name: 'app',
                    data: [{id: 0, name: 'APP'}, {id: 1, name: '小程序'}, {id: 2, name: 'H5'}],
                    value: $('#app').data('value'),
                    parseData: function (res) {
                        //console.log('res', res)
                        return res.map(v => {
                            return {val: v.id, title: v.name}
                        })
                    },
                })
                let params = {'area': 'adv', 'type': 0}
                aliUpload.render(params);
                common.listen();
            })
        },
        edit: function () {
            layui.use(['form', 'aliUpload'], function () {
                let $ = layui.$
                    , form = layui.form
                    , aliUpload = layui.aliUpload

                common.xm.checkbox({
                    elem: '#app',
                    name: 'app',
                    data: [{id: 0, name: 'APP'}, {id: 1, name: '小程序'}, {id: 2, name: 'H5'}],
                    value: $('#app').data('value'),
                    parseData: function (res) {
                        //console.log('res', res)
                        return res.map(v => {
                            return {val: v.id, title: v.name}
                        })
                    },
                })
                let params = {'area': 'adv', 'type': 0}
                aliUpload.render(params);
                common.listen();

                // 编辑页回显已保存的图片位置（type）：表单初始化完成后，用服务端下发的 type 值
                // 主动写入 layui select 组件并重新渲染，避免 iframe 弹层中 selected 未生效导致默认显示第一项
                let typeVal = $('#edit-type-init').val();
                if (typeVal !== undefined && typeVal !== '') {
                    form.val('component-form', {type: typeVal});
                    form.render('select');
                }
            })
        },
    }
    return Controller;
})