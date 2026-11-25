<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_area 专区表
 * @property integer $id (主键)
 * @property string $area_code 专区代码
 * @property string $area_name 专区名称
 * @property integer $type 展示方式【0=单独展示、1=混合展示】
 * @property integer $sale 专区总销量
 * @property string $about 备注
 * @property integer $status 状态【0关闭、1启用】
 * @property integer $create_time 创建时间
 * @property integer $update_time 编辑时间
 * @property integer $del_time 删除时间
 */
class MallArea extends BaseModel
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
    protected $table = 'mall_area';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
    protected $createTime = 'create_time';
    
    protected $updateTime = 'update_time';
    
    protected $deleteTime = 'del_time';
    
}
