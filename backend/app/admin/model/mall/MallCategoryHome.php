<?php

namespace app\admin\model\mall;


use support\Log;

class MallCategoryHome extends \app\common\model\mall\MallCategoryHome
{
    /**
     * Notes:图标路径
     * @param $val
     * @return array
     */
    public function getIconAttr($val)
    {
        return getFilesAttr($val);
    }

    public function home_bind()
    {
        return $this->hasOne(MallCategoryHomeBind::class, 'category_home_id', 'id');
    }

    public function homeCategorys()
    {
        //return $this->hasMany(MallCategoryHomeBind::class, 'category_home_id', 'id');
        return $this->belongsToMany(MallCategory::class, 'mall_category_home_bind', 'bind_id', 'category_home_id')->wherePivot('del_time', null);
    }

    public function getList($where,$field,$page,$limit):array
    {
        try {
        $list = $this->alias('h')
            ->join(['mall_category_home_bind'=>'hb'], 'hb.category_home_id = h.id', 'left')
            ->join(['mall_category'=>'c'], 'c.id = hb.bind_id', 'left')
            ->join(['mall_goods'=>'g'], 'g.id = hb.bind_id', 'left')
            ->field($field)
            ->order(['h.sort'=>'asc'])
            ->where($where)
            ->page($page, $limit)
            ->select();
        }catch (\Exception $ex){
            Log::error($ex->getMessage());
            return [];
        }
        return $list->toArray();
    }

    public function getInfo($id)
    {
        $where[] = ['h.id', '=', $id];
        $return = $this->alias('h')
            ->join(['mall_category_home_bind' => 'b'], 'b.category_home_id = h.id','left')
            ->field('h.*,b.b_type,b.bind_id as pid')
            ->where($where)->find();
        return $return;
    }
}
