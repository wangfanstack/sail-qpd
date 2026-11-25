<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/5/22
 * Time: 11:45
 */

namespace app\common\model\system;

use app\common\model\BaseModel;

class SystemParameterGroup extends BaseModel
{
    protected $table = 'system_parameter_group';

    public function groupConfig()
    {
        return $this->hasMany(SystemParameter::class, 'group_id');
    }
}