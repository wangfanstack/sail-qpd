<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

class MallReturnLog extends BaseModel
{
    protected $table = 'mall_return_log';
    protected $primaryKey = 'id';
    protected $autoWriteTimestamp = false;
}
