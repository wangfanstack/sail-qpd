<?php

namespace app\admin\model\pay;

use app\common\model\pay\PayPayment as CPayPayment;

class PayPayment extends CPayPayment
{
    /**
     * 重写图片返回数据结构
     * @param $value
     * @return array
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function getLogoAttr($value)
    {
        return getFilesAttr($value);
    }
    public function getQrcodeAttr($value)
    {
        return getFilesAttr($value);
    }
    public function setStatusAttr($value)
    {
        if (is_numeric($value)) {
            return $value;
        }
        return $value === 'on' ? 1 : 0;
    }

}