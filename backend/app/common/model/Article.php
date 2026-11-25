<?php

namespace app\common\model;

use app\common\model\BaseModel;

/**
 * article 公告资讯等多语言关联类型表
 * @property integer $id (主键)
 * @property integer $shop_id 店铺ID【0=平台app显示】
 * @property integer $type_id 公告类型，关联article_type表的id
 * @property integer $is_first 是否头条(0否，1是)
 * @property integer $is_tip 是否弹窗(0不弹，1弹)
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 * @property integer $del_time 删除时间(0未删除)
 */
class Article extends BaseModel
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
    protected $table = 'article';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
