<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2023/12/13
 * Time: 15:07
 */

namespace app\common\exceptions;

class PayException extends AppException
{
    public function __construct($message = '', $code = -1, \Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}