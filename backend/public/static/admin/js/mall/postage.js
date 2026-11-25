define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'mall/postage',
        add_url: 'mall/postage/add',
        edit_url: 'mall/postage/edit',
        delete_url: 'mall/postage/delete',
        modify_url: 'mall/postage/modify',
        child_index_url: 'mall/postage/child',
        ship_url: 'mall/postage/ship',
        area_url: 'mall/postage/area',
        area_name_url: 'mall/postage/area/name',
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                cols: [[
                    {type: 'checkbox'},
                    {field: 'id', width: 50, title: 'ID'},
                    {field: 'name', minWidth: 200, title: '模板名称', search: true},
                    {
                        field: 'type',
                        title: '计费方式',
                        width: 110,
                        search: 'select',
                        selectList: {0: '按件数', 1: '按重量(g)', 2: '体积(cm³)'},
                    },
                    {field: 'first_value', minWidth: 110, title: '首重'},
                    {field: 'first_money', minWidth: 110, title: '首重收费'},
                    {field: 'next_value', minWidth: 110, title: '续重'},
                    {field: 'next_money', minWidth: 110, title: '续重收费'},
                    {field: 'delivery_hours', minWidth: 80, title: '发货时长'},
                    {field: 'not_ship_area', minWidth: 300, title: '不发货地区'},
                    {
                        field: 'status',
                        title: '状态',
                        width: 80,
                        templet: common.table.switch,
                        search: 'select',
                        selectList: {0: '关闭', 1: '启用'},
                    },
                    {field: 'create_time', minWidth: 170, title: '时间', sort: true},
                    {
                        width: 160,
                        title: '操作',
                        fixed: 'right',
                        align:'center',
                        templet: common.table.tool,
                        operat: [
                            'edit',
                            'delete',
                            [{
                                text: '设置子模板',
                                url: init.child_index_url,
                                method: 'open',
                                auth: 'child',
                                class: 'layui-btn layui-btn-xs layui-btn-normal',
                                extend: 'data-full="true"',
                            }],
                            [{
                                text: '不发货地区',
                                url: init.ship_url,
                                method: 'open',
                                auth: 'ship',
                                class: 'layui-btn layui-btn-xs layui-btn-normal',
                            }],
                        ]
                    }
                ]]
            });
            common.listen();
            // 监听表格开关切换
            common.table.listenSwitch({filter: 'status', url: init.modify_url});
        },
        add: function () {
            common.listen();
        },
        edit: function () {
            common.listen();
        },
        ship: function () {
            init.area_url = common.url(init.area_url)
            layui.use(["area","jquery","form"],function(){
                let area = layui.area;
                let $ = layui.jquery;
                let form = layui.form;
                $("#sltBtn").click(function(){
                    let formData = form.val('form-ship');
                    let provinces = formData.provinces;
                    let cities = formData.cities;
                    let counties = formData.counties;
                    let provincesArr = [];
                    let citiesArr = [];
                    let countiesArr = [];
                    if(provinces !== ''){
                        provincesArr = provinces.split(",");
                    }
                    if(cities !== ''){
                        citiesArr = cities.split(",");
                    }
                    if(counties !== ''){
                        countiesArr = counties.split(",");
                    }
                    area.select({
                        title:"请选择指定区域",
                        url:init.area_url,
                        selected:{countries:[],provinces:provincesArr,cities:citiesArr,counties:countiesArr},//选中回显
                        //expSelected:{countries:[],provinces:[],cities:[],counties:[]},//需要排除已经选中的
                        level:3,//指定层级(1-省级、2-市级；3-区县)
                        callback:function(rlt){
                            //console.log(rlt);
                            let areaCodes = rlt.areaCodes;
                            //console.log(areaCodes);
                            let provinces = areaCodes.provinces;
                            let cities = areaCodes.cities;
                            let counties = areaCodes.counties;
                            let provincesStr = '';
                            let citiesStr = '';
                            let countiesStr = '';
                            let areaCodesStr = '';
                            if (Array.isArray(provinces) && provinces.length > 0) {
                                provincesStr = provinces.join(",");
                                areaCodesStr = areaCodesStr !=='' ? areaCodesStr+','+provincesStr : provincesStr;
                            }
                            if (Array.isArray(cities) && cities.length > 0) {
                                citiesStr = cities.join(",");
                                areaCodesStr = areaCodesStr !=='' ? areaCodesStr+','+citiesStr : citiesStr;
                            }
                            if (Array.isArray(counties) && counties.length > 0) {
                                countiesStr = counties.join(",");
                                areaCodesStr = areaCodesStr !=='' ? areaCodesStr+','+countiesStr : countiesStr;
                            }
                            let areaNames = rlt.areaNames;
                            if(areaCodes !== ''){
                                common.request.get({
                                    url: common.url(init.area_name_url, {
                                        areaCodesStr: areaCodesStr,
                                    })
                                }, function (res) {
                                    if(res.code === 0){
                                        //areaNames = res.data.areaName;
                                        $("#areaNames").html(res.data.areaName);
                                    }
                                })
                            }
                            $("#provinces").val(provincesStr);
                            $("#cities").val(citiesStr);
                            $("#counties").val(countiesStr);
                            $("#areaNames").html(areaNames);
                            //$("#areaCodes").val(JSON.stringify(rlt.areaCodes));
                        }
                    });
                });
            })
            common.listen();
        },
    }
    return Controller;
})