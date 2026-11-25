/*
 * Name: skuTable
 * Author: cshaptx4869
 * Project: https://github.com/cshaptx4869/skuTable
 */
layui.define(['jquery', 'form', 'aliUpload', 'layer', 'sortable', 'common'], function (exports) {
    "use strict";
    var $ = layui.jquery,
        form = layui.form,
        layer = layui.layer,
        common = layui.common,
        MOD_NAME = 'regionSelect';

    //工具类
    class Util {

        static config = {
            shade: [0.02, '#000'],
            time: 2000
        };

        static msg = {
            // 成功消息
            success: function (msg, callback = null) {
                return layer.msg(msg, {
                    icon: 1,
                    shade: Util.config.shade,
                    scrollbar: false,
                    time: Util.config.time,
                    shadeClose: true
                }, callback);
            },
            // 失败消息
            error: function (msg, callback = null) {
                return layer.msg(msg, {
                    icon: 2,
                    shade: Util.config.shade,
                    scrollbar: false,
                    time: Util.config.time,
                    shadeClose: true
                }, callback);
            },
            // 警告消息框
            alert: function (msg, callback = null) {
                return layer.alert(msg, {end: callback, scrollbar: false});
            },
            // 对话框
            confirm: function (msg, ok, no) {
                var index = layer.confirm(msg, {title: '操作确认', btn: ['确认', '取消']}, function () {
                    typeof ok === 'function' && ok.call(this);
                }, function () {
                    typeof no === 'function' && no.call(this);
                    common.msg.close(index);
                });
                return index;
            },
            // 消息提示
            tips: function (msg, callback = null) {
                return layer.msg(msg, {
                    time: Util.config.time,
                    shade: Util.config.shade,
                    end: callback,
                    shadeClose: true
                });
            },
            // 加载中提示
            loading: function (msg, callback = null) {
                return msg ? layer.msg(msg, {
                    icon: 16,
                    scrollbar: false,
                    shade: Util.config.shade,
                    time: 0,
                    end: callback
                }) : layer.load(2, {time: 0, scrollbar: false, shade: Util.config.shade, end: callback});
            },
            // 输入框
            prompt: function (option, callback = null) {
                return layer.prompt(option, callback);
            },
            // 关闭消息框
            close: function (index) {
                return layer.close(index);
            }
        };

        static request = {
            post: function (option, ok, no, ex) {
                return common.request.ajax('post', option, ok, no, ex);
            },
            get: function (option, ok, no, ex) {
                return common.request.ajax('get', option, ok, no, ex);
            },
            ajax: function (type, option, ok, no, ex) {
                type = type || 'get';
                option.url = option.url || '';
                option.data = option.data || {};
                option.statusName = option.statusName || 'code';
                option.statusCode = option.statusCode || 200;
                ok = ok || function (res) {
                };
                no = no || function (res) {
                    var msg = res.msg == undefined ? '返回数据格式有误' : res.msg;
                    common.msg.error(msg);
                    return false;
                };
                ex = ex || function (res) {
                };
                if (option.url == '') {
                    common.msg.error('请求地址不能为空');
                    return false;
                }

                var index = common.msg.loading('加载中');
                $.ajax({
                    url: option.url,
                    type: type,
                    contentType: "application/x-www-form-urlencoded; charset=UTF-8",
                    dataType: "json",
                    data: option.data,
                    timeout: 60000,
                    success: function (res) {
                        common.msg.close(index);
                        if (res[option.statusName] == option.statusCode) {
                            return ok(res);
                        } else {
                            return no(res);
                        }
                    },
                    error: function (xhr, textstatus, thrown) {
                        common.msg.error('Status:' + xhr.status + '，' + xhr.statusText + '，请稍后再试！', function () {
                            ex(xhr);
                        });
                        return false;
                    }
                });
            }
        };
    }

    class RegionSelect {
        data = {};
        options = {
            typeElemId: 'fairy-type',
            provinceElemId: 'fairy-province',
            cityElemId: 'fairy-city',
            areaElemId: 'fairy-area',
            regionUrl: '',
            typeArrConfigUrl: '',
        };

        constructor(options) {
            //初始化省
            this.options = $.extend(this.options, options);
            this.ready();
            this.listen();
        }

        ready() {
            common.request.get({url: this.options.regionUrl, data: {area_code: ''}}, (res) => {
                let html = '<option value="">请选择</option>'
                for (let i in res.data) {
                    let d = res.data[i]
                    html += '<option value="'+d.area_code+'">'+d.area_name+'</option>'
                }
                this.renderFormItem('省', html, this.options.provinceElemId);
                this.renderFormItem('市', '<option value="">请选择</option>', this.options.cityElemId);
                this.renderFormItem('区', '<option value="">请选择</option>', this.options.areaElemId);
            })
            common.request.get({url: this.options.typeArrConfigUrl, data:{name: 'shop_type'}}, (res) => {
                var arr = this.options.typeElemId.split('-')
                var target_name = arr[1] ? arr[1] : '';
                let html = ''
                for (let i in res.data) {
                    let d = res.data[i]
                    html += `<input ${i == '0' ? 'checked' : ''} type="radio" name="${target_name}" title="${d.name}" value="${d.id}">`
                }
                this.radioFormItem('类型', html, this.options.typeElemId);
            })
        }

        listen() {
            var that = this;

            /**
             * 监听省选择
             */
            form.on('select(fairy-province)', function (data) {
                that.data.area_code = data.value;
                if (data.value === '') {
                    that.data.cityData = [];
                    that.data.areaData = [];
                } else {
                    common.request.get({url: that.options.regionUrl, data: {area_code: data.value}}, (res) => {
                        let html = '<option value="">请选择</option>'
                        for (let i in res.data) {
                            let d = res.data[i]
                            html += '<option value="'+d.area_code+'">'+d.area_name+'</option>'
                        }
                        that.renderFormItem('市', html, that.options.cityElemId);
                        that.renderFormItem('区', '<option value="">请选择</option>', that.options.areaElemId);
                    });
                    that.data.areaData = [];
                }
            });

            /**
             * 监听市选择
             */
            form.on('select(fairy-city)', function (data) {
                that.data.area_code = data.value;
                if (data.value === '') {
                    that.data.cityData = [];
                    that.data.areaData = [];
                } else {
                    common.request.get({url: that.options.regionUrl, data: {area_code: data.value}}, (res) => {
                        let html = '<option value="">请选择</option>'
                        for (let i in res.data) {
                            let d = res.data[i]
                            html += '<option value="'+d.area_code+'">'+d.area_name+'</option>'
                        }
                        that.renderFormItem('区', html, that.options.areaElemId);
                    });
                    that.data.areaData = [];
                }

            });
        }
        renderFormItem(label, content, target) {
            var arr = target.split('-')
            var target_name = arr[1] ? arr[1] : '';
            let html = '';
            html += `<label class="layui-form-label">${label ? label : ''}</label>`;
            html += '<div class="layui-input-inline">';
            html += `<select lay-filter="${target ? target : ''}" name="`+target_name+`">`;
            html += content;
            html += '</select>';
            html += '</div>';
            $(`#${target}`).html(html);
            form.render();
        }

        radioFormItem(label, content, target) {
            let html = '';
            html += `<label class="layui-form-label">${label ? label : ''}</label>`;
            html += '<div class="layui-input-inline">';
            html += content;
            html += '</div>';
            $(`#${target}`).html(html);
            form.render();
        }
    }


    exports(MOD_NAME, {
        render: function (options) {
            return new RegionSelect(options);
        }
    })
});
