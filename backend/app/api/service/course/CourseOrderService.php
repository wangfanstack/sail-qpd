<?php

namespace app\api\service\course;

use app\common\constants\course\CourseErrorCode;
use app\common\model\course\Course;
use app\common\model\course\CourseOrder;
use app\common\model\course\UserCourseBenefit;
use app\common\model\pay\PayRecord;
use app\common\service\CHttpResponse;
use app\common\service\pay\PayBusiness;
use app\common\service\pay\PaymentService;
use app\common\utils\DateTime;
use think\facade\Db;

/**
 * 课程订单服务（Phase 3）
 * 下单（返回 order_sn，由客户端走 /api/pay/* 统一支付）→ 列表/详情/取消/删除。
 * 仅 PAID 类型课程可购买；开班课/免费课不可购买。
 */
class CourseOrderService
{
    /** 订单超时关闭时长（毫秒）：30 分钟（收敛至 CourseOrder 常量，后台驳回顺延共用同一口径） */
    const ORDER_TIMEOUT_MS = CourseOrder::ORDER_TIMEOUT_MS;

    /** 线下支付（需上传支付凭据 + 后台人工审核）的支付方式：对公转账/银行卡汇款/微信/支付宝扫码。
     *  统一引用 PayBusiness::OFFLINE_PAYMENTS，避免多处维护同一支付方式清单导致口径漂移 */
    private const OFFLINE_PAYMENTS = PayBusiness::OFFLINE_PAYMENTS;

    /** 支付凭据审核状态 */
    const AUDIT_NONE = 0; // 无线下审核记录
    const AUDIT_ING  = 1; // 审核中
    const AUDIT_FAIL = 2; // 审核失败

    /**
     * 订单展示状态（列表与详情共用，前端据此显示文案与样式）
     * 0-3 与 course_order.status 同域（保持原始业务状态语义，供列表筛选与业务判断使用）；
     * 10/11/12 为虚拟展示态（课程订单状态机无对应状态，由最新支付记录推导）。
     */
    const DISPLAY_PENDING      = 0;  // 待支付
    const DISPLAY_PAID         = 1;  // 已支付
    const DISPLAY_CANCELED     = 2;  // 已取消
    const DISPLAY_CLOSED       = 3;  // 已关闭
    const DISPLAY_AUDITING     = 10; // 支付凭据审核中
    const DISPLAY_AUDIT_FAIL   = 11; // 审核失败
    const DISPLAY_WAIT_VOUCHER = 12; // 待上传支付凭据（已发起线下支付，尚未上传凭据）

    private $orderModel;
    private $courseModel;
    private $payService;

    public function __construct()
    {
        $this->orderModel  = new CourseOrder();
        $this->courseModel = new Course();
        $this->payService  = new PaymentService();
    }

    private function genOrderSn(int $uid): string
    {
        return 'C' . date('YmdHis') . $uid . mt_rand(1000, 9999);
    }

    /**
     * 锁定用户行（SELECT ... FOR UPDATE）：串行化同一用户的下单/支付校验，必须在事务内调用。
     *
     * @return bool false=用户行不存在（锁未生效），调用方须拒绝继续，避免并发防护静默失效
     */
    private function lockUser(int $uid): bool
    {
        return !empty(Db::name('users')->where('id', $uid)->lock(true)->find());
    }

    /**
     * 是否已拥有该课程有效权益（统一"已购"判定口径：status=1 且未删除）
     */
    private function hasValidBenefit(int $uid, int $courseId): bool
    {
        return (new UserCourseBenefit())->where('uid', $uid)
            ->where('course_id', $courseId)
            ->where('status', UserCourseBenefit::STATUS_VALID)
            ->whereNull('del_time')
            ->count() > 0;
    }

    /**
     * 批量获取各课程订单的「最新一条支付记录」（按 id 倒序取首条，排除已取消支付）。
     *
     * 课程订单状态机没有「审核中/审核失败」态，支付凭据的审核状态寄居在 pay_record.status，
     * 故列表与详情统一以"最新一条支付记录"推导展示态（对齐商城 orderNewPayRecord 的口径）。
     * 差异说明：商城过滤 status in [1,2,3,4,5]（不含 0 待支付），会出现"重新发起线下支付后
     * 仍显示审核失败"；这里改为仅排除取消支付(3)，新发起的待支付记录可覆盖旧的失败态。
     *
     * @param array $orderSns
     * @return array [order_sn => ['id','paycode','payment','status','about','payment_info','amount','create_time']]
     */
    private function latestPayRecords(array $orderSns): array
    {
        $orderSns = array_values(array_filter(array_map('strval', $orderSns), fn($sn) => $sn !== ''));
        if (empty($orderSns)) {
            return [];
        }
        $records = (new PayRecord())->where('from_table', 'course_order')
            ->whereIn('from_id', $orderSns)
            ->where('status', '<>', PayBusiness::TRADE_CANCEL)
            ->field('id,from_id,paycode,payment,status,about,payment_info,amount,create_time')
            ->order('id', 'desc')
            ->select();

        $result = [];
        foreach ($records ?: [] as $record) {
            $sn = (string)$record['from_id'];
            // 已按 id 倒序：首次出现的即为该订单最新记录
            if (!isset($result[$sn])) {
                $result[$sn] = [
                    'id'           => (int)$record['id'],
                    'paycode'      => (string)($record['paycode'] ?? ''),
                    'payment'      => (int)$record['payment'],
                    'status'       => (int)$record['status'],
                    'about'        => (string)($record['about'] ?? ''),
                    'payment_info' => $record['payment_info'] ?? '',
                    'amount'       => floatval($record['amount'] ?? 0),
                    // 接口约定毫秒时间戳：模型读取器会把 create_time 格式化为日期串，须取原始值
                    'create_time'  => DateTime::rawTimestamp($record, 'create_time'),
                ];
            }
        }
        return $result;
    }

    /**
     * 是否存在「审核中」的支付凭据（线下扫码 106/107、汇款等需人工审核的支付方式）
     *
     * 课程订单状态机没有「审核中」态（0待支付/1已支付/2已取消/3已关闭），提交凭据后订单仍为待支付，
     * 因此「是否审核中」统一以最新支付记录 status=TRADE_AUDITS 为准，用于：
     *   1) 审核期间禁止再次发起支付（CourseBusiness 同样校验）；
     *   2) 审核期间禁止取消/删除、禁止超时自动关闭，避免"已收款却审核不到订单"。
     */
    private function hasAuditingVoucher(string $orderSn): bool
    {
        $records = $this->latestPayRecords([$orderSn]);
        return isset($records[$orderSn]) && (int)$records[$orderSn]['status'] === PayBusiness::TRADE_AUDITS;
    }

    /**
     * 统一计算课程订单的展示状态（列表与详情共用，避免两处逻辑漂移）
     *
     * 优先级：已支付/已取消/已关闭 > 审核失败 > 审核中 > 待上传凭据 > 待支付
     * （与商城 buildOrderStatus 一致：审核态优先于"未付款"展示，业务原始状态优先于审核态）
     *
     * @param int $orderStatus course_order.status
     * @param array|null $payRecord 最新支付记录（latestPayRecords 的单条结果）
     * @return array 展示态/审核态/操作标记
     */
    private function buildDisplayStatus(int $orderStatus, $payRecord): array
    {
        $payStatus = $payRecord['status'] ?? null;
        $isOffline = $payRecord !== null && in_array((int)$payRecord['payment'], self::OFFLINE_PAYMENTS, true);

        $displayStatus = self::DISPLAY_PENDING;
        $displayName   = CourseOrder::STATUS_MAP[$orderStatus] ?? '';
        $auditStatus   = self::AUDIT_NONE;
        $auditName     = '';
        $reason        = '';

        if ($orderStatus === CourseOrder::STATUS_PAID) {
            $displayStatus = self::DISPLAY_PAID;
        } elseif ($orderStatus === CourseOrder::STATUS_CANCELLED) {
            $displayStatus = self::DISPLAY_CANCELED;
        } elseif ($orderStatus === CourseOrder::STATUS_CLOSED) {
            $displayStatus = self::DISPLAY_CLOSED;
        } elseif ($payStatus === PayBusiness::TRADE_FAIL_AUDITS) {
            // 审核失败：展示"审核失败"并给出驳回原因，用户可重新发起支付（与商城一致，不做同单重传）
            $displayStatus = self::DISPLAY_AUDIT_FAIL;
            $displayName   = '审核失败';
            $auditStatus   = self::AUDIT_FAIL;
            $auditName     = '审核失败';
            $reason        = (string)($payRecord['about'] ?? '');
        } elseif ($payStatus === PayBusiness::TRADE_AUDITS) {
            $displayStatus = self::DISPLAY_AUDITING;
            $displayName   = '支付凭据审核中';
            $auditStatus   = self::AUDIT_ING;
            $auditName     = '支付凭据审核中';
        } elseif ($payStatus === PayBusiness::TRADE_ING && $isOffline) {
            // 已发起线下支付但尚未上传凭据：提示用户上传，避免重复发起支付
            $displayStatus = self::DISPLAY_WAIT_VOUCHER;
            $displayName   = '待上传支付凭据';
        }

        $canUpload = ($displayStatus === self::DISPLAY_WAIT_VOUCHER && !empty($payRecord['paycode'])) ? 1 : 0;

        return [
            'display_status'          => $displayStatus,
            'display_status_name'     => $displayName,
            'audit_status'            => $auditStatus,
            'audit_status_name'       => $auditName,
            'audit_reason'            => $reason,
            // 可发起支付：待支付/审核失败/待上传凭据（审核中禁止，避免重复支付）
            'can_pay'                 => ($orderStatus === CourseOrder::STATUS_PENDING && $auditStatus !== self::AUDIT_ING) ? 1 : 0,
            // 可继续上传凭据：已发起线下支付未上传，用该记录的 paycode 作为 identifier 提交
            'continue_upload_voucher' => $canUpload,
            'voucher_paycode'         => $canUpload ? (string)$payRecord['paycode'] : '',
        ];
    }

    /**
     * 订单的支付记录明细（倒序，最新在前）：供前端展示凭据图、识别码、审核意见与历史支付尝试
     *
     * 口径与商城一致（PayRecord::getOrderPayment(true)：status ∈ [1,2,3,4,5]）：
     * 只返回"已提交凭据 / 已终态"的记录；待支付(0)属于未完成的支付会话（用户可能反复发起），
     * 其识别码由 continue_upload_voucher / voucher_paycode 单独返回，避免详情出现多条"未支付"扫码记录。
     *
     * @param string $orderSn
     * @return array
     */
    private function payInfoList(string $orderSn): array
    {
        $records = (new PayRecord())->where('from_table', 'course_order')
            ->where('from_id', $orderSn)
            ->whereIn('status', [
                PayBusiness::TRADE_AUDITS,
                PayBusiness::TRADE_SUCCESS,
                PayBusiness::TRADE_CANCEL,
                PayBusiness::TRADE_REFREDING,
                PayBusiness::TRADE_FAIL_AUDITS,
            ])
            ->order('id', 'desc')
            ->select();
        $payStatusArr = arrConfig()->getParam('pay_status');

        $list = [];
        foreach ($records ?: [] as $record) {
            $voucher = '';
            if (!empty($record['payment_info'])) {
                $paymentInfo = json_decode((string)$record['payment_info'], true) ?: [];
                if (isset($paymentInfo['bankVoucher'])) {
                    $voucher = getFilesAttr($paymentInfo['bankVoucher'])['url'] ?? '';
                }
            }
            $list[] = [
                'id'           => (int)$record['id'],
                // 识别码：线下支付（103/104/106/107）上传凭据时作为 api/pay/voucher 的 identifier
                'paycode'      => (string)($record['paycode'] ?? ''),
                'payment'      => (int)$record['payment'],
                'payment_name' => $this->payTypeName((int)$record['payment']),
                'status'       => (int)$record['status'],
                'status_name'  => $payStatusArr[$record['status']] ?? '',
                'amount'       => floatval($record['amount']),
                'about'        => (string)($record['about'] ?? ''),
                'voucher'      => $voucher,
                // 接口约定毫秒时间戳：模型读取器会把 create_time 格式化为日期串，须取原始值
                'create_time'  => DateTime::rawTimestamp($record, 'create_time'),
            ];
        }
        return $list;
    }

    // 3.1 下单
    public function create(int $uid, int $courseId, string $platform = ''): CHttpResponse
    {
        $course = $this->courseModel->where('id', $courseId)->whereNull('del_time')->find();
        if (empty($course)) {
            return res()->fail('课程不存在或已下架', 40103);
        }
        $course = $course->toArray();

        if ((int)$course['status'] != Course::STATUS_ENABLED) {
            return res()->fail('课程已下架', 40201);
        }
        if ($course['type'] == Course::TYPE_FREE) {
            return res()->fail('免费课程无需购买', 40202);
        }
        if ($course['type'] == Course::TYPE_OPEN_CLASS) {
            // 开班课仅分销员，不可下单购买
            return res()->fail('开班课不可购买', 40104);
        }
        if ($course['type'] != Course::TYPE_PAID) {
            return res()->fail('该课程暂不可购买', 40202);
        }

        $price = (float)$course['price'];
        if ($price <= 0) {
            return res()->fail('课程价格异常', 40202);
        }

        $now = msectime();
        $expireAt = $now + self::ORDER_TIMEOUT_MS;

        // 防重复购买（第一道）：校验与写入置于「用户行锁 + 事务」内，
        // 同一用户同一课程仅允许存在一张进行中订单，避免并发绕过产生多张待支付单。
        return Db::transaction(function () use ($uid, $courseId, $course, $price, $now, $expireAt) {
            // 用户行锁（SELECT ... FOR UPDATE）：串行化同一用户的下单，杜绝并发双开
            if (!$this->lockUser($uid)) {
                return res()->fail('用户不存在或已注销', 40101);
            }

            // 锁内复查有效权益（并发支付/延迟回调兜底）
            if ($this->hasValidBenefit($uid, $courseId)) {
                return res()->fail('您已购买该课程', 40201);
            }

            // 同课程待支付订单：未过期则复用（顺延 30 分钟），已过期则关闭后新建
            $pending = $this->orderModel->where('uid', $uid)
                ->where('course_id', $courseId)
                ->where('status', CourseOrder::STATUS_PENDING)
                ->whereNull('del_time')
                ->order('id', 'desc')
                ->find();
            if (!empty($pending)) {
                if ((int)$pending['close_time'] > $now) {
                    $pending->save(['close_time' => $expireAt, 'update_time' => $now]);
                    return res()->success([
                        'order_sn'     => $pending['order_sn'],
                        'course_id'    => $courseId,
                        'course_title' => $pending['course_name'],
                        'amount'       => (string)$pending['pay_amount'],
                        'status'       => CourseOrder::STATUS_PENDING,
                        'expire_at'    => $expireAt,
                        'payment_type' => 'course',
                        'reused'       => 1,
                    ], '您有待支付订单，已为您复用');
                }
                $pending->save([
                    'status'      => CourseOrder::STATUS_CLOSED,
                    'update_time' => $now,
                ]);
            }

            // 同课程已有已支付订单：一律拒绝再次下单（fail-closed，优先防止二次扣款）。
            // 策略说明（与 CourseBusiness::success "失效权益重新激活"分支的边界）：
            //   1) 购买来源权益被回收后不支持自助复购，转客服/后台人工处理；
            //   2) success 的重新激活分支仅覆盖 兑换/免费/分销 等非购买来源权益被回收后再购买；
            //   3) 若产品确认支持"回收后复购"，须同时放开此处、pay() 的 paidOther 判定与
            //      CourseBusiness::assertNotPurchased 的同课程已支付订单校验，并保留"有效权益"作为唯一闸门。
            $paidExists = $this->orderModel->where('uid', $uid)
                ->where('course_id', $courseId)
                ->where('status', CourseOrder::STATUS_PAID)
                ->whereNull('del_time')->count();
            if ($paidExists) {
                return res()->fail('您已购买该课程，如未开通权益请联系客服', 40201);
            }

            $orderSn = $this->genOrderSn($uid);
            $orderId = $this->orderModel->insertAuto([
                'order_sn'    => $orderSn,
                'uid'         => $uid,
                'course_id'   => $courseId,
                'course_name' => $course['title'],
                'price'       => $price,
                'pay_amount'  => $price,
                'pay_type'    => 0,
                'pay_time'    => 0,
                'status'      => CourseOrder::STATUS_PENDING,
                'close_time'  => $expireAt,
                'create_time' => $now,
                'update_time' => $now,
            ]);
            if (!$orderId) {
                return res()->fail('下单失败，请重试', 40209);
            }

            // 统一支付入口：下单仅返回 order_sn，客户端随后走标准支付链路
            // POST /api/pay/payment、POST /api/pay/submit（payment_type=course，已在 config/pay.php 注册）
            // 注意：PayService::pay() 签名为 pay(array $user, array $data, int $platform)，不可按 ($uid, $type, $orderSn) 调用
            return res()->success([
                'order_sn'     => $orderSn,
                'course_id'    => $courseId,
                'course_title' => $course['title'],
                'amount'       => (string)$price,
                'status'       => CourseOrder::STATUS_PENDING,
                'expire_at'    => $expireAt,
                'payment_type' => 'course',
                'reused'       => 0,
            ], '下单成功');
        });
    }

    // 3.2 发起支付（二次）
    // 支付发起拦截（第二道）：订单归属 + 有效期 + 已购（有效权益/同课程其他已支付订单）三重校验，
    // 防止"先支付另一张订单成功、再回头支付本张旧单"造成同一课程重复扣款。
    public function pay(int $uid, string $orderSn, string $platform = ''): CHttpResponse
    {
        $order = $this->orderModel->where('order_sn', $orderSn)->whereNull('del_time')->find();
        if (empty($order)) {
            return res()->fail('订单不存在', 40202);
        }
        if ((int)$order['uid'] !== $uid) {
            return res()->fail('无权操作该订单', 40206);
        }
        if ((int)$order['status'] !== CourseOrder::STATUS_PENDING) {
            return res()->fail('订单状态不可支付', 40207);
        }
        if ((int)$order['close_time'] > 0 && (int)$order['close_time'] <= msectime()) {
            return res()->fail('订单已过期，请重新下单', CourseErrorCode::ORDER_EXPIRED);
        }
        // 支付凭据审核中：禁止再次发起支付，避免审核期间重复扣款
        // 注：审核失败（pay_record.status=5）不在拦截范围——与商城一致，审核失败后用户应
        // 重新发起支付（可再次选择扫码支付，生成新的支付记录与新的识别码），而不是同单重传。
        if ($this->hasAuditingVoucher($orderSn)) {
            return res()->fail('支付凭据审核中，请等待审核结果', CourseErrorCode::ORDER_AUDITING);
        }
        if ($this->hasValidBenefit($uid, (int)$order['course_id'])) {
            return res()->fail('您已购买该课程，请勿重复支付', 40201);
        }
        // 同课程其他已支付订单：同样 fail-closed（策略与 create/assertNotPurchased 一致，见 create 内注释）
        $paidOther = $this->orderModel->where('uid', $uid)
            ->where('course_id', (int)$order['course_id'])
            ->where('status', CourseOrder::STATUS_PAID)
            ->where('order_sn', '<>', $orderSn)
            ->whereNull('del_time')->count();
        if ($paidOther) {
            return res()->fail('您已购买该课程，请勿重复支付', 40201);
        }
        // 统一支付由 /api/pay/payment、/api/pay/submit 发起，此处仅返回支付所需的订单号与类型
        return res()->success([
            'order_sn'     => $orderSn,
            'amount'       => (string)$order['pay_amount'],
            'payment_type' => 'course',
        ]);
    }

    // 3.3 订单列表
    public function list(int $uid, int $status = -1, int $page = 1, int $limit = 10): CHttpResponse
    {
        $limit = min(max($limit, 1), 50);
        $query = $this->orderModel->where('uid', $uid)->whereNull('del_time');
        if ($status >= 0) {
            $query->where('status', $status);
        }
        $paginate = $query->order('create_time', 'desc')->order('id', 'desc')
            ->paginate(['list_rows' => $limit, 'page' => $page]);
        $rows = $paginate->items();
        // paginate()->items() 为模型对象集合，array_column 取值为空，须逐个读取
        $courseIds = [];
        $orderSns = [];
        foreach ($rows as $r) {
            $courseIds[] = (int)$r['course_id'];
            $orderSns[] = (string)$r['order_sn'];
        }
        $courses = !empty($courseIds) ? $this->courseModel->whereIn('id', $courseIds)->column('*', 'id') : [];
        // 最新支付记录（批量查询，避免逐行查询造成 N+1）；审核态与展示态统一由 buildDisplayStatus 计算
        $payRecords = $this->latestPayRecords($orderSns);
        $list = [];
        foreach ($rows as $row) {
            $c = $courses[$row['course_id']] ?? [];
            $display = $this->buildDisplayStatus((int)$row['status'], $payRecords[(string)$row['order_sn']] ?? null);
            $list[] = [
                'kind'        => 'order',
                'order_sn'    => $row['order_sn'],
                'uid'         => (int)$row['uid'],
                'amount'      => (string)$row['pay_amount'],
                'payment'     => $this->payTypeName((int)$row['pay_type']),
                'pay_time'    => (int)$row['pay_time'],
                // 原始业务状态：0待支付/1已支付/2已取消/3已关闭（列表筛选与业务判断用，语义不变）
                'status'      => (int)$row['status'],
                'status_name' => CourseOrder::STATUS_MAP[$row['status']] ?? '',
                // 展示态：前端据此显示文案与样式（10审核中/11审核失败/12待上传凭据）
                'display_status'      => $display['display_status'],
                'display_status_name' => $display['display_status_name'],
                // 支付凭据审核态：0无/1审核中/2审核失败
                'audit_status'        => $display['audit_status'],
                'audit_status_name'   => $display['audit_status_name'],
                // 审核失败原因（后台驳回意见，仅失败时非空）
                'audit_reason'        => $display['audit_reason'],
                'can_pay'             => $display['can_pay'],
                // 已发起线下支付未上传凭据：用 voucher_paycode 上传（api/pay/voucher 的 identifier）
                'continue_upload_voucher' => $display['continue_upload_voucher'],
                'voucher_paycode'     => $display['voucher_paycode'],
                // 兼容字段：审核中标记（早期版本使用）
                'is_auditing'         => $display['audit_status'] === self::AUDIT_ING ? 1 : 0,
                // 接口约定毫秒时间戳：模型读取器会格式化 create_time，须取原始值
                'create_time' => DateTime::rawTimestamp($row, 'create_time'),
                'course'      => [
                    'course_id'   => (int)$row['course_id'],
                    'title'       => $row['course_name'],
                    'cover_image' => isset($c['cover_image']) ? $this->img($c['cover_image']) : ['path' => '', 'url' => ''],
                    'price'       => (string)$row['price'],
                ],
            ];
        }
        return res()->success([
            'list' => $list, 'total' => $paginate->total(),
            'per_page' => $paginate->listRows(), 'current_page' => $paginate->currentPage(), 'last_page' => $paginate->lastPage(),
        ]);
    }

    /**
     * 支付方式文案（与文档 payment 字段对应）
     *
     * 注意：course_order.pay_type 存的是支付币种 coin_id（1=余额、2=积分、3=复销账户、100/101=外部渠道…），
     * 不能按 1=微信/2=支付宝 硬编码映射（历史问题：积分支付被展示成"支付宝"）。
     * 名称统一取支付方式配置（pay_payment.title / system_coin.name_cn）。
     */
    private function payTypeName(int $payType): string
    {
        if ($payType <= 0) {
            return '未支付';
        }
        $name = $this->payService->paymentName($payType);
        return $name !== '' ? $name : '其他支付';
    }

    // 3.4 订单详情
    public function detail(int $uid, string $orderSn): CHttpResponse
    {
        $order = $this->orderModel->where('order_sn', $orderSn)->whereNull('del_time')->find();
        if (empty($order)) {
            return res()->fail('订单不存在');
        }
        if ((int)$order['uid'] !== $uid) {
            return res()->fail('无权查看该订单', 40206);
        }
        $order = $order->toArray();
        $course = $this->courseModel->where('id', $order['course_id'])->whereNull('del_time')->find();
        $payRecords = $this->latestPayRecords([$orderSn]);
        $display = $this->buildDisplayStatus((int)$order['status'], $payRecords[$orderSn] ?? null);
        $data = [
            'kind'        => 'order',
            'order_sn'    => $order['order_sn'],
            'uid'         => (int)$order['uid'],
            'amount'      => (string)$order['pay_amount'],
            'payment'     => $this->payTypeName((int)$order['pay_type']),
            'pay_time'    => (int)$order['pay_time'],
            // 原始业务状态（列表筛选与业务判断用，语义不变）
            'status'      => (int)$order['status'],
            'status_name' => CourseOrder::STATUS_MAP[$order['status']] ?? '',
            // 展示态与审核态（与列表完全一致，统一由 buildDisplayStatus 计算）
            'display_status'      => $display['display_status'],
            'display_status_name' => $display['display_status_name'],
            'audit_status'        => $display['audit_status'],
            'audit_status_name'   => $display['audit_status_name'],
            'audit_reason'        => $display['audit_reason'],
            'can_pay'             => $display['can_pay'],
            'continue_upload_voucher' => $display['continue_upload_voucher'],
            'voucher_paycode'     => $display['voucher_paycode'],
            // 兼容字段：审核中标记（早期版本使用）
            'is_auditing'         => $display['audit_status'] === self::AUDIT_ING ? 1 : 0,
            // 支付记录明细（倒序，最新在前）：含识别码/支付方式/状态/凭据图/审核意见
            'pay_info'            => $this->payInfoList($orderSn),
            'create_time' => DateTime::rawTimestamp($order, 'create_time'),
            'course'      => [
                'course_id'   => (int)$order['course_id'],
                'title'       => $order['course_name'],
                'cover_image' => $course ? $this->img($course['cover_image']) : ['path' => '', 'url' => ''],
                'price'       => (string)$order['price'],
            ],
        ];
        return res()->success($data);
    }

    // 3.5 取消（仅待支付）
    public function cancel(int $uid, string $orderSn): CHttpResponse
    {
        // 支付凭据审核中：禁止取消/删除，避免管理员审核时订单已被取消或软删除导致审核失败
        if ($this->hasAuditingVoucher($orderSn)) {
            return res()->fail('支付凭据审核中，暂不可取消订单', CourseErrorCode::ORDER_AUDITING);
        }
        $now = msectime();
        $affected = $this->orderModel->where('order_sn', $orderSn)
            ->where('uid', $uid)
            ->where('status', CourseOrder::STATUS_PENDING)
            ->whereNull('del_time')
            ->save(['status' => CourseOrder::STATUS_CANCELLED, 'close_time' => $now, 'update_time' => $now]);
        if (!$affected) {
            return res()->fail('订单无法取消（已支付或已关闭）', 40207);
        }
        return res()->success(['order_sn' => $orderSn, 'status' => CourseOrder::STATUS_CANCELLED]);
    }

    // 3.6 删除（非已支付）
    public function delete(int $uid, string $orderSn): CHttpResponse
    {
        $now = msectime();
        // 仅允许删除终态订单：待支付订单可能仍在支付通道处理中，删除会导致回调找不到订单（已付款无权益）
        $affected = $this->orderModel->where('order_sn', $orderSn)
            ->where('uid', $uid)
            ->whereIn('status', [CourseOrder::STATUS_CANCELLED, CourseOrder::STATUS_CLOSED])
            ->whereNull('del_time')
            ->save(['del_time' => $now, 'update_time' => $now]);
        if (!$affected) {
            return res()->fail('仅已取消/已关闭订单可删除（待支付订单请先取消）', 40205);
        }
        return res()->success(['order_sn' => $orderSn, 'deleted' => 1]);
    }

    /**
     * 超时关闭（定时任务调用）：将超时未支付的待支付订单置为已关闭。
     */
    public function closeExpired(): int
    {
        $now = msectime();
        $query = $this->orderModel->where('status', CourseOrder::STATUS_PENDING)
            ->where('close_time', '<=', $now)
            ->whereNull('del_time');
        // 凭据审核中的订单不参与超时关闭：人工审核耗时可能超过 30 分钟下单时限，
        // 若被关闭，管理员审核通过后将出现"已收款但订单已关闭/无法开通权益"的异常单。
        $auditingSns = (new PayRecord())->where('from_table', 'course_order')
            ->where('status', PayBusiness::TRADE_AUDITS)
            ->column('from_id');
        if (!empty($auditingSns)) {
            $query->whereNotIn('order_sn', $auditingSns);
        }
        return $query->save(['status' => CourseOrder::STATUS_CLOSED, 'update_time' => $now]);
    }

    private function img($path): array
    {
        $path = $path ? (string)$path : '';
        // 统一走 CDN 加速域名（未配置时自动回退 OSS 源站）
        return ['path' => $path, 'url' => ossFullUrl($path)];
    }
}
