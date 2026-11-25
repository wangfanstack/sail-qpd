<?php


namespace app\admin\model\user;

use app\admin\model\Users;

class UserRelation extends \app\common\model\user\UserRelation
{
    public function usersInfo()
    {
        return $this->hasOne(Users::class, 'id', 'uid')
            ->field('id,username,mobile,email,is_agent,agent_level,active,level,level_v')
            ->bind(['mobile', 'email','is_agent','agent_level','is_distributor','active','level','level_v']);
    }

    public function userTotal()
    {
        return $this->hasOne(UserTotal::class, 'uid', 'uid')
            ->field('income,income_today,income_yesterday,self_amount,team_amount,total_amount,re_amount,re_team_amount,re_team_total')
            ->bind(['self_amount','re_team_total']);
    }
}