define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'shop',
        add_url: 'shop/add',
        check_url: 'shop/check',
        modify_url: 'shop/modify',
        delete_url: 'shop/delete',
        arr_config_url: 'config/arr',
        regionUrl: 'region/json',
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                url: common.url(init.index_url),
                lineStyle: 'height: 85px;',
                cols: [[
                    {field: 'id', fixed: 'left', width: 40, title: 'ID'},
                    {field: 'logo.url', width: 100, title: 'logo', templet: common.table.image},
                    {
                        field: 'type',
                        title: '类型',
                        width: 90,
                        search: 'xmSelect',
                        searchUrl: common.url(init.arr_config_url, {name: 'shop_type'}),
                        parasData: (res) => {
                            let temp = []
                            res.data.map((v, i) => {
                                temp.push({name: v.name, value: v.id})
                            })
                            return temp
                        }
                    },
                    {field: 'name', title: '店铺名称', minWidth: 120, sort: false, search: true},
                    {field: 'mobile', title: '手机号', minWidth: 120, sort: false, search: true},
                    {field: 'address', title: '详细地址', minWidth: 120, sort: false, search: false},
                    {field: 'image.url', width: 100, title: '背景图片', templet: common.table.image},
                    {field: 'license.url', width: 100, title: '营业执照', templet: common.table.image},
                    {field: 'about', title: '备注', minWidth: 120, sort: false, search: false},
                    {
                        field: 'statusName',
                        fieldAlias: 'status',
                        title: '状态',
                        width: 90,
                        search: 'xmSelect',
                        searchUrl: common.url(init.arr_config_url, {name: 'shop_status'}),
                        parasData: (res) => {
                            let temp = []
                            res.data.map((v, i) => {
                                temp.push({name: v.name, value: v.id})
                            })
                            return temp
                        }
                    },
                    {field: 'reason', title: '驳回原因', minWidth: 120, sort: false, search: false},
                    {field: 'audit_time', title: '审核时间', minWidth: 110, sort: true, search: 'range'},
                    {field: 'create_time', title: '创建时间', minWidth: 110, sort: true, search: 'range'},
                    {
                        minWidth: 160,
                        title: '操作',
                        fixed: 'right',
                        templet: common.table.tool,
                        operatWhere: {
                            check: (d) => {
                                if(d.status !== 0){
                                    return false
                                }
                            },
                            delete: (d) => {
                                if(d.status !== 0){
                                    return false
                                }
                            },
                            off: (d) => {
                                return d.status === 1;
                            },
                            on: (d) => {
                                return d.status === 3;
                            },
                        },
                        operat: [
                            [{
                                text: '审核',
                                url: init.check_url,
                                method: 'open',
                                auth: 'check',
                                class: 'layui-btn layui-btn-xs layui-btn-normal',
                            },
                            {
                                text: '删除',
                                url: init.delete_url,
                                method: 'post',
                                auth: 'delete',
                                class: 'layui-btn layui-btn-xs layui-btn-danger',
                            },
                            {
                                text: '禁用',
                                url: init.modify_url+'?status=3',
                                method: 'post',
                                auth: 'off',
                                class: 'layui-btn layui-btn-xs layui-btn-success',
                            },
                            {
                                text: '解禁',
                                url: init.modify_url+'?status=1',
                                method: 'post',
                                auth: 'on',
                                class: 'layui-btn layui-btn-xs layui-btn-danger',
                            }]
                        ]
                    }
                ]],
            });
            common.listen();
        },
        add: function () {
            layui.use(['regionSelect','aliUpload'], function (regionSelect) {
                let $ = layui.$
                    ,aliUpload = layui.aliUpload
                aliUpload.render({area: 'shop', type: 0});
                common.listen();
                regionSelect.render({
                    typeElemId: 'fairy-type',
                    provinceElemId: 'fairy-province',
                    cityElemId: 'fairy-city',
                    areaElemId: 'fairy-area',
                    typeArrConfigUrl: common.url(init.arr_config_url),
                    regionUrl: common.url(init.regionUrl),
                });
            })

        },
        check: function () {
            common.listen();
        },
    }
    return Controller;
})