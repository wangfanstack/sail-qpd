<?php

namespace app\api\controller\document;

use app\api\controller\BaseController;
use app\api\service\document\DocumentService;
use DI\Attribute\Inject;

class DocumentController extends BaseController
{
    #[Inject]
    protected DocumentService $service;

    /**
     * 提交文档已读状态
     */
    public function submitRead()
    {
        $uid = $this->userId;
        list($documentType) = $this->request->postMore([
            ['document_type', 0],
        ], true);

        $result = $this->service->submitReadStatus($uid, (int)$documentType);
        $this->result($result);
    }

    /**
     * 查询文档已读状态
     */
    public function queryStatus()
    {
        $uid = $this->userId;
        list($documentType) = $this->request->getMore([
            ['document_type', 0],
        ], true);

        $result = $this->service->queryReadStatus($uid, $documentType ? (int)$documentType : null);
        $this->result($result);
    }

    /**
     * 获取文档类型列表
     */
    public function typeList()
    {
        $result = $this->service->getTypeList();
        $this->result(res()->success($result, '获取成功'));
    }
}
