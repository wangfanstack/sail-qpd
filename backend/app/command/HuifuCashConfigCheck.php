<?php
/**
 * 查看入驻报文里 cash_config 的实际取值
 *
 * 用法：php webman huifu:cash-config
 *
 * 说明：cash_config() 是私有方法且依赖 sysConfig()，纯 CLI 无法直接单测，
 * 这里用「反射调用真实方法」的方式输出两种情形下的返回值：
 *   ① 开关关闭（当前默认）→ []
 *   ② 开关打开（临时写入配置项，跑完立即回滚）→ 完整结构
 *
 * 只读业务数据，不改任何业务表；临时配置项在 finally 中删除并清缓存。
 */

namespace app\command;

use app\common\service\finance\WithdrawAccountService;
use support\Redis;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use think\facade\Db;

class HuifuCashConfigCheck extends Command
{
    protected static $defaultName = 'huifu:cash-config';
    protected static $defaultDescription = '输出入驻报文 cash_config 的实际取值（开关关闭/打开两种情形）';

    /** 汇付配置项所在分组 */
    private const GROUP_ID = 31;

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $rc = new \ReflectionClass(WithdrawAccountService::class);
        $svc = $rc->newInstanceWithoutConstructor();   // 跳过构造（依赖注入与 DB 无关）
        $method = $rc->getMethod('cashConfig');
        $method->setAccessible(true);

        $dump = static function () use ($method, $svc): string {
            $ret = $method->invoke($svc);
            return json_encode($ret, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        };

        // ---- 1) 相关配置 ----
        $output->writeln('===== 1) 相关配置 =====');
        foreach (['huifu_cashConfigEnable', 'huifu_cashType', 'huifu_huifuId'] as $field) {
            $v = Db::table('system_parameter')->where('field', $field)->whereNull('del_time')->value('value');
            $output->writeln(sprintf('  %-24s %s', $field, ($v === null || $v === '') ? '(不存在/空)' : $v));
        }

        // ---- 2) 当前返回 ----
        $output->writeln('');
        $output->writeln('===== 2) 当前返回（开关关闭即可入参为空的场景）=====');
        $output->writeln('  ' . $dump());
        $output->writeln('  [] 表示不入参：busiOpen 里 jsonString([]) 得到空串，');
        $output->writeln('  发送前被 HuifuService::filterEmptyParams() 剔除，实际报文不含该键。');

        // ---- 3) 开关打开时的返回 ----
        $output->writeln('');
        $output->writeln('===== 3) 开关打开时的返回（临时写入配置项，结束自动回滚）=====');
        $row = Db::table('system_parameter')->where('field', 'huifu_cashConfigEnable')->find();
        $created = false;
        try {
            if (empty($row)) {
                Db::table('system_parameter')->insert([
                    'group_id'      => self::GROUP_ID,
                    'type'          => 'text',
                    'field'         => 'huifu_cashConfigEnable',
                    'name'          => '按商户单独配置取现手续费',
                    'tips'          => '1=在入驻报文上送 cash_config（需汇付侧已配置费率底价类型）',
                    'class'         => '默认',
                    'setup'         => '',
                    'value'         => '1',
                    'validate_rule' => '',
                    'sort'          => 120,
                    'status'        => 1,
                    'create_time'   => msectime(),
                    'update_time'   => msectime(),
                    'del_time'      => null,
                ]);
                $created = true;
            } else {
                Db::table('system_parameter')->where('id', $row['id'])->update([
                    'value' => '1', 'update_time' => msectime(),
                ]);
            }
            // 必须同时清「字段列表」缓存：getConfigByGroup 用 system_config_relation 决定
            // 该分组包含哪些字段，只清新字段值会导致新配置项读不到
            Redis::del('system_config');
            Redis::del('system_config_relation');
            $output->writeln('  ' . $dump());
            $output->writeln('  字段含义：cash_type=到账类型 / fix_amt=固定手续费(元) / fee_rate=费率(%)');
            $output->writeln('           out_fee_flag=1 外扣（平台承担，用户到账=finish） / out_fee_huifu_id=承担方商户号');
        } finally {
            if ($created) {
                Db::table('system_parameter')->where('field', 'huifu_cashConfigEnable')->delete();
            } elseif (!empty($row)) {
                Db::table('system_parameter')->where('id', $row['id'])->update([
                    'value' => (string)$row['value'], 'update_time' => msectime(),
                ]);
            }
            // 必须同时清「字段列表」缓存：getConfigByGroup 用 system_config_relation 决定
            // 该分组包含哪些字段，只清新字段值会导致新配置项读不到
            Redis::del('system_config');
            Redis::del('system_config_relation');
        }

        // ---- 4) 回滚确认 ----
        $again = Db::table('system_parameter')->where('field', 'huifu_cashConfigEnable')->whereNull('del_time')->value('value');
        $output->writeln('');
        $output->writeln('===== 4) 回滚确认 =====');
        $output->writeln('  huifu_cashConfigEnable 现值：' . ($again === null || $again === '' ? '(不存在，已恢复)' : $again));
        $output->writeln('  cashConfig() 现值：' . $dump());

        return self::SUCCESS;
    }
}
