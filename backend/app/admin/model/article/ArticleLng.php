<?php


namespace app\admin\model\article;

class ArticleLng extends \app\common\model\article\ArticleLng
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