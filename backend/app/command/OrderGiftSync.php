<?php

namespace app\command;

use app\admin\service\mall\OrderService;
use app\common\model\mall\MallOrder;
use app\common\model\mall\MallOrderGoods;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * 礼包订单一键同步（补全历史订单子明细 + 补发虚拟子项兑换码，幂等）
 *
 * 用法：
 *   php webman mall:order-gift-sync --order-id=123,456     # 指定订单
 *   php webman mall:order-gift-sync --gift-id=62           # 该礼包的全部订单（新订单 gift_id + 历史父行 goods_id）
 *   php webman mall:order-gift-sync --all                  # 全部礼包订单（含历史 goods_type 2/3）
 *   php webman mall:order-gift-sync --all --dry-run        # 仅预览，不执行变更
 */
class OrderGiftSync extends Command
{
    protected static $defaultName = 'mall:order-gift-sync';
    protected static $defaultDescription = '礼包订单一键同步：补全子明细 + 补发虚拟子项兑换码（幂等）';

    protected function configure()
    {
        $this->addOption('order-id', null, InputOption::VALUE_OPTIONAL, '订单ID，多个用逗号分隔', '');
        $this->addOption('gift-id', null, InputOption::VALUE_OPTIONAL, '礼包商品ID：同步购买了该礼包的全部礼包订单', '0');
        $this->addOption('all', null, InputOption::VALUE_NONE, '同步全部礼包订单（含历史 goods_type 2/3）');
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, '仅预览待同步订单，不执行任何变更');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $orderIds = array_values(array_filter(array_map('intval', explode(',', (string)$input->getOption('order-id')))));
        $giftId = (int)$input->getOption('gift-id');
        $all = (bool)$input->getOption('all');
        $dryRun = (bool)$input->getOption('dry-run');

        if (empty($orderIds) && $giftId <= 0 && !$all) {
            $output->writeln('请指定 --order-id / --gift-id / --all 之一');
            return self::FAILURE;
        }

        if (empty($orderIds)) {
            if ($giftId > 0) {
                // 新订单：gift_id 精确匹配；历史订单：按父行（combo_id=0）商品ID匹配
                $byGiftField = (new MallOrder())->where('gift_id', $giftId)->whereNull('del_time')->column('id');
                $byParentRow = (new MallOrderGoods())->where('goods_id', $giftId)
                    ->where('combo_id', 0)
                    ->whereNull('del_time')
                    ->column('order_id');
                $orderIds = array_merge($byGiftField ?: [], $byParentRow ?: []);
            } else {
                $orderIds = (new MallOrder())->where(function ($query) {
                    $query->where('is_gift', 1)->whereOr('goods_type', 'in', [2, 3]);
                })->whereNull('del_time')->column('id');
            }
            $orderIds = array_values(array_unique(array_filter(array_map('intval', $orderIds ?: []))));
        }

        if (empty($orderIds)) {
            $output->writeln('无待同步订单');
            return self::SUCCESS;
        }

        $output->writeln('待同步订单数：' . count($orderIds));
        if ($dryRun) {
            $output->writeln('（dry-run 预览模式，不执行变更）订单ID：' . implode(',', array_slice($orderIds, 0, 50)) . (count($orderIds) > 50 ? ' ...' : ''));
            return self::SUCCESS;
        }

        $res = (new OrderService())->syncOrderGift($orderIds);
        $data = $res->getData() ?: [];
        $output->writeln(sprintf(
            '同步完成：补子明细订单 %d 个 / 子明细行 %d 行 / 补发兑换码 %d 个 / 跳过 %d 个；msg=%s',
            (int)($data['backfilled_orders'] ?? 0),
            (int)($data['backfilled_lines'] ?? 0),
            (int)($data['issued_codes'] ?? 0),
            (int)($data['skipped'] ?? 0),
            (string)$res->getMsg()
        ));
        return $res->isFail() ? self::FAILURE : self::SUCCESS;
    }
}
