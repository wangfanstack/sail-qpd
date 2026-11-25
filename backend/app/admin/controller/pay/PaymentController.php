<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/12
 * Time: 17:57
 */

namespace app\admin\controller\pay;

use app\admin\controller\BaseController;
use app\admin\service\pay\PaymentService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class PaymentController extends BaseController
{
    #[Inject]
    protected PaymentService $service;
    use CurdController;

    public function index()
    {
        $tabArr = arrConfig()->getParam('pay_type_model');
        $this->assign('tabArr', $tabArr);
        if ($this->request->isAjax()) {
            $list = $this->service->getList($this->request->get());
            $this->result($list);
        }
        return $this->fetch();
    }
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
        $result = $this->service->getAddInfo();
        $this->assign($result);
        return $this->fetch();
    }

    public function edit()
    {
        $id = $this->request->input('id');
        $result = $this->service->getAddInfo($id);
        $this->assign($result);
        return $this->fetch();
    }

    public function getPaymentName()
    {
        $list = $this->service->getPaymentName();
        $this->result($list);
    }
    public function getPaymentCoin()
    {
        $list = $this->service->getPaymentCoin();
        $this->result($list);
    }
}