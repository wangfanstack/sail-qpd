<?php


namespace app\common\service;

use Webman\RedisQueue\Redis;

/**
 * +---------------------------
 * | Class QueueService
 * | 统一redis队列服务类
 * +---------------------------
 * Created by PhpStorm.
 * User: mykee
 * Date: 2024/6/27
 * Time: 15:32
 * +---------------------------
 */
class QueueService
{
    protected int $code = 0; //全局状态值
    protected string $msg = ''; //全局状态提示语

    protected int $delay = 0; //延迟秒数
    protected string $queue_prefix = ''; //队列代码

    /**
     * @param string $_queue_prefix /队列代码【队列名称小写前缀(如：BonusTask填写 bonus)】
     */
    public function __construct(string $_queue_prefix)
    {
        if(empty($_queue_prefix)){
            $this->code = -1;
            $this->msg = '队列代码未填写';
        }else {
            $this->queue_prefix = $_queue_prefix;
        }
        return $this;
    }

    /**
     * 设置延迟时间
     * @param int $_delay /延迟时间（秒）
     * @return $this
     */
    public function setDelay(int $_delay = 0): self
    {
        if($_delay >= 0){
            $this->delay = $_delay;
        }else{
            $this->code = -1;
            $this->msg = '队列延迟时间必须不能小于0';
        }
        return $this;
    }

    /**
     * 推送队列数据
     * @param array $data /队列数组数据
     * @return bool /true发送成功，false发送失败
     */
    public function send(array $data): bool
    {
        if($this->code === -1){
            setErrLog($this->msg.'，不推送');
            return false;
        }
        if(empty($data)){
            setErrLog('结算队列数据未填写，不推送');
            return false;
        }
        if($this->queue_prefix == 'time'){
            $code = $data['code'];
        }else{
            $code = $this->queue_prefix;
        }
        //此处控制停止发送的队列（后台操作禁用则不推送）
        $isOpen = (new TaskService())->checkSettleStatus($code);
        if($isOpen) {
            $queue = $this->queue_prefix.'-queue';
            // 数据，可以直接传数组，无需序列化
            return Redis::send($queue, $data, $this->delay);
        }else{
            setErrLog('结算队列【'.$code.'】当前关闭状态，不推送');
            return false;
        }
    }
}