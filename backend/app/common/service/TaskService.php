<?php


namespace app\common\service;

use app\common\model\system\SystemSettlement;
use Workerman\Crontab\Crontab;

class TaskService
{
    /**
     * 间隔类型对应的单位秒数（仅「分/时/天」为基于 settle_time 的滑动间隔）
     *
     * 这三类不能用 crontab 的步长语法（星号斜杠 N）表达：workerman/crontab 会把「日」字段的
     * 步长 N 解析为每月 1、1+N、1+2N… 号这类月内固定日期（如步长 7 得到 1/8/15/22/29 号），
     * 且跨月会重置（29 号之后是次月 1 号，间隔缩水为 2 天），并非「每隔 N 天」。
     * 因此这三类统一用每秒检查规则，真实间隔在回调内按 settle_time + N×单位 判断。
     */
    const INTERVAL_UNIT_SECONDS = [
        1 => 60,     // 分
        2 => 3600,   // 时
        3 => 86400,  // 天
    ];

    /**
     * 获取定时任务列表
     * @return array
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function getListArr()
    {
        $model = new SystemSettlement();
        $where = [
            'status'=>1,
            'type'=>1
        ];
        $list = $model->where($where)->order('id')->select();
        return $list->toArray();
    }

    /**
     * 更新最后结算时间
     * @param $id /ID
     * @param $newTime /最后结算时间
     * @return bool
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function updateSettleTime($id, $newTime)
    {
        $model = new SystemSettlement();
        $info = $model->find($id);
        $data['settle_time'] = $newTime;
        return $info->save($data);
    }

    /**
     * 更新定时任务id
     * @param $id /ID
     * @param $process_id /任务id
     * @return bool
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function updateSettleProcessId($id, $process_id)
    {
        $model = new SystemSettlement();
        $info = $model->find($id);
        $data['process_id'] = $process_id;
        return $info->save($data);
    }

    /**
     * 判断结算状态
     * @param $code
     * @return bool
     */
    public function checkSettleStatus($code)
    {
        $model = new SystemSettlement();
        $status = $model->where('code', $code)->value('status');
        return $status > 0;
    }

    /**
     * 添加定时任务
     *
     * 支持的执行策略（settle_type）：
     *   0 秒：每 settle_space 秒执行一次（6 段规则，秒字段按步长 N 触发）
     *   1 分：每隔 settle_space 分钟执行一次（以上次执行时间 settle_time 为基准）
     *   2 时：每隔 settle_space 小时执行一次（以 settle_time 为基准）
     *   3 天：每隔 settle_space 天执行一次（以 settle_time 为基准，跨月不重置）
     *   4 月：每月 settle_space 日、在 settle_at 时刻执行一次
     *   5 周：每周 settle_space 星期几(0=周日、1-6=周一至周六)、在 settle_at 时刻执行一次
     *
     * 分/时/天为滑动间隔，采用「每秒检查 + 回调内按 settle_time + N×单位 判断」实现，
     * 以绕开 crontab 步长语法在「日」字段被解析为月内固定日期（且跨月重置）的语义陷阱。
     *
     * @param $id /任务管理id
     * @return bool /true成功，false失败
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function addCrontab($id)
    {
        $model = new SystemSettlement();
        $info = $model->find($id);
        if($info && $info['type'] == 1) {
            $rule = '';
            $settleType = (int)$info['settle_type'];
            $space = (int)$info['settle_space'];

            // 定点时刻：周/月类型使用，取自 settle_at（TIME，读取格式 HH:mm:ss）。
            // 与 settle_time 分离，任务执行只改 settle_time，定点时刻不会因执行延迟而漂移。
            [$atHour, $atMinute, $atSecond] = array_pad(
                explode(':', (string)($info['settle_at'] ?: '00:00:00'), 3),
                3,
                '00'
            );
            $atHour   = str_pad((int)$atHour, 2, '0', STR_PAD_LEFT);
            $atMinute = str_pad((int)$atMinute, 2, '0', STR_PAD_LEFT);
            $atSecond = str_pad((int)$atSecond, 2, '0', STR_PAD_LEFT);

            // 分/时/天：以 settle_time 为基准的滑动间隔（单位秒）；其余类型为 0
            $unitSeconds = self::INTERVAL_UNIT_SECONDS[$settleType] ?? 0;

            if ($settleType === 0) { //秒：每 N 秒
                // N 最小取 1：space=0 会生成 */0，导致 Parser 解析时 $i += 0 死循环耗尽内存
                $rule = '*/' . max(1, $space) . ' * * * * *';
            } elseif ($unitSeconds > 0) { //分/时/天：每秒检查一次，真实间隔由回调按 settle_time 判断
                $rule = '*/1 * * * * *';
            } elseif ($settleType === 4) { //月：每月 settle_space 日 + settle_at 时刻
                $monthDay = min(31, max(1, $space));
                $rule = $atSecond . ' ' . $atMinute . ' ' . $atHour . ' ' . $monthDay . ' * *';
            } elseif ($settleType === 5) { //周：每周 settle_space 星期几(0=周日、1-6=周一至周六) + settle_at 时刻
                $weekDay = min(6, max(0, $space));
                $rule = $atSecond . ' ' . $atMinute . ' ' . $atHour . ' * * ' . $weekDay;
            }

            if ($rule) {
                $code = $info['code'];
                // 间隔类型(分/时/天)的真实间隔秒数；定点类型(秒/周/月)为 0，由规则直接匹配触发
                $interval = $unitSeconds > 0 ? $unitSeconds * max(1, $space) : 0;
                // 下次执行时间戳：按引用捕获并缓存，每秒触发时只做一次整数比较，避免每秒查库
                $nextRun = null;
                $result = new Crontab($rule, function () use ($id, $code, $interval, &$nextRun) {
                    $now = time();
                    if ($interval > 0) {
                        // 首次运行：以上次执行时间 settle_time 为基准计算下次执行时刻
                        if ($nextRun === null) {
                            $cur = (new SystemSettlement())->find($id);
                            $last = strtotime((string)($cur['settle_time'] ?? '')) ?: 0;
                            $nextRun = $last > 0 ? $last + $interval : 0;
                        }
                        // 未到执行时间直接返回（每秒触发，此处必须尽早 return，避免无谓开销）
                        if ($nextRun > 0 && $now < $nextRun) {
                            return;
                        }
                    }
                    //推送定时任务
                    $data = [
                        'code' => $code,
                        'time' => getdate($now)
                    ];
                    $res = queue('time')->send($data);
                    if($res) {
                        setErrLog('成功推送结算队列'.$code.'_'.$now);
                        //更新结算时间（精确到秒，供间隔类型计算下次执行时刻）
                        $this->updateSettleTime($id, date('Y-m-d H:i:s', $now));
                        //刷新下次执行时刻；同时避免任务耗时跨秒导致重复入队
                        $nextRun = $interval > 0 ? $now + $interval : null;
                    }
                    //setErrLog('定时任务执行');
                }, $code);
                $process_id = $result->getId(); //进程id
                setErrLog('新增进程'.$code.'_'.$process_id);
                return $this->updateSettleProcessId($id, $process_id);
            }
        }
        return false;
    }

    /**
     * 移除定时任务（按任务 code 匹配当前进程内已注册实例）
     * @param string $code /任务code（new Crontab 的第三个参数）
     * @return bool /true成功，false失败
     */
    public function removeCrontab($code)
    {
        if (!is_string($code) || $code === '') {
            return false;
        }
        foreach (Crontab::getAll() as $crontab) {
            if ($crontab->getName() === $code) {
                Crontab::remove($crontab);
            }
        }
        return true;
    }
}