<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/11
 * Time: 15:57
 */

namespace app\admin\service\mall\goods;


use app\admin\model\mall\MallCategoryGoods;
use app\admin\model\mall\MallGoods;
use app\admin\model\mall\MallGoodsDescription;
use app\admin\model\mall\MallGoodsSku;
use app\admin\model\mall\MallGoodsSpecValue;
use app\admin\model\mall\MallGoodsStore;
use app\admin\service\BaseService;
use app\common\exceptions\AppException;
use app\common\model\File;
use think\facade\Db;

/*
 * 商品产品模型
 */

class ProductModelService extends BaseService
{
    protected GoodsEntity $goodsEntity;
    protected array $skuEntitys;
    protected GoodsDescEntity $descEntitys;

    /**
     * 操作人
     * @var array{uid:int|string,username:string}
     */
    protected array $operator;

    public function __construct(GoodsEntity $goodsEntity)
    {
        $this->goodsEntity = $goodsEntity;
    }

    public function setSkuEntity(GoodsSkuEntity $skuEntity)
    {
        $this->skuEntitys[] = $skuEntity;
        return $this;
    }

    public function setDescEntity(GoodsDescEntity $descEntity)
    {
        $this->descEntitys = $descEntity;
        return $this;
    }

    public function operator($uid, $username)
    {
        $this->operator = ['uid' => $uid, 'username' => $username];
        return $this;
    }

    /**
     * 创建商品
     * @return bool
     * @throws AppException
     */
    public function create(): bool
    {
        $scene = 'create';

        $this->goodsEntity->check($scene);
        if (!isset($this->skuEntitys) || empty($this->skuEntitys)) {
            throw new AppException('商品规格为空');
        }
        /** @var GoodsSkuEntity $skuEntity */
        foreach ($this->skuEntitys as $i => $skuEntity) {
            $skuEntity->check($scene);

            // 处理key name
            $data = $skuEntity->getData();
            if (isset($data['key'])) {
                $keyIds = explode('-', $data['key']);
                $specModel = new MallGoodsSpecValue();
                $specInfo = $specModel->whereIn('id', $keyIds)->column('item', 'id');
                $key_name = [];
                foreach ($keyIds as $v) {
                    $key_name[] = $specInfo[$v];
                }
                // 转换下划线格式
                $skuEntity->setKey(implode('_', $keyIds))
                    ->setKeyName(implode('_', $key_name));
            } else {
                $skuEntity->setKey()->setKeyName(); // 设置空值
            }
            $this->skuEntitys[$i] = $skuEntity;
        }

        $goodsData = $this->goodsEntity->getData();
        $goodsId = $goodsData['id'] ?? null;
        if ($goodsId) {
            $goodsModel = new MallGoods();
            $goods = $goodsModel->find($goodsId);
            if (empty($goods)) {
                throw new AppException('查询商品数据失败');
            }
        }

        // category
        $categoryArray = [
            'save' => [],
            'add' => [],
            'delete' => []
        ];
        if (isset($goodsData['category'])) {
            $inputArray = $goodsData['category'];
            $dbArray = [];

            // 创建需要添加的数组（在 inputArray 中但不在 dbArray 中）
            $toAdd = array_diff($inputArray, $dbArray);

            foreach ($inputArray as $i => $v) {
                if (!in_array($v, $toAdd)) {
                } else {
                    $temp = [
                        'goods_id' => $goodsId,
                        'category_id' => $v
                    ];
                    $categoryArray['add'][] = $temp;
                }
            }
        }

        Db::startTrans();
        try {
            // 写入商品数据
            $goodsModel = new MallGoods();
            $goodsId = $goodsModel->insertAuto($goodsData);
            if (!$goodsId) {
                throw new AppException('写入商品数据失败');
            }
            // images
            if (isset($goodsData['images'])) {
                $fielModel = new File();
                $ulrs = $fielModel->where('from_id', $goodsId)->where('type', 0)->column('url', 'id');
                $res = $this->diffData($goodsData['images'], $ulrs);
                if ($res['add']) {
                    foreach ($res['add'] as $k => $v) {
                        $temp = [
                            'from_area' => 'gds',
                            'from_id' => $goodsId,
                            'type' => 0,
                            'url' => $k
                        ];
                        (new File())->insertAuto($temp);
                    }
                }
                if ($res['delete']) {
                    foreach ($res['delete'] as $k => $v) {
                        $f = $fielModel->where('from_id', $goodsId)->where('type', 0)->where('url', $k)->find();
                        if ($f) {
                            $f->delete();
                        }
                    }
                }
            }
            // sku
            /** @var GoodsSkuEntity $skuEntity */
            foreach ($this->skuEntitys as $skuEntity) {
                $skuEntity->setGoodsId($goodsId);
                $skuData = $skuEntity->getData();

                $skuModel = new MallGoodsSku();
                $skuId = $skuModel->insertAuto($skuData);

                // stock
                $storeEntitys = new GoodsStoreEntity();
                $storeEntitys->setGoodsId($goodsId)
                    ->setSkuId($skuId)
                    ->inc($skuData['store'] ?? 0)
                    ->operator($this->operator['uid'], $this->operator['username'], true)
                    ->check($scene);

                $storeModel = new MallGoodsStore();
                $storeModel->insertAuto($storeEntitys->getData());
            }
            // category
            if ($categoryArray['add']) {
                /** @var array $item */
                foreach ($categoryArray['add'] as $item) {
                    $item['goods_id'] = $goodsId;
                    (new MallCategoryGoods())->insertAuto($item);
                }
            }
            // desc
            if (isset($this->descEntitys)) {
                $descModel = new MallGoodsDescription();
                $this->descEntitys->setGoodsId($goodsId);
                $descModel->insertAuto($this->descEntitys->getData());
            }
            Db::commit();
        } catch (\Exception $exd) {
            Db::rollback();
            setErrLog($exd);
            return false;
        }
        return true;
    }

    public function save()
    {
        $scene = 'save';

        $this->goodsEntity->check($scene);
        if (!isset($this->skuEntitys) || empty($this->skuEntitys)) {
            throw new AppException('商品规格为空');
        }
        /** @var GoodsSkuEntity $skuEntity */
        foreach ($this->skuEntitys as $i => $skuEntity) {
            $skuEntity->check($scene);

            // 处理key name
            $data = $skuEntity->getData();
            if (isset($data['key'])) {
                $keyIds = explode('-', $data['key']);
                $specModel = new MallGoodsSpecValue();
                $specInfo = $specModel->whereIn('id', $keyIds)->column('item', 'id');
                $key_name = [];
                foreach ($keyIds as $v) {
                    $key_name[] = $specInfo[$v];
                }
                // 转换下划线格式
                $skuEntity->setKey(implode('_', $keyIds))
                    ->setKeyName(implode('_', $key_name));
            } else {
                $skuEntity->setKey()->setKeyName(); // 设置空值
            }
            $this->skuEntitys[$i] = $skuEntity;
        }

        $goodsData = $this->goodsEntity->getData();
        $goodsId = $goodsData['id'] ?? null;
        if ($goodsId) {
            $goodsModel = new MallGoods();
            $goods = $goodsModel->find($goodsId);
            if (empty($goods)) {
                throw new AppException('查询商品数据失败');
            }
        }

        // category
        $categoryArray = [
            'save' => [],
            'add' => [],
            'delete' => []
        ];
        if (isset($goodsData['category'])) {
            $cateModel = new MallCategoryGoods();
            $ulrs = $cateModel->where('goods_id', $goodsId)->column('category_id', 'id');

            $inputArray = $goodsData['category'];
            $dbArray = $ulrs;

            // 创建需要添加的数组（在 inputArray 中但不在 dbArray 中）
            $toAdd = array_diff($inputArray, $dbArray);
            // 创建需要删除的数组（在 dbArray 中但不在 inputArray 中）
            $toDelete = array_diff($dbArray, $inputArray);

            foreach ($inputArray as $i => $v) {
                if (!in_array($v, $toAdd)) {
                } else {
                    $temp = [
                        'goods_id' => $goodsId,
                        'category_id' => $v
                    ];
                    $categoryArray['add'][] = $temp;
                }
            }
            if ($toDelete) {
                $deleteList = (new MallCategoryGoods())->whereIn('id', array_keys($toDelete))->field('id')->select();
                if (!$deleteList->isEmpty()) {
                    $categoryArray['delete'][] = $deleteList;
                }
            }
            unset($goodsData['category']);
        }

        // images
        $imagesArray = [
            'save' => [],
            'add' => [],
            'delete' => []
        ];
        if ($goodsData['images']) {
            $fielModel = new File();
            $ulrs = $fielModel->where('from_id', $goodsId)->where('type', 0)->column('url', 'id');

            $inputArray = $goodsData['images'];
            $dbArray = $ulrs;

            // 创建需要添加的数组（在 inputArray 中但不在 dbArray 中）
            $toAdd = array_diff($inputArray, $dbArray);
            // 创建需要删除的数组（在 dbArray 中但不在 inputArray 中）
            $toDelete = array_diff($dbArray, $inputArray);

            foreach ($inputArray as $i => $v) {
                if (!in_array($v, $toAdd)) {
                    $f = $fielModel->where('from_id', $goodsId)->where('type', 0)->where('url', $v)->findOrEmpty();
                    if (!$f->isEmpty()) {
                        if ($f->getData('sort') != $i) {
                            $f->data(['sort' => $i]);
                            $imagesArray['save'][] = $f;
                        }
                    }
                } else {
                    $temp = [
                        'from_area' => 'gds',
                        'from_id' => $goodsId,
                        'type' => 0,
                        'sort' => $i,
                        'url' => $v
                    ];
                    $imagesArray['add'][] = $temp;
                }
            }
            if ($toDelete) {
                $deleteList = (new File())->whereIn('id', array_keys($toDelete))->field('id')->select();
                if (!$deleteList->isEmpty()) {
                    $imagesArray['delete'][] = $deleteList;
                }
            }
        }

        Db::startTrans();
        try {
            // 写入商品数据
            $res = $goods->save($goodsData);
            if (!$res) {
                throw new AppException('保存商品数据失败');
            }

            // images
            if ($imagesArray['save']) {
                /** @var File $item */
                foreach ($imagesArray['save'] as $item) {
                    $item->save();
                }
            }
            if ($imagesArray['add']) {
                /** @var array $item */
                foreach ($imagesArray['add'] as $item) {
                    (new File())->insertAuto($item);
                }
            }
            if ($imagesArray['delete']) {
                /** @var File $item */
                foreach ($imagesArray['delete'] as $item) {
                    $item->delete();
                }
            }
            // sku
            /** @var GoodsSkuEntity $skuEntity */
            foreach ($this->skuEntitys as $skuEntity) {
                $skuEntity->setGoodsId($goodsId);
                $skuData = $skuEntity->getData();

                $stock = $skuData['store-action'];
                unset($skuData['store-action']);

                $skuModel = new MallGoodsSku();
                $skuInfo = $skuModel->where('goods_id', $skuData['goods_id'])->where('key', $skuData['key'])->findOrEmpty();

                if ($skuInfo->isEmpty()){
                    $skuModel = new MallGoodsSku();
                    $skuId = $skuModel->insertAuto($skuData);
                }else{
                    $skuId = $skuInfo->id;
                }

                $res = $skuInfo->save($skuData);
                if (!$res) {
                    throw new AppException('保存商品sku失败：' . $skuData['key_name']);
                }
//                setErrLog('111111111111');
                if ($stock !== 0) {
                    // stock
                    $storeEntitys = new GoodsStoreEntity();
                    $storeEntitys->setGoodsId($goodsId)
                        ->setSkuId($skuId)
                        ->operator($this->operator['uid'], $this->operator['username'], true);
                    if ($stock > 0) {
                        $storeEntitys->inc($stock);
                    } else {
                        if (($skuInfo['store'] + $stock) < 0) {
                            throw new AppException(sprintf('%s:最低库存不能为0', $skuData['key_name']));
                        }
                        $storeEntitys->dec($stock);
                    }
                    $storeEntitys->check($scene);

                    // 变动sku库存
                    $res = $skuInfo->save($storeEntitys->getSkuStockRaw());
                    if (!$res) {
                        throw new AppException(sprintf('%s:变动库存失败', $skuData['key_name']));
                    }

                    // stock 流水
                    $storeModel = new MallGoodsStore();
                    $res = $storeModel->insertAuto($storeEntitys->getData());
                    if (!$res) {
                        throw new AppException(sprintf('%s:写入库存流水失败', $skuData['key_name']));
                    }
                }

            }
            // category
            if ($categoryArray['save']) {
                /** @var MallCategoryGoods $item */
                foreach ($categoryArray['save'] as $item) {
                    $item->save();
                }
            }
            if ($categoryArray['add']) {
                /** @var array $item */
                foreach ($categoryArray['add'] as $item) {
                    (new MallCategoryGoods())->insertAuto($item);
                }
            }
            if ($categoryArray['delete']) {
                /** @var MallCategoryGoods $item */
                foreach ($categoryArray['delete'] as $item) {
                    $item->delete();
                }
            }
            // desc
            if (isset($this->descEntitys)) {
                $this->descEntitys->setGoodsId($goodsId);

                $descModel = new MallGoodsDescription();
                $descInfo = $descModel->where(['goods_id' => $goodsId])->find();
                if (!$descInfo) {
                    $res = $descModel->insertAuto($this->descEntitys->getData());
                    if (!$res) {
                        throw new AppException('写入商品描述失败');
                    }
                } else {
                    $res = $descInfo->save($this->descEntitys->getData());
                    if (!$res) {
                        throw new AppException('更新商品描述失败');
                    }
                }
            }
            Db::commit();
        } catch (\Exception $exd) {
            Db::rollback();
            setErrLog($exd);
            return false;
        }
        return true;
    }

    public function diffData($inputArray, $dbArray)
    {
        // 转换数组为值出现的次数
        $inputCounts = array_count_values($inputArray);
        $dbCounts = array_count_values($dbArray);

        // 计算要删除的元素
        $toDelete = [];
        foreach ($dbCounts as $key => $count) {
            if (!isset($inputCounts[$key]) || $inputCounts[$key] < $count) {
                $toDelete[$key] = $count - (isset($inputCounts[$key]) ? $inputCounts[$key] : 0);
            }
        }

        // 计算要新增的元素
        $toAdd = [];
        foreach ($inputCounts as $key => $count) {
            if (!isset($dbCounts[$key]) || $dbCounts[$key] < $count) {
                $toAdd[$key] = $count - (isset($dbCounts[$key]) ? $dbCounts[$key] : 0);
            }
        }
        return ['delete' => $toDelete, 'add' => $toAdd];
    }
}