<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/10
 * Time: 12:28
 */

namespace app\admin\service\mall\goods;

use app\admin\model\mall\MallGoodsModel;
use app\admin\model\mall\MallGoodsSpec;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;

class GoodsSpecService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new MallGoodsSpec();
    }

    public function add($data)
    {
        $goodsModel = new MallGoodsModel();

        $typeId = $data['product_type_id'];

        if ($typeId) {
            $modelInfo = $goodsModel->find($data['product_type_id']);
            if (!$modelInfo) {
                return res()->fail('添加失败');
            }
        }

        /** @var MallGoodsSpec $info */
        $info = $this->model->where('name', $data['title'])->findOrEmpty();
        if (!$info->isEmpty()) {
            if ($typeId) {
                $modelInfo->saveSpecId($info->id);
            }
            return res()->success(['id' => $info->id], '已存在');
        }
        $data = [
            'name' => $data['title'],
            'sort' => $data['sort'] ?? 50,
        ];
        $res = $this->model->insertAuto($data);
        if (!$res) {
            return res()->fail('添加失败');
        }
        if ($typeId) {
            $modelInfo->saveSpecId($res);
        }
        return res()->success(['id' => $res], '规格添加成功');
    }

}