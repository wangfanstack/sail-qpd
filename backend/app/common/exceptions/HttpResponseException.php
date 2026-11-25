<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/18
 * Time: 9:33
 */

namespace app\common\exceptions;


use support\Response;
use Webman\Http\Request;

class HttpResponseException extends \RuntimeException
{

    protected $response;

    public function __construct(Response $response)
    {
        $this->response = $response;
    }

    public function getResponse()
    {
        return $this->response;
    }

    public function render(Request $request): ?\Webman\Http\Response
    {
        return $this->getResponse();
    }
}