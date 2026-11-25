<?php
// 临时验证脚本：对比带/不带时间范围的结果
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../support/bootstrap.php';

use app\admin\service\StatsService;

echo "=== 不带时间范围（全量）===\n";
$all = (new StatsService(null, null))->dashboard();
echo "member.new_add=" . $all['member']['new_add'] . "\n";
echo "order.gift.amount=" . $all['order']['gift']['amount'] . " count=" . $all['order']['gift']['count'] . "\n";
echo "order.normal.amount=" . $all['order']['normal']['amount'] . "\n";
echo "channel.total=" . $all['channel']['total'] . "\n";
echo "bonus.total=" . $all['bonus']['total'] . "\n";
echo "balance.withdrawn=" . $all['balance']['withdrawn'] . " fee=" . $all['balance']['fee_total'] . "\n";

echo "\n=== 带时间范围（2020 全年，应明显不同或更小）===\n";
$ranged = (new StatsService(1577808000000, 1609430400000))->dashboard();
echo "member.new_add=" . $ranged['member']['new_add'] . "\n";
echo "order.gift.amount=" . $ranged['order']['gift']['amount'] . " count=" . $ranged['order']['gift']['count'] . "\n";
echo "order.normal.amount=" . $ranged['order']['normal']['amount'] . "\n";
echo "channel.total=" . $ranged['channel']['total'] . "\n";
echo "bonus.total=" . $ranged['bonus']['total'] . "\n";
echo "balance.withdrawn=" . $ranged['balance']['withdrawn'] . " fee=" . $ranged['balance']['fee_total'] . "\n";
