<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/5/17
 * Time: 11:04
 */

namespace app\common\exceptions;

use Exception;
use Throwable;

/*
 * 通用异常类型
 */

class AppException extends Exception
{
    public function __construct(string $message = '', int $code = -1, ?Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}