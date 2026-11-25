<?php

namespace app\admin\service\distributor;

use app\common\model\distributor\DistributorUnlockWhitelist;
use app\common\model\Users;
use app\common\service\CHttpResponse;
use support\Log;

/**
 * 解锁分销员白名单后台服务
 */
class DistributorUnlockWhitelistService
{
    /**
     * 白名单列表
     */
    public function getList(array $params): CHttpResponse
    {
        try {
            $page = max(1, (int)($params['page'] ?? 1));
            $limit = min(100, max(1, (int)($params['limit'] ?? 10)));
            // 前端 common.table.render 搜索提交的 filter/op（JSON 字符串）
            $filters = json_decode($params['filter'] ?? '{}', true) ?: [];
            $ops = json_decode($params['op'] ?? '{}', true) ?: [];

            $query = (new DistributorUnlockWhitelist())->alias('uw')
                ->join('users u', 'u.id = uw.uid', 'left')
                ->field('uw.*, u.username, u.nick_name, u.mobile, u.email');

            // 兼容旧参数 keyword（用户名/昵称/手机号/邮箱模糊搜索）
            $keyword = trim($params['keyword'] ?? '');
            if ($keyword !== '') {
                $query->where(function ($q) use ($keyword) {
                    $q->whereLike('u.username', "%{$keyword}%")
                        ->whereLike('u.nick_name', "%{$keyword}%", 'OR')
                        ->whereLike('u.mobile', "%{$keyword}%", 'OR')
                        ->whereLike('u.email', "%{$keyword}%", 'OR');
                });
            }

            $this->buildSearchCondition($query, $filters, $ops);

            $total = $query->count();
            $list = $query->order('uw.create_time', 'desc')
                ->page($page, $limit)
                ->select()
                ->toArray();

            foreach ($list as &$item) {
                $item['skip_steps_text'] = DistributorUnlockWhitelist::decodeSteps((int)$item['skip_steps']);
                // 手机号正常显示出来
                //$item['mobile'] = hideStr($item['mobile'] ?? '');
            }

            return res()->success([
                'current_page' => $page,
                'last_page' => (int)ceil($total / $limit),
                'per_page' => $limit,
                'total' => $total,
                'data' => $list,
            ], '查询成功');
        } catch (\Exception $e) {
            Log::error('获取解锁分销员白名单列表失败: ' . $e->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 按 common.table.render 提交的 filter/op 构建查询条件
     * 支持：
     *  - username/nick_name/mobile：LIKE 模糊（默认 %*%）或等值（op 为 =）
     *  - uid/id：等值
     *  - create_time/update_time：时间范围（op 为 range，值格式 "开始 - 结束"）
     * @param $query
     * @param array $filters
     * @param array $ops
     */
    protected function buildSearchCondition($query, array $filters, array $ops): void
    {
        foreach ($filters as $key => $val) {
            if ($val === '' || $val === null) {
                continue;
            }
            $op = strtolower(trim($ops[$key] ?? '%*%'));
            switch ($key) {
                case 'username':
                case 'nick_name':
                    if ($op === '=') {
                        $query->where("u.{$key}", $val);
                    } else {
                        $query->whereLike("u.{$key}", "%{$val}%");
                    }
                    break;
                case 'mobile':
                case 'email':
                    // 手机号/邮箱统一按手机号或邮箱匹配，满足单框同时搜索
                    if ($op === '=') {
                        $query->where(function ($q) use ($val) {
                            $q->where('u.mobile', $val)
                                ->whereOr('u.email', $val);
                        });
                    } else {
                        $query->where(function ($q) use ($val) {
                            $q->whereLike('u.mobile', "%{$val}%")
                                ->whereOr('u.email', "%{$val}%");
                        });
                    }
                    break;
                case 'uid':
                case 'id':
                    $query->where("uw.{$key}", (int)$val);
                    break;
                case 'create_time':
                case 'update_time':
                    $parts = explode(' - ', $val);
                    if (count($parts) === 2 && trim($parts[0]) !== '' && trim($parts[1]) !== '') {
                        $begin = strtotime(trim($parts[0]));
                        $end = strtotime(trim($parts[1]));
                        if ($begin !== false && $end !== false) {
                            // 结束时间仅传日期时，补足当天 23:59:59
                            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($parts[1]))) {
                                $end += 86399;
                            }
                            $query->whereBetween("uw.{$key}", [$begin, $end]);
                        }
                    }
                    break;
            }
        }
    }

    /**
     * 按 用户ID/用户名/昵称/手机号 搜索用户，用于白名单添加时校验
     */
    public function searchUser(string $keyword): CHttpResponse
    {
        try {
            $keyword = trim($keyword);
            if ($keyword === '') {
                return res()->fail('请输入用户ID、用户名或手机号');
            }

            $query = (new Users())->field('id, username, nick_name, mobile');
            $query->where(function ($q) use ($keyword) {
                $q->where('id', $keyword)
                    ->whereLike('username', "%{$keyword}%", 'OR')
                    ->whereLike('nick_name', "%{$keyword}%", 'OR')
                    ->whereLike('mobile', "%{$keyword}%", 'OR');
            });

            $user = $query->find();
            if (empty($user)) {
                return res()->fail('未找到匹配的用户');
            }

            $user = $user->toArray();
            $user['mobile'] = hideStr($user['mobile'] ?? '');
            return res()->success($user, '查询成功');
        } catch (\Exception $e) {
            Log::error('搜索白名单用户失败: ' . $e->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 保存白名单（新增或更新）
     * @param int    $uid        用户ID
     * @param int    $skipSteps  跳过步骤位掩码（1/2/4 的任意组合，至少跳过一步）
     * @param string $remark     备注
     * @param int    $adminId    操作管理员ID
     */
    public function save(int $uid, int $skipSteps, string $remark, int $adminId): CHttpResponse
    {
        try {
            if ($uid <= 0) {
                return res()->fail('请先选择用户');
            }
            $user = (new Users())->where('id', $uid)->find();
            if (empty($user)) {
                return res()->fail('用户不存在');
            }
            if (!DistributorUnlockWhitelist::isValidSkipSteps($skipSteps)) {
                return res()->fail('请至少选择一项需要跳过的入驻步骤');
            }

            $now = time();
            $model = new DistributorUnlockWhitelist();
            $exists = $model->where('uid', $uid)->find();
            if (empty($exists)) {
                $model->insert([
                    'uid' => $uid,
                    'skip_steps' => $skipSteps,
                    'remark' => $remark,
                    'admin_id' => $adminId,
                    'create_time' => $now,
                    'update_time' => $now,
                ]);
            } else {
                $exists->save([
                    'skip_steps' => $skipSteps,
                    'remark' => $remark,
                    'admin_id' => $adminId,
                    'update_time' => $now,
                ]);
            }

            // 保存后即时生效兜底：若用户已购买礼包且满足开通条件，自动完成注册（无需用户再操作）
            // 异常仅记录日志，不影响白名单保存主流程
            try {
                (new \app\api\service\distributor\DistributorService())->tryAutoRegister($uid);
            } catch (\Exception $e) {
                Log::error('白名单保存后自动开通失败 uid=' . $uid . ': ' . $e->getMessage());
            }

            return res()->success('保存成功');
        } catch (\Exception $e) {
            Log::error('保存解锁分销员白名单失败: ' . $e->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 移除白名单
     */
    public function remove(int $uid): CHttpResponse
    {
        try {
            if ($uid <= 0) {
                return res()->fail('参数错误');
            }
            (new DistributorUnlockWhitelist())->where('uid', $uid)->delete();
            return res()->success('移除成功');
        } catch (\Exception $e) {
            Log::error('移除解锁分销员白名单失败: ' . $e->getMessage());
            return res()->fail('操作异常');
        }
    }
}
