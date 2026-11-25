<?php

namespace app\common\model\esign;

use app\common\model\BaseModel;

/**
 * esign_sign_flow e签宝签署流程记录
 *
 * 依据：docs/分销协议e签宝接入方案-v3.2.md §9.1
 *
 * 设计要点：
 *  - **不持久化 `sign_url`**（含一次性敏感 token），仅留 `short_url`；
 *  - `file_object` 存 OSS objectKey（私有读），**不存 URL**；
 *  - `env` 保证沙箱/生产数据隔离，所有查询必须带 `env` 条件。
 *
 * @property integer $id
 * @property integer $uid 用户ID
 * @property integer $biz_type 1=首次签署 2=重签
 * @property string  $env sandbox/prod
 * @property string  $sign_flow_id e签宝签署流程ID
 * @property string  $template_id 模板ID
 * @property string  $template_version 协议版本号
 * @property string  $signer_account 签署账号（手机号或邮箱）
 * @property integer $signer_account_type 0=未知 1=手机号 2=邮箱
 * @property string  $signer_name 签署人姓名（核验回写）
 * @property integer $status 流程状态
 * @property string  $short_url 短链接
 * @property string  $file_object 已签文件 objectKey
 * @property integer $last_check_time 对账最近查询时间（秒）
 * @property integer $finish_time 签署完成时间（秒）
 */
class EsignSignFlow extends BaseModel
{
    /** 业务类型：首次签署 */
    const BIZ_FIRST = 1;
    /** 业务类型：存量重签（D3，只做签署动作，不推进状态机） */
    const BIZ_RESIGN = 2;

    /** 创建中（流程已建、链接未就绪） */
    const STATUS_CREATING = 0;
    /** 签署中 */
    const STATUS_SIGNING = 1;
    /** 已完成 */
    const STATUS_FINISHED = 2;
    /** 已过期 */
    const STATUS_EXPIRED = 3;
    /** 已撤销 */
    const STATUS_REVOKED = 4;
    /** 失败（含拒签） */
    const STATUS_FAILED = 5;

    /** 状态映射 */
    const STATUS_MAP = [
        self::STATUS_CREATING => '创建中',
        self::STATUS_SIGNING  => '签署中',
        self::STATUS_FINISHED => '已完成',
        self::STATUS_EXPIRED  => '已过期',
        self::STATUS_REVOKED  => '已撤销',
        self::STATUS_FAILED   => '失败',
    ];

    /** 业务类型映射 */
    const BIZ_MAP = [
        self::BIZ_FIRST  => '首次签署',
        self::BIZ_RESIGN => '重签',
    ];

    /** 进行中状态（用于「进行中流程复用」与对账扫描） */
    const STATUS_IN_PROGRESS = [self::STATUS_CREATING, self::STATUS_SIGNING];

    protected $connection = 'mysql';
    protected $table = 'esign_sign_flow';
    protected $pk = 'id';

    /**
     * 状态文案
     */
    public static function statusName(int $status): string
    {
        return self::STATUS_MAP[$status] ?? '未知';
    }

    /**
     * 业务类型文案
     */
    public static function bizName(int $bizType): string
    {
        return self::BIZ_MAP[$bizType] ?? '未知';
    }

    /**
     * 是否存在「已完成」的签署记录（用于门禁判定与重签标记排除）
     *
     * @param int    $uid
     * @param string $env 运行环境，默认取当前环境
     */
    public static function hasFinished(int $uid, string $env = ''): bool
    {
        if ($uid <= 0) {
            return false;
        }
        $env = $env !== '' ? $env : (string)config('esign.env', 'prod');
        return (new self())->where('uid', $uid)
            ->where('env', $env)
            ->where('status', self::STATUS_FINISHED)
            ->whereNull('del_time')
            ->value('id') > 0;
    }
}
