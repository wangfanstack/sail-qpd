<?php

namespace app\api\service;

use app\api\model\Shop;
use app\api\model\user\UserNode;
use app\api\model\user\UserRelation;
use app\common\utils\AccountHelper;
use app\api\model\Users;
use app\common\model\distributor\DistributorUnlockWhitelist;
use app\common\model\user\UserDistributor;
use app\common\service\distributor\FundsGateService;
use app\common\service\SMSService;
use app\common\service\UserCacheService;
use support\Log;

class UsersService
{
    public function getUsersInfo($uid){
        try{
            $userModel = new Users();
            $u_info = $userModel->find($uid);
            if($u_info) {
                // 转为数组处理，避免将 getFilesAttr 返回的数组赋回 Model 对象后，
                // think-orm v4 的 readTransform 对 string 字段强制 (string) 触发 Array to string conversion
                $u_info = $u_info->toArray();
                $arrConfig = arrConfig()->getParams(['user_level', 'agent_level']);
                $user_level = $arrConfig['user_level'];
                $agent_Name = $arrConfig['agent_level'];
                $level = max($u_info['level'], $u_info['level_v']);
                unset($u_info['level_v']);
                // 0元分销员级别直接显示为分销员
                if($level == 0 && $u_info['is_zero_distributor'] == 1){
                    $level = 1;
                }
                $u_info['level'] = $level;
                $u_info['level_name'] = $user_level[$level] ?? '';
                $u_info['agent_name'] = $agent_Name[$u_info['agent_level']] ?? '';
                $userRelation = new UserRelation();
                //推荐关系
                $u_r_info = $userRelation->getRelationInfo($uid);
                if(!empty($u_r_info)){
                    $u_info['referral_name'] = $u_r_info['referral_name'];
                }
                $userNode = new UserNode();
                //节点关系
                $u_f_info = $userNode->getUserNodeInfo($uid);
                if(!empty($u_f_info)){
                    $u_info['father_name']   = $u_f_info['father_name'];
                }
                $u_info['safe_password_status'] = $u_info['safe_password'] ? 1 : 0;
                $shop_re = (new Shop())->where(['uid'=>$uid])->field('status')->order(['id'=>'desc'])->find();
                $u_info['shop_join_status'] = $shop_re['status'] ?? '';
                //分销员入驻状态
                $distributor = (new UserDistributor())->where('uid', $uid)->find();
                $u_info['distributor_status'] = $distributor['status'] ?? UserDistributor::STATUS_NONE;
                $u_info['distributor_status_name'] = UserDistributor::STATUS_MAP[$u_info['distributor_status']] ?? '';
                $u_info['is_distributor'] = $u_info['is_distributor'] ?? 0;
                // 0 元分销员身份与签署态（方案 §6.3）：「签署完成」= 真实签署 / 协议豁免 / 白名单跳过签署
                //（2026-10-23）；前端据此展示签署引导与分销中心入口
                $u_info['is_zero_distributor'] = (int)($u_info['is_zero_distributor'] ?? 0);
                // 免签口径（2026-10-23）：真实签署 / 后台协议豁免 / 白名单跳过签署，均视为已签署
                $zeroSignSatisfied = !empty($distributor) && UserDistributor::isZeroSignSatisfiedByRecord(
                    $distributor->toArray(),
                    DistributorUnlockWhitelist::getSkipSteps((int)$uid)
                );
                // 对外统一输出「已签署」态：后台豁免 / 白名单跳过签署同样返回 1（2026-10-28 确认）
                $u_info['zero_signed'] = $zeroSignSatisfied ? 1 : 0;
                // 不能用 $level 判断「0 元未购礼包」：上方已把该人群的展示级别改写为 1（条件恒假）。
                // 改用「待签署」入驻状态判断（0 元未购礼包恒停在 status=1）。
                if ($u_info['is_zero_distributor'] === 1
                    && (int)$u_info['distributor_status'] === UserDistributor::STATUS_WAIT_SIGN) {
                    $u_info['distributor_status_name'] = $zeroSignSatisfied
                        ? '0元已签署(待购礼包)'
                        : '0元待签署';
                }
                // 资金操作准入（2026-10-16，方案 D5）：升级中的 0 元分销员不允许提现/转账，
                // 前端据此置灰对应入口。注意：须由服务内部按原始 level_v 判定，
                // 不可复用上方已被改写的展示 level（0 元未购礼包展示级别被置为 1）。
                $fundsBlockReasons = FundsGateService::operationBlockReasons((int)$uid);
                $u_info['can_withdraw'] = $fundsBlockReasons['withdraw'] === '';
                $u_info['withdraw_block_reason'] = $fundsBlockReasons['withdraw'];
                $u_info['can_transfer'] = $fundsBlockReasons['transfer'] === '';
                $u_info['transfer_block_reason'] = $fundsBlockReasons['transfer'];
                //用户头像处理
                if(!empty($u_info['head_img'])){
                    $u_info['head_img'] = getFilesAttr($u_info['head_img']);
                }
                unset($u_info['update_time']);
                unset($u_info['safe_password']);
                unset($u_info['password']);
                unset($u_info['del_time']);
                unset($u_info['shop_join_status']);
                $data['info'] = $u_info;
                return res()->success($data,'成功');
            }else{
                return res()->fail('用户不存在');
            }
        }catch (\Exception $ex){
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    public static function userEdit($uid, $data){
        try {
            $head_img = $data['head_img'] ?? '';
            $nick_name = $data['nick_name'] ?? '';
            $mobile = $data['mobile'] ?? '';
            $code = $data['code'] ?? '';
            $userModel = new Users();
            $u_info = $userModel->find($uid);
            if(!$u_info){
                return res()->fail('用户不存在');
            }
            // 增量检测：仅提交与旧值不同的字段，避免全量冗余更新
            $data = [];
            if (!empty($head_img) && $head_img !== ($u_info['head_img'] ?? '')) {
                $data['head_img'] = $head_img;
            }
            if (!empty($nick_name) && $nick_name !== ($u_info['nick_name'] ?? '')) {
                $data['nick_name'] = $nick_name;
            }
            // 邮箱注册用户补填手机号：需手机验证码校验；仅当原 mobile 为空时允许；已存在则不可修改
            if ($mobile !== '') {
                if (!AccountHelper::isMobile($mobile)) {
                    return res()->fail('手机号格式不正确');
                }
                if (!empty($u_info['mobile'])) {
                    return res()->fail('手机号已存在，不可修改');
                }
                if ($code === '') {
                    return res()->fail('请先获取并输入手机验证码');
                }
                $checkCode = mobileSms($mobile)->checkCode($code);
                if ($checkCode->getCode() != 0) {
                    return res()->fail($checkCode->getMsg());
                }
                $exist = $userModel->where('mobile', $mobile)->where('id', '<>', $u_info['id'])->find();
                if ($exist) {
                    return res()->fail('该手机号已被他人使用');
                }
                $data['mobile'] = $mobile;
            }
            if (empty($data)) {
                return res()->fail('未做修改');
            }
            $re = $userModel->where(['id'=>$u_info['id']])->save($data);
            if ($re) {
                // 本地更新成功后异步同步 IM 资料，不阻塞主流程
                self::dispatchImProfileSync($uid, $u_info, $data);

                // 同步刷新注册缓存中的昵称/头像（仅推送实际发生变更的字段）
                try {
                    $nickChanged = isset($data['nick_name']) ? (string)$data['nick_name'] : null;
                    $headChanged = isset($data['head_img']) ? (string)$data['head_img'] : null;
                    (new UserCacheService())->refreshUserProfile(
                        (string)($u_info['username'] ?? ''),
                        $nickChanged,
                        $headChanged
                    );
                } catch (\Throwable $e) {
                    Log::warning('用户资料更新后同步注册缓存失败', [
                        'uid'   => $uid,
                        'error' => $e->getMessage(),
                    ]);
                }

                return res()->success('成功');
            }
            return res()->fail('未做修改');
        }catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 派发 IM 资料变更同步队列（无感、零中断）
     *
     * 仅当用户已开通 IM（im_status=1）且头像/昵称发生实际变更时，
     * 将增量字段投递至 redis 队列，由 ProfileSyncQueue 异步调用 HiChat 同步接口。
     * 派发失败仅记录日志，绝不影响用户资料修改主流程。
     *
     * @param int   $uid     用户 ID
     * @param mixed $u_info  修改前的用户信息
     * @param array $changed 实际发生变更的字段集（head_img / nick_name）
     */
    protected static function dispatchImProfileSync($uid, $u_info, array $changed): void
    {
        try {
            if ((int)($u_info['im_status'] ?? 0) !== 1) {
                return;
            }
            $payload = [
                'user_id' => (string)$uid,
                // 毫秒级时间戳作为单调递增 version，实现幂等与防乱序覆盖
                'version' => intval(microtime(true) * 1000),
            ];
            if (isset($changed['nick_name'])) {
                $payload['nickname'] = $changed['nick_name'];
            }
            if (isset($changed['head_img'])) {
                // head_img 为文件标识，转为完整 URL 后下发，使队列消息自包含
                $avatarUrl = '';
                try {
                    $fileInfo = getFilesAttr($changed['head_img']);
                    $avatarUrl = $fileInfo['url'] ?? '';
                } catch (\Throwable $e) {
                    $avatarUrl = $changed['head_img'];
                }
                if ($avatarUrl !== '') {
                    $payload['avatar_url'] = $avatarUrl;
                }
            }
            if (!isset($payload['nickname']) && !isset($payload['avatar_url'])) {
                return;
            }
            \Webman\RedisQueue\Redis::send('im-profile-queue', $payload);
        } catch (\Throwable $e) {
            // 队列派发失败不影响主流程，仅记录日志
            Log::warning('IM资料同步队列派发失败', [
                'uid'   => $uid,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function setSavePassword($uid, $newPwd, $oldPwd , $type, $code){
        try {
            if($type && !in_array($type,['mobile','email'])){
                return res()->fail('参数不正确');
            }
            if($newPwd == ''){
                return res()->fail('新密码未输入');
            }
            //校验格式
            $chars = "/^[0-9]{6}$/";
            if (!preg_match($chars, $newPwd)) {
                return res()->fail('新安全密码要求6位纯数字');
            }
            $userModel = new Users();
            $u_info = $userModel->find($uid);
            if($u_info) {
                if(!empty($u_info['safe_password'])) {
                    if($type != '' && $code != ''){
                        if ($oldPwd == $newPwd){
                            return res()->fail('新旧密码不能相同');
                        }
                        //验证码 验证
                        if($type == 'mobile'){
                            $smsService = new SMSService($u_info['mobile']);
                            $checkCode = $smsService->checkCode($code);//验证 短信 验证码
                            if ($checkCode->getCode() != 0){
                                return $checkCode;
                            }
                        }else if($type == 'email'){
                            if (empty($u_info['email'])) {
                                return res()->fail('该账号未绑定邮箱');
                            }
                            $emailService = new \app\common\service\EmailService($u_info['email']);
                            /** @var \app\common\service\CHttpResponse $checkCode res() 实际返回 CHttpResponse，与 UsersController 保持一致 */
                            $checkCode = $emailService->checkCode($code);
                            if ($checkCode->getCode() != 0){
                                return $checkCode;
                            }
                        }
                        $msg = '修改成功';
                    }else{
                        //旧密码 验证
                        if ($oldPwd == '') {
                            return res()->fail('旧安全密码未输入');
                        } elseif ($oldPwd == $newPwd){
                            return res()->fail('新旧密码不能相同');
                        } else { //验证旧密码并修改
                            $result = passwordVerify($oldPwd,$u_info['safe_password']);
                            if (!$result) {
                                return res()->fail('旧安全密码输入不正确');
                            }
                            $msg = '修改成功';
                        }
                    }
                }else{
                    $msg = '设置成功';
                }
                $safe_password = passwordHash($newPwd);
                $data = [];
                $data['safe_password'] = $safe_password;
                $userModel->where(['id'=>$u_info['id']])->save($data);
                return res()->success($msg);
            }
            return res()->fail('用户不存在');
        }catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }


    public function editPassword($uid, $oldPwd, $newPwd, $apiTokenService,$request)
    {
        try {
            //登录后 可使用旧密码直接修改
            //旧密码验证
            if($oldPwd == ''){
                return res()->fail('旧密码未输入');
            }
            $userModel = new Users();
            $u_info = $userModel->find($uid);
            if(empty($u_info)){
                return res()->fail('用户不存在');
            }
            // 校验密码
            if(empty($u_info['password'])){
                return res()->fail('登录密码未设置');
            }
            if (!passwordVerify($oldPwd, $u_info['password'])) {
                return res()->fail('旧密码输入不正确');
            }
            if ($oldPwd == $newPwd){
                return res()->fail('新旧密码不能相同');
            }
            // 加密
            $password = passwordHash($newPwd);
            // 更新密码
            $data = [];
            $data['password'] = $password;
            $ret = $userModel->where(['id'=>$u_info['id']])->save($data);
            if ($ret) {
                $apiService = new ApiService();
                $apiService->logout($apiTokenService->getRequestToken($request));//强退在线用户
                $msg = '修改成功';
                return res()->success($msg);
            }else{
                return res()->fail('修改失败');
            }
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    public function forgetPassword($account, $newPwd, $code, $apiTokenService,$request)
    {
        try {
            //未登录 使用验证码修改
            //免鉴权验证
            if($account == ''){
                return res()->fail('账号为空');
            }
            // 自动判断账号类型：手机号或邮箱
            $type = \app\common\utils\AccountHelper::detectType($account);
            if($type == \app\common\utils\AccountHelper::TYPE_UNKNOWN){
                return res()->fail('账号格式不正确，请输入手机号或邮箱');
            }
            //验证验证码
            if($type == 'mobile'){
                if($code == ''){
                    return res()->fail('手机验证码未输入');
                }
                $where = [
                    ['username|mobile|email', '=', $account],
                    ['status', '=', 1]
                ];
                $userModel = new Users();
                $u_info = $userModel->where($where)->find();
                if(empty($u_info)){
                    return res()->fail('用户不存在');
                }
                $smsService = new SMSService($u_info['mobile']);
                $checkCode = $smsService->checkCode($code);//验证 短信 验证码
                if ($checkCode->getCode() != 0){
                    return $checkCode;
                }
                // 加密
                $password = passwordHash($newPwd);
                // 更新密码
                $data = [];
                $data['password'] = $password;
                $ret = $userModel->where(['id'=>$u_info['id']])->save($data);
                if ($ret) {
                    $apiService = new ApiService();
                    $apiService->logout($apiTokenService->getRequestToken($request));//强退在线用户
                    $msg = '修改成功';
                    return res()->success($msg);
                }else{
                    return res()->fail('修改失败');
                }
            }else if($type == 'email'){
                if($code == ''){
                    return res()->fail('邮箱验证码未输入');
                }
                $where = [
                    ['username|mobile|email', '=', $account],
                    ['status', '=', 1]
                ];
                $userModel = new Users();
                $u_info = $userModel->where($where)->find();
                if(empty($u_info)){
                    return res()->fail('用户不存在');
                }
                if (empty($u_info['email'])) {
                    return res()->fail('该账号未绑定邮箱');
                }
                $emailService = new \app\common\service\EmailService($u_info['email']);
                /** @var \app\common\service\CHttpResponse $checkCode res() 实际返回 CHttpResponse，与 UsersController 保持一致 */
                $checkCode = $emailService->checkCode($code);
                if ($checkCode->getCode() != 0) {
                    return $checkCode;
                }
                // 加密
                $password = passwordHash($newPwd);
                // 更新密码
                $data = [];
                $data['password'] = $password;
                $ret = $userModel->where(['id'=>$u_info['id']])->save($data);
                if ($ret) {
                    $apiService = new ApiService();
                    $apiService->logout($apiTokenService->getRequestToken($request));//强退在线用户
                    $msg = '修改成功';
                    return res()->success($msg);
                }else{
                    return res()->fail('修改失败');
                }
            }
            return res()->success('未做修改');
        } catch (\Throwable $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    public function getMyTotal($uid)
    {
        $userModel = new Users();
        $where = [
            'id'=> $uid
        ];
        $info = $userModel->withJoin(['relation', 'total'])->where($where)->find();
        if(!$info){
            return [];
        }
        $reData['uid'] = $uid;
        $reData['re_num'] = $info['re_num'];
        $reData['re_act_num'] = $info['re_act_num'];
        $reData['re_team_num'] = $info['re_team_num'];
        $reData['re_act_team_num'] = $info['re_act_team_num'];
        $reData['self_amount'] = floatval($info['self_amount']);
        $reData['re_team_amount'] = floatval($info['re_team_amount']);
        $reData['income'] = floatval($info['income']);
        $reData['wait_income'] = floatval($info['wait_income']);
        $reData['has_bonus_limit'] = floatval($info['has_bonus_limit']); //已累计使用额度
        $reData['bonus_limit'] = floatval($info['bonus_limit']); //奖金额度
        $reData['bonus_limit_surplus'] = floatval(bcsub($info['bonus_limit'], $info['has_bonus_limit'], 2)); //剩余收益额度
        return $reData;
    }

    /**
     * Notes: 我的直推列表（分页）
     * @param $uid
     * @param int $page
     * @param int $limit
     * @return array
     */
    public function getDirect($uid, int $page = 1, int $limit = 10)
    {
        $userModel = new Users();
        $where = [
            'referral_id'=> $uid
        ];
        $list = $userModel->withJoin(['relation', 'total'])->where($where)
            ->orderRaw('FIELD(mark_area, 1,2,3,4,0)')->order('re_team_total', 'desc')
            ->page($page, $limit)->select();
        if(!$list){
            return [];
        }
        // 分销权限判断所需的入驻记录：批量查询直推用户的 user_distributor（避免循环内 N+1）
        $uids = [];
        foreach ($list as $row) {
            $uids[] = (int)$row['id'];
        }
        $distMap = [];
        if ($uids) {
            $distRows = (new UserDistributor())->whereIn('uid', $uids)->whereNull('del_time')
                ->field('uid,status,zero_signed,agreement_exempt')->select();
            foreach ($distRows as $row) {
                $distMap[(int)$row['uid']] = [
                    'status' => (int)$row['status'],
                    'zero_signed' => (int)$row['zero_signed'],
                    'agreement_exempt' => (int)($row['agreement_exempt'] ?? 0),
                ];
            }
        }
        // 白名单跳过签署位掩码（批量查询，避免循环内 N+1）
        $skipMap = [];
        if ($uids) {
            $wlRows = (new DistributorUnlockWhitelist())->whereIn('uid', $uids)
                ->field('uid,skip_steps')->select();
            foreach ($wlRows as $row) {
                $skipMap[(int)$row['uid']] = (int)$row['skip_steps'];
            }
        }
        $userLevel = arrConfig()->getParam('user_level');
        $newList = [];
        foreach ($list as $item){
            // 分销权限判断：仅当用户具备分销权限（即可以分享注册）时，才显示对应级别
            //  ① 已注册正式分销员/老板（user_distributor.status=5；或已具备正式分销员身份
            //     level_v>=1 且 is_distributor=1，含后台人工设级）→ 显示 users.level_v（1 分销员 / 2 老板）；
            //  ② 0 元分销员已签署协议（users.is_zero_distributor=1 且 user_distributor.zero_signed=1）
            //     → 显示 1（分销员，已可分享注册）；
            //  ③ 其它（含 0 元未签署、普通注册会员）→ 0（不具备分销权限，不显示级别）。
            $dist = $distMap[(int)$item['id']] ?? null;
            $isFormal = ($dist && $dist['status'] === UserDistributor::STATUS_REGISTERED)
                || ((int)$item['level_v'] >= 1 && (int)($item['is_distributor'] ?? 0) === 1);
            if ($isFormal) {
                $level = (int)$item['level_v'];
            } elseif ((int)($item['is_zero_distributor'] ?? 0) === 1 && $dist
                && UserDistributor::isZeroSignSatisfiedByRecord($dist, $skipMap[(int)$item['id']] ?? 0)) {
                $level = 1;
            } else {
                $level = 0;
            }
            $iData['uid'] = $item['id'];
            $iData['username'] = $item['username'];
            $iData['nick_name'] = $item['nick_name'];
            $iData['mobile'] = hideStr($item['mobile'] ?? '');
            $iData['head_img'] = getFilesAttr($item['head_img'])['url'];
            $iData['level'] = $level;
            $iData['levelName'] = $userLevel[$level];
            $iData['mark_area'] = $item['mark_area'];
            $iData['re_total'] = floatval($item['total']['re_team_amount']);
            $iData['total'] = floatval($item['total']['re_team_total']);
            $newList[] = $iData;
        }
        $reData['list'] = $newList;
        return $reData;
    }
}