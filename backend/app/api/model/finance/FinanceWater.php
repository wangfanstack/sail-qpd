<?php

namespace app\api\model\finance;

class FinanceWater extends \app\common\model\finance\FinanceWater
{
    /**
     * Notes:流水列表
     * @param array $where
     * @param string $suffix
     * @param int $page
     * @param int $limit
     * @return array
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function getList(array $where, string $suffix, int $page, int $limit)
    {
        $return = $this->setSuffix($suffix)->alias('f')
            ->join('system_water_type t','f.type_code=t.code')
            ->field('f.*,t.name as type_name')
            ->where($where)->order(['f.create_time'=>'desc'])->page($page, $limit)->select();
        return !empty($return) ? $return->toArray() : [];
    }
}