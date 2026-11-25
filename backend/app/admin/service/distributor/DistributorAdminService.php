<?php

namespace app\admin\service\distributor;

use app\common\model\exam\ExamRecord;
use app\common\model\user\UserDistributor;
use app\common\model\Users;
use app\common\service\CHttpResponse;
use app\common\service\distributor\DistributorOnboardingService;
use support\Log;

class DistributorAdminService
{
    /**
     * 分销员申请进度列表
     */
    public function getList(array $params): CHttpResponse
    {
        try {
            $page = max(1, (int)($params['page'] ?? 1));
            $limit = min(100, max(1, (int)($params['limit'] ?? 10)));
            $status = isset($params['status']) && $params['status'] !== '' ? (int)$params['status'] : null;
            $isDistributor = isset($params['is_distributor']) && $params['is_distributor'] !== '' ? (int)$params['is_distributor'] : null;
            $keyword = trim($params['keyword'] ?? '');

            $isZero = isset($params['is_zero_distributor']) && $params['is_zero_distributor'] !== '' ? (int)$params['is_zero_distributor'] : null;

            $query = (new UserDistributor())->alias('ud')
                ->join('users u', 'u.id = ud.uid', 'left')
                ->field('ud.*, u.username, u.nick_name, u.mobile, u.email, u.is_distributor, u.is_zero_distributor');

            if (!is_null($status)) {
                $query->where('ud.status', $status);
            }
            if (!is_null($isDistributor)) {
                $query->where('u.is_distributor', $isDistributor);
            }
            if (!is_null($isZero)) {
                $query->where('u.is_zero_distributor', $isZero);
            }
            if ($keyword !== '') {
                $query->where(function ($q) use ($keyword) {
                    $q->whereLike('u.username', "%{$keyword}%")
                      ->whereLike('u.nick_name', "%{$keyword}%", 'OR')
                      ->whereLike('u.mobile', "%{$keyword}%", 'OR')
                      ->whereLike('u.email', "%{$keyword}%", 'OR');
                });
            }

            // ===== 表格搜索：按字段精确过滤（common.table.render 提交的 filter） =====
            // 说明：此前只把 username/nick_name 之一当成 keyword 跨字段模糊匹配，
            //      导致「昵称 / 手机邮箱 / 申请创建时间」筛选失效、用户名筛选命中其它字段。
            $filters = is_array($params['filters'] ?? null) ? $params['filters'] : [];

            // 用户名、昵称：各自模糊匹配
            foreach (['username', 'nick_name'] as $field) {
                $val = trim((string)($filters[$field] ?? ''));
                if ($val !== '') {
                    $query->whereLike('u.' . $field, '%' . $val . '%');
                }
            }

            // 手机 / 邮箱：列表为同一输入框（“手机 / 邮箱”），二者取或
            $mobileKw = trim((string)($filters['mobile'] ?? ''));
            if ($mobileKw !== '') {
                $query->where(function ($q) use ($mobileKw) {
                    $q->whereLike('u.mobile', '%' . $mobileKw . '%')
                      ->whereLike('u.email', '%' . $mobileKw . '%', 'OR');
                });
            }

            // 申请创建时间：laydate range，格式如 “2026-10-01 - 2026-10-28”
            //（ud.create_time 为秒级时间戳；结束值仅选到日期时补齐到当天 23:59:59）
            $range = trim((string)($filters['create_time'] ?? ''));
            if ($range !== '') {
                $parts = preg_split('/\s+-\s+/', $range) ?: [];
                $parseTime = function (string $val, bool $isEnd): int {
                    $ts = strtotime($val);
                    if ($ts === false) {
                        return 0;
                    }
                    if ($isEnd && !preg_match('/\d{1,2}:\d{2}/', $val)) {
                        $ts += 86399;
                    }
                    return $ts;
                };
                $start = !empty($parts[0]) ? $parseTime($parts[0], false) : 0;
                $end = isset($parts[1]) && $parts[1] !== '' ? $parseTime($parts[1], true) : 0;
                if ($start > 0 && $end > 0) {
                    $query->whereBetween('ud.create_time', [$start, $end]);
                } elseif ($start > 0) {
                    $query->where('ud.create_time', '>=', $start);
                } elseif ($end > 0) {
                    $query->where('ud.create_time', '<=', $end);
                }
            }

            $total = $query->count();
            $list = $query->order('ud.create_time', 'desc')
                ->page($page, $limit)
                ->select()
                ->toArray();

            foreach ($list as &$item) {
                $item['status_name'] = UserDistributor::STATUS_MAP[(int)$item['status']] ?? '';
                $item['is_distributor_text'] = (int)$item['is_distributor'] == 1 ? '是' : '否';
                // 0 元分销员标识与签署态语义（方案 §3.15）：0 元未升级态 status=1 的「待签署」
                // 与正式流程语义不同，以 zero_signed 区分展示，避免后台误读为「已购礼包待签署」
                $item['is_zero_distributor_text'] = (int)($item['is_zero_distributor'] ?? 0) === 1 ? '是' : '否';
                if ((int)($item['is_zero_distributor'] ?? 0) === 1
                    && (int)$item['status'] === UserDistributor::STATUS_WAIT_SIGN) {
                    $item['status_name'] = (int)($item['zero_signed'] ?? 0) === 1
                        ? '0元已签署(待购礼包)'
                        : '0元待签署';
                }
                //$item['mobile'] = hideStr($item['mobile'] ?? '');
            }

            return res()->success([
                'current_page' => $page,
                'last_page' => (int)ceil($total / $limit),
                'per_page' => $limit,
                'total' => $total,
                'data' => $list,
            ], '查询成功');
        } catch (\Exception $e) {
            Log::error('获取分销员列表失败: ' . $e->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 分销员申请详情
     */
    public function getDetail(int $uid): CHttpResponse
    {
        try {
            $record = (new UserDistributor())->alias('ud')
                ->join('users u', 'u.id = ud.uid', 'left')
                ->field('ud.*, u.username, u.nick_name, u.mobile, u.email, u.head_img, u.is_distributor, u.is_zero_distributor')
                ->where('ud.uid', $uid)
                ->find();

            if (empty($record)) {
                return res()->fail('记录不存在');
            }

            $record = $record->toArray();
            $record['status_name'] = UserDistributor::STATUS_MAP[(int)$record['status']] ?? '';
            // 0 元分销员未升级态的状态文案修正（同列表口径）
            if ((int)($record['is_zero_distributor'] ?? 0) === 1
                && (int)$record['status'] === UserDistributor::STATUS_WAIT_SIGN) {
                $record['status_name'] = (int)($record['zero_signed'] ?? 0) === 1
                    ? '0元已签署(待购礼包)'
                    : '0元待签署';
            }
            //$record['mobile'] = hideStr($record['mobile'] ?? '');
            $record['head_img'] = getFilesAttr($record['head_img'] ?? '')['url'] ?? '';

            $examRecord = null;
            if ((int)$record['exam_record_id'] > 0) {
                $examRecord = (new ExamRecord())->where('id', (int)$record['exam_record_id'])->find();
            }
            $record['exam_record'] = $examRecord ? $examRecord->toArray() : null;

            return res()->success($record, '查询成功');
        } catch (\Exception $e) {
            Log::error('获取分销员详情失败: ' . $e->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 手动将用户设置为分销员（应急/后台干预）
     */
    public function setDistributor(int $uid, int $operatorId = 0): CHttpResponse
    {
        try {
            $user = (new Users())->where('id', $uid)->find();
            if (empty($user)) {
                return res()->fail('用户不存在');
            }

            $model = new UserDistributor();
            $record = $model->where('uid', $uid)->find();
            $now = time();
            if (!empty($record)) {
                // 已存在记录：直接置为「已注册分销员」（跳过所有步骤）。
                // 关闭自动时间戳写入，避免 DateTime 类生成 13 位毫秒时间戳溢出 INT(11) UNSIGNED 列
                $record->isAutoWriteTimestamp(false)->save([
                    'status'        => UserDistributor::STATUS_REGISTERED,
                    'register_time' => $now,
                    'update_time'   => $now,
                ]);
                setErrLog('分销员申请记录已存在，重新设置为已注册分销员 uid:' . $uid);
            }

            // 「成为正式分销员」的全部联动收口到一处（幂等）：
            //   申请记录 + 协议豁免 / 市场落位（0 或 4 → 1/2/3）/ 清零 0 元身份 /
            //   开通开班课权益 / 上级 1&2 市场布局校验（可能升老板）
            // 详见 DistributorOnboardingService::completeRegistration()。
            //
            // ⚠️ 必须置于 if **之外** —— 本按钮是**行内操作**，只出现在已有记录的行上
            //    （列表数据源自 user_distributor），因此它 100% 走「已有记录」这条路径；
            //    只在空记录分支调用，等于这个按钮永远不会触发联动（联调实测踩到）。
            (new DistributorOnboardingService())->completeRegistration($uid, $operatorId);

            $user->save(['is_distributor' => 1]);

            return res()->success('操作成功');
        } catch (\Exception $e) {
            Log::error('设置分销员失败: ' . $e->getMessage());
            return res()->fail('操作异常');
        }
    }
}
