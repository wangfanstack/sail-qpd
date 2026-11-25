<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_postage_child 运费模板子分类
 * @property integer $id (主键)
 * @property integer $shop_id 店铺ID
 * @property string $title 运费模板子分类名称
 * @property integer $postage_id 关联shop_postage表ID
 * @property integer $type 计算方式【0按件数、1按重量(g)、2体积(cm³)】
 * @property integer $first_value 首重/首件【数量】
 * @property string $first_money 首重/首件【收费】
 * @property integer $next_value 续重/续件【数量，每增加多少就收多一次费，为0表示只需收首重/首件的费用】
 * @property string $next_money 续重/续件【收费】
 * @property string $postage_area 邮费地区编码【多地区用逗号隔开】
 * @property string $about 备注
 * @property integer $status 是否启用【0否、1是】
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 * @property integer $del_time
 */
class MallPostageChild extends BaseModel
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
    protected $table = 'mall_postage_child';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
