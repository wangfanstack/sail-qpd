<?php
namespace app\api\service;

use app\api\model\Picture;
use support\Log;

class PictureService
{
    public function getPictureList($app, $type,$shop_id,$lng)
    {
        try {
            $picture = new Picture();
            $field = 'p.id, pi.title_img, pi.url, pi.to_id,pi.module,pi.title';
            $list = $picture->getPictureList($app, $type,$lng,$field,$shop_id);
            if(!empty($list)){
                foreach ($list as $key => $item) {
                    $list[$key]['title_img'] = getFilesAttr($item['title_img']);
                }
            }
            return res()->success($list,'成功');
        }catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }
}