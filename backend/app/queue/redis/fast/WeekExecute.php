<?php


namespace app\queue\redis\fast;

use app\common\exceptions\AppException;
use app\common\model\user\UserMarketChangeLog;
use app\common\model\user\UserRelation;
use support\Log;
use think\facade\Db;

class WeekExecute
{
    // 市场区域常量
    private const MARKET_AREA_1 = 1;
    private const MARKET_AREA_2 = 2;
    private const MARKET_AREA_3 = 3;
    /** 市场 4：0 元分销员专属市场（不参与周轮换，方案 §3.10/C3/C7 已确认） */
    private const MARKET_AREA_ZERO = 4;
    private const MIN_MARKET_COUNT = 2;
    
    protected UserRelation $urModel;

    public function __construct()
    {
        $this->urModel = new UserRelation();
    }

    public function startRotate(): void
    {
        try{
            // 用户下级有市场时轮换（显式排除市场 4：0 元下级不应触发领导人进入轮换流程，
            // 避免存量补标后大面积空跑，方案 §3.10/R11）
            $where = [
                ['mark_area', '>', self::MIN_MARKET_COUNT], //有两个以上市场才需要轮换
                ['mark_area', '<>', self::MARKET_AREA_ZERO],
            ];
            $urList = $this->urModel->where($where)->field('referral_id as uid')->group('referral_id')->select()->toArray();
            $leaderCount = 0;
            $successCount = 0;
            $failCount = 0;
            if ($urList) { //查出对应领导人id
                foreach ($urList as $item) {
                    $list = $this->getMarkUserList($item['uid']);
                    // 透传领导人ID，用于市场轮换日志溯源
                    $stats = $this->replaceMarketUsers($list, (int)$item['uid']);
                    $leaderCount++;
                    $successCount += $stats['success'];
                    $failCount += $stats['fail'];
                }
            }
            // 汇总日志：便于宏观排查每次轮换任务的处理规模
            Log::info('市场轮换任务完成', [
                'leader_count'  => $leaderCount,
                'success_count' => $successCount,
                'fail_count'    => $failCount,
                'time'          => msectime(),
            ]);
        }catch (\Exception $ex){
            setErrLog('市场轮换失败', $ex);
        }
    }

    private function replaceMarketUsers(array &$users, int $referralId): array
    {
        $stats = ['success' => 0, 'fail' => 0];

        // 分离市场编号为 1、2 和 3 的用户
        $area1User = null;
        $area2User = null;
        $area3Users = [];

        foreach ($users as $user) {
            switch ($user['mark_area']) {
                case self::MARKET_AREA_1:
                    $area1User = $user;
                    break;
                case self::MARKET_AREA_2:
                    $area2User = $user;
                    break;
                case self::MARKET_AREA_3:
                    $area3Users[] = $user;
                    break;
            }
        }

        // 没有可用的市场编号为 3 的用户，直接返回
        if (empty($area3Users)) {
            return ['success' => 0, 'fail' => 0];
        }

        // 对市场编号为 3 的用户排序：业绩大 > 更换次数少 > 更新时间早
        usort($area3Users, function($a, $b) {
            // 比较业绩（降序）
            if ($a['re_team_total'] != $b['re_team_total']) {
                return $b['re_team_total'] - $a['re_team_total'];
            }
            // 比较更换次数（升序）
            if ($a['mark_change'] != $b['mark_change']) {
                return $a['mark_change'] - $b['mark_change'];
            }
            // 比较更新时间（升序）
            return strtotime($a['total_time']) <=> strtotime($b['total_time']);
        });

        // 获取排序后的前两个用户
        $replaceCandidates = array_slice($area3Users, 0, 2);
        $replaceCount = count($replaceCandidates);

        // 情况 1：有两个候选用户 → 替换两个市场
            if ($replaceCount >= 2) {
                // 仅当对应目标市场用户存在时才替换，避免对 null 进行数组偏移量访问
                if ($area1User !== null) {
                    $stats = $this->mergeReplaceStats($stats, $this->replaceUser($users, $area1User['uid'], self::MARKET_AREA_1, $replaceCandidates[0]['uid'], $referralId));
                }
                if ($area2User !== null) {
                    $stats = $this->mergeReplaceStats($stats, $this->replaceUser($users, $area2User['uid'], self::MARKET_AREA_2, $replaceCandidates[1]['uid'], $referralId));
                }
            }
        // 情况 2：只有一个候选用户 → 替换一个市场
        else {
            // 选择被替换目标市场时，两个市场用户都须存在，否则无法执行替换
            if ($area1User !== null && $area2User !== null) {
                $targetUser = self::selectTargetUser($area1User, $area2User);
                $stats = $this->mergeReplaceStats($stats, $this->replaceUser($users, $targetUser['uid'], $targetUser['mark_area'], $replaceCandidates[0]['uid'], $referralId));
            }
        }

        return $stats;
    }

    private function mergeReplaceStats(array $acc, array $item): array
    {
        $acc['success'] += $item['success'];
        $acc['fail'] += $item['fail'];
        return $acc;
    }

    // 辅助函数：执行用户替换操作，并记录市场轮换日志用于佣金溯源
    private function replaceUser(array $users, int $oldUid, int $oldArea, int $newUid, int $referralId): array
    {
        $now = msectime();
        // 采集替换前的 mark_change，便于日志核对更换次数
        $oldMarkChange = (int)$this->urModel->where('uid', $oldUid)->value('mark_change');
        $newMarkChangeBefore = (int)$this->urModel->where('uid', $newUid)->value('mark_change');

        Db::startTrans();
        try {
            // 准备更新数据
            $updateData = [
                'mark_change' => Db::raw('`mark_change`+1'),
                'mark_change_time' => $now
            ];
            
            // 被替换用户：市场编号改为3
            $oldUserData = $updateData;
            $oldUserData['mark_area'] = self::MARKET_AREA_3;
            $re1 = $this->urModel->where('uid', $oldUid)->save($oldUserData);
            
            if (!$re1) {
                throw new AppException('更新被替换用户市场位置失败');
            }
            
            // 新用户：继承原市场编号
            $newUserData = $updateData;
            $newUserData['mark_area'] = $oldArea;
            $re2 = $this->urModel->where('uid', $newUid)->save($newUserData);
            
            if (!$re2) {
                throw new AppException('更新新用户市场位置失败');
            }
            
            // 更新内存中的数据，保持一致性
            foreach ($users as &$user) {
                if ($user['uid'] === $oldUid) {
                    $user['mark_area'] = self::MARKET_AREA_3;
                    $user['mark_change']++;
                    $user['mark_change_time'] = $now;
                } elseif ($user['uid'] === $newUid) {
                    $user['mark_area'] = $oldArea;
                    $user['mark_change']++;
                    $user['mark_change_time'] = $now;
                }
            }
            
            Db::commit();
            // 事务提交后再写日志，避免主事务回滚把日志一起冲掉
            $this->recordMarketChangeLog([
                'referral_id'      => $referralId,
                'old_uid'          => $oldUid,
                'old_area'         => $oldArea,
                'new_uid'          => $newUid,
                'new_area'         => $oldArea,
                'old_mark_change'  => $oldMarkChange,
                'new_mark_change'  => $newMarkChangeBefore + 1,
                'result'           => 1,
                'err_msg'          => '',
                'change_time'      => $now,
            ]);
            return ['success' => 1, 'fail' => 0];
        } catch (\Exception $exception) {
            Db::rollback();
            setErrLog('替换用户市场位置失败', $exception);
            // 失败也记录日志，便于排查佣金缺失原因
            $this->recordMarketChangeLog([
                'referral_id'      => $referralId,
                'old_uid'          => $oldUid,
                'old_area'         => $oldArea,
                'new_uid'          => $newUid,
                'new_area'         => $oldArea,
                'old_mark_change'  => $oldMarkChange,
                'new_mark_change'  => $newMarkChangeBefore,
                'result'           => 0,
                'err_msg'          => $exception->getMessage(),
                'change_time'      => $now,
            ]);
            return ['success' => 0, 'fail' => 1];
        }
    }

    // 写入市场轮换日志（独立 try-catch，主业务失败也要留痕）
    private function recordMarketChangeLog(array $data): void
    {
        try {
            $data['create_time'] = msectime();
            $data['update_time'] = msectime();
            (new UserMarketChangeLog())->insert($data);
        } catch (\Exception $e) {
            setErrLog('写入市场轮换日志失败', $e);
        }
    }

    // 辅助函数：选择一个被替换的目标用户（1 或 2）
    private function selectTargetUser(array $user1, array $user2): array
    {
        // 比较更换次数（升序）
        if ($user1['mark_change'] != $user2['mark_change']) {
            return $user1['mark_change'] < $user2['mark_change']
                ? ['uid' => $user1['uid'], 'mark_area' => self::MARKET_AREA_1]
                : ['uid' => $user2['uid'], 'mark_area' => self::MARKET_AREA_2];
        }

        // 比较业绩（升序）
        if ($user1['re_team_total'] != $user2['re_team_total']) {
            return $user1['re_team_total'] < $user2['re_team_total']
                ? ['uid' => $user1['uid'], 'mark_area' => self::MARKET_AREA_1]
                : ['uid' => $user2['uid'], 'mark_area' => self::MARKET_AREA_2];
        }

        // 比较更新时间（升序）
        return strtotime($user1['total_time']) < strtotime($user2['total_time'])
            ? ['uid' => $user1['uid'], 'mark_area' => self::MARKET_AREA_1]
                : ['uid' => $user2['uid'], 'mark_area' => self::MARKET_AREA_2];
    }

    //获取指定推荐人市场列表（排除市场 4：0 元分销员不参与轮换候选/被替换，方案 §3.10）
    private function getMarkUserList(int $uid): array
    {
        $where = [
            ['ur.referral_id', '=', $uid],
            ['ur.mark_area', '>', 0],
            ['ur.mark_area', '<>', self::MARKET_AREA_ZERO],
        ];
        return $this->urModel->alias('ur')
            ->join(['user_total' => 'ut'], 'ur.uid = ut.uid')
            ->where($where)
            ->field('ur.uid,ur.mark_area,ur.mark_change,ur.mark_change_time,ut.re_team_total,ut.total_time')
            ->order(['ut.uid' => 'asc'])
            ->select()
            ->toArray();
    }
}