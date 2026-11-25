<?php

namespace app\api\model\finance;

class FinanceEarnings extends \app\common\model\finance\FinanceEarnings
{
    public function getList(array $where, int $page, int $limit)
    {
        $return = $this->alias('e')
            ->join('system_coin c','c.id=e.coin_id')
            ->join('users fu','fu.id=e.from_uid','left')
            ->field('e.*,c.name_en,c.name_cn,fu.nick_name as f_nick_name,fu.mobile as f_mobile')
            ->where($where)->order(['e.create_time'=>'desc'])->page($page, $limit)->select();
        return !empty($return) ? $return->toArray() : [];
    }
}