<?php


namespace app\admin\model\system;


class SystemConfigArray extends \app\common\model\system\SystemConfigArray
{
    /**
     * 关联语言子模型
     * @return \think\model\relation\HasMany
     */
    public function lng()
    {
        return $this->hasMany(SystemConfigArrayLng::class, 'array_id', 'id');
    }
}