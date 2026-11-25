<?php


namespace app\admin\model\system;

use app\admin\service\system\MenusService;
use app\common\model\BaseModel;

class SystemMenus extends BaseModel
{
    public $table = 'system_menus';

    public $sort = [
        'sort' => 'desc',
        'id' => 'asc',
    ];

    public function setMethodsAttr($value)
    {
        return $value ? implode('|', array_values($value)) : $value;
    }

    public function getMethodsAttr($value)
    {
        if (empty($value)) {
            return [];
        }
        return explode('|', $value);
    }

    public function setAuthOpenAttr($value)
    {
        if (is_numeric($value)) {
            return $value;
        }
        return $value === 'on' ? 1 : 0;
    }

    public function setStatusAttr($value)
    {
        if (is_numeric($value)) {
            return $value;
        }
        return $value === 'on' ? 1 : 0;
    }

    public function parent()
    {
        return $this->hasOne(SystemMenus::class, 'id', 'pid');
    }

    public static function onAfterDelete(SystemMenus $model)
    {
        // 当前删除的菜单
        $id = $model->id;
        $path = $model->path;
        if ($path) {
            $path .= $id . ',';

            $service = new MenusService();
            $service->deleteCache($id);

            // 删除菜单子级
            $row = (new self())->where('path', 'like', $path)->field('id')->select();
            if (!$row->isEmpty()) {
                try {
                    $row->delete();
                    $ids = [];
                    foreach ($row as $user) {
                        $ids[] = $user['id'];
                    }
                    // 清除子级菜单缓存
                    $service->deleteCache($ids);
                } catch (\Exception $e) {
                    setErrLog(sprintf('删除菜单【%s】子级失败', $model->getData('id')), $e);
                    throw $e; // 将异常重新抛出
                }
            }
        }
    }

    public function selextSSS($data)
    {
        buildTableParames($this->getModel(), $data, true);
    }

}