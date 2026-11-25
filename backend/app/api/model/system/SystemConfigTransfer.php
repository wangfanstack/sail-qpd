<?php

namespace app\api\model\system;

class SystemConfigTransfer extends \app\common\model\system\SystemConfigTransfer
{
    /**
     * 配置信息
     * @param $coin_id
     * @return array
     */
    public function transferConfig($coin_id)
    {
        try {
            $where = [];
            $where['coin_id'] =  $coin_id;
            $where['status'] = 1;
            $info = $this->withoutField('update_time,create_time')
                ->where($where)
                ->find();
            return $info ? $info->toArray() : [];
        } catch (\Exception $ex){
            setErrLog('TransferConfig > transferConfig', $ex);
            return [];
        }
    }

}