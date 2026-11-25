<?php
namespace app\api\service;

use app\api\model\mall\MallCategoryHome;
use support\Log;
use support\Redis;

class IndexService
{
    public function getCaptcha($uuid)
    {
        try {
            $code = randomCode('', 4);
            Redis::hSet('register_code', $uuid, $code);
            $data = [];
            $data['code'] = $code;
            return res()->success($data,'获取成功');
        }catch (\Exception $ex){
            return res()->fail('获取失败');
        }
    }

    public function checkCaptcha($uuid, $code)
    {
        $data = [];
        $data['state'] = false;
        try {
            $s_code = Redis::hGet('register_code', $uuid);
            if ($code != $s_code) {
                $data['state'] = false;
                return res()->success($data, '图形验证码验证失败');
            }
            $data['state'] = true;
            return res()->success($data,'图形验证码验证通过');
        }catch (\Exception $ex){
            return res()->fail('图形验证码验证失败');
        }
    }

    public function getLink()
    {
        try{
            $data = sysConfig('url');
            $data['download_android'] = $data['dns_download_android'];
            $data['download_iso'] = $data['dns_download_iso'];
            $data['h5_register'] = $data['dns_regin'];
            unset($data['dns_download_android']);
            unset($data['dns_download_iso']);
            unset($data['dns_regin']);
            return res()->success($data,'成功');
        }catch (\Exception $ex){
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    //获取首页分类
    public function getHomeCategory()
    {
        $chModel = new MallCategoryHome();
        $home_category = $chModel->getHomeCategory('ch.sort desc');
        foreach ($home_category as &$item) {
            $iconArr = getFilesAttr($item['icon']);
            $item['icon'] = $iconArr['url'] ?? '';
        }
        return res()->success($home_category);
    }
}