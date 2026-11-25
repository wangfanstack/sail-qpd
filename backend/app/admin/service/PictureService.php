<?php


namespace app\admin\service;

use app\admin\model\Picture;
use app\admin\model\picture\PictureLng;
use app\admin\traits\CurdService;
use app\common\service\CHttpResponse;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\facade\Db;

class PictureService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        //$this->isPage = false;
        $this->allowModifyFields = ['is_first', 'is_tip', 'sort', 'status'];
        $this->model = new Picture();
        $this->model->relationSearch = true;
    }

    public function getList($data)
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        $listModel = $this->model->withJoin([
            'lng' => ['lang', 'title', 'title_img', 'status', 'app']
        ], 'left')->order($this->model->sort)->where($where);
        $pictureType = arrConfig()->getParam('picture_type');
        $showApp = arrConfig()->getParam('show_app');
        if ($this->isPage === true) {
            $result = $listModel->paginate($limit)->each(function ($item) use ($pictureType, $showApp) {
                if (isset($pictureType[$item['type']])) {
                    $item['type_name'] = $pictureType[$item['type']];
                }
                $app = json_decode($item->app, true);
                $appStr = '';
                foreach ($app as $val) {
                    if (isset($showApp[$val])) {
                        $appStr .= $showApp[$val] . ' ';
                    }
                }
                $item->app = $appStr;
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
        $app = [];
        foreach ($data['app'] as $key => $item) {
            if (!empty($item)) {
                $app[] = $key;
            }
        }
        $data['app'] = json_encode($app);
        $lng = new PictureLng();
        $lng->title = $data['title'];
        $lng->title_img = $data['title_img'];
        $lng->status = $data['status'];
        $lng->app = $data['app'];
        // 多语言字段属于 picture_lng 表，不能写入 picture 主表
        unset($data['title'], $data['title_img'], $data['status'], $data['app']);
        Db::startTrans();
        try {
            $res = $this->model->insertAuto($data);
            if (!$res) {
                throw new DbException('添加失败');
            }
            $lng->picture_id = $res;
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
            'lng' => ['lang', 'title', 'title_img', 'status', 'app']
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
        $app = [];
        foreach ($data['app'] as $key => $item) {
            if (!empty($item)) {
                $app[] = $key;
            }
        }
        $data['app'] = json_encode($app);
        Db::startTrans();
        try {
            $info->type = $data['type'];
            $info->is_first = $data['is_first'];
            $info->sort = $data['sort'];
            $info->is_tip = $data['is_tip'];

            // 多语言字段（title/title_img/status/app）属于 picture_lng 关联表，
            // 必须写入关联模型对象，否则会被当成主表字段写入 picture 表而报列不存在
            $lng = $info->lng;
            if (empty($lng)) {
                $lng = new PictureLng();
                $lng->picture_id = $id;
                $lng->lang = $data['lang'] ?? 'zh';
            }
            $lng->title = $data['title'];
            $lng->title_img = $data['title_img'];
            $lng->status = $data['status'];
            $lng->app = $data['app'];
            $info->lng = $lng;

            // picture 主表只有 type/is_first/sort/is_tip 等字段；
            // app/title/status 经 lng 关联 bind 到主模型，save 时会误写主表，
            // 用 allowField 限定只写主表真实字段
            $res = $info->allowField(['type', 'is_first', 'sort', 'is_tip'])->save();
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
     * 定制属性修改
     * @param $post
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function modify($post)
    {
        $row = $this->model->find($post['id']);
        if (!$row) {
            return res()->fail('数据不存在');
        }
        if (!in_array($post['field'], $this->allowModifyFields)) {
            return res()->fail('该字段不允许修改：' . $post['field']);
        }
        try {
            if ($post['field'] == 'status') {
                // status 属于 picture_lng 关联表，需写入关联模型对象
                $lng = $row->lng;
                if (empty($lng)) {
                    $lng = new PictureLng();
                    $lng->picture_id = $post['id'];
                }
                $lng->status = $post['value'];
                $lng->save();
            } else {
                $row->allowField($this->allowModifyFields)->save([
                    $post['field'] => $post['value'],
                ]);
            }
        } catch (\Exception $e) {
            return res()->fail($e->getMessage());
        }
        return res()->success('保存成功');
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
        $rowLng = (new PictureLng())->whereIn('picture_id', $id)->select();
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