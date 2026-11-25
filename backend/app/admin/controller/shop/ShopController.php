<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/8
 * Time: 11:57
 */

namespace app\admin\controller\shop;

use app\admin\controller\BaseController;
use app\admin\service\shop\ShopService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class ShopController extends BaseController
{
    use CurdController;

    #[Inject]
    protected ShopService $service;

    public function index()
    {
        if ($this->request->isAjax()) {
            $list = $this->service->getList($this->request->get());
            $this->result($list);
        }
        return $this->fetch('shop/index');
    }

    public function add()
    {
        if ($this->request->isPost()) {
            $data = $this->request->postMore([
                ['username', ''],
                ['type', 0],
                ['name', ''],
                ['mobile', ''],
                ['area', 0],
                ['address', ''],
                ['house', ''],
                ['logo', ''],
                ['image', ''],
                ['license', ''],
                ['about', ''],
                ['safe_password', ''],
                ['class', []]
            ]);
            $this->validate($data,$this->request->parseControllerPath() . '.' . $this->request->action);
            $result = $this->service->add($data);
            $this->result($result);
        }
        return $this->fetch('shop/add');
    }

    public function check()
    {
        if ($this->request->isPost()) {
            $post = $this->request->postMore(['id','status','reason']);
            $result = $this->service->check($post);
            $this->result($result);
        }
        $data = $this->request->getMore(['id']);
        $return = $this->service->info($data['id']);
        $this->assign('info', $return['info']);
        return $this->fetch('shop/check');
    }

    /**
     * 禁用 解禁
     * @return void
     */
    public function modify()
    {
        $post = $this->request->getMore(['id','status']);
        $result = $this->service->modify($post);
        $this->result($result);
    }
}