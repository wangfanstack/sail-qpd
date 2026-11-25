<?php

namespace app\common\exceptions;

use Exception;
use think\App;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\Handle;
use think\exception\HttpException;
use think\exception\HttpResponseException;
use think\exception\ValidateException;
use think\Response;
use Throwable;

/**
 * 应用异常处理类
 */
class ExceptionHandle22 extends Handle
{
    public function __construct(App $app)
    {
        parent::__construct($app);
        if ($app->request->isPost() || $app->request->isAjax()) {
            $this->isJson = true;
        }
    }

    /**
     * 不需要记录信息（日志）的异常类列表
     * @var array
     */
    protected $ignoreReport = [
        HttpException::class,
        HttpResponseException::class,
//        ModelNotFoundException::class,
//        DataNotFoundException::class,
        ValidateException::class,
    ];

    /**
     * 记录异常信息（包括日志或者其它方式记录）
     * @access public
     * @param Throwable $exception
     * @return void
     */
    public function report(Throwable $exception): void
    {
        // 使用内置的方式记录异常日志
//        parent::report($exception);

        if (!$this->isIgnoreReport($exception)) {
            // 收集异常数据
            $data = [
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'message' => $this->getMessage($exception),
                'code' => $this->getCode($exception),
            ];
            $log = "[{$data['code']}]{$data['message']}[{$data['file']}:{$data['line']}]";

            if ($this->app->config->get('log.record_trace')) {
                switch ($this->app->config->get('log.record_trace_type')) {
                    case 'system':
                        // 提取需要的trace
                        $traces = $this->extractExceptionTrace($exception);
                        // 转成字符
                        $log .= PHP_EOL . $this->toTraceString($traces);
                        break;
                    default:
                        $log .= PHP_EOL . $exception->getTraceAsString();
                }
            }
            try {
                $this->app->log->record($log, 'error');
            } catch (Exception $e) {
            }
        }

    }

    /**
     * Render an exception into an HTTP response.
     *
     * @access public
     * @param \think\Request $request
     * @param Throwable $e
     * @return Response
     */
    public function render($request, Throwable $e): Response
    {
        // 添加自定义异常处理机制

        // 其他错误交给系统处理
        return parent::render($request, $e);
    }

    /**
     * 收集异常数据
     */
    protected function convertExceptionToArray(Throwable $exception): array
    {
        if ($this->app->isDebug()) {
            // 调试模式，获取详细的错误信息
            $traces = [];
            $nextException = $exception;
            do {
                $traces[] = [
                    'name' => $nextException::class,
                    'file' => $nextException->getFile(),
                    'line' => $nextException->getLine(),
                    'code' => $this->getCode($nextException),
                    'message' => $this->getMessage($nextException),
                    'trace' => $nextException->getTrace(),
                    'source' => $this->getSourceCode($nextException),
                ];
            } while ($nextException = $nextException->getPrevious());

            // 循环引用检测并直接置空 traces（比起循环引用导致的报错，置空后开发者能得到更多真实的错误信息）
            if ($this->isJson) {
                $json = json_encode($traces, JSON_UNESCAPED_UNICODE);
                if (false === $json && in_array(json_last_error(), [JSON_ERROR_DEPTH, JSON_ERROR_RECURSION])) {
                    $traces = [];
                }
            }

            $data = [
                'code' => $this->getCode($exception),
                'msg' => $this->getMessage($exception),
                'traces' => $traces,
                'datas' => $this->getExtendData($exception),
                'tables' => [
                    'GET Data' => $this->app->request->get(),
                    'POST Data' => $this->app->request->post(),
                    'Files' => $this->app->request->file(),
                    'Cookies' => $this->app->request->cookie(),
                    'Session' => $this->app->exists('session') ? $this->app->session->all() : [],
                    'Server/Request Data' => $this->app->request->server(),
                ],
            ];

        } else {
            // 非调试模式 仅显示 Code 和 Message
            $data = [
                'code' => $this->getCode($exception),
                'msg' => $this->getMessage($exception),
            ];

            if (!$this->app->config->get('app.show_error_msg')) {
                // 不显示详细错误信息
                $data['msg'] = $this->app->config->get('app.error_message');
            }
        }

        return $data;
    }

    /**
     * 异常转换字符串
     * @param array|Throwable $traces
     * @return string
     */
    public function toTraceString(array|Throwable $traces): string
    {
        if (is_object($traces)) {
            return $traces->getTraceAsString();
        }
        $string = [];
        foreach ($traces as $index => $trace) {
            $temp = sprintf('#%s ', $index);
            if (!isset($trace['file'])) {
                $temp .= '[internal function] ';
            } else {
                $temp .= sprintf('%s(%s) ', $trace['file'], $trace['line']);
            }
            if (isset($trace['class'])) {
                $temp .= $trace['class'];
            }
            if (isset($trace['type'])) {
                $temp .= $trace['type'];
            }
            $temp .= $trace['function'];

            $argsString = '';
            if (isset($trace['args']) && $trace['args']) {
                $args = $trace['args'];
                foreach ($args as &$item) {
                    $type = gettype($item);
                    switch ($type) {
                        case 'array':
                            $item = json_encode($item);
                            break;
                        case 'object':
                            $item = sprintf('Object(%s)', get_class($item));
                            break;
                        default:
                    }
                }
                unset($item);
                $argsString .= implode(',', $args);
            }
            $temp .= sprintf('(%s)', $argsString);
            $string[] = $temp;
        }
        return implode(PHP_EOL, $string);
    }

    /**
     * 提取异常信息
     * @param Throwable $exception
     * @return array
     */
    private function extractExceptionTrace(Throwable $exception): array
    {
        foreach ($exception->getTrace() as $trace) {
            if (isset($trace['class'])) {
                $len = strlen('app\\');
                if (substr($trace['class'], 0, $len) == 'app\\') {
                    // 请求中间件 去除args
                    if (strstr($trace['class'], 'app\admin\middleware')) {
                        unset($trace['args']);
                    }
                    $traces[] = $trace;
                }
            } else {
                if (strstr($trace['file'], 'app\\')) {
                    $traces[] = $trace;
                }
            }
        }
        return $traces;
    }

}
