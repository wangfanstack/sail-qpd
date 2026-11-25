<?php

namespace app\admin\controller\setting;

use app\admin\controller\BaseController;
use app\admin\model\system\SystemParameter;
use app\common\service\SystemService;
use support\Log;

/**
 * 虚拟用户设置（后台独立设置页）
 */
class VirtualUserSettingController extends BaseController
{
    /**
     * 设置页
     * @return mixed
     */
    public function index()
    {
        $config = (new SystemService())->getConfigByGroup('virtual_user');
        $this->assign('setting', $config ?: []);
        return $this->fetch();
    }

    /**
     * 保存设置
     * @return void
     */
    public function save()
    {
        $fields = [
            'vu_8_10_min', 'vu_8_10_max',
            'vu_10_22_min', 'vu_10_22_max',
            'vu_22_24_min', 'vu_22_24_max',
            'vu_0_8_min', 'vu_0_8_max',
            'vu_default_avatars',
        ];
        $post = $this->request->post();

        $model = new SystemParameter();
        $model->startTrans();
        try {
            foreach ($fields as $field) {
                if (!isset($post[$field])) {
                    continue;
                }
                $value = is_string($post[$field]) ? trim($post[$field]) : $post[$field];
                $row = $model->where('field', $field)->find();
                if ($row) {
                    $row->save(['value' => $value]); // onAfterUpdate 自动刷新配置缓存
                }
            }
            $model->commit();
        } catch (\Exception $e) {
            $model->rollback();
            Log::error('虚拟用户设置保存失败：' . $e->getMessage());
            $this->result(res()->fail('保存失败'));
        }

        $this->result(res()->success(null, '保存成功'));
    }
}
