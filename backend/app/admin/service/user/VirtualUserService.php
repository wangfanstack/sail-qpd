<?php

namespace app\admin\service\user;

use app\admin\service\BaseService;
use app\admin\traits\CurdService;
use app\common\model\VirtualUser;
use app\common\service\UserCacheService;
use support\Log;
use think\facade\Db;

/**
 * 虚拟用户管理服务（后台 CRUD）
 */
class VirtualUserService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new VirtualUser();
    }

    /**
     * 生成全局唯一虚拟用户名（X + 7 位数字）
     * @return string
     */
    public function createUsername(): string
    {
        for ($i = 0; $i <= 30; $i++) {
            $username = 'X' . randomString(7, 3);
            if ($this->usernameExists($username) === false) {
                return $username;
            }
        }
        return 'X' . randomString(7, 3);
    }

    /**
     * 判断用户名是否已存在（含软删除，避免唯一键冲突）
     * @param string $username
     * @param int $excludeId
     * @return bool
     */
    protected function usernameExists(string $username, int $excludeId = 0): bool
    {
        $query = Db::name('virtual_user')->where('username', $username);
        if ($excludeId > 0) {
            $query->where('id', '<>', $excludeId);
        }
        return $query->count() > 0;
    }

    public function add($data)
    {
        $username = trim($data['username'] ?? '');
        if ($username === '') {
            $username = $this->createUsername();
        }
        if ($this->usernameExists($username)) {
            return res()->fail('账号已存在，请更换');
        }

        $nickName = trim($data['nick_name'] ?? '');
        $data['username'] = $username;
        $data['nick_name'] = $nickName !== '' ? $nickName : 'ykid_' . randomString(7, 2);
        $data['head_img'] = (string)($data['head_img'] ?? '');
        $data['status'] = isset($data['status']) && (string)$data['status'] === '0' ? 0 : 1;

        $res = $this->model->insertAuto($data);
        if (!$res) {
            return res()->fail('添加失败');
        }
        // 同步到注册缓存（与自动注册/真实用户共用：最新注册用户列表 + 累计总用户数）
        try {
            (new UserCacheService())->pushUserToCache($username, $data['nick_name'], $data['head_img']);
        } catch (\Throwable $e) {
            Log::warning('后台新增虚拟用户写入缓存失败', [
                'username' => $username,
                'error'    => $e->getMessage(),
            ]);
        }
        return res()->success(null, '添加成功');
    }

    public function save($data)
    {
        $id = (int)($data['id'] ?? 0);
        $info = $this->model->find($id);
        if (empty($info)) {
            return res()->fail('数据不存在');
        }
        // 记录修改前的账号（缓存以 username 为唯一标识定位）
        $oldUsername = (string)($info['username'] ?? '');

        $username = trim($data['username'] ?? '');
        if ($username !== '') {
            if ($this->usernameExists($username, $id)) {
                return res()->fail('账号已存在，请更换');
            }
            $data['username'] = $username;
        } else {
            unset($data['username']); // 为空保持原账号
        }

        $nickName = trim($data['nick_name'] ?? '');
        if ($nickName === '') {
            unset($data['nick_name']);
        } else {
            $data['nick_name'] = $nickName;
        }
        $data['head_img'] = (string)($data['head_img'] ?? '');
        $data['status'] = isset($data['status']) && (string)$data['status'] === '0' ? 0 : 1;

        $res = $info->save($data);
        if (!$res) {
            return res()->fail('保存失败');
        }

        // 同步刷新注册缓存中的昵称/头像（账号变更时按原账号定位并迁移标识）
        try {
            $newUsername = $data['username'] ?? $oldUsername;
            $nickToCache = isset($data['nick_name']) ? $data['nick_name'] : null;
            (new UserCacheService())->refreshUserProfile($oldUsername, $nickToCache, $data['head_img'] ?? null, $newUsername);
        } catch (\Throwable $e) {
            Log::warning('后台编辑虚拟用户后同步缓存失败', [
                'username' => $oldUsername,
                'error'    => $e->getMessage(),
            ]);
        }

        return res()->success(null, '保存成功');
    }

    /**
     * 删除（支持逗号分隔多 id，软删除；虚拟用户不限制状态）
     * @param $id
     * @return mixed
     */
    public function delete($id)
    {
        $ids = is_array($id) ? $id : explode(',', (string)$id);
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (empty($ids)) {
            return res()->fail('参数错误');
        }
        $res = $this->model->whereIn('id', $ids)->delete();
        if (!$res) {
            return res()->fail('删除失败');
        }
        return res()->success(null, '删除成功');
    }
}
