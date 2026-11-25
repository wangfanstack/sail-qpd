<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/11
 * Time: 12:13
 */

namespace app\admin\validate\mall;

use app\common\basic\BaseValidate;

class Goods extends BaseValidate
{
    protected $rule = [
        'name|商品名称' => 'require',
        'image|商品主图' => 'require',
        'category|商品分类' => 'require|array|min:1',
        'brand|商品品牌' => 'require|integer',
        'postage_type|邮费方式' => 'integer',
        'vir_sale|虚拟销量' => 'integer',
        'sort|排序' => 'integer',
        'status|状态' => 'in:on,0',
        'is_attribute|规格类型' => 'integer|in:0,1',
        'price|销售价' => 'float|requireIf:is_attribute,0',
        'market_price|市场价' => 'float',
        'cost_price|成本价' => 'float',
        'store|库存' => 'integer',
        'skus|规格' => 'requireIf:is_attribute,1',
    ];
    protected $scene = [
        'add' => [
            'name',
            'category',
            'brand',
            'postage_type',
            'vir_sale',
            'sort',
            'status',
            'is_attribute',
            'price',
            'market_price',
            'cost_price',
            'store',
            'skus'
        ],
        'save' => [
            'name',
            'category',
            'brand',
            'postage_type',
            'vir_sale',
            'sort',
            'status',
            'is_attribute',
            'price',
            'market_price',
            'cost_price',
            'store',
            'skus'
        ],
    ];
}