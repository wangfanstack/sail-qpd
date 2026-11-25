<?php

namespace app\admin\model\finance;


class FinanceWithdraw extends \app\common\model\finance\FinanceWithdraw
{
    // 毫秒时间戳字段（bigint(13)），range 区间查询时按毫秒构造 between 条件
    public $msTimeFields = ['post_time', 'pass_time', 'del_time', 'end_time', 'create_time', 'update_time'];

}
