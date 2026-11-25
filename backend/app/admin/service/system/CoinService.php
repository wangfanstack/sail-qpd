<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/21
 * Time: 15:04
 */

namespace app\admin\service\system;

use app\admin\model\finance\FinanceWater;
use app\admin\model\system\SystemCoin;
use app\admin\model\system\SystemConfig;
use app\admin\model\Users;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;
use app\common\exceptions\AppException;
use app\common\model\user\UserAccount;
use app\common\service\CHttpResponse;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\facade\Db;

class CoinService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new SystemCoin();
        $this->isPage = false;
    }

    /**
     * 定制列表
     * @param $data
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getList($data)
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        $listModel = $this->model->order($this->model->sort)->where($where);
        $CoinType = arrConfig()->getParam('coin_type');
        if ($this->isPage === true) {
            $result = $listModel->paginate($limit);
        } else {
            $result = $listModel->select();
        }
        $result = $result->each(function ($item) use ($CoinType) {
            if (isset($CoinType[$item['type']])) {
                $item['type'] = $CoinType[$item['type']];
            }
        });
        return res()->success($result);
    }

    public function add($data)
    {
        if ($this->model->find($data['id'])) {
            return res()->fail('币种Id已存在');
        }
        if ($this->model->where('name_en', $data['name_en'])->find()) {
            return res()->fail('币种名称已存在');
        }
        Db::startTrans();
        try {
            $res = $this->model->insertAuto($data);
            if (!$res) {
                throw new AppException('添加币种失败');
            }
            $res = (new FinanceWater())->createTable($data['name_en'], $data['name_cn']);
            if (!$res) {
                throw new AppException('添加账户流水表失败');
            }
            Db::commit();
        } catch (\Exception $exception) {
            Db::rollback();
            setErrLog($exception);
            return res()->fail('添加币种失败');
        }
        return res()->success(null, '添加成功');
    }

    public function save($data)
    {
        $id = $data['id'];
        $info = $this->model->find($id);
        if (empty($info)) {
            return res()->fail('数据不存在');
        }
        $exist = $this->model->where('name_en', $data['name_en'])->where('id', '<>', $info['id'])->count();
        if ($exist) {
            return res()->fail('币种名称已存在，请重新输入');
        }
        $res = $info->save($data);
        if (!$res) {
            return res()->fail('保存失败');
        }
        return res()->success(null, '保存成功');
    }

    /**
     * 同步用户账户
     * @param $coin_id
     * @return \app\common\service\CHttpResponse
     * @throws \think\db\exception\DbException
     */
    public function sync($coin_id)
    {
        $uidArr = (new Users())->column('id'); //获取所有的用户id
        //判断币种是否可用
        $info = $this->model->find($coin_id);
        if(!$info){
            return res()->fail('币种不存在');
        }
        if(!$info['status']){
            return res()->fail('关闭状态不允许同步');
        }
        $accountModel = new UserAccount();
        $list = array();
        foreach ($uidArr as $item){
            //先查询是否存在
            $where = [
                ['uid', '=', $item],
                ['coin_id', '=', $coin_id]
            ];
            $has = $accountModel->where($where)->count();
            if($has > 0){ //已存在，跳过
                continue;
            }
            $data = array();
            $data['uid'] = $item;
            $data['coin_id'] = $coin_id;
            $data['create_time'] = msectime();
            $list[] = $data;
        }
        if(empty($list)){
            return res()->fail('没有需要同步的账户');
        }
        $re = $accountModel->insertAll($list);
        if ($re >= 0) {
            $coinData['active'] = 1;
            $this->model->where('id', $coin_id)->save($coinData);
        }
        return res()->success(null, '同步成功');
    }

    /**
     * 扩展配制列表
     * @param $id /币种id
     * @return \app\common\service\CHttpResponse
     * @throws \support\exception\BusinessException
     */
    public function extendList($coin_id)
    {
        $coin_name = $this->model->where('id', $coin_id)->value('name_cn');
        $config = arrConfig()->getParams('coin_extend,recharge_type,transform_coin');
        $extendList = $config['coin_extend'];
        $rechargeType = $config['recharge_type'];
        $transform_coin = $config['transform_coin'];
        $list = [];
        $sModel = new SystemConfig();
        foreach ($extendList as $key=>$item){
            $nItem = [];
            $nItem['coin_id'] = $coin_id;
            $nItem['coin_name'] = $coin_name;
            $nItem['code'] = $key;
            $nItem['name'] = $item;
            $nItem['type'] = -1;
            $nItem['type_name'] = '';
            $nItem['to_coin_id'] = -1;
            $nItem['to_coin_name'] = '';
            if($key == 'recharge'){ //充值
                if(count($rechargeType) > 0){
                    foreach ($rechargeType as $k => $v) {
                        $nItem['type'] = $k;
                        $nItem['type_name'] = $v;
                        $id = $sModel->setSuffix('_'.$key)->where("coin_id",$coin_id)->where('type', $k)->value('id');
                        $nItem['id'] = $id ?? 0;
                        $nItem['coin_type'] = $id ? $key.'_'.$id : $key.'_'.$k;
                        $list[] = $nItem;
                    }
                }
                continue;
            }elseif ($key == 'transform'){ //兑换
                if(count($transform_coin) > 0){
                    foreach ($transform_coin as $k => $v) {
                        if($k == $coin_id){ //同币种
                            continue;
                        }
                        $nItem['to_coin_id'] = $k;
                        $nItem['to_coin_name'] = $v;
                        $id = $sModel->setSuffix('_'.$key)->where("coin_id",$coin_id)->where('to_coin_id', $k)->value('id');
                        $nItem['id'] = $id ?? 0;
                        $nItem['coin_type'] = $id ? $key.'_'.$id : $key.'_'.$k;
                        $list[] = $nItem;
                    }
                }
                continue;
            }
            $id = $sModel->setSuffix('_'.$key)->where("coin_id",$coin_id)->value('id');
            $nItem['id'] = $id ?? 0;
            $nItem['coin_type'] = $key.'_'.$id; //用于控制初始化或删除
            $list[] = $nItem;
        }
        return res()->success($list);
    }

    /**
     * 初始化
     * @param $id
     * @param $coinType
     * @return \app\common\service\CHttpResponse
     */
    public function extend($id, $coinType)
    {
        $typeArr = explode('_', $coinType);
        $code = $typeArr[0] ?? '';
        $sModel = new SystemConfig();
        $data['coin_id'] = $id;
        if($code == 'recharge'){
            $type = $typeArr[1] ?? '';
            $data['type'] = $type;
        }elseif ($code == 'transform'){
            $to_coin_id = $typeArr[1] ?? '';
            $data['to_coin_id'] = $to_coin_id;
        }
        $res = $sModel->setSuffix('_'.$code)->save($data);
        if($res){
            return res()->success(null, '初始化成功');
        }
        return res()->fail('初始化失败');
    }

    /**
     * 删除
     * @param $code
     * @param $id
     * @return \app\common\service\CHttpResponse
     * @throws \think\db\exception\DbException
     */
    public function extendDel($code, $id)
    {
        $sModel = new SystemConfig();
        $res = $sModel->setSuffix('_'.$code)->where("id",$id)->delete();
        if (!$res) {
            return res()->fail('删除失败');
        }
        return res()->success(null, '删除成功');
    }
}