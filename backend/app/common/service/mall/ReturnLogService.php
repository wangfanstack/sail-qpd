<?php

namespace app\common\service\mall;

use app\common\model\mall\MallReturnLog;
use support\Log;

class ReturnLogService
{
    /**
     * 退货日志模型
     * @var MallReturnLog
     */
    protected $logModel;

    public function __construct()
    {
        $this->logModel = new MallReturnLog();
    }

    /**
     * 记录退货日志
     */
    public function record($returnId, $action, $content, $operator = '', $type = 1)
    {
        try {
            $data = [
                'return_id' => $returnId,
                'action' => $action,
                'content' => $content,
                'operator' => $operator,
                'type' => $type, // 1: 操作日志 2: 异常日志
                'create_time' => msectime()
            ];

            $this->logModel->insert($data);
            return true;
        } catch (\Exception $ex) {
            Log::error('记录退货日志失败: ' . $ex->getMessage());
            return false;
        }
    }

    /**
     * 记录退货异常日志
     */
    public function recordError($returnId, $action, $content, $operator = '')
    {
        return $this->record($returnId, $action, $content, $operator, 2);
    }

    /**
     * 获取退货日志列表
     */
    public function getLogs($returnId)
    {
        try {
            return $this->logModel->where(['return_id' => $returnId])
                ->order('create_time desc')
                ->select();
        } catch (\Exception $ex) {
            Log::error('获取退货日志失败: ' . $ex->getMessage());
            return [];
        }
    }
}
