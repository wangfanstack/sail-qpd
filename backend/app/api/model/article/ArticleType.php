<?php

namespace app\api\model\article;

use app\common\model\article\ArticleType as CArticleType;
use support\Log;

class ArticleType extends CArticleType
{
    /**
     * Notes:获取资讯类型列表
     * @param $pid
     * @return array
     */
    public function getArticleTypeList($pid)
    {
        try {
            $return = $this->where('pid', '=', $pid)
                ->whereNull('del_time')
                ->field('id,pid,type_name')
                ->order('sort asc,id asc')
                ->select();
            return !empty($return) ? $return->toArray() : [];
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
    }

    /**
     * Notes: 获取子类id
     * @param $pid
     * @return array
     */
    public function getArticleTypeValue($pid=1)
    {
        try {
            $where=[
                ['pid','=', $pid],
            ];
            return $this->where($where)->column('id');
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }

    }

}