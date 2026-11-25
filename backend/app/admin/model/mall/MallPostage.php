<?php

namespace app\admin\model\mall;


class MallPostage extends \app\common\model\mall\MallPostage
{
    public function setStatusAttr($value)
    {
        if (is_numeric($value)) {
            return $value;
        }
        return $value === 'on' ? 1 : 0;
    }
}