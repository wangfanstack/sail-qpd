<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/9
 * Time: 17:02
 */

namespace app\admin\service\mall;

use app\admin\model\mall\MallGoods;
use app\admin\model\mall\MallGoodsDescription;
use app\admin\service\BaseService;
use app\admin\service\mall\goods\GoodsDescEntity;
use app\admin\service\mall\goods\GoodsEntity;
use app\admin\service\mall\goods\GoodsSkuEntity;
use app\admin\service\mall\goods\ProductModelService;
use app\admin\traits\CurdService;

class GoodsService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new MallGoods();
    }

    public function getListConfig()
    {
        $tab = [
            ['title' => '全部', 'type' => 'all'],
            ['title' => '出售中', 'type' => 'sale'],
            ['title' => '仓库中', 'type' => 'store'],
            ['title' => '回收站', 'type' => 'recovery'],
        ];
        return compact('tab');
    }

    public function getList($tab, $data)
    {
        $this->model->relationSearch = true;

        // 分类名称查询参数需要先提取出来，避免被 buildTableParames 处理
        $categoryName = null;
        if(isset($data['filter'])) {
            $filters = json_decode($data['filter'], true);
            $categoryName = $filters['category_name'] ?? '';
            if($categoryName){
                unset($filters['category_name']);
                $data['filter'] = json_encode($filters);
            }
        }
        $extWhere = [];
        // 礼包筛选（is_gift=1 仅看礼包 / is_gift=0 仅看非礼包）
        if (isset($data['is_gift']) && $data['is_gift'] !== '' && $data['is_gift'] !== null) {
            $extWhere[] = ['mall_goods.is_gift', '=', ((int)$data['is_gift'] === 1 ? 1 : 0)];
        }
        switch ($tab) {
            case 'sale':
                $extWhere[] = ['status', '=', 1];
                break;
            case 'store':
                $extWhere[] = ['status', '=', 0];
                break;
            case 'recovery':
                $extWhere[] = ['is_recycle', '=', 1];
                break;
            default:
        }

        list($page, $limit, $where) = $this->model->buildTableParames($data);

        $listModel = $this->model->with(['categorys' => function ($query) {
            //$query->field('id,name');
        }])
            ->withJoin(['desc' => ['tag', 'subtitle']])
            ->order($this->model->sort)
            ->where($where);

        if ($extWhere) {
            $listModel->where($extWhere);
        }

        // 分类名称模糊查询
        if (!empty($categoryName)) {
            // 查询分类名称匹配的分类ID
            $categoryIds = \app\admin\model\mall\MallCategory::where('name', 'like', "%{$categoryName}%")->whereNull('del_time')->column('id');
            if (!empty($categoryIds)) {
                // 查询关联的商品ID
                $goodsIds = \think\facade\Db::name('mall_category_goods')
                    ->whereIn('category_id', $categoryIds)
                    ->whereNull('del_time')
                    ->column('goods_id');
                if (!empty($goodsIds)) {
                    $listModel->whereIn('mall_goods.id', array_unique($goodsIds));
                } else {
                    $listModel->whereIn('mall_goods.id', [0]); // 无匹配结果
                }
            } else {
                $listModel->whereIn('mall_goods.id', [0]); // 无匹配结果
            }
        }

        if ($this->isPage === true && $limit > 0) {
            $result = $listModel->paginate($limit);
        } else {
            $result = $listModel->select();
        }

        $pageConfig = $this->getPageConfig();

        $goodsTypeArr = arrConfig()->getParam('goods_type');
        $result->each(function ($item) use ($pageConfig, $goodsTypeArr) {
            /** @var MallGoodsDescription $tagModel */
            /** @var MallGoods $item */
            $desc = $item->desc;
            $desc->tags = array_filter(explode(',', (string)($desc->tag ?? '')));
            $item->desc = $desc;
            $item['skus'] = $item->sku()->field('sum(store) as total_stock, min(price) as min_price, max(price) as max_price,pv')->find();

            // 礼包独立标识优先展示（is_gift=1 显示「礼包」，配置已收敛 {0,1}）
            $item['goods_type_name'] = (int)($item['is_gift'] ?? 0) === 1
                ? '礼包'
                : ($goodsTypeArr[$item['type']] ?? '');
            $item['show_position_name'] = [];
            if ($item['dis_site']) {
                $t = [];
                foreach ($item['dis_site'] as $v) {
                    $t[] = $pageConfig['showPosition'][$v];
                }
                $item['show_position_name'] = $t;
            }
        });
        return res()->success($result);
    }

    public function getPageConfig()
    {
        $tab = [
            ['title' => '基础'],
            ['title' => '库存规格'],
//            ['title' => '标题简介'],
            ['title' => '详情'],
            ['title' => '轮播图'],
        ];

        $showPosition = arrConfig()->getParam('dis_site_type');
        $goodsType = arrConfig()->getParam('goods_type');
        return compact('tab', 'showPosition', 'goodsType');
    }

    /**
     * 礼包子项商品搜索（选择弹窗数据源）
     * 仅返回上架、未删除、type∈{0,1}、is_gift=0 的商品（可排除当前编辑商品）；
     * 返回 sku_list 供多规格商品选择指定规格；limit 上限强制 10。
     * @param string $keyword 商品名称（模糊）
     * @param int $limit 上限10
     * @param int $excludeId 排除的商品ID（当前编辑商品自身）
     * @return CHttpResponse
     */
    public function searchJson(string $keyword = '', int $limit = 10, int $excludeId = 0)
    {
        $limit = min(10, max(1, $limit));
        $query = \app\common\model\mall\MallGoods::alias('g')
            //->where('g.status', 1)
            ->where('g.is_gift', 0)
            ->whereIn('g.type', [0, 1])
            ->whereNull('g.del_time');
        if ($excludeId > 0) {
            $query->where('g.id', '<>', $excludeId);
        }
        $keyword = trim($keyword);
        if ($keyword !== '') {
            $query->where('g.name', 'like', '%' . $keyword . '%');
        }
        $list = $query->field('g.id,g.name,g.image,g.type')
            ->order('g.id', 'desc')
            ->limit($limit)
            ->select();
        $list = $list ? $list->toArray() : [];
        // 批量取 SKU（多规格选择指定规格；单规格自动带唯一 SKU）
        $goodsIds = array_column($list, 'id');
        $skuMap = [];
        if (!empty($goodsIds)) {
            $skus = \app\common\model\mall\MallGoodsSku::whereIn('goods_id', $goodsIds)
                ->whereNull('del_time')
                ->field('id,goods_id,key_name,price,store')
                ->select();
            foreach (($skus ? $skus->toArray() : []) as $sku) {
                $skuMap[(int)$sku['goods_id']][] = [
                    'id' => (int)$sku['id'],
                    'key_name' => (string)($sku['key_name'] ?? ''),
                    'price' => (float)($sku['price'] ?? 0),
                    'store' => (int)($sku['store'] ?? 0),
                ];
            }
        }
        foreach ($list as $k => $row) {
            $skuList = $skuMap[(int)$row['id']] ?? [];
            $prices = array_column($skuList, 'price');
            $stores = array_column($skuList, 'store');
            $list[$k] = [
                'id' => (int)$row['id'],
                'name' => (string)$row['name'],
                'image' => getFilesAttr($row['image'] ?? ''),
                'type' => (int)$row['type'],
                'type_name' => (int)$row['type'] === 1 ? '虚拟' : '普通',
                'price' => $prices ? min($prices) : 0,
                'store' => $stores ? array_sum($stores) : 0,
                'is_multi_spec' => count($skuList) > 1 ? 1 : 0,
                'sku_list' => $skuList,
            ];
        }
        return res()->success($list);
    }

    /**
     * 礼包组合维护（决策7）：保存礼包标识与组合子项（事务，先删后插）
     * 约束：子项仅允许普通(type=0)/虚拟(type=1)，禁止嵌套礼包(is_gift=1)；
     * 支持绑定指定规格 sku_id（须归属该商品）、按传入顺序写 sort、同商品同规格去重；
     * is_gift=1 且未传子项时兜底自挂自身为普通子项（历史单商品礼包交付形态）。
     * @param array $data id / is_gift / combo_items[[goods_id,sku_id,quantity]]
     * @param array $operator
     * @return CHttpResponse
     */
    public function saveCombo(array $data, $operator)
    {
        $id = (int)($data['id'] ?? 0);
        if ($id <= 0) {
            return res()->fail('参数有误');
        }
        $goods = \app\common\model\mall\MallGoods::where('id', $id)->whereNull('del_time')->find();
        if (empty($goods)) {
            return res()->fail('商品不存在');
        }
        $isGift = (int)($data['is_gift'] ?? 0) === 1 ? 1 : 0;
        $items = [];
        if ($isGift) {
            $comboItems = is_array($data['combo_items'] ?? null) ? $data['combo_items'] : [];
            $seen = [];
            foreach ($comboItems as $item) {
                $goodsId = (int)($item['goods_id'] ?? 0);
                if ($goodsId <= 0) {
                    continue;
                }
                if ($goodsId == $id) {
                    return res()->fail('组合子项不允许选择礼包自身（禁止嵌套）');
                }
                $sub = \app\common\model\mall\MallGoods::where('id', $goodsId)->whereNull('del_time')->find();
                if (empty($sub)) {
                    return res()->fail("子商品不存在：{$goodsId}");
                }
                if ((int)$sub['is_gift'] === 1) {
                    return res()->fail('组合子项不允许为礼包（禁止嵌套）');
                }
                if (!in_array((int)$sub['type'], [0, 1], true)) {
                    return res()->fail('组合子项仅允许普通商品或虚拟商品');
                }
                // 指定规格校验：sku 必须归属该商品
                $skuId = (int)($item['sku_id'] ?? 0);
                if ($skuId > 0) {
                    $skuExists = \app\common\model\mall\MallGoodsSku::where('id', $skuId)
                        ->where('goods_id', $goodsId)
                        ->whereNull('del_time')
                        ->count();
                    if ((int)$skuExists === 0) {
                        return res()->fail("规格不存在或不属于该商品：{$goodsId}-{$skuId}");
                    }
                }
                // 同商品同规格去重（保留首次）
                $dupKey = $goodsId . '_' . $skuId;
                if (isset($seen[$dupKey])) {
                    continue;
                }
                $seen[$dupKey] = 1;
                $items[] = [
                    'goods_id' => $goodsId,
                    'sku_id' => $skuId,
                    'goods_type' => (int)$sub['type'],
                    'quantity' => max(1, (int)($item['quantity'] ?? 1)),
                ];
            }
            if (empty($items)) {
                // 未配置子项：历史单商品礼包兜底自挂为普通子项（决策7）
                $items[] = ['goods_id' => $id, 'sku_id' => 0, 'goods_type' => 0, 'quantity' => 1];
            }
        }
        $comboModel = new \app\common\model\mall\MallGoodsCombo();
        \think\facade\Db::startTrans();
        try {
            $goods->save(['is_gift' => $isGift]);
            // 先删后插：无论开启/关闭礼包都先软删旧组合行，避免取消礼包后残留孤儿配置
            $comboModel->where('combo_id', $id)->whereNull('del_time')->save(['del_time' => msectime()]);
            if ($isGift) {
                foreach ($items as $idx => $item) {
                    $comboModel->insertAuto([
                        'combo_id' => $id,
                        'goods_id' => $item['goods_id'],
                        'sku_id' => (int)$item['sku_id'],
                        'goods_type' => $item['goods_type'],
                        'quantity' => $item['quantity'],
                        'sort' => $idx, // 按传入顺序落库（前台 combo_list 按 sort 排序）
                        'shop_id' => (int)($goods['shop_id'] ?? 1),
                    ]);
                }
            }
            \think\facade\Db::commit();
        } catch (\Exception $ex) {
            \think\facade\Db::rollback();
            setErrLog($ex);
            return res()->fail('保存失败');
        }
        return res()->success(null, '保存成功');
    }

    /**
     * 礼包组合配置回显（编辑页「礼包组合维护」区块）
     * 返回行含图片/类型名/规格/价格（绑定规格价优先，回退商品最低SKU价），与选择器字段对齐
     * @param int $id
     * @return CHttpResponse
     */
    public function getCombo(int $id)
    {
        $goods = \app\common\model\mall\MallGoods::where('id', $id)->whereNull('del_time')->find();
        if (empty($goods)) {
            return res()->fail('商品不存在');
        }
        $rows = (new \app\common\model\mall\MallGoodsCombo())->alias('gc')
            ->join(['mall_goods' => 'g'], 'gc.goods_id = g.id', 'left')
            ->join(['mall_goods_sku' => 'gs'], 'gc.sku_id = gs.id and gs.del_time is null', 'left')
            ->where('gc.combo_id', $id)
            ->whereNull('gc.del_time')
            ->field('gc.id,gc.goods_id,gc.sku_id,gc.goods_type,gc.quantity,gc.sort,g.name as goods_name,g.image,g.type,
                ifnull(gs.key_name,"") as key_name,ifnull(gs.price,0) as sku_price')
            ->order('gc.sort', 'asc')
            ->order('gc.id', 'asc')
            ->select();
        $rows = $rows ? $rows->toArray() : [];
        // 商品维度最低价兜底（未绑定规格的子项）
        $goodsIds = array_values(array_unique(array_column($rows, 'goods_id')));
        $minPriceMap = [];
        if (!empty($goodsIds)) {
            $minRows = \app\common\model\mall\MallGoodsSku::whereIn('goods_id', $goodsIds)
                ->whereNull('del_time')
                ->field('goods_id, min(price) as min_price')
                ->group('goods_id')
                ->select();
            foreach (($minRows ? $minRows->toArray() : []) as $mr) {
                $minPriceMap[(int)$mr['goods_id']] = (float)$mr['min_price'];
            }
        }
        foreach ($rows as $k => $row) {
            $rows[$k]['image'] = getFilesAttr($row['image'] ?? '');
            $rows[$k]['type_name'] = (int)$row['goods_type'] === 1 ? '虚拟' : '普通';
            $skuPrice = (float)$row['sku_price'];
            $rows[$k]['price'] = $skuPrice > 0 ? $skuPrice : (float)($minPriceMap[(int)$row['goods_id']] ?? 0);
            unset($rows[$k]['sku_price']);
        }
        return res()->success([
            'id' => $id,
            'is_gift' => (int)$goods['is_gift'],
            'combo_items' => $rows,
        ]);
    }

    /**
     * 已上架商品「转为组合礼包」（决策7）：批量置 is_gift=1，
     * 未配置子项时按现有兜底自挂本商品为普通子项（后续可在编辑页组合维护中调整）。
     * @param int|array $ids 商品ID（单ID或数组）
     * @param array $operator
     * @return CHttpResponse
     */
    public function convertCombo($ids, $operator)
    {
        $idArr = is_array($ids) ? array_map('intval', $ids) : [(int)$ids];
        $idArr = array_values(array_filter($idArr, function ($v) { return $v > 0; }));
        if (empty($idArr)) {
            return res()->fail('参数有误');
        }
        $ok = 0;
        $fail = [];
        foreach ($idArr as $id) {
            $goods = \app\common\model\mall\MallGoods::where('id', $id)->whereNull('del_time')->find();
            if (empty($goods)) {
                $fail[] = $id . ':商品不存在';
                continue;
            }
            if (!in_array((int)$goods['type'], [0, 1], true)) {
                $fail[] = $id . ':仅普通/虚拟商品可转为礼包';
                continue;
            }
            $res = $this->saveCombo(['id' => $id, 'is_gift' => 1, 'combo_items' => []], $operator);
            if ($res->isFail()) {
                $fail[] = $id . ':' . ($res->getMsg() ?: '失败');
                continue;
            }
            $ok++;
        }
        if ($ok === 0) {
            return res()->fail(implode('；', $fail) ?: '转换失败');
        }
        return res()->success(['ok' => $ok, 'fail' => $fail], "已转换 {$ok} 个商品为礼包");
    }

    public function getInfo($id)
    {
        $info = $this->model->with(['desc', 'categorys' => function ($query) {
            //$query->field('id,name');
        }])->find($id);
        if (empty($info)) {
            return res()->fail('数据不存在');
        }
        $urlArr = $info->file->where('type', 0)->order('sort', 'asc')->order('create_time', 'asc')->column('url');
        $path = '';
        $url = '';
        foreach ($urlArr as $item) {
            $path .= $item['path'] . '|';
            $url .= $item['url'] . '|';
        }
        $images['path'] = rtrim($path, '|');
        $images['url'] = rtrim($url, '|');
        $info->images = $images;
        $info->categorysId = implode(',', $info->categorys->column('id'));
        // 礼包组合子项回显（编辑页「礼包组合维护」区块）
        $comboRows = (new \app\common\model\mall\MallGoodsCombo())
            ->where('combo_id', (int)$info['id'])
            ->whereNull('del_time')
            ->field('goods_id,quantity')
            ->select();
        $info->combo_items = $comboRows ? $comboRows->toArray() : [];
        $info->is_gift = (int)($info['is_gift'] ?? 0);
        return res()->success(compact('info'));
    }

    public function add($data, $operator)
    {
        $imagesString = $data['images'] ?? '';
        $images = [];
        if ($imagesString) {
            $images = explode('|', $imagesString);
        }
        $goodsEntity = new GoodsEntity();
        $goodsEntity->setName($data['name'])
            ->setType($data['type'])
            ->setIsGift((int)($data['is_gift'] ?? 0)) // 礼包独立标识（新增即可设为礼包，子项稍后在编辑页配置）
            ->setCategory($data['category'])
            ->setModelType(intval($data['product_type']))
            ->setBrandId($data['brand'])
            ->setImage($data['image'])
            ->setImages($images)
            ->setShareImage($data['share_image'])
            ->setVirSale($data['vir_sale'])
            ->setShipArea($data['ship_area'])
            ->setPostageType($data['postage_type'])
            ->setPostageId($data['postage_id'])
            ->setDisSite(array_keys($data['dis_site']))
//            ->setScore($data['score'])
            ->setSort($data['sort'])
            ->setStatus($this->model->setStatusAttr($data['status']));
        $product = new ProductModelService($goodsEntity);
        $product->operator($operator['id'], $operator['name']);

        if ($data['is_attribute'] == 0) {
            $sku = new GoodsSkuEntity();
            $sku->setPrice($data['price'])
                ->setMarketPrice($data['market_price'])
                ->setCostPrice($data['cost_price'])
                ->setImage($data['image'])
                ->setStock(intval($data['store-action']))
                ->setPv(floatval($data['pv']));
            $product->setSkuEntity($sku);
        } else {
            foreach ($data['skus'] as $key => $item) {
                $sku = new GoodsSkuEntity();
                $sku->setPrice($item['price'])
                    ->setMarketPrice($item['market_price'])
                    ->setCostPrice($item['cost_price'])
                    ->setImage($item['image'])
                    ->setStock(intval($item['store-action']))
                    ->setPv(floatval($item['pv']))
                    ->setKey($key);
                $product->setSkuEntity($sku);
            }
        }

        $descEntity = new GoodsDescEntity();
        $descEntity->setSubtitle($data['subtitle'])
            ->setTag($data['tag'])
            ->setRetitle($data['retitle'])
            ->setReSubtitle($data['re_subtitle'])
            ->setIntro($data['intro'])
            ->setDetails($data['details']);
        $product->setDescEntity($descEntity);

        try {
            $res = $product->create();
            if (!$res) {
                return res()->fail('添加失败');
            }
            return res()->success(null, '添加成功');
        } catch (\Exception $exception) {
            setErrLog($exception);
            return res()->fail('添加失败');
        }
    }

    public function save($data, $operator)
    {
        $imagesString = $data['images'] ?? '';
        $images = [];
        if ($imagesString) {
            $images = explode('|', $imagesString);
        }
        $goodsEntity = new GoodsEntity();
        $goodsEntity->setId($data['id'])
            ->setName($data['name'])
            ->setType($data['type'])
            ->setCategory($data['category'])
            ->setModelType(intval($data['product_type']))
            ->setBrandId($data['brand'])
            ->setImage($data['image'])
            ->setImages($images)
            ->setShareImage($data['share_image'])
            ->setVirSale($data['vir_sale'])
            ->setShipArea($data['ship_area'])
            ->setPostageType($data['postage_type'])
            ->setPostageId($data['postage_id'])
            ->setDisSite(array_keys($data['dis_site']))
//            ->setScore($data['score'])
            ->setSort($data['sort'])
            ->setStatus($this->model->setStatusAttr($data['status']));
        // 礼包标识：仅当表单显式提交时更新（编辑页组合维护走 saveCombo，不在此处覆盖）
        if (array_key_exists('is_gift', $data)) {
            $goodsEntity->setIsGift((int)$data['is_gift']);
        }
        $product = new ProductModelService($goodsEntity);
        $product->operator($operator['id'], $operator['name']);

        if ($data['is_attribute'] == 0) {
            $sku = new GoodsSkuEntity();
            $sku->setPrice($data['price'])
                ->setMarketPrice($data['market_price'])
                ->setCostPrice($data['cost_price'])
                ->setImage($data['image'])
                ->setStockAction(intval($data['store-action']))
                ->setPv(floatval($data['pv']));
            $product->setSkuEntity($sku);
        } else {
//            setErrLog(json_encode($data['skus']));
            foreach ($data['skus'] as $key => $item) {
                $sku = new GoodsSkuEntity();
                $sku->setPrice($item['price'])
                    ->setMarketPrice($item['market_price'])
                    ->setCostPrice($item['cost_price'])
                    ->setImage($item['image'])
                    ->setStockAction(intval($item['store-action']))
                    ->setPv(floatval($item['pv']))
                    ->setKey($key);
                $product->setSkuEntity($sku);
            }
        }

        $descEntity = new GoodsDescEntity();
        $descEntity->setSubtitle($data['subtitle'])
            ->setTag($data['tag'])
            ->setRetitle($data['retitle'])
            ->setReSubtitle($data['re_subtitle'])
            ->setIntro($data['intro'])
            ->setDetails($data['details']);
        $product->setDescEntity($descEntity);
        try {
            $res = $product->save();
            if (!$res) {
                return res()->fail('保存失败');
            }
            return res()->success(null, '保存成功');
        } catch (\Exception $exception) {
            setErrLog($exception);
            return res()->fail('保存失败');
        }
    }

    /**
     * 批量添加虚拟销量
     * @param array $ids 商品id数组（空表示全部商品）
     * @param int $min 最小销量
     * @param int $max 最大销量
     * @param int|null $adminId 操作管理员id
     * @return int 影响的商品数量
     */
    public function addVirtualSale(array $ids, int $min, int $max, $adminId)
    {
        if ($max < $min) {
            [$min, $max] = [$max, $min];
        }
        if (!empty($ids)) {
            $list = $this->model->whereIn('id', $ids)->field('id,name')->select()->toArray();
        } else {
            $list = $this->model->field('id,name')->select()->toArray();
        }
        if (empty($list)) {
            return 0;
        }

        $logModel = new \app\common\model\mall\GoodsVirtualSaleLog();
        $now = msectime();

        // 一次性为所有目标商品生成随机增量（洗牌池按需补充，尽量彼此不同、避免连续重复）
        // 区间过大时改用 random_int，避免 range() 生成超大数组导致内存耗尽（Fatal 不可捕获）
        $rangeSize = $max - $min + 1;
        $pool = [];
        $poolIndex = 0;
        $addValues = [];
        foreach ($list as $g) {
            if ($rangeSize > 10000) {
                $addValues[] = random_int($min, $max);
                continue;
            }
            // 池为空或已取完时重新填充（首次 count=0，0>=0 会自动填充）
            if ($poolIndex >= count($pool)) {
                $pool = range($min, $max);
                shuffle($pool);
                $poolIndex = 0;
            }
            $addValues[] = $pool[$poolIndex++];
        }

        $this->model->startTrans();
        try {
            $logs = [];
            foreach ($list as $i => $g) {
                $add = $addValues[$i];
                $this->model->where('id', $g['id'])->inc('vir_sale', $add)->update();
                $logs[] = [
                    'goods_id'    => $g['id'],
                    'goods_name'  => $g['name'] ?? '',
                    'add_sale'    => $add,
                    'admin_id'    => $adminId ?: 0,
                    'create_time' => $now,
                    'update_time' => $now,
                ];
            }
            if ($logs) {
                $logModel->insertAll($logs); // 合并写入，减少一半 SQL 与事务时长
            }
            $this->model->commit();
        } catch (\Exception $e) {
            $this->model->rollback();
            throw $e;
        }
        return count($list);
    }

}