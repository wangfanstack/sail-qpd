<?php
/**
 * 分销协议 e签宝接入 —— 自检测试
 * ---------------------------------------------------------------------------
 * 依据：docs/分销协议e签宝接入方案-v3.2.md
 *
 * 目标：在不依赖数据库 / Redis / e签宝网络的前提下，锁定**评审阻塞项与硬约束**，
 *      防止后续改动把它们改回去。覆盖：
 *   A. CryptoService 加解密与脱敏（可运行）
 *   B. 有效期与状态映射等纯逻辑（可运行）
 *   C. 阻断性不变量（源码级断言）
 *        C1 markSigned 保留 0 元 zero_signed 分支          （评审 R-01）
 *        C2 bizType 判定优先于 status                       （重签死循环根因）
 *        C3 重签不触碰状态机（不改 status / 不调 reconcile）
 *        C4 重签不覆盖首次签署留痕 ext
 *        C5 落位兜底保护（禁止直接推进 0 元给 status）
 *        C6 回调验签：body 原始字节 + 恒定时间比较 + 无 eventId
 *        C7 env 隔离（沙箱不写业务表 / 流程按 env 查找）
 *        C8 归档私有读（禁止 publicUrl）
 *        C9 重签标记三重排除（含排除 e签宝新签署用户）
 *   D. DDL 与路由登记
 *
 * 退出码：0 = 全部通过，1 = 存在失败用例
 * ---------------------------------------------------------------------------
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

// 工程全局函数（含 hideStr / msectime / setErrLog 等）由 webman 启动时加载，
// **不在 composer autoload 里**，纯单测环境需手动引入，否则调用这些函数会报
// 「Call to undefined function app\xxx\hideStr()」——是测试环境缺口，非生产 bug。
$globalFunctions = dirname(__DIR__) . '/app/functions.php';
if (is_file($globalFunctions)) {
    require_once $globalFunctions;
}

use app\common\service\CryptoService;
use app\common\service\esign\EsignClient;
use app\common\service\esign\EsignService;
use app\common\model\esign\EsignSignFlow;

$passed = 0;
$failed = 0;
$errors = [];

function ok(string $label, bool $cond, string $detail = ''): void
{
    global $passed, $failed, $errors;
    if ($cond) {
        $passed++;
        echo "  [OK] {$label}" . PHP_EOL;
    } else {
        $failed++;
        $msg = "[FAIL] {$label}" . ($detail !== '' ? "  -- {$detail}" : '');
        $errors[] = $msg;
        echo "  {$msg}" . PHP_EOL;
    }
}

function read_src(string $relative): string
{
    $path = dirname(__DIR__) . '/' . $relative;
    return is_file($path) ? (string)file_get_contents($path) : '';
}

function section(string $title): void
{
    echo PHP_EOL . '=== ' . $title . ' ===' . PHP_EOL;
}

/**
 * 注入配置项（不依赖 .env 与数据库）
 *
 * webman 的 Config 类只提供 load/get，没有 set；这里通过反射写入其 protected
 * 静态 $config，仅用于测试隔离，不污染生产代码。
 */
function set_config(string $key, $value): void
{
    static $prop = null;
    if ($prop === null) {
        $ref = new ReflectionClass(\Webman\Config::class);
        $prop = $ref->getProperty('config');
        $prop->setAccessible(true);
    }
    $config = (array)$prop->getValue();
    $config[$key] = $value;
    $prop->setValue(null, $config);
}

// ===========================================================================
// 0. 注入测试用配置（不依赖 .env）
// ===========================================================================
set_config('crypto', [
    'key'    => str_repeat('K', 32),
    'cipher' => 'aes-256-gcm',
    'prefix' => 'v1:',
]);
set_config('esign', ['env' => 'prod']);

// ===========================================================================
// A. CryptoService
// ===========================================================================
section('A. CryptoService 加解密与脱敏');

$idCard = '310101199001011234';
$cipher = CryptoService::encrypt($idCard);

ok('密文带版本前缀 v1:', str_starts_with($cipher, 'v1:'), $cipher);
ok('密文不含明文', !str_contains($cipher, $idCard));
ok('解密可还原', CryptoService::decrypt($cipher) === $idCard);
ok('isEncrypted 判定密文为真', CryptoService::isEncrypted($cipher) === true);
ok('isEncrypted 判定明文为假', CryptoService::isEncrypted($idCard) === false);
ok('相同明文两次加密结果不同（随机 IV）', CryptoService::encrypt($idCard) !== $cipher);

// 篡改密文必须解密失败（GCM 认证标签）
$raw = base64_decode(substr($cipher, 3));
$raw[20] = chr(ord($raw[20]) ^ 0xFF);
$tampered = 'v1:' . base64_encode($raw);
$threw = false;
try {
    CryptoService::decrypt($tampered);
} catch (\Throwable $e) {
    $threw = true;
}
ok('篡改密文解密抛异常', $threw);

// 脱敏
ok('明文脱敏保留前3后4', CryptoService::maskPlain($idCard) === '310***********1234', CryptoService::maskPlain($idCard));
ok('密文脱敏（先解密）', CryptoService::maskIdCard($cipher) === '310***********1234');
ok('空值脱敏返回空串', CryptoService::maskIdCard('') === '');

// 密钥缺失必须抛错（禁止降级明文）
set_config('crypto', ['key' => '', 'cipher' => 'aes-256-gcm', 'prefix' => 'v1:']);
$threw = false;
try {
    CryptoService::encrypt($idCard);
} catch (\Throwable $e) {
    $threw = true;
}
ok('密钥缺失时加密抛异常（不降级明文）', $threw);
set_config('crypto', ['key' => str_repeat('K', 32), 'cipher' => 'aes-256-gcm', 'prefix' => 'v1:']);

// ===========================================================================
// B. 纯逻辑
// ===========================================================================
section('B. 有效期与状态映射');

$service = new EsignService();

$period = $service->buildValidityPeriod();
ok('有效期起为 yyyy-MM-dd', (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $period['start']), $period['start']);
ok('有效期止为 yyyy-MM-dd', (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $period['end']), $period['end']);
ok('有效期起为当日', $period['start'] === date('Y-m-d'), $period['start']);
$expectEnd = (new DateTimeImmutable(date('Y-m-d'), new DateTimeZone('Asia/Shanghai')))->modify('+1 year')->format('Y-m-d');
ok('有效期止 = 起 + 1 年', $period['end'] === $expectEnd, $period['end']);

// 闰日边界：直接测试生产代码的私有钳制方法（PHP 原生 +1 year 会溢出为 03-01）
$ref = new ReflectionMethod(EsignService::class, 'addOneYearClamped');
$ref->setAccessible(true);
$tz = new DateTimeZone('Asia/Shanghai');
$leapEnd = $ref->invoke($service, new DateTimeImmutable('2028-02-29', $tz))->format('Y-m-d');
ok('闰日 02-29 → 次年 02-28（已钳制）', $leapEnd === '2029-02-28', $leapEnd);
$normalEnd = $ref->invoke($service, new DateTimeImmutable('2026-10-09', $tz))->format('Y-m-d');
ok('非闰日保持同月同日', $normalEnd === '2027-10-09', $normalEnd);
$leapYearEnd = $ref->invoke($service, new DateTimeImmutable('2027-02-28', $tz))->format('Y-m-d');
ok('02-28 不误钳制（次年为平年仍是 02-28）', $leapYearEnd === '2028-02-28', $leapYearEnd);

// 状态映射（e签宝 → 本地）
ok('映射 0=创建中', $service->mapStatus(0) === EsignSignFlow::STATUS_CREATING);
ok('映射 1=签署中', $service->mapStatus(1) === EsignSignFlow::STATUS_SIGNING);
ok('映射 2=已完成', $service->mapStatus(2) === EsignSignFlow::STATUS_FINISHED);
ok('映射 3=已撤销', $service->mapStatus(3) === EsignSignFlow::STATUS_REVOKED);
ok('映射 4=已过期', $service->mapStatus(4) === EsignSignFlow::STATUS_EXPIRED);
ok('映射 5=失败', $service->mapStatus(5) === EsignSignFlow::STATUS_FAILED);

// 事件名归一化（大小写/分隔符不敏感）
ok('流程结束事件识别（连字符）', $service->isFlowFinishedEvent('sign-flow-finished'));
ok('流程结束事件识别（下划线）', $service->isFlowFinishedEvent('SIGN_FLOW_FINISHED'));
ok('非结束事件不误判', !$service->isFlowFinishedEvent('signer-sign-completed'));
ok('签署方完成事件识别', $service->isSignerSignedEvent('signer-sign-completed'));

// ===========================================================================
// C. 阻断性不变量（源码级）
// ===========================================================================
section('C. 阻断性不变量');

$distributorService = read_src('app/api/service/distributor/DistributorService.php');
$signService = read_src('app/api/service/distributor/DistributorSignService.php');
$notifyCtrl = read_src('app/api/controller/esign/EsignNotifyController.php');
$esignService = read_src('app/common/service/esign/EsignService.php');
$adminService = read_src('app/admin/service/esign/EsignSignFlowService.php');
$gateService = read_src('app/common/service/distributor/AgreementGateService.php');

// C1 markSigned 保留 0 元分支
ok('C1 markSigned 存在 isZeroSign 判定', str_contains($distributorService, '$isZeroSign = (int)($signUser[\'is_zero_distributor\']'),
    'markSigned 必须保留 0 元未升级态判定（评审 R-01）');
ok('C1 0 元分支仅置 zero_signed（不推进 status）',
    str_contains($distributorService, "'zero_signed' => 1,") && str_contains($distributorService, '0 元阶段签署'),
    '0 元签署必须只置 zero_signed=1 且 status 保持 1');

// C2 bizType 优先于 status
$posBiz = strpos($distributorService, 'if ($bizType === EsignSignFlow::BIZ_RESIGN)');
$posStatus = strpos($distributorService, 'if ((int)$record[\'status\'] >= UserDistributor::STATUS_WAIT_TRAINING)');
ok('C2 bizType 判定位于 status 幂等判定之前', $posBiz !== false && $posStatus !== false && $posBiz < $posStatus,
    '顺序颠倒会让 0 元用户重签被首次分支幂等吞掉（死循环）');

// C3 重签不触碰状态机
$resignBlock = '';
if (preg_match('/private function markResigned.*?\n    }/s', $distributorService, $m)) {
    $resignBlock = $m[0];
}
ok('C3 markResigned 已实现', $resignBlock !== '');
ok('C3 重签不置 status', !str_contains($resignBlock, "'status' =>"));
ok('C3 重签不调 reconcileAndRegister', !str_contains($resignBlock, 'reconcileAndRegister'));
ok('C3 重签置 resign_status=2', str_contains($resignBlock, "'resign_status' => 2"));

// C4 重签不覆盖首次留痕
ok('C4 writeReadLog 支持 isResign 参数', str_contains($distributorService, 'bool $isResign = false'));
ok('C4 重签不覆盖 ext', str_contains($distributorService, 'if (!$isResign && $signFlowId !== '),
    '重签必须仅刷新 update_time，不覆盖首次 ext');

// C5 落位兜底保护
ok('C5 存在落位兜底方法', str_contains($distributorService, 'compensateZeroFallIfNeeded'));
ok('C5 兜底在推进 status 之前调用', strpos($distributorService, '$this->compensateZeroFallIfNeeded($uid, $record)')
    < strpos($distributorService, "'status'      => UserDistributor::STATUS_WAIT_TRAINING,"));
ok('C5 兜底委托 ZeroDistributorService', str_contains($distributorService, 'ZeroDistributorService::settleAfterFall'));
ok('C5 落位逻辑已抽取为公共服务（无重复实现）',
    str_contains(read_src('app/common/service/distributor/ZeroDistributorService.php'), 'settleAfterFall')
    && substr_count(read_src('app/queue/redis/bonus/CheckBonus.php'), 'ZeroDistributorService::settleAfterFall') >= 1,
    'CheckBonus 必须委托公共服务，避免逻辑复制漂移');

// C6 回调验签
ok('C6 使用原始字节流验签', str_contains($esignService, 'rawBody') || str_contains($esignService, '$rawBody'));
ok('C6 恒定时间比较', str_contains($esignService, 'hash_equals'));
ok('C6 时间戳新鲜度校验', str_contains($esignService, 'abs(time() - $tsSec) > 300'));
ok('C6 IP 白名单校验', str_contains($esignService, 'notifyIpWhitelist'));
ok('C6 代码未把 eventId 当作幂等字段', !str_contains($notifyCtrl, "\$data['eventId']")
    && !str_contains($esignService, "\$data['eventId']"),
    '官方回调无 eventId 字段，不可用其去重（评审 R-02）');
ok('C6 幂等键为 sign_flow_id+action+signer_ref',
    str_contains($notifyCtrl, 'buildSignerRef') && str_contains($notifyCtrl, 'accountId'));

// C7 env 隔离
// v3.2 修订：守卫由「env 直判」改为统一判据 shouldWriteBusiness（沙箱按 uid 白名单放行），
// 详见 O 节与方案 §11.2。
ok('C7 markSigned 有沙箱守卫（统一判据）',
    str_contains($distributorService, 'EsignClient::shouldWriteBusiness($uid)'));
ok('C7 创建入口有沙箱 uid 白名单校验',
    str_contains($signService, 'shouldWriteBusiness($uid)')
        && str_contains($signService, '当前环境未开放签署'));
ok('C7 流程按 env 查找', str_contains($notifyCtrl, "->where('env', \$env)"));
ok('C7 进行中流程复用限定 biz_type + env',
    str_contains($signService, "->where('biz_type', \$signType)") && str_contains($signService, "->where('env', \$env)"));

// C8 归档私有读
$signServiceSrc = $signService;
ok('C8 归档不使用公开读 URL', !str_contains($signServiceSrc, '->publicUrl('));
ok('C8 归档使用私有读签名 URL', str_contains($signServiceSrc, 'signedGetUrl'));
ok('C8 归档前缀为 esign/{env}', str_contains($signServiceSrc, "'esign/' . \$env"));
ok('C8 已签文件接口限本人', str_contains($signServiceSrc, 'getSignedFile') && str_contains($signServiceSrc, "->where('uid', \$uid)"));

// C9 重签标记三重排除
ok('C9 标记含签署留痕 EXISTS', str_contains($adminService, 'EXISTS (SELECT 1 FROM `document_read_log` d'));
ok('C9 标记排除 e签宝新签署用户', str_contains($adminService, 'NOT EXISTS (SELECT 1 FROM `esign_sign_flow` f'),
    '缺少该条件会把上线后新签署用户误标为重签（v3.2 第 2 点修改）');
ok('C9 支持 dry-run 预览', str_contains($adminService, "'dry_run'      => true"));
ok('C9 标记后清门禁缓存', str_contains($adminService, 'AgreementGateService::invalidate'));

// 门禁判定顺序
ok('C10 门禁豁免前置', strpos($gateService, "'agreement_exempt'") < strpos($gateService, "'resign_status'"));
ok('C10 门禁 fail-closed', str_contains($gateService, '按无效处理'));
ok('C10 门禁不含到期判断', !str_contains($gateService, 'finish_time') && !str_contains($gateService, 'expire'));

// 邀请 / 开班课 接入门禁
$userDistModel = read_src('app/common/model/user/UserDistributor.php');
ok('C11 邀请资格接入门禁', str_contains($userDistModel, 'isEligibleInviter') && str_contains($userDistModel, 'AgreementGateService::hasValidAgreement'));
ok('C11 开班课准入接入门禁', substr_count($userDistModel, 'AgreementGateService::hasValidAgreement') >= 2);

// ===========================================================================
// D. DDL 与路由
// ===========================================================================
section('D. DDL 与路由登记');

$ddl = read_src('sql/feature_esign.sql');
ok('D1 esign_sign_flow 表存在', str_contains($ddl, 'CREATE TABLE IF NOT EXISTS `esign_sign_flow`'));
ok('D1 uk_sign_flow_id 唯一键', str_contains($ddl, 'UNIQUE KEY `uk_sign_flow_id`'));
ok('D1 存在 env 字段', str_contains($ddl, "`env`                 varchar(16)"));
ok('D1 存 file_object 而非 URL', str_contains($ddl, 'file_object') && !str_contains($ddl, '`file_url`'));
ok('D2 esign_notify_log 表存在', str_contains($ddl, 'CREATE TABLE IF NOT EXISTS `esign_notify_log`'));
ok('D2 uk_dedup 唯一键', str_contains($ddl, 'UNIQUE KEY `uk_dedup` (`sign_flow_id`,`action`,`signer_ref`)'));
ok('D3 user_distributor 新增 resign_status', str_contains($ddl, 'ADD COLUMN `resign_status`'));
ok('D3 user_distributor 新增 agreement_exempt', str_contains($ddl, 'ADD COLUMN `agreement_exempt`'));
ok('D3 document_read_log 新增 ext', str_contains($ddl, 'ADD COLUMN `ext` varchar(64)'));
ok('D3 users.card_no 扩容至 255', str_contains($ddl, 'MODIFY COLUMN `card_no` varchar(255)'));
ok('D3 含豁免回填 SQL', str_contains($ddl, 'agreement_exempt = 1'));
ok('D3 登记对账定时任务', str_contains($ddl, "'esign_reconcile'"));

$apiRoute = read_src('app/api/route/distributor.php');
ok('D4 新增 sign/create 路由', str_contains($apiRoute, "'/sign/create'"));
ok('D4 新增 sign/status 路由', str_contains($apiRoute, "'/sign/status'"));
ok('D4 新增 sign/file 路由', str_contains($apiRoute, "'/sign/file'"));

$esignRoute = read_src('app/api/route/esign.php');
ok('D5 回调路由存在', str_contains($esignRoute, "'/notify'"));
ok('D5 回调路由不挂 Token 鉴权中间件', !str_contains($esignRoute, 'ApiTokenCheck::class'),
    '回调免 Token，来源校验由 IP 白名单 + 验签承担');

$adminRoute = read_src('app/admin/route/esign.php');
foreach (['adminEsignFlowList', 'adminEsignFlowFile', 'adminEsignFlowIdcard', 'adminEsignResignMark', 'adminEsignExemptSet', 'adminEsignTemplateRefresh'] as $name) {
    ok("D6 后台路由登记权限码 {$name}", str_contains($adminRoute, $name));
}

$adminMenus = read_src('sql/feature_esign_admin_menus.sql');
ok('D7 菜单脚本登记权限码', str_contains($adminMenus, 'adminEsignFlowIdcard'));
ok('D7 菜单脚本幂等（NOT EXISTS 守卫）', str_contains($adminMenus, 'WHERE NOT EXISTS'));

// 旧接口不再写入
$distCtrl = read_src('app/api/controller/distributor/DistributorController.php');
ok('D8 旧签署接口返回引导错误且不写入',
    str_contains($distCtrl, '请升级至最新版本') && !str_contains($distCtrl, 'signCommitment((int)$this->userId)'));

// TimeQueue 分发表
ok('D9 TimeQueue 已接入对账任务', str_contains(read_src('app/queue/redis/fast/TimeQueue.php'), "case 'esign_reconcile':"));

// 归档队列消费者
$consumer = read_src('app/queue/redis/fast/EsignFileArchive.php');
ok('D10 归档消费者队列名正确', str_contains($consumer, "public \$queue = 'esign-archive-queue'"));
ok('D10 消费者实现 Consumer 接口', str_contains($consumer, 'implements Consumer'));

// ===========================================================================
// E. 管理后台页面（视图 + JS + 权限码）
// ===========================================================================
section('E. 管理后台页面');

$viewBase = 'app/admin/view/esign/esign_sign_flow/';
$viewIndex = read_src($viewBase . 'index.html');
$viewResign = read_src($viewBase . 'resign.html');
$viewExempt = read_src($viewBase . 'exempt.html');
$adminJs = read_src('public/static/admin/js/esign/esign_sign_flow.js');
$adminSvc = read_src('app/admin/service/esign/EsignSignFlowService.php');

// E1 视图文件（路径须与 parseActionPath() 一致：app/{app}/view/{controller}/{action}.html）
ok('E1 签署记录页视图存在且引用 fetch', $viewIndex !== '' && str_contains($viewIndex, 'id="currentTable"'));
ok('E1 重签管理页视图存在', $viewResign !== '' && str_contains($viewResign, 'resignStatsBox'));
ok('E1 协议豁免页视图存在', $viewExempt !== '' && str_contains($viewExempt, 'id="currentTable"'));

// E2 JS 文件（路径须与 BaseController::viewInit 的 thisControllerJsPath 一致）
ok('E2 JS 位于 admin/js/esign/esign_sign_flow.js', $adminJs !== '');
ok('E2 JS 为 AMD 模块', str_contains($adminJs, 'define([], function ()'));
ok('E2 JS 导出 Controller.index', str_contains($adminJs, 'index: function ()'));
ok('E2 JS 导出 Controller.resign', str_contains($adminJs, 'resign: function ()'));
ok('E2 JS 导出 Controller.exempt', str_contains($adminJs, 'exempt: function ()'));
ok('E2 JS 未挂全局 $（取局部别名）', str_contains($adminJs, 'var $ = layui.$ || layui.jquery;'));

// E3 后端列表须遵循框架 filter/op 搜索协议（否则搜索表单无效）
ok('E3 服务层解析 filter/op', substr_count($adminSvc, "json_decode((string)(\$params['filter']") >= 3,
    '三个列表均须解析框架提交的 filter/op');
ok('E3 服务层提供搜索条件构建', str_contains($adminSvc, 'buildSearchCondition'));
ok('E3 时间区间按毫秒/秒区分处理', str_contains($adminSvc, 'applyRangeCondition'));
$adminCtrl = read_src('app/admin/controller/esign/EsignSignFlowController.php');
ok('E3 控制器透传 filter/op', substr_count($adminCtrl, "\$get['filter']") >= 3);

// E4 权限码：视图 data-auth-* ↔ JS auth ↔ 路由 name ↔ 菜单 SQL 四方一致
$authKeysUsedInViews = [];
foreach (['index' => $viewIndex, 'resign' => $viewResign, 'exempt' => $viewExempt] as $src) {
    if (preg_match_all('/data-auth-([a-z]+)="/', $src, $m)) {
        foreach ($m[1] as $k) {
            $authKeysUsedInViews[$k] = true;
        }
    }
}
ok('E4 视图含权限标记', count($authKeysUsedInViews) >= 9, implode(',', array_keys($authKeysUsedInViews)));
foreach (array_keys($authKeysUsedInViews) as $k) {
    ok("E4 JS 使用权限标记 auth:'{$k}'", str_contains($adminJs, "auth: '" . $k . "'") || str_contains($adminJs, "hasAuth('" . $k . "')"));
}

// 所有权限码（路由 name）须在菜单 SQL 中登记，否则 AuthRoleCheck 直接 403
$permissionCodes = [
    'adminEsignFlowList', 'adminEsignFlowDetail', 'adminEsignFlowReissue', 'adminEsignFlowReconcile',
    'adminEsignFlowFile', 'adminEsignFlowIdcard', 'adminEsignResignList', 'adminEsignResignStats',
    'adminEsignResignMark', 'adminEsignResignCancel', 'adminEsignExemptList', 'adminEsignExemptSet',
    'adminEsignTemplateRefresh', 'adminEsignUserSearch',
];
foreach ($permissionCodes as $code) {
    ok("E5 路由登记 {$code}", str_contains($adminRoute, $code));
    ok("E5 菜单 SQL 登记 {$code}", str_contains($adminMenus, "'{$code}'"),
        '未登记到 system_menus 会被 AuthRoleCheck 拒绝');
}

// E6 敏感接口的审计与裁剪
ok('E6 身份证号明文查看写审计', str_contains($adminSvc, "audit('esign_flow_idcard'"));
ok('E6 已签文件查看写审计', str_contains($adminSvc, "audit('esign_flow_file'"));
// 列表须剥离 objectKey 与短链，且不得下发文件地址（取文件只能走带审计的 viewFile）
$flowListBlock = '';
if (preg_match('/public function getFlowList.*?\n    }/s', $adminSvc, $m)) {
    $flowListBlock = $m[0];
}
ok('E6 列表方法可定位', $flowListBlock !== '');
ok('E6 列表不下发文件地址', $flowListBlock !== '' && !str_contains($flowListBlock, 'file_url'));
ok('E6 列表剥离 objectKey 与短链', str_contains($flowListBlock, "unset(\$item['file_object'], \$item['short_url']"));
ok('E6 用户查询不返回身份证号', !str_contains($adminSvc, "field('id,username,nick_name,mobile,email,level_v,is_distributor,is_zero_distributor,card_no')"));

// ===========================================================================
// F. 库结构依赖（防「列不存在」在热路径 500）
// ===========================================================================
section('F. 库结构依赖');

// 门禁在邀请资格 / 开班课热路径上，且**没有 try/catch 兜底**：
// 只许选取实际使用的字段，多选一个未使用的列 = 多一个「列不存在即 500」的失败面
$gateFieldCall = '';
if (preg_match("/->field\('([^']+)'\)/", $gateService, $m)) {
    $gateFieldCall = $m[1];
}
ok('F1 门禁 field() 可定位', $gateFieldCall !== '', $gateFieldCall);
$gateFields = array_filter(array_map('trim', explode(',', $gateFieldCall)));
$gateBody = preg_replace('/.*?private static function compute/s', '', $gateService);
$gateBody = $gateBody !== null ? $gateBody : '';
foreach ($gateFields as $f) {
    // compute() 内必须真的用到该字段（$record['字段名']）
    ok("F1 门禁所选字段 {$f} 确有使用", str_contains($gateBody, "['{$f}']"),
        '未使用的列不应出现在 field() 中，否则该列缺失会让邀请/开班课直接 500');
}
ok('F1 门禁不依赖 0 元字段 zero_signed', !in_array('zero_signed', $gateFields, true));

// 后台列表：库结构缺失时给出可执行指引，而非只回「操作异常」
ok('F2 后台提供库结构错误翻译', str_contains($adminSvc, 'dbFailMessage'));
ok('F2 翻译包含缺失迁移指引',
    str_contains($adminSvc, 'add_zero_distributor_fields_20260924_100000.sql')
    && str_contains($adminSvc, 'feature_esign.sql'));
ok('F2 三个列表均使用该翻译', substr_count($adminSvc, '$this->dbFailMessage($e)') >= 3);

// IP 白名单须可由 env 配置（本地/隧道联调时能临时放行），且默认保持官方 IP
$esignCfg = read_src('config/esign.php');
ok('F4 IP 白名单可由 env 覆盖',
    str_contains($esignCfg, 'ESIGN_NOTIFY_IP_WHITELIST_PROD')
    && str_contains($esignCfg, 'ESIGN_NOTIFY_IP_WHITELIST_SANDBOX'));
ok('F4 IP 白名单默认仍为官方 IP',
    str_contains($esignCfg, "'118.31.35.8'") && str_contains($esignCfg, "'47.96.79.204'"));
ok('F4 白名单为空时跳过校验但写告警',
    str_contains($esignService, '回调 IP 白名单为空，已跳过来源 IP 校验'));
ok('F4 白名单非空时记录实际来源 IP（便于排查）',
    str_contains($esignService, '回调来源 IP 不在白名单'));

// 0 元字段的读取须容错（列缺失时为 null，不得触发未定义索引）
foreach ([
    'app/api/service/distributor/DistributorService.php' => 'markSigned',
    'app/api/service/distributor/DistributorSignService.php' => '签署编排',
] as $file => $label) {
    $src = read_src($file);
    // 取整型比较时必须带 ?? 0 兜底
    $bad = preg_match_all("/\(int\)\\\$record\['zero_signed'\]/", $src);
    ok("F3 {$label} 读取 zero_signed 带 ?? 兜底", $bad === 0,
        '缺列时模型属性为 null，(int)null 虽为 0，但显式 ?? 0 更稳且可读');
}

// ===========================================================================
// G. 请求签名（运行时校验待签名字符串结构）
// ===========================================================================
section('G. 请求签名');

// 注入一套可用的 esign 配置（debugSignature 只读配置，不发网络请求）
set_config('esign', [
    'env'  => 'prod',
    'envs' => [
        'prod' => [
            'host'        => 'https://openapi.esign.cn',
            'app_id'      => 'TEST_APP_ID',
            'app_secret'  => 'TEST_APP_SECRET',
            'org_id'      => 'TEST_ORG_ID',
            'template_id' => 'TPL_123',
        ],
    ],
]);

$client = new EsignClient();
$path = '/v3/sign-templates/detail';
$query = ['signTemplateId' => 'TPL_123'];

// ---- GET（默认变体 V0：官方实测口径）----
$getInfo = $client->debugSignature('GET', $path, $query, null, 0);
$getLines = explode("\n", $getInfo['string_to_sign']);

ok('G1 待签串为 6 行', count($getLines) === 6, '实际 ' . count($getLines) . ' 行');
ok('G1 第1行方法大写', ($getLines[0] ?? '') === 'GET');
ok('G1 第2行 Accept = */*', ($getLines[1] ?? '') === '*/*');
ok('G1 第3行 GET 的 Content-MD5 为空串', ($getLines[2] ?? 'x') === '',
    'GET 填空 body 的 MD5 base64 会稳定返回 401 INVALID_SIGNATURE（本次联调的真实原因）');
ok('G1 第4行 GET 的 Content-Type 为空串', ($getLines[3] ?? 'x') === '');
ok('G1 第5行（Date 位）为空行', ($getLines[4] ?? 'x') === '');
// 实测结论：query 必须**排序**（e签宝按自身顺序规范化），orgId 排在 signTemplateId 之前
ok('G1 第6行为资源串且 query 已排序（orgId 在前）',
    ($getLines[5] ?? '') === $path . '?orgId=TEST_ORG_ID&signTemplateId=TPL_123',
    '顺序不一致会得到 401 INVALID_SIGNATURE');
ok('G1 资源串不含 host', !str_contains($getInfo['string_to_sign'], 'openapi.esign.cn'));

// ---- 签名算法：Base64(HMAC-SHA256(StringToSign, AppSecret)) ----
$expectSign = base64_encode(hash_hmac('sha256', $getInfo['string_to_sign'], 'TEST_APP_SECRET', true));
ok('G2 签名 = base64(hmac_sha256(stringToSign, appSecret))', $getInfo['signature'] === $expectSign);
ok('G2 签名不含换行（非 MIME base64）', !str_contains($getInfo['signature'], "\n"));

// ---- POST：第3/4行必须与请求头逐字符一致 ----
$postInfo = $client->debugSignature('POST', '/v3/sign-flow/create-by-sign-template', [], ['a' => 1], 0);
$postLines = explode("\n", $postInfo['string_to_sign']);
ok('G3 POST 第1行', ($postLines[0] ?? '') === 'POST');
ok('G3 POST 企业主体注入 request body',
    ($postLines[2] ?? '') === base64_encode(md5('{"a":1,"orgId":"TEST_ORG_ID"}', true)),
    'POST 的 orgId 必须走请求体，不是请求头也不是 query');
ok('G3 POST 第4行 = application/json', ($postLines[3] ?? '') === 'application/json');
ok('G3 POST 第5行仍为空行', ($postLines[4] ?? 'x') === '');
ok('G3 POST 资源串无 query', ($postLines[5] ?? '') === '/v3/sign-flow/create-by-sign-template');

// ---- 变体表：探测兜底能力 ----
$vNoQuery = $client->debugSignature('GET', $path, $query, null, 1);
ok('G4 变体1 资源串不带 query',
    explode("\n", $vNoQuery['string_to_sign'])[5] === $path);
$vB64 = $client->debugSignature('GET', $path, $query, null, 3);
ok('G4 变体3 第3行用空 body 的 MD5 base64',
    explode("\n", $vB64['string_to_sign'])[2] === EsignClient::EMPTY_BODY_MD5_B64);
ok('G4 变体数量 >= 3（具备探测兜底）', $getInfo['variant_count'] >= 3);

// ---- 探测安全性：只允许对 GET/DELETE 重试，避免重复创建签署流程 ----
$clientSrc = read_src('app/common/service/esign/EsignClient.php');
ok('G5 签名错误仅在 GET 上触发变体探测',
    str_contains($clientSrc, "isSignatureError(\$result) && \$method === 'GET'"),
    '对 create-by-sign-template 这类非幂等接口重试会重复创建签署流程');

// ---- 企业授权主体（orgId）：实测为业务参数，不是请求头 ----
ok('G6 提供 orgId 参数名常量', EsignClient::ORG_ID_PARAM === 'orgId');
ok('G6 已彻底移除无效的请求头写法', !str_contains($clientSrc, 'ORG_ID_HEADER'),
    'X-Tsign-Open-Org-Id 等 5 种请求头写法实测全部无效（均报 oid 为空）');
ok('G6 类注释登记实测错误码', str_contains($clientSrc, '1451047'),
    '便于后人检索同一问题');
ok('G6 类注释登记 query 排序陷阱',
    str_contains($clientSrc, 'ksort') && str_contains($clientSrc, '参数排序'));

// ===========================================================================
// H. 联调演示命令（esign:sign-demo）—— 核心不变量：不写业务表
// ===========================================================================
section('H. 联调演示命令');

$demoSrc = read_src('app/command/EsignSignDemo.php');

ok('H1 命令类存在', class_exists(\app\command\EsignSignDemo::class));
ok('H1 命令名已声明', str_contains($demoSrc, "'esign:sign-demo'"));

// 🔴 核心不变量：本命令是**纯诊断**，一旦写入业务表就会污染真实数据
// 注：按**调用形态**断言，避免注释里提到类名就误判
foreach ([['->save(', '模型保存'], ['->insert(', '模型插入'], ['->delete(', '模型删除'],
             ['DistributorService', '业务签署落地（markSigned 所在服务）'],
             ['Db::', '数据库事务']] as $w) {
    ok('H1 演示命令不含业务写入「' . $w[0] . '」', !str_contains($demoSrc, $w[0]),
        '演示命令写入业务表会污染真实数据（' . $w[1] . '）');
}
ok('H1 仅以 Redis 记忆流程 ID（非业务表）', str_contains($demoSrc, 'esign:demo:flow'));

// 生产环境守卫：该命令会在 e签宝真实建流程
ok('H2 prod 环境默认拒绝执行', str_contains($demoSrc, "\$env === 'prod' && !\$input->getOption('force')"),
    '须显式 --force 才允许在生产建流程');
// 默认不发通知，避免打扰真实号码
ok('H2 通知默认关闭（opt-in）',
    str_contains($demoSrc, '--with-notice') && str_contains($demoSrc, "'with_notice'         => \$withNotice"));
// 身份信息不得明文打印
ok('H3 身份证号脱敏输出', str_contains($demoSrc, 'CryptoService::maskPlain'));
ok('H3 签署账号脱敏输出', str_contains($demoSrc, 'hideStr('));
// 链接就绪为异步，必须轮询而非单次查询
ok('H3 签署链接退避轮询（非单次查询）',
    str_contains($demoSrc, 'sleep(2)') && str_contains($demoSrc, 'deadline'));
// 未完成流程不得误报为失败
ok('H3 流程未完成时不误报失败', str_contains($demoSrc, '正常状态，非错误'));

// 联调测试身份配置项（本测试注入的是伪 esign 配置，故按源码断言）
$esignConfSrc = read_src('config/esign.php');
ok('H4 提供联调测试身份配置项',
    str_contains($esignConfSrc, "'test_signer'")
        && str_contains($esignConfSrc, 'ESIGN_TEST_SIGNER_ACCOUNT')
        && str_contains($esignConfSrc, 'ESIGN_TEST_SIGNER_NAME')
        && str_contains($esignConfSrc, 'ESIGN_TEST_SIGNER_CARD_NO'),
    'esign:sign-demo 需从配置回落到测试身份');
ok('H4 演示命令绕过 uid 白名单时已提示',
    str_contains($demoSrc, 'ESIGN_SANDBOX_TEST_UIDS'),
    '避免误以为能直接调 API 路径');

// ===========================================================================
// I. 模板详情解析（实测沙箱响应修正项）
//    背景：真实响应暴露两处解析错误 —— ① participantType 语义取反；
//          ② fileId 与控件路径都不对（自检会假失败 / 建流程会填错签署人）。
// ===========================================================================
section('I. 模板详情解析（实测修正）');

$svc = new EsignService();

$call = static function (string $method, array $args) use ($svc) {
    $m = new ReflectionMethod($svc, $method);
    $m->setAccessible(true);
    return $m->invokeArgs($svc, $args);
};

// ---- I1 参与方角色判定：1=机构 2=个人（原实现取反，会把企业填成个人）----
$jiaFang = [ // 实测沙箱「甲方」：圆康运营管理（腾冲）合伙企业（有限合伙）
    'participantType' => 1, 'sealTypes' => '1', 'participantSetMode' => 4,
    'orgParticipant'  => ['orgId' => 'c3774eb9', 'orgName' => '圆康运营管理（腾冲）合伙企业（有限合伙）'],
    'psnParticipant'  => null,
];
$yiFang = [ // 实测沙箱「乙方」：待填签署人（两字段均 null，回退 participantType）
    'participantType' => 2, 'sealTypes' => '3', 'participantSetMode' => 1,
    'orgParticipant'  => null, 'psnParticipant' => null,
];
ok('I1 甲方(participantType=1) 判为机构',
    $call('isOrgParticipant', [$jiaFang, 1]) === true,
    '取反会把平台企业塞进 psnParticipant，导致签署人错位');
ok('I1 乙方(participantType=2) 判为个人',
    $call('isOrgParticipant', [$yiFang, 2]) === false,
    '取反会导致个人方只收到 orgId，无法实名签署');
ok('I1 字段证据优先于 participantType',
    $call('isOrgParticipant', [['participantType' => 2, 'orgParticipant' => ['orgId' => 'x']], 2]) === true
        && $call('isOrgParticipant', [['participantType' => 1, 'psnParticipant' => ['psnAccount' => 'a']], 1]) === false,
    'orgParticipant / psnParticipant 有值是更直接的证据');
ok('I1 常量语义正确（1=机构、2=个人）',
    EsignService::PARTICIPANT_TYPE_ORG === 1 && EsignService::PARTICIPANT_TYPE_PSN === 2);

// ---- I2 文件 ID：实测位于 docs[0].fileId（原实现读 data.fileId，恒为空）----
ok('I2 fileId 取自 docs[0].fileId',
    $call('resolveFileId', [['docs' => [['fileId' => 'FILE_1', 'fileName' => 'a.docx']]]]) === 'FILE_1');
ok('I2 fileId 兼容 fileList/files 与顶层兜底',
    $call('resolveFileId', [['fileList' => [['fileId' => 'FILE_2']]]]) === 'FILE_2'
        && $call('resolveFileId', [['fileId' => 'FILE_3']]) === 'FILE_3');

// ---- I3 控件采集：必须覆盖 participants[].components 与 independentComponents ----
$tplData = [
    'docs'                  => [['fileId' => 'FILE_1']],
    'participants'          => [['components' => [['componentId' => 'C1', 'componentKey' => 'trueName']]]],
    'independentComponents' => [['componentId' => 'C2', 'componentKey' => 'cardNo']],
];
$comps = $call('collectComponents', [$tplData, 'FILE_1']);
ok('I3 控件采集覆盖 participants[].components 与 independentComponents',
    count($comps) === 2,
    '只扫 data.components/docs[].components 会「模板已配控件但自检永不通过」');
ok('I3 控件自动回填 fileId',
    ($comps[0]['fileId'] ?? '') === 'FILE_1' && ($comps[1]['fileId'] ?? '') === 'FILE_1');
ok('I3 非控件节点不被误收录',
    count($call('collectComponents', [['participants' => [['participantType' => 1, 'sealTypes' => '1']]], ''])) === 0,
    '只收录含 componentId / componentKey 的节点');

$svcSrc = read_src('app/common/service/esign/EsignService.php');
ok('I4 源码登记 participantType 实测语义',
    str_contains($svcSrc, '1=机构、2=个人') && str_contains($svcSrc, '不要改回去'));
ok('I4 提供 --raw 结构诊断入口',
    str_contains(read_src('app/command/EsignPing.php'), 'templateDetailRaw')
        && str_contains($svcSrc, 'function templateDetailRaw'));

// ---- I5 模板ID 与 模板文件ID 必须可分辨（误填 fileId 会报 1451026）----
$pingSrc = read_src('app/command/EsignPing.php');
ok('I5 提供模板列表查询', str_contains($svcSrc, 'function listTemplates'));
ok('I5 提供 --list 入口', str_contains($pingSrc, "addOption('list'"));
ok('I5 列表标记「当前配置」项', str_contains($svcSrc, "'is_current'"));
ok('I5 自检打印模板名称（便于识别指向哪个模板）',
    str_contains($svcSrc, "'name'") && str_contains($pingSrc, '模板名称：'));
ok('I5 fileId 明确标注「不是模板ID」',
    str_contains($pingSrc, '不是模板ID'),
    '两个 ID 都是 32 位 hex，不标注必然被混用');

// ---- I6 诊断输出的 null 语义：null（未配置）≠ 空数组（存在但无控件）----
$nodeNull = $call('collectParticipantComponents', [['participants' => [['components' => null]]]]);
$nodeEmpty = $call('collectParticipantComponents', [['participants' => [['components' => []]]]]);
ok('I6 参与方控件节点保留 null 语义（null≠空数组）',
    $nodeNull === null && $nodeEmpty === [],
    '把 null 显示成 array[0] 会让排查者误判为「节点存在，只是没控件」');

// ---- I7 queryComponents 必须显式传 true（默认 false 时控件信息恒为 null）----
// 实测：不传该参数时 independentComponents 与 participants[].components 永远为 null，
// 表现为「模板明明配了 4 个填充控件，自检却一直报缺失控件」，极易误判为模板问题。
$queryComponentsCount = substr_count($svcSrc, "'queryComponents' => 'true'");
ok('I7 模板详情显式请求控件信息（两处调用都要传）',
    $queryComponentsCount >= 2,
    '实际 ' . $queryComponentsCount . ' 处；漏传会让控件节点恒为 null');
ok('I7 源码说明该参数默认 false 的坑',
    str_contains($svcSrc, '该参数默认 false') || str_contains($svcSrc, '默认 false'));
ok('I7 缓存键已升版（避免命中无控件信息的旧缓存）',
    str_contains($svcSrc, 'esign:tpl:detail:v2:'),
    '响应结构语义变了，旧缓存必须失效');
ok('I7 自检输出控件明细（key → 控件名）',
    str_contains(read_src('app/command/EsignPing.php'), '填充控件明细'),
    'key 拼对但绑到别的字段上时，只比对 key 看不出来');

// ===========================================================================
// J. 部署自检命令（esign:preflight）
// ===========================================================================
section('J. 部署自检命令');

$preSrc = read_src('app/command/EsignPreflight.php');

ok('J1 命令类存在', class_exists(\app\command\EsignPreflight::class));
ok('J1 命令名已声明', str_contains($preSrc, "'esign:preflight'"));

// 🔴 关键：必须覆盖本次线上故障的那个文件（缺它即抛 DI InvalidAttribute）
ok('J1 清单含 DistributorSignService（本次故障文件）',
    str_contains($preSrc, 'app/api/service/distributor/DistributorSignService.php'),
    '缺该文件时 PHP-DI 报「the type of the property does not look like a valid class」');
ok('J1 清单含 DistributorSignController', str_contains($preSrc, 'DistributorSignController.php'));

// 四类检查能力
ok('J2 具备新增文件“非空”检查',
    str_contains($preSrc, 'filesize($abs) === 0'),
    '上传被截断的文件存在但为空，仅判 is_file 查不出来');
ok('J2 具备命名空间与磁盘路径一致性检查',
    str_contains($preSrc, '与路径') && str_contains($preSrc, 'str_replace(\'/\', \'\\\\\''));
ok('J2 具备版本哨兵检查（区分新版/旧版）',
    str_contains($preSrc, 'MODIFIED_FILES') && str_contains($preSrc, '哨兵'),
    '文件存在不代表内容已更新');
ok('J2 哨兵覆盖全部被修改的既有文件',
    substr_count($preSrc, "=> '") >= 6);
ok('J3 具备 #[Inject] 属性类型审计',
    str_contains($preSrc, 'DI\\Attribute\\Inject')
        && str_contains($preSrc, 'interface_exists($typeName)'));
ok('J3 审计区分「缺类型声明」与「类型不可加载」',
    str_contains($preSrc, '缺少类型声明') && str_contains($preSrc, '类型无法加载'));
ok('J4 具备 classmap-authoritative 诊断',
    str_contains($preSrc, 'isClassMapAuthoritative')
        && str_contains($preSrc, 'composer dump-autoload'),
    '该模式关闭 PSR-4 兜底，文件传了也会加载不到（与缺文件同样表现）');
ok('J4 提示 webman 常驻进程需重启',
    str_contains($preSrc, 'restart -d'));

// ===========================================================================
// K. 模型 / 数组边界（线上实测 TypeError）
//    背景：`find()` 返回的是**模型对象**（think\Model），不是数组。
//          把它直接传给 `array $x` 类型参数会抛 TypeError，且只在运行时暴露。
//          线上实测：uid=394，DistributorSignService::resolveSignerAccount()
// ===========================================================================
section('K. 模型 / 数组边界');

$signSvcSrc = read_src('app/api/service/distributor/DistributorSignService.php');

ok('K1 resolveSignerAccount 声明为 array（契约明确）',
    str_contains($signSvcSrc, 'private function resolveSignerAccount(array $user)'));
ok('K1 persistIdentity 同样声明为 array',
    str_contains($signSvcSrc, 'array $user): void'));
ok('K1 find() 结果**先转数组**再传入（防 TypeError）',
    str_contains($signSvcSrc, '$user = $userRow->toArray();'),
    'find() 返回模型；直接传 array 参数会抛「must be of type array, ...Users given」');
ok('K1 转换处留痕 TypeError 全文（便于检索）',
    str_contains($signSvcSrc, 'must be of type array'),
    '同类问题再次出现时可被搜到');
ok('K1 模型变量命名区分（$userRow 模型 / $user 数组）',
    str_contains($signSvcSrc, '$userRow = $this->userModel')
        && str_contains($signSvcSrc, '$user = $userRow->toArray()'),
    '同名变量既当模型又当数组，是这类 bug 的温床');

// K2：模型命名变量（$xxxRow / $xxxModel）**只允许**用于
//     ① 赋值  ② empty()/isset() 判断  ③ ->toArray()  ④ 数组访问
// 一旦被当作实参传给别的方法，就可能是「模型喂给 array 参数」的复发。
//
// 注：这里刻意**不做**「扫描所有方法调用是否传模型」的宽泛正则 —— 试过一版，
//     第一轮就把合法的 `empty($userRow)` 判为违规（喊狼来了的检查不如没有）。
//     改为逐个文件按行核对「模型变量的用法是否在允许集合内」，无误报。
$modelVarUses = [];
foreach (['app/api/service/distributor/DistributorSignService.php'] as $rel) {
    foreach (explode("\n", read_src($rel)) as $i => $line) {
        if (!preg_match('/\$(\w+(?:Row|Model))\b/', $line, $m)) {
            continue;
        }
        // 属性声明行（如 `private Users $userModel;`）不是"把模型当实参"，直接跳过
        if (preg_match('/^\s*(?:private|protected|public|var)\s+\S+\s+\$\w+\s*;/', $line)) {
            continue;
        }
        $var = '$' . $m[1];
        $q = preg_quote($var, '/');
        $stripped = preg_replace([
            '/empty\(\s*' . $q . '\s*\)/',   // empty($userRow)
            '/isset\(\s*' . $q . '\s*\)/',
            '/' . $q . '->toArray\(\)/',      // $userRow->toArray()
            '/' . $q . '\s*=/',               // $userRow = ...
            '/' . $q . '\[/',                 // $userRow['x']（ArrayAccess 读值）
            '/' . $q . '->(save|delete)\(/',  // 模型方法调用是合法的
        ], '', $line);
        if (str_contains($stripped, $var)) {
            $modelVarUses[] = $rel . ' L' . ($i + 1) . ': ' . trim($line);
        }
    }
}
ok('K2 模型命名变量的用法限于 赋值/empty/toArray/数组访问/模型方法',
    empty($modelVarUses),
    '越界用法（可能把模型喂给 array 参数）：' . implode(' | ', $modelVarUses));

// ===========================================================================
// L. 创建流程请求体结构（线上实测被 e签宝拒绝）
//    背景：机构参与方把 `orgId` 平铺在 participant 上（漏了 `orgParticipant` 嵌套层），
//          e签宝报「参数错误: 同一个参与方，个人和机构不能同时为空或同时传值」。
// ===========================================================================
section('L. 创建流程请求体结构');

$tplSrc = read_src('app/common/service/esign/EsignService.php');

// ---- L1 机构参与方必须嵌套在 orgParticipant 内 ----
ok('L1 机构参与方使用 orgParticipant 嵌套（含 orgId 与经办人）',
    str_contains($tplSrc, "'orgParticipant' => [")
        && str_contains($tplSrc, "'orgId'      => \$orgId,")
        && str_contains($tplSrc, "'transactor' => ["),
    '平铺 orgId 会让该参与方 psn/org 皆为空，被 e签宝拒绝');
ok('L1 已无「orgId 平铺在 participant 上」的旧写法',
    !preg_match('/\$orgParticipant\[' . preg_quote("'orgId'", '/') . '\]\s*=/', $tplSrc));
ok('L1 源码留痕该报错文案（便于检索）',
    str_contains($tplSrc, '个人和机构不能同时为空或同时传值'));

// ---- L2 参与方结构前置校验（把含糊的接口报错变成指名异常）----
$call2 = static function (string $method, array $args) use ($svc) {
    $m = new ReflectionMethod($svc, $method);
    $m->setAccessible(true);
    return $m->invokeArgs($svc, $args);
};
$throws = static function (callable $fn): bool {
    try {
        $fn();
        return false;
    } catch (\Throwable $e) {
        return true;
    }
};

ok('L2 存在参与方结构校验方法',
    str_contains($tplSrc, 'function assertParticipantsWellFormed'));

// 本次线上故障的真实形态：机构方平铺 orgId → 必须被本地拦下
ok('L2 拦截「个人/机构皆为空」（本次故障形态）',
    $throws(static fn() => $call2('assertParticipantsWellFormed', [[
        ['participantId' => 'P1', 'orgId' => 'c3774eb9'],
    ]])),
    '平铺 orgId 的参与方必须被本地拒绝，而不是打到 e签宝');
ok('L2 拦截「个人/机构同时传值」',
    $throws(static fn() => $call2('assertParticipantsWellFormed', [[
        ['participantId' => 'P1', 'psnParticipant' => ['psnAccount' => 'a'], 'orgParticipant' => ['orgId' => 'b']],
    ]])));
ok('L2 放行合法的机构参与方（orgParticipant 嵌套）',
    !$throws(static fn() => $call2('assertParticipantsWellFormed', [[
        ['participantId' => 'P1', 'orgParticipant' => ['orgId' => 'c3774eb9']],
    ]])) && !$throws(static fn() => $call2('assertParticipantsWellFormed', [[
        ['participantId' => 'P2', 'psnParticipant' => ['psnAccount' => '138****0001']],
    ]])));
ok('L2 组装请求体时自动调用该校验',
    str_contains($tplSrc, '$this->assertParticipantsWellFormed($participants);'));

// ---- L3 请求体可离线预览（--dry-run）----
$demoSrc2 = read_src('app/command/EsignSignDemo.php');
ok('L3 抽出 buildCreateBody（组装与发送分离）',
    str_contains($tplSrc, 'function buildCreateBody') && str_contains($tplSrc, 'function createSignFlow'));
ok('L3 demo 提供 --dry-run', str_contains($demoSrc2, "addOption('dry-run'"));
ok('L3 dry-run 只组装不发送', str_contains($demoSrc2, 'buildCreateBody($params)')
    && str_contains($demoSrc2, '未发送请求'));
ok('L3 dry-run 标注了结构违规项',
    str_contains($demoSrc2, '会被 e签宝拒绝'));

// ---- L4 预览输出必须脱敏（隐私守卫，行为断言）----
$demo = new \app\command\EsignSignDemo();
$maskM = new ReflectionMethod($demo, 'maskBody');
$maskM->setAccessible(true);
$masked = $maskM->invoke($demo, [[
    'participants' => [[
        'participantId' => 'P2',
        'psnParticipant' => [
            'psnAccount'    => '13800010001',
            'psnName'       => '张三',
            'psnIDCardNum'  => '310101199001011234',
        ],
    ]],
    // 组件值字段名统一为 componentValue，必须靠兄弟键 componentKey 判断
    'components' => [
        ['componentKey' => 'cardNo', 'componentValue' => '310101199001011234'],
        ['componentKey' => 'trueName', 'componentValue' => '张三'],
    ],
]]);
ok('L4 预览脱敏：身份证号（psnIDCardNum）',
    !str_contains($masked, '310101199001011234'));
ok('L4 预览脱敏：手机号（psnAccount）', !str_contains($masked, '13800010001'));
ok('L4 预览脱敏：姓名（psnName）', !str_contains($masked, '张三'));
ok('L4 预览脱敏：**组件值**（componentValue 需按 componentKey 判定）',
    str_contains($masked, '310***********1234'),
    '初版按字段名匹配漏了 componentValue，身份证号被明文打印');

// ===========================================================================
// M. 创建流程实测踩坑（沙箱逐个打通后固化）
//    ① orgId + transactor{transactorPsnId} 经办人配对   ② 日期值须匹配模板预设格式
//    ③ componentId / componentKey 二选一                ④ signerType 与 participantType 相反
// ===========================================================================
section('M. 创建流程实测踩坑');

// ---- M1 机构经办人（缺失时报「企业参与方经办人不能为空」）----
ok('M1 orgParticipant 带 transactor{transactorPsnId}',
    str_contains($tplSrc, "'transactorPsnId' =>"));
ok('M1 经办人经 /v3/persons/identity-info 换取 psnId',
    str_contains($tplSrc, "'/v3/persons/identity-info'")
        && str_contains($tplSrc, 'function resolveTransactorPsnId'));
ok('M1 psnId 有缓存（避免每次发起多打一次接口）',
    str_contains($tplSrc, 'CACHE_KEY_PSN_ID') && str_contains($tplSrc, '30 * 86400'));
ok('M1 源码留痕两种合法配对与混用禁令',
    str_contains($tplSrc, 'transactorPsnAccount')
        && str_contains($tplSrc, 'transactorName')
        && str_contains($tplSrc, '混用会被拒'));
ok('M1 未配置经办人时报错可指导修复',
    str_contains($tplSrc, 'ESIGN_TRANSACTOR_ACCOUNT'));
$esignConfSrc2 = read_src('config/esign.php');
ok('M1 配置项已登记', str_contains($esignConfSrc2, 'ESIGN_TRANSACTOR_ACCOUNT'));

// ---- M1b 缺失经办人时必须给「可执行」的补全指引，而非埋在组装失败里 ----
$demoSrc1 = read_src('app/command/EsignSignDemo.php');
ok('M1b 经办人在**组装前**就地校验',
    str_contains($demoSrc1, 'resolveTransactorAccount($input, $output)')
        && preg_match('/resolveTransactorAccount\(\$input, \$output\);\s*\n\s*if \(\$transactor === null\)/', $demoSrc1) === 1,
    '留到组装阶段才报错，用户看到的是「组装请求体失败」，不易意识到是漏传参数');
ok('M1b 指引同时给出 .env 与命令行两种方式',
    str_contains($demoSrc1, 'ESIGN_TRANSACTOR_ACCOUNT=13800010000')
        && str_contains($demoSrc1, '--transactor-account=13800010000'));
ok('M1b 指引说明账号须已在 e签宝注册',
    str_contains($demoSrc1, '已在 e签宝注册'));
ok('M1b --help 标注该项必填',
    str_contains($demoSrc1, '【机构参与方必填】'),
    '不标注必填，用户看不出它是必需项');
ok('M1b 创建失败时按报错内容补充经办人指引',
    str_contains($demoSrc1, "str_contains(\$e->getMessage(), '经办人')"));

// ---- M2 日期值必须匹配模板控件的预设格式（code=1451012）----
ok('M2 日期格式取自模板 componentSpecialAttribute.dateFormat',
    str_contains($tplSrc, "componentSpecialAttribute']")
        && str_contains($tplSrc, 'dateFormat'));
ok('M2 源码留痕该报错文案（便于检索）',
    str_contains($tplSrc, '格式与预设不符'));

$fmt = new ReflectionMethod($svc, 'formatByDatePattern');
$fmt->setAccessible(true);
ok('M2 Java 模式 yyyy年MM月dd日 → 2026年10月10日',
    $fmt->invoke(null, '2026-10-10', 'yyyy年MM月dd日') === '2026年10月10日',
    '模板预设为中文日期时，传 2026-10-10 会被拒（实测 code=1451012）');
ok('M2 兼容 yyyy-MM-dd',
    $fmt->invoke(null, '2026-10-10', 'yyyy-MM-dd') === '2026-10-10');
ok('M2 兼容 yyyy/MM/dd 与 yy年M月',
    $fmt->invoke(null, '2026-10-10', 'yyyy/MM/dd') === '2026/10/10');
ok('M2 模板未预设格式时回退 Y-m-d',
    $fmt->invoke(null, '2026-10-10', '') === '2026-10-10');
ok('M2 yyyy 不被 yy 抢先匹配（strtr 最长优先）',
    $fmt->invoke(null, '2026-10-10', 'yyyy') === '2026',
    '若 yy 先匹配会得到 2026 之外的错误结果');

// ---- M3 componentId / componentKey 二选一 ----
ok('M3 组件只传 componentKey（不传 componentId）',
    str_contains($tplSrc, "'componentKey'   => \$key,")
        && !preg_match("/'componentId'\s*=>.*\\\$c\['componentId'\]/", $tplSrc),
    '同时传或在都空会被拒：「componentId和componentKey不能同时传值或同时为空」');
ok('M3 源码留痕该报错文案', str_contains($tplSrc, 'componentId和componentKey不能同时传值或同时为空'));

// ---- M4 signerType 语义（0=个人 1=机构，与 participantType 相反）----
$demoSrc3 = read_src('app/command/EsignSignDemo.php');
ok('M4 签署方展示按 signerType===1 判机构',
    str_contains($demoSrc3, "(int)(\$s['signerType'] ?? 0) === 1"));
ok('M4 个人账号取自 psnSigner.psnAccount.accountMobile',
    str_contains($demoSrc3, "psnSigner']['psnAccount']")
        && str_contains($demoSrc3, 'accountMobile'));
ok('M4 源码留痕与 participantType 相反（易错点）',
    str_contains($demoSrc3, '与模板的 `participantType`'));

// ===========================================================================
// N. 时间字段读取陷阱 + 排查命令
//    `TimestampModel::getCreateTimeAttr()` 会把 create_time/update_time/del_time
//    **格式化成日期字符串**，再做 (int)$v/1000 运算会得到 1970。
// ===========================================================================
section('N. 时间字段与排查命令');

$flowCmdSrc = read_src('app/command/EsignFlow.php');

ok('N1 排查命令存在', class_exists(\app\command\EsignFlow::class)
    && str_contains($flowCmdSrc, "'esign:flow'"));
ok('N1 不对 create_time 做数值换算（会被获取器格式化成字符串）',
    !preg_match('/\(int\)\$l\[.create_time.\]/', $flowCmdSrc)
        && !preg_match('/create_time.\] \/ 1000/', $flowCmdSrc),
    "(int)'2026-10-10 16:38:43' = 2026 → 除 1000 → 1970-01-01");
ok('N1 源码留痕该陷阱（便于检索）',
    str_contains($flowCmdSrc, '1970-01-01'));
ok('N1 参照后台服务的正确用法（原样当字符串用）',
    str_contains(read_src('app/admin/service/esign/EsignSignFlowService.php'), "['create_time']") );

// 判定「卡在谁那里」必须看 e签宝侧实时状态，本地 status 只反映上次同步结果
ok('N2 排查命令提供 e签宝侧实时状态', str_contains($flowCmdSrc, 'dumpLiveStatus'));
ok('N2 展示每个签署方的完成情况与签章位进度',
    str_contains($flowCmdSrc, 'signerType') && str_contains($flowCmdSrc, 'signFields'));
ok('N2 对未完成方给出「流程未结束 → 业务侧不能标记」的结论',
    str_contains($flowCmdSrc, '业务侧**不能**标记已签署'));
ok('N2 机构未盖章时指向「企业印章授权 / 静默授权」',
    str_contains($flowCmdSrc, '企业印章授权')
        && str_contains($flowCmdSrc, 'glft1ckncm9397rp'));
ok('N3 无回调流水时给出可排查项',
    str_contains($flowCmdSrc, '说明 e签宝**未回调到本服务**')
        && str_contains($flowCmdSrc, 'notifyUrl'));
ok('N3 检查对账定时任务登记与启用',
    str_contains($flowCmdSrc, 'TASK_CODE') && str_contains($flowCmdSrc, 'system_settlement'));
ok('N3 主动对账需显式 --reconcile（默认只读）',
    str_contains($flowCmdSrc, "addOption('reconcile'")
        && str_contains($flowCmdSrc, '未执行（如需执行请追加'));
ok('N3 已完成但未落地的盲区可被补齐',
    str_contains($flowCmdSrc, 'handleFlowFinished'),
    '自动对账只扫 (0,1)，status=2 但业务未落地是盲区');

// ===========================================================================
// O. 沙箱业务落库：按 uid 白名单放行（v3.2 修订）
//    原实现「sandbox 一律不写业务表」使沙箱无法验证业务落地，验收只能到生产做。
// ===========================================================================
section('O. 沙箱业务落库白名单');

$ecSrc = read_src('app/common/service/esign/EsignClient.php');
$dsSrc = read_src('app/api/service/distributor/DistributorService.php');
$dssSrc = read_src('app/api/service/distributor/DistributorSignService.php');

ok('O1 提供统一判据 shouldWriteBusiness',
    str_contains($ecSrc, 'function shouldWriteBusiness'));
ok('O1 判据含三段语义（prod / 白名单 / 其他）',
    str_contains($ecSrc, "if (self::env() === 'prod')")
        && str_contains($ecSrc, 'sandboxTestUids()'));
ok('O1 沙箱写入留痕便于审计',
    str_contains($ecSrc, '沙箱环境按白名单写入业务表'));

// 三处落库点 + 发起入口必须用同一判据，避免「能发起却不落库」这类不一致
ok('O2 markSigned 使用 shouldWriteBusiness',
    str_contains($dsSrc, 'EsignClient::shouldWriteBusiness($uid)')
        && !str_contains($dsSrc, "if (EsignClient::env() !== 'prod')"),
    '残留 env 直判会导致沙箱即使白名单也不落库');
ok('O2 persistIdentity 使用 shouldWriteBusiness',
    str_contains($dssSrc, 'if (EsignClient::shouldWriteBusiness($uid))'));
ok('O2 发起入口的 uid 白名单守卫已启用（非注释）',
    str_contains($dssSrc, '当前环境未开放签署')
        && !preg_match('#/\*\s*if \(EsignClient::env\(\) !== \'prod\'#', $dssSrc),
    '守卫被注释掉时，真实用户也能在沙箱创建 e签宝流程');
ok('O2 守卫提示语同时给出两种放行方式（白名单 / 全量）',
    str_contains($dssSrc, 'ESIGN_SANDBOX_TEST_UIDS')
        && str_contains($dssSrc, 'ESIGN_SANDBOX_ALLOW_ALL'),
    '只提示白名单时，用户不知道还能整体放行');
ok('O2 守卫提示语指明配置项（可自助修复）',
    str_contains($dssSrc, 'ESIGN_SANDBOX_TEST_UIDS'));

// 行为断言：判据与白名单联动（伪配置：env=prod，故应始终 true）
ok('O2 判据在 prod 环境恒为 true',
    EsignClient::shouldWriteBusiness(1) === true
        && EsignClient::shouldWriteBusiness(999999) === true,
    '本测试注入的伪配置 env=prod');

// ===========================================================================
// P. 归档失败可见性与自愈
//    实测故障：出站 IP 白名单未登记 → 归档 API 403 → 队列重试耗尽后**静默丢弃**
//              → 用户侧永久「协议文件生成中，请稍后重试」，且无法自愈。
// ===========================================================================
section('P. 归档失败可见性与自愈');

$consumerSrc = read_src('app/queue/redis/fast/EsignFileArchive.php');
$reconcileSrc = read_src('app/common/service/esign/EsignReconcileService.php');

ok('P1 消费者失败时留痕（而非静默丢弃）',
    str_contains($consumerSrc, 'setErrLog(')
        && str_contains($consumerSrc, '归档失败'),
    'redis-queue 重试耗尽后丢弃任务，不留痕则运维侧毫无线索');
ok('P1 消费者仍向上抛以触发队列重试',
    str_contains($consumerSrc, 'throw $e;'));
ok('P1 留痕中给出恢复命令',
    str_contains($consumerSrc, 'archive-pending'));

ok('P2 对账任务兜底补投归档（可自愈）',
    str_contains($reconcileSrc, 'function retryArchive')
        && str_contains($reconcileSrc, 'enqueueArchive('),
    '没有自愈路径时，归档失败永远不会恢复');
ok('P2 补投扫描「已完成但 file_object 为空」',
    str_contains($reconcileSrc, 'EsignSignFlow::STATUS_FINISHED')
        && str_contains($reconcileSrc, "->where('file_object', '')"));
ok('P2 补投有节流（避免每轮重投堆积）',
    str_contains($reconcileSrc, "'last_check_time', '<', \$deadline"));
ok('P2 补投结果纳入对账返回统计',
    str_contains($reconcileSrc, "'archive' => 0")
        && str_contains($reconcileSrc, "\$result['archive'] = "));

ok('P3 提供批量补归档命令（修好外部原因后无需重新签署）',
    str_contains($flowCmdSrc, 'archivePending')
        && str_contains($flowCmdSrc, 'archive-pending'));
ok('P3 补归档按**原因聚合**输出（同一原因通常一次修好）',
    str_contains($flowCmdSrc, '失败原因分布'));
ok('P3 对 IP 白名单给出可执行指引',
    str_contains($flowCmdSrc, 'IP白名单不匹配')
        && str_contains($flowCmdSrc, '在服务器上执行'));

// 同步归档必须暴露真实错误（队列会把错误吞成重试）
ok('P4 单流程同步归档可暴露真实错误',
    str_contains($flowCmdSrc, 'archiveSync')
        && str_contains($flowCmdSrc, '归档失败：'));
ok('P4 归档状态诊断区分「未投递/未消费」与「消费了但失败」',
    str_contains($flowCmdSrc, 'llen(DistributorSignService::ARCHIVE_QUEUE)'));

// ===========================================================================
// Q. 已签文件下载地址提取（测试服实测：code=0 但取不到 URL）
//    原实现只认 fileUrl/url 两个字段名，字段名不符时 file_object 永远为空，
//    用户侧永久「协议文件生成中」，且归档走队列，错误易被掩盖。
// ===========================================================================
section('Q. 下载地址提取');

$extract = static function ($data) use ($svc) {
    $m = new ReflectionMethod($svc, 'extractDownloadUrl');
    $m->setAccessible(true);
    return $m->invoke($svc, $data, 'FLOW_TEST');
};

ok('Q1 已知字段 fileUrl', $extract(['fileUrl' => 'https://a/1.pdf']) === 'https://a/1.pdf');
ok('Q1 已知字段 url', $extract(['url' => 'https://a/2.pdf']) === 'https://a/2.pdf');
ok('Q1 已知字段 downloadUrl',
    $extract(['downloadUrl' => 'https://a/3.pdf']) === 'https://a/3.pdf');
ok('Q1 data 直接是 URL 字符串', $extract('https://a/4.pdf') === 'https://a/4.pdf');
ok('Q1 嵌套 files[].fileUrl',
    $extract(['files' => [['fileUrl' => 'https://a/5.pdf']]]) === 'https://a/5.pdf');
ok('Q1 嵌套 files 为字符串数组',
    $extract(['files' => ['https://a/6.pdf']]) === 'https://a/6.pdf');
ok('Q1 未知字段名时递归兜底（取第一个 URL）',
    $extract(['result' => ['deep' => ['link' => 'https://a/7.pdf']]]) === 'https://a/7.pdf');
ok('Q1 递归有深度上限（不无限下钻）',
    (static function () use ($extract) {
        try {
            // 超过 3 层不取，避免误命中无关 URL → 应抛「未找到」
            $extract(['a' => ['b' => ['c' => ['d' => ['e' => 'https://a/8.pdf']]]]]);
            return false;
        } catch (\Throwable $e) {
            return true;
        }
    })());

// 提取失败必须**自报实际字段名**，否则下次仍要靠猜
$errMsg = '';
try {
    $extract(['fileId' => 'abc123']);
} catch (\Throwable $e) {
    $errMsg = $e->getMessage();
}
ok('Q2 提取失败时抛出异常', $errMsg !== '');
ok('Q2 异常含实际响应字段名（下次无需再猜）',
    str_contains($errMsg, 'fileId'),
    '实际消息：' . $errMsg);
ok('Q2 异常含 signFlowId（便于对账定位）', str_contains($errMsg, 'FLOW_TEST'));
ok('Q2 data 为空时也给出可读提示',
    (static function () use ($extract) {
        try {
            $extract([]);
            return false;
        } catch (\Throwable $e) {
            return str_contains($e->getMessage(), '(空)');
        }
    })());

ok('Q3 源码留痕「字段名不能只猜一个」的教训',
    str_contains($svcSrc, '字段名不能只猜一个'));
ok('Q3 archiveSignedFile 对空地址仍抛错（触发队列重试）',
    str_contains($signSvcSrc, '未获取到已签文件下载地址'));

// ===========================================================================
// R. 签名 URL 与可达性探测
//    实测：STS 签的下载 URL → 403 SignatureDoesNotMatch；主 AK 签的 → 206 成功。
//    另：用 HEAD 探测 GET 签名的 URL 会**必然** 403（假阳性），排查时勿被误导。
// ===========================================================================
section('R. 签名 URL 与可达性探测');

$ossSrc = read_src('app/common/service/AliyunOssService.php');

ok('R1 signedGetUrl 优先主账号 AK/SK（STS 仅兜底）',
    str_contains($ossSrc, "if (\$this->config['ak'] !== '' && \$this->config['sk'] !== '')")
        && str_contains($ossSrc, '优先主账号 AK/SK，STS 仅作兜底'));
ok('R1 源码留痕实测证据（STS 403 / 主 AK 206）',
    str_contains($ossSrc, '403 SignatureDoesNotMatch')
        && str_contains($ossSrc, '206 Partial Content'));
ok('R1 源码留痕真实原因（security-token 参与签名方式不一致）',
    str_contains($ossSrc, 'x-oss-security-token')
        && str_contains($ossSrc, 'security-token'));
ok('R1 仅有 STS 的部署回退并告警',
    str_contains($ossSrc, '下载签名回退 STS'));
ok('R1 STS 缓存凭证校验过期（不返回已过期凭证）',
    str_contains($ossSrc, 'STS 缓存凭证已过期'));

// 探测方法本身必须可靠：HEAD 对 GET 签名的 URL 必然 403
ok('R2 可达性探测用 GET+Range（不用 HEAD）',
    !str_contains($flowCmdSrc, 'CURLOPT_NOBODY')
        && str_contains($flowCmdSrc, "CURLOPT_RANGE"),
    'URL 签名含 HTTP 动词：用 HEAD 访问 GET 签名的 URL 必然 SignatureDoesNotMatch（假阳性）');
ok('R2 把 206 视为成功（Range 请求返回 Partial Content）',
    str_contains($flowCmdSrc, "in_array(\$signed['status'], [200, 206], true)"));
ok('R2 探测时解析 OSS 错误正文（Code/Message）',
    str_contains($flowCmdSrc, '<Code>') && str_contains($flowCmdSrc, '<Message>'));
ok('R2 直连非 403 时提示公开读风险',
    str_contains($flowCmdSrc, 'bucket 可能是公开读'));

// ===========================================================================
// S. 沙箱「放行全部用户」开关（ESIGN_SANDBOX_ALLOW_ALL）
//    安全边界变更：开启后任何用户都能在沙箱发起签署，且**真实写入业务表**。
//    故必须：① 显式开关（默认关）；② 仅对 sandbox 生效；③ 写入时留痕告警。
// ===========================================================================
section('S. 沙箱放行全部用户开关');

$ecSrc2 = read_src('app/common/service/esign/EsignClient.php');
$cfgSrc = read_src('config/esign.php');

ok('S1 提供独立开关（不是把白名单填满）',
    str_contains($ecSrc2, 'function sandboxAllowAll')
        && str_contains($cfgSrc, 'sandbox_allow_all'));
ok('S1 默认关闭', str_contains($cfgSrc, "env('ESIGN_SANDBOX_ALLOW_ALL', 'false')"),
    '默认必须是关，避免"没配就等于全放"');
ok('S1 配置文件登记数据安全前提',
    str_contains($cfgSrc, '不与生产共用')
        && str_contains($cfgSrc, '不可区分来源'));
ok('S2 放行时写业务表留痕告警',
    str_contains($ecSrc2, '沙箱已开启「放行全部用户」'));
ok('S2 启动自检允许「白名单 或 全量放行」二选一',
    str_contains($ecSrc2, '沙箱环境必须二选一'));
ok('S2 preflight 打印当前放行策略',
    str_contains(read_src('app/command/EsignPreflight.php'), 'dumpEnvironmentPolicy'));

// ---- 行为断言：三种环境 × 开关组合（用伪配置驱动，测完恢复 prod）----
//
// ⚠️ 以下断言会进入 auditLog()：本测试环境**没有 `log` 配置**，webman 的 Log 组件
// 会先抛一个 PHP Warning 再抛 TypeError（TypeError 已被 auditLog 内的
// `catch (\Throwable)` 吞掉，正是我们要验证的健壮性）。此处的 warning 属测试环境
// 噪声（生产/CLI 均有 log 配置），临时抑制以免干扰结果阅读。
$prevErrorReporting = error_reporting(E_ALL & ~E_WARNING);

set_config('esign', ['env' => 'sandbox', 'sandbox_allow_all' => true, 'sandbox_test_uids' => []]);
ok('S3 sandbox + 开关开 → 任意 uid 均放行',
    EsignClient::sandboxAllowAll() === true
        && EsignClient::shouldWriteBusiness(999999) === true
        && EsignClient::shouldWriteBusiness(1) === true,
    '这正是「测试环境允许所有用户」的目标行为');

set_config('esign', ['env' => 'sandbox', 'sandbox_allow_all' => false, 'sandbox_test_uids' => [1001]]);
ok('S3 sandbox + 开关关 → 仅白名单放行',
    EsignClient::sandboxAllowAll() === false
        && EsignClient::shouldWriteBusiness(1001) === true
        && EsignClient::shouldWriteBusiness(1002) === false,
    '关掉开关后必须回到白名单语义，不能残留全量放行');

// 关键安全断言：prod 下该开关**无任何作用**（防止"以为在生产开了测试模式"）
set_config('esign', ['env' => 'prod', 'sandbox_allow_all' => true, 'sandbox_test_uids' => []]);
ok('S3 prod + 开关开 → 开关无效（生产本就不受其影响）',
    EsignClient::sandboxAllowAll() === false,
    'sandboxAllowAll() 在 prod 必须返回 false，否则调用方会误判');
ok('S3 prod 放行全部 uid（生产正常行为）',
    EsignClient::shouldWriteBusiness(999999) === true);

set_config('esign', ['env' => 'prod']);   // 恢复默认伪配置，避免影响后续断言
error_reporting($prevErrorReporting);

// 健壮性断言：日志组件异常绝不能改变放行判定（否则 markSigned 会连带失败）
ok('S4 审计日志异常不影响放行判定（安全闸门不被日志拖垮）',
    str_contains($ecSrc2, 'private static function auditLog')
        && str_contains($ecSrc2, '有意吞掉'),
    'Log 组件在无配置环境会抛 TypeError，若向上冒泡会 fail 掉签署落地');

// ===========================================================================
// T. 后台「电子签记录」列表的环境过滤（联调实测修正）
//    实测故障：列表 total=0（库里实有 9 条沙箱记录），两处原因 ——
//      ① 默认环境硬编码 'prod'，而实例 ESIGN_ENV=sandbox，只可能产生沙箱数据；
//      ② 前端「环境」列经 filter 提交，与默认条件**重复 AND** → 选「沙箱」也恒为 0。
// ===========================================================================
section('T. 电子签记录列表的环境过滤');

$flowSvcSrc = read_src('app/admin/service/esign/EsignSignFlowService.php');
// 局部别名（本文件未 use 该类；用 FQCN 字符串调用静态方法）
$flowSvc = \app\admin\service\esign\EsignSignFlowService::class;

ok('T1 提供可单测的 resolveEnv 方法',
    str_contains($flowSvcSrc, 'public static function resolveEnv'));
ok('T1 默认环境不再硬编码 prod',
    !str_contains($flowSvcSrc, "where('f.env', 'prod')")
        && str_contains($flowSvcSrc, 'EsignClient::env()'),
    '硬编码 prod 会让 sandbox 实例的列表恒为空');
ok('T1 支持 env=all（跨环境排查）', str_contains($flowSvcSrc, "!== 'all'"));

// ---- 行为断言：默认值跟随实例环境 ----
set_config('esign', ['env' => 'sandbox']);
$f = [];
$o = [];
ok('T2 未指定 env 时默认取实例环境（sandbox 实例 → sandbox）',
    $flowSvc::resolveEnv('', $f, $o) === 'sandbox');

set_config('esign', ['env' => 'prod']);
$f = [];
$o = [];
ok('T2 prod 实例仍默认看生产数据（与改动前行为一致，不引入回归）',
    $flowSvc::resolveEnv('', $f, $o) === 'prod');

// ---- 行为断言：搜索表单的 env 生效，且被剥离（防重复 AND）----
$f = ['env' => 'sandbox', 'uid' => '5'];
$o = ['env' => '=', 'uid' => '='];
$envResolved = $flowSvc::resolveEnv('', $f, $o);
ok('T3 搜索表单选「环境=沙箱」→ 生效（原实现恒为 0）', $envResolved === 'sandbox');
ok('T3 同时把 env 从 filters/ops 剥离（防同一字段 AND 两次）',
    !isset($f['env']) && !isset($o['env']),
    '不剥离会变成 env=prod AND env=sandbox → 恒空');
ok('T3 剥离只影响 env，其它搜索条件保留',
    ($f['uid'] ?? '') === '5' && ($o['uid'] ?? '') === '=');

// ---- 行为断言：优先级与容错 ----
$f = ['env' => 'sandbox'];
$o = ['env' => '='];
ok('T4 URL 参数 env 优先于搜索表单（且仍剥离 filter.env）',
    $flowSvc::resolveEnv('prod', $f, $o) === 'prod' && !isset($f['env']));
$f = [];
$o = [];
ok('T4 env=all 表示不施加环境条件',
    $flowSvc::resolveEnv('all', $f, $o) === 'all');
$f = [];
$o = [];
ok('T4 env 大小写与首尾空白容错',
    $flowSvc::resolveEnv(' SANDBOX ', $f, $o) === 'sandbox');
// 边界：filter 里 env 为空字符串时不应「抢占」默认值（仍回落实例环境）
$f = ['env' => ''];
$o = ['env' => '='];
ok('T4 filter 中 env 为空字符串时不抢占默认（回落实例环境）',
    $flowSvc::resolveEnv('', $f, $o) === 'prod',
    '空字符串若被判为有效条件，会得到 where env=\'\' 而恒空');

// ---- 前端：搜索下拉需能选「全部」----
$flowJsSrc = read_src('public/static/admin/js/esign/esign_sign_flow.js');
ok('T5 前端「环境」搜索下拉提供「全部」选项',
    str_contains($flowJsSrc, 'ENV_SEARCH_LIST') && str_contains($flowJsSrc, "all: '全部'"));
ok('T5 搜索下拉与详情展示用不同映射（避免详情显示"全部"）',
    str_contains($flowJsSrc, 'selectList: ENV_SEARCH_LIST')
        && str_contains($flowJsSrc, 'ENV_TEXT[flow.env]'),
    '合用一个映射会让详情页出现「全部」这种非枚举值');

// ---- 诊断命令（只读）----
$diagSrc = read_src('app/command/EsignFlowDiag.php');
ok('T6 提供列表诊断命令',
    class_exists(\app\command\EsignFlowDiag::class) && str_contains($diagSrc, "'esign:flow-diag'"));
ok('T6 诊断调用真实服务方法（不另写一份查询，避免口径漂移）',
    str_contains($diagSrc, 'getFlowList(') && str_contains($diagSrc, 'EsignSignFlowService'));
foreach ([['->save(', '写入'], ['->update(', '更新'], ['->insert(', '插入'], ['->delete(', '删除']] as $w) {
    ok('T6 诊断命令只读，不含「' . $w[0] . '」',
        !str_contains($diagSrc, $w[0]),
        '诊断命令不得改动数据（' . $w[1] . '）');
}

set_config('esign', ['env' => 'prod']);   // 恢复默认伪配置

// ===========================================================================
// U. 设级入口统一收口（ensureRegistered）
//    背景：三条「人工设为分销员」入口历史行为不一致 —— setDistributor 会建记录，
//          而 UsersService::edit / upgradeReferrerToBoss 只写 users 不建记录。
//          后果：门禁 compute() 查不到记录 → 直接判无效 → 邀请资格与开班课准入被收回。
//          实测（2026-10）：99 名分销员中 16 人无记录（16.2%），名下共 36 个直推下级。
// ===========================================================================
section('U. 设级入口统一收口');

$udSrc = read_src('app/common/model/user/UserDistributor.php');
$usSrc = read_src('app/admin/service/UsersService.php');
$dasSrc = read_src('app/admin/service/distributor/DistributorAdminService.php');

ok('U1 提供 ensureRegistered 补建方法',
    str_contains($udSrc, 'public static function ensureRegistered'));
ok('U1 三条设级入口统一调用 completeRegistration（收口）',
    str_contains($dasSrc, 'completeRegistration($uid, $operatorId)')
        && str_contains($usSrc, 'completeRegistration((int)$id, (int)$actUid)'),
    '漏任一处 → 该入口仍会产出「有身份无记录」或「仍在市场4」的用户');
ok('U1 admin 层不得用 createApply 承接设级',
    !str_contains($dasSrc, 'createApply') && !str_contains($usSrc, 'createApply'),
    'createApply 写 status=1（待签署），会把「已注册分销员/老板」错标为「待签署」');

// ---- 语义约束 ----
ok('U2 写 status=5（与 setDistributor 口径一致）',
    str_contains($udSrc, "'status'           => self::STATUS_REGISTERED"));

// 方法体切片：后续断言只检查 ensureRegistered 内部，避免被文件其它方法干扰
$ensureBody = substr($udSrc, (int)strpos($udSrc, 'function ensureRegistered'), 2600);

// 已有记录分支的精确切片：从 `if ($existing) {` 到该分支的 `return true;`
$branchStart = (int)strpos($ensureBody, 'if ($existing) {');
$branchEnd = strpos($ensureBody, 'return true;', $branchStart);
$existBranch = ($branchStart > 0 && $branchEnd !== false)
    ? substr($ensureBody, $branchStart, $branchEnd - $branchStart)
    : '';

ok('U2 已有记录时**不推进流程状态**（仅补豁免）',
    $existBranch !== '' && !str_contains($existBranch, 'STATUS_REGISTERED'),
    '若统一提升为 status=5，会把 0 元分销员的 status=1 待签署直接跳级，绕过签署流程');
ok('U2 不写 status=1', !str_contains($ensureBody, 'STATUS_WAIT_SIGN'));
ok('U2 create_time 用秒（本表特例，勿改毫秒）',
    str_contains($ensureBody, '$now = time();') && !str_contains($ensureBody, 'msectime'),
    '本表 create_time 全表实存秒；写毫秒会让本行排序排到 2286 年外');

// ---- D11-(b) 豁免判定 ----
ok('U3 定义 type=4 留痕常量（替代魔术数字）',
    str_contains($udSrc, 'const SIGN_TRACE_DOCUMENT_TYPE = 4;'));
ok('U3 口径 B：补建时一律置 agreement_exempt=1',
    str_contains($ensureBody, "'agreement_exempt' => 1,"),
    '口径 B（2026-10-12 产品确认）：人工设为分销员即视为有效协议，不按留痕区分');
ok('U3 口径 B：豁免补齐也不按留痕区分（留痕仅用于审计日志）',
    $existBranch !== '' && str_contains($existBranch, 'ensureSignExempt')
        && !preg_match('#\$hasSignTrace \|\|#', $udSrc)
        && str_contains($udSrc, '仅写入审计日志'),
    '若仍以「无留痕」为条件，已签署过旧协议的用户点设为分销员就不会进豁免（实测踩到）');
ok('U3 已有记录时补齐豁免（「设为分销员」按钮 100% 走这条路径）',
    $existBranch !== '' && str_contains($existBranch, 'ensureSignExempt'),
    '该按钮是行内操作，只出现在已有记录的行上；不在此补豁免则按钮永不生效');
ok('U3 豁免变更后清门禁缓存',
    str_contains($udSrc, 'AgreementGateService::invalidate($uid);')
        && str_contains($udSrc, '豁免变更**必须**清门禁缓存'),
    '不清缓存则最长 300 秒内仍按旧值拦截，表现为「后台设了但用户还是进不去」');

// ---- 结构约束：调用必须在 if 之外（否则对行内按钮永不执行）----
// 只在 setDistributor 方法体内断言 —— 文件里 getDetail() 也有 `if (empty($record)) {`，
// 全局匹配会误伤（本断言第一版即因此假失败）
$setDistStart = (int)strpos($dasSrc, 'function setDistributor');
$setDistNext = strpos($dasSrc, 'function ', $setDistStart + 10);
$setDistBody = $setDistStart > 0
    ? substr($dasSrc, $setDistStart, ($setDistNext !== false ? $setDistNext - $setDistStart : 2000))
    : '';
ok('U5 setDistributor 的收口调用不在「空记录」分支内',
    $setDistBody !== ''
        && !str_contains($setDistBody, 'if (empty($record)) {')
        && str_contains($setDistBody, 'completeRegistration($uid, $operatorId)'),
    '只在空记录分支调用 = 对「行内设为分销员」按钮永不执行（2026-10-12 实测踩到）');

// ===========================================================================
// V. 「成为正式分销员」联动收口（DistributorOnboardingService）
//    背景：后台「设为分销员」只做半套，漏掉 市场落位 / 清零0元身份 / 开班课权益，
//          导致「已是分销员却仍在市场4」「一直显示升级中」「开班课无权益」。
// ===========================================================================
section('V. 成为正式分销员联动收口');

$onbSrc = read_src('app/common/service/distributor/DistributorOnboardingService.php');
$dsSrc = read_src('app/api/service/distributor/DistributorService.php');

ok('V1 提供 completeRegistration 收口方法',
    str_contains($onbSrc, 'public function completeRegistration(int $uid, int $operatorId = 0): bool'));
ok('V1 completeRegistration 内部调用 ensureRegistered（记录+豁免）',
    str_contains($onbSrc, 'UserDistributor::ensureRegistered($uid);'));

// 🔴 核心：市场落位条件必须含 4（0 元市场）。旧实现只判 ==0，对 =4 直接跳过，
//    这正是「已是分销员却仍在市场 4」的成因
ok('V2 市场落位条件包含 0 **和 4**（旧实现只处理 0）',
    str_contains($onbSrc, "in_array((int)\$relation['mark_area'], [0, 4], true)"),
    '只处理 0 会让 mark_area=4（0元市场）的用户永远入不了正式市场');
ok('V2 市场落位后校验上级 1&2 布局',
    str_contains($onbSrc, '$this->upgradeReferrerToBoss($referralId, $operatorId);'));
ok('V2 上级升老板时也补记录 + 清 0 元标记',
    str_contains($onbSrc, 'UserDistributor::ensureRegistered($referralId);')
        && str_contains($onbSrc, "'is_zero_distributor' => 0,"),
    '上级自己无记录同样会被门禁拦；升老板后仍挂「升级中」角标同样矛盾');
ok('V3 清零 is_zero_distributor（消除「升级中」角标）',
    str_contains($onbSrc, "'is_zero_distributor' => 0,"));
ok('V3 开通开班课权益',
    str_contains($onbSrc, '$this->grantOpenClassBenefits($uid);'));
ok('V3 有意不改 im_status（避免把用户踢下线）',
    !str_contains($onbSrc, "'im_status'") && str_contains($onbSrc, '有意**不**改动'),
    '正式注册路径会开 IM 并强制退出登录，后台设级不应照搬');
ok('V4 grantOpenClassBenefits 单一实现（DistributorService 委托）',
    str_contains($dsSrc, '(new DistributorOnboardingService())->grantOpenClassBenefits($uid);'),
    '两份拷贝会随时间漂移');
ok('V4 幂等：已是「已注册分销员」不重复写',
    str_contains($onbSrc, '(int)$record[\'status\'] !== UserDistributor::STATUS_REGISTERED'));
ok('V4 异常不外抛（留痕后返回 false）',
    str_contains($onbSrc, "setErrLog('完成正式分销员联动失败 uid:'"));
ok('V5 UsersService 不再保留旧的两份实现',
    !str_contains($usSrc, 'private function assignMarket')
        && !str_contains($usSrc, 'private function upgradeReferrerToBoss'),
    '留着会形成第二份实现，与收口服务漂移');

// ---- 健壮性 ----
ok('U4 异常不向外抛（补记录是附带动作）',
    str_contains($udSrc, "setErrLog('补建分销员申请记录失败 uid:'") && str_contains($udSrc, 'return false;'),
    '抛异常会连带让「设级」主流程失败');
ok('U4 非法 uid 直接返回 false',
    str_contains($udSrc, 'if ($uid <= 0) {'));

// ===========================================================================
// W. 开班课准入的「已签署协议」口径（2026-10 产品确认）
//    背景：开班课原先复用 D14 门禁，只认 e签宝记录 + 豁免。而 e签宝是本轮新增，
//          生产上无历史数据 → 所有「买了礼包 + 签了承诺书(sign_time>0)」的存量
//          用户升级后会**全部失去开班课**。现改为开班课专用口径，**与邀请资格分开**。
// ===========================================================================
section('W. 开班课准入的协议口径');

$udCls = \app\common\model\user\UserDistributor::class;
$udSrc2 = read_src('app/common/model/user/UserDistributor.php');
$gateSrc = read_src('app/common/service/distributor/AgreementGateService.php');
$ccSrc = read_src('app/api/service/course/CourseClassService.php');
$csSrc = read_src('app/api/service/course/CourseService.php');

// ---- 结构 / 接线 ----
ok('W1 提供开班课专用的 hasSignedAgreement()',
    str_contains($udSrc2, 'public static function hasSignedAgreement'));
ok('W1 判定逻辑抽为纯函数 decideSignedAgreement()（便于行为断言）',
    str_contains($udSrc2, 'public static function decideSignedAgreement'));

// 方法体切片，精确断言「谁调用谁」
$invStart = (int)strpos($udSrc2, 'function isEligibleInviter');
$invBody  = $invStart > 0 ? substr($udSrc2, $invStart, 1600) : '';
$eligStart = (int)strpos($udSrc2, 'function isEligible(int $uid)');
$eligBody  = $eligStart > 0 ? substr($udSrc2, $eligStart, 2000) : '';

ok('W1 开班课准入改用 hasSignedAgreement()',
    str_contains($eligBody, 'return self::hasSignedAgreement($uid);'));
ok('W1 开班课准入**不再**直接用 D14 门禁',
    !str_contains($eligBody, 'return AgreementGateService::hasValidAgreement($uid);'),
    '改回去会让存量「买包+签承诺书」用户全部失去开班课');
ok('W2 邀请资格**仍用** D14 门禁（口径刻意分开）',
    str_contains($invBody, 'return AgreementGateService::hasValidAgreement($uid);'),
    '分开的原因：开班课是已付费权益要放宽，邀请资格是对外安全边界要保持严格');
ok('W2 门禁头注释已声明开班课不再使用本类',
    str_contains($gateSrc, '开班课准入已不再走本门禁'));

// ---- 真值表：判定顺序（行为断言，不连库）----
$T = function (array $record, bool $esign) use ($udCls): bool {
    return (bool)$udCls::decideSignedAgreement($record, $esign);
};

ok('W3 ① 无 user_distributor 记录 → 未签',
    $T([], false) === false);
ok('W3 ② 豁免 → 已签（后台设级人群）',
    $T(['agreement_exempt' => 1, 'resign_status' => 0, 'sign_time' => 0], false) === true);
ok('W3 ② 豁免优先于 ③待重签（豁免人群不受重签影响）',
    $T(['agreement_exempt' => 1, 'resign_status' => 1, 'sign_time' => 0], false) === true);
ok('W3 ④ 存量承诺书 sign_time>0 → 已签（**这是本次修复的核心分支**）',
    $T(['agreement_exempt' => 0, 'resign_status' => 0, 'sign_time' => 1780000000], false) === true,
    '只认 e签宝时该用户会被判未签 → 买了礼包也看不到开班课');
ok('W3 ⑤ e签宝已完成 → 已签（新协议）',
    $T(['agreement_exempt' => 0, 'resign_status' => 0, 'sign_time' => 0], true) === true);
ok('W3 ⑥ 无任何凭证 → 未签',
    $T(['agreement_exempt' => 0, 'resign_status' => 0, 'sign_time' => 0], false) === false);

// 🔴 顺序红线：待重签必须拦住，不能被存量 sign_time / e签宝旧记录放行
ok('W3 ③ 待重签优先于 ④存量 sign_time（重签者不得靠旧记录通过）',
    $T(['agreement_exempt' => 0, 'resign_status' => 1, 'sign_time' => 1780000000], false) === false,
    '顺序写反会让「待重签」用户直接放行 —— 这是最容易犯的错');
ok('W3 ③ 待重签优先于 ⑤e签宝已完成',
    $T(['agreement_exempt' => 0, 'resign_status' => 1, 'sign_time' => 0], true) === false);
ok('W3 已重签完成（resign_status=2）+ 存量签署 → 已签',
    $T(['agreement_exempt' => 0, 'resign_status' => 2, 'sign_time' => 1780000000], false) === true,
    '重签完成后应恢复准入，不能被 ③ 的判定误伤');
ok('W3 0 元签署（zero_signed 场景）由 sign_time>0 覆盖',
    $T(['agreement_exempt' => 0, 'resign_status' => 0, 'sign_time' => 1780000000], false) === true,
    '0 元签署只置 zero_signed=1 + sign_time，status 保持 1');
ok('W3 字段缺失（旧行/缺列）按未签处理，不抛异常',
    $T(['agreement_exempt' => null, 'resign_status' => null, 'sign_time' => null], false) === false);

// ---- 服务层注释与实际口径一致 ----
ok('W4 开班课列表/课程服务注释已写明含存量协议',
    str_contains($ccSrc, 'hasSignedAgreement')
        && str_contains($csSrc, 'hasSignedAgreement'),
    '注释仍写「D14 门禁」会误导后人把口径改回去');

// ===========================================================================
// 汇总
// ===========================================================================
echo PHP_EOL . str_repeat('-', 60) . PHP_EOL;
echo "通过 {$passed} 项，失败 {$failed} 项" . PHP_EOL;
if ($failed > 0) {
    echo PHP_EOL . '失败明细：' . PHP_EOL;
    foreach ($errors as $e) {
        echo '  - ' . $e . PHP_EOL;
    }
    exit(1);
}
echo '全部通过' . PHP_EOL;
exit(0);
