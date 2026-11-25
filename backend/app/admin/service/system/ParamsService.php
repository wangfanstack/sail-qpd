<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/5
 * Time: 15:06
 */

namespace app\admin\service\system;

use app\admin\model\system\SystemParameter;
use app\admin\model\system\SystemParameterGroup;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;
use app\common\service\CHttpResponse;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;

class ParamsService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->isPage = false;
        $this->model = new SystemParameter();
    }

    /**
     * 定制列表
     * @param $data
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getList($data)
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        if(isset($data['group_id'])){
            $where['group_id'] = $data['group_id'];
        }
        $listModel = $this->model->order($this->model->sort)->where($where);
        if ($this->isPage === true) {
            $result = $listModel->paginate($limit);
        } else {
            $result = $listModel->select();
        }
        return res()->success($result);
    }

    public function add($data)
    {
        $groupModel = new SystemParameterGroup();
        $group = $groupModel->find($data['group_id']);
        if (empty($group)) {
            return res()->fail('配置分类不存在');
        }
        $exist = $this->model->where('field', $data['field'])->count();
        if ($exist) {
            return res()->fail('字段变量重复');
        }
        switch ($data['type']) {
            case 'switch':
                if (empty($data['setup'])) {
                    $data['setup'] = "1=>开启\r\n0=>关闭";
                }
                break;
        }
        if (!in_array($data['type'], ['text', 'textarea'])) {
            $data['validate_rule'] = null;
        }

        $res = $this->model->insertAuto($data);
        if (!$res) {
            return res()->fail('添加失败');
        }
        return res()->success(null, '添加成功');
    }

    public function save($data)
    {
        $id = $data['id'];
        $info = $this->model->find($id);
        if (empty($info)) {
            return res()->fail('数据不存在');
        }
        $exist = $this->model->where('field', $data['field'])->where('id', '<>', $info['id'])->count();
        if ($exist) {
            return res()->fail('字段变量重复');
        }
        if (!in_array($data['type'], ['text', 'textarea'])) {
            $data['validate_rule'] = null;
        }
        if (in_array($data['type'], ['radio', 'checkbox', 'select', 'switch']) && $data['setup']) {
            $data['setup'] = trim($data['setup'], PHP_EOL);
        }
        $res = $info->save($data);
        if (!$res) {
            return res()->fail('保存失败');
        }
        return res()->success(null, '保存成功');
    }
}