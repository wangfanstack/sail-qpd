<?php

namespace app\common\service;

use app\common\model\Users;
use app\common\model\VirtualUser;
use support\Redis;
use think\facade\Db;

/**
 * 用户注册缓存服务（虚拟用户 + 真实用户共用）
 *
 * - 最新注册用户列表：Redis List，仅保留最新 100 条
 * - 全网累计总用户数：Redis String 计数器（真实+虚拟注册时各 +1）
 * - 缓存为空时自动从 users + virtual_user 双表回源补写，确保接口始终可用
 */
class UserCacheService
{
    /** 最新注册用户列表（list，最新在表头） */
    const LIST_KEY = 'vu:user:list';
    /** 全网累计总用户数计数器 */
    const TOTAL_KEY = 'vu:user:total';
    /** 列表最大保留条数 */
    const LIST_MAX = 100;

    /**
     * @var \Redis|\Predis\Client
     */
    protected $redis;

    public function __construct()
    {
        $this->redis = Redis::connection('default');
    }

    /**
     * 写入一条用户注册记录到缓存（虚拟用户 / 真实用户共用）
     * @param string $username
     * @param string $nickName
     * @param string $headImg
     * @return void
     */
    public function pushUserToCache(string $username, string $nickName, string $headImg = '')
    {
        $headImg = $this->formatHeadImg($headImg);
        $item = json_encode([
            'username'    => $username,
            'nick_name'   => $nickName,
            'head_img'    => $headImg,
            // 注册时间统一转成日期格式，与 backfill 回源时模型 getter 输出的 Y-m-d H:i:s 保持一致
            'create_time' => date('Y-m-d H:i:s', (int)(msectime() / 1000)),
        ], JSON_UNESCAPED_UNICODE);

        $this->redis->lpush(self::LIST_KEY, $item);
        // 仅保留最新 100 条
        $this->redis->ltrim(self::LIST_KEY, 0, self::LIST_MAX - 1);
        // 累计总用户数 +1
        $this->redis->incr(self::TOTAL_KEY);
    }

    /**
     * 刷新缓存中指定用户的昵称/头像（以 username 为唯一标识定位）
     *
     * 仅命中缓存中的条目才更新：保留原 create_time 与排序位置（不误当作新注册），
     * total 计数器不变。若该用户不在最新 100 条内则静默跳过。
     *
     * @param string $username 原用户名（用于定位缓存条目）
     * @param string|null $nickName 新昵称；null 表示不修改
     * @param string|null $headImg 新头像（原始存储值，内部统一转可展示 URL）；null 表示不修改
     * @param string|null $newUsername 新用户名；null 表示用户名不变
     * @return void
     */
    public function refreshUserProfile(string $username, ?string $nickName = null, ?string $headImg = null, ?string $newUsername = null)
    {
        $items = $this->redis->lrange(self::LIST_KEY, 0, -1);
        if (empty($items)) {
            return;
        }

        $changed = false;
        $newItems = [];
        foreach ($items as $json) {
            $row = json_decode($json, true);
            if (!is_array($row)) {
                $newItems[] = $json;
                continue;
            }
            if (($row['username'] ?? '') === $username) {
                if ($newUsername !== null && $newUsername !== '') {
                    $row['username'] = $newUsername;
                }
                if ($nickName !== null) {
                    $row['nick_name'] = $nickName;
                }
                if ($headImg !== null) {
                    $row['head_img'] = $this->formatHeadImg($headImg);
                }
                $changed = true;
            }
            $newItems[] = json_encode($row, JSON_UNESCAPED_UNICODE);
        }
        if (!$changed) {
            return;
        }

        // 重建列表并保持原有顺序（表头为最新）：清空后逆序入栈
        $this->redis->del(self::LIST_KEY);
        $count = count($newItems);
        for ($i = $count - 1; $i >= 0; $i--) {
            $this->redis->lpush(self::LIST_KEY, $newItems[$i]);
        }
        $this->redis->ltrim(self::LIST_KEY, 0, self::LIST_MAX - 1);
    }

    /**
     * 头像统一转可展示 URL（绝对 URL 原样返回；相对路径/文件标识补全域名）
     * @param $headImg
     * @return string
     */
    protected function formatHeadImg($headImg): string
    {
        $headImg = (string)$headImg;
        if ($headImg === '') {
            return '';
        }
        try {
            $info = getFilesAttr($headImg);
            if (is_array($info)) {
                if (isset($info['url'])) {
                    return (string)$info['url'];
                }
                $first = reset($info);
                if (is_array($first) && isset($first['url'])) {
                    return (string)$first['url'];
                }
            }
        } catch (\Throwable $e) {
            // 解析失败按原样返回
        }
        return $headImg;
    }

    /**
     * 获取最新注册用户列表与总用户数
     * @param int $limit 返回条数（默认 50）
     * @return array ['list' => [...], 'total' => int]
     */
    public function getLatest(int $limit = 20): array
    {
        $limit = max(1, min($limit, self::LIST_MAX));

        $list = $this->redis->lrange(self::LIST_KEY, 0, $limit - 1);
        $total = (int)$this->redis->get(self::TOTAL_KEY);

        // 缓存为空时回源双表补写，确保清空后接口仍正常返回
        if (empty($list)) {
            $this->backfill();
            $list = $this->redis->lrange(self::LIST_KEY, 0, $limit - 1);
            $total = (int)$this->redis->get(self::TOTAL_KEY);
        }

        $data = [];
        foreach ($list as $item) {
            $decoded = json_decode($item, true);
            if (is_array($decoded)) {
                $data[] = $decoded;
            }
        }
        return ['list' => $data, 'total' => $total];
    }

    /**
     * 从 users + virtual_user 双表回源，补齐缓存列表与总用户数
     * @return void
     */
    public function backfill()
    {
        // 单飞保护：缓存为空时只允许一个请求回源，避免并发触发全表 COUNT 打爆数据库
        // （与 app/common/service/pay/storage/JainPay.php 的 setNx+expire 用法保持一致）
        $guardKey = self::LIST_KEY . ':backfill';
        if (!$this->redis->setNx($guardKey, 1)) {
            return;
        }
        $this->redis->expire($guardKey, 10);

        $realUsers = (new Users())
            ->field('username,nick_name,head_img,create_time')
            ->order('create_time', 'desc')
            ->limit(self::LIST_MAX)
            ->select()
            ->toArray();

        $virtualUsers = (new VirtualUser())
            ->field('username,nick_name,head_img,create_time')
            ->order('create_time', 'desc')
            ->limit(self::LIST_MAX)
            ->select()
            ->toArray();

        $merged = array_merge($realUsers, $virtualUsers);
        // 按创建时间倒序（兼容 10 位秒级与 13 位毫秒级）
        usort($merged, function ($a, $b) {
            return ($b['create_time'] ?? 0) <=> ($a['create_time'] ?? 0);
        });
        $merged = array_slice($merged, 0, self::LIST_MAX);

        $this->redis->del(self::LIST_KEY);
        // 升序入栈，使最新记录位于表头
        $count = count($merged);
        for ($i = $count - 1; $i >= 0; $i--) {
            $row = $merged[$i];
            $this->redis->lpush(self::LIST_KEY, json_encode([
                'username'    => $row['username'] ?? '',
                'nick_name'   => $row['nick_name'] ?? '',
                // 头像统一转可展示 URL（真实用户存文件标识，虚拟用户存 URL/相对地址）
                'head_img'    => $this->formatHeadImg($row['head_img'] ?? ''),
                'create_time' => $row['create_time'] ?? 0,
            ], JSON_UNESCAPED_UNICODE));
        }

        $totalReal = (int)Db::name('users')->whereNull('del_time')->count();
        $totalVirtual = (int)Db::name('virtual_user')->whereNull('del_time')->count();
        $setVirTotal = 10000; // 固定虚拟总用户数
        $this->redis->set(self::TOTAL_KEY, $totalReal + $totalVirtual + $setVirTotal);
    }

    /**
     * 获取后台配置的默认头像列表（每行一个 URL）
     * @return array
     */
    public function getAvatarList(): array
    {
        $val = (new SystemService())->getConfig('vu_default_avatars');
        if (!$val) {
            return [];
        }
        $val = str_replace(["\r\n", "\r"], "\n", $val);
        $lines = explode("\n", $val);
        $list = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line !== '') {
                $list[] = $line;
            }
        }
        return $list;
    }

    /**
     * 随机获取一个默认头像（配置为空时返回空字符串）
     * @return string
     */
    public function getRandomAvatar(): string
    {
        $list = $this->getAvatarList();
        if (empty($list)) {
            return '';
        }
        return $list[array_rand($list)];
    }
}
