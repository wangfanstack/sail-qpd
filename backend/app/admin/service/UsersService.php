<?php

namespace app\admin\service;

use app\admin\model\user\UserAccount;
use app\admin\model\user\UserRelation;
use app\admin\model\user\UserTotal;
use app\admin\model\user\UserUpgrade;
use app\admin\model\Users;
use app\admin\traits\CurdService;
use app\common\model\user\UserDistributor;
use app\common\service\ApiTokenService;
use app\common\service\distributor\DistributorOnboardingService;
use app\common\service\CHttpResponse;
use app\common\service\UserCacheService;
use support\Log;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\facade\Db;


class UsersService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new Users();
        // 开放后台对用户 IM 启用状态(im_status)的手动开关配置
        $this->allowModifyFields = array_merge($this->allowModifyFields ?? [], ['im_status']);
    }

    public function getInfo($id)
    {
        $info = $this->model->alias('u')->withJoin(['relation'])->find($id);
        if (empty($info)) {
            return res()->fail('数据不存在');
        }
        $info['level'] = max($info['level'], $info['level_v']);
        return res()->success(compact('info'));
    }

    /**
     * 定制列表
     * @param $data
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getList($data)
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        // 「0元分销员」并入会员级别筛选（独立标识 level_v=-101，方案 §3.15）：
        // buildTableParames 会生成 ['level_v','=','-101']，此处转译为 users 表实际条件，
        // 避免对不存在的 level_v=-101 做等值查询（直接查将返回空集）。
        foreach ($where as $k => $cond) {
            if (is_array($cond) && count($cond) === 3
                && $cond[0] === 'level_v'
                && !is_array($cond[1]) && (string)$cond[1] === '='
                && !is_array($cond[2]) && (string)$cond[2] === '-101') {
                unset($where[$k]);
                // 主口径：全部 0 元身份（未购礼包 + 升级中）
                $where[] = ['is_zero_distributor', '=', 1];
                break;
            }
        }
        // 手机/邮箱合并搜索：单个搜索框同时模糊匹配 mobile 与 email
        $mobileKw = null;
        foreach ($where as $k => $cond) {
            if (is_array($cond) && count($cond) === 3 && $cond[0] === 'mobile' && strtoupper((string)($cond[1] ?? '')) === 'LIKE') {
                $mobileKw = trim((string)($cond[2] ?? ''), '%');
                unset($where[$k]);
            }
        }
        // 推荐人用户名(referral_name) 位于 user_relation 关联表，需通过 JOIN 查询，不能直接作用于 users 主表
        $referralNameCond = null;
        foreach ($where as $k => $cond) {
            if (is_array($cond) && count($cond) === 3 && $cond[0] === 'referral_name') {
                $referralNameCond = $cond;
                unset($where[$k]);
                break;
            }
        }
        if ($referralNameCond !== null) {
            // 使用 JOIN 关联 user_relation（表别名 ur），并在关联表上应用推荐人模糊匹配
            $op = strtoupper($referralNameCond[1] ?? 'LIKE');
            $listModel = $this->model->alias('u')
                ->join('user_relation ur', 'ur.uid = u.id', 'left')
                ->with(['relation', 'total'])
                ->order($this->model->sort)
                ->where('ur.referral_name', $op, $referralNameCond[2]);
        } else {
            $listModel = $this->model->with(['relation', 'total'])->order($this->model->sort);
        }
        if ($mobileKw !== null) {
            $kw = $mobileKw;
            $listModel = $listModel->where(function ($q) use ($kw) {
                $q->where('mobile', 'LIKE', "%{$kw}%")->whereOr('email', 'LIKE', "%{$kw}%");
            });
        }
        $listModel = $listModel->where($where);
        $arrConfig = arrConfig()->getParams(['user_level', 'agent_level', 'user_active']);
        $userLevel = $arrConfig['user_level'];
        $agentLevel = $arrConfig['agent_level'];
        $userActive = $arrConfig['user_active'];
        $storeArr = (new StoresService())->getStoreArr();
        if ($this->isPage === true) {
            $result = $listModel->paginate($limit)->each(function ($item) use ($userLevel, $agentLevel, $userActive, $storeArr) {
                if (isset($userLevel[$item['level_v']])) {
                    $item['level'] = max($item['level'], $item['level_v']);
                }
                if (isset($userLevel[$item['level']])) {
                    $item['level_name'] = $userLevel[$item['level']];
                }
                
                if (isset($agentLevel[$item['agent_level']])) {
                    $item['agent_level'] = $agentLevel[$item['agent_level']];
                }
                if (isset($userActive[$item['active']])) {
                    $item['active_name'] = $userActive[$item['active']];
                }
                if (isset($storeArr[$item['store_id']])) {
                    $item['store_id'] = $storeArr[$item['store_id']];
                }
                // 已在 total 关联中绑定 gift_amount；统一为字符串便于前端展示
                if (isset($item['gift_amount'])) {
                    $item['gift_amount'] = (string)floatval($item['gift_amount']);
                }
                $item['active_time'] = formatTime($item['active_time']);
                $item['login_time'] = formatTime($item['login_time']);
            });
        } else {
            $result = $listModel->select();
        }
        return res()->success($result);
    }

    /**
     * 后台用户编辑：会员等级设置（注册会员/分销员/老板）
     * - 仅当用户未成为分销员(is_distributor!=1)时，才允许将其等级设为分销员；
     * - 设为分销员/老板时同步置 is_distributor=1、level_v、level（level 与 level_v 保持一致）；
     * - 设为分销员/老板且当前无市场时，按推荐人已有市场数顺序分配 1→2→3；
     * - 为用户分配第2市场后，若推荐人已同时拥有市场1与市场2，则将推荐人升级为老板(level_v=2)并写入 user_upgrade；
     * - 全程不触发任何奖金计算（不调用 BonusService / CheckBonus / 队列）。
     * @param array $data [id, nick_name, user_level(0/1/2), act_uid, mobile, email]
     * @return CHttpResponse
     */
    public function edit($data)
    {
        $id = (int)($data['id'] ?? 0);
        $userLevel = (int)($data['user_level'] ?? 0); // 0 注册会员, 1 分销员, 2 老板
        $actUid = (string)($data['act_uid'] ?? '0');

        $user = $this->model->where(['id' => $id])->find();
        if (empty($user)) {
            return res()->fail('用户不存在');
        }
        $relation = (new UserRelation())->where(['uid' => $id])->find();
        if (empty($relation)) {
            return res()->fail('用户推荐关系不存在');
        }

        // 手机号全局唯一性校验（服务端强校验，排除自身；用户主表 users 为唯一真源）
        if (isset($data['mobile']) && $data['mobile'] !== '' && (string)$data['mobile'] !== (string)($user['mobile'] ?? '')) {
            $exist = $this->model->where('mobile', $data['mobile'])->where('id', '<>', $id)->count();
            if ($exist) {
                return res()->fail('该手机号已存在，请更换其他手机号');
            }
        }
        if (isset($data['email']) && $data['email'] !== '' && (string)$data['email'] !== (string)($user['email'] ?? '')) {
            $exist = $this->model->where('email', $data['email'])->where('id', '<>', $id)->count();
            if ($exist) {
                return res()->fail('该邮箱号已存在，请更换其他邮箱号');
            }
        }

        $oldLevelV = (int)$user['level_v'];
        $isDistributor = (int)$user['is_distributor'];

        $newLevel = 0;
        if($isDistributor == 1){
            // 仅当用户未成为分销员时，才允许将其等级设置为分销员
            if ($userLevel !== $oldLevelV) {
                return res()->fail('该用户已是分销员/老板，无法重复设置');
            }
            // 分销员/老板不支持降级为注册会员（保护既有团队结构）
            if ($userLevel == 0) {
                return res()->fail('分销员/老板不支持降级为注册会员');
            }
        }else{
            if($userLevel > $oldLevelV){
                $newLevel = $userLevel;
            }
        }

        $userData = [];
        $userData['nick_name'] = $data['nick_name'] ?? $user['nick_name'];
        // 手机号变更（已通过唯一性校验），更新用户主表
        if (isset($data['mobile']) && $data['mobile'] !== '' && (string)$data['mobile'] !== (string)($user['mobile'] ?? '')) {
            $userData['mobile'] = $data['mobile'];
        }
        // 邮箱号变更（已通过唯一性校验），更新用户主表
        if (isset($data['email']) && $data['email'] !== '' && (string)$data['email'] !== (string)($user['email'] ?? '')) {
            $userData['email'] = $data['email'];
        }

        Db::startTrans();
        try {
            if ($newLevel > 0) {
                // 分销员(1) 或 老板(2)，二者均为分销员
                $userData['is_distributor'] = 1;
                $userData['level_v'] = $newLevel;
                $userData['level'] = $newLevel;

                // 原「同步分配市场（仅当前无市场时）+ 上级升老板校验」已收口至
                // DistributorOnboardingService::completeRegistration()（见下方）。
                // ⚠️ 旧条件为 `mark_area == 0`，对 mark_area=4（0 元市场）会**跳过** →
                //    导致「已是分销员却仍在市场 4」不被纠正，故不能再保留原实现。
            }

            // 保存用户等级信息
            $this->model->where(['id' => $id])->save($userData);

            // 记录自身级别变动（后台更改），便于审计
            if ($newLevel > 0) {
                (new UserUpgrade())->insert([
                    'uid' => $id,
                    'username' => $user['username'] ?? '',
                    'type' => 1,
                    'level' => $oldLevelV,
                    'hlevel' => $userLevel,
                    'act_type' => 1,
                    'act_uid' => $actUid,
                    'about' => '后台调整会员等级',
                    'create_time' => msectime(),
                    'update_time' => msectime(),
                ]);

                // 「成为正式分销员」的全部联动收口到一处（幂等）：
                //   申请记录 + 协议豁免 / 市场落位（0 或 4 → 1/2/3）/ 清零 0 元身份 /
                //   开通开班课权益 / 上级 1&2 市场布局校验（可能升老板）
                // 详见 DistributorOnboardingService::completeRegistration()。
                // 在本事务内执行；内部自捕获异常，不会连带回滚设级主流程。
                (new DistributorOnboardingService())->completeRegistration((int)$id, (int)$actUid);
            }

            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            setErrLog($e);
            return res()->fail('操作失败：' . $e->getMessage());
        }

        // 昵称发生变更时，同步刷新注册缓存中该用户的昵称（真实用户后台编辑无头像变更）
        try {
            if ((string)($userData['nick_name'] ?? '') !== (string)($user['nick_name'] ?? '')) {
                (new UserCacheService())->refreshUserProfile(
                    (string)($user['username'] ?? ''),
                    (string)($userData['nick_name'] ?? '')
                );
            }
        } catch (\Throwable $e) {
            Log::warning('后台编辑用户后同步注册缓存失败', [
                'id'    => $id,
                'error' => $e->getMessage(),
            ]);
        }

        return res()->success([], '编辑成功');
    }

    // assignMarket() / upgradeReferrerToBoss() 已迁至
    // app\common\service\distributor\DistributorOnboardingService（单一实现，供
    // 后台设级入口与正式注册完成路径共用）。原实现只处理 mark_area==0 的落位，
    // 对 mark_area=4（0 元市场）会跳过，是「已是分销员却仍在市场 4」的成因之一。

    public function reset($data)
    {
        $id = $data['id'];
        $type = $data['type'] ?? 'password';
        $info = $this->model->where(['id' => $id])->find();
        if (!$info) {
            return res()->fail('用户不存在');
        }
        // 仅更新用户选择填写的密码类型，未填写的密码保持不变
        $user_data = [];
        $tip = '登录密码';
        if ($type === 'safe_password') {
            $tip = '交易密码';
            $sPwd = $data['safe_password'] ?? '';
            if ($sPwd === '') {
                return res()->fail('请输入新交易密码');
            }
            $user_data['safe_password'] = passwordHash($sPwd);
        } else {
            $pwd = $data['password'] ?? '';
            if ($pwd === '') {
                return res()->fail('请输入新登录密码');
            }
            $user_data['password'] = passwordHash($pwd);
        }
        $re = $this->model->where(['id' => $id])->save($user_data);
        if (!$re) {
            return res()->fail('重置'.$tip.'失败');
        }
        return res()->success([], '重置'.$tip.'成功');
    }

    /**
     * 定制属性修改
     * @param $post
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function modify($post)
    {
        $row = $this->model->find($post['id']);
        if (!$row) {
            return res()->fail('数据不存在');
        }
        if (!in_array($post['field'], $this->allowModifyFields)) {
            return res()->fail('该字段不允许修改：' . $post['field']);
        }
        try {
            $row->save([
                $post['field'] => $post['value'],
            ]);
            if (
                ($post['field'] == 'status' && $post['value'] == 0) ||
                $post['field'] == 'im_status'
            ) {
                //退出用户登录状态（状态变更/IM配置变更时强制下线）
                (new ApiTokenService())->exitByFreezeUid($post['id']);
            }
        } catch (\Exception $e) {
            return res()->fail($e->getMessage());
        }
        return res()->success('保存修改成功');
    }


    /**
     * 定制删除
     * @param $id
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function delete($id)
    {
        $row = $this->model->whereIn('id', $id)->select();
        if ($row->isEmpty()) {
            return res()->fail('数据不存在');
        }
        $row1 = (new UserRelation())->whereIn('uid', $id)->select();
        $row2 = (new UserAccount())->whereIn('uid', $id)->select();
        $row3 = (new UserTotal())->whereIn('uid', $id)->select();
        foreach ($row as $item) {
            if (isset($item['level_v']) && $item['level_v'] >= 1) {
                return res()->fail('当前用户已激活不允许删除');
            }
        }
        Db::startTrans();
        try {
            $save = $row->delete();
            if (!$save) {
                throw new DbException('删除失败');
            }
            $save1 = $row1->delete();
            if (!$save1) {
                throw new DbException('删除推荐关系失败');
            }
            $save2 = $row2->delete();
            if (!$save2) {
                throw new DbException('删除账户失败');
            }
            $save3 = $row3->delete();
            if (!$save3) {
                throw new DbException('删除统计失败');
            }
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            setErrLog($e);
            return res()->fail('删除失败');
        }
        return res()->success(null, '删除成功');
    }
}