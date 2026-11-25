<?php

namespace app\common\service\exam;

use app\common\model\exam\ExamPointLog;
use app\common\model\exam\ExamRecord;
use app\common\model\Users;
use think\facade\Db;

/**
 * 合规考试送积分服务
 *
 * 业务口径（2026-10-22 确认）：
 *  - 仅「考试通过(is_pass=1)」触发，未通过不发放、不写台账；
 *  - 积分 = floor(实得分 obtained_score)，1 分 = 1 积分，向下取整；
 *  - 每人只发一次（台账 uid 唯一）：补考通过按"首次通过"发放，重复通过不再发放；
 *  - 固定发到消费积分 coin_id = 2；
 *  - 入账复用 AccountService，流水类型 code=examPassPoint，
 *    单条流水备注 about=合规考试通过赠送积分。
 *
 * 一致性（与 MallActivityPointService 同范式）：
 *  - 入账与写台账在同一数据库事务内，保证原子；
 *  - 台账 uid 唯一键兜底并发：并发双发时后插入者抛唯一键冲突 → 整个事务回滚，不会重复入账；
 *  - 发放异常被隔离：写 status=2 失败台账 + 错误日志，不向上抛，不影响考试结果返回；
 *  - 失败记录可由命令行 exam:point-grant 幂等补偿（见 app/command/ExamPointGrant.php）。
 */
class ExamPointService
{
    /** 积分流水类型别名（对应 system_water_type.code） */
    const WATER_TYPE_CODE = 'examPassPoint';

    /** 单条流水备注（finance_water.about） */
    const WATER_ABOUT = '合规考试通过赠送积分';

    /** 发放币种：消费积分（固定） */
    const COIN_ID = 2;

    /** 币种中文名（仅用于前端展示） */
    const COIN_NAME = '消费积分';

    /**
     * 按考试记录发放积分（幂等，可重复调用）
     *
     * @param int $uid 用户ID
     * @param int $recordId 考试记录ID（exam_record.id）
     * @return array 前端提示用结构：
     *               granted / points / coin_id / coin_name / already_granted / message
     */
    public function grantByRecord(int $uid, int $recordId): array
    {
        $reward = $this->emptyReward();

        // 1. 记录校验：必须属于本人、有效、且通过
        $record = (new ExamRecord())
            ->where('id', $recordId)
            ->where('uid', $uid)
            ->where('status', 1)
            ->find();
        if (empty($record) || (int)$record['is_pass'] !== 1) {
            return $reward;
        }

        // 2. 积分换算：实得分向下取整（1 分 = 1 积分）
        $points = (float)floor((float)($record['obtained_score'] ?? 0));
        if ($points <= 0) {
            // 修复前的历史记录 obtained_score 恒为 0，此处仅记日志不发放（避免 send(0) 抛异常）
            setErrLog("合规考试送积分跳过：实得分不足 1 分 uid={$uid} record={$recordId} obtained=" . ($record['obtained_score'] ?? 'null'));
            return $reward;
        }

        $logModel = new ExamPointLog();

        // 3. 幂等：已成功发放 → 直接返回（覆盖补考/重复通过与并发重入）
        $exist = $logModel->where('uid', $uid)->find();
        if (!empty($exist) && (int)$exist['status'] === ExamPointLog::STATUS_SUCCESS) {
            $reward['already_granted'] = true;
            // 与发放成功分支保持一致：DB decimal 读出的 "60.00" 统一转 int
            $reward['points'] = (int)$exist['points'];
            $reward['message'] = '积分已于首次通过时赠送';
            return $reward;
        }

        $username = (string)((new Users())->where('id', $uid)->value('username') ?? '');
        $score = (float)($record['obtained_score'] ?? 0);
        $totalScore = (float)($record['total_score'] ?? 0);
        $configId = (int)($record['config_id'] ?? 0);
        $alreadyGranted = false;

        try {
            Db::transaction(function () use ($logModel, $uid, $username, $recordId, $configId, $score, $totalScore, $points, &$alreadyGranted) {
                // 事务内加锁复核：并发请求在此串行化，后到者看到已成功即跳过
                $current = $logModel->where('uid', $uid)->lock(true)->find();
                if (!empty($current) && (int)$current['status'] === ExamPointLog::STATUS_SUCCESS) {
                    $alreadyGranted = true;
                    return;
                }

                // 无台账时先占位（status=2），唯一键 uid 兜底并发双发：
                // 并发下后插入者触发唯一键冲突 → 事务整体回滚 → 不会重复入账
                if (empty($current)) {
                    $logModel->insertAuto([
                        'uid' => $uid,
                        'username' => $username,
                        'record_id' => $recordId,
                        'config_id' => $configId,
                        'score' => $score,
                        'total_score' => $totalScore,
                        'points' => $points,
                        'coin_id' => self::COIN_ID,
                        'type' => ExamPointLog::TYPE_EXAM,
                        'status' => ExamPointLog::STATUS_FAIL,
                        'err_msg' => '',
                        'create_time' => msectime(),
                        'update_time' => msectime(),
                    ]);
                }

                // 入账：复用现有积分账户与流水体系
                account($uid)
                    ->coinId(self::COIN_ID)
                    ->typeCode(self::WATER_TYPE_CODE)
                    ->fromId($recordId)
                    ->fromUid($uid)
                    ->about(self::WATER_ABOUT)
                    ->send($points);

                // 置成功
                $logModel->where('uid', $uid)->save([
                    'username' => $username,
                    'record_id' => $recordId,
                    'config_id' => $configId,
                    'score' => $score,
                    'total_score' => $totalScore,
                    'points' => $points,
                    'coin_id' => self::COIN_ID,
                    'type' => ExamPointLog::TYPE_EXAM,
                    'status' => ExamPointLog::STATUS_SUCCESS,
                    'err_msg' => '',
                    'update_time' => msectime(),
                ]);
            });
        } catch (\Throwable $e) {
            // 可补偿：写失败台账（不覆盖已成功的并发结果）+ 错误日志，不向上抛
            $this->writeFailLog($uid, $username, $recordId, $configId, $score, $totalScore, $points, $e->getMessage());
            setErrLog("合规考试送积分失败 uid={$uid} record={$recordId} points={$points}", $e);
            return $reward;
        }

        if ($alreadyGranted) {
            $reward['already_granted'] = true;
            $reward['message'] = '积分已于首次通过时赠送';
            return $reward;
        }

        $reward['granted'] = true;
        // 积分经 floor 后恒为整数，统一按 int 返回：
        // 避免 json_encode(60.0) 输出 60.0，与 emptyReward() 的 int 0 形成类型不一致
        $reward['points'] = (int)$points;
        $reward['message'] = '已赠送 ' . (int)$points . ' 积分';
        return $reward;
    }

    /**
     * 未发放的空结构（前端按此判断，字段恒定不缺失）
     */
    protected function emptyReward(): array
    {
        return [
            'granted' => false,
            'points' => 0,
            'coin_id' => self::COIN_ID,
            'coin_name' => self::COIN_NAME,
            'already_granted' => false,
            'message' => '',
        ];
    }

    /**
     * 写失败台账（供 exam:point-grant 补偿）
     *
     * 注意：并发场景下另一请求可能已成功入账，此处不得把成功记录覆盖为失败。
     */
    protected function writeFailLog(
        int $uid,
        string $username,
        int $recordId,
        int $configId,
        float $score,
        float $totalScore,
        float $points,
        string $errMsg
    ): void {
        try {
            $logModel = new ExamPointLog();
            $exist = $logModel->where('uid', $uid)->find();
            if (!empty($exist) && (int)$exist['status'] === ExamPointLog::STATUS_SUCCESS) {
                return;
            }

            $now = msectime();
            $data = [
                'username' => $username,
                'record_id' => $recordId,
                'config_id' => $configId,
                'score' => $score,
                'total_score' => $totalScore,
                'points' => $points,
                'coin_id' => self::COIN_ID,
                'type' => ExamPointLog::TYPE_EXAM,
                'status' => ExamPointLog::STATUS_FAIL,
                'err_msg' => mb_substr($errMsg, 0, 500),
                'update_time' => $now,
            ];
            if (!empty($exist)) {
                $logModel->where('id', $exist['id'])->save($data);
            } else {
                $data['create_time'] = $now;
                $logModel->insertAuto($data);
            }
        } catch (\Throwable $e) {
            // 失败台账写入不得影响主流程
            setErrLog("合规考试送积分：写入失败台账异常 uid={$uid} record={$recordId}", $e);
        }
    }
}
