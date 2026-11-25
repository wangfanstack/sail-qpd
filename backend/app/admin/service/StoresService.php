<?php


namespace app\admin\service;

use app\admin\model\Stores;
use app\admin\model\Users;
use app\admin\traits\CurdService;
use app\common\exceptions\AppException;
use app\common\service\CHttpResponse;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\facade\Db;

class StoresService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new Stores();
        $this->model->relationSearch = true;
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
        $listModel = $this->model->withJoin(['user'])->order($this->model->sort)->where($where);
        if ($this->isPage === true) {
            $storeActive = arrConfig()->getParam('store_active');
            $result = $listModel->paginate($limit)->each(function ($item) use ($storeActive) {
                if (isset($storeActive[$item['active']])) {
                    $item['active_id'] = $item['active'];
                    $item['active'] = $storeActive[$item['active']];
                }
                $item['active_time'] = formatTime($item['active_time']);
            });
        } else {
            $result = $listModel->select();
        }
        return res()->success($result);
    }
    //审核门店申请
    public function storeVerify($id, $about, $active)
    {
        $uModel = new Users();
        $info = $this->model->find($id);
        if (empty($info)) {
            return res()->fail('申请数据不存在');
        }
        if($info['active'] != 0){
            return res()->fail('该状态不允许当前操作，请刷新页面');
        }
        $u_info = $uModel->with(['relation'])->find($info['uid']);
        if (empty($u_info)) {
            return res()->fail('用户信息不存在');
        }

        $storeData['update_time'] = msectime();
        if($active != 1){ //审核不通过
            $storeData['active'] = -2;
            $storeData['about'] = $about ?: '平台审核不通过';
        }else {
            //审核通过则同步设置用户表的门店状态
            $storeData['active_time'] = msectime();
            $storeData['active'] = 1;
            $storeData['about'] = $about ?: '平台审核通过';
            $userData['is_store'] = 1;
            $userData['update_time'] = msectime();
        }
        //写入激活记录

        Db::startTrans();
        try {
            if(!empty($storeData)){
                $where = [
                    'id'=>$id,
                    'active'=>0
                ];
                $result = $this->model->where($where)->save($storeData);
                if(!$result){
                    throw new AppException('更新门店状态失败');
                }
            }

            if(!empty($userData)){
                $uWhere = [
                    'id'=>$info['uid'],
                ];
                $re = $uModel->where($uWhere)->save($userData);
                if (!$re) {
                    throw new AppException('更新用户门店身份失败');
                }
            }
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            setErrLog('审核门店提交事务异常', $e);
            return res()->fail('操作失败');
        }
        return res()->success(null, '审核成功');
    }

    /**
     * @param $storeData
     * @param int $active /类型1为取消
     * @return CHttpResponse
     * @throws AppException
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function storeSave($storeData, int $active = 0)
    {
        $info = $this->model->find($storeData['id']);
        if (empty($info)) {
            return res()->fail('门店数据不存在');
        }
        if (!empty($storeData)) {
            if($active == 1){
                $storeData['active'] = -1;
                $storeData['about'] = $info['about'].'；管理员取消';
                throw new AppException('取消功能未启用');
            }
            $result = $info->save($storeData);
            if (!$result) {
                throw new AppException('更新门店信息失败');
            }
        }
        return res()->success(null, '更新门店信息成功');
    }

    public function getStoreArr($type = 0)
    {
        $where[] = ['active', '=', 1];
        if($type == 0) {
            return $this->model->where($where)->column('store_name', 'id');
        }else{
            return $this->model->where($where)->column('store_name,id');
        }
    }
}