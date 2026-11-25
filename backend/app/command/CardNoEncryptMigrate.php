<?php
/**
 * users.card_no 存量明文加密迁移（上线前置）
 *
 * 依据：docs/分销协议e签宝接入方案-v3.2.md §14.4
 *
 * 用法：
 *   # 1) 预演（不写入，只统计命中数）
 *   php webman card:encrypt-migrate --dry-run
 *
 *   # 2) 正式迁移（分批，可断点续跑）
 *   php webman card:encrypt-migrate --limit=500
 *   php webman card:encrypt-migrate --limit=500 --start-id=12345
 *
 *   # 3) 校验（全部记录均应以 v1: 开头，且可解密还原）
 *   php webman card:encrypt-migrate --verify
 *
 * 安全约定：
 *  - **日志只输出 uid 计数，绝不输出身份证号**（含明文与密文）；
 *  - 执行前请先备份 `users.card_no` 列；
 *  - 加密失败（如 CRYPTO_KEY 缺失）时**直接终止**，不做任何明文回写。
 */

namespace app\command;

use app\common\model\Users;
use app\common\service\CryptoService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class CardNoEncryptMigrate extends Command
{
    protected static $defaultName = 'card:encrypt-migrate';
    protected static $defaultDescription = 'users.card_no 存量明文加密迁移（AES-256-GCM）';

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, '仅统计命中数，不写入')
            ->addOption('verify', null, InputOption::VALUE_NONE, '校验：统计未加密记录数并抽样解密')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, '单批处理条数', '500')
            ->addOption('start-id', null, InputOption::VALUE_REQUIRED, '断点续跑起始 ID（不含）', '0');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $dryRun = (bool)$input->getOption('dry-run');
        $verify = (bool)$input->getOption('verify');
        $limit = max(1, (int)$input->getOption('limit'));
        $startId = max(0, (int)$input->getOption('start-id'));

        // 先确认密钥可用（缺失时立即终止，避免迁移半途失败）
        try {
            CryptoService::encrypt('000000000000000000');
        } catch (\Throwable $e) {
            $output->writeln('<error>加密密钥不可用，迁移终止：' . $e->getMessage() . '</error>');
            return self::FAILURE;
        }

        if ($verify) {
            return $this->verify($output);
        }

        $query = fn() => (new Users())->whereNotNull('card_no')
            ->where('card_no', '<>', '')
            ->where('card_no', 'not like', 'v1:%')
            ->where('id', '>', $startId);

        $total = (int)$query()->count();
        $output->writeln('待迁移记录数（不含已加密）：' . $total . '（起始 ID > ' . $startId . '）');

        if ($dryRun) {
            $sample = $query()->field('id')->order('id', 'asc')->limit(10)->column('id');
            $output->writeln('<info>dry-run：未写入任何数据</info>，样本 uid：' . implode(',', array_map('intval', $sample)));
            return self::SUCCESS;
        }
        if ($total === 0) {
            $output->writeln('<info>无待迁移数据</info>');
            return self::SUCCESS;
        }

        $rows = $query()->field('id,card_no')->order('id', 'asc')->limit($limit)->select()->toArray();
        $ok = 0;
        $fail = 0;
        $lastId = $startId;

        foreach ($rows as $row) {
            $uid = (int)$row['id'];
            $lastId = $uid;
            $plain = trim((string)$row['card_no']);
            if ($plain === '') {
                continue;
            }
            try {
                $cipher = CryptoService::encrypt($plain);
                (new Users())->where('id', $uid)->save(['card_no' => $cipher]);
                $ok++;
            } catch (\Throwable $e) {
                $fail++;
                // 只记 uid，不记号码
                $output->writeln('<error>uid=' . $uid . ' 加密失败：' . $e->getMessage() . '</error>');
            }
        }

        $output->writeln('<info>本批完成</info>：成功 ' . $ok . ' 条，失败 ' . $fail . ' 条，最后处理的 uid=' . $lastId);
        if ($ok > 0 && $total > count($rows)) {
            $output->writeln('如需继续，请执行：php webman card:encrypt-migrate --limit=' . $limit . ' --start-id=' . $lastId);
        }
        return $fail > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * 校验：统计未加密记录数，并抽样解密验证
     */
    private function verify(OutputInterface $output): int
    {
        $remaining = (int)(new Users())->whereNotNull('card_no')
            ->where('card_no', '<>', '')
            ->where('card_no', 'not like', 'v1:%')
            ->count();
        $output->writeln('未加密记录数：' . $remaining);

        $sample = (new Users())->whereNotNull('card_no')
            ->where('card_no', 'like', 'v1:%')
            ->field('id,card_no')
            ->order('id', 'desc')
            ->limit(20)
            ->select()
            ->toArray();

        $decryptOk = 0;
        foreach ($sample as $row) {
            try {
                $plain = CryptoService::decrypt((string)$row['card_no']);
                if ($plain !== '') {
                    $decryptOk++;
                }
            } catch (\Throwable $e) {
                $output->writeln('<error>uid=' . (int)$row['id'] . ' 解密失败</error>');
            }
        }
        $output->writeln('抽样解密：' . $decryptOk . '/' . count($sample) . ' 成功');

        if ($remaining === 0 && $decryptOk === count($sample)) {
            $output->writeln('<info>校验通过</info>');
            return self::SUCCESS;
        }
        $output->writeln('<error>校验未通过，请检查</error>');
        return self::FAILURE;
    }
}
