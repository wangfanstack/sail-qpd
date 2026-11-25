<?php

namespace app\api\model\pay;
use app\common\model\pay\PayPayment as CPayPayment;

class PayPayment extends CPayPayment
{
    /**
     * 获取专区类型对应的支付方式
     * @param string $area_code //专区类型
     * @param array $order
     * @param int $status  0查询所有无论是开启还是关闭状态的支付方式
     * @return array
     */
    public function getPaymentType(string $area_code = '', array $order = ['sort' => 'asc'], int $status = 1): array
    {
        try {
            $where = [];
            if (!empty($area_code)) {
                $where[] = ['area_code', '=', $area_code];
            }
            if (!empty($status)) {
                $where[] = ['status', '=', $status];
            }
            return self::where($where)->order($order)->group('coin_id')->column('title','coin_id');
        } catch (\Exception $ex) {
            setErrLog('getPaymentType', $ex);
            return [];
        }
    }

}