define([], function () {
    let common = layui.common;
    let init = {
        table_elem: '#currentTable',
        table_render_id: 'currentTableRenderId',
        index_url: 'mall/order',
        payorder_url: 'mall/order/payList',
        info_url: 'mall/order/info',
        cancel_url: 'mall/order/cancel',
        sync_url: 'mall/order/sync_express',
        sync_virtual_url: 'mall/order/sync_virtual',
        self_pickup_url: 'mall/order/self-pickup-ship',
        //shop_url: 'shop/json',
        store_url: 'store/json',
        batch_ship_url: 'mall/order/batch/ship',
        batch_ship_post_url: 'mall/order/batch/ship/post',
        batch_ship_orders_url: 'mall/order/batch-ship-orders',
        export_ship_url: 'mall/order/export/ship',
        ship_url: 'mall/order/ship',
        use_url: 'mall/order/use',
        mall_area_url: 'mall/order/mall/area',
        arr_config_url: 'config/arr',
    };
    let index_table_search_filter = '';

    // 统一的「可发货行」判定（与后端 OrderService::shipGoods / getGoodsList 保持同一口径）：
    // 必须同时满足 —— 需要物流发货(need_ship=1)、非虚拟商品、仍有剩余数量
    function isShippable(row) {
        if (!row) return false;
        if (parseInt(row.need_ship, 10) !== 1) return false;
        if (parseInt(row.is_virtual, 10) === 1) return false;
        return parseInt(row.remaining, 10) > 0;
    }

    let Controller = {
        isShippable: isShippable,
        index: function () {
            let options = {
                init: init,
                url: common.url(init.index_url),
                cols: [[
                    {type: 'checkbox'},
                    {field: 'id', width: 50, title: 'ID'},
                    {field: 'username', minWidth: 110, title: '用户编号', sort: true, search: true},
                    {
                        field: 'user.mobile', minWidth: 160, title: '手机号', search: true,
                        templet: function (d) {
                            var u = d.user || {};
                            var m = u.mobile ? u.mobile : '<span style="color:#999">未绑定</span>';
                            var e = u.email ? u.email : '<span style="color:#999">未绑定</span>';
                            return '<div style="font-size:12px;line-height:1.4;padding:2px 0;">'
                                + '<div style="white-space:nowrap;">手机：' + m + '</div>'
                                + '<div style="white-space:nowrap;">邮箱：' + e + '</div>'
                                + '</div>';
                        }
                    },
                    {field: 'user.email', minWidth: 0, title: '邮箱号', search: true, hide: true},
                    /*{
                        field: 'area_code',
                        title: '主题区',
                        width: 110,
                        templet: function(d){
                            return d.area_code_name;
                        },
                        search: 'xmSelect',
                        searchUrl: common.url(init.mall_area_url),
                        parasData: (res) => {
                            let temp = []
                            res.data.map((v, i) => {
                                temp.push({name: v.area_name, value: v.area_code})
                            })
                            return temp
                        }
                    },*/
                    {
                        field: 'goods_type',
                        title: '商品类型',
                        minWidth: 100,
                        templet: function(d){
                            // 礼包独立标识优先展示（新订单 goods_type 收敛为 0/1）
                            if (d.is_gift == 1) {
                                return '<span class="layui-badge layui-bg-green">礼包</span>';
                            }
                            switch (d.goods_type) {
                                case 1:
                                    return '<span class="layui-badge layui-bg-red">'+d.goods_type_name+'</span>';
                                case 2:
                                    return '<span class="layui-badge layui-bg-green">'+d.goods_type_name+'</span>';
                                case 3:
                                    return '<span class="layui-badge layui-bg-orange">'+d.goods_type_name+'</span>';
                                case 4:
                                    return '<span class="layui-badge layui-bg-blue">'+d.goods_type_name+'</span>';
                                default:
                                    return '<span>'+d.goods_type_name+'</span>';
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
                    {
                        // 礼包订单筛选（独立标识 is_gift，取代历史 goods_type∈{2,3} 判定）
                        field: 'is_gift',
                        title: '是否礼包',
                        width: 110,
                        hide: true,
                        templet: function(d){
                            if (d.is_gift == 1) {
                                return '<span class="layui-badge layui-bg-green">礼包订单</span>';
                            }
                            return '<span class="layui-badge layui-bg-gray">非礼包</span>';
                        },
                        search: 'xmSelect',
                        selectList: {'1': '礼包订单', '0': '非礼包订单'}
                    },
                    {
                        // 物流属性筛选（need_shipping：1 含实物需物流 / 0 纯虚拟免物流）
                        field: 'need_shipping',
                        title: '物流属性',
                        width: 130,
                        templet: function(d){
                            if (d.need_shipping == 1) {
                                return '<span class="layui-badge layui-bg-blue">含实物需物流</span>';
                            }
                            if (d.need_shipping == 0 || d.need_shipping === '0') {
                                return '<span class="layui-badge layui-bg-gray">纯虚拟免物流</span>';
                            }
                            return '<span style="color:#999">-</span>';
                        },
                        search: 'xmSelect',
                        selectList: {'1': '含实物需物流', '0': '纯虚拟免物流'}
                    },
                    {
                        field: 'paid_stage',
                        title: '支付阶段',
                        width: 140,
                        search: 'xmSelect',
                        selectList: {'2': '已付清', '1': '已付定金待尾款', '0': '未支付'},
                        templet: function(d){
                            if (d.is_gift != 1 && d.goods_type !== 2 && d.goods_type !== 3) {
                                return '<span style="color:#999">-</span>';
                            }
                            if (d.paid_stage === 2) {
                                return '<span class="layui-badge layui-bg-green">已付清</span>';
                            }
                            if (d.paid_stage === 1) {
                                return '<span class="layui-badge layui-bg-orange">已付订金·待尾款</span>';
                            }
                            return '<span class="layui-badge layui-bg-gray">未支付</span>';
                        }
                    },
                    {
                        field: 'deposit_amount',
                        title: '订金/尾款',
                        width: 150,
                        templet: function(d){
                            if (d.is_gift != 1 && d.goods_type !== 2 && d.goods_type !== 3) {
                                return '<span style="color:#999">-</span>';
                            }
                            return '订金 ¥' + (d.deposit_amount ?? 0) + '<br>尾款 ¥' + (d.balance_amount ?? 0);
                        }
                    },
                    {field: 'order_sn', minWidth: 180, title: '订单编号', sort: true, search: true,templet: function(d){
                            return d.order_sn+'\t';
                        }},
                    {field: 'quantity', minWidth: 110, title: '商品总数'},
                    {field: 'total', minWidth: 110, title: '商品总额', sort: true},
                    /*{field: 'de_money', minWidth: 110, title: '抵扣金额'},*/
                    {field: 'postage', minWidth: 110, title: '运费'},
                    {field: 'finish', minWidth: 110, title: '实付金额', sort: true},
                    {
                        field: 'status',
                        title: '状态',
                        minWidth: 100,
                        templet: function(d){
                            return d.status_name;
                        },
                        search: 'xmSelect',
                        searchUrl: common.url(init.arr_config_url, {name: 'order_status'}),
                        parasData: (res) => {
                            let temp = []
                            res.data.map((v, i) => {
                                temp.push({name: v.name, value: v.id})
                            })
                            return temp
                        }
                    },
                    /*{field: 'remarks', minWidth: 200, title: '备注留言'},*/
                    {
                        field: 'pay_time',
                        title: '支付时间',
                        width: 170,
                        search: 'range',
                        sort: true
                    },
                    {
                        field: 'create_time',
                        title: '时间',
                        width: 170,
                        search: 'range',
                        sort: true
                    },
                    {
                        width: 185,
                        title: '操作',
                        fixed: 'right',
                        templet: common.table.tool,
                        operatWhere: {
                            cancel: (d) => {
                                // 条件判断
                                if (d.status === 0 && d.status_cx === 0) {
                                    return true;
                                }
                                return false;
                            },
                            sync: (d) => {
                                // 条件判断
                                if (d.status === 3 && d.status_cx === 0) {
                                    return true;
                                }
                                return false;
                            },
                            shipGoods: (d) => {
                                // 条件判断
                                // 用行级 has_unshipped 而非订单级 ship_remaining：
                                // 礼包/组合订单的订单级 ship_remaining 会提前归零，导致仍有未发商品时按钮被误隐藏
                                if (d.status_cx === 0 && d.has_unshipped > 0 && (d.status === 2 || d.status === 3)) {
                                    return true;
                                }
                                return false;
                            },
                            used: (d) => {
                                // 条件判断（礼包使用：is_gift 新标识或历史 goods_type=2）
                                if ((d.is_gift == 1 || d.goods_type === 2) && d.status >= 2 && d.used === 0) {
                                    return true;
                                }
                                return false;
                            }
                        },
                        operat: [
                            [{
                                text: '查看详情',
                                url: init.info_url,
                                method: 'open',
                                auth: 'info',
                                class: 'layui-btn layui-btn-xs layui-btn-normal',
                                extend: 'data-full="true"',
                            }],
                            [{
                                text: '发货',
                                url: init.info_url,
                                method: 'open',
                                auth: 'shipGoods',
                                class: 'layui-btn layui-btn-xs layui-btn-normal',
                                extend: 'data-full="true"',
                            }],
                            [{
                                title: '确定要取消此订单吗？',
                                text: '取消订单',
                                url: init.cancel_url,
                                method: 'get',
                                auth: 'cancel',
                                class: 'layui-btn layui-btn-xs layui-btn-normal',
                                extend: 'data-full="true"',
                            }],
                            [{
                                text: '同步物流',
                                url: init.sync_url,
                                method: 'get',
                                auth: 'sync',
                                class: 'layui-btn layui-btn-xs layui-btn-normal',
                                extend: 'data-full="true"',
                            }],
                            [{
                                text: '使用',
                                title: '使用此订单？',
                                url: init.use_url,
                                method: 'post',
                                auth: 'used',
                                class: 'layui-btn layui-btn-xs layui-btn-normal',
                                extend: 'data-full="true"',
                            }]
                        ]
                    }
                ]],
                toolbar: ['refresh',
                    [{
                        // 导出待发货订单：需勾选订单，弹窗确认范围后导出 CSV（供线下发货）
                        // method:'none' → 不绑定内置行为，由下方自定义监听处理
                        text: '导出待发货订单',
                        method: 'none',
                        auth: 'export',
                        class: 'layui-btn layui-btn-sm layui-btn-normal',
                        extend: 'id="bsExportBtn" title="勾选订单后导出待发货明细（导出文件可直接填写后上传）"',
                    }],
                    [{
                        // 上传已发货商品明细：不需勾选，常显；打开无参独立页面，可刷新/收藏/隔天再传
                        text: '上传已发货商品明细',
                        method: 'open',
                        url: init.batch_ship_url,
                        auth: 'batchShip',
                        class: 'layui-btn layui-btn-sm',
                        extend: 'id="bsUploadBtn"',
                    }],
                    [{
                        // 直接发货通道（不走 Excel），保持不动
                        text: '批量发货（已选）',
                        method: 'none',
                        auth: 'batchShipOrders',
                        class: 'layui-btn layui-btn-sm',
                        extend: 'id="bsSelectedBtn"',
                    }],
                ],
            };
            let order = common.table.render(options);

            // 「导出待发货订单」：勾选订单 → 弹窗确认范围 → 导出待发货明细
            layui.$(document).off('click', '#bsExportBtn').on('click', '#bsExportBtn', function () {
                Controller.exportPendingShip();
            });

            // 「上传已发货商品明细」：method:'open' 由内置 data-open 打开独立上传页（无需勾选，始终可用）

            // 「批量发货（已选）」：读取勾选订单 → 统一快递 + 逐单单号 → 批量发货
            layui.$(document).off('click', '#bsSelectedBtn').on('click', '#bsSelectedBtn', function () {
                Controller.batchShipSelected();
            });

            let element = layui.element;
            // 切换事件
            element.on('tab(order)', function(obj){
                let tab = this.getAttribute('lay-id');
                options.url = common.url(init.index_url, {tab: tab});
                (tab === '0') ? layui.$('#c-status').parent().parent().show() : layui.$('#c-status').parent().parent().hide();//是否显示搜索状态
                order.reload(options);

            });
            index_table_search_filter = options.id+'_filter';
            common.listen();
        },

        // 「导出待发货订单」：需勾选订单 → 弹窗回显范围 → 导出 CSV
        exportPendingShip: function () {
            let table = layui.table;
            let checked = table.checkStatus(init.table_render_id).data || [];
            if (checked.length <= 0) {
                common.msg.error('请先勾选要发货的订单');
                return;
            }
            // 剔除不可发货订单（已取消 / 无未发商品 / 非待发货·部分发货）
            let rows = [];
            let skipped = 0;
            checked.forEach(function (d) {
                if (Controller.isOrderShippable(d)) {
                    rows.push(d);
                } else {
                    skipped++;
                }
            });
            if (rows.length <= 0) {
                common.msg.error('已勾选的订单均不可发货（需为待发货/部分发货且仍有未发商品）');
                return;
            }
            Controller.openExportDialog(rows, skipped);
        },

        // 导出弹窗：回显导出范围 + 【导出待发货明细】/【下载发货模板】
        openExportDialog: function (rows, skipped) {
            let layer = layui.layer;
            let snHtml = rows.slice(0, 50).map(function (d) {
                return '<span class="bs-sn">' + d.order_sn + '</span>';
            }).join('');
            if (rows.length > 50) {
                snHtml += '<span class="bs-sn-more">…等共 ' + rows.length + ' 个订单</span>';
            }
            let body = '<style>'
                + '.bs-dlg{padding:16px 18px;}'
                + '.bs-dlg-tip{font-size:14px;color:#333;margin-bottom:10px;}'
                + '.bs-dlg-tip b{color:#FF5722;font-size:16px;}'
                + '.bs-dlg-sns{max-height:150px;overflow:auto;display:flex;flex-wrap:wrap;gap:6px;'
                + 'background:#F7F9FC;border-radius:4px;padding:10px 12px;margin-bottom:12px;}'
                + '.bs-sn{font-family:monospace;background:#fff;border:1px solid #e6e6e6;border-radius:3px;padding:1px 6px;color:#666;font-size:12px;}'
                + '.bs-sn-more{color:#999;font-size:12px;align-self:center;}'
                + '.bs-dlg-note{background:#fff7e6;border-left:3px solid #FFB800;border-radius:3px;padding:8px 12px;}'
                + '.bs-dlg-note p{margin:4px 0;font-size:12px;color:#8a6d00;line-height:1.8;}'
                + '</style>'
                + '<div class="bs-dlg">'
                + '<div class="bs-dlg-tip">本次将导出 <b>' + rows.length + '</b> 个订单的待发货明细'
                + (skipped > 0 ? '（已忽略 ' + skipped + ' 个不可发货订单）' : '') + '。</div>'
                + '<div class="bs-dlg-sns">' + snHtml + '</div>'
                + '<div class="bs-dlg-note">'
                + '<p>· 导出文件前 5 列为「订单号 / 订单明细ID / 发货数量 / 快递公司 / 快递单号」，<b>可直接填写后上传</b>；「发货数量」已按待发数量预填，未发运的行<b>不填快递公司 / 快递单号</b>即可，上传时会自动跳过。</p>'
                + '<p>· 发货可跨小时或跨天：稍后通过工具栏【上传已发货商品明细】上传即可，<b>无需重新勾选订单</b>。</p>'
                + '</div>'
                + '</div>';
            layer.open({
                type: 1,
                title: '导出待发货订单',
                area: ['680px', 'auto'],
                content: body,
                btn: ['导出待发货明细', '下载发货模板', '取消'],
                yes: function (idx) {
                    Controller.runExport(rows, idx);
                },
                btn2: function () {
                    layui.table.exportFile(
                        ['订单号', '订单明细ID', '发货数量', '快递公司', '快递单号'],
                        [['240717112558351964' + '\t', '15', '2', '顺丰速运', 'SF202408211135']],
                        {type: 'csv', title: '发货模板'}
                    );
                    return false; // 保持弹窗打开，便于继续导出
                },
                btn3: function (idx) {
                    layer.close(idx);
                }
            });
        },

        // 执行导出：POST export/ship（范围=勾选订单），前端生成 CSV
        runExport: function (rows, layerIndex) {
            let layer = layui.layer;
            let table = layui.table;
            let $ = layui.$;
            let ids = rows.map(function (d) { return d.id; }).join(',');
            common.request.post({
                url: common.url(init.export_ship_url),
                data: {order_ids: ids}
            }, function (res) {
                let list = res.data || [];
                if (!list.length) {
                    layer.alert('所选订单暂无待发货明细，请确认订单状态与未发数量', {icon: 2});
                    return;
                }
                // 长数字防科学计数：追加制表符
                $.each(list, function (i, v) {
                    list[i]['order_sn'] = v['order_sn'] + '\t';
                    list[i]['shipping_tel'] = v['shipping_tel'] + '\t';
                });
                let ts = new Date()
                    , pad = function (n) { return (n < 10 ? '0' : '') + n; }
                    , name = '待发货明细_' + ts.getFullYear() + pad(ts.getMonth() + 1) + pad(ts.getDate())
                        + pad(ts.getHours()) + pad(ts.getMinutes());
                // title 顺序必须与后端 getExportShipJsonList() 的键顺序一致
                let title = ['订单号', '订单明细ID', '发货数量', '快递公司', '快递单号',
                    '店铺', '商品名称', '商品规格', '收件人', '收件人电话', '收件人地址'];
                table.exportFile(title, list, {type: 'csv', title: name});
                layer.close(layerIndex);
                common.msg.success('已导出 ' + list.length + ' 行待发货明细，填写后通过【上传已发货商品明细】上传');
            }, function (res) {
                common.msg.error((res && res.msg) || '导出失败，请刷新页面后重试');
            });
        },

        // 订单级「可批量发货」判定：未取消 && 仍有未发商品 && 待发货(2)/已发货(3)
        isOrderShippable: function (d) {
            return parseInt(d.status_cx, 10) === 0
                && parseInt(d.has_unshipped, 10) > 0
                && (parseInt(d.status, 10) === 2 || parseInt(d.status, 10) === 3);
        },

        // 批量发货（已选）：统一快递公司 + 逐单单号，一次性提交
        batchShipSelected: function () {
            let table = layui.table;
            let layer = layui.layer;
            let form = layui.form;
            let $ = layui.$;

            let checked = (table.checkStatus(init.table_render_id).data || []);
            let rows = [];
            let skipped = 0;
            checked.forEach(function (d) {
                if (Controller.isOrderShippable(d)) {
                    rows.push(d);
                } else {
                    skipped++;
                }
            });
            if (rows.length <= 0) {
                common.msg.error('请先勾选「待发货 / 部分发货」且仍有未发商品的订单');
                return;
            }
            if (skipped > 0) {
                layer.msg('已忽略 ' + skipped + ' 个不可发货的订单', {icon: 0, time: 2000});
            }
            // 快递公司来自列表页隐藏 select#expressOptionsSource（服务端 volist 渲染，规避模板转义）
            let expressOpts = '';
            layui.$('#expressOptionsSource option').each(function () {
                let v = layui.$(this).val();
                if (v === undefined || v === null || v === '') {
                    return;
                }
                expressOpts += '<option value="' + v + '">' + layui.$(this).text() + '</option>';
            });
            if (!expressOpts) {
                common.msg.error('暂无可用快递公司，请先在「快递公司」中维护');
                return;
            }

            let body = '<div style="padding:16px 18px;max-height:560px;overflow:auto;">'
                + '<div class="layui-form" lay-filter="bsForm">'
                + '  <div class="layui-form-item">'
                + '    <label class="layui-form-label">统一快递</label>'
                + '    <div class="layui-input-block">'
                + '      <select name="bs_express_code" lay-filter="bs_express_code" lay-verify="required">'
                + '        <option value="">请选择快递公司</option>' + expressOpts
                + '      </select>'
                + '    </div>'
                + '  </div>'
                + '  <div class="layui-form-item">'
                + '    <label class="layui-form-label">批量单号</label>'
                + '    <div class="layui-input-block">'
                + '      <div class="layui-inline" style="width:60%;margin-right:0;">'
                + '        <input type="text" id="bsCommonNumber" class="layui-input" placeholder="（可选）所有订单使用同一单号">'
                + '      </div>'
                + '      <button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="bsFillAll">应用到全部</button>'
                + '    </div>'
                + '  </div>'
                + '</div>'
                + '<table class="layui-table" lay-size="sm" style="margin-top:6px;">'
                + '  <thead><tr><th style="width:40%;">订单号</th><th style="width:18%;">未发商品</th><th>快递单号</th></tr></thead><tbody>';
            rows.forEach(function (d) {
                body += '<tr>'
                    + '<td style="font-family:monospace;">' + d.order_sn + '</td>'
                    + '<td>' + (d.has_unshipped > 0 ? '有未发' : '-') + '</td>'
                    + '<td><input type="text" class="layui-input bs-order-number" data-order-id="' + d.id + '" placeholder="请输入快递单号"></td>'
                    + '</tr>';
            });
            body += '</tbody></table></div>';

            layer.open({
                type: 1,
                title: '批量发货（已选 ' + rows.length + ' 个订单）',
                area: ['760px', '600px'],
                content: body,
                btn: ['确认发货', '取消'],
                success: function (layero) {
                    form.render('select');
                    $(layero).find('#bsFillAll').on('click', function () {
                        let num = $(layero).find('#bsCommonNumber').val().trim();
                        if (!num) {
                            common.msg.error('请先填写要应用的快递单号');
                            return;
                        }
                        $(layero).find('.bs-order-number').val(num);
                    });
                },
                yes: function (index, layero) {
                    let $layer = $(layero);
                    let expressCode = $layer.find('select[name="bs_express_code"]').val();
                    if (!expressCode) {
                        common.msg.error('请选择快递公司');
                        return;
                    }
                    let items = [];
                    let empty = 0;
                    $layer.find('.bs-order-number').each(function () {
                        let num = $(this).val().trim();
                        if (!num) {
                            empty++;
                            return;
                        }
                        items.push({
                            order_id: parseInt($(this).data('order-id'), 10),
                            express_code: expressCode,
                            express_number: num
                        });
                    });
                    if (empty > 0 || items.length !== rows.length) {
                        common.msg.error('每个订单都必须填写快递单号');
                        return;
                    }
                    common.request.post({
                        url: common.url(init.batch_ship_orders_url),
                        data: {items: JSON.stringify(items)}
                    }, function (res) {
                        layer.close(index);
                        Controller.renderBatchResult(res);
                    }, function (res) {
                        // 部分失败：后端仍返回逐单结果，这里照常展示
                        layer.close(index);
                        if (res && res.data && res.data.results) {
                            Controller.renderBatchResult(res);
                        } else {
                            common.msg.error((res && res.msg) || '批量发货失败');
                        }
                    });
                }
            });
        },

        // 渲染批量发货结果（成功/失败汇总 + 逐单结果）
        renderBatchResult: function (res) {
            let layer = layui.layer;
            let d = (res && res.data) || {};
            let results = d.results || [];
            let html = '<div style="padding:14px 16px;max-height:520px;overflow:auto;">';
            if (d.total !== undefined) {
                html += '<div style="display:flex;gap:10px;margin-bottom:12px;">'
                    + '<div style="flex:1;text-align:center;background:#F7F9FC;border-radius:4px;padding:10px 0;">'
                    + '<b style="font-size:20px;color:#1E9FFF;">' + (d.total || 0) + '</b>'
                    + '<div style="color:#999;font-size:12px;">总计</div></div>'
                    + '<div style="flex:1;text-align:center;background:#f0fbf6;border-radius:4px;padding:10px 0;">'
                    + '<b style="font-size:20px;color:#16B777;">' + (d.success || 0) + '</b>'
                    + '<div style="color:#999;font-size:12px;">成功</div></div>'
                    + '<div style="flex:1;text-align:center;background:#fff2f0;border-radius:4px;padding:10px 0;">'
                    + '<b style="font-size:20px;color:#FF5722;">' + (d.failed || 0) + '</b>'
                    + '<div style="color:#999;font-size:12px;">失败</div></div>'
                    + '</div>';
            }
            if (results.length) {
                html += '<table class="layui-table" lay-size="sm"><thead><tr>'
                    + '<th style="width:46%;">订单号</th><th>结果</th></tr></thead><tbody>';
                results.forEach(function (r) {
                    html += '<tr>'
                        + '<td style="font-family:monospace;">' + (r.order_sn || '-') + '</td>'
                        + '<td style="color:' + (r.ok ? '#16B777' : '#FF5722') + ';">'
                        + (r.ok
                            ? '<i class="layui-icon layui-icon-ok-circle"></i> ' + (r.msg || '发货成功')
                            : '<i class="layui-icon layui-icon-close-fill"></i> ' + (r.msg || '发货失败'))
                        + '</td></tr>';
                });
                html += '</tbody></table>';
            } else if (res && res.msg) {
                html += '<div style="color:#FF5722;line-height:1.8;">' + res.msg + '</div>';
            }
            html += '</div>';
            layer.open({
                type: 1,
                title: '批量发货结果',
                area: ['660px', '520px'],
                content: html,
                btn: ['关闭'],
                yes: function (idx) {
                    layer.close(idx);
                }
            });
            layui.table.reload(init.table_render_id);
        },

        info: function () {
            let id = common.getUrlParams('id')
            init.info_url = common.url(init.info_url, {id})
            let form = layui.form;
            let table = layui.table;
            let $ = layui.$;
            let lastRes = null; // 记录最近一次渲染数据，供全选监听剔除不可发货行

            // ===== 发货方式（快递 / 自提）与已选汇总 =====
            // 切换仅改变「显示 / 校验 / 按钮文案」，不清空已填内容；隐藏字段在提交时不做校验
            function applyShipMode(mode) {
                let isPickup = mode === 'self_pickup';
                $('#shipExpressBox')[isPickup ? 'hide' : 'show']();
                $('#shipPickupBox')[isPickup ? 'show' : 'hide']();
                let $btn = $('#shipSubmitBtn');
                if (!$btn.hasClass('layui-btn-disabled')) {
                    $btn.text(isPickup ? '确认自提发货' : '立即发货');
                }
                $btn.toggleClass('layui-btn-warm', isPickup);
                $('#shipModeTip').text(isPickup
                    ? '自提无需物流信息，确认后按所选商品与数量发货'
                    : '请填写快递物流信息后发货');
            }

            // 已选汇总：只统计可发货行，件数取各行「发货数量」
            function refreshShipSummary() {
                // 与提交口径一致：仅统计「可发货且本次数量 > 0」的行
                let checked = (table.checkStatus(init.table_render_id).data || []).filter(function (row) {
                    return isShippable(row) && (parseInt(row.ship_remaining, 10) || 0) > 0;
                });
                let total = 0;
                checked.forEach(function (row) {
                    total += parseInt(row.ship_remaining, 10) || 0;
                });
                $('#shipSelectedSummary').text('已选 ' + checked.length + ' 个商品，合计 ' + total + ' 件');
            }
            // 根据返回数据中某个字段来判断开启该行的编辑
            let editable = function(d){
                // 仅「需发货且非虚拟」行可编辑：礼包主商品与虚拟子项不可发货
                if (!isShippable(d)) return false;
                // 待发货数量大于0且订单状态为待发货(2)或已发货(3)时允许编辑
                if (d.remaining > 0 && (d.status == 2 || d.status == 3)) {
                    return 'text';
                }
            };
            let options ={
                init: init,
                url: common.url(init.info_url),
                css: [
                    // 对开启了编辑的单元格追加样式
                    '.layui-table-view td[data-edit]{color: #16B777;border: 1px solid #ddd;}',
                    // 礼包主商品行：暖色底色 + 左侧强调边
                    '.gift-main-row > td{background-color:#FFF7E6 !important;}',
                    '.gift-main-row > td:first-child{border-left:3px solid #FFB800;}',
                    // 礼包子项行：冷色底色 + 左侧缩进强调边（嵌套层级）
                    '.gift-child-row > td{background-color:#F0F7FF !important;}',
                    '.gift-child-row > td:first-child{border-left:3px solid #1E9FFF;}'
                ].join(''),
                cols: [[
                    {checkbox: true},
                    {field: 'id', width: 50, title: 'ID'},
                    {field: 'goods_image.url', minWidth: 50, title: '商品图片', templet: common.table.image},
                    {field: 'row_type_name', width: 120, title: '类型', templet: function(d){
                            // 礼包订单：主商品与子项用不同底色/文案明显区分；普通订单保持「商品」标识
                            if (d.is_gift_main == 1) {
                                return '<span class="layui-badge layui-bg-orange">礼包</span>';
                            }
                            if (d.row_type === 'child') {
                                return d.is_virtual == 1
                                    ? '<span class="layui-badge layui-bg-blue">虚拟子项</span>'
                                    : '<span class="layui-badge layui-bg-blue">普通子项</span>';
                            }
                            return '<span class="layui-badge layui-bg-gray">商品</span>';
                        }},
                    {field: 'goods_name', minWidth: 130, title: '商品名称', templet: function(d){
                            // 自提标签：由发货记录推导（全自提 / 部分自提）
                            let pickupTag = parseInt(d.is_self_pickup, 10) === 1
                                ? ' <span class="layui-badge layui-bg-orange">'
                                    + (parseInt(d.self_pickup_all, 10) === 1 ? '自提' : '部分自提') + '</span>'
                                : '';
                            // 子项缩进 + 树形连接符，呈现嵌套层级；主商品加图标强调
                            if (d.row_type === 'child') {
                                return '<span style="display:inline-block;padding-left:26px;">'
                                    + '<i class="layui-icon layui-icon-triangle-r" style="color:#1E9FFF;margin-right:4px;font-size:12px;"></i>'
                                    + d.goods_name + '</span>' + pickupTag;
                            }
                            if (d.is_gift_main == 1) {
                                return '<span style="font-weight:600;">'
                                    + '<i class="layui-icon layui-icon-folder" style="color:#FFB800;margin-right:4px;"></i>'
                                    + d.goods_name + '</span>' + pickupTag;
                            }
                            return d.goods_name + pickupTag;
                        }},
                    {field: 'key_name', minWidth: 110, title: '规格', templet: function(d){
                            // 规格容错：当规格数据为 null / 空 / 字符串 "null" 时，显示占位符“无”，避免向用户输出 null
                            let spec = d.key_name;
                            if (spec === null || spec === undefined || spec === '' || spec === 'null' || spec === 'NULL') {
                                return '<span class="spec-empty">无</span>';
                            }
                            return spec;
                        }},
                    {field: 'price', minWidth: 100, title: '单价'},
                    {field: 'quantity', minWidth: 80, title: '数量'},
                    {field: 'ship_quantity', minWidth: 110, title: '已发/未发' , templet: function(d){
                            if (d.is_gift_main == 1) return '<span style="color:#999">主商品·无需发货</span>';
                            return d.ship_quantity+' / '+d.remaining;
                            }
                    },
                    {field: 'total', minWidth: 110, title: '合计金额'},
                    {field: 'ship_remaining', minWidth: 110, templet: function(d){
                            if (d.need_ship != 1) {
                                // 礼包主商品无需发货；虚拟子项凭权益码交付
                                return d.is_gift_main == 1
                                    ? '<span style="color:#999">主商品无需发货</span>'
                                    : '<span style="color:#1E9FFF">权益码交付</span>';
                            }
                            if(d.remaining > 0){
                                return d.ship_remaining; // 当值大于0时允许编辑
                            } else {
                                return '<div>已全部发货</div>'; // 否则不允许编辑
                            }}
                        ,edit: editable
                        ,title: `发货数量<i class="layui-icon alone-tips analyseTips" lay-tips="待发货状态可编辑发货数量进行发货">&#xe60b;</i>`
                    },
                    {field: 'refund_quantity', minWidth: 110, title: '已退款数量'},
                    {field: 'code', minWidth: 210, title: '权益码', templet: function(d){
                            // 虚拟子行：默认隐藏权益码内容（仅展示状态），点击「查看权益码」后在弹窗中查看
                            if (parseInt(d.is_virtual, 10) !== 1) return '<span class="spec-empty">-</span>';
                            if (!d.code) return '<span class="spec-empty">未生成</span>';
                            let btn = '<button type="button" class="layui-btn layui-btn-xs layui-btn-normal gift-code-view" data-og="' + d.id + '" style="margin-left:6px;">查看权益码</button>';
                            let badge = d.code_status_name
                                ? ' <span class="layui-badge ' + (parseInt(d.code_status,10) === 0 ? 'layui-bg-green' : 'layui-bg-gray') + '">' + d.code_status_name + '</span>'
                                : '';
                            // 默认不展示明文，避免与「查看权益码」弹窗重复展示
                            return '<span style="font-family:monospace;color:#c2c2c2;letter-spacing:1px;">••••••</span>' + badge + btn;
                        }},
                ]],
                page: false,
                // 仅未发货数量(remaining)大于0的行可勾选，其余禁用并取消勾选
                done: function(res){
                    if (!res || !res.data || !res.data.length) return;
                    lastRes = res; // 供全选监听剔除不可发货行
                    let $ = layui.$;
                    // 固定用表格 id 定位容器：done 被 common.table.buildOptions 用箭头函数二次包裹，
                    // 回调内 this 指向 common.table（拿不到 id/elem），原写法只能靠 $('table').siblings() 兜底，不稳
                    let layId = init.table_render_id;
                    let $view = $('.layui-table-view[lay-id="'+layId+'"]');
                    if (!$view.length) {
                        $view = $(init.table_elem).siblings('.layui-table-view').add($(init.table_elem).closest('.layui-table-view'));
                    }
                    // 同步 table.cache 的勾选态：只做 DOM 隐藏是不够的，
                    // 表头「全选」会把隐藏行写入 LAY_CHECKED，而 checkStatus() 读的是 cache，隐藏行照样被提交
                    let cache = layui.table.cache[layId] || [];
                    res.data.forEach(function(row, index){
                        let $tr = $view.find('tr[data-index="'+index+'"]');
                        // 虚拟商品 / 礼包主商品 / 已发完 的行一律不可选
                        let shippable = Controller.isShippable(row);
                        if (!shippable) {
                            $tr.find('td:first').find('input[type="checkbox"]').prop('checked', false).prop('disabled', true);
                            $tr.find('td:first').find('.layui-form-checkbox').hide();
                            $tr.find('input[type="checkbox"]').prop('checked', false);
                            $tr.find('.layui-form-checked').removeClass('layui-form-checked');
                            if (cache[index]) { cache[index].LAY_CHECKED = false; }
                        }
                        // 礼包主商品 / 子项 行底色区分
                        if (row.is_gift_main == 1) {
                            $tr.addClass('gift-main-row');
                        } else if (row.row_type === 'child') {
                            $tr.addClass('gift-child-row');
                        }
                    });
                },
            }
            options = common.table.buildOptions(options)
            common.table.render(options);
            common.listen();

            // 发货方式：初始化（无自提权限时视图不渲染自提单选项与字段块，此处恒为快递）
            form.on('radio(shipMode)', function (data) {
                applyShipMode(data.value);
            });
            form.render();
            applyShipMode($('input[name="ship_mode"]:checked').val() || 'express');
            refreshShipSummary();

            // 订单详情：初始化「修改收货地址」弹窗（独立方法，避免与商品表格 info 重名）
            Controller.editAddressInit();

            // 一键同步：补全礼包子明细 + 补发虚拟子项权益码（幂等）
            layui.$('#syncVirtualBtn').on('click', function () {
            var syncId = id || common.getUrlParams('id');
            layer.confirm('确认同步该订单？将按礼包组合配置补全子明细，并为虚拟子项补发权益码（幂等，重复执行不会重复生成）。', function (idx) {
                common.request.post({
                    url: common.url(init.sync_virtual_url),
                    data: {order_id: syncId}
                }, function (res) {
                    layer.close(idx);
                    var d = res.data || {};
                    layer.msg((res.msg || '同步完成') + '（补子明细 ' + (d.backfilled_lines || 0)
                        + ' 行，补发权益码 ' + (d.issued_codes || 0) + ' 个）');
                    setTimeout(function () { location.reload(); }, 900);
                }, function (res) {
                    layer.msg((res && res.msg) || '同步失败', {icon: 2});
                });
            });
            });
            let filter = options.layFilter;//容器id
            // 全选时剔除不可发货行（隐藏选择框的商品不参与批量发货）
            table.on('checkbox('+filter+')', function(obj){
                // 单行勾选 / 取消勾选：直接刷新汇总
                if (obj.type !== 'all' || !obj.checked || !lastRes) {
                    refreshShipSummary();
                    return;
                }
                let layId = init.table_render_id;
                let $view = $('.layui-table-view[lay-id="'+layId+'"]');
                let cache = layui.table.cache[layId] || [];
                lastRes.data.forEach(function(row, index){
                    if (isShippable(row)) return;
                    // 关键：清除 table.cache 中的 LAY_CHECKED，否则 checkStatus() 仍会返回这些不可发货行
                    if (cache[index]) { cache[index].LAY_CHECKED = false; }
                    let $tr = $view.find('tr[data-index="'+index+'"]');
                    $tr.find('td:first').find('input[type="checkbox"]').prop('checked', false).prop('disabled', true);
                    $tr.find('td:first').find('.layui-form-checkbox').hide();
                    $tr.find('.layui-form-checked').removeClass('layui-form-checked');
                });
                // 全选清理不可发货行后再刷新，避免统计到已被剔除的行
                refreshShipSummary();
            });
            //监测修改发货值
            layui.table.on('edit('+filter+')', function(obj){
                //let field = obj.field; // 得到修改的字段
                //let value = obj.value // 得到修改后的值
                //let oldValue = obj.oldValue // 得到修改前的值 -- v2.8.0 新增
                //let data = obj.data // 得到所在行所有键值
                //let col = obj.getCol(); // 得到当前列的表头配置属性 -- v2.8.0 新增
                // 值的校验
                let value = parseInt(obj.value, 10) || 0;
                let remaining = parseInt(obj.data.remaining, 10) || 0;
                if(value > remaining){
                    obj.update({
                        ship_remaining:remaining,
                    });
                    layer.tips('发货数量不能大于剩余发货量', this, {tips: 1});
                    return obj.reedit(); // 重新编辑 -- v2.8.0 新增
                }else if(value < 0){
                    layer.tips('发货数量不能小于0', this, {tips: 1});
                    return obj.reedit(); // 重新编辑 -- v2.8.0 新增
                }else{
                    obj.update({
                        ship_remaining:value,
                    });
                }
                refreshShipSummary();
            });
            //监听提交：按「发货方式」分流（快递 / 自提）
            form.on('submit(submitShips)', function(formData){
                let tableId = init.table_render_id;
                let checkedData = table.checkStatus(tableId).data || [];
                if (checkedData.length <= 0) {
                    common.msg.error('请勾选需要发货的商品');
                    return false;
                }

                // 二次过滤：以行数据为准剔除虚拟商品、礼包主商品和已发完的行（与后端同一口径）
                let rows = [];
                let order_id = '';
                layui.each(checkedData, function (index, item) {
                    order_id = item.order_id;
                    if (!isShippable(item)) return;
                    let qty = parseInt(item.ship_remaining, 10) || 0;
                    if (qty > 0) rows.push({id: item.id, quantity: qty});
                });
                if (rows.length <= 0) {
                    common.msg.error('请勾选需要发货的实物商品并填写发货数量');
                    return false;
                }

                let mode = formData.field.ship_mode || 'express';
                let $btn = $('#shipSubmitBtn');
                if ($btn.hasClass('layui-btn-disabled')) return false;

                // ===== 自提发货：无需物流，整批共用一组提货人信息 =====
                if (mode === 'self_pickup') {
                    let name = $.trim($('#shipPickupName').val());
                    let tel = $.trim($('#shipPickupTel').val());
                    // 提货人姓名 / 手机号均为选填；仅当填写了手机号时校验格式
                    if (tel !== '' && !/^1[3-9]\d{9}$/.test(tel)) {
                        common.msg.error('手机号格式不正确（选填，需 11 位）');
                        return false;
                    }

                    let items = rows.map(function (r) {
                        return {order_goods_id: r.id, quantity: r.quantity};
                    });
                    $btn.addClass('layui-btn-disabled').text('提交中...');
                    common.request.post({
                        url: common.url(init.self_pickup_url),
                        data: {
                            order_id: order_id,
                            items: JSON.stringify(items),
                            pickup_name: name,
                            pickup_tel: tel
                        }
                    }, function (res) {
                        common.msg.success(res.msg, function () {
                            location.reload();
                        });
                    }, function (res) {
                        $btn.removeClass('layui-btn-disabled').text('确认自提发货');
                        common.msg.error((res && res.msg) || '自提发货失败');
                    });
                    return false;
                }

                // ===== 快递发货：必须填写物流信息 =====
                let expressCode = $.trim(formData.field.express_code || '');
                let expressNumber = $.trim(formData.field.express_number || '');
                if (expressCode === '') { common.msg.error('请选择快递物流'); return false; }
                if (expressNumber === '') { common.msg.error('请填写快递单号'); return false; }

                $btn.addClass('layui-btn-disabled').text('提交中...');
                common.request.post({
                    url: common.url(init.ship_url),
                    data: {
                        'order_id': order_id,
                        'goods_ids': rows.map(function (r) { return r.id; }).join(','),
                        'goods_ship': rows.map(function (r) { return r.quantity; }).join(','),
                        'express_code': expressCode,
                        'express_number': expressNumber,
                    }
                }, function (res) {
                    common.msg.success(res.msg, function () {
                        location.reload();
                    })
                }, function (res) {
                    $btn.removeClass('layui-btn-disabled').text('立即发货');
                    common.msg.error(res.msg);
                })
                return false; // 阻止表单默认提交行为
            });

        },
        cancel: function () {
            common.listen();
        },
        sync: function () {
            common.listen();
        },
        batchShip: function () {
            common.listen();
        },
        template: function () {
            common.listen();
        },
        pay_orders: function () {
            let id = common.getUrlParams('id')
            let from_id = common.getUrlParams('from_id')
            // 业务类型由服务端渲染（data-order-type）：商城 mall_order / 课程 course_order，
            // 两者字段结构不同（课程无商品总额/物流，金额只有 原价/实付），故渲染两套列
            let orderType = layui.$('#currentTable').attr('data-order-type') || 'shop'
            let cols = orderType === 'course' ? [
                {field: 'order_sn', minWidth: 240, title: '订单信息',
                    templet: function(d){
                        return '课程订单号：'+d.order_sn
                            +'<br/>课程：'+(d.course_name || '—')
                            +'<br/>实付金额：'+(d.pay_amount || '0.00');
                    }},
                {field: 'pay_amount', minWidth: 110, title: '实付金额'},
                {field: 'username', minWidth: 180, title: '用户信息',
                    templet: function(d){
                        let u = d.user || {};
                        let mobile = u.mobile || u.email || '未绑定';
                        return '用户编号：'+(u.username || '—')+'<br/>手机/邮箱号：'+mobile;
                    }
                },
                {field: 'status_name', minWidth: 90, title: '订单状态'},
                {field: 'create_time', minWidth: 170, title: '下单时间',
                    templet: function(d){
                        // 后端 TimestampModel 读取器已把 create_time 输出为 'Y-m-d H:i:s'，
                        // 直接展示，避免 toDateString 在 Safari 下解析该字符串得到 Invalid Date
                        return d.create_time || '—';
                    }},
                {field: 'pay_time', minWidth: 170, title: '支付时间',
                    templet: function(d){
                        // pay_time 为毫秒时间戳（数字或数字字符串），继续交给 layui 格式化
                        return d.pay_time ? layui.util.toDateString(d.pay_time) : '—';
                    }}
            ] : [
                {field: 'id', width: 50, title: 'ID'},
                {field: 'username', minWidth: 180, title: '用户信息',
                    templet: function(d){
                        let mobile = d.user.mobile || d.user.email;
                        return '用户编号：'+d.username +'<br/>手机/邮箱号：'+mobile;
                    }
                },
                {field: 'order_sn', minWidth: 240, title: '订单信息',
                    templet: function(d){
                        return '订单号：'+d.order_sn
                            +'<br/>商品总额：'+d.total+'<br/>实付金额：'+d.finish;
                    }},
                /*{field: 'total', minWidth: 100, title: '商品总额', sort: true},
                {field: 'finish', minWidth: 110, title: '实付金额', sort: true},*/
                {field: 'status_name', minWidth: 90, title: '订单状态'},
                {
                    field: 'create_time',
                    title: '下单时间'
                }
            ];
            let options = {
                init: init,
                lineStyle: 'height: 125px;',
                // 新参数：支付记录ID（由后端按 from_table 分派）；旧链接仍以 from_id 查询
                url: common.url(init.payorder_url, id ? {id: id} : {from_id: from_id}),
                cols: [cols]
            };
            let order = common.table.render(options);

            let element = layui.element;
            // 切换事件
            element.on('tab(order)', function(obj){
                let tab = this.getAttribute('lay-id');
                options.url = common.url(init.index_url, {tab: tab});
                (tab === '0') ? layui.$('#c-status').parent().parent().show() : layui.$('#c-status').parent().parent().hide();//是否显示搜索状态
                order.reload(options);
            });
            index_table_search_filter = options.id+'_filter';
            common.listen();
        },

        // 加载地区下拉（省级 type=0 / 市级 type=1 / 县区级 type=2）
        regionList: function (type, area_code, selectElem, callback) {
            let url = '/api/region/list?type=' + type + (area_code ? '&area_code=' + area_code : '');
            layui.$.getJSON(url, function (res) {
                if (res.code !== 0 || !res.data) {
                    return;
                }
                let html = '<option value="">请选择</option>';
                layui.$.each(res.data, function (i, item) {
                    html += '<option value="' + item.area_code + '">' + item.area_name + '</option>';
                });
                layui.$(selectElem).html(html);
                layui.form.render('select');
                if (typeof callback === 'function') {
                    callback();
                }
            });
        },

        // 订单详情：修改收货地址初始化
        // 注意：原实现与商品表格共用 `info` 键名导致后者覆盖前者（商品列表无数据），故独立命名并由 info() 调用
        editAddressInit: function () {
            let form = layui.form;
            let layer = layui.layer;

            // 初始化省份
            Controller.regionList(0, '', '#shippingProvince');

            // 省 -> 市 -> 区 三级联动
            form.on('select(shippingProvince)', function (data) {
                layui.$('#shippingCity').html('<option value="">请选择城市</option>');
                layui.$('#shippingDistrict').html('<option value="">请选择区/县</option>');
                if (data.value) {
                    Controller.regionList(1, data.value, '#shippingCity');
                }
                form.render('select');
            });
            form.on('select(shippingCity)', function (data) {
                layui.$('#shippingDistrict').html('<option value="">请选择区/县</option>');
                if (data.value) {
                    Controller.regionList(2, data.value, '#shippingDistrict');
                }
                form.render('select');
            });

            // 回填已选地区（仅当存在原始编码时），在回调中逐级回填，避免固定延时
            let rawCode = layui.$('#shippingAreaCode').val();
            if (rawCode && rawCode.length >= 6) {
                let provinceCode = rawCode.substring(0, 2) + '0000';
                let cityCode = rawCode.substring(0, 4) + '00';
                Controller.regionList(0, '', '#shippingProvince', function () {
                    layui.$('#shippingProvince').val(provinceCode);
                    form.render('select');
                    Controller.regionList(1, provinceCode, '#shippingCity', function () {
                        layui.$('#shippingCity').val(cityCode);
                        form.render('select');
                        Controller.regionList(2, cityCode, '#shippingDistrict', function () {
                            layui.$('#shippingDistrict').val(rawCode);
                            form.render('select');
                        });
                    });
                });
            }

            // 打开弹窗
            layui.$('#editAddressBtn').on('click', function () {
                layer.open({
                    type: 1,
                    title: '修改收货地址',
                    area: ['600px', 'auto'],
                    content: layui.$('#editAddressLayer'),
                    success: function () {
                        form.render();
                    }
                });
            });

            // 取消
            layui.$('#editAddressCancel').on('click', function () {
                console.log('cancel');
                layer.closeAll();
            });

            // 提交（用按钮 click 自行处理，避免被 common.listen 的 formSubmit 接管 lay-submit 按钮）
            layui.$('#editAddressSaveBtn').on('click', function () {
                let fd = form.val('editAddressForm');
                // 优先取区县级编码，逐级回退到市、省
                let areaCode = fd.shipping_district
                    || fd.shipping_city
                    || fd.shipping_province;
                if (!areaCode) {
                    common.msg.error('请选择收货地区');
                    return false;
                }
                let submitData = {
                    id: fd.id,
                    shipping_name: fd.shipping_name,
                    shipping_tel: fd.shipping_tel,
                    shipping_area: areaCode,
                    shipping_address: fd.shipping_address,
                    shipping_house: fd.shipping_house,
                };
                common.request.post({
                    url: common.url('mall/order/edit-address'),
                    data: submitData
                }, function (res) {
                    common.msg.success(res.msg, function () {
                        location.href = common.url('mall/order/info', {id: submitData.id});
                    });
                }, function (res) {
                    common.msg.error(res.msg);
                });
                return false;
            });
        },
    }
    return Controller;
})