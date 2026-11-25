define([], function () {
    var Controller = {
        index: function () {
            layui.use(['user'], function () {
                var $ = layui.$
                    , form = layui.form
                    , common = layui.common;

                if (top.location !== self.location) {
                    top.location = self.location;
                }

                form.render();
                $(document).keyup(function (event) {
                    if (event.keyCode == 13) {
                        $(".layui-btn-fluid").trigger("click");
                    }
                });

                //提交
                form.on('submit(LAY-user-login-submit)', function (obj) {
                    common.request.post({
                        url: common.url('login'),
                        data: obj.field
                    }, function (res) {
                        common.msg.success(res.msg, function () {
                            location.href = common.url(res.url);
                        })
                    }, function (res) {
                        common.msg.error(res.msg, function () {
                            $('#LAY-user-get-vercode').trigger("click");
                        });
                    })
                });
            });
        }
    }
    return Controller;
})