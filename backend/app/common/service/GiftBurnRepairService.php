<?php

namespace app\common\service;

use app\common\model\finance\FinanceEarnings;
use app\common\model\mall\MallActivityGoods;
use app\common\model\mall\MallOrder;

/**
 * 礼包占比烧伤历史数据修补服务
 * ---------------------------------------------------------------------------
 * 背景：礼包等级烧伤（占比烧伤）已由「入账时计算」前移至「奖金生成时计算」
 *      （CheckBonus::sendBonus 按 已购礼包PV/本次订单PV 口径计算烧伤差额并写入 enter_fire，
 *      finance_earnings.finish 保存烧伤后金额，见 GiftPackService::calcCreditAmount）。
 *      旧口径生成的记录 enter_fire=0、finish=烧伤前原始金额，入账流水（finance_water_cash）
 *      却是按烧伤后金额写入，导致「记录 finish」与「实际入账流水」不一致。
 * 排查方式：对比佣金记录 finance_earnings.finish 与入账流水 finance_water_cash.amount 的合计
 *      （关联键：finance_water_cash.from_id = finance_earnings.id 且 uid 一致；
 *      合计含复销流水，与 finish = 主入账 + 复销 语义对齐），不一致的记录按以下规则修补：
 *       - finish > 实际入账（旧口径烧伤差额未在记录中体现）：
 *         以流水为准修正记录字段（enter_fire=差额、finish=实入账金额、other 追加差额）。
 *         资金已按实入账金额发放，仅改字段即可恢复账实一致，安全可执行；
 *       - 实际入账 > finish（多入账异常）：生成资金冲正 SQL（扣回多入账金额 +
 *         写入负流水冲正），需显式开启 $includeCredited，执行前人工核对余额；
 *       - 未入账(active=0)无流水记录：按当前口径（GiftPackService::calcCreditAmount）
 *         重算应入账金额修正字段（资金未动，安全可执行）。
 * 幂等防重：修正后 finish 与流水一致、或 enter_fire>0 者自动跳过，脚本可安全重复执行。
 */
class GiftBurnRepairService
{
    /** 礼包烧伤适用奖金类别：推广佣金(1)/增量佣金(2)，与 CheckBonus::sendBonus 判定一致 */
    private const BURN_CLASSES = [1, 2];

    /** 参与礼包等级烧伤的商品类型：礼包(2)/算力礼包(3) */
    private const GIFT_GOODS_TYPES = [MallActivityGoods::GOODS_TYPE_GIFT, MallActivityGoods::GOODS_TYPE_CALC_POWER];

    /** 金额容差（元）：用于浮点比较，对应 decimal 精度 */
    private const AMOUNT_EPSILON = 0.005;

    /** 冲正操作备注前缀 */
    private const PATCH_ABOUT = '礼包占比烧伤口径修正';

    /** 查询时间范围（毫秒时间戳，闭区间） */
    private int $startMs;
    private int $endMs;

    /** 是否生成已入账记录的冲正 SQL（默认 false，仅修补未入账记录） */
    private bool $includeCredited;

    /** 入账流水表名（默认 finance_water_cash） */
    private string $waterTable;

    /**
     * @param int $startMs 起始时间（毫秒时间戳）
     * @param int $endMs   结束时间（毫秒时间戳）
     * @param bool $includeCredited 是否生成已入账多入账记录的冲正 SQL（默认 false）
     * @param string $waterTable 入账流水表名（用于与 finish 对比）
     */
    public function __construct(int $startMs, int $endMs, bool $includeCredited = false, string $waterTable = 'finance_water_cash')
    {
        if ($startMs <= 0 || $endMs < $startMs) {
            throw new \InvalidArgumentException('无效的查询时间范围');
        }
        $this->startMs = $startMs;
        $this->endMs = $endMs;
        $this->includeCredited = $includeCredited;
        $this->waterTable = $waterTable;
    }

    /**
     * 查询候选记录并生成修补 SQL 脚本
     * @return array [
     *   'summary'     => ['total', 'patched_update', 'patched_reversal', 'skipped', 'invalid'],
     *   'update_sql'  => string[] 可直接执行的字段修正 UPDATE（未涉及资金）
     *   'reversal_sql' => string[] 需人工核对后执行的资金冲正（多入账扣回）
     *   'skipped'     => [['id','uid','class','active','reason'], ...] 无需修补的记录及原因
     *   'invalid'     => [['id','uid','class','reason'], ...] 校验失败记录
     * ]
     */
    public function buildRepairSql(): array
    {
        $list = $this->fetchCandidates();

        $updateSql = [];
        $reversalSql = [];
        $skipped = [];
        $invalid = [];

        $giftService = new GiftPackService();
        foreach ($list as $record) {
            // 1. 完整性/合法性校验
            $err = $this->validateRecord($record);
            if ($err !== null) {
                $invalid[] = [
                    'id' => $record['id'], 'uid' => $record['uid'],
                    'class' => $record['class'], 'reason' => $err,
                ];
                continue;
            }

            $finish = (float)$record['finish'];
            $hasWater = (int)$record['water_count'] > 0;
            $waterTotal = (float)$record['water_total'];

            // 2. 有流水：以流水为事实，对比 finish 与实入账金额
            if ($hasWater) {
                // 2.1 金额一致 → 账实相符，无需修补
                if (abs($finish - $waterTotal) <= self::AMOUNT_EPSILON) {
                    $skipped[] = [
                        'id' => $record['id'], 'uid' => $record['uid'],
                        'class' => $record['class'], 'active' => $record['active'],
                        'reason' => "流水金额({$waterTotal})与 finish({$finish})一致",
                    ];
                    continue;
                }
                // 2.2 finish > 实际入账：旧口径烧伤差额未在记录中体现
                //     资金已按实入账金额发放，以流水为准修正记录字段（不动余额，安全）
                if ($finish > $waterTotal) {
                    $diff = sub($finish, $waterTotal, 6);
                    $updateSql[] = $this->buildUpdateSql($record, [
                        'enter_fire' => $diff,
                        'new_finish' => $waterTotal,
                        'old_finish' => $finish,
                        'diff' => $diff,
                    ]);
                    continue;
                }
                // 2.3 实际入账 > finish：多入账异常，需资金冲正（需显式开启）
                if (!$this->includeCredited) {
                    $skipped[] = [
                        'id' => $record['id'], 'uid' => $record['uid'],
                        'class' => $record['class'], 'active' => $record['active'],
                        'reason' => "多入账 " . sub($waterTotal, $finish, 6) . ' 元：需开启 includeCredited 或人工冲正',
                    ];
                    continue;
                }
                $reversalSql[] = $this->buildReversalSql($record, sub($waterTotal, $finish, 6));
                continue;
            }

            // 3. 无流水：未入账记录（active=0），按当前口径重算应入账金额修正字段
            if ((int)$record['active'] === 1) {
                $invalid[] = [
                    'id' => $record['id'], 'uid' => $record['uid'],
                    'class' => $record['class'],
                    'reason' => '已入账(active=1)但流水表中无对应入账记录，需人工核查',
                ];
                continue;
            }
            $calc = $this->calcPatch($record, $giftService);
            if ($calc['patch'] === null) {
                $skipped[] = [
                    'id' => $record['id'], 'uid' => $record['uid'],
                    'class' => $record['class'], 'active' => 0,
                    'reason' => $calc['reason'],
                ];
                continue;
            }
            $updateSql[] = $this->buildUpdateSql($record, $calc['patch']);
        }

        return [
            'summary' => [
                'total' => count($list),
                'patched_update' => count($updateSql),
                'patched_reversal' => count($reversalSql),
                'skipped' => count($skipped),
                'invalid' => count($invalid),
            ],
            'update_sql' => $updateSql,
            'reversal_sql' => $reversalSql,
            'skipped' => $skipped,
            'invalid' => $invalid,
        ];
    }

    /**
     * 查询候选记录：礼包订单（goods_type IN [2,3]）产生的推广佣金/增量佣金记录，
     * 附带订单 PV 子查询与入账流水（finance_water_cash）汇总子查询，供对比与重算使用。
     * @return array
     */
    private function fetchCandidates(): array
    {
        $waterTable = $this->waterTable;
        $list = (new FinanceEarnings())
            ->alias('e')
            ->join(['mall_order' => 'o'], 'o.id = e.from_id')
            ->field('e.*, o.goods_type AS order_goods_type')
            ->fieldRaw(
                '(SELECT IFNULL(SUM(og.pv_value), 0) FROM `mall_order_goods` og'
                . ' WHERE og.order_id = o.id) AS order_pv'
            )
            ->fieldRaw(
                "(SELECT IFNULL(SUM(wc.amount), 0) FROM `{$waterTable}` wc"
                . ' WHERE wc.from_id = e.id AND wc.uid = e.uid) AS water_total'
            )
            ->fieldRaw(
                "(SELECT COUNT(*) FROM `{$waterTable}` wc2"
                . ' WHERE wc2.from_id = e.id AND wc2.uid = e.uid) AS water_count'
            )
            ->whereIn('o.goods_type', self::GIFT_GOODS_TYPES)
            ->whereIn('e.class', self::BURN_CLASSES)
            ->where('e.active', 'in', [0, 1])
            ->whereNull('e.del_time')
            ->where('e.create_time', '>=', $this->startMs)
            ->where('e.create_time', '<=', $this->endMs)
            ->select();
        return $list ? $list->toArray() : [];
    }

    /**
     * 校验原入账数据的完整性与合法性
     * @param array $record 收益记录
     * @return string|null 返回错误描述；合法返回 null
     */
    private function validateRecord(array $record): ?string
    {
        if (empty($record['id']) || empty($record['uid'])) {
            return '缺少 id/uid';
        }
        if (!is_numeric($record['amount']) || (float)$record['amount'] < 0) {
            return "amount 非法: {$record['amount']}";
        }
        if (!is_numeric($record['finish']) || (float)$record['finish'] < 0) {
            return "finish 非法: {$record['finish']}";
        }
        if (!is_numeric($record['top_fire']) || (float)$record['top_fire'] < 0) {
            return "top_fire 非法: {$record['top_fire']}";
        }
        if (!is_numeric($record['enter_fire']) || (float)$record['enter_fire'] < 0) {
            return "enter_fire 非法: {$record['enter_fire']}";
        }
        // 金额守恒：finish = amount - top_fire - enter_fire（容忍 1 分内浮点误差）
        $expected = sub(sub((float)$record['amount'], (float)$record['top_fire'], 6), (float)$record['enter_fire'], 6);
        if (abs($expected - (float)$record['finish']) > self::AMOUNT_EPSILON) {
            return "金额不守恒: finish={$record['finish']} != amount({$record['amount']}) - top_fire({$record['top_fire']}) - enter_fire({$record['enter_fire']})";
        }
        return null;
    }

    /**
     * 按当前结算模式重算烧伤差额（仅用于 active=0 无流水的未入账记录）
     * @param array $record 收益记录（含 order_pv 订单PV）
     * @param GiftPackService $giftService
     * @return array ['patch' => array|null, 'reason' => string|null]
     *   patch: ['enter_fire','new_finish','old_finish','diff'] 需要修补时返回
     */
    private function calcPatch(array $record, GiftPackService $giftService): array
    {
        $bonus = (float)$record['amount'];
        $topFire = (float)$record['top_fire'];
        $oldFinish = (float)$record['finish'];

        // 已写入烧伤差额（新口径生成）→ 防重复修补
        if ((float)$record['enter_fire'] > 0) {
            return ['patch' => null, 'reason' => '已按新口径写入 enter_fire，跳过防重复'];
        }

        $level = BonusService::getUserEffectiveLevel((int)$record['uid']);
        $creditBonus = $giftService->calcCreditAmount(
            (int)$record['uid'], $level, $bonus, (float)$record['order_pv']
        );
        $enterFire = sub($bonus, $creditBonus, 2);
        if ($enterFire <= 0) {
            return ['patch' => null, 'reason' => '当前口径下无烧伤（已晋升/无上限/累计已购达上限）'];
        }

        $newFinish = sub(sub($bonus, $topFire, 6), $enterFire, 6);
        if ($newFinish < 0) {
            $newFinish = 0;
        }
        // 重算后金额与现 finish 一致 → 无需修补
        if (abs($oldFinish - $newFinish) <= self::AMOUNT_EPSILON) {
            return ['patch' => null, 'reason' => '重算金额与现 finish 一致，无需修补'];
        }

        return [
            'patch' => [
                'enter_fire' => $enterFire,
                'new_finish' => $newFinish,
                'old_finish' => $oldFinish,
                'diff' => sub($oldFinish, $newFinish, 6),
            ],
            'reason' => null,
        ];
    }

    /**
     * 生成记录字段修正 UPDATE（不涉及资金变动，可直接执行）
     * @param array $record
     * @param array $patch
     * @return string
     */
    private function buildUpdateSql(array $record, array $patch): string
    {
        $id = (int)$record['id'];
        $enterFire = number_format((float)$patch['enter_fire'], 6, '.', '');
        $newFinish = number_format((float)$patch['new_finish'], 6, '.', '');
        $other = $this->buildPatchedOther($record['other'] ?? '', $patch['enter_fire']);
        return sprintf(
            "UPDATE `finance_earnings` SET `enter_fire` = %s, `finish` = %s, `other` = '%s'"
            . " WHERE `id` = %d AND `enter_fire` = 0;",
            $enterFire, $newFinish, addslashes($other), $id
        );
    }

    /**
     * 生成多入账冲正 SQL：扣回多入账金额 + 写入负流水冲正 + 修正记录字段
     * 资金操作，需人工核对余额后再执行；balance 通过子查询取自 user_account 真实余额。
     * @param array $record
     * @param float $excess 多入账金额（>0）
     * @return string
     */
    private function buildReversalSql(array $record, float $excess): string
    {
        $id = (int)$record['id'];
        $uid = (int)$record['uid'];
        $coinId = (int)$record['coin_id'];
        $excess = number_format($excess, 6, '.', '');
        $finish = number_format((float)$record['finish'], 6, '.', '');
        $username = addslashes((string)($record['username'] ?? ''));
        $fromName = addslashes((string)($record['from_name'] ?? ''));
        $fromUid = (int)($record['from_uid'] ?? $uid);
        $typeCode = addslashes((string)($record['type_code'] ?? ''));
        $about = addslashes(self::PATCH_ABOUT . '：扣回多入账奖金（收益记录#' . $id . '）');
        $now = msectime();

        return implode("\n", [
            "-- 收益记录 #{$id}：finish={$finish}，实入账流水合计多出 {$excess} 元（多入账）",
            "-- 资金操作：执行前请人工核对 uid={$uid} 可用余额，确认无误后再执行以下语句",
            "UPDATE `user_account` SET `amount` = `amount` - {$excess}"
            . " WHERE `uid` = {$uid} AND `coin_id` = {$coinId};",
            "INSERT INTO `{$this->waterTable}`"
            . " (`uid`, `username`, `type_code`, `class`, `amount`, `balance`, `from_id`, `from_uid`, `from_name`, `about`, `create_time`)",
            "SELECT {$uid}, '{$username}', '{$typeCode}', 0, -{$excess}, `amount`, '{$id}', {$fromUid}, '{$fromName}', '{$about}', {$now}"
            . " FROM `user_account` WHERE `uid` = {$uid} AND `coin_id` = {$coinId};",
            "UPDATE `finance_earnings` SET `enter_fire` = {$excess}"
            . " WHERE `id` = {$id} AND `enter_fire` = 0;",
            '',
        ]);
    }

    /**
     * 构造修正后的 other 公式：原公式后追加烧伤差额，与 calculateAmount 的
     * '$other .= "-" . $enterFire' 写法保持一致。
     * @param string $other 原公式
     * @param float $enterFire 烧伤差额
     * @return string
     */
    private function buildPatchedOther(string $other, float $enterFire): string
    {
        return trim($other) . '-' . number_format($enterFire, 6, '.', '');
    }
}
