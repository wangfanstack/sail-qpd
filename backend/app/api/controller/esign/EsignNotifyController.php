<?php

namespace app\api\controller\esign;

use app\api\controller\BaseController;
use app\api\service\distributor\DistributorSignService;
use app\common\model\esign\EsignNotifyLog;
use app\common\model\esign\EsignSignFlow;
use app\common\model\user\UserDistributor;
use app\common\service\esign\EsignClient;
use app\common\service\esign\EsignService;
use support\Log;

/**
 * e签宝回调入口（**免登录鉴权**，但必须验签 + IP 白名单）
 *
 * 依据：docs/分销协议e签宝接入方案-v3.2.md §8
 *
 * 安全要点：
 *  - 路由不挂 `ApiTokenCheck`，仅挂 `ActionHook`（与 `app/api/route/pay.php` 回调组一致）；
 *  - 验签：IP 白名单 + HMAC-SHA256（**body 必须用原始字节流**，不得反序列化后重新序列化）；
 *  - 幂等：`esign_notify_log` 唯一键 `sign_flow_id + action + signer_ref`
 *    （官方回调**无 `eventId` 字段**，不可用其去重）；
 *  - `env` 校验：流程按 `env = 当前环境` 查找，**沙箱回调不得修改生产数据**；
 *  - 回调处理**只做状态流转**，重 IO（下载 + 转存 OSS）异步化。
 *
 * 幂等设计说明（重要）：
 *  流水表**只用于留痕与重复投递的快速短路**，不作为「已处理」的唯一凭据。
 *  是否已处理，以**业务表实际结果**判定（首次签署：`status>=2` 或 `zero_signed=1`；
 *  重签：`resign_status=2`）。这样即使首次处理在中途失败，e签宝重试仍能补齐业务状态。
 */
class EsignNotifyController extends BaseController
{
    /**
     * POST /api/esign/notify
     */
    public function notify()
    {
        $rawBody = (string)$this->request->rawBody();
        if ($rawBody === '') {
            return $this->reply(-1, 'empty body', 400);
        }

        $esignService = new EsignService();

        // ---- ① 验签（IP 白名单 + HMAC-SHA256）----
        $clientIp = (string)$this->request->getRealIp();
        try {
            $passed = $esignService->verifyNotify(
                (array)$this->request->header(),
                $rawBody,
                (array)$this->request->get(),
                $clientIp
            );
        } catch (\Throwable $e) {
            setErrLog('[esign] 回调验签异常', $e);
            $passed = false;
        }
        if (!$passed) {
            return $this->reply(-1, 'forbidden', 403); // 403 且不写任何业务表
        }

        $data = json_decode($rawBody, true);
        if (!is_array($data)) {
            return $this->reply(-1, 'invalid body', 400);
        }

        $action = (string)($data['action'] ?? $data['eventType'] ?? '');
        $signFlowId = (string)($data['flowId'] ?? $data['signFlowId'] ?? '');
        if ($action === '' || $signFlowId === '') {
            Log::warning('[esign] 回调缺少 action 或 flowId');
            return $this->reply(0); // 结构不符但已验签：返回 200 避免无意义重试
        }

        $signerRef = $this->buildSignerRef($data);
        $env = EsignClient::env();

        // ---- ② 留痕（唯一键冲突说明是重复投递，不阻断后续幂等处理）----
        $this->writeLog($signFlowId, $action, $signerRef, $env, $data);

        // ---- ③ 定位本环境流程（env 隔离：沙箱回调不会命中生产流程）----
        $flow = (new EsignSignFlow())->where('sign_flow_id', $signFlowId)
            ->where('env', $env)
            ->whereNull('del_time')
            ->find();
        if (empty($flow)) {
            Log::info('[esign] 回调未匹配到本环境流程，ignored flowId=' . $signFlowId);
            return $this->reply(0);
        }

        // ---- ④ 重复投递快速短路：仅当业务已实际落地时才短路 ----
        if ($this->isBusinessSettled((int)$flow['uid'], (int)$flow['biz_type'])) {
            return $this->reply(0);
        }

        // ---- ⑤ 状态流转（只做 DB 操作，重 IO 走队列）----
        try {
            if ($esignService->isFlowFinishedEvent($action)) {
                if ((int)$flow['status'] !== EsignSignFlow::STATUS_FINISHED) {
                    (new EsignSignFlow())->where('id', (int)$flow['id'])->save([
                        'status'      => EsignSignFlow::STATUS_FINISHED,
                        'finish_time' => (int)$flow['finish_time'] > 0 ? (int)$flow['finish_time'] : time(),
                        'update_time' => msectime(),
                    ]);
                }
                // 业务落地（markSigned，内部幂等）+ 投递归档（内部幂等）
                (new DistributorSignService())->handleFlowFinished((int)$flow['id']);
            } elseif ($esignService->isSignerSignedEvent($action)) {
                // 单个签署方完成：仅记录核验姓名，主状态由流程结束事件驱动
                $signerName = (string)($data['signerName'] ?? $data['psnName'] ?? '');
                if ($signerName !== '') {
                    (new EsignSignFlow())->where('id', (int)$flow['id'])->save([
                        'signer_name' => $signerName,
                        'update_time' => msectime(),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            // 处理失败返回 500，交由 e签宝重试（重试时业务未落地，会重新执行）
            setErrLog('[esign] 回调处理失败 flowId=' . $signFlowId, $e);
            return $this->reply(-1, 'handle failed', 500);
        }

        return $this->reply(0);
    }

    /**
     * 业务是否已实际落地（判定幂等短路，避免「流程已结束但业务未落地」被误判为已处理）
     */
    private function isBusinessSettled(int $uid, int $bizType): bool
    {
        $record = (new UserDistributor())->where('uid', $uid)
            ->whereNull('del_time')
            ->field('status,zero_signed,resign_status')
            ->find();
        if (empty($record)) {
            return false;
        }
        if ($bizType === EsignSignFlow::BIZ_RESIGN) {
            return (int)($record['resign_status'] ?? 0) === 2;
        }
        return (int)$record['status'] >= UserDistributor::STATUS_WAIT_TRAINING
            || (int)($record['zero_signed'] ?? 0) === 1;
    }

    /**
     * 写回调流水（唯一键冲突视为重复投递，忽略）
     */
    private function writeLog(string $signFlowId, string $action, string $signerRef, string $env, array $data): void
    {
        try {
            (new EsignNotifyLog())->save([
                'sign_flow_id' => $signFlowId,
                'action'       => $action,
                'signer_ref'   => $signerRef,
                'env'          => $env,
                'verify_ok'    => 1,
                'raw'          => $this->sanitizeRaw($data),
            ]);
        } catch (\Throwable $e) {
            // 重复投递或写入异常：不影响处理链路（处理本身幂等）
        }
    }

    /**
     * 构造签署方标识（用于幂等去重）
     *
     * 官方回调无 `eventId`，可用维度为 `order` / `accountId` / `thirdOrderNo`。
     */
    private function buildSignerRef(array $data): string
    {
        $order = trim((string)($data['order'] ?? ''));
        $accountId = trim((string)($data['accountId'] ?? ''));
        $thirdOrderNo = trim((string)($data['thirdOrderNo'] ?? ''));

        $ref = trim($order . '|' . $accountId, '|');
        if ($ref === '') {
            $ref = $thirdOrderNo;
        }
        return mb_substr($ref, 0, 64);
    }

    /**
     * 回调原文白名单化后再落库
     *
     * 只保留流程与签署方定位所需的非敏感字段，**避免任何身份信息（如身份证号）入库**。
     */
    private function sanitizeRaw(array $data): string
    {
        $allow = ['action', 'eventType', 'flowId', 'signFlowId', 'order', 'accountId',
            'thirdOrderNo', 'signFlowStatus', 'timestamp', 'signTime'];
        $out = [];
        foreach ($allow as $key) {
            if (array_key_exists($key, $data) && is_scalar($data[$key])) {
                $out[$key] = $data[$key];
            }
        }
        return (string)json_encode($out, JSON_UNESCAPED_UNICODE);
    }

    /**
     * 统一响应（e签宝要求 HTTP 200 + 业务码）
     */
    private function reply(int $code, string $message = '', int $httpStatus = 200)
    {
        return response(
            json_encode(['code' => $code, 'message' => $message], JSON_UNESCAPED_UNICODE),
            $httpStatus,
            ['Content-Type' => 'application/json']
        );
    }
}
