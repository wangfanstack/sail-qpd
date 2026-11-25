<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/9
 * Time: 17:02
 */

namespace app\admin\controller\mall;

use app\admin\controller\BaseController;
use app\admin\service\mall\GoodsService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class GoodsController extends BaseController
{
    use CurdController;

    #[Inject]
    protected GoodsService $service;

    public function index()
    {
        if ($this->request->isAjax()) {
            $tab = $this->request->get('tab', 'all');
            $list = $this->service->getList($tab, $this->request->get());
            $this->result($list);
        }
        $config = $this->service->getListConfig();
        $this->assign($config);
        return $this->fetch();
    }


    public function add()
    {
        if ($this->request->isPost()) {
            $data = $this->request->postMore([
                'name', // 商品名称
                ['type', 0], // 商品类型[0普通商品、1虚拟商品]
                ['is_gift', 0], // 礼包独立标识（1=礼包，子项保存后在编辑页配置）
                ['category', 0], // 商品分类
                ['brand', 0], // 商品品牌
                ['dis_site', []], // 展示位置（含新品区、热销区等）
                ['postage_type', 0], // 邮费类型
                ['vir_sale', 0], // 虚拟销量
                ['sort', 50], // 排序
                ['score', 0, 'floatval'], // 排序
                ['status', 0], // 上架状态
                ['image', ''], // 商品主图
                ['share_image', ''], //分享图片
                ['ship_area', ''], // 发货地区
                ['postage_id', 0], // 邮费模板
                'is_attribute', // 单多规格
                'product_type', // 商品模型
                ['price', 0], // 销售价
                ['market_price', 0], // 市场价
                ['cost_price', 0], // 成本价
                ['store', 0], // 库存
                ['store-action', 0], // 增减库存
                ['pv', 0], // pv
                ['skus', []], // 多规格价格库存信息
                ['tag', []], // 标签
                ['subtitle', ''], // 副标题
                ['retitle', ''], // 推荐标题
                ['re_subtitle', ''], // 推荐副标题
                ['intro', ''], // 商品简介
                ['details', ''], // 商品详情
                ['images', '']
            ]);
            if ($data['category']){
                $data['category'] = json_decode($data['category'], true);
            }
            $this->validate($data);
            $result = $this->service->add($data, $this->admin);
            $this->result($result);
        }

        $config = $this->service->getPageConfig();
        $this->assign($config);
        return $this->fetch();
    }

    public function edit()
    {
        $id = $this->request->get('id');
        $result = $this->service->getInfo($id);
        if ($result->isFail()) {
            $this->error($result);
        }
        $this->assign($result->getData());
        $config = $this->service->getPageConfig();
        $this->assign($config);
        return $this->fetch();
    }

    public function save()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore([
            'id', // 商品名称
            'name', // 商品名称
            ['type', 1], // 商品类型
            ['category', 0], // 商品分类
            ['brand', 0], // 商品品牌
            ['dis_site', []], // 展示位置（含新品区、热销区等）
            ['postage_type', 0], // 邮费类型
            ['vir_sale', 0], // 虚拟销量
            ['sort', 50], // 排序
            ['score', 0, 'floatval'], // 排序
            ['status', 0], // 上架状态
            ['image', ''], // 商品主图
            ['share_image', ''], //分享图片
            ['ship_area', ''], // 发货地区
            ['postage_id', 0], // 邮费模板
            'is_attribute', // 单多规格
            'product_type', // 商品模型
            ['price', 0], // 销售价
            ['market_price', 0], // 市场价
            ['cost_price', 0], // 成本价
            ['store', 0], // 库存
            ['store-action', 0], // 增减库存
            ['pv', 0], // pv
            ['skus', []], // 多规格价格库存信息
            ['tag', []], // 标签
            ['subtitle', ''], // 副标题
            ['retitle', ''], // 推荐标题
            ['re_subtitle', ''], // 推荐副标题
            ['intro', ''], // 商品简介
            ['details', ''], // 商品详情
            ['images'],
        ]);
        if ($data['category']){
            $data['category'] = json_decode($data['category'], true);
        }
        $this->validate($data);
        $result = $this->service->save($data, $this->admin);
        $this->result($result);
    }

    /**
     * 已上架商品「转为组合礼包」（POST /admin/mall/goods/convertCombo）
     * 参数：ids（单ID或逗号分隔多ID）
     */
    public function convertCombo()
    {
        $this->checkPostRequest();
        $raw = $this->request->post('ids', '');
        $ids = is_array($raw) ? $raw : explode(',', (string)$raw);
        $this->result($this->service->convertCombo($ids, $this->admin));
    }

    /**
     * 礼包子项商品搜索（GET /admin/mall/goods/searchJson）
     * 参数：keyword（商品名称模糊）、limit（上限10）、exclude_id（排除当前编辑商品）
     */
    public function searchJson()
    {
        $keyword = (string)$this->request->get('keyword', '');
        $limit = (int)$this->request->get('limit', 10);
        $excludeId = (int)$this->request->get('exclude_id', 0);
        $this->result($this->service->searchJson($keyword, $limit, $excludeId));
    }

    /**
     * 礼包组合配置回显（GET /admin/mall/goods/combo?id=）
     */
    public function combo()
    {
        $id = (int)$this->request->get('id', 0);
        $this->result($this->service->getCombo($id));
    }

    /**
     * 礼包组合维护保存（POST /admin/mall/goods/saveCombo）
     * 参数：id / is_gift / combo_items(JSON数组[{goods_id,quantity}])
     */
    public function saveCombo()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore([
            'id',
            ['is_gift', 0],
            ['combo_items', []],
        ]);
        $data['id'] = (int)$data['id'];
        if (is_string($data['combo_items'])) {
            $data['combo_items'] = json_decode($data['combo_items'], true) ?: [];
        }
        $this->result($this->service->saveCombo($data, $this->admin));
    }

    /**
     * 批量添加虚拟销量
     */
    public function addVirtualSale()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore([
            ['ids', ''],
            ['sale_min', 0, 'intval'],
            ['sale_max', 0, 'intval'],
        ]);
        // 约定：ids 为空字符串 = 全部商品；非空但解析不出合法 ID 时必须拒绝，
        // 否则会被 Service 当成「全部商品」静默执行全量写操作
        $ids = [];
        $idsRaw = isset($data['ids']) ? $data['ids'] : '';
        if ($idsRaw !== '' && $idsRaw !== null) {
            $raw = is_array($idsRaw) ? $idsRaw : explode(',', (string)$idsRaw);
            $ids = array_values(array_unique(array_filter(array_map('intval', $raw))));
            if (empty($ids)) {
                $this->result(res()->fail('商品ID参数不合法'));
                return;
            }
        }
        if ($data['sale_min'] <= 0 || $data['sale_max'] <= 0) {
            $this->result(res()->fail('请填写有效的虚拟销量区间'));
            return;
        }
        $count = $this->service->addVirtualSale($ids, $data['sale_min'], $data['sale_max'], $this->adminId);
        $this->result(res()->success(['count' => $count], '成功为 ' . $count . ' 个商品添加虚拟销量'));
    }
}