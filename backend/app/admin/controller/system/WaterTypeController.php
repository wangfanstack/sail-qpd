<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/25
 * Time: 11:47
 */

namespace app\admin\controller\system;

use app\admin\controller\BaseController;
use app\admin\service\system\WaterTypeService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class WaterTypeController extends BaseController
{

    use CurdController;

    #[Inject]
    protected WaterTypeService $service;

    public function add()
    {
        if ($this->request->isPost()) {
            $data = $this->request->post();
            // 验证器是否存在
            $class = $this->parseClass('validate', $this->request->parseControllerPath());
            if (class_exists($class)) {
                $this->validate($data, $this->request->parseControllerPath() . '.' . $this->request->action);
            }
            $result = $this->service->add($data);
            $this->result($result);
        }
        $id = $this->request->get('id');
        if ($id) {
            $result = $this->service->getInfo($id);
            if ($result->isFail()) {
                $this->error($result);
            }
            $this->assign($result->getData());
        }
        return $this->fetch();
    }

    /**
     * 获取json格式(二级)流水类型列表
     * @return mixed
     */
    public function indexJson()
    {
        if ($this->request->isAjax()) {
            $list = $this->service->getJsonList();
            $this->result($list);
        }
        return $this->fetch();
    }
}