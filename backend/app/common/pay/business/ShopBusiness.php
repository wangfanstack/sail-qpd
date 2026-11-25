<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/8/1
 * Time: 11:24
 */

namespace app\common\pay\business;

use app\common\interfaces\PayLogicInterface;
use app\common\model\mall\MallOrderGoods;
use app\common\model\user\UserDistributor;
use app\common\model\user\UserTotal;
use app\common\model\Users;
use app\common\service\CHttpResponse;
use app\common\service\mall\GiftOrderHelper;
use app\common\service\mall\MallOrderService;
use app\common\service\mall\VirtualCodeService;
use support\exception\BusinessException;
use think\facade\Db;

class ShopBusiness implements PayLogicInterface
{
    /**
     * 记录「查不到订单」的真实原因。
     *
     * 「单号不存在」「单号存在但归属 uid 不匹配」「已被软删除」三种情况对外都返回
     * 「订单不存在」，排查时无法区分（历史偶发问题即因此难以定位）。
     * 这里用不带软删除作用域的裸查询复核一次，仅落日志，不改变对外返回文案
     * （避免向调用方泄露订单是否存在）。
     *
     * @param int $uid 当前登录用户
     * @param string $orderSn 子订单号或合单号
     * @param string $scene 触发场景：payment=拉起收银台 / before=提交支付
     */
    private function logOrderNotFound($uid, string $orderSn, string $scene): void
    {
        try {
            $probe = Db::name('mall_order')
                ->where(function ($query) use ($orderSn) {
                    $query->where('order_sn', $orderSn)->whereOr('merge_order_no', $orderSn);
                })
                ->field('id,uid,del_time')
                ->limit(1)
                ->select();
            if ($probe->isEmpty()) {
                $reason = 'sn_not_found';
                $probeUid = '-';
            } else {
                $row = $probe[0];
                $reason = ((int)$row['del_time'] > 0) ? 'sn_deleted' : 'uid_mismatch';
                $probeUid = $row['uid'];
            }
            setErrLog(sprintf(
                '[支付查单失败] scene=%s reason=%s orderSn=%s uid=%s ownerUid=%s',
                $scene,
                $reason,
                $orderSn,
                $uid,
                $probeUid
            ));
        } catch (\Throwable $e) {
            // 诊断日志绝不能影响主流程
            setErrLog('[支付查单失败] 诊断日志写入异常：' . $e->getMessage());
        }
    }

    public function payment($uid, $orderSn, $params): CHttpResponse
    {
        $service = new MallOrderService();
        $orders = $service->getOrderList($orderSn, $uid);
        if (empty($orders)) {
            $this->logOrderNotFound($uid, $orderSn, 'payment');
            return res()->fail('商品订单不存在');
        }
        $amount = $service->getOrderAmount($orderSn, $uid);
        // 礼包分期：收银台展示金额随阶段切换为本次应付（订金/尾款），与 before() 保持一致
        $giftOrder = null;
        $giftStage = 0;
        foreach ($orders as $o) {
            if (GiftOrderHelper::isGiftOrder($o)) {
                $giftOrder = $o;
                $giftStage = (int)$o['paid_stage'];
                break;
            }
        }
        if ($giftOrder) {
            $stage = (int)$giftOrder['paid_stage'];
            $amount = ($stage === 1)
                ? (float)($giftOrder['balance_amount'] ?? 0)
                : (float)($giftOrder['deposit_amount'] ?? $giftOrder['finish']);
            // 组合订单：补上未支付的普通子单金额（已随订金付清的普通子单不再计入本次应付）
            foreach ($orders as $o) {
                if (!GiftOrderHelper::isGiftOrder($o) && (int)$o['status'] < 2) {
                    $amount += (float)$o['finish'];
                }
            }
        }
        $finish = $amount;
        return res()->success([
            'finish' => $finish,
            'is_gift' => $giftOrder ? 1 : 0,               // 1=礼包订单（组合订单中含礼包子单也为 1）
            'goods_type' => (int)($giftOrder['goods_type'] ?? 0), // 2=商品礼包 3=算力礼包 0=非礼包
            'paid_stage' => $giftStage,                    // 0=未付订金 1=已付订金待尾款 2=已付清（收银台不出现）
            'stage_text' => $giftOrder ? ($giftStage === 1 ? '尾款' : '订金') : '',
        ]);
    }

    public function before($uid, $payment, $orderSn, $params): CHttpResponse
    {
        $service = new MallOrderService();
        $orders = $service->getOrderList($orderSn, $uid);
        if (empty($orders)) {
            $this->logOrderNotFound($uid, $orderSn, 'before');
            return res()->fail('商品订单不存在');
        }
        $finish = 0;
        $orderTotal = 0;
        $giftStageText = '';
        foreach ($orders as $order) {
            $isGift = GiftOrderHelper::isGiftOrder($order);
            // 组合订单中已随订金付清的普通子单：不参与本次应付金额计算，也不拦截（保证礼包尾款阶段可正常支付）
            $normalPaid = !$isGift && (int)$order['status'] >= 2;
            // 礼包分期：已付订金(paid_stage=1, status 保持 0)但尾款未付，属于正常待支付，不拦截
            if ($order['status'] >= 1 && !((int)$order['paid_stage'] === 1) && !$normalPaid) {
                return res()->fail('订单已付款');
            }
            if ($order['status_cx'] != 0) {
                return res()->fail('订单已取消');
            }
            if (!in_array($order['status_re'], [0,3])) {
                return res()->fail('订单退款处理中');
            }
            if ($isGift) {
                // 礼包分期：本次应付金额随支付阶段切换（订金 → 尾款），而非订单全额
                $amount = ((int)$order['paid_stage'] === 1)
                    ? (float)($order['balance_amount'] ?? 0)
                    : (float)($order['deposit_amount'] ?? $order['finish']);
            } elseif (!$normalPaid) {
                $amount = (float)$order['finish'];
            } else {
                $amount = 0; // 已付清的普通子单不再重复计费
            }
            $finish += $amount;
            // 订单应付总额始终计入全部子单（礼包分期 = 订金 + 尾款 + 普通子单），保证各阶段 pay_amount 一致
            $orderTotal += (float)$order['finish'];
            // 礼包订单：根据已付阶段生成支付标题（订金/尾款）；组合订单用通用标题，避免普通子单误显礼包标题
            if ($isGift && count($orders) === 1) {
                $giftStageText = ((int)$order['paid_stage'] === 1) ? '礼包尾款' : '礼包订金';
            }
        }
        $result = [
            'fromId' => $orderSn,
            'pay_amount' => $orderTotal,       // 订单应付总额（checkIsPay 按此判断是否付清）
            'stage_amount' => $finish,          // 本次阶段应付金额（礼包分期=订金/尾款，普通订单=订单全额）
            'subject' => $giftStageText ?: '订单支付',
            'goods_name' => $giftStageText ?: '服务费',
            'is_merge' => count($orders) > 1 ? 1 : 0,
        ];
        // 组合订单时存多个订单id
        if ($result['is_merge']) {
            $result['order_info'] = array_column($orders, 'order_sn');
        }
        return res()->success($result);
    }

    public function after($uid, $payment, $orderSn, $params): CHttpResponse
    {
        return res()->success();
    }

    public function success($uid, $payment, $orderSn, $payAmount, $checkResult): CHttpResponse
    {
        $service = new MallOrderService();
        $orderInfo = $service->getOrderInfo($orderSn, $uid);
        if (empty($orderInfo)) {
            throw new BusinessException('商品订单不存在'); // 直接中断支付
        }
        // 支付成功订单状态（改造计划 §6.2）：按 need_shipping 判定——
        // 含普通商品（need_shipping=1）置 2（待发货/签收）；纯虚拟（need_shipping=0，含单独虚拟商品/全虚拟礼包/历史算力礼包）置 5（订单完成）
        $isGift = GiftOrderHelper::isGiftOrder($orderInfo);
        $paidStatus = GiftOrderHelper::needShipping($orderInfo) ? 2 : 5;
        // 已付总额（含本次支付，pay() 已先将本笔记录落库），用于判断礼包是否付清
        // 注意：支付记录 from_id 存的是收银台传入的合单号（merge_order_no），合单子订单须按合单号统计，否则查不到已付记录导致 paidTotal=0
        $payFromId = !empty($orderInfo['merge_order_no']) ? $orderInfo['merge_order_no'] : $orderSn;
        $paidTotal = (float)((new \app\common\service\pay\PayRecordService())->getOrderPayFinishInfo($payFromId)['finish'] ?? 0);
        $orderFinish = (float)$orderInfo['finish'];
        // 金额容差比较，避免浮点精度导致"付清"误判（与 PayRefundService 容差风格一致）
        $fullyPaid = ($orderFinish > 0 && (float)sub($paidTotal, $orderFinish) >= -0.01);

        // 礼包分两笔支付：仅付订金（未付清）时，仅更新阶段，不触发分销/奖金/PV，等待尾款
        if ($isGift && !$fullyPaid && (int)$orderInfo['paid_stage'] !== 2) {
            $orderInfo->save([
                'status' => 0,        // 礼包仅付订金：订单保持未付款状态（待付尾款），付清尾款后再置为已付款
                'paid_stage' => 1,
                'pay_time' => time(),
            ]);
            return res()->success();
        }

        // 已付清（普通订单 或 礼包尾款付清）：执行原支付成功流程
        // 幂等保护：礼包订单已处于 paid_stage=2 时直接返回，避免重复发放分销/奖金/PV
        if ($isGift && (int)$orderInfo['paid_stage'] === 2) {
            return res()->success();
        }
        $res = $orderInfo->save([
            'status' => $paidStatus,
            'pay_time' => time(),
            'paid_stage' => $isGift ? 2 : $orderInfo['paid_stage'],
        ]);
        if (!$res) {
            throw new BusinessException('订单更新已支付状态失败'); // 直接中断支付
        }
        // 决策1：原 goods_type==1 发签到资格逻辑已整段移除（type=1 现收敛为虚拟商品，当前系统无签到商品）
        // 虚拟商品（type=1，含礼包子虚拟项）：支付成功即时生成兑换码（幂等，重复调用不重复生成）
        $virtualRows = (new MallOrderGoods())
            ->where(['order_id' => $orderInfo['id'], 'is_virtual' => 1])
            ->field('id,goods_id,goods_name,quantity')
            ->select();
        $virtualRows = !empty($virtualRows) ? $virtualRows->toArray() : [];
        if (!empty($virtualRows)) {
            $rows = [];
            foreach ($virtualRows as $vr) {
                $rows[] = [
                    'order_goods_id' => (int)$vr['id'],
                    'goods_id' => (int)$vr['goods_id'],
                    'goods_name' => (string)$vr['goods_name'],
                    'quantity' => (int)$vr['quantity'],
                ];
            }
            try {
                VirtualCodeService::generateForOrder((int)$orderInfo['id'], (string)$orderInfo['order_sn'], $rows);
            } catch (\Exception $e) {
                setErrLog('虚拟商品兑换码生成失败 order_id=' . $orderInfo['id'] . ' msg=' . $e->getMessage());
            }
        }
        if ($isGift) { //礼包订单参与结算（订金/尾款付清后触发；历史 2/3 经垫片同样进入）
            // 0 元身份归属处理（方案 §3.16，支付成功同步链路）：
            // 未签协议（zero_signed=0）→ 清零 is_zero_distributor（A 路径：先购后签，回归正常流程）；
            // 已签协议（zero_signed=1）→ 保留（B 路径：先签后购，升级期延续 0 元身份至注册完成）。
            // 必须前置于 onGiftPackPurchased（白名单开通判定需读取最终身份状态）；
            // 异常仅记录日志，绝不阻断支付成功主流程。
            try {
                $this->settleZeroIdentityOnGiftPaid($uid);
            } catch (\Exception $e) {
                setErrLog('0元身份归属处理失败 uid=' . $uid . ' msg=' . $e->getMessage());
            }
            //创建分销员申请记录，开放分销中心入口
            UserDistributor::createApply($uid);
            // 白名单自动开通：若用户为全跳白名单，购买礼包成功即直接成为分销员（无需二次确认）
            // 异常仅记录日志，绝不阻断支付成功主流程
            try {
                (new \app\api\service\distributor\DistributorService())->onGiftPackPurchased($uid);
            } catch (\Exception $e) {
                setErrLog('礼包白名单自动开通失败 uid=' . $uid . ' msg=' . $e->getMessage());
            }
            //推奖金队列
            $q_data = [
                'from_id' => $orderInfo['id'],
                'from_uid' => $uid,
                'type' => 1,
                'time' => getdate(time())
            ];
            queue('bonus')->send($q_data);
            // 累计已购礼包PV（含复购），用于佣金基数烧伤（PV口径）
            $giftPv = (new MallOrderGoods())->where(['order_id' => $orderInfo['id']])->sum('pv_value');
            if ($giftPv > 0) {
                (new UserTotal())->where('uid', $uid)->save([
                    'gift_amount' => Db::raw('gift_amount + ' . number_format((float)$giftPv, 4, '.', ''))
                ]);
            }
            // 纯虚拟礼包（need_shipping=0）：订单状态已在上方直接置 5（订单完成），不走发货/签收流程
        } elseif ((int)$orderInfo['goods_type'] === 0) { //普通商品（type=0 且非礼包）
            // 普通商品含PV值则触发推荐收益（按买家等级分派）
            $pvValue = (new MallOrderGoods())->where(['order_id' => $orderInfo['id']])->sum('pv_value');
            if($pvValue > 0) {
                $q_data = [
                    'from_id' => $orderInfo['id'],
                    'from_uid' => $uid,
                    'type' => 3,
                    'time' => getdate(time())
                ];
                queue('bonus')->send($q_data);
            }
        }
        return res()->success();
    }

    /**
     * 0 元身份归属处理（礼包付清支付成功同步链路，方案 §3.16，v8.0 点1）
     *
     * 按签署态分流（产品确认）：
     *  - 未签协议（zero_signed=0，A 路径：先购后签）→ 清零 is_zero_distributor=0，回归正常流程；
     *  - 已签协议（zero_signed=1，B 路径：先签后购）→ 保留 is_zero_distributor=1，
     *    升级期（落位后至注册前）延续 0 元身份：可正常推广、拿奖按 0 元烧伤口径（88.99 等效）、
     *    白名单全期拦截（§3.17）；注册完成（DistributorService::doRegister）后按正式标准结算。
     *
     * 幂等与并发：条件化 UPDATE（仅作用于"未签的 0 元用户"）——重复支付回调无副作用；
     * 与"签署"并发时先到者生效（签署在后则本次已清零，后续由正式签署分支正常推进流程）。
     *
     * @param int $uid
     */
    private function settleZeroIdentityOnGiftPaid(int $uid): void
    {
        if ($uid <= 0) {
            return;
        }
        $isZero = (int)(new Users())->where('id', $uid)
            ->whereNull('del_time')->value('is_zero_distributor');
        if ($isZero !== 1) {
            return; // 非 0 元身份（普通用户/已清零用户）：无操作（幂等）
        }
        $zeroSigned = (int)(new UserDistributor())->where('uid', $uid)
            ->whereNull('del_time')->value('zero_signed');
        if ($zeroSigned === 1) {
            return; // B 路径：保留 0 元身份（不做写入，幂等天然成立）
        }
        // A 路径：条件化 UPDATE 清零（幂等 + 并发原子判定）
        (new Users())->where('id', $uid)
            ->where('is_zero_distributor', 1)
            ->save(['is_zero_distributor' => 0]);
    }

    public function failed($uid, $payment, $orderSn, $payAmount, $checkResult): CHttpResponse
    {
        return res()->success();
    }

    public function callback($fromId, $payRecordInfo): CHttpResponse
    {
        $service = new MallOrderService();
        $orderInfo = $service->getOrderInfo($fromId);
        return res()->success(['uid' => $orderInfo['uid'], 'order_sn' => $orderInfo['order_sn']]);
    }

    public function refund($uid, $orderSn)
    {
        $service = new MallOrderService();
        $orderInfo = $service->getOrderInfo($orderSn);
        if (empty($orderInfo)) {
            throw new BusinessException('商品订单不存在'); // 直接中断支付
        }
        $orderInfo->status = 5; // 退款完成：订单置"已完成"（显示层按 status_re=2 显示"已退款"，统计需排除）
        // 礼包分期订单退款后复位支付阶段，避免列表/统计出现"已取消但已付订金"的中间态
        if (GiftOrderHelper::isGiftOrder($orderInfo)) {
            $orderInfo->paid_stage = 0;
        }
        $orderInfo->save();
        return res()->success();
    }
}