<?php

namespace app\api\controller\distributor;

use app\api\controller\BaseController;
use app\api\service\distributor\DistributorSignService;
use DI\Attribute\Inject;

/**
 * 分销协议电子签署（客户端接口）
 *
 * 依据：docs/分销协议e签宝接入方案-v3.2.md §6.1 / §7
 */
class DistributorSignController extends BaseController
{
    #[Inject]
    protected DistributorSignService $service;

    /**
     * 创建 / 获取签署链接（首次签署 + 存量重签共用）
     *
     * POST /api/distributor/sign/create
     * 入参：psn_name、card_no、client_type(app|h5)
     */
    public function create()
    {
        [$psnName, $cardNo, $clientType] = $this->request->postMore([
            ['psn_name', ''],
            ['card_no', ''],
            ['client_type', 'h5'],
        ], true);

        $result = $this->service->createSignFlow(
            (int)$this->userId,
            (string)$psnName,
            (string)$cardNo,
            (string)$clientType
        );
        $this->result($result);
    }

    /**
     * 查询签署状态
     *
     * GET /api/distributor/sign/status?refresh=1
     */
    public function status()
    {
        $refresh = (int)$this->request->get('refresh', 0) === 1;
        $result = $this->service->getSignStatus((int)$this->userId, $refresh);
        $this->result($result);
    }

    /**
     * 获取已签协议文件（短期签名 URL，限本人）
     *
     * GET /api/distributor/sign/file?sign_flow_id=&biz_type=
     */
    public function file()
    {
        $signFlowId = (string)$this->request->get('sign_flow_id', '');
        $bizType = (int)$this->request->get('biz_type', 0);
        $result = $this->service->getSignedFile((int)$this->userId, $signFlowId, $bizType);
        $this->result($result);
    }
}
