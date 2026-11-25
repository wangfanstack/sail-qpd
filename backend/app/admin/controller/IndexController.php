<?php
declare (strict_types=1);

namespace app\admin\controller;

use app\admin\service\AdminService;
use app\admin\service\StatsService;
use app\admin\service\system\MenusService;

class IndexController extends BaseController
{
    public function index()
    {
        $menu = new MenusService();
        $data['system_menu'] = $menu->getMenuTree($this->adminId);
        $data['admin_name'] = $this->adminName;
        $data['admin_head'] = $this->admin['image']['url'];
        return $this->fetch(null, $data);
    }

    public function console()
    {
        return $this->fetch();
    }

    /**
     * 综合统计仪表板数据接口
     * 支持时间范围筛选：start_time / end_time（毫秒时间戳，可选）
     */
    public function consoleData()
    {
        $start = $this->request->get('start_time', 0);
        $end   = $this->request->get('end_time', 0);
        $start = $start ? (int)$start : null;
        $end   = $end ? (int)$end : null;

        $service = new StatsService($start, $end);
        $data = $service->dashboard();
        $this->result($data);
    }

    public function clean()
    {
        $service = new AdminService();
        $service->cleanAdminCache($this->adminId);
        $this->success('清除成功');
    }
}
