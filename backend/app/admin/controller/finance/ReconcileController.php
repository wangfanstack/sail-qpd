<?php
/**
 * 对账差异（汇付提现日终对账产出）
 *
 * 列表：GET  /finance/reconcile
 * 关闭：POST /finance/reconcile/close
 */

namespace app\admin\controller\finance;

use app\admin\controller\BaseController;
use app\admin\service\finance\ReconcileService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class ReconcileController extends BaseController
{
    use CurdController;

    #[Inject]
    protected ReconcileService $service;

    /**
     * 关闭单条差异（人工核账完成）
     */
    public function close()
    {
        $this->checkPostRequest();
        $this->result($this->service->close($this->admin, $this->request->post()));
    }
}
