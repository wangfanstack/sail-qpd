<?php


namespace app\admin\model;

use app\admin\model\picture\PictureLng;

class Picture extends \app\common\model\Picture
{
    /**
     * 关联子模型
     * @return \think\model\relation\HasOne
     */
    public function lng()
    {
        return $this->hasOne(PictureLng::class)->bind(['status', 'title', 'app']);
    }
}