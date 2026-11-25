<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/6
 * Time: 16:01
 */

namespace app\admin\traits;

use app\common\service\CHttpResponse;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\facade\Db;

trait CurdService
{
    /**
     * 通用列表
     * @param $data
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getList($data)
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        $listModel = $this->model->order($this->model->sort)->where($where);
        if ($this->isPage === true) {
            $result = $listModel->paginate($limit);
        } else {
            $result = $listModel->select();
        }
        return res()->success($result);
    }

    /**
     * 通用返回json数据
     * @param $data
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getJsonList($data=[])
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        $listModel = $this->model->order($this->model->sort)->where($where);
        $result = $listModel->select();
        $result = !empty($result) ? $result->toArray() : [];
        return res()->success($result);
    }

    /**
     * 通用信息
     * @param $id
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getInfo($id)
    {
        $info = $this->model->find($id);
        if (empty($info)) {
            return res()->fail('数据不存在');
        }
        return res()->success(compact('info'));
    }

    /**
     * 通用添加
     * @param $data
     * @return CHttpResponse
     */
    public function add($data)
    {
        $res = $this->model->insertAuto($data);
        if (!$res) {
            return res()->fail('添加失败');
        }
        return res()->success(null, '添加成功');
    }

    /**
     * 通用保存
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
        $res = $info->save($data);
        if (!$res) {
            return res()->fail('保存失败');
        }
        return res()->success(null,'保存成功');
    }

    /**
     * 通用删除
     * @param $id
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function delete($id)
    {
        $row = $this->model->whereIn('id', $id)->select();
        if ($row->isEmpty()) {
            return res()->fail('数据不存在');
        }
        foreach ($row as $item) {
            if (isset($item['status']) && $item['status'] == 1) {
                return res()->fail('当前记录为启用状态不允许删除');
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
     * 通用属性修改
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
        return res()->success('保存成功');
    }
}