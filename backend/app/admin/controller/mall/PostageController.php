<?php

namespace app\admin\controller\mall;

use app\admin\controller\BaseController;
use app\admin\service\mall\PostageService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class PostageController extends BaseController
{
    use CurdController;

    #[Inject]
    protected PostageService $service;

    //编辑不发货地区
    public function ship()
    {
        $id = $this->request->input('id');
        $result = $this->service->getPostageInfo($id);//信息
        $this->assign('info', $result['info'] ?? []);//信息
        if($this->request->isPost()){
            $data = $this->request->post();
            $result = $this->service->savePostageNoShip($data);
            $this->result($result);
        }
        return $this->fetch();
    }
    //获取地区数据
    public function getAreaJson()
    {
        $list = [];
        if ($this->request->isAjax()) {
            $list = $this->service->getAreaJsonList();
            $this->result($list);
        }
        $this->result($list);
    }

    /**
     * Notes:获取选择的地区名称
     */
    public function getAreaName()
    {
        $list = ['areaName' =>''];
        if ($this->request->isAjax()) {
            $areaCodesStr = $this->request->input('areaCodesStr','');
            $list = $this->service->getAreaNameList($areaCodesStr);
            $this->result($list);
        }
        $this->result($list);
    }

}