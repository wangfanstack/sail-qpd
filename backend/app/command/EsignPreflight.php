<?php
/**
 * 电子签署部署自检（上线 / 发布后必跑）
 *
 * 解决的问题：**"代码没传全" 这类故障在运行时表现为五花八门的报错**，
 * 例如缺 `app/api/service/distributor/DistributorSignService.php` 时
 * PHP-DI 会抛：
 *
 *   DI\Definition\Exception\InvalidAttribute: #[Inject] found on property
 *   ...::service but unable to guess what to inject, the type of the property
 *   does not look like a valid class or interface name
 *
 * 报错指向"注入类型不像有效类名"，很容易被误判成注解写错或 DI 配置问题，
 * 实际原因只是**那个类在服务器上不存在**（未上传 / 上传为空 / 上传成旧版本）。
 *
 * 本命令做四类检查：
 *   ① 文件清单：新增文件是否存在且**非空**，命名空间/类名是否与磁盘路径一致
 *      （Linux 大小写敏感，macOS 开发机上不会暴露的问题在这里能查出）；
 *   ② 版本哨兵：被修改的既有文件是否**含新版特征串** —— 光有文件不代表上传成功，
 *      比对哨兵才能区分「传了新版」与「还是旧版」；
 *   ③ 类可加载性：逐个 `class_exists`，绕开 autoload 盲区；
 *   ④ DI 属性审计：扫描全仓控制器的 `#[Inject]` 属性，校验其类型可加载
 *      —— 直接对应本次故障，可在部署前拦住。
 *
 * 用法：
 *   php webman esign:preflight          # 全部检查
 *   php webman esign:preflight --di     # 只做 DI 属性审计（排查本类报错最快）
 */
namespace app\command;

use app\common\service\esign\EsignClient;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class EsignPreflight extends Command
{
    protected static $defaultName = 'esign:preflight';
    protected static $defaultDescription = '电子签署部署自检（文件完整性 / 版本哨兵 / 类加载 / #[Inject] 类型审计）';

    /**
     * 本功能**新增**的文件（必须存在且非空）
     */
    private const NEW_FILES = [
        'app/common/service/esign/EsignClient.php',
        'app/common/service/esign/EsignService.php',
        'app/common/service/esign/EsignProvider.php',
        'app/common/service/esign/EsignReconcileService.php',
        'app/common/model/esign/EsignSignFlow.php',
        'app/common/model/esign/EsignNotifyLog.php',
        'app/common/service/distributor/AgreementGateService.php',
        'app/common/service/distributor/ZeroDistributorService.php',
        'app/common/lock/DistributorSignLock.php',
        'app/api/service/distributor/DistributorSignService.php',
        'app/api/controller/distributor/DistributorSignController.php',
        'app/api/controller/esign/EsignNotifyController.php',
        'app/api/route/esign.php',
        'app/queue/redis/fast/EsignFileArchive.php',
        'app/admin/service/esign/EsignSignFlowService.php',
        'app/admin/controller/esign/EsignSignFlowController.php',
        'app/admin/route/esign.php',
        'app/command/CardNoEncryptMigrate.php',
        'app/command/EsignPing.php',
        'app/command/EsignSignDemo.php',
        'config/esign.php',
        'config/crypto.php',
    ];

    /**
     * 本功能**修改**的既有文件 → [相对路径 => 新版特征串]
     *
     * 特征串必须**只存在于新版**：文件存在但内容仍是旧版时，这里会报出来。
     */
    private const MODIFIED_FILES = [
        'app/api/route/distributor.php'                        => 'sign/create',
        'app/api/controller/distributor/DistributorController.php' => '请升级至最新版本',
        'app/api/service/distributor/DistributorService.php'   => 'markSigned',
        'app/common/model/user/UserDistributor.php'            => 'AgreementGateService',
        'app/queue/redis/fast/TimeQueue.php'                   => 'esign_reconcile',
        'app/queue/redis/bonus/CheckBonus.php'                 => 'ZeroDistributorService',
    ];

    /** 需可加载的关键类（含接口） */
    private const CLASSES = [
        'app\common\service\esign\EsignClient',
        'app\common\service\esign\EsignService',
        'app\common\service\esign\EsignProvider',
        'app\common\service\esign\EsignReconcileService',
        'app\common\model\esign\EsignSignFlow',
        'app\common\model\esign\EsignNotifyLog',
        'app\common\service\distributor\AgreementGateService',
        'app\common\service\distributor\ZeroDistributorService',
        'app\common\lock\DistributorSignLock',
        'app\api\service\distributor\DistributorSignService',
        'app\api\controller\distributor\DistributorSignController',
        'app\api\controller\esign\EsignNotifyController',
        'app\queue\redis\fast\EsignFileArchive',
        'app\admin\service\esign\EsignSignFlowService',
        'app\admin\controller\esign\EsignSignFlowController',
        'app\common\service\CryptoService',
    ];

    /** 控制器目录（DI 属性审计范围） */
    private const CONTROLLER_DIRS = ['app/api/controller', 'app/admin/controller'];

    private int $failed = 0;

    protected function configure(): void
    {
        $this->addOption('di', null, InputOption::VALUE_NONE, '只做 #[Inject] 属性类型审计');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $root = base_path();
        $diOnly = (bool)$input->getOption('di');

        $output->writeln('<info>电子签署部署自检</info>　部署根目录：' . $root);
        $this->dumpEnvironmentPolicy($output);

        if (!$diOnly) {
            $output->writeln('');
            $output->writeln('<comment>[1/4] 新增文件完整性</comment>');
            $this->checkNewFiles($root, $output);

            $output->writeln('');
            $output->writeln('<comment>[2/4] 既有文件版本哨兵</comment>');
            $this->checkModifiedFiles($root, $output);

            $output->writeln('');
            $output->writeln('<comment>[3/4] 类可加载性</comment>');
            $this->checkClasses($output);
        }

        $output->writeln('');
        $output->writeln('<comment>' . ($diOnly ? '[1/1]' : '[4/4]') . ' DI 属性审计（全仓控制器 #[Inject]）</comment>');
        $this->checkInjectAttributes($root, $output);

        $output->writeln('');
        if ($this->failed === 0) {
            $output->writeln('<info>全部通过：代码已完整上传且可加载。</info>');
            $output->writeln('提示：webman 为常驻进程，上传后需 <comment>php start.php restart -d</comment> 才生效。');
            return self::SUCCESS;
        }

        $output->writeln('<error>发现 ' . $this->failed . ' 处问题，见上方 ✗ 项。</error>');
        $output->writeln('若为文件缺失 / 哨兵未命中 → 对应文件**未正常上传**，重新上传该文件后重启进程。');
        return self::FAILURE;
    }

    /**
     * 打印「环境 + 用户放行策略」
     *
     * 部署自检必须第一眼看到**这个实例会放行谁** ——
     * `ESIGN_SANDBOX_ALLOW_ALL=true` 时任何用户都能发起签署且**真实写入业务表**，
     * 若实例与生产共用库会造成不可逆的数据污染，必须在输出里显著告警。
     */
    private function dumpEnvironmentPolicy(OutputInterface $output): void
    {
        try {
            $env = \app\common\service\esign\EsignClient::env();
        } catch (\Throwable $e) {
            $output->writeln('  运行环境：<error>读取失败（' . $e->getMessage() . '）</error>');
            return;
        }

        if ($env === 'prod') {
            $output->writeln('  运行环境：<info>prod</info>　用户放行：全量（生产正常行为）');
            return;
        }

        if (\app\common\service\esign\EsignClient::sandboxAllowAll()) {
            $output->writeln('  运行环境：<comment>sandbox</comment>　用户放行：'
                . '<error>全部用户（ESIGN_SANDBOX_ALLOW_ALL=true）</error>');
            $output->writeln('  <error>⚠️ 任何用户都可发起签署，且签署结果会**真实写入业务表**'
                . '（user_distributor / users.true_name,card_no）。</error>');
            $output->writeln('  <error>   请确认本实例数据库不与生产共用；否则立即关闭该开关。</error>');
            return;
        }

        $uids = \app\common\service\esign\EsignClient::sandboxTestUids();
        $output->writeln('  运行环境：<comment>sandbox</comment>　用户放行：白名单 '
            . (empty($uids) ? '<error>(空)</error>' : '<info>' . implode(',', $uids) . '</info>'));
    }

    /**
     * ① 新增文件：存在 + 非空 + 命名空间与磁盘路径一致
     */
    private function checkNewFiles(string $root, OutputInterface $output): void
    {
        foreach (self::NEW_FILES as $rel) {
            $abs = $root . '/' . $rel;
            if (!is_file($abs)) {
                $this->fail($output, '缺少文件', $rel);
                continue;
            }
            if (filesize($abs) === 0) {
                $this->fail($output, '文件为空（上传中断或被截断）', $rel);
                continue;
            }

            $src = (string)file_get_contents($abs);
            // 命名空间必须与磁盘路径一致：Linux 大小写敏感，路径错了类就加载不到
            preg_match('/^namespace\s+([^;]+);/m', $src, $m);
            $ns = trim($m[1] ?? '');
            $expect = str_replace('/', '\\', dirname($rel));
            if ($ns !== '' && $ns !== $expect) {
                $this->fail($output, '命名空间「' . $ns . '」与路径「' . $expect . '」不一致', $rel);
                continue;
            }
            $output->writeln('  <info>✓</info> ' . $rel);
        }
    }

    /**
     * ② 既有文件：必须含新版特征串（区分"传了新版"与"还是旧版"）
     */
    private function checkModifiedFiles(string $root, OutputInterface $output): void
    {
        foreach (self::MODIFIED_FILES as $rel => $sentinel) {
            $abs = $root . '/' . $rel;
            if (!is_file($abs)) {
                $this->fail($output, '缺少文件（本次应更新该文件）', $rel);
                continue;
            }
            if (!str_contains((string)file_get_contents($abs), $sentinel)) {
                $this->fail($output, '仍是旧版本（未找到新版特征串「' . $sentinel . '」）', $rel);
                continue;
            }
            $output->writeln('  <info>✓</info> ' . $rel . '　[哨兵「' . $sentinel . '」命中]');
        }
    }

    /**
     * ③ 类可加载性
     */
    private function checkClasses(OutputInterface $output): void
    {
        $this->autoloadDiagnostics($output);

        foreach (self::CLASSES as $fqcn) {
            if (class_exists($fqcn) || interface_exists($fqcn)) {
                $output->writeln('  <info>✓</info> ' . $fqcn);
            } else {
                $this->fail($output, '类无法加载（文件缺失 / 命名空间不符 / 上传不完整 / classmap 未刷新）', $fqcn);
            }
        }
    }

    /**
     * autoload 模式诊断：区分「文件没传」与「文件传了但 autoload 不认」
     *
     * `composer install --classmap-authoritative`（或配置里 `classmap-authoritative: true`）
     * 会**关闭 PSR-4 兜底查找**：新增文件即使已上传，只要没重新 `dump-autoload`
     * 就永远加载不到 —— 表现与「文件缺失」完全一样，但修复动作完全不同。
     */
    private function autoloadDiagnostics(OutputInterface $output): void
    {
        if (!method_exists(\Composer\Autoload\ClassLoader::class, 'getRegisteredLoaders')) {
            $output->writeln('  （当前 Composer 版本不支持 autoload 模式探测，已跳过）');
            return;
        }

        $authoritative = false;
        $classMap = [];
        foreach (\Composer\Autoload\ClassLoader::getRegisteredLoaders() as $loader) {
            if ($loader->isClassMapAuthoritative()) {
                $authoritative = true;
            }
            $classMap += $loader->getClassMap();
        }

        if (!$authoritative) {
            $output->writeln('  <info>✓</info> autoload 模式：PSR-4（未启用 classmap-authoritative）'
                . ' → 上传后新增文件可即时加载');
            return;
        }

        $missing = [];
        foreach (self::CLASSES as $fqcn) {
            if (!isset($classMap[$fqcn])) {
                $missing[] = $fqcn;
            }
        }
        if (empty($missing)) {
            $output->writeln('  <info>✓</info> autoload 模式：classmap-authoritative，本次新增类已全部登记');
            return;
        }

        $this->fail($output, 'classmap-authoritative 模式**关闭了 PSR-4 兜底**，'
            . '本次 '.count($missing).' 个新增类未登记在 classmap → 需在服务器执行 composer dump-autoload',
            'autoload: ' . implode(' / ', array_slice($missing, 0, 3)) . (count($missing) > 3 ? ' 等' : ''));
    }

    /**
     * ④ DI 属性审计：`#[Inject]` 属性的类型必须可加载
     *
     * 这正是本次线上报错的成因 —— 注解没问题，是**被注入的类不存在**。
     * PHP-DI 的报错文案（"the type of the property does not look like a valid
     * class or interface name"）容易把人引向注解写法，故在此提前暴露。
     */
    private function checkInjectAttributes(string $root, OutputInterface $output): void
    {
        $checked = 0;
        $issues = 0;

        foreach (self::CONTROLLER_DIRS as $dir) {
            $base = $root . '/' . $dir;
            if (!is_dir($base)) {
                continue;
            }
            foreach ($this->phpFiles($base) as $file) {
                $src = (string)file_get_contents($file);
                preg_match('/^namespace\s+([^;]+);/m', $src, $m);
                $ns = trim($m[1] ?? '');
                preg_match('/^(?:final\s+|abstract\s+)?class\s+(\w+)/m', $src, $cm);
                $cls = $cm[1] ?? '';
                if ($ns === '' || $cls === '') {
                    continue;
                }
                $fqcn = $ns . '\\' . $cls;

                try {
                    if (!class_exists($fqcn)) {
                        $issues++;
                        $this->fail($output, '#[Inject] 所在控制器自身无法加载', $fqcn
                            . '（文件 ' . str_replace($root . '/', '', $file) . '）');
                        continue;
                    }
                    $ref = new \ReflectionClass($fqcn);
                    foreach ($ref->getProperties() as $prop) {
                        if (empty($prop->getAttributes(\DI\Attribute\Inject::class))) {
                            continue;
                        }
                        if ($prop->getDeclaringClass()->getName() !== $fqcn) {
                            continue; // 只审本类声明的属性，父类会被自己那一轮审到
                        }
                        $checked++;
                        $type = $prop->getType();
                        $typeName = $type instanceof \ReflectionNamedType ? $type->getName() : '';
                        if ($typeName === '') {
                            $issues++;
                            $this->fail($output, '#[Inject] 属性**缺少类型声明**，PHP-DI 无法推断', $fqcn . '::$' . $prop->getName());
                            continue;
                        }
                        if (!class_exists($typeName) && !interface_exists($typeName)) {
                            $issues++;
                            $this->fail($output, '#[Inject] 类型无法加载 → 将抛 InvalidAttribute', $fqcn
                                . '::$' . $prop->getName() . '（类型 ' . $typeName . '）');
                        }
                    }
                } catch (\Throwable $e) {
                    $issues++;
                    $this->fail($output, '#[Inject] 审计异常：' . $e->getMessage(), $fqcn);
                }
            }
        }

        if ($issues === 0) {
            $output->writeln('  <info>✓</info> 审计 ' . $checked . ' 个 #[Inject] 属性，类型全部可加载');
        }
    }

    /**
     * @return string[] 目录下全部 .php 文件绝对路径
     */
    private function phpFiles(string $dir): array
    {
        $out = [];
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $f) {
            if ($f->isFile() && strtolower($f->getExtension()) === 'php') {
                $out[] = $f->getPathname();
            }
        }
        return $out;
    }

    private function fail(OutputInterface $output, string $why, string $what): void
    {
        $this->failed++;
        $output->writeln('  <error>✗</error> ' . $what . '　—　' . $why);
    }
}
