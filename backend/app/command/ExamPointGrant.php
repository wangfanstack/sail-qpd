<?php
/**
 * 合规考试送积分补偿/重跑（幂等）
 *
 * 用法：
 *   php webman exam:point-grant                 # 补偿全部「已通过但未发积分」的用户
 *   php webman exam:point-grant --uid=123       # 只处理指定用户
 *   php webman exam:point-grant --limit=500     # 单次处理上限（默认 200）
 *
 * 适用场景：
 *   - 发放积分时账户/流水异常，台账落为 status=2（失败），事后重跑修复；
 *   - 首次部署本功能时，对「历史上已通过」的考试记录批量补发。
 *
 * 幂等保证：复用 ExamPointService::grantByRecord()，
 *   台账 uid 唯一 + 事务内加锁复核，重复执行不会重复发放。
 *
 * ⚠️ 注意：本功能上线前产生的历史考试记录 obtained_score 恒为 0（旧代码未写入），
 *    在回填实得分之前，这些记录会被跳过（脚本会统计 skipped 数量）。
 */

namespace app\command;

use app\common\model\exam\ExamPointLog;
use app\common\model\exam\ExamRecord;
use app\common\service\exam\ExamPointService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class ExamPointGrant extends Command
{
    protected static $defaultName = 'exam:point-grant';
    protected static $defaultDescription = '合规考试送积分补偿（对已通过但未发积分的考试记录幂等补发）';

    protected function configure(): void
    {
        $this->addOption('uid', null, InputOption::VALUE_REQUIRED, '只处理指定用户ID')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, '单次处理用户数上限', 200);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $uid = (int)$input->getOption('uid');
        $limit = max(1, (int)$input->getOption('limit'));

        // 每个用户取「最早一次通过」的记录作为发放依据（id 自增，与时间同序）
        $query = (new ExamRecord())
            ->where('is_pass', 1)
            ->where('status', 1)
            ->field('uid, MIN(id) AS record_id, MIN(create_time) AS first_time');
        if ($uid > 0) {
            $query->where('uid', $uid);
        }
        $rows = $query->group('uid')->order('first_time', 'asc')->limit($limit)->select()->toArray();

        if (empty($rows)) {
            $output->writeln('没有需要处理的考试通过记录。');
            return self::SUCCESS;
        }

        // 批量排除已成功发放的用户
        $uids = array_column($rows, 'uid');
        $doneUids = (new ExamPointLog())
            ->where('status', ExamPointLog::STATUS_SUCCESS)
            ->whereIn('uid', $uids)
            ->column('uid');
        $doneUids = array_flip(array_map('intval', $doneUids));

        $service = new ExamPointService();
        $stat = ['scanned' => count($rows), 'granted' => 0, 'already' => 0, 'failed' => 0, 'skipped' => 0];

        foreach ($rows as $row) {
            $rowUid = (int)$row['uid'];
            $recordId = (int)$row['record_id'];

            if (isset($doneUids[$rowUid])) {
                $stat['already']++;
                continue;
            }

            $reward = $service->grantByRecord($rowUid, $recordId);
            if (!empty($reward['granted'])) {
                $stat['granted']++;
                $output->writeln(sprintf('  [发放成功] uid=%d record=%d points=%s', $rowUid, $recordId, $reward['points']));
                continue;
            }
            if (!empty($reward['already_granted'])) {
                $stat['already']++;
                continue;
            }

            // 未发放：区分「失败」（台账 status=2，可重跑）与「跳过」（得分不足/记录异常）
            $logStatus = (new ExamPointLog())->where('uid', $rowUid)->value('status');
            if ((int)$logStatus === ExamPointLog::STATUS_FAIL) {
                $stat['failed']++;
                $output->writeln(sprintf('  [发放失败] uid=%d record=%d（详见台账 err_msg 与错误日志）', $rowUid, $recordId));
            } else {
                $stat['skipped']++;
                $output->writeln(sprintf('  [跳过] uid=%d record=%d（实得分不足1分或无有效记录）', $rowUid, $recordId));
            }
        }

        $output->writeln('合规考试送积分补偿完成：' . json_encode($stat, JSON_UNESCAPED_UNICODE));
        return self::SUCCESS;
    }
}
