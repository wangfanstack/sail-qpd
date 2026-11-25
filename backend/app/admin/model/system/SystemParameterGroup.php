<?php


namespace app\admin\model\system;

use app\common\model\BaseModel;

class SystemParameterGroup extends BaseModel
{
    protected $table = 'system_parameter_group';

    public function setStatusAttr($value)
    {
        if (is_numeric($value)) {
            return $value;
        }
        return $value === 'on' ? 1 : 0;
    }

    public function params()
    {
        return $this->hasMany(SystemParameter::class,'group_id','id');
    }
}