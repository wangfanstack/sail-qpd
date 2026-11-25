<?php

namespace app\api\model\finance;


use support\Log;

class FinanceWithdraw extends \app\common\model\finance\FinanceWithdraw
{
    /**
     * 通过uid获取用户的最后一笔提现
     * @param $uid
     * @param $coin_id
     * @return int
     */
    public function getLastTime($uid,$coin_id) {
        try {
            $where = [
                ['uid','=',$uid],
                ['coin_type','=',$coin_id]
            ];
            $trans = $this->where($where)->field('id,post_time')->order(['post_time'=>'desc'])->value('post_time');
            return $trans ?? 0;
        }catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return 0;
        }
    }

}