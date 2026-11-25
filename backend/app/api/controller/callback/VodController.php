<?php

namespace app\api\controller\callback;

use app\api\controller\BaseController;
use app\common\service\course\CourseVodCallbackService;
use support\Response;

/**
 * 阿里云视频点播（VOD）事件回调入口
 * 路由：POST /api/course/vod/callback（无用户鉴权，由 CourseVodCallbackService 做签名校验）
 */
class VodController extends BaseController
{
    public function courseVod(): Response
    {
        return (new CourseVodCallbackService())->handle($this->request);
    }
}
