<?php

namespace app\api\controller\mall\goods;

use app\api\controller\BaseController;
use app\api\service\mall\goods\CommentService;
use DI\Attribute\Inject;


class CommentController extends BaseController
{
    #[Inject]
    protected CommentService $service;
    public function list(){
        $get =$this->request->getMore([['goods_id', 0],['type', 0],['page', 1],['limit', 20]]);
        $ret = $this->service->list($get);
        $this->result($ret);
    }

    public function page(){
        $get =$this->request->getMore([['order_id', 0]]);
        $ret = $this->service->page($this->userId,$get['order_id']);
        $this->result($ret);
    }


    public function add(){
        $post =$this->request->postMore([['order_id', 0],['goods_id', 0],['score', ''],['comment', ''],['image', ''],['is_anony', 0]]);
        $ret = $this->service->add($this->userId,$post);
        $this->result($ret);
    }

}
