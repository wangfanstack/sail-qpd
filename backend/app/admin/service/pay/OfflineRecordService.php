<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/21
 * Time: 15:04
 */

namespace app\admin\service\pay;

use app\admin\model\pay\PayOfflineRecord;
use app\admin\model\Users;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;


class OfflineRecordService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new PayOfflineRecord();
    }

    public function getList($data)
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        $result = $this->model->withJoin(['user'])->order($this->model->sort)->where($where)->select();
        return res()->success($result);
    }

    public function add($data)
    {
        $where = [
            ['id|mobile', '=', $data['uid_phone']],
            ['del_time', '=', null]
        ];
        $userModel = new Users();
        $u_info = $userModel->where($where)->find();
        if (!$u_info) {
            return res()->fail('用户不存在');
        }
        unset($data['id|mobile']);
        $data['uid'] = $u_info['id'];
        $data['username'] = $u_info['username'];
        $res = $this->model->insertAuto($data);
        if (!$res) {
            return res()->fail('添加失败');
        }
        /*$q_data = [
            'from_id' => $res,
            'from_uid' => $u_info['id'],
            'type' => 0,
            'time' => getdate(time())
        ];
        queue('bonus')->send($q_data);*/
        return res()->success(null, '添加成功');
    }


}