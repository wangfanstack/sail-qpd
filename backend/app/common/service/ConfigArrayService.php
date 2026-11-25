<?php


namespace app\common\service;

use app\common\model\system\SystemConfigArray;
use support\exception\BusinessException;

class ConfigArrayService
{
    protected string $lang;
    protected bool $is_arr = false; //单个值是否返回数组

    public function __construct($_lang = 'zh-cn')
    {
        $this->lang = $_lang;
    }

    public function isArr(bool $_is_arr = false)
    {
        $this->is_arr = $_is_arr;
        return $this;
    }

    /**
     * 获取单个数组参数
     * @param $_keyName /参数名
     * @param bool $isDesc /是否按键名倒序(ture是)
     * @return mixed
     * @throws BusinessException
     */
    public function getParam($_keyName, $isDesc = false)
    {
        $model = new SystemConfigArray();
        if (empty($this->lang) || $this->lang == 'zh-cn') { //不需关联查询
            $value = $model->where('field', $_keyName)->value('value');
        } else {
            $value = $model->alias('a')->where('a.field', $_keyName)
                ->join(['system_config_array_lng' => 'l'], 'l.type_id=a.id and l.lang = "' . $this->lang . '"')
                ->value('l.value');
        }
        if ($value) {
            $result = json_decode($value, true);
            if ($isDesc) {
                krsort($result);
            }
            foreach ($result as $k=>$v){
                if (strpos($v, '|') !== false) {
                    $values = explode('|', $v);
                    if($this->is_arr){
                        $result[$k] = $values;
                    }else {
                        $result[$k] = $values[0];
                    }
                }
            }
        } else {
            throw new BusinessException('参数不存在');
        }
        return $result;
    }

    /**
     * 获取多个数组参数
     * @param array|string $_keyNameArr /数组['aaa','bbb']或字符串'aaa,bbb'
     * @return array
     * @throws BusinessException
     */
    public function getParams(array|string $_keyNameArr)
    {
        if (!is_array($_keyNameArr)) {
            $_keyNameArr = explode(',', $_keyNameArr);
        }
        $model = new SystemConfigArray();
        if (empty($this->lang) || $this->lang == 'zh-cn') { //不需关联查询
            $valueArr = $model->where('field', 'in', $_keyNameArr)->column('value', 'field');
        } else {
            $valueArr = $model->alias('a')->where('a.field', 'in', $_keyNameArr)
                ->join(['system_config_array_lng' => 'l'], 'l.type_id=a.id and l.lang = "' . $this->lang . '"')
                ->column('l.value', 'a.field');
        }
        if ($valueArr) {
            $newArr = [];
            foreach ($valueArr as $key => $item) {
                $result = json_decode($item, true);
                foreach ($result as $k=>$v){
                    if (strpos($v, '|') !== false) {
                        $values = explode('|', $v);
                        if($this->is_arr){
                            $result[$k] = $values;
                        }else {
                            $result[$k] = $values[0];
                        }
                    }
                }
                $newArr[$key] = $result;
            }
            return $newArr;
        } else {
            throw new BusinessException('参数不存在');
        }
    }
}