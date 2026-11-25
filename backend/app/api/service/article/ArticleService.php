<?php


namespace app\api\service\article;

use app\api\model\article\Article;
use app\api\model\article\ArticleLng;
use app\api\model\article\ArticleRead;
use app\api\model\article\ArticleType;
use app\common\service\CHttpResponse;
use support\Log;

class ArticleService
{
    private $model;
    
    public function __construct()
    {
        $this->model = new Article();
    }

    public function getText($id){
        $config = arrConfig()->getParams(['disclaimer', 'file_type']);
        $type_arr = array_keys($config['disclaimer']);
        if(empty($id) || !in_array($id, $type_arr)) {
            return res()->fail('文本类型传参有误');
        }
        $details = $this->model->getTextDetails($id);
        $article_id = $details['article_id'] ?? '';
        $list = $article_id == '' ? [] : $this->model->getArticleFile($article_id);
        $annex = [];
        if(!empty($list)){
            $type_arr = $config['file_type'];
            foreach ($list as $value){
                $annex[$type_arr[$value['type']]][] = $value;
            }
        }
        $info['details'] = $details;//详情
        $info['annex'] = $annex;//附件
        return res()->success($info);
    }

    /**
     * Notes: 资讯类型列表
     * @param $pid
     * @return CHttpResponse
     */
    public function articleTypeList($pid)
    {
        try{
            $ArticleTypeModel = new ArticleType();
            $list = $ArticleTypeModel->getArticleTypeList($pid);
            $return['list'] = $list;
            return res()->success($return);
        }catch (\Exception $ex){
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * Notes: 公告列表
     * @param $uid
     * @param $lang
     * @param $type_id
     * @param $page
     * @param $limit
     * @param $keyword
     * @param $is_first
     * @return CHttpResponse
     */
    public function articleList($uid,$lang,$type_id,$page,$limit,$keyword='',$is_first='')
    {
        try{
            //获取公告列表
            $ArticleTypeModel = new ArticleType();
            if(empty($type_id)){
                $notice_type_id = arrConfig()->getParam('notice_type_id');
                $pid = $notice_type_id[0] ?? 1;
                $type_id = $ArticleTypeModel->getArticleTypeValue($pid);
            }
            if(!is_array($type_id)){
                //如果type_id=10，为帮助中心分类，需要查询所有子类
                if($type_id == 10){
                    $type_id = $ArticleTypeModel->getArticleTypeValue($type_id);
                }else{
                    $type_id = [$type_id];
                }
            }
            $ArticleLngModel = new ArticleLng();
            $list = $ArticleLngModel->getArticleList($lang,$page,$limit, $type_id,$keyword,$is_first);
            if($list){
                $ArticleReadModel = new ArticleRead();
                if($uid){
                    $ids = array_column($list, 'id');
                    $readIds = $ArticleReadModel->where('uid', $uid)
                        ->whereIn('article_id', $ids)
                        ->column('article_id');
                    $readIds = array_flip($readIds ?: []);
                    foreach ($list as $key => $value) {
                        $list[$key]['is_read'] = isset($readIds[$value['id']]) ? 1 : 0;
                    }
                }
            }
            $return['list'] = $list;
            return res()->success($return);
        }catch (\Exception $ex){
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * Notes: 资讯详情
     * @param $uid
     * @param $lang
     * @param $id
     * @return CHttpResponse
     */
    public function articleDetails($uid,$lang,$id)
    {
        try{
            if(empty($id)){
                return res()->fail('无效操作');
            }
            $ArticleInfoModel = new ArticleLng();
            //获取公告详情
            $info = $ArticleInfoModel->articleDetails($id,$lang);
            if($uid && !empty($info)){
                $ArticleReadModel = new ArticleRead();
                //判断公告是否已读
                $where = [];
                $where['uid'] = $uid;
                $where['article_id'] = $id;
                $count = $ArticleReadModel->where($where)->count();
                if($count == 0){
                    //设置公告为已读
                    $data = [];
                    $data['uid']                = $uid;
                    $data['article_id']         = $id;
                    $data['create_time']        = msectime();
                    $re = $ArticleReadModel->insertGetId($data);
                    if(empty($re)){
                        Log::error('新增公告、消息已读失败，uid:'.$uid.'，article_id:'.$id);
                    }
                }
            }
            $data['info'] = $info;

            return res()->success($data);
        }catch (\Exception $ex){
            Log::error($ex->getMessage());
            return res()->fail('操作异常');
        }
    }

    /**
     * 设置已读
     * @param $uid
     * @param $id
     * @return CHttpResponse
     */
    public function setReaded($uid,$id,$lang)
    {
        /*$type_id = array();
        //获取公告列表
        if(empty($type_id)){*/
            $type_id = arrConfig()->getParam('notice_type_id');
            /*$pid = $notice_type_id[0] ?? 1;
            $ArticleTypeModel = new ArticleType();
            $type_id = $ArticleTypeModel->getArticleTypeValue($pid);
        }
        if(!is_array($type_id)){
            $type_id = [$type_id];
        }*/
        $ArticleLngModel = new ArticleLng();
        $list =  $ArticleLngModel->getArticleListNoPage($lang, $type_id,$id);
        if(!empty($list)){
            $articleRead = new ArticleRead();
            $where = [];
            $where['uid'] = $uid;
            foreach ($list as $val){
                $where['article_id'] = $val['id'];
                $count = $articleRead->where($where)->count();
                if($count == 0){
                    //设置已读
                    $ret = $articleRead->setArticleRead($uid,$val['id']);
                    if(!$ret){
                        setErrLog('用户:'.$uid.'设置公告已读失败！article_id:'.$id);
                    }
                }
            }
            return res()->success('设置成功');
        }
        return res()->fail('当前没有未读公告');
    }

    /**
     * 获取未读数量
     * @param $uid
     * @param $id
     * @param $type_id
     * @param $lang
     */
    public function getUnread($uid,$lang)
    {
        /*$type_id = array();
        //获取公告列表
        if(empty($type_id)){*/
            $type_id = arrConfig()->getParam('notice_type_id');
            /*$pid = $notice_type_id[0] ?? 1;
            $ArticleTypeModel = new ArticleType();
            $type_id = $ArticleTypeModel->getArticleTypeValue($pid);
        }
        if(!is_array($type_id)){
            $type_id = [$type_id];
        }*/
        $articleNum = $this->model->getArticleCount($type_id,$lang);
        $read_count = $this->model->getArticleReadCount($type_id,$lang,$uid);
        $un_read_num = sub($articleNum,$read_count,0);
        $data = ['un_read_num' => $un_read_num];
        return res()->success($data);
    }
}