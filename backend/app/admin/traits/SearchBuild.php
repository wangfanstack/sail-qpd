<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/5/29
 * Time: 10:26
 */

namespace app\admin\traits;

use think\helper\Str;

trait SearchBuild
{
    /**
     * 下拉选择条件
     * @var array
     */
    public $selectWhere = [];

    /**
     * 是否关联查询
     * @var bool
     */
    public $relationSearch = false;

    /**
     * 毫秒时间戳字段（range 区间查询时按毫秒构造 between 条件）
     * 数据库时间字段既有 bigint(13) 毫秒（create_time/update_time 等），
     * 也有 int(10)/int(11) 秒级（如部分表的 del_time/shipping_time），
     * 具体模型的毫秒字段在此声明，默认仅 create_time/update_time 按毫秒处理（与历史行为一致）。
     * @var array
     */
    public $msTimeFields = ['create_time', 'update_time'];

    /**
     * 构建请求参数
     * @param array $excludeFields 忽略构建搜索的字段
     * @return array
     */
    public function buildTableParames($data, $excludeFields = [])
    {
//        $get = $this->request->get();
        $page = isset($data['page']) && !empty($data['page']) ? $data['page'] : 1;
        $limit = isset($data['limit']) && !empty($data['limit']) ? $data['limit'] : 15;
        $filters = isset($data['filter']) && !empty($data['filter']) ? $data['filter'] : '{}';
        $ops = isset($data['op']) && !empty($data['op']) ? $data['op'] : '{}';
        // json转数组
        $filters = json_decode($filters, true);
        $ops = json_decode($ops, true);
        $where = [];
        $excludes = [];

        // 判断是否关联查询
//        $tableName = CommonTool::humpToLine(lcfirst($this->model->getName()));
        $model = $this->getModel();
        $tableName = Str::snake($model->getName());

        foreach ($filters as $key => $val) {
            if (in_array($key, $excludeFields)) {
                $excludes[$key] = $val;
                continue;
            }
            $op = isset($ops[$key]) && !empty($ops[$key]) ? $ops[$key] : '%*%';
            if ($this->relationSearch && count(explode('.', $key)) == 1) {
                $key = "{$tableName}.{$key}";
            }
            switch (strtolower($op)) {
                case '=':
                    $where[] = [$key, '=', $val];
                    break;
                case '>':
                    $where[] = [$key, '>', $val];
                    break;
                case '%*%':
                    $where[] = [$key, 'LIKE', "%{$val}%"];
                    break;
                case '*%':
                    $where[] = [$key, 'LIKE', "{$val}%"];
                    break;
                case '%*':
                    $where[] = [$key, 'LIKE', "%{$val}"];
                    break;
                case 'range':
                    [$beginTime, $endTime] = explode(' - ', $val);
                    $beginTime = trim($beginTime);
                    $endTime = trim($endTime);
                    // 去掉可能的表前缀，取字段名
                    $fieldName = str_contains($key, '.') ? substr($key, strrpos($key, '.') + 1) : $key;
                    // 该字段是否为毫秒时间戳
                    $isMsTime = in_array($fieldName, $this->msTimeFields);
                    $beginTs = strtotime($beginTime);
                    $endTs = strtotime($endTime);
                    // 结束时间仅精确到日期（未带时分秒）时，补至当日 23:59:59，避免漏查结束日当天的记录
                    if (!preg_match('/\d{1,2}:\d{2}/', $endTime)) {
                        $endTs += $isMsTime ? 86399999 : 86399;
                    }
                    $where[] = [$key, 'between', [
                        $isMsTime ? $beginTs * 1000 : $beginTs,
                        $isMsTime ? $endTs * 1000 : $endTs,
                    ]];
                    break;
                case 'in':
                    $where[] = [$key, 'IN', $val];
                    break;
                default:
                    $where[] = [$key, $op, "%{$val}"];
            }
        }
        return [$page, $limit, $where, $excludes];
    }
}