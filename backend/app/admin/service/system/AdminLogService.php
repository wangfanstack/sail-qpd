<?php


namespace app\admin\service\system;

use app\admin\model\system\SystemAdmin;
use app\admin\model\system\SystemAdminLog;
use app\admin\service\AdminAuthService;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;
use app\common\service\CHttpResponse;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;

class AdminLogService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new SystemAdminLog();
        $this->isPage = true;
    }

    /**
     * 数据级权限核心：计算当前操作者“可见”的管理员 id 集合。
     *
     * 规则：当前登录用户本人 + 其下属角色所对应的全部管理员。
     * 由于仅包含自身及下级角色，因此【绝对无法】查看到任何上级角色的操作日志，
     * 从数据范围层面实现严格的层级隔离。
     *
     * 超级管理员返回空数组，语义为“无约束（可见全部日志）”。
     *
     * @param array $operator 当前登录管理员信息，需包含 id / roles / level
     * @return array 允许查看的 admin_id 列表；空数组代表“无约束”
     */
    public function getAccessibleAdminIds(array $operator): array
    {
        $opRoles = (int)($operator['roles'] ?? 0);
        $opId    = (int)($operator['id'] ?? 0);
        $opLevel = (int)($operator['level'] ?? 1);

        // 超级管理员：不施加任何数据约束
        if (AdminAuthService::isSuperAdmin($opRoles, $opLevel)) {
            return [];
        }

        // 1) 角色层级映射：自身 + 全部下级角色
        $roleIds = (new RoleService())->getSubordinateRoleIds($opRoles);
        if (empty($roleIds)) {
            // 角色异常（无任何命中）时，仅保留本人，彻底杜绝越权看到上级日志
            return $opId > 0 ? [$opId] : [-1];
        }

        // 2) 归属这些角色的管理员 id
        $adminIds = (new SystemAdmin())->whereIn('roles', $roleIds)->column('id');
        $adminIds = array_map('intval', $adminIds);

        // 3) 始终包含操作者本人（覆盖极端边界情况，保证“当前用户”日志可见）
        if ($opId > 0) {
            $adminIds[] = $opId;
        }

        return array_values(array_unique(array_filter($adminIds, function ($v) {
            return $v > 0;
        })));
    }

    /**
     * 在查询构建器上施加“数据级权限”硬约束（数据库查询层过滤，防止参数越权）。
     *
     * 该约束直接以 SQL whereIn('admin_id', ...) 形式落到查询中，
     * 即便调用方/前端篡改请求参数（如伪造日志 id、篡改角色参数）也无法突破范围，
     * 因为约束发生在数据库查询层面而非内存后过滤。
     *
     * @param \think\db\Query $query
     * @param array $operator
     */
    protected function applyScope($query, array $operator): void
    {
        $adminIds = $this->getAccessibleAdminIds($operator);
        setErrLog('adminIds');
        setErrLog(json_encode($adminIds));
        // 超管返回空数组 -> 不加约束；非超管必须限定 admin_id 范围
        if (!empty($adminIds)) {
            $query->whereIn('admin_id', $adminIds);
        }
    }

    /**
     * 列表查询（注入当前管理员，强制数据级权限约束）
     * @param array $data
     * @param array $operator 当前登录管理员信息
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getList($data, array $operator = [])
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        $listModel = $this->model->order($this->model->sort)->where($where);
        // 数据级权限：仅返回当前用户及其下属角色的操作日志（DB 层硬过滤）
        $this->applyScope($listModel, $operator);
        if ($this->isPage === true) {
            $result = $listModel->paginate($limit);
        } else {
            $result = $listModel->select();
        }
        return res()->success($result);
    }

    /**
     * 详情查看（强制数据级权限约束，越权访问上级日志将返回失败）
     * @param int $id 日志 id
     * @param array $operator 当前登录管理员信息
     * @return CHttpResponse
     */
    public function getDetail($id, array $operator = [])
    {
        $query = $this->model->where('id', $id);
        // 关键：DB 层直接约束 admin_id，攻击者篡改 id 也无法读取越权日志
        $this->applyScope($query, $operator);
        $info = $query->find();
        if (empty($info)) {
            return res()->fail('日志不存在或无权限访问');
        }
        return res()->success(['info' => $info->toArray()]);
    }

    /**
     * 导出数据（与列表同源，强制数据级权限约束）
     * @param array $data
     * @param array $operator 当前登录管理员信息
     * @return array 格式化后的行数组
     */
    public function getExportList($data, array $operator = []): array
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        $query = $this->model->order($this->model->sort)->where($where);
        // 数据级权限：导出范围与列表完全一致，杜绝越权导出上级日志
        $this->applyScope($query, $operator);
        $list = $query->select();
        $rows = !empty($list) ? $list->toArray() : [];
        foreach ($rows as &$row) {
            // create_time 以毫秒存储，导出时格式化为可读时间
            if (isset($row['create_time']) && is_numeric($row['create_time'])) {
                $row['create_time'] = date('Y-m-d H:i:s', (int)((int)$row['create_time'] / 1000));
            }
        }
        unset($row);
        return $rows;
    }
}
