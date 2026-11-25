<?php

namespace app\admin\service\user;

use app\admin\model\Region;
use app\admin\model\user\UserAgent;
use app\admin\model\Users;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;
use app\common\exceptions\AppException;
use think\facade\Db;

class AgentService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new UserAgent();
        $this->model->relationSearch = true;
    }

    public function getList($data)
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        $listModel = $this->model->withJoin(['user'])->order($this->model->sort)->where($where);
        if ($this->isPage === true) {
            $agentActive = arrConfig()->getParam('agent_active');
            $agentLevel = arrConfig()->getParam('agent_level');
            $result = $listModel->paginate($limit)->each(function ($item) use ($agentActive, $agentLevel) {
                if (isset($agentActive[$item['active']])) {
                    $item['active_id'] = $item['active'];
                    $item['active'] = $agentActive[$item['active']];
                    $item['level'] = $agentLevel[$item['level']];
                }
                $item['active_time'] = formatTime($item['active_time']);
            });
        } else {
            $result = $listModel->select();
        }
        return res()->success($result);
    }

    public function add($data, $operator)
    {
        $user_model = new Users();
        $where = [
            ['username|mobile|email', '=', $data['username']],
            ['status', '=', 1]
        ];
        $u_info = $user_model->where($where)->find();
        if (empty($u_info)) {
            return res()->fail('用户信息不存在');
        }
        if ($u_info['is_agent'] == 1) {
            return res()->fail('当前用户已是代理');
        }
        $data['uid'] = $u_info['id'];
        $data['status'] = 1;
        $data['set_type'] = 1;
        $data['set_uid'] = $operator['id'];
        $data['set_username'] = $operator['name'];
        Db::startTrans();
        try {
            $re = $this->model->insertAuto($data);
            if (!$re) {
                throw new AppException('代理添加信息失败');
            }
            $re = $user_model->where(['id'=>$u_info['id'], 'is_agent'=>0])->save(['is_agent'=>1, 'agent_level'=>1]);
            if (!$re) {
                throw new AppException('设置用户代理身份失败');
            }
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            setErrLog('添加代理提交事务异常', $e);
            return res()->fail('添加代理异常');
        }
        return res()->success(null, '添加成功');
    }

    //审核服务商申请
    public function agentVerify($id, $about, $active)
    {
        $user_model = new Users();
        $info = $this->model->find($id);
        if (empty($info)) {
            return res()->fail('申请数据不存在');
        }
        if($info['active'] != 0){
            return res()->fail('该状态不允许当前操作，请刷新页面');
        }
        $u_info = $user_model->find($info['uid']);
        if (empty($u_info)) {
            return res()->fail('用户信息不存在');
        }

        $agentData['update_time'] = msectime();
        if($active != 1){ //审核不通过
            $agentData['active'] = -2;
            $agentData['about'] = $about ?: '平台审核不通过';
        }else {
            //审核通过则同步设置用户表的代理等级
            $agentData['active_time'] = msectime();
            $agentData['active'] = 1;
            $agentData['about'] = $about ?: '平台审核通过';
            $userData['is_agent'] = 1;
            $userData['agent_level'] = $info['level'];
            $userData['update_time'] = msectime();
        }
        Db::startTrans();
        try {
            //更新审核状态
            if(!empty($agentData)){
                $where = [
                    'id'=>$id,
                    'active'=>0
                ];
                $result = $this->model->where($where)->save($agentData);
                if(!$result){
                    throw new AppException('更新代理状态失败');
                }
            }
            //更新代理状态
            if(!empty($userData)){
                $uWhere = [
                    'id'=>$info['uid'],
                    'agent_level'=>0
                ];
                $re = $user_model->where($uWhere)->save($userData);
                if ( ! $re) {
                    throw new AppException('更新用户代理身份失败');
                }
                //更新区域状态
                $rData['is_daili'] = 1;
                $rData['dai_uid'] = $info['uid'];
                $res = (new Region())->where('area_code', $info['area_code'])->save($rData);
                if ( !$res) {
                    throw new AppException('更新区域状态失败');
                }
            }

            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            setErrLog('代理提交事务异常', $e);
            return res()->fail('审核失败');
        }
        return res()->success(null, '操作成功');
    }

    public function agentSave($agentData)
    {
        $info = $this->model->find($agentData['id']);
        if (empty($info)) {
            return res()->fail('代理数据不存在');
        }
        if (!empty($agentData)) {
            $result = $info->save($agentData);
            if (!$result) {
                throw new AppException('更新代理信息失败');
            }
        }
        return res()->success(null, '更新代理信息成功');
    }
}