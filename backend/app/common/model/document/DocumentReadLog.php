<?php

namespace app\common\model\document;

use app\common\model\BaseModel;

/**
 * document_read_log 文档已读记录表
 * @property integer $id (主键)
 * @property integer $uid 用户ID
 * @property integer $document_type 文档类型【1=分销协议、2=分销公示规则、3=入驻承诺书】
 * @property integer $status 状态【1=已读已同意】
 * @property integer $create_time 首次已读时间
 * @property integer $update_time 最近更新时间
 */
class DocumentReadLog extends BaseModel
{
    protected $connection = 'mysql';
    protected $table = 'document_read_log';
    protected $pk = 'id';

    /** 分销协议 */
    const TYPE_AGREEMENT = 1;
    /** 分销公示规则 */
    const TYPE_RULES = 2;
    /** 入驻承诺书 */
    const TYPE_COMMITMENT = 3;
    /** 分销承诺书 */
    const TYPE_DISTRIBUTION_COMMITMENT = 4;

    /** 文档类型映射 */
    const TYPE_MAP = [
        self::TYPE_AGREEMENT                => '分销协议',
        self::TYPE_RULES                    => '分销公示规则',
        self::TYPE_COMMITMENT               => '入驻承诺书',
        self::TYPE_DISTRIBUTION_COMMITMENT  => '分销承诺书',
    ];
}
