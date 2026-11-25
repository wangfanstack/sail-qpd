<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/16
 * Time: 11:00
 */

namespace app\admin\service\mall\goods;

use app\admin\model\mall\MallGoodsStore;
use app\common\exceptions\AppException;
use think\facade\Db;

class GoodsStoreEntity
{
    private $data = [];

    /**
     * 操作人信息（uid / username），由 operator() 写入
     * 显式声明属性：PHP 8.2+ 对未声明属性赋值会触发 Deprecated，
     * error_reporting=E_ALL 时会被转成 ErrorException 导致库存操作接口 500。
     * @var array
     */
    protected $operator = [];


    public function setGoodsId(int $goodsId)
    {
        $this->data['goods_id'] = $goodsId;
        return $this;
    }

    public function setSkuId(int $skuId)
    {
        $this->data['sku_id'] = $skuId;
        return $this;
    }

    /**
     * 库存数量
     * @param int $amount
     * @return $this
     */
    private function setAmount(int $amount = 0)
    {
        $this->data['amount'] = $amount;
        return $this;
    }

    /**
     * @param int $type 0加库存、1减库存
     * @return $this
     */
    private function setType(int $type = 0)
    {
        $this->data['type'] = $type;
        return $this;
    }

    /**
     * 增加库存
     * @param int $stock 库存数量
     * @return $this
     */
    public function inc(int $stock = 0)
    {
        $this->setType(0)->setAmount($stock);
        return $this;
    }

    /**
     * 减少库存
     * @param int $stock 库存数量(正整数)
     * @return $this
     */
    public function dec(int $stock = 0)
    {
        $this->setType(1)->setAmount(abs($stock));
        return $this;
    }

    public function setAbout(string $about)
    {
        $this->data['about'] = $about;
        return $this;
    }

    public function setFromId($fromId)
    {
        $this->data['from_id'] = $fromId;
        return $this;
    }

    public function operator($uid, $username, $isAdmin = false)
    {
        if ($isAdmin) {
            $this->data['admin_id'] = $uid;
            $this->data['admin_name'] = $username;
        } else {
            $this->data['from_uid'] = $uid;
            $this->data['from_name'] = $username;
        }
        $this->operator = ['uid' => $uid, 'username' => $username];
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
                if (!in_array('goods_id', $key))
                    throw new AppException('商品id为空');
                if (!in_array('sku_id', $key))
                    throw new AppException('商品sku id为空');
                if (!in_array('type', $key))
                    throw new AppException('商品sku增减类型方式为空');
                $this->setBalance();
                break;
            case 'save':
                if (!in_array('goods_id', $key))
                    throw new AppException('商品id为空');
                if (!in_array('sku_id', $key))
                    throw new AppException('商品sku id为空');
                if (!in_array('type', $key))
                    throw new AppException('商品sku增减类型方式为空');
                $this->setBalance();
                break;
            default:
        }
        return $this;
    }

    private function setBalance()
    {
        $model = new MallGoodsStore();
        $buildSql = $model->where('goods_id', $this->data['goods_id'])
            ->where('sku_id', $this->data['sku_id'])
            ->field('balance')
            ->order('create_time', 'desc')
            ->limit(1)
            ->buildSql();
        $buildSql = "(select * from (select COALESCE({$buildSql},0) as last) as t1)";
        $this->data['balance'] = Db::raw(sprintf('%s %s amount ', $buildSql, $this->getChangeType()));
    }

    private function getChangeType()
    {
        $type = '+';
        $t = $this->data['type'] ?? 0;
        if ($t == 1) {
            $type = '-';
        }
        return $type;
    }

    public function getSkuStockRaw($field = 'store')
    {
        $data = [
            $field => Db::raw(sprintf('%s %s %s', $field, $this->getChangeType(), $this->data['amount']))
        ];
        return $data;
    }
}