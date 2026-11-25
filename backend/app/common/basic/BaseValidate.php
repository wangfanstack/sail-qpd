<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/21
 * Time: 16:35
 */

namespace app\common\basic;

use taoser\Validate;

class BaseValidate extends Validate
{
    public function __construct()
    {
        parent::__construct();
        $extend = config('validate.extend', []);
        if ($extend) {
            foreach ($extend as $type => $item) {
                if (empty($item)) {
                    continue;
                }
                $this->extend($type, $item['callback'] ?? null, $item['message'] ?? null);
            }
        }
        $typeMsg = config('validate.typeMsg', []);
        if ($typeMsg) {
            foreach ($typeMsg as $type => $msg) {
                $this->setTypeMsg($type, $msg);
            }
        }
    }
}