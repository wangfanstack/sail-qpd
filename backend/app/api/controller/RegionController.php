<?php

namespace app\api\controller;

use app\api\service\RegionService;
use DI\Attribute\Inject;


class RegionController extends BaseController
{
    #[Inject]
    protected RegionService $service;

    public function list()
    {
        $get = $this->request->get();
        $type = $get['type'] ?? 0;//地区级别【0=省、1=市、2=县区】
        if(!in_array($type, [0, 1, 2])){
            return json([
                'code' => -1,
                'time' => time(),
                'msg' => '区域级别不存在',
            ]);
        }
        $area_code = $get['area_code'] ?? '';//父级编码

        $result = $this->service->getList($type, $area_code);
        return json([
            'code' => 0,
            'time' => time(),
            'msg' => 'ok',
            'data' => $result
        ]);
    }

    public function seat()
    {
        $get = $this->request->get();
        $seat_x = $get['seat_x'] ?? '';//纬线
        $seat_y = $get['seat_y'] ?? '';//经线

        $result = $this->service->getSeat($seat_x, $seat_y);
        return json([
            'code' => 0,
            'msg' => 'ok',
            'data' => $result
        ]);
    }

}
