<?php


namespace app\admin\controller\user;

use app\admin\controller\BaseController;
use app\admin\service\user\MarketChangeLogService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class MarketChangeLogController extends BaseController
{
    use CurdController;

    #[Inject]
    protected MarketChangeLogService $service;

    /**
     * 市场轮换日志列表（页面 / Ajax 数据同源）
     * @return mixed
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            $list = $this->service->getList($this->request->get());
            $this->result($list);
        }
        return $this->fetch();
    }

    /**
     * 撤回轮换数据（单个ID走 ?id= 查询参数，批量走 body id 数组）
     * @return void
     */
    public function rollback()
    {
        $this->checkPostRequest();
        $result = $this->service->rollback($this->request->input('id'));
        $this->result($result);
    }
}
