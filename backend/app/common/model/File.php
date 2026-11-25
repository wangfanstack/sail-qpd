<?php

namespace app\common\model;

class File extends BaseModel
{
    protected $table = 'file';
    /**
     * Notes:file文件路径
     * @param $val
     * @return array
     */
    public function getUrlAttr($val){
        return getFilesAttr($val);
    }

}