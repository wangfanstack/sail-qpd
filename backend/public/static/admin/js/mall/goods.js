define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'mall/goods',
        add_url: 'mall/goods/add',
        edit_url: 'mall/goods/edit',
        save_url: 'mall/goods/save',
        delete_url: 'mall/goods/delete',
        modify_url: 'mall/goods/attribute',
        model_url: 'mall/goods/model/json',

        goods_sku_url: 'mall/goods/sku/goodsSkuList',
        goods_model_spec_url: 'mall/goods/model/getSpecAttrData',
        specCreateUrl: 'mall/goods/spec/add',
        specDeleteUrl: 'mall/goods/spec/delete',
        specValueCreateUrl: 'mall/goods/spec_value/add',
        specValueDeleteUrl: 'mall/goods/spec_value/delete',
        categoryUrl: 'mall/category/json',
        brandUrl: 'mall/brand/json',

        arr_config_url: 'config/arr',
        virtual_sale_url: 'mall/goods/addVirtualSale',
        convert_combo_url: 'mall/goods/convertCombo',
    };

    var Controller = {
        index: function () {
            layui.use(['element', 'table', 'form', 'layer'], function () {
                const $ = layui.$,
                    element = layui.element,
                    table = layui.table,
                    form = layui.form,
                    layer = layui.layer

                let goodsTable = common.table.render({
                    init: init,
                    // height: 'full-35',
                    lineStyle: 'height: 125px;', // 定义表格的多行样式
                    // css: [ // 直接给当前表格主容器重置 css 样式
                    //     '.layui-table-page{text-align: center;}' // 让分页栏居中
                    // ].join(''),
                    className: 'layui-table-testcss', // 用于给表格主容器追加 css 类名
                    toolbar:['refresh', [{
                        class: 'layui-btn layui-btn-sm layui-btn-normal',
                        text: '添加',
                        title: '添加信息',
                        auth: 'add',
                        url: init.add_url,
                        action: 'add',
                        extend: 'data-full="true"',
                    }], 'delete', [{
                        class: 'layui-btn layui-btn-sm layui-btn-normal',
                        text: '仅看礼包',
                        title: '仅显示礼包商品（再次点击取消筛选）',
                        auth: 'list',
                        method: 'none',
                        extend: 'lay-event="filterGift"'
                    /*}, {
                        class: 'layui-btn layui-btn-sm layui-btn-danger',
                        text: '转为礼包',
                        title: '将勾选商品转为礼包（未配置子项时先自挂本商品为普通子项）',
                        auth: 'edit',
                        method: 'none',
                        extend: 'lay-event="convertGift"'*/
                    }, {
                        class: 'layui-btn layui-btn-sm layui-btn-warm',
                        text: '批量虚拟销量',
                        title: '批量添加虚拟销量',
                        auth: 'virtualSale',
                        method: 'none',
                        extend: 'lay-event="virtualSale"'
                    }]],
                    cols: [[
                        {type: 'checkbox'},
                        {field: 'name', minWidth: 320, title: '商品名称', search: true, templet: '#goods_name'},
                        {
                            field: 'type',
                            title: '商品类型',
                            minWidth: 100,
                            templet: function(d){
                                switch (d.type) {
                                    case 1:
                                        return '<span class="layui-badge layui-bg-red">'+d.goods_type_name+'</span>';
                                    case 2:
                                        return '<span class="layui-badge layui-bg-green">'+d.goods_type_name+'</span>';
                                    case 3:
                                        return '<span class="layui-badge layui-bg-blue">'+d.goods_type_name+'</span>';
                                    case 4:
                                        return '<span class="layui-badge layui-bg-orange">'+d.goods_type_name+'</span>';
                                    default:
                                        return '<span class="layui-badge layui-bg-cyan">'+d.goods_type_name+'</span>';
                                }
                            },
                            search: 'xmSelect',
                            searchUrl: common.url(init.arr_config_url, {name: 'goods_type'}),
                            parasData: (res) => {
                                let temp = []
                                res.data.map((v, i) => {
                                    temp.push({name: v.name, value: v.id})
                                })
                                return temp
                            }
                        },
                        {field: 'category.name', minWidth: 100, title: '商品分类', templet: '#goods_category'},
                        {field: 'category_name', title: '商品分类', search: true, hide: true, fieldAlias: 'category_name', searchOp: '%*%'},
                        {field: 'score', minWidth: 115, title: '评分', templet: '#goods_score'},
                        {field: 'goods_base', minWidth: 120, title: '销售信息', templet: '#goods_base'},
                        {field: 'skus.price', minWidth: 125, title: '价格信息', templet: '#goods_price'},
                        {
                            field: 'show_position_name',
                            minWidth: 100,
                            title: '展示位置',
                            templet: '#goods_show_position_name'
                        },
                        {
                            field: 'status',
                            title: '状态',
                            width: 100,
                            templet: common.table.switch,
                            tips: '上架中|已下架',
                        },
                        {
                            width: 120,
                            title: '操作',
                            templet: common.table.tool,
                            operat: [
                                [{
                                    class: 'layui-btn layui-btn-success layui-btn-xs',
                                    method: 'open',
                                    field: 'id',
                                    text: '编辑',
                                    title: '编辑信息',
                                    auth: 'edit',
                                    url: init.edit_url,
                                    action: 'edit',
                                    extend: 'data-full="true"',
                                }],
                                'delete',
                            ]
                        }
                    ]],
                    done: function () {
                        $('.goods_score').map((i, elem) => {
                            layui.rate.render({ // eg1
                                elem: elem,
                                value: parseFloat(elem.getAttribute('data-value')), // 初始值
                                half: true, // 开启半星
                                // text: true,
                                readonly: true
                            });
                        })
                    }
                });
                common.listen();

                // 礼包筛选（is_gift）开关：切换后按 where 重新加载
                var giftFilter = 0;

                // 批量虚拟销量 / 礼包筛选 / 转为礼包
                table.on('toolbar(' + init.table_render_id + '_LayFilter)', function (obj) {
                    if (obj.event === 'virtualSale') {
                        openVirtualSale();
                    }
                    if (obj.event === 'filterGift') {
                        giftFilter = giftFilter ? 0 : 1;
                        // 关闭时传空值（后端跳过该条件=取消筛选）；传 0 会被识别为“仅看非礼包”
                        goodsTable.reload({where: {is_gift: giftFilter ? 1 : ''}, page: {curr: 1}});
                        layer.msg(giftFilter ? '已开启：仅看礼包' : '已取消礼包筛选');
                    }
                    if (obj.event === 'convertGift') {
                        convertGift();
                    }
                });

                // 转为组合礼包（勾选批量）
                function convertGift() {
                    var check = table.checkStatus(init.table_render_id).data;
                    if (!check.length) {
                        layer.msg('请先勾选商品', {icon: 2});
                        return;
                    }
                    layer.confirm('确认将勾选的 ' + check.length + ' 个商品转为礼包？未配置子项时将先自挂本商品为普通子项，随后可在「组合」中配置子商品。', function (idx) {
                        var ids = check.map(function (v) { return v.id; }).join(',');
                        common.request.post({
                            url: common.url(init.convert_combo_url),
                            data: {ids: ids}
                        }, function (res) {
                            layer.close(idx);
                            layer.msg(res.msg || '操作成功', {icon: 1});
                            goodsTable.reload();
                        }, function (res) {
                            layer.msg((res && res.msg) || '操作失败', {icon: 2});
                        });
                    });
                }

                // layui 2.9.x 的 form.on 为累积注册（m.event[...].push），若放在 layer 的
                // success 回调里每打开一次弹窗就多注册一次，导致一次提交发出 N 次请求；
                // 因此这里在页面初始化时只注册一次
                var vuSaleIndex = null;
                form.on('submit(vuSaleSubmit)', function (fdata) {
                    var scope = fdata.field.scope;
                    var ids = '';
                    if (scope === 'selected') {
                        var check = table.checkStatus(init.table_render_id).data;
                        if (!check.length) {
                            layer.msg('请先勾选商品', {icon: 2});
                            return false;
                        }
                        ids = check.map(function (v) { return v.id; }).join(',');
                    }
                    var post = {
                        ids: ids,
                        sale_min: fdata.field.sale_min,
                        sale_max: fdata.field.sale_max
                    };
                    common.request.post({
                        url: common.url(init.virtual_sale_url),
                        data: post
                    }, function (res) {
                        layer.close(vuSaleIndex);
                        layer.msg(res.msg || '操作成功', {icon: 1});
                        goodsTable.reload();
                    }, function (res) {
                        layer.msg((res && res.msg) || '操作失败', {icon: 2});
                    });
                    return false;
                });

                function openVirtualSale() {
                    var html = '<div class="layui-card" style="padding:15px;">'
                        + '<form class="layui-form" id="vuSaleForm">'
                        + '  <div class="layui-form-item">'
                        + '    <label class="layui-form-label">商品范围</label>'
                        + '    <div class="layui-input-block">'
                        + '      <input type="radio" name="scope" value="selected" title="选中商品" checked>'
                        + '      <input type="radio" name="scope" value="all" title="全部商品">'
                        + '    </div>'
                        + '  </div>'
                        + '  <div class="layui-form-item">'
                        + '    <label class="layui-form-label">最小销量</label>'
                        + '    <div class="layui-input-inline"><input type="number" name="sale_min" class="layui-input" value="1" min="1"></div>'
                        + '  </div>'
                        + '  <div class="layui-form-item">'
                        + '    <label class="layui-form-label">最大销量</label>'
                        + '    <div class="layui-input-inline"><input type="number" name="sale_max" class="layui-input" value="30" min="1"></div>'
                        + '  </div>'
                        + '  <div class="layui-form-item">'
                        + '    <div class="layui-input-block">'
                        + '      <button class="layui-btn layui-btn-normal" lay-submit lay-filter="vuSaleSubmit">确定</button>'
                        + '      <button type="button" class="layui-btn layui-btn-primary" id="vuSaleCancel">取消</button>'
                        + '    </div>'
                        + '  </div>'
                        + '</form></div>';

                    layer.open({
                        type: 1,
                        title: '批量添加虚拟销量',
                        area: ['520px', '320px'],
                        content: html,
                        success: function (layero, index) {
                            form.render();
                            vuSaleIndex = index;
                            // 选择器限定在当前弹窗内，避免误绑页面其它同名元素
                            layero.find('#vuSaleCancel').on('click', function () {
                                layer.close(index);
                            });
                        }
                    });
                }
                element.on('tab(goods_tab)', function (data) {
                    let tab = this.getAttribute('lay-id')
                    goodsTable.config.cols[0].map((v) => {
                        v.hide = false;
                        switch (tab) {
                            case 'all':
                                break;
                            case 'sale':
                                break;
                            case 'store':
                                break;
                            case 'recovery':
                                if (v.field === 'status') {
                                    v.hide = true;
                                }
                                break;
                        }
                        return v;
                    })
                    goodsTable.reload({
                        where: {tab},
                    })
                });
            })
        },
        add: function () {
            layui.use(['skuTable', 'layCascader', 'utils', 'inputTag', 'aliUpload'], function (skuTable) {
                const $ = layui.$,
                    rate = layui.rate,
                    layCascader = layui.layCascader,
                    inputTag = layui.inputTag,
                    element = layui.element,
                    aliUpload = layui.aliUpload,
                    form = layui.form,
                    utils = layui.utils;
                let formData = form.val('component-form')

                form.verify({
                    price: function (value, elem) {
                        if (!value) {
                            utils.changeTab(elem)
                            return '请输入价格'
                        }
                        if (value && !(/^\d+(\.\d+)?$/.test(value))) {
                            utils.changeTab(elem)
                            return '请输入数字格式'
                        }
                        if (parseFloat(value) <= 0) {
                            utils.changeTab(elem)
                            return '价格最低为：0.01';
                        }
                    },
                    market_price: function (value, elem) {
                        if (!value) {
                            utils.changeTab(elem)
                            return '请输入市场价格'
                        }
                        if (value && !(/^\d+(\.\d+)?$/.test(value))) {
                            utils.changeTab(elem)
                            return '请输入数字格式'
                        }
                        if (parseFloat(value) <= 0) {
                            utils.changeTab(elem)
                            return '市场价格最低为：0.01';
                        }
                    },
                    cost_price: function (value, elem) {
                        if (!value) {
                            utils.changeTab(elem)
                            return '请输入成本价格'
                        }
                        if (value && !(/^\d+(\.\d+)?$/.test(value))) {
                            utils.changeTab(elem)
                            return '请输入数字格式'
                        }
                        if (parseFloat(value) <= 0) {
                            utils.changeTab(elem)
                            return '成本价格最低为：0.01';
                        }
                    },
                    cost_pv: function (value, elem) {
                        if (!value) {
                            utils.changeTab(elem)
                            return '请输入成本价格'
                        }
                        if (value && !(/^\d+(\.\d+)?$/.test(value))) {
                            utils.changeTab(elem)
                            return '请输入数字格式'
                        }
                        if (parseFloat(value) < 0) {
                            utils.changeTab(elem)
                            return 'pv最低为：0.00';
                        }
                    },
                    storeAction: function (value, elem) {
                        if (value && !(/^\d+(\.\d+)?$/.test(value))) {
                            utils.changeTab(elem)
                            return '请输入数字格式'
                        }
                    }
                });
                let baseThead = [
                    {title: '销售价(元)', icon: 'layui-icon-cols'},
                    {title: '市场价(元)', icon: 'layui-icon-cols'},
                    {title: '成本价(元)', icon: 'layui-icon-cols'},
                    {title: 'pv值', icon: 'layui-icon-cols'},
                    {title: '库存', icon: 'layui-icon-cols'},
                ]
                let baseSku = [
                    {
                        type: 'input',
                        field: 'price',
                        value: '0',
                        verify: 'price',
                        reqtext: '请输入销售价'
                    },
                    {
                        type: 'input',
                        field: 'market_price',
                        value: '0',
                        verify: 'market_price',
                        reqtext: '请输入市场价'
                    },
                    {
                        type: 'input',
                        field: 'cost_price',
                        value: '0',
                        verify: 'cost_price',
                        reqtext: '请输入成本价'
                    },
                    {
                        type: 'input',
                        field: 'pv',
                        value: '0',
                        verify: 'cost_pv',
                        reqtext: '请输入pv值'
                    },
                    {
                        type: 'input',
                        field: 'store-action',
                        value: '',
                        verify: 'storeAction',
                        reqtext: '',
                        attr: 'min="0" step="1" lay-affix="number"'
                    },
                ]
                let skuTableObj = skuTable.render({
                    isAttributeElemId: 'fairy-is-attribute',
                    productTypeElemId: 'fairy-product-type',
                    attributeTableElemId: 'fairy-attribute-table',
                    specTableElemId: 'fairy-spec-table',
                    skuTableElemId: 'fairy-sku-table',
                    statusCode: 0,
                    //商品规格模式 0单规格 1多规格
                    mode: parseInt((formData.product_type || 0) > 0 ? 1 : 0),
                    //是否开启sku表行合并
                    rowspan: true,
                    //图片上传接口
                    uploadUrl: './json/upload.json',
                    //获取商品类型接口
                    productTypeUrl: common.url(init.model_url),
                    //获取商品类型下的规格和属性接口
                    attrSpecUrl: common.url(init.goods_model_spec_url),
                    //创建规格接口
                    specCreateUrl: common.url(init.specCreateUrl),
                    //删除规格接口
                    specDeleteUrl: common.url(init.specDeleteUrl),
                    //创建规格值接口
                    specValueCreateUrl: common.url(init.specValueCreateUrl),
                    //删除规格值接口
                    specValueDeleteUrl: common.url(init.specValueDeleteUrl),
                    //单规格SKU表配置
                    singleSkuTableConfig: {
                        thead: baseThead,
                        tbody: baseSku
                    },
                    //多规格SKU表配置
                    multipleSkuTableConfig: {
                        thead: [
                            {title: '图片', icon: ''},
                        ].concat(baseThead),
                        tbody: [
                            {type: 'image', field: 'image', value: '', verify: '', reqtext: ''},
                        ].concat(baseSku)
                    },
                    // ========================================== 回显时相关配置参数 ========================================== //
                    //商品id
                    productId: (formData.id || null),
                    //商品类型id
                    productTypeId: (formData.product_type || null),
                    //sku数据接口
                    skuDataUrl: common.url(init.goods_sku_url),
                });
                // 评分
                rate.render({
                    elem: '#rate-score',
                    value: formData.score,
                    text: true,
                    choose: function (value) {
                        form.val('component-form', {
                            'score': value
                        });
                    }
                });
                // 分类
                common.request.get({url: common.url(init.categoryUrl)}, function (res) {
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
                    let val = (formData.category || 0).toString();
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
                //品牌
                common.request.get({url: common.url(init.brandUrl)}, function (res) {
                    let node = $('#brand')
                    let val = (node.data('value') || 0).toString(), html = ''
                    for (let i in res.data) {
                        let d = res.data[i]
                        let selected = d.id.toString() === val ? 'selected' : ''
                        html += `<option value="${d.id}" ${selected}>${d.name}</option>`
                    }
                    node.append(html)
                    layui.form.render(node.get(0).nodeName.toLowerCase())
                })
                // 标签
                let getTags = function () {
                    return $('.goods_tag').data('value') ? $('.goods_tag').data('value').split(',') : []
                }
                let tagNode = inputTag.render({
                    elem: '.goods_tag',
                    data: getTags(),
                });

                aliUpload.render({area: 'gds', type: 0});

                common.listen(function (data) {
                    data.tag = tagNode.getData()
                    if (skuTableObj.getMode() === 0) {
                    } else {
                        //多规格
                        var state = Object.keys(data).some(function (item, index, array) {
                            return item.startsWith('skus');
                        });
                        if (!state) {
                            return common.msg.error('规格库存不能为空')
                        }
                    }
                    return data
                });
            })
        },
        edit: function () {
            layui.use(['skuTable', 'layCascader', 'utils', 'inputTag', 'aliUpload'], function (skuTable) {
                const $ = layui.$,
                    rate = layui.rate,
                    layCascader = layui.layCascader,
                    inputTag = layui.inputTag,
                    element = layui.element,
                    aliUpload = layui.aliUpload,
                    form = layui.form,
                    utils = layui.utils;
                let formData = form.val('component-form')
                form.verify({
                    price: function (value, elem) {
                        if (!value) {
                            utils.changeTab(elem)
                            return '请输入价格'
                        }
                        if (value && !(/^\d+(\.\d+)?$/.test(value))) {
                            utils.changeTab(elem)
                            return '请输入数字格式'
                        }
                        if (parseFloat(value) <= 0) {
                            utils.changeTab(elem)
                            return '价格最低为：0.01';
                        }
                    },
                    market_price: function (value, elem) {
                        if (!value) {
                            utils.changeTab(elem)
                            return '请输入市场价格'
                        }
                        if (value && !(/^\d+(\.\d+)?$/.test(value))) {
                            utils.changeTab(elem)
                            return '请输入数字格式'
                        }
                        if (parseFloat(value) <= 0) {
                            utils.changeTab(elem)
                            return '市场价格最低为：0.01';
                        }
                    },
                    cost_price: function (value, elem) {
                        if (!value) {
                            utils.changeTab(elem)
                            return '请输入成本价格'
                        }
                        if (value && !(/^\d+(\.\d+)?$/.test(value))) {
                            utils.changeTab(elem)
                            return '请输入数字格式'
                        }
                        if (parseFloat(value) <= 0) {
                            utils.changeTab(elem)
                            return '成本价格最低为：0.01';
                        }
                    },
                    storeAction: function (value, elem) {
                        if (value && !(/^-?\d+(\.\d+)?$/.test(value))) {
                            utils.changeTab(elem)
                            return '请输入数字格式'
                        }
                    }
                });
                let baseThead = [
                    {title: '销售价(元)', icon: 'layui-icon-cols'},
                    {title: '市场价(元)', icon: 'layui-icon-cols'},
                    {title: '成本价(元)', icon: 'layui-icon-cols'},
                    {title: 'pv值', icon: 'layui-icon-cols'},
                    {title: '库存', icon: 'layui-icon-cols'},
                    {title: '增减库存', icon: ''},
                ]
                let baseSku = [
                    {
                        type: 'input',
                        field: 'price',
                        value: '0',
                        verify: 'price',
                        reqtext: '请输入销售价'
                    },
                    {
                        type: 'input',
                        field: 'market_price',
                        value: '0',
                        verify: 'market_price',
                        reqtext: '请输入市场价'
                    },
                    {
                        type: 'input',
                        field: 'cost_price',
                        value: '0',
                        verify: 'cost_price',
                        reqtext: '请输入成本价'
                    },
                    {
                        type: 'input',
                        field: 'pv',
                        value: '0',
                        verify: 'cost_pv',
                        reqtext: '请输入pv值'
                    },
                    {
                        type: 'input',
                        field: 'store',
                        value: '0',
                        verify: '',
                        reqtext: '',
                        attr: 'disabled'
                    },
                    {
                        type: 'input',
                        field: 'store-action',
                        value: '',
                        verify: 'storeAction',
                        reqtext: '',
                        attr: 'step="1" lay-affix="number"'
                    },
                ]
                let skuTableObj = skuTable.render({
                    isAttributeElemId: 'fairy-is-attribute',
                    productTypeElemId: 'fairy-product-type',
                    attributeTableElemId: 'fairy-attribute-table',
                    specTableElemId: 'fairy-spec-table',
                    skuTableElemId: 'fairy-sku-table',
                    statusCode: 0,
                    //商品规格模式 0单规格 1多规格
                    mode: parseInt((formData.product_type || 0) > 0 ? 1 : 0),
                    //是否开启sku表行合并
                    rowspan: true,
                    //图片上传接口
                    uploadUrl: './json/upload.json',
                    //获取商品类型接口
                    productTypeUrl: common.url(init.model_url),
                    //获取商品类型下的规格和属性接口
                    attrSpecUrl: common.url(init.goods_model_spec_url),
                    //创建规格接口
                    specCreateUrl: common.url(init.specCreateUrl),
                    //删除规格接口
                    specDeleteUrl: common.url(init.specDeleteUrl),
                    //创建规格值接口
                    specValueCreateUrl: common.url(init.specValueCreateUrl),
                    //删除规格值接口
                    specValueDeleteUrl: common.url(init.specValueDeleteUrl),
                    //单规格SKU表配置
                    singleSkuTableConfig: {
                        thead: baseThead,
                        tbody: baseSku
                    },
                    //多规格SKU表配置
                    multipleSkuTableConfig: {
                        thead: [
                            {title: '图片', icon: ''},
                        ].concat(baseThead),
                        tbody: [
                            {type: 'image', field: 'image', value: '', verify: '', reqtext: ''},
                        ].concat(baseSku)
                    },
                    // ========================================== 回显时相关配置参数 ========================================== //
                    //商品id
                    productId: (formData.id || null),
                    //商品类型id
                    productTypeId: (formData.product_type || null),
                    //sku数据接口
                    skuDataUrl: common.url(init.goods_sku_url),
                });
                // 评分
                rate.render({
                    elem: '#rate-score',
                    value: formData.score,
                    text: true,
                    choose: function (value) {
                        form.val('component-form', {
                            'score': value
                        });
                    }
                });
                // 分类
                common.request.get({url: common.url(init.categoryUrl)}, function (res) {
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
                //品牌
                common.request.get({url: common.url(init.brandUrl)}, function (res) {
                    let node = $('#brand')
                    let val = (node.data('value') || 0).toString(), html = ''
                    for (let i in res.data) {
                        let d = res.data[i]
                        let selected = d.id.toString() === val ? 'selected' : ''
                        html += `<option value="${d.id}" ${selected}>${d.name}</option>`
                    }
                    node.append(html)
                    layui.form.render(node.get(0).nodeName.toLowerCase())
                })
                // 标签
                let getTags = function () {
                    return $('.goods_tag').data('value') ? $('.goods_tag').data('value').split(',') : []
                }
                let tagNode = inputTag.render({
                    elem: '.goods_tag',
                    data: getTags(),
                });

                aliUpload.render({area: 'gds', type: 0});

                common.listen(function (data) {
                    data.tag = tagNode.getData()
                    if (skuTableObj.getMode() === 0) {
                    } else {
                        //多规格
                        var state = Object.keys(data).some(function (item, index, array) {
                            return item.startsWith('skus');
                        });
                        if (!state) {
                            return common.msg.error('规格库存不能为空')
                        }
                    }
                    return data
                });
            })
        }
    }
    return Controller;
})