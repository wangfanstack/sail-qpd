<?php

namespace app\common\model\picture;

use app\common\model\BaseModel;

/**
 * picture_lng 轮播图列表
 * @property integer $id (主键)
 * @property string $lang 语言类型
 * @property integer $picture_id
 * @property string $title 文章标题
 * @property string $title_img 标题图片
 * @property string $url 跳转地址【完整地址，如写了完整地址则按完整地址跳转，否则按模块和ID跳转】
 * @property integer $module 跳转模块(参数picture_module)
 * @property integer $to_id 跳转ID参数值
 * @property integer $countdown 倒计时(只针对启动页广告有效)（单位s）
 * @property mixed $app 显示端【多数组，配置：show_app】
 * @property integer $status 是否启用(只针对启动页广告有效)
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 * @property integer $del_time 删除时间(0未删除)
 */
class PictureLng extends BaseModel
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
    protected $table = 'picture_lng';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';

    /**
     * app 字段为 MySQL JSON 列。think-orm v4 会自动解码为数组，
     * 关联 bind 回主模型（app 声明为 string）时会触发 Array to string conversion。
     * 声明为 string 关闭自动解码。
     * @var array
     */
    protected $type = [
        'app' => 'string',
    ];

}
