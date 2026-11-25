<?php


namespace app\admin\service\system;

use app\admin\model\system\SystemCoin;
use app\admin\model\system\SystemConfigWithdraw;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;
use app\common\service\CHttpResponse;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;

class ConfigWithdrawService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new SystemConfigWithdraw();
    }

    public function getList($data)
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        $listModel = $this->model->order($this->model->sort)->where($where);
        if ($this->isPage === true) {
            $result = $listModel->paginate($limit);
        } else {
            $result = $listModel->select();
        }
        $coinArr = (new SystemCoin())->column('name_cn','id');
        $result = $result->toArray();
        foreach ($result['data'] as &$item){
            if (isset($coinArr[$item['coin_id']])){
                $item['coin_id'] = $coinArr[$item['coin_id']];
            }
            $item['with_fee'] = $item['with_fee'] * 100 .'%';
            $item['with_max_per'] = $item['with_max_per'] * 100 .'%';
        }
        return res()->success($result);
    }
    /**
     * 定制信息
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
        $info['with_fee'] = $info['with_fee'] * 100;
        $info['with_max_per'] = $info['with_max_per'] * 100;
        return res()->success(compact('info'));
    }

    /**
     * 定制保存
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
        if($data['with_fee'] > 0){
            $data['with_fee'] = $data['with_fee'] / 100;
        }
        if($data['with_max_per'] > 0){
            $data['with_max_per'] = $data['with_max_per'] / 100;
        }
        $res = $info->save($data);
        if (!$res) {
            return res()->fail('保存失败');
        }
        return res()->success(null,'保存成功');
    }
}