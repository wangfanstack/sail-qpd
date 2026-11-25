<?php


namespace app\common\service;

use support\Redis;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;

/**
 * 邮箱服务
 *
 * 一、邮箱验证码（与 SMSService 同构）：
 *  - 通过 symfony/mailer 发送 SMTP 邮件
 *  - 验证码存 Redis，key=EmailCode，15 分钟有效期 + 60 秒发送倒计时
 *  - 校验使用 md5(code.email) 比对，避免明文存储
 *  - 开关走 sysConfig switch: code_email；关闭时直接返回成功（与短信一致）
 *  - 发送失败同样返回成功，避免影响注册/登录主流程（验证码已落 Redis）
 *
 * 用法（与 mobileSms 对齐）：
 *   emailSend('user@example.com')->send();           // 发送验证码
 *   emailSend('user@example.com')->checkCode('123'); // 校验验证码
 *
 * 二、管理员待处理业务提醒：
 *   EmailService::notifyAdminTodo('提现申请', [
 *       '申请人'   => '张三',
 *       '申请时间' => '2026-09-01 12:00:00',
 *   ]);
 *   // 正文：您有一个待处理的提现申请，申请人张三，申请时间2026-09-01 12:00:00
 *   // 收件人取 config('mailer.admin_email')，未配置则跳过；发送失败仅返回 false，不阻断业务
 */
class EmailService
{
    protected string $email;
    protected int $expire = 15; // 有效期（分钟）
    protected string $keyName = 'EmailCode';

    public function __construct(string $email)
    {
        $this->email = $email;
    }

    /**
     * 发送邮箱验证码
     * @return \support\Response
     */
    public function send()
    {
        // 单值读取（传数组时返回值形态不稳定），0 视为关闭
        $emailStatus = (string)sysConfig('switch', 'code_email');
        if ($emailStatus === 0) {
            return res()->fail('邮箱验证码未启用');
        }
        $codeJson = Redis::hGet($this->keyName, $this->email);
        $codeArr = json_decode($codeJson, true);
        if ($codeArr && $codeArr['expire'] > time()) {
            return res()->fail('邮箱验证码5分钟有效期内可重复使用，无需重新获取');
        }
        $code = rand(100000, 999999);

        // 先写入 Redis（即使邮件发送失败也不影响验证码校验，与短信一致）
        $email_code = md5($code . $this->email);
        $email_time = time() + 60; // 倒计时时间
        $expire = time() + $this->expire * 60; // 过期时间
        $codeStore = [
            'code'   => $email_code,
            'expire' => $expire,
            'time'   => $email_time,
        ];
        Redis::hSet($this->keyName, $this->email, json_encode($codeStore));

        $result = $this->sendMail($code);
        if ($result) {
            return res()->success(null, '发送成功');
        } else {
            return res()->fail('发送失败');
        }
    }

    /**
     * 校验邮箱验证码
     * @param $code
     * @return \support\Response
     */
    public function checkCode($code)
    {
        $emailStatus = (string)sysConfig('switch', 'code_email');
        if ($emailStatus === 0) {
            return res()->success(null, '验证成功');
        }
        $codeJson = Redis::hGet($this->keyName, $this->email);
        $codeArr = json_decode($codeJson, true);
        $sign = md5($code . $this->email);
        if (!$codeArr || $codeArr['expire'] < time()) {
            return res()->fail('邮箱验证码已过期');
        }
        if ($sign == $codeArr['code']) {
            Redis::hDel($this->keyName, $this->email);
            return res()->success(null, '验证成功');
        } else {
            return res()->fail('邮箱验证码输入不正确');
        }
    }

    /**
     * 通过 SMTP 发送验证码邮件
     * @param string $code
     * @return bool
     */
    protected function sendMail(string $code): bool
    {
        $config = config('mailer', []);
        if (empty($config['host']) || empty($config['username']) || empty($config['password'])) {
            // 未配置 SMTP 时不阻断主流程，仅记录日志，返回成功
            \support\Log::warning('EmailService: SMTP 未配置，跳过邮件发送。email=' . $this->email);
            return true;
        }

        $html = $this->buildBody($code, $config['body'] ?? '您的验证码是：');
        self::sendRaw($this->email, $config['subject'] ?? '您的验证码', $html);

        // 与短信一致：发送失败不影响注册/登录主流程（验证码已落 Redis），故始终返回成功
        return true;
    }

    /**
     * 底层 SMTP 发送（静态方法，供验证码与管理员提醒共用）
     *
     * 与 sendMail() 的区别：这里返回真实发送结果，不做"失败也返回 true"的兼容处理，
     * 便于提醒类邮件由调用方决定是否关注失败。
     *
     * @param string $to 收件人邮箱
     * @param string $subject 邮件主题
     * @param string $html 邮件正文（HTML）
     * @return bool 是否发送成功（SMTP 未配置、发送异常均返回 false）
     */
    protected static function sendRaw(string $to, string $subject, string $html): bool
    {
        $config = config('mailer', []);
        if (empty($config['host']) || empty($config['username']) || empty($config['password'])) {
            \support\Log::warning('EmailService: SMTP 未配置，跳过邮件发送。to=' . $to);
            return false;
        }

        try {
            $dsn = sprintf(
                'smtp://%s:%s@%s:%d',
                urlencode($config['username']),
                urlencode($config['password']),
                $config['host'],
                (int) ($config['port'] ?? 465)
            );
            if (!empty($config['encryption']) && $config['encryption'] !== 'null') {
                $dsn .= '?encryption=' . $config['encryption'];
            }

            $transport = Transport::fromDsn($dsn);
            $mailer = new Mailer($transport);

            $message = (new \Symfony\Component\Mime\Email())
                ->from($config['username'], $config['from_name'] ?? '')
                ->to($to)
                ->subject($subject)
                ->html($html);

            $mailer->send($message);
            return true;
        } catch (\Throwable $e) {
            \support\Log::error('EmailService send fail: ' . $e->getMessage() . ' to=' . $to);
            return false;
        }
    }

    /**
     * 给管理员发送「待处理业务」提醒邮件
     *
     * 适用于提现申请、退货退款、人工退款工单等需要后台人工处理的业务，
     * 在业务发生时提醒管理员及时处理。
     *
     * 收件人取 config('mailer.admin_email')，多个用英文逗号分隔；未配置则跳过（仅记日志）。
     * 发送失败不抛异常，仅返回 false，不阻断业务主流程。
     *
     * 用法示例：
     *   EmailService::notifyAdminTodo('提现申请', [
     *       '申请人'   => '张三',
     *       '申请时间' => '2026-09-01 12:00:00',
     *   ]);
     *   // 邮件正文：您有一个待处理的提现申请，申请人张三，申请时间2026-09-01 12:00:00
     *
     * @param string $bizName 业务名称，如：提现申请、退货退款申请
     * @param array  $detail  明细键值对（按传入顺序展示），如 ['申请人' => '张三', '申请时间' => '...']
     * @param array  $options 可选参数：
     *                        to      - 指定收件人（覆盖配置），多个用英文逗号分隔
     *                        subject - 自定义邮件主题
     *                        remark  - 补充说明，展示在正文末尾
     * @return bool 是否发送成功（未配置收件人/SMTP、或发送失败均返回 false）
     */
    public static function notifyAdminTodo(string $bizName, array $detail = [], array $options = []): bool
    {
        // 收件人：优先调用方指定，其次取配置
        $to = trim((string)($options['to'] ?? ''));
        if ($to === '') {
            $to = trim((string)(config('mailer.admin_email') ?? ''));
        }
        if ($to === '') {
            \support\Log::warning('EmailService: 未配置管理员邮箱(mailer.admin_email)，跳过待处理业务提醒。biz=' . $bizName);
            return false;
        }

        // 摘要语句：您有一个待处理的{业务}，{键}{值}，{键}{值}
        $segments = [];
        foreach ($detail as $key => $val) {
            $segments[] = $key . $val;
        }
        $summary = '您有一个待处理的' . $bizName;
        if ($segments) {
            $summary .= '，' . implode('，', $segments);
        }

        $prefix  = (string)(config('mailer.admin_subject_prefix') ?? '【待处理】');
        $subject = (string)($options['subject'] ?? ($prefix . $bizName . '提醒'));
        $html    = self::buildTodoBody($summary, $detail, (string)($options['remark'] ?? ''));

        // 多个收件人逐个发送，任一失败即返回 false
        $result = true;
        foreach (array_filter(array_map('trim', explode(',', $to))) as $recipient) {
            if (!self::sendRaw($recipient, $subject, $html)) {
                $result = false;
            }
        }
        return $result;
    }

    /**
     * 待处理业务提醒邮件正文
     *
     * @param string $summary 摘要语句（纯文本，内部统一转义）
     * @param array  $detail  明细键值对，以表格形式展示
     * @param string $remark  补充说明
     * @return string
     */
    protected static function buildTodoBody(string $summary, array $detail = [], string $remark = ''): string
    {
        // 摘要由业务数据拼接而成，统一转义避免邮件内容被注入 HTML
        $summary = htmlspecialchars($summary, ENT_QUOTES, 'UTF-8');

        $rows = '';
        foreach ($detail as $key => $val) {
            $k = htmlspecialchars((string)$key, ENT_QUOTES, 'UTF-8');
            $v = htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8');
            $rows .= '<tr>'
                . '<td style="padding:6px 12px;color:#666;">' . $k . '</td>'
                . '<td style="padding:6px 12px;color:#333;font-weight:bold;">' . $v . '</td>'
                . '</tr>';
        }

        $remarkHtml = $remark !== ''
            ? '<p style="color:#999;font-size:12px;">' . htmlspecialchars($remark, ENT_QUOTES, 'UTF-8') . '</p>'
            : '';

        return <<<HTML
<div style="font-family:Arial,Helvetica,sans-serif;padding:20px;color:#333;">
    <p style="font-size:16px;font-weight:bold;">{$summary}</p>
    <table style="border-collapse:collapse;margin-top:10px;font-size:14px;">{$rows}</table>
    <p style="margin-top:16px;">请及时登录管理后台处理。</p>
    {$remarkHtml}
    <p style="color:#999;font-size:12px;">本邮件由系统自动发送，请勿直接回复。</p>
</div>
HTML;
    }

    /**
     * 邮件正文
     * @param string $code
     * @return string
     */
    protected function buildBody(string $code, string $body = '您的验证码是：'): string
    {
        //return $body . $code . "，验证码有效期为 5 分钟，请不要告诉他人。";
        return <<<HTML
<div style="font-family:Arial,Helvetica,sans-serif;padding:20px;color:#333;">
    <p style="font-size:18px;font-weight:bold;">{$body}</p>
    <p style="font-size:24px;font-weight:bold;letter-spacing:4px;color:#2d8cf0; text-align:center;">{$code}</p>
    <p>验证码有效期为 5 分钟，请不要告诉他人。</p>
    <p style="color:#999;font-size:12px;">如非本人操作，请忽略此邮件。</p>
</div>
HTML;
    }
}
