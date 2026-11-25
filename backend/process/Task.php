<?php


namespace process;

use app\common\service\TaskService;
use support\Log;

class Task
{
    public function onWorkerStart()
    {
        $service = new TaskService();
        $list = $service->getListArr();
        foreach ($list as $item){
            $service = new TaskService();
            $result = $service->addCrontab($item['id']);
            if($result){
                Log::notice('添加定时任务'.$item['code'].'成功');
            }else{
                Log::notice('添加定时任务'.$item['code'].'失败');
            }
        }
    }
}