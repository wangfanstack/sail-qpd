<?php

namespace app\admin\model;

class Shop extends \app\common\model\Shop
{
    /**
     * The connection name for the model.
     * @var string|null
     */
    protected $connection = 'mysql';

    /**
     * The table associated with the model.
     * @var string
     */
    protected $table = 'shop';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';

    /**
     * 重写图片返回数据结构
     * @param $value
     * @return array
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function getLogoAttr($value)
    {
        return getFilesAttr($value);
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

    /**
     * 重写图片返回数据结构
     * @param $value
     * @return array
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function getLicenseAttr($value)
    {
        return getFilesAttr($value);
    }
}
