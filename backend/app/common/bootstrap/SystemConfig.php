<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/24
 * Time: 17:00
 */

namespace app\common\bootstrap;

use app\common\model\system\SystemParameter;
use app\common\service\SystemService;
use think\facade\Db;
use Webman\Bootstrap;
use Workerman\Worker;

class SystemConfig implements Bootstrap
{
    public static function start(?Worker $worker)
    {
        $service = new SystemService();
        $service->initConfig();
        self::initTableInfoToConfig();
    }

    /**
     * 初始表信息到配置
     * @return void
     */
    public static function initTableInfoToConfig()
    {
        self::initSystemBankConfig();
    }

    /**
     * 加载银行卡表信息到 payOffline_bankName setup
     * @return void
     */
    private static function initSystemBankConfig()
    {
        $list = Db::name('system_bank')->column('name', 'code');
        $txt = '';
        foreach ($list as $k => $v) {
            $txt .= sprintf('%s=>%s%s', $k, $v, PHP_EOL);
        }
        SystemParameter::where('field', 'payOffline_bankName')->save(['setup' => $txt]);
    }
}