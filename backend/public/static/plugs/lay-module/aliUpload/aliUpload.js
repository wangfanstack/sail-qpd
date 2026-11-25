layui.define([], function (exports) {
    var $ = layui.$
        , common = layui.common
        , upload = layui.upload

    let aliUpload = {
        config: {
            stsUrl: 'aliyun/sts',
            exts: 'doc|gif|ico|icon|jpg|mp3|mp4|p12|pem|png|rar',
            bucketHost: null, //图片域名
            client: null
        },
        render: (options) => {
            let bucketPath = null;
            let uploadType = '';
            let defaultImage = '/static/admin/images/img120_120.png';
            common.request.get({url: common.url(aliUpload.config.stsUrl, options)}, (res) => {
                let param = res.data;
                // 预览/展示地址优先使用 CDN 加速域名；cdnHost 缺失（旧后端）时回退 bucketHost
                aliUpload.config.bucketHost = param.cdnHost || param.bucketHost;
                bucketPath = param.bucketPath;
                console.log('bucket值：', param);
                if (param.bucketType !== undefined) {
                    if (uploadType !== '') {
                        if (!param.bucketType.includes(uploadType)) {
                            common.msg.error('不支持设置的文件类型' + uploadType);
                            return false;
                        }
                        bucketPath = param.bucketPath + '/' + uploadType;
                    } else {
                        common.msg.error('未设置的文件类型');
                        return false;
                    }
                }
                require(['aliyun_oss_sdk'], function (OssSdk) {
                    aliUpload.config.client = new OssSdk({
                        // yourRegion填写Bucket所在地域。以华东1（杭州）为例，Region填写为oss-cn-hangzhou。
                        region: param.region,
                        // 从STS服务获取的临时访问密钥（AccessKey ID和AccessKey Secret）。
                        accessKeyId: param.credentials.AccessKeyId,
                        accessKeySecret: param.credentials.AccessKeySecret,
                        // 从STS服务获取的安全令牌（SecurityToken）。
                        stsToken: param.credentials.SecurityToken,
                        // 填写Bucket名称，例如examplebucket。
                        bucket: param.bucket,
                    })
                });
            })
            let uploadList = document.querySelectorAll("[data-upload]");
            //let uploadSelectList = document.querySelectorAll("[data-upload-select]");
            if (uploadList.length > 0) {
                //console.log('uploadList',uploadList)
                $.each(uploadList, function (i, v) {
                    uploadType = $(this).attr('data-upload-type') || 'picture';
                    let uploadExts = $(this).attr('data-upload-exts') || aliUpload.config.exts,
                        uploadSize = $(this).attr('data-upload-size') || "10MB",
                        uploadName = $(this).attr('data-upload'),
                        uploadNumber = $(this).attr('data-upload-number') || '1', //
                        uploadSign = $(this).attr('data-upload-sign') || '|', //多图分隔
                        uploadAccept = $(this).attr('data-upload-accept') || 'file',
                        uploadAcceptMime = $(this).attr('data-upload-mimetype') || '',
                        elem = "input[name='" + uploadName + "']",
                        uploadElem = this; //当前点击的标签
                    $(this).attr('src', defaultImage);

                    let num = parseFloat(uploadSize);
                    let unit = uploadSize.slice(-2).toUpperCase();
                    let maxSize = 10 * 1024; //默认限制10KB
                    if (unit === 'KB') {
                        maxSize = num * 1024; // 转换为字节
                    } else if (unit === 'MB') {
                        maxSize = num * 1024 * 1024; // 转换为字节
                    } else if (unit === 'GB') {
                        maxSize = num * 1024 * 1024 * 1024; // 转换为字节
                    }
                    // 监听上传事件
                    upload.render({
                        elem: this,
                        //url: common.url(init.upload_url), //不需要内置上传
                        exts: uploadExts,
                        accept: uploadAccept,//指定允许上传时校验的文件类型
                        acceptMime: uploadAcceptMime,//规定打开文件选择框时，筛选出的文件类型
                        multiple: uploadNumber !== '1',//是否多文件上传
                        headers: common.headers(),
                        choose: function (obj) {
                            //console.log('obj', obj)
                            obj.preview(function (index, file, result) {
                                if (file.size <= maxSize) {
                                    let path = bucketPath + '/'
                                    let timestampString = String(Date.now());
                                    let file_name = timestampString + '.' + file.name.split('.').pop().toLowerCase();
                                    let params = {
                                        name: file_name,
                                        dir: path,
                                        data: file,
                                        options: {},
                                        before: undefined,
                                        success: function (res) { // 成功回调
                                            //console.log('res', res);
                                            var url = res.name;
                                            if (uploadNumber !== '1') {
                                                var oldUrl = $(elem).val();
                                                if (oldUrl !== '') {
                                                    url = oldUrl + uploadSign + url;
                                                }
                                            }
                                            $(elem).val(url);
                                            $(elem).trigger("input");
                                            return false;
                                        },
                                        failed: function (e) { // 异常回调
                                            console.log('e', e)
                                            return false;
                                        }
                                    }
                                    ossUpload(params).then(() => {
                                        //options.progress(100, (options.item ? options.item[0] : options.elem[0]), obj);
                                    })
                                } else {
                                    common.msg.error('要上传文件不能大于' + uploadSize);
                                    return false;
                                }
                            });
                        },
                    });

                    // 监听上传input值变化
                    $(elem).bind("input propertychange", function (event) {
                        var urlString = $(this).val(),
                            urlArray = urlString.split(uploadSign),
                            uploadIcon = $(uploadElem).attr('data-upload-icon') || "file",
                            dataUrlString = $(this).attr('data-url') || '';
                        let dataUrlArray = []
                        if (dataUrlString !== undefined && dataUrlString.length > 0) {
                            dataUrlArray = dataUrlString.split(uploadSign);
                        }

                        if (parseInt(uploadNumber) === 1) { //单文件上传
                            //console.log('urlString', urlString);
                            //console.log('dataUrlString', dataUrlString)
                            //console.log('this', $(this).attr('name'))
                            if (urlString.length > 0) {
                                // 视频/非图片文件不上传预览，保持默认图标
                                if (uploadIcon === 'video') {
                                    $(uploadElem).attr('src', defaultImage);
                                } else {
                                    let srcUrl = aliUpload.config.bucketHost + '/' + urlString;
                                    if (dataUrlString.length > 0) {
                                        srcUrl = dataUrlString;
                                    }
                                    srcUrl += '?x-oss-process=image/resize,h_100'; //处理成显示小图
                                    $(uploadElem).attr('src', srcUrl);
                                }
                            }
                        } else {
                            $('#bing-' + uploadName).remove();
                            //let btn = $('.layuimini-upload-btn');
                            let leftVal = (5 + 106 * urlArray.length);
                            let newLeftVal = leftVal + 'px';
                            $(uploadElem).css('left', newLeftVal)
                            if (urlArray.length >= uploadNumber) {
                                $(uploadElem).addClass('layui-hide'); //隐藏上传按钮
                            }
                            if (urlString.length > 0) {
                                var parant = $(uploadElem)
                                var liHtml = '';
                                $.each(urlArray, function (i, v) {
                                    let srcUrl = aliUpload.config.bucketHost + '/' + v;
                                    if (dataUrlString.length > 0) {
                                        srcUrl = dataUrlArray[i];
                                    }
                                    liHtml += '<li><a><img src="' + srcUrl + '?x-oss-process=image/resize,h_100" data-image  onerror="this.src=\'' + BASE_URL + 'admin/images/upload-icons/' + uploadIcon + '.png\';this.onerror=null"></a><small class="uploads-delete-tip bg-red badge" data-upload-delete="' + uploadName + '" data-upload-url="' + v + '" data-upload-sign="' + uploadSign + '">×</small></li>\n';
                                });
                                parant.before('<ul id="bing-' + uploadName + '" class="layuimini-upload-show">\n' + liHtml + '</ul>');
                            }
                        }
                        $(this).removeAttr('data-url'); //删除初始值
                    });

                    // 非空初始化图片显示
                    if ($(elem).val() !== '') {
                        $(elem).trigger("input");
                    }
                });

                // 监听上传文件的删除事件
                $('body').on('click', '[data-upload-delete]', function () {
                    var uploadName = $(this).attr('data-upload-delete'),
                        deleteUrl = $(this).attr('data-upload-url'),
                        sign = $(this).attr('data-upload-sign');
                    var confirm = common.msg.confirm('确定删除？', function () {
                        //let btn = $('.layuimini-upload-btn');
                        let btn = $('.upload-' + uploadName); //可点击的上传标签名
                        btn.removeClass('layui-hide'); //显示上传按钮
                        let leftVal = btn.css('left');
                        let newLeftVal = parseInt(leftVal, 10) - 106 + 'px';
                        btn.css('left', newLeftVal)

                        var elem = "input[name='" + uploadName + "']";
                        var currentUrl = $(elem).val();
                        var url = '';
                        if (currentUrl !== deleteUrl) {
                            url = currentUrl.search(deleteUrl) === 0 ? currentUrl.replace(deleteUrl + sign, '') : currentUrl.replace(sign + deleteUrl, '');
                            $(elem).val(url);
                            $(elem).trigger("input");
                        } else {
                            $(elem).val(url);
                            $('#bing-' + uploadName).remove();
                        }
                        common.msg.close(confirm);
                    });
                    return false;
                });

                /**
                 * 图片移入放大/移出恢复
                 */
                var imgLayerIndex = null;
                $(document).on('mouseenter', '.layuimini-upload-btn', function () {
                    let oldSrc = $(this).attr('src');
                    let nSrc = oldSrc.split('?');
                    imgLayerIndex = layer.tips('<img src="' + nSrc[0] + '?x-oss-process=image/resize,h_300" style="max-width:300px;"  alt=""/>', this, {
                        tips: [2, 'rgba(41,41,41,.5)'],
                        time: 0
                    });
                }).on('mouseleave', '.layuimini-upload-btn', function () {
                    layer.close(imgLayerIndex);
                })
            }

            async function ossUpload(args = {
                name: '',
                dir: '',
                data: '',
                options: {},
                before: undefined,
                success: undefined,
                failed: undefined
            }) {
                try {
                    // 填写Object完整路径。Object完整路径中不能包含Bucket名称。
                    // data对象可以自定义为file对象、Blob数据或者OSS Buffer。
                    if (!args.name) {
                        return false;
                    }
                    let path = args.dir + args.name

                    if (typeof args.before === 'function' && (args.before(path, args) === false)) return false;

                    let result = await aliUpload.config.client.put(path, args.data, args.options);

                    typeof args.success === 'function' && args.success(result)
                    return result;
                } catch (e) {
                    typeof args.failed === 'function' && args.failed(e)
                    return false;
                }
            }
        }
    }
    exports('aliUpload', aliUpload);
});