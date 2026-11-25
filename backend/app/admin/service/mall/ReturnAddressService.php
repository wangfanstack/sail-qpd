<?php

namespace app\admin\service\mall;

use app\common\model\mall\MallReturnAddress;
use app\common\exceptions\AppException;
use support\Log;
use think\facade\Db;

class ReturnAddressService
{
    protected $returnAddressModel;

    public function __construct()
    {
        $this->returnAddressModel = new MallReturnAddress();
    }

    public function getList($data){
        try {
            list($page, $limit, $where) = $this->returnAddressModel->buildTableParames($data);

            $list = $this->returnAddressModel->where($where)
                ->order('id desc')
                ->paginate([
                    'page' => $page,
                    'list_rows' => $limit
                ]);

            return res()->success($list);
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }
    /**
     * 退货地址列表
     */
    public function list($page, $limit)
    {
        try {
            $list = $this->returnAddressModel->order('is_default desc, id desc')
                ->paginate([
                    'page' => $page,
                    'list_rows' => $limit
                ]);

            return res()->success($list, '获取成功');
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 退货地址详情
     */
    public function info($id)
    {
        try {
            if (empty($id)) {
                return res()->fail('参数有误');
            }

            $info = $this->returnAddressModel->where(['id' => $id])->find();
            if (empty($info)) {
                return res()->fail('退货地址不存在');
            }

            return $info;
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 添加退货地址
     */
    public function add($data)
    {
        try {
            if (empty($data['name']) || empty($data['phone']) || empty($data['province']) || empty($data['city']) || empty($data['district']) || empty($data['address'])) {
                return res()->fail('请填写完整的退货地址信息');
            }

            Db::startTrans();
            try {
                // 如果设置为默认地址，先将其他地址设为非默认
                if (isset($data['is_default']) && $data['is_default'] == 1) {
                    $this->returnAddressModel->where(['is_default' => 1])->save(['is_default' => 0]);
                }

                $addData = [
                    'name' => $data['name'],
                    'phone' => $data['phone'],
                    'province' => $data['province'],
                    'city' => $data['city'],
                    'district' => $data['district'],
                    'address' => $data['address'],
                    'is_default' => isset($data['is_default']) ? $data['is_default'] : 0,
                    'create_time' => msectime(),
                    'update_time' => msectime()
                ];

                $res = $this->returnAddressModel->insert($addData);
                if (!$res) {
                    throw new AppException('添加失败');
                }

                Db::commit();
            } catch (\Exception $ex) {
                Db::rollback();
                Log::error($ex->getMessage());
                return res()->fail('操作异常');
            }

            return res()->success(null, '添加成功');
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 编辑退货地址
     */
    public function edit($id, $data)
    {
        try {
            if (empty($id)) {
                return res()->fail('参数有误');
            }

            if (empty($data['name']) || empty($data['phone']) || empty($data['province']) || empty($data['city']) || empty($data['district']) || empty($data['address'])) {
                return res()->fail('请填写完整的退货地址信息');
            }

            $returnAddress = $this->returnAddressModel->where(['id' => $id])->find();
            if (empty($returnAddress)) {
                return res()->fail('退货地址不存在');
            }

            Db::startTrans();
            try {
                // 如果设置为默认地址，先将其他地址设为非默认
                if (isset($data['is_default']) && $data['is_default'] == 1) {
                    $this->returnAddressModel->where(['is_default' => 1])->save(['is_default' => 0]);
                }

                $updateData = [
                    'name' => $data['name'],
                    'phone' => $data['phone'],
                    'province' => $data['province'],
                    'city' => $data['city'],
                    'district' => $data['district'],
                    'address' => $data['address'],
                    'is_default' => isset($data['is_default']) ? $data['is_default'] : 0,
                    'update_time' => msectime()
                ];

                $res = $this->returnAddressModel->where(['id' => $id])->save($updateData);
                if (!$res) {
                    throw new AppException('编辑失败');
                }

                Db::commit();
            } catch (\Exception $ex) {
                Db::rollback();
                Log::error($ex->getMessage());
                return res()->fail('操作异常');
            }

            return res()->success(null, '编辑成功');
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 删除退货地址
     */
    public function delete($id)
    {
        try {
            if (empty($id)) {
                return res()->fail('参数有误');
            }

            $returnAddress = $this->returnAddressModel->where(['id' => $id])->find();
            if (empty($returnAddress)) {
                return res()->fail('退货地址不存在');
            }

            // 不能删除默认地址
            if ($returnAddress['is_default'] == 1) {
                return res()->fail('默认地址不能删除');
            }

            $res = $this->returnAddressModel->where(['id' => $id])->delete();
            if (!$res) {
                return res()->fail('删除失败');
            }

            return res()->success(null, '删除成功');
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 设置默认退货地址
     */
    public function setDefault($id)
    {
        try {
            if (empty($id)) {
                return res()->fail('参数有误');
            }

            $returnAddress = $this->returnAddressModel->where(['id' => $id])->find();
            if (empty($returnAddress)) {
                return res()->fail('退货地址不存在');
            }

            Db::startTrans();
            try {
                // 将其他地址设为非默认
                $this->returnAddressModel->where(['is_default' => 1])->save(['is_default' => 0]);

                // 设置当前地址为默认
                $res = $this->returnAddressModel->where(['id' => $id])->save(['is_default' => 1, 'update_time' => msectime()]);
                if (!$res) {
                    throw new AppException('设置失败');
                }

                Db::commit();
            } catch (\Exception $ex) {
                Db::rollback();
                Log::error($ex->getMessage());
                return res()->fail('操作异常');
            }

            return res()->success(null, '设置成功');
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 获取默认退货地址
     */
    public function getDefaultAddress()
    {
        try {
            $address = $this->returnAddressModel->where(['is_default' => 1])->find();
            if (empty($address)) {
                // 如果没有默认地址，返回第一个地址
                $address = $this->returnAddressModel->order('id desc')->find();
            }
            return $address;
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return null;
        }
    }

    /**
     * 获取退货地址列表
     */
    public function getAddressList()
    {
        try {
            $list = $this->returnAddressModel->order('is_default desc, id desc')->select();
            return $list ?: [];
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
    }
}
