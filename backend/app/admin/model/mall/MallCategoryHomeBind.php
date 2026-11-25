<?php

namespace app\admin\model\mall;


class MallCategoryHomeBind extends \app\common\model\mall\MallCategoryHomeBind
{
    public function getInfoById($id)
    {
        $where[] = ['category_home_id', '=', $id];
        $return = $this->field('*')
            ->where($where)->find();
        return $return;
    }
}
