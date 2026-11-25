<?php


namespace app\admin\service\system;

use app\admin\model\system\SystemAdmin;
use app\admin\model\system\SystemRole;
use app\admin\service\AdminAuthService;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;
use app\common\exceptions\AppException;
use app\common\service\CHttpResponse;
use think\facade\Db;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;

class AdminService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new SystemAdmin();
        $this->isPage = true;
    }

    /**
     * 重写获取列表
     * @param $data
     * @return \app\common\service\CHttpResponse
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function getList($data)
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        $role_id = $data['roles'];
        $roleList = (new SystemRole())->where('path', 'like', '%,'.$role_id.',%')->select()->toArray();
        $roleIds = array_column($roleList, 'id');
        $roles = array_column($roleList, 'name', 'id');
        $where[] = ['roles', 'in', $roleIds];
        $listModel = $this->model->order($this->model->sort)->where($where);
        if ($this->isPage === true) {
            $result = $listModel->paginate($limit);
        } else {
            $result = $listModel->select();
        }
        $result = $result->toArray();
        foreach ($result['data'] as &$item){
            $item['role_name'] = '---';
            if ($item['roles'] > 0){
                $item['role_name'] = $roles[$item['roles']];
            }
            $item['login_time'] = formatTime($item['login_time']);
        }
        return res()->success($result);
    }

    public function add($data)
    {
        $this->guardAdminPrivilege($data);
        if(in_array($data['username'], ['admin', 'supadmin'])){
            return res()->fail('禁用用户名');
        }
        if ($this->model->where('username', $data['username'])->count()) {
            return res()->fail('用户名已存在');
        }
        $data['password'] = passwordHash($data['password']);
        $res = $this->model->insertAuto($data);
        if (!$res) {
            return res()->fail('添加失败');
        }
        return res()->success(null, '添加成功');
    }

    public function save($data)
    {
        $id = $data['id'];
        $info = $this->model->find($id);
        if (empty($info)) {
            return res()->fail('数据不存在');
        }
        $this->guardAdminPrivilege($data, $id);
        if(!empty($data['username'])) {
            $exist = $this->model->where('username', $data['username'])->where('id', '<>', $info['id'])->count();
            if ($exist) {
                return res()->fail('用户名禁用或已存在，请重新输入');
            }
        }
        if(!empty($data['password'])){
            $data['password'] = passwordHash($data['password']);
        }else{
            unset($data['password']);
        }
        $res = $info->save($data);
        if (!$res) {
            return res()->fail('保存失败');
        }
        return res()->success(null, '保存成功');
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
        } catch (\Exception $e) {
            return res()->fail($e->getMessage());
        }
        //执行清登录状态
        if ($post['field'] == 'status' && !$post['value']) {
            //退出当前管理员
            (new \app\admin\service\AdminService())->logoutAdmin(null, $post['id']);
        }
        return res()->success('保存成功');
    }

    /**
     * 删除管理员（含越权防护，风险 R7）
     * @param array|string $ids
     * @return CHttpResponse
     */
    public function delete($ids)
    {
        $this->guardAdminDelete($ids);
        $idArr = is_array($ids) ? $ids : explode(',', $ids);
        $row = $this->model->whereIn('id', $idArr)->select();
        if ($row->isEmpty()) {
            return res()->fail('数据不存在');
        }
        foreach ($row as $item) {
            if (isset($item['status']) && $item['status'] == 1) {
                return res()->fail('当前记录为启用状态不允许删除');
            }
        }
        Db::startTrans();
        try {
            $save = $row->delete();
            if (!$save) {
                throw new \think\db\exception\DbException('删除失败');
            }
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            setErrLog($e);
            return res()->fail('删除失败');
        }
        return res()->success(null, '删除成功');
    }

    /**
     * 防提权与越权（风险 R1）
     * 禁止自我提权、禁止非超管分配超管、非超管只能在自身下属角色树内操作。
     * @param array $data
     * @param int|null $targetId
     * @throws AppException
     */
    protected function guardAdminPrivilege(array $data, ?int $targetId = null): void
    {
        $operator = request()->admin ?? [];
        $opRoles  = (int)($operator['roles'] ?? 0);
        $opLevel  = (int)($operator['level'] ?? 1);
        $opId     = (int)($operator['id'] ?? 0);
        $isSuper  = AdminAuthService::isSuperAdmin($opRoles, $opLevel);

        $targetRole  = (int)($data['roles'] ?? 0);
        $targetLevel = (int)($data['level'] ?? 0);

        // 禁止自我提权：自身账号不允许变更 roles/level
        if ($targetId && $targetId === $opId) {
            $curRole  = (int)($operator['roles'] ?? 0);
            $curLevel = (int)($operator['level'] ?? 1);
            $newRole  = isset($data['roles']) ? (int)$data['roles'] : $curRole;
            $newLevel = isset($data['level']) ? (int)$data['level'] : $curLevel;
            if ($newRole !== $curRole || $newLevel !== $curLevel) {
                throw new AppException('禁止修改自身的角色或权限');
            }
            return;
        }

        // 目标为超级管理员：仅超级管理员可操作
        if (AdminAuthService::isSuperAdmin($targetRole, $targetLevel) && !$isSuper) {
            throw new AppException('无权分配超级管理员角色');
        }

        // 非超级管理员：目标角色必须在其下属角色树内
        if (!$isSuper) {
            if ($targetRole <= 0) {
                throw new AppException('必须分配有效角色');
            }
            $opRole = (new SystemRole())->where('id', $opRoles)->find();
            if (empty($opRole) || empty($opRole['path'])) {
                throw new AppException('当前操作员角色异常');
            }
            $targetRoleModel = (new SystemRole())->where('id', $targetRole)->find();
            if (empty($targetRoleModel) || empty($targetRoleModel['path'])) {
                throw new AppException('目标角色不存在');
            }
            if (stristr($targetRoleModel['path'], ',' . $opRoles . ',') === false) {
                throw new AppException('无权分配超出自身管辖范围的角色');
            }
        }
    }

    /**
     * 删除管理员越权防护（风险 R7）
     * @param array|string $ids
     * @throws AppException
     */
    protected function guardAdminDelete($ids): void
    {
        $operator = request()->admin ?? [];
        $isSuper  = AdminAuthService::isSuperAdmin((int)($operator['roles'] ?? 0), (int)($operator['level'] ?? 1));
        if ($isSuper) {
            return;
        }
        $opRoles = (int)($operator['roles'] ?? 0);
        $opId    = (int)($operator['id'] ?? 0);
        $idArr   = is_array($ids) ? $ids : array_filter(explode(',', $ids));
        foreach ($idArr as $tid) {
            $tid = (int)$tid;
            if ($tid === $opId) {
                throw new AppException('禁止删除自身账号');
            }
            $target = (new SystemAdmin())->where('id', $tid)->find();
            if (empty($target)) {
                continue;
            }
            if (AdminAuthService::isSuperAdmin((int)$target['roles'], (int)$target['level'])) {
                throw new AppException('无权删除超级管理员');
            }
            $tPath = (new SystemRole())->where('id', $target['roles'])->value('path');
            if (empty($tPath) || stristr($tPath, ',' . $opRoles . ',') === false) {
                throw new AppException('无权删除超出自身管辖范围的管理员');
            }
        }
    }
}