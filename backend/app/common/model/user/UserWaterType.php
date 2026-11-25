<?php

namespace app\common\model\user;

use app\common\model\BaseModel;

/**
 * user_water_type 
 * @property integer $id (主键)
 * @property integer $uid 
 * @property integer $coin_id 账户ID
 * @property mixed $types 流水ID【json保存多ID】
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 * @property integer $del_time 删除时间
 */
class UserWaterType extends BaseModel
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
    protected $table = 'user_water_type';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';

    /**
     * JSON 列保留为字符串，避免 think-orm v4 自动解码为数组导致 json_decode 报错
     * @var array
     */
    protected $type = [
        'types' => 'string',
    ];

}
