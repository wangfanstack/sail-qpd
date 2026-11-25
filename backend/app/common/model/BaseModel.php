<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/5
 * Time: 16:11
 */

namespace app\common\model;

use app\admin\traits\SearchBuild;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\Model;

class BaseModel extends TimestampModel
{
    use SearchBuild;

    /**
     * 字段排序
     * @var array
     */
    public $sort = [
        'id' => 'desc',
    ];

    /**
     * 允许修改的字段
     * @var array
     */
    public $allowModifyFields = [
        'status',
        'sort',
        'remark',
        'title',
        'name',
    ];

    /**
     * 插入数据
     * @param $data
     * @return int 返回自增id
     */
    public function insertAuto($data)
    {
        $model = $this->isEmpty() ? $this->getModel() : $this->newInstance();
        $res = $model->save($data);
        if (!$res) {
            return 0;
        }
        return $model->{$model->getPk()};
    }

    /**
     * 查询单条记录
     * @deprecated
     * @param $id
     * @return array|mixed|Model|null
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getInfo($id)
    {
        return $this->find($id);
    }

    /**
     * 查询单条记录（未删除）
     * @deprecated
     * @param $id
     * @return array|mixed|Model|null
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getDInfo($id)
    {
        return self::where($this->getDeleteTimeField(), $this->defaultSoftDelete)->find($id);
    }

    /**
     * 按条件获取记录
     * @deprecated
     * @param $where
     * @return array|mixed
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getInfoByWhere($where)
    {
        return $this->where($where)->find();
    }

    /**
     * 统计记录数
     * @deprecated
     * @param $where
     * @return int
     * @throws DbException
     */
    public function getCount($where = null): int
    {
        if ($where) {
            $this->where($where);
        }
        return $this->count();
    }

    /**
     * 获取记录单字段值
     * @deprecated
     * @param $id
     * @param string $field
     * @return mixed|null
     */
    public function getValueById($id, string $field)
    {
        return $this->where('id', $id)->value($field);
    }

    /**
     * 获取记录状态
     * @param $id
     * @return bool true启用 false禁用
     */
    public function getStatus($id)
    {
        $status = $this->where('id', $id)->value('status');
        if (isset($status)) {
            return $status > 0;
        }
        return false;
    }

    /**
     * 更新数据
     * @deprecated
     * @param array $data
     * @param array $where
     * @param int $writeUpdateTime
     * @return bool
     */
    public function updateModel(array $data, array $where, int $writeUpdateTime = 1)
    {
        $model = $this->getModel();
        $model->isAutoWriteTimestamp(boolval($writeUpdateTime));
        // 从查询数据的模型取条件更新
        if (empty($where) && !$model->isEmpty()) {
            $where = $this->getWhere();
        }
        return $model->where($where)->save($data);
    }

    /**
     * 联查用户表手机号、邮箱等信息
     */
    public function user()
    {
        return $this->hasOne(Users::class, 'id', 'uid');
    }
}