<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/5/28
 * Time: 11:46
 */

namespace app\common\service;

use app\admin\model\system\SystemParameter;
use app\common\model\system\SystemParameterGroup;
use support\Redis;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;

/**
 * 系统服务类
 */
class SystemService
{
    private array $cacheKey;

    public function __construct()
    {
        $this->cacheKey = [
            'system_config' => config('redis.redis_mapping.system_config') ?? 'system_config',
            'system_config_relation' => config('redis.redis_mapping.system_config_relation') ?? 'system_config_relation',
        ];
    }

    /**
     * 初始化系统配置
     * @param string|null $group
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function initConfig(string $group = null)
    {
        $model = new SystemParameterGroup();
        $model->with(['groupConfig']);
        if ($group) {
            $model->where('group', $group);
        }
        $groupList = $model->where('status', 1)->select();

        foreach ($groupList as $item) {
            /** @var SystemParameterGroup $item */

            /** @var \think\model\Collection $gg */
            $gg = $item->groupConfig;

            if (empty($gg) || $gg && $gg->isEmpty()) {
                continue;
            }
            if ($gg && !$gg->isEmpty()) {
                $fields = [];
                foreach ($gg as $v) {
                    $fields[] = $v->field;
                    $field = $v->field;
                    $value = $v->value;
                    Redis::hSet($this->cacheKey['system_config'], $field, $value);
                }
                Redis::hSet($this->cacheKey['system_config_relation'], $item->group, serialize($fields));
            }
        }
    }

    /**
     * 更新系统配置
     * @param string $field
     * @param $value
     * @return void
     */
    public function updateConfig(string $field, $value)
    {
        Redis::hset($this->cacheKey['system_config'], $field, $value);
    }

    /**
     * 重新加载系统配置
     * @param ...$fields
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function reloadConfig(...$fields)
    {
        $model = new SystemParameter();
        $list = $model->whereIn('field', $fields)->select();
        foreach ($list as $item) {
            $field = $item->field;
            $value = $item->value;
            Redis::hSet($this->cacheKey['system_config'], $field, $value);
        }
    }

    /**
     * 清除系统配置
     * @param ...$fields
     * @return void
     */
    public function cleanConfig(...$fields)
    {
        Redis::hDel($this->cacheKey['system_config'], $fields);
    }

    /**
     * 获取系统配置
     * @param ...$fields
     * @return array|false|string
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getConfig(...$fields)
    {
        if (count($fields) == 1) {
            // 配置是否存在，否则重新加载
            if (!Redis::hExists($this->cacheKey['system_config'], $fields[0])) {
                $this->reloadConfig(...$fields);
            }
            return Redis::hGet($this->cacheKey['system_config'], $fields[0]);
        }
        $temp = [];
        foreach ($fields as $field) {
            if (!Redis::hExists($this->cacheKey['system_config'], $field)) {
                $temp[] = $field;
            }
        }
        if ($temp) {
            $this->reloadConfig(...$temp);
        }
        return Redis::hMGet($this->cacheKey['system_config'], $fields);
    }

    /**
     * 获取系统配置
     * @param string $group
     * @return array|false|string
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getConfigByGroup(string $group)
    {
        if (!Redis::hExists($this->cacheKey['system_config_relation'], $group)) {
            $this->initConfig();
        }

        $groupField = Redis::hGet($this->cacheKey['system_config_relation'], $group);
        $groupField = @unserialize($groupField);

        // 关系缓存缺失或损坏（如分组未配置任何参数、序列化值异常），
        // 尝试按分组重建一次；仍无法得到数组则返回空数组，交由上层抛出明确的“配置不存在”异常
        if (!is_array($groupField)) {
            $this->initConfig($group);
            $groupField = Redis::hGet($this->cacheKey['system_config_relation'], $group);
            $groupField = @unserialize($groupField);
        }

        if (!is_array($groupField)) {
            return [];
        }

        return array_combine($groupField, $this->getConfig(...$groupField));
    }
}