<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/8
 * Time: 11:58
 */

namespace app\admin\service\shop;

use app\admin\model\Region;
use app\admin\model\Shop;
use app\admin\model\system\SystemCoin;
use app\admin\model\user\UserAccount;
use app\admin\model\Users;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;
use app\common\service\CHttpResponse;
use app\common\utils\Map;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\Model;

class ShopService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new Shop();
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
        $arrConfig = arrConfig()->getParams(['shop_type', 'shop_status']);
        $shopType = $arrConfig['shop_type'];
        $shopStatus = $arrConfig['shop_status'];
        if ($this->isPage === true) {
            $result = $listModel->paginate($limit)->each(function ($item) use ($shopType, $shopStatus) {
                if (isset($shopType[$item['type']])) {
                    $item['type'] = $shopType[$item['type']];
                }
                if (isset($shopStatus[$item['status']])) {
                    $item['statusName'] = $shopStatus[$item['status']];
                }
                $item['audit_time'] = $item['audit_time'] > 0 ? formatTime($item['audit_time']) : '';
            });
        } else {
            $result = $listModel->select();
        }
        return res()->success($result);
    }

    /**
     * Notes: 商家用户账户余额
     * @return \app\common\service\CHttpResponse
     */
    public function getShopAccounList($data)
    {
        $userAccountModel = new UserAccount();
        list($page, $limit, $where) = $userAccountModel->buildTableParames($data);
        $coinArr = (new SystemCoin())->where(['type'=>1, 'status'=>1])->column('name_cn,places','id');
        $field = 'user.status as user_status ,user.create_time as reg_time,s.id as shop_id,s.name as shop_name,s.status as shop_status,s.create_time as shop_create_time,audit_time';
        foreach ($coinArr as $key=>$value){
            $field .= ',sum(case when coin_id='.$key.' then amount else 0 end) as amount_'.$key;
            $field .= ',sum(case when coin_id='.$key.' then in_amount else 0 end) as in_amount_'.$key;
            $field .= ',sum(case when coin_id='.$key.' then out_amount else 0 end) as out_amount_'.$key;
        }
        $where[] = ['s.status', 'in', [1,3]];
        $where = array_map(function($condition) {
            if ($condition[0] === "shop_name") {
                $condition[0] = "s.name";
            }
            if ($condition[0] === "status_name") {
                $condition[0] = "s.status";
            }
            if ($condition[0] === "user_status") {
                $condition[0] = "user.status";
            }
            if ($condition[0] === "shop_create_time") {
                $condition[0] = "s.create_time";
            }
            if ($condition[0] === "mobile") {
                $condition[0] = "user.mobile";
            }
            return $condition;
        }, $where);

        $list = $userAccountModel
            ->withJoin(['user' => ['username', 'mobile', 'email']])
            ->join(['shop'=>'s'], 'user_account.uid = s.uid', 'left')
            ->whereNotNull('s.id')
            ->where($where)
            ->field($field)->order('user.id desc')->group('user_account.uid')->paginate($limit)
            ->each(function ($item) use($coinArr){
                /** @var Users $item */
                $item['reg_time'] = formatTime($item['reg_time']);
                $item['shop_create_time'] = formatTime($item['shop_create_time']);
                foreach ($coinArr as $key=>$value){
                    $item['amount_'.$key] = floatval($item['amount_'.$key]);
                    $item['in_amount_'.$key] = floatval($item['in_amount_'.$key]);
                    $item['out_amount_'.$key] = floatval($item['out_amount_'.$key]);
                }
                if($item['user_status']==0){
                    $item['user_status_name']='禁用';
                }elseif ($item['user_status']==1){
                    $item['user_status_name']='正常';
                }else{
                    $item['user_status_name']='';
                }
                switch ($item['shop_status']) {
                    case 0:
                        $item['status_name'] = '未审核';
                        break;
                    case 1:
                        $item['status_name'] = '审核通过';
                        break;
                    case 2:
                        $item['status_name'] = '审核未通过';
                        break;
                    case 3:
                        $item['status_name'] = '已禁用';
                        break;
                    default:
                        $item['status_name'] = '';
                }

            });
        return res()->success($list,'获取成功');
    }

    public function add($data)
    {
        $info = $this->model->where([['mobile','=',$data['mobile'],['status','<>',2]]])->find();
        if ($info) {
            return res()->fail('手机号已申请');
        }
        //查询用户是否存在，并获取uid
        $u_info = (new Users())->where([['mobile','=',$data['mobile']]])->find();
        if (!$u_info) {
            return res()->fail('用户不存在');
        }
        $area_name = (new Region())->getAreaNameStr($data['area']);
        $location = (new Map())->geoLocation($area_name.$data['address']);
        $location = $location['result']['location'] ?? [];
        $shop_data = [];
        $shop_data['uid'] = $u_info['id'];
        $shop_data['type'] = $data['type'];
        $shop_data['name'] = $data['name'];
        $shop_data['mobile'] = $data['mobile'];
        $shop_data['area'] = $data['area'];
        $shop_data['address'] = $data['address'];
        $shop_data['house'] = $data['house'];
        $shop_data['seat_x'] = $location['lat'] ?? '';
        $shop_data['seat_y'] = $location['lng'] ?? '';
        $shop_data['logo'] = $data['logo'];
        $shop_data['image'] = $data['image'];
        $shop_data['license'] = $data['license'];
        $shop_data['about'] = $data['about'];
        $shop_data['safe_password'] = $data['safe_password'];
        $shop_data['class'] = json_encode($data['class']);
        $shop_data['create_time'] = msectime();
        $re = $this->model->insert($shop_data);
        if (!$re) {
            return res()->fail('操作失败');
        }
        return res()->success([], '添加成功');
    }

    public function info($id)
    {
        $info = $this->model->alias('s')
            ->join(['users'=>'u'],'u.id=s.uid','left')
            ->field('s.*,u.username')
            ->where(['s.id' => $id])->find();
        $area_name = (new Region())->getAreaNameStr($info['area']);
        $info->address = $area_name.$info['address'].$info['house'];
        $shopTypeArr = arrConfig()->getParam('shop_type');
        $info->type_name = $shopTypeArr[$info['type']];
        return ['info' => $info];
    }

    public function check($data)
    {
        $info = $this->model->where(['id'=>$data['id']])->find();
        if (empty($info)) {
            return res()->fail('查无记录');
        }
        if ($info->status != 0) {
            return res()->fail('记录状态错误');
        }
        $shop_data = [];
        $shop_data['status'] = $data['status'];
        $shop_data['reason'] = $data['reason'];
        $shop_data['audit_time'] = msectime();
        $re = $this->model->where(['id'=>$data['id']])
            ->save($shop_data);
        if (!$re) {
            return res()->fail('审核失败');
        }
        return res()->success([],'审核成功');
    }

    public function modify($data)
    {
        $info = $this->model->where(['id'=>$data['id']])->find();
        if (empty($info)) {
            return res()->fail('查无记录');
        }
        if (!in_array($info->status, [1,3])) {
            return res()->fail('记录状态错误');
        }
        $shop_data = [];
        $shop_data['status'] = $data['status'];
        $re = $this->model->where(['id'=>$data['id']])->save($shop_data);
        if (!$re) {
            return res()->fail('操作失败');
        }
        return res()->success([],'操作成功');
    }
}