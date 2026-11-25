<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_brand 品牌分类
 * @property integer $id (主键)
 * @property string $name 品牌名称
 * @property string $image 品牌图片
 * @property string $about 品牌介绍
 * @property integer $status 是否启用【0否、1是】
 * @property integer $create_time
 * @property integer $update_time 更新时间
 * @property integer $del_time 删除时间
 */
class MallBrand extends BaseModel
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
    protected $table = 'mall_brand';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
