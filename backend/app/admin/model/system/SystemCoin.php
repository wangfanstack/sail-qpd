<?php


namespace app\admin\model\system;

use app\common\model\BaseModel;

class SystemCoin extends BaseModel
{
    public $table = 'system_coin';

    public $sort = [
        'sort' => 'desc',
        'id' => 'asc',
    ];

    public function setStatusAttr($value)
    {
        if (is_numeric($value)) {
            return $value;
        }
        return $value === 'on' ? 1 : 0;
    }
}