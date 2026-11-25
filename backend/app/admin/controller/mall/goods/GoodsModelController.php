<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/8
 * Time: 10:49
 */

namespace app\admin\controller\mall\goods;

use app\admin\controller\BaseController;
use app\admin\service\mall\goods\GoodsModelService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class GoodsModelController extends BaseController
{
    use CurdController;

    #[Inject]
    protected GoodsModelService $service;

    /**
     * 模型json列表
     * @return void
     */
    public function getJsonList()
    {
        $list = $this->service->getJsonList();
        $this->result($list);
    }

    /**
     * 模型规格属性列表
     * @return void
     */
    public function getSpecAttrData()
    {
        $modelId = $this->request->get('product_type_id');
        $goodsId = $this->request->get('product_id');
        $result = $this->service->getSpecAttrData($goodsId, $modelId);
        $this->result($result);
    }

    public function add()
    {
        if ($this->request->isPost()) {
            $data = $this->request->postMore([
                'name',
                'spec',
            ]);
            $rule = [
                'name|模型名' => 'require',
                'spec|规格' => 'require',
            ];
            $this->validate($data, $rule);
            $result = $this->service->add($data);
            $this->result($result);
        }
        return $this->fetch();
    }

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
        $id = $this->request->get('id');
        $data = $this->request->post();
        if (!isset($data['id'])) {
            $data['id'] = $id;
        }
        $rule = [
            'name|模型名' => 'require',
            'spec|规格' => 'require',
        ];
        $this->validate($data, $rule);
        $result = $this->service->save($data);
        $this->result($result);
    }

}