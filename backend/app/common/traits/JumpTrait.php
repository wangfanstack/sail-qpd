<?php

namespace app\common\traits;

use app\common\exceptions\HttpResponseException;
use app\common\service\CHttpResponse;
use support\Response;

/**
 * Trait JumpTrait
 * @package app\common\traits
 */
trait JumpTrait
{

    /**
     * 操作成功跳转的快捷方法
     * @access protected
     * @param mixed $msg 提示信息
     * @param mixed $data 返回的数据
     * @param string $url 跳转的 URL 地址
     * @param int $wait 跳转等待时间
     * @param array $header 发送的 Header 信息
     * @return void
     */
    protected function success($msg = '', $data = '', $url = null, $wait = 3, array $header = [])
    {
        if (is_null($url) && isset($_SERVER["HTTP_REFERER"])) {
            $url = $_SERVER["HTTP_REFERER"];
        } elseif ($url) {
            $url = (strpos($url, '://') || 0 === strpos($url, '/')) ? $url : route($url);
        }

        $result = [
            'code' => CHttpResponse::defaultSuccessCode,
            'msg' => $msg,
            'data' => $data,
            'url' => $url,
            'wait' => $wait,
        ];

        $type = $this->getResponseType();
        if ($type == 'html') {
            $response = view(config('admin.dispatch_success_tmpl'), $result);
        } elseif ($type == 'json') {
            $response = json($result);
        }
        throw new HttpResponseException($response);
    }

    /**
     * 操作错误跳转的快捷方法
     * @access protected
     * @param mixed $msg 提示信息
     * @param mixed $data 返回的数据
     * @param string $url 跳转的 URL 地址
     * @param int $wait 跳转等待时间
     * @param array $header 发送的 Header 信息
     * @return void
     * @throws HttpResponseException
     */
    protected function error($msg = '', $data = '', $url = null, $wait = 3, array $header = [])
    {
        /*if (is_null($url)) {
            $url = request()->isAjax() ? '' : 'javascript:history.back(-1);';
        } else*/
        if ($url) {
            $url = (strpos($url, '://') || 0 === strpos($url, '/')) ? $url : route($url);
        }

        $type = $this->getResponseType();
        $target = '_self';
        if (!empty($data['target'])) {
            $target = $data['target'];
        }
        $result = [
            'code' => CHttpResponse::defaultFailedCode,
            'msg' => $msg,
            'data' => $data,
            'url' => $url,
            'wait' => $wait,
            'target' => $target,
        ];
        if ($type == 'html') {
            $response = view(config('admin.dispatch_error_tmpl'), $result)->withHeaders($header);
        } elseif ($type == 'json') {
            $response = json($result)->withHeaders($header);
        }
        throw new HttpResponseException($response);
    }

    /**
     * 返回封装后的 API 数据到客户端
     * @access protected
     * @param mixed $data 要返回的数据
     * @param int $code 返回的 code
     * @param mixed $msg 提示信息
     * @param string $type 返回数据格式
     * @param array $header 发送的 Header 信息
     * @return void
     * @throws HttpResponseException
     */
    protected function result($data, $code = 0, $msg = '', $type = '', array $header = [])
    {
        if ($data instanceof CHttpResponse) {
            $result = $data->toArray();
            $header = array_merge($data->getHeaders(), $header);
        } else {
            $result = [
                'code' => $code,
                'msg' => $msg,
                'data' => $data,
            ];
        }
        $type = $type ?: $this->getResponseType();
        if ($type == 'json') {
            $response = json($result)->withHeaders($header);
        } else {
            $response = \response(json_encode($result, JSON_UNESCAPED_UNICODE))->withHeaders($header);
        }
        throw new HttpResponseException($response);
    }

    /**
     * URL 重定向
     * @access protected
     * @param string $url 跳转的 URL 表达式
     * @param array|int $params 其它 URL 参数
     * @param int $code http code
     * @return Response
     */
    protected function redirect($url = [], $params = [], $code = 302)
    {
        if (is_integer($params)) {
            $code = $params;
            $params = [];
        }
        return redirect($url, $code, $params);
    }

    /**
     * 获取当前的 response 输出类型
     * @access protected
     * @return string
     */
    protected function getResponseType()
    {
        return (request()->expectsJson() || request()->isAjax() || request()->isPost()) ? 'json' : 'html';
    }
}
