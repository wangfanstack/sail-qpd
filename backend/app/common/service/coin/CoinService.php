<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/8/1
 * Time: 12:17
 */

namespace app\common\service\coin;

use app\common\model\system\SystemCoin;
use app\common\model\system\SystemRate;
use support\exception\BusinessException;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;

class CoinService
{
    public function getInfo($coinId)
    {
        return (new SystemCoin())->withoutField(['create_time', 'update_time', 'del_time'])->find($coinId);
    }

    /**
     * 币种汇率
     * @param $f_coin
     * @param $t_coin
     * @return float
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function rate($f_coin, $t_coin = 99)
    {
        $rateModel = new SystemRate();
        $list = $rateModel->field('f_coin_id,rate')->order(['f_coin_id' => 'asc'])->select();
        $f_coin_rmb = 1;
        $t_coin_rmb = 1;
        $get_2 = 0;
        foreach ($list as $key => $item) {
            if ($item['f_coin_id'] == $f_coin) {
                $f_coin_rmb = $item['rate'];
                $get_2++;
            }
            if ($item['f_coin_id'] == $t_coin) {
                $t_coin_rmb = $item['rate'];
                $get_2++;
            }
            if ($get_2 >= 2) break;//找到来源币种和目标币种汇率后跳出for
        }
        if ($t_coin_rmb <= 0) {
            return floatval(0);
        }
        $rate = div($f_coin_rmb, $t_coin_rmb, 10);
        return floatval($rate);
    }

    /**
     * 获取币种名称
     * @return array
     * @throws BusinessException
     */
    public function getNames()
    {
        $coins = SystemCoin::where(['status'=>1])->field('id,name_en,name_cn')->order(['id' => 'asc'])->column('name_cn', 'id');
        //外部支付币种
        $outCoins = arrConfig()->getParam('outside_coin');
        foreach ($outCoins as $key => $item) {
            $coins[$key] = $item;
        }
        return $coins;
    }
}