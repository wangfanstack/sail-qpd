<?php


namespace app\admin\service\mall;

use app\admin\model\mall\MallCategory;
use app\admin\model\mall\MallCategoryGoods;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;
use think\db\exception\DbException;
use think\facade\Db;

class CategoryService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->isPage = false;
        $this->allowModifyFields = ['hide', 'sort', 'name',];
        $this->model = new MallCategory();
    }

    public function getList($data)
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        $listModel = $this->model->order($this->model->sort)->where($where);
        $showApp = arrConfig()->getParam('show_app');
        if ($this->isPage === true) {
            $result = $listModel->paginate($limit);
        } else {
            $result = $listModel->select()->each(function ($item) use ($showApp) {
                $app = is_string($item->app) ? json_decode($item->app, true) : (array)$item->app;
                $appStr = '';
                foreach ($app as $val) {
                    if (isset($showApp[$val])) {
                        $appStr .= $showApp[$val] . ' ';
                    }
                }
                $item->app = $appStr;
            });
        }
        return res()->success($result);
    }

    /**
     * 定制删除
     * @param $id
     * @return \app\common\service\CHttpResponse
     * @throws DbException
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function delete($id)
    {
        $row = $this->model->whereIn('id', $id)->select();
        if ($row->isEmpty()) {
            return res()->fail('数据不存在');
        }
        //判断是否有下级
        $hasChildren = $this->model->where('pid', $id)->count();
        if ($hasChildren) {
            return res()->fail('此分类有子分类，不允许删除');
        }
        //判断是否有商品
        $hasGoods = (new MallCategoryGoods())->where('category_id', $id)->count();
        if ($hasGoods) {
            return res()->fail('此分类有绑定商品，不允许删除');
        }
        Db::startTrans();
        try {
            $save = $row->delete();
            if (!$save) {
                throw new DbException('删除失败');
            }
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            setErrLog($e);
            return res()->fail('删除失败');
        }
        return res()->success(null, '删除成功');
    }

    public function getJsonList()
    {
        $listModel = $this->model->order($this->model->sort);
        $result = $listModel->select();
        return res()->success($result);
    }
}