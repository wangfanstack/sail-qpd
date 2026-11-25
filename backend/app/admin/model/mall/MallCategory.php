<?php

namespace app\admin\model\mall;


class MallCategory extends \app\common\model\mall\MallCategory
{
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
