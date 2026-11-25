<?php

namespace app\queue\redis\fast;

use app\common\model\mall\MallExpressInfo;
use app\common\service\KdniaoService;
use support\Log;

class Express
{
    /**
     * Notes:同步物流
     * @return bool
     */
    public static function syncExpress() {
        try {
            $config = sysConfig('logistic');
            $logistic_type = $config['logistic_type'] ?? 0;//0=免费、1=收费
            $logistic_free_num = $config['logistic_free_num'] ?? 5;
            $logistic_url = $config['logistic_url'] ?? '';
            $EBusinessID = $config['EBusinessID'];
            $appKey = $config['appKey'];
            if($logistic_type != 1){
                $is_set = false;
                for($i=1; $i<=$logistic_free_num; $i++){
                    if(!empty($config['EBusinessID'.$i]) && !empty($config['appKey'.$i])){
                        $is_set = true;
                        break;
                    }
                }
                if (!$is_set) {
                    Log::error('未配置物流查询接口商户信息');
                    return false;
                }
            }else{
                if(empty($EBusinessID) || empty($appKey)) {
                    Log::error('未配置物流查询接口商户信息');
                    return false;
                }
            }
            $ex_model = new MallExpressInfo();
            $e_where = [
                ['o.status', '=', 3]
            ];
            $ex_list = $ex_model->alias('e')
                ->join(['mall_ship' => 's'], 's.id = e.ship_id','left')
                ->join(['mall_ship_order' => 'so'], 'so.ship_id = e.ship_id','left')
                ->join(['mall_order' => 'o'], 'o.id = so.order_id','left')
                ->field('e.*,o.shipping_tel,s.quantity,s.ship_time,s.rec_time,o.order_sn')
                ->where($e_where)->order(['e.create_time'=>'desc', 'id'=>'desc'])->select();;
            if(!$ex_list){
                Log::error('当前没有发货的物流信息');
                return false;
            }

            $ex_list = $ex_list->toArray();
            $num = count($ex_list);
            $n_count = 0;
            foreach ($ex_list as $info) {
                $tail_number = '';
                if ($info['express_number'] == 'SF') {
                    $tail_number = substr((string)($info['shipping_tel'] ?? ''), -4);//顺丰需要用户手机号后4位
                }

                $result = [];
                $Success = false;
                $Reason = '';
                $State = 0;
                $k_data = [
                    'appKey' => $appKey,
                    'EBusinessID' => $EBusinessID,
                    'logistic_url' => $logistic_url,//接口地址
                    'orderCode' => $info['order_sn'],//订单编号
                    'shipperCode' => $info['express_number'],//快递公司编码
                    'logisticCode' => $info['courier_number'],//快递单号
                    'customerName' => $tail_number,//顺丰=>用户手机号后4位
                ];
                if ($logistic_type == 1) {
                    $result = (new KdniaoService())->getTracesInfo($k_data);
                    $Success = $result['Success'] ?? '';
                    $Reason = $result['Reason'] ?? '';
                    $State = $result['State'] ?? '';
                } else {
                    for ($index = 1; $index <= $logistic_free_num; $index++) {
                        // 动态获取快递鸟账号
                        $EBusinessID = $config["EBusinessID{$index}"];
                        $appKey = $config["appKey{$index}"];
                        // 如果快递鸟账号没有填写 则查找下一个
                        if (empty($appKey) && empty($EBusinessID)) {
                            Log::error('请设置快递鸟免费账号' . $index . '的信息');
                            continue;
                        }
                        //拿新的免费账号数据
                        $k_data['appKey'] = $appKey;
                        $k_data['EBusinessID'] = $EBusinessID;

                        $result = (new KdniaoService())->getTracesInfo($k_data);
                        $Success = $result['Success'] ?? '';
                        $Reason = $result['Reason'] ?? '';
                        $State = $result['State'] ?? '';
                        // 如果错误信息中不包含上限和超过 就算是正常的账号
                        if ($Success == true || strpos($Reason, '上限') === false || strpos($Reason, '超过') === false) {
                            break;
                        }
                    }
                }

                if(!empty($result)) {
                    $data = [];
                    $data['time'] = formatTime(time());
                    $data['about'] = $Success === true ? '' : $Reason;
                    if ($Success === true && $State !== 0) {
                        $data['status'] = $State;
                        $data['info'] = json_encode($result);
                    }
                    $re = $ex_model->where(['id' => $info['id']])->save($data);
                    if (!$re) {
                        $n_count++;
                    }
                }else{
                    $n_count++;
                }
            }

            if($n_count == 0){
                return true;
            }elseif($n_count < $num){
                Log::error('当前订单物流信息共'.$num.'条，同步失败'.$n_count.'条');
                return true;
            }else{
                Log::error('当前订单物流信息同步失败');
                return false;
            }
        } catch (\Exception $e) {
            Log::error($e->getMessage());
            return false;
        }
    }
}