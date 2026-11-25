<?php


namespace app\common\service;

use app\common\exceptions\AppException;
use app\common\model\finance\FinanceWater;
use app\common\model\system\SystemCoin;
use app\common\model\user\UserAccount;
use app\common\model\user\UserWaterType;
use app\common\model\Users;
use support\Log;
use think\facade\Db;

class AccountService
{
    protected int $code = 0; //全局状态值
    protected string $msg = ''; //全局状态提示语
    protected int $is_fee = 0; //是否手续费(0为否，1为是)
    protected bool $is_minus = false; //是否允许负数
    protected bool $is_dec = false; //是否减少true为减账户，false为增账户
    // 来源业务编号：订单号（如商城纯数字单号、课程 'C...' 字符串单号）、退款单号等
    // 注意：DB 列 finance_water_*.from_id / pay_record.from_id 均为 varchar(36)，
    // 且后台按 from_id 反查 order_sn 追溯业务，因此必须原样保留字符串，禁止强转 int（会变成 0）。
    protected int|string|null $from_id = null; //来源id
    protected int|null $from_uid = null; //用户id
    protected string|null $from_name = null; //用户名
    protected int $coin_id; //币种id
    protected string $coin_places; //保留小数
    protected string $water_suffix; //流水表后缀
    protected string $type_code; //流水类型别名
    protected string $water_about = ''; //备注
    protected array $aData = []; //要更新的账户数据
    protected int $water_class = 0; //流水标识类型 0 余额、1 冻结、2 锁仓

    protected int $uid; //用户id
    protected string|null $user_name = null; //用户编号

    /**
     * 用户账户服务类
     * @param $_uid /用户id
     */
    public function __construct($_uid)
    {
        $this->uid = $_uid;
        $this->user_name = (new Users())->where('id', $_uid)->value('username');
        if(empty($this->user_name)){
            $this->code = -1;
            $this->msg = '用户uid不存在';
        }
        return $this;
    }

    /**
     * 设置币种类型
     * @param $_coin_id /币种id
     * @return $this
     */
    public function coinId($_coin_id)
    {
        try {
            $cModel = new SystemCoin();
            $coinArr = $cModel->find($_coin_id);
            if ($coinArr) {
                $this->coin_id = $_coin_id;
                $this->coin_places = $coinArr['places'];
                $this->water_suffix = '_' . $coinArr['name_en'];
            } else {
                $this->code = -1;
                $this->msg = '币种不存在_' . $_coin_id;
            }
        } catch (\Exception $ex) {
            setErrLog('币种类型异常', $ex);
            $this->code = -1;
            $this->msg = '币种类型异常';
        }
        return $this;
    }

    /**
     * @param int $_is_fee
     * @return $this
     */
    public function isFee(int $_is_fee = 0){
        $this->is_fee = $_is_fee;
        return $this;
    }

    /**
     * 设置流水类型别名
     * @param $_type_code /流水类型别名
     */
    public function typeCode($_type_code)
    {
        if (empty($_type_code)) {
            $this->code = -1;
            $this->msg = '流水类型别名填写有误';
        }
        $this->type_code = $_type_code;
        return $this;
    }

    /**
     * 设置允许负数
     * @param bool $_is_minus /true为允许
     * @return $this
     */
    public function minus(bool $_is_minus = false)
    {
        $this->is_minus = $_is_minus;
        return $this;
    }

    /**
     * 设置流水标识类型
     * @param $_class /流水标识值
     * @return $this
     */
    public function waterClass($_class)
    {
        $this->water_class = $_class;
        return $this;
    }

    /**
     * 设置来源id
     * @param int|string|null $_from_id /来源业务id（订单号等业务编号：字符串原样保留，供后台按 from_id 追溯订单）
     * @return $this
     */
    public function fromId($_from_id)
    {
        $this->from_id = $_from_id;
        return $this;
    }

    /**
     * 写来源用户
     * @param $_from_uid /来源用户id
     * @return $this
     */
    public function fromUid($_from_uid)
    {
        $this->from_uid = $_from_uid;
        $this->from_name = (new Users())->where('id', $_from_uid)->value('username');
        if(empty($this->from_name)){
            $this->code = -1;
            $this->msg = '来源用户from_uid不存在';
        }
        return $this;
    }

    /**
     * 设置为减账户
     * @param bool $_is_dec /true为减，false为增
     * @return $this
     */
    public function dec(bool $_is_dec = false)
    {
        $this->is_dec = $_is_dec;
        return $this;
    }

    /**
     * 设置备注
     * @param $_about /备注
     */
    public function about($_about)
    {
        $this->water_about = $_about;
        return $this;
    }

    /**
     * 获取用户单个币种余额
     * @return string 返回余额字符串
     * @throws AppException /抛出异常
     */
    public function balance()
    {
        if ($this->code != 0) {
            throw new AppException($this->msg, $this->code);
        }
        if (!isset($this->coin_id)) {
            throw new AppException('请填写币种coin_id');
        }
        $where = [
            'uid' => $this->uid,
            'coin_id'=>$this->coin_id
        ];
        if($this->water_class == 0) {
            $amount_field = 'amount';
        }elseif ($this->water_class == 2){
            $amount_field = 's_amount';
        }else{
            $amount_field = 'd_amount';
        }
        $balance = (new UserAccount())->where($where)->value($amount_field);
        if(!isset($balance)){
            throw new AppException('查询账户余额异常');
        }
        return number_format($balance, $this->coin_places, '.', '');
    }

    /**
     * 获取用户所有币种余额
     * @return array /结果集 ['币种id'=>'币种余额', 1=>'100', 2=>'200]
     * @throws AppException /抛出异常
     */
    public function balances()
    {
        $balances = (new UserAccount())->where('uid', $this->uid)->order(['coin_id' => 'asc'])->column('amount',
            'coin_id');
        if (!$balances) {
            throw new AppException('查询账户余额异常');
        }
        foreach ($balances as $key => &$item) {
            $this->coinId($key);
            if ($this->code != 0) {
                throw new AppException($this->msg, $this->code);
            }
            $item = number_format($item, $this->coin_places, '.', '');
        }
        return $balances;
    }

    /**
     * 执行账户余额变动
     * @param $_money /变动数额
     * @return $this
     * @throws AppException
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function send($_money)
    {
        if ($this->code != 0) {
            throw new AppException($this->msg, $this->code);
        }
        if (!isset($this->coin_id)) {
            throw new AppException('请填写币种coin_id');
        }
        if (!isset($this->type_code)) {
            throw new AppException('请填写流水类型type_code');
        }

        $amount = abs($_money);
        // 变动为 0 一律按异常拦截，绝不当成功（否则等于"0 元买单成功"，用户可白拿商品/课程）。
        // 支付链路里的 0 只可能有两种来源：
        //   ① 该支付腿已无应付金额（组合支付中已被前面的币种付满）→ 应在支付层跳过该腿，不应调用本方法；
        //   ② 应付金额 > 0 但"扣款币数量"没换算出来（汇率/精度问题）→ 应在支付层判失败（余额不足/换算异常）。
        // 能执行到这里说明调用方传参有误，必须显式暴露，不能再被静默吞掉。
        if (comp($amount, 0) == 0) {
            throw new AppException('账户变动金额为0，已拦截：uid=' . $this->uid . ' coin_id=' . $this->coin_id);
        }
        if($this->water_class == 0) {
            if ($this->is_dec) { //减账户
                $this->aData['amount'] = Db::raw('`amount`-' . $amount);
                $this->aData['out_amount'] = Db::raw('`out_amount`+' . $amount); //出账累计
                $amount = '-' . $amount;
            } else {
                $this->aData['amount'] = Db::raw('`amount`+' . $amount);
                $this->aData['in_amount'] = Db::raw('`in_amount`+' . $amount); //入账累计
            }
        }elseif ($this->water_class == 2){
            if ($this->is_dec) { //减账户
                $this->aData['s_amount'] = Db::raw('`s_amount`-' . $amount);
                $amount = '-' . $amount;
            } else {
                $this->aData['s_amount'] = Db::raw('`s_amount`+' . $amount);
            }
        }else{
            throw new AppException('未启用的流水类型_'.$this->water_class);
        }
        $accountModel = new UserAccount();
        $where = [
            ['uid', '=', $this->uid],
            ['coin_id', '=', $this->coin_id]
        ];

        // 账户行校验：注册时已按启用币种统一建户，正常必存在。
        // 不存在时直接给出可定位的错误（不在资金服务里隐式建户，避免掩盖数据问题）。
        $accountId = $accountModel->where($where)->value('id');
        if (empty($accountId)) {
            throw new AppException('用户账户不存在：uid=' . $this->uid . ' coin_id=' . $this->coin_id);
        }

        $re = $accountModel->where($where)->save($this->aData);
        // save() 返回受影响行数：0 行可能因并发删除（真失败），也可能因数值未被改动（视为成功）。
        // 账户行仍在即按成功处理，避免误报；行已不存在则抛出可定位的异常。
        if ((int)$re === 0) {
            $stillExists = $accountModel->where($where)->value('id');
            if (empty($stillExists)) {
                throw new AppException('更新用户账户余额失败：账户记录不存在 uid=' . $this->uid . ' coin_id=' . $this->coin_id);
            }
            Log::error('账户更新影响 0 行（数值未变化），按成功处理', [
                'uid'     => $this->uid,
                'coin_id' => $this->coin_id,
                'amount'  => $amount,
                'fields'  => implode(',', array_keys($this->aData)),
                'sql'     => Db::getLastSql(),
            ]);
        }
        $acc_info = $accountModel->where($where)->find();
        $water_data = [
            'uid' => $this->uid,
            'username' => $this->user_name,
            'type_code' => $this->type_code,
            'from_id' => $this->from_id,
            'from_uid' => $this->from_uid,
            'from_name' => $this->from_name,
            'is_fee' => $this->is_fee,
            'about' => $this->water_about,
            'create_time' => msectime()
        ];
        if (!$this->is_minus) { //不允许负数
            if($this->water_class == 0) {
                if ($acc_info['amount'] < 0) {
                    throw new AppException('账户更新后余额账户余额为' . $acc_info['amount']);
                }
                if ($acc_info['in_amount'] < $acc_info['out_amount']) {
                    throw new AppException('账户更新后余额账户出账大于入账');
                }
            }elseif ($this->water_class == 2){ //锁仓
                if ($acc_info['s_amount'] < 0) {
                    throw new AppException('账户更新后锁仓账户余额为' . $acc_info['s_amount']);
                }
            }else{
                throw new AppException('未启用的流水类型_'.$this->water_class);
            }
        }
        $water_data['class'] = $this->water_class;
        $water_data['amount'] = $amount;
        if($this->water_class == 0) {
            $water_data['balance'] = $acc_info['amount'];
        }elseif ($this->water_class == 2){
            $water_data['balance'] = $acc_info['s_amount'];
        }

        $model = new FinanceWater();
        $model->setSuffix($this->water_suffix);
        // 写入前校验分表是否存在（币种分表 finance_water_<name_en> 漏建会静默失败，
        // 导致 insertAuto 返回 false 且仅抛笼统异常，难以定位。此处提前明确报错。）
        $table = $model->getTable();
        try {
            Db::table($table)->limit(1)->find();
        } catch (\Throwable $e) {
            // 表不存在(1146)或其它元数据异常，统一转为明确的业务异常
            throw new AppException("余额流水分表不存在：{$table}（请确认币种分表是否已创建）", 0, $e);
        }
        // 直接使用 Db::table 直插：经排查，FinanceWater 模型（继承自 TimestampModel/BaseModel）
        // 的 insertAuto/save 在分表场景下会静默返回 false（无异常、SQL 停在 SHOW FULL COLUMNS），
        // 而 Db::table 直插可正常写入（表存在、字段合法已验证）。故绕过模型层，避免数据丢失。
        try {
            $re = Db::table($table)->insert($water_data);
        } catch (\Throwable $e) {
            Log::error('余额流水写入异常', [
                'table'      => $table,
                'water_data' => $water_data,
                'sql'        => Db::getLastSql(),
                'err'        => $e->getMessage(),
            ]);
            throw new AppException('写入余额流水记录失败：' . $e->getMessage(), 0, $e);
        }
        if (!$re) {
            Log::error('余额流水写入失败(insert返回false)', [
                'table'      => $table,
                'water_data' => $water_data,
            ]);
            throw new AppException('写入余额流水记录失败');
        }

        //记录用户已产生的流水类型
        $t_model = new UserWaterType();
        $t_info = $t_model->where(['uid'=>$this->uid, 'coin_id'=>$this->coin_id])->find();
        if(empty($t_info)){
            $t_data = [
                'uid' => $this->uid,
                'coin_id' => $this->coin_id,
                'types' => json_encode([$this->type_code]),
                'create_time' => msectime()
            ];
            $re = $t_model->insertAuto($t_data);
            if (!$re) {
                throw new AppException('写入用户流水类型失败');
            }
        }else{
            $types = !empty($t_info['types']) ? json_decode($t_info['types']) : [];
            if(!in_array($this->type_code, $types)){
                $types = array_merge($types, [$this->type_code]);
                $re = $t_model->where(['id'=>$t_info['id']])->save(['types'=>json_encode($types)]);
                if (!$re) {
                    throw new AppException('更新用户流水类型失败');
                }
            }
        }
        return $this;
    }

}