<?php
/**
 * e签宝连通性与模板自检脚本（M1 前置，方案 §12.3）
 *
 * 用法：
 *   php webman esign:ping            # 环境自检 + 模板详情 + 模板控件自检
 *   php webman esign:ping --refresh  # 忽略缓存，强制拉取模板详情并刷新缓存
 *
 * 用途：
 *  1. 验证请求签名（`X-Tsign-Open-Ca-Signature` / `Content-MD5`）是否打通——**签名不通时一切都是空谈**；
 *  2. **打印模板实际的 `componentKey` 列表**，据此核对代码中约定的
 *     `trueName` / `cardNo` / `startDate` / `endDate` 是否与模板一致（大小写敏感）；
 *  3. 打印 URL / HTTP 状态 / 错误码，便于排查 401（签名）与 4xx（参数）问题。
 *
 * 注意：本脚本**不会打印任何身份信息**，只输出模板结构。
 */

namespace app\command;

use app\common\service\esign\EsignClient;
use app\common\service\esign\EsignService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class EsignPing extends Command
{
    protected static $defaultName = 'esign:ping';
    protected static $defaultDescription = 'e签宝连通性与模板自检（签名 / 模板控件 / 环境配置）';

    protected function configure(): void
    {
        $this->addOption('refresh', null, InputOption::VALUE_NONE, '忽略缓存，强制刷新模板详情')
            ->addOption('signature', null, InputOption::VALUE_NONE, '打印待签名字符串与签名（用于与官方工具对拍）')
            ->addOption('raw', null, InputOption::VALUE_NONE, '打印模板详情原始响应的结构树（核对控件/字段落在哪个路径）')
            ->addOption('list', null, InputOption::VALUE_NONE, '列出本企业下的全部签署模板（分辨模板ID 与 模板文件ID）')
            ->addOption('reset-variant', null, InputOption::VALUE_NONE, '清除签名变体缓存，下次请求重新从默认口径开始探测');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $refresh = (bool)$input->getOption('refresh');

        if ($input->getOption('reset-variant')) {
            EsignClient::resetVariant();
            $output->writeln('<info>已清除签名变体缓存（esign:sign_variant），下次请求将从默认口径重新探测</info>');
        }

        if ($input->getOption('signature')) {
            return $this->dumpSignature($output);
        }

        if ($input->getOption('raw')) {
            return $this->dumpStructure($output);
        }

        if ($input->getOption('list')) {
            return $this->dumpTemplateList($output);
        }

        $env = EsignClient::env();
        $conf = EsignClient::envConfig();
        $output->writeln('运行环境：<info>' . $env . '</info>');
        $output->writeln('Host：' . $conf['host']);
        $output->writeln('OrgId：'.$conf['org_id']);
        $output->writeln('AppId：' . ($conf['app_id'] !== '' ? substr($conf['app_id'], 0, 6) . '****' : '(未配置)'));
        $output->writeln('模板ID：' . ($conf['template_id'] !== '' ? $conf['template_id'] : '(未配置)'));
        $output->writeln('回调地址：' . (string)config('esign.notify_url', ''));
        $output->writeln('IP 白名单：' . implode(',', EsignClient::notifyIpWhitelist()));
        // 用户放行策略：直接决定"谁能在这个实例上发起签署并写入业务表"，必须显著可见
        if ($env === 'prod') {
            $output->writeln('用户放行：全量（生产）');
        } elseif (EsignClient::sandboxAllowAll()) {
            $output->writeln('用户放行：<error>全部用户（ESIGN_SANDBOX_ALLOW_ALL=true）</error>');
            $output->writeln('  <error>⚠️ 签署结果会真实写入业务表，请确认本实例数据库不与生产共用。</error>');
        } else {
            $uids = EsignClient::sandboxTestUids();
            $output->writeln('用户放行：白名单 ' . (empty($uids) ? '<error>(空)</error>' : implode(',', $uids)));
        }
        $output->writeln('');

        // ① 环境自检
        try {
            EsignClient::assertEnvSafe();
            $output->writeln('<info>[1/3] 环境自检通过</info>');
        } catch (\Throwable $e) {
            $output->writeln('<error>[1/3] 环境自检失败：' . $e->getMessage() . '</error>');
            return self::FAILURE;
        }

        // ② 模板详情（验证签名是否打通）
        $service = new EsignService();
        try {
            $detail = $service->templateDetail($refresh);
            $output->writeln('<info>[2/3] 模板详情获取成功（请求签名已打通）</info>');
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            $output->writeln('<error>[2/3] 模板详情获取失败：' . $msg . '</error>');

            // 分因诊断：签名通过之后，联调阶段最常见的拦路虎
            if (str_contains($msg, '模板不存在') || str_contains($msg, '1451026')) {
                $conf = EsignClient::envConfig();
                $output->writeln('');
                $output->writeln('<comment>原因：e签宝在该企业下找不到这个模板 ID（code 1451026）。</comment>');
                $output->writeln('  当前 ESIGN_' . strtoupper(EsignClient::env()) . '_TEMPLATE_ID = '
                    . ($conf['template_id'] === '' ? '<error>(空)</error>' : '<info>' . $conf['template_id'] . '</info>'));
                $output->writeln('  ① <b>最常见：填成了「模板文件ID」</b>。模板详情页有两个 32 位 hex、肉眼无法分辨的 ID：');
                $output->writeln('     · 模板ID（signTemplateId）  ← <info>应填这个</info>');
                $output->writeln('     · 模板文件ID（fileId）      ← 常见误填，未绑定到模板查询');
                $output->writeln('  ② 沙箱 / 生产的模板**不通用**：确认模板与当前环境的 orgId 属于同一企业。');
                $output->writeln('  ③ 直接列出本企业全部模板并复制正确的 ID：');
                $output->writeln('     <info>php webman esign:ping --list</info>');
                return self::FAILURE;
            }
            if (str_contains($msg, 'IP白名单')) {
                $ip = $this->publicIp();
                $output->writeln('');
                $output->writeln('<comment>原因：e签宝控制台的「调用方 IP 白名单」未包含本服务器出口 IP。</comment>');
                $output->writeln('  ⚠️ 这是**出站**白名单，与回调来源 IP 白名单无关。');
                $output->writeln('  本机出口 IP：<info>' . $ip . '</info>');
                $output->writeln('  处理：登录 e签宝开放平台 → 应用详情 → IP白名单，加入上面的出口 IP。');
                $output->writeln('        生产环境需加入**生产服务器**的出口 IP（可能与开发机不同）。');
                $output->writeln('  说明：能收到本提示，说明**请求签名已经通过**。');
                return self::FAILURE;
            }
            if (str_contains($msg, 'INVALID_SIGNATURE') || str_contains($msg, '签名')) {
                $output->writeln('');
                $output->writeln('<comment>原因：请求签名不通过（INVALID_SIGNATURE）。</comment>');
                $output->writeln('  1) 执行 <info>php webman esign:ping --signature</info> 打印待签串，与官方工具对拍：');
                $output->writeln('     https://open.esign.cn/tools/signature');
                $output->writeln('  2) 重点核对：Accept 是否为 */*；<info>GET 的 Content-MD5 必须为空串</info>（不是空 body 的');
                $output->writeln('     MD5 base64）；第 5 行（Date 位）必须为空行；时间戳为 13 位毫秒。');
                $output->writeln('  3) 仍不通可执行 <info>php webman esign:ping --reset-variant</info> 后重跑，');
                $output->writeln('     客户端会自动切换其它签名口径并把命中结果缓存到 Redis。');
                return self::FAILURE;
            }
            if (str_contains($msg, '授权主体') || str_contains($msg, 'oid')) {
                $conf = EsignClient::envConfig();
                $output->writeln('');
                $output->writeln('<comment>原因：缺少「授权主体（企业账号 ID / orgId）」。</comment>');
                $output->writeln('  配置项 ESIGN_' . strtoupper(EsignClient::env()) . '_ORG_ID = '
                    . ($conf['org_id'] === '' ? '<error>(空)</error>' : '<info>' . $conf['org_id'] . '</info>'));
                $output->writeln('  处理：若上面为空，到 e签宝开放平台/企业管理后台取<b>企业账号 ID（orgId）</b>填入。');
                $output->writeln('        ⚠️ orgId 不是 AppId，也不是统一社会信用代码。');
                if ($conf['org_id'] !== '') {
                    $output->writeln('  已配置却仍报此错，请核对 orgId 是否为<b>该沙箱企业</b>的真实账号 ID。');
                }
                $output->writeln('  说明：orgId 以<b>业务参数</b>下发（GET→query / POST→body），'
                    . '不是请求头（' . EsignClient::ORG_ID_PARAM . '）。');
                return self::FAILURE;
            }
            $output->writeln('排查建议：确认 app_id / app_secret / host 与当前环境（' . EsignClient::env() . '）匹配，'
                . '并检查 e签宝控制台的应用状态。');
            return self::FAILURE;
        }

        // 先亮明「当前指向哪个模板」——模板ID 与 模板文件ID 都是 32 位 hex，
        // 只打印 ID 无法分辨是否认错（详见 --list）
        $output->writeln('  模板名称：<info>' . (($detail['name'] ?? '') !== '' ? $detail['name'] : '(接口未返回)')
            . '</info>　模板ID：' . (string)($detail['template_id'] ?? ''));
        $output->writeln('  模板文件ID（**不是模板ID**，勿填配置）：' . (string)($detail['file_id'] ?? ''));
        $output->writeln('  参与方数量：' . count($detail['participants'] ?? []));
        foreach ((array)($detail['participants'] ?? []) as $p) {
            $type = (int)($p['participantType'] ?? 0);
            $role = $type === EsignService::PARTICIPANT_TYPE_ORG
                ? '机构'
                : ($type === EsignService::PARTICIPANT_TYPE_PSN ? '个人' : '?');
            $output->writeln('   - participantId=' . (string)($p['participantId'] ?? '')
                . ' type=' . $type . '(' . $role . ')'
                . ' flag=' . (string)($p['participantFlag'] ?? ''));
        }
        $output->writeln('  实际 componentKey 列表：'
            . (implode(' , ', (array)($detail['raw_keys'] ?? [])) ?: '(无)'));

        // 打印「componentKey → 模板里那个控件的名称」，确认 key 绑对了字段
        // （key 拼对但绑到别的字段上，只比对 key 是看不出来的）
        $fill = [];
        foreach ((array)($detail['components'] ?? []) as $c) {
            $key = (string)($c['componentKey'] ?? '');
            if ($key !== '' && in_array($key, EsignService::REQUIRED_COMPONENT_KEYS, true)) {
                $fill[$key] = (string)($c['componentName'] ?? '');
            }
        }
        if (!empty($fill)) {
            $output->writeln('  填充控件明细（componentKey → 模板中的控件名）：');
            foreach (EsignService::REQUIRED_COMPONENT_KEYS as $key) {
                $output->writeln('   - ' . str_pad($key, 10) . ' → '
                    . (isset($fill[$key])
                        ? '<info>' . $fill[$key] . '</info>'
                        : '<error>未找到该 key</error>'));
            }
        }
        $output->writeln('  控件节点：independentComponents='
            . $this->nodeState($detail['node_independent'] ?? null)
            . '　participants[].components=' . $this->nodeState($detail['node_participant'] ?? null));

        // ③ 模板控件自检
        $check = $service->selfCheckTemplate($refresh);
        if ($check['ok']) {
            $output->writeln('<info>[3/3] 模板自检通过</info>');
            return self::SUCCESS;
        }

        $output->writeln('<error>[3/3] 模板自检未通过：' . $check['message'] . '</error>');
        $output->writeln('请在 e签宝后台为模板补齐以下填充控件（componentKey 大小写敏感）：'
            . implode(' , ', EsignService::REQUIRED_COMPONENT_KEYS));
        $output->writeln('控件会落在 <comment>independentComponents</comment>（模板级）或 '
            . '<comment>participants[].components</comment>（参与方）；');
        $output->writeln('配好后执行 <comment>php webman esign:ping --raw</comment> 可看到控件落点，'
            . '再执行 <comment>--refresh</comment> 刷新缓存。');
        return self::FAILURE;
    }

    /**
     * 描述一个控件节点的原始状态
     *
     * `null`（模板未配置该节点）与 `array[0]`（节点存在但无控件）含义不同，需区分展示。
     */
    private function nodeState($node): string
    {
        if ($node === null) {
            return '<comment>null（未配置）</comment>';
        }
        if (is_array($node)) {
            $n = count($node);
            return $n > 0 ? '<info>array[' . $n . ']</info>' : '<comment>array[0]（空）</comment>';
        }
        return '<comment>' . gettype($node) . '</comment>';
    }

    /**
     * 列出本企业下的全部签署模板
     *
     * 专治「模板 ID 认错」：模板详情页同时有「模板ID」与「模板文件ID」，
     * 两者都是 32 位 hex 且肉眼无法分辨，填错时表现为 `code=1451026 流程模板不存在`。
     */
    private function dumpTemplateList(OutputInterface $output): int
    {
        try {
            EsignClient::assertEnvSafe();
        } catch (\Throwable $e) {
            $output->writeln('<error>环境自检失败：' . $e->getMessage() . '</error>');
            return self::FAILURE;
        }

        try {
            $list = (new EsignService())->listTemplates();
        } catch (\Throwable $e) {
            $output->writeln('<error>查询模板列表失败：' . $e->getMessage() . '</error>');
            return self::FAILURE;
        }

        $conf = EsignClient::envConfig();
        $output->writeln('<info>环境 ' . EsignClient::env() . '　orgId ' . $conf['org_id'] . '</info>');
        $output->writeln('当前配置的模板ID：' . ($conf['template_id'] !== '' ? $conf['template_id'] : '(未配置)'));
        $output->writeln('');

        if (empty($list)) {
            $output->writeln('<comment>该企业下没有任何签署模板。</comment>');
            $output->writeln('请确认模板是在**该环境对应的企业**下创建的（沙箱与生产的模板不通用）。');
            return self::FAILURE;
        }

        $output->writeln('该企业下共 <info>' . count($list) . '</info> 个模板：');
        foreach ($list as $t) {
            $output->writeln('');
            $output->writeln(($t['is_current'] ? '<info>[当前配置] </info>' : '           ')
                . $t['name'] . '（status=' . $t['status'] . '）');
            $output->writeln('           模板ID（应填此项）：<info>' . $t['sign_template_id'] . '</info>');
            $output->writeln('           创建 ' . date('Y-m-d H:i:s', $t['create_time'])
                . '　更新 ' . date('Y-m-d H:i:s', $t['update_time']));
        }

        $output->writeln('');
        $output->writeln('⚠️ 请把上面的<b>模板ID</b>填入 <comment>ESIGN_'
            . strtoupper(EsignClient::env()) . '_TEMPLATE_ID</comment>。');
        $output->writeln('   模板详情页还有一个 32 位 hex 的<b>模板文件ID</b>（fileId），'
            . '填它会导致 <comment>1451026 流程模板不存在</comment>。');
        $output->writeln('   用 <comment>php webman esign:ping --raw</comment> 可看到 fileId，勿与模板ID混淆。');

        return self::SUCCESS;
    }

    /**
     * 打印模板详情原始响应的**结构树**（只输出键名与类型，**不输出任何值**）
     *
     * 用途：确认「填充控件」究竟挂在哪个节点下。实测沙箱响应的真实路径是
     * `docs[].fileId`（文件）、`independentComponents`（模板级控件）、
     * `participants[].components`（参与方控件）—— 与早期实现的假设都不同。
     *
     * ⚠️ 故意只打印结构不打印值：响应内含模板文件的**带签名下载 URL**。
     */
    private function dumpStructure(OutputInterface $output): int
    {
        try {
            EsignClient::assertEnvSafe();
        } catch (\Throwable $e) {
            $output->writeln('<error>环境自检失败：' . $e->getMessage() . '</error>');
            return self::FAILURE;
        }

        try {
            $data = (new EsignService())->templateDetailRaw();
        } catch (\Throwable $e) {
            $output->writeln('<error>获取模板详情失败：' . $e->getMessage() . '</error>');
            return self::FAILURE;
        }

        $output->writeln('<info>模板详情原始响应结构</info>（仅键名与类型，不打印值）');
        $output->writeln('root');
        $this->walkStructure($output, $data, 1);
        $output->writeln('');
        $output->writeln('标 <comment>← 控件节点</comment> 的行是填充控件的可能位置；「0 项 / null」表示该处没有控件。');
        $output->writeln('模板加好控件后，重跑本命令即可看到控件落点，再执行 '
            . '<comment>php webman esign:ping --refresh</comment> 刷新缓存。');

        return self::SUCCESS;
    }

    /**
     * 递归打印结构（深度上限 4；数组只展开**首个元素**作样本）
     */
    private function walkStructure(OutputInterface $output, array $node, int $depth): void
    {
        if ($depth > 4) {
            return;
        }
        $indent = str_repeat('  ', $depth);

        foreach ($node as $key => $value) {
            $label = (string)$key;
            $isComponentNode = stripos($label, 'omponent') !== false;

            if (is_array($value)) {
                $count = count($value);
                $output->writeln($indent . $label . '  <info>array[' . $count . ']</info>'
                    . ($isComponentNode
                        ? '  <comment>← 控件节点：' . ($count > 0 ? $count . ' 项' : '0 项（空）') . '</comment>'
                        : ''));
                if ($count === 0) {
                    continue;
                }
                $first = reset($value);
                if (is_array($first)) {
                    $this->walkStructure($output, $first, $depth + 1);
                } else {
                    $output->writeln(str_repeat('  ', $depth + 1) . '[]  ' . gettype($first));
                }
                continue;
            }

            $type = $value === null ? 'null' : gettype($value);
            $output->writeln($indent . $label . '  ' . ($value === null ? '<comment>' : '')
                . $type . ($value === null ? '</comment>' : '')
                . ($isComponentNode
                    ? '  <comment>← 控件节点：' . ($value === null ? 'null（未配置）' : $type) . '</comment>'
                    : ''));
        }
    }

    /**
     * 探测本机出口公网 IP（用于在 e签宝控制台登记调用方 IP 白名单）
     *
     * 依次尝试多个探测服务，均失败时返回提示文案。
     */
    private function publicIp(): string
    {
        foreach (['https://ifconfig.me/ip', 'https://ipinfo.io/ip', 'https://api.ipify.org'] as $url) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 5,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            $ip = curl_exec($ch);
            $errno = curl_errno($ch);
            curl_close($ch);
            $ip = is_string($ip) ? trim($ip) : '';
            if ($errno === 0 && filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
        return '(探测失败，请在服务器上执行 curl ifconfig.me/ip 获取)';
    }

    /**
     * 打印待签名字符串与签名值，便于与官方签名工具对拍
     *
     * 官方工具：https://open.esign.cn/tools/signature
     * 用法：把下面输出的 HTTPMethod / Accept / Content-MD5 / Content-Type / 路径 依次填入，
     *       比对生成的签名是否一致。不一致时先查 Accept 与 Content-Type 的大小写/空格、
     *       GET 的 Content-MD5 是否为空串、时间戳是否 13 位毫秒。
     */
    private function dumpSignature(OutputInterface $output): int
    {
        $path = '/v3/sign-templates/detail';
        $query = ['signTemplateId' => EsignClient::templateId()];

        try {
            EsignClient::assertEnvSafe();
        } catch (\Throwable $e) {
            $output->writeln('<error>环境自检失败：' . $e->getMessage() . '</error>');
            return self::FAILURE;
        }

        $client = new EsignClient();
        $info = $client->debugSignature('GET', $path, $query, null, 0);

        $output->writeln('<info>签名对拍信息（变体 V' . $info['variant'] . ' / 共 '
            . $info['variant_count'] . ' 种，命中结果会缓存在 Redis 的 esign:sign_variant）</info>');
        $output->writeln('HTTPMethod     : ' . $info['method']);
        $output->writeln('Accept         : */*');
        $output->writeln('Content-MD5    : ' . ($info['content_md5'] === '' ? '(空串)' : $info['content_md5']));
        $output->writeln('Content-Type   : ' . ($info['content_type'] === '' ? '(空串)' : $info['content_type']));
        $output->writeln('Timestamp(ms)  : ' . $info['timestamp']);
        $output->writeln('资源串         : ' . $path . ($info['query_string'] !== '' ? '?' . $info['query_string'] : ''));
        $output->writeln('');
        $output->writeln('待签名字符串（\\n 为换行标记，行 5 为空行）：');
        $output->writeln('  ' . str_replace("\n", "\n  ", rtrim($info['string_readable'], "\n")));
        $output->writeln('');
        $output->writeln('X-Tsign-Open-Ca-Signature : ' . $info['signature']);
        $output->writeln('');
        $output->writeln('若与官方工具不一致，可执行 <comment>php webman esign:ping --reset-variant</comment> 后重跑 '
            . '<comment>esign:ping</comment>，让客户端自动探测其它口径。');

        return self::SUCCESS;
    }
}
