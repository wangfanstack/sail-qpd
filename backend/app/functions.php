<?php

use app\admin\service\AdminAuthService;
use app\common\service\user\UserService;
use support\Log;

/**
 * 获取系统配置信息
 * @param string $group
 * @param $name
 * @return array|false|string
 * @throws \think\db\exception\DataNotFoundException
 * @throws \think\db\exception\DbException
 * @throws \think\db\exception\ModelNotFoundException
 */
function sysConfig(string $group, $name = null)
{
    $service = new \app\common\service\SystemService();
    if (is_null($name)) {
        return $service->getConfigByGroup($group);
    }
    if (is_string($name)) {
        $name = [$name];
    }
    return $service->getConfig(...$name);
}

/**
 * 获取数组参数
 * @param $lang /语言包名
 * @return \app\common\service\ConfigArrayService
 */
function arrConfig(string $lang = 'zh-cn')
{
    return new \app\common\service\ConfigArrayService($lang);
}

/**
 * auth权限验证
 * @param string $name
 * @param string|null $method /请求方式
 * @return bool
 */
function auth(string $name, string $method = null)
{
    $authService = new AdminAuthService(request()->admin);
    return $authService->checkAuth($name, $method);
}

/**
 * 响应Response
 * @return \app\common\service\CHttpResponse
 */
function res()
{
    return new \app\common\service\CHttpResponse();
}

/**
 * 用户账户服务函数
 * 增示例：account(1)->typeCode('withdrawCancel')->coinId(1)->send(120);
 * 减示例：account(1)->typeCode('withdrawOut')->coinId(1)->dec()->send(120);
 * 可选参数：->fromId($from_id)、->fromUid($from_uid)
 * 查余额示例：单个账户 account(1)->coinId(1)->balance()
 *           所有账户 account(1)->balances()
 * @param $uid /用户id
 * @return \app\common\service\AccountService
 */
function account($uid)
{
    return new \app\common\service\AccountService($uid);
}

/**
 * 手机短信
 * @param $mobile
 * 例发送：$result = mobileSms('18200000001')->send();
 * 例验证：$result = mobileSms('18200000001')->checkCode('475520');
 *  返回： $this->result($result);
 * @return \app\common\service\SMSService
 */
function mobileSms($mobile)
{
    return new \app\common\service\SMSService($mobile);
}

/**
 * 邮箱验证码
 * @param $email
 * 例发送：$result = emailSend('user@example.com')->send();
 * 例验证：$result = emailSend('user@example.com')->checkCode('475520');
 *  返回： $this->result($result);
 * @return \app\common\service\EmailService
 */
function emailSend($email)
{
    return new \app\common\service\EmailService($email);
}

/**
 * 用户注册公用函数
 * @param $first /编号首字母(默认为U)
 * 例1手机号+邀请码注册：$result = userReg()->invCode('邀请码')->uMobile('手机号')->put('登录密码', '安全密码[可选]');
 * 例2邮箱无邀请码注册：$result = userReg()->uEmail('邮箱号')->put('登录密码');
 * 例3绑定邀请码：$result = userReg()->invCode('邀请码')->bind('用户id');
 * 返回：$this->result($result);
 * @return \app\common\service\RegisterService
 */
function userReg($first = 'U')
{
    return new \app\common\service\RegisterService($first);
}

/**
 * 用户函数
 * @param $uid
 * @return UserService
 */
function user($uid)
{
    return \support\Container::make(UserService::class, ['uid' => $uid]);
}

/**
 * redis队列服务
 * @param string $queuePrefix /队列代码(队列名称的前缀如：bonus-queue 取 bonus)
 * 例1秒结：queue('bonus')->send(['id'=>'1', 'name'=>'U100212', 'from_id'=>'20']);
 * 例2延迟结算：queue('bonus')->setDelay(100)->send(['id'=>'1', 'name'=>'U100212', 'from_id'=>'20']);
 * @return \app\common\service\QueueService
 */
function queue(string $queuePrefix)
{
    return new \app\common\service\QueueService($queuePrefix);
}

/**
 * OSS 源站域名（上传/回源/直连 OSS 场景使用，不要用于对外展示 URL）
 *
 * 取值优先级：sysConfig('oss').aliyun_bucket_host → 按 bucket + region 拼装。
 * 例：https://mall.oss-cn-shenzhen.aliyuncs.com 或 //mall.oss-cn-shenzhen.aliyuncs.com
 */
function ossOriginHost(): string
{
    $oss = sysConfig('oss');
    $host = trim((string)($oss['aliyun_bucket_host'] ?? ''));
    if ($host !== '') {
        return rtrim($host, '/');
    }
    $bucket = (string)($oss['aliyun_bucket'] ?? '');
    if ($bucket === '') {
        return '';
    }
    $region = (string)($oss['aliyun_oss_region'] ?? '');
    if ($region !== '' && strpos($region, 'oss-') !== 0) {
        $region = 'oss-' . $region;
    }
    return '//' . $bucket . '.' . $region . '.aliyuncs.com';
}

/**
 * 资源对外访问域名（图片/视频/附件等所有「读取用」URL 统一走这里）
 *
 * 取值优先级：
 *   1. CDN 加速域名：sysConfig('oss').aliyun_cdn_host（后台「系统配置 → oss」新增项）
 *   2. .env 兜底：config('oss.cdn_host')（OSS_CDN_HOST=）
 *   3. 回退 OSS 源站域名（未配置 CDN 时与历史行为完全一致）
 *
 * 注意：上传（STS 直传 / PUT）必须走 OSS 源站，仅「读取/展示」的 URL 走 CDN。
 */
function ossCdnHost(): string
{
    $oss = sysConfig('oss');
    $cdn = trim((string)($oss['aliyun_cdn_host'] ?? ''));
    if ($cdn === '') {
        $cdn = trim((string)config('oss.cdn_host', ''));
    }
    return $cdn !== '' ? rtrim($cdn, '/') : ossOriginHost();
}

/**
 * 将「指向 OSS 源站」的 URL 改写为 CDN 加速域名（其余 URL 原样返回）
 *
 * - 仅替换 scheme/host，path、query、fragment 全部保留：
 *   OSS 签名参数（Expires / OSSAccessKeyId / Signature）与 x-oss-process 等原样透传，
 *   由 CDN 节点携带回源；OSS 签名不包含 Host，域名替换不影响签名校验。
 * - 非 OSS 域名（VOD 播放域名、第三方地址）不做任何改动；
 * - 未配置 CDN（ossCdnHost() === 源站）时原样返回，保证向后兼容。
 */
function ossUrlToCdn(string $url): string
{
    $origin = ossOriginHost();
    $cdn = ossCdnHost();
    if ($url === '' || $origin === '' || $cdn === $origin) {
        return $url;
    }
    $originHost = parse_url(strpos($origin, '//') === 0 ? 'https:' . $origin : $origin, PHP_URL_HOST);
    if (!$originHost) {
        return $url;
    }
    return (string)preg_replace_callback(
        '#^(https?:)?//' . preg_quote($originHost, '#') . '(?::\d+)?#i',
        static fn() => $cdn,
        $url,
        1
    );
}

/**
 * 相对路径 → 完整访问 URL（统一走 CDN，未配置时回退 OSS 源站）
 * - path 为完整 http(s) URL 时：指向 OSS 源站的自动改写为 CDN 域名，其余原样返回。
 */
function ossFullUrl(?string $path): string
{
    $path = $path === null ? '' : trim($path);
    if ($path === '') {
        return '';
    }
    if (preg_match('/^https?:\/\//i', $path)) {
        return ossUrlToCdn($path);
    }
    return ossCdnHost() . '/' . ltrim($path, '/');
}

/**
 * 将文件(图片)地址转成数组返回
 * @param string|null $value
 * @return array ['path': '原始路径', 'url': '完整url地址（CDN 优先）']
 * @throws \think\db\exception\DataNotFoundException
 * @throws \think\db\exception\DbException
 * @throws \think\db\exception\ModelNotFoundException
 */
function getFilesAttr(string|null $value)
{
    if (empty($value)) {
        return ['path' => null, 'url' => null];
    }
    // 是否是url（指向 OSS 源站的完整地址统一改写为 CDN 域名）
    if (filter_var($value, FILTER_VALIDATE_URL) !== false) {
        return ['path' => $value, 'url' => ossUrlToCdn($value)];
    }
    $images = explode('|', $value);
    $list = [];
    foreach ($images as $v) {
        $list[] = [
            'path' => $v,
            'url'  => ossFullUrl($v)
        ];
    }
    if (count($list) == 1) {
        return current($list);
    }
    return $list;
}

/**
 * 字符串命名风格转换
 * type 0 将Java风格转换为C的风格 1 将C风格转换为Java的风格
 * @param string $name 字符串
 * @param int $type 转换类型
 * @param bool $ucfirst 首字母是否大写（驼峰规则）
 * @return string
 */
function parseName(string $name, int $type = 0, bool $ucfirst = true): string
{
    if ($type) {
        $name = preg_replace_callback('/_([a-zA-Z])/', function ($match) {
            return strtoupper($match[1]);
        }, $name);

        return $ucfirst ? ucfirst($name) : lcfirst($name);
    }

    return strtolower(trim(preg_replace('/[A-Z]/', '_\\0', $name), '_'));
}

/**
 * 毫秒时间戳
 * @return int
 */
function msectime(): int
{
    list($t1, $t2) = explode(' ', microtime());
    $msectime = strval($t2) . substr($t1, 2, 3);
    return intval($msectime);
}

/**
 * 格式化时间戳
 * @param $timestamp
 * @return string
 */
function formatTime($timestamp)
{
    if ($timestamp === null || $timestamp === '') {
        return '';
    }
    $len = strlen($timestamp);
    $time = '';
    if ($len == 13) {
        $time = date('Y-m-d H:i:s', intval($timestamp / 1000));
    } elseif ($len == 10) {
        $time = date('Y-m-d H:i:s', $timestamp);
    }
    return $time;
}

/**
 * 二维数组排序
 * @param array{field:string,type:string} $order
 * @param array $data
 * @return array
 * ['id'=>'desc','sort'=>'asc']
 * type 支持排序类型 [ASC,DESC,REGULAR,NUMERIC,STRING]
 */
function arrayMultiSort(array $order, array $data): array
{
    $args = [];
    foreach ($order as $field => $type) {
        if (is_int($field)) {
            $field = $type;
            $type = 'ASC';
        }
        $args[] = array_column($data, $field);
        if (is_string($type)) {
            $type = strtoupper($type);
            $type = constant('SORT_' . $type);
        }
        $args[] = $type;
    }
    $args[] = &$data;
    call_user_func_array('array_multisort', $args);
    return $data;
}

/**
 * 日志写入
 * @param $title /功能或操作名称
 * @param Throwable|null $ex /异常信息(可为null)
 * @return void
 */
function setErrLog($title, \Throwable $ex = null): void
{
    if ($title instanceof \app\common\exceptions\AppException) {
        $ex = $title;
        $title = null;
    }
    if ($title) {
        Log::error($title);
    }
    if (!is_null($ex)) {
        Log::error($ex);
    }
}

if (!function_exists('passwordHash')) {
    /**
     * 密码hash加密
     * @param string $password /输入的密码
     * @return string /加密后的密码hash
     */
    function passwordHash(string $password)
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }
}

if (!function_exists('passwordVerify')) {
    /**
     * 密码hash验证
     * @param string $password /输入的密码
     * @param string $passwordHash /加密过的密码hash
     * @return bool /true匹配，false不匹配
     */
    function passwordVerify(string $password, string $passwordHash)
    {
        return password_verify($password, $passwordHash);
    }
}

/**
 * 随机生成数字编号
 * @param string $first
 * @param int $len 生成的字符串长度
 * @return string
 */
function randomCode(string $first = "", int $len = 6): string {
    return $first . randomString($len, 3);
}

/**
 * 随机字符串生成推荐码
 * @param int $len 生成的字符串长度
 * @param int $ty /0=大写+数字，1=小写+数字，2=大小写+数字，3=数字
 * @return string
 */
function randomString(int $len = 6, int $ty = 0): string {
    $chars1 = array("A", "B", "C", "D", "E", "F", "G", "H", "I", "J", "K", "L", "M",
        "N", "P", "Q", "R", "S", "T", "U", "V", "W", "X", "Y", "Z");
    $chars2 = array("a", "b", "c", "d", "e", "f", "g", "h", "i", "j", "k", "l", "m",
        "n", "p", "q", "r", "s", "t", "u", "v", "w", "x", "y", "z");
    $chars3 = array("1", "2", "3", "4", "5", "6", "7", "8", "9", "0");
    if($ty == 0){
        $chars = array_merge($chars1, $chars3);
    }elseif($ty == 1){
        $chars = array_merge($chars2, $chars3);
    }elseif($ty == 2){
        $chars = array_merge($chars1, $chars2, $chars3);
    }else{
        $chars = $chars3;
    }
    $charsLen = count($chars) - 1;
    shuffle($chars);    // 将数组打乱
    $output = "";
    for ($i = 0; $i < $len; $i++) {
        $output .= $chars[mt_rand(0, $charsLen)];
    }
    return $output;
}

/**
 * bcmath 入参归一化
 *
 * PHP 8.1+ 向 bc* 系列函数传 null 会触发 Deprecated（本项目 error_reporting=E_ALL，
 * 会被 webman 错误处理器转成 ErrorException 直接中断请求）；传空串则会抛 ValueError。
 * 这里统一把 null / 空串 / 布尔按 0/1 处理，其余原样交给 bcmath 校验。
 *
 * @param mixed $value
 * @return string
 */
function bcNum($value): string
{
    if ($value === null || $value === '') {
        return '0';
    }
    if (is_bool($value)) {
        return $value ? '1' : '0';
    }
    return (string)$value;
}

/**
 * 两数相加
 * @param $left /第一位数
 * @param $right /第二位数
 * @param int $scale /小数位
 * @return string
 */
function add($left, $right, int $scale = 4){
    return bcadd(bcNum($left), bcNum($right), $scale);
}
/**
 * 两数相减
 * @param $left /被减数
 * @param $right /减数
 * @param int $scale /小数位
 * @return string
 */
function sub($left, $right, int $scale = 4){
    return bcsub(bcNum($left), bcNum($right), $scale);
}
/**
 * 两数相乘
 * @param $left /被乘数
 * @param $right /乘数
 * @param int $scale /小数位
 * @return string
 */
function mul($left, $right, int $scale = 4){
    return bcmul(bcNum($left), bcNum($right), $scale);
}
/**
 * 两数相除
 *
 * 注意：除数为 0 或入参非法时返回 0（保持历史兼容语义，不抛异常打断调用方），
 * **但 0 不代表有效结果**，调用方必须自行校验（如支付链路用 $rate <= 0 拦截）。
 * 每次失败都会写入 error 日志并带上入参，便于定位"金额被算成 0"的问题。
 *
 * @param $left /被除数
 * @param $right /除数
 * @param int $scale /小数位
 * @return int|string|null
 */
function div($left, $right, int $scale = 4){
    $leftNum = bcNum($left);
    $rightNum = bcNum($right);
    try {
        return bcdiv($leftNum, $rightNum, $scale);
    }catch (\DivisionByZeroError $ex){
        // bcdiv 的除零是 Error 而非 Exception，必须用 Throwable 才能捕获
        setErrLog('两数相除失败-除数为0：left=' . $leftNum . '，right=' . $rightNum . '，scale=' . $scale, $ex);
        return 0;
    }catch (\Throwable $ex){
        setErrLog('两数相除失败-入参非法：left=' . $leftNum . '，right=' . $rightNum . '，scale=' . $scale, $ex);
        return 0;
    }
}

/**
 * 两数相比较
 * @param $left /左边数
 * @param $right /右边数
 * @param int $scale /小数位
 * @return int [0相等，-1小于，1大于]
 */
function comp($left, $right, int $scale = 4){
    return bccomp(bcNum($left), bcNum($right), $scale);
}

/**
 * sha256加密函数
 * @param string $key
 * @return string
 */
function sha256(string $key): string{
    return hash('sha256', $key);
}

/**
 * 通过时间生成唯一订单号(除了前缀长度是18位)
 * @param string $first
 * @return string
 */
function createOrderSn(string $first=''): string{
    list($t1, $t2) = explode(' ', microtime());
    return $first.date('ymdHis', $t2).substr($t1,2, 6);
}

/**
 * 用户昵称脱敏处理
 * @param $string
 * @return string
 */
function hideNickName($string):string {
    $string = trim((string)($string ?? ''));
    // 如果包含"ykid_"，则指定脱敏
    if (strpos($string, 'ykid_') !== false) {
        $string = mb_substr($string, 0, 2) . "***" . mb_substr($string, -4);
        return $string;
    }
    $len = mb_strlen($string);
    if ($len <= 2) {
        $string = mb_substr($string, 0, 1) . "**";
    }elseif ($len <= 4) {
        $string = mb_substr($string, 0, 1) . "**" . mb_substr($string, -1);
    }else {
        $string = mb_substr($string, 0, 2) . "***" . mb_substr($string, -2);
    }
    return $string;
}

/**
 * 格式化金额数值，去除小数点后多余的 0
 * 例如：100.00 -> 100，10.50 -> 10.5，0.00 -> 0
 * 支持整数、小数、字符串类型；非数值类型原样返回；使用字符串处理避免精度丢失
 *
 * @param mixed $value
 * @return int|float|mixed
 */
function formatMoney($value)
{
    if (is_null($value) || $value === '' || is_bool($value)) {
        return $value;
    }

    if (!is_numeric($value)) {
        return $value;
    }

    // 统一按字符串高精度处理，避免浮点数精度误差
    $str = (string) $value;

    // 处理浮点数科学计数法
    if (is_float($value) && stripos($str, 'e') !== false) {
        $str = number_format($value, 10, '.', '');
    }

    // 去除小数点后的尾数 0 以及无意义的小数点
    if (strpos($str, '.') !== false) {
        $str = rtrim(rtrim($str, '0'), '.');
    }

    // 整数值返回 int，带小数返回 float
    if (strpos($str, '.') === false) {
        return (int) $str;
    }

    return (float) $str;
}

if (!function_exists('hideStr')) {
    /**
     * 隐藏手机号邮箱
     */
    function hideStr($str) {
        // 兼容未绑定手机号/邮箱的用户（数据库为 NULL）：避免 PHP 8.1+ 向 strpos 传 null 触发 Deprecated
        $str = (string)($str ?? '');
        if ($str === '') {
            return '';
        }
        if (strpos($str, '@') !== false) {
            $email_array = explode("@", $str);
            $count = 0;
            $str = preg_replace('/([\d\w+_-]{0,100})@/', '@', $str, -1, $count);
            $len = strlen($email_array[0]);
            $stars = '*';
            if ($len <= 6) {
                $start = substr($email_array[0], 0, 1);
                $end = substr($email_array[0], $len-1, $len);
                for ($i=0;$i<$len-3;$i++){
                    $stars.="*";
                }
            } else {
                $s_len = ($len - 4)/2;
                $start = substr($email_array[0], 0, ceil($s_len));
                $end = substr($email_array[0], $len-floor($s_len), $len);
                $stars.="***";
            }
            $prevfix = $start.$stars.$end;
            $rs = $prevfix . $str;
        } else {
            //正则手机号
            $pattern = '/(1[0-9]{1}[0-9])[0-9]{4}([0-9]{4})/i';
            if (preg_match($pattern, $str)) {
                $rs = preg_replace($pattern, '$1****$2', $str); // substr_replace($name,'****',3,4);
            } else {
                $rs = substr($str, 0, 3) . "***" . substr($str, -1);
            }
        }
        return $rs;
    }
}

/**
 * 依据经纬度获取地理名称
 * @param $poi_x [纬度]
 * @param $poi_y [经度]
 * @return array
 */
function getGeoName($poi_x, $poi_y)
{
    $url = 'http://apis.map.qq.com/ws/geocoder/v1/?location=' . $poi_x . ',' . $poi_y . '&key=OMFBZ-DUO6Q-TZH5G-GJMOH-5535O-AXFKO&get_poi=0';
    $coordinate = curlRequest($url, '', 'GET');
    return json_decode($coordinate, true);
}

/**
 * Curl请求
 * @param $url /请求url
 * @param $data [参数]
 * @param string $method [POST|GET]
 * @param bool $json /是否json格式
 * @return bool|int|string
 */
function curlRequest($url, $data, $method = 'POST', $json = false)
{
    try {
        $ch = curl_init(); //初始化CURL句柄
        curl_setopt($ch, CURLOPT_URL, $url); //设置请求的URL
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1); //设为TRUE把curl_exec()结果转化为字串，而不是直接输出
        curl_setopt($ch, CURLOPT_TIMEOUT,10); //设置10秒超时
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method); //设置请求方式

        if ($method == 'POST' && !empty($data)) {
            if ($json && is_array($data)) {
                $data = json_encode($data);
            }
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
            if ($json) { //发送JSON数据
                curl_setopt($ch, CURLOPT_HEADER, 0);
                curl_setopt($ch, CURLOPT_HTTPHEADER,
                    array(
                        'Content-Type: application/json; charset=utf-8',
                        'Content-Length:' . strlen($data),
                        'accssToken:31308ad7cc7baa923127bd670436710a64feca4a630785e1ed581c0d422873b0'
                    )
                );
            }
        } else {
            curl_setopt($ch, CURLOPT_HTTPHEADER, array("X-HTTP-Method-Override: $method"));//设置HTTP头信息
            curl_setopt($ch, CURLOPT_POSTFIELDS, $data);//设置提交的字符串
        }
        $result = curl_exec($ch);//执行预定义的CURL
        $errorno = curl_errno($ch);
        if ($errorno) {
            return $errorno;
        }
        curl_close($ch);
        return $result;
    } catch (Exception $ex) {
        setErrLog($method . '请求', $ex);
        return 'error';
    }
}
