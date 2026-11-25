<?php

namespace app\admin\service\finance;

use app\admin\model\finance\FinanceWater;
use app\admin\model\system\SystemCoin;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;
use app\common\model\system\SystemWaterType;


class WaterService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new FinanceWater();
        $this->model->relationSearch = true;
    }

    public function waterCoin()
    {
        $coinArr = (new SystemCoin())->where(['status'=>1])->order(['fin_sort'=>'asc', 'sort'=>'asc', 'id'=>'asc'])->field('id,name_cn')->select();
        return $coinArr;
    }

    /**
     * 重写获取列表
     * @param $data
     * @return \app\common\service\CHttpResponse
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function getList($data)
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        $typeArr = (new SystemWaterType())->column('name','code');
        $coin_model = new SystemCoin();
        $coin_id = $data['coin_id'] ?? '';
        $c_info = [];
        if (!empty($coin_id)) {
            $c_info = $coin_model->find($coin_id);
        }
        if (empty($c_info)) {
            $c_info = $coin_model->order(['fin_sort' => 'asc', 'sort' => 'asc', 'id' => 'asc'])->find();
        }
        $water_suffix = '_'.$c_info['name_en'];
        $places = $c_info['places'];
        $result = $this->model->setSuffix($water_suffix)->withJoin(['user'])->where($where)->order(['create_time'=>'desc'])->paginate($limit)
            ->each(function ($item) use($typeArr, $places){
                $str = '';
                if($item['class'] == 2){
                    $str = '【锁仓】';
                }
                /** @var FinanceWater $item */
                // 类型名兜底：若 system_water_type 未登记该 code（如新增业务类型漏建种子），
                // 显示原始 code 而不是抛 Undefined array key 导致整页 500
                // （课程模块的 courseOrderPay/coursePoint 曾触发该报错，种子见 sql/course_module.sql 第 20 节）。
                $item->type_code = ($typeArr[$item['type_code']] ?? $item['type_code']) . $str;
                $item->amount = number_format($item['amount'] ?? 0, $places, '.', '');
                $item->balance = number_format($item['balance'] ?? 0, $places, '.', '');
            });
        return res()->success($result);
    }
}