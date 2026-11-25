<?php
/**
 * 事务残留保险中间件（兜底止血，不替代根因修复）。
 *
 * 背景：本系统有 80+ 处手动 Db::startTrans()，大量 catch 仅捕获 \Exception。
 * 若某次请求在事务内抛出了 \Error / TypeError / ValueError 等 \Throwable
 * （不被 \Exception 接管），事务既不提交也不回滚；而 webman worker 复用同一条
 * PDO 长连接，该连接就此进入 REPEATABLE READ 的冻结快照——此 worker 后续所有读
 * 都看不到别的事务新提交的数据，表现为「订单不存在 / 查单失败」，且偶发、跨请求持续，
 * 直到连接断开重连。这正是「支付偶发订单不存在、多试几次就好」的元凶之一。
 *
 * 本中间件在分组响应后执行，检测并回滚任何「残留的未提交事务」，将中毒连接即时复位，
 * 避免问题扩散到后续请求。真正根治仍应把手动事务改写为 Db::transaction(闭包) 形式
 * （think-orm 的闭包内部 catch (\Throwable) 并自动回滚）。
 */

namespace app\middleware;

use think\facade\Db;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\MiddlewareInterface;

class TransactionGuard implements MiddlewareInterface
{
    public function process(Request $request, callable $handler): Response
    {
        try {
            $response = $handler($request);
        } finally {
            // 必须放 finally：业务抛出的 \Throwable 会绕过 $handler 之后的语句，
            // 而「Throwable 逃逸」正是本中间件要兜底的场景（框架只在 App::onMessage 顶层 catch）
            $this->guard();
        }
        return $response;
    }

    /**
     * 若当前 mysql 连接上存在未提交事务（根因未修复时的中毒连接），强制回滚复位。
     * getPdo() 在未建立连接时返回 false，不会触发新建连接，因此无副作用。
     */
    private function guard(): void
    {
        try {
            $pdo = Db::connect('mysql')->getPdo();
            if (!$pdo instanceof \PDO) {
                return;
            }
            // 循环回滚：rollback() 每次只退一层（嵌套时退到 SAVEPOINT），单次调用会残留 transTimes>0，
            // 导致该 worker 后续请求的 commit 不生效、响应被本中间件静默回滚；
            // transTimes 归零后 PDO 事务必然结束，循环可正常终止
            while ($pdo->inTransaction()) {
                Db::rollback();
            }
        } catch (\Throwable $e) {
            // 兜底逻辑绝不能影响正常响应
        }
    }
}
