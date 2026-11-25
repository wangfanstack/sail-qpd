<?php

// 通过 CLI 直接运行时，需要显式引入 webman 的 Composer 自动加载及基础配置
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../support/bootstrap.php';

/**
 * +---------------------------
 * | IM（HiChat）用户资料批量同步工具
 * +---------------------------
 *
 * 功能：直接查询系统用户库中所有 im_status=1（已开通 IM）的活跃用户，
 *       逐条构建同步 payload 并投递至 im-profile-queue 队列，
 *       由 ProfileSyncQueue 异步消费并同步至 HiChat。
 *
 * 特点：
 *   - 零外部输入：函数内部自动从 Users 表拉取待同步用户
 *   - 分批处理：支持分页参数，避免一次性加载全部用户导致内存溢出
 *   - 容错设计：单用户失败不影响整批，错误详情完整返回
 *
 * 适用场景：
 *   - 全量 IM 用户资料补推
 *   - 数据迁移后的 IM 资料初始化
 *   - 定时任务兜底同步
 *
 * CLI 调用示例：
 *   php tests/im_batch_profile_sync.php
 * +---------------------------
 */

/**
 * 从系统用户表中查询已开通 IM 的用户，批量投递资料同步消息
 *
 * 内部通过 Users 模型查询 im_status=1 的活跃用户，
 * 逐条构造 {user_id, nickname, phone, avatar_url, version} 并投递至队列。
 *
 * @param int $limit  单次同步最大条数（0 表示全部，默认 500）
 * @param int $offset 偏移量，配合 $limit 实现分页（默认 0）
 *
 * @return array{
 *   total: int,
 *   synced: int,
 *   success: int,
 *   failed: int,
 *   errors: list<array{index: int, user_id?: string, error: string}>
 * }
 */
function batchSyncImProfiles(int $limit = 500, int $offset = 0): array
{
    // ---------- 从系统用户表拉取已开通 IM 的活跃用户 ----------
    $query = \app\common\model\Users::where('im_status', 1)
        ->where('status', 1);

    // 先统计总数（完整结果集大小，不受 limit 影响）
    $total = $query->count();

    if ($total === 0) {
        return [
            'total'   => 0,
            'synced'  => 0,
            'success' => 0,
            'failed'  => 0,
            'errors'  => [],
        ];
    }

    // 需要获取的字段
    $fields = ['id', 'nick_name', 'mobile', 'head_img'];

    $users = $query->field($fields)
        ->limit($offset, $limit)  // limit(offset, length)
        ->order('id', 'asc')
        ->select()
        ->toArray();

    // ---------- 批量投递 ----------
    $success = 0;
    $failed  = 0;
    $errors  = [];

    foreach ($users as $index => $user) {
        $uid      = (string)$user['id'];
        $nickname = $user['nick_name'] ?? '';

        // 昵称为空则跳过（IM 侧至少需要一个标识字段）
        if ($nickname === '') {
            $failed++;
            $errors[] = [
                'index'   => $index,
                'user_id' => $uid,
                'error'   => '用户昵称为空，无法同步',
            ];
            continue;
        }

        // 构建投递 payload（与 RegisterService 注册同步保持一致的结构）
        $profile = [
            'user_id'  => $uid,
            'nickname' => $nickname,
            'version'  => (int)(microtime(true) * 1000),
        ];

        // 同步手机号 → IM 端 phone
        if (!empty($user['mobile'])) {
            $profile['phone'] = (string)$user['mobile'];
        }

        // 同步头像 → IM 端 avatar_url
        if (!empty($user['head_img'])) {
            // 头像路径补全完整 URL（兼容相对路径与绝对路径）
            $profile['avatar_url'] = strpos($user['head_img'], 'http') === 0
                ? (string)$user['head_img']
                : (string)(config('app.host', '') . '/' . ltrim($user['head_img'], '/'));
        }

        try {
            \Webman\RedisQueue\Redis::send('im-profile-queue', $profile);
            $success++;
        } catch (\Throwable $e) {
            $failed++;
            $errors[] = [
                'index'   => $index,
                'user_id' => $uid,
                'error'   => $e->getMessage(),
            ];
        }
    }

    return [
        'total'   => $total,
        'synced'  => $success + $failed,
        'success' => $success,
        'failed'  => $failed,
        'errors'  => $errors,
    ];
}

// ======================================================================
// CLI 快捷入口：直接运行 php tests/im_batch_profile_sync.php 即可触发同步
// ======================================================================

// 通过命令行参数支持分页：
//   php tests/im_batch_profile_sync.php            → 默认 limit=500, offset=0
//   php tests/im_batch_profile_sync.php 1000        → limit=1000
//   php tests/im_batch_profile_sync.php 100 200     → limit=100, offset=200

$limit  = isset($argv[1]) ? (int)$argv[1] : 500;
$offset = isset($argv[2]) ? (int)$argv[2] : 0;

echo "===== IM 资料批量同步 =====" . PHP_EOL;
echo "查询条件: im_status=1, status=1" . PHP_EOL;
echo "分页参数: limit={$limit}, offset={$offset}" . PHP_EOL;
echo "------------------------------" . PHP_EOL;

$result = batchSyncImProfiles($limit, $offset);

echo "系统 IM 用户总数: {$result['total']}" . PHP_EOL;
echo "本次处理: {$result['synced']}" . PHP_EOL;
echo "投递成功: {$result['success']}" . PHP_EOL;
echo "投递失败: {$result['failed']}" . PHP_EOL;

if (!empty($result['errors'])) {
    echo "------------------------------" . PHP_EOL;
    echo "失败详情:" . PHP_EOL;
    foreach ($result['errors'] as $error) {
        $uid = $error['user_id'] ?? '?';
        echo "  用户 {$uid}: {$error['error']}" . PHP_EOL;
    }
}

echo "===== 同步结束 =====" . PHP_EOL;
