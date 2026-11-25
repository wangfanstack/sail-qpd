<?php


namespace app\admin\model\system;

use app\common\model\system\SystemParameter as SystemParameterParent;
use app\common\service\SystemService;

class SystemParameter extends SystemParameterParent
{
    public function setStatusAttr($value)
    {
        if (is_numeric($value)) {
            return $value;
        }
        return $value === 'on' ? 1 : 0;
    }

    public function group()
    {
        return $this->hasOne(SystemParameterGroup::class, 'id', 'group_id');
    }

    public static function onAfterUpdate($model)
    {
        if (!$model->isEmpty()) {
            $service = new SystemService();
            $field = $model->getData('field');
            $value = $model->getData('value');
            $service->updateConfig($field, $value); // 更新缓存
        }
    }
}