<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/8/1
 * Time: 17:11
 */

namespace app\common\service\user;

use app\common\exceptions\AppException;
use app\common\model\BaseModel;
use app\common\model\user\UserRelation;
use app\common\model\Users;
use think\db\Query;
use think\facade\Db;
use think\Model;

class UserService
{
    private $uid;

    private Users $userInfo;

    private Users $model;

    public function __construct($uid, Users $model)
    {
        $this->uid = $uid;
        $this->model = $model;
        $this->userInfo = $model->find($this->uid);
    }

    public function info()
    {
        return $this->userInfo;
    }

    /**
     * 获取用户平台信息
     * @param $platform
     * @return BaseModel|array|mixed|Query|Model
     */
    public function getPlatform($platform)
    {
        $platform = new UserPlatformService('wx');
        return $platform->getUser($this->uid);
    }

    public function verifyPasswd($passwd)
    {
        return passwordVerify($passwd, $this->userInfo['password']);
    }

    public function verifySafePasswd($passwd)
    {
        if (empty($this->userInfo['safe_password'])) {
            throw new AppException('请设置交易密码');
        }
        return passwordVerify($passwd, $this->userInfo['safe_password']);
    }

    /**
     * 设置用户激活
     * @param $uid /用户id
     * @param $referral_id
     * @param $re_path
     * @return bool
     */
    public function setActive($uid, $referral_id, $re_path)
    {
        $r_model = new UserRelation();
        try {
            Db::transaction(function () use ($uid, $referral_id, $re_path, $r_model) {
                //激活用户
                $re = $this->model->where(['id' => $uid])->save(['active' => 1]);
                if (!$re) {
                    throw new AppException('设置用户为激活状态失败:'. $uid);
                }
                if(!empty($referral_id)) {
                    //累加直推人
                    $re = $r_model->where(['uid' => $referral_id])->inc('re_act_num')->save();
                    if ( ! $re) {
                        throw new AppException('累加直推人的激活人数失败:' . $referral_id);
                    }
                    //累加推荐团队
                    $re = $r_model->where([['uid', 'in', explode(',', $re_path)]])->inc('re_act_team_num')->save();
                    if ( ! $re) {
                        throw new AppException('累加直推团队的激活人数失败:' . $referral_id);
                    }
                }
            });
        } catch (\Throwable $ex){
            setErrLog('设置用户激活', $ex);
            return false;
        }

        return true;
    }


}