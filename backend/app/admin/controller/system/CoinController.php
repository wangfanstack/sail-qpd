<?php


namespace app\admin\controller\system;

use app\admin\controller\BaseController;
use app\admin\service\system\CoinService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class CoinController extends BaseController
{
    use CurdController;

    #[Inject]
    protected CoinService $service;

    public function sync(){
        $id = $this->request->get('id');
        if(empty($id)){
            $this->error('未指定id');
        }
        $result = $this->service->sync($id);
        $this->result($result);
    }

    /**
     * 扩展配制
     */
    public function extend(){
        $id = $this->request->get('id');
        if(empty($id)){
            $this->error('未指定币种id');
        }
        if ($this->request->isPost()) { //初始化
            $coinType = $this->request->get('coin_type');
            $result = $this->service->extend($id, $coinType);
            $this->result($result);
        }
        if ($this->request->isAjax()) { //列表
            $result = $this->service->extendList($id);
            $this->result($result->getData());
        }
        return $this->fetch();
    }
    /**
     * 删除指定扩展配制
     */
    public function extendDel(){
        $coinType = $this->request->get('coin_type');
        $typeArr = explode('_', $coinType);
        $code = $typeArr[0] ?? '';
        $id = $typeArr[1] ?? '';
        if(empty($id)){
            $this->error('未指定币种id');
        }
        if(empty($code)){
            $this->error('未指定code');
        }
        $result = $this->service->extendDel($code, $id);
        $this->result($result);
    }
}