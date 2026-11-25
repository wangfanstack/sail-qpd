<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/18
 * Time: 9:46
 */

namespace app\common\exceptions;

use app\common\service\CHttpResponse;
use support\exception\BusinessException;
use Throwable;
use Webman\Exception\ExceptionHandler;
use Webman\Http\Request;
use Webman\Http\Response;

class Handler extends ExceptionHandler
{
    public $dontReport = [
        BusinessException::class,
        HttpResponseException::class,
        AppException::class,
    ];

    public function report(Throwable $exception)
    {
        parent::report($exception);
    }

    public function render(Request $request, Throwable $exception): Response
    {
        if (($exception instanceof HttpResponseException) && ($response = $exception->render($request))) {
            return $response;
        }

        if (($exception instanceof BusinessException) && ($response = $exception->render($request))) {
            return $response;
        }

        // 业务异常（AppException）统一转为格式化的友好响应，避免 500 堆栈直出前端。
        // 例如 PayService::verifySafePassword() 抛出的「交易密码不能为空」将以 {code, msg, data} 正常返回。
        if ($exception instanceof AppException) {
            $code = $exception->getCode();
            $result = [
                'code' => ($code === 0) ? CHttpResponse::defaultFailedCode : $code,
                'msg' => $exception->getMessage() ?: CHttpResponse::defaultFailedMsg,
                'data' => null,
            ];
            if ($this->isJsonRequest($request)) {
                return json($result);
            }
            return new Response(200, ['Content-Type' => 'application/json'], json_encode($result, JSON_UNESCAPED_UNICODE));
        }

        return parent::render($request, $exception);
    }

    /**
     * 判断是否应返回 JSON（API/AJAX/POST 场景）
     * @param Request $request
     * @return bool
     */
    protected function isJsonRequest(Request $request): bool
    {
        return $request->expectsJson()
            || strtolower((string)$request->header('x-requested-with')) === 'xmlhttprequest'
            || $request->method() === 'POST';
    }
}