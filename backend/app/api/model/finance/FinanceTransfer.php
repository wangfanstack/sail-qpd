<?php

namespace app\api\model\finance;


use support\Log;

class FinanceTransfer extends \app\common\model\finance\FinanceTransfer
{
    /**
     * 通过uid获取用户的最后一笔转账订单
     * @param $uid
     * @param $coin_id
     * @return int
     */
    public function getUserLastTrans($uid,$coin_id) {
        try {
            $where = [
                ['uid','=',$uid],
                ['coin_id','=',$coin_id]
            ];
            $trans = $this->where($where)->field('id,create_time')->order(['create_time'=>'desc'])->value('create_time');
            return $trans?$trans:0;
        }catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return 0;
        }
    }

    /**
     * Notes: 获取转账记录列表
     * @param $uid
     * @param $coin_id
     * @param $start_time
     * @param $end_time
     * @param $page
     * @param $limit
     * @return array
     */
    public function transferList($uid,$coin_id,$start_time = '' ,$end_time = '' ,$page = 1 , $limit = 10)
    {
        try {
            $where = [];
            $where[] = ['t.uid' , '=' , $uid ];
            if (!empty($coin_id)) {
                $where[] = ['t.coin_id' , '=' , $coin_id ];
            }
            if (!empty($start_time)) {
                $start_time  = strtotime($start_time) * 1000;
                $where[] = ['t.create_time', '>=' , $start_time];
            }
            if (!empty($end_time)) {
                $end_time    = strtotime($end_time) * 1000;
                $where[] = ['t.create_time', '<=' , $end_time];
            }
            $list = $this->alias('t')
                ->join('system_coin sc','sc.id=t.coin_id and sc.del_time is null ','left')
                ->where($where)
                ->field('t.*,sc.name_cn as coin_name,sc.name_en')
                ->order('t.create_time desc')
                ->page($page,$limit)
                ->select();
            return $list ? $list->toArray() : [];
        } catch (\Exception $ex){
            Log::error($ex->getMessage());
            return [];
        }
    }


}