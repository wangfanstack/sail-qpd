<?php

namespace app\api\service\pay;


use app\api\model\mall\MallOrder;
use app\api\model\pay\PayRecord;
use app\common\exceptions\AppException;
use app\common\exceptions\PayException;
use app\common\model\course\CourseOrder;
use app\common\model\pay\PayPayment;
use app\common\model\system\SystemBank;
use app\common\service\CHttpResponse;
use app\common\service\coin\CoinService;
use app\common\service\pay\PayBusiness;
use app\common\service\pay\PaymentService;
use app\common\service\pay\PayQuerySyncService;
use app\common\service\pay\PayRecordService;
use app\common\service\user\UserService;
use support\Container;
use support\Redis;
use support\exception\BusinessException;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\facade\Db;
use think\helper\Str;

class PayService extends \app\common\service\pay\PayService
{
    /** 支付提交互斥锁 TTL（秒）：覆盖"查待支付记录 → 建记录"这段极短临界区 */
    const SUBMIT_LOCK_TTL = 5;
    /** 支付提交互斥锁最长等待（秒）：超时降级放行，不阻塞支付主流程 */
    const SUBMIT_LOCK_WAIT = 3;

    /**
     * 支付方式
     * @param array $user
     * @param array $data
     * @param int $platform
     * @return CHttpResponse
     * @throws AppException
     * @throws BusinessException
     */
    public function getPayment(array $user, array $data, int $platform)
    {
        $uid = $user['id'];
        $payment = $data['payment'];
        $coin_id = 0;
        if ($payment) {
            try {
                $payment = json_decode($payment, true);
                $coin_id = $payment[0] ?? null;
            } catch (\Exception $e) {
                // 解析失败不做处理
            }
        }
        $paymentType = $data['payment_type'];
        $orderSn = $data['order_sn'];
        $params = $data['params'];

        if ($this->checkModule($paymentType) === false) {
            return res()->fail('支付模块错误', 8084);
        }

        $paymentModel = new PaymentService();
        $payTypeList = $paymentModel->getPaymentList($paymentType, $platform, $coin_id);

        $tables = config('pay.area_table');
        $table = $tables[$paymentType] ?? null;

        $payRecordService = new PayRecordService();

        // 获取业务支付类
        $handle = $this->getBusinessHandle($paymentType);

        if ($orderSn) {
            $res = $payRecordService->checkIsPay($orderSn, $table);
            if ($res) {
                return res()->fail('订单已支付', 8082);
            }
            $res = $handle->payment($uid, $orderSn, $params);
            if ($res->isFail()) {
                setErrLog($res->getCode());
                setErrLog($res->getData());
                return $res;
            }
            $data = $res->getData(); //附加信息，由模块自定义
            $finish = $data['finish'] = add(($data['finish'] ?? 0), 0, 2); // 格式化实付金额
        } else {
            $finish = 0;
        }

        // 处理支付方式的信息
        $payTypeList = $this->handlePaymentList($payTypeList->toArray(), $uid, $finish, $coin_id);

        $residue = $finish;
        $finishce = $finish;
        $partialAmount = 0;
        $deduction = [];
        $isPay = false;
        if ($orderSn && $finish > 0) {
            $payInfo = $payRecordService->getOrderPayFinishInfo($orderSn);
            if ($payInfo) {
                $isPay = true;
                $finishce = sub($payInfo['pay_amount'], $payInfo['finish'], 2);
                $partialAmount = add($payInfo['finish'], 0, 2);
                $partialList = $payRecordService->getOrderPayList($orderSn);
                if ($partialList) {
                    $name = (new CoinService())->getNames();
                    foreach ($partialList as $item) {
                        $deduction[] = [
                            'coin_id' => $item['payment'],
                            'coin_name' => $name[$item['payment']],
                            'amount' => floatval($item['amount']),
                            'ded_amount' => floatval($item['finish']),
                            'is_pay' => true
                        ];
                        $residue = sub($residue, $item['finish'], 2);
                    }
                }
            }
        }
        if ($isPay === false && $coin_id > 0) {
            $de = $this->handleDeductionFinish($payTypeList, $finishce);
            $residue = floatval($de['residue']);
            $deduction = $de['deduction'];
        }
//        // 代付链接
//        $config = CSysConfig::getSysConfig('pay');
//        $link = $config['link'];
//        $link = url($link)->domain(true)->build();

        $result = [
            'payment' => $payTypeList,
            'finish' => floatval($finish),
            'partial_amount' => $partialAmount,
            'residue' => floatval($residue),
            'deduction' => $deduction,
            'extend_data' => $data,
            'is_gift' => intval($data['is_gift'] ?? 0),      // 1=礼包订单（组合订单含礼包子单也为 1）
            'goods_type' => intval($data['goods_type'] ?? 0), // 2=商品礼包 3=算力礼包 0=非礼包
            'paid_stage' => intval($data['paid_stage'] ?? 0), // 0=付订金阶段 1=付尾款阶段 2=已付清
            'pay_info' => [
//                'link' => $link, //代付链接
            ],
        ];
        return res()->success($result);
    }

    /**
     * 处理支付方式
     * @param array $paymentList
     * @param $uid
     * @param $money
     * @param int|null $payment
     * @return array
     */
    private function handlePaymentList(array $paymentList, $uid, $money, int $payment = null): array
    {
        $outCoins = arrConfig()->getParam('outside_coin');
        $payConfig = sysConfig('pay');

        $outCoinsIds = array_keys($outCoins);

        foreach ($paymentList as $key => &$item) {
            //处理图片
            $logoArr = getFilesAttr($item['logo']);
            $item['logo'] = $logoArr['url'] ?? '';
            if(isset($item['qrcode'])) {
                $qrcodeArr = getFilesAttr($item['qrcode']);
                $item['qrcode'] = $qrcodeArr['url'] ?? '';
            }
            $is_use = 1;
            if (!in_array($item['coin_id'], $outCoinsIds)) {
                $balance = account($uid)->coinId($item['coin_id'])->balance();
                // 特殊支付币种汇率处理
                $rate = (new CoinService())->rate($item['coin_id']);
                $item['rate'] = $rate;
                $finish = $rate != 0 ? div($money, $rate) : $money;
                if ($balance == 0 || $balance < $finish) {
                    $is_use = 0;
                }
                $groupMoney = $money;
                if ($balance > 0) {
                    if ($balance >= $finish) {
                        $is_use = 1;
                    } else {
                        $groupMoney = mul(sub($finish, $balance), $rate);
                        if ($payment === -1) {
                            $is_use = 0;
                        }
                    }
                }

                if (isset($item['t_coin_id'])) {
                    // t_coin_id 为 MySQL JSON 列，兼容 think-orm v4 自动解码（数组）与旧版（JSON 字符串）两种情况
                    $groupIds = is_array($item['t_coin_id'])
                        ? $item['t_coin_id']
                        : json_decode($item['t_coin_id'], true);
                    if ($groupIds) {
                        $group = PayPayment::where('coin_id', 'in', $groupIds)
                            ->field('title,logo,coin_id')
                            ->group('coin_id')
                            ->select();
                        if ($group) {
                            foreach ($group as &$val) {
                                $val['status'] = 1;
                            }
                            $item['group'] = $this->handlePaymentList($group->toArray(), $uid, $groupMoney, -1);
                            if ($balance > 0 && $is_use == 0) {
                                // 检查底层是否有能使用的，能使用的话，父层控制一样能使用
                                $is_use = in_array(1, array_unique(array_column($item['group'], 'is_us'))) ? 1 : 0;
                            }
                        }
                    }
                }
                $item['balance'] = floatval($balance);
            } else {
                $is_use = 0;
                switch ($item['coin_id']) {
                    case 100|101|103:
                        if ($item['status'] == 1) {
                            $is_use = 1;
                        }
                        unset($item['qrcode']);
                        break;
                    case 104: // 银行卡汇款
                        if ($item['status'] == 1) {
                            $is_use = 1;
                        }
                        break;
                    default:
                        $is_use = 1;
                }
            }
            unset($item['t_coin_id']);
            unset($item['status']);
            unset($item['sort']);

            $item['is_us'] = $is_use;
        }
        unset($item);
        return $paymentList;
    }

    /**
     * 计算抵扣&剩余金额
     * @param $payTypeList
     * @param $money
     * @return array
     * @throws BusinessException
     */
    private function handleDeductionFinish($payTypeList, $money): array
    {
        $deduction = [];
        $residue = $money;
        if ($money > 0) {
            $outCoins = arrConfig()->getParam('outside_coin');
            $outCoinsIds = array_keys($outCoins);
            foreach ($payTypeList as $item) {
                if (isset($item['balance']) && $item['balance'] <= 0 || $item['coin_id'] == 0 || $residue <= 0 || in_array($item['coin_id'], $outCoinsIds)) {
                    continue;
                }
                $rate = $item['rate'];
                $balance = $item['balance'];
                $finish = floatval($rate != 0 ? div($residue, $rate) : $residue);
                if ($balance <= $finish) {
                    $useAmount = $balance;
                } else {
                    $useAmount = $finish;
                }
                $dedAmount = mul($useAmount, $rate);
                $residue = sub($residue, $dedAmount);
                $deduction[] = ['coin_id' => $item['coin_id'], 'coin_name' => $item['title'], 'amount' => floatval($useAmount), 'ded_amount' => floatval($dedAmount), 'is_pay' => false];
            }
        }
        return compact('residue', 'deduction');
    }


    /**
     * @param array $user
     * @param array $data
     * @param int $platform
     * @return CHttpResponse|void
     * @throws AppException
     * @throws BusinessException
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function pay(array $user, array $data, int $platform, $openDb = true)
    {
        $uid = $user['id'];
        $payment = $data['payment'];
        $paymentType = $data['payment_type'];
        $orderSn = $data['order_sn'];
        $params = $data['params'];
        $channel = $data['channel'];

        $payRecordService = new PayRecordService();
        // 注：此处不再剔除"已支付记录中的支付方式"。
        // 原剔除逻辑会把礼包分期尾款支付使用的同一币种（如余额）从 $payment 中剔除，导致 payment 为空数组，
        // checkPay 判定 pay_money(0) < 应付金额而误报 8089"余额不足，请重新选择支付方式"。
        // 已付清订单由下方 checkIsPay 拦截、进行中支付由 checkIsPaying 拦截，此剔除逻辑无需保留；
        // 同一订单的不同支付阶段（礼包订金/尾款）与组合支付补足场景均允许重复使用同一币种。

        // 验证交易密码（仅对需要的支付方式）
        $safePwd = $data['safe_pwd'] ?? null;
        $this->verifySafePassword($uid, $payment, $safePwd, $orderSn);

        // 获取业务支付类
        $handle = $this->getBusinessHandle($paymentType);

        try {
            $res = $handle->before($uid, $payment, $orderSn, $params);
            if ($res->isFail()) {
                return $res;
            }
        } catch (\Throwable $exception) {
            setErrLog('支付失败', $exception);
            return res()->fail('支付失败');
        }

        $beforeData = $res->getData();

        if (!isset($beforeData['fromId'])) {
            throw new AppException('支付业务未返回订单号：fromId');
        }
        if ($orderSn != $beforeData['fromId']) {
            throw new AppException('支付业务订单号验证失败');
        }
        if (!isset($beforeData['pay_amount'])) {
            throw new AppException('支付业务未返回支付金额：pay_amount');
        } else {
            if (is_null($beforeData['pay_amount'])) {
                throw new AppException('支付业务的支付金额 is null');
            }
        }

        $fromId = $beforeData['fromId']; //订单号
        // 本次实际支付金额：礼包分期取阶段金额（订金/尾款），普通订单取订单全额（stage_amount 与 pay_amount 相同）
        $payAmount = $beforeData['stage_amount'] ?? $beforeData['pay_amount'];
        $orderPayAmount = $payAmount;

        $beforeData['subject'] = $beforeData['subject'] ?? '订单支付';
        $beforeData['goods_name'] = $beforeData['goods_name'] ?? '订单支付';
        $beforeData['is_merge'] = intval($beforeData['is_merge'] ?? 0); //是否为合并订单支付 0否、1是

        // 订单价格不能为负数
        if (floatval($payAmount) < 0) {
            return res()->fail('订单实付金额异常', 8091);
        }

        // 检查是否已经支付
        // 组合支付时有已经有两条支付记录，其中一条已经支付，另一条未支付的情况
        $res = $payRecordService->checkIsPay($orderSn);
        if ($res) {
            return res()->fail('订单已支付', 8082);
        }

        // 防重复提交：存在进行中（待支付/交易中）的支付记录时拦截，避免同一阶段被重复发起支付
        /*if ($payRecordService->checkIsPaying($orderSn)) {
            return res()->fail('订单支付处理中，请勿重复提交', 8082);
        }*/

        // 检查已支付部分
        $payInfo = $payRecordService->getOrderPayFinishInfo($fromId);
        if ($payInfo) {
            // 校验本次请求的订单应付总额与已记录一致（防篡改）；礼包分期各阶段 stage_amount 不同，因此用订单总额 pay_amount 比较
            if (abs((float)$payInfo['pay_amount'] - (float)$beforeData['pay_amount']) > 0.01) {
                return res()->fail('订单支付金额验证失败，', 8090);
            }
            // 实际支付金额 = 剩余应付（订单总额 - 已付金额）
            $orderPayAmount = sub($payInfo['pay_amount'], $payInfo['finish'], 2);
            // 防超额/重复支付：剩余应付为负，或本次应付超出剩余应付 → 拦截
            if ((float)$orderPayAmount < -0.01 || (float)$payAmount > (float)$orderPayAmount + 0.01) {
                return res()->fail('订单支付金额验证失败，', 8090);
            }
        }

        /** @var PaymentService $paymentService */
        $paymentService = Container::get(PaymentService::class);

        // 转换实际订单金额
        $payment = $paymentService->convertPaymentAmount($uid, $payment, $orderPayAmount);

        //支付检查
        $result = $paymentService->checkPay($uid, $payment, $orderPayAmount, $paymentType, $platform);
        if ($result->isFail()) {
            return $result;
        }
        $checkResult = $result->getData();

        if ($openDb) {
            try {
                $execResult = Db::transaction(function () use ($paymentType, $payment, $data, $user, $beforeData, $checkResult) {
                    return $this->execPay($paymentType, $payment, $data, $user, $beforeData, $checkResult);
                });
            } catch (\Throwable $exception) {
                setErrLog($exception);
                return res()->fail('支付失败');
            }
        } else {
            try {
                $execResult = $this->execPay($paymentType, $payment, $data, $user, $beforeData, $checkResult);
            } catch (\Throwable $exception) {
                setErrLog('支付失败',$exception);
                return res()->fail('支付失败');
            }
        }


        // 响应只允许返回一个 外部拉起参数
        $sendResult = null;

        /** @var CHttpResponse $item */
        foreach ($execResult as $item) {
            $type = $item->getAttr('type'); // 外部请求，需要返回给前端拉起支付的判断
            if ($type === 'out') {
                $sendResult = $item;
            }
            $item->unsetAttr('type');
        }

        // 外部拉起支付的参数数据
        if ($sendResult) {
            return $sendResult;
        }

        // after
        try {
            $handle->after($uid, $payment, $orderSn, $params);
        } catch (\Throwable $exception) {
            setErrLog(sprintf('支付业务after失败，请处理 orderSn:%s', $orderSn), $exception);
        }

        return res()->success(null, '支付成功');
    }

    /**
     * 执行支付
     * @param string $paymentType
     * @param array $payment
     * @param array $data
     * @param array $user
     * @param array $beforeData
     * @param array $checkResult
     * @return array|false
     * @throws AppException
     * @throws BusinessException
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     * @throws PayException
     */
    public function execPay(string $paymentType, array $payment, array $data, array $user, array $beforeData, array $checkResult)
    {
        $uid = $user['id'];

        $orderSn = $data['order_sn'];
        $params = $data['params'] ?? [];
        $channel = $data['channel'] ?? '';
        $frontUrl = $data['frontUrl'];

        $fromId = $beforeData['fromId'];
        // 本次实际支付金额（礼包分期=阶段金额；普通订单=订单全额），透传给业务 success/failed 回调
        $payAmount = $beforeData['stage_amount'] ?? $beforeData['pay_amount'];
        $subject = $beforeData['subject'];
        $goodsName = $beforeData['goods_name'];
        $isMerge = $beforeData['is_merge'];

        $status = true;
        $res = []; // 存放支付结果 发起支付的信息返回给前端
        $processedInternal = []; // 记录已成功扣减余额的平台币种，组合支付中途失败时用于回退

        // 计算账变类型码，回退时与扣款保持一致
        $payTypeConfig = config('pay.type');
        $type_code = $payTypeConfig[$paymentType] ?? '';

        //外部支付币种
        $outCoins = arrConfig()->isArr(true)->getParam('outside_coin');
        $outCoinsIds = array_keys($outCoins);
        $hasOut = false;
        foreach ($payment as $index => $value) {
            list($coinId, $finish, $amount) = $value;

            // 无应付金额的支付腿直接跳过：组合支付中已被前面的币种付满的腿（finish=0 / amount=0）
            // 不扣款、不发起外部支付、不写 0 金额支付记录。
            // 否则会执行"扣 0 个币"→ MySQL 影响 0 行 → 误报「更新用户账户余额失败」，导致整单支付失败。
            if (comp($finish, 0) != 1) {
                continue;
            }

            if (in_array($coinId, $outCoinsIds)) {
                $hasOut = true;
                $payCoinArr = $outCoins[$coinId];
                if(is_array($payCoinArr) && isset($payCoinArr[1])){
                    $channel = $payCoinArr[1];
                }
            }

            //调用支付
            $payData = [$value];
            $result = $this->sendOrderPay($uid, $fromId, $payData, $paymentType, $frontUrl, $subject, $goodsName, $isMerge, $beforeData, $channel, $params);
            if ($result->isFail()) {
                $status = false;
                break;
            }
            // 仅平台币种（内部支付）会实际扣减余额，失败时需回退
            if (!in_array($coinId, $outCoinsIds)) {
                $processedInternal[] = [
                    'coinId' => $coinId,
                    'amount' => $amount,
                ];
            }
            $res[] = $result;
        }

        // 没有任何一条支付腿真正执行（应付金额为 0、或金额未正确传入）：
        // 不允许按"0 元支付"直接判成功（否则等于白拿商品/课程），统一判支付失败。
        if ($status && empty($res)) {
            throw new PayException('支付金额异常：没有可执行的支付腿（应付金额为0或未正确传入）');
        }

        // 组合支付中途失败：回退已扣减的平台余额，并将本次创建的待支付记录标记为取消，防止资金冻结/脏数据
        if ($status === false && !empty($processedInternal)) {
            foreach ($processedInternal as $item) {
                try {
                    account($uid)->coinId($item['coinId'])->typeCode($type_code)
                        ->about('组合支付失败回退')
                        ->fromId($fromId)->fromUid($uid)->dec(false)->send($item['amount']);
                    (new PayRecord())->where([
                        'uid' => $uid,
                        'from_id' => $fromId,
                        'payment' => $item['coinId'],
                        'status' => PayBusiness::TRADE_ING,
                    ])->order('id', 'desc')->limit(1)->update([
                        'status' => PayBusiness::TRADE_CANCEL,
                    ]);
                } catch (\Throwable $e) {
                    setErrLog(sprintf('组合支付失败回退异常 uid=%s coinId=%s orderSn=%s', $uid, $item['coinId'], $orderSn), $e);
                }
            }
        }

        // 线下渠道兜底：作废「非本次支付方式」的历史待支付记录，保证任一时刻至多一条有效待支付记录。
        // 用户换支付方式（如 106 微信扫码 → 107 支付宝扫码）后，旧渠道的识别码随之失效，
        // 订单详情的 pay_info / 列表不会同时挂多条"未支付"记录。
        // 本次请求涉及的支付方式逐腿保留，因此组合支付/礼包分期多腿不会互相作废；
        // 仅在本次含外部支付（$hasOut）时执行，避免纯余额支付（如礼包付订金）误作废尾款的线下支付会话。
        if ($status && $hasOut && !empty($payment)) {
            try {
                // 只保留本次真正执行的支付腿（应付金额 finish>0）：被跳过的零金额腿本次并未发起支付，
                // 不应阻止其历史待支付记录被清理（判定口径与上方循环 skip 条件 comp($finish, 0) != 1 一致）
                $keepPayments = [];
                foreach ($payment as $leg) {
                    if (comp($leg[1] ?? 0, 0) == 1) {
                        $keepPayments[] = (int)($leg[0] ?? 0);
                    }
                }
                $fromTable = config('pay.area_table')[$paymentType] ?? $paymentType;
                $cancelled = (new PayRecordService())->cancelStalePendingRecords((string)$fromId, $keepPayments, (string)$fromTable);
                if ($cancelled > 0) {
                    setErrLog(sprintf('作废历史待支付记录 from_id=%s keep=%s 条数=%s', $fromId, implode(',', $keepPayments), $cancelled));
                }
            } catch (\Throwable $e) {
                // 兜底清理失败不影响支付主流程
                setErrLog(sprintf('作废历史待支付记录异常 from_id=%s', $fromId), $e);
            }
        }

        // 存在外部支付，结束并返回数据
        if ($hasOut) {
            return $status ? $res : false;
        }

        // 执行业务的支付后 成功、失败逻辑
        $handle = $this->getBusinessHandle($paymentType);
        if ($status) {
            $handleResult = $handle->success($uid, $payment, $orderSn, $payAmount, $checkResult);
        } else {
            $handleResult = $handle->failed($uid, $payment, $orderSn, $payAmount, $checkResult);
        }
        if ($handleResult->isFail()) {
            throw new PayException(sprintf('执行业务支付%s失败', ($status ? 'success' : 'failed')));
        }

        return $status ? $res : false;
    }

    /**
     * @param $uid
     * @param $fromId
     * @param $payParam
     * @param $order_type
     * @param $frontUrl
     * @param string $subject
     * @param string $goodsName
     * @param int $isMerge
     * @param array $orderInfo
     * @param string|null $channel
     * @param array $params
     * @return CHttpResponse
     * @throws AppException
     * @throws BusinessException
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     * @throws PayException
     */
    public function sendOrderPay($uid, $fromId, $payParam, $order_type, $frontUrl, string $subject = '商品支付', string $goodsName = '', int $isMerge = 0, array $orderInfo = [], string $channel = null, array $params = [])
    {
        $subject = '商品支付'; // 默认支付标题
        /** @var $payment /支付方式 */
        /** @var $payAmount /实际支付金额 */
        /** @var $amount /支付金额 */
        list($payment, $payAmount, $amount) = $payParam[0];
        
        // 确保$amount是字符串类型
        $amount = strval($amount);

        //外部支付币种
        $outCoins = arrConfig()->getParam('outside_coin');
        $outCoinsIds = array_keys($outCoins);

        $payRecordService = new PayRecordService();

        if (in_array($payment, $outCoinsIds)) {
            // 从数据库获取平台映射配置（只保留平台选择，去掉开关功能）
            $payConfig = sysConfig('pay');

            // 合并其他参数
            $otherParams = [
                'other' => $params
            ];

            // 根据支付方式获取对应的channelName（平台选择）
            $channelName = $channel ? $payConfig[$channel] : '';

            // openid 仅 JSAPI（公众号/小程序）统一下单需要；APP 内调起微信支付（platform=0）与 H5（platform=2）无需 openid。
            // 1) 优先使用客户端传入的 params.openid（小程序/公众号网页客户端均可取得）；
            // 2) 服务端兜底取 wx 平台 openid 仅适用于公众号网页 JSAPI（platform=1），避免对无 wx 记录的用户做无意义查询/报错。
            $platform = (int)request()->platform;
            // 微信 JSAPI 场景（原生 wechatPay / 汇付 huifu）需要 openid 透传给通道。
            // 汇付的 T_MINIAPP / T_APP 由客户端在 params.openid 中提供；
            // 公众号网页（platform=1）可用服务端绑定的 wx openid 兜底。
            if (in_array($channelName, ['wechatPay', 'huifu'], true)) {
                if (isset($params['openid']) && $params['openid'] !== '') {
                    $otherParams['openid'] = $params['openid'];
                } elseif ($platform === 1) {
                    // 仅公众号网页 JSAPI 才用服务端绑定的 openid 兜底
                    $wxPlatform = user($uid)->getPlatform('wx');
                    if (!empty($wxPlatform['openid'])) {
                        $otherParams['openid'] = $wxPlatform['openid'];
                    }
                }
            }

            $orderCode = $payResult = $paymentInfo = null;

            // 线下渠道识别码幂等复用：同一「订单 + 支付方式」已有待支付记录时沿用其识别码，不新增记录。
            // 背景：用户反复点支付/客户端重试会重复调用 /api/pay/submit，原实现每次都新建记录并换识别码，
            // 导致"识别码每次都变（用户已填进转账备注的码失效）"与订单详情出现多条未支付扫码记录。
            // 金额变化（组合支付/礼包分期阶段不同）或换支付方式时生成新识别码，并作废旧记录。
            $isOffline = in_array((int)$payment, PayBusiness::OFFLINE_PAYMENTS, true);
            // 注意：$order_type 是模块标识（shop/course），业务订单表名需经 area_table 映射
            $fromTable = config('pay.area_table')[$order_type] ?? $order_type;
            // 并发保护：同一「订单 + 支付方式」的重复提交串行化，避免两个请求都查不到待支付记录而各建一条。
            // 锁只覆盖"查记录 → 建记录"这段临界区（下方 addRecord/复用分支后释放），TTL 兜底防死锁。
            $lockKey = $isOffline ? sprintf('pay:submit:lock:%s:%s:%s', $fromTable, $fromId, (int)$payment) : '';
            $lockToken = $isOffline ? $this->acquirePaySubmitLock($lockKey) : null;
            $pendingRecord = $isOffline
                ? $payRecordService->getPendingRecord((string)$fromId, (int)$payment, (string)$fromTable)
                : [];
            $reuseCode = '';
            if (!empty($pendingRecord)) {
                $sameAmount = abs((float)$pendingRecord['finish'] - (float)$payAmount) < 0.01
                    && abs((float)$pendingRecord['amount'] - (float)$amount) < 0.01;
                if ($sameAmount) {
                    $reuseCode = (string)$pendingRecord['paycode'];
                } else {
                    // 金额已变更：旧识别码对应金额与本次不符，作废后重新生成
                    (new PayRecord())->where('id', (int)$pendingRecord['id'])->update([
                        'status'      => PayBusiness::TRADE_CANCEL,
                        'about'       => '支付金额已变更，请使用最新识别码',
                        'update_time' => msectime(),
                    ]);
                }
            }

            // 统一处理外部支付（100/101/106/107 都调用支付平台创建订单）
            switch ($payment) {
                /*case in_array($payment, [100, 101, 106, 107]):
                    // 创建支付实例并发起支付
                    $pay = $this->getPayInstance($channelName);
                    $pay->setPayPayment($payment);
                    $orderCode = $pay->makeOutTradeNo();
                    $payResult = $pay->create($orderCode, $payAmount, $frontUrl, $subject, $otherParams);
                    break;
                    */
                case in_array($payment, [103, 104]):
                    // 线下支付方式（对公转账/银行卡汇款）：均需用户上传打款凭据 + 后台人工审核，
                    // 因此统一生成识别码（identifier/paycode）。addRecord 依据 paycode 是否为空决定记录状态：
                    // 有识别码 → 0待支付（用户提交凭据后转 1审核中，后台审核通过/驳回）；无识别码 → 直接落 2已支付。
                    // 此前 103 不生成识别码，对公转账被直接记为「已支付」：用户拿不到 identifier 无法提交凭据，
                    // 后台审核入口（要求记录为「审核中」）也永远审核不到该笔，订单实际无法完成。
                    $orderCode = $reuseCode !== '' ? $reuseCode : strtoupper(Str::random()); // 支付识别码（凭据提交/后台核对用）
                    if ($payment == 103) {
                        $config = sysConfig('payOffline');
                        $bankPayee = $config['payOffline_bankPayee'];
                        $bankCardNumber = $config['payOffline_bankCardNumber'];
                        $bankCode = $config['payOffline_bankCode'];
                    } else {
                        $config = sysConfig('payBank');
                        $bankPayee = $config['payBank_bankPayee'];
                        $bankCardNumber = $config['payBank_bankCardNumber'];
                        $bankCode = $config['payBank_bankCode'];
                    }
                    $bankName = SystemBank::where('code', $bankCode)->value('name');
                    $payResult = compact('bankPayee', 'bankCardNumber', 'bankCode', 'bankName');
                    $paymentInfo = $payResult;
                    $payResult['identifier'] = $orderCode;
                    break;
                case in_array($payment, [106, 107]):
                    $orderCode = $reuseCode !== '' ? $reuseCode : strtoupper(Str::random()); // 支付识别码（凭据提交/后台核对用）
                    $payResult['identifier'] = $orderCode;
                    break;
                default:
                    // 创建支付实例并发起支付
                    $pay = $this->getPayInstance($channelName);
                    $pay->setPayPayment($payment);
                    $orderCode = $pay->makeOutTradeNo();
                    $payResult = $pay->create($orderCode, strval($payAmount), $frontUrl, $subject, $otherParams);
                    break;
            }

            if ($reuseCode !== '') {
                // 幂等复用：沿用已有待支付记录（同一识别码），不再新增支付记录
                // 但本次上下文仍需回写：礼包分期"阶段不同而金额相等"时会复用到上一阶段记录，
                // 若不刷新，记录里的 stage_amount/subject（订金/尾款）与收款账户会与实际不符。
                // 仅回写本次确有值的字段（order_info/payment_info 为空时保持记录原值，避免写坏 JSON 列）
                $refresh = [
                    'is_merge'    => $isMerge,
                    'channel'     => $channelName,
                    'update_time' => msectime(),
                ];
                if (!empty($orderInfo)) {
                    $refresh['order_info'] = json_encode($orderInfo);
                }
                if ($paymentInfo) {
                    $refresh['payment_info'] = json_encode($paymentInfo);
                }
                (new PayRecord())->where('id', (int)$pendingRecord['id'])->update($refresh);
                setErrLog(sprintf('支付提交幂等复用待支付记录 from_id=%s payment=%s paycode=%s', $fromId, $payment, $reuseCode));
            } else {
                $payRecordService->addRecord($order_type, $fromId, $payment, $amount, $payAmount, 1, $orderCode, $paymentInfo, $isMerge, $orderInfo, $channelName);
            }
            // 释放互斥锁（非线下渠道 $lockToken 为 null，方法内直接返回）
            $this->releasePaySubmitLock($lockKey, $lockToken);
            // 支付码（外部商户订单号/识别码）返回给前端，用于后续查单/轮询
            if ($orderCode !== null) {
                $payResult['paycode'] = $orderCode;
            }
            $response = res()->attr('type', 'out')->success($payResult, '发起支付');
        } else {
            $type = config('pay.type');
            $type_code = '';
            if (isset($type[$order_type])) {
                $type_code = $type[$order_type];
            }

            // 修改账户余额
            account($uid)->coinId($payment)->typeCode($type_code)->about($subject)->fromId($fromId)->fromUid($uid)->dec(true)->send($amount);

            // 特殊支付币种汇率处理
            $rate = (new CoinService())->rate(99, $payment);
            $payRecordService->addRecord($order_type, $fromId, $payment, $amount, $payAmount, $rate, null, null, $isMerge, $orderInfo);

            $response = res()->success();
        }
        return $response;
    }

    /**
     * 上传支付凭据
     * @param array $user
     * @param array $data
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function uploadPaymentVoucher(array $user, array $data)
    {
        // 参数验证
        $uid = $user['id'];
        $paymentType = $data['payment_type'] ?? '';
        $orderSn = $data['order_sn'] ?? '';
        $identifier = $data['identifier'] ?? '';
        $voucher = $data['voucher'] ?? '';

        // 检查必填参数
        if (empty($paymentType) || empty($orderSn) || empty($identifier) || empty($voucher)) {
            return res()->fail('参数不完整');
        }

        $payRecordService = new PayRecordService();
        $res = $payRecordService->checkIsPay($orderSn);
        if ($res) {
            return res()->fail('订单已支付', 8082);
        } else {
            $res = $payRecordService->checkIsRefundIng($orderSn);
            if ($res) {
                return res()->fail('订单退款处理中');
            }
        }
        /** @var PayRecord $info */
        $info = $payRecordService->getInfoByPaycode($identifier, $orderSn);
        if (empty($info)) {
            return res()->fail('订单支付记录查无信息');
        }
        if ($info->status == PayBusiness::TRADE_AUDITS) {
            return res()->fail('订单支付凭据审核中');
        }

        // 业务模块（决定后续更新哪张业务订单表）：以支付记录 from_table 为准，兜底用请求参数 payment_type。
        // 商品订单在 mall_order、课程订单在 course_order，此前硬编码 MallOrder 导致课程订单更新 0 行而误报失败。
        $module = $this->resolvePayModule($info->from_table ?? '', $paymentType);

        // 归属校验：支付记录对应的业务订单必须属于当前登录用户
        // （原实现 $uid 未参与任何校验，凭他人 order_sn + 识别码即可替他提交/篡改支付凭据）
        if (!$this->checkPayRecordOwner($module, $orderSn, $uid)) {
            setErrLog(sprintf('[安全审计]支付凭据提交越权拦截 uid=%s order_sn=%s module=%s', $uid, $orderSn, $module));
            return res()->fail('无权操作该订单', 8092);
        }

        // 使用事务确保数据一致性
        return Db::transaction(function () use ($info, $orderSn, $voucher, $module) {
            $res = false;
            if ($info->status == PayBusiness::TRADE_ING) {
                // 安全地更新payment_info，避免SQL注入
                $paymentInfo = json_decode($info->payment_info, true) ?: [];
                $paymentInfo['bankVoucher'] = $voucher;
                
                $res = $info->save([
                    'status' => PayBusiness::TRADE_AUDITS,
                    'payment_info' => json_encode($paymentInfo)
                ]);
                if($res) {
                    //对应订单修改状态为审核中（按模块分发：shop→mall_order、course→course_order）
                    $res = $this->markOrderAuditing($module, $orderSn);
                }
            } elseif ($info->status == PayBusiness::TRADE_FAIL_AUDITS) {
                // 审核失败：不支持"同一支付记录重新上传凭据"（与商城口径一致）。
                // 用户需重新发起支付——重新发起会生成新的支付记录与新的识别码，本条记录作为历史留痕保留；
                // 若此处仅更新 payment_info 而不改状态，记录会一直停在"审核失败"，
                // 后台审核入口要求记录为"审核中"，导致重传的凭据永远审不到（死路）。
                setErrLog(sprintf('支付凭据提交：记录已审核失败，拒绝重传 order_sn=%s paycode=%s', $orderSn, $info->paycode ?? ''));
                return res()->fail('该支付记录已审核失败，请重新发起支付');
            } elseif (in_array((int)$info->status, [PayBusiness::TRADE_CANCEL, PayBusiness::TRADE_CLOSED], true)) {
                // 取消(3)/已关闭(6)：该支付会话已结束（用户换支付方式或超时未支付），
                // 明确提示重新发起，避免落到"支付凭据提交失败"这种无从下手的信息。
                setErrLog(sprintf('支付凭据提交：记录已取消/关闭 order_sn=%s paycode=%s status=%s', $orderSn, $info->paycode ?? '', $info->status));
                return res()->fail('该支付记录已取消或已超时关闭，请重新发起支付');
            }
            if (!$res) {
                // 事务内必须抛异常回滚：原实现 return fail 不会触发回滚，
                // 会出现「支付记录已置为审核中、业务订单未同步、前端却收到失败」的脏数据，
                // 用户重试还会被「订单支付凭据审核中」挡住，且管理员侧无法判断凭据是否已提交。
                setErrLog(sprintf('支付凭据提交失败 order_sn=%s module=%s pay_record_id=%s status=%s', $orderSn, $module, $info->id ?? 0, $info->status ?? ''));
                throw new AppException('支付凭据提交失败');
            }
            return res()->success(null, '支付凭据提交成功，请等待审核');
        });
    }

    /**
     * 获取「订单 + 支付方式」维度的支付提交互斥锁
     *
     * 目的：线下渠道（103/104/106/107）的识别码按「订单 + 支付方式」幂等复用，
     * 而"查待支付记录 → 建记录"之间存在竞态（两个请求同时进入会各建一条待支付记录）。
     * 用 Redis NX 锁把这段临界区串行化（与课程进度上报锁同一写法）。
     *
     * 降级策略：Redis 异常或等待超时一律放行，绝不阻塞支付主流程
     * （最坏情况退回"可能产生重复待支付记录"，由幂等复用与清理逻辑兜底）。
     *
     * @param string $lockKey
     * @return string|null 锁 token；null=未取得锁（降级放行）
     */
    private function acquirePaySubmitLock(string $lockKey): ?string
    {
        if ($lockKey === '') {
            return null;
        }
        $token = msectime() . ':' . mt_rand(1000, 9999);
        $deadline = microtime(true) + self::SUBMIT_LOCK_WAIT;
        do {
            try {
                if (Redis::set($lockKey, $token, 'EX', self::SUBMIT_LOCK_TTL, 'NX')) {
                    return $token;
                }
            } catch (\Throwable $e) {
                setErrLog('支付提交锁不可用，降级放行：' . $e->getMessage());
                return null;
            }
            usleep(50000); // 50ms 后重试
        } while (microtime(true) < $deadline);

        setErrLog('支付提交锁等待超时，降级放行：' . $lockKey);
        return null;
    }

    /**
     * 释放支付提交互斥锁（token 匹配才删，避免误删他人锁；锁自带 TTL 兜底）
     *
     * @param string $lockKey
     * @param string|null $token
     * @return void
     */
    private function releasePaySubmitLock(string $lockKey, ?string $token): void
    {
        if ($lockKey === '' || $token === null) {
            return;
        }
        try {
            if ((string)Redis::get($lockKey) === $token) {
                Redis::del($lockKey);
            }
        } catch (\Throwable $e) {
            // 忽略：TTL 会自动释放
        }
    }

    /**
     * 校验支付记录对应的业务订单归属（防止越权提交他人订单的支付凭据）
     *
     * 订单号可能是子订单号（order_sn）或合单号（merge_order_no），商品订单需二者 OR 匹配
     * （闭包分组，避免 AND/OR 优先级导致归属条件失效）；课程订单无合单概念，仅按 order_sn 匹配。
     *
     * @param string $module shop|course
     * @param string $orderSn
     * @param int $uid
     * @return bool
     */
    private function checkPayRecordOwner(string $module, string $orderSn, int $uid): bool
    {
        switch ($module) {
            case 'shop':
                $order = (new MallOrder())->where(function ($query) use ($orderSn) {
                    $query->where('order_sn', $orderSn)->whereOr('merge_order_no', $orderSn);
                })->field('uid')->find();
                break;
            case 'course':
                $order = (new CourseOrder())->where('order_sn', $orderSn)->whereNull('del_time')->field('uid')->find();
                break;
            default:
                // 模块无法识别：订单归属无从校验，直接判定不通过
                return false;
        }
        return !empty($order) && (int)$order['uid'] === $uid;
    }

    /**
     * 解析支付业务模块（用于定位业务订单表）
     * @param string $fromTable 支付记录的 from_table（最可靠，如 mall_order / course_order）
     * @param string $paymentType 请求参数 payment_type（兜底，如 shop / course）
     * @return string shop|course|''（未知模块）
     */
    private function resolvePayModule(string $fromTable, string $paymentType): string
    {
        $tables = config('pay.area_table') ?: [];
        if ($fromTable !== '') {
            $area = array_flip($tables);
            if (isset($area[$fromTable])) {
                return (string)$area[$fromTable];
            }
        }
        return isset($tables[$paymentType]) ? (string)$paymentType : '';
    }

    /**
     * 业务订单标记为「支付凭据审核中」
     *
     * - shop（mall_order）：status=1=已付款待审核，同时还原退款状态，与历史逻辑一致；
     *   受影响行数为 0 不能直接判定失败（订单已在审核中时幂等重提会命中），故先查存在性与目标状态。
     * - course（course_order）：课程订单状态机仅有 待支付/已支付/已取消/已关闭，没有「审核中」态，
     *   因此保持 status=0（待支付）不动，重复支付由 CourseBusiness 依据支付记录的
     *   TRADE_AUDITS 状态拦截；此处只校验订单存在，避免订单号错误被静默放过。
     *
     * @param string $module
     * @param string $orderSn
     * @return bool
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    private function markOrderAuditing(string $module, string $orderSn): bool
    {
        switch ($module) {
            case 'shop':
                // think-orm v4 已不支持 where('a|b', ...) 快捷 OR 语法（字段名含 | 会在 Builder::parseKey
                // 抛 "not support data"），必须改用闭包 whereOr（与 checkPayRecordOwner 保持一致）
                $order = (new MallOrder())->where(function ($query) use ($orderSn) {
                    $query->where('order_sn', $orderSn)->whereOr('merge_order_no', $orderSn);
                })->find();
                if (empty($order)) {
                    setErrLog('支付凭据提交：商品订单不存在 order_sn=' . $orderSn);
                    return false;
                }
                // 已处于「已付款待审核」且未标记退款：幂等返回，避免 0 行更新被误判为失败
                if ((int)$order['status'] === PayBusiness::TRADE_AUDITS && (int)$order['status_re'] === 0) {
                    return true;
                }
                return (new MallOrder())->where(function ($query) use ($orderSn) {
                    $query->where('order_sn', $orderSn)->whereOr('merge_order_no', $orderSn);
                })->save([
                    'status' => PayBusiness::TRADE_AUDITS,
                    'status_re' => 0 //订单退款状态还原
                ]) > 0;
            case 'course':
                // 仅允许「待支付」订单提交凭据：订单被用户取消/超时关闭后提交凭据，
                // 会让管理员审核到一张不可支付的订单（审核通过时 success() 必然失败）
                $exists = (new CourseOrder())->where('order_sn', $orderSn)
                    ->where('status', CourseOrder::STATUS_PENDING)
                    ->whereNull('del_time')->count();
                if (!$exists) {
                    setErrLog('支付凭据提交：课程订单不存在或已取消/关闭 order_sn=' . $orderSn);
                    return false;
                }
                return true;
            default:
                setErrLog(sprintf('支付凭据提交：未识别的支付模块 module=%s order_sn=%s', $module, $orderSn));
                return false;
        }
    }

    /**
     * 订单支付状态查询
     * @param array $user
     * @param array $data
     * @return CHttpResponse
     * @throws AppException
     * @throws BusinessException
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getStatus(array $user, array $data)
    {
        //$uid = $user['id'];
        $orderSn = $data['order_sn'];
        //$paymentType = $data['payment_type'];

        $payRecordService = new PayRecordService();
        
        // 检查是否已经支付
        $isPay = $payRecordService->checkIsPay($orderSn);
        
        // 获取支付记录
        $payList = $payRecordService->getOrderPayList($orderSn);
        
        // 构建支付状态数据
        $paymentStatus = [];
        if (!$payList->isEmpty()) {
            foreach ($payList as $record) {
                $paymentStatus[] = [
                    'payment_id' => $record->payment,
                    'status' => $record->status,
                    'amount' => $record->amount,
                    'create_time' => $record->create_time,
                    'pay_time' => $record->pay_time,
                ];
            }
        }
        
        // 确定订单整体支付状态
        $overallStatus = 'unpaid'; // 默认未支付
        if ($isPay) {
            $overallStatus = 'paid'; // 已支付
        } elseif (!empty($paymentStatus)) {
            // 检查是否有支付中的记录
            $hasProcessing = false;
            foreach ($paymentStatus as $status) {
                if ($status['status'] == 1) { // 假设1表示支付中
                    $hasProcessing = true;
                    break;
                }
            }
            if ($hasProcessing) {
                $overallStatus = 'processing'; // 支付中
            }
        }
        
        return res()->success([
            'order_sn' => $orderSn,
            'overall_status' => $overallStatus,
            'payment_status' => $paymentStatus,
        ], '查询成功');
    }

    /**
     * 获取支付记录状态
     *
     * 主动查单兜底：本地记录仍为「待支付」且通道支持查单时，先向支付平台确认一次结果，
     * 避免异步通知丢失导致用户停留在收银台/结果页一直看到「待支付」。
     * 触发受 Redis 退避表限制（同一支付码最快 10 秒一次），且仅在支付记录归属当前用户时执行；
     * 查单异常已由兜底服务内部消化，不影响状态查询响应。
     */
    public function getPayRecordStatus($uid, $paycode) {
        try {
            (new PayQuerySyncService())->syncByPaycode((string)$paycode, (int)$uid);
        } catch (\Throwable $e) {
            setErrLog('支付状态查询触发主动查单异常 paycode=' . $paycode, $e);
        }

        $payRecordModel = new PayRecord();
        $payStatus = $payRecordModel->getPayRecordStatus($uid, $paycode);
        return res()->success([
            'overall_status' => $payStatus
        ], '查询成功');
    }
    
    /**
     * 验证交易密码
     * @param int $uid 用户ID
     * @param array $payment 支付方式列表
     * @param string|null $safePwd 交易密码
     * @throws AppException
     */
    private function verifySafePassword(int $uid, array $payment, ?string $safePwd, string $orderSn = ''): void
    {
        $outCoins = arrConfig()->getParam('outside_coin') ?? [];
        $outCoinsIds = array_keys((array)$outCoins);
        $needSafePwd = false;

        // 检查是否需要交易密码
        foreach ($payment as &$item) {
            // 防御：payment 元素可能是对象（JSON 解码未带 true 所致），统一归一化为数组
            if (is_object($item)) {
                $item = (array)$item;
            }
            if (!is_array($item) || !isset($item[0])) {
                continue;
            }
            $paymentId = $item[0];

            // 交易密码触发条件：只要使用了「非外部支付币种」（即平台账户/余额币种）即要求验证。
            // 不再依赖客户端传入的金额是否大于0——金额可能为空/null（由服务端自动计算扣减，
            // 如 [coin_id, null, null] 这类"全额扣余额"场景），仅以币种类型作为判断依据，避免漏校验。
            if (!in_array($paymentId, $outCoinsIds)) {
                $needSafePwd = true;
                break;
            }
        }
        unset($item);

        // 任何账户/余额类支付都必须校验交易密码，杜绝配置误列或边界异常导致的放行
        if ($needSafePwd) {
            if (empty($safePwd)) {
                setErrLog('[安全审计]交易密码为空被拦截 uid=' . $uid . ' order_sn=' . $orderSn);
                throw new AppException('交易密码不能为空');
            }

            /** @var UserService $user */
            $user = user($uid);
            if ($user->verifySafePasswd($safePwd) === false) {
                setErrLog('[安全审计]交易密码错误 uid=' . $uid . ' order_sn=' . $orderSn);
                throw new AppException('交易密码错误');
            }
        }
    }
}