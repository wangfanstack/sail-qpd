<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_goods_description 商品信息描述表
 * @property integer $id ID(主键)
 * @property integer $goods_id 关联goods表ID
 * @property string $subtitle 副标题
 * @property string $tag 标签
 * @property string $retitle 推荐标题
 * @property string $re_subtitle 推荐副标题
 * @property string $intro 产品简介
 * @property string $details 商品详情
 * @property integer $create_time 创建时间
 * @property integer $update_time
 * @property integer $del_time
 */
class MallGoodsDescription extends BaseModel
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
    protected $table = 'mall_goods_description';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
}
