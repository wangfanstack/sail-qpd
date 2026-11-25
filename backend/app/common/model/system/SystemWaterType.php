<?php

namespace app\common\model\system;

use app\common\model\BaseModel;

/**
 * system_water_type 流水类型表
 * @property integer $id 类型id(主键)
 * @property integer $pid 父级id
 * @property string $coin_ids 币种类型【所有类型保存逗号，多个用逗号隔开】
 * @property string $code 类型别名
 * @property string $name 类型名称
 * @property string $type 类型：1支出，2收入
 * @property string $about 备注
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 * @property integer $del_time 删除时间
 */
class SystemWaterType extends BaseModel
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
    protected $table = 'system_water_type';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
    protected $createTime = 'create_time';
    
    protected $updateTime = 'update_time';
    
    protected $deleteTime = 'del_time';


    /**
     * 关联币种ID集合（逗号串 → 数组）
     *
     * 修复说明：
     *  - 不能使用无回调的 array_filter：币种ID '0'（余额）是 falsy 值会被误过滤；
     *  - 过滤后必须 array_values 重建索引：否则键不连续（如 [1=>'2']）时 json_encode
     *    会输出 JSON 对象 {"1":"2"} 而非数组，导致后台编辑页"关联币种"回填勾选失效
     *    （前端 common.xm.checkbox 按数组做 inArray 匹配）。
     */
    public function getCoinIdsAttr($value)
    {
        $ids = array_filter(explode(',', trim((string)$value, ',')), static function ($v) {
            return $v !== '' && $v !== null;
        });
        return array_values($ids);
    }

    public function setCoinIdsAttr($value)
    {
        $k = array_keys($value);
        return $k ? implode(',', $k) : '';
    }

    public function child()
    {
        return $this->hasMany(SystemWaterType::class, 'pid', 'id');
    }

    public static function onAfterDelete(SystemWaterType $model)
    {
        $list = $model->child()->field('id')->select();
        if ($list) {
            foreach ($list as $item) {
                $item->delete();
            }
        }
    }

}