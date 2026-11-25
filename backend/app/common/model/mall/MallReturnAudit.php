<?php

namespace app\common\model\mall;

use app\common\model\BaseModel;

/**
 * mall_return_audit 退货审核记录表
 * @property integer $id (主键)
 * @property integer $return_id 退货申请ID
 * @property integer $admin_id 审核管理员ID
 * @property string $admin_name 审核管理员姓名
 * @property integer $action 操作类型（1审核通过 2审核拒绝 3确认收货 4退款完成）
 * @property string $remark 备注
 * @property integer $create_time 创建时间
 */
class MallReturnAudit extends BaseModel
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
    protected $table = 'mall_return_audit';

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
