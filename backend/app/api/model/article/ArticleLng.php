<?php

namespace app\api\model\article;

use app\common\model\article\ArticleLng as CArticleLng;
use support\Log;

class ArticleLng extends CArticleLng
{
    /**
     * Notes:
     * @param $value
     * @return array
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function getTitleImgAttr($value)
    {
        return getFilesAttr($value);
    }
    /**
     * 公告资讯列表
     * @param $lang [语言类型(zh-cn中文, zh-tw繁体, en-us英文)]
     * @param $page [页码]
     * @param $limit [分页大小]
     * @param $type_id
     * @param $keyword [关键字]
     * @param $is_first [是否头条筛选（0=非头条，1=头条）]
     * @return array
     */
    public function getArticleList($lang, $page, $limit, $type_id, $keyword = '', $is_first = '')
    {
        try {
            $where = [];
            $where[] = ['a.create_time','<',msectime()];
            $where[] = ['f.lang','=',$lang];
            $where[] = ['a.type_id', 'in', $type_id];

            // 关键字模糊搜索标题（转义 LIKE 通配符，避免注入与全表匹配）
            if (!empty($keyword)) {
                $keyword = trim($keyword);
                // 转义 % 和 _ 通配符，防止攻击者用 %% 匹配全部
                $escaped = addcslashes($keyword, '%_\\');
                $where[] = ['f.title', 'like', "%{$escaped}%"];
            }
            // 是否头条筛选（is_first 为空时不筛选，0=非头条，1=头条）
            if ($is_first !== '' && in_array($is_first, ['0', '1'], true)) {
                $where[] = ['a.is_first', '=', intval($is_first)];
            }

            $order = 'a.create_time desc';
            $field = 'a.id,a.create_time,f.title,f.title_img,f.about,f.content,0 as is_read';
            $list = $this->alias('f')
                ->where($where)
                ->join('article a','f.article_id=a.id and a.del_time is null','left')
                ->order($order)
                ->field($field)
                ->page($page, $limit)
                ->select();
            return $list ? $list->toArray() : [];
        }catch (\Exception $ex){
            Log::error($ex->getMessage());
            return [];
        }
    }

    /**
     * 公告资讯列表
     * @param $lang
     * @param $type_id
     * @param $id
     * @return array
     */
    public function getArticleListNoPage($lang, $type_id,$id=null):array
    {
        try {
            $where = [];
            $where[] = ['a.create_time','<',msectime()];
            $where[] = ['a.type_id', 'in', $type_id];
            if(!empty($lang)){
                $where[] = ['f.lang','=',$lang];
            }
            if(!empty($id)){
                $where[] = ['a.id','=',$id];
            }
            $order = 'a.create_time desc';
            $field = 'a.id,a.create_time,f.title,f.title_img,f.about,f.content,0 as is_read';
            $list = $this->alias('f')
                ->where($where)
                ->join('article a','f.article_id=a.id and a.del_time is null','left')
                ->order($order)
                ->field($field)
                ->select();
            return $list->toArray();
        }catch (\Exception $ex){
            Log::error($ex->getMessage());
            return [];
        }
    }

    /**
     * 公告详情
     * @param $article_id
     * @param $lang
     * @return array
     */
    public function articleDetails($article_id,$lang):array
    {
        try {
            $where = [];
            $where[] = ['f.article_id','=',$article_id];
            $where[] = ['f.lang','=',$lang];
            $info = $this::alias('f')
                ->join('article a','f.article_id=a.id and a.del_time is null','left')
                ->where($where)
                ->field('f.*,a.create_time')
                ->find();
            return $info ? $info->toArray() : [];
        }catch (\Exception $ex){
            Log::error($ex->getMessage());
            return [];
        }
    }

}