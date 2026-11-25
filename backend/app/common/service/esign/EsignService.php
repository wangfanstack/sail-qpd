<?php

namespace app\common\service\esign;

use app\common\model\esign\EsignSignFlow;
use support\Log;
use support\Redis;

/**
 * e签宝业务封装 —— 模板 / 建流程 / 取链接 / 查详情 / 下载 / 回调验签 / 有效期
 *
 * 依据：docs/分销协议e签宝接入方案-v3.2.md §11、§12、§13、§15
 */
class EsignService implements EsignProvider
{
    /**
     * 模板详情与自检缓存键前缀（必须含 env 与 template_id，避免沙箱/生产串用）
     *
     * `v2`：引入 `queryComponents=true` 后响应**多出控件信息**，缓存结构语义已变，
     * 换键避免命中旧进程写入的「无控件版本」（旧键靠 TTL 自然过期）。
     */
    private const CACHE_KEY_DETAIL = 'esign:tpl:detail:v2:%s:%s';

    /**
     * 经办人 e签宝账号ID（psnId）缓存键
     *
     * psnId 与账号一一对应且**长期不变**，故缓存 30 天，避免每次发起都多打一次接口。
     */
    private const CACHE_KEY_PSN_ID = 'esign:psn_id:%s';
    private const CACHE_KEY_CHECK  = 'esign:tpl:check:%s:%s';

    /** 模板必需的填充控件 componentKey（大小写敏感，见 §12.4 / D8） */
    public const REQUIRED_COMPONENT_KEYS = ['trueName', 'cardNo', 'startDate', 'endDate'];

    /**
     * 参与方类型：**机构（企业）**
     *
     * ⚠️ 实测结论（沙箱真实响应，**不要改回去**）：`participantType` 是
     * **1=机构、2=个人**。早期实现按「1=个人 2=机构」编写，会把平台企业
     * 填成 `psnParticipant`、把待签个人只填 `orgId`，导致创建流程失败或签署人错位。
     */
    public const PARTICIPANT_TYPE_ORG = 1;
    /** 参与方类型：**个人**（见 PARTICIPANT_TYPE_ORG 的实测说明） */
    public const PARTICIPANT_TYPE_PSN = 2;

    /** 签署方完成事件名（以 V3 文档为准，此处按大小写不敏感匹配多个别名） */
    public const EVENT_SIGNER_SIGNED = ['signer-sign-completed', 'signer_sign_completed'];
    /** 流程结束事件名 */
    public const EVENT_FLOW_FINISHED = ['sign-flow-finished', 'sign_flow_finished', 'sign-flow-finish'];

    private EsignClient $client;

    public function __construct()
    {
        $this->client = new EsignClient();
    }

    // ===================== 有效期 =====================

    /**
     * 协议有效期：起 = 发起签署当日，止 = 起 + 1 年
     *
     * **后端统一产出，禁止前端计算后传入**（防止客户端时间被篡改）。
     * 口径说明：模板控件值在创建流程时一次性填充，e签宝合同创建后不可改正文，
     * 故只能以「发起当日」起算；若业务要求按「签署完成日」，需另走补充协议。
     *
     * ⚠️ **闰日钳制（必须显式处理）**：PHP 的 `modify('+1 year')` 对 2 月 29 日会
     * **溢出为次年 3 月 1 日**（而非 2 月 28 日）。业务口径要求
     * `02-29 → 次年 02-28`，故此处显式钳制，不能直接依赖 `modify('+1 year')`。
     */
    public function buildValidityPeriod(): array
    {
        $tz = new \DateTimeZone('Asia/Shanghai');
        // 起算日必须以 Asia/Shanghai 为基准（不能用 date() 的服务器默认时区），
        // 否则服务器非 +08:00 时会在北京时间 0:00~8:00 之间把「发起当日」算错一天。
        $start = new \DateTimeImmutable('now', $tz);
        $end = $this->addOneYearClamped($start);
        return [
            'start' => $start->format('Y-m-d'),
            'end'   => $end->format('Y-m-d'),
        ];
    }

    /**
     * +1 年（闰日钳制：2/29 → 次年 2/28）
     *
     * 其余日期保持「同月同日」不变。
     */
    private function addOneYearClamped(\DateTimeImmutable $start): \DateTimeImmutable
    {
        $isLeapDay = $start->format('m-d') === '02-29';
        $end = $start->modify('+1 year');
        if ($isLeapDay) {
            // modify('+1 year') 会溢出到 03-01，钳制回 02-28
            $end = $end->setDate((int)$end->format('Y'), 2, 28);
        }
        return $end;
    }

    /**
     * 按模板控件的日期预设格式输出值
     *
     * 模板的日期类控件（`componentType=3`）带有预设格式，值必须**严格匹配**，否则：
     *
     * ```
     * code=1451012 日期控件'有效期止'格式与预设不符: yyyy年MM月dd日
     * ```
     *
     * 格式来源：模板详情 `components[].componentSpecialAttribute.dateFormat`（**Java 风格**模式串）。
     * 故**动态读取而非硬编码** —— 模板侧把格式改成 `yyyy-MM-dd` 或 `yyyy/MM/dd`，代码自动跟随。
     *
     * @param string $ymd         源值（`Y-m-d`）
     * @param string $javaPattern 模板预设的 Java 风格格式；为空时原样返回
     */
    private static function formatByDatePattern(string $ymd, string $javaPattern): string
    {
        $javaPattern = trim($javaPattern);
        if ($javaPattern === '') {
            return $ymd;
        }
        try {
            $date = new \DateTimeImmutable($ymd, new \DateTimeZone('Asia/Shanghai'));
        } catch (\Throwable $e) {
            return $ymd; // 源值异常：交给 e签宝报明确的格式错误，不在此静默改写
        }
        return $date->format(self::javaPatternToPhp($javaPattern));
    }

    /**
     * Java 日期模式 → PHP `date()` 格式
     *
     * `strtr` 按最长键优先匹配且单遍替换，故 `yyyy` 不会被 `yy` 抢先、插入的字符也不会被二次替换。
     */
    private static function javaPatternToPhp(string $pattern): string
    {
        return strtr($pattern, [
            'yyyy' => 'Y',
            'yy'   => 'y',
            'MM'   => 'm',
            'dd'   => 'd',
            'HH'   => 'H',
            'mm'   => 'i',
            'ss'   => 's',
        ]);
    }

    // ===================== 模板详情与自检 =====================

    /**
     * 模板详情（缓存于 Redis）
     */
    public function templateDetail(bool $forceRefresh = false): array
    {
        $env = EsignClient::env();
        $templateId = EsignClient::templateId();
        if ($templateId === '') {
            throw new \RuntimeException('e签宝模板 ID 未配置');
        }
        $key = sprintf(self::CACHE_KEY_DETAIL, $env, $templateId);

        if (!$forceRefresh) {
            $cached = Redis::get($key);
            if (!empty($cached)) {
                $arr = @unserialize((string)$cached);
                if (is_array($arr) && !empty($arr['components'])) {
                    return $arr;
                }
            }
        }

        $resp = $this->client->request('GET', '/v3/sign-templates/detail', [
            'signTemplateId' => $templateId,
            // ⚠️ **必须显式传 true**：该参数默认 false，不传时响应里的
            //    `independentComponents` 与 `participants[].components` **恒为 null**，
            //    表现为「模板明明配了填充控件，自检却一直报缺失控件」。
            'queryComponents' => 'true',
        ]);
        if ($resp['code'] !== 0) {
            throw new \RuntimeException('获取签署模板详情失败：' . $resp['message']);
        }

        $normalized = $this->normalizeTemplateDetail($resp['data'], $templateId);
        $ttl = (int)config('esign.template_cache_ttl', 600);
        Redis::set($key, serialize($normalized), 'ex', max(60, $ttl));
        return $normalized;
    }

    /**
     * 查询当前企业（orgId）下的签署模板列表
     *
     * 用途：`php webman esign:ping --list`。**专治「模板 ID 认错」**——
     * 模板详情页同时存在「模板ID（`signTemplateId`）」与「模板文件ID（`docs[].fileId`）」，
     * 两者都是 32 位 hex 且长得一样，肉眼无法分辨；填错时表现为
     * `code=1451026 流程模板不存在`。
     *
     * @return array<int, array{sign_template_id:string,name:string,status:int,create_time:int,update_time:int,is_current:bool}>
     */
    public function listTemplates(): array
    {
        // orgId 由 EsignClient 自动注入（GET→query）
        $resp = $this->client->request('GET', '/v3/sign-templates');
        if ($resp['code'] !== 0) {
            throw new \RuntimeException('查询签署模板列表失败：' . $resp['message']);
        }

        $current = EsignClient::templateId();
        $out = [];
        foreach ((array)($resp['data']['signTemplates'] ?? []) as $t) {
            $id = (string)($t['signTemplateId'] ?? '');
            $out[] = [
                'sign_template_id' => $id,
                'name'             => (string)($t['signTemplateName'] ?? ''),
                // 列表接口的字段名为 status（详情接口才是 signTemplateStatus），1=可用
                'status'           => (int)($t['status'] ?? 0),
                'create_time'      => (int)((int)($t['createTime'] ?? 0) / 1000),
                'update_time'      => (int)((int)($t['updateTime'] ?? 0) / 1000),
                'is_current'       => $id !== '' && $id === $current,
            ];
        }
        return $out;
    }

    /**
     * 模板详情**原始响应**（仅用于诊断：不缓存、不归一化、不回写）
     *
     * 用途：`php webman esign:ping --raw` 打印各节点的字段位置，用于核对
     * **控件与文件究竟落在哪个路径**（实测：文件在 `docs[].fileId`、
     * 控件在 `independentComponents` / `participants[].components`）。
     */
    public function templateDetailRaw(): array
    {
        $templateId = EsignClient::templateId();
        if ($templateId === '') {
            throw new \RuntimeException('e签宝模板 ID 未配置');
        }
        $resp = $this->client->request('GET', '/v3/sign-templates/detail', [
            'signTemplateId' => $templateId,
            // 诊断接口同样必须显式请求控件信息，否则 --raw 看不到控件落点
            'queryComponents' => 'true',
        ]);
        if ($resp['code'] !== 0) {
            throw new \RuntimeException('获取签署模板详情失败：' . $resp['message']);
        }
        return (array)$resp['data'];
    }

    /**
     * 模板自检：必需填充控件是否齐全
     *
     * 漏配控件会导致合同正文留空或流程创建失败（用户**阅读**用的正文走富文本，与此无关）。
     *
     * @return array{ok:bool,missing:array,message:string}
     */
    public function selfCheckTemplate(bool $forceRefresh = false): array
    {
        $env = EsignClient::env();
        $templateId = EsignClient::templateId();
        $key = sprintf(self::CACHE_KEY_CHECK, $env, $templateId);

        if (!$forceRefresh) {
            $cached = Redis::get($key);
            if (!empty($cached)) {
                $arr = @unserialize((string)$cached);
                if (is_array($arr) && array_key_exists('ok', $arr)) {
                    return $arr;
                }
            }
        }

        try {
            $detail = $this->templateDetail($forceRefresh);
        } catch (\Throwable $e) {
            $result = ['ok' => false, 'missing' => [], 'message' => '模板不可访问：' . $e->getMessage()];
            return $result; // 不缓存失败结果，便于恢复后立即通过
        }

        $keys = array_values(array_unique(array_filter(array_map(
            static fn($c) => (string)($c['componentKey'] ?? ''),
            $detail['components'] ?? []
        ))));
        $missing = array_values(array_diff(self::REQUIRED_COMPONENT_KEYS, $keys));
        $ok = empty($missing);

        $result = [
            'ok'      => $ok,
            'missing' => $missing,
            'message' => $ok ? '模板自检通过' : ('模板缺失必需控件：' . implode(' / ', $missing)),
        ];

        $ttl = (int)config('esign.template_cache_ttl', 600);
        Redis::set($key, serialize($result), 'ex', max(60, $ttl));
        if (!$ok) {
            setErrLog('[esign] 模板自检未通过：' . $result['message']);
        }
        return $result;
    }

    /**
     * 模板自检未通过时抛异常，阻断发起（避免产生正文留空的脏合同）
     *
     * @throws \RuntimeException
     */
    public function assertTemplateReady(bool $forceRefresh = false): array
    {
        $check = $this->selfCheckTemplate($forceRefresh);
        if (!$check['ok']) {
            throw new \RuntimeException($check['message']);
        }
        return $this->templateDetail($forceRefresh);
    }

    /**
     * 归一化模板详情
     *
     * ⚠️ **控件与文件的真实位置（实测沙箱响应）**：
     *   - 文件：`data.docs[].fileId`（**不是** `data.fileId`）；
     *   - 模板级独立控件：`data.independentComponents`；
     *   - 参与方控件：`data.participants[].components`。
     *
     * 早期实现只扫 `data.components` 与 `data.docs[].components`，**两条真实路径都没覆盖**，
     * 会导致「模板已配控件但自检始终不通过」。此处对四类路径全部兼容。
     */
    private function normalizeTemplateDetail(array $data, string $templateId): array
    {
        $fileId = $this->resolveFileId($data);
        $components = $this->collectComponents($data, $fileId);

        return [
            'template_id'  => (string)($data['signTemplateId'] ?? $templateId),
            // 模板名与状态：用于**确认「当前配置的模板ID」指向的是不是想要的那个模板**
            // （模板ID 与 模板文件ID 都是 32 位 hex，肉眼无法分辨，靠名称一眼识别）
            'name'         => (string)($data['signTemplateName'] ?? ''),
            'status'       => (int)($data['signTemplateStatus'] ?? 0),
            'file_id'      => $fileId,
            'participants' => (array)($data['participants'] ?? []),
            'components'   => $components,
            // 两个控件节点的**原始值**（诊断用）：`null`＝模板未配置该节点，
            // `[]`＝节点存在但无控件 —— 二者含义不同，排查时必须能区分
            'node_independent' => $data['independentComponents'] ?? null,
            'node_participant' => $this->collectParticipantComponents($data),
            'raw_keys'     => array_values(array_unique(array_filter(array_map(
                static fn($c) => (string)($c['componentKey'] ?? ''),
                $components
            )))),
        ];
    }

    /**
     * 取模板文件 ID —— 实测位于 `docs[0].fileId`（旧实现读 `data.fileId` 恒为空）
     */
    private function resolveFileId(array $data): string
    {
        foreach (['docs', 'fileList', 'files'] as $node) {
            if (!empty($data[$node][0]['fileId'])) {
                return (string)$data[$node][0]['fileId'];
            }
        }
        return (string)($data['fileId'] ?? '');
    }

    /**
     * 单独取出各参与方下的控件原始节点（诊断用，不做归一化）
     *
     * ⚠️ 必须**保留 `null` 语义**：`null`＝e签宝未返回该节点（模板未配置），
     * `[]`＝节点存在但无控件。若无脑 `(array)` 展开，会把前者显示成 `array[0]`，
     * 让排查者误以为「节点存在、只是没控件」，掩盖真实状态。
     *
     * @return array|null 所有参与方都未返回该节点时返回 null
     */
    private function collectParticipantComponents(array $data): ?array
    {
        $participants = (array)($data['participants'] ?? []);
        if (empty($participants)) {
            return null;
        }

        $out = [];
        $nodeSeen = false;
        foreach ($participants as $p) {
            $node = $p['components'] ?? null;
            if (!is_array($node)) {
                continue;
            }
            $nodeSeen = true;
            foreach ($node as $c) {
                $out[] = $c;
            }
        }
        return $nodeSeen ? $out : null;
    }

    /**
     * 汇集全部填充控件（四类路径兼容）
     *
     * 只收录带 `componentId` 或 `componentKey` 的节点，避免把无关结构误当控件。
     * 逐项回填 `fileId`（创建流程时 e签宝要求与控件同文件）。
     */
    private function collectComponents(array $data, string $defaultFileId): array
    {
        $components = [];

        $append = static function ($list, string $fileId) use (&$components): void {
            foreach ((array)$list as $c) {
                if (!is_array($c)) {
                    continue;
                }
                if (empty($c['componentId']) && empty($c['componentKey'])) {
                    continue;
                }
                if (empty($c['fileId']) && $fileId !== '') {
                    $c['fileId'] = $fileId;
                }
                $components[] = $c;
            }
        };

        // ① 顶层 components（部分版本）
        $append($data['components'] ?? [], $defaultFileId);
        // ② 模板级独立控件（实测路径）
        $append($data['independentComponents'] ?? [], $defaultFileId);
        // ③ 各参与方控件（实测路径）
        foreach ((array)($data['participants'] ?? []) as $p) {
            $append($p['components'] ?? [], $defaultFileId);
        }
        // ④ 文件节点内嵌（部分版本）
        foreach (['docs', 'fileList', 'files'] as $node) {
            foreach ((array)($data[$node] ?? []) as $item) {
                $append($item['components'] ?? [], (string)($item['fileId'] ?? $defaultFileId));
            }
        }

        return $components;
    }

    /**
     * 判定参与方是「机构」还是「个人」
     *
     * ⚠️ **实测结论（沙箱真实响应，务必不要改回去）**：`participantType` 语义是
     * **1=机构（企业）、2=个人**，与早期实现相反。
     *
     * 三重判据（互相印证）：
     *
     * | participantFlag | participantType | sealTypes | participantSetMode |
     * |---|---|---|---|
     * | 甲方（圆康运营管理…合伙企业） | `1` → **机构** | `1`（企业章） | `4`（平台自动落章） |
     * | 乙方（待填签署人） | `2` → **个人** | `3`（个人签名） | `1`（签署方自签） |
     *
     * 优先以 `orgParticipant` / `psnParticipant` 的实际取值判定（更直接的证据），
     * 两者皆空时（模板尚未绑定签署人）再回退到 `participantType`。
     */
    private function isOrgParticipant(array $p, int $type): bool
    {
        if (!empty($p['orgParticipant'])) {
            return true;
        }
        if (!empty($p['psnParticipant'])) {
            return false;
        }
        return $type === self::PARTICIPANT_TYPE_ORG;
    }

    /**
     * 刷新模板缓存（后台「改模板后必点」）
     */
    public function refreshTemplateCache(): array
    {
        Redis::del(sprintf(self::CACHE_KEY_DETAIL, EsignClient::env(), EsignClient::templateId()));
        Redis::del(sprintf(self::CACHE_KEY_CHECK, EsignClient::env(), EsignClient::templateId()));
        return $this->selfCheckTemplate(true);
    }

    /**
     * 解析机构经办人的 e签宝**账号ID**（`transactorPsnId`）
     *
     * 依据：`GET /v3/persons/identity-info`（查询个人认证信息），入参
     * `psnId` / `psnAccount` / `psnIDCardNum` **三选一**，查询优先级
     * `psnId > psnAccount > psnIDCardNum`。此处用**账号（手机号或邮箱）**换取账号ID。
     *
     * 账号取自 `ESIGN_TRANSACTOR_ACCOUNT`（经办人须为已在 e签宝注册的账号）。
     * 结果缓存 30 天（psnId 长期不变）。
     *
     * @throws \RuntimeException 未配置经办人 / 查询失败 / 账号未注册
     */
    public function resolveTransactorPsnId(?string $account = null): string
    {
        $account = trim((string)($account ?? config('esign.transactor_account', '')));
        if ($account === '') {
            throw new \RuntimeException(
                '未配置机构经办人账号（ESIGN_TRANSACTOR_ACCOUNT，手机号或邮箱）。'
                . '模板参与方设为「发起人本人」时必须指定经办人，否则报「企业参与方经办人不能为空」'
            );
        }

        $key = sprintf(self::CACHE_KEY_PSN_ID, $account);
        try {
            $cached = Redis::get($key);
            if (!empty($cached)) {
                return (string)$cached;
            }
        } catch (\Throwable $e) {
            // 缓存不可用不阻断，直接走接口
            setErrLog('读取经办人 psnId 缓存失败', $e);
        }

        $resp = $this->client->request('GET', '/v3/persons/identity-info', ['psnAccount' => $account]);
        if ($resp['code'] !== 0) {
            throw new \RuntimeException('查询经办人账号信息失败：' . $resp['message']);
        }
        $psnId = (string)($resp['data']['psnId'] ?? '');
        if ($psnId === '') {
            // 不打印完整账号，避免日志泄露联系方式
            throw new \RuntimeException('机构经办人账号未在 e签宝注册：' . hideStr($account));
        }

        try {
            Redis::set($key, $psnId, 'ex', 30 * 86400);
        } catch (\Throwable $e) {
            setErrLog('写入经办人 psnId 缓存失败', $e);
        }
        return $psnId;
    }

    // ===================== 创建流程 =====================

    /**
     * 组装「创建签署流程」的请求体（**不发送**，便于离线核对结构与排错）
     *
     * 参与方结构：**每个参与方恰好提供 `psnParticipant` / `orgParticipant` 之一**。
     * 机构方须写成 `orgParticipant:{orgId}` 嵌套；把 `orgId` 平铺在 participant 上会报
     * 「同一个参与方，个人和机构不能同时为空或同时传值」。
     *
     * @param array $params {
     *   signer_account:      手机号或邮箱（**必填**）
     *   signer_account_type: 签署账号类型 1=手机号 2=邮箱（决定通知方式，§13.3/D10）
     *   signer_name:         姓名（必填）
     *   card_no:             身份证号明文（必填，仅用于本次请求，不落库明文）
     *   title:               签署任务主题
     *   redirect_url:        签署完成回跳地址
     *   operator_account:    企业经办人账号（缺省用 signer_account 作占位，实际以模板经办人授权为准）
     *   with_notice:         是否发送通知
     * }
     * @return array 可直接发送给 e签宝的请求体（**不发送**；供 createSignFlow 与 `--dry-run` 预览共用）
     * @throws \RuntimeException
     */
    public function buildCreateBody(array $params): array
    {
        $detail = $this->assertTemplateReady();
        $templateId = EsignClient::templateId();
        $orgId = EsignClient::orgId();

        $signerAccount = (string)($params['signer_account'] ?? '');
        $accountType   = (int)($params['signer_account_type'] ?? 0);
        $signerName    = (string)($params['signer_name'] ?? '');
        $cardNo        = (string)($params['card_no'] ?? '');
        $title         = (string)($params['title'] ?? '二级分销合作协议');
        $redirectUrl   = (string)($params['redirect_url'] ?? config('esign.redirect_url', ''));
        $withNotice    = (bool)($params['with_notice'] ?? true);
        // 机构经办人账号（手机号/邮箱）；缺省回落到配置 ESIGN_TRANSACTOR_ACCOUNT
        $transactorAccount = trim((string)($params['transactor_account'] ?? ''));

        $validity = $this->buildValidityPeriod();

        // 参与方：个人签署方（身份信息用于实名匹配）+ 平台企业（模板内配置自动落章）
        $participants = [];
        foreach ($detail['participants'] as $p) {
            $participantId = (string)($p['participantId'] ?? '');
            if ($participantId === '') {
                continue;
            }
            $type = (int)($p['participantType'] ?? 0);
            if ($this->isOrgParticipant($p, $type)) {
                // 机构方（平台企业）：模板内已绑定 orgId 与印章，由模板的
                // participantSetMode=4 自动落章，**不填 psnParticipant**。
                //
                // 🔴 **必须嵌套在 `orgParticipant` 内**，不能把 `orgId` 平铺在 participant 上：
                //    平铺后该参与方既无 `psnParticipant` 也无 `orgParticipant`，e签宝报
                //      「参数错误: 同一个参与方，个人和机构不能同时为空或同时传值」
                //    （沙箱实测踩坑；结构以 sign-templates/detail 返回的 participants 为准）
                if ($orgId === '') {
                    throw new \RuntimeException('企业主体 orgId 未配置，无法组装机构参与方');
                }
                // 经办人**必填**：模板参与方设为「发起人本人」时必须指定发起方经办人，
                // 缺失时报「参数错误: 企业参与方经办人不能为空」。
                //
                // 合法配对（沙箱实测，二选一，混用会被拒）：
                //   ① `orgId`   + `transactor{transactorPsnId}`                      ← 本项目采用
                //   ② `orgName` + `transactor{transactorPsnAccount, transactorName}`
                // 采用 ①：`orgId` 无歧义；② 要求 `orgName` 与 e签宝登记名称**逐字符一致**，易错。
                $participants[] = [
                    'participantId'  => $participantId,
                    'orgParticipant' => [
                        'orgId'      => $orgId,
                        'transactor' => [
                            'transactorPsnId' => $this->resolveTransactorPsnId($transactorAccount !== '' ? $transactorAccount : null),
                        ],
                    ],
                ];
            } else {
                // 个人方（分销员）：必须提供账号 + 实名信息，e签宝据此发起实名签署
                $participants[] = [
                    'participantId'   => $participantId,
                    'psnParticipant'  => [
                        'psnAccount'     => $signerAccount,
                        'psnName'        => $signerName,
                        'psnIDCardNum'   => $cardNo,
                    ],
                ];
            }
        }
        if (empty($participants)) {
            throw new \RuntimeException('模板未配置参与方，请检查模板制作');
        }

        // 填充控件：4 项按 componentKey 填充；签署区控件不填充
        $componentValues = [
            'trueName'  => $signerName,
            'cardNo'    => $cardNo,
            'startDate' => $validity['start'],
            'endDate'   => $validity['end'],
        ];
        $components = [];
        foreach ($detail['components'] as $c) {
            $key = (string)($c['componentKey'] ?? '');
            if ($key === '' || !array_key_exists($key, $componentValues)) {
                continue;
            }
            $value = $componentValues[$key];
            // 日期控件：值必须**匹配模板预设格式**，否则 e签宝报
            //   code=1451012 日期控件'有效期止'格式与预设不符: yyyy年MM月dd日
            // 格式来自模板控件的 `componentSpecialAttribute.dateFormat`（Java 风格），
            // 故**动态读取而非硬编码**——模板改格式后代码自动跟随。
            if ($key === 'startDate' || $key === 'endDate') {
                $value = self::formatByDatePattern($value, (string)($c['componentSpecialAttribute']['dateFormat'] ?? ''));
            }
            // ⚠️ `componentId` 与 `componentKey` **只能二选一**（同时传或都为空会被拒：
            //    「componentId和componentKey不能同时传值或同时为空」）。
            //    固定用 `componentKey`：它是模板侧由我们定义、跨模板重建稳定的业务标识
            //    （与 REQUIRED_COMPONENT_KEYS 同一套契约）。
            $components[] = [
                'componentKey'   => $key,
                'componentValue' => $value,
                'fileId'         => (string)($c['fileId'] ?? $detail['file_id'] ?? ''),
            ];
        }
        if (count($components) < count(self::REQUIRED_COMPONENT_KEYS)) {
            throw new \RuntimeException('模板填充控件不完整，请先在后台刷新模板缓存并核对配置');
        }

        $signFlowConfig = [
            'signFlowTitle' => $title,
            'autoStart'     => true,
            'autoFinish'    => true,
            'signConfig'    => ['autoFillAndSubmit' => true],
            'notifyUrl'     => $this->notifyUrl(),
            'redirectConfig' => ['redirectUrl' => $redirectUrl],
        ];
        if ($withNotice) {
            // 通知方式按签署账号类型动态生成（D9/D10）：手机号→短信、邮箱→邮件；
            // 禁止硬编码单一取值（§13.3）。noticeTypes 取值以 e签宝 V3 官方文档为准，
            // 两类通知均须沙箱验证可达。
            $noticeTypes = $accountType === 2 ? '2' : '1';
            $signFlowConfig['noticeConfig'] = ['noticeTypes' => $noticeTypes];
        }

        // 本地前置校验：把 e签宝含糊的「参数错误」变成**指名道姓**的本地异常，
        // 避免带着结构错误的请求打到线上才暴露（详见 assertParticipantsWellFormed）
        $this->assertParticipantsWellFormed($participants);

        return [
            'signTemplateId' => $templateId,
            'signFlowConfig' => $signFlowConfig,
            'participants'   => $participants,
            'components'     => $components,
        ];
    }

    /**
     * 创建签署流程（组装请求体 → 发送）
     *
     * 组装逻辑见 `buildCreateBody()`；`esign:sign-demo --dry-run` 会复用前者做**离线预览**，
     * 从而在不消耗沙箱额度、不产生脏流程的前提下核对请求体结构。
     *
     * @return string signFlowId
     * @throws \RuntimeException
     */
    public function createSignFlow(array $params): string
    {
        $body = $this->buildCreateBody($params);
        $resp = $this->client->request('POST', '/v3/sign-flow/create-by-sign-template', [], $body);
        if ($resp['code'] !== 0) {
            throw new \RuntimeException('创建签署流程失败：' . $resp['message']);
        }
        $signFlowId = (string)($resp['data']['signFlowId'] ?? '');
        if ($signFlowId === '') {
            throw new \RuntimeException('创建签署流程失败：未返回 signFlowId');
        }
        return $signFlowId;
    }

    /**
     * 参与方结构校验：每个参与方**必须恰好**提供 `psnParticipant` / `orgParticipant` 之一
     *
     * ⚠️ e签宝对违规的报错是「参数错误: 同一个参与方，个人和机构不能同时为空或同时传值」——
     * 它**不告诉你是哪个 participantId 出的问题**，排查成本高。故在此前置拦截并指名。
     *
     * 两种违规：
     *  - 都为空：把 `orgId` 之类字段平铺在了 participant 上（漏了嵌套层）；
     *  - 都有值：给机构方误加了 `psnParticipant`（或反之）。
     *
     * @throws \RuntimeException
     */
    private function assertParticipantsWellFormed(array $participants): void
    {
        foreach ($participants as $p) {
            $hasPsn = !empty($p['psnParticipant']);
            $hasOrg = !empty($p['orgParticipant']);
            if ($hasPsn === $hasOrg) {
                throw new \RuntimeException(sprintf(
                    '参与方 %s 的 psnParticipant / orgParticipant 必须二选一（当前：个人=%s，机构=%s）。'
                    . '%s',
                    (string)($p['participantId'] ?? '?'),
                    $hasPsn ? '有值' : '为空',
                    $hasOrg ? '有值' : '为空',
                    $hasPsn ? '同一参与方不能同时传个人与机构' : '机构方须写成 orgParticipant:{orgId} 的嵌套结构'
                ));
            }
        }
    }

    // ===================== 签署链接 =====================

    /**
     * 获取签署链接（**不阻塞等待**：未就绪返回空串，由前端退避重试）
     *
     * @return array{sign_url:string,short_url:string}
     */
    public function getSignUrl(string $signFlowId, string $operatorAccount): array
    {
        $body = ['operator' => ['psnAccount' => $operatorAccount]];
        $resp = $this->client->request('POST', '/v3/sign-flow/' . $signFlowId . '/sign-url', [], $body);
        if ($resp['code'] !== 0) {
            // 流程刚创建时链接可能尚未就绪，此处不抛错，交由调用方按 status=0 处理
            Log::info('[esign] 获取签署链接未就绪 signFlowId=' . $signFlowId . ' msg=' . $resp['message']);
            return ['sign_url' => '', 'short_url' => ''];
        }
        return [
            'sign_url'  => (string)($resp['data']['url'] ?? $resp['data']['signUrl'] ?? ''),
            'short_url' => (string)($resp['data']['shortUrl'] ?? ''),
        ];
    }

    // ===================== 查询与下载 =====================

    /**
     * 查询流程详情并归一化状态
     *
     * @return array{status:int,finish_time:int,signers:array,raw:array}
     */
    public function queryDetail(string $signFlowId): array
    {
        $resp = $this->client->request('GET', '/v3/sign-flow/' . $signFlowId . '/detail');
        if ($resp['code'] !== 0) {
            throw new \RuntimeException('查询签署流程失败：' . $resp['message']);
        }
        $data = $resp['data'];
        $finishTime = 0;
        foreach (['finishTime', 'signFlowFinishTime', 'endTime'] as $field) {
            if (!empty($data[$field])) {
                $finishTime = $this->toTimestamp($data[$field]);
                break;
            }
        }
        return [
            'status'      => $this->mapStatus((int)($data['signFlowStatus'] ?? 0)),
            'finish_time' => $finishTime,
            'signers'     => (array)($data['signers'] ?? []),
            'raw'         => $data,
        ];
    }

    /**
     * 获取已签文件下载地址
     */
    public function getFileDownloadUrl(string $signFlowId): string
    {
        $resp = $this->client->request('GET', '/v3/sign-flow/' . $signFlowId . '/file-download-url');
        if ($resp['code'] !== 0) {
            throw new \RuntimeException('获取已签文件失败：' . $resp['message']);
        }
        return $this->extractDownloadUrl($resp['data'] ?? null, $signFlowId);
    }

    /**
     * 从「获取已签文件下载地址」响应中提取 URL
     *
     * ⚠️ **字段名不能只猜一个**：实测（测试服）该接口 `code=0` 成功返回，
     * 但取值字段名与假设不符时，`file_object` 会永远为空、用户侧永久看到
     * 「协议文件生成中」—— 且归档走队列，错误极易被掩盖。
     *
     * 提取顺序：① 已知字段名 → ② 嵌套数组（files/fileList/docs）内的 URL →
     * ③ 递归兜底（字段名无法穷举，但 URL 形态稳定：`http(s)://`）。
     * 全部失败时**抛出含实际响应字段名的异常**，让下一次日志直接给出结构，无需再猜。
     *
     * @param mixed $data e签宝返回的 `data` 节点
     * @throws \RuntimeException 无法提取时（含实际字段名，便于定位）
     */
    private function extractDownloadUrl($data, string $signFlowId): string
    {
        // `data` 直接就是 URL 字符串的情况
        if (is_string($data) && $data !== '') {
            return $data;
        }

        $arr = (array)$data;

        // ① 已知字段名（按出现概率排序）
        foreach (['fileUrl', 'url', 'downloadUrl', 'fileDownloadUrl', 'fileURL', 'ossUrl'] as $key) {
            if (!empty($arr[$key]) && is_string($arr[$key])) {
                return $arr[$key];
            }
        }

        // ② 嵌套数组（多文件场景）
        foreach (['files', 'fileList', 'docs', 'fileUrls'] as $node) {
            foreach ((array)($arr[$node] ?? []) as $item) {
                if (is_string($item) && $item !== '') {
                    return $item;
                }
                if (is_array($item)) {
                    foreach (['fileUrl', 'url', 'downloadUrl'] as $k) {
                        if (!empty($item[$k]) && is_string($item[$k])) {
                            return $item[$k];
                        }
                    }
                }
            }
        }

        // ③ 递归兜底：找第一个 http(s) URL
        $found = self::findUrlDeep($arr);
        if ($found !== '') {
            return $found;
        }

        throw new \RuntimeException('获取已签文件失败：响应中未找到下载地址'
            . '（signFlowId=' . $signFlowId
            . '，data 字段：' . (empty($arr) ? '(空)' : implode('/', array_map(
                static fn($k) => (string)$k,
                array_keys($arr)
            ))) . '）');
    }

    /**
     * 递归查找第一个 http(s) URL 字符串（用于响应字段名未知时的兜底）
     */
    private static function findUrlDeep(array $node, int $depth = 0): string
    {
        if ($depth > 3) {
            return '';
        }
        foreach ($node as $v) {
            if (is_string($v) && preg_match('#^https?://#i', $v)) {
                return $v;
            }
            if (is_array($v)) {
                $hit = self::findUrlDeep($v, $depth + 1);
                if ($hit !== '') {
                    return $hit;
                }
            }
        }
        return '';
    }

    /**
     * 下载文件二进制内容（供归档队列转存 OSS）
     *
     * @throws \RuntimeException
     */
    public function downloadFile(string $url): string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $content = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($errno !== 0 || $content === false) {
            throw new \RuntimeException('下载已签文件失败：' . $error . '(#' . $errno . ')');
        }
        if ($status !== 200 || $content === '') {
            throw new \RuntimeException('下载已签文件失败：HTTP ' . $status);
        }
        return (string)$content;
    }

    /**
     * e签宝 signFlowStatus → 本地状态映射
     *
     * e签宝：0=草稿 1=签署中 2=已完成 3=已撤销 4=已过期 5=已拒签（**以 V3 文档为准**）
     * 本地：0=创建中 1=签署中 2=已完成 3=已过期 4=已撤销 5=失败
     */
    public function mapStatus(int $esignStatus): int
    {
        return match ($esignStatus) {
            0 => EsignSignFlow::STATUS_CREATING,
            1 => EsignSignFlow::STATUS_SIGNING,
            2 => EsignSignFlow::STATUS_FINISHED,
            3 => EsignSignFlow::STATUS_REVOKED,
            4 => EsignSignFlow::STATUS_EXPIRED,
            5 => EsignSignFlow::STATUS_FAILED,
            default => EsignSignFlow::STATUS_CREATING,
        };
    }

    /**
     * 归一化回调事件名（小写、去空格）
     */
    public function normalizeAction(string $action): string
    {
        return strtolower(str_replace(' ', '-', trim($action)));
    }

    public function isFlowFinishedEvent(string $action): bool
    {
        return in_array($this->normalizeAction($action), self::EVENT_FLOW_FINISHED, true);
    }

    public function isSignerSignedEvent(string $action): bool
    {
        return in_array($this->normalizeAction($action), self::EVENT_SIGNER_SIGNED, true);
    }

    // ===================== 回调验签 =====================

    /**
     * 校验回调来源：IP 白名单 + HMAC-SHA256 签名
     *
     * 签名数据 = 时间戳字节 + query(按 key 字典序拼 value) + body 原始字节流，密钥为 appSecret。
     * ⚠️ body 必须使用**原始字节流**，禁止 json_decode 后重新序列化，否则验签必失败。
     * ⚠️ header 名与拼接口径需以 V3《签署回调通知接收说明》复核（见 §12.3）。
     */
    public function verifyNotify(array $headers, string $rawBody, array $query, string $clientIp): bool
    {
        // ① IP 白名单
        //    列表为空 = 显式跳过 IP 校验（仅联调期使用，配置见 config/esign.php），
        //    此时仍强制验签，并每次写告警便于发现「生产误配为空」。
        $whitelist = EsignClient::notifyIpWhitelist();
        if (empty($whitelist)) {
            Log::warning('[esign] 回调 IP 白名单为空，已跳过来源 IP 校验（仅允许联调期使用）');
        } elseif (!in_array($clientIp, $whitelist, true)) {
            Log::warning('[esign] 回调来源 IP 不在白名单：' . $clientIp
                . '（当前白名单：' . implode(',', $whitelist) . '）');
            return false;
        }

        $headers = $this->normalizeHeaders($headers);
        $timestamp = (string)($headers['x-tsign-open-timestamp'] ?? '');
        $signature = (string)($headers['x-tsign-open-signature'] ?? '');
        if ($timestamp === '' || $signature === '') {
            Log::warning('[esign] 回调缺少签名头');
            return false;
        }

        // 时间戳新鲜度（防重放）：允许 5 分钟偏差；时间戳可能为秒或毫秒
        $tsSec = (int)(strlen($timestamp) > 10 ? substr($timestamp, 0, 10) : $timestamp);
        if ($tsSec <= 0 || abs(time() - $tsSec) > 300) {
            Log::warning('[esign] 回调时间戳超出允许范围：' . $timestamp);
            return false;
        }

        // ② 签名比对
        ksort($query);
        $data = $timestamp . implode('', array_values($query)) . $rawBody;
        $appSecret = (string)(EsignClient::envConfig()['app_secret'] ?? '');
        $expected = hash_hmac('sha256', $data, $appSecret);

        if (!hash_equals(strtolower($expected), strtolower($signature))) {
            Log::warning('[esign] 回调验签失败');
            return false;
        }
        return true;
    }

    /**
     * header 键名统一小写
     */
    private function normalizeHeaders(array $headers): array
    {
        $out = [];
        foreach ($headers as $k => $v) {
            $key = strtolower(str_replace('_', '-', (string)$k));
            $out[$key] = is_array($v) ? (string)reset($v) : (string)$v;
        }
        return $out;
    }

    /**
     * 回调地址
     *
     * e签宝要求回调地址为**公网可访问的绝对 URL**（HTTPS），故 `ESIGN_NOTIFY_URL`
     * 必须配置为完整地址（如 `https://api.example.com/api/esign/notify`），
     * 不能配相对路径；配置校验见 EsignClient::assertEnvSafe()。
     */
    public function notifyUrl(): string
    {
        return (string)config('esign.notify_url', '');
    }

    /**
     * 时间戳归一化（兼容秒/毫秒/字符串日期）
     */
    private function toTimestamp($value): int
    {
        if (is_numeric($value)) {
            $ts = (int)$value;
            // 毫秒 → 秒
            return $ts > 9999999999 ? (int)floor($ts / 1000) : $ts;
        }
        $ts = strtotime((string)$value);
        return $ts === false ? 0 : $ts;
    }
}
