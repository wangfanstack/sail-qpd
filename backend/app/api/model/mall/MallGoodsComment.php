<?php

namespace app\api\model\mall;


use support\Log;
use think\model\relation\HasMany;

class MallGoodsComment extends \app\common\model\mall\MallGoodsComment
{
    /**
     * Notes:拼接图片路径
     * @param $val
     * @return mixed
     */
    public function getImageAttr($val)
    {
        return getFilesAttr($val);
    }

    /**
     * Notes:拼接图片路径
     * @param $val
     * @return mixed
     */
    public function getHeadImgAttr($val)
    {
        return getFilesAttr($val);
    }

    /**
     * Notes:一对多关联
     * @return HasMany
     */
    public function commentImage(): HasMany
    {
        return $this->hasMany(MallGoodsCommentImage::class, 'comment_id', 'id')
            ->order('create_time desc');
    }

    /**
     * 获取单条数据
     * @param $goods_id
     * @return array
     */
    public function getGoodsCommentOne($goods_id): array
    {
        try {
            $where = [];
            $where[] = ['c.goods_id', '=', $goods_id];
            //$where[] = ['c.del_time', '=', 0];
            $field = 'c.id,c.comment,u.head_img,c.score,c.create_time,c.reply,
            CASE WHEN c.is_anony = 0 THEN u.username ELSE "匿名用户" end as username';
            $info = $this->with(['commentImage'])
                ->alias('c')
                ->join(['users' => 'u'], 'u.id=c.uid and u.del_time is null', 'left')
                ->where($where)
                ->order('c.score desc,c.create_time desc')
                ->field($field)
                ->find();
            return $info ? $info->toArray() : [];
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
    }

    /**
     * 获取商品总评价数和平均分
     * @param $goods_id
     * @return array
     */
    public function getGoodsCommentTotal($goods_id): array
    {
        try {
            $where = [];
            $where[] = ['goods_id', '=', $goods_id];
            $data['count'] = $this->where($where)->count();
            $data['avg_score'] = $this->where($where)->avg('score');
            return $data;
        } catch (\Exception $ex) {
            setErrLog('查询总数', $ex);
            return ['count' => 0, 'avg_count' => 0];
        }
    }

    /**
     * 添加评论
     * @param int $uid
     * @param string $order_id
     * @param string $goods_id
     * @param int $score
     * @param string $comment
     * @param int $is_anony
     * @return int
     */
    public function addComment(int $uid, string $order_id, string $goods_id, int $score, string $comment, int $is_anony): int
    {
        try {
            $data = [];
            $data['uid'] = $uid;
            $data['order_id'] = $order_id;
            $data['goods_id'] = $goods_id;
            $data['score'] = $score;
            $data['comment'] = $comment;
            $data['is_anony'] = $is_anony;
            return $this->insertAuto($data);
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return 0;
        }
    }

    public function list(int $type, string $goods_id, int $page, int $limit): array{
        try {
            $where = [];
            if ($type == 3) {
                $where[] = ['c.score', 'between', [1, 2]];
            } elseif ($type == 2) {
                $where[] = ['c.score', 'between', [3, 4]];
            } elseif ($type == 1) {
                $where[] = ['c.score', '=', 5];
            } elseif ($type == 4) {
                $where[] = ['ci.image', '<>', ''];
            }
            if ($goods_id != '') {
                $where[] = ['c.goods_id', '=', $goods_id];
            }
            $list = $this->alias('c')->field('u.username,u.head_img,c.id,c.score,c.comment,c.reply,c.create_time,c.is_anony')
                ->join(['mall_goods_comment_image'=>'ci'],'ci.comment_id=c.id','left')
                ->with(['commentImage'])
                ->join(['users'=>'u'],'u.id=c.uid','left')
                ->group('c.id')
                ->where($where)
                ->page($page, $limit)
                ->order('c.create_time desc')
                ->select();
            return $list->toArray();
        }catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
    }
}