<?php

namespace app\common\model\user;

use app\common\model\BaseModel;

/**
 * user_agent 服务商表
 * @property integer $id (主键)
 * @property integer $uid 用户ID
 * @property string $username 用户编号
 * @property string $mobile 联系人电话
 * @property string $name 联系人
 * @property string $service_name 服务中心名称
 * @property string $address 详细地址
 * @property string $area_code 区域编码(南宁市编码)
 * @property string $area_name 地区名称
 * @property integer $active 是否已审核(-1撤销、-2审核不通过、0未审核、1已审核通过)
 * @property string $active_time 审核时间
 * @property string $about 说明
 * @property integer $create_time 提交时时
 * @property integer $update_time 更新时间
 * @property integer $del_time
 */
class UserAgent extends BaseModel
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
    protected $table = 'user_agent';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';
    
    protected $createTime = 'create_time';
    
    protected $updateTime = 'update_time';
    
    protected $deleteTime = 'del_time';

    public function getQrcodeAttr($value)
    {
        return getFilesAttr($value);
    }

    /**
     * @return array
     */
    public function getHasAreaList()
    {
        $where[] = ['active', '>=', 0];
        //$where[] = ['level', '=', 2];
        $areaArr = $this->where($where)->column('area_code');
        return $areaArr;
    }

    /**
     * @param $uid
     * @return bool
     */
    public function isHasAgent($uid)
    {
        $where[] = ['active', '>=', 0];
        $where[] = ['uid', '=', $uid];
        $count = $this->where($where)->count();
        return $count > 0;
    }
}
