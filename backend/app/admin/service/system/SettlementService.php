<?php


namespace app\admin\service\system;

use app\admin\service\BaseService;
use app\admin\traits\CurdService;
use app\common\model\system\SystemSettlement;
use app\common\service\TaskService;

class SettlementService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new SystemSettlement();
        $this->isPage = false;
    }

    /**
     * 添加定时任务
     * @param $data
     * @return \app\common\service\CHttpResponse
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function settlementAdd($data)
    {
        if($data['status'] == 'on'){
            $data['status'] = 1;
        }else{
            $data['status'] = 0;
        }
        $res = $this->model->insertAuto($data);
        if (!$res) {
            return res()->fail('添加失败');
        }
        if($data['type'] == 1 && $data['status'] == 1){
            $service = new TaskService();
            $service->addCrontab($res);
        }
        return res()->success(null, '添加成功');
    }

    public function settlementSave(array $data)
    {
        $id = $data['id'];
        /** @var SystemSettlement $info */
        $info = $this->model->find($id);
        if (empty($info)) {
            return res()->fail('数据不存在');
        }
        $oStatus = $info['status'];
        $oCode = $info['code'];
        if($data['status'] == 'on'){
            $data['status'] = 1;
        }else{
            $data['status'] = 0;
            $data['process_id'] = 0;
        }
        $result = $info->save($data);
        if (!$result) {
            return res()->fail('保存失败');
        }
        // 定时任务：状态/调度参数(时间、间隔等)变更后，先清理同名旧任务再按最新配置注册，
        // 避免仅改时间(状态不变)时不生效、旧任务残留继续按旧时间执行
        if($info['type'] == 1) {
            $service = new TaskService();
            if($data['status']) {
                $service->removeCrontab($oCode);
                $result = $service->addCrontab($id);
            }else{
                $result = $service->removeCrontab($oCode);
            }
            if (!$result) {
                return res()->fail('保存失败');
            }
        }
        return res()->success('保存成功');
    }

    /**
     * 删除
     * @param $id
     * @return \app\common\service\CHttpResponse
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function settlementDelete($id)
    {
        /** @var SystemSettlement $info */
        $info = $this->model->find($id);
        if (empty($info)) {
            return res()->fail('数据不存在');
        }
        if($info['status']){
            return res()->fail('当前状态不允许删除');
        }
        $result = $info->delete();
        if(!$result){
            return res()->fail('删除失败');
        }
        return res()->success(null, '删除成功');
    }
}