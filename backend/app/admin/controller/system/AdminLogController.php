<?php


namespace app\admin\controller\system;

use app\admin\controller\BaseController;
use app\admin\service\system\AdminLogService;
use app\admin\traits\CurdController;
use app\common\utils\Excel;
use DI\Attribute\Inject;

class AdminLogController extends BaseController
{
    use CurdController;


    #[Inject]
    protected AdminLogService $service;

    /**
     * 列表（注入当前管理员，施加数据级权限）
     * @return mixed
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            $list = $this->service->getList($this->request->get(), $this->admin);
            $this->result($list);
        }
        return $this->fetch();
    }

    /**
     * 详情（数据级权限约束：越权访问上级日志将被拒绝）
     * @return void
     */
    public function detail()
    {
        $id = (int)$this->request->get('id', 0);
        $result = $this->service->getDetail($id, $this->admin);
        $this->result($result);
    }

    /**
     * 导出（数据级权限约束：导出范围与列表一致，直接输出文件流下载）
     * @return \support\Response
     */
    public function export()
    {
        $rows = $this->service->getExportList($this->request->get(), $this->admin);
        $titleArr = ['ID', '管理员', '来源IP', '路由地址', '操作内容', 'User-Agent', '操作时间'];
        $paramArr = ['id', 'admin_name', 'ip', 'url', 'content', 'useragent', 'create_time'];
        return Excel::exportDownload($rows, $titleArr, $paramArr, 'operation_log_' . date('YmdHis'));
    }
}
