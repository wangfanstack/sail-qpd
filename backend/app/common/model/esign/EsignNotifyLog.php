<?php

namespace app\common\model\esign;

use app\common\model\BaseModel;

/**
 * esign_notify_log e签宝回调流水（幂等 + 留痕）
 *
 * 依据：docs/分销协议e签宝接入方案-v3.2.md §8.2 / §9.2
 *
 * 幂等策略：唯一键 `sign_flow_id + action + signer_ref`。
 * ⚠️ e签宝官方回调 Body **没有 `eventId` 字段**，故不可用 eventId 去重；
 *    `signer_ref` 由 `order` / `accountId` / `thirdOrderNo` 组合而成（视回调实参而定）。
 *
 * ⚠️ `raw` 存回调原文时**必须脱敏**，禁止写入身份证号明文（见 §14.3 第 4 条）。
 *
 * @property integer $id
 * @property string  $sign_flow_id
 * @property string  $action 事件类型
 * @property string  $signer_ref 签署方标识
 * @property string  $env sandbox/prod
 * @property integer $verify_ok 验签是否通过
 * @property string  $raw 回调原文（已脱敏）
 */
class EsignNotifyLog extends BaseModel
{
    protected $connection = 'mysql';
    protected $table = 'esign_notify_log';
    protected $pk = 'id';
}
