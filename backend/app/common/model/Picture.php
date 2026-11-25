<?php

namespace app\common\model;


/**
 * picture 轮播图基本信息表
 * @property integer $id (主键)
 * @property integer $shop_id 店铺ID
 * @property integer $type 图片位置（根据后台配置参数调整）
 * @property integer $is_first 是否头条(0否，1是)
 * @property integer $is_tip 是否弹窗(0不弹，1弹)
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 * @property integer $del_time 删除时间(0未删除)
 */
class Picture extends BaseModel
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
    protected $table = 'picture';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';

    /**
     * app 字段为 MySQL JSON 列。think-orm v4 会自动解码为数组，
     * 导致 PictureService 中 json_decode($item->app) 传入数组而 TypeError。
     * 声明为 string 关闭自动解码，兼容既有 json_decode 逻辑。
     */
    protected $type = [
        'app' => 'string',
    ];

}
