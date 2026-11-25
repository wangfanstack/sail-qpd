<?php

namespace app\common\model;

use app\common\model\user\UserAccount;
use app\common\model\user\UserRelation;
use app\common\model\user\UserTotal;

/**
 * users 用户表
 * @property integer $id (主键)
 * @property string $first 首字母
 * @property string $username 用户名
 * @property string $nick_name 昵称
 * @property string $true_name 真实姓名
 * @property string $head_img 头像
 * @property string $mobile_area 手机号地区【国家】
 * @property string $mobile 手机号
 * @property string $email 邮箱
 * @property string $openid openid
 * @property string $password 登录密码
 * @property string $safe_password 交易密码
 * @property string $orange_key 邀请码
 * @property integer $birthday 生日
 * @property integer $sex 性别
 * @property integer $wedlock 婚姻状况
 * @property string $education 教育程度
 * @property string $vocation 职业
 * @property string $card_no 身份证号码
 * @property string $idcard_img1 身份证正面照
 * @property string $idcard_img2 身份证背面照
 * @property integer $level 用户级别【以配置里面的level_name为准】【用户自己使用：max(level, level_v)】
 * @property integer $level_v 用户业绩级别【以配置里面的level_name为准】【上级判断晋级使用】
 * @property integer $is_agent 是否代理【0否、1是】
 * @property integer $agent_level 代理级别(0非代理，1县区代理，2市级代理，3省级代理)【以配置里面的agent_name为准】
 * @property integer $is_distributor 是否分销员【0否、1是】
 * @property integer $im_status IM开启状态【0关闭、1开启】
 * @property integer $status 状态(0禁用 1正常)
 * @property integer $active 激活状态【0否 1是，商城购物后变激活】
 * @property integer $disclaimer 平台免责声明状态(0未同意 1同意)
 * @property string $lang 偏好语言
 * @property string $reg_ip 注册时IP地址
 * @property integer $reg_type 注册类型(0正常注册 1小程序注册)
 * @property string $login_ip 登录ip
 * @property string $login_type 登录类型，信任登录或者普通登录
 * @property integer $login_time 登录时间
 * @property integer $create_time 提交时间
 * @property integer $update_time 最后更新时间
 * @property integer $del_time 删除时间(0未删除)
 */
class Users extends BaseModel
{
    /**
     * The connection name for the model.
     * @var string|null
     */
    protected $connection = 'mysql';
    
    /**
     * The table associated with the model.
     * @var string
     */
    protected $table = 'users';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';

    /**
     * 关联推荐关系表子模型
     * @return \think\model\relation\HasOne
     */
    public function relation()
    {
        return $this->hasOne(UserRelation::class, 'uid')->bind([
            'referral_id',
            'referral_name',
            'dai',
            're_path',
            're_num',
            'mark_area',
            're_team_num',
            're_act_num',
            're_act_team_num',
            'max_site_uid',
            'max_site_amount'
        ]);
    }


    /**
     * 关联统计表子模型
     * @return \think\model\relation\HasOne
     */
    public function total()
    {
        return $this->hasOne(UserTotal::class, 'uid')->bind([
            'income',
            'wait_income',
            'income_today',
            'income_yesterday',
            'has_bonus_limit',
            'bonus_limit',
            'self_amount',
            'team_amount',
            'total_amount',
            're_amount',
            're_team_amount',
            're_team_total',
            'gift_amount'
        ]);
    }

    public function account()
    {
        return $this->hasMany(UserAccount::class, 'uid')->bind([
            'coin_id',
            'amount',
            'd_amount',
            's_amount',
            'in_amount',
            'out_amount'
        ]);
    }

    /**
     * 获取推荐路径对应的用户
     * @param $re_path
     * @return array
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function getRePathList($re_path)
    {
        $where = [
            ['u.id','in',$re_path],
        ];
        $list = self::alias('u')
            ->join('user_relation ur','ur.uid=u.id','left')
            ->field('u.*,ur.referral_id,ur.referral_name,ur.mark_area,ur.re_num')
            ->order('ur.dai desc')
            ->where($where)->select();
        return $list->toArray();
    }
}
