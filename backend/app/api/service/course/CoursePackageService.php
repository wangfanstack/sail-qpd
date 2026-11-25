<?php

namespace app\api\service\course;

use app\common\model\course\Course;
use app\common\model\course\CoursePackage;
use app\common\model\course\CoursePackageCourse;
use app\common\model\course\UserCourseBenefit;
use app\common\model\mall\MallOrderVirtualCode;
use app\common\service\CHttpResponse;
use app\common\service\mall\VirtualCodeService;
use app\common\utils\DateTime;

/**
 * 课程包服务（Phase 4）
 * 权益码复用 mall_order_virtual_code（action=COURSE_PACKAGE），核销即开通课程包内全部课程权益。
 */
class CoursePackageService
{
    /** 权益码核销动作 */
    const ACTION_COURSE_PACKAGE = 'COURSE_PACKAGE';

    private $packageModel;
    private $packageCourseModel;
    private $benefitModel;

    public function __construct()
    {
        $this->packageModel       = new CoursePackage();
        $this->packageCourseModel = new CoursePackageCourse();
        $this->benefitModel       = new UserCourseBenefit();
    }

    /**
     * 按关联商品ID找课程包
     */
    public function findPackageByGoodsId(int $goodsId): ?array
    {
        if ($goodsId <= 0) {
            return null;
        }
        $pkg = $this->packageModel->where('goods_id', $goodsId)
            ->where('status', CoursePackage::STATUS_ON)
            ->whereNull('del_time')->find();
        return !empty($pkg) ? $pkg->toArray() : null;
    }

    /**
     * 4.1 用户核销权益码开通课程包
     */
    public function redeem(int $uid, string $code): CHttpResponse
    {
        // 先按码查原始记录（不限状态），以便区分「不存在/已用/已作废」
        $codeRow = (new MallOrderVirtualCode())->where('code', $code)->whereNull('del_time')->find();
        if (empty($codeRow)) {
            return res()->fail('兑换码不存在', 40301);
        }
        $status = (int)$codeRow['status'];
        if ($status == VirtualCodeService::STATUS_USED) {
            return res()->fail('兑换码已使用', 40302);
        }
        if ($status == VirtualCodeService::STATUS_VOIDED) {
            return res()->fail('兑换码已作废', 40303);
        }
        $goodsId = (int)$codeRow['goods_id'];
        $package = $this->findPackageByGoodsId($goodsId);
        if (empty($package)) {
            return res()->fail('该兑换码不是课程包权益码', 40301);
        }
        $packageId = (int)$package['id'];
        // 重复兑换校验：课程包内任一课程已拥有有效权益即视为重复
        $courseIds = $this->packageCourseModel->where('package_id', $packageId)
            ->whereNull('del_time')->order('sort', 'asc')->column('course_id');
        if (!empty($courseIds)) {
            $owned = $this->benefitModel->where('uid', $uid)
                ->whereIn('course_id', $courseIds)
                ->where('status', UserCourseBenefit::STATUS_VALID)
                ->whereNull('del_time')->count();
            if ($owned > 0) {
                return res()->fail('您已兑换过该课程包', 40305);
            }
        }
        // 走统一核销（含归属/状态/过期校验 + 条件更新幂等标记已用）
        $res = VirtualCodeService::redeem($code, $uid);
        if (!$res['ok']) {
            return res()->fail($res['msg'] ?: '兑换失败', 40304);
        }
        $opened = [];
        $now = msectime();
        foreach ($courseIds as $cid) {
            $this->openBenefit($uid, (int)$cid, $packageId, $code, $now);
            $opened[] = (int)$cid;
        }

        return res()->success([
            'package_id'     => $packageId,
            'package_name'   => $package['name'],
            'goods_id'       => $goodsId,
            'goods_name'     => $codeRow['goods_name'] ?? '',
            'unlocked'       => $opened,
            'unlocked_count' => count($opened),
            'redeem_time'    => $now,
        ], '课程包开通成功');
    }

    /**
     * 开通单课程权益（幂等：唯一键 uid+course_id）
     */
    private function openBenefit(int $uid, int $courseId, int $packageId, string $code, int $now): void
    {
        $exists = $this->benefitModel->where('uid', $uid)
            ->where('course_id', $courseId)
            ->whereNull('del_time')->find();
        if (!empty($exists)) {
            if ((int)$exists['status'] != UserCourseBenefit::STATUS_VALID
                || $exists['source'] != UserCourseBenefit::SOURCE_REDEEM) {
                $exists->save([
                    'status' => UserCourseBenefit::STATUS_VALID,
                    'source' => UserCourseBenefit::SOURCE_REDEEM,
                    'source_sn' => $code,
                    'package_id' => $packageId,
                    'update_time' => $now,
                ]);
            }
            return;
        }
        $this->benefitModel->insertAuto([
            'uid' => $uid, 'course_id' => $courseId,
            'source' => UserCourseBenefit::SOURCE_REDEEM,
            'source_sn' => $code, 'package_id' => $packageId,
            'status' => UserCourseBenefit::STATUS_VALID,
            'expire_time' => 0, 'create_time' => $now, 'update_time' => $now,
        ]);

        // 学习人数去重 +1（仅首次）
        $hasProgress = (new \app\common\model\course\UserCourseProgress())
            ->where('uid', $uid)->where('course_id', $courseId)
            ->whereNull('del_time')->count();
        if (!$hasProgress) {
            (new Course())->where('id', $courseId)->inc('view_count')->update();
        }
    }

    /**
     * 4.2 我的课程包/权益码列表
     */
    public function myVouchers(int $uid, int $status = -1, int $page = 1, int $limit = 10): CHttpResponse
    {
        $limit = min(max($limit, 1), 50);
        // 权益券独立于课程包：返回用户**全部**兑换码（PRD §6.11），
        // 课程包仅在展示层按 goods_id 补充信息；一致性校验发生在兑换时（见 redeem()）。
        // 直接用 JOIN 关联订单过滤归属，避免把用户全部订单主键塞进 IN 列表（订单量大时内存/SQL 膨胀）
        $query = (new MallOrderVirtualCode())->alias('vc')
            ->join(['mall_order' => 'o'], 'o.id = vc.order_id', 'inner')
            ->where('o.uid', $uid)
            ->where('o.status', '>=', 1) // 已支付（含待审核/待发货/已完成等）
            ->field('vc.*');
        if ($status >= 0) {
            $query->where('vc.status', $status);
        }
        $paginate = $query->order('vc.id', 'desc')
            ->paginate(['list_rows' => $limit, 'page' => $page]);

        $codes = $paginate->items();
        // paginate()->items() 为模型对象集合，array_column 取值为空，须逐个读取
        $goodsIds = [];
        foreach ($codes as $c) {
            $goodsIds[] = (int)$c['goods_id'];
        }
        $goodsIds = array_values(array_unique(array_filter($goodsIds)));

        // 展示层补齐课程包信息：只按本页 goods_id 批量查，且**不限制上下架状态**，
        // 避免课程包下架/换绑导致已购权益券从列表消失（券本身始终展示）。
        $packages = !empty($goodsIds)
            ? $this->packageModel->whereIn('goods_id', $goodsIds)
                ->whereNull('del_time')->column('*', 'goods_id')
            : [];
        $courseList = [];
        $pkgIds = [];
        foreach ($goodsIds as $g) {
            if (isset($packages[$g])) {
                $pkgIds[] = (int)$packages[$g]['id'];
            }
        }
        if (!empty($pkgIds)) {
            $pcs = $this->packageCourseModel->whereIn('package_id', $pkgIds)
                ->whereNull('del_time')->field('package_id,course_id')->select();
            $courseIds = array_column(($pcs ? $pcs->toArray() : []), 'course_id');
            $courseMap = !empty($courseIds)
                ? (new Course())->whereIn('id', array_values(array_unique($courseIds)))
                    ->whereNull('del_time')->column('title', 'id')
                : [];
            foreach ($pcs ? $pcs->toArray() : [] as $pc) {
                $courseList[(int)$pc['package_id']][] = [
                    'course_id' => (int)$pc['course_id'],
                    'title' => $courseMap[$pc['course_id']] ?? '',
                ];
            }
        }

        $list = [];
        foreach ($codes as $c) {
            $pkg = $packages[$c['goods_id']] ?? [];
            $pid = isset($pkg['id']) ? (int)$pkg['id'] : 0;
            $list[] = [
                'id'           => (int)$c['id'],
                'code'         => $c['code'],
                'status'       => (int)$c['status'],
                'goods_id'     => (int)$c['goods_id'],
                'goods_name'   => $c['goods_name'],
                'package_id'   => $pid,
                'package_name' => $pkg['name'] ?? '',
                'cover_image'  => isset($pkg['cover_image']) ? $this->img($pkg['cover_image']) : ['path' => '', 'url' => ''],
                'status_name'  => $this->voucherStatusName((int)$c['status']),
                'expire_time'  => (int)$c['expire_time'],
                'course_count' => count($courseList[$pid] ?? []),
                // 模型读取器会把 create_time 格式化为 'Y-m-d H:i:s'，直接 (int) 只会得到年份（如 2026），
                // 接口约定返回毫秒时间戳，须取原始值
                'create_time'  => DateTime::rawTimestamp($c, 'create_time'),
                'used_time'    => (int)$c['used_time'],
            ];
        }
        return res()->success([
            'list' => $list, 'total' => $paginate->total(),
            'per_page' => $paginate->listRows(), 'current_page' => $paginate->currentPage(), 'last_page' => $paginate->lastPage(),
        ]);
    }

    public function voucherCount(int $uid): CHttpResponse
    {
        // 与 myVouchers 一致：统计用户全部权益券，不依赖课程包上下架状态
        $joinBase = function () use ($uid) {
            return (new MallOrderVirtualCode())->alias('vc')
                ->join(['mall_order' => 'o'], 'o.id = vc.order_id', 'inner')
                ->where('o.uid', $uid)
                ->where('o.status', '>=', 1);
        };
        $now = msectime();
        $valid = $joinBase()
            ->where('vc.status', VirtualCodeService::STATUS_VALID)
            ->where(function ($q) use ($now) {
                $q->where('vc.expire_time', 0)->whereOr('vc.expire_time', '>', $now);
            })
            ->count();
        $used = $joinBase()->where('vc.status', VirtualCodeService::STATUS_USED)->count();
        $invalid = $joinBase()->where('vc.status', VirtualCodeService::STATUS_VOIDED)->count();
        return res()->success([
            'valid_count'   => (int)$valid,
            'used_count'    => (int)$used,
            'invalid_count' => (int)$invalid,
            'total'         => (int)$valid + (int)$used + (int)$invalid,
        ]);
    }

    private function voucherStatusName(int $status): string
    {
        return [
            VirtualCodeService::STATUS_VALID  => '未使用',
            VirtualCodeService::STATUS_USED   => '已使用',
            VirtualCodeService::STATUS_VOIDED => '已作废',
        ][$status] ?? '';
    }

    private function img($path): array
    {
        $path = $path ? (string)$path : '';
        // 统一走 CDN 加速域名（未配置时自动回退 OSS 源站）
        return ['path' => $path, 'url' => ossFullUrl($path)];
    }
}
