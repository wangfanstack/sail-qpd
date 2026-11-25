<?php

namespace app\api\controller\article;

use app\api\controller\BaseController;
use app\api\service\article\ArticleService;
use DI\Attribute\Inject;


class ArticleController extends BaseController
{
    #[Inject]
    protected ArticleService $service;

    public function text()
    {
        $id = $this->request->get('id') ?? 0;
        $result = $this->service->getText($id);
        $this->result($result);
    }

    /**
     * Notes: 资讯类型列表
     */
    public function articleTypeList()
    {
        $pid = $this->request->get('pid', 0);
        $result = $this->service->articleTypeList($pid);
        $this->result($result);
    }

    /**
     * Notes:公告列表
     */
    public function articleList()
    {
        list($lang,$type_id,$page,$limit,$keyword,$is_first) = $this->request->getMore([
            ['lang', 'zh-cn'],
            ['type_id', 0],
            ['page', 1],
            ['limit', 10],
            ['keyword', ''],
            ['is_first', ''],
        ], true);
        $keyword = $keyword !== '' ? mb_substr(trim($keyword), 0, 50) : '';
        $is_first = $is_first !== '' && in_array($is_first, ['0', '1'], true) ? $is_first : '';
        $uid = $this->userId ?? 0;
        $result = $this->service->articleList($uid,$lang,$type_id,$page,$limit,$keyword,$is_first);
        $this->result($result);
    }

    /**
     * Notes:公告详情
     */
    public function articleDetails()
    {
        list($lang,$id) = $this->request->getMore([
            ['lang', 'zh-cn'],
            ['id', 0],
        ], true);
        $uid = $this->userId ?? 0;
        $result = $this->service->articleDetails($uid,$lang,$id);
        $this->result($result);
    }

    /**
     * 设置已读
     */
    public function articleSetReaded()
    {
        $post = $this->request->postMore([['id', null],['lang', 'zh-cn']]);
        $uid = $this->userId ?? 0;
        $result = $this->service->setReaded($uid,$post['id'],$post['lang']);
        $this->result($result);
    }

    /**
     * 未读数量
     */
    public function articleUnread()
    {
        $get = $this->request->getMore([['lang', 'zh-cn']]);
        $uid = $this->userId ?? 0;
        $result = $this->service->getUnread($uid,$get['lang']);
        $this->result($result);
    }
}
