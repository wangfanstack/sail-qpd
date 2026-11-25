<?php


namespace app\admin\service;

use app\admin\model\Article;
use app\admin\model\article\ArticleLng;
use app\admin\service\article\ArticleTypeService;
use app\admin\traits\CurdService;
use app\common\service\CHttpResponse;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\facade\Db;

class ArticleService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->allowModifyFields = ['is_first', 'is_tip', 'sort'];
        $this->model = new Article();
        $this->model->relationSearch = true;
    }

    public function getList($data)
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        $listModel = $this->model->withJoin([
            'lng' => ['lang', 'title', 'title_img']
        ], 'left')->order($this->model->sort)->where($where);
        $articleType = (new ArticleTypeService())->getJsonList()->getData();
        $typeArr = [];
        foreach ($articleType as $item) { //转键值对
            $typeArr[$item['id']] = $item['type_name'];
        }
        if ($this->isPage === true) {
            $result = $listModel->paginate($limit)->each(function ($item) use ($typeArr) {
                if (isset($typeArr[$item['type_id']])) {
                    $item['type_name'] = $typeArr[$item['type_id']];
                }
            });
        } else {
            $result = $listModel->select();
        }
        return res()->success($result);
    }

    /**
     * 定制添加
     * @param $data
     * @return CHttpResponse
     */
    public function add($data)
    {
        $lng = new ArticleLng();
        $lng->title = $data['title'];
        $lng->title_img = $data['title_img'];
        $lng->about = $data['about'];
        $lng->content = $data['content'];
        Db::startTrans();
        try {
            $res = $this->model->insertAuto($data);
            if (!$res) {
                throw new DbException('添加失败');
            }
            $lng->article_id = $res;
            $res = $lng->save();
            if (!$res) {
                throw new DbException('添加失败');
            }
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            setErrLog($e);
            return res()->fail('保存失败');
        }
        return res()->success(null, '添加成功');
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
        $info = $this->model->withJoin([
            'lng' => ['lang', 'title', 'title_img', 'about', 'content']
        ], 'left')->find($id);
        if (empty($info)) {
            return res()->fail('数据不存在');
        }
        return res()->success(compact('info'));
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
        Db::startTrans();
        try {
            $info->type_id = $data['type_id'];
            $info->is_first = $data['is_first'];
            $info->sort = $data['sort'];
            $info->is_tip = $data['is_tip'];
            $res = $info->save();
            if (!$res) {
                throw new DbException('保存失败');
            }

            // 多语言字段属于 article_lng 关联表，需单独写入关联模型
            $lng = $info->lng;
            if (empty($lng)) {
                $lng = new ArticleLng();
                $lng->article_id = $id;
                $lng->lang = $data['lang'] ?? 'zh';
            }
            $lng->title = $data['title'];
            $lng->title_img = $data['title_img'];
            $lng->about = $data['about'];
            $lng->content = $data['content'];
            $res = $lng->save();
            if (!$res) {
                throw new DbException('保存失败');
            }
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            setErrLog($e);
            return res()->fail('保存失败');
        }
        return res()->success(null, '保存成功');
    }

    /**
     * 定制删除
     * @param $id
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function delete($id)
    {
        $row = $this->model->whereIn('id', $id)->select();
        if ($row->isEmpty()) {
            return res()->fail('数据不存在');
        }
        $rowLng = (new ArticleLng())->whereIn('article_id', $id)->select();
        if ($rowLng->isEmpty()) {
            return res()->fail('多语言数据不存在');
        }
        Db::startTrans();
        try {
            $res = $row->delete();
            if (!$res) {
                throw new DbException('删除失败');
            }
            $res = $rowLng->delete();
            if (!$res) {
                throw new DbException('多语言删除失败');
            }
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            setErrLog($e);
            return res()->fail($e->getMessage());
        }
        return res()->success(null, '删除成功');
    }
}