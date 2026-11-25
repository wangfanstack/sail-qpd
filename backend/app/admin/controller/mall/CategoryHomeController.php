<?php


namespace app\admin\controller\mall;

use app\admin\controller\BaseController;
use app\admin\service\mall\CategoryHomeService;
use app\admin\service\mall\CategoryService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class CategoryHomeController extends BaseController
{
    use CurdController;

    #[Inject]
    protected CategoryHomeService $service;


    public function index()
    {
        if ($this->request->isAjax()) {
            $list = $this->service->getList($this->request->get());
            $this->result($list);
        }
        return $this->fetch();
    }

    public function getJsonList()
    {
        $list = $this->service->getJsonList();
        $this->result($list);
    }
    /**
     * 通用编辑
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


    /**
     * 通用添加
     * @return mixed
     */
    public function add()
    {
        if ($this->request->isPost()) {
            $data = $this->request->postMore([
                ['b_type', ''], // 类型
                ['pid', 0], // 商品分类id
                ['goods_id', 0], // 商品id
                ['name', ''], // 标题
                ['subtitle', ''], // 副标题
                ['category', ''],
                ['icon', ''],
                ['sort', 0] // 排序
            ]);
            if ($data['category']){
                $data['category'] = json_decode($data['category'], true);
            }
            // 验证器是否存在
            $class = $this->parseClass('validate', $this->request->parseControllerPath());
            if (class_exists($class)) {
                $this->validate($data, $this->request->parseControllerPath() . '.' . $this->request->action);
            }
            $result = $this->service->add($data);
            $this->result($result);
        };
        return $this->fetch();
    }

    /**
     * 定制保存
     * @return void
     */
    public function save()
    {
        $this->checkPostRequest();
        $id = $this->request->get('id');
        $data = $this->request->post();
        if (!isset($data['id'])) {
            $data['id'] = $id;
        }
        if ($data['category']){
            $data['category'] = json_decode($data['category'], true);
        }
        // 验证器是否存在
        $class = $this->parseClass('validate', $this->request->parseControllerPath());
        if (class_exists($class)) {
            $this->validate($data, $this->request->parseControllerPath() . '.' . $this->request->action);
        }
        $result = $this->service->save($data);
        $this->result($result);
    }

    /**
     * 通用删除
     * @return void
     */
    public function delete()
    {
        $id = $this->request->input('id');
        $this->checkPostRequest();
        $result = $this->service->delete($id);
        $this->result($result);
    }
}