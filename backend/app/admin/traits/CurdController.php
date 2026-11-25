<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/7
 * Time: 15:01
 */

namespace app\admin\traits;

trait CurdController
{
    /**
     * 通用列表
     * @return mixed
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            $list = $this->service->getList($this->request->get());
            $this->result($list);
        }
        return $this->fetch();
    }

    /**
     * 通用返回json数据
     * @return array
     */
    public function getJsonList()
    {
        $list = [];
        if ($this->request->isAjax()) {
            $list = $this->service->getJsonList($this->request->get());
            $this->result($list);
        }
        $this->result($list);
    }

    /**
     * 通用添加
     * @return mixed
     */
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
        return $this->fetch();
    }

    /**
     * 通用保存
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
        // 验证器是否存在
        $class = $this->parseClass('validate', $this->request->parseControllerPath());
        if (class_exists($class)) {
            $this->validate($data, $this->request->parseControllerPath() . '.' . $this->request->action);
        }
        $result = $this->service->save($data);
        $this->result($result);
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

    /**
     * 通用属性修改
     * @return void
     */
    public function modify()
    {
        $this->checkPostRequest();
        $post = $this->request->postMore(['id', 'field', 'value']);
        $rule = [
            'id|ID' => 'require',
            'field|字段' => 'require',
            'value|值' => 'require',
        ];
        $this->validate($post, $rule);
        $result = $this->service->modify($post);
        $this->result($result);
    }
}