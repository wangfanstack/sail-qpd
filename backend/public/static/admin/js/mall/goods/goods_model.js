define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'mall/goods/model',
        add_url: 'mall/goods/model/add',
        edit_url: 'mall/goods/model/edit',
        save_url: 'mall/goods/model/save',
        delete_url: 'mall/goods/model/delete',
        goods_model_spec_url: 'mall/goods/model/getSpecAttrData',
    };

    var Controller = {
        index: function () {
            let modelTable = common.table.render({
                init: init,
                cols: [[
                    {type: 'checkbox'},
                    {field: 'name', minWidth: 120, title: '模型名称', search: true},
                    {
                        field: 'spec_names', minWidth: 200, title: '规格', templet: function (d) {
                            return d[this.field].join(',')
                        }
                    },
                    {
                        field: 'shop.name', minWidth: 80, title: '店铺', search: true, templet: function (d) {
                            if (!d.shop) {
                                return '';
                            }
                            return d.shop.name
                        }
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
            layui.use(['inputTag'], function () {
                var $ = layui.$,
                    laytpl = layui.laytpl,
                    inputTag = layui.inputTag

                $('.add-spec').click(function () {
                    layer.prompt({title: '请输入规格名称'}, function (value, index, elem) {
                        if (value === '') return elem.focus();
                        renderSpec({title: value, options: []})
                        // 关闭 prompt
                        layer.close(index);
                    });
                })

                var specIndex = 0;
                var tagNodes = {};

                const renderSpec = function (spec) {
                    specIndex++;
                    spec.index = specIndex

                    var getTpl = document.getElementById('TPL').innerHTML; // 获取模板字符
                    var elemView = $('.spec-container'); // 视图对象
                    // 渲染并输出结果
                    laytpl(getTpl).render(spec, function (str) {
                        elemView.append(str);
                        tagNodes[spec.index] = inputTag.render({
                            elem: elemView.find('.spec-val-' + spec.index),
                            data: spec.options.map(i => i.title).reverse(),
                        });
                    });
                }

                common.listen(function (data) {
                    let temp = []
                    $.each(tagNodes, function (index, tag) {
                        let node = $(tag.elem).parents('.layui-form-item')
                        let title = node.find('.layui-form-label').text()
                        let id = node.data('id')
                        temp.push({id, title, options: tag.getData()})
                    })
                    data.spec = temp
                    return data
                })
            })
        },
        edit: function () {
            layui.use(['inputTag'], function () {
                var $ = layui.$,
                    laytpl = layui.laytpl,
                    inputTag = layui.inputTag

                $('.add-spec').click(function () {
                    layer.prompt({title: '请输入规格名称'}, function (value, index, elem) {
                        if (value === '') return elem.focus();
                        renderSpec({title: value, options: []})
                        // 关闭 prompt
                        layer.close(index);
                    });
                })

                var specIndex = 0;
                var tagNodes = {};

                const renderSpec = function (spec) {
                    specIndex++;
                    spec.index = specIndex

                    var getTpl = document.getElementById('TPL').innerHTML; // 获取模板字符
                    var elemView = $('.spec-container'); // 视图对象
                    // 渲染并输出结果
                    laytpl(getTpl).render(spec, function (str) {
                        elemView.append(str);
                        tagNodes[spec.index] = inputTag.render({
                            elem: elemView.find('.spec-val-' + spec.index),
                            data: spec.options.map(i => i.title).reverse(),
                        });
                    });
                }

                common.listen(function (data) {
                    let temp = []
                    $.each(tagNodes, function (index, tag) {
                        let node = $(tag.elem).parents('.layui-form-item')
                        let title = node.find('.layui-form-label').text()
                        let id = node.data('id')
                        temp.push({id, title, options: tag.getData()})
                    })
                    data.spec = temp
                    return data
                })

                let id = layui.form.val('component-form').id
                common.request.get({url: common.url(init.goods_model_spec_url, {product_type_id: id})}, function (res) {
                    $.each(res.data.spec, function (index, item){
                        renderSpec(item)
                    })
                })
            })
        }
    }
    return Controller;
})