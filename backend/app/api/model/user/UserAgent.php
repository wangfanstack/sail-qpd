<?php

namespace app\api\model\user;


use app\api\model\Users;

class UserAgent extends \app\common\model\user\UserAgent
{
    /**
     * 关联用户表子模型
     * @return \think\model\relation\HasOne
     */
    public function user()
    {
        return $this->hasOne(Users::class, 'id', 'uid')->bind([
            'nick_name',
            'true_name',
            'head_img',
        ]);
    }
    /**
     * 关联推荐关系表子模型
     * @return \think\model\relation\HasOne
     */
    public function relation()
    {
        return $this->hasOne(UserRelation::class, 'uid', 'uid')->bind([
            'dai',
            're_path'
        ]);
    }
}