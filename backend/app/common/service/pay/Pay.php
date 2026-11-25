<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2023/12/12
 * Time: 10:11
 */

namespace app\common\service\pay;


class Pay extends PayDriver
{
    protected $namespace = 'app\\common\\service\\pay\\storage\\';

    /**
     * 默认驱动
     * @return mixed
     */
    protected function getDefaultDriver()
    {

    }
}