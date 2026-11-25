<?php

namespace app\common\model\user;

use app\common\model\BaseModel;

class UserMarketChangeLog extends BaseModel
{
    protected $table = 'user_market_change_log';
    protected $primaryKey = 'id';
    protected $autoWriteTimestamp = false;

    // 列表默认排序（供 buildTableParames 使用）
    public $sort = 'change_time desc';
}
