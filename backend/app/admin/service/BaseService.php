<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/6
 * Time: 16:04
 */

namespace app\admin\service;

use app\common\model\BaseModel;

class BaseService
{
    /**
     * 当前模型
     * @Model
     * @var BaseModel
     */
    protected $model;

    /**
     * 字段排序
     * @var array
     */
    protected $sort = [
        'id' => 'desc',
    ];

    /**
     * 允许属性修改字段
     * @var string[]
     */
    protected $allowModifyFields = [
        'status',
        'sort',
        'remark',
        'is_delete',
        'is_auth',
        'title',
        'name',
    ];

    /**
     * 是否分页列表
     * @var bool
     */
    protected $isPage = true;

    /**
     * 清理 withJoin 关联结果中的敏感字段（密码哈希等），仅保留 mobile/email。
     * withJoin 会强制查询 users.*，会把 password/safe_password 等敏感信息随列表接口返回，
     * 故在返回前将关联子对象精简为仅含手机号/邮箱，避免敏感信息泄露。
     * @param \think\Paginator|\think\model\Collection $result
     * @param array $relations 需要清理的关联键名，如 ['user'] 或 ['user', 'touser']
     * @return mixed
     */
    protected function stripUserSensitive($result, array $relations = ['user'])
    {
        $coll = method_exists($result, 'getCollection') ? $result->getCollection() : $result;
        foreach ($coll as $key => $item) {
            foreach ($relations as $rel) {
                $mobile = $item[$rel]['mobile'] ?? '';
                $email  = $item[$rel]['email'] ?? '';
                $item[$rel] = ['mobile' => $mobile, 'email' => $email];
            }
            $coll[$key] = $item;
        }
        if (method_exists($result, 'setCollection')) {
            $result->setCollection($coll);
        }
        return $result;
    }
}