<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 *
 */
class MallGoodsSpecItem extends BaseModel
{
    /**
     * The connection name for the model.
     * @var string|null
     */
    protected $connection = 'mysql';

    /**
     * The table associated with the model.
     * @var string
     */
    protected $table = null;

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
