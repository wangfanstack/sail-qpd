<?php

namespace app\command;

use app\common\service\huifu\HuifuService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * 汇付（斗拱）支付通道诊断
 *
 * 使用「后台支付配置里的真实参数」发起一次真实签名下单，用于快速定位
 * HTTP 922（网关签名错误）这类只在生产环境才暴露的问题。
 *
 * 用法：
 *   php webman huifu:doctor
 *   php webman huifu:doctor --trade-type=T_MINIAPP
 *   php webman huifu:doctor --amount=0.01
 *
 * 输出三部分：
 *   1) 配置摘要（系统号/产品号/商户号、密钥形态、签名算法）
 *   2) 由私钥推导出的商户公钥（单行 Base64）→ 与汇付控台登记的商户公钥逐字比对
 *   3) 真实下单结果（HTTP 状态码与业务报文）
 *
 * 判读：
 *   - HTTP 922：网关签名校验失败 → 密钥不配对，或系统号/产品号/商户号不属于同一主体
 *   - 返回 JSON（含 resp_code）：网关已放行，看业务报错即可
 *
 * 注意：会在汇付侧创建一笔未支付订单（默认 0.01 元，自然过期），仅用于诊断。
 */
class HuifuDoctor extends Command
{
    protected static $defaultName = 'huifu:doctor';
    protected static $defaultDescription = '汇付通道诊断：核对密钥配对并发起真实下单探测';

    protected function configure()
    {
        $this->addOption('trade-type', null, InputOption::VALUE_OPTIONAL, '交易类型（T_APP/T_MINIAPP/A_JSAPI）', 'T_APP');
        $this->addOption('amount', null, InputOption::VALUE_OPTIONAL, '探测金额（元）', '0.02');
        $this->addOption('openid', null, InputOption::VALUE_OPTIONAL, '微信场景的用户 openid（T_MINIAPP 必传）', '');
        $this->addOption('buyer-id', null, InputOption::VALUE_OPTIONAL, '支付宝场景的 buyer_id（A_JSAPI 必传）', '');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $config = sysConfig('huifu');
        if (empty($config)) {
            $output->writeln('<error>未读取到汇付通道配置（system_parameter_group.group = huifu）。请先执行 sql/add_pay_huifu_config.sql 并在后台填写配置。</error>');
            return self::FAILURE;
        }

        $service = new HuifuService($config);

        // ---- 1) 配置摘要 ----
        $output->writeln('===== 1) 配置摘要 =====');
        $output->writeln('sys_id     : ' . ($config['huifu_sysId'] ?? ''));
        $output->writeln('product_id : ' . ($config['huifu_productId'] ?? ''));
        $output->writeln('huifu_id   : ' . ($config['huifu_huifuId'] ?? ''));
        $output->writeln('gateway    : ' . ($config['huifu_gateway'] ?? 'https://api.huifu.com'));
        $output->writeln('notify_url : ' . ($config['huifu_notifyUrl'] ?? '(自动拼装)'));
        $output->writeln('signType   : ' . ($config['huifu_signType'] ?? '(默认 RSA)'));
        foreach (['wechat' => '微信', 'alipay' => '支付宝'] as $prefix => $label) {
            $output->writeln(sprintf(
                '%-10s : channel_no=%s, pay_scene=%s',
                $label,
                ($config['huifu_' . $prefix . 'ChannelNo'] ?? '') !== '' ? $config['huifu_' . $prefix . 'ChannelNo'] : '(未配置，不上送)',
                ($config['huifu_' . $prefix . 'PayScene'] ?? '') !== '' ? $config['huifu_' . $prefix . 'PayScene'] : '(未配置，不上送)'
            ));
        }

        foreach (['merchantPrivateKey' => '商户私钥', 'publicKey' => '汇付公钥'] as $field => $label) {
            $digest = $service->keyDigest($field);
            $output->writeln(sprintf(
                '%s : 长度=%d, 标记=%s, 加密=%s, 摘要=%s',
                $label,
                $digest['length'],
                $digest['marker'] === '' ? '(无)' : $digest['marker'],
                $digest['encrypted'] ? '是' : '否',
                $digest['preview']
            ));
        }

        // ---- 2) 由私钥推导商户公钥 ----
        $output->writeln('');
        $output->writeln('===== 2) 由私钥推导出的商户公钥（请与汇付控台登记的商户公钥逐字比对）=====');
        try {
            $pub = $service->merchantPublicKey();
            $output->writeln('密钥长度 : ' . $pub['bits'] . ' 位');
            $output->writeln('单行 Base64:');
            $output->writeln('  ' . $pub['single']);
            $output->writeln('完整 PEM:');
            $output->writeln($pub['pem']);
            $output->writeln('<comment>若与控台商户公钥不一致 → 当前私钥不是该系统的配对私钥，必然 922 签名错误。</comment>');
        } catch (\Throwable $e) {
            $output->writeln('<error>私钥解析失败：' . $e->getMessage() . '</error>');
            $output->writeln('常见原因：① 误把「商户公钥/汇付公钥」填进私钥字段；② 内容被截断；③ 使用了加密私钥或国密 SM2 私钥。');
            return self::FAILURE;
        }

        // ---- 3) 真实签名下单 ----
        $tradeType = (string)$input->getOption('trade-type');
        $amount = number_format((float)$input->getOption('amount'), 2, '.', '');
        $reqSeqId = 'DOCTOR' . date('YmdHis') . random_int(1000, 9999);

        $data = [
            'req_date'   => date('Ymd'),
            'req_seq_id' => $reqSeqId,
            'huifu_id'   => (string)($config['huifu_huifuId'] ?? ''),
            'trade_type' => $tradeType,
            'trans_amt'  => $amount,
            'goods_desc' => '通道诊断',
        ];

        // 与真实下单保持一致：按渠道追加 channel_no / pay_scene，便于复现 98888888 这类参数类报错
        $channelParams = $service->channelParams($tradeType);
        $data = array_merge($data, $channelParams);

        // 按需补充渠道侧参数，使小程序/支付宝 JS 也能完整探测
        $openid = (string)$input->getOption('openid');
        $buyerId = (string)$input->getOption('buyer-id');
        if (strpos($tradeType, 'T_') === 0) {
            $wxData = ['device_info' => '4'];
            $subAppid = (string)($config['huifu_wxSubAppid'] ?? '');
            if ($subAppid !== '') {
                $wxData['sub_appid'] = $subAppid;
            }
            if ($openid !== '') {
                $wxData['sub_openid'] = $openid;
            }
            $data['wx_data'] = json_encode($wxData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } elseif (strpos($tradeType, 'A_') === 0 && $buyerId !== '') {
            $data['alipay_data'] = json_encode(
                ['subject' => '通道诊断', 'buyer_id' => $buyerId],
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            );
        }

        $output->writeln('');
        $output->writeln('===== 3) 真实签名下单探测 =====');
        $output->writeln('trade_type : ' . $tradeType);
        $output->writeln('req_seq_id : ' . $reqSeqId);
        $output->writeln('渠道参数   : ' . ($channelParams === [] ? '(未配置，不上送)' : json_encode($channelParams, JSON_UNESCAPED_UNICODE)));
        $output->writeln('待签名原文 : ' . $service->signContent($data));

        try {
            $result = $service->jspay($data);
            $output->writeln('');
            $output->writeln('<info>网关已放行（签名通过），业务返回：</info>');
            $output->writeln(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $output->writeln('→ 后续若仍有报错，按 resp_code / resp_desc 处理业务问题。');
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $message = $e->getMessage();
            $output->writeln('');
            $output->writeln('<error>请求失败：' . $message . '</error>');
            if (strpos($message, '922') !== false) {
                $output->writeln('');
                $output->writeln('→ HTTP 922 = 网关签名校验失败（业务处理前拒绝）。请依次核对：');
                $output->writeln('   ① 上面推导的商户公钥 与 汇付控台「开发设置 → 密钥管理」登记的商户公钥是否一致；');
                $output->writeln('   ② sys_id / product_id / huifu_id 是否属于同一商户主体，且已开通交易产品；');
                $output->writeln('   ③ 若公钥不一致：在控台重新生成密钥对并下载私钥，覆盖后台配置后重试。');
                $output->writeln('   详细报文与响应头见 runtime/logs 中的「汇付响应为空 / 汇付空响应-请求报文」日志。');
            }
            return self::FAILURE;
        }
    }
}
