<?php


namespace app\admin\model\system;

use app\common\model\BaseModel;

class SystemRate extends BaseModel
{
    public function coinF()
    {
        return $this->belongsTo(SystemCoin::class, 'f_coin_id', 'id')->field('name_en,name_cn');
    }

    public function coinT()
    {
        return $this->belongsTo(SystemCoin::class, 't_coin_id', 'id')->field('name_en,name_cn');
    }
}