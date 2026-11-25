<?php


namespace app\admin\controller\utils;

use app\admin\controller\BaseController;

class ConfigController extends BaseController
{
    /**
     * 获取数组参数
     * @return void
     */
    public function arrayConfig()
    {
        $lang = $this->request->get('lang', 'zh-cn');
        $desc = $this->request->get('desc', false);
        $name = $this->request->get('name');
        if (empty($name)) {
            $this->error('参数不存在');
        }
        $arr = arrConfig($lang)->getParam($name, $desc);
        $result = [];
        foreach ($arr as $key => $item) {
            $newItem = [];
            $newItem['id'] = $key;
            $newItem['name'] = $item;
            $result[] = $newItem;
        }
        $this->result(res()->success($result));
    }
}