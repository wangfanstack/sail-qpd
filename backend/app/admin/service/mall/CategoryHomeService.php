<?php


namespace app\admin\service\mall;

use app\admin\model\mall\MallCategoryHome;
use app\admin\model\mall\MallCategoryHomeBind;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;
use think\facade\Db;
use support\Log;
use Exception;


class CategoryHomeService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->isPage = false;
        $this->allowModifyFields = ['subtitle', 'sort', 'name',];
        $this->model = new MallCategoryHome();
        $this->model->relationSearch = true;
    }

    /**
     * 获取首页分类列表
     * @param array $data 请求数据
     */
    public function getList($data)
    {
        $categoryName = null;
        if(isset($data['filter'])) {
            $filters = json_decode($data['filter'], true);
            $categoryName = $filters['category_name'] ?? '';
        }

        list($page, $limit, $where) = $this->model->buildTableParames($data);

        foreach ($where as $k => $v) {
            if ($v[0] == 'name') {
                unset($where[$k]);
                $where[] = ['name','like', $v[2]];
            }
            if ($v[0] == 'subtitle') {
                unset($where[$k]);
                $where[] = ['subtitle','like', $v[2]];
            }
            // 移除 category_name 条件，已在上面处理（需匹配带表前缀的字段名）
            if ($v[0] == 'category_name' || $v[0] == 'mall_category_home.category_name') {
                unset($where[$k]);
            }
        }
        
        // 处理关联分类名称查询
        if (!empty($categoryName)) {
            // 使用子查询：查询关联了指定分类名称的 home_category ID列表
            $homeIds = Db::table('mall_category_home_bind')
                ->alias('bind')
                ->join('mall_category c', 'c.id = bind.bind_id')
                ->where('c.name', 'like', '%' . $categoryName . '%')
                ->whereNull('bind.del_time')
                ->column('bind.category_home_id');
            
            if (!empty($homeIds)) {
                $where[] = ['id', 'in', $homeIds];
            } else {
                // 无匹配结果，返回空
                $where[] = ['id', '=', -1];
            }
        }

        $list = $this->model->with(['homeCategorys' => function ($query) {
            //$query->field('id,name');
        }])->order(['sort'=>'desc'])
            ->where($where)
            ->page($page, $limit)
            ->select();
        foreach ($list as $k => $item) {
            $list[$k]['serial'] = $k + 1;
        }
        return res()->success($list);
    }

    public function add($data)
    {

        $h_data = [];
        $h_data['name'] = $data['name'];
        $h_data['subtitle'] = $data['subtitle'];
        $h_data['icon'] = $data['icon'];
        $data['update_time'] = msectime();

        $inputArray = $data['category'];
        Db::startTrans();
        try {
            $res = $this->model->insertAuto($h_data);
            if (!$res) {
                return res()->fail('添加失败');
            }
            $lastInsertId = $this->model->getLastInsID();
            $mallCategoryHomeBind = new MallCategoryHomeBind();
            foreach ($inputArray as $i => $v) {
                $temp = [
                    'category_home_id' => $lastInsertId,
                    'bind_id' => $v
                ];
                $mallCategoryHomeBind->insertAuto($temp);
            }
            Db::commit();
            return res()->success(null, '添加成功');
        } catch (\Exception $e) {
            Db::rollback();
            setErrLog($e->getMessage());
            return res()->fail('添加失败');
        }
    }

    /**
     * 获取信息
     * @param $id
     * @throws Exception
     */
    public function getInfo($id)
    {
        try {
            $info = $this->model->with(['homeCategorys' => function ($query) {
                    //$query->field('id,name');
                }])
                ->find($id);
            if (empty($info)) {
                return res()->fail('数据不存在');
            }

            // 处理b_type字段
            if (!empty($info->homeCategorys)) {
                $info->b_type = $info->homeCategorys->first()->b_type ?? 0;
            } else {
                $info->b_type = 0;
            }

            // 生成categorysId字符串（使用bind_id）
            if (!empty($info->homeCategorys)) {
                $info->categorysId = implode(',', $info->homeCategorys->column('id'));
            } else {
                $info->categorysId = '';
            }

            return res()->success(compact('info'));
        } catch (Exception $e) {
            return res()->fail($e->getMessage());
        }
    }

    public function save($data)
    {
        // 验证首页分类基本信息
        if (empty($data['name'])) {
            return res()->fail('请输入分类标题');
        }
        
        // 验证关联数据
        //if($data['b_type'] == 0) {
            // 分类类型，需要验证category数组
            if (empty($data['category']) || !is_array($data['category'])) {
                return res()->fail('请选择商品分类');
            }
        /*} elseif($data['b_type'] == 1) {
            // 商品类型，需要验证goods_id
            if (empty($data['goods_id'])) {
                return res()->fail('请选择商品');
            }
        } else {
            return res()->fail('无效的关联类型');
        }*/
        
        $h_data = [];
        $h_data['name'] = $data['name'];
        $h_data['subtitle'] = $data['subtitle'];
        $h_data['icon'] = $data['icon'];
        $id = $data['id'];
        
        // 验证首页分类是否存在
        $info = $this->model->find($id);
        if (empty($info)) {
            return res()->fail('数据不存在');
        }

        // category
        $cateBindModel = new MallCategoryHomeBind();
        $categoryArray = [
            'save' => [],
            'add' => [],
            'delete' => []
        ];
        if (isset($data['category'])) {
            $ulrs = $cateBindModel->where('category_home_id', $id)->column('bind_id', 'id');

            $inputArray = $data['category'];
            $dbArray = $ulrs;

            // 创建需要添加的数组（在 inputArray 中但不在 dbArray 中）
            $toAdd = array_diff($inputArray, $dbArray);
            // 创建需要删除的数组（在 dbArray 中但不在 inputArray 中）
            $toDelete = array_diff($dbArray, $inputArray);

            foreach ($inputArray as $i => $v) {
                if (!in_array($v, $toAdd)) {
                } else {
                    $temp = [
                        'category_home_id' => $data['id'],
                        'bind_id' => $v
                    ];
                    $categoryArray['add'][] = $temp;
                }
            }
            if ($toDelete) {
                $deleteList = $cateBindModel->whereIn('id', array_keys($toDelete))->field('id')->select();
                if (!$deleteList->isEmpty()) {
                    $categoryArray['delete'][] = $deleteList;
                }
            }
            unset($data['category']);
        }

        Db::startTrans();
        try {
            // 更新首页分类基本信息
            $this->model->where(['id' => $id])->save($h_data);

            // category
            if ($categoryArray['save']) {
                /** @var MallCategoryHomeBind $item */
                foreach ($categoryArray['save'] as $item) {
                    $item->save();
                }
            }
            if ($categoryArray['add']) {
                /** @var array $item */
                foreach ($categoryArray['add'] as $item) {
                    $cateBindModel->insertAuto($item);
                }
            }
            // 删除旧的关联数据
            //$cateBindModel->where(['category_home_id' => $id])->delete();
            if ($categoryArray['delete']) {
                /** @var MallCategoryHomeBind $item */
                foreach ($categoryArray['delete'] as $item) {
                    $item->delete();
                }
            }
            
            // 处理新的关联数据
            /*if($data['b_type'] == 0) {
                // 处理分类关联（多对多）
                $bindData = [];
                foreach ($data['category'] as $categoryId) {
                    if (!empty($categoryId)) {
                        $bindData[] = [
                            'category_home_id' => $id,
                            'b_type' => 0,
                            'bind_id' => $categoryId,
                            'update_time' => msectime()
                        ];
                    }
                }
                if (!empty($bindData)) {
                    $mallCategoryHomeBind->saveAll($bindData);
                }
            } else {
                // 处理商品关联（一对多）
                $b_data = [
                    'category_home_id' => $id,
                    'b_type' => 1,
                    'bind_id' => $data['goods_id'],
                    'update_time' => msectime()
                ];
                $mallCategoryHomeBind->save($b_data);
            }*/
            
            Db::commit();
            return res()->success(null, '修改成功');
        } catch (\Exception $e) {
            Db::rollback();
            Log::error('保存首页分类失败: ' . $e->getMessage(), $data);
            return res()->fail('修改失败');
        }
    }
}