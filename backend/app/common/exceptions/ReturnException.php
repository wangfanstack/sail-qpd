<?php
/**
 * 退货退款业务异常
 */

namespace app\common\exceptions;

class ReturnException extends AppException
{
    /**
     * 上下文数据
     * @var array
     */
    protected $data = [];

    /**
     * ReturnException constructor.
     * @param string $message 错误消息
     * @param int $code 错误码
     * @param array $data 上下文数据（如 return_id、order_id 等）
     */
    public function __construct(string $message = '', int $code = -1, array $data = [])
    {
        parent::__construct($message, $code);
        $this->data = $data;
    }

    /**
     * 获取上下文数据
     * @return array
     */
    public function getData(): array
    {
        return $this->data;
    }
}
