<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/11
 * Time: 16:19
 */

namespace app\admin\service\mall\goods;

/*
 * 商品实体
 */

use app\common\exceptions\AppException;

class GoodsEntity
{
    protected array $data = [];

    public function __construct(array $initialData = [])
    {
        $this->data = $initialData;
    }

    public function setId(int $id)
    {
        $this->data['id'] = $id;
        return $this;
    }

    public function setName($name)
    {
        $this->data['name'] = $name;
        return $this;
    }

    public function setType(int $type)
    {
        $this->data['type'] = $type;
        return $this;
    }

    /**
     * 礼包独立标识（0否 1是）；礼包不再占用 type 枚举位
     * @param int $isGift
     * @return $this
     */
    public function setIsGift(int $isGift = 0)
    {
        $this->data['is_gift'] = $isGift === 1 ? 1 : 0;
        return $this;
    }

    public function setBrandId(int $brandId)
    {
        $this->data['brand_id'] = $brandId;
        return $this;
    }

    public function setImage(string $image = null)
    {
        $this->data['image'] = $image;
        return $this;
    }

    public function setImages(array $image)
    {
        $this->data['images'] = $image;
        return $this;
    }

    public function setShareImage(string $shareImage = null)
    {
        $this->data['share_image'] = $shareImage;
        return $this;
    }

    public function setVirSale(int $virSale)
    {
        $this->data['vir_sale'] = $virSale;
        return $this;
    }

    public function setShipArea(string $shipArea = null)
    {
        $this->data['ship_area'] = $shipArea;
        return $this;
    }

    public function setPostageType(int $postageType = 0)
    {
        $this->data['postage_type'] = $postageType;
        return $this;
    }

    public function setPostageId(int $postageId = 0)
    {
        $this->data['postage_id'] = $postageId;
        return $this;
    }

    public function setDisSite(array $disSite = null)
    {
        $this->data['dis_site'] = $disSite;
        return $this;
    }

    public function setScore(int|float $score = 0)
    {
        $this->data['score'] = $score;
        return $this;
    }

    public function setSort(int $sort = 0)
    {
        $this->data['sort'] = $sort;
        return $this;
    }

    public function setStatus(int $status)
    {
        $this->data['status'] = $status;
        return $this;
    }

    public function setCategory(array $category)
    {
        $this->data['category'] = $category;
        return $this;
    }

    public function setModelType(int $modelId)
    {
        $this->data['type_id'] = $modelId;
        return $this;
    }

    public function getData()
    {
        return $this->data;
    }

    public function check(string $scene)
    {
        $key = array_keys($this->data);
        switch ($scene) {
            case 'create':
                if (!in_array('name', $key))
                    throw new AppException('商品名称为空');
                if (!in_array('image', $key))
                    throw new AppException('商品图片为空');
                if (!in_array('brand_id', $key))
                    throw new AppException('商品品牌为空');
                break;
            case 'save':
                if (!in_array('name', $key))
                    throw new AppException('商品名称为空');
                if (!in_array('image', $key))
                    throw new AppException('商品图片为空');
                if (!in_array('brand_id', $key))
                    throw new AppException('商品品牌为空');
                break;
            default:
        }
    }
}