<?php

namespace app\queue\redis\bonus;

use app\admin\service\UsersService;
use Webman\RedisQueue\Consumer;

/**
 * +---------------------------
 * | Class BonusTask
 * | 奖金结算队列
 * +---------------------------
 * Created by PhpStorm.
 * User: mykee
 * Date: 2024/6/28
 * Time: 09:14
 * +---------------------------
 */
class BonusQueue implements Consumer
{
    // 要消费的队列名
    public $queue = 'bonus-queue';

    // 连接名，对应 plugin/webman/redis-queue/redis.php 里的连接`
    public $connection = 'default';

    // 消费
    public function consume($data)
    {
        // $data数据无需反序列化
        $type = $data['type'] ?? 0;
        $from_id = $data['from_id'] ?? 0;
        $from_uid = $data['from_uid'] ?? 0;
        setErrLog('执行奖金秒结算【'.$type.':'.$from_id.':'.$from_uid.'】');
        if(!isset($type) || empty($from_id) || empty($from_uid)){
            setErrLog('传参有误【'.$type.':'.$from_id.':'.$from_uid.'】');
        /*}elseif ($type == 2 && $from_id == -1){ //自动删除未激活会员
            $result = (new UsersService())->delete($from_uid);
            setErrLog('自动删除会员_'.$from_uid);
            setErrLog(json_encode($result));*/
        }else {
            $re = (new CheckBonus())->startBonus($from_id, $from_uid, $type);
            if (!$re) {
                setErrLog('奖金结算出错【' . $type . ':' . $from_id . ':' . $from_uid);
            }
        }
    }
            
}
