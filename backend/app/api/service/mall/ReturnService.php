<?php

namespace app\api\service\mall;

use app\api\model\mall\MallOrder;
use app\api\model\mall\MallOrderGoods;
use app\common\model\mall\MallReturnApply;
use app\common\model\mall\MallReturnGoods;
use app\common\model\mall\MallGoodsSku;
use app\common\exceptions\AppException;
use app\common\exceptions\ReturnException;
use support\Log;
use think\facade\Db;
use app\common\service\mall\ReturnLogService;

class ReturnService
{
    /**
     * 退货申请表模型
     * @var MallReturnApply
     */
    protected $returnApplyModel;

    /**
     * 订单模型
     * @var MallOrder
     */
    protected $orderModel;

    /**
     * 订单商品模型
     * @var MallOrderGoods
     */
    protected $orderGoodsModel;

    /**
     * 退货物流模型
     * @var \app\common\model\mall\MallReturnExpress
     */
    protected $returnExpressModel;

    /**
     * 退货审核记录模型
     * @var \app\common\model\mall\MallReturnAudit
     */
    protected $returnAuditModel;

    /**
     * 退货日志服务
     * @var ReturnLogService
     */
    protected $returnLogService;

    public function __construct()
    {
        $this->returnApplyModel = new MallReturnApply();
        $this->orderModel = new MallOrder();
        $this->orderGoodsModel = new MallOrderGoods();
        $this->returnExpressModel = new \app\common\model\mall\MallReturnExpress();
        $this->returnAuditModel = new \app\common\model\mall\MallReturnAudit();
        $this->returnLogService = new ReturnLogService();
    }

    /**
     * 处理退货图片参数
     * 将逗号分隔的图片路径转换为竖线分隔，并移除末尾逗号
     */
    protected static function processReturnImages($images)
    {
        if (empty($images)) {
            return '';
        }

        $images = trim($images);
        
        $images = str_replace(',', '|', $images);
        
        $images = rtrim($images, '|');
        
        return $images;
    }

    /**
     * 退货申请页面数据
     */
    public function applyPage($uid, $order_id)
    {
        try {
            if (empty($uid) || empty($order_id)) {
                return res()->fail('参数有误');
            }

            // 查询订单信息
            $orderInfo = $this->orderModel->where(['id' => $order_id, 'uid' => $uid])->find();
            if (empty($orderInfo)) {
                return res()->fail('订单不存在');
            }

            // 商品礼包 / 算力礼包整体不支持售后（文档 2.1）：已付订金走订单"退订金"、付清尾款不支持退款。
            // 任何阶段的礼包订单均不允许提交售后申请，统一引导至订单取消/退订金流程。
            if (\app\common\service\mall\GiftOrderHelper::isGiftOrder($orderInfo)) {
                return res()->fail('商品礼包/算力礼包不支持售后退款，如需退款请通过订单详情操作');
            }

            // 检查订单状态是否允许退货
            if (!in_array($orderInfo['status'], [1, 2, 3, 4])) {
                return res()->fail('当前订单状态不允许退货');
            }

            // 检查是否已经申请过退货
            $returnApply = $this->returnApplyModel->where(['order_id' => $order_id, 'uid' => $uid])->find();
            if ($returnApply) {
                return res()->fail('该订单已经申请过退货');
            }

            // 获取订单商品列表
            $orderGoods = $this->orderGoodsModel->where(['order_id' => $order_id])->select();
            if (empty($orderGoods)) {
                return res()->fail('订单商品不存在');
            }

            // 可选择的退货方式
            $returnTypes = [];
            if ($orderInfo['status'] == 1 || $orderInfo['status'] == 2) {
                // 未发货，只能选择仅退款
                $returnTypes[] = ['value' => 1, 'label' => '仅退款'];
            } else {
                // 已发货，可以选择退货退款
                $returnTypes[] = ['value' => 1, 'label' => '仅退款'];
                $returnTypes[] = ['value' => 2, 'label' => '退货退款'];
            }

            // 退货原因选项
            $returnReasons = [
                '商品质量问题',
                '商品描述与实际不符',
                '商品损坏',
                '商品缺货',
                '拍错/多拍',
                '其他原因'
            ];

            $data = [
                'order_info' => $orderInfo,
                'order_goods' => $orderGoods,
                'return_types' => $returnTypes,
                'return_reasons' => $returnReasons,
                'goods_type' => $orderInfo['goods_type'] ?? 0
            ];

            return res()->success($data, '获取成功');
        } catch (\Exception $ex) {
            setErrLog('操作异常', $ex);
            return res()->fail('操作异常');
        }
    }

    /**
     * 提交退货申请
     */
    public function apply($uid, $data)
    {
        try {
            if (empty($uid) || empty($data['order_id']) || empty($data['return_type']) || empty($data['return_reason'])) {
                return res()->fail('参数有误');
            }

            // 查询订单信息
            $orderInfo = $this->orderModel->where(['id' => $data['order_id'], 'uid' => $uid])->find();
            if (empty($orderInfo)) {
                return res()->fail('订单不存在');
            }

            // 商品礼包 / 算力礼包整体不支持售后（文档 2.1）：已付订金走订单"退订金"、付清尾款不支持退款。
            // 任何阶段的礼包订单均不允许提交售后申请，统一引导至订单取消/退订金流程。
            if (\app\common\service\mall\GiftOrderHelper::isGiftOrder($orderInfo)) {
                return res()->fail('商品礼包/算力礼包不支持售后退款，如需退款请通过订单详情操作');
            }

            // 检查订单状态是否允许退货
            if (!in_array($orderInfo['status'], [1, 2, 3, 4])) {
                return res()->fail('当前订单状态不允许退货');
            }

            // 检查是否已经申请过退货
            $returnApply = $this->returnApplyModel->where(['order_id' => $data['order_id'], 'uid' => $uid])->find();
            if ($returnApply) {
                return res()->fail('该订单已经申请过退货');
            }

            // 检查退货方式是否合法
            if ($orderInfo['status'] == 1 || $orderInfo['status'] == 2) {
                // 未发货，只能选择仅退款
                if ($data['return_type'] != 1) {
                    return res()->fail('未发货订单只能选择仅退款');
                }
            }

            // 检查商品列表
            if (empty($data['goods_list'])) {
                return res()->fail('请选择要退货的商品');
            }

            // 解析商品列表（支持JSON字符串格式）
            $goodsListInput = $data['goods_list'];
            if (is_string($goodsListInput)) {
                $goods_list = json_decode($goodsListInput, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    return res()->fail('商品列表格式错误');
                }
            } else {
                $goods_list = $goodsListInput;
            }

            if (empty($goods_list) || !is_array($goods_list)) {
                return res()->fail('请选择要退货的商品');
            }

            // 计算退款金额
            $returnAmount = 0;
            $isGiftOrder = \app\common\service\mall\GiftOrderHelper::isGiftOrder($orderInfo);
            foreach ($goods_list as $goods) {
                $orderGoods = $this->orderGoodsModel->where(['id' => $goods['order_goods_id'], 'order_id' => $data['order_id']])->find();
                if (empty($orderGoods)) {
                    return res()->fail('订单商品不存在');
                }
                $returnAmount += $orderGoods['finish'];
            }
            // 礼包仅付订金(paid_stage=1)时，退款金额不得超过实际已付订金，避免超额退款资损
            if ($isGiftOrder && (int)($orderInfo['paid_stage'] ?? 0) === 1) {
                $deposit = (float)($orderInfo['deposit_amount'] ?? 0);
                if ($deposit > 0 && $returnAmount > $deposit) {
                    $returnAmount = $deposit;
                }
            }

            try {
                Db::transaction(function () use ($data, $returnAmount, $goods_list, $orderInfo, $uid) {
                    // 创建退货申请
                    $returnApplyData = [
                        'uid' => $uid,
                        'username' => $orderInfo['username'],
                        'order_id' => $data['order_id'],
                        'order_sn' => $orderInfo['order_sn'],
                        'shop_id' => $orderInfo['shop_id'],
                        'return_type' => $data['return_type'],
                        'return_amount' => $returnAmount,
                        'return_reason' => $data['return_reason'],
                        'return_desc' => $data['return_desc'] ?? '',
                        'return_images' => self::processReturnImages($data['return_images'] ?? ''),
                        'status' => 0,
                        'create_time' => msectime(),
                        'update_time' => msectime()
                    ];

                    $returnId = $this->returnApplyModel->insertGetId($returnApplyData);
                    if (!$returnId) {
                        throw new ReturnException('创建退货申请失败', 500, ['order_id' => $data['order_id']]);
                    }

                    // 创建退货商品记录
                    foreach ($goods_list as $goods) {
                        $orderGoods = $this->orderGoodsModel->where(['id' => $goods['order_goods_id'], 'order_id' => $data['order_id']])->find();
                        $returnGoodsData = [
                            'return_id' => $returnId,
                            'order_goods_id' => $goods['order_goods_id'],
                            'goods_id' => $orderGoods['goods_id'],
                            'goods_name' => $orderGoods['goods_name'],
                            'goods_image' => is_array($orderGoods['goods_image']) ? $orderGoods['goods_image']['path'] : $orderGoods['goods_image'],
                            'goods_sku_id' => $orderGoods['sku_id'] ?? 0,
                            'sku_attr' => $orderGoods['key'] ?? '',
                            'return_quantity' => $goods['num'],
                            'unit_price' => $orderGoods['price'],
                            'total_price' => $orderGoods['finish'] * $goods['num'],
                            'create_time' => msectime(),
                            'update_time' => msectime()
                        ];

                        $res = (new MallReturnGoods())->insert($returnGoodsData);
                        if (!$res) {
                            throw new ReturnException('创建退货商品记录失败', 500, ['return_id' => $returnId, 'goods_id' => $goods['goods_id']]);
                        }
                    }

                    // 更新订单状态为退款中
                    $orderUpdateRes = $this->orderModel->where(['id' => $data['order_id']])->save(['status_re' => 1]);
                    if (!$orderUpdateRes) {
                        throw new ReturnException('更新订单状态失败', 500, ['order_id' => $data['order_id']]);
                    }

                    // 记录操作日志
                    $this->returnLogService->record($returnId, '提交申请', '用户提交退货申请，退款金额：' . $returnAmount, $orderInfo['username']);
                });
            } catch (ReturnException $ex) {
                // 记录异常日志
                $this->returnLogService->recordError(0, '提交申请', $ex->getMessage(), $orderInfo['username']);
                setErrLog('用户提交退货申请异常1: ', $ex);
                return res()->fail($ex->getMessage());
            } catch (\Throwable $ex) {
                // 记录异常日志
                $this->returnLogService->recordError(0, '提交申请', $ex->getMessage(), $orderInfo['username']);
                setErrLog('用户提交退货申请异常2: ', $ex);
                return res()->fail('操作异常');
            }

            return res()->success(null, '退货申请提交成功');
        } catch (\Exception $ex) {
            setErrLog('用户提交退货申请异常3: ', $ex);
            return res()->fail('操作异常');
        }
    }

    /**
     * 退货申请列表
     */
    public function list($uid, $page, $limit, $status_type = '')
    {
        try {
            if (empty($uid)) {
                return res()->fail('参数有误');
            }

            if ($limit <= 0) {
                $limit = 10;
            }
            if ($page <= 0) {
                $page = 1;
            }

            $query = $this->returnApplyModel->where(['uid' => $uid]);
            
            $statusTypeMap = [
                1 => [0, 1],
                2 => [2, 3],
                3 => [4, 5, 6]
            ];
            
            if ($status_type !== '' && $status_type !== null && isset($statusTypeMap[$status_type])) {
                $query = $query->whereIn('status', $statusTypeMap[$status_type]);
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

            $returnGoodsModel = new MallReturnGoods();
            $skuModel = new MallGoodsSku();

            foreach ($list as $item) {
                $item['status_name'] = $statusArr[$item['status']] ?? '';
                $item['type_name'] = $typeArr[$item['return_type']] ?? '';
                
                $goodsList = $returnGoodsModel->where(['return_id' => $item['id']])->select();
                $goodsData = [];
                foreach ($goodsList as $goods) {
                    $skuInfo = null;
                    if (!empty($goods['goods_sku_id'])) {
                        $skuInfo = $skuModel->find($goods['goods_sku_id']);
                    }
                    
                    $goodsData[] = [
                        'goods_name' => $goods['goods_name'] ?? '',
                        'goods_image' => $goods['goods_image'],
                        'sku_name' => $skuInfo ? ($skuInfo['key_name'] ?? '') : ($goods['sku_attr'] ?? ''),
                        'price' => $goods['unit_price'] ?? '0.00',
                        'quantity' => $goods['return_quantity'] ?? 0,
                        'total' => $goods['total_price'] ?? '0.00'
                    ];
                }
                $item['goods_list'] = $goodsData;
            }

            return res()->success($list, '获取成功');
        } catch (\Exception $ex) {
            setErrLog('获取退货列表异常', $ex);
            return res()->fail('操作异常');
        }
    }

    /**
     * 退货申请详情
     */
    public function info($uid, $return_id)
    {
        try {
            if (empty($uid) || empty($return_id)) {
                return res()->fail('参数有误');
            }

            $info = $this->returnApplyModel->where(['id' => $return_id, 'uid' => $uid])->find();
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
            
            // 解析退货地址
            if (!empty($info['return_address'])) {
                $info['return_address'] = json_decode($info['return_address'], true);
            } else {
                $info['return_address'] = null;
            }

            // 获取退货商品
            $returnGoods = (new MallReturnGoods())->where(['return_id' => $return_id])->select();
        
            $info['return_goods'] = $returnGoods;

            // 获取退货物流信息
            $returnExpress = $this->returnExpressModel->where(['return_id' => $return_id])->find();
            $info['return_express'] = $returnExpress;

            // 已拒绝(status=5)：关联审核记录返回拒绝原因
            // 拒绝原因由后台 reject() 写入 mall_return_audit(action=2 审核拒绝)的 remark 字段
            $info['about'] = '';
            if ((int)$info['status'] === 5) {
                $rejectAudit = $this->returnAuditModel
                    ->where(['return_id' => $return_id, 'action' => 2])
                    ->order('id', 'desc')
                    ->find();
                if (!empty($rejectAudit)) {
                    $info['about'] = (string)($rejectAudit['remark'] ?? '');
                }
            }

            return res()->success($info, '获取成功');
        } catch (\Exception $ex) {
            setErrLog('获取退货详情异常', $ex);
            return res()->fail('操作异常');
        }
    }

    /**
     * 填写退货物流信息
     */
    public function fillExpress($uid, $data)
    {
        try {
            if (empty($uid) || empty($data['return_id']) || empty($data['express_company']) || empty($data['express_no'])) {
                return res()->fail('参数有误');
            }

            // 查询退货申请信息
            $returnApply = $this->returnApplyModel->where(['id' => $data['return_id'], 'uid' => $uid])->find();
            if (empty($returnApply)) {
                return res()->fail('退货申请不存在');
            }

            // 检查退货申请状态是否为审核通过
            if ($returnApply['status'] != 1) {
                return res()->fail('当前退货申请状态不允许填写物流信息');
            }

            // 检查是否已经填写过物流信息
            $existingExpress = $this->returnExpressModel->where(['return_id' => $data['return_id']])->find();
            if ($existingExpress) {
                return res()->fail('已经填写过物流信息');
            }

            try {
                Db::transaction(function () use ($data, $returnApply) {
                    // 创建退货物流信息
                    $expressData = [
                        'return_id' => $data['return_id'],
                        'express_company' => $data['express_company'],
                        'express_no' => $data['express_no'],
                        'shipping_time' => time(),
                        'create_time' => msectime(),
                        'update_time' => msectime()
                    ];

                    $res = $this->returnExpressModel->insert($expressData);
                    if (!$res) {
                        throw new ReturnException('填写物流信息失败', 500, ['return_id' => $data['return_id']]);
                    }

                    $this->returnApplyModel->where(['id' => $data['return_id']])->save([
                        'status' => 2,
                        'update_time' => msectime()
                    ]);

                    // 记录操作日志
                    $this->returnLogService->record($data['return_id'], '填写物流', '用户填写退货物流信息，快递公司：' . $data['express_company'] . '，快递单号：' . $data['express_no'], $returnApply['username']);
                });
            } catch (ReturnException $ex) {
                // 记录异常日志
                $this->returnLogService->recordError($data['return_id'], '填写物流', $ex->getMessage(), $returnApply['username']);
                Log::error('用户填写退货物流信息异常: ' . $ex->getMessage());
                return res()->fail($ex->getMessage());
            } catch (\Throwable $ex) {
                // 记录异常日志
                $this->returnLogService->recordError($data['return_id'], '填写物流', $ex->getMessage(), $returnApply['username']);
                Log::error('用户填写退货物流信息异常: ' . $ex->getMessage());
                return res()->fail('操作异常');
            }

            return res()->success(null, '物流信息填写成功');
        } catch (\Exception $ex) {
            Log::error('用户填写退货物流信息异常: ' . $ex->getMessage());
            return res()->fail('操作异常');
        }
    }
}
