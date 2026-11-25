<?php

namespace app\command;

use app\api\service\course\CourseOrderService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * 关闭超时未支付的课程订单（30 分钟未支付自动置为已关闭）
 *
 * 用法：
 *   php webman course:order-close
 *
 * 也可通过 system_settlement（code=course_order_close）定时触发。
 */
class CourseOrderClose extends Command
{
    protected static $defaultName = 'course:order-close';
    protected static $defaultDescription = '关闭超时未支付的课程订单';

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $closed = (new CourseOrderService())->closeExpired();
        $output->writeln('课程订单超时关闭完成，影响行数：' . $closed);
        return self::SUCCESS;
    }
}
