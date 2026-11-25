<?php


namespace app\admin\controller\system;

use app\admin\controller\BaseController;
use app\admin\service\system\ConfigArrayService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class ConfigArrayController extends BaseController
{
    use CurdController;

    #[Inject]
    protected ConfigArrayService $service;

    /**
     * 定制添加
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
        $language = arrConfig()->getParam('language', true); //当前启用的多语言
        $moreLang = count($language) > 1;
        $this->assign('lang', $language);
        $this->assign('moreLang', $moreLang);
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
        $language = arrConfig()->getParam('language', true); //当前启用的多语言
        $moreLang = count($language) > 1;
        $this->assign('moreLang', $moreLang);
        $this->assign($result->getData());
        return $this->fetch();
    }
}