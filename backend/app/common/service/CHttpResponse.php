<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/5/17
 * Time: 14:54
 */

namespace app\common\service;


class CHttpResponse
{
    const defaultSuccessMsg = 'success';
    const defaultSuccessCode = 0;
    const defaultFailedMsg = 'failed';
    const defaultFailedCode = -1;

    protected int $code;
    protected string|null $msg = null;
    protected $data = null;
    protected array|null $attr = null;
    protected int $statusCode = 200;
    protected array $headers = [];
    protected array $result;

    public function __construct(int $code = self::defaultSuccessCode, $data = null, string $msg = self::defaultSuccessMsg)
    {
        $this->setCode($code);
        $this->setMsg($msg);
        $this->setData($data);
    }

    /**
     * 获取响应码
     * @return int
     */
    public function getCode(): int
    {
        return $this->code;
    }

    /**
     * 设置响应码
     * @param int $code
     * @return $this
     */
    public function setCode(int $code): static
    {
        $this->code = $code;
        return $this;
    }

    /**
     * 获取消息
     * @return string
     */
    public function getMsg(): string
    {
        return $this->msg;
    }

    /**
     * 设置响应消息
     * @param string|null $msg
     * @return $this
     */
    public function setMsg(string $msg = null): static
    {
        $this->msg = $msg;
        return $this;
    }

    /**
     * 获取data
     * @return mixed|null
     */
    public function getData()
    {
        return $this->data;
    }

    /**
     * 设置data
     * @param $data
     * @return $this
     */
    public function setData($data): static
    {
        $this->data = $data;
        return $this;
    }

    /**
     * 设置属性
     * @param string $field
     * @param $value
     * @return $this
     */
    public function attr(string $field, $value)
    {
        $this->attr[$field] = $value;
        return $this;
    }

    /**
     * 取消属性
     * @param string $field
     * @return $this
     */
    public function unsetAttr(string $field)
    {
        if (isset($this->attr[$field])) {
            unset($this->attr[$field]);
        }
        return $this;
    }

    /**
     * 获取属性
     * @param string $field
     * @return mixed|null
     */
    public function getAttr(string $field)
    {
        return $this->attr[$field] ?? null;
    }

    /**
     * 获取属性
     * @param string $field
     * @return mixed|null
     */
    public function getAttrs()
    {
        return $this->attr;
    }

    /**
     * 响应成功
     * @param $data
     * @param string|null $msg
     * @return $this
     */
    public function success($data = null, string $msg = null): static
    {
        $this->setData($data ?: $this->data);
        $this->setMsg($msg ?: $this->msg);
        return $this;
    }

    /**
     * 响应失败
     * @param string|null $msg
     * @param int|null $code
     * @param null $data
     * @return $this
     */
    public function fail(string $msg = null, int $code = null, $data = null): static
    {
        if (is_numeric($msg)) {
            $code = $msg;
            $msg = null;
        }
        if (is_null($code)) {
            $code = $this->code;
        }
        $this->setCode($code ?: self::defaultFailedCode);
        $this->setMsg($msg ?: $this->msg);
        $this->setData($data ?: $this->data);
        return $this;
    }

    /**
     * 输出response格式
     * @param string $type
     * @return \support\Response
     */
    public function response(string $type = 'auto'): \support\Response
    {
        $data = $this->toArray();
        if ($type == 'auto') {
            $type = $this->getResponseType();
        }
        switch ($type) {
            case 'html':
                $response = response(json_encode($data), $this->statusCode)->withHeaders($this->headers);
                break;
            default:
                $response = json($data, $this->statusCode)->withHeaders($this->headers);
        }
        return $response;
    }

    public function cookie($name, $value = '', $max_age = null, $path = '', $domain = '', $secure = false, $http_only = false, $same_site = '')
    {
        $this->headers['Set-Cookie'][] = $name . '=' . \rawurlencode($value)
            . (empty($domain) ? '' : '; Domain=' . $domain)
            . ($max_age === null ? '' : '; Max-Age=' . $max_age)
            . (empty($path) ? '' : '; Path=' . $path)
            . (!$secure ? '' : '; Secure')
            . (!$http_only ? '' : '; HttpOnly')
            . (empty($same_site) ? '' : '; SameSite=' . $same_site);
        return $this;
    }

    /**
     * 是否成功
     * @return bool
     */
    public function isSuccess(): bool
    {
        return $this->code == self::defaultSuccessCode;
    }

    /**
     * 是否失败
     * @return bool
     */
    public function isFail(): bool
    {
        return $this->code != self::defaultSuccessCode;
    }

    /**
     * 转换响应体
     * @return array
     */
    public function toArray(): array
    {
        $result = [
            'code' => $this->code,
            'data' => $this->data,
        ];

        if ($this->msg) {
            $msg = $this->msg;
        } else {
            $msg = lang($this->code);
            if (empty($msg) || $msg == $this->code) {
                $msg = self::defaultFailedMsg;
            }
        }
        $result['msg'] = $msg;

        if ($this->attr) {
            foreach ($this->attr as $field => $value) {
                $result[$field] = $value;
            }
        }
        $this->result = $result;
        return $result;
    }

    /**
     * 获取响应状态码
     * @return int
     */
    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * 设置响应状态码
     * @param int $statusCode
     * @return $this
     */
    public function setStatusCode(int $statusCode)
    {
        $this->statusCode = $statusCode;
        return $this;
    }

    /**
     * 获取header
     * @return array
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /**
     * 设置header
     * @param array $headers
     * @return $this
     */
    public function setHeaders(array $headers): static
    {
        $this->headers = array_merge($this->headers, $headers);
        return $this;
    }

    /**
     * 设置header
     * @param string $field
     * @param string $value
     * @return $this
     */
    public function setHeader(string $field, string $value): static
    {
        $this->headers[$field] = $value;
        return $this;
    }

    /**
     * 获取当前的 response 输出类型
     * @return string
     */
    public function getResponseType()
    {
        return (request()->acceptJson() || request()->isAjax() || request()->isPost()) ? 'json' : 'html';
    }

//    public function isJson(): bool
//    {
//        return $this->getResponseType() == 'json';
//    }

}