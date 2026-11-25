<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/4
 * Time: 15:43
 */

namespace app\admin\controller\utils;

use app\admin\controller\BaseController;
use app\common\service\AliyunStsService;

class AliyunController extends BaseController
{
    public function sts()
    {
        $area = $this->request->get('area','adv');
        $type = $this->request->get('type', '');
        if (empty($area)) {
            $this->error('请选择模块');
        }
        $service = new AliyunStsService();
        $this->result($service->sts($area, $type));
    }
}