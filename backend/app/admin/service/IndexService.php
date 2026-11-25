<?php


namespace app\admin\service;

class IndexService
{
    /**
     * 管理员信息
     * @var array
     */
    protected $adminInfo;

    public function __construct($adminInfo)
    {
        $this->adminInfo = $adminInfo;
        return $this;
    }
}