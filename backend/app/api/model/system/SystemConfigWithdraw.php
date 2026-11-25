<?php

namespace app\api\model\system;

class SystemConfigWithdraw extends \app\common\model\system\SystemConfigWithdraw
{
    /**
     * 配置信息
     * @param $coin_id
     * @return array
     */
    public function withdrawConfig($coin_id)
    {
        $where = [];
        $where['coin_id'] = $coin_id;
        $info = $this->withoutField('update_time,create_time')
            ->where($where)
            ->find();
        return $info ? $info->toArray() : [];
    }
}