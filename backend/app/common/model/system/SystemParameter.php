<?php


namespace app\common\model\system;

use app\common\model\BaseModel;

class SystemParameter extends BaseModel
{
    public $sort = [
        'sort' => 'desc',
        'id' => 'asc',
    ];

    protected $table = 'system_parameter';

}