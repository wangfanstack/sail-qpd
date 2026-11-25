<?php

namespace app\api\model;


use support\Log;

class Picture extends \app\common\model\Picture
{
    /**
     * Notes:获取banner图片
     * @param $app
     * @param $type
     * @param string $lang
     * @param string $field
     * @param string $shop_id
     * @return array
     */
    public function getPictureList($app, $type, $lang, $field,$shop_id): array
    {
        try {
            $where = [];
            $whereRawApp = '';
            if(isset($app)){
                $whereRawApp = ' JSON_CONTAINS(pi.app,JSON_ARRAY('.$app.'))';
            }
            if($type != ''){
                $where[] = ['p.type', '=', $type];
            }
            if($shop_id !== ''){
                $where[] = ['p.shop_id', '=', $shop_id];
            }
            $where[] = ['pi.lang', '=', $lang];
            $where[] = ['pi.status', '=', 1];
            $order = [
                'p.sort' => 'asc',
                'pi.create_time' => 'desc'
            ];
            if($whereRawApp!=''){
                $list = $this->alias('p')
                    ->join(['picture_lng' => 'pi'], 'pi.picture_id=p.id', 'left')
                    ->where($where)
                    ->whereRaw($whereRawApp)
                    ->field($field)
                    ->order($order)
                    ->select();
            }else{
                $list = $this->alias('p')
                    ->join(['picture_lng' => 'pi'], 'pi.picture_id=p.id', 'left')
                    ->where($where)
                    ->field($field)
                    ->order($order)
                    ->select();
            }
            return $list->toArray();
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
    }
}
