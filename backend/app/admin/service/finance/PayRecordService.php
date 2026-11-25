<?php

namespace app\admin\service\finance;

use app\admin\model\mall\MallOrder;
use app\admin\model\pay\PayRecord;
use app\admin\service\BaseService;
use app\admin\service\pay\PaymentService;
use app\admin\traits\CurdService;
use app\common\model\course\CourseOrder;
use app\common\service\coin\CoinService;
use app\common\service\pay\PayBusiness;
use app\common\service\pay\PayQuerySyncService;
use app\common\service\pay\PayService;
use support\Container;
use think\facade\Db;

class PayRecordService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new PayRecord();
    }

    /**
     * 重写获取列表
     *
     * 按支付模块（tab：shop/course）分派查询：两个模块的业务订单表结构不同，
     *   - shop  → mall_order：合单支付时 pay_record.from_id 存的是合单号，且合单命中多张子单，
     *             故用子查询携带 username/order_sn（避免 JOIN 放大行数导致分页错乱）
     *   - course→ course_order：from_id 即课程订单号，与课程订单 1:1，可 LEFT JOIN 直接取课程与用户信息
     * 前端按 tab 切换展示列（static/admin/js/finance/pay_record.js）。
     *
     * @param $data
     * @return \app\common\service\CHttpResponse
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function getList($data)
    {
        $group = $this->fromTable();
        $module = $data['tab'] ?? current(array_keys($group));
        list($page, $limit, $where) = $this->model->buildTableParames($data);

        // 业务订单侧搜索字段（不在 pay_record 主表）：统一改写到业务订单表（+ users）上过滤
        // order_status 必须一并纳入改写白名单，否则会被 prefixWhere() 补成 pr.order_status 而报未知列；
        // 具体映射见 courseListQuery() 的 $fieldMap（课程 → bo.status，商城未映射则忽略并记日志）
        $orderSearchFields = ['order_sn', 'username', 'mobile', 'email', 'course_name', 'order_status'];
        $orderWheres = [];
        foreach ($where as $k => $cond) {
            if (is_array($cond) && count($cond) === 3 && in_array($cond[0], $orderSearchFields, true)) {
                $orderWheres[] = $cond;
                unset($where[$k]);
            }
        }
        $where = array_values($where);
        // 仅展示有支付动作的记录（待支付记录无凭据，不进列表）
        $where[] = ['pr.status', '>', 0];

        $tables = config('pay.area_table');
        $table = $tables[$module] ?? 'mall_order';
        $model = $table === 'course_order'
            ? $this->courseListQuery($where, $orderWheres, $table)
            : $this->shopListQuery($where, $orderWheres, $table);

        $list = $model->paginate();

        $coinName = (new CoinService())->getNames();
        $payStatus = arrConfig()->getParam('pay_status');

        foreach ($list as $item) {
            $item->paymentName = $coinName[$item->payment] ?? '';
            $item->username = $item->username ?: '';
            $item->order_sn = $item->order_sn ?: '';
            $item->order_type = $table === 'course_order' ? 'course' : 'shop';
            $item->order_type_name = $item->order_type === 'course' ? '课程订单' : '商城订单';
            $item->statusName = $payStatus[$item['status']] ?? '';
            $item->amount = floatval($item->amount);
            $item->finish = floatval($item->finish);
            if ($item->order_type === 'course') {
                // 课程：订单状态与支付记录状态语义不同（凭据审核中时订单仍为 0=待支付），需分别展示
                $item->course_name = $item->course_name ?: '';
                $item->order_status = (int)($item->order_status ?? -1);
                $item->order_status_name = CourseOrder::STATUS_MAP[$item->order_status] ?? '';
                $item->order_pay_amount = floatval($item->order_pay_amount ?? 0);
                $item->is_auditing = (int)$item['status'] === PayBusiness::TRADE_AUDITS ? 1 : 0;
            }
        }
        return res()->success($list);
    }

    /**
     * 商城模块列表查询（mall_order）
     */
    private function shopListQuery(array $where, array $orderWheres, string $table): \think\db\Query
    {
        // from_id 可能是合单号（合单支付）或子订单号，两种都要命中；del_time 为空才算有效订单
        $link = sprintf('(bo.order_sn = pr.from_id OR bo.merge_order_no = pr.from_id) AND bo.del_time IS NULL');
        $fieldMap = [
            'order_sn' => 'bo.order_sn',
            'username' => 'bo.username',
            'mobile'   => 'u.mobile',
            'email'    => 'u.email',
        ];

        $model = $this->model->alias('pr')
            ->field('pr.*, '
                . "'shop' as order_type, "
                . '(SELECT bo.username FROM ' . $table . ' bo WHERE ' . $link . ' LIMIT 1) as username, '
                . '(SELECT bo.order_sn FROM ' . $table . ' bo WHERE ' . $link . ' LIMIT 1) as order_sn')
            ->where($this->prefixWhere($where, 'pr'))
            ->where('pr.from_table', $table);
        foreach ($this->buildOrderExistsWheres($orderWheres, $table, $link, $fieldMap) as $ow) {
            $model->where($ow);
        }
        return $model->order($this->prefixSort($this->model->sort, 'pr'));
    }

    /**
     * 课程模块列表查询（course_order）
     */
    private function courseListQuery(array $where, array $orderWheres, string $table): \think\db\Query
    {
        $link = 'bo.order_sn = pr.from_id AND bo.del_time IS NULL';
        $fieldMap = [
            'order_sn'     => 'bo.order_sn',
            'course_name'  => 'bo.course_name',
            'order_status' => 'bo.status',
            'username'     => 'u.username',
            'mobile'       => 'u.mobile',
            'email'        => 'u.email',
        ];

        $model = $this->model->alias('pr')
            ->leftJoin([$table => 'co'], 'co.order_sn = pr.from_id AND co.del_time IS NULL')
            ->leftJoin(['users' => 'u'], 'u.id = co.uid')
            ->field('pr.*, '
                . "'course' as order_type, "
                . 'co.order_sn, co.course_id, co.course_name, co.price as course_price, '
                . 'co.pay_amount as order_pay_amount, co.status as order_status, co.close_time as order_close_time, '
                . 'co.create_time as order_create_time, co.pay_time as order_pay_time, '
                . 'u.username, u.mobile, u.email')
            ->where($this->prefixWhere($where, 'pr'))
            ->where('pr.from_table', $table);
        foreach ($this->buildOrderExistsWheres($orderWheres, $table, $link, $fieldMap) as $ow) {
            $model->where($ow);
        }
        return $model->order($this->prefixSort($this->model->sort, 'pr'));
    }

    /**
     * 业务订单侧搜索条件 → EXISTS 子查询
     *
     * 不在 pay_record 主表的搜索字段（业务订单号/用户编号/手机号/邮箱/课程名称）改写到业务订单表
     * （+ users）上过滤，避免 JOIN 放大行数；当前模块不支持的字段（如商城模块的 course_name）丢弃并记日志。
     *
     * @param array $conditions [[field, op, val], ...]
     * @param string $table 业务订单表名（mall_order / course_order）
     * @param string $link 业务订单表（别名 bo）与 pay_record（pr）的关联条件
     * @param array $fieldMap 搜索字段 => 真实列（带别名）
     * @return array
     */
    private function buildOrderExistsWheres(array $conditions, string $table, string $link, array $fieldMap): array
    {
        $wheres = [];
        foreach ($conditions as $cond) {
            [$field, $op, $val] = $cond;
            if (!isset($fieldMap[$field])) {
                setErrLog(sprintf('支付记录列表：当前模块不支持该搜索字段，已忽略 field=%s table=%s', $field, $table));
                continue;
            }
            $column = $fieldMap[$field];
            $wheres[] = function ($query) use ($table, $link, $column, $op, $val) {
                $query->whereExists(function ($sub) use ($table, $link, $column, $op, $val) {
                    $sub->table($table . ' bo')
                        ->leftJoin(['users' => 'u'], 'bo.uid = u.id')
                        ->whereRaw($link)
                        ->where($column, $op, $val);
                });
            };
        }
        return $wheres;
    }

    /**
     * where 条件补表别名前缀。
     *
     * join 后 pay_record 与 course_order/users 存在同名列（status/id/create_time 等），
     * 不加前缀会触发 "Column 'xxx' in where clause is ambiguous"。
     */
    private function prefixWhere(array $where, string $alias): array
    {
        $result = [];
        foreach ($where as $cond) {
            if (is_array($cond) && isset($cond[0]) && is_string($cond[0]) && !str_contains($cond[0], '.')) {
                $cond[0] = $alias . '.' . $cond[0];
            }
            $result[] = $cond;
        }
        return $result;
    }

    /**
     * 排序字段补表别名前缀（同上，避免 join 后 order by id 歧义）
     */
    private function prefixSort($sort, string $alias): array
    {
        if (!is_array($sort) || empty($sort)) {
            return [$alias . '.id' => 'desc'];
        }
        $result = [];
        foreach ($sort as $field => $dir) {
            $result[str_contains((string)$field, '.') ? $field : $alias . '.' . $field] = $dir;
        }
        return $result;
    }

    public function check($post)
    {
        $payRecordId = $post['id'];
        $payRecord = $this->model->find($payRecordId);
        if (empty($payRecord)) {
            return res()->fail('查无记录');
        }
        if ($payRecord->status != PayBusiness::TRADE_AUDITS) {
            return res()->fail('记录状态错误');
        }

        if ($post['status'] == 2) {
            // 支付成功
            /** @var PayService $pay */
            $pay = Container::get(PayService::class);
            // 获取业务支付类
            $payBusiness = $pay->getPayBusiness($payRecord);
            $res = $payBusiness->success();
            if (!$res) {
                return res()->fail('审核失败');
            }
        } else {
            // 审核不通过 开始事务
            Db::startTrans();
            try {
                $payRecord->status = PayBusiness::TRADE_FAIL_AUDITS;
                $payRecord->about = $post['about'];
                $res = $payRecord->save();
                if (!$res) {
                    Db::rollback();
                    return res()->fail('审核失败');
                }

                // 更新订单状态为未支付(0)：按来源表分发（商品订单 mall_order / 课程订单 course_order）
                $this->resetOrderToUnpaid($payRecord);
                // 提交事务
                Db::commit();
            } catch (\Exception $exception) {
                // 回滚事务
                Db::rollback();
                setErrLog($exception);
                return res()->fail('审核错误');
            }
        }
        return res()->success('审核成功');
    }

    /**
     * 审核驳回后回滚业务订单状态为「未付款」
     *
     * 商品订单（mall_order）：提交凭据时被置为 1（已付款待审核），驳回须置回 0 并清空支付时间。
     * 单号可能是子订单号(order_sn)，也可能是合单号(merge_order_no)，两种都必须命中——
     * 原实现只匹配 merge_order_no，且随后的合单分支与前一分支条件完全重复（死代码，永不执行），
     * 导致 from_id 为子订单号时商城订单静默不回滚（订单卡在"待审核"、用户无法重新支付）。
     * 这里只回滚「审核中」的订单，避免把合单中已完成支付的子单误置为未付款。
     *
     * 课程订单（course_order）：状态机无「审核中」态，提交凭据时保持 0（待支付），驳回无需回滚。
     *
     * @param PayRecord $payRecord
     * @return void
     * @throws \think\db\exception\DbException
     */
    private function resetOrderToUnpaid(PayRecord $payRecord): void
    {
        $fromTable = (string)$payRecord->from_table;
        $fromId = (string)$payRecord->from_id;

        if ($fromTable === 'mall_order') {
            $affected = (new MallOrder())
                ->where(function ($query) use ($fromId) {
                    $query->where('order_sn', $fromId)->whereOr('merge_order_no', $fromId);
                })
                ->where('status', PayBusiness::TRADE_AUDITS)
                ->save([
                    'status' => 0,
                    'pay_time' => 0
                ]);
            if (!$affected) {
                setErrLog(sprintf('支付凭据审核驳回：未回滚到待审核订单 from_id=%s', $fromId));
            }
            return;
        }

        if ($fromTable === 'course_order') {
            // 课程订单提交凭据时不改状态（保持待支付），驳回无需回滚订单状态；
            // 但需顺延"待支付有效期"：审核耗时常超过下单 30 分钟时限，不顺延会出现
            // "刚被驳回就过期"，用户无法重新支付/重新发起线下支付（详见 close_time 用途）。
            $now = msectime();
            (new CourseOrder())
                ->where('order_sn', $fromId)
                ->where('status', CourseOrder::STATUS_PENDING)
                ->whereNull('del_time')
                ->save([
                    'close_time'  => $now + CourseOrder::ORDER_TIMEOUT_MS,
                    'update_time' => $now,
                ]);
            return;
        }

        setErrLog(sprintf('支付凭据审核驳回：未识别的来源表 from_table=%s from_id=%s', $fromTable, $fromId));
    }

    public function info($id)
    {
        $info = $this->model->where(['id' => $id])->find();
        if(!$info){
            return ['info' => []];
        }

        $payRecord = is_array($info) ? $info : (is_object($info) && method_exists($info,'toArray') ? $info->toArray() : (array)$info);

        if(!empty($payRecord['payment_info'])) {
            // 兼容 think-orm v4：payment_info 已声明为 string，但保险起见仍容错数组情况
            $rawPaymentInfo = $payRecord['payment_info'];
            if (is_array($rawPaymentInfo)) {
                $payment_info = $rawPaymentInfo;
            } else {
                $payment_info = json_decode($rawPaymentInfo, true);
            }
            if (is_array($payment_info)) {
                if(in_array((int)$payRecord['payment'], [103,104])){
                    $payRecord['pay_name'] = $payment_info['bankPayee'] ?? '';
                    $payRecord['pay_banks'] = $payment_info['bankName'] ?? '';
                    $payRecord['pay_cards'] = $payment_info['bankCardNumber'] ?? '';
                }
                $voucher = getFilesAttr($payment_info['bankVoucher'] ?? '');
                $payRecord['voucher'] = $voucher['url'] ?? '';
            }
            $payRecord['finish'] = floatval($payRecord['finish'] ?? 0);

            $result = (new PaymentService())->getPaymentCoin();
            $payment_Arr = $result->getData() ?: [];
            $targetPayment = (int)$payRecord['payment'];
            $matched = false;
            foreach ($payment_Arr as $item){
                if((int)($item['id'] ?? 0) === $targetPayment){
                    $payRecord['payment'] = $item['name_cn'] ?? '';
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                $payRecord['payment'] = (string)$targetPayment;
            }
        }

        // 关联业务订单信息（按 from_table 分派：商城 mall_order / 课程 course_order）
        $payRecord = array_merge($payRecord, $this->orderInfo($payRecord));

        return ['info' => $payRecord];
    }

    /**
     * 支付记录关联的业务订单信息（审核/详情页展示用）
     *
     * - mall_order：从_id 可能是子订单号或合单号，两者都要命中；状态取商城订单状态表
     * - course_order：from_id 即课程订单号；订单状态取 CourseOrder::STATUS_MAP，
     *   并额外给出 is_auditing（凭据审核中）——课程订单状态机无「审核中」态，
     *   提交凭据时订单仍为 0=待支付，仅支付记录为 1=待审核
     *
     * @param array $payRecord
     * @return array
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    private function orderInfo(array $payRecord): array
    {
        $fromTable = (string)($payRecord['from_table'] ?? '');
        $fromId = (string)($payRecord['from_id'] ?? '');
        $uid = 0;

        $result = [
            'order_type'              => '',
            'order_type_name'         => '',
            'order_sn'                => '',
            'username'                => '',
            'mobile'                  => '',
            'email'                   => '',
            'order_status'            => -1,
            'order_status_name'       => '',
            'is_auditing'             => 0,
            'course_id'               => 0,
            'course_name'             => '',
            'course_price'            => 0,
            'order_pay_amount'        => 0,
            'order_create_time_text'  => '',
            'order_pay_time_text'     => '',
            'order_close_time_text'   => '',
        ];

        if ($fromTable === 'mall_order') {
            $order = (new MallOrder())
                ->where(function ($query) use ($fromId) {
                    $query->where('order_sn', $fromId)->whereOr('merge_order_no', $fromId);
                })
                ->field('order_sn, username, uid, status')
                ->find();
            $result['order_type'] = 'shop';
            $result['order_type_name'] = '商城订单';
            if (!empty($order)) {
                $uid = (int)$order['uid'];
                $mallOrderStatus = [0 => '未付款', 1 => '已付款待审核', 2 => '已付款待发货', 3 => '已发货', 4 => '已收货', 5 => '已完成'];
                $result['order_sn'] = (string)($order['order_sn'] ?? '');
                $result['username'] = (string)($order['username'] ?? '');
                $result['order_status'] = (int)$order['status'];
                $result['order_status_name'] = $mallOrderStatus[$order['status']] ?? ('状态' . $order['status']);
            }
        } elseif ($fromTable === 'course_order') {
            $order = (new CourseOrder())
                ->where('order_sn', $fromId)
                ->whereNull('del_time')
                ->find();
            $result['order_type'] = 'course';
            $result['order_type_name'] = '课程订单';
            if (!empty($order)) {
                $uid = (int)$order['uid'];
                $result['order_sn'] = (string)$order['order_sn'];
                $result['course_id'] = (int)$order['course_id'];
                $result['course_name'] = (string)$order['course_name'];
                $result['course_price'] = floatval($order['price']);
                $result['order_pay_amount'] = floatval($order['pay_amount']);
                $result['order_status'] = (int)$order['status'];
                $result['order_status_name'] = CourseOrder::STATUS_MAP[$order['status']] ?? '';
                $result['is_auditing'] = (int)($payRecord['status'] ?? 0) === PayBusiness::TRADE_AUDITS ? 1 : 0;
                $result['order_create_time_text'] = $this->msToText($order['create_time'] ?? 0);
                $result['order_pay_time_text'] = $this->msToText($order['pay_time'] ?? 0);
                $result['order_close_time_text'] = $this->msToText($order['close_time'] ?? 0);
            }
        }

        // 用户手机号/邮箱：商城订单只冗余了用户编号，课程订单表无用户信息，统一查 users 补齐
        if ($uid > 0) {
            $user = Db::name('users')->where('id', $uid)->field('username,mobile,email')->find();
            if (!empty($user)) {
                if ($result['username'] === '') {
                    $result['username'] = (string)($user['username'] ?? '');
                }
                $result['mobile'] = (string)($user['mobile'] ?? '');
                $result['email'] = (string)($user['email'] ?? '');
            }
        }

        return $result;
    }

    /**
     * 毫秒时间戳 → 可读时间（0/空返回空串）
     */
    private function msToText($ms): string
    {
        $ms = (int)$ms;
        return $ms > 0 ? date('Y-m-d H:i:s', (int)($ms / 1000)) : '';
    }

    /**
     * 手动同步查单（后台「手动同步查单」按钮）
     *
     * 场景：三方支付异步通知（notify_url）丢失/超时时，用户已付款但支付记录仍为「待支付」，
     * 订单无法入账。管理员在后台输入支付单号/业务订单号，主动向支付平台查单并按幂等规则补单。
     *
     * 与自动兜底（PayQuerySyncService::syncPendingRecords）的关系：
     * - 复用同一套查单落地逻辑（AlipayPay::sync → settle），业务锁 + 锁内二次状态校验保证不重复入账；
     * - 区别是手动查单 force=true：跳过退避/有效期窗口限制（管理员显式操作应立即执行）；
     * - 仅「待支付(0)」记录需要查单：已支付/已取消/审核中等状态直接提示，避免误导。
     *
     * @param array $data 请求数据（keyword：支付单号/业务订单号/三方交易号）
     * @param int $adminId 操作管理员ID（写入错误日志便于审计；常规操作日志由 SystemLog 中间件记录）
     * @return \app\common\service\CHttpResponse
     */
    public function syncQuery(array $data, int $adminId = 0)
    {
        $keyword = trim((string)($data['keyword'] ?? ''));
        if ($keyword === '') {
            return res()->fail('请输入支付单号或业务订单号');
        }
        if (mb_strlen($keyword) > 100) {
            return res()->fail('查询关键字过长');
        }

        $record = $this->findSyncRecord($keyword);
        if (empty($record)) {
            return res()->fail('未找到对应的支付记录，请核对支付单号/业务订单号');
        }

        $statusName = $this->statusName((int)$record->status);

        // 仅待支付记录需要查单：其它状态（已支付/取消/关闭/审核中/退款）查单无意义
        if ((int)$record->status !== PayBusiness::TRADE_ING) {
            return res()->fail(sprintf('该支付记录当前状态为「%s」，仅「待支付」记录需要同步查单', $statusName));
        }

        // 凭据类线下支付（103/104/106/107）：识别码由系统生成，用户线下付款后上传凭据人工审核，
        // 三方平台查单既查不到也无意义
        if (in_array((int)$record->payment, PayBusiness::OFFLINE_PAYMENTS, true)) {
            return res()->fail('该支付方式为线下支付（凭据审核入账），不支持主动查单');
        }

        $paycode = (string)$record->paycode;
        if ($paycode === '') {
            return res()->fail('该支付记录缺少支付单号（paycode），无法向支付平台查单');
        }

        // 通道白名单与自动兜底共用配置：未开启的通道不在此处擅自查单（避免未验证通道的副作用）
        $channels = array_map('strval', (array)config('pay.query_sync.channels', ['alipayPay']));
        if (!in_array((string)$record->channel, $channels, true)) {
            return res()->fail(sprintf(
                '该支付通道（%s）未开启主动查单兜底，如需启用请在 config/pay.php → query_sync.channels 中配置',
                (string)$record->channel !== '' ? (string)$record->channel : '未知'
            ));
        }

        // force=true：跳过退避/有效期限制；落地仍走业务锁 + 幂等校验
        $sync = (new PayQuerySyncService())->syncByPaycode($paycode, 0, true);
        $settled = (string)($sync['result'] ?? '');

        $messages = [
            'success'         => '查单成功：支付平台已支付，系统已完成入账',
            'closed'          => '支付平台交易已关闭，本地待支付记录已置为取消',
            'pending'         => '支付平台仍为待支付（用户尚未完成付款）',
            'not_exist'       => '支付平台查无此交易（用户未完成付款或未创建交易）',
            'amount_mismatch' => '支付平台金额与本地记录不一致，已拒绝入账，请人工核对',
            'failed'          => '支付平台已支付，但系统入账失败，请查看错误日志后重试',
            'query_failed'    => '查单失败（系统或网络异常），请稍后重试',
            'lock_busy'       => '该订单正在处理中（通知/退款等），请稍后重试',
            'throttled'       => '查单过于频繁，请稍后重试',
            'skip'            => '该记录已被其它流程处理，无需重复查单',
            'skipped'         => '记录状态已变化，未执行查单，请刷新列表查看最新状态',
        ];
        $msg = $messages[$settled] ?? '查单完成';

        // 异常/资损风险类结果需要落错误日志，便于告警与人工跟进（SystemLog 中间件已记录操作审计）
        if (in_array($settled, ['amount_mismatch', 'failed', 'query_failed'], true)) {
            setErrLog(sprintf(
                '[支付查单]管理员手动同步异常 admin_id=%s keyword=%s paycode=%s channel=%s result=%s',
                $adminId,
                $keyword,
                $paycode,
                (string)$record->channel,
                $settled
            ));
        }

        // 重新读取状态，前端可展示「同步前 → 同步后」的状态变化
        $after = $this->model->where('id', $record->id)->find();

        $result = [
            'paycode'       => $paycode,
            'from_id'       => (string)$record->from_id,
            'channel'       => (string)$record->channel,
            'status_before' => $statusName,
            'status_after'  => $after ? $this->statusName((int)$after->status) : $statusName,
            'settled'       => $settled,
        ];

        // 待支付/交易不存在属正常业务中间态（用户未付款），返回成功信封仅作提示
        $normalResults = ['success', 'closed', 'pending', 'not_exist', 'skip', 'skipped'];
        if (in_array($settled, $normalResults, true)) {
            return res()->success($result, $msg);
        }

        return res()->fail($msg, null, $result);
    }

    /**
     * 定位待同步的支付记录：支付单号 → 业务订单号 → 三方交易号（依次降级）
     *
     * @param string $keyword
     * @return PayRecord|null
     */
    private function findSyncRecord(string $keyword)
    {
        // 1) 支付单号/识别码（paycode）：外部支付的商户订单号，最精确
        $record = $this->model->where('paycode', $keyword)->order('id', 'desc')->find();
        if (!empty($record)) {
            return $record;
        }

        // 2) 业务订单号（from_id：子订单号/合单号/课程订单号）：同一订单可能多次发起支付，取最新一条
        $record = $this->model->where('from_id', $keyword)->order('id', 'desc')->find();
        if (!empty($record)) {
            return $record;
        }

        // 3) 三方交易号（payment_info.transaction_id，可从支付平台商户后台复制）
        return $this->model->whereRaw(
            "JSON_UNQUOTE(JSON_EXTRACT(payment_info, '$.transaction_id')) = ?",
            [$keyword]
        )->order('id', 'desc')->find();
    }

    /**
     * 支付记录状态名称（取系统支付状态配置）
     */
    private function statusName(int $status): string
    {
        $map = arrConfig()->getParam('pay_status');
        return $map[$status] ?? ('状态' . $status);
    }

    public function fromTable()
    {
        return arrConfig()->getParam('pay_type_model');
    }
}