<?php


namespace app\admin\service\system;

use app\admin\model\system\SystemAdmin;
use app\admin\model\system\SystemRole;
use app\admin\service\AdminAuthService;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;
use app\common\exceptions\AppException;
use app\common\service\CHttpResponse;
use support\Redis;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\facade\Db;

class RoleService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new SystemRole();
        $this->isPage = false;
    }

    /**
     * 定制列表
     * @param $data
     * @param $roles
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getList($data, $roles)
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        $where[] = ['path', 'like', '%,'.$roles.',%'];
        $listModel = $this->model->order($this->model->sort)->where($where);
        if ($this->isPage === true) {
            $result = $listModel->paginate($limit);
        } else {
            $result = $listModel->select();
        }
        return res()->success($result);
    }

    /**
     * 角色层级映射：获取指定角色及其全部下级角色 id 集合
     *
     * 角色层级由 system_role.path 字段描述，形如 ",0,父级,子级,"。
     * 使用 '%,$roleId,%' 可同时命中“自身”与“所有子孙角色”，
     * 这是数据级权限（操作日志隔离）判断角色上下级关系的唯一可靠来源。
     *
     * @param int $roleId 当前角色 id
     * @return array 角色 id 列表（含自身，已去重）
     */
    public function getSubordinateRoleIds(int $roleId): array
    {
        if ($roleId <= 0) {
            return [];
        }
        $ids = (new SystemRole())->where('path', 'like', '%,' . $roleId . ',%')->column('id');
        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * 定制Json列表
     * @param $data
     * @param $roles
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getJsonList($data, $roles)
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        $where[] = ['path', 'like', '%,' . $roles . ',%'];
        $listModel = $this->model->withoutField('title,about,rules,create_time,update_time,del_time')->order($this->model->sort)->where($where);

        $result = $listModel->select();
        $role_id = $data['role_id'] ?? 0;
        $result = !empty($result) ? $result->toArray() : [];
        $newList = [];
        foreach ($result as $key => $item) {
            $path = $item['path'];
            unset($item['path']);
            if (($role_id && stristr($path, ',' . $role_id . ',') !== false) || $role_id == $item['id']) {
                continue;
            } else {
                $newList[] = $item;
            }
        }
        if(isset($data['type']) && $data['type'] == 1) {
            //写入当前登录级别为顶级
            $role_name = $this->model->where('id', $roles)->value('name');
            $data = ["id" => $roles, "pid" => 0, "name" => $role_name, 'status' => 1];
            $newList[] = $data;
        }
        return res()->success($newList);
    }

    /**
     * 定制添加
     * @param $data
     * @return CHttpResponse
     */
    public function add($data)
    {
        $this->guardRoleMutation($data);
        if($data['pid'] == 0){
            $data['path'] = ',0,';
        }else{
            $path = $this->model->where('id', $data['pid'])->value('path');
            $data['path'] = $path .$data['pid']. ',';
        }
        $res = $this->model->insertAuto($data);
        if (!$res) {
            return res()->fail('添加失败');
        }
        return res()->success(null, '添加成功');
    }

    /**
     * 定制保存
     * @param $data
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function save($data)
    {
        $id = $data['id'];
        $info = $this->model->find($id);
        if (empty($info)) {
            return res()->fail('数据不存在');
        }
        $this->guardRoleMutation($data, $id);
        $oldRules = $info['rules'];
        if($data['pid'] == 0){
            $data['path'] = ',0,';
        }else{
            $path = $this->model->where('id', $data['pid'])->value('path');
            $data['path'] = $path .$data['pid']. ',';
        }
        Db::startTrans();
        try {
            $res = $info->save($data);
            if (!$res) {
                throw new AppException('保存修改角色失败');
            }
            if($oldRules != $data['rules']) {
                $hasRules = $data['rules'];
                //同步修改对应下级
                $nList = $this->model->whereLike('path', '%,' . $id . ',%')->select();
                foreach ($nList as $item) {
                    $nRules = $item['rules'];
                    $nRuleArr = explode(',', $nRules);
                    foreach ($nRuleArr as $n){
                        $nStr = ','.$n.',';
                        if(stristr($hasRules, $nStr) !== false){
                            continue;
                        }else{
                            //移除
                            $nRules = str_replace($nStr, ',', $nRules);
                        }
                    }
                    if($nRules != $item['rules']){
                        $nData['rules'] = $nRules;
                        $res = $this->model->where('id', $item['id'])->save($nData);
                        if (!$res) {
                            throw new AppException('保存修改下线角色'.$item['id'].'失败');
                        }
                    }
                }
            }
            Db::commit();
        } catch (\Exception $exception) {
            Db::rollback();
            setErrLog($exception);
            return res()->fail('保存失败');
        }
        //查询角色对应管理员
        $adminIds = (new SystemAdmin())->where('roles', $id)->column('id');
        foreach ($adminIds as $adminId) {
            //清角色缓存
            $cacheAdminRuleKey = config('admin.redis.system_admin_rule_relation', 'system_admin_rule_relation');
            Redis::hDel($cacheAdminRuleKey, $adminId);
        }
        return res()->success(null,'保存成功');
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
        $this->guardRoleDelete($id);
        $row = $this->model->whereIn('id', $id)->select();
        if ($row->isEmpty()) {
            return res()->fail('数据不存在');
        }
        foreach ($row as $item) {
            if (isset($item['status']) && $item['status'] == 1) {
                return res()->fail('当前记录为启用状态不允许删除');
            }
            //判断是否有下级
            $has = $this->model->where('path', 'like', '%,' . $item['id'] . ',%')->count();
            if($has){
                return res()->fail('请先删除下级角色');
            }
        }
        Db::startTrans();
        try {
            $save = $row->delete();
            if (!$save) {
                throw new DbException('删除失败');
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
            //退出当前角色的登录管理员
            (new \app\admin\service\AdminService())->logoutAdmin($post['id']);
        }
        return res()->success('保存成功');
    }

    /**
     * 角色写接口越权防护（风险 R2/R7）
     * 非超管禁止操作超级角色、禁止创建顶级角色、pid 与 rules 必须落在自身管辖子树内。
     * @param array $data
     * @param int|null $id
     * @throws AppException
     */
    protected function guardRoleMutation(array $data, ?int $id = null): void
    {
        $operator = request()->admin ?? [];
        $isSuper  = AdminAuthService::isSuperAdmin(
            (int)($operator['roles'] ?? 0), (int)($operator['level'] ?? 1)
        );
        if ($isSuper) {
            return;
        }
        $opRoles = (int)($operator['roles'] ?? 0);

        // 禁止操作超级角色（id=1）
        if (($id && $id == 1) || (isset($data['id']) && $data['id'] == 1)) {
            throw new AppException('无权操作超级角色');
        }
        // 禁止创建/置为顶级角色
        if (isset($data['pid']) && ($data['pid'] === 0 || $data['pid'] === '0')) {
            throw new AppException('无权创建顶级角色');
        }
        // pid 必须在自身管辖子树内
        if (isset($data['pid']) && $data['pid'] && $data['pid'] != $opRoles) {
            $pidPath = (new SystemRole())->where('id', $data['pid'])->value('path');
            if (empty($pidPath) || stristr($pidPath, ',' . $opRoles . ',') === false) {
                throw new AppException('无权在指定角色下创建/挂载角色');
            }
        }
        // 规则必须是自身权限子集（且不含系统配置菜单 1）
        if (isset($data['rules'])) {
            $this->assertRulesSubset($data['rules'], $opRoles);
        }
    }

    /**
     * 删除角色越权防护（风险 R7）
     * @param array|string $ids
     * @throws AppException
     */
    protected function guardRoleDelete($ids): void
    {
        $operator = request()->admin ?? [];
        $isSuper  = AdminAuthService::isSuperAdmin(
            (int)($operator['roles'] ?? 0), (int)($operator['level'] ?? 1)
        );
        if ($isSuper) {
            return;
        }
        $opRoles = (int)($operator['roles'] ?? 0);
        $idArr   = is_array($ids) ? $ids : array_filter(explode(',', $ids));
        foreach ($idArr as $rid) {
            $rid = (int)$rid;
            if ($rid === 1) {
                throw new AppException('无权删除超级角色');
            }
            $rPath = (new SystemRole())->where('id', $rid)->value('path');
            if (empty($rPath) || stristr($rPath, ',' . $opRoles . ',') === false) {
                throw new AppException('无权删除超出自身管辖范围的角色');
            }
        }
    }

    /**
     * 校验 rules 是否为操作者权限子集
     * @param string $rules
     * @param int $opRoles
     * @throws AppException
     */
    protected function assertRulesSubset(string $rules, int $opRoles): void
    {
        $want = array_filter(array_map('intval', explode(',', $rules)));
        if (empty($want)) {
            return;
        }
        $opRole = (new SystemRole())->where('id', $opRoles)->find();
        if (empty($opRole)) {
            throw new AppException('当前操作员角色异常');
        }
        $allowed = array_filter(array_map('intval', explode(',', $opRole['rules'] ?? '')));
        $allowed = array_diff($allowed, [1]); // 系统配置菜单非超管不可授权
        $forbidden = array_diff($want, $allowed);
        if (!empty($forbidden)) {
            throw new AppException('无权分配超出自身权限的菜单规则: ' . implode(',', $forbidden));
        }
    }
}