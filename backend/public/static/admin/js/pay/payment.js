define([], function () {
    var common = layui.common;
    var init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'pay/payment',
        add_url: 'pay/payment/add',
        edit_url: 'pay/payment/edit',
        save_url: 'pay/payment/save',
        delete_url: 'pay/payment/delete',
        modify_url: 'pay/payment/modify',
        coin_url: 'pay/payment/coin',
    };

    var Controller = {
        index: function () {
            let options = {
                init: init,
                lineStyle: 'height:75px',
                toolbar: ['refresh','add'],
                url: common.url(init.index_url),
                cols: [[
                    // {field: 'id', width: 50, title: 'ID'},
                    {field: 'logo.url', fixed: 'left', imageHeight: 40, minWidth: 50, title: 'Logo', templet: common.table.image},
                    {field: 'title', fixed: 'left', minWidth: 110, title: '标题', search: true},
                    {field: 'coin_id', minWidth: 150, title: '币种/支付类型', templet: function(d){
                            return d.coin_name;
                        },
                        search: 'xmSelect',
                        searchUrl:common.url(init.coin_url),
                        parasData:(res) => {
                            let temp = []
                            res.data.map((v,i) => {
                                temp.push({name: v.name_cn, value: v.id})
                            })
                            return temp
                        }
                    },
                    {field: 't_coin_id', minWidth: 180, title: '组合支付币种', templet: function(d){
                            return d.payment_name;
                        }
                    },
                    {field: 'ratio', minWidth: 150, title: '主币支付比例(%)'},
                    {field: 'qrcode.url', title: '收款码图片', imageHeight: 40, minWidth: 100, templet: common.table.image},
                    {field: 'sort', minWidth: 80, title: '排序', edit: true},
                    {field: 'app', minWidth: 150, title: '显示端', templet: function(d){
                            return d.app_name;
                        }
                    },
                    {
                        field: 'status',
                        title: '状态',
                        width: 90,
                        tips: '启用|禁用',
                        templet: common.table.switch
                    },
                    {
                        width: 115,
                        title: '操作',
                        field: 'id',
                        fixed: 'right',
                        align:'center',
                        templet: common.table.tool,
                        operat: [
                            'edit',
                            'delete'
                        ]
                    }

                ]],
            };

            let payment = common.table.render(options);
            let element = layui.element;
            // 切换事件
            element.on('tab(order)', function(obj){
                let tab = this.getAttribute('lay-id');
                options.url = common.url(init.index_url, {tab: tab});
                (tab === 'tax') ? layui.$('#c-status').parent().parent().show() : layui.$('#c-status').parent().parent().hide();//是否显示搜索状态
                payment.reload(options);

            });

            common.listen();
        },
        add: function () {
            layui.use(['aliUpload','form'], function () {
                let $ = layui.$
                    , aliUpload = layui.aliUpload
                    ,form = layui.form
                let params = {'area': 'adv', 'type': 0}
                aliUpload.render(params);
                // 监听下拉选择变动事件
                form.on('select(coin_select)', function(data){
                    let coin_id = data.value;
                    if(coin_id > 99){
                        //收款码显示
                        $("#qrcode").show();
                    }else{
                        $("#qrcode").hide();
                    }
                    let child = $(".t_coin_id input[type=checkbox]");
                    child.each(function (index, item) {
                        item.disabled = false;
                        //外部币种 不允许组合支付
                        if((coin_id >= 99 && item.value >= 99) || (coin_id === item.value)){
                            item.checked = false;
                            item.disabled = true;
                        }
                    });
                    form.render();

                });
                //必须选择组合支付方式才能进行填写支付比例
                form.on('checkbox(t_coin_id)', function(data){
                    let obj = $("#ratio");
                    if(data.elem.checked === false){
                        let flag = true;
                        let child = $(".t_coin_id input[type=checkbox]");
                        child.each(function (index, item) {
                            if(item.checked === true){
                                flag = false;
                            }
                        });
                        if(flag === true){
                            obj.val(0);
                            obj.addClass('layui-btn-disabled');
                            obj.prop('disabled', true);
                        }
                    }else{
                        obj.removeClass('layui-btn-disabled');
                        obj.prop('disabled', false);
                    }
                });
                form.verify({
                    numberRange: function(value, item){
                        if(value > 100 || value < 0){
                            return '输入值必须在0到100之间';
                        }
                    }
                });
                common.listen();
            })
        },
        edit: function () {
            layui.use(['aliUpload','form'], function () {
                let $ = layui.$
                    , aliUpload = layui.aliUpload
                    ,form = layui.form
                let params = {'area': 'adv', 'type': 0}
                aliUpload.render(params);
                // 监听下拉选择变动事件
                form.on('select(coin_select)', function(data){
                    let coin_id = data.value;
                    if(coin_id > 99){
                        //收款码显示
                        $("#qrcode").show();
                    }else{
                        $("#qrcode").hide();
                    }
                    let child = $(".t_coin_id input[type=checkbox]");
                    child.each(function (index, item) {
                        item.disabled = false;
                        //外部币种 不允许组合支付
                        if((coin_id >= 99 && item.value >= 99) || (coin_id === item.value)){
                            item.checked = false;
                            item.disabled = true;
                        }
                    });
                    form.render();

                });
                //必须选择组合支付方式才能进行填写支付比例
                form.on('checkbox(t_coin_id)', function(data){
                    let obj = $("#ratio");
                    if(data.elem.checked === false){
                        let flag = true;
                        let child = $(".t_coin_id input[type=checkbox]");
                        child.each(function (index, item) {
                            if(item.checked === true){
                                flag = false;
                            }
                        });
                        if(flag === true){
                            obj.val(0);
                            obj.addClass('layui-btn-disabled');
                            obj.prop('disabled', true);
                        }
                    }else{
                        obj.removeClass('layui-btn-disabled');
                        obj.prop('disabled', false);
                    }
                });
                form.verify({
                    ratioRange: function(value, item){
                        if(value > 100 || value < 0){
                            return '输入值必须在0到100之间';
                        }
                    }
                });
                common.listen();
            })
        },
        delete: function () {
            common.listen();
        }
    }
    return Controller;
})