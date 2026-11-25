<?php


namespace app\common\service;


use app\common\exceptions\AppException;
use app\common\model\Stores;
use app\common\service\UserCacheService;
use app\common\model\system\SystemCoin;
use app\common\model\user\UserAccount;
use app\common\model\user\UserDistributor;
use app\common\model\user\UserRelation;
use app\common\model\user\UserTotal;
use app\common\model\Users;
use support\Log;
use think\facade\Db;
use Webman\RedisQueue\Redis;

class RegisterService
{
    protected int $code = 0;
    protected string|null $msg = null;
    protected $data = null;

    protected $model; //用户表模型

    protected string $first; //编号前缀
    protected string $user_name = ''; //编号
    protected string|null $mobile = null;
    protected string $orange_key = '';
    protected string $mobile_area;
    protected string|null $email = null;
    protected int $referral_id = 0;
    protected string|null $referral_name = null;
    protected int|null $dai = null;
    protected string|null $re_path = null;
    protected float $max_site_amount = 0;

    public function __construct($_first = 'U')
    {
        $this->first = $_first;
        $this->model = new Users();
    }

    /**
     * 写入用户编号
     * @param string $_username
     * @return $this
     */
    public function uCode(string $_username)
    {
        if ($_username) {
            //验证编号唯一
            $has = $this->model->where('username', $_username)->count();
            if ($has) {
                //编号已存在
                $this->code = -1;
                $this->msg = '编号已存在';
                return $this; // 保持链式调用，但状态已设置为错误
            }
            $this->user_name = $_username;
        }
        return $this;
    }

    /**
     * 写入手机号
     * @param string $_mobile
     * @param string $_mobile_area /手机国家区号(默认+86)
     * @return $this
     */
    public function uMobile(string $_mobile, string $_mobile_area = '+86')
    {
        if ($_mobile) {
            //验证手机号唯一
            $has = $this->model->where('mobile', $_mobile)->count();
            if ($has) {
                //手机号已存在
                $this->code = -1;
                $this->msg = '手机号已存在';
            } else {
                $this->mobile = $_mobile;
                $this->mobile_area = $_mobile_area;
            }
        }
        return $this;
    }

    /**
     * 写入邮箱
     * @param string $_email
     * @return $this
     */
    public function uEmail(string $_email)
    {
        if ($_email) {
            //验证邮箱号唯一
            $has = $this->model->where('email', $_email)->count();
            if ($has) {
                //邮箱号已存在
                $this->code = -1;
                $this->msg = '邮箱号已存在';
            } else {
                $this->email = $_email;
            }
        }
        return $this;
    }

    /**
     * 邀请码
     * 邀请人资格（2026-09 产品确认，C4）：
     *   ① 正式分销员/老板：level_v>=1 且 is_distributor=1（原口径不变）；
     *   ② 0 元分销员：is_zero_distributor=1 且已签署协议（user_distributor.zero_signed=1）。
     * @param $_invite_code /邀请码
     * @return $this
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function invCode(string $_invite_code)
    {
        if ($_invite_code) {
            //邀请码是否可用（先按邀请码取人，再按身份资格判定；资格收口于 isEligibleInviter）
            $candidate = $this->model->with('relation')->where('orange_key', $_invite_code)->find();
            $eligible = $candidate ? UserDistributor::isEligibleInviter($candidate) : false;
            $info = $eligible ? $candidate : null;
            if (!$info) {
                //邀请码不可用
                $this->code = -1;
                $this->msg = '邀请码不可用';
            } else {
                $this->referral_id = $info['id'];
                $this->referral_name = $info['username'];
                $this->dai = $info['dai'];
                $this->re_path = $info['re_path'];
                $this->max_site_amount = $info['max_site_amount'];
            }
        }
        return $this;
    }

    /**
     * 0 元分销员身份落地（绑定有效邀请人成功时调用，2026-09 产品确认 C1/C3/C4）
     *
     * 三件套（须在调用方事务内执行，保证「绑定即 0 元、即入市场 4、即有入驻记录」原子性）：
     *   ① users.is_zero_distributor=1（仅未升级态 level_v=0 且非正式分销员，防误标）；
     *   ② user_relation.mark_area=4（仅未入市场 mark_area=0 时写入，防覆盖已落位市场）；
     *   ③ user_distributor 记录预创建（幂等，承载协议签署与购礼包后的状态流转）。
     *
     * 对已升级用户（level_v>0，如购礼包落位/后台设级）不执行任何 0 元标记（跳过并返回 true），
     * 其绑定关系由调用方正常处理。
     *
     * @param int $uid
     * @return bool
     */
    private function applyZeroDistributor(int $uid): bool
    {
        if ($uid <= 0) {
            return false;
        }
        $user = (new Users())->where('id', $uid)->whereNull('del_time')
            ->field('level_v,is_distributor,is_zero_distributor')->find();
        if (empty($user)) {
            return false;
        }
        if ((int)($user['level_v'] ?? 0) > 0 || (int)($user['is_distributor'] ?? 0) === 1) {
            // 已升级/已是正式分销员：不标记 0 元身份，也不改其市场归属
            return true;
        }

        // ① 身份标记（幂等；仅未升级态）
        if ((int)($user['is_zero_distributor'] ?? 0) !== 1) {
            (new Users())->where('id', $uid)->where('level_v', 0)->save([
                'is_zero_distributor' => 1,
            ]);
        }

        // ② 市场 4（仅未入市场时写入；已是 1/2/3 的异常态不覆盖）
        (new UserRelation())->where('uid', $uid)->where('mark_area', 0)->save([
            'mark_area' => 4,
        ]);

        // ③ 入驻记录预创建（幂等）
        return UserDistributor::ensureZeroApply($uid);
    }

    /**
     * 提交注册
     * @param $_password /登录密码
     * @param string|null $_safe_password /安全密码(可为空)
     * @param array|null $other
     * @return CHttpResponse
     */
    public function put(string $_password, ?string $_safe_password = null, ?array $other = null)
    {
        if ($this->code != 0) {
            return res()->fail($this->msg, $this->code);
        }
        if (!$this->user_name) {
            $res = $this->createName();
            if(!$res){
                return res()->fail('创建用户名失败', -1);
            }
        }
        $username = $this->user_name;
        $res = $this->createOrangeKey();
        if(!$res){
            return res()->fail('创建邀请码失败', -1);
        }
        $orangeKey = $this->orange_key;
        $data = [];
        $data['first'] = $this->first;
        $data['username'] = $username;
        $data['nick_name'] = 'ykid_'. randomString(7, 2);
        if (!empty($this->mobile)) {
            $data['mobile'] = $this->mobile;
            $data['mobile_area'] = $this->mobile_area;
        }
        if (!empty($this->email)) {
            $data['email'] = $this->email;
        }
        $data['password'] = passwordHash($_password);
        if ($_safe_password) {
            $data['safe_password'] = passwordHash($_safe_password);
        }
        $data['orange_key'] = $orangeKey;
        $data['create_time'] = msectime();

        // IM 注册默认不开通
        // 8月4日更改默认不开启IM
        if (!empty(config('im.hichat.app_id'))) {
            $data['im_status'] = 0;
        }

        //Other
        if($other){
            if(!empty($other['store_id'])){
                //判断所属店铺id
                $stModel = new Stores();
                if(!$stModel->checkStoreId($other['store_id'])){
                    return res()->fail('所属门店不可用', -1);
                }
                $data['store_id'] = $other['store_id'];
            }
        }

        $r_data = [];
        $r_data['username'] = $username;
        $r_data['referral_id'] = $this->referral_id;
        $r_data['referral_name'] = $this->referral_name;
        $r_data['dai'] = 1;
        $r_data['re_path'] = ',';
        if ($this->referral_id > 0) {
            $r_data['re_path'] = $this->re_path . $this->referral_id . ',';
            $r_data['dai'] = $this->dai + 1;
        }

        $reModel = new UserRelation();
        $accountModel = new UserAccount();
        $totalModel = new UserTotal();
        //事务操作
        $uid = 0;
        try {
            Db::transaction(function () use ($data, $reModel, $accountModel, $totalModel, $r_data, $username, &$uid) {
                $uid = $this->model->insertAuto($data);
                if (!$uid) {
                    throw new AppException('保存用户信息失败');
                }
                //保存推荐关系
                $r_data['uid'] = $uid;
                $res = $reModel->insert($r_data);
                if (!$res) {
                    throw new AppException('保存推荐关系失败');
                }
                if ($this->referral_id > 0) {
                    //自增推荐人数
                    $reData = [
                        're_num' => Db::raw('re_num+1'),
                        're_team_num' => Db::raw('re_team_num+1')
                    ];
                    $re = $reModel->where('uid', $this->referral_id)->save($reData);
                    if (!$re) {
                        throw new AppException('自增推荐人数和团队人数失败');
                    }
                    if ($this->re_path != ',') {
                        $ruids = explode(',', (string)($this->re_path ?? ''));
                        $reData = [
                            're_team_num' => Db::raw('re_team_num+1')
                        ];
                        $re = $reModel->where('uid', 'in', $ruids)->save($reData);
                        if (!$re) {
                            throw new AppException('自增团队人数失败');
                        }
                    }
                    // 0 元分销员身份落地（绑定有效邀请人即自动成为，C1/C3/C4 已确认）
                    if (!$this->applyZeroDistributor($uid)) {
                        throw new AppException('写入0元分销员身份失败');
                    }
                }

                //创建用户账户
                $coin_arr = (new SystemCoin())->where('status', 1)->order(['id' => 'asc'])->column('id');
                if ($coin_arr) {
                    $listArr = [];
                    foreach ($coin_arr as $coin_id) {
                        $cData = array();
                        $cData['uid'] = $uid;
                        $cData['coin_id'] = $coin_id;
                        $cData['create_time'] = msectime();
                        $listArr[] = $cData;
                    }
                    $re = $accountModel->insertAll($listArr);
                    if (!$re) {
                        throw new AppException('创建账户失败');
                    }
                }
                //创建统计账户
                $t_data = [];
                $t_data['uid'] = $uid;
                $t_data['username'] = $username;
                $t_data['create_time'] = msectime();
                $re = $totalModel->insert($t_data);
                if (!$re) {
                    throw new AppException('创建统计账户失败');
                }
            });
        } catch (\Throwable $ex){
            setErrLog('注册失败', $ex);
            return res()->fail('注册失败', -1);
        }
        $result['uid'] = $uid;
        $result['username'] = $username;
        // 0 元分销员标记（绑定有效邀请人即自动成为；前端据此展示签署/分销中心引导）
        $result['is_zero_distributor'] = (int)(new Users())->where('id', $uid)->value('is_zero_distributor');

        // 注册成功后异步同步资料至 IM（HiChat）。
        // 仅当 IM 已配置时投递，投递失败仅记日志，绝不回滚或影响注册响应。
        if (!empty(config('im.hichat.app_id'))) {
            try {
                $profile = [
                    'user_id' => (string)$uid,
                    'nickname' => $data['nick_name'],
                    'version' => (int)(microtime(true) * 1000),
                ];
                // 注册时若已采集手机号，一并同步至 IM 系统的 phone 字段
                if (!empty($data['mobile'])) {
                    $profile['phone'] = (string)$data['mobile'];
                }
                Redis::send('im-profile-queue', $profile);
            } catch (\Throwable $e) {
                Log::warning('注册后 IM 资料同步投递失败', [
                    'user_id' => $uid,
                    'error'   => $e->getMessage(),
                ]);
            }
        }

        // 注册成功后写入用户注册缓存（虚拟用户/真实用户共用，用于最新注册用户列表与累计总用户数）
        try {
            $headImg = (new UserCacheService())->getRandomAvatar();
            (new UserCacheService())->pushUserToCache($username, $data['nick_name'], $headImg);
        } catch (\Throwable $e) {
            Log::warning('注册后写入用户缓存失败', [
                'username' => $username,
                'error'    => $e->getMessage(),
            ]);
        }

        return res()->success($result, '注册成功');
    }

    /**
     * 创建用户名
     * @return bool
     */
    private function createName(): bool
    {
        $end = 0;
        while (true) {
            try {
                $name = randomCode($this->first, 7);
                $has = $this->model->where('username', $name)->count();
                if ($has == 0) { //可用
                    $this->user_name = $name;
                    break;
                }
            } catch (\Exception $ex) {
                setErrLog('createName_创建用户编号异常', $ex);
                return false;
            }
            if ($end > 100) {
                setErrLog('createName_创建用户编号失败');
                return false;
            }
            $end++;
        }
        return true;
    }

    /**
     * 创建邀请码
     * @return bool
     */
    private function createOrangeKey(): bool
    {
        $end = 0;
        while (true) {
            try {
                $newKey = randomString(8);
                $has = $this->model->where('orange_key', $newKey)->count();
                if ($has == 0) { //可用
                    $this->orange_key = $newKey;
                    break;
                }
            } catch (\Exception $ex) {
                setErrLog('createOrangeKey_创建邀请码异常', $ex);
                return false;
            }
            if ($end > 100) {
                setErrLog('createOrangeKey_创建用户编号失败');
                return false;
            }
            $end++;
        }
        return true;
    }

    /**
     * 绑定用户推荐关系
     * @param $uid /用户id
     * @param bool $isAdmin /是否管理员操作
     * @return CHttpResponse
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function bind(int $uid, bool $isAdmin = false)
    {
        $info = $this->model->with(['relation', 'total'])->find($uid);
        if (!$info) {
            //用户不存在
            return res()->fail('用户不存在');
        }
        // 校验：分销员不可更换邀请人（双重保障，接口层已校验）
        if ($info['is_distributor'] == 1) {
            return res()->fail('您已是分销员，无法更换邀请人');
        }
        if (!$isAdmin) { //判断是否已绑定过
            if ($info['referral_id'] > 0) {
                return res()->fail('已绑定邀请人，不能重复绑定');
            }
        }
        if ($this->code == -1 || $this->referral_id == 0) {
            //推荐人不存在
            return res()->fail('邀请码不可用');
        }
        if ($this->referral_id == $uid) {
            //邀请人不能是自己
            return res()->fail('邀请人不能是自己');
        }
        $active = $info['active'];
        $re_team_amount = $info['re_team_amount'];//用户推荐关系团队业绩
        $self_amount = $info['self_amount'];//个人业绩
        $re_team_num = $info['re_team_num'];
        $re_act_team_num = $info['re_act_team_num'];
        $whole_team_amount = add($re_team_amount, $self_amount);//用户整个团队业绩【含自己】
        $old_reid = $info['referral_id'];
        $old_path = $info['re_path'];
        $old_dai = $info['dai'];
        $re_num = $info['re_num'];

        $referral_id = $this->referral_id;
        $referral_name = $this->referral_name;
        $dai = $this->dai + 1;
        $re_path = $this->re_path . $this->referral_id . ',';
        $max_site_amount = $this->max_site_amount;
        $is_max = $whole_team_amount > $max_site_amount ? 1 : 0;

        $ur_data = [];
        $ur_data['referral_id'] = $referral_id;
        $ur_data['referral_name'] = $referral_name;
        $ur_data['re_path'] = $re_path;
        $ur_data['dai'] = $dai;
        $ur_data['is_max'] = $is_max;

        $rr_data = [];
        $rr_data['re_num'] = Db::raw('re_num+1');
        if ($active == 1) {
            $rr_data['re_act_num'] = Db::raw('re_act_num+1');
        }
        if ($is_max == 1) {
            $rr_data['max_site_uid'] = $uid;
            $rr_data['max_site_amount'] = $re_team_amount;//用户的团队业绩
        }

        $pr_data = [];
        $pr_data['re_team_num'] = Db::raw('re_team_num+' . ($re_team_num + 1));//$re_team_num+1 = 用户团队+自身
        if ($active == 1) {
            $re_act_team_num = $re_act_team_num + 1;
        }
        $pr_data['re_act_team_num'] = Db::raw('re_act_team_num+' . $re_act_team_num);//$re_team_num+1 = 用户团队有效+自身有效

        $prt_data = [];
        $prt_data['re_team_amount'] = Db::raw('re_team_amount+' . $whole_team_amount);

        $old_rr_data = [];
        $old_rr_data['re_num'] = Db::raw('re_num-1');
        if ($active == 1) {
            $old_rr_data['re_act_num'] = Db::raw('re_act_num-1');
        }
        if ($is_max == 1) {
            $old_rr_data['max_site_uid'] = 0;
            $old_rr_data['max_site_amount'] = Db::raw('max_site_amount-'.$re_team_amount);//用户的团队业绩
        }
        $old_rt_data = [
            're_amount' => Db::raw('re_amount-' . $self_amount)
        ];

        $old_pr_data = [];
        $old_pr_data['re_team_num'] = Db::raw('re_team_num-' . ($re_team_num + 1));//$re_team_num+1 = 用户团队+自身
        if ($active == 1) {
            $re_act_team_num = $re_act_team_num + 1;
        }
        $old_pr_data['re_act_team_num'] = Db::raw('re_act_team_num-' . $re_act_team_num);//$re_team_num+1 = 用户团队有效+自身有效

        $old_prt_data = [];
        $old_prt_data['re_team_amount'] = Db::raw('re_team_amount-' . $whole_team_amount);

        $relationModel = new UserRelation();
        $totalModel = new UserTotal();
        try {
            Db::transaction(function () use ($uid, $referral_id, $ur_data, $rr_data, $self_amount, $relationModel, $totalModel, $pr_data, $prt_data, $whole_team_amount, $old_reid, $old_rr_data, $old_rt_data, $old_path, $old_pr_data, $old_prt_data, $re_num, $dai, $old_dai, $re_path) {
                // 更新用户推荐关系
                $re = $relationModel->where('uid', $uid)->save($ur_data);
                if (!$re) {
                    throw new AppException('更新推荐关系异常');
                }
                // 0 元分销员身份落地（补绑邀请人成功即自动成为；已升级用户自动跳过，C1/C3/C4 已确认）
                if (!$this->applyZeroDistributor($uid)) {
                    throw new AppException('写入0元分销员身份失败');
                }
                #region 推荐人
                $re = $relationModel->where('uid', $referral_id)->save($rr_data);
                if (!$re) {
                    throw new AppException('编辑推荐人失败');
                }
                if ($self_amount > 0) {
                    $rt_data = [
                        're_amount' => Db::raw('re_amount+' . $self_amount)
                    ];
                    $re = $totalModel->where('uid', $referral_id)->save($rt_data);
                    if (!$re) {
                        throw new AppException('编辑推荐人直推业绩失败');
                    }
                }
                $re = $relationModel->where('uid', 'in', trim($re_path, ','))->save($pr_data);
                if (!$re) {
                    throw new AppException('推荐路径修改失败');
                }
                if ($whole_team_amount > 0) {
                    $re = $totalModel->where('uid', 'in', trim($re_path, ','))->save($prt_data);
                    if (!$re) {
                        throw new AppException('修改推荐路径推荐团队业绩失败');
                    }
                }
                //对旧推荐关系的数据处理
                if($old_reid > 0){
                    #region 推荐人
                    $re = $relationModel->where('uid', $old_reid)->save($old_rr_data);
                    if (!$re) {
                        throw new AppException('编辑旧推荐人失败');
                    }
                    if ($self_amount > 0) {
                        $re = $totalModel->where('uid', $old_reid)->save($old_rt_data);
                        if (!$re) {
                            throw new AppException('编辑推荐人直推业绩失败');
                        }
                    }
                    $re = $relationModel->where('uid', 'in', explode(',', trim($old_path, ',')))->save($old_pr_data);
                    if (!$re) {
                        throw new AppException('推荐路径修改失败');
                    }
                    if ($whole_team_amount > 0) {
                        $re = $totalModel->where('uid', 'in', explode(',', trim($old_path, ',')))->save($old_prt_data);
                        if (!$re) {
                            throw new AppException('修改推荐路径推荐团队业绩失败');
                        }
                    }
                    //批量替换用户下级新推荐关系
                    if($re_num > 0){
                        $diff_dai = sub($dai, $old_dai, 0); // 代数差
                        $old_re_path = $old_path . $uid . ',';
                        $new_re_path = $re_path . $uid . ',';//用户绑定路径
                        $c_data     = [
                            'dai'     => Db::raw('dai + ?', [$diff_dai]),
                            're_path' => Db::raw('replace(re_path, ?, ?)', [$old_re_path, $new_re_path])
                        ];
                        $re = $relationModel->where('re_path', 'like', '%,' . $uid . ',%')->save($c_data);
                        if(!$re){
                            throw new AppException('更新用户下级新推荐关系失败');
                        }
                    }
                }
            });
        } catch (\Throwable $ex){
            setErrLog('绑定推荐关系', $ex);
            return res()->fail('绑定邀请人失败');
        }
        $isZero = (int)(new Users())->where('id', $uid)->value('is_zero_distributor');
        return res()->success(['is_zero_distributor' => $isZero], '绑定邀请人成功');
    }
}