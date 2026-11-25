<?php


namespace app\admin\service\system;

use app\admin\model\system\SystemAdmin;
use app\admin\model\system\SystemMenus;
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

class MenusService extends BaseService
{

    use CurdService;

    protected string $cacheKey;
    protected string $cacheRefationKey;

    public function __construct()
    {
        $this->isPage = false;
        $this->model = new SystemMenus();
        $this->cacheKey = config('admin.redis.system_menus', 'system_menus');
        $this->cacheRefationKey = config('admin.redis.system_menus_relation', 'system_menus_relation');
    }

    /**
     * 菜单信息
     * @param $id
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getInfo($id)
    {
        /** @var SystemMenus $info */
        $info = $this->model->getDInfo($id);
        if (empty($info)) {
            return res()->fail('菜单不存在');
        }
        if ($info['pid'] == 0) {
            $info['parent'] = ['title' => '顶级菜单', 'id' => 0];
        } elseif ($info['pid'] > 0) {
            $info['parent'] = $info->parent()->find();
        }
        return res()->success(compact('info'));
    }

    /**
     * 菜单添加
     * @param array $data
     * @return CHttpResponse
     */
    public function menusAdd(array $data)
    {
        $path = ',0,';
        if ($data['pid'] > 0) {
            $p_path = $this->model->getValueById($data['pid'], 'path');
            if (!empty($p_path)) {
                $path = $p_path . $data['pid'] . ',';
            }
        }
        $data['path'] = $path;
        switch ($data['auth_type']) {
            case 1:
                $data['methods'] = ['get']; // 菜单默认get
                break;
            case 3:
                $data['icon'] = null;
                break;
        }
        $id = $this->model->insertAuto($data);
        if (!$id) {
            return res()->fail('添加失败');
        }
        $this->reloadCache([$id]);
        return res()->success(null, '添加成功');
    }

    /**
     * 菜单编辑
     * @param array $data
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function menusEdit(array $data)
    {
        $id = $data['id'];
        /** @var SystemMenus $info */
        $info = $this->model->find($id);
        if (empty($info)) {
            return res()->fail('菜单不存在');
        }
        $changeIds = [];

        switch ($data['auth_type']) {
            case 1:
                $data['methods'] = ['get']; // 菜单默认get
                break;
            case 3:
                $data['icon'] = null;
                break;
        }
        if ($data['pid'] != $info['pid']) {
            $newPath = '';
            $path = $this->model->getValueById($data['pid'], 'path');
            if ($path) {
                $data['path'] = $path . $data['pid'] . ','; // 自己
                $newPath = $data['path'] . $data['id'] . ','; // 子级
            }
            $oldPath = "{$info['path']}{$info['id']},";
            $str = sprintf("replace (`%s`,'%s','%s')", 'path', $oldPath, $newPath);
            $where = [['path', 'like', $oldPath . '%']];
            $changeIds = $this->model->where($where)->column('id'); // 记录修改的ids
        }

        Db::startTrans();
        try {
            $result = $info->save($data);
            if (!$result) {
                throw new AppException('保存菜单信息失败');
            }
            if ($changeIds) {
                $res = $this->model->updateModel(['path' => Db::raw($str)], $where);
                if (!$res) {
                    throw new AppException('保存菜单子级信息失败');
                }
            }
            Db::commit();
        } catch (\Exception $exception) {
            Db::rollback();
            setErrLog($exception);
            return res()->fail('保存失败');
        }

        $changeIds[] = $id;
        $this->reloadCache($changeIds);

        return res()->success(null, '保存成功');
    }

    /**
     * 获取缓存
     * @param string|array|null $field
     * @return array|mixed
     */
    public function getCache(string|array $field = null)
    {
        // 主键不存在则重载
        if (!Redis::exists($this->cacheKey)) {
            $this->reloadCache();
        }
        if ($field) {
            if (is_string($field)) {
                $res = Redis::hget($this->cacheKey, $field);
                return unserialize($res);
            }
            $res = Redis::hmget($this->cacheKey, $field);
        } else {
            $res = Redis::hgetall($this->cacheKey);
        }
        foreach ($res as $key => $item) {
            if (!is_null($item)) {
                $res[$key] = unserialize($item);
            }
        }
        return array_filter($res);
    }

    /**
     * 删除缓存
     * @param string|array $field
     * @return void
     */
    public function deleteCache(string|array $field)
    {
        if (is_string($field)) {
            Redis::hdel($this->cacheKey, $field);
        } else {
            Redis::hdel($this->cacheKey, ...$field);
        }
    }

    /**
     * 清除缓存
     * @return void
     */
    public function cleanCache()
    {
        Redis::del($this->cacheKey);
    }

    /**
     * 重载缓存
     * @param string|array|null $field
     * @return void
     */
    public function reloadCache(string|array $field = null)
    {
        $where = [];
        if ($field) {
            if (is_string($field)) {
                $field = [$field];
            }
            $where[] = ['id', 'in', $field];
        }
        $model = new SystemMenus();
        $list = $model->where($where)->column('*', 'id');

        $key = $this->cacheKey;
        $relationKey = $this->cacheRefationKey;
        $relation = [];

        foreach ($list as $k => $value) {
            if ($value['route']) {
                $relation[$value['route']] = $value['id'];
            }
            $list[$k] = serialize($value);
        }
        # TODO 多进程环境下，批量更新需加锁处理
        if ($field) {
            // 部分重载
            Redis::hmset($key, $list);
            Redis::hmset($relationKey, $relation);
        } else {
            Redis::del($key);
            Redis::hmset($key, $list);
            Redis::del($relationKey);
            Redis::hmset($relationKey, $relation);
        }
    }

    /**
     * @param string $nodeName
     * @return bool
     */
    public function checkMenuRuleByName(string $nodeName)
    {
        return Redis::hexists($this->cacheRefationKey, $nodeName);
    }

    /**
     * @param string $nodeName
     * @return array|null
     */
    public function getMenuByName(string $nodeName): ?array
    {
        $res = Redis::hget($this->cacheRefationKey, $nodeName);
        if (empty($res)) {
            return [];
        }
        return $this->getCache($res);
    }

    /**
     * 导航菜单树
     * @param $adminId
     * @return array
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getMenuTree($adminId = null): array
    {
        if ($adminId) {
            $adminModel = new SystemAdmin();
            $adminInfo = $adminModel->find($adminId)->toArray();
            $authService = new AdminAuthService($adminInfo);
            // 获取admin权限规则
            $ruleIds = $authService->getAdminRule();
            // 从menu缓存取出数据
            $list = $this->getCache($ruleIds);
        } else {
            $list = $this->getCache();
        }
        return $this->buildMenuChild(0, arrayMultiSort(['sort' => 'desc', 'id' => 'asc'], $list));
    }

    private function buildMenuChild($pid, $menuList)
    {
        $treeList = [];
        foreach ($menuList as &$v) {
            $v['href'] = '';
            !empty($v['route']) && $v['href'] = route($v['route']);
            if ($v['pid'] == $pid) {
                $child = $this->buildMenuChild($v['id'], $menuList);
                if ($child) {
                    $v['children'] = $child;
                }
                $treeList[] = $v;
            }
        }
        return $treeList;
    }

    public function getJsonList($data)
    {
        $where[] = ['status', '=', 1];
        if (isset($data['role_id'])) {
            if($data['role_id'] > 1) {
                $rules = (new SystemRole())->where('id', $data['role_id'])->value('rules');
                $where[] = ['id', 'in', explode(',', $rules)];
            }elseif ($data['role_id'] != 1) {
                return res()->success();
            }
        }
        $listModel = $this->model->order($this->model->sort)->where($where)->field('id,pid,title');
        $result = $listModel->select()->toArray();
        $result = self::buildTree($result, 0);
        return res()->success($result);
    }

    /**
     * 创建关系树
     * @param $list
     * @param $pid
     * @return array
     */
    protected function buildTree($list, $pid)
    {
        $branch = array();
        foreach ($list as $item){
            if($item['pid'] == $pid){
                $children = self::buildTree($list, $item['id']);
                if($children){
                    $item['children'] = $children;
                }
                $item['field'] = '';
                $branch[] = $item;
            }
        }
        return $branch;
    }
}