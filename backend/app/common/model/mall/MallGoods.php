<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_goods 商品基础信息表
 * @property integer $id (主键)
 * @property integer $shop_id 店铺ID
 * @property string $name 商品名称
 * @property integer $type 商品类型【0=普通商品、1=虚拟商品】
 * @property integer $is_gift 礼包独立标识【0非礼包、1礼包(可关联普通/虚拟子商品)】
 * @property integer $type_id 模型ID（对应goods_type）的ID
 * @property integer $brand_id 品牌ID【关联brand表ID】
 * @property string $image 列表图片
 * @property string $share_image 分享图片
 * @property integer $sale 总销量
 * @property integer $vir_sale 虚拟销量
 * @property integer $sort 默认综合排序
 * @property string $score 评分【根据评价所得平均分】0-5 支持小数点后1位
 * @property string $ship_area 发货地区【留空取后台设置的默认地区】
 * @property integer $postage_type 邮费方式【0免邮费、1按运费模板收取、2到付】
 * @property integer $postage_id 运费模式ID【关联shop_postage表ID】
 * @property mixed $dis_site 展示位置【精品、热销等，多位置json保存，配置值dis_site_type】
 * @property string $is_recycle 回收状态【0=未回收、1=已回收】
 * @property integer $status 上架状态【0=下架、1=上架】
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 * @property integer $del_time
 */
class MallGoods extends BaseModel
{
    /**
     * The connection name for the model.
     * @var string|null
     */
    protected $connection = 'mysql';

    /**
     * The table associated with the model.
     * @var string
     */
    protected $table = 'mall_goods';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';

}
