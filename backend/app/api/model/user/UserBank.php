<?php

namespace app\api\model\user;

class UserBank extends \app\common\model\user\UserBank
{
    public function getPayImgAttr($val){
        return getFilesAttr($val);
    }
}