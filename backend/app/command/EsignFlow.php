<?php
/**
 * 电子签署流程排查（**只读为主**）
 *
 * 解决的问题：业务侧「已签署但状态没变」时有四种可能，肉眼无法区分：
 *   ① 从未通过 **API 路径**发起过（`esign:sign-demo` 建的流程**刻意不写业务表**，
 *      故 e签宝回调找不到归属，业务状态**永远不会**变化）；
 *   ② 发起过，但 **e签宝回调丢失**且对账任务未跑；
 *   ③ 回调到了但 **markSigned 失败**（业务已 status=2，自动对账只扫 (0,1) 不再兜底）；
 *   ④ 对账定时任务 `esign_reconcile` **未登记或未启用**（改库后没重启 Task 进程）。
 *
 * 本命令把 ①③④ 变成可见事实，而不是靠猜。
 *
 * 用法：
 *   php webman esign:flow                     # 列出本环境最近流程 + 对账任务状态
 *   php webman esign:flow --uid=394           # 只看某用户（无记录时会给出原因说明）
 *   php webman esign:flow --flow-id=xxx       # 单条流程详情 + 该流程的回调流水
 *   php webman esign:flow --uid=394 --reconcile   # 【写操作】对该用户未结束流程主动对账
 *   php webman esign:flow --check-task        # 只检查对账定时任务是否已登记并启用
 */
namespace app\command;

use app\api\service\distributor\DistributorSignService;
use app\common\model\esign\EsignNotifyLog;
use app\common\model\esign\EsignSignFlow;
use app\common\model\system\SystemSettlement;
use app\common\model\user\UserDistributor;
use app\common\service\AliyunOssService;
use app\common\service\esign\EsignClient;
use app\common\service\esign\EsignService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class EsignFlow extends Command
{
    protected static $defaultName = 'esign:flow';
    protected static $defaultDescription = '电子签署流程排查（流程记录 / 回调流水 / 对账任务 / 主动对账）';

    /** 对账定时任务的 code（见 sql/feature_esign.sql） */
    private const TASK_CODE = 'esign_reconcile';

    protected function configure(): void
    {
        $this->addOption('uid', null, InputOption::VALUE_REQUIRED, '按用户 uid 过滤')
            ->addOption('flow-id', null, InputOption::VALUE_REQUIRED, '查看单条流程（e签宝 signFlowId）')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, '列表条数上限', '20')
            ->addOption('check-task', null, InputOption::VALUE_NONE, '只检查对账定时任务登记状态')
            ->addOption('no-live', null, InputOption::VALUE_NONE, '不查询 e签宝实时状态（离线/无外网时使用）')
            ->addOption('reconcile', null, InputOption::VALUE_NONE, '【写操作】对未结束流程主动对账（会更新状态并触发业务落地）')
            ->addOption('archive', null, InputOption::VALUE_NONE, '【写操作】**同步执行归档**（绕过队列，直接暴露真实错误；用于排查「协议文件生成中」）')
            ->addOption('archive-pending', null, InputOption::VALUE_NONE, '【写操作】批量补归档：扫「已完成但 file_object 为空」的流程并同步归档')
            ->addOption('file-url', null, InputOption::VALUE_NONE, '生成签名 URL 并**实测可达性**（同时对比「直连无签名」应为 403）');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $env = EsignClient::env();
        $uid = (int)$input->getOption('uid');
        $flowId = (string)$input->getOption('flow-id');

        if ($input->getOption('check-task')) {
            $output->writeln('<info>对账定时任务检查</info>');
            $this->checkTask($output);
            return self::SUCCESS;
        }

        if ($input->getOption('archive-pending')) {
            return $this->archivePending($output);
        }

        $output->writeln('<info>电子签署流程排查</info>　环境 env=' . $env);
        $output->writeln('');

        // ---- ① 单条流程详情 ----
        if ($flowId !== '') {
            $flow = (new EsignSignFlow())->where('sign_flow_id', $flowId)
                ->where('env', $env)->whereNull('del_time')->find();
            if (empty($flow)) {
                $output->writeln('<comment>本环境（' . $env . '）没有该 signFlowId 的流程记录</comment>');
                $output->writeln('  ' . $flowId);
                $output->writeln('');
                $output->writeln('  👉 若该流程是 <comment>esign:sign-demo</comment> 创建的，属**预期**：');
                $output->writeln('     该命令刻意不写业务表，故 e签宝回调找不到归属，业务状态不会变化。');
                $output->writeln('     要真正走业务链路，请用 API 路径 POST /api/distributor/sign/create。');
                return self::SUCCESS;
            }
            $this->dumpFlow($flow, $output);
            // e签宝侧实时状态：本地状态只能反映「上次同步结果」，
            // 判定「卡在谁那里」必须看对方侧——
            // 实测场景：个人已签 ✓、企业未盖章 ✗ → 流程未完成 → 业务侧自然不能标记已签署。
            if (!$input->getOption('no-live')) {
                $this->dumpLiveStatus($flowId, $output);
            }
            $this->dumpBusinessState((int)$flow['uid'], (int)$flow['biz_type'], $output);
            $this->dumpArchiveState($flow, $output);
            $this->dumpNotifyLogs($flowId, $output);
            if ($input->getOption('file-url')) {
                return $this->dumpFileUrl($flow, $output);
            }
            if ($input->getOption('archive')) {
                return $this->archiveSync((int)$flow['id'], $output);
            }
            if ($input->getOption('reconcile')) {
                return $this->reconcile([$flow], $output);
            }
            return self::SUCCESS;
        }

        // ---- ② 流程列表 ----
        $query = (new EsignSignFlow())->where('env', $env)->whereNull('del_time');
        if ($uid > 0) {
            $query->where('uid', $uid);
        }
        // toArray()：本命令只做展示，用数组更直观（模型的时间字段获取器仍会生效）
        $rows = $query->order('id', 'desc')->limit(max(1, (int)$input->getOption('limit')))->select()->toArray();

        $output->writeln('<comment>[1/3] 签署流程记录（esign_sign_flow）</comment>'
            . ($uid > 0 ? '　uid=' . $uid : ''));
        if (empty($rows)) {
            if ($uid > 0) {
                $output->writeln('  <comment>该用户没有签署流程记录。</comment>');
                $output->writeln('');
                $output->writeln('  👉 结论：**从未通过 API 路径发起过签署**。');
                $output->writeln('     · <comment>esign:sign-demo</comment> 创建的流程刻意不写业务表 → 回调无归属 → 业务状态永不变化；');
                $output->writeln('     · 请改用 API 路径：<comment>POST /api/distributor/sign/create</comment>'
                    . '（需要姓名 + 身份证号，且走分销中心入口）。');
            } else {
                $output->writeln('  <comment>本环境暂无任何流程记录。</comment>');
            }
        } else {
            foreach ($rows as $r) {
                $output->writeln(sprintf('  #%d　uid=%d　biz=%d(%s)　status=%d(%s)　%s',
                    (int)$r['id'],
                    (int)$r['uid'],
                    (int)$r['biz_type'],
                    (int)$r['biz_type'] === EsignSignFlow::BIZ_RESIGN ? '重签' : '首次',
                    (int)$r['status'],
                    (string)(EsignSignFlow::STATUS_MAP[(int)$r['status']] ?? '?'),
                    (string)$r['sign_flow_id']));
            }

            // 「已完成但业务未落地」是自动对账的盲区（见 handleFlowFinished 注释），必须显式提示
            $stuck = [];
            foreach ($rows as $r) {
                if ((int)$r['status'] === EsignSignFlow::STATUS_FINISHED) {
                    $stuck[] = $r;
                }
            }
            if (!empty($stuck)) {
                $output->writeln('');
                $output->writeln('  <comment>提示：status=2 已完成。若业务状态仍为「待签署」，</comment>');
                $output->writeln('  <comment>说明 markSigned 未成功落地 —— 这属于自动对账的盲区（只扫 0/1），</comment>');
                $output->writeln('  <comment>用 --reconcile 或后台「主动对账」补齐。</comment>');
            }
        }
        $output->writeln('');

        // ---- ③ 对账任务 ----
        $output->writeln('<comment>[2/3] 对账定时任务</comment>');
        $this->checkTask($output);
        $output->writeln('');

        // ---- ④ 主动对账（写操作，需显式开启）----
        $output->writeln('<comment>[3/3] 主动对账</comment>');
        if (!$input->getOption('reconcile')) {
            $output->writeln('  未执行（如需执行请追加 <comment>--reconcile</comment>，会更新状态并触发业务落地）');
            return self::SUCCESS;
        }
        $targets = [];
        foreach ($rows as $r) {
            // 只对未结束流程对账（已完成但未落地的也在内，见下方说明）
            if (in_array((int)$r['status'], EsignSignFlow::STATUS_IN_PROGRESS, true)
                || (int)$r['status'] === EsignSignFlow::STATUS_FINISHED) {
                $targets[] = $r;
            }
        }
        if (empty($targets)) {
            $output->writeln('  没有需要处理的流程。');
            return self::SUCCESS;
        }
        return $this->reconcile($targets, $output);
    }

    /**
     * 逐条主动对账（复用业务服务，保证与定时任务同一套逻辑）
     *
     * @param array<int, mixed> $flows
     */
    private function reconcile(array $flows, OutputInterface $output): int
    {
        $service = new DistributorSignService();
        $fail = 0;
        foreach ($flows as $flow) {
            $id = (int)$flow['id'];
            try {
                // force=true：忽略 30s 节流（人工触发期望立即生效）
                $service->reconcileFlow($flow, true);
                $fresh = (new EsignSignFlow())->find($id);
                $output->writeln(sprintf('  <info>✓</info> #%d → status=%d(%s)',
                    $id,
                    (int)$fresh['status'],
                    (string)(EsignSignFlow::STATUS_MAP[(int)$fresh['status']] ?? '?')));
                if ((int)$fresh['status'] === EsignSignFlow::STATUS_FINISHED) {
                    // 已完成：显式再跑一次业务落地，覆盖「status=2 但业务未落地」的盲区
                    $service->handleFlowFinished($id);
                    $output->writeln('      已补触发业务落地（handleFlowFinished，内部幂等）');
                }
            } catch (\Throwable $e) {
                $fail++;
                $output->writeln('  <error>✗</error> #' . $id . ' 对账失败：' . $e->getMessage());
            }
        }
        $output->writeln('');
        $output->writeln($fail === 0 ? '<info>对账完成。</info>' : '<error>有 ' . $fail . ' 条失败，见上。</error>');
        $output->writeln('完成后请复看 GET /api/distributor/status 确认业务状态已变化。');
        return $fail === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function dumpFlow($flow, OutputInterface $output): void
    {
        $output->writeln('<comment>流程详情</comment>');
        $fields = [
            'id'                  => '本地ID',
            'uid'                 => '用户',
            'biz_type'            => '业务类型(1首次/2重签)',
            'env'                 => '环境',
            'sign_flow_id'        => 'e签宝流程ID',
            'template_id'         => '模板ID',
            'template_version'    => '协议版本',
            'signer_account'      => '签署账号',
            'signer_account_type' => '账号类型(1手机/2邮箱)',
            'signer_name'         => '签署人姓名',
            'status'              => '状态',
            'file_object'         => '已签文件objectKey',
            'last_check_time'     => '最近对账时间',
            'finish_time'         => '完成时间',
        ];
        foreach ($fields as $k => $label) {
            $v = $flow[$k] ?? '';
            if (in_array($k, ['signer_account'], true) && (string)$v !== '') {
                $v = hideStr((string)$v);
            }
            if (in_array($k, ['finish_time', 'last_check_time'], true) && (int)$v > 0) {
                $v = (int)$v . '（' . date('Y-m-d H:i:s', (int)$v) . '）';
            }
            if ($k === 'status') {
                $v = (int)$v . '（' . (string)(EsignSignFlow::STATUS_MAP[(int)$v] ?? '?') . '）';
            }
            $output->writeln(sprintf('  %-24s %s', $label, (string)$v));
        }
        $output->writeln('');
    }

    /**
     * 打印 e签宝侧实时状态与各签署方进度
     *
     * 判定「卡在谁那里」的唯一可靠依据。本地 `status` 只反映上次同步结果，
     * 无法区分「回调丢了」与「对方流程本来就没走完」。
     */
    private function dumpLiveStatus(string $flowId, OutputInterface $output): void
    {
        $output->writeln('<comment>e签宝侧实时状态</comment>');
        try {
            $detail = (new EsignService())->queryDetail($flowId);
        } catch (\Throwable $e) {
            $output->writeln('  <error>查询失败：' . $e->getMessage() . '</error>');
            return;
        }

        $output->writeln('  signFlowStatus=' . (int)$detail['status']
            . '（' . (string)(EsignSignFlow::STATUS_MAP[(int)$detail['status']] ?? '?') . '）');

        $signers = (array)$detail['signers'];
        if (empty($signers)) {
            $output->writeln('  <comment>未返回签署方明细</comment>');
            return;
        }

        $pending = [];
        $output->writeln('  签署方：');
        foreach ($signers as $s) {
            // ⚠️ `signStatus` 语义（沙箱实测，勿按直觉改）：
            //    0=未签、1=签署中、2=**已完成**。
            //    初版按 `=== 1` 判"已签"，导致已完成流程的两方都被显示成「未签」。
            $status = (int)($s['signStatus'] ?? 0);
            $done = $status === 2;
            $statusText = [
                0 => '<comment>未签</comment>',
                1 => '<comment>签署中</comment>',
                2 => '<info>已完成</info>',
            ][$status] ?? ('<comment>?(' . $status . ')</comment>');

            if ((int)($s['signerType'] ?? 0) === 1) {
                // ⚠️ signerType 0=个人 1=机构（与模板 participantType 相反）
                $org = (array)($s['orgSigner'] ?? []);
                $who = '机构 ' . (string)($org['orgName'] ?? '');
            } else {
                $acc = (array)($s['psnSigner']['psnAccount'] ?? []);
                $account = (string)($acc['accountMobile'] ?? $acc['accountEmail'] ?? '');
                $who = '个人 ' . ($account !== '' ? hideStr($account) : '');
            }

            // 印章/签署位进度：机构方常见「个人已签、企业章未盖」
            // ⚠️ `signFieldStatus`：`'0'`=未签、`'1'`=已签（个人提交后）、
            //    `'4'`=已完成（流程结束后统一置 4）。故判定「已签」用 `!= 0`，
            //    初版用 `=== 1` 会把已完成流程的 `'4'` 全算成未签。
            $total = 0;
            $signed = 0;
            foreach ((array)($s['signFields'] ?? []) as $f) {
                $total++;
                if ((int)($f['signFieldStatus'] ?? 0) !== 0) {
                    $signed++;
                }
            }

            $output->writeln(sprintf('   - %s%s　signStatus=%d　顺序=%s%s',
                $statusText,
                '　' . $who,
                $status,
                (string)($s['signOrder'] ?? '?'),
                $total > 0 ? '　签章位 ' . $signed . '/' . $total . ' 已完成' : ''));
            if (!$done) {
                $pending[] = $who;
            }
        }

        // 结论以**流程状态**为准（而非逐个签署方），否则已完成流程会被误报为「未完成」
        $output->writeln('');
        if ((int)($detail['status'] ?? 0) === EsignSignFlow::STATUS_FINISHED) {
            $output->writeln('  <info>👉 流程已完成</info>（e签宝侧双方均已签署）。');
            $output->writeln('     若业务侧仍为「待签署」，说明 markSigned 未落地 —— 追加 <comment>--reconcile</comment> 补齐。');
        } else {
            $output->writeln('  <comment>👉 流程未结束，仍有签署方未完成：'
                . (implode('、', $pending) ?: '（签署方状态异常，见上）') . '</comment>');
            $output->writeln('     业务侧**不能**标记已签署（此时状态「正常」）。');
            $output->writeln('     若为**机构方未盖章**：企业方需完成盖章（企业章 + 日期章）；');
            $output->writeln('     自动盖章的前置是「企业印章授权 / 静默授权」：');
            $output->writeln('     https://open.esign.cn/doc/opendoc/case3/glft1ckncm9397rp');
            $output->writeln('     （也可先在 e签宝控制台用企业账号**手动完成盖章**，以验证本系统链路）');
        }
        $output->writeln('');
    }

    /**
     * 打印业务侧落地结果（`user_distributor`）
     *
     * 「流程已完成」≠「业务已落地」：前者是 e签宝侧事实，后者取决于 `markSigned` 是否成功。
     * 两者必须分开看，否则会把「回调未落地」误判成「对方没签」。
     */
    private function dumpBusinessState(int $uid, int $bizType, OutputInterface $output): void
    {
        $output->writeln('<comment>业务侧落地（user_distributor）</comment>');
        $record = (new UserDistributor())->where('uid', $uid)->whereNull('del_time')
            ->field('status,zero_signed,sign_time,resign_status,resign_time')->find();
        if (empty($record)) {
            $output->writeln('  <comment>该用户没有分销员记录（未购买/未绑定）。</comment>');
            $output->writeln('');
            return;
        }

        $status = (int)($record['status'] ?? 0);
        $zeroSigned = (int)($record['zero_signed'] ?? 0);
        $resignStatus = (int)($record['resign_status'] ?? 0);

        $landed = $bizType === EsignSignFlow::BIZ_RESIGN
            ? $resignStatus === 2
            : ($status >= UserDistributor::STATUS_WAIT_TRAINING || $zeroSigned === 1);

        $output->writeln(sprintf('  status=%d　zero_signed=%d　resign_status=%d',
            $status, $zeroSigned, $resignStatus));
        $output->writeln('  落地判定：' . ($landed
            ? '<info>✅ 已落地</info>（签署结果已写入业务表）'
            : '<comment>未落地</comment>（e签宝已完成但业务未写入 → 用 --reconcile）'));
        $output->writeln('');
    }

    /**
     * 生成签名 URL 并**实测可达性**
     *
     * 用于回答「打开文件 403 是不是权限配错了」：
     *  - **直连（无签名）403 是设计要的效果**（私有读，§15.2 / §27 验收项）；
     *  - 签名 URL 应返回 200。若签名 URL 也 403，才需排查（凭证 / STS 策略 / 时钟）。
     */
    private function dumpFileUrl($flow, OutputInterface $output): int
    {
        $object = (string)($flow['file_object'] ?? '');
        if ($object === '') {
            $output->writeln('<error>该流程尚未归档（file_object 为空）</error>');
            $output->writeln('  先执行：<comment>--archive</comment>');
            return self::FAILURE;
        }

        $output->writeln('<comment>已签文件访问验证</comment>');
        $output->writeln('  objectKey：' . $object);

        try {
            $url = (new AliyunOssService())->signedGetUrl($object, 300);
        } catch (\Throwable $e) {
            $output->writeln('  <error>生成签名 URL 失败：' . $e->getMessage() . '</error>');
            return self::FAILURE;
        }

        $raw = (string)preg_replace('/\?.*$/', '', $url);
        $output->writeln('');
        $output->writeln('  签名 URL（5 分钟有效，App/后台应使用此地址）：');
        $output->writeln('  ' . $url);
        $output->writeln('');

        $signed = $this->probeUrl($url);
        $plain = $this->probeUrl($raw);
        // 206 = Partial Content（探针带 Range，属**成功**，不是错误）
        $signedOk = in_array($signed['status'], [200, 206], true);

        $output->writeln(sprintf('  签名 URL   → HTTP %s%s%s', $signed['status'],
            $signedOk ? '　<info>✓ 可访问</info>' : '　<error>✗ 异常</error>',
            $signed['reason'] !== '' ? '　错误：' . $signed['reason'] : ''));
        $output->writeln(sprintf('  直连(无签名) → HTTP %s%s%s', $plain['status'],
            $plain['status'] === 403 ? '　<info>✓ 私有读生效（预期）</info>' : '　<comment>预期为 403</comment>',
            $plain['reason'] !== '' ? '　错误：' . $plain['reason'] : ''));
        if ($signedOk) {
            $output->writeln('      内容类型：' . $signed['type']);
        }
        $output->writeln('');

        if (!$signedOk) {
            $output->writeln('  <error>签名 URL 不可访问，需排查：</error>');
            $output->writeln('   · 若为 403 SignatureDoesNotMatch：检查 sysConfig oss 的 AK/SK 与 bucket 归属是否同账号');
            $output->writeln('   · 若为 403 AccessDenied：若走 STS 临时凭证，确认其策略允许 GetObject');
            $output->writeln('   · 若为 404：objectKey 不存在（bucket_path 前缀是否一致）');
            $output->writeln('   · 若为 000/超时：originHost 不可达（内网 endpoint 在公网访问不了）');
            return self::FAILURE;
        }

        if ($plain['status'] !== 403) {
            $output->writeln('  <comment>⚠️ 直连未返回 403：bucket 可能是公开读，已签协议存在泄露风险（§15.2）</comment>');
        }
        return self::SUCCESS;
    }

    /**
     * 探测 URL（HEAD，不下载整个文件）
     *
     * @return array{status:int,type:string,size:int}
     */
    private function probeUrl(string $url): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            // 用 GET + Range 取前 1KB：既能看到 OSS 的 **XML 错误正文**（HEAD 拿不到 body），
            // 又不会真的下载整份 PDF。排查 403 时必须看到错误码
            //（SignatureDoesNotMatch / AccessDenied / RequestTimeTooSkewed ...）。
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPGET        => true,
            CURLOPT_RANGE          => '0-1023',
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $type = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $size = (int)curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
        curl_close($ch);

        $reason = '';
        if ($errno !== 0) {
            $reason = 'curl #' . $errno;
        } elseif ($status !== 200) {
            // OSS 错误为 XML：<Code>...</Code><Message>...</Message>
            if (preg_match('#<Code>([^<]+)</Code>#', (string)$body, $m)) {
                $reason = $m[1];
            }
            if (preg_match('#<Message>([^<]+)</Message>#', (string)$body, $m)) {
                $reason .= ($reason !== '' ? '：' : '') . $m[1];
            }
        }
        return [
            'status' => $status,
            'type'   => $type !== '' ? $type : '-',
            'size'   => $size,
            'reason' => $reason,
        ];
    }

    /**
     * 批量补归档：扫「已完成但 `file_object` 为空」的流程并**同步**归档
     *
     * 使用场景：归档任务曾因外部原因（最典型是**出站 IP 白名单未登记**导致 403）
     * 失败并被队列静默丢弃，此时用户在 App 侧只会看到永久「协议文件生成中」。
     * 修好外部原因后，用本命令补齐，**无需用户重新签署**。
     */
    private function archivePending(OutputInterface $output): int
    {
        $env = EsignClient::env();
        $rows = (new EsignSignFlow())->where('env', $env)
            ->where('status', EsignSignFlow::STATUS_FINISHED)
            ->where('file_object', '')
            ->whereNull('del_time')
            ->order('id', 'desc')
            ->limit(200)
            ->select()
            ->toArray();

        $output->writeln('<info>批量补归档</info>　env=' . $env);
        if (empty($rows)) {
            $output->writeln('  <info>✓</info> 没有待归档的流程（已完成流程均已归档）。');
            return self::SUCCESS;
        }

        $output->writeln('  待归档 ' . count($rows) . ' 条：');
        $ok = 0;
        $fail = 0;
        $reasons = [];
        foreach ($rows as $flow) {
            $flowId = (int)$flow['id'];
            try {
                (new DistributorSignService())->archiveSignedFile($flowId);
                $ok++;
                $output->writeln(sprintf('  <info>✓</info> #%d　%s', $flowId, (string)$flow['sign_flow_id']));
            } catch (\Throwable $e) {
                $fail++;
                $reason = $e->getMessage();
                $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
                $output->writeln(sprintf('  <error>✗</error> #%d　%s　→　%s',
                    $flowId, (string)$flow['sign_flow_id'], $reason));
            }
        }

        $output->writeln('');
        $output->writeln(sprintf('完成：成功 %d 条，失败 %d 条。', $ok, $fail));
        if (!empty($reasons)) {
            $output->writeln('失败原因分布（同一原因通常可一次性修好）：');
            foreach ($reasons as $reason => $count) {
                $output->writeln('  ' . $count . ' 条：' . $reason);
            }
            $output->writeln('');
            $output->writeln('💡 若为 <comment>IP白名单不匹配</comment>：在 e签宝开放平台 → 应用详情 → IP白名单，');
            $output->writeln('   加入**本服务器的出口 IP**（在服务器上执行 <comment>php webman esign:ping</comment> 可获取）。');
        }
        return $fail === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * 归档状态（判定「协议文件生成中」卡在哪一环）
     *
     * 归档链路：`handleFlowFinished()` → `enqueueArchive()`（Redis 队列）
     *          → 消费者 `EsignFileArchive` → `archiveSignedFile()`（下载 + 转存 OSS）→ 回写 `file_object`。
     *
     * 三处可能断裂，肉眼无法区分，故这里一次性给出：**队列积压数**（判断是否入队/是否被消费）
     * 与 `file_object`（判断是否已转存）。
     */
    private function dumpArchiveState($flow, OutputInterface $output): void
    {
        $flowId = (int)$flow['id'];
        $object = (string)($flow['file_object'] ?? '');

        $output->writeln('<comment>协议文件归档</comment>');
        if ($object !== '') {
            $output->writeln('  <info>✅ 已归档</info>　objectKey=' . $object);
            $output->writeln('');
            return;
        }

        $output->writeln('  <comment>未归档</comment>（file_object 为空 → 接口会回「协议文件生成中」）');
        if ((int)$flow['status'] !== EsignSignFlow::STATUS_FINISHED) {
            $output->writeln('  ⚠️ 流程未结束（status≠2），**不会**归档 —— 这是正常的。');
            $output->writeln('');
            return;
        }

        // 到此说明：流程已完成但未归档。区分「没投递/没消费」与「消费了但失败」
        try {
            $pending = (int)\support\Redis::llen(DistributorSignService::ARCHIVE_QUEUE);
            $output->writeln('  队列 ' . DistributorSignService::ARCHIVE_QUEUE . ' 积压：' . $pending
                . ($pending > 0 ? '　<comment>← 有任务未被消费，检查 redis_consumer_fast 进程</comment>' : ''));
        } catch (\Throwable $e) {
            $output->writeln('  <comment>读取队列长度失败：' . $e->getMessage() . '</comment>');
        }
        $output->writeln('  处理：<comment>php start.php restart -d</comment> 确认消费者进程在跑；');
        $output->writeln('        或直接同步执行归档以暴露真实错误：<comment>--archive</comment>');
        $output->writeln('');
    }

    /**
     * **同步**执行归档（绕过队列），把被队列吞掉的真实错误暴露出来
     *
     * 队列消费者失败只会按 `max_attempts` 退避重试，错误不易观察；
     * 此处直接调用同一业务方法，异常原样打印。
     */
    private function archiveSync(int $flowId, OutputInterface $output): int
    {
        $output->writeln('<comment>同步归档（--archive）</comment>');
        try {
            (new DistributorSignService())->archiveSignedFile($flowId);
            $fresh = (new EsignSignFlow())->find($flowId);
            $object = (string)($fresh['file_object'] ?? '');
            if ($object === '') {
                $output->writeln('  <comment>未产生 objectKey</comment>（可能流程未结束或已归档，方法内部直接 return）');
                return self::FAILURE;
            }
            $output->writeln('  <info>✅ 归档成功</info>　objectKey=' . $object);
            $output->writeln('  现在 GET /api/distributor/sign/file 应能返回签名 URL。');
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $output->writeln('  <error>✗ 归档失败：' . $e->getMessage() . '</error>');
            $output->writeln('  常见原因：');
            $output->writeln('   · OSS 未配置（sysConfig oss.aliyun_bucket / aliyun_oss_region 为空）');
            $output->writeln('   · e签宝「获取已签文件地址」失败（流程未真正结束/权限不足）');
            $output->writeln('   · 下载地址过期或网络不可达');
            return self::FAILURE;
        }
    }

    /**
     * 打印某流程的回调流水（判定「回调是否到达」的直接证据）
     */
    private function dumpNotifyLogs(string $flowId, OutputInterface $output): void
    {
        $logs = (new EsignNotifyLog())->where('sign_flow_id', $flowId)
            ->order('id', 'desc')->limit(50)->select()->toArray();

        $output->writeln('<comment>回调流水（esign_notify_log）</comment>');
        if (empty($logs)) {
            $output->writeln('  <comment>无回调记录</comment>');
            $output->writeln('  👉 说明 e签宝**未回调到本服务**（或回调被拒后未重试）。请检查：');
            $output->writeln('     · notifyUrl 公网可达且为 HTTPS（当前配置：'
                . (string)config('esign.notify_url', '') . '）');
            $output->writeln('     · 回调来源 IP 白名单（默认测试 47.96.79.204）是否已按实际出口调整');
            $output->writeln('     · 对账兜底是否在跑（见上方任务检查）');
            return;
        }
        foreach ($logs as $l) {
            // ⚠️ `create_time` 已被 `TimestampModel::getCreateTimeAttr()` 格式化为
            //    **日期字符串**，不能再做 `(int)$v / 1000` 运算 ——
            //    `(int)'2026-10-10 16:38:43'` = 2026，除 1000 后 date() 会显示 **1970-01-01**。
            $output->writeln(sprintf('  %s　action=%s　verify_ok=%d　signer_ref=%s',
                (string)($l['create_time'] ?? ''),
                (string)$l['action'],
                (int)$l['verify_ok'],
                (string)$l['signer_ref']));
        }
        $output->writeln('');
    }

    /**
     * 对账定时任务登记与启用状态
     *
     * 未登记 / status != 1 时，回调丢失将**无人兜底**（业务状态永久停留在待签署）。
     * 注意：改 `system_settlement` 后须重启 Task 进程才会重新注册 crontab。
     */
    private function checkTask(OutputInterface $output): void
    {
        try {
            $task = (new SystemSettlement())->where('code', self::TASK_CODE)->find();
        } catch (\Throwable $e) {
            $output->writeln('  <error>查询失败：' . $e->getMessage() . '</error>');
            return;
        }

        if (empty($task)) {
            $output->writeln('  <error>✗ 未登记</error>（system_settlement 中无 code=' . self::TASK_CODE . '）');
            $output->writeln('    处理：执行 <comment>sql/feature_esign.sql</comment> 中该任务的 INSERT 语句，'
                . '然后重启 Task 进程。');
            return;
        }

        $status = (int)($task['status'] ?? 0);
        $space = (int)($task['settle_space'] ?? 0);
        $output->writeln(sprintf('  %s code=%s　status=%d　间隔=%d 秒',
            $status === 1 ? '<info>✓ 已登记且启用</info>' : '<error>✗ 已登记但未启用(status≠1)</error>',
            self::TASK_CODE,
            $status,
            $space));
        if ($status !== 1) {
            $output->writeln('    处理：把 status 置为 1 并重启 Task 进程。');
        }
    }
}
