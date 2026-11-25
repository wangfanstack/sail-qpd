<?php
/**
 * e签宝签署链路端到端演示（联调自验证，方案 §12.3 / §13.6 / §20）
 *
 * ⚠️ **本命令不写任何业务表**：
 *     不落 `esign_sign_flow`、不动 `user_distributor` / `document_read_log`、
 *     不调业务侧的签署落地逻辑（`markSigned`）、不发任何奖励。
 *     仅调用 e签宝接口并把结果打印出来，用于在**前端介入之前**先确认后端四项能力：
 *       ① 能否创建签署流程  ② 能否取到签署链接
 *       ③ 能否查到流程状态  ④ 能否取到已签文件
 *     唯一的写入是 Redis 里的演示流程 ID（键 `esign:demo:flow:{env}`，TTL 7 天），
 *     便于稍后用 `--status-only` 回查，不涉及数据库。
 *
 * 用法：
 *   php webman esign:sign-demo                          # 创建流程并等待签署链接
 *   php webman esign:sign-demo --account=13800000000 --name=张三 --card-no=310101199001011234
 *   php webman esign:sign-demo --with-notice            # 同时验证短信/邮件通知可达（§13.3）
 *   php webman esign:sign-demo --status-only            # 回查上次演示流程的状态与新链接
 *   php webman esign:sign-demo --flow-id=xxx --status-only   # 回查指定流程
 *   php webman esign:sign-demo --flow-id=xxx --download # 已完成流程：下载已签文件并校验 PDF
 *   php webman esign:sign-demo --transactor-account=13800000000   # 指定机构经办人（机构参与方必填）
 *   php webman esign:sign-demo --dry-run                # 只打印请求体，不发送（离线核对结构）
 *
 * 身份来源优先级：命令行参数 > `.env`（`ESIGN_TEST_SIGNER_ACCOUNT` / `_NAME` / `_CARD_NO`）。
 *
 * ⚠️ 生产环境会在 e签宝**真实建流程**，故 `env=prod` 时本命令**默认拒绝执行**，须显式 `--force`。
 * ⚠️ 默认**不发送**签署通知（避免打扰真实号码）；需要验证通知通道时加 `--with-notice`。
 */
namespace app\command;

use app\common\model\esign\EsignSignFlow;
use app\common\service\CryptoService;
use app\common\service\esign\EsignClient;
use app\common\service\esign\EsignService;
use support\Redis;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class EsignSignDemo extends Command
{
    protected static $defaultName = 'esign:sign-demo';
    protected static $defaultDescription = 'e签宝签署链路端到端演示（建流程 / 取链接 / 查状态 / 取文件，不写业务表）';

    /** 演示流程 ID 的记忆键（便于 --status-only 回查） */
    private const CACHE_KEY_DEMO = 'esign:demo:flow:%s';

    protected function configure(): void
    {
        $this->addOption('account', null, InputOption::VALUE_REQUIRED, '签署账号（手机号或邮箱）')
            ->addOption('name', null, InputOption::VALUE_REQUIRED, '签署人真实姓名')
            ->addOption('card-no', null, InputOption::VALUE_REQUIRED, '签署人身份证号')
            ->addOption('flow-id', null, InputOption::VALUE_REQUIRED, '针对已有签署流程操作（跳过创建）')
            ->addOption('status-only', null, InputOption::VALUE_NONE, '仅查询状态与链接，不创建新流程')
            ->addOption('wait', null, InputOption::VALUE_REQUIRED, '等待签署链接就绪的秒数', '20')
            ->addOption('download', null, InputOption::VALUE_NONE, '尝试下载已签文件并校验 PDF 头')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, '只组装并打印请求体，**不发送任何请求**（离线核对结构）')
            ->addOption('transactor-account', null, InputOption::VALUE_REQUIRED, '【机构参与方必填】机构经办人账号（手机号或邮箱）；缺省取 .env 的 ESIGN_TRANSACTOR_ACCOUNT')
            ->addOption('with-notice', null, InputOption::VALUE_NONE, '创建时发送短信/邮件通知（默认不发，避免打扰）')
            ->addOption('force', null, InputOption::VALUE_NONE, 'prod 环境下确认执行（会真实创建签署流程）');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $env = EsignClient::env();
        $conf = EsignClient::envConfig();

        $output->writeln('<info>e签宝签署链路端到端演示</info> —— 本命令<comment>不写任何业务表</comment>');
        $output->writeln('环境：' . $env . '　Host：' . $conf['host']);
        $output->writeln('');

        // ---- 安全守卫：生产环境做实建流程，必须显式确认 ----
        if ($env === 'prod' && !$input->getOption('force')) {
            $output->writeln('<error>当前 env=prod，本命令会在 e签宝生产环境**真实创建签署流程**。</error>');
            $output->writeln('如确需冒烟验证，请显式追加 <comment>--force</comment>；');
            $output->writeln('日常联调请把 <comment>ESIGN_ENV=sandbox</comment>。');
            return self::FAILURE;
        }

        // ---- [1/6] 环境自检 ----
        try {
            EsignClient::assertEnvSafe();
        } catch (\Throwable $e) {
            $output->writeln('<error>[1/6] 环境自检失败：' . $e->getMessage() . '</error>');
            return self::FAILURE;
        }
        $output->writeln('<info>[1/6] 环境自检通过</info>');

        $service = new EsignService();

        // ---- [2/6] 模板自检（先于建流程，缺失控件时给出明确清单）----
        $check = $service->selfCheckTemplate(false);
        if (!$check['ok']) {
            $output->writeln('<error>[2/6] 模板自检未通过：' . $check['message'] . '</error>');
            $output->writeln('  请在 e签宝后台为模板补齐填充控件（componentKey 大小写敏感）：'
                . implode(' , ', EsignService::REQUIRED_COMPONENT_KEYS));
            $output->writeln('  补齐后执行 <comment>php webman esign:ping --refresh</comment> 刷新模板缓存。');
            return self::FAILURE;
        }
        $output->writeln('<info>[2/6] 模板自检通过</info>（填充控件齐全）');

        // ---- [3/6] 创建流程 / 定位已有流程 ----
        $flowId = (string)($input->getOption('flow-id') ?: '');
        $signer = null;

        if ($flowId === '' && $input->getOption('status-only')) {
            // 未指定流程且只查状态 → 用 Redis 记忆的演示流程
            $flowId = $this->recallFlow($env);
            if ($flowId === '') {
                $output->writeln('<error>[3/6] 未找到演示流程记录</error>');
                $output->writeln('  请先用 <comment>php webman esign:sign-demo</comment> 创建一个，'
                    . '或用 <comment>--flow-id=xxx</comment> 指定。');
                return self::FAILURE;
            }
            $output->writeln('<info>[3/6] 复用演示流程</info>：' . $flowId);
        } elseif ($flowId !== '') {
            $output->writeln('<info>[3/6] 使用指定流程</info>：' . $flowId . '（不创建新流程）');
        } else {
            $signer = $this->resolveSigner($input, $output);
            if ($signer === null) {
                return self::FAILURE;
            }
            // 机构经办人：**就地校验并给指引**。
            // ⚠️ 不可留到组装阶段再报错 —— 那时用户看到的是「组装请求体失败」，
            //    不容易意识到其实是自己漏传了参数（实测痛点）。
            $transactor = $this->resolveTransactorAccount($input, $output);
            if ($transactor === null) {
                return self::FAILURE;
            }
            $withNotice = (bool)$input->getOption('with-notice');
            $createParams = [
                'signer_account'      => $signer['account'],
                'signer_account_type' => $signer['type'],
                'signer_name'         => $signer['name'],
                'card_no'             => $signer['card_no'],
                'title'               => '二级分销合作协议（联调演示）',
                'with_notice'         => $withNotice,
                'transactor_account'  => $transactor,
            ];

            // --dry-run：只组装请求体并打印，**不调创建接口**（离线核对结构用）
            if ($input->getOption('dry-run')) {
                return $this->dumpCreateBody($service, $createParams, $output);
            }

            try {
                $flowId = $service->createSignFlow($createParams);
            } catch (\Throwable $e) {
                $output->writeln('<error>[3/6] 创建签署流程失败：' . $e->getMessage() . '</error>');
                $output->writeln('  常见原因：模板参与方未配置 / 控件缺失 / 实名信息与沙箱不一致。');
                if (str_contains($e->getMessage(), '经办人')) {
                    $output->writeln('  经办人相关：确认 <comment>--transactor-account</comment> / '
                        . '<comment>ESIGN_TRANSACTOR_ACCOUNT</comment> 指向**已在 e签宝注册**的账号（见 §13.8.1）。');
                }
                $output->writeln('  结构类问题先用 <comment>--dry-run</comment> 离线核对，避免反复打接口。');
                $output->writeln('  诊断：<comment>php webman esign:ping --signature</comment> 可打印待签串对拍。');
                return self::FAILURE;
            }
            $this->rememberFlow($env, $flowId);
            $output->writeln('<info>[3/6] 创建签署流程成功</info>：signFlowId=<info>' . $flowId . '</info>');
            $output->writeln('      签署人：' . hideStr($signer['account']) . '（'
                . ($signer['type'] === 2 ? '邮箱' : '手机号') . '）'
                . '　姓名：' . $signer['name']
                . '　身份证：' . CryptoService::maskPlain($signer['card_no']));
            $output->writeln('      通知：' . ($withNotice ? '<comment>已发送（短信/邮件）</comment>' : '未发送（加 --with-notice 可验证通知通道）'));
        }

        // 定位已有流程时，签署账号仍需用于取签链接（操作人）
        if ($signer === null) {
            $signer = $this->resolveSigner($input, $output, true);
            if ($signer === null) {
                $output->writeln('<comment>  提示：回查已有流程同样需要签署账号作为操作人，'
                    . '可用 --account / --name / --card-no 或 .env 提供。</comment>');
                return self::FAILURE;
            }
        }

        // ---- [4/6] 获取签署链接（退避轮询，不阻塞式死等）----
        $wait = max(0, (int)$input->getOption('wait'));
        $output->writeln('<info>[4/6] 获取签署链接</info>（最多等待 ' . $wait . ' 秒）…');
        $urlInfo = $this->waitForSignUrl($service, $flowId, $signer['account'], $wait, $output);

        // ---- [5/6] 查询流程状态 ----
        $detail = null;
        try {
            $detail = $service->queryDetail($flowId);
            $statusName = EsignSignFlow::STATUS_MAP[$detail['status']] ?? ('未知(' . $detail['status'] . ')');
            $output->writeln('<info>[5/6] 流程状态</info>：' . $statusName . '（status=' . $detail['status'] . '）');
            if ($detail['finish_time'] > 0) {
                $output->writeln('      完成时间：' . date('Y-m-d H:i:s', $detail['finish_time']));
            }
            $this->dumpSigners($detail['signers'], $output);
        } catch (\Throwable $e) {
            $output->writeln('<error>[5/6] 查询流程状态失败：' . $e->getMessage() . '</error>');
        }

        // ---- [6/6] 已签文件 ----
        $this->reportSignedFile($service, $flowId, $detail, (bool)$input->getOption('download'), $output);

        // ---- 后续操作指引 ----
        $output->writeln('');
        if ($urlInfo['sign_url'] !== '') {
            $output->writeln('<comment>下一步：</comment>用浏览器打开上面的签署链接完成签署，然后执行');
            $output->writeln('  <info>php webman esign:sign-demo --status-only</info>　回查状态与已签文件。');
            $output->writeln('  （签署完成后本命令应显示「已完成」，并给出已签 PDF 下载地址）');
        } else {
            $output->writeln('<comment>签署链接尚未就绪</comment>：可稍后执行 '
                . '<info>php webman esign:sign-demo --status-only</info> 重试。');
        }
        $output->writeln('');
        $output->writeln('<comment>提醒：</comment>本命令绕过了 uid 白名单，'
            . '走 API 路径（/api/distributor/sign/create）时还需把测试 uid 加入 '
            . 'ESIGN_SANDBOX_TEST_UIDS（当前：'
            . (implode(',', EsignClient::sandboxTestUids()) ?: '未配置') . '）。');

        return self::SUCCESS;
    }

    /**
     * 解析机构经办人账号（命令行 > 配置）
     *
     * **机构参与方必填**：模板参与方设为「发起人本人」时，创建流程必须指定发起方经办人。
     * 缺失时**就地打印补全指引**（而不是等到组装请求体时报一句「组装失败」）。
     */
    private function resolveTransactorAccount(InputInterface $input, OutputInterface $output): ?string
    {
        $account = trim((string)($input->getOption('transactor-account') ?: config('esign.transactor_account', '')));
        if ($account !== '') {
            return $account;
        }

        $output->writeln('<error>缺少机构经办人账号</error>（机构参与方**必填**）');
        $output->writeln('  模板参与方设为「发起人本人」时，创建流程必须指定发起方经办人，');
        $output->writeln('  否则 e签宝会返回：「参数错误: 企业参与方经办人不能为空」。');
        $output->writeln('');
        $output->writeln('  方式一（推荐，配一次即可）—— 写入 .env：');
        $output->writeln('    <comment>ESIGN_TRANSACTOR_ACCOUNT=13800010000</comment>');
        $output->writeln('  方式二 —— 命令行临时指定：');
        $output->writeln('    <comment>--transactor-account=13800010000</comment>');
        $output->writeln('');
        $output->writeln('  ⚠️ 该账号须为**已在 e签宝注册**的账号（手机号或邮箱）；');
        $output->writeln('     系统会自动调用 /v3/persons/identity-info 换成「经办人账号ID」（缓存 30 天）。');

        return null;
    }

    /**
     * 打印创建流程的请求体（**不发送请求**）
     *
     * 价值：请求体**结构类**错误（如参与方 `psnParticipant` / `orgParticipant` 嵌套层级写错）
     * 过去只能靠"打到 e签宝看报错"发现，而 e签宝的报错还不指明是哪个 `participantId`
     * （实测：「同一个参与方，个人和机构不能同时为空或同时传值」）。
     * 本模式允许**离线**核对结构：不调接口、不消耗沙箱额度、不产生脏流程。
     */
    private function dumpCreateBody(EsignService $service, array $params, OutputInterface $output): int
    {
        try {
            $body = $service->buildCreateBody($params);
        } catch (\Throwable $e) {
            $output->writeln('<error>[3/6] 组装请求体失败：' . $e->getMessage() . '</error>');
            return self::FAILURE;
        }

        $output->writeln('<info>[3/6] 请求体预览</info>（<comment>--dry-run</comment>，未发送任何请求）');
        $output->writeln('  模板ID：' . (string)($body['signTemplateId'] ?? ''));

        $participants = (array)($body['participants'] ?? []);
        $output->writeln('  参与方 ' . count($participants) . ' 个（每人须**恰好**二选一）：');
        foreach ($participants as $i => $p) {
            $hasPsn = !empty($p['psnParticipant']);
            $hasOrg = !empty($p['orgParticipant']);
            if ($hasPsn === $hasOrg) {
                $mark = '<error>个人/机构' . ($hasPsn ? '**同时有值**' : '**皆为空**') . ' ← 会被 e签宝拒绝</error>';
            } else {
                $mark = $hasPsn ? '个人 <comment>psnParticipant</comment>' : '机构 <comment>orgParticipant</comment>';
            }
            $output->writeln(sprintf('   - [%d] participantId=%s　%s', $i, (string)($p['participantId'] ?? '?'), $mark));
            // 机构方：经办人必填，打印是否已带上（只示尾号，不打印完整账号）
            if ($hasOrg) {
                $tid = (string)($p['orgParticipant']['transactor']['transactorPsnId'] ?? '');
                $output->writeln('         经办人 transactorPsnId：'
                    . ($tid !== '' ? '<info>已解析</info>（' . substr($tid, 0, 8) . '…）' : '<error>缺失（会报「企业参与方经办人不能为空」）</error>'));
            }
        }

        $components = (array)($body['components'] ?? []);
        $output->writeln('  填充控件 ' . count($components) . ' 个：');
        foreach ($components as $c) {
            $output->writeln('   - ' . str_pad((string)($c['componentKey'] ?? '?'), 10)
                . ' 值已填充：' . ((string)($c['componentValue'] ?? '') !== '' ? '是' : '<error>否</error>')
                . '　fileId：' . ((string)($c['fileId'] ?? '') !== '' ? '有' : '<error>空</error>'));
        }

        $output->writeln('');
        $output->writeln('  请求体（脱敏后）：');
        $output->writeln($this->maskBody($body));
        $output->writeln('');
        $output->writeln('<comment>未发送请求。</comment>去掉 --dry-run 即真实创建流程。');

        return self::SUCCESS;
    }

    /**
     * 请求体脱敏（仅用于打印：身份证号/账号/姓名不得明文输出）
     */
    private function maskBody(array $body): string
    {
        $walk = static function (&$node) use (&$walk): void {
            if (!is_array($node)) {
                return;
            }

            // ⚠️ 组件的值必须靠**兄弟字段 `componentKey`** 判断：
            //    控件里的字段名统一叫 `componentValue`，按字段名匹配会漏掉
            //    `cardNo` / `trueName` 的值（初版就漏了，身份证号被明文打印）。
            if (isset($node['componentKey']) && array_key_exists('componentValue', $node)) {
                $ck = (string)$node['componentKey'];
                if ($ck === 'cardNo') {
                    $node['componentValue'] = CryptoService::maskPlain((string)$node['componentValue']);
                } elseif ($ck === 'trueName') {
                    $node['componentValue'] = mb_substr((string)$node['componentValue'], 0, 1) . '**';
                }
            }

            foreach ($node as $k => &$v) {
                if (is_array($v)) {
                    $walk($v);
                    continue;
                }
                $key = strtolower((string)$k);
                if (in_array($key, ['psnidcardnum', 'cardno', 'card_no'], true)) {
                    $v = CryptoService::maskPlain((string)$v);
                } elseif ($key === 'psnaccount') {
                    $v = hideStr((string)$v);
                } elseif (in_array($key, ['psnname', 'truename', 'true_name'], true)) {
                    $v = mb_substr((string)$v, 0, 1) . '**';
                }
            }
        };
        $walk($body);

        return (string)json_encode($body, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * 解析签署身份（命令行 > 配置），缺失时给出可执行的补全指引
     *
     * @param bool $silent true=缺失时只返回 null，不打印指引（回查场景）
     * @return array{account:string,type:int,name:string,card_no:string}|null
     */
    private function resolveSigner(InputInterface $input, OutputInterface $output, bool $silent = false): ?array
    {
        $account = trim((string)($input->getOption('account') ?: config('esign.test_signer.account', '')));
        $name    = trim((string)($input->getOption('name') ?: config('esign.test_signer.name', '')));
        $cardNo  = trim((string)($input->getOption('card-no') ?: config('esign.test_signer.card_no', '')));

        $missing = [];
        if ($account === '') {
            $missing[] = 'account（签署账号：手机号或邮箱）';
        }
        if ($name === '') {
            $missing[] = 'name（真实姓名）';
        }
        if ($cardNo === '') {
            $missing[] = 'card-no（身份证号）';
        }
        if (!empty($missing)) {
            if ($silent) {
                return null;
            }
            $output->writeln('<error>缺少签署身份信息：' . implode('、', $missing) . '</error>');
            $output->writeln('  方式一（推荐联调，不落盘）：命令行直接传');
            $output->writeln('    <comment>php webman esign:sign-demo --account=13xxxxxxxxx '
                . '--name=张三 --card-no=310101199001011234</comment>');
            $output->writeln('  方式二：写入 .env（仅沙箱联调用，不参与业务逻辑）');
            $output->writeln('    <comment>ESIGN_TEST_SIGNER_ACCOUNT=13xxxxxxxxx</comment>');
            $output->writeln('    <comment>ESIGN_TEST_SIGNER_NAME=张三</comment>');
            $output->writeln('    <comment>ESIGN_TEST_SIGNER_CARD_NO=310101199001011234</comment>');
            $output->writeln('  ⚠️ 沙箱实名需与 e签宝沙箱测试身份一致，否则建流程会失败。');
            return null;
        }

        return [
            'account' => $account,
            // 含 @ 视为邮箱（D9/D10：决定通知通道与 signer_account_type）
            'type'    => str_contains($account, '@') ? 2 : 1,
            'name'    => $name,
            'card_no' => $cardNo,
        ];
    }

    /**
     * 退避轮询签署链接（链接在建流程后异步就绪，不阻塞式死等）
     *
     * @return array{sign_url:string,short_url:string}
     */
    private function waitForSignUrl(
        EsignService $service,
        string $flowId,
        string $operator,
        int $waitSeconds,
        OutputInterface $output
    ): array {
        $deadline = time() + $waitSeconds;
        $attempt = 0;
        do {
            $attempt++;
            $info = $service->getSignUrl($flowId, $operator);
            if ($info['sign_url'] !== '') {
                $output->writeln('      就绪（第 ' . $attempt . ' 次查询）');
                $output->writeln('      签署链接：<info>' . $info['sign_url'] . '</info>');
                if ($info['short_url'] !== '') {
                    $output->writeln('      短链接　：' . $info['short_url']);
                }
                return $info;
            }
            if (time() >= $deadline) {
                break;
            }
            sleep(2);
        } while (true);

        $output->writeln('      <comment>未就绪</comment>（已查询 ' . $attempt . ' 次，'
            . '流程可能仍在「创建中」）。可稍后加 --status-only 重试。');
        return ['sign_url' => '', 'short_url' => ''];
    }

    /**
     * 打印签署方状态（账号脱敏，不打印身份信息原文）
     *
     * ⚠️ 结构为**实测确认**，勿按直觉改：
     *  - `signerType`：**0=个人、1=机构**（与模板的 `participantType` **恰好相反**，易混）；
     *  - 个人账号在 `psnSigner.psnAccount.accountMobile / accountEmail`（**不是**顶层 `psnAccount`）；
     *  - 机构在 `orgSigner.orgName`，经办人在 `orgSigner.transactor`。
     *
     * 初版按顶层 `psnAccount` 取值取不到，导致个人签署方也被显示成「(机构)」。
     */
    private function dumpSigners(array $signers, OutputInterface $output): void
    {
        if (empty($signers)) {
            return;
        }
        $output->writeln('      签署方：');
        foreach ($signers as $s) {
            if ((int)($s['signerType'] ?? 0) === 1) {
                $org = (array)($s['orgSigner'] ?? []);
                $label = '机构 ' . (string)($org['orgName'] ?? '');
            } else {
                $acc = (array)($s['psnSigner']['psnAccount'] ?? []);
                $account = (string)($acc['accountMobile'] ?? $acc['accountEmail'] ?? '');
                $label = '个人 ' . ($account !== '' ? hideStr($account) : '');
            }
            $output->writeln(sprintf('       - %s　签署状态=%s　签署顺序=%s',
                $label,
                (string)($s['signStatus'] ?? '?'),
                (string)($s['signOrder'] ?? '?')));
        }
    }

    /**
     * 已签文件：查下载地址；未完成时说明原因，不误报为失败
     */
    private function reportSignedFile(
        EsignService $service,
        string $flowId,
        ?array $detail,
        bool $download,
        OutputInterface $output
    ): void {
        $finished = $detail !== null && (int)$detail['status'] === EsignSignFlow::STATUS_FINISHED;
        if (!$finished) {
            $output->writeln('<info>[6/6] 已签文件</info>：流程未完成，暂不可取（<comment>正常状态，非错误</comment>）');
            return;
        }

        try {
            $url = $service->getFileDownloadUrl($flowId);
        } catch (\Throwable $e) {
            $output->writeln('<error>[6/6] 获取已签文件地址失败：' . $e->getMessage() . '</error>');
            return;
        }
        if ($url === '') {
            $output->writeln('<error>[6/6] 已签文件地址为空（e签宝可能仍在生成）</error>');
            return;
        }
        $output->writeln('<info>[6/6] 已签文件下载地址已获取</info>');
        $output->writeln('      ' . $url);
        $output->writeln('      （正式链路会由归档队列转存 OSS 私有读，**不落库 URL**）');

        if (!$download) {
            return;
        }
        try {
            $content = $service->downloadFile($url);
            $isPdf = str_starts_with($content, '%PDF');
            $output->writeln('      下载校验：' . strlen($content) . ' 字节，'
                . ($isPdf ? '<info>PDF 头正常</info>' : '<error>非 PDF（头部异常）</error>'));
        } catch (\Throwable $e) {
            $output->writeln('<error>      下载失败：' . $e->getMessage() . '</error>');
        }
    }

    private function cacheKey(string $env): string
    {
        return sprintf(self::CACHE_KEY_DEMO, $env);
    }

    /** 记住演示流程 ID（Redis，非业务表），便于 --status-only 回查 */
    private function rememberFlow(string $env, string $flowId): void
    {
        try {
            Redis::set($this->cacheKey($env), $flowId, 'ex', 7 * 86400);
        } catch (\Throwable $e) {
            // 记忆失败不影响演示主流程
            setErrLog('记录 e签宝演示流程 ID 失败', $e);
        }
    }

    private function recallFlow(string $env): string
    {
        try {
            return (string)(Redis::get($this->cacheKey($env)) ?? '');
        } catch (\Throwable $e) {
            return '';
        }
    }
}
