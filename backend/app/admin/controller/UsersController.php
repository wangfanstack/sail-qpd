<?php

namespace app\admin\controller;

use app\admin\service\StoresService;
use app\admin\service\UsersService;
use app\admin\traits\CurdController;
use app\common\model\user\UserDistributor;
use app\common\model\Users;
use DI\Attribute\Inject;

class UsersController extends BaseController
{
    use CurdController;

    #[Inject]
    protected UsersService $service;

    public function add()
    {
        if ($this->request->isPost()) {
            $data = $this->request->postMore(['mobile','mobile_area','password','password_confirm','re_code']);
            $this->validate($data, 'User.add');
            //$other['store_id'] = $data['store_id'] ?? 1;
            $result = userReg()->invCode($data['re_code'])->uMobile($data['mobile'])
                ->put($data['password'], null);
            $this->result($result);
        }
        //$list = (new StoresService())->getStoreArr(1);
        //$this->assign('store_list', $list);
        return $this->fetch();
    }

    public function edit()
    {
        if ($this->request->isPost()) {
            $data = $this->request->postMore(['id','nick_name','user_level','mobile', 'email']);
            //$this->validate($data, 'User.edit');
            $data['act_uid'] = (string)($this->adminId ?? 0);
            $data['act_name'] = $this->adminName ?? '';
            $result = $this->service->edit($data);
            $this->result($result);
        }
        $id = $this->request->get('id');
        $result = $this->service->getInfo($id);
        $config = arrConfig()->getParams(['user_level', 'agent_level']);
        $this->assign($result->getData());
        $this->assign('user_level', $config['user_level']);
        //$this->assign('agent_level', $config['agent_level']);
        return $this->fetch();
    }

    public function reset()
    {
        if ($this->request->isPost()) {
            $data = $this->request->postMore(['id', 'type', 'password', 'safe_password']);
            // 按用户选择的密码类型动态校验：仅校验实际填写的字段
            $type = $data['type'] ?? 'password';
            $this->validate($data, $type === 'safe_password' ? 'User.reset_safe_password' : 'User.reset_password');
            $result = $this->service->reset($data);
            $this->result($result);
        }
        $id = $this->request->get('id');
        $result = $this->service->getInfo($id);
        $this->assign($result->getData());
        return $this->fetch();
    }

    public function bind()
    {
        if ($this->request->isPost()) {
            $data = $this->request->postMore(['id', 're_code']);
            $this->validate($data, 'User.bind');
            if ($data['id'] == 1) {
                return res()->fail('顶点用户不允许绑定或更改推荐人');
            }
            $result = userReg()->invCode($data['re_code'])->bind($data['id']);
            $this->result($result);
        }
        $id = $this->request->get('id');
        $result = $this->service->getInfo($id);
        $this->assign($result->getData());
        return $this->fetch();
    }

    /**
     * 按邀请码查询邀请人基础信息（用于绑定弹窗实时展示）
     */
    public function inviter()
    {
        $reCode = $this->request->get('re_code', '');
        if (!$reCode) {
            return res()->fail('请输入邀请码');
        }
        // 与注册/绑定逻辑保持一致：资格收口于 UserDistributor::isEligibleInviter()
        //（正式分销员/老板 或 0 元已签，含升级中；C4 已确认）
        $info = (new Users())->where('orange_key', $reCode)->find();
        if (!$info || !UserDistributor::isEligibleInviter($info)) {
            return res()->fail('邀请码不可用或邀请人不存在');
        }
        $data = [
            'id'       => $info['id'],
            'username' => $info['username'],
            'mobile'   => $info['mobile'] ?? '',
        ];
        return res()->success($data, '匹配成功');
    }
}