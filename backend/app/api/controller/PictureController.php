<?php


namespace app\api\controller;


use app\api\service\PictureService;
use DI\Attribute\Inject;


class PictureController extends BaseController
{
    #[Inject]
    protected PictureService $service;

    public function pictureList(){
        list($type,$app,$shop_id,$lng) = $this->request->getMore([
            ['type', ''], // 0启动页广告，1邀请码背景图，2品牌banner，3商城首页banner，
            ['app', ''], // "0": "app", "1": "小程序", "2": "H5"
            ['shop_id', ''],
            ['lng', 'zh-cn'],
        ], true);
        $result = $this->service->getPictureList($app, $type,$shop_id,$lng);
        $this->result($result);
    }
}