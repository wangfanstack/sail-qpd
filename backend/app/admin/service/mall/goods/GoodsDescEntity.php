<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/11
 * Time: 16:26
 */

namespace app\admin\service\mall\goods;

class GoodsDescEntity
{
    protected array $data = [];

    public function setId($id)
    {
        $this->data['id'] = $id;
        return $this;
    }

    public function setGoodsId(int $goodsId)
    {
        $this->data['goods_id'] = $goodsId;
        return $this;
    }

    public function setSubtitle(string $subtitle = null)
    {
        $this->data['subtitle'] = $subtitle;
        return $this;
    }

    public function setTag(array $tag = [])
    {
        $this->data['tag'] = $tag;
        return $this;
    }

    public function setRetitle(string $retitle = null)
    {
        $this->data['retitle'] = $retitle;
        return $this;
    }

    public function setReSubtitle(string $re_subtitle = null)
    {
        $this->data['re_subtitle'] = $re_subtitle;
        return $this;
    }

    public function setIntro(string $intro = null)
    {
        $this->data['intro'] = $intro;
        return $this;
    }

    public function setDetails(string $details = null)
    {
        $this->data['details'] = $details;
        return $this;
    }

    public function getData(): array
    {
        return $this->data;
    }

    public function check(string $scene)
    {
        $key = array_keys($this->data);
        switch ($scene) {
            case 'create':
                break;
            default:
        }
    }
}