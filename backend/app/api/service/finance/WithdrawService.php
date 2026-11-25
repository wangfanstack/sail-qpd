<?php


namespace app\api\service\finance;

use app\api\model\finance\FinanceWithdraw;
use app\api\model\system\SystemCoin;
use app\api\model\system\SystemConfigWithdraw;
use app\api\model\user\UserBank;
use app\api\model\Users;
use app\common\exceptions\AppException;
use app\common\model\user\UserHuifu;
use app\common\service\huifu\HuifuGate;
use app\common\service\coin\CoinService;
use app\common\service\distributor\FundsGateService;
use app\common\service\EmailService;
use support\Log;
use think\facade\Db;
use Webman\RedisQueue\Redis;

class WithdrawService
{
    /** @var FinanceWithdraw 提现记录模型 */
    protected $model;
    public function __construct()
    {
        $this->model = new FinanceWithdraw();
    }

    /**
     * 提现列表
     * @param $uid
     * @param $start_time
     * @param $end_time
     * @param $page
     * @param $limit
     */
    public function getList($uid,$start_time,$end_time,$page,$limit)
    {
        $where = [
            ['uid', '=', $uid],
        ];
        if (!empty($start_time) && !empty($end_time)) {
            $start_time = strtotime($start_time) * 1000;
            $end_time = strtotime($end_time) * 1000;
            $where[] = ['post_time', 'between', [$start_time, $end_time]];
        }
        // 币种映射：id => [name_cn, places]。
        // column() 在模型实例上经 __call 转发到查询器，静态分析无法推导返回类型，这里显式标注为数组。
        /** @var array<int, array{name_cn: string, places: int}> $coinArr */
        $coinArr = (new SystemCoin())->column('name_cn,places','id');
        // 结果先转数组再遍历：think-orm 的 BaseQuery::select() 泛型标注为 Collection<static>，
        // 经模型 __call 转发后静态分析会把元素误判为 think\db\Query，导致数组下标访问报错。
        $list = $this->model->where($where)->page($page, $limit)->order('post_time desc')->select()->toArray();
        foreach ($list as $key => &$item) {
            // coin_type 对应币种缺失/未配置精度时回退 2 位小数，避免 number_format 收到 null 抛错
            $places = $coinArr[$item['coin_type']]['places'] ?? 2;
            $item['amount'] = number_format($item['amount'] ?? 0, $places, '.', '');
            $item['money'] = number_format($item['money'] ?? 0, $places, '.', '');
            $item['fee'] = number_format($item['fee'] ?? 0, $places, '.', '');
            $item['finish'] = number_format($item['finish'] ?? 0, $places, '.', '');
            $item['pass_time'] = formatTime($item['pass_time']);
            $item['end_time'] = formatTime($item['end_time']);
            $item['post_time'] = formatTime($item['post_time']);
            // 中性状态文案（前端优先用它渲染，避免汇付单显示"待审核/审核通过"）
            $item['status_text'] = $this->userStatusText($item);
        }
        return res()->success($list, '获取成功');
    }

    /**
     * Notes:用户提现功能
     * @param $uid
     * @param $bank_id
     * @param $coin_id
     * @param $amount
     * @param $safe_pwd
     * @return \app\common\service\CHttpResponse
     */
    public function addWithdraw($uid,$bank_id,$coin_id,$amount,$safe_pwd,$client_token = '')
    {
        try {
            if(empty($bank_id)){
                return res()->fail('请选择提现方式');
            }
            if(empty($amount) || $amount < 0){
                return res()->fail('提现金额不能为空');
            }
            if(empty($coin_id)){
                return res()->fail('无效操作');
            }
            if(empty($safe_pwd)){
                return res()->fail('交易密码不能为空');
            }
            $usersModel = new Users();
            $u_info = $usersModel->find($uid);
            if(empty($u_info['safe_password'])){
                return res()->fail('请到账户中心设置交易密码');
            }
            // 校验交易密码
            if (!passwordVerify($safe_pwd, $u_info['safe_password'])) {
                return res()->fail('交易密码不正确');
            }
            // 提现准入（2026-10-16，方案 D1）：仅拦截"升级中"的 0 元分销员
            //（0 元已签、已购礼包落位 level_v>=1 但尚未成为正式分销员）；
            // 0 元未购礼包 / A 清零未注册 / 普通注册会员 / 正式分销员 提现行为不变。
            // 顺序说明：置于交易密码校验之后，先验凭证再判业务规则。
            $withdrawBlockReason = FundsGateService::blockReason((int)$uid, '提现');
            if ($withdrawBlockReason !== '') {
                return res()->fail($withdrawBlockReason);
            }
            // 获取币种参数
            $configModel = new SystemConfigWithdraw();
            $config_info = $configModel->withdrawConfig($coin_id);
            if (empty($config_info)) {
                return res()->fail('无效操作');
            }
            if ($config_info['status'] == 0) {
                //功能未启用
                return res()->fail('功能未启用');
            }

            $where = [
                ['id', '=', $bank_id],
                ['uid', '=', $uid],
            ];
            $bank_info = (new UserBank())->where($where)->find();
            if (empty($bank_info)) {
                return res()->fail('提现银行账号信息不存在');
            }
            $pay_type = $bank_info['pay_type'];

            // ===== 汇付通道（pay_type=6）前置校验，方案 §7.2 =====
            // 说明：用户能否提现只看平台余额，与汇付账户余额无关；
            //       汇付余额不足发生在异步打款阶段，转「待重发」，不在这里拦截。
            $is_huifu = ((int)$pay_type === 6);
            $huifu_cfg = [];
            $client_ip = '';
            $client_token = trim((string)$client_token);
            if ($is_huifu) {
                // ⓪ 账号状态：封禁/冻结账号不可触发真实出款（方案 §7.2 受理校验链）
                if (isset($u_info['status']) && (int)$u_info['status'] !== 1) {
                    return res()->fail('账号状态异常，暂不可提现');
                }
                // ① 通道开关 + 灰度（旧版 APP 直接提交 pay_type=6 也要拦住）
                if (!HuifuGate::enabled((int)$uid)) {
                    return res()->fail('当前提现方式暂不可用');
                }
                // ② 开户/入驻状态
                $hf = (new UserHuifu())->where('uid', $uid)->find();
                if (empty($hf) || (int)$hf['status'] !== 4 || (string)$hf['huifu_id'] === '') {
                    return res()->fail('请先完善收款信息');
                }
                // ③ 卡审核通过 + 取现卡序列号
                if ((int)($bank_info['audit_status'] ?? 0) !== 2 || empty($bank_info['token_no'])) {
                    return res()->fail('收款银行卡正在核对中，请稍后再试');
                }
                // ④ 单卡一致性（显式过滤软删，防止历史脏数据选中旧卡）
                $cardCount = (new UserBank())->where('uid', $uid)->where('pay_type', 6)
                    ->whereNull('del_time')->count();
                if ($cardCount > 1) {
                    return res()->fail('账户信息异常，请联系客服');
                }
                // ⑤ 风控所需：受理时 IP（异步打款时请求上下文已丢失，必须落库）
                $client_ip = (string)request()->getRealIp();
                // ⑥ 幂等令牌：命中直接返回首次受理结果，不重复扣款
                if ($client_token !== '') {
                    $exist = (new FinanceWithdraw())->where('uid', $uid)
                        ->where('client_token', $client_token)->find();
                    if (!empty($exist)) {
                        return res()->success(['withdraw_id' => (int)$exist['id']], '提现申请已受理');
                    }
                }
            }

            $n_time = time();
            $str = '';
            $is_open = 1;//是否可提现 0否 1是
            //如果为周
            if (1 == $config_info['day_type']) {
                $day = explode(',', (string)($config_info['day'] ?? ''));
                //获取今天为周几
                $week = date('N', time());
                if (!in_array($week, $day)) {
                    $weekStr = [];
                    $arr = array_combine(range(1, 7), ['一', '二', '三', '四', '五', '六', '日']);
                    foreach ($arr as $index => $value) {
                        if (in_array($index, $day)) {
                            $weekStr[] = $value;
                        }
                    }
                    $is_open = 0;
                    $str = '周' . implode(",", $weekStr) . '的';
                }
            } else if (2 == $config_info['day_type']) { //如果为月
                $day = explode(',', (string)($config_info['day'] ?? ''));
                $currentDay = date('j', time());
                if (!in_array($currentDay, $day)) {
                    $is_open = 0;
                    $str = '本月' . $config_info['day'] . '号的';
                }
            }
            if ($is_open == 0) {
                //判断是否在当日提现时间
                if (($config_info['start_time'] != '00:00:00' && $config_info['end_time'] != '00:00:00')
                    || ($config_info['start_time'] == '00:00:00' && $config_info['end_time'] != '00:00:00')
                    || ($config_info['start_time'] != '00:00:00' && $config_info['end_time'] == '00:00:00')
                ) {
                    $start = $config_info['start_time'];
                    $end = $config_info['end_time'];
                    $str = "请在{$str}{$start}至{$end}时间段內进行提现";
                } else {
                    $str = "请在{$str}时间进行提现";
                }
            } else {
                //判断是否在当日提现时间
                if ($config_info['start_time'] != $config_info['end_time']) {
                    $start = $config_info['start_time'];
                    $end = $config_info['end_time'];
                    //获取时间戳
                    $start_time = strtotime(date('Y-m-d', time()) . ' ' . $start);
                    $end_time = strtotime(date('Y-m-d', time()) . ' ' . $end);
                    if (time() < $start_time || time() > $end_time) {
                        $is_open = 0;
                        $str = "请在{$str}{$start}至{$end}时间段內进行提现";
                    }
                }
            }
            if ($is_open != 1 && $str != '') {
                return res()->fail($str);
            }

            //前后两次提现间隔判断
            if (isset($config_info['space']) && intval($config_info['space']) > 0) {
                $space_hours = $config_info['space'];
                //查上次提现时间
                $last_time = $this->model->getLastTime($uid, $coin_id);
                if ($last_time > 0) {
                    $with_interval = $space_hours * 60 * 60;
                    $last_time_span = $last_time / 1000;
                    $jiange = $n_time - $last_time_span;
                    if ($jiange < $with_interval) {
                        return res()->fail('距离上次提现达' . $space_hours . '小时后可再次提现');
                    }
                }
            }

            //计算手续费
            $config_info['with_fee'] = mul($config_info['with_fee'], 1, 2);
            $fee_money = mul($amount, $config_info['with_fee'], 2);
            if (comp($fee_money, $config_info['with_fee_min'], 2) == -1) {
                $fee_money = $config_info['with_fee_min']; //取最低手续费
                if (comp($fee_money, $amount, 4) >= 0) {
                    return res()->fail('提现金额必须大于最低手续费');
                }
            }

            if (comp($config_info['with_min'], 0) == 1) {
                if (comp($config_info['with_min'], $amount) == 1) {
                    return res()->fail('提现金额不能低于最低限额');
                }
            }
            if ($config_info['with_bei'] > 0) {
                if (bcmod($amount, $config_info['with_bei']) > 0) {
                    return res()->fail('提现金额必须是'.$config_info['with_bei'].'的整数倍');
                }
            }
            if (comp($config_info['with_max'], 0) == 1) {
                if (comp($amount, $config_info['with_max']) == 1) {
                    return res()->fail('单笔金额不能高于最大限额');
                }
            }
            // 对应币种下用户的账户余额
            $balance = account($uid)->coinId($coin_id)->balance();
            if ($amount > $balance) {
                return res()->fail('账户余额不足');
            }
            $money = sub($amount, $fee_money);
            $rate = (new CoinService())->rate($coin_id);
            $finish = mul($money, $rate);

            // 汇付通道额度（与平台侧取最小值），按「到账金额」口径校验
            if ($is_huifu && !HuifuGate::limitOk((int)$uid, (string)$finish)) {
                return res()->fail('超出单笔限额');
            }

            // 自动审核额度（with_auto_max，按提币数额 amount 判定，仅汇付通道生效）
            // 超出则转人工审核：不投队列、active 保持 0，由后台审核通过后再投递
            $autoMax = (string)($config_info['with_auto_max'] ?? '0');
            $needManual = $is_huifu && $this->autoNeedsManual((string)$amount, $autoMax);

            $username = $u_info['username'];
            $pay_img = '';
            if ($pay_type == 5) {
                $pay_img = $bank_info['pay_img']['path'] ?? '';
                $bank_name = $bank_info['pay_bank'];
                $bank_card = $bank_info['pay_card'];
                $bank_user = $bank_info['true_name'];
            }else{
                $bank_name = $bank_info['pay_bank'];
                $bank_card = $bank_info['pay_card'];
                $bank_user = $bank_info['true_name'];
            }

            //组装插入数据
            $order_sn = createOrderSn();
            $add_data = [
                'uid' => $uid,
                'username' => $username,
                'order_sn' => $order_sn,
                'type' => $pay_type,
                'coin_type' => $coin_id,
                'amount' => $amount,
                'fee' => $fee_money,
                'money' => $money,
                'rate' => $rate,
                'finish' => $finish,
                'bank_name' => $bank_name,
                'bank_card' => $bank_card,
                'bank_user' => $bank_user,
                'pay_img' => $pay_img,
                // 汇付通道字段（manual 保持默认值，完全向后兼容）
                'channel' => $is_huifu ? 'huifu' : 'manual',
                'remit_status' => 0,
                // 空串会撞 uk_uid_token；未提供时写 null
                'client_token' => $client_token !== '' ? $client_token : null,
                'client_ip' => $client_ip,
                // 取现卡快照：之后所有取现只认这张卡，换卡不影响在途单
                'card_token_no' => $is_huifu ? (string)$bank_info['token_no'] : '',
                // 转人工原因留痕，后台审核与对账都能看到
                'audit_required' => $needManual ? 1 : 0,
                'remit_msg' => $needManual ? '超出自动审核限额，转人工审核' : '',
                'post_time' => msectime()
            ];

            try {
                // 闭包内 id 必须 return，否则外层拿不到（队列投递需要）
                $re_id = Db::transaction(function () use ($uid, $coin_id, $amount, $add_data) {
                    // 写入提现记录
                    $newId = $this->model->insertAuto($add_data);
                    if (!$newId) {
                        setErrLog(' rollback 写入提现记录失败');
                        throw new AppException('提现操作失败');
                    }
                    //出账操作
                    $about = '用户提现';
                    $type_code = 'withdrawOut';//提现
                    account($uid)->typeCode($type_code)->coinId($coin_id)->fromId($newId)->fromUid($uid)->about($about)->dec(true)->send($amount);
                    return $newId;
                });
            } catch (\Throwable $e) {
                setErrLog(' rollback 操作异常', $e);
                // 并发幂等（方案 §7.2）：唯一键冲突说明同令牌已受理，回查首单返回成功，
                // 不能提示「失败」——用户会重复提交，虽已回滚不会重复扣款，但语义错误
                if ($client_token !== '' && stripos($e->getMessage(), 'Duplicate entry') !== false) {
                    $first = (new FinanceWithdraw())->where('uid', $uid)
                        ->where('client_token', $client_token)->find();
                    if (!empty($first)) {
                        return res()->success(['withdraw_id' => (int)$first['id']], '提现申请已受理');
                    }
                }
                return res()->fail('提现失败');
            }

            // 事务提交后再投递（避免消费者先于数据可见）
            // 超出自动审核限额的单不投递：等待后台人工审核通过后再投，否则等于绕过审核直接打款
            if ($is_huifu && !$needManual) {
                try {
                    Redis::send('huifu_withdraw-queue', ['v' => 1, 'id' => (int)$re_id], 0);
                } catch (\Throwable $e) {
                    // 投递失败不影响受理：定时任务会扫描 remit_status=0 的单补投
                    setErrLog('汇付提现队列投递失败，等待定时任务补投', $e);
                }
            }
            // 发送提现成功邮件通知
            $bizName = '提现申请';
            $detail = [
                '申请人'   => $bank_user . '（'.$username.'）',
                '申请时间' => formatTime($add_data['post_time']),
            ];
            EmailService::notifyAdminTodo($bizName, $detail);
            return res()->success(null,'提现成功');
        }catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 是否超出「自动审核限额」需要转人工（纯函数，便于单测）
     *
     * 仅汇付通道适用：人工通道本来就全走人工审核，加这层没有意义。
     * 口径为提币数额 amount（与 with_min/with_max 一致），配置 <=0 或不配置表示不限制。
     * 金额等于上限时仍自动通过（只有严格大于才转人工）。
     *
     * @param string $amount  提币数额（原币种单位）
     * @param string $autoMax system_config_withdraw.with_auto_max
     */
    public function autoNeedsManual(string $amount, string $autoMax): bool
    {
        if ($autoMax === '' || comp($autoMax, '0') !== 1) {
            return false;
        }
        return comp($amount, $autoMax) === 1;
    }

    // 汇付通道的开关/灰度/限额统一由 HuifuGate 提供（列表与受理共用同一实现）

    /**
     * 用户侧状态文案（静默：不出现通道名）
     *
     * 人工通道沿用 active 语义；汇付通道把 remit_status 归并为用户可理解的四态：
     *   0/1/2/4/6/7/8 → 处理中    3 → 已退回    5 → 已到账
     * 注意：汇付单在途时 active 恒为 0，直接用 active 会显示"待审核"，与"钱正在路上"不符。
     */
    private function userStatusText(array $item): string
    {
        if ((string)($item['channel'] ?? 'manual') !== 'huifu') {
            return match ((int)($item['active'] ?? 0)) {
                0 => '待审核',
                1 => '已通过',
                2 => '未通过',
                default => '',
            };
        }

        return match ((int)($item['remit_status'] ?? 0)) {
            3 => '已退回',
            5 => '已到账',
            default => '处理中',
        };
    }
}