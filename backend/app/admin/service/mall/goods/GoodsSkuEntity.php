<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/11
 * Time: 16:26
 */

namespace app\admin\service\mall\goods;

use app\common\exceptions\AppException;

class GoodsSkuEntity
{
    protected $data = [];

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

    public function setImage(string $image = null)
    {
        $this->data['image'] = (string)$image;
        return $this;
    }

    public function setKey(string $key = null)
    {
        $this->data['key'] = $key;
        return $this;
    }

    public function setKeyName(string $keyName = null)
    {
        $this->data['key_name'] = $keyName;
        return $this;
    }

    public function setWeight(float|int $weight)
    {
        $this->data['weight'] = $weight;
        return $this;
    }

    public function setBulk(float|int $bulk)
    {
        $this->data['bulk'] = $bulk;
        return $this;
    }

    public function setPrice(float|int $price)
    {
        $this->data['price'] = $price;
        return $this;
    }

    public function setMarketPrice(float|int $marketPrice)
    {
        $this->data['market_price'] = $marketPrice;
        return $this;
    }

    public function setCostPrice(float|int $costPrice)
    {
        $this->data['cost_price'] = $costPrice;
        return $this;
    }

    public function setStock(int $store)
    {
        $this->data['store'] = $store;
        return $this;
    }

    public function setStockAction(int $store)
    {
        $this->data['store-action'] = $store;
        return $this;
    }

    public function setPv(float $pv)
    {
        $this->data['pv'] = $pv;
        return $this;
    }
    
    public function setSale(int $sale)
    {
        $this->data['sale'] = $sale;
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
                if (!in_array('price', $key))
                    throw new AppException('商品规格价格为空');
                if (!in_array('market_price', $key))
                    throw new AppException('商品规格市场价为空');
                if (!in_array('cost_price', $key))
                    throw new AppException('商品规格成本价为空');
                if (!in_array('store', $key))
                    throw new AppException('商品规格库存为空');
                if (!in_array('pv', $key))
                    throw new AppException('商品规格pv为空');
                break;
            default:
        }
    }
}