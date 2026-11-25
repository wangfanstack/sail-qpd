<?php


namespace app\admin\model\picture;

class PictureLng extends \app\common\model\picture\PictureLng
{
    /**
     * 重写图片返回数据结构
     * @param $value
     * @return array
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function getTitleImgAttr($value)
    {
        return getFilesAttr($value);
    }
}