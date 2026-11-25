<?php

namespace app\common\model\distributor;

use app\common\model\BaseModel;

/**
 * distributor_unlock_whitelist 解锁分销员白名单表
 * 后台指定用户可跳过分销入驻流程中的部分或全部强制步骤（签署承诺书/培训学习/资格考试），一键成为正式分销员
 *
 * @property integer $id          主键
 * @property integer $uid         用户ID
 * @property integer $skip_steps  跳过的入驻步骤位掩码（1=第1步签署承诺书 2=第2步培训学习 4=第3步资格考试，可任意组合）
 * @property string  $remark      备注说明
 * @property integer $admin_id    操作管理员ID
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 */
class DistributorUnlockWhitelist extends BaseModel
{
    /** 跳过第1步：签署分销承诺书 */
    const SKIP_STEP_SIGN = 1;
    /** 跳过第2步：完成分销培训学习 */
    const SKIP_STEP_TRAINING = 2;
    /** 跳过第3步：通过分销资格考试 */
    const SKIP_STEP_EXAM = 4;

    /** 三个强制步骤名称（按位掩码顺序） */
    const STEP_NAMES = [
        self::SKIP_STEP_SIGN      => '签署分销承诺书（第1步）',
        self::SKIP_STEP_TRAINING  => '完成分销培训学习（第2步）',
        self::SKIP_STEP_EXAM      => '通过分销资格考试（第3步）',
    ];

    /** 合法的 skip_steps 取值范围（位掩码组合） */
    const ALLOWED_SKIP_STEPS = [1, 2, 3, 4, 5, 6, 7];

    protected $connection = 'mysql';
    protected $table = 'distributor_unlock_whitelist';
    protected $pk = 'id';

    /**
     * 判断用户是否在解锁分销员白名单中
     * @param int $uid
     * @return bool
     */
    public static function isWhitelist(int $uid): bool
    {
        return (new self())->where('uid', $uid)->count() > 0;
    }

    /**
     * 获取用户的解锁白名单记录
     * @param int $uid
     * @return array|null
     */
    public static function getByUid(int $uid): ?array
    {
        $row = (new self())->where('uid', $uid)->find();
        return $row ? $row->toArray() : null;
    }

    /**
     * 获取用户的跳过步骤位掩码（0 = 不在白名单或无跳过配置）
     * @param int $uid
     * @return int
     */
    public static function getSkipSteps(int $uid): int
    {
        if ($uid <= 0) {
            return 0;
        }
        return (int)(new self())->where('uid', $uid)->value('skip_steps');
    }

    /**
     * 用户白名单是否配置了跳过指定步骤
     * @param int $uid
     * @param int $step 步骤位（SKIP_STEP_SIGN / SKIP_STEP_TRAINING / SKIP_STEP_EXAM）
     * @return bool
     */
    public static function hasSkipStep(int $uid, int $step): bool
    {
        if ($uid <= 0 || $step <= 0) {
            return false;
        }
        $skip = self::getSkipSteps($uid);
        return $skip > 0 && ($skip & $step) === $step;
    }

    /**
     * 将位掩码解码为步骤名称列表
     * @param int $skipSteps
     * @return array
     */
    public static function decodeSteps(int $skipSteps): array
    {
        $names = [];
        foreach (self::STEP_NAMES as $bit => $name) {
            if ($skipSteps & $bit) {
                $names[] = $name;
            }
        }
        return $names;
    }

    /**
     * 校验位掩码是否合法
     * @param int $skipSteps
     * @return bool
     */
    public static function isValidSkipSteps(int $skipSteps): bool
    {
        return in_array((int)$skipSteps, self::ALLOWED_SKIP_STEPS, true);
    }
}
