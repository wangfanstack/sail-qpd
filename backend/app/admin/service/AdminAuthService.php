<?php

namespace app\admin\service;

use app\admin\model\system\SystemMenus;
use app\admin\model\system\SystemRole;
use app\admin\service\system\MenusService;
use support\Redis;

/**
 * 权限验证服务
 * Class AuthService
 * @package app\admin\service
 */
class AdminAuthService
{
    /**
     * 超级管理员角色ID（硬编码魔数常量化，对应风险 R5）
     */
    public const SUPER_ROLE_ID = 1;

    /**
     * 超级管理员等级
     */
    public const SUPER_LEVEL = 0;

    /**
     * 统一判定是否为超级管理员，避免散落的硬编码魔数导致口径不一致
     * @param int $roleId
     * @param int $level
     * @return bool
     */
    public static function isSuperAdmin(int $roleId, int $level): bool
    {
        return $roleId === self::SUPER_ROLE_ID && $level === self::SUPER_LEVEL;
    }

    /**
     * 默认配置
     * @var array
     */
    protected array $config = [
        'system_admin' => 'system_admin',
        'system_menus' => 'system_menus',
        'system_role' => 'system_role',
        'exclude_menu' => [9], // 隐藏菜单
    ];

    /**
     * 管理员信息
     * @var array|\think\Model|null
     */
    protected $adminInfo;

    /**
     * 管理员所有授权规则
     * @var array
     */
    private array $adminRules;

    protected string $cacheAdminRuleKey;

    /***
     * 构造方法
     * AuthService constructor.
     * @param array{id:int,role_id:int,level:int} $adminInfo
     */
    public function __construct(array $adminInfo = null)
    {
        $this->adminInfo = $adminInfo;
        $this->cacheAdminRuleKey = config('admin.redis.system_admin_rule_relation', 'system_admin_rule_relation');
    }

    /**
     * 检测权限
     * @param string $route
     * @param string|null $method /请求方式
     * @return bool
     */
    public function checkAuth(string $route, string $method = null)
    {
        $routeInfo = \Webman\Route::getByName($route);
        // 路由未添加时拦截
        if (empty($routeInfo)) {
            return false;
        }
        // 验证路由定义的method
        if ($method && !in_array(strtoupper($method), $routeInfo->getMethods())) {
            return false;
        }

        $menuService = new MenusService();

        // 权限菜单规则是否存在
        if (!$menuService->checkMenuRuleByName($route)) {
            return false;
        }
        $ruleInfo = $menuService->getMenuByName($route);

        // 验证请求方式
        $methodArr = array_map('strtoupper', array_filter(explode('|', (string)($ruleInfo['methods'] ?? ''))));
        if ($method && !in_array(strtoupper($method), $methodArr)) {
            return false;
        }

        // 不验证权限
        if ($ruleInfo['auth_open'] == 0) {
            return true;
        }

        // 获取admin权限规则
        $adminRules = $this->getAdminRule();

        // 是否具有权限
        if (!in_array($ruleInfo['id'], $adminRules)) {
            return false;
        }
        return true;
    }

    /**
     * 获取admin权限规则
     * @return array|mixed
     */
    public function getAdminRule()
    {
        if (isset($this->adminRules) === false) {
            $this->adminRules = $this->initAdminRule();
        }
        return $this->adminRules;
    }

    /**
     * 管理员权限规则
     * @return array|mixed
     */
    public function initAdminRule()
    {
        if (Redis::hexists($this->cacheAdminRuleKey, $this->adminInfo['id'])) {
            $result = Redis::hget($this->cacheAdminRuleKey, $this->adminInfo['id']);
            if (empty($result)) {
                return [];
            }
            return unserialize($result);
        }

        $this->adminRules = $this->reloadAdminRule();
        return $this->adminRules;
    }

    /**
     * 重载角色规则缓存
     * @return array
     */
    public function reloadAdminRule(): array
    {
        $rules = $this->buildRoleRule($this->adminInfo['roles'], $this->adminInfo['level']);
        $this->setAdminRule($this->adminInfo['id'], $rules);
        return $rules;
    }

    /**
     * 清除角色规则缓存
     * @param $adminId
     * @return false|int
     */
    public function cleanAdminRule($adminId)
    {
        return Redis::hDel($this->cacheAdminRuleKey, $adminId);
    }

    /**
     * 设置角色规则缓存
     * @return void
     */
    public function setAdminRule($adminId, array $rules)
    {
        Redis::hset($this->cacheAdminRuleKey, $adminId, serialize($rules));
    }

    /**
     * 构建角色规则
     * @param int $roleId
     * @param int $level
     * @return array
     */
    private function buildRoleRule($roleId = 0, $level = 1)
    {
        $ruleIds = [];
        $excludeMenu = $this->config['exclude_menu'];

        if (self::isSuperAdmin($roleId, $level)) {
            // 维护管理员 全部数据权限
            $model = new SystemMenus();
            $ruleIds = $model->where('status', 1)->order('id')->column('id');
        } else {
            if ($roleId <= 1) { // 无角色
                return $ruleIds;
            }
            // 获取角色权限规则
            $roleModel = new SystemRole();
            $roles = $roleModel->where('id', $roleId)->value('rules');
            if (empty($roles)) {
                return [];
            }
            $ruleIds = explode(',', $roles);

            $excludeMenu[] = 1; // 普通角色 排除 系统配置

            // 排除某些权限菜单项
            $ruleIds = array_values(array_diff($ruleIds, $excludeMenu));
        }
        return $ruleIds;
    }
}