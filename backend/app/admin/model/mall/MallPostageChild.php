<?php

namespace app\admin\model\mall;


class MallPostageChild extends \app\common\model\mall\MallPostageChild
{
    public function setStatusAttr($value)
    {
        if (is_numeric($value)) {
            return $value;
        }
        return $value === 'on' ? 1 : 0;
    }

}