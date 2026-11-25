<?php


namespace app\api\model\mall;

use support\Log;

class MallCategoryHome extends \app\common\model\mall\MallCategoryHome
{

    /**
     * 获取绑定分类信息
     * @param $id
     * @return array
     */
    public function getCategoryInfo($id)
    {
        try {
            $res = $this->alias('c')
                ->join(['mall_category_home_bind' => 'ch'], 'c.id=ch.category_home_id and ch.del_time is null')
                ->field('ch.b_type,ch.bind_id')
                ->where('c.id', $id)
                ->find();
            return $res->toArray();
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
    }

    public function getHomeCategory(string $sort = 'ch.sort asc'): array
    {
        $where = [];
        $list = self::alias('ch')
            ->join('mall_category_home_bind chb', 'ch.id=chb.category_home_id')
            ->where($where)
            ->field('ch.id,ch.name,ch.icon,ch.subtitle')
            ->group('ch.id')
            ->order($sort)
            ->select();
        return $list->toArray();
    }
}