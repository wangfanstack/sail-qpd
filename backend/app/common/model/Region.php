<?php

namespace app\common\model;

use app\common\model\BaseModel;
use support\Log;

/**
 * region 省市县表
 * @property integer $id (主键)
 * @property string $area_code 地区编码(后0000表示省，后00表示城市，其它为县区)
 * @property string $area_name 地区名称
 * @property string $zip_code 邮编码
 * @property integer $status 是否启用【0关闭、1开启】
 * @property integer $is_close 开启注册代理(0开启、1关闭)
 * @property integer $is_daili 是否已入驻正式代理(0未入驻、1已入驻)【只针对省/市/县级别】
 * @property integer $dai_uid 管辖代理uid【只有省/市/县级，每个地区只有一个用户】
 * @property string $belong_uid 社区代理uid【多个uid用逗号隔开】
 * @property integer $create_time 创建时间
 * @property integer $update_time 更新时间
 * @property integer $del_time
 */
class Region extends BaseModel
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
    protected $table = 'region';

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected $pk = 'id';

    /**
     * 省市县名称拼接时去除相邻重复项
     *
     * 直辖市（北京/天津/上海/重庆）的省级记录与市级记录同名，
     * getAreaName() 会同时返回「北京市」「北京市」，直接 implode 会拼成
     * 「北京市北京市东城区」，故拼接前先做相邻去重。
     *
     * @param array $names 按 area_code 升序排列的名称数组
     * @return array
     */
    protected function uniqueAdjacentNames(array $names): array
    {
        $result = [];
        foreach ($names as $name) {
            $name = (string)$name;
            // 跳过空名称，避免拼出空白段
            if ($name === '') {
                continue;
            }
            // 仅去除相邻重复，不影响「吉林省吉林市」这类非相邻同名
            if ($result && end($result) === $name) {
                continue;
            }
            $result[] = $name;
        }
        return $result;
    }

}
