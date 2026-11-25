<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/10
 * Time: 14:45
 */

namespace app\admin\service\mall\goods;

use app\admin\model\mall\MallGoodsSku;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;

class GoodsSkuService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new MallGoodsSku();
    }

    public function getGoodsSkuList($goodsId)
    {
        if (empty($goodsId)) {
            return res()->success([]);
        }

        $result = $this->model->order($this->model->sort)->where('goods_id', $goodsId)->column('*', 'key');
        $keys = array_column($result, 'key');
        if (empty(array_filter($keys))) {
            $res = array_shift($result);
        } else {
            $temp = [];
            foreach ($result as $key => $value) {
                if ($value['key']) {
                    $k = strtr($value['key'], ['_' => '-']);
                    $temp[$k] = $value;
                }
            }
            $res = [];
            foreach ($temp as $key => $value) {
                foreach ($value as $k => $v) {
                    $kn = "skus[$key][$k]";
                    $res[$kn] = $v;
                }
            }
        }
        return res()->success($res);
    }
}