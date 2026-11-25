define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'system/config/arr',
        add_url: 'system/config/arr/add',
        edit_url: 'system/config/arr/edit',
        save_url: 'system/config/arr/save',
        modify_url: 'system/config/arr/modify',
        delete_url: 'system/config/arr/delete',
        arr_config_url: 'config/arr',
    };

    var Controller = {
        index: function () {
            common.table.render({
                init: init,
                cols: [[
                    {type: 'checkbox', fixed: 'left'},
                    /*{field: 'id', width: 80, title: 'ID'},*/
                    {field: 'field', fixed: 'left', width: 150, title: '参数名', sort:true, search: true},
                    {field: 'name', width: 135, title: '参数别名', search: true},
                    {
                        field: 'is_lang',
                        width: 85,
                        title: '多语言',
                        templet: function (d) {
                            return d.is_lang ? '<span class="layui-badge layui-bg-green">启用</span>' : '<span class="layui-badge-rim">不启用</span>';
                        },
                    },
                    {field: 'value', title: '参数值', minWidth: 380},
                    {
                        field: 'status',
                        title: '状态',
                        width: 90,
                        tips: '启用|禁用',
                        templet: common.table.switch
                    },
                    {
                        width: 120,
                        fixed: 'right',
                        title: '操作',
                        sort: false,
                        field: 'id',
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
            layui.use([], function () {
                let $ = layui.$
                form = layui.form;

                let language = [];
                common.request.get({
                    url: common.url(init.arr_config_url, {
                        name: 'language',
                        desc: true
                    })
                }, function (res) {
                    language = res.data;
                })
                $('#layui-btn-addRow').on('click', function (e) {
                    let count = 1 + Math.round(Math.random() * 99999) // 随机数
                    let is_key = $('#is_key').val()
                    let is_lang = $('#is_lang').val()
                    let display = ''
                    if (is_key !== '1') {
                        display = ' style="display:none"'
                    }
                    let html = `
                        <tr>
                            <td style="width: 20px;"><i class="layui-icon layui-icon-close" lay-tips="点击删除" style="cursor: pointer"></i></td>
                            <td class="key"  ${display}>
                               <input class="layui-input input" name="value[${count}][key]" lay-tips="请输入字段键" type="text" />
                            </td>`;
                    language.forEach(function (v) {
                        var cls = '';
                        if (v.id != 'zh-cn') {
                            cls = `class="lang-td"`;
                            if (is_lang == 0) {
                                cls += ` style="display: none"`;
                            }
                        }
                        html += `<td ` + cls + `>
                               <input class="layui-input input value" name="value[${count}][` + v.id + `][value]" lay-tips="请输入对应[` + v.id + `]语言的字段值" type="text"/>
                            </td>`;
                    })
                    html += `</tr>`;
                    $('#tbody').append(html);
                    $('.layui-icon-close').on('click', function (e) {
                        $(this).parent().parent().remove()
                    });
                });
                $('.layui-icon-close').on('click', function (e) {
                    $(this).parent().parent().remove()
                });
                form.on('radio(key-radio-filter)', function (data) {
                    var elem = data.elem; // 获得 radio 原始 DOM 对象
                    var is_key = elem.value; // 获得 radio 值
                    $('#is_key').val(is_key)
                    let key = $('.key')
                    if (is_key === '0') {
                        key.hide('fast')
                    } else {
                        key.show('fast')
                    }
                });
                //多语言选项控制
                form.on('radio(lang-radio-filter)', function (data) {
                    var elem = data.elem; // 获得 radio 原始 DOM 对象
                    var is_lang = elem.value; // 获得 radio 值
                    $('#is_lang').val(is_lang);
                    $('.lang-td').each(function () {
                        if (is_lang === '0') {
                            $(this).hide('fast')
                        } else {
                            $(this).show('fast')
                        }
                    });
                });
                common.listen();
            });
        },
        edit: function () {
            layui.use([], function () {
                let $ = layui.$
                form = layui.form;

                let language = [];
                common.request.get({
                    url: common.url(init.arr_config_url, {
                        name: 'language',
                        desc: true
                    })
                }, function (res) {
                    language = res.data;
                })
                $('#layui-btn-addRow').on('click', function (e) {
                    let count = 1 + Math.round(Math.random() * 99999) // 随机数
                    let is_key = $('#is_key').val()
                    let is_lang = $('#is_lang').val()
                    let display = ''
                    if (is_key !== '1') {
                        display = ' style="display:none"'
                    }
                    let html = `
                        <tr>
                            <td style="width: 20px;"><i class="layui-icon layui-icon-close" lay-tips="点击删除" style="cursor: pointer"></i></td>
                            <td class="key"  ${display}>
                               <input class="layui-input input" name="value[${count}][key]" lay-tips="请输入字段键" type="text" />
                            </td>`;
                    language.forEach(function (v) {
                        var cls = '';
                        if (v.id != 'zh-cn') {
                            cls = `class="lang-td"`;
                            if (is_lang == 0) {
                                cls += ` style="display: none"`;
                            }
                        }
                        html += `<td ` + cls + `>
                       <input class="layui-input input value" name="value[${count}][` + v.id + `][value]" lay-tips="请输入对应[` + v.id + `]语言的字段值" type="text"/>
                    </td>`;
                    });
                    html += `</tr>`;
                    $('#tbody').append(html);
                    $('.layui-icon-close').on('click', function (e) {
                        $(this).parent().parent().remove()
                    });
                });
                $('.layui-icon-close').on('click', function (e) {
                    $(this).parent().parent().remove()
                });
                //键值启用控制
                form.on('radio(key-radio-filter)', function (data) {
                    var elem = data.elem; // 获得 radio 原始 DOM 对象
                    var is_key = elem.value; // 获得 radio 值
                    $('#is_key').val(is_key)
                    let key = $('.key')
                    if (is_key === '0') {
                        key.hide('fast')
                    } else {
                        key.show('fast')
                    }
                });
                //多语言选项控制
                form.on('radio(lang-radio-filter)', function (data) {
                    var elem = data.elem; // 获得 radio 原始 DOM 对象
                    var is_lang = elem.value; // 获得 radio 值
                    $('#is_lang').val(is_lang);
                    $('.lang-td').each(function () {
                        if (is_lang === '0') {
                            $(this).hide('fast')
                        } else {
                            $(this).show('fast')
                        }
                    });
                });
                common.listen();
            });
        },
    }
    return Controller;
})