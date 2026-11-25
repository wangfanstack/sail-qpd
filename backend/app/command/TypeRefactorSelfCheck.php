<?php

namespace app\command;

use app\common\model\mall\MallOrder;
use app\common\model\mall\MallOrderGoods;
use app\common\service\mall\GiftOrderHelper;
use app\common\service\mall\VirtualCodeService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use think\facade\Db;

/**
 * 商品类型重构与礼包独立化 —— 回归自检（对应改造计划 §9 测试要点）
 *
 * 用法：php webman mall:type-refactor-check
 *
 * 覆盖：
 *  1) 数据结构（新列/新表/配置）
 *  2) 数据迁移结果（礼包商品、订单 is_gift/need_shipping 回填）
 *  3) GiftOrderHelper 垫片判定（新订单/历史 2/3/普通/虚拟）
 *  4) 兑换码服务（生成幂等 + 核销 + 重复核销拦截）
 *  5) 旧代码残留扫描（goods_type==1 发签到资格、in_array(goods_type,[2,3])）
 *  6) 礼包子明细与兑换码关联（一键同步后的子行）
 */
class TypeRefactorSelfCheck extends Command
{
    protected static $defaultName = 'mall:type-refactor-check';
    protected static $defaultDescription = '商品类型重构与礼包独立化回归自检（计划 §9）';

    private int $pass = 0;
    private int $fail = 0;
    private OutputInterface $out;

    protected function configure()
    {
        $this->addOption('order-goods', null, InputOption::VALUE_OPTIONAL, '诊断：调用后台 OrderService::getGoodsList(order_id) 并输出结果', '');
        $this->addOption('render-order-info', null, InputOption::VALUE_OPTIONAL, '诊断：渲染后台订单详情模板并输出异常', '');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->out = $output;

        // 诊断模式：渲染后台订单详情模板
        $renderId = (int)$input->getOption('render-order-info');
        if ($renderId > 0) {
            try {
                $svc = new \app\admin\service\mall\OrderService();
                $res = $svc->getInfo($renderId);
                $vars = [
                    'info' => $res['info'] ?? [],
                    'express' => $res['express'] ?? [],
                    'company' => $res['company'] ?? [],
                    'adminModuleName' => '/admin',
                    'thisController' => 'mall.order',
                    'thisAction' => 'info',
                    'function' => 'admin/mall.order/info',
                    'thisRequest' => 'admin/mall/order/info',
                    'thisControllerJsPath' => 'admin/js/mall/order.js',
                    'autoloadJs' => true,
                    'version' => '1',
                    'csrf_token' => '',
                ];
                $handler = config('view.handler');
                $html = $handler::render('mall/order/info', $vars);
                $output->writeln('render_ok len=' . strlen((string)$html));
                $pos = strpos((string)$html, 'giftVirtualCodesData');
                $output->writeln('has_virtual_codes_script=' . ($pos === false ? 'NO' : 'yes@' . $pos));
            } catch (\Throwable $e) {
                $output->writeln('RENDER_EXCEPTION: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            }
            return self::SUCCESS;
        }

        // 诊断模式：仅调用后台订单商品列表接口
        $diagOrderId = (int)$input->getOption('order-goods');
        if ($diagOrderId > 0) {
            try {
                $svc = new \app\admin\service\mall\OrderService();
                $infoRes = $svc->getInfo($diagOrderId);
                $infoData = $infoRes['info'] ?? [];
                $vcCount = 'MISSING';
                if (is_object($infoData) || is_array($infoData)) {
                    $vc = $infoData['virtual_codes'] ?? null;
                    $vcCount = is_array($vc) ? count($vc) : (is_null($vc) ? 'NULL' : gettype($vc));
                }
                $output->writeln('admin_getInfo: type=' . (is_object($infoData) ? get_class($infoData) : gettype($infoData))
                    . ' empty=' . (empty($infoData) ? 'YES' : 'no')
                    . ' virtual_codes=' . $vcCount
                    . ' order_sn=' . (string)(is_object($infoData) ? ($infoData['order_sn'] ?? '') : ($infoData['order_sn'] ?? '')));
                $resp = $svc->getGoodsList($diagOrderId);
                $data = $resp->getData() ?: [];
                $output->writeln('code=' . $resp->getCode() . ' msg=' . $resp->getMsg() . ' rows=' . (is_array($data) ? count($data) : -1));
                if (!empty($data[0])) {
                    $output->writeln('first_row_keys=' . implode(',', array_keys((array)$data[0])));
                    $output->writeln('first_row=' . json_encode($data[0], JSON_UNESCAPED_UNICODE));
                }
            } catch (\Throwable $e) {
                $output->writeln('EXCEPTION: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            }
            return self::SUCCESS;
        }

        $output->writeln('=== 商品类型重构回归自检开始 ===');

        $this->checkSchema();
        $this->checkConfig();
        $this->checkMigratedData();
        $this->checkGiftHelper();
        $this->checkVirtualCodeService();
        $this->checkChildRows();
        $this->checkOrderDetailService();
        $this->scanLegacyCode();

        $output->writeln(sprintf('=== 自检结束：通过 %d 项，失败 %d 项 ===', $this->pass, $this->fail));
        return $this->fail > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function assert(bool $ok, string $name, string $detail = ''): void
    {
        if ($ok) {
            $this->pass++;
            $this->out->writeln('  [PASS] ' . $name);
        } else {
            $this->fail++;
            $this->out->writeln('  [FAIL] ' . $name . ($detail ? ' -> ' . $detail : ''));
        }
    }

    private function hasColumn(string $table, string $column): bool
    {
        $row = Db::query(
            'SELECT COUNT(*) c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        );
        return (int)($row[0]['c'] ?? 0) > 0;
    }

    private function hasTable(string $table): bool
    {
        $row = Db::query(
            'SELECT COUNT(*) c FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table]
        );
        return (int)($row[0]['c'] ?? 0) > 0;
    }

    private function checkSchema(): void
    {
        $this->out->writeln('1) 数据结构');
        foreach ([
            ['mall_goods', 'is_gift'],
            ['mall_order', 'is_gift'],
            ['mall_order', 'gift_id'],
            ['mall_order', 'need_shipping'],
            ['mall_order_goods', 'combo_id'],
            ['mall_order_goods', 'is_virtual'],
            ['mall_goods_combo', 'sku_id'],
            ['mall_goods_combo', 'sort'],
        ] as [$t, $c]) {
            $this->assert($this->hasColumn($t, $c), "字段 {$t}.{$c} 存在");
        }
        foreach (['mall_goods_combo', 'mall_order_virtual_code'] as $t) {
            $this->assert($this->hasTable($t), "数据表 {$t} 存在");
        }
    }

    private function checkConfig(): void
    {
        $this->out->writeln('2) 参数配置');
        $rows = Db::name('system_config_array')->whereIn('field', ['goods_type', 'virtual_code_rule', 'virtual_code_redeem'])->column('value', 'field');
        $this->assert(isset($rows['goods_type']), 'goods_type 配置存在');
        $gt = json_decode((string)($rows['goods_type'] ?? ''), true) ?: [];
        $gtKeys = array_map('strval', array_keys($gt));
        $this->assert($gtKeys === ['0', '1'], 'goods_type 已收敛为 {0,1}', json_encode($gt, JSON_UNESCAPED_UNICODE));
        $this->assert(isset($rows['virtual_code_rule']), 'virtual_code_rule 配置存在');
        $this->assert(isset($rows['virtual_code_redeem']), 'virtual_code_redeem 配置存在');
    }

    private function checkMigratedData(): void
    {
        $this->out->writeln('3) 数据迁移结果');
        $legacyGoods = (int)Db::name('mall_goods')->whereIn('type', [2, 3])->count('id');
        $this->assert($legacyGoods === 0, '已无 type=2/3 存量礼包商品', '剩余 ' . $legacyGoods);
        $giftGoods = (int)Db::name('mall_goods')->where('is_gift', 1)->count('id');
        $this->assert($giftGoods > 0, '存在 is_gift=1 的礼包商品', '数量 ' . $giftGoods);

        // 历史订单：goods_type=2/3 必须 is_gift=1；need_shipping 2->1 / 3->0
        $mismatch = (int)Db::name('mall_order')->whereIn('goods_type', [2, 3])->where('is_gift', 0)->count('id');
        $this->assert($mismatch === 0, '历史礼包订单 is_gift 已回填为 1', '未回填 ' . $mismatch);
        $badShip = (int)Db::name('mall_order')->where('goods_type', 2)->where('need_shipping', 0)->count('id');
        $this->assert($badShip === 0, '历史商品礼包订单 need_shipping=1', '异常 ' . $badShip);
        $badShip3 = (int)Db::name('mall_order')->where('goods_type', 3)->where('need_shipping', 1)->count('id');
        $this->assert($badShip3 === 0, '历史算力礼包订单 need_shipping=0', '异常 ' . $badShip3);
    }

    private function checkGiftHelper(): void
    {
        $this->out->writeln('4) 礼包判定垫片');
        $this->assert(GiftOrderHelper::isGiftOrder(['is_gift' => 1, 'goods_type' => 0]), '新礼包订单(is_gift=1,type=0) 判定为礼包');
        $this->assert(GiftOrderHelper::isGiftOrder(['is_gift' => 0, 'goods_type' => 2]), '历史商品礼包(goods_type=2) 判定为礼包');
        $this->assert(GiftOrderHelper::isGiftOrder(['is_gift' => 0, 'goods_type' => 3]), '历史算力礼包(goods_type=3) 判定为礼包');
        $this->assert(!GiftOrderHelper::isGiftOrder(['is_gift' => 0, 'goods_type' => 0]), '普通订单不判定为礼包');
        $this->assert(!GiftOrderHelper::isGiftOrder(['is_gift' => 0, 'goods_type' => 1]), '虚拟订单不判定为礼包');
        $this->assert(!GiftOrderHelper::needShipping(['need_shipping' => 0, 'goods_type' => 3]), 'need_shipping=0 表示免物流');
        $this->assert(GiftOrderHelper::needShipping(['need_shipping' => 1, 'goods_type' => 2]), 'need_shipping=1 表示需物流');
        $this->assert(!GiftOrderHelper::needShipping(['goods_type' => 3]), '历史算力礼包无字段时推断免物流');
        $this->assert(GiftOrderHelper::needShipping(['goods_type' => 0]), '历史普通订单无字段时推断需物流');
        $this->assert(GiftOrderHelper::isVirtualGoods(['type' => 1]), 'type=1 判定为虚拟商品');
    }

    private function checkVirtualCodeService(): void
    {
        $this->out->writeln('5) 兑换码服务（生成幂等 + 核销）');
        // 取一个存在父行的礼包订单作为测试载体
        $order = (new MallOrder())->whereIn('goods_type', [2, 3])->whereNull('del_time')->order('id', 'asc')->find();
        if (empty($order)) {
            $this->assert(false, '找到测试用礼包订单', '无礼包订单');
            return;
        }
        $orderId = (int)$order['id'];
        $parent = (new MallOrderGoods())->where('order_id', $orderId)->where('combo_id', 0)->whereNull('del_time')->find();
        if (empty($parent)) {
            $this->assert(false, '找到订单父行', 'order_id=' . $orderId);
            return;
        }
        $ogId = (int)$parent['id'];
        $payload = [[
            'order_goods_id' => $ogId,
            'goods_id' => (int)$parent['goods_id'],
            'goods_name' => '自检用虚拟子项',
        ]];
        $created = VirtualCodeService::generateForOrder($orderId, (string)$order['order_sn'], $payload);
        $this->assert($created === 1, '首次生成兑换码 1 个', '实际 ' . $created);
        $created2 = VirtualCodeService::generateForOrder($orderId, (string)$order['order_sn'], $payload);
        $this->assert($created2 === 0, '重复调用幂等（不再生成）', '实际 ' . $created2);

        $list = VirtualCodeService::listByOrderId($orderId);
        $this->assert(!empty($list), '订单兑换码列表可查询');
        $code = (string)($list[0]['code'] ?? '');
        $this->assert($code !== '', '兑换码内容非空');

        $r1 = VirtualCodeService::redeem($code, 0);
        $this->assert($r1['ok'] === true, '首次核销成功', (string)$r1['msg']);
        $r2 = VirtualCodeService::redeem($code, 0);
        $this->assert($r2['ok'] === false, '重复核销被拦截', (string)$r2['msg']);
        $r3 = VirtualCodeService::redeem('NOT_EXIST_CODE_0000', 0);
        $this->assert($r3['ok'] === false, '不存在兑换码被拦截', (string)$r3['msg']);

        // 清理自检数据
        Db::name('mall_order_virtual_code')->where('order_id', $orderId)->where('order_goods_id', $ogId)->delete();
        $after = VirtualCodeService::listByOrderId($orderId);
        $this->assert(empty($after), '自检数据已清理');
    }

    private function checkChildRows(): void
    {
        $this->out->writeln('6) 礼包子明细');
        $childRows = (int)Db::name('mall_order_goods')->where('combo_id', '>', 0)->whereNull('del_time')->count('id');
        $this->assert($childRows > 0, '存在礼包子明细行（一键同步补录）', '子行数 ' . $childRows);
        $badChild = (int)Db::name('mall_order_goods')->where('combo_id', '>', 0)->whereNull('del_time')
            ->where('total', '<>', 0)->count('id');
        $this->assert($badChild === 0, '子明细行金额不计入订单（total=0）', '异常 ' . $badChild);
        $comboRows = (int)Db::name('mall_goods_combo')->whereNull('del_time')->count('id');
        $this->assert($comboRows > 0, '存在礼包组合配置', '配置行 ' . $comboRows);
    }

    /**
     * 订单详情服务冒烟：直接调用静态方法 getOrderInfo，防止"静态方法内使用 $this"这类致命错误
     * （该缺陷曾导致 /api/mall/order/info 500）
     */
    private function checkOrderDetailService(): void
    {
        $this->out->writeln('7) 订单详情服务冒烟');
        $order = (new MallOrder())->whereNull('del_time')->order('id', 'desc')->find();
        if (empty($order)) {
            $this->assert(false, '找到测试订单', '无订单数据');
            return;
        }
        try {
            $resp = \app\api\service\mall\OrderService::getOrderInfo((int)$order['uid'], (int)$order['id']);
            $this->assert($resp->getCode() === 0, '订单详情接口返回成功(code=0)', 'code=' . $resp->getCode() . ' msg=' . $resp->getMsg());
            if ($resp->getCode() === 0) {
                $data = $resp->getData() ?: [];
                $this->assert(array_key_exists('order_goods', $data), '订单详情包含子明细', '');
                $this->assert(array_key_exists('virtual_codes', $data), '订单详情包含兑换码汇总 virtual_codes', '');
                $this->assert(array_key_exists('need_shipping', $data) || array_key_exists('is_gift', $data), '订单详情包含礼包/物流标识', '');
                // 防回归：子行不再冗余礼包主图 gift_image（礼包主图即父行 goods_image）
                $hasGiftImage = false;
                foreach (($data['order_goods'] ?? []) as $row) {
                    if (array_key_exists('gift_image', (array)$row)) {
                        $hasGiftImage = true;
                        break;
                    }
                }
                $this->assert(!$hasGiftImage, '子行不再输出冗余 gift_image', '存在 gift_image 字段');
            }
        } catch (\Throwable $e) {
            $this->assert(false, '订单详情接口无异常', $e->getMessage());
        }
    }

    private function scanLegacyCode(): void
    {
        $this->out->writeln('8) 旧代码残留扫描');
        $root = base_path();
        $hits = [];
        // 白名单：垫片自身与自检命令（内含扫描特征串），不计为残留；
        // 业务代码中与 is_gift 并列的 `|| in_array(goods_type,[2,3])` 属历史兼容兜底，由人工复核
        $whitelist = [
            'app/common/service/mall/GiftOrderHelper.php',
            'app/command/TypeRefactorSelfCheck.php',
        ];
        $dirs = [$root . '/app'];
        foreach ($dirs as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $rel = str_replace($root . '/', '', $file->getPathname());
                if ($file->isFile() && $file->getExtension() === 'php' && !in_array($rel, $whitelist, true)) {
                    $lines = file($file->getPathname());
                    $total = count($lines);
                    foreach ($lines as $i => $line) {
                        // 礼包判定残留：in_array((int)$xxx['goods_type'], [2, 3]
                        if (preg_match('/in_array\(\(int\)\(?\$?\w+((\[\'goods_type\'\])|(\[\"goods_type\"\]))[^,]*,\s*\[2,\s*3\]/i', $line)) {
                            // 同一语句（本行及后续2行）出现 is_gift，视为「新标识 + 历史兜底」的兼容写法，不计残留
                            $ctx = implode('', array_slice($lines, $i, 3));
                            $ctxPrev = implode('', array_slice($lines, max(0, $i - 2), 3));
                            if (!str_contains($ctx, 'is_gift') && !str_contains($ctxPrev, 'is_gift')) {
                                $hits[] = $rel . ':' . ($i + 1) . ' (礼包判定残留)';
                            }
                        }
                    }
                    $content = implode('', $lines);
                    // 签到资格发放残留（支付业务）
                    if (str_contains($content, 'SignQualificationService')
                        && str_contains($content, 'class ShopBusiness')) {
                        $hits[] = str_replace($root . '/', '', $file->getPathname()) . ' (签到资格发放残留)';
                    }
                }
            }
        }
        $this->assert(empty($hits), '无礼包判定/签到旧代码残留', implode('; ', $hits));
    }
}
