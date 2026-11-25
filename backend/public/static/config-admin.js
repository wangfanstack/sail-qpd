var BASE_URL = document.scripts[document.scripts.length - 1].src.substring(0, document.scripts[document.scripts.length - 1].src.lastIndexOf("/") + 1);
window.BASE_URL = BASE_URL;
require.config({
    urlArgs: "v=" + CONFIG.VERSION,
    baseUrl: BASE_URL,
    paths: {
        "ckeditor5": ["plugs/ckeditor5/ckeditor5.umd"],
        // CKEditor5 中文语言包（v44+ 语言包与核心分离，加载后自动注册到 window.CKEDITOR_TRANSLATIONS）
        "ckeditor5_zh": ["plugs/ckeditor5/translations/zh-cn"],
        "aliyun_oss_sdk": ["plugs/aliyun/aliyun-oss-sdk-6.18.0.min"],
        // 阿里云 VOD 上传 SDK（aliyun-vod-upload-sdk 2.x 的 UMD 产物），用于后台课程视频直传 VOD；
        // 文件缺失时课程模块会提示上传不可用，但不影响其它功能
        "aliyun_upload_sdk": ["plugs/aliyun/vod-upload.umd"]
    }
});
// 路径配置信息
var PATH_CONFIG = {
    'ckeditor5': BASE_URL + 'plugs/ckeditor5/ckeditor5.css'
    // iconLess: BASE_URL + "plugs/font-awesome-4.7.0/less/variables.less",
};
window.PATH_CONFIG = PATH_CONFIG;

layui.config({
    base: '/static/admin/' //静态资源所在路径
    , version: CONFIG.VERSION
    , debug: CONFIG.DEBUG
}).extend({
    index: 'lib/index', //主入口模块

    // layui 插件
    xmSelect: '{/}/static/plugs/lay-module/xmSelect/xm-select',
    iconPicker: '{/}/static/plugs/lay-module/iconPicker/iconPicker',
    layCascader: '{/}/static/plugs/lay-module/cascader/cascader.min.js?css=true',
    area: '{/}/static/plugs/lay-module/areaSelect/area',
    ckeditor: '{/}/static/plugs/lay-module/ckeditor/ckeditor',
    skuTable: '{/}/static/plugs/lay-module/skuTable/skuTable',
    sortable: '{/}/static/plugs/lay-module/skuTable/sortable',
    aliUpload: '{/}/static/plugs/lay-module/aliUpload/aliUpload',
    videoUpload: '{/}/static/plugs/lay-module/videoUpload/videoUpload',
    inputTag: '{/}/static/plugs/lay-module/inputTag/inputTag',
    regionSelect: '{/}/static/plugs/lay-module/regionSelect/regionSelect',
}).use(['index', 'common'], function () {
    // 初始化控制器对应的JS自动加载
    if ("undefined" != typeof CONFIG.AUTOLOAD_JS && CONFIG.AUTOLOAD_JS) {
        require([BASE_URL + CONFIG.CONTROLLER_JS_PATH], function (Controller) {
            if (eval('Controller.' + CONFIG.ACTION)) {
                eval('Controller.' + CONFIG.ACTION + '()');
            }
        });
    }
});

