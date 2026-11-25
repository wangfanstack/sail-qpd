<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_return_express 退货物流表
 * @property integer $id (主键)
 * @property integer $return_id 退货申请ID
 * @property string $express_company 快递公司
 * @property string $express_no 快递单号
 * @property integer $shipping_time 发货时间
 * @property string $remark 备注
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 */
class MallReturnExpress extends BaseModel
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
    protected $table = 'mall_return_express';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
    /**
     * 关联退货申请
     */
    public function returnApply()
    {
        return $this->belongsTo(MallReturnApply::class, 'return_id', 'id');
    }
}
