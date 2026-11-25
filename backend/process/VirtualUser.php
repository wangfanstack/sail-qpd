<?php

namespace process;

use app\common\service\VirtualUserService;
use support\Log;
use Workerman\Timer;

/**
 * 虚拟用户自动注册进程
 *
 * 单 worker 常驻进程，按当前时间区间 + 后台可配置的人数区间，
 * 以随机间隔自动注册虚拟用户并写入注册缓存。
 *
 * 时间区间：0-8 / 8-10 / 10-22 / 22-24
 * 每个区间开始时规划一个目标人数（区间内的随机值），
 * 根据"剩余人数 / 剩余时长"推算随机下次间隔，注册一人后再次调度。
 */
class VirtualUser
{
    /** @var VirtualUserService */
    private $service;

    /** 当前时段标识 */
    private $bandKey = '';
    /** 当前时段目标人数 */
    private $bandTarget = 0;
    /** 当前时段已注册人数 */
    private $bandRegistered = 0;

    public function onWorkerStart()
    {
        $this->service = new VirtualUserService();
        // 启动后短暂延迟再开始，避免进程刚启动时集中注册
        $this->scheduleNext(3);
        Log::info('虚拟用户自动注册进程已启动');
    }

    /**
     * 以一次性定时器调度下一次 tick（实现随机间隔）
     * @param int $delay 秒
     * @return void
     */
    private function scheduleNext(int $delay)
    {
        $delay = max(1, (int)$delay);
        Timer::add($delay, [$this, 'tick'], [], false);
    }

    /**
     * 定时器回调：注册一个虚拟用户并调度下一次
     * @return void
     */
    public function tick()
    {
        try {
            $hour = (int)date('H');
            $bandKey = $this->service->getBandKey($hour);

            // 时段切换，重新规划目标人数
            if ($bandKey !== $this->bandKey) {
                $this->bandKey = $bandKey;
                [$min, $max] = $this->service->getBandRange($hour);
                $this->bandTarget = rand($min, $max);
                $this->bandRegistered = 0;
                Log::info("虚拟用户时段[{$bandKey}] 规划人数：{$this->bandTarget}（区间 {$min}-{$max}）");
            }

            if ($this->bandRegistered < $this->bandTarget) {
                $ok = $this->service->generateOne();
                if ($ok) {
                    $this->bandRegistered++;
                }
                $nextDelay = $this->computeDelay($hour);
            } else {
                // 本时段目标已达成，等待时段切换后重新规划
                $nextDelay = 60;
            }

            $this->scheduleNext($nextDelay);
        } catch (\Throwable $e) {
            Log::error('虚拟用户注册异常：' . $e->getMessage());
            // 异常后稍作重试，避免进程停滞
            $this->scheduleNext(30);
        }
    }

    /**
     * 计算下一次注册的随机间隔（秒）
     *
     * 采用指数分布（近似泊松到达过程）抽取下一次间隔：
     * - 平均间隔 = 剩余时长 / 剩余人数，随进度自适应；
     * - 但单次抽取的离散度极大：可能几秒连发，也可能出现接近 2 小时的静默，
     *   呈现“突发 + 平静”交替的类真实注册形态，避免被人为识别出固定节奏。
     * - 区间限制 [3, 7200]（几秒 ~ 2 小时）。
     *
     * @param int $hour
     * @return int
     */
    private function computeDelay(int $hour): int
    {
        $minDelay = 3;   // 最小：几秒
        $maxDelay = 7200; // 最大：2 小时
        $remainSec = max(1, $this->service->getBandEndTime($hour) - time());
        $remainCount = max(1, $this->bandTarget - $this->bandRegistered);
        $mean = $remainSec / $remainCount;

        // 指数分布随机数：u ∈ (0,1]，避免 log(0) 除零
        $u = mt_rand(1, 1000000) / 1000000;
        $delay = (int)round(-$mean * log(1 - $u));

        $delay = max($minDelay, min($delay, $maxDelay));
        // 时段临近结束时不让单次间隔跨过时段边界（剩 3 秒内例外，交由下一时段重新规划）
        if ($remainSec > $minDelay) {
            $delay = min($delay, $remainSec);
        }
        return max(1, $delay);
    }
}
