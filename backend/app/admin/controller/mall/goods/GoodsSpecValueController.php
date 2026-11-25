<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/10
 * Time: 18:02
 */

namespace app\admin\controller\mall\goods;

use app\admin\controller\BaseController;
use app\admin\service\mall\goods\GoodsSpecValueService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class GoodsSpecValueController extends BaseController
{
    use CurdController;

    #[Inject]
    protected GoodsSpecValueService $service;

    public function add()
    {
        $data = $this->request->postMore(['spec_id', 'title']);
        // 验证器是否存在
        $class = $this->parseClass('validate', $this->request->parseControllerPath());
        if (class_exists($class)) {
            $this->validate($data, $this->request->parseControllerPath() . '.' . $this->request->action);
        }
        $result = $this->service->add($data);
        $this->result($result);
    }
}