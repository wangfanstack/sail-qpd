<?php


namespace app\admin\service\system;

use app\admin\model\system\SystemConfigArray;
use app\admin\model\system\SystemConfigArrayLng;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;
use app\common\exceptions\AppException;
use app\common\service\CHttpResponse;
use app\common\service\mall\ActivityTypeService;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\facade\Db;

class ConfigArrayService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new SystemConfigArray();
        $this->model->sort = ['status' => 'desc', 'field' => 'asc'];
    }

    /**
     * 定制信息
     * @param $id
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getInfo($id)
    {
        $info = $this->model->with('lng')->find($id);
        if (empty($info)) {
            return res()->fail('数据不存在');
        }
        $info = $info->toArray();
        $info['is_key'] = 1;
        if (is_array(json_decode($info['value']))) {
            $info['is_key'] = 0;
        }
        $language = arrConfig()->getParam('language', true); //当前启用的多语言

        $newValue = [];
        if (!empty($info['value'])) {
            $lgValue = [];
            foreach ($info['lng'] as $vg) { //格式化多语言数据
                $lValue = json_decode($vg['value'], true);
                $lgValue[$vg['lang']] = $lValue;
            }
            $value = json_decode($info['value'], true); //第一种语言(zh-cn)
            foreach ($value as $key => $item) {
                foreach ($language as $lang => $langValue) {
                    $has = false;
                    if ($lang == 'zh-cn') {
                        $newValue[$key]['zh-cn'] = $item;
                        continue;
                    }
                    foreach ($lgValue as $lk => $lv) {
                        if ($lk == $lang) {
                            foreach ($lv as $ck => $child) {
                                if ($ck == $key) {
                                    $newValue[$key][$lang] = $child;
                                    $has = true;
                                    break;
                                }
                            }
                        }
                        if ($has) {
                            break;
                        }
                    }
                    if (!$has) { //没有，附空值
                        $newValue[$key][$lang] = '';
                    }
                }
            }
        }
        $info['value'] = $newValue;
        return res()->success(compact('info'));
    }

    /**
     * 定制添加
     * @param $data
     * @return CHttpResponse
     */
    public function add($data)
    {
        $is_lang = $data['is_lang'];
        $is_key = $data['is_key'];
        $value = $data['value'];
        $has = $this->model->where('field', $data['field'])->count();
        if ($has > 0) {
            return res()->fail('字段名 ' . $data['field'] . ' 已存在');
        }
        if ($is_lang) { //启用多语言的数据处理
            $language = arrConfig()->getParam('language', true); //当前启用的多语言
            $lang_arr = [];
            foreach ($language as $v => $vValue) {
                $arr = [];
                foreach ($value as $item) {
                    if (empty($item['key']) && !is_numeric($item['key']) && empty($item[$v]['value']) && !is_numeric($item[$v]['value'])) {
                        continue;
                    }
                    if ($is_key == 1) {
                        if (empty($item['key']) && !is_numeric($item['key'])) {
                            return res()->fail('请输入字段值为' . $item[$v]['value'] . '的键');
                        }
                        if (empty($item[$v]['value']) && !is_numeric($item[$v]['value'])) {
                            return res()->fail('请输入字段键为' . $item['key'] . '对应语言[' . $v . ']的值');
                        }
                        if (array_key_exists($item['key'], $arr)) {
                            return res()->fail('不能存在两个相同的键 ' . $item['key']);
                        }
                        $arr[$item['key']] = $item[$v]['value'];
                    } else {
                        $arr[] = $item[$v]['value'];
                    }
                }
                $lang_arr[$v] = $arr;
            }
            $shift_arr = $lang_arr['zh-cn'];
            unset($lang_arr['zh-cn']);
            $langCount = count($lang_arr);
        } else {
            $shift_arr = [];
            foreach ($value as $item) {
                if (!isset($item['zh-cn']['value']) || $item['zh-cn']['value'] === '' || $item['zh-cn']['value'] === null) {
                    return res()->fail('字段[zh-cn]的值不能为空');
                }
                if ($is_key == 1) {
                    if (empty($item['key']) && !is_numeric($item['key'])) {
                        return res()->fail('字段键key不能为空');
                    }
                    $shift_arr[$item['key']] = $item['zh-cn']['value'];
                } else {
                    $shift_arr[] = $item['zh-cn']['value'];
                }
            }
            $langCount = 0;
            $lang_arr = [];
        }
        $data['value'] = $is_key == 1 ? json_encode((object)$shift_arr) : json_encode($shift_arr);
        // 活动类型参数（activity_type）：校验流水类型 code 已登记、触发链路已实现
        if (($data['field'] ?? '') === ActivityTypeService::PARAM_FIELD) {
            $err = ActivityTypeService::validateRawValue($data['value']);
            if ($err !== null) {
                return res()->fail($err);
            }
        }
        $langModel = new SystemConfigArrayLng();
        Db::startTrans();
        try {
            $reid = $this->model->insertAuto($data);
            if (!$reid) {
                throw new AppException('添加保存[zh-cn]失败');
            }
            if ($langCount > 0) {
                foreach ($lang_arr as $k => $v) {
                    $langValue = $is_key == 1 ? json_encode((object)$v) : json_encode($v);
                    $data = [];
                    $data['lang'] = $k;
                    $data['array_id'] = $reid;
                    $data['value'] = $langValue;
                    $res = $langModel->save($data);
                    if (!$res) {
                        throw new AppException('添加保存语言[' . $k . ']失败');
                    }
                }
            }
            Db::commit();
        } catch (\Exception $exception) {
            Db::rollback();
            setErrLog($exception);
            return res()->fail('添加保存失败');
        }
        return res()->success(null, '添加保存成功');
    }

    /**
     * 定制保存
     * @param $data
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function save($data)
    {
        $id = $data['id'];
        $info = $this->model->find($id);
        if (empty($info)) {
            return res()->fail('数据不存在');
        }
        $has = $this->model->where('field', $data['field'])->where('id', '<>', $id)->count();
        if ($has > 0) {
            return res()->fail('字段名 ' . $data['field'] . ' 已存在');
        }
        $is_lang = $data['is_lang'];
        $is_key = $data['is_key'];
        $value = $data['value'];
        if ($is_lang) { //启用多语言的数据处理
            $language = arrConfig()->getParam('language', true); //当前启用的多语言
            $lang_arr = [];
            foreach ($language as $v => $vValue) {
                $arr = [];
                foreach ($value as $item) {
                    if (empty($item['key']) && !is_numeric($item['key']) && empty($item[$v]['value']) && !is_numeric($item[$v]['value'])) {
                        continue;
                    }
                    if ($is_key == 1) {
                        if (empty($item['key']) && !is_numeric($item['key'])) {
                            return res()->fail('请输入字段值为' . $item[$v]['value'] . '的键');
                        }
                        if (empty($item[$v]['value']) && !is_numeric($item[$v]['value'])) {
                            return res()->fail('请输入字段键为' . $item['key'] . '对应语言[' . $v . ']的值');
                        }
                        if (array_key_exists($item['key'], $arr)) {
                            return res()->fail('不能存在两个相同的键 ' . $item['key']);
                        }
                        $arr[$item['key']] = $item[$v]['value'];
                    } else {
                        $arr[] = $item[$v]['value'];
                    }
                }
                $lang_arr[$v] = $arr;
            }
            $shift_arr = $lang_arr['zh-cn'];
            unset($lang_arr['zh-cn']);
            $langCount = count($lang_arr);
        } else {
            $shift_arr = [];
            foreach ($value as $item) {
                if (!isset($item['zh-cn']['value']) || $item['zh-cn']['value'] === '' || $item['zh-cn']['value'] === null) {
                    return res()->fail('字段[zh-cn]的值不能为空');
                }
                if ($is_key == 1) {
                    if (empty($item['key']) && !is_numeric($item['key'])) {
                        return res()->fail('字段键key不能为空');
                    }
                    $shift_arr[$item['key']] = $item['zh-cn']['value'];
                } else {
                    $shift_arr[] = $item['zh-cn']['value'];
                }
            }
            $langCount = 0;
            $lang_arr = [];
        }
        $data['value'] = $is_key == 1 ? json_encode((object)$shift_arr) : json_encode($shift_arr);
        // 活动类型参数（activity_type）：校验流水类型 code 已登记、触发链路已实现
        if (($data['field'] ?? '') === ActivityTypeService::PARAM_FIELD) {
            $err = ActivityTypeService::validateRawValue($data['value']);
            if ($err !== null) {
                return res()->fail($err);
            }
        }
        $langModel = new SystemConfigArrayLng();
        Db::startTrans();
        try {
            $res = $info->save($data);
            if (!$res) {
                throw new AppException('保存语言[zh-cn]失败');
            }
            if ($langCount > 0) {
                foreach ($lang_arr as $k => $v) {
                    $langValue = $is_key == 1 ? json_encode((object)$v) : json_encode($v);
                    //先查是否存在
                    $linfo = $langModel->where('lang', $k)->where('array_id', $info['id'])->find();
                    if ($linfo) {
                        $linfo->value = $langValue;
                        $res = $linfo->save();
                        if (!$res) {
                            throw new AppException('保存语言[' . $k . ']失败');
                        }
                    } else {
                        $data = [];
                        $data['lang'] = $k;
                        $data['array_id'] = $id;
                        $data['value'] = $langValue;
                        $res = $langModel->save($data);
                        if (!$res) {
                            throw new AppException('保存语言[' . $k . ']失败');
                        }
                    }
                }
            }
            Db::commit();
        } catch (\Exception $exception) {
            Db::rollback();
            setErrLog($exception);
            return res()->fail('保存失败');
        }
        return res()->success(null, '保存成功');
    }
}