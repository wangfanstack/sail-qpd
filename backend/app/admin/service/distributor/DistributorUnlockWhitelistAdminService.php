<?php

namespace app\admin\service\distributor;

use app\common\model\distributor\DistributorUnlockWhitelist;
use app\common\model\Users;
use app\common\service\CHttpResponse;
use support\Log;

/**
 * 解锁分销员白名单后台服务
 */
class DistributorUnlockWhitelistAdminService
{
    /**
     * 白名单列表
     */
    public function getList(array $params): CHttpResponse
    {
        try {
            $page = max(1, (int)($params['page'] ?? 1));
            $limit = min(100, max(1, (int)($params['limit'] ?? 10)));
            $keyword = trim($params['keyword'] ?? '');

            $query = (new DistributorUnlockWhitelist())->alias('uw')
                ->join('users u', 'u.id = uw.uid', 'left')
                ->field('uw.*, u.username, u.nick_name, u.mobile');

            if ($keyword !== '') {
                $query->where(function ($q) use ($keyword) {
                    $q->whereLike('u.username', "%{$keyword}%")
                        ->whereOrLike('u.nick_name', "%{$keyword}%")
                        ->whereOrLike('u.mobile', "%{$keyword}%");
                });
            }

            $total = $query->count();
            $list = $query->order('uw.create_time', 'desc')
                ->page($page, $limit)
                ->select()
                ->toArray();

            foreach ($list as &$item) {
                $item['skip_steps_text'] = DistributorUnlockWhitelist::decodeSteps((int)$item['skip_steps']);
                $item['mobile'] = hideStr($item['mobile'] ?? '');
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
                    ->whereOrLike('username', "%{$keyword}%")
                    ->whereOrLike('nick_name', "%{$keyword}%")
                    ->whereOrLike('mobile', "%{$keyword}%");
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
