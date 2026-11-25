<?php


namespace app\api\model\mall;

use support\Log;

class MallGoodsCommentImage extends \app\common\model\mall\MallGoodsCommentImage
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
    public function addCommentImage(string $comment_id, string $order_id, string $goods_id, string $image): int
    {
        try {
            $data = [];
            $data['comment_id'] = $comment_id;
            $data['order_id'] = $order_id;
            $data['goods_id'] = $goods_id;
            $data['image'] = $image;
            return $this->insertAuto($data);
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return -1;
        }
    }
}