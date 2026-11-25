<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/8
 * Time: 10:51
 */

namespace app\admin\service\mall\goods;

use app\admin\model\mall\MallGoodsModel;
use app\admin\model\mall\MallGoodsSku;
use app\admin\model\mall\MallGoodsSpec;
use app\admin\model\mall\MallGoodsSpecValue;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;
use app\common\exceptions\AppException;
use think\facade\Db;

class GoodsModelService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new MallGoodsModel();
        $this->model->relationSearch = true;
    }

    public function getList($data)
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        $listModel = $this->model->withJoin([
            'shop' => ['name']
        ], 'left')->order($this->model->sort)->where($where);
        if ($this->isPage === true) {
            $result = $listModel->paginate($limit);
        } else {
            $result = $listModel->select();
        }
        /** @var MallGoodsModel $item */
        $result->each(function ($item) {
            $specModel = new MallGoodsSpec();
            $names = $specModel->whereIn('id', $item->spec_ids)->column('name');
            $item->spec_names = $names;
        });
        return res()->success($result);
    }

    public function getJsonList()
    {
        $listModel = $this->model->order($this->model->sort);
        $result = $listModel->select();
        return res()->success($result);
    }

    public function getSpecAttrData($goodsId, $modelId)
    {
        /** @var MallGoodsModel $info */
        $info = $this->model->find($modelId);
        if (empty($info) || $info->isEmpty()) {
            return res()->fail('查无信息');
        }
        $attribute = [];
        $spec = [];
        if ($info->spec_ids) {
            $specModel = new MallGoodsSpec();
            $specs = $specModel->whereIn('id', $info->spec_ids)
                ->field('id,name as title')
                ->order(['sort' => 'desc', 'id' => 'asc'])
                ->select()->each(function ($item) {
                    /** @var MallGoodsSpec $item */
                    $item->values = $item->values()->field('id,item as title')->order(['sort' => 'desc', 'id' => 'asc'])->select();
                });
            $spec = $specs->toArray();
            foreach ($spec as $i => $item) {
                $item['value'] = [];
                $item['options'] = $item['values'];
                unset($item['values']);
                $spec[$i] = $item;
            }
        }

        if ($goodsId) {
            $skuModel = new MallGoodsSku();
            $skuList = $skuModel->where('goods_id', $goodsId)->column('key');

            $specValueIds = [];
            foreach ($skuList as $key) {
                $specValueIds = array_merge($specValueIds, explode('_', $key));
            }
            $specValueIds = array_unique($specValueIds);
            $specValueModel = new MallGoodsSpecValue();
            $res = $specValueModel->whereIn('id', $specValueIds)->column('spec_id', 'id');
            $temp = [];
            foreach ($res as $v => $k) {
                $t = isset($temp[$k]) ? $temp[$k] : [];
                $t[] = $v;
                $temp[$k] = $t;
            }
            foreach ($spec as $i => $item) {
                if (!isset($temp[$item['id']])) {
                    continue;
                }
                $spec[$i]['value'] = $temp[$item['id']];
            }
        }


        return res()->success(compact('attribute', 'spec', 'info'));
    }

    public function add($data)
    {
        $modelName = $data['name'];
        $spec = $data['spec'];
        Db::startTrans();
        try {
            $ids = [];
            foreach ($spec as $i => $item) {
                $specModel = new MallGoodsSpec();
                $specModel->sort = $i;
                $specModel->name = $item['title'];
                if (isset($item['id']) && $item['id']) {
                    $specModel->id = $item['id'];
                }
                $res = $specModel->save();
                if (!$res) {
                    throw new AppException('新增商品模型 添加spec失败 ' . $item['title']);
                }
                $ids[] = $specModel->id;
                $valueModel = new MallGoodsSpecValue();
                $temp = [];
                foreach ($item['options'] as $ii => $vv) {
                    $temp[] = [
                        'spec_id' => $specModel->id,
                        'item' => $vv,
                        'sort' => $ii,
                    ];
                }
                $valueModel->saveAll($temp);
            }

            $model = $this->model;
            $model->name = $modelName;
            $model->spec_ids = $ids;
            $res = $model->save();
            if (!$res) {
                throw new AppException('添加模型失败');
            }

            Db::commit();
        } catch (\Exception $exd) {
            Db::rollback();
            setErrLog($exd);
            return res()->fail('添加失败');
        }
        return res()->success(null, '添加成功');
    }

    public function save($data)
    {
        $modelName = $data['name'];
        $spec = $data['spec'];
        $id = $data['id'];

        $model = $this->model;
        $info = $model->find($id);
        if (empty($info)) {
            return res()->fail('查无数据');
        }

        Db::startTrans();
        try {
            $ids = [];
            foreach ($spec as $i => $item) {
                $specModel = new MallGoodsSpec();
                if (isset($item['id']) && $item['id']) {
                    $specModel->id = $item['id'];
                } else {
                    $specModel->sort = $i;
                    $specModel->name = $item['title'];
                    $res = $specModel->save();
                    if (!$res) {
                        throw new AppException('编辑商品模型 编辑spec失败 ' . $item['title']);
                    }
                }
                $ids[] = intval($specModel->id);

                $orVals = $specModel->values()->column('item', 'id');

                $del = array_diff($orVals, $item['options']);
                if ($del) {
                    $valueModel = new MallGoodsSpecValue();
                    $list = $valueModel->whereIn('id', array_keys($del))->field('id')->select();
                    $res = $list->delete();
                    if (!$res) {
                        throw new AppException('删除模型规格数据失败');
                    }
                }
                $add = array_diff($item['options'], $orVals);
                if ($add) {
                    foreach ($item['options'] as $ii => $vv) {
                        $valueModel = new MallGoodsSpecValue();
                        if (in_array($vv, $add)) {
                            $valueModel->data([
                                'spec_id' => $specModel->id,
                                'item' => $vv,
                                'sort' => $ii
                            ]);
                        } else {
                            $valueModel->data([
                                'id' => array_search($vv, $orVals),
                                'sort' => $ii
                            ]);
                            $valueModel->exists();
                        }
                        $res = $valueModel->save();
                        if (!$res) {
                            throw new AppException('新增或保存模型规格数据失败');
                        }
                    }
                }
            }

            $info->name = $modelName;
            $info->spec_ids = $ids;
            $res = $info->save();
            if (!$res) {
                throw new AppException('编辑模型失败');
            }

            Db::commit();
        } catch (\Exception $exd) {
            Db::rollback();
            setErrLog($exd);
            return res()->fail('保存失败');
        }
        return res()->success(null, '保存成功');
    }
}