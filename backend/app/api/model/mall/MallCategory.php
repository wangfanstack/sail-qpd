<?php

namespace app\api\model\mall;


use support\Log;

/**
 * mall_category 商品分类
 * @property integer $id (主键)
 * @property integer pid 上级分类ID
 * @property string name 分类标题
 * @property string subtitle 副标题
 * @property string image 分类图片
 * @property array|object app 显示端【多数组，配置：show_app】
 * @property integer sort 排序
 * @property integer hide 是否隐藏【不显示在分类列表中】【0否 1是】
 * @property integer $create_time 提交时间
 * @property integer $update_time 最后更新时间
 * @property integer $del_time 删除时间(0未删除)
 */
class MallCategory extends \app\common\model\mall\MallCategory
{
    /**
     * @param array $where
     * @param int $page
     * @param int $limit
     * @return array
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function getList(array $where, int $page, int $limit)
    {
        return $this->where($where)->page($page, $limit)->select()->toArray();
    }


    /**
     * 获取商品分类
     * @param $pid
     * @param string $sort
     * @return array
     */
    public function getCategoryList($pid, string $sort = 'sort asc') : array
    {
        try {
            $where = [
                ['pid','=',$pid],
                ['hide', '=', 0]
            ];
            $list = $this->where($where)->field('id,name,pid,app,sort,image')->order($sort)->select();
            return $list->toArray();
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
    }

    /**
     * Notes:通过分类id获取该分类id下的所有子分类id
     * @param $id
     * @return array
     */
    public function getAllCategoryById($id):array{
        try {
            $pid = $this->getPidById($id);
            if ($pid == -1) {
                return [];
            }
            $arr = [$id];
            if($pid > 0){
                //不是一级分类
                $c_list = $this->getCNodeByIds($id);
                if($c_list){
                    foreach ($c_list as $key => $item) {
                        array_push($arr,$item);
                    }
                }
            }else{
                //是一级分类
                $c_list = $this->getCNodeByIds($id);
                if($c_list){
                    foreach ($c_list as $key => $item) {
                        array_push($arr,$item);
                        $cc_list = $this->getCNodeByIds($item);
                        if($cc_list){
                            foreach ($cc_list as $k => $v) {
                                array_push($arr,$v);
                            }
                        }
                    }
                }
            }
            return $arr;
        }catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
    }

    /**
     * Notes:获取分类的父级id
     * @param $id
     * @return int|mixed
     */
    public function getPidById($id) {
        try {
            $where[] = ['id', '=', $id];
            return $this->where($where)->value('pid');
        }catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return -1;
        }
    }

    /**
     * Notes:获取父分类下的子分类
     * @param $pid
     * @return array
     */
    public function getCNodeByIds($pid):array {
        try {
            $where[] = ['pid', '=', $pid];
            return $this->where($where)->column('id');
        }catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return [];
        }
    }
}
