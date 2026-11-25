<?php

namespace app\common\service\mall;

use app\common\model\mall\MallOrder;
use app\common\model\mall\MallOrderVirtualCode;
use app\common\service\ConfigArrayService;
use support\Log;
use think\facade\Db;

/**
 * 虚拟商品订单兑换码服务（改造计划 §4.6 / §5.3）
 * - 虚拟商品 / 礼包虚拟子项支付成功后即时生成（幂等，可重复调用）
 * - 订单详情关联查询（virtual_codes[] 汇总）
 * - 用户核销（可配置核销动作 virtual_code_redeem）
 */
class VirtualCodeService
{
    /** 兑换码状态：有效 */
    const STATUS_VALID = 0;
    /** 兑换码状态：已使用 */
    const STATUS_USED = 1;
    /** 兑换码状态：已作废 */
    const STATUS_VOIDED = 2;

    /**
     * 读取生成规则配置（virtual_code_rule：length/type/expire_days）
     * @return array{length:int,type:int,expire_days:int}
     */
    public static function getCodeRule(): array
    {
        try {
            $rule = (new ConfigArrayService())->getParam('virtual_code_rule');
        } catch (\Throwable $e) {
            $rule = [];
        }
        return [
            'length'      => max(6, (int)($rule['length'] ?? 12)),
            'type'        => (int)($rule['type'] ?? 2),
            'expire_days' => max(0, (int)($rule['expire_days'] ?? 0)),
        ];
    }

    /**
     * 读取核销动作配置（virtual_code_redeem：action/action_name）
     * @return array
     */
    public static function getRedeemConfig(): array
    {
        try {
            $conf = (new ConfigArrayService())->getParam('virtual_code_redeem');
        } catch (\Throwable $e) {
            $conf = [];
        }
        return [
            'action'      => (string)($conf['action'] ?? '1'),
            'action_name' => (string)($conf['action_name'] ?? '默认核销'),
        ];
    }

    /**
     * 为订单生成虚拟商品兑换码（幂等：每行按购买数量生成，已生成份数不重复补发）
     * @param int   $orderId     订单ID
     * @param string $orderSn    订单编号
     * @param array $virtualRows 虚拟商品行，每项：order_goods_id/goods_id/goods_name/quantity
     * @return int 本次新生成数量
     */
    public static function generateForOrder(int $orderId, string $orderSn, array $virtualRows): int
    {
        if ($orderId <= 0 || empty($virtualRows)) {
            return 0;
        }
        $model = new MallOrderVirtualCode();
        // 过滤无效行
        $rows = array_values(array_filter($virtualRows, function ($row) {
            return !empty($row['goods_id']);
        }));
        if (empty($rows)) {
            return 0;
        }
        // 已生成份数（按 order_goods_id 汇总，用于按行数量补足幂等）
        $existingCount = [];
        $ogIds = array_values(array_unique(array_filter(array_column($rows, 'order_goods_id'))));
        if (!empty($ogIds)) {
            $countRows = $model->where('order_id', $orderId)
                ->whereIn('order_goods_id', $ogIds)
                ->field('order_goods_id, count(id) as cnt')
                ->group('order_goods_id')
                ->select();
            foreach (($countRows ? $countRows->toArray() : []) as $cr) {
                $existingCount[(int)$cr['order_goods_id']] = (int)$cr['cnt'];
            }
        }
        $rule = self::getCodeRule();
        $redeemConf = self::getRedeemConfig();
        $expireTime = $rule['expire_days'] > 0 ? msectime() + $rule['expire_days'] * 86400 * 1000 : 0;

        $created = 0;
        foreach ($rows as $row) {
            $ogId = (int)($row['order_goods_id'] ?? 0);
            // 每行按购买数量生成对应份数兑换码；已生成的份数不重复补发（幂等）
            $need = max(1, (int)($row['quantity'] ?? 1));
            if ($ogId > 0) {
                $need -= (int)($existingCount[$ogId] ?? 0);
            }
            // 课程包关联商品：核销动作标记为 COURSE_PACKAGE（权益码核销即开通课程包）
            $action = $redeemConf['action'];
            if (!empty($row['goods_id'])
                && (new \app\common\model\course\CoursePackage())
                    ->where('goods_id', (int)$row['goods_id'])
                    ->where('status', \app\common\model\course\CoursePackage::STATUS_ON)
                    ->whereNull('del_time')->value('id')) {
                $action = \app\api\service\course\CoursePackageService::ACTION_COURSE_PACKAGE;
            }
            for ($i = 0; $i < $need; $i++) {
                $data = [
                    'order_id'       => $orderId,
                    'order_sn'       => (string)$orderSn,
                    'order_goods_id' => $ogId,
                    'goods_id'       => (int)$row['goods_id'],
                    'goods_name'     => (string)($row['goods_name'] ?? ''),
                    'code'           => self::makeUniqueCode($model, $rule['length'], $rule['type']),
                    'status'         => self::STATUS_VALID,
                    'action'         => $action,
                    'used_time'      => 0,
                    'expire_time'    => $expireTime,
                ];
                try {
                    $model->insertAuto($data);
                    $created++;
                } catch (\Exception $ex) {
                    Log::error('VirtualCodeService->generateForOrder：' . $ex->getMessage());
                }
            }
        }
        return $created;
    }

    /**
     * 生成唯一兑换码（撞码自动重试）
     * @param MallOrderVirtualCode $model
     * @param int $len
     * @param int $ty
     * @return string
     */
    protected static function makeUniqueCode(MallOrderVirtualCode $model, int $len, int $ty): string
    {
        for ($i = 0; $i < 5; $i++) {
            $code = randomString($len, $ty);
            $exists = $model->where('code', $code)->count();
            if ((int)$exists === 0) {
                return $code;
            }
        }
        // 兜底：拼接时间戳保证唯一
        return randomString($len, $ty) . substr((string)msectime(), -4);
    }

    /**
     * 订单维度兑换码列表（订单详情 virtual_codes[]）
     * @param int $orderId
     * @return array
     */
    public static function listByOrderId(int $orderId): array
    {
        if ($orderId <= 0) {
            return [];
        }
        try {
            $list = (new MallOrderVirtualCode())
                ->where('order_id', $orderId)
                ->order('id', 'asc')
                ->select();
            $list = $list ? $list->toArray() : [];
            foreach ($list as $k => $item) {
                $list[$k]['used_time_str'] = $item['used_time'] > 0 ? date('Y-m-d H:i:s', (int)substr((string)$item['used_time'], 0, 10)) : '';
                $list[$k]['expire_time_str'] = $item['expire_time'] > 0 ? date('Y-m-d H:i:s', (int)substr((string)$item['expire_time'], 0, 10)) : '';
            }
            return $list;
        } catch (\Exception $ex) {
            Log::error('VirtualCodeService->listByOrderId：' . $ex->getMessage());
            return [];
        }
    }

    /**
     * 用户核销兑换码（幂等校验：不存在/已使用/已过期/已作废均拒绝）
     * @param string $code 兑换码
     * @param int    $uid  核销用户ID（0=后台/系统核销）
     * @return array{ok:bool,msg:string,data:array}
     */
    public static function redeem(string $code, int $uid = 0): array
    {
        $code = trim($code);
        if ($code === '') {
            return ['ok' => false, 'msg' => '兑换码不能为空', 'data' => []];
        }
        $model = new MallOrderVirtualCode();
        $info = $model->where('code', $code)->find();
        if (empty($info)) {
            return ['ok' => false, 'msg' => '兑换码不存在', 'data' => []];
        }
        $info = $info->toArray();
        // 归属校验：兑换码须属于核销人自己的订单（uid=0 为系统/后台核销，跳过校验）
        if ($uid > 0) {
            $owned = (new MallOrder())->where('id', (int)$info['order_id'])
                ->where('uid', $uid)->value('id');
            if (empty($owned)) {
                return ['ok' => false, 'msg' => '无权核销该兑换码', 'data' => []];
            }
        }
        if ((int)$info['status'] === self::STATUS_USED) {
            return ['ok' => false, 'msg' => '兑换码已使用', 'data' => []];
        }
        if ((int)$info['status'] === self::STATUS_VOIDED) {
            return ['ok' => false, 'msg' => '兑换码已作废', 'data' => []];
        }
        if ($info['expire_time'] > 0 && (int)$info['expire_time'] < msectime()) {
            return ['ok' => false, 'msg' => '兑换码已过期', 'data' => []];
        }
        $redeemConf = self::getRedeemConfig();
        $update = [
            'status'    => self::STATUS_USED,
            'used_time' => msectime(),
        ];
        // 条件更新做幂等防并发：仅当仍为“有效且未过期”时置为已使用，受影响行数为 0 说明已被并发核销
        $res = $model->where('id', (int)$info['id'])
            ->where('status', self::STATUS_VALID)
            ->where(function ($query) {
                $query->where('expire_time', '=', 0)
                    ->whereOr('expire_time', '>', msectime());
            })
            ->save($update);
        if (!$res) {
            return ['ok' => false, 'msg' => '兑换码已使用或状态已变更', 'data' => []];
        }
        return [
            'ok'  => true,
            'msg' => '兑换成功',
            'data' => [
                'code'        => $code,
                'action'      => $redeemConf['action'],
                'action_name' => $redeemConf['action_name'],
                'goods_name'  => $info['goods_name'],
                'used_time'   => $update['used_time'],
                'uid'         => $uid,
            ],
        ];
    }

    /**
     * 按订单商品行ID列表统计有效兑换码（订单详情虚拟子行 code 附带用）
     * @param int $orderId
     * @return array order_goods_id => ['code'=>..., 'status'=>...]
     */
    public static function mapByOrderGoodsIds(int $orderId): array
    {
        if ($orderId <= 0) {
            return [];
        }
        try {
            $list = (new MallOrderVirtualCode())
                ->where('order_id', $orderId)
                ->order('id', 'asc')
                ->select();
            $map = [];
            foreach (($list ? $list->toArray() : []) as $item) {
                $ogId = (int)$item['order_goods_id'];
                if ($ogId > 0 && !isset($map[$ogId])) {
                    $map[$ogId] = [
                        'code'   => (string)$item['code'],
                        'status' => (int)$item['status'],
                    ];
                }
            }
            return $map;
        } catch (\Exception $ex) {
            Log::error('VirtualCodeService->mapByOrderGoodsIds：' . $ex->getMessage());
            return [];
        }
    }

    /**
     * 事务内为订单行生成兑换码（供支付回调事务中调用，幂等）
     * @param int    $orderId
     * @param string $orderSn
     * @param array  $virtualRows 同 generateForOrder
     * @return int
     */
    public static function generateInTransaction(int $orderId, string $orderSn, array $virtualRows): int
    {
        return self::generateForOrder($orderId, $orderSn, $virtualRows);
    }
}
