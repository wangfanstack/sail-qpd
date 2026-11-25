<?php

namespace app\admin\model\finance;


use think\facade\Db;

class FinanceWater extends \app\common\model\finance\FinanceWater
{
    /**
     * 创建流水表
     * @param $nameEN /币英文名
     * @param $nameCN /币中文名(别名)
     * @return bool /true成功、false失败
     */
    public function createTable($nameEN, $nameCN)
    {
        $tableName = 'finance_water_' . $nameEN;
        $sql = "CREATE TABLE " . $tableName . " (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `uid` int(10) NOT NULL COMMENT '用户id',
                `username` varchar(20) NOT NULL COMMENT '用户名',
                `type_code` varchar(50) NOT NULL COMMENT '流水类型【别名】',
                `class` tinyint(1) NOT NULL DEFAULT '0' COMMENT '币型(0余额、1冻结、2锁仓)',
                `is_fee` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否手续费(0否、1是)',
                `amount` decimal(24,10) NOT NULL DEFAULT '0.0000000000' COMMENT '变动数额',
                `balance` decimal(24,10) NOT NULL DEFAULT '0.0000000000' COMMENT '变动后账户余额',
                `from_id` varchar(36) DEFAULT NULL COMMENT '来源id(类似订单id，用于后台追溯)',
                `from_uid` int(10) DEFAULT NULL COMMENT '来源用户id',
                `from_name` varchar(50) DEFAULT NULL COMMENT '来源用户username',
                `about` varchar(255) DEFAULT NULL COMMENT '备注',
                `create_time` bigint(13) DEFAULT NULL COMMENT '创建时间',
                `del_time` bigint(13) DEFAULT NULL COMMENT '删除时间(0未删除)',
                PRIMARY KEY (`id`) USING BTREE,
                KEY `uid` (`uid`) USING BTREE,
                KEY `type_code` (`type_code`) USING BTREE,
                KEY `username` (`username`) USING BTREE,
                KEY `create_time` (`create_time`) USING BTREE,
                KEY `del_time` (`del_time`) USING BTREE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=COMPACT COMMENT='" . $nameCN . "账户流水表';";
        $re = Db::execute($sql);
        return $re >= 0 ? true : false;
    }

}