<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/8/1
 * Time: 17:52
 */

namespace app\common\service\pay;

use app\common\exceptions\AppException;
use app\common\model\pay\PayPayment;
use app\common\service\CHttpResponse;
use app\common\service\coin\CoinService;
use support\exception\BusinessException;
use think\Collection;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\db\Query;

class PaymentService
{
    /** 支付方式名称映射缓存（coin_id => 名称），实例级缓存，避免列表逐行查询 */
    private ?array $paymentNameMapCache = null;

    /**
     * @param string $area 支付模块
     * @param int $app 显示端
     * @param int|null $coin_id 支付币种
     * @return PayPayment[]|array|Collection|Query[]|\think\model\Collection
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getPaymentList(string $area, int $app, int $coin_id = null)
    {
        $model = new PayPayment();
        $where = [
            'area_code'=>$area,
            'status'=>1
        ];
        if ($coin_id) {
            $where[] = ['coin_id', '=',$coin_id];
        }
        $whereRaw = 'JSON_CONTAINS(app,JSON_ARRAY("' . $app . '"))';
        $list = $model->where($where)->whereRaw($whereRaw)->withoutField('id,app,area_code,create_time,update_time,del_time')
            ->order('sort', 'desc')
            ->order('create_time', 'asc')
            ->select();
        return $list;
    }

    /**
     * 支付方式名称映射（coin_id => 展示名称），供订单详情/后台展示统一口径。
     *
     * 注意：coin_id 与"渠道"不是一一对应关系（1=余额、2=积分、3=复销账户、100/101/...=外部渠道），
     * 展示名称一律以配置为准，禁止在业务代码里硬编码 id => 名称映射。
     *
     * 优先级：pay_payment.title（后台维护的支付方式名称） > system_coin.name_cn / outside_coin 配置名。
     */
    public function paymentNameMap(): array
    {
        if ($this->paymentNameMapCache !== null) {
            return $this->paymentNameMapCache;
        }

        $map = [];
        try {
            // 支付方式管理里配置的名称优先（含微信支付/支付宝支付/扫码支付等外部渠道）
            foreach ((new PayPayment())->field('coin_id,title')->select() as $row) {
                $coinId = (int)$row['coin_id'];
                $title = trim((string)$row['title']);
                if ($coinId > 0 && $title !== '') {
                    $map[$coinId] = $title;
                }
            }
        } catch (\Throwable $e) {
            // 表结构/数据异常：忽略，走币种表兜底
        }

        try {
            // 平台币种（余额/积分/复销账户等）与外部渠道配置兜底
            foreach ((new CoinService())->getNames() as $coinId => $name) {
                $coinId = (int)$coinId;
                if (isset($map[$coinId])) {
                    continue;
                }
                if (is_array($name)) {
                    $name = (string)reset($name);
                }
                $name = trim((string)$name);
                if ($name !== '') {
                    $map[$coinId] = $name;
                }
            }
        } catch (\Throwable $e) {
            // outside_coin 等配置缺失：保留已有映射
        }

        return $this->paymentNameMapCache = $map;
    }

    /**
     * 单个支付方式的展示名称（未知 coin_id 返回空串，由调用方决定兜底文案）
     */
    public function paymentName(int $coinId): string
    {
        if ($coinId <= 0) {
            return '';
        }
        $map = $this->paymentNameMap();
        return $map[$coinId] ?? '';
    }


    /**
     * 转换支付方式金额
     * @param $uid
     * @param array $payment [[支付方式、实际支付金额、支付金额]]
     * @param $payAmount /订单支付金额
     * @return array
     * @throws AppException
     * @throws BusinessException
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function convertPaymentAmount($uid, array $payment, $payAmount): array
    {

        $coinService = new CoinService();
        $outCoins = arrConfig()->getParam('outside_coin');
        $outCoinsIds = array_keys($outCoins);
        $shengyu = bcNum($payAmount);
        foreach ($payment as &$value) {
            // 客户端可能只传 [coinId] 或 [coinId, finish]（扫码支付选外部币种时常见），
            // 补齐到 3 个元素，避免 list() 解构出 undefined offset 与 null 参与金额运算
            $value = array_pad(array_values((array)$value), 3, null);
            list($coinId, $finish, $amount) = $value;
            $coinId = (int)$coinId;
            if (!in_array($coinId, $outCoinsIds)) {
                // 两者都为空情况下，默认使用账户
                if (is_null($finish) && is_null($amount)) {
                    $amount = -1;
                }
                // 特殊支付币种汇率处理
                switch ($coinId) {
                    default:
                        $rate = $coinService->rate($coinId);
                }

                $coinInfo = $coinService->getInfo($coinId);
                if (empty($coinInfo)) {
                    throw new AppException('支付币种不存在：coin_id=' . $coinId);
                }
                // 汇率为 0 时无法在"应付金额 ↔ 币数量"之间换算：继续执行会把币数量算成 0
                // （甚至触发除零致命错误），直接失败并暴露配置问题（币种汇率未配置/被配成 0）。
                if ($rate <= 0) {
                    throw new AppException('币种汇率未配置或为0，无法换算支付金额：coin_id=' . $coinId);
                }
                // 币种小数位：配置缺失时按 2 位兜底，避免把 null 传给 bc* 函数的 int 参数
                $places = (int)($coinInfo['places'] ?? 2);

                if ($amount !== null) {
                    $balance = account($uid)->coinId($coinId)->balance();
                    if ($amount == -1) {
                        $amount = $balance;
                    }
                    if ($rate != 0) {
                        $finish = mul($amount, $rate, $places);
                    }
                    if ($finish >= $shengyu) {
                        $amount = div($shengyu, $rate, $places);
                        $finish = $shengyu;
                    }
                } else {
                    if ($rate != 0) {
                        $amount = div($finish, $rate, $places);
                    }
                }
            } else {
                if ($amount !== null) {
                    $finish = $amount;
                } else {
                    $amount = $finish;
                }
            }
            $shengyu = sub($shengyu, $finish, 2);
            $value = [$coinId, floatval($finish), floatval($amount)];
        }
        $shengyu = add($shengyu, 0, 2);
        foreach ($payment as &$value) {
            list($coinId, $finish, $amount) = $value;
            if (in_array($coinId, $outCoinsIds)) {
                $finish = $amount = $shengyu;
                $value = [$coinId, floatval($finish), floatval($amount)];
            }
        }
        return $payment;
    }

    /**
     * 支付检查
     * @param int $uid
     * @param array $payment 支付方式
     * @param int|float $payAmount 支付金额 订单金额
     * @param string $payModule 支付模块
     * @param int $platform 客户端
     * @return CHttpResponse
     * @throws AppException
     * @throws BusinessException
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function checkPay(int $uid, array $payment, int|float $payAmount, string $payModule, int $platform)
    {
        $payTypeList = $this->getPaymentList($payModule, $platform);
        $payTypeList = $payTypeList->toArray();
        setErrLog('支付方式');
        setErrLog(json_encode($payTypeList));

        $coins = array_column($payTypeList, 'coin_id');
        $payTypeList = array_combine($coins, $payTypeList);
        $coinTitle = array_column($payTypeList, 'title', 'coin_id');

        //外部支付币种
        $outCoins = arrConfig()->getParam('outside_coin');
        $outCoinsIds = array_keys($outCoins);

        $coinService = new CoinService();

        $mainCoinId = 0;
        $result = [];

        // 循环支付方式进入
        foreach ($payment as $index => $value) {
            // 与 convertPaymentAmount 保持一致：补齐 [coinId] / [coinId, finish] 的缺位，避免解构出 null
            $value = array_pad(array_values((array)$value), 3, null);
            list($coinId, $finish, $amount) = $value;
            $coinId = (int)$coinId;

            // 币种名称兜底：客户端可能传入配置中不存在的币种 ID，
            // 直接取 $coinTitle[$coinId] 会触发 Undefined array key 并被打成 500
            $coinName = $coinTitle[$coinId] ?? ('币种' . $coinId);

            if ($index == 0) { //主支付方式
                if (!in_array($coinId, $coins)) {
                    return res()->fail($coinName . '支付方式不可用', 8085);
                }
                $mainCoinId = $coinId;
            } else {//辅支付方式
                if (!isset($payTypeList[$mainCoinId]) || (isset($payTypeList[$mainCoinId]['t_coin_id']) && empty($payTypeList[$mainCoinId]['t_coin_id']))) {
                    return res()->fail($coinName . '支付方式不可用', 8085);
                }
                // t_coin_id 可能为 null（未配置组合支付），直接 json_decode 会触发 Deprecated
                $groupCoins = json_decode((string)($payTypeList[$mainCoinId]['t_coin_id'] ?? ''), true);
                if (empty($groupCoins) || !in_array($coinId, $groupCoins)) {
                    return res()->fail($coinName . '支付方式不可用', 8085);
                }
            }

            $rate = 1;
            if (!in_array($coinId, $outCoinsIds)) { //平台币支付
                $status = 1;
                if ($amount > 0) { // 主次支付时 支付金额为0则不需要判断余额是否不足
                    $balance = account($uid)->coinId($coinId)->balance(); //账户余额
                    if ($amount > $balance) {
                        return res()->fail($coinName . '余额不足', 8018);
                    }
                    // 特殊支付币种汇率处理
                    switch ($coinId) {
                        default:
                            $rate = $coinService->rate($coinId);
                    }
                } elseif (comp($finish, 0) == 1) {
                    // 应付金额 > 0 但换算出的"币数量"≤ 0：要么余额为 0，要么汇率/精度把金额换算成了 0。
                    // 必须判失败（余额不足语义），绝不能进入"扣 0 个币"的流程——
                    // 历史问题：扣 0 → MySQL 影响 0 行 → 误报「更新用户账户余额失败」，且不扣款却可能放出权益。
                    $balance = account($uid)->coinId($coinId)->balance();
                    return res()->fail(
                        comp($balance, 0) == 1 ? $coinName . '余额不足' : $coinName . '支付金额换算异常，请检查币种汇率/精度配置',
                        8018
                    );
                }
            } else {
                $pay_max = 0;
                /*2026-2-25此处不再判断开关状态*/
                /*$system = sysConfig('pay');
                switch ($coinId) {
                    case 100:
                        if ($system['pay_wechat'] == 0) {
                            return res()->fail($coinName . '支付未开启', 8087);
                        }
//                        $pay_max = $system['wechat_pay_max'];
                        break;
                    case 101:
                        if ($system['pay_alipay'] == 0) {
                            return res()->fail($coinName . '支付未开启', 8087);
                        }
//                        $pay_max = $system['alipay_pay_max'];
                        break;
                }*/

//                //获取后台设置支付限额
//                if ($pay_max > 0 && $finish > $pay_max) {
//                    return return_fail(8088); //单笔支付金额超限
//                }
                $status = 0;
            }

            $reData['status'] = $status;
            $reData['rate'] = $rate;
            $reData['payMoney'] = $finish;
            $result[] = $reData;
        }

        $pay_money = array_sum(array_column($result, 'payMoney'));

        if (comp($pay_money, $payAmount) == -1) {
            return res()->fail('余额不足，请重新选择支付方式', 8089);
        }

        return res()->success($result);

    }
}