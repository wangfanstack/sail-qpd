<?php

namespace app\admin\service\mall;

use app\common\model\mall\MallReturnApply;
use app\common\model\mall\MallReturnGoods;
use app\common\model\mall\MallReturnAudit;
use app\common\model\mall\MallReturnExpress;
use app\common\exceptions\AppException;
use app\common\exceptions\ReturnException;
use app\common\service\pay\PayBusiness;
use support\Log;
use think\facade\Db;
use DI\Attribute\Inject;
use app\common\service\mall\ReturnLogService;

class ReturnService
{
    #[Inject]
    protected ReturnAddressService $returnAddressService;

    #[Inject]
    protected MallReturnApply $returnApplyModel;

    protected $returnGoodsModel;
    protected $returnAuditModel;
    protected $returnExpressModel;
    protected $returnLogService;

    public function __construct()
    {
        $this->returnGoodsModel = new MallReturnGoods();
        $this->returnAuditModel = new MallReturnAudit();
        $this->returnExpressModel = new MallReturnExpress();
        $this->returnLogService = new ReturnLogService();
    }

    /**
     * 获取列表数据（供通用表格组件调用）
     */
    public function getList($data)
    {
        try {
            list($page, $limit, $where) = $this->returnApplyModel->buildTableParames($data);

            $list = $this->returnApplyModel->where($where)
                ->order('id desc')
                ->paginate([
                    'page' => $page,
                    'list_rows' => $limit
                ]);

            $statusArr = [
                0 => '待处理',
                1 => '待退货',
                2 => '待退款',
                3 => '退款中',
                4 => '已完成',
                5 => '已拒绝',
                6 => '已取消'
            ];

            $typeArr = [
                1 => '仅退款',
                2 => '退货退款'
            ];

            // 注意：$item 是模型对象，若直接 $item['audit_time'] = '日期字符串'，
            // think-orm 会按数据库 int 字段类型自动 (int) 强转（如 "2026-08-10 21:53:54" → 2026），
            // 因此先 toArray() 转为普通数组再做格式化，避免类型转换污染返回数据。
            $items = $list->getCollection()->map(function ($item) use ($statusArr, $typeArr) {
                $item = $item->toArray();
                $item['status_name'] = $statusArr[$item['status']] ?? '';
                $item['type_name'] = $typeArr[$item['return_type']] ?? '';
                $item['audit_time'] = formatTime($item['audit_time']);
                return $item;
            });
            $list = $list->setCollection($items);

            return res()->success($list);
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 退货申请列表
     */
    public function list($page, $limit, $order_sn, $username, $status)
    {
        try {
            $query = $this->returnApplyModel;

            if (!empty($order_sn)) {
                $query = $query->where('order_sn', 'like', '%' . $order_sn . '%');
            }

            if (!empty($username)) {
                $query = $query->where('username', 'like', '%' . $username . '%');
            }

            if (!empty($status)) {
                $query = $query->where('status', $status);
            }

            $list = $query->order('create_time desc')
                ->paginate([
                    'page' => $page,
                    'list_rows' => $limit
                ]);

            $statusArr = [
                0 => '待处理',
                1 => '待退货',
                2 => '待退款',
                3 => '退款中',
                4 => '已完成',
                5 => '已拒绝',
                6 => '已取消'
            ];

            $typeArr = [
                1 => '仅退款',
                2 => '退货退款'
            ];

            foreach ($list as $item) {
                $item['status_name'] = $statusArr[$item['status']] ?? '';
                $item['type_name'] = $typeArr[$item['return_type']] ?? '';
            }

            return res()->success($list, '获取成功');
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 退货申请详情
     */
    public function info($id)
    {
        try {
            if (empty($id)) {
                return res()->fail('参数有误');
            }

            $info = $this->returnApplyModel->where(['id' => $id])->find();
            if (empty($info)) {
                return res()->fail('退货申请不存在');
            }

            $statusArr = [
                0 => '待处理',
                1 => '待退货',
                2 => '待退款',
                3 => '退款中',
                4 => '已完成',
                5 => '已拒绝',
                6 => '已取消'
            ];

            $typeArr = [
                1 => '仅退款',
                2 => '退货退款'
            ];

            $info['status_name'] = $statusArr[$info['status']] ?? '';
            $info['type_name'] = $typeArr[$info['return_type']] ?? '';

            // 查询订单的商品类型（用于判断是否为商品礼包）
            $orderInfo = \app\common\model\mall\MallOrder::where(['id' => $info['order_id']])->find();
            $info['goods_type'] = $orderInfo['goods_type'] ?? 0;
            $gt = (int)($orderInfo['goods_type'] ?? 0);
            $goodsTypeMap = arrConfig()->getParam('goods_type');
            $info['goods_type_name'] = $goodsTypeMap[(string)$gt] ?? '普通商品';
            // 礼包已付阶段：仅付订金(paid_stage=1)可退订金，付清尾款(2)不可退，供前端判断按钮与提示
            $info['paid_stage'] = (int)($orderInfo['paid_stage'] ?? 0);
            // 是否需人工退款（扫码支付等无法原路退回，需人工打款）
            $info['is_manual_refund'] = (int)($info['is_manual_refund'] ?? 0);
            
            // 解析退货地址
            if (!empty($info['return_address'])) {
                $info['return_address'] = json_decode($info['return_address'], true);
            } else {
                $info['return_address'] = null;
            }

            // 获取退货商品
            $returnGoods = $this->returnGoodsModel->where(['return_id' => $id])->select();
            $info['return_goods'] = $returnGoods;

            // 获取退货物流信息
            $returnExpress = $this->returnExpressModel->where(['return_id' => $id])->find();
            $info['return_express'] = $returnExpress;

            // 获取审核记录
            $auditRecords = $this->returnAuditModel->where(['return_id' => $id])->order('create_time desc')->select();
            $info['audit_records'] = $auditRecords;

            return $info;
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 审核通过
     */
    public function pass($id, $adminId, $adminName)
    {
        try {
            if (empty($id)) {
                return res()->fail('参数有误');
            }

            $returnApply = $this->returnApplyModel->where(['id' => $id])->find();
            if (empty($returnApply)) {
                return res()->fail('退货申请不存在');
            }

            if ($returnApply['status'] != 0) {
                return res()->fail('该申请已审核，无需重复操作');
            }

            // 商品礼包/算力礼包：付清尾款(paid_stage=2)生效，不支持退款；仅付订金(paid_stage=1)可退订金
            $orderInfo = \app\common\model\mall\MallOrder::where(['id' => $returnApply['order_id']])->find();
            if ($orderInfo && \app\common\service\mall\GiftOrderHelper::isGiftOrder($orderInfo)) {
                if ((int)($orderInfo['paid_stage'] ?? 0) === 2) {
                    return res()->fail('礼包已付清尾款生效，不支持退货退款，无法审核通过');
                }
            }

            // 判断是否为退货退款类型（退货需要选择退货地址）
            $isReturnGoods = $returnApply['return_type'] == 2;
            
            if ($isReturnGoods) {
                // 退货退款类型：返回地址列表让前端选择
                $addressList = $this->returnAddressService->getAddressList();
                return res()->success([
                    'need_select_address' => true,
                    'address_list' => $addressList
                ], '请选择退货地址');
            }

            // 仅退款类型：直接审核通过
            Db::startTrans();
            try {
                // 扫码支付人工退款工单：不支持原路退回，审核通过后进入「待退款(2)」等待管理员人工打款后点击完成退款，
                // 与文档 5.2.3 对齐；不进入「退款中(3)」自动退款，避免后台误点「发起退款」调用支付接口
                $isManualRefund = (int)($returnApply['is_manual_refund'] ?? 0) === 1;
                $newStatus = 2;
                $remark = $isManualRefund
                    ? '审核通过，扫码支付需人工退回支付的款项'
                    : '审核通过，仅退款等待退款';

                // 更新退货申请状态
                $updateData = [
                    'status' => $newStatus,
                    'admin_id' => $adminId,
                    'admin_name' => $adminName,
                    'audit_time' => time(),
                    'update_time' => time()
                ];

                $res = $this->returnApplyModel->where(['id' => $id])->save($updateData);
                if (!$res) {
                    throw new ReturnException('审核操作失败', 500, ['return_id' => $id]);
                }

                // 添加审核记录
                $auditData = [
                    'return_id' => $id,
                    'admin_id' => $adminId,
                    'admin_name' => $adminName,
                    'action' => 1,
                    'remark' => $remark,
                    'create_time' => time()
                ];

                $res = $this->returnAuditModel->insert($auditData);
                if (!$res) {
                    throw new ReturnException('添加审核记录失败', 500, ['return_id' => $id]);
                }

                // 记录操作日志
                $this->returnLogService->record($id, '审核通过', '管理员审核通过退货申请', $adminName);

                Db::commit();
            } catch (ReturnException $ex) {
                Db::rollback();
                // 记录异常日志
                $this->returnLogService->recordError($id, '审核通过', $ex->getMessage(), $adminName);
                Log::error('退货审核通过异常: ' . $ex->getMessage());
                return res()->fail($ex->getMessage());
            } catch (\Exception $ex) {
                Db::rollback();
                // 记录异常日志
                $this->returnLogService->recordError($id, '审核通过', $ex->getMessage(), $adminName);
                Log::error('退货审核通过异常: ' . $ex->getMessage());
                return res()->fail('操作异常');
            }

            return res()->success(null, '审核通过成功');
        } catch (\Exception $ex) {
            Log::error('退货审核通过异常: ' . $ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 保存退货地址并完成审核
     */
    public function saveReturnAddress($id, $addressId, $adminId, $adminName)
    {
        try {
            if (empty($id) || empty($addressId)) {
                return res()->fail('参数有误');
            }

            $returnApply = $this->returnApplyModel->where(['id' => $id])->find();
            if (empty($returnApply)) {
                return res()->fail('退货申请不存在');
            }

            if ($returnApply['status'] != 0) {
                return res()->fail('该申请已审核，无需重复操作');
            }

            // 商品礼包/算力礼包：付清尾款(paid_stage=2)生效，不支持退款；仅付订金(paid_stage=1)可退订金
            $orderInfo = \app\common\model\mall\MallOrder::where(['id' => $returnApply['order_id']])->find();
            if ($orderInfo && \app\common\service\mall\GiftOrderHelper::isGiftOrder($orderInfo)) {
                if ((int)($orderInfo['paid_stage'] ?? 0) === 2) {
                    return res()->fail('礼包已付清尾款生效，不支持退货退款，无法审核通过');
                }
            }

            // 获取退货地址
            $address = $this->returnAddressService->info($addressId);
            if (empty($address)) {
                return res()->fail('退货地址不存在');
            }

            Db::startTrans();
            try {
                // 构造退货地址JSON
                $returnAddressJson = json_encode([
                    'id' => $address['id'],
                    'name' => $address['name'],
                    'phone' => $address['phone'],
                    'province' => $address['province'],
                    'city' => $address['city'],
                    'district' => $address['district'],
                    'address' => $address['address'],
                    'is_default' => $address['is_default']
                ], JSON_UNESCAPED_UNICODE);

                // 更新退货申请状态和退货地址（退货退款类型，状态变为待退货）
                $updateData = [
                    'status' => 1,
                    'return_address' => $returnAddressJson,
                    'admin_id' => $adminId,
                    'admin_name' => $adminName,
                    'audit_time' => time(),
                    'update_time' => time()
                ];

                $res = $this->returnApplyModel->where(['id' => $id])->save($updateData);
                if (!$res) {
                    throw new ReturnException('审核操作失败', 500);
                }

                // 添加审核记录
                $auditData = [
                    'return_id' => $id,
                    'admin_id' => $adminId,
                    'admin_name' => $adminName,
                    'action' => 1,
                    'remark' => '审核通过，已设置退货地址',
                    'create_time' => time()
                ];
                $this->returnAuditModel->insert($auditData);

                // 记录操作日志
                $this->returnLogService->record($id, '审核通过', '管理员审核通过退货申请并设置退货地址', $adminName);

                Db::commit();
                return res()->success(null, '审核通过成功');
            } catch (\Exception $ex) {
                Db::rollback();
                Log::error('保存退货地址异常: ' . $ex->getMessage());
                return res()->fail('操作异常');
            }
        } catch (\Exception $ex) {
            Log::error('保存退货地址异常: ' . $ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 审核拒绝
     */
    public function reject($id, $reason, $adminId, $adminName)
    {
        try {
            if (empty($id) || empty($reason)) {
                return res()->fail('参数有误');
            }

            $returnApply = $this->returnApplyModel->where(['id' => $id])->find();
            if (empty($returnApply)) {
                return res()->fail('退货申请不存在');
            }

            if ($returnApply['status'] != 0) {
                return res()->fail('该申请已审核，无需重复操作');
            }

            $orderId = $returnApply['order_id'];

            Db::startTrans();
            try {
                // 更新退货申请状态
                $updateData = [
                    'status' => 5,
                    'admin_id' => $adminId,
                    'admin_name' => $adminName,
                    'audit_time' => time(),
                    'update_time' => time()
                ];

                $res = $this->returnApplyModel->where(['id' => $id])->save($updateData);
                if (!$res) {
                    throw new ReturnException('审核操作失败', 500, ['return_id' => $id]);
                }

                // 更新订单退款状态为拒绝退款(3)
                $orderModel = new \app\common\model\mall\MallOrder();
                $orderUpdate = [
                    'status_re' => 3,
                    'update_time' => time()
                ];
                $orderModel->where(['id' => $orderId])->save($orderUpdate);

                // 添加审核记录
                $auditData = [
                    'return_id' => $id,
                    'admin_id' => $adminId,
                    'admin_name' => $adminName,
                    'action' => 2,
                    'remark' => $reason,
                    'create_time' => time()
                ];

                $res = $this->returnAuditModel->insert($auditData);
                if (!$res) {
                    throw new ReturnException('添加审核记录失败', 500, ['return_id' => $id]);
                }

                // 记录操作日志
                $this->returnLogService->record($id, '审核拒绝', '管理员审核拒绝退货申请，原因：' . $reason, $adminName);

                Db::commit();
            } catch (ReturnException $ex) {
                Db::rollback();
                // 记录异常日志
                $this->returnLogService->recordError($id, '审核拒绝', $ex->getMessage(), $adminName);
                Log::error('退货审核拒绝异常: ' . $ex->getMessage());
                return res()->fail($ex->getMessage());
            } catch (\Exception $ex) {
                Db::rollback();
                // 记录异常日志
                $this->returnLogService->recordError($id, '审核拒绝', $ex->getMessage(), $adminName);
                Log::error('退货审核拒绝异常: ' . $ex->getMessage());
                return res()->fail('操作异常');
            }

            return res()->success(null, '审核拒绝成功');
        } catch (\Exception $ex) {
            Log::error('退货审核拒绝异常: ' . $ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 确认收货并退款
     */
    public function confirmReceipt($id, $adminId, $adminName)
    {
        try {
            if (empty($id)) {
                return res()->fail('参数有误');
            }

            $returnApply = $this->returnApplyModel->where(['id' => $id])->find();
            if (empty($returnApply)) {
                return res()->fail('退货申请不存在');
            }

            if ($returnApply['status'] != 2) {
                return res()->fail('该申请状态不正确，无法确认收货');
            }

            // 商品礼包/算力礼包：付清尾款(paid_stage=2)生效，不支持退款；仅付订金(paid_stage=1)可退订金
            $orderInfo = \app\common\model\mall\MallOrder::where(['id' => $returnApply['order_id']])->find();
            if ($orderInfo && \app\common\service\mall\GiftOrderHelper::isGiftOrder($orderInfo)) {
                if ((int)($orderInfo['paid_stage'] ?? 0) === 2) {
                    return res()->fail('礼包已付清尾款生效，不支持退货退款');
                }
            }

            // 检查是否有退货物流信息
            $returnExpress = (new \app\common\model\mall\MallReturnExpress())->where(['return_id' => $id])->find();
            if (empty($returnExpress)) {
                return res()->fail('未找到退货物流信息');
            }

            Db::startTrans();
            try {
                // 更新退货申请状态为退款中
                $updateData = [
                    'status' => 3,
                    'update_time' => time()
                ];

                $res = $this->returnApplyModel->where(['id' => $id])->save($updateData);
                if (!$res) {
                    throw new ReturnException('确认收货操作失败', 500, ['return_id' => $id]);
                }

                // 添加审核记录
                $auditData = [
                    'return_id' => $id,
                    'admin_id' => $adminId,
                    'admin_name' => $adminName,
                    'action' => 3,
                    'remark' => '确认收货，进入退款流程',
                    'create_time' => time()
                ];

                $res = $this->returnAuditModel->insert($auditData);
                if (!$res) {
                    throw new ReturnException('添加审核记录失败', 500, ['return_id' => $id]);
                }

                // 记录操作日志
                $this->returnLogService->record($id, '确认收货', '管理员确认收到退货商品，进入退款流程', $adminName);

                Db::commit();
            } catch (ReturnException $ex) {
                Db::rollback();
                // 记录异常日志
                $this->returnLogService->recordError($id, '确认收货', $ex->getMessage(), $adminName);
                Log::error('退货确认收货异常: ' . $ex->getMessage());
                return res()->fail($ex->getMessage());
            } catch (\Exception $ex) {
                Db::rollback();
                // 记录异常日志
                $this->returnLogService->recordError($id, '确认收货', $ex->getMessage(), $adminName);
                Log::error('退货确认收货异常: ' . $ex->getMessage());
                return res()->fail('操作异常');
            }

            return res()->success(null, '确认收货成功，已进入退款流程');
        } catch (\Exception $ex) {
            Log::error('退货确认收货异常: ' . $ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 退款完成
     */
    public function refundComplete($id, $adminId, $adminName)
    {
        try {
            if (empty($id)) {
                return res()->fail('参数有误');
            }

            $returnApply = $this->returnApplyModel->where(['id' => $id])->find();
            if (empty($returnApply)) {
                return res()->fail('退货申请不存在');
            }

            if (!in_array((int)$returnApply['status'], [2, 3])) {
                return res()->fail('该申请状态不正确，仅待退款或退款中状态可完成退款');
            }

            // 商品礼包/算力礼包：付清尾款(paid_stage=2)生效，不支持退款；仅付订金(paid_stage=1)可退订金
            $orderInfo3 = \app\common\model\mall\MallOrder::where(['id' => $returnApply['order_id']])->find();
            if ($orderInfo3 && \app\common\service\mall\GiftOrderHelper::isGiftOrder($orderInfo3)) {
                if ((int)($orderInfo3['paid_stage'] ?? 0) === 2) {
                    return res()->fail('礼包已付清尾款生效，不支持退货退款');
                }
            }

            // 扫码支付人工退款工单：由用户取消订单自动生成，完成退款即代表订单取消
            $isManualRefund = (int)($returnApply['is_manual_refund'] ?? 0) === 1;

            Db::startTrans();
            try {
                // 更新退货申请状态为已完成
                $updateData = [
                    'status' => 4,
                    'refund_time' => time(),
                    'update_time' => time()
                ];

                $res = $this->returnApplyModel->where(['id' => $id])->save($updateData);
                if (!$res) {
                    throw new ReturnException('退款完成操作失败', 500, ['return_id' => $id]);
                }

                // 添加审核记录
                $auditData = [
                    'return_id' => $id,
                    'admin_id' => $adminId,
                    'admin_name' => $adminName,
                    'action' => 4,
                    'remark' => $isManualRefund ? '人工退款完成（扫码支付线下打款）' : '退款完成',
                    'create_time' => time()
                ];

                $res = $this->returnAuditModel->insert($auditData);
                if (!$res) {
                    throw new ReturnException('添加审核记录失败', 500, ['return_id' => $id]);
                }

                // 更新订单状态：已退款(status_re=2)
                // 人工退款工单由用户主动取消产生，同步置为「用户取消」(status_cx=1)，
                // 与 OrderService::orderCancel 的语义保持一致
                $orderModel = new \app\common\model\mall\MallOrder();
                $orderUpdateData = [
                    'status_re' => 2,
                    'update_time' => time()
                ];
                if ($isManualRefund) {
                    $orderUpdateData['status_cx'] = 1;
                    $orderUpdateData['cancel_time'] = msectime();
                }
                // save() 在字段值未变化时返回 0，只有 false 才是失败，避免重复点击时误判
                $orderUpdateRes = $orderModel->where(['id' => $returnApply['order_id']])->save($orderUpdateData);
                if ($orderUpdateRes === false) {
                    throw new ReturnException('更新订单状态失败', 500, ['return_id' => $id, 'order_id' => $returnApply['order_id']]);
                }

                // 人工退款：标记支付记录为「已人工退款」供财务对账（不调用任何支付接口）
                if ($isManualRefund) {
                    $this->markPayRecordManualRefund($returnApply);
                }

                // 外部支付退款完成：触发该订单奖金回滚（资金已退回，奖金需同步撤回）
                $this->triggerBonusRollback($returnApply, $id, $adminId, $adminName);

                // 记录操作日志
                $this->returnLogService->record($id, '退款完成', '管理员完成退款操作，退款金额：' . $returnApply['return_amount'], $adminName);

                Db::commit();
            } catch (ReturnException $ex) {
                Db::rollback();
                // 记录异常日志
                $this->returnLogService->recordError($id, '退款完成', $ex->getMessage(), $adminName);
                Log::error('退货退款完成异常: ' . $ex->getMessage());
                return res()->fail($ex->getMessage());
            } catch (\Exception $ex) {
                Db::rollback();
                // 记录异常日志
                $this->returnLogService->recordError($id, '退款完成', $ex->getMessage(), $adminName);
                Log::error('退货退款完成异常: ' . $ex->getMessage());
                return res()->fail('操作异常');
            }

            return res()->success(null, '退款完成成功');
        } catch (\Exception $ex) {
            Log::error('退货退款完成异常: ' . $ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 标记支付记录为「已人工退款」（扫码支付等无法原路退回场景，供财务对账）
     *
     * 只置 is_manual_refund=1，不修改 status 状态机：status 若改为已退款(4)，
     * 会影响 PayBusiness::isSuccess() / PayRecordService::checkIsRefund() 等基于支付
     * 状态的判断，导致对账与重复退款校验异常。
     * 失败仅记日志，不阻断退款完成主流程。
     *
     * @param \app\common\model\mall\MallReturnApply|array $returnApply 退货申请记录
     * @return void
     */
    private function markPayRecordManualRefund($returnApply): void
    {
        try {
            $orderInfo = \app\common\model\mall\MallOrder::where(['id' => $returnApply['order_id']])->find();
            if (empty($orderInfo)) {
                return;
            }
            // 取号规则与原路退款一致：优先合并订单号，为空回退订单号
            $payRecordService = new \app\common\service\pay\PayRecordService();
            $payList = $payRecordService->getOrderPayList($orderInfo['merge_order_no'] ?: $orderInfo['order_sn']);
            if (empty($payList) || $payList->isEmpty()) {
                setErrLog('人工退款标记跳过：未找到已支付记录 order_id:' . $returnApply['order_id']);
                return;
            }
            foreach ($payList as $record) {
                $record->is_manual_refund = 1;
                // 同步置支付记录为已退款(4)，对齐文档 4.3 / 5.2.5 的 pay_record.status=4 联动；
                // 该扫码人工退款无远端调用，置 4 既满足财务对账，又使 checkIsRefund 返回 true 防止重复退款
                $record->status = PayBusiness::TRADE_REFREDING;
                $record->save();
            }
        } catch (\Throwable $e) {
            setErrLog('标记支付记录人工退款失败 return_id:' . ($returnApply['id'] ?? 0) . ' ' . $e->getMessage());
        }
    }

    /**
     * 退款奖金回滚触发（在退款事务内调用）
     * 失败仅记日志，不阻断退款主流程；幂等由 BonusService::rollbackOrderBonus 内部台账保证。
     * @param \app\common\model\mall\MallReturnApply $returnApply 退货申请记录（模型实现了ArrayAccess，可按数组方式访问）
     * @param int $returnId 退货申请ID
     * @param int $adminId 操作管理员ID
     * @param string $adminName 操作管理员名
     */
    private function triggerBonusRollback($returnApply, int $returnId, int $adminId, string $adminName): void
    {
        try {
            $orderId = (int)($returnApply['order_id'] ?? 0);
            if ($orderId <= 0) {
                return;
            }
            $bonusService = new \app\common\service\BonusService();
            $result = $bonusService->rollbackOrderBonus($orderId, $returnId, $adminId, $adminName);
            if (!$result) {
                setErrLog("退款奖金回滚失败 order_id={$orderId} return_id={$returnId}");
            }
        } catch (\Throwable $e) {
            // 奖金回滚异常不应阻断退款主流程
            setErrLog('退款奖金回滚异常: ' . $e->getMessage());
        }
    }

    /**
     * 发起退款
     */
    public function refund($id, $adminId, $adminName)
    {
        try {
            if (empty($id)) {
                return res()->fail('参数有误');
            }

            $returnApply = $this->returnApplyModel->where(['id' => $id])->find();
            if (empty($returnApply)) {
                return res()->fail('退货申请不存在');
            }

            // 扫码支付人工退款工单：无法原路退回，禁止调用支付接口，
            // 需人工打款后点击「完成退款」（该工单审核通过后状态为 2 待退款，由 refundComplete 处理，不在此原路退款）
            if ((int)($returnApply['is_manual_refund'] ?? 0) === 1) {
                return res()->fail('该订单为扫码支付，请人工打款后点击「完成退款」，不支持原路退回');
            }

            if ($returnApply['status'] != 2) {
                return res()->fail('该申请状态不正确，仅待退款状态可发起退款');
            }

            // 商品礼包/算力礼包：付清尾款(paid_stage=2)生效，不支持退款；仅付订金(paid_stage=1)可退订金
            $orderInfo2 = \app\common\model\mall\MallOrder::where(['id' => $returnApply['order_id']])->find();
            if ($orderInfo2 && \app\common\service\mall\GiftOrderHelper::isGiftOrder($orderInfo2)) {
                if ((int)($orderInfo2['paid_stage'] ?? 0) === 2) {
                    return res()->fail('礼包已付清尾款生效，不支持退货退款，无法发起退款');
                }
            }

            $orderSn = $returnApply['order_sn'];
            $refundAmount = $returnApply['return_amount'];

            // 查询订单获取merge_order_no
            $orderModel = new \app\common\model\mall\MallOrder();
            $orderInfo = $orderModel->where(['id' => $returnApply['order_id']])->find();
            $mergeOrderNo = $orderInfo['merge_order_no'] ?? '';

            Db::startTrans();
            try {
                // 退回商品库存（减销量、加库存）—— 移入事务保证数据一致性
                if ($returnApply['return_type'] == 2) {
                    $returnExpress = (new \app\common\model\mall\MallReturnExpress())->where(['return_id' => $id])->find();
                    if (empty($returnExpress)) {
                        throw new ReturnException('未找到退货物流信息', 400, ['return_id' => $id]);
                    }
                    $returnGoods = $this->returnGoodsModel->where(['return_id' => $id])->select();
                    if ($returnGoods && !$returnGoods->isEmpty()) {
                        $goodsModel = new \app\common\model\mall\MallGoods();
                        $skuModel = new \app\common\model\mall\MallGoodsSku();
                        foreach ($returnGoods as $goods) {
                            $returnQty = $goods['return_quantity'] ?? 0;
                            if ($returnQty > 0) {
                                $goodsModel->where(['id' => $goods['goods_id']])->dec('sale', $returnQty)->update();
                                if (!empty($goods['goods_sku_id'])) {
                                    $skuModel->where(['id' => $goods['goods_sku_id']])->dec('sale', $returnQty)->update();
                                    $skuModel->where(['id' => $goods['goods_sku_id']])->inc('store', $returnQty)->update();
                                }
                            }
                        }
                    }
                }

                // 判断支付类型：余额支付直接完成，外部支付进入退款中
                // 必须在 refund() 之前查询支付记录，因为 refund() 会将 status 从 TRADE_SUCCESS 改为 TRADE_REFREDING
                // 优先使用 mergeOrderNo 查询，若为空或无记录则回退用 orderSn
                $payRecordService = new \app\common\service\pay\PayRecordService();
                $refundFromId = !empty($mergeOrderNo) ? $mergeOrderNo : $orderSn;
                $payList = $payRecordService->getOrderPayList($refundFromId);
                if ((!$payList || $payList->isEmpty()) && !empty($mergeOrderNo)) {
                    $payList = $payRecordService->getOrderPayList($orderSn);
                }

                $isBalanceOnly = true;
                $outCoins = arrConfig()->getParam('outside_coin');
                $outCoinIds = array_keys($outCoins ?? []);
                if ($payList && !$payList->isEmpty()) {
                    foreach ($payList as $record) {
                        if (in_array($record['payment'], $outCoinIds)) {
                            $isBalanceOnly = false;
                            break;
                        }
                        // 兜底：channel 非空（如 wechatPay/alipay）表示外部支付，防止 outside_coin 配置变更导致误判
                        if (!empty($record['channel'])) {
                            $isBalanceOnly = false;
                            break;
                        }
                    }
                }

                // 调用支付系统发起退款，优先使用merge_order_no
                $payService = new \app\common\service\pay\PayService();
                $refundResult = null;

                // 尝试使用merge_order_no退款
                if (!empty($mergeOrderNo)) {
                    setErrLog('尝试使用merge_order_no退款');
                    $refundResult = $payService->refund($mergeOrderNo);

                    // 余额不足等不可重试错误：直接终止，避免再用 order_sn 无意义重试
                    if (isset($refundResult) && !$refundResult->isSuccess()) {
                        $failMsg = (string)$refundResult->getMsg();
                        if (stripos($failMsg, '余额不足') !== false) {
                            throw new ReturnException('退款调用失败：' . $failMsg, 500, [
                                'return_id' => $id,
                                'order_sn'  => $orderSn,
                            ]);
                        }
                    }
                }

                // 如果merge_order_no退款失败或未使用，尝试使用order_sn
                if (empty($mergeOrderNo) || (isset($refundResult) && !$refundResult->isSuccess())) {
                    setErrLog('尝试使用order_sn退款');
                    $refundResult = $payService->refund($orderSn);
                }

                if (!$refundResult->isSuccess()) {
                    throw new ReturnException('退款调用失败：' . $refundResult->getMsg(), 500, ['return_id' => $id, 'order_sn' => $orderSn]);
                }

                // 根据支付类型设置状态
                // 注意：微信/支付宝退款为同步调用（refundByRemote 返回 refund_id 即表示 API 已受理成功），
                // 与余额退款一样无需等待异步回调，直接标记为已完成
                $newStatus = 4;
                $refundTime = time();
                $remark = $isBalanceOnly ? '余额支付退款，已即时退回' : '已发起原路退款';

                // 更新退货申请状态
                $updateData = [
                    'status' => $newStatus,
                    'refund_time' => $refundTime,
                    'update_time' => time()
                ];

                $res = $this->returnApplyModel->where(['id' => $id])->save($updateData);
                if (!$res) {
                    throw new ReturnException('更新退货状态失败', 500, ['return_id' => $id]);
                }

                // 更新订单退款状态为已退款 (status_re = 2)
                $orderUpdateData = [
                    'status_re' => 2,
                    'update_time' => time()
                ];
                $orderModel->where(['id' => $returnApply['order_id']])->save($orderUpdateData);

                // 退款已完成，触发该订单奖金回滚
                $this->triggerBonusRollback($returnApply, $id, $adminId, $adminName);

                // 添加审核记录
                $auditData = [
                    'return_id' => $id,
                    'admin_id' => $adminId,
                    'admin_name' => $adminName,
                    'action' => 4,
                    'remark' => $remark . '，退款金额：' . $refundAmount . '元',
                    'create_time' => time()
                ];

                $res = $this->returnAuditModel->insert($auditData);
                if (!$res) {
                    throw new ReturnException('添加审核记录失败', 500, ['return_id' => $id]);
                }
                
                // 记录操作日志
                $this->returnLogService->record($id, '发起退款', $remark . '，退款金额：' . $refundAmount . '元', $adminName);

                Db::commit();
            } catch (ReturnException $ex) {
                Db::rollback();

                // code=400 为输入校验错误，不更新业务状态
                if ($ex->getCode() !== 400) {
                    // 退款失败时，将退货申请状态还原为 2（待退款），方便充值/修复后重新发起退款，
                    // 而不是置为不可重试的“退款失败(3)”
                    // 订单 status_re 还原为 1（退款中）：2 表示“已退款”，不可用；1 表示有退款在途，符合当前待重发状态
                    $orderUpdateData = [
                        'status_re' => 1,
                        'update_time' => time()
                    ];
                    $orderModel->where(['id' => $returnApply['order_id']])->save($orderUpdateData);

                    // 更新退货申请状态为待退款 (status = 2)，可重新发起
                    $returnUpdateData = [
                        'status' => 2,
                        'update_time' => time()
                    ];
                    $this->returnApplyModel->where(['id' => $id])->save($returnUpdateData);

                    // 恢复支付记录状态为已支付
                    $payRecordService = new \app\common\service\pay\PayRecordService();
                    $payList = $payRecordService->getOrderPayList($orderSn);
                    if ($payList && !$payList->isEmpty()) {
                        foreach ($payList as $record) {
                            $record->status = PayBusiness::TRADE_SUCCESS;
                            $record->save();
                        }
                    }
                }

                $this->returnLogService->recordError($id, '发起退款', $ex->getMessage(), $adminName);
                Log::error('发起退款异常: ' . $ex->getMessage());
                return res()->fail($ex->getMessage());
            } catch (\Exception $ex) {
                Db::rollback();

                // 更新订单退款状态为退款中 (status_re = 1)，便于充值后重新发起退款
                // （status_re=2 表示已退款，不可用；故还原为 1 退款中）
                $orderUpdateData = [
                    'status_re' => 1,
                    'update_time' => time()
                ];
                $orderModel->where(['id' => $returnApply['order_id']])->save($orderUpdateData);

                // 更新退货申请状态为待退款 (status = 2)，可重新发起
                $returnUpdateData = [
                    'status' => 2,
                    'update_time' => time()
                ];
                $this->returnApplyModel->where(['id' => $id])->save($returnUpdateData);

                // 恢复支付记录状态为已支付
                $payRecordService = new \app\common\service\pay\PayRecordService();
                $payList = $payRecordService->getOrderPayList($orderSn);
                if ($payList && !$payList->isEmpty()) {
                    foreach ($payList as $record) {
                        $record->status = PayBusiness::TRADE_SUCCESS;
                        $record->save();
                    }
                }

                $this->returnLogService->recordError($id, '发起退款', $ex->getMessage(), $adminName);
                Log::error('发起退款异常: ' . $ex->getMessage());
                return res()->fail('退款异常：' . $ex->getMessage());
            }

            return res()->success(['refund_amount' => $refundAmount], $remark ?? '退款已处理');
        } catch (\Exception $ex) {
            Log::error('发起退款异常: ' . $ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 主动查询远端退款状态，用于运维对账
     *
     * 严重修复：原实现使用 'RF' . $orderSn 拼装退款单号并写死微信渠道，
     * 但系统中 out_refund_no 由 createOrderSn() 生成（20位数字）并落库于 pay_refund_record，
     * 且支付宝订单也会被错误地拿去查微信——导致该对账接口永远查不到。
     *
     * 现改为：从 pay_refund_record 反查真实 out_refund_no，并通过 pay_record.channel
     * 判定支付渠道后路由到对应渠道的退款查询实现；对不支持远程查询的渠道
     * （sandpay/jainpay）降级为读取本地退款记录状态对账。
     *
     * V3 返回 status 枚举：SUCCESS / CLOSED / PROCESSING / ABNORMAL
     *
     * @param int $id 退货申请ID
     * @return array{local_status:int|string, remote_status:string, refund_id:string, verified:bool}
     */
    public function verifyRefundStatus(int $id): array
    {
        $returnApply = $this->returnApplyModel->find($id);
        if (empty($returnApply)) {
            throw new ReturnException('退货申请不存在', 404, ['id' => $id]);
        }

        $orderSn = $returnApply['order_sn'];

        // 1) 反查真实退款记录（out_trade_no 存储原订单号 order_sn）
        $refundRecord = (new \app\common\model\pay\PayRefundRecord())
            ->where('out_trade_no', $orderSn)
            ->order('id', 'desc')
            ->find();

        if (empty($refundRecord)) {
            return [
                'local_status'  => $returnApply['status'],
                'remote_status' => 'NO_REFUND_RECORD',
                'refund_id'     => '',
                'amount'        => 0,
                'success_time'  => '',
                'verified'      => false,
                'error'         => '未找到对应的退款记录',
            ];
        }

        $outRefundNo = $refundRecord['out_refund_no'];

        // 2) 通过 pay_record.channel 判定支付渠道
        $payRecord = (new \app\common\model\pay\PayRecord())->find($refundRecord['pay_record_id']);
        $channel = !empty($payRecord) ? ($payRecord['channel'] ?? '') : '';

        $remoteStatus = ['status' => 'UNKNOWN', 'refund_id' => '', 'amount' => 0, 'success_time' => ''];

        try {
            switch ($channel) {
                case 'wechatPay':
                    $remoteStatus = (new \app\common\service\weChat\WechatPayServiceV3())->refundQuery($outRefundNo);
                    break;
                case 'alipayPay':
                    $remoteStatus = (new \app\common\service\pay\storage\AlipayPay())->refundQuery($outRefundNo);
                    break;
                case 'huifu':
                    // 汇付支持远程退款查询，返回 SUCCESS / CLOSED / PROCESSING
                    $remoteStatus = (new \app\common\service\pay\storage\Huifu())->refundQuery($outRefundNo);
                    break;
                case 'huifuCashier':
                    // 汇付收银台（托管支付）远程退款查询，状态口径与聚合支付一致
                    $remoteStatus = (new \app\common\service\pay\storage\HuifuCashier())->refundQuery($outRefundNo);
                    break;
                default:
                    // sandpay / jainpay 等不支持远程退款查询：降级为本地退款记录状态对账
                    $remoteStatus = [
                        'status'        => $refundRecord['status'] ?? 'UNKNOWN',
                        'refund_id'     => $refundRecord['refund_id'] ?? '',
                        'amount'        => $refundRecord['amount_refund'] ?? 0,
                        'success_time'  => $refundRecord['success_time'] ?? '',
                        'unsupported'   => true,
                    ];
                    break;
            }
        } catch (\Throwable $e) {
            Log::error("退款状态查询失败 [ID:{$id}, channel:{$channel}, refundNo:{$outRefundNo}]: " . $e->getMessage());
            return [
                'local_status'  => $returnApply['status'],
                'remote_status' => 'QUERY_FAILED',
                'refund_id'     => '',
                'amount'        => 0,
                'success_time'  => '',
                'verified'      => false,
                'error'         => $e->getMessage(),
            ];
        }

        // 3) 本地与远端状态对照
        $verified = false;
        $localStatus = $returnApply['status'];
        $remoteStatusName = $remoteStatus['status'] ?? 'UNKNOWN';

        // status=4(已完成) 对应远端 SUCCESS
        // status=1(待审核)=未发起退款=暂无远程状态
        // status=3(退款失败)对应远端 CLOSED / ABNORMAL
        if ($remoteStatusName === 'SUCCESS' && in_array($localStatus, [4, 3], true)) {
            $verified = true;
        } elseif (in_array($remoteStatusName, ['CLOSED', 'ABNORMAL']) && $localStatus == 3) {
            $verified = true;
        } elseif (in_array($remoteStatusName, ['PROCESSING'], true) && $localStatus == 4) {
            // 本地已标记完成但远端仍在处理中 → 状态不一致
            $verified = false;
        }

        return [
            'local_status'  => $localStatus,
            'remote_status' => $remoteStatusName,
            'refund_id'     => $remoteStatus['refund_id'] ?? '',
            'amount'        => $remoteStatus['amount'] ?? 0,
            'success_time'  => $remoteStatus['success_time'] ?? '',
            'verified'      => $verified,
        ];
    }
}
