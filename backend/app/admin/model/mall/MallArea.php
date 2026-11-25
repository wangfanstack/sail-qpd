<?php

namespace app\admin\model\mall;


class MallArea extends \app\common\model\mall\MallArea
{
    public function setStatusAttr($value)
    {
        if (is_numeric($value)) {
            return $value;
        }
        return $value === 'on' ? 1 : 0;
    }
}