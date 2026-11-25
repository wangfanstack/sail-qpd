<?php

namespace app\admin\model\mall;


class MallBrand extends \app\common\model\mall\MallBrand
{
    public function setStatusAttr($value)
    {
        if (is_numeric($value)) {
            return $value;
        }
        return $value === 'on' ? 1 : 0;
    }

    /**
     * 重写图片返回数据结构
     * @param $value
     * @return array
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function getImageAttr($value)
    {
        return getFilesAttr($value);
    }
}