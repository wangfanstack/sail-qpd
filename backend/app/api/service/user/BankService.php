<?php


namespace app\api\service\user;

use app\api\model\user\UserBank;
use app\common\exceptions\AppException;
use app\common\model\Users;
use app\common\service\huifu\HuifuGate;

class BankService
{
    /**
     * @var UserBank
     */
    protected $model;

    public function __construct()
    {
        $this->model = new UserBank();
    }

    public function getList(int $uid, $get){
        $pay_type = $get['pay_type'];
        $page = $get['page'];
        $limit = $get['limit'];
        $where = [];
        $where[] = ['uid','=',$uid];
        if(!empty($pay_type)){
            $where[] = ['pay_type','=',$pay_type];
        }
        $list = $this->model->where($where)->order('create_time desc')->page($page, $limit)->select();
        if(isset($list)){
            $arrConfig = arrConfig()->getParams(['withdraw_type']);
            $withdraw_type = $arrConfig['withdraw_type'];
            $pay_type_name = '';
            foreach ($list as &$item){
                if (array_key_exists($item['pay_type'], $withdraw_type)) {
                    $pay_type_name = $withdraw_type[$item['pay_type']];
                }
                $item['pay_type_name'] = $pay_type_name;
            }
        }
        return res()->success($list);
    }

    public function getInfo($uid,$id){
        $where = [
            ['uid', '=', $uid],
            ['id', '=', $id],
        ];
        $info = $this->model->where($where)->find();
        if(isset($info)){
            $arrConfig = arrConfig()->getParams(['withdraw_type']);
            $withdraw_type = $arrConfig['withdraw_type'];
            $pay_type_name = '';
            if (array_key_exists($info['pay_type'], $withdraw_type)) {
                $pay_type_name = $withdraw_type[$info['pay_type']];
            }
            $info['pay_type_name'] = $pay_type_name;
        }
        if(!$info) {
            return res()->fail('提现信息不存在');
        }
        return res()->success($info);
    }

    /**
     * 根据支付类型获取银行账户(默认取最新)
     * @param $uid
     * @param $pay_type
     * @return \app\common\service\CHttpResponse
     * @throws \support\exception\BusinessException
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function getInfoByType($uid,$pay_type){
        $where = [
            ['uid', '=', $uid],
            ['pay_type', '=', $pay_type],
        ];
        $list = $this->model->where($where)->order(['create_time'=>'desc'])->select();
        if(!empty($list)){
            $arrConfig = arrConfig()->getParams('withdraw_type');
            $withdraw_type = $arrConfig['withdraw_type'];
            $pay_type_name = '';
            foreach ($list as &$item){
                if (array_key_exists($item['pay_type'], $withdraw_type)) {
                    $pay_type_name = $withdraw_type[$item['pay_type']];
                }
                $item['pay_type_name'] = $pay_type_name;
            }
            return $list[0];
        }else{
            return null;
        }
    }


    public function addBank($uid,$data){
        // pay_type=6（银行卡快速到账）不在此处新增：
        // 结算卡一人一张，由开户流程创建、换卡走「更换」，此处允许新增会绕过校验产生多卡
        if ((int)($data['pay_type'] ?? 0) === HuifuGate::PAY_TYPE) {
            return res()->fail('收款银行卡只能绑定一张，请在提现页面更换');
        }
        $safe_pwd = $data['safe_pwd'];
        if(empty($safe_pwd)){
            return res()->fail('交易密码不能为空');
        }
        $usersModel = new \app\api\model\Users();
        $u_info = $usersModel->find($uid);
        if(empty($u_info['safe_password'])){
            return res()->fail('请到账户中心设置交易密码');
        }
        // 校验交易密码
        if (!passwordVerify($safe_pwd, $u_info['safe_password'])) {
            return res()->fail('交易密码不正确');
        }
        $user_model = new Users();
        $where = [
            ['id', '=', $uid],
            ['status', '=', 1]
        ];
        $u_info = $user_model->where($where)->find();
        if (!$u_info) {
            return res()->fail('用户不存在');
        }
        $data['uid'] = $u_info['id'];
        $data['username'] = $u_info['username'];
        $data['mobile'] = $u_info['mobile'];
        $id = $this->model->insertAuto($data);
        if (!$id) {
            return res()->fail('添加提现信息失败');
        }
        return res()->success(null, '添加提现信息成功');
    }


    public function editBank($uid,$data){
        $id = $data['id'];
        $safe_pwd = $data['safe_pwd'];
        if(empty($safe_pwd)){
            return res()->fail('交易密码不能为空');
        }
        $usersModel = new \app\api\model\Users();
        $u_info = $usersModel->find($uid);
        if(empty($u_info['safe_password'])){
            return res()->fail('请到账户中心设置交易密码');
        }
        // 校验交易密码
        if (!passwordVerify($safe_pwd, $u_info['safe_password'])) {
            return res()->fail('交易密码不正确');
        }
        unset($data['id']);
        unset($data['safe_pwd']);
        $re = $this->model->where(['uid'=>$uid, 'id'=>$id])->save($data);
        if (!$re) {
            return res()->fail('修改提现信息失败');
        }
        return res()->success(null, '修改提现信息成功');
    }

    public function delBank($uid, $id,$safe_pwd)
    {
        if(empty($safe_pwd)){
            return res()->fail('交易密码不能为空');
        }
        $usersModel = new \app\api\model\Users();
        $u_info = $usersModel->find($uid);
        if(empty($u_info['safe_password'])){
            return res()->fail('请到账户中心设置交易密码');
        }
        // 校验交易密码
        if (!passwordVerify($safe_pwd, $u_info['safe_password'])) {
            return res()->fail('交易密码不正确');
        }
        $t_where = [
            ['uid', '=', $uid],
            ['id', '=', $id]
        ];
        $t_info = $this->model->where($t_where)->find();
        if (!$t_info) {
            return res()->fail('提现信息不存在');
        }
        // 结算卡不支持删除（删除后无法再次添加，且换卡应走「更换」）
        if ((int)$t_info['pay_type'] === HuifuGate::PAY_TYPE) {
            return res()->fail('收款银行卡不支持删除，如需更换请在提现页面操作');
        }
        $re = $this->model->where(['uid'=>$uid, 'id'=>$id])->save(['del_time'=>msectime()]);
        if (!$re) {
            throw new AppException('删除提现信息失败');
        }
        return res()->success(null, '删除提现信息成功');
    }

    /**
     * 提现方式列表
     *
     * pay_type=6（银行卡快速到账）是否下发由通道开关 + 灰度决定：
     * 关闭时字典里虽有 6，也必须在这里剔除，否则前端仍会展示入口。
     */
    public function getPayType(int $uid = 0){
        $arrConfig = arrConfig()->getParams(['withdraw_type']);
        $withdraw_type = $arrConfig['withdraw_type'];
        if (array_key_exists(HuifuGate::PAY_TYPE, $withdraw_type)
            && !HuifuGate::enabled($uid)) {
            unset($withdraw_type[HuifuGate::PAY_TYPE]);
        }
        return res()->success($withdraw_type);
    }
}