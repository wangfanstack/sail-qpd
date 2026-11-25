<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_goods_model 商品模型
 * @property integer $id 小于10为系统预留配置(主键)
 * @property integer $shop_id 店铺ID
 * @property mixed $spec_ids 规格ids，关联商品规格表，json格式保存
 * @property string $name 商品模型
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 * @property integer $del_time 删除时间
 */
class MallGoodsModel extends BaseModel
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
    protected $table = 'mall_goods_model';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
