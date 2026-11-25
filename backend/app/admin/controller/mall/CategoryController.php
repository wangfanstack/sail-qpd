<?php


namespace app\admin\controller\mall;

use app\admin\controller\BaseController;
use app\admin\service\mall\CategoryService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class CategoryController extends BaseController
{
    use CurdController;

    #[Inject]
    protected CategoryService $service;

    public function add()
    {
        if ($this->request->isPost()) {
            $data = $this->request->postMore([
                'pid',
                'name',
                'subtitle',
                'image',
                'app',
                'sort',
                'hide',
            ]);
            $class = $this->parseClass('validate', $this->request->parseControllerPath());
            if (class_exists($class)) {
                $this->validate($data, $this->request->parseControllerPath() . '.' . $this->request->action);
            }
            $app = [];
            foreach ($data['app'] as $key => $item) {
                if (!empty($item)) {
                    $app[] = $key;
                }
            }
            $data['app'] = json_encode($app);
            $result = $this->service->add($data);
            $this->result($result);
        }
        $id = $this->request->get('id');
        if ($id){
            $result = $this->service->getInfo($id);
            if ($result->isFail()) {
                $this->error($result);
            }
            $this->assign($result->getData());
        }
        return $this->fetch();
    }

    /**
     * 定制编辑
     * @return mixed
     */
    public function edit()
    {
        $id = $this->request->get('id');
        $result = $this->service->getInfo($id);
        if ($result->isFail()) {
            $this->error($result);
        }
        $this->assign($result->getData());
        return $this->fetch();
    }

    public function save()
    {
        $this->checkPostRequest();
        $data = $this->request->post();
        // 验证器是否存在
        $class = $this->parseClass('validate', $this->request->parseControllerPath());
        if (class_exists($class)) {
            $this->validate($data, $this->request->parseControllerPath() . '.' . $this->request->action);
        }
        $app = [];
        foreach ($data['app'] as $key => $item) {
            if (!empty($item)) {
                $app[] = $key;
            }
        }
        $data['app'] = json_encode($app);
        $result = $this->service->save($data);
        $this->result($result);
    }

    public function getJsonList()
    {
        $list = $this->service->getJsonList();
        $this->result($list);
    }
}