<?php

namespace app\api\model\article;

use app\common\model\Article as CArticle;

class Article extends CArticle
{
    /**
     * Notes:file文件路径
     * @param $val
     * @return array
     */
    public function getUrlAttr($val){
        return getFilesAttr($val);
    }
    public function getTitleImgAttr($val){
        return getFilesAttr($val);
    }

    /**
     * Notes:根据文本类型ID获取文本内容
     * @param int $id
     * @return array
     */
    public function getTextDetails($id)
    {
        $where=[
            ['a.type_id','=', $id],
        ];
        $return = $this->alias('a')
            ->join('article_lng i','a.id=i.article_id  ','left')
            ->where($where)->field('i.article_id,i.title,i.title_img,i.content')->order('a.create_time desc') ->find();
        return !empty($return) ? $return->toArray() : [];
    }

    /**
     * Notes:根据文章ID获取关联的附件
     * @param int $id
     * @return array
     */
    public function getArticleFile($id)
    {
        $where=[
            ['a.id','=', $id],
        ];
        $return = $this->alias('a')
            ->join('file f','a.id=f.from_id and f.from_area=1')
            ->where($where)->field('f.type,f.title,f.url')->order(['f.type'=>'asc'])->select();
        return !empty($return) ? $return->toArray() : [];
    }

    /**
     * 获取所有的公告
     * @param $uid
     * @param $id
     * @return int
     * @throws \think\db\exception\DbException
     */
    public function getArticleCount($type_id,$lang):int
    {
        $where = [];
        $where[] = ['type_id','in',$type_id];
        return $this->alias('a')->where($where)->count();
    }

    /**
     * 获取已读的公告
     * @param $uid
     * @param $id
     * @return int
     * @throws \think\db\exception\DbException
     */
    public function getArticleReadCount($type_id,$lang,$uid=null):int
    {
        $where = [];
        $where[] = ['a.type_id','in',$type_id];
        if(!empty($uid)){
            $where[] = ['r.uid','=',$uid];
        }
        return $this->alias('a')
            ->join(['article_read'=>'r'],'a.id=r.article_id ','left')
            ->where($where)->count();
    }
}