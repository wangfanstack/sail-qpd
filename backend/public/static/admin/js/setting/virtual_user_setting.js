define([], function () {
    var common = layui.common;

    var Controller = {
        index: function () {
            layui.use(['form'], function () {
                // 自动接管所有带 lay-submit 属性的表单提交（含 CSRF 头）
                common.listen();
            });
        }
    };

    return Controller;
});
