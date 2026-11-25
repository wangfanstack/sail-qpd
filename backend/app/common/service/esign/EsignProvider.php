<?php

namespace app\common\service\esign;

/**
 * 电子签署服务商抽象接口
 *
 * 依据：docs/分销协议e签宝接入方案-v3.2.md §2（D7）
 *
 * 定位说明：业务层（DistributorSignService / 回调控制器 / 归档队列）**只依赖本接口**，
 * 不直接散落 e签宝字段名。当前仅 e签宝一个实现（D7：不做多商适配），
 * 保留该接口的目的是把服务商字段收敛在一处，便于后续调整接口口径或替换服务商。
 */
interface EsignProvider
{
    /**
     * 模板详情（含参与方与填充控件），结果按 env + template_id 缓存
     *
     * @param bool $forceRefresh 强制刷新缓存（后台改模板后调用）
     * @return array{template_id:string,participants:array,components:array,file_id:string}
     */
    public function templateDetail(bool $forceRefresh = false): array;

    /**
     * 模板自检：校验必需填充控件与参与方是否齐全
     *
     * @param bool $forceRefresh 强制刷新
     * @return array{ok:bool,missing:array,message:string}
     */
    public function selfCheckTemplate(bool $forceRefresh = false): array;

    /**
     * 创建签署流程
     *
     * @param array $params 归一化后的入参（signer_account/signer_name/card_no/title/redirect_url 等）
     * @return string e签宝 signFlowId
     * @throws \RuntimeException
     */
    public function createSignFlow(array $params): string;

    /**
     * 获取签署链接
     *
     * @param string $signFlowId      流程 ID
     * @param string $operatorAccount 发起方账号（手机号或邮箱）
     * @return array{sign_url:string,short_url:string} 链接未就绪时返回空串（**不得阻塞等待**）
     */
    public function getSignUrl(string $signFlowId, string $operatorAccount): array;

    /**
     * 查询流程详情（用于对账）
     *
     * @param string $signFlowId
     * @return array{status:int,finish_time:int,signers:array,raw:array} status 为本地归一化状态
     */
    public function queryDetail(string $signFlowId): array;

    /**
     * 获取已签文件下载地址（有效期约 60 分钟，调用方须尽快转存）
     *
     * @param string $signFlowId
     * @return string 下载 URL
     */
    public function getFileDownloadUrl(string $signFlowId): string;

    /**
     * 回调来源校验（IP 白名单 + 签名）
     *
     * @param array  $headers  请求头（键名大小写不敏感）
     * @param string $rawBody  原始请求体字节流（**不得 json_decode 后重新序列化**）
     * @param array  $query    query 参数
     * @param string $clientIp 客户端 IP
     * @return bool
     */
    public function verifyNotify(array $headers, string $rawBody, array $query, string $clientIp): bool;

    /**
     * 协议有效期（起止日期）
     *
     * @return array{start:string,end:string} 格式 yyyy-MM-dd
     */
    public function buildValidityPeriod(): array;
}
