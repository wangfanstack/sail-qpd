<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/21
 * Time: 15:04
 */

namespace app\admin\service\pay;

use app\admin\model\pay\PayPayment;
use app\admin\model\system\SystemCoin;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;
use app\common\service\coin\CoinService;
use support\Log;

class PaymentService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new PayPayment();
    }

    public function getList($data)
    {
        $tab = $data['tab'] ?? 'shop';
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        $where[] = ['area_code', '=', $tab];
        $result = $this->model->order($this->model->sort)->where($where)->paginate($limit);
        $result = $result->toArray();
        $list = $result['data'];
        if($list){
            $config = arrConfig()->getParams(['show_app','outside_coin']);
            $appArr = $config['show_app'];
            $outsideCoinArr = $config['outside_coin'];
            $SystemCoinModel = new SystemCoin();
            $coinList = $SystemCoinModel->column('name_cn','id');
            if($coinList){
                foreach ($outsideCoinArr as $key => $item) {
                    $coinList[$key] = $item;
                }
            }
            foreach ($list as $key => $item) {
                $item['ratio'] = floatval($item['ratio']);
                $item['coin_name'] = $coinList[$item['coin_id']] ?? '';
                $item['app_name'] = '';
                $item['payment_name'] = '';
                if ($item['app']) {
                    $appIds = json_decode($item['app'], true);
                    if (empty($appIds)) {
                        $appIds = [];
                    }
                    foreach ($appArr as $k => $v) {
                        if (in_array($k, $appIds)) {
                            $item['app_name'] .= ',' . $v;
                        }
                    }
                    $item['app_name'] = trim($item['app_name'],',');
                }
                if ($item['t_coin_id']) {
                    // 兼容 think-orm v4（JSON 列自动解码为数组）与旧版（JSON 字符串）两种情况
                    $toCoin = is_array($item['t_coin_id'])
                        ? $item['t_coin_id']
                        : json_decode($item['t_coin_id'], true);
                    if (empty($toCoin) || !is_array($toCoin)){
                        $toCoin = [];
                    }
                    foreach ($coinList as $k => $val) {
                        if (in_array($k, $toCoin)) {
                            $item['payment_name'] .= ',' . $val;
                        }
                    }
                    $item['payment_name'] = trim($item['payment_name'],',');
                }
                $list[$key] = $item;
            }
        }
        $result['data'] = $list;
        return res()->success($result);
    }

    public function add($data)
    {
        $ratio = 0;
        $app = $data['app'] ?? [];
        $t_coin_id = $data['t_coin_id'] ?? [];
        $t_coin_arr = [];
        if(!empty($t_coin_id)){
            foreach ($t_coin_id as $item) {
                if (!empty($item)) {
                    $t_coin_arr[] = $item;
                }
            }
            $ratio = $data['ratio'] ?? 0;
        }
        if(isset($data['ratio'])){
            $data['ratio'] = $ratio;
        }
        // 将app数组中的元素转换为字符串类型，并转换为索引数组
        $app = array_map('strval', $app);
        $app = array_values($app);
        $data['app'] = json_encode($app);
        $data['t_coin_id'] = json_encode($t_coin_arr);
        if ($this->model->where('title', $data['title'])->where('area_code', $data['area_code'])->whereNull('del_time')->find()) {
            return res()->fail('标题已存在');
        }
        $res = $this->model->insertAuto($data);
        if (!$res) {
            return res()->fail('添加失败');
        }
        return res()->success(null, '添加成功');
    }

    public function getAddInfo($id=0) {
        $data = [];
        $config = arrConfig()->getParams(['pay_type_model','show_app','outside_coin']);
        $data['appArr'] = $config['show_app'];
        $data['areaCodeArr'] = $config['pay_type_model'];
        $outsideCoinArr = $config['outside_coin'];
        $SystemCoinModel = new SystemCoin();
        $coinList = $SystemCoinModel->where('status','=', 1)->column('name_cn','id');
        if($coinList){
            foreach ($outsideCoinArr as $key => $item) {
                if($key != 99){
                    $coinList[$key] = $item;
                }
            }
        }
        $data['coinList'] = $coinList;
        if($id){
            $info = $this->model->find($id);
            if (empty($info)) {
                return res()->fail('数据不存在');
            }
            $info = $info->toArray();
            $info['app'] = json_decode($info['app'],true) ?? [];
            $info['t_coin_id'] = json_decode($info['t_coin_id'],true) ?? [];
            if(!is_array($info['t_coin_id'])){
                $info['t_coin_id'] = [];
            }
            $data['info'] = $info;
        }
        return $data;
    }

    public function save($data)
    {
        $id = $data['id'];
        $info = $this->model->find($id);
        if (empty($info)) {
            return res()->fail('数据不存在');
        }
        $exist = $this->model->where('title', $data['title'])->where('area_code', $data['area_code'])->whereNull('del_time')->where('id', '<>', $info['id'])->count();
        if ($exist) {
            return res()->fail('标题已存在，请重新输入');
        }
        $ratio = 0;
        $t_coin_id = $data['t_coin_id'] ?? [];
        $app = $data['app'] ?? [];
        $t_coin_arr = [];
        if(!empty($t_coin_id)){
            foreach ($t_coin_id as $item) {
                if (!empty($item)) {
                    $t_coin_arr[] = $item;
                }
            }
            $ratio = $data['ratio'] ?? 0;
        }
        if(isset($data['ratio'])){
            $data['ratio'] = $ratio;
        }
        if(!isset($data['status'])){
            $data['status'] = 0;
        }
        // 将app数组中的元素转换为字符串类型，并转换为索引数组
        $app = array_map('strval', $app);
        $app = array_values($app);
        $data['app'] = json_encode($app);
        $data['t_coin_id'] = json_encode($t_coin_arr);
        $res = $info->save($data);
        if (!$res) {
            return res()->fail('保存失败');
        }
        return res()->success(null, '保存成功');
    }

    public function getPaymentName()
    {
        $list = (new CoinService())->getNames();
        $result = [];
        foreach ($list as $coinId => $coinName) {
            $result[] = ['id' => $coinId, 'name' => $coinName];
        }
        return res()->success($result);
    }
    public function getPaymentCoin()
    {
        $outsideCoinArr = arrConfig()->getParam('outside_coin');
        $SystemCoinModel = new SystemCoin();
        $coinList = $SystemCoinModel->where(['status'=>1])->field('id,name_cn')->select();
        if($coinList){
            $coinList = $coinList->toArray();
            foreach ($outsideCoinArr as $key => $item) {
                if($key != 99){
                    $coinList[] = ['id'=>$key,'name_cn'=>$item];
                }
            }
        }
        return res()->success($coinList);
    }

}