<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/10
 * Time: 18:03
 */

namespace app\admin\service\mall\goods;

use app\admin\model\mall\MallGoodsSpec;
use app\admin\model\mall\MallGoodsSpecValue;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;

class GoodsSpecValueService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new MallGoodsSpecValue();
    }

    public function add($data)
    {
        /** @var MallGoodsSpec $info */
        $info = $this->model->where('item', $data['title'])->find();
        if ($info && !$info->isEmpty()) {
            return res()->success(['id' => $info->id], '已存在');
        }
        $data = [
            'item' => $data['title'],
            'spec_id' => $data['spec_id'],
            'sort' => $data['sort'] ?? 50
        ];
        $res = $this->model->insertAuto($data);
        if (!$res) {
            return res()->fail('添加失败');
        }
        return res()->success(['id' => $res], '规格创建成功');
    }
}