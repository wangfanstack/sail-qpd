<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_category 商品分类
 * @property integer $id ID(主键)
 * @property integer $pid 上级分类ID
 * @property string $name 分类标题
 * @property string $subtitle 副标题
 * @property string $image 分类图片
 * @property mixed $app 显示端【多数组，配置：show_app】
 * @property integer $sort 排序
 * @property integer $hide 是否隐藏【不显示在分类列表中】【0否 1是】
 * @property integer $create_time
 * @property integer $update_time
 * @property integer $del_time
 */
class MallCategory extends BaseModel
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
    protected $table = 'mall_category';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';

    /**
     * app 字段为 MySQL JSON 列。think-orm v4 会自动识别 JSON 列并在读取时
     * json_decode 为数组，导致后台 edit.html 中 {$info.app} 直接输出数组而抛
     * "Array to string conversion"（GET /admin/mall/category/edit?id=xx 报错）。
     * 声明为 string 关闭自动解码，保持返回原始 JSON 文本，
     * 兼容既有 json_decode / json_encode 业务逻辑（对齐 Picture / PayPayment 模型做法）。
     */
    protected $type = [
        'app' => 'string',
    ];

}
